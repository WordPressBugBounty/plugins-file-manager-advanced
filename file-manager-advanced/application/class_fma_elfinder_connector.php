<?php
/**
 * elFinder connector wrapper — safe streaming without editing vendor library.
 *
 * @package File_Manager_Advanced
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- elFinder connector wrapper; fma_* / class names are public API.

if ( class_exists( 'fma_elFinderConnector' ) ) {
	return;
}

// fma_elfinder_passthru / fma_elfinder_stream_copy_to_stream live in fma-stream-polyfills.php
// (loaded on every request before zipdl) so themes/plugins downloads stay safe too (AFM-1095).
if ( ! function_exists( 'fma_elfinder_passthru' ) ) {
	require_once __DIR__ . '/fma-stream-polyfills.php';
}

/**
 * Connector subclass: only overrides binary streaming for disabled fpassthru hosts.
 */
// phpcs:ignore Universal.Files.SeparateFunctionsFromOO.Mixed -- elFinder streaming helpers live beside connector subclass.
class fma_elFinderConnector extends elFinderConnector {

	/**
	 * Allow one internal put from fma_save_php_file (capability already checked).
	 * elFinder 2.1.70 CSRF requires a browser header that internal PHP calls cannot send.
	 *
	 * @var bool
	 */
	public static $allow_internal_put = false;

	/**
	 * WordPress slashes $_POST; elFinder's parent filter only stripslashes when
	 * magic_quotes_gpc is on (removed in PHP 5.4+). Apply wp_unslash on scalar
	 * values only — parent recurses arrays via $this->input_filter(), so unslashing
	 * the full array again would double-strip put content (\" becomes ").
	 *
	 * When $allow_internal_put is set, fma_save_php_file() already wp_unslash()'d
	 * the content and wrote a programmatic $_POST (no second WP slash). Skip
	 * unslash here so Save Anyway keeps a single intentional backslash (G02-006).
	 *
	 * @param mixed $args Request argument or array of arguments.
	 * @return mixed
	 */
	protected function input_filter( $args ) {
		if ( is_array( $args ) ) {
			return parent::input_filter( $args );
		}

		$args = parent::input_filter( $args );

		if ( self::$allow_internal_put && is_string( $args ) ) {
			return $args;
		}

		return function_exists( 'wp_unslash' ) ? wp_unslash( $args ) : $args;
	}

	/**
	 * AFM-966: Serve folder ZIP via authenticated admin-ajax (not a public uploads URL).
	 * Streaming zipdl through the connector FastCGI path fails on Local/nginx
	 * ("upstream prematurely closed" → Chrome "Site wasn't available").
	 *
	 * @param array $data elFinder output payload with open pointer.
	 * @return bool True when redirect was sent.
	 */
	protected function redirect_zipdl_to_public_file( array $data ) {
		$fp   = $data['pointer'];
		$meta = is_resource( $fp ) ? @stream_get_meta_data( $fp ) : array(); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Non-fatal failure is intentionally ignored.
		$src  = ( is_array( $meta ) && ! empty( $meta['uri'] ) ) ? $meta['uri'] : '';

		$name = 'download.zip';
		if ( ! empty( $data['header'] ) && is_array( $data['header'] ) ) {
			foreach ( $data['header'] as $header_line ) {
				$header_line = (string) $header_line;
				if ( preg_match( "/filename\\*=UTF-8''([^;\\s]+)/i", $header_line, $m ) ) {
					$name = rawurldecode( $m[1] );
					break;
				}
				if ( preg_match( '/filename="([^"]+)"/i', $header_line, $m ) ) {
					$name = $m[1];
					break;
				}
			}
		}

		if ( is_resource( $fp ) ) {
			fclose( $fp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close temp zip stream before redirect.
		}

		if ( $src === '' || ! is_readable( $src ) ) {
			return false;
		}

		if ( ! function_exists( 'fma_create_zipdl_download_url' ) ) {
			return false;
		}

		$url = fma_create_zipdl_download_url( $src, $name );
		if ( ! $url ) {
			return false;
		}

		@unlink( $src ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.unlink_unlink -- Temp zip moved to tokenized download URL.

		while ( ob_get_level() ) {
			ob_end_clean();
		}

		if ( function_exists( 'nocache_headers' ) ) {
			nocache_headers();
		}

		if ( function_exists( 'wp_redirect' ) ) {
			wp_safe_redirect( $url, 302 );
			exit;
		}

		header( 'Location: ' . $url, true, 302 );
		exit;
	}

	/**
	 * Delete afm-zipdl files older than one hour.
	 *
	 * @param string $dir Absolute directory path.
	 * @return void
	 */
	protected function cleanup_afm_zipdl_dir( $dir ) {
		$dir   = trailingslashit( $dir );
		$files = glob( $dir . '*' );
		if ( ! is_array( $files ) ) {
			return;
		}
		$expire = time() - ( defined( 'HOUR_IN_SECONDS' ) ? HOUR_IN_SECONDS : 3600 );
		foreach ( $files as $file ) {
			$base = basename( $file );
			if ( $base === 'index.php' || $base === '.' || $base === '..' ) {
				continue;
			}
			if ( is_file( $file ) && filemtime( $file ) < $expire ) {
				@unlink( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.unlink_unlink -- Expired temp zip cleanup.
			}
		}
	}

	/**
	 * @param array $data
	 * @return void
	 */
	protected function output( array $data ) {
		if ( ! isset( $data['pointer'] ) ) {
			parent::output( $data );
			return;
		}

		try {
			$session = $this->elFinder->getSession();
			if ( $session && method_exists( $session, 'close' ) ) {
				$session->close();
			}
		} catch ( Throwable $e ) {
		}
		// AFM-966: keep streaming when the browser switches to its download manager
		// (iframe/GET attachment aborts otherwise → nginx "upstream prematurely closed").
		ignore_user_abort( true );

		// Dismiss elFinder "Downloading files" notify (stock cookie path is urlencoded).
		if ( function_exists( 'fma_set_elfinder_download_notify_cookie' ) ) {
			fma_set_elfinder_download_notify_cookie();
		}

		$cmd = '';
		if ( isset( $_REQUEST['cmd'] ) && ! is_array( $_REQUEST['cmd'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only request data; capability or connector auth applies.
			$cmd = sanitize_text_field( wp_unslash( $_REQUEST['cmd'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only request data; capability or connector auth applies.
		}
		// AFM-966: zipdl binary stream via FastCGI dies on Local; redirect to uploads instead.
		if ( $cmd === 'zipdl' && ! empty( $_REQUEST['download'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only request data; capability or connector auth applies.
			$this->redirect_zipdl_to_public_file( $data ); // exits on success
			status_header( 500 );
			header( 'Content-Type: text/plain; charset=utf-8' );
			echo 'ZIP download failed.';
			exit;
		}

		if ( $this->header ) {
			self::sendHeader( $this->header );
		}

		elFinder::extendTimeLimit( 0 );

		if ( ! empty( $data['header'] ) ) {
			// Connection: close from zipdl confuses FastCGI/nginx on Local.
			if ( is_array( $data['header'] ) ) {
				$data['header'] = array_values(
					array_filter(
						$data['header'],
						static function ( $h ) {
							return stripos( (string) $h, 'Connection:' ) !== 0;
						}
					)
				);
			}
			self::sendHeader( $data['header'] );
		}

		while ( ob_get_level() ) {
			ob_end_clean();
		}

		$toEnd    = true;
		$fp       = $data['pointer'];
		$sendData = ! ( $this->reqMethod === 'HEAD' || ! empty( $data['info']['xsendfile'] ) );
		$psize    = null;

		if ( ( $this->reqMethod === 'GET' || ! $sendData )
			&& ( elFinder::isSeekableStream( $fp ) || elFinder::isSeekableUrl( $fp ) )
			&& ( array_search( 'Accept-Ranges: none', headers_list(), true ) === false ) ) {
			header( 'Accept-Ranges: bytes' );
			if ( ! empty( $_SERVER['HTTP_RANGE'] ) ) {
				$size = $data['info']['size'];
				$end  = $size - 1;
				$range_header = sanitize_text_field( wp_unslash( $_SERVER['HTTP_RANGE'] ) );
				if ( preg_match( '/bytes=(\d*)-(\d*)(,?)/i', $range_header, $matches ) ) {
					if ( empty( $matches[3] ) ) {
						if ( empty( $matches[1] ) && $matches[1] !== '0' ) {
							$start = $size - $matches[2];
						} else {
							$start = intval( $matches[1] );
							if ( ! empty( $matches[2] ) ) {
								$end = intval( $matches[2] );
								if ( $end >= $size ) {
									$end = $size - 1;
								}
								$toEnd = ( $end === ( $size - 1 ) );
							}
						}
						$psize = $end - $start + 1;

						header( 'HTTP/1.1 206 Partial Content' );
						header( 'Content-Length: ' . $psize );
						header( 'Content-Range: bytes ' . $start . '-' . $end . '/' . $size );

						if ( isset( $data['info']['xsendfile'] ) && strtolower( $data['info']['xsendfile'] ) === 'x-sendfile' ) {
							if ( function_exists( 'header_remove' ) ) {
								header_remove( $data['info']['xsendfile'] );
							} else {
								header( $data['info']['xsendfile'] . ':' );
							}
							unset( $data['info']['xsendfile'] );
							if ( $this->reqMethod !== 'HEAD' ) {
								$sendData = true;
							}
						}

						$sendData && ! elFinder::isSeekableUrl( $fp ) && fseek( $fp, $start );
					}
				}
			}
			if ( $sendData && is_null( $psize ) ) {
				elFinder::rewind( $fp );
			}
		} else {
			header( 'Accept-Ranges: none' );
			if ( isset( $data['info'] ) && ! $data['info']['size'] ) {
				if ( function_exists( 'header_remove' ) ) {
					header_remove( 'Content-Length' );
				} else {
					header( 'Content-Length:' );
				}
			}
		}

		if ( $sendData ) {
			if ( $toEnd || elFinder::isSeekableUrl( $fp ) ) {
				if ( version_compare( PHP_VERSION, '5.6', '<' ) ) {
					file_put_contents( 'php://output', $fp );
				} elseif ( function_exists( 'fma_elfinder_passthru' ) ) {
					fma_elfinder_passthru( $fp );
				} elseif ( function_exists( 'fpassthru' ) ) {
					fpassthru( $fp );
				} else {
					while ( ! feof( $fp ) ) {
						$chunk = fread( $fp, 8192 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Stream passthru fallback when fpassthru is disabled.
						if ( $chunk === false || $chunk === '' ) {
							break;
						}
						echo $chunk; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					}
				}
			} else {
				$out = fopen( 'php://output', 'wb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Binary stream to client.
				fma_elfinder_stream_copy_to_stream( $fp, $out, $psize );
				fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Binary stream to client.
			}
		}

		if ( ! empty( $data['volume'] ) ) {
			$data['volume']->close( $fp, $data['info']['hash'] );
		} else {
			fclose( $fp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close elFinder download stream.
		}
		exit();
	}

	/**
	 * @return bool
	 */
	protected function validateCsrfToken() {
		if ( self::$allow_internal_put ) {
			return true;
		}
		return parent::validateCsrfToken();
	}
}
