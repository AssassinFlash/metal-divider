<?php
/**
 * Configures WordPress and WindPress styles for the LiveCanvas presentation.
 *
 * @package MetalDivider\Site
 */

declare( strict_types = 1 );

namespace MetalDivider\Site\Presentation;

/**
 * The presentation layer is LiveCanvas markup plus WindPress compiled CSS; the
 * active theme is a classic child theme with no `theme.json` and no
 * `editor-styles` support. WordPress still prints its global preset cascade and
 * core block stylesheets on every page even though zero templates consume them.
 *
 * Core enqueues `global-styles` twice (`wp_enqueue_scripts` and `wp_footer` at
 * priority 1 for classic themes), so the dequeue runs on both hooks.
 */
final class BlockStyles {

	/**
	 * Core enqueues `global-styles` a second time on `wp_footer` at priority 1.
	 */
	private const CORE_FOOTER_PRIORITY = 1;

	/**
	 * Block and classic-theme stylesheet handles unused by LiveCanvas + WindPress.
	 *
	 * @var list<string>
	 */
	public const UNUSED_HANDLES = array(
		'global-styles',
		'wp-global-styles-placeholder',
		'wp-block-library',
		'wp-block-library-theme',
		'classic-theme-styles',
	);

	/**
	 * Registers front-end style guards and disables WindPress's Gutenberg integration.
	 */
	public function register(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'drop_unused_styles' ), 100 );
		add_action( 'wp_footer', array( $this, 'drop_unused_styles' ), self::CORE_FOOTER_PRIORITY + 1 );
		add_filter( 'should_load_separate_core_block_assets', '__return_true' );
		add_filter( 'f!windpress/integration/gutenberg:enabled', '__return_false' );
		add_filter( 'f!windpress/integration/livecanvas/compile:get_contents.post_per_page', array( $this, 'livecanvas_scan_size' ) );
	}

	/**
	 * Scan the LiveCanvas templates and partials together. Their rendered markup
	 * exceeds the host's Memcached item limit for a paginated build checkpoint.
	 */
	public function livecanvas_scan_size(): int {
		return 100;
	}

	/**
	 * Dequeues and deregisters unused core block stylesheets on the public front-end.
	 *
	 * Admin screens, block themes, and themes opting into `editor-styles` keep
	 * the default WordPress styles intact.
	 */
	public function drop_unused_styles(): void {
		if (
			is_admin()
			|| ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() )
			|| ( function_exists( 'current_theme_supports' ) && current_theme_supports( 'editor-styles' ) )
		) {
			return;
		}

		foreach ( self::UNUSED_HANDLES as $handle ) {
			wp_dequeue_style( $handle );
			wp_deregister_style( $handle );
		}
	}
}
