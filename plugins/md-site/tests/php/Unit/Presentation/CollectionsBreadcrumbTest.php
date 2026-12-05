<?php
/**
 * The collections breadcrumb is legible on the surface it sits on.
 *
 * @package MetalDivider\Site\Tests\Unit\Presentation
 */

namespace MetalDivider\Site\Tests\Unit\Presentation;

use MetalDivider\Site\Presentation\Templates;
use MetalDivider\Site\Tests\TestCase;

/** Typography, surface and focus states for the page and collection breadcrumbs. */
final class CollectionsBreadcrumbTest extends TestCase {

	/** The current collection has stronger contrast than preceding archive links. */
	public function test_collection_links_and_current_page_use_their_own_ink(): void {
		$css = $this->volume();
		foreach ( array( 'clb__list', 'clb__link', 'clb__sep' ) as $selector ) {
			$this->assertMatchesRegularExpression( '/\.' . $selector . '\s*\{[^}]*color:\s*var\(--md-ink-secondary\)/', $css );
		}
		$this->assertMatchesRegularExpression( '/\.clb__current\s*\{[^}]*color:\s*var\(--md-ink-primary\)/', $css );
	}

	/** The breadcrumb paints the approved page surface at either viewport size. */
	public function test_the_trail_band_uses_the_page_color(): void {
		$this->assertMatchesRegularExpression(
			'/\.xo-section\[class\*="__breadcrumb"\]\s*\{[^}]*background-color:\s*var\(--md-bg-page\)/s',
			$this->volume()
		);
	}

	/**
	 * The trail is an eyebrow in the design system's own voice: uppercase
	 * Inter at the small tracked size, a quiet slash between levels, the
	 * current level reading louder than the ones you can click, and gold on
	 * hover — the same words the owner's ruling used (GOAL.md 2026-10-31).
	 */
	public function test_the_trail_reads_as_the_systems_eyebrow(): void {
		$css = $this->volume();

		$this->assertMatchesRegularExpression(
			'/\.breadcrumb__list\s*\{[^}]*text-transform:\s*uppercase/s',
			$css,
			'the trail is an eyebrow: uppercase'
		);
		$this->assertMatchesRegularExpression(
			'/\.breadcrumb__list\s*\{[^}]*letter-spacing:\s*0\.12em/s',
			$css,
			'the eyebrow tracking the site uses elsewhere'
		);
		$this->assertMatchesRegularExpression(
			'/\.breadcrumb__separator::before\s*\{[^}]*content:\s*"\/"/s',
			$css,
			'the separator is a quiet slash, not a chevron icon'
		);
		$this->assertMatchesRegularExpression(
			'/\.breadcrumb__separator svg\s*\{[^}]*display:\s*none/s',
			$css,
			'the converted chevron is retired by the same stylesheet, so fifteen templates need no edit'
		);
		$this->assertMatchesRegularExpression(
			'/\.breadcrumb__item a:hover[^{]*\{[^}]*color:\s*var\(--md-gold-ink\);[^}]*text-decoration:\s*underline/s',
			$css,
			'both colour and underline indicate the hovered link'
		);
		$this->assertMatchesRegularExpression(
			'/\.breadcrumb__item:last-child a[^{]*\{[^}]*color:\s*var\(--md-ink-primary\)/s',
			$css,
			'the current level uses the strongest text colour'
		);
	}

	/**
	 * There is a light variant of the same object, for a face that ever sits on
	 * a pale panel: same metrics, the gold's dark form for the ink (the site's
	 * own `--md-gold-ink` measure), so the shape survives the surface change.
	 */
	public function test_the_trail_has_a_light_variant(): void {
		$css = $this->volume();

		$this->assertStringContainsString( '.md-breadcrumb--light', $css, 'the light variant is declared' );
		$this->assertMatchesRegularExpression(
			'/\.md-breadcrumb--light[^{]*\{[^}]*color:\s*var\(--md-ink-secondary\)/s',
			$css,
			'the light variant inks the trail in deep charcoal'
		);
		$this->assertMatchesRegularExpression(
			'/\.md-breadcrumb--light[^{]*:hover[^{]*\{[^}]*color:\s*var\(--md-gold-ink\);[^}]*text-decoration:\s*underline/s',
			$css,
			'the light hover is the dark gold, past the 4.5:1 floor on a pale panel'
		);
	}

	/** Read the rendered declarations from the breadcrumb volume. */
	private function volume(): string {
		$dir = dirname( (string) ( new \ReflectionClass( Templates::class ) )->getFileName() ) . '/../../content/windpress';
		$css = (string) file_get_contents( $dir . '/breadcrumb.css' ); // phpcs:ignore WordPress.WP.FileSystem.FileGetContents.file_get_contents -- repository file in a test.
		return (string) preg_replace( '/\/\*.*?\*\//s', '', $css );
	}
}
