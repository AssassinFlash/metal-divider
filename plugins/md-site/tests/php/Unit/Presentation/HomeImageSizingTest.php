<?php
/**
 * Responsive image candidates for the homepage at desktop and mobile widths.
 *
 * @package MetalDivider\Site
 */

declare( strict_types = 1 );

namespace MetalDivider\Site\Tests\Unit\Presentation;

use MetalDivider\Site\Presentation\Templates;
use MetalDivider\Site\Tests\TestCase;

/**
 * The hero and the editorial cards request their real display widths.
 *
 * @coversNothing
 */
final class HomeImageSizingTest extends TestCase {
	/** Only the hero image requests high fetch priority, with the full viewport as its slot. */
	public function test_the_hero_uses_its_real_width_ladder_and_leads_the_request_queue(): void {
		$html = (string) file_get_contents( Templates::path( 'home' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A repository template.
		if ( 1 !== preg_match( '~<picture class="md-home-hero-image">\s*<img([^>]+)>~', $html, $hero ) ) {
			$this->fail( 'The homepage hero must have a source image.' );
		}
		$this->assertStringContainsString( 'sizes="(max-width: 680px) max(100vw, 178vh), 100vw"', $hero[1] );
		$this->assertStringContainsString( 'loading="eager"', $hero[1] );
		$this->assertStringContainsString( 'fetchpriority="high"', $hero[1] );
		$this->assertSame( 1, substr_count( $html, 'fetchpriority="high"' ) );
		foreach ( array( 480, 768, 1024, 1536, 2048 ) as $width ) {
			$this->assertStringContainsString( '-' . $width . 'w.webp ' . $width . 'w', $hero[1] );
		}
	}

	/** Paired approval photographs and the peeking gallery rail declare separate widths. */
	public function test_approval_cards_and_gallery_references_use_their_actual_slots(): void {
		$html = (string) file_get_contents( Templates::path( 'home' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Repository template.
		foreach ( array(
			'home-outcomes' => array( 4, '48vw, 100vw' ),
			'home-projects' => array( 7, '40vw, 82vw' ),
		) as $id => $slot ) {
			preg_match( '~<section id="' . $id . '".*?</section>~s', $html, $section );
			$this->assertNotEmpty( $section );
			preg_match_all( '~<img\b[^>]*>~', $section[0], $images );
			$this->assertCount( $slot[0], $images[0] );
			foreach ( $images[0] as $image ) {
				$this->assertStringContainsString( $slot[1], $image );
				$this->assertStringContainsString( 'loading="lazy"', $image );
				$this->assertMatchesRegularExpression( '/width="\d+"\s+height="\d+"/', $image );
			}
		}
	}

	/** The project gallery keeps the next photograph visible at both screen sizes. */
	public function test_project_rail_uses_fixed_fractions_of_the_viewport(): void {
		$volume = dirname( __DIR__, 4 ) . '/content/windpress/home.css';
		$css    = (string) file_get_contents( $volume ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A repository stylesheet.
		$this->assertMatchesRegularExpression( '~\.md-project-track\s*\{\s*grid-auto-columns:\s*39%;~', $css );
		$this->assertMatchesRegularExpression( '~@media\s*\(max-width:\s*680px\)\s*\{(?:(?!@media).)*\.md-project-track\s*\{\s*grid-auto-columns:\s*84%;~s', $css );

		$html    = (string) file_get_contents( Templates::path( 'home' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A repository template.
		$symbols = array(
			'-1' => '←',
			'1'  => '→',
		);
		foreach ( $symbols as $direction => $symbol ) {
			$this->assertMatchesRegularExpression( '~data-showcase-direction="' . $direction . '"[^>]*aria-label="[^"]+"[^>]*><span aria-hidden="true"></span>~', $html );
			$this->assertStringContainsString( '#home-projects [data-showcase-direction="' . $direction . '"] span::before { content: "' . $symbol . '"; }', $css );
		}
	}
}
