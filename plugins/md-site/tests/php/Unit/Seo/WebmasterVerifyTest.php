<?php
/**
 * Unit tests for MetalDivider\Site\Seo\WebmasterVerify and Consent Mode v2 / Cloudflare JS contracts.
 *
 * @package MetalDivider\Site
 */

declare( strict_types = 1 );

namespace MetalDivider\Site\Tests\Unit\Seo;

use MetalDivider\Site\Seo\WebmasterVerify;
use MetalDivider\Site\Tests\TestCase;
use WP_Mock;

/**
 * Tests for WebmasterVerify and analytics script contracts.
 *
 * @covers \MetalDivider\Site\Seo\WebmasterVerify
 */
final class WebmasterVerifyTest extends TestCase {

	/**
	 * Verifies register() wires `<head>` meta emission and Cloudflare beacon enqueueing.
	 */
	public function test_register_hooks_wp_head_and_enqueue(): void {
		$verify = new WebmasterVerify();
		WP_Mock::expectActionAdded( 'wp_head', array( $verify, 'render_head_metas' ), 2, 1 );
		WP_Mock::expectActionAdded( 'wp_enqueue_scripts', array( $verify, 'enqueue_cf_beacon' ), 20, 1 );

		$verify->register();
		$this->assertConditionsMet();
	}

	/**
	 * Verifies strict token validation, normalization, set/clear, head rendering, and CF script enqueueing.
	 */
	public function test_token_validation_meta_rendering_and_conditional_cf_enqueue(): void {
		$this->assertTrue( WebmasterVerify::is_valid_token( 'bing', 'ABCDEF0123456789' ) );
		$this->assertTrue( WebmasterVerify::is_valid_token( 'yandex', 'yandex_token_12345' ) );
		$this->assertTrue( WebmasterVerify::is_valid_token( 'ahrefs', 'ahrefs-verify.987654' ) );
		$this->assertTrue( WebmasterVerify::is_valid_token( 'cf-beacon', '0123456789ABCDEF0123456789abcdef' ) );

		$this->assertFalse( WebmasterVerify::is_valid_token( 'cf-beacon', 'not-32-hex' ) );
		$this->assertFalse( WebmasterVerify::is_valid_token( 'bing', '<script>alert(1)</script>' ) );
		$this->assertFalse( WebmasterVerify::is_valid_token( 'unknown', 'ABCDEF0123456789' ) );

		/**
		 * Simulated WP option store.
		 *
		 * @var array<string, mixed> $store
		 */
		$store = array();
		WP_Mock::userFunction( 'get_option' )->andReturnUsing(
			static function ( string $opt, $def = '' ) use ( &$store ) {
				return $store[ $opt ] ?? $def;
			}
		);
		WP_Mock::userFunction( 'update_option' )->andReturnUsing(
			static function ( string $opt, $val ) use ( &$store ): bool {
				$store[ $opt ] = $val;
				return true;
			}
		);
		WP_Mock::userFunction( 'delete_option' )->andReturnUsing(
			static function ( string $opt ) use ( &$store ): bool {
				unset( $store[ $opt ] );
				return true;
			}
		);
		WP_Mock::userFunction( 'is_admin' )->andReturn( false );
		WP_Mock::userFunction( 'esc_attr' )->andReturnUsing(
			static fn( string $val ): string => $val
		);

		$this->assertTrue( WebmasterVerify::set_token( 'bing', 'BINGTOKEN12345' ) );
		$this->assertTrue( WebmasterVerify::set_token( 'cf-beacon', '0123456789ABCDEF0123456789abcdef' ) );
		$this->assertSame( '0123456789abcdef0123456789abcdef', WebmasterVerify::get_token( 'cf-beacon' ) );

		// Anonymous visitor receives both Bing verification and Cloudflare beacon meta + script.
		WP_Mock::userFunction( 'is_user_logged_in' )->andReturn( false );
		WP_Mock::userFunction( 'plugin_dir_url' )->andReturn( 'https://metal-divider.com/wp-content/plugins/md-site/' );
		$enqueued = array();
		WP_Mock::userFunction( 'wp_enqueue_script' )->andReturnUsing(
			static function ( string $handle, string $src ) use ( &$enqueued ): void {
				$enqueued[ $handle ] = $src;
			}
		);

		$verify = new WebmasterVerify();
		ob_start();
		$verify->render_head_metas();
		$head = (string) ob_get_clean();

		$this->assertStringContainsString( '<meta name="msvalidate.01" content="BINGTOKEN12345">', $head );
		$this->assertStringContainsString( '<meta name="md-cf-beacon" content="0123456789abcdef0123456789abcdef">', $head );

		$verify->enqueue_cf_beacon();
		$this->assertArrayHasKey( 'md-cf-analytics', $enqueued );

		// Clearing cf-beacon stops enqueueing md-cf-analytics.
		$enqueued = array();
		$this->assertTrue( WebmasterVerify::set_token( 'cf-beacon', '' ) );
		$verify->enqueue_cf_beacon();
		$this->assertSame( array(), $enqueued );
	}

	/**
	 * Verifies Consent Mode v2, Clarity Consent v2, micro-conversions, and Cloudflare beacon JS contracts.
	 */
	public function test_analytics_scripts_implement_consent_v2_and_micro_conversions(): void {
		$root       = dirname( __DIR__, 4 );
		$consent_js = (string) file_get_contents( $root . '/assets/js/md-consent.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$ga4_js     = (string) file_get_contents( $root . '/assets/js/md-ga4.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$clarity_js = (string) file_get_contents( $root . '/assets/js/md-clarity.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$cf_js      = (string) file_get_contents( $root . '/assets/js/md-cf-analytics.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

		$this->assertStringContainsString( 'md:consent-denied', $consent_js );
		$this->assertStringContainsString( "'consent', 'default'", $ga4_js );
		$this->assertStringContainsString( "'consent', 'update'", $ga4_js );
		$this->assertStringContainsString( 'quote_modal_open', $ga4_js );
		$this->assertStringContainsString( 'email_copy', $ga4_js );
		$this->assertStringContainsString( 'spec_pdf_download', $ga4_js );
		$this->assertStringContainsString( 'pattern_filter', $ga4_js );
		$this->assertStringContainsString( 'pattern_search', $ga4_js );
		$this->assertStringContainsString( 'consentv2', $clarity_js );
		$this->assertStringContainsString( 'https://static.cloudflareinsights.com/beacon.min.js', $cf_js );
		$this->assertStringContainsString( 'meta[name="md-cf-beacon"]', $cf_js );
	}
}
