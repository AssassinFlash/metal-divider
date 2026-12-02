<?php
/**
 * Tests for the optional guest email endpoint.
 *
 * @package Md\Mu
 */

declare( strict_types = 1 );

// phpcs:disable Universal.Namespaces.DisallowCurlyBraceSyntax.Forbidden, Universal.Namespaces.OneDeclarationPerFile.MultipleFound, Universal.Namespaces.DisallowDeclarationWithoutName.Forbidden, Universal.Files.SeparateFunctionsFromOO.Mixed, Generic.Files.OneObjectStructurePerFile.MultipleFound, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedNamespaceFound, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- lightweight doubles for MetalDivider\Inquiry and WordPress post/meta functions ride along with this unit test.

namespace Md\Mu\Tests\Unit {

	use PHPUnit\Framework\TestCase;

	require_once dirname( __DIR__, 4 ) . '/plugins/md-inquiry/includes/Fields/InquiryMeta.php';

	/**
	 * The endpoint's pure validation rules and the route it registers. The
	 * database write itself is exercised against staging; the contract the
	 * browser depends on is the normalisation, the address check and the
	 * capability check on the chat hash.
	 *
	 * @covers ::md_chat_email_normalize
	 * @covers ::md_chat_email_valid
	 * @covers ::md_chat_email_hash_ok
	 * @covers ::md_chat_email_register
	 * @covers ::md_chat_email_record_inquiry
	 */
	final class ChatEmailTest extends TestCase {

		/**
		 * Trims a submitted string and rejects anything that is not a string.
		 */
		public function test_normalises_to_a_trimmed_string(): void {
			self::assertSame( 'visitor@example.com', md_chat_email_normalize( '  visitor@example.com  ' ) );
			self::assertSame( '', md_chat_email_normalize( '' ) );
			self::assertSame( '', md_chat_email_normalize( null ) );
			self::assertSame( '', md_chat_email_normalize( array( 'visitor@example.com' ) ) );
		}

		/**
		 * Accepts ordinary addresses and rejects empty, malformed and oversized
		 * values, because the column holds 100 characters.
		 */
		public function test_validates_an_address_with_a_bounded_length(): void {
			self::assertTrue( md_chat_email_valid( 'visitor@example.com' ) );
			self::assertTrue( md_chat_email_valid( 'visitor+patterns@metal-divider.com' ) );
			self::assertFalse( md_chat_email_valid( '' ) );
			self::assertFalse( md_chat_email_valid( 'not-an-address' ) );
			self::assertFalse( md_chat_email_valid( 'visitor@' ) );
			self::assertFalse( md_chat_email_valid( str_repeat( 'a', 90 ) . '@example.com' ) );
		}

		/**
		 * Requires the stored 40-character chat hash exactly.
		 */
		public function test_accepts_only_the_stored_chat_hash(): void {
			$stored = 'dryymNnc0foLr9Y9OWbTI5oqH5nX3NROttOCfyUQ';

			self::assertTrue( md_chat_email_hash_ok( $stored, $stored ) );
			self::assertFalse( md_chat_email_hash_ok( strtolower( $stored ), $stored ) );
			self::assertFalse( md_chat_email_hash_ok( 'short', $stored ) );
			self::assertFalse( md_chat_email_hash_ok( str_repeat( 'x', 40 ), $stored ) );
			self::assertFalse( md_chat_email_hash_ok( null, $stored ) );
		}

		/**
		 * Registers the md/v1 /chat/email POST route with the same public
		 * permission contract as the knowledge endpoint.
		 */
		public function test_registers_the_guest_email_route(): void {
			$hooks = $GLOBALS['md_mu_test_hooks'] ?? array();
			self::assertContains( array( 'md_chat_email_register', 10, 1 ), $hooks['rest_api_init'] ?? array() );

			md_chat_email_register();

			self::assertContains(
				array(
					'md/v1',
					'/chat/email',
					array(
						'methods'             => 'POST',
						'callback'            => 'md_chat_email_respond',
						'permission_callback' => '__return_true',
					),
				),
				$GLOBALS['md_mu_test_routes'] ?? array()
			);
			self::assertContains(
				array(
					'md/v1',
					'/chat/context',
					array(
						'methods'             => 'POST',
						'callback'            => 'md_chat_context_respond',
						'permission_callback' => '__return_true',
					),
				),
				$GLOBALS['md_mu_test_routes'] ?? array()
			);
		}

		/**
		 * Resets the bootstrap's stand-in state for the respond-path tests, so
		 * no test sees another's transients or database answers.
		 */
		protected function setUp(): void {
			parent::setUp();
			$GLOBALS['md_mu_test_transients']     = array();
			$GLOBALS['md_mu_test_db_responder']   = null;
			$GLOBALS['md_mu_test_inquiries']      = array();
			$GLOBALS['md_mu_test_postmeta']       = array();
			$GLOBALS['md_mu_test_enqueued_mails'] = array();
			$GLOBALS['wpdb']->queries             = array();
			$_SERVER['REMOTE_ADDR']               = '192.0.2.20';
			unset( $_SERVER['HTTP_X_FORWARDED_FOR'] );
		}

		/**
		 * Puts the request environment back the way the runner had it.
		 */
		protected function tearDown(): void {
			$GLOBALS['wpdb']->postmeta = null;
			unset( $_SERVER['REMOTE_ADDR'], $_SERVER['HTTP_X_FORWARDED_FOR'] );
			parent::tearDown();
		}

		/**
		 * One request to the route, with the body the browser sends.
		 *
		 * @param int    $chat_id  The chat's id.
		 * @param string $hash     The chat's hash.
		 * @param string $email    The email to store.
		 * @param string $page_url Optional current page URL.
		 * @return \WP_REST_Response The response.
		 */
		private function email_request( int $chat_id, string $hash, string $email = 'visitor@example.com', string $page_url = '' ): \WP_REST_Response {
			$body = array(
				'chat_id' => $chat_id,
				'hash'    => $hash,
				'email'   => $email,
			);
			if ( '' !== $page_url ) {
				$body['page_url'] = $page_url;
			}
			/**
			 * The suite's WP_REST_Request double takes the decoded body as its
			 * first parameter; WordPress's own class takes a method string
			 * there. The double is what runs, so the exception is pinned to
			 * this line.
			 *
			 * @phpstan-ignore-next-line
			 */
			$request = new \WP_REST_Request( $body );
			return md_chat_email_respond( $request );
		}

		/**
		 * One request to the /chat/context route.
		 *
		 * @param int    $chat_id  The chat's id.
		 * @param string $hash     The chat's hash.
		 * @param string $page_url The page URL to store.
		 * @return \WP_REST_Response The response.
		 */
		private function context_request( int $chat_id, string $hash, string $page_url ): \WP_REST_Response {
			$body = array(
				'chat_id'  => $chat_id,
				'hash'     => $hash,
				'page_url' => $page_url,
			);
			/**
			 * The suite's WP_REST_Request double takes the decoded body as its
			 * first parameter; WordPress's own class takes a method string
			 * there. The double is what runs, so the exception is pinned to
			 * this line.
			 *
			 * @phpstan-ignore-next-line
			 */
			$request = new \WP_REST_Request( $body );
			return md_chat_context_respond( $request );
		}

		/**
		 * Answers every row query with the one chat row given; null leaves the
		 * chat missing.
		 *
		 * @param array<string, mixed>|null $row The chat row, null for no chat.
		 * @return void
		 */
		private function answer_row_with( ?array $row ): void {
			$GLOBALS['md_mu_test_db_responder'] = static function ( string $sql = '' ) use ( $row ): array|string|int|null {
				if ( str_contains( $sql, "meta_key = '_md_chat_id'" ) ) {
					if ( 1 === preg_match( "/meta_value = '([^']+)'/", $sql, $match ) ) {
						$chat_id_str = $match[1];
						foreach ( (array) ( $GLOBALS['md_mu_test_postmeta'] ?? array() ) as $post_id => $meta ) {
							if ( is_array( $meta ) && ( $meta['_md_chat_id'] ?? '' ) === $chat_id_str ) {
								return (string) $post_id;
							}
						}
					}
					return '0';
				}
				if ( str_contains( $sql, 'FROM lh_msg' ) ) {
					return $GLOBALS['md_mu_test_lh_msgs'] ?? array();
				}
				if ( str_starts_with( $sql, 'UPDATE ' ) ) {
					return 1;
				}
				return $row;
			};
		}

		/**
		 * The stored hash shape the capability check accepts.
		 *
		 * @return string A 40-character hash.
		 */
		private function stored_hash(): string {
			return 'dryymNnc0foLr9Y9OWbTI5oqH5nX3NROttOCfyUQ';
		}

		/**
		 * Ten unknown chat ids from one address lock the eleventh request out
		 * before the chat row is even read — the database sees ten queries for
		 * eleven requests.
		 */
		public function test_locks_the_address_out_after_ten_unknown_chat_ids(): void {
			$this->answer_row_with( null );

			for ( $i = 0; $i < 10; ++$i ) {
				self::assertSame( 404, $this->email_request( 100 + $i, $this->stored_hash() )->status );
			}

			$queries_before = count( $GLOBALS['wpdb']->queries );
			$eleventh       = $this->email_request( 999, $this->stored_hash() );
			self::assertSame( 429, $eleventh->status );
			self::assertSame( 'Too many attempts. Please try again in a minute.', $eleventh->data['message'] );
			self::assertCount( $queries_before, $GLOBALS['wpdb']->queries );
		}

		/**
		 * A wrong hash is a guess at the capability: it answers 403 and leaves
		 * a failure in the address's window.
		 */
		public function test_a_wrong_hash_is_recorded_as_a_guess(): void {
			$this->answer_row_with(
				array(
					'id'         => 7,
					'hash'       => $this->stored_hash(),
					'status'     => 0,
					'anonymized' => 0,
				)
			);

			self::assertSame( 403, $this->email_request( 7, str_repeat( 'x', 40 ) )->status );

			$failures = $GLOBALS['md_mu_test_transients'][ md_chat_email_failure_key() ] ?? null;
			self::assertIsArray( $failures );
			self::assertCount( 1, $failures );
		}

		/**
		 * A closed chat answered 409 has produced its hash already: it is not a
		 * guess, and the address's failure window stays empty.
		 */
		public function test_a_closed_chat_is_not_a_guess(): void {
			$this->answer_row_with(
				array(
					'id'         => 7,
					'hash'       => $this->stored_hash(),
					'status'     => 2,
					'anonymized' => 0,
				)
			);

			self::assertSame( 409, $this->email_request( 7, $this->stored_hash() )->status );
			self::assertArrayNotHasKey( md_chat_email_failure_key(), $GLOBALS['md_mu_test_transients'] );
		}

		/**
		 * The failure window is per address: ten failures from one address do
		 * not lock a second one out, while the first stays locked.
		 */
		public function test_the_failure_window_is_per_address(): void {
			$closed = array(
				'id'         => 7,
				'hash'       => $this->stored_hash(),
				'status'     => 2,
				'anonymized' => 0,
			);

			$_SERVER['REMOTE_ADDR'] = '198.51.100.1';
			$this->answer_row_with( null );
			for ( $i = 0; $i < 10; ++$i ) {
				self::assertSame( 404, $this->email_request( 200 + $i, $this->stored_hash() )->status );
			}

			$_SERVER['REMOTE_ADDR'] = '198.51.100.2';
			$this->answer_row_with( $closed );
			self::assertSame( 409, $this->email_request( 7, $this->stored_hash() )->status );

			$_SERVER['REMOTE_ADDR'] = '198.51.100.1';
			self::assertSame( 429, $this->email_request( 7, $this->stored_hash() )->status );
		}

		/**
		 * The window's key is a digest, not the address: reading the store
		 * cannot learn who asked.
		 */
		public function test_the_failure_key_holds_no_address(): void {
			$_SERVER['REMOTE_ADDR'] = '203.0.113.9';
			self::assertSame( 1, preg_match( '/^md_chat_email_failures_[0-9a-f]{64}$/', md_chat_email_failure_key() ) );
			self::assertStringNotContainsString( '203.0.113.9', md_chat_email_failure_key() );
		}

		/**
		 * Accepts only http/https URLs on the site's own hosts or local loopback,
		 * and extracts the pattern slug when the path points at /pattern/<slug>/.
		 */
		public function test_sanitizes_page_url_and_extracts_pattern_slug(): void {
			self::assertSame(
				'https://metal-divider.com/pattern/breeze/',
				md_chat_email_sanitize_page_url( '  https://metal-divider.com/pattern/breeze/  ' )
			);
			self::assertSame(
				'https://staging.metal-divider.com/collections/geometric/',
				md_chat_email_sanitize_page_url( 'https://staging.metal-divider.com/collections/geometric/' )
			);
			self::assertSame(
				'http://127.0.0.1:8080/pattern/breeze/',
				md_chat_email_sanitize_page_url( 'http://127.0.0.1:8080/pattern/breeze/' )
			);
			self::assertSame(
				'https://metal-divider.com/pattern/breeze/',
				md_chat_email_sanitize_page_url( '//metal-divider.com/pattern/breeze/' )
			);
			self::assertSame( '', md_chat_email_sanitize_page_url( 'https://evil.example.com/pattern/breeze/' ) );
			self::assertSame( '', md_chat_email_sanitize_page_url( 'javascript:alert(1)' ) );
			self::assertSame( '', md_chat_email_sanitize_page_url( 'https://user:pass@metal-divider.com/' ) );
			self::assertSame( '', md_chat_email_sanitize_page_url( '' ) );
			self::assertSame( '', md_chat_email_sanitize_page_url( null ) );

			self::assertSame( 'breeze', md_chat_email_pattern_slug( 'https://metal-divider.com/pattern/breeze/' ) );
			self::assertSame( 'breeze', md_chat_email_pattern_slug( 'https://staging.metal-divider.com/product/breeze/' ) );
			self::assertSame( '', md_chat_email_pattern_slug( 'https://metal-divider.com/collections/geometric/' ) );
		}

		/**
		 * Stores the email (and optional page_url) on lh_chat when the hash matches.
		 */
		public function test_stores_email_and_optional_page_url_on_lh_chat(): void {
			$this->answer_row_with(
				array(
					'id'         => 11,
					'hash'       => $this->stored_hash(),
					'status'     => 5,
					'anonymized' => 0,
				)
			);

			$response = $this->email_request( 11, $this->stored_hash(), 'architect@example.com' );
			self::assertSame( 200, $response->status );
			self::assertSame(
				array(
					'ok'          => true,
					'email_saved' => true,
				),
				$response->data
			);
			self::assertContains( 'UPDATE lh_chat SET email WHERE id', $GLOBALS['wpdb']->queries );

			$GLOBALS['md_mu_test_transients'] = array();
			$GLOBALS['wpdb']->queries         = array();

			$with_url = $this->email_request( 11, $this->stored_hash(), 'architect@example.com', 'https://metal-divider.com/pattern/breeze/' );
			self::assertSame( 200, $with_url->status );
			self::assertContains( 'UPDATE lh_chat SET email,referrer WHERE id', $GLOBALS['wpdb']->queries );
		}

		/**
		 * Saving the address returns the REST response before the operator notification calls upstream.
		 */
		public function test_saving_an_address_returns_before_the_wecom_request(): void {
			$GLOBALS['md_mu_test_options']['md_wecom_notify']                 = array_fill_keys(
				array( 'bearer_token', 'lhc_username', 'lhc_api_key', 'wecom_corp_id', 'wecom_secret', 'wecom_agent_id', 'wecom_to_user' ),
				'test'
			);
			$GLOBALS['md_mu_test_options']['md_wecom_notify']['lhc_base_url'] = 'https://lhc.test';
			$GLOBALS['md_mu_test_http']                                       = array();
			$this->answer_row_with(
				array(
					'id'         => 70,
					'hash'       => $this->stored_hash(),
					'status'     => 0,
					'anonymized' => 0,
				)
			);
			try {
				$response = $this->email_request( 70, $this->stored_hash() );
				self::assertSame( 200, $response->status );
				self::assertCount( 0, $GLOBALS['md_mu_test_http'] );
			} finally {
				unset( $GLOBALS['md_mu_test_options']['md_wecom_notify'] );
			}
		}

		/**
		 * Updates lh_chat.referrer through /chat/context when the capability hash
		 * and page_url are valid, and refuses invalid URLs or wrong hashes.
		 */
		public function test_updates_referrer_via_chat_context_route(): void {
			$this->answer_row_with(
				array(
					'id'         => 15,
					'hash'       => $this->stored_hash(),
					'status'     => 5,
					'anonymized' => 0,
				)
			);

			$bad_url = $this->context_request( 15, $this->stored_hash(), 'https://evil.example.com/pattern/breeze/' );
			self::assertSame( 400, $bad_url->status );

			$wrong_hash = $this->context_request( 15, str_repeat( 'x', 40 ), 'https://metal-divider.com/pattern/breeze/' );
			self::assertSame( 403, $wrong_hash->status );

			$saved = $this->context_request( 15, $this->stored_hash(), 'https://metal-divider.com/pattern/breeze/' );
			self::assertSame( 200, $saved->status );
			self::assertSame(
				array(
					'ok'             => true,
					'referrer_saved' => true,
				),
				$saved->data
			);
			self::assertContains( 'UPDATE lh_chat SET referrer WHERE id', $GLOBALS['wpdb']->queries );
		}

		/**
		 * First email save creates an md_inquiry post with _md_chat_id, customer_email,
		 * transcript message (excluding user_id = -1), pattern metadata, and enqueues
		 * internal + confirmation emails. Correcting the address queues a
		 * confirmation for the new mailbox once on the same inquiry.
		 */
		public function test_correcting_the_chat_email_sends_only_one_new_confirmation(): void {
			$GLOBALS['md_mu_test_lh_msgs'] = array(
				array(
					'user_id' => -1,
					'msg'     => 'System notice: chat assigned',
				),
				array(
					'user_id' => 0,
					'msg'     => 'Can you send pricing for Breeze?',
				),
				array(
					'user_id' => -2,
					'msg'     => 'Pricing is confirmed by our team for your dimensions.',
				),
			);
			$this->answer_row_with(
				array(
					'id'         => 42,
					'hash'       => $this->stored_hash(),
					'status'     => 0,
					'anonymized' => 0,
					'referrer'   => '//staging.metal-divider.com/product/breeze/',
					'nick'       => 'Visitor',
					'phone'      => '+12025550199',
				)
			);

			$first = $this->email_request( 42, $this->stored_hash(), 'first@example.com' );
			self::assertSame( 200, $first->status );
			self::assertCount( 1, $GLOBALS['md_mu_test_inquiries'] );
			$post_ids = array_keys( $GLOBALS['md_mu_test_inquiries'] );
			$post_id  = $post_ids[0];
			$meta     = $GLOBALS['md_mu_test_postmeta'][ $post_id ] ?? array();
			self::assertSame( '42', $meta['_md_chat_id'] ?? '' );
			self::assertSame( 'first@example.com', $meta['customer_email'] ?? '' );
			self::assertSame( 'Breeze', $meta['pattern_name'] ?? '' );
			self::assertSame( 'MD-108', $meta['pattern_code'] ?? '' );
			self::assertSame( 'breeze', $meta['pattern_slug'] ?? '' );
			self::assertStringContainsString( 'Visitor: Can you send pricing for Breeze?', (string) ( $meta['message'] ?? '' ) );
			self::assertStringNotContainsString( 'System notice', (string) ( $meta['message'] ?? '' ) );
			self::assertCount( 2, $GLOBALS['md_mu_test_enqueued_mails'] );
			self::assertSame( 'internal_notification', $GLOBALS['md_mu_test_enqueued_mails'][0]['type'] );
			self::assertSame( 'customer_confirmation', $GLOBALS['md_mu_test_enqueued_mails'][1]['type'] );

			// Clear rate-limit transient to simulate a second email update on the same chat.
			$GLOBALS['md_mu_test_transients'] = array();
			$GLOBALS['md_mu_test_lh_msgs'][]  = array(
				'user_id' => 0,
				'msg'     => 'Actually please use my work email.',
			);

			$second = $this->email_request( 42, $this->stored_hash(), 'updated@example.com', 'https://metal-divider.com/pattern/breeze/' );
			self::assertSame( 200, $second->status );
			self::assertCount( 1, $GLOBALS['md_mu_test_inquiries'], 'Must update existing md_inquiry post rather than inserting a duplicate.' );
			self::assertStringContainsString( 'updated@example.com', (string) ( $GLOBALS['md_mu_test_inquiries'][ $post_id ]['post_title'] ?? '' ) );
			$updated_meta = $GLOBALS['md_mu_test_postmeta'][ $post_id ] ?? array();
			self::assertSame( '42', $updated_meta['_md_chat_id'] ?? '' );
			self::assertSame( 'updated@example.com', $updated_meta['customer_email'] ?? '' );
			self::assertStringContainsString( 'Actually please use my work email.', (string) ( $updated_meta['message'] ?? '' ) );
			self::assertCount( 3, $GLOBALS['md_mu_test_enqueued_mails'] );
			$confirmation = $GLOBALS['md_mu_test_enqueued_mails'][2];
			self::assertSame( $post_id, $confirmation['post_id'] );
			self::assertSame( 'customer_confirmation', $confirmation['type'] );
			self::assertSame( 'updated@example.com', $confirmation['mail']['record']['email'] );

			$GLOBALS['md_mu_test_transients'] = array();
			self::assertSame( 200, $this->email_request( 42, $this->stored_hash(), 'updated@example.com' )->status );
			self::assertCount( 3, $GLOBALS['md_mu_test_enqueued_mails'] );

			unset( $GLOBALS['md_mu_test_lh_msgs'] );
		}

		/**
		 * Strips the static opening greeting, raw JSON status payloads, and
		 * trailing "Based on:" footers from bot messages in the saved transcript.
		 */
		public function test_transcript_strips_bot_greeting_json_payloads_and_based_on_footer(): void {
			$this->answer_row_with( null );
			$GLOBALS['md_mu_test_lh_msgs'] = array(
				array(
					'user_id' => -2,
					'msg'     => 'Hi — I’m Metal Divider’s AI assistant. Share a pattern name or code, or ask about 304 / 316 stainless steel and custom sizing.',
				),
				array(
					'user_id' => -2,
					'msg'     => '{"status":"pending"}',
				),
				array(
					'user_id' => 0,
					'msg'     => 'What is the open area of Apiary?',
				),
				array(
					'user_id' => -2,
					'msg'     => "Apiary has a published open area of 33%.\n\nBased on: Pattern Apiary",
				),
			);

			$transcript = md_chat_email_transcript( 77 );
			self::assertSame(
				"Visitor: What is the open area of Apiary?\nAssistant: Apiary has a published open area of 33%.",
				$transcript
			);

			unset( $GLOBALS['md_mu_test_lh_msgs'] );
		}

		/**
		 * A new chat lead stores the chat ID, transcript, contact and ACF references in one insert.
		 */
		public function test_new_chat_metadata_is_bound_in_one_statement(): void {
			$GLOBALS['wpdb']->postmeta          = 'wp_postmeta';
			$GLOBALS['md_mu_test_db_responder'] = static function ( string $sql ): int {
				return str_starts_with( $sql, 'INSERT INTO' ) ? 1 + substr_count( $sql, '), (' ) : 0;
			};
			$post_id                            = md_chat_email_record_inquiry( 42, 'qa@example.test', (object) array(), '', "Visitor: Panel B's drawing", 'vi' );
			self::assertNotNull( $post_id );
			$inserts = array_values( array_filter( $GLOBALS['wpdb']->queries, static fn( string $sql ): bool => str_starts_with( $sql, 'INSERT INTO' ) ) );
			self::assertCount( 1, $inserts );
			self::assertStringContainsString( "'_md_chat_id', '42'", $inserts[0] );
			self::assertStringContainsString( "'_customer_email', 'field_md_inquiry_customer_email'", $inserts[0] );
			self::assertStringContainsString( addslashes( "Visitor: Panel B's drawing" ), $inserts[0] );
			self::assertCount( 2, $GLOBALS['md_mu_test_enqueued_mails'] );
		}

		/**
		 * A failed lead insert leaves the email endpoint retryable and queues no messages.
		 */
		public function test_failed_chat_metadata_returns_an_error_without_mailing(): void {
			$this->answer_row_with(
				array(
					'hash'       => $this->stored_hash(),
					'status'     => 5,
					'anonymized' => 0,
				)
			);
			$GLOBALS['wpdb']->postmeta          = 'wp_postmeta';
			$read                               = $GLOBALS['md_mu_test_db_responder'];
			$GLOBALS['md_mu_test_db_responder'] = static fn( string $sql ): mixed => str_starts_with( $sql, 'INSERT INTO' ) ? false : $read( $sql );
			$response                           = $this->email_request( 42, $this->stored_hash(), 'qa@example.test' );
			self::assertSame( 500, $response->status );
			self::assertSame( array(), $GLOBALS['md_mu_test_inquiries'] );
			self::assertSame( array(), $GLOBALS['md_mu_test_enqueued_mails'] );
		}

		/**
		 * Validates locale detection, multilingual pattern slugs, and saving
		 * inquiry_locale postmeta across all 9 supported languages.
		 */
		public function test_multilingual_locale_extraction_pattern_slugs_and_inquiry_meta(): void {
			// 1. Locale extraction from URLs across all 9 languages.
			self::assertSame( 'en', md_chat_email_page_locale( 'https://metal-divider.com/pattern/agave/' ) );
			self::assertSame( 'zh', md_chat_email_page_locale( 'https://metal-divider.com/zh/pattern/agave/' ) );
			self::assertSame( 'es', md_chat_email_page_locale( 'https://metal-divider.com/es/patterns/' ) );
			self::assertSame( 'pt-br', md_chat_email_page_locale( 'https://metal-divider.com/pt-br/pattern/breeze/' ) );
			self::assertSame( 'de', md_chat_email_page_locale( 'https://metal-divider.com/de/inquiry/' ) );
			self::assertSame( 'fr', md_chat_email_page_locale( 'https://metal-divider.com/fr/patterns/' ) );
			self::assertSame( 'ar', md_chat_email_page_locale( 'https://metal-divider.com/ar/pattern/lotus/' ) );
			self::assertSame( 'id', md_chat_email_page_locale( 'https://metal-divider.com/id/pattern/lotus/' ) );
			self::assertSame( 'vi', md_chat_email_page_locale( 'https://metal-divider.com/vi/pattern/lotus/' ) );

			// 2. Multilingual pattern slug parsing.
			self::assertSame( 'agave', md_chat_email_pattern_slug( 'https://metal-divider.com/zh/pattern/agave/' ) );
			self::assertSame( 'lotus', md_chat_email_pattern_slug( 'https://metal-divider.com/de/pattern/lotus/' ) );
			self::assertSame( 'breeze', md_chat_email_pattern_slug( 'https://staging.metal-divider.com/ar/product/breeze/' ) );

			// 3. Inquiry creation records inquiry_locale and _inquiry_locale.
			$this->answer_row_with(
				array(
					'id'         => 88,
					'hash'       => $this->stored_hash(),
					'status'     => 0,
					'anonymized' => 0,
					'referrer'   => 'https://metal-divider.com/zh/pattern/agave/',
					'nick'       => 'Visitor',
				)
			);
			$res = $this->email_request( 88, $this->stored_hash(), 'chinese-lead@example.com', 'https://metal-divider.com/zh/pattern/agave/' );
			self::assertSame( 200, $res->status );
			$post_id = count( (array) ( $GLOBALS['md_mu_test_inquiries'] ?? array() ) ) + 500;
			$meta    = $GLOBALS['md_mu_test_postmeta'][ $post_id ] ?? array();
			self::assertSame( 'zh', $meta['inquiry_locale'] ?? '' );
			self::assertSame( 'field_md_inquiry_locale', $meta['_inquiry_locale'] ?? '' );
		}

		/**
		 * A chat saved without a localized page still confirms in the stored chat language.
		 */
		public function test_confirmation_uses_the_stored_chat_locale_when_the_column_exists(): void {
			$GLOBALS['md_mu_test_has_chat_locale'] = true;
			$hash                                  = $this->stored_hash();
			$GLOBALS['md_mu_test_db_responder']    = static function ( string $sql ) use ( $hash ) {
				if ( str_contains( $sql, 'FROM lh_chat' ) ) {
					$row = array(
						'id'         => 88,
						'hash'       => $hash,
						'status'     => 0,
						'anonymized' => 0,
					);
					if ( str_contains( $sql, 'chat_locale' ) ) {
						$row['chat_locale'] = 'fr';
					}
					return $row;
				}
				return str_starts_with( $sql, 'UPDATE ' ) ? 1 : null;
			};
			try {
				self::assertSame( 200, $this->email_request( 88, $hash )->status );
				self::assertSame( 'fr', $GLOBALS['md_mu_test_enqueued_mails'][1]['mail']['record']['locale'] );
			} finally {
				unset( $GLOBALS['md_mu_test_has_chat_locale'] );
			}
		}

		/**
		 * Updates lh_chat.chat_locale when the column exists in the database.
		 */
		public function test_updates_chat_locale_column_when_present(): void {
			$GLOBALS['md_mu_test_has_chat_locale'] = true;
			$this->answer_row_with(
				array(
					'id'         => 99,
					'hash'       => $this->stored_hash(),
					'status'     => 0,
					'anonymized' => 0,
				)
			);

			$body = array(
				'chat_id'  => 99,
				'hash'     => $this->stored_hash(),
				'page_url' => 'https://metal-divider.com/de/pattern/lotus/',
				'lang'     => 'de',
			);
			/**
			 * The suite's WP_REST_Request double takes the decoded body as its
			 * first parameter; WordPress's own class takes a method string
			 * there. The double is what runs, so the exception is pinned to
			 * this line.
			 *
			 * @phpstan-ignore-next-line
			 */
			$req = new \WP_REST_Request( $body );
			$res = md_chat_context_respond( $req );
			self::assertSame( 200, $res->status );
			self::assertContains( 'UPDATE lh_chat SET referrer,chat_locale WHERE id', $GLOBALS['wpdb']->queries );

			unset( $GLOBALS['md_mu_test_has_chat_locale'] );
		}

		/**
		 * Inherits the visitor locale from lh_chat.referrer when page_url and lang
		 * are omitted in the POST body, passing the localized code into the queued
		 * mail records and stripping localized "Based on:" footers from transcripts.
		 */
		public function test_inherits_locale_from_stored_referrer_for_confirmation_mail_and_strips_localized_footers(): void {
			$GLOBALS['md_mu_test_enqueued_mails'] = array();
			$GLOBALS['md_mu_test_inquiries']      = array();
			$GLOBALS['md_mu_test_postmeta']       = array();
			$GLOBALS['md_mu_test_transients']     = array();
			$GLOBALS['md_mu_test_lh_msgs']        = array(
				array(
					'user_id' => 0,
					'msg'     => 'أريد عرض سعر لنمط Breeze.',
				),
				array(
					'user_id' => -2,
					'msg'     => "تبلغ نسبة التفريغ لنمط Breeze ‏30%.\n\nبناءً على: Pattern Breeze",
				),
				array(
					'user_id' => -2,
					'msg'     => "Breeze 的镂空率为 30%。\n\n参考来源：Pattern Breeze",
				),
			);

			$this->answer_row_with(
				array(
					'id'         => 144,
					'hash'       => $this->stored_hash(),
					'status'     => 0,
					'anonymized' => 0,
					'referrer'   => '//staging.metal-divider.com/ar/pattern/breeze/',
					'nick'       => 'Visitor',
				)
			);

			// Omit both page_url and lang so locale must be inherited from lh_chat.referrer.
			$res = $this->email_request( 144, $this->stored_hash(), 'arabic-client@example.com' );
			self::assertSame( 200, $res->status );
			self::assertCount( 1, $GLOBALS['md_mu_test_inquiries'] );
			$post_ids = array_keys( $GLOBALS['md_mu_test_inquiries'] );
			$post_id  = $post_ids[0];
			$meta     = $GLOBALS['md_mu_test_postmeta'][ $post_id ] ?? array();
			self::assertSame( 'ar', $meta['inquiry_locale'] ?? '' );
			self::assertSame( 'breeze', $meta['pattern_slug'] ?? '' );
			self::assertStringNotContainsString( 'بناءً على:', (string) ( $meta['message'] ?? '' ) );
			self::assertStringNotContainsString( '参考来源：', (string) ( $meta['message'] ?? '' ) );

			self::assertCount( 2, $GLOBALS['md_mu_test_enqueued_mails'] );
			self::assertSame( 'ar', $GLOBALS['md_mu_test_enqueued_mails'][0]['mail']['record']['locale'] ?? '' );
			self::assertSame( 'ar', $GLOBALS['md_mu_test_enqueued_mails'][1]['mail']['record']['locale'] ?? '' );

			unset( $GLOBALS['md_mu_test_lh_msgs'] );
		}
	}
}

namespace MetalDivider\Inquiry {
	if ( ! class_exists( PostType::class ) ) {
		/**
		 * Stand-in for MetalDivider\Inquiry\PostType.
		 */
		final class PostType {
		}
	}

	if ( ! class_exists( Pattern::class ) ) {
		/**
		 * Stand-in for MetalDivider\Inquiry\Pattern.
		 */
		final class Pattern {
			/**
			 * Resolves a pattern slug for unit tests.
			 *
			 * @param string $slug The pattern slug.
			 * @return array<string, mixed>|null
			 */
			public function resolve( string $slug ): ?array {
				if ( 'breeze' === $slug ) {
					return array(
						'post_id' => 108,
						'name'    => 'Breeze',
						'code'    => 'MD-108',
						'url'     => 'https://metal-divider.com/pattern/breeze/',
					);
				}
				return null;
			}
		}
	}

	if ( ! class_exists( Config::class ) ) {
		/**
		 * Stand-in for MetalDivider\Inquiry\Config.
		 */
		final class Config {
		}
	}
}

namespace MetalDivider\Inquiry\Fields {
	if ( ! class_exists( FieldGroup::class ) ) {
		/**
		 * Stand-in for MetalDivider\Inquiry\Fields\FieldGroup.
		 */
		final class FieldGroup {
			/**
			 * Returns inquiry ACF field keys.
			 *
			 * @return array<string, string>
			 */
			public static function field_keys(): array {
				return array(
					'customer_email' => 'field_md_inquiry_customer_email',
					'message'        => 'field_md_inquiry_message',
				);
			}
		}
	}
}

namespace MetalDivider\Inquiry\Mail {
	if ( ! class_exists( Emails::class ) ) {
		/**
		 * Stand-in for MetalDivider\Inquiry\Mail\Emails.
		 */
		final class Emails {
			/**
			 * Accepts inquiry config.
			 *
			 * @param object $config The inquiry config.
			 */
			public function __construct( object $config ) {
				unset( $config );
			}

			/**
			 * Builds internal notification payload.
			 *
			 * @param array<string, mixed> $record The mail record.
			 * @return array<string, mixed>
			 */
			public function internal( array $record ): array {
				return array(
					'kind'   => 'internal',
					'record' => $record,
				);
			}

			/**
			 * Builds customer confirmation payload.
			 *
			 * @param array<string, mixed> $record The mail record.
			 * @return array<string, mixed>
			 */
			public function confirmation( array $record ): array {
				return array(
					'kind'   => 'confirmation',
					'record' => $record,
				);
			}
		}
	}

	if ( ! class_exists( Queue::class ) ) {
		/**
		 * Stand-in for MetalDivider\Inquiry\Mail\Queue.
		 */
		final class Queue {
			/**
			 * Accepts inquiry config.
			 *
			 * @param object $config The inquiry config.
			 */
			public function __construct( object $config ) {
				unset( $config );
			}

			/**
			 * Enqueues an inquiry email in the test store.
			 *
			 * @param int                  $post_id The inquiry post ID.
			 * @param string               $type    The mail type.
			 * @param array<string, mixed> $mail    The mail payload.
			 * @return void
			 */
			public function enqueue( int $post_id, string $type, array $mail ): void {
				$GLOBALS['md_mu_test_enqueued_mails'][] = array(
					'post_id' => $post_id,
					'type'    => $type,
					'mail'    => $mail,
				);
			}
		}
	}
}

namespace {
	if ( ! function_exists( 'maybe_serialize' ) ) {
		/**
		 * Preserves scalar metadata and serializes structured test values.
		 *
		 * @param mixed $value Metadata to store.
		 */
		function maybe_serialize( mixed $value ): mixed {
			return is_array( $value ) || is_object( $value ) ? serialize( $value ) : $value; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- the test follows the WordPress metadata format.
		}
	}

	if ( ! function_exists( 'wp_delete_post' ) ) {
		/**
		 * Removes the newly created inquiry from the test store.
		 *
		 * @param int  $post_id Inquiry ID.
		 * @param bool $force   Permanently delete the inquiry.
		 */
		function wp_delete_post( int $post_id, bool $force = false ): void {
			if ( $force ) {
				unset( $GLOBALS['md_mu_test_inquiries'][ $post_id ] );
			}
		}
	}
	if ( ! function_exists( 'wp_insert_post' ) ) {
		/**
		 * Inserts a post into the in-memory test store.
		 *
		 * @param array<string, mixed> $postarr  The post data.
		 * @param bool                 $wp_error Whether to return WP_Error on failure.
		 * @return int|\WP_Error
		 */
		function wp_insert_post( array $postarr, bool $wp_error = false ): int|\WP_Error {
			if ( $wp_error && empty( $postarr['post_type'] ) ) {
				return new \WP_Error( 'empty_post_type', 'Missing post type.' );
			}
			$next_id                                     = count( (array) ( $GLOBALS['md_mu_test_inquiries'] ?? array() ) ) + 501;
			$postarr['ID']                               = $next_id;
			$GLOBALS['md_mu_test_inquiries'][ $next_id ] = $postarr;
			return $next_id;
		}
	}

	if ( ! function_exists( 'wp_update_post' ) ) {
		/**
		 * Updates a post in the in-memory test store.
		 *
		 * @param array<string, mixed>|object $postarr  The post data.
		 * @param bool                        $wp_error Whether to return WP_Error on failure.
		 * @return int
		 */
		function wp_update_post( array|object $postarr, bool $wp_error = false ): int {
			unset( $wp_error );
			$arr = (array) $postarr;
			$id  = (int) ( $arr['ID'] ?? 0 );
			if ( $id > 0 ) {
				$existing                               = (array) ( $GLOBALS['md_mu_test_inquiries'][ $id ] ?? array() );
				$GLOBALS['md_mu_test_inquiries'][ $id ] = array_merge( $existing, $arr );
			}
			return $id;
		}
	}
}
