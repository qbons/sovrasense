=== SovraSense ===
Contributors: qbonszone
Tags: analytics, woocommerce, privacy, gdpr, mcp
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

First-party WordPress & WooCommerce analytics, shopper checkout journeys, SEO content scoring, Core Web Vitals, and MCP AI abilities.

== Description ==

SovraSense is a lightweight, first-party analytics plugin for WordPress and WooCommerce. All telemetry is stored directly in your own WordPress database with zero third-party tracking scripts.

**Website & Content Performance (Works with or without WooCommerce):**
* Unique visitors, pageviews, active dwell time, and scroll depth milestones (25% / 50% / 75% / 100%).
* Content & SEO Performance leaderboard (views, dwell time, scroll depth, focus keyword, word count, reading time).
* Real-User Core Web Vitals (TTFB, Page Load, LCP, CLS).
* Site search terms & zero-result gaps, UTM campaign attribution, and custom CSS event rules.

**eCommerce & Store Performance (When WooCommerce is active):**
* Net revenue, storefront conversion funnel, average order value, and cart abandonment rate.
* Chronological Shopper Checkout Journeys (step-by-step session timelines).
* Product visibility, CTR, sales, refunds, and stock status.
* Checkout friction diagnostics (failed coupons, validation errors, payment method selections).

**Privacy Controls & Consent Tools:**
* Three configurable tracking modes designed to help support regional privacy requirements: Hybrid Cookieless-First (default), Strict Opt-In (EU/UK), and Notice / Opt-Out (US/CCPA).
* Native sync with WP Consent API, Complianz, CookieYes, Cookiebot, and Borlabs.
* Optional built-in cookie consent banner with configurable floating preferences icon.
* Honors Global Privacy Control (GPC) and Do Not Track (DNT) signals, discards raw IPs after geolocation by default, and integrates with WordPress Personal Data Export/Erase tools.
* Note: Legal compliance depends on your site's specific configuration, privacy disclosures, and applicable local laws.

**AI & MCP Ready:**
* Exposes 13 read/manage analytics abilities via the WordPress Abilities API & MCP Adapter.

== Frequently Asked Questions ==

= Does SovraSense require WooCommerce? =

No. The Website & Content Performance tab (visitors, pageviews, dwell time, scroll depth, SEO content scoring, Core Web Vitals, site search, UTMs, and custom events) works on any WordPress site. When WooCommerce is active, the eCommerce & Store Performance tab unlocks automatically.

= Does SovraSense send my visitor data to third-party servers? =

No. By default, 100% of your analytics data is stored locally in your own WordPress database with zero external tracking scripts. External connections are only made if you explicitly configure an abandoned cart webhook URL or connect an external MCP client / companion service.

= How does SovraSense help support GDPR and CCPA privacy workflows? =

SovraSense provides configurable privacy controls—including a Hybrid Cookieless-First default mode, Strict Opt-In and Notice / Opt-Out modes, GPC/DNT browser signal support, WP Consent API integration, and WordPress Personal Data Export and Erase hooks. Final legal compliance depends on your site's configuration, privacy policy, and local legal requirements.

= How do I connect SovraSense to AI clients via MCP? =

First install and activate the official WordPress MCP Adapter plugin from **Plugins -> Add New**. Then go to **SovraSense -> AI & MCP Connection** in your WordPress admin to generate WordPress Application Password credentials and copy the ready-to-use JSON configuration for Claude, n8n, or compatible MCP clients.

= Does uninstalling the plugin clean up the database? =

Yes. Deleting SovraSense from the WordPress Plugins screen automatically removes its custom database tables, options, user metadata, and transients.

== Screenshots ==

1. Website & Content Performance dashboard with daily traffic trends, Core Web Vitals, and SEO content scoring.
2. eCommerce & Store Performance dashboard showing net revenue, storefront conversion funnel, and product visibility.
3. Chronological Shopper Checkout Journeys reconstructing step-by-step visitor and cart timelines.
4. No-code Custom Event Creator with Visual Element Picker and CSS selector tracking rules.
5. Global Privacy & Cookie Consent settings with Hybrid, Strict Opt-In, and Opt-Out modes.

== External Services ==

SovraSense operates 100% locally on your WordPress database by default and does not send visitor data to any external server unless you explicitly configure one of the following optional features:

1. **Abandoned Cart Webhooks (Optional):** If you enable and enter a custom Webhook URL under *SovraSense -> Data & Webhooks*, the plugin will send cart abandonment payloads (cart items, total, currency, and customer email if captured) to the URL you specify.
2. **SynergizeFlow Cloud / External MCP Clients (Optional):** If you choose to connect your site to SynergizeFlow (https://synergizeflow.com) or another external MCP client using WordPress Application Passwords, authenticated API requests from your chosen client can read or manage your site's analytics via standard WordPress REST / MCP endpoints. See SynergizeFlow's Terms of Service and Privacy Policy at https://synergizeflow.com/privacy-policy/.

== Installation ==

1. Upload the `sovrasense` folder to `/wp-content/plugins/` or install via **Plugins -> Add New**.
2. Activate the plugin through the **Plugins** menu in WordPress.
3. Open **SovraSense -> Dashboard** to view live telemetry, and visit **SovraSense -> Privacy & Consent** to configure your regional consent mode.

== Changelog ==

= 1.0.0 =
* Initial release: two-tab analytics dashboard, privacy-first hybrid cookieless tracking, WooCommerce funnel & shopper checkout journeys, visual event picker, and 13 MCP abilities.
