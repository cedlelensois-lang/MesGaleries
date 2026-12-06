<?php
/**
 * Import de photos depuis un dossier du serveur vers la médiathèque.
 *
 * - Fichiers déjà dans wp-content/uploads : enregistrés sur place (pas de copie).
 * - Fichiers ailleurs (FTP, TNG, Gmedia, NextGEN…) : copiés dans uploads/AAAA/MM.
 * - Mots-clés possibles : noms de dossiers, mots-clés IPTC (Lightroom…), mots-clés saisis.
 * - Traitement par petits lots en AJAX pour éviter les dépassements de délai.
 *
 * Réservé aux administrateurs (manage_options + upload_files).
 *
 * @package MesGalleries
 */

namespace MesGalleries;

defined( 'ABSPATH' ) || exit;

/**
 * Import.
 */
class Import {

	const NONCE      = 'mesgalleries_import';
	const PAGE       = 'mesgalleries-import';
	const MAX_SCAN   = 5000;
	const BATCH_SIZE = 2;
	const EXTENSIONS = array( 'jpg', 'jpeg', 'jpe', 'png', 'gif', 'webp', 'avif' );
	const META_SRC   = '_mg_import_src';

	/**
	 * Hooks.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'wp_ajax_mesgalleries_import_browse', array( $this, 'ajax_browse' ) );
		add_action( 'wp_ajax_mesgalleries_import_scan', array( $this, 'ajax_scan' ) );
		add_action( 'wp_ajax_mesgalleries_import_batch', array( $this, 'ajax_batch' ) );
	}

	/**
	 * Droit requis.
	 */
	public static function can(): bool {
		return current_user_can( 'manage_options' ) && current_user_can( 'upload_files' );
	}

	/**
	 * Dossiers racines autorisés.
	 *
	 * Pour autoriser un dossier situé hors de WordPress (ex. TNG installé à côté) :
	 * add_filter( 'mesgalleries_import_roots', function ( $roots ) {
	 *     $roots['tng'] = array( 'label' => 'TNG', 'path' => '/chemin/vers/tng/photos' );
	 *     return $roots;
	 * } );
	 *
	 * @return array<string,array{label:string,path:string}>
	 */
	public static function roots(): array {
		$uploads = wp_upload_dir( null, false );
		$roots   = array(
			'wordpress' => array(
				'label' => __( 'Dossier du site WordPress', 'mesgalleries' ),
				'path'  => ABSPATH,
			),
			'uploads'   => array(
				'label' => __( 'Dossier des médias (uploads)', 'mesgalleries' ),
				'path'  => $uploads['basedir'],
			),
		);
		$roots = (array) apply_filters( 'mesgalleries_import_roots', $roots );
		$out   = array();
		foreach ( $roots as $key => $root ) {
			$key  = sanitize_key( (string) $key );
			$path = isset( $root['path'] ) ? realpath( (string) $root['path'] ) : false;
			if ( $key && $path && is_dir( $path ) && is_readable( $path ) ) {
				$out[ $key ] = array(
					'label' => (string) ( $root['label'] ?? $key ),
					'path'  => untrailingslashit( wp_normalize_path( $path ) ),
				);
			}
		}
		return $out;
	}

	/**
	 * Résout un chemin relatif sous une racine, en refusant toute sortie de la racine.
	 *
	 * @param string $root_key Racine.
	 * @param string $rel      Chemin relatif.
	 * @return string|null Chemin absolu normalisé.
	 */
	private static function resolve( string $root_key, string $rel ): ?string {
		$roots = self::roots();
		if ( ! isset( $roots[ $root_key ] ) ) {
			return null;
		}
		$root = $roots[ $root_key ]['path'];
		$rel  = ltrim( wp_normalize_path( $rel ), '/' );
		if ( preg_match( '#(^|/)\.\.(/|$)#', $rel ) || false !== strpos( $rel, "\0" ) ) {
			return null;
		}
		$real = realpath( '' === $rel ? $root : $root . '/' . $rel );
		if ( ! $real ) {
			return null;
		}
		$real = wp_normalize_path( $real );
		if ( $real !== $root && 0 !== strpos( $real, $root . '/' ) ) {
			return null;
		}
		return $real;
	}

	/**
	 * Chemin relatif à la racine.
	 *
	 * @param string $root_key Racine.
	 * @param string $abs      Chemin absolu.
	 */
	private static function relative( string $root_key, string $abs ): string {
		$root = self::roots()[ $root_key ]['path'];
		return ltrim( substr( wp_normalize_path( $abs ), strlen( $root ) ), '/' );
	}

	/**
	 * Noms de dossiers ignorés (miniatures d'autres extensions, caches…).
	 *
	 * @param string $raw Liste séparée par des virgules.
	 */
	private static function ignored_dirs( string $raw ): array {
		$names = array_filter( array_map( 'trim', explode( ',', strtolower( $raw ) ) ) );
		return array_unique( array_merge( $names, array( 'wp-admin', 'wp-includes', 'mesgalleries' ) ) );
	}

	/**
	 * Vrai si le fichier est une image importable.
	 *
	 * @param string $path Chemin.
	 */
	private static function is_image_file( string $path ): bool {
		return in_array( strtolower( pathinfo( $path, PATHINFO_EXTENSION ) ), self::EXTENSIONS, true );
	}

	/**
	 * Le fichier est-il dans le dossier uploads ?
	 *
	 * @param string $abs Chemin absolu normalisé.
	 * @return string|null Chemin relatif à uploads.
	 */
	private static function uploads_relative( string $abs ): ?string {
		$u    = wp_upload_dir( null, false );
		$base = realpath( $u['basedir'] );
		if ( ! $base ) {
			return null;
		}
		$base = wp_normalize_path( $base );
		return 0 === strpos( $abs, $base . '/' ) ? substr( $abs, strlen( $base ) + 1 ) : null;
	}

	/* ---------------------------------------------------------------------
	 * Interface
	 * ------------------------------------------------------------------ */

	/**
	 * Sous-menu.
	 */
	public function menu() {
		add_submenu_page(
			'edit.php?post_type=' . PostTypes::GALLERY,
			__( 'Importer des photos', 'mesgalleries' ),
			__( 'Importer', 'mesgalleries' ),
			'manage_options',
			self::PAGE,
			array( $this, 'page' )
		);
	}

	/**
	 * Ressources.
	 *
	 * @param string $hook Écran.
	 */
	public function assets( $hook ) {
		if ( PostTypes::GALLERY . '_page_' . self::PAGE !== $hook ) {
			return;
		}
		wp_enqueue_style( 'mesgalleries-admin', MESGALLERIES_URL . 'assets/css/admin.css', array(), MESGALLERIES_VERSION );
		wp_enqueue_script( 'mesgalleries-import', MESGALLERIES_URL . 'assets/js/import.js', array( 'jquery' ), MESGALLERIES_VERSION, true );
		if ( Gmedia::available() || Nextgen::available() ) {
			wp_enqueue_script( 'mesgalleries-migrate', MESGALLERIES_URL . 'assets/js/migrate.js', array( 'jquery', 'mesgalleries-import' ), MESGALLERIES_VERSION, true );
			wp_localize_script(
				'mesgalleries-migrate',
				'MesGalleriesMigrate',
				array(
					'gmedia' => Gmedia::available() ? wp_create_nonce( Gmedia::NONCE ) : '',
					'ngg'    => Nextgen::available() ? wp_create_nonce( Nextgen::NONCE ) : '',
					'i18n'  => array(
						/* translators: %d: nombre d'images */
						'galleries' => __( 'Galeries créées ou complétées :', 'mesgalleries' ),
						'photos'    => __( '%d photo(s)', 'mesgalleries' ),
					),
				)
			);
		}
		wp_localize_script(
			'mesgalleries-import',
			'MesGalleriesImport',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( self::NONCE ),
				'i18n'    => array(
					'loading'   => __( 'Chargement…', 'mesgalleries' ),
					'error'     => __( 'Erreur', 'mesgalleries' ),
					'root'      => __( 'Racine', 'mesgalleries' ),
					'up'        => __( 'Dossier parent', 'mesgalleries' ),
					/* translators: %d: nombre d'images */
					'here'      => __( '%d image(s) dans ce dossier (hors sous-dossiers)', 'mesgalleries' ),
					'noSubdirs' => __( 'Aucun sous-dossier.', 'mesgalleries' ),
					/* translators: %d: nombre d'images */
					'found'     => __( '%d image(s) trouvée(s).', 'mesgalleries' ),
					'truncated' => __( 'Limite atteinte : relancez l’import ensuite pour traiter la suite (les photos déjà importées seront ignorées).', 'mesgalleries' ),
					/* translators: %d: nombre d'images */
					'start'     => __( 'Importer %d image(s)', 'mesgalleries' ),
					'none'      => __( 'Aucune image à importer dans ce dossier.', 'mesgalleries' ),
					'running'   => __( 'Import en cours… gardez cette page ouverte.', 'mesgalleries' ),
					'done'      => __( 'Import terminé.', 'mesgalleries' ),
					/* translators: 1: importées, 2: mots-clés ajoutés à des existantes, 3: ignorées, 4: erreurs */
					'summary'   => __( '%1$d importée(s) · %2$d existante(s) complétée(s) · %3$d ignorée(s) · %4$d erreur(s)', 'mesgalleries' ),
					'confirm'   => __( 'Quitter la page interrompra l’import.', 'mesgalleries' ),
				),
			)
		);
	}

	/**
	 * Page.
	 */
	public function page() {
		if ( ! self::can() ) {
			wp_die( esc_html__( 'Vous n’avez pas l’autorisation d’accéder à cette page.', 'mesgalleries' ) );
		}
		$roots     = self::roots();
		$galleries = get_posts(
			array(
				'post_type'      => PostTypes::GALLERY,
				'post_status'    => array( 'publish', 'draft', 'private', 'future' ),
				'posts_per_page' => 200,
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);
		$uploads   = wp_upload_dir( null, false );
		?>
		<div class="wrap mg-import">
			<h1><?php esc_html_e( 'Importer des photos', 'mesgalleries' ); ?></h1>
			<?php Gmedia::render_section(); ?>
			<?php Nextgen::render_section(); ?>
			<h2 class="mg-import-title"><?php esc_html_e( 'Depuis un dossier du serveur', 'mesgalleries' ); ?></h2>
			<p class="mg-import-intro">
				<?php esc_html_e( 'Envoyez vos photos par FTP dans un dossier du site (par exemple wp-content/uploads/import/montagne/), puis choisissez ce dossier ci-dessous. Les dossiers d’autres outils (TNG, Gmedia, NextGEN…) peuvent aussi être importés.', 'mesgalleries' ); ?>
			</p>
			<div class="notice notice-info inline"><p>
				<?php
				printf(
					/* translators: %s: dossier uploads */
					esc_html__( 'Les images situées dans %s sont ajoutées sur place, sans copie. Les autres sont copiées dans le dossier des médias du mois en cours ; l’original n’est jamais modifié ni supprimé.', 'mesgalleries' ),
					'<code>' . esc_html( wp_normalize_path( $uploads['basedir'] ) ) . '</code>'
				);
				?>
			</p></div>

			<form id="mg-import-form" onsubmit="return false;">
				<h2><?php esc_html_e( '1. Dossier', 'mesgalleries' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="mg-import-root"><?php esc_html_e( 'Point de départ', 'mesgalleries' ); ?></label></th>
						<td>
							<select id="mg-import-root" name="root">
								<?php foreach ( $roots as $key => $root ) : ?>
									<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $key, 'uploads' ); ?>><?php echo esc_html( $root['label'] . ' — ' . $root['path'] ); ?></option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Dossier choisi', 'mesgalleries' ); ?></th>
						<td>
							<input type="hidden" id="mg-import-path" name="path" value="">
							<div class="mg-browser" aria-live="polite">
								<div class="mg-browser-crumbs" id="mg-browser-crumbs"></div>
								<p class="mg-browser-count" id="mg-browser-count"></p>
								<ul class="mg-browser-dirs" id="mg-browser-dirs"></ul>
							</div>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( '2. Options', 'mesgalleries' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Sous-dossiers', 'mesgalleries' ); ?></th>
						<td><label><input type="checkbox" name="recursive" value="1" checked> <?php esc_html_e( 'Inclure les images des sous-dossiers', 'mesgalleries' ); ?></label></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Mots-clés depuis les dossiers', 'mesgalleries' ); ?></th>
						<td>
							<fieldset>
								<legend class="screen-reader-text"><?php esc_html_e( 'Mots-clés depuis les dossiers', 'mesgalleries' ); ?></legend>
								<label><input type="radio" name="folder_tags" value="last" checked> <?php esc_html_e( 'Le nom du dossier qui contient la photo (montagne/photo.jpg → « montagne »)', 'mesgalleries' ); ?></label><br>
								<label><input type="radio" name="folder_tags" value="all"> <?php esc_html_e( 'Chaque dossier du chemin, à partir du dossier choisi (voyages/alpes/photo.jpg → « voyages », « alpes »)', 'mesgalleries' ); ?></label><br>
								<label><input type="radio" name="folder_tags" value="none"> <?php esc_html_e( 'Aucun', 'mesgalleries' ); ?></label>
							</fieldset>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="mg-import-tags"><?php esc_html_e( 'Mots-clés à ajouter', 'mesgalleries' ); ?></label></th>
						<td>
							<input type="text" id="mg-import-tags" name="tags" class="regular-text" placeholder="<?php esc_attr_e( 'famille, 1950', 'mesgalleries' ); ?>">
							<p class="description"><?php esc_html_e( 'Ajoutés à toutes les photos importées. Séparez par des virgules.', 'mesgalleries' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Informations des photos', 'mesgalleries' ); ?></th>
						<td>
							<label><input type="checkbox" name="iptc_tags" value="1" checked> <?php esc_html_e( 'Reprendre les mots-clés enregistrés dans les photos (IPTC : Lightroom, Photoshop, digiKam…)', 'mesgalleries' ); ?></label><br>
							<label><input type="checkbox" name="exif_date" value="1" checked> <?php esc_html_e( 'Dater les photos selon la date de prise de vue (EXIF) quand elle existe', 'mesgalleries' ); ?></label>
							<p class="description"><?php esc_html_e( 'Le titre et la légende enregistrés dans la photo sont repris ; sinon le titre vient du nom du fichier.', 'mesgalleries' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Photos déjà importées', 'mesgalleries' ); ?></th>
						<td><label><input type="checkbox" name="tag_existing" value="1" checked> <?php esc_html_e( 'Ne pas les réimporter, mais leur ajouter les mots-clés', 'mesgalleries' ); ?></label></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Photothèque', 'mesgalleries' ); ?></th>
						<td>
							<label><input type="checkbox" name="library" value="1" checked> <?php esc_html_e( 'Ajouter les photos à la photothèque', 'mesgalleries' ); ?></label>
							<p>
								<label for="mg-import-folder"><?php esc_html_e( 'Ranger dans le dossier :', 'mesgalleries' ); ?></label>
								<select id="mg-import-folder" name="folder">
									<option value="0"><?php esc_html_e( '— Racine de la photothèque —', 'mesgalleries' ); ?></option>
									<?php
									foreach ( self::folder_options() as $fid => $label ) {
										printf( '<option value="%1$d">%2$s</option>', (int) $fid, esc_html( $label ) );
									}
									?>
								</select>
							</p>
							<label><input type="checkbox" name="mirror" value="1" checked> <?php esc_html_e( 'Recréer les sous-dossiers du serveur comme dossiers de la photothèque', 'mesgalleries' ); ?></label>
							<p class="description"><?php esc_html_e( 'Exemple : en important « vacances », la photo vacances/2019/plage.jpg est rangée dans le dossier « vacances › 2019 ».', 'mesgalleries' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="mg-import-gallery"><?php esc_html_e( 'Ajouter à une galerie', 'mesgalleries' ); ?></label></th>
						<td>
							<select id="mg-import-gallery" name="gallery">
								<option value="0"><?php esc_html_e( '— Aucune —', 'mesgalleries' ); ?></option>
								<?php foreach ( $galleries as $g ) : ?>
									<option value="<?php echo (int) $g->ID; ?>"><?php echo esc_html( ( '' !== $g->post_title ? $g->post_title : '#' . $g->ID ) ); ?></option>
								<?php endforeach; ?>
							</select>
							<p class="description"><?php esc_html_e( 'Ajoute les photos à la sélection manuelle de cette galerie. Inutile pour une galerie par mots-clés : elle se remplit seule.', 'mesgalleries' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="mg-import-ignore"><?php esc_html_e( 'Dossiers ignorés', 'mesgalleries' ); ?></label></th>
						<td>
							<input type="text" id="mg-import-ignore" name="ignore" class="regular-text" value="thumbs, thumb, thumbnails, cache, dynamic, _backup, image_original, .trash">
							<p class="description"><?php esc_html_e( 'Noms de dossiers à ne pas parcourir (miniatures créées par d’autres extensions…). Dans le dossier des médias, les tailles générées par WordPress (photo-300x200.jpg) sont toujours ignorées.', 'mesgalleries' ); ?></p>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( '3. Import', 'mesgalleries' ); ?></h2>
				<p>
					<button type="button" class="button button-secondary" id="mg-import-scan"><?php esc_html_e( 'Analyser le dossier', 'mesgalleries' ); ?></button>
					<button type="button" class="button button-primary" id="mg-import-start" hidden></button>
				</p>
				<div id="mg-import-status" class="mg-import-status" aria-live="polite"></div>
				<progress id="mg-import-progress" class="mg-import-progress" max="100" value="0" hidden></progress>
				<ol id="mg-import-log" class="mg-import-log"></ol>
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
		if ( ! self::can() ) {
			wp_send_json_error( array( 'message' => __( 'Action non autorisée.', 'mesgalleries' ) ), 403 );
		}
	}

	/**
	 * Lecture d'un paramètre texte.
	 *
	 * @param string $key Clé.
	 */
	private static function param( string $key ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- vérifié dans check().
		return isset( $_POST[ $key ] ) && is_string( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '';
	}

	/**
	 * Liste les sous-dossiers d'un dossier.
	 */
	public function ajax_browse() {
		$this->check();
		$root = sanitize_key( self::param( 'root' ) );
		$path = self::param( 'path' );
		$abs  = self::resolve( $root, $path );
		if ( ! $abs || ! is_dir( $abs ) ) {
			wp_send_json_error( array( 'message' => __( 'Dossier introuvable ou non autorisé.', 'mesgalleries' ) ), 400 );
		}
		$ignored = self::ignored_dirs( self::param( 'ignore' ) );
		$dirs    = array();
		$images  = 0;
		try {
			foreach ( new \DirectoryIterator( $abs ) as $f ) {
				if ( $f->isDot() || $f->isLink() ) {
					continue;
				}
				$name = $f->getFilename();
				if ( $f->isDir() ) {
					if ( '.' !== $name[0] && ! in_array( strtolower( $name ), $ignored, true ) && $f->isReadable() ) {
						$dirs[] = $name;
					}
				} elseif ( $f->isFile() && self::is_image_file( $name ) ) {
					++$images;
				}
			}
		} catch ( \Exception $e ) {
			wp_send_json_error( array( 'message' => __( 'Dossier illisible.', 'mesgalleries' ) ), 400 );
		}
		natcasesort( $dirs );
		$rel = self::relative( $root, $abs );
		wp_send_json_success(
			array(
				'path'   => $rel,
				'parent' => '' === $rel ? null : ( '.' === dirname( $rel ) ? '' : dirname( $rel ) ),
				'dirs'   => array_values( $dirs ),
				'images' => $images,
			)
		);
	}

	/**
	 * Analyse le dossier et prépare la file d'import.
	 */
	public function ajax_scan() {
		$this->check();
		$root = sanitize_key( self::param( 'root' ) );
		$abs  = self::resolve( $root, self::param( 'path' ) );
		if ( ! $abs || ! is_dir( $abs ) ) {
			wp_send_json_error( array( 'message' => __( 'Dossier introuvable ou non autorisé.', 'mesgalleries' ) ), 400 );
		}

		$ignore_raw = self::param( 'ignore' );
		$opts       = array(
			'root'         => $root,
			'base'         => self::relative( $root, $abs ),
			'recursive'    => '1' === self::param( 'recursive' ),
			'folder_tags'  => in_array( self::param( 'folder_tags' ), array( 'last', 'all', 'none' ), true ) ? self::param( 'folder_tags' ) : 'last',
			'tags'         => BulkTags::parse_names( self::param( 'tags' ) ),
			'iptc_tags'    => '1' === self::param( 'iptc_tags' ),
			'exif_date'    => '1' === self::param( 'exif_date' ),
			'tag_existing' => '1' === self::param( 'tag_existing' ),
			'gallery'      => 0,
			'library'      => '1' === self::param( 'library' ),
			'folder'       => 0,
			'mirror'       => '1' === self::param( 'mirror' ),
		);
		$folder = absint( self::param( 'folder' ) );
		if ( $folder && term_exists( $folder, PostTypes::FOLDER ) ) {
			$opts['folder'] = $folder;
		}
		$gallery = absint( self::param( 'gallery' ) );
		if ( $gallery && PostTypes::GALLERY === get_post_type( $gallery ) && current_user_can( 'edit_post', $gallery ) ) {
			$opts['gallery'] = $gallery;
		}

		$ignored   = self::ignored_dirs( $ignore_raw );
		$files     = array();
		$truncated = false;
		try {
			$dir_it = new \RecursiveDirectoryIterator( $abs, \FilesystemIterator::SKIP_DOTS );
			$filter = new \RecursiveCallbackFilterIterator(
				$dir_it,
				static function ( $current ) use ( $ignored ) {
					$name = $current->getFilename();
					if ( $current->isDir() ) {
						return ! $current->isLink() && '.' !== $name[0] && ! in_array( strtolower( $name ), $ignored, true );
					}
					return true;
				}
			);
			$it = $opts['recursive'] ? new \RecursiveIteratorIterator( $filter ) : new \IteratorIterator( $filter );
			foreach ( $it as $f ) {
				if ( ! $f->isFile() || ! self::is_image_file( $f->getFilename() ) ) {
					continue;
				}
				$path = wp_normalize_path( $f->getPathname() );
				if ( self::is_generated_size( $path ) ) {
					continue;
				}
				$files[] = self::relative( $root, $path );
				if ( count( $files ) >= self::MAX_SCAN ) {
					$truncated = true;
					break;
				}
			}
		} catch ( \Exception $e ) {
			wp_send_json_error( array( 'message' => __( 'Dossier illisible.', 'mesgalleries' ) ), 400 );
		}

		natcasesort( $files );
		$files = array_values( $files );
		$token = wp_generate_password( 16, false );
		set_transient( self::transient_key( $token ), array( 'opts' => $opts, 'files' => $files ), 2 * HOUR_IN_SECONDS );

		wp_send_json_success(
			array(
				'token'     => $token,
				'total'     => count( $files ),
				'truncated' => $truncated,
				'sample'    => array_slice( $files, 0, 5 ),
			)
		);
	}

	/**
	 * Importe un lot.
	 */
	public function ajax_batch() {
		$this->check();
		$token = preg_replace( '/[^A-Za-z0-9]/', '', self::param( 'token' ) );
		$job   = $token ? get_transient( self::transient_key( $token ) ) : false;
		if ( ! is_array( $job ) ) {
			wp_send_json_error( array( 'message' => __( 'Session d’import expirée. Relancez l’analyse.', 'mesgalleries' ) ), 400 );
		}
		$offset = absint( self::param( 'offset' ) );
		$total  = count( $job['files'] );
		$start  = microtime( true );
		$out    = array();

		require_once ABSPATH . 'wp-admin/includes/image.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		if ( function_exists( 'wp_raise_memory_limit' ) ) {
			wp_raise_memory_limit( 'image' );
		}

		$added = array();
		while ( $offset < $total && count( $out ) < self::BATCH_SIZE && ( microtime( true ) - $start ) < 10 ) {
			$rel    = $job['files'][ $offset ];
			try {
				$result = self::import_file( $rel, $job['opts'] );
			} catch ( \Throwable $e ) {
				$result = array( 'status' => 'error', 'message' => __( 'Erreur inattendue pendant le traitement de cette image (fichier trop lourd ou abîmé ?).', 'mesgalleries' ) );
			}
			$out[]  = array_merge( array( 'file' => $rel ), $result );
			if ( ! empty( $result['id'] ) ) {
				$added[] = (int) $result['id'];
			}
			++$offset;
		}

		if ( $added && $job['opts']['gallery'] ) {
			$items = Source::items( $job['opts']['gallery'] );
			update_post_meta( $job['opts']['gallery'], Source::META_ITEMS, array_values( array_unique( array_merge( $items, $added ) ) ) );
		}

		$done = $offset >= $total;
		if ( $done ) {
			delete_transient( self::transient_key( $token ) );
		}
		wp_send_json_success(
			array(
				'offset'  => $offset,
				'total'   => $total,
				'done'    => $done,
				'results' => $out,
			)
		);
	}

	/**
	 * Clé de la file d'import (propre à l'utilisateur).
	 *
	 * @param string $token Jeton.
	 */
	private static function transient_key( string $token ): string {
		return 'mg_imp_' . get_current_user_id() . '_' . $token;
	}

	/**
	 * Taille intermédiaire générée par WordPress dans uploads (ex. photo-300x200.jpg).
	 *
	 * @param string $abs Chemin absolu.
	 */
	private static function is_generated_size( string $abs ): bool {
		if ( null === self::uploads_relative( $abs ) ) {
			return false;
		}
		return (bool) preg_match( '/-\d+x\d+\.[a-z0-9]+$/i', $abs );
	}

	/* ---------------------------------------------------------------------
	 * Import d'un fichier
	 * ------------------------------------------------------------------ */

	/**
	 * Importe (ou complète) une image.
	 *
	 * @param string $rel  Chemin relatif à la racine.
	 * @param array  $opts Options.
	 * @return array{status:string,message?:string,id?:int}
	 */
	private static function import_file( string $rel, array $opts ): array {
		$abs = self::resolve( $opts['root'], $rel );
		if ( ! $abs || ! is_file( $abs ) || ! is_readable( $abs ) || ! self::is_image_file( $abs ) ) {
			return array( 'status' => 'error', 'message' => __( 'Fichier introuvable ou non autorisé.', 'mesgalleries' ) );
		}

		// Vérification du contenu réel (pas seulement l'extension).
		$check = wp_check_filetype_and_ext( $abs, wp_basename( $abs ) );
		$mime  = $check['type'] ? $check['type'] : wp_get_image_mime( $abs );
		if ( ! $mime || 0 !== strpos( (string) $mime, 'image/' ) || ! @getimagesize( $abs ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			return array( 'status' => 'error', 'message' => __( 'Ce fichier n’est pas une image valide.', 'mesgalleries' ) );
		}

		$tags     = self::tags_for( $rel, $opts );
		$meta     = wp_read_image_metadata( $abs );
		$meta     = is_array( $meta ) ? $meta : array();
		if ( $opts['iptc_tags'] && ! empty( $meta['keywords'] ) && is_array( $meta['keywords'] ) ) {
			$tags = array_merge( $tags, BulkTags::parse_names( implode( ',', $meta['keywords'] ) ) );
		}
		$tags = array_values( array_unique( $tags ) );

		// Déjà dans la médiathèque ?
		$existing = self::find_existing( $abs );
		if ( $existing ) {
			if ( $opts['tag_existing'] && current_user_can( 'edit_post', $existing ) && ( $tags || $opts['library'] ) ) {
				if ( $tags ) {
					BulkTags::apply( array( $existing ), $tags, 'add' );
				}
				self::to_library( $existing, $rel, $opts, true );
				return array( 'status' => 'tagged', 'id' => $existing );
			}
			return array( 'status' => 'skipped', 'message' => __( 'Déjà dans la médiathèque.', 'mesgalleries' ), 'id' => $existing );
		}

		// Sur place (uploads) ou copie.
		$up_rel = self::uploads_relative( $abs );
		if ( null !== $up_rel ) {
			$file = $abs;
		} else {
			$uploads = wp_upload_dir();
			if ( ! empty( $uploads['error'] ) ) {
				return array( 'status' => 'error', 'message' => $uploads['error'] );
			}
			$name = wp_unique_filename( $uploads['path'], sanitize_file_name( wp_basename( $abs ) ) );
			$file = wp_normalize_path( $uploads['path'] . '/' . $name );
			if ( ! @copy( $abs, $file ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				return array( 'status' => 'error', 'message' => __( 'Copie impossible (droits d’écriture ?).', 'mesgalleries' ) );
			}
			$stat  = stat( dirname( $file ) );
			$perms = $stat['mode'] & 0000666;
			chmod( $file, $perms ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod
		}

		$title = ! empty( $meta['title'] ) && ! is_numeric( $meta['title'] ) ? $meta['title'] : self::title_from_filename( $abs );
		$post  = array(
			'post_mime_type' => $mime,
			'post_title'     => sanitize_text_field( $title ),
			'post_excerpt'   => ! empty( $meta['caption'] ) && $meta['caption'] !== $title ? sanitize_textarea_field( $meta['caption'] ) : '',
			'post_content'   => '',
			'post_status'    => 'inherit',
		);
		if ( $opts['exif_date'] && ! empty( $meta['created_timestamp'] ) ) {
			$ts = (int) $meta['created_timestamp'];
			if ( $ts > 0 && $ts < time() + DAY_IN_SECONDS ) {
				$post['post_date']     = gmdate( 'Y-m-d H:i:s', $ts ); // EXIF stocke l'heure locale de prise de vue.
				$post['post_date_gmt'] = get_gmt_from_date( $post['post_date'] );
			}
		}

		$id = wp_insert_attachment( wp_slash( $post ), $file, 0, true );
		if ( is_wp_error( $id ) ) {
			if ( null === $up_rel ) {
				wp_delete_file( $file );
			}
			return array( 'status' => 'error', 'message' => $id->get_error_message() );
		}

		$metadata = wp_generate_attachment_metadata( $id, $file );
		if ( is_array( $metadata ) ) {
			wp_update_attachment_metadata( $id, $metadata );
		}
		update_post_meta( $id, '_wp_attachment_image_alt', sanitize_text_field( $title ) );
		if ( null === $up_rel ) {
			update_post_meta( $id, self::META_SRC, md5( $abs ) );
		}
		if ( $tags ) {
			BulkTags::apply( array( $id ), $tags, 'add' );
		}
		self::to_library( (int) $id, $rel, $opts, false );
		return array( 'status' => 'imported', 'id' => (int) $id );
	}

	/**
	 * Recherche une pièce jointe existante pour ce fichier.
	 *
	 * @param string $abs Chemin absolu normalisé.
	 */
	private static function find_existing( string $abs ): int {
		$up_rel = self::uploads_relative( $abs );
		if ( null !== $up_rel ) {
			$ext       = pathinfo( $up_rel, PATHINFO_EXTENSION );
			$candidates = array( $up_rel, substr( $up_rel, 0, - strlen( $ext ) - 1 ) . '-scaled.' . $ext );
			$key        = '_wp_attached_file';
			$values     = $candidates;
		} else {
			$key    = self::META_SRC;
			$values = array( md5( $abs ) );
		}
		$found = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'any',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'     => $key,
						'value'   => $values,
						'compare' => 'IN',
					),
				),
			)
		);
		return $found ? (int) $found[0] : 0;
	}

	/**
	 * Ajoute à la photothèque et range dans le bon dossier.
	 *
	 * @param int    $id       Média.
	 * @param string $rel      Chemin relatif à la racine.
	 * @param array  $opts     Options.
	 * @param bool   $existing Média déjà présent (on ne déplace pas s'il a déjà un dossier).
	 */
	private static function to_library( int $id, string $rel, array $opts, bool $existing ) {
		if ( empty( $opts['library'] ) ) {
			return;
		}
		update_post_meta( $id, Library::META, '1' );
		if ( $existing && wp_get_object_terms( $id, PostTypes::FOLDER, array( 'fields' => 'ids' ) ) ) {
			return;
		}
		$folder = (int) $opts['folder'];
		if ( ! empty( $opts['mirror'] ) ) {
			$folder = Library::folder_path( self::folder_parts( $rel, $opts ), $folder );
		}
		if ( $folder ) {
			wp_set_object_terms( $id, array( $folder ), PostTypes::FOLDER );
		}
	}

	/**
	 * Dossiers du chemin de la photo, à partir du dossier choisi (inclus).
	 *
	 * @param string $rel  Chemin relatif à la racine.
	 * @param array  $opts Options.
	 * @return string[]
	 */
	private static function folder_parts( string $rel, array $opts ): array {
		$base     = trim( $opts['base'], '/' );
		$dir      = trim( dirname( $rel ), '/.' );
		$base_dir = '' === $base ? '' : wp_basename( $base );
		$sub      = ( '' !== $base && 0 === strpos( $dir . '/', $base . '/' ) ) ? trim( substr( $dir, strlen( $base ) ), '/' ) : $dir;
		$parts    = array_merge( array( $base_dir ), '' === $sub ? array() : explode( '/', $sub ) );
		return array_values( array_filter( array_map( array( __CLASS__, 'humanize' ), $parts ), 'strlen' ) );
	}

	/**
	 * Options « dossier » pour les listes déroulantes.
	 *
	 * @return array<int,string>
	 */
	public static function folder_options(): array {
		$terms = get_terms(
			array(
				'taxonomy'   => PostTypes::FOLDER,
				'hide_empty' => false,
				'orderby'    => 'name',
			)
		);
		if ( is_wp_error( $terms ) ) {
			return array();
		}
		$children = array();
		foreach ( $terms as $t ) {
			$children[ (int) $t->parent ][] = $t;
		}
		$out  = array();
		$walk = static function ( $parent, $depth ) use ( &$walk, &$out, $children ) {
			foreach ( $children[ $parent ] ?? array() as $t ) {
				$out[ (int) $t->term_id ] = str_repeat( '— ', $depth ) . $t->name;
				$walk( (int) $t->term_id, $depth + 1 );
			}
		};
		$walk( 0, 0 );
		return $out;
	}

	/**
	 * Mots-clés tirés des dossiers et des options.
	 *
	 * @param string $rel  Chemin relatif à la racine.
	 * @param array  $opts Options.
	 */
	private static function tags_for( string $rel, array $opts ): array {
		$tags = $opts['tags'];
		if ( 'none' === $opts['folder_tags'] ) {
			return $tags;
		}
		// Chemin du dossier de la photo, à partir du dossier choisi (inclus).
		$base     = trim( $opts['base'], '/' );
		$dir      = trim( dirname( $rel ), '/.' );
		$base_dir = '' === $base ? '' : wp_basename( $base );
		$sub      = ( '' !== $base && 0 === strpos( $dir . '/', $base . '/' ) ) ? trim( substr( $dir, strlen( $base ) ), '/' ) : $dir;
		$parts    = array_filter( array_merge( array( $base_dir ), '' === $sub ? array() : explode( '/', $sub ) ), 'strlen' );
		if ( ! $parts ) {
			return $tags;
		}
		$folders = 'last' === $opts['folder_tags'] ? array( end( $parts ) ) : $parts;
		foreach ( $folders as $folder ) {
			$name = self::humanize( $folder );
			if ( '' !== $name && ! in_array( strtolower( $name ), array( 'uploads', 'import', 'images', 'photos', 'wp-content' ), true ) && ! preg_match( '/^\d{1,2}$/', $name ) ) {
				$tags[] = $name;
			}
		}
		return BulkTags::parse_names( implode( ',', $tags ) );
	}

	/**
	 * « mes_vacances-2019 » → « mes vacances 2019 ».
	 *
	 * @param string $name Nom.
	 */
	private static function humanize( string $name ): string {
		return trim( preg_replace( '/\s+/', ' ', str_replace( array( '_', '-', '.' ), ' ', $name ) ) );
	}

	/**
	 * Titre à partir du nom du fichier.
	 *
	 * @param string $path Chemin.
	 */
	private static function title_from_filename( string $path ): string {
		return self::humanize( pathinfo( $path, PATHINFO_FILENAME ) );
	}
}
