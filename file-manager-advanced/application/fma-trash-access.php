<?php
/**
 * Shared Trash volume access (AFMIS-343 / AFM-1051).
 *
 * Non-admin users see the Trash volume but only items they deleted.
 * Administrators see the full shared trash.
 *
 * @package File Manager Advanced
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Legacy fma_* API shared with Pro; Plugin Check prefix sniff does not honor phpcs.xml prefixes.

/**
 * Source paths captured on paste.pre before a cut-into-trash move (ordered).
 *
 * @var string[]
 */
$fma_trash_pending_move_sources = array();

/**
 * Parent folder hash for the in-flight trash restore paste (paste.pre → paste bind).
 *
 * @var string
 */
$fma_trash_restore_open_target_hash = '';

/**
 * Remember restore destination folder hash from paste.pre fixup.
 *
 * @param string $hash elFinder directory hash.
 * @return void
 */
function fma_trash_set_restore_open_target_hash( $hash ) {
	global $fma_trash_restore_open_target_hash;
	$fma_trash_restore_open_target_hash = is_string( $hash ) ? $hash : '';
}

/**
 * @return string
 */
function fma_trash_take_restore_open_target_hash() {
	global $fma_trash_restore_open_target_hash;
	$hash                               = is_string( $fma_trash_restore_open_target_hash ) ? $fma_trash_restore_open_target_hash : '';
	$fma_trash_restore_open_target_hash = '';
	return $hash;
}

/**
 * Absolute path to the plugin trash storage directory (outside docroot when possible).
 *
 * @return string
 */
function fma_get_trash_storage_path() {
	if ( ! function_exists( 'fma_private_storage_root' ) ) {
		require_once __DIR__ . '/fma-zipdl.php';
	}
	$root = fma_private_storage_root();
	if ( '' === $root ) {
		return '';
	}
	return wp_normalize_path( trailingslashit( $root ) . 'trash' );
}

/**
 * Legacy trash path inside the plugin tree (pre–AFM-1060 / Free 6.0.0).
 *
 * @return string
 */
function fma_get_legacy_trash_storage_path() {
	return wp_normalize_path( FMAFILEPATH . 'application/library/files/.trash' );
}

/**
 * Whether a trash directory entry is internal (guards / elFinder noise), not user content.
 *
 * @param string $name Basename.
 * @return bool
 */
function fma_trash_is_internal_entry( $name ) {
	$name = (string) $name;
	return in_array(
		$name,
		array(
			'.',
			'..',
			'.htaccess',
			'index.php',
			'web.config',
			'.gitkeep',
			'.tmb',
			'.quarantine',
			'.fma-trash-meta.json',
		),
		true
	);
}

/**
 * Whether a directory contains user-trashed files/folders (ignores access guards).
 *
 * @param string $dir Absolute directory.
 * @return bool
 */
function fma_trash_dir_has_user_entries( $dir ) {
	$dir = wp_normalize_path( (string) $dir );
	if ( '' === $dir || ! is_dir( $dir ) ) {
		return false;
	}
	$scan = @scandir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Migration probe.
	if ( ! is_array( $scan ) ) {
		return false;
	}
	foreach ( $scan as $entry ) {
		if ( ! fma_trash_is_internal_entry( $entry ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Whether a trash tree contains real user files/symlinks (not empty folder shells).
 *
 * The shipped/plugin `.trash` often keeps empty `wp-content/uploads` mirrors after an
 * update; those must not be treated as recoverable trash on their own.
 *
 * @param string $dir Absolute directory.
 * @return bool
 */
function fma_trash_dir_has_user_files( $dir ) {
	$dir = wp_normalize_path( untrailingslashit( (string) $dir ) );
	if ( '' === $dir || ! is_dir( $dir ) ) {
		return false;
	}
	$scan = @scandir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Migration probe.
	if ( ! is_array( $scan ) ) {
		return false;
	}
	foreach ( $scan as $entry ) {
		if ( fma_trash_is_internal_entry( $entry ) ) {
			continue;
		}
		$path = $dir . '/' . $entry;
		if ( is_link( $path ) || is_file( $path ) ) {
			return true;
		}
		if ( is_dir( $path ) && fma_trash_dir_has_user_files( $path ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Candidate folders that may still hold Free 6.0.0 trash after an update.
 *
 * 6.0.0 stored trash in the plugin tree. WordPress plugin updates move the old
 * plugin under upgrade-temp-backup before replacing it.
 *
 * @return string[] Absolute paths.
 */
function fma_get_legacy_trash_candidate_paths() {
	$paths = array();

	// Prefer WP's pre-delete backup of the old plugin (still has real 6.0.0 trash).
	if ( defined( 'WP_CONTENT_DIR' ) ) {
		$paths[] = wp_normalize_path(
			trailingslashit( WP_CONTENT_DIR ) . 'upgrade-temp-backup/plugins/file-manager-advanced/application/library/files/.trash'
		);
	}

	// Sibling site-id trash dirs (http/https home_url fork) + leftover staging.
	if ( function_exists( 'fma_private_storage_root' ) ) {
		$current_root = fma_private_storage_root();
		$parent       = ( '' !== $current_root ) ? wp_normalize_path( dirname( $current_root ) ) : '';
		if ( '' !== $parent && is_dir( $parent ) && 'afm-private' === basename( $parent ) ) {
			$scan = @scandir( $parent ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( is_array( $scan ) ) {
				foreach ( $scan as $entry ) {
					if ( '.' === $entry || '..' === $entry || ! is_dir( $parent . '/' . $entry ) ) {
						continue;
					}
					$paths[] = wp_normalize_path( $parent . '/' . $entry . '/trash' );
					$paths[] = wp_normalize_path( $parent . '/' . $entry . '/trash-upgrade-staging' );
				}
			}
		}
	}

	// Current plugin tree last — often only empty mirror folders after a zip replace.
	$paths[] = fma_get_legacy_trash_storage_path();

	$out = array();
	foreach ( $paths as $path ) {
		$path = wp_normalize_path( untrailingslashit( (string) $path ) );
		if ( '' === $path || ! is_dir( $path ) ) {
			continue;
		}
		$out[ $path ] = $path;
	}
	return array_values( $out );
}

/**
 * Ensure private trash directory exists (and migrate legacy storage once).
 * Fail closed when access guards cannot be written (G02-002).
 *
 * @return string|false Absolute trash path or false on failure.
 */
function fma_ensure_trash_storage_dir() {
	if ( ! function_exists( 'fma_write_private_dir_access_guards' ) ) {
		require_once __DIR__ . '/fma-zipdl.php';
	}
	$private_root = fma_private_storage_root();
	$dir          = fma_get_trash_storage_path();
	if ( '' === $private_root || '' === $dir ) {
		return false;
	}
	if (
		function_exists( 'fma_path_appears_web_served' )
		&& fma_path_appears_web_served( $private_root )
		&& function_exists( 'fma_private_storage_may_use_web_served_root' )
		&& ! fma_private_storage_may_use_web_served_root( $private_root )
	) {
		return false;
	}
	if ( ! wp_mkdir_p( $dir ) ) {
		return false;
	}

	// Parent guards first; trash-dir guards after migrate so they are not mistaken for user items.
	if ( ! fma_write_private_dir_access_guards( $private_root ) ) {
		return false;
	}
	fma_maybe_migrate_content_private_storage( $private_root );
	fma_maybe_migrate_legacy_trash_storage( $dir );
	if ( ! fma_write_private_dir_access_guards( $dir ) ) {
		return false;
	}

	return $dir;
}

/**
 * Recursively merge a directory tree into destination (skip existing files).
 *
 * Empty source folders are not recreated on the destination (avoids empty
 * `wp-content/uploads` shells from the replacement plugin package).
 *
 * @param string $from Absolute source directory.
 * @param string $to   Absolute destination directory.
 * @return bool True when any file/dir was created.
 */
function fma_trash_recursive_copy_dir( $from, $to ) {
	$from = wp_normalize_path( untrailingslashit( (string) $from ) );
	$to   = wp_normalize_path( untrailingslashit( (string) $to ) );
	if ( '' === $from || '' === $to || ! is_dir( $from ) ) {
		return false;
	}
	$scan = @scandir( $from ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	if ( ! is_array( $scan ) ) {
		return false;
	}
	$copied = false;
	foreach ( $scan as $entry ) {
		if ( '.' === $entry || '..' === $entry ) {
			continue;
		}
		$src = $from . '/' . $entry;
		$dst = $to . '/' . $entry;
		if ( is_link( $src ) ) {
			if ( file_exists( $dst ) || is_link( $dst ) ) {
				continue;
			}
			if ( ! is_dir( $to ) && ! wp_mkdir_p( $to ) ) {
				continue;
			}
			$target = readlink( $src );
			if ( false !== $target && @symlink( $target, $dst ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_system_operations_symlink
				$copied = true;
			}
		} elseif ( is_dir( $src ) ) {
			if ( fma_trash_recursive_copy_dir( $src, $dst ) ) {
				$copied = true;
			}
		} elseif ( is_file( $src ) ) {
			if ( file_exists( $dst ) ) {
				continue;
			}
			if ( ! is_dir( $to ) && ! wp_mkdir_p( $to ) ) {
				continue;
			}
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_copy
			if ( @copy( $src, $dst ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				$copied = true;
			}
		}
	}
	return $copied;
}

/**
 * Copy user trash entries from a source folder into private trash (skip internals / existing).
 *
 * @param string $source Absolute source trash directory.
 * @param string $dest   Absolute destination trash directory.
 * @return bool True when any entry was copied.
 */
function fma_copy_user_trash_entries( $source, $dest ) {
	$source = wp_normalize_path( untrailingslashit( (string) $source ) );
	$dest   = wp_normalize_path( untrailingslashit( (string) $dest ) );
	if ( '' === $source || '' === $dest || $source === $dest || ! is_dir( $source ) || ! is_dir( $dest ) ) {
		return false;
	}

	$copied = false;
	$scan   = @scandir( $source ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	if ( ! is_array( $scan ) ) {
		return false;
	}

	foreach ( $scan as $entry ) {
		if ( fma_trash_is_internal_entry( $entry ) ) {
			continue;
		}
		$from = $source . '/' . $entry;
		$to   = $dest . '/' . $entry;
		if ( is_link( $from ) ) {
			if ( file_exists( $to ) || is_link( $to ) ) {
				continue;
			}
			$target = readlink( $from );
			if ( false !== $target && @symlink( $target, $to ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_system_operations_symlink
				$copied = true;
			}
		} elseif ( is_dir( $from ) ) {
			// Always merge directories so an empty early source cannot block a richer later source.
			if ( fma_trash_recursive_copy_dir( $from, $to ) ) {
				$copied = true;
			}
		} elseif ( is_file( $from ) ) {
			if ( file_exists( $to ) ) {
				continue;
			}
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_copy
			if ( @copy( $from, $to ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				$copied = true;
			}
		}
	}

	// Merge ownership meta when present.
	$src_meta = $source . '/.fma-trash-meta.json';
	$dst_meta = $dest . '/.fma-trash-meta.json';
	if ( is_readable( $src_meta ) && function_exists( 'fma_private_storage_read_trash_items' ) && function_exists( 'fma_private_storage_write_trash_items' ) ) {
		$src_items = fma_private_storage_read_trash_items( $src_meta );
		$dst_items = is_readable( $dst_meta ) ? fma_private_storage_read_trash_items( $dst_meta ) : array();
		if ( ! empty( $src_items ) && is_array( $src_items ) ) {
			$merged = is_array( $dst_items ) ? $dst_items : array();
			foreach ( $src_items as $key => $item ) {
				if ( ! isset( $merged[ $key ] ) ) {
					$merged[ $key ] = $item;
				}
			}
			if ( $merged !== $dst_items ) {
				fma_private_storage_write_trash_items( $dst_meta, $merged );
			}
		}
	}

	return $copied;
}

/**
 * Move trash data from Free 6.0.0 plugin/.trash (and WP upgrade backup) into private trash.
 *
 * @param string $dest_dir Destination trash directory.
 * @return void
 */
function fma_maybe_migrate_legacy_trash_storage( $dest_dir ) {
	$dest = wp_normalize_path( untrailingslashit( (string) $dest_dir ) );
	if ( '' === $dest || ! is_dir( $dest ) ) {
		return;
	}

	foreach ( fma_get_legacy_trash_candidate_paths() as $source ) {
		if ( $source === $dest || ! fma_trash_dir_has_user_files( $source ) ) {
			continue;
		}
		fma_copy_user_trash_entries( $source, $dest );
	}
}

/**
 * Run trash migration as soon as a Free plugin update finishes (while upgrade-temp-backup exists).
 *
 * @param WP_Upgrader $upgrader Upgrader instance.
 * @param array       $options  Upgrade options.
 * @return void
 */
function fma_migrate_trash_after_plugin_upgrade( $upgrader, $options ) {
	unset( $upgrader );
	if ( empty( $options['type'] ) || 'plugin' !== $options['type'] ) {
		return;
	}
	$plugins = array();
	if ( ! empty( $options['plugins'] ) && is_array( $options['plugins'] ) ) {
		$plugins = $options['plugins'];
	} elseif ( ! empty( $options['plugin'] ) && is_string( $options['plugin'] ) ) {
		$plugins = array( $options['plugin'] );
	}
	$hit = false;
	foreach ( $plugins as $plugin ) {
		if ( is_string( $plugin ) && false !== strpos( $plugin, 'file-manager-advanced/' ) ) {
			$hit = true;
			break;
		}
	}
	if ( ! $hit ) {
		return;
	}
	if ( function_exists( 'fma_ensure_trash_storage_dir' ) ) {
		fma_ensure_trash_storage_dir();
	}
}
add_action( 'upgrader_process_complete', 'fma_migrate_trash_after_plugin_upgrade', 5, 2 );

/**
 * Free-only 6.0.0 → 6.0.1: during a live plugin update WP still has the old
 * code in memory, so upgrader_process_complete above is not registered yet.
 * When WP re-includes this file mid-request (reactivate), upgrade-temp-backup
 * still holds the legacy .trash until shutdown. Migrate now and again on
 * shutdown (LIFO before core deletes the temp backup).
 */
( static function () {
	$upgrade_temp_trash = trailingslashit( WP_CONTENT_DIR ) . 'upgrade-temp-backup/plugins/file-manager-advanced/application/library/files/.trash';
	if ( ! is_dir( $upgrade_temp_trash ) ) {
		return;
	}
	if ( function_exists( 'fma_ensure_trash_storage_dir' ) ) {
		fma_ensure_trash_storage_dir();
	}
	register_shutdown_function(
		static function () {
			if ( function_exists( 'fma_ensure_trash_storage_dir' ) ) {
				fma_ensure_trash_storage_dir();
			}
		}
	);
} )();

/**
 * Path to JSON metadata index inside trash.
 *
 * @return string
 */
function fma_trash_meta_file_path() {
	return fma_get_trash_storage_path() . '/.fma-trash-meta.json';
}

/**
 * @return array{items:array<string,array>}
 */
function fma_trash_load_meta( $force_reload = false ) {
	static $cache = null;
	if ( null !== $cache && ! $force_reload ) {
		return $cache;
	}

	$cache  = array( 'items' => array() );
	$meta_file = fma_trash_meta_file_path();
	if ( ! is_readable( $meta_file ) ) {
		return $cache;
	}

	$raw = file_get_contents( $meta_file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local plugin meta file.
	if ( ! is_string( $raw ) || '' === $raw ) {
		return $cache;
	}

	$decoded = json_decode( $raw, true );
	if ( is_array( $decoded ) && isset( $decoded['items'] ) && is_array( $decoded['items'] ) ) {
		$cache = $decoded;
	}

	return $cache;
}

/**
 * @param array{items:array<string,array>} $meta Meta payload.
 */
function fma_trash_save_meta( array $meta ) {
	$dir = fma_get_trash_storage_path();
	if ( ! is_dir( $dir ) ) {
		wp_mkdir_p( $dir );
	}

	if ( ! isset( $meta['items'] ) || ! is_array( $meta['items'] ) ) {
		$meta['items'] = array();
	}

	$json = wp_json_encode( $meta );
	if ( ! is_string( $json ) ) {
		return;
	}

	file_put_contents( fma_trash_meta_file_path(), $json, LOCK_EX ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Plugin-local index.
	fma_trash_load_meta( true );
}

/**
 * Whether a paste command is a cut/move (into Trash).
 *
 * @param array|null $args elFinder paste args.
 * @return bool
 */
function fma_trash_paste_is_cut( $args ) {
	if ( is_array( $args ) && ! empty( $args['cut'] ) ) {
		return true;
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.NonceVerification.Missing -- elFinder connector.
	if ( isset( $_REQUEST['cut'] ) && absint( wp_unslash( $_REQUEST['cut'] ) ) ) {
		return true;
	}
	return false;
}

/**
 * Whether paste destination is the shared Trash volume.
 *
 * @param array|null $args   elFinder paste args.
 * @param object|null $volume Destination volume from bind callback.
 * @return bool
 */
function fma_trash_paste_targets_trash( $args, $volume ) {
	if ( is_array( $args ) && ! empty( $args['dst'] ) && function_exists( 'fma_elfinder_hash_is_trash_volume' ) ) {
		if ( fma_elfinder_hash_is_trash_volume( $args['dst'] ) ) {
			return true;
		}
	}
	return fma_is_trash_volume_instance( $volume );
}

/**
 * Resolve trash item owner user ID from metadata.
 *
 * @param string $trash_rel Relative path under trash.
 * @return int
 */
function fma_trash_lookup_owner_uid( $trash_rel ) {
	$trash_rel = (string) $trash_rel;
	if ( '' === $trash_rel ) {
		return 0;
	}

	$meta = fma_trash_load_meta();
	if ( ! empty( $meta['items'][ $trash_rel ]['uid'] ) ) {
		return (int) $meta['items'][ $trash_rel ]['uid'];
	}

	$decoded = rawurldecode( $trash_rel );
	if ( $decoded !== $trash_rel && ! empty( $meta['items'][ $decoded ]['uid'] ) ) {
		return (int) $meta['items'][ $decoded ]['uid'];
	}

	return 0;
}

/**
 * Relative path of an item inside trash (normalized, no leading slash).
 *
 * @param string $abs_path Absolute filesystem path.
 * @return string
 */
function fma_trash_relative_path( $abs_path ) {
	$root = untrailingslashit( fma_get_trash_storage_path() );
	$path = wp_normalize_path( (string) $abs_path );
	if ( $path === $root ) {
		return '';
	}
	if ( 0 !== strpos( $path, $root . '/' ) ) {
		return '';
	}
	return ltrim( substr( $path, strlen( $root ) ), '/' );
}

/**
 * Whether a volume instance is the shared Trash volume.
 *
 * @param object|null $volume elFinder volume driver.
 * @return bool
 */
function fma_is_trash_volume_instance( $volume ) {
	if ( ! is_object( $volume ) || ! method_exists( $volume, 'getRootPath' ) ) {
		return false;
	}
	$root = wp_normalize_path( untrailingslashit( (string) $volume->getRootPath() ) );
	return $root === untrailingslashit( fma_get_trash_storage_path() );
}

/**
 * Whether the current user has unrestricted visibility in Trash.
 *
 * @return bool
 */
function fma_trash_user_has_unrestricted_visibility() {
	return class_exists( 'class_fma_permissions' )
		&& class_fma_permissions::has_unrestricted_filesystem_access();
}

/**
 * Whether a trashed item is visible to the current user.
 *
 * @param string $trash_rel Relative path under trash (empty string = trash root — always visible).
 * @return bool
 */
function fma_trash_item_visible_to_current_user( $trash_rel ) {
	if ( fma_trash_user_has_unrestricted_visibility() ) {
		return true;
	}

	$trash_rel = (string) $trash_rel;
	if ( '' === $trash_rel ) {
		return true;
	}

	$user_id = get_current_user_id();
	if ( $user_id <= 0 ) {
		return false;
	}

	$owner = fma_trash_lookup_owner_uid( $trash_rel );
	if ( $owner <= 0 ) {
		// Legacy / admin trashes before metadata — hide from restricted users.
		return false;
	}

	return $owner === $user_id;
}

/**
 * Whether the current restricted user owns this path or any item under it.
 *
 * Used so intermediate mirror folders (wp-content, uploads) stay browsable when
 * the user's file lives deeper in the tree and flat aliases are unavailable.
 *
 * @param string $trash_rel Relative path under trash.
 * @return bool
 */
function fma_trash_restricted_user_owns_path_or_descendant( $trash_rel ) {
	if ( fma_trash_user_has_unrestricted_visibility() ) {
		return true;
	}
	$user_id = get_current_user_id();
	if ( $user_id <= 0 ) {
		return false;
	}
	$trash_rel = (string) $trash_rel;
	if ( fma_trash_item_visible_to_current_user( $trash_rel ) ) {
		return true;
	}
	$meta = fma_trash_load_meta();
	if ( empty( $meta['items'] ) || ! is_array( $meta['items'] ) ) {
		return false;
	}
	$prefix = ( '' === $trash_rel ) ? '' : $trash_rel . '/';
	foreach ( $meta['items'] as $key => $item ) {
		if ( ! is_string( $key ) || ! is_array( $item ) ) {
			continue;
		}
		if ( (int) ( $item['uid'] ?? 0 ) !== $user_id ) {
			continue;
		}
		if ( '' !== $prefix && 0 === strpos( $key, $prefix ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Clear captured pre-trash source paths.
 *
 * @return void
 */
function fma_trash_pending_move_sources_clear() {
	global $fma_trash_pending_move_sources;
	$fma_trash_pending_move_sources = array();
}

/**
 * Take captured source paths (and clear the buffer).
 *
 * @return string[]
 */
function fma_trash_pending_move_sources_take() {
	global $fma_trash_pending_move_sources;
	$sources = is_array( $fma_trash_pending_move_sources ) ? $fma_trash_pending_move_sources : array();
	fma_trash_pending_move_sources_clear();
	return $sources;
}

/**
 * Resolve absolute path from an elFinder hash on a non-trash volume.
 *
 * @param object|null $elfinder elFinder instance.
 * @param string      $hash     File hash.
 * @return string
 */
function fma_trash_absolute_path_from_elfinder_hash( $elfinder, $hash ) {
	if ( ! is_object( $elfinder ) || ! is_string( $hash ) || '' === $hash ) {
		return '';
	}
	if ( ! method_exists( $elfinder, 'getVolume' ) ) {
		return '';
	}
	$volume = $elfinder->getVolume( $hash );
	if ( ! $volume || fma_is_trash_volume_instance( $volume ) ) {
		return '';
	}
	if ( method_exists( $elfinder, 'realpath' ) ) {
		$path = $elfinder->realpath( $hash );
		if ( is_string( $path ) && '' !== $path ) {
			return wp_normalize_path( $path );
		}
	}
	if ( method_exists( $volume, 'getPath' ) ) {
		$path = $volume->getPath( $hash );
		if ( is_string( $path ) && '' !== $path ) {
			return wp_normalize_path( $path );
		}
	}
	return '';
}

/**
 * Remember original paths before elFinder moves items into Trash (paste + cut).
 *
 * Trash often stores a copy, not a symlink — readlink alone misses the uploads path.
 *
 * @param string      $cmd      elFinder command.
 * @param array       $args     Command args.
 * @param object|null $elfinder elFinder instance.
 * @param object|null $volume   Destination volume.
 * @return void
 */
function fma_trash_capture_move_sources_before_paste( $cmd, &$args, $elfinder, $volume ) {
	fma_trash_pending_move_sources_clear();
	if ( 'paste' !== $cmd || ! fma_trash_paste_is_cut( $args ) ) {
		return;
	}
	if ( ! fma_trash_paste_targets_trash( $args, $volume ) ) {
		return;
	}
	if ( empty( $args['targets'] ) || ! is_object( $elfinder ) ) {
		return;
	}

	global $fma_trash_pending_move_sources;
	foreach ( (array) $args['targets'] as $src_hash ) {
		$path = fma_trash_absolute_path_from_elfinder_hash( $elfinder, $src_hash );
		if ( '' !== $path ) {
			$fma_trash_pending_move_sources[] = $path;
		}
	}
}

/**
 * Look up stored original path in trash metadata.
 *
 * @param string $trash_rel Relative path under .trash.
 * @param string $basename  Optional file basename fallback.
 * @return string
 */
function fma_trash_meta_src_for_trash_rel( $trash_rel, $basename = '' ) {
	$trash_rel = (string) $trash_rel;
	$meta      = fma_trash_load_meta();
	if ( '' !== $trash_rel && ! empty( $meta['items'][ $trash_rel ]['src'] ) ) {
		return wp_normalize_path( (string) $meta['items'][ $trash_rel ]['src'] );
	}
	$decoded = rawurldecode( $trash_rel );
	if ( $decoded !== $trash_rel && ! empty( $meta['items'][ $decoded ]['src'] ) ) {
		return wp_normalize_path( (string) $meta['items'][ $decoded ]['src'] );
	}
	$basename = $basename ? wp_basename( $basename ) : ( $trash_rel ? wp_basename( $trash_rel ) : '' );
	if ( '' === $basename ) {
		return '';
	}
	foreach ( $meta['items'] as $key => $item ) {
		if ( ! empty( $item['src'] ) && wp_basename( (string) $key ) === $basename ) {
			return wp_normalize_path( (string) $item['src'] );
		}
	}
	return '';
}

/**
 * Record ownership for items moved into Trash (paste + cut).
 *
 * @param array       $result   elFinder command result.
 * @param array       $args     Command args.
 * @param object|null $volume   Destination volume.
 * @param object|null $elfinder elFinder instance.
 */
function fma_trash_record_paste_into_trash( $result, $args, $volume, $elfinder ) {
	if ( ! fma_trash_paste_is_cut( $args ) || empty( $result['added'] ) || ! is_array( $result['added'] ) ) {
		return;
	}
	if ( ! fma_trash_paste_targets_trash( $args, $volume ) ) {
		return;
	}

	$user_id = get_current_user_id();
	if ( $user_id <= 0 ) {
		return;
	}

	$meta           = fma_trash_load_meta();
	$changed        = false;
	$now            = time();
	$pending_srcs   = fma_trash_pending_move_sources_take();
	$source_targets = ! empty( $args['targets'] ) ? array_values( (array) $args['targets'] ) : array();

	foreach ( $result['added'] as $file_index => $file ) {
		if ( empty( $file['hash'] ) || ! is_object( $elfinder ) || ! method_exists( $elfinder, 'getVolume' ) ) {
			continue;
		}
		$vol = $elfinder->getVolume( $file['hash'] );
		if ( ! $vol || ! method_exists( $elfinder, 'realpath' ) ) {
			continue;
		}
		$abs = $elfinder->realpath( $file['hash'] );
		if ( ! is_string( $abs ) || '' === $abs ) {
			continue;
		}

		$source = fma_trash_resolve_symlink_target_path( $abs );
		if ( '' === $source && isset( $pending_srcs[ $file_index ] ) ) {
			$source = $pending_srcs[ $file_index ];
		}
		if ( '' === $source && isset( $source_targets[ $file_index ] ) ) {
			$source = fma_trash_absolute_path_from_elfinder_hash( $elfinder, $source_targets[ $file_index ] );
		}
		$is_restricted = ! fma_trash_user_has_unrestricted_visibility();
		$can_symlink   = function_exists( 'symlink' ) && is_callable( 'symlink' );

		// Mirror layout is for admins / hosts that support symlink aliases. Restricted users on
		// symlink-disabled hosts must keep a flat trash-root entry or their Trash UI stays empty
		// (parent mirror folders like wp-content are otherwise hidden from them).
		if ( '' !== $source && ( ! $is_restricted || $can_symlink ) ) {
			$abs = fma_trash_relocate_trash_item_to_mirror_path( $abs, $source );
		}

		$rel = fma_trash_relative_path( $abs );
		if ( '' === $rel && ! empty( $file['name'] ) ) {
			$rel = (string) $file['name'];
		}
		if ( '' === $rel ) {
			continue;
		}

		$mirror_rel = ( '' !== $source ) ? fma_trash_mirror_relative_path_from_absolute_file( $source ) : $rel;

		$meta['items'][ $rel ] = array(
			'uid' => $user_id,
			'src' => $source,
			't'   => $now,
		);
		$changed = true;

		if ( $is_restricted && '' !== $mirror_rel ) {
			fma_trash_ensure_restricted_user_flat_trash_alias( $mirror_rel, $user_id, $source, $now, $meta );
			$changed = true;
		}

		// Propagate metadata to children when a directory is trashed.
		if ( ! empty( $file['mime'] ) && 'directory' === $file['mime'] && is_dir( $abs ) ) {
			fma_trash_index_directory_children( $abs, $rel, $user_id, $now, $meta, $source );
			$changed = true;
		}
	}

	if ( $changed ) {
		fma_trash_save_meta( $meta );
	}
}

/**
 * Assign ownership to all files under a trashed directory.
 *
 * @param string $abs_dir  Absolute directory in trash.
 * @param string $rel_dir  Relative directory prefix.
 * @param int    $user_id  Owner user ID.
 * @param int    $now      Timestamp.
 * @param array  $meta     Meta array (by reference).
 */
function fma_trash_index_directory_children( $abs_dir, $rel_dir, $user_id, $now, array &$meta, $dir_source = '' ) {
	$dir_source = wp_normalize_path( (string) $dir_source );
	$iterator = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator( $abs_dir, FilesystemIterator::SKIP_DOTS ),
		RecursiveIteratorIterator::SELF_FIRST
	);

	foreach ( $iterator as $item ) {
		if ( ! $item instanceof SplFileInfo ) {
			continue;
		}
		$path = wp_normalize_path( $item->getPathname() );
		$rel  = fma_trash_relative_path( $path );
		if ( '' === $rel ) {
			continue;
		}
		$src = fma_trash_resolve_symlink_target_path( $path );
		if ( '' === $src && '' !== $dir_source && is_dir( $dir_source ) ) {
			$prefix = trailingslashit( $abs_dir );
			if ( 0 === strpos( $path, $prefix ) ) {
				$src = wp_normalize_path( trailingslashit( $dir_source ) . substr( $path, strlen( $prefix ) ) );
			}
		}
		$meta['items'][ $rel ] = array(
			'uid' => $user_id,
			'src' => $src,
			't'   => $now,
		);
	}
}

/**
 * Remove metadata entries when items are permanently deleted from Trash.
 *
 * @param array       $result   elFinder rm result.
 * @param object|null $volume   Source volume.
 * @param object|null $elfinder elFinder instance.
 */
function fma_trash_purge_meta_for_removed( $result, $volume, $elfinder ) {
	if ( empty( $result['removed'] ) || ! is_array( $result['removed'] ) || ! fma_is_trash_volume_instance( $volume ) ) {
		return;
	}

	$meta    = fma_trash_load_meta();
	$changed = false;

	foreach ( $result['removed'] as $file ) {
		if ( empty( $file['hash'] ) || ! is_object( $elfinder ) || ! method_exists( $elfinder, 'getVolume' ) ) {
			continue;
		}
		$vol = $elfinder->getVolume( $file['hash'] );
		if ( ! $vol || ! method_exists( $elfinder, 'realpath' ) ) {
			continue;
		}
		$abs = $elfinder->realpath( $file['hash'] );
		if ( ! is_string( $abs ) || '' === $abs ) {
			continue;
		}
		$rel = fma_trash_relative_path( $abs );
		if ( '' === $rel ) {
			continue;
		}

		foreach ( array_keys( $meta['items'] ) as $key ) {
			if ( $key === $rel || 0 === strpos( $key, $rel . '/' ) ) {
				unset( $meta['items'][ $key ] );
				$changed = true;
			}
		}
	}

	if ( $changed ) {
		fma_trash_save_meta( $meta );
	}
}

/**
 * Whether opening a trash hash should be denied for the current user.
 *
 * @param string      $hash     elFinder hash.
 * @param object|null $elfinder elFinder instance.
 * @return bool True to deny access.
 */
function fma_trash_should_deny_hash_access( $hash, $elfinder ) {
	if ( ! is_string( $hash ) || '' === $hash || ! function_exists( 'fma_elfinder_hash_is_trash_volume' ) ) {
		return false;
	}
	if ( ! fma_elfinder_hash_is_trash_volume( $hash ) ) {
		return false;
	}
	if ( fma_trash_user_has_unrestricted_visibility() ) {
		return false;
	}
	if ( ! is_object( $elfinder ) || ! method_exists( $elfinder, 'getVolume' ) ) {
		return true;
	}

	$volume = $elfinder->getVolume( $hash );
	if ( ! $volume || ! fma_is_trash_volume_instance( $volume ) || ! method_exists( $elfinder, 'realpath' ) ) {
		return true;
	}

	$path = $elfinder->realpath( $hash );
	if ( ! is_string( $path ) || '' === $path ) {
		return true;
	}

	$rel = fma_trash_relative_path( $path );
	return ! fma_trash_item_visible_to_current_user( $rel );
}

/**
 * Deny paste/restore when any source hash is another user's trash item.
 *
 * @param string      $cmd      elFinder command.
 * @param array       $args     Command args.
 * @param object|null $elfinder elFinder instance.
 * @return bool True when access must be denied.
 */
function fma_trash_should_deny_trash_source_operation( $cmd, $args, $elfinder ) {
	if ( ! function_exists( 'fma_elfinder_request_sources_include_trash' ) || ! fma_elfinder_request_sources_include_trash( $cmd, $args ) ) {
		return false;
	}
	if ( fma_trash_user_has_unrestricted_visibility() ) {
		return false;
	}

	$hashes = array();
	if ( is_array( $args ) ) {
		foreach ( array( 'target', 'targets', 'src' ) as $key ) {
			if ( ! empty( $args[ $key ] ) ) {
				$hashes = array_merge( $hashes, (array) $args[ $key ] );
			}
		}
	}

	// phpcs:disable WordPress.Security.NonceVerification.Recommended,WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- elFinder connector hash inspection.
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
		if ( ! is_string( $hash ) || ! fma_elfinder_hash_is_trash_volume( $hash ) ) {
			continue;
		}
		if ( fma_trash_should_deny_hash_access( $hash, $elfinder ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Resolve a symlink target to an absolute normalized path.
 *
 * @param string $path Absolute path (may be a symlink in .trash).
 * @return string
 */
function fma_trash_resolve_symlink_target_path( $path ) {
	$path = wp_normalize_path( (string) $path );
	if ( '' === $path || ! is_link( $path ) ) {
		return '';
	}
	$target = readlink( $path );
	if ( ! is_string( $target ) || '' === $target ) {
		return '';
	}
	if ( 0 !== strpos( $target, '/' ) && ! preg_match( '/^[A-Za-z]:[\\\\\\/]/', $target ) ) {
		$target = wp_normalize_path( dirname( $path ) . '/' . $target );
	} else {
		$target = wp_normalize_path( $target );
	}
	$real = realpath( $target );
	return $real ? wp_normalize_path( $real ) : $target;
}

/**
 * Original absolute path for a trashed item (meta index or trash symlink).
 *
 * @param object|null $elfinder  elFinder instance.
 * @param string      $trash_hash elFinder hash under the Trash volume.
 * @return string
 */
function fma_trash_original_absolute_path_for_hash( $elfinder, $trash_hash ) {
	if ( ! is_object( $elfinder ) || ! is_string( $trash_hash ) || '' === $trash_hash ) {
		return '';
	}
	if ( ! method_exists( $elfinder, 'realpath' ) ) {
		return '';
	}
	$trash_path = $elfinder->realpath( $trash_hash );
	if ( ! is_string( $trash_path ) || '' === $trash_path ) {
		return '';
	}
	$trash_path = wp_normalize_path( $trash_path );
	$rel        = fma_trash_relative_path( $trash_path );
	$meta_src   = fma_trash_meta_src_for_trash_rel( $rel, wp_basename( $trash_path ) );
	if ( '' !== $meta_src ) {
		return $meta_src;
	}
	$link_src = fma_trash_resolve_symlink_target_path( $trash_path );
	if ( '' !== $link_src ) {
		return $link_src;
	}
	if ( is_object( $elfinder ) && method_exists( $elfinder, 'getVolume' ) ) {
		$trash_vol = $elfinder->getVolume( $trash_hash );
		if ( $trash_vol && method_exists( $trash_vol, 'file' ) ) {
			$stat = $trash_vol->file( $trash_hash );
			if ( is_array( $stat ) && ! empty( $stat['thash'] ) ) {
				$orig_vol = $elfinder->getVolume( $stat['thash'] );
				if ( $orig_vol && ! fma_is_trash_volume_instance( $orig_vol ) ) {
					$orig = fma_trash_absolute_path_from_elfinder_hash( $elfinder, $stat['thash'] );
					if ( '' !== $orig ) {
						return $orig;
					}
				}
			}
		}
	}
	return '';
}

/**
 * Non-trash elFinder volumes on the connector instance.
 *
 * @param object|null $elfinder elFinder instance.
 * @return array<int,object>
 */
function fma_trash_elfinder_local_volumes( $elfinder ) {
	if ( ! is_object( $elfinder ) ) {
		return array();
	}
	try {
		$ref  = new ReflectionObject( $elfinder );
		$prop = $ref->getProperty( 'volumes' );
		$prop->setAccessible( true );
		$raw = $prop->getValue( $elfinder );
	} catch ( ReflectionException $e ) {
		return array();
	}
	if ( ! is_array( $raw ) ) {
		return array();
	}
	$volumes = array();
	foreach ( $raw as $volume ) {
		if ( fma_is_trash_volume_instance( $volume ) ) {
			continue;
		}
		$volumes[] = $volume;
	}
	return $volumes;
}

/**
 * Main volume root path (admin / Public Root Path), not the restricted sandbox root.
 *
 * @return string
 */
function fma_trash_canonical_volume_root_path() {
	$settings = get_option( 'fmaoptions', array() );
	$path     = ABSPATH;
	if ( ! empty( $settings['public_path'] ) ) {
		$path = $settings['public_path'];
	}
	return wp_normalize_path( untrailingslashit( (string) $path ) );
}

/**
 * Relative path from the canonical volume root to a file (e.g. wp-content/uploads/a.pdf).
 *
 * @param string $absolute_file Absolute path on disk.
 * @return string
 */
function fma_trash_mirror_relative_path_from_absolute_file( $absolute_file ) {
	$absolute_file = wp_normalize_path( (string) $absolute_file );
	$root          = fma_trash_canonical_volume_root_path();
	if ( '' === $absolute_file || '' === $root ) {
		return '';
	}
	if ( $absolute_file === $root ) {
		return '';
	}
	if ( 0 !== strpos( $absolute_file, $root . '/' ) ) {
		return '';
	}
	return ltrim( substr( $absolute_file, strlen( $root ) ), '/' );
}

/**
 * Parent directory of a mirror path under .trash (e.g. wp-content/uploads).
 *
 * @param string $absolute_file Original absolute file path before delete.
 * @return string
 */
function fma_trash_mirror_relative_dir_from_absolute_file( $absolute_file ) {
	$mirror = fma_trash_mirror_relative_path_from_absolute_file( $absolute_file );
	if ( '' === $mirror ) {
		return '';
	}
	$dir = wp_normalize_path( dirname( $mirror ) );
	if ( '.' === $dir || '' === $dir ) {
		return '';
	}
	return $dir;
}

/**
 * Move a trashed item from a flat client layout into the canonical mirror path.
 *
 * @param string $trash_absolute  Current absolute path under .trash.
 * @param string $source_absolute Original path before delete.
 * @return string Updated absolute path under .trash.
 */
function fma_trash_relocate_trash_item_to_mirror_path( $trash_absolute, $source_absolute ) {
	$trash_absolute  = wp_normalize_path( (string) $trash_absolute );
	$source_absolute = wp_normalize_path( (string) $source_absolute );
	$mirror_rel      = fma_trash_mirror_relative_path_from_absolute_file( $source_absolute );
	if ( '' === $mirror_rel ) {
		return $trash_absolute;
	}
	if ( ! is_file( $trash_absolute ) && ! is_dir( $trash_absolute ) ) {
		return $trash_absolute;
	}
	$current_rel = fma_trash_relative_path( $trash_absolute );
	if ( $current_rel === $mirror_rel ) {
		return $trash_absolute;
	}
	$dest = wp_normalize_path( fma_get_trash_storage_path() . '/' . $mirror_rel );
	if ( $dest === $trash_absolute ) {
		return $trash_absolute;
	}
	$dest_parent = dirname( $dest );
	if ( ! is_dir( $dest_parent ) && ! wp_mkdir_p( $dest_parent ) ) {
		return $trash_absolute;
	}
	if ( file_exists( $dest ) ) {
		return $trash_absolute;
	}
	// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Trash quarantine layout fixup.
	if ( @rename( $trash_absolute, $dest ) ) {
		return $dest;
	}
	return $trash_absolute;
}

/**
 * Per-user flat Trash alias so restricted users still see a single item (admin uses mirror tree).
 *
 * @param string $mirror_rel Relative mirror path under .trash.
 * @param int    $user_id    Owner user ID.
 * @param string $source     Original absolute source path.
 * @param int    $now        Timestamp.
 * @param array  $meta       Trash meta (by reference).
 * @return void
 */
function fma_trash_ensure_restricted_user_flat_trash_alias( $mirror_rel, $user_id, $source, $now, array &$meta ) {
	$mirror_rel = (string) $mirror_rel;
	$user_id    = (int) $user_id;
	if ( $user_id <= 0 || '' === $mirror_rel || false === strpos( $mirror_rel, '/' ) ) {
		return;
	}
	if ( fma_trash_user_has_unrestricted_visibility() ) {
		return;
	}

	$target_abs = wp_normalize_path( fma_get_trash_storage_path() . '/' . $mirror_rel );
	if ( ! is_file( $target_abs ) && ! is_dir( $target_abs ) ) {
		return;
	}

	$alias_dir = fma_get_trash_storage_path() . '/.fma-flat/' . $user_id;
	if ( ! is_dir( $alias_dir ) && ! wp_mkdir_p( $alias_dir ) ) {
		return;
	}

	$basename  = wp_basename( $mirror_rel );
	$alias_abs = wp_normalize_path( $alias_dir . '/' . $basename );
	if ( file_exists( $alias_abs ) ) {
		wp_delete_file( $alias_abs );
	}

	$rel_target = fma_trash_relative_path( $target_abs );
	if ( '' === $rel_target ) {
		return;
	}

	// Many hosts disable symlink() (disable_functions) — calling it fatals as "undefined".
	$linked = false;
	if ( function_exists( 'symlink' ) && is_callable( 'symlink' ) ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_symlink -- Trash alias for restricted UI.
		$linked = (bool) @symlink( $rel_target, $alias_abs );
	}
	if ( ! $linked && function_exists( 'link' ) && is_callable( 'link' ) && is_file( $target_abs ) ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_link -- Same-filesystem flat alias fallback.
		$linked = (bool) @link( $target_abs, $alias_abs );
	}
	if ( ! $linked && is_file( $target_abs ) ) {
		// Last resort: copy so the editor still sees a flat trash entry without symlink().
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_copy
		$linked = (bool) @copy( $target_abs, $alias_abs );
	}
	if ( ! $linked ) {
		// Directory aliases or fully disabled link APIs: ownership meta on the mirror path is enough.
		return;
	}

	$alias_rel = fma_trash_relative_path( $alias_abs );
	if ( '' === $alias_rel ) {
		return;
	}

	$meta['items'][ $alias_rel ] = array(
		'uid'    => $user_id,
		'src'    => $source,
		't'      => $now,
		'mirror' => $mirror_rel,
	);
}

/**
 * Trash volume driver instance on the connector.
 *
 * @param object|null $elfinder elFinder instance.
 * @return object|null
 */
function fma_trash_get_trash_volume_instance( $elfinder ) {
	if ( ! is_object( $elfinder ) ) {
		return null;
	}
	try {
		$ref  = new ReflectionObject( $elfinder );
		$prop = $ref->getProperty( 'volumes' );
		$prop->setAccessible( true );
		$raw = $prop->getValue( $elfinder );
	} catch ( ReflectionException $e ) {
		return null;
	}
	if ( ! is_array( $raw ) ) {
		return null;
	}
	foreach ( $raw as $volume ) {
		if ( fma_is_trash_volume_instance( $volume ) ) {
			return $volume;
		}
	}
	return null;
}

/**
 * Path under the main volume root for a file's parent directory (e.g. wp-content/uploads).
 *
 * @param object|null $elfinder      elFinder instance.
 * @param string      $absolute_file Absolute file path on a local volume.
 * @return string Relative directory without leading slash, or empty at volume root.
 */
function fma_trash_volume_relative_dir_from_absolute_file( $elfinder, $absolute_file ) {
	$absolute_file = wp_normalize_path( (string) $absolute_file );
	if ( '' === $absolute_file ) {
		return '';
	}
	$parent = wp_normalize_path( dirname( $absolute_file ) );
	foreach ( fma_trash_elfinder_local_volumes( $elfinder ) as $volume ) {
		if ( ! method_exists( $volume, 'getRootPath' ) ) {
			continue;
		}
		$root = wp_normalize_path( untrailingslashit( (string) $volume->getRootPath() ) );
		if ( '' === $root ) {
			continue;
		}
		if ( $parent === $root ) {
			return '';
		}
		if ( 0 === strpos( $parent, $root . '/' ) ) {
			return ltrim( substr( $parent, strlen( $root ) ), '/' );
		}
	}
	return '';
}

/**
 * elFinder hash for a folder inside .trash (creates directories as needed).
 *
 * @param object|null $elfinder     elFinder instance.
 * @param string      $relative_dir Path under .trash (mirrors main volume layout).
 * @return string
 */
function fma_trash_hash_for_relative_path_in_trash( $elfinder, $relative_dir ) {
	$trash_vol = fma_trash_get_trash_volume_instance( $elfinder );
	if ( ! $trash_vol || ! method_exists( $trash_vol, 'getHash' ) ) {
		return '';
	}
	$relative_dir = trim( wp_normalize_path( (string) $relative_dir ), '/' );
	$abs          = fma_get_trash_storage_path();
	if ( '' !== $relative_dir ) {
		$abs = $abs . '/' . $relative_dir;
		if ( ! is_dir( $abs ) && ! wp_mkdir_p( $abs ) ) {
			return '';
		}
	}
	return (string) $trash_vol->getHash( $abs );
}

/**
 * Mirror main-volume folder layout when moving into Trash (AFM-1051).
 *
 * Restricted roles often produce a flat client trash path (fm.path has no folders); admins
 * get wp-content/uploads/... from elFinder rm.toTrash. Use the real source path on paste.pre.
 *
 * @param string      $cmd      elFinder command.
 * @param array       $args     Command args (by reference).
 * @param object|null $elfinder elFinder instance.
 * @param object|null $volume   Destination volume from bind callback.
 * @return void
 */
function fma_trash_fixup_paste_into_trash_destination( $cmd, &$args, $elfinder, $volume ) {
	unset( $cmd, $args, $elfinder, $volume );
	// Do not rewrite paste dst here: elFinder rm.toTrash only mkdirs client-side paths (editors
	// often get hashes["/"] => trash root). Rewriting dst to the mirror folder causes errTrgFolderNotFound.
	// Mirror layout is applied after paste in fma_trash_record_paste_into_trash().
}

/**
 * Directory hash on the main volume for an absolute filesystem path.
 *
 * @param object|null $elfinder elFinder instance.
 * @param string      $absolute_file Original file path before delete.
 * @return string elFinder hash or empty.
 */
function fma_trash_dir_hash_for_absolute_path( $elfinder, $absolute_file ) {
	$absolute_file = wp_normalize_path( (string) $absolute_file );
	if ( '' === $absolute_file ) {
		return '';
	}
	$parent = wp_normalize_path( dirname( $absolute_file ) );
	foreach ( fma_trash_elfinder_local_volumes( $elfinder ) as $volume ) {
		if ( ! method_exists( $volume, 'getRootPath' ) || ! method_exists( $volume, 'getHash' ) ) {
			continue;
		}
		$root = wp_normalize_path( untrailingslashit( (string) $volume->getRootPath() ) );
		if ( '' === $root ) {
			continue;
		}
		if ( $parent !== $root && 0 !== strpos( $parent, $root . '/' ) ) {
			continue;
		}
		if ( ! is_dir( $parent ) && ! wp_mkdir_p( $parent ) ) {
			continue;
		}
		return (string) $volume->getHash( $parent );
	}
	return '';
}

/**
 * Point paste-restore at the original parent folder (AFM-1051 QA).
 *
 * elFinder restore derives folders from trash paths; editor deletes often land flat in
 * .trash so admins restore to the wrong directory. Use symlink/meta original path instead.
 *
 * @param string $cmd      elFinder command.
 * @param array  $args     Command args (by reference).
 * @param object $elfinder elFinder instance.
 * @return void
 */
function fma_trash_fixup_restore_paste_destination( $cmd, &$args, $elfinder ) {
	if ( 'paste' !== $cmd || empty( $args['cut'] ) ) {
		return;
	}
	if ( ! function_exists( 'fma_elfinder_request_sources_include_trash' )
		|| ! fma_elfinder_request_sources_include_trash( $cmd, $args ) ) {
		return;
	}
	if ( ! empty( $args['dst'] ) && function_exists( 'fma_elfinder_hash_is_trash_volume' )
		&& fma_elfinder_hash_is_trash_volume( $args['dst'] ) ) {
		return;
	}

	$hashes = array();
	foreach ( array( 'targets', 'src' ) as $key ) {
		if ( ! empty( $args[ $key ] ) ) {
			$hashes = array_merge( $hashes, (array) $args[ $key ] );
		}
	}
	if ( empty( $hashes ) ) {
		return;
	}

	$dst_hash = '';
	foreach ( $hashes as $hash ) {
		if ( ! is_string( $hash ) || ! function_exists( 'fma_elfinder_hash_is_trash_volume' )
			|| ! fma_elfinder_hash_is_trash_volume( $hash ) ) {
			continue;
		}
		$orig = fma_trash_original_absolute_path_for_hash( $elfinder, $hash );
		if ( '' === $orig ) {
			continue;
		}
		$candidate = fma_trash_dir_hash_for_absolute_path( $elfinder, $orig );
		if ( '' !== $candidate ) {
			$dst_hash = $candidate;
			break;
		}
	}

	if ( '' !== $dst_hash ) {
		$args['dst'] = $dst_hash;
		fma_trash_set_restore_open_target_hash( $dst_hash );
	}
}

/**
 * Whether paste + cut is restoring items out of Trash (not moving into Trash).
 *
 * @param array $args elFinder paste args.
 * @return bool
 */
function fma_trash_paste_is_restore_from_trash( $args ) {
	if ( empty( $args['cut'] ) || empty( $args['targets'] ) ) {
		return false;
	}
	if (
		! empty( $args['dst'] )
		&& function_exists( 'fma_elfinder_hash_is_trash_volume' )
		&& fma_elfinder_hash_is_trash_volume( $args['dst'] )
	) {
		return false;
	}
	foreach ( (array) $args['targets'] as $hash ) {
		if ( is_string( $hash ) && fma_elfinder_hash_is_trash_volume( $hash ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Tell the client which folder to open after "Restore complete" (AFM-1051).
 *
 * @param string $cmd    elFinder command.
 * @param array  $result Command result (by reference).
 * @param array       $args     Command args.
 * @param object|null $elfinder elFinder instance.
 * @return void
 */
function fma_trash_attach_restore_open_hash_to_result( $cmd, &$result, $args, $elfinder = null ) {
	if ( 'paste' !== $cmd || ! fma_trash_paste_is_restore_from_trash( $args ) ) {
		return;
	}
	if ( ! is_array( $result ) ) {
		$result = array();
	}

	$open = fma_trash_take_restore_open_target_hash();
	if ( '' === $open && ! empty( $result['added'] ) && is_array( $result['added'] ) ) {
		foreach ( $result['added'] as $file ) {
			if ( ! is_array( $file ) || empty( $file['phash'] ) ) {
				continue;
			}
			if ( ! empty( $file['mime'] ) && 'directory' === $file['mime'] ) {
				continue;
			}
			$open = (string) $file['phash'];
			break;
		}
	}
	if ( '' === $open && ! empty( $result['added'] ) && is_array( $result['added'] ) ) {
		foreach ( $result['added'] as $file ) {
			if ( is_array( $file ) && ! empty( $file['phash'] ) ) {
				$open = (string) $file['phash'];
				break;
			}
		}
	}
	if ( '' === $open && is_object( $elfinder ) && ! empty( $args['targets'] ) ) {
		foreach ( (array) $args['targets'] as $trash_hash ) {
			if ( ! is_string( $trash_hash ) || ! function_exists( 'fma_elfinder_hash_is_trash_volume' )
				|| ! fma_elfinder_hash_is_trash_volume( $trash_hash ) ) {
				continue;
			}
			$orig = fma_trash_original_absolute_path_for_hash( $elfinder, $trash_hash );
			if ( '' === $orig ) {
				continue;
			}
			$candidate = fma_trash_dir_hash_for_absolute_path( $elfinder, $orig );
			if ( '' !== $candidate ) {
				$open = $candidate;
				break;
			}
		}
	}
	if ( '' === $open && ! empty( $args['dst'] ) && is_string( $args['dst'] ) ) {
		$open = $args['dst'];
	}

	if ( '' !== $open ) {
		$result['afmRestoreOpenHash'] = $open;
	}
}

function fma_trash_volume_access( $attr, $path, $data, $volume, $isDir, $relpath ) {
	unset( $data, $isDir );
	if ( ! fma_is_trash_volume_instance( $volume ) ) {
		return null;
	}

	$rel = ltrim( (string) $relpath, '/' );

	// Flat per-user aliases: hidden from admins; editors need the .fma-flat container visible
	// so they can open .fma-flat/{uid}/ (previously the container itself was hidden → empty Trash).
	if ( '' !== $rel && ( '.fma-flat' === $rel || 0 === strpos( $rel, '.fma-flat/' ) ) ) {
		if ( fma_trash_user_has_unrestricted_visibility() ) {
			if ( 'hidden' === $attr ) {
				return true;
			}
			if ( 'read' === $attr ) {
				return false;
			}
			return null;
		}
		$uid     = get_current_user_id();
		$own_pre = '.fma-flat/' . $uid;
		if ( '.fma-flat' === $rel || $rel === $own_pre || 0 === strpos( $rel, $own_pre . '/' ) ) {
			return null;
		}
		if ( 'hidden' === $attr ) {
			return true;
		}
		if ( 'read' === $attr ) {
			return false;
		}
		return null;
	}

	if ( fma_trash_user_has_unrestricted_visibility() ) {
		return null;
	}

	if ( '' === $rel || '/' === $relpath ) {
		return null;
	}

	// Own items, or ancestor folders of own mirror items (wp-content/uploads/...).
	if ( fma_trash_restricted_user_owns_path_or_descendant( $rel ) ) {
		return null;
	}

	// Move-to-trash creates a new name under .trash before ownership meta is saved.
	if ( 'write' === $attr && ! file_exists( $path ) ) {
		return null;
	}

	if ( 'hidden' === $attr ) {
		return true;
	}

	return false;
}
