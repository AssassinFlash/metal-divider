<?php
/**
 * The editorial homepage and its factory evidence.
 *
 * @package MetalDivider\Site
 */

declare( strict_types = 1 );

namespace MetalDivider\Site\Tests\Unit\Presentation;

use MetalDivider\Site\Presentation\Templates;
use MetalDivider\Site\Tests\TestCase;

/**
 * The homepage connects the architectural families, catalog, factory and project desk.
 *
 * @coversNothing
 */
final class HomeRestoredSectionsTest extends TestCase {
	/** The three architectural pages expose their approved full-width covers. */
	public function test_full_width_covers_and_project_controls(): void {
		foreach ( array( 'home', 'custom-screens', 'manufacturing' ) as $face ) {
			$source = (string) file_get_contents( Templates::path( $face ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Repository template.
			$this->assertSame( 1, substr_count( $source, 'data-bleed-hero="true"' ), $face );
			$this->assertSame( 1, substr_count( $source, 'fetchpriority="high"' ), $face );
			$this->assertStringContainsString( 'href="#open-quote"', $source, $face );
		}
	}

	/** Each pre-production decision links to a populated gallery filter beside the drawing brief. */
	public function test_specification_map_connects_the_photographs_decisions_and_drawing_brief(): void {
		$html    = (string) file_get_contents( Templates::path( 'home' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Repository template.
		$gallery = (string) file_get_contents( Templates::path( 'project-gallery' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Repository template.
		preg_match( '~<section id="home-spec-map".*?</section>~s', $html, $section );
		$this->assertNotEmpty( $section );
		preg_match_all( '~<img\b[^>]*\bsrc="/wp-content/uploads/2026/12/([^"]+)-480w\.webp"~', $section[0], $images );
		$this->assertSame( array( 'mfg-02-fiber-laser-sparks', 'mfg-06-tig-frame-craft', 'finish-03-champagne-gold' ), $images[1] );
		preg_match_all( '~<li>([^<]+)</li>~', $section[0], $chips );
		$this->assertSame( array( 'Drawing', 'Grade', 'Finish', 'Packing' ), $chips[1] );
		$this->assertMatchesRegularExpression( '~<a\b[^>]*href="#open-quote"[^>]*data-quote-source="home-spec-map"[^>]*>Send Drawing</a>~', $section[0] );
		preg_match_all( '~<a\b[^>]*href="/project-gallery/#category=([a-z]+)"[^>]*>.*?<h3[^>]*>([^<]+)</h3>.*?</a>~s', $section[0], $cards );
		$this->assertSame( array( 'hospitality', 'commercial', 'workshop', 'commercial' ), $cards[1] );
		$this->assertSame( array( 'Installation and exposure', 'Open area and gauge', 'Finish and grain', 'Frame and fixings' ), $cards[2] );
		foreach ( array_unique( $cards[1] ) as $category ) {
			$this->assertStringContainsString( 'data-filter="' . $category . '"', $gallery );
			$this->assertStringContainsString( 'data-category="' . $category . '"', $gallery );
		}
	}

	/** Each application has its own pair of buyer answers and matched photograph. */
	public function test_application_stage_has_six_photographs_and_twelve_questions(): void {
		$html = (string) file_get_contents( Templates::path( 'home' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Repository template.
		$this->assertSame( 6, substr_count( $html, 'class="md-scene-panel"' ) );
		$this->assertSame( 12, substr_count( $html, 'class="md-scene-answer"' ) );
		foreach ( array( '06', '19', '03', '20', '21', '22' ) as $scene ) {
			$this->assertStringContainsString( '/2026/12/scene-' . $scene . '-', $html );
		}
	}

	/** The three pattern directions stay tied to the live WooCommerce collections. */
	public function test_pattern_directions_use_woo_cards_and_a_drawing_route(): void {
		$html = (string) file_get_contents( Templates::path( 'home' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Repository template.
		foreach ( array( 'moroccan-arabic', 'geometric', 'organic' ) as $series ) {
			$this->assertStringContainsString( '[md_pattern_cards term="pattern-' . $series . '" limit="3"', $html );
		}
		$this->assertStringContainsString( 'Custom CAD', $html );
		$this->assertStringContainsString( 'href="/patterns/"', $html );
	}

	/** All four factory clips remain deferred and all eight specifications download directly. */
	public function test_factory_films_and_engineering_files_are_available(): void {
		$html   = (string) file_get_contents( Templates::path( 'home' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Repository template.
		$plugin = dirname( __DIR__, 4 );
		preg_match_all( '~<video\b([^>]*)>.*?<source src="/wp-content/plugins/md-site/(assets/workshop/[^"]+\.mp4)"~s', $html, $films );
		$this->assertCount( 4, array_unique( $films[2] ) );
		foreach ( $films[2] as $index => $film ) {
			$this->assertFileExists( $plugin . '/' . $film );
			$this->assertStringContainsString( 'muted', $films[1][ $index ] );
			$this->assertStringContainsString( 'preload="none"', $films[1][ $index ] );
		}
		preg_match_all( '~<a class="md-spec-download" href="([^"]+\.pdf)" download~', $html, $docs );
		$this->assertCount( 8, array_unique( $docs[1] ) );
		foreach ( array( 'metal-divider-cad-details.pdf', 'revit-family-guide.pdf' ) as $file ) {
			$this->assertContains( '/wp-content/plugins/md-site/assets/specifications/' . $file, $docs[1] );
			$this->assertSame( '%PDF-', file_get_contents( $plugin . '/assets/specifications/' . $file, false, null, 0, 5 ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Shipped PDF header.
		}
	}
}
