<?php
/**
 * Public REST API Ingestion Endpoint for Read-Only Storefront Telemetry.
 * Cart state, checkout email capture, and purchase conversions are handled strictly
 * server-side via authenticated WooCommerce hooks and nonce-verified endpoints.
 *
 * @package SovraSense
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SovraSense_Rest_Collector {

	const REST_NAMESPACE     = 'sovrasense/v1';
	const REST_ROUTE         = '/collect';
	const MAX_BATCH_SIZE     = 50;
	const MAX_IMPRESSION_IDS = 50;
	const MAX_PAYLOAD_BYTES  = 4096;

	/**
	 * Strictly allowlisted storefront telemetry event types accepted on the public collector.
	 * Sensitive cart/email/purchase events are intentionally excluded.
	 *
	 * @var string[]
	 */
	private static $allowed_event_types = array(
		'pageview',
		'page_engagement',
		'web_vitals',
		'search',
		'search_result_click',
		'product_view',
		'product_impressions',
		'add_to_cart',
		'remove_from_cart',
		'begin_checkout',
		'invalid_coupon',
		'checkout_error',
		'payment_method_selected',
		'custom',
	);

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	public static function register_routes() {
		register_rest_route(
			self::REST_NAMESPACE,
			self::REST_ROUTE,
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'handle_collect' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	public static function handle_collect( WP_REST_Request $request ) {
		$user_agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		if ( self::is_bot( $user_agent ) ) {
			return new WP_REST_Response( array( 'status' => 'ignored' ), 200 );
		}

		$data = $request->get_json_params();
		if ( empty( $data ) ) {
			$raw_body = $request->get_body();
			if ( strlen( $raw_body ) > 65536 ) {
				return new WP_REST_Response( array( 'status' => 'payload_too_large' ), 413 );
			}
			$data = json_decode( $raw_body, true );
		}

		if ( ! is_array( $data ) || empty( $data['session_uuid'] ) || empty( $data['events'] ) || ! is_array( $data['events'] ) ) {
			return new WP_REST_Response( array( 'status' => 'invalid_payload' ), 400 );
		}

		$session_uuid = substr( sanitize_text_field( (string) $data['session_uuid'] ), 0, 64 );
		if ( ! preg_match( '/^(ephemeral_|wc_)?[a-zA-Z0-9_-]{8,54}$/', $session_uuid ) ) {
			return new WP_REST_Response( array( 'status' => 'invalid_session' ), 400 );
		}

		$is_cookieless = ( 0 === strpos( $session_uuid, 'ephemeral_' ) );
		if ( ! $is_cookieless ) {
			$session_meta = isset( $data['session'] ) && is_array( $data['session'] ) ? $data['session'] : array();
			self::upsert_session( $session_uuid, $session_meta, $user_agent );
		}

		$events   = array_slice( $data['events'], 0, self::MAX_BATCH_SIZE );
		$inserted = self::bulk_insert_events( $session_uuid, $events );

		return new WP_REST_Response(
			array(
				'status'   => 'ok',
				'recorded' => $inserted,
			),
			200
		);
	}

	private static function upsert_session( $session_uuid, $meta, $user_agent ) {
		global $wpdb;

		$sessions_table = $wpdb->prefix . 'sovrasense_sessions';
		$now            = current_time( 'mysql' );
		$user_id        = get_current_user_id();

		$privacy    = SovraSense_Privacy::get_settings();
		$ip_address = self::get_client_ip();
		$ip_hash    = ( ! empty( $privacy['store_ip_hash'] ) && $ip_address ) ? wp_hash( $ip_address ) : '';
		$geo        = self::geolocate_ip( $ip_address );
		$ua_info    = self::parse_user_agent( $user_agent );

		$referrer_type = isset( $meta['referrer_type'] ) ? substr( sanitize_key( $meta['referrer_type'] ), 0, 32 ) : 'direct';
		$referrer_url  = isset( $meta['referrer_url'] ) ? esc_url_raw( $meta['referrer_url'] ) : '';
		$landing_page  = isset( $meta['landing_page'] ) ? esc_url_raw( $meta['landing_page'] ) : '';

		$utm_source   = isset( $meta['utm_source'] ) ? substr( sanitize_text_field( $meta['utm_source'] ), 0, 100 ) : '';
		$utm_medium   = isset( $meta['utm_medium'] ) ? substr( sanitize_text_field( $meta['utm_medium'] ), 0, 100 ) : '';
		$utm_campaign = isset( $meta['utm_campaign'] ) ? substr( sanitize_text_field( $meta['utm_campaign'] ), 0, 100 ) : '';
		$utm_term     = isset( $meta['utm_term'] ) ? substr( sanitize_text_field( $meta['utm_term'] ), 0, 100 ) : '';
		$utm_content  = isset( $meta['utm_content'] ) ? substr( sanitize_text_field( $meta['utm_content'] ), 0, 100 ) : '';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				'INSERT INTO %i
				(session_uuid, user_id, ip_hash, device_type, browser, os, country, region, referrer_type, referrer_url, utm_source, utm_medium, utm_campaign, utm_term, utm_content, landing_page, created_at, updated_at)
				VALUES (%s, %d, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s)
				ON DUPLICATE KEY UPDATE
					updated_at = VALUES(updated_at),
					user_id = IF(user_id = 0 AND VALUES(user_id) > 0, VALUES(user_id), user_id)',
				$sessions_table,
				$session_uuid,
				$user_id,
				$ip_hash,
				$ua_info['device_type'],
				$ua_info['browser'],
				$ua_info['os'],
				$geo['country'],
				$geo['region'],
				$referrer_type,
				$referrer_url,
				$utm_source,
				$utm_medium,
				$utm_campaign,
				$utm_term,
				$utm_content,
				$landing_page,
				$now,
				$now
			)
		);
	}

	private static function bulk_insert_events( $session_uuid, $events ) {
		global $wpdb;

		$events_table = $wpdb->prefix . 'sovrasense_events';
		$now          = current_time( 'mysql' );
		$placeholders = array();
		$values       = array( $events_table );

		foreach ( $events as $event ) {
			if ( ! is_array( $event ) || empty( $event['event_type'] ) ) {
				continue;
			}

			$event_type = substr( sanitize_key( (string) $event['event_type'] ), 0, 50 );
			if ( ! in_array( $event_type, self::$allowed_event_types, true ) ) {
				continue;
			}

			$event_name = isset( $event['event_name'] ) ? substr( sanitize_text_field( (string) $event['event_name'] ), 0, 120 ) : $event_type;
			$object_id  = isset( $event['object_id'] ) ? absint( $event['object_id'] ) : 0;
			$page_url   = isset( $event['page_url'] ) ? substr( esc_url_raw( (string) $event['page_url'] ), 0, 512 ) : '';

			$payload_json = null;
			if ( isset( $event['payload'] ) && ( is_array( $event['payload'] ) || is_object( $event['payload'] ) ) ) {
				$clean_payload = self::sanitize_event_payload( $event_type, (array) $event['payload'] );
				$encoded       = wp_json_encode( $clean_payload );
				if ( false !== $encoded && strlen( $encoded ) <= self::MAX_PAYLOAD_BYTES ) {
					$payload_json = $encoded;
				}
			}

			$placeholders[] = '(%s, %s, %s, %d, %s, %s, %s)';
			$values[]       = $session_uuid;
			$values[]       = $event_type;
			$values[]       = $event_name;
			$values[]       = $object_id;
			$values[]       = $page_url;
			$values[]       = $payload_json;
			$values[]       = $now;
		}

		if ( empty( $placeholders ) ) {
			return 0;
		}

		$sql = 'INSERT INTO %i (session_uuid, event_type, event_name, object_id, page_url, payload, created_at) VALUES ' . implode( ', ', $placeholders );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$result = $wpdb->query( $wpdb->prepare( $sql, $values ) );

		return false === $result ? 0 : (int) $result;
	}

	/**
	 * Sanitize and enforce strict size bounds on public event payloads.
	 *
	 * @param string $event_type Allowlisted event type.
	 * @param array  $payload    Raw payload array.
	 * @return array
	 */
	private static function sanitize_event_payload( $event_type, array $payload ) {
		// Never allow unauthenticated callers to attach email addresses on /collect.
		unset( $payload['email'], $payload['customer_email'] );

		if ( 'product_impressions' === $event_type ) {
			$raw_ids = isset( $payload['product_ids'] ) && is_array( $payload['product_ids'] ) ? $payload['product_ids'] : array();
			$clean   = array();
			foreach ( $raw_ids as $raw_pid ) {
				$pid = absint( $raw_pid );
				if ( $pid > 0 && ! isset( $clean[ $pid ] ) ) {
					$clean[ $pid ] = $pid;
					if ( count( $clean ) >= self::MAX_IMPRESSION_IDS ) {
						break;
					}
				}
			}
			$ids = array_values( $clean );
			return array(
				'product_ids' => $ids,
				'count'       => count( $ids ),
				'list_type'   => isset( $payload['list_type'] ) ? sanitize_key( (string) $payload['list_type'] ) : 'archive',
			);
		}

		return $payload;
	}

	private static function is_bot( $user_agent ) {
		if ( '' === $user_agent ) {
			return true;
		}
		return (bool) preg_match( '/bot|crawl|spider|slurp|mediapartners|headless|lighthouse|pagespeed|curl|wget|python-requests/i', $user_agent );
	}

	private static function get_client_ip() {
		if ( class_exists( 'WC_Geolocation' ) ) {
			return WC_Geolocation::get_ip_address();
		}
		if ( ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) {
			return sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) );
		}
		if ( ! empty( $_SERVER['REMOTE_ADDR'] ) ) {
			return sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) );
		}
		return '';
	}

	private static function geolocate_ip( $ip_address ) {
		$geo = array(
			'country' => '',
			'region'  => '',
		);

		if ( ! empty( $_SERVER['HTTP_CF_IPCOUNTRY'] ) ) {
			$geo['country'] = substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_IPCOUNTRY'] ) ), 0, 10 );
		}

		if ( '' !== $ip_address && class_exists( 'WC_Geolocation' ) ) {
			$wc_geo = WC_Geolocation::geolocate_ip( $ip_address, false, false );
			if ( ! empty( $wc_geo['country'] ) ) {
				$geo['country'] = substr( sanitize_text_field( $wc_geo['country'] ), 0, 10 );
			}
			if ( ! empty( $wc_geo['state'] ) ) {
				$geo['region'] = substr( sanitize_text_field( $wc_geo['state'] ), 0, 100 );
			}
		}

		return $geo;
	}

	private static function parse_user_agent( $ua ) {
		$device_type = 'desktop';
		if ( preg_match( '/ipad|tablet|playbook|silk|(android(?!.*mobi))/i', $ua ) ) {
			$device_type = 'tablet';
		} elseif ( preg_match( '/mobile|iphone|ipod|android.*mobi|blackberry|iemobile|opera mini/i', $ua ) ) {
			$device_type = 'mobile';
		}

		$browser = 'Other';
		if ( preg_match( '/Edg\//i', $ua ) ) {
			$browser = 'Edge';
		} elseif ( preg_match( '/OPR\/|Opera/i', $ua ) ) {
			$browser = 'Opera';
		} elseif ( preg_match( '/SamsungBrowser/i', $ua ) ) {
			$browser = 'Samsung Browser';
		} elseif ( preg_match( '/Chrome\/|CriOS\//i', $ua ) ) {
			$browser = 'Chrome';
		} elseif ( preg_match( '/Firefox\/|FxiOS\//i', $ua ) ) {
			$browser = 'Firefox';
		} elseif ( preg_match( '/Safari\//i', $ua ) ) {
			$browser = 'Safari';
		}

		$os = 'Other';
		if ( preg_match( '/Windows NT/i', $ua ) ) {
			$os = 'Windows';
		} elseif ( preg_match( '/iPhone|iPad|iPod/i', $ua ) ) {
			$os = 'iOS';
		} elseif ( preg_match( '/Mac OS X/i', $ua ) ) {
			$os = 'macOS';
		} elseif ( preg_match( '/Android/i', $ua ) ) {
			$os = 'Android';
		} elseif ( preg_match( '/Linux/i', $ua ) ) {
			$os = 'Linux';
		}

		return array(
			'device_type' => $device_type,
			'browser'     => $browser,
			'os'          => $os,
		);
	}
}
