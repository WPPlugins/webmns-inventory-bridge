<?php
/**
 * Product updater: row hashing, Dry-Run preview and live sync.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WCSSP_Product_Updater {

	/**
	 * Apply price formula and psychological rounding (Pro feature).
	 *
	 * @param float|string $raw_price Raw price from sheet.
	 * @param array        $settings  Plugin settings.
	 * @param bool         $is_pro    Whether Pro is active.
	 * @return float|null
	 */
	public static function calculate_final_price( $raw_price, $settings, $is_pro = false ) {
		$clean = preg_replace( '/[^0-9.,-]/', '', (string) $raw_price );
		$clean = str_replace( ',', '.', $clean );
		if ( '' === $clean || ! is_numeric( $clean ) ) {
			return null;
		}

		$price = (float) $clean;
		if ( $price < 0 ) {
			return null;
		}

		return round( max( 0.0, $price ), 2 );
	}

	/**
	 * Compute MD5 Delta Hash for a mapped row so unchanged products skip DB writes.
	 *
	 * @param array $mapped_values Normalized row values.
	 * @return string
	 */
	public static function compute_row_hash( $mapped_values ) {
		ksort( $mapped_values );
		return md5( wp_json_encode( $mapped_values ) );
	}

	/**
	 * Process sheet rows in either Dry-Run mode or Live Sync mode.
	 *
	 * @param array  $rows     Parsed sheet rows.
	 * @param array  $settings Plugin settings.
	 * @param bool   $dry_run  True to simulate changes without mutating WooCommerce database.
	 * @param string $run_type 'manual', 'cron', or 'dry_run'.
	 * @return array Summary report and row-level diff preview.
	 */
	public static function process_rows( $rows, $settings, $dry_run = false, $run_type = 'manual' ) {
		$start_time = microtime( true );
		$is_pro     = WCSSP_Freemius::is_pro();

		$col_sku           = WCSSP_Sheets_Fetcher::normalize_header( isset( $settings['col_sku'] ) ? $settings['col_sku'] : 'sku' );
		$col_reg_price     = WCSSP_Sheets_Fetcher::normalize_header( isset( $settings['col_regular_price'] ) ? $settings['col_regular_price'] : 'regular_price' );
		$col_sale_price    = WCSSP_Sheets_Fetcher::normalize_header( isset( $settings['col_sale_price'] ) ? $settings['col_sale_price'] : 'sale_price' );
		$col_stock_qty     = WCSSP_Sheets_Fetcher::normalize_header( isset( $settings['col_stock_qty'] ) ? $settings['col_stock_qty'] : 'stock_qty' );
		$col_stock_status  = WCSSP_Sheets_Fetcher::normalize_header( isset( $settings['col_stock_status'] ) ? $settings['col_stock_status'] : 'stock_status' );
		$col_custom_meta   = WCSSP_Sheets_Fetcher::normalize_header( isset( $settings['col_custom_meta'] ) ? $settings['col_custom_meta'] : '' );
		$target_meta_key   = isset( $settings['target_custom_meta'] ) ? sanitize_key( $settings['target_custom_meta'] ) : '';

		$allow_variations = ! isset( $settings['include_variations'] ) || 'yes' === $settings['include_variations'];

		$batch_id = 'batch_' . gmdate( 'Ymd_His' ) . '_' . wp_generate_password( 4, false );

		$updated_count       = 0;
		$skipped_count       = 0;
		$guard_blocked_count = 0;
		$error_count         = 0;
		$diffs               = array();

		foreach ( $rows as $row ) {
			$sku = isset( $row[ $col_sku ] ) ? trim( (string) $row[ $col_sku ] ) : '';
			if ( '' === $sku ) {
				++$skipped_count;
				continue;
			}

			$product_id = function_exists( 'wc_get_product_id_by_sku' ) ? wc_get_product_id_by_sku( $sku ) : 0;
			if ( ! $product_id ) {
				++$error_count;
				$diffs[] = array(
					'sku'        => $sku,
					'name'       => __( 'SKU Not Found', 'webmns-inventory-bridge' ),
					'status'     => 'not_found',
					'old_price'  => '-',
					'new_price'  => '-',
					'old_stock'  => '-',
					'new_stock'  => '-',
					'note'       => __( 'No matching WooCommerce product with this SKU.', 'webmns-inventory-bridge' ),
				);
				continue;
			}

			$product = function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : null;
			if ( ! $product ) {
				++$error_count;
				continue;
			}

			if ( $product->is_type( 'variation' ) && ! $allow_variations ) {
				++$skipped_count;
				$diffs[] = array(
					'sku'        => $sku,
					'name'       => $product->get_name(),
					'status'     => 'skipped',
					'old_price'  => (string) $product->get_regular_price(),
					'new_price'  => '-',
					'old_stock'  => (string) $product->get_stock_quantity(),
					'new_stock'  => '-',
					'note'       => __( 'Product variation skipped (variation sync is turned off in settings).', 'webmns-inventory-bridge' ),
				);
				continue;
			}

			$new_reg_price = isset( $row[ $col_reg_price ] ) && '' !== $row[ $col_reg_price ]
				? self::calculate_final_price( $row[ $col_reg_price ], $settings, $is_pro )
				: null;

			$new_sale_price = isset( $row[ $col_sale_price ] ) && '' !== $row[ $col_sale_price ]
				? self::calculate_final_price( $row[ $col_sale_price ], array( 'formula_type' => 'none', 'price_rounding' => 'none' ), false )
				: null;

			$new_stock_qty = isset( $row[ $col_stock_qty ] ) && '' !== $row[ $col_stock_qty ] && is_numeric( $row[ $col_stock_qty ] )
				? (int) $row[ $col_stock_qty ]
				: null;

			$new_stock_status = isset( $row[ $col_stock_status ] ) && '' !== $row[ $col_stock_status ]
				? sanitize_key( $row[ $col_stock_status ] )
				: '';

			$custom_meta_val = null;

			$old_reg_price    = (string) $product->get_regular_price( 'edit' );
			$old_sale_price   = (string) $product->get_sale_price( 'edit' );
			$old_stock_qty    = (string) $product->get_stock_quantity( 'edit' );
			$old_stock_status = (string) $product->get_stock_status( 'edit' );
			$old_row_hash     = (string) $product->get_meta( '_wcssp_row_hash', true );

			// Compute MD5 Delta Hash.
			$hash_payload = array(
				'reg_price'    => null !== $new_reg_price ? (string) $new_reg_price : $old_reg_price,
				'sale_price'   => null !== $new_sale_price ? (string) $new_sale_price : $old_sale_price,
				'stock_qty'    => null !== $new_stock_qty ? (string) $new_stock_qty : $old_stock_qty,
				'stock_status' => '' !== $new_stock_status ? $new_stock_status : $old_stock_status,
				'custom_meta'  => null !== $custom_meta_val ? $custom_meta_val : '',
			);
			$new_row_hash = self::compute_row_hash( $hash_payload );

			$values_unchanged = (
				$new_row_hash === $old_row_hash &&
				$hash_payload['reg_price'] === $old_reg_price &&
				$hash_payload['stock_qty'] === $old_stock_qty &&
				$hash_payload['sale_price'] === $old_sale_price &&
				( null === $custom_meta_val || ( $product->meta_exists( $target_meta_key ) && $product->get_meta( $target_meta_key, true, 'edit' ) === $custom_meta_val ) )
			);

			if ( $values_unchanged ) {
				++$skipped_count;
				$diffs[] = array(
					'sku'        => $sku,
					'name'       => $product->get_name(),
					'status'     => 'unchanged',
					'old_price'  => $old_reg_price,
					'new_price'  => $hash_payload['reg_price'],
					'old_stock'  => $old_stock_qty,
					'new_stock'  => $hash_payload['stock_qty'],
					'note'       => __( 'Skipped via MD5 Delta Hash (no changes).', 'webmns-inventory-bridge' ),
				);
				continue;
			}

			if ( ! $dry_run ) {
				if ( null !== $new_reg_price ) {
					$product->set_regular_price( (string) $new_reg_price );
					if ( null === $new_sale_price || '' === (string) $new_sale_price ) {
						$product->set_price( (string) $new_reg_price );
					}
				}

				if ( null !== $new_sale_price ) {
					$product->set_sale_price( (string) $new_sale_price );
					$product->set_price( (string) $new_sale_price );
				}

				if ( null !== $new_stock_qty ) {
					$product->set_manage_stock( true );
					$product->set_stock_quantity( $new_stock_qty );
					$product->set_stock_status( $new_stock_qty > 0 ? 'instock' : 'outofstock' );
				} elseif ( in_array( $new_stock_status, array( 'instock', 'outofstock', 'onbackorder' ), true ) ) {
					$product->set_stock_status( $new_stock_status );
				}

				$product->update_meta_data( '_wcssp_row_hash', $new_row_hash );
				$product->save();
			}

			++$updated_count;
			$diffs[] = array(
				'sku'        => $sku,
				'name'       => $product->get_name(),
				'status'     => $dry_run ? 'would_update' : 'updated',
				'old_price'  => $old_reg_price,
				'new_price'  => $hash_payload['reg_price'],
				'old_stock'  => $old_stock_qty,
				'new_stock'  => $hash_payload['stock_qty'],
				'note'       => $dry_run
					? __( 'Ready to update (Dry-Run simulation).', 'webmns-inventory-bridge' )
					: __( 'Updated via WooCommerce CRUD.', 'webmns-inventory-bridge' ),
			);
		}

		$duration_ms = (int) round( ( microtime( true ) - $start_time ) * 1000 );

		if ( ! $dry_run ) {
			$stats = get_option(
				'wcssp_stats',
				array(
					'total_synced'  => 0,
					'total_skipped' => 0,
					'last_sync'     => '',
				)
			);
			$stats['total_synced']  = absint( $stats['total_synced'] ) + $updated_count;
			$stats['total_skipped'] = absint( $stats['total_skipped'] ) + $skipped_count;
			$stats['last_sync']     = current_time( 'mysql' );
			update_option( 'wcssp_stats', $stats );

			WCSSP_DB_Logger::log_sync(
				array(
					'run_type'            => $run_type,
					'status'              => $error_count > 0 ? 'warning' : 'success',
					'updated_count'       => $updated_count,
					'skipped_count'       => $skipped_count,
					'guard_blocked_count' => $guard_blocked_count,
					'error_count'         => $error_count,
					'duration_ms'         => $duration_ms,
					'summary'             => sprintf(
						'Updated: %d | Skipped (MD5 Hash): %d | Guard Blocked: %d | Not Found: %d',
						$updated_count,
						$skipped_count,
						$guard_blocked_count,
						$error_count
					),
				)
			);
		}

		return array(
			'dry_run'             => $dry_run,
			'batch_id'            => $batch_id,
			'updated_count'       => $updated_count,
			'skipped_count'       => $skipped_count,
			'guard_blocked_count' => $guard_blocked_count,
			'error_count'         => $error_count,
			'duration_ms'         => $duration_ms,
			'diffs'               => $diffs,
		);
	}

}
