<?php
/**
 * Amorçage de l'extension.
 *
 * @package MesGalleries
 */

namespace MesGalleries;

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

		add_shortcode( 'mesgallery', array( Renderer::class, 'shortcode' ) );
		add_shortcode( 'mesgalleries', array( Renderer::class, 'shortcode' ) );

		add_action( 'delete_attachment', array( Thumbnails::class, 'purge_attachment' ) );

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
		load_plugin_textdomain( 'mesgalleries', false, dirname( plugin_basename( MESGALLERIES_FILE ) ) . '/languages' );
	}

	/**
	 * Enregistre les ressources front (chargées seulement quand une galerie est affichée).
	 */
	public function register_assets() {
		wp_register_style( 'mesgalleries', MESGALLERIES_URL . 'assets/css/front.css', array(), MESGALLERIES_VERSION );
		wp_register_script(
			'mesgalleries',
			MESGALLERIES_URL . 'assets/js/front.js',
			array(),
			MESGALLERIES_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_localize_script(
			'mesgalleries',
			'MesGalleriesL10n',
			array(
				'dialog'     => __( 'Visionneuse d’images', 'mesgalleries' ),
				'close'      => __( 'Fermer (Échap)', 'mesgalleries' ),
				'prev'       => __( 'Image précédente', 'mesgalleries' ),
				'next'       => __( 'Image suivante', 'mesgalleries' ),
				'play'       => __( 'Lancer le diaporama', 'mesgalleries' ),
				'pause'      => __( 'Mettre en pause', 'mesgalleries' ),
				'fullscreen' => __( 'Plein écran', 'mesgalleries' ),
				'download'   => __( 'Télécharger', 'mesgalleries' ),
				'loadMore'   => __( 'Charger plus', 'mesgalleries' ),
				'pagination' => __( 'Pagination de la galerie', 'mesgalleries' ),
				'page'       => __( 'Page %d', 'mesgalleries' ),
				'prevPage'   => __( 'Page précédente', 'mesgalleries' ),
				'nextPage'   => __( 'Page suivante', 'mesgalleries' ),
				'thumbs'     => __( 'Miniatures', 'mesgalleries' ),
				'goTo'       => __( 'Afficher l’image %d', 'mesgalleries' ),
				/* translators: %d: nombre de résultats */
				'results'    => __( '%d photo(s) trouvée(s)', 'mesgalleries' ),
			)
		);
	}

	/**
	 * Enregistre le bloc dynamique.
	 */
	public function register_block() {
		$block = register_block_type(
			MESGALLERIES_DIR . 'blocks/gallery',
			array( 'render_callback' => array( Renderer::class, 'render_block' ) )
		);
		if ( $block && ! empty( $block->editor_script_handles ) ) {
			wp_set_script_translations( $block->editor_script_handles[0], 'mesgalleries', MESGALLERIES_DIR . 'languages' );
			wp_add_inline_script(
				$block->editor_script_handles[0],
				'window.MesGalleriesBlock = ' . wp_json_encode( array( 'layouts' => wp_list_pluck( Settings::layouts(), 'label' ) ) ) . ';',
				'before'
			);
		}
	}

	/**
	 * Activation.
	 */
	public static function activate() {
		PostTypes::register();
	}

	/**
	 * Désactivation : annule les tâches programmées (rien d'autre n'est supprimé).
	 */
	public static function deactivate() {
		wp_unschedule_hook( Warmup::HOOK );
	}
}
