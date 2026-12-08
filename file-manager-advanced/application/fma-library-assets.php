<?php
/**
 * Resolve elFinder / CodeMirror theme asset URLs (Free vs Pro library roots).
 *
 * @package File_Manager_Advanced
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Asset helpers; fma_* prefix is the public API.

if ( ! function_exists( 'fma_get_pro_plugin_library_path' ) ) {
	/**
	 * Absolute path to Pro plugin `assets/library/` (trailing slash) or empty.
	 *
	 * @return string
	 */
	function fma_get_pro_plugin_library_path() {
		static $cache = null;
		if ( null !== $cache ) {
			return $cache;
		}
		$cache    = '';
		$pro_main = function_exists( 'fma_get_pro_plugin_main_file' ) ? fma_get_pro_plugin_main_file() : '';
		if ( ! $pro_main ) {
			return $cache;
		}
		$path = trailingslashit( plugin_dir_path( $pro_main ) ) . 'assets/library/';
		if ( is_dir( $path ) ) {
			$cache = $path;
		}
		return $cache;
	}
}

if ( ! function_exists( 'fma_get_pro_plugin_library_url' ) ) {
	/**
	 * Public URL for Pro `assets/library/` (trailing slash) or empty.
	 *
	 * @return string
	 */
	function fma_get_pro_plugin_library_url() {
		static $cache = null;
		if ( null !== $cache ) {
			return $cache;
		}
		$cache    = '';
		$pro_main = function_exists( 'fma_get_pro_plugin_main_file' ) ? fma_get_pro_plugin_main_file() : '';
		if ( ! $pro_main ) {
			return $cache;
		}
		$path = trailingslashit( plugin_dir_path( $pro_main ) ) . 'assets/library/';
		if ( is_dir( $path ) ) {
			$cache = trailingslashit( plugins_url( 'assets/library/', $pro_main ) );
		}
		return $cache;
	}
}

if ( ! function_exists( 'fma_elfinder_pro_theme_slugs' ) ) {
	/**
	 * elFinder theme folder names shipped with Pro (not in the Free org package).
	 *
	 * @return string[]
	 */
	function fma_elfinder_pro_theme_slugs() {
		return array( 'bootstrap', 'dark', 'grey', 'm-light', 'moono', 'windows10' );
	}
}

if ( ! function_exists( 'fma_codemirror_free_theme_slugs' ) ) {
	/**
	 * CodeMirror theme CSS basenames available in the Free plugin.
	 *
	 * @return string[]
	 */
	function fma_codemirror_free_theme_slugs() {
		return array( '3024-day', '3024-night', 'base16-dark', 'base16-light' );
	}
}

if ( ! function_exists( 'fma_elfinder_theme_css_url' ) ) {
	/**
	 * Full URL to an elFinder theme stylesheet, or empty if not applicable.
	 *
	 * @param string $theme Theme slug.
	 * @return string
	 */
	function fma_elfinder_theme_css_url( $theme ) {
		$theme = sanitize_file_name( (string) $theme );
		if ( '' === $theme || 'light' === $theme ) {
			return '';
		}
		$rel      = 'themes/' . $theme . '/css/theme.css';
		$pro_path = fma_get_pro_plugin_library_path();
		if ( $pro_path && in_array( $theme, fma_elfinder_pro_theme_slugs(), true ) ) {
			$absolute = $pro_path . $rel;
			if ( is_readable( $absolute ) ) {
				return fma_get_pro_plugin_library_url() . $rel;
			}
		}
		$free_abs = FMAFILEPATH . 'application/library/' . $rel;
		if ( is_readable( $free_abs ) ) {
			return FMA_PLUGIN_URL . 'application/library/' . $rel;
		}
		return '';
	}
}

if ( ! function_exists( 'fma_codemirror_theme_css_url' ) ) {
	/**
	 * Full URL to a CodeMirror theme stylesheet, or empty for default / missing.
	 *
	 * @param string $slug Theme basename without .css.
	 * @return string
	 */
	function fma_codemirror_theme_css_url( $slug ) {
		$slug = sanitize_file_name( (string) $slug );
		if ( '' === $slug || 'default' === $slug ) {
			return '';
		}
		$free_abs = FMA_CM_THEMES_PATH . '/' . $slug . '.css';
		if ( is_readable( $free_abs ) ) {
			return FMA_PLUGIN_URL . 'application/library/codemirror/theme/' . $slug . '.css';
		}
		$pro_path = fma_get_pro_plugin_library_path();
		if ( $pro_path ) {
			$pro_abs = $pro_path . 'codemirror/theme/' . $slug . '.css';
			if ( is_readable( $pro_abs ) ) {
				return fma_get_pro_plugin_library_url() . 'codemirror/theme/' . $slug . '.css';
			}
		}
		return '';
	}
}

if ( ! function_exists( 'fma_codemirror_themes_scan_paths' ) ) {
	/**
	 * Directories to scan for CodeMirror theme CSS (Free always; Pro when present).
	 *
	 * @return string[]
	 */
	function fma_codemirror_themes_scan_paths() {
		$paths = array( FMA_CM_THEMES_PATH );
		$pro   = fma_get_pro_plugin_library_path();
		if ( $pro ) {
			$pro_themes = $pro . 'codemirror/theme/';
			if ( is_dir( $pro_themes ) ) {
				$paths[] = $pro_themes;
			}
		}
		return $paths;
	}
}

if ( ! function_exists( 'fma_enqueue_elfinder_codemirror_assets' ) ) {
	/**
	 * Load CodeMirror from WordPress core only (AFM-1060 / G13).
	 *
	 * @param string $library_url Unused; kept for call-site compatibility.
	 * @return void
	 */
	function fma_enqueue_elfinder_codemirror_assets( $library_url ) {
		unset( $library_url );
		wp_enqueue_style( 'wp-codemirror' );
		wp_enqueue_script( 'wp-codemirror' );

		wp_register_script( 'fma-codemirror-bridge', false, array( 'wp-codemirror' ), FMA_VERSION, true );
		wp_enqueue_script( 'fma-codemirror-bridge' );
		wp_add_inline_script(
			'fma-codemirror-bridge',
			'(function(w){if(w.wp&&w.wp.CodeMirror){w.CodeMirror=w.wp.CodeMirror;}})(window);',
			'after'
		);

		wp_register_style( 'codemirror', false, array( 'wp-codemirror' ), false );
		wp_enqueue_style( 'codemirror' );
		wp_register_script( 'codemirror', false, array( 'wp-codemirror', 'fma-codemirror-bridge' ), false, true );
		wp_enqueue_script( 'codemirror' );
	}
}
