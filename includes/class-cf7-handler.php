<?php
/**
 * Contact Form 7 integration handler.
 *
 * Hooks strictly into `wpcf7_mail_sent`, which fires ONLY after CF7 validates
 * the submission and confirms successful mail delivery.
 *
 * Zero-PII: Never reads `$submission->get_posted_data()`.
 *
 * @package SignalBridge_OAI
 */

namespace SignalBridge_OAI;

defined( 'ABSPATH' ) || exit;

class Cf7_Handler {

	/**
	 * Register CF7 hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'wpcf7_mail_sent', array( __CLASS__, 'handle_mail_sent' ), 20, 1 );
	}

	/**
	 * Handle confirmed Contact Form 7 submission.
	 *
	 * @param \WPCF7_ContactForm $contact_form CF7 form instance.
	 * @return void
	 */
	public static function handle_mail_sent( $contact_form ): void {
		$form_id = is_object( $contact_form ) && method_exists( $contact_form, 'id' )
			? (int) $contact_form->id()
			: 0;

		Form_Dispatcher::dispatch( 'cf7', $form_id );
	}
}
