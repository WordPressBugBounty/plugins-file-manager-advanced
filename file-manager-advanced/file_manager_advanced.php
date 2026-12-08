<?php
/**
	Plugin Name: File Manager Advanced
	Plugin URI: https://wordpress.org/plugins/file-manager-advanced
	Description: Use File Manager Advanced to manage WordPress files, create archives, monitor storage limits, and build document libraries directly from your dashboard.
	Author: wpexpertsio
	Version: 6.0.1
	Author URI: https://wpexperts.io
	License: GPLv2 or later
	License URI: https://www.gnu.org/licenses/gpl-2.0.html
	Requires at least: 6.6
	Requires PHP: 7.4
	Text Domain: file-manager-advanced
**/

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Plugin bootstrap; fma_* identifiers and Freemius hooks are public API.

if ( ! defined( 'FMA_PLUGIN_FILE' ) ) {
	define( 'FMA_PLUGIN_FILE', __FILE__ );
}

require_once __DIR__ . '/application/fma-cleanup.php';
// AFM-1095: polyfill disabled fpassthru/stream_copy_to_stream before zipdl + connector.
require_once __DIR__ . '/application/fma-stream-polyfills.php';
require_once __DIR__ . '/application/fma-zipdl.php';

/**
 * Integrate Freemius SDK
 *
 * @package Advance File Manager
 */

if ( ! function_exists( 'fma_fs' ) ) {
	// Create a helper function for easy SDK access.
	function fma_fs() {
		global $fma_fs;

		if ( ! isset( $fma_fs ) ) {
			// Include Freemius SDK.
			require_once __DIR__ . '/vendor/freemius/start.php';

			$fma_fs = fs_dynamic_init(
				array(
					'id'             => '22156',
					'slug'           => 'file-manager-advanced',
					'premium_slug'   => 'advanced-file-manager-pro',
					'type'           => 'plugin',
					'public_key'     => 'pk_0fd5cbcb84f5aa475cb00b852ceaf',
					'is_premium'     => false,
					'has_addons'     => false,
					'has_paid_plans' => false,
					'menu'           => array(
						'slug'       => 'file_manager_advanced_ui',
						'first-path' => 'admin.php?page=file_manager_advanced_ui',
						'contact'    => false,
						'support'    => false,
						'account'    => false,
					),
				)
			);
		}

		return $fma_fs;
	}

	// Init Freemius.
	fma_fs();
	// Signal that SDK was initiated.
	do_action( 'fma_fs_loaded' );

	// Hook into Freemius after_uninstall action
	// This hook fires when plugin is uninstalled through Freemius SDK
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Freemius SDK contract hook slug.
	add_action( 'fs_after_uninstall_file-manager-advanced', 'fma_freemius_after_uninstall', 10, 0 );
}

/**
 * Loading constants
 */
require_once 'constants.php';
require_once __DIR__ . '/application/fma-scoped-autoloaders.php';
require_once __DIR__ . '/application/fma-library-assets.php';
require_once FMAFILEPATH . 'application/fma-elfinder-helpers.php';
require_once FMAFILEPATH . 'application/fma-trash-access.php';
require_once FMAFILEPATH . 'application/class_fma_permissions.php';
require_once FMAFILEPATH . 'application/fma-public-alias-routing.php';
require_once FMAFILEPATH . 'application/fma-oauth-legacy-redirect.php';

function fma_get_installed_pro_version() {
	if ( function_exists( 'fma_is_pro_plugin_installed' ) && ! fma_is_pro_plugin_installed() ) {
		return '';
	}
	$pro_main = function_exists( 'fma_get_pro_plugin_main_file' ) ? fma_get_pro_plugin_main_file() : '';
	if ( $pro_main === '' || ! function_exists( 'get_file_data' ) ) {
		return '';
	}
	$data = get_file_data( $pro_main, array( 'Version' => 'Version' ) );
	return ! empty( $data['Version'] ) ? $data['Version'] : '';
}

if ( ! function_exists( 'fma_has_outdated_pro_package' ) ) {
	/**
	 * Pro is installed on disk but below the minimum for the current Free major line.
	 *
	 * @return bool
	 */
	function fma_has_outdated_pro_package() {
		if ( ! function_exists( 'fma_has_react_admin_navigation' ) || ! fma_has_react_admin_navigation() ) {
			return false;
		}
		if ( ! function_exists( 'fma_is_pro_plugin_installed' ) || ! fma_is_pro_plugin_installed() ) {
			return false;
		}
		$pro_version = fma_get_installed_pro_version();
		if ( $pro_version === '' ) {
			return false;
		}
		$required = function_exists( 'fma_get_required_pro_version' ) ? fma_get_required_pro_version() : '4.0.1';
		return version_compare( $pro_version, $required, '<' );
	}
}

if ( ! function_exists( 'fma_is_file_manager_blocked_by_outdated_pro' ) ) {
	/**
	 * Soft compatibility gate (AFM-1060 / G11): block the Free UI when outdated Pro stays active.
	 * Does not deactivate the user's Pro plugin.
	 *
	 * @return bool
	 */
	function fma_is_file_manager_blocked_by_outdated_pro() {
		return fma_has_outdated_pro_package()
			&& function_exists( 'fma_is_pro_plugin_active' )
			&& fma_is_pro_plugin_active();
	}
}

if ( ! function_exists( 'fma_pro_version_notice' ) ) {
	function fma_pro_version_notice_context_allowed() {
		if ( ! is_admin() ) {
			return false;
		}

		if ( fma_has_outdated_pro_package() ) {
			$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
			if ( $screen && isset( $screen->id ) && 'plugins' === $screen->id ) {
				return true;
			}
		}

		$page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only request data; capability or connector auth applies.
		if ( '' !== $page && ( 0 === strpos( $page, 'file_manager_advanced' ) || 0 === strpos( $page, 'afmp-' ) ) ) {
			return true;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && isset( $screen->id ) && is_string( $screen->id ) ) {
			return false !== strpos( $screen->id, 'file_manager_advanced' ) || false !== strpos( $screen->id, 'afmp-' );
		}

		return false;
	}

	function fma_pro_version_notice() {
		if ( ! fma_has_outdated_pro_package() ) {
			return;
		}
		$pro_version  = fma_get_installed_pro_version();
		$required_pro = fma_get_required_pro_version();
		if ( ! current_user_can( 'manage_options' ) || ! fma_pro_version_notice_context_allowed() || $pro_version === '' ) {
			return;
		}

		$notice_signature  = FMA_VERSION . '|' . $required_pro . '|' . $pro_version;
		$dismissed_version = (string) get_user_meta( get_current_user_id(), 'fma_pro_version_notice_dismissed_version', true );
		if ( hash_equals( $dismissed_version, $notice_signature ) ) {
			return;
		}

		printf(
			'<div class="notice notice-error is-dismissible fma-pro-version-notice" data-nonce="%1$s"><div class="fma-pro-version-notice__content"><div class="fma-pro-version-notice__message"><p><strong>%2$s</strong> %3$s <strong>%4$s</strong>.</p><span>%5$s</span></div><a class="button button-primary fma-pro-version-notice__action" href="%6$s" target="_blank" rel="noopener noreferrer">%7$s</a></div><style>.fma-pro-version-notice{border-left-width:4px;margin:20px 0;padding:0}.fma-pro-version-notice__content{align-items:center;display:flex;gap:16px;min-height:54px;padding:12px 42px 12px 16px}.fma-pro-version-notice__message{flex:1;min-width:220px}.fma-pro-version-notice__message p{font-size:15px;line-height:1.4;margin:0 0 2px}.fma-pro-version-notice__message span{color:#50575e;font-size:13px;line-height:1.4}.fma-pro-version-notice__action{flex:0 0 auto;margin:0;white-space:nowrap}@media screen and (max-width:600px){.fma-pro-version-notice__content{align-items:flex-start;flex-direction:column;gap:10px;padding-right:42px}.fma-pro-version-notice__action{width:100%%}}</style></div>',
			esc_attr( wp_create_nonce( 'fma_dismiss_pro_version_notice' ) ),
			esc_html(
				sprintf(
					/* translators: %s: File Manager Advanced plugin version number. */
					__( 'File Manager Advanced %s', 'file-manager-advanced' ),
					FMA_VERSION
				)
			),
			esc_html__( 'requires', 'file-manager-advanced' ),
			esc_html(
				sprintf(
					/* translators: %s: required File Manager Advanced Pro version number. */
					__( 'File Manager Advanced Pro %s', 'file-manager-advanced' ),
					$required_pro
				)
			),
			esc_html__( 'Update the Pro plugin to match this Free version. File Manager stays disabled until Pro is updated (Pro is not deactivated automatically).', 'file-manager-advanced' ),
			esc_url( 'https://objectsws.atlassian.net/servicedesk/customer/portal/37' ),
			esc_html__( 'Get Pro Plugin', 'file-manager-advanced' )
		);
	}

	function fma_dismiss_pro_version_notice() {
		check_ajax_referer( 'fma_dismiss_pro_version_notice', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		$pro_version = fma_get_installed_pro_version();
		$required    = fma_get_required_pro_version();
		$signature   = FMA_VERSION . '|' . $required . '|' . $pro_version;
		update_user_meta( get_current_user_id(), 'fma_pro_version_notice_dismissed_version', $signature );
		wp_send_json_success();
	}

	function fma_pro_version_notice_dismiss_script() {
		if ( ! fma_has_outdated_pro_package() ) {
			return;
		}
		?>
		<script>
		jQuery(document).on('click', '.fma-pro-version-notice .notice-dismiss', function () {
			jQuery.post(ajaxurl, {action: 'fma_dismiss_pro_version_notice', nonce: jQuery(this).closest('.fma-pro-version-notice').data('nonce')});
		});
		</script>
		<?php
	}

	add_action( 'admin_notices', 'fma_pro_version_notice' );
	add_action( 'wp_ajax_fma_dismiss_pro_version_notice', 'fma_dismiss_pro_version_notice' );
	add_action( 'admin_footer', 'fma_pro_version_notice_dismiss_script' );
}

/**
 * Freemius after_uninstall hook callback
 * This hook fires when plugin is uninstalled through Freemius SDK
 * This is the most reliable method as Freemius handles the uninstall process
 */
function fma_freemius_after_uninstall() {
	// Check if user has enabled data deletion on uninstall
	$settings                 = get_option( 'fmaoptions', array() );
	$delete_data_on_uninstall = isset( $settings['fma_delete_data_on_uninstall'] ) && '1' === $settings['fma_delete_data_on_uninstall'];

	// If setting is disabled, don't delete data
	if ( ! $delete_data_on_uninstall ) {
		return;
	}

	// Run cleanup when Freemius uninstall hook fires
	fma_cleanup_plugin_data();
}


/*
 * Advanced File Manager
 * Text Domain
 */
add_action( 'plugins_loaded', 'advanced_file_manager_load_text_domain' );
function advanced_file_manager_load_text_domain() {
	$domain = dirname( plugin_basename( __FILE__ ) );
	$locale = apply_filters( 'plugin_locale', get_locale(), $domain );
	load_textdomain( $domain, trailingslashit( WP_LANG_DIR ) . 'plugins/' . $domain . '-' . $locale . '.mo' );
	// phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound -- Loads bundled MO files when core language packs are absent.
	load_plugin_textdomain( $domain, false, basename( __DIR__ ) . '/languages/' );
}

/**
 * Main application
 */
if ( is_admin() ) {
	include 'application/class_fma_main.php';
	new class_fma_main();
}
/**
 * Shortcode class
 */
require 'application/class_fma_shortcode.php';
require_once 'application/class_fma_notification_message.php';
require 'application/rest-api/class-fma-controller.php';
