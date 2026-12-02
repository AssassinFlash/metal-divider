<?php
/**
 * Vertical rhythm, directional hero shading and inquiry-desk proportions.
 *
 * @package MetalDivider\Site
 */

declare( strict_types = 1 );

namespace MetalDivider\Site\Tests\Unit\Presentation;

use MetalDivider\Site\Presentation\Templates;
use MetalDivider\Site\Tests\TestCase;

/**
 * Desktop and mobile measurements of the architectural page layouts.
 *
 * @coversNothing
 */
final class HomeVerticalRhythmTest extends TestCase {
	/** The hero keeps a clear photograph, a comfortable text stage and four factory facts. */
	public function test_the_hero_and_ledger_share_the_approved_scale(): void {
		$html = (string) file_get_contents( Templates::path( 'home' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A repository template.
		$css  = (string) file_get_contents( dirname( __DIR__, 4 ) . '/content/windpress/home.css' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A repository stylesheet.
		$this->assertStringContainsString( 'min-height: 840px', $css );
		$this->assertStringContainsString( 'padding-block: 148px 116px', $css );
		$this->assertStringContainsString( 'linear-gradient(90deg', $css );
		$this->assertMatchesRegularExpression( '/\[dir="rtl"\] \.md-home-hero::before\s*\{[^}]*linear-gradient\(270deg/', $css );
		$this->assertSame( 4, substr_count( $html, '<dt>' ) );
	}

	/** Regular and closing sections follow the three approved desktop and mobile spacings. */
	public function test_sections_use_the_architectural_spacing_scale(): void {
		$css = (string) file_get_contents( dirname( __DIR__, 4 ) . '/content/windpress/home.css' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A repository stylesheet.
		$this->assertMatchesRegularExpression( '/\.md-ed-band\s*\{\s*padding-block: 140px/', $css );
		$this->assertMatchesRegularExpression( '/\.md-ed-band--tight\s*\{\s*padding-block: 108px/', $css );
		$this->assertMatchesRegularExpression( '/@media\(max-width:680px\)\s*\{\s*\.md-ed-band\s*\{\s*padding-block: 56px/', $css );
		$this->assertMatchesRegularExpression( '/\.md-ed-head\s*\{[^}]*margin-bottom: 60px/', $css );
		$this->assertMatchesRegularExpression( '/\.md-ed-closing\s*\{[^}]*grid-template-columns: 7fr 5fr/', $css );
	}

	/** Clients can use the full form, review the five workshop steps and reach the centered receipt. */
	public function test_inquiry_desk_and_receipt_preserve_the_approved_proportions(): void {
		$html = (string) file_get_contents( Templates::path( 'inquiry' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A repository template.
		$css  = (string) file_get_contents( dirname( __DIR__, 4 ) . '/content/windpress/inquiry.css' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A repository stylesheet.
		$this->assertStringContainsString( '[md_inquiry_form ', $html );
		$this->assertStringContainsString( 'grid-template-columns: minmax(0,5fr) minmax(0,7fr)', $css );
		$this->assertStringContainsString( 'gap: 72px', $css );
		$this->assertStringContainsString( 'padding: 48px 52px', $css );
		$this->assertStringContainsString( 'repeat(5,minmax(0,1fr))', $css );
		$this->assertStringContainsString( 'height: 124px', $css );
		$this->assertSame( 5, preg_match_all( '~<li>\s*<figure>~', $html ) );
		$receipt = (string) file_get_contents( dirname( __DIR__, 4 ) . '/content/windpress/inquiry-thank-you.css' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A repository stylesheet.
		$this->assertStringContainsString( 'width: min(720px,100%)', $receipt );
		$this->assertStringContainsString( 'margin-inline: auto; padding: 52px 56px', $receipt );
	}
}
