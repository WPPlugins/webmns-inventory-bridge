<?php
/**
 * Sync log storage (and rollback snapshots in the Pro edition).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WCSSP_DB_Logger {

	/**
	 * Create custom database tables for sync logs and rollback snapshots.
	 */
	public static function create_tables() {
		global $wpdb;

		$charset_collate = $wpdb->get_charset_collate();
		$logs_table      = $wpdb->prefix . 'wcssp_sync_logs';
		$snapshots_table = $wpdb->prefix . 'wcssp_rollback_snapshots';

		$sql_logs = "CREATE TABLE {$logs_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			run_type varchar(32) NOT NULL DEFAULT 'manual',
			status varchar(20) NOT NULL DEFAULT 'success',
			updated_count int(11) NOT NULL DEFAULT 0,
			skipped_count int(11) NOT NULL DEFAULT 0,
			guard_blocked_count int(11) NOT NULL DEFAULT 0,
			error_count int(11) NOT NULL DEFAULT 0,
			duration_ms int(11) NOT NULL DEFAULT 0,
			summary text NOT NULL,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY created_at (created_at)
		) {$charset_collate};";

		if ( file_exists( ABSPATH . 'wp-admin/includes/upgrade.php' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
			dbDelta( $sql_logs );
		}
	}

	/**
	 * Insert a new sync log record.
	 *
	 * @param array $data Log entry data.
	 * @return int Inserted ID.
	 */
	public static function log_sync( $data ) {
		global $wpdb;
		$table = $wpdb->prefix . 'wcssp_sync_logs';

		$defaults = array(
			'run_type'            => 'manual',
			'status'              => 'success',
			'updated_count'       => 0,
			'skipped_count'       => 0,
			'guard_blocked_count' => 0,
			'error_count'         => 0,
			'duration_ms'         => 0,
			'summary'             => '',
			'created_at'          => current_time( 'mysql' ),
		);

		$row = wp_parse_args( $data, $defaults );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert(
			$table,
			array(
				'run_type'            => sanitize_key( $row['run_type'] ),
				'status'              => sanitize_key( $row['status'] ),
				'updated_count'       => absint( $row['updated_count'] ),
				'skipped_count'       => absint( $row['skipped_count'] ),
				'guard_blocked_count' => absint( $row['guard_blocked_count'] ),
				'error_count'         => absint( $row['error_count'] ),
				'duration_ms'         => absint( $row['duration_ms'] ),
				'summary'             => sanitize_text_field( $row['summary'] ),
				'created_at'          => sanitize_text_field( $row['created_at'] ),
			),
			array( '%s', '%s', '%d', '%d', '%d', '%d', '%d', '%s', '%s' )
		);

		return (int) $wpdb->insert_id;
	}

	/**
	 * Fetch recent sync logs.
	 *
	 * @param int $limit Max logs to fetch.
	 * @return array
	 */
	public static function get_recent_logs( $limit = 50 ) {
		global $wpdb;
		$table = $wpdb->prefix . 'wcssp_sync_logs';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$results = $wpdb->get_results(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT * FROM {$table} ORDER BY id DESC LIMIT %d",
				absint( $limit )
			),
			ARRAY_A
		);

		return is_array( $results ) ? $results : array();
	}

	/**
	 * Clear all sync logs.
	 */
	public static function clear_logs() {
		global $wpdb;
		$table = $wpdb->prefix . 'wcssp_sync_logs';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$wpdb->query( "TRUNCATE TABLE {$table}" );
	}
}
