<?php
/**
 * Enqueues the storefront tracking script and passes configuration & active rules.
 *
 * @package SovraSense
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SovraSense_Frontend {

	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_tracker' ) );
	}

	public static function enqueue_tracker() {
		if ( is_admin() ) {
			return;
		}

		// Admin-only Visual Element Picker mode (?sovrasense_picker=1).
		if ( is_user_logged_in() && current_user_can( 'manage_options' ) && isset( $_GET['sovrasense_picker'] ) && '1' === $_GET['sovrasense_picker'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			wp_enqueue_script(
				'sovrasense-visual-picker',
				SOVRASENSE_URL . 'assets/js/sovrasense-visual-picker.js',
				array(),
				SOVRASENSE_VERSION,
				true
			);

			wp_localize_script(
				'sovrasense-visual-picker',
				'sovrasensePickerConfig',
				array(
					'endpoint' => esc_url_raw( rest_url( 'sovrasense/v1/rules' ) ),
					'nonce'    => wp_create_nonce( 'wp_rest' ),
					'adminUrl' => esc_url_raw( admin_url( 'admin.php?page=sovrasense-custom-events' ) ),
				)
			);
			return;
		}

		wp_enqueue_script(
			'sovrasense-tracker',
			SOVRASENSE_URL . 'assets/js/sovrasense-tracker.js',
			array(),
			SOVRASENSE_VERSION,
			true
		);

		wp_localize_script(
			'sovrasense-tracker',
			'sovrasenseTrackerConfig',
			self::get_tracker_config()
		);
	}

	private static function get_tracker_config() {
		global $wpdb, $wp_query;

		$rules_table = $wpdb->prefix . 'sovrasense_rules';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rules = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT id, event_name, trigger_type, css_selector, page_filter
				 FROM %i
				 WHERE is_active = 1',
				$rules_table
			),
			ARRAY_A
		);

		$queried_id = is_singular() ? absint( get_queried_object_id() ) : 0;
		$post_type  = $queried_id > 0 ? (string) get_post_type( $queried_id ) : '';

		$context = array(
			'page_type'    => 'page',
			'post_type'    => $post_type,
			'object_id'    => $queried_id,
			'product_id'   => 'product' === $post_type ? $queried_id : 0,
			'is_search'    => false,
			'search_query' => '',
			'search_count' => 0,
			'currency'     => function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'USD',
		);

		if ( function_exists( 'is_product' ) && is_product() ) {
			$context['page_type']  = 'product';
			$context['object_id']  = absint( get_queried_object_id() );
			$context['product_id'] = $context['object_id'];
		} elseif ( function_exists( 'is_shop' ) && ( is_shop() || is_product_category() || is_product_tag() ) ) {
			$context['page_type'] = 'archive';
		} elseif ( function_exists( 'is_cart' ) && is_cart() ) {
			$context['page_type'] = 'cart';
		} elseif ( function_exists( 'is_checkout' ) && is_checkout() ) {
			$context['page_type'] = ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'order-received' ) ) ? 'order_received' : 'checkout';
		} elseif ( is_front_page() || is_home() ) {
			$context['page_type'] = 'home';
		} elseif ( is_single() ) {
			$context['page_type'] = 'post';
		} elseif ( is_page() ) {
			$context['page_type'] = 'page';
		} elseif ( is_archive() ) {
			$context['page_type'] = 'archive';
		}

		if ( is_search() ) {
			$context['page_type']    = 'search';
			$context['is_search']    = true;
			$context['search_query'] = get_search_query( false );
			$context['search_count'] = isset( $wp_query->found_posts ) ? absint( $wp_query->found_posts ) : 0;
		}

		$config = array(
			'endpoint'       => esc_url_raw( rest_url( 'sovrasense/v1/collect' ) ),
			'siteHost'       => wp_parse_url( home_url(), PHP_URL_HOST ),
			'sessionTimeout' => 1800,
			'flushInterval'  => 3000,
			'context'        => $context,
			'customRules'    => is_array( $rules ) ? $rules : array(),
			'privacy'        => SovraSense_Privacy::get_settings(),
		);

		return apply_filters( 'sovrasense_tracker_config', $config );
	}
}