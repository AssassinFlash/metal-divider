<?php
/**
 * IndexNow verification key file management, dynamic fallback responder, and batch URL submission.
 *
 * @package MetalDivider\Site\Seo
 */

declare( strict_types = 1 );

namespace MetalDivider\Site\Seo;

/**
 * Manages the site's 32-character hexadecimal IndexNow key in WordPress options
 * (never hardcoded in version control), atomically synchronizes the static root
 * key verification file `<ABSPATH>/<key>.txt`, serves a dynamic `do_parse_request`
 * fallback if the static file is absent, and submits deduplicated URL batches to
 * the IndexNow API.
 */
final class IndexNow {

	/**
	 * WordPress option name storing the 32-char lowercase hex IndexNow key.
	 */
	public const OPTION_KEY = 'md_site_indexnow_key';

	/**
	 * WordPress option name storing the bounded recent submission ring buffer (last 50 runs).
	 */
	public const LOG_OPTION = 'md_site_indexnow_log';

	/**
	 * Maximum ring-buffer entries retained in `md_site_indexnow_log`.
	 */
	public const MAX_LOG_ENTRIES = 50;

	/**
	 * Per-post transient cooldown in seconds for automatic publish/update pings (15 minutes).
	 */
	public const AUTO_COOLDOWN_TTL = 900;

	/**
	 * Canonical production hostname eligible for automatic publish/update IndexNow pings.
	 */
	public const CANONICAL_HOST = 'metal-divider.com';

	/**
	 * Canonical IndexNow submission endpoint.
	 */
	public const ENDPOINT = 'https://api.indexnow.org/indexnow';

	/**
	 * HTTP Cache-Control TTL in seconds for the dynamic `/<key>.txt` fallback (24 hours).
	 */
	public const KEY_FILE_TTL = 86400;

	/**
	 * Optional HTTP header emitter override for testing.
	 *
	 * @var (callable(string): void)|null
	 */
	private $header_sender;

	/**
	 * Optional request terminator override for testing.
	 *
	 * @var (callable(): void)|null
	 */
	private $terminator;

	/**
	 * Constructs the IndexNow controller with optional test doubles.
	 *
	 * @param (callable(string): void)|null $header_sender Optional HTTP header sender callback.
	 * @param (callable(): void)|null       $terminator    Optional termination callback replacing exit.
	 */
	public function __construct( ?callable $header_sender = null, ?callable $terminator = null ) {
		$this->header_sender = $header_sender;
		$this->terminator    = $terminator;
	}

	/**
	 * Registers the early `do_parse_request` fallback responder for `/<key>.txt`
	 * and debounced automatic IndexNow notification on post publication/update.
	 */
	public function register(): void {
		\add_filter( 'do_parse_request', array( $this, 'maybe_serve_early' ), -10, 1 );
		\add_action( 'transition_post_status', array( $this, 'on_transition_post_status' ), 20, 3 );
	}

	/**
	 * Automatically notifies IndexNow when an indexable `page`, `product`, or `post`
	 * publishes or updates on canonical production (`metal-divider.com`), debounced per post ID.
	 *
	 * @param string $new_status New post status.
	 * @param string $old_status Previous post status.
	 * @param mixed  $post       Post object.
	 */
	public function on_transition_post_status( string $new_status, string $old_status, mixed $post ): void {
		unset( $old_status );
		if ( 'publish' !== $new_status || ! ( $post instanceof \WP_Post ) ) {
			return;
		}
		if ( ! in_array( (string) $post->post_type, array( 'page', 'product', 'post' ), true ) ) {
			return;
		}
		$post_id = (int) $post->ID;
		if ( $post_id <= 0 ) {
			return;
		}
		if ( ( \function_exists( 'wp_is_post_revision' ) && \wp_is_post_revision( $post_id ) )
			|| ( \function_exists( 'wp_is_post_autosave' ) && \wp_is_post_autosave( $post_id ) ) ) {
			return;
		}

		$home_url = \MetalDivider\Site\I18n\Languages::unfiltered_home_url( '/' );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Guarded fallback when wp_parse_url() is unavailable in tests.
		$parsed_host = \function_exists( 'wp_parse_url' ) ? \wp_parse_url( $home_url, PHP_URL_HOST ) : parse_url( $home_url, PHP_URL_HOST );
		$host        = is_string( $parsed_host ) ? strtolower( trim( $parsed_host ) ) : '';
		if ( self::CANONICAL_HOST !== $host ) {
			return;
		}

		$key = self::get_key();
		if ( '' === $key ) {
			return;
		}

		$transient_key = 'md_indexnow_cd_' . $post_id;
		if ( \function_exists( 'get_transient' ) && false !== \get_transient( $transient_key ) ) {
			return;
		}

		$urls = self::urls_for_post( $post );
		if ( array() === $urls ) {
			return;
		}

		if ( \function_exists( 'set_transient' ) ) {
			\set_transient( $transient_key, 1, self::AUTO_COOLDOWN_TTL );
		}

		$results = self::submit_urls( $urls, $host, $key, 50 );
		self::record_submission_log( 'publish:' . $post->post_type . ':' . $post_id, count( $urls ), $results );
	}

	/**
	 * Resolves canonical indexable URLs (across localized editions when source-language) for a post.
	 *
	 * @param \WP_Post $post Published post object.
	 * @return list<string> Filtered canonical URLs (excluding `/blog/` shell and `/inquiry/thank-you/`).
	 */
	public static function urls_for_post( \WP_Post $post ): array {
		$urls      = array();
		$permalink = \function_exists( 'get_permalink' ) ? (string) \get_permalink( (int) $post->ID ) : '';
		if ( '' !== $permalink ) {
			$urls[] = $permalink;
		}
		$slug = trim( (string) $post->post_name );
		if ( 'product' === (string) $post->post_type && '' !== $slug ) {
			foreach ( \MetalDivider\Site\I18n\Languages::ALL as $lang ) {
				$urls[] = \MetalDivider\Site\I18n\Languages::home_url( '/pattern/' . $slug . '/', $lang );
			}
		} elseif ( 'post' === (string) $post->post_type && '' !== $slug ) {
			foreach ( \MetalDivider\Site\I18n\Languages::ALL as $lang ) {
				$urls[] = \MetalDivider\Site\I18n\Languages::home_url( '/blog/' . $slug . '/', $lang );
			}
		}

		$out  = array();
		$seen = array();
		foreach ( $urls as $raw ) {
			$url = trim( $raw );
			if ( '' === $url || isset( $seen[ $url ] ) ) {
				continue;
			}
			if ( 1 === preg_match( '#/(?:inquiry/)?thank-you(?:/|$)#i', $url ) ) {
				continue;
			}
			if ( ! BlogState::has_published_posts() && 1 === preg_match( '#/blog/?$#i', $url ) ) {
				continue;
			}
			$seen[ $url ] = true;
			$out[]        = $url;
		}
		return $out;
	}

	/**
	 * Records a submission summary into the bounded `md_site_indexnow_log` ring buffer.
	 *
	 * @param string                                                                    $trigger   Trigger label (`cli` or `publish:<type>:<id>`).
	 * @param int                                                                       $url_count Total unique URLs submitted.
	 * @param list<array{batch: int, count: int, status: int, ok: bool, error: string}> $results   Per-batch results.
	 */
	public static function record_submission_log( string $trigger, int $url_count, array $results ): void {
		if ( ! \function_exists( 'get_option' ) || ! \function_exists( 'update_option' ) ) {
			return;
		}
		$ok_batches = 0;
		$statuses   = array();
		foreach ( $results as $row ) {
			if ( ! empty( $row['ok'] ) ) {
				++$ok_batches;
			}
			$statuses[] = (int) $row['status'];
		}
		$existing = \get_option( self::LOG_OPTION );
		$list     = is_array( $existing ) ? array_values( $existing ) : array();
		$list[]   = array(
			'ts'         => gmdate( 'Y-m-d\TH:i:s\Z' ),
			'trigger'    => $trigger,
			'urls'       => $url_count,
			'batches'    => count( $results ),
			'ok_batches' => $ok_batches,
			'statuses'   => $statuses,
		);
		if ( count( $list ) > self::MAX_LOG_ENTRIES ) {
			$list = array_slice( $list, -self::MAX_LOG_ENTRIES );
		}
		\update_option( self::LOG_OPTION, $list, false );
	}

	/**
	 * Returns the stored IndexNow submission ring buffer (oldest to newest).
	 *
	 * @return list<array<string, mixed>>
	 */
	public static function get_submission_log(): array {
		if ( ! \function_exists( 'get_option' ) ) {
			return array();
		}
		$raw = \get_option( self::LOG_OPTION );
		if ( ! is_array( $raw ) ) {
			return array();
		}
		$out = array();
		foreach ( $raw as $item ) {
			if ( is_array( $item ) ) {
				$out[] = $item;
			}
		}
		return $out;
	}

	/**
	 * Intercepts `/<key>.txt` requests on `do_parse_request` before WordPress routing.
	 *
	 * @param mixed $do_parse Incoming `do_parse_request` boolean.
	 * @return mixed Unchanged `$do_parse` when the request does not match `/<key>.txt`.
	 */
	public function maybe_serve_early( mixed $do_parse ): mixed {
		$this->maybe_serve();
		return $do_parse;
	}

	/**
	 * Validates whether a candidate value is a strict 32-character lowercase hexadecimal key.
	 *
	 * @param mixed $value Candidate key value.
	 */
	public static function is_valid_key( mixed $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[0-9a-f]{32}$/', $value );
	}

	/**
	 * Generates a cryptographically random 32-character lowercase hexadecimal IndexNow key.
	 */
	public static function generate_key(): string {
		return bin2hex( random_bytes( 16 ) );
	}

	/**
	 * Reads the current validated IndexNow key from WordPress options, or empty string if absent/invalid.
	 */
	public static function get_key(): string {
		if ( ! \function_exists( 'get_option' ) ) {
			return '';
		}
		$stored = \get_option( self::OPTION_KEY );
		return self::is_valid_key( $stored ) ? (string) $stored : '';
	}

	/**
	 * Builds the canonical `keyLocation` URL for an IndexNow key at the site root.
	 *
	 * @param string $home_url Canonical site root URL (e.g. `https://metal-divider.com/`).
	 * @param string $key      Validated 32-character lowercase hex key.
	 */
	public static function key_location( string $home_url, string $key ): string {
		$base = rtrim( trim( $home_url ), '/' );
		if ( '' === $base ) {
			$base = 'https://metal-divider.com';
		}
		return $base . '/' . $key . '.txt';
	}

	/**
	 * Ensures a valid 32-char hex key exists in `md_site_indexnow_key` and atomically writes
	 * `<abspath>/<key>.txt` containing the raw key. Idempotent on repeated runs.
	 *
	 * @param string $abspath WordPress root directory path (`ABSPATH`).
	 * @return array{key: string, key_generated: bool, file_path: string, file_written: bool, error: string} Sync result.
	 */
	public static function ensure_key_file( string $abspath ): array {
		$key           = self::get_key();
		$key_generated = false;

		if ( '' === $key ) {
			$key           = self::generate_key();
			$key_generated = true;
			if ( \function_exists( 'update_option' ) ) {
				\update_option( self::OPTION_KEY, $key );
			}
		}

		$trimmed      = rtrim( trim( $abspath ), '/\\' );
		$file_path    = '' !== $trimmed ? $trimmed . '/' . $key . '.txt' : '';
		$file_written = false;
		$error        = '';

		if ( '' !== $file_path ) {
			clearstatcache( true, $file_path );
			$needs_write = true;
			if ( is_file( $file_path ) && is_readable( $file_path ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local static key file under ABSPATH.
				$existing = file_get_contents( $file_path );
				if ( $existing === $key ) {
					$needs_write = false;
				}
			}

			if ( $needs_write ) {
				if ( ! is_dir( $trimmed ) || ! is_writable( $trimmed ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- Pure filesystem guard before atomic temp file write.
					$error = sprintf( 'directory not writable: %s', $trimmed );
				} else {
					$tmp_path = $trimmed . '/.md-indexnow-' . bin2hex( random_bytes( 6 ) ) . '.tmp';
					// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Atomic temp write before rename.
					$written = file_put_contents( $tmp_path, $key, LOCK_EX );
					if ( false === $written || strlen( $key ) !== $written ) {
						$error = sprintf( 'failed writing temp file for %s', $file_path );
						if ( file_exists( $tmp_path ) ) {
							// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink, WordPress.PHP.NoSilencedErrors.Discouraged -- Temp file cleanup after failed write.
							@unlink( $tmp_path );
						}
					} else {
						// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Atomic POSIX rename into ABSPATH.
						$renamed = rename( $tmp_path, $file_path );
						if ( ! $renamed ) {
							$error = sprintf( 'failed renaming temp file into %s', $file_path );
							if ( file_exists( $tmp_path ) ) {
								// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink, WordPress.PHP.NoSilencedErrors.Discouraged -- Temp file cleanup after failed rename.
								@unlink( $tmp_path );
							}
						} else {
							$file_written = true;
							clearstatcache( true, $file_path );
						}
					}
				}
			}
		}

		return array(
			'key'           => $key,
			'key_generated' => $key_generated,
			'file_path'     => $file_path,
			'file_written'  => $file_written,
			'error'         => $error,
		);
	}

	/**
	 * Read-only drift check verifying the option carries a valid 32-char hex key and
	 * `<abspath>/<key>.txt` exists with matching contents.
	 *
	 * @param string $abspath WordPress root directory path (`ABSPATH`).
	 * @return list<string> Drift messages (empty when clean).
	 */
	public static function drift( string $abspath ): array {
		$rows = array();
		$key  = self::get_key();

		if ( '' === $key ) {
			$rows[] = sprintf(
				'indexnow key: missing or invalid in option %s (run wp md-site seo to generate)',
				self::OPTION_KEY
			);
			return $rows;
		}

		$trimmed = rtrim( trim( $abspath ), '/\\' );
		if ( '' !== $trimmed ) {
			$file_path = $trimmed . '/' . $key . '.txt';
			clearstatcache( true, $file_path );
			if ( ! is_file( $file_path ) || ! is_readable( $file_path ) ) {
				$rows[] = sprintf(
					'indexnow key file: missing at %s (run wp md-site seo to write)',
					$file_path
				);
			} else {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local static key file read-only verification.
				$contents = file_get_contents( $file_path );
				if ( $contents !== $key ) {
					$rows[] = sprintf(
						'indexnow key file: contents mismatch at %s (run wp md-site seo to repair)',
						$file_path
					);
				}
			}
		}

		return $rows;
	}

	/**
	 * Determines whether an incoming HTTP request targets the exact root `/<key>.txt` path on GET/HEAD.
	 *
	 * @param string $request_uri Raw request URI.
	 * @param string $method      HTTP request method.
	 * @param string $key         Validated 32-char lowercase hex key.
	 */
	public static function should_serve_request( string $request_uri, string $method, string $key ): bool {
		if ( ! self::is_valid_key( $key ) ) {
			return false;
		}

		$normalized_method = strtoupper( trim( $method ) );
		if ( 'GET' !== $normalized_method && 'HEAD' !== $normalized_method ) {
			return false;
		}

		$uri = trim( $request_uri );
		if ( '' === $uri || ! str_starts_with( $uri, '/' ) || str_starts_with( $uri, '//' ) ) {
			return false;
		}

		$path = $uri;
		$qpos = strpos( $path, '?' );
		if ( false !== $qpos ) {
			$path = substr( $path, 0, $qpos );
		}
		$hpos = strpos( $path, '#' );
		if ( false !== $hpos ) {
			$path = substr( $path, 0, $hpos );
		}

		return '/' . $key . '.txt' === $path;
	}

	/**
	 * Serves `/<key>.txt` dynamically when the static verification file is not served by the web server.
	 */
	public function maybe_serve(): void {
		if ( ( \defined( 'WP_CLI' ) && WP_CLI ) || ( \function_exists( 'wp_doing_cron' ) && \wp_doing_cron() ) ) {
			return;
		}

		$key = self::get_key();
		if ( '' === $key ) {
			return;
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Read-only exact comparison against '/<key>.txt'.
		$raw_uri = isset( $_SERVER['REQUEST_URI'] ) && is_string( $_SERVER['REQUEST_URI'] ) ? $_SERVER['REQUEST_URI'] : '';
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Read-only exact comparison against GET/HEAD.
		$raw_method = isset( $_SERVER['REQUEST_METHOD'] ) && is_string( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : 'GET';

		if ( ! self::should_serve_request( $raw_uri, $raw_method, $key ) ) {
			return;
		}

		$this->serve_key_response( $raw_method, $key );
	}

	/**
	 * Sends HTTP 200 headers and raw IndexNow key body for GET/HEAD requests.
	 *
	 * @param string $method HTTP request method (`GET` or `HEAD`).
	 * @param string $key    Validated 32-char lowercase hex key.
	 */
	public function serve_key_response( string $method, string $key ): void {
		if ( \function_exists( 'status_header' ) ) {
			\status_header( 200 );
		}

		$this->send_header( 'Content-Type: text/plain; charset=utf-8' );
		$this->send_header( 'Cache-Control: public, max-age=' . self::KEY_FILE_TTL );
		$this->send_header( 'X-Content-Type-Options: nosniff' );

		if ( 'HEAD' !== strtoupper( trim( $method ) ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Validated 32-char lowercase hex key served as text/plain with nosniff.
			echo $key;
		}

		$this->terminate();
	}

	/**
	 * Deduplicates URLs and submits them in JSON POST batches to `https://api.indexnow.org/indexnow`.
	 *
	 * @param array<int, string>                                   $urls        Candidate canonical URLs.
	 * @param string                                               $host        Canonical site hostname (e.g. `metal-divider.com`).
	 * @param string                                               $key         Validated 32-char lowercase hex key.
	 * @param int                                                  $batch_size  URLs per POST request (1–10000).
	 * @param (callable(string, array<string, mixed>): mixed)|null $http_poster Optional HTTP POST transport override for testing.
	 * @return list<array{batch: int, count: int, status: int, ok: bool, error: string}> Per-batch HTTP status report.
	 */
	public static function submit_urls(
		array $urls,
		string $host,
		string $key,
		int $batch_size = 100,
		?callable $http_poster = null
	): array {
		$clean_host = strtolower( trim( $host ) );
		$clean_host = (string) preg_replace( '#^https?://#i', '', $clean_host );
		$clean_host = trim( $clean_host, '/' );

		if ( '' === $clean_host || ! self::is_valid_key( $key ) ) {
			return array();
		}

		$unique = array();
		foreach ( $urls as $raw_url ) {
			$url = trim( $raw_url );
			if ( '' === $url || 1 !== preg_match( '#^https?://[^/\s]+(?:/[^\s]*)?$#i', $url ) ) {
				continue;
			}
			$unique[ $url ] = true;
		}

		$url_list = array_keys( $unique );
		if ( array() === $url_list ) {
			return array();
		}

		$chunk_size   = max( 1, min( 10000, $batch_size ) );
		$key_location = 'https://' . $clean_host . '/' . $key . '.txt';
		$batches      = array_chunk( $url_list, $chunk_size );
		$results      = array();

		foreach ( $batches as $index => $batch ) {
			$payload = array(
				'host'        => $clean_host,
				'key'         => $key,
				'keyLocation' => $key_location,
				'urlList'     => $batch,
			);

			// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Guarded fallback when wp_json_encode is unavailable in unit tests.
			$body = \function_exists( 'wp_json_encode' ) ? (string) \wp_json_encode( $payload, JSON_UNESCAPED_SLASHES ) : (string) json_encode( $payload, JSON_UNESCAPED_SLASHES );

			$request_args = array(
				'timeout' => 15,
				'headers' => array(
					'Content-Type' => 'application/json; charset=utf-8',
				),
				'body'    => $body,
			);

			if ( null !== $http_poster ) {
				$response = $http_poster( self::ENDPOINT, $request_args );
			} elseif ( \function_exists( 'wp_remote_post' ) ) {
				$response = \wp_remote_post( self::ENDPOINT, $request_args );
			} else {
				$response = null;
			}

			$status = 0;
			$error  = '';
			if ( \function_exists( 'is_wp_error' ) && \is_wp_error( $response ) ) {
				$error = $response->get_error_message();
			} elseif ( is_array( $response ) && \function_exists( 'wp_remote_retrieve_response_code' ) ) {
				$status = (int) \wp_remote_retrieve_response_code( $response );
			} elseif ( is_array( $response ) && isset( $response['response']['code'] ) && is_numeric( $response['response']['code'] ) ) {
				$status = (int) $response['response']['code'];
			} elseif ( is_int( $response ) ) {
				$status = $response;
			} else {
				$error = 'No HTTP transport available';
			}

			$results[] = array(
				'batch'  => $index + 1,
				'count'  => count( $batch ),
				'status' => $status,
				'ok'     => $status >= 200 && $status < 300,
				'error'  => $error,
			);
		}

		return $results;
	}

	/**
	 * Emits a single HTTP header line (or delegates to the injected test double).
	 *
	 * @param string $line Raw HTTP header line.
	 */
	private function send_header( string $line ): void {
		if ( null !== $this->header_sender ) {
			( $this->header_sender )( $line );
			return;
		}
		if ( ! headers_sent() ) {
			header( $line );
		}
	}

	/**
	 * Terminates request execution after serving `/<key>.txt` (or delegates to the injected test double).
	 */
	private function terminate(): void {
		if ( null !== $this->terminator ) {
			( $this->terminator )();
			return;
		}
		exit;
	}
}
