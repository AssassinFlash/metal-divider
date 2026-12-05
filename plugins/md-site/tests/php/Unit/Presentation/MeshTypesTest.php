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

	/** Each mesh has a selectable scene, unique copy and an always-readable specification. */
	public function test_mesh_scenes_and_specifications_share_the_four_shapes(): void {
		$html = (string) file_get_contents( Templates::path( 'family-expanded-metal' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Read the shipped template.
		preg_match_all( '~<article class="md-family-mesh-card">(.*?)</article>~s', $html, $cards );
		$this->assertCount( 4, $cards[1] );
		foreach ( array( 'Standard Diamond', 'Hexagonal', 'Micro / Fine', 'Raised Flat' ) as $index => $name ) {
			$this->assertStringContainsString( '<h3>' . $name . '</h3>', $cards[1][ $index ] );
			$this->assertStringNotContainsString( '<details', $cards[1][ $index ] );
			foreach ( array( 'data-emt-bg', 'data-emt-nav', 'data-emt-content' ) as $state ) {
				$this->assertSame( 1, substr_count( $html, $state . '="' . $index . '"' ) );
			}
		}
		$this->assertStringContainsString( '1.5–6 mm', $html );
		$this->assertStringNotContainsString( 'Micro \/ Fine', $html );
	}

	/** Each family opens at its cover and exposes its catalog, dedicated FAQ and quote form. */
	public function test_all_family_pages_expose_the_dedicated_sections_in_order(): void {
		foreach ( array( 'stainless-steel', 'laser-cut-geometric', 'glass-hybrid', 'chinese-style', 'outdoor-privacy', 'laser-cut-panels', 'perforated-panels', 'expanded-metal' ) as $family ) {
			$html = (string) file_get_contents( Templates::path( 'family-' . $family ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Read the shipped template.
			preg_match_all( '/data-family-section="([^"]+)"/', $html, $sections );
			$this->assertSame( array( 'overview', 'patterns', 'specifications', 'fixings', 'applications' ), $sections[1], $family );
			$this->assertSame( 1, substr_count( $html, 'data-bleed-hero="true"' ), $family );
			$this->assertStringNotContainsString( 'md-family-study', $html );
			$this->assertStringNotContainsString( 'md-family-questions', $html );
			$this->assertStringContainsString( 'md-family-spec-strip', $html );
			$this->assertStringContainsString( '[md_pattern_cards ', $html );
			$this->assertStringContainsString( '[lc_get_partial slug="md-family-fixings"]', $html );
			$this->assertStringContainsString( 'data-form-wrapper', $html );
			$this->assertStringContainsString( 'href="/patterns/"', $html );
			$this->assertDoesNotMatchRegularExpression( '/powder[ -]coat|hot-dip galvanis|Jeddah Coastal Resort|Dubai Hills Mall|Playfair_Display/i', $html );
		}
	}
}
