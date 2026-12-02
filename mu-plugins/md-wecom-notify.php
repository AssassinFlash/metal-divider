<?php
/**
 * Plugin Name: MD WeCom notify
 * Description: The LHC notification connector: POST /wp-json/md/v1/wecom/notify — a bearer-authenticated transfer-to-human event, a saved offline leave-message, or a visitor message that has waited past its reminder window, becomes a fresh one-time LHC autologin link and a WeCom textcard to the one configured member (#138, #154, research/lhc-wechat-channel §6 and research/mobile-wecom-workflow §7).
 *
 * A must-use plugin: the connector is a property of the site itself, and it
 * must keep answering while a regular plugin is being activated, updated or
 * broken.
 *
 * @package Md\Mu
 */

declare( strict_types = 1 );

add_action( 'rest_api_init', 'md_wecom_notify_register' );
add_action( 'md_inquiry_submitted', 'md_wecom_notify_inquiry_submitted', 10, 3 );
add_action( 'md_inquiry_internal_mail_sent', 'md_wecom_notify_inquiry_mail_sent', 10, 2 );

/**
 * The connector's settings, one option: the inbound bearer token the LHC
 * webhook presents, the LHC REST credentials the link is generated through,
 * and the WeCom application the card is sent by. The secret values never
 * live in the repository; the environment variables override the option,
 * for local runs and the deployment's secret injection.
 *
 * @param string $key The setting's name: bearer_token, lhc_base_url, lhc_username, lhc_api_key, wecom_corp_id, wecom_secret, wecom_agent_id or wecom_to_user.
 * @return string The setting's value, '' when unset.
 */
function md_wecom_notify_setting( string $key ): string {
	$env_names = array(
		'bearer_token'           => 'MD_WECOM_NOTIFY_TOKEN',
		'lhc_api_key'            => 'MD_WECOM_LHC_API_KEY',
		'wecom_corp_id'          => 'MD_WECOM_CORP_ID',
		'wecom_secret'           => 'MD_WECOM_SECRET',
		'wecom_agent_id'         => 'MD_WECOM_AGENT_ID',
		'wecom_callback_token'   => 'MD_WECOM_CALLBACK_TOKEN',
		'wecom_callback_aes_key' => 'MD_WECOM_CALLBACK_AES_KEY',
	);
	$env       = getenv( $env_names[ $key ] ?? '' );
	if ( false !== $env && '' !== $env ) {
		return $env;
	}
	$options = get_option( 'md_wecom_notify', array() );
	if ( ! is_array( $options ) ) {
		return '';
	}
	$value = $options[ $key ] ?? '';
	return is_scalar( $value ) ? (string) $value : '';
}

/**
 * Whether the request's Authorization header carries the connector's bearer
 * token: the constant-time comparison, so a token's prefix leaks nothing,
 * and a non-Bearer scheme or a token-less site refuses everything.
 *
 * @param string $header The Authorization header's value, '' when absent.
 * @return bool Whether the request may ask for a notification.
 */
function md_wecom_notify_bearer_ok( string $header ): bool {
	$expected = md_wecom_notify_setting( 'bearer_token' );
	if ( '' === $expected || 1 !== preg_match( '/^Bearer (\S++)$/', $header, $matches ) ) {
		return false;
	}
	return hash_equals( $expected, $matches[1] );
}

/**
 * The notification request, end to end: the bearer gate, the event's
 * validation, the chat's state gate and cooldown, the rate ceiling, the
 * fresh one-time link, the card. The input is what the route adapter
 * receives (the Authorization header and the decoded JSON body). The
 * return is this handler's own result — a status and a body — not the
 * HTTP response. The route adapter turns every 200 into an empty 204, so
 * every skip's reason is recorded here and written to the site's error
 * log: an ignored event, a chat the gate will not card, a busy lock, a
 * cooldown, the rate ceiling, and a payload the template did not carry.
 * A card that never left is never silent.
 *
 * @param array<string, mixed> $input The request: 'header' the Authorization header, 'body' the decoded JSON body.
 * @return array{status: int, body: array<string, mixed>} The handler's result, not the HTTP response the route sends.
 */
function md_wecom_notify_handle( array $input ): array {
	$header = (string) ( $input['header'] ?? '' );
	$body   = is_array( $input['body'] ?? null ) ? $input['body'] : array();

	if ( ! md_wecom_notify_bearer_ok( $header ) ) {
		return array(
			'status' => 401,
			'body'   => array( 'error' => array( 'code' => 'unauthorized' ) ),
		);
	}

	$event_name = $body['event'] ?? null;
	$chat       = $body['chat'] ?? null;
	$chat_id    = is_array( $chat ) ? ( $chat['id'] ?? null ) : null;
	if ( is_string( $chat_id ) && ctype_digit( $chat_id ) ) {
		$chat_id = (int) $chat_id;
	}
	if ( ! is_string( $event_name ) || '' === $event_name || ! is_array( $chat ) || ! is_int( $chat_id ) || $chat_id <= 0 ) {
		return array(
			'status' => 400,
			'body'   => array( 'error' => array( 'code' => 'bad_request' ) ),
		);
	}

	// The saved leave-message and the visitor email saved in-chat are not later visitor messages, so the addmsguser window does not hold them.
	if ( ! in_array(
		$event_name,
		array(
			'chat.genericbot_chat_command_transfer',
			'chat.chat_transfered',
			'chat.addmsguser',
			'chat.chat_offline_request_saved',
			'chat.visitor_email_saved',
		),
		true
	) ) {
		md_wecom_notify_log_skip( $chat_id, $event_name, 'ignored' );
		return array(
			'status' => 200,
			'body'   => array(
				'sent'   => false,
				'reason' => 'ignored',
			),
		);
	}

	$required = array( 'lhc_base_url', 'lhc_username', 'lhc_api_key', 'wecom_corp_id', 'wecom_secret', 'wecom_agent_id', 'wecom_to_user' );
	foreach ( $required as $key ) {
		if ( '' === md_wecom_notify_setting( $key ) ) {
			return array(
				'status' => 503,
				'body'   => array( 'error' => array( 'code' => 'not_configured' ) ),
			);
		}
	}

	$now  = time();
	$gate = md_wecom_notify_gate( $event_name, $chat, $body, $now, array_key_exists( $chat_id, md_wecom_notify_notified_chats() ) );
	if ( ! $gate['send'] ) {
		md_wecom_notify_log_skip( $chat_id, $event_name, $gate['reason'] );
		return array(
			'status' => 200,
			'body'   => array(
				'sent'   => false,
				'reason' => $gate['reason'],
			),
		);
	}

	if ( ! md_wecom_notify_lock( $chat_id ) ) {
		md_wecom_notify_log_skip( $chat_id, $event_name, 'busy' );
		return array(
			'status' => 200,
			'body'   => array(
				'sent'   => false,
				'reason' => 'busy',
			),
		);
	}

	try {
		$notified     = md_wecom_notify_notified_chats();
		$cooldown_key = 'chat.visitor_email_saved' === $event_name ? 'email:' . $chat_id : $chat_id;
		if ( array_key_exists( $cooldown_key, $notified ) && $now - $notified[ $cooldown_key ] < $gate['window'] ) {
			md_wecom_notify_log_skip( $chat_id, $event_name, 'cooldown' );
			return array(
				'status' => 200,
				'body'   => array(
					'sent'   => false,
					'reason' => 'cooldown',
				),
			);
		}

		$rate_reason = md_wecom_notify_rate_reason( md_wecom_notify_recent_sends() );
		if ( '' !== $rate_reason ) {
			md_wecom_notify_log_skip( $chat_id, $event_name, $rate_reason );
			return array(
				'status' => 200,
				'body'   => array(
					'sent'   => false,
					'reason' => $rate_reason,
				),
			);
		}

		$link = md_wecom_notify_autologin_link( $chat_id );
		if ( null === $link ) {
			return array(
				'status' => 502,
				'body'   => array( 'error' => array( 'code' => 'upstream' ) ),
			);
		}

		$msg_obj = is_array( $body['msg'] ?? null ) ? $body['msg'] : array();

		$sent = md_wecom_notify_send_card( $chat_id, $link, $chat, $msg_obj );
		if ( ! $sent ) {
			return array(
				'status' => 502,
				'body'   => array( 'error' => array( 'code' => 'upstream' ) ),
			);
		}

		md_wecom_notify_remember_chat( $cooldown_key );
		md_wecom_notify_remember_send();
	} finally {
		md_wecom_notify_unlock( $chat_id );
	}

	return array(
		'status' => 200,
		'body'   => array( 'sent' => true ),
	);
}

/**
 * Sends a WeCom textcard when a visitor saves their email in the live chat
 * widget, even while the conversation is still handled by the bot (status 5).
 * When the connector is not configured in the current environment, returns a
 * non-failing skipped status so the email save itself always succeeds.
 *
 * @param int    $chat_id  The chat that owns the email.
 * @param string $email    The visitor's saved email address.
 * @param string $referrer The page URL where the chat is taking place.
 * @param string $summary  Optional latest visitor question or summary.
 * @param string $locale   Optional visitor locale.
 * @return array{status: int, body: array<string, mixed>} The handler's result.
 */
function md_wecom_notify_visitor_email( int $chat_id, string $email, string $referrer = '', string $summary = '', string $locale = '' ): array {
	$token = md_wecom_notify_setting( 'bearer_token' );
	if ( '' === $token ) {
		return array(
			'status' => 200,
			'body'   => array(
				'sent'   => false,
				'reason' => 'not_configured',
			),
		);
	}

	$summary = trim( $summary );
	$chat    = array(
		'id'       => $chat_id,
		'status'   => 5,
		'nick'     => $email,
		'email'    => $email,
		'referrer' => $referrer,
	);
	if ( '' !== $locale ) {
		$chat['chat_locale'] = $locale;
	}

	return md_wecom_notify_handle(
		array(
			'header' => 'Bearer ' . $token,
			'body'   => array(
				'event' => 'chat.visitor_email_saved',
				'chat'  => $chat,
				'msg'   => array(
					'msg' => '' !== $summary ? 'Email left in chat: ' . $email . ' — ' . $summary : 'Email left in chat: ' . $email,
				),
			),
		)
	);
}

/**
 * Runs a notification after the web server has closed the visitor response.
 *
 * @param callable $callback The notification to send.
 */
function md_wecom_notify_after_response( callable $callback ): void {
	register_shutdown_function(
		static function () use ( $callback ): void {
			if ( function_exists( 'litespeed_finish_request' ) ) {
				litespeed_finish_request();
			} elseif ( function_exists( 'fastcgi_finish_request' ) ) {
				fastcgi_finish_request();
			} else {
				return;
			}
			$callback();
		}
	);
}

/**
 * Schedules the fast path without a network call on the submission request.
 *
 * @param int                  $inquiry_id The saved inquiry.
 * @param array<string, mixed> $record     The submission snapshot.
 * @param string               $locale     The visitor's language.
 */
function md_wecom_notify_inquiry_submitted( int $inquiry_id, array $record, string $locale ): void {
	md_wecom_notify_after_response( static fn () => md_wecom_notify_inquiry( $inquiry_id, $record, $locale ) );
}

/**
 * Retries a missing card after the internal notification leaves the queue.
 *
 * @param int  $inquiry_id The saved inquiry.
 * @param bool $test_mode  Whether the queue redirected the email to a test mailbox.
 */
function md_wecom_notify_inquiry_mail_sent( int $inquiry_id, bool $test_mode ): void {
	md_wecom_notify_inquiry( $inquiry_id, array(), '', $test_mode );
}

/**
 * Delivers the web inquiry card once for the submission and mail callbacks.
 *
 * @param int                  $inquiry_id The saved inquiry.
 * @param array<string, mixed> $record     The fast path's snapshot, empty on a queue retry.
 * @param string               $locale     The submission language.
 * @param bool                 $test_mode  Whether the queue used a test recipient.
 * @return bool Whether this call delivered a card.
 */
function md_wecom_notify_inquiry( int $inquiry_id, array $record, string $locale, bool $test_mode = false ): bool {
	if ( ( defined( 'MD_WECOM_NOTIFY_MUTE' ) && true === MD_WECOM_NOTIFY_MUTE )
		|| '1' === md_wecom_notify_setting( 'mute_inquiry' )
		|| ( '1' !== md_wecom_notify_setting( 'allow_in_test_mode' )
			&& ( $test_mode || defined( 'MD_INQUIRY_TEST_RECIPIENT' ) || '' !== (string) get_option( 'md_inquiry_test_recipient', '' ) ) )
		|| '' !== get_post_meta( $inquiry_id, '_md_chat_id', true )
		|| (int) get_post_meta( $inquiry_id, '_md_wecom_notified_at', true ) > 0 ) {
		return false;
	}

	$lock = 'md_wecom_notify_inq_lock_' . $inquiry_id;
	if ( ! md_wecom_notify_acquire( $lock ) ) {
		return false;
	}
	try {
		// A concurrent worker may have delivered the card since this request primed post meta.
		wp_cache_delete( $inquiry_id, 'post_meta' );
		$meta = get_post_meta( $inquiry_id );
		if ( (int) ( $meta['_md_wecom_notified_at'][0] ?? 0 ) > 0 || '' !== md_wecom_notify_rate_reason( md_wecom_notify_recent_sends() ) ) {
			return false;
		}
		if ( array() === $record ) {
			foreach ( array(
				'name'           => 'customer_name',
				'company'        => 'customer_company',
				'country'        => 'customer_country',
				'email'          => 'customer_email',
				'scope'          => 'project_scope',
				'quantity'       => 'project_quantity',
				'message'        => 'message',
				'pattern_name'   => 'pattern_name',
				'quote_intent'   => 'quote_intent',
				'submitted_time' => 'submitted_time',
				'source_page'    => 'source_page',
				'source_module'  => 'source_module',
			) as $field => $meta_key ) {
				$record[ $field ] = $meta[ $meta_key ][0] ?? '';
			}
			$locale = (string) ( $meta['inquiry_locale'][0] ?? '' );
		}
		$pattern = (string) ( $record['pattern_name'] ?? '' );
		$source  = implode( '/', array_filter( array( $record['source_page'] ?? '', $record['source_module'] ?? '' ) ) );
		$stamp   = trim( (string) ( $meta['submitted_time'][0] ?? $record['submitted_time'] ?? '' ) . ' UTC · ' . $source );
		$contact = implode( ' · ', array_filter( array( $record['name'] ?? '', $record['company'] ?? '', $record['country'] ?? '', $record['email'] ?? '' ) ) );
		$details = implode( ' · ', array_filter( array( $record['quote_intent'] ?? '', $record['scope'] ?? '', $record['quantity'] ?? '', mb_strcut( (string) ( $record['message'] ?? '' ), 0, 120, 'UTF-8' ) ) ) );
		// The three content budgets plus the fixed WeCom div tags fit in 512 UTF-8 bytes.
		$description = sprintf(
			'<div class="gray">%s</div><div class="normal">%s</div><div class="highlight">%s</div>',
			mb_strcut( htmlspecialchars( $stamp ), 0, 96, 'UTF-8' ),
			mb_strcut( htmlspecialchars( $contact ), 0, 160, 'UTF-8' ),
			mb_strcut( htmlspecialchars( $details ), 0, 173, 'UTF-8' )
		);
		$sent        = md_wecom_notify_send_textcard(
			sprintf( 'New Inquiry #%d [%s] — %s', $inquiry_id, strtoupper( $locale ), '' === $pattern ? 'General' : $pattern ),
			$description,
			admin_url( 'post.php?post=' . $inquiry_id . '&action=edit' ),
			'View',
			true
		);
		if ( $sent ) {
			update_post_meta( $inquiry_id, '_md_wecom_notified_at', time() );
			md_wecom_notify_remember_send();
		}
		return $sent;
	} finally {
		delete_option( $lock );
	}
}

/**
 * The chat's notification lock, WordPress's own atomic mechanism: an
 * add_option whose name is taken is refused, so of two concurrent first
 * events for one chat only the winner reaches the upstreams — the loser
 * is answered busy, not with a second card. A lock held past its window
 * (a request that died mid-flight) is taken over, the way WordPress's own
 * upgrader lock is.
 *
 * @param int $chat_id The chat to notify.
 * @return bool Whether this request holds the chat's lock.
 */
function md_wecom_notify_lock( int $chat_id ): bool {
	return md_wecom_notify_acquire( 'md_wecom_notify_lock_' . $chat_id );
}

/**
 * Reserves an outbound notification while its upstream calls are in flight.
 *
 * @param string $name The option for this chat or inquiry.
 * @return bool Whether this worker acquired the option.
 */
function md_wecom_notify_acquire( string $name ): bool {
	$now = time();
	if ( add_option( $name, $now, '', false ) ) {
		return true;
	}
	$held = get_option( $name );
	if ( is_numeric( $held ) && (int) $held < $now - 300 ) {
		delete_option( $name );
		return (bool) add_option( $name, $now, '', false );
	}
	return false;
}

/**
 * Releases the chat's lock: it is a hand-off, not a record.
 *
 * @param int $chat_id The chat whose lock is released.
 */
function md_wecom_notify_unlock( int $chat_id ): void {
	delete_option( 'md_wecom_notify_lock_' . $chat_id );
}

/**
 * A chat field's integer value: LHC's raw JSON template writes numbers,
 * and a quoted template field hands the same value over as a numeric
 * string.
 *
 * @param mixed $value The field's value.
 * @return int|null The integer, or null when the value is not a non-negative integer.
 */
function md_wecom_notify_int_field( mixed $value ): ?int {
	if ( is_int( $value ) ) {
		return $value;
	}
	if ( is_string( $value ) && '' !== $value && ctype_digit( $value ) ) {
		return (int) $value;
	}
	return null;
}

/**
 * Whether this event may become a card, and why not when it may not.
 *
 * The chat's status is the fact the first connector ignored (#154): the
 * transfer command marks a bot-accepted chat STATUS_PENDING_CHAT (0), and
 * a human acceptance moves it to STATUS_ACTIVE_CHAT (1); a closed (2),
 * chatbox (3), operators (4) or bot (5) chat is not a conversation an
 * operator can join from a card (lib/models/lhchat/erlhcoreclassmodelchat.php:728-733).
 * The transfer command's offline branch dispatches the same event with
 * is_online false and leaves the chat's status untouched
 * (lib/core/lhgenericbot/actionTypes/lhgenericbotactioncommand.php:44-56),
 * so that event never cards. The closechat command dispatches the same
 * event name while the chat is still open but about to close, and carries
 * no is_online either (lhgenericbotactioncommand.php:216-267), so the
 * command the REST template carries is what refuses it: a card that opens
 * an inbox for a chat the bot closes in the same breath is useless.
 *
 * A transfer event cards immediately: a handoff has a new recipient, and
 * the transfer is not the visitor's next message. A visitor message is a
 * reminder only when the chat has waited: a pending chat for more than ten
 * minutes since its first card, or an active chat whose operator last spoke
 * more than three minutes ago (research/mobile-wecom-workflow §7; both
 * windows are the site's trade-off, not LHC's or WeCom's). An accepted chat
 * whose operator has not spoken yet has no last-spoke time to wait for, so
 * the visitor's message is carded at once; the connector's rate ceiling
 * still applies. A pending chat
 * whose first card never left is not held back by that window: the next
 * event retries it, so a failed delivery cannot silence ten minutes of
 * visitor messages. A timestamp ahead of this server's clock is not a
 * window: it is answered as such, not folded into not_due.
 *
 * @param string               $event_name The event's LHC name.
 * @param array<string, mixed> $chat       The event's chat object.
 * @param array<string, mixed> $body       The whole event body, is_online's and command's home.
 * @param int                  $now        The time the decision is made at.
 * @param bool                 $carded     Whether this chat already has a delivered card inside the cooldown horizon.
 * @return array{send: bool, reason: string, window: int} Whether to send, the reason when not, and the chat's cooldown window in seconds.
 */
function md_wecom_notify_gate( string $event_name, array $chat, array $body, int $now, bool $carded = false ): array {
	$status = md_wecom_notify_int_field( $chat['status'] ?? null );
	if ( null === $status ) {
		return array(
			'send'   => false,
			'reason' => 'status_missing',
			'window' => 0,
		);
	}

	// The transfer command's offline branch leaves the chat's status
	// untouched (a stopchat leaves STATUS_BOT_CHAT, 5) and dispatches the
	// same event with is_online false. That fact is the reason, so it is
	// read before the inbox check; an online transfer of a chat outside
	// the inbox is still status_not_notifiable.
	if ( 'chat.genericbot_chat_command_transfer' === $event_name ) {
		if ( isset( $body['command'] ) && 'closechat' === $body['command'] ) {
			return array(
				'send'   => false,
				'reason' => 'closing',
				'window' => 0,
			);
		}
		if ( ! array_key_exists( 'is_online', $body ) ) {
			return array(
				'send'   => false,
				'reason' => 'is_online_missing',
				'window' => 0,
			);
		}
		if ( false === $body['is_online'] ) {
			return array(
				'send'   => false,
				'reason' => 'offline',
				'window' => 0,
			);
		}
		if ( true !== $body['is_online'] ) {
			return array(
				'send'   => false,
				'reason' => 'is_online_invalid',
				'window' => 0,
			);
		}
	}

	if ( 'chat.visitor_email_saved' === $event_name ) {
		if ( ! in_array( $status, array( 0, 1, 5 ), true ) ) {
			return array(
				'send'   => false,
				'reason' => 'status_not_notifiable',
				'window' => 0,
			);
		}
		return array(
			'send'   => true,
			'reason' => '',
			'window' => 60,
		);
	}

	if ( 0 !== $status && 1 !== $status ) {
		return array(
			'send'   => false,
			'reason' => 'status_not_notifiable',
			'window' => 0,
		);
	}
	$window = 0 === $status ? 600 : 180;

	if ( 'chat.addmsguser' === $event_name ) {
		if ( 0 === $status ) {
			$pending_since = md_wecom_notify_int_field( $chat['pnd_time'] ?? null );
			if ( null === $pending_since || $pending_since <= 0 ) {
				return array(
					'send'   => false,
					'reason' => 'pnd_time_missing',
					'window' => 0,
				);
			}
			if ( $carded ) {
				if ( $now < $pending_since ) {
					return array(
						'send'   => false,
						'reason' => 'timestamp_in_future',
						'window' => 0,
					);
				}
				if ( $now - $pending_since <= 600 ) {
					return array(
						'send'   => false,
						'reason' => 'not_due',
						'window' => 0,
					);
				}
			}
		} else {
			$operator_spoke = md_wecom_notify_int_field( $chat['last_op_msg_time'] ?? null );
			if ( null === $operator_spoke || $operator_spoke <= 0 ) {
				// Accepted, but the operator has not spoken yet. That is not a
				// reason to drop the visitor's first messages; the rate ceiling
				// still applies.
				return array(
					'send'   => true,
					'reason' => '',
					'window' => $window,
				);
			}
			if ( $now < $operator_spoke ) {
				return array(
					'send'   => false,
					'reason' => 'timestamp_in_future',
					'window' => 0,
				);
			}
			if ( $now - $operator_spoke <= 180 ) {
				return array(
					'send'   => false,
					'reason' => 'not_due',
					'window' => 0,
				);
			}
		}
	}

	return array(
		'send'   => true,
		'reason' => '',
		'window' => $window,
	);
}

/**
 * The chats with a card inside the cooldown horizon, pruned on the same
 * read: the map is [chat ID => the time of its last delivered card], and
 * an entry older than the hour that holds both windows is dropped. A
 * record's age, not a cron, ends a chat's cooldown; an offline event or
 * a skipped send never writes one (#154). Email-save cards use a distinct
 * `'email:<id>'` key so saving an email never blocks an operator transfer
 * card (or vice versa) on the same chat.
 *
 * @return array<int|string, int> The chat keys inside the horizon, each with the time it last notified.
 */
function md_wecom_notify_notified_chats(): array {
	$stored = get_option( 'md_wecom_notify_chats', array() );
	if ( ! is_array( $stored ) ) {
		return array();
	}
	$horizon = time() - 3600;
	$chats   = array();
	foreach ( $stored as $id => $when ) {
		if ( ! is_int( $when ) || $when <= $horizon ) {
			continue;
		}
		if ( is_numeric( $id ) ) {
			$chats[ (int) $id ] = $when;
		} elseif ( 1 === preg_match( '/^email:\d+$/', $id ) ) {
			$chats[ $id ] = $when;
		}
	}
	return $chats;
}

/**
 * Records one delivered card as the chat's cooldown, pruning the expired
 * records in the same write. This is the only writer: a card that did not
 * leave leaves no record, so the next event can still try.
 *
 * @param int|string $chat_key The chat key that just received a card.
 */
function md_wecom_notify_remember_chat( int|string $chat_key ): void {
	$chats              = md_wecom_notify_notified_chats();
	$chats[ $chat_key ] = time();
	update_option( 'md_wecom_notify_chats', $chats );
}

/**
 * The delivered cards inside WeCom's one-hour window, pruned on read.
 *
 * @return array<int, int> The send times inside the hour.
 */
function md_wecom_notify_recent_sends(): array {
	$stored = get_option( 'md_wecom_notify_sends', array() );
	if ( ! is_array( $stored ) ) {
		return array();
	}
	$horizon = time() - 3600;
	$sends   = array();
	foreach ( $stored as $when ) {
		if ( is_int( $when ) && $when > $horizon ) {
			$sends[] = $when;
		}
	}
	return $sends;
}

/**
 * Why the next card would break WeCom's own ceiling, '' while it would
 * not: 30 messages per minute and 1000 per hour to one member of one
 * application, with the overflow dropped without delivery (WeCom,
 * message/send, https://developer.work.weixin.qq.com/document/path/90236:
 * "每应用对同一个成员不可超过30次/分钟，1000次/小时，超过部分会被丢弃不下发";
 * the ticket states the same policy, #154).
 *
 * @param array<int, int> $sends The delivered cards inside the hour.
 * @return string The skip's reason, '' when the card is inside the ceiling.
 */
function md_wecom_notify_rate_reason( array $sends ): string {
	$now         = time();
	$last_minute = 0;
	foreach ( $sends as $when ) {
		if ( $when > $now - 60 ) {
			++$last_minute;
		}
	}
	if ( $last_minute >= 30 ) {
		return 'rate_limited_minute';
	}
	if ( count( $sends ) >= 1000 ) {
		return 'rate_limited_hour';
	}
	return '';
}

/**
 * Records one delivered card in the rate ceiling's sliding window.
 */
function md_wecom_notify_remember_send(): void {
	$sends   = md_wecom_notify_recent_sends();
	$sends[] = time();
	update_option( 'md_wecom_notify_sends', $sends );
}

/**
 * Records a skipped card that must not be silent: the route adapter's 204
 * carries no body, so every skip's reason lands in the site's error log —
 * an event outside the four the connector serves, a chat the gate will
 * not card, a busy lock, a cooldown, the rate ceiling, or a payload shape
 * the LHC template did not carry. The reason is one of the connector's
 * own strings, so the line carries no visitor text and no credential.
 *
 * @param int    $chat_id    The chat the card was for.
 * @param string $event_name The event's name, as the webhook named it.
 * @param string $reason     The connector's own reason the card was skipped.
 */
function md_wecom_notify_log_skip( int $chat_id, string $event_name, string $reason ): void {
	// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- the site's own error log channel; the line carries no credential and no visitor text.
	error_log( sprintf( '[md-wecom-notify] skipped chat #%d event %s: %s', $chat_id, $event_name, $reason ) );
}

/**
 * The mobile operator page for this chat. LHC appends this route under the
 * admin site access after autologin, so the card opens mdmobile/chat/<id>
 * and not the desktop back office.
 *
 * @param int $chat_id The chat the link opens.
 * @return string The route the autologin link carries.
 */
function md_wecom_notify_chat_route( int $chat_id ): string {
	return 'mdmobile/chat/' . $chat_id;
}

/**
 * The one-time link into the chat's mobile operator page, from LHC's
 * generateautologin: the route pins the chat, the TTL is the hour the
 * research allows (the API caps it at 3600), and the nonce is the LHC's
 * own — the connector holds no long-term credential in what it sends on.
 * A transport error earns one retry; an answer that is not a link is
 * final on the first attempt.
 *
 * @param int $chat_id The chat the link opens.
 * @return string|null The link, or null when the LHC did not return one.
 */
function md_wecom_notify_autologin_link( int $chat_id ): ?string {
	$base = rtrim( md_wecom_notify_setting( 'lhc_base_url' ), '/' );
	$user = md_wecom_notify_setting( 'lhc_username' );
	if ( '' === $base || '' === $user ) {
		return null;
	}

	$attempts = 0;
	$response = null;
	while ( $attempts < 2 ) {
		++$attempts;
		$response = wp_remote_post(
			$base . '/index.php/restapi/generateautologin',
			array(
				'timeout' => 10,
				'headers' => array(
					'Content-Type'  => 'application/json',
					// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- HTTP Basic auth's own encoding of the LHC REST credentials, not obfuscation: it is what erLhcoreClassRestAPIHandler::validateRequest() reads.
					'Authorization' => 'Basic ' . base64_encode( $user . ':' . md_wecom_notify_setting( 'lhc_api_key' ) ),
				),
				'body'    => (string) wp_json_encode(
					array(
						'r' => md_wecom_notify_chat_route( $chat_id ),
						'l' => $user,
						't' => 3600,
					)
				),
			)
		);
		if ( ! is_wp_error( $response ) ) {
			break;
		}
		md_wecom_notify_log_failure( 'lhc_autologin', 'network_error', 0, $attempts );
	}

	$status = (int) wp_remote_retrieve_response_code( $response );
	if ( 200 !== $status ) {
		md_wecom_notify_log_failure( 'lhc_autologin', 'http_error', $status, $attempts );
		return null;
	}
	$decoded = json_decode( wp_remote_retrieve_body( $response ), true );
	if ( ! is_array( $decoded ) || false !== ( $decoded['error'] ?? true ) || ! is_string( $decoded['result'] ?? null ) || '' === $decoded['result'] ) {
		md_wecom_notify_log_failure( 'lhc_autologin', 'bad_reply', $status, $attempts );
		return null;
	}
	return $decoded['result'];
}

/**
 * The log line of one upstream failure: which side, what kind, which HTTP
 * status, how many attempts — and nothing else. No URL, no body, no
 * credential: the WeCom token query carries the secret, and the LHC
 * answer is a visitor's message.
 *
 * @param string $side     The upstream that failed: lhc_autologin, wecom_token or wecom_send.
 * @param string $kind     The failure's kind: network_error, http_error, bad_reply, api_error or api_error_<errcode>.
 * @param int    $status   The HTTP status, 0 for a transport error.
 * @param int    $attempts How many attempts were made.
 * @return void
 */
function md_wecom_notify_log_failure( string $side, string $kind, int $status, int $attempts ): void {
	// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- the site's own error log channel, recorded the way md-error-recorder configures it; see the docblock for what the line deliberately leaves out.
	error_log( sprintf( '[md-wecom-notify] %s failed after %d attempt(s): %s http=%d', $side, $attempts, $kind, $status ) );
}

/**
 * Resolves a non-EN language tag for WeCom notification titles.
 *
 * @param array<string, mixed> $chat The chat payload.
 * @return string Non-empty tag like ' [ZH]' when non-EN, '' for English or unspecified.
 */
function md_wecom_notify_locale_tag( array $chat ): string {
	$raw = '';
	if ( isset( $chat['chat_locale'] ) && is_string( $chat['chat_locale'] ) ) {
		$raw = trim( $chat['chat_locale'] );
	}
	if ( '' === $raw && isset( $chat['referrer'] ) && is_string( $chat['referrer'] ) ) {
		if ( function_exists( 'md_chat_email_page_locale' ) ) {
			$raw = md_chat_email_page_locale( $chat['referrer'] );
		} else {
			$path = (string) wp_parse_url( $chat['referrer'], PHP_URL_PATH );
			if ( preg_match( '#^/(zh|es|pt-br|de|fr|ar|id|vi)(?:/|$)#i', $path, $matches ) ) {
				$raw = strtolower( $matches[1] );
			}
		}
	}
	if ( '' === $raw || 'en' === strtolower( $raw ) ) {
		return '';
	}
	$canonical = strtolower( $raw );
	if ( 'zh-hans' === $canonical || 'zh-cn' === $canonical ) {
		$canonical = 'zh';
	}
	return ' [' . strtoupper( $canonical ) . ']';
}

/**
 * The textcard to the one configured member, through WeCom's message/send.
 * The send runs at most twice: once on the cached-or-fresh token, and once
 * more — no further — when the API names the token's age (40014, 42001) as
 * the reason, with a fresh token for that second attempt alone. A
 * transport error earns the same single second attempt; an API refusal
 * that is not the token's age is final.
 *
 * @param int                  $chat_id The chat the card's link opens.
 * @param string               $link    The one-time autologin link.
 * @param array<string, mixed> $chat    The event's chat object: nick builds the card's title.
 * @param array<string, mixed> $msg     The event's msg object, empty when the event carries none.
 * @return bool Whether the card was delivered.
 */
function md_wecom_notify_send_card( int $chat_id, string $link, array $chat, array $msg ): bool {
	$nick       = is_string( $chat['nick'] ?? null ) && '' !== trim( (string) $chat['nick'] ) ? trim( (string) $chat['nick'] ) : 'Visitor';
	$text       = is_string( $msg['msg'] ?? null ) && '' !== trim( (string) $msg['msg'] ) ? trim( (string) $msg['msg'] ) : 'Open the live chat conversation and reply to the visitor.';
	$locale_tag = md_wecom_notify_locale_tag( $chat );

	return md_wecom_notify_send_textcard( sprintf( 'Live chat #%d%s — %s', $chat_id, $locale_tag, $nick ), mb_substr( $text, 0, 120 ), $link, 'Open' );
}

/**
 * Sends a byte-bounded textcard through the configured WeCom application.
 *
 * @param string $title       Card title.
 * @param string $description Card description.
 * @param string $link        Destination opened by the card.
 * @param string $button      WeCom button label.
 * @param bool   $deduplicate Suppress an identical inquiry card if its delivery receipt was lost.
 * @return bool Whether WeCom accepted the card for the configured member.
 */
function md_wecom_notify_send_textcard( string $title, string $description, string $link, string $button, bool $deduplicate = false ): bool {
	$to_user = md_wecom_notify_setting( 'wecom_to_user' );
	$agent   = (int) md_wecom_notify_setting( 'wecom_agent_id' );
	if ( '' === $to_user || $agent <= 0 ) {
		return false;
	}
	$payload = array(
		'touser'   => $to_user,
		'msgtype'  => 'textcard',
		'agentid'  => $agent,
		'textcard' => array(
			'title'       => mb_strcut( $title, 0, 128, 'UTF-8' ),
			'description' => mb_strcut( $description, 0, 512, 'UTF-8' ),
			'url'         => $link,
			'btntxt'      => $button,
		),
	);

	if ( $deduplicate ) {
		$payload['enable_duplicate_check'] = 1;
	}

	$attempts    = 0;
	$token_stale = false;
	while ( $attempts < 2 ) {
		++$attempts;
		$token = md_wecom_notify_access_token( $token_stale );
		if ( null === $token ) {
			return false;
		}

		$transport_tries = 0;
		$response        = null;
		while ( $transport_tries < 2 ) {
			++$transport_tries;
			$response = wp_remote_post(
				'https://qyapi.weixin.qq.com/cgi-bin/message/send?access_token=' . rawurlencode( $token ),
				array(
					'timeout' => 10,
					'headers' => array( 'Content-Type' => 'application/json' ),
					'body'    => (string) wp_json_encode( $payload ),
				)
			);
			if ( ! is_wp_error( $response ) ) {
				break;
			}
			md_wecom_notify_log_failure( 'wecom_send', 'network_error', 0, $transport_tries );
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $status ) {
			md_wecom_notify_log_failure( 'wecom_send', 'http_error', $status, $attempts );
			return false;
		}
		$decoded = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $decoded ) ) {
			md_wecom_notify_log_failure( 'wecom_send', 'bad_reply', $status, $attempts );
			return false;
		}
		$errcode = (int) ( $decoded['errcode'] ?? 1 );
		if ( 0 === $errcode ) {
			return empty( $decoded['invaliduser'] ) && empty( $decoded['unlicenseduser'] );
		}
		if ( in_array( $errcode, array( 40014, 42001 ), true ) && ! $token_stale ) {
			$token_stale = true;
			continue;
		}
		md_wecom_notify_log_failure( 'wecom_send', 'api_error_' . $errcode, $status, $attempts );
		return false;
	}

	return false;
}

/**
 * The application's access_token, cached for the hour WeCom grants it: the
 * transient holds the token with its expiry, and a missing, expired or
 * forcibly invalidated cache is refreshed from gettoken, whose own
 * transport error earns one retry.
 *
 * @param bool $fresh Whether the cache is to be ignored, as a 40014/42001 send makes it.
 * @return string|null The token, or null when WeCom did not return one.
 */
function md_wecom_notify_access_token( bool $fresh = false ): ?string {
	if ( ! $fresh ) {
		$cache = get_transient( 'md_wecom_notify_token' );
		if ( is_array( $cache ) && is_string( $cache['token'] ?? null ) && '' !== $cache['token'] && (int) ( $cache['expires'] ?? 0 ) > time() ) {
			return $cache['token'];
		}
	}

	$corp_id = md_wecom_notify_setting( 'wecom_corp_id' );
	$secret  = md_wecom_notify_setting( 'wecom_secret' );
	if ( '' === $corp_id || '' === $secret ) {
		return null;
	}

	$attempts = 0;
	$response = null;
	while ( $attempts < 2 ) {
		++$attempts;
		$response = wp_remote_get(
			'https://qyapi.weixin.qq.com/cgi-bin/gettoken?corpid=' . rawurlencode( $corp_id ) . '&corpsecret=' . rawurlencode( $secret ),
			array( 'timeout' => 10 )
		);
		if ( ! is_wp_error( $response ) ) {
			break;
		}
		md_wecom_notify_log_failure( 'wecom_token', 'network_error', 0, $attempts );
	}

	$status = (int) wp_remote_retrieve_response_code( $response );
	if ( 200 !== $status ) {
		md_wecom_notify_log_failure( 'wecom_token', 'http_error', $status, $attempts );
		return null;
	}
	$decoded = json_decode( wp_remote_retrieve_body( $response ), true );
	if ( ! is_array( $decoded ) || 0 !== (int) ( $decoded['errcode'] ?? 1 ) || ! is_string( $decoded['access_token'] ?? null ) || '' === $decoded['access_token'] ) {
		md_wecom_notify_log_failure( 'wecom_token', 'api_error', $status, $attempts );
		return null;
	}

	$token   = $decoded['access_token'];
	$expires = time() + max( 60, (int) ( $decoded['expires_in'] ?? 7200 ) - 300 );
	set_transient(
		'md_wecom_notify_token',
		array(
			'token'   => $token,
			'expires' => $expires,
		),
		max( 60, $expires - time() )
	);

	return $token;
}

/**
 * WeCom's URL ownership verification, without receiving any messages.
 *
 * @param array<string, mixed> $query The verification query parameters.
 * @return array{status: int, body: string|array<string, mixed>} The raw echo or an error.
 */
function md_wecom_notify_callback_handle( array $query ): array {
	$token   = md_wecom_notify_setting( 'wecom_callback_token' );
	$aes_key = md_wecom_notify_setting( 'wecom_callback_aes_key' );
	$corp_id = md_wecom_notify_setting( 'wecom_corp_id' );
	if ( '' === $token || '' === $aes_key || '' === $corp_id ) {
		return array(
			'status' => 503,
			'body'   => array( 'error' => array( 'code' => 'not_configured' ) ),
		);
	}

	$fields = array( 'msg_signature', 'timestamp', 'nonce', 'echostr' );
	foreach ( $fields as $field ) {
		if ( ! is_scalar( $query[ $field ] ?? null ) || '' === (string) $query[ $field ] ) {
			return array(
				'status' => 400,
				'body'   => array( 'error' => array( 'code' => 'bad_request' ) ),
			);
		}
	}

	$signature = (string) $query['msg_signature'];
	$echostr   = (string) $query['echostr'];
	$parts     = array( $token, (string) $query['timestamp'], (string) $query['nonce'], $echostr );
	sort( $parts, SORT_STRING );
	if ( ! hash_equals( hash( 'sha1', implode( '', $parts ) ), $signature ) ) {
		return array(
			'status' => 401,
			'body'   => array( 'error' => array( 'code' => 'unauthorized' ) ),
		);
	}

	// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- WeCom's documented EncodingAESKey is base64, not code.
	$key = base64_decode( $aes_key, true );
	// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- This decodes WeCom's verification payload, not code.
	$ciphertext = base64_decode( strtr( $echostr, '-_', '+/' ), true );
	if ( false === $key || 32 !== strlen( $key ) || false === $ciphertext ) {
		return array(
			'status' => 400,
			'body'   => array( 'error' => array( 'code' => 'bad_request' ) ),
		);
	}

	$plain = openssl_decrypt( $ciphertext, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, substr( $key, 0, 16 ) );
	if ( false === $plain || strlen( $plain ) < 36 ) {
		return array(
			'status' => 400,
			'body'   => array( 'error' => array( 'code' => 'bad_request' ) ),
		);
	}

	$unpacked = unpack( 'Nlength', substr( $plain, 16, 4 ) );
	$length   = is_array( $unpacked ) ? (int) $unpacked['length'] : 0;
	$message  = substr( $plain, 20, $length );
	if ( 0 === $length || strlen( $plain ) !== 20 + $length + strlen( $corp_id ) || ! hash_equals( $corp_id, substr( $plain, 20 + $length ) ) ) {
		return array(
			'status' => 400,
			'body'   => array( 'error' => array( 'code' => 'bad_request' ) ),
		);
	}

	return array(
		'status' => 200,
		'body'   => $message,
	);
}

/**
 * The route adapter. Successful webhook deliveries and skip acknowledgements
 * have no response body, so LHC does not insert its own JSON into the chat.
 *
 * @param \WP_REST_Request $request The request the webhook sent.
 * @return \WP_REST_Response The handler's answer, as REST shapes it.
 */
function md_wecom_notify_rest( $request ) {
	$result = md_wecom_notify_handle(
		array(
			'header' => (string) $request->get_header( 'Authorization' ),
			'body'   => $request->get_json_params(),
		)
	);
	if ( 200 === $result['status'] ) {
		return new \WP_REST_Response( null, 204 );
	}
	return new \WP_REST_Response( $result['body'], $result['status'] );
}

/**
 * Answers WeCom's GET ownership check with the raw echo it expects.
 *
 * @param \WP_REST_Request $request The verification request.
 */
function md_wecom_notify_callback_rest( $request ): void {
	$result = md_wecom_notify_callback_handle( $request->get_query_params() );
	if ( ! is_string( $result['body'] ) ) {
		wp_send_json( $result['body'], $result['status'] );
	}
	status_header( $result['status'] );
	header( 'Content-Type: text/plain; charset=utf-8' );
	echo esc_html( $result['body'] );
	exit;
}

/**
 * The route itself: the LHC webhook posts its transfer events here. The
 * permission is the bearer token inside the handler — the route's own gate
 * stays open so the 401 is the connector's answer, not REST's.
 */
function md_wecom_notify_register(): void {
	register_rest_route(
		'md/v1',
		'/wecom/notify',
		array(
			'methods'             => 'POST',
			'callback'            => 'md_wecom_notify_rest',
			'permission_callback' => '__return_true',
		)
	);
	register_rest_route(
		'md/v1',
		'/wecom/callback',
		array(
			'methods'             => 'GET',
			'callback'            => 'md_wecom_notify_callback_rest',
			'permission_callback' => '__return_true',
		)
	);
}
