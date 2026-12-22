<?php
/**
 * Admin UI & AJAX controller for WebMNS Inventory Bridge.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WCSSP_Admin_UI {

	/**
	 * Singleton instance.
	 *
	 * @var WCSSP_Admin_UI|null
	 */
	private static $instance = null;

	/**
	 * Get instance.
	 *
	 * @return WCSSP_Admin_UI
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
		add_action( 'admin_menu', array( $this, 'register_admin_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_head', array( $this, 'suppress_foreign_notices_on_plugin_page' ) );

		// AJAX endpoints.
		add_action( 'wp_ajax_wcssp_save_settings', array( $this, 'ajax_save_settings' ) );
		add_action( 'wp_ajax_wcssp_test_sheet', array( $this, 'ajax_test_sheet' ) );
		add_action( 'wp_ajax_wcssp_run_sync', array( $this, 'ajax_run_sync' ) );
		add_action( 'wp_ajax_wcssp_clear_logs', array( $this, 'ajax_clear_logs' ) );
	}

	/**
	 * Add submenu under WooCommerce.
	 */
	public function register_admin_menu() {
		add_submenu_page(
			'woocommerce',
			__( 'WebMNS Inventory Bridge', 'webmns-inventory-bridge' ),
			__( 'Inventory Bridge', 'webmns-inventory-bridge' ),
			'manage_woocommerce',
			'webmns-inventory-bridge',
			array( $this, 'render_dashboard_page' )
		);
	}

	/**
	 * Keep the SaaS dashboard clean from third-party admin banner clutter.
	 */
	public function suppress_foreign_notices_on_plugin_page() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && false !== strpos( $screen->id, 'webmns-inventory-bridge' ) ) {
			remove_all_actions( 'admin_notices' );
			remove_all_actions( 'all_admin_notices' );
		}
	}

	/**
	 * Enqueue styles and scripts strictly on our plugin screen.
	 *
	 * @param string $hook_suffix Current admin page hook.
	 */
	public function enqueue_assets( $hook_suffix ) {
		if ( false === strpos( (string) $hook_suffix, 'webmns-inventory-bridge' ) ) {
			return;
		}

		wp_enqueue_style(
			'wcssp-admin-styles',
			WCSSP_PLUGIN_URL . 'assets/css/admin.css',
			array(),
			WCSSP_VERSION
		);

		wp_enqueue_script(
			'wcssp-admin-scripts',
			WCSSP_PLUGIN_URL . 'assets/js/admin.js',
			array( 'jquery' ),
			WCSSP_VERSION,
			true
		);

		wp_localize_script(
			'wcssp-admin-scripts',
			'wcsspAdmin',
			array(
				'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'wcssp_admin_nonce' ),
				'i18n'     => array(
					'saving'       => __( 'Saving changes...', 'webmns-inventory-bridge' ),
					'saved'        => __( 'Settings saved successfully!', 'webmns-inventory-bridge' ),
					'testing'      => __( 'Connecting to Google Sheets...', 'webmns-inventory-bridge' ),
					'syncing'      => __( 'Running synchronization...', 'webmns-inventory-bridge' ),
					'dryRunTitle'  => __( 'Dry-Run Simulation Results (No Database Changes Made)', 'webmns-inventory-bridge' ),
					'liveRunTitle' => __( 'Live Synchronization Completed', 'webmns-inventory-bridge' ),
					'linked'       => __( 'Zero-Key CSV Linked', 'webmns-inventory-bridge' ),
					'awaiting'     => __( 'Awaiting Sheet URL', 'webmns-inventory-bridge' ),
					'updated'      => __( 'Updated:', 'webmns-inventory-bridge' ),
					'skipped'      => __( 'Skipped (MD5 Hash):', 'webmns-inventory-bridge' ),
					'time'         => __( 'Time:', 'webmns-inventory-bridge' ),
					'colSku'       => __( 'SKU', 'webmns-inventory-bridge' ),
					'colProduct'   => __( 'Product', 'webmns-inventory-bridge' ),
					'colStatus'    => __( 'Status', 'webmns-inventory-bridge' ),
					'colOldPrice'  => __( 'Old Price', 'webmns-inventory-bridge' ),
					'colNewPrice'  => __( 'New Price', 'webmns-inventory-bridge' ),
					'colOldStock'  => __( 'Old Stock', 'webmns-inventory-bridge' ),
					'colNewStock'  => __( 'New Stock', 'webmns-inventory-bridge' ),
					'colNote'      => __( 'Note', 'webmns-inventory-bridge' ),
					'connFailed'   => __( 'Connection failed', 'webmns-inventory-bridge' ),
					'syncFailed'   => __( 'Sync failed', 'webmns-inventory-bridge' ),
					'netError'     => __( 'Network error during synchronization.', 'webmns-inventory-bridge' ),
				),
			)
		);
	}

	/**
	 * AJAX: Save settings.
	 */
	public function ajax_save_settings() {
		check_ajax_referer( 'wcssp_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'webmns-inventory-bridge' ) ) );
		}

		$raw      = isset( $_POST['settings'] ) && is_array( $_POST['settings'] ) ? wp_unslash( $_POST['settings'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$existing = get_option( 'wcssp_settings', array() );
		$clean = array(
			'sheet_url'          => isset( $raw['sheet_url'] ) ? esc_url_raw( trim( $raw['sheet_url'] ) ) : '',
			'sheet_gid'          => isset( $raw['sheet_gid'] ) ? preg_replace( '/[^0-9]/', '', (string) $raw['sheet_gid'] ) : '0',
			'col_sku'            => isset( $raw['col_sku'] ) ? sanitize_text_field( $raw['col_sku'] ) : 'sku',
			'col_regular_price'  => isset( $raw['col_regular_price'] ) ? sanitize_text_field( $raw['col_regular_price'] ) : 'regular_price',
			'col_sale_price'     => isset( $raw['col_sale_price'] ) ? sanitize_text_field( $raw['col_sale_price'] ) : 'sale_price',
			'col_stock_qty'      => isset( $raw['col_stock_qty'] ) ? sanitize_text_field( $raw['col_stock_qty'] ) : 'stock_qty',
			'col_stock_status'   => isset( $raw['col_stock_status'] ) ? sanitize_text_field( $raw['col_stock_status'] ) : 'stock_status',
			'include_variations' => isset( $raw['include_variations'] ) && 'no' === $raw['include_variations'] ? 'no' : 'yes',
			'clean_on_uninstall' => isset( $raw['clean_on_uninstall'] ) && 'yes' === $raw['clean_on_uninstall'] ? 'yes' : 'no',
		);


		// Keep stored values of options that are not part of this form.
		$clean = array_merge( is_array( $existing ) ? $existing : array(), $clean );

		update_option( 'wcssp_settings', $clean );

		wp_send_json_success(
			array(
				'message'  => __( 'Settings saved.', 'webmns-inventory-bridge' ),
				'settings' => $clean,
			)
		);
	}

	/**
	 * AJAX: Test Google Sheets connection & preview first 5 rows + auto-detect columns.
	 */
	public function ajax_test_sheet() {
		check_ajax_referer( 'wcssp_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'webmns-inventory-bridge' ) ) );
		}

		$sheet_url = isset( $_POST['sheet_url'] ) ? esc_url_raw( trim( wp_unslash( $_POST['sheet_url'] ) ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$sheet_gid = isset( $_POST['sheet_gid'] ) ? sanitize_text_field( wp_unslash( $_POST['sheet_gid'] ) ) : '0';

		$data = WCSSP_Sheets_Fetcher::fetch_sheet_data( $sheet_url, $sheet_gid );
		if ( is_wp_error( $data ) ) {
			wp_send_json_error( array( 'message' => $data->get_error_message() ) );
		}

		wp_send_json_success(
			array(
				'message'      => sprintf(
					/* translators: %d: Number of product rows */
					__( 'Connected! Found %d product rows in Google Sheet.', 'webmns-inventory-bridge' ),
					count( $data['rows'] )
				),
				'headers'      => $data['headers'],
				'total_rows'   => count( $data['rows'] ),
				'preview_rows' => array_slice( $data['rows'], 0, 5 ),
			)
		);
	}

	/**
	 * AJAX: Run Dry-Run simulation or Live Synchronization.
	 */
	public function ajax_run_sync() {
		check_ajax_referer( 'wcssp_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'webmns-inventory-bridge' ) ) );
		}

		$dry_run  = isset( $_POST['dry_run'] ) && 'true' === sanitize_text_field( wp_unslash( $_POST['dry_run'] ) );
		$settings = get_option( 'wcssp_settings', array() );

		if ( empty( $settings['sheet_url'] ) ) {
			wp_send_json_error( array( 'message' => __( 'Please configure and save your Google Sheet URL first.', 'webmns-inventory-bridge' ) ) );
		}

		$sheet_data = WCSSP_Sheets_Fetcher::fetch_sheet_data(
			$settings['sheet_url'],
			isset( $settings['sheet_gid'] ) ? $settings['sheet_gid'] : '0'
		);

		if ( is_wp_error( $sheet_data ) ) {
			wp_send_json_error( array( 'message' => $sheet_data->get_error_message() ) );
		}

		$result = WCSSP_Product_Updater::process_rows(
			$sheet_data['rows'],
			$settings,
			$dry_run,
			$dry_run ? 'dry_run' : 'manual'
		);

		wp_send_json_success( $result );
	}

	/**
	 * AJAX: Clear sync logs.
	 */
	public function ajax_clear_logs() {
		check_ajax_referer( 'wcssp_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'webmns-inventory-bridge' ) ) );
		}

		WCSSP_DB_Logger::clear_logs();
		wp_send_json_success( array( 'message' => __( 'Sync history logs cleared.', 'webmns-inventory-bridge' ) ) );
	}


	/**
	 * Render SaaS Admin Dashboard.
	 */
	public function render_dashboard_page() {
		$settings      = get_option( 'wcssp_settings', array() );
		$stats         = get_option( 'wcssp_stats', array( 'total_synced' => 0, 'total_skipped' => 0, 'last_sync' => '' ) );
		$logs          = WCSSP_DB_Logger::get_recent_logs( 30 );
		?>
		<div class="wcssp-app-shell">
			<div id="wcssp-toast-container" class="wcssp-toast-container"></div>

			<!-- Top SaaS Bar -->
			<header class="wcssp-topbar">
				<div class="wcssp-brand">
					<div class="wcssp-logo-box">
						<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
							<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
							<polyline points="14 2 14 8 20 8"></polyline>
							<line x1="8" y1="13" x2="16" y2="13"></line>
							<line x1="8" y1="17" x2="16" y2="17"></line>
						</svg>
					</div>
					<div>
						<div class="wcssp-title-row">
							<h1><?php echo esc_html__( 'WebMNS Inventory Bridge', 'webmns-inventory-bridge' ); ?></h1>
							<span class="wcssp-version">v<?php echo esc_html( WCSSP_VERSION ); ?></span>
							<?php
							?>
						</div>
						<p class="wcssp-subtitle"><?php echo esc_html__( 'Google Sheets price and stock sync with Dry-Run preview', 'webmns-inventory-bridge' ); ?></p>
					</div>
				</div>

				<div class="wcssp-topbar-actions">
					<?php
					?>
				</div>
			</header>

			<!-- KPI Summary Strip -->
			<section class="wcssp-kpi-grid">
				<div class="wcssp-kpi-card">
					<span class="wcssp-kpi-label"><?php echo esc_html__( 'Connection Mode', 'webmns-inventory-bridge' ); ?></span>
					<strong class="wcssp-kpi-value wcssp-text-success">
						<?php echo ! empty( $settings['sheet_url'] ) ? esc_html__( 'Zero-Key CSV Linked', 'webmns-inventory-bridge' ) : esc_html__( 'Awaiting Sheet URL', 'webmns-inventory-bridge' ); ?>
					</strong>
					<span class="wcssp-kpi-meta"><?php echo esc_html__( 'No Google Cloud JSON required', 'webmns-inventory-bridge' ); ?></span>
				</div>
				<div class="wcssp-kpi-card">
					<span class="wcssp-kpi-label"><?php echo esc_html__( 'Total Products Updated', 'webmns-inventory-bridge' ); ?></span>
					<strong class="wcssp-kpi-value"><?php echo esc_html( number_format_i18n( absint( $stats['total_synced'] ) ) ); ?></strong>
					<span class="wcssp-kpi-meta">
						<?php
						echo ! empty( $stats['last_sync'] )
							/* translators: placeholders are replaced with dynamic values. */
							? esc_html( sprintf( __( 'Last run: %s', 'webmns-inventory-bridge' ), $stats['last_sync'] ) )
							: esc_html__( 'No sync executed yet', 'webmns-inventory-bridge' );
						?>
					</span>
				</div>
				<div class="wcssp-kpi-card">
					<span class="wcssp-kpi-label"><?php echo esc_html__( 'DB Writes Saved (Delta Hash)', 'webmns-inventory-bridge' ); ?></span>
					<strong class="wcssp-kpi-value"><?php echo esc_html( number_format_i18n( absint( $stats['total_skipped'] ) ) ); ?></strong>
					<span class="wcssp-kpi-meta"><?php echo esc_html__( 'Unchanged rows skipped via MD5 hash', 'webmns-inventory-bridge' ); ?></span>
				</div>
				<?php
				?>
				<?php
				?>
				<div class="wcssp-kpi-card">
					<span class="wcssp-kpi-label"><?php echo esc_html__( 'Variation Sync', 'webmns-inventory-bridge' ); ?></span>
					<strong class="wcssp-kpi-value"><?php echo ( ! isset( $settings['include_variations'] ) || 'yes' === $settings['include_variations'] ) ? esc_html__( 'Enabled', 'webmns-inventory-bridge' ) : esc_html__( 'Disabled', 'webmns-inventory-bridge' ); ?></strong>
					<span class="wcssp-kpi-meta"><?php echo esc_html__( 'HPOS & CRUD Compliant', 'webmns-inventory-bridge' ); ?></span>
				</div>
				<?php
				?>
			</section>

			<!-- SPA Navigation Tabs -->
			<nav class="wcssp-tabs-nav">
				<button type="button" class="wcssp-tab-btn active" data-tab="tab-connect">
					<?php echo esc_html__( '1. Sheet Connection & Mapper', 'webmns-inventory-bridge' ); ?>
				</button>
				<button type="button" class="wcssp-tab-btn" data-tab="tab-sync">
					<?php echo esc_html__( '2. Dry-Run & Live Sync', 'webmns-inventory-bridge' ); ?>
				</button>
				<?php
				?>
				<?php
				?>
				<button type="button" class="wcssp-tab-btn" data-tab="tab-logs">
					<?php echo esc_html__( '3. Sync Logs', 'webmns-inventory-bridge' ); ?>
				</button>
				<?php
				?>
			</nav>

			<form id="wcssp-settings-form" class="wcssp-main-form">
				<!-- TAB 1: Connection & Column Mapping -->
				<div id="tab-connect" class="wcssp-tab-panel active">
					<div class="wcssp-card">
						<div class="wcssp-card-header">
							<h2><?php echo esc_html__( 'Zero-Key Google Sheet Connection', 'webmns-inventory-bridge' ); ?></h2>
							<p><?php echo esc_html__( 'In Google Sheets, click "Share" -> "Anyone with the link can view", then paste the URL below. No complex Google Cloud JSON keys needed.', 'webmns-inventory-bridge' ); ?></p>
						</div>

						<div class="wcssp-form-grid">
							<div class="wcssp-field wcssp-col-span-2">
								<label for="wcssp_sheet_url"><?php echo esc_html__( 'Google Spreadsheet URL', 'webmns-inventory-bridge' ); ?></label>
								<input type="url" id="wcssp_sheet_url" name="settings[sheet_url]" value="<?php echo esc_attr( isset( $settings['sheet_url'] ) ? $settings['sheet_url'] : '' ); ?>" placeholder="https://docs.google.com/spreadsheets/d/1BxiMVs0XRA5nFMdKvBdBZjgmUUqptlbs74OgvE2upms/edit#gid=0" />
							</div>
							<div class="wcssp-field">
								<label for="wcssp_sheet_gid"><?php echo esc_html__( 'Sheet Tab GID (Default: 0)', 'webmns-inventory-bridge' ); ?></label>
								<input type="text" id="wcssp_sheet_gid" name="settings[sheet_gid]" value="<?php echo esc_attr( isset( $settings['sheet_gid'] ) ? $settings['sheet_gid'] : '0' ); ?>" placeholder="0" />
							</div>
						</div>

						<div class="wcssp-btn-row">
							<button type="button" id="wcssp-btn-test-sheet" class="wcssp-btn wcssp-btn-secondary">
								<?php echo esc_html__( 'Test Connection & Preview First 5 Rows', 'webmns-inventory-bridge' ); ?>
							</button>
						</div>

						<div id="wcssp-sheet-preview-box" class="wcssp-preview-box" style="display:none;"></div>
					</div>

					<div class="wcssp-card">
						<div class="wcssp-card-header">
							<h2><?php echo esc_html__( 'Column Header Mapping', 'webmns-inventory-bridge' ); ?></h2>
							<p><?php echo esc_html__( 'Match the exact column header names from the first row of your Google Sheet.', 'webmns-inventory-bridge' ); ?></p>
						</div>

						<div class="wcssp-form-grid">
							<div class="wcssp-field">
								<label><?php echo esc_html__( 'SKU Column Header (Required)', 'webmns-inventory-bridge' ); ?></label>
								<input type="text" name="settings[col_sku]" value="<?php echo esc_attr( isset( $settings['col_sku'] ) ? $settings['col_sku'] : 'sku' ); ?>" />
							</div>
							<div class="wcssp-field">
								<label><?php echo esc_html__( 'Regular Price Column', 'webmns-inventory-bridge' ); ?></label>
								<input type="text" name="settings[col_regular_price]" value="<?php echo esc_attr( isset( $settings['col_regular_price'] ) ? $settings['col_regular_price'] : 'regular_price' ); ?>" />
							</div>
							<div class="wcssp-field">
								<label><?php echo esc_html__( 'Sale Price Column (Optional)', 'webmns-inventory-bridge' ); ?></label>
								<input type="text" name="settings[col_sale_price]" value="<?php echo esc_attr( isset( $settings['col_sale_price'] ) ? $settings['col_sale_price'] : 'sale_price' ); ?>" />
							</div>
							<div class="wcssp-field">
								<label><?php echo esc_html__( 'Stock Quantity Column', 'webmns-inventory-bridge' ); ?></label>
								<input type="text" name="settings[col_stock_qty]" value="<?php echo esc_attr( isset( $settings['col_stock_qty'] ) ? $settings['col_stock_qty'] : 'stock_qty' ); ?>" />
							</div>
							<div class="wcssp-field">
								<label><?php echo esc_html__( 'Stock Status Column (instock/outofstock)', 'webmns-inventory-bridge' ); ?></label>
								<input type="text" name="settings[col_stock_status]" value="<?php echo esc_attr( isset( $settings['col_stock_status'] ) ? $settings['col_stock_status'] : 'stock_status' ); ?>" />
							</div>
							<div class="wcssp-field">
								<label><?php echo esc_html__( 'Sync Variable Products (Variations)', 'webmns-inventory-bridge' ); ?></label>
								<select name="settings[include_variations]">
									<option value="yes" <?php selected( isset( $settings['include_variations'] ) ? $settings['include_variations'] : 'yes', 'yes' ); ?>><?php echo esc_html__( 'Yes – Update variations by SKU', 'webmns-inventory-bridge' ); ?></option>
									<option value="no" <?php selected( isset( $settings['include_variations'] ) ? $settings['include_variations'] : 'yes', 'no' ); ?>><?php echo esc_html__( 'No – Simple products only', 'webmns-inventory-bridge' ); ?></option>
								</select>
							</div>
						</div>
					</div>
				</div>

				<!-- TAB 2: Dry-Run Simulation & Live Sync -->
				<div id="tab-sync" class="wcssp-tab-panel">
					<div class="wcssp-card">
						<div class="wcssp-card-header">
							<h2><?php echo esc_html__( 'Risk-Free Dry-Run Simulation & Live Batch Sync', 'webmns-inventory-bridge' ); ?></h2>
							<p><?php echo esc_html__( 'Run a Dry-Run first to inspect Old vs. New prices and stock before writing anything to your WooCommerce database.', 'webmns-inventory-bridge' ); ?></p>
						</div>

						<div class="wcssp-action-banner">
							<div class="wcssp-btn-row">
								<button type="button" id="wcssp-btn-dry-run" class="wcssp-btn wcssp-btn-secondary">
									<?php echo esc_html__( 'Run Dry-Run Simulation (Safe Preview)', 'webmns-inventory-bridge' ); ?>
								</button>
								<button type="button" id="wcssp-btn-live-sync" class="wcssp-btn wcssp-btn-primary">
									<?php echo esc_html__( 'Apply Live Synchronization Now', 'webmns-inventory-bridge' ); ?>
								</button>
								<?php
								?>
							</div>
						</div>

						<div id="wcssp-sync-results-container" class="wcssp-results-box" style="display:none;"></div>
					</div>
				</div>

				<?php
				?>

				<!-- TAB 4: Sync History Logs -->
				<div id="tab-logs" class="wcssp-tab-panel">
					<div class="wcssp-card">
						<div class="wcssp-card-header wcssp-flex-between">
							<div>
								<h2><?php echo esc_html__( 'Synchronization Audit Logs', 'webmns-inventory-bridge' ); ?></h2>
								<p><?php echo esc_html__( 'History of synchronization runs.', 'webmns-inventory-bridge' ); ?></p>
							</div>
							<button type="button" id="wcssp-btn-clear-logs" class="wcssp-btn wcssp-btn-secondary">
								<?php echo esc_html__( 'Clear Logs', 'webmns-inventory-bridge' ); ?>
							</button>
						</div>

						<table class="wcssp-table">
							<thead>
								<tr>
									<th><?php echo esc_html__( 'Date / Time', 'webmns-inventory-bridge' ); ?></th>
									<th><?php echo esc_html__( 'Trigger', 'webmns-inventory-bridge' ); ?></th>
									<th><?php echo esc_html__( 'Status', 'webmns-inventory-bridge' ); ?></th>
									<th><?php echo esc_html__( 'Updated', 'webmns-inventory-bridge' ); ?></th>
									<th><?php echo esc_html__( 'Skipped (Hash)', 'webmns-inventory-bridge' ); ?></th>
									<?php
									?>
									<th><?php echo esc_html__( 'Duration', 'webmns-inventory-bridge' ); ?></th>
									<th><?php echo esc_html__( 'Summary', 'webmns-inventory-bridge' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php if ( empty( $logs ) ) : ?>
									<tr>
										<td colspan="<?php echo esc_attr( WCSSP_Freemius::is_pro() ? '8' : '7' ); ?>"><?php echo esc_html__( 'No synchronization logs recorded yet.', 'webmns-inventory-bridge' ); ?></td>
									</tr>
								<?php else : ?>
									<?php foreach ( $logs as $log ) : ?>
										<tr>
											<td><?php echo esc_html( $log['created_at'] ); ?></td>
											<td><code><?php echo esc_html( strtoupper( $log['run_type'] ) ); ?></code></td>
											<td>
												<span class="wcssp-status-pill wcssp-status-<?php echo esc_attr( $log['status'] ); ?>">
													<?php echo esc_html( ucfirst( $log['status'] ) ); ?>
												</span>
											</td>
											<td><strong><?php echo esc_html( $log['updated_count'] ); ?></strong></td>
											<td><?php echo esc_html( $log['skipped_count'] ); ?></td>
											<?php
											?>
											<td><?php echo esc_html( $log['duration_ms'] ); ?> ms</td>
											<td><?php echo esc_html( $log['summary'] ); ?></td>
										</tr>
									<?php endforeach; ?>
								<?php endif; ?>
							</tbody>
						</table>
					</div>
				</div>

				<?php
				?>

				<?php
				?>
				<div class="wcssp-card wcssp-pro-note">
					<p>
						<?php echo esc_html__( 'Scheduled background sync, price markup formulas, Price Guard, rollback and custom meta mapping are available in the separate Pro edition.', 'webmns-inventory-bridge' ); ?>
						<a href="<?php echo esc_url( WCSSP_Freemius::get_upgrade_url() ); ?>"><?php echo esc_html__( 'Learn more', 'webmns-inventory-bridge' ); ?></a>
					</p>
				</div>
				<?php
				?>

				<footer class="wcssp-sticky-footer">
					<label class="wcssp-uninstall-check">
						<input type="checkbox" name="settings[clean_on_uninstall]" value="yes" <?php checked( isset( $settings['clean_on_uninstall'] ) ? $settings['clean_on_uninstall'] : 'no', 'yes' ); ?> />
						<?php echo esc_html__( 'Delete plugin tables and settings on uninstall', 'webmns-inventory-bridge' ); ?>
					</label>
					<button type="submit" id="wcssp-btn-save" class="wcssp-btn wcssp-btn-primary">
						<?php echo esc_html__( 'Save All Settings', 'webmns-inventory-bridge' ); ?>
					</button>
				</footer>
			</form>
		</div>
		<?php
	}
}
