<?php
/**
 * Tests for SpecCards: static 1200x630 WebP engineering spec card locator,
 * URL slug extraction, download naming, and 6 low-res OG auto-upgrade rules.
 *
 * @package MetalDivider\Site
 */

declare( strict_types = 1 );

namespace MetalDivider\Site\Tests\Unit\Seo;

use MetalDivider\Site\Seo\SpecCards;
use MetalDivider\Site\Tests\TestCase;
use WP_Mock;
use WP_Post;

/**
 * Tests for MetalDivider\Site\Seo\SpecCards.
 *
 * @covers \MetalDivider\Site\Seo\SpecCards
 */
final class SpecCardsTest extends TestCase {

	/**
	 * Verifies all 146 production spec cards exist on disk under `assets/spec-cards/`
	 * and resolve to clean HTTPS URLs.
	 */
	public function test_all_shipped_spec_cards_resolve_over_https(): void {
		WP_Mock::userFunction( 'get_option' )->zeroOrMoreTimes()->with( 'home' )->andReturn( 'https://metal-divider.com' );

		$cards_dir = SpecCards::plugin_root() . '/' . SpecCards::RELATIVE_DIR;
		$files     = glob( $cards_dir . '/*.webp' );
		$this->assertIsArray( $files );
		$this->assertCount( 146, $files, 'Expected all 146 static WebP engineering spec cards.' );

		$agave_url = SpecCards::url_for_slug( 'agave-architectural-metal-screen-pattern' );
		$this->assertSame(
			'https://metal-divider.com/wp-content/plugins/md-site/assets/spec-cards/agave-architectural-metal-screen-pattern.webp',
			$agave_url
		);

		$this->assertSame(
			'agave-architectural-metal-screen-pattern',
			SpecCards::slug_from_url( 'https://metal-divider.com/de/pattern/agave-architectural-metal-screen-pattern/' )
		);
		$this->assertSame( '', SpecCards::url_for_slug( 'non-existent-pattern-xyz' ) );
	}

	/**
	 * Use the local server's scheme and the public sites' secure origin.
	 *
	 * @dataProvider spec_card_origins
	 * @param string $configured Origin returned by WordPress.
	 * @param string $expected Origin the browser should request.
	 */
	public function test_card_url_uses_the_serving_origin( string $configured, string $expected ): void {
		$slug = 'agave-architectural-metal-screen-pattern';
		$path = '/wp-content/plugins/md-site/' . SpecCards::RELATIVE_DIR . '/' . $slug . '.webp';
		WP_Mock::userFunction( 'plugins_url' )->once()
			->with( SpecCards::RELATIVE_DIR . '/' . $slug . '.webp', SpecCards::plugin_root() . '/md-site.php' )
			->andReturn( $configured . $path );

		$this->assertSame( $expected . $path, SpecCards::url_for_slug( $slug ) );
	}

	/**
	 * Configured and browser-visible origins for each serving environment.
	 *
	 * @return array<string, array{string, string}>
	 */
	public static function spec_card_origins(): array {
		return array(
			'local HTTP' => array( 'http://127.0.0.1:9890', 'http://127.0.0.1:9890' ),
			'production' => array( 'http://metal-divider.com', 'https://metal-divider.com' ),
			'staging'    => array( 'http://staging.metal-divider.com', 'https://staging.metal-divider.com' ),
		);
	}

	/**
	 * Verifies the 6 legacy sub-300px original patterns automatically upgrade their OG
	 * image to the crisp 1200x630 spec card while high-res patterns keep their native photo.
	 */
	public function test_should_upgrade_og_image_for_six_low_res_patterns_and_small_thumbnails(): void {
		$this->assertCount( 6, SpecCards::LOW_RES_OG_SLUGS );

		$atherton            = new WP_Post( new \stdClass() );
		$atherton->ID        = 301;
		$atherton->post_name = 'atherton-architectural-metal-screen-pattern';

		$agave            = new WP_Post( new \stdClass() );
		$agave->ID        = 302;
		$agave->post_name = 'agave-architectural-metal-screen-pattern';

		WP_Mock::userFunction( 'get_post' )->andReturnUsing(
			static fn( int $id ) => match ( $id ) {
				301     => $atherton,
				302     => $agave,
				default => null,
			}
		);
		WP_Mock::userFunction( 'get_post_thumbnail_id' )->with( 302 )->andReturn( 902 );
		WP_Mock::userFunction( 'wp_get_attachment_image_src' )->with( 902, 'full' )->andReturn(
			array( 'https://metal-divider.com/wp-content/uploads/agave.webp', 1600, 1600 )
		);

		$this->assertTrue( SpecCards::should_upgrade_og_image( 301 ) );
		$this->assertFalse( SpecCards::should_upgrade_og_image( 302 ) );
		$this->assertSame( 'atherton-spec-card.webp', SpecCards::download_filename_for_post( 301 ) );
	}
}
