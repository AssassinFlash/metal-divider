<?php
/**
 * Tests for stripping unused core block and Gutenberg styles.
 *
 * @package MetalDivider\Site
 */

declare( strict_types = 1 );

namespace MetalDivider\Site\Tests\Unit\Presentation;

use MetalDivider\Site\Presentation\BlockStyles;
use MetalDivider\Site\Tests\TestCase;
use WP_Mock;

/**
 * Verifies hook wiring, front-end removal of all five unused handles, and
 * preservation in wp-admin, block themes, and editor-styles themes.
 *
 * @covers \MetalDivider\Site\Presentation\BlockStyles
 */
final class BlockStylesTest extends TestCase {

	/**
	 * Registers the head/footer style guards, separate core block assets, and
	 * the WindPress Gutenberg integration kill-switch.
	 */
	public function test_register_attaches_style_guards_and_disables_gutenberg_integration(): void {
		$styles = new BlockStyles();

		WP_Mock::expectActionAdded( 'wp_enqueue_scripts', array( $styles, 'drop_unused_styles' ), 100 );
		WP_Mock::expectActionAdded( 'wp_footer', array( $styles, 'drop_unused_styles' ), 2 );
		WP_Mock::expectFilterAdded( 'should_load_separate_core_block_assets', '__return_true' );
		WP_Mock::expectFilterAdded( 'f!windpress/integration/gutenberg:enabled', '__return_false' );
		WP_Mock::expectFilterAdded( 'f!windpress/integration/livecanvas/compile:get_contents.post_per_page', array( $styles, 'livecanvas_scan_size' ) );

		$styles->register();
		$this->assertSame( 100, $styles->livecanvas_scan_size() );

		$this->assertConditionsMet();
	}

	/**
	 * On the classic front-end theme, all five unused block handles are dequeued
	 * and deregistered.
	 */
	public function test_frontend_classic_theme_drops_all_five_unused_handles(): void {
		WP_Mock::userFunction( 'is_admin' )->once()->andReturn( false );
		WP_Mock::userFunction( 'wp_is_block_theme' )->once()->andReturn( false );
		WP_Mock::userFunction( 'current_theme_supports' )
			->once()
			->with( 'editor-styles' )
			->andReturn( false );

		foreach (
			array(
				'global-styles',
				'wp-global-styles-placeholder',
				'wp-block-library',
				'wp-block-library-theme',
				'classic-theme-styles',
			) as $handle
		) {
			WP_Mock::userFunction( 'wp_dequeue_style' )->once()->with( $handle );
			WP_Mock::userFunction( 'wp_deregister_style' )->once()->with( $handle );
		}

		( new BlockStyles() )->drop_unused_styles();

		$this->assertConditionsMet();
	}

	/**
	 * Admin screens keep block styles untouched so wp-admin and editors stay intact.
	 */
	public function test_admin_keeps_block_styles(): void {
		WP_Mock::userFunction( 'is_admin' )->once()->andReturn( true );
		WP_Mock::userFunction( 'wp_is_block_theme' )->never();
		WP_Mock::userFunction( 'current_theme_supports' )->never();
		WP_Mock::userFunction( 'wp_dequeue_style' )->never();
		WP_Mock::userFunction( 'wp_deregister_style' )->never();

		( new BlockStyles() )->drop_unused_styles();

		$this->assertConditionsMet();
	}

	/**
	 * A block theme depends on WordPress global styles, so they are preserved.
	 */
	public function test_block_theme_keeps_block_styles(): void {
		WP_Mock::userFunction( 'is_admin' )->once()->andReturn( false );
		WP_Mock::userFunction( 'wp_is_block_theme' )->once()->andReturn( true );
		WP_Mock::userFunction( 'current_theme_supports' )->never();
		WP_Mock::userFunction( 'wp_dequeue_style' )->never();
		WP_Mock::userFunction( 'wp_deregister_style' )->never();

		( new BlockStyles() )->drop_unused_styles();

		$this->assertConditionsMet();
	}

	/**
	 * A theme opting into editor-styles reads core block presets, so it keeps them.
	 */
	public function test_editor_styles_theme_keeps_block_styles(): void {
		WP_Mock::userFunction( 'is_admin' )->once()->andReturn( false );
		WP_Mock::userFunction( 'wp_is_block_theme' )->once()->andReturn( false );
		WP_Mock::userFunction( 'current_theme_supports' )
			->once()
			->with( 'editor-styles' )
			->andReturn( true );
		WP_Mock::userFunction( 'wp_dequeue_style' )->never();
		WP_Mock::userFunction( 'wp_deregister_style' )->never();

		( new BlockStyles() )->drop_unused_styles();

		$this->assertConditionsMet();
	}
}
