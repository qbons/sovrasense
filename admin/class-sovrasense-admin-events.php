<?php
/**
 * WP Admin Menu, Custom Event Creator UI, AI/MCP Connection Screen & Data Management.
 *
 * @package SovraSense
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SovraSense_Admin_Events {

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menus' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_admin_assets' ) );

		// Custom Event Rules CRUD.
		add_action( 'admin_post_sovrasense_save_custom_rule', array( __CLASS__, 'handle_save_rule' ) );
		add_action( 'admin_post_sovrasense_toggle_custom_rule', array( __CLASS__, 'handle_toggle_rule' ) );
		add_action( 'admin_post_sovrasense_delete_custom_rule', array( __CLASS__, 'handle_delete_rule' ) );

		// Data Purge & n8n Webhook Settings.
		add_action( 'admin_post_sovrasense_purge_all_data', array( __CLASS__, 'handle_purge_all_data' ) );
		add_action( 'admin_post_sovrasense_save_webhook_settings', array( __CLASS__, 'handle_save_webhook_settings' ) );

		// Authenticated REST endpoint used by the Storefront Visual Element Picker.
		add_action( 'rest_api_init', array( __CLASS__, 'register_rule_route' ) );
	}

	/**
	 * Return the base64-encoded 20x20 monochrome SVG icon for the WP Admin sidebar.
	 *
	 * @return string
	 */
	private static function get_menu_icon_svg() {
		return 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjAgMCAyMCAyMCIgd2lkdGg9IjIwIiBoZWlnaHQ9IjIwIj48cGF0aCBmaWxsPSJibGFjayIgZD0iTTE1LjQgNC40QzE0LjMgMy4wIDEyLjggMi4yIDExLjAgMi4ySDguMkM1LjIgMi4yIDMuMCA0LjQgMy4wIDcuNFY4LjZMOC4wIDEzLjZIMTEuMkwxMi41IDEyLjNMMTEuMiAxMS4wSDkuMEw1LjYgNy42VjcuNEM1LjYgNS45IDYuNyA0LjggOC4yIDQuOEgxMS4wQzEyLjAgNC44IDEyLjkgNS4zIDEzLjUgNi4xTDE1LjQgNC40WiIvPjxwYXRoIGZpbGw9ImJsYWNrIiBkPSJNNC42IDE1LjZDNS43IDE3LjAgNy4yIDE3LjggOS4wIDE3LjhIMTEuOEMxNC44IDE3LjggMTcuMCAxNS42IDE3LjAgMTIuNlYxMS40TDEyLjAgNi40SDguOEw3LjUgNy43TDguOCA5LjBIMTEuMEwxNC40IDEyLjRWMTIuNkMxNC40IDE0LjEgMTMuMyAxNS4yIDExLjggMTUuMkg5LjBDOC4wIDE1LjIgNy4xIDE0LjcgNi41IDEzLjlMNC42IDE1LjZaIi8+PC9zdmc+';
	}

	public static function register_menus() {
		add_menu_page(
			__( 'SovraSense', 'sovrasense' ),
			__( 'SovraSense', 'sovrasense' ),
			'manage_options',
			'sovrasense',
			array( 'SovraSense_Admin_Dashboard', 'render_dashboard_page' ),
			self::get_menu_icon_svg(),
			56
		);

		add_submenu_page(
			'sovrasense',
			__( 'Dashboard', 'sovrasense' ),
			__( 'Dashboard', 'sovrasense' ),
			'manage_options',
			'sovrasense',
			array( 'SovraSense_Admin_Dashboard', 'render_dashboard_page' )
		);

		add_submenu_page(
			'sovrasense',
			__( 'Custom Events', 'sovrasense' ),
			__( 'Custom Events', 'sovrasense' ),
			'manage_options',
			'sovrasense-custom-events',
			array( __CLASS__, 'render_custom_events_page' )
		);

		add_submenu_page(
			'sovrasense',
			__( 'AI & MCP Connection', 'sovrasense' ),
			__( 'AI & MCP Connection', 'sovrasense' ),
			'manage_options',
			'sovrasense-connection',
			array( __CLASS__, 'render_connection_page' )
		);

		add_submenu_page(
			'sovrasense',
			__( 'Data & Webhooks', 'sovrasense' ),
			__( 'Data & Webhooks', 'sovrasense' ),
			'manage_options',
			'sovrasense-data',
			array( __CLASS__, 'render_data_management_page' )
		);

		add_submenu_page(
			'sovrasense',
			__( 'Privacy & Consent', 'sovrasense' ),
			__( 'Privacy & Consent', 'sovrasense' ),
			'manage_options',
			'sovrasense-privacy',
			array( __CLASS__, 'render_privacy_page' )
		);
	}

	public static function enqueue_admin_assets( $hook ) {
		if ( false === strpos( $hook, 'sovrasense' ) ) {
			return;
		}

		wp_enqueue_style(
			'sovrasense-admin',
			SOVRASENSE_URL . 'assets/css/sovrasense-admin.css',
			array(),
			SOVRASENSE_VERSION
		);
	}

	public static function register_rule_route() {
		register_rest_route(
			'sovrasense/v1',
			'/rules',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'rest_create_rule' ),
				'permission_callback' => function () {
					return current_user_can( 'manage_options' );
				},
			)
		);
	}

	public static function rest_create_rule( WP_REST_Request $request ) {
		global $wpdb;

		$params       = $request->get_json_params();
		$event_name   = isset( $params['event_name'] ) ? substr( sanitize_text_field( $params['event_name'] ), 0, 120 ) : '';
		$trigger_type = isset( $params['trigger_type'] ) ? sanitize_key( $params['trigger_type'] ) : 'click';
		$css_selector = isset( $params['css_selector'] ) ? substr( sanitize_text_field( $params['css_selector'] ), 0, 255 ) : '';
		$page_filter  = isset( $params['page_filter'] ) ? substr( sanitize_text_field( $params['page_filter'] ), 0, 255 ) : '';

		if ( '' === $event_name || '' === $css_selector ) {
			return new WP_REST_Response( array( 'message' => 'Event Name and CSS Selector are required.' ), 400 );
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
			return new WP_REST_Response( array( 'message' => 'Database error while saving rule.' ), 500 );
		}

		return new WP_REST_Response(
			array(
				'status' => 'ok',
				'id'     => (int) $wpdb->insert_id,
			),
			201
		);
	}

	public static function handle_save_rule() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized request.', 'sovrasense' ) );
		}

		check_admin_referer( 'sovrasense_save_custom_rule_nonce' );

		global $wpdb;
		$rules_table = $wpdb->prefix . 'sovrasense_rules';

		$event_name   = isset( $_POST['event_name'] ) ? substr( sanitize_text_field( wp_unslash( $_POST['event_name'] ) ), 0, 120 ) : '';
		$trigger_type = isset( $_POST['trigger_type'] ) ? sanitize_key( wp_unslash( $_POST['trigger_type'] ) ) : 'click';
		$css_selector = isset( $_POST['css_selector'] ) ? substr( sanitize_text_field( wp_unslash( $_POST['css_selector'] ) ), 0, 255 ) : '';
		$page_filter  = isset( $_POST['page_filter'] ) ? substr( sanitize_text_field( wp_unslash( $_POST['page_filter'] ) ), 0, 255 ) : '';

		if ( ! in_array( $trigger_type, array( 'click', 'submit', 'change' ), true ) ) {
			$trigger_type = 'click';
		}

		if ( '' !== $event_name && '' !== $css_selector ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$wpdb->insert(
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
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'       => 'sovrasense-custom-events',
					'sovrasense_message' => 'saved',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	public static function handle_toggle_rule() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized request.', 'sovrasense' ) );
		}

		$rule_id = isset( $_GET['rule_id'] ) ? absint( $_GET['rule_id'] ) : 0;
		check_admin_referer( 'sovrasense_toggle_rule_' . $rule_id );

		if ( $rule_id > 0 ) {
			global $wpdb;
			$rules_table = $wpdb->prefix . 'sovrasense_rules';

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->query(
				$wpdb->prepare(
					'UPDATE %i SET is_active = IF(is_active = 1, 0, 1) WHERE id = %d',
					$rules_table,
					$rule_id
				)
			);
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'       => 'sovrasense-custom-events',
					'sovrasense_message' => 'updated',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	public static function handle_delete_rule() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized request.', 'sovrasense' ) );
		}

		$rule_id = isset( $_GET['rule_id'] ) ? absint( $_GET['rule_id'] ) : 0;
		check_admin_referer( 'sovrasense_delete_rule_' . $rule_id );

		if ( $rule_id > 0 ) {
			global $wpdb;
			$rules_table = $wpdb->prefix . 'sovrasense_rules';

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->delete( $rules_table, array( 'id' => $rule_id ), array( '%d' ) );
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'       => 'sovrasense-custom-events',
					'sovrasense_message' => 'deleted',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Render the Custom Event Creator & Rules Management screen.
	 */
	public static function render_custom_events_page() {
		global $wpdb;

		$rules_table  = $wpdb->prefix . 'sovrasense_rules';
		$events_table = $wpdb->prefix . 'sovrasense_events';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rules = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT r.*,
				        (SELECT COUNT(*) FROM %i e WHERE e.event_type = 'custom' AND e.object_id = r.id) AS trigger_count
				 FROM %i r
				 ORDER BY r.id DESC",
				$events_table,
				$rules_table
			)
		);

		$picker_url = add_query_arg( 'sovrasense_picker', '1', home_url( '/' ) );
		$notice     = isset( $_GET['sovrasense_message'] ) ? sanitize_key( wp_unslash( $_GET['sovrasense_message'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		?>
		<div class="wrap ss-admin-wrap">
			<div class="ss-hero-banner">
				<div class="ss-hero-left">
					<h1><?php esc_html_e( 'Custom Event Creator', 'sovrasense' ); ?></h1>
					<p class="ss-hero-sub"><?php esc_html_e( 'Click any storefront button, link, or form visually—or enter a CSS selector manually—to track interactions without code.', 'sovrasense' ); ?></p>
				</div>
				<div class="ss-controls">
					<a href="<?php echo esc_url( $picker_url ); ?>" target="_blank" rel="noopener" class="button button-primary ss-btn-primary">
						<span class="dashicons dashicons-location" style="position: relative;top: -3px;"></span>
						<?php esc_html_e( 'Launch Visual Element Picker', 'sovrasense' ); ?>
					</a>
				</div>
			</div>

			<?php if ( 'saved' === $notice ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Custom event rule created and active on your storefront.', 'sovrasense' ); ?></p></div>
			<?php elseif ( 'updated' === $notice ) : ?>
				<div class="notice notice-info is-dismissible"><p><?php esc_html_e( 'Custom event rule status updated.', 'sovrasense' ); ?></p></div>
			<?php elseif ( 'deleted' === $notice ) : ?>
				<div class="notice notice-warning is-dismissible"><p><?php esc_html_e( 'Custom event rule deleted.', 'sovrasense' ); ?></p></div>
			<?php endif; ?>

			<div class="ss-dash-grid-2">
				<div class="ss-card">
					<div class="ss-card-head"><h2><?php esc_html_e( 'Add Event Rule Manually', 'sovrasense' ); ?></h2></div>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="sovrasense_save_custom_rule" />
						<?php wp_nonce_field( 'sovrasense_save_custom_rule_nonce' ); ?>

						<table class="form-table" role="presentation">
							<tr>
								<th scope="row"><label for="sovrasense_event_name"><?php esc_html_e( 'Event Name', 'sovrasense' ); ?></label></th>
								<td><input name="event_name" type="text" id="sovrasense_event_name" class="regular-text" placeholder="e.g., Hero CTA Click" required /></td>
							</tr>
							<tr>
								<th scope="row"><label for="sovrasense_trigger_type"><?php esc_html_e( 'Interaction Trigger', 'sovrasense' ); ?></label></th>
								<td>
									<select name="trigger_type" id="sovrasense_trigger_type">
										<option value="click"><?php esc_html_e( 'Click (button, link, banner)', 'sovrasense' ); ?></option>
										<option value="submit"><?php esc_html_e( 'Form Submit', 'sovrasense' ); ?></option>
										<option value="change"><?php esc_html_e( 'Input / Dropdown Change', 'sovrasense' ); ?></option>
									</select>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="sovrasense_css_selector"><?php esc_html_e( 'CSS Selector', 'sovrasense' ); ?></label></th>
								<td>
									<input name="css_selector" type="text" id="sovrasense_css_selector" class="regular-text code" placeholder="e.g., .hero-banner .wp-block-button__link" required />
									<p class="description"><?php esc_html_e( 'Tip: Use the Visual Element Picker button above to click an element and generate this automatically.', 'sovrasense' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="sovrasense_page_filter"><?php esc_html_e( 'Page URL Filter (Optional)', 'sovrasense' ); ?></label></th>
								<td><input name="page_filter" type="text" id="sovrasense_page_filter" class="regular-text" placeholder="Leave blank for all pages, or enter e.g. /shop" /></td>
							</tr>
						</table>

						<?php submit_button( __( 'Save Event Rule', 'sovrasense' ) ); ?>
					</form>
				</div>

				<div class="ss-card">
					<div class="ss-card-head"><h2><?php esc_html_e( 'Configured Tracking Rules', 'sovrasense' ); ?></h2></div>
					<?php if ( empty( $rules ) ) : ?>
						<p class="description"><?php esc_html_e( 'No custom event rules yet. Create one on the left or launch the Visual Element Picker.', 'sovrasense' ); ?></p>
					<?php else : ?>
						<table class="wp-list-table widefat fixed striped ss-table">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Event Name', 'sovrasense' ); ?></th>
									<th><?php esc_html_e( 'Trigger', 'sovrasense' ); ?></th>
									<th><?php esc_html_e( 'CSS Selector', 'sovrasense' ); ?></th>
									<th style="width:65px;"><?php esc_html_e( 'Hits', 'sovrasense' ); ?></th>
									<th style="width:80px;"><?php esc_html_e( 'Status', 'sovrasense' ); ?></th>
									<th style="width:110px;"><?php esc_html_e( 'Actions', 'sovrasense' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $rules as $rule ) : ?>
									<?php
									$toggle_url = wp_nonce_url(
										admin_url( 'admin-post.php?action=sovrasense_toggle_custom_rule&rule_id=' . absint( $rule->id ) ),
										'sovrasense_toggle_rule_' . absint( $rule->id )
									);
									$delete_url = wp_nonce_url(
										admin_url( 'admin-post.php?action=sovrasense_delete_custom_rule&rule_id=' . absint( $rule->id ) ),
										'sovrasense_delete_rule_' . absint( $rule->id )
									);
									?>
									<tr>
										<td>
											<strong><?php echo esc_html( $rule->event_name ); ?></strong>
											<?php if ( ! empty( $rule->page_filter ) ) : ?>
												<br><small class="description"><?php echo esc_html( 'Page: ' . $rule->page_filter ); ?></small>
											<?php endif; ?>
										</td>
										<td><code><?php echo esc_html( $rule->trigger_type ); ?></code></td>
										<td><code><?php echo esc_html( $rule->css_selector ); ?></code></td>
										<td><strong><?php echo esc_html( number_format_i18n( (int) $rule->trigger_count ) ); ?></strong></td>
										<td>
											<?php if ( 1 === (int) $rule->is_active ) : ?>
												<span class="ss-badge ss-badge-active"><?php esc_html_e( 'Active', 'sovrasense' ); ?></span>
											<?php else : ?>
												<span class="ss-badge ss-badge-paused"><?php esc_html_e( 'Paused', 'sovrasense' ); ?></span>
											<?php endif; ?>
										</td>
										<td>
											<a href="<?php echo esc_url( $toggle_url ); ?>"><?php echo 1 === (int) $rule->is_active ? esc_html__( 'Pause', 'sovrasense' ) : esc_html__( 'Enable', 'sovrasense' ); ?></a> |
											<a href="<?php echo esc_url( $delete_url ); ?>" class="submitdelete" onclick="return confirm('Delete this event rule?');"><?php esc_html_e( 'Delete', 'sovrasense' ); ?></a>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					<?php endif; ?>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Render the AI & MCP Connection Screen (Supports both SynergizeFlow Auto-Provisioning & Standalone Setup).
	 */
	public static function render_connection_page() {
		$status = SovraSense_Mcp_Connector::get_status();
		$creds  = get_option( 'sovrasense_mcp_credentials', array() );
		$notice = isset( $_GET['sovrasense_message'] ) ? sanitize_key( wp_unslash( $_GET['sovrasense_message'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$err    = get_transient( 'sovrasense_last_mcp_error' );

		$claude_json = wp_json_encode(
			array(
				'mcpServers' => array(
					'sovrasense' => array(
						'url'     => $status['endpoint_url'],
						'headers' => array(
							'Authorization' => 'Basic ' . ( ! empty( $creds['basic_auth'] ) ? $creds['basic_auth'] : '<GENERATE_CREDENTIALS_FIRST>' ),
						),
					),
				),
			),
			JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
		);
		?>
		<div class="wrap ss-admin-wrap">
			<div class="ss-hero-banner">
				<div class="ss-hero-left">
					<h1><?php esc_html_e( 'AI & MCP Server Connection', 'sovrasense' ); ?></h1>
					<p class="ss-hero-sub"><?php esc_html_e( 'Connect SovraSense to SynergizeFlow SaaS, Claude, or n8n via the WordPress MCP Adapter.', 'sovrasense' ); ?></p>
				</div>
			</div>

			<?php if ( 'creds_generated' === $notice ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'New WordPress Application Password credentials generated for MCP connections.', 'sovrasense' ); ?></p></div>
			<?php elseif ( 'creds_error' === $notice ) : ?>
				<div class="notice notice-error is-dismissible"><p><?php echo esc_html( $err ? $err : __( 'An error occurred while generating MCP credentials.', 'sovrasense' ) ); ?></p></div>
			<?php endif; ?>

			<div class="ss-dash-grid-2">
				<!-- Left Card: Environment & MCP Adapter Readiness -->
				<div class="ss-card">
					<div class="ss-card-head"><h2><?php esc_html_e( '1. Environment & MCP Adapter Status', 'sovrasense' ); ?></h2></div>
					<table class="wp-list-table widefat fixed striped ss-table">
						<tbody>
							<tr>
								<td><strong><?php esc_html_e( 'Connection Mode', 'sovrasense' ); ?></strong></td>
								<td>
									<?php if ( 'synergizeflow' === $status['connection_mode'] ) : ?>
										<span class="ss-badge ss-badge-active"><?php esc_html_e( 'Connected via SynergizeFlow SaaS', 'sovrasense' ); ?></span>
									<?php else : ?>
										<span class="ss-badge ss-badge-paused"><?php esc_html_e( 'Standalone WordPress Install', 'sovrasense' ); ?></span>
									<?php endif; ?>
								</td>
							</tr>
							<tr>
								<td><strong><?php esc_html_e( 'WordPress Abilities API', 'sovrasense' ); ?></strong></td>
								<td>
									<?php if ( $status['abilities_api_ready'] ) : ?>
										<span class="ss-badge ss-badge-active"><?php esc_html_e( 'Available (13 Abilities Registered)', 'sovrasense' ); ?></span>
									<?php else : ?>
										<span class="ss-badge ss-badge-paused"><?php esc_html_e( 'Requires WordPress 6.9+ or Abilities API', 'sovrasense' ); ?></span>
									<?php endif; ?>
								</td>
							</tr>
							<tr>
								<td><strong><?php esc_html_e( 'WordPress MCP Adapter Plugin', 'sovrasense' ); ?></strong></td>
								<td>
									<?php if ( $status['mcp_adapter_active'] ) : ?>
										<span class="ss-badge ss-badge-active"><?php esc_html_e( 'Installed & Active', 'sovrasense' ); ?></span>
									<?php else : ?>
										<span class="ss-badge ss-badge-paused"><?php esc_html_e( 'Not Active', 'sovrasense' ); ?></span>
									<?php endif; ?>
								</td>
							</tr>
							<tr>
								<td><strong><?php esc_html_e( 'WooCommerce Module', 'sovrasense' ); ?></strong></td>
								<td>
									<?php if ( $status['woocommerce_active'] ) : ?>
										<span class="ss-badge ss-badge-active"><?php esc_html_e( 'Active (Full eCommerce + Content)', 'sovrasense' ); ?></span>
									<?php else : ?>
										<span class="ss-badge ss-badge-paused"><?php esc_html_e( 'Inactive (Content & Telemetry Only)', 'sovrasense' ); ?></span>
									<?php endif; ?>
								</td>
							</tr>
						</tbody>
					</table>

					<?php if ( ! $status['mcp_adapter_active'] ) : ?>
						<div style="margin-top: 16px;">
							<?php if ( $status['mcp_adapter_installed'] ) : ?>
								<a href="<?php echo esc_url( admin_url( 'plugins.php' ) ); ?>" class="button button-primary ss-btn-primary">
									<?php esc_html_e( 'Activate MCP Adapter in Plugins', 'sovrasense' ); ?>
								</a>
								<p class="description" style="margin-top: 8px;"><?php esc_html_e( 'The WordPress MCP Adapter plugin is installed but inactive. Activate it from your WordPress Plugins screen to expose MCP endpoints.', 'sovrasense' ); ?></p>
							<?php else : ?>
								<a href="<?php echo esc_url( admin_url( 'plugin-install.php?s=mcp-adapter&tab=search&type=term' ) ); ?>" class="button button-primary ss-btn-primary">
									<?php esc_html_e( 'Find MCP Adapter in Plugins Directory', 'sovrasense' ); ?>
								</a>
								<p class="description" style="margin-top: 8px;"><?php esc_html_e( 'Install and activate the official WordPress MCP Adapter plugin from Plugins -> Add New to expose SovraSense abilities over MCP.', 'sovrasense' ); ?></p>
							<?php endif; ?>
						</div>
					<?php endif; ?>
				</div>

				<!-- Right Card: Credentials & Client Config -->
				<div class="ss-card">
					<div class="ss-card-head"><h2><?php esc_html_e( '2. MCP Endpoint & Authentication', 'sovrasense' ); ?></h2></div>
					<p class="description"><?php esc_html_e( 'Generate a WordPress Application Password below to connect SovraSense to Claude, n8n, SynergizeFlow, or any compatible MCP client.', 'sovrasense' ); ?></p>

					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><?php esc_html_e( 'MCP Server URL', 'sovrasense' ); ?></th>
							<td><input type="text" readonly class="large-text code" value="<?php echo esc_attr( $status['endpoint_url'] ); ?>" onclick="this.select();" /></td>
						</tr>
						<?php if ( ! empty( $creds['basic_auth'] ) ) : ?>
							<tr>
								<th scope="row"><?php esc_html_e( 'Bound Admin User', 'sovrasense' ); ?></th>
								<td><code><?php echo esc_html( $creds['username'] ); ?></code> <small class="description">(<?php echo esc_html( $creds['created_at'] ); ?>)</small></td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Authorization Header', 'sovrasense' ); ?></th>
								<td><input type="text" readonly class="large-text code" value="<?php echo esc_attr( 'Basic ' . $creds['basic_auth'] ); ?>" onclick="this.select();" /></td>
							</tr>
						<?php endif; ?>
					</table>

					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-bottom: 16px;">
						<input type="hidden" name="action" value="sovrasense_generate_credentials" />
						<?php wp_nonce_field( 'sovrasense_generate_creds_nonce' ); ?>
						<button type="submit" class="button button-primary ss-btn-primary">
							<?php echo ! empty( $creds['basic_auth'] ) ? esc_html__( 'Regenerate MCP Credentials', 'sovrasense' ) : esc_html__( 'Generate MCP Credentials', 'sovrasense' ); ?>
						</button>
					</form>

					<label style="display:block;font-weight:600;margin-bottom:6px;"><?php esc_html_e( 'Claude / MCP Client JSON Snippet', 'sovrasense' ); ?></label>
					<textarea readonly rows="10" class="large-text code" onclick="this.select();"><?php echo esc_textarea( $claude_json ); ?></textarea>
				</div>

				<?php SovraSense_Promo::render_contextual_card( 'mcp_page' ); ?>
			</div>
		</div>
		<?php
	}

	public static function handle_purge_all_data() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized request.', 'sovrasense' ) );
		}

		check_admin_referer( 'sovrasense_purge_all_data_nonce' );

		$include_rules = ! empty( $_POST['include_rules'] );
		SovraSense_Maintenance::purge_all_data( $include_rules );

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'       => 'sovrasense-data',
					'sovrasense_message' => $include_rules ? 'purged_all' : 'purged_telemetry',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	public static function render_data_management_page() {
		global $wpdb;

		$sessions_table = $wpdb->prefix . 'sovrasense_sessions';
		$events_table   = $wpdb->prefix . 'sovrasense_events';
		$carts_table    = $wpdb->prefix . 'sovrasense_carts';
		$rules_table    = $wpdb->prefix . 'sovrasense_rules';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$sessions_count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $sessions_table ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$events_count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $events_table ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$carts_count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $carts_table ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rules_count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $rules_table ) );

		$counts = array(
			'sessions' => $sessions_count,
			'events'   => $events_count,
			'carts'    => $carts_count,
			'rules'    => $rules_count,
		);

		$notice = isset( $_GET['sovrasense_message'] ) ? sanitize_key( wp_unslash( $_GET['sovrasense_message'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		?>
		<div class="wrap ss-admin-wrap">
			<div class="ss-hero-banner">
				<div class="ss-hero-left">
					<h1><?php esc_html_e( 'Data Management & Webhooks', 'sovrasense' ); ?></h1>
					<p class="ss-hero-sub"><?php esc_html_e( 'Inspect stored table row counts, configure outgoing n8n abandonment webhooks, or reset recorded analytics.', 'sovrasense' ); ?></p>
				</div>
			</div>

			<?php if ( 'purged_telemetry' === $notice ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'All recorded sessions, events, and cart logs have been permanently removed. Your Custom Event Rules were preserved.', 'sovrasense' ); ?></p></div>
			<?php elseif ( 'purged_all' === $notice ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Factory reset complete: all analytics data and custom event rules have been permanently removed.', 'sovrasense' ); ?></p></div>
			<?php elseif ( 'webhook_saved' === $notice ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Cart abandonment webhook settings saved.', 'sovrasense' ); ?></p></div>
			<?php elseif ( 'webhook_tested' === $notice ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Webhook settings saved and a sample test payload was dispatched.', 'sovrasense' ); ?></p></div>
			<?php endif; ?>

			<div class="ss-dash-grid-2">
				<div class="ss-card">
					<div class="ss-card-head"><h2><?php esc_html_e( 'Current Database Records', 'sovrasense' ); ?></h2></div>
					<table class="wp-list-table widefat fixed striped ss-table">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Table', 'sovrasense' ); ?></th>
								<th><?php esc_html_e( 'Contents', 'sovrasense' ); ?></th>
								<th style="width:110px;"><?php esc_html_e( 'Row Count', 'sovrasense' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<tr>
								<td><code><?php echo esc_html( $sessions_table ); ?></code></td>
								<td><?php esc_html_e( 'Visitor sessions, devices, geo & UTMs', 'sovrasense' ); ?></td>
								<td><strong><?php echo esc_html( number_format_i18n( $counts['sessions'] ) ); ?></strong></td>
							</tr>
							<tr>
								<td><code><?php echo esc_html( $events_table ); ?></code></td>
								<td><?php esc_html_e( 'Pageviews, funnel steps, searches, Web Vitals & custom hits', 'sovrasense' ); ?></td>
								<td><strong><?php echo esc_html( number_format_i18n( $counts['events'] ) ); ?></strong></td>
							</tr>
							<tr>
								<td><code><?php echo esc_html( $carts_table ); ?></code></td>
								<td><?php esc_html_e( 'Active, abandoned & converted shopping carts', 'sovrasense' ); ?></td>
								<td><strong><?php echo esc_html( number_format_i18n( $counts['carts'] ) ); ?></strong></td>
							</tr>
							<tr>
								<td><code><?php echo esc_html( $rules_table ); ?></code></td>
								<td><?php esc_html_e( 'Configured Custom Event Creator rules', 'sovrasense' ); ?></td>
								<td><strong><?php echo esc_html( number_format_i18n( $counts['rules'] ) ); ?></strong></td>
							</tr>
						</tbody>
					</table>
				</div>

				<div class="ss-card" style="border-top: 3px solid #dc2626;">
					<div class="ss-card-head"><h2 style="color: #dc2626;"><?php esc_html_e( 'Danger Zone — Remove All Data', 'sovrasense' ); ?></h2></div>
					<p><?php esc_html_e( 'Permanently deletes all recorded sessions, pageviews, product impressions, funnel events, search logs, Web Vitals, and abandoned cart records from your database. This cannot be undone.', 'sovrasense' ); ?></p>

					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('Are you sure you want to permanently delete all recorded analytics data? This cannot be undone.');">
						<input type="hidden" name="action" value="sovrasense_purge_all_data" />
						<?php wp_nonce_field( 'sovrasense_purge_all_data_nonce' ); ?>

						<p style="margin: 16px 0;">
							<label>
								<input type="checkbox" name="include_rules" value="1" />
								<strong><?php esc_html_e( 'Also delete all configured Custom Event Rules (Full Factory Reset)', 'sovrasense' ); ?></strong>
							</label>
						</p>

						<button type="submit" class="button" style="background: #dc2626; border-color: #dc2626; color: #fff; font-weight: 600;">
							<?php esc_html_e( 'Remove All Analytics Data Permanently', 'sovrasense' ); ?>
						</button>
					</form>
				</div>
			</div>

			<?php
			$saved_webhook_url    = (string) get_option( 'sovrasense_abandon_webhook_url', '' );
			$saved_webhook_secret = (string) get_option( 'sovrasense_abandon_webhook_secret', '' );
			?>
			<div class="ss-card" style="margin-top: 20px;">
				<div class="ss-card-head"><h2><?php esc_html_e( 'Cart Abandonment Recovery Webhook (n8n / Automation)', 'sovrasense' ); ?></h2></div>
				<p class="description"><?php esc_html_e( 'Automatically send a JSON POST webhook whenever a WooCommerce shopper cart with a captured email remains idle for 30+ minutes.', 'sovrasense' ); ?></p>

				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top: 14px;">
					<input type="hidden" name="action" value="sovrasense_save_webhook_settings" />
					<?php wp_nonce_field( 'sovrasense_save_webhook_settings_nonce' ); ?>

					<table class="form-table">
						<tr>
							<th scope="row"><label for="ss-webhook-url"><?php esc_html_e( 'Webhook URL', 'sovrasense' ); ?></label></th>
							<td><input type="url" id="ss-webhook-url" name="webhook_url" class="regular-text" style="width: 100%; max-width: 520px;" placeholder="https://your-n8n-instance.com/webhook/abandoned-cart" value="<?php echo esc_attr( $saved_webhook_url ); ?>" /></td>
						</tr>
						<tr>
							<th scope="row"><label for="ss-webhook-secret"><?php esc_html_e( 'Signing Secret (Optional)', 'sovrasense' ); ?></label></th>
							<td>
								<input type="text" id="ss-webhook-secret" name="webhook_secret" class="regular-text" placeholder="Optional HMAC-SHA256 secret" value="<?php echo esc_attr( $saved_webhook_secret ); ?>" />
								<p class="description"><?php esc_html_e( 'Sent as an X-SovraSense-Signature SHA-256 HMAC header so your automation endpoint can verify authenticity.', 'sovrasense' ); ?></p>
							</td>
						</tr>
					</table>

					<p style="display: flex; gap: 10px; align-items: center;">
						<button type="submit" class="button button-primary ss-btn-primary"><?php esc_html_e( 'Save Webhook Settings', 'sovrasense' ); ?></button>
						<button type="submit" name="send_test_webhook" value="1" class="button"><?php esc_html_e( 'Save & Send Test Payload', 'sovrasense' ); ?></button>
					</p>
				</form>
			</div>
		</div>
		<?php
	}

	public static function handle_save_webhook_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized request.', 'sovrasense' ) );
		}

		check_admin_referer( 'sovrasense_save_webhook_settings_nonce' );

		$webhook_url    = isset( $_POST['webhook_url'] ) ? esc_url_raw( wp_unslash( $_POST['webhook_url'] ) ) : '';
		$webhook_secret = isset( $_POST['webhook_secret'] ) ? sanitize_text_field( wp_unslash( $_POST['webhook_secret'] ) ) : '';

		update_option( 'sovrasense_abandon_webhook_url', $webhook_url );
		update_option( 'sovrasense_abandon_webhook_secret', $webhook_secret );

		$notice_code = 'webhook_saved';
		if ( ! empty( $_POST['send_test_webhook'] ) && '' !== $webhook_url ) {
			wp_remote_post(
				$webhook_url,
				array(
					'timeout'   => 5,
					'blocking'  => true,
					'headers'   => array(
						'Content-Type' => 'application/json',
						'X-SovraSense-Event'   => 'cart_abandoned_test',
					),
					'body'      => wp_json_encode(
						array(
							'event'          => 'cart_abandoned_test',
							'site_url'       => home_url(),
							'customer_email' => 'demo.shopper@example.com',
							'cart_total'     => 149.00,
							'currency'       => function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'USD',
							'items'          => array(
								array( 'product_id' => 101, 'name' => 'Sample Demo Product', 'qty' => 1 ),
							),
							'recovery_url'   => function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : home_url( '/cart/' ),
							'abandoned_at'   => current_time( 'mysql' ),
						)
					),
					'sslverify' => apply_filters( 'sovrasense_webhook_sslverify', true ),
				)
			);
			$notice_code = 'webhook_tested';
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'       => 'sovrasense-data',
					'sovrasense_message' => $notice_code,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Render the Global Privacy & Cookie Consent Settings screen.
	 */
	public static function render_privacy_page() {
		$settings = SovraSense_Privacy::get_settings();
		$notice   = isset( $_GET['sovrasense_message'] ) ? sanitize_key( wp_unslash( $_GET['sovrasense_message'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		?>
		<div class="wrap ss-admin-wrap">
			<div class="ss-hero-banner">
				<div class="ss-hero-left">
					<h1><?php esc_html_e( 'Privacy & Global Cookie Consent', 'sovrasense' ); ?></h1>
					<p class="ss-hero-sub"><?php esc_html_e( 'Configure tracking and consent modes designed to help support GDPR, ePrivacy, CCPA/CPRA, LGPD, and PDP workflows. Final legal compliance depends on your site configuration and applicable laws.', 'sovrasense' ); ?></p>
				</div>
			</div>

			<?php if ( 'privacy_saved' === $notice ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Privacy and consent settings saved.', 'sovrasense' ); ?></p></div>
			<?php endif; ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="sovrasense_save_privacy_settings" />
				<?php wp_nonce_field( 'sovrasense_save_privacy_nonce' ); ?>

				<div class="ss-dash-grid-2">
					<div class="ss-card">
						<div class="ss-card-head"><h2><?php esc_html_e( '1. Consent & Regulatory Mode', 'sovrasense' ); ?></h2></div>
						<table class="form-table" role="presentation">
							<tr>
								<th scope="row"><label for="ss-consent-mode"><?php esc_html_e( 'Tracking Mode', 'sovrasense' ); ?></label></th>
								<td>
									<select name="consent_mode" id="ss-consent-mode">
										<option value="hybrid" <?php selected( $settings['consent_mode'], 'hybrid' ); ?>><?php esc_html_e( 'Hybrid: Cookieless Before Consent → Full Tracking After Accept (Recommended)', 'sovrasense' ); ?></option>
										<option value="strict" <?php selected( $settings['consent_mode'], 'strict' ); ?>><?php esc_html_e( 'Strict Opt-In (EU/UK GDPR): Zero Requests Until Consent Granted', 'sovrasense' ); ?></option>
										<option value="optout" <?php selected( $settings['consent_mode'], 'optout' ); ?>><?php esc_html_e( 'Notice / Opt-Out (CCPA/US): Track Immediately Unless Opted Out', 'sovrasense' ); ?></option>
									</select>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'External CMP Auto-Sync', 'sovrasense' ); ?></th>
								<td>
									<label>
										<input type="checkbox" name="sync_external_cmp" value="1" <?php checked( $settings['sync_external_cmp'], 1 ); ?> />
										<?php esc_html_e( 'Sync automatically with WP Consent API, Complianz, CookieYes, Cookiebot & Borlabs', 'sovrasense' ); ?>
									</label>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Browser Privacy Signals', 'sovrasense' ); ?></th>
								<td>
									<label>
										<input type="checkbox" name="respect_gpc_dnt" value="1" <?php checked( $settings['respect_gpc_dnt'], 1 ); ?> />
										<?php esc_html_e( 'Honor Global Privacy Control (GPC) and Do Not Track (DNT) signals automatically', 'sovrasense' ); ?>
									</label>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'IP Address Handling', 'sovrasense' ); ?></th>
								<td>
									<label>
										<input type="checkbox" name="store_ip_hash" value="1" <?php checked( $settings['store_ip_hash'], 1 ); ?> />
										<?php esc_html_e( 'Store salted SHA-256 IP hash (Leave unchecked to discard IP immediately after country lookup)', 'sovrasense' ); ?>
									</label>
								</td>
							</tr>
						</table>
					</div>

					<div class="ss-card">
						<div class="ss-card-head"><h2><?php esc_html_e( '2. Built-In Consent Banner (Optional)', 'sovrasense' ); ?></h2></div>
						<p class="description"><?php esc_html_e( 'Leave disabled if you already use a third-party cookie banner plugin. Enable this if you want SovraSense to display its own lightweight consent bar and footer preferences link.', 'sovrasense' ); ?></p>
						<table class="form-table" role="presentation">
							<tr>
								<th scope="row"><?php esc_html_e( 'Enable Built-In Banner', 'sovrasense' ); ?></th>
								<td>
									<label>
										<input type="checkbox" name="enable_banner" value="1" <?php checked( $settings['enable_banner'], 1 ); ?> />
										<strong><?php esc_html_e( 'Show SovraSense cookie consent bar on the storefront', 'sovrasense' ); ?></strong>
									</label>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="ss-banner-title"><?php esc_html_e( 'Banner Title', 'sovrasense' ); ?></label></th>
								<td><input type="text" id="ss-banner-title" name="banner_title" class="regular-text" value="<?php echo esc_attr( $settings['banner_title'] ); ?>" /></td>
							</tr>
							<tr>
								<th scope="row"><label for="ss-banner-text"><?php esc_html_e( 'Banner Message', 'sovrasense' ); ?></label></th>
								<td><textarea id="ss-banner-text" name="banner_text" rows="3" class="large-text"><?php echo esc_textarea( $settings['banner_text'] ); ?></textarea></td>
							</tr>
							<tr>
								<th scope="row"><label for="ss-accept-label"><?php esc_html_e( 'Button Labels', 'sovrasense' ); ?></label></th>
								<td>
									<input type="text" id="ss-accept-label" name="accept_label" class="regular-text" style="width:160px;" value="<?php echo esc_attr( $settings['accept_label'] ); ?>" />
									<input type="text" name="reject_label" class="regular-text" style="width:160px;" value="<?php echo esc_attr( $settings['reject_label'] ); ?>" />
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Floating Icon Trigger', 'sovrasense' ); ?></th>
								<td>
									<label>
										<input type="checkbox" name="show_floating_trigger" value="1" <?php checked( $settings['show_floating_trigger'], 1 ); ?> />
										<?php esc_html_e( 'Show floating cookie icon button after banner is dismissed so visitors can update preferences anytime', 'sovrasense' ); ?>
									</label>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="ss-trigger-position"><?php esc_html_e( 'Icon Trigger Position', 'sovrasense' ); ?></label></th>
								<td>
									<select name="trigger_position" id="ss-trigger-position">
										<option value="bottom-right" <?php selected( $settings['trigger_position'], 'bottom-right' ); ?>><?php esc_html_e( 'Bottom Right', 'sovrasense' ); ?></option>
										<option value="bottom-left" <?php selected( $settings['trigger_position'], 'bottom-left' ); ?>><?php esc_html_e( 'Bottom Left', 'sovrasense' ); ?></option>
									</select>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="ss-manage-label"><?php esc_html_e( 'Icon Tooltip / Accessibility Label', 'sovrasense' ); ?></label></th>
								<td><input type="text" id="ss-manage-label" name="manage_label" class="regular-text" value="<?php echo esc_attr( $settings['manage_label'] ); ?>" /></td>
							</tr>
						</table>
					</div>
				</div>

				<p>
					<button type="submit" class="button button-primary ss-btn-primary"><?php esc_html_e( 'Save Privacy & Consent Settings', 'sovrasense' ); ?></button>
				</p>
			</form>
		</div>
		<?php
	}
}