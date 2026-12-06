<?php
/**
 * Export des photos d'une galerie (ou d'une sélection de la photothèque) en ZIP.
 *
 * Le ZIP contient les images (originales ou en grande taille) dans l'ordre de la
 * galerie, et un fichier photos.csv (titre, légende, description, texte alternatif,
 * mots-clés, dossier, date) lisible dans Excel / LibreOffice.
 *
 * @package MesGalleries
 */

namespace MesGalleries;

defined( 'ABSPATH' ) || exit;

/**
 * Export.
 */
class Export {

	const NONCE  = 'mesgalleries_export';
	const ACTION = 'mesgalleries_export';

	/**
	 * Hooks.
	 */
	public function __construct() {
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle' ) );
		add_action( 'add_meta_boxes_' . PostTypes::GALLERY, array( $this, 'meta_box' ) );
		add_filter( 'post_row_actions', array( $this, 'row_action' ), 10, 2 );
	}

	/**
	 * Le serveur sait-il créer des ZIP ?
	 */
	public static function available(): bool {
		return class_exists( '\ZipArchive' );
	}

	/**
	 * URL d'export d'une galerie.
	 *
	 * @param int    $gallery Galerie.
	 * @param string $size    original|large.
	 */
	public static function url( int $gallery, string $size = 'original' ): string {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action'  => self::ACTION,
					'gallery' => $gallery,
					'size'    => $size,
				),
				admin_url( 'admin-post.php' )
			),
			self::NONCE
		);
	}

	/**
	 * Boîte latérale « Exporter ».
	 */
	public function meta_box() {
		add_meta_box( 'mg-export', __( 'Exporter les photos', 'mesgalleries' ), array( $this, 'box' ), null, 'side', 'low' );
	}

	/**
	 * Contenu de la boîte.
	 *
	 * @param \WP_Post $post Galerie.
	 */
	public function box( $post ) {
		if ( ! self::available() ) {
			echo '<p>' . esc_html__( 'L’export ZIP nécessite l’extension PHP « zip », absente de ce serveur. Demandez à votre hébergeur de l’activer.', 'mesgalleries' ) . '</p>';
			return;
		}
		if ( 'auto-draft' === $post->post_status ) {
			echo '<p>' . esc_html__( 'Enregistrez la galerie pour pouvoir l’exporter.', 'mesgalleries' ) . '</p>';
			return;
		}
		echo '<p>' . esc_html__( 'Télécharge un fichier ZIP avec les photos de la galerie (dans son ordre) et un tableau photos.csv de leurs informations. Enregistrez d’abord vos modifications.', 'mesgalleries' ) . '</p>';
		printf(
			'<p><a class="button button-primary" href="%1$s">%2$s</a></p><p><a href="%3$s">%4$s</a></p>',
			esc_url( self::url( $post->ID, 'original' ) ),
			esc_html__( 'Exporter les originaux', 'mesgalleries' ),
			esc_url( self::url( $post->ID, 'large' ) ),
			esc_html__( 'Exporter en taille réduite (plus léger)', 'mesgalleries' )
		);
	}

	/**
	 * Lien « Exporter » dans la liste des galeries.
	 *
	 * @param array    $actions Actions.
	 * @param \WP_Post $post    Article.
	 */
	public function row_action( $actions, $post ) {
		if ( PostTypes::GALLERY === $post->post_type && self::available() && current_user_can( 'edit_post', $post->ID ) && 'trash' !== $post->post_status ) {
			$actions['mg_export'] = '<a href="' . esc_url( self::url( $post->ID ) ) . '">' . esc_html__( 'Exporter (ZIP)', 'mesgalleries' ) . '</a>';
		}
		return $actions;
	}

	/**
	 * Génère et envoie le ZIP.
	 */
	public function handle() {
		check_admin_referer( self::NONCE );
		if ( ! current_user_can( 'upload_files' ) ) {
			wp_die( esc_html__( 'Action non autorisée.', 'mesgalleries' ), '', array( 'response' => 403 ) );
		}
		if ( ! self::available() ) {
			wp_die( esc_html__( 'L’export ZIP nécessite l’extension PHP « zip ».', 'mesgalleries' ) );
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- vérifié ci-dessus.
		$size    = ( isset( $_REQUEST['size'] ) && 'large' === $_REQUEST['size'] ) ? 'large' : 'original';
		$gallery = isset( $_REQUEST['gallery'] ) ? absint( $_REQUEST['gallery'] ) : 0;
		$raw_ids = isset( $_REQUEST['ids'] ) ? (string) wp_unslash( $_REQUEST['ids'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- converti en entiers ci-dessous.
		// phpcs:enable

		if ( $gallery ) {
			if ( PostTypes::GALLERY !== get_post_type( $gallery ) || ! current_user_can( 'edit_post', $gallery ) ) {
				wp_die( esc_html__( 'Galerie introuvable ou non autorisée.', 'mesgalleries' ), '', array( 'response' => 403 ) );
			}
			$ids  = Query::attachment_ids( $gallery, Settings::get( $gallery ) );
			$name = sanitize_title( get_the_title( $gallery ) );
			$name = '' !== $name ? $name : 'galerie-' . $gallery;
		} else {
			$ids  = array_values( array_filter( array_map( 'absint', explode( ',', $raw_ids ) ) ) );
			$name = 'phototheque-' . gmdate( 'Y-m-d' );
		}
		$ids = array_values(
			array_filter(
				array_slice( $ids, 0, 2000 ),
				static function ( $id ) {
					return 'attachment' === get_post_type( $id ) && wp_attachment_is_image( $id ) && current_user_can( 'read_post', $id );
				}
			)
		);
		if ( ! $ids ) {
			wp_die( esc_html__( 'Aucune photo à exporter.', 'mesgalleries' ) );
		}

		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 600 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		$tmp = wp_tempnam( $name . '.zip' );
		$zip = new \ZipArchive();
		if ( true !== $zip->open( $tmp, \ZipArchive::CREATE | \ZipArchive::OVERWRITE ) ) {
			wp_die( esc_html__( 'Impossible de créer le fichier ZIP.', 'mesgalleries' ) );
		}

		$digits = max( 3, strlen( (string) count( $ids ) ) );
		$rows   = array( array( 'fichier', 'titre', 'legende', 'description', 'texte_alternatif', 'mots_cles', 'dossier', 'date' ) );
		$added  = 0;
		foreach ( $ids as $i => $id ) {
			$file = self::file_for( $id, $size );
			if ( ! $file ) {
				continue;
			}
			$entry = sprintf( '%0' . $digits . 'd-%s', $i + 1, sanitize_file_name( wp_basename( $file ) ) );
			if ( ! $zip->addFile( $file, $entry ) ) {
				continue;
			}
			// Les JPEG sont déjà compressés : on les stocke sans recompresser (plus rapide).
			if ( method_exists( $zip, 'setCompressionName' ) ) {
				$zip->setCompressionName( $entry, \ZipArchive::CM_STORE );
			}
			++$added;
			$post    = get_post( $id );
			$tags    = get_the_terms( $id, PostTypes::TAG );
			$folders = get_the_terms( $id, PostTypes::FOLDER );
			$rows[]  = array(
				$entry,
				$post->post_title,
				$post->post_excerpt,
				wp_strip_all_tags( $post->post_content ),
				(string) get_post_meta( $id, '_wp_attachment_image_alt', true ),
				is_array( $tags ) ? implode( ', ', wp_list_pluck( $tags, 'name' ) ) : '',
				is_array( $folders ) && $folders ? $folders[0]->name : '',
				get_the_date( 'Y-m-d H:i', $post ),
			);
		}
		$zip->addFromString( 'photos.csv', self::csv( $rows ) );
		$zip->close();

		if ( ! $added || ! is_file( $tmp ) ) {
			wp_delete_file( $tmp );
			wp_die( esc_html__( 'Aucun fichier image n’a pu être ajouté (fichiers introuvables sur le serveur ?).', 'mesgalleries' ) );
		}

		nocache_headers();
		header( 'Content-Type: application/zip' );
		header( 'Content-Disposition: attachment; filename="' . $name . '.zip"' );
		header( 'Content-Length: ' . filesize( $tmp ) );
		header( 'X-Content-Type-Options: nosniff' );
		while ( ob_get_level() ) {
			ob_end_clean();
		}
		readfile( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		wp_delete_file( $tmp );
		exit;
	}

	/**
	 * Fichier à exporter pour une image.
	 *
	 * @param int    $id   Image.
	 * @param string $size original|large.
	 */
	private static function file_for( int $id, string $size ): ?string {
		$file = '';
		if ( 'large' === $size ) {
			$meta = wp_get_attachment_metadata( $id );
			$main = get_attached_file( $id );
			if ( $main && ! empty( $meta['sizes']['large']['file'] ) ) {
				$file = path_join( dirname( $main ), wp_basename( $meta['sizes']['large']['file'] ) );
			}
			$file = ( $file && is_file( $file ) ) ? $file : (string) $main;
		} else {
			$file = function_exists( 'wp_get_original_image_path' ) ? (string) wp_get_original_image_path( $id ) : '';
			$file = ( $file && is_file( $file ) ) ? $file : (string) get_attached_file( $id );
		}
		return ( $file && is_file( $file ) && is_readable( $file ) ) ? $file : null;
	}

	/**
	 * CSV (séparateur « ; » et BOM UTF-8 pour Excel en français).
	 *
	 * @param array $rows Lignes.
	 */
	private static function csv( array $rows ): string {
		$out = "\xEF\xBB\xBF";
		foreach ( $rows as $row ) {
			$cells = array();
			foreach ( $row as $cell ) {
				$cell = str_replace( array( "\r\n", "\r" ), "\n", (string) $cell );
				// Neutralise les formules (injection CSV) : =, +, -, @ en début de cellule.
				if ( '' !== $cell && in_array( $cell[0], array( '=', '+', '-', '@', "\t" ), true ) ) {
					$cell = "'" . $cell;
				}
				$cells[] = '"' . str_replace( '"', '""', $cell ) . '"';
			}
			$out .= implode( ';', $cells ) . "\r\n";
		}
		return $out;
	}
}
