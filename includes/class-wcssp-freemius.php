<?php
/**
 * Freemius SDK integration.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WCSSP_Freemius {

	/**
	 * Singleton instance.
	 *
	 * @var WCSSP_Freemius|null
	 */
	private static $instance = null;

	/**
	 * Freemius SDK instance.
	 *
	 * @var Freemius|null
	 */
	private $fs = null;

	/**
	 * Get instance.
	 *
	 * @return WCSSP_Freemius
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		$this->maybe_init_freemius_sdk();
	}

	/**
	 * Freemius Product ID (set after creating the product in Freemius Dashboard).
	 */
	const FREEMIUS_ID = '45637';

	/**
	 * Freemius Public Key (set after creating the product in Freemius Dashboard).
	 */
	const FREEMIUS_PUBLIC_KEY = 'pk_555ca74e40f1c32f60cc6a6abcd3f';

	/**
	 * Initialize Freemius SDK if present in vendor directory and configured.
	 */
	private function maybe_init_freemius_sdk() {
		if ( '' === self::FREEMIUS_ID || '' === self::FREEMIUS_PUBLIC_KEY ) {
			return;
		}
		$sdk_path = WCSSP_PLUGIN_DIR . 'vendor/freemius/start.php';
		if ( file_exists( $sdk_path ) && ! function_exists( 'wcssp_fs' ) ) {
			require_once $sdk_path;
			if ( function_exists( 'fs_dynamic_init' ) ) {
				$this->fs = fs_dynamic_init(
					array(
						'id'                  => self::FREEMIUS_ID,
						'slug'                => 'webmns-inventory-bridge',
						'type'                => 'plugin',
						'public_key'          => self::FREEMIUS_PUBLIC_KEY,
						'is_premium'          => false,
						'premium_suffix'      => 'Pro',
						'has_addons'          => false,
						'has_paid_plans'      => true,
						'is_org_compliant'    => true,
						'menu'                => array(
							'slug'    => 'webmns-inventory-bridge',
							'support' => false,
							'parent'  => array(
								'slug' => 'woocommerce',
							),
						),
					)
				);

				// Register Freemius after_uninstall cleanup hook (replaces uninstall.php).
				$this->fs->add_action( 'after_uninstall', array( __CLASS__, 'uninstall_cleanup' ) );

				// Create global helper function.
				if ( ! function_exists( 'wcssp_fs' ) ) {
					/**
					 * Get the Freemius SDK instance for Inventory Bridge.
					 *
					 * @return Freemius
					 */
					function wcssp_fs() {
						return WCSSP_Freemius::instance()->get_fs();
					}
				}
			}
		}
	}

	/**
	 * Get the Freemius SDK object.
	 *
	 * @return Freemius|null
	 */
	public function get_fs() {
		return $this->fs;
	}


	/**
	 * Check if Pro features are unlocked (via Freemius license or Developer Pro Preview toggle).
	 *
	 * @return bool
	 */
	public static function is_pro() {
		return false;
	}


	/**
	 * Get Freemius upgrade URL or pricing tab anchor.
	 *
	 * @return string
	 */
	public static function get_upgrade_url() {
		if ( function_exists( 'wcssp_fs' ) && is_object( wcssp_fs() ) && method_exists( wcssp_fs(), 'get_upgrade_url' ) ) {
			return wcssp_fs()->get_upgrade_url();
		}
		return 'https://webmns.com/';
	}

	/**
	 * Clean up plugin options and tables on uninstall via Freemius after_uninstall hook.
	 */
	public static function uninstall_cleanup() {
		$settings = get_option( 'wcssp_settings', array() );

		if ( ! empty( $settings['clean_on_uninstall'] ) && 'yes' === $settings['clean_on_uninstall'] ) {
			global $wpdb;

			delete_option( 'wcssp_settings' );
			delete_option( 'wcssp_dev_pro_preview' );
			delete_option( 'wcssp_stats' );
			delete_option( 'wcssp_schema_version' );
			delete_option( 'wcssp_last_batch_id' );

			$logs_table      = $wpdb->prefix . 'wcssp_sync_logs';
			$snapshots_table = $wpdb->prefix . 'wcssp_rollback_snapshots';

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$wpdb->query( "DROP TABLE IF EXISTS {$logs_table}" );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$wpdb->query( "DROP TABLE IF EXISTS {$snapshots_table}" );
		}
	}
}
