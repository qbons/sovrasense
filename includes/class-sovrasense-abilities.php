<?php
/**
 * Registers WordPress Abilities API capabilities for MCP Adapter / AI Agents.
 *
 * @package SovraSense
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SovraSense_Abilities {

	/**
	 * Initialize Abilities API hooks.
	 */
	public static function init() {
		add_action( 'wp_abilities_api_categories_init', array( __CLASS__, 'register_category' ) );
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register_abilities' ) );
	}

	/**
	 * Register the 'sovrasense' ability category.
	 */
	public static function register_category() {
		if ( ! function_exists( 'wp_register_ability_category' ) ) {
			return;
		}

		wp_register_ability_category(
			'sovrasense',
			array(
				'label'       => __( 'SovraSense Storefront & Content Intelligence', 'sovrasense' ),
				'description' => __( 'First-party storefront telemetry, WooCommerce conversion funnel, SEO content scoring, search behavior, Web Vitals, and custom event tracking.', 'sovrasense' ),
			)
		);
	}

	/**
	 * Register all 13 typed abilities exposed to the WordPress MCP Adapter.
	 */
	public static function register_abilities() {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}

		// 1. Storefront & Revenue Overview.
		wp_register_ability(
			'sovrasense/get-overview',
			array(
				'label'               => __( 'Get Storefront & Revenue Overview', 'sovrasense' ),
				'description'         => __( 'Retrieves total revenue, orders, average order value, visitor sessions, pageviews, conversion rate, cart abandonment rate, conversion funnel stages, traffic sources, devices, geographic distribution, engagement, and Core Web Vitals for a given number of days.', 'sovrasense' ),
				'category'            => 'sovrasense',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'days' => array(
							'type'        => 'integer',
							'description' => 'Lookback window in days (7, 30, or 90). Defaults to 7.',
							'enum'        => array( 7, 30, 90 ),
							'default'     => 7,
						),
					),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'woocommerce_active' => array( 'type' => 'boolean' ),
						'kpis'               => array( 'type' => 'object' ),
						'funnel'             => array( 'type' => 'object' ),
						'traffic_sources'    => array( 'type' => 'array' ),
						'campaigns'          => array( 'type' => 'array' ),
						'devices'            => array( 'type' => 'array' ),
						'locations'          => array( 'type' => 'array' ),
						'web_vitals'         => array( 'type' => 'object' ),
						'engagement'         => array( 'type' => 'object' ),
						'custom_events'      => array( 'type' => 'array' ),
					),
				),
				'execute_callback'    => array( __CLASS__, 'execute_get_overview' ),
				'permission_callback' => array( __CLASS__, 'can_manage_analytics' ),
				'meta'                => array(
					'annotations' => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
					'mcp'         => array( 'public' => true ),
				),
			)
		);

		// 2. Top Products Performance.
		wp_register_ability(
			'sovrasense/get-product-performance',
			array(
				'label'               => __( 'Get Product Views, Impressions & Sales', 'sovrasense' ),
				'description'         => __( 'Returns top WooCommerce products ranked by net revenue, product page views, viewport impressions, CTR, units sold, refund count, and stock status.', 'sovrasense' ),
				'category'            => 'sovrasense',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'days' => array(
							'type'        => 'integer',
							'description' => 'Lookback window in days (7, 30, or 90). Defaults to 30.',
							'enum'        => array( 7, 30, 90 ),
							'default'     => 30,
						),
					),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'woocommerce_active' => array( 'type' => 'boolean' ),
						'products'           => array( 'type' => 'array' ),
					),
				),
				'execute_callback'    => array( __CLASS__, 'execute_get_product_performance' ),
				'permission_callback' => array( __CLASS__, 'can_manage_analytics' ),
				'meta'                => array(
					'annotations' => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
					'mcp'         => array( 'public' => true ),
				),
			)
		);

		// 3. Abandoned Carts & At-Risk Checkout Data.
		wp_register_ability(
			'sovrasense/get-abandoned-carts',
			array(
				'label'               => __( 'Get Abandoned & Active Carts', 'sovrasense' ),
				'description'         => __( 'Retrieves cart abandonment rate, total abandoned cart value, and recent abandoned or active shopper carts with captured checkout emails.', 'sovrasense' ),
				'category'            => 'sovrasense',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'days' => array(
							'type'        => 'integer',
							'description' => 'Lookback window in days (7, 30, or 90). Defaults to 7.',
							'enum'        => array( 7, 30, 90 ),
							'default'     => 7,
						),
					),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'woocommerce_active' => array( 'type' => 'boolean' ),
						'abandonment_rate'   => array( 'type' => 'number' ),
						'abandoned_value'    => array( 'type' => 'number' ),
						'recent_carts'       => array( 'type' => 'array' ),
					),
				),
				'execute_callback'    => array( __CLASS__, 'execute_get_abandoned_carts' ),
				'permission_callback' => array( __CLASS__, 'can_manage_analytics' ),
				'meta'                => array(
					'annotations' => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
					'mcp'         => array( 'public' => true ),
				),
			)
		);

		// 4. Site Search Queries & Zero-Result Gaps.
		wp_register_ability(
			'sovrasense/get-search-insights',
			array(
				'label'               => __( 'Get Storefront Search Terms', 'sovrasense' ),
				'description'         => __( 'Returns top storefront search queries, search frequency, average results found, and zero-result search counts.', 'sovrasense' ),
				'category'            => 'sovrasense',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'days' => array(
							'type'        => 'integer',
							'description' => 'Lookback window in days (7, 30, or 90). Defaults to 30.',
							'enum'        => array( 7, 30, 90 ),
							'default'     => 30,
						),
					),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'search_terms' => array( 'type' => 'array' ),
					),
				),
				'execute_callback'    => array( __CLASS__, 'execute_get_search_insights' ),
				'permission_callback' => array( __CLASS__, 'can_manage_analytics' ),
				'meta'                => array(
					'annotations' => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
					'mcp'         => array( 'public' => true ),
				),
			)
		);

		// 5. Create Custom Event Rule.
		wp_register_ability(
			'sovrasense/create-custom-rule',
			array(
				'label'               => __( 'Create Custom Event Tracking Rule', 'sovrasense' ),
				'description'         => __( 'Creates a new front-end interaction tracking rule in SovraSense for a specific CSS selector and trigger type (click, submit, or change).', 'sovrasense' ),
				'category'            => 'sovrasense',
				'input_schema'        => array(
					'type'       => 'object',
					'required'   => array( 'event_name', 'css_selector' ),
					'properties' => array(
						'event_name'   => array(
							'type'        => 'string',
							'description' => 'Human-readable event name (e.g., "Promo Banner Click").',
						),
						'css_selector' => array(
							'type'        => 'string',
							'description' => 'Valid CSS selector for the target storefront element (e.g., ".hero-cta-btn").',
						),
						'trigger_type' => array(
							'type'        => 'string',
							'description' => 'DOM event trigger type.',
							'enum'        => array( 'click', 'submit', 'change' ),
							'default'     => 'click',
						),
						'page_filter'  => array(
							'type'        => 'string',
							'description' => 'Optional URL path substring filter (e.g., "/shop"). Leave empty for all pages.',
							'default'     => '',
						),
					),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'status'  => array( 'type' => 'string' ),
						'rule_id' => array( 'type' => 'integer' ),
					),
				),
				'execute_callback'    => array( __CLASS__, 'execute_create_custom_rule' ),
				'permission_callback' => array( __CLASS__, 'can_manage_analytics' ),
				'meta'                => array(
					'annotations' => array(
						'readonly'    => false,
						'destructive' => false,
						'idempotent'  => false,
					),
					'mcp'         => array( 'public' => true ),
				),
			)
		);

		// 6. Period-over-Period Comparison.
		wp_register_ability(
			'sovrasense/compare-periods',
			array(
				'label'               => __( 'Compare Two Time Periods', 'sovrasense' ),
				'description'         => __( 'Compares revenue, orders, AOV, sessions, conversion rate, and cart abandonment between the current N days and the immediately preceding N days, returning percentage deltas.', 'sovrasense' ),
				'category'            => 'sovrasense',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'days' => array(
							'type'        => 'integer',
							'description' => 'Window size in days to compare (7, 14, or 30). Defaults to 7.',
							'enum'        => array( 7, 14, 30 ),
							'default'     => 7,
						),
					),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'window_days' => array( 'type' => 'integer' ),
						'current'     => array( 'type' => 'object' ),
						'previous'    => array( 'type' => 'object' ),
						'deltas_pct'  => array( 'type' => 'object' ),
					),
				),
				'execute_callback'    => array( __CLASS__, 'execute_compare_periods' ),
				'permission_callback' => array( __CLASS__, 'can_manage_analytics' ),
				'meta'                => array(
					'annotations' => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
					'mcp'         => array( 'public' => true ),
				),
			)
		);

		// 7. Anomaly Detection Against 14-Day Baseline.
		wp_register_ability(
			'sovrasense/detect-anomalies',
			array(
				'label'               => __( 'Detect Storefront & Funnel Anomalies', 'sovrasense' ),
				'description'         => __( 'Compares recent daily sessions, checkout errors, invalid coupon attempts, and zero-result searches against a 14-day rolling baseline to flag unusual spikes or traffic drops.', 'sovrasense' ),
				'category'            => 'sovrasense',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'target_day' => array(
							'type'        => 'string',
							'description' => 'Which day to evaluate against the 14-day baseline ("yesterday" or "today"). Defaults to "yesterday".',
							'enum'        => array( 'yesterday', 'today' ),
							'default'     => 'yesterday',
						),
					),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'evaluated_date' => array( 'type' => 'string' ),
						'metrics'        => array( 'type' => 'object' ),
						'alerts'         => array( 'type' => 'array' ),
					),
				),
				'execute_callback'    => array( __CLASS__, 'execute_detect_anomalies' ),
				'permission_callback' => array( __CLASS__, 'can_manage_analytics' ),
				'meta'                => array(
					'annotations' => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
					'mcp'         => array( 'public' => true ),
				),
			)
		);

		// 8. Product Conversion Leaks & Stock Blind Spots.
		wp_register_ability(
			'sovrasense/get-product-leaks',
			array(
				'label'               => __( 'Diagnose Product Conversion Leaks', 'sovrasense' ),
				'description'         => __( 'Identifies products receiving high storefront views or impressions that have zero/low sales, are currently out of stock, or have elevated refund counts.', 'sovrasense' ),
				'category'            => 'sovrasense',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'days' => array(
							'type'        => 'integer',
							'description' => 'Lookback window in days (7, 30, or 90). Defaults to 30.',
							'enum'        => array( 7, 30, 90 ),
							'default'     => 30,
						),
					),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'days'  => array( 'type' => 'integer' ),
						'leaks' => array( 'type' => 'array' ),
					),
				),
				'execute_callback'    => array( __CLASS__, 'execute_get_product_leaks' ),
				'permission_callback' => array( __CLASS__, 'can_manage_analytics' ),
				'meta'                => array(
					'annotations' => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
					'mcp'         => array( 'public' => true ),
				),
			)
		);

		// 9. Chronological Shopper Session Journey Reconstruction.
		wp_register_ability(
			'sovrasense/get-session-journey',
			array(
				'label'               => __( 'Reconstruct Shopper Session Journey', 'sovrasense' ),
				'description'         => __( 'Reconstructs the chronological sequence of events for a specific session_uuid or customer_email. If neither is provided, inspects the most recent abandoned cart session.', 'sovrasense' ),
				'category'            => 'sovrasense',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'session_uuid'   => array(
							'type'        => 'string',
							'description' => 'Optional exact session UUID to inspect.',
						),
						'customer_email' => array(
							'type'        => 'string',
							'description' => 'Optional shopper email address to look up their most recent session.',
						),
					),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'session'  => array( 'type' => 'object' ),
						'cart'     => array( 'type' => 'object' ),
						'timeline' => array( 'type' => 'array' ),
					),
				),
				'execute_callback'    => array( __CLASS__, 'execute_get_session_journey' ),
				'permission_callback' => array( __CLASS__, 'can_manage_analytics' ),
				'meta'                => array(
					'annotations' => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
					'mcp'         => array( 'public' => true ),
				),
			)
		);

		// 10. Manage Custom Event Rules.
		wp_register_ability(
			'sovrasense/manage-custom-rules',
			array(
				'label'               => __( 'Manage Custom Event Rules', 'sovrasense' ),
				'description'         => __( 'Lists all configured custom event tracking rules with total recorded hits, or toggles/deletes a specific rule by rule_id.', 'sovrasense' ),
				'category'            => 'sovrasense',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'operation' => array(
							'type'        => 'string',
							'description' => 'Operation to perform: "list", "toggle", or "delete". Defaults to "list".',
							'enum'        => array( 'list', 'toggle', 'delete' ),
							'default'     => 'list',
						),
						'rule_id'   => array(
							'type'        => 'integer',
							'description' => 'Target rule ID (required when operation is "toggle" or "delete").',
						),
					),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'status' => array( 'type' => 'string' ),
						'rules'  => array( 'type' => 'array' ),
					),
				),
				'execute_callback'    => array( __CLASS__, 'execute_manage_custom_rules' ),
				'permission_callback' => array( __CLASS__, 'can_manage_analytics' ),
				'meta'                => array(
					'annotations' => array(
						'readonly'    => false,
						'destructive' => true,
						'idempotent'  => false,
					),
					'mcp'         => array( 'public' => true ),
				),
			)
		);

		// 11. Generate Abandoned Cart Recovery Context & Email Draft.
		wp_register_ability(
			'sovrasense/generate-recovery-draft',
			array(
				'label'               => __( 'Generate Abandoned Cart Recovery Draft', 'sovrasense' ),
				'description'         => __( 'Retrieves full product, pricing, stock status, and recovery URL details for an abandoned cart (by customer_email, cart_id, or highest-value abandoned cart) to draft a personalized recovery message.', 'sovrasense' ),
				'category'            => 'sovrasense',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'customer_email' => array(
							'type'        => 'string',
							'description' => 'Optional shopper email to look up their most recent abandoned or active cart.',
						),
						'cart_id'        => array(
							'type'        => 'integer',
							'description' => 'Optional specific cart ID.',
						),
					),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'cart'           => array( 'type' => 'object' ),
						'enriched_items' => array( 'type' => 'array' ),
						'recovery_url'   => array( 'type' => 'string' ),
						'draft_template' => array( 'type' => 'object' ),
					),
				),
				'execute_callback'    => array( __CLASS__, 'execute_generate_recovery_draft' ),
				'permission_callback' => array( __CLASS__, 'can_manage_analytics' ),
				'meta'                => array(
					'annotations' => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
					'mcp'         => array( 'public' => true ),
				),
			)
		);

		// 12. Content & Page Performance Leaderboard.
		wp_register_ability(
			'sovrasense/get-content-performance',
			array(
				'label'               => __( 'Get Article, Page & Content Performance', 'sovrasense' ),
				'description'         => __( 'Ranks blog posts, static pages, or products by views, unique visitors, average dwell time, scroll depth, 75%+ read completion rate, word count, reading time, categories, and SEO focus keywords.', 'sovrasense' ),
				'category'            => 'sovrasense',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'days'      => array(
							'type'        => 'integer',
							'description' => 'Lookback window in days (7, 30, or 90). Defaults to 30.',
							'enum'        => array( 7, 30, 90 ),
							'default'     => 30,
						),
						'post_type' => array(
							'type'        => 'string',
							'description' => 'Optional content type filter: "post" (blog articles), "page", or "product". Omit to include all content types.',
							'enum'        => array( 'post', 'page', 'product' ),
						),
					),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'days'      => array( 'type' => 'integer' ),
						'post_type' => array( 'type' => 'string' ),
						'items'     => array( 'type' => 'array' ),
					),
				),
				'execute_callback'    => array( __CLASS__, 'execute_get_content_performance' ),
				'permission_callback' => array( __CLASS__, 'can_manage_analytics' ),
				'meta'                => array(
					'annotations' => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
					'mcp'         => array( 'public' => true ),
				),
			)
		);

		// 13. Single Article, Page, or Product Deep-Dive Inspector.
		wp_register_ability(
			'sovrasense/inspect-content-item',
			array(
				'label'               => __( 'Inspect Specific Article, Page, or Product', 'sovrasense' ),
				'description'         => __( 'Looks up a specific blog post, page, or WooCommerce product by post_id, url, or title/slug search query and returns its SEO focus keyword, categories, tags, word count, reading time, views, unique visitors, dwell time, scroll depth, and (if a product) sales/stock metrics.', 'sovrasense' ),
				'category'            => 'sovrasense',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'post_id' => array(
							'type'        => 'integer',
							'description' => 'Optional exact WordPress post or product ID.',
						),
						'url'     => array(
							'type'        => 'string',
							'description' => 'Optional full permalink or URL path of the article, page, or product.',
						),
						'query'   => array(
							'type'        => 'string',
							'description' => 'Optional partial title or slug to search for.',
						),
						'days'    => array(
							'type'        => 'integer',
							'description' => 'Lookback window in days for traffic and engagement metrics (7, 30, or 90). Defaults to 30.',
							'enum'        => array( 7, 30, 90 ),
							'default'     => 30,
						),
					),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'days'       => array( 'type' => 'integer' ),
						'content'    => array( 'type' => 'object' ),
						'engagement' => array( 'type' => 'object' ),
						'commerce'   => array( 'type' => 'object' ),
					),
				),
				'execute_callback'    => array( __CLASS__, 'execute_inspect_content_item' ),
				'permission_callback' => array( __CLASS__, 'can_manage_analytics' ),
				'meta'                => array(
					'annotations' => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
					'mcp'         => array( 'public' => true ),
				),
			)
		);
	}

	public static function can_manage_analytics() {
		return current_user_can( 'manage_options' );
	}

	private static function fetch_report( $days ) {
		$days = in_array( (int) $days, array( 7, 30, 90 ), true ) ? (int) $days : 7;

		$request = new WP_REST_Request( 'GET', '/sovrasense/v1/report' );
		$request->set_param( 'days', $days );

		$response = SovraSense_Admin_Dashboard::get_report_data( $request );
		$data     = $response->get_data();

		return is_array( $data ) ? $data : array();
	}

	public static function execute_get_overview( $input ) {
		$days = isset( $input['days'] ) ? (int) $input['days'] : 7;
		$data = self::fetch_report( $days );

		return array(
			'days'               => $days,
			'woocommerce_active' => sovrasense_is_woocommerce_active(),
			'kpis'               => isset( $data['kpis'] ) ? $data['kpis'] : array(),
			'funnel'             => isset( $data['funnel'] ) ? $data['funnel'] : array(),
			'traffic_sources'    => isset( $data['traffic_sources'] ) ? $data['traffic_sources'] : array(),
			'campaigns'          => isset( $data['campaigns'] ) ? $data['campaigns'] : array(),
			'devices'            => isset( $data['devices'] ) ? $data['devices'] : array(),
			'locations'          => isset( $data['locations'] ) ? $data['locations'] : array(),
			'web_vitals'         => isset( $data['web_vitals'] ) ? $data['web_vitals'] : array(),
			'engagement'         => isset( $data['engagement'] ) ? $data['engagement'] : array(),
			'custom_events'      => isset( $data['custom_events'] ) ? $data['custom_events'] : array(),
		);
	}

	public static function execute_get_product_performance( $input ) {
		if ( ! sovrasense_is_woocommerce_active() ) {
			return array(
				'woocommerce_active' => false,
				'message'            => 'WooCommerce is not active on this WordPress site. Product performance metrics require WooCommerce.',
				'products'           => array(),
			);
		}

		$days = isset( $input['days'] ) ? (int) $input['days'] : 30;
		$data = self::fetch_report( $days );

		return array(
			'woocommerce_active' => true,
			'days'               => $days,
			'products'           => isset( $data['top_products'] ) ? $data['top_products'] : array(),
		);
	}

	public static function execute_get_abandoned_carts( $input ) {
		if ( ! sovrasense_is_woocommerce_active() ) {
			return array(
				'woocommerce_active' => false,
				'message'            => 'WooCommerce is not active on this WordPress site. Abandoned cart tracking requires WooCommerce.',
				'abandonment_rate'   => 0,
				'abandoned_value'    => 0,
				'recent_carts'       => array(),
			);
		}

		$days = isset( $input['days'] ) ? (int) $input['days'] : 7;
		$data = self::fetch_report( $days );
		$kpis = isset( $data['kpis'] ) ? $data['kpis'] : array();

		return array(
			'woocommerce_active' => true,
			'days'               => $days,
			'abandonment_rate'   => isset( $kpis['abandonment_rate'] ) ? $kpis['abandonment_rate'] : 0,
			'abandoned_value'    => isset( $kpis['abandoned_value'] ) ? $kpis['abandoned_value'] : 0,
			'recent_carts'       => isset( $data['abandoned_carts'] ) ? $data['abandoned_carts'] : array(),
		);
	}

	public static function execute_get_search_insights( $input ) {
		$days = isset( $input['days'] ) ? (int) $input['days'] : 30;
		$data = self::fetch_report( $days );

		return array(
			'days'         => $days,
			'search_terms' => isset( $data['search_terms'] ) ? $data['search_terms'] : array(),
		);
	}

	public static function execute_create_custom_rule( $input ) {
		global $wpdb;

		$event_name   = isset( $input['event_name'] ) ? substr( sanitize_text_field( $input['event_name'] ), 0, 120 ) : '';
		$css_selector = isset( $input['css_selector'] ) ? substr( sanitize_text_field( $input['css_selector'] ), 0, 255 ) : '';
		$trigger_type = isset( $input['trigger_type'] ) ? sanitize_key( $input['trigger_type'] ) : 'click';
		$page_filter  = isset( $input['page_filter'] ) ? substr( sanitize_text_field( $input['page_filter'] ), 0, 255 ) : '';

		if ( '' === $event_name || '' === $css_selector ) {
			return new WP_Error( 'invalid_rule', __( 'Both event_name and css_selector are required.', 'sovrasense' ) );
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
			return new WP_Error( 'db_error', __( 'Failed to insert custom event rule.', 'sovrasense' ) );
		}

		return array(
			'status'  => 'created',
			'rule_id' => (int) $wpdb->insert_id,
		);
	}

	private static function compute_window_kpis( $start_dt, $end_dt ) {
		global $wpdb;

		$sessions_table = $wpdb->prefix . 'sovrasense_sessions';
		$events_table   = $wpdb->prefix . 'sovrasense_events';
		$carts_table    = $wpdb->prefix . 'sovrasense_carts';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$sessions = (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i WHERE created_at >= %s AND created_at < %s',
				$sessions_table,
				$start_dt,
				$end_dt
			)
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$pageviews = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i WHERE event_type = 'pageview' AND created_at >= %s AND created_at < %s",
				$events_table,
				$start_dt,
				$end_dt
			)
		);

		$revenue = 0.0;
		$orders  = 0;
		if ( function_exists( 'wc_get_orders' ) ) {
			$wc_orders = wc_get_orders(
				array(
					'status'       => array( 'wc-completed', 'wc-processing' ),
					'date_created' => $start_dt . '...' . $end_dt,
					'limit'        => -1,
				)
			);
			foreach ( $wc_orders as $order ) {
				if ( $order instanceof WC_Order ) {
					$revenue += max( 0.0, (float) $order->get_total() - (float) $order->get_total_refunded() );
					$orders++;
				}
			}
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$cart_rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT status, COUNT(*) AS cnt, SUM(cart_total) AS val
				 FROM %i
				 WHERE cart_total > 0 AND updated_at >= %s AND updated_at < %s
				 GROUP BY status',
				$carts_table,
				$start_dt,
				$end_dt
			),
			ARRAY_A
		);

		$abandoned_cnt = 0;
		$abandoned_val = 0.0;
		$total_carts   = 0;
		foreach ( $cart_rows as $r ) {
			$cnt          = (int) $r['cnt'];
			$total_carts += $cnt;
			if ( 'abandoned' === $r['status'] ) {
				$abandoned_cnt = $cnt;
				$abandoned_val = round( (float) $r['val'], 2 );
			}
		}

		$revenue = round( $revenue, 2 );

		return array(
			'revenue'          => $revenue,
			'orders'           => $orders,
			'avg_order_value'  => $orders > 0 ? round( $revenue / $orders, 2 ) : 0.0,
			'sessions'         => $sessions,
			'pageviews'        => $pageviews,
			'conversion_rate'  => $sessions > 0 ? round( ( $orders / $sessions ) * 100, 2 ) : 0.0,
			'abandonment_rate' => $total_carts > 0 ? round( ( $abandoned_cnt / $total_carts ) * 100, 1 ) : 0.0,
			'abandoned_value'  => $abandoned_val,
		);
	}

	public static function execute_compare_periods( $input ) {
		$days = isset( $input['days'] ) && in_array( (int) $input['days'], array( 7, 14, 30 ), true )
			? (int) $input['days']
			: 7;

		$now_ts     = strtotime( current_time( 'mysql' ) );
		$now_str    = gmdate( 'Y-m-d H:i:s', $now_ts );
		$curr_start = gmdate( 'Y-m-d 00:00:00', strtotime( "-{$days} days", $now_ts ) );
		$prev_start = gmdate( 'Y-m-d 00:00:00', strtotime( '-' . ( $days * 2 ) . ' days', $now_ts ) );

		$current  = self::compute_window_kpis( $curr_start, $now_str );
		$previous = self::compute_window_kpis( $prev_start, $curr_start );

		$deltas = array();
		foreach ( $current as $key => $curr_val ) {
			$prev_val = isset( $previous[ $key ] ) ? (float) $previous[ $key ] : 0.0;
			if ( $prev_val > 0 ) {
				$deltas[ $key ] = round( ( ( (float) $curr_val - $prev_val ) / $prev_val ) * 100, 1 );
			} else {
				$deltas[ $key ] = (float) $curr_val > 0 ? 100.0 : 0.0;
			}
		}

		return array(
			'window_days' => $days,
			'ranges'      => array(
				'current'  => $curr_start . ' to ' . $now_str,
				'previous' => $prev_start . ' to ' . $curr_start,
			),
			'current'     => $current,
			'previous'    => $previous,
			'deltas_pct'  => $deltas,
		);
	}

	public static function execute_detect_anomalies( $input ) {
		global $wpdb;

		$target_day = isset( $input['target_day'] ) && 'today' === $input['target_day'] ? 'today' : 'yesterday';
		$now_ts     = strtotime( current_time( 'mysql' ) );
		$eval_date  = 'today' === $target_day
			? gmdate( 'Y-m-d', $now_ts )
			: gmdate( 'Y-m-d', strtotime( '-1 day', $now_ts ) );

		$baseline_start = gmdate( 'Y-m-d 00:00:00', strtotime( $eval_date . ' -14 days' ) );
		$eval_start     = $eval_date . ' 00:00:00';
		$eval_end       = $eval_date . ' 23:59:59';

		$sessions_table = $wpdb->prefix . 'sovrasense_sessions';
		$events_table   = $wpdb->prefix . 'sovrasense_events';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$base_sessions = (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i WHERE created_at >= %s AND created_at < %s',
				$sessions_table,
				$baseline_start,
				$eval_start
			)
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$target_sessions = (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i WHERE created_at BETWEEN %s AND %s',
				$sessions_table,
				$eval_start,
				$eval_end
			)
		);

		$event_types = array( 'checkout_error', 'invalid_coupon', 'search' );
		$counts      = array();

		foreach ( $event_types as $etype ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$base_cnt = (int) $wpdb->get_var(
				$wpdb->prepare(
					'SELECT COUNT(*) FROM %i WHERE event_type = %s AND created_at >= %s AND created_at < %s',
					$events_table,
					$etype,
					$baseline_start,
					$eval_start
				)
			);
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$day_cnt = (int) $wpdb->get_var(
				$wpdb->prepare(
					'SELECT COUNT(*) FROM %i WHERE event_type = %s AND created_at BETWEEN %s AND %s',
					$events_table,
					$etype,
					$eval_start,
					$eval_end
				)
			);

			$counts[ $etype ] = array(
				'day_count'    => $day_cnt,
				'baseline_14d' => round( $base_cnt / 14, 2 ),
			);
		}

		$avg_sessions = round( $base_sessions / 14, 2 );
		$alerts       = array();

		if ( $avg_sessions >= 5 && $target_sessions < ( $avg_sessions * 0.6 ) ) {
			$alerts[] = sprintf( 'Traffic drop detected: %d sessions vs 14-day average of %.1f/day.', $target_sessions, $avg_sessions );
		}
		if ( $counts['checkout_error']['day_count'] >= 3 && $counts['checkout_error']['day_count'] > ( $counts['checkout_error']['baseline_14d'] * 1.5 ) ) {
			$alerts[] = sprintf( 'Checkout validation errors spiked to %d (14-day avg: %.1f/day).', $counts['checkout_error']['day_count'], $counts['checkout_error']['baseline_14d'] );
		}
		if ( $counts['invalid_coupon']['day_count'] >= 3 && $counts['invalid_coupon']['day_count'] > ( $counts['invalid_coupon']['baseline_14d'] * 1.5 ) ) {
			$alerts[] = sprintf( 'Failed coupon attempts spiked to %d (14-day avg: %.1f/day).', $counts['invalid_coupon']['day_count'], $counts['invalid_coupon']['baseline_14d'] );
		}

		return array(
			'evaluated_date' => $eval_date,
			'metrics'        => array(
				'sessions'       => array( 'day_count' => $target_sessions, 'baseline_14d' => $avg_sessions ),
				'checkout_error' => $counts['checkout_error'],
				'invalid_coupon' => $counts['invalid_coupon'],
				'search'         => $counts['search'],
			),
			'alerts'         => $alerts,
		);
	}

	public static function execute_get_product_leaks( $input ) {
		if ( ! sovrasense_is_woocommerce_active() ) {
			return array(
				'woocommerce_active' => false,
				'message'            => 'WooCommerce is not active on this WordPress site. Product leak diagnostics require WooCommerce.',
				'leaks'              => array(),
			);
		}

		$days = isset( $input['days'] ) ? (int) $input['days'] : 30;
		$data = self::fetch_report( $days );
		$all  = isset( $data['top_products'] ) && is_array( $data['top_products'] ) ? $data['top_products'] : array();

		$leaks = array();
		foreach ( $all as $p ) {
			$views       = isset( $p['views'] ) ? (int) $p['views'] : 0;
			$impressions = isset( $p['impressions'] ) ? (int) $p['impressions'] : 0;
			$sold        = isset( $p['units_sold'] ) ? (int) $p['units_sold'] : 0;
			$refunds     = isset( $p['refund_count'] ) ? (int) $p['refund_count'] : 0;
			$stock       = isset( $p['stock_status'] ) ? (string) $p['stock_status'] : 'instock';

			$reasons = array();
			if ( 'outofstock' === $stock && ( $views > 0 || $impressions > 0 ) ) {
				$reasons[] = 'Receiving traffic while Out of Stock';
			}
			if ( $views >= 3 && 0 === $sold ) {
				$reasons[] = 'High product views with 0 units sold';
			}
			if ( $impressions >= 10 && 0 === $views ) {
				$reasons[] = 'High storefront impressions with 0 product clicks (0% CTR)';
			}
			if ( $refunds > 0 && $sold > 0 && ( $refunds / ( $sold + $refunds ) ) >= 0.25 ) {
				$reasons[] = 'Elevated refund ratio (>=25%)';
			}

			if ( ! empty( $reasons ) ) {
				$p['leak_reasons'] = $reasons;
				$leaks[]           = $p;
			}
		}

		return array(
			'woocommerce_active' => true,
			'days'               => $days,
			'leaks'              => $leaks,
		);
	}

	public static function execute_get_session_journey( $input ) {
		global $wpdb;

		$sessions_table = $wpdb->prefix . 'sovrasense_sessions';
		$events_table   = $wpdb->prefix . 'sovrasense_events';
		$carts_table    = $wpdb->prefix . 'sovrasense_carts';

		$session_uuid = isset( $input['session_uuid'] ) ? sanitize_text_field( (string) $input['session_uuid'] ) : '';
		$email        = isset( $input['customer_email'] ) ? sanitize_email( (string) $input['customer_email'] ) : '';

		if ( '' === $session_uuid && '' !== $email ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$session_uuid = (string) $wpdb->get_var(
				$wpdb->prepare(
					'SELECT session_uuid FROM %i WHERE customer_email = %s ORDER BY updated_at DESC LIMIT 1',
					$carts_table,
					$email
				)
			);
		}

		if ( '' === $session_uuid ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$session_uuid = (string) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT session_uuid FROM %i WHERE status = 'abandoned' ORDER BY updated_at DESC LIMIT 1",
					$carts_table
				)
			);
		}

		if ( '' === $session_uuid ) {
			return new WP_Error( 'not_found', __( 'No matching session or abandoned cart found.', 'sovrasense' ) );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$session = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT session_uuid, user_id, device_type, browser, os, country, region, referrer_type, utm_source, utm_medium, utm_campaign, landing_page, created_at, updated_at
				 FROM %i
				 WHERE session_uuid = %s',
				$sessions_table,
				$session_uuid
			),
			ARRAY_A
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$cart = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT customer_email, cart_total, currency, cart_items, status, updated_at
				 FROM %i
				 WHERE session_uuid = %s',
				$carts_table,
				$session_uuid
			),
			ARRAY_A
		);
		if ( is_array( $cart ) && ! empty( $cart['cart_items'] ) ) {
			$cart['cart_items'] = json_decode( (string) $cart['cart_items'], true );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$events = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT event_type, event_name, object_id, page_url, payload, created_at
				 FROM %i
				 WHERE session_uuid = %s
				 ORDER BY id ASC
				 LIMIT 150',
				$events_table,
				$session_uuid
			),
			ARRAY_A
		);

		foreach ( $events as &$ev ) {
			$ev['payload'] = ! empty( $ev['payload'] ) ? json_decode( (string) $ev['payload'], true ) : array();
		}

		return array(
			'session'  => is_array( $session ) ? $session : array( 'session_uuid' => $session_uuid ),
			'cart'     => is_array( $cart ) ? $cart : array(),
			'timeline' => $events,
		);
	}

	public static function execute_manage_custom_rules( $input ) {
		global $wpdb;

		$operation    = isset( $input['operation'] ) ? sanitize_key( (string) $input['operation'] ) : 'list';
		$rule_id      = isset( $input['rule_id'] ) ? absint( $input['rule_id'] ) : 0;
		$rules_table  = $wpdb->prefix . 'sovrasense_rules';
		$events_table = $wpdb->prefix . 'sovrasense_events';

		if ( 'toggle' === $operation ) {
			if ( $rule_id <= 0 ) {
				return new WP_Error( 'missing_rule_id', __( 'A valid rule_id is required to toggle a rule.', 'sovrasense' ) );
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$current_state = $wpdb->get_var(
				$wpdb->prepare( 'SELECT is_active FROM %i WHERE id = %d', $rules_table, $rule_id )
			);

			if ( null === $current_state ) {
				return new WP_Error( 'not_found', __( 'Custom rule not found.', 'sovrasense' ) );
			}

			$new_state = 1 === (int) $current_state ? 0 : 1;

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update(
				$rules_table,
				array( 'is_active' => $new_state ),
				array( 'id' => $rule_id ),
				array( '%d' ),
				array( '%d' )
			);

			return array(
				'status'    => $new_state ? 'activated' : 'paused',
				'rule_id'   => $rule_id,
				'is_active' => $new_state,
			);
		}

		if ( 'delete' === $operation ) {
			if ( $rule_id <= 0 ) {
				return new WP_Error( 'missing_rule_id', __( 'A valid rule_id is required to delete a rule.', 'sovrasense' ) );
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$deleted = $wpdb->delete( $rules_table, array( 'id' => $rule_id ), array( '%d' ) );

			if ( ! $deleted ) {
				return new WP_Error( 'not_found', __( 'Custom rule not found or already deleted.', 'sovrasense' ) );
			}

			return array(
				'status'  => 'deleted',
				'rule_id' => $rule_id,
			);
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rules = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT r.id, r.event_name, r.trigger_type, r.css_selector, r.page_filter, r.is_active, r.created_at,
				        COUNT(e.id) AS total_hits
				 FROM %i r
				 LEFT JOIN %i e
				   ON e.event_type = 'custom' AND e.object_id = r.id
				 GROUP BY r.id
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

		return array(
			'status' => 'ok',
			'rules'  => $rules,
		);
	}

	public static function execute_generate_recovery_draft( $input ) {
		if ( ! sovrasense_is_woocommerce_active() ) {
			return new WP_Error( 'woocommerce_inactive', __( 'WooCommerce is not active on this site.', 'sovrasense' ) );
		}

		global $wpdb;

		$carts_table = $wpdb->prefix . 'sovrasense_carts';
		$cart_id     = isset( $input['cart_id'] ) ? absint( $input['cart_id'] ) : 0;
		$email       = isset( $input['customer_email'] ) ? sanitize_email( (string) $input['customer_email'] ) : '';
		$cart        = null;

		if ( $cart_id > 0 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$cart = $wpdb->get_row(
				$wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $carts_table, $cart_id ),
				ARRAY_A
			);
		} elseif ( '' !== $email ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$cart = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT * FROM %i
					 WHERE customer_email = %s AND status IN ('abandoned', 'active') AND cart_total > 0
					 ORDER BY updated_at DESC LIMIT 1",
					$carts_table,
					$email
				),
				ARRAY_A
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$cart = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT * FROM %i
					 WHERE status = 'abandoned' AND customer_email != '' AND cart_total > 0
					 ORDER BY cart_total DESC, updated_at DESC LIMIT 1",
					$carts_table
				),
				ARRAY_A
			);
		}

		if ( ! is_array( $cart ) ) {
			return new WP_Error( 'no_cart_found', __( 'No matching abandoned cart with a captured email was found.', 'sovrasense' ) );
		}

		$raw_items      = json_decode( (string) $cart['cart_items'], true );
		$enriched_items = array();
		$item_names     = array();

		if ( is_array( $raw_items ) ) {
			foreach ( $raw_items as $item ) {
				$pid     = isset( $item['product_id'] ) ? absint( $item['product_id'] ) : 0;
				$qty     = isset( $item['qty'] ) ? max( 1, absint( $item['qty'] ) ) : 1;
				$product = ( $pid > 0 && function_exists( 'wc_get_product' ) ) ? wc_get_product( $pid ) : false;

				$name         = $product ? $product->get_name() : ( ! empty( $item['name'] ) ? sanitize_text_field( (string) $item['name'] ) : 'Product #' . $pid );
				$price        = $product ? (float) $product->get_price() : 0.0;
				$stock_status = $product ? $product->get_stock_status() : 'unknown';
				$permalink    = $product ? $product->get_permalink() : home_url();

				$item_names[]     = $qty . 'x ' . $name;
				$enriched_items[] = array(
					'product_id'   => $pid,
					'name'         => $name,
					'qty'          => $qty,
					'unit_price'   => $price,
					'stock_status' => $stock_status,
					'product_url'  => $permalink,
				);
			}
		}

		$store_name   = get_bloginfo( 'name' );
		$recovery_url = function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : home_url( '/cart/' );
		$items_list   = ! empty( $item_names ) ? implode( ', ', $item_names ) : 'your selected items';

		return array(
			'cart'           => array(
				'cart_id'        => (int) $cart['id'],
				'session_uuid'   => $cart['session_uuid'],
				'customer_email' => $cart['customer_email'],
				'cart_total'     => (float) $cart['cart_total'],
				'currency'       => $cart['currency'],
				'status'         => $cart['status'],
				'updated_at'     => $cart['updated_at'],
			),
			'enriched_items' => $enriched_items,
			'recovery_url'   => $recovery_url,
			'draft_template' => array(
				'to'      => $cart['customer_email'],
				'subject' => sprintf( 'You left %s behind at %s', $items_list, $store_name ),
				'body'    => sprintf(
					"Hi there,\n\nWe noticed you left %s (Total: %s %s) in your cart at %s.\n\nYour items are still reserved for you—click below to complete your order whenever you're ready:\n%s\n\nReply to this email if you had any questions during checkout!\n\nBest,\n%s",
					$items_list,
					number_format( (float) $cart['cart_total'], 2 ),
					$cart['currency'],
					$store_name,
					$recovery_url,
					$store_name
				),
			),
		);
	}

	public static function execute_get_content_performance( $input ) {
		global $wpdb;

		$days = isset( $input['days'] ) && in_array( (int) $input['days'], array( 7, 30, 90 ), true )
			? (int) $input['days']
			: 30;

		$allowed_types = array( '', 'post', 'page', 'product' );
		$post_type     = isset( $input['post_type'] ) && in_array( (string) $input['post_type'], $allowed_types, true )
			? (string) $input['post_type']
			: '';

		$events_table   = $wpdb->prefix . 'sovrasense_events';
		$start_datetime = gmdate( 'Y-m-d 00:00:00', strtotime( current_time( 'mysql' ) . " -{$days} days" ) );

		$items = SovraSense_Admin_Dashboard::get_content_performance( $events_table, $start_datetime, $post_type );

		return array(
			'days'      => $days,
			'post_type' => $post_type,
			'items'     => $items,
		);
	}

	public static function execute_inspect_content_item( $input ) {
		global $wpdb;

		$days = isset( $input['days'] ) && in_array( (int) $input['days'], array( 7, 30, 90 ), true )
			? (int) $input['days']
			: 30;

		$post_id = isset( $input['post_id'] ) ? absint( $input['post_id'] ) : 0;
		$url     = isset( $input['url'] ) ? esc_url_raw( trim( (string) $input['url'] ) ) : '';
		$query   = isset( $input['query'] ) ? sanitize_text_field( trim( (string) $input['query'] ) ) : '';

		if ( $post_id <= 0 && '' !== $url ) {
			$full_url = 0 === strpos( $url, 'http' ) ? $url : home_url( '/' . ltrim( $url, '/' ) );
			$post_id  = (int) url_to_postid( $full_url );
		}

		if ( $post_id <= 0 && '' !== $query ) {
			$found = get_posts(
				array(
					's'              => $query,
					'post_type'      => array( 'post', 'page', 'product' ),
					'post_status'    => 'publish',
					'posts_per_page' => 1,
					'fields'         => 'ids',
				)
			);
			if ( ! empty( $found ) ) {
				$post_id = (int) $found[0];
			}
		}

		if ( $post_id <= 0 ) {
			return new WP_Error( 'not_found', __( 'No matching published article, page, or product was found.', 'sovrasense' ) );
		}

		$post = get_post( $post_id );
		if ( ! $post instanceof WP_Post ) {
			return new WP_Error( 'not_found', __( 'Target post record could not be loaded.', 'sovrasense' ) );
		}

		$meta           = SovraSense_Admin_Dashboard::extract_post_seo_metadata( $post_id );
		$events_table   = $wpdb->prefix . 'sovrasense_events';
		$start_datetime = gmdate( 'Y-m-d 00:00:00', strtotime( current_time( 'mysql' ) . " -{$days} days" ) );
		$permalink      = get_permalink( $post_id );
		$url_path       = wp_parse_url( (string) $permalink, PHP_URL_PATH );
		$like_path      = $url_path ? '%' . $wpdb->esc_like( untrailingslashit( $url_path ) ) . '%' : '';

		if ( '' !== $like_path ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$pv_stats = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT COUNT(*) AS views, COUNT(DISTINCT session_uuid) AS unique_visitors
					 FROM %i
					 WHERE event_type = 'pageview'
					   AND created_at >= %s
					   AND (object_id = %d OR page_url LIKE %s)",
					$events_table,
					$start_datetime,
					$post_id,
					$like_path
				),
				ARRAY_A
			);

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$eng_rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT payload
					 FROM %i
					 WHERE event_type = 'page_engagement'
					   AND created_at >= %s
					   AND (object_id = %d OR page_url LIKE %s)
					 LIMIT 2500",
					$events_table,
					$start_datetime,
					$post_id,
					$like_path
				),
				ARRAY_A
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$pv_stats = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT COUNT(*) AS views, COUNT(DISTINCT session_uuid) AS unique_visitors
					 FROM %i
					 WHERE event_type = 'pageview'
					   AND created_at >= %s
					   AND object_id = %d",
					$events_table,
					$start_datetime,
					$post_id
				),
				ARRAY_A
			);

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$eng_rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT payload
					 FROM %i
					 WHERE event_type = 'page_engagement'
					   AND created_at >= %s
					   AND object_id = %d
					 LIMIT 2500",
					$events_table,
					$start_datetime,
					$post_id
				),
				ARRAY_A
			);
		}

		$samples      = 0;
		$sum_seconds  = 0;
		$sum_scroll   = 0;
		$engaged_cnt  = 0;
		$completed_75 = 0;

		foreach ( $eng_rows as $r ) {
			$p = json_decode( (string) $r['payload'], true );
			if ( ! is_array( $p ) ) {
				continue;
			}
			$samples++;
			$sec    = isset( $p['active_seconds'] ) ? (int) $p['active_seconds'] : 0;
			$scroll = isset( $p['max_scroll_pct'] ) ? (int) $p['max_scroll_pct'] : 0;

			$sum_seconds += $sec;
			$sum_scroll  += $scroll;
			if ( ! empty( $p['is_engaged'] ) ) {
				$engaged_cnt++;
			}
			if ( $scroll >= 75 ) {
				$completed_75++;
			}
		}

		$commerce = array( 'is_product' => false );
		if ( 'product' === $post->post_type && function_exists( 'wc_get_product' ) ) {
			$product = wc_get_product( $post_id );
			if ( $product instanceof WC_Product ) {
				$commerce = array(
					'is_product'   => true,
					'price'        => (float) $product->get_price(),
					'stock_status' => $product->get_stock_status(),
					'stock_qty'    => $product->managing_stock() ? (int) $product->get_stock_quantity() : null,
					'total_sales'  => (int) $product->get_total_sales(),
				);
			}
		}

		return array(
			'days'       => $days,
			'content'    => array_merge(
				array(
					'post_id'     => $post_id,
					'author_name' => get_the_author_meta( 'display_name', $post->post_author ),
				),
				$meta
			),
			'engagement' => array(
				'views'              => isset( $pv_stats['views'] ) ? (int) $pv_stats['views'] : 0,
				'unique_visitors'    => isset( $pv_stats['unique_visitors'] ) ? (int) $pv_stats['unique_visitors'] : 0,
				'engagement_samples' => $samples,
				'avg_dwell_sec'      => $samples > 0 ? round( $sum_seconds / $samples, 1 ) : 0,
				'avg_scroll_pct'     => $samples > 0 ? round( $sum_scroll / $samples, 1 ) : 0,
				'engaged_rate'       => $samples > 0 ? round( ( $engaged_cnt / $samples ) * 100, 1 ) : 0,
				'read_75_pct_rate'   => $samples > 0 ? round( ( $completed_75 / $samples ) * 100, 1 ) : 0,
			),
			'commerce'   => $commerce,
		);
	}
}