<?php
/**
 * Unit tests for Md\Mu\CrawlTelemetry.
 *
 * @package Md\Mu
 */

declare( strict_types = 1 );

namespace Md\Mu\Tests\Unit;

use Md\Mu\CrawlTelemetry;
use PHPUnit\Framework\TestCase;

/**
 * Verifies bot classification, 404/bot filtering, rotating JSONL persistence,
 * directory access protection, and log aggregation.
 *
 * @covers \Md\Mu\CrawlTelemetry
 */
final class CrawlTelemetryTest extends TestCase {

	/**
	 * Temporary wp-content directory per test.
	 *
	 * @var string
	 */
	private string $temp_dir = '';

	/**
	 * Creates an isolated temp directory before each test.
	 */
	protected function setUp(): void {
		parent::setUp();
		CrawlTelemetry::reset_state();
		$this->temp_dir = sys_get_temp_dir() . '/md-telemetry-test-' . bin2hex( random_bytes( 6 ) );
		mkdir( $this->temp_dir, 0755, true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir
	}

	/**
	 * Removes the temporary directory after each test.
	 */
	protected function tearDown(): void {
		CrawlTelemetry::reset_state();
		unset(
			$_SERVER['REQUEST_URI'],
			$_SERVER['REQUEST_METHOD'],
			$_SERVER['HTTP_USER_AGENT'],
			$_SERVER['HTTP_ACCEPT'],
			$_SERVER['HTTP_REFERER']
		);
		$sub = $this->temp_dir . '/' . CrawlTelemetry::DIRECTORY;
		if ( is_dir( $sub ) ) {
			foreach ( array( '.htaccess', 'index.html', CrawlTelemetry::FILE, CrawlTelemetry::PREVIOUS ) as $f ) {
				if ( is_file( $sub . '/' . $f ) ) {
					unlink( $sub . '/' . $f ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
				}
			}
			rmdir( $sub ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
		}
		if ( is_dir( $this->temp_dir ) ) {
			rmdir( $this->temp_dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
		}
		parent::tearDown();
	}

	/**
	 * Registers status_header and shutdown hooks at load time.
	 */
	public function test_registers_status_and_shutdown_hooks(): void {
		$hooks = $GLOBALS['md_mu_test_hooks'] ?? array();
		self::assertContains(
			array( array( CrawlTelemetry::class, 'capture_status_header' ), 999, 2 ),
			$hooks['status_header'] ?? array()
		);
		self::assertContains(
			array( array( CrawlTelemetry::class, 'on_shutdown' ), 999, 1 ),
			$hooks['shutdown'] ?? array()
		);
	}

	/**
	 * Recognizes search and AI crawlers while ignoring ordinary browsers.
	 */
	public function test_classifies_search_and_ai_bots_accurately(): void {
		self::assertSame( 'Googlebot', CrawlTelemetry::classify_bot( 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)' ) );
		self::assertSame( 'Google-InspectionTool', CrawlTelemetry::classify_bot( 'Mozilla/5.0 (compatible; Google-InspectionTool/1.0;)' ) );
		self::assertSame( 'Bingbot', CrawlTelemetry::classify_bot( 'Mozilla/5.0 (compatible; bingbot/2.0; +http://www.bing.com/bingbot.htm)' ) );
		self::assertSame( 'OAI-SearchBot', CrawlTelemetry::classify_bot( 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko); compatible; OAI-SearchBot/1.0; +https://openai.com/searchbot' ) );
		self::assertSame( 'ChatGPT-User', CrawlTelemetry::classify_bot( 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko); compatible; ChatGPT-User/1.0' ) );
		self::assertSame( 'ClaudeBot', CrawlTelemetry::classify_bot( 'Mozilla/5.0 (compatible; ClaudeBot/1.0; +claudebot@anthropic.com)' ) );
		self::assertSame( 'PerplexityBot', CrawlTelemetry::classify_bot( 'Mozilla/5.0 (compatible; PerplexityBot/1.0; +https://perplexity.ai/perplexitybot)' ) );
		self::assertSame( 'AhrefsBot', CrawlTelemetry::classify_bot( 'Mozilla/5.0 (compatible; AhrefsBot/7.0; +http://ahrefs.com/robot/)' ) );
		self::assertSame( 'YandexBot', CrawlTelemetry::classify_bot( 'Mozilla/5.0 (compatible; YandexBot/3.0; +http://yandex.com/bots)' ) );

		self::assertSame( '', CrawlTelemetry::classify_bot( 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/131.0.0.0 Safari/537.36' ) );
		self::assertSame( '', CrawlTelemetry::classify_bot( '' ) );
	}

	/**
	 * Skips ordinary human 200/301 requests and records bot hits, human 404s, and bot 404s.
	 */
	public function test_build_event_filters_noise_and_flags_markdown_accept(): void {
		self::assertNull(
			CrawlTelemetry::build_event(
				'GET',
				'/patterns/',
				'Mozilla/5.0 Chrome/131.0',
				'text/html',
				'',
				200
			)
		);

		$human_404 = CrawlTelemetry::build_event(
			'GET',
			'/missing-old-page',
			'Mozilla/5.0 Chrome/131.0',
			'text/html',
			'https://example.com/ref',
			404
		);
		self::assertNotNull( $human_404 );
		self::assertSame( '404', $human_404['kind'] );
		self::assertSame( '', $human_404['bot'] );
		self::assertSame( 404, $human_404['status'] );
		self::assertFalse( $human_404['accept_md'] );

		$bot_md = CrawlTelemetry::build_event(
			'GET',
			'/laser-cut-panels/',
			'OAI-SearchBot/1.0',
			'text/markdown, text/html;q=0.8',
			'',
			200
		);
		self::assertNotNull( $bot_md );
		self::assertSame( 'bot', $bot_md['kind'] );
		self::assertSame( 'OAI-SearchBot', $bot_md['bot'] );
		self::assertTrue( $bot_md['accept_md'] );

		$bot_404 = CrawlTelemetry::build_event(
			'GET',
			'/gone-url',
			'Googlebot/2.1',
			'*/*',
			'',
			404
		);
		self::assertNotNull( $bot_404 );
		self::assertSame( 'bot_404', $bot_404['kind'] );
	}

	/**
	 * Protects directory with .htaccess, rotates at max_bytes, and summarizes across rotated + active files.
	 */
	public function test_append_rotates_protects_and_summarizes(): void {
		$e1 = CrawlTelemetry::build_event( 'GET', '/llms.txt', 'ClaudeBot/1.0', 'text/plain', '', 200 );
		$e2 = CrawlTelemetry::build_event( 'GET', '/broken-slug/', 'Mozilla/5.0', 'text/html', '', 404 );
		$e3 = CrawlTelemetry::build_event( 'GET', '/patterns/', 'Googlebot/2.1', 'text/markdown', '', 200 );

		self::assertNotNull( $e1 );
		self::assertNotNull( $e2 );
		self::assertNotNull( $e3 );

		// Force rotation after the second write using a tiny 180-byte threshold.
		self::assertTrue( CrawlTelemetry::append( $this->temp_dir, $e1, 180 ) );
		self::assertTrue( CrawlTelemetry::append( $this->temp_dir, $e2, 180 ) );
		self::assertTrue( CrawlTelemetry::append( $this->temp_dir, $e3, 180 ) );

		$dir = $this->temp_dir . '/' . CrawlTelemetry::DIRECTORY;
		self::assertFileExists( $dir . '/.htaccess' );
		self::assertFileExists( $dir . '/index.html' );
		self::assertFileExists( $dir . '/' . CrawlTelemetry::PREVIOUS );
		self::assertFileExists( $dir . '/' . CrawlTelemetry::FILE );

		$summary = CrawlTelemetry::summarize( $this->temp_dir, 10 );
		self::assertSame( 3, $summary['total_events'] );
		self::assertSame( 1, $summary['markdown_bot_hits'] );
		self::assertSame( 1, $summary['bot_counts']['ClaudeBot'] ?? 0 );
		self::assertSame( 1, $summary['bot_counts']['Googlebot'] ?? 0 );
		self::assertSame( array( '/broken-slug/' => 1 ), $summary['top_404_uris'] );
		self::assertCount( 3, $summary['recent_events'] );
	}
}
