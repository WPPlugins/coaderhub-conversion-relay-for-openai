<?php
/**
 * Uninstall routine for Coaderhub Conversion Relay for OpenAI.
 *
 * @package SignalBridge_OAI
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$sb_oai_settings = get_option( 'sb_oai_settings', array() );

if ( is_array( $sb_oai_settings ) && ! empty( $sb_oai_settings['delete_data_on_uninstall'] ) ) {
	global $wpdb;

	delete_option( 'sb_oai_settings' );
	delete_option( 'sb_oai_db_version' );

	wp_clear_scheduled_hook( 'sb_oai_cleanup_logs' );
	wp_unschedule_hook( 'sb_oai_retry_event' );

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, PluginCheck.Security.DirectDB.UnescapedDBParameter
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}sb_oai_events" );
}
