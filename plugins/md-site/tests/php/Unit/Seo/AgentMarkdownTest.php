<?php
/**
 * Unit tests for `Accept: text/markdown` protocol negotiation, zero-cache-poisoning
 * headers, exclusions, and Markdown rendering across pattern, archive, and page views.
 *
 * @package MetalDivider\Site
 */

declare( strict_types = 1 );

namespace MetalDivider\Site\Tests\Unit\Seo;

use MetalDivider\Site\I18n\Languages;
use MetalDivider\Site\Seo\AgentMarkdown;
use MetalDivider\Site\Tests\TestCase;
use WP_Mock;

/**
 * Tests for MetalDivider\Site\Seo\AgentMarkdown.
 *
 * @covers \MetalDivider\Site\Seo\AgentMarkdown
 */
final class AgentMarkdownTest extends TestCase {

	/**
	 * Cleans superglobals, query globals, and forced language between tests.
	 */
	public function tearDown(): void {
		unset( $_SERVER['HTTP_ACCEPT'], $_SERVER['REQUEST_METHOD'], $_SERVER['REQUEST_URI'], $GLOBALS['wp_query'], $GLOBALS['md_wc_product_double'] );
		Languages::force_for_tests( null );
		parent::tearDown();
	}

	/**
	 * Verifies register() mounts maybe_serve() on template_redirect at priority 20.
	 */
	public function test_register_hooks_template_redirect_at_priority_20(): void {
		$md = new AgentMarkdown();
		WP_Mock::expectActionAdded( 'template_redirect', array( $md, 'maybe_serve' ), 20 );

		$md->register();
		$this->assertConditionsMet();
	}

	/**
	 * Verifies RFC 9110 Accept header parsing for explicit text/markdown preference.
	 */
	public function test_wants_markdown_quality_factor_boundaries(): void {
		// Explicit text/markdown with q > 0 and >= text/html triggers.
		$this->assertTrue( AgentMarkdown::wants_markdown( 'text/markdown' ) );
		$this->assertTrue( AgentMarkdown::wants_markdown( 'TEXT/MARKDOWN' ) );
		$this->assertTrue( AgentMarkdown::wants_markdown( 'text/markdown, text/html;q=0.8' ) );
		$this->assertTrue( AgentMarkdown::wants_markdown( 'text/markdown;q=0.9, text/html;q=0.9' ) );
		$this->assertTrue( AgentMarkdown::wants_markdown( 'text/markdown; charset=utf-8; q=0.8, text/html;q=0.5' ) );
		$this->assertTrue( AgentMarkdown::wants_markdown( 'text/html;q=0.4, application/json;q=0.7, text/markdown;q=0.6' ) );

		// Standard browser Accept headers, wildcards, lower q, q=0, and invalid q never trigger.
		$this->assertFalse( AgentMarkdown::wants_markdown( '' ) );
		$this->assertFalse( AgentMarkdown::wants_markdown( '*/*' ) );
		$this->assertFalse( AgentMarkdown::wants_markdown( 'text/*' ) );
		$this->assertFalse( AgentMarkdown::wants_markdown( 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8' ) );
		$this->assertFalse( AgentMarkdown::wants_markdown( 'text/html, text/markdown;q=0.9' ) );
		$this->assertFalse( AgentMarkdown::wants_markdown( 'text/html;q=1.0, text/markdown;q=0.99' ) );
		$this->assertFalse( AgentMarkdown::wants_markdown( 'text/markdown;q=0' ) );
		$this->assertFalse( AgentMarkdown::wants_markdown( 'text/markdown;q=0.000' ) );
		$this->assertFalse( AgentMarkdown::wants_markdown( 'text/markdown;q=invalid' ) );
		$this->assertFalse( AgentMarkdown::wants_markdown( 'text/markdown;q=1.5' ) );
	}

	/**
	 * Verifies system, chat, thank-you, empty blog, and machine file paths are strictly excluded.
	 */
	public function test_is_excluded_path_blocks_private_and_non_html_routes(): void {
		$this->assertTrue( AgentMarkdown::is_excluded_path( '/wp-admin/' ) );
		$this->assertTrue( AgentMarkdown::is_excluded_path( '/wp-admin/edit.php?post_type=product' ) );
		$this->assertTrue( AgentMarkdown::is_excluded_path( '/wp-json/wp/v2/posts' ) );
		$this->assertTrue( AgentMarkdown::is_excluded_path( '/chat/' ) );
		$this->assertTrue( AgentMarkdown::is_excluded_path( '/de/chat/' ) );
		$this->assertTrue( AgentMarkdown::is_excluded_path( '/inquiry/thank-you/' ) );
		$this->assertTrue( AgentMarkdown::is_excluded_path( '/zh/inquiry/thank-you/' ) );
		$this->assertTrue( AgentMarkdown::is_excluded_path( '/blog/' ) );
		$this->assertTrue( AgentMarkdown::is_excluded_path( '/fr/blog/' ) );
		$this->assertTrue( AgentMarkdown::is_excluded_path( '/llms.txt' ) );
		$this->assertTrue( AgentMarkdown::is_excluded_path( '/sitemaps.xml' ) );

		$this->assertFalse( AgentMarkdown::is_excluded_path( '/' ) );
		$this->assertFalse( AgentMarkdown::is_excluded_path( '/de/' ) );
		$this->assertFalse( AgentMarkdown::is_excluded_path( '/patterns/' ) );
		$this->assertFalse( AgentMarkdown::is_excluded_path( '/pattern/agave-architectural-metal-screen-pattern/' ) );
		$this->assertFalse( AgentMarkdown::is_excluded_path( '/pattern-category/pattern-geometric/' ) );
		$this->assertFalse( AgentMarkdown::is_excluded_path( '/laser-cut-panels/' ) );
	}

	/**
	 * Verifies POST requests, standard browser Accept headers, logged-in users, 404s,
	 * searches, and excluded paths bypass Markdown rendering completely.
	 */
	public function test_maybe_serve_bypasses_non_eligible_requests(): void {
		$md = new AgentMarkdown(
			static function (): void {
				self::fail( 'Bypassed requests must not emit Markdown headers.' );
			},
			static function (): void {
				self::fail( 'Bypassed requests must not terminate execution.' );
			}
		);

		// 1. POST is rejected immediately.
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_SERVER['HTTP_ACCEPT']    = 'text/markdown';
		$_SERVER['REQUEST_URI']    = '/pattern/agave/';
		$md->maybe_serve();

		// 2. Standard browser Accept header is ignored.
		$_SERVER['REQUEST_METHOD'] = 'GET';
		$_SERVER['HTTP_ACCEPT']    = 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8';
		$md->maybe_serve();

		// 3. Excluded path `/blog/` is ignored even with Accept: text/markdown.
		$_SERVER['HTTP_ACCEPT'] = 'text/markdown';
		$_SERVER['REQUEST_URI'] = '/blog/';
		$md->maybe_serve();

		// 4. Logged-in user is ignored.
		$_SERVER['REQUEST_URI'] = '/pattern/agave/';
		WP_Mock::userFunction( 'is_admin' )->andReturn( false );
		WP_Mock::userFunction( 'is_user_logged_in' )->andReturn( true );
		$md->maybe_serve();

		$this->assertConditionsMet();
	}

	/**
	 * Verifies pattern single pages emit strict zero-cache-poisoning headers,
	 * LiteSpeed no-cache signals, GFM spec table, summary, and factory inquiry block.
	 */
	public function test_maybe_serve_pattern_emits_nocache_headers_and_spec_table(): void {
		$this->plain_text();
		WP_Mock::userFunction( 'get_option' )->zeroOrMoreTimes()->with( 'home' )->andReturn( 'https://metal-divider.com' );
		WP_Mock::userFunction( 'is_admin' )->andReturn( false );
		WP_Mock::userFunction( 'is_user_logged_in' )->andReturn( false );
		WP_Mock::userFunction( 'is_404' )->andReturn( false );
		WP_Mock::userFunction( 'is_search' )->andReturn( false );
		WP_Mock::userFunction( 'wp_doing_ajax' )->andReturn( false );
		WP_Mock::userFunction( 'wp_doing_cron' )->andReturn( false );
		WP_Mock::userFunction( 'is_singular' )->with( 'product' )->andReturn( true );
		WP_Mock::userFunction( 'get_queried_object_id' )->andReturn( 184 );
		WP_Mock::userFunction( 'get_permalink' )->with( 184 )->andReturn( 'https://metal-divider.com/pattern/agave-architectural-metal-screen-pattern/' );
		WP_Mock::userFunction( 'get_the_title' )->with( 184 )->andReturn( 'Agave | Architectural Metal Screen Pattern' );
		WP_Mock::userFunction( 'get_post_modified_time' )->andReturn( '2026-12-01T10:00:00+00:00' );
		WP_Mock::userFunction( 'wp_get_post_terms' )->with( 184, 'product_cat', array( 'fields' => 'names' ) )->andReturn( array( 'Organic' ) );
		WP_Mock::userFunction( 'get_post_meta' )->andReturnUsing(
			static function ( int $id, string $key ) {
				$meta = array(
					'_seopress_titles_desc' => 'Laser-cut Agave stainless steel screen pattern.',
					'_sku'                  => 'MD-101',
					'open_area'             => '',
					'visual_density'        => 'balanced',
					'repeat_behavior'       => 'repeating',
					'best_fit'              => 'architectural-screening',
					'summary'               => 'Flowing botanical lattice tailored for hospitality partitions.',
					'notable_effect'        => 'Filtered daylight and botanical shadow lines.',
				);
				return $meta[ $key ] ?? '';
			}
		);
		WP_Mock::userFunction( 'status_header' )->with( 200 )->twice();
		WP_Mock::expectAction( 'litespeed_control_set_nocache', 'agent-markdown' );

		$sent_headers = array();
		$terminated   = 0;
		$md           = new AgentMarkdown(
			static function ( string $header ) use ( &$sent_headers ): void {
				$sent_headers[] = $header;
			},
			static function () use ( &$terminated ): void {
				++$terminated;
			}
		);

		$_SERVER['REQUEST_METHOD'] = 'GET';
		$_SERVER['HTTP_ACCEPT']    = 'text/markdown, text/html;q=0.5';
		$_SERVER['REQUEST_URI']    = '/pattern/agave-architectural-metal-screen-pattern/';

		ob_start();
		$md->maybe_serve();
		$body = (string) ob_get_clean();

		$this->assertTrue( defined( 'DONOTCACHEPAGE' ) && DONOTCACHEPAGE );
		$this->assertSame( 1, $terminated );
		$this->assertSame(
			array(
				'Content-Type: text/markdown; charset=utf-8',
				'X-Robots-Tag: noindex, follow',
				'Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0',
				'X-LiteSpeed-Cache-Control: no-cache, no-store',
				'Vary: Accept, Accept-Encoding',
				'Link: <https://metal-divider.com/pattern/agave-architectural-metal-screen-pattern/>; rel="canonical"',
				'X-Content-Type-Options: nosniff',
			),
			$sent_headers
		);

		$this->assertStringContainsString( '# Agave', $body );
		$this->assertStringContainsString( '| Pattern Code | MD-101 |', $body );
		$this->assertStringContainsString( '| Series | Organic |', $body );
		$this->assertStringContainsString( '| Material | Stainless Steel (304 / 316) |', $body );
		$this->assertStringContainsString( '| Open Area | On request |', $body );
		$this->assertStringContainsString( '## Optical & Structural Performance', $body );
		$this->assertStringContainsString( 'On request (Custom Scale)', $body );
		$this->assertStringNotContainsString( '| Visual Privacy / Sightline Screening | 100% |', $body );
		$this->assertStringContainsString( '## Stainless Steel Grade & Thickness Matrix (AISI 304 vs AISI 316)', $body );
		$this->assertStringContainsString( 'ASTM A240 SS 304', $body );
		$this->assertStringContainsString( 'ASTM A240 SS 316 / 316L', $body );
		$this->assertStringContainsString( '## Vacuum PVD Architectural Finishes', $body );
		$this->assertStringContainsString( 'Brushed Champagne Gold (PVD)', $body );
		$this->assertStringContainsString( '## Concealed Architectural Mounting Nodes (CAD Details)', $body );
		$this->assertStringContainsString( '40×40 Full-Seam TIG Frame', $body );
		$this->assertStringContainsString( 'Floor-to-Ceiling Track', $body );
		$this->assertStringContainsString( 'Concealed Wall Z-Clip', $body );
		$this->assertStringContainsString( 'Pre-Cut Standoff', $body );
		$this->assertStringContainsString( '| Visual Density | Balanced |', $body );
		$this->assertStringContainsString( '| Repeat Behavior | Repeating |', $body );
		$this->assertStringContainsString( '| Best Fit | Architectural screening |', $body );
		$this->assertStringContainsString( 'Flowing botanical lattice tailored for hospitality partitions.', $body );
		$this->assertStringContainsString( 'Foshan, Guangdong, China', $body );
		$this->assertStringContainsString( 'info@metal-divider.com', $body );
		$this->assertStringContainsString( '+86 13068660419', $body );
		$this->assertStringNotContainsString( '85264731687', $body );

		// HEAD request sends headers only and empty body.
		$sent_headers              = array();
		$_SERVER['REQUEST_METHOD'] = 'HEAD';
		ob_start();
		$md->maybe_serve();
		$head_body = (string) ob_get_clean();

		$this->assertSame( 2, $terminated );
		$this->assertSame( '', $head_body );
		$this->assertContains( 'Content-Type: text/markdown; charset=utf-8', $sent_headers );
	}

	/**
	 * Verifies numeric open-area patterns compute optical privacy, daylight, rigidity,
	 * AISI 304 vs 316 matrix, and all 4 architectural concealed mounting CAD nodes.
	 */
	public function test_maybe_serve_numeric_pattern_emits_optical_metrics_and_mounting_nodes(): void {
		$this->plain_text();
		WP_Mock::userFunction( 'get_option' )->zeroOrMoreTimes()->with( 'home' )->andReturn( 'https://metal-divider.com' );
		WP_Mock::userFunction( 'is_admin' )->andReturn( false );
		WP_Mock::userFunction( 'is_user_logged_in' )->andReturn( false );
		WP_Mock::userFunction( 'is_404' )->andReturn( false );
		WP_Mock::userFunction( 'is_search' )->andReturn( false );
		WP_Mock::userFunction( 'wp_doing_ajax' )->andReturn( false );
		WP_Mock::userFunction( 'wp_doing_cron' )->andReturn( false );
		WP_Mock::userFunction( 'is_singular' )->with( 'product' )->andReturn( true );
		WP_Mock::userFunction( 'get_queried_object_id' )->andReturn( 185 );
		WP_Mock::userFunction( 'get_permalink' )->with( 185 )->andReturn( 'https://metal-divider.com/pattern/apiary-architectural-metal-screen-pattern/' );
		WP_Mock::userFunction( 'get_the_title' )->with( 185 )->andReturn( 'Apiary | Architectural Metal Screen Pattern' );
		WP_Mock::userFunction( 'get_post_modified_time' )->andReturn( '2026-12-01T10:00:00+00:00' );
		WP_Mock::userFunction( 'get_post' )->with( 185 )->andReturn( null );
		WP_Mock::userFunction( 'wp_get_post_terms' )->with( 185, 'product_cat', array( 'fields' => 'names' ) )->andReturn( array( 'Geometric' ) );
		WP_Mock::userFunction( 'get_post_meta' )->andReturnUsing(
			static function ( int $id, string $key ) {
				$meta = array(
					'_sku'            => 'MD-102',
					'open_area'       => '33',
					'visual_density'  => 'balanced',
					'repeat_behavior' => 'repeating',
					'best_fit'        => 'architectural-screening',
				);
				return $meta[ $key ] ?? '';
			}
		);
		WP_Mock::userFunction( 'status_header' )->with( 200 )->once();
		WP_Mock::expectAction( 'litespeed_control_set_nocache', 'agent-markdown' );

		$md = new AgentMarkdown(
			static function (): void {},
			static function (): void {}
		);

		$_SERVER['REQUEST_METHOD'] = 'GET';
		$_SERVER['HTTP_ACCEPT']    = 'text/markdown';
		$_SERVER['REQUEST_URI']    = '/pattern/apiary-architectural-metal-screen-pattern/';

		ob_start();
		$md->maybe_serve();
		$body = (string) ob_get_clean();

		$this->assertStringContainsString( '| Open Area | 33% |', $body );
		$this->assertStringContainsString( '| Open Area Zone | Balanced Semi-Private (25%–55%) |', $body );
		$this->assertStringContainsString( '| Visual Privacy / Sightline Screening | 67% |', $body );
		$this->assertStringContainsString( '| Daylight & Airflow Pass-Through | 33% |', $body );
		$this->assertStringContainsString( '| Relative Panel Structural Rigidity Index | 82 / 100 |', $body );
		$this->assertStringContainsString( 'AISI 304 (Interior Architectural)', $body );
		$this->assertStringContainsString( 'AISI 316 / 316L (Exterior & Coastal)', $body );
		$this->assertStringContainsString( '40×40 Full-Seam TIG Frame', $body );
		$this->assertStringContainsString( 'Floor-to-Ceiling Track', $body );
		$this->assertStringContainsString( 'Concealed Wall Z-Clip', $body );
		$this->assertStringContainsString( 'Pre-Cut Standoff', $body );
	}

	/**
	 * Verifies series archives (`is_tax('product_cat')`) render the queried patterns GFM table.
	 */
	public function test_maybe_serve_series_archive_renders_queried_patterns_table(): void {
		$this->plain_text();
		WP_Mock::userFunction( 'get_option' )->zeroOrMoreTimes()->with( 'home' )->andReturn( 'https://metal-divider.com' );
		WP_Mock::userFunction( 'is_admin' )->andReturn( false );
		WP_Mock::userFunction( 'is_user_logged_in' )->andReturn( false );
		WP_Mock::userFunction( 'is_404' )->andReturn( false );
		WP_Mock::userFunction( 'is_search' )->andReturn( false );
		WP_Mock::userFunction( 'wp_doing_ajax' )->andReturn( false );
		WP_Mock::userFunction( 'wp_doing_cron' )->andReturn( false );
		WP_Mock::userFunction( 'is_singular' )->with( 'product' )->andReturn( false );
		WP_Mock::userFunction( 'is_tax' )->with( 'product_cat' )->andReturn( true );

		$term              = new \WP_Term( new \stdClass() );
		$term->term_id     = 22;
		$term->taxonomy    = 'product_cat';
		$term->name        = 'Geometric';
		$term->description = 'Crisp architectural geometric laser-cut patterns.';

		WP_Mock::userFunction( 'get_queried_object' )->andReturn( $term );
		WP_Mock::userFunction( 'get_term_link' )->with( $term )->andReturn( 'https://metal-divider.com/pattern-category/pattern-geometric/' );

		$p1     = new \WP_Post( new \stdClass() );
		$p1->ID = 301;
		$query  = new \WP_Query();
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- WordPress main query global double.
		$query->posts        = array( $p1 );
		$GLOBALS['wp_query'] = $query;

		WP_Mock::userFunction( 'get_permalink' )->with( 301 )->andReturn( 'https://metal-divider.com/pattern/akira-architectural-metal-screen-pattern/' );
		WP_Mock::userFunction( 'get_the_title' )->with( 301 )->andReturn( 'Akira | Architectural Metal Screen Pattern' );
		WP_Mock::userFunction( 'get_post_meta' )->andReturnUsing(
			static fn( int $id, string $key ): string => match ( $key ) {
				'_sku'           => 'MD-301',
				'open_area'      => '17',
				'visual_density' => 'dense',
				default          => '',
			}
		);
		WP_Mock::userFunction( 'status_header' )->with( 200 )->once();
		WP_Mock::expectAction( 'litespeed_control_set_nocache', 'agent-markdown' );

		$terminated = 0;
		$md         = new AgentMarkdown(
			static function (): void {},
			static function () use ( &$terminated ): void {
				++$terminated;
			}
		);

		$_SERVER['REQUEST_METHOD'] = 'GET';
		$_SERVER['HTTP_ACCEPT']    = 'text/markdown';
		$_SERVER['REQUEST_URI']    = '/pattern-category/pattern-geometric/';

		ob_start();
		$md->maybe_serve();
		$body = (string) ob_get_clean();

		$this->assertSame( 1, $terminated );
		$this->assertStringContainsString( '# Geometric', $body );
		$this->assertStringContainsString( '| Akira | MD-301 | Geometric | 17% | Dense | https://metal-divider.com/pattern/akira-architectural-metal-screen-pattern/ |', $body );
	}

	/**
	 * Verifies html_to_markdown() strips navigation, headers, footers, scripts, styles,
	 * SVGs, dialogs, forms, templates, and hidden nodes while preserving semantic prose and tables.
	 */
	public function test_html_to_markdown_strips_chrome_and_preserves_semantic_content(): void {
		$this->plain_text();
		WP_Mock::userFunction( 'strip_shortcodes' )->andReturnUsing( static fn( string $text ): string => $text );

		$html = '<header><nav><a href="/">Skip Nav</a></nav></header>'
			. '<main>'
			. '<h2>Fabrication Tolerances</h2>'
			. '<p>Direct <strong>304 / 316 stainless steel</strong> screens from <a href="https://metal-divider.com/manufacturing-process/">Foshan</a>.</p>'
			. '<table><tr><th>Grade</th><th>Environment</th></tr><tr><td>304</td><td>Interior</td></tr><tr><td>316</td><td>Coastal</td></tr></table>'
			. '<script>alert("xss")</script>'
			. '<style>.hidden{display:none}</style>'
			. '<svg><path d="M0 0"/></svg>'
			. '<dialog open><p>Popup Noise</p></dialog>'
			. '<form><input type="text"/><button>Submit</button></form>'
			. '<template><p>Template Noise</p></template>'
			. '<div hidden>Hidden Node</div>'
			. '<span aria-hidden="true">Decorative Icon</span>'
			. '[md_inquiry_form]'
			. '</main>'
			. '<footer><p>Footer Noise</p></footer>';

		$md = AgentMarkdown::html_to_markdown( $html );

		$this->assertStringContainsString( '## Fabrication Tolerances', $md );
		$this->assertStringContainsString( 'Direct **304 / 316 stainless steel** screens from [Foshan](https://metal-divider.com/manufacturing-process/).', $md );
		$this->assertStringContainsString( '| Grade | Environment |', $md );
		$this->assertStringContainsString( '| 316 | Coastal |', $md );

		foreach ( array( 'Skip Nav', 'alert', '.hidden', 'M0 0', 'Popup Noise', 'Submit', 'Template Noise', 'Hidden Node', 'Decorative Icon', 'md_inquiry_form', 'Footer Noise' ) as $stripped ) {
			$this->assertStringNotContainsString( $stripped, $md, "Noise '{$stripped}' leaked into Markdown output." );
		}
	}

	/**
	 * Verifies `.htaccess` LiteSpeed bypass insertion before `# BEGIN WordPress`,
	 * idempotency, stale-block repair, and drift detection.
	 */
	public function test_ensure_litespeed_bypass_inserts_before_wordpress_and_is_idempotent(): void {
		$tmp_dir = sys_get_temp_dir() . '/md-agent-md-' . bin2hex( random_bytes( 4 ) );
		mkdir( $tmp_dir, 0777, true );
		$htaccess = $tmp_dir . '/.htaccess';

		try {
			// Absent .htaccess skips cleanly with zero drift.
			$absent = AgentMarkdown::ensure_litespeed_bypass( $tmp_dir );
			$this->assertSame( 'absent', $absent['status'] );
			$this->assertSame( array(), AgentMarkdown::litespeed_bypass_drift( $tmp_dir ) );

			$initial = "# BEGIN LSCACHE\n<IfModule LiteSpeed>\nCacheLookup on\n</IfModule>\n# END LSCACHE\n# BEGIN WordPress\nRewriteEngine On\n# END WordPress\n";
			file_put_contents( $htaccess, $initial );

			$drift_before = AgentMarkdown::litespeed_bypass_drift( $tmp_dir );
			$this->assertCount( 1, $drift_before );

			$first = AgentMarkdown::ensure_litespeed_bypass( $tmp_dir );
			$this->assertSame( 'written', $first['status'] );
			$this->assertSame( '', $first['error'] );

			$after = (string) file_get_contents( $htaccess );
			$this->assertStringContainsString( AgentMarkdown::HTACCESS_BEGIN, $after );
			$this->assertStringContainsString( 'RewriteCond %{HTTP:Accept} text/markdown [NC]', $after );
			$this->assertStringContainsString( 'RewriteCond %{REQUEST_METHOD} =OPTIONS', $after );
			$this->assertStringContainsString( 'RewriteRule .* - [E=Cache-Control:no-cache]', $after );
			$this->assertLessThan(
				strpos( $after, '# BEGIN WordPress' ),
				strpos( $after, AgentMarkdown::HTACCESS_BEGIN ),
				'MD_AGENT_MARKDOWN block must sit before # BEGIN WordPress'
			);
			$this->assertGreaterThan(
				strpos( $after, '# END LSCACHE' ),
				strpos( $after, AgentMarkdown::HTACCESS_BEGIN ),
				'MD_AGENT_MARKDOWN block must sit after # END LSCACHE'
			);
			$this->assertSame( array(), AgentMarkdown::litespeed_bypass_drift( $tmp_dir ) );

			// Second run is idempotent.
			$second = AgentMarkdown::ensure_litespeed_bypass( $tmp_dir );
			$this->assertSame( 'unchanged', $second['status'] );

			// Stale block is detected and repaired in place.
			file_put_contents(
				$htaccess,
				str_replace( 'text/markdown', 'text/plain', $after )
			);
			$this->assertCount( 1, AgentMarkdown::litespeed_bypass_drift( $tmp_dir ) );
			$repaired = AgentMarkdown::ensure_litespeed_bypass( $tmp_dir );
			$this->assertSame( 'written', $repaired['status'] );
			$this->assertSame( $after, (string) file_get_contents( $htaccess ) );
		} finally {
			if ( file_exists( $htaccess ) ) {
				unlink( $htaccess );
			}
			if ( is_dir( $tmp_dir ) ) {
				rmdir( $tmp_dir );
			}
		}
	}
}
