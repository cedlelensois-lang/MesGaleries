<?php
/**
 * Import depuis l'extension Gmedia (Grand Media Gallery).
 *
 * Gmedia range ses fichiers dans wp-content/grand-media/image/ (originaux dans image/original/)
 * et ses informations dans ses propres tables : {prefix}gmedia, {prefix}gmedia_term,
 * {prefix}gmedia_term_relationships, {prefix}gmedia_meta.
 *
 * Ce qui est repris : fichier original, titre, description, date, lien, mots-clés (gmedia_tag),
 * catégories (gmedia_category, en mots-clés), albums (gmedia_album → dossiers de la photothèque,
 * et galeries MesGalleries dans l'ordre de l'album).
 *
 * Gmedia n'est ni modifié ni désactivé : ses fichiers sont copiés, jamais déplacés.
 *
 * @package MesGalleries
 */

namespace MesGalleries;

defined( 'ABSPATH' ) || exit;

/**
 * Import Gmedia.
 */
class Gmedia {

	const NONCE      = 'mesgalleries_gmedia';
	const META_ID    = '_mg_gmedia_id';
	const META_ALBUM = '_mg_gmedia_album';
	const BATCH_SIZE = 2;
	const MAX_ITEMS  = 20000;

	/**
	 * Hooks.
	 */
	public function __construct() {
		add_action( 'wp_ajax_mesgalleries_gmedia_scan', array( $this, 'ajax_scan' ) );
		add_action( 'wp_ajax_mesgalleries_gmedia_batch', array( $this, 'ajax_batch' ) );
	}

	/**
	 * Noms des tables Gmedia.
	 */
	private static function table( string $name ): string {
		global $wpdb;
		return $wpdb->prefix . $name;
	}

	/**
	 * Les tables Gmedia existent-elles ?
	 */
	public static function available(): bool {
		global $wpdb;
		static $found = null;
		if ( null === $found ) {
			$table = self::table( 'gmedia' );
			$found = $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		return $found;
	}

	/**
	 * Dossier des fichiers Gmedia.
	 */
	private static function base_dir(): ?string {
		$dir = realpath( WP_CONTENT_DIR . '/grand-media' );
		return $dir ? untrailingslashit( wp_normalize_path( $dir ) ) : null;
	}

	/**
	 * Résumé pour l'écran d'import.
	 *
	 * @return array{images:int,albums:array}
	 */
	public static function summary(): array {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- noms de tables internes.
		$g      = self::table( 'gmedia' );
		$t      = self::table( 'gmedia_term' );
		$r      = self::table( 'gmedia_term_relationships' );
		$images = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$g} WHERE mime_type LIKE %s", 'image/%' ) );
		$albums = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT t.term_id, t.name, COUNT(g.ID) AS images
				FROM {$t} t
				LEFT JOIN {$r} r ON r.gmedia_term_id = t.term_id
				LEFT JOIN {$g} g ON g.ID = r.gmedia_id AND g.mime_type LIKE %s
				WHERE t.taxonomy = %s
				GROUP BY t.term_id, t.name
				ORDER BY t.name",
				'image/%',
				'gmedia_album'
			)
		);
		// phpcs:enable
		return array(
			'images' => $images,
			'albums' => is_array( $albums ) ? $albums : array(),
		);
	}

	/**
	 * Bloc affiché sur la page Importer.
	 */
	public static function render_section() {
		if ( ! self::available() ) {
			return;
		}
		$sum  = self::summary();
		$base = self::base_dir();
		?>
		<div class="mg-gmedia card">
			<h2><?php esc_html_e( 'Importer depuis Gmedia', 'mesgalleries' ); ?></h2>
			<p>
				<?php
				printf(
					/* translators: 1: nombre d'images, 2: nombre d'albums */
					esc_html__( 'Gmedia est détecté sur ce site : %1$d image(s) dans %2$d album(s).', 'mesgalleries' ),
					(int) $sum['images'],
					count( $sum['albums'] )
				);
				?>
				<?php esc_html_e( 'Les photos sont copiées dans la médiathèque ; Gmedia et ses galeries ne sont pas modifiés.', 'mesgalleries' ); ?>
			</p>
			<?php if ( ! $base ) : ?>
				<div class="notice notice-error inline"><p><?php esc_html_e( 'Le dossier wp-content/grand-media est introuvable : les fichiers ne pourront pas être copiés.', 'mesgalleries' ); ?></p></div>
			<?php endif; ?>
			<form id="mg-gmedia-form" onsubmit="return false;">
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Quelles photos', 'mesgalleries' ); ?></th>
						<td>
							<fieldset>
								<legend class="screen-reader-text"><?php esc_html_e( 'Quelles photos', 'mesgalleries' ); ?></legend>
								<label><input type="radio" name="scope" value="all" checked> <?php esc_html_e( 'Toutes les images Gmedia', 'mesgalleries' ); ?></label><br>
								<label><input type="radio" name="scope" value="albums"> <?php esc_html_e( 'Seulement les albums cochés :', 'mesgalleries' ); ?></label>
							</fieldset>
							<?php if ( $sum['albums'] ) : ?>
								<ul class="mg-term-list mg-gmedia-albums">
									<?php foreach ( $sum['albums'] as $album ) : ?>
										<li><label><input type="checkbox" name="albums[]" value="<?php echo (int) $album->term_id; ?>"> <?php echo esc_html( $album->name ); ?> <span class="count">(<?php echo (int) $album->images; ?>)</span></label></li>
									<?php endforeach; ?>
								</ul>
							<?php endif; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Albums', 'mesgalleries' ); ?></th>
						<td>
							<label><input type="checkbox" name="album_folders" value="1" checked> <?php esc_html_e( 'Créer un dossier de la photothèque par album', 'mesgalleries' ); ?></label>
							<p>
								<label for="mg-gmedia-parent"><?php esc_html_e( 'Dans le dossier :', 'mesgalleries' ); ?></label>
								<select id="mg-gmedia-parent" name="parent">
									<option value="0"><?php esc_html_e( '— Racine de la photothèque —', 'mesgalleries' ); ?></option>
									<?php
									foreach ( Import::folder_options() as $fid => $label ) {
										printf( '<option value="%1$d">%2$s</option>', (int) $fid, esc_html( $label ) );
									}
									?>
								</select>
							</p>
							<label><input type="checkbox" name="album_galleries" value="1" checked> <?php esc_html_e( 'Créer une galerie MesGalleries par album (photos dans l’ordre de l’album)', 'mesgalleries' ); ?></label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Mots-clés', 'mesgalleries' ); ?></th>
						<td>
							<label><input type="checkbox" name="tags" value="1" checked> <?php esc_html_e( 'Reprendre les tags Gmedia comme mots-clés photo', 'mesgalleries' ); ?></label><br>
							<label><input type="checkbox" name="categories" value="1" checked> <?php esc_html_e( 'Reprendre aussi les catégories Gmedia comme mots-clés photo', 'mesgalleries' ); ?></label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Déjà importées', 'mesgalleries' ); ?></th>
						<td><label><input type="checkbox" name="update_existing" value="1" checked> <?php esc_html_e( 'Ne pas recopier les photos déjà importées, mais compléter leurs mots-clés, dossier et galeries', 'mesgalleries' ); ?></label></td>
					</tr>
				</table>
				<p>
					<button type="button" class="button" id="mg-gmedia-scan"><?php esc_html_e( 'Analyser', 'mesgalleries' ); ?></button>
					<button type="button" class="button button-primary" id="mg-gmedia-start" hidden></button>
				</p>
				<div id="mg-gmedia-status" class="mg-import-status" aria-live="polite"></div>
				<progress id="mg-gmedia-progress" class="mg-import-progress" max="100" value="0" hidden></progress>
				<ol id="mg-gmedia-log" class="mg-import-log"></ol>
			</form>
		</div>
		<?php
	}

	/* ---------------------------------------------------------------------
	 * AJAX
	 * ------------------------------------------------------------------ */

	/**
	 * Contrôle commun.
	 */
	private function check() {
		check_ajax_referer( self::NONCE, 'nonce' );
		if ( ! Import::can() || ! self::available() ) {
			wp_send_json_error( array( 'message' => __( 'Action non autorisée.', 'mesgalleries' ) ), 403 );
		}
	}

	/**
	 * Case cochée ?
	 *
	 * @param string $key Clé.
	 */
	private static function flag( string $key ): bool {
		return isset( $_POST[ $key ] ) && '1' === $_POST[ $key ]; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- vérifié dans check().
	}

	/**
	 * Prépare la liste des images à importer.
	 */
	public function ajax_scan() {
		global $wpdb;
		$this->check();

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- vérifié dans check().
		$scope  = isset( $_POST['scope'] ) && 'albums' === $_POST['scope'] ? 'albums' : 'all';
		$albums = isset( $_POST['albums'] ) ? array_values( array_filter( array_map( 'absint', (array) wp_unslash( $_POST['albums'] ) ) ) ) : array();
		$parent = isset( $_POST['parent'] ) ? absint( $_POST['parent'] ) : 0;
		// phpcs:enable
		if ( 'albums' === $scope && ! $albums ) {
			wp_send_json_error( array( 'message' => __( 'Cochez au moins un album.', 'mesgalleries' ) ), 400 );
		}

		$g = self::table( 'gmedia' );
		$r = self::table( 'gmedia_term_relationships' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- noms de tables internes, valeurs préparées.
		if ( 'albums' === $scope ) {
			$placeholders = implode( ',', array_fill( 0, count( $albums ), '%d' ) );
			$ids          = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT DISTINCT g.ID FROM {$g} g INNER JOIN {$r} r ON r.gmedia_id = g.ID
					WHERE g.mime_type LIKE %s AND r.gmedia_term_id IN ({$placeholders}) ORDER BY g.ID LIMIT %d",
					array_merge( array( 'image/%' ), $albums, array( self::MAX_ITEMS ) )
				)
			);
		} else {
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$g} WHERE mime_type LIKE %s ORDER BY ID LIMIT %d", 'image/%', self::MAX_ITEMS ) );
		}
		// phpcs:enable

		$opts = array(
			'album_folders'   => self::flag( 'album_folders' ),
			'album_galleries' => self::flag( 'album_galleries' ),
			'tags'            => self::flag( 'tags' ),
			'categories'      => self::flag( 'categories' ),
			'update_existing' => self::flag( 'update_existing' ),
			'parent'          => ( $parent && term_exists( $parent, PostTypes::FOLDER ) ) ? $parent : 0,
			'albums'          => 'albums' === $scope ? $albums : array(),
		);
		$token = wp_generate_password( 16, false );
		set_transient(
			self::key( $token ),
			array(
				'opts'  => $opts,
				'ids'   => array_values( array_map( 'intval', (array) $ids ) ),
				'map'   => array(), // album => [ [ordre, pièce jointe], … ].
				'names' => array(), // album => nom.
			),
			3 * HOUR_IN_SECONDS
		);
		wp_send_json_success(
			array(
				'token' => $token,
				'total' => count( $ids ),
			)
		);
	}

	/**
	 * Importe un lot.
	 */
	public function ajax_batch() {
		$this->check();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- vérifié dans check().
		$token  = isset( $_POST['token'] ) ? preg_replace( '/[^A-Za-z0-9]/', '', (string) wp_unslash( $_POST['token'] ) ) : '';
		$offset = isset( $_POST['offset'] ) ? absint( $_POST['offset'] ) : 0;
		// phpcs:enable
		$job = $token ? get_transient( self::key( $token ) ) : false;
		if ( ! is_array( $job ) ) {
			wp_send_json_error( array( 'message' => __( 'Session d’import expirée. Relancez l’analyse.', 'mesgalleries' ) ), 400 );
		}

		require_once ABSPATH . 'wp-admin/includes/image.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		if ( function_exists( 'wp_raise_memory_limit' ) ) {
			wp_raise_memory_limit( 'image' );
		}

		$total = count( $job['ids'] );
		$start = microtime( true );
		$out   = array();
		while ( $offset < $total && count( $out ) < self::BATCH_SIZE && ( microtime( true ) - $start ) < 10 ) {
			$gid = (int) $job['ids'][ $offset ];
			try {
				$res = self::import_one( $gid, $job );
			} catch ( \Throwable $e ) {
				$res = array( 'status' => 'error', 'message' => __( 'Erreur inattendue pendant le traitement de cette image (fichier trop lourd ou abîmé ?).', 'mesgalleries' ) );
			}
			$out[] = array_merge( array( 'file' => $res['label'] ?? ( '#' . $gid ) ), $res );
			++$offset;
		}

		$done      = $offset >= $total;
		$galleries = array();
		if ( $done ) {
			if ( $job['opts']['album_galleries'] ) {
				$galleries = self::build_galleries( $job );
			}
			delete_transient( self::key( $token ) );
		} else {
			set_transient( self::key( $token ), $job, 3 * HOUR_IN_SECONDS );
		}

		wp_send_json_success(
			array(
				'offset'    => $offset,
				'total'     => $total,
				'done'      => $done,
				'results'   => $out,
				'galleries' => $galleries,
			)
		);
	}

	/**
	 * Clé de la session d'import.
	 *
	 * @param string $token Jeton.
	 */
	private static function key( string $token ): string {
		return 'mg_gm_' . get_current_user_id() . '_' . $token;
	}

	/* ---------------------------------------------------------------------
	 * Import d'une image
	 * ------------------------------------------------------------------ */

	/**
	 * Importe (ou complète) une image Gmedia.
	 *
	 * @param int   $gid Identifiant Gmedia.
	 * @param array $job Session (modifiée : correspondance des albums).
	 */
	private static function import_one( int $gid, array &$job ): array {
		global $wpdb;
		$g = self::table( 'gmedia' );
		$t = self::table( 'gmedia_term' );
		$r = self::table( 'gmedia_term_relationships' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- noms de tables internes.
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$g} WHERE ID = %d", $gid ) );
		$terms = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT t.term_id, t.name, t.taxonomy, r.gmedia_order FROM {$r} r INNER JOIN {$t} t ON t.term_id = r.gmedia_term_id WHERE r.gmedia_id = %d",
				$gid
			)
		);
		// phpcs:enable
		if ( ! $row ) {
			return array( 'status' => 'error', 'message' => __( 'Image introuvable dans Gmedia.', 'mesgalleries' ) );
		}
		$name  = wp_basename( (string) $row->gmuid );
		$label = $name . ( '' !== trim( (string) $row->title ) ? ' — ' . wp_strip_all_tags( $row->title ) : '' );
		$opts  = $job['opts'];

		// Mots-clés et album.
		$tags  = array();
		$album = null;
		foreach ( (array) $terms as $term ) {
			$tname = wp_specialchars_decode( wp_strip_all_tags( (string) $term->name ), ENT_QUOTES );
			if ( 'gmedia_tag' === $term->taxonomy && $opts['tags'] ) {
				$tags[] = $tname;
			} elseif ( 'gmedia_category' === $term->taxonomy && $opts['categories'] ) {
				$tags[] = $tname;
			} elseif ( 'gmedia_album' === $term->taxonomy && null === $album ) {
				if ( ! $opts['albums'] || in_array( (int) $term->term_id, $opts['albums'], true ) ) {
					$album = $term;
				}
			}
		}
		$tags = BulkTags::parse_names( implode( ',', str_replace( ',', ' ', $tags ) ) );

		// Déjà importée ?
		$existing = self::find_existing( $gid );
		if ( $existing ) {
			if ( ! $opts['update_existing'] ) {
				if ( $album ) {
					$job['names'][ (int) $album->term_id ] = wp_specialchars_decode( wp_strip_all_tags( (string) $album->name ), ENT_QUOTES );
					$job['map'][ (int) $album->term_id ][] = array( (int) $album->gmedia_order, $existing );
				}
				return array( 'status' => 'skipped', 'label' => $label, 'message' => __( 'Déjà importée.', 'mesgalleries' ) );
			}
			self::attach_terms( $existing, $tags, $album, $opts, $job );
			return array( 'status' => 'tagged', 'label' => $label, 'id' => $existing );
		}

		// Fichier : original si Gmedia l'a gardé, sinon la version web.
		$base = self::base_dir();
		$src  = null;
		if ( $base && '' !== $name ) {
			foreach ( array( 'image/original/', 'image/' ) as $sub ) {
				$candidate = realpath( $base . '/' . $sub . $name );
				if ( $candidate && 0 === strpos( wp_normalize_path( $candidate ), $base . '/' ) && is_file( $candidate ) && is_readable( $candidate ) ) {
					$src = wp_normalize_path( $candidate );
					break;
				}
			}
		}
		if ( ! $src ) {
			return array( 'status' => 'error', 'label' => $label, 'message' => __( 'Fichier introuvable dans wp-content/grand-media.', 'mesgalleries' ) );
		}
		$check = wp_check_filetype_and_ext( $src, $name );
		$mime  = $check['type'] ? $check['type'] : wp_get_image_mime( $src );
		if ( ! $mime || 0 !== strpos( (string) $mime, 'image/' ) || ! @getimagesize( $src ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			return array( 'status' => 'error', 'label' => $label, 'message' => __( 'Ce fichier n’est pas une image valide.', 'mesgalleries' ) );
		}

		// Copie dans le dossier des médias du mois de la photo Gmedia.
		$time    = ( $row->date && '0000-00-00 00:00:00' !== $row->date ) ? mysql2date( 'Y/m', $row->date ) : null;
		$uploads = wp_upload_dir( $time );
		if ( ! empty( $uploads['error'] ) ) {
			return array( 'status' => 'error', 'label' => $label, 'message' => $uploads['error'] );
		}
		$dest = wp_normalize_path( $uploads['path'] . '/' . wp_unique_filename( $uploads['path'], sanitize_file_name( $name ) ) );
		if ( ! @copy( $src, $dest ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			return array( 'status' => 'error', 'label' => $label, 'message' => __( 'Copie impossible (droits d’écriture ?).', 'mesgalleries' ) );
		}
		$stat = stat( dirname( $dest ) );
		chmod( $dest, $stat['mode'] & 0000666 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod

		$title = trim( wp_strip_all_tags( (string) $row->title ) );
		$title = '' !== $title ? $title : trim( preg_replace( '/[_\-.]+/', ' ', pathinfo( $name, PATHINFO_FILENAME ) ) );
		$desc  = wp_kses_post( (string) $row->description );
		$post  = array(
			'post_mime_type' => $mime,
			'post_title'     => sanitize_text_field( $title ),
			'post_excerpt'   => trim( wp_strip_all_tags( $desc ) ),
			'post_content'   => $desc,
			'post_status'    => 'inherit',
			'post_author'    => ( $row->author && get_userdata( (int) $row->author ) ) ? (int) $row->author : get_current_user_id(),
		);
		if ( $time ) {
			$post['post_date']     = $row->date;
			$post['post_date_gmt'] = get_gmt_from_date( $row->date );
		}
		$id = wp_insert_attachment( wp_slash( $post ), $dest, 0, true );
		if ( is_wp_error( $id ) ) {
			wp_delete_file( $dest );
			return array( 'status' => 'error', 'label' => $label, 'message' => $id->get_error_message() );
		}
		$meta = wp_generate_attachment_metadata( $id, $dest );
		if ( is_array( $meta ) ) {
			wp_update_attachment_metadata( $id, $meta );
		}
		update_post_meta( $id, '_wp_attachment_image_alt', sanitize_text_field( $title ) );
		update_post_meta( $id, self::META_ID, $gid );
		$link = esc_url_raw( (string) $row->link, array( 'http', 'https' ) );
		if ( '' !== $link ) {
			update_post_meta( $id, MediaFields::META_URL, $link );
		}
		self::attach_terms( (int) $id, $tags, $album, $opts, $job );
		return array( 'status' => 'imported', 'label' => $label, 'id' => (int) $id );
	}

	/**
	 * Mots-clés, photothèque, dossier d'album, mémorisation pour la galerie d'album.
	 *
	 * @param int         $id    Pièce jointe.
	 * @param string[]    $tags  Mots-clés.
	 * @param object|null $album Album Gmedia.
	 * @param array       $opts  Options.
	 * @param array       $job   Session (par référence).
	 */
	private static function attach_terms( int $id, array $tags, $album, array $opts, array &$job ) {
		if ( $tags ) {
			BulkTags::apply( array( $id ), $tags, 'add' );
		}
		update_post_meta( $id, Library::META, '1' );
		if ( $album ) {
			$aname = wp_specialchars_decode( wp_strip_all_tags( (string) $album->name ), ENT_QUOTES );
			if ( $opts['album_folders'] ) {
				$folder = Library::folder_path( array( $aname ), (int) $opts['parent'] );
				if ( $folder ) {
					wp_set_object_terms( $id, array( $folder ), PostTypes::FOLDER );
				}
			}
			$aid                     = (int) $album->term_id;
			$job['names'][ $aid ]    = $aname;
			$job['map'][ $aid ][]    = array( (int) $album->gmedia_order, $id );
		}
	}

	/**
	 * Pièce jointe déjà créée pour cet identifiant Gmedia.
	 *
	 * @param int $gid Identifiant Gmedia.
	 */
	private static function find_existing( int $gid ): int {
		$found = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'any',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_key'       => self::META_ID, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'     => $gid, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);
		return $found ? (int) $found[0] : 0;
	}

	/**
	 * Crée ou complète une galerie par album, dans l'ordre de l'album.
	 *
	 * @param array $job Session.
	 * @return array<int,array{title:string,url:string,count:int}>
	 */
	private static function build_galleries( array $job ): array {
		$type = get_post_type_object( PostTypes::GALLERY );
		if ( ! $type || ! current_user_can( $type->cap->create_posts ) ) {
			return array();
		}
		$out = array();
		foreach ( $job['map'] as $album_id => $pairs ) {
			usort(
				$pairs,
				static function ( $a, $b ) {
					return $a[0] === $b[0] ? $a[1] <=> $b[1] : $a[0] <=> $b[0];
				}
			);
			$items = array_values( array_unique( array_map( 'intval', array_column( $pairs, 1 ) ) ) );

			$existing = get_posts(
				array(
					'post_type'      => PostTypes::GALLERY,
					'post_status'    => 'any',
					'posts_per_page' => 1,
					'fields'         => 'ids',
					'meta_key'       => self::META_ALBUM, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
					'meta_value'     => (int) $album_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				)
			);
			if ( $existing ) {
				$gallery = (int) $existing[0];
				$items   = array_values( array_unique( array_merge( Source::items( $gallery ), $items ) ) );
			} else {
				$gallery = wp_insert_post(
					array(
						'post_type'   => PostTypes::GALLERY,
						'post_status' => 'publish',
						'post_title'  => $job['names'][ $album_id ] ?? sprintf( 'Album Gmedia %d', $album_id ),
					),
					true
				);
				if ( is_wp_error( $gallery ) ) {
					continue;
				}
				update_post_meta( $gallery, self::META_ALBUM, (int) $album_id );
			}
			update_post_meta( $gallery, Source::META_ITEMS, $items );
			Warmup::schedule( (int) $gallery, 30 );
			$out[] = array(
				'title' => get_the_title( $gallery ),
				'url'   => get_edit_post_link( $gallery, 'raw' ),
				'count' => count( $items ),
			);
		}
		return $out;
	}
}
