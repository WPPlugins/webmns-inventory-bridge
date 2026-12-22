<?php
/**
 * Plugin Name:       WebMNS Inventory Bridge for Google Sheets and WooCommerce
 * Description:       Update WooCommerce prices and stock from a shared Google Sheet by SKU, with a Dry-Run preview before any change is written.
 * Version:           1.3.0
 * Requires at least: 6.5
 * Requires PHP:      8.0
 * Requires Plugins:  woocommerce
 * Author:            WebMNS Studio
 * Author URI:        https://webmns.com
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       webmns-inventory-bridge
 * Domain Path:       /languages
 * WC requires at least: 8.5
 * WC tested up to:   9.8
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// WordPress loads the newly selected edition while the previous edition is still active.
if ( defined( 'WCSSP_PLUGIN_FILE' ) ) {
	register_activation_hook(
		__FILE__,
		static function ( $network_wide ) {
			deactivate_plugins( plugin_basename( WCSSP_PLUGIN_FILE ), false, $network_wide );
			// WP-CLI may switch editions without a logged-in user. In that case
			// the SDK skips its deactivation handler and retains the old file path.
			if ( function_exists( 'wcssp_fs' ) && ! current_user_can( 'activate_plugins' ) ) {
				$sdk = wcssp_fs();
				$map = $sdk->get_accounts()->get_option( 'id_slug_type_path_map', array() );
				unset( $map[ WCSSP_Freemius::FREEMIUS_ID ]['path'] );
				$sdk->get_accounts()->set_option( 'id_slug_type_path_map', $map, true );
				unset( $sdk->get_storage()->plugin_main_file );
			}
			wcssp_activate_plugin();
		}
	);
	return;
}

define( 'WCSSP_VERSION', '1.3.0' );
define( 'WCSSP_PLUGIN_FILE', __FILE__ );
define( 'WCSSP_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'WCSSP_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'WCSSP_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

// Load Core Classes
require_once WCSSP_PLUGIN_DIR . 'includes/class-wcssp-freemius.php';
require_once WCSSP_PLUGIN_DIR . 'includes/class-wcssp-db-logger.php';
require_once WCSSP_PLUGIN_DIR . 'includes/class-wcssp-sheets-fetcher.php';
require_once WCSSP_PLUGIN_DIR . 'includes/class-wcssp-product-updater.php';
require_once WCSSP_PLUGIN_DIR . 'includes/class-wcssp-admin-ui.php';

require_once WCSSP_PLUGIN_DIR . 'includes/bootstrap.php';

WCSSP_Freemius::instance();
