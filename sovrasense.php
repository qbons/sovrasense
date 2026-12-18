<?php
/**
 * Plugin Name:       SovraSense
 * Description:       First-party storefront telemetry, WooCommerce conversion & leak diagnostics, SEO content scoring, visual event tracking, and native MCP AI abilities.
 * Version:           1.0.0
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            Qbonszone
 * Author URI:        https://github.com/qbons
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       sovrasense
 * WC requires at least: 7.0
 * WC tested up to:      9.5
 *
 * @package SovraSense
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// 1. Global Constants.
define( 'SOVRASENSE_VERSION', '1.0.0' );
define( 'SOVRASENSE_FILE', __FILE__ );
define( 'SOVRASENSE_PATH', plugin_dir_path( __FILE__ ) );
define( 'SOVRASENSE_URL', plugin_dir_url( __FILE__ ) );
define( 'SOVRASENSE_BASENAME', plugin_basename( __FILE__ ) );

// 2. Declare WooCommerce High-Performance Order Storage (HPOS) Compatibility.
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);

// 3. Load Core & Admin Classes.
require_once SOVRASENSE_PATH . 'includes/class-sovrasense-activator.php';
require_once SOVRASENSE_PATH . 'includes/class-sovrasense-maintenance.php';
require_once SOVRASENSE_PATH . 'includes/class-sovrasense-mcp-connector.php';
require_once SOVRASENSE_PATH . 'includes/class-sovrasense-rest-collector.php';
require_once SOVRASENSE_PATH . 'includes/class-sovrasense-frontend.php';
require_once SOVRASENSE_PATH . 'includes/class-sovrasense-woocommerce.php';
require_once SOVRASENSE_PATH . 'includes/class-sovrasense-abilities.php';
require_once SOVRASENSE_PATH . 'admin/class-sovrasense-admin-events.php';
require_once SOVRASENSE_PATH . 'admin/class-sovrasense-admin-dashboard.php';
require_once SOVRASENSE_PATH . 'includes/class-sovrasense-privacy.php';
require_once SOVRASENSE_PATH . 'includes/class-sovrasense-rest-manage-api.php';
require_once SOVRASENSE_PATH . 'includes/class-sovrasense-promo.php';

// 4. Activation, Upgrade & Deactivation Hooks.
register_activation_hook( SOVRASENSE_FILE, array( 'SovraSense_Activator', 'activate' ) );
add_action( 'plugins_loaded', array( 'SovraSense_Activator', 'maybe_upgrade' ) );

register_deactivation_hook(
	SOVRASENSE_FILE,
	function () {
		wp_clear_scheduled_hook( SovraSense_WooCommerce::CRON_HOOK );
		wp_clear_scheduled_hook( SovraSense_Maintenance::CLEANUP_CRON_HOOK );
		wp_clear_scheduled_hook( SovraSense_Maintenance::ROLLUP_CRON_HOOK );
	}
);

// 5. Initialize Core Services.
SovraSense_Rest_Collector::init();
SovraSense_Frontend::init();
SovraSense_WooCommerce::init();
SovraSense_Maintenance::init();
SovraSense_Mcp_Connector::init();
SovraSense_Abilities::init();
SovraSense_Admin_Events::init();
SovraSense_Admin_Dashboard::init();
SovraSense_Privacy::init();
SovraSense_Rest_Manage_Api::init();
SovraSense_Promo::init();

// 6. Helper: Check if WooCommerce is active.
function sovrasense_is_woocommerce_active() {
	return class_exists( 'WooCommerce' );
}