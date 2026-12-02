<?php
/**
 * The footer quote dialog places the inquiry form, not a link to it.
 *
 * @package MetalDivider\Site
 */

declare( strict_types = 1 );

namespace MetalDivider\Site\Tests\Unit\Presentation;

use MetalDivider\Site\Presentation\Templates;
use MetalDivider\Site\Tests\TestCase;

/**
 * A PDP's "Request a Quote" opened a dialog whose only action was a plain
 * `/inquiry/` link.
 *
 * The footer is the single quote target on every page (`#open-quote` is one
 * real element site-wide), so the dialog's body decides what the highest-intent
 * click on a pattern page actually does. With a link there, the visitor lost
 * the pattern they were looking at at the exact moment they asked about it:
 * they landed on the generic inquiry page with no context, and the PDP had no
 * form at all.
 *
 * The fix places `[md_inquiry_form]` in the dialog. The shortcode resolves the
 * pattern from the current post (`Form::render()` → `Pattern::from_current_post()`),
 * so the dialog inherits the PDP's pattern with no per-page wiring, and brings
 * the plugin's own fields, honeypot and Turnstile slot.
 *
 * These are markup guards, not behaviour tests: they hold the template shape
 * the real-browser acceptance depends on, and fail loudly if the dialog is
 * ever "simplified" back to a link.
 *
 * @coversNothing
 */
final class QuoteModalFormTest extends TestCase {

	/**
	 * One partial's source with its HTML comments removed.
	 *
	 * The comments in these files document the very tokens the assertions look
	 * for ("this band must not carry [md_inquiry_form]", "the link-only CTA
	 * band"), so matching raw source would fail on the explanation of the rule
	 * rather than on a violation of it.
	 *
	 * @param string $relative Path under content/livecanvas/.
	 */
	private function markup( string $relative ): string {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a repository file in a test.
		$source = (string) file_get_contents( Templates::path( $relative, true ) );
		return (string) preg_replace( '/<!--.*?-->/s', '', $source );
	}

	/**
	 * The footer partial's markup.
	 */
	private function footer(): string {
		return $this->markup( 'partials/footer.html' );
	}

	/**
	 * The quote dialog's markup, from its opening element to the end of the
	 * card that closes it.
	 *
	 * The card is the dialog's body; asserting inside it — rather than in the
	 * whole footer — is what makes "the dialog contains the form" a real claim
	 * instead of "the file mentions a form somewhere".
	 */
	private function modal_card(): string {
		$footer = $this->footer();
		$start  = strpos( $footer, 'class="md-quote-modal__card"' );
		$this->assertNotFalse( $start, 'the footer ships the quote dialog card' );

		$end = strpos( $footer, '<!-- /md-quote-modal -->', $start );
		if ( false === $end ) {
			// The card is the last element before the dialog closes; cut at the
			// dialog's closing div when no explicit marker exists.
			$end = strpos( $footer, '</div>', (int) strpos( $footer, '[md_inquiry_form', $start ) );
		}
		$this->assertNotFalse( $end, 'the quote dialog card terminates' );

		return substr( $footer, (int) $start, (int) $end - (int) $start );
	}

	/**
	 * The dialog's body is the form shortcode.
	 */
	public function test_the_quote_dialog_contains_the_inquiry_form_shortcode(): void {
		$card = $this->modal_card();

		$this->assertStringContainsString(
			'[md_inquiry_form',
			$card,
			'the quote dialog places the inquiry form'
		);
		$this->assertStringContainsString(
			'source_module="quote-modal"',
			$card,
			'the form names this entry point, so the inquiry record shows where it came from'
		);
	}

	/**
	 * No plain inquiry-page link replaces the form.
	 *
	 * This is the regression itself: the dialog's primary action must not be a
	 * link that throws the pattern context away.
	 */
	public function test_the_quote_dialog_does_not_replace_the_form_with_a_plain_inquiry_link(): void {
		$card = $this->modal_card();

		$this->assertDoesNotMatchRegularExpression(
			'#<a\b[^>]*href="/inquiry/?"#',
			$card,
			'the dialog must not link to the inquiry page in place of the form'
		);
		// The link-only CTA band is not the dialog's body either: it carries
		// that same /inquiry/ link, and placing it here was the original bug.
		$this->assertStringNotContainsString(
			'lc_get_partial slug="md-inquiry-cta"',
			$card,
			'the dialog must not embed the link-only CTA band'
		);
	}

	/**
	 * The form is included directly, not through a partial indirection.
	 *
	 * A partial would be a shared, duplicated body: the form's markup carries
	 * fixed ids (`md-inquiry-name`, `md-inquiry-source-*`) and `inquiry.js`
	 * binds only the first `.md-inquiry-app` on a page, so a form reaching the
	 * page twice leaves the second copy inert and its ids colliding.
	 */
	public function test_the_inquiry_cta_band_stays_a_link_band(): void {
		$band = $this->markup( 'partials/md-inquiry-cta.html' );

		$this->assertStringNotContainsString(
			'[md_inquiry_form',
			$band,
			'the shared CTA band must not render the form: it is included by eighteen page sections, and the form cannot appear twice on a page'
		);
		$this->assertStringContainsString( 'md-inquiry-cta__primary', $band, 'the band keeps its own primary link' );
	}

	/**
	 * The dialog keeps the opening mechanism and the styling that already
	 * worked: the Alpine quoteModal component, #open-quote as the anchor, and
	 * the card's own class hook for the modal-scoped styles.
	 */
	public function test_the_dialog_keeps_its_open_behaviour_and_styling_hook(): void {
		$footer = $this->footer();

		$this->assertStringContainsString( 'x-data="quoteModal()"', $footer, 'the dialog still opens through the quoteModal component' );
		$this->assertStringContainsString( 'id="open-quote"', $footer, 'the #open-quote anchor still exists for every CTA' );
		$this->assertStringContainsString( 'x-on:open-quote.window', $footer, 'the dialog still listens for the open-quote event' );
		$this->assertStringContainsString( 'class="md-quote-modal__card"', $footer, 'the card keeps the class the modal styles target' );
		$this->assertStringContainsString( 'x-trap.noscroll="isOpen"', $footer, 'the dialog still traps focus while open' );
	}

	/** The gallery CTA keeps its direct navigation while quote actions identify their source. */
	public function test_family_navigation_and_quote_actions_have_distinct_targets(): void {
		$expanded = $this->markup( 'family-expanded-metal.html' );
		if ( 1 !== preg_match( '~(<a\b[^>]+>)\s*View Applications~s', $expanded, $gallery ) ) {
			$this->fail( 'Expanded metal is missing its View Applications link.' );
		}
		$this->assertStringContainsString( 'href="/project-gallery/"', $gallery[1] );
		$this->assertStringNotContainsString( 'data-quote-source', $gallery[1] );

		$custom = $this->markup( 'custom-screens.html' );
		if ( 1 !== preg_match( '~(<a\b[^>]+>)\s*Request Project Quote~s', $custom, $hero ) ) {
			$this->fail( 'Custom screens is missing its Request Project Quote link.' );
		}
		$this->assertStringContainsString( 'href="#open-quote"', $hero[1] );

		foreach ( array( 'family-perforated-panels.html', 'manufacturing.html' ) as $file ) {
			preg_match_all( '~<a\b[^>]*href="#open-quote"[^>]*>~s', $this->markup( $file ), $quotes );
			$this->assertNotEmpty( $quotes[0] );
			foreach ( $quotes[0] as $quote ) {
				$this->assertMatchesRegularExpression( '/\bdata-quote-source="[^"]+"/', $quote, $file );
			}
		}
	}

	/** WhatsApp receives the contact reference inside the message text. */
	public function test_factory_contact_links_include_the_reference_in_the_whatsapp_message(): void {
		foreach ( array( 'about', 'manufacturing' ) as $page ) {
			preg_match_all( '~href="(https://wa\.me/8613068660419\?[^"]+)"~', $this->markup( $page . '.html' ), $links );
			$messages = array_map( 'rawurldecode', $links[1] );
			$this->assertStringContainsString( "\nRef: " . $page . '/contact/whatsapp', implode( "\n", $messages ) );
			$this->assertStringNotContainsString( '&source_page=', implode( "\n", $links[1] ) );
		}
	}

	/** Runs the public page script for each supported locale. */
	public function test_navigation_carries_its_pattern_and_whatsapp_greets_in_the_page_language(): void {
		$plugin  = dirname( __DIR__, 4 );
		$command = array( 'node', $plugin . '/tests/js/quote-navigation.cjs', $plugin . '/assets/js/md-chrome.js' );
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_open -- Node runs the page script in its DOM fixture.
		$process = proc_open( $command, array( 2 => array( 'pipe', 'w' ) ), $pipes );
		$this->assertIsResource( $process );
		$stderr = stream_get_contents( $pipes[2] );
		fclose( $pipes[2] );
		$this->assertSame( 0, proc_close( $process ), (string) $stderr );
	}

	/**
	 * Every primary quote CTA on the PDP resolves to this one dialog, while
	 * secondary contact-form links target clean `/inquiry/` URLs with
	 * `data-source-*` attributes.
	 */
	public function test_the_pdp_quote_ctas_target_the_dialog(): void {
		$pdp = $this->markup( 'pdp.html' );

		$this->assertGreaterThanOrEqual(
			1,
			substr_count( $pdp, 'href="#open-quote"' ),
			'the PDP opens the quote dialog rather than linking away'
		);

		preg_match_all( '/<a\b[^>]*>/is', $pdp, $matches );
		$primary_quote_ctas = 0;
		$secondary_links    = 0;

		foreach ( $matches[0] as $tag ) {
			$href = '';
			if ( 1 === preg_match( '/\bhref\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/i', $tag, $hm ) ) {
				$href = '' !== $hm[1] ? $hm[1] : ( $hm[2] ?? '' );
			}

			$is_primary_cta = 1 === preg_match( '/\bclass\s*=\s*(?:"[^"]*\bpdp-btn-primary\b[^"]*"|\'[^\']*\bpdp-btn-primary\b[^\']*\')/i', $tag )
				|| 1 === preg_match( '/\bdata-quote-source\s*=/i', $tag );

			if ( $is_primary_cta ) {
				++$primary_quote_ctas;
				$this->assertSame(
					'#open-quote',
					$href,
					'every PDP primary or data-quote-source CTA must target #open-quote rather than /inquiry/: ' . $tag
				);
				continue;
			}

			if ( str_starts_with( $href, '/inquiry/' ) ) {
				++$secondary_links;
				$this->assertSame(
					'/inquiry/',
					$href,
					'secondary PDP contact-form links must target clean /inquiry/ without query parameters: ' . $tag
				);
				$this->assertMatchesRegularExpression(
					'/\bdata-source-page="pattern-pdp"/',
					$tag,
					'secondary PDP inquiry links must carry data-source-page: ' . $tag
				);
				$this->assertMatchesRegularExpression(
					'/\bdata-source-module="(?:hero|faq)"/',
					$tag,
					'secondary PDP inquiry links must carry data-source-module: ' . $tag
				);
				$this->assertMatchesRegularExpression(
					'/\bdata-source-button="request_quote"/',
					$tag,
					'secondary PDP inquiry links must carry data-source-button: ' . $tag
				);
			}
		}

		$this->assertGreaterThanOrEqual( 4, $primary_quote_ctas, 'expected PDP primary / data-quote-source CTAs' );
		$this->assertSame( 2, $secondary_links, 'expected two secondary contact-form links on the PDP' );
	}

	/**
	 * Full-repository SEO hygiene guard: no LiveCanvas template or partial may
	 * emit an internal `<a href="/...">` link carrying `?` query parameters.
	 */
	public function test_no_livecanvas_template_or_partial_contains_parameterized_internal_links(): void {
		$base_dir  = dirname( Templates::path( 'pdp' ) );
		$templates = glob( $base_dir . '/*.html' );
		$partials  = glob( $base_dir . '/partials/*.html' );
		$files     = array_merge(
			false === $templates ? array() : $templates,
			false === $partials ? array() : $partials
		);
		sort( $files, SORT_STRING );

		$this->assertGreaterThanOrEqual( 40, count( $files ), 'expected all LiveCanvas templates and partials to be scanned' );

		$violations = array();
		foreach ( $files as $file ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a repository file in a test.
			$source = (string) file_get_contents( $file );
			$html   = (string) preg_replace( '/<!--.*?-->/s', '', $source );
			$rel    = ltrim( str_replace( $base_dir, '', $file ), '/' );

			preg_match_all( '/<a\b[^>]*>/is', $html, $matches );
			foreach ( $matches[0] as $tag ) {
				if ( 1 !== preg_match( '/\bhref\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/i', $tag, $hm ) ) {
					continue;
				}
				$href = '' !== $hm[1] ? $hm[1] : ( $hm[2] ?? '' );
				if ( str_starts_with( $href, '/' ) && ! str_starts_with( $href, '//' ) && str_contains( $href, '?' ) ) {
					$violations[] = $rel . ' -> ' . $href;
				}
			}
		}

		$this->assertSame(
			array(),
			$violations,
			'LiveCanvas templates and partials must not contain internal links with ? query parameters'
		);
	}
}
