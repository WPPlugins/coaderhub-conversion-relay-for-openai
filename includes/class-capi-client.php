<?php
/**
 * OpenAI Conversions API (CAPI) HTTP client.
 *
 * Endpoint: POST https://bzr.openai.com/v1/events?pid=<PIXEL-ID>
 * Auth:     Authorization: Bearer <CONVERSIONS-API-KEY>
 *
 * @package SignalBridge_OAI
 */

namespace SignalBridge_OAI;

defined( 'ABSPATH' ) || exit;

class Capi_Client {

	/**
	 * Base endpoint for OpenAI Conversions API.
	 */
	const ENDPOINT = 'https://bzr.openai.com/v1/events';

	/**
	 * Send a single conversion event to OpenAI CAPI.
	 *
	 * @param array<string, mixed> $event         Event payload fields (id, type, timestamp_ms, action_source, source_url, oppref).
	 * @param bool|null            $validate_only Override validate_only flag; null uses plugin setting.
	 * @return array{success: bool, http_code: int, retryable: bool, message: string, response_body: string}
	 */
	public static function send_event( array $event, ?bool $validate_only = null ): array {
		$pixel_id = Settings::get_pixel_id();
		$api_key  = Settings::get_api_key();

		if ( '' === $pixel_id || '' === $api_key ) {
			return array(
				'success'       => false,
				'http_code'     => 0,
				'retryable'     => false,
				'message'       => __( 'Missing OpenAI Pixel ID or Conversions API Key.', 'coaderhub-conversion-relay-for-openai' ),
				'response_body' => '',
			);
		}

		$is_validate_only = null !== $validate_only
			? $validate_only
			: (bool) Settings::get( 'validate_only', true );

		$event_payload = array(
			'id'            => (string) ( $event['id'] ?? '' ),
			'type'          => (string) ( $event['type'] ?? 'lead_created' ),
			'timestamp_ms'  => (int) ( $event['timestamp_ms'] ?? round( microtime( true ) * 1000 ) ),
			'action_source' => 'web',
		);

		if ( ! empty( $event['source_url'] ) ) {
			$event_payload['source_url'] = Form_Dispatcher::sanitize_source_url( (string) $event['source_url'] );
		}

		if ( ! empty( $event['oppref'] ) ) {
			$clean_oppref = substr( (string) preg_replace( '/[^a-zA-Z0-9_\-.]/', '', (string) $event['oppref'] ), 0, 255 );
			if ( '' !== $clean_oppref ) {
				$event_payload['oppref'] = $clean_oppref;
			}
		}

		/**
		 * Filter the event payload before dispatch.
		 * Note: Do NOT add PII (names, emails, phones, or form answers).
		 *
		 * @param array $event_payload Sanitized zero-PII event payload.
		 * @param array $event         Raw event metadata.
		 */
		$event_payload = apply_filters( 'sb_oai_event_payload', $event_payload, $event );

		$body = array(
			'validate_only' => $is_validate_only,
			'events'        => array( $event_payload ),
		);

		$url = add_query_arg(
			array( 'pid' => rawurlencode( $pixel_id ) ),
			self::ENDPOINT
		);

		$response = wp_remote_post(
			$url,
			array(
				'timeout'     => 10,
				'redirection' => 0,
				'httpversion' => '1.1',
				'headers'     => array(
					'Authorization' => 'Bearer ' . $api_key,
					'Content-Type'  => 'application/json',
					'User-Agent'    => 'Coaderhub-Conversion-Relay-OpenAI/' . SB_OAI_VERSION . '; WordPress/' . get_bloginfo( 'version' ),
				),
				'body'        => wp_json_encode( $body ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return array(
				'success'       => false,
				'http_code'     => 0,
				'retryable'     => true,
				'message'       => $response->get_error_message(),
				'response_body' => '',
			);
		}

		$http_code     = (int) wp_remote_retrieve_response_code( $response );
		$response_body = (string) wp_remote_retrieve_body( $response );

		if ( $http_code >= 200 && $http_code < 300 ) {
			return array(
				'success'       => true,
				'http_code'     => $http_code,
				'retryable'     => false,
				'message'       => $is_validate_only
					? __( 'Validation succeeded (validate_only=true).', 'coaderhub-conversion-relay-for-openai' )
					: __( 'Event delivered to OpenAI Conversions API.', 'coaderhub-conversion-relay-for-openai' ),
				'response_body' => $response_body,
			);
		}

		// 429 Too Many Requests and 5xx Server Errors are safe to retry with the same event_id.
		$retryable = ( 429 === $http_code || $http_code >= 500 || 408 === $http_code );

		$parsed  = json_decode( $response_body, true );
		$err_msg = '';
		if ( is_array( $parsed ) && ! empty( $parsed['error']['message'] ) ) {
			$err_msg = (string) $parsed['error']['message'];
		} elseif ( is_array( $parsed ) && ! empty( $parsed['message'] ) ) {
			$err_msg = (string) $parsed['message'];
		} else {
			$err_msg = sprintf( 'HTTP %d', $http_code );
		}

		return array(
			'success'       => false,
			'http_code'     => $http_code,
			'retryable'     => $retryable,
			'message'       => sanitize_text_field( $err_msg ),
			'response_body' => substr( sanitize_text_field( $response_body ), 0, 500 ),
		);
	}

	/**
	 * Send a safe dry-run validation ping (`validate_only: true`) from the admin UI.
	 *
	 * @return array{success: bool, http_code: int, retryable: bool, message: string, response_body: string}
	 */
	public static function test_connection(): array {
		$test_event = array(
			'id'           => 'sb_test_' . wp_generate_uuid4(),
			'type'         => (string) Settings::get( 'event_type', 'lead_created' ),
			'timestamp_ms' => (int) round( microtime( true ) * 1000 ),
			'source_url'   => home_url( '/' ),
		);

		return self::send_event( $test_event, true );
	}
}
