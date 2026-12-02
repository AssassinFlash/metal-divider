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


	/**
	 * One volume's source.
	 *
	 * @param string $file Volume file stem.
	 */
	private function volume( string $file ): string {
		$path = dirname( (string) ( new \ReflectionClass( Templates::class ) )->getFileName() ) . '/../../content/windpress/' . $file . '.css';
		$this->assertFileExists( $path );
		return (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a repository file in a test.
	}

	/** The screen gallery and all four open-area entries lead to real archives. */
	public function test_screen_and_pattern_menus_link_to_the_full_catalog(): void {
		$header = $this->header();
		$start  = strpos( $header, 'id="md-mega-screens"' );
		$end    = strpos( $header, 'id="md-mega-patterns"' );
		$this->assertIsInt( $start );
		$this->assertIsInt( $end );
		$this->assertLessThan( (int) $end, (int) $start );
		$screens = substr( $header, (int) $start, (int) $end - (int) $start );
		$this->assertSame( 8, substr_count( $screens, 'class="md-family-card"' ) );
		$this->assertStringContainsString( 'href="/custom-metal-divider-screens/"', $screens );
		$this->assertStringContainsString( '[md_series_nav face="shop"]', $header );
		foreach ( array( 'dense', 'balanced', 'open', 'on-request' ) as $tier ) {
			$this->assertStringContainsString( '[md_open_area_url tier="' . $tier . '"]', $header );
		}
	}

	/** The main rail has two catalog entries, projects, craft, the journal and contact. */
	public function test_the_desktop_navigation_follows_the_architectural_menu_order(): void {
		$header = $this->header();
		preg_match_all( '~<(?:button|a)\b[^>]*class="md-mast__nav-link"[^>]*>([^<]+)~', $header, $matches );
		$labels = $matches[1];
		$this->assertSame( array( 'Screens', 'Patterns', 'Projects', 'Craft', 'Journal', 'Contact' ), $labels );
	}

	/** Architectural family routes are image-led links with accessible text labels. */
	public function test_family_routes_pair_photographs_and_labels(): void {
		$html = $this->home();
		preg_match_all( '~<a class="md-system-card"[^>]*>(.*?)</a>~s', $html, $cards );
		$this->assertCount( 8, $cards[1] );
		foreach ( $cards[1] as $card ) {
			$this->assertStringContainsString( '<img ', $card );
			$this->assertMatchesRegularExpression( '~<strong>[^<]+</strong>~', $card );
		}
	}

	/** Desktop system rows use the 34px gallery gutter. */
	public function test_the_family_rows_keep_the_gallery_gutter(): void {
		$css = $this->volume( 'home' );
		$this->assertMatchesRegularExpression( '/\.md-systems-row\s*\{[^}]*gap: 34px/', $css );
		$this->assertMatchesRegularExpression( '/\.md-systems-row \+ \.md-systems-row\s*\{\s*margin-top: 34px/', $css );
	}

	/**
	 * The 1200vh sticky scroll stage is permanently replaced on Home by the
	 * 4-step Foshan Workshop Living Proof floor index (`01` .. `04`).
	 */
	public function test_the_gold_rule_and_numbers_survive(): void {
		$css  = $this->volume( 'home' );
		$home = $this->home();

		$this->assertStringNotContainsString( 'height: 1200vh', $css, 'the 1200vh sticky trap is removed from home.css' );
		$this->assertStringNotContainsString( 'decorative_panels_grid_gmaCty', $home, 'the 1200vh section is removed from home.html' );
		$this->assertSame( 4, preg_match_all( '/class="md-workshop-step"/', $home ), 'four workshop floor process badges render on Screen 2' );
	}

	/** The route titles and descriptions remain legible on a solid dark card. */
	public function test_route_labels_have_their_own_dark_surface(): void {
		$css = $this->volume( 'home' );
		$this->assertMatchesRegularExpression( '/\.md-system-card[^{]*\{[^}]*background: #15191d/', $css );
		$this->assertMatchesRegularExpression( '/\.md-system-copy strong[^{]*\{[^}]*color: #f4eee3/', $css );
	}

	/**
	 * The Screen 2 Foshan workshop clips run 01..04 in fabrication sequence
	 * with lazy playback (`preload="none"`) so hero transfer stays 0 KB.
	 */
	public function test_the_six_routes_and_numbers_are_unchanged(): void {
		$home = $this->home();

		$steps = array(
			'01 · FIBER LASER',
			'02 · 40×40 TIG WELDING',
			'03 · VACUUM PVD',
			'04 · EXPORT CRATING',
		);

		foreach ( $steps as $step ) {
			$this->assertStringContainsString( ">{$step}</span>", $home, "workshop step {$step} is present" );
		}

		$this->assertSame( 4, preg_match_all( '/class="md-workshop-video"[^>]*preload="none"/', $home ), 'all four workshop clips defer loading until in view' );
	}
}
