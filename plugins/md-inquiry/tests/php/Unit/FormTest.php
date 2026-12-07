<?php
/**
 * Tests for the inquiry form's output.
 *
 * @package MetalDivider\Inquiry
 */

declare( strict_types = 1 );

namespace MetalDivider\Inquiry\Tests\Unit;

use MetalDivider\Inquiry\Form;
use MetalDivider\Inquiry\FormState;
use MetalDivider\Inquiry\Pattern;
use MetalDivider\Inquiry\Tests\TestCase;
use WP_Mock;

/**
 * The form as the templates receive it: the pattern row, the fields with
 * their limits, the stateless anti-spam plumbing (48h HMAC stamp, dwell-time
 * proof input, dual honeypots), always-open submit button, and zero inline
 * styles or third-party Turnstile dependencies.
 *
 * @covers \MetalDivider\Inquiry\Form
 */
final class FormTest extends TestCase {

	/**
	 * Script registrations captured while a test calls register_assets().
	 *
	 * @var array<int, array{0: string, 1: string, 2: mixed, 3: mixed}>
	 */
	private array $registered_scripts = array();

	/**
	 * The product title get_the_title() answers for the resolved product.
	 *
	 * A test that reproduces a production title (the pattern name plus the
	 * page's SEO suffix after a pipe) sets this before rendering.
	 *
	 * @var string
	 */
	private string $product_title = 'Apiary';

	/**
	 * The SKU get_post_meta() answers for `_sku`.
	 *
	 * @var string
	 */
	private string $product_sku = 'APIARY';

	/**
	 * Sets the shared mocks up: escaping and sanitization pass through, the
	 * pattern resolves to Apiary, the assets enqueue quietly.
	 *
	 * @return void
	 */
	public function setUp(): void {
		parent::setUp();
		$this->mock_passthroughs();

		$product            = new \stdClass();
		$product->ID        = 42;
		$product->post_type = 'product';
		WP_Mock::userFunction( 'get_posts' )->andReturn( array( $product ) );
		WP_Mock::userFunction( 'get_the_title' )->andReturnUsing(
			function (): string {
				return $this->product_title;
			}
		);
		WP_Mock::userFunction( 'get_post_meta' )->andReturnUsing(
			function ( int $id, string $key ): string {
				unset( $id );
				return '_sku' === $key ? $this->product_sku : '';
			}
		);
		WP_Mock::userFunction( 'get_permalink' )->andReturn( 'https://metal-divider.com/pattern/apiary' );
		WP_Mock::userFunction( 'get_the_post_thumbnail_url' )->andReturn( '' );
		WP_Mock::userFunction( 'get_post_field' )->andReturn( 'apiary-architectural-metal-screen-pattern' );
		WP_Mock::userFunction( 'get_post' )->andReturn( null );
		WP_Mock::userFunction( 'wp_salt' )->with( 'auth' )->andReturn( 'form-test-auth-salt' );
		$this->registered_scripts = array();
		$scripts                  = &$this->registered_scripts;
		WP_Mock::userFunction( 'wp_register_script' )->andReturnUsing(
			static function ( string $handle, string $src, $deps = array(), $version = false ) use ( &$scripts ): void {
				$scripts[] = array( $handle, $src, $deps, $version );
			}
		);
		WP_Mock::userFunction( 'wp_enqueue_script' )->andReturn( null );
		WP_Mock::userFunction( 'plugin_dir_url' )->andReturn( 'https://metal-divider.com/wp-content/plugins/md-inquiry/' );
		WP_Mock::userFunction( 'get_locale' )->andReturn( 'en_US' );
	}

	/**
	 * The form with a pattern: the context row, the repopulatable fields with
	 * their limits, the stateless anti-spam inputs (stamp, dwell, dual honeypot),
	 * open submit button, WhatsApp alternate — and zero Turnstile or inline style.
	 */
	public function test_the_form_assembles_the_patterned_shape(): void {
		$html = $this->render( 'apiary-architectural-metal-screen-pattern', array() );

		$this->assertStringContainsString( 'class="md-inquiry-app" data-md-inquiry="', $html, 'the behavior file reads its configuration from the data attribute — the CSP allows no inline script' );
		$this->assertStringContainsString( 'class="md-inquiry-pattern__name"', $html );
		$this->assertStringContainsString( '>Apiary<', $html );
		$this->assertStringContainsString( 'class="md-inquiry-pattern__code"', $html );
		$this->assertStringContainsString( '>APIARY<', $html );
		$this->assertStringContainsString( 'This pattern is attached to your inquiry.', $html );
		$this->assertDoesNotMatchRegularExpression( '/<form[^>]*\saction=/i', $html, 'no action attribute: the form posts to the page it sits on, the CSP\'s form-action honored' );
		$this->assertStringContainsString( '<form class="md-inquiry-form" method="post" toolname="request_custom_screen_quote"', $html );

		// Anonymous wp_nonce_field is gone; stateless stamp + dwell inputs replace it.
		$this->assertStringNotContainsString( 'md_inquiry_nonce', $html, 'anonymous WP nonce must not appear in cached form HTML' );
		$this->assertMatchesRegularExpression(
			'/<input type="hidden" name="md_inquiry_stamp" id="md-inquiry-stamp(-\d+)?" value="\d+\.[0-9a-f]{64}">/',
			$html,
			'the form ships a 48h sliding HMAC stamp with a unique id'
		);
		$this->assertMatchesRegularExpression(
			'/<input type="hidden" name="md_inquiry_dwell" id="md-inquiry-dwell(-\d+)?" value="">/',
			$html,
			'the form ships an initially empty dwell-time hidden input with a unique id'
		);

		$this->assertStringContainsString( 'name="md_inquiry_pattern_slug" value="apiary-architectural-metal-screen-pattern"', $html );
		$this->assertStringContainsString( 'name="md_inquiry_quote_intent" value=""', $html );
		$this->assertStringContainsString( 'id="md-inquiry-source-page" name="md_inquiry_source_page" value="pattern-pdp"', $html );
		$this->assertStringContainsString( 'id="md-inquiry-source-module" name="md_inquiry_source_module" value="pattern-actions"', $html );
		$this->assertStringContainsString( 'id="md-inquiry-source-button" name="md_inquiry_source_button" value="request_quote"', $html );
		$this->assertStringContainsString( 'name="md_inquiry_name"', $html );
		$this->assertStringContainsString( 'maxlength="120"', $html );
		$this->assertStringContainsString( 'name="md_inquiry_phone"', $html );
		foreach ( array( 'name', 'email' ) as $identity ) {
			$this->assertMatchesRegularExpression(
				'~<p class="md-inquiry-field md-inquiry-field--' . $identity . '">(?:(?!</p>).)*<input[^>]+name="md_inquiry_' . $identity . '"~s',
				$html,
				'The identity field is a half-row in the desktop form.'
			);
		}
		$this->assertStringContainsString( 'class="md-inquiry-field md-inquiry-field--phone"', $html, 'the phone row carries its full-row hook' );
		$this->assertStringContainsString( 'Phone / WhatsApp (optional)', $html );
		$this->assertStringContainsString( 'placeholder="+86 130 0000 0000"', $html, 'phone placeholder uses the unified international +86 format' );
		$this->assertStringNotContainsString( '+852', $html, 'legacy +852 placeholder must not appear' );
		$this->assertStringContainsString( 'maxlength="40"', $html, 'phone is capped at PHONE_MAX, not NAME_MAX' );
		$this->assertStringContainsString( '<details class="md-inquiry-optional">', $html );
		$this->assertStringContainsString( 'Project details (company, country, scope, quantity — optional)', $html );
		$this->assertStringContainsString( 'name="md_inquiry_confirm"', $html );
		$this->assertStringContainsString( 'I confirm this inquiry is for an architectural or commercial project.', $html );
		$this->assertStringContainsString( '<div class="md-inquiry-notice" role="alert" aria-live="polite"></div>', $html );
		$this->assertStringContainsString( 'id="md-inquiry-message-hint"', $html );
		$this->assertStringContainsString( 'aria-describedby="md-inquiry-message-hint"', $html );
		$this->assertStringContainsString(
			'placeholder="Dimensions, panel count, indoor or outdoor application, finish preference..."',
			$html,
			'the message field asks for the brief it wants'
		);
		$this->assertStringNotContainsString( 'data-md-inquiry-failed', $html, 'a fresh GET is not a failed submission' );
		$this->assertStringContainsString( '%0A', $html, 'the WhatsApp href keeps the encoded line break' );

		// Dual honeypot traps inside .md-inquiry-honeypot.
		$this->assertMatchesRegularExpression(
			'/<input[^>]*id="md-inquiry-website(-\d+)?"[^>]*name="website"[^>]*autocomplete="off"[^>]*tabindex="-1"/',
			$html,
			'primary honeypot website carries unique id, autocomplete=off and tabindex=-1'
		);
		$this->assertMatchesRegularExpression(
			'/<input[^>]*id="md-inquiry-hp-fax(-\d+)?"[^>]*name="md_hp_fax"[^>]*autocomplete="off"[^>]*tabindex="-1"/',
			$html,
			'secondary honeypot md_hp_fax carries unique id, autocomplete=off and tabindex=-1'
		);

		// Submit button starts enabled and Turnstile markup/config are completely absent.
		$this->assertStringContainsString( '<button type="submit" class="md-inquiry-submit">', $html );
		$this->assertDoesNotMatchRegularExpression( '/class="md-inquiry-submit"[^>]*\sdisabled/', $html, 'submit button must never start disabled' );
		$this->assertStringNotContainsString( 'md-inquiry-turnstile', $html );
		$this->assertStringNotContainsString( 'cf-turnstile', $html );
		$this->assertStringNotContainsString( 'challenges.cloudflare.com', $html );
		$this->assertStringNotContainsString( '"turnstile"', $html );
		$this->assertStringNotContainsString( 'turnstileExpired', $html );
		$this->assertStringNotContainsString( 'turnstileError', $html );

		$this->assertStringContainsString( 'class="md-inquiry-fields"', $html, 'fields scroll independently of the sticky actions' );
		$this->assertStringContainsString( 'class="md-inquiry-whatsapp" href="https://wa.me/8613068660419?text=', $html );
		$this->assertStringContainsString( 'rel="noopener nofollow"', $html );
		$this->assertStringContainsString( 'toolname="request_custom_screen_quote"', $html );
		$this->assertStringContainsString( 'width="68" height="68" role="presentation"', $html );
		$this->assertStringNotContainsString( '85264731687', $html, 'legacy WhatsApp number must not appear' );
		$this->assertStringNotContainsString( ' style=', $html, 'zero inline styles, always' );
		$this->assertStringNotContainsString( '<script', $html, 'no inline script: the CSP closes that door' );

		$this->assertStringContainsString( 'class="md-inquiry-promise"', $html, 'the form states its response window' );
		$this->assertStringContainsString( 'We reply within 1 business day.', $html );
		$this->assertStringNotContainsString( '24 hours', $html, 'reply window stays aligned to 1 business day' );
		$this->assertStringContainsString( 'Your details are used only to answer this inquiry', $html, 'and says what it does with them' );
		$this->assertStringContainsString( 'Send it in reply to the confirmation email', $html, 'the form says how a drawing reaches us' );
		$this->assertStringNotContainsString( 'type="file"', $html, 'and does not pretend to take one' );
	}

	/**
	 * A production title carries an SEO suffix after a pipe, and the SKU can
	 * be the bare name: `Agave | Architectural Metal Screen Pattern` with
	 * `_sku` = `Agave`. The suffix is the page's title tag, not the pattern,
	 * and the SKU is not a second name: the row, the behavior file's
	 * configuration and the WhatsApp text must each name the pattern once.
	 */
	public function test_a_pipe_suffixed_title_and_a_repeated_sku_are_named_once(): void {
		$this->product_title = 'Agave | Architectural Metal Screen Pattern';
		$this->product_sku   = 'Agave';

		$html = $this->render( 'agave-architectural-metal-screen-pattern', array() );

		$this->assertStringContainsString(
			'<span data-md-inquiry-pattern-title class="md-inquiry-pattern__name">Agave</span>',
			$html,
			'the row names the pattern without the SEO suffix'
		);
		$this->assertMatchesRegularExpression(
			'/<span data-md-inquiry-pattern-code class="md-inquiry-pattern__code" hidden>Agave<\/span>/',
			$html,
			'the SKU repeats the name, so its row is hidden instead of printed twice'
		);
		$this->assertStringContainsString( '"name":"Agave"', $html, 'the behavior file receives the cleaned name' );
		$this->assertStringContainsString( '"code":"Agave"', $html );
		$this->assertStringContainsString( 'Pattern%3A%20Agave%0ARef%3A', $html, 'the WhatsApp CTA names the pattern once' );
		$this->assertStringNotContainsString( 'Architectural Metal Screen Pattern', $html, 'the SEO suffix never reaches the customer' );
		$this->assertStringNotContainsString( '%20%28Agave%29', $html, 'the WhatsApp CTA does not repeat the SKU as a second label' );
	}

	/**
	 * The other side of the same rule: a SKU that says something the name does
	 * not keeps its own row.
	 */
	public function test_a_distinct_sku_keeps_its_visible_row(): void {
		$this->product_title = 'Agave | Architectural Metal Screen Pattern';
		$this->product_sku   = 'AGAVE-304';

		$html = $this->render( 'agave-architectural-metal-screen-pattern', array() );

		$this->assertMatchesRegularExpression(
			'/<span data-md-inquiry-pattern-code class="md-inquiry-pattern__code">AGAVE-304<\/span>/',
			$html,
			'a distinct SKU stays visible on its own row'
		);
		$this->assertStringNotContainsString( 'Architectural Metal Screen Pattern', $html );

		$this->product_title = 'Floral Geo | Architectural Metal Screen Pattern';
		$this->product_sku   = 'FLORAL-GEO';
		$hyphen_html         = $this->render( 'floral-geo-architectural-metal-screen-pattern', array() );
		$this->assertMatchesRegularExpression(
			'/<span data-md-inquiry-pattern-code class="md-inquiry-pattern__code" hidden>FLORAL-GEO<\/span>/',
			$hyphen_html,
			'a hyphenated uppercase SKU that repeats the multi-word pattern name stays hidden'
		);
	}

	/**
	 * Several forms on one page never share an element id.
	 */
	public function test_two_renders_on_one_page_never_share_an_id(): void {
		$this->render( 'apiary-architectural-metal-screen-pattern', array() );
		$first  = $this->render( 'apiary-architectural-metal-screen-pattern', array() );
		$second = $this->render( 'apiary-architectural-metal-screen-pattern', array() );

		preg_match_all( '/\sid="([^"]+)"/', $first, $a );
		preg_match_all( '/\sid="([^"]+)"/', $second, $b );

		$this->assertNotEmpty( $a[1], 'the form prints ids' );
		$this->assertNotEmpty( $b[1], 'and so does the next one' );
		$this->assertSame(
			array(),
			array_values( array_intersect( $a[1], $b[1] ) ),
			'two renders on one page never repeat an id'
		);
	}

	/**
	 * Only the first-party behavior script is registered (versioned by MD5),
	 * with zero Turnstile scripts, zero Turnstile hooks, and zero Turnstile or
	 * innerHTML references inside `assets/inquiry.js`.
	 */
	public function test_only_behavior_script_is_registered_and_turnstile_is_absent(): void {
		$form = new Form( new Pattern(), new FormState() );
		$form->register_assets();

		$this->assertCount( 1, $this->registered_scripts, 'only the first-party behavior script may be registered' );
		$this->assertSame( Form::SCRIPT, $this->registered_scripts[0][0] );
		$expected = \MetalDivider\Inquiry\Plugin::VERSION . '.' . substr( (string) md5_file( dirname( __DIR__, 3 ) . '/assets/inquiry.js' ), 0, 10 );
		$this->assertSame( $expected, (string) $this->registered_scripts[0][3], 'the behavior URL changes whenever its bytes change' );

		$js = (string) file_get_contents( dirname( __DIR__, 3 ) . '/assets/inquiry.js' );
		$this->assertStringNotContainsString( 'turnstile', strtolower( $js ), 'inquiry.js must contain zero Turnstile code' );
		$this->assertStringNotContainsString( 'challenges.cloudflare.com', $js );
		$this->assertStringNotContainsString( 'mdInquiryTurnstileReady', $js );
		$this->assertStringNotContainsString( 'innerHTML', $js, 'DOM updates must never use innerHTML' );
		$this->assertStringNotContainsString( 'insertAdjacentHTML', $js, 'DOM updates must never use insertAdjacentHTML' );
		$this->assertStringContainsString( 'md_inquiry_dwell', $js );
	}

	/**
	 * A failed submission re-renders with its values and its notice: the
	 * customer's typed words survive the retry.
	 */
	public function test_a_failed_submission_repopulates_and_notifies(): void {
		$state = new FormState();
		$state->fail(
			array(
				'name'          => 'Jane Chan',
				'email'         => 'jane@studio.com',
				'message'       => '40 panels',
				'pattern_slug'  => 'apiary-architectural-metal-screen-pattern',
				'source_page'   => 'pattern-pdp',
				'source_module' => 'hero',
				'source_button' => 'request_quote',
			),
			array( 'email' => 'Please enter a valid email address.' ),
			'validation'
		);
		$html = $this->render( '', array(), $state );

		$this->assertStringContainsString( 'name="md_inquiry_pattern_slug" value="apiary-architectural-metal-screen-pattern"', $html );
		$this->assertStringContainsString( 'name="md_inquiry_source_module" value="hero"', $html );
		$this->assertStringContainsString( 'class="md-inquiry-notice md-inquiry-notice--error" role="alert"', $html );
		$this->assertStringContainsString( 'Please complete the highlighted fields.', $html );
		$this->assertStringContainsString( 'data-md-inquiry-failed="1"', $html, 'the failed app is marked for the behavior file' );
		$this->assertStringContainsString( 'value="Jane Chan"', $html );
		$this->assertStringContainsString( 'md-inquiry-field--invalid', $html );
		$this->assertStringContainsString( 'Please enter a valid email address.', $html );
	}

	/**
	 * The explicit pattern attribute decides the context — the template face's
	 * way of placing the form with a named pattern.
	 */
	public function test_the_pattern_attribute_decides_the_context(): void {
		$html = $this->render( 'apiary', array() );

		$this->assertStringContainsString( 'class="md-inquiry-pattern__name"', $html );
		$this->assertStringContainsString( '>Apiary<', $html );
		$this->assertStringContainsString( 'name="md_inquiry_pattern_slug" value="apiary"', $html );
		$this->assertStringContainsString( '"module":"pattern-actions"', $html, 'the config JSON carries the source for the behavior file' );
	}

	/**
	 * Without a pattern the form must not claim one is attached, carries a
	 * hidden dynamic pattern slot for modal re-aiming, and the inquiry page's
	 * source triple is the contact hub, not a pattern action.
	 */
	public function test_a_form_without_a_pattern_does_not_claim_one(): void {
		$html = ( new Form( new Pattern(), new FormState() ) )->render( '', 'inquiry', 'contact-hub', 'send-inquiry' );

		$this->assertStringNotContainsString( 'this pattern', $html );
		$this->assertStringContainsString( 'class="md-inquiry-pattern" data-md-inquiry-pattern-slot hidden', $html );
		$this->assertMatchesRegularExpression( '/<span\b[^>]*data-md-inquiry-pattern-code[^>]* hidden><\/span>/', $html );
		$this->assertStringContainsString( 'data-md-inquiry-pattern-input name="md_inquiry_pattern_slug" value=""', $html );
		$this->assertStringContainsString( 'pre-filled with your details.', $html );
		$this->assertStringContainsString( 'value="inquiry"', $html );
		$this->assertStringContainsString( 'value="contact-hub"', $html );
		$this->assertStringContainsString( 'value="send-inquiry"', $html );
		$this->assertStringContainsString( 'inquiry%2Fcontact-hub%2Fwhatsapp', $html );
	}

	/**
	 * Executes `assets/inquiry.js` in Node.js to verify:
	 * - submit stays open (never locked by Turnstile)
	 * - `md_inquiry_dwell` writes `<ms>:0` on uninteracted submit
	 * - `focusin`, `input`, `change`, `keydown`, `pointerdown` each mark
	 *   interaction and write `<ms>:1`
	 * - `submit` refreshes `md_inquiry_dwell` right before allowing submission
	 * - modal `open-quote` updates only the modal form, never an inline form
	 */
	public function test_behavior_script_tracks_dwell_interaction_and_modal_context(): void {
		$js = dirname( __DIR__, 3 ) . '/assets/inquiry.js';
		$this->assertFileExists( $js );

		$descriptors = array(
			0 => array( 'pipe', 'r' ),
			1 => array( 'pipe', 'w' ),
			2 => array( 'pipe', 'w' ),
		);
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_open -- inquiry.js only runs in a browser; node verifies dwell telemetry and submit flow.
		$process = proc_open( array( 'node', '-', $js ), $descriptors, $pipes );
		$this->assertIsResource( $process );

		fwrite( $pipes[0], $this->dwell_and_modal_behavior_program() );
		fclose( $pipes[0] );
		$stdout = stream_get_contents( $pipes[1] );
		$stderr = stream_get_contents( $pipes[2] );
		fclose( $pipes[1] );
		fclose( $pipes[2] );
		$code = proc_close( $process );

		$this->assertSame( 0, $code, $stderr . $stdout );
		$this->assertStringContainsString( 'ok dwell-and-modal', (string) $stdout );
	}

	/**
	 * The dialog names a pattern once, an empty WhatsApp open still greets, and
	 * a failed re-render brings its error into view.
	 */
	public function test_the_dialog_names_a_pattern_once_and_a_failed_form_reveals_itself(): void {
		$js = dirname( __DIR__, 3 ) . '/assets/inquiry.js';
		$this->assertFileExists( $js );

		foreach ( array( 'page', 'modal', 'suffixed', 'handoff' ) as $scenario ) {
			$descriptors = array(
				0 => array( 'pipe', 'r' ),
				1 => array( 'pipe', 'w' ),
				2 => array( 'pipe', 'w' ),
			);
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_open -- inquiry.js only runs in a browser; node is how this test can fail these branches.
			$process = proc_open( array( 'node', '-', $js, $scenario ), $descriptors, $pipes );
			$this->assertIsResource( $process );

			fwrite( $pipes[0], $this->interaction_behavior_program() );
			fclose( $pipes[0] );
			$stdout = stream_get_contents( $pipes[1] );
			$stderr = stream_get_contents( $pipes[2] );
			fclose( $pipes[1] );
			fclose( $pipes[2] );
			$code = proc_close( $process );

			$this->assertSame( 0, $code, $scenario . ': ' . $stderr . $stdout );
			$this->assertStringContainsString( 'ok ' . $scenario, (string) $stdout );
		}
	}

	/**
	 * Two forms on one page must not share any element id, including the
	 * stateless anti-spam inputs (`md-inquiry-stamp`, `md-inquiry-dwell`,
	 * `md-inquiry-website`, `md-inquiry-hp-fax`).
	 */
	public function test_two_forms_on_a_page_do_not_share_an_element_id(): void {
		$first  = $this->render( '', array() );
		$second = $this->render( '', array() );

		$ids = static function ( string $html ): array {
			preg_match_all( '/\bid="([^"]+)"/', $html, $matches );
			return $matches[1];
		};

		$first_ids  = $ids( $first );
		$second_ids = $ids( $second );

		$this->assertNotSame( $first_ids, $second_ids, 'two renders produce different ids' );
		foreach ( array( 'md-inquiry-stamp', 'md-inquiry-dwell', 'md-inquiry-website', 'md-inquiry-hp-fax' ) as $prefix ) {
			$this->assertNotEmpty(
				array_filter( $first_ids, static fn ( string $id ): bool => 0 === strpos( $id, $prefix ) ),
				"first form carries an id prefixed with {$prefix}"
			);
			$this->assertNotEmpty(
				array_filter( $second_ids, static fn ( string $id ): bool => 0 === strpos( $id, $prefix ) ),
				"second form carries an id prefixed with {$prefix}"
			);
		}

		$shared = array_intersect( $first_ids, $second_ids );
		$this->assertSame(
			array(),
			array_values( $shared ),
			'two forms on one page share element ids: ' . implode( ', ', $shared )
		);
	}

	/**
	 * On a WooCommerce product archive (`/patterns/` or `/pattern-category/*`),
	 * `get_post()` still holds the last product from the archive loop when the
	 * footer's `#md-quote-modal` renders.
	 */
	public function test_archive_query_does_not_leak_last_loop_product_into_footer_form(): void {
		$loop_product = new \WP_Post(
			(object) array(
				'ID'        => 99,
				'post_type' => 'product',
				'post_name' => 'canyon-road-architectural-metal-screen-pattern',
			)
		);
		WP_Mock::userFunction( 'get_post' )->andReturn( $loop_product );

		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- test double for the main archive query.
		$GLOBALS['wp_query'] = new class() {
			/**
			 * Whether the main query is for a single post.
			 *
			 * @param string $post_types Optional post type.
			 * @return bool
			 */
			public function is_singular( string $post_types = '' ): bool {
				unset( $post_types );
				return false;
			}

			/**
			 * Whether the main query is a post-type archive.
			 *
			 * @param string $post_types Optional post type.
			 * @return bool
			 */
			public function is_post_type_archive( string $post_types = '' ): bool {
				return 'product' === $post_types;
			}
		};

		try {
			$html = $this->render( '', array() );
		} finally {
			unset( $GLOBALS['wp_query'] );
		}

		$this->assertStringContainsString( 'name="md_inquiry_pattern_slug" value=""', $html );
		$this->assertStringContainsString( 'name="md_inquiry_source_page" value="patterns"', $html );
		$this->assertStringNotContainsString( 'canyon-road-architectural-metal-screen-pattern', $html );
	}

	/**
	 * Non-English forms localize eyebrows, submit/WhatsApp buttons, prefilled
	 * WhatsApp links, and behavior config deterministically via Translations.
	 */
	public function test_non_english_form_localizes_eyebrows_whatsapp_and_quote_intents(): void {
		WP_Mock::onFilter( 'wpml_current_language' )->withAnyArgs()->reply( 'zh-hans' );

		$html = $this->render( '', array() );

		$this->assertStringContainsString( '>已选图案</span>', $html );
		$this->assertStringContainsString( '>发送询盘</button>', $html );
		$this->assertStringContainsString( '>改用 WhatsApp 咨询</a>', $html );
		$this->assertStringNotContainsString( '>Selected pattern</span>', $html );
		$this->assertStringContainsString(
			\rawurlencode( '您好 Metal Divider，我想咨询定制不锈钢金属屏风项目报价。' ),
			$html
		);

		\preg_match( '/data-md-inquiry="(.*?)"><div class="md-inquiry">/', $html, $matches );
		$this->assertNotEmpty( $matches[1] ?? '' );
		$cfg = \json_decode( \html_entity_decode( $matches[1], \ENT_QUOTES ), true );
		$this->assertIsArray( $cfg );
		$this->assertArrayNotHasKey( 'turnstile', $cfg );
		$this->assertSame( '已选图案', $cfg['i18n']['selectedPattern'] ?? '' );
		$this->assertSame( '已选需求', $cfg['i18n']['selectedRequest'] ?? '' );
		$this->assertSame( '您好 Metal Divider，我想咨询 %s 图案的定制报价。', $cfg['i18n']['waPatternQuoteFmt'] ?? '' );
		$this->assertSame( '申领 304 / 316 不锈钢实物表面样板', $cfg['i18n']['intentLabels']['Request Physical SS 304/316 Finish Samples'] ?? '' );
	}

	/**
	 * Renders the form: directly with the given pattern slug, or through the
	 * shortcode when the test says so.
	 *
	 * @param string                $pattern_slug The pattern to attach, or '' for the current post's.
	 * @param array<string, string> $atts         The shortcode attributes, when the path is the shortcode.
	 * @param FormState|null        $state        The form state, or a fresh one.
	 * @return string
	 */
	private function render( string $pattern_slug, array $atts, ?FormState $state = null ): string {
		$state = $state ?? new FormState();
		$form  = new Form( new Pattern(), $state );

		if ( array() !== $atts ) {
			WP_Mock::userFunction( 'shortcode_atts' )->once()->andReturnUsing(
				static function ( array $defaults, array $given ): array {
					return \array_merge( $defaults, $given );
				}
			);
			return $form->render_shortcode( $atts );
		}
		return $form->render( $pattern_slug, '', '', '' );
	}

	/**
	 * The node program verifying dwell-time tracking, interaction event proof,
	 * open submit button, client validation, and modal context isolation.
	 *
	 * @return string
	 */
	private function dwell_and_modal_behavior_program(): string {
		return <<<'DWELL_BEHAVIOR'
'use strict';

var fs = require('fs');
var vm = require('vm');

var jsPath = process.argv[2];
if (!jsPath) {
	console.error('missing inquiry.js path');
	process.exit(2);
}

function fail(message) {
	console.error('FAIL: ' + message);
	process.exit(1);
}

function El(tag, className) {
	this.tag = String(tag || '').toLowerCase();
	this.attrs = {};
	this.children = [];
	this.parentElement = null;
	this.textContent = '';
	this.value = '';
	this.checked = false;
	this.required = false;
	this.id = '';
	this.disabled = false;
	this.href = '';
	this.listeners = {};
	var self = this;
	var classes = [];
	if (className) {
		this.attrs.class = className;
		className.split(/\s+/).forEach(function (c) {
			if (c && classes.indexOf(c) === -1) {
				classes.push(c);
			}
		});
	}
	this.classList = {
		add: function (name) {
			if (classes.indexOf(name) === -1) {
				classes.push(name);
				self.attrs.class = classes.join(' ');
			}
		},
		remove: function (name) {
			var at = classes.indexOf(name);
			if (at !== -1) {
				classes.splice(at, 1);
				self.attrs.class = classes.join(' ');
			}
		},
		contains: function (name) {
			return classes.indexOf(name) !== -1;
		}
	};
}
El.prototype.getAttribute = function (name) {
	return Object.prototype.hasOwnProperty.call(this.attrs, name) ? this.attrs[name] : null;
};
El.prototype.setAttribute = function (name, value) {
	this.attrs[name] = String(value);
	if (name === 'id') {
		this.id = String(value);
	}
	if (name === 'required') {
		this.required = true;
	}
};
El.prototype.removeAttribute = function (name) {
	delete this.attrs[name];
	if (name === 'required') {
		this.required = false;
	}
};
El.prototype.hasAttribute = function (name) {
	return Object.prototype.hasOwnProperty.call(this.attrs, name);
};
El.prototype.addEventListener = function (type, fn) {
	this.listeners[type] = this.listeners[type] || [];
	this.listeners[type].push(fn);
};
El.prototype.emit = function (type, eventObj) {
	var ev = eventObj || { target: this };
	if (!ev.target) {
		ev.target = this;
	}
	(this.listeners[type] || []).slice().forEach(function (fn) {
		fn(ev);
	});
	return ev;
};
El.prototype.appendChild = function (child) {
	child.parentElement = this;
	this.children.push(child);
	return child;
};
El.prototype.remove = function () {
	if (!this.parentElement) {
		return;
	}
	var idx = this.parentElement.children.indexOf(this);
	if (idx !== -1) {
		this.parentElement.children.splice(idx, 1);
	}
	this.parentElement = null;
};
El.prototype.focus = function () {
	global.lastFocused = this;
};
El.prototype.closest = function (selector) {
	var node = this;
	while (node) {
		if (matches(node, selector)) {
			return node;
		}
		node = node.parentElement;
	}
	return null;
};
El.prototype.querySelector = function (selector) {
	var found = this.querySelectorAll(selector);
	return found.length ? found[0] : null;
};
El.prototype.querySelectorAll = function (selector) {
	var out = [];
	walk(this, function (node) {
		if (node !== this && matches(node, selector)) {
			out.push(node);
		}
	}.bind(this));
	return out;
};

function walk(node, fn) {
	fn(node);
	node.children.forEach(function (child) {
		walk(child, fn);
	});
}

function matches(node, selector) {
	if (!node || !node.attrs) {
		return false;
	}
	if (selector.indexOf(',') !== -1) {
		return selector.split(',').some(function (part) {
			return matches(node, part.trim());
		});
	}
	if (selector.charAt(0) === '#') {
		return node.id === selector.slice(1) || node.attrs.id === selector.slice(1);
	}
	if (selector.charAt(0) === '.') {
		var className = node.attrs.class || '';
		return (' ' + className + ' ').indexOf(' ' + selector.slice(1) + ' ') !== -1;
	}
	var nameMatch = selector.match(/^\[name="([^"]+)"\]$/);
	if (nameMatch) {
		return node.attrs.name === nameMatch[1];
	}
	var idPrefix = selector.match(/^\[id\^="([^"]+)"\]$/);
	if (idPrefix) {
		return typeof node.attrs.id === 'string' && node.attrs.id.indexOf(idPrefix[1]) === 0;
	}
	var bareAttr = selector.match(/^\[([a-z0-9_-]+)\]$/i);
	if (bareAttr) {
		return Object.prototype.hasOwnProperty.call(node.attrs, bareAttr[1]);
	}
	return false;
}

function buildApp() {
	var appEl = new El('div', 'md-inquiry-app');
	appEl.setAttribute('data-md-inquiry', JSON.stringify({
		waNumber: '8613068660419',
		i18n: {}
	}));
	var form = new El('form', 'md-inquiry-form');

	var dwell = new El('input');
	dwell.setAttribute('name', 'md_inquiry_dwell');
	dwell.value = '';
	form.appendChild(dwell);

	var patternInput = new El('input');
	patternInput.setAttribute('name', 'md_inquiry_pattern_slug');
	patternInput.setAttribute('data-md-inquiry-pattern-input', '');
	form.appendChild(patternInput);

	var intentInput = new El('input');
	intentInput.setAttribute('name', 'md_inquiry_quote_intent');
	form.appendChild(intentInput);

	var patternSlot = new El('div', 'md-inquiry-pattern');
	patternSlot.setAttribute('data-md-inquiry-pattern-slot', '');
	patternSlot.setAttribute('hidden', '');
	var patternThumb = new El('img', 'md-inquiry-pattern__thumb');
	patternThumb.setAttribute('data-md-inquiry-pattern-thumb', '');
	patternThumb.setAttribute('hidden', '');
	var patternEyebrow = new El('span', 'md-inquiry-pattern__eyebrow');
	patternEyebrow.setAttribute('data-md-inquiry-pattern-eyebrow', '');
	var patternTitle = new El('strong', 'md-inquiry-pattern__title');
	patternTitle.setAttribute('data-md-inquiry-pattern-title', '');
	patternSlot.appendChild(patternThumb);
	patternSlot.appendChild(patternEyebrow);
	patternSlot.appendChild(patternTitle);
	form.appendChild(patternSlot);

	var notice = new El('div', 'md-inquiry-notice');
	form.appendChild(notice);

	var nameWrap = new El('p', 'md-inquiry-field');
	var nameInput = new El('input', 'md-inquiry-field__input');
	nameInput.setAttribute('id', 'md-inquiry-name');
	nameInput.setAttribute('name', 'md_inquiry_name');
	nameWrap.appendChild(nameInput);
	form.appendChild(nameWrap);

	var emailWrap = new El('p', 'md-inquiry-field');
	var emailInput = new El('input', 'md-inquiry-field__input');
	emailInput.setAttribute('id', 'md-inquiry-email');
	emailInput.setAttribute('name', 'md_inquiry_email');
	emailWrap.appendChild(emailInput);
	form.appendChild(emailWrap);

	var msgWrap = new El('p', 'md-inquiry-field');
	var msgInput = new El('textarea', 'md-inquiry-field__input');
	msgInput.setAttribute('id', 'md-inquiry-message');
	msgInput.setAttribute('name', 'md_inquiry_message');
	msgInput.setAttribute('required', 'required');
	msgWrap.appendChild(msgInput);
	form.appendChild(msgWrap);

	var submit = new El('button', 'md-inquiry-submit');
	form.appendChild(submit);

	var waLink = new El('a', 'md-inquiry-whatsapp');
	form.appendChild(waLink);

	appEl.appendChild(form);
	return {
		app: appEl,
		form: form,
		dwell: dwell,
		nameInput: nameInput,
		emailInput: emailInput,
		msgInput: msgInput,
		submit: submit,
		waLink: waLink,
		patternInput: patternInput,
		intentInput: intentInput,
		patternSlot: patternSlot,
		patternThumb: patternThumb,
		patternEyebrow: patternEyebrow,
		patternTitle: patternTitle
	};
}

var fakeNow = 1000000;
var RealDate = Date;
function FakeDate() {}
FakeDate.now = function () {
	return fakeNow;
};

var root = new El('html');
var body = new El('body');
root.appendChild(body);

var inlineForm = buildApp();
body.appendChild(inlineForm.app);

var modal = new El('div');
modal.setAttribute('id', 'md-quote-modal');
var modalForm = buildApp();
modal.appendChild(modalForm.app);
body.appendChild(modal);

var windowListeners = {};
global.window = global;
global.Date = FakeDate;
global.addEventListener = function (type, fn) {
	windowListeners[type] = windowListeners[type] || [];
	windowListeners[type].push(fn);
};
global.document = {
	documentElement: root,
	querySelectorAll: function (selector) {
		return root.querySelectorAll(selector);
	},
	createElement: function (tag) {
		return new El(tag);
	}
};

vm.runInThisContext(fs.readFileSync(jsPath, 'utf8'), { filename: jsPath });
global.Date = RealDate;

if (typeof global.mdInquiryTurnstileReady !== 'undefined') {
	fail('mdInquiryTurnstileReady should not be defined');
}
if (inlineForm.submit.disabled !== false || modalForm.submit.disabled !== false) {
	fail('submit buttons must remain open without Turnstile');
}

// 1. Uninteracted submit writes elapsed:0 right before submit passes.
global.Date = FakeDate;
inlineForm.nameInput.value = 'Jane Chan';
inlineForm.emailInput.value = 'jane@studio.com';
inlineForm.msgInput.value = 'Need 30 panels.';
fakeNow += 1800;
var prevented = false;
inlineForm.form.emit('submit', {
	target: inlineForm.form,
	preventDefault: function () {
		prevented = true;
	}
});
if (prevented) {
	fail('valid form submit was unexpectedly prevented');
}
if (inlineForm.dwell.value !== '1800:0') {
	fail('uninteracted submit should write 1800:0, got: ' + inlineForm.dwell.value);
}

// 2. All five interaction events mark interacted=true and write <elapsed>:1.
['focusin', 'input', 'change', 'keydown', 'pointerdown'].forEach(function (evType, idx) {
	fakeNow += 200;
	inlineForm.form.emit(evType, { target: inlineForm.nameInput });
	var expected = String(1800 + (idx + 1) * 200) + ':1';
	if (inlineForm.dwell.value !== expected) {
		fail(evType + ' should write ' + expected + ', got: ' + inlineForm.dwell.value);
	}
});

// 3. Submit after interaction refreshes dwell to final elapsed:1.
fakeNow += 700;
prevented = false;
inlineForm.form.emit('submit', {
	target: inlineForm.form,
	preventDefault: function () {
		prevented = true;
	}
});
if (prevented) {
	fail('valid interacted submit was unexpectedly prevented');
}
if (inlineForm.dwell.value !== '3500:1') {
	fail('interacted submit should refresh dwell to 3500:1, got: ' + inlineForm.dwell.value);
}

// 4. Invalid submit blocks submission and focuses the missing control.
modalForm.nameInput.value = '';
modalForm.emailInput.value = 'bad-email';
modalForm.msgInput.value = '';
var modalPrevented = false;
modalForm.form.emit('submit', {
	target: modalForm.form,
	preventDefault: function () {
		modalPrevented = true;
	}
});
if (!modalPrevented || global.lastFocused !== modalForm.nameInput) {
	fail('invalid submit should call preventDefault and focus first invalid control');
}

// 5. Modal open-quote context switching stays isolated from inline form.
if (!windowListeners['open-quote'] || !windowListeners['open-quote'].length) {
	fail('inquiry.js did not register an open-quote listener on window');
}
windowListeners['open-quote'].forEach(function (fn) {
	fn({
		detail: {
			patternCode: 'APIARY',
			patternSlug: 'apiary',
			patternName: 'Apiary',
			patternThumb: 'https://metal-divider.com/apiary.webp',
			intentLabel: 'Selected pattern'
		}
	});
});
if (modalForm.patternInput.value !== 'apiary') {
	fail('open-quote did not update the modal pattern slug input');
}
if (inlineForm.patternInput.value !== '') {
	fail('open-quote mutated the non-modal inline form');
}
if (modalForm.patternSlot.hasAttribute('hidden') || modalForm.patternTitle.textContent !== 'Apiary') {
	fail('open-quote did not reveal and populate the modal pattern slot');
}
if (!modalForm.waLink.href || modalForm.waLink.href.indexOf('https://wa.me/8613068660419?text=') !== 0 || modalForm.waLink.href.indexOf('Apiary') === -1) {
	fail('open-quote did not update the modal WhatsApp link href, got: ' + modalForm.waLink.href);
}

windowListeners['open-quote'].forEach(function (fn) {
	fn({
		detail: {
			patternCode: '',
			patternSlug: '',
			patternName: '',
			patternThumb: '',
			quoteIntent: 'Custom size & finish quote'
		}
	});
});
if (modalForm.intentInput.value !== 'Custom size & finish quote' || modalForm.patternEyebrow.textContent !== 'Selected request') {
	fail('open-quote with intent only did not update modal intent and eyebrow');
}

global.Date = RealDate;
console.log('ok dwell-and-modal');
DWELL_BEHAVIOR;
	}

	/**
	 * The node program behind the interaction test: a minimal DOM, the
	 * scenarios, and assertions that fail on the old behavior.
	 *
	 * @return string
	 */
	private function interaction_behavior_program(): string {
		return <<<'INTERACTION_BEHAVIOR'
'use strict';

var fs = require('fs');
var vm = require('vm');

var jsPath = process.argv[2];
var scenario = process.argv[3] || 'page';
if (!jsPath) {
	console.error('missing inquiry.js path');
	process.exit(2);
}

function fail(message) {
	console.error('FAIL: ' + message);
	process.exit(1);
}

function El(tag, className) {
	this.tag = tag;
	this.attrs = {};
	this.children = [];
	this.parentElement = null;
	this.textContent = '';
	this.value = '';
	this.required = false;
	this.id = '';
	this.disabled = false;
	this.href = '';
	var classes = [];
	this.classList = {
		add: function (name) {
			if (classes.indexOf(name) === -1) {
				classes.push(name);
			}
		},
		remove: function (name) {
			var at = classes.indexOf(name);
			if (at !== -1) {
				classes.splice(at, 1);
			}
		},
		contains: function (name) {
			return classes.indexOf(name) !== -1;
		}
	};
	if (className) {
		this.attrs.class = className;
	}
}
El.prototype.getAttribute = function (name) {
	return Object.prototype.hasOwnProperty.call(this.attrs, name) ? this.attrs[name] : null;
};
El.prototype.setAttribute = function (name, value) {
	this.attrs[name] = String(value);
	if (name === 'id') {
		this.id = String(value);
	}
};
El.prototype.removeAttribute = function (name) {
	delete this.attrs[name];
};
El.prototype.hasAttribute = function (name) {
	return Object.prototype.hasOwnProperty.call(this.attrs, name);
};
El.prototype.addEventListener = function () {};
El.prototype.appendChild = function (child) {
	child.parentElement = this;
	this.children.push(child);
	return child;
};
El.prototype.focus = function () {
	global.focused = this;
};
El.prototype.scrollIntoView = function () {
	global.scrolled = this;
};
El.prototype.closest = function (selector) {
	var node = this;
	while (node) {
		if (matches(node, selector)) {
			return node;
		}
		node = node.parentElement;
	}
	return null;
};
El.prototype.querySelector = function (selector) {
	var found = this.querySelectorAll(selector);
	return found.length ? found[0] : null;
};
El.prototype.querySelectorAll = function (selector) {
	var out = [];
	walk(this, function (node) {
		if (node !== this && matches(node, selector)) {
			out.push(node);
		}
	}.bind(this));
	return out;
};

function walk(node, fn) {
	fn(node);
	node.children.forEach(function (child) {
		walk(child, fn);
	});
}

function matches(node, selector) {
	if (!node || !node.attrs) {
		return false;
	}
	if (selector.indexOf(',') !== -1) {
		return selector.split(',').some(function (part) {
			return matches(node, part.trim());
		});
	}
	if (selector.charAt(0) === '#') {
		return node.id === selector.slice(1) || node.attrs.id === selector.slice(1);
	}
	if (selector.charAt(0) === '.') {
		var className = node.attrs.class || '';
		return (' ' + className + ' ').indexOf(' ' + selector.slice(1) + ' ') !== -1;
	}
	var nameMatch = selector.match(/^\[name="([^"]+)"\]$/);
	if (nameMatch) {
		return node.attrs.name === nameMatch[1];
	}
	var idPrefix = selector.match(/^\[id\^="([^"]+)"\]$/);
	if (idPrefix) {
		return typeof node.attrs.id === 'string' && node.attrs.id.indexOf(idPrefix[1]) === 0;
	}
	var valued = selector.match(/^\[([a-z0-9_-]+)="([^"]*)"\]$/i);
	if (valued) {
		return node.getAttribute(valued[1]) === valued[2];
	}
	var bareAttr = selector.match(/^\[([a-z0-9_-]+)\]$/i);
	if (bareAttr) {
		return Object.prototype.hasOwnProperty.call(node.attrs, bareAttr[1]);
	}
	return false;
}

function buildForm(opts) {
	var app = new El('div', 'md-inquiry-app');
	var config = {
		waNumber: '8613068660419',
		i18n: {}
	};
	if (opts.cfgPattern) {
		config.pattern = opts.cfgPattern;
	}
	app.setAttribute('data-md-inquiry', JSON.stringify(config));
	if (opts.failed) {
		app.setAttribute('data-md-inquiry-failed', '1');
	}

	var form = new El('form', 'md-inquiry-form');

	var dwellInput = new El('input');
	dwellInput.setAttribute('name', 'md_inquiry_dwell');
	form.appendChild(dwellInput);

	var patternInput = new El('input');
	patternInput.setAttribute('name', 'md_inquiry_pattern_slug');
	patternInput.setAttribute('data-md-inquiry-pattern-input', '');
	form.appendChild(patternInput);

	var intent = new El('input');
	intent.setAttribute('name', 'md_inquiry_quote_intent');
	form.appendChild(intent);

	var slot = new El('div', 'md-inquiry-pattern');
	slot.setAttribute('data-md-inquiry-pattern-slot', '');
	if (!opts.pattern) {
		slot.setAttribute('hidden', '');
	}
	var thumb = new El('img', 'md-inquiry-pattern__thumb');
	thumb.setAttribute('data-md-inquiry-pattern-thumb', '');
	thumb.setAttribute('hidden', '');
	slot.appendChild(thumb);
	var title = new El('span', 'md-inquiry-pattern__name');
	title.setAttribute('data-md-inquiry-pattern-title', '');
	if (typeof opts.titleText === 'string') {
		title.textContent = opts.titleText;
	}
	slot.appendChild(title);
	var code = new El('span', 'md-inquiry-pattern__code');
	code.setAttribute('data-md-inquiry-pattern-code', '');
	if (typeof opts.codeText === 'string') {
		code.textContent = opts.codeText;
	}
	if (opts.codeHidden) {
		code.setAttribute('hidden', '');
	}
	slot.appendChild(code);
	form.appendChild(slot);

	var notice = new El('div', 'md-inquiry-notice md-inquiry-notice--error');
	if (opts.failed) {
		notice.textContent = 'Please complete the highlighted fields.';
	}
	form.appendChild(notice);

	var name = new El('input');
	name.setAttribute('name', 'md_inquiry_name');
	if (opts.failed) {
		name.setAttribute('aria-invalid', 'true');
	}
	form.appendChild(name);

	var message = new El('textarea');
	message.setAttribute('id', 'md-inquiry-message');
	message.setAttribute('name', 'md_inquiry_message');
	form.appendChild(message);

	var submit = new El('button', 'md-inquiry-submit');
	form.appendChild(submit);
	var wa = new El('a', 'md-inquiry-whatsapp');
	form.appendChild(wa);

	app.appendChild(form);
	return {
		app: app,
		form: form,
		patternInput: patternInput,
		intent: intent,
		slot: slot,
		title: title,
		code: code,
		name: name,
		message: message,
		wa: wa
	};
}

var root = new El('html');
var body = new El('body');
root.appendChild(body);

var page = null;
var modal = null;
var modalForm = null;
if (scenario === 'page') {
	page = buildForm({ failed: true });
	body.appendChild(page.app);
} else if (scenario === 'handoff') {
	var inquiry = new El('section');
	inquiry.setAttribute('id', 'md-inquiry');
	page = buildForm({});
	page.message.required = true;
	page.message.setAttribute('required', 'required');
	['page', 'module', 'button'].forEach(function (part) {
		var source = new El('input');
		source.setAttribute('name', 'md_inquiry_source_' + part);
		page.form.appendChild(source);
	});
	inquiry.appendChild(page.app);
	body.appendChild(inquiry);
	var stored = JSON.stringify({
		page: 'pattern-pdp', module: 'hero', button: 'request_quote',
		patternSlug: 'agave', patternCode: 'Agave', patternName: 'Agave',
		patternThumb: 'https://metal-divider.com/agave.webp'
	});
	global.sessionStorage = {
		getItem: function (key) { return key === 'md_inquiry_source' ? stored : null; },
		removeItem: function (key) { if (key === 'md_inquiry_source') stored = null; }
	};
} else if (scenario === 'suffixed') {
	modal = new El('div');
	modal.setAttribute('id', 'md-quote-modal');
	modalForm = buildForm({
		pattern: true,
		cfgPattern: { name: 'Agave | Architectural Metal Screen Pattern', code: 'Agave' },
		titleText: 'Agave | Architectural Metal Screen Pattern',
		codeText: 'Agave',
		codeHidden: true
	});
	modal.appendChild(modalForm.app);
	body.appendChild(modal);
} else {
	modal = new El('div');
	modal.setAttribute('id', 'md-quote-modal');
	modal.setAttribute('x-cloak', '');
	modalForm = buildForm({ failed: true, pattern: true });
	modal.appendChild(modalForm.app);
	body.appendChild(modal);
}

var listeners = {};
var dispatched = [];
global.window = global;
global.addEventListener = function (type, fn) {
	listeners[type] = listeners[type] || [];
	listeners[type].push(fn);
};
global.CustomEvent = function (type, init) {
	this.type = type;
	this.detail = init && init.detail ? init.detail : null;
};
global.dispatchEvent = function (event) {
	dispatched.push(event);
};
global.document = {
	documentElement: root,
	querySelectorAll: function (selector) {
		return root.querySelectorAll(selector);
	},
	createElement: function (tag) {
		return new El(tag);
	}
};

vm.runInThisContext(fs.readFileSync(jsPath, 'utf8'), { filename: jsPath });

var waLink = (page || modalForm).wa;
if (!waLink.href || waLink.href.indexOf('https://wa.me/8613068660419?text=') !== 0) {
	fail('the WhatsApp link was not built: ' + waLink.href);
}
if (scenario === 'suffixed') {
	if (waLink.href.indexOf('Architectural') !== -1) {
		fail('the SEO suffix reached the WhatsApp text: ' + waLink.href);
	}
	if (waLink.href.indexOf('(Agave)') !== -1) {
		fail('the SKU repeated the name in the WhatsApp text: ' + waLink.href);
	}
	if (waLink.href.indexOf('pattern%3A%0AAgave%0A') === -1) {
		fail('the WhatsApp text did not name the pattern: ' + waLink.href);
	}
} else if (scenario === 'handoff') {
	var text = new URL(waLink.href).searchParams.get('text');
	var thumb = page.slot.querySelector('[data-md-inquiry-pattern-thumb]');
	if (stored || page.patternInput.value !== 'agave' || page.title.textContent !== 'Agave' ||
			page.slot.hasAttribute('hidden') || thumb.getAttribute('src') !== 'https://metal-divider.com/agave.webp' ||
			thumb.hasAttribute('hidden') || page.message.required || !text.includes('Agave') ||
			!text.includes('Ref: pattern-pdp/hero/request_quote')) {
		fail('the inquiry page did not restore the selected pattern, thumbnail and WhatsApp reference');
	}
	if (!listeners['open-quote']) fail('the inquiry page did not listen to quote selections');
	listeners['open-quote'].forEach(function (fn) {
		fn({ detail: { patternSlug: 'apiary', patternName: 'Apiary', patternCode: 'API-304' } });
	});
	text = new URL(waLink.href).searchParams.get('text');
	if (page.patternInput.value !== 'apiary' || page.code.textContent !== 'API-304' ||
			page.code.hasAttribute('hidden') || !text.includes('Apiary (API-304)') || text.includes('Agave')) {
		fail('the selected page quote and its WhatsApp prefill differ');
	}
	listeners['open-quote'].forEach(function (fn) { fn({ detail: { sourceModule: 'footer' } }); });
	text = new URL(waLink.href).searchParams.get('text');
	if (page.patternInput.value !== 'apiary' || !text.includes('Apiary (API-304)') || !text.includes('/footer/')) {
		fail('the generic quote button discarded the pattern already selected in the page form');
	}
} else if (waLink.href.indexOf('Hi%20Metal%20Divider') === -1 || waLink.href.indexOf('stainless%20steel%20screen%20project') === -1) {
	fail('the empty form did not open with the greeting: ' + waLink.href);
}

if (scenario === 'page') {
	if (global.scrolled !== page.app) {
		fail('a failed page form was not scrolled into view');
	}
	if (global.focused !== page.name) {
		fail('focus did not land on the first control the server flagged invalid');
	}
	if (dispatched.length !== 0) {
		fail('a page-level failure reopened the dialog');
	}
} else if (scenario === 'modal') {
	if (dispatched.length !== 1 || dispatched[0].type !== 'open-quote') {
		fail('a failed dialog-only form did not reopen the dialog: ' + JSON.stringify(dispatched));
	}
	if (global.scrolled || global.focused) {
		fail('a dialog-only failure tried to scroll or focus a closed surface');
	}

	if (!listeners['open-quote'] || !listeners['open-quote'].length) {
		fail('inquiry.js did not register an open-quote listener');
	}

	listeners['open-quote'].forEach(function (fn) {
		fn({
			detail: {
				patternSlug: 'floral-geo',
				patternName: 'Floral Geo',
				intentLabel: 'Selected pattern'
			}
		});
	});
	if (modalForm.title.textContent !== 'Floral Geo') {
		fail('the dialog did not name the pattern once, got: ' + modalForm.title.textContent);
	}
	if (modalForm.code.textContent !== '' || !modalForm.code.hasAttribute('hidden')) {
		fail('the slug became a fake code row: ' + JSON.stringify(modalForm.code.attrs));
	}
	if (modalForm.patternInput.value !== 'floral-geo') {
		fail('the pattern slug did not reach the hidden input: ' + modalForm.patternInput.value);
	}
	if (modalForm.wa.href.indexOf('Floral%20Geo') === -1 || modalForm.wa.href.indexOf('FLORAL') !== -1) {
		fail('the WhatsApp text repeated the name as a code: ' + modalForm.wa.href);
	}

	listeners['open-quote'].forEach(function (fn) {
		fn({
			detail: {
				patternSlug: 'apiary-architectural-metal-screen-pattern',
				patternName: 'Apiary'
			}
		});
	});
	if (modalForm.title.textContent !== 'Apiary') {
		fail('the dialog did not keep the name when the slug differed: ' + modalForm.title.textContent);
	}
	if (modalForm.code.textContent !== '' || !modalForm.code.hasAttribute('hidden')) {
		fail('the slug became a fake code row: ' + JSON.stringify(modalForm.code.attrs));
	}
	if (modalForm.wa.href.indexOf('APIARY-ARCHITECTURAL') !== -1) {
		fail('the slug reached the WhatsApp text as a code: ' + modalForm.wa.href);
	}

	listeners['open-quote'].forEach(function (fn) {
		fn({
			detail: {
				patternSlug: 'apiary',
				patternName: 'Apiary',
				patternCode: 'APIARY-304'
			}
		});
	});
	if (modalForm.title.textContent !== 'Apiary' || modalForm.code.textContent !== 'APIARY-304' || modalForm.code.hasAttribute('hidden')) {
		fail('a genuinely different code was hidden: title=' + modalForm.title.textContent + ' code=' + modalForm.code.textContent);
	}
}

if (scenario === 'suffixed') {
	if (!listeners['open-quote'] || !listeners['open-quote'].length) {
		fail('inquiry.js did not register an open-quote listener');
	}

	listeners['open-quote'].forEach(function (fn) {
		fn({
			detail: {
				patternCode: 'Agave',
				patternSlug: 'agave',
				patternName: 'Agave | Architectural Metal Screen Pattern',
				intentLabel: 'Selected pattern'
			}
		});
	});
	if (modalForm.title.textContent !== 'Agave') {
		fail('the dialog title kept the SEO suffix: ' + modalForm.title.textContent);
	}
	if (modalForm.code.textContent !== '' || !modalForm.code.hasAttribute('hidden')) {
		fail('the SKU that repeats the name became a second row: ' + JSON.stringify(modalForm.code.attrs));
	}
	if (modalForm.wa.href.indexOf('Architectural') !== -1 || modalForm.wa.href.indexOf('(Agave)') !== -1) {
		fail('the WhatsApp text repeated the name or kept the suffix: ' + modalForm.wa.href);
	}

	listeners['open-quote'].forEach(function (fn) {
		fn({ detail: {} });
	});
	if (modalForm.title.textContent !== 'Agave') {
		fail('the SEO suffix came back with the default title: ' + modalForm.title.textContent);
	}
	if (!modalForm.code.hasAttribute('hidden')) {
		fail('the duplicate code row came back with the default: ' + JSON.stringify(modalForm.code.attrs));
	}
	if (modalForm.wa.href.indexOf('(Agave)') !== -1) {
		fail('the default WhatsApp text repeated the name: ' + modalForm.wa.href);
	}
}

console.log('ok ' + scenario);
INTERACTION_BEHAVIOR;
	}
}
