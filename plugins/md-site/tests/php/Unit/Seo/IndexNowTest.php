<?php
/**
 * Unit tests for IndexNow key generation, atomic static file sync, drift checks,
 * dynamic fallback responder, and batched JSON submission.
 *
 * @package MetalDivider\Site
 */

declare( strict_types = 1 );

namespace MetalDivider\Site\Tests\Unit\Seo;

use MetalDivider\Site\Seo\IndexNow;
use MetalDivider\Site\Tests\TestCase;
use WP_Mock;

/**
 * Tests for MetalDivider\Site\Seo\IndexNow.
 *
 * @covers \MetalDivider\Site\Seo\IndexNow
 */
final class IndexNowTest extends TestCase {

	/**
	 * Cleans superglobals after each test.
	 */
	public function tearDown(): void {
		unset( $_SERVER['REQUEST_URI'], $_SERVER['REQUEST_METHOD'] );
		parent::tearDown();
	}

	/**
	 * Verifies register() hooks do_parse_request at priority -10.
	 */
	public function test_register_hooks_do_parse_request(): void {
		$indexnow = new IndexNow();
		WP_Mock::expectFilterAdded( 'do_parse_request', array( $indexnow, 'maybe_serve_early' ), -10, 1 );
		WP_Mock::expectActionAdded( 'transition_post_status', array( $indexnow, 'on_transition_post_status' ), 20, 3 );

		$indexnow->register();
		$this->assertConditionsMet();
	}

	/**
	 * Verifies strict 32-character lowercase hexadecimal key validation and generation.
	 */
	public function test_key_validation_and_generation(): void {
		$generated = IndexNow::generate_key();
		$this->assertTrue( IndexNow::is_valid_key( $generated ) );
		$this->assertSame( 32, strlen( $generated ) );

		$this->assertTrue( IndexNow::is_valid_key( '0123456789abcdef0123456789abcdef' ) );
		$this->assertFalse( IndexNow::is_valid_key( '0123456789ABCDEF0123456789abcdef' ) );
		$this->assertFalse( IndexNow::is_valid_key( 'short' ) );
		$this->assertFalse( IndexNow::is_valid_key( '0123456789abcdef0123456789abcdeg' ) );
		$this->assertFalse( IndexNow::is_valid_key( null ) );
		$this->assertFalse( IndexNow::is_valid_key( '' ) );
	}

	/**
	 * Verifies ensure_key_file() generates a key once, writes `<abspath>/<key>.txt`
	 * atomically, stays idempotent on repeat runs, and drift() detects missing or
	 * mismatched files without mutating state.
	 */
	public function test_ensure_key_file_and_drift_are_atomic_and_idempotent(): void {
		$tmp_dir = sys_get_temp_dir() . '/md-indexnow-test-' . bin2hex( random_bytes( 6 ) );
		$this->assertTrue( mkdir( $tmp_dir, 0700, true ) );

		/**
		 * Simulated WP option store.
		 *
		 * @var array<string, mixed> $options
		 */
		$options      = array();
		$update_calls = 0;

		WP_Mock::userFunction( 'get_option' )->andReturnUsing(
			static function ( string $key ) use ( &$options ) {
				return $options[ $key ] ?? false;
			}
		);
		WP_Mock::userFunction( 'update_option' )->andReturnUsing(
			static function ( string $key, $value ) use ( &$options, &$update_calls ): bool {
				++$update_calls;
				$options[ $key ] = $value;
				return true;
			}
		);

		try {
			// 1. Before ensure: drift reports missing key without writing anything.
			$drift_initial = IndexNow::drift( $tmp_dir );
			$this->assertCount( 1, $drift_initial );
			$this->assertStringContainsString( IndexNow::OPTION_KEY, $drift_initial[0] );
			$this->assertSame( 0, $update_calls );

			// 2. First ensure generates a 32-hex key and writes the static file.
			$first = IndexNow::ensure_key_file( $tmp_dir );
			$this->assertTrue( IndexNow::is_valid_key( $first['key'] ) );
			$this->assertTrue( $first['key_generated'] );
			$this->assertTrue( $first['file_written'] );
			$this->assertSame( '', $first['error'] );
			$this->assertSame( $tmp_dir . '/' . $first['key'] . '.txt', $first['file_path'] );
			$this->assertFileExists( $first['file_path'] );
			$this->assertSame( $first['key'], file_get_contents( $first['file_path'] ) );
			$this->assertSame( 1, $update_calls );

			// 3. Drift is now zero.
			$this->assertSame( array(), IndexNow::drift( $tmp_dir ) );

			// 4. Second ensure is a pure idempotent no-op.
			$second = IndexNow::ensure_key_file( $tmp_dir );
			$this->assertSame( $first['key'], $second['key'] );
			$this->assertFalse( $second['key_generated'] );
			$this->assertFalse( $second['file_written'] );
			$this->assertSame( 1, $update_calls );

			// 5. Corrupted file contents trigger drift and are repaired on ensure.
			file_put_contents( $first['file_path'], 'stale-content' );
			$drift_corrupt = IndexNow::drift( $tmp_dir );
			$this->assertCount( 1, $drift_corrupt );
			$this->assertStringContainsString( 'contents mismatch', implode( "\n", $drift_corrupt ) );

			$repaired = IndexNow::ensure_key_file( $tmp_dir );
			$this->assertFalse( $repaired['key_generated'] );
			$this->assertTrue( $repaired['file_written'] );
			$this->assertSame( $first['key'], file_get_contents( $first['file_path'] ) );
			$this->assertSame( array(), IndexNow::drift( $tmp_dir ) );

			// 6. Missing static file triggers drift.
			unlink( $first['file_path'] );
			$drift_missing = IndexNow::drift( $tmp_dir );
			$this->assertCount( 1, $drift_missing );
			$this->assertStringContainsString( 'missing at', implode( "\n", $drift_missing ) );
		} finally {
			foreach ( (array) glob( $tmp_dir . '/*' ) as $file ) {
				if ( is_string( $file ) && is_file( $file ) ) {
					unlink( $file );
				}
			}
			if ( is_dir( $tmp_dir ) ) {
				rmdir( $tmp_dir );
			}
		}
	}

	/**
	 * Verifies dynamic `/<key>.txt` fallback matches exact GET/HEAD requests only
	 * and emits required headers + raw key body.
	 */
	public function test_dynamic_fallback_serves_exact_key_file_for_get_and_head(): void {
		$key = 'a1b2c3d4e5f60718293a4b5c6d7e8f90';

		$this->assertTrue( IndexNow::should_serve_request( '/' . $key . '.txt', 'GET', $key ) );
		$this->assertTrue( IndexNow::should_serve_request( '/' . $key . '.txt?cb=1', 'HEAD', $key ) );
		$this->assertFalse( IndexNow::should_serve_request( '/zh/' . $key . '.txt', 'GET', $key ) );
		$this->assertFalse( IndexNow::should_serve_request( '/' . $key . '.txt/', 'GET', $key ) );
		$this->assertFalse( IndexNow::should_serve_request( '/' . $key . '.txt', 'POST', $key ) );
		$this->assertFalse( IndexNow::should_serve_request( '/other.txt', 'GET', $key ) );

		WP_Mock::userFunction( 'wp_doing_cron' )->zeroOrMoreTimes()->andReturn( false );
		WP_Mock::userFunction( 'get_option' )->with( IndexNow::OPTION_KEY )->andReturn( $key );
		WP_Mock::userFunction( 'status_header' )->with( 200 )->twice();

		$sent_headers = array();
		$terminated   = 0;
		$indexnow     = new IndexNow(
			static function ( string $header ) use ( &$sent_headers ): void {
				$sent_headers[] = $header;
			},
			static function () use ( &$terminated ): void {
				++$terminated;
			}
		);

		// GET serves raw key.
		$_SERVER['REQUEST_URI']    = '/' . $key . '.txt';
		$_SERVER['REQUEST_METHOD'] = 'GET';
		ob_start();
		$indexnow->maybe_serve();
		$get_body = (string) ob_get_clean();

		$this->assertSame( $key, $get_body );
		$this->assertSame( 1, $terminated );
		$this->assertSame(
			array(
				'Content-Type: text/plain; charset=utf-8',
				'Cache-Control: public, max-age=86400',
				'X-Content-Type-Options: nosniff',
			),
			$sent_headers
		);

		// HEAD omits body.
		$sent_headers              = array();
		$_SERVER['REQUEST_METHOD'] = 'HEAD';
		ob_start();
		$indexnow->maybe_serve();
		$head_body = (string) ob_get_clean();

		$this->assertSame( '', $head_body );
		$this->assertSame( 2, $terminated );

		// Non-matching path is ignored without sending headers or terminating.
		$sent_headers              = array();
		$_SERVER['REQUEST_URI']    = '/llms.txt';
		$_SERVER['REQUEST_METHOD'] = 'GET';
		$indexnow->maybe_serve();
		$this->assertSame( array(), $sent_headers );
	}

	/**
	 * Verifies submit_urls() deduplicates, batches JSON payloads to api.indexnow.org,
	 * reads HTTP status codes via wp_remote_post, and reports non-2xx/error responses.
	 */
	public function test_submit_urls_deduplicates_batches_and_reports_statuses(): void {
		$key      = 'a1b2c3d4e5f60718293a4b5c6d7e8f90';
		$captured = array();

		WP_Mock::userFunction( 'wp_json_encode' )->andReturnUsing(
			static fn( $data, $flags = 0 ) => (string) json_encode( $data, $flags )
		);
		WP_Mock::userFunction( 'is_wp_error' )->andReturn( false );
		WP_Mock::userFunction( 'wp_remote_post' )->andReturnUsing(
			static function ( string $url, array $args ) use ( &$captured ): array {
				$captured[] = array(
					'url'  => $url,
					'args' => $args,
				);
				$code       = 1 === count( $captured ) ? 200 : 202;
				return array( 'response' => array( 'code' => $code ) );
			}
		);
		WP_Mock::userFunction( 'wp_remote_retrieve_response_code' )->andReturnUsing(
			static fn( array $res ): int => (int) ( $res['response']['code'] ?? 0 )
		);

		$urls = array(
			'https://metal-divider.com/',
			'https://metal-divider.com/',
			'https://metal-divider.com/patterns/',
			'https://metal-divider.com/laser-cut-panels/',
			'not-a-url',
		);

		$results = IndexNow::submit_urls( $urls, 'metal-divider.com', $key, 2 );

		$this->assertCount( 2, $captured );
		$this->assertSame( IndexNow::ENDPOINT, $captured[0]['url'] );

		$batch1 = json_decode( (string) $captured[0]['args']['body'], true );
		$batch2 = json_decode( (string) $captured[1]['args']['body'], true );

		$this->assertSame( 'metal-divider.com', $batch1['host'] );
		$this->assertSame( $key, $batch1['key'] );
		$this->assertSame( 'https://metal-divider.com/' . $key . '.txt', $batch1['keyLocation'] );
		$this->assertSame( array( 'https://metal-divider.com/', 'https://metal-divider.com/patterns/' ), $batch1['urlList'] );
		$this->assertSame( array( 'https://metal-divider.com/laser-cut-panels/' ), $batch2['urlList'] );

		$this->assertSame(
			array(
				array(
					'batch'  => 1,
					'count'  => 2,
					'status' => 200,
					'ok'     => true,
					'error'  => '',
				),
				array(
					'batch'  => 2,
					'count'  => 1,
					'status' => 202,
					'ok'     => true,
					'error'  => '',
				),
			),
			$results
		);
	}

	/**
	 * Verifies automatic post publication submits localized pattern URLs once per 15-minute
	 * cooldown on production, skips staging hosts, and bounds `md_site_indexnow_log`.
	 */
	public function test_on_transition_post_status_submits_with_cooldown_and_skips_staging(): void {
		$key  = 'a1b2c3d4e5f60718293a4b5c6d7e8f90';
		$home = 'https://metal-divider.com';

		/**
		 * Simulated WP option store.
		 *
		 * @var array<string, mixed> $options
		 */
		$options = array( IndexNow::OPTION_KEY => $key );

		/**
		 * Simulated WP transient store.
		 *
		 * @var array<string, mixed> $transients
		 */
		$transients = array();
		$posts_sent = 0;

		WP_Mock::userFunction( 'wp_is_post_revision' )->andReturn( false );
		WP_Mock::userFunction( 'wp_is_post_autosave' )->andReturn( false );
		WP_Mock::userFunction( 'get_option' )->andReturnUsing(
			static function ( string $name ) use ( &$home, &$options ) {
				if ( 'home' === $name ) {
					return $home;
				}
				return $options[ $name ] ?? false;
			}
		);
		WP_Mock::userFunction( 'update_option' )->andReturnUsing(
			static function ( string $name, $value ) use ( &$options ): bool {
				$options[ $name ] = $value;
				return true;
			}
		);
		WP_Mock::userFunction( 'get_transient' )->andReturnUsing(
			static function ( string $k ) use ( &$transients ) {
				return $transients[ $k ] ?? false;
			}
		);
		WP_Mock::userFunction( 'set_transient' )->andReturnUsing(
			static function ( string $k, $v ) use ( &$transients ): bool {
				$transients[ $k ] = $v;
				return true;
			}
		);
		WP_Mock::userFunction( 'get_permalink' )->andReturn( 'https://metal-divider.com/pattern/agave/' );
		WP_Mock::userFunction( 'wp_json_encode' )->andReturnUsing(
			static fn( $d, $f = 0 ) => (string) json_encode( $d, $f )
		);
		WP_Mock::userFunction( 'is_wp_error' )->andReturn( false );
		WP_Mock::userFunction( 'wp_remote_post' )->andReturnUsing(
			static function () use ( &$posts_sent ): array {
				++$posts_sent;
				return array( 'response' => array( 'code' => 200 ) );
			}
		);
		WP_Mock::userFunction( 'wp_remote_retrieve_response_code' )->andReturn( 200 );

		$post              = new \WP_Post( new \stdClass() );
		$post->ID          = 777;
		$post->post_type   = 'product';
		$post->post_name   = 'agave';
		$post->post_status = 'publish';

		$indexnow = new IndexNow();

		// 1. Staging host is ignored completely.
		$home = 'https://staging.metal-divider.com';
		$indexnow->on_transition_post_status( 'publish', 'draft', $post );
		$this->assertSame( 0, $posts_sent );

		// 2. Production host submits all 9 language URLs and writes ring-buffer log.
		$home = 'https://metal-divider.com';
		$indexnow->on_transition_post_status( 'publish', 'draft', $post );
		$this->assertSame( 1, $posts_sent );
		$log = IndexNow::get_submission_log();
		$this->assertCount( 1, $log );
		$this->assertSame( 'publish:product:777', $log[0]['trigger'] );
		$this->assertSame( 9, $log[0]['urls'] );

		// 3. Immediate second save hits transient cooldown -> no duplicate HTTP POST.
		$indexnow->on_transition_post_status( 'publish', 'publish', $post );
		$this->assertSame( 1, $posts_sent );
	}
}
