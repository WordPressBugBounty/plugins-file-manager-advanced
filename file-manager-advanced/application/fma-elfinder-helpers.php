<?php
/**
 * elFinder connector helpers (admin + frontend blocks).
 *
 * Restored for backward compatibility when Pro is not upgraded alongside Free.
 *
 * @package File_Manager_Advanced
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Shared elFinder helpers; fma_* prefix is the public API.

if ( ! function_exists( 'fma_public_root_url_is_same_origin' ) ) {
	/**
	 * Whether a public files URL is served from this WordPress site's host.
	 *
	 * @param string $url Public root URL.
	 * @return bool
	 */
	function fma_public_root_url_is_same_origin( $url ) {
		$url = is_string( $url ) ? trim( $url ) : '';
		if ( '' === $url ) {
			return false;
		}
		$site_host = wp_parse_url( home_url( '/' ), PHP_URL_HOST );
		$url_host  = wp_parse_url( $url, PHP_URL_HOST );
		if ( ! is_string( $site_host ) || ! is_string( $url_host ) ) {
			return false;
		}
		return strtolower( $site_host ) === strtolower( $url_host );
	}
}

if ( ! function_exists( 'fma_public_root_url_mismatch' ) ) {
	/**
	 * True when configured Web Root URL does not match the path-derived default (AFM-1007 / AFM-1045).
	 *
	 * @param array  $settings Plugin fmaoptions.
	 * @param string $path     Absolute filesystem root for the volume.
	 * @return bool
	 */
	function fma_public_root_url_mismatch( $settings, $path = '' ) {
		$settings = is_array( $settings ) ? $settings : array();
		$raw_url  = isset( $settings['public_url'] ) ? trim( (string) $settings['public_url'] ) : '';
		if ( '' === $raw_url ) {
			return false;
		}
		$path = wp_normalize_path( ! empty( $path ) ? $path : ABSPATH );
		if ( ! class_exists( 'class_fma_permissions' ) ) {
			return false;
		}
		$configured = untrailingslashit( esc_url_raw( $raw_url ) );
		$derived    = untrailingslashit( class_fma_permissions::derive_public_url_for_path( $path ) );
		return $configured !== $derived;
	}
}

if ( ! function_exists( 'fma_get_public_files_url_path_prefix' ) ) {
	/**
	 * Path prefix from configured Web Root URL (e.g. /files), or empty string.
	 *
	 * @param array $settings Plugin fmaoptions.
	 * @return string
	 */
	function fma_get_public_files_url_path_prefix( $settings = null ) {
		$settings = is_array( $settings ) ? $settings : get_option( 'fmaoptions', array() );
		$raw_url  = isset( $settings['public_url'] ) ? trim( (string) $settings['public_url'] ) : '';
		if ( '' === $raw_url ) {
			return '';
		}
		$path = wp_parse_url( $raw_url, PHP_URL_PATH );
		if ( ! is_string( $path ) ) {
			return '';
		}
		$path = '/' . trim( $path, '/' );
		return strlen( $path ) > 1 ? $path : '';
	}
}

if ( ! function_exists( 'fma_public_root_url_has_path_prefix' ) ) {
	/**
	 * Whether the public URL includes a dedicated path prefix (not the site root only).
	 *
	 * @param string $url Public root URL.
	 * @return bool
	 */
	function fma_public_root_url_has_path_prefix( $url ) {
		$path = wp_parse_url( $url, PHP_URL_PATH );
		if ( ! is_string( $path ) ) {
			return false;
		}
		$path = '/' . trim( $path, '/' );
		return strlen( $path ) > 1;
	}
}

if ( ! function_exists( 'fma_public_root_can_serve_url_alias' ) ) {
	/**
	 * Whether this site can serve the configured Web Root URL via WordPress (same host + path prefix).
	 *
	 * @param array  $settings Plugin fmaoptions.
	 * @param string $path     Absolute filesystem root for the volume.
	 * @return bool
	 */
	function fma_public_root_can_serve_url_alias( $settings, $path = '' ) {
		if ( ! function_exists( 'fma_public_root_needs_alias_proxy' ) || ! fma_public_root_needs_alias_proxy( $settings, $path ) ) {
			return false;
		}
		$raw_url = isset( $settings['public_url'] ) ? trim( (string) $settings['public_url'] ) : '';
		if ( '' === $raw_url ) {
			return false;
		}
		return function_exists( 'fma_public_root_url_is_same_origin' )
			&& fma_public_root_url_is_same_origin( $raw_url )
			&& function_exists( 'fma_public_root_url_has_path_prefix' )
			&& fma_public_root_url_has_path_prefix( $raw_url );
	}
}

if ( ! function_exists( 'fma_public_root_needs_alias_proxy' ) ) {
	/**
	 * Whether public file URLs must be proxied (connector or WordPress alias handler).
	 *
	 * @param array  $settings Plugin fmaoptions.
	 * @param string $path     Absolute filesystem root for the volume.
	 * @return bool
	 */
	function fma_public_root_needs_alias_proxy( $settings, $path = '' ) {
		$settings = is_array( $settings ) ? $settings : array();
		$path     = wp_normalize_path( ! empty( $path ) ? $path : ABSPATH );
		if ( ! class_exists( 'class_fma_permissions' ) ) {
			return false;
		}
		if ( fma_public_root_url_mismatch( $settings, $path ) ) {
			return true;
		}
		$configured = class_fma_permissions::resolve_configured_public_root( $settings );
		if ( empty( $configured['is_default'] ) ) {
			$abspath = class_fma_permissions::get_site_root_path();
			if ( ! class_fma_permissions::is_path_within( $configured['path'], $abspath ) ) {
				return true;
			}
		}
		return false;
	}
}

if ( ! function_exists( 'fma_resolve_local_volume_url' ) ) {
	/**
	 * Resolve the public URL for the local filesystem volume (AFM-906).
	 *
	 * Prefer an explicit Files URL only when it is safe. When the File Manager
	 * root sits above the WordPress install (common on InstaWP: public_html root
	 * while WP lives under /i/), return an empty URL so elFinder streams files
	 * through the connector instead of building broken /{subdir}/wp-content links.
	 *
	 * @param array  $settings Plugin fmaoptions.
	 * @param string $path     Absolute filesystem root for the volume.
	 * @return string Trailing-slash URL, or empty to force connector streaming.
	 */
	function fma_resolve_local_volume_url( $settings, $path = '' ) {
		$settings = is_array( $settings ) ? $settings : array();

		if ( isset( $settings['hide_path'] ) && (string) $settings['hide_path'] === '1' ) {
			return '';
		}

		$path = wp_normalize_path( ! empty( $path ) ? $path : ABSPATH );

		// Custom Web Root Path/URL: use connector unless WordPress can serve the alias (e.g. /files/) (AFM-1045).
		if ( function_exists( 'fma_public_root_needs_alias_proxy' ) && fma_public_root_needs_alias_proxy( $settings, $path ) ) {
			if ( ! function_exists( 'fma_public_root_can_serve_url_alias' ) || ! fma_public_root_can_serve_url_alias( $settings, $path ) ) {
				return '';
			}
		}

		$abspath     = wp_normalize_path( untrailingslashit( ABSPATH ) );
		$content_dir = wp_normalize_path( untrailingslashit( WP_CONTENT_DIR ) );
		$home_url    = trailingslashit( home_url( '/' ) );
		$site_url    = trailingslashit( site_url( '/' ) );

		$root_above_wp = ( $path !== $abspath && strpos( $abspath, trailingslashit( $path ) ) === 0 );

		// Explicit Files URL — ignore defaults that simply copy home/site URL when root is above WP.
		if ( ! empty( $settings['public_url'] ) ) {
			$configured        = trailingslashit( esc_url_raw( $settings['public_url'] ) );
			$is_default_wp_url = ( $configured === $home_url || $configured === $site_url );
			if ( ! ( $root_above_wp && $is_default_wp_url ) ) {
				return $configured;
			}
		}

		// Root is the web docroot / parent of WP → connector streaming avoids /i/wp-content 404s.
		if ( $root_above_wp ) {
			return '';
		}

		if ( $path === $content_dir || strpos( $path, $content_dir . '/' ) === 0 ) {
			$relative = ltrim( substr( $path, strlen( $content_dir ) ), '/' );
			return trailingslashit( content_url( $relative ) );
		}

		if ( $path === $abspath || strpos( $path, $abspath . '/' ) === 0 ) {
			$relative = ltrim( substr( $path, strlen( $abspath ) ), '/' );
			return trailingslashit( home_url( '/' . $relative ) );
		}

		// Unknown root outside WP — safer to stream via connector than guess a public URL.
		return '';
	}
}

if ( ! function_exists( 'fma_elfinder_volume_file_public_url' ) ) {
	/**
	 * Build elFinder-compatible public URL for a file under a local volume (AFM-1045).
	 *
	 * @param string $volume_root   Absolute volume path.
	 * @param string $volume_url    Volume base URL (trailing slash).
	 * @param string $absolute_path Absolute file path.
	 * @return string
	 */
	function fma_elfinder_volume_file_public_url( $volume_root, $volume_url, $absolute_path ) {
		$volume_root   = wp_normalize_path( (string) $volume_root );
		$absolute_path = wp_normalize_path( (string) $absolute_path );
		$volume_url    = (string) $volume_url;
		if ( '' === $volume_root || '' === $volume_url || '' === $absolute_path ) {
			return '';
		}
		$root_prefix = trailingslashit( $volume_root );
		if ( 0 !== strpos( $absolute_path, $root_prefix ) ) {
			return '';
		}
		if ( class_exists( 'class_fma_permissions' ) ) {
			$alias_url = class_fma_permissions::build_public_alias_file_url( $absolute_path );
			if ( '' !== $alias_url ) {
				return $alias_url;
			}
		}
		$relative = ltrim( substr( $absolute_path, strlen( $volume_root ) ), '/' );
		if ( '' === $relative ) {
			return '';
		}
		$relative = str_replace( '\\', '/', $relative );
		return rtrim( $volume_url, '/' ) . '/' . str_replace( '%2F', '/', rawurlencode( $relative ) );
	}
}

if ( ! function_exists( 'fma_local_volume_tmb_dirname' ) ) {
	/**
	 * Subdirectory name for elFinder thumbnails on local volumes.
	 *
	 * Avoid dot-prefixed folders (e.g. ".tmb"): many stacks (Local WP, nginx) return 403
	 * for hidden paths under uploads, so grid previews never load even when files exist.
	 *
	 * @return string
	 */
	function fma_local_volume_tmb_dirname() {
		return 'fma-thumbnails';
	}
}

if ( ! function_exists( 'fma_apply_local_volume_thumbnail_options' ) ) {
	/**
	 * Ensure local elFinder volumes can generate/serve thumbnails (grid previews).
	 *
	 * @param array  $root Volume root config (by reference).
	 * @param string $path Absolute filesystem path for the volume.
	 * @param string $url  Public base URL for the volume (may be empty).
	 */
	function fma_apply_local_volume_thumbnail_options( &$root, $path, $url ) {
		if ( ! is_array( $root ) ) {
			return;
		}

		$driver = isset( $root['driver'] ) ? (string) $root['driver'] : '';
		if ( ! in_array( $driver, array( 'fma_local_filesystem', 'LocalFileSystem' ), true ) ) {
			return;
		}

		$tmb_dirname     = fma_local_volume_tmb_dirname();
		$root['tmbPath'] = $tmb_dirname;
		if ( empty( $root['tmbSize'] ) ) {
			$root['tmbSize'] = 128;
		}

		$path = wp_normalize_path( (string) $path );

		// When there is no public files URL (hide path / connector-only streaming), do not use
		// tmbFbSelf — it loads thumbs via direct file URLs which we intentionally proxy away.
		if ( '' === (string) $url ) {
			$root['dirUrlOwn'] = true;
			$root['tmbFbSelf'] = false;
			$root['tmbURL']    = '';
		} else {
			$root['tmbURL']    = trailingslashit( (string) $url ) . $tmb_dirname . '/';
			$root['tmbFbSelf'] = true;
			unset( $root['dirUrlOwn'] );
		}

		if ( $path !== '' && is_dir( $path ) && is_writable( $path ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- Direct stream I/O required for elFinder volume.
			$new_tmb_dir = trailingslashit( $path ) . $tmb_dirname;
			$legacy_tmb  = trailingslashit( $path ) . '.tmb';
			if ( is_dir( $legacy_tmb ) && ! is_dir( $new_tmb_dir ) ) {
				// One-time move so existing thumbs keep working without regeneration.
				if ( ! @rename( $legacy_tmb, $new_tmb_dir ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.rename_rename -- Non-fatal legacy thumb directory rename.
					wp_mkdir_p( $new_tmb_dir );
				}
			}
			if ( ! is_dir( $new_tmb_dir ) ) {
				wp_mkdir_p( $new_tmb_dir );
			}
		}
	}
}

if ( ! function_exists( 'fma_normalize_elfinder_local_roots' ) ) {
	/**
	 * Apply local volume URL + thumbnail options to every local root after Pro integrations merge.
	 *
	 * @param array $opts elFinder connector options.
	 * @return array
	 */
	function fma_normalize_elfinder_local_roots( $opts ) {
		if ( ! is_array( $opts ) || empty( $opts['roots'] ) || ! is_array( $opts['roots'] ) ) {
			return $opts;
		}

		foreach ( $opts['roots'] as &$root ) {
			if ( ! is_array( $root ) ) {
				continue;
			}
			$driver = isset( $root['driver'] ) ? (string) $root['driver'] : '';
			if ( ! in_array( $driver, array( 'fma_local_filesystem', 'LocalFileSystem' ), true ) ) {
				continue;
			}
			$path = isset( $root['path'] ) ? (string) $root['path'] : '';
			$url  = isset( $root['URL'] ) ? (string) $root['URL'] : '';
			fma_apply_local_volume_thumbnail_options( $root, $path, $url );
		}
		unset( $root );

		return $opts;
	}
}

add_filter( 'fma__opts_override', 'fma_normalize_elfinder_local_roots', 9999 );

if ( ! function_exists( 'fma_create_elfinder_connector' ) ) {
	/**
	 * Create a stream-safe elFinder connector instance.
	 *
	 * @param elFinder $elfinder Configured elFinder instance.
	 * @return elFinderConnector|fma_elFinderConnector
	 */
	function fma_create_elfinder_connector( $elfinder ) {
		if ( ! class_exists( 'elFinderConnector' ) ) {
			$autoload = defined( 'FMAFILEPATH' )
				? FMAFILEPATH . 'application/library/php/autoload.php'
				: WP_PLUGIN_DIR . '/file-manager-advanced/application/library/php/autoload.php';
			if ( file_exists( $autoload ) ) {
				require_once $autoload;
			}
		}

		if ( ! class_exists( 'fma_elFinderConnector' ) ) {
			$connector_file = defined( 'FMAFILEPATH' )
				? FMAFILEPATH . 'application/class_fma_elfinder_connector.php'
				: WP_PLUGIN_DIR . '/file-manager-advanced/application/class_fma_elfinder_connector.php';
			if ( file_exists( $connector_file ) && class_exists( 'elFinderConnector' ) ) {
				require_once $connector_file;
			}
		}

		if ( class_exists( 'fma_elFinderConnector' ) ) {
			return new fma_elFinderConnector( $elfinder );
		}

		return new elFinderConnector( $elfinder );
	}
}

if ( ! function_exists( 'fma_elfinder_hash_is_trash_volume' ) ) {
	/**
	 * Whether an elFinder hash belongs to the shared Trash volume (id "1" → prefix t1_).
	 *
	 * @param string $hash elFinder node hash.
	 * @return bool
	 */
	function fma_elfinder_hash_is_trash_volume( $hash ) {
		return is_string( $hash ) && strpos( $hash, 't1_' ) === 0;
	}
}

if ( ! function_exists( 'fma_elfinder_paste_is_cut_into_trash' ) ) {
	/**
	 * Cut-paste from a normal volume into the Trash volume (delete-to-trash).
	 *
	 * @param array|null $args elFinder paste args.
	 * @return bool
	 */
	function fma_elfinder_paste_is_cut_into_trash( $args ) {
		if ( ! is_array( $args ) || empty( $args['cut'] ) || empty( $args['dst'] ) ) {
			return false;
		}
		if ( ! function_exists( 'fma_elfinder_hash_is_trash_volume' ) || ! fma_elfinder_hash_is_trash_volume( $args['dst'] ) ) {
			return false;
		}
		if ( empty( $args['targets'] ) || ! is_array( $args['targets'] ) ) {
			return false;
		}
		foreach ( $args['targets'] as $hash ) {
			if ( is_string( $hash ) && fma_elfinder_hash_is_trash_volume( $hash ) ) {
				return false;
			}
		}
		return true;
	}
}

if ( ! function_exists( 'fma_elfinder_request_sources_include_trash' ) ) {
	/**
	 * Detect paste/duplicate/restore operations that read from the Trash volume.
	 *
	 * @param string     $cmd  elFinder command.
	 * @param array|null $args Command arguments from the bind callback.
	 * @return bool
	 */
	function fma_elfinder_request_sources_include_trash( $cmd, $args = null ) {
		if ( ! in_array( $cmd, array( 'paste', 'duplicate', 'restore' ), true ) ) {
			return false;
		}

		// Delete-to-trash uses paste+cut with dst=Trash; sources are on the main volume, not Trash.
		if ( 'paste' === $cmd && fma_elfinder_paste_is_cut_into_trash( $args ) ) {
			return false;
		}

		$hashes = array();
		if ( is_array( $args ) ) {
			foreach ( array( 'target', 'targets', 'src', 'dst' ) as $key ) {
				if ( empty( $args[ $key ] ) ) {
					continue;
				}
				$hashes = array_merge( $hashes, (array) $args[ $key ] );
			}
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended,WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- elFinder connector; read-only hash inspection.
		if ( isset( $_REQUEST['target'] ) ) {
			$hashes[] = sanitize_text_field( wp_unslash( $_REQUEST['target'] ) );
		}
		if ( isset( $_REQUEST['targets'] ) ) {
			$raw_targets = (array) wp_unslash( $_REQUEST['targets'] );
			$hashes      = array_merge( $hashes, array_map( 'sanitize_text_field', $raw_targets ) );
		}
		if ( isset( $_POST['targets'] ) ) {
			$raw_targets = (array) wp_unslash( $_POST['targets'] );
			$hashes      = array_merge( $hashes, array_map( 'sanitize_text_field', $raw_targets ) );
		}
		if ( isset( $_REQUEST['clipboard'] ) ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- elFinder JSON clipboard; individual hashes sanitized below.
			$clipboard = json_decode( wp_unslash( $_REQUEST['clipboard'] ), true );
			if ( is_array( $clipboard ) ) {
				foreach ( $clipboard as $item ) {
				if ( is_array( $item ) && ! empty( $item['hash'] ) ) {
					$hashes[] = sanitize_text_field( (string) $item['hash'] );
				}
				}
			}
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended,WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		foreach ( $hashes as $hash ) {
			if ( fma_elfinder_hash_is_trash_volume( $hash ) ) {
				return true;
			}
		}

		return false;
	}
}

if ( ! function_exists( 'fma_ensure_elfinder_common_temp_path' ) ) {
	/**
	 * Ensure elFinder has a writable commonTempPath (onetime Open URLs, zipdl, remote archive).
	 *
	 * @param array $opts elFinder options.
	 * @return array
	 */
	function fma_ensure_elfinder_common_temp_path( $opts ) {
		if ( ! is_array( $opts ) ) {
			return $opts;
		}
		$existing = isset( $opts['commonTempPath'] ) ? (string) $opts['commonTempPath'] : '';
		if ( '' !== $existing && is_dir( $existing ) && is_writable( $existing ) ) {
			return $opts;
		}
		$tmp = '';
		if ( function_exists( 'wp_upload_dir' ) ) {
			$uploads = wp_upload_dir();
			if ( empty( $uploads['error'] ) && ! empty( $uploads['basedir'] ) ) {
				$candidate = trailingslashit( $uploads['basedir'] ) . 'afm-tmp';
				if ( wp_mkdir_p( $candidate ) && is_writable( $candidate ) ) {
					$tmp = $candidate;
				}
			}
		}
		if ( '' === $tmp ) {
			$sys = function_exists( 'sys_get_temp_dir' ) ? sys_get_temp_dir() : '';
			if ( is_string( $sys ) && '' !== $sys && is_writable( $sys ) ) {
				$tmp = $sys;
			}
		}
		if ( '' !== $tmp ) {
			$opts['commonTempPath'] = $tmp;
		}
		return $opts;
	}
	add_filter( 'fma__opts_override', 'fma_ensure_elfinder_common_temp_path', 5 );
}

if ( ! function_exists( 'fma_suppress_connector_php_noise' ) ) {
	/**
	 * Keep elFinder AJAX responses as pure JSON on PHP 8.2+.
	 *
	 * Vendor elFinder still uses deprecated ["self","method"] callables for ZipArchive.
	 * On PHP 8+, WP's error handler can print E_DEPRECATED even when error_reporting
	 * masks them — that HTML breaks folder zipdl ("Data is not JSON").
	 * Do not edit application/library; swallow connector-time noise here instead.
	 *
	 * @return callable Restore callback.
	 */
	function fma_suppress_connector_php_noise() {
		$previous_reporting = error_reporting();
		error_reporting( $previous_reporting & ~E_DEPRECATED & ~E_USER_DEPRECATED );

		$previous_display = ini_get( 'display_errors' );
		// phpcs:ignore WordPress.PHP.IniSet.display_errors_Disallowed -- Connector JSON must not include HTML notices.
		ini_set( 'display_errors', '0' );

		$previous_handler = set_error_handler(
			static function ( $errno, $errstr, $errfile = '', $errline = 0 ) {
				if ( E_DEPRECATED === $errno || E_USER_DEPRECATED === $errno ) {
					return true;
				}
				// elFinder temp cleanup during zipdl often races; warnings corrupt JSON after the payload.
				if ( E_WARNING === $errno && is_string( $errstr ) ) {
					if ( false !== strpos( $errstr, 'chmod():' ) || false !== strpos( $errstr, 'unlink(' ) ) {
						return true;
					}
				}
				return false;
			}
		);

		return static function () use ( $previous_reporting, $previous_display, $previous_handler ) {
			if ( null !== $previous_handler ) {
				set_error_handler( $previous_handler );
			} else {
				restore_error_handler();
			}
			error_reporting( $previous_reporting );
			if ( false !== $previous_display && null !== $previous_display ) {
				// phpcs:ignore WordPress.PHP.IniSet.display_errors_Disallowed -- Restore prior display_errors after connector.
				ini_set( 'display_errors', (string) $previous_display );
			}
		};
	}
}

if ( ! function_exists( 'fma_set_elfinder_download_notify_cookie' ) ) {
	/**
	 * Close elFinder's "Downloading files" notify via the elfdl{reqid} cookie.
	 *
	 * Stock elFinder sets this cookie with urlencode($cpath), which breaks
	 * document.cookie matching on WordPress admin paths — the popup stays stuck
	 * even after the file downloads. AFM stream / zipdl endpoints also never set
	 * it. Always set a readable path (no encoding) when cpath+reqid are present.
	 *
	 * @return void
	 */
	function fma_set_elfinder_download_notify_cookie() {
		if ( empty( $_REQUEST['cpath'] ) || empty( $_REQUEST['reqid'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Cookie handshake only; download auth is separate.
			return;
		}
		$cpath = sanitize_text_field( wp_unslash( (string) $_REQUEST['cpath'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Cookie handshake only; download auth is separate.
		$reqid = preg_replace( '/[^0-9a-fA-F]/', '', (string) wp_unslash( $_REQUEST['reqid'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Cookie handshake only; download auth is separate.
		if ( '' === $cpath || '' === $reqid || '/' !== $cpath[0] || false !== strpos( $cpath, '..' ) ) {
			return;
		}
		// httponly must be false — elFinder JS reads document.cookie to dismiss the notify.
		if ( PHP_VERSION_ID >= 70300 ) {
			setcookie(
				'elfdl' . $reqid,
				'1',
				array(
					'expires'  => 0,
					'path'     => $cpath,
					'secure'   => is_ssl(),
					'httponly' => false,
					'samesite' => 'Lax',
				)
			);
			return;
		}
		setcookie( 'elfdl' . $reqid, '1', 0, $cpath, '', is_ssl(), false );
	}
}
