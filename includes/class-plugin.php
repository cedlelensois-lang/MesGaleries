<?php
/**
 * Amorçage de l'extension.
 *
 * @package MesGaleries
 */

namespace MesGaleries;

defined( 'ABSPATH' ) || exit;

/**
 * Classe principale.
 */
final class Plugin {

	/**
	 * Instance unique.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Retourne l'instance unique.
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Branche les hooks.
	 */
	private function __construct() {
		add_action( 'init', array( $this, 'load_textdomain' ), 1 );
		add_action( 'init', array( $this, 'register_assets' ), 5 );
		add_action( 'init', array( PostTypes::class, 'register' ) );
		add_action( 'init', array( $this, 'register_block' ), 20 );

		// [mesgalerie] est le code court affiché ; les autres noms restent valides pour les pages existantes.
		foreach ( array( 'mesgalerie', 'mesgaleries', 'mesgallery', 'mesgalleries' ) as $tag ) {
			add_shortcode( $tag, array( Renderer::class, 'shortcode' ) );
		}

		add_action( 'delete_attachment', array( Thumbnails::class, 'purge_attachment' ) );

		// Passage de l'ancienne extension « MesGalleries » à « MesGaleries ».
		add_action( 'pre_uninstall_plugin', array( self::class, 'protect_legacy_data' ) );
		add_action( 'admin_notices', array( self::class, 'legacy_notice' ) );

		MediaFields::init();
		Warmup::init();
		Updater::init();

		if ( is_admin() ) {
			new Admin();
			new Import();
			new BulkTags();
			new Library();
			new Export();
			new Gmedia();
			new Nextgen();
			new Duplicates();
			new Usage();
		}
	}

	/**
	 * Charge les traductions éventuelles.
	 */
	public function load_textdomain() {
		load_plugin_textdomain( 'mesgaleries', false, dirname( plugin_basename( MESGALERIES_FILE ) ) . '/languages' );
	}

	/**
	 * Enregistre les ressources front (chargées seulement quand une galerie est affichée).
	 */
	public function register_assets() {
		wp_register_style( 'mesgaleries', MESGALERIES_URL . 'assets/css/front.css', array(), MESGALERIES_VERSION );
		wp_register_script(
			'mesgaleries',
			MESGALERIES_URL . 'assets/js/front.js',
			array(),
			MESGALERIES_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_localize_script(
			'mesgaleries',
			'MesGaleriesL10n',
			array(
				'dialog'     => __( 'Visionneuse d’images', 'mesgaleries' ),
				'close'      => __( 'Fermer (Échap)', 'mesgaleries' ),
				'prev'       => __( 'Image précédente', 'mesgaleries' ),
				'next'       => __( 'Image suivante', 'mesgaleries' ),
				'play'       => __( 'Lancer le diaporama', 'mesgaleries' ),
				'pause'      => __( 'Mettre en pause', 'mesgaleries' ),
				'fullscreen' => __( 'Plein écran', 'mesgaleries' ),
				'download'   => __( 'Télécharger', 'mesgaleries' ),
				'loadMore'   => __( 'Charger plus', 'mesgaleries' ),
				'pagination' => __( 'Pagination de la galerie', 'mesgaleries' ),
				'page'       => __( 'Page %d', 'mesgaleries' ),
				'prevPage'   => __( 'Page précédente', 'mesgaleries' ),
				'nextPage'   => __( 'Page suivante', 'mesgaleries' ),
				'thumbs'     => __( 'Miniatures', 'mesgaleries' ),
				'goTo'       => __( 'Afficher l’image %d', 'mesgaleries' ),
				/* translators: %d: nombre de résultats */
				'results'    => __( '%d photo(s) trouvée(s)', 'mesgaleries' ),
			)
		);
	}

	/**
	 * Enregistre le bloc dynamique.
	 */
	public function register_block() {
		$block = register_block_type(
			MESGALERIES_DIR . 'blocks/gallery',
			array( 'render_callback' => array( Renderer::class, 'render_block' ) )
		);
		if ( $block && ! empty( $block->editor_script_handles ) ) {
			wp_set_script_translations( $block->editor_script_handles[0], 'mesgaleries', MESGALERIES_DIR . 'languages' );
			wp_add_inline_script(
				$block->editor_script_handles[0],
				'window.MesGaleriesBlock = ' . wp_json_encode( array( 'layouts' => wp_list_pluck( Settings::layouts(), 'label' ) ) ) . ';',
				'before'
			);
		}
	}

	/**
	 * Activation.
	 */
	public static function activate() {
		PostTypes::register();
		// L'ancienne extension partage les mêmes galeries : elle est désactivée pour éviter les doublons.
		if ( function_exists( 'deactivate_plugins' ) && self::legacy_active() ) {
			deactivate_plugins( self::LEGACY, true );
		}
		wp_unschedule_hook( self::LEGACY_HOOK );
	}

	/**
	 * Désactivation : annule les tâches programmées (rien d'autre n'est supprimé).
	 */
	public static function deactivate() {
		wp_unschedule_hook( Warmup::HOOK );
	}

	/** Fichier principal de l'ancienne version, publiée sous le nom « MesGalleries ». */
	const LEGACY = 'mesgalleries/mesgalleries.php';

	/** Tâche programmée de l'ancienne version. */
	const LEGACY_HOOK = 'mesgalleries_warm';

	/**
	 * L'ancienne extension est-elle active ?
	 *
	 * @return bool
	 */
	private static function legacy_active(): bool {
		$active = (array) get_option( 'active_plugins', array() );
		if ( in_array( self::LEGACY, $active, true ) ) {
			return true;
		}
		$network = is_multisite() ? (array) get_site_option( 'active_sitewide_plugins', array() ) : array();
		return isset( $network[ self::LEGACY ] );
	}

	/**
	 * Supprimer l'ancienne extension depuis l'administration exécuterait son uninstall.php, qui efface
	 * les galeries — celles que MesGaleries utilise désormais. Ce fichier est retiré juste avant,
	 * WordPress supprime alors seulement les fichiers de l'ancienne extension.
	 *
	 * @param string $plugin Extension en cours de suppression.
	 */
	public static function protect_legacy_data( $plugin ): void {
		if ( self::LEGACY !== $plugin ) {
			return;
		}
		$file = WP_PLUGIN_DIR . '/' . dirname( self::LEGACY ) . '/uninstall.php';
		if ( is_file( $file ) ) {
			wp_delete_file( $file );
		}
	}

	/**
	 * Rappel tant que l'ancienne extension est active.
	 */
	public static function legacy_notice(): void {
		if ( ! current_user_can( 'activate_plugins' ) || ! self::legacy_active() ) {
			return;
		}
		echo '<div class="notice notice-warning"><p>' . esc_html__( 'L’ancienne extension « MesGalleries » est encore active : désactivez-la, MesGaleries reprend vos galeries telles quelles. Vous pourrez ensuite la supprimer sans risque pour vos galeries.', 'mesgaleries' ) . '</p></div>';
	}
}
