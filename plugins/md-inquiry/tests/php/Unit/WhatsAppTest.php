<?php
/**
 * Tests for the WhatsApp route's URL builders.
 *
 * @package MetalDivider\Inquiry
 */

declare( strict_types = 1 );

namespace MetalDivider\Inquiry\Tests\Unit;

use MetalDivider\Inquiry\Pattern;
use MetalDivider\Inquiry\Tests\TestCase;
use MetalDivider\Inquiry\WhatsApp;
use WP_Mock;

/**
 * The wa.me links and their prefilled texts.
 *
 * @covers \MetalDivider\Inquiry\WhatsApp
 */
final class WhatsAppTest extends TestCase {

	/**
	 * The number is the owner's single customer-facing one, in wa.me's format:
	 * international, no plus — and the display form groups it the way people
	 * read it.
	 */
	public function test_the_number_is_the_one_and_only(): void {
		$this->assertSame( '8613068660419', WhatsApp::NUMBER );
		$this->assertSame( '+86 13068660419', WhatsApp::DISPLAY );
	}

	/**
	 * A URL is the official click-to-chat shape: wa.me, the bare number, the
	 * text URL-encoded.
	 */
	public function test_the_url_is_the_official_shape(): void {
		$this->assertSame(
			'https://wa.me/8613068660419?text=' . \rawurlencode( WhatsApp::GREETING ),
			WhatsApp::url( WhatsApp::GREETING )
		);
	}

	/**
	 * A pattern CTA's prefilled text: the greeting, the pattern with its code,
	 * and the Ref line inside the text — never a query parameter the old site
	 * threw away (spec 07 §4/F5).
	 */
	public function test_the_cta_text_carries_the_pattern_and_the_ref_line(): void {
		$pattern = array(
			'post_id' => 42,
			'name'    => 'Apiary',
			'code'    => 'MD-101',
			'url'     => 'https://metal-divider.com/pattern/apiary',
			'thumb'   => '',
		);

		$expected = "Hi, I'm interested in a custom metal divider screen project.\n"
			. "Pattern: Apiary (MD-101)\n"
			. 'Ref: pattern-pdp/hero/whatsapp';
		$this->assertSame( $expected, WhatsApp::cta_text( 'hero', $pattern, 'pattern-pdp' ) );

		$same_case = \array_merge( $pattern, array( 'code' => 'APIARY' ) );
		$this->assertStringContainsString( "Pattern: Apiary\n", WhatsApp::cta_text( 'hero', $same_case, 'pattern-pdp' ) );

		$hyphen_sku = \array_merge(
			$pattern,
			array(
				'name' => 'Floral Geo | Architectural Metal Screen Pattern',
				'code' => 'FLORAL-GEO',
			)
		);
		$this->assertStringContainsString( "Pattern: Floral Geo\n", WhatsApp::cta_text( 'hero', $hyphen_sku, 'pattern-pdp' ) );
		$this->assertStringNotContainsString( 'FLORAL-GEO', WhatsApp::cta_text( 'hero', $hyphen_sku, 'pattern-pdp', 'zh' ) );
	}

	/**
	 * The form's text: the introduction when a name is filled, the pattern
	 * line, the message, the Ref line — and the introduction skipped when the
	 * name is empty, so a chat never opens on "Hi, I'm .".
	 */
	public function test_the_form_text_assembles_the_lived_fields(): void {
		$pattern = array(
			'post_id' => 42,
			'name'    => 'Apiary',
			'code'    => 'MD-101',
			'url'     => 'https://metal-divider.com/pattern/apiary',
			'thumb'   => '',
		);
		$source  = array(
			'page'   => 'pattern-pdp',
			'module' => 'hero',
			'button' => 'request_quote',
		);

		$this->assertSame(
			"Hi, I'm Jane Chan (Chan Design Studio).\nI'd like a quote for this pattern:\nApiary (MD-101)\n40 panels, please.\nRef: pattern-pdp/hero/request_quote",
			WhatsApp::form_text( 'Jane Chan', 'Chan Design Studio', '40 panels, please.', $pattern, $source )
		);
		$this->assertSame(
			"I'd like a quote for this pattern:\nApiary (MD-101)\nRef: pattern-pdp/hero/request_quote",
			WhatsApp::form_text( '', '', '', $pattern, $source ),
			'no name: no introduction line, and nothing else is invented'
		);

		$hyphen_sku = \array_merge(
			$pattern,
			array(
				'name' => 'Floral Geo',
				'code' => 'FLORAL-GEO',
			)
		);
		$this->assertSame(
			"I'd like a quote for this pattern:\nFloral Geo\nRef: pattern-pdp/hero/request_quote",
			WhatsApp::form_text( '', '', '', $hyphen_sku, $source )
		);
		$this->assertStringNotContainsString( 'FLORAL-GEO', WhatsApp::form_text( '陈女士', '', '', $hyphen_sku, $source, 'zh' ) );
	}

	/**
	 * A production title carries an SEO suffix after a pipe, and its SKU can
	 * be the bare name: `Agave | Architectural Metal Screen Pattern` with
	 * SKU `Agave`. Laid out raw, the prefilled text read "Pattern: Agave |
	 * Architectural Metal Screen Pattern (Agave)" — the suffix leaked to the
	 * customer and the name appeared twice. Both routes name it once.
	 */
	public function test_a_pipe_suffixed_title_and_a_repeated_sku_are_named_once(): void {
		$pattern = array(
			'post_id' => 42,
			'name'    => 'Agave | Architectural Metal Screen Pattern',
			'code'    => 'Agave',
			'url'     => 'https://metal-divider.com/pattern/agave',
			'thumb'   => '',
		);
		$source  = array(
			'page'   => 'pattern-pdp',
			'module' => 'hero',
			'button' => 'request_quote',
		);

		$this->assertSame(
			"Hi, I'm interested in a custom metal divider screen project.\nPattern: Agave\nRef: pattern-pdp/hero/whatsapp",
			WhatsApp::cta_text( 'hero', $pattern, 'pattern-pdp' )
		);
		$this->assertSame(
			"I'd like a quote for this pattern:\nAgave\nRef: pattern-pdp/hero/request_quote",
			WhatsApp::form_text( '', '', '', $pattern, $source )
		);
		$this->assertStringNotContainsString( 'Architectural Metal Screen Pattern', WhatsApp::cta_text( 'hero', $pattern, 'pattern-pdp' ) );
		$this->assertStringNotContainsString( 'Agave (Agave)', WhatsApp::form_text( '', '', '', $pattern, $source ) );

		// No SKU at all: the label is the name, with no empty pair of
		// parentheses where the code would have been.
		$code_less = \array_merge( $pattern, array( 'code' => '' ) );
		$this->assertStringContainsString( "Pattern: Agave\n", WhatsApp::cta_text( 'hero', $code_less, 'pattern-pdp' ) );
	}

	/**
	 * The clean_title() helper keeps the first pipe segment and trims it; a
	 * title without a pipe is unchanged.
	 */
	public function test_clean_title_keeps_the_name_segment(): void {
		$this->assertSame( 'Agave', Pattern::clean_title( 'Agave | Architectural Metal Screen Pattern' ) );
		$this->assertSame( 'Agave', Pattern::clean_title( ' Agave | Architectural Metal Screen Pattern ' ) );
		$this->assertSame( 'Agave', Pattern::clean_title( 'Agave' ) );
		$this->assertSame( 'Floral Geo', Pattern::clean_title( 'Floral Geo' ) );
		$this->assertSame( '', Pattern::clean_title( '' ) );

		$this->assertSame( 'floral geo', Pattern::label_key( 'Floral-Geo | Architectural Metal Screen Pattern' ) );
		$this->assertSame( 'floral geo', Pattern::label_key( 'FLORAL_GEO' ) );
		$this->assertTrue( Pattern::code_repeats_name( 'Agave', 'Agave' ) );
		$this->assertTrue( Pattern::code_repeats_name( 'AGAVE', 'Agave | Architectural Metal Screen Pattern' ) );
		$this->assertTrue( Pattern::code_repeats_name( 'FLORAL-GEO', 'Floral Geo' ) );
		$this->assertTrue( Pattern::code_repeats_name( '   ', 'Agave' ) );
		$this->assertFalse( Pattern::code_repeats_name( 'AG-01', 'Agave' ) );
		$this->assertFalse( Pattern::code_repeats_name( 'AG-01', '' ) );
	}

	/**
	 * The shortcode renders a plain anchor with the module-aimed URL — pure
	 * link, class name for the WindPress volume, no style of its own.
	 */
	public function test_the_shortcode_renders_a_plain_anchor(): void {
		$this->mock_passthroughs();
		WP_Mock::userFunction( 'shortcode_atts' )->once()->andReturnUsing(
			static function ( array $defaults, array $atts ): array {
				return \array_merge( $defaults, $atts );
			}
		);
		$post = new \WP_Post(
			(object) array(
				'ID'        => 42,
				'post_type' => 'product',
			)
		);
		WP_Mock::userFunction( 'get_post' )->andReturn( $post );
		WP_Mock::userFunction( 'get_the_title' )->andReturn( 'Apiary' );
		WP_Mock::userFunction( 'get_post_meta' )->andReturn( 'APIARY' );
		WP_Mock::userFunction( 'get_permalink' )->andReturn( 'https://metal-divider.com/pattern/apiary' );
		WP_Mock::userFunction( 'get_the_post_thumbnail_url' )->andReturn( '' );

		$html = ( new WhatsApp() )->render_shortcode( array( 'module' => 'faq' ), 'Chat on WhatsApp' );

		$this->assertStringStartsWith( '<a class="md-inquiry-whatsapp-link" data-md-inquiry-module="faq" href="https://wa.me/8613068660419?text=', $html );
		$this->assertStringContainsString( 'rel="noopener nofollow"', $html );
		$this->assertStringEndsWith( '">Chat on WhatsApp</a>', $html );
		$this->assertStringNotContainsString( ' style=', $html );
		$this->assertStringContainsString( \rawurlencode( 'Pattern: Apiary' ), $html );
		$this->assertStringNotContainsString( \rawurlencode( 'Apiary (APIARY)' ), $html );
		$this->assertStringContainsString( \rawurlencode( 'Ref: pattern-pdp/faq/whatsapp' ), $html );
		$this->assertStringContainsString( '%0APattern%3A%20Apiary%0ARef%3A', $html );
	}

	/**
	 * Non-English locales render native business greetings in cta_text(),
	 * form_text(), and render_shortcode() across all 8 target languages while
	 * keeping English byte-identical.
	 */
	public function test_multilingual_whatsapp_prefills_cover_all_nine_languages(): void {
		$this->mock_passthroughs();

		$pattern = array(
			'post_id' => 42,
			'name'    => 'Agave | 建筑金属屏风图案',
			'code'    => 'Agave',
			'url'     => 'https://metal-divider.com/zh/pattern/agave/',
			'thumb'   => '',
		);
		$source  = array(
			'page'   => 'pattern-pdp',
			'module' => 'hero',
			'button' => 'request_quote',
		);

		$this->assertSame(
			"您好 Metal Divider，我想咨询 Agave 图案的定制报价。\nRef: pattern-pdp/hero/whatsapp",
			WhatsApp::cta_text( 'hero', $pattern, 'pattern-pdp', 'zh' )
		);
		$this->assertSame(
			"您好 Metal Divider，我想咨询定制不锈钢金属屏风项目报价。\nRef: inquiry/hero/whatsapp",
			WhatsApp::cta_text( 'hero', null, 'inquiry', 'zh' )
		);
		$this->assertSame(
			"您好，我是 陈女士 (陈氏设计)。\n我想咨询这款图案的报价：\nAgave\n需要 30 块面板。\nRef: pattern-pdp/hero/request_quote",
			WhatsApp::form_text( '陈女士', '陈氏设计', '需要 30 块面板。', $pattern, $source, 'zh' )
		);
		$this->assertSame(
			"您好 Metal Divider，我想咨询 Agave 图案的定制报价。\nRef: pattern-pdp/hero/request_quote",
			WhatsApp::form_text( '', '', '', $pattern, $source, 'zh' )
		);

		foreach ( array( 'zh', 'es', 'pt-br', 'de', 'fr', 'ar', 'id', 'vi' ) as $lang ) {
			$cta_with_pattern = WhatsApp::cta_text( 'hero', $pattern, 'pattern-pdp', $lang );
			$cta_general      = WhatsApp::cta_text( 'hero', null, 'inquiry', $lang );
			$this->assertStringNotContainsString( "Hi, I'm interested", $cta_with_pattern, "Pattern CTA leaked English in {$lang}" );
			$this->assertStringNotContainsString( 'Pattern: ', $cta_with_pattern, "Pattern prefix leaked English in {$lang}" );
			$this->assertStringContainsString( 'Agave', $cta_with_pattern );
			$this->assertStringContainsString( 'Ref: pattern-pdp/hero/whatsapp', $cta_with_pattern );
			$this->assertStringNotContainsString( "Hi, I'm interested", $cta_general, "General CTA leaked English in {$lang}" );
			$this->assertStringContainsString( 'Ref: inquiry/hero/whatsapp', $cta_general );
		}

		WP_Mock::onFilter( 'wpml_current_language' )->withAnyArgs()->reply( 'zh-hans' );
		WP_Mock::userFunction( 'shortcode_atts' )->once()->andReturnUsing(
			static function ( array $defaults, array $atts ): array {
				return \array_merge( $defaults, $atts );
			}
		);
		WP_Mock::userFunction( 'get_post' )->andReturn( null );

		$zh_anchor = ( new WhatsApp() )->render_shortcode( array( 'module' => 'hero' ), '' );
		$this->assertStringContainsString(
			\rawurlencode( '您好 Metal Divider，我想咨询定制不锈钢金属屏风项目报价。' ),
			$zh_anchor
		);
	}
}
