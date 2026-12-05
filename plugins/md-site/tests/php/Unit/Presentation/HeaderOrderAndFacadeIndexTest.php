<?php
/**
 * The header's menu order and the facade route list's restored form.
 *
 * @package MetalDivider\Site
 */

declare( strict_types = 1 );

namespace MetalDivider\Site\Tests\Unit\Presentation;

use MetalDivider\Site\Presentation\Templates;
use MetalDivider\Site\Tests\TestCase;

/** The desktop navigation order and the homepage sections it serves.
 *
 * @coversNothing
 */
final class HeaderOrderAndFacadeIndexTest extends TestCase {

	/**
	 * The header partial's source.
	 */
	private function header(): string {
		return (string) file_get_contents( Templates::path( 'partials/header.html', true ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a repository file in a test.
	}

	/**
	 * The home face's source.
	 */
	private function home(): string {
		return (string) file_get_contents( Templates::path( 'home' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a repository file in a test.
	}


	/** The screen gallery and all four open-area entries lead to real archives. */
	public function test_screen_and_pattern_menus_link_to_the_full_catalog(): void {
		$header = $this->header();
		$start  = strpos( $header, 'id="md-mega-screens"' );
		$end    = strpos( $header, 'id="md-mega-pattern"' );
		$this->assertIsInt( $start );
		$this->assertIsInt( $end );
		$this->assertLessThan( (int) $end, (int) $start );
		$screens = substr( $header, (int) $start, (int) $end - (int) $start );
		$this->assertSame( 6, substr_count( $screens, 'class="md-family-card"' ) );
		$this->assertStringContainsString( 'href="/custom-metal-divider-screens/"', $screens );
		$this->assertStringContainsString( '[md_series_nav face="shop"]', $header );
		foreach ( array( 'dense', 'balanced', 'open', 'on-request' ) as $tier ) {
			$this->assertStringContainsString( '[md_open_area_url tier="' . $tier . '"]', $header );
		}
	}

	/** Desktop visitors reach the seven sections in the same order as the mobile directory. */
	public function test_the_desktop_navigation_follows_the_architectural_menu_order(): void {
		$header = $this->header();
		preg_match_all( '~<(?:button|a)\b[^>]*class="md-mast__nav-link"[^>]*>([^<]+)~', $header, $matches );
		$labels = $matches[1];
		$this->assertSame( array( 'Screens', 'Pattern', 'Manufacturing Process', 'Gallery', 'Resources', 'About', 'Contact' ), $labels );
	}

	/** Sheet processes have their own menu, and the eight specification downloads stay on site. */
	public function test_panel_routes_and_engineering_downloads_have_dedicated_menus(): void {
		$header = $this->header();
		preg_match( '~id="md-mega-screens".*?</section>~s', $header, $screens );
		preg_match( '~id="md-mega-process".*?</section>~s', $header, $process );
		preg_match( '~id="md-mega-resources".*?</section>~s', $header, $resources );
		$this->assertNotEmpty( $screens );
		$this->assertNotEmpty( $process );
		$this->assertNotEmpty( $resources );
		foreach ( array( '/laser-cut-panels/', '/perforated-panels/', '/expanded-metal-panels/' ) as $url ) {
			$this->assertStringContainsString( $url, $process[0] );
			$this->assertStringNotContainsString( $url, $screens[0] );
		}
		preg_match_all( '~href="(/wp-content/[^"]+\.pdf)" download~', $resources[0], $files );
		$this->assertCount( 8, array_unique( $files[1] ) );
		$this->assertStringContainsString( '/faqs/', $resources[0] );
		$this->assertStringContainsString( '/blog/', $resources[0] );
	}

	/** Each application index selects its own photograph and pair of buyer questions. */
	public function test_application_routes_pair_a_named_stage_with_each_index(): void {
		$html = $this->home();
		preg_match( '~<section id="home-applications".*?</section>~s', $html, $stage );
		$this->assertNotEmpty( $stage );
		preg_match_all( '~data-folio-trigger="([0-5])"~', $stage[0], $buttons );
		preg_match_all( '~data-folio-backdrop="([0-5])"~', $stage[0], $photos );
		preg_match_all( '~data-folio-panel="([0-5])"~', $stage[0], $panels );
		$this->assertSame( array( '0', '1', '2', '3', '4', '5' ), $buttons[1] );
		$this->assertSame( $buttons[1], $photos[1] );
		$this->assertSame( $buttons[1], $panels[1] );
	}

	/** The photographic filmstrip and the four workshop films follow the actual production order. */
	public function test_the_workshop_filmstrip_follows_the_five_workstations(): void {
		preg_match( '~<div class="md-work-stations">(.*?)</figure>\s*</div>~s', $this->home(), $rail );
		$this->assertNotEmpty( $rail );
		preg_match_all( '~<figcaption><bdi>(\d+)</bdi>\s*([^<]+)</figcaption>~s', $rail[0], $captions );
		$this->assertSame( array( '01', '02', '03', '04', '05' ), $captions[1] );
		$this->assertSame( array( 'Drawing Review', 'Laser Cutting Bay', 'TIG Frame Welding', 'PVD Finish Line', 'Inspection &amp; Crating' ), array_map( 'trim', $captions[2] ) );
		$this->assertSame( 4, substr_count( $rail[0], 'preload="none"' ) );
	}
}
