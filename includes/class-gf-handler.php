<?php
/**
 * Gravity Forms integration handler.
 *
 * Hooks strictly into `gform_after_submission`, which fires ONLY after Gravity Forms
 * validates the submission, passes anti-spam checks, and saves the entry.
 *
 * Zero-PII: Never reads `$entry` field values (names, emails, phones, or answers).
 *
 * @package SignalBridge_OAI
 */

namespace SignalBridge_OAI;

defined( 'ABSPATH' ) || exit;

class Gf_Handler {

	/**
	 * Register Gravity Forms hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'gform_after_submission', array( __CLASS__, 'handle_after_submission' ), 20, 2 );
	}

	/**
	 * Handle confirmed Gravity Forms submission.
	 *
	 * @param array<string, mixed> $entry Gravity Forms entry (not read for PII).
	 * @param array<string, mixed> $form  Gravity Forms form metadata.
	 * @return void
	 */
	public static function handle_after_submission( $entry, $form ): void {
		$form_id    = is_array( $form ) && isset( $form['id'] ) ? (int) $form['id'] : 0;
		$source_url = is_array( $entry ) && ! empty( $entry['source_url'] ) ? (string) $entry['source_url'] : '';

		Form_Dispatcher::dispatch( 'gf', $form_id, $source_url );
	}
}
