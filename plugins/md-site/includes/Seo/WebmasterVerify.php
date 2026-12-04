<?php
/**
 * Option-backed webmaster verification meta tags and Cloudflare Web Analytics beacon loader.
 *
 * @package MetalDivider\Site\Seo
 */

declare( strict_types = 1 );

namespace MetalDivider\Site\Seo;

use MetalDivider\Site\Presentation\Assets;

/**
 * Emits validated `<meta>` verification tags for Bing Webmaster Tools (`msvalidate.01`),
 * Yandex Webmaster (`yandex-verification`), and Ahrefs Webmaster Tools
 * (`ahrefs-site-verification`), plus the cookieless Cloudflare Web Analytics beacon
 * token (`md-cf-beacon` + `md-cf-analytics.js`) when configured in WordPress options.
 *
 * Tokens live strictly in WordPress options (never hardcoded in git) and are
 * validated against a strict `[A-Za-z0-9_-]{8,128}` / 32-hex allowlist.
 */
final class WebmasterVerify {

	/**
	 * Provider key => [option_name, meta_name].
	 *
	 * @var array<string, array{option: string, meta: string}>
	 */
	public const PROVIDERS = array(
		'bing'      => array(
			'option' => 'md_site_verify_bing',
			'meta'   => 'msvalidate.01',
		),
		'yandex'    => array(
			'option' => 'md_site_verify_yandex',
			'meta'   => 'yandex-verification',
		),
		'ahrefs'    => array(
			'option' => 'md_site_verify_ahrefs',
			'meta'   => 'ahrefs-site-verification',
		),
		'cf-beacon' => array(
			'option' => 'md_site_cf_beacon_token',
			'meta'   => 'md-cf-beacon',
		),
	);

	/**
	 * Registers front-end `<head>` meta emission and conditional Cloudflare script enqueueing.
	 */
	public function register(): void {
		\add_action( 'wp_head', array( $this, 'render_head_metas' ), 2 );
		\add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_cf_beacon' ), 20 );
	}

	/**
	 * Validates a token for the named provider (`cf-beacon` requires 32-char hex;
	 * webmaster verification tokens require 8–128 URL-safe alphanumeric/token characters).
	 *
	 * @param string $provider Provider slug (`bing`, `yandex`, `ahrefs`, `cf-beacon`).
	 * @param mixed  $value    Candidate token value.
	 */
	public static function is_valid_token( string $provider, mixed $value ): bool {
		if ( ! isset( self::PROVIDERS[ $provider ] ) || ! is_string( $value ) ) {
			return false;
		}
		$trimmed = trim( $value );
		if ( 'cf-beacon' === $provider ) {
			return 1 === preg_match( '/^[0-9a-fA-F]{32}$/', $trimmed );
		}
		return 1 === preg_match( '/^[A-Za-z0-9._-]{8,128}$/', $trimmed );
	}

	/**
	 * Reads a validated token for `$provider` from WordPress options, or `''` if unset/invalid.
	 *
	 * @param string $provider Provider slug.
	 */
	public static function get_token( string $provider ): string {
		if ( ! isset( self::PROVIDERS[ $provider ] ) || ! \function_exists( 'get_option' ) ) {
			return '';
		}
		$raw = \get_option( self::PROVIDERS[ $provider ]['option'], '' );
		if ( ! self::is_valid_token( $provider, $raw ) ) {
			return '';
		}
		$clean = trim( (string) $raw );
		return 'cf-beacon' === $provider ? strtolower( $clean ) : $clean;
	}

	/**
	 * Stores or clears a provider token in WordPress options.
	 *
	 * @param string $provider Provider slug.
	 * @param string $token    New token value (or `''` to delete).
	 */
	public static function set_token( string $provider, string $token ): bool {
		if ( ! isset( self::PROVIDERS[ $provider ] ) ) {
			return false;
		}
		$option  = self::PROVIDERS[ $provider ]['option'];
		$trimmed = trim( $token );
		if ( '' === $trimmed ) {
			if ( \function_exists( 'delete_option' ) ) {
				\delete_option( $option );
			}
			return true;
		}
		if ( ! self::is_valid_token( $provider, $trimmed ) ) {
			return false;
		}
		$normalized = 'cf-beacon' === $provider ? strtolower( $trimmed ) : $trimmed;
		if ( \function_exists( 'update_option' ) ) {
			\update_option( $option, $normalized );
		}
		return true;
	}

	/**
	 * Emits configured verification and Cloudflare beacon `<meta>` tags in `<head>`.
	 */
	public function render_head_metas(): void {
		if ( \function_exists( 'is_admin' ) && \is_admin() ) {
			return;
		}
		foreach ( self::PROVIDERS as $provider => $spec ) {
			$token = self::get_token( $provider );
			if ( '' === $token ) {
				continue;
			}
			if ( 'cf-beacon' === $provider && \function_exists( 'is_user_logged_in' ) && \is_user_logged_in() ) {
				continue;
			}
			printf(
				'<meta name="%s" content="%s">' . "\n",
				\esc_attr( $spec['meta'] ),
				\esc_attr( $token )
			);
		}
	}

	/**
	 * Enqueues `md-cf-analytics.js` for anonymous visitors only when `cf-beacon` is configured.
	 */
	public function enqueue_cf_beacon(): void {
		if ( ( \function_exists( 'is_admin' ) && \is_admin() ) || ( \function_exists( 'is_user_logged_in' ) && \is_user_logged_in() ) ) {
			return;
		}
		if ( '' === self::get_token( 'cf-beacon' ) ) {
			return;
		}
		$base = \plugin_dir_url( dirname( __DIR__, 2 ) . '/md-site.php' ) . 'assets/js/';
		\wp_enqueue_script(
			'md-cf-analytics',
			$base . 'md-cf-analytics.js',
			array(),
			Assets::version( 'assets/js/md-cf-analytics.js' ),
			true
		);
	}
}
