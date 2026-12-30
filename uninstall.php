<?php
/**
 * Removes the settings (including privacy, REST and header options), log table, cron job and transients of Darja Rihla Shield
 * when the plugin is deleted from the Plugins screen. Deactivating alone keeps
 * the settings and the log.
 *
 * @package Darja_Rihla_Shield
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'darja_rihla_shield_settings' );
delete_option( 'darja_rihla_shield_db_version' );
delete_option( 'darja_rihla_shield_ipblocks' );

wp_clear_scheduled_hook( 'darja_rihla_shield_purge_logs' );

global $wpdb;
if ( isset( $wpdb ) && is_object( $wpdb ) && isset( $wpdb->options ) ) {
	$darja_rihla_shield_like_1 = $wpdb->esc_like( '_transient_darja_rihla_shield_' ) . '%';
	$darja_rihla_shield_like_2 = $wpdb->esc_like( '_transient_timeout_darja_rihla_shield_' ) . '%';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $darja_rihla_shield_like_1, $darja_rihla_shield_like_2 ) );

	$darja_rihla_shield_table = $wpdb->prefix . 'darja_rihla_shield_logs';
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
	$wpdb->query( "DROP TABLE IF EXISTS {$darja_rihla_shield_table}" );
}
