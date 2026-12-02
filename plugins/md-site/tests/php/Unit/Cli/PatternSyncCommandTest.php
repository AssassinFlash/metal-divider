<?php
/**
 * Tests for `wp md-site sync-patterns`: 19 noisy name cleanups without touching
 * `post_name`, 146 SEO title/desc synchronization, ACF summary seeding, and `--check`.
 *
 * @package MetalDivider\Site
 */

declare( strict_types = 1 );

namespace MetalDivider\Site\Tests\Unit\Cli;

use MetalDivider\Site\Cli\PatternSyncCommand;
use MetalDivider\Site\Seo\PatternMetadata;
use MetalDivider\Site\Tests\TestCase;
use WP_Mock;
use WP_Post;

/**
 * Tests for MetalDivider\Site\Cli\PatternSyncCommand.
 *
 * @covers \MetalDivider\Site\Cli\PatternSyncCommand
 */
final class PatternSyncCommandTest extends TestCase {

	/**
	 * Verifies sync-patterns cleans noisy display names without altering post_name,
	 * writes deterministic SEO titles/descriptions, seeds ACF summaries, and passes `--check`.
	 */
	public function test_sync_patterns_cleans_noisy_title_seeds_summary_and_passes_check(): void {
		WP_Mock::userFunction( 'current_user_can' )->zeroOrMoreTimes()->with( 'manage_options' )->andReturn( true );

		$post              = new WP_Post( new \stdClass() );
		$post->ID          = 401;
		$post->post_type   = 'product';
		$post->post_status = 'publish';
		$post->post_name   = 'indian-nights-architectural-metal-screen-pattern';
		$post->post_title  = 'Indian Nights Corten | Architectural Metal Screen Pattern';

		$meta = array(
			'_sku'           => 'Indian Nights Corten',
			'open_area'      => '30',
			'visual_density' => 'balanced',
			'summary'        => '',
		);

		$tmp_seed = sys_get_temp_dir() . '/md-sync-seed-' . uniqid( '', true ) . '.json';
		file_put_contents(
			$tmp_seed,
			(string) json_encode(
				array(
					'indian-nights-architectural-metal-screen-pattern' => 'Indian Nights brings dense architectural lattice privacy in 304/316 stainless steel.',
				)
			)
		);

		WP_Mock::userFunction( 'get_posts' )->andReturn( array( $post ) );
		WP_Mock::userFunction( 'get_post_meta' )->andReturnUsing(
			static function ( int $id, string $key ) use ( &$meta ) {
				return 401 === $id ? ( $meta[ $key ] ?? '' ) : '';
			}
		);
		WP_Mock::userFunction( 'update_post_meta' )->andReturnUsing(
			static function ( int $id, string $key, $value ) use ( &$meta ): bool {
				if ( 401 === $id ) {
					$meta[ $key ] = $value;
				}
				return true;
			}
		);
		WP_Mock::userFunction( 'wp_update_post' )->andReturnUsing(
			static function ( array $args ) use ( $post ): int {
				if ( isset( $args['post_title'] ) ) {
					$post->post_title = (string) $args['post_title'];
				}
				return (int) $post->ID;
			}
		);
		WP_Mock::userFunction( 'wp_slash' )->andReturnUsing( static fn( $v ) => $v );
		WP_Mock::userFunction( 'delete_transient' )->andReturn( true );

		try {
			$cmd = new PatternSyncCommand();

			ob_start();
			$cmd->sync_patterns( array(), array( 'summaries' => $tmp_seed ) );
			$run_output = (string) ob_get_clean();

			$this->assertSame( 'indian-nights-architectural-metal-screen-pattern', $post->post_name, 'post_name slug must NEVER change' );
			$this->assertSame( 'Indian Nights | Architectural Metal Screen Pattern', $post->post_title );
			$this->assertSame( 'Indian Nights', $meta['_sku'] );
			$this->assertSame( PatternMetadata::build_seo_title( 'Indian Nights', '30' ), $meta['_seopress_titles_title'] );
			$this->assertSame( PatternMetadata::build_seo_description( 'Indian Nights', '30', 'balanced' ), $meta['_seopress_titles_desc'] );
			$this->assertSame( 'Indian Nights brings dense architectural lattice privacy in 304/316 stainless steel.', $meta['summary'] );
			$this->assertSame( 'field_md_summary', $meta['_summary'] );
			$this->assertStringContainsString( 'wp-cli success: sync-patterns: 1 patterns scanned; titles=1, skus=1, seo_titles=1, seo_descs=1, summaries=1', $run_output );

			// Subsequent `--check` must pass with 0 drift.
			ob_start();
			$cmd->sync_patterns(
				array(),
				array(
					'check'     => true,
					'summaries' => $tmp_seed,
				)
			);
			$check_output = (string) ob_get_clean();
			$this->assertStringContainsString( 'sync-patterns drift: 0 rows across 1 pattern(s).', $check_output );
		} finally {
			if ( file_exists( $tmp_seed ) ) {
				unlink( $tmp_seed );
			}
		}
	}
}
