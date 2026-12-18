<?php
/**
 * Analytics Reporting REST API & Two-Tab WP Admin Dashboard Renderer.
 *
 * @package SovraSense
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SovraSense_Admin_Dashboard {

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_report_routes' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_dashboard_assets' ) );
	}

	public static function enqueue_dashboard_assets( $hook ) {
		if ( 'toplevel_page_sovrasense' !== $hook ) {
			return;
		}

		wp_enqueue_script(
			'sovrasense-chartjs',
			SOVRASENSE_URL . 'assets/js/chart.umd.min.js',
			array(),
			'4.6.3',
			true
		);

		wp_enqueue_script(
			'sovrasense-dashboard',
			SOVRASENSE_URL . 'assets/js/sovrasense-admin-dashboard.js',
			array( 'sovrasense-chartjs' ),
			SOVRASENSE_VERSION,
			true
		);

		wp_localize_script(
			'sovrasense-dashboard',
			'sovrasenseDashboardConfig',
			array(
				'endpoint'          => esc_url_raw( rest_url( 'sovrasense/v1/report' ) ),
				'nonce'             => wp_create_nonce( 'wp_rest' ),
				'woocommerceActive' => sovrasense_is_woocommerce_active(),
				'currency'          => function_exists( 'get_woocommerce_currency_symbol' ) ? html_entity_decode( get_woocommerce_currency_symbol() ) : '$',
			)
		);
	}

	public static function register_report_routes() {
		register_rest_route(
			'sovrasense/v1',
			'/report',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_report_data' ),
				'permission_callback' => function () {
					return current_user_can( 'manage_options' );
				},
			)
		);
	}

	public static function get_report_data( WP_REST_Request $request ) {
		$days = isset( $request['days'] ) ? absint( $request['days'] ) : 7;
		if ( ! in_array( $days, array( 7, 30, 90 ), true ) ) {
			$days = 7;
		}

		$force_refresh = ! empty( $request['refresh'] );
		$cache_key     = 'sovrasense_report_' . $days;

		if ( ! $force_refresh ) {
			$cached = get_transient( $cache_key );
			if ( false !== $cached ) {
				return new WP_REST_Response( $cached, 200 );
			}
		}

		global $wpdb;
		$sessions_table = $wpdb->prefix . 'sovrasense_sessions';
		$events_table   = $wpdb->prefix . 'sovrasense_events';
		$carts_table    = $wpdb->prefix . 'sovrasense_carts';

		$now_mysql      = current_time( 'mysql' );
		$start_datetime = gmdate( 'Y-m-d 00:00:00', strtotime( $now_mysql . " -{$days} days" ) );

		// 1. Visitor Sessions (Consented + Ephemeral Cookieless) & Pageviews.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$consented_sessions = (int) $wpdb->get_var(
			$wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE created_at >= %s', $sessions_table, $start_datetime )
		);

		$ephemeral_like = $wpdb->esc_like( 'ephemeral_' ) . '%';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$cookieless_visits = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(DISTINCT session_uuid)
				 FROM %i
				 WHERE event_type = 'pageview'
				   AND session_uuid LIKE %s
				   AND created_at >= %s",
				$events_table,
				$ephemeral_like,
				$start_datetime
			)
		);

		$total_visitors = $consented_sessions + $cookieless_visits;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$total_pageviews = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE event_type = 'pageview' AND created_at >= %s", $events_table, $start_datetime )
		);

		// Daily Visitors & Pageviews timeline for Website tab.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$daily_pv_rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT DATE(created_at) AS day,
				        COUNT(*) AS pageviews,
				        COUNT(DISTINCT session_uuid) AS visitors
				 FROM %i
				 WHERE event_type = 'pageview'
				   AND created_at >= %s
				 GROUP BY DATE(created_at)
				 ORDER BY day ASC",
				$events_table,
				$start_datetime
			),
			ARRAY_A
		);

		// 2. Sales & Revenue from WooCommerce Orders.
		$sales_data   = self::get_woocommerce_sales_metrics( $start_datetime );
		$daily_series = self::build_daily_timeline( $days, $now_mysql, $daily_pv_rows, $sales_data['daily_revenue'], $sales_data['daily_orders'] );

		// 3. Conversion Funnel (Strictly Tracked Storefront Sessions so historical/admin orders don't distort %).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$funnel_rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT event_type, COUNT(DISTINCT session_uuid) AS unique_sessions
				 FROM %i
				 WHERE event_type IN ('product_view', 'add_to_cart', 'begin_checkout', 'purchase')
				   AND created_at >= %s
				 GROUP BY event_type",
				$events_table,
				$start_datetime
			),
			ARRAY_A
		);

		$funnel_map = array(
			'product_view'   => 0,
			'add_to_cart'    => 0,
			'begin_checkout' => 0,
			'purchase'       => 0,
		);
		foreach ( $funnel_rows as $row ) {
			$funnel_map[ $row['event_type'] ] = (int) $row['unique_sessions'];
		}

		// Ensure funnel top-of-funnel sessions is at least the maximum tracked funnel stage.
		$funnel_sessions = max(
			$total_visitors,
			$funnel_map['product_view'],
			$funnel_map['add_to_cart'],
			$funnel_map['begin_checkout'],
			$funnel_map['purchase']
		);

		$funnel_conversion_rate = $funnel_sessions > 0
			? round( ( $funnel_map['purchase'] / $funnel_sessions ) * 100, 2 )
			: 0;

		// 4. Product Performance & Recent Shopper Journeys (eCommerce tab).
		$top_products     = self::get_product_performance( $events_table, $start_datetime );
		$shopper_journeys = self::get_recent_shopper_journeys( $sessions_table, $events_table, $carts_table, $start_datetime );

		// 5. Traffic Sources.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$traffic_sources = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT referrer_type AS source, COUNT(*) AS sessions
				 FROM %i
				 WHERE created_at >= %s
				 GROUP BY referrer_type
				 ORDER BY sessions DESC',
				$sessions_table,
				$start_datetime
			),
			ARRAY_A
		);

		if ( $cookieless_visits > 0 ) {
			$traffic_sources[] = array(
				'source'   => 'cookieless (anonymous)',
				'sessions' => $cookieless_visits,
			);
		}

		// 6. Campaign Attribution / UTMs.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$campaigns = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT COALESCE(NULLIF(utm_source, ''), '(none)') AS utm_source,
				        COALESCE(NULLIF(utm_medium, ''), '(none)') AS utm_medium,
				        COALESCE(NULLIF(utm_campaign, ''), '(none)') AS utm_campaign,
				        COUNT(*) AS sessions
				 FROM %i
				 WHERE created_at >= %s
				   AND (utm_source != '' OR utm_medium != '' OR utm_campaign != '')
				 GROUP BY utm_source, utm_medium, utm_campaign
				 ORDER BY sessions DESC
				 LIMIT 10",
				$sessions_table,
				$start_datetime
			),
			ARRAY_A
		);

		// 7. Device & Browser Info.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$devices = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT device_type, COUNT(*) AS sessions
				 FROM %i
				 WHERE created_at >= %s
				 GROUP BY device_type
				 ORDER BY sessions DESC',
				$sessions_table,
				$start_datetime
			),
			ARRAY_A
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$browsers = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT browser, COUNT(*) AS sessions
				 FROM %i
				 WHERE created_at >= %s
				 GROUP BY browser
				 ORDER BY sessions DESC
				 LIMIT 6',
				$sessions_table,
				$start_datetime
			),
			ARRAY_A
		);

		// 8. Geographic Data.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$locations = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT COALESCE(NULLIF(country, ''), 'Unknown') AS country,
				        COALESCE(NULLIF(region, ''), '-') AS region,
				        COUNT(*) AS sessions
				 FROM %i
				 WHERE created_at >= %s
				 GROUP BY country, region
				 ORDER BY sessions DESC
				 LIMIT 10",
				$sessions_table,
				$start_datetime
			),
			ARRAY_A
		);

		// 9. Cart Abandonment Data.
		$abandonment = self::get_cart_abandonment_metrics( $carts_table, $start_datetime );

		// 10. Search Terms.
		$search_terms = self::get_search_metrics( $events_table, $start_datetime );

		// 11. Web Vitals, Engagement & Checkout Friction.
		$web_vitals        = self::get_web_vitals_metrics( $events_table, $start_datetime );
		$engagement        = self::get_engagement_metrics( $events_table, $start_datetime );
		$checkout_friction = self::get_checkout_friction_metrics( $events_table, $start_datetime );

		// 12. Custom Events.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$custom_events = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT event_name, COUNT(*) AS hits, COUNT(DISTINCT session_uuid) AS unique_users
				 FROM %i
				 WHERE event_type = 'custom'
				   AND created_at >= %s
				 GROUP BY event_name
				 ORDER BY hits DESC
				 LIMIT 15",
				$events_table,
				$start_datetime
			),
			ARRAY_A
		);

		$content_performance = self::get_content_performance( $events_table, $start_datetime );

		$report = array(
			'woocommerce_active'  => sovrasense_is_woocommerce_active(),
			'kpis'                => array(
				'sessions'               => $total_visitors,
				'consented_sessions'     => $consented_sessions,
				'cookieless_visits'      => $cookieless_visits,
				'pageviews'              => $total_pageviews,
				'revenue'                => $sales_data['total_revenue'],
				'orders'                 => $sales_data['orders_count'],
				'avg_order_value'        => $sales_data['avg_order_value'],
				'conversion_rate'        => $funnel_conversion_rate,
				'tracked_purchases'      => $funnel_map['purchase'],
				'abandonment_rate'       => $abandonment['abandonment_rate'],
				'abandoned_value'        => $abandonment['abandoned_value'],
			),
			'daily_series'        => $daily_series,
			'funnel'              => array(
				'sessions'       => $funnel_sessions,
				'product_view'   => $funnel_map['product_view'],
				'add_to_cart'    => $funnel_map['add_to_cart'],
				'begin_checkout' => $funnel_map['begin_checkout'],
				'purchase'       => $funnel_map['purchase'],
			),
			'shopper_journeys'    => $shopper_journeys,
			'top_products'        => $top_products,
			'traffic_sources'     => $traffic_sources,
			'campaigns'           => $campaigns,
			'devices'             => $devices,
			'browsers'            => $browsers,
			'locations'           => $locations,
			'abandoned_carts'     => $abandonment['recent_carts'],
			'search_terms'        => $search_terms,
			'web_vitals'          => $web_vitals,
			'engagement'          => $engagement,
			'checkout_friction'   => $checkout_friction,
			'custom_events'       => $custom_events,
			'content_performance' => $content_performance,
		);

		set_transient( $cache_key, $report, 5 * MINUTE_IN_SECONDS );

		return new WP_REST_Response( $report, 200 );
	}

	private static function get_woocommerce_sales_metrics( $start_datetime ) {
		$result = array(
			'total_revenue'   => 0.0,
			'orders_count'    => 0,
			'avg_order_value' => 0.0,
			'daily_revenue'   => array(),
			'daily_orders'    => array(),
		);

		if ( ! function_exists( 'wc_get_orders' ) ) {
			return $result;
		}

		$orders = wc_get_orders(
			array(
				'status'       => array( 'wc-completed', 'wc-processing' ),
				'date_created' => '>=' . $start_datetime,
				'limit'        => -1,
			)
		);

		foreach ( $orders as $order ) {
			if ( ! $order instanceof WC_Order ) {
				continue;
			}
			$net = max( 0, (float) $order->get_total() - (float) $order->get_total_refunded() );
			$result['total_revenue'] += $net;
			$result['orders_count']++;

			$date_created = $order->get_date_created();
			if ( $date_created ) {
				$day = $date_created->date( 'Y-m-d' );
				if ( ! isset( $result['daily_revenue'][ $day ] ) ) {
					$result['daily_revenue'][ $day ] = 0.0;
					$result['daily_orders'][ $day ]  = 0;
				}
				$result['daily_revenue'][ $day ] += $net;
				$result['daily_orders'][ $day ]++;
			}
		}

		$result['total_revenue'] = round( $result['total_revenue'], 2 );
		if ( $result['orders_count'] > 0 ) {
			$result['avg_order_value'] = round( $result['total_revenue'] / $result['orders_count'], 2 );
		}

		return $result;
	}

	private static function build_daily_timeline( $days, $now_mysql, $pv_rows, $revenue_by_day, $orders_by_day ) {
		$visitors_map  = array();
		$pageviews_map = array();
		foreach ( $pv_rows as $r ) {
			$visitors_map[ $r['day'] ]  = (int) $r['visitors'];
			$pageviews_map[ $r['day'] ] = (int) $r['pageviews'];
		}

		$timeline = array();
		for ( $i = $days; $i >= 0; $i-- ) {
			$day        = gmdate( 'Y-m-d', strtotime( $now_mysql . " -{$i} days" ) );
			$timeline[] = array(
				'date'      => $day,
				'sessions'  => isset( $visitors_map[ $day ] ) ? $visitors_map[ $day ] : 0,
				'pageviews' => isset( $pageviews_map[ $day ] ) ? $pageviews_map[ $day ] : 0,
				'revenue'   => isset( $revenue_by_day[ $day ] ) ? round( (float) $revenue_by_day[ $day ], 2 ) : 0,
				'orders'    => isset( $orders_by_day[ $day ] ) ? (int) $orders_by_day[ $day ] : 0,
			);
		}

		return $timeline;
	}

	/**
	 * Build recent chronological shopper journeys (checkout / cart stories) for the eCommerce tab.
	 */
	private static function get_recent_shopper_journeys( $sessions_table, $events_table, $carts_table, $start_datetime ) {
		global $wpdb;

		if ( ! sovrasense_is_woocommerce_active() ) {
			return array();
		}

		// Find recent sessions that interacted with products, carts, or checkout.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$recent_uuids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT session_uuid
				 FROM %i
				 WHERE event_type IN ('product_view', 'add_to_cart', 'begin_checkout', 'checkout_error', 'invalid_coupon', 'purchase')
				   AND created_at >= %s
				 GROUP BY session_uuid
				 ORDER BY MAX(id) DESC
				 LIMIT 8",
				$events_table,
				$start_datetime
			)
		);

		if ( empty( $recent_uuids ) ) {
			return array();
		}

		$journeys = array();
		foreach ( $recent_uuids as $uuid ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$session = $wpdb->get_row(
				$wpdb->prepare(
					'SELECT device_type, browser, referrer_type, country, created_at
					 FROM %i
					 WHERE session_uuid = %s',
					$sessions_table,
					$uuid
				),
				ARRAY_A
			);

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$cart = $wpdb->get_row(
				$wpdb->prepare(
					'SELECT customer_email, cart_total, currency, status
					 FROM %i
					 WHERE session_uuid = %s',
					$carts_table,
					$uuid
				),
				ARRAY_A
			);

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$steps = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT event_type, event_name, object_id, page_url, payload, created_at
					 FROM %i
					 WHERE session_uuid = %s
					   AND event_type NOT IN ('web_vitals', 'page_engagement', 'product_impressions')
					 ORDER BY id ASC
					 LIMIT 30",
					$events_table,
					$uuid
				),
				ARRAY_A
			);

			$formatted_steps = array();
			$outcome         = 'browsing';

			foreach ( $steps as $st ) {
				$payload = ! empty( $st['payload'] ) ? json_decode( (string) $st['payload'], true ) : array();
				$detail  = '';

				if ( 'pageview' === $st['event_type'] && ! empty( $payload['title'] ) ) {
					$detail = (string) $payload['title'];
				} elseif ( 'product_view' === $st['event_type'] ) {
					$detail = ! empty( $payload['product_name'] ) ? (string) $payload['product_name'] : ( $st['object_id'] ? get_the_title( (int) $st['object_id'] ) : '' );
				} elseif ( 'add_to_cart' === $st['event_type'] ) {
					$pname  = $st['object_id'] ? get_the_title( (int) $st['object_id'] ) : 'Item';
					$qty    = isset( $payload['quantity'] ) ? (int) $payload['quantity'] : 1;
					$detail = $qty . 'x ' . $pname;
					if ( 'purchased' !== $outcome ) {
						$outcome = 'cart_added';
					}
				} elseif ( 'begin_checkout' === $st['event_type'] ) {
					$detail = isset( $payload['cart_total'] ) ? 'Cart: ' . $payload['cart_total'] : '';
					if ( 'purchased' !== $outcome ) {
						$outcome = 'checkout_started';
					}
				} elseif ( 'invalid_coupon' === $st['event_type'] ) {
					$detail = ! empty( $payload['coupon_code'] ) ? 'Code: ' . $payload['coupon_code'] : '';
				} elseif ( 'checkout_error' === $st['event_type'] ) {
					$detail = ! empty( $payload['error_message'] ) ? (string) $payload['error_message'] : '';
				} elseif ( 'payment_method_selected' === $st['event_type'] ) {
					$detail = ! empty( $payload['payment_method'] ) ? (string) $payload['payment_method'] : '';
				} elseif ( 'purchase' === $st['event_type'] ) {
					$detail  = isset( $payload['order_id'] ) ? 'Order #' . $payload['order_id'] : '';
					$outcome = 'purchased';
				}

				$formatted_steps[] = array(
					'type'   => $st['event_type'],
					'label'  => $st['event_name'],
					'detail' => $detail,
					'time'   => gmdate( 'H:i:s', strtotime( $st['created_at'] ) ),
				);
			}

			if ( is_array( $cart ) && ! empty( $cart['status'] ) ) {
				if ( 'converted' === $cart['status'] ) {
					$outcome = 'purchased';
				} elseif ( 'abandoned' === $cart['status'] && 'purchased' !== $outcome ) {
					$outcome = 'abandoned';
				}
			}

			$label_who = ( is_array( $cart ) && ! empty( $cart['customer_email'] ) )
				? $cart['customer_email']
				: 'Shopper #' . substr( $uuid, 0, 8 );

			$journeys[] = array(
				'session_uuid' => $uuid,
				'label'        => $label_who,
				'outcome'      => $outcome,
				'device'       => is_array( $session ) ? ucfirst( $session['device_type'] ) . ' · ' . $session['browser'] : 'Cookieless Session',
				'source'       => is_array( $session ) ? ucfirst( $session['referrer_type'] ) : 'Direct',
				'cart_total'   => is_array( $cart ) ? (float) $cart['cart_total'] : 0,
				'steps'        => $formatted_steps,
			);
		}

		return $journeys;
	}

	private static function get_product_performance( $events_table, $start_datetime ) {
		global $wpdb;

		if ( ! sovrasense_is_woocommerce_active() ) {
			return array();
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$view_rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT object_id, COUNT(*) AS views
				 FROM %i
				 WHERE event_type = 'product_view'
				   AND object_id > 0
				   AND created_at >= %s
				 GROUP BY object_id",
				$events_table,
				$start_datetime
			),
			ARRAY_A
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$imp_rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT payload
				 FROM %i
				 WHERE event_type = 'product_impressions'
				   AND created_at >= %s
				 LIMIT 2500",
				$events_table,
				$start_datetime
			),
			ARRAY_A
		);

		$max_products       = 500;
		$max_ids_per_event  = 50;
		$stats              = array();
		$ensure_product     = function ( $pid ) use ( &$stats, $max_products ) {
			if ( isset( $stats[ $pid ] ) ) {
				return true;
			}
			if ( count( $stats ) >= $max_products ) {
				return false;
			}
			$stats[ $pid ] = array(
				'product_id'   => $pid,
				'views'        => 0,
				'impressions'  => 0,
				'units_sold'   => 0,
				'net_revenue'  => 0.0,
				'refund_count' => 0,
			);
			return true;
		};

		// 1. Prioritize real WooCommerce orders first so impressions cannot crowd out actual sales.
		if ( function_exists( 'wc_get_orders' ) ) {
			$orders = wc_get_orders(
				array(
					'status'       => array( 'wc-completed', 'wc-processing', 'wc-refunded' ),
					'date_created' => '>=' . $start_datetime,
					'limit'        => -1,
				)
			);

			foreach ( $orders as $order ) {
				if ( ! $order instanceof WC_Order ) {
					continue;
				}
				$is_full_refund = ( 'refunded' === $order->get_status() );

				foreach ( $order->get_items() as $item ) {
					if ( ! $item instanceof WC_Order_Item_Product ) {
						continue;
					}
					$pid = (int) $item->get_product_id();
					if ( $pid <= 0 || ! $ensure_product( $pid ) ) {
						continue;
					}

					$qty          = max( 0, (int) $item->get_quantity() );
					$line_total   = (float) $item->get_total();
					$refunded_qty = abs( (int) $order->get_qty_refunded_for_item( $item->get_id() ) );
					$refunded_amt = abs( (float) $order->get_total_refunded_for_item( $item->get_id() ) );

					if ( $is_full_refund ) {
						$stats[ $pid ]['refund_count'] += $qty;
					} else {
						$net_units = max( 0, $qty - $refunded_qty );
						$net_rev   = max( 0.0, $line_total - $refunded_amt );

						$stats[ $pid ]['units_sold']   += $net_units;
						$stats[ $pid ]['net_revenue']  += $net_rev;
						$stats[ $pid ]['refund_count'] += $refunded_qty;
					}
				}
			}
		}

		// 2. Product page views (already grouped in SQL).
		foreach ( $view_rows as $r ) {
			$pid = absint( $r['object_id'] );
			if ( $pid > 0 && $ensure_product( $pid ) ) {
				$stats[ $pid ]['views'] = (int) $r['views'];
			}
		}

		// 3. Storefront impressions (strictly bounded per payload and across total products).
		foreach ( $imp_rows as $r ) {
			$payload = json_decode( $r['payload'], true );
			if ( ! empty( $payload['product_ids'] ) && is_array( $payload['product_ids'] ) ) {
				$bounded_ids = array_slice( $payload['product_ids'], 0, $max_ids_per_event );
				$seen_in_row = array();
				foreach ( $bounded_ids as $raw_pid ) {
					$pid = absint( $raw_pid );
					if ( $pid <= 0 || isset( $seen_in_row[ $pid ] ) ) {
						continue;
					}
					$seen_in_row[ $pid ] = true;
					if ( ! $ensure_product( $pid ) ) {
						continue;
					}
					$stats[ $pid ]['impressions']++;
				}
			}
		}

		usort(
			$stats,
			function ( $a, $b ) {
				if ( $a['net_revenue'] !== $b['net_revenue'] ) {
					return $b['net_revenue'] <=> $a['net_revenue'];
				}
				if ( $a['views'] !== $b['views'] ) {
					return $b['views'] <=> $a['views'];
				}
				return $b['impressions'] <=> $a['impressions'];
			}
		);

		$top = array_slice( $stats, 0, 15 );
		foreach ( $top as &$item ) {
			$product = function_exists( 'wc_get_product' ) ? wc_get_product( $item['product_id'] ) : false;
			$title   = $product ? $product->get_name() : get_the_title( $item['product_id'] );

			$item['product_name'] = $title ? $title : 'Product #' . $item['product_id'];
			$item['net_revenue']  = round( $item['net_revenue'], 2 );
			$item['ctr']          = $item['impressions'] > 0
				? round( ( $item['views'] / $item['impressions'] ) * 100, 1 )
				: 0;
			$item['stock_status'] = $product ? $product->get_stock_status() : 'unknown';
			$item['stock_qty']    = ( $product && $product->managing_stock() ) ? (int) $product->get_stock_quantity() : null;
		}

		return $top;
	}

	private static function get_cart_abandonment_metrics( $carts_table, $start_datetime ) {
		global $wpdb;

		if ( ! sovrasense_is_woocommerce_active() ) {
			return array(
				'abandonment_rate' => 0,
				'abandoned_value'  => 0.0,
				'recent_carts'     => array(),
			);
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$summary_rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT status, COUNT(*) AS cnt, SUM(cart_total) AS total_val
				 FROM %i
				 WHERE cart_total > 0
				   AND updated_at >= %s
				 GROUP BY status',
				$carts_table,
				$start_datetime
			),
			ARRAY_A
		);

		$abandoned_count = 0;
		$abandoned_value = 0.0;
		$converted_count = 0;
		$active_count    = 0;

		foreach ( $summary_rows as $r ) {
			if ( 'abandoned' === $r['status'] ) {
				$abandoned_count = (int) $r['cnt'];
				$abandoned_value = round( (float) $r['total_val'], 2 );
			} elseif ( 'converted' === $r['status'] ) {
				$converted_count = (int) $r['cnt'];
			} elseif ( 'active' === $r['status'] ) {
				$active_count = (int) $r['cnt'];
			}
		}

		$total_carts      = $abandoned_count + $converted_count + $active_count;
		$abandonment_rate = $total_carts > 0 ? round( ( $abandoned_count / $total_carts ) * 100, 1 ) : 0;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$recent_carts = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT customer_email, cart_total, currency, status, updated_at
				 FROM %i
				 WHERE cart_total > 0
				   AND status IN ('abandoned', 'active')
				   AND updated_at >= %s
				 ORDER BY updated_at DESC
				 LIMIT 10",
				$carts_table,
				$start_datetime
			),
			ARRAY_A
		);

		return array(
			'abandonment_rate' => $abandonment_rate,
			'abandoned_value'  => $abandoned_value,
			'recent_carts'     => $recent_carts,
		);
	}

	private static function get_search_metrics( $events_table, $start_datetime ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT payload
				 FROM %i
				 WHERE event_type = 'search'
				   AND created_at >= %s
				 LIMIT 2500",
				$events_table,
				$start_datetime
			),
			ARRAY_A
		);

		$terms = array();
		foreach ( $rows as $r ) {
			$p = json_decode( $r['payload'], true );
			if ( empty( $p['query'] ) ) {
				continue;
			}
			$q = strtolower( trim( (string) $p['query'] ) );
			if ( ! isset( $terms[ $q ] ) ) {
				if ( count( $terms ) >= 500 ) {
					continue;
				}
				$terms[ $q ] = array(
					'query'         => $q,
					'searches'      => 0,
					'total_results' => 0,
					'zero_results'  => 0,
				);
			}
			$terms[ $q ]['searches']++;
			$res_count = isset( $p['results_count'] ) ? (int) $p['results_count'] : 0;
			$terms[ $q ]['total_results'] += $res_count;
			if ( 0 === $res_count ) {
				$terms[ $q ]['zero_results']++;
			}
		}

		usort( $terms, function ( $a, $b ) { return $b['searches'] <=> $a['searches']; } );

		$top = array_slice( $terms, 0, 10 );
		foreach ( $top as &$t ) {
			$t['avg_results'] = $t['searches'] > 0 ? round( $t['total_results'] / $t['searches'], 1 ) : 0;
			unset( $t['total_results'] );
		}

		return $top;
	}

	private static function get_web_vitals_metrics( $events_table, $start_datetime ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT payload
				 FROM %i
				 WHERE event_type = 'web_vitals'
				   AND created_at >= %s
				 LIMIT 2500",
				$events_table,
				$start_datetime
			),
			ARRAY_A
		);

		$sums   = array( 'ttfb' => 0, 'load' => 0, 'lcp' => 0, 'cls' => 0.0 );
		$counts = array( 'ttfb' => 0, 'load' => 0, 'lcp' => 0, 'cls' => 0 );

		foreach ( $rows as $r ) {
			$p = json_decode( $r['payload'], true );
			if ( ! is_array( $p ) ) {
				continue;
			}
			if ( isset( $p['ttfb_ms'] ) && is_numeric( $p['ttfb_ms'] ) ) {
				$sums['ttfb'] += (float) $p['ttfb_ms'];
				$counts['ttfb']++;
			}
			if ( isset( $p['load_ms'] ) && is_numeric( $p['load_ms'] ) ) {
				$sums['load'] += (float) $p['load_ms'];
				$counts['load']++;
			}
			if ( isset( $p['lcp_ms'] ) && is_numeric( $p['lcp_ms'] ) ) {
				$sums['lcp'] += (float) $p['lcp_ms'];
				$counts['lcp']++;
			}
			if ( isset( $p['cls'] ) && is_numeric( $p['cls'] ) ) {
				$sums['cls'] += (float) $p['cls'];
				$counts['cls']++;
			}
		}

		return array(
			'samples' => count( $rows ),
			'ttfb_ms' => $counts['ttfb'] > 0 ? round( $sums['ttfb'] / $counts['ttfb'] ) : null,
			'load_ms' => $counts['load'] > 0 ? round( $sums['load'] / $counts['load'] ) : null,
			'lcp_ms'  => $counts['lcp'] > 0 ? round( $sums['lcp'] / $counts['lcp'] ) : null,
			'cls'     => $counts['cls'] > 0 ? round( $sums['cls'] / $counts['cls'], 3 ) : null,
		);
	}

	private static function get_engagement_metrics( $events_table, $start_datetime ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT payload
				 FROM %i
				 WHERE event_type = 'page_engagement'
				   AND created_at >= %s
				 LIMIT 2500",
				$events_table,
				$start_datetime
			),
			ARRAY_A
		);

		$total_samples = 0;
		$sum_seconds   = 0;
		$sum_scroll    = 0;
		$engaged_count = 0;
		$milestones    = array( '25' => 0, '50' => 0, '75' => 0, '100' => 0 );

		foreach ( $rows as $r ) {
			$p = json_decode( $r['payload'], true );
			if ( ! is_array( $p ) ) {
				continue;
			}
			$total_samples++;
			$sum_seconds += isset( $p['active_seconds'] ) ? (int) $p['active_seconds'] : 0;
			$sum_scroll  += isset( $p['max_scroll_pct'] ) ? (int) $p['max_scroll_pct'] : 0;
			if ( ! empty( $p['is_engaged'] ) ) {
				$engaged_count++;
			}
			if ( ! empty( $p['milestones'] ) && is_array( $p['milestones'] ) ) {
				foreach ( $p['milestones'] as $m ) {
					$key = (string) absint( $m );
					if ( isset( $milestones[ $key ] ) ) {
						$milestones[ $key ]++;
					}
				}
			}
		}

		return array(
			'samples'         => $total_samples,
			'avg_seconds'     => $total_samples > 0 ? round( $sum_seconds / $total_samples, 1 ) : 0,
			'avg_scroll_pct'  => $total_samples > 0 ? round( $sum_scroll / $total_samples, 1 ) : 0,
			'engaged_rate'    => $total_samples > 0 ? round( ( $engaged_count / $total_samples ) * 100, 1 ) : 0,
			'milestone_reach' => array(
				'25'  => $total_samples > 0 ? round( ( $milestones['25'] / $total_samples ) * 100, 1 ) : 0,
				'50'  => $total_samples > 0 ? round( ( $milestones['50'] / $total_samples ) * 100, 1 ) : 0,
				'75'  => $total_samples > 0 ? round( ( $milestones['75'] / $total_samples ) * 100, 1 ) : 0,
				'100' => $total_samples > 0 ? round( ( $milestones['100'] / $total_samples ) * 100, 1 ) : 0,
			),
		);
	}

	private static function get_checkout_friction_metrics( $events_table, $start_datetime ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT event_type, payload
				 FROM %i
				 WHERE event_type IN ('checkout_error', 'invalid_coupon', 'payment_method_selected')
				   AND created_at >= %s
				 LIMIT 2500",
				$events_table,
				$start_datetime
			),
			ARRAY_A
		);

		$issues  = array();
		$methods = array();

		foreach ( $rows as $r ) {
			$p = json_decode( $r['payload'], true );
			if ( ! is_array( $p ) ) {
				continue;
			}

			if ( 'payment_method_selected' === $r['event_type'] ) {
				$method = ! empty( $p['payment_method'] ) ? sanitize_text_field( (string) $p['payment_method'] ) : 'unknown';
				if ( ! isset( $methods[ $method ] ) ) {
					$methods[ $method ] = array( 'method' => $method, 'selections' => 0 );
				}
				$methods[ $method ]['selections']++;
			} elseif ( 'invalid_coupon' === $r['event_type'] ) {
				$code  = ! empty( $p['coupon_code'] ) ? strtoupper( sanitize_text_field( (string) $p['coupon_code'] ) ) : 'UNKNOWN';
				$key   = 'coupon:' . $code;
				$label = 'Failed Coupon: ' . $code;
				if ( ! isset( $issues[ $key ] ) ) {
					$issues[ $key ] = array( 'type' => 'Coupon', 'detail' => $label, 'hits' => 0 );
				}
				$issues[ $key ]['hits']++;
			} elseif ( 'checkout_error' === $r['event_type'] ) {
				$msg = ! empty( $p['error_message'] ) ? sanitize_text_field( (string) $p['error_message'] ) : 'Checkout validation error';
				$key = 'error:' . strtolower( $msg );
				if ( ! isset( $issues[ $key ] ) ) {
					$issues[ $key ] = array( 'type' => 'Validation', 'detail' => $msg, 'hits' => 0 );
				}
				$issues[ $key ]['hits']++;
			}
		}

		usort( $issues, function ( $a, $b ) { return $b['hits'] <=> $a['hits']; } );
		usort( $methods, function ( $a, $b ) { return $b['selections'] <=> $a['selections']; } );

		return array(
			'top_issues'      => array_slice( $issues, 0, 10 ),
			'payment_methods' => array_slice( $methods, 0, 8 ),
		);
	}

	/**
	 * Render the Two-Tab SovraSense Analytics Dashboard.
	 */
	public static function render_dashboard_page() {
		$custom_events_url = admin_url( 'admin.php?page=sovrasense-custom-events' );
		$connection_url    = admin_url( 'admin.php?page=sovrasense-connection' );
		$plugins_url       = admin_url( 'plugin-install.php?s=woocommerce&tab=search&type=term' );
		$status            = SovraSense_Mcp_Connector::get_status();
		$wc_active         = $status['woocommerce_active'];
		$mcp_ready         = $status['mcp_adapter_active'] && $status['has_credentials'];
		?>
		<div class="wrap ss-admin-wrap">
			<!-- Hero Top Bar -->
			<div class="ss-hero-banner">
				<div class="ss-hero-left">
					<div class="ss-brand-row">
						<span class="ss-brand-icon" style="background:#0b131e;border:1px solid #1e2e45;">
							<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" width="22" height="22" aria-hidden="true">
								<path fill="#e2e55b" d="M15.4 4.4C14.3 3.0 12.8 2.2 11.0 2.2H8.2C5.2 2.2 3.0 4.4 3.0 7.4V8.6L8.0 13.6H11.2L12.5 12.3L11.2 11.0H9.0L5.6 7.6V7.4C5.6 5.9 6.7 4.8 8.2 4.8H11.0C12.0 4.8 12.9 5.3 13.5 6.1L15.4 4.4Z"/>
								<path fill="#ffffff" d="M4.6 15.6C5.7 17.0 7.2 17.8 9.0 17.8H11.8C14.8 17.8 17.0 15.6 17.0 12.6V11.4L12.0 6.4H8.8L7.5 7.7L8.8 9.0H11.0L14.4 12.4V12.6C14.4 14.1 13.3 15.2 11.8 15.2H9.0C8.0 15.2 7.1 14.7 6.5 13.9L4.6 15.6Z"/>
							</svg>
						</span>
						<h1><?php esc_html_e( 'SovraSense', 'sovrasense' ); ?></h1>
						<span class="ss-version-pill">v<?php echo esc_html( SOVRASENSE_VERSION ); ?></span>
					</div>
					<p class="ss-hero-sub"><?php esc_html_e( 'First-party behavioral telemetry, SEO content scoring, conversion funnel diagnostics, and MCP AI intelligence.', 'sovrasense' ); ?></p>
					<div class="ss-status-strip">
						<span class="ss-status-chip <?php echo $wc_active ? 'is-ok' : 'is-warn'; ?>">
							<span class="ss-dot"></span>
							<?php echo $wc_active ? esc_html__( 'WooCommerce: Active', 'sovrasense' ) : esc_html__( 'WooCommerce: Not Installed', 'sovrasense' ); ?>
						</span>
						<a href="<?php echo esc_url( $connection_url ); ?>" class="ss-status-chip <?php echo $mcp_ready ? 'is-ok' : 'is-neutral'; ?>">
							<span class="ss-dot"></span>
							<?php echo $mcp_ready ? esc_html__( 'MCP Server: Connected (13 Abilities)', 'sovrasense' ) : esc_html__( 'MCP Server: Setup Required', 'sovrasense' ); ?>
						</a>
						<span class="ss-status-chip is-indigo">
							<?php echo 'synergizeflow' === $status['connection_mode'] ? esc_html__( 'Mode: SynergizeFlow Add-on', 'sovrasense' ) : esc_html__( 'Mode: Standalone', 'sovrasense' ); ?>
						</span>
					</div>
				</div>
				<div class="ss-controls">
					<select id="ss-date-range" class="ss-select">
						<option value="7" selected><?php esc_html_e( 'Last 7 Days', 'sovrasense' ); ?></option>
						<option value="30"><?php esc_html_e( 'Last 30 Days', 'sovrasense' ); ?></option>
						<option value="90"><?php esc_html_e( 'Last 90 Days', 'sovrasense' ); ?></option>
					</select>
					<button type="button" id="ss-refresh-btn" class="button ss-btn-secondary"><?php esc_html_e( 'Refresh', 'sovrasense' ); ?></button>
					<a href="<?php echo esc_url( $custom_events_url ); ?>" class="button button-primary ss-btn-primary"><?php esc_html_e( 'Visual Event Picker', 'sovrasense' ); ?></a>
				</div>
			</div>

			<!-- Segmented Tab Bar -->
			<div class="ss-tab-bar" role="tablist">
				<button type="button" class="ss-tab-btn is-active" data-tab="website" role="tab" aria-selected="true">
					<span class="dashicons dashicons-admin-site-alt3"></span>
					<?php esc_html_e( 'Website & Content Performance', 'sovrasense' ); ?>
				</button>
				<button type="button" class="ss-tab-btn" data-tab="ecommerce" role="tab" aria-selected="false">
					<span class="dashicons dashicons-cart"></span>
					<?php esc_html_e( 'eCommerce & Store Performance', 'sovrasense' ); ?>
					<?php if ( ! $wc_active ) : ?>
						<span class="ss-tab-pill-warn"><?php esc_html_e( 'WooCommerce Required', 'sovrasense' ); ?></span>
					<?php endif; ?>
				</button>
			</div>

			<!-- ========================================================= -->
			<!-- TAB 1: WEBSITE & CONTENT PERFORMANCE (ALWAYS AVAILABLE)   -->
			<!-- ========================================================= -->
			<div id="ss-tab-website" class="ss-tab-panel is-active">
				<!-- Website KPI Scorecards -->
				<div class="ss-kpi-grid">
					<div class="ss-kpi-card">
						<div class="ss-kpi-top">
							<span class="ss-kpi-label"><?php esc_html_e( 'Unique Visitors', 'sovrasense' ); ?></span>
							<span class="ss-kpi-icon dashicons dashicons-groups"></span>
						</div>
						<strong class="ss-kpi-value" id="kpi-sessions">—</strong>
						<small class="ss-kpi-sub" id="kpi-pageviews">0 pageviews</small>
					</div>
					<div class="ss-kpi-card">
						<div class="ss-kpi-top">
							<span class="ss-kpi-label"><?php esc_html_e( 'Avg Active Dwell', 'sovrasense' ); ?></span>
							<span class="ss-kpi-icon dashicons dashicons-clock"></span>
						</div>
						<strong class="ss-kpi-value" id="kpi-dwell">—</strong>
						<small class="ss-kpi-sub" id="kpi-engaged-rate">Engaged rate: —</small>
					</div>
					<div class="ss-kpi-card">
						<div class="ss-kpi-top">
							<span class="ss-kpi-label"><?php esc_html_e( 'Avg Scroll Depth', 'sovrasense' ); ?></span>
							<span class="ss-kpi-icon dashicons dashicons-arrow-down-alt"></span>
						</div>
						<strong class="ss-kpi-value" id="kpi-scroll">—</strong>
						<small class="ss-kpi-sub" id="kpi-scroll-75">75%+ completion: —</small>
					</div>
					<div class="ss-kpi-card">
						<div class="ss-kpi-top">
							<span class="ss-kpi-label"><?php esc_html_e( 'Page Speed (LCP)', 'sovrasense' ); ?></span>
							<span class="ss-kpi-icon dashicons dashicons-performance"></span>
						</div>
						<strong class="ss-kpi-value" id="kpi-lcp">—</strong>
						<small class="ss-kpi-sub" id="kpi-ttfb">TTFB: —</small>
					</div>
				</div>

				<!-- Daily Website Traffic Trend -->
				<div class="ss-card ss-mb-20">
					<div class="ss-card-head">
						<h2><?php esc_html_e( 'Daily Visitors & Pageviews Trend', 'sovrasense' ); ?></h2>
					</div>
					<div class="ss-chart-box"><canvas id="ss-web-trend-chart"></canvas></div>
				</div>

				<!-- Traffic Sources + Devices & Web Vitals -->
				<div class="ss-dash-grid-3">
					<div class="ss-card">
						<div class="ss-card-head"><h2><?php esc_html_e( 'Traffic Sources', 'sovrasense' ); ?></h2></div>
						<div class="ss-chart-box-sm"><canvas id="ss-sources-chart"></canvas></div>
					</div>
					<div class="ss-card">
						<div class="ss-card-head"><h2><?php esc_html_e( 'Devices & Browsers', 'sovrasense' ); ?></h2></div>
						<div class="ss-chart-box-sm"><canvas id="ss-devices-chart"></canvas></div>
						<div id="ss-browsers-list" class="ss-pill-list"></div>
					</div>
					<div class="ss-card">
						<div class="ss-card-head"><h2><?php esc_html_e( 'Real-User Core Web Vitals & Depth', 'sovrasense' ); ?></h2></div>
						<div class="ss-vitals-grid">
							<div class="ss-vital-item"><span>TTFB</span><strong id="vital-ttfb">—</strong></div>
							<div class="ss-vital-item"><span>Page Load</span><strong id="vital-load">—</strong></div>
							<div class="ss-vital-item"><span>LCP / CLS</span><strong id="vital-lcp-cls">—</strong></div>
							<div class="ss-vital-item"><span>Scroll (25/50/75/100%)</span><strong id="eng-milestones">—</strong></div>
						</div>
						<p class="description" id="vital-samples" style="margin-top:12px;"></p>
					</div>
				</div>

				<!-- Content & SEO Performance Leaderboard -->
				<div class="ss-card ss-mb-20">
					<div class="ss-card-head">
						<h2><?php esc_html_e( 'Content & SEO Performance (Articles, Pages & Content Depth)', 'sovrasense' ); ?></h2>
					</div>
					<table class="wp-list-table widefat fixed striped ss-table">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Title (SEO Focus Keyword, Category & Length)', 'sovrasense' ); ?></th>
								<th style="width:85px;"><?php esc_html_e( 'Type', 'sovrasense' ); ?></th>
								<th style="width:75px;"><?php esc_html_e( 'Views', 'sovrasense' ); ?></th>
								<th style="width:80px;"><?php esc_html_e( 'Unique', 'sovrasense' ); ?></th>
								<th style="width:90px;"><?php esc_html_e( 'Avg Dwell', 'sovrasense' ); ?></th>
								<th style="width:90px;"><?php esc_html_e( 'Avg Scroll', 'sovrasense' ); ?></th>
							</tr>
						</thead>
						<tbody id="tbl-content"><tr><td colspan="6">Loading...</td></tr></tbody>
					</table>
				</div>

				<!-- Search Terms & Custom Events -->
				<div class="ss-dash-grid-2">
					<div class="ss-card">
						<div class="ss-card-head"><h2><?php esc_html_e( 'Site Search Terms & Zero-Result Gaps', 'sovrasense' ); ?></h2></div>
						<table class="wp-list-table widefat fixed striped ss-table">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Search Query', 'sovrasense' ); ?></th>
									<th style="width:80px;"><?php esc_html_e( 'Searches', 'sovrasense' ); ?></th>
									<th style="width:95px;"><?php esc_html_e( 'Avg Results', 'sovrasense' ); ?></th>
									<th style="width:95px;"><?php esc_html_e( 'Zero-Result', 'sovrasense' ); ?></th>
								</tr>
							</thead>
							<tbody id="tbl-search"><tr><td colspan="4">Loading...</td></tr></tbody>
						</table>
					</div>

					<div class="ss-card">
						<div class="ss-card-head"><h2><?php esc_html_e( 'Custom Events Triggered', 'sovrasense' ); ?></h2></div>
						<table class="wp-list-table widefat fixed striped ss-table">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Event Name', 'sovrasense' ); ?></th>
									<th style="width:90px;"><?php esc_html_e( 'Total Hits', 'sovrasense' ); ?></th>
									<th style="width:115px;"><?php esc_html_e( 'Unique Sessions', 'sovrasense' ); ?></th>
								</tr>
							</thead>
							<tbody id="tbl-custom-events"><tr><td colspan="3">Loading...</td></tr></tbody>
						</table>
					</div>
				</div>

				<!-- UTM Campaigns & Geographic Locations -->
				<div class="ss-dash-grid-2">
					<div class="ss-card">
						<div class="ss-card-head"><h2><?php esc_html_e( 'Campaign Attribution (UTMs)', 'sovrasense' ); ?></h2></div>
						<table class="wp-list-table widefat fixed striped ss-table">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Source', 'sovrasense' ); ?></th>
									<th><?php esc_html_e( 'Medium', 'sovrasense' ); ?></th>
									<th><?php esc_html_e( 'Campaign', 'sovrasense' ); ?></th>
									<th style="width:85px;"><?php esc_html_e( 'Sessions', 'sovrasense' ); ?></th>
								</tr>
							</thead>
							<tbody id="tbl-campaigns"><tr><td colspan="4">Loading...</td></tr></tbody>
						</table>
					</div>

					<div class="ss-card">
						<div class="ss-card-head"><h2><?php esc_html_e( 'Geographic Distribution', 'sovrasense' ); ?></h2></div>
						<table class="wp-list-table widefat fixed striped ss-table">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Country', 'sovrasense' ); ?></th>
									<th><?php esc_html_e( 'Region / State', 'sovrasense' ); ?></th>
									<th style="width:90px;"><?php esc_html_e( 'Sessions', 'sovrasense' ); ?></th>
								</tr>
							</thead>
							<tbody id="tbl-geo"><tr><td colspan="3">Loading...</td></tr></tbody>
						</table>
					</div>
				</div>

				<?php SovraSense_Promo::render_contextual_card( 'dashboard_website' ); ?>

			</div>

			<!-- ========================================================= -->
			<!-- TAB 2: ECOMMERCE & STORE PERFORMANCE (WOOCOMMERCE)        -->
			<!-- ========================================================= -->
			<div id="ss-tab-ecommerce" class="ss-tab-panel">
				<?php if ( ! $wc_active ) : ?>
					<div class="ss-empty-store-card">
						<div class="ss-empty-store-icon dashicons dashicons-cart"></div>
						<h2><?php esc_html_e( 'Store & eCommerce Analytics Unavailable', 'sovrasense' ); ?></h2>
						<p><?php esc_html_e( 'WooCommerce is not installed or active on this website. Store-specific reports—including Net Revenue, Conversion Funnel, Shopper Checkout Journeys, Product Leak Diagnostics, Checkout Friction, and Abandoned Cart Recovery—are automatically disabled.', 'sovrasense' ); ?></p>
						<p class="ss-empty-note"><?php esc_html_e( 'All general Website & Content Performance tracking (Pageviews, SEO Scores, Dwell Time, Scroll Depth, Web Vitals, Search, and Custom Events) remains fully active on the first tab.', 'sovrasense' ); ?></p>
						<?php if ( current_user_can( 'install_plugins' ) ) : ?>
							<a href="<?php echo esc_url( $plugins_url ); ?>" class="button button-primary ss-btn-primary">
								<?php esc_html_e( 'Install / Activate WooCommerce', 'sovrasense' ); ?>
							</a>
						<?php endif; ?>
					</div>
				<?php else : ?>
					<!-- Store KPI Scorecards -->
					<div class="ss-kpi-grid">
						<div class="ss-kpi-card">
							<div class="ss-kpi-top">
								<span class="ss-kpi-label"><?php esc_html_e( 'Net Revenue', 'sovrasense' ); ?></span>
								<span class="ss-kpi-icon dashicons dashicons-chart-bar"></span>
							</div>
							<strong class="ss-kpi-value" id="kpi-revenue">—</strong>
							<small class="ss-kpi-sub" id="kpi-orders">0 orders</small>
						</div>
						<div class="ss-kpi-card">
							<div class="ss-kpi-top">
								<span class="ss-kpi-label"><?php esc_html_e( 'Storefront Funnel Conv.', 'sovrasense' ); ?></span>
								<span class="ss-kpi-icon dashicons dashicons-yes-alt"></span>
							</div>
							<strong class="ss-kpi-value" id="kpi-conv">—</strong>
							<small class="ss-kpi-sub" id="kpi-tracked-purchases">0 tracked purchases</small>
						</div>
						<div class="ss-kpi-card">
							<div class="ss-kpi-top">
								<span class="ss-kpi-label"><?php esc_html_e( 'Average Order Value', 'sovrasense' ); ?></span>
								<span class="ss-kpi-icon dashicons dashicons-tag"></span>
							</div>
							<strong class="ss-kpi-value" id="kpi-aov">—</strong>
							<small class="ss-kpi-sub"><?php esc_html_e( 'Net of refunds', 'sovrasense' ); ?></small>
						</div>
						<div class="ss-kpi-card">
							<div class="ss-kpi-top">
								<span class="ss-kpi-label"><?php esc_html_e( 'Cart Abandonment', 'sovrasense' ); ?></span>
								<span class="ss-kpi-icon dashicons dashicons-cart"></span>
							</div>
							<strong class="ss-kpi-value" id="kpi-abandon">—</strong>
							<small class="ss-kpi-sub" id="kpi-abandon-val">Abandoned: —</small>
						</div>
					</div>

					<!-- Revenue Trend + Storefront Conversion Funnel -->
					<div class="ss-dash-grid-2">
						<div class="ss-card">
							<div class="ss-card-head">
								<h2><?php esc_html_e( 'Daily Net Revenue & Orders Trend', 'sovrasense' ); ?></h2>
							</div>
							<div class="ss-chart-box"><canvas id="ss-ecom-trend-chart"></canvas></div>
						</div>
						<div class="ss-card">
							<div class="ss-card-head">
								<h2><?php esc_html_e( 'Storefront Conversion Funnel', 'sovrasense' ); ?></h2>
							</div>
							<div class="ss-chart-box"><canvas id="ss-funnel-chart"></canvas></div>
						</div>
					</div>

					<!-- Shopper Checkout Journey Story Card -->
					<div class="ss-card ss-mb-20">
						<div class="ss-card-head">
							<div>
								<h2><?php esc_html_e( 'Recent Shopper Checkout Journeys (Session Stories)', 'sovrasense' ); ?></h2>
							</div>
							<div>
								<select id="ss-journey-selector" class="ss-select-light">
									<option value="0"><?php esc_html_e( 'Loading recent journeys...', 'sovrasense' ); ?></option>
								</select>
							</div>
						</div>
						<div id="ss-journey-viewer" class="ss-journey-box">
							<p style="color:#64748b;margin:0;"><?php esc_html_e( 'No product or checkout session journeys recorded yet.', 'sovrasense' ); ?></p>
						</div>
					</div>

					<!-- Top Products & Checkout Friction -->
					<div class="ss-dash-grid-2">
						<div class="ss-card">
							<div class="ss-card-head"><h2><?php esc_html_e( 'Top Products (Visibility, Sales & Stock)', 'sovrasense' ); ?></h2></div>
							<table class="wp-list-table widefat fixed striped ss-table">
								<thead>
									<tr>
										<th><?php esc_html_e( 'Product', 'sovrasense' ); ?></th>
										<th style="width:65px;"><?php esc_html_e( 'Impr.', 'sovrasense' ); ?></th>
										<th style="width:60px;"><?php esc_html_e( 'Views', 'sovrasense' ); ?></th>
										<th style="width:60px;"><?php esc_html_e( 'Sold', 'sovrasense' ); ?></th>
										<th style="width:90px;"><?php esc_html_e( 'Revenue', 'sovrasense' ); ?></th>
										<th style="width:85px;"><?php esc_html_e( 'Stock', 'sovrasense' ); ?></th>
									</tr>
								</thead>
								<tbody id="tbl-products"><tr><td colspan="6">Loading...</td></tr></tbody>
							</table>
						</div>

						<div class="ss-card">
							<div class="ss-card-head"><h2><?php esc_html_e( 'Checkout Friction & Payment Methods', 'sovrasense' ); ?></h2></div>
							<div id="ss-payment-methods-list" class="ss-pill-list" style="margin-bottom:12px;"></div>
							<table class="wp-list-table widefat fixed striped ss-table">
								<thead>
									<tr>
										<th style="width:90px;"><?php esc_html_e( 'Type', 'sovrasense' ); ?></th>
										<th><?php esc_html_e( 'Friction / Failed Coupon Detail', 'sovrasense' ); ?></th>
										<th style="width:70px;"><?php esc_html_e( 'Hits', 'sovrasense' ); ?></th>
									</tr>
								</thead>
								<tbody id="tbl-friction"><tr><td colspan="3">Loading...</td></tr></tbody>
							</table>
						</div>
					</div>

					<!-- Abandoned & Active Carts -->
					<div class="ss-card">
						<div class="ss-card-head"><h2><?php esc_html_e( 'Abandoned & Active Shopping Carts', 'sovrasense' ); ?></h2></div>
						<table class="wp-list-table widefat fixed striped ss-table">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Customer Email', 'sovrasense' ); ?></th>
									<th style="width:120px;"><?php esc_html_e( 'Cart Total', 'sovrasense' ); ?></th>
									<th style="width:110px;"><?php esc_html_e( 'Status', 'sovrasense' ); ?></th>
									<th style="width:160px;"><?php esc_html_e( 'Last Activity', 'sovrasense' ); ?></th>
								</tr>
							</thead>
							<tbody id="tbl-carts"><tr><td colspan="4">Loading...</td></tr></tbody>
						</table>
					</div>
					<?php SovraSense_Promo::render_contextual_card( 'dashboard_ecommerce' ); ?>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	public static function get_content_performance( $events_table, $start_datetime, $post_type_filter = '' ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$pv_rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT object_id, page_url, payload, session_uuid
				 FROM %i
				 WHERE event_type = 'pageview'
				   AND created_at >= %s
				 LIMIT 5000",
				$events_table,
				$start_datetime
			),
			ARRAY_A
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$eng_rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT object_id, page_url, payload
				 FROM %i
				 WHERE event_type = 'page_engagement'
				   AND created_at >= %s
				 LIMIT 5000",
				$events_table,
				$start_datetime
			),
			ARRAY_A
		);

		$items = array();

		$resolve_key = function ( $obj_id, $raw_url ) {
			$pid = absint( $obj_id );
			if ( $pid <= 0 && ! empty( $raw_url ) ) {
				$pid = (int) url_to_postid( $raw_url );
			}
			if ( $pid > 0 ) {
				return array( 'post:' . $pid, $pid );
			}
			$path = wp_parse_url( (string) $raw_url, PHP_URL_PATH );
			$path = $path ? untrailingslashit( $path ) : '/';
			if ( '' === $path ) {
				$path = '/';
			}
			return array( 'path:' . $path, 0 );
		};

		foreach ( $pv_rows as $r ) {
			list( $key, $pid ) = $resolve_key( $r['object_id'], $r['page_url'] );
			$p                 = json_decode( (string) $r['payload'], true );

			if ( ! isset( $items[ $key ] ) ) {
				if ( count( $items ) >= 500 ) {
					continue;
				}
				$items[ $key ] = array(
					'post_id'        => $pid,
					'url'            => $r['page_url'],
					'fallback_title' => is_array( $p ) && ! empty( $p['title'] ) ? sanitize_text_field( (string) $p['title'] ) : $r['page_url'],
					'page_type'      => is_array( $p ) && ! empty( $p['page_type'] ) ? sanitize_key( (string) $p['page_type'] ) : 'page',
					'views'          => 0,
					'sessions'       => array(),
					'eng_samples'    => 0,
					'sum_seconds'    => 0,
					'sum_scroll'     => 0,
					'completed_75'   => 0,
				);
			}

			$items[ $key ]['views']++;
			$items[ $key ]['sessions'][ $r['session_uuid'] ] = true;
		}

		foreach ( $eng_rows as $r ) {
			list( $key, $pid ) = $resolve_key( $r['object_id'], $r['page_url'] );
			if ( ! isset( $items[ $key ] ) ) {
				continue;
			}
			$p = json_decode( (string) $r['payload'], true );
			if ( ! is_array( $p ) ) {
				continue;
			}

			$sec    = isset( $p['active_seconds'] ) ? (int) $p['active_seconds'] : 0;
			$scroll = isset( $p['max_scroll_pct'] ) ? (int) $p['max_scroll_pct'] : 0;

			$items[ $key ]['eng_samples']++;
			$items[ $key ]['sum_seconds'] += $sec;
			$items[ $key ]['sum_scroll']  += $scroll;
			if ( $scroll >= 75 ) {
				$items[ $key ]['completed_75']++;
			}
		}

		$results = array();
		foreach ( $items as $entry ) {
			$meta      = self::extract_post_seo_metadata( $entry['post_id'] );
			$post_type = ! empty( $meta['post_type'] ) ? $meta['post_type'] : $entry['page_type'];

			if ( '' !== $post_type_filter && $post_type !== $post_type_filter ) {
				continue;
			}

			$samples      = $entry['eng_samples'];
			$unique_views = count( $entry['sessions'] );

			$results[] = array(
				'post_id'          => $entry['post_id'],
				'title'            => ! empty( $meta['title'] ) ? $meta['title'] : $entry['fallback_title'],
				'url'              => ! empty( $meta['url'] ) ? $meta['url'] : $entry['url'],
				'post_type'        => $post_type,
				'published_date'   => $meta['published_date'],
				'word_count'       => $meta['word_count'],
				'reading_time_min' => $meta['reading_time_min'],
				'focus_keyword'    => $meta['focus_keyword'],
				'categories'       => $meta['categories'],
				'tags'             => $meta['tags'],
				'views'            => $entry['views'],
				'unique_visitors'  => $unique_views,
				'avg_dwell_sec'    => $samples > 0 ? round( $entry['sum_seconds'] / $samples, 1 ) : 0,
				'avg_scroll_pct'   => $samples > 0 ? round( $entry['sum_scroll'] / $samples, 1 ) : 0,
				'read_75_pct_rate' => $samples > 0 ? round( ( $entry['completed_75'] / $samples ) * 100, 1 ) : 0,
			);
		}

		usort( $results, function ( $a, $b ) { return $b['views'] <=> $a['views']; } );

		return array_slice( $results, 0, 20 );
	}

	public static function extract_post_seo_metadata( $post_id ) {
		$empty = array(
			'title'            => '',
			'url'              => '',
			'post_type'        => '',
			'published_date'   => '',
			'word_count'       => 0,
			'reading_time_min' => 0,
			'focus_keyword'    => '',
			'categories'       => array(),
			'tags'             => array(),
		);

		$post_id = absint( $post_id );
		if ( $post_id <= 0 ) {
			return $empty;
		}

		$post = get_post( $post_id );
		if ( ! $post instanceof WP_Post ) {
			return $empty;
		}

		$plain_text = wp_strip_all_tags( strip_shortcodes( $post->post_content ) );
		$words      = preg_split( '/\s+/u', trim( $plain_text ), -1, PREG_SPLIT_NO_EMPTY );
		$word_count = is_array( $words ) ? count( $words ) : 0;
		$read_mins  = $word_count > 0 ? max( 1, (int) ceil( $word_count / 200 ) ) : 0;

		$keyword_meta_keys = array(
			'rank_math_focus_keyword',
			'_yoast_wpseo_focuskw',
			'_aioseo_keywords',
			'_seopress_analysis_target_kw',
		);
		$focus_keyword     = '';
		foreach ( $keyword_meta_keys as $meta_key ) {
			$val = get_post_meta( $post_id, $meta_key, true );
			if ( ! empty( $val ) && is_string( $val ) ) {
				$focus_keyword = trim( $val );
				break;
			}
		}

		$cat_tax = 'product' === $post->post_type ? 'product_cat' : 'category';
		$tag_tax = 'product' === $post->post_type ? 'product_tag' : 'post_tag';

		$cats = taxonomy_exists( $cat_tax ) ? wp_get_post_terms( $post_id, $cat_tax, array( 'fields' => 'names' ) ) : array();
		$tags = taxonomy_exists( $tag_tax ) ? wp_get_post_terms( $post_id, $tag_tax, array( 'fields' => 'names' ) ) : array();

		return array(
			'title'            => get_the_title( $post_id ),
			'url'              => get_permalink( $post_id ),
			'post_type'        => $post->post_type,
			'published_date'   => get_the_date( 'Y-m-d', $post_id ),
			'word_count'       => $word_count,
			'reading_time_min' => $read_mins,
			'focus_keyword'    => $focus_keyword,
			'categories'       => is_array( $cats ) ? $cats : array(),
			'tags'             => is_array( $tags ) ? $tags : array(),
		);
	}
}