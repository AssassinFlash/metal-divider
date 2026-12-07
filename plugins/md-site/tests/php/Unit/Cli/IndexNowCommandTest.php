<?php
/**
 * Unit tests for `wp md-site indexnow key` and `wp md-site indexnow submit`.
 *
 * @package MetalDivider\Site
 */

declare( strict_types = 1 );

namespace MetalDivider\Site\Tests\Unit\Cli;

use MetalDivider\Site\Cli\IndexNowCommand;
use MetalDivider\Site\Seo\BlogState;
use MetalDivider\Site\Seo\IndexNow;
use MetalDivider\Site\Tests\TestCase;
use WP_Mock;
use WP_Post;
use WP_Term;

/**
 * Tests for MetalDivider\Site\Cli\IndexNowCommand.
 *
 * @covers \MetalDivider\Site\Cli\IndexNowCommand
 */
final class IndexNowCommandTest extends TestCase {

	/**
	 * Verifies `wp md-site indexnow key` outputs the validated 32-hex key and keyLocation URL.
	 */
	public function test_key_outputs_key_and_key_location(): void {
		$key = 'f0e1d2c3b4a5968778695a4b3c2d1e0f';

		WP_Mock::userFunction( 'get_option' )->andReturnUsing(
			static fn( string $name ) => match ( $name ) {
				IndexNow::OPTION_KEY => $key,
				'home'               => 'https://metal-divider.com',
				default              => false,
			}
		);

		ob_start();
		( new IndexNowCommand() )->key( array(), array() );
		$output = (string) ob_get_clean();

		$this->assertStringContainsString( 'wp-cli log: key: ' . $key, $output );
		$this->assertStringContainsString( 'wp-cli log: keyLocation: https://metal-divider.com/' . $key . '.txt', $output );
		$this->assertStringContainsString( 'wp-cli success: IndexNow key ready.', $output );
	}

	/**
	 * Verifies `wp md-site indexnow submit --dry-run` collects home, 9 languages,
	 * 8 family pages × 9, /patterns/ × 9, series, and limited patterns without HTTP calls.
	 */
	public function test_submit_dry_run_collects_urls_without_posting(): void {
		$key = 'f0e1d2c3b4a5968778695a4b3c2d1e0f';

		WP_Mock::userFunction( 'get_option' )->andReturnUsing(
			static fn( string $name ) => match ( $name ) {
				IndexNow::OPTION_KEY => $key,
				'home'               => 'https://metal-divider.com',
				default              => false,
			}
		);
		WP_Mock::userFunction( 'get_page_by_path' )->andReturn( null );

		$term           = new WP_Term( new \stdClass() );
		$term->term_id  = 10;
		$term->taxonomy = 'product_cat';
		$term->slug     = 'pattern-geometric';
		WP_Mock::userFunction( 'get_terms' )->andReturn( array( $term ) );
		WP_Mock::userFunction( 'get_term_link' )->andReturn( 'https://metal-divider.com/pattern-category/pattern-geometric/' );

		$p1     = new WP_Post( new \stdClass() );
		$p1->ID = 501;
		$p2     = new WP_Post( new \stdClass() );
		$p2->ID = 502;
		WP_Mock::userFunction( 'get_posts' )->andReturn( array( $p1, $p2 ) );
		WP_Mock::userFunction( 'get_permalink' )->andReturnUsing(
			static fn( int $id ): string => 'https://metal-divider.com/pattern/p-' . $id . '/'
		);
		WP_Mock::userFunction( 'wp_remote_post' )->never();

		$cmd  = new IndexNowCommand();
		$urls = $cmd->collect_urls( 1 );

		// 9 roots + 9 /patterns/ + (8 family pages × 9 = 72) + 1 English series (without WPML) + 1 pattern = 92.
		$this->assertCount( 92, $urls );
		$this->assertContains( 'https://metal-divider.com/', $urls );
		$this->assertContains( 'https://metal-divider.com/ar/', $urls );
		$this->assertContains( 'https://metal-divider.com/de/laser-cut-panels/', $urls );
		$this->assertContains( 'https://metal-divider.com/zh/patterns/', $urls );
		$this->assertContains( 'https://metal-divider.com/pattern-category/pattern-geometric/', $urls );
		$this->assertContains( 'https://metal-divider.com/pattern/p-501/', $urls );
		$this->assertNotContains( 'https://metal-divider.com/pattern/p-502/', $urls );

		ob_start();
		$cmd->submit(
			array(),
			array(
				'batch-size'     => 50,
				'limit-patterns' => 1,
				'dry-run'        => true,
			)
		);
		$output = (string) ob_get_clean();

		$this->assertStringContainsString( 'wp-cli log: urls: 92 (batch size 50 -> 2 batch(es))', $output );
		$this->assertStringContainsString( 'wp-cli success: Dry run complete: 92 URL(s) ready in 2 batch(es).', $output );
	}

	/**
	 * Verifies live `wp md-site indexnow submit` dispatches JSON batches and succeeds on HTTP 200.
	 */
	public function test_submit_posts_batches_and_succeeds_on_200(): void {
		$key = 'f0e1d2c3b4a5968778695a4b3c2d1e0f';

		WP_Mock::userFunction( 'get_option' )->andReturnUsing(
			static fn( string $name ) => match ( $name ) {
				IndexNow::OPTION_KEY => $key,
				'home'               => 'https://metal-divider.com',
				default              => false,
			}
		);
		WP_Mock::userFunction( 'get_page_by_path' )->andReturn( null );
		WP_Mock::userFunction( 'get_terms' )->andReturn( array() );
		WP_Mock::userFunction( 'update_option' )->andReturn( true );
		WP_Mock::userFunction( 'wp_json_encode' )->andReturnUsing(
			static fn( $data, $flags = 0 ) => (string) json_encode( $data, $flags )
		);
		WP_Mock::userFunction( 'is_wp_error' )->andReturn( false );
		WP_Mock::userFunction( 'wp_remote_post' )->twice()->andReturn( array( 'response' => array( 'code' => 200 ) ) );
		WP_Mock::userFunction( 'wp_remote_retrieve_response_code' )->twice()->andReturn( 200 );

		ob_start();
		( new IndexNowCommand() )->submit(
			array(),
			array(
				'batch-size'     => 50,
				'limit-patterns' => 0,
			)
		);
		$output = (string) ob_get_clean();

		$this->assertStringContainsString( 'wp-cli log: batch 1: 50 URL(s) -> HTTP 200', $output );
		$this->assertStringContainsString( 'wp-cli log: batch 2: 40 URL(s) -> HTTP 200', $output );
		$this->assertStringContainsString( 'wp-cli success: Submitted 90 URL(s) across 2 batch(es) to IndexNow.', $output );
	}

	/**
	 * Verifies `--all` collects all 18 indexable core pages × 9, series, and all published patterns
	 * across all 9 languages while excluding `/blog/` and `/inquiry/thank-you/`.
	 */
	public function test_collect_urls_all_mode_covers_18_core_pages_and_all_9_language_patterns(): void {
		WP_Mock::userFunction( 'get_option' )->andReturnUsing(
			static fn( string $name ) => 'home' === $name ? 'https://metal-divider.com' : false
		);
		WP_Mock::userFunction( 'get_page_by_path' )->andReturn( null );
		WP_Mock::userFunction( 'get_terms' )->andReturn( array() );

		$p1            = new WP_Post( new \stdClass() );
		$p1->ID        = 601;
		$p1->post_name = 'agave-architectural-metal-screen-pattern';
		WP_Mock::userFunction( 'get_posts' )->andReturn( array( $p1 ) );
		WP_Mock::userFunction( 'get_permalink' )->with( 601 )->andReturn( 'https://metal-divider.com/pattern/agave-architectural-metal-screen-pattern/' );

		$urls = ( new IndexNowCommand() )->collect_urls( 1, true );

		// 18 core pages × 9 = 162 + 1 pattern × 9 = 171 URLs.
		$this->assertCount( 171, $urls );
		$this->assertContains( 'https://metal-divider.com/manufacturing-process/', $urls );
		$this->assertContains( 'https://metal-divider.com/de/about-us/', $urls );
		$this->assertContains( 'https://metal-divider.com/ar/privacy/', $urls );
		$this->assertContains( 'https://metal-divider.com/pattern/agave-architectural-metal-screen-pattern/', $urls );
		$this->assertContains( 'https://metal-divider.com/zh/pattern/agave-architectural-metal-screen-pattern/', $urls );
		$this->assertNotContains( 'https://metal-divider.com/blog/', $urls );
		$this->assertNotContains( 'https://metal-divider.com/inquiry/thank-you/', $urls );
	}

	/**
	 * Verifies `wp md-site indexnow status` outputs key status and logged runs.
	 */
	public function test_status_outputs_key_state_and_logged_runs(): void {
		$key = 'f0e1d2c3b4a5968778695a4b3c2d1e0f';

		WP_Mock::userFunction( 'get_option' )->andReturnUsing(
			static fn( string $name ) => match ( $name ) {
				IndexNow::OPTION_KEY => $key,
				IndexNow::LOG_OPTION => array(
					array(
						'ts'         => '2026-12-04T10:00:00Z',
						'trigger'    => 'cli:all',
						'urls'       => 1557,
						'batches'    => 32,
						'ok_batches' => 32,
						'statuses'   => array( 200 ),
					),
				),
				default              => false,
			}
		);

		ob_start();
		( new IndexNowCommand() )->status( array(), array() );
		$output = (string) ob_get_clean();

		$this->assertStringContainsString( 'wp-cli log: key_configured: yes', $output );
		$this->assertStringContainsString( 'trigger=cli:all urls=1557 batches=32/32 ok', $output );
		$this->assertStringContainsString( 'wp-cli success: IndexNow status read.', $output );
	}

	/**
	 * Verifies `collect_urls()` appends `/blog/`, non-empty categories, and published posts
	 * across all 9 languages once `BlogState::has_published_posts()` is true.
	 */
	public function test_collect_urls_includes_blog_categories_and_posts_when_published(): void {
		BlogState::force_for_tests( true );
		try {
			WP_Mock::userFunction( 'get_option' )->andReturnUsing(
				static fn( string $name ) => 'home' === $name ? 'https://metal-divider.com' : false
			);
			WP_Mock::userFunction( 'get_page_by_path' )->andReturn( null );

			$cat           = new WP_Term( new \stdClass() );
			$cat->term_id  = 31;
			$cat->taxonomy = 'category';
			$cat->slug     = 'materials-finishes';
			$cat->count    = 1;

			WP_Mock::userFunction( 'get_terms' )->andReturnUsing(
				static fn( array $args ) => 'category' === ( $args['taxonomy'] ?? '' ) ? array( $cat ) : array()
			);
			WP_Mock::userFunction( 'get_term_link' )->andReturn( '' );

			$post            = new WP_Post( new \stdClass() );
			$post->ID        = 901;
			$post->post_type = 'post';
			$post->post_name = '304-vs-316-stainless-steel-architectural-screens';

			WP_Mock::userFunction( 'get_posts' )->andReturnUsing(
				static fn( array $args ) => 'post' === ( $args['post_type'] ?? '' ) ? array( $post ) : array()
			);
			WP_Mock::userFunction( 'get_permalink' )->andReturn( '' );

			$urls = ( new IndexNowCommand() )->collect_urls( 0 );

			$this->assertContains( 'https://metal-divider.com/blog/', $urls );
			$this->assertContains( 'https://metal-divider.com/ar/blog/', $urls );
			$this->assertContains( 'https://metal-divider.com/category/materials-finishes/', $urls );
			$this->assertContains( 'https://metal-divider.com/de/category/materials-finishes-de/', $urls );
			$this->assertContains( 'https://metal-divider.com/blog/304-vs-316-stainless-steel-architectural-screens/', $urls );
			$this->assertContains( 'https://metal-divider.com/zh/blog/304-vs-316-stainless-steel-architectural-screens/', $urls );
		} finally {
			BlogState::force_for_tests( null );
		}
	}
}
