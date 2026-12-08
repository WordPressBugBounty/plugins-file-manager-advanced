<?php
/**
 * Streaming helpers for hosts that disable fpassthru / stream_copy_to_stream (AFM-1095).
 *
 * Loaded before zipdl and the elFinder connector so every download/preview path
 * (uploads, themes, plugins, zipdl AJAX, stock library) can stream safely.
 *
 * @package File_Manager_Advanced
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Must match PHP internal names when polyfilling disabled functions.

/**
 * Userland fpassthru when the internal is in disable_functions.
 * Covers stock elFinderConnector + any Pro callers without editing the library.
 */
if ( ! function_exists( 'fpassthru' ) ) {
	/**
	 * @param resource $handle Readable stream.
	 * @return int Bytes written.
	 */
	function fpassthru( $handle ) {
		if ( ! is_resource( $handle ) ) {
			return 0;
		}
		$bytes = 0;
		while ( ! feof( $handle ) ) {
			$chunk = fread( $handle, 8192 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Stream polyfill.
			if ( false === $chunk ) {
				break;
			}
			$bytes += strlen( $chunk );
			echo $chunk; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Binary stream body.
		}
		return $bytes;
	}
}

/**
 * Userland stream_copy_to_stream when the internal is disabled.
 */
if ( ! function_exists( 'stream_copy_to_stream' ) ) {
	/**
	 * @param resource $from   Source stream.
	 * @param resource $to     Destination stream.
	 * @param int|null $length Max bytes (null = until EOF).
	 * @param int      $offset Seek offset on $from.
	 * @return int|false
	 */
	function stream_copy_to_stream( $from, $to, $length = null, $offset = 0 ) {
		if ( ! is_resource( $from ) || ! is_resource( $to ) ) {
			return false;
		}
		if ( $offset > 0 ) {
			fseek( $from, $offset );
		}
		$bytes   = 0;
		$to_read = ( null === $length ) ? 0 : (int) $length;
		while ( ! feof( $from ) && ( $to_read <= 0 || $bytes < $to_read ) ) {
			$chunk_size = ( $to_read <= 0 ) ? 8192 : min( 8192, $to_read - $bytes );
			$chunk      = fread( $from, $chunk_size ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Stream polyfill.
			if ( false === $chunk || '' === $chunk ) {
				break;
			}
			$written = fwrite( $to, $chunk ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Stream polyfill.
			if ( false === $written ) {
				return false;
			}
			$bytes += $written;
		}
		return $bytes;
	}
}

// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals

if ( ! function_exists( 'fma_elfinder_passthru' ) ) {
	/**
	 * Stream a handle to output (prefers native/polyfilled fpassthru, else fread).
	 *
	 * @param resource $handle Readable stream.
	 * @return int
	 */
	function fma_elfinder_passthru( $handle ) {
		if ( function_exists( 'fpassthru' ) ) {
			$bytes = fpassthru( $handle );
			return is_int( $bytes ) ? $bytes : 0;
		}
		if ( ! is_resource( $handle ) ) {
			return 0;
		}
		$bytes = 0;
		while ( ! feof( $handle ) ) {
			$chunk = fread( $handle, 8192 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Stream passthru fallback.
			if ( false === $chunk ) {
				break;
			}
			$bytes += strlen( $chunk );
			echo $chunk; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Binary stream body.
		}
		return $bytes;
	}
}

if ( ! function_exists( 'fma_elfinder_stream_copy_to_stream' ) ) {
	/**
	 * Copy stream bytes with a safe fallback.
	 *
	 * @param resource $from   Source.
	 * @param resource $to     Destination.
	 * @param int      $length Max bytes (0 = until EOF).
	 * @param int      $offset Seek on source.
	 * @return int|false
	 */
	function fma_elfinder_stream_copy_to_stream( $from, $to, $length = 0, $offset = 0 ) {
		if ( function_exists( 'stream_copy_to_stream' ) ) {
			return stream_copy_to_stream( $from, $to, $length > 0 ? $length : null, $offset );
		}
		if ( $offset > 0 && is_resource( $from ) ) {
			fseek( $from, $offset );
		}
		$bytes   = 0;
		$to_read = (int) $length;
		while ( is_resource( $from ) && ! feof( $from ) && ( $to_read <= 0 || $bytes < $to_read ) ) {
			$chunk_size = ( $to_read <= 0 ) ? 8192 : min( 8192, $to_read - $bytes );
			$chunk      = fread( $from, $chunk_size ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Stream copy fallback.
			if ( false === $chunk || '' === $chunk ) {
				break;
			}
			$written = fwrite( $to, $chunk ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Stream copy fallback.
			if ( false === $written ) {
				return false;
			}
			$bytes += $written;
		}
		return $bytes;
	}
}
