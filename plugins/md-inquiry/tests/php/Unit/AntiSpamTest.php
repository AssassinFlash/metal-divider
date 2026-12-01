<?php
/**
 * Tests for the five-layer stateless anti-spam guards.
 *
 * @package MetalDivider\Inquiry
 */

declare( strict_types = 1 );

namespace MetalDivider\Inquiry\Tests\Unit;

use MetalDivider\Inquiry\AntiSpam;
use MetalDivider\Inquiry\Tests\TestCase;
use WP_Mock;

/**
 * Boundary tests for Layers 2–5 in AntiSpam (Layer 1 RateLimiter has its own
 * dedicated unit suite in RateLimiterTest): dual honeypot, same-origin header
 * guard, 48-hour sliding hour-bucket HMAC stamp, human dwell & interaction
 * proof, and B2B outbound link spam filter.
 *
 * @covers \MetalDivider\Inquiry\AntiSpam
 */
final class AntiSpamTest extends TestCase {

	/**
	 * Layer 2: empty or absent honeypots pass; filling either trap triggers spam.
	 */
	public function test_dual_honeypot_triggers_on_either_filled_field(): void {
		$this->assertFalse( AntiSpam::honeypot_triggered( array() ) );
		$this->assertFalse(
			AntiSpam::honeypot_triggered(
				array(
					'website'   => '',
					'md_hp_fax' => '',
				)
			)
		);
		$this->assertFalse(
			AntiSpam::honeypot_triggered(
				array(
					'website'   => " \t\n ",
					'md_hp_fax' => '   ',
				)
			)
		);

		$this->assertTrue( AntiSpam::honeypot_triggered( array( 'website' => 'https://bot.example' ) ) );
		$this->assertTrue( AntiSpam::honeypot_triggered( array( 'md_hp_fax' => '+1 555 0100' ) ) );
		$this->assertTrue( AntiSpam::honeypot_triggered( array( 'website' => '<script>' ) ) );
		$this->assertTrue( AntiSpam::honeypot_triggered( array( 'md_hp_fax' => array( 'nested' ) ) ) );
	}

	/**
	 * Layer 3: same-origin requests match across production, staging, local
	 * IPv4:port, IPv6:port, Referer fallback, and home_url('/') host fallback.
	 *
	 * @dataProvider same_origin_cases
	 * @param array<string, string> $server   Simulated $_SERVER entries.
	 * @param string|null           $home_url Optional home_url('/') fallback.
	 * @param bool                  $expected Expected result.
	 */
	public function test_same_origin_header_guard( array $server, ?string $home_url, bool $expected ): void {
		$this->assertSame( $expected, AntiSpam::is_same_origin( $server, $home_url ) );
	}

	/**
	 * Data provider covering same-origin passes and rejections.
	 *
	 * @return array<string, array{array<string, string>, string|null, bool}>
	 */
	public function same_origin_cases(): array {
		return array(
			'production exact origin'                 => array(
				array(
					'HTTP_HOST'   => 'metal-divider.com',
					'HTTP_ORIGIN' => 'https://metal-divider.com',
				),
				null,
				true,
			),
			'case-insensitive origin with port'       => array(
				array(
					'HTTP_HOST'   => 'Metal-Divider.COM:443',
					'HTTP_ORIGIN' => 'https://METAL-DIVIDER.COM:443',
				),
				null,
				true,
			),
			'staging subdomain'                       => array(
				array(
					'HTTP_HOST'   => 'staging.metal-divider.com',
					'HTTP_ORIGIN' => 'https://staging.metal-divider.com',
				),
				null,
				true,
			),
			'local ipv4 with port'                    => array(
				array(
					'HTTP_HOST'   => '127.0.0.1:9890',
					'HTTP_ORIGIN' => 'http://127.0.0.1:9890',
				),
				null,
				true,
			),
			'local ipv6 bracketed with port'          => array(
				array(
					'HTTP_HOST'   => '[::1]:9890',
					'HTTP_ORIGIN' => 'http://[::1]:9890',
				),
				null,
				true,
			),
			'ipv6 expanded vs compressed canonical'   => array(
				array(
					'HTTP_HOST'   => '[0:0:0:0:0:0:0:1]:9890',
					'HTTP_ORIGIN' => 'http://[::1]:9890',
				),
				null,
				true,
			),
			'missing origin falls back to referer'    => array(
				array(
					'HTTP_HOST'    => 'metal-divider.com',
					'HTTP_REFERER' => 'https://metal-divider.com/zh/inquiry/?ref=hero',
				),
				null,
				true,
			),
			'empty origin falls back to referer'      => array(
				array(
					'HTTP_HOST'    => '127.0.0.1:9890',
					'HTTP_ORIGIN'  => '',
					'HTTP_REFERER' => 'http://127.0.0.1:9890/inquiry/',
				),
				null,
				true,
			),
			'empty http_host falls back to home_url'  => array(
				array(
					'HTTP_HOST'   => '',
					'HTTP_ORIGIN' => 'https://metal-divider.com',
				),
				'https://metal-divider.com/',
				true,
			),
			'cross-origin refused'                    => array(
				array(
					'HTTP_HOST'   => 'metal-divider.com',
					'HTTP_ORIGIN' => 'https://evil.example',
				),
				null,
				false,
			),
			'suffix spoof origin refused'             => array(
				array(
					'HTTP_HOST'   => 'metal-divider.com',
					'HTTP_ORIGIN' => 'https://metal-divider.com.evil.example',
				),
				null,
				false,
			),
			'subdomain mismatch refused'              => array(
				array(
					'HTTP_HOST'   => 'metal-divider.com',
					'HTTP_ORIGIN' => 'https://www.metal-divider.com',
				),
				null,
				false,
			),
			'cross-origin ignores matching referer'   => array(
				array(
					'HTTP_HOST'    => 'metal-divider.com',
					'HTTP_ORIGIN'  => 'https://evil.example',
					'HTTP_REFERER' => 'https://metal-divider.com/inquiry/',
				),
				null,
				false,
			),
			'null origin refused even with referer'   => array(
				array(
					'HTTP_HOST'    => 'metal-divider.com',
					'HTTP_ORIGIN'  => 'null',
					'HTTP_REFERER' => 'https://metal-divider.com/inquiry/',
				),
				null,
				false,
			),
			'missing both origin and referer refused' => array(
				array(
					'HTTP_HOST' => 'metal-divider.com',
				),
				null,
				false,
			),
			'cross-origin referer fallback refused'   => array(
				array(
					'HTTP_HOST'    => 'metal-divider.com',
					'HTTP_REFERER' => 'https://evil.example/metal-divider.com',
				),
				null,
				false,
			),
			'non-http scheme refused'                 => array(
				array(
					'HTTP_HOST'   => 'metal-divider.com',
					'HTTP_ORIGIN' => 'ftp://metal-divider.com',
				),
				null,
				false,
			),
			'userinfo spoof refused'                  => array(
				array(
					'HTTP_HOST'   => 'metal-divider.com',
					'HTTP_ORIGIN' => 'https://evil.example@metal-divider.com',
				),
				null,
				false,
			),
		);
	}

	/**
	 * Layer 3 falls back to WordPress home_url('/') when HTTP_HOST is empty and
	 * no explicit fallback argument was supplied.
	 */
	public function test_same_origin_falls_back_to_wp_home_url_when_http_host_is_empty(): void {
		WP_Mock::userFunction( 'home_url' )->once()->with( '/' )->andReturn( 'https://metal-divider.com/' );

		$this->assertTrue(
			AntiSpam::is_same_origin(
				array(
					'HTTP_ORIGIN' => 'https://metal-divider.com',
				)
			)
		);
	}

	/**
	 * Layer 4a: 48-hour sliding hour-bucket HMAC stamp accepts [now - 48h, now]
	 * inclusive and rejects 49h old, future buckets, tampered HMACs, and bad shapes.
	 */
	public function test_sliding_hmac_stamp_window_and_integrity(): void {
		WP_Mock::userFunction( 'wp_salt' )->with( 'auth' )->andReturn( 'unit-test-auth-salt' );

		$now = 1764600000; // Exact hour-aligned baseline (490166 * 3600 + 2400).

		$current = AntiSpam::generate_stamp( $now );
		$this->assertMatchesRegularExpression( '/^\d+\.[0-9a-f]{64}$/', $current );

		// 0h and 48h inclusive boundaries pass.
		$this->assertTrue( AntiSpam::verify_stamp( $current, $now ), '0h stamp must pass' );
		$this->assertTrue( AntiSpam::verify_stamp( AntiSpam::generate_stamp( $now - 3600 ), $now ), '1h ago stamp must pass' );
		$this->assertTrue( AntiSpam::verify_stamp( AntiSpam::generate_stamp( $now - ( 48 * 3600 ) ), $now ), '48h ago stamp must pass' );

		// 49h old and future buckets fail.
		$this->assertFalse( AntiSpam::verify_stamp( AntiSpam::generate_stamp( $now - ( 49 * 3600 ) ), $now ), '49h ago stamp must be rejected' );
		$this->assertFalse( AntiSpam::verify_stamp( AntiSpam::generate_stamp( $now + 3600 ), $now ), 'future (+1h) bucket must be rejected' );

		// Tampered HMAC fails.
		$last_char = \substr( $current, -1 );
		$flipped   = 'a' === $last_char ? 'b' : 'a';
		$tampered  = \substr( $current, 0, -1 ) . $flipped;
		$this->assertFalse( AntiSpam::verify_stamp( $tampered, $now ), 'tampered HMAC must be rejected' );

		// Malformed formats fail.
		$this->assertFalse( AntiSpam::verify_stamp( '', $now ) );
		$this->assertFalse( AntiSpam::verify_stamp( 'not-a-stamp', $now ) );
		$this->assertFalse( AntiSpam::verify_stamp( \strtoupper( $current ), $now ), 'uppercase hex must be rejected' );
		$this->assertFalse( AntiSpam::verify_stamp( '0' . $current, $now ), 'leading zero bucket must be rejected' );
		$this->assertFalse( AntiSpam::verify_stamp( '12345.' . \str_repeat( 'a', 63 ), $now ), '63-char hex must be rejected' );
	}

	/**
	 * Layer 4b: dwell proof requires interaction flag `:1` and >= 1500 ms.
	 *
	 * @dataProvider dwell_cases
	 * @param string $dwell    The submitted dwell string.
	 * @param bool   $expected Expected result.
	 */
	public function test_dwell_verification_boundaries( string $dwell, bool $expected ): void {
		$this->assertSame( $expected, AntiSpam::verify_dwell( $dwell ) );
	}

	/**
	 * Data provider for dwell-time boundary checks.
	 *
	 * @return array<string, array{string, bool}>
	 */
	public function dwell_cases(): array {
		return array(
			'empty'                      => array( '', false ),
			'1499ms with interaction'    => array( '1499:1', false ),
			'0ms with interaction'       => array( '0:1', false ),
			'1500ms exact threshold'     => array( '1500:1', true ),
			'2500ms normal human'        => array( '2500:1', true ),
			'10 digits max'              => array( '9999999999:1', true ),
			'11 digits rejected'         => array( '10000000000:1', false ),
			'no interaction flag :0'     => array( '2500:0', false ),
			'invalid flag :2'            => array( '2500:2', false ),
			'missing flag'               => array( '2500', false ),
			'negative milliseconds'      => array( '-2500:1', false ),
			'non-numeric milliseconds'   => array( 'abc:1', false ),
			'leading whitespace refused' => array( ' 2500:1', false ),
		);
	}

	/**
	 * Layer 5: up to 2 http/https URLs pass; 3 or more trigger link spam.
	 */
	public function test_outbound_link_spam_threshold(): void {
		$this->assertFalse( AntiSpam::is_link_spam( '' ) );
		$this->assertFalse( AntiSpam::is_link_spam( 'Need 40 panels of 304 stainless steel, 2400x1200mm.' ) );
		$this->assertFalse( AntiSpam::is_link_spam( 'Spec PDF: https://studio.example/spec.pdf' ) );
		$this->assertFalse(
			AntiSpam::is_link_spam( 'Reference: http://arch.example/a and https://studio.example/b' ),
			'2 outbound links must pass'
		);
		$this->assertTrue(
			AntiSpam::is_link_spam( 'Visit http://a.example https://b.example HTTP://c.example now!' ),
			'3 outbound links (case-insensitive) must be blocked as spam'
		);
		$this->assertTrue(
			AntiSpam::is_link_spam( 'HTTPS://1.test http://2.test https://3.test http://4.test' ),
			'4 outbound links must be blocked as spam'
		);
	}
}
