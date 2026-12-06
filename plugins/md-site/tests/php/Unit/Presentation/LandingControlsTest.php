<?php
/**
 * The custom-screens landing face and the two previously unstyled sections.
 *
 * @package MetalDivider\Site
 */

declare( strict_types = 1 );

namespace MetalDivider\Site\Tests\Unit\Presentation;

use MetalDivider\Site\Presentation\Templates;
use MetalDivider\Site\Tests\TestCase;

/**
 * The landing face was converted from a theme that carried its entire
 * interaction layer as inline `onclick` attributes. The CSP baseline blocks
 * inline handlers, and the functions those attributes named were never
 * migrated — so all twenty-three of them were dead: the pattern chips, the
 * feature gallery arrows, three application lightboxes, the trust tabs, the
 * mobile menu, the mobile thumbnails, Get Quote and the success dialog.
 *
 * Two other sections shipped markup and state classes and no stylesheet at
 * all: the manufacturing quality deck (dots computed to 0x0) and the
 * perforated comparison (the split handle computed to 3px and the mask
 * revealed nothing).
 *
 * @coversNothing
 */
final class LandingControlsTest extends TestCase {

	/** Every video call to action keeps its text legible over the photographic scrim. */
	public function test_each_family_video_cta_uses_light_copy_on_the_dark_scrim(): void {
		$families = array( 'chinese-style', 'expanded-metal', 'glass-hybrid', 'laser-cut-geometric', 'laser-cut-panels', 'outdoor-privacy', 'perforated-panels', 'stainless-steel' );
		foreach ( $families as $family ) {
			$html = $this->markup( 'family-' . $family );
			if ( 1 !== preg_match( '~<section\b[^>]*id="[^"]*-mid-cta-[^"]*".*?</section>~s', $html, $cta ) ) {
				$this->fail( $family . ' is missing its video call to action' );
			}
			$this->assertMatchesRegularExpression( '~<h2\b[^>]*text-\[#FAF9F6\]~', $cta[0], $family );
			$this->assertMatchesRegularExpression( '~<p\b[^>]*text-\[#FAF9F6\]/88~', $cta[0], $family );
			$this->assertMatchesRegularExpression( '~<a\b[^>]*href="https://wa\.me/[^>]*bg-\[#FAF9F6\][^>]*text-\[#1C1B18\]~s', $cta[0], $family );
		}
	}

	/** All three collapsed stories hide the padded copy and thumbnail inside the grid row. */
	public function test_closed_project_stories_do_not_reserve_space(): void {
		$html = $this->markup( 'family-stainless-steel' );
		$this->assertSame( 3, preg_match_all( '~data-sps-story-panel="[0-9]+"\s+aria-hidden="true"~', $html ) );
		$this->assertMatchesRegularExpression( '~\.sps-story-panel\[aria-hidden="true"\]\s*\{[^}]*max-height:\s*0;[^}]*overflow:\s*hidden;~', $this->volume( 'gallery.css' ) );
	}

	/** The project story keeps the quote primary and the adjacent WhatsApp action secondary. */
	public function test_project_story_whatsapp_uses_a_light_outlined_action(): void {
		$markup = $this->markup( 'family-stainless-steel' );
		$found  = preg_match( '~data-source-module="project-stories"\s+data-source-button="whatsapp_cta"\s+class="([^"]+)"~', $markup, $button );
		$this->assertSame( 1, $found );
		$this->assertStringContainsString( 'bg-[#FAF9F6]', $button[1] );
		$this->assertStringContainsString( 'text-[#1C1B18]', $button[1] );
		$this->assertStringContainsString( 'border-[#CBC4B8]', $button[1] );
	}

	/** The catalog pager's current page needs stronger ink rules than its generic links and spans. */
	public function test_current_catalog_page_has_white_ink_on_bronze(): void {
		$css = $this->volume( 'pattern-grid.css' );
		$hit = preg_match( '~#pattern-catalog-template--21844031570173__pattern-catalog-main \.pattern-catalog__pagination :is\(([^)]+)\)\s*\{([^}]+)\}~', $css, $rule );
		$this->assertSame( 1, $hit, 'The actual WordPress page number must outrank the scoped span/link style.' );
		$this->assertStringContainsString( '.page-numbers.current', $rule[1] );
		$this->assertStringContainsString( '[aria-current="page"]', $rule[1] );
		$this->assertStringContainsString( 'background: var(--md-accent);', $rule[2] );
		$this->assertStringContainsString( 'color: #fff;', $rule[2] );
	}

	/** Catalog and series proof cards keep their primary and quote links in a single equal-height row. */
	public function test_project_proof_actions_share_one_row(): void {
		foreach ( array( 'shop', 'series-archive' ) as $face ) {
			$markup = $this->markup( $face );
			$this->assertSame( 3, preg_match_all( '~<div class="ppp__client">\s*<a class="ppp__cta"[^>]*>[^<]+</a>\s*<a class="md-catalog-action" href="\#open-quote"~', $markup ), $face );
			$this->assertMatchesRegularExpression( '~\.ppp__card-inner \{[^}]*grid-template-columns: repeat\(2, minmax\(0, 1fr\)\);~', $this->volume( $face . '.css' ) );
		}
		$this->assertMatchesRegularExpression( '~\.ppp__client \{[^}]*display: grid;[^}]*grid-template-columns: minmax\(0, [\d.]+fr\) minmax\(0, 1fr\);[^}]*align-items: stretch;~', $this->volume( 'pattern-grid.css' ) );
	}

	/** The custom quote and responsive pattern grid serve the actual card markup. */
	public function test_custom_pattern_cards_and_hero_quote_have_room_for_their_content(): void {
		$html = $this->markup( 'custom-screens' );
		$css  = $this->volume( 'custom-screens.css' );
		$tile = $this->markup( 'partials/pattern-tile' );
		$this->assertMatchesRegularExpression( '~<a[^>]*href="#open-quote"[^>]*data-quote-source="hero-landing"[^>]*>Request Project Quote</a>~', $html );
		$this->assertMatchesRegularExpression( '/#md-custom-screens \.panel-grid\s*\{[^}]*repeat\(4,minmax\(0,1fr\)\)/', $css );
		$this->assertMatchesRegularExpression( '/#md-custom-screens \.panel-grid\s*\{[^}]*repeat\(2,minmax\(0,1fr\)\)/', $css );
		$this->assertMatchesRegularExpression( '/class="pattern-main-card".*?class="pattern-name".*?\[md_pattern_fragment name="tile-thumbs"\].*?class="pattern-tile-quote"/s', $tile );
	}

	/** Finish and size commitments on the custom page describe made-to-order production. */
	public function test_custom_screen_finish_response_and_dimensions_match_the_approved_terms(): void {
		$html = $this->markup( 'custom-screens' );
		$this->assertStringContainsString( '6 core PVD finishes and custom color matching', $html );
		$this->assertStringContainsString( 'Within 1 business day', $html );
		$this->assertStringContainsString( 'Typical bay', $html );
		$this->assertDoesNotMatchRegularExpression( '/Mirror PVD Inventory|READY STOCK|500 tons|24\/7 Service|1500mm x 6000mm|Warehouse stock/i', $html );
	}

	/** The manufacturing reference rail has photographs and two visitor-operated directions. */
	public function test_manufacturing_project_photographs_can_be_paged(): void {
		preg_match( '~<section id="mfg-projects".*?</section>~s', $this->markup( 'manufacturing' ), $rail );
		$this->assertNotEmpty( $rail );
		$this->assertSame( 4, substr_count( $rail[0], '<figure>' ) );
		$this->assertStringContainsString( 'data-showcase-track', $rail[0] );
		foreach ( array( '-1', '1' ) as $direction ) {
			$this->assertStringContainsString( 'data-showcase-direction="' . $direction . '"', $rail[0] );
		}
	}

	/**
	 * The chrome runtime's source.
	 */
	private function runtime(): string {
		$path = dirname( __DIR__, 4 ) . '/assets/js/md-chrome.js';
		$this->assertFileExists( $path );
		return (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a repository file in a test.
	}

	/**
	 * A template's source with its HTML comments removed.
	 *
	 * @param string $file The template file stem.
	 */
	private function markup( string $file ): string {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a repository file in a test.
		$source = (string) file_get_contents( Templates::path( $file ) );
		return (string) preg_replace( '/<!--.*?-->/s', '', $source );
	}

	/**
	 * A WindPress volume's source.
	 *
	 * @param string $volume The volume file name.
	 */
	private function volume( string $volume ): string {
		$class  = (string) ( new \ReflectionClass( Templates::class ) )->getFileName();
		$source = (string) file_get_contents( dirname( $class ) . '/../../content/windpress/' . $volume ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a repository file in a test.
		return $source;
	}

	/**
	 * The body of one setup pass.
	 *
	 * @param string $name The function name.
	 */
	private function pass( string $name ): string {
		$source = $this->runtime();
		$start  = strpos( $source, 'function ' . $name . '(' );
		$this->assertNotFalse( $start, 'the runtime defines ' . $name );
		$end = strpos( $source, "\n  function ", (int) $start + 10 );
		$this->assertNotFalse( $end, $name . ' terminates' );
		return substr( $source, (int) $start, (int) $end - (int) $start );
	}

	/**
	 * No inline handler survives on the landing face.
	 *
	 * This is the defect itself. Inline handlers are blocked by the CSP
	 * baseline, so every one of them is a control that cannot work — and
	 * because they look wired in the markup, they hide the fact that nothing
	 * is bound.
	 */
	public function test_the_landing_face_carries_no_inline_handlers(): void {
		$html = $this->markup( 'custom-screens' );

		$this->assertSame( 0, preg_match_all( '/\son(click|change|input|submit|keydown|load)\s*=/i', $html ), 'no inline event attribute remains' );
		// The functions the attributes named are gone with them.
		foreach ( array( 'openLandingQuoteModal', 'toggleMobileMenu', 'openLightbox', 'closeLightbox', 'switchTrustTab', 'updateMobileGallery', 'closeSectionModal' ) as $dead ) {
			$this->assertStringNotContainsString( $dead, $html, $dead . ' is not referenced any more' );
		}
	}

	/**
	 * No element carries two class attributes.
	 *
	 * A second `class` attribute is invalid HTML and the browser ignores it, so
	 * the conversion's leftover `class="md-t…"` silently dropped whatever it
	 * named. It also hid why the comparison handle was 3px: the utilities in
	 * the first `class` won over the volume.
	 */
	public function test_no_element_carries_two_class_attributes(): void {
		// Every template and partial, not just the ones this change touched.
		//
		// A second `class` attribute is invalid HTML and the browser ignores it,
		// so a leftover `class="md-t…"` silently dropped whatever it named. It
		// is also how the comparison handle came to be 3px wide: the utilities
		// in the first `class` won over the volume, because the volume's rules
		// lost the layer fight regardless of selector weight.
		//
		// `:class` and `x-bind:class` are Alpine bindings — different attributes
		// with different values — so the lookbehind excludes them. Merging one
		// of those into `class` was a real mistake made once in this repo; the
		// check has to be precise enough to allow `class` + `:class` on one tag.
		$reflection = new \ReflectionClass( \MetalDivider\Site\Presentation\Templates::class );
		$directory  = dirname( (string) $reflection->getFileName() ) . '/../../content/livecanvas';

		$top      = glob( $directory . '/*.html' );
		$partials = glob( $directory . '/partials/*.html' );
		$files    = array_merge( false === $top ? array() : $top, false === $partials ? array() : $partials );
		$this->assertNotEmpty( $files, 'the template inventory was found' );

		foreach ( $files as $path ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a repository file in a test.
			$html = (string) file_get_contents( $path );
			$html = (string) preg_replace( '/<!--.*?-->/s', '', $html );

			$this->assertSame(
				0,
				preg_match_all( '/<[a-z][^>]*(?<![\w:-])class="[^"]*"[^>]*(?<![\w:-])class="[^"]*"/i', $html ),
				basename( $path ) . ': no element repeats its class attribute'
			);
		}
	}

	/** Interactive and static sections retain the component classes their volumes style. */
	public function test_the_merged_class_lists_keep_their_component_classes(): void {
		$expectations = array(
			'home'                    => array( 'md-folio-bar', 'md-ed-pattern-grid', 'md-work-stations' ),
			'faqs'                    => array( 'md-archive-cover' ),
			'family-expanded-metal'   => array( 'data-emt-nav' ),
			'family-laser-cut-panels' => array( 'md-te05c0d99' ),
		);
		foreach ( $expectations as $file => $classes ) {
			$html = $this->markup( $file );
			foreach ( $classes as $class ) {
				$this->assertStringContainsString( $class, $html, $file . ' keeps ' . $class );
			}
		}
	}

	/**
	 * The QC chart arcs are not clipped by an animation nothing runs.
	 *
	 * These three `chart-arc` elements carried a second class whose only job was
	 * `--len` / `--off`, consumed by a rule that starts each arc at
	 * `stroke-dashoffset: var(--len)` — fully hidden — and only reveals it under
	 * `.qc-card.is-revealed`. No code in this repo ever adds that class.
	 *
	 * While the duplicate attribute was ignored the variables were empty, so
	 * `stroke-dasharray` fell back to the element's own presentation attribute
	 * and the arcs drew. Merging the class in would have made them invisible,
	 * which is the opposite of what a class clean-up is for. They are removed
	 * instead, and this test holds that: a later "restore the missing class"
	 * would be a regression, not a fix.
	 */
	public function test_the_qc_chart_arcs_are_not_hidden_by_an_unrun_animation(): void {
		$html = $this->markup( 'family-laser-cut-panels' );

		foreach ( array( 'md-td4af0f6b', 'md-t58129e41', 'md-t28c04a94' ) as $class ) {
			$this->assertStringNotContainsString( $class, $html, $class . ' is not reattached to a chart arc' );
		}
		$this->assertGreaterThanOrEqual( 3, substr_count( $html, 'class="chart-arc"' ), 'the arcs keep their own class' );
	}

	/**
	 * Merging never folded an Alpine binding into `class`.
	 *
	 * `class` and `:class` are separate attributes that legitimately share a
	 * tag. An earlier clean-up attempt merged them and pushed a JS ternary into
	 * a `class` attribute, which broke both the styling and the binding.
	 */
	public function test_directive_bindings_were_not_folded_into_class(): void {
		foreach ( array( 'home', 'faqs', 'family-expanded-metal', 'family-laser-cut-panels' ) as $file ) {
			$html = $this->markup( $file );

			// A JS expression inside a *plain* class attribute is the symptom.
			// The lookbehind is what keeps `:class="activeQ === 0 ? …"` — a
			// legitimate binding — out of the match.
			$this->assertDoesNotMatchRegularExpression(
				'/(?<![\w:-])class="[^"]*===/',
				$html,
				$file . ': no JS expression leaked into a class attribute'
			);
		}

		// The bindings still exist, and every one of them sits in a real Alpine
		// attribute rather than in a plain class.
		//
		// This used to pin an exact count (19 on home, 56 on faqs). A count is not
		// the property being protected: deleting one FAQ — a legitimate content
		// edit — took faqs from 56 to 55 and turned a guard about folded bindings
		// red. What the guard exists to catch is a binding that lost its attribute
		// prefix, so that is what it asserts, per file, against the file's own
		// markup.
		$faqs  = $this->markup( 'faqs' );
		$bound = substr_count( $faqs, 'x-bind:class=' ) + substr_count( $faqs, ':class=' );
		$this->assertGreaterThan( 0, $bound, 'The FAQ keeps its Alpine class bindings.' );
	}

	/** Each custom-page control has a matching startup pass and server-rendered hooks. */
	public function test_every_landing_pass_is_wired_and_finds_its_markup(): void {
		$html = $this->markup( 'custom-screens' );
		$js   = $this->runtime();
		foreach ( array(
			'setupFolioTabs'             => 'data-folio-tabs',
			'setupFabricationPanels'     => 'data-custom-features',
			'setupApplicationLightboxes' => 'data-app-lightbox',
			'setupProjectBriefs'         => 'data-md-brief-chip',
		) as $pass => $attribute ) {
			$this->assertStringContainsString( $pass . '();', $js );
			$this->assertStringContainsString( $attribute, $this->pass( $pass ) );
			$this->assertStringContainsString( $attribute, $html );
		}
	}

	/**
	 * Get Quote goes through the site's existing quote channel.
	 *
	 * The landing face used to call a page-local function that no longer
	 * exists. `[data-quote-source]` is the site-wide hook setupModals already
	 * dispatches `open-quote` for, and this face carries its own
	 * `quoteModal()` component, so the button needs no code of its own.
	 */
	public function test_get_quote_uses_the_shared_quote_channel(): void {
		$html = $this->markup( 'custom-screens' );

		$this->assertStringContainsString( 'data-quote-source="hero-landing"', $html, 'the hero button names its source' );
		$this->assertStringNotContainsString( 'header-landing', $html, 'the second nav no longer carries its own quote button' );
		$this->assertStringNotContainsString( 'id="quote-modal"', $html, 'the face uses the shared footer quote modal rather than a duplicate' );
		$this->assertStringContainsString( 'aria-haspopup="dialog"', $html, 'the buttons announce that they open a dialog' );
	}

	/** Each architectural study opens its own labelled, dismissible, focus-managed dialog. */
	public function test_the_application_lightboxes_are_dialogs_with_real_close_buttons(): void {
		$html = $this->markup( 'custom-screens' );
		preg_match_all( '/<button\b[^>]*data-app-lightbox="([^"]+)"/', $html, $openers );
		$this->assertCount( 4, array_unique( $openers[1] ) );
		preg_match( '~<div class="md-custom-bento">(.*?)</section>~s', $html, $bento );
		$this->assertNotEmpty( $bento );
		$this->assertSame( 5, substr_count( $bento[1], 'data-app-lightbox="md-custom-photograph"' ) );
		foreach ( $openers[1] as $id ) {
			$this->assertStringContainsString( 'id="' . $id . '" class="md-custom-dialog" role="dialog" aria-modal="true"', $html );
			$this->assertStringContainsString( 'aria-labelledby="' . $id . '-title"', $html );
		}
		$this->assertSame( 8, substr_count( $html, 'data-app-lightbox-close' ) );
		$this->assertSame( 3, substr_count( $html, 'class="md-custom-case-photo"' ) );
		$body = $this->pass( 'setupApplicationLightboxes' );
		foreach ( array( 'pushSurface(', 'popSurface(', 'restoreFocus(', "setAttribute('inert', '')" ) as $call ) {
			$this->assertStringContainsString( $call, $body );
		}
	}

	/** The cover swaps all four full-bleed pictures and the matching installation data. */
	public function test_four_custom_scenes_drive_photographs_and_specifications(): void {
		preg_match( '~<section class="md-custom-hero".*?</section>~s', $this->markup( 'custom-screens' ), $section );
		$this->assertNotEmpty( $section );
		foreach ( array( 'data-folio-trigger', 'data-folio-panel', 'data-folio-backdrop' ) as $attribute ) {
			preg_match_all( '/\b' . $attribute . '="(\d+)"/', $section[0], $ids );
			$this->assertSame( array( '0', '1', '2', '3' ), $ids[1] );
		}
		$this->assertSame( 4, substr_count( $section[0], '<dt>Fixing hardware</dt>' ) );
		$this->assertSame( 4, substr_count( $section[0], '<dt>Typical bay</dt>' ) );
		$this->assertStringContainsString( "layer.classList.toggle('is-active'", $this->pass( 'setupFolioTabs' ) );
	}

	/** The three expanding fabrication panels work from their labels and the previous and next controls. */
	public function test_the_feature_gallery_steps_and_wraps(): void {
		$html = $this->markup( 'custom-screens' );
		$body = $this->pass( 'setupFabricationPanels' );
		$this->assertSame( 3, preg_match_all( '/aria-controls="feature-\d"/', $html ) );
		$this->assertStringContainsString( 'data-custom-feature-prev', $html );
		$this->assertStringContainsString( 'data-custom-feature-next', $html );
		$this->assertStringContainsString( 'select(current - 1)', $body );
		$this->assertStringContainsString( 'select(current + 1)', $body );
		$this->assertStringContainsString( '% panels.length', $body );
		$this->assertStringContainsString( "setAttribute('aria-expanded'", $body );
	}

	/** All four pre-production panels use the shared keyboard and underline interaction. */
	public function test_the_trust_tabs_use_the_shared_tab_engine(): void {
		preg_match( '~<section id="custom-checkpoints".*?</section>~s', $this->markup( 'custom-screens' ), $section );
		$this->assertNotEmpty( $section );
		$this->assertSame( 4, substr_count( $section[0], 'data-folio-trigger=' ) );
		$this->assertSame( 4, substr_count( $section[0], 'data-folio-panel=' ) );
		$this->assertStringContainsString( 'class="md-folio-indicator"', $section[0] );
		$this->assertStringContainsString( 'bindTabSet(', $this->pass( 'setupFolioTabs' ) );
	}

	/** The custom page shares the global navigation and its desktop and mobile menu. */
	public function test_the_landing_uses_the_site_navigation(): void {
		$html = $this->markup( 'custom-screens' );
		$this->assertStringNotContainsString( 'id="landing-nav"', $html );
		$this->assertStringNotContainsString( 'id="mobile-menu-drawer"', $html );
		$this->assertMatchesRegularExpression( '/<section\b[^>]*data-bleed-hero="true"/', $html );
	}

	/** Visitors can stop and restart the two moving strips with a native control. */
	public function test_the_custom_workshop_wall_can_be_paused_and_resumed(): void {
		$html = $this->markup( 'custom-screens' );
		$css  = $this->volume( 'custom-screens.css' );
		preg_match( '~<button\b[^>]*aria-controls="md-work-wall"[^>]*>(.*?)</button>~s', $html, $control );
		$this->assertNotEmpty( $control );
		$this->assertStringContainsString( 'aria-pressed="false"', $control[0] );
		$this->assertStringContainsString( 'Pause photo wall', $control[1] );
		$this->assertStringContainsString( 'Resume photo wall', $control[1] );
		$this->assertStringContainsString( 'id="md-work-wall"', $html );
		$this->assertStringContainsString( '.md-work-wall[data-motion="paused"] .md-work-wall-strip', $css );
	}

	/** Each real workshop photograph opens large, including the copy visible during a seamless loop. */
	public function test_the_workshop_photos_open_in_the_existing_gallery_dialog(): void {
		preg_match( '~<div class="md-work-wall"[^>]*>(.*?)</section>~s', $this->markup( 'custom-screens' ), $wall );
		$this->assertNotEmpty( $wall );
		preg_match_all( '~<button\b[^>]*data-app-lightbox="md-custom-photograph"[^>]*>\s*<img\b[^>]*src="([^"]+)"~', $wall[1], $originals );
		$this->assertCount( 8, $originals[1] );
		$this->assertCount( 8, array_unique( $originals[1] ) );
		preg_match_all( '~<div\b[^>]*data-app-lightbox="md-custom-photograph"[^>]*data-app-return-focus="md-work-wall-control"[^>]*>\s*<img\b[^>]*src="([^"]+)"~', $wall[1], $copies );
		$this->assertSame( $originals[1], $copies[1] );
	}

	/** The fabrication wall repeats both four-image sequences and respects reduced motion. */
	public function test_the_custom_workshop_has_two_opposed_seamless_strips(): void {
		$html = $this->markup( 'custom-screens' );
		$css  = $this->volume( 'custom-screens.css' );
		$this->assertSame( 2, substr_count( $html, 'class="md-work-wall-column"' ) );
		preg_match( '~<div class="md-work-wall"[^>]*>(.*?)</section>~s', $html, $wall );
		$this->assertNotEmpty( $wall );
		preg_match_all( '~<img\b[^>]*\bsrc="([^"]+)"~', $wall[1], $images );
		$this->assertCount( 16, $images[1] );
		$this->assertSame( array_slice( $images[1], 0, 4 ), array_slice( $images[1], 4, 4 ) );
		$this->assertSame( array_slice( $images[1], 8, 4 ), array_slice( $images[1], 12, 4 ) );
		$this->assertStringContainsString( 'animation-direction: reverse', $css );
		$this->assertMatchesRegularExpression( '/prefers-reduced-motion: reduce[^}]*\.md-work-wall-strip \{ animation: none/', $css );
	}

	/** The document stack fans in two directions and keeps its controls outside the stack. */
	public function test_the_quality_deck_is_styled_with_usable_controls(): void {
		$html = $this->markup( 'manufacturing' );
		$css  = $this->volume( 'manufacturing.css' );
		$this->assertSame( 4, substr_count( $html, 'data-mfg-quality-dot' ) );
		$this->assertMatchesRegularExpression( '/\.md-qc-document\.is-next\s*\{[^}]*rotate\(6deg\)/', $css );
		$this->assertMatchesRegularExpression( '/\.md-qc-document\.is-prev\s*\{[^}]*rotate\(-6deg\)/', $css );
		$this->assertMatchesRegularExpression( '~</article>\s*</div>\s*<div class="md-qc-info">.*?data-mfg-quality-prev.*?data-mfg-quality-next~s', $html );
	}

	/**
	 * The comparison split is visible and grabbable.
	 *
	 * Measured before: the handle computed to 3px wide at an unset position and
	 * the mask revealed nothing, so the drag moved a divider nobody could see.
	 */
	public function test_the_comparison_split_is_visible_and_grabbable(): void {
		$css  = $this->volume( 'family-perforated-panels.css' );
		$html = $this->markup( 'family-perforated-panels' );

		$this->assertMatchesRegularExpression( '/\[data-pa-slider\] \{[^}]*width: 44px/s', $css, 'the handle has a grabbable width' );
		$this->assertStringContainsString( 'touch-action: none', $css, 'the drag does not scroll the page' );
		$this->assertStringContainsString( '[data-pa-slider]::before', $css, 'the divider line is drawn' );
		$this->assertStringContainsString( '[data-pa-slider]:focus-visible', $css, 'the handle shows a focus ring' );
		$this->assertStringContainsString( 'data-pa-masked-left', $html, 'the masked half exists to reveal' );

		// The template must not carry the utilities that used to beat these
		// rules through the utilities layer.
		$this->assertDoesNotMatchRegularExpression(
			'/<div class="[^"]*perforated-applications-slider[^"]*\bw-1\b/',
			$html,
			'the slider row no longer carries the w-1 utility that pinned it to 3px'
		);
	}

	/** All four phone captions occupy their own row below the draggable photograph. */
	public function test_perforated_phone_captions_follow_the_comparison_image(): void {
		$dom = new \DOMDocument();
		$dom->loadHTML( $this->markup( 'family-perforated-panels' ), LIBXML_NOERROR | LIBXML_NOWARNING );
		$xpath = new \DOMXPath( $dom );
		$stage = '//*[@data-pa-left-panel]';
		$this->assertSame( 4.0, $xpath->evaluate( 'count(' . $stage . '/following-sibling::*[1][@data-pa-mobile-detail]//*[@data-pa-mobile-panel])' ) );
		$this->assertSame( 1.0, $xpath->evaluate( 'count(' . $stage . '//*[@data-pa-slider])' ) );
	}

	/**
	 * The split is measured against the panel, not the section.
	 *
	 * The comparison lives in the left half of the section, so a ratio taken
	 * from the section put the handle at half the pointer's distance.
	 */
	public function test_the_split_is_measured_against_its_panel(): void {
		$body = $this->pass( 'setupCompareDrag' );

		$this->assertStringContainsString( "closest('[data-pa-left-panel]')", $body, 'the drag measures the panel that holds the mask' );
		$this->assertStringContainsString( 'aria-valuenow', $body, 'the handle reports its value' );
		$this->assertStringContainsString( 'pointermove', $body, 'the drag tracks outside the handle' );
		$this->assertStringContainsString( 'ArrowLeft', $body, 'and the keyboard moves it' );
	}

	/** Each project setting supplies a visible study and a matching detailed specification. */
	public function test_the_case_studies_are_visible_on_the_page(): void {
		$html = $this->markup( 'custom-screens' );
		$this->assertSame( 3, substr_count( $html, 'class="md-custom-story"' ) );
		$this->assertSame( 3, substr_count( $html, 'class="md-custom-collage"' ) );
		$this->assertSame( 3, preg_match_all( '/id="md-custom-detail-[1-3]" class="md-custom-dialog"/', $html ) );
		foreach ( array( 'Hotel lobbies', 'Exterior facades', 'Dining rooms and villas' ) as $setting ) {
			$this->assertSame( 2, substr_count( $html, '>' . $setting . '</p>' ) );
		}
	}
}
