<?php
/**
 * File Manager Advanced permission helpers.
 *
 * @package File Manager Advanced
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'class_fma_permissions' ) ) {

/**
 * Centralized access control for the file manager.
 */
class class_fma_permissions {

	/**
	 * Whether the user may change plugin-wide security settings (paths, roles, debug).
	 * On multisite this requires network authority, not subsite manage_options alone.
	 *
	 * @return bool
	 */
	public static function user_can_manage_plugin_settings() {
		if ( ! is_user_logged_in() ) {
			return false;
		}

		if ( is_multisite() ) {
			return current_user_can( 'manage_network' );
		}

		return current_user_can( 'manage_options' );
	}

	/**
	 * Whether the user may use unrestricted filesystem roots (ABSPATH, PHP write).
	 *
	 * @return bool
	 */
	public static function is_network_authority() {
		if ( ! is_user_logged_in() ) {
			return false;
		}

		if ( is_multisite() ) {
			return current_user_can( 'manage_network' );
		}

		return current_user_can( 'manage_options' );
	}

	/**
	 * Whether the current user may use the file manager.
	 *
	 * @return bool
	 */
	public static function user_has_file_manager_access() {
		if ( ! is_user_logged_in() ) {
			return false;
		}

		$capability = self::get_required_capability();

		if ( ! self::current_user_can_capability( $capability ) ) {
			return false;
		}

		// The `read` capability is granted to every logged-in user; require an allowed role too.
		if ( 'read' === $capability && ! self::user_role_is_allowed() ) {
			return false;
		}

		return true;
	}

	/**
	 * Capability required to render and use the file manager UI.
	 *
	 * @return string
	 */
	public static function get_required_capability() {
		if ( is_multisite() && ! is_network_admin() ) {
			return self::get_network_capability();
		}

		return self::get_fma_capability();
	}

	/**
	 * Capability check for FMA-resolved caps (read, manage_options, manage_network).
	 *
	 * @param string $capability Capability slug from get_required_capability() or fmaPer().
	 * @return bool
	 */
	public static function current_user_can_capability( $capability ) {
		switch ( $capability ) {
			case 'read':
				return current_user_can( 'read' );
			case 'manage_network':
				return current_user_can( 'manage_network' );
			case 'manage_options':
				return current_user_can( 'manage_options' );
			default:
				return false;
		}
	}

	/**
	 * Single-site capability logic (mirrors class_fma_admin_menus::fmaPer).
	 *
	 * @return string
	 */
	public static function get_fma_capability() {
		$settings               = get_option( 'fmaoptions' );
		$user                   = wp_get_current_user();
		$allowed_fma_user_roles = isset( $settings['fma_user_roles'] ) ? $settings['fma_user_roles'] : array( 'administrator' );

		if ( ! in_array( 'administrator', $allowed_fma_user_roles, true ) ) {
			$fma_user_roles = array_merge( array( 'administrator' ), $allowed_fma_user_roles );
		} else {
			$fma_user_roles = $allowed_fma_user_roles;
		}

		$check_user_role_existence = array_intersect( $fma_user_roles, $user->roles );

		if ( count( $check_user_role_existence ) > 0 && ! in_array( 'administrator', $check_user_role_existence, true ) ) {
			return 'read';
		}

		return 'manage_options';
	}

	/**
	 * Multisite capability logic (mirrors class_fma_admin_menus::networkPer).
	 *
	 * @return string
	 */
	public static function get_network_capability() {
		$settings               = get_option( 'fmaoptions' );
		$user                   = wp_get_current_user();
		$allowed_fma_user_roles = isset( $settings['fma_user_roles'] ) ? $settings['fma_user_roles'] : array();

		$check_user_role_existence = array_intersect( $allowed_fma_user_roles, $user->roles );

		if ( count( $check_user_role_existence ) > 0 ) {
			if ( ! in_array( 'administrator', $check_user_role_existence, true ) ) {
				return 'read';
			}

			// Subsite administrators must not gain manage_options-level FS access on multisite.
			if ( ! self::is_network_authority() ) {
				return 'read';
			}

			return 'manage_options';
		}

		return 'manage_network';
	}

	/**
	 * Whether the current user's role is explicitly allowed in plugin settings.
	 *
	 * @return bool
	 */
	public static function user_role_is_allowed() {
		$settings = get_option( 'fmaoptions' );
		$user     = wp_get_current_user();

		if ( in_array( 'administrator', $user->roles, true ) ) {
			return true;
		}

		$allowed_fma_user_roles = isset( $settings['fma_user_roles'] ) ? $settings['fma_user_roles'] : array( 'administrator' );

		return ! empty( array_intersect( $allowed_fma_user_roles, $user->roles ) );
	}

	/**
	 * Whether the current user has unrestricted filesystem access.
	 *
	 * @return bool
	 */
	public static function has_unrestricted_filesystem_access() {
		return self::is_network_authority();
	}

	/**
	 * Whether the current user sees every item in the shared Trash volume (AFMIS-343 / AFM-1051).
	 *
	 * Restricted roles still use Trash for their own deletions; visibility is filtered per item.
	 *
	 * @return bool
	 */
	public static function user_may_use_shared_trash_volume() {
		return self::has_unrestricted_filesystem_access();
	}

	/**
	 * Base WordPress uploads directory (full sandbox ceiling for non-admins).
	 *
	 * @return string
	 */
	public static function get_uploads_base_path() {
		$upload_dir = wp_upload_dir();

		if ( ! empty( $upload_dir['basedir'] ) ) {
			$path = wp_normalize_path( $upload_dir['basedir'] );
		} else {
			$path = wp_normalize_path( WP_CONTENT_DIR . '/uploads' );
		}

		if ( ! is_dir( $path ) ) {
			wp_mkdir_p( $path );
		}

		return $path;
	}

	/**
	 * Whether a filesystem path is the same as or inside a base directory.
	 *
	 * @param string $path Candidate path.
	 * @param string $base Base directory.
	 * @return bool
	 */
	public static function is_path_within( $path, $base ) {
		$path = wp_normalize_path( untrailingslashit( (string) $path ) );
		$base = wp_normalize_path( untrailingslashit( (string) $base ) );

		if ( '' === $path || '' === $base ) {
			return false;
		}

		return ( $path === $base || 0 === strpos( $path, $base . '/' ) );
	}

	/**
	 * Normalized WordPress install root (ABSPATH).
	 *
	 * @return string
	 */
	public static function get_site_root_path() {
		return untrailingslashit( wp_normalize_path( ABSPATH ) );
	}

	/**
	 * Whether the configured public root is stored as outside the WordPress install.
	 *
	 * @param array|null $settings Optional fmaoptions override.
	 * @return string inside|outside
	 */
	public static function infer_public_path_type( $settings = null ) {
		$settings = is_array( $settings ) ? $settings : get_option( 'fmaoptions', array() );

		if ( ! empty( $settings['public_path_type'] ) && in_array( $settings['public_path_type'], array( 'inside', 'outside' ), true ) ) {
			return $settings['public_path_type'];
		}

		if ( empty( $settings['public_path'] ) ) {
			return 'inside';
		}

		$path = wp_normalize_path( $settings['public_path'] );
		$root = self::get_site_root_path();

		if ( $path === $root || self::is_path_within( $path, $root ) ) {
			return 'inside';
		}

		return 'outside';
	}

	/**
	 * UI/API fields for public root settings.
	 *
	 * @param array|null $settings Optional fmaoptions override.
	 * @return array{public_path_type:string,public_path_suffix:string,public_path_outside:string,public_root_path:string}
	 */
	public static function get_public_path_settings_for_ui( $settings = null ) {
		$settings            = is_array( $settings ) ? $settings : get_option( 'fmaoptions', array() );
		$public_root_path    = trailingslashit( self::get_site_root_path() );
		$path_type           = self::infer_public_path_type( $settings );
		$configured          = ! empty( $settings['public_path'] ) ? wp_normalize_path( $settings['public_path'] ) : '';
		$public_path_suffix  = '';
		$public_path_outside = '';

		if ( 'outside' === $path_type && '' !== $configured ) {
			$public_path_outside = $configured;
		} elseif ( '' !== $configured ) {
			if ( self::is_path_within( $configured, self::get_site_root_path() ) ) {
				$public_path_suffix = ltrim( substr( $configured, strlen( $public_root_path ) ), '/' );
			} else {
				$path_type           = 'outside';
				$public_path_outside = $configured;
			}
		}

		return array(
			'public_path_type'    => $path_type,
			'public_path_suffix'  => $public_path_suffix,
			'public_path_outside' => $public_path_outside,
			'public_root_path'    => $public_root_path,
		);
	}

	/**
	 * Default Files URL from an absolute public root path (inside WordPress install).
	 *
	 * @param string $configured_path Absolute public root path.
	 * @return string
	 */
	public static function derive_public_url_for_path( $configured_path = '' ) {
		$default_public_url = untrailingslashit( site_url() );
		$configured_path    = is_string( $configured_path ) ? trim( $configured_path ) : '';

		if ( '' === $configured_path ) {
			return $default_public_url;
		}

		$default_root = trailingslashit( self::get_site_root_path() );
		$normalized   = wp_normalize_path( $configured_path );

		if ( 0 !== strpos( $normalized, $default_root ) ) {
			return $default_public_url;
		}

		$path_suffix = ltrim( substr( $normalized, strlen( $default_root ) ), '/' );

		if ( '' === $path_suffix ) {
			return $default_public_url;
		}

		return trailingslashit( $default_public_url ) . str_replace( '\\', '/', $path_suffix );
	}

	/**
	 * Sanitize public root path on save (inside = relative to ABSPATH, outside = absolute path).
	 *
	 * @param string $raw_path  Raw path from the settings form.
	 * @param string $path_type inside|outside.
	 * @return string
	 */
	public static function sanitize_public_path_for_save( $raw_path, $path_type = 'inside' ) {
		$path_type = ( 'outside' === $path_type ) ? 'outside' : 'inside';
		$raw_path  = is_string( $raw_path ) ? trim( $raw_path ) : '';

		if ( '' === $raw_path ) {
			return '';
		}

		$raw_path = str_replace( array( '..', "\0" ), '', $raw_path );
		$raw_path = wp_normalize_path( $raw_path );

		if ( 'outside' === $path_type ) {
			return untrailingslashit( $raw_path );
		}

		$default_root = trailingslashit( self::get_site_root_path() );
		$clean_dir    = ltrim( $raw_path, '/\\' );

		if ( '' === $clean_dir || trailingslashit( $raw_path ) === $default_root ) {
			return '';
		}

		if ( 0 === strpos( $raw_path, $default_root ) ) {
			return untrailingslashit( $raw_path );
		}

		return untrailingslashit( $default_root . $clean_dir );
	}

	/**
	 * Default sandbox ceiling (uploads) for restricted users when no custom public root is set.
	 *
	 * @param array|null $settings Optional fmaoptions override.
	 * @return array{path:string,url:string}
	 */
	public static function get_sandbox_root( $settings = null ) {
		$settings   = is_array( $settings ) ? $settings : array();
		$path       = self::get_uploads_base_path();
		$upload_dir = wp_upload_dir();
		$url        = ! empty( $upload_dir['baseurl'] ) ? untrailingslashit( $upload_dir['baseurl'] ) : untrailingslashit( content_url( 'uploads' ) );

		if ( function_exists( 'fma_resolve_local_volume_url' ) ) {
			$resolved = fma_resolve_local_volume_url( $settings, $path );
			if ( '' !== $resolved ) {
				$url = untrailingslashit( $resolved );
			}
		}

		return array(
			'path' => $path,
			'url'  => $url,
		);
	}

	/**
	 * Resolve the configured public root from plugin settings (admin view).
	 *
	 * @param array|null $settings Optional fmaoptions override.
	 * @return array{path:string,url:string,is_default:bool}
	 */
	public static function resolve_configured_public_root( $settings = null ) {
		$settings = is_array( $settings ) ? $settings : get_option( 'fmaoptions', array() );
		$abspath  = self::get_site_root_path();
		$raw_path = isset( $settings['public_path'] ) ? trim( (string) $settings['public_path'] ) : '';

		if ( '' === $raw_path || false !== strpos( $raw_path, '..' ) ) {
			$custom_url = ! empty( $settings['public_url'] )
				? untrailingslashit( esc_url_raw( $settings['public_url'] ) )
				: '';
			if (
				'' !== $custom_url
				&& function_exists( 'fma_public_root_url_has_path_prefix' )
				&& fma_public_root_url_has_path_prefix( $custom_url )
				&& function_exists( 'fma_public_root_url_is_same_origin' )
				&& fma_public_root_url_is_same_origin( $custom_url )
			) {
				return array(
					'path'       => $abspath,
					'url'        => $custom_url,
					'is_default' => false,
				);
			}

			return array(
				'path'       => $abspath,
				'url'        => untrailingslashit( site_url() ),
				'is_default' => true,
			);
		}

		$normalized = wp_normalize_path( $raw_path );
		// Relative settings (e.g. "wp-content/uploads") must resolve under ABSPATH — never CWD.
		if ( '' !== $normalized && '/' !== substr( $normalized, 0, 1 ) && ! preg_match( '#^[A-Za-z]:/#', $normalized ) ) {
			$normalized = wp_normalize_path( trailingslashit( $abspath ) . ltrim( $normalized, '/' ) );
		}
		$real = realpath( $normalized );
		$path = untrailingslashit( wp_normalize_path( $real ? $real : $normalized ) );

		if ( $path === $abspath ) {
			$custom_url = ! empty( $settings['public_url'] )
				? untrailingslashit( esc_url_raw( $settings['public_url'] ) )
				: '';
			if (
				'' !== $custom_url
				&& function_exists( 'fma_public_root_url_has_path_prefix' )
				&& fma_public_root_url_has_path_prefix( $custom_url )
				&& function_exists( 'fma_public_root_url_is_same_origin' )
				&& fma_public_root_url_is_same_origin( $custom_url )
			) {
				return array(
					'path'       => $abspath,
					'url'        => $custom_url,
					'is_default' => false,
				);
			}

			return array(
				'path'       => $abspath,
				'url'        => untrailingslashit( site_url() ),
				'is_default' => true,
			);
		}

		$url = '';
		if ( ! empty( $settings['public_url'] ) ) {
			$url = untrailingslashit( esc_url_raw( $settings['public_url'] ) );
		} elseif ( function_exists( 'fma_resolve_local_volume_url' ) ) {
			$resolved = fma_resolve_local_volume_url( $settings, $path );
			if ( '' !== $resolved ) {
				$url = untrailingslashit( $resolved );
			}
		}

		if ( '' === $url && self::is_path_within( $path, $abspath ) ) {
			$relative = ltrim( substr( $path, strlen( $abspath ) ), '/' );
			$url      = '' === $relative ? untrailingslashit( site_url() ) : trailingslashit( site_url() ) . $relative;
		}

		return array(
			'path'       => $path,
			'url'        => $url,
			'is_default' => false,
		);
	}

	/**
	 * Root directory used to sandbox non-administrator users.
	 *
	 * @param array|null $settings Optional fmaoptions override.
	 * @return string
	 */
	public static function get_restricted_root_path( $settings = null ) {
		$restricted = self::resolve_restricted_root( '', '', $settings );
		return $restricted['path'];
	}

	/**
	 * Public URL for the restricted root directory.
	 *
	 * @param array|null $settings Optional fmaoptions override.
	 * @return string
	 */
	public static function get_restricted_root_url( $settings = null ) {
		$restricted = self::resolve_restricted_root( '', '', $settings );
		return $restricted['url'];
	}

	/**
	 * Root path/URL for non-administrator users (AFMIS-328).
	 *
	 * @param string     $configured_path Public Root Path (optional override).
	 * @param string     $configured_url  Public Root URL (optional override).
	 * @param array|null $settings        Optional fmaoptions override.
	 * @return array{path:string,url:string}
	 */
	public static function resolve_restricted_root( $configured_path = '', $configured_url = '', $settings = null ) {
		$settings = is_array( $settings ) ? $settings : get_option( 'fmaoptions', array() );

		if ( is_string( $configured_path ) && '' !== trim( $configured_path ) ) {
			$settings['public_path'] = $configured_path;
		}
		if ( is_string( $configured_url ) && '' !== trim( $configured_url ) ) {
			$settings['public_url'] = $configured_url;
		}

		$configured = self::resolve_configured_public_root( $settings );
		$sandbox    = self::get_sandbox_root( $settings );

		// Custom Web Root URL on ABSPATH is an alias only — non-admins stay in uploads (AFM-1061).
		if ( $configured['is_default'] || self::configured_public_root_uses_url_alias_only( $settings ) ) {
			$pair = $sandbox;
		} else {
			$pair = array(
				'path' => $configured['path'],
				'url'  => $configured['url'],
			);
		}

		/**
		 * Filter the filesystem root for non-administrator file manager users.
		 *
		 * @param array $pair      Associative array with path and url keys.
		 * @param array $settings  Plugin fmaoptions.
		 * @param array $configured Result of resolve_configured_public_root().
		 */
		$pair = apply_filters( 'fma_restricted_root', $pair, $settings, $configured ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Public extension hook for Pro/custom roots.

		return array(
			'path' => isset( $pair['path'] ) ? $pair['path'] : $sandbox['path'],
			'url'  => isset( $pair['url'] ) ? $pair['url'] : $sandbox['url'],
		);
	}

	/**
	 * Custom Web Root URL points at ABSPATH without a distinct filesystem root (AFM-1061).
	 *
	 * @param array|null $settings Optional fmaoptions override.
	 * @return bool
	 */
	public static function configured_public_root_uses_url_alias_only( $settings = null ) {
		$settings   = is_array( $settings ) ? $settings : get_option( 'fmaoptions', array() );
		$configured = self::resolve_configured_public_root( $settings );
		if ( $configured['is_default'] ) {
			return false;
		}
		return wp_normalize_path( $configured['path'] ) === self::get_site_root_path();
	}

	/**
	 * Relative URL segment under the /files/ alias (alias-only + ABSPATH volume).
	 *
	 * @param string $absolute_path Absolute file path.
	 * @param array|null $settings Optional fmaoptions override.
	 * @return string Empty when not alias-only or path is outside handled roots.
	 */
	public static function get_public_alias_url_relative_path( $absolute_path, $settings = null ) {
		if (
			! self::configured_public_root_uses_url_alias_only( $settings )
			&& ! self::configured_public_root_uses_custom_url_prefix( $settings )
		) {
			return '';
		}
		$absolute_path = wp_normalize_path( (string) $absolute_path );
		if ( '' === $absolute_path ) {
			return '';
		}
		$uploads = self::get_uploads_base_path();
		if ( $uploads && self::is_path_within( $absolute_path, $uploads ) ) {
			return ltrim( substr( $absolute_path, strlen( wp_normalize_path( untrailingslashit( $uploads ) ) ) ), '/' );
		}
		$content_dir = wp_normalize_path( WP_CONTENT_DIR );
		if ( self::is_path_within( $absolute_path, $content_dir ) ) {
			return ltrim( substr( $absolute_path, strlen( wp_normalize_path( untrailingslashit( $content_dir ) ) ) ), '/' );
		}
		return '';
	}

	/**
	 * Whether a custom Web Root URL path prefix is configured (e.g. /files).
	 *
	 * @param array|null $settings Optional fmaoptions override.
	 * @return bool
	 */
	public static function configured_public_root_uses_custom_url_prefix( $settings = null ) {
		if ( ! function_exists( 'fma_get_public_files_url_path_prefix' ) ) {
			return false;
		}
		return '' !== fma_get_public_files_url_path_prefix( $settings );
	}

	/**
	 * Strip redundant wp-content segments from alias URL relatives (AFM-1061).
	 *
	 * @param string     $relative URL path under the alias prefix.
	 * @param array|null $settings Optional fmaoptions override.
	 * @return string
	 */
	public static function normalize_public_alias_relative_for_url( $relative, $settings = null ) {
		$relative = ltrim( str_replace( '\\', '/', (string) $relative ), '/' );
		if ( '' === $relative ) {
			return '';
		}
		if (
			! self::configured_public_root_uses_url_alias_only( $settings )
			&& ! self::configured_public_root_uses_custom_url_prefix( $settings )
		) {
			return $relative;
		}
		if ( 0 === strpos( $relative, 'wp-content/uploads/' ) ) {
			$relative = substr( $relative, strlen( 'wp-content/uploads/' ) );
		} elseif ( 0 === strpos( $relative, 'wp-content/' ) ) {
			$relative = substr( $relative, strlen( 'wp-content/' ) );
		}
		return $relative;
	}

	/**
	 * Build a same-origin /files/… URL for a protected file.
	 *
	 * @param string     $absolute_path Absolute file path.
	 * @param array|null $settings      Optional fmaoptions override.
	 * @return string
	 */
	public static function build_public_alias_file_url( $absolute_path, $settings = null ) {
		$settings   = is_array( $settings ) ? $settings : get_option( 'fmaoptions', array() );
		$raw_url    = isset( $settings['public_url'] ) ? trim( (string) $settings['public_url'] ) : '';
		$prefix     = function_exists( 'fma_get_public_files_url_path_prefix' )
			? fma_get_public_files_url_path_prefix( $settings )
			: '';
		if (
			'' === $raw_url
			|| '' === $prefix
			|| ! function_exists( 'fma_public_root_url_is_same_origin' )
			|| ! fma_public_root_url_is_same_origin( $raw_url )
		) {
			return '';
		}

		$absolute_path = wp_normalize_path( (string) $absolute_path );
		$relative      = self::get_public_alias_url_relative_path( $absolute_path, $settings );
		if ( '' === $relative ) {
			$configured = self::resolve_configured_public_root( $settings );
			$root_path  = wp_normalize_path( untrailingslashit( $configured['path'] ) );
			if ( '' !== $root_path && self::is_path_within( $absolute_path, $root_path ) ) {
				$relative = ltrim( substr( $absolute_path, strlen( $root_path ) ), '/' );
			}
		}
		$relative = self::normalize_public_alias_relative_for_url( $relative, $settings );
		if ( '' === $relative ) {
			return '';
		}
		// Custom /files/ on ABSPATH: short URLs like uploads (AFM-1061); resolve via basename lookup on serve.
		if ( self::configured_public_root_uses_url_alias_only( $settings ) ) {
			$relative = wp_basename( $relative );
		}

		$parts = explode( '/', $relative );
		$parts = array_map(
			static function ( $part ) {
				return str_replace( '%2F', '/', rawurlencode( rawurldecode( $part ) ) );
			},
			$parts
		);

		return untrailingslashit( esc_url_raw( $raw_url ) ) . '/' . implode( '/', $parts );
	}

	/**
	 * Whether direct HTTP URLs for this file must go through WordPress auth (AFM-1054).
	 *
	 * @param string $absolute_path Absolute file path.
	 * @return bool
	 */
	public static function path_requires_authenticated_public_url( $absolute_path ) {
		$absolute_path = wp_normalize_path( (string) $absolute_path );
		if ( '' === $absolute_path ) {
			return false;
		}
		foreach ( self::get_fma_auth_protected_path_roots() as $root ) {
			if ( self::is_path_within( $absolute_path, $root ) && self::is_fma_auth_protected_file_path( $absolute_path ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Relative path for admin-ajax fma_public_file_stream (default Web Root URL).
	 *
	 * @param string $absolute_path Absolute file path.
	 * @return string
	 */
	public static function get_protected_stream_relative_path( $absolute_path ) {
		$absolute_path = wp_normalize_path( (string) $absolute_path );
		if ( '' === $absolute_path ) {
			return '';
		}
		$uploads = self::get_uploads_base_path();
		if ( $uploads && self::is_path_within( $absolute_path, $uploads ) ) {
			return ltrim( substr( $absolute_path, strlen( wp_normalize_path( untrailingslashit( $uploads ) ) ) ), '/' );
		}
		$settings   = get_option( 'fmaoptions', array() );
		$configured = self::resolve_configured_public_root( $settings );
		if ( ! $configured['is_default'] && self::is_path_within( $absolute_path, $configured['path'] ) ) {
			return ltrim( substr( $absolute_path, strlen( wp_normalize_path( untrailingslashit( $configured['path'] ) ) ) ), '/' );
		}
		$content_dir = wp_normalize_path( WP_CONTENT_DIR );
		if ( self::is_path_within( $absolute_path, $content_dir ) ) {
			// Prefer wp-content-relative paths so JS trim (strip wp-content) matches PHP.
			return ltrim( substr( $absolute_path, strlen( wp_normalize_path( untrailingslashit( $content_dir ) ) ) ), '/' );
		}
		// AFM-1095: any other FM-readable path under the site / Web Root.
		$site_root = self::get_site_root_path();
		if ( $site_root && self::is_path_within( $absolute_path, $site_root ) ) {
			return ltrim( substr( $absolute_path, strlen( wp_normalize_path( untrailingslashit( $site_root ) ) ) ), '/' );
		}
		if ( ! empty( $configured['path'] ) && self::is_path_within( $absolute_path, $configured['path'] ) ) {
			return ltrim( substr( $absolute_path, strlen( wp_normalize_path( untrailingslashit( $configured['path'] ) ) ) ), '/' );
		}
		return '';
	}

	/**
	 * Map stream path query param to a protected file (default + alias URLs).
	 *
	 * @param string $relative Path from GET path.
	 * @return string Absolute path or empty.
	 */
	public static function map_protected_stream_relative_to_file( $relative ) {
		$relative = is_string( $relative ) ? rawurldecode( $relative ) : '';
		$relative = ltrim( str_replace( '\\', '/', $relative ), '/' );
		if ( '' === $relative || false !== strpos( $relative, '..' ) ) {
			return '';
		}

		// Non-admins: only resolve under their Web Root / sandbox — never widen to all of wp-content.
		$user_root = self::get_current_user_readable_root_path();
		if ( '' !== $user_root && ! self::has_unrestricted_filesystem_access() ) {
			$resolved = self::resolve_file_under_public_root( $user_root, $relative );
			if ( '' !== $resolved ) {
				return $resolved;
			}
			if ( false === strpos( $relative, '/' ) && is_dir( $user_root ) ) {
				$resolved = self::find_file_by_basename_under( $user_root, $relative, 12 );
				if ( '' !== $resolved ) {
					return $resolved;
				}
			}
			return '';
		}

		$file_path = self::map_public_alias_relative_to_file( $relative );
		if ( '' !== $file_path ) {
			return self::user_may_read_public_alias_file( $file_path ) ? $file_path : '';
		}

		$roots       = self::get_fma_auth_protected_path_roots();
		$content_dir = wp_normalize_path( WP_CONTENT_DIR );
		if ( $content_dir && ! in_array( $content_dir, $roots, true ) ) {
			$roots[] = $content_dir;
		}
		// AFM-1095: also resolve under the site / configured Web Root so preview
		// works for paths outside uploads (themes, plugins, wp-includes, etc.).
		$site_root = self::get_current_user_readable_root_path();
		if ( '' !== $site_root && ! in_array( $site_root, $roots, true ) ) {
			$roots[] = $site_root;
		}
		// Prefer wp-content when the relative path is clearly under themes/plugins
		// (JS strips the wp-content segment before building fma_public_file_stream URLs).
		$relative_l = strtolower( $relative );
		if (
			$content_dir
			&& (
				0 === strpos( $relative_l, 'themes/' )
				|| 0 === strpos( $relative_l, 'plugins/' )
				|| 0 === strpos( $relative_l, 'mu-plugins/' )
			)
		) {
			$roots = array_values(
				array_unique(
					array_merge( array( $content_dir ), $roots )
				)
			);
		}

		foreach ( array_unique( $roots ) as $root_path ) {
			$resolved = self::resolve_file_under_public_root( $root_path, $relative );
			if ( '' === $resolved ) {
				continue;
			}
			// AFM-1095: do not require is_fma_auth_protected_file_path() here.
			// That helper excludes themes/plugins (public web assets), but the FM UI
			// still streams them via fma_public_file_stream when auth URLs are forced
			// — rejecting them caused preview 404 outside uploads. Access is still
			// gated by user_may_read_public_alias_file() (FM capability + readable root).
			if ( self::user_may_read_public_alias_file( $resolved ) ) {
				return $resolved;
			}
		}

		if ( false === strpos( $relative, '/' ) ) {
			$uploads = self::get_uploads_base_path();
			if ( $uploads && is_dir( $uploads ) ) {
				$resolved = self::find_file_by_basename_under( $uploads, $relative, 12 );
				if ( '' !== $resolved && self::user_may_read_public_alias_file( $resolved ) ) {
					return $resolved;
				}
			}
			// Basename-only alias URLs: also search under the user's readable root
			// (themes/plugins/etc.), not only uploads (AFM-1095).
			$readable_root = self::get_current_user_readable_root_path();
			if ( '' !== $readable_root && is_dir( $readable_root ) ) {
				$resolved = self::find_file_by_basename_under( $readable_root, $relative, 12 );
				if ( '' !== $resolved && self::user_may_read_public_alias_file( $resolved ) ) {
					return $resolved;
				}
			}
		}

		return '';
	}

	/**
	 * Public URL for a volume file: /files/ alias or authenticated admin-ajax (never raw uploads on default URL).
	 *
	 * @param string $absolute_path Absolute file path.
	 * @param string $volume_root   elFinder volume root (optional).
	 * @param string $volume_url    elFinder volume base URL (optional).
	 * @return string
	 */
	public static function get_authenticated_public_file_url( $absolute_path, $volume_root = '', $volume_url = '' ) {
		unset( $volume_root, $volume_url );
		$absolute_path = wp_normalize_path( (string) $absolute_path );
		if ( '' === $absolute_path || ! is_file( $absolute_path ) ) {
			return '';
		}

		$requires_auth = self::path_requires_authenticated_public_url( $absolute_path );
		// AFM-1095: themes/plugins are excluded from auth-protected roots (public
		// assets), but the FM UI still needs streamable URLs for preview/download
		// when public_files_require_auth_urls forces ajax streams outside uploads.
		if ( ! $requires_auth ) {
			if ( ! self::user_may_read_public_alias_file( $absolute_path ) ) {
				return '';
			}
			$relative = self::get_protected_stream_relative_path( $absolute_path );
			if ( '' === $relative ) {
				return '';
			}
			return add_query_arg(
				array(
					'action' => 'fma_public_file_stream',
					'path'   => $relative,
				),
				admin_url( 'admin-ajax.php' )
			);
		}

		$settings  = get_option( 'fmaoptions', array() );
		$alias_url = self::build_public_alias_file_url( $absolute_path, $settings );
		if ( '' !== $alias_url ) {
			return $alias_url;
		}

		$relative = self::get_protected_stream_relative_path( $absolute_path );
		if ( '' === $relative ) {
			return '';
		}

		return add_query_arg(
			array(
				'action' => 'fma_public_file_stream',
				'path'   => $relative,
			),
			admin_url( 'admin-ajax.php' )
		);
	}

	/**
	 * Filesystem directories whose direct HTTP URLs require FM auth (AFM-1054).
	 *
	 * @param array|null $settings Optional fmaoptions override.
	 * @return string[]
	 */
	public static function get_fma_auth_protected_path_roots( $settings = null ) {
		$settings   = is_array( $settings ) ? $settings : get_option( 'fmaoptions', array() );
		$configured = self::resolve_configured_public_root( $settings );
		$roots      = array();
		$uploads    = self::get_uploads_base_path();
		if ( $uploads ) {
			$roots[] = wp_normalize_path( $uploads );
		}
		if ( self::configured_public_root_uses_url_alias_only( $settings ) ) {
			return array_values( array_unique( $roots ) );
		}
		if ( ! $configured['is_default'] ) {
			$path = wp_normalize_path( $configured['path'] );
			if ( '' !== $path && ! in_array( $path, $roots, true ) ) {
				$roots[] = $path;
			}
		}
		return array_values( array_unique( $roots ) );
	}

	/**
	 * Whether a file path should be auth-gated (skip themes/plugins/core assets).
	 *
	 * @param string $file_path Absolute file path.
	 * @return bool
	 */
	public static function is_fma_auth_protected_file_path( $file_path ) {
		$file_path = wp_normalize_path( (string) $file_path );
		if ( '' === $file_path ) {
			return false;
		}
		$content_dir = wp_normalize_path( WP_CONTENT_DIR );
		$exclude     = array(
			$content_dir . '/themes/',
			$content_dir . '/plugins/',
			$content_dir . '/cache/',
			$content_dir . '/upgrade/',
			$content_dir . '/mu-plugins/',
		);
		foreach ( $exclude as $prefix ) {
			if ( 0 === strpos( $file_path, $prefix ) ) {
				return false;
			}
		}
		$wp_includes = wp_normalize_path( ABSPATH . 'wp-includes/' );
		if ( 0 === strpos( $file_path, $wp_includes ) ) {
			return false;
		}
		return true;
	}

	/**
	 * Map a front-end URL path (default public URLs) to a protected file on disk.
	 *
	 * @param string $request_path Decoded URL path.
	 * @return string Absolute file path or empty string.
	 */
	public static function map_direct_request_path_to_protected_file( $request_path ) {
		$request_path = is_string( $request_path ) ? wp_normalize_path( rawurldecode( $request_path ) ) : '';
		if ( '' === $request_path ) {
			return '';
		}

		$roots   = self::get_fma_auth_protected_path_roots();
		$abspath = self::get_site_root_path();
		$maps    = array();

		$content_base = wp_parse_url( content_url( '/' ), PHP_URL_PATH );
		if ( is_string( $content_base ) && '' !== $content_base ) {
			$maps[] = array(
				'base' => '/' . trim( $content_base, '/' ),
				'root' => wp_normalize_path( WP_CONTENT_DIR ),
			);
		}

		foreach ( array( home_url( '/' ), site_url( '/' ) ) as $site_root_url ) {
			$site_base = wp_parse_url( $site_root_url, PHP_URL_PATH );
			if ( ! is_string( $site_base ) || '' === $site_base || '/' === $site_base ) {
				continue;
			}
			$maps[] = array(
				'base' => '/' . trim( $site_base, '/' ),
				'root' => $abspath,
			);
		}

		$upload_dir = wp_upload_dir();
		if ( ! empty( $upload_dir['baseurl'] ) && ! empty( $upload_dir['basedir'] ) ) {
			$uploads_base = wp_parse_url( $upload_dir['baseurl'], PHP_URL_PATH );
			if ( is_string( $uploads_base ) && '' !== $uploads_base ) {
				$maps[] = array(
					'base' => '/' . trim( $uploads_base, '/' ),
					'root' => wp_normalize_path( $upload_dir['basedir'] ),
				);
			}
		}

		foreach ( $maps as $map ) {
			$base = $map['base'];
			if ( 0 !== strpos( $request_path, $base . '/' ) && $request_path !== $base ) {
				continue;
			}
			$relative = ltrim( substr( $request_path, strlen( $base ) ), '/' );
			if ( '' === $relative || false !== strpos( $relative, '..' ) ) {
				continue;
			}
			$candidate = urldecode( wp_normalize_path( trailingslashit( $map['root'] ) . $relative ) );
			$resolved  = realpath( $candidate );
			if ( ! $resolved || ! is_file( $resolved ) ) {
				continue;
			}
			$resolved = wp_normalize_path( $resolved );
			if ( ! self::is_fma_auth_protected_file_path( $resolved ) ) {
				continue;
			}
			foreach ( $roots as $root ) {
				if ( self::is_path_within( $resolved, $root ) ) {
					return $resolved;
				}
			}
		}

		return '';
	}

	/**
	 * Whether the request targets a default public URL file that requires auth.
	 *
	 * @return bool
	 */
	public static function request_is_direct_protected_public_file_request() {
		$request_uri  = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$request_path = wp_parse_url( $request_uri, PHP_URL_PATH );
		if ( ! is_string( $request_path ) ) {
			return false;
		}
		$request_path = wp_normalize_path( rawurldecode( $request_path ) );
		return '' !== self::map_direct_request_path_to_protected_file( $request_path );
	}

	/**
	 * MIME types denied for non-administrator upload and overwrite operations.
	 *
	 * @return array
	 */
	public static function get_restricted_upload_deny_mimes() {
		return array(
			'text/x-php',
			'application/x-httpd-php',
			'application/x-php',
			'text/javascript',
			'application/javascript',
			'application/x-javascript',
			'text/css',
			'application/x-executable',
			'text/html',
			'application/xhtml+xml',
		);
	}

	/**
	 * PHP/phtml: visible + downloadable, not editable (AFM-989 / AFM-982).
	 * - write:false → Code Editor / put blocked
	 * - locked:true → padlock; rename/cut/delete stay disabled
	 * - Duplicate / Copy / Archive still work (elFinder does not require unlock)
	 * Pattern is end-anchored so archive names like test.php.zip are not treated as PHP.
	 * Register before catch-all attribute patterns — elFinder uses first match.
	 *
	 * @return array
	 */
	public static function get_php_readonly_attributes() {
		return array(
			array(
				'pattern' => '/\.(php\d?|phtml)$/i',
				'read'    => true,
				'write'   => false,
				'hidden'  => false,
				'locked'  => true,
			),
		);
	}

	/**
	 * Volume attribute rules blocking sensitive files for non-administrators.
	 *
	 * @return array
	 */
	public static function get_restricted_file_attributes() {
		return array_merge(
			self::get_php_readonly_attributes(),
			array(
				array(
					'pattern' => '/\.js(\.|$)/i',
					'read'    => false,
					'write'   => false,
					'hidden'  => true,
					'locked'  => true,
				),
				array(
					'pattern' => '/\.css(\.|$)/i',
					'read'    => false,
					'write'   => false,
					'hidden'  => true,
					'locked'  => true,
				),
				array(
					'pattern' => '/\.htaccess$/i',
					'read'    => false,
					'write'   => false,
					'hidden'  => true,
					'locked'  => true,
				),
				array(
					'pattern' => '/wp-config(\.|$)/i',
					'read'    => false,
					'write'   => false,
					'hidden'  => true,
					'locked'  => true,
				),
				array(
					'pattern' => '/\.(html?|xhtml|shtml)$/i',
					'read'    => false,
					'write'   => false,
					'hidden'  => true,
					'locked'  => true,
				),
			)
		);
	}

	/**
	 * Abort AJAX requests from users without file manager access.
	 *
	 * @return void
	 */
	public static function verify_ajax_access() {
		if ( ! self::user_has_file_manager_access() ) {
			wp_die( esc_html__( 'You do not have permission to access the file manager.', 'file-manager-advanced' ), esc_html__( 'Forbidden', 'file-manager-advanced' ), array( 'response' => 403 ) );
		}
		if ( function_exists( 'fma_is_file_manager_blocked_by_outdated_pro' ) && fma_is_file_manager_blocked_by_outdated_pro() ) {
			wp_die(
				esc_html__( 'Update File Manager Advanced Pro to the required version before using the file manager.', 'file-manager-advanced' ),
				esc_html__( 'Pro update required', 'file-manager-advanced' ),
				array( 'response' => 503 )
			);
		}
	}

	/**
	 * Whether a filename is allowed for non-administrator write operations.
	 *
	 * @param string $name File name.
	 * @return bool
	 */
	public static function is_restricted_write_filename_allowed( $name ) {
		if ( empty( $name ) ) {
			return false;
		}

		return (bool) afm_plugin_file_validName( $name );
	}

	/**
	 * Whether a file inside a folder archive must block the archive (non-admin sensitive files).
	 *
	 * @param string $name File basename.
	 * @return bool True when the name must not be included in a folder archive.
	 */
	public static function filename_blocks_folder_archive( $name ) {
		if ( empty( $name ) ) {
			return true;
		}

		if ( ! self::is_restricted_download_filename_allowed( $name ) ) {
			return true;
		}

		if ( self::has_unrestricted_filesystem_access() ) {
			return false;
		}

		$patterns = array(
			'/\.js(\.|$)/i',
			'/\.css(\.|$)/i',
			'/\.htaccess$/i',
			'/wp-config(\.|$)/i',
			'/\.(html?|xhtml|shtml)$/i',
		);

		foreach ( $patterns as $pattern ) {
			if ( preg_match( $pattern, $name ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Recursively scan a directory for archive-blocked member filenames.
	 *
	 * @param string $absolute_dir Absolute directory path.
	 * @param int    $depth        Remaining recursion depth.
	 * @return bool
	 */
	public static function directory_contains_blocked_archive_member( $absolute_dir, $depth = 40 ) {
		$absolute_dir = wp_normalize_path( (string) $absolute_dir );
		if ( '' === $absolute_dir || ! is_dir( $absolute_dir ) || $depth < 0 ) {
			return false;
		}

		$entries = @scandir( $absolute_dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Best-effort archive guard.
		if ( ! is_array( $entries ) ) {
			return false;
		}

		foreach ( $entries as $entry ) {
			if ( '.' === $entry || '..' === $entry ) {
				continue;
			}
			if ( self::filename_blocks_folder_archive( $entry ) ) {
				return true;
			}
			$child = $absolute_dir . '/' . $entry;
			if ( is_dir( $child ) && self::directory_contains_blocked_archive_member( $child, $depth - 1 ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether a filename is allowed for non-administrator download operations (AFM-989).
	 * Allows downloading PHP files while keeping sensitive server configuration files blocked.
	 *
	 * @param string $name File name.
	 * @return bool
	 */
	public static function is_restricted_download_filename_allowed( $name ) {
		if ( empty( $name ) ) {
			return false;
		}

		$lower_name = strtolower( $name );

		if (
			strpos( $lower_name, '.htaccess' ) !== false
			|| strpos( $lower_name, 'wp-config' ) !== false
			|| strpos( $lower_name, '.ini' ) !== false
			|| strpos( $lower_name, '.config' ) !== false
		) {
			return false;
		}

		return true;
	}

	/**
	 * Whether the configured public root uses a same-origin URL alias (AFM-1007 / AFM-1045).
	 *
	 * @param array|null $settings Optional fmaoptions override.
	 * @return bool
	 */
	public static function public_root_uses_same_origin_url_alias( $settings = null ) {
		$settings   = is_array( $settings ) ? $settings : get_option( 'fmaoptions', array() );
		$configured = self::resolve_configured_public_root( $settings );
		if ( $configured['is_default'] || empty( $configured['url'] ) ) {
			return false;
		}
		if ( ! function_exists( 'fma_public_root_url_mismatch' ) || ! fma_public_root_url_mismatch( $settings, $configured['path'] ) ) {
			return false;
		}
		return function_exists( 'fma_public_root_url_is_same_origin' ) && fma_public_root_url_is_same_origin( $configured['url'] );
	}

	/**
	 * Map a path relative to the configured public root to an absolute file (URL alias).
	 *
	 * @param string $relative Path under the public root (e.g. fma-thumbnails/foo.png).
	 * @return string Absolute file path or empty string.
	 */
	public static function map_public_alias_relative_to_file( $relative ) {
		$settings = get_option( 'fmaoptions', array() );
		if ( ! self::public_root_can_serve_url_alias( $settings ) ) {
			return '';
		}

		$configured = self::resolve_configured_public_root( $settings );
		if ( empty( $configured['url'] ) || empty( $configured['path'] ) ) {
			return '';
		}

		$relative = is_string( $relative ) ? rawurldecode( $relative ) : '';
		$relative = ltrim( str_replace( '\\', '/', $relative ), '/' );
		if ( '' === $relative || false !== strpos( $relative, '..' ) ) {
			return '';
		}

		$roots = array( $configured['path'] );
		if ( self::configured_public_root_uses_url_alias_only( $settings ) ) {
			$content_dir = wp_normalize_path( WP_CONTENT_DIR );
			if ( $content_dir && ! in_array( $content_dir, $roots, true ) ) {
				$roots[] = $content_dir;
			}
			$uploads = self::get_uploads_base_path();
			if ( $uploads && ! in_array( $uploads, $roots, true ) ) {
				$roots[] = $uploads;
			}
		}
		$tmb_dir = function_exists( 'fma_local_volume_tmb_dirname' ) ? fma_local_volume_tmb_dirname() : 'fma-thumbnails';
		if ( 0 === strpos( $relative, $tmb_dir . '/' ) ) {
			$uploads = self::get_uploads_base_path();
			if ( $uploads && $uploads !== $configured['path'] ) {
				$roots[] = $uploads;
			}
			$abspath = self::get_site_root_path();
			if ( $abspath && $abspath !== $configured['path'] && ! in_array( $abspath, $roots, true ) ) {
				$roots[] = $abspath;
			}
		}

		$user_root = self::get_current_user_readable_root_path();

		foreach ( array_unique( $roots ) as $root_path ) {
			$resolved = self::resolve_file_under_public_root( $root_path, $relative );
			if ( '' === $resolved ) {
				continue;
			}
			// Never return a path outside the caller's readable Web Root / sandbox.
			if ( '' !== $user_root && ! self::is_path_within( $resolved, $user_root ) ) {
				continue;
			}
			return $resolved;
		}

		// Stale elFinder URLs may request /files/{basename} only (AFM-1045).
		if ( false === strpos( $relative, '/' ) ) {
			$search_roots = array();
			if ( '' !== $user_root && is_dir( $user_root ) ) {
				$search_roots[] = $user_root;
			}
			$uploads = self::get_uploads_base_path();
			if ( $uploads && is_dir( $uploads ) && ( self::has_unrestricted_filesystem_access() || ( '' !== $user_root && self::is_path_within( $uploads, $user_root ) ) ) ) {
				$search_roots[] = $uploads;
			}
			foreach ( array_unique( array_merge( $search_roots, $roots ) ) as $root_path ) {
				$resolved = self::find_file_by_basename_under( $root_path, $relative, 15 );
				if ( '' === $resolved ) {
					continue;
				}
				if ( '' !== $user_root && ! self::is_path_within( $resolved, $user_root ) ) {
					continue;
				}
				return $resolved;
			}
		}

		return '';
	}

	/**
	 * Locate a readable file by basename under a directory tree (bounded depth).
	 *
	 * @param string $root_path  Absolute search root.
	 * @param string $basename   File name to match.
	 * @param int    $max_depth  Maximum directory depth.
	 * @return string Absolute file path or empty string.
	 */
	public static function find_file_by_basename_under( $root_path, $basename, $max_depth = 15 ) {
		$basename  = wp_basename( (string) $basename );
		$root_path = wp_normalize_path( (string) $root_path );
		if ( '' === $basename || '' === $root_path || false !== strpos( $basename, '..' ) ) {
			return '';
		}
		$root_real = realpath( $root_path );
		if ( ! $root_real || ! is_dir( $root_real ) ) {
			return '';
		}
		$root_real = wp_normalize_path( $root_real );

		try {
			$flags = FilesystemIterator::SKIP_DOTS;
			$dir   = new RecursiveDirectoryIterator( $root_real, $flags );
			$iter  = new RecursiveIteratorIterator( $dir, RecursiveIteratorIterator::SELF_FIRST );
			foreach ( $iter as $file_info ) {
				if ( $iter->getDepth() > $max_depth ) {
					continue;
				}
				if ( ! $file_info->isFile() ) {
					continue;
				}
				if ( $file_info->getFilename() !== $basename ) {
					continue;
				}
				$candidate = wp_normalize_path( $file_info->getPathname() );
				if ( self::is_path_within( $candidate, $root_real ) && is_readable( $candidate ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_readable -- Direct path probe.
					return $candidate;
				}
			}
		} catch ( Exception $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- Iterator may fail on unreadable dirs.
			return '';
		}

		return '';
	}

	/**
	 * Resolve a relative path under a public root directory to an absolute file path.
	 *
	 * @param string $root_path Absolute public root.
	 * @param string $relative  Path under that root.
	 * @return string
	 */
	public static function resolve_file_under_public_root( $root_path, $relative ) {
		$root_path = wp_normalize_path( (string) $root_path );
		$relative  = ltrim( str_replace( '\\', '/', (string) $relative ), '/' );
		if ( '' === $root_path || '' === $relative || false !== strpos( $relative, '..' ) ) {
			return '';
		}

		$file_real = wp_normalize_path( trailingslashit( $root_path ) . $relative );
		$file_real = urldecode( $file_real );

		$root_real = realpath( $root_path );
		if ( ! $root_real ) {
			return '';
		}
		$root_real = wp_normalize_path( $root_real );

		$file_resolved = realpath( $file_real );
		if ( ! $file_resolved || ! is_file( $file_resolved ) ) {
			return '';
		}
		$file_resolved = wp_normalize_path( $file_resolved );
		if ( ! self::is_path_within( $file_resolved, $root_real ) ) {
			return '';
		}

		return $file_resolved;
	}

	/**
	 * Whether the current request targets the configured Web Root URL path prefix.
	 *
	 * @return bool
	 */
	public static function request_is_public_url_alias() {
		if ( ! self::public_root_can_serve_url_alias() ) {
			return false;
		}
		$configured = self::resolve_configured_public_root();
		$base_path  = wp_parse_url( $configured['url'], PHP_URL_PATH );
		if ( ! is_string( $base_path ) || '' === $base_path ) {
			return false;
		}
		$base_path = '/' . trim( $base_path, '/' );
		if ( '/' === $base_path ) {
			return false;
		}

		$request_uri  = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$request_path = wp_parse_url( $request_uri, PHP_URL_PATH );
		if ( ! is_string( $request_path ) ) {
			return false;
		}
		$request_path = wp_normalize_path( rawurldecode( $request_path ) );

		return 0 === strpos( $request_path, $base_path . '/' ) || $request_path === $base_path;
	}

	/**
	 * Map a front-end request path to a file under the configured public root (URL alias).
	 *
	 * @param string $request_path URL path (decoded).
	 * @return string Absolute file path or empty string.
	 */
	public static function map_public_url_request_to_file( $request_path ) {
		$settings   = get_option( 'fmaoptions', array() );
		$configured = self::resolve_configured_public_root( $settings );
		if ( $configured['is_default'] || empty( $configured['url'] ) ) {
			return '';
		}

		$base_path = wp_parse_url( $configured['url'], PHP_URL_PATH );
		if ( ! is_string( $base_path ) || '' === $base_path ) {
			$base_path = '/';
		}
		$base_path = '/' . trim( $base_path, '/' );
		if ( '/' === $base_path ) {
			return '';
		}

		$request_path = is_string( $request_path ) ? rawurldecode( $request_path ) : '';
		$request_path = wp_normalize_path( $request_path );
		if ( '' === $request_path || 0 !== strpos( $request_path, $base_path ) ) {
			return '';
		}

		$relative = ltrim( substr( $request_path, strlen( $base_path ) ), '/' );
		return self::map_public_alias_relative_to_file( $relative );
	}

	/**
	 * Register rewrite rules for the configured Web Root URL prefix (e.g. /files/).
	 *
	 * @return void
	 */
	public static function register_public_files_rewrite_rules() {
		if ( ! self::public_root_can_serve_url_alias() ) {
			return;
		}
		$configured = self::resolve_configured_public_root();
		$url_path   = wp_parse_url( $configured['url'], PHP_URL_PATH );
		$prefix     = is_string( $url_path ) ? trim( $url_path, '/' ) : '';
		if ( '' === $prefix ) {
			return;
		}

		add_rewrite_rule(
			'^' . $prefix . '/(.+)$',
			'index.php?afm_public_file=$matches[1]',
			'top'
		);
	}

	/**
	 * Flush rewrite rules when the public-files routing changes.
	 *
	 * @return void
	 */
	public static function maybe_flush_public_files_rewrites() {
		$version    = '10';
		$signature  = self::get_public_files_routing_state_signature();
		$stored_ver = get_option( 'afm_public_files_rewrite_ver', '' );
		$stored_sig = get_option( 'afm_public_files_routing_sig', '' );

		if ( $stored_ver === $version && $stored_sig === $signature ) {
			return;
		}

		if ( ! self::reconcile_public_files_routing_markers_from_applied_state() ) {
			delete_option( 'afm_public_files_rewrite_ver' );
			delete_option( 'afm_public_files_routing_sig' );
			return;
		}

		self::register_public_files_rewrite_rules();
		$ok = true;
		if ( self::should_protect_uploads_with_htaccess() ) {
			$ok = self::ensure_uploads_protection_htaccess() && $ok;
		} else {
			$ok = self::remove_uploads_protection_htaccess() && $ok;
		}
		$ok = self::ensure_public_alias_directory_htaccess() && $ok;

		// Only mark routing as applied when every required marker write/removal succeeded.
		// Failed writes stay pending so the next request retries (G02-001).
		if ( ! $ok ) {
			delete_option( 'afm_public_files_rewrite_ver' );
			delete_option( 'afm_public_files_routing_sig' );
			return;
		}

		self::persist_public_files_routing_applied_state();
		flush_rewrite_rules( false );
		update_option( 'afm_public_files_routing_sig', $signature, false );
		update_option( 'afm_public_files_rewrite_ver', $version, false );
	}

	/**
	 * Hash of routing-related settings so marker/rewrite updates run when they change.
	 *
	 * @return string
	 */
	public static function get_public_files_routing_state_signature() {
		$configured = self::resolve_configured_public_root();
		$payload    = wp_json_encode(
			array(
				'public_path'   => isset( $configured['path'] ) ? (string) $configured['path'] : '',
				'public_url'    => isset( $configured['url'] ) ? (string) $configured['url'] : '',
				'uploads_guard' => self::should_protect_uploads_with_htaccess() ? 1 : 0,
			)
		);
		return is_string( $payload ) ? md5( $payload ) : '';
	}

	/**
	 * Invalidate stored routing version so the next request reconciles markers.
	 *
	 * @return void
	 */
	public static function invalidate_public_files_routing_cache() {
		delete_option( 'afm_public_files_rewrite_ver' );
		delete_option( 'afm_public_files_routing_sig' );
	}

	/**
	 * Remove markers recorded in the last applied routing state (before applying new config).
	 *
	 * @return bool False when a required marker removal fails.
	 */
	public static function reconcile_public_files_routing_markers_from_applied_state() {
		$applied = get_option( 'afm_public_files_routing_applied', array() );
		if ( ! is_array( $applied ) ) {
			return true;
		}
		$ok = true;
		if ( ! empty( $applied['uploads_guard'] ) ) {
			$ok = self::remove_uploads_protection_htaccess() && $ok;
		}
		if ( ! empty( $applied['alias_prefix'] ) && is_string( $applied['alias_prefix'] ) ) {
			$ok = self::remove_public_alias_directory_htaccess_for_prefix( $applied['alias_prefix'] ) && $ok;
		}
		return $ok;
	}

	/**
	 * Store which marker locations were last written (for the next reconciliation).
	 *
	 * @return void
	 */
	public static function persist_public_files_routing_applied_state() {
		$alias_prefix = '';
		if ( self::public_root_can_serve_url_alias() ) {
			$configured = self::resolve_configured_public_root();
			$url_path   = wp_parse_url( $configured['url'], PHP_URL_PATH );
			$alias_prefix = is_string( $url_path ) ? trim( $url_path, '/' ) : '';
		}
		update_option(
			'afm_public_files_routing_applied',
			array(
				'alias_prefix'  => $alias_prefix,
				'uploads_guard' => self::should_protect_uploads_with_htaccess(),
			),
			false
		);
	}

	/**
	 * Absolute site-root rewrite target for WordPress front controller.
	 *
	 * @return string
	 */
	public static function get_wordpress_front_controller_rewrite_target() {
		$home_path = wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		if ( is_string( $home_path ) && '' !== $home_path && '/' !== $home_path ) {
			return rtrim( $home_path, '/' ) . '/index.php';
		}
		return '/index.php';
	}

	/**
	 * Remove alias-directory markers for a URL path prefix (not necessarily the current setting).
	 *
	 * @param string $prefix Trimmed URL path prefix (e.g. files).
	 * @return bool True when removed or nothing to do; false on write failure.
	 */
	public static function remove_public_alias_directory_htaccess_for_prefix( $prefix ) {
		$prefix = is_string( $prefix ) ? trim( $prefix, '/' ) : '';
		if ( '' === $prefix ) {
			return true;
		}
		if ( ! function_exists( 'insert_with_markers' ) ) {
			require_once ABSPATH . 'wp-admin/includes/misc.php';
		}
		$alias_dir = wp_normalize_path( trailingslashit( self::get_site_root_path() ) . $prefix );
		if ( ! is_dir( $alias_dir ) ) {
			return true;
		}
		$htaccess = trailingslashit( $alias_dir ) . '.htaccess';
		return (bool) insert_with_markers( $htaccess, 'AFM Public Files Alias', array() );
	}

	/**
	 * Whether uploads-wide Apache routing should be installed (scoped opt-in only).
	 *
	 * @return bool
	 */
	public static function should_protect_uploads_with_htaccess() {
		if ( ! self::public_root_can_serve_url_alias() ) {
			return false;
		}
		$configured = self::resolve_configured_public_root();
		if ( ! empty( $configured['is_default'] ) ) {
			return false;
		}
		$uploads = self::get_uploads_base_path();
		if ( ! $uploads ) {
			return false;
		}
		return wp_normalize_path( untrailingslashit( $configured['path'] ) ) === wp_normalize_path( untrailingslashit( $uploads ) );
	}

	/**
	 * Remove AFM-owned uploads rewrite markers.
	 *
	 * @return bool True when removed or nothing to do; false on write failure.
	 */
	public static function remove_uploads_protection_htaccess() {
		if ( ! function_exists( 'insert_with_markers' ) ) {
			require_once ABSPATH . 'wp-admin/includes/misc.php';
		}
		$upload_dir = wp_upload_dir();
		if ( empty( $upload_dir['basedir'] ) || ! is_dir( $upload_dir['basedir'] ) ) {
			return true;
		}
		$htaccess = trailingslashit( $upload_dir['basedir'] ) . '.htaccess';
		return (bool) insert_with_markers( $htaccess, 'AFM File Access Control', array() );
	}

	/**
	 * Remove owned public alias directory rewrite markers.
	 *
	 * @return bool
	 */
	public static function remove_public_alias_directory_htaccess() {
		$configured = self::resolve_configured_public_root();
		$url_path   = wp_parse_url( $configured['url'], PHP_URL_PATH );
		$prefix     = is_string( $url_path ) ? trim( $url_path, '/' ) : '';
		return self::remove_public_alias_directory_htaccess_for_prefix( $prefix );
	}

	/**
	 * Deactivation/uninstall cleanup for routing artifacts owned by Free.
	 *
	 * @return void
	 */
	public static function cleanup_public_files_routing_artifacts() {
		self::reconcile_public_files_routing_markers_from_applied_state();
		self::remove_uploads_protection_htaccess();
		self::remove_public_alias_directory_htaccess();
		delete_option( 'afm_public_files_rewrite_ver' );
		delete_option( 'afm_public_files_routing_sig' );
		delete_option( 'afm_public_files_routing_applied' );
		flush_rewrite_rules( false );
	}

	/**
	 * Route existing upload files through WordPress so auth checks can run (AFM-1054, Apache).
	 *
	 * @return bool True on success or when protection is not required; false on write failure.
	 */
	public static function ensure_uploads_protection_htaccess() {
		if ( ! self::should_protect_uploads_with_htaccess() ) {
			return self::remove_uploads_protection_htaccess();
		}
		if ( ! function_exists( 'insert_with_markers' ) ) {
			require_once ABSPATH . 'wp-admin/includes/misc.php';
		}
		$upload_dir = wp_upload_dir();
		if ( empty( $upload_dir['basedir'] ) || ! is_dir( $upload_dir['basedir'] ) ) {
			return false;
		}
		$htaccess   = trailingslashit( $upload_dir['basedir'] ) . '.htaccess';
		$index_rule = self::get_wordpress_front_controller_rewrite_target();
		$rules      = array(
			'<IfModule mod_rewrite.c>',
			'RewriteEngine On',
			'RewriteCond %{REQUEST_FILENAME} -f',
			'RewriteRule . ' . $index_rule . ' [L]',
			'</IfModule>',
		);
		return (bool) insert_with_markers( $htaccess, 'AFM File Access Control', $rules );
	}

	/**
	 * Force /files/ (alias prefix) requests through WordPress even when a static file exists (AFM-1054).
	 *
	 * @return bool True on success or when alias protection is not required; false on write failure.
	 */
	public static function ensure_public_alias_directory_htaccess() {
		if ( ! self::public_root_can_serve_url_alias() ) {
			return true;
		}
		if ( ! function_exists( 'insert_with_markers' ) ) {
			require_once ABSPATH . 'wp-admin/includes/misc.php';
		}
		$configured = self::resolve_configured_public_root();
		$url_path   = wp_parse_url( $configured['url'], PHP_URL_PATH );
		$prefix     = is_string( $url_path ) ? trim( $url_path, '/' ) : '';
		if ( '' === $prefix ) {
			return true;
		}
		$alias_dir = wp_normalize_path( trailingslashit( self::get_site_root_path() ) . $prefix );
		if ( ! is_dir( $alias_dir ) && ! wp_mkdir_p( $alias_dir ) ) {
			return false;
		}
		$index_php = trailingslashit( $alias_dir ) . 'index.php';
		if ( ! is_file( $index_php ) ) {
			$written = file_put_contents( $index_php, "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Bootstrap marker file.
			if ( false === $written ) {
				return false;
			}
		}
		$home_path  = wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		$index_rule = '/index.php';
		if ( is_string( $home_path ) && '' !== $home_path && '/' !== $home_path ) {
			$index_rule = rtrim( $home_path, '/' ) . '/index.php';
		}
		$htaccess = trailingslashit( $alias_dir ) . '.htaccess';
		$rules    = array(
			'<IfModule mod_rewrite.c>',
			'RewriteEngine On',
			'RewriteBase /' . $prefix . '/',
			'RewriteRule .* ' . $index_rule . ' [L]',
			'</IfModule>',
		);
		return (bool) insert_with_markers( $htaccess, 'AFM Public Files Alias', $rules );
	}

	/**
	 * Absolute filesystem root the current user may read via FM URL/stream handlers.
	 *
	 * Admins: configured Web Root Path (or ABSPATH default).
	 * Other roles: restricted sandbox (configured Web Root when set, else uploads).
	 *
	 * @return string Normalized absolute directory without trailing slash.
	 */
	public static function get_current_user_readable_root_path() {
		if ( self::has_unrestricted_filesystem_access() ) {
			$configured = self::resolve_configured_public_root();
			$root       = isset( $configured['path'] ) ? wp_normalize_path( untrailingslashit( (string) $configured['path'] ) ) : '';
			if ( '' === $root ) {
				$root = self::get_site_root_path();
			}
			$real = realpath( $root );
			return $real ? wp_normalize_path( untrailingslashit( $real ) ) : $root;
		}
		$root = wp_normalize_path( untrailingslashit( self::get_restricted_root_path() ) );
		$real = realpath( $root );
		return $real ? wp_normalize_path( untrailingslashit( $real ) ) : $root;
	}

	/**
	 * Whether the current user may read a file via the public URL alias handler.
	 *
	 * @param string $file_path Absolute file path.
	 * @return bool
	 */
	public static function user_may_read_public_alias_file( $file_path ) {
		if ( ! self::user_has_file_manager_access() ) {
			return false;
		}
		$file_path = wp_normalize_path( (string) $file_path );
		$real_file = realpath( $file_path );
		if ( $real_file ) {
			$file_path = wp_normalize_path( $real_file );
		}
		$readable_root = self::get_current_user_readable_root_path();
		if ( '' === $readable_root || ! self::is_path_within( $file_path, $readable_root ) ) {
			return false;
		}
		if ( self::has_unrestricted_filesystem_access() ) {
			return true;
		}
		$name = basename( $file_path );
		return self::is_restricted_download_filename_allowed( $name );
	}

	/**
	 * Guess MIME type for a file served via the public URL alias handler.
	 *
	 * @param string $file_path Absolute file path.
	 * @return string
	 */
	public static function guess_public_alias_file_mime( $file_path ) {
		$filename = basename( (string) $file_path );
		$checked  = wp_check_filetype( $filename );
		if ( ! empty( $checked['type'] ) ) {
			return $checked['type'];
		}
		$extension = strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) );
		$fallback  = array(
			'pdf'  => 'application/pdf',
			'mp4'  => 'video/mp4',
			'm4v'  => 'video/mp4',
			'webm' => 'video/webm',
			'mp3'  => 'audio/mpeg',
			'wav'  => 'audio/wav',
			'ogg'  => 'audio/ogg',
			'jpg'  => 'image/jpeg',
			'jpeg' => 'image/jpeg',
			'png'  => 'image/png',
			'gif'  => 'image/gif',
			'webp' => 'image/webp',
			'svg'  => 'image/svg+xml',
		);
		if ( isset( $fallback[ $extension ] ) ) {
			return $fallback[ $extension ];
		}
		if ( function_exists( 'mime_content_type' ) ) {
			$detected = mime_content_type( $file_path );
			if ( is_string( $detected ) && '' !== $detected ) {
				return $detected;
			}
		}
		return 'application/octet-stream';
	}

	/**
	 * Normalize a relative path used in signed public stream URLs.
	 *
	 * @param string $relative Relative path.
	 * @return string
	 */
	public static function normalize_public_stream_relative_path( $relative ) {
		$relative = is_string( $relative ) ? rawurldecode( $relative ) : '';
		$relative = ltrim( str_replace( '\\', '/', $relative ), '/' );
		if ( '' === $relative || false !== strpos( $relative, '..' ) ) {
			return '';
		}
		return $relative;
	}

	/**
	 * Short-lived signed key for /files/ URLs (PDF viewer range requests may not send auth cookies).
	 *
	 * @param int    $user_id User ID.
	 * @param string $relative_path Path bound to the token (empty rejects minting).
	 * @return string
	 */
	public static function create_public_alias_stream_key( $user_id = 0, $relative_path = '' ) {
		$user_id = $user_id > 0 ? $user_id : get_current_user_id();
		if ( $user_id <= 0 ) {
			return '';
		}
		$relative_path = self::normalize_public_stream_relative_path( $relative_path );
		if ( '' === $relative_path ) {
			return '';
		}
		$exp         = time() + HOUR_IN_SECONDS;
		$path_digest = hash( 'sha256', $relative_path );
		$payload     = $user_id . ':' . $exp . ':' . $path_digest;
		$sig         = hash_hmac( 'sha256', $payload, wp_salt( 'afm_public_alias_stream' ) );
		return rtrim( strtr( base64_encode( $payload . ':' . $sig ), '+/', '-_' ), '=' );
	}

	/**
	 * User ID encoded in a valid public alias stream key, or 0.
	 *
	 * @param string $key URL-safe base64 payload.
	 * @param string $relative_path Expected relative path (required for path-bound tokens).
	 * @return int
	 */
	public static function get_user_id_from_public_alias_stream_key( $key, $relative_path = '' ) {
		$key = is_string( $key ) ? trim( $key ) : '';
		if ( '' === $key ) {
			return 0;
		}
		$pad = strlen( $key ) % 4;
		if ( $pad > 0 ) {
			$key .= str_repeat( '=', 4 - $pad );
		}
		$decoded = base64_decode( strtr( $key, '-_', '+/' ), true );
		if ( false === $decoded || ! str_contains( $decoded, ':' ) ) {
			return 0;
		}
		$parts = explode( ':', $decoded );
		if ( 4 !== count( $parts ) ) {
			return 0;
		}
		list( $uid, $exp, $path_digest, $sig ) = $parts;
		$uid = absint( $uid );
		$exp = absint( $exp );
		if ( $uid <= 0 || $exp < time() ) {
			return 0;
		}
		$relative_path = self::normalize_public_stream_relative_path( $relative_path );
		if ( '' === $relative_path ) {
			return 0;
		}
		if ( ! hash_equals( hash( 'sha256', $relative_path ), (string) $path_digest ) ) {
			return 0;
		}
		$payload  = $uid . ':' . $exp . ':' . $path_digest;
		$expected = hash_hmac( 'sha256', $payload, wp_salt( 'afm_public_alias_stream' ) );
		if ( ! hash_equals( $expected, (string) $sig ) ) {
			return 0;
		}
		return $uid;
	}

	/**
	 * Whether a user may use the file manager (same rules as session auth).
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	public static function user_has_file_manager_access_for_user( $user_id ) {
		$user_id = absint( $user_id );
		if ( $user_id <= 0 ) {
			return false;
		}
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return false;
		}
		$capability = self::get_required_capability();
		if ( ! user_can( $user, $capability ) ) {
			return false;
		}
		if ( 'read' === $capability ) {
			if ( in_array( 'administrator', (array) $user->roles, true ) ) {
				return true;
			}
			$settings = get_option( 'fmaoptions' );
			$allowed  = isset( $settings['fma_user_roles'] ) ? $settings['fma_user_roles'] : array( 'administrator' );
			return ! empty( array_intersect( (array) $allowed, (array) $user->roles ) );
		}
		return true;
	}

	public static function verify_public_alias_stream_key( $key, $relative_path = '' ) {
		$uid = self::get_user_id_from_public_alias_stream_key( $key, $relative_path );
		return $uid > 0 && self::user_has_file_manager_access_for_user( $uid );
	}

	/**
	 * Canonical relative path for stream authorization (alias URL wins over query path).
	 *
	 * @return string|null Empty when unavailable; null when query path conflicts with URL target.
	 */
	public static function resolve_public_stream_auth_relative_path() {
		if ( wp_doing_ajax() ) {
			$action = isset( $_REQUEST['action'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only route detection.
			if ( 'fma_public_file_stream' === $action ) {
				return self::normalize_public_stream_relative_path(
					isset( $_GET['path'] ) ? sanitize_text_field( wp_unslash( $_GET['path'] ) ) : '' // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Validated in stream handler.
				);
			}
		}

		$canonical = self::normalize_public_stream_relative_path( self::get_public_alias_request_relative_path() );
		if ( '' === $canonical ) {
			return '';
		}

		if ( isset( $_GET['path'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Must match canonical URL target.
			$query_path = self::normalize_public_stream_relative_path(
				sanitize_text_field( wp_unslash( $_GET['path'] ) )
			);
			if ( '' !== $query_path && ! hash_equals( $canonical, $query_path ) ) {
				return null;
			}
		}

		return $canonical;
	}

	/**
	 * Set current user from fma_key so permission checks match the signed-in FM user.
	 *
	 * @return void
	 */
	public static function bootstrap_current_user_from_public_alias_stream_key() {
		if ( is_user_logged_in() || ! isset( $_GET['fma_key'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- HMAC verified when parsing key.
			return;
		}
		if ( ! self::public_alias_stream_key_allowed_without_session() ) {
			return;
		}
		$relative = self::resolve_public_stream_auth_relative_path();
		if ( null === $relative || '' === $relative ) {
			return;
		}
		$uid = self::get_user_id_from_public_alias_stream_key(
			sanitize_text_field( wp_unslash( $_GET['fma_key'] ) ), // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- HMAC verified when parsing key.
			$relative
		);
		if ( $uid > 0 && self::user_has_file_manager_access_for_user( $uid ) ) {
			wp_set_current_user( $uid );
		}
	}

	/**
	 * Signed fma_key may authenticate Range/subresource requests without cookies (media players).
	 * Top-level navigation with a copied URL must require a logged-in session (AFM-1054).
	 *
	 * @return bool
	 */
	public static function public_alias_stream_key_allowed_without_session() {
		if ( isset( $_SERVER['HTTP_RANGE'] ) && '' !== trim( sanitize_text_field( wp_unslash( $_SERVER['HTTP_RANGE'] ) ) ) ) {
			return true;
		}
		if ( isset( $_SERVER['HTTP_SEC_FETCH_DEST'] ) ) {
			$dest = strtolower( sanitize_text_field( wp_unslash( $_SERVER['HTTP_SEC_FETCH_DEST'] ) ) );
			if ( 'document' === $dest || 'iframe' === $dest ) {
				return false;
			}
			if ( in_array( $dest, array( 'video', 'audio', 'embed', 'object', 'track', 'empty' ), true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether the current HTTP request targets a file that must use public-root auth.
	 *
	 * @return bool
	 */
	public static function request_should_enforce_public_root_file_auth() {
		if ( self::request_is_public_url_alias() ) {
			return true;
		}
		if ( self::request_is_same_origin_configured_public_url_file() ) {
			return true;
		}
		return self::request_is_direct_protected_public_file_request();
	}

	/**
	 * Same-origin request under the configured Web Root URL path to a real file (AFM-1054).
	 *
	 * @return bool
	 */
	public static function request_is_same_origin_configured_public_url_file() {
		$settings   = get_option( 'fmaoptions', array() );
		$configured = self::resolve_configured_public_root( $settings );
		if ( $configured['is_default'] || empty( $configured['url'] ) || empty( $configured['path'] ) ) {
			return false;
		}
		$raw_url = isset( $settings['public_url'] ) ? trim( (string) $settings['public_url'] ) : '';
		if (
			'' === $raw_url
			|| ! function_exists( 'fma_public_root_url_is_same_origin' )
			|| ! fma_public_root_url_is_same_origin( $raw_url )
		) {
			return false;
		}

		$request_uri  = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$request_path = wp_parse_url( $request_uri, PHP_URL_PATH );
		if ( ! is_string( $request_path ) ) {
			return false;
		}
		$request_path = wp_normalize_path( rawurldecode( $request_path ) );

		$mapped = self::map_public_url_request_to_file( $request_path );
		if ( '' === $mapped || ! is_file( $mapped ) ) {
			return false;
		}

		$base_path = wp_parse_url( $configured['url'], PHP_URL_PATH );
		if ( ! is_string( $base_path ) || '' === $base_path ) {
			return false;
		}
		$base_path = '/' . trim( $base_path, '/' );
		if ( '/' === $base_path ) {
			return false;
		}

		return 0 === strpos( $request_path, $base_path . '/' ) || $request_path === $base_path;
	}

	/**
	 * Whether the current /files/ request may stream a file (session or signed fma_key).
	 *
	 * @return bool
	 */
	public static function public_alias_request_authorized() {
		if ( is_user_logged_in() && self::user_has_file_manager_access() ) {
			return true;
		}
		if ( ! isset( $_GET['fma_key'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- HMAC token verified below.
			return false;
		}
		if ( ! self::public_alias_stream_key_allowed_without_session() ) {
			return false;
		}
		$relative = self::resolve_public_stream_auth_relative_path();
		if ( null === $relative || '' === $relative ) {
			return false;
		}
		return self::verify_public_alias_stream_key(
			sanitize_text_field( wp_unslash( $_GET['fma_key'] ) ), // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- HMAC token verified below.
			$relative
		);
	}

	/**
	 * Stream a local file for the public URL alias handler.
	 *
	 * Supports HTTP Range (video/audio/PDF preview) and HEAD (AFM-1045).
	 *
	 * @param string $file_path Absolute file path.
	 * @return void
	 */
	public static function stream_public_alias_file( $file_path ) {
		$file_path = wp_normalize_path( (string) $file_path );
		if ( '' === $file_path || ! is_file( $file_path ) || ! is_readable( $file_path ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_readable -- Direct stream read.
			status_header( 404 );
			exit;
		}

		$size     = (int) filesize( $file_path );
		$filename = basename( $file_path );
		$mime     = self::guess_public_alias_file_mime( $file_path );
		$method   = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';

		while ( ob_get_level() ) {
			ob_end_clean();
		}

		nocache_headers();
		header( 'Content-Type: ' . $mime );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Accept-Ranges: bytes' );
		header(
			sprintf(
				'Content-Disposition: inline; filename="%s"',
				sanitize_file_name( $filename )
			)
		);

		$start  = 0;
		$end    = $size > 0 ? $size - 1 : 0;
		$length = $size;

		if ( $size > 0 && ! empty( $_SERVER['HTTP_RANGE'] ) ) {
			$range_header = sanitize_text_field( wp_unslash( $_SERVER['HTTP_RANGE'] ) );
			if ( preg_match( '/bytes=(\d*)-(\d*)(,?)/i', $range_header, $matches ) && empty( $matches[3] ) ) {
				if ( empty( $matches[1] ) && '0' !== $matches[1] ) {
					$suffix = (int) $matches[2];
					$start  = max( 0, $size - $suffix );
				} else {
					$start = (int) $matches[1];
					if ( '' !== $matches[2] ) {
						$end = (int) $matches[2];
					}
				}
				if ( $start > $end || $start >= $size ) {
					status_header( 416 );
					header( 'Content-Range: bytes */' . $size );
					exit;
				}
				if ( $end >= $size ) {
					$end = $size - 1;
				}
				$length = $end - $start + 1;
				status_header( 206 );
				header( 'Content-Range: bytes ' . $start . '-' . $end . '/' . $size );
			}
		}

		header( 'Content-Length: ' . (string) $length );

		if ( 'HEAD' === $method ) {
			exit;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Binary stream read.
		$handle = fopen( $file_path, 'rb' );
		if ( false === $handle ) {
			status_header( 500 );
			exit;
		}
		if ( $start > 0 ) {
			fseek( $handle, $start );
		}
		$remaining = $length;
		while ( $remaining > 0 && ! feof( $handle ) ) {
			$chunk = fread( $handle, min( 8192, $remaining ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Binary stream read.
			if ( false === $chunk || '' === $chunk ) {
				break;
			}
			$remaining -= strlen( $chunk );
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Binary payload.
			echo $chunk;
		}
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Binary stream read.
		exit;
	}

	/**
	 * Serve files when Web Root URL is an alias for Web Root Path (AFM-1045 / AFMIS-339).
	 *
	 * @return void
	 */
	public static function public_root_can_serve_url_alias( $settings = null ) {
		$settings   = is_array( $settings ) ? $settings : get_option( 'fmaoptions', array() );
		$configured = self::resolve_configured_public_root( $settings );
		if ( empty( $configured['url'] ) || empty( $configured['path'] ) ) {
			return false;
		}
		if ( self::configured_public_root_uses_url_alias_only( $settings ) ) {
			$raw_url = isset( $settings['public_url'] ) ? trim( (string) $settings['public_url'] ) : '';
			return (
				'' !== $raw_url
				&& function_exists( 'fma_public_root_url_is_same_origin' )
				&& fma_public_root_url_is_same_origin( $raw_url )
				&& function_exists( 'fma_public_root_url_has_path_prefix' )
				&& fma_public_root_url_has_path_prefix( $raw_url )
			);
		}
		if ( $configured['is_default'] ) {
			return false;
		}
		return function_exists( 'fma_public_root_can_serve_url_alias' )
			&& fma_public_root_can_serve_url_alias( $settings, $configured['path'] );
	}

	/**
	 * Relative path under the public URL prefix for the current request.
	 *
	 * Avoids get_query_var() before $wp_query exists (e.g. early hooks).
	 *
	 * @return string
	 */
	public static function get_public_alias_request_relative_path() {
		global $wp_query;
		if ( isset( $wp_query ) && $wp_query instanceof WP_Query ) {
			$from_query = get_query_var( 'afm_public_file' );
			if ( is_string( $from_query ) && '' !== $from_query ) {
				return $from_query;
			}
		}

		$settings = get_option( 'fmaoptions', array() );
		$configured = self::resolve_configured_public_root( $settings );
		if ( $configured['is_default'] || empty( $configured['url'] ) ) {
			return '';
		}
		$base_path = wp_parse_url( $configured['url'], PHP_URL_PATH );
		if ( ! is_string( $base_path ) || '' === $base_path ) {
			return '';
		}
		$base_path = '/' . trim( $base_path, '/' );
		if ( '/' === $base_path ) {
			return '';
		}

		$request_uri  = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$request_path = wp_parse_url( $request_uri, PHP_URL_PATH );
		if ( ! is_string( $request_path ) ) {
			return '';
		}
		$request_path = wp_normalize_path( rawurldecode( $request_path ) );
		if ( 0 !== strpos( $request_path, $base_path . '/' ) && $request_path !== $base_path ) {
			return '';
		}

		return ltrim( substr( $request_path, strlen( $base_path ) ), '/' );
	}

	/**
	 * Stream a public-root file via admin-ajax (bypasses /files/ 302 on some hosts) (AFM-1045).
	 *
	 * @return void
	 */
	public static function ajax_stream_public_alias_file() {
		if ( ! is_user_logged_in() ) {
			wp_get_current_user();
		}
		if ( ! self::public_alias_request_authorized() ) {
			status_header( 403 );
			nocache_headers();
			exit;
		}
		self::bootstrap_current_user_from_public_alias_stream_key();

		$relative = self::resolve_public_stream_auth_relative_path();
		if ( null === $relative || '' === $relative || false !== strpos( $relative, '..' ) ) {
			status_header( 400 );
			nocache_headers();
			exit;
		}

		$file_path = self::map_protected_stream_relative_to_file( $relative );
		if ( '' === $file_path ) {
			status_header( 404 );
			nocache_headers();
			exit;
		}
		if ( ! self::user_may_read_public_alias_file( $file_path ) ) {
			status_header( 403 );
			nocache_headers();
			exit;
		}
		if ( function_exists( 'fma_set_elfinder_download_notify_cookie' ) ) {
			fma_set_elfinder_download_notify_cookie();
		}
		self::stream_public_alias_file( $file_path );
	}

	/**
	 * Register admin-ajax handler for signed public file streaming.
	 *
	 * @return void
	 */
	public static function register_public_alias_ajax_stream() {
		add_action( 'wp_ajax_fma_public_file_stream', array( __CLASS__, 'ajax_stream_public_alias_file' ) );
		add_action( 'wp_ajax_nopriv_fma_public_file_stream', array( __CLASS__, 'ajax_stream_public_alias_file' ) );
		add_action( 'wp_ajax_fma_mint_public_alias_stream_key', array( __CLASS__, 'ajax_mint_public_alias_stream_key' ) );
	}

	/**
	 * Mint a path-bound stream key for authenticated admin-ajax media URLs.
	 *
	 * @return void
	 */
	public static function ajax_mint_public_alias_stream_key() {
		check_ajax_referer( 'fmaskey', 'nonce' );
		if ( ! self::user_has_file_manager_access() ) {
			wp_send_json_error( array( 'message' => __( 'Forbidden', 'file-manager-advanced' ) ), 403 );
		}
		$relative = isset( $_POST['path'] ) ? sanitize_text_field( wp_unslash( $_POST['path'] ) ) : '';
		$relative = self::normalize_public_stream_relative_path( $relative );
		if ( '' === $relative ) {
			wp_send_json_error( array( 'message' => __( 'Invalid path.', 'file-manager-advanced' ) ), 400 );
		}
		$file_path = self::map_protected_stream_relative_to_file( $relative );
		if ( '' === $file_path || ! self::user_may_read_public_alias_file( $file_path ) ) {
			wp_send_json_error( array( 'message' => __( 'Forbidden', 'file-manager-advanced' ) ), 403 );
		}
		$key = self::create_public_alias_stream_key( get_current_user_id(), $relative );
		if ( '' === $key ) {
			wp_send_json_error( array( 'message' => __( 'Invalid path.', 'file-manager-advanced' ) ), 400 );
		}
		wp_send_json_success( array( 'key' => $key ) );
	}

	public static function maybe_serve_public_url_alias_file() {
		static $served = false;
		if ( $served ) {
			return;
		}
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() ) {
			return;
		}
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return;
		}
		if ( ! self::request_should_enforce_public_root_file_auth() ) {
			return;
		}
		$served = true;

		if ( ! is_user_logged_in() ) {
			wp_get_current_user();
		}

		if ( ! self::public_alias_request_authorized() ) {
			status_header( 403 );
			nocache_headers();
			exit;
		}

		self::bootstrap_current_user_from_public_alias_stream_key();

		$request_uri  = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$request_path = wp_parse_url( $request_uri, PHP_URL_PATH );
		$request_path = is_string( $request_path ) ? wp_normalize_path( rawurldecode( $request_path ) ) : '';

		$file_path = '';
		$relative  = self::get_public_alias_request_relative_path();
		if ( is_string( $relative ) && '' !== $relative ) {
			$file_path = self::map_public_alias_relative_to_file( $relative );
		}
		if ( '' === $file_path && '' !== $request_path ) {
			$file_path = self::map_public_url_request_to_file( $request_path );
		}
		if ( '' === $file_path && '' !== $request_path ) {
			$file_path = self::map_direct_request_path_to_protected_file( $request_path );
		}
		if ( '' === $file_path ) {
			status_header( 404 );
			nocache_headers();
			exit;
		}
		if ( ! self::user_may_read_public_alias_file( $file_path ) ) {
			status_header( 403 );
			nocache_headers();
			exit;
		}

		self::stream_public_alias_file( $file_path );
	}

	/**
	 * Whether the configured public root is outside WordPress and needs proxy serving.
	 *
	 * @return bool
	 */
	public static function public_root_outside_wp_needs_proxy() {
		$settings   = get_option( 'fmaoptions', array() );
		$configured = self::resolve_configured_public_root( $settings );
		if ( $configured['is_default'] || empty( $configured['url'] ) || empty( $configured['path'] ) ) {
			return false;
		}
		if ( ! function_exists( 'fma_public_root_url_is_same_origin' ) || ! fma_public_root_url_is_same_origin( $configured['url'] ) ) {
			return false;
		}
		return ! self::is_path_within( $configured['path'], self::get_site_root_path() );
	}
}

} // class_exists guard for class_fma_permissions.
