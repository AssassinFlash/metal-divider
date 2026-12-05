<?php
/**
 * Tests for the pattern library's tab strip wiring.
 *
 * @package MetalDivider\Site
 */

declare( strict_types = 1 );

namespace MetalDivider\Site\Tests\Unit\Presentation;

use MetalDivider\Site\Presentation\Templates;
use MetalDivider\Site\Tests\TestCase;

/**
 * The custom-screens pattern library shipped four tab panels and no
 * behaviour bound to them: `md-chrome.js` implemented the WAI-ARIA tabs
 * pattern for the converted `<xo-tabs>` elements only, so the
 * `data-tab`/`data-panel` vocabulary on this page was inert and three of the
 * four panels could never be shown.
 *
 * A unit test cannot press a key, so these hold the invariants the fix
 * depends on — the template keeps its buttons and panels paired, and the
 * runtime still binds that vocabulary through the same single engine as the
 * `<xo-tabs>` strip. Real-browser evidence for the behaviour itself is
 * recorded in the handoff; these are the guards that catch a regression in
 * the wiring without a browser.
 *
 * @coversNothing
 */
final class PatternTabsTest extends TestCase {

	/** The four custom screen pattern directions select the corresponding WooCommerce grids. */
	public function test_the_tab_buttons_and_panels_stay_paired(): void {
		preg_match( '~<section id="patterns".*?</section>~s', $this->template( 'custom-screens' ), $section );
		$this->assertNotEmpty( $section );
		preg_match_all( '/data-folio-trigger="(\d+)"/', $section[0], $buttons );
		preg_match_all( '/data-folio-panel="(\d+)"/', $section[0], $panels );
		$this->assertSame( array( '0', '1', '2', '3' ), $buttons[1] );
		$this->assertSame( $buttons[1], $panels[1] );
		preg_match_all( '~class="md-custom-family-note".*?href="/pattern-category/([^/]+)/"~s', $section[0], $families );
		$this->assertSame( array( 'pattern-geometric', 'pattern-moroccan-arabic', 'pattern-organic', 'pattern-vintage-retro' ), $families[1] );
	}

	/**
	 * Each panel's pattern grid is rendered from WooCommerce, not from a
	 * list in the template: the fix must not have reintroduced a static
	 * card source while it made the panels reachable.
	 */
	public function test_each_panel_renders_its_cards_from_woocommerce(): void {
		$html = $this->template( 'custom-screens' );

		$this->assertSame(
			4,
			substr_count( $html, '[md_pattern_tiles' ),
			'one tiles call per panel'
		);
		$this->assertSame(
			4,
			substr_count( $html, '[md_pattern_group_count' ),
			'one live count per tab badge'
		);
		$this->assertStringNotContainsString( 'class="pattern-item"' . "\n", $html, 'no hand-written card carries the grid class' );
	}

	/**
	 * The runtime binds the page's vocabulary from the same engine that
	 * serves `<xo-tabs>` — one `bindTabSet`, called by both discovery
	 * passes. A second tab implementation would show up as a second
	 * definition.
	 */
	/** The converted, architectural and method strips share the same keyboard navigation. */
	public function test_one_tab_engine_serves_every_vocabulary(): void {
		$js = $this->runtime();
		$this->assertSame( 1, substr_count( $js, 'function bindTabSet(' ) );
		foreach ( array( 'setupTabs', 'setupFolioTabs', 'setupDeadTabFamilies' ) as $function ) {
			preg_match( '/function ' . $function . '\(\).*?(?=\n  function )/s', $js, $definition );
			$this->assertNotEmpty( $definition );
			$this->assertStringContainsString( 'bindTabSet(', $definition[0] );
		}
	}

	/**
	 * The accessibility contract the fix is for: roles, selection state and
	 * the roving tabindex are applied by the runtime, and the generated ids
	 * are namespaced per tab set so two strips on one page cannot collide.
	 */
	public function test_the_runtime_applies_the_tabs_pattern(): void {
		$js = $this->runtime();

		foreach ( array( 'aria-selected', 'aria-controls', 'aria-labelledby', 'tabpanel', 'tablist', 'role' ) as $attribute ) {
			$this->assertStringContainsString( $attribute, $js, "the runtime sets {$attribute}" );
		}
		$this->assertStringContainsString( 'ArrowRight', $js );
		$this->assertStringContainsString( 'ArrowLeft', $js );
		$this->assertStringContainsString( 'Home', $js );
		$this->assertStringContainsString( 'End', $js );
		$this->assertStringContainsString( "'md-tab-' + serial", $js, 'ids are namespaced per tab set' );
	}

	/**
	 * The pattern library's per-tile preview is bound: the tiles carry a
	 * focusable preview control and a full dialog, and shipping either
	 * without behaviour leaves a dead tab stop behind every card.
	 */
	public function test_the_tile_preview_is_bound(): void {
		$js = $this->runtime();

		$this->assertStringContainsString( "querySelectorAll('[data-pattern-preview]')", $js );
		$this->assertStringContainsString( '[data-pattern-lightbox]', $js );
		$this->assertStringContainsString( 'setupPatternLightbox();', $js, 'and it is actually wired into start()' );
	}

	/**
	 * A closed dialog is out of the tab order.
	 *
	 * The volume hides the closed lightbox with opacity alone, so its close
	 * button, arrows and thumbnails stay focusable — 195 of them across the
	 * page — and Tab walked into a surface marked aria-hidden and announced
	 * nothing. The runtime must therefore take the closed dialog out of the
	 * tab order with `inert` and restore it when the dialog opens.
	 */
	public function test_a_closed_dialog_is_removed_from_the_tab_order(): void {
		$js = $this->runtime();

		// Sliced to the pattern lightbox's own pass. Counting the string across
		// the whole file used to work only because nothing else in the runtime
		// used that helper name; the landing page's application lightboxes now
		// do, and their count is their business, not this dialog's.
		$start = strpos( $js, 'function setupPatternLightbox()' );
		$this->assertNotFalse( $start, 'the pattern lightbox pass exists' );
		$end  = strpos( $js, "\n  function ", (int) $start + 10 );
		$body = false === $end ? $js : substr( $js, (int) $start, (int) $end - (int) $start );

		$this->assertSame( 2, substr_count( $body, 'setClosed(true);' ), 'closed on init and on every close' );
		$this->assertStringContainsString( "lightbox.setAttribute('inert', '')", $body, 'the closed dialog is inert' );
		$this->assertStringContainsString( "lightbox.removeAttribute('inert')", $body, 'and the open one is not' );
	}

	/**
	 * A template's source.
	 *
	 * @param string $file The template file stem.
	 */
	private function template( string $file ): string {
		$path = Templates::path( $file );
		$this->assertFileExists( $path );
		return (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a repository file in a test.
	}

	/**
	 * The chrome runtime's source.
	 */
	private function runtime(): string {
		$path = dirname( __DIR__, 4 ) . '/assets/js/md-chrome.js';
		$this->assertFileExists( $path );
		return (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a repository file in a test.
	}
}
