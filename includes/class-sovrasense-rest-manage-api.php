<?php
/**
 * Authenticated Administrator REST API Layer for SovraSense.
 * Uses standard WordPress capability checks (manage_options) via cookies/nonce or Application Passwords.
 *
 * @package SovraSense
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SovraSense_Rest_Manage_Api {

	const API_NAMESPACE = 'sovrasense/v1';

	/**
	 * Register REST API routes.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/**
	 * Standard WordPress administrator permission check (no license restrictions).
	 *
	 * @return bool
	 */
	public static function can_manage_analytics() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Register all /manage/* endpoints accessible to any authenticated site administrator.
	 */
	public static function register_routes() {
		// 1. Full Dashboard Dataset (Website & Content + eCommerce & Store tabs).
		register_rest_route(
			self::API_NAMESPACE,
			'/manage/dashboard',
			array(
				'methods'             => 'GET,POST',
				'callback'            => array( __CLASS__, 'get_dashboard' ),
				'permission_callback' => array( __CLASS__, 'can_manage_analytics' ),
				'args'                => array(
					'days'    => array(
						'type'    => 'integer',
						'default' => 7,
						'enum'    => array( 7, 30, 90 ),
					),
					'tab'     => array(
						'type'    => 'string',
						'default' => 'all',
						'enum'    => array( 'all', 'website', 'ecommerce' ),
					),
					'refresh' => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
			)
		);

		// 2. Lightweight Site Overview (KPIs + environment status only).
		register_rest_route(
			self::API_NAMESPACE,
			'/manage/overview',
			array(
				'methods'             => 'GET,POST',
				'callback'            => array( __CLASS__, 'get_overview' ),
				'permission_callback' => array( __CLASS__, 'can_manage_analytics' ),
				'args'                => array(
					'days' => array(
						'type'    => 'integer',
						'default' => 7,
						'enum'    => array( 7, 30, 90 ),
					),
				),
			)
		);

		// 3. Full Shopper Session Journey Timeline (up to 150 events + cart snapshot).
		register_rest_route(
			self::API_NAMESPACE,
			'/manage/journeys/(?P<session_uuid>[a-zA-Z0-9_-]+)',
			array(
				'methods'             => 'GET,POST',
				'callback'            => array( __CLASS__, 'get_journey_detail' ),
				'permission_callback' => array( __CLASS__, 'can_manage_analytics' ),
			)
		);

		// 4. List & Create Custom Event Rules.
		register_rest_route(
			self::API_NAMESPACE,
			'/manage/rules',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'list_rules' ),
					'permission_callback' => array( __CLASS__, 'can_manage_analytics' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, 'create_rule' ),
					'permission_callback' => array( __CLASS__, 'can_manage_analytics' ),
				),
			)
		);

		// 5. Update or Delete a Custom Event Rule.
		register_rest_route(
			self::API_NAMESPACE,
			'/manage/rules/(?P<id>\d+)',
			array(
				array(
					'methods'             => 'PATCH,PUT,POST',
					'callback'            => array( __CLASS__, 'update_rule' ),
					'permission_callback' => array( __CLASS__, 'can_manage_analytics' ),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( __CLASS__, 'delete_rule' ),
					'permission_callback' => array( __CLASS__, 'can_manage_analytics' ),
				),
			)
		);

		// 6. Read & Update Privacy/Consent + Webhook Settings.
		register_rest_route(
			self::API_NAMESPACE,
			'/manage/settings',
			array(
				'methods'             => 'GET,POST',
				'callback'            => array( __CLASS__, 'handle_settings' ),
				'permission_callback' => array( __CLASS__, 'can_manage_analytics' ),
			)
		);
	}

	/**
	 * GET/POST /manage/dashboard
	 */
	public static function get_dashboard( WP_REST_Request $request ) {
		$days    = absint( $request->get_param( 'days' ) ?: 7 );
		$tab     = sanitize_key( (string) ( $request->get_param( 'tab' ) ?: 'all' ) );
		$refresh = (bool) $request->get_param( 'refresh' );

		$sub_request = new WP_REST_Request( 'GET', '/sovrasense/v1/report' );
		$sub_request->set_param( 'days', $days );
		$sub_request->set_param( 'refresh', $refresh ? 1 : 0 );

		$response = SovraSense_Admin_Dashboard::get_report_data( $sub_request );
		$data     = $response->get_data();

		if ( ! is_array( $data ) ) {
			return new WP_Error( 'report_error', __( 'Unable to generate report payload.', 'sovrasense' ), array( 'status' => 500 ) );
		}

		$data['meta'] = self::build_site_meta( $days );

		if ( 'website' === $tab ) {
			unset( $data['funnel'], $data['shopper_journeys'], $data['top_products'], $data['abandoned_carts'], $data['checkout_friction'] );
		} elseif ( 'ecommerce' === $tab ) {
			unset( $data['traffic_sources'], $data['campaigns'], $data['devices'], $data['browsers'], $data['locations'], $data['search_terms'], $data['web_vitals'], $data['engagement'], $data['custom_events'], $data['content_performance'] );
		}

		return new WP_REST_Response(
			array(
				'success' => true,
				'data'    => $data,
			),
			200
		);
	}

	/**
	 * GET/POST /manage/overview
	 */
	public static function get_overview( WP_REST_Request $request ) {
		$days = absint( $request->get_param( 'days' ) ?: 7 );

		$sub_request = new WP_REST_Request( 'GET', '/sovrasense/v1/report' );
		$sub_request->set_param( 'days', $days );

		$response = SovraSense_Admin_Dashboard::get_report_data( $sub_request );
		$data     = $response->get_data();

		return new WP_REST_Response(
			array(
				'success'            => true,
				'meta'               => self::build_site_meta( $days ),
				'woocommerce_active' => ! empty( $data['woocommerce_active'] ),
				'kpis'               => isset( $data['kpis'] ) ? $data['kpis'] : array(),
				'web_vitals'         => isset( $data['web_vitals'] ) ? $data['web_vitals'] : array(),
				'engagement'         => isset( $data['engagement'] ) ? $data['engagement'] : array(),
			),
			200
		);
	}

	/**
	 * GET/POST /manage/journeys/{session_uuid}
	 */
	public static function get_journey_detail( WP_REST_Request $request ) {
		global $wpdb;

		$session_uuid = sanitize_text_field( (string) $request['session_uuid'] );
		if ( '' === $session_uuid ) {
			return new WP_Error( 'invalid_session', __( 'Missing session UUID.', 'sovrasense' ), array( 'status' => 400 ) );
		}

		$sessions_table = $wpdb->prefix . 'sovrasense_sessions';
		$events_table   = $wpdb->prefix . 'sovrasense_events';
		$carts_table    = $wpdb->prefix . 'sovrasense_carts';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$session = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM %i WHERE session_uuid = %s', $sessions_table, $session_uuid ),
			ARRAY_A
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$cart = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM %i WHERE session_uuid = %s', $carts_table, $session_uuid ),
			ARRAY_A
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$events = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT id, event_type, event_name, object_id, page_url, payload, created_at
				 FROM %i
				 WHERE session_uuid = %s
				 ORDER BY id ASC
				 LIMIT 150',
				$events_table,
				$session_uuid
			),
			ARRAY_A
		);

		if ( empty( $session ) && empty( $events ) ) {
			return new WP_Error( 'not_found', __( 'No telemetry found for this session UUID.', 'sovrasense' ), array( 'status' => 404 ) );
		}

		if ( is_array( $session ) ) {
			unset( $session['ip_hash'] );
		}

		if ( is_array( $cart ) && ! empty( $cart['cart_items'] ) ) {
			$decoded_items      = json_decode( (string) $cart['cart_items'], true );
			$cart['cart_items'] = is_array( $decoded_items ) ? $decoded_items : array();
		}

		foreach ( $events as &$ev ) {
			$decoded       = ! empty( $ev['payload'] ) ? json_decode( (string) $ev['payload'], true ) : array();
			$ev['payload'] = is_array( $decoded ) ? $decoded : array();
		}

		return new WP_REST_Response(
			array(
				'success'      => true,
				'session_uuid' => $session_uuid,
				'session'      => $session ? $session : null,
				'cart'         => $cart ? $cart : null,
				'events'       => $events,
			),
			200
		);
	}

	/**
	 * GET /manage/rules
	 */
	public static function list_rules() {
		global $wpdb;

		$rules_table  = $wpdb->prefix . 'sovrasense_rules';
		$events_table = $wpdb->prefix . 'sovrasense_events';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rules = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT r.*, COALESCE(e.total_hits, 0) AS total_hits
				 FROM %i r
				 LEFT JOIN (
				     SELECT object_id, COUNT(*) AS total_hits
				     FROM %i
				     WHERE event_type = 'custom'
				     GROUP BY object_id
				 ) e ON e.object_id = r.id
				 ORDER BY r.id DESC",
				$rules_table,
				$events_table
			),
			ARRAY_A
		);

		foreach ( $rules as &$r ) {
			$r['id']         = (int) $r['id'];
			$r['is_active']  = (int) $r['is_active'];
			$r['total_hits'] = (int) $r['total_hits'];
		}

		return new WP_REST_Response(
			array(
				'success' => true,
				'rules'   => $rules,
			),
			200
		);
	}

	/**
	 * POST /manage/rules
	 */
	public static function create_rule( WP_REST_Request $request ) {
		global $wpdb;

		$event_name   = substr( sanitize_text_field( (string) $request->get_param( 'event_name' ) ), 0, 120 );
		$trigger_type = sanitize_key( (string) ( $request->get_param( 'trigger_type' ) ?: 'click' ) );
		$css_selector = substr( sanitize_text_field( (string) $request->get_param( 'css_selector' ) ), 0, 255 );
		$page_filter  = substr( sanitize_text_field( (string) $request->get_param( 'page_filter' ) ), 0, 255 );

		if ( '' === $event_name || '' === $css_selector ) {
			return new WP_Error( 'missing_fields', __( 'Both event_name and css_selector are required.', 'sovrasense' ), array( 'status' => 400 ) );
		}

		if ( ! in_array( $trigger_type, array( 'click', 'submit', 'change' ), true ) ) {
			$trigger_type = 'click';
		}

		$rules_table = $wpdb->prefix . 'sovrasense_rules';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$inserted = $wpdb->insert(
			$rules_table,
			array(
				'event_name'   => $event_name,
				'trigger_type' => $trigger_type,
				'css_selector' => $css_selector,
				'page_filter'  => $page_filter,
				'is_active'    => 1,
				'created_at'   => current_time( 'mysql' ),
			),
			array( '%s', '%s', '%s', '%s', '%d', '%s' )
		);

		if ( false === $inserted ) {
			return new WP_Error( 'db_insert_failed', __( 'Failed to save custom event rule.', 'sovrasense' ), array( 'status' => 500 ) );
		}

		return new WP_REST_Response(
			array(
				'success' => true,
				'rule_id' => (int) $wpdb->insert_id,
			),
			201
		);
	}

	/**
	 * PATCH/PUT/POST /manage/rules/{id}
	 */
	public static function update_rule( WP_REST_Request $request ) {
		global $wpdb;

		$rule_id     = absint( $request['id'] );
		$rules_table = $wpdb->prefix . 'sovrasense_rules';

		$fields  = array();
		$formats = array();

		if ( null !== $request->get_param( 'is_active' ) ) {
			$fields['is_active'] = $request->get_param( 'is_active' ) ? 1 : 0;
			$formats[]           = '%d';
		}
		if ( null !== $request->get_param( 'event_name' ) ) {
			$fields['event_name'] = substr( sanitize_text_field( (string) $request->get_param( 'event_name' ) ), 0, 120 );
			$formats[]            = '%s';
		}
		if ( null !== $request->get_param( 'css_selector' ) ) {
			$fields['css_selector'] = substr( sanitize_text_field( (string) $request->get_param( 'css_selector' ) ), 0, 255 );
			$formats[]              = '%s';
		}
		if ( null !== $request->get_param( 'page_filter' ) ) {
			$fields['page_filter'] = substr( sanitize_text_field( (string) $request->get_param( 'page_filter' ) ), 0, 255 );
			$formats[]             = '%s';
		}

		if ( empty( $fields ) ) {
			return new WP_Error( 'no_changes', __( 'No updatable fields provided.', 'sovrasense' ), array( 'status' => 400 ) );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update( $rules_table, $fields, array( 'id' => $rule_id ), $formats, array( '%d' ) );

		return new WP_REST_Response(
			array(
				'success' => true,
				'rule_id' => $rule_id,
			),
			200
		);
	}

	/**
	 * DELETE /manage/rules/{id}
	 */
	public static function delete_rule( WP_REST_Request $request ) {
		global $wpdb;

		$rule_id     = absint( $request['id'] );
		$rules_table = $wpdb->prefix . 'sovrasense_rules';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete( $rules_table, array( 'id' => $rule_id ), array( '%d' ) );

		return new WP_REST_Response(
			array(
				'success' => true,
				'deleted' => $rule_id,
			),
			200
		);
	}

	/**
	 * GET/POST /manage/settings
	 */
	public static function handle_settings( WP_REST_Request $request ) {
		if ( 'POST' === $request->get_method() ) {
			$privacy_in = $request->get_param( 'privacy' );
			if ( is_array( $privacy_in ) && class_exists( 'SovraSense_Privacy' ) ) {
				$current = SovraSense_Privacy::get_settings();

				if ( isset( $privacy_in['consent_mode'] ) && in_array( $privacy_in['consent_mode'], array( 'hybrid', 'strict', 'optout' ), true ) ) {
					$current['consent_mode'] = $privacy_in['consent_mode'];
				}
				foreach ( array( 'sync_external_cmp', 'enable_banner', 'show_floating_trigger', 'respect_gpc_dnt', 'store_ip_hash' ) as $bool_key ) {
					if ( isset( $privacy_in[ $bool_key ] ) ) {
						$current[ $bool_key ] = $privacy_in[ $bool_key ] ? 1 : 0;
					}
				}
				if ( isset( $privacy_in['trigger_position'] ) && in_array( $privacy_in['trigger_position'], array( 'bottom-left', 'bottom-right' ), true ) ) {
					$current['trigger_position'] = $privacy_in['trigger_position'];
				}
				foreach ( array( 'banner_title', 'accept_label', 'reject_label', 'manage_label' ) as $txt_key ) {
					if ( isset( $privacy_in[ $txt_key ] ) ) {
						$current[ $txt_key ] = sanitize_text_field( (string) $privacy_in[ $txt_key ] );
					}
				}
				if ( isset( $privacy_in['banner_text'] ) ) {
					$current['banner_text'] = sanitize_textarea_field( (string) $privacy_in['banner_text'] );
				}

				update_option( SovraSense_Privacy::OPTION_KEY, $current );
			}

			$webhook_in = $request->get_param( 'webhook' );
			if ( is_array( $webhook_in ) ) {
				if ( isset( $webhook_in['webhook_url'] ) ) {
					update_option( 'sovrasense_abandon_webhook_url', esc_url_raw( (string) $webhook_in['webhook_url'] ) );
				}
				if ( isset( $webhook_in['secret_key'] ) ) {
					update_option( 'sovrasense_abandon_webhook_secret', sanitize_text_field( (string) $webhook_in['secret_key'] ) );
				}
			}
		}

		$privacy     = class_exists( 'SovraSense_Privacy' ) ? SovraSense_Privacy::get_settings() : array();
		$webhook_url = (string) get_option( 'sovrasense_abandon_webhook_url', '' );
		$webhook     = array(
			'enabled'     => '' !== $webhook_url ? 1 : 0,
			'webhook_url' => $webhook_url,
			'has_secret'  => '' !== (string) get_option( 'sovrasense_abandon_webhook_secret', '' ),
		);

		return new WP_REST_Response(
			array(
				'success' => true,
				'privacy' => $privacy,
				'webhook' => $webhook,
				'status'  => SovraSense_Mcp_Connector::get_status(),
			),
			200
		);
	}

	/**
	 * Build site, currency, and timeframe metadata.
	 *
	 * @param int $days Lookback days.
	 * @return array
	 */
	private static function build_site_meta( $days ) {
		$currency_code   = function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'USD';
		$currency_symbol = function_exists( 'get_woocommerce_currency_symbol' )
			? html_entity_decode( get_woocommerce_currency_symbol( $currency_code ), ENT_QUOTES, 'UTF-8' )
			: '$';

		return array(
			'site_url'        => home_url(),
			'site_name'       => get_bloginfo( 'name' ),
			'plugin_version'  => SOVRASENSE_VERSION,
			'timezone'        => wp_timezone_string(),
			'days'            => $days,
			'currency_code'   => $currency_code,
			'currency_symbol' => $currency_symbol,
		);
	}
}
