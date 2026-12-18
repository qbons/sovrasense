<?php
/**
 * MCP Adapter Status Inspector & Application Password Provisioner.
 *
 * @package SovraSense
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SovraSense_Mcp_Connector {

	const MCP_ADAPTER_SLUG        = 'mcp-adapter';
	const MCP_ADAPTER_PLUGIN_FILE = 'mcp-adapter/mcp-adapter.php';
	const MCP_DEFAULT_ENDPOINT    = 'mcp/mcp-adapter-default-server';
	const APP_PASSWORD_LABEL      = 'SovraSense MCP';

	/**
	 * Register admin-post handlers for standalone MCP credential provisioning.
	 */
	public static function init() {
		add_action( 'admin_post_sovrasense_generate_credentials', array( __CLASS__, 'handle_admin_generate_credentials' ) );
	}

	/**
	 * Inspect current MCP Adapter, Abilities API, and connection status.
	 *
	 * @return array
	 */
	public static function get_status() {
		if ( ! function_exists( 'get_plugins' ) || ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$installed_plugins = get_plugins();
		$is_installed      = isset( $installed_plugins[ self::MCP_ADAPTER_PLUGIN_FILE ] );
		$is_active         = is_plugin_active( self::MCP_ADAPTER_PLUGIN_FILE );
		$abilities_ready   = function_exists( 'wp_register_ability' );
		$mode              = (string) get_option( 'sovrasense_connection_mode', 'standalone' );
		$saved_creds       = get_option( 'sovrasense_mcp_credentials', array() );

		return array(
			'wp_version'            => get_bloginfo( 'version' ),
			'abilities_api_ready'   => $abilities_ready,
			'mcp_adapter_installed' => $is_installed,
			'mcp_adapter_active'    => $is_active,
			'woocommerce_active'    => sovrasense_is_woocommerce_active(),
			'connection_mode'       => $mode,
			'endpoint_url'          => esc_url_raw( rest_url( self::MCP_DEFAULT_ENDPOINT ) ),
			'has_credentials'       => ! empty( $saved_creds['basic_auth'] ),
			'username'              => isset( $saved_creds['username'] ) ? $saved_creds['username'] : '',
			'created_at'            => isset( $saved_creds['created_at'] ) ? $saved_creds['created_at'] : '',
		);
	}

	/**
	 * Generate a WordPress Application Password and return ready-to-use MCP connection credentials.
	 * Does not install, activate, or modify any other plugins.
	 *
	 * @param int    $user_id Optional administrator user ID. Defaults to current user or first administrator.
	 * @param string $mode    'standalone' or 'synergizeflow'.
	 * @return array|WP_Error
	 */
	public static function provision_mcp_credentials( $user_id = 0, $mode = 'standalone' ) {
		if ( ! class_exists( 'WP_Application_Passwords' ) ) {
			return new WP_Error( 'app_passwords_unavailable', __( 'WordPress Application Passwords are not available on this site.', 'sovrasense' ) );
		}

		$user = null;
		if ( $user_id > 0 ) {
			$user = get_user_by( 'id', $user_id );
		} elseif ( get_current_user_id() > 0 && current_user_can( 'manage_options' ) ) {
			$user = wp_get_current_user();
		} else {
			$admins = get_users(
				array(
					'role'   => 'administrator',
					'number' => 1,
					'fields' => 'all',
				)
			);
			$user   = ! empty( $admins ) ? $admins[0] : null;
		}

		if ( ! $user instanceof WP_User ) {
			return new WP_Error( 'no_admin_user', __( 'No administrator account found to bind MCP credentials.', 'sovrasense' ) );
		}

		// Revoke any previous SovraSense MCP application password so we keep a clean single entry.
		$existing_passwords = WP_Application_Passwords::get_user_application_passwords( $user->ID );
		foreach ( $existing_passwords as $item ) {
			if ( isset( $item['name'] ) && self::APP_PASSWORD_LABEL === $item['name'] && ! empty( $item['uuid'] ) ) {
				WP_Application_Passwords::delete_application_password( $user->ID, $item['uuid'] );
			}
		}

		$created = WP_Application_Passwords::create_new_application_password(
			$user->ID,
			array(
				'name' => self::APP_PASSWORD_LABEL,
			)
		);

		if ( is_wp_error( $created ) ) {
			return $created;
		}

		$raw_password = $created[0];
		$formatted    = WP_Application_Passwords::chunk_password( $raw_password );
		$basic_auth   = base64_encode( $user->user_login . ':' . $raw_password ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		$endpoint     = esc_url_raw( rest_url( self::MCP_DEFAULT_ENDPOINT ) );

		$record = array(
			'user_id'            => (int) $user->ID,
			'username'           => $user->user_login,
			'app_password_chunk' => $formatted,
			'basic_auth'         => $basic_auth,
			'endpoint_url'       => $endpoint,
			'created_at'         => current_time( 'mysql' ),
		);

		update_option( 'sovrasense_mcp_credentials', $record, false );
		update_option( 'sovrasense_connection_mode', in_array( $mode, array( 'standalone', 'synergizeflow' ), true ) ? $mode : 'standalone' );

		return $record;
	}

	/**
	 * Admin-post handler: Generate or regenerate MCP Application Password credentials only.
	 */
	public static function handle_admin_generate_credentials() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized request.', 'sovrasense' ) );
		}

		check_admin_referer( 'sovrasense_generate_creds_nonce' );

		$creds  = self::provision_mcp_credentials( get_current_user_id(), 'standalone' );
		$notice = is_wp_error( $creds ) ? 'creds_error' : 'creds_generated';

		if ( is_wp_error( $creds ) ) {
			set_transient( 'sovrasense_last_mcp_error', $creds->get_error_message(), 60 );
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'               => 'sovrasense-connection',
					'sovrasense_message' => $notice,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}
}
