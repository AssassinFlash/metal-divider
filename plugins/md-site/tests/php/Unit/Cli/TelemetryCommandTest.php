<?php
/**
 * Unit tests for MetalDivider\Site\Cli\TelemetryCommand.
 *
 * @package MetalDivider\Site
 */

declare( strict_types = 1 );

namespace MetalDivider\Site\Tests\Unit\Cli;

use MetalDivider\Site\Cli\TelemetryCommand;
use MetalDivider\Site\Tests\TestCase;
use WP_Mock;

/**
 * Tests for `wp md-site telemetry summary` and `wp md-site telemetry verify`.
 *
 * @covers \MetalDivider\Site\Cli\TelemetryCommand
 */
final class TelemetryCommandTest extends TestCase {

	/**
	 * Verifies `wp md-site telemetry verify` lists, sets, and clears tokens cleanly.
	 */
	public function test_verify_command_lists_sets_and_clears_tokens(): void {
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

		$cmd = new TelemetryCommand();

		ob_start();
		$cmd->verify(
			array(),
			array(
				'provider' => 'bing',
				'token'    => 'BINGVERIFY1234',
			)
		);
		$set_out = (string) ob_get_clean();
		$this->assertStringContainsString( 'Configured bing (msvalidate.01).', $set_out );

		ob_start();
		$cmd->verify( array(), array() );
		$list_out = (string) ob_get_clean();
		$this->assertStringContainsString( 'bing       meta=msvalidate.01              status=configured', $list_out );

		ob_start();
		$cmd->verify(
			array(),
			array(
				'provider' => 'bing',
				'clear'    => true,
			)
		);
		$clear_out = (string) ob_get_clean();
		$this->assertStringContainsString( 'Cleared bing token.', $clear_out );
	}

	/**
	 * Verifies `wp md-site telemetry summary` outputs JSON and text summaries.
	 */
	public function test_summary_command_outputs_text_and_json(): void {
		WP_Mock::userFunction( 'get_option' )->andReturn( false );
		WP_Mock::userFunction( 'wp_json_encode' )->andReturnUsing(
			static fn( $d, $f = 0 ) => (string) json_encode( $d, $f )
		);

		$cmd = new TelemetryCommand();

		ob_start();
		$cmd->summary( array(), array() );
		$text_out = (string) ob_get_clean();
		$this->assertStringContainsString( 'crawl_events_total:', $text_out );
		$this->assertStringContainsString( 'Telemetry summary complete.', $text_out );

		ob_start();
		$cmd->summary( array(), array( 'format' => 'json' ) );
		$json_out = (string) ob_get_clean();
		$this->assertStringContainsString( '"crawl_telemetry"', $json_out );
		$this->assertStringContainsString( '"providers_ready"', $json_out );
	}
}
