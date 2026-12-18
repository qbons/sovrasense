<?php
/**
 * WP.org-Compliant Contextual Promotion & SynergizeFlow Companion Bridge.
 * Automatically hides all promotional UI when SynergizeFlow is installed or connected.
 *
 * @package SovraSense
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SovraSense_Promo {

	const BASE_URL     = 'https://synergizeflow.com/';
	const DISMISS_META = 'sovrasense_dismissed_promos';

	/**
	 * Initialize hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_companion_submenu' ), 99 );
		add_action( 'admin_post_sovrasense_dismiss_promo', array( __CLASS__, 'handle_dismiss' ) );
		add_filter( 'plugin_action_links_' . SOVRASENSE_BASENAME, array( __CLASS__, 'add_plugin_action_link' ) );
	}

	/**
	 * Check if SynergizeFlow is already active or connected on this site.
	 *
	 * @return bool
	 */
	public static function is_synergizeflow_active() {
		if ( class_exists( '\SynergizeFlow\Plugin' ) ) {
			return true;
		}
		return false;
	}

	/**
	 * Whether a specific promo slot should be displayed to the current admin user.
	 *
	 * @param string $slot Unique slot ID (e.g. 'dashboard_website', 'dashboard_ecommerce', 'mcp_page').
	 * @return bool
	 */
	public static function should_show( $slot = '' ) {
		if ( self::is_synergizeflow_active() || ! current_user_can( 'manage_options' ) ) {
			return false;
		}

		if ( '' !== $slot ) {
			$dismissed = get_user_meta( get_current_user_id(), self::DISMISS_META, true );
			if ( is_array( $dismissed ) && in_array( $slot, $dismissed, true ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Build a UTM-tagged link to SynergizeFlow so you can measure which placement converts best.
	 *
	 * @param string $content Placement identifier (e.g. 'ecommerce-banner', 'mcp-card').
	 * @param string $path    Optional destination path on synergizeflow.com.
	 * @return string
	 */
	public static function get_cta_url( $content = 'general', $path = '' ) {
		$url = trailingslashit( self::BASE_URL ) . ltrim( $path, '/' );
		return add_query_arg(
			array(
				'utm_source'   => 'wp-plugin',
				'utm_medium'   => 'sovrasense',
				'utm_campaign' => 'plugin-growth',
				'utm_content'  => sanitize_key( $content ),
			),
			$url
		);
	}

	/**
	 * Add a subtle, WP.org-compliant companion link on the Plugins list screen.
	 *
	 * @param array $links Existing action links.
	 * @return array
	 */
	public static function add_plugin_action_link( $links ) {
		if ( self::is_synergizeflow_active() ) {
			return $links;
		}

		$companion_link = sprintf(
			'<a href="%s" target="_blank" rel="noopener noreferrer" style="color:#0b131e;font-weight:700;">%s</a>',
			esc_url( self::get_cta_url( 'plugins-list' ) ),
			esc_html__( 'Connect SynergizeFlow AI', 'sovrasense' )
		);

		$links[] = $companion_link;
		return $links;
	}

	/**
	 * Register the "SynergizeFlow AI" submenu inside SovraSense (hidden if already connected).
	 */
	public static function register_companion_submenu() {
		if ( self::is_synergizeflow_active() ) {
			return;
		}

		add_submenu_page(
			'sovrasense',
			__( 'SynergizeFlow AI Cloud', 'sovrasense' ),
			'<span style="color:#e2e55b;font-weight:600;">' . esc_html__( 'SynergizeFlow AI', 'sovrasense' ) . '</span>',
			'manage_options',
			'sovrasense-synergizeflow',
			array( __CLASS__, 'render_companion_page' )
		);
	}

	/**
	 * Persist per-user dismissal of a contextual promo card.
	 */
	public static function handle_dismiss() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'sovrasense' ) );
		}

		$slot = isset( $_GET['slot'] ) ? sanitize_key( wp_unslash( $_GET['slot'] ) ) : '';
		check_admin_referer( 'sovrasense_dismiss_promo_' . $slot );

		if ( '' !== $slot ) {
			$user_id   = get_current_user_id();
			$dismissed = get_user_meta( $user_id, self::DISMISS_META, true );
			if ( ! is_array( $dismissed ) ) {
				$dismissed = array();
			}
			if ( ! in_array( $slot, $dismissed, true ) ) {
				$dismissed[] = $slot;
				update_user_meta( $user_id, self::DISMISS_META, $dismissed );
			}
		}

		$redirect = wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=sovrasense' );
		wp_safe_redirect( $redirect );
		exit;
	}

	/**
	 * Render a sleek, dismissible contextual callout inside SovraSense tabs.
	 *
	 * @param string $slot 'dashboard_website' | 'dashboard_ecommerce' | 'mcp_page'.
	 */
	public static function render_contextual_card( $slot ) {
		if ( ! self::should_show( $slot ) ) {
			return;
		}

		$copy = array(
			'dashboard_website'   => array(
				'badge' => __( 'SynergizeFlow AI Marketing Team', 'sovrasense' ),
				'title' => __( 'Turn Your Content & SEO Insights Into Ranking Pages Automatically', 'sovrasense' ),
				'desc'  => __( 'Connect SynergizeFlow to deploy autonomous Blog, SEO, Keyword Research, FAQ, and Page Builder agents—plus an AI Chat Agent for lead capture—synced directly with WordPress.', 'sovrasense' ),
				'cta'   => __( 'Explore SynergizeFlow', 'sovrasense' ),
			),
			'dashboard_ecommerce' => array(
				'badge' => __( 'Automate eCommerce Growth', 'sovrasense' ),
				'title' => __( 'Turn Store Analytics Into High-Converting Product Campaigns', 'sovrasense' ),
				'desc'  => __( 'Connect SynergizeFlow to build SEO-optimized product & category pages, launch multi-channel campaigns with the Campaign Builder, and engage shoppers with a contextual AI Chat Agent.', 'sovrasense' ),
				'cta'   => __( 'Start with SynergizeFlow', 'sovrasense' ),
			),
			'mcp_page'            => array(
				'badge' => __( 'Direct Connect Cloud Platform', 'sovrasense' ),
				'title' => __( 'Skip Manual Setup with SynergizeFlow Cloud', 'sovrasense' ),
				'desc'  => __( 'Instead of configuring external MCP clients by hand, connect this site to SynergizeFlow for unified performance overviews, AI marketing agents (SEO, Blog, Campaign Builder, Chat Agent), and automated publishing.', 'sovrasense' ),
				'cta'   => __( 'Connect with SynergizeFlow', 'sovrasense' ),
			),
		);

		if ( ! isset( $copy[ $slot ] ) ) {
			return;
		}

		$item        = $copy[ $slot ];
		$cta_url     = self::get_cta_url( $slot );
		$dismiss_url = wp_nonce_url(
			admin_url( 'admin-post.php?action=sovrasense_dismiss_promo&slot=' . rawurlencode( $slot ) ),
			'sovrasense_dismiss_promo_' . $slot
		);
		?>
		<div class="ss-promo-card">
			<div class="ss-promo-content">
				<span class="ss-promo-badge"><?php echo esc_html( $item['badge'] ); ?></span>
				<h3><?php echo esc_html( $item['title'] ); ?></h3>
				<p><?php echo esc_html( $item['desc'] ); ?></p>
			</div>
			<div class="ss-promo-actions">
				<a href="<?php echo esc_url( $cta_url ); ?>" target="_blank" rel="noopener noreferrer" class="button button-primary ss-btn-primary">
					<?php echo esc_html( $item['cta'] ); ?> &rarr;
				</a>
				<a href="<?php echo esc_url( $dismiss_url ); ?>" class="ss-promo-dismiss" title="<?php esc_attr_e( 'Dismiss this suggestion', 'sovrasense' ); ?>">
					<?php esc_html_e( 'Dismiss', 'sovrasense' ); ?>
				</a>
			</div>
		</div>
		<?php
	}

	/**
	 * Render the dedicated "SynergizeFlow AI" companion overview page.
	 */
	public static function render_companion_page() {
		$cta_url = self::get_cta_url( 'companion-page' );
		?>
		<div class="wrap ss-admin-wrap">
			<div class="ss-hero-banner">
				<div class="ss-hero-left">
					<span class="ss-version-pill" style="margin-bottom:8px;display:inline-block;"><?php esc_html_e( 'Official Companion Platform', 'sovrasense' ); ?></span>
					<h1><?php esc_html_e( 'Your AI Marketing Agents for SEO, Content & AI Visibility', 'sovrasense' ); ?></h1>
					<p class="ss-hero-sub"><?php esc_html_e( 'SovraSense is 100% free and standalone. Connect SynergizeFlow when you want an all-in-one AI marketing team handling SEO, content production, campaigns, social publishing, and lead capture—directly connected to WordPress & WooCommerce.', 'sovrasense' ); ?></p>
				</div>
				<div class="ss-controls">
					<a href="<?php echo esc_url( $cta_url ); ?>" target="_blank" rel="noopener noreferrer" class="button button-primary ss-btn-primary">
						<?php esc_html_e( 'Get Started with SynergizeFlow', 'sovrasense' ); ?> &rarr;
					</a>
				</div>
			</div>

			<div class="ss-dash-grid-2">
				<div class="ss-card">
					<div class="ss-card-head"><h2><?php esc_html_e( 'Included Free in SovraSense', 'sovrasense' ); ?></h2></div>
					<ul class="ss-feature-list">
						<li>&#10003; <?php esc_html_e( 'First-party cookieless analytics with configurable consent controls to help support GDPR/CCPA workflows', 'sovrasense' ); ?></li>
						<li>&#10003; <?php esc_html_e( 'Two-tab WP Admin dashboard (Website & Content + eCommerce)', 'sovrasense' ); ?></li>
						<li>&#10003; <?php esc_html_e( 'Shopper Checkout Journeys, Core Web Vitals & SEO scoring', 'sovrasense' ); ?></li>
						<li>&#10003; <?php esc_html_e( 'No-code Visual Event Picker & CSS tracking rules', 'sovrasense' ); ?></li>
						<li>&#10003; <?php esc_html_e( '13 Local MCP Abilities for external AI clients', 'sovrasense' ); ?></li>
					</ul>
				</div>

				<div class="ss-card" style="border-color:#cbd5e1;background:#fcfdff;">
					<div class="ss-card-head"><h2><?php esc_html_e( 'Unlocked with SynergizeFlow Cloud', 'sovrasense' ); ?></h2></div>
					<ul class="ss-feature-list is-pro">
						<li>&#9733; <strong><?php esc_html_e( 'Chat Agent (Lead Capture & Support):', 'sovrasense' ); ?></strong> <?php esc_html_e( 'Provide contextual, real-time responses trained on your business data, products, and campaigns to engage visitors and capture leads.', 'sovrasense' ); ?></li>
						<li>&#9733; <strong><?php esc_html_e( 'AI Campaign Builder & Social Media Agent:', 'sovrasense' ); ?></strong> <?php esc_html_e( 'Plan conversion-focused product launch campaigns and automatically turn core content into multi-channel social posts and schedules.', 'sovrasense' ); ?></li>
						<li>&#9733; <strong><?php esc_html_e( 'Blog, FAQ & Page Builder Agents:', 'sovrasense' ); ?></strong> <?php esc_html_e( 'Publish SEO & GEO-ready blog articles, customer-intent FAQ sections, and conversion-focused landing pages in your brand voice.', 'sovrasense' ); ?></li>
						<li>&#9733; <strong><?php esc_html_e( 'SEO Agent, Keyword Research & Site Auditor:', 'sovrasense' ); ?></strong> <?php esc_html_e( 'Discover high-potential keywords, optimize on-page structure, and continuously scan your site for technical and content SEO issues.', 'sovrasense' ); ?></li>
						<li>&#9733; <strong><?php esc_html_e( 'Unified Performance Overview & Direct Connect:', 'sovrasense' ); ?></strong> <?php esc_html_e( 'Sync WordPress, WooCommerce, and Google Search Console with a centralized content calendar, privacy-focused cloud workflows, and remote analytics.', 'sovrasense' ); ?></li>
					</ul>
					<p style="margin-top:16px;">
						<a href="<?php echo esc_url( $cta_url ); ?>" target="_blank" rel="noopener noreferrer" class="button button-primary ss-btn-primary">
							<?php esc_html_e( 'Visit SynergizeFlow.com', 'sovrasense' ); ?> &rarr;
						</a>
					</p>
				</div>
			</div>
		</div>
		<?php
	}
}