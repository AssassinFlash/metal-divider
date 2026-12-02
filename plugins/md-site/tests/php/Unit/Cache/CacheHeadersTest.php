<?php
/**
 * Tests for the edge-cache response header guard.
 *
 * @package MetalDivider\Site
 */

declare( strict_types = 1 );

namespace MetalDivider\Site\Tests\Unit\Cache;

use MetalDivider\Site\Cache\CacheHeaders;
use MetalDivider\Site\Tests\TestCase;
use WP_Mock;

/**
 * Covers hook registration, positive/negative policy decisions, Accept: text/markdown
 * negotiation awareness, LiteSpeed no-cache signaling, and header emission.
 *
 * @covers \MetalDivider\Site\Cache\CacheHeaders
 */
final class CacheHeadersTest extends TestCase {

	/**
	 * Saved `$_SERVER` state restored after each test.
	 *
	 * @var array<string, mixed>
	 */
	private array $saved_server = array();

	/**
	 * Saved `$_COOKIE` state restored after each test.
	 *
	 * @var array<string, mixed>
	 */
	private array $saved_cookie = array();

	/**
	 * Snapshots request superglobals before each case.
	 */
	public function setUp(): void {
		parent::setUp();
		$this->saved_server = $_SERVER;
		$this->saved_cookie = $_COOKIE;
	}

	/**
	 * Restores request superglobals after each case.
	 */
	public function tearDown(): void {
		$_SERVER = $this->saved_server;
		$_COOKIE = $this->saved_cookie;
		parent::tearDown();
	}

	/**
	 * Hooks early no-cache marking (priority 5) and late header emission (priority 100).
	 */
	public function test_register_attaches_early_nocache_and_late_emit_on_template_redirect(): void {
		$guard = new CacheHeaders();

		WP_Mock::expectActionAdded( 'template_redirect', array( $guard, 'apply_nocache_markers' ), 5 );
		WP_Mock::expectActionAdded( 'template_redirect', array( $guard, 'emit' ), 100 );
		WP_Mock::expectFilterAdded( 'rest_send_nocache_headers', array( $guard, 'rest_search_nocache' ), 20 );

		$guard->register();

		$this->assertConditionsMet();
	}

	/**
	 * WordPress applies the private response policy to the live search URL in every language.
	 */
	public function test_anonymous_localized_rest_search_enables_wordpress_nocache_headers(): void {
		WP_Mock::passthruFunction( 'wp_unslash' );
		WP_Mock::expectAction( 'litespeed_control_set_nocache', 'md-site:rest-search' );
		$guard = new CacheHeaders();
		foreach ( array( '', '/de', '/ar', '/zh', '/es', '/pt-br', '/fr', '/id', '/vi' ) as $prefix ) {
			$_SERVER['REQUEST_URI'] = $prefix . '/wp-json/wp/v2/search?search=Agave';
			$this->assertTrue( $guard->rest_search_nocache( false ), $prefix );
		}
		$_SERVER['REQUEST_URI'] = '/de/wp-json/wp/v2/posts';
		$this->assertFalse( $guard->rest_search_nocache( false ) );
		$this->assertTrue( $guard->rest_search_nocache( true ) );
	}

	/**
	 * Clean anonymous GET and HEAD HTML pages receive public edge-cache headers
	 * and have `Expires` stripped.
	 *
	 * @dataProvider public_request_provider
	 *
	 * @param array<string, mixed> $overrides Context fields overriding the clean default.
	 */
	public function test_clean_anonymous_public_requests_emit_edge_cache_headers( array $overrides ): void {
		$sent    = array();
		$removed = array();
		$guard   = new CacheHeaders(
			static function ( string $header, bool $replace ) use ( &$sent ): void {
				$sent[] = array( $header, $replace );
			},
			static function ( string $name ) use ( &$removed ): void {
				$removed[] = $name;
			},
			static fn(): bool => false,
		);

		$decision = $guard->emit_for_context( array_merge( $this->base_context(), $overrides ) );

		$this->assertSame( CacheHeaders::POLICY_PUBLIC, $decision['policy'] );
		$this->assertSame( array( 'Expires' ), $removed );
		$this->assertSame(
			array(
				array( 'Cache-Control: ' . CacheHeaders::PUBLIC_CACHE_CONTROL, true ),
				array( 'Vary: ' . CacheHeaders::PUBLIC_VARY, true ),
			),
			$sent
		);
	}

	/**
	 * Shapes that qualify for edge caching.
	 *
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function public_request_provider(): array {
		return array(
			'homepage GET'            => array( array( 'path' => '/' ) ),
			'patterns catalogue GET'  => array( array( 'path' => '/patterns/' ) ),
			'localized pattern PDP'   => array( array( 'path' => '/de/pattern/agave/' ) ),
			'HEAD request'            => array(
				array(
					'method' => 'HEAD',
					'path'   => '/patterns/',
				),
			),
			'browser Accept header'   => array(
				array( 'accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8' ),
			),
			'lower-q markdown Accept' => array(
				array( 'accept' => 'text/html;q=1.0, text/markdown;q=0.5' ),
			),
			'zero-q markdown Accept'  => array(
				array( 'accept' => 'text/markdown;q=0, text/html' ),
			),
			'unset status code false' => array( array( 'status_code' => false ) ),
			'unset status code null'  => array( array( 'status_code' => null ) ),
			'non-session cookies ok'  => array(
				array( 'cookies' => array( 'wp-wpml_current_language', '_ga' ) ),
			),
		);
	}

	/**
	 * Explicitly private or dynamic requests receive `private, no-store` headers
	 * and trigger LiteSpeed's `litespeed_control_set_nocache` action.
	 *
	 * @dataProvider private_request_provider
	 *
	 * @param array<string, mixed> $overrides       Context overrides.
	 * @param string               $expected_reason Expected reason code.
	 */
	public function test_private_requests_emit_nocache_headers_and_litespeed_signal(
		array $overrides,
		string $expected_reason,
	): void {
		$sent    = array();
		$removed = array();
		$guard   = new CacheHeaders(
			static function ( string $header, bool $replace ) use ( &$sent ): void {
				$sent[] = array( $header, $replace );
			},
			static function ( string $name ) use ( &$removed ): void {
				$removed[] = $name;
			},
			static fn(): bool => false,
		);

		WP_Mock::expectAction( 'litespeed_control_set_nocache', 'md-site:' . $expected_reason );

		$decision = $guard->emit_for_context( array_merge( $this->base_context(), $overrides ) );

		$this->assertSame( CacheHeaders::POLICY_PRIVATE, $decision['policy'] );
		$this->assertSame( $expected_reason, $decision['reason'] );
		$this->assertSame( true, constant( 'DONOTCACHEPAGE' ) );
		$this->assertSame( array(), $removed );
		$this->assertSame(
			array(
				array( 'Cache-Control: ' . CacheHeaders::PRIVATE_CACHE_CONTROL, true ),
			),
			$sent
		);
		$this->assertConditionsMet();
	}

	/**
	 * Shapes that must emit `private, no-store` and no-cache markers.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public static function private_request_provider(): array {
		return array(
			'POST submission'         => array(
				array(
					'method' => 'POST',
					'path'   => '/inquiry/',
				),
				'non-get-method',
			),
			'PUT request'             => array( array( 'method' => 'PUT' ), 'non-get-method' ),
			'logged-in user'          => array( array( 'is_logged_in' => true ), 'logged-in' ),
			'wp logged-in cookie'     => array(
				array( 'cookies' => array( 'wordpress_logged_in_deadbeef' ) ),
				'session-cookie',
			),
			'wp sec cookie'           => array(
				array( 'cookies' => array( 'wordpress_sec_deadbeef' ) ),
				'session-cookie',
			),
			'wp postpass cookie'      => array(
				array( 'cookies' => array( 'wp-postpass_abc123' ) ),
				'session-cookie',
			),
			'comment author cookie'   => array(
				array( 'cookies' => array( 'comment_author_hash' ) ),
				'session-cookie',
			),
			'wc items in cart cookie' => array(
				array( 'cookies' => array( 'woocommerce_items_in_cart' ) ),
				'session-cookie',
			),
			'wc session cookie'       => array(
				array( 'cookies' => array( 'wp_woocommerce_session_1234' ) ),
				'session-cookie',
			),
			'en thank-you page'       => array( array( 'path' => '/inquiry/thank-you/' ), 'thank-you' ),
			'de thank-you page'       => array( array( 'path' => '/de/inquiry/thank-you/' ), 'thank-you' ),
			'zh thank-you no slash'   => array( array( 'path' => '/zh/inquiry/thank-you' ), 'thank-you' ),
			'ar bare thank-you'       => array( array( 'path' => '/ar/thank-you/' ), 'thank-you' ),
			'post preview flag'       => array( array( 'is_preview' => true ), 'preview' ),
			'mdaudit debug query'     => array( array( 'query_string' => 'mdaudit=1' ), 'dynamic-query' ),
			'cache buster query'      => array( array( 'query_string' => 'cb=1700000' ), 'dynamic-query' ),
			'preview query flag'      => array( array( 'query_string' => 'preview=true' ), 'dynamic-query' ),
			'preview_id query'        => array( array( 'query_string' => 'preview_id=42' ), 'dynamic-query' ),
			'md_inquiry query'        => array( array( 'query_string' => 'md_inquiry=sent' ), 'dynamic-query' ),
		);
	}

	/**
	 * Non-frontend, machine-endpoint, parameterized, non-200, and markdown requests
	 * pass through without receiving public edge-cache headers.
	 *
	 * @dataProvider passthrough_request_provider
	 *
	 * @param array<string, mixed> $overrides       Context overrides.
	 * @param string               $expected_reason Expected reason code.
	 */
	public function test_excluded_requests_pass_through_without_public_cache_headers(
		array $overrides,
		string $expected_reason,
	): void {
		$sent    = array();
		$removed = array();
		$guard   = new CacheHeaders(
			static function ( string $header, bool $replace ) use ( &$sent ): void {
				$sent[] = array( $header, $replace );
			},
			static function ( string $name ) use ( &$removed ): void {
				$removed[] = $name;
			},
			static fn(): bool => false,
		);

		$decision = $guard->emit_for_context( array_merge( $this->base_context(), $overrides ) );

		$this->assertSame( CacheHeaders::POLICY_PASSTHROUGH, $decision['policy'] );
		$this->assertSame( $expected_reason, $decision['reason'] );
		$this->assertSame( array(), $sent );
		$this->assertSame( array(), $removed );
	}

	/**
	 * Shapes that must never receive `public, s-maxage=3600` headers.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public static function passthrough_request_provider(): array {
		return array(
			'is_admin'                  => array( array( 'is_admin' => true ), 'non-frontend' ),
			'doing_ajax'                => array( array( 'doing_ajax' => true ), 'non-frontend' ),
			'doing_cron'                => array( array( 'doing_cron' => true ), 'non-frontend' ),
			'REST_REQUEST'              => array( array( 'is_rest' => true ), 'non-frontend' ),
			'WP_CLI'                    => array( array( 'is_cli' => true ), 'non-frontend' ),
			'wp-admin path'             => array( array( 'path' => '/wp-admin/options.php' ), 'system-path' ),
			'wp-login path'             => array( array( 'path' => '/wp-login.php' ), 'system-path' ),
			'wp-json path'              => array( array( 'path' => '/wp-json/md/v1/chat' ), 'system-path' ),
			'localized wp-json path'    => array( array( 'path' => '/de/wp-json/wp/v2/posts' ), 'system-path' ),
			'chat path'                 => array( array( 'path' => '/chat/' ), 'system-path' ),
			'llms.txt'                  => array( array( 'path' => '/llms.txt' ), 'machine-file' ),
			'llms-full.txt'             => array( array( 'path' => '/llms-full.txt' ), 'machine-file' ),
			'sitemaps.xml'              => array( array( 'path' => '/sitemaps.xml' ), 'machine-file' ),
			'any xml sitemap'           => array( array( 'path' => '/product-sitemap1.xml' ), 'machine-file' ),
			'indexnow txt key'          => array( array( 'path' => '/0123456789abcdef0123456789abcdef.txt' ), 'machine-file' ),
			'Accept text/markdown'      => array( array( 'accept' => 'text/markdown' ), 'agent-markdown' ),
			'Accept markdown preferred' => array(
				array( 'accept' => 'text/markdown, text/html;q=0.8' ),
				'agent-markdown',
			),
			'Accept markdown equal q'   => array(
				array( 'accept' => 'text/html;q=1.0, text/markdown;q=1.0' ),
				'agent-markdown',
			),
			'pattern_search query'      => array( array( 'query_string' => 'pattern_search=lattice' ), 'query-string' ),
			'sort_by query'             => array( array( 'query_string' => 'sort_by=name' ), 'query-string' ),
			'search query param'        => array( array( 'query_string' => 's=bamboo' ), 'query-string' ),
			'404 page'                  => array( array( 'is_404' => true ), 'non-cacheable-query' ),
			'search page'               => array( array( 'is_search' => true ), 'non-cacheable-query' ),
			'feed page'                 => array( array( 'is_feed' => true ), 'non-cacheable-query' ),
			'robots query'              => array( array( 'is_robots' => true ), 'non-cacheable-query' ),
			'301 redirect status'       => array( array( 'status_code' => 301 ), 'non-200-status' ),
			'404 status code'           => array( array( 'status_code' => 404 ), 'non-200-status' ),
			'500 status code'           => array( array( 'status_code' => 500 ), 'non-200-status' ),
		);
	}

	/**
	 * Running early no-cache marking followed by late emit triggers LiteSpeed's
	 * no-cache action once and still sends the private header on emit.
	 */
	public function test_apply_nocache_markers_and_emit_deduplicate_litespeed_action(): void {
		$sent  = array();
		$guard = new CacheHeaders(
			static function ( string $header, bool $replace ) use ( &$sent ): void {
				$sent[] = array( $header, $replace );
			},
			static function (): void {},
			static fn(): bool => false,
		);

		WP_Mock::expectAction( 'litespeed_control_set_nocache', 'md-site:thank-you' );

		$context = array_merge( $this->base_context(), array( 'path' => '/inquiry/thank-you/' ) );
		$guard->apply_nocache_markers_for_context( $context );
		$this->assertSame( array(), $sent, 'early marker does not send headers yet' );

		$guard->emit_for_context( $context );
		$this->assertSame(
			array( array( 'Cache-Control: ' . CacheHeaders::PRIVATE_CACHE_CONTROL, true ) ),
			$sent
		);
		$this->assertConditionsMet();
	}

	/**
	 * When headers have already been sent, no header writes or removals are attempted.
	 */
	public function test_emit_skips_header_writes_when_headers_already_sent(): void {
		$sent    = array();
		$removed = array();
		$guard   = new CacheHeaders(
			static function ( string $header, bool $replace ) use ( &$sent ): void {
				$sent[] = array( $header, $replace );
			},
			static function ( string $name ) use ( &$removed ): void {
				$removed[] = $name;
			},
			static fn(): bool => true,
		);

		$guard->emit_for_context( $this->base_context() );

		$this->assertSame( array(), $sent );
		$this->assertSame( array(), $removed );
	}

	/**
	 * End-to-end `emit()` reads the live superglobals and WordPress conditionals.
	 */
	public function test_emit_reads_live_request_state_and_emits_public_headers(): void {
		$_SERVER['REQUEST_METHOD'] = 'GET';
		$_SERVER['REQUEST_URI']    = '/patterns/';
		$_SERVER['QUERY_STRING']   = '';
		$_SERVER['HTTP_ACCEPT']    = 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8';
		$_COOKIE                   = array();

		WP_Mock::passthruFunction( 'wp_unslash' );
		WP_Mock::userFunction( 'is_user_logged_in' )->andReturn( false );
		WP_Mock::userFunction( 'is_admin' )->andReturn( false );
		WP_Mock::userFunction( 'wp_doing_ajax' )->andReturn( false );
		WP_Mock::userFunction( 'wp_doing_cron' )->andReturn( false );
		WP_Mock::userFunction( 'is_404' )->andReturn( false );
		WP_Mock::userFunction( 'is_search' )->andReturn( false );
		WP_Mock::userFunction( 'is_preview' )->andReturn( false );
		WP_Mock::userFunction( 'is_feed' )->andReturn( false );
		WP_Mock::userFunction( 'is_robots' )->andReturn( false );

		$sent    = array();
		$removed = array();
		$guard   = new CacheHeaders(
			static function ( string $header, bool $replace ) use ( &$sent ): void {
				$sent[] = array( $header, $replace );
			},
			static function ( string $name ) use ( &$removed ): void {
				$removed[] = $name;
			},
			static fn(): bool => false,
		);

		$guard->emit();

		$this->assertSame( array( 'Expires' ), $removed );
		$this->assertSame(
			array(
				array( 'Cache-Control: ' . CacheHeaders::PUBLIC_CACHE_CONTROL, true ),
				array( 'Vary: ' . CacheHeaders::PUBLIC_VARY, true ),
			),
			$sent
		);
	}

	/**
	 * Static media .htaccess block sets 1-year immutable caching and Accept-Ranges: bytes
	 * for .mp4, .webm, .webp, and .jpg/.jpeg assets and applies idempotently before WordPress.
	 */
	public function test_static_media_htaccess_block_is_idempotent_and_detects_drift(): void {
		$sample = "# BEGIN LSCACHE\n# END LSCACHE\n# BEGIN WordPress\nRewriteEngine On\n# END WordPress\n";

		$applied = CacheHeaders::apply_static_media_htaccess_block( $sample );
		$this->assertStringContainsString( CacheHeaders::STATIC_MEDIA_HTACCESS_BEGIN, $applied );
		$this->assertStringContainsString( 'ExpiresByType video/mp4 "access plus 1 year"', $applied );
		$this->assertStringContainsString( 'Header set Cache-Control "public, max-age=31536000, immutable"', $applied );
		$this->assertStringContainsString( 'Header set Accept-Ranges "bytes"', $applied );
		$this->assertLessThan(
			strpos( $applied, '# BEGIN WordPress' ),
			strpos( $applied, CacheHeaders::STATIC_MEDIA_HTACCESS_BEGIN )
		);
		$this->assertSame( $applied, CacheHeaders::apply_static_media_htaccess_block( $applied ) );

		$tmp_dir = sys_get_temp_dir() . '/md-media-cache-test-' . bin2hex( random_bytes( 4 ) );
		mkdir( $tmp_dir, 0755, true );
		$htaccess = $tmp_dir . '/.htaccess';
		file_put_contents( $htaccess, $sample );

		try {
			$this->assertNotEmpty( CacheHeaders::static_media_cache_drift( $tmp_dir ) );
			$written = CacheHeaders::ensure_static_media_cache( $tmp_dir );
			$this->assertSame( 'written', $written['status'] );
			$this->assertSame( '', $written['error'] );
			$this->assertSame( array(), CacheHeaders::static_media_cache_drift( $tmp_dir ) );

			$second = CacheHeaders::ensure_static_media_cache( $tmp_dir );
			$this->assertSame( 'unchanged', $second['status'] );
		} finally {
			if ( is_file( $htaccess ) ) {
				unlink( $htaccess );
			}
			if ( is_dir( $tmp_dir ) ) {
				rmdir( $tmp_dir );
			}
		}
	}

	/**
	 * Builds a clean anonymous public GET request context.
	 *
	 * @return array<string, mixed>
	 */
	private function base_context(): array {
		return array(
			'method'       => 'GET',
			'path'         => '/patterns/',
			'query_string' => '',
			'accept'       => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
			'cookies'      => array(),
			'is_logged_in' => false,
			'is_admin'     => false,
			'doing_ajax'   => false,
			'doing_cron'   => false,
			'is_rest'      => false,
			'is_cli'       => false,
			'is_404'       => false,
			'is_search'    => false,
			'is_preview'   => false,
			'is_feed'      => false,
			'is_robots'    => false,
			'status_code'  => 200,
		);
	}
}
