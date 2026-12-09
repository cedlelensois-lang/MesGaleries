<?php
/**
 * Plugin Name:       MesGaleries
 * Plugin URI:        https://github.com/cedlelensois-lang/MesGaleries
 * Description:       Galeries photo responsives : photothèque en dossiers, galeries manuelles ou automatiques par mots-clés, 12 mises en page, visionneuse, imports Gmedia / NextGEN, doublons, export ZIP.
 * Version:           1.13.2
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            Cédric Malvache
 * Author URI:        https://malvache.net
 * Update URI:        https://github.com/cedlelensois-lang/MesGaleries
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       mesgaleries
 * Domain Path:       /languages
 *
 * @package MesGaleries
 */

defined( 'ABSPATH' ) || exit;

define( 'MESGALERIES_VERSION', '1.13.2' );
define( 'MESGALERIES_FILE', __FILE__ );
define( 'MESGALERIES_DIR', plugin_dir_path( __FILE__ ) );
define( 'MESGALERIES_URL', plugin_dir_url( __FILE__ ) );

require_once MESGALERIES_DIR . 'includes/class-post-types.php';
if ( class_exists( 'WP_REST_Posts_Controller' ) ) {
	require_once MESGALERIES_DIR . 'includes/class-rest-galleries.php';
}
require_once MESGALERIES_DIR . 'includes/class-settings.php';
require_once MESGALERIES_DIR . 'includes/class-source.php';
require_once MESGALERIES_DIR . 'includes/class-query.php';
require_once MESGALERIES_DIR . 'includes/class-thumbnails.php';
require_once MESGALERIES_DIR . 'includes/class-renderer.php';
require_once MESGALERIES_DIR . 'includes/class-warmup.php';
require_once MESGALERIES_DIR . 'includes/class-media-fields.php';
require_once MESGALERIES_DIR . 'includes/class-admin.php';
require_once MESGALERIES_DIR . 'includes/class-import.php';
require_once MESGALERIES_DIR . 'includes/class-bulk-tags.php';
require_once MESGALERIES_DIR . 'includes/class-library.php';
require_once MESGALERIES_DIR . 'includes/class-export.php';
require_once MESGALERIES_DIR . 'includes/class-gmedia.php';
require_once MESGALERIES_DIR . 'includes/class-nextgen.php';
require_once MESGALERIES_DIR . 'includes/class-duplicates.php';
require_once MESGALERIES_DIR . 'includes/class-usage.php';
require_once MESGALERIES_DIR . 'includes/class-updater.php';
require_once MESGALERIES_DIR . 'includes/class-plugin.php';

register_activation_hook( __FILE__, array( '\\MesGaleries\\Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( '\\MesGaleries\\Plugin', 'deactivate' ) );

\MesGaleries\Plugin::instance();
