<?php
/**
 * The architectural system pages and the four expanded-mesh specifications.
 *
 * @package MetalDivider\Site
 */

declare( strict_types = 1 );

namespace MetalDivider\Site\Tests\Unit\Presentation;

use MetalDivider\Site\Presentation\Templates;
use MetalDivider\Site\Tests\TestCase;

/**
 * Architectural system and mesh specification contracts.
 *
 * @coversNothing
 */
final class MeshTypesTest extends TestCase {

	/** The four mesh geometries expose their own image, dimensions and native disclosure. */
	public function test_mesh_specs_can_be_read_without_scrolling_a_sticky_stage(): void {
		$html = (string) file_get_contents( Templates::path( 'family-expanded-metal' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Read the shipped template.
		preg_match_all( '~<article class="md-family-mesh-card">(.*?)</article>~s', $html, $cards );
		$this->assertCount( 4, $cards[1] );
		foreach ( array( 'Standard Diamond', 'Hexagonal', 'Micro / Fine', 'Raised Flat' ) as $index => $name ) {
			$card = $cards[1][ $index ];
			$this->assertStringContainsString( '<h3>' . $name . '</h3>', $card );
			$this->assertMatchesRegularExpression( '~<img\b[^>]+src="/wp-content/uploads/[^"]+"~s', $card );
			$this->assertMatchesRegularExpression( '~<details>\s*<summary>[^<]+</summary>\s*<p>[^<]+</p>\s*</details>~s', $card );
		}
		$this->assertStringNotContainsString( 'data-emt-bg', $html );
		$this->assertStringNotContainsString( 'Micro \\/ Fine', $html );
	}

	/** Every system opens the same six engineering sections and keeps its catalog, fixing details and quote form. */
	public function test_all_family_pages_expose_the_six_sections_in_order(): void {
		foreach ( array( 'stainless-steel', 'laser-cut-geometric', 'glass-hybrid', 'chinese-style', 'outdoor-privacy', 'laser-cut-panels', 'perforated-panels', 'expanded-metal' ) as $family ) {
			$html = (string) file_get_contents( Templates::path( 'family-' . $family ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Read the shipped template.
			preg_match_all( '/data-family-section="([^"]+)"/', $html, $sections );
			$this->assertSame( array( 'overview', 'patterns', 'specifications', 'fixings', 'applications', 'inquiry' ), $sections[1], $family );
			$this->assertStringContainsString( '[md_pattern_cards ', $html );
			$this->assertStringContainsString( '[lc_get_partial slug="md-family-fixings"]', $html );
			$this->assertStringContainsString( 'data-form-wrapper', $html );
			$this->assertStringContainsString( 'href="/patterns/"', $html );
			$this->assertDoesNotMatchRegularExpression( '/powder[ -]coat|hot-dip galvanis|Jeddah Coastal Resort|Dubai Hills Mall|Playfair_Display/i', $html );
		}
	}
}
