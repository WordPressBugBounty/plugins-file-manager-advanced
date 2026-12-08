<?php
/**
 * WordPress routing for custom Web Root URL aliases (e.g. /files/).
 *
 * @package File_Manager_Advanced
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Public URL routing; fma_* prefix is the public API.

if ( ! function_exists( 'fma_register_public_url_alias_routing' ) ) {
	/**
	 * Register rewrite rules and the front-end file stream handler.
	 *
	 * @return void
	 */
	function fma_register_public_url_alias_routing() {
		static $registered = false;
		if ( $registered || ! class_exists( 'class_fma_permissions' ) ) {
			return;
		}
		$registered = true;

		add_filter(
			'query_vars',
			static function ( $vars ) {
				$vars[] = 'afm_public_file';
				return $vars;
			}
		);
		add_action( 'init', array( 'class_fma_permissions', 'register_public_files_rewrite_rules' ), 11 );
		add_action( 'init', array( 'class_fma_permissions', 'maybe_flush_public_files_rewrites' ), 12 );
		add_action( 'init', array( 'class_fma_permissions', 'register_public_alias_ajax_stream' ), 10 );
		add_action( 'admin_init', array( 'class_fma_permissions', 'maybe_flush_public_files_rewrites' ), 20 );
		add_action(
			'parse_request',
			static function () {
				class_fma_permissions::maybe_serve_public_url_alias_file();
			},
			0
		);
		add_action( 'wp', array( 'class_fma_permissions', 'maybe_serve_public_url_alias_file' ), 0 );
		add_action( 'template_redirect', array( 'class_fma_permissions', 'maybe_serve_public_url_alias_file' ), 1 );
		add_filter( 'redirect_canonical', 'fma_prevent_canonical_redirect_public_alias', 1, 2 );
		if ( defined( 'FMA_PLUGIN_FILE' ) ) {
			add_action( 'deactivate_' . plugin_basename( FMA_PLUGIN_FILE ), array( 'class_fma_permissions', 'cleanup_public_files_routing_artifacts' ) );
		}
	}
}

if ( ! function_exists( 'fma_prevent_canonical_redirect_public_alias' ) ) {
	/**
	 * Stop WordPress from 302-redirecting /files/... requests to the homepage (AFM-1045).
	 *
	 * @param string $redirect_url  Canonical redirect target.
	 * @param string $requested_url Requested URL.
	 * @return string|false
	 */
	function fma_prevent_canonical_redirect_public_alias( $redirect_url, $requested_url ) {
		if ( ! class_exists( 'class_fma_permissions' ) ) {
			return $redirect_url;
		}
		if ( class_fma_permissions::request_should_enforce_public_root_file_auth() ) {
			return false;
		}
		return $redirect_url;
	}
}

fma_register_public_url_alias_routing();
