<?php
/**
 * Plugin Name:       MesGalleries
 * Plugin URI:        https://github.com/cedlelensois-lang/MesGalleries
 * Description:       Galeries photo responsives : photothèque en dossiers, galeries manuelles ou automatiques par mots-clés, 12 mises en page, visionneuse, imports Gmedia / NextGEN, doublons, export ZIP.
 * Version:           1.12.0
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            Cédric Malvache
 * Author URI:        https://malvache.net
 * Update URI:        https://github.com/cedlelensois-lang/MesGalleries
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       mesgalleries
 * Domain Path:       /languages
 *
 * @package MesGalleries
 */

defined( 'ABSPATH' ) || exit;

define( 'MESGALLERIES_VERSION', '1.12.0' );
define( 'MESGALLERIES_FILE', __FILE__ );
define( 'MESGALLERIES_DIR', plugin_dir_path( __FILE__ ) );
define( 'MESGALLERIES_URL', plugin_dir_url( __FILE__ ) );

require_once MESGALLERIES_DIR . 'includes/class-post-types.php';
require_once MESGALLERIES_DIR . 'includes/class-settings.php';
require_once MESGALLERIES_DIR . 'includes/class-source.php';
require_once MESGALLERIES_DIR . 'includes/class-query.php';
require_once MESGALLERIES_DIR . 'includes/class-thumbnails.php';
require_once MESGALLERIES_DIR . 'includes/class-renderer.php';
require_once MESGALLERIES_DIR . 'includes/class-warmup.php';
require_once MESGALLERIES_DIR . 'includes/class-media-fields.php';
require_once MESGALLERIES_DIR . 'includes/class-admin.php';
require_once MESGALLERIES_DIR . 'includes/class-import.php';
require_once MESGALLERIES_DIR . 'includes/class-bulk-tags.php';
require_once MESGALLERIES_DIR . 'includes/class-library.php';
require_once MESGALLERIES_DIR . 'includes/class-export.php';
require_once MESGALLERIES_DIR . 'includes/class-gmedia.php';
require_once MESGALLERIES_DIR . 'includes/class-nextgen.php';
require_once MESGALLERIES_DIR . 'includes/class-duplicates.php';
require_once MESGALLERIES_DIR . 'includes/class-usage.php';
require_once MESGALLERIES_DIR . 'includes/class-updater.php';
require_once MESGALLERIES_DIR . 'includes/class-plugin.php';

register_activation_hook( __FILE__, array( '\\MesGalleries\\Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( '\\MesGalleries\\Plugin', 'deactivate' ) );

\MesGalleries\Plugin::instance();
