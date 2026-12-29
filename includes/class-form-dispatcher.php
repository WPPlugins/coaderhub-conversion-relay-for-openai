<?php
/**
 * Shared zero-PII conversion dispatcher for supported form plugins.
 *
 * @package SignalBridge_OAI
 */

namespace SignalBridge_OAI;

defined( 'ABSPATH' ) || exit;

class Form_Dispatcher {

	/**
	 * Check whether a form ID is allowed for a given provider ('cf7' or 'gf').
	 *
	 * @param string $provider Provider slug ('cf7' | 'gf').
	 * @param int    $form_id  Form ID.
	 * @return bool
	 */
	public static function is_form_targeted( string $provider, int $form_id ): bool {
		if ( ! Settings::get( "{$provider}_enabled", true ) ) {
			return false;
		}

		$mode = (string) Settings::get( "{$provider}_mode", 'all' );
		if ( 'all' === $mode ) {
			return true;
		}

		$allowed_ids = Settings::get( "{$provider}_form_ids", array() );
		if ( ! is_array( $allowed_ids ) || empty( $allowed_ids ) ) {
			return false;
		}

		return in_array( $form_id, array_map( 'intval', $allowed_ids ), true );
	}

	/**
	 * Record and dispatch a confirmed form conversion with strict Zero-PII.
	 *
	 * @param string $provider   Form provider slug ('cf7' | 'gf').
	 * @param int    $form_id    Form ID.
	 * @param string $source_url Optional pre-resolved source URL.
	 * @return void
	 */
	public static function dispatch( string $provider, int $form_id, string $source_url = '' ): void {
		if ( ! Settings::get( 'enabled', false ) ) {
			return;
		}

		if ( ! Settings::has_credentials() ) {
			return;
		}

		if ( ! self::is_form_targeted( $provider, $form_id ) ) {
			return;
		}

		$event_id      = wp_generate_uuid4();
		$timestamp_ms  = (int) round( microtime( true ) * 1000 );
		$event_type    = (string) Settings::get( 'event_type', 'lead_created' );
		$clean_url     = self::sanitize_source_url( $source_url );
		$validate_only = (bool) Settings::get( 'validate_only', true );

		// Enforce advertising consent before reading attribution cookies or dispatching.
		if ( ! Consent::has_advertising_consent() ) {
			if ( Settings::get( 'log_skipped_consent', true ) ) {
				Event_Queue::enqueue(
					array(
						'event_id'      => $event_id,
						'event_type'    => $event_type,
						'form_provider' => $provider,
						'form_id'       => $form_id,
						'timestamp_ms'  => $timestamp_ms,
						'source_url'    => $clean_url,
						'oppref'        => '',
						'status'        => 'skipped_no_consent',
						'last_error'    => __( 'Skipped: advertising consent not granted.', 'coaderhub-conversion-relay-for-openai' ),
						'validate_only' => $validate_only,
					)
				);
			}
			return;
		}

		$oppref = '';
		if ( Settings::get( 'capture_oppref', true ) && isset( $_COOKIE['__oppref'] ) ) {
			$raw_oppref = sanitize_text_field( wp_unslash( $_COOKIE['__oppref'] ) );
			$oppref     = substr( preg_replace( '/[^a-zA-Z0-9_\-.]/', '', $raw_oppref ), 0, 255 );
		}

		$row_id = Event_Queue::enqueue(
			array(
				'event_id'      => $event_id,
				'event_type'    => $event_type,
				'form_provider' => $provider,
				'form_id'       => $form_id,
				'timestamp_ms'  => $timestamp_ms,
				'source_url'    => $clean_url,
				'oppref'        => $oppref,
				'status'        => 'pending',
				'validate_only' => $validate_only,
			)
		);

		if ( $row_id > 0 ) {
			Event_Queue::dispatch_row( $row_id );
		}
	}

	/**
	 * Sanitize source URL for strict zero-PII compliance.
	 *
	 * Always strips query parameters, fragments, and userinfo, enforces same-host
	 * origin, and redacts personal data (emails, phone numbers, user/profile slugs)
	 * from URL path segments.
	 *
	 * @param string $raw_url Raw URL or empty to fall back to referer/home.
	 * @return string
	 */
	public static function sanitize_source_url( string $raw_url = '' ): string {
		$home_url   = home_url( '/' );
		$home_parts = wp_parse_url( $home_url );
		$home_host  = is_array( $home_parts ) && ! empty( $home_parts['host'] ) ? strtolower( (string) $home_parts['host'] ) : '';

		if ( '' === trim( $raw_url ) ) {
			$referer = wp_get_referer();
			$raw_url = $referer ? $referer : $home_url;
		}

		$parts = wp_parse_url( $raw_url );
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return esc_url_raw( $home_url );
		}

		$scheme = strtolower( (string) $parts['scheme'] );
		$host   = strtolower( (string) $parts['host'] );

		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
			return esc_url_raw( $home_url );
		}

		if ( '' !== $home_host && $host !== $home_host ) {
			return esc_url_raw( $home_url );
		}

		$raw_path       = isset( $parts['path'] ) ? (string) $parts['path'] : '/';
		$has_trail      = '/' !== $raw_path && '/' === substr( $raw_path, -1 );
		$segments       = explode( '/', trim( $raw_path, '/' ) );
		$clean_segments = array();
		$redact_next    = false;

		$pii_prefixes = array(
			'user',
			'users',
			'author',
			'authors',
			'member',
			'members',
			'profile',
			'profiles',
			'account',
			'accounts',
			'customer',
			'customers',
			'client',
			'clients',
			'lead',
			'leads',
			'subscriber',
			'subscribers',
			'order',
			'orders',
			'invoice',
			'invoices',
			'booking',
			'bookings',
			'ticket',
			'tickets',
			'receipt',
			'receipts',
			'payment',
			'payments',
			'reset',
			'reset-password',
			'token',
			'session',
			'checkout',
		);

		foreach ( $segments as $segment ) {
			if ( '' === $segment ) {
				continue;
			}

			// Decode up to twice to catch double-encoded PII (e.g. %2540).
			$decoded = rawurldecode( rawurldecode( $segment ) );

			if ( $redact_next ) {
				$clean_segments[] = 'redacted';
				$redact_next      = false;
				continue;
			}

			if ( in_array( strtolower( $decoded ), $pii_prefixes, true ) ) {
				$clean_segments[] = $segment;
				$redact_next      = true;
				continue;
			}

			// Redact email addresses or @-containing identifiers in path segments.
			if ( false !== strpos( $decoded, '@' ) || preg_match( '/[a-zA-Z0-9._%+\-]+@[a-zA-Z0-9.\-]+\.[a-zA-Z]{2,}/', $decoded ) ) {
				$clean_segments[] = 'redacted';
				continue;
			}

			// Redact UUIDs and long opaque tokens (24+ chars without normal word structure).
			if ( preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $decoded )
				|| preg_match( '/^[a-zA-Z0-9_]{24,}$/', $decoded )
			) {
				$clean_segments[] = 'redacted';
				continue;
			}

			// Redact phone-number-like segments (7+ digits), while preserving YYYY-MM-DD date segments.
			if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $decoded )
				&& preg_match( '/^\+?[\d\s\-().]{7,20}$/', $decoded )
				&& strlen( (string) preg_replace( '/\D/', '', $decoded ) ) >= 7
			) {
				$clean_segments[] = 'redacted';
				continue;
			}

			$clean_segments[] = $segment;
		}

		$clean_path = empty( $clean_segments ) ? '/' : '/' . implode( '/', $clean_segments ) . ( $has_trail ? '/' : '' );
		$port_part  = ! empty( $parts['port'] ) ? ':' . (int) $parts['port'] : '';

		return esc_url_raw( $scheme . '://' . $host . $port_part . $clean_path );
	}
}
