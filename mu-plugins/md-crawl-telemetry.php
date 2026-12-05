<?php
/**
 * Plugin Name: MD crawl telemetry
 * Description: Lightweight rotating JSONL recorder (wp-content/md-telemetry/events.jsonl, capped at 512 KB + 1 rotated file) for search/AI crawler visits that reach PHP and HTTP 404 responses, compensating for the shared host's lack of raw HTTP access logs.
 *
 * Zero database queries, zero PII (no visitor IPs stored), and zero disk I/O on
 * ordinary human 200/301 requests. Protected by a deny-all .htaccess and empty
 * index.html matching md-error-recorder.php.
 *
 * @package Md\Mu
 */

declare( strict_types = 1 );

namespace Md\Mu;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors.Discouraged -- standalone rotating log file in wp-content, matching md-error-recorder.php without touching WP_Filesystem or database options.

/**
 * Records search/AI bot requests and HTTP 404 responses into a bounded rotating JSONL log.
 */
final class CrawlTelemetry {

	/**
	 * Directory under wp-content where telemetry files live.
	 */
	public const DIRECTORY = 'md-telemetry';

	/**
	 * Active JSONL file name.
	 */
	public const FILE = 'events.jsonl';

	/**
	 * Rotated previous JSONL file name.
	 */
	public const PREVIOUS = 'events.1.jsonl';

	/**
	 * Maximum bytes per JSONL file before rotation (512 KB -> <= 1 MB total footprint).
	 */
	public const MAX_BYTES = 524288;

	/**
	 * Known search engine and AI crawler User-Agent substrings => canonical bot family label.
	 *
	 * @var array<string, string>
	 */
	private const BOT_SIGNATURES = array(
		'google-inspectiontool' => 'Google-InspectionTool',
		'googleother'           => 'GoogleOther',
		'googlebot'             => 'Googlebot',
		'bingbot'               => 'Bingbot',
		'adidxbot'              => 'Bingbot',
		'msnbot'                => 'MSNBot',
		'oai-searchbot'         => 'OAI-SearchBot',
		'chatgpt-user'          => 'ChatGPT-User',
		'gptbot'                => 'GPTBot',
		'claudebot'             => 'ClaudeBot',
		'claude-web'            => 'Claude-Web',
		'anthropic-ai'          => 'ClaudeBot',
		'perplexitybot'         => 'PerplexityBot',
		'perplexity-user'       => 'Perplexity-User',
		'applebot'              => 'Applebot',
		'yandexbot'             => 'YandexBot',
		'ahrefsbot'             => 'AhrefsBot',
		'semrushbot'            => 'SemrushBot',
		'duckduckbot'           => 'DuckDuckBot',
		'bytespider'            => 'Bytespider',
		'petalbot'              => 'PetalBot',
		'baiduspider'           => 'Baiduspider',
		'meta-externalagent'    => 'Meta-ExternalAgent',
		'meta-webindexer'       => 'Meta-WebIndexer',
	);

	/**
	 * Last HTTP status code observed via WordPress's `status_header` filter.
	 */
	private static int $last_status = 0;

	/**
	 * Registers status tracking and shutdown recording hooks.
	 */
	public static function register(): void {
		\add_filter( 'status_header', array( self::class, 'capture_status_header' ), 999, 2 );
		\add_action( 'shutdown', array( self::class, 'on_shutdown' ), 999 );
	}

	/**
	 * Captures the status code passed through WordPress's `status_header()` helper.
	 *
	 * @param string $status_header Formatted HTTP status line.
	 * @param int    $code          Numeric HTTP status code.
	 * @return string Unmodified status line.
	 */
	public static function capture_status_header( string $status_header, int $code ): string {
		if ( $code > 0 ) {
			self::$last_status = $code;
		}
		return $status_header;
	}

	/**
	 * Resets captured status code (used by tests between simulated requests).
	 */
	public static function reset_state(): void {
		self::$last_status = 0;
	}

	/**
	 * Classifies a User-Agent string into a known search/AI bot label, or '' for ordinary UAs.
	 *
	 * @param string $user_agent Raw HTTP User-Agent header.
	 */
	public static function classify_bot( string $user_agent ): string {
		$lower = strtolower( trim( $user_agent ) );
		if ( '' === $lower ) {
			return '';
		}
		foreach ( self::BOT_SIGNATURES as $needle => $label ) {
			if ( str_contains( $lower, $needle ) ) {
				return $label;
			}
		}
		return '';
	}

	/**
	 * Builds a structured telemetry event when the request is a known bot or HTTP 404, else null.
	 *
	 * @param string $method     HTTP method.
	 * @param string $uri        Request URI.
	 * @param string $user_agent User-Agent header.
	 * @param string $accept     Accept header.
	 * @param string $referer    Referer header.
	 * @param int    $status     HTTP status code.
	 * @return array{ts: string, kind: string, bot: string, method: string, uri: string, status: int, accept_md: bool, ref: string}|null
	 */
	public static function build_event(
		string $method,
		string $uri,
		string $user_agent,
		string $accept,
		string $referer,
		int $status
	): ?array {
		$bot    = self::classify_bot( $user_agent );
		$is_404 = 404 === $status;
		if ( '' === $bot && ! $is_404 ) {
			return null;
		}

		$kind = '' !== $bot && $is_404 ? 'bot_404' : ( $is_404 ? '404' : 'bot' );

		return array(
			'ts'        => gmdate( 'Y-m-d\TH:i:s\Z' ),
			'kind'      => $kind,
			'bot'       => $bot,
			'method'    => substr( strtoupper( self::clean_line( $method ) ?: 'GET' ), 0, 12 ),
			'uri'       => substr( self::clean_line( $uri ) ?: '/', 0, 300 ),
			'status'    => $status > 0 ? $status : 200,
			'accept_md' => str_contains( strtolower( $accept ), 'text/markdown' ),
			'ref'       => substr( self::clean_line( $referer ), 0, 200 ),
		);
	}

	/**
	 * Evaluates the current PHP request on shutdown and appends an event when matched.
	 */
	public static function on_shutdown(): void {
		if ( ( \defined( 'WP_CLI' ) && WP_CLI ) || ! \defined( 'WP_CONTENT_DIR' ) ) {
			return;
		}
		if ( \function_exists( 'wp_doing_cron' ) && \wp_doing_cron() ) {
			return;
		}
		if ( \function_exists( 'is_admin' ) && \is_admin() ) {
			return;
		}
		if ( \function_exists( 'wp_doing_ajax' ) && \wp_doing_ajax() ) {
			return;
		}

		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- sanitized via clean_line() inside build_event().
		$uri    = isset( $_SERVER['REQUEST_URI'] ) && is_string( $_SERVER['REQUEST_URI'] ) ? $_SERVER['REQUEST_URI'] : '';
		$method = isset( $_SERVER['REQUEST_METHOD'] ) && is_string( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : 'GET';
		$ua     = isset( $_SERVER['HTTP_USER_AGENT'] ) && is_string( $_SERVER['HTTP_USER_AGENT'] ) ? $_SERVER['HTTP_USER_AGENT'] : '';
		$accept = isset( $_SERVER['HTTP_ACCEPT'] ) && is_string( $_SERVER['HTTP_ACCEPT'] ) ? $_SERVER['HTTP_ACCEPT'] : '';
		$ref    = isset( $_SERVER['HTTP_REFERER'] ) && is_string( $_SERVER['HTTP_REFERER'] ) ? $_SERVER['HTTP_REFERER'] : '';
		// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash

		if ( '' === $uri ) {
			return;
		}

		$status = self::$last_status;
		if ( 0 === $status ) {
			$code   = http_response_code();
			$status = is_int( $code ) && $code > 0 ? $code : 200;
		}
		if ( 404 !== $status && 410 !== $status && \function_exists( 'is_404' ) && \is_404() ) {
			$status = 404;
		}

		$event = self::build_event( $method, $uri, $ua, $accept, $ref, $status );
		if ( null === $event ) {
			return;
		}

		self::append( (string) WP_CONTENT_DIR, $event );
	}

	/**
	 * Appends one event record to `wp-content/md-telemetry/events.jsonl` with size-bounded rotation.
	 *
	 * @param string               $content_dir Absolute path of wp-content.
	 * @param array<string, mixed> $event       Structured telemetry record.
	 * @param int                  $max_bytes   Rotate threshold in bytes.
	 */
	public static function append( string $content_dir, array $event, int $max_bytes = self::MAX_BYTES ): bool {
		$directory = rtrim( $content_dir, '/\\' ) . '/' . self::DIRECTORY;
		if ( ! is_dir( $directory ) && ! @mkdir( $directory, 0755, true ) && ! is_dir( $directory ) ) {
			return false;
		}
		self::protect( $directory );
		self::rotate( $directory, $max_bytes );

		$encoded = \function_exists( 'wp_json_encode' )
			? \wp_json_encode( $event )
			: json_encode( $event, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		if ( ! is_string( $encoded ) ) {
			return false;
		}

		$written = @file_put_contents( $directory . '/' . self::FILE, $encoded . "\n", FILE_APPEND | LOCK_EX );
		return false !== $written;
	}

	/**
	 * Reads and aggregates the telemetry log (current + rotated file) for CLI / audit inspection.
	 *
	 * @param string $content_dir Absolute path of wp-content.
	 * @param int    $recent_max  Maximum recent rows to include in `recent_events`.
	 * @return array{
	 *     total_events: int,
	 *     bot_counts: array<string, int>,
	 *     status_counts: array<int, int>,
	 *     markdown_bot_hits: int,
	 *     top_404_uris: array<string, int>,
	 *     recent_events: list<array<mixed>>
	 * }
	 */
	public static function summarize( string $content_dir, int $recent_max = 25 ): array {
		$directory     = rtrim( $content_dir, '/\\' ) . '/' . self::DIRECTORY;
		$files         = array( $directory . '/' . self::PREVIOUS, $directory . '/' . self::FILE );
		$total         = 0;
		$bot_counts    = array();
		$status_counts = array();
		$md_hits       = 0;
		$uris_404      = array();
		$recent        = array();
		$cap           = max( 1, $recent_max );

		foreach ( $files as $file ) {
			if ( ! is_file( $file ) || ! is_readable( $file ) ) {
				continue;
			}
			$lines = @file( $file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES );
			if ( ! is_array( $lines ) ) {
				continue;
			}
			foreach ( $lines as $line ) {
				$row = json_decode( $line, true );
				if ( ! is_array( $row ) ) {
					continue;
				}
				++$total;
				$bot = isset( $row['bot'] ) && is_string( $row['bot'] ) ? $row['bot'] : '';
				if ( '' !== $bot ) {
					$bot_counts[ $bot ] = ( $bot_counts[ $bot ] ?? 0 ) + 1;
				}
				$code                   = (int) ( $row['status'] ?? 0 );
				$status_counts[ $code ] = ( $status_counts[ $code ] ?? 0 ) + 1;
				if ( ! empty( $row['accept_md'] ) ) {
					++$md_hits;
				}
				if ( 404 === $code ) {
					$u              = isset( $row['uri'] ) && is_string( $row['uri'] ) ? $row['uri'] : '/';
					$uris_404[ $u ] = ( $uris_404[ $u ] ?? 0 ) + 1;
				}
				$recent[] = $row;
				if ( count( $recent ) > $cap ) {
					array_shift( $recent );
				}
			}
		}

		arsort( $bot_counts );
		arsort( $uris_404 );
		ksort( $status_counts );

		return array(
			'total_events'      => $total,
			'bot_counts'        => $bot_counts,
			'status_counts'     => $status_counts,
			'markdown_bot_hits' => $md_hits,
			'top_404_uris'      => array_slice( $uris_404, 0, 30, true ),
			'recent_events'     => $recent,
		);
	}

	/**
	 * Strips control characters and newlines from an HTTP header fragment.
	 *
	 * @param string $raw Raw input string.
	 */
	private static function clean_line( string $raw ): string {
		$cleaned = preg_replace( '/[\x00-\x1F\x7F]+/', ' ', $raw );
		return trim( is_string( $cleaned ) ? $cleaned : '' );
	}

	/**
	 * Rotates `events.jsonl` into `events.1.jsonl` once `$max_bytes` is reached.
	 *
	 * @param string $directory Telemetry directory path.
	 * @param int    $max_bytes Size limit in bytes.
	 */
	private static function rotate( string $directory, int $max_bytes ): void {
		$current = $directory . '/' . self::FILE;
		$size    = @filesize( $current );
		if ( false === $size || $size < $max_bytes ) {
			return;
		}
		$previous = $directory . '/' . self::PREVIOUS;
		@unlink( $previous );
		@rename( $current, $previous );
	}

	/**
	 * Writes `.htaccess` deny rules and an empty `index.html` into the telemetry directory.
	 *
	 * @param string $directory Telemetry directory path.
	 */
	private static function protect( string $directory ): void {
		$files = array(
			'.htaccess'  => "Require all denied\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n",
			'index.html' => '',
		);
		foreach ( $files as $name => $content ) {
			$target = $directory . '/' . $name;
			if ( ! is_file( $target ) ) {
				@file_put_contents( $target, $content );
			}
		}
	}
}

CrawlTelemetry::register();
