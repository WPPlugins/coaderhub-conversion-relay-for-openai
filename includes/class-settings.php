<?php
/**
 * Plugin settings management (stored in wp_options under `sb_oai_settings`).
 *
 * @package SignalBridge_OAI
 */

namespace SignalBridge_OAI;

defined( 'ABSPATH' ) || exit;

class Settings {

	/**
	 * Default plugin settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return array(
			// Core API settings.
			'enabled'                  => false,
			'pixel_id'                 => '',
			'api_key'                  => '',
			'validate_only'            => true, // Safe dry-run default for IT review.
			'event_type'               => 'lead_created',

			// Form targeting.
			'cf7_enabled'              => true,
			'cf7_mode'                 => 'all', // 'all' | 'selected'
			'cf7_form_ids'             => array(),
			'gf_enabled'               => true,
			'gf_mode'                  => 'all', // 'all' | 'selected'
			'gf_form_ids'              => array(),

			// Consent & privacy.
			'consent_mode'             => 'wp_consent_api', // 'wp_consent_api' | 'cookie' | 'filter' | 'always_allow'
			'consent_cookie_name'      => 'cmplz_marketing',
			'consent_cookie_value'     => 'allow',
			'consent_cookie_match'     => 'equals', // 'equals' | 'contains'
			'capture_oppref'           => true,
			'strip_source_url_query'   => true,

			// Reliability & logging.
			'max_retries'              => 5,
			'log_retention_days'       => 30,
			'log_skipped_consent'      => true,
			'delete_data_on_uninstall' => false,
		);
	}

	/**
	 * Retrieve all settings merged with defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_all(): array {
		$saved = get_option( SB_OAI_OPTION_KEY, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}

		return wp_parse_args( $saved, self::defaults() );
	}

	/**
	 * Retrieve a single setting value.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Fallback if not set.
	 * @return mixed
	 */
	public static function get( string $key, $default = null ) {
		$all = self::get_all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $default;
	}

	/**
	 * Get effective Pixel ID (wp-config.php constant takes precedence).
	 *
	 * @return string
	 */
	public static function get_pixel_id(): string {
		if ( defined( 'SB_OAI_PIXEL_ID' ) && is_string( SB_OAI_PIXEL_ID ) && '' !== trim( SB_OAI_PIXEL_ID ) ) {
			return trim( SB_OAI_PIXEL_ID );
		}
		return trim( (string) self::get( 'pixel_id', '' ) );
	}

	/**
	 * Get effective Conversions API Key (wp-config.php constant takes precedence).
	 *
	 * @return string
	 */
	public static function get_api_key(): string {
		if ( defined( 'SB_OAI_API_KEY' ) && is_string( SB_OAI_API_KEY ) && '' !== trim( SB_OAI_API_KEY ) ) {
			return trim( SB_OAI_API_KEY );
		}
		return trim( (string) self::get( 'api_key', '' ) );
	}

	/**
	 * Check if Pixel ID is overridden via wp-config.php constant.
	 *
	 * @return bool
	 */
	public static function is_pixel_id_constant(): bool {
		return defined( 'SB_OAI_PIXEL_ID' ) && is_string( SB_OAI_PIXEL_ID ) && '' !== trim( SB_OAI_PIXEL_ID );
	}

	/**
	 * Check if API key is overridden via wp-config.php constant.
	 *
	 * @return bool
	 */
	public static function is_api_key_constant(): bool {
		return defined( 'SB_OAI_API_KEY' ) && is_string( SB_OAI_API_KEY ) && '' !== trim( SB_OAI_API_KEY );
	}

	/**
	 * Check if credentials are configured (not empty or placeholder).
	 *
	 * @return bool
	 */
	public static function has_credentials(): bool {
		$pid = self::get_pixel_id();
		$key = self::get_api_key();

		if ( '' === $pid || '' === $key ) {
			return false;
		}

		// Guard against obvious placeholder values.
		$placeholders = array( 'YOUR_PIXEL_ID', 'YOUR_API_KEY', 'PLACEHOLDER', 'CHANGE_ME' );
		if ( in_array( strtoupper( $pid ), $placeholders, true ) || in_array( strtoupper( $key ), $placeholders, true ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Register WordPress Settings API option.
	 *
	 * @return void
	 */
	public static function register(): void {
		register_setting(
			'sb_oai_settings_group',
			SB_OAI_OPTION_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => self::defaults(),
			)
		);
	}

	/**
	 * Sanitize settings array before saving to wp_options.
	 *
	 * @param mixed $input Raw form input.
	 * @return array<string, mixed>
	 */
	public static function sanitize( $input ): array {
		if ( ! is_array( $input ) ) {
			$input = array();
		}

		$existing = self::get_all();
		$defaults = self::defaults();

		$clean = array();
		$clean['enabled']                  = ! empty( $input['enabled'] );
		$clean['pixel_id']                 = sanitize_text_field( wp_unslash( $input['pixel_id'] ?? $existing['pixel_id'] ) );
		$clean['validate_only']            = ! empty( $input['validate_only'] );

		// Preserve existing API key if masked placeholder is submitted or input is empty when already set.
		$raw_key = isset( $input['api_key'] ) ? trim( sanitize_text_field( wp_unslash( $input['api_key'] ) ) ) : '';
		if ( '' !== $raw_key && ! preg_match( '/^•+$/u', $raw_key ) ) {
			$clean['api_key'] = $raw_key;
		} elseif ( isset( $input['clear_api_key'] ) && '1' === (string) $input['clear_api_key'] ) {
			$clean['api_key'] = '';
		} else {
			$clean['api_key'] = $existing['api_key'];
		}

		$allowed_events = array( 'lead_created', 'purchase', 'sign_up', 'custom' );
		$event_type     = sanitize_key( $input['event_type'] ?? $defaults['event_type'] );
		$clean['event_type'] = in_array( $event_type, $allowed_events, true ) ? $event_type : 'lead_created';

		$clean['cf7_enabled']  = ! empty( $input['cf7_enabled'] );
		$cf7_mode              = sanitize_key( $input['cf7_mode'] ?? $defaults['cf7_mode'] );
		$clean['cf7_mode']     = in_array( $cf7_mode, array( 'all', 'selected' ), true ) ? $cf7_mode : 'all';
		$clean['cf7_form_ids'] = self::sanitize_id_list( $input['cf7_form_ids'] ?? null, $input['cf7_form_ids_csv'] ?? null );

		$clean['gf_enabled']  = ! empty( $input['gf_enabled'] );
		$gf_mode              = sanitize_key( $input['gf_mode'] ?? $defaults['gf_mode'] );
		$clean['gf_mode']     = in_array( $gf_mode, array( 'all', 'selected' ), true ) ? $gf_mode : 'all';
		$clean['gf_form_ids'] = self::sanitize_id_list( $input['gf_form_ids'] ?? null, $input['gf_form_ids_csv'] ?? null );

		$consent_modes         = array( 'wp_consent_api', 'cookie', 'filter', 'always_allow' );
		$consent_mode          = sanitize_key( $input['consent_mode'] ?? $defaults['consent_mode'] );
		$clean['consent_mode'] = in_array( $consent_mode, $consent_modes, true ) ? $consent_mode : 'wp_consent_api';

		$clean['consent_cookie_name']  = sanitize_text_field( wp_unslash( $input['consent_cookie_name'] ?? $defaults['consent_cookie_name'] ) );
		$clean['consent_cookie_value'] = sanitize_text_field( wp_unslash( $input['consent_cookie_value'] ?? $defaults['consent_cookie_value'] ) );

		$match_mode                    = sanitize_key( $input['consent_cookie_match'] ?? $defaults['consent_cookie_match'] );
		$clean['consent_cookie_match'] = in_array( $match_mode, array( 'equals', 'contains' ), true ) ? $match_mode : 'equals';

		$clean['capture_oppref']           = ! empty( $input['capture_oppref'] );
		$clean['strip_source_url_query']   = true; // Always enforced for strict zero-PII compliance.
		$clean['max_retries']              = max( 0, min( 10, absint( $input['max_retries'] ?? $defaults['max_retries'] ) ) );
		$clean['log_retention_days']       = max( 1, min( 365, absint( $input['log_retention_days'] ?? $defaults['log_retention_days'] ) ) );
		$clean['log_skipped_consent']      = ! empty( $input['log_skipped_consent'] );
		$clean['delete_data_on_uninstall'] = ! empty( $input['delete_data_on_uninstall'] );

		return $clean;
	}

	/**
	 * Sanitize a form ID array or comma-separated fallback string.
	 *
	 * @param mixed $ids_input Array of form IDs.
	 * @param mixed $csv_input Comma-separated form IDs.
	 * @return array<int, int>
	 */
	private static function sanitize_id_list( $ids_input, $csv_input ): array {
		if ( ! empty( $ids_input ) && is_array( $ids_input ) ) {
			return array_values( array_unique( array_filter( array_map( 'absint', $ids_input ) ) ) );
		}

		if ( ! empty( $csv_input ) && is_string( $csv_input ) ) {
			$parts = explode( ',', $csv_input );
			return array_values( array_unique( array_filter( array_map( 'absint', $parts ) ) ) );
		}

		return array();
	}
}
