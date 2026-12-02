<?php
/**
 * The inquiry form's output.
 *
 * @package MetalDivider\Inquiry
 */

declare( strict_types = 1 );

namespace MetalDivider\Inquiry;

/**
 * Renders the inquiry form: the pattern context row, the fields, the
 * stateless anti-spam inputs, and the WhatsApp alternate.
 *
 * The templates own the page (ticket #32): they place this form with the
 * `[md_inquiry_form]` shortcode or the `do_action( 'md_inquiry_form' )` hook,
 * and they style everything through WindPress with the md-inquiry-* class
 * names. This class assembles data and semantics and nothing else — zero
 * inline styles, zero scripts beyond the one behavior file, and no inline
 * script at all: the site's CSP allows no unsafe-inline, so the behavior
 * file reads its configuration from this element's data attribute.
 *
 * The two PDP entries (hero and FAQ, spec 07 as revised by ticket #7) aim
 * their source at the form by writing the three hidden source inputs —
 * `#md-inquiry-source-page`, `#md-inquiry-source-module` and
 * `#md-inquiry-source-button` — before opening it; the defaults below are
 * the spec's PDP vocabulary for a form no entry has re-aimed.
 */
final class Form {

	/**
	 * The shortcode the templates place.
	 */
	public const SHORTCODE = 'md_inquiry_form';

	/**
	 * The script handle of the behavior file.
	 */
	public const SCRIPT = 'md-inquiry';

	/**
	 * The pattern resolver.
	 *
	 * @var Pattern
	 */
	private Pattern $pattern;

	/**
	 * The failed submission's state.
	 *
	 * @var FormState
	 */
	private FormState $state;

	/**
	 * How many forms this request has rendered.
	 *
	 * A page carries several: one in the shared CTA band, one in the footer's
	 * quote dialog, and one per family section that asks for a quote in place.
	 * Every one of them used to print the same element ids, so a page shipped
	 * thirteen duplicated ids four times over — invalid HTML, and a real
	 * breakage: each `<label for>` and every `aria-describedby` resolved to the
	 * first form on the page, so a screen reader announced the wrong field and
	 * clicking a label focused a different form's input.
	 *
	 * Static, not per instance: the uniqueness of the ids on a page cannot depend
	 * on how many Form objects the request happened to build. One instance is
	 * created today, but a second registration or a test that renders twice
	 * would silently start the count over and duplicate every id again.
	 *
	 * @var int
	 */
	private static int $rendered = 0;

	/**
	 * The id suffix of the form being rendered, '' for the first on the page.
	 *
	 * @var string
	 */
	private string $suffix = '';

	/**
	 * One element id, suffixed for every instance after the first.
	 *
	 * Labels, `aria-describedby` references and the runtime's lookups all go
	 * through this, so a page can carry several forms without an id, a `for`
	 * or an error reference ever resolving to a different form's element.
	 *
	 * @param string $base The unsuffixed id.
	 * @return string
	 */
	private function id_of( string $base ): string {
		return $base . $this->suffix;
	}

	/**
	 * Sets up the renderer.
	 *
	 * @param Pattern   $pattern The pattern resolver.
	 * @param FormState $state   The failed submission's state.
	 */
	public function __construct( Pattern $pattern, FormState $state ) {
		$this->pattern = $pattern;
		$this->state   = $state;
	}

	/**
	 * Hooks the form in: the shortcode, the template action and the script.
	 */
	public function register(): void {
		\add_shortcode( self::SHORTCODE, array( $this, 'render_shortcode' ) );
		\add_action( 'md_inquiry_form', array( $this, 'render_action' ), 10, 0 );
		\add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );
	}

	/**
	 * The shortcode entry.
	 *
	 * @param array<string, mixed>|string $atts    The shortcode attributes.
	 * @param string|null                 $content Enclosed content (unused).
	 * @return string The form's markup.
	 */
	public function render_shortcode( $atts = array(), ?string $content = '' ): string {
		unset( $content );
		$atts = \is_array( $atts ) ? $atts : array();
		$atts = \shortcode_atts(
			array(
				'pattern'       => '',
				'source_page'   => '',
				'source_module' => '',
				'source_button' => '',
			),
			$atts,
			self::SHORTCODE
		);
		return $this->render(
			\sanitize_title( $atts['pattern'] ),
			Validator::source_token( $atts['source_page'] ),
			Validator::source_token( $atts['source_module'] ),
			Validator::source_token( $atts['source_button'] )
		);
	}

	/**
	 * The template action entry: `do_action( 'md_inquiry_form' )` echoes the
	 * form with the current post's pattern context.
	 */
	public function render_action(): void {
		echo $this->render( '', '', '', '' ); // phpcs:ignore WordPress.Security.EscapeOutput -- render() returns fully escaped markup.
	}

	/**
	 * Registers the behavior script, for the render step to enqueue where the
	 * form actually appears.
	 */
	public function register_assets(): void {
		$url     = \plugin_dir_url( \dirname( __DIR__ ) . '/md-inquiry.php' );
		$digest  = @\md5_file( \dirname( __DIR__ ) . '/assets/inquiry.js' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a deploy race must fall back to the plugin version, not fatal.
		$version = '' === (string) $digest ? Plugin::VERSION : Plugin::VERSION . '.' . \substr( (string) $digest, 0, 10 );
		\wp_register_script( self::SCRIPT, $url . 'assets/inquiry.js', array(), $version, true );
	}

	/**
	 * Renders the form.
	 *
	 * @param string $pattern_slug   An explicit pattern slug, overriding the current post's context.
	 * @param string $source_page    The source page, or '' for the default.
	 * @param string $source_module  The source module, or '' for the default.
	 * @param string $source_button  The source button, or '' for the default.
	 * @return string The form's markup, fully escaped.
	 */
	public function render( string $pattern_slug = '', string $source_page = '', string $source_module = '', string $source_button = '' ): string {
		$pattern_slug = '' !== $this->state->value( 'pattern_slug' ) ? $this->state->value( 'pattern_slug' ) : $pattern_slug;
		$pattern      = '' !== $pattern_slug ? $this->pattern->resolve( $pattern_slug ) : $this->pattern->from_current_post();
		$source       = $this->source(
			$pattern,
			'' !== $this->state->value( 'source_page' ) ? $this->state->value( 'source_page' ) : $source_page,
			'' !== $this->state->value( 'source_module' ) ? $this->state->value( 'source_module' ) : $source_module,
			'' !== $this->state->value( 'source_button' ) ? $this->state->value( 'source_button' ) : $source_button
		);
		$this->enqueue_assets();

		// The first form on a request keeps the bare ids the PDP hero and FAQ
		// aim at (`#md-inquiry-source-page` and friends); every later instance
		// suffixes them, because HTML ids are unique per document.
		++self::$rendered;
		$suffix       = 1 === self::$rendered ? '' : '-' . (string) self::$rendered;
		$this->suffix = $suffix;

		// A failed submission re-renders the same form with the visitor's values
		// and the failure notice. The behavior file needs to know that this app
		// is the failed one: a page whose only form is the footer's quote dialog
		// re-renders it inside a dialog that is closed again on navigation, so
		// the error message otherwise sits invisible. The marker is a server
		// fact, not something the script has to infer from the notice text.
		$failed = $this->state->has_failed() ? ' data-md-inquiry-failed="1"' : '';
		$out    = '<div class="md-inquiry-app" data-md-inquiry="' . \esc_attr( (string) \wp_json_encode( $this->config_json( $pattern, $source ) ) ) . '"' . $failed . '>';

		$out .= '<div class="md-inquiry">';

		$out        .= '<form class="md-inquiry-form" method="post">';
		$out        .= '<input type="hidden" name="' . \esc_attr( AntiSpam::STAMP_FIELD ) . '" id="' . \esc_attr( $this->id_of( 'md-inquiry-stamp' ) ) . '" value="' . \esc_attr( AntiSpam::generate_stamp() ) . '">';
		$out        .= '<input type="hidden" name="' . \esc_attr( AntiSpam::DWELL_FIELD ) . '" id="' . \esc_attr( $this->id_of( 'md-inquiry-dwell' ) ) . '" value="">';
		$out        .= '<input type="hidden" name="md_inquiry_action" value="submit">';
		$form_locale = '' !== $this->state->value( 'locale' ) ? $this->state->value( 'locale' ) : Locale::current();
		$out        .= '<input type="hidden" name="md_inquiry_locale" id="' . \esc_attr( $this->id_of( 'md-inquiry-locale' ) ) . '" value="' . \esc_attr( $form_locale ) . '">';
		if ( null !== $pattern ) {
			$out .= '<input type="hidden" data-md-inquiry-pattern-input name="md_inquiry_pattern_slug" value="' . \esc_attr( $this->pattern_slug_of( $pattern_slug, $pattern ) ) . '">';
		} else {
			$out .= '<input type="hidden" data-md-inquiry-pattern-input name="md_inquiry_pattern_slug" value="">';
		}
		$out .= '<input type="hidden" name="md_inquiry_quote_intent" value="' . \esc_attr( $this->state->value( 'quote_intent' ) ) . '">';
		$out .= $this->source_input( 'page', $source['page'] );
		$out .= $this->source_input( 'module', $source['module'] );
		$out .= $this->source_input( 'button', $source['button'] );

		$out .= '<div class="md-inquiry-fields">';
		if ( null !== $pattern ) {
			$out .= $this->pattern_row( $pattern );
		} else {
			$out .= $this->empty_pattern_slot();
		}
		$out .= $this->notice_markup();
		$out .= $this->field( 'name', $this->t( 'Name' ), 'text', true, 'name', $this->t( 'Jane Chan' ) );
		$out .= $this->field( 'email', $this->t( 'Email' ), 'email', true, 'email', $this->t( 'jane@studio.com' ) );
		$out .= $this->field( 'phone', $this->t( 'Phone / WhatsApp (optional)' ), 'tel', false, 'tel', $this->t( '+86 130 0000 0000' ) );
		$out .= $this->message_field( null !== $pattern );
		$out .= $this->optional_fields();

		$out .= $this->honeypot();
		$out .= '<p class="md-inquiry-promise">' . \esc_html( $this->t( 'We reply within 1 business day. Your details are used only to answer this inquiry — we do not share them.' ) ) . '</p>';
		$note = null !== $pattern
			? $this->t( 'The WhatsApp button opens a chat pre-filled with your details and this pattern. Choosing WhatsApp does not submit this form.' )
			: $this->t( 'The WhatsApp button opens a chat pre-filled with your details. Choosing WhatsApp does not submit this form.' );
		$out .= '<p class="md-inquiry-note">' . \esc_html( $note ) . '</p>';
		$out .= '</div>';

		$out .= '<div class="md-inquiry-actions">';
		$out .= '<button type="submit" class="md-inquiry-submit">' . \esc_html( $this->t( 'Send inquiry' ) ) . '</button>';
		$out .= '<a class="md-inquiry-whatsapp" href="' . $this->whatsapp_href( WhatsApp::cta_text( $source['module'], $pattern, $source['page'], $form_locale ) ) . '" target="_blank" rel="noopener">' . \esc_html( $this->t( 'Send via WhatsApp instead' ) ) . '</a>';
		$out .= '</div>';
		$out .= '</form>';
		$out .= '</div>';
		$out .= '</div>';
		return $out;
	}

	/**
	 * Enqueues the behavior script for a rendered form.
	 */
	private function enqueue_assets(): void {
		\wp_enqueue_script( self::SCRIPT );
	}

	/**
	 * The pattern context row: the pattern this inquiry is about, assembled
	 * server-side so the customer's belief and the record agree.
	 *
	 * @param array{post_id: int, name: string, code: string, url: string, thumb: string, canonical_slug?: string, name_en?: string} $pattern The pattern context.
	 * @return string
	 */
	private function pattern_row( array $pattern ): string {
		$out = '<figure class="md-inquiry-pattern" data-md-inquiry-pattern-slot>';
		if ( '' !== $pattern['thumb'] ) {
			$out .= '<img data-md-inquiry-pattern-thumb class="md-inquiry-pattern__thumb" src="' . \esc_url( $pattern['thumb'] ) . '" alt="">';
		} else {
			$out .= '<img data-md-inquiry-pattern-thumb class="md-inquiry-pattern__thumb" alt="" hidden>';
		}
		$out .= '<figcaption class="md-inquiry-pattern__caption">';
		$out .= '<span data-md-inquiry-pattern-title class="md-inquiry-pattern__name">' . \esc_html( $pattern['name'] ) . '</span>';
		if ( '' !== $pattern['code'] ) {
			// A SKU that only repeats the name is the same label in caps:
			// printing it put "Agave" twice in the row ("Apiary" then
			// "APIARY"). The text stays in the DOM — the behavior file and the
			// record read it — but the row shows one label; inquiry.css hides
			// [hidden] on this span.
			$repeats = \strtolower( \trim( $pattern['code'] ) ) === \strtolower( \trim( $pattern['name'] ) );
			$out    .= '<span data-md-inquiry-pattern-code class="md-inquiry-pattern__code"' . ( $repeats ? ' hidden' : '' ) . '>' . \esc_html( $pattern['code'] ) . '</span>';
		}
		$out .= '<span data-md-inquiry-pattern-eyebrow class="md-inquiry-pattern__note">' . \esc_html( $this->t( 'This pattern is attached to your inquiry.' ) ) . '</span>';
		$out .= '</figcaption>';
		$out .= '</figure>';
		return $out;
	}

	/**
	 * Hidden pattern context slot rendered when no pattern is initially
	 * attached so the quote modal can populate it dynamically on open-quote.
	 *
	 * @return string
	 */
	private function empty_pattern_slot(): string {
		$out  = '<div class="md-inquiry-pattern" data-md-inquiry-pattern-slot hidden>';
		$out .= '<img class="md-inquiry-pattern__thumb" data-md-inquiry-pattern-thumb alt="" hidden>';
		$out .= '<div class="md-inquiry-pattern__caption">';
		$out .= '<span class="md-inquiry-pattern__note" data-md-inquiry-pattern-eyebrow>' . \esc_html( $this->t( 'Selected pattern' ) ) . '</span>';
		$out .= '<strong class="md-inquiry-pattern__name" data-md-inquiry-pattern-title></strong>';
		$out .= '<span class="md-inquiry-pattern__code" data-md-inquiry-pattern-code hidden></span>';
		$out .= '</div>';
		$out .= '</div>';
		return $out;
	}

	/**
	 * Collapsible group of optional project qualification fields.
	 *
	 * @return string
	 */
	private function optional_fields(): string {
		$open = '';
		foreach ( array( 'company', 'country', 'scope', 'route', 'quantity', 'confirm' ) as $key ) {
			if ( '' !== $this->state->value( $key ) || '' !== $this->state->error( $key ) ) {
				$open = ' open';
				break;
			}
		}
		$out  = '<details class="md-inquiry-optional"' . $open . '>';
		$out .= '<summary class="md-inquiry-optional__summary">' . \esc_html( $this->t( 'Project details (company, country, scope, quantity — optional)' ) ) . '</summary>';
		$out .= '<div class="md-inquiry-optional__body">';
		$out .= $this->field( 'company', $this->t( 'Company (optional)' ), 'text', false, 'organization', $this->t( 'Chan Design Studio' ) );
		$out .= $this->select_field( 'country', $this->t( 'Country (optional)' ), Validator::COUNTRIES, $this->t( 'Select country (optional)' ), false, 'country-name' );
		$out .= $this->select_field( 'scope', $this->t( 'Project scope (optional)' ), Validator::SCOPES, $this->t( 'Select project scope (optional)' ), false, 'off' );
		$out .= $this->select_field( 'route', $this->t( 'Inquiry route (optional)' ), Validator::ROUTES, $this->t( 'Select inquiry route (optional)' ), false, 'off' );
		$out .= $this->select_field( 'quantity', $this->t( 'Estimated quantity (optional)' ), Validator::QUANTITIES, $this->t( 'Select quantity range (optional)' ), false, 'off' );
		$out .= $this->confirm_field();
		$out .= '</div>';
		$out .= '</details>';
		return $out;
	}

	/**
	 * One select, repopulated and error-flagged from the failed state.
	 *
	 * A `<select>` rather than a text input because both sides already own a
	 * fixed list: the validator accepts only a member of it, so a free-text
	 * box would let a visitor submit something the record rejects. The
	 * options are printed from the same constant the validator checks.
	 *
	 * @param string             $key          The field key.
	 * @param string             $label        The field's label.
	 * @param array<int, string> $options The permitted values.
	 * @param string             $placeholder  The empty first option.
	 * @param bool               $required     Whether the field is required.
	 * @param string             $autocomplete The autocomplete token.
	 * @return string
	 */
	private function select_field( string $key, string $label, array $options, string $placeholder, bool $required, string $autocomplete ): string {
		$value   = $this->state->value( $key );
		$error   = $this->state->error( $key );
		$invalid = '' !== $error ? ' md-inquiry-field--invalid' : '';

		$out  = '<p class="md-inquiry-field' . $invalid . '">';
		$out .= '<label class="md-inquiry-field__label" for="' . \esc_attr( $this->id_of( 'md-inquiry-' . $key ) ) . '">' . \esc_html( $label ) . '</label>';
		$out .= '<select class="md-inquiry-field__input md-inquiry-field__select" id="' . \esc_attr( $this->id_of( 'md-inquiry-' . $key ) ) . '" name="md_inquiry_' . \esc_attr( $key ) . '" autocomplete="' . \esc_attr( $autocomplete ) . '"' . ( $required ? ' required' : '' ) . $this->invalid_attrs( $key, $error ) . '>';
		$out .= '<option value="">' . \esc_html( $placeholder ) . '</option>';
		foreach ( $options as $option ) {
			$out .= '<option value="' . \esc_attr( $option ) . '"' . ( $value === $option ? ' selected' : '' ) . '>' . \esc_html( Translations::option_label( $option ) ) . '</option>';
		}
		$out .= '</select>';
		$out .= $this->error_span( $key, $error );
		$out .= '</p>';
		return $out;
	}

	/**
	 * One input field, repopulated and error-flagged from the failed state.
	 *
	 * @param string $key         The field's key.
	 * @param string $label       The field's label.
	 * @param string $type        The input type.
	 * @param bool   $required    Whether the field is required.
	 * @param string $autocomplete The autocomplete token.
	 * @param string $placeholder The field's placeholder.
	 * @return string
	 */
	private function field( string $key, string $label, string $type, bool $required, string $autocomplete, string $placeholder ): string {
		$value   = $this->state->value( $key );
		$error   = $this->state->error( $key );
		$invalid = '' !== $error ? ' md-inquiry-field--invalid' : '';
		$max     = (string) match ( $key ) {
			'email'   => Validator::EMAIL_MAX,
			'company' => Validator::COMPANY_MAX,
			'phone'   => Validator::PHONE_MAX,
			default   => Validator::NAME_MAX,
		};

		// The phone row carries a modifier like the message row does: in the
		// two-column closing cards its half-width cell left an empty cell beside
		// it, so the form's right edge was ragged. The stylesheet gives
		// --phone the full row; the class keeps that a semantic hook rather
		// than a selector on the input's name.
		$modifier = 'phone' === $key ? ' md-inquiry-field--phone' : '';

		$out  = '<p class="md-inquiry-field' . $modifier . $invalid . '">';
		$out .= '<label class="md-inquiry-field__label" for="' . \esc_attr( $this->id_of( 'md-inquiry-' . $key ) ) . '">' . \esc_html( $label ) . '</label>';
		$out .= '<input class="md-inquiry-field__input" type="' . \esc_attr( $type ) . '" id="' . \esc_attr( $this->id_of( 'md-inquiry-' . $key ) ) . '" name="md_inquiry_' . \esc_attr( $key ) . '" value="' . \esc_attr( $value ) . '" maxlength="' . \esc_attr( $max ) . '" autocomplete="' . \esc_attr( $autocomplete ) . '" placeholder="' . \esc_attr( $placeholder ) . '"' . ( $required ? ' required' : '' ) . $this->invalid_attrs( $key, $error ) . '>';
		$out .= $this->error_span( $key, $error );
		$out .= '</p>';
		return $out;
	}

	/**
	 * The message field: optional beside a pattern, required without one.
	 *
	 * @param bool $has_pattern Whether a pattern context is attached.
	 * @return string
	 */
	private function message_field( bool $has_pattern ): string {
		$value   = $this->state->value( 'message' );
		$error   = $this->state->error( 'message' );
		$invalid = '' !== $error ? ' md-inquiry-field--invalid' : '';
		$label   = $has_pattern
			? $this->t( 'Message (optional — the pattern is already attached)' )
			: $this->t( 'Message' );

		// The placeholder is the one line of guidance the textarea had none of:
		// every neighbouring input carries one, and the label alone ("Message")
		// left the highest-intent field on the form asking for nothing in
		// particular. It names what a useful brief contains, not a format.
		$placeholder = \esc_attr( $this->t( 'Dimensions, panel count, indoor or outdoor application, finish preference...' ) );

		$out  = '<p class="md-inquiry-field md-inquiry-field--message' . $invalid . '">';
		$out .= '<label class="md-inquiry-field__label" for="' . \esc_attr( $this->id_of( 'md-inquiry-message' ) ) . '">' . \esc_html( $label ) . '</label>';
		$out .= '<textarea class="md-inquiry-field__input" id="' . \esc_attr( $this->id_of( 'md-inquiry-message' ) ) . '" name="md_inquiry_message" maxlength="' . \esc_attr( (string) Validator::MESSAGE_MAX ) . '" rows="5" placeholder="' . $placeholder . '"' . ( $has_pattern ? '' : ' required' ) . $this->invalid_attrs( 'message', $error, $this->id_of( 'md-inquiry-message-hint' ) ) . '>' . \esc_textarea( $value ) . '</textarea>';
		// The pages ask for drawings by name ("Send your DXF, DWG, or PDF"), so
		// the form has to say how a drawing reaches us. It cannot take a file:
		// there is no file input and no upload handler, and the old shop's
		// panel form had both. Until that exists, the honest instruction is the
		// reply — which is also how the internal mail already frames it
		// ("attaching them to your reply helps us quote faster").
		$out .= '<span class="md-inquiry-field__hint" id="' . \esc_attr( $this->id_of( 'md-inquiry-message-hint' ) ) . '">'
			. \esc_html( $this->t( 'Quantities, dimensions, timeline, finish preferences — anything you already have. Have a drawing, DXF, DWG or PDF? Send it in reply to the confirmation email and it reaches the same engineer.' ) )
			. '</span>';
		$out .= $this->error_span( 'message', $error );
		$out .= '</p>';
		return $out;
	}


	/**
	 * The form-level notice. Always rendered, so a failure has a live region
	 * to write into. Empty until a submission fails, and the stylesheet
	 * collapses that empty state so it does not add a band above the fields.
	 *
	 * @return string
	 */
	private function notice_markup(): string {
		$class = 'md-inquiry-notice';
		$text  = '';
		if ( $this->state->has_failed() ) {
			$class .= ' md-inquiry-notice--error';
			$text   = \esc_html( $this->notice( $this->state->notice_key() ) );
		}
		return '<div class="' . \esc_attr( $class ) . '" role="alert" aria-live="polite">' . $text . '</div>';
	}

	/**
	 * The required confirmation that this inquiry is for an architectural or
	 * commercial project. It sits before the honeypot.
	 *
	 * @return string
	 */
	private function confirm_field(): string {
		$error   = $this->state->error( 'confirm' );
		$checked = '1' === $this->state->value( 'confirm' ) ? ' checked' : '';
		$invalid = '' !== $error ? ' md-inquiry-field--invalid' : '';
		$id      = $this->id_of( 'md-inquiry-confirm' );

		$out  = '<p class="md-inquiry-field md-inquiry-field--confirm' . $invalid . '">';
		$out .= '<label class="md-inquiry-confirm" for="' . \esc_attr( $id ) . '">';
		$out .= '<input class="md-inquiry-confirm__input" type="checkbox" id="' . \esc_attr( $id ) . '" name="md_inquiry_confirm" value="1"' . $checked . $this->invalid_attrs( 'confirm', $error ) . '>';
		$out .= '<span class="md-inquiry-confirm__text">' . \esc_html( $this->t( 'I confirm this inquiry is for an architectural or commercial project. (optional)' ) ) . '</span>';
		$out .= '</label>';
		$out .= $this->error_span( 'confirm', $error );
		$out .= '</p>';
		return $out;
	}

	/**
	 * A wa.me href that keeps the prefilled text's line breaks.
	 *
	 * WordPress deletes %0A and %0D inside esc_url(). Passing the whole URL
	 * through it glues the Ref line onto the greeting. Escape the base, then
	 * append the already-encoded text.
	 *
	 * @param string $text The prefilled message.
	 * @return string
	 */
	private function whatsapp_href( string $text ): string {
		return \esc_url( 'https://wa.me/' . WhatsApp::NUMBER ) . '?text=' . \rawurlencode( $text );
	}

	/**
	 * Attributes that mark a control invalid and point at its description.
	 *
	 * @param string $key               The field key.
	 * @param string $error             The field's error, or ''.
	 * @param string $extra_describedby An id that always describes the control, such as a hint.
	 * @return string
	 */
	private function invalid_attrs( string $key, string $error, string $extra_describedby = '' ): string {
		$ids   = array();
		$attrs = '';
		if ( '' !== $extra_describedby ) {
			$ids[] = $extra_describedby;
		}
		if ( '' !== $error ) {
			$attrs .= ' aria-invalid="true"';
			$ids[]  = $this->id_of( 'md-inquiry-' . $key . '-error' );
		}
		if ( array() !== $ids ) {
			$attrs .= ' aria-describedby="' . \esc_attr( implode( ' ', $ids ) ) . '"';
		}
		return $attrs;
	}

	/**
	 * A field error, associated by id and announced as an alert.
	 *
	 * @param string $key   The field key.
	 * @param string $error The error, or '' when the field is clean.
	 * @return string
	 */
	private function error_span( string $key, string $error ): string {
		if ( '' === $error ) {
			return '';
		}
		return '<span class="md-inquiry-field__error" id="' . \esc_attr( $this->id_of( 'md-inquiry-' . $key . '-error' ) ) . '" role="alert">' . \esc_html( $error ) . '</span>';
	}

	/**
	 * Dual honeypot traps: fields no customer ever sees filled, and no bot can
	 * resist. The template's stylesheet hides the container; without styles it
	 * shows an honest "leave this field empty" label.
	 *
	 * @return string
	 */
	private function honeypot(): string {
		$website_id = $this->id_of( 'md-inquiry-website' );
		$fax_id     = $this->id_of( 'md-inquiry-hp-fax' );
		$label      = \esc_html( $this->t( 'Leave this field empty' ) );

		$out  = '<p class="md-inquiry-honeypot" aria-hidden="true">';
		$out .= '<label class="md-inquiry-field__label" for="' . \esc_attr( $website_id ) . '">' . $label . '</label>';
		$out .= '<input class="md-inquiry-field__input" type="text" id="' . \esc_attr( $website_id ) . '" name="' . \esc_attr( AntiSpam::HONEYPOT_PRIMARY ) . '" autocomplete="off" tabindex="-1">';
		$out .= '<label class="md-inquiry-field__label" for="' . \esc_attr( $fax_id ) . '">' . $label . '</label>';
		$out .= '<input class="md-inquiry-field__input" type="text" id="' . \esc_attr( $fax_id ) . '" name="' . \esc_attr( AntiSpam::HONEYPOT_SECONDARY ) . '" autocomplete="off" tabindex="-1">';
		$out .= '</p>';
		return $out;
	}

	/**
	 * One hidden source input, named for the POST handler and id'd for the
	 * template's entry-point buttons to re-aim.
	 *
	 * @param string $part  The source part: page, module or button.
	 * @param string $value The part's value.
	 * @return string
	 */
	private function source_input( string $part, string $value ): string {
		return '<input type="hidden" class="md-inquiry-source" id="' . \esc_attr( $this->id_of( 'md-inquiry-source-' . $part ) ) . '" name="md_inquiry_source_' . \esc_attr( $part ) . '" value="' . \esc_attr( $value ) . '">';
	}

	/**
	 * The resolved source triple: the shortcode's explicit values, else the
	 * spec's PDP vocabulary, with the page falling back to the current post's
	 * slug off a pattern page.
	 *
	 * @param array{post_id: int, name: string, code: string, url: string, thumb: string, canonical_slug?: string, name_en?: string}|null $pattern The pattern context.
	 * @param string                                                                                                                      $page    The explicit page.
	 * @param string                                                                                                                      $module  The explicit module.
	 * @param string                                                                                                                      $button  The explicit button.
	 * @return array{page: string, module: string, button: string}
	 */
	private function source( ?array $pattern, string $page, string $module, string $button ): array {
		if ( '' === $page ) {
			$page = null !== $pattern ? 'pattern-pdp' : $this->current_page_slug();
		}
		return array(
			'page'   => Validator::source_token( $page ),
			'module' => Validator::source_token( '' !== $module ? $module : 'pattern-actions' ),
			'button' => Validator::source_token( '' !== $button ? $button : 'request_quote' ),
		);
	}

	/**
	 * The current post's slug, as a source page.
	 *
	 * @return string
	 */
	private function current_page_slug(): string {
		if ( isset( $GLOBALS['wp_query'] ) && \is_object( $GLOBALS['wp_query'] ) ) {
			if ( \method_exists( $GLOBALS['wp_query'], 'is_post_type_archive' ) && $GLOBALS['wp_query']->is_post_type_archive( 'product' ) ) {
				return 'patterns';
			}
			if ( \method_exists( $GLOBALS['wp_query'], 'is_tax' ) && $GLOBALS['wp_query']->is_tax( 'product_cat' ) && \method_exists( $GLOBALS['wp_query'], 'get_queried_object' ) ) {
				$term = $GLOBALS['wp_query']->get_queried_object();
				if ( \is_object( $term ) && isset( $term->term_id ) ) {
					// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WooCommerce.Commenting.CommentHooks.MissingHookComment -- WPML public filter.
					$en_term_id = (int) \apply_filters( 'wpml_object_id', (int) $term->term_id, 'product_cat', true, 'en' );
					if ( $en_term_id > 0 && $en_term_id !== (int) $term->term_id && \function_exists( 'get_term' ) ) {
						$en_term = \get_term( $en_term_id, 'product_cat' );
						if ( \is_object( $en_term ) && isset( $en_term->slug ) && \is_string( $en_term->slug ) && '' !== $en_term->slug ) {
							return $en_term->slug;
						}
					}
				}
				if ( \is_object( $term ) && isset( $term->slug ) && \is_string( $term->slug ) && '' !== $term->slug ) {
					return $term->slug;
				}
				return 'pattern-category';
			}
			if ( \method_exists( $GLOBALS['wp_query'], 'is_singular' ) && ! $GLOBALS['wp_query']->is_singular() ) {
				return 'inquiry';
			}
		}
		$post = \get_post();
		if ( $post instanceof \WP_Post && 0 !== $post->ID ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WooCommerce.Commenting.CommentHooks.MissingHookComment -- WPML public filter.
			$en_post_id = (int) \apply_filters( 'wpml_object_id', $post->ID, $post->post_type, true, 'en' );
			if ( $en_post_id > 0 && $en_post_id !== $post->ID && \function_exists( 'get_post_field' ) ) {
				$en_slug = (string) \get_post_field( 'post_name', $en_post_id );
				if ( '' !== $en_slug ) {
					return $en_slug;
				}
			}
			return '' !== $post->post_name ? $post->post_name : 'inquiry';
		}
		return 'inquiry';
	}

	/**
	 * The pattern slug the hidden field carries.
	 *
	 * @param string                                                                                                                 $explicit The shortcode's explicit slug.
	 * @param array{post_id: int, name: string, code: string, url: string, thumb: string, canonical_slug?: string, name_en?: string} $pattern  The resolved pattern.
	 * @return string
	 */
	private function pattern_slug_of( string $explicit, array $pattern ): string {
		if ( '' !== $explicit ) {
			return $explicit;
		}
		if ( isset( $pattern['canonical_slug'] ) && '' !== $pattern['canonical_slug'] ) {
			return $pattern['canonical_slug'];
		}
		return (string) \get_post_field( 'post_name', $pattern['post_id'] );
	}

	/**
	 * The behavior file's configuration, as the data attribute carries it.
	 *
	 * @param array{post_id: int, name: string, code: string, url: string, thumb: string, canonical_slug?: string, name_en?: string}|null $pattern The pattern context.
	 * @param array{page: string, module: string, button: string}                                                                         $source  The source triple.
	 * @return array<string, mixed>
	 */
	private function config_json( ?array $pattern, array $source ): array {
		$locale = Locale::current();
		$i18n   = array(
			'errorName'          => $this->t( 'Please enter your name.' ),
			'errorEmail'         => $this->t( 'Please enter a valid email address.' ),
			'errorCountry'       => $this->t( 'Please choose your country.' ),
			'errorScope'         => $this->t( 'Please choose the project scope.' ),
			'errorRoute'         => $this->t( 'Please choose an inquiry route.' ),
			'errorQuantity'      => $this->t( 'Please choose a quantity range.' ),
			'errorMessage'       => $this->t( 'Please add a short message.' ),
			'errorConfirm'       => $this->t( 'Please confirm this inquiry is for an architectural or commercial project.' ),
			'errorSummary'       => $this->t( 'Please complete the highlighted fields.' ),
			'modalTitleWithCode' => $this->t( 'Request a quote · %s' ),
			'defaultModalTitle'  => $this->t( 'Request a quote' ),
			'selectedPattern'    => $this->t( 'Selected pattern' ),
			'selectedRequest'    => $this->t( 'Selected request' ),
			'fieldFallback'      => $this->t( 'Please complete this field.' ),
			'waGreeting'         => $this->t( 'Hi, I\'m %s%s.' ),
			'waInquiryPrefix'    => $this->t( 'Inquiry: ' ),
			'waDefaultIntro'     => 'en' === $locale
				? $this->t( 'Hi Metal Divider, I\'d like to discuss a stainless steel screen project.' )
				: Translations::translate( WhatsApp::GREETING, $locale ),
		);

		if ( null !== $pattern || 'en' !== $locale ) {
			$i18n['waPatternIntro'] = $this->t( 'I\'d like a quote for this pattern:' );
		}

		if ( 'en' !== $locale ) {
			$i18n['waPatternQuoteFmt'] = Translations::translate( "Hi Metal Divider, I'd like a quote for the %s pattern.", $locale );
			$i18n['intentLabels']      = Translations::intent_labels( $locale );
		}

		return array(
			'waNumber' => WhatsApp::NUMBER,
			'pattern'  => null === $pattern ? null : array(
				'name' => $pattern['name'],
				'code' => $pattern['code'],
			),
			'source'   => $source,
			'i18n'     => $i18n,
		);
	}

	/**
	 * Translates a form string deterministically for non-English locales while
	 * keeping WordPress gettext passthrough on English.
	 *
	 * @param string $text The source English string.
	 * @return string
	 */
	private function t( string $text ): string {
		$locale = Locale::current();
		if ( 'en' !== $locale ) {
			return Translations::translate( $text, $locale );
		}
		// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText -- deterministic lookup over fixed form strings.
		return \__( $text, 'md-inquiry' );
	}

	/**
	 * A failure notice's wording, by its key.
	 *
	 * @param string $key The notice key.
	 * @return string
	 */
	private function notice( string $key ): string {
		return match ( $key ) {
			'rate_limited' => $this->t( 'You\'re sending inquiries too quickly. Please wait a few minutes and try again.' ),
			'nonce'        => $this->t( 'Your form session expired. Please reload the page and try again.' ),
			'spam'         => $this->t( 'We could not accept this submission. If this keeps happening, reach us on WhatsApp or by email.' ),
			'storage'      => $this->t( 'Your inquiry could not be saved right now. Please try again, or reach us on WhatsApp or by email.' ),
			default        => $this->t( 'Please complete the highlighted fields.' ),
		};
	}
}
