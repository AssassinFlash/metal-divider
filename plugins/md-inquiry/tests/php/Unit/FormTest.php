<?php
/**
 * Tests for the inquiry form's output.
 *
 * @package MetalDivider\Inquiry
 */

declare( strict_types = 1 );

namespace MetalDivider\Inquiry\Tests\Unit;

use MetalDivider\Inquiry\Config;
use MetalDivider\Inquiry\Form;
use MetalDivider\Inquiry\FormState;
use MetalDivider\Inquiry\Pattern;
use MetalDivider\Inquiry\Tests\TestCase;
use WP_Mock;

/**
 * The form as the templates receive it: the pattern row, the fields with
 * their limits, the hidden plumbing, the Turnstile widget's presence and
 * absence — semantic markup with the md-inquiry-* class names, and zero
 * inline styles (AGENTS.md §5: any visual decision belongs to the WindPress
 * volume, never to this output).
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
		// wp_nonce_field() emits BOTH name and id, and the id is what collided
		// when a page carried two forms. The mock used to emit only the name,
		// which is exactly why no test ever saw the duplicate.
		WP_Mock::userFunction( 'wp_nonce_field' )->andReturnUsing(
			static function ( string $action, string $name ): string {
				return '<input type="hidden" name="' . $name . '" id="' . $name . '" value="nonce-for-' . $action . '">';
			}
		);
		$this->registered_scripts = array();
		$scripts                  = &$this->registered_scripts;
		WP_Mock::userFunction( 'wp_register_script' )->andReturnUsing(
			static function ( string $handle, string $src, $deps = array(), $version = false ) use ( &$scripts ): void {
				$scripts[] = array( $handle, $src, $deps, $version );
			}
		);
		WP_Mock::userFunction( 'wp_enqueue_script' )->andReturn( null );
		WP_Mock::userFunction( 'plugin_dir_url' )->andReturn( 'https://metal-divider.com/wp-content/plugins/md-inquiry/' );
		// The Turnstile widget states its language instead of letting Cloudflare
		// infer one from the browser; the site's locale is where that comes from.
		WP_Mock::userFunction( 'get_locale' )->andReturn( 'en_US' );
	}

	/**
	 * The form with a pattern: the context row, the repopulatable fields with
	 * their limits, the hidden source triple and pattern slug, the nonce, the
	 * honeypot, the WhatsApp alternate — and not one inline style.
	 */
	public function test_the_form_assembles_the_patterned_shape(): void {
		$html = $this->render( 'apiary-architectural-metal-screen-pattern', array() );

		$this->assertStringContainsString( 'class="md-inquiry-app" data-md-inquiry="', $html, 'the behavior file reads its configuration from the data attribute — the CSP allows no inline script' );
		$this->assertStringContainsString( 'class="md-inquiry-pattern__name"', $html );
		$this->assertStringContainsString( '>Apiary<', $html );
		$this->assertStringContainsString( 'class="md-inquiry-pattern__code"', $html );
		$this->assertStringContainsString( '>APIARY<', $html );
		$this->assertStringContainsString( 'This pattern is attached to your inquiry.', $html );
		$this->assertStringContainsString( '<form class="md-inquiry-form" method="post">', $html, 'no action attribute: the form posts to the page it sits on, the CSP\'s form-action honored' );
		// Asserted as three separate facts, not one adjacency: a real
		// wp_nonce_field() writes id between name and value, and an assertion
		// pinned to attribute order fails on markup that is correct.
		$this->assertStringContainsString( 'name="md_inquiry_nonce"', $html, 'the nonce travels as md_inquiry_nonce' );
		$this->assertStringContainsString( 'value="nonce-for-md_inquiry_submit"', $html, 'the nonce value is the action\'s nonce' );
		$this->assertMatchesRegularExpression(
			'/id="md_inquiry_nonce(-\d+)?"/',
			$html,
			'the nonce field carries an id, suffixed per instance when a page has more than one form'
		);
		$this->assertStringContainsString( 'name="md_inquiry_pattern_slug" value="apiary-architectural-metal-screen-pattern"', $html );
		$this->assertStringContainsString( 'name="md_inquiry_quote_intent" value=""', $html );
		$this->assertStringContainsString( 'id="md-inquiry-source-page" name="md_inquiry_source_page" value="pattern-pdp"', $html );
		$this->assertStringContainsString( 'id="md-inquiry-source-module" name="md_inquiry_source_module" value="pattern-actions"', $html );
		$this->assertStringContainsString( 'id="md-inquiry-source-button" name="md_inquiry_source_button" value="request_quote"', $html );
		$this->assertStringContainsString( 'name="md_inquiry_name"', $html );
		$this->assertStringContainsString( 'maxlength="120"', $html );
		$this->assertStringContainsString( 'name="md_inquiry_phone"', $html );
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
		// The textarea was the one field without a placeholder, and it asks for
		// the brief: dimensions, panel count, application, finish. The copy is
		// asserted verbatim because it is customer-visible text, not a style.
		$this->assertStringContainsString(
			'placeholder="Dimensions, panel count, indoor or outdoor application, finish preference..."',
			$html,
			'the message field asks for the brief it wants'
		);
		$this->assertStringNotContainsString( 'data-md-inquiry-failed', $html, 'a fresh GET is not a failed submission' );
		$this->assertStringContainsString( '%0A', $html, 'the WhatsApp href keeps the encoded line break' );
		$this->assertStringContainsString( 'name="website"', $html, 'the honeypot' );
		$this->assertStringContainsString( 'class="md-inquiry-submit"', $html );
		$this->assertStringContainsString( 'class="md-inquiry-fields"', $html, 'fields scroll independently of the sticky actions' );
		$this->assertStringContainsString( 'class="md-inquiry-whatsapp" href="https://wa.me/8613068660419?text=', $html );
		$this->assertStringNotContainsString( '85264731687', $html, 'legacy WhatsApp number must not appear' );
		$this->assertStringNotContainsString( ' style=', $html, 'zero inline styles, always' );
		$this->assertStringNotContainsString( '<script', $html, 'no inline script: the CSP closes that door' );

		// The reply promise. Every old page told the visitor when to expect an
		// answer; the rebuilt form told them nothing, so the highest-intent
		// moment on the site — a filled-in brief — ended without a commitment.
		$this->assertStringContainsString( 'class="md-inquiry-promise"', $html, 'the form states its response window' );
		$this->assertStringContainsString( 'We reply within 1 business day.', $html );
		$this->assertStringNotContainsString( '24 hours', $html, 'reply window stays aligned to 1 business day' );
		$this->assertStringContainsString( 'Your details are used only to answer this inquiry', $html, 'and says what it does with them' );

		// Six pages ask the visitor to send a drawing by name. The form has no
		// file input and the plugin has no upload handler, so the only honest
		// instruction is that a drawing reaches the engineer by reply.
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
	 * not keeps its own row. Hiding every code because one repeated a name
	 * would remove a real pattern number from the record's visible context.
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
	}

	/**
	 * Several forms on one page never share an element id.
	 *
	 * A page renders the shared CTA band, the footer dialog and a section that
	 * asks in place. Before the suffix, thirteen ids repeated per instance and
	 * every `<label for>` on the page pointed at the first form's input.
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
	 * With Turnstile configured the slot is an explicit mount point, not a
	 * cf-turnstile element, and the submit button starts disabled. The
	 * behavior file's own callback is what unlocks it.
	 */
	public function test_turnstile_configured_renders_the_widget_and_a_locked_submit(): void {
		$config = new Config(
			array(
				'MD_INQUIRY_TURNSTILE_SITEKEY' => 'the-sitekey',
				'MD_INQUIRY_TURNSTILE_SECRET'  => 'the-secret',
			)
		);
		$html   = $this->render( 'apiary-architectural-metal-screen-pattern', array(), $config );

		// Asserted as the facts the widget needs, not as one attribute run: an
		// assertion pinned to attribute order fails on markup that is correct,
		// and this one did when data-language joined the list.
		$this->assertStringContainsString( 'class="md-inquiry-turnstile"', $html );
		$this->assertStringContainsString( 'data-sitekey="the-sitekey"', $html );
		$this->assertStringContainsString( 'data-appearance="interaction-only"', $html );
		$this->assertStringContainsString( 'data-theme="auto"', $html );
		$this->assertStringContainsString( 'data-retry="auto"', $html );
		// The widget's language is stated, not inferred from the browser: without
		// it Cloudflare served a Chinese challenge inside an English page.
		$this->assertMatchesRegularExpression(
			'/data-language="[a-z]{2}"/',
			$html,
			'the Turnstile widget is told which language to speak'
		);
		$this->assertStringNotContainsString( 'cf-turnstile', $html, 'implicit rendering would also challenge the hidden quote dialog' );
		$this->assertStringNotContainsString( 'data-callback=', $html, 'a data-callback name is one function for every form' );
		$this->assertStringNotContainsString( 'mdInquiryTurnstileCallback', $html );
		$this->assertStringContainsString( 'class="md-inquiry-submit" disabled', $html );
		$this->assertStringContainsString( 'class="md-inquiry-turnstile-status" role="status" hidden', $html );
		$this->assertStringContainsString( 'data-turnstile-fallback="Security check could not load. Retry below, or send your inquiry directly via WhatsApp (+86 13068660419) or email (info@metal-divider.com)."', $html );
		$this->assertStringContainsString( 'data-turnstile-retry="Retry security check"', $html );
		$this->assertStringContainsString( 'data-turnstile-retrying="Retrying security check..."', $html );
		$this->assertStringContainsString( 'data-turnstile-email-label="Email info@metal-divider.com"', $html );
		$this->assertStringContainsString( 'data-turnstile-email="info@metal-divider.com"', $html );
		$this->assertStringContainsString( 'data-turnstile-script-src="' . Form::TURNSTILE_API_URL . '"', $html );
		$this->assertStringNotContainsString( ' style=', $html, 'fallback data attributes introduce zero inline styles' );
		$this->assertStringNotContainsString( '<script', $html, 'fallback data attributes introduce zero inline scripts' );
	}

	/**
	 * Without Turnstile keys — the early deployment, the local and staging
	 * instances — no widget and no lock: the form submits, and the record
	 * carries the mark instead.
	 */
	public function test_turnstile_unconfigured_renders_no_widget_and_an_open_submit(): void {
		$html = $this->render( 'apiary-architectural-metal-screen-pattern', array() );

		// Positives first: an empty render would satisfy both negatives below
		// while shipping no form at all, which is the state this test is meant
		// to rule out.
		$this->assertStringContainsString( '<form class="md-inquiry-form"', $html, 'the form is there' );
		$this->assertStringContainsString( 'class="md-inquiry-submit"', $html, 'the submit button is there' );
		$this->assertStringNotContainsString( 'cf-turnstile', $html );
		$this->assertStringNotContainsString( 'md-inquiry-turnstile', $html, 'an unconfigured form does not ship an empty widget slot' );
		$this->assertDoesNotMatchRegularExpression(
			'/class="md-inquiry-submit"[^>]*\sdisabled/',
			$html,
			'the submit is not locked when no challenge is configured'
		);
	}

	/**
	 * A failed submission re-renders with its values and its notice: the
	 * customer's typed words survive the retry.
	 */
	public function test_a_failed_submission_repopulates_and_notifies(): void {
		$state = new FormState();
		$state->fail(
			array(
				'name'    => 'Jane Chan',
				'email'   => 'jane@studio.com',
				'message' => '40 panels',
			),
			array( 'email' => 'Please enter a valid email address.' ),
			'validation'
		);
		$html = $this->render( 'apiary-architectural-metal-screen-pattern', array(), null, $state );

		$this->assertStringContainsString( 'class="md-inquiry-notice md-inquiry-notice--error" role="alert"', $html );
		$this->assertStringContainsString( 'Please complete the highlighted fields.', $html );
		// The behavior file keys on this marker to bring the failure into view:
		// without it the footer dialog re-rendered its error inside a dialog
		// that navigation had already closed.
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
		$config = new Config(
			array(
				'MD_INQUIRY_TURNSTILE_SITEKEY' => '',
				'MD_INQUIRY_TURNSTILE_SECRET'  => '',
			)
		);
		$html   = ( new Form( $config, new Pattern(), new FormState() ) )->render( '', 'inquiry', 'contact-hub', 'send-inquiry' );

		$this->assertStringNotContainsString( 'this pattern', $html );
		$this->assertStringContainsString( 'class="md-inquiry-pattern" data-md-inquiry-pattern-slot hidden', $html );
		$this->assertStringContainsString( 'data-md-inquiry-pattern-input name="md_inquiry_pattern_slug" value=""', $html );
		$this->assertStringContainsString( 'pre-filled with your details.', $html );
		$this->assertStringContainsString( 'value="inquiry"', $html );
		$this->assertStringContainsString( 'value="contact-hub"', $html );
		$this->assertStringContainsString( 'value="send-inquiry"', $html );
		$this->assertStringContainsString( 'inquiry%2Fcontact-hub%2Fwhatsapp', $html );
	}

	/**
	 * The Turnstile api.js is explicit, and its onload name is the behavior file's function.
	 *
	 * The dependency is this plugin's script, printed first; defer keeps
	 * api.js from calling that function before the file has defined it.
	 */
	public function test_turnstile_script_is_explicit_and_deferred(): void {
		$config = new Config(
			array(
				'MD_INQUIRY_TURNSTILE_SITEKEY' => 'the-sitekey',
				'MD_INQUIRY_TURNSTILE_SECRET'  => 'the-secret',
			)
		);
		$form   = new Form( $config, new Pattern(), new FormState() );
		$form->register_assets();

		$src              = '';
		$deps             = array();
		$behavior_version = '';
		$api_version      = false;
		foreach ( $this->registered_scripts as $call ) {
			if ( Form::TURNSTILE_SCRIPT === $call[0] ) {
				$src         = $call[1];
				$deps        = $call[2];
				$api_version = $call[3];
			}
			if ( Form::SCRIPT === $call[0] ) {
				$behavior_version = (string) $call[3];
			}
		}

		$this->assertNotSame( '', $src, 'the Turnstile script was not registered' );
		$this->assertStringContainsString( 'render=explicit', $src );
		$this->assertStringContainsString( 'onload=' . Form::TURNSTILE_ONLOAD, $src );
		$this->assertStringNotContainsString( 'cf-turnstile', $src );
		$this->assertContains( Form::SCRIPT, $deps );
		$this->assertNull( $api_version, 'Cloudflare must not receive WordPress\'s unrelated ver parameter' );
		$expected = \MetalDivider\Inquiry\Plugin::VERSION . '.' . substr( (string) md5_file( dirname( __DIR__, 3 ) . '/assets/inquiry.js' ), 0, 10 );
		$this->assertSame( $expected, $behavior_version, 'the behavior URL changes whenever its bytes change' );

		$tag      = '<script src="' . $src . '"></script>'; // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript -- a tag passed to defer_turnstile(), not a script this test enqueues.
		$deferred = $form->defer_turnstile( $tag, Form::TURNSTILE_SCRIPT, $src );
		$this->assertStringContainsString( 'defer src', $deferred );
		$this->assertSame( $tag, $form->defer_turnstile( $tag, Form::SCRIPT, $src ) );

		$js = (string) file_get_contents( dirname( __DIR__, 3 ) . '/assets/inquiry.js' );
		$this->assertStringContainsString( 'window.' . Form::TURNSTILE_ONLOAD, $js );
		$this->assertStringNotContainsString( 'window.mdInquiryTurnstileCallback', $js );
		$this->assertDoesNotMatchRegularExpression( '/turnstile\\.reset\\(\\s*\\)/', $js );
	}

	/**
	 * Each form renders its own widget. A cloaked dialog slot does not, until
	 * it has a box and intersects the viewport; one form's pass, error, expiry
	 * or timeout does not touch the other form's submit.
	 *
	 * This executes inquiry.js. The same program fails on the previous file,
	 * which never defined mdInquiryTurnstileReady and reset every widget at once.
	 */
	public function test_each_form_renders_its_own_turnstile_and_a_hidden_dialog_waits(): void {
		$js = dirname( __DIR__, 3 ) . '/assets/inquiry.js';
		$this->assertFileExists( $js );

		$descriptors = array(
			0 => array( 'pipe', 'r' ),
			1 => array( 'pipe', 'w' ),
			2 => array( 'pipe', 'w' ),
		);
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_open -- inquiry.js only runs in a browser; node is how this test can fail the viewport gate.
		$process = proc_open( array( 'node', '-', $js ), $descriptors, $pipes );
		$this->assertIsResource( $process );

		fwrite( $pipes[0], $this->turnstile_behavior_program() );
		fclose( $pipes[0] );
		$stdout = stream_get_contents( $pipes[1] );
		$stderr = stream_get_contents( $pipes[2] );
		fclose( $pipes[1] );
		fclose( $pipes[2] );
		$code = proc_close( $process );

		$this->assertSame( 0, $code, $stderr . $stdout );
		$this->assertStringContainsString( 'ok renders=2', (string) $stdout );
	}

	/**
	 * The dialog names a pattern once, an empty WhatsApp open still greets, and
	 * a failed re-render brings its error into view.
	 *
	 * Three regressions on the same path. A trigger that sends a slug and no
	 * code used to have the slug uppercased into a fake SKU, so the dialog
	 * showed "Floral Geo" as the title, "FLORAL-GEO" as the code row, and
	 * "Request a quote · FLORAL-GEO" in the modal header. A visitor who typed
	 * nothing and tapped "Send via WhatsApp instead" got a chat whose only text
	 * was the Ref line. And a failed submission whose form is the footer dialog
	 * re-rendered the error into a dialog that navigation had closed.
	 *
	 * This executes inquiry.js once per scenario: a page-level failed form
	 * (reveal and focus), a dialog-only failed form (reopen), and a dialog
	 * that receives a production title with its pipe-separated SEO suffix and
	 * a SKU that repeats the name. The program fails on the previous
	 * behavior: the title carried the slug or the suffix, the SKU became a
	 * second row, the empty form opened with "Ref:" only, and the page form
	 * was left where the navigation put it.
	 */
	public function test_the_dialog_names_a_pattern_once_and_a_failed_form_reveals_itself(): void {
		$js = dirname( __DIR__, 3 ) . '/assets/inquiry.js';
		$this->assertFileExists( $js );

		foreach ( array( 'page', 'modal', 'suffixed' ) as $scenario ) {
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
	 * The node program behind the interaction test: a minimal DOM, the three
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
El.prototype.getClientRects = function () {
	return [{ width: 100, height: 40 }];
};
El.prototype.getBoundingClientRect = function () {
	return { top: 10, left: 10, width: 100, height: 40, bottom: 50, right: 110 };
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
		turnstile: false,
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
} else if (scenario === 'suffixed') {
	// A cached page can still carry the pre-fix markup and config: the title
	// with its SEO suffix and a SKU that repeats the name.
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
global.innerWidth = 800;
global.innerHeight = 800;
root.clientWidth = 800;
root.clientHeight = 800;

vm.runInThisContext(fs.readFileSync(jsPath, 'utf8'), { filename: jsPath });

// The empty WhatsApp call to action still opens with a greeting. Without it
// the prefilled chat said only "Ref: / /", which reads like a tracking link.
var waLink = (page || modalForm).wa;
if (!waLink.href || waLink.href.indexOf('https://wa.me/8613068660419?text=') !== 0) {
	fail('the WhatsApp link was not built: ' + waLink.href);
}
if (scenario === 'suffixed') {
	// The server config is cleaned, but a cached page or a trigger can still
	// carry the pipe suffix; the behavior file cleans it too.
	if (waLink.href.indexOf('Architectural') !== -1) {
		fail('the SEO suffix reached the WhatsApp text: ' + waLink.href);
	}
	if (waLink.href.indexOf('(Agave)') !== -1) {
		fail('the SKU repeated the name in the WhatsApp text: ' + waLink.href);
	}
	if (waLink.href.indexOf('pattern%3A%0AAgave%0A') === -1) {
		fail('the WhatsApp text did not name the pattern: ' + waLink.href);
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

	// A trigger that has a name and a slug but no code: the slug is not a SKU.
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

	// A slug is not the name either. Before the fix the slug was uppercased
	// into a SKU, so a pattern whose slug is the full WooCommerce post name
	// grew a code row longer than the pattern name it repeated.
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
		fail('the slug became a fake code row: ' + modalForm.code.textContent);
	}
	if (modalForm.wa.href.indexOf('APIARY-ARCHITECTURAL') !== -1) {
		fail('the slug reached the WhatsApp text as a code: ' + modalForm.wa.href);
	}

	// A real, different code is a second fact: it stays, on its own row.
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

	// The trigger carries the production shape: the dirty title and the SKU
	// that repeats it.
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

	// An empty open-quote restores the server-rendered default; neither the
	// suffix nor the duplicate code row may come back with it.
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

	/**
	 * Renders the form: directly with the given pattern slug, or through the
	 * shortcode when the test says so.
	 *
	 * @param string                $pattern_slug The pattern to attach, or '' for the current post's.
	 * @param array<string, string> $atts         The shortcode attributes, when the path is the shortcode.
	 * @param Config|null           $config       The configuration, or the unconfigured default.
	 * @param FormState|null        $state        The form state, or a fresh one.
	 * @return string
	 */
	private function render( string $pattern_slug, array $atts, ?Config $config = null, ?FormState $state = null ): string {
		$config = $config ?? new Config(
			array(
				'MD_INQUIRY_TURNSTILE_SITEKEY' => '',
				'MD_INQUIRY_TURNSTILE_SECRET'  => '',
			)
		);
		$state  = $state ?? new FormState();
		$form   = new Form( $config, new Pattern(), $state );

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
	 * The node program that fails unless each form owns its Turnstile widget.
	 *
	 * @return string
	 */
	private function turnstile_behavior_program(): string {
		return <<<'TURNSTILE_BEHAVIOR'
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

function El(tag) {
	this.tag = tag;
	this.attrs = {};
	this.children = [];
	this.parentElement = null;
	this.textContent = '';
	this.value = '';
	this.checked = false;
	this.required = false;
	this.id = '';
	this.disabled = false;
	this.rect = null;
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
El.prototype.getClientRects = function () {
	return this.rect ? [this.rect] : [];
};
El.prototype.getBoundingClientRect = function () {
	return this.rect || { top: 0, left: 0, bottom: 0, right: 0, width: 0, height: 0 };
};
El.prototype.focus = function () {};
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

function el(tag, className) {
	var node = new El(tag);
	if (className) {
		node.setAttribute('class', className);
	}
	return node;
}

var root = el('html');
var body = el('body');
root.appendChild(body);

function app(sitekey) {
	var appEl = el('div', 'md-inquiry-app');
	appEl.setAttribute('data-md-inquiry', JSON.stringify({
		turnstile: true,
		waNumber: '8613068660419',
		i18n: {
			turnstileExpired: 'expired-for-this-form',
			turnstileError: 'error-for-this-form'
		}
	}));
	var form = el('form', 'md-inquiry-form');
	var patternInput = el('input');
	patternInput.setAttribute('name', 'md_inquiry_pattern_slug');
	patternInput.setAttribute('data-md-inquiry-pattern-input', '');
	var intentInput = el('input');
	intentInput.setAttribute('name', 'md_inquiry_quote_intent');
	var patternSlot = el('div', 'md-inquiry-pattern');
	patternSlot.setAttribute('data-md-inquiry-pattern-slot', '');
	patternSlot.setAttribute('hidden', '');
	var patternThumb = el('img', 'md-inquiry-pattern__thumb');
	patternThumb.setAttribute('data-md-inquiry-pattern-thumb', '');
	patternThumb.setAttribute('hidden', '');
	var patternEyebrow = el('span', 'md-inquiry-pattern__eyebrow');
	patternEyebrow.setAttribute('data-md-inquiry-pattern-eyebrow', '');
	var patternTitle = el('strong', 'md-inquiry-pattern__title');
	patternTitle.setAttribute('data-md-inquiry-pattern-title', '');
	patternSlot.appendChild(patternThumb);
	patternSlot.appendChild(patternEyebrow);
	patternSlot.appendChild(patternTitle);
	var waLink = el('a', 'md-inquiry-whatsapp');
	var submit = el('button', 'md-inquiry-submit');
	submit.disabled = true;
	var status = el('p', 'md-inquiry-turnstile-status');
	status.setAttribute('hidden', '');
	var slot = el('div', 'md-inquiry-turnstile');
	slot.setAttribute('data-sitekey', sitekey);
	slot.setAttribute('data-appearance', 'interaction-only');
	slot.setAttribute('data-theme', 'auto');
	slot.setAttribute('data-retry', 'auto');
	form.appendChild(patternInput);
	form.appendChild(intentInput);
	form.appendChild(patternSlot);
	form.appendChild(submit);
	form.appendChild(waLink);
	form.appendChild(status);
	form.appendChild(slot);
	appEl.appendChild(form);
	return {
		app: appEl,
		form: form,
		submit: submit,
		status: status,
		slot: slot,
		waLink: waLink,
		patternInput: patternInput,
		intentInput: intentInput,
		patternSlot: patternSlot,
		patternThumb: patternThumb,
		patternEyebrow: patternEyebrow,
		patternTitle: patternTitle
	};
}

var visible = app('visible-key');
// The page slot is empty, and inquiry.css collapses an empty slot to
// display:none: no box, no intersection. It must still render when the API
// is ready; the old gate waited for a box this state never has.
visible.slot.rect = null;
body.appendChild(visible.app);

var modal = el('div');
modal.setAttribute('id', 'md-quote-modal');
modal.setAttribute('x-cloak', '');
var hidden = app('hidden-key');
hidden.slot.rect = { top: 120, left: 16, width: 280, height: 65, bottom: 185, right: 296 };
modal.appendChild(hidden.app);
body.appendChild(modal);

var renders = [];
var resets = [];
var nextId = 0;
var ios = [];
var mos = [];

function IntersectionObserver(callback) {
	this.callback = callback;
	this.el = null;
	this.dead = false;
	ios.push(this);
}
IntersectionObserver.prototype.observe = function (element) {
	this.el = element;
};
IntersectionObserver.prototype.disconnect = function () {
	this.dead = true;
};

function MutationObserver(callback) {
	this.callback = callback;
	this.dead = false;
	mos.push(this);
}
MutationObserver.prototype.observe = function () {};
MutationObserver.prototype.disconnect = function () {
	this.dead = true;
};

function liveIOs(element) {
	return ios.filter(function (io) {
		return !io.dead && io.el === element;
	});
}

function fireIO(element, intersecting) {
	liveIOs(element).forEach(function (io) {
		io.callback([{ target: element, isIntersecting: intersecting }]);
	});
}

function fireMutations() {
	mos.slice().forEach(function (mo) {
		if (!mo.dead) {
			mo.callback([]);
		}
	});
}

var windowListeners = {};
global.window = global;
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
		return el(tag);
	}
};
global.IntersectionObserver = IntersectionObserver;
global.MutationObserver = MutationObserver;
global.innerWidth = 800;
global.innerHeight = 800;
root.clientWidth = 800;
root.clientHeight = 800;
global.turnstile = {
	render: function (element, options) {
		nextId += 1;
		var id = 'widget-' + nextId;
		renders.push({
			id: id,
			element: element,
			options: options,
			mounting: element.classList.contains('md-inquiry-turnstile--mounting')
		});
		// Cloudflare attaches its iframe inside the container; the behavior
		// file's mount class must be gone once that child exists.
		element.appendChild(el('iframe'));
		return id;
	},
	reset: function () {
		resets.push(Array.prototype.slice.call(arguments));
	}
};

vm.runInThisContext(fs.readFileSync(jsPath, 'utf8'), { filename: jsPath });

if (typeof global.mdInquiryTurnstileReady !== 'function') {
	fail('mdInquiryTurnstileReady was not defined; api.js onload has nothing to call');
}
global.mdInquiryTurnstileReady();

if (typeof global.mdInquiryTurnstileCallback === 'function' || typeof global.mdInquiryTurnstileError === 'function') {
	fail('page-level Turnstile callbacks are still installed');
}

if (renders.length !== 1 || renders[0].element !== visible.slot) {
	fail('a laid-out page form should render on ready, and a cloaked dialog slot should not; got ' + renders.length);
}
if (renders[0].options.sitekey !== 'visible-key' || renders[0].options.appearance !== 'interaction-only') {
	fail('explicit render did not receive this form\'s sitekey and appearance');
}
if (!renders[0].mounting) {
	fail('the collapsed :empty slot was not given a visible mount surface before turnstile.render');
}
if (renders[0].element.classList.contains('md-inquiry-turnstile--mounting')) {
	fail('the mount class outlived the iframe it existed for');
}

renders[0].options.callback('token-a');
if (visible.submit.disabled !== false || hidden.submit.disabled !== true) {
	fail('a pass on one form enabled or left the other form\'s submit');
}

fireIO(hidden.slot, true);
if (renders.length !== 1) {
	fail('an intersecting cloaked slot was rendered before the dialog was open');
}

hidden.slot.rect = null;
fireIO(hidden.slot, true);
if (renders.length !== 1) {
	fail('a zero-size slot was rendered');
}

hidden.slot.rect = { top: 120, left: 16, width: 280, height: 65, bottom: 185, right: 296 };
fireIO(hidden.slot, false);
modal.removeAttribute('x-cloak');
fireMutations();
if (renders.length !== 1) {
	fail('a laid-out dialog slot rendered before it entered the viewport');
}

fireIO(hidden.slot, true);
if (renders.length !== 2 || renders[1].element !== hidden.slot) {
	fail('the dialog slot should render once it has layout and intersects the viewport; got ' + renders.length);
}

renders[1].options.callback('token-b');
if (hidden.submit.disabled !== false || visible.submit.disabled !== false) {
	fail('the dialog pass changed the page form\'s submit');
}

var resetsBefore = resets.length;
renders[0].options['expired-callback']();
if (visible.submit.disabled !== true || hidden.submit.disabled !== false) {
	fail('expiry locked a form that did not expire');
}
if (resets.length !== resetsBefore + 1 || resets[resets.length - 1].length !== 1 || resets[resets.length - 1][0] !== renders[0].id) {
	fail('expiry must reset only that form\'s widget id, got ' + JSON.stringify(resets));
}

renders[0].options.callback('token-a-again');
renders[1].options['error-callback']('110200');
if (hidden.submit.disabled !== true || visible.submit.disabled !== false) {
	fail('one form\'s error locked the other form');
}
if (hidden.status.textContent !== 'error-for-this-form') {
	fail('the error status was not written on the form that failed');
}
if (resets.length !== resetsBefore + 1) {
	fail('an error reset a widget; only expiry and timeout should');
}

renders[1].options['timeout-callback']();
if (resets[resets.length - 1][0] !== renders[1].id || visible.submit.disabled !== false) {
	fail('timeout reset the wrong widget or locked the other form');
}

resets.forEach(function (args) {
	if (args.length !== 1) {
		fail('turnstile.reset was called without a widget id: ' + JSON.stringify(resets));
	}
});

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
if (hidden.patternInput.value !== 'apiary') {
	fail('open-quote did not update the modal pattern slug input');
}
if (visible.patternInput.value !== '') {
	fail('open-quote mutated the non-modal inline form');
}
if (hidden.patternSlot.hasAttribute('hidden')) {
	fail('open-quote did not unhide the modal pattern slot');
}
if (hidden.patternTitle.textContent !== 'Apiary') {
	fail('open-quote did not set the modal pattern title, got: ' + hidden.patternTitle.textContent);
}
if (hidden.patternThumb.getAttribute('src') !== 'https://metal-divider.com/apiary.webp' || hidden.patternThumb.hasAttribute('hidden')) {
	fail('open-quote did not update and unhide the modal pattern thumbnail');
}
if (!hidden.waLink.href || hidden.waLink.href.indexOf('https://wa.me/8613068660419?text=') !== 0 || hidden.waLink.href.indexOf('Apiary') === -1 || hidden.waLink.href.indexOf('APIARY') !== -1) {
	fail('open-quote did not update the modal WhatsApp link href, got: ' + hidden.waLink.href);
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
if (hidden.intentInput.value !== 'Custom size & finish quote') {
	fail('open-quote did not populate md_inquiry_quote_intent, got: ' + hidden.intentInput.value);
}
if (hidden.patternEyebrow.textContent !== 'Selected request') {
	fail('open-quote with intent only did not set eyebrow to Selected request, got: ' + hidden.patternEyebrow.textContent);
}
if (hidden.patternTitle.textContent !== 'Custom size & finish quote') {
	fail('open-quote with intent only did not set title to rawIntent, got: ' + hidden.patternTitle.textContent);
}

console.log('ok renders=' + renders.length + ' resets=' + JSON.stringify(resets));
TURNSTILE_BEHAVIOR;
	}
	/**
	 * Two forms on one page must not share an element id.
	 *
	 * The production home page carries two (the closing card and the footer's
	 * quote dialog) and, before this guard, both nonce fields were
	 * `id="md_inquiry_nonce"` — 91 ids on the page with exactly one duplicated.
	 * Duplicate ids are invalid HTML, and getElementById plus any `for=` label
	 * resolve to whichever form rendered first, so the second form's nonce
	 * became unreachable to anything that addresses it by id.
	 *
	 * The mock in setUp omits the id attribute entirely, so this test supplies
	 * its own wp_nonce_field that emits the id WordPress really emits.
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

		// The render counter is static and is not reset between tests, so this
		// does not assert which suffix a given call gets — only that the two
		// calls differ, which is the property that matters.
		$this->assertNotSame( $first_ids, $second_ids, 'two renders produce different ids' );
		$this->assertNotEmpty(
			array_filter( $first_ids, static fn ( string $id ): bool => 0 === strpos( $id, 'md_inquiry_nonce' ) ),
			'the nonce field carries an id at all'
		);
		$this->assertNotEmpty(
			array_filter( $second_ids, static fn ( string $id ): bool => 0 === strpos( $id, 'md_inquiry_nonce' ) ),
			'the second form\'s nonce field carries an id too'
		);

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
	 * footer's `#md-quote-modal` renders. `Pattern::from_current_post()` and
	 * `Form::current_page_slug()` must check `$GLOBALS['wp_query']` so the
	 * archive dialog renders unpatterned with `patterns` as the source page.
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
	 * WhatsApp links, and behavior config (`selectedPattern`, `selectedRequest`,
	 * `waPatternQuoteFmt`, `intentLabels`) deterministically via Translations.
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
		$this->assertSame( '已选图案', $cfg['i18n']['selectedPattern'] ?? '' );
		$this->assertSame( '已选需求', $cfg['i18n']['selectedRequest'] ?? '' );
		$this->assertSame( '您好 Metal Divider，我想咨询 %s 图案的定制报价。', $cfg['i18n']['waPatternQuoteFmt'] ?? '' );
		$this->assertSame( '申领 304 / 316 不锈钢实物表面样板', $cfg['i18n']['intentLabels']['Request Physical SS 304/316 Finish Samples'] ?? '' );
	}

	/**
	 * Configured Turnstile forms emit localized fallback data-* attributes on
	 * `.md-inquiry-turnstile-status` with zero inline styles or scripts.
	 */
	public function test_turnstile_fallback_data_attributes_are_localized_without_inline_assets(): void {
		$config = new Config(
			array(
				'MD_INQUIRY_TURNSTILE_SITEKEY' => 'the-sitekey',
				'MD_INQUIRY_TURNSTILE_SECRET'  => 'the-secret',
			)
		);

		WP_Mock::onFilter( 'wpml_current_language' )->withAnyArgs()->reply( 'zh-hans' );
		$zh_html = $this->render( '', array(), $config );
		$this->assertStringContainsString( 'data-turnstile-fallback="安全验证加载受阻。请点击下方重试，或直接通过 WhatsApp（+86 13068660419）或邮件（info@metal-divider.com）发送询盘。"', $zh_html );
		$this->assertStringContainsString( 'data-turnstile-retry="重试安全验证"', $zh_html );
		$this->assertStringContainsString( 'data-turnstile-retrying="正在重新加载安全验证..."', $zh_html );
		$this->assertStringContainsString( 'data-turnstile-email-label="发送邮件至 info@metal-divider.com"', $zh_html );
		$this->assertStringContainsString( 'data-turnstile-email="info@metal-divider.com"', $zh_html );
		$this->assertStringContainsString( '我们将在 1 个工作日内回复。', $zh_html );
		$this->assertStringNotContainsString( ' style=', $zh_html );
		$this->assertStringNotContainsString( '<script', $zh_html );

		WP_Mock::onFilter( 'wpml_current_language' )->withAnyArgs()->reply( 'ar' );
		$ar_html = $this->render( '', array(), $config );
		$this->assertStringContainsString( "data-turnstile-fallback=\"تعذر تحميل التحقق الأمني. أعد المحاولة أدناه، أو أرسل استفسارك مباشرة عبر واتساب (\u{200E}+86 13068660419) أو البريد الإلكتروني (info@metal-divider.com).\"", $ar_html );
		$this->assertStringContainsString( 'data-turnstile-retry="إعادة محاولة التحقق"', $ar_html );
		$this->assertStringContainsString( 'نرد خلال يوم عمل واحد.', $ar_html );
		$this->assertStringNotContainsString( ' style=', $ar_html );
		$this->assertStringNotContainsString( '<script', $ar_html );
	}

	/**
	 * Blocked or stalled Turnstile loads never deadlock the inquiry form:
	 * script error events and the 8,000 ms watchdog reveal localized fallback
	 * guidance built with pure DOM APIs (retry button + mailto link) and
	 * highlight the live context-filled WhatsApp button, while clicking Retry
	 * replaces the failed script, restarts the 8,000 ms watchdog, and recovers
	 * cleanly once Cloudflare loads.
	 */
	public function test_turnstile_watchdog_and_script_error_fallback_with_retry(): void {
		$js = dirname( __DIR__, 3 ) . '/assets/inquiry.js';
		$this->assertFileExists( $js );

		$source = (string) file_get_contents( $js );
		$this->assertStringNotContainsString( 'innerHTML', $source, 'fallback UI must use pure DOM APIs, never innerHTML' );
		$this->assertStringNotContainsString( 'insertAdjacentHTML', $source, 'fallback UI must use pure DOM APIs, never insertAdjacentHTML' );

		foreach ( array( 'script-error', 'watchdog-timeout', 'unrendered-widget' ) as $scenario ) {
			$descriptors = array(
				0 => array( 'pipe', 'r' ),
				1 => array( 'pipe', 'w' ),
				2 => array( 'pipe', 'w' ),
			);
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_open -- inquiry.js only runs in a browser; node executes the watchdog and retry branches.
			$process = proc_open( array( 'node', '-', $js, $scenario ), $descriptors, $pipes );
			$this->assertIsResource( $process );

			fwrite( $pipes[0], $this->turnstile_watchdog_program() );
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
	 * The node program verifying Turnstile script error handling, the 8,000 ms
	 * watchdog timer, DOM-only fallback rendering, WhatsApp highlighting, and
	 * script re-injection on retry.
	 *
	 * @return string
	 */
	private function turnstile_watchdog_program(): string {
		return <<<'TURNSTILE_WATCHDOG'
'use strict';

var fs = require('fs');
var vm = require('vm');

var jsPath = process.argv[2];
var scenario = process.argv[3] || 'script-error';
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
	this.parentNode = null;
	this.textContent = '';
	this.value = '';
	this.id = '';
	this.disabled = false;
	this.href = '';
	this.defer = false;
	this.rect = { top: 10, left: 10, width: 280, height: 65, bottom: 75, right: 290 };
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
Object.defineProperty(El.prototype, 'firstChild', {
	get: function () {
		return this.children.length ? this.children[0] : null;
	}
});
El.prototype.getAttribute = function (name) {
	return Object.prototype.hasOwnProperty.call(this.attrs, name) ? this.attrs[name] : null;
};
El.prototype.setAttribute = function (name, value) {
	this.attrs[name] = String(value);
	if (name === 'id') {
		this.id = String(value);
	}
	if (name === 'href') {
		this.href = String(value);
	}
	if (name === 'class') {
		var self = this;
		String(value).split(/\s+/).forEach(function (c) {
			if (c) {
				self.classList.add(c);
			}
		});
	}
};
El.prototype.removeAttribute = function (name) {
	delete this.attrs[name];
};
El.prototype.hasAttribute = function (name) {
	return Object.prototype.hasOwnProperty.call(this.attrs, name);
};
El.prototype.addEventListener = function (type, fn) {
	this.listeners[type] = this.listeners[type] || [];
	this.listeners[type].push(fn);
};
El.prototype.emit = function (type) {
	(this.listeners[type] || []).slice().forEach(function (fn) {
		fn({ target: this });
	}.bind(this));
};
El.prototype.appendChild = function (child) {
	child.parentElement = this;
	child.parentNode = this;
	this.children.push(child);
	return child;
};
El.prototype.removeChild = function (child) {
	var idx = this.children.indexOf(child);
	if (idx !== -1) {
		this.children.splice(idx, 1);
		child.parentElement = null;
		child.parentNode = null;
	}
	return child;
};
El.prototype.remove = function () {
	if (this.parentNode) {
		this.parentNode.removeChild(this);
	}
};
El.prototype.getClientRects = function () {
	return this.rect ? [this.rect] : [];
};
El.prototype.getBoundingClientRect = function () {
	return this.rect || { top: 0, left: 0, bottom: 0, right: 0, width: 0, height: 0 };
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
	(node.children || []).forEach(function (child) {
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
	var tagContains = selector.match(/^([a-z0-9]+)\[([a-z0-9_-]+)\*="([^"]*)"\]$/i);
	if (tagContains) {
		var attrVal = node.getAttribute(tagContains[2]);
		return node.tag === tagContains[1].toLowerCase()
			&& typeof attrVal === 'string'
			&& attrVal.indexOf(tagContains[3]) !== -1;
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

var root = new El('html');
var head = new El('head');
var body = new El('body');
root.appendChild(head);
root.appendChild(body);

var initialScript = new El('script');
initialScript.setAttribute('id', 'md-inquiry-turnstile-js');
initialScript.setAttribute('src', 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit&onload=mdInquiryTurnstileReady');
head.appendChild(initialScript);

var appEl = new El('div', 'md-inquiry-app');
appEl.setAttribute('data-md-inquiry', JSON.stringify({
	turnstile: true,
	waNumber: '8613068660419',
	pattern: { name: 'Apiary', code: 'APIARY' },
	i18n: {}
}));
var form = new El('form', 'md-inquiry-form');

var pageSrc = new El('input');
pageSrc.setAttribute('name', 'md_inquiry_source_page');
pageSrc.value = 'pattern-pdp';
var modSrc = new El('input');
modSrc.setAttribute('name', 'md_inquiry_source_module');
modSrc.value = 'hero';
var btnSrc = new El('input');
btnSrc.setAttribute('name', 'md_inquiry_source_button');
btnSrc.value = 'request_quote';
form.appendChild(pageSrc);
form.appendChild(modSrc);
form.appendChild(btnSrc);

var nameInput = new El('input');
nameInput.setAttribute('id', 'md-inquiry-name');
nameInput.setAttribute('name', 'md_inquiry_name');
nameInput.value = 'Chester';
form.appendChild(nameInput);

var submit = new El('button', 'md-inquiry-submit');
submit.disabled = true;
form.appendChild(submit);

var waLink = new El('a', 'md-inquiry-whatsapp');
form.appendChild(waLink);

var statusEl = new El('p', 'md-inquiry-turnstile-status');
statusEl.setAttribute('role', 'status');
statusEl.setAttribute('hidden', '');
statusEl.setAttribute('data-turnstile-fallback', '安全验证加载受阻。请点击下方重试，或直接通过 WhatsApp（+86 13068660419）或邮件（info@metal-divider.com）发送询盘。');
statusEl.setAttribute('data-turnstile-retry', '重试安全验证');
statusEl.setAttribute('data-turnstile-retrying', '正在重新加载安全验证...');
statusEl.setAttribute('data-turnstile-email-label', '发送邮件至 info@metal-divider.com');
statusEl.setAttribute('data-turnstile-email', 'info@metal-divider.com');
statusEl.setAttribute('data-turnstile-script-src', 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit&onload=mdInquiryTurnstileReady');
form.appendChild(statusEl);

var slot = new El('div', 'md-inquiry-turnstile');
slot.setAttribute('data-sitekey', 'sitekey-watchdog');
slot.setAttribute('data-language', 'zh-cn');
form.appendChild(slot);

appEl.appendChild(form);
body.appendChild(appEl);

var timers = [];
var nextTimerId = 1;
global.window = global;
global.setTimeout = function (fn, ms) {
	var id = nextTimerId++;
	timers.push({ id: id, fn: fn, ms: ms, cleared: false });
	return id;
};
global.clearTimeout = function (id) {
	timers.forEach(function (t) {
		if (t.id === id) {
			t.cleared = true;
		}
	});
};
global.document = {
	documentElement: root,
	head: head,
	body: body,
	querySelectorAll: function (selector) {
		return root.querySelectorAll(selector);
	},
	createElement: function (tag) {
		return new El(tag);
	},
	createTextNode: function (text) {
		var node = new El('#text');
		node.textContent = String(text);
		return node;
	}
};
global.innerWidth = 1024;
global.innerHeight = 800;

if (scenario === 'unrendered-widget') {
	global.turnstile = {
		render: function () {
			return null;
		}
	};
}

vm.runInThisContext(fs.readFileSync(jsPath, 'utf8'), { filename: jsPath });

function assertFallbackVisible(label) {
	if (statusEl.hasAttribute('hidden')) {
		fail(label + ': status element stayed hidden');
	}
	if (!statusEl.classList.contains('md-inquiry-turnstile-status--fallback')) {
		fail(label + ': missing fallback status class');
	}
	var msg = statusEl.querySelector('.md-inquiry-turnstile-status__message');
	if (!msg || msg.textContent.indexOf('+86 13068660419') === -1 || msg.textContent.indexOf('info@metal-divider.com') === -1) {
		fail(label + ': fallback message missing localized guidance');
	}
	var retryBtn = statusEl.querySelector('.md-inquiry-turnstile-retry');
	if (!retryBtn || retryBtn.textContent !== '重试安全验证' || retryBtn.getAttribute('type') !== 'button') {
		fail(label + ': retry button missing or malformed');
	}
	var mailLink = statusEl.querySelector('.md-inquiry-turnstile-email');
	if (!mailLink || mailLink.getAttribute('href') !== 'mailto:info@metal-divider.com' || mailLink.textContent !== '发送邮件至 info@metal-divider.com') {
		fail(label + ': mailto link missing or malformed');
	}
	if (!waLink.classList.contains('md-inquiry-whatsapp--highlighted') || waLink.getAttribute('data-md-inquiry-fallback-highlight') !== '1') {
		fail(label + ': WhatsApp button was not highlighted');
	}
	if (!waLink.href || waLink.href.indexOf('https://wa.me/8613068660419?text=') !== 0 || waLink.href.indexOf('Chester') === -1 || waLink.href.indexOf('Apiary') === -1) {
		fail(label + ': highlighted WhatsApp button lost live context: ' + waLink.href);
	}
	if (submit.disabled !== true) {
		fail(label + ': submit must stay locked while Turnstile is unverified');
	}
	return retryBtn;
}

var activeWatchdogs = timers.filter(function (t) { return !t.cleared; });
if (activeWatchdogs.length !== 1 || activeWatchdogs[0].ms !== 8000) {
	fail(scenario + ': expected one 8000ms watchdog timer, got ' + JSON.stringify(activeWatchdogs));
}

if (scenario === 'script-error') {
	initialScript.emit('error');
	var retryBtn = assertFallbackVisible('script-error');
	if (!activeWatchdogs[0].cleared) {
		fail('script-error: watchdog timer was not cleared after script error fired');
	}

	// Clicking Retry removes old failed script, injects a fresh Turnstile script, and restarts the 8000ms watchdog.
	retryBtn.emit('click');
	var scriptsAfterRetry = root.querySelectorAll('script[src*="challenges.cloudflare.com/turnstile"]');
	if (scriptsAfterRetry.length !== 1 || scriptsAfterRetry[0] === initialScript) {
		fail('retry: old Turnstile script was not replaced with a fresh script node');
	}
	if (scriptsAfterRetry[0].getAttribute('src') !== 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit&onload=mdInquiryTurnstileReady') {
		fail('retry: fresh script src mismatch: ' + scriptsAfterRetry[0].getAttribute('src'));
	}
	if (statusEl.textContent !== '正在重新加载安全验证...') {
		fail('retry: retrying status text not displayed, got: ' + statusEl.textContent);
	}
	var retryWatchdogs = timers.filter(function (t) { return !t.cleared; });
	if (retryWatchdogs.length !== 1 || retryWatchdogs[0].ms !== 8000) {
		fail('retry: expected a restarted 8000ms watchdog timer, got ' + JSON.stringify(retryWatchdogs));
	}

	// If the retried script errors too, its newly bound error listener immediately restores fallback UI.
	scriptsAfterRetry[0].emit('error');
	var secondRetryBtn = assertFallbackVisible('retry-script-error');
	if (!retryWatchdogs[0].cleared) {
		fail('retry-script-error: restarted watchdog timer was not cleared on second error');
	}
	secondRetryBtn.emit('click');
	var secondRetryWatchdogs = timers.filter(function (t) { return !t.cleared; });
	if (secondRetryWatchdogs.length !== 1 || secondRetryWatchdogs[0].ms !== 8000) {
		fail('second-retry: expected a fresh 8000ms watchdog timer, got ' + JSON.stringify(secondRetryWatchdogs));
	}

	// Simulate fresh script loading cleanly and completing Turnstile callback.
	var capturedOpts = null;
	global.turnstile = {
		render: function (containerEl, opts) {
			capturedOpts = opts;
			containerEl.appendChild(new El('iframe'));
			return 'widget-recovered';
		}
	};
	global.mdInquiryTurnstileReady();
	if (!secondRetryWatchdogs[0].cleared) {
		fail('recovery: watchdog timer was not cleared after widget rendered');
	}
	if (!capturedOpts || typeof capturedOpts.callback !== 'function') {
		fail('recovery: Turnstile did not render after retry');
	}
	if (!statusEl.hasAttribute('hidden')) {
		fail('recovery: retrying status did not hide after widget rendered');
	}
	capturedOpts.callback('recovered-token');
	if (submit.disabled !== false) {
		fail('recovery: submit did not unlock after Turnstile callback');
	}
	if (waLink.classList.contains('md-inquiry-whatsapp--highlighted') || waLink.hasAttribute('data-md-inquiry-fallback-highlight')) {
		fail('recovery: WhatsApp fallback highlight was not cleared');
	}
} else if (scenario === 'watchdog-timeout') {
	activeWatchdogs[0].fn();
	assertFallbackVisible('watchdog-timeout');
} else if (scenario === 'unrendered-widget') {
	activeWatchdogs[0].fn();
	assertFallbackVisible('unrendered-widget');
}

console.log('ok ' + scenario);
TURNSTILE_WATCHDOG;
	}
}
