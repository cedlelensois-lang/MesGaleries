<?php
/**
 * Import depuis NextGEN Gallery (Imagely).
 *
 * NextGEN range ses galeries dans {prefix}ngg_gallery (colonne « path », ex. /wp-content/gallery/nom),
 * ses photos dans {prefix}ngg_pictures (filename, alttext, description, imagedate, exclude, sortorder),
 * ses albums dans {prefix}ngg_album (sortorder = liste des galeries) et ses tags dans la
 * taxonomie WordPress « ngg_tag » (object_id = identifiant de la photo NextGEN).
 *
 * Ce qui est repris : fichier (la copie de sauvegarde d'origine « _backup » si elle existe),
 * titre (texte alternatif), description, texte alternatif, date, tags, ordre de la galerie.
 * Chaque galerie NextGEN devient un dossier de la photothèque (rangé sous le nom de son album,
 * en option) et une galerie MesGalleries dans le même ordre.
 *
 * NextGEN n'est ni modifié ni désactivé : ses fichiers sont copiés, jamais déplacés.
 * Fonctionne aussi si NextGEN est déjà désactivé (lecture directe de ses tables).
 *
 * @package MesGalleries
 */

namespace MesGalleries;

defined( 'ABSPATH' ) || exit;

/**
 * Import NextGEN.
 */
class Nextgen {

	const NONCE       = 'mesgalleries_ngg';
	const META_ID     = '_mg_ngg_id';
	const META_GAL    = '_mg_ngg_gallery';
	const BATCH_SIZE  = 2;
	const MAX_ITEMS   = 20000;

	/**
	 * Hooks.
	 */
	public function __construct() {
		add_action( 'wp_ajax_mesgalleries_ngg_scan', array( $this, 'ajax_scan' ) );
		add_action( 'wp_ajax_mesgalleries_ngg_batch', array( $this, 'ajax_batch' ) );
	}

	/**
	 * Nom complet d'une table NextGEN.
	 *
	 * @param string $name Nom court.
	 */
	private static function table( string $name ): string {
		global $wpdb;
		return $wpdb->prefix . $name;
	}

	/**
	 * Les tables NextGEN existent-elles ?
	 */
	public static function available(): bool {
		global $wpdb;
		static $found = null;
		if ( null === $found ) {
			$table = self::table( 'ngg_pictures' );
			$found = $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		return $found;
	}

	/**
	 * Galeries NextGEN (avec nombre d'images) et album de chaque galerie.
	 */
	public static function summary(): array {
		global $wpdb;
		$g = self::table( 'ngg_gallery' );
		$p = self::table( 'ngg_pictures' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- noms de tables internes, aucune donnée externe.
		$galleries = $wpdb->get_results(
			"SELECT g.gid, g.title, g.name, COUNT(p.pid) AS images
			FROM {$g} g LEFT JOIN {$p} p ON p.galleryid = g.gid
			GROUP BY g.gid, g.title, g.name ORDER BY g.title"
		);
		$images    = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$p}" );
		// phpcs:enable
		return array(
			'images'    => $images,
			'galleries' => is_array( $galleries ) ? $galleries : array(),
		);
	}

	/**
	 * Album de chaque galerie (gid => nom d'album), d'après {prefix}ngg_album.
	 *
	 * @return array<int,string>
	 */
	private static function album_names(): array {
		global $wpdb;
		$a     = self::table( 'ngg_album' );
		$exist = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $a ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( $a !== $exist ) {
			return array();
		}
		$rows = $wpdb->get_results( "SELECT name, sortorder FROM {$a}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$out  = array();
		foreach ( (array) $rows as $row ) {
			foreach ( self::decode_list( (string) $row->sortorder ) as $entry ) {
				// Les sous-albums sont notés « a12 » : on ne garde que les galeries (nombres).
				if ( is_numeric( $entry ) && ! isset( $out[ (int) $entry ] ) ) {
					$out[ (int) $entry ] = wp_specialchars_decode( wp_strip_all_tags( (string) $row->name ), ENT_QUOTES );
				}
			}
		}
		return $out;
	}

	/**
	 * Décode la liste des galeries d'un album (sérialisée, JSON, ou JSON en base64 selon la version).
	 * Aucun objet PHP n'est jamais reconstruit.
	 *
	 * @param string $raw Valeur brute.
	 */
	private static function decode_list( string $raw ): array {
		$raw = trim( $raw );
		if ( '' === $raw ) {
			return array();
		}
		if ( preg_match( '/^a:\d+:\{/', $raw ) ) {
			$val = @unserialize( $raw, array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize
			return is_array( $val ) ? array_values( $val ) : array();
		}
		$json = json_decode( $raw, true );
		if ( ! is_array( $json ) ) {
			$decoded = base64_decode( $raw, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
			$json    = false !== $decoded ? json_decode( $decoded, true ) : null;
		}
		return is_array( $json ) ? array_values( $json ) : array();
	}

	/**
	 * Bloc affiché sur la page Importer.
	 */
	public static function render_section() {
		if ( ! self::available() ) {
			return;
		}
		$sum = self::summary();
		?>
		<div class="mg-gmedia mg-migrate card">
			<h2><?php esc_html_e( 'Importer depuis NextGEN Gallery (Imagely)', 'mesgalleries' ); ?></h2>
			<p>
				<?php
				printf(
					/* translators: 1: nombre d'images, 2: nombre de galeries */
					esc_html__( 'NextGEN est détecté sur ce site : %1$d image(s) dans %2$d galerie(s).', 'mesgalleries' ),
					(int) $sum['images'],
					count( $sum['galleries'] )
				);
				?>
				<?php esc_html_e( 'Les photos sont copiées dans la médiathèque ; NextGEN et ses galeries ne sont pas modifiés.', 'mesgalleries' ); ?>
			</p>
			<form id="mg-ngg-form" onsubmit="return false;">
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Quelles photos', 'mesgalleries' ); ?></th>
						<td>
							<fieldset>
								<legend class="screen-reader-text"><?php esc_html_e( 'Quelles photos', 'mesgalleries' ); ?></legend>
								<label><input type="radio" name="scope" value="all" checked> <?php esc_html_e( 'Toutes les galeries NextGEN', 'mesgalleries' ); ?></label><br>
								<label><input type="radio" name="scope" value="some"> <?php esc_html_e( 'Seulement les galeries cochées :', 'mesgalleries' ); ?></label>
							</fieldset>
							<?php if ( $sum['galleries'] ) : ?>
								<ul class="mg-term-list mg-gmedia-albums">
									<?php foreach ( $sum['galleries'] as $gal ) : ?>
										<li><label><input type="checkbox" name="galleries[]" value="<?php echo (int) $gal->gid; ?>"> <?php echo esc_html( '' !== $gal->title ? $gal->title : $gal->name ); ?> <span class="count">(<?php echo (int) $gal->images; ?>)</span></label></li>
									<?php endforeach; ?>
								</ul>
							<?php endif; ?>
							<label><input type="checkbox" name="skip_excluded" value="1"> <?php esc_html_e( 'Ignorer les photos masquées (« exclues ») dans NextGEN', 'mesgalleries' ); ?></label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Galeries', 'mesgalleries' ); ?></th>
						<td>
							<label><input type="checkbox" name="folders" value="1" checked> <?php esc_html_e( 'Créer un dossier de la photothèque par galerie', 'mesgalleries' ); ?></label><br>
							<label><input type="checkbox" name="album_parent" value="1" checked> <?php esc_html_e( 'Ranger ces dossiers sous le nom de leur album NextGEN', 'mesgalleries' ); ?></label>
							<p>
								<label for="mg-ngg-parent"><?php esc_html_e( 'Dans le dossier :', 'mesgalleries' ); ?></label>
								<select id="mg-ngg-parent" name="parent">
									<option value="0"><?php esc_html_e( '— Racine de la photothèque —', 'mesgalleries' ); ?></option>
									<?php
									foreach ( Import::folder_options() as $fid => $label ) {
										printf( '<option value="%1$d">%2$s</option>', (int) $fid, esc_html( $label ) );
									}
									?>
								</select>
							</p>
							<label><input type="checkbox" name="galleries_create" value="1" checked> <?php esc_html_e( 'Créer une galerie MesGalleries par galerie NextGEN (même ordre)', 'mesgalleries' ); ?></label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Mots-clés', 'mesgalleries' ); ?></th>
						<td><label><input type="checkbox" name="tags" value="1" checked> <?php esc_html_e( 'Reprendre les tags NextGEN comme mots-clés photo', 'mesgalleries' ); ?></label></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Déjà importées', 'mesgalleries' ); ?></th>
						<td><label><input type="checkbox" name="update_existing" value="1" checked> <?php esc_html_e( 'Ne pas recopier les photos déjà importées, mais compléter leurs mots-clés, dossier et galeries', 'mesgalleries' ); ?></label></td>
					</tr>
				</table>
				<p>
					<button type="button" class="button" id="mg-ngg-scan"><?php esc_html_e( 'Analyser', 'mesgalleries' ); ?></button>
					<button type="button" class="button button-primary" id="mg-ngg-start" hidden></button>
				</p>
				<div id="mg-ngg-status" class="mg-import-status" aria-live="polite"></div>
				<progress id="mg-ngg-progress" class="mg-import-progress" max="100" value="0" hidden></progress>
				<ol id="mg-ngg-log" class="mg-import-log"></ol>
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
	 * Prépare la liste des photos à importer.
	 */
	public function ajax_scan() {
		global $wpdb;
		$this->check();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- vérifié dans check().
		$some      = isset( $_POST['scope'] ) && 'some' === $_POST['scope'];
		$galleries = isset( $_POST['galleries'] ) ? array_values( array_filter( array_map( 'absint', (array) wp_unslash( $_POST['galleries'] ) ) ) ) : array();
		$parent    = isset( $_POST['parent'] ) ? absint( $_POST['parent'] ) : 0;
		// phpcs:enable
		if ( $some && ! $galleries ) {
			wp_send_json_error( array( 'message' => __( 'Cochez au moins une galerie.', 'mesgalleries' ) ), 400 );
		}

		$p     = self::table( 'ngg_pictures' );
		$where = self::flag( 'skip_excluded' ) ? ' AND exclude = 0' : '';
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- noms de tables internes, valeurs préparées.
		if ( $some ) {
			$ph  = implode( ',', array_fill( 0, count( $galleries ), '%d' ) );
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT pid FROM {$p} WHERE galleryid IN ({$ph}){$where} ORDER BY galleryid, sortorder, pid LIMIT %d", array_merge( $galleries, array( self::MAX_ITEMS ) ) ) );
		} else {
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT pid FROM {$p} WHERE 1=1{$where} ORDER BY galleryid, sortorder, pid LIMIT %d", self::MAX_ITEMS ) );
		}
		// phpcs:enable

		$opts  = array(
			'folders'          => self::flag( 'folders' ),
			'album_parent'     => self::flag( 'album_parent' ),
			'galleries_create' => self::flag( 'galleries_create' ),
			'tags'             => self::flag( 'tags' ),
			'update_existing'  => self::flag( 'update_existing' ),
			'parent'           => ( $parent && term_exists( $parent, PostTypes::FOLDER ) ) ? $parent : 0,
		);
		$token = wp_generate_password( 16, false );
		set_transient(
			self::key( $token ),
			array(
				'opts'   => $opts,
				'ids'    => array_values( array_map( 'intval', (array) $ids ) ),
				'map'    => array(), // galerie NextGEN => [ [ordre, pid, pièce jointe], … ].
				'names'  => array(), // galerie NextGEN => titre.
				'albums' => self::album_names(),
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
			$pid = (int) $job['ids'][ $offset ];
			try {
				$res = self::import_one( $pid, $job );
			} catch ( \Throwable $e ) {
				$res = array( 'status' => 'error', 'message' => __( 'Erreur inattendue pendant le traitement de cette image (fichier trop lourd ou abîmé ?).', 'mesgalleries' ) );
			}
			$out[] = array_merge( array( 'file' => $res['label'] ?? ( '#' . $pid ) ), $res );
			++$offset;
		}

		$done      = $offset >= $total;
		$galleries = array();
		if ( $done ) {
			if ( $job['opts']['galleries_create'] ) {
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
		return 'mg_ngg_' . get_current_user_id() . '_' . $token;
	}

	/* ---------------------------------------------------------------------
	 * Import d'une photo
	 * ------------------------------------------------------------------ */

	/**
	 * Tags NextGEN d'une photo (lecture directe : marche même si NextGEN est désactivé).
	 *
	 * @param int $pid Photo NextGEN.
	 * @return string[]
	 */
	private static function tags_of( int $pid ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$names = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT t.name FROM {$wpdb->terms} t
				INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id
				INNER JOIN {$wpdb->term_relationships} tr ON tr.term_taxonomy_id = tt.term_taxonomy_id
				WHERE tt.taxonomy = %s AND tr.object_id = %d",
				'ngg_tag',
				$pid
			)
		);
		return array_map(
			static function ( $n ) {
				return str_replace( ',', ' ', wp_specialchars_decode( wp_strip_all_tags( (string) $n ), ENT_QUOTES ) );
			},
			(array) $names
		);
	}

	/**
	 * Importe (ou complète) une photo NextGEN.
	 *
	 * @param int   $pid Photo NextGEN.
	 * @param array $job Session (modifiée : correspondance des galeries).
	 */
	private static function import_one( int $pid, array &$job ): array {
		global $wpdb;
		$p = self::table( 'ngg_pictures' );
		$g = self::table( 'ngg_gallery' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT p.*, g.path, g.title AS gtitle, g.name AS gname FROM {$p} p LEFT JOIN {$g} g ON g.gid = p.galleryid WHERE p.pid = %d", $pid ) );
		if ( ! $row ) {
			return array( 'status' => 'error', 'message' => __( 'Photo introuvable dans NextGEN.', 'mesgalleries' ) );
		}
		$opts   = $job['opts'];
		$name   = wp_basename( (string) $row->filename );
		$alt    = trim( wp_specialchars_decode( wp_strip_all_tags( (string) $row->alttext ), ENT_QUOTES ) );
		$label  = $name . ( '' !== $alt && $alt !== pathinfo( $name, PATHINFO_FILENAME ) ? ' — ' . $alt : '' );
		$gid    = (int) $row->galleryid;
		$gtitle = trim( wp_specialchars_decode( wp_strip_all_tags( (string) ( '' !== (string) $row->gtitle ? $row->gtitle : $row->gname ) ), ENT_QUOTES ) );
		$tags   = $opts['tags'] ? BulkTags::parse_names( implode( ',', self::tags_of( $pid ) ) ) : array();

		$existing = self::find_existing( $pid );
		if ( $existing ) {
			if ( $opts['update_existing'] ) {
				self::attach( $existing, $tags, $gid, $gtitle, (int) $row->sortorder, $pid, $job );
				return array( 'status' => 'tagged', 'label' => $label, 'id' => $existing );
			}
			self::remember( $existing, $gid, $gtitle, (int) $row->sortorder, $pid, $job );
			return array( 'status' => 'skipped', 'label' => $label, 'message' => __( 'Déjà importée.', 'mesgalleries' ) );
		}

		// Dossier de la galerie : chemin relatif à la racine de WordPress, sans en sortir.
		$root = realpath( ABSPATH );
		$dir  = $root ? realpath( $root . '/' . ltrim( wp_normalize_path( (string) $row->path ), '/' ) ) : false;
		$src  = null;
		if ( $root && $dir && '' !== $name ) {
			$root = untrailingslashit( wp_normalize_path( $root ) );
			$dir  = untrailingslashit( wp_normalize_path( $dir ) );
			if ( 0 === strpos( $dir . '/', $root . '/' ) ) {
				// La sauvegarde « _backup » est l'original d'avant redimensionnement par NextGEN.
				foreach ( array( $name . '_backup', $name ) as $candidate ) {
					$path = realpath( $dir . '/' . $candidate );
					if ( $path && 0 === strpos( wp_normalize_path( $path ), $dir . '/' ) && is_file( $path ) && is_readable( $path ) && @getimagesize( $path ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
						$src = wp_normalize_path( $path );
						break;
					}
				}
			}
		}
		if ( ! $src ) {
			return array( 'status' => 'error', 'label' => $label, 'message' => __( 'Fichier introuvable dans le dossier de la galerie NextGEN.', 'mesgalleries' ) );
		}
		$check = wp_check_filetype_and_ext( $src, $name ); // Type d'après le vrai nom, contenu vérifié.
		$mime  = $check['type'] ? $check['type'] : wp_get_image_mime( $src );
		if ( ! $mime || 0 !== strpos( (string) $mime, 'image/' ) ) {
			return array( 'status' => 'error', 'label' => $label, 'message' => __( 'Ce fichier n’est pas une image valide.', 'mesgalleries' ) );
		}

		$date    = ( $row->imagedate && '0000-00-00 00:00:00' !== $row->imagedate ) ? (string) $row->imagedate : '';
		$uploads = wp_upload_dir( '' !== $date ? mysql2date( 'Y/m', $date ) : null );
		if ( ! empty( $uploads['error'] ) ) {
			return array( 'status' => 'error', 'label' => $label, 'message' => $uploads['error'] );
		}
		$dest = wp_normalize_path( $uploads['path'] . '/' . wp_unique_filename( $uploads['path'], sanitize_file_name( $name ) ) );
		if ( ! @copy( $src, $dest ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			return array( 'status' => 'error', 'label' => $label, 'message' => __( 'Copie impossible (droits d’écriture ?).', 'mesgalleries' ) );
		}
		$stat = stat( dirname( $dest ) );
		chmod( $dest, $stat['mode'] & 0000666 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod

		$title = '' !== $alt ? $alt : trim( preg_replace( '/[_\-.]+/', ' ', pathinfo( $name, PATHINFO_FILENAME ) ) );
		$desc  = wp_kses_post( wp_specialchars_decode( (string) $row->description, ENT_QUOTES ) );
		$post  = array(
			'post_mime_type' => $mime,
			'post_title'     => sanitize_text_field( $title ),
			'post_excerpt'   => trim( wp_strip_all_tags( $desc ) ),
			'post_content'   => $desc,
			'post_status'    => 'inherit',
		);
		if ( '' !== $date ) {
			$post['post_date']     = $date;
			$post['post_date_gmt'] = get_gmt_from_date( $date );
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
		update_post_meta( $id, '_wp_attachment_image_alt', sanitize_text_field( '' !== $alt ? $alt : $title ) );
		update_post_meta( $id, self::META_ID, $pid );
		self::attach( (int) $id, $tags, $gid, $gtitle, (int) $row->sortorder, $pid, $job );
		return array( 'status' => 'imported', 'label' => $label, 'id' => (int) $id );
	}

	/**
	 * Mots-clés, photothèque, dossier de galerie.
	 *
	 * @param int      $id     Pièce jointe.
	 * @param string[] $tags   Mots-clés.
	 * @param int      $gid    Galerie NextGEN.
	 * @param string   $gtitle Titre de la galerie NextGEN.
	 * @param int      $order  Ordre dans la galerie.
	 * @param int      $pid    Photo NextGEN.
	 * @param array    $job    Session (par référence).
	 */
	private static function attach( int $id, array $tags, int $gid, string $gtitle, int $order, int $pid, array &$job ) {
		$opts = $job['opts'];
		if ( $tags ) {
			BulkTags::apply( array( $id ), $tags, 'add' );
		}
		update_post_meta( $id, Library::META, '1' );
		if ( $gid && $opts['folders'] && '' !== $gtitle ) {
			$path = array( $gtitle );
			if ( $opts['album_parent'] && ! empty( $job['albums'][ $gid ] ) ) {
				array_unshift( $path, $job['albums'][ $gid ] );
			}
			$folder = Library::folder_path( $path, (int) $opts['parent'] );
			if ( $folder ) {
				wp_set_object_terms( $id, array( $folder ), PostTypes::FOLDER );
			}
		}
		self::remember( $id, $gid, $gtitle, $order, $pid, $job );
	}

	/**
	 * Mémorise la place de la photo pour la galerie MesGalleries correspondante.
	 *
	 * @param int    $id     Pièce jointe.
	 * @param int    $gid    Galerie NextGEN.
	 * @param string $gtitle Titre.
	 * @param int    $order  Ordre.
	 * @param int    $pid    Photo NextGEN.
	 * @param array  $job    Session (par référence).
	 */
	private static function remember( int $id, int $gid, string $gtitle, int $order, int $pid, array &$job ) {
		if ( ! $gid ) {
			return;
		}
		$job['names'][ $gid ] = '' !== $gtitle ? $gtitle : sprintf( 'Galerie NextGEN %d', $gid );
		$job['map'][ $gid ][] = array( $order, $pid, $id );
	}

	/**
	 * Pièce jointe déjà créée pour cette photo NextGEN.
	 *
	 * @param int $pid Photo NextGEN.
	 */
	private static function find_existing( int $pid ): int {
		$found = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'any',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_key'       => self::META_ID, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'     => $pid, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);
		return $found ? (int) $found[0] : 0;
	}

	/**
	 * Crée ou complète une galerie MesGalleries par galerie NextGEN, dans le même ordre.
	 *
	 * @param array $job Session.
	 */
	private static function build_galleries( array $job ): array {
		$type = get_post_type_object( PostTypes::GALLERY );
		if ( ! $type || ! current_user_can( $type->cap->create_posts ) ) {
			return array();
		}
		$out = array();
		foreach ( $job['map'] as $gid => $rows ) {
			usort(
				$rows,
				static function ( $a, $b ) {
					return $a[0] === $b[0] ? $a[1] <=> $b[1] : $a[0] <=> $b[0];
				}
			);
			$items    = array_values( array_unique( array_map( 'intval', array_column( $rows, 2 ) ) ) );
			$existing = get_posts(
				array(
					'post_type'      => PostTypes::GALLERY,
					'post_status'    => 'any',
					'posts_per_page' => 1,
					'fields'         => 'ids',
					'meta_key'       => self::META_GAL, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
					'meta_value'     => (int) $gid, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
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
						'post_title'  => $job['names'][ $gid ],
					),
					true
				);
				if ( is_wp_error( $gallery ) ) {
					continue;
				}
				update_post_meta( $gallery, self::META_GAL, (int) $gid );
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
