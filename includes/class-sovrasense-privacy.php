<?php
/**
 * Global Privacy, Cookie Consent Bridge, Optional Banner & WordPress Personal Data Hooks.
 *
 * @package SovraSense
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SovraSense_Privacy {

	const OPTION_KEY = 'sovrasense_privacy_settings';

	/**
	 * Initialize privacy hooks, WP Consent API integration, and personal data tools.
	 */
	public static function init() {
		// Declare WP Consent API compatibility (supports Complianz, CookieYes, Real Cookie Banner, etc.).
		add_filter( 'wp_consent_api_registered_' . SOVRASENSE_BASENAME, '__return_true' );

		// Admin settings save handler.
		add_action( 'admin_post_sovrasense_save_privacy_settings', array( __CLASS__, 'handle_save_settings' ) );

		// Optional built-in storefront consent banner & footer preferences link.
		add_action( 'wp_footer', array( __CLASS__, 'render_consent_banner' ), 99 );

		// WordPress native Tools -> Export / Erase Personal Data hooks.
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_data_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_data_eraser' ) );
	}

	/**
	 * Retrieve merged privacy settings with sensible global defaults.
	 *
	 * @return array
	 */
	public static function get_settings() {
		$defaults = array(
			'consent_mode'          => 'hybrid',
			'sync_external_cmp'     => 1,
			'enable_banner'         => 0,
			'show_floating_trigger' => 1,
			'trigger_position'      => 'bottom-right',
			'respect_gpc_dnt'       => 1,
			'store_ip_hash'         => 0,
			'banner_title'          => __( 'We value your privacy', 'sovrasense' ),
			'banner_text'           => __( 'We use first-party analytics cookies to understand how visitors interact with our store and improve your experience.', 'sovrasense' ),
			'accept_label'          => __( 'Accept Analytics', 'sovrasense' ),
			'reject_label'          => __( 'Essential Only', 'sovrasense' ),
			'manage_label'          => __( 'Cookie Preferences', 'sovrasense' ),
		);

		$saved = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}

		return wp_parse_args( $saved, $defaults );
	}

	/**
	 * Save Privacy & Consent settings from WP Admin.
	 */
	public static function handle_save_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized request.', 'sovrasense' ) );
		}

		check_admin_referer( 'sovrasense_save_privacy_nonce' );

		$allowed_modes = array( 'hybrid', 'strict', 'optout' );
		$mode          = isset( $_POST['consent_mode'] ) ? sanitize_key( wp_unslash( $_POST['consent_mode'] ) ) : 'hybrid';
		if ( ! in_array( $mode, $allowed_modes, true ) ) {
			$mode = 'hybrid';
		}

		$allowed_positions = array( 'bottom-left', 'bottom-right' );
		$position          = isset( $_POST['trigger_position'] ) ? sanitize_key( wp_unslash( $_POST['trigger_position'] ) ) : 'bottom-right';
		if ( ! in_array( $position, $allowed_positions, true ) ) {
			$position = 'bottom-right';
		}

		$settings = array(
			'consent_mode'          => $mode,
			'sync_external_cmp'     => ! empty( $_POST['sync_external_cmp'] ) ? 1 : 0,
			'enable_banner'         => ! empty( $_POST['enable_banner'] ) ? 1 : 0,
			'show_floating_trigger' => ! empty( $_POST['show_floating_trigger'] ) ? 1 : 0,
			'trigger_position'      => $position,
			'respect_gpc_dnt'       => ! empty( $_POST['respect_gpc_dnt'] ) ? 1 : 0,
			'store_ip_hash'         => ! empty( $_POST['store_ip_hash'] ) ? 1 : 0,
			'banner_title'          => isset( $_POST['banner_title'] ) ? sanitize_text_field( wp_unslash( $_POST['banner_title'] ) ) : '',
			'banner_text'           => isset( $_POST['banner_text'] ) ? sanitize_textarea_field( wp_unslash( $_POST['banner_text'] ) ) : '',
			'accept_label'          => isset( $_POST['accept_label'] ) ? sanitize_text_field( wp_unslash( $_POST['accept_label'] ) ) : 'Accept Analytics',
			'reject_label'          => isset( $_POST['reject_label'] ) ? sanitize_text_field( wp_unslash( $_POST['reject_label'] ) ) : 'Essential Only',
			'manage_label'          => isset( $_POST['manage_label'] ) ? sanitize_text_field( wp_unslash( $_POST['manage_label'] ) ) : 'Cookie Preferences',
		);

		update_option( self::OPTION_KEY, $settings );

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'       => 'sovrasense-privacy',
					'sovrasense_message' => 'privacy_saved',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Render the optional lightweight built-in cookie consent banner & floating icon trigger.
	 */
	public static function render_consent_banner() {
		if ( is_admin() ) {
			return;
		}

		$settings = self::get_settings();
		if ( empty( $settings['enable_banner'] ) ) {
			return;
		}

		$privacy_url  = function_exists( 'get_privacy_policy_url' ) ? get_privacy_policy_url() : '';
		$show_trigger = ! empty( $settings['show_floating_trigger'] );
		$is_left      = ( 'bottom-left' === $settings['trigger_position'] );
		$pos_css      = $is_left ? 'left:20px;' : 'right:20px;';
		$manage_label = ! empty( $settings['manage_label'] ) ? $settings['manage_label'] : __( 'Cookie Preferences', 'sovrasense' );
		?>
		<div id="sovrasense-consent-banner" role="dialog" aria-live="polite" aria-label="<?php esc_attr_e( 'Cookie Consent', 'sovrasense' ); ?>" style="display:none;position:fixed;bottom:20px;left:18px;right:18px;max-width:560px;margin:0 auto;z-index:999990;background:#0f172a;color:#f8fafc;border:1px solid #334155;border-radius:12px;padding:18px 20px;box-shadow:0 12px 32px rgba(15,23,42,0.35);font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;font-size:13.5px;line-height:1.5;">
			<?php if ( ! empty( $settings['banner_title'] ) ) : ?>
				<div style="font-weight:700;font-size:15px;margin-bottom:6px;color:#fff;"><?php echo esc_html( $settings['banner_title'] ); ?></div>
			<?php endif; ?>
			<p style="margin:0 0 14px;color:#cbd5e1;">
				<?php echo esc_html( $settings['banner_text'] ); ?>
				<?php if ( ! empty( $privacy_url ) ) : ?>
					<a href="<?php echo esc_url( $privacy_url ); ?>" style="color:#818cf8;text-decoration:underline;margin-left:4px;"><?php esc_html_e( 'Privacy Policy', 'sovrasense' ); ?></a>
				<?php endif; ?>
			</p>
			<div style="display:flex;flex-wrap:wrap;gap:8px;justify-content:flex-end;">
				<button type="button" id="sovrasense-consent-reject" style="background:transparent;color:#cbd5e1;border:1px solid #475569;border-radius:8px;padding:8px 14px;font-weight:600;cursor:pointer;font-size:13px;">
					<?php echo esc_html( $settings['reject_label'] ); ?>
				</button>
				<button type="button" id="sovrasense-consent-accept" style="background:#4f46e5;color:#fff;border:none;border-radius:8px;padding:8px 16px;font-weight:600;cursor:pointer;font-size:13px;">
					<?php echo esc_html( $settings['accept_label'] ); ?>
				</button>
			</div>
		</div>

		<?php if ( $show_trigger ) : ?>
			<button
				type="button"
				id="sovrasense-consent-reopen"
				title="<?php echo esc_attr( $manage_label ); ?>"
				aria-label="<?php echo esc_attr( $manage_label ); ?>"
				style="display:none;position:fixed;bottom:20px;<?php echo esc_attr( $pos_css ); ?>z-index:999989;width:44px;height:44px;border-radius:50%;background:#0f172a;color:#f8fafc;border:1px solid #334155;box-shadow:0 6px 18px rgba(15,23,42,0.28);cursor:pointer;align-items:center;justify-content:center;padding:0;transition:transform 0.15s ease,background 0.15s ease;"
				onmouseover="this.style.transform='scale(1.06)';this.style.background='#1e293b';"
				onmouseout="this.style.transform='scale(1)';this.style.background='#0f172a';"
			>
				<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
					<path d="M12 2a10 10 0 1 0 10 10 4 4 0 0 1-5-5 4 4 0 0 1-5-5"></path>
					<path d="M8.5 8.5v.01"></path>
					<path d="M16 15.5v.01"></path>
					<path d="M12 12v.01"></path>
					<path d="M11 17v.01"></path>
					<path d="M7 14v.01"></path>
				</svg>
			</button>
		<?php endif; ?>
		<?php
	}

	/**
	 * Register WordPress Personal Data Exporter.
	 */
	public static function register_data_exporter( $exporters ) {
		$exporters['sovrasense'] = array(
			'exporter_friendly_name' => __( 'SovraSense Analytics & Cart Telemetry', 'sovrasense' ),
			'callback'               => array( __CLASS__, 'export_personal_data' ),
		);
		return $exporters;
	}

	/**
	 * Export stored cart and session records associated with an email address.
	 */
	public static function export_personal_data( $email_address, $page = 1 ) {
		global $wpdb;

		$email        = sanitize_email( $email_address );
		$export_items = array();
		$carts_table  = $wpdb->prefix . 'sovrasense_carts';

		if ( '' !== $email ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$carts = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT id, session_uuid, cart_total, currency, status, created_at, updated_at
					 FROM %i
					 WHERE customer_email = %s',
					$carts_table,
					$email
				),
				ARRAY_A
			);

			foreach ( $carts as $cart ) {
				$export_items[] = array(
					'group_id'          => 'sovrasense-carts',
					'group_label'       => __( 'SovraSense Shopping Cart Telemetry', 'sovrasense' ),
					'group_description' => __( 'Shopping cart snapshots captured during storefront checkout.', 'sovrasense' ),
					'item_id'           => 'sovrasense-cart-' . $cart['id'],
					'data'              => array(
						array( 'name' => __( 'Customer Email', 'sovrasense' ), 'value' => $email ),
						array( 'name' => __( 'Session ID', 'sovrasense' ), 'value' => $cart['session_uuid'] ),
						array( 'name' => __( 'Cart Total', 'sovrasense' ), 'value' => $cart['cart_total'] . ' ' . $cart['currency'] ),
						array( 'name' => __( 'Status', 'sovrasense' ), 'value' => $cart['status'] ),
						array( 'name' => __( 'Last Activity', 'sovrasense' ), 'value' => $cart['updated_at'] ),
					),
				);
			}
		}

		return array(
			'data' => $export_items,
			'done' => true,
		);
	}

	/**
	 * Register WordPress Personal Data Eraser.
	 */
	public static function register_data_eraser( $erasers ) {
		$erasers['sovrasense'] = array(
			'eraser_friendly_name' => __( 'SovraSense Analytics & Cart Telemetry', 'sovrasense' ),
			'callback'             => array( __CLASS__, 'erase_personal_data' ),
		);
		return $erasers;
	}

	/**
	 * Anonymize/erase personal identifiers (email, user_id, ip_hash) for an email address.
	 */
	public static function erase_personal_data( $email_address, $page = 1 ) {
		global $wpdb;

		$email          = sanitize_email( $email_address );
		$items_removed  = false;
		$carts_table    = $wpdb->prefix . 'sovrasense_carts';
		$sessions_table = $wpdb->prefix . 'sovrasense_sessions';
		$events_table   = $wpdb->prefix . 'sovrasense_events';

		if ( '' !== $email ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$session_uuids = $wpdb->get_col(
				$wpdb->prepare( 'SELECT session_uuid FROM %i WHERE customer_email = %s', $carts_table, $email )
			);

			// Anonymize email in carts table while keeping aggregate revenue stats intact.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$updated_carts = $wpdb->query(
				$wpdb->prepare(
					"UPDATE %i SET customer_email = '', user_id = 0 WHERE customer_email = %s",
					$carts_table,
					$email
				)
			);

			if ( $updated_carts > 0 ) {
				$items_removed = true;
			}

			// Scrub checkout_email event payloads & session user/IP hashes.
			if ( ! empty( $session_uuids ) ) {
				foreach ( $session_uuids as $uuid ) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
					$wpdb->query(
						$wpdb->prepare(
							"UPDATE %i SET user_id = 0, ip_hash = '' WHERE session_uuid = %s",
							$sessions_table,
							$uuid
						)
					);
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
					$wpdb->delete(
						$events_table,
						array(
							'session_uuid' => $uuid,
							'event_type'   => 'checkout_email',
						),
						array( '%s', '%s' )
					);
				}
			}
		}

		return array(
			'items_removed'  => $items_removed,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}
}