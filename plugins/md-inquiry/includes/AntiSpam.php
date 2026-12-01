<?php
/**
 * Stateless, zero-friction anti-spam guards for the inquiry form.
 *
 * @package MetalDivider\Inquiry
 */

declare( strict_types = 1 );

namespace MetalDivider\Inquiry;

/**
 * Native five-layer anti-spam defense compatible with full-page CDN caching
 * (`s-maxage=3600`, zero cookies, zero third-party captcha challenges):
 *
 * 1. Same-IP sliding window rate limit (`RateLimiter::allow()`).
 * 2. Dual honeypot fields (`website` + `md_hp_fax`).
 * 3. Same-origin request header guard (`Origin`, falling back to `Referer`).
 * 4. 48-hour sliding hour-bucket HMAC stamp (`md_inquiry_stamp`) plus human
 *    interaction & dwell-time proof (`md_inquiry_dwell` >= 1500 ms with `:1`).
 * 5. B2B outbound link spam filter (`>= 3` http/https URLs in `message`).
 */
final class AntiSpam {

	/**
	 * Primary honeypot input name.
	 */
	public const HONEYPOT_PRIMARY = 'website';

	/**
	 * Secondary honeypot input name.
	 */
	public const HONEYPOT_SECONDARY = 'md_hp_fax';

	/**
	 * Hidden input name carrying the 48-hour sliding HMAC stamp.
	 */
	public const STAMP_FIELD = 'md_inquiry_stamp';

	/**
	 * Hidden input name carrying client dwell milliseconds and interaction flag.
	 */
	public const DWELL_FIELD = 'md_inquiry_dwell';

	/**
	 * Seconds per sliding HMAC bucket (1 hour).
	 */
	public const STAMP_BUCKET_SECONDS = 3600;

	/**
	 * Maximum accepted stamp age in hour buckets (inclusive `[now - 48, now]`).
	 */
	public const STAMP_WINDOW_HOURS = 48;

	/**
	 * Minimum human dwell time on the form before submission, in milliseconds.
	 */
	public const MIN_DWELL_MS = 1500;

	/**
	 * Outbound URL count threshold in `message` at or above which a submission
	 * is rejected as link spam.
	 */
	public const LINK_SPAM_THRESHOLD = 3;

	/**
	 * Layer 2: whether either honeypot field was filled in.
	 *
	 * @param array<string, mixed> $post The POST payload.
	 * @return bool True when a honeypot trap was triggered.
	 */
	public static function honeypot_triggered( array $post ): bool {
		foreach ( array( self::HONEYPOT_PRIMARY, self::HONEYPOT_SECONDARY ) as $field ) {
			if ( ! isset( $post[ $field ] ) ) {
				continue;
			}
			if ( ! \is_string( $post[ $field ] ) ) {
				return true;
			}
			if ( '' !== \trim( $post[ $field ] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Layer 3: verifies the anonymous POST originates from this site's own host.
	 *
	 * Reads `HTTP_ORIGIN` first; only when `HTTP_ORIGIN` is empty/absent does it
	 * fall back to `HTTP_REFERER`. Compares the parsed lowercase hostname
	 * strictly against `HTTP_HOST` (port stripped, IPv6-aware), falling back to
	 * `home_url('/')` when `HTTP_HOST` is empty.
	 *
	 * @param array<string, mixed>|null $server            Optional server map for tests (defaults to `$_SERVER`).
	 * @param string|null               $fallback_home_url Optional home URL override for tests (defaults to `home_url('/')`).
	 * @return bool True only when source and site hostnames are non-empty and match exactly.
	 */
	public static function is_same_origin( ?array $server = null, ?string $fallback_home_url = null ): bool {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- values are strictly parsed and normalized by extract_url_host()/normalize_host().
		$env = null !== $server ? $server : $_SERVER;

		$origin = isset( $env['HTTP_ORIGIN'] ) && \is_string( $env['HTTP_ORIGIN'] ) ? \trim( $env['HTTP_ORIGIN'] ) : '';
		if ( '' !== $origin ) {
			$source_host = self::extract_url_host( $origin );
		} else {
			$referer     = isset( $env['HTTP_REFERER'] ) && \is_string( $env['HTTP_REFERER'] ) ? \trim( $env['HTTP_REFERER'] ) : '';
			$source_host = self::extract_url_host( $referer );
		}

		if ( '' === $source_host ) {
			return false;
		}

		$raw_host  = isset( $env['HTTP_HOST'] ) && \is_string( $env['HTTP_HOST'] ) ? \trim( $env['HTTP_HOST'] ) : '';
		$site_host = '' !== $raw_host ? self::normalize_host( $raw_host ) : '';
		if ( '' === $site_host ) {
			$home      = null !== $fallback_home_url ? $fallback_home_url : (string) \home_url( '/' );
			$site_host = self::extract_url_host( $home );
		}

		return '' !== $site_host && $source_host === $site_host;
	}

	/**
	 * Layer 4a: generates a stateless hour-bucket HMAC stamp for cached HTML.
	 *
	 * @param int|null $now Optional Unix timestamp override for deterministic tests.
	 * @return string `<hour_bucket>.<sha256_hex>`.
	 */
	public static function generate_stamp( ?int $now = null ): string {
		$bucket = \intdiv( $now ?? \time(), self::STAMP_BUCKET_SECONDS );
		return (string) $bucket . '.' . self::stamp_hmac( $bucket );
	}

	/**
	 * Layer 4a: verifies a submitted stamp is well-formed, inside the inclusive
	 * 48-hour sliding window `[now_bucket - 48, now_bucket]`, and cryptographically valid.
	 *
	 * @param string   $stamp The submitted stamp value.
	 * @param int|null $now   Optional Unix timestamp override for deterministic tests.
	 * @return bool True when the stamp is valid and fresh.
	 */
	public static function verify_stamp( string $stamp, ?int $now = null ): bool {
		if ( 1 !== \preg_match( '/^(\d+)\.([0-9a-f]{64})$/', $stamp, $matches ) ) {
			return false;
		}
		$bucket = (int) $matches[1];
		if ( (string) $bucket !== $matches[1] ) {
			return false;
		}

		$now_bucket = \intdiv( $now ?? \time(), self::STAMP_BUCKET_SECONDS );
		if ( $bucket > $now_bucket || $bucket < ( $now_bucket - self::STAMP_WINDOW_HOURS ) ) {
			return false;
		}

		return \hash_equals( self::stamp_hmac( $bucket ), $matches[2] );
	}

	/**
	 * Layer 4b: verifies the client reported genuine interaction (`:1`) and at
	 * least `MIN_DWELL_MS` (1500 ms) of dwell time on the form.
	 *
	 * @param string $dwell The submitted `md_inquiry_dwell` value.
	 * @return bool True when interaction occurred and dwell time is >= 1500 ms.
	 */
	public static function verify_dwell( string $dwell ): bool {
		if ( 1 !== \preg_match( '/^(\d{1,10}):1$/', $dwell, $matches ) ) {
			return false;
		}
		return (int) $matches[1] >= self::MIN_DWELL_MS;
	}

	/**
	 * Layer 5: detects B2B link-spam payloads containing 3 or more http/https URLs.
	 *
	 * @param string $message The submitted message body.
	 * @return bool True when the message reaches or exceeds the outbound URL limit.
	 */
	public static function is_link_spam( string $message ): bool {
		$count = \preg_match_all( '#https?://#i', $message );
		return false !== $count && $count >= self::LINK_SPAM_THRESHOLD;
	}

	/**
	 * Normalizes a `Host` header or parsed URL host to lowercase without port.
	 *
	 * Supports domain names, IPv4, bracketed IPv6 (`[::1]:9890`), and bare IPv6.
	 *
	 * @param string $raw_host Raw host string.
	 * @return string Normalized host, or '' when invalid.
	 */
	public static function normalize_host( string $raw_host ): string {
		$host = \strtolower( \trim( $raw_host ) );
		if ( '' === $host ) {
			return '';
		}

		if ( \str_starts_with( $host, '[' ) ) {
			if ( 1 === \preg_match( '/^\[([0-9a-f:.]+)\](?::\d{1,5})?$/', $host, $matches ) ) {
				return self::canonical_ipv6( $matches[1] );
			}
			return '';
		}

		if ( false !== \filter_var( $host, \FILTER_VALIDATE_IP, \FILTER_FLAG_IPV6 ) ) {
			return self::canonical_ipv6( $host );
		}

		if ( 1 === \preg_match( '/^([a-z0-9.-]+)(?::\d{1,5})?$/', $host, $matches ) ) {
			return $matches[1];
		}

		return '';
	}

	/**
	 * Extracts the normalized lowercase hostname from an http/https URL.
	 *
	 * @param string $url Raw Origin, Referer, or site URL.
	 * @return string Normalized host, or '' when absent/invalid.
	 */
	private static function extract_url_host( string $url ): string {
		$url = \trim( $url );
		if ( '' === $url || 'null' === \strtolower( $url ) ) {
			return '';
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Guarded fallback when wp_parse_url() is unavailable in tests.
		$parts = \function_exists( 'wp_parse_url' ) ? \wp_parse_url( $url ) : \parse_url( $url );
		if ( ! \is_array( $parts ) ) {
			return '';
		}

		$scheme = isset( $parts['scheme'] ) ? \strtolower( (string) $parts['scheme'] ) : '';
		if ( 'http' !== $scheme && 'https' !== $scheme ) {
			return '';
		}

		if ( isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return '';
		}

		$host = isset( $parts['host'] ) ? (string) $parts['host'] : '';
		return self::normalize_host( $host );
	}

	/**
	 * Canonicalizes a valid IPv6 address literal.
	 *
	 * @param string $ip Raw IPv6 string without brackets.
	 * @return string Canonical lowercase IPv6 string, or '' when invalid.
	 */
	private static function canonical_ipv6( string $ip ): string {
		if ( false === \filter_var( $ip, \FILTER_VALIDATE_IP, \FILTER_FLAG_IPV6 ) ) {
			return '';
		}
		$packed = @\inet_pton( $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- guarded by FILTER_VALIDATE_IP above.
		if ( false === $packed ) {
			return '';
		}
		$canonical = \inet_ntop( $packed );
		return false !== $canonical ? \strtolower( $canonical ) : '';
	}

	/**
	 * Computes the SHA-256 HMAC for one hour bucket.
	 *
	 * @param int $bucket The integer hour bucket (`intdiv(time, 3600)`).
	 * @return string 64-character lowercase hex digest.
	 */
	private static function stamp_hmac( int $bucket ): string {
		return \hash_hmac( 'sha256', 'md_inquiry|' . $bucket, \wp_salt( 'auth' ) );
	}
}
