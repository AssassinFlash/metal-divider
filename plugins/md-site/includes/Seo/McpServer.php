<?php
/**
 * SEP-1649 MCP Server Card discovery and read-only Streamable HTTP MCP server.
 *
 * @package MetalDivider\Site\Seo
 */

declare( strict_types = 1 );

namespace MetalDivider\Site\Seo;

use MetalDivider\Site\I18n\Dictionary;
use MetalDivider\Site\I18n\Languages;

/**
 * Publishes the SEP-1649 Model Context Protocol Server Card at
 * `/.well-known/mcp/server-card.json` (and `/.well-known/mcp.json`) and serves
 * a stateless read-only Streamable HTTP JSON-RPC 2.0 MCP endpoint at `/mcp`
 * backed directly by WooCommerce's published English pattern catalog.
 *
 * Strictly enforces site-wide B2B invariants:
 * - Material is exclusively `Stainless Steel (304 / 316)`.
 * - Quote-only B2B model (zero retail prices, zero cart/checkout actions).
 * - Unsourced open-area values report `On request`, never `0%`.
 */
final class McpServer {

	/**
	 * Supported Model Context Protocol version.
	 */
	public const PROTOCOL_VERSION = '2025-06-18';

	/**
	 * Server Card schema URL defined by SEP-1649.
	 */
	public const CARD_SCHEMA_URL = 'https://static.modelcontextprotocol.io/schemas/mcp-server-card/v1.json';

	/**
	 * Programmatic MCP server identifier.
	 */
	public const SERVER_NAME = 'metal-divider-catalog';

	/**
	 * Semantic version of this MCP server surface.
	 */
	public const SERVER_VERSION = '1.0.0';

	/**
	 * Public edge Cache-Control TTL for the Server Card discovery document (1 hour).
	 */
	public const CARD_CACHE_TTL = 3600;

	/**
	 * Maximum HTTP request body size accepted on POST `/mcp` (64 KB).
	 */
	private const MAX_RPC_BODY_BYTES = 65536;

	/**
	 * Optional HTTP status emitter override for tests.
	 *
	 * @var (callable(int): void)|null
	 */
	private $status_sender;

	/**
	 * Optional HTTP header emitter override for tests.
	 *
	 * @var (callable(string): void)|null
	 */
	private $header_sender;

	/**
	 * Optional request body reader override for tests.
	 *
	 * @var (callable(): string)|null
	 */
	private $body_reader;

	/**
	 * Optional request terminator override for tests.
	 *
	 * @var (callable(): void)|null
	 */
	private $terminator;

	/**
	 * Constructs the MCP controller with optional I/O doubles for unit testing.
	 *
	 * @param (callable(string): void)|null $header_sender Optional HTTP header sender callback.
	 * @param (callable(): void)|null       $terminator    Optional termination callback replacing exit.
	 * @param (callable(): string)|null     $body_reader   Optional raw body reader callback.
	 * @param (callable(int): void)|null    $status_sender Optional HTTP status code callback.
	 */
	public function __construct(
		?callable $header_sender = null,
		?callable $terminator = null,
		?callable $body_reader = null,
		?callable $status_sender = null,
	) {
		$this->header_sender = $header_sender;
		$this->terminator    = $terminator;
		$this->body_reader   = $body_reader;
		$this->status_sender = $status_sender;
	}

	/**
	 * Hooks early request routing on `do_parse_request` ahead of WordPress rewrite dispatch.
	 */
	public function register(): void {
		\add_filter( 'do_parse_request', array( $this, 'maybe_serve_early' ), -10, 1 );
	}

	/**
	 * Intercepts `/.well-known/mcp/server-card.json`, `/.well-known/mcp.json`, and `/mcp`.
	 *
	 * @param mixed $do_parse Incoming `do_parse_request` flag.
	 * @return mixed Unchanged `$do_parse` when the request does not target an MCP route.
	 */
	public function maybe_serve_early( mixed $do_parse ): mixed {
		$this->maybe_serve();
		return $do_parse;
	}

	/**
	 * Resolves which MCP route an incoming request URI targets: `'card'` for the
	 * SEP-1649 well-known discovery endpoints, `'rpc'` for `/mcp`, or `null`.
	 *
	 * @param string $request_uri Raw HTTP request URI.
	 * @return 'card'|'rpc'|null
	 */
	public static function matched_route( string $request_uri ): ?string {
		$uri = trim( $request_uri );
		if ( '' === $uri || ! str_starts_with( $uri, '/' ) || str_starts_with( $uri, '//' ) ) {
			return null;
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

		return match ( $path ) {
			'/.well-known/mcp/server-card.json', '/.well-known/mcp.json' => 'card',
			'/mcp', '/mcp/'                                              => 'rpc',
			default                                                      => null,
		};
	}

	/**
	 * Serves the matched MCP discovery card or JSON-RPC endpoint when requested.
	 */
	public function maybe_serve(): void {
		if ( ( \defined( 'WP_CLI' ) && WP_CLI ) || ( \function_exists( 'wp_doing_cron' ) && \wp_doing_cron() ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Exact path match against fixed MCP endpoints.
		$raw_uri = isset( $_SERVER['REQUEST_URI'] ) && is_string( $_SERVER['REQUEST_URI'] ) ? $_SERVER['REQUEST_URI'] : '';
		$route   = self::matched_route( $raw_uri );
		if ( null === $route ) {
			return;
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Exact HTTP method comparison.
		$raw_method = isset( $_SERVER['REQUEST_METHOD'] ) && is_string( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : 'GET';
		$method     = strtoupper( trim( $raw_method ) );
		$home_url   = $this->root_home_url();

		if ( 'card' === $route ) {
			$this->serve_card( $method, $home_url );
			return;
		}

		$this->serve_rpc( $method, $home_url );
	}

	/**
	 * Builds the deterministic SEP-1649 MCP Server Card structure.
	 *
	 * @param string $home_url Canonical root home URL.
	 * @return array<string, mixed>
	 */
	public static function build_server_card( string $home_url ): array {
		$base     = rtrim( trim( $home_url ), '/' );
		$base     = '' !== $base ? $base : 'https://metal-divider.com';
		$endpoint = $base . '/mcp';

		return array(
			'$schema'          => self::CARD_SCHEMA_URL,
			'version'          => '1.0',
			'protocolVersion'  => self::PROTOCOL_VERSION,
			'name'             => self::SERVER_NAME,
			'serverInfo'       => array(
				'name'    => self::SERVER_NAME,
				'title'   => 'Metal Divider Architectural Pattern & Specification Server',
				'version' => self::SERVER_VERSION,
			),
			'description'      => 'Read-only public Model Context Protocol server for Metal Divider (Foshan, Guangdong, China) — search and inspect 146 custom 304 / 316 stainless steel architectural screen patterns, series, PVD finishes, and B2B project quote pathways.',
			'iconUrl'          => $base . '/wp-content/plugins/md-site/assets/brand/metal-divider-icon-512.png',
			'documentationUrl' => $base . '/llms.txt',
			'endpoint'         => $endpoint,
			'transport'        => array(
				'type'     => 'streamable-http',
				'endpoint' => $endpoint,
				'url'      => $endpoint,
			),
			'capabilities'     => array(
				'tools'     => array(
					'listChanged' => false,
				),
				'resources' => array(
					'subscribe'   => false,
					'listChanged' => false,
				),
			),
			'authentication'   => array(
				'required' => false,
				'schemes'  => array(),
			),
			'instructions'     => 'Use search_patterns, get_pattern_specs, and get_factory_profile to query published custom 304 / 316 stainless steel architectural screen patterns from Metal Divider (Foshan, China). Every project is custom-fabricated on a B2B quote-only basis via ' . $base . '/inquiry/ (zero retail list prices or online cart).',
			'tools'            => self::tool_definitions(),
			'resources'        => self::resource_definitions( $base ),
		);
	}

	/**
	 * Returns the static read-only MCP tool definitions advertised by this server.
	 *
	 * @return list<array<string, mixed>>
	 */
	public static function tool_definitions(): array {
		$annotations = array(
			'readOnlyHint'    => true,
			'destructiveHint' => false,
			'idempotentHint'  => true,
			'openWorldHint'   => false,
		);

		return array(
			array(
				'name'        => 'search_patterns',
				'title'       => 'Search Stainless Steel Screen Patterns',
				'description' => 'Search Metal Divider\'s 146 custom 304 / 316 stainless steel architectural screen patterns by keyword, pattern series, or visual density.',
				'annotations' => $annotations,
				'inputSchema' => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'properties'           => array(
						'query'          => array(
							'type'        => 'string',
							'description' => 'Optional pattern name or motif keyword (e.g., "Agave", "Mashrabiya", "lattice").',
						),
						'series'         => array(
							'type'        => 'string',
							'description' => 'Optional series filter (e.g., "Abstract", "Geometric", "Moroccan & Arabic", "Organic", "Asian", "Art Deco", "Landscape", "Gradient", "Perforated").',
						),
						'visual_density' => array(
							'type'        => 'string',
							'enum'        => array( 'dense', 'balanced', 'open', 'custom' ),
							'description' => 'Optional visual density tier.',
						),
						'limit'          => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'maximum'     => 50,
							'default'     => 12,
							'description' => 'Maximum patterns to return (1–50, default 12).',
						),
					),
				),
			),
			array(
				'name'        => 'get_pattern_specs',
				'title'       => 'Get Pattern Engineering Specifications',
				'description' => 'Fetch full engineering specifications, open area, 304/316 stainless steel fabrication parameters, spec card image URL, and direct quote URL for one pattern by slug or code.',
				'annotations' => $annotations,
				'inputSchema' => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'pattern' ),
					'properties'           => array(
						'pattern' => array(
							'type'        => 'string',
							'description' => 'Pattern slug, short handle, or pattern code (e.g., "agave", "agave-architectural-metal-screen-pattern", or "MD-1001").',
						),
					),
				),
			),
			array(
				'name'        => 'get_factory_profile',
				'title'       => 'Get Foshan Direct Factory Profile & Quote Channels',
				'description' => 'Return verified Foshan factory fabrication capabilities, AISI 304 vs 316 stainless steel material rules, vacuum PVD finishes, CAD shop-drawing workflow, and official B2B inquiry channels.',
				'annotations' => $annotations,
				'inputSchema' => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'properties'           => new \stdClass(),
				),
			),
		);
	}

	/**
	 * Returns the static read-only MCP resource definitions advertised by this server.
	 *
	 * @param string $base Canonical origin URL without trailing slash.
	 * @return list<array<string, string>>
	 */
	public static function resource_definitions( string $base ): array {
		return array(
			array(
				'name'        => 'server_card',
				'title'       => 'MCP Server Card (SEP-1649)',
				'uri'         => 'mcp://server-card.json',
				'description' => 'Self-describing SEP-1649 Model Context Protocol Server Card JSON.',
				'mimeType'    => 'application/json',
			),
			array(
				'name'        => 'llms_index',
				'title'       => 'Metal Divider Compact Specification Index (llms.txt)',
				'uri'         => $base . '/llms.txt',
				'description' => 'Curated B2B architectural screen overview, core pages, 9 languages, and pattern index.',
				'mimeType'    => 'text/plain',
			),
			array(
				'name'        => 'llms_full_catalog',
				'title'       => 'Metal Divider Complete 146-Pattern Specification Feed (llms-full.txt)',
				'uri'         => $base . '/llms-full.txt',
				'description' => 'Complete Foshan factory profile and full 146-pattern GFM specification table.',
				'mimeType'    => 'text/plain',
			),
		);
	}

	/**
	 * Pure JSON-RPC 2.0 dispatcher for a single MCP request object.
	 *
	 * Returns `null` for valid JSON-RPC notifications (no `id` member) so the HTTP
	 * transport responds with `202 Accepted` per the MCP Streamable HTTP spec.
	 *
	 * @param array<string, mixed>                           $request          Decoded JSON-RPC request object.
	 * @param string                                         $home_url         Canonical site root URL.
	 * @param (callable(): list<array<string, string>>)|null $catalog_provider Optional catalog loader override for tests.
	 * @return array<string, mixed>|null JSON-RPC response envelope or null for notifications.
	 */
	public function dispatch_rpc( array $request, string $home_url, ?callable $catalog_provider = null ): ?array {
		$has_id = array_key_exists( 'id', $request );
		$id     = $request['id'] ?? null;

		if ( '2.0' !== ( $request['jsonrpc'] ?? null ) || ! isset( $request['method'] ) || ! is_string( $request['method'] ) || '' === trim( $request['method'] ) ) {
			return self::rpc_error( $has_id ? $id : null, -32600, 'Invalid JSON-RPC 2.0 request.' );
		}

		$method = trim( $request['method'] );
		if ( ! $has_id || str_starts_with( $method, 'notifications/' ) ) {
			return null;
		}

		$params = isset( $request['params'] ) && is_array( $request['params'] ) ? $request['params'] : array();
		$base   = rtrim( trim( $home_url ), '/' );
		$base   = '' !== $base ? $base : 'https://metal-divider.com';

		return match ( $method ) {
			'initialize'     => self::rpc_result(
				$id,
				array(
					'protocolVersion' => self::PROTOCOL_VERSION,
					'capabilities'    => array(
						'tools'     => array( 'listChanged' => false ),
						'resources' => array(
							'subscribe'   => false,
							'listChanged' => false,
						),
					),
					'serverInfo'      => array(
						'name'    => self::SERVER_NAME,
						'title'   => 'Metal Divider Architectural Pattern & Specification Server',
						'version' => self::SERVER_VERSION,
					),
					'instructions'    => self::build_server_card( $base )['instructions'],
				)
			),
			'ping'           => self::rpc_result( $id, new \stdClass() ),
			'tools/list'     => self::rpc_result(
				$id,
				array(
					'tools' => self::tool_definitions(),
				)
			),
			'tools/call'     => $this->handle_tool_call( $id, $params, $base, $catalog_provider ),
			'resources/list' => self::rpc_result(
				$id,
				array(
					'resources' => self::resource_definitions( $base ),
				)
			),
			'resources/read' => $this->handle_resource_read( $id, $params, $base ),
			default          => self::rpc_error( $id, -32601, sprintf( 'Method not found: %s', $method ) ),
		};
	}

	/**
	 * Executes a read-only MCP `tools/call` invocation.
	 *
	 * @param mixed                                          $id               JSON-RPC request ID.
	 * @param array<string, mixed>                           $params           Request `params`.
	 * @param string                                         $base             Canonical origin URL.
	 * @param (callable(): list<array<string, string>>)|null $catalog_provider Optional catalog loader override.
	 * @return array<string, mixed>
	 */
	private function handle_tool_call( mixed $id, array $params, string $base, ?callable $catalog_provider ): array {
		$name = isset( $params['name'] ) && is_string( $params['name'] ) ? trim( $params['name'] ) : '';
		$args = isset( $params['arguments'] ) && is_array( $params['arguments'] ) ? $params['arguments'] : array();

		if ( '' === $name ) {
			return self::rpc_error( $id, -32602, 'Missing required tool "name" parameter.' );
		}

		if ( 'get_factory_profile' === $name ) {
			$profile = array(
				'manufacturer'          => 'Metal Divider',
				'location'              => 'Foshan, Guangdong, China',
				'material'              => 'Stainless Steel (304 / 316)',
				'interior_grade'        => 'AISI 304 stainless steel (1.5–3.0 mm)',
				'exterior_marine_grade' => 'AISI 316 / 316L stainless steel (2.5–3.0 mm+)',
				'framing'               => '40×40 mm full-seam TIG welded stainless perimeter frame, ground flush',
				'finishes'              => array(
					'Brushed Champagne Gold (PVD)',
					'Matte Black Titanium (PVD)',
					'Brushed Antique Bronze (PVD)',
					'PVD Rose Gold',
					'Natural Hairline Brushed (#4 Satin)',
					'8K Mirror Stainless',
				),
				'commercial_model'      => 'Custom B2B fabrication to project drawings or 146 catalog patterns; quote-only (no cart, no checkout, no public retail list prices)',
				'first_response_sla'    => '1 business day engineering drawing review & itemized project quotation',
				'official_email'        => 'info@metal-divider.com',
				'official_whatsapp'     => '+8613068660419',
				'inquiry_url'           => $base . '/inquiry/',
				'catalog_url'           => $base . '/patterns/',
				'llms_full_url'         => $base . '/llms-full.txt',
			);
			return self::tool_success( $id, $profile );
		}

		$patterns = null !== $catalog_provider ? ( $catalog_provider )() : $this->load_published_patterns( $base );

		if ( 'search_patterns' === $name ) {
			$query   = isset( $args['query'] ) && is_string( $args['query'] ) ? strtolower( trim( $args['query'] ) ) : '';
			$series  = isset( $args['series'] ) && is_string( $args['series'] ) ? strtolower( trim( $args['series'] ) ) : '';
			$density = isset( $args['visual_density'] ) && is_string( $args['visual_density'] ) ? strtolower( trim( $args['visual_density'] ) ) : '';
			$limit   = isset( $args['limit'] ) && is_numeric( $args['limit'] ) ? max( 1, min( 50, (int) $args['limit'] ) ) : 12;

			$matches = array();
			foreach ( $patterns as $item ) {
				if ( '' !== $series && ! str_contains( strtolower( $item['series'] ), $series ) ) {
					continue;
				}
				if ( '' !== $density && strtolower( $item['visual_density_raw'] ) !== $density && strtolower( $item['visual_density'] ) !== $density ) {
					continue;
				}
				if ( '' !== $query ) {
					$haystack = strtolower( $item['name'] . ' ' . $item['code'] . ' ' . $item['series'] . ' ' . $item['slug'] . ' ' . $item['best_fit'] );
					if ( ! str_contains( $haystack, $query ) ) {
						continue;
					}
				}
				$row = $item;
				unset( $row['visual_density_raw'] );
				$matches[] = $row;
				if ( count( $matches ) >= $limit ) {
					break;
				}
			}

			return self::tool_success(
				$id,
				array(
					'total_catalog_patterns' => count( $patterns ),
					'returned'               => count( $matches ),
					'material'               => 'Stainless Steel (304 / 316)',
					'pricing_model'          => 'Custom B2B project quote via ' . $base . '/inquiry/ (quote-only; 1 business day response)',
					'patterns'               => $matches,
				)
			);
		}

		if ( 'get_pattern_specs' === $name ) {
			$needle = isset( $args['pattern'] ) && is_string( $args['pattern'] ) ? strtolower( trim( $args['pattern'], " \t\n\r\0\x0B/" ) ) : '';
			if ( '' === $needle ) {
				return self::rpc_error( $id, -32602, 'Missing required "pattern" argument.' );
			}
			if ( str_contains( $needle, '/' ) ) {
				$parts  = explode( '/', $needle );
				$needle = (string) end( $parts );
			}

			foreach ( $patterns as $item ) {
				$short_slug = (string) preg_replace( '/-architectural-metal-screen-pattern$/', '', strtolower( $item['slug'] ) );
				if (
					strtolower( $item['slug'] ) === $needle
					|| $short_slug === $needle
					|| strtolower( $item['code'] ) === $needle
					|| strtolower( $item['name'] ) === $needle
				) {
					$detail = $item;
					unset( $detail['visual_density_raw'] );
					$detail['pricing_model'] = 'Custom B2B quote-only (no public list price); submit opening dimensions, 304/316 grade, and PVD finish at ' . $detail['inquiry_url'];
					return self::tool_success( $id, $detail );
				}
			}

			return self::rpc_result(
				$id,
				array(
					'isError' => true,
					'content' => array(
						array(
							'type' => 'text',
							'text' => sprintf( 'Pattern "%s" was not found in the published catalog. Call search_patterns to list available patterns.', $needle ),
						),
					),
				)
			);
		}

		return self::rpc_error( $id, -32601, sprintf( 'Unknown tool: %s', $name ) );
	}

	/**
	 * Executes a read-only MCP `resources/read` request.
	 *
	 * @param mixed                $id     JSON-RPC request ID.
	 * @param array<string, mixed> $params Request `params`.
	 * @param string               $base   Canonical origin URL.
	 * @return array<string, mixed>
	 */
	private function handle_resource_read( mixed $id, array $params, string $base ): array {
		$uri = isset( $params['uri'] ) && is_string( $params['uri'] ) ? trim( $params['uri'] ) : '';
		if ( '' === $uri ) {
			return self::rpc_error( $id, -32602, 'Missing required resource "uri" parameter.' );
		}

		if ( 'mcp://server-card.json' === $uri ) {
			return self::rpc_result(
				$id,
				array(
					'contents' => array(
						array(
							'uri'      => $uri,
							'mimeType' => 'application/json',
							'text'     => self::encode_json( self::build_server_card( $base ) ),
						),
					),
				)
			);
		}

		if ( $base . '/llms.txt' === $uri ) {
			return self::rpc_result(
				$id,
				array(
					'contents' => array(
						array(
							'uri'      => $uri,
							'mimeType' => 'text/plain',
							'text'     => ( new LlmsTxt() )->render(),
						),
					),
				)
			);
		}

		if ( $base . '/llms-full.txt' === $uri ) {
			return self::rpc_result(
				$id,
				array(
					'contents' => array(
						array(
							'uri'      => $uri,
							'mimeType' => 'text/plain',
							'text'     => ( new LlmsTxt() )->render_full(),
						),
					),
				)
			);
		}

		return self::rpc_error( $id, -32602, sprintf( 'Unknown resource URI: %s', $uri ) );
	}

	/**
	 * Loads published English WooCommerce `product` patterns within the canonical `en` WPML context.
	 *
	 * @param string $base Canonical origin URL without trailing slash.
	 * @return list<array<string, string>>
	 */
	private function load_published_patterns( string $base ): array {
		if ( ! \function_exists( 'get_posts' ) ) {
			return array();
		}

		/**
		 * Pattern list resolved in English context.
		 *
		 * @var list<array<string, string>> $rows
		 */
		$rows = Languages::with_language(
			Languages::SOURCE,
			static function () use ( $base ): array {
				$posts = \get_posts(
					array(
						'post_type'        => 'product',
						'post_status'      => 'publish',
						'posts_per_page'   => -1,
						'orderby'          => 'title',
						'order'            => 'ASC',
						'suppress_filters' => false,
					)
				);

				$items = array();
				foreach ( $posts as $post ) {
					$pid  = (int) $post->ID;
					$slug = trim( (string) $post->post_name );
					if ( $pid <= 0 || '' === $slug ) {
						continue;
					}
					$url = \function_exists( 'get_permalink' ) ? (string) \get_permalink( $pid ) : $base . '/pattern/' . $slug . '/';
					if ( 1 === preg_match( '#^https?://[^/]+/(?:zh|es|pt-br|de|fr|ar|id|vi)/#i', $url ) ) {
						continue;
					}

					$name = LlmsTxt::sanitize_label( (string) $post->post_title );
					if ( '' === $name ) {
						$name = trim( (string) $post->post_title );
					}

					$code = \function_exists( 'get_post_meta' ) ? trim( (string) \get_post_meta( $pid, '_sku', true ) ) : '';
					$oa   = \function_exists( 'get_post_meta' ) ? trim( (string) \get_post_meta( $pid, 'open_area', true ) ) : '';
					$vd   = \function_exists( 'get_post_meta' ) ? trim( (string) \get_post_meta( $pid, 'visual_density', true ) ) : '';
					$rb   = \function_exists( 'get_post_meta' ) ? trim( (string) \get_post_meta( $pid, 'repeat_behavior', true ) ) : '';
					$bf   = \function_exists( 'get_post_meta' ) ? trim( (string) \get_post_meta( $pid, 'best_fit', true ) ) : '';

					$series_label = '';
					if ( \function_exists( 'wp_get_post_terms' ) ) {
						$terms = \wp_get_post_terms( $pid, 'product_cat', array( 'fields' => 'names' ) );
						if ( is_array( $terms ) && isset( $terms[0] ) ) {
							$series_label = LlmsTxt::sanitize_label( (string) $terms[0] );
						}
					}

					$clean_oa = rtrim( $oa, '%' );
					$oa_label = ( '' !== $clean_oa && is_numeric( $clean_oa ) && (float) $clean_oa > 0.0 && (float) $clean_oa <= 100.0 )
						? $clean_oa . '%'
						: 'On request';

					$vd_label  = '' !== $vd ? Dictionary::text( 'visual_density.' . $vd, 'en' ) : '';
					$rb_label  = '' !== $rb ? Dictionary::text( 'repeat_behavior.' . $rb, 'en' ) : '';
					$bf_label  = '' !== $bf ? Dictionary::text( 'best_fit.' . $bf, 'en' ) : '';
					$spec_card = SpecCards::url_for_slug( $slug );

					$items[] = array(
						'name'               => $name,
						'slug'               => $slug,
						'code'               => '' !== $code ? $code : $name,
						'series'             => $series_label,
						'material'           => 'Stainless Steel (304 / 316)',
						'open_area'          => $oa_label,
						'visual_density'     => 'visual_density.' . $vd !== $vd_label ? $vd_label : $vd,
						'visual_density_raw' => $vd,
						'repeat_behavior'    => 'repeat_behavior.' . $rb !== $rb_label ? $rb_label : $rb,
						'best_fit'           => 'best_fit.' . $bf !== $bf_label ? $bf_label : $bf,
						'url'                => '' !== $url ? $url : $base . '/pattern/' . $slug . '/',
						'spec_card_url'      => $spec_card,
						'inquiry_url'        => $base . '/inquiry/?pattern=' . rawurlencode( $slug ),
					);
				}

				return $items;
			}
		);

		return $rows;
	}

	/**
	 * Serves `/.well-known/mcp/server-card.json` (and `/.well-known/mcp.json`) with SEP-1649 CORS & caching headers.
	 *
	 * @param string $method   Normalized uppercase HTTP method.
	 * @param string $home_url Canonical site root URL.
	 */
	private function serve_card( string $method, string $home_url ): void {
		if ( 'OPTIONS' === $method ) {
			$this->send_status( 204 );
			$this->send_cors_headers( 'GET, HEAD, OPTIONS' );
			$this->send_header( 'Access-Control-Max-Age: 86400' );
			$this->terminate();
			return;
		}

		if ( 'GET' !== $method && 'HEAD' !== $method ) {
			$this->send_status( 405 );
			$this->send_header( 'Allow: GET, HEAD, OPTIONS' );
			$this->send_cors_headers( 'GET, HEAD, OPTIONS' );
			$this->terminate();
			return;
		}

		if ( \function_exists( 'do_action' ) ) {
			// Bypass LiteSpeed's internal page cache so LiteSpeed Web Server never
			// synthesizes a bare 200 without CORS headers on subsequent OPTIONS
			// preflights; browsers and hCDN still cache GET via Cache-Control below.
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WooCommerce.Commenting.CommentHooks.MissingHookComment -- LiteSpeed Cache public API.
			\do_action( 'litespeed_control_set_nocache', 'md-site:mcp-card-cors' );
		}

		$body = self::encode_json( self::build_server_card( $home_url ) ) . "\n";

		$this->send_status( 200 );
		$this->send_header( 'Content-Type: application/json; charset=utf-8' );
		$this->send_cors_headers( 'GET, HEAD, OPTIONS' );
		$this->send_header( 'Cache-Control: public, max-age=3600, s-maxage=3600, stale-while-revalidate=86400' );
		$this->send_header( 'X-Robots-Tag: noindex, follow' );
		$this->send_header( 'X-Content-Type-Options: nosniff' );

		if ( 'HEAD' !== $method ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON response served with application/json and nosniff.
			echo $body;
		}

		$this->terminate();
	}

	/**
	 * Serves the stateless Streamable HTTP MCP endpoint at `/mcp`.
	 *
	 * @param string $method   Normalized uppercase HTTP method.
	 * @param string $home_url Canonical site root URL.
	 */
	private function serve_rpc( string $method, string $home_url ): void {
		if ( \function_exists( 'do_action' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WooCommerce.Commenting.CommentHooks.MissingHookComment -- LiteSpeed Cache no-cache signal for RPC calls.
			\do_action( 'litespeed_control_set_nocache', 'md-site:mcp-rpc' );
		}

		if ( 'OPTIONS' === $method ) {
			$this->send_status( 204 );
			$this->send_cors_headers( 'POST, GET, OPTIONS' );
			$this->send_header( 'Access-Control-Max-Age: 86400' );
			$this->terminate();
			return;
		}

		if ( 'GET' === $method || 'HEAD' === $method ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Read-only MIME check for Streamable HTTP SSE probe.
			$accept = isset( $_SERVER['HTTP_ACCEPT'] ) && is_string( $_SERVER['HTTP_ACCEPT'] ) ? strtolower( $_SERVER['HTTP_ACCEPT'] ) : '';
			if ( str_contains( $accept, 'text/event-stream' ) && ! str_contains( $accept, 'application/json' ) ) {
				// Per MCP 2025-06-18 Streamable HTTP spec, stateless servers without standalone SSE streams return 405 on GET SSE probes.
				$this->send_status( 405 );
				$this->send_header( 'Allow: POST, OPTIONS' );
				$this->send_cors_headers( 'POST, GET, OPTIONS' );
				$this->terminate();
				return;
			}

			$this->send_status( 200 );
			$this->send_header( 'Content-Type: application/json; charset=utf-8' );
			$this->send_cors_headers( 'POST, GET, OPTIONS' );
			$this->send_header( 'Cache-Control: no-store' );
			$this->send_header( 'X-Robots-Tag: noindex, nofollow' );
			$this->send_header( 'X-Content-Type-Options: nosniff' );
			if ( 'HEAD' !== $method ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON metadata response.
				echo self::encode_json( self::build_server_card( $home_url ) ) . "\n";
			}
			$this->terminate();
			return;
		}

		if ( 'POST' !== $method ) {
			$this->send_status( 405 );
			$this->send_header( 'Allow: POST, GET, OPTIONS' );
			$this->send_cors_headers( 'POST, GET, OPTIONS' );
			$this->terminate();
			return;
		}

		$raw_body = $this->read_body();
		if ( strlen( $raw_body ) > self::MAX_RPC_BODY_BYTES ) {
			$this->emit_rpc_json( 413, self::rpc_error( null, -32600, 'Payload exceeds 64 KB limit.' ) );
			return;
		}

		$decoded = json_decode( $raw_body, true );
		if ( ! is_array( $decoded ) ) {
			$this->emit_rpc_json( 400, self::rpc_error( null, -32700, 'Parse error: invalid JSON body.' ) );
			return;
		}

		// Handle JSON-RPC batch or single message.
		if ( array_is_list( $decoded ) ) {
			if ( array() === $decoded ) {
				$this->emit_rpc_json( 400, self::rpc_error( null, -32600, 'Invalid empty JSON-RPC batch.' ) );
				return;
			}
			$responses = array();
			foreach ( $decoded as $entry ) {
				if ( ! is_array( $entry ) ) {
					$responses[] = self::rpc_error( null, -32600, 'Invalid batch entry.' );
					continue;
				}
				$res = $this->dispatch_rpc( $entry, $home_url );
				if ( null !== $res ) {
					$responses[] = $res;
				}
			}
			if ( array() === $responses ) {
				$this->send_accepted_empty();
				return;
			}
			$this->emit_rpc_json( 200, $responses );
			return;
		}

		$response = $this->dispatch_rpc( $decoded, $home_url );
		if ( null === $response ) {
			$this->send_accepted_empty();
			return;
		}

		$this->emit_rpc_json( 200, $response );
	}

	/**
	 * Emits `202 Accepted` with empty body for JSON-RPC notifications.
	 */
	private function send_accepted_empty(): void {
		$this->send_status( 202 );
		$this->send_cors_headers( 'POST, GET, OPTIONS' );
		$this->send_header( 'Cache-Control: no-store' );
		$this->send_header( 'X-Robots-Tag: noindex, nofollow' );
		$this->terminate();
	}

	/**
	 * Emits a JSON-RPC response payload with status and headers.
	 *
	 * @param int                      $status  HTTP status code.
	 * @param array<int|string, mixed> $payload JSON-RPC response envelope or batch list.
	 */
	private function emit_rpc_json( int $status, array $payload ): void {
		$this->send_status( $status );
		$this->send_header( 'Content-Type: application/json; charset=utf-8' );
		$this->send_cors_headers( 'POST, GET, OPTIONS' );
		$this->send_header( 'Cache-Control: no-store' );
		$this->send_header( 'X-Robots-Tag: noindex, nofollow' );
		$this->send_header( 'X-Content-Type-Options: nosniff' );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON-RPC response with application/json and nosniff.
		echo self::encode_json( $payload ) . "\n";
		$this->terminate();
	}

	/**
	 * Sends SEP-1649 CORS headers for browser and remote agent MCP clients.
	 *
	 * @param string $methods Allowed HTTP methods list.
	 */
	private function send_cors_headers( string $methods ): void {
		$this->send_header( 'Access-Control-Allow-Origin: *' );
		$this->send_header( 'Access-Control-Allow-Methods: ' . $methods );
		$this->send_header( 'Access-Control-Allow-Headers: Content-Type, Accept, MCP-Protocol-Version, Mcp-Session-Id' );
	}

	/**
	 * Wraps structured tool output in an MCP `CallToolResult` envelope.
	 *
	 * @param mixed                $id   JSON-RPC request ID.
	 * @param array<string, mixed> $data Structured result object.
	 * @return array<string, mixed>
	 */
	private static function tool_success( mixed $id, array $data ): array {
		return self::rpc_result(
			$id,
			array(
				'isError'           => false,
				'structuredContent' => $data,
				'content'           => array(
					array(
						'type' => 'text',
						'text' => self::encode_json( $data ),
					),
				),
			)
		);
	}

	/**
	 * Builds a JSON-RPC 2.0 success envelope.
	 *
	 * @param mixed $id     Request ID.
	 * @param mixed $result Result value.
	 * @return array<string, mixed>
	 */
	private static function rpc_result( mixed $id, mixed $result ): array {
		return array(
			'jsonrpc' => '2.0',
			'id'      => $id,
			'result'  => $result,
		);
	}

	/**
	 * Builds a JSON-RPC 2.0 error envelope.
	 *
	 * @param mixed  $id      Request ID (or null).
	 * @param int    $code    JSON-RPC error code.
	 * @param string $message Error message.
	 * @return array<string, mixed>
	 */
	private static function rpc_error( mixed $id, int $code, string $message ): array {
		return array(
			'jsonrpc' => '2.0',
			'id'      => $id,
			'error'   => array(
				'code'    => $code,
				'message' => $message,
			),
		);
	}

	/**
	 * Encodes an array or object to clean UTF-8 JSON without escaped slashes.
	 *
	 * @param mixed $value Value to encode.
	 */
	private static function encode_json( mixed $value ): string {
		$flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;
		if ( \function_exists( 'wp_json_encode' ) ) {
			$encoded = \wp_json_encode( $value, $flags );
			if ( is_string( $encoded ) ) {
				return $encoded;
			}
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Fallback when wp_json_encode is not stubbed in unit tests.
		$fallback = json_encode( $value, $flags );
		return is_string( $fallback ) ? $fallback : '{}';
	}

	/**
	 * Resolves the canonical unprefixed site root URL (`https://metal-divider.com`).
	 */
	private function root_home_url(): string {
		$raw   = Languages::unfiltered_home_url( '/' );
		$clean = (string) preg_replace( '#/(?:zh|es|pt-br|de|fr|ar|id|vi)/?$#i', '', rtrim( $raw, '/' ) );
		return '' !== $clean ? $clean : 'https://metal-divider.com';
	}

	/**
	 * Reads raw HTTP request body bytes (or delegates to the injected test double).
	 */
	private function read_body(): string {
		if ( null !== $this->body_reader ) {
			return ( $this->body_reader )();
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading raw JSON-RPC POST stream from php://input.
		$raw = file_get_contents( 'php://input' );
		return is_string( $raw ) ? $raw : '';
	}

	/**
	 * Sends an HTTP status code.
	 *
	 * @param int $code HTTP status code.
	 */
	private function send_status( int $code ): void {
		if ( null !== $this->status_sender ) {
			( $this->status_sender )( $code );
			return;
		}
		if ( \function_exists( 'status_header' ) ) {
			\status_header( $code );
		} elseif ( ! headers_sent() ) {
			http_response_code( $code );
		}
	}

	/**
	 * Emits a single HTTP header line.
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
	 * Terminates request execution (or invokes the injected test double).
	 */
	private function terminate(): void {
		if ( null !== $this->terminator ) {
			( $this->terminator )();
			return;
		}
		exit;
	}
}
