<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Declare WooCommerce HPOS (High-Performance Order Storage) compatibility.
 */
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', WCSSP_PLUGIN_FILE, true );
		}
	}
);

/**
 * Plugin Activation Hook.
 */
function wcssp_activate_plugin() {
	WCSSP_DB_Logger::create_tables();
	if ( false === get_option( 'wcssp_settings' ) ) {
		update_option(
			'wcssp_settings',
			array(
				'sheet_url'            => '',
				'sheet_gid'            => '0',
				'col_sku'              => 'sku',
				'col_regular_price'    => 'regular_price',
				'col_sale_price'       => 'sale_price',
				'col_stock_qty'        => 'stock_qty',
				'col_stock_status'     => 'stock_status',
				'col_custom_meta'      => '',
				'target_custom_meta'   => '_wholesale_price',
				'schedule_interval'    => 'manual',
				'include_variations'   => 'yes',
				'formula_type'         => 'none',
				'formula_value'        => 0,
				'price_rounding'       => 'none',
				'price_guard_enabled'  => 'yes',
				'price_guard_max_drop' => 50,
				'clean_on_uninstall'   => 'no',
			)
		);
	}
}
register_activation_hook( WCSSP_PLUGIN_FILE, 'wcssp_activate_plugin' );

/**
 * Plugin Deactivation Hook.
 */
function wcssp_deactivate_plugin() {
}
register_deactivation_hook( WCSSP_PLUGIN_FILE, 'wcssp_deactivate_plugin' );

/**
 * Initialize Plugin on plugins_loaded.
 */
function wcssp_init_plugin() {

	if ( is_admin() ) {
		WCSSP_Admin_UI::instance();
	}
}
add_action( 'plugins_loaded', 'wcssp_init_plugin' );
