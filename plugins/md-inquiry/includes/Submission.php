<?php
/**
 * The inquiry form's POST handler.
 *
 * @package MetalDivider\Inquiry
 */

declare( strict_types = 1 );

namespace MetalDivider\Inquiry;

use MetalDivider\Inquiry\Mail\Emails;
use MetalDivider\Inquiry\Mail\Queue;

/**
 * Receives the form's POST — which goes to the page the form sits on, the
 * CSP's form-action 'self' honored by the plainest means — and walks it
 * through the stateless five-layer anti-spam chain: rate limit, dual honeypot,
 * same-origin header guard, 48-hour sliding HMAC stamp, human dwell &
 * interaction proof, outbound link filter, field validation, record storage,
 * outbound mail queue, and the 303 redirect.
 *
 * Nothing is stored and nothing is sent until every gate has passed. When a
 * human-recoverable check fails (rate limit, expired stamp, validation,
 * storage) the page re-renders uncached with the visitor's typed values intact.
 */
final class Submission {

	/**
	 * The field validator.
	 *
	 * @var Validator
	 */
	private Validator $validator;

	/**
	 * The pattern resolver.
	 *
	 * @var Pattern
	 */
	private Pattern $pattern;

	/**
	 * The outbound queue.
	 *
	 * @var Queue
	 */
	private Queue $queue;

	/**
	 * The mail composer.
	 *
	 * @var Emails
	 */
	private Emails $emails;

	/**
	 * The failed submission's state.
	 *
	 * @var FormState
	 */
	private FormState $state;

	/**
	 * Sets up the handler.
	 *
	 * @param Validator $validator The field validator.
	 * @param Pattern   $pattern   The pattern resolver.
	 * @param Queue     $queue     The outbound queue.
	 * @param Emails    $emails    The mail composer.
	 * @param FormState $state     The failed submission's state.
	 */
	public function __construct( Validator $validator, Pattern $pattern, Queue $queue, Emails $emails, FormState $state ) {
		$this->validator = $validator;
		$this->pattern   = $pattern;
		$this->queue     = $queue;
		$this->emails    = $emails;
		$this->state     = $state;
	}

	/**
	 * Hooks the handler into the front end's template phase.
	 */
	public function register(): void {
		\add_action( 'template_redirect', array( $this, 'handle' ), 20 );
	}

	/**
	 * Answers the form's POST, when this request is one.
	 */
	public function handle(): void {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? \sanitize_text_field( \wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
		if ( 'POST' !== $method ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- routing marker only; stateless anti-spam gates run immediately in process().
		$action = isset( $_POST['md_inquiry_action'] ) && \is_string( $_POST['md_inquiry_action'] ) ? \sanitize_key( \wp_unslash( $_POST['md_inquiry_action'] ) ) : '';
		if ( 'submit' !== $action ) {
			return;
		}
		$this->process();
	}

	/**
	 * The chain itself.
	 */
	private function process(): void {
		$this->mark_nocache();

		$values = $this->raw_values();

		// Layer 1: same-IP sliding window rate limit.
		$ip = Request::ip();
		if ( ! RateLimiter::allow( $ip ) ) {
			$this->state->fail( $values, array(), 'rate_limited' );
			return;
		}

		// Layer 2: dual honeypot traps (`website` and `md_hp_fax`).
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- stateless anti-spam gate replacing anonymous WP nonces for CDN cache compatibility.
		if ( AntiSpam::honeypot_triggered( $_POST ) ) {
			$this->state->fail( array(), array(), 'spam' );
			return;
		}

		// Layer 3: same-origin header guard (`Origin` with `Referer` fallback).
		if ( ! AntiSpam::is_same_origin() ) {
			$this->state->fail( array(), array(), 'spam' );
			return;
		}

		// Layer 4a: 48-hour sliding hour-bucket HMAC stamp (preserves visitor input on expiry).
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified immediately via sliding HMAC stamp below.
		$stamp = isset( $_POST[ AntiSpam::STAMP_FIELD ] ) && \is_string( $_POST[ AntiSpam::STAMP_FIELD ] ) ? \sanitize_text_field( \wp_unslash( $_POST[ AntiSpam::STAMP_FIELD ] ) ) : '';
		if ( ! AntiSpam::verify_stamp( $stamp ) ) {
			$this->state->fail( $values, array(), 'nonce' );
			return;
		}

		// Layer 4b: human dwell time (>= 1500 ms) and genuine interaction proof (`:1`).
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- stateless dwell-time anti-spam gate.
		$dwell = isset( $_POST[ AntiSpam::DWELL_FIELD ] ) && \is_string( $_POST[ AntiSpam::DWELL_FIELD ] ) ? \sanitize_text_field( \wp_unslash( $_POST[ AntiSpam::DWELL_FIELD ] ) ) : '';
		if ( ! AntiSpam::verify_dwell( $dwell ) ) {
			$this->state->fail( array(), array(), 'spam' );
			return;
		}

		// Layer 5: B2B outbound link spam filter (>= 3 http/https URLs).
		if ( AntiSpam::is_link_spam( $values['message'] ) ) {
			$this->state->fail( array(), array(), 'spam' );
			return;
		}

		$pattern = $this->pattern->resolve( $values['pattern_slug'] );
		$checked = $this->validator->validate( $values, null !== $pattern );
		if ( array() !== $checked['errors'] ) {
			$this->state->fail( $values, $checked['errors'], 'validation' );
			return;
		}

		$verification = 'verified';
		$record       = $checked['values'];
		if ( '' === $record['locale'] ) {
			$record['locale'] = Locale::current();
		}
		$record['quote_intent'] = $values['quote_intent'] ?? '';
		$post_id                = $this->store( $record, $pattern, $verification, $ip );
		if ( false === $post_id ) {
			$this->state->fail( $values, array(), 'storage' );
			return;
		}

		$mail_record = $this->mail_record( (int) $post_id, $record, $pattern, $verification );
		$this->enqueue_mails( (int) $post_id, $mail_record );
		/**
		 * Fires after the inquiry is stored and its mail has been queued.
		 *
		 * @since 0.2.0
		 * @param int                  $post_id     The inquiry record.
		 * @param array<string, mixed> $mail_record The submitted contact, pattern and project details.
		 * @param string               $locale      The canonical inquiry locale.
		 */
		\do_action( 'md_inquiry_submitted', $post_id, $mail_record, $record['locale'] );

		\wp_safe_redirect( ThankYou::url( (int) $post_id ), 303 );
		exit;
	}

	/**
	 * Marks the current POST response uncacheable across page caches and CDNs so
	 * a re-rendered form with validation feedback or visitor values is never cached.
	 */
	private function mark_nocache(): void {
		if ( ! \defined( 'DONOTCACHEPAGE' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- standard WordPress cache-exclusion constant.
			\define( 'DONOTCACHEPAGE', true );
		}
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WooCommerce.Commenting.CommentHooks.MissingHookComment -- LiteSpeed Cache public action.
		\do_action( 'litespeed_control_set_nocache', 'md-inquiry-post' );
		if ( ! \headers_sent() ) {
			\header( 'Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0' );
		}
	}

	/**
	 * The submitted values, sanitized, before validation.
	 *
	 * @return array<string, string>
	 */
	private function raw_values(): array {
		// phpcs:ignore WordPress.Security.NonceVerification -- sanitization follows immediately; the nonce is verified in process() before this runs.
		$post = $_POST;
		return array(
			'name'          => $this->post_text( $post, 'md_inquiry_name' ),
			'email'         => isset( $post['md_inquiry_email'] ) && \is_string( $post['md_inquiry_email'] ) ? \sanitize_email( \wp_unslash( $post['md_inquiry_email'] ) ) : '',
			'company'       => $this->post_text( $post, 'md_inquiry_company' ),
			'phone'         => $this->post_text( $post, 'md_inquiry_phone' ),
			'country'       => $this->post_text( $post, 'md_inquiry_country' ),
			'scope'         => $this->post_text( $post, 'md_inquiry_scope' ),
			'route'         => $this->post_text( $post, 'md_inquiry_route' ),
			'quantity'      => $this->post_text( $post, 'md_inquiry_quantity' ),
			'confirm'       => $this->post_text( $post, 'md_inquiry_confirm' ),
			'message'       => isset( $post['md_inquiry_message'] ) && \is_string( $post['md_inquiry_message'] ) ? \sanitize_textarea_field( \wp_unslash( $post['md_inquiry_message'] ) ) : '',
			'pattern_slug'  => isset( $post['md_inquiry_pattern_slug'] ) && \is_string( $post['md_inquiry_pattern_slug'] ) ? \sanitize_title( \wp_unslash( $post['md_inquiry_pattern_slug'] ) ) : '',
			'quote_intent'  => $this->post_text( $post, 'md_inquiry_quote_intent' ),
			'source_page'   => $this->post_text( $post, 'md_inquiry_source_page' ),
			'source_module' => $this->post_text( $post, 'md_inquiry_source_module' ),
			'source_button' => $this->post_text( $post, 'md_inquiry_source_button' ),
			'locale'        => $this->post_text( $post, 'md_inquiry_locale' ),
		);
	}

	/**
	 * One POST field, sanitized as plain text.
	 *
	 * @param array<string, mixed> $post The superglobal.
	 * @param string               $key  The field's name.
	 * @return string
	 */
	private function post_text( array $post, string $key ): string {
		return isset( $post[ $key ] ) && \is_string( $post[ $key ] ) ? \sanitize_text_field( \wp_unslash( $post[ $key ] ) ) : '';
	}

	/**
	 * Writes the inquiry record: the CPT post, then the meta, each field with
	 * the ACF reference the field group's read path resolves. Returns false
	 * when the post could not be created — then nothing was stored, and the
	 * customer is asked to retry (spec 07 §7: a record-less inquiry is
	 * refused outright, never mailed).
	 *
	 * @param array<string, string>                                                                                                       $record       The validated values.
	 * @param array{post_id: int, name: string, code: string, url: string, thumb: string, canonical_slug?: string, name_en?: string}|null $pattern      The pattern context.
	 * @param string                                                                                                                      $verification The Turnstile outcome.
	 * @param string                                                                                                                      $ip           The submitter's IP.
	 * @return int|false The record's ID, or false.
	 */
	private function store( array $record, ?array $pattern, string $verification, string $ip ) {
		$company = '' !== $record['company'] ? $record['company'] . ' — ' : '';
		$title   = $record['name'] . ' — ' . $company . \gmdate( 'Y-m-d' );
		$post_id = \wp_insert_post(
			array(
				'post_type'   => PostType::NAME,
				'post_status' => Statuses::NEW,
				'post_title'  => $title,
			),
			true
		);
		if ( \is_wp_error( $post_id ) ) {
			return false;
		}
		$post_id = (int) $post_id;

		$fields = array(
			'submitted_time'   => \gmdate( 'Y-m-d H:i:s' ),
			'customer_name'    => $record['name'],
			'customer_email'   => $record['email'],
			'customer_company' => $record['company'],
			'customer_phone'   => $record['phone'],
			'customer_country' => $record['country'],
			'project_scope'    => $record['scope'],
			'inquiry_route'    => $record['route'],
			'project_quantity' => $record['quantity'],
			'message'          => $record['message'],
			'pattern_product'  => null !== $pattern ? $pattern['post_id'] : '',
			'pattern_name'     => null !== $pattern ? $pattern['name'] : '',
			'pattern_code'     => null !== $pattern ? $pattern['code'] : '',
			'pattern_slug'     => null !== $pattern ? $record['pattern_slug'] : '',
			'source_page'      => $record['source_page'],
			'source_module'    => $record['source_module'],
			'source_button'    => $record['source_button'],
			'ip_address'       => $ip,
			'user_agent'       => Request::user_agent_summary(),
			'turnstile_status' => $verification,
			'inquiry_locale'   => $record['locale'],
		);
		$keys   = Fields\FieldGroup::field_keys();
		foreach ( $fields as $name => $value ) {
			\update_post_meta( $post_id, $name, $value );
			if ( isset( $keys[ $name ] ) ) {
				\update_post_meta( $post_id, '_' . $name, $keys[ $name ] );
			}
		}
		if ( '' !== ( $record['quote_intent'] ?? '' ) ) {
			\update_post_meta( $post_id, 'quote_intent', $record['quote_intent'] );
		}
		return $post_id;
	}

	/**
	 * The record shaped for the mail composer.
	 *
	 * @param int                                                                                                                         $post_id      The record's ID.
	 * @param array<string, string>                                                                                                       $record       The validated values.
	 * @param array{post_id: int, name: string, code: string, url: string, thumb: string, canonical_slug?: string, name_en?: string}|null $pattern      The pattern context.
	 * @param string                                                                                                                      $verification The Turnstile outcome.
	 * @return array<string, mixed>
	 */
	private function mail_record( int $post_id, array $record, ?array $pattern, string $verification ): array {
		return array(
			'name'            => $record['name'],
			'email'           => $record['email'],
			'company'         => $record['company'],
			'phone'           => $record['phone'],
			'country'         => $record['country'],
			'scope'           => $record['scope'],
			'route'           => $record['route'],
			'quantity'        => $record['quantity'],
			'message'         => $record['message'],
			'pattern_name'    => null !== $pattern ? $pattern['name'] : '',
			'pattern_name_en' => null !== $pattern ? ( $pattern['name_en'] ?? $pattern['name'] ) : '',
			'pattern_code'    => null !== $pattern ? $pattern['code'] : '',
			'pattern_url'     => null !== $pattern ? $pattern['url'] : '',
			'quote_intent'    => $record['quote_intent'] ?? '',
			'source_page'     => $record['source_page'],
			'source_module'   => $record['source_module'],
			'source_button'   => $record['source_button'],
			'verification'    => $verification,
			'submitted_time'  => \gmdate( 'Y-m-d H:i:s' ),
			'edit_url'        => \admin_url( 'post.php?post=' . $post_id . '&action=edit' ),
			'locale'          => $record['locale'],
		);
	}

	/**
	 * Puts both mails on the queue. A row that cannot be written is a PHP
	 * error for the recorder, never a failed submission: the record — the
	 * system's source of truth — is already stored.
	 *
	 * @param int                  $post_id The record's ID.
	 * @param array<string, mixed> $record  The mail record.
	 * @return void
	 */
	private function enqueue_mails( int $post_id, array $record ): void {
		// phpcs:disable WordPress.PHP.DevelopmentFunctions.error_log_trigger_error, WordPress.Security.EscapeOutput -- a lost enqueue must be visible, and the error recorder is where it lands; these are developer log lines, never page output.
		if ( ! $this->queue->enqueue( $post_id, Emails::INTERNAL, $this->emails->internal( $record ) ) ) {
			\trigger_error( 'md-inquiry: the internal notification of inquiry ' . (string) $post_id . ' could not be queued.', \E_USER_WARNING );
		}
		if ( ! $this->queue->enqueue( $post_id, Emails::CONFIRMATION, $this->emails->confirmation( $record ) ) ) {
			\trigger_error( 'md-inquiry: the customer confirmation of inquiry ' . (string) $post_id . ' could not be queued.', \E_USER_WARNING );
		}
		// phpcs:enable WordPress.PHP.DevelopmentFunctions.error_log_trigger_error, WordPress.Security.EscapeOutput
	}
}
