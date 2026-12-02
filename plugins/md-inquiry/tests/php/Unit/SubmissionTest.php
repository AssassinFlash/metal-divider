<?php
/**
 * Tests for the inquiry form's POST handler.
 *
 * @package MetalDivider\Inquiry
 */

declare( strict_types = 1 );

namespace MetalDivider\Inquiry\Tests\Unit;

use MetalDivider\Inquiry\AntiSpam;
use MetalDivider\Inquiry\Config;
use MetalDivider\Inquiry\FormState;
use MetalDivider\Inquiry\Mail\Emails;
use MetalDivider\Inquiry\Mail\Queue;
use MetalDivider\Inquiry\Pattern;
use MetalDivider\Inquiry\Submission;
use MetalDivider\Inquiry\Tests\Support\TheRedirect;
use MetalDivider\Inquiry\Tests\TestCase;
use MetalDivider\Inquiry\Validator;
use WP_Mock;

/**
 * The chain's order, gate by gate: nocache headers, Layer 1 rate limit,
 * Layer 2 dual honeypot, Layer 3 same-origin guard, Layer 4a 48-hour sliding
 * HMAC stamp, Layer 4b dwell + interaction proof, Layer 5 outbound link filter,
 * validation, the record (`turnstile_status = verified`), the queue, and the
 * 303 redirect — nothing stored and nothing sent until every gate passes.
 *
 * @covers \MetalDivider\Inquiry\Submission
 */
final class SubmissionTest extends TestCase {

	/**
	 * The shared state and the redirect the success path throws instead of
	 * reaching the exit.
	 *
	 * @var string
	 */
	private const REDIRECT = 'the-303-redirect';

	/**
	 * Deterministic salt returned by wp_salt('auth') in tests.
	 *
	 * @var string
	 */
	private const TEST_SALT = 'submission-test-auth-salt';

	/**
	 * Sets the shared mocks up.
	 *
	 * @return void
	 */
	public function setUp(): void {
		parent::setUp();
		$this->mock_passthroughs();
		$this->mock_is_email();
		WP_Mock::userFunction( 'wp_salt' )->zeroOrMoreTimes()->with( 'auth' )->andReturn( self::TEST_SALT );
		$_SERVER['REQUEST_METHOD']  = 'POST';
		$_SERVER['REMOTE_ADDR']     = '203.0.113.7';
		$_SERVER['HTTP_USER_AGENT'] = 'TestAgent/1.0';
		$_SERVER['HTTP_HOST']       = 'metal-divider.com';
		$_SERVER['HTTP_ORIGIN']     = 'https://metal-divider.com';
		unset( $_SERVER['HTTP_REFERER'] );
	}

	/**
	 * Housekeeping: the superglobals the tests shaped go back.
	 */
	public function tearDown(): void {
		$_POST                     = array();
		$_SERVER['REQUEST_METHOD'] = 'GET';
		unset( $_SERVER['HTTP_HOST'], $_SERVER['HTTP_ORIGIN'], $_SERVER['HTTP_REFERER'] );
		parent::tearDown();
	}

	/**
	 * The happy chain: every stateless anti-spam gate passes, nocache is
	 * signaled, the record is stored with its fields and ACF references, both
	 * mails are queued with their true routing, and the 303 goes to thank-you.
	 */
	public function test_the_happy_chain_stores_records_and_queues_both_mails(): void {
		$this->mock_rate_window_allows();
		$this->mock_pattern_resolves();
		$this->mock_record_store();
		$this->mock_thank_you_url();
		$this->expect_submitted_inquiry( 'de' );
		WP_Mock::expectAction( 'litespeed_control_set_nocache', 'md-inquiry-post' );
		WP_Mock::userFunction( 'get_option' )->zeroOrMoreTimes()->andReturn( '' );

		$db                   = $this->fake_db();
		$db->postmeta         = 'wp_postmeta';
		$db->returns['query'] = static fn( string $sql ): int => 1 + \substr_count( $sql, '), (' );
		WP_Mock::passthruFunction( 'maybe_serialize' );
		WP_Mock::userFunction( 'wp_cache_delete' )->once()->with( 42, 'post_meta' )->andReturn( true );
		$db->returns['insert'] = 1;
		$submission            = $this->submission( new Config( array() ), $db );

		$_POST = $this->valid_post(
			array(
				'md_inquiry_locale'        => 'de',
				'md_inquiry_phone'         => '+49 30 5550100',
				'md_inquiry_message'       => 'Quantity: 40 panels. Specs: https://studio.example/a and http://studio.example/b',
				'md_inquiry_pattern_slug'  => 'apiary',
				'md_inquiry_source_page'   => 'pattern-pdp',
				'md_inquiry_source_module' => 'hero',
				'md_inquiry_source_button' => 'request_quote',
			)
		);

		try {
			$submission->handle();
			$this->fail( 'the success path must end in the 303' );
		} catch ( TheRedirect $redirect ) {
			$this->assertSame( self::REDIRECT, $redirect->getMessage() );
		}

		$this->assertTrue( \defined( 'DONOTCACHEPAGE' ) && true === \constant( 'DONOTCACHEPAGE' ) );
		$this->assertSame( 2, \count( $db->calls_of( 'insert' ) ), 'both mails are queued: the internal notification and the customer confirmation' );
		$internal     = \json_decode( (string) $db->calls_of( 'insert' )[0][1]['recipients'], true );
		$confirmation = \json_decode( (string) $db->calls_of( 'insert' )[1][1]['recipients'], true );
		$this->assertSame( array( 'info@metal-divider.com' ), $internal, 'the internal routing is the queue data, per the mail discipline' );
		$this->assertSame( array( 'jane@studio.com' ), $confirmation );
		$this->assertSame( 'internal_notification', $db->calls_of( 'insert' )[0][1]['mail_type'] );
		$this->assertSame( 'customer_confirmation', $db->calls_of( 'insert' )[1][1]['mail_type'] );
		$this->assertSame( 42, $db->calls_of( 'insert' )[0][1]['inquiry_id'] );
		$this->assertCount( 1, $db->calls_of( 'query' ) );
		$params = $db->calls_of( 'prepare' )[0];
		$this->assertContains( 'customer_name', $params );
		$this->assertContains( '_customer_name', $params );
		$this->assertContains( 'field_md_inquiry_customer_name', $params );
		$this->assertContains( $_POST['md_inquiry_message'], $params ); // phpcs:ignore WordPress.Security -- the fixture's complete message is a bound SQL value.
	}

	/**
	 * A failed metadata batch removes the empty new inquiry and never queues mail.
	 */
	public function test_failed_metadata_insert_refuses_the_submission(): void {
		$this->mock_rate_window_allows();
		$this->mock_record_store();
		WP_Mock::expectAction( 'litespeed_control_set_nocache', 'md-inquiry-post' );
		WP_Mock::passthruFunction( 'maybe_serialize' );
		WP_Mock::userFunction( 'wp_delete_post' )->once()->with( 42, true )->andReturn( null );
		WP_Mock::userFunction( 'wp_safe_redirect' )->never();
		$db                   = $this->fake_db();
		$db->postmeta         = 'wp_postmeta';
		$db->returns['query'] = false;
		$submission           = $this->submission( new Config(), $db );
		$_POST                = $this->valid_post();
		$submission->handle();
		$this->assertSame( 'storage', $this->state_of( $submission )->notice_key() );
		$this->assertSame( array(), $db->calls_of( 'insert' ) );
	}

	/**
	 * The record's shape: the "name — company — date" title, the md_new
	 * status, the pattern snapshots, and `turnstile_status => 'verified'` for
	 * ACF and internal mail compatibility.
	 */
	public function test_the_record_carries_the_spec_shape(): void {
		$this->mock_rate_window_allows();
		$this->mock_pattern_resolves();
		$this->mock_thank_you_url();
		$this->expect_submitted_inquiry( 'en' );
		WP_Mock::expectAction( 'litespeed_control_set_nocache', 'md-inquiry-post' );
		WP_Mock::userFunction( 'get_option' )->zeroOrMoreTimes()->andReturn( '' );

		$inserted = array();
		WP_Mock::userFunction( 'wp_insert_post' )->once()->andReturnUsing(
			static function ( array $args ) use ( &$inserted ): int {
				$inserted = $args;
				return 42;
			}
		);
		WP_Mock::userFunction( 'is_wp_error' )->zeroOrMoreTimes()->andReturn( false );
		$meta = array();
		WP_Mock::userFunction( 'update_post_meta' )->zeroOrMoreTimes()->andReturnUsing(
			static function ( int $id, string $key, mixed $value ) use ( &$meta ): bool {
				$meta[ $key ] = $value;
				return true;
			}
		);
		$db                    = $this->fake_db();
		$db->returns['insert'] = 1;
		$submission            = $this->submission( new Config( array() ), $db );

		$_POST = $this->valid_post(
			array(
				'md_inquiry_message'      => '',
				'md_inquiry_pattern_slug' => 'apiary',
				'md_inquiry_quote_intent' => 'Custom size & finish quote',
			)
		);

		try {
			$submission->handle();
		} catch ( TheRedirect $redirect ) {
			unset( $redirect );
		}

		$this->assertSame( 'md_inquiry', $inserted['post_type'] );
		$this->assertSame( 'md_new', $inserted['post_status'] );
		$this->assertSame( 'Jane Chan — Chan Design Studio — ' . \gmdate( 'Y-m-d' ), $inserted['post_title'] );
		$this->assertSame( 'Apiary', $meta['pattern_name'], 'the snapshot, not the client\'s text' );
		$this->assertSame( 'APIARY', $meta['pattern_code'] );
		$this->assertSame( 42, $meta['pattern_product'] );
		$this->assertSame( 'Custom size & finish quote', $meta['quote_intent'] );
		$this->assertSame( 'verified', $meta['turnstile_status'], 'native anti-spam verification writes verified for ACF & notification compatibility' );
		$this->assertSame( '203.0.113.7', $meta['ip_address'] );
		$this->assertSame( 'TestAgent/1.0', $meta['user_agent'] );
		$this->assertSame( 'en', $meta['inquiry_locale'] );
		$this->assertSame( 'field_md_inquiry_customer_name', $meta['_customer_name'], 'the ACF reference beside every value' );
	}

	/**
	 * Layer 1: a spent rate window refuses first and preserves visitor values.
	 */
	public function test_a_spent_rate_window_refuses_first(): void {
		$now = \time();
		WP_Mock::userFunction( 'get_transient' )->once()->andReturn( array( $now - 10, $now - 20, $now - 30, $now - 40, $now - 50 ) );
		WP_Mock::userFunction( 'set_transient' )->once()->andReturn( true );
		$state = $this->refused_with(
			'rate_limited',
			array(
				'md_inquiry_action' => 'submit',
				'md_inquiry_name'   => 'Jane Chan',
			)
		);
		$this->assertSame( 'Jane Chan', $state->value( 'name' ) );
	}

	/**
	 * Layer 2: filling either honeypot field (`website` or `md_hp_fax`) refuses
	 * with the generic `spam` notice.
	 */
	public function test_either_filled_honeypot_refuses_as_spam(): void {
		$this->mock_rate_window_allows();
		$this->refused_with(
			'spam',
			$this->valid_post( array( 'website' => 'http://spam.example' ) )
		);

		$this->mock_rate_window_allows();
		$this->refused_with(
			'spam',
			$this->valid_post( array( 'md_hp_fax' => '555-0199' ) )
		);
	}

	/**
	 * Layer 3: cross-origin or missing Origin/Referer headers refuse as `spam`.
	 */
	public function test_cross_origin_or_missing_origin_refuses_as_spam(): void {
		$this->mock_rate_window_allows();
		$_SERVER['HTTP_ORIGIN'] = 'https://evil.example';
		$this->refused_with( 'spam', $this->valid_post() );

		$this->mock_rate_window_allows();
		unset( $_SERVER['HTTP_ORIGIN'], $_SERVER['HTTP_REFERER'] );
		$this->refused_with( 'spam', $this->valid_post() );
	}

	/**
	 * Layer 3: when HTTP_ORIGIN is absent, a same-origin HTTP_REFERER passes.
	 */
	public function test_same_origin_referer_fallback_passes_through_to_store(): void {
		unset( $_SERVER['HTTP_ORIGIN'] );
		$_SERVER['HTTP_REFERER'] = 'https://metal-divider.com/inquiry/';

		$this->mock_rate_window_allows();
		$this->mock_pattern_resolves();
		$this->mock_record_store();
		$this->mock_thank_you_url();
		$this->expect_submitted_inquiry( 'en' );
		WP_Mock::expectAction( 'litespeed_control_set_nocache', 'md-inquiry-post' );
		WP_Mock::userFunction( 'get_option' )->zeroOrMoreTimes()->andReturn( '' );

		$db                    = $this->fake_db();
		$db->returns['insert'] = 1;
		$submission            = $this->submission( new Config( array() ), $db );
		$_POST                 = $this->valid_post();

		try {
			$submission->handle();
			$this->fail( 'same-origin referer fallback must succeed' );
		} catch ( TheRedirect $redirect ) {
			$this->assertSame( self::REDIRECT, $redirect->getMessage() );
		}
	}

	/**
	 * Layer 4a: a bad or expired HMAC stamp refuses with `nonce` and preserves
	 * the visitor's typed values so they never lose their brief on reload.
	 */
	public function test_an_expired_or_invalid_stamp_refuses_with_nonce_and_keeps_values(): void {
		$this->mock_rate_window_allows();
		$expired = AntiSpam::generate_stamp( \time() - ( 49 * 3600 ) );
		$state   = $this->refused_with(
			'nonce',
			$this->valid_post(
				array(
					'md_inquiry_stamp' => $expired,
					'md_inquiry_name'  => 'Jane Chan',
				)
			)
		);
		$this->assertSame( 'Jane Chan', $state->value( 'name' ), 'stamp expiry preserves visitor input' );
	}

	/**
	 * Layer 4b: missing dwell, sub-1500ms dwell, or `:0` non-interacted dwell
	 * refuses as `spam`.
	 */
	public function test_insufficient_or_non_interacted_dwell_refuses_as_spam(): void {
		foreach ( array( '', '1499:1', '2500:0', 'not-valid' ) as $bad_dwell ) {
			$this->mock_rate_window_allows();
			$this->refused_with(
				'spam',
				$this->valid_post( array( 'md_inquiry_dwell' => $bad_dwell ) )
			);
		}
	}

	/**
	 * Layer 5: 3 or more http/https URLs in the message refuse as `spam` before
	 * validation or storage.
	 */
	public function test_three_or_more_outbound_links_refuse_as_spam(): void {
		$this->mock_rate_window_allows();
		$this->refused_with(
			'spam',
			$this->valid_post(
				array(
					'md_inquiry_message' => 'Check http://a.test https://b.test and HTTP://c.test',
				)
			)
		);
	}

	/**
	 * A validation error refuses with the fields kept for the retry.
	 */
	public function test_a_validation_error_refuses_with_the_values_kept(): void {
		$this->mock_rate_window_allows();
		$state = $this->refused_with(
			'validation',
			$this->valid_post(
				array(
					'md_inquiry_name'    => '',
					'md_inquiry_email'   => 'jane@studio.com',
					'md_inquiry_message' => 'Short brief.',
				)
			)
		);
		$this->assertSame( 'jane@studio.com', $state->value( 'email' ) );
	}

	/**
	 * A record that cannot be stored refuses the whole submission — no mail
	 * without its record, ever.
	 */
	public function test_a_storage_failure_sends_nothing(): void {
		$this->mock_rate_window_allows();
		$this->mock_pattern_resolves();
		WP_Mock::expectAction( 'litespeed_control_set_nocache', 'md-inquiry-post' );
		WP_Mock::userFunction( 'admin_url' )->zeroOrMoreTimes()->andReturn( 'https://metal-divider.com/wp-admin/' );
		WP_Mock::userFunction( 'wp_insert_post' )->once()->andReturn( new \WP_Error( 'db_error', 'Could not insert post into the database.' ) );
		WP_Mock::userFunction( 'is_wp_error' )->zeroOrMoreTimes()->andReturn( true );
		WP_Mock::userFunction( 'update_post_meta' )->never();
		WP_Mock::userFunction( 'wp_safe_redirect' )->never();

		$db         = $this->fake_db();
		$submission = $this->submission( new Config( array() ), $db );

		$_POST = $this->valid_post();
		$submission->handle();

		$this->assertSame( 'storage', $this->state_of( $submission )->notice_key() );
		$this->assertSame( array(), $db->calls_of( 'insert' ) );
	}

	/**
	 * A request that is not the form's POST passes through untouched: no gate
	 * is even asked.
	 */
	public function test_other_requests_pass_through(): void {
		WP_Mock::userFunction( 'get_transient' )->never();

		$state      = new FormState();
		$config     = new Config( array() );
		$submission = new Submission(
			new Validator(),
			new Pattern(),
			new Queue( $config ),
			new Emails( $config ),
			$state
		);

		$_SERVER['REQUEST_METHOD'] = 'GET';
		$_POST                     = array();
		$submission->handle();

		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = array( 'md_inquiry_action' => 'something-else' );
		$submission->handle();

		$this->assertFalse( $state->has_failed(), 'a passing-through request never fails the form' );
	}

	/**
	 * Builds a complete valid POST payload that passes all five anti-spam layers.
	 *
	 * @param array<string, string> $overrides Fields to override.
	 * @return array<string, string>
	 */
	private function valid_post( array $overrides = array() ): array {
		return \array_merge(
			array(
				'md_inquiry_action'        => 'submit',
				'md_inquiry_stamp'         => AntiSpam::generate_stamp(),
				'md_inquiry_dwell'         => '2500:1',
				'website'                  => '',
				'md_hp_fax'                => '',
				'md_inquiry_name'          => 'Jane Chan',
				'md_inquiry_email'         => 'jane@studio.com',
				'md_inquiry_company'       => 'Chan Design Studio',
				'md_inquiry_country'       => 'Hong Kong',
				'md_inquiry_scope'         => 'Single zone',
				'md_inquiry_route'         => 'Facade screening',
				'md_inquiry_quantity'      => '10-50 sqm',
				'md_inquiry_confirm'       => '1',
				'md_inquiry_message'       => 'Quantity: 40 panels.',
				'md_inquiry_pattern_slug'  => '',
				'md_inquiry_source_page'   => 'inquiry',
				'md_inquiry_source_module' => 'contact-hub',
				'md_inquiry_source_button' => 'send-inquiry',
				'md_inquiry_locale'        => 'en',
			),
			$overrides
		);
	}

	/**
	 * Builds the handler under test around a shared state.
	 *
	 * @param Config                                       $config The configuration.
	 * @param \MetalDivider\Inquiry\Tests\Support\FakeWpdb $db     The queue's double.
	 * @return Submission
	 */
	private function submission( Config $config, \MetalDivider\Inquiry\Tests\Support\FakeWpdb $db ): Submission {
		unset( $db );
		$state                                    = new FormState();
		$this->states[ \spl_object_id( $state ) ] = $state;
		return new Submission(
			new Validator(),
			new Pattern(),
			new Queue( $config ),
			new Emails( $config ),
			$state
		);
	}

	/**
	 * The states the submissions were built around, by object id.
	 *
	 * @var array<int, FormState>
	 */
	private array $states = array();

	/**
	 * The state the handler was built with — the one and only, in these tests.
	 *
	 * @param Submission $submission The handler.
	 * @return FormState
	 */
	private function state_of( Submission $submission ): FormState {
		unset( $submission );
		$this->assertNotEmpty( $this->states );
		return \end( $this->states );
	}

	/**
	 * Asserts that this POST is refused with the given notice key, and that
	 * nothing was stored.
	 *
	 * @param string                $expected The notice key.
	 * @param array<string, string> $post     The POST body.
	 * @return FormState
	 */
	private function refused_with( string $expected, array $post ): FormState {
		WP_Mock::expectAction( 'litespeed_control_set_nocache', 'md-inquiry-post' );
		WP_Mock::userFunction( 'wp_insert_post' )->never();
		WP_Mock::userFunction( 'wp_safe_redirect' )->never();

		$db                    = $this->fake_db();
		$db->returns['insert'] = 1;
		$submission            = $this->submission( new Config( array() ), $db );
		$_POST                 = $post;
		$submission->handle();

		$state = $this->state_of( $submission );
		$this->assertSame( $expected, $state->notice_key() );
		$this->assertSame( array(), $db->calls_of( 'insert' ) );
		return $state;
	}

	/**
	 * The rate window mocks: an empty window that allows.
	 *
	 * @return void
	 */
	private function mock_rate_window_allows(): void {
		WP_Mock::userFunction( 'get_transient' )->once()->andReturn( array() );
		WP_Mock::userFunction( 'set_transient' )->once()->andReturn( true );
	}

	/**
	 * The pattern resolves server-side: the client's slug becomes the
	 * product's own title and SKU.
	 *
	 * @return void
	 */
	private function mock_pattern_resolves(): void {
		$product            = new \stdClass();
		$product->ID        = 42;
		$product->post_type = 'product';
		WP_Mock::userFunction( 'get_posts' )->andReturn( array( $product ) );
		WP_Mock::userFunction( 'get_the_title' )->andReturn( 'Apiary' );
		WP_Mock::userFunction( 'get_post_meta' )->andReturnUsing(
			static function ( int $id, string $key ): string {
				unset( $id );
				return '_sku' === $key ? 'APIARY' : '';
			}
		);
		WP_Mock::userFunction( 'get_permalink' )->andReturn( 'https://metal-divider.com/pattern/apiary' );
		WP_Mock::userFunction( 'get_the_post_thumbnail_url' )->andReturn( '' );
	}

	/**
	 * The record stores: id 42, meta accepted, no error from the insert.
	 *
	 * @return void
	 */
	private function mock_record_store(): void {
		WP_Mock::userFunction( 'wp_insert_post' )->once()->andReturn( 42 );
		WP_Mock::userFunction( 'is_wp_error' )->zeroOrMoreTimes()->andReturn( false );
		WP_Mock::userFunction( 'update_post_meta' )->zeroOrMoreTimes()->andReturn( true );
	}

	/**
	 * The 303: the redirect throws before the exit, so the chain under it is
	 * assertable.
	 *
	 * @return void
	 */
	private function mock_thank_you_url(): void {
		WP_Mock::userFunction( 'get_page_by_path' )->andReturn( null );
		WP_Mock::userFunction( 'home_url' )->andReturn( 'https://metal-divider.com/inquiry/thank-you/' );
		WP_Mock::userFunction( 'add_query_arg' )->andReturnUsing(
			static function ( array $args, string $url ): string {
				return $url . '?md_inquiry=' . $args['md_inquiry'] . '&key=' . $args['key'];
			}
		);
		WP_Mock::userFunction( 'wp_hash' )->andReturn( 'the-key' );
		WP_Mock::userFunction( 'admin_url' )->zeroOrMoreTimes()->andReturnUsing(
			static function ( string $path ): string {
				return 'https://metal-divider.com/wp-admin/' . $path;
			}
		);
		WP_Mock::userFunction( 'wp_safe_redirect' )->once()->andReturnUsing(
			static function ( string $url, int $status ): never {
				if ( 'https://metal-divider.com/inquiry/thank-you/?md_inquiry=42&key=the-key' === $url && 303 === $status ) {
					throw new TheRedirect( self::REDIRECT );
				}
				throw new TheRedirect( 'unexpected redirect: ' . $url . ' ' . $status );
			}
		);
	}

	/**
	 * Observes the action before the redirect and compares its record with the two queued messages.
	 *
	 * @param string $expected_locale The submitted form's locale.
	 */
	private function expect_submitted_inquiry( string $expected_locale ): void {
		$listener = $this->createMock( \WP_Mock\Action::class );
		$listener->expects( $this->once() )->method( 'react' )->willReturnCallback(
			function ( array $args ) use ( $expected_locale ): void {
				[ $id, $record, $locale ] = $args;
				$this->assertSame( 42, $id );
				$this->assertSame( $expected_locale, $locale );
				$this->assertSame( $locale, $record['locale'] );
				$this->assertSame( $record['pattern_name'], $record['pattern_name_en'] );
				$queued = self::$db?->calls_of( 'insert' ) ?? array();
				$this->assertCount( 2, $queued, 'both queue writes precede the submission action' );
				$emails = new Emails( new Config() );
				$this->assertSame( $queued[0][1]['body'], $emails->internal( $record )['body'] );
				$this->assertSame( $queued[1][1]['body'], $emails->confirmation( $record )['body'] );
			}
		);

		// WP_Mock matches action arrays by exact value. Capture the actual record, including its timestamp.
		$manager = ( new \ReflectionProperty( WP_Mock::class, 'event_manager' ) )->getValue();
		$actions = new \ReflectionProperty( \WP_Mock\EventManager::class, 'actions' );
		$hooks   = (array) $actions->getValue( $manager );

		$hooks['md_inquiry_submitted'] = $listener;
		$actions->setValue( $manager, $hooks );
	}
}
