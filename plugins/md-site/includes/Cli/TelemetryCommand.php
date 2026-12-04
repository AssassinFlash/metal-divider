<?php
/**
 * WP-CLI commands for crawl/404 telemetry inspection and webmaster/Cloudflare token management.
 *
 * @package MetalDivider\Site\Cli
 */

declare( strict_types = 1 );

namespace MetalDivider\Site\Cli;

use MetalDivider\Site\Seo\IndexNow;
use MetalDivider\Site\Seo\WebmasterVerify;
use WP_CLI;

/**
 * Provides `wp md-site telemetry summary` and `wp md-site telemetry verify`
 * for reading search/AI crawler + 404 ring-buffer logs and managing option-backed
 * webmaster verification / Cloudflare Web Analytics tokens without touching code.
 */
final class TelemetryCommand {

	/**
	 * Summarizes search/AI crawler visits, HTTP 404 top URLs, and IndexNow runs.
	 *
	 * ## OPTIONS
	 *
	 * [--recent=<int>]
	 * : Number of most recent crawl/404 events to include.
	 * ---
	 * default: 20
	 * ---
	 *
	 * [--format=<format>]
	 * : Output format (`text` or `json`).
	 * ---
	 * default: text
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp md-site telemetry summary
	 *     wp md-site telemetry summary --format=json --recent=50
	 *
	 * @when after_wp_load
	 *
	 * @param array<int, string>   $args       Positional arguments.
	 * @param array<string, mixed> $assoc_args Options.
	 */
	public function summary( array $args, array $assoc_args ): void {
		unset( $args );

		$recent      = isset( $assoc_args['recent'] ) && is_numeric( $assoc_args['recent'] ) ? max( 1, (int) $assoc_args['recent'] ) : 20;
		$format      = isset( $assoc_args['format'] ) && is_string( $assoc_args['format'] ) ? strtolower( trim( $assoc_args['format'] ) ) : 'text';
		$content_dir = \defined( 'WP_CONTENT_DIR' ) ? (string) WP_CONTENT_DIR : '';

		$crawl = array(
			'total_events'      => 0,
			'bot_counts'        => array(),
			'status_counts'     => array(),
			'markdown_bot_hits' => 0,
			'top_404_uris'      => array(),
			'recent_events'     => array(),
		);
		if ( '' !== $content_dir && class_exists( '\\Md\\Mu\\CrawlTelemetry' ) ) {
			$crawl = \Md\Mu\CrawlTelemetry::summarize( $content_dir, $recent );
		}

		$providers = array();
		foreach ( array_keys( WebmasterVerify::PROVIDERS ) as $provider ) {
			$providers[ $provider ] = '' !== WebmasterVerify::get_token( $provider );
		}

		$payload = array(
			'crawl_telemetry' => $crawl,
			'indexnow_runs'   => array_slice( IndexNow::get_submission_log(), -10 ),
			'providers_ready' => $providers,
		);

		if ( 'json' === $format ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- CLI stdout formatting.
			$json = \function_exists( 'wp_json_encode' ) ? \wp_json_encode( $payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) : json_encode( $payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
			WP_CLI::log( (string) $json );
			return;
		}

		WP_CLI::log( sprintf( 'crawl_events_total: %d (markdown_bot_hits=%d)', $crawl['total_events'], $crawl['markdown_bot_hits'] ) );
		foreach ( $crawl['bot_counts'] as $bot => $cnt ) {
			WP_CLI::log( sprintf( '  bot %-22s %d', $bot, $cnt ) );
		}
		foreach ( array_slice( $crawl['top_404_uris'], 0, 10, true ) as $uri => $cnt ) {
			WP_CLI::log( sprintf( '  404 %-40s %d', $uri, $cnt ) );
		}
		foreach ( $providers as $prov => $ready ) {
			WP_CLI::log( sprintf( '  provider %-12s %s', $prov, $ready ? 'configured' : 'unset' ) );
		}
		WP_CLI::success( 'Telemetry summary complete.' );
	}

	/**
	 * Reads or updates webmaster verification and Cloudflare Web Analytics tokens.
	 *
	 * ## OPTIONS
	 *
	 * [--provider=<slug>]
	 * : Provider (`bing`, `yandex`, `ahrefs`, `cf-beacon`). Omit to list status of all providers.
	 *
	 * [--token=<value>]
	 * : Token to store for `--provider`.
	 *
	 * [--clear]
	 * : Remove the stored token for `--provider`.
	 *
	 * ## EXAMPLES
	 *
	 *     wp md-site telemetry verify
	 *     wp md-site telemetry verify --provider=bing --token=ABCDEF123456
	 *     wp md-site telemetry verify --provider=cf-beacon --token=0123456789abcdef0123456789abcdef
	 *
	 * @when after_wp_load
	 *
	 * @param array<int, string>   $args       Positional arguments.
	 * @param array<string, mixed> $assoc_args Options.
	 */
	public function verify( array $args, array $assoc_args ): void {
		unset( $args );

		$provider = isset( $assoc_args['provider'] ) && is_string( $assoc_args['provider'] ) ? strtolower( trim( $assoc_args['provider'] ) ) : '';
		if ( '' === $provider ) {
			foreach ( WebmasterVerify::PROVIDERS as $slug => $spec ) {
				$tok = WebmasterVerify::get_token( $slug );
				WP_CLI::log(
					sprintf(
						'%-10s meta=%-26s status=%s',
						$slug,
						$spec['meta'],
						'' !== $tok ? 'configured' : 'unset'
					)
				);
			}
			WP_CLI::success( 'Verification token status listed.' );
			return;
		}

		if ( ! isset( WebmasterVerify::PROVIDERS[ $provider ] ) ) {
			WP_CLI::error( sprintf( 'Unknown provider %s (expected bing, yandex, ahrefs, or cf-beacon).', $provider ) );
		}

		if ( isset( $assoc_args['clear'] ) ) {
			WebmasterVerify::set_token( $provider, '' );
			WP_CLI::success( sprintf( 'Cleared %s token.', $provider ) );
			return;
		}

		$token = isset( $assoc_args['token'] ) && is_string( $assoc_args['token'] ) ? trim( $assoc_args['token'] ) : '';
		if ( '' === $token ) {
			WP_CLI::error( 'Provide --token=<value> or --clear.' );
		}

		if ( ! WebmasterVerify::set_token( $provider, $token ) ) {
			WP_CLI::error( sprintf( 'Invalid token format for %s.', $provider ) );
		}

		WP_CLI::success( sprintf( 'Configured %s (%s).', $provider, WebmasterVerify::PROVIDERS[ $provider ]['meta'] ) );
	}
}
