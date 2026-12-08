<?php
/**
 * Shared uninstall / cleanup routines.
 *
 * @package File Manager Advanced
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Uninstall cleanup; fma_* is the public API.

if ( ! function_exists( 'fma_cleanup_plugin_data' ) ) {
	/**
	 * Remove plugin options, posts, tables, and private key storage.
	 */
	function fma_cleanup_plugin_data() {
		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.SchemaChange,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Intentional uninstall cleanup via $wpdb.

		if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
			wp_clear_scheduled_hook( 'fma_zipdl_cleanup_event' );
		}

		$option_keys = array(
			'fmaoptions',
			'fma_hide_review_section',
			'fma_blocks_dummy_data_created',
			'_fma_banner_hide',
			'_fma_banner_minimize',
			'fma_recommend_smtp_site_key',
			'fma_recommend_smtp_data_consent',
			'afmp__github_settings',
			'afmp__onedrive_settings',
			'afmp__googledrive_settings',
			'afmp__googlecloud_settings',
			'afmp__dropbox_settings',
			'afmp__amazons3_settings',
			'afmp__pcloud_settings',
			'afmp__cloudflarer2_settings',
			'afmp__wasabi_settings',
			'afmp__email_notification_settings',
			'afmp__slack_notification_settings',
			'afmp__onedrive_access_token',
			'afmp__onedrive_refresh_token',
			'afmp__onedrive_token_expiry',
			'afmp__dropbox_authentication_token',
			'afmp__dropbox_refresh_token',
			'afmp__dropbox_token_expiry',
			'afmp__pcloud_authentication_token',
			'afmp__pcloud_locationid',
			'afmp__googledrive_authentication_token',
			'afmp__googledrive_refresh_token',
			'afmp__googledrive_token_expiry',
			'afmp__googledrive_access_token',
		);

		if ( ! empty( $option_keys ) ) {
			$option_placeholders = implode( ',', array_fill( 0, count( $option_keys ), '%s' ) );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Dynamic IN placeholders match option key count.
			$wpdb->query(
				$wpdb->prepare(
					"DELETE FROM {$wpdb->options} WHERE option_name IN ($option_placeholders)",
					$option_keys
				)
			);
		}

		$fma_blocks_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_type = %s",
				'fma_blocks'
			)
		);

		if ( ! empty( $fma_blocks_ids ) ) {
			$post_ids_placeholders = implode( ',', array_fill( 0, count( $fma_blocks_ids ), '%d' ) );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Dynamic IN placeholders match post ID count.
			$wpdb->query(
				$wpdb->prepare(
					"DELETE FROM {$wpdb->postmeta} WHERE post_id IN ($post_ids_placeholders)",
					$fma_blocks_ids
				)
			);
			$wpdb->query(
				$wpdb->prepare(
					"DELETE FROM {$wpdb->posts} WHERE post_type = %s",
					'fma_blocks'
				)
			);
		}

		$table_name = $wpdb->prefix . 'fm_filelogs';
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name from $wpdb->prefix only.
		$wpdb->query( "DROP TABLE IF EXISTS `{$table_name}`" );

		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( '_transient_fma_' ) . '%' ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( '_transient_timeout_fma_' ) . '%' ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( '_transient_afmp_' ) . '%' ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( '_transient_timeout_afmp_' ) . '%' ) );

		$user_meta_keys = array(
			'fma_pro_version_notice_dismissed_version',
			'afmp_ai_enabled',
			'afmp_gpt_api_key',
		);
		if ( ! empty( $user_meta_keys ) ) {
			$meta_placeholders = implode( ',', array_fill( 0, count( $user_meta_keys ), '%s' ) );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Dynamic IN placeholders match meta key count.
			$wpdb->query(
				$wpdb->prepare(
					"DELETE FROM {$wpdb->usermeta} WHERE meta_key IN ($meta_placeholders)",
					$user_meta_keys
				)
			);
		}

		if ( function_exists( 'is_multisite' ) && is_multisite() && ! empty( $option_keys ) ) {
			$site_meta_placeholders = implode( ',', array_fill( 0, count( $option_keys ), '%s' ) );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Dynamic IN placeholders match option key count.
			$wpdb->query(
				$wpdb->prepare(
					"DELETE FROM {$wpdb->sitemeta} WHERE meta_key IN ($site_meta_placeholders)",
					$option_keys
				)
			);
		}

		$private_roots = array( trailingslashit( WP_CONTENT_DIR ) . 'afm-private' );
		$zipdl_file    = __DIR__ . '/fma-zipdl.php';
		if ( is_readable( $zipdl_file ) ) {
			require_once $zipdl_file;
			if ( function_exists( 'fma_private_storage_root' ) ) {
				$private_roots[] = fma_private_storage_root();
			}
			if ( function_exists( 'fma_private_storage_site_id' ) ) {
				$private_roots[] = trailingslashit( WP_CONTENT_DIR ) . 'afm-private/' . fma_private_storage_site_id();
			}
		}
		$private_roots = array_unique( array_map( 'wp_normalize_path', $private_roots ) );
		foreach ( $private_roots as $private_root ) {
			$private_root = wp_normalize_path( untrailingslashit( (string) $private_root ) );
			// G00-008: never derive /zipdl or /*.zip from an empty/failed storage root.
			if ( '' === $private_root || '/' === $private_root ) {
				continue;
			}
			if ( function_exists( 'fma_is_safe_private_storage_path' ) && ! fma_is_safe_private_storage_path( $private_root ) ) {
				continue;
			}
			$private_zipdl_dir = trailingslashit( $private_root ) . 'zipdl';
			if ( function_exists( 'fma_is_safe_private_storage_path' ) && ! fma_is_safe_private_storage_path( $private_zipdl_dir ) ) {
				continue;
			}
			if ( is_dir( $private_zipdl_dir ) ) {
				$zip_files = glob( trailingslashit( $private_zipdl_dir ) . '*' );
				if ( is_array( $zip_files ) ) {
					foreach ( $zip_files as $zip_file ) {
						if ( is_file( $zip_file ) ) {
							wp_delete_file( $zip_file );
						}
					}
				}
			}
		}

		$private_keys_dir = trailingslashit( WP_CONTENT_DIR ) . 'afm-private/googlecloud-keys';
		if ( is_dir( $private_keys_dir ) ) {
			$iterator = new RecursiveIteratorIterator(
				new RecursiveDirectoryIterator( $private_keys_dir, FilesystemIterator::SKIP_DOTS ),
				RecursiveIteratorIterator::CHILD_FIRST
			);
			foreach ( $iterator as $file ) {
				if ( $file->isDir() ) {
					@rmdir( $file->getPathname() ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Non-fatal temp dir cleanup.
				} else {
					wp_delete_file( $file->getPathname() );
				}
			}
			@rmdir( $private_keys_dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Non-fatal temp dir cleanup.
			$parent = dirname( $private_keys_dir );
			if ( is_dir( $parent ) && 0 === count( glob( trailingslashit( $parent ) . '*' ) ) ) {
				@rmdir( $parent ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Non-fatal temp dir cleanup.
			}
		}

		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.SchemaChange,PluginCheck.Security.DirectDB.UnescapedDBParameter
	}
}
