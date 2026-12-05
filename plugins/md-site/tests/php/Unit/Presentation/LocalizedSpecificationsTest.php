<?php
/**
 * Localized dimensions and process names on the public site.
 *
 * @package MetalDivider\Site
 */

declare( strict_types = 1 );

namespace MetalDivider\Site\Tests\Unit\Presentation;

use MetalDivider\Site\I18n\Segmenter;
use MetalDivider\Site\Presentation\Templates;
use MetalDivider\Site\Tests\TestCase;

/**
 * Public pages keep reference numbers and manufacturing terms readable across locales.
 *
 * @coversNothing
 */
final class LocalizedSpecificationsTest extends TestCase {
	/** Every room retains its own opening dimensions in reading order. */
	public function test_each_room_size_is_an_isolated_latin_measurement(): void {
		$html = (string) file_get_contents( Templates::path( 'custom-screens' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Repository template.
		preg_match_all( '~<dt>Typical bay</dt><dd><bdi dir="ltr" translate="no">([^<]+)</bdi></dd>~', $html, $values );
		$this->assertSame( array( '1,200 × 3,400 mm', '1,400 × 3,000 mm', '1,000 × 2,800 mm', '1,200 × 2,600 mm' ), $values[1] );
	}

	/** Dimensions in a sentence retain the surrounding words as one translatable phrase. */
	public function test_manufacturing_dimensions_preserve_the_whole_sentence(): void {
		$html = (string) file_get_contents( Templates::path( 'manufacturing' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Repository template.
		$this->assertStringContainsString( '<strong><bdi dir="ltr" translate="no">40 × 40 mm</bdi></strong>', $html );
		if ( 1 !== preg_match( '~<p>(Perimeter .*?edge-deburred safe to touch\.)</p>~', $html, $sentence ) ) {
			$this->fail( 'The manufacturing page must describe the frame finishing process.' );
		}
		$this->assertStringContainsString( '<bdi dir="ltr">40 × 40 mm</bdi>', $sentence[1] );
		$document = ( new Segmenter() )->segment_html( $sentence[1] );
		$this->assertCount( 1, $document['segments'] );
		$this->assertStringContainsString( 'safe to touch.', $document['segments'][0]['text'] );
	}

	/** Arabic inquiry statistics use normal tracking for both labels and values. */
	public function test_arabic_inquiry_statistics_keep_the_script_joined(): void {
		$css = (string) file_get_contents( dirname( __DIR__, 4 ) . '/content/windpress/inquiry.css' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Repository stylesheet.
		$this->assertMatchesRegularExpression( '~html\[dir="rtl"\] #md-inquiry \.md-inquiry-metrics :is\(dt,\s*dd\)\s*\{\s*letter-spacing:\s*normal\s*!important;~', $css );
	}

	/** The public 404 names the three actual stainless screen processes. */
	public function test_error_template_names_expanded_stainless_steel(): void {
		$template = (string) file_get_contents( dirname( __DIR__, 6 ) . '/themes/md-child/404.php' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Repository template.
		$this->assertStringContainsString( 'laser-cut, perforated, and expanded stainless steel', $template );
		$this->assertStringNotContainsString( 'woven stainless steel', $template );
	}
}
