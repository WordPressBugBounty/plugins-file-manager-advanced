<?php
/**
 * Uninstall handler — always removes secrets; optional full cleanup via setting.
 *
 * @package File Manager Advanced
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/application/fma-cleanup.php';
require_once __DIR__ . '/application/class_fma_permissions.php';

if ( class_exists( 'class_fma_permissions' ) ) {
	class_fma_permissions::cleanup_public_files_routing_artifacts();
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- WP uninstall bootstrap; file-scoped variables.
$fma_settings   = get_option( 'fmaoptions', array() );
$fma_delete_all = is_array( $fma_settings ) && isset( $fma_settings['fma_delete_data_on_uninstall'] ) && '1' === (string) $fma_settings['fma_delete_data_on_uninstall'];

if ( $fma_delete_all ) {
	fma_cleanup_plugin_data();
} else {
	// Always remove sensitive files even when user keeps settings.
	$private_keys_dir = trailingslashit( WP_CONTENT_DIR ) . 'afm-private/googlecloud-keys';
	if ( is_dir( $private_keys_dir ) ) {
		$files = glob( trailingslashit( $private_keys_dir ) . '*' );
		if ( is_array( $files ) ) {
			foreach ( $files as $file ) {
				if ( is_file( $file ) && ! in_array( basename( $file ), array( '.htaccess', 'index.php' ), true ) ) {
					wp_delete_file( $file );
				}
			}
		}
	}
	delete_option( 'fma_recommend_smtp_site_key' );
}
