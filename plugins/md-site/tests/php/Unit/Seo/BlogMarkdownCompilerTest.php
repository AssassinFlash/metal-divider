<?php
/**
 * Unit tests for BlogMarkdownCompiler.
 *
 * @package MetalDivider\Site
 */

declare( strict_types = 1 );

namespace MetalDivider\Site\Tests\Unit\Seo;

use MetalDivider\Site\Seo\BlogMarkdownCompiler;
use MetalDivider\Site\Tests\TestCase;

/**
 * Tests Markdown-to-HTML compilation for `#md-blog-single`: leading `# H1` stripping,
 * `.md-table-scroll` wide-table wrapping, `$$...$$` display formula cleanup, image
 * dimension injection, and bidirectional `#fn-n` / `#fnref-n` `References` endnotes.
 *
 * @covers \MetalDivider\Site\Seo\BlogMarkdownCompiler
 */
final class BlogMarkdownCompilerTest extends TestCase {

	/**
	 * Verifies leading `# H1` is stripped, tables are wrapped in `.md-table-scroll`,
	 * display math is cleaned of raw TeX commands, images carry dimensions, and
	 * repeated `[^n]` citations receive unique `fnref` IDs plus localized `References`.
	 */
	public function test_compile_renders_tables_math_images_and_bidirectional_endnotes(): void {
		$md = <<<'MD'
# 304 vs 316 and 316L Stainless Steel for Architectural Screens

Specify grade by chloride exposure[^1] and review our [stainless steel screens](/stainless-steel-screens/ "Custom 304 and 316 screens").

$$\text{PREN} = \%\text{Cr} + 3.3 \times \%\text{Mo} + 16 \times \%\text{N}$$

| Grade | Molybdenum | Coastal Limit |
| :--- | :--- | :--- |
| AISI 304 | 0% | > 5 km inland[^2] |
| AISI 316L | 2.0%–3.0% | Marine splash & welded frames[^1] |

![XRF verification scan](https://metal-divider.com/wp-content/uploads/2026/12/tig-weld-pickling-passivation-and-handheld-xrf-316-verification.webp)

## Frequently asked questions

### Does 316L still tea-stain?

Yes, unwashed salt crystals cause superficial brown staining without structural pitting.

---

[^1]: Euro Inox, *Safe Use of Stainless Steel* — https://www.edelstahl-rostfrei.de/test.pdf
[^2]: ASSDA, *Technical FAQ 6* — https://assda.asn.au/faq-6
MD;

		$dims = array(
			'tig-weld-pickling-passivation-and-handheld-xrf-316-verification.webp' => array(
				'width'  => 2048,
				'height' => 1152,
			),
		);

		$html = BlogMarkdownCompiler::compile( $md, 'en', $dims );

		$this->assertSame( '304 vs 316 and 316L Stainless Steel for Architectural Screens', BlogMarkdownCompiler::extract_h1( $md ) );
		$this->assertStringNotContainsString( '<h1', $html, 'Single H1 belongs to #md-blog-single-hero' );
		$this->assertStringContainsString( '<div class="md-table-scroll"><table><thead>', $html );
		$this->assertStringContainsString( '<div class="md-formula-block" role="math"><code>PREN = %Cr + 3.3 × %Mo + 16 × %N</code></div>', $html );
		$this->assertStringContainsString( 'src="/wp-content/uploads/2026/12/tig-weld-pickling-passivation-and-handheld-xrf-316-verification.webp"', $html );
		$this->assertStringContainsString( 'width="2048" height="1152"', $html );
		$this->assertStringContainsString( 'href="/stainless-steel-screens/" title="Custom 304 and 316 screens"', $html );

		// Unique fnref IDs on repeated citation of [^1].
		$this->assertStringContainsString( '<sup id="fnref-1"><a href="#fn-1">[1]</a></sup>', $html );
		$this->assertStringContainsString( '<sup id="fnref-1-2"><a href="#fn-1">[1]</a></sup>', $html );
		$this->assertStringContainsString( '<sup id="fnref-2"><a href="#fn-2">[2]</a></sup>', $html );

		// Bidirectional References section.
		$this->assertStringContainsString( '<section class="md-blog-references" aria-label="References"><h2 id="references">References</h2><ol>', $html );
		$this->assertStringContainsString( '<li id="fn-1">Euro Inox, <em>Safe Use of Stainless Steel</em> — <a href="https://www.edelstahl-rostfrei.de/test.pdf" target="_blank" rel="noopener noreferrer">https://www.edelstahl-rostfrei.de/test.pdf</a> <a class="md-fn-backref" href="#fnref-1" aria-label="Back to reference 1">↩</a></li>', $html );

		// Conditional FAQ Accordion (`wpautop`-immune single-line `<details>`, first item `open`).
		$this->assertStringContainsString( '<div class="md-blog-faq-list"><details class="md-blog-faq-item" open><summary class="md-blog-faq-q"><span class="md-blog-faq-q-text">Does 316L still tea-stain?</span><span class="md-blog-faq-icon" aria-hidden="true"></span></summary><div class="md-blog-faq-a"><p>Yes, unwashed salt crystals cause superficial brown staining without structural pitting.</p></div></details></div>', $html );

		// Articles without an FAQ section emit zero `<details>` accordions.
		$no_faq_html = BlogMarkdownCompiler::compile( "# Spec Guide\n\n## Coastal exposure\n\n### Subheading\n\nPlain technical note.\n", 'en' );
		$this->assertStringNotContainsString( 'md-blog-faq-item', $no_faq_html );

		// Localized References heading for Chinese.
		$zh_html = BlogMarkdownCompiler::compile( $md, 'zh', $dims );
		$this->assertStringContainsString( '<h2 id="references">参考标准与文献</h2>', $zh_html );
	}

	/**
	 * Verifies all 9 checked-in language editions of Article 01 compile with 1:1
	 * structural parity (5 scrollable tables, 6 figures, 9 endnotes, 6 extracted FAQ pairs).
	 */
	public function test_checked_in_article_01_compiles_with_9_language_structural_and_faq_parity(): void {
		\WP_Mock::userFunction( 'wp_strip_all_tags' )->zeroOrMoreTimes()->andReturnUsing(
			static fn( string $text ) => trim( strip_tags( $text ) ) // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags
		);
		$post_dir = dirname( __DIR__, 4 ) . '/content/blog/posts/304-vs-316-stainless-steel-architectural-screens';
		$meta     = json_decode( (string) file_get_contents( $post_dir . '/meta.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$this->assertIsArray( $meta );

		$dims = array();
		foreach ( $meta['images'] as $rel => $info ) {
			$dims[ basename( (string) $rel ) ] = array(
				'width'  => (int) $info['width'],
				'height' => (int) $info['height'],
			);
		}

		foreach ( \MetalDivider\Site\I18n\Languages::ALL as $lang ) {
			$md   = (string) file_get_contents( $post_dir . '/' . $lang . '.md' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$html = BlogMarkdownCompiler::compile( $md, $lang, $dims );

			$this->assertNotSame( '', BlogMarkdownCompiler::extract_h1( $md ), "Missing H1 in {$lang}.md" );
			$this->assertStringNotContainsString( '<h1', $html, "Unexpected <h1> in compiled {$lang}" );
			$this->assertStringNotContainsString( '304-vs-316l-stainless-steel-architectural-screens-cover.webp', $html, "Hero cover must render once in #md-blog-single-hero, not duplicated in post_content ({$lang})" );
			$this->assertSame( 5, substr_count( $html, '<div class="md-table-scroll"><table>' ), "Expected 5 scrollable tables in {$lang}" );
			$this->assertSame( 1, substr_count( $html, 'class="md-formula-block"' ), "Expected 1 PREN formula block in {$lang}" );
			$this->assertSame( 6, substr_count( $html, '<figure class="md-blog-figure">' ), "Expected 6 inline figures in {$lang}" );
			$this->assertSame( 9, substr_count( $html, '<li id="fn-' ), "Expected 9 endnote definitions in {$lang}" );
			$this->assertSame( 16, substr_count( $html, '<sup id="fnref-' ), "Expected 16 inline endnote citations in {$lang}" );
			$this->assertSame( 6, substr_count( $html, '<details class="md-blog-faq-item"' ), "Expected 6 FAQ Accordion items in {$lang}" );
			$this->assertSame( 1, substr_count( $html, '<details class="md-blog-faq-item" open>' ), "Expected first FAQ Accordion item open by default in {$lang}" );
			$this->assertDoesNotMatchRegularExpression( '/\|\s*<\/p>/', $html, "Unexpected stray trailing pipe in paragraph for {$lang}" );

			$faq_pairs = \MetalDivider\Site\Seo\FaqSchema::post_pairs( $html );
			$this->assertCount( 6, $faq_pairs, "Expected 6 conditional FAQPage Q&A pairs extracted in {$lang}" );
		}
	}
}
