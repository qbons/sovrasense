<?php
/**
 * Handles plugin activation, schema upgrades, and custom database table creation.
 *
 * @package SovraSense
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SovraSense_Activator {

	/**
	 * Database schema version.
	 */
	const DB_VERSION = '1.0.0';

	/**
	 * Run on plugin activation.
	 */
	public static function activate() {
		self::create_tables();
		update_option( 'sovrasense_db_version', self::DB_VERSION );

		if ( ! get_option( 'sovrasense_connection_mode' ) ) {
			update_option( 'sovrasense_connection_mode', 'standalone' );
		}
	}

	/**
	 * Automatically run dbDelta when plugin DB_VERSION increases.
	 */
	public static function maybe_upgrade() {
		$installed_version = get_option( 'sovrasense_db_version', '0.0.0' );
		if ( version_compare( $installed_version, self::DB_VERSION, '<' ) ) {
			self::create_tables();
			update_option( 'sovrasense_db_version', self::DB_VERSION );
		}
	}

	/**
	 * Create or update custom analytics tables using WordPress dbDelta.
	 */
	private static function create_tables() {
		global $wpdb;

		$charset_collate = $wpdb->get_charset_collate();

		$sessions_table    = $wpdb->prefix . 'sovrasense_sessions';
		$events_table      = $wpdb->prefix . 'sovrasense_events';
		$carts_table       = $wpdb->prefix . 'sovrasense_carts';
		$rules_table       = $wpdb->prefix . 'sovrasense_rules';
		$daily_stats_table = $wpdb->prefix . 'sovrasense_daily_stats';

		// 1. Sessions Table.
		$sql_sessions = "CREATE TABLE {$sessions_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			session_uuid varchar(64) NOT NULL,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			ip_hash varchar(64) NOT NULL DEFAULT '',
			device_type varchar(32) NOT NULL DEFAULT 'unknown',
			browser varchar(64) NOT NULL DEFAULT 'unknown',
			os varchar(64) NOT NULL DEFAULT 'unknown',
			country varchar(10) NOT NULL DEFAULT '',
			region varchar(100) NOT NULL DEFAULT '',
			referrer_type varchar(32) NOT NULL DEFAULT 'direct',
			referrer_url text NULL,
			utm_source varchar(100) NOT NULL DEFAULT '',
			utm_medium varchar(100) NOT NULL DEFAULT '',
			utm_campaign varchar(100) NOT NULL DEFAULT '',
			utm_term varchar(100) NOT NULL DEFAULT '',
			utm_content varchar(100) NOT NULL DEFAULT '',
			landing_page text NULL,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY session_uuid (session_uuid),
			KEY created_at (created_at),
			KEY user_id (user_id)
		) {$charset_collate};";

		// 2. Events Table.
		$sql_events = "CREATE TABLE {$events_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			session_uuid varchar(64) NOT NULL,
			event_type varchar(50) NOT NULL,
			event_name varchar(120) NOT NULL DEFAULT '',
			object_id bigint(20) unsigned NOT NULL DEFAULT 0,
			page_url varchar(512) NOT NULL DEFAULT '',
			payload longtext NULL,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY session_uuid (session_uuid),
			KEY event_type_created (event_type, created_at),
			KEY object_id (object_id)
		) {$charset_collate};";

		// 3. Carts Table.
		$sql_carts = "CREATE TABLE {$carts_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			session_uuid varchar(64) NOT NULL,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			customer_email varchar(190) NOT NULL DEFAULT '',
			cart_total decimal(12,2) NOT NULL DEFAULT 0.00,
			currency varchar(10) NOT NULL DEFAULT '',
			cart_items longtext NULL,
			status varchar(20) NOT NULL DEFAULT 'active',
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY session_uuid (session_uuid),
			KEY status_updated (status, updated_at)
		) {$charset_collate};";

		// 4. Custom Event Rules Table.
		$sql_rules = "CREATE TABLE {$rules_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			event_name varchar(120) NOT NULL,
			trigger_type varchar(32) NOT NULL DEFAULT 'click',
			css_selector varchar(255) NOT NULL,
			page_filter varchar(255) NOT NULL DEFAULT '',
			is_active tinyint(1) NOT NULL DEFAULT 1,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY is_active (is_active)
		) {$charset_collate};";

		// 5. Daily Summary Rollup Table.
		$sql_daily_stats = "CREATE TABLE {$daily_stats_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			stat_date date NOT NULL,
			metric_group varchar(50) NOT NULL,
			metric_key varchar(120) NOT NULL DEFAULT '',
			metric_count bigint(20) unsigned NOT NULL DEFAULT 0,
			metric_value decimal(14,2) NOT NULL DEFAULT 0.00,
			updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY date_group_key (stat_date, metric_group, metric_key),
			KEY stat_date (stat_date)
		) {$charset_collate};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		dbDelta( $sql_sessions );
		dbDelta( $sql_events );
		dbDelta( $sql_carts );
		dbDelta( $sql_rules );
		dbDelta( $sql_daily_stats );
	}
}