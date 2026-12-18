<?php
/**
 * Scheduled Database Retention, Daily Summary Rollups & Maintenance Tasks.
 *
 * @package SovraSense
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SovraSense_Maintenance {

	const CLEANUP_CRON_HOOK = 'sovrasense_daily_retention_cleanup';
	const ROLLUP_CRON_HOOK  = 'sovrasense_hourly_rollup';
	const RETENTION_DAYS    = 90;

	public static function init() {
		add_action( 'init', array( __CLASS__, 'schedule_crons' ) );
		add_action( self::CLEANUP_CRON_HOOK, array( __CLASS__, 'run_cleanup' ) );
		add_action( self::ROLLUP_CRON_HOOK, array( __CLASS__, 'run_recent_rollup' ) );
	}

	public static function schedule_crons() {
		if ( ! wp_next_scheduled( self::CLEANUP_CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CLEANUP_CRON_HOOK );
		}
		if ( ! wp_next_scheduled( self::ROLLUP_CRON_HOOK ) ) {
			wp_schedule_event( time() + 300, 'hourly', self::ROLLUP_CRON_HOOK );
		}
	}

	public static function run_recent_rollup() {
		$now       = current_time( 'mysql' );
		$today     = gmdate( 'Y-m-d', strtotime( $now ) );
		$yesterday = gmdate( 'Y-m-d', strtotime( $now . ' -1 day' ) );

		self::rollup_date( $yesterday );
		self::rollup_date( $today );
	}

	public static function rollup_date( $date ) {
		global $wpdb;

		$sessions_table    = $wpdb->prefix . 'sovrasense_sessions';
		$events_table      = $wpdb->prefix . 'sovrasense_events';
		$daily_stats_table = $wpdb->prefix . 'sovrasense_daily_stats';

		$day_start = $date . ' 00:00:00';
		$day_end   = $date . ' 23:59:59';
		$now       = current_time( 'mysql' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$session_count = (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i WHERE created_at BETWEEN %s AND %s',
				$sessions_table,
				$day_start,
				$day_end
			)
		);

		self::upsert_daily_stat( $daily_stats_table, $date, 'core', 'sessions', $session_count, 0.00, $now );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$event_rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT event_type, COUNT(*) AS cnt, COUNT(DISTINCT session_uuid) AS uniq_sessions
				 FROM %i
				 WHERE created_at BETWEEN %s AND %s
				 GROUP BY event_type',
				$events_table,
				$day_start,
				$day_end
			),
			ARRAY_A
		);

		foreach ( $event_rows as $row ) {
			self::upsert_daily_stat(
				$daily_stats_table,
				$date,
				'event_type',
				$row['event_type'],
				(int) $row['cnt'],
				(float) $row['uniq_sessions'],
				$now
			);
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$source_rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT referrer_type, COUNT(*) AS cnt
				 FROM %i
				 WHERE created_at BETWEEN %s AND %s
				 GROUP BY referrer_type',
				$sessions_table,
				$day_start,
				$day_end
			),
			ARRAY_A
		);

		foreach ( $source_rows as $row ) {
			self::upsert_daily_stat(
				$daily_stats_table,
				$date,
				'traffic_source',
				$row['referrer_type'],
				(int) $row['cnt'],
				0.00,
				$now
			);
		}
	}

	private static function upsert_daily_stat( $table, $date, $group, $key, $count, $value, $now ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				'INSERT INTO %i (stat_date, metric_group, metric_key, metric_count, metric_value, updated_at)
				 VALUES (%s, %s, %s, %d, %f, %s)
				 ON DUPLICATE KEY UPDATE
				   metric_count = VALUES(metric_count),
				   metric_value = VALUES(metric_value),
				   updated_at = VALUES(updated_at)',
				$table,
				$date,
				$group,
				$key,
				$count,
				$value,
				$now
			)
		);
	}

	public static function run_cleanup() {
		global $wpdb;

		self::run_recent_rollup();

		$retention_days = (int) apply_filters( 'sovrasense_retention_days', self::RETENTION_DAYS );
		if ( $retention_days < 7 ) {
			$retention_days = 7;
		}

		$cutoff         = gmdate( 'Y-m-d H:i:s', strtotime( current_time( 'mysql' ) . " -{$retention_days} days" ) );
		$events_table   = $wpdb->prefix . 'sovrasense_events';
		$sessions_table = $wpdb->prefix . 'sovrasense_sessions';
		$carts_table    = $wpdb->prefix . 'sovrasense_carts';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s LIMIT 5000', $events_table, $cutoff ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE updated_at < %s LIMIT 5000', $sessions_table, $cutoff ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE updated_at < %s LIMIT 5000', $carts_table, $cutoff ) );
	}

	public static function purge_all_data( $include_rules = false ) {
		global $wpdb;

		$tables = array(
			$wpdb->prefix . 'sovrasense_events',
			$wpdb->prefix . 'sovrasense_sessions',
			$wpdb->prefix . 'sovrasense_carts',
			$wpdb->prefix . 'sovrasense_daily_stats',
		);

		if ( $include_rules ) {
			$tables[] = $wpdb->prefix . 'sovrasense_rules';
		}

		foreach ( $tables as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$truncated = $wpdb->query( $wpdb->prepare( 'TRUNCATE TABLE %i', $table ) );

			if ( false === $truncated ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', $table ) );
			}
		}

		delete_transient( 'sovrasense_report_7' );
		delete_transient( 'sovrasense_report_30' );
		delete_transient( 'sovrasense_report_90' );
	}
}