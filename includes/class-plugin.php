<?php
/**
 * Main plugin orchestrator.
 *
 * @package SignalBridge_OAI
 */

namespace SignalBridge_OAI;

defined( 'ABSPATH' ) || exit;

class Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Get singleton instance.
	 *
	 * @return Plugin
	 */
	public static function instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Initialize plugin subsystems.
	 *
	 * @return void
	 */
	public function init(): void {
		add_action( 'admin_init', array( Settings::class, 'register' ) );
		add_action( Event_Queue::RETRY_HOOK, array( Event_Queue::class, 'dispatch_row' ), 10, 1 );
		add_action( Event_Queue::CLEANUP_HOOK, array( Event_Queue::class, 'cleanup_old_logs' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_frontend_assets' ) );

		Cf7_Handler::init();
		Gf_Handler::init();

		if ( is_admin() ) {
			Admin::init();
		}
	}

	/**
	 * Enqueue optional consent-aware `oppref` click-ID capture script.
	 *
	 * @return void
	 */
	public function enqueue_frontend_assets(): void {
		if ( ! Settings::get( 'enabled', false ) || ! Settings::get( 'capture_oppref', true ) ) {
			return;
		}

		// Only enqueue if advertising consent is granted so no tracking cookie is set without consent.
		if ( ! Consent::has_advertising_consent() ) {
			return;
		}

		wp_enqueue_script(
			'sb-oai-oppref',
			SB_OAI_PLUGIN_URL . 'assets/js/oppref.js',
			array(),
			SB_OAI_VERSION,
			true
		);
	}

	/**
	 * Plugin activation routine.
	 *
	 * @return void
	 */
	public static function activate(): void {
		if ( false === get_option( SB_OAI_OPTION_KEY ) ) {
			add_option( SB_OAI_OPTION_KEY, Settings::defaults(), '', false );
		}

		Event_Queue::create_table();

		if ( ! wp_next_scheduled( Event_Queue::CLEANUP_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', Event_Queue::CLEANUP_HOOK );
		}
	}

	/**
	 * Plugin deactivation routine.
	 *
	 * @return void
	 */
	public static function deactivate(): void {
		wp_clear_scheduled_hook( Event_Queue::CLEANUP_HOOK );
		wp_unschedule_hook( Event_Queue::RETRY_HOOK );
	}
}
