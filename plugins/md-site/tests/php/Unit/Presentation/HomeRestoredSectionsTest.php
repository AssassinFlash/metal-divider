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
	/** The homepage exposes all seven bands in the engineering reader's order. */
	public function test_the_homepage_exposes_all_seven_bands(): void {
		$html = (string) file_get_contents( Templates::path( 'home' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A repository template.
		preg_match_all( '/<section\b[^>]*>/', $html, $bands );
		$this->assertCount( 7, $bands[0] );
		foreach ( array( 'md-home-hero', 'screen-systems', 'home-pattern-library', 'home-workshop', 'home-projects', 'specification-library', 'home-project-review' ) as $index => $name ) {
			$this->assertStringContainsString( $name, $bands[0][ $index ] );
		}
		$this->assertStringContainsString( 'href="/inquiry/"', $html );
		$this->assertStringContainsString( 'href="https://wa.me/8613068660419"', $html );
	}

	/** The eight editorial system cards use the canonical, distinct family URLs. */
	public function test_the_systems_fill_two_three_and_three_cards(): void {
		$html = (string) file_get_contents( Templates::path( 'home' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A repository template.
		preg_match_all( '/<div class="md-systems-row md-systems-row--\d">(.+?)<\/div>/s', $html, $rows );
		$routes = array();
		$counts = array();
		foreach ( $rows[1] as $row ) {
			preg_match_all( '/<a class="md-system-card" href="([^"]+)"/', $row, $cards );
			$counts[] = count( $cards[1] );
			$routes   = array_merge( $routes, $cards[1] );
		}
		$this->assertSame( array( 2, 3, 3 ), $counts );
		$this->assertSame(
			array( '/laser-cut-geometric-metal-screens/', '/glass-hybrid-screens/', '/chinese-style-artistic-screens/', '/outdoor-privacy-landscape-screens/', '/stainless-steel-screens/', '/laser-cut-panels/', '/perforated-panels/', '/expanded-metal-panels/' ),
			$routes
		);
	}

	/** Each of the nine catalog tabs resolves four real Woo cards and the complete series archive. */
	public function test_each_series_tab_resolves_its_own_collection(): void {
		$html = (string) file_get_contents( Templates::path( 'home' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A repository template.
		preg_match_all( '/<xo-tabs-trigger\b[^>]*xo-name="home-([^"]+)"/', $html, $triggers );
		preg_match_all( '/<xo-tabs-pane\b[^>]*xo-name="home-([^"]+)"[^>]*>(.*?)<\/xo-tabs-pane>/s', $html, $panes );
		$this->assertSame( array( 'abstract', 'geometric', 'moroccan-arabic', 'organic', 'perforated', 'gradient', 'landscape', 'asian', 'vintage-retro' ), $triggers[1] );
		$this->assertSame( $triggers[1], $panes[1] );
		foreach ( $panes[1] as $index => $series ) {
			$this->assertStringContainsString( '[md_pattern_cards term="pattern-' . $series . '" limit="4"', $panes[2][ $index ] );
			$this->assertStringContainsString( 'href="/pattern-category/pattern-' . $series . '/"', $panes[2][ $index ] );
		}
		$this->assertStringContainsString( 'href="/patterns/"', $html );
	}

	/** The workshop and document links point to the four factory films and eight real engineering publications. */
	public function test_factory_films_and_engineering_files_are_available(): void {
		$html   = (string) file_get_contents( Templates::path( 'home' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A repository template.
		$plugin = dirname( __DIR__, 4 );
		preg_match_all( '/<video\b([^>]*)>.*?<source src="\/wp-content\/plugins\/md-site\/(assets\/workshop\/[^"]+\.mp4)"/s', $html, $films );
		$this->assertCount( 4, array_unique( $films[2] ) );
		foreach ( $films[2] as $index => $film ) {
			$this->assertFileExists( $plugin . '/' . $film );
			$this->assertStringContainsString( 'muted', $films[1][ $index ] );
			$this->assertStringContainsString( 'preload="none"', $films[1][ $index ] );
		}
		$this->assertSame( 6, substr_count( $html, 'class="md-ed-finish md-ed-finish--' ) );
		preg_match_all( '~<a class="md-spec-download" href="([^"]+\.pdf)" download~', $html, $docs );
		$this->assertCount( 8, array_unique( $docs[1] ) );
		foreach ( array( 'metal-divider-cad-details.pdf', 'revit-family-guide.pdf' ) as $file ) {
			$this->assertContains( '/wp-content/plugins/md-site/assets/specifications/' . $file, $docs[1] );
			$this->assertSame( '%PDF-', file_get_contents( $plugin . '/assets/specifications/' . $file, false, null, 0, 5 ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- The shipped PDF header.
		}
	}

	/** Selected work distinguishes factory photography from architectural visualizations. */
	public function test_selected_work_links_directly_to_the_matching_gallery_cases(): void {
		$html = (string) file_get_contents( Templates::path( 'home' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A repository template.
		preg_match_all( '~<a class="md-ed-work" href="/project-gallery/#category=([^&]+)&amp;project=([^"]+)">(.*?)</a>~s', $html, $cards );
		$this->assertSame( array( 'hospitality', 'workshop', 'commercial' ), $cards[1] );
		$gallery = (string) file_get_contents( Templates::path( 'project-gallery' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A repository template.
		foreach ( $cards[2] as $index => $slug ) {
			$this->assertStringContainsString( 'data-project="' . $slug . '"', $gallery );
			$this->assertStringContainsString( 'workshop' === $cards[1][ $index ] ? 'Workshop photograph' : 'Specification visualization', $cards[3][ $index ] );
		}
	}
}
