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
	/** The home cover fills tall screens and the directional scrim follows the writing direction. */
	public function test_the_hero_and_ledger_share_the_approved_scale(): void {
		$css = (string) file_get_contents( dirname( __DIR__, 4 ) . '/content/windpress/home.css' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Repository stylesheet.
		$this->assertStringContainsString( 'min-height: max(100vh, 960px)', $css );
		$this->assertStringContainsString( 'padding-block: calc(var(--md-header-h) + 84px) 76px', $css );
		$this->assertMatchesRegularExpression( '/\.md-home-hero::before\s*\{[^}]*linear-gradient\(90deg/', $css );
		$this->assertMatchesRegularExpression( '/\[dir="rtl"\] \.md-home-hero::before\s*\{[^}]*linear-gradient\(270deg/', $css );
	}

	/** The template uses the shared desktop section scale and a 56px phone rhythm. */
	public function test_sections_use_the_architectural_spacing_scale(): void {
		$css = (string) file_get_contents( dirname( __DIR__, 4 ) . '/content/windpress/home.css' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Repository stylesheet.
		$this->assertStringContainsString( 'padding-block: var(--md-section-space, 140px)', $css );
		$this->assertMatchesRegularExpression( '/@media \(max-width: 680px\)\s*\{\s*\.md-folio-band, \.md-ed-band \{ padding-block: 56px/', $css );
		$this->assertMatchesRegularExpression( '/\.md-folio-heading, \.md-ed-head\s*\{[^}]*margin-bottom: 60px/', $css );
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
