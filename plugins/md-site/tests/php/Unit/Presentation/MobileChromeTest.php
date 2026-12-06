<?php
/**
 * Mobile app-chrome contracts for the header, forms, blog, FAQ and gallery.
 *
 * @package MetalDivider\Site
 */

declare( strict_types = 1 );

namespace MetalDivider\Site\Tests\Unit\Presentation;

use MetalDivider\Site\Presentation\Templates;
use MetalDivider\Site\Tests\TestCase;

/**
 * The mobile pass is CSS and markup, on top of the existing chrome script.
 * These assertions pin the contracts a phone actually depends on: a full-width
 * drawer, a 44px close, the quote out of the top bar, an accessible search
 * reset, and the blog / FAQ / gallery touch rules.
 *
 * @coversNothing
 */
final class MobileChromeTest extends TestCase {

	/** Embedded forms share their surrounding surface and all native selects reserve an arrow gutter. */
	public function test_embedded_inquiry_surfaces_and_select_gutters(): void {
		$css = $this->volume( 'inquiry.css' );
		$this->assertDoesNotMatchRegularExpression( '/(?:^|})\s*(?:#theme-main )?\.md-inquiry-app(?: \.md-inquiry)?\s*\{[^}]*background(?:-color)?:\s*var\(--md-bg-card\)/', $css );
		$this->assertMatchesRegularExpression( '/select[^{}]*\{[^}]*appearance:\s*none;[^}]*padding-inline-end:\s*44px;[^}]*background-position:\s*right 16px center/s', $css );
		$this->assertMatchesRegularExpression( '/\[dir="rtl"\][^{}]*select[^{}]*\{[^}]*background-position:\s*left 16px center/', $css );
	}

	/** A pattern carried into the quote dialog uses the site's localized display face. */
	public function test_the_quote_pattern_name_uses_the_site_display_face(): void {
		$css = $this->volume( 'chrome.css' );
		$this->assertMatchesRegularExpression( '/#md-quote-modal \.md-inquiry-pattern__name\s*\{[^}]*font-family:\s*var\(--md-font-display\b/', $css );
		$this->assertDoesNotMatchRegularExpression( '/\bfont-family\s*:[^;}]*\b(?:Playfair|Georgia|(?<!-)serif)\b/i', $css );
	}

	/** Pattern quote buttons use light text on solid bronze. */
	public function test_featured_pattern_quotes_remain_legible_on_bronze(): void {
		$this->assertMatchesRegularExpression( '/\.md-ed-pattern-actions \.hpl__card-quote-btn\s*\{[^}]*background: var\(--md-accent\); color: #fff/', $this->volume( 'home.css' ) );
	}

	/** Phone navigation opens one sheet and keeps both enquiry actions within it. */
	public function test_the_mobile_drawer_exposes_one_sheet_with_native_family_and_series_disclosures(): void {
		$header = $this->template( 'partials/header.html' );
		$this->assertSame( 1, substr_count( $header, 'aria-label="Close menu"' ) );
		$this->assertSame( 1, substr_count( $header, '<xo-modal class="md-drawer"' ) );
		$this->assertSame( 4, substr_count( $header, '<details><summary>' ) );
		$this->assertStringContainsString( 'data-quote-source="mobile-drawer"', $header );
		$this->assertStringContainsString( 'href="/pattern-category/"', $header );
		$this->assertStringContainsString( '[md_lang_switcher context="header-mobile"]', $header );
		$this->assertStringContainsString( 'class="md-drawer__families"', $header );
		$this->assertStringContainsString( 'class="md-drawer__series"', $header );
		$this->assertStringContainsString( 'width: min(100%, 540px)', $this->volume( 'chrome.css' ) );
	}

	/**
	 * The search sheet is a travertine panel under the header, with a
	 * bounded height, and the quote dialog scrolls its fields without pinning
	 * the buttons over them.
	 */
	public function test_search_and_quote_sheets_do_not_cover_their_own_content(): void {
		$header = $this->template( 'partials/header.html' );
		$css    = $this->volume( 'chrome.css' );
		$js     = (string) file_get_contents( dirname( __DIR__, 4 ) . '/assets/js/md-chrome.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a repository file in a test.

		$this->assertStringNotContainsString( 'data-locales', $header );
		$this->assertStringContainsString( '[md_partial name="search-series-tile"]', $header );
		$this->assertStringContainsString( 'id=\'md-search-hit\'', $header );
		$this->assertStringNotContainsString( "min-height: 100dvh;\n    margin: 0;\n    padding: 80px 20px 24px;", $css );
		$this->assertStringContainsString( 'max-height:calc(100dvh - var(--md-header-h, 68px) - 24px)', $css );
		$this->assertStringContainsString( 'background:var(--md-bg-card)', $css );
		$this->assertStringContainsString( '.md-quote-modal__card .md-inquiry-fields{', $css );
		$this->assertStringContainsString( 'position: static;', $css );
		// The panel searches the whole site through WordPress's own search, and
		// the store endpoint is left with the one job it is still good for:
		// turning the product hits in that response into thumbnails. The
		// product-only store search is what made `manufacturing` answer "No
		// patterns match" while the Manufacturing Process page existed
		// (measured on production 2026-10-29).
		$this->assertStringContainsString( '/wp-json/wp/v2/search?per_page=', $js );
		$this->assertStringContainsString( '/wp-json/wc/store/v1/products?per_page=24&include=', $js );
		$this->assertStringNotContainsString( '/wp-json/wp/v2/product', $js );
		$this->assertStringContainsString( "document.addEventListener('md:menu-close', close)", $js );
		$this->assertStringContainsString( "document.dispatchEvent(new Event('md:menu-close'))", $js );
	}

	/**
	 * Search reset is a real button with an accessible name, and the sheet's
	 * field is 16px so a phone does not zoom it.
	 */
	public function test_the_search_reset_is_an_accessible_button(): void {
		$header = $this->template( 'partials/header.html' );
		$css    = $this->volume( 'chrome.css' );

		$this->assertStringContainsString( "<form action='/patterns/' method='get' role='search' class='search'>", $header );
		$this->assertStringContainsString( "type='button' class='xo-predictive-search__clear'", $header );
		$this->assertStringContainsString( "aria-label='Clear search'", $header );
		$this->assertStringContainsString( "data-predictive-search-reset='header'", $header );
		$this->assertStringContainsString( 'font-size: 16px', $css );
		$this->assertStringContainsString( 'width: 44px', $css );
		$this->assertStringContainsString( 'height: 44px', $css );
	}

	/** The footer languages sit above two floats anchored at opposite logical corners. */
	public function test_footer_controls_clear_the_language_links_in_both_directions(): void {
		$chrome = $this->volume( 'chrome.css' );
		$back   = $this->rule_body( $chrome, '.md-back-to-top' );
		$this->assertStringContainsString( 'inset-inline-start: 24px;', $back );
		$this->assertStringContainsString( 'bottom: calc(24px + env(safe-area-inset-bottom));', $back );
		$this->assertStringNotContainsString( '[dir="rtl"] .md-back-to-top', $chrome );
		$bar = $this->rule_body( $this->volume( 'footer.css' ), '.md-footer__bar' );
		$this->assertStringContainsString( 'padding-block: 22px calc(96px + env(safe-area-inset-bottom));', $bar );

		foreach ( array( 'family-perforated-panels.css', 'family-expanded-metal.css', 'pattern-grid.css' ) as $file ) {
			$this->assertStringNotContainsString( '.md-back-to-top {', $this->volume( $file ), $file );
		}
		$this->assertStringContainsString(
			'bottom: calc(76px + env(safe-area-inset-bottom));',
			$this->rule_body( $chrome, 'body:has(#pattern-catalog-template--21844031570173__pattern-catalog-main) .md-back-to-top' ),
			'The mobile catalog shortcut clears its sticky quote bar.'
		);
	}

	/**
	 * The back-to-top control stays on screen when content passes under it.
	 * Overlap is not a hide. An open surface still covers it (next test).
	 */
	public function test_floats_stay_visible_when_content_passes_under_them(): void {
		$js  = (string) file_get_contents( dirname( __DIR__, 4 ) . '/assets/js/md-chrome.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a repository file in a test.
		$css = $this->volume( 'chrome.css' );

		$this->assertStringNotContainsString( 'md-float-yield', $js );
		$this->assertStringNotContainsString( 'function floatCoversControl', $js );
		$this->assertStringNotContainsString( 'elementsFromPoint', $js );
		$this->assertStringNotContainsString( 'md-float-yield', $css );
		$this->assertStringContainsString( 'function setupFloats()', $js );
		$this->assertStringContainsString( 'window.scrollY < 400', $js, 'back-to-top still appears after the first viewport' );
		// Owner ruling 2026-10-30: the WhatsApp channel is gone site-wide, so
		// only the back-to-top control remains in this floating row.
		$this->assertStringNotContainsString( '.md-whatsapp-float', $css, 'no WhatsApp float (owner ruling 2026-10-30)' );
		$this->assertStringContainsString( '.md-back-to-top', $css );
	}

	/**
	 * The floating control yields to an open drawer and sits above the safe
	 * area.
	 */
	public function test_floating_controls_yield_when_a_surface_is_open(): void {
		$css = $this->volume( 'chrome.css' );

		$this->assertStringContainsString( 'env(safe-area-inset-bottom)', $css );
		$this->assertStringContainsString( 'html.md-modal-open .md-back-to-top', $css );
		$this->assertStringNotContainsString( 'md-whatsapp-float', $css, 'no WhatsApp float (owner ruling 2026-10-30)' );
		$this->assertStringContainsString( '.md-quote-modal__card .md-inquiry-actions', $css );
	}

	/**
	 * Blog empty and tool links, FAQ chips and gallery filters meet the 44px
	 * touch rule, and the gallery overlay is not hover-only.
	 */
	public function test_blog_faq_and_gallery_meet_the_mobile_touch_rules(): void {
		$blog    = $this->volume( 'blog-index.css' );
		$faq     = $this->volume( 'faq.css' );
		$gallery = $this->volume( 'project-gallery.css' );
		$faqs    = $this->template( 'faqs.html' );

		$this->assertStringContainsString( '.journal-search button', $blog );
		$this->assertStringContainsString( 'min-height: 44px', $blog );
		$this->assertStringContainsString( 'font-size: 16px', $blog );

		$this->assertStringContainsString( 'data-md-faq-filter', $faqs );
		$this->assertStringContainsString( 'id="faqs-download-faq-search"', $faqs );
		$this->assertStringContainsString( 'class="cat-tab active', $faqs );
		$this->assertStringContainsString( 'class="faq-item"', $faqs );
		$this->assertStringContainsString( 'data-md-faq-empty', $faqs );
		$this->assertStringContainsString( 'flex-wrap: nowrap', $gallery );
		$this->assertStringContainsString( 'opacity: 1', $gallery );
		$this->assertStringContainsString( '.cat-tab', $faq );
		$this->assertStringContainsString( 'font: 400 16px/1.4 Inter, sans-serif', $faq );
	}

	/** The response commitment uses a full mobile grid row below the two numeric FAQ indicators. */
	public function test_the_faq_response_has_its_own_line_on_narrow_screens(): void {
		$this->assertStringContainsString( '<span class="md-faq-response">Drawing review within 1 business day</span>', $this->template( 'faqs.html' ) );
		$this->assertMatchesRegularExpression( '~@media ?\(max-width: 760px\)[^{]*\{[^}]*\}[^}]*\.md-faq-response\s*\{[^}]*flex:\s*1 0 100%~', $this->volume( 'faqs.css' ) );
	}

	/**
	 * A repository file, comments stripped is not required — these are source
	 * contracts, not rendered HTML.
	 *
	 * @param string $name Template path relative to content/livecanvas.
	 */
	private function template( string $name ): string {
		return (string) file_get_contents( Templates::path( $name, true ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a repository file in a test.
	}

	/** Family sections share their outer page ruler. */
	public function test_family_sections_share_the_outer_ruler(): void {
		$css = $this->volume( 'family-stainless-steel.css' );
		$this->assertMatchesRegularExpression( '/\.md-family-shell \.md-shell,\s*\.md-family-shell \.md-shell-inner\s*\{[^}]*width: 100% !important/', $css );
		$this->assertSame( 'padding-inline: 0 !important;', trim( $this->rule_body( $css, '.md-family-shell .md-shell-band' ) ) );
	}

	/** The masthead reserves its full height across both logo states and all viewport ranges. */
	public function test_the_header_has_desktop_and_mobile_rulers(): void {
		$css    = $this->volume( 'chrome.css' );
		$tokens = $this->volume( 'tokens.css' );
		$this->assertStringContainsString( '--md-header-h: 86px;', $tokens );
		$this->assertMatchesRegularExpression( '~@media \(max-width: 960px\)\s*\{\s*:root \{ --md-header-h: 68px;~', $tokens );
		$this->assertStringContainsString( 'height: calc(var(--md-header-h) - 1px)', $this->rule_body( $css, '.md-mast__row' ) );
		$this->assertStringContainsString( 'border-bottom: 1px', $this->rule_body( $css, '#md-masthead' ) );
		$this->assertStringContainsString( '.md-mast__burger { display: inline-flex; }', $css );
		$this->assertStringNotContainsString( 'color-background-1', $this->template( 'partials/header.html' ) );
	}

	/** A full-bleed cover begins at the viewport edge in either logo state. */
	public function test_the_hero_overlay_keeps_the_header_height_while_switching_logos(): void {
		$header = $this->template( 'partials/header.html' );
		$css    = $this->volume( 'chrome.css' );
		$this->assertStringContainsString( '/brand/metal-divider-on-dark.webp', $header );
		$this->assertStringContainsString( '/brand/metal-divider-logo-480w.webp', $header );
		$this->assertStringContainsString( '[data-bleed-hero="true"]', $css );
		$this->assertStringContainsString( 'margin-bottom: calc(-1 * var(--md-header-h))', $css );
		$this->assertStringContainsString( 'is-over-hero', $css );
	}

	/** All desktop footer link groups are sections, with buttons for phone disclosures. */
	public function test_footer_groups_have_single_link_lists_and_labeled_mobile_controls(): void {
		$footer = $this->template( 'partials/footer.html' );
		$this->assertStringNotContainsString( '<details class="md-footer__group"', $footer );
		foreach ( array( 'systems', 'series', 'resources' ) as $group ) {
			$this->assertStringContainsString( 'aria-controls="md-footer-' . $group . '-links"', $footer );
			$this->assertSame( 1, substr_count( $footer, 'id="md-footer-' . $group . '-links"' ) );
		}
	}

	/** Every disclosure has a keyboard button and a named destination. */
	public function test_header_disclosures_are_buttons_and_navigation_preserves_touch_targets(): void {
		$header = $this->template( 'partials/header.html' );
		$css    = $this->volume( 'chrome.css' );
		$this->assertStringContainsString( 'min-height: 44px', $this->rule_body( $css, '.md-mast__nav-link' ) );
		foreach ( array( 'screens', 'pattern', 'process', 'resources' ) as $panel ) {
			$this->assertMatchesRegularExpression( '~<button[^>]*data-md-menu-toggle="' . $panel . '"[^>]*aria-controls="md-mega-' . $panel . '"~', $header );
			$this->assertStringContainsString( 'id="md-mega-' . $panel . '"', $header );
		}
		$this->assertStringContainsString( 'href="/blog/"', $header );
		$this->assertStringContainsString( 'href="/project-gallery/"', $header );
		$this->assertStringNotContainsString( 'href="#"', $header );
	}

	/**
	 * Padding on `body` never applies, so nothing may rely on it.
	 *
	 * WordPress prints `body{padding:0px}` from its global styles as an
	 * unlayered rule. An unlayered declaration outranks every `@layer` —
	 * layering is resolved before specificity — and these volumes compile into
	 * `components`. So a `body { padding-bottom: … }` written here is dead on
	 * arrival while looking perfectly correct in the source.
	 *
	 * Measured 2026-10-27: `:has()` matched, the rule was in the compiled
	 * cache, computed `padding-bottom` was 0px, and the catalog's legal row
	 * sat 31px under the fixed quote bar with no scroll left to reach it. The
	 * clearance moved onto `#md-footer`, which has no unlayered competitor.
	 *
	 * This pins the *rule*, because the failure is invisible in review: the
	 * CSS reads right, the selector matches, and only the computed value
	 * reveals it.
	 */
	public function test_no_volume_puts_padding_on_the_body(): void {
		$offenders = array();

		foreach ( (array) glob( $this->volume_dir() . '/*.css' ) as $path ) {
			$name = basename( (string) $path );
			$css  = (string) file_get_contents( (string) $path ); // phpcs:ignore WordPress.WP.FileSystem.FileGetContents.file_get_contents -- repository file in a test.
			$css  = (string) preg_replace( '/\/\*.*?\*\//s', '', $css );

			// `body …{ padding… }` anywhere, but not `body …{ … padding on a
			// descendant }` — the declaration has to be in the body's own block.
			if ( preg_match_all( '/(^|[,}])\s*(body(?::has\([^)]*\))?(?:::?[a-z-]+)?)\s*\{([^}]*)\}/i', $css, $matches, PREG_SET_ORDER ) ) {
				foreach ( $matches as $match ) {
					if ( preg_match( '/padding(-[a-z]+)?\s*:/i', $match[3] ) ) {
						$offenders[] = $name . ': ' . trim( $match[2] );
					}
				}
			}
		}

		$this->assertSame(
			array(),
			array_values( array_unique( $offenders ) ),
			'padding on `body` is dead: WordPress prints an unlayered body{padding:0} that beats every @layer. Put the clearance on the element that needs it.'
		);
	}

	/**
	 * A horizontal rail has to show that it continues.
	 *
	 * The family showcase rails held their card at 92vw — 358.8px inside a
	 * 358px track — so the next card began exactly where the rail ended and
	 * the rail looked like a single static card (measured 2026-10-27 on six
	 * pages: every card 358.8px, every track 358px, peek 0). A rail is only a
	 * rail if the edge of the next card is visible.
	 */
	public function test_the_family_showcase_rails_leave_a_peek_on_a_phone(): void {
		$families = array(
			'family-chinese-style.css',
			'family-glass-hybrid.css',
			'family-laser-cut-geometric.css',
			'family-laser-cut-panels.css',
			'family-outdoor-privacy.css',
			'family-perforated-panels.css',
		);

		foreach ( $families as $name ) {
			$css = (string) file_get_contents( $this->volume_dir() . '/' . $name ); // phpcs:ignore WordPress.WP.FileSystem.FileGetContents.file_get_contents -- repository file in a test.

			$this->assertMatchesRegularExpression(
				'/@media \(max-width: 767px\)[\s\S]*?showcase-track[\s\S]*?width: calc\(100vw - \d+px\)/',
				$css,
				$name . ' must size its showcase card narrower than the rail below 768 so the next card shows'
			);
			$this->assertMatchesRegularExpression(
				'/@media \(max-width: 767px\)[\s\S]*?mask-image: none/',
				$css,
				$name . ' must drop the edge fade below 768 — it fades the very edge the peek needs'
			);
		}
	}

	/** On a phone the home specification card and ledger share the available width. */
	public function test_the_home_hero_has_a_mobile_stage_and_two_column_ledger(): void {
		$css = $this->volume( 'home.css' );
		$this->assertMatchesRegularExpression( '/@media \(max-width: 680px\).*?\.md-home-hero \{ min-height: 780px/s', $css );
		$this->assertMatchesRegularExpression( '/\.md-factory-ledger, \.md-folio-kpis\s*\{ grid-template-columns: repeat\(2,minmax\(0,1fr\)\)/', $css );
	}

	/**
	 * The family volumes' directory.
	 */
	private function volume_dir(): string {
		return dirname( (string) ( new \ReflectionClass( Templates::class ) )->getFileName() ) . '/../../content/windpress';
	}

	/**
	 * The catalog card fits more than one card per phone screen, and the PDP
	 * leads with its photograph.
	 *
	 * The card stacked every key over its value (`grid-template-columns:
	 * minmax(0, 1fr)` inside the row), which cost each row a second line: four
	 * rows came to 264px and one card to 695px — a card nearly a full screen
	 * tall, with the next one never in view (measured 2026-10-27 at 390). The
	 * column was also capped at 340px inside a 358px grid, leaving an 18px
	 * strip empty down the right of every catalog page.
	 *
	 * The PDP stacked title, buttons and email links above the plate, so it
	 * started at y=601 under a quote bar at y=775 — 174px of a 477px image
	 * visible, and nothing at 320.
	 */
	public function test_the_catalog_card_is_compact_and_the_pdp_leads_with_its_image(): void {
		$grid = (string) file_get_contents( $this->volume_dir() . '/pattern-grid.css' ); // phpcs:ignore WordPress.WP.FileSystem.FileGetContents.file_get_contents -- repository file in a test.
		$pdp  = (string) file_get_contents( $this->volume_dir() . '/pdp.css' ); // phpcs:ignore WordPress.WP.FileSystem.FileGetContents.file_get_contents -- repository file in a test.

		$this->assertMatchesRegularExpression(
			'/\.pattern-card__row \{[^}]*grid-template-columns: 72px minmax\(0, 1fr\)/s',
			$grid,
			'the card row keeps its key beside its value — stacking them made one card 695px tall'
		);
		$this->assertStringNotContainsString(
			'grid-template-columns: minmax(0, min(100%, 340px))',
			$grid,
			'a 340px cap inside a 358px column left an 18px strip empty on every catalog page'
		);

		$this->assertMatchesRegularExpression(
			'/\.pdp-hero-plate \{[^}]*order: -1/s',
			$pdp,
			'the pattern leads its own page on a phone — it is the subject, and it was cut by the quote bar'
		);
		$this->assertMatchesRegularExpression(
			'/\.pdp-hero-plate \{[^}]*max-height: 46vh/s',
			$pdp,
			'the plate is bounded so the title and one action still fit under it'
		);
	}

	/**
	 * Two shortcodes may never sit flush against each other in a partial.
	 *
	 * `[md_media_srcset …][md_media_dimensions]` — no space between — defeats
	 * WordPress's shortcode regex: it reads the pair as one malformed tag and
	 * expands *neither*. The whole attribute pair then ships as literal text.
	 *
	 * This is worth a guard because of how it failed: the markup looked
	 * ordinary, every shortcode was registered, the same two tags expanded
	 * fine one space apart, and the hub rendered nine cards whose every image
	 * was the literal string `[md_media_url]` — nine broken images on the page
	 * that introduces the catalog, on dev and production alike, through
	 * several rounds of review (measured 2026-10-27).
	 */
	public function test_no_partial_puts_two_shortcodes_flush_against_each_other(): void {
		$offenders = array();
		$root      = dirname( \MetalDivider\Site\Presentation\Templates::path( 'x', true ) );

		foreach ( (array) glob( $root . '/partials/*.html' ) as $path ) {
			$contents = (string) file_get_contents( (string) $path ); // phpcs:ignore WordPress.WP.FileSystem.FileGetContents.file_get_contents -- repository file in a test.
			$contents = (string) preg_replace( '/<!--.*?-->/s', '', $contents );
			// Flush means no separator at all: one space already separates the
			// tags for the regex, which is why the fix is a space.
			if ( preg_match( '/\]\[(?:md_|lc_)/', $contents ) ) {
				$offenders[] = basename( (string) $path );
			}
		}

		$this->assertSame(
			array(),
			$offenders,
			'these partials put two shortcodes flush against each other; WordPress reads the pair as one malformed tag and expands neither — separate them with a space: ' . implode( ', ', $offenders )
		);
	}

	/**
	 * Body copy keeps a readable measure.
	 *
	 * The migrated templates cap paragraphs at `max-w-[980px]` or leave them
	 * uncapped in a 1400px container: 980px at 18px is about 109 characters a
	 * line, and one manufacturing paragraph measured 1,320px at 14px — around
	 * 189 characters. A line that long loses the reader.
	 *
	 * The first attempt wrote `max-width: 40em !important` on `main p`, and the
	 * measurement showed the opposite failure: `!important` from `components`
	 * outranks the utility layer, so it *replaced* every template cap instead of
	 * deferring to the smaller one. Copy landed at exactly 40em — 640px at 16px,
	 * 44% of a 1440 viewport — and the hero's `max-w-[620px]` lede was stretched
	 * to 720px. The measure must therefore cap only what has no cap of its own,
	 * and must not use `!important`, which is what this asserts.
	 */
	public function test_body_copy_keeps_a_readable_measure(): void {
		$css = (string) file_get_contents( $this->volume_dir() . '/base.css' ); // phpcs:ignore WordPress.WP.FileSystem.FileGetContents.file_get_contents -- repository file in a test.
		$css = (string) preg_replace( '/\/\*.*?\*\//s', '', $css );

		$this->assertDoesNotMatchRegularExpression(
			'/max-width:\s*[\d.]+(?:em|px)\s*!important/',
			$css,
			'a body-copy cap must not use !important: it outranks the utility layer and replaces every template cap instead of deferring to the narrower one'
		);

		$this->assertMatchesRegularExpression(
			'/main p:not\(\[class\*="max-w-"\]\)[^{]*\{[^}]*max-width:\s*\d+px/s',
			$css,
			'uncapped body copy needs an explicit pixel measure, since a narrow parent container alone lets a 14px paragraph run 1,320px wide'
		);
	}

	/** The full-width menu paints an opaque gallery below the header. */
	public function test_the_mega_menu_paints_its_wide_gallery_and_features(): void {
		$css  = $this->volume( 'chrome.css' );
		$rule = $this->rule_body( $css, '.md-mega' );
		$this->assertStringContainsString( 'background: var(--md-bg-mega)', $rule );
		$this->assertStringContainsString( 'padding: 34px 0 42px', $rule );
		$this->assertStringContainsString( 'minmax(0, 1fr) 336px', $this->rule_body( $css, '.md-mega__split' ) );
		$this->assertStringContainsString( 'gap: 36px', $this->rule_body( $css, '.md-mega__split' ) );
		$this->assertStringContainsString( '.md-mega[hidden] { display: none; }', $css );
	}

	/**
	 * The custom-screens pattern tiles load without waiting for a scroll.
	 *
	 * Eighteen tiles across four tabs, and they are the page's content. With
	 * `lazy` the active tab's six tiles stayed blank until the visitor scrolled
	 * far enough, which reads as empty card slots.
	 */
	public function test_the_pattern_tiles_load_eagerly(): void {
		$tile = $this->template( 'partials/pattern-tile.html' );

		$this->assertStringContainsString( 'loading="eager"', $tile, 'the pattern tiles are content, not a footnote; lazy leaves them blank' );
		$this->assertStringNotContainsString( 'loading="lazy"', $tile, 'no remaining lazy tile in this partial' );
	}
	/**
	 * Nothing may hide content unconditionally; the mask has to be removable.
	 *
	 * `x-cloak` and `hidden` are both pre-init masks: they assume a script is
	 * coming to lift them. Applied unconditionally they hide content *forever*
	 * for a visitor without scripts — the family faces kept 66–67% of their
	 * words and the FAQ lost seven of its eight category groups entirely
	 * (measured 2026-10-27). Twenty-two `[x-cloak]` rules across nine volumes
	 * all said `display:none !important`; each one looked like a local
	 * decision and none of them was.
	 *
	 * A `[x-cloak]` rule is safe when either its selector carries `md-js` (set
	 * by `md-chrome.js`) or it sits inside a positive `@media (scripting: enabled)`
	 * block (applied at 0ms first paint only when JavaScript is enabled, leaving
	 * `scripting: none` visitors with every panel visible).
	 */
	public function test_no_style_hides_content_unconditionally(): void {
		$offenders = array();

		foreach ( (array) glob( $this->volume_dir() . '/*.css' ) as $path ) {
			$name = basename( (string) $path );
			$css  = (string) file_get_contents( (string) $path ); // phpcs:ignore WordPress.WP.FileSystem.FileGetContents.file_get_contents -- repository file in a test.

			foreach ( $this->ungated_x_cloak_selectors( $css ) as $selector ) {
				$offenders[] = $name . ': ' . $selector;
			}
		}

		$this->assertSame(
			array(),
			$offenders,
			'a mask that a script cannot lift hides content from every visitor without scripts — gate it on `html.md-js` or `@media (scripting: enabled)`'
		);
	}

	/**
	 * Self-proof for the lexical `[x-cloak]` gate detector: rejects bare or
	 * wrongly scoped rules while allowing `html.md-js` and positive
	 * `@media (scripting: enabled)` blocks.
	 */
	public function test_unconditional_x_cloak_detector_rejects_ungated_and_allows_scripting_enabled(): void {
		// Allowed: `html.md-js` gate, positive `@media (scripting: enabled)`,
		// and nested `@media` inside `@media (scripting: enabled)`.
		$allowed_css = <<<'CSS'
/* [x-cloak] { display: none !important; } */
html.md-js [x-cloak]{display:none !important}
@media (scripting: enabled){[x-cloak]{display:none !important}}
@media screen and (scripting: enabled) {
  @media (min-width: 750px) {
    #outdoor-solutions [x-cloak] { display: none !important; }
  }
}
CSS;
		$this->assertSame(
			array(),
			$this->ungated_x_cloak_selectors( $allowed_css ),
			'md-js and positive @media (scripting: enabled) gates must be allowed'
		);

		// Rejected: bare `[x-cloak]`, wrong `@media` feature, negated or
		// disjunctive `@media`, mixed selector list, and a bare rule after a
		// closed `@media (scripting: enabled)` block.
		$this->assertNotEmpty(
			$this->ungated_x_cloak_selectors( '[x-cloak] { display: none !important; }' ),
			'bare top-level [x-cloak] must be rejected'
		);
		$this->assertNotEmpty(
			$this->ungated_x_cloak_selectors( '@media (min-width: 750px) { #sec [x-cloak] { display: none !important; } }' ),
			'[x-cloak] inside a non-scripting @media block must be rejected'
		);
		$this->assertNotEmpty(
			$this->ungated_x_cloak_selectors( '@media (scripting: none) { [x-cloak] { display: none !important; } }' ),
			'@media (scripting: none) must be rejected'
		);
		$this->assertNotEmpty(
			$this->ungated_x_cloak_selectors( '@media not (scripting: enabled) { [x-cloak] { display: none !important; } }' ),
			'negated @media not (scripting: enabled) must be rejected'
		);
		$this->assertNotEmpty(
			$this->ungated_x_cloak_selectors( '@media (scripting: enabled), (min-width: 750px) { [x-cloak] { display: none !important; } }' ),
			'comma-separated @media with an ungated branch must be rejected'
		);
		$this->assertNotEmpty(
			$this->ungated_x_cloak_selectors( '@media (scripting: enabled) or (min-width: 750px) { [x-cloak] { display: none !important; } }' ),
			'disjunctive @media with `or` must be rejected'
		);
		$this->assertSame(
			array( '#leak [x-cloak]' ),
			$this->ungated_x_cloak_selectors( 'html.md-js [x-cloak], #leak [x-cloak] { display: none !important; }' ),
			'an ungated selector sharing a rule with an md-js selector must be caught'
		);
		$this->assertSame(
			array( '[x-cloak]' ),
			$this->ungated_x_cloak_selectors( '@media (scripting: enabled){[x-cloak]{display:none !important}} [x-cloak]{display:none !important}' ),
			'closing @media (scripting: enabled) must unwind depth so subsequent bare [x-cloak] is caught'
		);
	}

	/**
	 * Outdoor Privacy eliminates first-paint `[x-cloak]` expansion/collapse CLS
	 * via `@media (scripting: enabled)` while keeping default active panels
	 * uncloaked, non-default panels cloaked, videos free of invalid `loading=`,
	 * and the carousel's previous button initially disabled.
	 */
	public function test_outdoor_privacy_gates_non_default_cloaks_at_first_paint(): void {
		$chrome  = $this->volume( 'chrome.css' );
		$outdoor = $this->volume( 'family-outdoor-privacy.css' );
		$faq     = $this->volume( 'faq.css' );
		$specs   = $this->volume( 'spec-table.css' );
		$html    = $this->template( 'family-outdoor-privacy.html' );

		// 1. `@media (scripting: enabled)` + `html.md-js` dual gate in WindPress volumes.
		$this->assertStringContainsString( 'html.md-js [x-cloak]{display:none !important}', $chrome, 'chrome.css keeps the html.md-js fallback' );
		$this->assertMatchesRegularExpression(
			'/@media\s*\(\s*scripting:\s*enabled\s*\)\s*\{\s*\[x-cloak\]\s*\{\s*display:\s*none\s*!important;?\s*\}\s*\}/',
			$chrome,
			'chrome.css gates [x-cloak] on @media (scripting: enabled) for 0ms first paint'
		);

		$this->assertMatchesRegularExpression(
			'/@media\s*\(\s*scripting:\s*enabled\s*\)\s*\{[^}]*#outdoor-solutions-template--21873710596349__outdoor_solutions\s+\[x-cloak\]\s*\{\s*display:\s*none\s*!important;?\s*\}\s*\}/s',
			$outdoor,
			'family-outdoor-privacy.css gates outdoor_solutions [x-cloak] on @media (scripting: enabled)'
		);
		$this->assertMatchesRegularExpression(
			'/@media\s*\(\s*scripting:\s*enabled\s*\)\s*\{[^}]*#outdoor-privacy-slider-template--21873710596349__outdoor_privacy_slider\s+\[x-cloak\]\s*\{\s*display:\s*none\s*!important;?\s*\}\s*\}/s',
			$outdoor,
			'family-outdoor-privacy.css gates outdoor_privacy_slider [x-cloak] on @media (scripting: enabled)'
		);
		$this->assertMatchesRegularExpression(
			'/@media\s*\(\s*scripting:\s*enabled\s*\)\s*\{\s*#outdoor-collaboration-modes-template--21873710596349__outdoor_collaboration_modes\s+\.ocm-panel-stack\s*\{\s*display:\s*grid;\s*\}\s*#outdoor-collaboration-modes-template--21873710596349__outdoor_collaboration_modes\s+\.ocm-panel-stage\s*\{\s*grid-area:\s*1\s*\/\s*1;\s*min-width:\s*0;\s*\}\s*\}/s',
			$outdoor,
			'family-outdoor-privacy.css gates .ocm-panel-stack / .ocm-panel-stage grid on @media (scripting: enabled)'
		);
		$this->assertMatchesRegularExpression(
			'/@media\s*\(\s*scripting:\s*enabled\s*\)\s*\{[^}]*#outdoor-faq-template--21873710596349__outdoor_faq\s+\[x-cloak\]\s*\{\s*display:\s*none\s*!important;?\s*\}\s*\}/s',
			$faq,
			'faq.css gates outdoor_faq [x-cloak] on @media (scripting: enabled)'
		);
		$this->assertMatchesRegularExpression(
			'/@media\s*\(\s*scripting:\s*enabled\s*\)\s*\{[^}]*#outdoor-specs-template--21873710596349__outdoor_specs\s+\[x-cloak\]\s*\{\s*display:\s*none\s*!important;?\s*\}\s*\}/s',
			$specs,
			'spec-table.css gates outdoor_specs [x-cloak] on @media (scripting: enabled)'
		);

		// 2. Default initially active panels in family-outdoor-privacy.html must NOT carry x-cloak;
		// non-default panels MUST retain x-cloak.
		$default_panels     = array(
			"activeTab === 'residential'" => 2,
			'activeIndex === 0'           => 1,
			'activeStep === 1'            => 1,
			"activeTab === 'tab_1'"       => 1,
			'activeQ === 0'               => 1,
		);
		$non_default_panels = array(
			"activeTab === 'commercial'" => 2,
			"activeTab === 'heritage'"   => 2,
			'activeIndex === 1'          => 1,
			'activeIndex === 2'          => 1,
			'activeStep === 2'           => 1,
			'activeStep === 3'           => 1,
			'activeStep === 4'           => 1,
			'activeStep === 5'           => 1,
			"activeTab === 'tab_2'"      => 1,
			"activeTab === 'tab_3'"      => 1,
			'activeQ === 1'              => 1,
			'activeQ === 2'              => 1,
			'activeQ === 3'              => 1,
			'activeQ === 4'              => 1,
			'activeQ === 5'              => 1,
			'activeQ === 6'              => 1,
		);

		preg_match_all( '/<div\b[^>]*\bx-show="([^"]+)"[^>]*>/s', $html, $panel_matches, PREG_SET_ORDER );
		$tags_by_expr = array();
		foreach ( $panel_matches as $match ) {
			$tags_by_expr[ $match[1] ][] = $match[0];
		}

		foreach ( $default_panels as $expr => $expected_count ) {
			$tags = $tags_by_expr[ $expr ] ?? array();
			$this->assertCount( $expected_count, $tags, 'default panel count for ' . $expr );
			foreach ( $tags as $tag ) {
				$this->assertDoesNotMatchRegularExpression(
					'/\bx-cloak\b/',
					$tag,
					'default initially active panel must not carry x-cloak: ' . $expr
				);
			}
		}

		foreach ( $non_default_panels as $expr => $expected_count ) {
			$tags = $tags_by_expr[ $expr ] ?? array();
			$this->assertCount( $expected_count, $tags, 'non-default panel count for ' . $expr );
			foreach ( $tags as $tag ) {
				$this->assertMatchesRegularExpression(
					'/\bx-cloak\b/',
					$tag,
					'non-default panel must keep x-cloak for 0ms hiding: ' . $expr
				);
			}
		}

		// 3. No invalid `<video loading=...>` or `preload="auto"` on this template.
		preg_match_all( '/<video\b[^>]*>/is', $html, $video_matches );
		$this->assertCount( 7, $video_matches[0], 'family-outdoor-privacy.html carries all 7 videos' );
		foreach ( $video_matches[0] as $video_tag ) {
			$this->assertDoesNotMatchRegularExpression( '/\bloading\s*=/i', $video_tag, 'video must not carry invalid loading attribute' );
			$this->assertDoesNotMatchRegularExpression( '/\bpreload\s*=\s*["\']?auto\b/i', $video_tag, 'video must not preload auto' );
		}

		// 4. Showcase previous button starts disabled (PR #111).
		$this->assertSame(
			1,
			preg_match_all( '/<button\b[^>]*data-showcase-direction="-1"[^>]*\bdisabled\b[^>]*>/is', $html ),
			'outdoor showcase previous button must start disabled'
		);
	}

	/**
	 * The FAQ's category groups ship open, and the filter closes them at run
	 * time. Seven of the eight used to carry a literal `hidden` in the markup.
	 */
	public function test_the_faq_groups_ship_open(): void {
		$faqs = $this->template( 'faqs.html' );

		// The groups must exist before "none of them is hidden" means anything:
		// deleting every group satisfied the old negative regex.
		$groups = preg_match_all( '/class="faq-group"/', $faqs );
		$this->assertGreaterThanOrEqual( 7, $groups, 'the category groups are in the markup' );

		// Any `hidden` attribute inside a group tag is the defect, whatever the
		// attribute order — the old regex only matched `hidden` written after
		// `data-cat` with exactly one space.
		preg_match_all( '/<section[^>]*class="faq-group"[^>]*>/', $faqs, $tags );
		foreach ( $tags[0] as $tag ) {
			$this->assertStringNotContainsString(
				'hidden',
				$tag,
				'a category group ships visible: ' . substr( $tag, 0, 80 )
			);
		}
	}

	/**
	 * The mesh stage must not depend on requestAnimationFrame or on scroll
	 * events to select a scene.
	 *
	 * The rAF API does not fire in some environments (HeadlessChrome has no
	 * compositor, and it pauses in a background tab), and programmatic
	 * `window.scrollTo` does not fire a scroll event everywhere. Wrapping
	 * `sync()` in rAF meant the scene never changed on scroll, and relying on
	 * the scroll event after a nav click meant the scene never changed on
	 * click either — the whole stage read as dead (reported 2026-10-27).
	 *
	 * `setTimeout` runs in every environment, and the nav click applies its
	 * scene directly.
	 */
	public function test_the_mesh_stage_does_not_depend_on_raf_or_scroll_events(): void {
		$script = (string) file_get_contents( // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a repository file in a test.
			dirname( (string) ( new \ReflectionClass( Templates::class ) )->getFileName() ) . '/../../assets/js/md-chrome.js'
		);

		$this->assertStringNotContainsString(
			'window.requestAnimationFrame(function () {',
			$script,
			'wrapping scene sync in requestAnimationFrame leaves it unable to run in some environments'
		);
		$this->assertStringContainsString(
			'apply(index);',
			$script,
			'the nav click applies its scene directly rather than relying on a scroll event'
		);
		$this->assertStringContainsString(
			'function smoothScrollTo(',
			$script,
			'smooth scrolling is driven by setTimeout, not by the browser\'s smooth option, which performs no scroll in some environments'
		);
	}

	/** Hover, keyboard focus and successful email copy are visible on the dark directory. */
	public function test_footer_links_show_an_explicit_hover_and_keyboard_focus_colour(): void {
		$css = $this->volume( 'footer.css' );
		$this->assertMatchesRegularExpression( '~#md-footer :is\([^{}]*\):is\(:hover,:focus-visible\)\s*\{[^}]*color: #E7CCA3~', $css );
		$this->assertStringContainsString( 'text-underline-offset: 3px', $css );
		$this->assertStringContainsString( '.md-footer__copy[data-copied="true"]', $css );
	}


	/**
	 * The predictive search has to answer with this site's own patterns.
	 *
	 * It shipped revealing an empty box on every keystroke and issuing no
	 * request at all (measured 2026-10-27: typing "leaf" opened a zero-height
	 * result region, zero network calls) — a search field that promises
	 * suggestions and never has any. The contract is that the script asks the
	 * product collection, so a suggestion cannot name a pattern the catalog
	 * does not carry.
	 */
	public function test_the_predictive_search_asks_the_catalogue(): void {
		$script = (string) file_get_contents( // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a repository file in a test.
			dirname( (string) ( new \ReflectionClass( Templates::class ) )->getFileName() ) . '/../../assets/js/md-chrome.js'
		);

		$this->assertStringContainsString( '/wp-json/wc/store/v1/products', $script, 'suggestions come from the Woo catalogue, with images' );
		$this->assertStringContainsString( 'md-search-hit', $script, 'the result region is filled from the hit template, not merely revealed' );
		$this->assertStringContainsString( 'AbortController', $script, 'a superseded query is cancelled instead of racing the newer one' );
		$this->assertStringContainsString( "'[data-predictive-search-result=\"'", $script, 'the region is looked up by the name the markup carries' );
	}

	/**
	 * The series tiles load when the panel opens, not on every page load.
	 *
	 * The nine tiles carry thumbnails. Fetching them at boot cost every visitor
	 * nine image requests for a panel most never open: measured 2026-10-28 at
	 * 23 images and 3467 KB on the home page against a 15-request profile
	 * before the panel existed. Deferring them brought it to 14 images, and the
	 * panel still shows all nine once opened (verified in the browser).
	 *
	 * A regex on the script is the guard that can be written without a browser:
	 * the deferred path must register a MutationObserver on the panel, and no
	 * unconditional `loadSeries()` may sit in the initialiser.
	 */
	public function test_the_series_tiles_are_fetched_when_the_panel_opens(): void {
		$script = (string) file_get_contents( // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a repository file in a test.
			dirname( (string) ( new \ReflectionClass( Templates::class ) )->getFileName() ) . '/../../assets/js/md-chrome.js'
		);

		$this->assertStringContainsString(
			'MutationObserver',
			$script,
			'the tile fetch is triggered by the panel opening'
		);
		$this->assertStringContainsString(
			"attributeFilter: ['class']",
			$script,
			'the observer watches the class the open state lands on'
		);
		$this->assertMatchesRegularExpression(
			'/series\.hidden = hasValue \|\| !seriesRequested;/',
			$script,
			'an unopened panel keeps the empty list out of the layout instead of reserving a box for it'
		);
		$this->assertDoesNotMatchRegularExpression(
			'/\n      loadSeries\(\);\n/',
			$script,
			'no unconditional fetch in the initialiser — that is the regression this guards'
		);
		$this->assertStringContainsString( "menuLink.getAttribute('data-md-series-srcset')", $script );
		$this->assertMatchesRegularExpression( '/cover\.sizes\s*=\s*[^;]*330px[^;]*;\s*cover\.srcset\s*=\s*srcset;/', $script );
		$this->assertStringContainsString( 'fillTile(node, row.permalink, image.src ||', $script );
	}

	/**
	 * The search render is not dropped by its own in-flight guard.
	 *
	 * `settle()` nulls `inflight` before hydrating the product thumbnails, so
	 * the callback's old guard `inflight !== controller && controller` was true
	 * for every settled query: the request returned rows, the panel fetched
	 * their thumbnails, and then `paint()` was skipped — an empty list for a
	 * search that had matches. Only a different, live request may drop a render.
	 */
	public function test_the_search_render_is_not_dropped_by_its_own_guard(): void {
		$script = (string) file_get_contents( // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a repository file in a test.
			dirname( (string) ( new \ReflectionClass( Templates::class ) )->getFileName() ) . '/../../assets/js/md-chrome.js'
		);

		$this->assertMatchesRegularExpression(
			'/if \(inflight && inflight !== controller\) \{\s*return;\s*\}/',
			$script,
			'a settled query still paints; only a live, newer request may drop it'
		);
		$this->assertDoesNotMatchRegularExpression(
			'/if \(inflight !== controller && controller\)/',
			$script,
			'the old guard was true for every settled query, because inflight is null by then'
		);
	}

	/** Search results distinguish their category and the field has a visible keyboard focus ring. */
	public function test_the_search_sheet_paints_its_focus_and_result_type(): void {
		$css = $this->volume( 'chrome.css' );
		$this->assertMatchesRegularExpression(
			'/xo-modal\[xo-name="search"\] \.xo-field-input__input:focus,[^{]*\{[^}]*outline:2px solid var\(--md-gold-ink\) !important;[^}]*outline-offset:2px;/',
			$css
		);
		$kind = $this->rule_body( $css, '.md-search-hit__kind' );
		$this->assertStringContainsString( 'text-transform:uppercase', $kind );
		$this->assertStringContainsString( 'color:var(--md-gold-ink)', $kind );
	}

	/** The close and clear controls each retain their own 44px target next to the 54px search field. */
	public function test_the_search_sheet_reserves_room_for_its_close_button(): void {
		$css   = $this->volume( 'chrome.css' );
		$field = $this->rule_body( $css, 'xo-modal[xo-name="search"] .xo-predictive-search__input' );
		$this->assertStringContainsString( 'width:calc(100% - 56px)', $field );
		$this->assertStringContainsString( 'box-sizing:border-box', $field );
		$this->assertStringContainsString( 'height:54px', $this->rule_body( $css, 'xo-modal[xo-name="search"] .xo-field-input__input' ) );
		$close = $this->rule_body( $css, 'xo-modal[xo-name="search"] .xo-modal-content__close--abs' );
		$this->assertStringContainsString( 'width:44px', $close );
		$this->assertStringContainsString( 'height:44px', $close );
		$clear = $this->rule_body( $css, 'xo-modal[xo-name="search"] .xo-predictive-search__clear' );
		$this->assertStringContainsString( 'color:var(--md-ink-secondary)', $clear );
		$this->assertStringContainsString( 'width:44px', $clear );
	}

	/** The page masthead paints the band and its host clears the desktop admin toolbar. */
	public function test_the_sticky_header_owns_the_admin_bar_offset_and_paints(): void {
		$css  = $this->volume( 'chrome.css' );
		$host = $this->rule_body( $css, 'body > header#lc-header:has(#md-masthead)' );
		$this->assertStringContainsString( 'position: sticky', $host );
		$this->assertStringContainsString( 'background: var(--md-bg-header)', $this->rule_body( $css, '#md-masthead' ) );
		$this->assertMatchesRegularExpression( '~@media \(min-width: 601px\)\s*\{\s*body\.admin-bar > header#lc-header:has\(#md-masthead\) \{ top: var\(--wp-admin--admin-bar--height, 32px\)~', $css );
	}

	/**
	 * The PDP does not wear three fixed layers on a phone.
	 *
	 * The quote bar, the chat launcher and the back-to-top button all float at
	 * the bottom; at 152px the button sat over the last section's heading. The
	 * bar already carries the page's quote action, so the shortcut is hidden on
	 * this face. The PDP's own breakpoint also has to be the 990px chrome uses,
	 * or a 990px viewport keeps the desktop layout.
	 */
	public function test_the_pdp_does_not_stack_three_floats_on_a_phone(): void {
		$css = $this->volume( 'chrome.css' );
		$pdp = $this->volume( 'pdp.css' );

		$this->assertMatchesRegularExpression(
			'/body:has\(#cinematic-pdp-template--22148302078205__pattern_product_cinematic\) \.md-back-to-top \{\s*display: none !important;/',
			$css,
			'the back-to-top shortcut is hidden on a phone PDP, where the bar and launcher already float'
		);
		$this->assertStringNotContainsString( '@media (max-width: 989px)', $pdp, "the PDP shares chrome.css's 990px breakpoint" );
		$this->assertStringContainsString( 'text-wrap: balance', $pdp, 'long spec values balance their lines instead of orphaning a parenthesis' );
	}

	/**
	 * A WindPress volume.
	 *
	 * @param string $name The volume file name.
	 */
	private function volume( string $name ): string {
		$path = dirname( (string) ( new \ReflectionClass( Templates::class ) )->getFileName() ) . '/../../content/windpress/' . $name;
		return (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a repository file in a test.
	}

	/**
	 * The keyboard-focus floor survives the components' own resets
	 * (GOAL.md acceptance: a visible focus ring on every focusable control).
	 *
	 * Twenty-odd volumes each set `outline: none` on their own `:focus` rule;
	 * some paint a substitute and some paint nothing, which left a keyboard
	 * visitor with no visible position on the hub buttons, every spec-map
	 * card, the journal search field and the catalog's search, sort and
	 * pagination. A floor below those declarations would lose to them, so it
	 * has to be `!important` — and it has to be two-tone, because the site
	 * gold measures only 2.1:1 on the white header.
	 *
	 * Verified with a real Tab walk on the dev instance (eight faces, 82
	 * controls): every stop paints the pair, and every ring clears 3:1
	 * against its backdrop. `:focus-visible` keeps a mouse click from
	 * drawing it.
	 */
	public function test_the_keyboard_focus_floor_is_two_tone_and_wins(): void {
		$css = $this->volume( 'chrome.css' );

		$this->assertMatchesRegularExpression(
			'/\n:focus-visible \{\s*box-shadow: 0 0 0 2px #ffffff, 0 0 0 4px #131313 !important;/',
			$css,
			'the floor paints a white inner ring and a near-black outer ring, and declares !important so a component reset cannot remove it'
		);
		$this->assertStringNotContainsString(
			':focus:not(:focus-visible) { outline: none !important; }',
			$css,
			'no blanket reset cancels the floor'
		);
		$this->assertMatchesRegularExpression(
			'/\n:focus-visible \{[^}]*!/',
			$css,
			'the floor is authoritative'
		);
	}

	/** The two standing columns flank three foldable groups with the verified logo and contact controls. */
	public function test_the_footer_directory_retains_all_five_columns_and_contacts(): void {
		$footer = $this->template( 'partials/footer.html' );
		$css    = $this->volume( 'footer.css' );
		$this->assertSame( 3, substr_count( $footer, '<section class="md-footer__group">' ) );
		$this->assertStringContainsString( 'class="md-footer__identity"', $footer );
		$this->assertStringContainsString( 'class="md-footer__contact"', $footer );
		$this->assertStringContainsString( '[md_series_nav face="shop"]', $footer );
		$this->assertStringContainsString( 'data-md-footer-copy="info@metal-divider.com"', $footer );
		$this->assertStringContainsString( 'metal-divider-on-dark.webp', $footer );
		$this->assertStringContainsString( 'background: var(--md-bg-footer)', $this->rule_body( $css, '#md-footer' ) );
		$this->assertStringContainsString( 'padding: 92px 0 84px', $this->rule_body( $css, '#md-footer .md-footer__columns' ) );
	}

	/**
	 * The footer drops retired/broken social profile links and exposes the
	 * zero-CLS privacy consent banner plus a reopen trigger in the legal bar.
	 */
	public function test_the_footer_omits_deprecated_social_links_and_exposes_privacy_choices(): void {
		$footer = (string) file_get_contents( dirname( __DIR__, 4 ) . '/content/livecanvas/partials/footer.html' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a repository file in a test.

		$this->assertStringNotContainsString( 'aria-label="Social"', $footer, 'retired social nav landmark is removed' );
		$this->assertStringContainsString( 'https://www.facebook.com/stainlesssteeleverywhere', $footer, 'retired Facebook account is removed' );
		$this->assertStringNotContainsString( 'facebook.com/metaldivider', $footer, 'retired Facebook brand page is removed' );
		$this->assertStringNotContainsString( 'chester-john-1800b4312', $footer, 'broken LinkedIn URL is removed' );
		$this->assertStringContainsString( 'data-md-consent-open', $footer, 'footer legal bar provides a Privacy Choices button' );
		$this->assertStringContainsString( 'id="md-consent-banner"', $footer, 'footer includes the fixed zero-CLS consent banner' );
		$this->assertMatchesRegularExpression( '/<aside[^>]*id="md-consent-banner"[^>]*\bhidden\b/', $footer, 'consent banner starts hidden in raw HTML (CLS = 0)' );
		$this->assertStringContainsString( 'data-md-consent-accept', $footer, 'consent banner exposes an Accept control' );
		$this->assertStringContainsString( 'data-md-consent-reject', $footer, 'consent banner exposes a Reject control' );
		$this->assertStringNotContainsString( 'style="', $footer, 'no inline style: the presentation rule keeps styling in WindPress' );
	}

	/** Opening a desktop menu fetches its photos, while privacy choices mirror the chat launcher. */
	public function test_daylight_menu_and_consent_positions(): void {
		$chrome = $this->volume( 'chrome.css' );
		$this->assertMatchesRegularExpression( '~#md-consent-banner\.md-consent\s*\{[^}]*inset-inline-start:\s*20px~', $chrome );
		$this->assertMatchesRegularExpression( '~\.md-mega__process \.md-mega__photo\s*\{[^}]*max-height:\s*24dvh~', $chrome );
		$header = (string) file_get_contents( dirname( __DIR__, 4 ) . '/content/livecanvas/partials/header.html' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a repository file in a test.
		preg_match_all( '~<template data-md-menu-image>\s*<img [^>]*>~', $header, $photos );
		$this->assertNotEmpty( $photos[0] );
		foreach ( $photos[0] as $photo ) {
			$this->assertStringContainsString( 'loading="eager"', $photo );
		}
	}

	/** The pattern preview uses matching daylight surfaces and text. */
	public function test_pattern_lightbox_daylight_palette(): void {
		$lightbox = $this->volume( 'marquee.css' );
		$actions  = $this->volume( 'pattern-grid.css' );
		$this->assertMatchesRegularExpression( '~\.pattern-lightbox-dialog\s*\{[^}]*background:\s*var\(--md-bg-card\)~', $lightbox );
		$this->assertMatchesRegularExpression( '~\.pattern-lightbox-title\s*\{[^}]*color:\s*var\(--md-ink-primary\)~', $lightbox );
		$this->assertMatchesRegularExpression( '~\.pattern-lightbox-btn--wa[^{}]*\{[^}]*background:\s*var\(--md-bg-band\)~', $actions );
	}

	/** Copy, social and legal controls keep a desktop-sized touch target at every width. */
	public function test_the_footer_tap_floor_is_not_confined_to_phones(): void {
		$css  = $this->volume( 'footer.css' );
		$base = substr( $css, 0, (int) strpos( $css, '@media' ) );
		$this->assertMatchesRegularExpression( '~\.md-footer__copy\s*\{[^}]*height: 44px~', $base );
		$this->assertMatchesRegularExpression( '~#md-footer \.md-footer__social-link\s*\{[^}]*min-height: 44px~', $base );
		$this->assertMatchesRegularExpression( '~#md-footer \.md-footer__legal-btn\s*\{[^}]*min-height: 44px~', $base );
	}

	/** Tall entries keep their photograph inside the 92px column in either reading direction. */
	public function test_phone_fabrication_photos_stay_in_their_grid_column(): void {
		$css = $this->volume( 'inquiry.css' );
		if ( 1 !== preg_match( '~@media\s*\(max-width:\s*680px\)\s*\{((?:[^{}]++|\{[^{}]*\})*)\}~', $css, $match ) ) {
			$this->fail( 'Missing phone layout for the inquiry page.' );
		}
		$photo = $this->rule_body( $match[1], '.md-inquiry-timeline li > figure' );
		$this->assertStringContainsString( 'inline-size: 100%', $photo );
		$this->assertStringContainsString( 'aspect-ratio: auto', $photo );
		$this->assertStringContainsString( 'align-items: stretch', $this->rule_body( $match[1], '.md-inquiry-timeline li' ) );
	}

	/** The narrow form stacks its controls and preserves reachable submit and WhatsApp actions. */
	public function test_inquiry_controls_fit_the_narrow_viewport(): void {
		$css = $this->volume( 'inquiry.css' );
		$this->assertMatchesRegularExpression( '/\.md-inquiry-app \.md-inquiry-field__input\s*\{[^}]*width: 100%;[^}]*height: 54px/', $css );
		$this->assertStringContainsString( 'height: 148px', $css );
		$this->assertStringContainsString( 'min-height: 56px', $css );
		$this->assertMatchesRegularExpression( '/@media\(max-width:680px\)[\s\S]*?\.md-inquiry-app \.md-inquiry-fields,[^{]*\.md-inquiry-app \.md-inquiry-actions,[^{]*\{ grid-template-columns: 1fr/', $css );
	}



	/** The mobile inquiry actions use their full form height, and the footer shortcut leaves the form unobstructed. */
	public function test_inquiry_action_heights_and_back_to_top_are_owned_by_their_components(): void {
		$chrome = $this->volume( 'chrome.css' );
		$this->assertMatchesRegularExpression(
			'~a\[href\^="https://wa\.me/"\][^{]*:not\(\.md-inquiry-whatsapp\)[^{]*\{\s*min-height:\s*48px;~',
			$chrome
		);
		$this->assertStringContainsString( 'position: static;', $this->rule_body( $chrome, 'body:has(#md-inquiry) .md-back-to-top' ) );
		$this->assertMatchesRegularExpression( '~<a class="md-back-to-top" href="#top"~', $this->template( 'partials/footer.html' ) );
	}

	/**
	 * The declaration block of one selector, or '' when the selector is absent.
	 *
	 * @param string $css      The stylesheet fragment.
	 * @param string $selector The exact selector.
	 */
	private function rule_body( string $css, string $selector ): string {
		$pattern = '/' . preg_quote( $selector, '/' ) . '\s*\{([^}]*)\}/';
		if ( 1 !== preg_match( $pattern, $css, $matches ) ) {
			return '';
		}
		return $matches[1];
	}

	/**
	 * Collects every `[x-cloak]` selector in a stylesheet that is neither
	 * gated on `md-js` nor nested inside a positive `@media (scripting: enabled)`
	 * block.
	 *
	 * Walks the stylesheet lexically (respecting comments, quoted strings,
	 * escapes, and brace depth) so nested `@media` blocks are tracked accurately
	 * instead of being flattened by a single-level regex.
	 *
	 * @param string $css Raw stylesheet source.
	 * @return list<string> Offending selector strings (trimmed, truncated to 60 chars).
	 */
	private function ungated_x_cloak_selectors( string $css ): array {
		$offenders     = array();
		$length        = strlen( $css );
		$buffer        = '';
		$paren_depth   = 0;
		$in_string     = '';
		$block_stack   = array();
		$scripting_cnt = 0;

		for ( $i = 0; $i < $length; $i++ ) {
			$char = $css[ $i ];

			if ( '' !== $in_string ) {
				if ( '\\' === $char && $i + 1 < $length ) {
					$buffer .= $char . $css[ $i + 1 ];
					++$i;
					continue;
				}
				if ( $char === $in_string ) {
					$in_string = '';
				}
				$buffer .= $char;
				continue;
			}

			if ( '/' === $char && $i + 1 < $length && '*' === $css[ $i + 1 ] ) {
				$end = strpos( $css, '*/', $i + 2 );
				if ( false === $end ) {
					break;
				}
				$i = $end + 1;
				continue;
			}

			if ( '"' === $char || "'" === $char ) {
				$in_string = $char;
				$buffer   .= $char;
				continue;
			}

			if ( '\\' === $char && $i + 1 < $length ) {
				$buffer .= $char . $css[ $i + 1 ];
				++$i;
				continue;
			}

			if ( '(' === $char ) {
				++$paren_depth;
				$buffer .= $char;
				continue;
			}

			if ( ')' === $char ) {
				$paren_depth = max( 0, $paren_depth - 1 );
				$buffer     .= $char;
				continue;
			}

			if ( ';' === $char && 0 === $paren_depth ) {
				$buffer = '';
				continue;
			}

			if ( '{' === $char ) {
				$prelude = trim( $buffer );
				$buffer  = '';

				if ( '' !== $prelude && '@' === $prelude[0] ) {
					$gates_scripting = $this->is_scripting_enabled_media( $prelude );
					$block_stack[]   = $gates_scripting;
					if ( $gates_scripting ) {
						++$scripting_cnt;
					}
					continue;
				}

				$block_stack[] = false;

				if ( 0 === $scripting_cnt && false !== strpos( $prelude, '[x-cloak]' ) ) {
					foreach ( $this->split_selectors( $prelude ) as $selector ) {
						if ( false === strpos( $selector, '[x-cloak]' ) ) {
							continue;
						}
						if ( false === strpos( $selector, 'md-js' ) ) {
							$normalized  = (string) preg_replace( '/\s+/', ' ', $selector );
							$offenders[] = mb_substr( $normalized, 0, 60 );
						}
					}
				}
				continue;
			}

			if ( '}' === $char ) {
				$buffer = '';
				if ( array() !== $block_stack ) {
					$was_scripting = array_pop( $block_stack );
					if ( true === $was_scripting ) {
						--$scripting_cnt;
					}
				}
				continue;
			}

			$buffer .= $char;
		}

		return $offenders;
	}

	/**
	 * Whether an at-rule prelude is an `@media` query that unconditionally
	 * requires `scripting: enabled` across every branch.
	 *
	 * @param string $prelude Trimmed at-rule header before `{`.
	 */
	private function is_scripting_enabled_media( string $prelude ): bool {
		if ( 1 !== preg_match( '/^@media(?:\s+|(?=\())(.*)$/is', $prelude, $match ) ) {
			return false;
		}
		$query_list = trim( $match[1] );
		if ( '' === $query_list ) {
			return false;
		}

		foreach ( explode( ',', $query_list ) as $branch ) {
			$branch = trim( $branch );
			if ( '' === $branch ) {
				return false;
			}
			// Reject negated queries (`not ...`) and disjunctive `or` clauses,
			// either of which can match when scripting is disabled.
			if ( 1 === preg_match( '/\b(?:not|or)\b/i', $branch ) ) {
				return false;
			}
			if ( 1 !== preg_match( '/\(\s*scripting\s*:\s*enabled\s*\)/i', $branch ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Splits a CSS selector list on top-level commas (outside parentheses,
	 * brackets, and quoted strings).
	 *
	 * @param string $selector_list Raw selector list before `{`.
	 * @return list<string> Trimmed individual selectors.
	 */
	private function split_selectors( string $selector_list ): array {
		$selectors     = array();
		$length        = strlen( $selector_list );
		$current       = '';
		$paren_depth   = 0;
		$bracket_depth = 0;
		$in_string     = '';

		for ( $i = 0; $i < $length; $i++ ) {
			$char = $selector_list[ $i ];

			if ( '' !== $in_string ) {
				if ( '\\' === $char && $i + 1 < $length ) {
					$current .= $char . $selector_list[ $i + 1 ];
					++$i;
					continue;
				}
				if ( $char === $in_string ) {
					$in_string = '';
				}
				$current .= $char;
				continue;
			}

			if ( '"' === $char || "'" === $char ) {
				$in_string = $char;
				$current  .= $char;
				continue;
			}

			if ( '\\' === $char && $i + 1 < $length ) {
				$current .= $char . $selector_list[ $i + 1 ];
				++$i;
				continue;
			}

			if ( '(' === $char ) {
				++$paren_depth;
			} elseif ( ')' === $char ) {
				$paren_depth = max( 0, $paren_depth - 1 );
			} elseif ( '[' === $char ) {
				++$bracket_depth;
			} elseif ( ']' === $char ) {
				$bracket_depth = max( 0, $bracket_depth - 1 );
			} elseif ( ',' === $char && 0 === $paren_depth && 0 === $bracket_depth ) {
				$trimmed = trim( $current );
				if ( '' !== $trimmed ) {
					$selectors[] = $trimmed;
				}
				$current = '';
				continue;
			}

			$current .= $char;
		}

		$trimmed = trim( $current );
		if ( '' !== $trimmed ) {
			$selectors[] = $trimmed;
		}

		return $selectors;
	}
}
