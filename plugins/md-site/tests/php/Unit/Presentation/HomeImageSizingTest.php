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
		$this->assertStringContainsString( 'sizes="100vw"', $hero[1] );
		$this->assertStringContainsString( 'loading="eager"', $hero[1] );
		$this->assertStringContainsString( 'fetchpriority="high"', $hero[1] );
		$this->assertSame( 1, substr_count( $html, 'fetchpriority="high"' ) );
		foreach ( array( 480, 768, 1024, 1536, 2048 ) as $width ) {
			$this->assertStringContainsString( '-' . $width . 'w.webp ' . $width . 'w', $hero[1] );
		}
	}

	/** System and selected-work photographs declare their grid slot independently of which image is reused. */
	public function test_family_and_case_cards_use_their_actual_grid_widths(): void {
		$html = (string) file_get_contents( Templates::path( 'home' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A repository template.
		preg_match_all( '~<span class="md-system-image"><img([^>]+)>~', $html, $systems );
		preg_match_all( '~<div class="md-ed-work-image"><img([^>]+)>~', $html, $cases );
		$this->assertCount( 8, $systems[1] );
		$this->assertCount( 3, $cases[1] );
		foreach ( array_merge( $systems[1], $cases[1] ) as $index => $attributes ) {
			$this->assertStringContainsString( $index < 2 ? '663px' : '431px', $attributes );
			$this->assertStringContainsString( 'calc(100vw - 40px)', $attributes );
			$this->assertStringContainsString( 'loading="lazy"', $attributes );
			$this->assertMatchesRegularExpression( '/width="\d+"\s+height="\d+"/', $attributes );
		}
	}
}
