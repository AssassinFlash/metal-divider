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

	/** The five-stage process signs off the mesh sample before slit-and-stretch production. */
	public function test_expanded_mesh_process_matches_the_forming_route(): void {
		$html = (string) file_get_contents( Templates::path( 'family-expanded-metal' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Read the shipped template.
		preg_match( '~<section\b[^>]*id="expanded-process-[^"]+"[^>]*>.*?</section>~s', $html, $section );
		$this->assertNotEmpty( $section );
		preg_match_all( '~<article\b[^>]*data-ep-panel="([1-5])"[^>]*>(.*?)</article>~s', $section[0], $panels );
		$this->assertSame( array( '1', '2', '3', '4', '5' ), $panels[1] );
		foreach ( array( 'doc-cad-blueprints-01', 'doc-spec-binder-02', 'mfg-04-expanded-metal-mesh', 'mfg-07-deburred-protective-film', 'mfg-08-qc-packing-wooden-crate' ) as $index => $image ) {
			$this->assertStringContainsString( '/2026/12/' . $image . '-1024w.webp', $panels[2][ $index ] );
		}
		$this->assertSame( 2, substr_count( $section[0], '>Slit-and-stretch forming<' ) );
		$this->assertDoesNotMatchRegularExpression( '/punch(?:ed|ing| force)|turret|hole spacing/i', $section[0] );
	}

	/** Five distinct, manually browsable applications link to their matching gallery photographs. */
	public function test_expanded_applications_rail_has_five_photographs_and_manual_controls(): void {
		$html    = (string) file_get_contents( Templates::path( 'family-expanded-metal' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Read the shipped template.
		$gallery = (string) file_get_contents( Templates::path( 'project-gallery' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Read the shipped template.
		$css     = (string) file_get_contents( dirname( __DIR__, 4 ) . '/content/windpress/family-expanded-metal.css' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Read the shipped stylesheet.
		preg_match( '~<section\b[^>]*data-section-name="expanded-applications"[^>]*>.*?</section>~s', $html, $section );
		$this->assertNotEmpty( $section );
		$this->assertStringContainsString( 'data-showcase-track', $section[0] );
		$this->assertStringContainsString( 'tabindex="0"', $section[0] );
		$this->assertSame( 2, substr_count( $section[0], 'aria-controls="expanded-application-track"' ) );
		foreach ( array( '-1', '1' ) as $direction ) {
			$this->assertStringContainsString( 'data-showcase-direction="' . $direction . '"', $section[0] );
		}
		preg_match_all( '~<a\b[^>]*href="/project-gallery/#project=([^"]+)"[^>]*>\s*<img\b[^>]*src="/wp-content/uploads/2026/12/([^"]+)-\d+w\.webp".*?<h3>([^<]+)</h3>.*?</a>~s', $section[0], $cards );
		$this->assertSame( array( 'Hotel Lobby', 'Stair Balustrade', 'Facade Cladding', 'Office Partition', 'Ceiling Rafts' ), $cards[3] );
		$this->assertCount( 5, array_unique( $cards[1] ) );
		$this->assertSame( $cards[1], $cards[2] );
		foreach ( $cards[1] as $photograph ) {
			$this->assertStringContainsString( 'data-project="' . $photograph . '"', $gallery );
		}
		$this->assertStringNotContainsString( 'Hover to pause', $section[0] );
		$this->assertStringNotContainsString( '@keyframes expanded-marquee', $css );
		$this->assertStringContainsString( 'scroll-snap-type: x mandatory', $css );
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
