<?php
/**
 * Fired when SovraSense is uninstalled (deleted) from WordPress.
 *
 * @package SovraSense
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

$sovrasense_tables = array(
	$wpdb->prefix . 'sovrasense_sessions',
	$wpdb->prefix . 'sovrasense_events',
	$wpdb->prefix . 'sovrasense_carts',
	$wpdb->prefix . 'sovrasense_rules',
	$wpdb->prefix . 'sovrasense_daily_stats',
);

foreach ( $sovrasense_tables as $sovrasense_table ) {
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $sovrasense_table ) );
}

delete_option( 'sovrasense_db_version' );
delete_option( 'sovrasense_connection_mode' );
delete_option( 'sovrasense_mcp_credentials' );
delete_option( 'sovrasense_abandon_webhook_url' );
delete_option( 'sovrasense_abandon_webhook_secret' );
delete_option( 'sovrasense_privacy_settings' );

delete_transient( 'sovrasense_report_7' );
delete_transient( 'sovrasense_report_30' );
delete_transient( 'sovrasense_report_90' );
delete_transient( 'sovrasense_last_mcp_error' );

delete_metadata( 'user', 0, 'sovrasense_dismissed_promos', '', true );
