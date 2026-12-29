<?php
/**
 * Persistent event log and idempotent WP-Cron retry queue.
 *
 * Guarantees a unique `event_id` per confirmed submission and reuses that exact
 * `event_id` and `timestamp_ms` across all retry attempts. Zero PII is stored.
 *
 * @package SignalBridge_OAI
 */

namespace SignalBridge_OAI;

defined( 'ABSPATH' ) || exit;

class Event_Queue {

	/**
	 * WP-Cron hook for retrying failed/transient events.
	 */
	const RETRY_HOOK = 'sb_oai_retry_event';

	/**
	 * WP-Cron hook for daily log retention cleanup.
	 */
	const CLEANUP_HOOK = 'sb_oai_cleanup_logs';

	/**
	 * Object cache group for event queue queries.
	 */
	const CACHE_GROUP = 'sb_oai_events';

	/**
	 * Invalidate cached stats and recent event lists.
	 *
	 * @return void
	 */
	private static function flush_cache(): void {
		wp_cache_delete( 'stats', self::CACHE_GROUP );
		wp_cache_delete( 'recent_50', self::CACHE_GROUP );
	}

	/**
	 * Get custom table name.
	 *
	 * @return string
	 */
	public static function table_name(): string {
		global $wpdb;
		return $wpdb->prefix . 'sb_oai_events';
	}

	/**
	 * Create or update the custom events table.
	 *
	 * @return void
	 */
	public static function create_table(): void {
		global $wpdb;

		$table           = self::table_name();
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			event_id varchar(64) NOT NULL,
			event_type varchar(64) NOT NULL DEFAULT 'lead_created',
			form_provider varchar(16) NOT NULL DEFAULT 'cf7',
			form_id bigint(20) unsigned NOT NULL DEFAULT 0,
			timestamp_ms bigint(20) unsigned NOT NULL,
			source_url varchar(512) NOT NULL DEFAULT '',
			oppref varchar(255) NOT NULL DEFAULT '',
			status varchar(32) NOT NULL DEFAULT 'pending',
			attempts tinyint(3) unsigned NOT NULL DEFAULT 0,
			http_code smallint(5) unsigned NOT NULL DEFAULT 0,
			last_error varchar(500) NOT NULL DEFAULT '',
			validate_only tinyint(1) NOT NULL DEFAULT 0,
			next_retry_at datetime DEFAULT NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY event_id (event_id),
			KEY status_retry (status, next_retry_at),
			KEY created_at (created_at)
		) {$charset_collate};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );

		update_option( 'sb_oai_db_version', SB_OAI_DB_VERSION, false );
	}

	/**
	 * Ensure table exists if plugin was copied without running activation hook.
	 *
	 * @return void
	 */
	public static function maybe_create_table(): void {
		if ( get_option( 'sb_oai_db_version' ) !== SB_OAI_DB_VERSION ) {
			self::create_table();
		}
	}

	/**
	 * Enqueue a new event and return its row ID.
	 *
	 * @param array<string, mixed> $args Event fields.
	 * @return int Inserted row ID, or 0 on failure.
	 */
	public static function enqueue( array $args ): int {
		global $wpdb;

		self::maybe_create_table();

		$now = current_time( 'mysql', true );

		$clean_source_url = Form_Dispatcher::sanitize_source_url( (string) ( $args['source_url'] ?? '' ) );
		$clean_oppref     = substr( (string) preg_replace( '/[^a-zA-Z0-9_\-.]/', '', (string) ( $args['oppref'] ?? '' ) ), 0, 255 );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$inserted = $wpdb->insert(
			self::table_name(),
			array(
				'event_id'      => (string) $args['event_id'],
				'event_type'    => (string) ( $args['event_type'] ?? 'lead_created' ),
				'form_provider' => substr( sanitize_key( (string) ( $args['form_provider'] ?? 'cf7' ) ), 0, 16 ),
				'form_id'       => absint( $args['form_id'] ?? 0 ),
				'timestamp_ms'  => (int) $args['timestamp_ms'],
				'source_url'    => substr( $clean_source_url, 0, 512 ),
				'oppref'        => $clean_oppref,
				'status'        => (string) ( $args['status'] ?? 'pending' ),
				'attempts'      => 0,
				'http_code'     => 0,
				'last_error'    => substr( (string) ( $args['last_error'] ?? '' ), 0, 500 ),
				'validate_only' => ! empty( $args['validate_only'] ) ? 1 : 0,
				'next_retry_at' => null,
				'created_at'    => $now,
				'updated_at'    => $now,
			),
			array( '%s', '%s', '%s', '%d', '%d', '%s', '%s', '%s', '%d', '%d', '%s', '%d', '%s', '%s', '%s' )
		);

		if ( false !== $inserted ) {
			self::flush_cache();
			return (int) $wpdb->insert_id;
		}

		return 0;
	}

	/**
	 * Dispatch (or retry) an event row by ID, reusing its exact `event_id` and `timestamp_ms`.
	 *
	 * @param int $row_id Database row ID.
	 * @return array{success: bool, status: string, message: string}
	 */
	public static function dispatch_row( int $row_id ): array {
		global $wpdb;

		$table = self::table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $row_id ) );

		if ( ! $row ) {
			return array(
				'success' => false,
				'status'  => 'missing',
				'message' => __( 'Event record not found.', 'coaderhub-conversion-relay-for-openai' ),
			);
		}

		// Already finalized.
		if ( in_array( $row->status, array( 'sent', 'validated', 'skipped_no_consent' ), true ) ) {
			return array(
				'success' => true,
				'status'  => $row->status,
				'message' => __( 'Event already completed.', 'coaderhub-conversion-relay-for-openai' ),
			);
		}

		// Do not dispatch queued or scheduled retry events when the integration is disabled.
		if ( ! Settings::get( 'enabled', false ) ) {
			return array(
				'success' => false,
				'status'  => 'disabled',
				'message' => __( 'Integration is disabled. Event dispatch skipped.', 'coaderhub-conversion-relay-for-openai' ),
			);
		}

		// Re-sanitize stored URL before initial or retry dispatch to guarantee zero PII.
		$safe_source_url = Form_Dispatcher::sanitize_source_url( (string) $row->source_url );
		$safe_oppref     = substr( (string) preg_replace( '/[^a-zA-Z0-9_\-.]/', '', (string) $row->oppref ), 0, 255 );

		$result = Capi_Client::send_event(
			array(
				'id'           => $row->event_id,
				'type'         => $row->event_type,
				'timestamp_ms' => (int) $row->timestamp_ms,
				'source_url'   => $safe_source_url,
				'oppref'       => $safe_oppref,
			),
			(bool) $row->validate_only
		);

		$attempts    = (int) $row->attempts + 1;
		$max_retries = (int) Settings::get( 'max_retries', 5 );
		$now         = current_time( 'mysql', true );

		if ( $result['success'] ) {
			$final_status = $row->validate_only ? 'validated' : 'sent';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update(
				$table,
				array(
					'status'        => $final_status,
					'attempts'      => $attempts,
					'http_code'     => (int) $result['http_code'],
					'last_error'    => '',
					'next_retry_at' => null,
					'updated_at'    => $now,
				),
				array( 'id' => $row_id ),
				array( '%s', '%d', '%d', '%s', '%s', '%s' ),
				array( '%d' )
			);

			self::flush_cache();

			return array(
				'success' => true,
				'status'  => $final_status,
				'message' => $result['message'],
			);
		}

		// Decide whether to schedule a retry using the SAME event_id.
		if ( $result['retryable'] && $attempts <= $max_retries ) {
			$delay_seconds = self::get_backoff_seconds( $attempts );
			$next_retry    = gmdate( 'Y-m-d H:i:s', time() + $delay_seconds );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update(
				$table,
				array(
					'status'        => 'retrying',
					'attempts'      => $attempts,
					'http_code'     => (int) $result['http_code'],
					'last_error'    => substr( (string) $result['message'], 0, 500 ),
					'next_retry_at' => $next_retry,
					'updated_at'    => $now,
				),
				array( 'id' => $row_id ),
				array( '%s', '%d', '%d', '%s', '%s', '%s' ),
				array( '%d' )
			);

			self::flush_cache();

			if ( ! wp_next_scheduled( self::RETRY_HOOK, array( $row_id ) ) ) {
				wp_schedule_single_event( time() + $delay_seconds, self::RETRY_HOOK, array( $row_id ) );
			}

			return array(
				'success' => false,
				'status'  => 'retrying',
				'message' => $result['message'],
			);
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update(
			$table,
			array(
				'status'        => 'failed',
				'attempts'      => $attempts,
				'http_code'     => (int) $result['http_code'],
				'last_error'    => substr( (string) $result['message'], 0, 500 ),
				'next_retry_at' => null,
				'updated_at'    => $now,
			),
			array( 'id' => $row_id ),
			array( '%s', '%d', '%d', '%s', '%s', '%s' ),
			array( '%d' )
		);

		self::flush_cache();

		return array(
			'success' => false,
			'status'  => 'failed',
			'message' => $result['message'],
		);
	}

	/**
	 * Exponential backoff schedule in seconds.
	 *
	 * @param int $attempt Attempt count (1-based).
	 * @return int
	 */
	private static function get_backoff_seconds( int $attempt ): int {
		$schedule = array(
			1 => 60,
			2 => 300,
			3 => 900,
			4 => 3600,
			5 => 7200,
		);
		return $schedule[ $attempt ] ?? 7200;
	}

	/**
	 * Fetch recent event logs for the admin dashboard.
	 *
	 * @param int $limit Number of rows.
	 * @return array<int, object>
	 */
	public static function get_recent( int $limit = 50 ): array {
		global $wpdb;
		self::maybe_create_table();

		$cache_key = 'recent_' . $limit;
		$cached    = wp_cache_get( $cache_key, self::CACHE_GROUP );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$table = self::table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} ORDER BY id DESC LIMIT %d", $limit ) );
		$rows = is_array( $rows ) ? $rows : array();

		wp_cache_set( $cache_key, $rows, self::CACHE_GROUP, 60 );
		return $rows;
	}

	/**
	 * Get summary counts by status for the last 30 days.
	 *
	 * @return array<string, int>
	 */
	public static function get_stats(): array {
		global $wpdb;
		self::maybe_create_table();

		$cached = wp_cache_get( 'stats', self::CACHE_GROUP );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$table = self::table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$results = $wpdb->get_results( "SELECT status, COUNT(*) AS cnt FROM {$table} GROUP BY status" );

		$stats = array(
			'sent'               => 0,
			'validated'          => 0,
			'retrying'           => 0,
			'failed'             => 0,
			'skipped_no_consent' => 0,
		);

		if ( is_array( $results ) ) {
			foreach ( $results as $row ) {
				if ( isset( $stats[ $row->status ] ) ) {
					$stats[ $row->status ] = (int) $row->cnt;
				}
			}
		}

		wp_cache_set( 'stats', $stats, self::CACHE_GROUP, 60 );
		return $stats;
	}

	/**
	 * Purge logs older than configured retention days.
	 *
	 * @return void
	 */
	public static function cleanup_old_logs(): void {
		global $wpdb;
		self::maybe_create_table();

		$days   = max( 1, (int) Settings::get( 'log_retention_days', 30 ) );
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - ( $days * DAY_IN_SECONDS ) );
		$table  = self::table_name();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE created_at < %s", $cutoff ) );
		self::flush_cache();
	}

	/**
	 * Clear all event logs.
	 *
	 * @return void
	 */
	public static function clear_all(): void {
		global $wpdb;
		$table = self::table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "TRUNCATE TABLE {$table}" );
		self::flush_cache();
	}
}
