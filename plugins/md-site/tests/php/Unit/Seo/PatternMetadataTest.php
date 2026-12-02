<?php
/**
 * Tests for PatternMetadata: 19 noisy name cleanups, 6-branch A-F deterministic
 * SEO titles (48-58 chars, 100% unique), and dynamic meta descriptions (140-154 chars,
 * zero fake 0% for "On request" patterns).
 *
 * @package MetalDivider\Site
 */

declare( strict_types = 1 );

namespace MetalDivider\Site\Tests\Unit\Seo;

use MetalDivider\Site\Seo\PatternMetadata;
use MetalDivider\Site\Tests\TestCase;

/**
 * Tests for MetalDivider\Site\Seo\PatternMetadata.
 *
 * @covers \MetalDivider\Site\Seo\PatternMetadata
 */
final class PatternMetadataTest extends TestCase {

	/**
	 * Verifies all 19 historical noisy pattern display names normalize cleanly to 4-20 chars
	 * with zero forbidden material words or third-party store names.
	 */
	public function test_clean_display_name_fixes_all_19_noisy_patterns(): void {
		$this->assertCount( 19, PatternMetadata::CLEAN_NAMES );

		foreach ( PatternMetadata::CLEAN_NAMES as $slug => $expected ) {
			$cleaned = PatternMetadata::clean_display_name( $slug, 'Noisy Corten Decorative Screens Direct | Architectural Metal Screen Pattern' );
			$this->assertSame( $expected, $cleaned, "Unexpected cleaned display name for {$slug}" );
			$this->assertGreaterThanOrEqual( 4, strlen( $cleaned ), "{$slug} cleaned name too short" );
			$this->assertLessThanOrEqual( 20, strlen( $cleaned ), "{$slug} cleaned name too long" );
			$this->assertStringNotContainsStringIgnoringCase( 'corten', $cleaned );
			$this->assertStringNotContainsStringIgnoringCase( 'decorative screens direct', $cleaned );
		}

		// Generic fallback strips pipe suffix and third-party brand tokens without mutating valid names.
		$this->assertSame( 'Agave', PatternMetadata::clean_display_name( 'agave-architectural-metal-screen-pattern', 'Agave | Architectural Metal Screen Pattern' ) );
		$this->assertSame( 'Agave | Architectural Metal Screen Pattern', PatternMetadata::canonical_post_title( 'Agave' ) );

		// Attachment alt cleaner removes third-party store names, Corten mentions, and noisy display prefixes.
		$this->assertSame(
			'Square Rage | Architectural Metal Screen Pattern local installation scene 6',
			PatternMetadata::clean_attachment_alt(
				'square-rage-architectural-metal-screen-pattern',
				'Square Rage',
				'Square Rage Decorative Screens Direct | Architectural Metal Screen Pattern local installation scene 6'
			)
		);
		$this->assertSame(
			'Square Rage pattern render',
			PatternMetadata::clean_attachment_alt(
				'square-rage-architectural-metal-screen-pattern',
				'Square Rage',
				'Square Rage Decorative Screens Direct pattern render'
			)
		);
		$this->assertSame(
			'Indian Nights | Architectural Metal Screen Pattern official installation scene 2',
			PatternMetadata::clean_attachment_alt(
				'indian-nights-architectural-metal-screen-pattern',
				'Indian Nights',
				'Indian Nights Laser Cut Screens | Architectural Metal Screen Pattern official installation scene 2'
			)
		);
	}

	/**
	 * Verifies all six A-F title branches produce exact 48-58 char titles and 140-154 char
	 * descriptions with zero fake 0% for "On request" patterns.
	 */
	public function test_six_branch_seo_title_and_description_formulas(): void {
		$cases = array(
			// Branch A (OA & L<=9).
			array( 'Agave', '28', 'balanced', 'Agave (28%) 304/316 Laser-Cut Screen — MetalDivider' ),
			// Branch B (OA & 10..14).
			array( 'Tree of Life', '27', 'balanced', 'Tree of Life (27%) 304/316 Screen Pattern — MetalDivider' ),
			// Branch C (OA & 15..20).
			array( 'The Intercontinental', '35', 'balanced', 'The Intercontinental (35%) 304/316 Screen — MetalDivider' ),
			// Branch D (On request & L<=10).
			array( 'Atherton', '', 'dense', 'Atherton Custom 304/316 Laser-Cut Screen — MetalDivider' ),
			// Branch E (On request & 11..16).
			array( 'Linear Gradient', '', 'balanced', 'Linear Gradient 304/316 Laser-Cut Pattern — MetalDivider' ),
			// Branch F (On request & 17..20).
			array( 'Forrest Perforated', '', 'dense', 'Forrest Perforated 304/316 Screen Pattern — MetalDivider' ),
		);

		foreach ( $cases as list( $name, $oa, $density, $expected_title ) ) {
			$title = PatternMetadata::build_seo_title( $name, $oa );
			$this->assertSame( $expected_title, $title, "Branch mismatch for {$name}" );
			$tlen = mb_strlen( $title, 'UTF-8' );
			$this->assertGreaterThanOrEqual( 48, $tlen, "Title too short ({$tlen}) for {$name}" );
			$this->assertLessThanOrEqual( 58, $tlen, "Title too long ({$tlen}) for {$name}" );

			$desc = PatternMetadata::build_seo_description( $name, $oa, $density );
			$dlen = mb_strlen( $desc, 'UTF-8' );
			$this->assertGreaterThanOrEqual( 140, $dlen, "Desc too short ({$dlen}) for {$name}: {$desc}" );
			$this->assertLessThanOrEqual( 154, $dlen, "Desc too long ({$dlen}) for {$name}: {$desc}" );
			$this->assertStringContainsString( '304/316', $desc );
			$this->assertStringContainsString( 'Foshan', $desc );
			if ( '' === $oa ) {
				$this->assertStringContainsString( 'custom open area scaled to panel', $desc );
				$this->assertStringNotContainsString( '0% open area', $desc );
			} else {
				$this->assertStringContainsString( $oa . '% open area', $desc );
			}
		}

		// Shipped pattern-summaries.json carries 103 new + 26 repaired = 129 curated summaries.
		$shipped = dirname( __DIR__, 4 ) . '/content/copy/pattern-summaries.json';
		$this->assertCount( 129, PatternMetadata::load_summaries_seed( $shipped ) );
		$this->assertCount( 26, PatternMetadata::load_repaired_summaries_seed( $shipped ) );
	}

	/**
	 * Verifies load_summaries_seed() parses both slug-keyed maps and wrapped pattern lists.
	 */
	public function test_load_summaries_seed_supports_map_and_list_formats(): void {
		$tmp = sys_get_temp_dir() . '/md-summaries-' . uniqid( '', true ) . '.json';
		try {
			file_put_contents(
				$tmp,
				(string) json_encode(
					array(
						'patterns' => array(
							array(
								'slug'    => 'agave-architectural-metal-screen-pattern',
								'summary' => 'Agave delivers balanced daylight filtering in 304/316 stainless steel.',
							),
						),
					)
				)
			);
			$loaded = PatternMetadata::load_summaries_seed( $tmp );
			$this->assertSame(
				array(
					'agave-architectural-metal-screen-pattern' => 'Agave delivers balanced daylight filtering in 304/316 stainless steel.',
				),
				$loaded
			);
		} finally {
			if ( file_exists( $tmp ) ) {
				unlink( $tmp );
			}
		}
	}
}
