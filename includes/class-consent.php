<?php
/**
 * Advertising consent evaluator.
 *
 * Fail-closed by default: if consent cannot be verified, events are NOT sent.
 *
 * @package SignalBridge_OAI
 */

namespace SignalBridge_OAI;

defined( 'ABSPATH' ) || exit;

class Consent {

	/**
	 * Determine whether the current visitor has granted advertising/marketing consent.
	 *
	 * @return bool
	 */
	public static function has_advertising_consent(): bool {
		$mode    = (string) Settings::get( 'consent_mode', 'wp_consent_api' );
		$allowed = false;

		switch ( $mode ) {
			case 'wp_consent_api':
				if ( function_exists( 'wp_has_consent' ) ) {
					$allowed = (bool) wp_has_consent( 'marketing' );
				}
				break;

			case 'cookie':
				$cookie_name = (string) Settings::get( 'consent_cookie_name', '' );
				$expected    = (string) Settings::get( 'consent_cookie_value', '' );
				$match_mode  = (string) Settings::get( 'consent_cookie_match', 'equals' );

				if ( '' !== $cookie_name && '' !== $expected && isset( $_COOKIE[ $cookie_name ] ) ) {
					$actual = sanitize_text_field( wp_unslash( $_COOKIE[ $cookie_name ] ) );
					if ( 'contains' === $match_mode ) {
						$allowed = false !== stripos( $actual, $expected );
					} else {
						$allowed = 0 === strcasecmp( trim( $actual ), trim( $expected ) );
					}
				}
				break;

			case 'filter':
				$allowed = false;
				break;

			case 'always_allow':
				$allowed = true;
				break;
		}

		/**
		 * Filter advertising consent evaluation.
		 *
		 * @param bool   $allowed Whether advertising consent is granted.
		 * @param string $mode    Configured consent mode.
		 */
		return (bool) apply_filters( 'sb_oai_has_advertising_consent', $allowed, $mode );
	}
}
