<?php
/**
 * Lazy, scoped autoloaders for bundled libraries (G00-016 hygiene).
 *
 * Avoids loading Composer dev trees (phpunit/sebastian) and limits global namespace pollution.
 *
 * @package File Manager Advanced
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Scoped autoloaders; fma_* prefix is the public API.

if ( ! function_exists( 'fma_register_svg_sanitizer_autoloader' ) ) {
	/**
	 * Register PSR-4 autoload for enshrined\svgSanitize from application/svg-sanitizer/src/ only.
	 *
	 * @return void
	 */
	function fma_register_svg_sanitizer_autoloader() {
		static $registered = false;
		if ( $registered ) {
			return;
		}
		$registered = true;

		spl_autoload_register(
			static function ( $class ) { // phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames -- Matches upstream API parameter name.
				$prefix = 'enshrined\\svgSanitize\\';
				if ( strpos( $class, $prefix ) !== 0 ) {
					return;
				}
				$relative = substr( $class, strlen( $prefix ) );
				$relative = str_replace( '\\', '/', $relative );
				$file     = FMAFILEPATH . 'application/svg-sanitizer/src/' . $relative . '.php';
				if ( is_readable( $file ) ) {
					require_once $file;
				}
			},
			true,
			true
		);
	}

	/**
	 * Ensure SVG Sanitizer classes are available.
	 *
	 * @return void
	 */
	function fma_load_svg_sanitizer() {
		fma_register_svg_sanitizer_autoloader();
	}

	/**
	 * Load nikic/php-parser only when PHP debug analysis runs.
	 *
	 * @return void
	 */
	function fma_load_php_parser() {
		static $loaded = false;
		if ( $loaded ) {
			return;
		}
		$autoload = FMAFILEPATH . 'application/library/php-parser/vendor/autoload.php';
		if ( is_readable( $autoload ) ) {
			require_once $autoload;
		}
		$loaded = true;
	}
}
