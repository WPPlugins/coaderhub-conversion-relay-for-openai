<?php
/**
 * Plugin Name:       Coaderhub Conversion Relay for OpenAI
 * Description:       Privacy-first server-side integration for the OpenAI Conversions API with Contact Form 7 and Gravity Forms, consent compliance, zero-PII enforcement, and idempotent retries.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Coaderhub
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       coaderhub-conversion-relay-for-openai
 */

defined( 'ABSPATH' ) || exit;

define( 'SB_OAI_VERSION', '1.0.0' );
define( 'SB_OAI_PLUGIN_FILE', __FILE__ );
define( 'SB_OAI_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'SB_OAI_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'SB_OAI_OPTION_KEY', 'sb_oai_settings' );
define( 'SB_OAI_DB_VERSION', '1.1.0' );

require_once SB_OAI_PLUGIN_DIR . 'includes/class-settings.php';
require_once SB_OAI_PLUGIN_DIR . 'includes/class-consent.php';
require_once SB_OAI_PLUGIN_DIR . 'includes/class-capi-client.php';
require_once SB_OAI_PLUGIN_DIR . 'includes/class-event-queue.php';
require_once SB_OAI_PLUGIN_DIR . 'includes/class-form-dispatcher.php';
require_once SB_OAI_PLUGIN_DIR . 'includes/class-cf7-handler.php';
require_once SB_OAI_PLUGIN_DIR . 'includes/class-gf-handler.php';
require_once SB_OAI_PLUGIN_DIR . 'includes/class-admin.php';
require_once SB_OAI_PLUGIN_DIR . 'includes/class-plugin.php';

register_activation_hook( __FILE__, array( 'SignalBridge_OAI\Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'SignalBridge_OAI\Plugin', 'deactivate' ) );

add_action(
	'plugins_loaded',
	static function () {
		SignalBridge_OAI\Plugin::instance()->init();
	}
);
