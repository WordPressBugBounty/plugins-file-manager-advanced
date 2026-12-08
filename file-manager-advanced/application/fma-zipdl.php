<?php
/**
 * Authenticated folder ZIP downloads (no public uploads URLs).
 *
 * @package File Manager Advanced
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- ZIP download helpers; fma_* prefix is the public API.

if ( ! function_exists( 'fma_private_storage_site_id' ) ) {
	/**
	 * Stable per-installation identifier for private storage isolation (G02-002).
	 *
	 * @return string 16-char hex id.
	 */
	function fma_private_storage_site_id() {
		$blog = function_exists( 'get_current_blog_id' ) ? (string) get_current_blog_id() : '0';
		// Prefer stored option so http/https requests do not fork private trash roots.
		$home = '';
		if ( function_exists( 'get_option' ) ) {
			$home = (string) get_option( 'home', '' );
		}
		if ( '' === $home && function_exists( 'home_url' ) ) {
			$home = (string) home_url();
		}
		$home = untrailingslashit( (string) preg_replace( '#^https?://#i', '', $home ) );
		$abs  = defined( 'ABSPATH' ) ? wp_normalize_path( untrailingslashit( ABSPATH ) ) : '';
		return substr( hash( 'sha256', $blog . '|' . $home . '|' . $abs ), 0, 16 );
	}

	/**
	 * Whether a filesystem path is within PHP open_basedir (when configured).
	 *
	 * Speculative probes outside open_basedir emit warnings that corrupt AJAX JSON
	 * when display_errors / WP_DEBUG_DISPLAY is on.
	 *
	 * @param string $path Absolute or relative path that would be accessed.
	 * @return bool True when unrestricted or path is under an allowed prefix.
	 */
	function fma_path_allowed_by_open_basedir( $path ) {
		$basedir = ini_get( 'open_basedir' );
		if ( ! is_string( $basedir ) || '' === $basedir ) {
			return true;
		}
		$path = wp_normalize_path( (string) $path );
		if ( '' === $path ) {
			return false;
		}
		foreach ( explode( PATH_SEPARATOR, $basedir ) as $dir ) {
			$dir = wp_normalize_path( untrailingslashit( trim( (string) $dir ) ) );
			if ( '' === $dir ) {
				continue;
			}
			if ( $path === $dir || 0 === strpos( $path . '/', $dir . '/' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * is_file() that never probes paths outside open_basedir.
	 *
	 * @param string $path Path to test.
	 * @return bool
	 */
	function fma_safe_is_file( $path ) {
		if ( ! fma_path_allowed_by_open_basedir( $path ) ) {
			return false;
		}
		return is_file( $path );
	}

	/**
	 * realpath() that never probes paths outside open_basedir.
	 *
	 * @param string $path Path to resolve.
	 * @return string|false
	 */
	function fma_safe_realpath( $path ) {
		if ( ! fma_path_allowed_by_open_basedir( $path ) ) {
			return false;
		}
		return realpath( $path );
	}

	/**
	 * Known web document-root paths (normalized, no trailing slash).
	 *
	 * @return string[]
	 */
	function fma_document_root_candidates() {
		$roots = array();
		if ( ! empty( $_SERVER['DOCUMENT_ROOT'] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Path probe only.
			$roots[] = wp_normalize_path( untrailingslashit( (string) wp_unslash( $_SERVER['DOCUMENT_ROOT'] ) ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		}
		if ( defined( 'ABSPATH' ) ) {
			$abspath = wp_normalize_path( untrailingslashit( ABSPATH ) );
			$roots[] = $abspath;
			$parent  = wp_normalize_path( dirname( $abspath ) );
			// Subdirectory installs: parent often remains the HTTP document root.
			// Skip filesystem probes outside open_basedir (InstaWP/shared hosts).
			if ( $parent !== $abspath && fma_path_allowed_by_open_basedir( $parent ) ) {
				if ( fma_safe_is_file( $parent . '/index.php' ) || fma_safe_is_file( $parent . '/.htaccess' ) ) {
					$roots[] = $parent;
				}
			}
		}
		$roots = array_values( array_unique( array_filter( $roots ) ) );
		/**
		 * Filter detected document-root candidates used for private-storage placement.
		 *
		 * @param string[] $roots Absolute paths.
		 */
		return apply_filters( 'fma_document_root_candidates', $roots );
	}

	/**
	 * Whether $path is under (or equal to) a known web document root.
	 *
	 * @param string $path Absolute path.
	 * @return bool True when path appears web-served.
	 */
	function fma_path_appears_web_served( $path ) {
		$path = wp_normalize_path( untrailingslashit( (string) $path ) );
		if ( '' === $path ) {
			return true;
		}
		$real = fma_safe_realpath( $path );
		if ( false !== $real ) {
			$path = wp_normalize_path( untrailingslashit( $real ) );
		}
		foreach ( fma_document_root_candidates() as $root ) {
			$root = wp_normalize_path( untrailingslashit( (string) $root ) );
			// Ignore filesystem root — it would mark every absolute path as web-served.
			if ( '' === $root || '/' === $root ) {
				continue;
			}
			$root_real = fma_safe_realpath( $root );
			if ( false !== $root_real ) {
				$root = wp_normalize_path( untrailingslashit( $root_real ) );
			}
			if ( '' === $root || '/' === $root ) {
				continue;
			}
			if ( $path === $root || 0 === strpos( $path . '/', $root . '/' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether web-served private storage is explicitly allowed (verified denial).
	 *
	 * Default false (fail closed). Admins who verified HTTP denial may enable via filter.
	 *
	 * @return bool
	 */
	function fma_allow_web_served_private_storage() {
		/**
		 * Allow ZIP/trash under a web-served path when server denial is verified.
		 *
		 * @param bool $allow Default false.
		 */
		return (bool) apply_filters( 'fma_allow_web_served_private_storage', false );
	}

	/**
	 * Whether the runtime is constrained by open_basedir (typical shared / InstaWP hosts).
	 *
	 * @return bool
	 */
	function fma_has_open_basedir_restriction() {
		$basedir = ini_get( 'open_basedir' );
		return is_string( $basedir ) && '' !== $basedir;
	}

	/**
	 * Whether a resolved private root may be used even when it appears web-served.
	 *
	 * open_basedir hosts often cannot create sibling-of-docroot storage; guarded
	 * content-dir storage (Deny from all) remains the only workable option.
	 *
	 * @param string $root Absolute private storage root.
	 * @return bool
	 */
	function fma_private_storage_may_use_web_served_root( $root ) {
		unset( $root );
		if ( fma_allow_web_served_private_storage() ) {
			return true;
		}
		return fma_has_open_basedir_restriction();
	}

	/**
	 * Private-storage candidates derived from open_basedir allow-list (InstaWP private/tmp).
	 *
	 * @param string $site_id Site storage id.
	 * @return string[]
	 */
	function fma_private_storage_open_basedir_candidates( $site_id ) {
		$basedir = ini_get( 'open_basedir' );
		if ( ! is_string( $basedir ) || '' === $basedir ) {
			return array();
		}
		$site_id = (string) $site_id;
		$out     = array();
		foreach ( explode( PATH_SEPARATOR, $basedir ) as $dir ) {
			$dir = wp_normalize_path( untrailingslashit( trim( (string) $dir ) ) );
			if ( '' === $dir || '/' === $dir ) {
				continue;
			}
			$base = basename( $dir );
			// Prefer host-provided private and temp trees that are not the HTTP docroot.
			if ( ! in_array( $base, array( 'private', 'tmp', 'temp' ), true ) ) {
				continue;
			}
			if ( fma_path_appears_web_served( $dir ) ) {
				continue;
			}
			$out[] = wp_normalize_path( trailingslashit( $dir ) . 'afm-private/' . $site_id );
		}
		return $out;
	}

	/**
	 * Absolute root for private ZIP/trash storage (G02-002).
	 *
	 * Prefers a site-specific directory outside detected document roots.
	 * Returns empty string when only a public fallback exists and web-served
	 * storage is not explicitly allowed (fail closed).
	 *
	 * Filter: fma_private_storage_root.
	 *
	 * @return string Normalized absolute directory (no trailing slash), or '' when unavailable.
	 */
	function fma_private_storage_root() {
		static $resolved = null;
		if ( null !== $resolved ) {
			return $resolved;
		}

		$site_id     = fma_private_storage_site_id();
		$abspath     = wp_normalize_path( untrailingslashit( ABSPATH ) );
		$legacy_site = wp_normalize_path( trailingslashit( WP_CONTENT_DIR ) . 'afm-private/' . $site_id );

		$candidates = array();

		// Host allow-list private/tmp trees (e.g. InstaWP .../private and .../tmp).
		foreach ( fma_private_storage_open_basedir_candidates( $site_id ) as $ob_candidate ) {
			$candidates[] = $ob_candidate;
		}

		// Walk parents of ABSPATH looking for a creatable path outside web roots.
		$walk = $abspath;
		for ( $i = 0; $i < 4; $i++ ) {
			$parent = wp_normalize_path( dirname( $walk ) );
			if ( '' === $parent || $parent === $walk ) {
				break;
			}
			// Cannot create or probe storage outside open_basedir — skip without warning.
			if ( ! fma_path_allowed_by_open_basedir( $parent ) ) {
				$walk = $parent;
				continue;
			}
			$candidate = wp_normalize_path( trailingslashit( $parent ) . 'afm-private/' . $site_id );
			if ( ! fma_path_appears_web_served( $candidate ) ) {
				$candidates[] = $candidate;
			}
			$walk = $parent;
		}

		// System / WordPress temp is typically outside the document root.
		$tmp_sources = array();
		if ( function_exists( 'sys_get_temp_dir' ) ) {
			$tmp_sources[] = sys_get_temp_dir();
		}
		if ( function_exists( 'get_temp_dir' ) ) {
			$tmp_sources[] = get_temp_dir();
		}
		foreach ( $tmp_sources as $tmp ) {
			if ( ! is_string( $tmp ) || '' === $tmp ) {
				continue;
			}
			$tmp_candidate = wp_normalize_path( trailingslashit( $tmp ) . 'afm-private-' . $site_id );
			if ( ! fma_path_appears_web_served( $tmp_candidate ) ) {
				$candidates[] = $tmp_candidate;
			}
		}

		$use = '';
		foreach ( array_unique( $candidates ) as $candidate ) {
			if ( ! fma_path_allowed_by_open_basedir( $candidate ) ) {
				continue;
			}
			if ( is_dir( $candidate ) || wp_mkdir_p( $candidate ) ) {
				if ( ! fma_path_appears_web_served( $candidate ) || fma_private_storage_may_use_web_served_root( $candidate ) ) {
					$use = $candidate;
					break;
				}
			}
		}

		// Content-dir fallback: explicit allow, or open_basedir hosts with no outside path.
		if ( '' === $use && fma_private_storage_may_use_web_served_root( $legacy_site ) ) {
			if ( is_dir( $legacy_site ) || wp_mkdir_p( $legacy_site ) ) {
				$use = $legacy_site;
			}
		}

		/**
		 * Filter private storage root directory.
		 *
		 * @param string $use Absolute path without trailing slash, or '' if unavailable.
		 */
		$filtered = (string) apply_filters( 'fma_private_storage_root', $use );
		$resolved = '' === $filtered ? '' : wp_normalize_path( untrailingslashit( $filtered ) );
		return $resolved;
	}

	/**
	 * Decode a trash metadata JSON file into items map.
	 *
	 * @param string $file Absolute path.
	 * @return array<string,array>
	 */
	function fma_private_storage_read_trash_items( $file ) {
		if ( ! is_file( $file ) || ! is_readable( $file ) ) {
			return array();
		}
		$raw = file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( ! is_string( $raw ) || '' === $raw ) {
			return array();
		}
		$decoded = json_decode( $raw, true );
		if ( ! is_array( $decoded ) || ! isset( $decoded['items'] ) || ! is_array( $decoded['items'] ) ) {
			return array();
		}
		return $decoded['items'];
	}

	/**
	 * Write trash metadata JSON atomically when possible.
	 *
	 * @param string               $file  Absolute path.
	 * @param array<string,array>  $items Items map.
	 * @return bool
	 */
	function fma_private_storage_write_trash_items( $file, array $items ) {
		$json = wp_json_encode( array( 'items' => $items ) );
		if ( ! is_string( $json ) ) {
			return false;
		}
		$dir = dirname( $file );
		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return false;
		}
		// Refuse to write when the meta path is already a directory (corrupt layout).
		if ( is_dir( $file ) ) {
			return false;
		}
		$tmp = $file . '.tmp.' . uniqid( '', true );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		if ( false === file_put_contents( $tmp, $json, LOCK_EX ) ) {
			return false;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
		if ( ! @rename( $tmp, $file ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			$ok = false !== file_put_contents( $file, $json, LOCK_EX );
			wp_delete_file( $tmp );
			return $ok;
		}
		return true;
	}

	/**
	 * Legacy private-storage roots that may still hold zipdl/trash data.
	 *
	 * @param string $site_id Site storage id.
	 * @return string[]
	 */
	function fma_private_storage_legacy_source_roots( $site_id ) {
		$roots   = array();
		$legacy  = wp_normalize_path( untrailingslashit( trailingslashit( WP_CONTENT_DIR ) . 'afm-private' ) );
		$roots[] = $legacy;
		$roots[] = wp_normalize_path( trailingslashit( $legacy ) . $site_id );

		$abspath = wp_normalize_path( untrailingslashit( ABSPATH ) );
		$walk    = $abspath;
		for ( $i = 0; $i < 4; $i++ ) {
			$parent = wp_normalize_path( dirname( $walk ) );
			if ( '' === $parent || $parent === $walk ) {
				break;
			}
			if ( fma_path_allowed_by_open_basedir( $parent ) ) {
				$roots[] = wp_normalize_path( trailingslashit( $parent ) . 'afm-private' );
				$roots[] = wp_normalize_path( trailingslashit( $parent ) . 'afm-private/' . $site_id );
			}
			$walk = $parent;
		}
		return array_values( array_unique( array_filter( $roots ) ) );
	}

	/**
	 * Migrate zipdl/trash into the current private root with collision-safe metadata (G00-007).
	 *
	 * File moves happen first. Metadata for a source key is applied to the destination
	 * only after that key's file is present at the destination. Filename collisions that
	 * leave the source behind keep the source index entry and mark migration pending.
	 *
	 * @param string $dest_root New private root (no trailing slash).
	 * @return void
	 */
	function fma_maybe_migrate_content_private_storage( $dest_root ) {
		$dest_root = wp_normalize_path( untrailingslashit( (string) $dest_root ) );
		if ( '' === $dest_root ) {
			return;
		}

		$site_id   = fma_private_storage_site_id();
		$flag_key  = 'fma_private_storage_migrated_' . $site_id;
		$pend_key  = 'fma_private_storage_migration_pending_' . $site_id;
		$sources   = fma_private_storage_legacy_source_roots( $site_id );
		$any_pending = false;
		$any_work    = false;

		foreach ( $sources as $source_root ) {
			if ( $dest_root === $source_root || ! is_dir( $source_root ) ) {
				continue;
			}

			foreach ( array( 'zipdl', 'trash' ) as $subdir ) {
				$from = $source_root . '/' . $subdir;
				$to   = $dest_root . '/' . $subdir;
				if ( ! is_dir( $from ) ) {
					continue;
				}
				if ( ! is_dir( $to ) && ! wp_mkdir_p( $to ) ) {
					$any_pending = true;
					continue;
				}

				$any_work = true;
				$scan     = @scandir( $from ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				if ( ! is_array( $scan ) ) {
					$any_pending = true;
					continue;
				}

				$moved_keys    = array();
				$unresolved    = array();
				$src_meta_file = $from . '/.fma-trash-meta.json';
				$dst_meta_file = $to . '/.fma-trash-meta.json';
				$src_items     = ( 'trash' === $subdir ) ? fma_private_storage_read_trash_items( $src_meta_file ) : array();
				$dst_items     = ( 'trash' === $subdir ) ? fma_private_storage_read_trash_items( $dst_meta_file ) : array();
				$journal_key   = 'fma_private_storage_move_journal_' . $site_id;
				$journal       = get_option( $journal_key, array() );
				if ( ! is_array( $journal ) ) {
					$journal = array();
				}
				$journal_dirty = false;

				foreach ( $scan as $entry ) {
					if ( '.' === $entry || '..' === $entry || '.fma-trash-meta.json' === $entry ) {
						continue;
					}
					$src = $from . '/' . $entry;
					$dst = $to . '/' . $entry;
					if ( ! is_file( $src ) && ! is_dir( $src ) ) {
						continue;
					}

					if ( ! file_exists( $dst ) ) {
						// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
						if ( @rename( $src, $dst ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
							$moved_keys[ $entry ] = true;
							$jid                  = $source_root . '|' . $subdir . '|' . $entry;
							$journal[ $jid ]      = array(
								'name' => $entry,
								'size' => is_file( $dst ) ? (int) filesize( $dst ) : 0,
								'md5'  => is_file( $dst ) ? (string) md5_file( $dst ) : '',
							);
							$journal_dirty        = true;
						} else {
							$unresolved[ $entry ] = true;
							$any_pending          = true;
						}
						continue;
					}

					// Destination already has this name: only treat as resolved if identical file.
					$same = false;
					if ( is_file( $src ) && is_file( $dst ) ) {
						$src_size = filesize( $src );
						$dst_size = filesize( $dst );
						if ( false !== $src_size && $src_size === $dst_size ) {
							$same = (string) md5_file( $src ) === (string) md5_file( $dst );
						}
					}
					if ( $same ) {
						wp_delete_file( $src );
						$moved_keys[ $entry ] = true;
						$jid                  = $source_root . '|' . $subdir . '|' . $entry;
						$journal[ $jid ]      = array(
							'name' => $entry,
							'size' => is_file( $dst ) ? (int) filesize( $dst ) : 0,
							'md5'  => is_file( $dst ) ? (string) md5_file( $dst ) : '',
						);
						$journal_dirty        = true;
					} else {
						// Keep source bytes + metadata; do not attach source ownership to dest bytes.
						$unresolved[ $entry ] = true;
						$any_pending          = true;
					}
				}

				if ( $journal_dirty ) {
					update_option( $journal_key, $journal, false );
				}

				if ( 'trash' === $subdir ) {
					// Resume only journaled moves whose destination fingerprint still matches (G00-007).
					foreach ( $src_items as $key => $item ) {
						if ( ! is_string( $key ) || ! is_array( $item ) ) {
							continue;
						}
						if ( ! empty( $moved_keys[ $key ] ) || ! empty( $unresolved[ $key ] ) ) {
							continue;
						}
						$jid = $source_root . '|' . $subdir . '|' . $key;
						if ( empty( $journal[ $jid ] ) || ! is_array( $journal[ $jid ] ) ) {
							// No verified move history: keep ambiguous orphan/collision records pending.
							if ( ! file_exists( $from . '/' . $key ) ) {
								$any_pending = true;
							}
							continue;
						}
						$dst_path = $to . '/' . $key;
						if ( ! is_file( $dst_path ) || isset( $dst_items[ $key ] ) ) {
							continue;
						}
						$j     = $journal[ $jid ];
						$size  = (int) filesize( $dst_path );
						$md5   = (string) md5_file( $dst_path );
						$match = ( (int) ( $j['size'] ?? -1 ) === $size );
						if ( $match && ! empty( $j['md5'] ) ) {
							$match = ( (string) $j['md5'] === $md5 );
						}
						if ( $match ) {
							$moved_keys[ $key ] = true;
						} else {
							$any_pending = true;
						}
					}

					$new_dest = $dst_items;
					foreach ( $src_items as $key => $item ) {
						if ( ! is_string( $key ) || ! is_array( $item ) ) {
							continue;
						}
						if ( empty( $moved_keys[ $key ] ) ) {
							continue;
						}
						if ( isset( $new_dest[ $key ] ) ) {
							continue;
						}
						$new_dest[ $key ] = $item;
					}

					$remaining_src = array();
					foreach ( $src_items as $key => $item ) {
						if ( ! is_string( $key ) || ! is_array( $item ) ) {
							continue;
						}
						$jid = $source_root . '|' . $subdir . '|' . $key;

						// File moved this pass or via verified journal: only drop source meta when
						// matching ownership/restore metadata is present in the destination index (G00-007).
						if ( ! empty( $moved_keys[ $key ] ) ) {
							$committed_same = isset( $new_dest[ $key ] ) && ( $new_dest[ $key ] == $item ); // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual
							if ( $committed_same ) {
								continue;
							}
							// Destination already held a different record — keep source meta pending.
							$remaining_src[ $key ] = $item;
							$any_pending           = true;
							continue;
						}

						// Destination already has committed metadata for this key and source bytes are gone.
						if ( isset( $dst_items[ $key ] ) && ! file_exists( $from . '/' . $key ) ) {
							// Drop only when destination metadata is compatible with the source record.
							$dest_same = ( $dst_items[ $key ] == $item ); // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- Structured meta equality.
							if ( $dest_same ) {
								if ( isset( $journal[ $jid ] ) ) {
									unset( $journal[ $jid ] );
									$journal_dirty = true;
								}
								continue;
							}
							$remaining_src[ $key ] = $item;
							$any_pending           = true;
							continue;
						}
						// Keep meta for unresolved / orphan / ambiguous layouts.
						$remaining_src[ $key ] = $item;
						$any_pending           = true;
					}

					if ( ! fma_private_storage_write_trash_items( $dst_meta_file, $new_dest ) ) {
						$any_pending = true;
						// Do not delete source index when destination write failed.
						continue;
					}

					// Clear journal only after matching source metadata is committed (not merely present).
					foreach ( array_keys( $moved_keys ) as $key ) {
						if ( isset( $remaining_src[ $key ] ) ) {
							continue;
						}
						if ( isset( $new_dest[ $key ] ) && isset( $src_items[ $key ] ) && ( $new_dest[ $key ] == $src_items[ $key ] ) ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual
							$jid = $source_root . '|' . $subdir . '|' . $key;
							if ( isset( $journal[ $jid ] ) ) {
								unset( $journal[ $jid ] );
								$journal_dirty = true;
							}
						}
					}
					if ( $journal_dirty ) {
						if ( empty( $journal ) ) {
							delete_option( $journal_key );
						} else {
							update_option( $journal_key, $journal, false );
						}
					}

					if ( empty( $remaining_src ) && empty( $unresolved ) ) {
						if ( is_file( $src_meta_file ) ) {
							wp_delete_file( $src_meta_file );
						}
					} else {
						if ( ! fma_private_storage_write_trash_items( $src_meta_file, $remaining_src ) ) {
							$any_pending = true;
						}
					}
				}
			}
		}

		if ( $any_pending ) {
			update_option( $pend_key, '1', false );
			delete_option( $flag_key );
		} else {
			delete_option( $pend_key );
			if ( $any_work || ! is_dir( wp_normalize_path( trailingslashit( WP_CONTENT_DIR ) . 'afm-private' ) ) ) {
				update_option( $flag_key, '1', false );
			}
		}
	}
}

if ( ! function_exists( 'fma_private_zipdl_dir' ) ) {
	/**
	 * Absolute path for short-lived ZIP staging (not web-accessible).
	 *
	 * @return string
	 */
	function fma_private_zipdl_dir() {
		$root = fma_private_storage_root();
		if ( '' === $root ) {
			return '';
		}
		return trailingslashit( $root ) . 'zipdl';
	}

	/**
	 * Write web-server deny guards for a private directory (Apache + IIS).
	 * Fail closed when guards cannot be established (G02-002).
	 *
	 * @param string $dir Absolute directory path.
	 * @return bool
	 */
	function fma_write_private_dir_access_guards( $dir ) {
		$dir = trailingslashit( $dir );
		if ( ! is_dir( $dir ) ) {
			return false;
		}

		$index = $dir . 'index.php';
		if ( ! is_file( $index ) ) {
			if ( false === file_put_contents( $index, "<?php\n// Silence is golden.\n" ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
				return false;
			}
		}

		$htaccess     = $dir . '.htaccess';
		$htaccess_body = "Require all denied\nDeny from all\n";
		if ( ! is_file( $htaccess ) || false === strpos( (string) file_get_contents( $htaccess ), 'Deny from all' ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			if ( false === file_put_contents( $htaccess, $htaccess_body ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
				return false;
			}
		}

		$web_config = $dir . 'web.config';
		$iis_body   = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<configuration><system.webServer><security><authorization><deny users=\"*\" /></authorization></security></system.webServer></configuration>\n";
		if ( ! is_file( $web_config ) ) {
			if ( false === file_put_contents( $web_config, $iis_body ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
				return false;
			}
		}

		return is_readable( $htaccess ) && is_readable( $index );
	}

	/**
	 * Ensure private ZIP directory exists with guards.
	 *
	 * @return string|false Directory path or false on failure.
	 */
	function fma_ensure_private_zipdl_dir() {
		$root = fma_private_storage_root();
		$dir  = fma_private_zipdl_dir();
		if ( '' === $root || '' === $dir ) {
			return false;
		}
		if ( fma_path_appears_web_served( $root ) && ! fma_private_storage_may_use_web_served_root( $root ) ) {
			return false;
		}
		if ( ! wp_mkdir_p( $dir ) ) {
			return false;
		}

		$parent = dirname( $dir );
		if ( ! fma_write_private_dir_access_guards( $parent ) || ! fma_write_private_dir_access_guards( $dir ) ) {
			return false;
		}

		fma_maybe_migrate_content_private_storage( $root );

		return $dir;
	}

	/**
	 * Whether a path is a non-empty, non-root directory owned under private storage (G00-008).
	 *
	 * @param string $dir Absolute directory path.
	 * @return bool
	 */
	function fma_is_safe_private_storage_path( $dir ) {
		$dir = wp_normalize_path( untrailingslashit( (string) $dir ) );
		if ( '' === $dir || '/' === $dir || '.' === $dir || '..' === $dir ) {
			return false;
		}
		// Require an absolute path with at least one real directory segment.
		if ( '/' !== substr( $dir, 0, 1 ) && ! preg_match( '#^[A-Za-z]:/#', $dir ) ) {
			return false;
		}
		$root = function_exists( 'fma_private_storage_root' ) ? fma_private_storage_root() : '';
		if ( '' !== $root ) {
			$root = wp_normalize_path( untrailingslashit( $root ) );
			if ( $dir === $root || 0 === strpos( $dir . '/', $root . '/' ) ) {
				return true;
			}
		}
		// Allow known legacy content-dir private trees only.
		$content_private = wp_normalize_path( untrailingslashit( trailingslashit( WP_CONTENT_DIR ) . 'afm-private' ) );
		if ( $dir === $content_private || 0 === strpos( $dir . '/', $content_private . '/' ) ) {
			return true;
		}
		return false;
	}

	/**
	 * Delete expired ZIP files from the private staging directory.
	 *
	 * @param string|null $dir Optional directory; defaults to private zipdl path.
	 * @return void
	 */
	function fma_cleanup_private_zipdl_dir( $dir = null ) {
		if ( null === $dir ) {
			$dir = fma_private_zipdl_dir();
		}
		if ( ! is_string( $dir ) || '' === trim( $dir ) ) {
			return;
		}
		$dir = wp_normalize_path( untrailingslashit( $dir ) );
		if ( ! fma_is_safe_private_storage_path( $dir ) ) {
			return;
		}
		$dir = trailingslashit( $dir );
		if ( ! is_dir( $dir ) ) {
			return;
		}

		$files  = glob( $dir . '*.zip' );
		$expire = time() - ( defined( 'HOUR_IN_SECONDS' ) ? HOUR_IN_SECONDS : 3600 );
		if ( ! is_array( $files ) ) {
			return;
		}
		foreach ( $files as $file ) {
			if ( is_file( $file ) && filemtime( $file ) < $expire ) {
				wp_delete_file( $file );
			}
		}
	}

	/**
	 * Remove legacy public copies under uploads/afm-zipdl (pre–G00-026).
	 *
	 * @return void
	 */
	function fma_remove_legacy_public_zipdl_dir() {
		if ( ! function_exists( 'wp_upload_dir' ) ) {
			return;
		}
		$upload = wp_upload_dir();
		if ( ! empty( $upload['error'] ) || empty( $upload['basedir'] ) ) {
			return;
		}
		$legacy = trailingslashit( $upload['basedir'] ) . 'afm-zipdl';
		if ( ! is_dir( $legacy ) ) {
			return;
		}
		$files = glob( trailingslashit( $legacy ) . '*' );
		if ( is_array( $files ) ) {
			foreach ( $files as $file ) {
				if ( is_file( $file ) ) {
					wp_delete_file( $file );
				}
			}
		}
	}

	/**
	 * Register AJAX download handler and housekeeping.
	 *
	 * @return void
	 */
	function fma_zipdl_bootstrap() {
		add_action( 'wp_ajax_fma_zipdl_download', 'fma_serve_zipdl_download' );
		add_action( 'fma_zipdl_cleanup_event', 'fma_cleanup_private_zipdl_dir' );
		add_action( 'deactivate_' . plugin_basename( FMA_PLUGIN_FILE ), 'fma_zipdl_deactivate_cleanup' );

		if ( ! wp_next_scheduled( 'fma_zipdl_cleanup_event' ) ) {
			wp_schedule_event( time(), 'hourly', 'fma_zipdl_cleanup_event' );
		}

		fma_remove_legacy_public_zipdl_dir();
	}

	/**
	 * Clear scheduled cleanup when the plugin is deactivated.
	 *
	 * @return void
	 */
	function fma_zipdl_deactivate_cleanup() {
		wp_clear_scheduled_hook( 'fma_zipdl_cleanup_event' );
		fma_cleanup_private_zipdl_dir();
	}

	/**
	 * Stage a ZIP and return an authenticated admin-ajax download URL.
	 *
	 * @param string $src_path  Readable source file path.
	 * @param string $filename  Suggested download filename.
	 * @return string|false URL or false on failure.
	 */
	function fma_create_zipdl_download_url( $src_path, $filename ) {
		if ( $src_path === '' || ! is_readable( $src_path ) ) {
			return false;
		}

		$dir = fma_ensure_private_zipdl_dir();
		if ( ! $dir ) {
			return false;
		}

		fma_cleanup_private_zipdl_dir( $dir );

		$safe_name = sanitize_file_name( $filename );
		if ( $safe_name === '' ) {
			$safe_name = 'download.zip';
		}
		if ( ! preg_match( '/\.zip$/i', $safe_name ) ) {
			$safe_name .= '.zip';
		}

		try {
			$token = bin2hex( random_bytes( 16 ) );
		} catch ( Exception $e ) {
			$token = substr( md5( uniqid( (string) wp_rand(), true ) ), 0, 32 );
		}

		$dest_name = $token . '-' . $safe_name;
		$dest      = trailingslashit( $dir ) . $dest_name;

		if ( ! @copy( $src_path, $dest ) || ! is_readable( $dest ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Non-fatal failure is intentionally ignored.
			return false;
		}

		$user_id = get_current_user_id();
		if ( $user_id <= 0 ) {
			wp_delete_file( $dest );
			return false;
		}

		$ttl = 15 * MINUTE_IN_SECONDS;
		set_transient(
			'fma_zipdl_' . $token,
			array(
				'path'     => $dest,
				'user_id'  => $user_id,
				'filename' => $safe_name,
			),
			$ttl
		);

		return add_query_arg(
			array(
				'action' => 'fma_zipdl_download',
				'token'  => $token,
			),
			admin_url( 'admin-ajax.php' )
		);
	}

	/**
	 * Stream a staged ZIP to the browser, then delete it.
	 *
	 * @return void
	 */
	function fma_serve_zipdl_download() {
		if ( ! class_exists( 'class_fma_permissions' ) ) {
			require_once FMAFILEPATH . 'application/class_fma_permissions.php';
		}
		class_fma_permissions::verify_ajax_access();

		$token = isset( $_GET['token'] ) ? sanitize_text_field( wp_unslash( $_GET['token'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only request data; capability or connector auth applies.
		if ( $token === '' || ! preg_match( '/^[a-f0-9]{32}$/i', $token ) ) {
			status_header( 400 );
			exit;
		}

		$payload = get_transient( 'fma_zipdl_' . $token );
		if ( ! is_array( $payload ) || empty( $payload['path'] ) ) {
			status_header( 404 );
			exit;
		}

		if ( (int) get_current_user_id() !== (int) ( $payload['user_id'] ?? 0 ) ) {
			status_header( 403 );
			exit;
		}

		$path = wp_normalize_path( (string) $payload['path'] );
		$base = wp_normalize_path( fma_private_zipdl_dir() );
		if ( strpos( $path, $base ) !== 0 || ! is_readable( $path ) ) {
			delete_transient( 'fma_zipdl_' . $token );
			status_header( 404 );
			exit;
		}

		$filename = isset( $payload['filename'] ) ? sanitize_file_name( (string) $payload['filename'] ) : 'download.zip';
		if ( $filename === '' ) {
			$filename = 'download.zip';
		}

		delete_transient( 'fma_zipdl_' . $token );

		while ( ob_get_level() ) {
			ob_end_clean();
		}

		if ( function_exists( 'fma_set_elfinder_download_notify_cookie' ) ) {
			fma_set_elfinder_download_notify_cookie();
		}

		if ( function_exists( 'nocache_headers' ) ) {
			nocache_headers();
		}

		header( 'Content-Type: application/zip' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		header( 'Content-Length: ' . (string) filesize( $path ) );
		header( 'X-Robots-Tag: noindex, nofollow', true );

		$handle = fopen( $path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Streaming ZIP download.
		if ( $handle ) {
			// AFM-1095: fma-stream-polyfills.php always defines fma_elfinder_passthru
			// (and userland fpassthru when disabled). Never call internals bare.
			if ( function_exists( 'fma_elfinder_passthru' ) ) {
				fma_elfinder_passthru( $handle );
			} else {
				while ( ! feof( $handle ) ) {
					$chunk = fread( $handle, 8192 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Stream fallback when helper missing.
					if ( false === $chunk ) {
						break;
					}
					echo $chunk; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Binary ZIP body.
				}
			}
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Streaming ZIP download.
		}

		wp_delete_file( $path );
		exit;
	}

	add_action( 'init', 'fma_zipdl_bootstrap' );
}
