<?php
/**
 * The `wp md-site present` command.
 *
 * @package MetalDivider\Site
 */

declare( strict_types = 1 );

namespace MetalDivider\Site\Cli;

use MetalDivider\Site\Presentation\LiveCanvasOptions;
use MetalDivider\Site\Presentation\Templates;
use MetalDivider\Site\Presentation\Tokens;
use MetalDivider\Site\Presentation\WindPressVolume;
use MetalDivider\Site\Seo\SitemapLastmod;
use WP_CLI;

/**
 * Installs the presentation layer from this plugin's files: the
 * WindPress volume (tokens first, then every template and component
 * volume), the LiveCanvas templates (page-type keys reclaimed, per-page
 * faces created and their pages pointed at them, the chrome partials
 * registered with LiveCanvas's own header/footer assignment — spec 19
 * §3/§4), and the two idempotent tokens guards (spec 17 §4.4). Every
 * step is idempotent, so a second run writes nothing.
 */
final class PresentCommand {

	/**
	 * Installs the presentation files into the current site.
	 *
	 * ## OPTIONS
	 *
	 * [--check]
	 * : Read-only drift check instead of an install: the DB against the
	 * files, exit 1 with one line per drift row.
	 *
	 * @when after_wp_load
	 *
	 * @param array<int, string>   $args       Positional arguments.
	 * @param array<string, mixed> $assoc_args Options.
	 */
	public function present( array $args, array $assoc_args ): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			WP_CLI::error( 'Run as an administrator: wp md-site present --user=<admin>.' );
		}
		if ( isset( $assoc_args['check'] ) ) {
			$this->check();
			return;
		}

		$removed = ( new Tokens() )->uninstall();
		WP_CLI::log( $removed ? 'tokens: removed the Additional CSS copy (the WindPress volume serves content/windpress/tokens.css)' : 'tokens: no Additional CSS copy to remove' );

		$stripped = ( new Tokens() )->detach_from_partials();
		WP_CLI::log( sprintf( 'partials: tokens style blocks stripped from %d', $stripped ) );

		( new WindPressVolume() )->install();
		WP_CLI::log( 'windpress volume: ' . implode( ', ', array_map( 'basename', WindPressVolume::files() ) ) );

		// Cached mode: the compiled cache is the stylesheet; the play CDN's
		// runtime (a 600KB inline VFS plus a client-side compiler) is exactly
		// the runtime conversion the stack rules out and the CSP blocks.
		// Gutenberg integration is disabled too because every front-end face
		// renders through LiveCanvas, not core blocks.
		$options = json_decode( (string) get_option( 'windpress_options', '{}' ), true );
		$options = is_array( $options ) ? $options : array();
		$changed = array();
		if ( ! isset( $options['performance'] ) || ! is_array( $options['performance'] ) ) {
			$options['performance'] = array();
		}
		if ( 'cached' !== ( $options['performance']['mode'] ?? '' ) ) {
			$options['performance']['mode'] = 'cached';
			$changed[]                      = 'performance mode set to cached';
		}
		if ( ! isset( $options['integration'] ) || ! is_array( $options['integration'] ) ) {
			$options['integration'] = array();
		}
		if ( ! isset( $options['integration']['gutenberg'] ) || ! is_array( $options['integration']['gutenberg'] ) ) {
			$options['integration']['gutenberg'] = array();
		}
		if ( false !== ( $options['integration']['gutenberg']['enabled'] ?? null ) ) {
			$options['integration']['gutenberg']['enabled'] = false;
			$changed[]                                      = 'gutenberg integration disabled';
		}
		if ( array() !== $changed ) {
			update_option( 'windpress_options', (string) wp_json_encode( $options ) );
			WP_CLI::log( 'windpress: ' . implode( '; ', $changed ) );
		}

		$enabled = ( new LiveCanvasOptions() )->enable();
		WP_CLI::log( $enabled ? 'livecanvas: dynamic templating + chrome partials enabled' : 'livecanvas: already enabled' );

		$report = ( new Templates() )->sync();
		WP_CLI::log(
			sprintf(
				'templates: %d created, %d updated, %d unchanged; partials: %d created, %d updated; pages assigned: %d',
				$report['created'],
				$report['updated'],
				$report['unchanged'],
				$report['partials_created'],
				$report['partials_updated'],
				$report['pages_assigned']
			)
		);
		if ( array() !== $report['pages_missing'] ) {
			WP_CLI::warning( 'pages not installed (the migrator creates them, ticket #31): ' . implode( ', ', $report['pages_missing'] ) );
		}

		$lastmod = SitemapLastmod::sync_post_modified_from_templates();
		WP_CLI::log(
			sprintf(
				'sitemap lastmod: %d pages updated, %d products updated, %d transients cleared',
				$lastmod['pages_updated'],
				$lastmod['products_updated'],
				$lastmod['transients_cleared']
			)
		);

		WP_CLI::success( 'Presentation installed.' );
	}

	/**
	 * The read-only drift check (spec 19 §8 G1): every face's DB
	 * post_content against its file, every page assignment against its
	 * template. Zero rows is the pass.
	 */
	private function check(): void {
		$rows = ( new Templates() )->drift();
		if ( array() === $rows ) {
			WP_CLI::success( 'present drift: 0 rows — the site matches the files.' );
			return;
		}
		foreach ( $rows as $row ) {
			WP_CLI::log( sprintf( '%s · %s · %s', $row['surface'], $row['target'], $row['detail'] ) );
		}
		WP_CLI::error( sprintf( 'present drift: %d rows (run wp md-site present to repair)', count( $rows ) ) );
	}
}
