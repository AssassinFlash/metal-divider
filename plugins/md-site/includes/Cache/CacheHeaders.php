<?php
/**
 * Edge-cache response header guard for anonymous public HTML pages.
 *
 * @package MetalDivider\Site
 */

declare( strict_types = 1 );

namespace MetalDivider\Site\Cache;

/**
 * Emits explicit edge-cacheability headers (`public, max-age=0, s-maxage=3600,
 * stale-while-revalidate=86400` + `Vary: Accept, Accept-Encoding`, clearing
 * `Expires`) for clean anonymous GET/HEAD HTML pages so Hostinger hCDN caches
 * them at the edge, while forcing `private, no-store` and LiteSpeed no-cache
 * markers on authenticated, mutating, thank-you, preview, and debug requests.
 */
final class CacheHeaders {

	/**
	 * Decision policy: emit public edge-cache headers.
	 */
	public const POLICY_PUBLIC = 'public';

	/**
	 * Decision policy: emit private no-store headers and no-cache markers.
	 */
	public const POLICY_PRIVATE = 'private';

	/**
	 * Decision policy: do not alter response cache headers.
	 */
	public const POLICY_PASSTHROUGH = 'passthrough';

	/**
	 * Public edge-cache directive for anonymous HTML pages.
	 */
	public const PUBLIC_CACHE_CONTROL = 'public, max-age=0, s-maxage=3600, stale-while-revalidate=86400';

	/**
	 * Private no-store directive for authenticated or dynamic requests.
	 */
	public const PRIVATE_CACHE_CONTROL = 'private, no-store, no-cache, must-revalidate, max-age=0';

	/**
	 * Representation variance header for public HTML responses.
	 */
	public const PUBLIC_VARY = 'Accept, Accept-Encoding';

	/**
	 * `.htaccess` marker delimiters for static workshop video & media caching.
	 */
	public const STATIC_MEDIA_HTACCESS_BEGIN = '# BEGIN MD_STATIC_MEDIA_CACHE';
	public const STATIC_MEDIA_HTACCESS_END   = '# END MD_STATIC_MEDIA_CACHE';

	/**
	 * Returns the canonical `.htaccess` block giving static `.mp4`, `.webm`,
	 * `.webp`, and `.jpg`/`.jpeg` assets 1-year immutable caching and explicit
	 * `Accept-Ranges: bytes` support for HTTP 206 video streaming.
	 */
	public static function static_media_htaccess_block(): string {
		return implode(
			"\n",
			array(
				self::STATIC_MEDIA_HTACCESS_BEGIN,
				'<IfModule mod_expires.c>',
				'ExpiresActive On',
				'ExpiresByType video/mp4 "access plus 1 year"',
				'ExpiresByType video/webm "access plus 1 year"',
				'ExpiresByType image/webp "access plus 1 year"',
				'ExpiresByType image/jpeg "access plus 1 year"',
				'</IfModule>',
				'<IfModule mod_headers.c>',
				'<FilesMatch "\.(?:mp4|webm|webp|jpe?g)$">',
				'Header set Cache-Control "public, max-age=31536000, immutable"',
				'Header set Accept-Ranges "bytes"',
				'</FilesMatch>',
				'</IfModule>',
				self::STATIC_MEDIA_HTACCESS_END,
			)
		);
	}

	/**
	 * Pure transformation inserting or updating `MD_STATIC_MEDIA_CACHE` in `.htaccess`.
	 *
	 * @param string $contents Existing `.htaccess` contents.
	 */
	public static function apply_static_media_htaccess_block( string $contents ): string {
		$eol        = str_contains( $contents, "\r\n" ) ? "\r\n" : "\n";
		$normalized = str_replace( "\r\n", "\n", $contents );
		$block      = self::static_media_htaccess_block();
		$pattern    = '/^' . preg_quote( self::STATIC_MEDIA_HTACCESS_BEGIN, '/' ) . '.*?^' . preg_quote( self::STATIC_MEDIA_HTACCESS_END, '/' ) . '/ms';

		if ( 1 === preg_match( $pattern, $normalized ) ) {
			$result = (string) preg_replace( $pattern, $block, $normalized, 1 );
		} elseif ( 1 === preg_match( '/^# BEGIN WordPress/m', $normalized ) ) {
			$result = (string) preg_replace( '/^# BEGIN WordPress/m', $block . "\n# BEGIN WordPress", $normalized, 1 );
		} else {
			$result = $block . "\n" . ltrim( $normalized, "\n" );
		}

		return "\r\n" === $eol ? str_replace( "\n", "\r\n", $result ) : $result;
	}

	/**
	 * Idempotently syncs the `MD_STATIC_MEDIA_CACHE` block into `<abspath>/.htaccess`.
	 *
	 * @param string $abspath WordPress root directory path (`ABSPATH`).
	 * @return array{status: string, file_path: string, error: string} Sync report.
	 */
	public static function ensure_static_media_cache( string $abspath ): array {
		$trimmed = rtrim( trim( $abspath ), '/\\' );
		if ( '' === $trimmed ) {
			return array(
				'status'    => 'skipped',
				'file_path' => '',
				'error'     => '',
			);
		}

		$file_path = $trimmed . '/.htaccess';
		clearstatcache( true, $file_path );
		if ( ! is_file( $file_path ) || ! is_readable( $file_path ) ) {
			return array(
				'status'    => 'absent',
				'file_path' => $file_path,
				'error'     => '',
			);
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local site .htaccess sync.
		$current = file_get_contents( $file_path );
		if ( false === $current ) {
			return array(
				'status'    => 'error',
				'file_path' => $file_path,
				'error'     => sprintf( 'failed reading %s', $file_path ),
			);
		}

		$updated = self::apply_static_media_htaccess_block( $current );
		if ( $updated === $current ) {
			return array(
				'status'    => 'unchanged',
				'file_path' => $file_path,
				'error'     => '',
			);
		}

		if ( ! is_writable( $file_path ) || ! is_writable( $trimmed ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- Guard before atomic temp rename.
			return array(
				'status'    => 'error',
				'file_path' => $file_path,
				'error'     => sprintf( 'not writable: %s', $file_path ),
			);
		}

		$perms    = fileperms( $file_path );
		$tmp_path = $trimmed . '/.md-media-htaccess-' . bin2hex( random_bytes( 6 ) ) . '.tmp';
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Atomic temp write before rename.
		$written = file_put_contents( $tmp_path, $updated, LOCK_EX );
		if ( false === $written || strlen( $updated ) !== $written ) {
			if ( file_exists( $tmp_path ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink, WordPress.PHP.NoSilencedErrors.Discouraged -- Temp cleanup after failed write.
				@unlink( $tmp_path );
			}
			return array(
				'status'    => 'error',
				'file_path' => $file_path,
				'error'     => sprintf( 'failed writing temp file for %s', $file_path ),
			);
		}

		if ( false !== $perms ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod, WordPress.PHP.NoSilencedErrors.Discouraged -- Preserve original .htaccess permissions.
			@chmod( $tmp_path, $perms & 0777 );
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Atomic POSIX rename into ABSPATH/.htaccess.
		if ( ! rename( $tmp_path, $file_path ) ) {
			if ( file_exists( $tmp_path ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink, WordPress.PHP.NoSilencedErrors.Discouraged -- Temp cleanup after failed rename.
				@unlink( $tmp_path );
			}
			return array(
				'status'    => 'error',
				'file_path' => $file_path,
				'error'     => sprintf( 'failed renaming temp file into %s', $file_path ),
			);
		}

		clearstatcache( true, $file_path );
		return array(
			'status'    => 'written',
			'file_path' => $file_path,
			'error'     => '',
		);
	}

	/**
	 * Read-only drift check for the `MD_STATIC_MEDIA_CACHE` `.htaccess` block.
	 *
	 * @param string $abspath WordPress root directory path (`ABSPATH`).
	 * @return list<string> Drift rows (empty when synced or when `.htaccess` is absent).
	 */
	public static function static_media_cache_drift( string $abspath ): array {
		$trimmed = rtrim( trim( $abspath ), '/\\' );
		if ( '' === $trimmed ) {
			return array();
		}

		$file_path = $trimmed . '/.htaccess';
		clearstatcache( true, $file_path );
		if ( ! is_file( $file_path ) || ! is_readable( $file_path ) ) {
			return array();
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Read-only drift inspection of .htaccess.
		$current = file_get_contents( $file_path );
		if ( false === $current ) {
			return array( sprintf( 'static-media .htaccess: unreadable at %s', $file_path ) );
		}

		if ( self::apply_static_media_htaccess_block( $current ) !== $current ) {
			return array(
				sprintf(
					'static-media .htaccess: static media cache block missing or stale in %s (run wp md-site seo to repair)',
					$file_path
				),
			);
		}

		return array();
	}

	/**
	 * Cookie name prefixes indicating an authenticated, protected, or cart session.
	 *
	 * @var list<string>
	 */
	public const SESSION_COOKIE_PREFIXES = array(
		'wordpress_logged_in_',
		'wordpress_sec_',
		'wp-postpass_',
		'comment_author_',
		'woocommerce_items_in_cart',
		'wp_woocommerce_session_',
	);

	/**
	 * Query parameters that explicitly mark a debug, preview, or dynamic request.
	 *
	 * @var list<string>
	 */
	public const DEBUG_QUERY_PARAMS = array(
		'mdaudit',
		'cb',
		'preview',
		'preview_id',
		'preview_nonce',
		'md_inquiry',
	);

	/**
	 * Header emitter callback.
	 *
	 * @var \Closure(string, bool): void
	 */
	private \Closure $send_header;

	/**
	 * Header remover callback.
	 *
	 * @var \Closure(string): void
	 */
	private \Closure $remove_header;

	/**
	 * Headers-sent probe callback.
	 *
	 * @var \Closure(): bool
	 */
	private \Closure $headers_sent;

	/**
	 * Tracks whether LiteSpeed no-cache markers were already fired on this instance.
	 *
	 * @var bool
	 */
	private bool $nocache_marked = false;

	/**
	 * Creates the header guard with optional I/O callbacks for unit tests.
	 *
	 * @param (callable(string, bool): void)|null $send_header   Header sender (defaults to PHP `header()`).
	 * @param (callable(string): void)|null       $remove_header Header remover (defaults to PHP `header_remove()`).
	 * @param (callable(): bool)|null             $headers_sent  Headers-sent check (defaults to PHP `headers_sent()`).
	 */
	public function __construct(
		?callable $send_header = null,
		?callable $remove_header = null,
		?callable $headers_sent = null,
	) {
		$this->send_header   = null !== $send_header
			? \Closure::fromCallable( $send_header )
			: static function ( string $header, bool $replace = true ): void {
				header( $header, $replace );
			};
		$this->remove_header = null !== $remove_header
			? \Closure::fromCallable( $remove_header )
			: static function ( string $name ): void {
				header_remove( $name );
			};
		$this->headers_sent  = null !== $headers_sent
			? \Closure::fromCallable( $headers_sent )
			: static fn(): bool => headers_sent();
	}

	/**
	 * Hooks early no-cache marking and late header emission on `template_redirect`.
	 *
	 * Priority 5 flags private/dynamic requests before LiteSpeed Cache seals its
	 * control flags; priority 100 runs after legacy redirects (1), canonical
	 * redirects (10), and AgentMarkdown (20), when `is_404()`, `is_search()`,
	 * `is_preview()`, `is_feed()`, `is_robots()`, and HTTP status are all final.
	 */
	public function register(): void {
		add_action( 'template_redirect', array( $this, 'apply_nocache_markers' ), 5 );
		add_action( 'template_redirect', array( $this, 'emit' ), 100 );
		add_filter( 'rest_send_nocache_headers', array( $this, 'rest_search_nocache' ), 20 );
	}

	/**
	 * REST dispatch finishes before template_redirect. Mark predictive search
	 * private in the REST server and in LiteSpeed's response policy.
	 *
	 * @param bool $send Whether WordPress is already sending no-cache headers.
	 */
	public function rest_search_nocache( bool $send ): bool {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- compare only the request path to the fixed REST endpoint.
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
		$path = self::without_locale_prefix( explode( '?', $uri, 2 )[0] );
		if ( '/wp-json/wp/v2/search' !== rtrim( $path, '/' ) ) {
			return $send;
		}
		$this->mark_nocache( 'rest-search' );
		return true;
	}

	/**
	 * Marks explicitly private or dynamic requests uncacheable for LiteSpeed/WP page caches.
	 */
	public function apply_nocache_markers(): void {
		$this->apply_nocache_markers_for_context( $this->collect_context() );
	}

	/**
	 * Applies no-cache markers for a supplied request context.
	 *
	 * @param array<string, mixed> $context Normalized request context.
	 * @return array{policy: string, reason: string}
	 */
	public function apply_nocache_markers_for_context( array $context ): array {
		$decision = self::decide( $context );
		if ( self::POLICY_PRIVATE === $decision['policy'] ) {
			$this->mark_nocache( $decision['reason'] );
		}
		return $decision;
	}

	/**
	 * Emits the decided cache headers for the current WordPress request.
	 */
	public function emit(): void {
		$this->emit_for_context( $this->collect_context() );
	}

	/**
	 * Emits the decided cache headers for a supplied request context.
	 *
	 * @param array<string, mixed> $context Normalized request context.
	 * @return array{policy: string, reason: string}
	 */
	public function emit_for_context( array $context ): array {
		$decision = self::decide( $context );

		if ( self::POLICY_PRIVATE === $decision['policy'] ) {
			$this->mark_nocache( $decision['reason'] );
			if ( ! ( $this->headers_sent )() ) {
				( $this->send_header )( 'Cache-Control: ' . self::PRIVATE_CACHE_CONTROL, true );
			}
			return $decision;
		}

		if ( self::POLICY_PUBLIC === $decision['policy'] && ! ( $this->headers_sent )() ) {
			( $this->remove_header )( 'Expires' );
			( $this->send_header )( 'Cache-Control: ' . self::PUBLIC_CACHE_CONTROL, true );
			( $this->send_header )( 'Vary: ' . self::PUBLIC_VARY, true );
		}

		return $decision;
	}

	/**
	 * Pure cache-policy decision function for any request context.
	 *
	 * @param array<string, mixed> $context {
	 *     Request properties.
	 *
	 *     @type string       $method       HTTP method (default `'GET'`).
	 *     @type string       $path         Request path starting with `/` (default `'/'`).
	 *     @type string       $query_string Raw query string without leading `?` (default `''`).
	 *     @type string       $accept       `Accept` header value (default `''`).
	 *     @type list<string> $cookies      Cookie names present on the request (default `array()`).
	 *     @type bool         $is_logged_in Whether a WordPress user is signed in.
	 *     @type bool         $is_admin     Whether the request targets wp-admin.
	 *     @type bool         $doing_ajax   Whether the request is admin-ajax.
	 *     @type bool         $doing_cron   Whether the request is WP-Cron.
	 *     @type bool         $is_rest      Whether `REST_REQUEST` is active.
	 *     @type bool         $is_cli       Whether `WP_CLI` is active.
	 *     @type bool         $is_404       Whether the main query is a 404.
	 *     @type bool         $is_search    Whether the main query is a search.
	 *     @type bool         $is_preview   Whether the main query is a post preview.
	 *     @type bool         $is_feed      Whether the main query is a feed.
	 *     @type bool         $is_robots    Whether the request is robots.txt.
	 *     @type int|bool|null $status_code HTTP status code (`200`, `false`, or `null` allowed for public).
	 * }
	 * @return array{policy: string, reason: string}
	 */
	public static function decide( array $context ): array {
		$method       = strtoupper( trim( is_string( $context['method'] ?? null ) ? $context['method'] : 'GET' ) );
		$raw_path     = is_string( $context['path'] ?? null ) ? $context['path'] : '/';
		$path         = '/' . ltrim( $raw_path, '/' );
		$query_string = is_string( $context['query_string'] ?? null ) ? ltrim( $context['query_string'], '?' ) : '';
		$accept       = is_string( $context['accept'] ?? null ) ? $context['accept'] : '';
		$cookies      = is_array( $context['cookies'] ?? null ) ? $context['cookies'] : array();
		$is_logged_in = (bool) ( $context['is_logged_in'] ?? false );
		$is_admin     = (bool) ( $context['is_admin'] ?? false );
		$doing_ajax   = (bool) ( $context['doing_ajax'] ?? false );
		$doing_cron   = (bool) ( $context['doing_cron'] ?? false );
		$is_rest      = (bool) ( $context['is_rest'] ?? false );
		$is_cli       = (bool) ( $context['is_cli'] ?? false );
		$is_404       = (bool) ( $context['is_404'] ?? false );
		$is_search    = (bool) ( $context['is_search'] ?? false );
		$is_preview   = (bool) ( $context['is_preview'] ?? false );
		$is_feed      = (bool) ( $context['is_feed'] ?? false );
		$is_robots    = (bool) ( $context['is_robots'] ?? false );
		$status_code  = $context['status_code'] ?? 200;

		if ( $is_admin || $doing_ajax || $doing_cron || $is_rest || $is_cli ) {
			return array(
				'policy' => self::POLICY_PASSTHROUGH,
				'reason' => 'non-frontend',
			);
		}

		if ( self::is_system_path( $path ) ) {
			return array(
				'policy' => self::POLICY_PASSTHROUGH,
				'reason' => 'system-path',
			);
		}

		if ( self::is_machine_file_path( $path ) ) {
			return array(
				'policy' => self::POLICY_PASSTHROUGH,
				'reason' => 'machine-file',
			);
		}

		if ( ! in_array( $method, array( 'GET', 'HEAD' ), true ) ) {
			return array(
				'policy' => self::POLICY_PRIVATE,
				'reason' => 'non-get-method',
			);
		}

		if ( $is_logged_in ) {
			return array(
				'policy' => self::POLICY_PRIVATE,
				'reason' => 'logged-in',
			);
		}

		if ( self::has_session_cookie( $cookies ) ) {
			return array(
				'policy' => self::POLICY_PRIVATE,
				'reason' => 'session-cookie',
			);
		}

		if ( self::is_thank_you_path( $path ) ) {
			return array(
				'policy' => self::POLICY_PRIVATE,
				'reason' => 'thank-you',
			);
		}

		if ( $is_preview ) {
			return array(
				'policy' => self::POLICY_PRIVATE,
				'reason' => 'preview',
			);
		}

		if ( self::has_debug_query_param( $query_string ) ) {
			return array(
				'policy' => self::POLICY_PRIVATE,
				'reason' => 'dynamic-query',
			);
		}

		if ( self::accepts_markdown( $accept ) ) {
			return array(
				'policy' => self::POLICY_PASSTHROUGH,
				'reason' => 'agent-markdown',
			);
		}

		if ( '' !== $query_string ) {
			return array(
				'policy' => self::POLICY_PASSTHROUGH,
				'reason' => 'query-string',
			);
		}

		if ( $is_404 || $is_search || $is_feed || $is_robots ) {
			return array(
				'policy' => self::POLICY_PASSTHROUGH,
				'reason' => 'non-cacheable-query',
			);
		}

		if ( is_int( $status_code ) && 200 !== $status_code ) {
			return array(
				'policy' => self::POLICY_PASSTHROUGH,
				'reason' => 'non-200-status',
			);
		}

		return array(
			'policy' => self::POLICY_PUBLIC,
			'reason' => 'anonymous-public-page',
		);
	}

	/**
	 * Checks whether the `Accept` header explicitly asks for `text/markdown`
	 * with positive quality factor at least as high as `text/html`.
	 *
	 * @param string $accept Raw `Accept` request header value.
	 * @return bool
	 */
	public static function accepts_markdown( string $accept ): bool {
		if ( '' === trim( $accept ) || false === stripos( $accept, 'text/markdown' ) ) {
			return false;
		}

		$markdown_q = null;
		$html_q     = null;

		foreach ( explode( ',', $accept ) as $part ) {
			$segments = array_map( 'trim', explode( ';', $part ) );
			$type     = strtolower( $segments[0] );
			if ( 'text/markdown' !== $type && 'text/html' !== $type ) {
				continue;
			}

			$quality = 1.0;
			$count   = count( $segments );
			for ( $i = 1; $i < $count; $i++ ) {
				if ( preg_match( '/^q\s*=\s*([0-9]+(?:\.[0-9]+)?)$/i', $segments[ $i ], $match ) ) {
					$quality = min( 1.0, max( 0.0, (float) $match[1] ) );
					break;
				}
			}

			if ( 'text/markdown' === $type ) {
				$markdown_q = null === $markdown_q ? $quality : max( $markdown_q, $quality );
			} else {
				$html_q = null === $html_q ? $quality : max( $html_q, $quality );
			}
		}

		return null !== $markdown_q && $markdown_q > 0.0 && ( null === $html_q || $markdown_q >= $html_q );
	}

	/**
	 * Collects the live WordPress and HTTP request context.
	 *
	 * @return array<string, mixed>
	 */
	private function collect_context(): array {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) && is_string( $_SERVER['REQUEST_METHOD'] )
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- read-only HTTP method comparison.
			? strtoupper( trim( (string) wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) )
			: 'GET';

		$request_uri = isset( $_SERVER['REQUEST_URI'] ) && is_string( $_SERVER['REQUEST_URI'] )
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- split on ?/# for read-only cache policy matching.
			? (string) wp_unslash( $_SERVER['REQUEST_URI'] )
			: '/';

		$hpos         = strpos( $request_uri, '#' );
		$clean_uri    = false === $hpos ? $request_uri : substr( $request_uri, 0, $hpos );
		$qpos         = strpos( $clean_uri, '?' );
		$parsed_path  = false === $qpos ? $clean_uri : substr( $clean_uri, 0, $qpos );
		$path         = '' !== $parsed_path ? $parsed_path : '/';
		$query_string = false === $qpos ? '' : substr( $clean_uri, $qpos + 1 );

		if ( '' === $query_string && isset( $_SERVER['QUERY_STRING'] ) && is_string( $_SERVER['QUERY_STRING'] ) ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- parsed with parse_str() for read-only cache key checks.
			$query_string = (string) wp_unslash( $_SERVER['QUERY_STRING'] );
		}

		$accept = isset( $_SERVER['HTTP_ACCEPT'] ) && is_string( $_SERVER['HTTP_ACCEPT'] )
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- parsed strictly for MIME media types.
			? (string) wp_unslash( $_SERVER['HTTP_ACCEPT'] )
			: '';

		$cookies = array_map( 'strval', array_keys( $_COOKIE ) );

		return array(
			'method'       => $method,
			'path'         => $path,
			'query_string' => $query_string,
			'accept'       => $accept,
			'cookies'      => $cookies,
			'is_logged_in' => function_exists( 'is_user_logged_in' ) && is_user_logged_in(),
			'is_admin'     => function_exists( 'is_admin' ) && is_admin(),
			'doing_ajax'   => function_exists( 'wp_doing_ajax' ) && wp_doing_ajax(),
			'doing_cron'   => function_exists( 'wp_doing_cron' ) && wp_doing_cron(),
			'is_rest'      => defined( 'REST_REQUEST' ) && REST_REQUEST,
			'is_cli'       => defined( 'WP_CLI' ) && WP_CLI,
			'is_404'       => function_exists( 'is_404' ) && is_404(),
			'is_search'    => function_exists( 'is_search' ) && is_search(),
			'is_preview'   => function_exists( 'is_preview' ) && is_preview(),
			'is_feed'      => function_exists( 'is_feed' ) && is_feed(),
			'is_robots'    => function_exists( 'is_robots' ) && is_robots(),
			'status_code'  => http_response_code(),
		);
	}

	/**
	 * Defines `DONOTCACHEPAGE` and signals LiteSpeed Cache not to cache this request.
	 *
	 * @param string $reason Short diagnostic reason.
	 */
	private function mark_nocache( string $reason ): void {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WordPress page-cache convention.
		}
		if ( ! $this->nocache_marked ) {
			$this->nocache_marked = true;
			do_action( 'litespeed_control_set_nocache', 'md-site:' . $reason ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WooCommerce.Commenting.CommentHooks.MissingHookComment -- LiteSpeed Cache public no-cache action.
		}
	}

	/**
	 * Whether any cookie name belongs to an authenticated, protected, or cart session.
	 *
	 * @param array<int|string, mixed> $cookies Cookie names on the request.
	 */
	private static function has_session_cookie( array $cookies ): bool {
		foreach ( $cookies as $cookie ) {
			if ( ! is_string( $cookie ) || '' === $cookie ) {
				continue;
			}
			foreach ( self::SESSION_COOKIE_PREFIXES as $prefix ) {
				if ( str_starts_with( $cookie, $prefix ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Whether the path belongs to a system endpoint managed outside public HTML caching.
	 *
	 * @param string $path Normalized request path.
	 */
	private static function is_system_path( string $path ): bool {
		return 1 === preg_match( '#^/(?:wp-admin|wp-login\.php|wp-json|chat|mcp|\.well-known)(?:/|$)#i', self::without_locale_prefix( $path ) );
	}

	/**
	 * Returns the same endpoint path in each language directory.
	 *
	 * @param string $path Request path without the query string.
	 */
	private static function without_locale_prefix( string $path ): string {
		return (string) preg_replace( '#^/(?:zh|es|pt-br|de|fr|ar|id|vi)(?=/)#i', '', $path );
	}

	/**
	 * Whether the path targets an XML or plain-text machine endpoint (e.g., `/llms.txt`,
	 * `/llms-full.txt`, `/sitemaps.xml`, or IndexNow key files).
	 *
	 * @param string $path Normalized request path.
	 */
	private static function is_machine_file_path( string $path ): bool {
		$trimmed = rtrim( $path, '/' );
		return '' !== $trimmed && 1 === preg_match( '/\.(?:xml|txt)$/i', $trimmed );
	}

	/**
	 * Whether the path is an inquiry thank-you page in any locale.
	 *
	 * @param string $path Normalized request path.
	 */
	private static function is_thank_you_path( string $path ): bool {
		return 1 === preg_match( '#/(?:inquiry/)?thank-you(?:/|$)#i', $path );
	}

	/**
	 * Whether the query string carries an explicit debug, cache-buster, preview, or inquiry flag.
	 *
	 * @param string $query_string Raw query string without leading `?`.
	 */
	private static function has_debug_query_param( string $query_string ): bool {
		if ( '' === $query_string ) {
			return false;
		}

		$params = array();
		parse_str( $query_string, $params );
		foreach ( self::DEBUG_QUERY_PARAMS as $name ) {
			if ( array_key_exists( $name, $params ) ) {
				return true;
			}
		}
		return false;
	}
}
