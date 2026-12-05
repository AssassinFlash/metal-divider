<?php
/**
 * Tests for the PDP data shortcodes.
 *
 * @package MetalDivider\Site
 */

declare( strict_types = 1 );

namespace MetalDivider\Site\Tests\Unit\Presentation;

use MetalDivider\Site\I18n\Languages;
use MetalDivider\Site\Presentation\Shortcodes;
use MetalDivider\Site\Tests\GalleryReadCounter;
use MetalDivider\Site\Tests\TestCase;
use WP_Mock;

/**
 * Tests for Shortcodes: the template's data assemblies (spec 19 §6.2)
 * — each returns text or semantic markup with class names, zero inline
 * styles, zero design decisions.
 *
 * @covers \MetalDivider\Site\Presentation\Shortcodes
 */
final class ShortcodesTest extends TestCase {

	/**
	 * Sets up translation, escaping, WordPress's error predicate, and a clean
	 * slot memo — the last is per request in production, but this suite runs
	 * many "requests" in one PHP process and every fixture reuses post 7.
	 */
	public function setUp(): void {
		parent::setUp();
		$this->plain_text();
		WP_Mock::userFunction( 'is_wp_error' )->zeroOrMoreTimes()->andReturnUsing(
			static fn( $thing ): bool => is_object( $thing ) && ! empty( $thing->md_is_wp_error )
		);
		WP_Mock::userFunction( 'untrailingslashit' )->zeroOrMoreTimes()->andReturnUsing( static fn( string $v ) => rtrim( $v, '/' ) );
		WP_Mock::userFunction( 'wp_json_encode' )->zeroOrMoreTimes()->andReturnUsing( static fn( $v, $flags = 0 ) => json_encode( $v, $flags ) );
		Shortcodes::flush();
		\MetalDivider\Site\Catalog::reset_visible_counts();
		// The related and series cards are rendered from partials now, so the
		// renderer and its value shortcodes have to be live for those cases —
		// the same wiring `md-site.php` does, and without it a case would
		// assert against raw `[md_media_url]` text instead of a card.
		shortcode_tags_reset();
		\MetalDivider\Site\Presentation\PartialFields::forget();
		\MetalDivider\Site\Presentation\Partials::forget();
		\MetalDivider\Site\Presentation\PatternFacts::forget();
		// `add_shortcode()` is WordPress's and WP_Mock stands in for it; the
		// default writes into the real registry so any case may call
		// `register()`. The one case that asserts the registration *count*
		// re-declares this mock with `times()`, and Mockery replaces the
		// earlier expectation's callback for the same function.
		WP_Mock::userFunction( 'add_shortcode' )->zeroOrMoreTimes()->andReturnUsing(
			static function ( string $tag, callable $callback ): void {
				$GLOBALS['shortcode_tags'][ $tag ] = $callback;
			}
		);
		\MetalDivider\Site\Presentation\PartialFields::shared()->register();
		\MetalDivider\Site\Presentation\Partials::shared()->register();
	}

	/**
	 * Removes the gallery double and the multi-product fixture's globals.
	 */
	public function tearDown(): void {
		unset(
			$GLOBALS['md_wc_product_double'],
			$GLOBALS['md_wc_products'],
			$GLOBALS['md_current_post'],
			$GLOBALS['md_hub_visible']
		);
		Shortcodes::flush();
		Languages::force_for_tests( null );
		\MetalDivider\Site\Catalog::reset_visible_counts();
		parent::tearDown();
	}


	/**
	 * The register() method adds every shortcode the templates reference, and
	 * nothing else.
	 *
	 * Asserted against WordPress's own registry rather than against a call
	 * count on `add_shortcode()`: the registry is what the templates resolve
	 * their tags from, so it is the thing whose shape matters — a registration
	 * that reached the mock but not the registry would render raw shortcode
	 * text to a visitor while a count-based test passed.
	 */
	public function test_register_adds_every_shortcode(): void {
		$GLOBALS['shortcode_tags'] = array();

		( new Shortcodes() )->register();

		$this->assertSame(
			array(
				Shortcodes::MATERIAL,
				Shortcodes::DESIGN_INTENT,
				Shortcodes::OPEN_AREA,
				Shortcodes::BEST_FIT,
				Shortcodes::IMAGE,
				Shortcodes::RELATED,
				Shortcodes::SERIES_GRID,
				Shortcodes::LANG_SWITCHER,
				Shortcodes::EYEBROW,
				Shortcodes::OPEN_AREA_NUM,
				Shortcodes::OPEN_AREA_ZONE,
				Shortcodes::PRIVACY_PCT,
				Shortcodes::DAYLIGHT_PCT,
				Shortcodes::RIGIDITY_PCT,
				Shortcodes::VISUAL_DENSITY,
				Shortcodes::REPEAT_BEHAVIOR,
				Shortcodes::PLATE_URL,
				Shortcodes::PLATE_DIMENSIONS,
				Shortcodes::SPEC_CARD_URL,
				Shortcodes::SPEC_CARD_FILENAME,
				Shortcodes::SPEC_CARD_DOWNLOAD,
			),
			array_keys( $GLOBALS['shortcode_tags'] ),
			'every shortcode registers, and nothing else'
		);
	}

	/**
	 * The material shortcode assembles the site-wide constant as plain
	 * text — the template wraps it in the cell's own markup.
	 */
	public function test_material_assembles_the_site_wide_constant(): void {
		$this->assertSame( 'Stainless Steel (304 / 316)', ( new Shortcodes() )->material() );
	}

	/**
	 * The open-area cell renders the number as a percentage.
	 */
	public function test_open_area_renders_the_number(): void {
		$this->mock_product_meta( 'open_area', '33' );
		$this->assertSame( '33%', ( new Shortcodes() )->open_area() );
	}

	/**
	 * The sixteen patterns without a sourced value render "On request"
	 * (spec 08 O1: never an invented number).
	 */
	public function test_open_area_without_a_source_renders_on_request(): void {
		$this->mock_product_meta( 'open_area', '' );
		$this->assertSame( 'On request', ( new Shortcodes() )->open_area() );
	}

	/**
	 * The best-fit cell renders the ACF key's display word.
	 */
	public function test_best_fit_renders_the_display_word(): void {
		$this->mock_product_meta( 'best_fit', 'architectural-screening' );
		$this->assertSame( 'Architectural screening', ( new Shortcodes() )->best_fit() );
	}

	/**
	 * The design-intent hero slot is the site-wide sentence with the
	 * pattern's own best-fit word — the one PDP line that is not
	 * per-product data.
	 */
	public function test_design_intent_hero_slot_fills_the_best_fit(): void {
		$this->mock_product_meta( 'best_fit', 'decorative-screening' );

		$this->assertSame(
			'Built for light behavior, privacy, and surface impact in Decorative screening.',
			( new Shortcodes() )->design_intent( array( 'slot' => 'hero' ) )
		);
	}

	/**
	 * A pattern without a best-fit field still gets the sentence, not a
	 * dangling "in .".
	 */
	public function test_design_intent_hero_slot_without_a_best_fit_reads_whole(): void {
		$this->mock_product_meta( 'best_fit', '' );

		$this->assertSame(
			'Built for light behavior, privacy, and surface impact.',
			( new Shortcodes() )->design_intent( array( 'slot' => 'hero' ) )
		);
	}

	/**
	 * The design-intent lead slot prefers the pattern's own carried-over
	 * summary (spec 08 D2: the forty-three summaries are an asset).
	 */
	public function test_design_intent_lead_prefers_the_summary(): void {
		$this->mock_pattern(
			array(
				'summary' => 'A carried-over summary sentence.',
				'excerpt' => 'The short description.',
				'term'    => 'A series description nobody should see here.',
			)
		);

		$this->assertSame(
			'A carried-over summary sentence.',
			( new Shortcodes() )->design_intent( array( 'slot' => 'lead' ) )
		);
	}

	/**
	 * The pattern's own ACF `summary` wins ahead of the series style blurb,
	 * releasing per-pattern editorial summaries rather than shadowing them
	 * behind series boilerplate.
	 */
	public function test_design_intent_lead_prefers_summary_over_series_style_blurb(): void {
		$this->mock_pattern(
			array(
				'blurb'   => 'Contemporary abstract cutwork balances solid stainless steel mass with irregular apertures.',
				'summary' => 'A carried-over summary sentence.',
				'excerpt' => 'The short description.',
				'term'    => 'A series description nobody should see here.',
			)
		);

		$this->assertSame(
			'A carried-over summary sentence.',
			( new Shortcodes() )->design_intent( array( 'slot' => 'lead' ) ),
			'pattern-specific summary must take priority over the series style blurb'
		);
	}

	/**
	 * The two paragraphs when no pattern-specific summary exists: the series
	 * style blurb leads, followed by the pattern's own notable effect.
	 */
	public function test_design_intent_renders_the_old_two_paragraph_block(): void {
		$this->mock_pattern(
			array(
				'blurb'   => 'Contemporary abstract cutwork balances solid stainless steel mass with irregular apertures.',
				'notable' => 'Filtered light and pattern shadow',
			)
		);
		$shortcodes = new Shortcodes();

		$this->assertSame(
			array(
				'Contemporary abstract cutwork balances solid stainless steel mass with irregular apertures.',
				'Filtered light and pattern shadow',
			),
			array(
				$shortcodes->design_intent( array( 'slot' => 'lead' ) ),
				$shortcodes->design_intent( array( 'slot' => 'supplemental' ) ),
			)
		);
	}

	/**
	 * When `summary` is empty, lead_text() falls back to the series style blurb
	 * ahead of the product excerpt and series description.
	 */
	public function test_design_intent_lead_falls_back_to_series_style_blurb_when_summary_is_empty(): void {
		$this->mock_pattern(
			array(
				'blurb'   => 'Crisp architectural geometry aligns repeating facets and straight-line sightlines.',
				'summary' => '',
				'excerpt' => 'The short description.',
				'term'    => 'A series description nobody should see here.',
			)
		);

		$this->assertSame(
			'Crisp architectural geometry aligns repeating facets and straight-line sightlines.',
			( new Shortcodes() )->design_intent( array( 'slot' => 'lead' ) )
		);
	}

	/**
	 * Without a summary the lead takes the product's own short
	 * description — the same value in WooCommerce's native carrier.
	 */
	public function test_design_intent_lead_falls_back_to_the_product_excerpt(): void {
		$this->mock_pattern(
			array(
				'summary' => '',
				'excerpt' => 'The short description.',
				'term'    => 'A series description nobody should see here.',
			)
		);

		$this->assertSame(
			'The short description.',
			( new Shortcodes() )->design_intent( array( 'slot' => 'lead' ) )
		);
	}

	/**
	 * A pattern with no copy of its own takes its series' term
	 * description, and the supplemental slot then stays empty rather than
	 * printing the same paragraph twice.
	 */
	public function test_design_intent_lead_falls_back_to_the_series_and_the_supplemental_stays_out(): void {
		$this->mock_pattern(
			array(
				'summary' => '',
				'excerpt' => '',
				'term'    => 'Abstract decorative screen designs — flowing curves.',
			)
		);
		$shortcodes = new Shortcodes();

		$this->assertSame(
			'Abstract decorative screen designs — flowing curves.',
			$shortcodes->design_intent( array( 'slot' => 'lead' ) )
		);
		$this->assertSame( '', $shortcodes->design_intent( array( 'slot' => 'supplemental' ) ) );
	}

	/**
	 * A pattern with its own copy adds the series' line as the
	 * supplemental paragraph, so the block reads "this pattern" then
	 * "this family".
	 */
	public function test_design_intent_supplemental_is_the_series_line(): void {
		$this->mock_pattern(
			array(
				'summary' => 'A carried-over summary sentence.',
				'excerpt' => '',
				'term'    => 'Abstract decorative screen designs — flowing curves.',
			)
		);

		$this->assertSame(
			'Abstract decorative screen designs — flowing curves.',
			( new Shortcodes() )->design_intent( array( 'slot' => 'supplemental' ) )
		);
	}

	/**
	 * The supplemental paragraph is the pattern's own notable effect — the
	 * old PDP's design-intent second line — ahead of the series line, so
	 * the block reads as one pattern's copy rather than its family's.
	 * The migration carries this field 146/146; dropping it cost 103 of
	 * 146 patterns their second paragraph.
	 */
	public function test_design_intent_supplemental_is_the_patterns_own_notable_effect(): void {
		$this->mock_pattern(
			array(
				'summary' => 'A carried-over summary sentence.',
				'excerpt' => '',
				'notable' => 'Filtered light and pattern shadow',
				'term'    => 'Abstract decorative screen designs — flowing curves.',
			)
		);

		$this->assertSame(
			'Filtered light and pattern shadow',
			( new Shortcodes() )->design_intent( array( 'slot' => 'supplemental' ) ),
			'the pattern’s own effect wins over the series line'
		);
	}

	/**
	 * A pattern with its own copy but no effect of its own falls back to
	 * the series line, so the paragraph is never invented and never
	 * silently dropped while the family has something to say.
	 */
	public function test_design_intent_supplemental_falls_back_to_the_series_line(): void {
		$this->mock_pattern(
			array(
				'summary' => 'A carried-over summary sentence.',
				'excerpt' => '',
				'notable' => '',
				'term'    => 'Abstract decorative screen designs — flowing curves.',
			)
		);

		$this->assertSame(
			'Abstract decorative screen designs — flowing curves.',
			( new Shortcodes() )->design_intent( array( 'slot' => 'supplemental' ) )
		);
	}

	/**
	 * A pattern with no prose anywhere in Woo renders nothing: the
	 * honest answer, and never a sentence invented to fill the slot.
	 */
	public function test_design_intent_is_empty_when_woo_holds_no_prose(): void {
		$this->mock_pattern(
			array(
				'summary' => '',
				'excerpt' => '',
				'term'    => '',
			)
		);
		$shortcodes = new Shortcodes();

		$this->assertSame( '', $shortcodes->design_intent( array( 'slot' => 'lead' ) ) );
		$this->assertSame( '', $shortcodes->design_intent( array( 'slot' => 'supplemental' ) ) );
	}

	/**
	 * No assembly reads a repository file at render time (owner ruling
	 * 2026-10-26: published WooCommerce data is the only daily
	 * maintenance source). The defect this guards: the design-intent
	 * prose was read from docs/copy/pdp-series-phrases.json, a file the
	 * deploy never ships, so production rendered three empty paragraphs.
	 */
	public function test_no_assembly_reads_a_repository_file_at_render_time(): void {
		$source = (string) file_get_contents( (string) ( new \ReflectionClass( Shortcodes::class ) )->getFileName() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a repository file in a test.

		$this->assertStringNotContainsString( 'file_get_contents', $source, 'the assemblies hold no file read' );
		$this->assertStringNotContainsString( 'docs/copy', $source, 'no copy file in the checkout is a prose source' );
		$this->assertStringNotContainsString( 'dirname( __DIR__', $source, 'no path is resolved out of the plugin at render time' );
	}

	/**
	 * The template's `[lc_if]` guard asks this predicate before it draws a
	 * paragraph, so an empty slot leaves no `.pdp-body` (and its margin)
	 * in the DOM. The predicate must answer exactly where design_intent()
	 * renders — the two are one resolution, not two.
	 */
	public function test_has_design_intent_agrees_with_the_rendered_slots(): void {
		$this->mock_pattern(
			array(
				'summary' => 'A carried-over summary sentence.',
				'excerpt' => '',
				'term'    => '',
			)
		);
		$shortcodes = new Shortcodes();

		foreach ( array( 'hero', 'lead', 'supplemental' ) as $slot ) {
			$this->assertSame(
				'' !== $shortcodes->design_intent( array( 'slot' => $slot ) ),
				$shortcodes->has_design_intent( $slot ),
				"{$slot}: the guard and the paragraph agree"
			);
		}
		$this->assertTrue( $shortcodes->has_design_intent( 'lead' ) );
		$this->assertFalse( $shortcodes->has_design_intent( 'supplemental' ), 'nothing left to add: the paragraph stays out of the DOM' );
	}

	/**
	 * The formatted series label resolves through Dictionary even in English
	 * (e.g. `Vintage / Retro`, `Moroccan & Arabic`), with Title Case fallback
	 * for unmapped slugs.
	 */
	public function test_style_comes_from_the_term_slug_tail(): void {
		$this->mock_pattern(
			array(
				'summary' => '',
				'excerpt' => '',
				'term'    => '',
				'slug'    => 'pattern-vintage-retro',
			)
		);

		$this->assertSame( 'Vintage / Retro', Shortcodes::style() );
	}

	/**
	 * Unmapped series slugs fall back cleanly to Title Case without hyphens.
	 */
	public function test_style_falls_back_to_title_case_for_unmapped_slugs(): void {
		$this->mock_pattern(
			array(
				'summary' => '',
				'excerpt' => '',
				'term'    => '',
				'slug'    => 'pattern-custom-weave',
			)
		);

		$this->assertSame( 'Custom Weave', Shortcodes::style() );
	}

	/**
	 * The [md_pdp_eyebrow] shortcode renders a clickable link to the series
	 * archive using the formatted English series name.
	 */
	public function test_eyebrow_renders_clickable_series_link_in_english(): void {
		$this->mock_pattern(
			array(
				'slug' => 'pattern-moroccan-arabic',
			)
		);
		WP_Mock::userFunction( 'get_term_link' )->once()->andReturn( 'https://metal-divider.com/pattern-category/pattern-moroccan-arabic/' );

		$this->assertSame(
			'<a class="pdp-eyebrow pdp-eyebrow--link" href="https://metal-divider.com/pattern-category/pattern-moroccan-arabic/">Moroccan & Arabic Pattern</a>',
			( new Shortcodes() )->eyebrow()
		);
	}

	/**
	 * On Arabic pages, [md_pdp_eyebrow] formats the series with native Arabic
	 * noun-adjective order (`نمط هندسي`) rather than reversed concatenation.
	 */
	public function test_eyebrow_uses_arabic_word_order_on_arabic_locale(): void {
		Languages::force_for_tests( 'ar' );
		$this->mock_pattern(
			array(
				'slug' => 'pattern-geometric',
			)
		);
		WP_Mock::userFunction( 'get_term_link' )->once()->andReturn( 'https://metal-divider.com/ar/pattern-category/pattern-geometric-ar/' );

		$this->assertSame(
			'<a class="pdp-eyebrow pdp-eyebrow--link" href="https://metal-divider.com/ar/pattern-category/pattern-geometric-ar/">نمط هندسي</a>',
			( new Shortcodes() )->eyebrow()
		);
	}

	/**
	 * When the series archive link returns a WP_Error, [md_pdp_eyebrow]
	 * degrades gracefully to a plain `<span class="pdp-eyebrow">`.
	 */
	public function test_eyebrow_degrades_to_span_when_term_link_fails(): void {
		$this->mock_pattern(
			array(
				'slug' => 'pattern-abstract',
			)
		);
		$error                 = new \stdClass();
		$error->md_is_wp_error = true;
		WP_Mock::userFunction( 'get_term_link' )->once()->andReturn( $error );

		$this->assertSame(
			'<span class="pdp-eyebrow">Abstract Pattern</span>',
			( new Shortcodes() )->eyebrow()
		);
	}

	/**
	 * When the series archive link resolves to an empty string, [md_pdp_eyebrow]
	 * degrades gracefully to a plain `<span class="pdp-eyebrow">`.
	 */
	public function test_eyebrow_degrades_to_span_when_term_link_is_empty(): void {
		$this->mock_pattern(
			array(
				'slug' => 'pattern-abstract',
			)
		);
		WP_Mock::userFunction( 'get_term_link' )->once()->andReturn( '' );

		$this->assertSame(
			'<span class="pdp-eyebrow">Abstract Pattern</span>',
			( new Shortcodes() )->eyebrow()
		);
	}

	/**
	 * Outside a product or without a series term, [md_pdp_eyebrow] prints nothing.
	 */
	public function test_eyebrow_is_empty_without_a_series(): void {
		$this->mock_pattern(
			array(
				'slug' => '',
			)
		);

		$this->assertSame( '', ( new Shortcodes() )->eyebrow() );
	}

	/**
	 * A product with no series term has no style word: the assembly
	 * answers nothing rather than a bare slug.
	 */
	public function test_style_is_empty_without_a_series(): void {
		$this->mock_pattern(
			array(
				'summary' => '',
				'excerpt' => '',
				'term'    => '',
				'slug'    => '',
			)
		);

		$this->assertSame( '', Shortcodes::style() );
	}

	/**
	 * The hub's series cards read WooCommerce's own term fields: the
	 * `thumbnail_id` the category screen writes, and the term
	 * description. The defect this guards: the cards read a bespoke
	 * `hero_image` URL meta nothing but a repository command wrote, so
	 * every card rendered an empty media box on production.
	 */
	public function test_series_grid_renders_the_native_term_thumbnail_and_description(): void {
		$term              = new \WP_Term( (object) array() );
		$term->term_id     = 18;
		$term->slug        = 'pattern-abstract';
		$term->name        = 'Abstract';
		$term->description = 'Abstract decorative screen designs.';

		WP_Mock::userFunction( 'get_terms' )->once()->andReturnUsing(
			static function ( array $args ) use ( $term ): array {
				// The visibility filter is the caller's: series_grid asks for
				// every term and then keeps the ones with a catalog-visible
				// pattern (Catalog::series_visible_counts()), because
				// `hide_empty` decides in SQL against a count column that
				// disagrees with WooCommerce's cached product_count meta.
				\PHPUnit\Framework\Assert::assertFalse(
					(bool) $args['hide_empty'],
					'the hub does not delegate visibility to hide_empty'
				);
				return array( $term );
			}
		);
		WP_Mock::userFunction( 'get_term_link' )->once()->andReturn( 'https://site.test/collections/pattern-abstract/' );
		WP_Mock::userFunction( 'get_term_meta' )->once()->with( 18, 'thumbnail_id', true )->andReturn( '1502' );
		// The hub's membership filter: Catalog::series_visible_counts() reads
		// the catalog-visible products once for the whole page, then their
		// product_cat terms.
		WP_Mock::userFunction( 'get_posts' )->zeroOrMoreTimes()->andReturnUsing(
			static fn( array $args = array() ): array => 'ids' === ( $args['fields'] ?? '' ) ? array( 7, 9 ) : array()
		);
		WP_Mock::userFunction( 'wp_get_object_terms' )->zeroOrMoreTimes()->andReturn( array( $term ) );
		WP_Mock::userFunction( 'wp_get_attachment_image_url' )->once()->with( 1502, 'large' )->andReturn( 'https://site.test/uploads/aurum-1024w.webp' );
		// The card draws a ladder now, so the attachment's own srcset is part
		// of its contract (the hub image measured 2048px in a 348px box).
		WP_Mock::userFunction( 'wp_get_attachment_image_srcset' )->once()->with( 1502, 'large' )->andReturn( 'aurum-480w.webp 480w, aurum-1024w.webp 1024w' );
		WP_Mock::userFunction( 'get_post_meta' )->once()->with( 1502, '_wp_attachment_image_alt', true )->andReturn( 'Aurum circle screen' );
		WP_Mock::userFunction( 'wp_get_attachment_metadata' )->once()->with( 1502 )->andReturn(
			array(
				'width'  => 2048,
				'height' => 2048,
				'file'   => '2026/10/aurum-2048w.webp',
				'sizes'  => array(
					'large' => array(
						'file'   => 'aurum-1024w.webp',
						'width'  => 1024,
						'height' => 1024,
					),
				),
			)
		);

		$cards = ( new Shortcodes() )->series_grid();

		$this->assertStringContainsString( 'src="aurum-480w.webp"', $cards, 'the source is the ladder\'s smallest rung: a 348–439px box, and a browser without srcset support should not fetch the master' );
		$this->assertStringContainsString( 'srcset="', $cards, 'the card carries a ladder — the master in a 348px box was the LCP on /collections/' );
		$this->assertStringContainsString( 'alt="Aurum circle screen"', $cards, 'the attachment’s own alt wins' );
		$this->assertStringContainsString( 'width="480" height="480"', $cards, 'the numbers are the drawn file’s own, not the master’s — otherwise the box reserves the wrong ratio' );
		$this->assertStringContainsString( '<p class="cph__card-copy">Abstract decorative screen designs.</p>', $cards );
		$this->assertStringContainsString( '<h3 class="cph__card-title">Abstract</h3>', $cards );
		$this->assertStringNotContainsString( ' style=', $cards, 'zero inline styles (AGENTS.md §5)' );
	}

	/**
	 * A term with no `thumbnail_id` renders no image. The media box carries
	 * the series-name fallback instead of an empty frame, and no placeholder
	 * image is invented.
	 */
	public function test_series_grid_without_a_thumbnail_renders_no_image(): void {
		$term              = new \WP_Term( (object) array() );
		$term->term_id     = 19;
		$term->slug        = 'pattern-asian';
		$term->name        = 'Asian Inspired';
		$term->description = '';

		WP_Mock::userFunction( 'get_terms' )->once()->andReturn( array( $term ) );
		WP_Mock::userFunction( 'get_term_link' )->once()->andReturn( 'https://site.test/collections/pattern-asian/' );
		$this->mock_hub_membership( $term );
		WP_Mock::userFunction( 'get_term_meta' )->once()->with( 19, 'thumbnail_id', true )->andReturn( '' );

		$cards = ( new Shortcodes() )->series_grid();

		$this->assertStringContainsString( '<span class="cph__media-fallback">Asian Inspired</span>', $cards );
		$this->assertStringNotContainsString( '<img', $cards );
	}

	/**
	 * A term whose attachment has no alt text falls back to the term
	 * name, as the card's own copy would read it aloud.
	 */
	public function test_series_grid_falls_back_to_the_term_name_for_a_missing_alt(): void {
		$term          = new \WP_Term( (object) array() );
		$term->term_id = 20;
		$term->slug    = 'pattern-geometric';
		$term->name    = 'Geometric';

		WP_Mock::userFunction( 'get_terms' )->once()->andReturn( array( $term ) );
		WP_Mock::userFunction( 'get_term_link' )->once()->andReturn( 'https://site.test/collections/pattern-geometric/' );
		$this->mock_hub_membership( $term );
		WP_Mock::userFunction( 'get_term_meta' )->once()->with( 20, 'thumbnail_id', true )->andReturn( '1503' );
		WP_Mock::userFunction( 'wp_get_attachment_image_url' )->once()->with( 1503, 'large' )->andReturn( 'https://site.test/uploads/grid-1024w.webp' );
		// The card draws a ladder now, so the attachment's own srcset is part
		// of its contract (the hub image measured 2048px in a 348px box).
		WP_Mock::userFunction( 'wp_get_attachment_image_srcset' )->once()->with( 1503, 'large' )->andReturn( 'grid-480w.webp 480w, grid-1024w.webp 1024w' );
		WP_Mock::userFunction( 'get_post_meta' )->once()->with( 1503, '_wp_attachment_image_alt', true )->andReturn( '' );
		WP_Mock::userFunction( 'wp_get_attachment_metadata' )->once()->with( 1503 )->andReturn( array() );

		$cards = ( new Shortcodes() )->series_grid();

		$this->assertStringContainsString( 'alt="Geometric"', $cards, 'the term name stands in for a missing alt' );
		$this->assertStringNotContainsString( 'width=', $cards, 'dimensions are omitted when the metadata has none' );
	}

	/**
	 * A term whose thumbnail attachment is gone renders no image at all —
	 * never a `src=""` — and the rest of the grid still renders.
	 */
	public function test_series_grid_skips_an_unresolvable_attachment(): void {
		$gone          = new \WP_Term( (object) array() );
		$gone->term_id = 22;
		$gone->slug    = 'pattern-landscape';
		$gone->name    = 'Landscape';

		WP_Mock::userFunction( 'get_terms' )->once()->andReturn( array( $gone ) );
		WP_Mock::userFunction( 'get_term_link' )->once()->andReturn( 'https://site.test/collections/pattern-landscape/' );
		$this->mock_hub_membership( $gone );
		WP_Mock::userFunction( 'get_term_meta' )->once()->with( 22, 'thumbnail_id', true )->andReturn( '1601' );
		// The card asks for `large` first and only falls back to `full` when
		// that size is gone, so an unresolvable attachment answers both.
		WP_Mock::userFunction( 'wp_get_attachment_image_url' )->once()->with( 1601, 'large' )->andReturn( false );
		WP_Mock::userFunction( 'wp_get_attachment_image_url' )->once()->with( 1601, 'full' )->andReturn( false );

		$cards = ( new Shortcodes() )->series_grid();

		$this->assertStringContainsString( '<span class="cph__media-fallback">Landscape</span>', $cards );
		$this->assertStringNotContainsString( 'src=""', $cards );
		$this->assertStringContainsString( '<h3 class="cph__card-title">Landscape</h3>', $cards, 'the card still carries its title' );
	}


	/**
	 * The related cards render the WooCommerce related products in the
	 * replica's card markup.
	 */
	public function test_related_renders_the_cards(): void {
		WP_Mock::userFunction( 'get_post' )->zeroOrMoreTimes()->andReturn( $this->product_post() );
		WP_Mock::userFunction( 'get_post_meta' )->zeroOrMoreTimes()->andReturn( '' );
		WP_Mock::userFunction( 'get_the_terms' )->zeroOrMoreTimes()->andReturn( array( self::term( 'pattern-abstract' ) ) );
		// Two callers reach get_posts here: the family's membership query
		// (asks for ids) and the partial lookup (asks for a lc_partial post).
		WP_Mock::userFunction( 'get_posts' )->zeroOrMoreTimes()->andReturnUsing(
			static fn( array $args = array() ): array => 'ids' === ( $args['fields'] ?? '' ) ? array( 11 ) : array()
		);
		WP_Mock::userFunction( 'get_permalink' )->andReturn( 'https://site.test/pattern/zelda-architectural-metal-screen-pattern/' );
		WP_Mock::userFunction( 'get_the_post_thumbnail_url' )->andReturn( 'https://site.test/wp-content/uploads/zelda.jpg' );
		WP_Mock::userFunction( 'get_the_title' )->andReturn( 'Zelda | Architectural Metal Screen Pattern' );

		$cards = ( new Shortcodes() )->related();

		$this->assertStringContainsString( 'class="pdp-related-card gs-reveal"', $cards );
		$this->assertStringContainsString( '<h3>Zelda</h3>', $cards );
		$this->assertStringNotContainsString( ' style=', $cards, 'zero inline styles (AGENTS.md §5)' );
	}

	/**
	 * The neighbours come from the pattern's own series, capped at four.
	 *
	 * Four is the widest row `pdp.css` lays out (Shortcodes::RELATED_LIMIT);
	 * the old site's own samples carried three and four side by side. The
	 * selection is the family's, not WooCommerce's related set: measured
	 * 2026-10-30, `wc_get_related_products()` unions shared *tags* into its
	 * answer and shuffles it, so it returned four patterns that were not in
	 * the "family" the heading names.
	 */
	public function test_related_lists_the_family_capped_at_four(): void {
		WP_Mock::userFunction( 'get_post' )->zeroOrMoreTimes()->andReturn( $this->product_post() );
		WP_Mock::userFunction( 'get_post_meta' )->zeroOrMoreTimes()->andReturn( '' );
		WP_Mock::userFunction( 'get_the_terms' )->zeroOrMoreTimes()->andReturn( array( self::term( 'pattern-abstract' ) ) );
		WP_Mock::userFunction( 'get_the_title' )->andReturn( 'Akira | Architectural Metal Screen Pattern' );
		WP_Mock::userFunction( 'get_posts' )->zeroOrMoreTimes()->andReturnUsing(
			static fn( array $args = array() ): array => 'ids' === ( $args['fields'] ?? '' ) ? array( 7, 11, 12, 13, 14 ) : array()
		);
		WP_Mock::userFunction( 'get_permalink' )->andReturn( 'https://site.test/pattern/akira/' );
		WP_Mock::userFunction( 'get_the_post_thumbnail_url' )->andReturn( 'https://site.test/uploads/akira.jpg' );

		$cards = ( new Shortcodes() )->related();

		$this->assertSame( 4, Shortcodes::RELATED_LIMIT, 'the ceiling the adjacent grid draws four tracks for' );
		$this->assertSame(
			4,
			substr_count( $cards, 'class="pdp-related-card gs-reveal"' ),
			'four neighbours render four cards'
		);
		// The pattern's own id is in the family and must not be listed. The
		// mock answers every id with the same product, so the count is the
		// observable: five ids minus this one leaves four, and had the self id
		// been included the list would have held five capped to four of the
		// wrong set with no way to see it — so the id list itself is asserted.
		$family = ( new \MetalDivider\Site\Catalog() )->adjacent( 7, Shortcodes::RELATED_LIMIT );
		$this->assertSame( array( 11, 12, 13, 14 ), $family, 'the pattern\'s own id is skipped before the cap applies' );
	}

	/**
	 * Four is a ceiling and not a quota: a family with three other members
	 * renders three cards, not three stretched or a fourth invented.
	 *
	 * The old site's own samples ran 3 and 4, so the grid follows the cards
	 * rather than the cards being padded to the grid.
	 */
	public function test_related_draws_a_short_list_as_it_is(): void {
		WP_Mock::userFunction( 'get_post' )->zeroOrMoreTimes()->andReturn( $this->product_post() );
		WP_Mock::userFunction( 'get_post_meta' )->zeroOrMoreTimes()->andReturn( '' );
		WP_Mock::userFunction( 'get_the_terms' )->zeroOrMoreTimes()->andReturn( array( self::term( 'pattern-abstract' ) ) );
		WP_Mock::userFunction( 'get_the_title' )->andReturn( 'Akira | Architectural Metal Screen Pattern' );
		WP_Mock::userFunction( 'get_posts' )->zeroOrMoreTimes()->andReturnUsing(
			static fn( array $args = array() ): array => 'ids' === ( $args['fields'] ?? '' ) ? array( 11, 12, 13 ) : array()
		);
		WP_Mock::userFunction( 'get_permalink' )->andReturn( 'https://site.test/pattern/akira/' );
		WP_Mock::userFunction( 'get_the_post_thumbnail_url' )->andReturn( 'https://site.test/uploads/akira.jpg' );

		$cards = ( new Shortcodes() )->related();

		$this->assertSame(
			3,
			substr_count( $cards, 'class="pdp-related-card gs-reveal"' ),
			'three neighbours draw three cards: no fourth card is invented to fill the row'
		);
	}

	/**
	 * When the current pattern carries a numeric open_area, Catalog::adjacent()
	 * ranks same-series neighbours by ascending open-area proximity so buyers
	 * compare genuinely adjacent visual density.
	 */
	public function test_adjacent_ranks_neighbours_by_open_area_proximity(): void {
		$open_areas = array(
			7  => '42',
			11 => '15',
			12 => '40',
			13 => '45',
			14 => '70',
			15 => '42',
		);
		WP_Mock::userFunction( 'get_the_terms' )->zeroOrMoreTimes()->andReturn( array( self::term( 'pattern-abstract' ) ) );
		WP_Mock::userFunction( 'get_posts' )->zeroOrMoreTimes()->andReturn( array( 7, 11, 12, 13, 14, 15 ) );
		WP_Mock::userFunction( 'get_post_meta' )->zeroOrMoreTimes()->andReturnUsing(
			static fn( int $id, string $key ): string => 'open_area' === $key ? ( $open_areas[ $id ] ?? '' ) : ''
		);

		$family = ( new \MetalDivider\Site\Catalog() )->adjacent( 7, 4 );
		$this->assertSame( array( 15, 12, 13, 11 ), $family );
	}

	/**
	 * Variant A PDP engineering shortcodes derive accurate numeric scale metrics.
	 */
	public function test_pdp_engineering_shortcodes_derive_numeric_scale_metrics(): void {
		$this->mock_product_meta( 'open_area', '42' );
		$shortcodes = new Shortcodes();
		$this->assertSame( '42', $shortcodes->open_area_num() );
		$this->assertSame( 'balanced', $shortcodes->open_area_zone() );
		$this->assertSame( '58', $shortcodes->privacy_pct() );
		$this->assertSame( '42', $shortcodes->daylight_pct() );
		$this->assertSame( '77', $shortcodes->rigidity_pct() );
		$this->assertSame( 'Balanced', $shortcodes->visual_density() );
		$this->assertSame( 'On request', $shortcodes->repeat_behavior() );
	}

	/**
	 * Variant A PDP engineering shortcodes never invent fake 0% values for the
	 * 16 On-request patterns.
	 */
	public function test_pdp_engineering_shortcodes_handle_on_request_without_fake_zero(): void {
		$this->mock_product_meta( 'open_area', '' );
		$shortcodes = new Shortcodes();
		$this->assertSame( 'custom', $shortcodes->open_area_num() );
		$this->assertNotSame( '0', $shortcodes->open_area_num() );
		$this->assertSame( 'custom', $shortcodes->open_area_zone() );
		$this->assertSame( '—', $shortcodes->privacy_pct() );
		$this->assertSame( '—', $shortcodes->daylight_pct() );
		$this->assertSame( '—', $shortcodes->rigidity_pct() );
	}

	/**
	 * The hero background is the first scene, with the attachment's real
	 * dimensions and the decorative empty alt the old theme used.
	 */
	public function test_image_hero_is_the_first_scene_with_its_real_dimensions(): void {
		$this->mock_media_product(
			array(
				101 => array(
					'role'   => 'finish preview',
					'alt'    => 'Akira finish preview',
					'width'  => 400,
					'height' => 800,
				),
				102 => array(
					'role'   => 'accent render',
					'alt'    => 'Akira accent render',
					'width'  => 3000,
					'height' => 1700,
				),
				103 => array(
					'role'   => 'installed screen scene',
					'alt'    => 'Akira installed screen scene',
					'width'  => 1353,
					'height' => 820,
				),
				104 => array(
					'role'   => 'official installation scene',
					'alt'    => 'Akira official installation scene 2',
					'width'  => 1000,
					'height' => 563,
				),
			)
		);

		$image = ( new Shortcodes() )->image( array( 'slot' => 'hero-bg' ) );

		$this->assertStringContainsString( 'src="https://site.test/uploads/103.webp"', $image );
		$this->assertStringContainsString( 'alt=""', $image, 'the hero is the decorative background' );
		$this->assertStringContainsString( 'width="1353" height="820"', $image );
		$this->assertStringContainsString( 'loading="eager"', $image );
	}

	/**
	 * The plate is the first detail, ahead of a finish.
	 */
	public function test_image_plate_prefers_the_first_detail(): void {
		$this->mock_media_product(
			array(
				101 => array(
					'role'   => 'installed screen scene',
					'alt'    => 'Akira installed screen scene',
					'width'  => 1353,
					'height' => 820,
				),
				102 => array(
					'role'   => 'finish preview',
					'alt'    => 'Akira finish preview',
					'width'  => 400,
					'height' => 800,
				),
				103 => array(
					'role'   => 'detail reference',
					'alt'    => 'Akira pattern detail reference',
					'width'  => 1000,
					'height' => 1998,
				),
				104 => array(
					'role'   => 'accent render',
					'alt'    => 'Akira accent render',
					'width'  => 1500,
					'height' => 850,
				),
			)
		);

		$image = ( new Shortcodes() )->image( array( 'slot' => 'plate' ) );

		$this->assertStringContainsString( 'src="https://site.test/uploads/103.webp"', $image );
		$this->assertStringContainsString( 'alt="Akira pattern detail reference"', $image );
		$this->assertStringContainsString( 'width="1000" height="1998"', $image );
		// The plate is the pattern preview on the first screen. It used to be
		// asserted lazy, which wrote the defect into the contract: the hero came
		// out eager only because it happens to be decorative, and the plate —
		// decorative or not — came out lazy and stayed blank until the visitor
		// scrolled (measured on production 2026-10-29, all 146 pattern pages).
		$this->assertStringContainsString( 'loading="eager"', $image, 'the plate is above the fold' );
		$this->assertStringContainsString( 'fetchpriority="high"', $image, 'and it is the first paint' );
	}

	/**
	 * Without a detail, the plate falls back to the first finish.
	 */
	public function test_image_plate_falls_back_to_the_first_finish(): void {
		$this->mock_media_product(
			array(
				101 => array(
					'role' => 'installed screen scene',
					'alt'  => 'Akira installed screen scene',
				),
				102 => array(
					'role' => 'finish preview',
					'alt'  => 'Akira finish preview',
				),
				103 => array(
					'role' => 'accent render',
					'alt'  => 'Akira accent render',
				),
			)
		);

		$image = ( new Shortcodes() )->image( array( 'slot' => 'plate' ) );

		$this->assertStringContainsString( 'src="https://site.test/uploads/102.webp"', $image );
	}

	/**
	 * A pattern with no detail and no finish takes the **second** accent for
	 * its plate, because the first accent is the wide band's.
	 *
	 * This is the class the catalogue actually carries: measured on the dev
	 * instance 2026-10-29 (151 published patterns), `detail` appears in 3
	 * product galleries and `finish` in 2, while `accent` appears in 96 —
	 * four to six per product. The old two-class order therefore resolved a
	 * plate on 5 patterns and left 141 hero sections with no plate at all,
	 * silently (`.pdp-hero-plate:empty` hides the frame and the hero grid
	 * collapses to one column, so nothing looked broken).
	 *
	 * Taking `accent[0]` instead would fill the plate and empty the wide band
	 * on every one of those patterns; that is why the pool is sliced.
	 */
	public function test_image_plate_takes_the_second_accent_and_leaves_the_first_for_the_wide_band(): void {
		$this->mock_media_product(
			array(
				101 => array(
					'role' => 'installed screen scene',
					'alt'  => 'Akira installed screen scene',
				),
				102 => array(
					'role' => 'accent render',
					'alt'  => 'Akira accent render',
				),
				103 => array(
					'role' => 'accent render',
					'alt'  => 'Akira accent render 2',
				),
				104 => array(
					'role' => 'official installation scene',
					'alt'  => 'Akira official installation scene',
				),
			)
		);
		$shortcodes = new Shortcodes();

		$plate = $shortcodes->image( array( 'slot' => 'plate' ) );
		$this->assertStringContainsString( 'src="https://site.test/uploads/103.webp"', $plate, 'the plate takes the second accent, not the first' );
		$this->assertStringContainsString( 'alt="Akira accent render 2"', $plate );

		$this->assertStringContainsString(
			'src="https://site.test/uploads/102.webp"',
			$shortcodes->image( array( 'slot' => 'wide' ) ),
			'the first accent stays free for the wide band'
		);
		$this->assertStringContainsString(
			'src="https://site.test/uploads/104.webp"',
			$shortcodes->image( array( 'slot' => 'square' ) ),
			'the square keeps the second scene, which is what leaves the first accent free'
		);
		$this->assertTrue( $shortcodes->has_image( 'plate' ), 'and the guard agrees, so the plate frame is drawn' );
	}

	/**
	 * Without a second scene the square takes the first accent, and the wide
	 * band is empty: one image never fills two slots.
	 *
	 * This is the catalogue's commonest shape (146 patterns hold one scene,
	 * 55 of them with no accent at all), and it is why the wide band draws on
	 * four patterns and not ninety-six. Asserted so the trade is explicit: a
	 * later change that made the wide band "always show something" would have
	 * to reuse the square's image and would fail here.
	 */
	public function test_image_wide_stays_empty_when_the_square_took_the_first_accent(): void {
		$this->mock_media_product(
			array(
				101 => array(
					'role' => 'installed screen scene',
					'alt'  => 'Akira installed screen scene',
				),
				102 => array(
					'role' => 'accent render',
					'alt'  => 'Akira accent render',
				),
				103 => array(
					'role' => 'accent render',
					'alt'  => 'Akira accent render 2',
				),
			)
		);
		$shortcodes = new Shortcodes();

		$this->assertStringContainsString( 'src="https://site.test/uploads/102.webp"', $shortcodes->image( array( 'slot' => 'square' ) ) );
		$this->assertSame( '', $shortcodes->image( array( 'slot' => 'wide' ) ) );
		$this->assertFalse( $shortcodes->has_image( 'wide' ), 'and the guard agrees, so no empty 21:9 frame is drawn' );
	}

	/**
	 * With the accents spent on the square, the plate takes a scene.
	 *
	 * The hero holds the first scene; the second one is the square's by
	 * right, so the plate gets the third — and when there is no third the
	 * plate is simply absent rather than borrowing a used image.
	 */
	public function test_image_plate_falls_back_to_a_scene_when_the_accents_are_spent(): void {
		$this->mock_media_product(
			array(
				101 => array(
					'role' => 'installed screen scene',
					'alt'  => 'Akira installed screen scene',
				),
				102 => array(
					'role' => 'accent render',
					'alt'  => 'Akira accent render',
				),
				103 => array(
					'role' => 'official installation scene',
					'alt'  => 'Akira official installation scene',
				),
				104 => array(
					'role' => 'local installation scene',
					'alt'  => 'Akira local installation scene',
				),
			)
		);

		$image = ( new Shortcodes() )->image( array( 'slot' => 'plate' ) );

		$this->assertStringContainsString( 'src="https://site.test/uploads/103.webp"', $image, 'the second scene, because the only accent is the wide band' );
	}

	/**
	 * A flat pattern sample fills the plate only when nothing else can.
	 *
	 * Four patterns own no photograph the hero has not taken and no accent:
	 * poseidon, pebble-creek, funk and alhambra. Their galleries hold one
	 * landscape scene plus one `pattern render`, so the class chain leaves
	 * them solo — which is what the old site did as well (its alhambra page
	 * carries the `pdp-hero-plate` rules and `pdp-hero-solo`, with no plate
	 * element), so this is an upgrade the owner asked for, not a replica gap.
	 *
	 * The sample is the right picture and a repeated photograph is not: the
	 * hero background is that same scene at `object-fit: cover` under a scrim
	 * that still leaves 58% of it visible at the right edge, and the plate
	 * sits at that edge. A sample reads as a pattern swatch — measured on all
	 * four, the 3:4 centre crop keeps only repeating pattern.
	 *
	 * `reference image` is not the same thing and stays out: on poseidon that
	 * role is the bedroom-wide shot with the screen as background, which a
	 * portrait crop turns into a photo of a bed.
	 */
	public function test_image_plate_falls_back_to_a_pattern_sample(): void {
		$this->mock_media_product(
			array(
				101 => array(
					'role' => 'installed screen scene',
					'alt'  => 'Akira installed screen scene',
				),
				102 => array(
					'role' => 'pattern render',
					'alt'  => 'Akira pattern render',
				),
			)
		);
		$shortcodes = new Shortcodes();

		$this->assertStringContainsString(
			'src="https://site.test/uploads/102.webp"',
			$shortcodes->image( array( 'slot' => 'plate' ) ),
			'the sample fills the frame when the scene is the hero'
		);
		$this->assertTrue( $shortcodes->has_image( 'plate' ), 'the frame is drawn around the sample' );
	}

	/**
	 * A `reference image` gets no frame even as the last resort.
	 *
	 * On poseidon that role is a wide bedroom shot in which the screen is
	 * background furniture; a 3:4 centre crop keeps the ceiling fan, half the
	 * bed and the rug. It is not a sample and not a hero shot, so the frame
	 * stays off and the hero keeps its solo layout.
	 */
	public function test_image_plate_does_not_reach_for_a_reference_image(): void {
		$this->mock_media_product(
			array(
				101 => array(
					'role' => 'installed screen scene',
					'alt'  => 'Akira installed screen scene',
				),
				102 => array(
					'role' => 'reference image',
					'alt'  => 'Akira reference image',
				),
			)
		);
		$shortcodes = new Shortcodes();

		$this->assertSame( '', $shortcodes->image( array( 'slot' => 'plate' ) ) );
		$this->assertFalse( $shortcodes->has_image( 'plate' ), 'no frame is drawn around a room shot' );
	}

	/**
	 * A pattern whose only non-scene image is a cut sheet still gets no
	 * plate: a CAD drawing in a 3:4 hero portrait is not the pattern.
	 *
	 * The catalogue's cut sheets are 96 of them and every one is portrait
	 * (median 0.77), so the ratio alone would not exclude them — the class
	 * does.
	 */
	public function test_image_plate_does_not_take_a_cut_sheet(): void {
		$this->mock_media_product(
			array(
				101 => array(
					'role' => 'installed screen scene',
					'alt'  => 'Akira installed screen scene',
				),
				102 => array(
					'role' => 'cut sheet',
					'alt'  => 'Akira cut sheet',
				),
			)
		);
		$shortcodes = new Shortcodes();

		$this->assertSame( '', $shortcodes->image( array( 'slot' => 'plate' ) ) );
		$this->assertFalse( $shortcodes->has_image( 'plate' ), 'no frame is drawn around a cut sheet' );
	}

	/** The design-intent square finishes transparent accent artwork while leaving installation images untouched. */
	public function test_only_square_accent_renders_receive_the_engineering_finish(): void {
		$this->mock_media_product(
			array(
				101 => array(
					'role' => 'installed screen scene',
					'alt'  => 'Akira installed screen',
				),
				102 => array(
					'role' => 'finish preview',
					'alt'  => 'Akira finish',
				),
				103 => array(
					'role' => 'accent render',
					'alt'  => 'Akira accent',
				),
			)
		);
		$shortcodes = new Shortcodes();
		$this->assertStringContainsString( 'data-pdp-cutout', $shortcodes->image( array( 'slot' => 'square' ) ) );
		$this->assertStringNotContainsString( 'data-pdp-cutout', $shortcodes->image( array( 'slot' => 'hero-bg' ) ) );
	}

	/**
	 * The square is the second scene, not the first (which is the hero).
	 */
	public function test_image_square_is_the_second_scene(): void {
		$this->mock_media_product(
			array(
				101 => array(
					'role' => 'installed screen scene',
					'alt'  => 'Akira installed screen scene',
				),
				102 => array(
					'role' => 'official installation scene',
					'alt'  => 'Akira official installation scene 2',
				),
				103 => array(
					'role' => 'finish preview',
					'alt'  => 'Akira finish preview',
				),
			)
		);

		$image = ( new Shortcodes() )->image( array( 'slot' => 'square' ) );

		$this->assertStringContainsString( 'src="https://site.test/uploads/102.webp"', $image );
		$this->assertStringContainsString( 'alt="Akira official installation scene 2"', $image );
		$this->assertStringNotContainsString( 'data-pdp-cutout', $image );
	}

	/**
	 * Without a second scene, the square falls back to the first accent.
	 */
	public function test_image_square_falls_back_to_the_first_accent(): void {
		$this->mock_media_product(
			array(
				101 => array(
					'role' => 'installed screen scene',
					'alt'  => 'Akira installed screen scene',
				),
				102 => array(
					'role' => 'finish preview',
					'alt'  => 'Akira finish preview',
				),
				103 => array(
					'role' => 'accent render',
					'alt'  => 'Akira accent render',
				),
			)
		);

		$image = ( new Shortcodes() )->image( array( 'slot' => 'square' ) );

		$this->assertStringContainsString( 'src="https://site.test/uploads/103.webp"', $image );
	}

	/**
	 * The wide slot takes the first accent only when no other slot used it.
	 */
	public function test_image_wide_is_the_first_accent_only_when_unused(): void {
		$this->mock_media_product(
			array(
				101 => array(
					'role' => 'installed screen scene',
					'alt'  => 'Akira installed screen scene',
				),
				102 => array(
					'role' => 'official installation scene',
					'alt'  => 'Akira official installation scene 2',
				),
				103 => array(
					'role' => 'finish preview',
					'alt'  => 'Akira finish preview',
				),
				104 => array(
					'role' => 'accent render',
					'alt'  => 'Akira accent render',
				),
			)
		);
		$shortcodes = new Shortcodes();

		$this->assertStringContainsString( 'src="https://site.test/uploads/104.webp"', $shortcodes->image( array( 'slot' => 'wide' ) ) );
	}

	/**
	 * When the first accent is already the square, wide is hidden.
	 */
	public function test_image_wide_is_hidden_when_the_first_accent_is_taken(): void {
		$this->mock_media_product(
			array(
				101 => array(
					'role' => 'installed screen scene',
					'alt'  => 'Akira installed screen scene',
				),
				102 => array(
					'role' => 'finish preview',
					'alt'  => 'Akira finish preview',
				),
				103 => array(
					'role' => 'accent render',
					'alt'  => 'Akira accent render',
				),
			)
		);

		$this->assertSame( '', ( new Shortcodes() )->image( array( 'slot' => 'wide' ) ) );
	}

	/**
	 * A two-image pattern (scene + sample) fills the hero and the plate, and
	 * leaves square and wide empty.
	 *
	 * This is the shape of poseidon, pebble-creek, funk and alhambra: one
	 * landscape scene plus one `pattern render`. The plate takes the sample
	 * (see test_image_plate_falls_back_to_a_pattern_sample for why a sample
	 * beats repeating the hero's photograph), `square` needs a second scene
	 * and there is none, and `wide` holds the first accent and there is no
	 * accent at all.
	 */
	public function test_image_two_image_pattern_fills_the_plate_with_its_sample(): void {
		$this->mock_media_product(
			array(
				101 => array(
					'role' => 'installed screen scene',
					'alt'  => 'Pebble Creek installed screen scene',
				),
				102 => array(
					'role' => 'pattern render',
					'alt'  => 'Pebble Creek pattern render',
				),
			)
		);
		$shortcodes = new Shortcodes();

		$this->assertStringContainsString( 'src="https://site.test/uploads/101.webp"', $shortcodes->image( array( 'slot' => 'hero-bg' ) ) );
		$this->assertStringContainsString( 'src="https://site.test/uploads/102.webp"', $shortcodes->image( array( 'slot' => 'plate' ) ) );
		$this->assertSame( '', $shortcodes->image( array( 'slot' => 'square' ) ) );
		$this->assertSame( '', $shortcodes->image( array( 'slot' => 'wide' ) ) );
	}

	/**
	 * The template's frames ask this predicate, so it must answer exactly
	 * where image() draws — the two are one resolution, not two.
	 */
	public function test_has_image_agrees_with_the_drawn_slots(): void {
		$this->mock_media_product(
			array(
				101 => array(
					'role' => 'installed screen scene',
					'alt'  => 'Pebble Creek installed screen scene',
				),
				102 => array(
					'role' => 'detail reference',
					'alt'  => 'Pebble Creek pattern detail reference',
				),
			)
		);
		$shortcodes = new Shortcodes();

		foreach ( array( 'hero-bg', 'plate', 'square', 'wide' ) as $slot ) {
			$this->assertSame(
				'' !== $shortcodes->image( array( 'slot' => $slot ) ),
				$shortcodes->has_image( $slot ),
				"{$slot}: the frame predicate and the drawn element agree"
			);
		}
		$this->assertTrue( $shortcodes->has_image( 'plate' ) );
		$this->assertFalse( $shortcodes->has_image( 'square' ), 'no second scene, no accent: the square frame stays out of the DOM' );
	}

	/**
	 * An unknown slot and a non-product context draw nothing, so neither
	 * may claim a frame.
	 */
	public function test_has_image_is_false_without_a_slot_or_a_product(): void {
		WP_Mock::userFunction( 'get_post' )->zeroOrMoreTimes()->andReturn( null );

		$shortcodes = new Shortcodes();
		$this->assertFalse( $shortcodes->has_image( 'plate' ) );
		$this->assertFalse( $shortcodes->has_image( 'nonsense' ) );
	}

	/**
	 * The template's guard and its element resolve the slot once, not once
	 * each — on different objects, which is how LiveCanvas actually calls
	 * them.
	 *
	 * The PDP asks `[lc_if condition="md_pdp_slot_has_image" param="plate"]`
	 * and then renders `[md_pdp_image slot="plate"]`. The guard goes through
	 * the global function, which builds its own Shortcodes instance, so an
	 * instance property would memoize nothing. This counts the underlying
	 * reads: the gallery once per product, and each attachment's role/alt
	 * once however many slots ask.
	 */
	public function test_the_guard_and_the_element_resolve_a_slot_once(): void {
		Shortcodes::flush();
		$fixture = $this->mock_products(
			array(
				7 => array(
					101 => array(
						'role' => 'installed screen scene',
						'alt'  => 'Akira installed screen scene',
					),
					102 => array(
						'role' => 'detail reference',
						'alt'  => 'Akira pattern detail reference',
					),
				),
			)
		);

		// Every slot twice, each pair on a fresh instance: guard, then element.
		foreach ( array( 'hero-bg', 'plate', 'square', 'wide' ) as $slot ) {
			( new Shortcodes() )->has_image( $slot );
			( new Shortcodes() )->image( array( 'slot' => $slot ) );
		}

		$this->assertSame( 1, $fixture['counts']->gallery, 'the gallery is read once for the product, however many slots ask' );
		$this->assertSame(
			count( $fixture['media'] ),
			$fixture['counts']->class_reads,
			'each attachment is classified once, not once per slot that asks about it'
		);
	}

	/**
	 * Two products rendered in one request keep their own slots: the memo is
	 * keyed by product id, so a second product can never answer for the
	 * first.
	 */
	public function test_the_slot_memo_does_not_leak_between_products(): void {
		Shortcodes::flush();
		$fixture = $this->mock_products(
			array(
				7 => array(
					101 => array(
						'role' => 'installed screen scene',
						'alt'  => 'First installed screen scene',
					),
				),
				8 => array(
					201 => array(
						'role' => 'installed screen scene',
						'alt'  => 'Second installed screen scene',
					),
				),
			)
		);

		$shortcodes = new Shortcodes();

		foreach ( array( array( 7, '101' ), array( 8, '201' ), array( 7, '101' ) ) as $case ) {
			$GLOBALS['md_current_post'] = $fixture['posts'][ $case[0] ]; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- the fixture's own global, named after the plugin prefix.
			$this->assertStringContainsString(
				"uploads/{$case[1]}.webp",
				$shortcodes->image( array( 'slot' => 'hero-bg' ) ),
				"product {$case[0]} resolves its own hero"
			);
			$this->assertTrue( $shortcodes->has_image( 'hero-bg' ) );
		}
		// The gallery is read once per product, and the first product's
		// answer is reused rather than recomputed on its second visit.
		$this->assertSame( 2, $fixture['counts']->gallery );
	}

	/**
	 * The eleven-word role vocabulary does not cover every old alt: the
	 * sixty "pattern installation scene visualization" images are unknown
	 * roles whose alt the old substring classifier reads as a scene.
	 */
	public function test_image_unknown_role_falls_back_to_the_old_alt_classification(): void {
		$this->mock_media_product(
			array(
				101 => array(
					'role' => 'unknown',
					'alt'  => 'Zelda pattern installation scene visualization',
				),
				102 => array(
					'role' => 'accent render',
					'alt'  => 'Zelda accent render',
				),
			)
		);

		$image = ( new Shortcodes() )->image( array( 'slot' => 'hero-bg' ) );

		$this->assertStringContainsString( 'src="https://site.test/uploads/101.webp"', $image );
	}

	/**
	 * A pattern render whose alt carries "room divider" is a scene under
	 * the old classifier (the Winderoo case), so it can fill the hero.
	 */
	public function test_image_pattern_render_with_a_room_divider_alt_is_a_scene(): void {
		$this->mock_media_product(
			array(
				101 => array(
					'role' => 'pattern render',
					'alt'  => 'Winderoo Decorative Room Divider pattern render',
				),
			)
		);

		$image = ( new Shortcodes() )->image( array( 'slot' => 'hero-bg' ) );

		$this->assertStringContainsString( 'src="https://site.test/uploads/101.webp"', $image );
	}

	/**
	 * Without any scene the hero is hidden; the plate still takes the old
	 * pos0 and the square stays hidden (the no-hero fallback).
	 */
	public function test_image_without_a_scene_hides_the_hero(): void {
		$this->mock_media_product(
			array(
				101 => array(
					'role' => 'finish preview',
					'alt'  => 'Akira finish preview',
				),
				102 => array(
					'role' => 'accent render',
					'alt'  => 'Akira accent render',
				),
			)
		);
		$shortcodes = new Shortcodes();

		$this->assertSame( '', $shortcodes->image( array( 'slot' => 'hero-bg' ) ) );
		$this->assertStringContainsString( 'src="https://site.test/uploads/101.webp"', $shortcodes->image( array( 'slot' => 'plate' ) ) );
		$this->assertSame( '', $shortcodes->image( array( 'slot' => 'square' ) ) );
	}

	/**
	 * Unknown dimensions are omitted rather than invented.
	 */
	public function test_image_omits_dimensions_when_the_attachment_has_none(): void {
		$this->mock_media_product(
			array(
				101 => array(
					'role' => 'installed screen scene',
					'alt'  => 'Akira installed screen scene',
				),
			)
		);

		$image = ( new Shortcodes() )->image( array( 'slot' => 'hero-bg' ) );

		$this->assertStringNotContainsString( 'width=', $image );
		$this->assertStringNotContainsString( 'height=', $image );
	}

	/**
	 * A missing attachment alt falls back to the product title, as the old
	 * template did (hero stays decorative and keeps the empty alt).
	 */
	public function test_image_plate_falls_back_to_the_product_title_for_a_missing_alt(): void {
		$this->mock_media_product(
			array(
				101 => array(
					'role' => 'installed screen scene',
					'alt'  => 'Akira installed screen scene',
				),
				102 => array(
					'role' => 'detail reference',
					'alt'  => '',
				),
			)
		);

		$image = ( new Shortcodes() )->image( array( 'slot' => 'plate' ) );

		$this->assertStringContainsString( 'alt="Akira | Architectural Metal Screen Pattern"', $image );
	}

	/**
	 * The three photographic slots never share one attachment.
	 */
	public function test_image_slots_never_share_an_attachment(): void {
		$this->mock_media_product(
			array(
				101 => array(
					'role' => 'installed screen scene',
					'alt'  => 'Akira installed screen scene',
				),
				102 => array(
					'role' => 'official installation scene',
					'alt'  => 'Akira official installation scene 2',
				),
				103 => array(
					'role' => 'finish preview',
					'alt'  => 'Akira finish preview',
				),
				104 => array(
					'role' => 'accent render',
					'alt'  => 'Akira accent render',
				),
			)
		);
		$shortcodes = new Shortcodes();
		$sources    = array();
		foreach ( array( 'hero-bg', 'plate', 'square', 'wide' ) as $slot ) {
			if ( preg_match( '/src="([^"]+)"/', $shortcodes->image( array( 'slot' => $slot ) ), $matches ) ) {
				$sources[] = $matches[1];
			}
		}

		$this->assertSame( $sources, array_values( array_unique( $sources ) ), 'no image fills two slots' );
	}

	/**
	 * One product media fixture, keyed by attachment id in media order:
	 * the first id is the featured image, the rest the gallery. Each entry
	 * carries the attachment's `_md_role`, alt and real dimensions.
	 *
	 * @param array<int, array<string, mixed>> $media The attachment fixtures.
	 */
	private function mock_media_product( array $media ): void {
		$ids       = array_keys( $media );
		$thumbnail = (int) $ids[0];
		$gallery   = array_map( 'intval', array_slice( $ids, 1 ) );

		// Every mock hands out a WP_Post (the WordPress contract), never a
		// bare stdClass: a bare object silently omits the members the
		// production code is entitled to read, and the next reader added to
		// the assembly turns that omission into a fatal in the suite.
		WP_Mock::userFunction( 'get_post' )->zeroOrMoreTimes()->andReturn( $this->product_post() );
		WP_Mock::userFunction( 'get_the_title' )->zeroOrMoreTimes()->andReturn( 'Akira | Architectural Metal Screen Pattern' );
		WP_Mock::userFunction( 'get_post_thumbnail_id' )->zeroOrMoreTimes()->andReturn( $thumbnail );
		// The slot image is a partial now, and no lc_partial is installed in
		// the unit suite, so the renderer reads the repository file — the same
		// fallback a site before `wp md-site present` takes.
		WP_Mock::userFunction( 'get_posts' )->zeroOrMoreTimes()->andReturn( array() );
		$GLOBALS['md_wc_product_double'] = new \FakeGalleryProduct( $gallery ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- the shared WooCommerce double's global (tests/php/Doubles/seopress-woocommerce.php).
		WP_Mock::userFunction( 'get_post_meta' )->zeroOrMoreTimes()->andReturnUsing(
			static function ( int $id, string $key ) use ( $media ) {
				if ( '_md_role' === $key ) {
					return (string) ( $media[ $id ]['role'] ?? '' );
				}
				if ( '_wp_attachment_image_alt' === $key ) {
					return (string) ( $media[ $id ]['alt'] ?? '' );
				}
				return '';
			}
		);
		WP_Mock::userFunction( 'wp_get_attachment_image_url' )->zeroOrMoreTimes()->andReturnUsing(
			static fn( int $id ): string => "https://site.test/uploads/{$id}.webp"
		);
		WP_Mock::userFunction( 'wp_get_attachment_metadata' )->zeroOrMoreTimes()->andReturnUsing(
			static function ( int $id ) use ( $media ) {
				$width  = (int) ( $media[ $id ]['width'] ?? 0 );
				$height = (int) ( $media[ $id ]['height'] ?? 0 );
				return ( $width > 0 && $height > 0 ) ? array(
					'width'  => $width,
					'height' => $height,
				) : array();
			}
		);
		// The slots declare a ladder now, so the fixture answers WordPress's
		// own read the way a real uploader does: each attachment has its own
		// widths. The alt-role tests are about which attachment a slot picks,
		// not about the ladder's contents.
		WP_Mock::userFunction( 'wp_get_attachment_image_srcset' )->zeroOrMoreTimes()->andReturnUsing(
			static fn( int $id ): string => "https://site.test/uploads/{$id}-400w.webp 400w, https://site.test/uploads/{$id}-800w.webp 800w"
		);
	}

	/**
	 * The hub's membership read: series_grid keeps a term by asking
	 * Catalog::series_visible_counts(), which projects the catalog-visible
	 * products once for the page and then their product_cat terms.
	 *
	 * @param \WP_Term $term The term the page's visible products belong to.
	 */
	private function mock_hub_membership( \WP_Term $term ): void {
		WP_Mock::userFunction( 'get_posts' )->zeroOrMoreTimes()->andReturnUsing(
			static fn( array $args = array() ): array => 'ids' === ( $args['fields'] ?? '' ) ? array( 7 ) : array()
		);
		WP_Mock::userFunction( 'wp_get_object_terms' )->zeroOrMoreTimes()->andReturn( array( $term ) );
	}

	/**
	 * One or more products with their own media, for the tests that render
	 * several products in one process.
	 *
	 * `get_post()` answers whichever product `$GLOBALS['md_current_post']`
	 * names, so a test switches products the way the template's loop does.
	 * The returned `counts` object is live: its `gallery` and `class_reads`
	 * keep counting as the test runs, which is what the memoization tests
	 * assert on.
	 *
	 * @param non-empty-array<int, array<int, array<string, mixed>>> $products Media by product id, then attachment id.
	 * @return array{counts: GalleryReadCounter, posts: array<int, \WP_Post>, media: array<int, mixed>}
	 */
	private function mock_products( array $products ): array {
		$posts  = array();
		$media  = array();
		$by_id  = array();
		$counts = new GalleryReadCounter();

		foreach ( $products as $post_id => $attachments ) {
			$ids               = array_keys( $attachments );
			$posts[ $post_id ] = $this->product_post( array(), $post_id );
			foreach ( $attachments as $id => $data ) {
				$media[ $id ] = $data;
			}
			// One double per product, holding that product's own gallery —
			// the real WooCommerce model: a product object answers for one
			// catalog row.
			$by_id[ $post_id ] = new \FakeGalleryProduct(
				array_map( 'intval', array_slice( $ids, 1 ) ),
				static function () use ( $counts ): void {
					++$counts->gallery;
				}
			);
		}
		$GLOBALS['md_current_post'] = reset( $posts ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- the fixture's own global, named after the plugin prefix.
		$GLOBALS['md_wc_products']  = $by_id; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- the shared WooCommerce double's per-id map (tests/php/Doubles/seopress-woocommerce.php).

		WP_Mock::userFunction( 'get_post' )->zeroOrMoreTimes()->andReturnUsing(
			static fn() => $GLOBALS['md_current_post'] ?? null
		);
		// The slot image renders from a partial, and no lc_partial is
		// installed in the unit suite: the renderer reads the repository file.
		WP_Mock::userFunction( 'get_posts' )->zeroOrMoreTimes()->andReturn( array() );
		WP_Mock::userFunction( 'get_the_title' )->zeroOrMoreTimes()->andReturnUsing(
			static function ( int|\WP_Post $post = 0 ): string {
				$id = $post instanceof \WP_Post ? (int) $post->ID : (int) $post;
				return "Pattern {$id} | Architectural Metal Screen Pattern";
			}
		);
		WP_Mock::userFunction( 'get_post_thumbnail_id' )->zeroOrMoreTimes()->andReturnUsing(
			static function ( int $post_id ) use ( $products ) {
				$ids = array_keys( $products[ $post_id ] ?? array() );
				return array() === $ids ? 0 : (int) $ids[0];
			}
		);
		WP_Mock::userFunction( 'get_post_meta' )->zeroOrMoreTimes()->andReturnUsing(
			static function ( int $id, string $key ) use ( $media, $counts ) {
				if ( '_md_role' === $key ) {
					++$counts->class_reads;
					return (string) ( $media[ $id ]['role'] ?? '' );
				}
				if ( '_wp_attachment_image_alt' === $key ) {
					++$counts->alt_reads;
					return (string) ( $media[ $id ]['alt'] ?? '' );
				}
				return '';
			}
		);
		WP_Mock::userFunction( 'wp_get_attachment_image_url' )->zeroOrMoreTimes()->andReturnUsing(
			static fn( int $id ): string => "https://site.test/uploads/{$id}.webp"
		);
		WP_Mock::userFunction( 'wp_get_attachment_metadata' )->zeroOrMoreTimes()->andReturn( array() );
		// A slot declares a ladder now, so the element asks for one; the counts
		// this fixture tracks are the slot's own reads, not the ladder's.
		WP_Mock::userFunction( 'wp_get_attachment_image_srcset' )->zeroOrMoreTimes()->andReturnUsing(
			static fn( int $id ): string => "https://site.test/uploads/{$id}-400w.webp 400w"
		);

		return array(
			'counts' => $counts,
			'posts'  => $posts,
			'media'  => $media,
		);
	}

	/**
	 * One product meta read, mocked: the product post plus the one key.
	 *
	 * @param string $key   The field name.
	 * @param string $value The value the meta read returns.
	 */
	private function mock_product_meta( string $key, string $value ): void {
		WP_Mock::userFunction( 'get_post' )->zeroOrMoreTimes()->andReturn( $this->product_post() );
		WP_Mock::userFunction( 'get_post_meta' )->zeroOrMoreTimes()->andReturnUsing(
			static function ( int $id, string $asked ) use ( $key, $value ) {
				return $asked === $key ? $value : '';
			}
		);
	}

	/**
	 * One pattern fixture: its product screen fields (`summary`,
	 * `excerpt`, `notable`), its series term (`blurb` style blurb, `term`
	 * description, `slug`).
	 *
	 * @param array<string, string> $fields The fixture.
	 */
	private function mock_pattern( array $fields ): void {
		WP_Mock::userFunction( 'get_post' )->zeroOrMoreTimes()->andReturn(
			$this->product_post( array( 'post_excerpt' => (string) ( $fields['excerpt'] ?? '' ) ) )
		);
		WP_Mock::userFunction( 'get_the_title' )->zeroOrMoreTimes()->andReturn( 'Akira | Architectural Metal Screen Pattern' );
		WP_Mock::userFunction( 'get_post_meta' )->zeroOrMoreTimes()->andReturnUsing(
			static function ( int $id, string $key ) use ( $fields ) {
				return match ( $key ) {
					'summary'        => (string) ( $fields['summary'] ?? '' ),
					'notable_effect' => (string) ( $fields['notable'] ?? '' ),
					default          => '',
				};
			}
		);

		$slug  = (string) ( $fields['slug'] ?? '' );
		$blurb = (string) ( $fields['blurb'] ?? '' );
		// A blurb is a reason to have a term even when the fixture names no
		// slug or description: it lives on the term, so the term must exist.
		if ( '' === $slug && '' === (string) ( $fields['term'] ?? '' ) && '' === $blurb ) {
			WP_Mock::userFunction( 'get_the_terms' )->zeroOrMoreTimes()->andReturn( false );
			return;
		}
		$term              = new \WP_Term( (object) array() );
		$term->term_id     = 18;
		$term->slug        = '' === $slug ? 'pattern-abstract' : $slug;
		$term->name        = 'Abstract';
		$term->description = (string) ( $fields['term'] ?? '' );
		WP_Mock::userFunction( 'get_the_terms' )->zeroOrMoreTimes()->andReturn( array( $term ) );
		// The series' own ACF fields: the style blurb is the PDP lead, and a
		// fixture that omits it must read as "the term carries none".
		WP_Mock::userFunction( 'get_term_meta' )->zeroOrMoreTimes()->andReturnUsing(
			static function ( int $term_id, string $key ) use ( $blurb ) {
				return 'style_blurb' === $key ? $blurb : '';
			}
		);
	}

	/**
	 * A `product_cat` term, the shape `get_the_terms()` returns.
	 *
	 * @param string $slug The series slug.
	 */
	private static function term( string $slug ): \WP_Term {
		$term       = new \WP_Term( (object) array() );
		$term->slug = $slug;
		$term->name = ucfirst( str_replace( 'pattern-', '', $slug ) );
		return $term;
	}

	/**
	 * The language switcher renders desktop, mobile, and footer contexts cleanly
	 * with zero inline scripts and zero inline style attributes.
	 */
	public function test_lang_switcher_renders_contexts(): void {
		WP_Mock::userFunction( 'is_front_page' )->zeroOrMoreTimes()->andReturn( true );
		WP_Mock::userFunction( 'home_url' )->zeroOrMoreTimes()->andReturn( 'https://metal-divider.com/' );

		$shortcodes = new Shortcodes();

		$desktop = $shortcodes->lang_switcher( array( 'context' => 'header-desktop' ) );
		$this->assertStringContainsString( 'md-lang-switcher--desktop', $desktop );
		$this->assertStringContainsString( 'data-md-lang-switcher', $desktop );
		$this->assertStringContainsString( 'data-md-i18n-config', $desktop );
		$this->assertStringContainsString( 'wpmlLang', $desktop );
		$this->assertStringContainsString( 'EN', $desktop );
		$this->assertStringContainsString( 'md-lang-switcher__menu', $desktop );
		$this->assertStringNotContainsString( '<script', $desktop );
		$this->assertStringNotContainsString( 'style=', $desktop );

		$mobile = $shortcodes->lang_switcher( array( 'context' => 'header-mobile' ) );
		$this->assertStringContainsString( '<details class="md-lang-switcher md-lang-switcher--mobile"', $mobile );
		$this->assertStringContainsString( 'md-lang-switcher__summary', $mobile );
		$this->assertStringContainsString( 'md-lang-switcher__grid', $mobile );
		$this->assertStringNotContainsString( '<script', $mobile );
		$this->assertStringNotContainsString( 'style=', $mobile );

		$footer = $shortcodes->lang_switcher( array( 'context' => 'footer' ) );
		$this->assertStringContainsString( 'md-lang-switcher--footer', $footer );
		$this->assertStringContainsString( 'md-lang-switcher__inline', $footer );
		$this->assertStringNotContainsString( '<script', $footer );
		$this->assertStringNotContainsString( 'style=', $footer );
	}

	/**
	 * Verifies `[md_pdp_spec_card_download]` emits a complete download anchor with
	 * resolved `href` and `<short-slug>-spec-card.webp` `download` filename, that
	 * `pdp.html` never places a shortcode inside an HTML `download="..."` attribute
	 * (which WordPress core's `do_shortcodes_in_html_tags()` leaves unexpanded), and
	 * that a real WordPress-equivalent `do_shortcode()` pass over the PDP spec-card
	 * actions block produces zero literal `[md_` tokens across EN and AR.
	 */
	public function test_spec_card_download_renders_anchor_and_pdp_template_expands_cleanly(): void {
		$agave = $this->product_post(
			array(
				'post_name'  => 'agave-architectural-metal-screen-pattern',
				'post_title' => 'Agave | Architectural Metal Screen Pattern',
			),
			501
		);
		WP_Mock::userFunction( 'get_post' )->zeroOrMoreTimes()->andReturn( $agave );
		WP_Mock::userFunction( 'get_option' )->zeroOrMoreTimes()->with( 'home' )->andReturn( 'https://metal-divider.com' );

		$shortcodes = new Shortcodes();
		$en_anchor  = $shortcodes->spec_card_download( array(), 'Download Spec Card' );
		$this->assertSame(
			'<a href="https://metal-divider.com/wp-content/plugins/md-site/assets/spec-cards/agave-architectural-metal-screen-pattern.webp" class="pdp-btn-ghost" download="agave-spec-card.webp">Download Spec Card</a>',
			$en_anchor
		);
		$this->assertStringNotContainsString( 'style=', $en_anchor );

		$ar_anchor = $shortcodes->spec_card_download( array(), 'تحميل بطاقة المواصفات' );
		$this->assertStringContainsString( 'download="agave-spec-card.webp"', $ar_anchor );
		$this->assertStringContainsString( '>تحميل بطاقة المواصفات</a>', $ar_anchor );

		// Guard `content/livecanvas/pdp.html` against attribute shortcodes in `download="..."`.
		$pdp_path = dirname( __DIR__, 4 ) . '/content/livecanvas/pdp.html';
		$pdp_html = (string) file_get_contents( $pdp_path );
		$this->assertDoesNotMatchRegularExpression( '/download="[^"]*\[/', $pdp_html, 'WordPress do_shortcodes_in_html_tags() skips download attributes.' );
		$this->assertStringContainsString( '[md_pdp_spec_card_download]Download Spec Card[/md_pdp_spec_card_download]', $pdp_html );

		// Extract the actual spec-card actions block and simulate WordPress do_shortcode()
		// faithfully (only expanding href= attribute shortcodes + enclosed body shortcodes,
		// mirroring wp-includes/shortcodes.php where download= is NOT expanded in tags).
		$matched = preg_match( '/<div class="pdp-spec-card-actions">.*?<\/div>/s', $pdp_html, $block );
		$this->assertSame( 1, $matched );
		$rendered = (string) preg_replace_callback(
			'/href="\[md_pdp_spec_card_url\]"/',
			static fn(): string => 'href="' . $shortcodes->spec_card_url() . '"',
			$block[0]
		);
		$rendered = (string) preg_replace_callback(
			'/\[md_pdp_spec_card_download\](.*?)\[\/md_pdp_spec_card_download\]/s',
			static fn( array $m ): string => $shortcodes->spec_card_download( array(), $m[1] ),
			$rendered
		);

		$this->assertStringContainsString( 'download="agave-spec-card.webp"', $rendered );
		$this->assertStringNotContainsString( '[md_', $rendered );
		$this->assertStringNotContainsString( 'style=', $rendered );
	}

	/**
	 * The current product, as WordPress hands it to a template: the
	 * shared WP_Post double (tests/php/Doubles/wordpress.php), which
	 * carries every member the real class does. Fixtures build on it
	 * rather than on a bare stdClass so a member the production code
	 * gains later is present by default instead of fatal.
	 *
	 * The row object is passed the way WordPress's own constructor takes
	 * it (`__construct($post)`): an empty object, since the plugin reads
	 * the members, not the constructor's argument. The runtime double
	 * ignores it, so the double's defaults stand.
	 *
	 * @param array<string, mixed> $fields  Members to override.
	 * @param int                  $post_id The product id (post 7 by default).
	 * @return \WP_Post The product post.
	 */
	private function product_post( array $fields = array(), int $post_id = 7 ): \WP_Post {
		$post            = new \WP_Post( new \stdClass() );
		$post->ID        = max( 0, $post_id );
		$post->post_type = 'product';
		foreach ( $fields as $name => $value ) {
			$post->{$name} = $value;
		}
		return $post;
	}
}
