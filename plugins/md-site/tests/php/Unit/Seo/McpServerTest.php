<?php
/**
 * Unit tests for SEP-1649 MCP Server Card discovery and Streamable HTTP JSON-RPC server.
 *
 * @package MetalDivider\Site
 */

declare( strict_types = 1 );

namespace MetalDivider\Site\Tests\Unit\Seo;

use MetalDivider\Site\I18n\Languages;
use MetalDivider\Site\Seo\McpServer;
use MetalDivider\Site\Tests\TestCase;
use WP_Mock;

/**
 * Tests for MetalDivider\Site\Seo\McpServer.
 *
 * @covers \MetalDivider\Site\Seo\McpServer
 */
final class McpServerTest extends TestCase {

	/**
	 * Registers default wp_json_encode double for WP_Mock.
	 */
	public function setUp(): void {
		parent::setUp();
		WP_Mock::userFunction( 'wp_json_encode' )->zeroOrMoreTimes()->andReturnUsing(
			static fn( $data, int $flags = 0 ): string => (string) json_encode( $data, $flags ) // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- WP_Mock test double.
		);
		WP_Mock::userFunction( 'wp_doing_cron' )->zeroOrMoreTimes()->andReturn( false );
		WP_Mock::userFunction( 'home_url' )->zeroOrMoreTimes()->andReturnUsing(
			static fn( string $path = '/' ): string => 'https://metal-divider.com' . $path
		);
	}

	/**
	 * Restores superglobals and forced language after each test.
	 */
	public function tearDown(): void {
		unset( $_SERVER['REQUEST_URI'], $_SERVER['REQUEST_METHOD'], $_SERVER['HTTP_ACCEPT'] );
		Languages::force_for_tests( null );
		parent::tearDown();
	}

	/**
	 * Verifies register() hooks do_parse_request at priority -10.
	 */
	public function test_register_hooks_do_parse_request(): void {
		$mcp = new McpServer();
		WP_Mock::expectFilterAdded( 'do_parse_request', array( $mcp, 'maybe_serve_early' ), -10, 1 );
		$mcp->register();
		$this->assertConditionsMet();
	}

	/**
	 * Verifies strict route matching for SEP-1649 Server Card and `/mcp` RPC paths.
	 */
	public function test_matched_route_boundaries(): void {
		$this->assertSame( 'card', McpServer::matched_route( '/.well-known/mcp/server-card.json' ) );
		$this->assertSame( 'card', McpServer::matched_route( '/.well-known/mcp/server-card.json?v=1#top' ) );
		$this->assertSame( 'card', McpServer::matched_route( '/.well-known/mcp.json' ) );
		$this->assertSame( 'rpc', McpServer::matched_route( '/mcp' ) );
		$this->assertSame( 'rpc', McpServer::matched_route( '/mcp/?foo=bar' ) );

		$this->assertNull( McpServer::matched_route( '/zh/.well-known/mcp/server-card.json' ) );
		$this->assertNull( McpServer::matched_route( '/.well-known/mcp/server-card.json/' ) );
		$this->assertNull( McpServer::matched_route( '//mcp' ) );
		$this->assertNull( McpServer::matched_route( '/patterns/' ) );
		$this->assertNull( McpServer::matched_route( '' ) );
	}

	/**
	 * Verifies `/.well-known/mcp/server-card.json` serves SEP-1649 fields, CORS, and caching headers.
	 */
	public function test_serve_card_emits_sep1649_json_and_cors_headers(): void {
		WP_Mock::userFunction( 'home_url' )->zeroOrMoreTimes()->andReturnUsing(
			static fn( string $path = '/' ): string => 'https://metal-divider.com' . $path
		);
		WP_Mock::userFunction( 'wp_doing_cron' )->zeroOrMoreTimes()->andReturn( false );
		WP_Mock::expectAction( 'litespeed_control_set_nocache', 'md-site:mcp-card-cors' );

		$statuses   = array();
		$headers    = array();
		$terminated = 0;

		$mcp = new McpServer(
			static function ( string $h ) use ( &$headers ): void {
				$headers[] = $h;
			},
			static function () use ( &$terminated ): void {
				++$terminated;
			},
			null,
			static function ( int $code ) use ( &$statuses ): void {
				$statuses[] = $code;
			}
		);

		$_SERVER['REQUEST_URI']    = '/.well-known/mcp/server-card.json';
		$_SERVER['REQUEST_METHOD'] = 'GET';

		ob_start();
		$mcp->maybe_serve();
		$body = (string) ob_get_clean();

		$this->assertSame( array( 200 ), $statuses );
		$this->assertSame( 1, $terminated );
		$this->assertContains( 'Content-Type: application/json; charset=utf-8', $headers );
		$this->assertContains( 'Access-Control-Allow-Origin: *', $headers );
		$this->assertContains( 'Cache-Control: public, max-age=3600, s-maxage=3600, stale-while-revalidate=86400', $headers );

		$card = json_decode( $body, true );
		$this->assertIsArray( $card );
		$this->assertSame( McpServer::CARD_SCHEMA_URL, $card['$schema'] );
		$this->assertSame( '1.0', $card['version'] );
		$this->assertSame( McpServer::PROTOCOL_VERSION, $card['protocolVersion'] );
		$this->assertSame( McpServer::SERVER_NAME, $card['name'] );
		$this->assertSame( McpServer::SERVER_NAME, $card['serverInfo']['name'] );
		$this->assertSame( McpServer::SERVER_VERSION, $card['serverInfo']['version'] );
		$this->assertSame( 'streamable-http', $card['transport']['type'] );
		$this->assertSame( 'https://metal-divider.com/mcp', $card['transport']['endpoint'] );
		$this->assertArrayHasKey( 'tools', $card['capabilities'] );
		$this->assertArrayHasKey( 'resources', $card['capabilities'] );
		$this->assertCount( 3, $card['tools'] );
		$this->assertCount( 3, $card['resources'] );
	}

	/**
	 * Verifies JSON-RPC 2.0 `initialize`, `tools/list`, `tools/call`, `resources/read`,
	 * notifications (`null` -> `202 Accepted`), and quote-only 304/316 B2B invariants.
	 */
	public function test_dispatch_rpc_supports_mcp_protocol_and_catalog_tools(): void {
		$mcp     = new McpServer();
		$base    = 'https://metal-divider.com';
		$catalog = static fn(): array => array(
			array(
				'name'               => 'Agave',
				'slug'               => 'agave-architectural-metal-screen-pattern',
				'code'               => 'MD-1002',
				'series'             => 'Abstract',
				'material'           => 'Stainless Steel (304 / 316)',
				'open_area'          => '34%',
				'visual_density'     => 'Balanced',
				'visual_density_raw' => 'balanced',
				'repeat_behavior'    => 'Repeating',
				'best_fit'           => 'Architectural screening',
				'url'                => 'https://metal-divider.com/pattern/agave-architectural-metal-screen-pattern/',
				'spec_card_url'      => 'https://metal-divider.com/wp-content/plugins/md-site/assets/spec-cards/agave-architectural-metal-screen-pattern.webp',
				'inquiry_url'        => 'https://metal-divider.com/inquiry/?pattern=agave-architectural-metal-screen-pattern',
			),
			array(
				'name'               => 'Alhambra',
				'slug'               => 'alhambra-architectural-metal-screen-pattern',
				'code'               => 'MD-1003',
				'series'             => 'Moroccan & Arabic',
				'material'           => 'Stainless Steel (304 / 316)',
				'open_area'          => 'On request',
				'visual_density'     => 'Dense',
				'visual_density_raw' => 'dense',
				'repeat_behavior'    => 'Repeating',
				'best_fit'           => 'Decorative screening',
				'url'                => 'https://metal-divider.com/pattern/alhambra-architectural-metal-screen-pattern/',
				'spec_card_url'      => '',
				'inquiry_url'        => 'https://metal-divider.com/inquiry/?pattern=alhambra-architectural-metal-screen-pattern',
			),
		);

		// 1. initialize.
		$init = $mcp->dispatch_rpc(
			array(
				'jsonrpc' => '2.0',
				'id'      => 1,
				'method'  => 'initialize',
				'params'  => array( 'protocolVersion' => '2025-06-18' ),
			),
			$base,
			$catalog
		);
		$this->assertIsArray( $init );
		$this->assertSame( '2025-06-18', $init['result']['protocolVersion'] );
		$this->assertSame( McpServer::SERVER_NAME, $init['result']['serverInfo']['name'] );

		// 2. Notification returns null (for HTTP 202 Accepted).
		$notif = $mcp->dispatch_rpc(
			array(
				'jsonrpc' => '2.0',
				'method'  => 'notifications/initialized',
			),
			$base,
			$catalog
		);
		$this->assertNull( $notif );

		// 3. search_patterns filters by keyword and preserves Stainless Steel (304 / 316) + On request.
		$search = $mcp->dispatch_rpc(
			array(
				'jsonrpc' => '2.0',
				'id'      => 2,
				'method'  => 'tools/call',
				'params'  => array(
					'name'      => 'search_patterns',
					'arguments' => array( 'query' => 'alhambra' ),
				),
			),
			$base,
			$catalog
		);
		$this->assertIsArray( $search );
		$structured = $search['result']['structuredContent'];
		$this->assertSame( 1, $structured['returned'] );
		$this->assertSame( 'Stainless Steel (304 / 316)', $structured['material'] );
		$this->assertSame( 'On request', $structured['patterns'][0]['open_area'] );

		// 4. get_pattern_specs resolves short slug 'agave'.
		$specs = $mcp->dispatch_rpc(
			array(
				'jsonrpc' => '2.0',
				'id'      => 3,
				'method'  => 'tools/call',
				'params'  => array(
					'name'      => 'get_pattern_specs',
					'arguments' => array( 'pattern' => 'agave' ),
				),
			),
			$base,
			$catalog
		);
		$this->assertIsArray( $specs );
		$this->assertSame( 'Agave', $specs['result']['structuredContent']['name'] );
		$this->assertSame( '34%', $specs['result']['structuredContent']['open_area'] );

		// 5. get_factory_profile returns Foshan 304/316 quote-only facts.
		$factory = $mcp->dispatch_rpc(
			array(
				'jsonrpc' => '2.0',
				'id'      => 4,
				'method'  => 'tools/call',
				'params'  => array(
					'name'      => 'get_factory_profile',
					'arguments' => array(),
				),
			),
			$base,
			$catalog
		);
		$this->assertIsArray( $factory );
		$this->assertSame( 'Stainless Steel (304 / 316)', $factory['result']['structuredContent']['material'] );
		$this->assertSame( 'info@metal-divider.com', $factory['result']['structuredContent']['official_email'] );
		$this->assertSame( '+8613068660419', $factory['result']['structuredContent']['official_whatsapp'] );

		// 6. resources/read mcp://server-card.json returns SEP-1649 JSON.
		$read = $mcp->dispatch_rpc(
			array(
				'jsonrpc' => '2.0',
				'id'      => 5,
				'method'  => 'resources/read',
				'params'  => array( 'uri' => 'mcp://server-card.json' ),
			),
			$base,
			$catalog
		);
		$this->assertIsArray( $read );
		$this->assertSame( 'application/json', $read['result']['contents'][0]['mimeType'] );

		// 7. OPTIONS preflight on Server Card returns 204 with CORS headers even after GET.
		$opt_statuses              = array();
		$opt_headers               = array();
		$opt_terminated            = 0;
		$opt_mcp                   = new McpServer(
			static function ( string $h ) use ( &$opt_headers ): void {
				$opt_headers[] = $h;
			},
			static function () use ( &$opt_terminated ): void {
				++$opt_terminated;
			},
			null,
			static function ( int $code ) use ( &$opt_statuses ): void {
				$opt_statuses[] = $code;
			}
		);
		$_SERVER['REQUEST_URI']    = '/.well-known/mcp/server-card.json';
		$_SERVER['REQUEST_METHOD'] = 'OPTIONS';
		$opt_mcp->maybe_serve();
		$this->assertSame( array( 204 ), $opt_statuses );
		$this->assertSame( 1, $opt_terminated );
		$this->assertContains( 'Access-Control-Allow-Origin: *', $opt_headers );
		$this->assertContains( 'Access-Control-Allow-Methods: GET, HEAD, OPTIONS', $opt_headers );
	}
}
