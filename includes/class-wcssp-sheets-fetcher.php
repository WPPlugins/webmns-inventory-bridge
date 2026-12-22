<?php
/**
 * Zero-API-Key Google Sheets CSV Stream Fetcher & Parser.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WCSSP_Sheets_Fetcher {

	/**
	 * Convert any standard Google Sheets sharing URL into a direct CSV export URL.
	 *
	 * @param string $sheet_url Raw Google Sheets URL or direct CSV link.
	 * @param string $gid       Optional tab GID override.
	 * @return string|WP_Error
	 */
	public static function build_csv_export_url( $sheet_url, $gid = '0' ) {
		$sheet_url = trim( (string) $sheet_url );
		if ( empty( $sheet_url ) ) {
			return new WP_Error( 'empty_url', __( 'Google Sheet URL cannot be empty.', 'webmns-inventory-bridge' ) );
		}

		// Extract GID from URL if present (#gid=12345 or ?gid=12345).
		if ( preg_match( '/[#\?&]gid=([0-9]+)/', $sheet_url, $gid_matches ) ) {
			$gid = $gid_matches[1];
		}
		$gid = preg_replace( '/[^0-9]/', '', (string) $gid );
		if ( '' === $gid ) {
			$gid = '0';
		}

		// Match published /spreadsheets/d/e/{PUB_ID}/pub URL.
		if ( preg_match( '#spreadsheets/d/e/([a-zA-Z0-9-_]+)#', $sheet_url, $pub_matches ) ) {
			$pub_id = $pub_matches[1];
			return sprintf( 'https://docs.google.com/spreadsheets/d/e/%s/pub?output=csv&gid=%s', $pub_id, $gid );
		}

		// Match standard /spreadsheets/d/{ID}/ URL.
		if ( preg_match( '#spreadsheets/d/([a-zA-Z0-9-_]+)#', $sheet_url, $matches ) ) {
			$doc_id = $matches[1];
			return sprintf( 'https://docs.google.com/spreadsheets/d/%s/export?format=csv&gid=%s', $doc_id, $gid );
		}

		// Allow direct CSV URLs.
		if ( filter_var( $sheet_url, FILTER_VALIDATE_URL ) ) {
			return esc_url_raw( $sheet_url );
		}

		return new WP_Error( 'invalid_sheet_url', __( 'Invalid Google Sheets URL format. Please paste a valid Google Spreadsheet link.', 'webmns-inventory-bridge' ) );
	}

	/**
	 * Fetch and parse CSV from Google Sheets URL.
	 *
	 * @param string $sheet_url Google Sheets URL.
	 * @param string $gid       Sheet tab GID.
	 * @return array|WP_Error Array with 'headers' and 'rows', or WP_Error.
	 */
	public static function fetch_sheet_data( $sheet_url, $gid = '0' ) {
		$csv_url = self::build_csv_export_url( $sheet_url, $gid );
		if ( is_wp_error( $csv_url ) ) {
			return $csv_url;
		}

		$response = wp_remote_get(
			$csv_url,
			array(
				'timeout'     => 25,
				'redirection' => 5,
				'user-agent'  => 'WebMNS-Inventory-Bridge/' . WCSSP_VERSION . '; ' . home_url(),
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$http_code = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $http_code ) {
			return new WP_Error(
				'http_error',
				sprintf(
					/* translators: %d: HTTP status code */
					__( 'Google Sheets returned HTTP status %d. Make sure sharing is set to "Anyone with the link can view".', 'webmns-inventory-bridge' ),
					$http_code
				)
			);
		}

		$body = (string) wp_remote_retrieve_body( $response );
		if ( empty( $body ) ) {
			return new WP_Error( 'empty_csv', __( 'The fetched Google Sheet is empty.', 'webmns-inventory-bridge' ) );
		}

		// Detect if Google returned an HTML login page instead of CSV.
		if ( false !== stripos( substr( ltrim( $body ), 0, 200 ), '<!DOCTYPE html' ) || false !== stripos( substr( ltrim( $body ), 0, 200 ), '<html' ) ) {
			return new WP_Error(
				'sheet_not_public',
				__( 'This Google Sheet requires sign-in. In Google Sheets, click Share -> "Anyone with the link" -> Viewer.', 'webmns-inventory-bridge' )
			);
		}

		return self::parse_csv_string( $body );
	}

	/**
	 * Parse raw CSV string into associative rows keyed by normalized header names.
	 *
	 * @param string $csv_content Raw CSV content.
	 * @return array|WP_Error
	 */
	public static function parse_csv_string( $csv_content ) {
		// Strip UTF-8 BOM if present.
		$csv_content = preg_replace( '/^\xEF\xBB\xBF/', '', (string) $csv_content );
		$csv_content = str_replace( array( "\r\n", "\r" ), "\n", trim( $csv_content ) );

		if ( '' === $csv_content ) {
			return new WP_Error( 'empty_csv', __( 'CSV content is empty.', 'webmns-inventory-bridge' ) );
		}

		$stream = new SplTempFileObject();
		$stream->fwrite( $csv_content );
		$stream->rewind();
		$raw_headers = $stream->fgetcsv( ',', '"', '' );
		$headers     = array();
		foreach ( $raw_headers as $idx => $header_cell ) {
			$normalized = self::normalize_header( $header_cell );
			$headers[ $idx ] = '' !== $normalized ? $normalized : 'col_' . $idx;
		}

		$rows = array();
		while ( ! $stream->eof() ) {
			$cells = $stream->fgetcsv( ',', '"', '' );
			if ( false === $cells || array( null ) === $cells ) {
				continue;
			}
			$row   = array();
			foreach ( $headers as $idx => $col_key ) {
				$row[ $col_key ] = isset( $cells[ $idx ] ) ? trim( (string) $cells[ $idx ] ) : '';
			}
			$rows[] = $row;
		}

		if ( empty( $rows ) ) {
			return new WP_Error( 'insufficient_rows', __( 'Spreadsheet must contain at least a header row and one product row.', 'webmns-inventory-bridge' ) );
		}

		return array(
			'headers'     => array_values( $headers ),
			'raw_headers' => array_values( $raw_headers ),
			'rows'        => $rows,
		);
	}

	/**
	 * Normalize column header to snake_case key.
	 *
	 * @param string $header Column name.
	 * @return string
	 */
	public static function normalize_header( $header ) {
		$header = strtolower( trim( (string) $header ) );
		$header = preg_replace( '/[^a-z0-9_]+/', '_', $header );
		return trim( $header, '_' );
	}
}
