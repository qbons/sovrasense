<?php
/**
 * WooCommerce Server-Side Cart Sync, Checkout Email Verification, Purchase Tracking & Abandonment Cron.
 *
 * @package SovraSense
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SovraSense_WooCommerce {

	const CRON_HOOK      = 'sovrasense_mark_abandoned_carts';
	const REST_NAMESPACE = 'sovrasense/v1';

	public static function init() {
		add_action( 'plugins_loaded', array( __CLASS__, 'setup_hooks' ) );
	}

	public static function setup_hooks() {
		if ( ! sovrasense_is_woocommerce_active() ) {
			return;
		}

		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_wc_tracker' ), 20 );
		add_filter( 'sovrasense_tracker_config', array( __CLASS__, 'extend_tracker_config' ) );
		add_action( 'woocommerce_after_shop_loop_item', array( __CLASS__, 'render_loop_product_marker' ), 5 );

		// Server-side verified cart synchronization (never trusts client-submitted cart payloads).
		add_action( 'woocommerce_add_to_cart', array( __CLASS__, 'sync_server_cart' ), 20 );
		add_action( 'woocommerce_cart_item_removed', array( __CLASS__, 'sync_server_cart' ), 20 );
		add_action( 'woocommerce_after_cart_item_quantity_update', array( __CLASS__, 'sync_server_cart' ), 20 );
		add_action( 'woocommerce_cart_emptied', array( __CLASS__, 'sync_server_cart' ), 20 );

		// Server-side order conversion tracking (Classic & Block Checkout).
		add_action( 'woocommerce_checkout_order_processed', array( __CLASS__, 'mark_session_cart_converted' ), 10, 1 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( __CLASS__, 'mark_session_cart_converted' ), 10, 1 );

		// Nonce + verified WooCommerce session checkout email capture endpoint.
		add_action( 'rest_api_init', array( __CLASS__, 'register_checkout_routes' ) );

		add_action( 'init', array( __CLASS__, 'schedule_abandonment_cron' ) );
		add_action( self::CRON_HOOK, array( __CLASS__, 'process_abandoned_carts' ) );
	}

	public static function enqueue_wc_tracker() {
		if ( is_admin() ) {
			return;
		}

		wp_enqueue_script(
			'sovrasense-wc-tracker',
			SOVRASENSE_URL . 'assets/js/sovrasense-woocommerce-tracker.js',
			array( 'sovrasense-tracker' ),
			SOVRASENSE_VERSION,
			true
		);
	}

	public static function extend_tracker_config( $config ) {
		$is_checkout_or_cart = ( function_exists( 'is_cart' ) && is_cart() ) || ( function_exists( 'is_checkout' ) && is_checkout() );

		$wc_data = array(
			'cart'                  => self::get_current_cart_snapshot(),
			'checkoutEmailEndpoint' => esc_url_raw( rest_url( self::REST_NAMESPACE . '/checkout-email' ) ),
			'restNonce'             => $is_checkout_or_cart ? wp_create_nonce( 'wp_rest' ) : '',
		);

		$config['wc'] = $wc_data;
		return $config;
	}

	/**
	 * Register verified checkout-email endpoint (requires WP REST nonce + active server-side WC session & non-empty cart).
	 */
	public static function register_checkout_routes() {
		register_rest_route(
			self::REST_NAMESPACE,
			'/checkout-email',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'handle_checkout_email' ),
				'permission_callback' => array( __CLASS__, 'verify_checkout_session_permission' ),
				'args'                => array(
					'email' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);
	}

	/**
	 * Permission callback ensuring the caller holds a valid WP REST nonce AND an active,
	 * cryptographically signed WooCommerce session with a non-empty server-side cart.
	 *
	 * @param WP_REST_Request $request Incoming request.
	 * @return bool|WP_Error
	 */
	public static function verify_checkout_session_permission( WP_REST_Request $request ) {
		$nonce = (string) $request->get_header( 'X-WP-Nonce' );
		if ( '' === $nonce || ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
			return new WP_Error( 'sovrasense_invalid_nonce', __( 'Invalid checkout security token.', 'sovrasense' ), array( 'status' => 403 ) );
		}

		if ( ! function_exists( 'WC' ) ) {
			return new WP_Error( 'sovrasense_wc_unavailable', __( 'WooCommerce is unavailable.', 'sovrasense' ), array( 'status' => 400 ) );
		}

		if ( function_exists( 'wc_load_cart' ) && ( ! WC()->session || ! WC()->cart ) ) {
			wc_load_cart();
		}

		if ( ! WC()->session || ! WC()->session->has_session() ) {
			return new WP_Error( 'sovrasense_no_wc_session', __( 'Active WooCommerce session required.', 'sovrasense' ), array( 'status' => 403 ) );
		}

		if ( ! WC()->cart || WC()->cart->is_empty() ) {
			return new WP_Error( 'sovrasense_empty_cart', __( 'A non-empty shopping cart is required.', 'sovrasense' ), array( 'status' => 400 ) );
		}

		return true;
	}

	/**
	 * Save a validated shopper checkout email strictly onto the verified server-side WC session cart.
	 *
	 * @param WP_REST_Request $request Incoming request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_checkout_email( WP_REST_Request $request ) {
		$email = sanitize_email( (string) $request->get_param( 'email' ) );
		if ( '' === $email || ! is_email( $email ) ) {
			return new WP_Error( 'sovrasense_invalid_email', __( 'Please provide a valid email address.', 'sovrasense' ), array( 'status' => 400 ) );
		}

		$cart_uuid = self::get_verified_cart_session_uuid();
		if ( '' === $cart_uuid ) {
			return new WP_Error( 'sovrasense_no_session', __( 'Unable to resolve WooCommerce session.', 'sovrasense' ), array( 'status' => 403 ) );
		}

		// Per-session rate limit (max 5 email updates per hour).
		$rate_key = 'sovrasense_email_rl_' . substr( md5( $cart_uuid ), 0, 16 );
		$hits     = (int) get_transient( $rate_key );
		if ( $hits >= 5 ) {
			return new WP_Error( 'sovrasense_rate_limited', __( 'Too many requests for this checkout session.', 'sovrasense' ), array( 'status' => 429 ) );
		}
		set_transient( $rate_key, $hits + 1, HOUR_IN_SECONDS );

		// Sync authoritative server-side cart snapshot + verified email.
		self::sync_server_cart( $email );

		return new WP_REST_Response( array( 'status' => 'ok' ), 200 );
	}

	/**
	 * Derive a deterministic, unforgeable session UUID strictly from the verified server-side WC session.
	 *
	 * @return string
	 */
	private static function get_verified_cart_session_uuid() {
		if ( ! function_exists( 'WC' ) || ! WC()->session || ! WC()->session->has_session() ) {
			return '';
		}

		$customer_id = (string) WC()->session->get_customer_id();
		if ( '' === $customer_id ) {
			return '';
		}

		return 'wc_' . substr( hash_hmac( 'sha256', $customer_id, wp_salt( 'auth' ) ), 0, 32 );
	}

	/**
	 * Synchronize the active WooCommerce cart snapshot strictly from server-side WC()->cart.
	 *
	 * @param string $override_email Optional validated checkout email.
	 */
	public static function sync_server_cart( $override_email = '' ) {
		if ( ! function_exists( 'WC' ) || ! WC()->cart || ! WC()->session ) {
			return;
		}

		// Respect strict opt-in privacy mode if visitor has not consented.
		$privacy = SovraSense_Privacy::get_settings();
		if ( 'strict' === $privacy['consent_mode'] ) {
			$consent_cookie = isset( $_COOKIE['sovrasense_consent_analytics'] ) ? sanitize_key( wp_unslash( $_COOKIE['sovrasense_consent_analytics'] ) ) : '';
			if ( 'granted' !== $consent_cookie ) {
				return;
			}
		}

		$cart_uuid = self::get_verified_cart_session_uuid();
		if ( '' === $cart_uuid ) {
			return;
		}

		global $wpdb;
		$carts_table = $wpdb->prefix . 'sovrasense_carts';
		$now         = current_time( 'mysql' );
		$user_id     = get_current_user_id();
		$snapshot    = self::get_current_cart_snapshot();

		$email = sanitize_email( (string) $override_email );
		if ( '' === $email && $user_id > 0 ) {
			$user = get_userdata( $user_id );
			if ( $user instanceof WP_User ) {
				$email = sanitize_email( $user->user_email );
			}
		}

		$cart_total = (float) $snapshot['cart_total'];
		$currency   = substr( sanitize_text_field( (string) $snapshot['currency'] ), 0, 10 );
		$cart_items = wp_json_encode( $snapshot['items'] );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO %i
				(session_uuid, user_id, customer_email, cart_total, currency, cart_items, status, created_at, updated_at)
				VALUES (%s, %d, %s, %f, %s, %s, 'active', %s, %s)
				ON DUPLICATE KEY UPDATE
					user_id = IF(VALUES(user_id) > 0, VALUES(user_id), user_id),
					customer_email = IF(VALUES(customer_email) != '', VALUES(customer_email), customer_email),
					cart_total = VALUES(cart_total),
					currency = IF(VALUES(currency) != '', VALUES(currency), currency),
					cart_items = VALUES(cart_items),
					status = IF(status = 'converted', 'converted', 'active'),
					updated_at = VALUES(updated_at)",
				$carts_table,
				$cart_uuid,
				$user_id,
				$email,
				$cart_total,
				$currency,
				$cart_items,
				$now,
				$now
			)
		);
	}

	private static function get_current_cart_snapshot() {
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return array(
				'cart_total' => 0,
				'currency'   => get_woocommerce_currency(),
				'items'      => array(),
			);
		}

		$items = array();
		foreach ( WC()->cart->get_cart() as $cart_item ) {
			$product = isset( $cart_item['data'] ) ? $cart_item['data'] : null;
			$items[] = array(
				'product_id'   => absint( $cart_item['product_id'] ),
				'variation_id' => absint( $cart_item['variation_id'] ),
				'name'         => $product ? $product->get_name() : '',
				'qty'          => absint( $cart_item['quantity'] ),
				'line_total'   => isset( $cart_item['line_total'] ) ? round( (float) $cart_item['line_total'], 2 ) : 0,
			);
		}

		return array(
			'cart_total' => round( (float) WC()->cart->get_total( 'edit' ), 2 ),
			'currency'   => get_woocommerce_currency(),
			'items'      => $items,
		);
	}

	public static function render_loop_product_marker() {
		global $product;
		if ( $product instanceof WC_Product ) {
			echo '<span class="sovrasense-product-marker" data-sovrasense-product-id="' . esc_attr( $product->get_id() ) . '" style="display:none;" aria-hidden="true"></span>';
		}
	}

	/**
	 * Mark the verified server-side cart as converted and record a server-verified purchase event.
	 *
	 * @param int|WC_Order $order_or_id WooCommerce order object or ID.
	 */
	public static function mark_session_cart_converted( $order_or_id ) {
		global $wpdb;

		$order = is_numeric( $order_or_id ) ? wc_get_order( $order_or_id ) : $order_or_id;
		if ( ! $order instanceof WC_Order ) {
			return;
		}

		$email     = sanitize_email( $order->get_billing_email() );
		$cart_uuid = self::get_verified_cart_session_uuid();
		$now       = current_time( 'mysql' );

		$carts_table  = $wpdb->prefix . 'sovrasense_carts';
		$events_table = $wpdb->prefix . 'sovrasense_events';

		if ( '' !== $cart_uuid ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->query(
				$wpdb->prepare(
					"UPDATE %i
					 SET status = 'converted',
					     customer_email = IF(%s != '', %s, customer_email),
					     updated_at = %s
					 WHERE session_uuid = %s",
					$carts_table,
					$email,
					$email,
					$now,
					$cart_uuid
				)
			);
		}

		// Record server-verified purchase event for funnel accuracy (linked to browser session if present, else WC session).
		$event_session_uuid = $cart_uuid;
		if ( ! empty( $_COOKIE['sovrasense_session_id'] ) ) {
			$cookie_uuid = substr( sanitize_text_field( wp_unslash( $_COOKIE['sovrasense_session_id'] ) ), 0, 64 );
			if ( preg_match( '/^[a-zA-Z0-9_-]{8,54}$/', $cookie_uuid ) ) {
				$event_session_uuid = $cookie_uuid;
			}
		}

		if ( '' !== $event_session_uuid ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$wpdb->insert(
				$events_table,
				array(
					'session_uuid' => $event_session_uuid,
					'event_type'   => 'purchase',
					'event_name'   => 'Purchase Completed',
					'object_id'    => (int) $order->get_id(),
					'page_url'     => esc_url_raw( $order->get_checkout_order_received_url() ),
					'payload'      => wp_json_encode(
						array(
							'order_id'    => (int) $order->get_id(),
							'cart_total'  => (float) $order->get_total(),
							'currency'    => $order->get_currency(),
							'items_count' => (int) $order->get_item_count(),
						)
					),
					'created_at'   => $now,
				),
				array( '%s', '%s', '%s', '%d', '%s', '%s', '%s' )
			);
		}
	}

	public static function schedule_abandonment_cron() {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time(), 'hourly', self::CRON_HOOK );
		}
	}

	public static function process_abandoned_carts() {
		global $wpdb;

		$carts_table = $wpdb->prefix . 'sovrasense_carts';
		$cutoff_time = gmdate( 'Y-m-d H:i:s', strtotime( current_time( 'mysql' ) . ' -30 minutes' ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$stale_carts = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, session_uuid, user_id, customer_email, cart_total, currency, cart_items, created_at, updated_at
				 FROM %i
				 WHERE status = 'active'
				   AND cart_total > 0
				   AND updated_at < %s
				 LIMIT 100",
				$carts_table,
				$cutoff_time
			),
			ARRAY_A
		);

		if ( empty( $stale_carts ) ) {
			return;
		}

		$webhook_url = trim( (string) get_option( 'sovrasense_abandon_webhook_url', '' ) );
		$cart_url    = function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : home_url( '/cart/' );

		foreach ( $stale_carts as $cart ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$updated = $wpdb->update(
				$carts_table,
				array( 'status' => 'abandoned' ),
				array(
					'id'     => (int) $cart['id'],
					'status' => 'active',
				),
				array( '%s' ),
				array( '%d', '%s' )
			);

			if ( ! $updated ) {
				continue;
			}

			$decoded_items = json_decode( (string) $cart['cart_items'], true );
			$payload       = array(
				'event'          => 'cart_abandoned',
				'site_url'       => home_url(),
				'cart_id'        => (int) $cart['id'],
				'session_uuid'   => $cart['session_uuid'],
				'user_id'        => (int) $cart['user_id'],
				'customer_email' => $cart['customer_email'],
				'cart_total'     => (float) $cart['cart_total'],
				'currency'       => $cart['currency'],
				'items'          => is_array( $decoded_items ) ? $decoded_items : array(),
				'recovery_url'   => $cart_url,
				'abandoned_at'   => current_time( 'mysql' ),
			);

			do_action( 'sovrasense_cart_abandoned', $payload );

			$send_without_email = (bool) apply_filters( 'sovrasense_webhook_include_anonymous', false );
			if ( '' !== $webhook_url && ( '' !== $cart['customer_email'] || $send_without_email ) ) {
				self::dispatch_abandonment_webhook( $webhook_url, $payload );
			}
		}
	}

	private static function dispatch_abandonment_webhook( $webhook_url, array $payload ) {
		if ( ! wp_http_validate_url( $webhook_url ) ) {
			return;
		}

		$body = wp_json_encode( $payload );
		if ( false === $body ) {
			return;
		}

		$secret    = (string) get_option( 'sovrasense_abandon_webhook_secret', '' );
		$signature = '' !== $secret ? hash_hmac( 'sha256', $body, $secret ) : '';

		$headers = array(
			'Content-Type'       => 'application/json',
			'X-SovraSense-Event' => 'cart_abandoned',
		);

		if ( '' !== $signature ) {
			$headers['X-SovraSense-Signature'] = $signature;
		}

		wp_remote_post(
			$webhook_url,
			array(
				'timeout'   => 3,
				'blocking'  => false,
				'headers'   => $headers,
				'body'      => $body,
				'sslverify' => apply_filters( 'sovrasense_webhook_sslverify', true ),
			)
		);
	}
}
