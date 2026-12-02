<?php
/**
 * Every asset a LiveCanvas template references exists in this repository.
 *
 * @package MetalDivider\Site
 */

declare( strict_types = 1 );

namespace MetalDivider\Site\Tests\Unit\Presentation;

use MetalDivider\Site\Presentation\Assets;
use MetalDivider\Site\Presentation\Templates;
use MetalDivider\Site\Tests\TestCase;
use WP_Mock;

/**
 * The custom-screen faces' logos shipped broken: the templates pointed at
 * `/wp-content/uploads/stainless-steel-expert-logo--300w.jpg`, a name the
 * old site's CDN carried (`?width=300`) but the media pipeline never
 * produced — the pipeline emits WebP only, and the approved 1048x1046
 * JPEG was never in the corpus. WordPress answered that address with a
 * 301 to the homepage, so both logos rendered as alt text on every
 * viewport.
 *
 * The guard: an asset a template addresses under this plugin's own assets
 * directory is a repository file, so the build can prove it exists before
 * the deployment does; and the uploads plane is WebP only (spec 15 §2.1),
 * so a JPEG/PNG address there is a name no build will ever create.
 *
 * @coversNothing
 */
final class TemplateAssetsTest extends TestCase {

	/**
	 * The plugin's own assets, as the templates address them.
	 */
	private const PLUGIN_ASSETS = '/wp-content/plugins/md-site/';

	/**
	 * Every template and partial the inventory names.
	 *
	 * @return array<string, string> absolute path => repository-relative label.
	 */
	private function sources(): array {
		$reflection = new \ReflectionClass( Templates::class );
		$sources    = array();
		foreach ( array( 'FILES', 'PAGES', 'PARTIALS' ) as $constant ) {
			$table = $reflection->getConstant( $constant );
			foreach ( $table as $key => $entry ) {
				// FILES maps a request condition to the file name; PAGES maps
				// a template slug to ( file, title, page slug ); PARTIALS maps
				// the file itself to ( slug, title, assignment ).
				$file             = 'PARTIALS' === $constant
					? (string) $key
					: ( 'FILES' === $constant ? (string) $entry : (string) $entry[0] );
				$path             = Templates::path( $file, 'PARTIALS' === $constant );
				$sources[ $path ] = $file;
			}
		}
		return $sources;
	}

	/**
	 * The plugin root `Templates::path()` resolves against.
	 */
	private function plugin_root(): string {
		return dirname( (string) ( new \ReflectionClass( Templates::class ) )->getFileName() ) . '/../..';
	}

	/**
	 * No template addresses a plugin asset that is not in the repository.
	 */
	public function test_every_plugin_asset_a_template_addresses_exists(): void {
		$root    = $this->plugin_root();
		$checked = 0;
		foreach ( $this->sources() as $path => $file ) {
			$source = (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a repository file in a test.
			preg_match_all( '#' . preg_quote( self::PLUGIN_ASSETS, '#' ) . '[^"\'\s)>]+#', $source, $matches );
			foreach ( array_unique( $matches[0] ) as $address ) {
				$relative = substr( (string) $address, strlen( self::PLUGIN_ASSETS ) );
				$on_disk  = $root . '/' . $relative;
				$this->assertFileExists( $on_disk, "{$file} addresses {$address}, which this repository does not hold" );
				++$checked;
			}
		}
		$this->assertGreaterThan( 0, $checked, 'the scan finds the templates\' plugin assets' );
	}

	/**
	 * No template addresses a non-WebP file under uploads: the final media
	 * pipeline emits WebP only, so such a name can never be served.
	 */
	/**
	 * A logo or mark that is visible without script carries a real `src`.
	 *
	 * The carried chrome defers images with `is="xo-lazyload"` + `xo-src`:
	 * `setupLazyload` copies the attribute into `src` when the element nears
	 * the viewport, which is a script-only path. The footer is on every page,
	 * so its brand mark must render with JavaScript off — measured on
	 * production across thirteen faces with `javaScriptEnabled: false`:
	 * every one reported exactly one broken image, and it was this logo.
	 *
	 * The assertion excludes `xo-src=`, which is the defect itself: a plain
	 * `\bsrc=` pattern matches inside `xo-src=` and passes a template that
	 * has no source at all. Verified by removing the attribute — the loose
	 * version stayed green, the negative-lookbehind version fails.
	 */
	public function test_the_footer_logo_carries_a_real_source(): void {
		$path = dirname( __DIR__, 4 ) . '/content/livecanvas/partials/footer.html';
		$this->assertFileExists( $path );
		$footer = (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a repository file in a test.

		$this->assertMatchesRegularExpression(
			'/<img\b[^>]*?(?<![\w-])src=/',
			$footer,
			'the footer logo must carry src, not only a deferred attribute: without JavaScript the deferred path never runs'
		);
	}

	/**
	 * No template addresses a non-WebP file under uploads: the final media
	 * pipeline emits WebP only, so such a name can never be served.
	 */
	public function test_no_template_addresses_a_non_webp_upload(): void {
		$pattern = '#/wp-content/uploads/[^"\'\s)>]+\.(?:jpe?g|png|gif)#i';
		foreach ( $this->sources() as $path => $file ) {
			$source = (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a repository file in a test.
			preg_match_all( $pattern, $source, $matches );
			$this->assertSame(
				array(),
				$matches[0],
				"{$file} addresses a non-WebP upload the media pipeline never produces: " . implode( ', ', array_unique( $matches[0] ) )
			);
		}
	}

	/**
	 * No WindPress volume loads a file from the old shop's host.
	 *
	 * The T4 asset rewrite (`tools/template-convert`) only ever walked the
	 * template HTML, so a `background-image: url('//metalpartition.com/…')`
	 * carried in a volume's inline-style rules survived every conversion:
	 * four `.hero-chip-swatch` rules did, and the site's CSP (`default-src
	 * 'self'`) blocked all four requests, leaving the pattern chips' swatch
	 * dots empty. A volume is repository CSS served from this site, so an
	 * address on the old host is a request that can only fail.
	 */
	public function test_no_volume_loads_a_file_from_the_old_host(): void {
		$dir     = dirname( (string) ( new \ReflectionClass( Templates::class ) )->getFileName() ) . '/../../content/windpress';
		$files   = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS ) );
		$scanned = 0;
		foreach ( $files as $file ) {
			$source   = (string) file_get_contents( (string) $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a repository file in a test.
			$relative = basename( (string) $file );
			preg_match_all( '#(?:https?:)?//(?:www\.)?metalpartition\.com/[^"\'\s)]*#i', $source, $matches );
			$this->assertSame(
				array(),
				array_values( array_unique( $matches[0] ) ),
				"{$relative} loads a file from the old shop's host, which the CSP blocks: " . implode( ', ', array_unique( $matches[0] ) )
			);
			++$scanned;
		}
		$this->assertGreaterThan( 30, $scanned, 'the scan walks the volume set' );
	}

	/**
	 * No template repeats an `id`.
	 *
	 * `custom-screens` carried the old landing page's `id="contact"` twice —
	 * once on the `<section>` and once on the zero-height offset `<div>` the
	 * old markup also put there. A browser resolves a fragment to the first
	 * match in document order, so the `<section>` always won and the offset
	 * div was dead; the duplicate is invalid HTML either way and the
	 * accessibility tree it produces is ambiguous. (`scroll-padding-top` on
	 * `html`, `calc(var(--md-header-h) + 16px)`, is what actually keeps the
	 * fixed header off an anchor target.)
	 */
	public function test_no_template_repeats_an_id(): void {
		foreach ( $this->sources() as $path => $file ) {
			$source = (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a repository file in a test.
			preg_match_all( '/\sid="([^"]+)"/', $source, $matches );
			$counts     = array_count_values( $matches[1] );
			$duplicates = array_keys( array_filter( $counts, static fn( int $n ): bool => $n > 1 ) );
			sort( $duplicates );
			$this->assertSame(
				array(),
				$duplicates,
				"{$file} repeats " . implode( ', ', $duplicates )
			);
		}
	}

	/**
	 * A video a template plays is a real local file, and never a framed one.
	 *
	 * The two face templates' closing "cutting process" lightboxes were
	 * converted carrying an `<iframe src="….webp">` — the poster frame
	 * written into the frame's address. That WebP thumbnail did not exist
	 * either: the stem's only file is the film, so the frame asked for a 404.
	 *
	 * Pointing the same iframe at the real MP4 does not repair it. When the
	 * conversion landed the site's CSP was `frame-src
	 * https://challenges.cloudflare.com` — Turnstile and nothing else — so
	 * every same-origin file was refused as a frame, and the console said so
	 * on a plain page load, before any lightbox was opened, because the
	 * hidden frame navigates anyway:
	 *
	 *   Framing '…-hd-1080p-4-8mbps-68978841.mp4' violates the following
	 *   Content Security Policy directive: "frame-src
	 *   https://challenges.cloudflare.com"
	 *
	 * A `<video>` is not a frame: `media-src` falls back to `default-src
	 * 'self'`, so the same file plays (measured readyState 4, 47.6 s,
	 * 606x1080, in the sibling section of the same page). The fix is the
	 * element, not the address.
	 *
	 * So two rules, and the second is the one that keeps the first honest:
	 * no template frames a local file, and every `<source>` a `<video>` names
	 * is a video file that exists. A poster in a `<source>` is the same bug
	 * wearing the right element.
	 */
	public function test_video_is_played_by_a_video_element_not_a_frame(): void {
		$uploads = $this->instance_uploads();
		$sources = 0;
		$videos  = 0;

		foreach ( $this->sources() as $path => $file ) {
			$markup = (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a repository file in a test.

			preg_match_all( '/<iframe\b[^>]*>/i', $markup, $frames );
			foreach ( $frames[0] as $frame ) {
				preg_match( '/\bsrc\s*=\s*"([^"]*)"/i', $frame, $src );
				$address = (string) ( $src[1] ?? '' );
				$this->assertDoesNotMatchRegularExpression(
					'#^/wp-content/#',
					$address,
					"{$file} frames a local address ('{$address}'); frame-src now allows 'self' for the chat card, but a frame is still the wrong element for local media — play it with <video>"
				);
			}

			preg_match_all( '/<video\b[^>]*>.*?<\/video>/is', $markup, $blocks );
			foreach ( $blocks[0] as $block ) {
				++$videos;
				preg_match_all( '/<source\b[^>]*>/i', $block, $tag_list );
				$this->assertNotSame(
					array(),
					$tag_list[0],
					"{$file} ships a <video> with no <source>: nothing to play"
				);
				foreach ( $tag_list[0] as $tag ) {
					preg_match( '/\bsrc\s*=\s*"([^"]*)"/i', $tag, $src );
					$address = (string) ( $src[1] ?? '' );
					++$sources;

					$this->assertMatchesRegularExpression(
						'/\.(?:mp4|webm|ogv|ogg|mov)(?:\?|#|$)/i',
						$address,
						"{$file} names '{$address}' as a video source, which is not a video file — a poster frame here plays nothing"
					);

					if ( 0 === strpos( $address, '/wp-content/plugins/md-site/assets/workshop/' ) ) {
						$this->assertFileExists(
							dirname( __DIR__, 4 ) . '/assets/workshop/' . basename( $address ),
							"{$file} plays workshop clip '{$address}', which must exist in plugins/md-site/assets/workshop/"
						);
					} else {
						$this->assertDoesNotMatchRegularExpression(
							'#^/wp-content/plugins/#',
							$address,
							"{$file} plays '{$address}' from outside the managed workshop bundle; uploads or assets/workshop is where films live"
						);
					}

					if ( null !== $uploads && 0 === strpos( $address, '/wp-content/uploads/' ) ) {
						$this->assertFileExists(
							$uploads . '/' . basename( $address ),
							"{$file} plays '{$address}', which is not in the instance's uploads"
						);
					}
				}
			}
		}

		// A regex change that stops matching would make the guard vacuous.
		$this->assertGreaterThanOrEqual( 3, $videos, 'the templates ship their video sections; the scan found fewer' );
		$this->assertGreaterThanOrEqual( 3, $sources, 'those videos carry a <source> each; the scan found fewer' );
	}

	/**
	 * The instance's uploads directory, or null when this is not this Mac.
	 *
	 * Same contract as `ImageSizesTest::upload_widths()`: the finished set
	 * is a local-only artefact (never in the repository), so the existence
	 * half of the assertions above runs here and is skipped in CI rather
	 * than asserted against a path CI does not have.
	 */
	private function instance_uploads(): ?string {
		$home = getenv( 'MD_LOCAL_HOME' );
		$base = ( false === $home || '' === $home ? ( getenv( 'HOME' ) . '/metal-divider-local' ) : $home )
			. '/dev/wordpress/wp-content/uploads/2026/10';
		return is_dir( $base ) ? $base : null;
	}

	/**
	 * The landing face's 16px rem base stays scoped to that face.
	 *
	 * The carried faces were captured from old pages that ran at
	 * `html { font-size: 62.5% }`; the landing page alone ran at the
	 * browser's 16px (measured on the old page 2026-10-26: `3rem` = 48px).
	 * `custom-screens.css` therefore restores a 16px root under
	 * `html:has(#hero-section-template--22465876033789__hero_landing_yPiYEt)`.
	 * The second brand nav used to be that guard and has been removed; the
	 * hero section is the marker this face still emits. The WindPress cache is one stylesheet for
	 * every face, so an unscoped `html { font-size: 100% }` would resize all
	 * of them — this test pins the guard, and the body pin that keeps
	 * base.css's rem-sized body text at its old 16px.
	 */
	public function test_the_landing_rem_base_stays_scoped_to_its_face(): void {
		$volume = (string) ( new \ReflectionClass( Templates::class ) )->getFileName();
		$path   = dirname( $volume ) . '/../../content/windpress/custom-screens.css';
		$source = (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a repository file in a test.
		$this->assertMatchesRegularExpression(
			'/html:has\(\s*#hero-section-template--22465876033789__hero_landing_yPiYEt\s*\)\s*\{\s*font-size:\s*100%\s*;?\s*\}/',
			$source,
			'the landing face restores the 16px root its capture assumed'
		);
		$this->assertMatchesRegularExpression(
			'/html:has\(\s*#hero-section-template--22465876033789__hero_landing_yPiYEt\s*\)\s*body\s*\{\s*font-size:\s*1rem\s*;?\s*\}/',
			$source,
			'the body is pinned so base.css\'s rem body size does not inflate'
		);
		// An unscoped root override would resize every other face: every
		// `html { font-size: … }` in this volume must carry the guard. The
		// comments are dropped first — this volume's own header explains the
		// old rule in prose.
		$rules = (string) preg_replace( '#/\*.*?\*/#s', '', $source );
		preg_match_all( '/html(?::has\([^)]+\))?\s*\{[^}]*font-size\s*:[^;}]*/', $rules, $roots, PREG_OFFSET_CAPTURE );
		foreach ( $roots[0] as $root ) {
			$this->assertStringContainsString(
				'#hero-section-template--22465876033789__hero_landing_yPiYEt',
				$root[0],
				'a root font-size in custom-screens.css is not scoped to this face'
			);
		}
	}

	/**
	 * The runtime's cache key follows the file, not the release number.
	 *
	 * A code-only deploy leaves the plugin header at its last release, so the
	 * URL kept `?ver=0.3.2` while the bytes changed, and Hostinger's CDN
	 * serves plugin assets with a seven-day TTL. Measured on production
	 * 2026-10-27: the footer dock shipped, the file on disk and the bytes
	 * served over HTTP both carried the new function, and visitors still ran
	 * the previous script (`x-hcdn-cache-status: HIT, age: 81`). The block sat
	 * undriven for as long as the cache held, and the deploy's own page
	 * checks could not see it.
	 *
	 * The assertion is on the shape, because the value depends on the file:
	 * a version, a dot, and a digest. What matters is that it is not the bare
	 * header string, which is what a regression would put back.
	 */
	public function test_the_runtime_cache_key_follows_the_file(): void {
		$keyed = Assets::version( 'assets/js/md-chrome.js' );
		$bare  = Assets::version();

		$this->assertMatchesRegularExpression(
			'/^' . preg_quote( $bare, '/' ) . '\.[0-9a-f]{6,}$/',
			$keyed,
			'the asset key is the plugin version plus a digest of the file'
		);
		$this->assertNotSame( $bare, $keyed, 'the key is not the bare release number: a code-only deploy must still bust the cache' );
	}

	/**
	 * Anonymous visitors receive md-consent ahead of md-clarity and md-ga4
	 * (with md-consent declared as their dependency) and zero inline scripts;
	 * logged-in users skip all three analytics/consent scripts.
	 */
	public function test_assets_enqueues_consent_before_clarity_and_ga4_for_visitors(): void {
		$enqueued = array();
		WP_Mock::userFunction( 'plugin_dir_url' )->andReturn( 'https://metal-divider.com/wp-content/plugins/md-site/' );
		WP_Mock::userFunction( 'wp_enqueue_script' )->andReturnUsing(
			static function ( string $handle, string $src = '', array $deps = array() ) use ( &$enqueued ): void {
				$enqueued[] = array(
					'handle' => $handle,
					'src'    => $src,
					'deps'   => $deps,
				);
			}
		);
		WP_Mock::userFunction( 'is_user_logged_in' )->once()->andReturn( false );

		( new Assets() )->enqueue();

		$handles = array_column( $enqueued, 'handle' );
		$by_name = array();
		foreach ( $enqueued as $row ) {
			$by_name[ $row['handle'] ] = $row;
		}

		$this->assertContains( 'md-consent', $handles );
		$this->assertContains( 'md-clarity', $handles );
		$this->assertContains( 'md-ga4', $handles );

		$consent_pos = array_search( 'md-consent', $handles, true );
		$clarity_pos = array_search( 'md-clarity', $handles, true );
		$ga4_pos     = array_search( 'md-ga4', $handles, true );

		$this->assertIsInt( $consent_pos );
		$this->assertIsInt( $clarity_pos );
		$this->assertIsInt( $ga4_pos );
		$this->assertLessThan( $clarity_pos, $consent_pos, 'md-consent must enqueue before md-clarity' );
		$this->assertLessThan( $ga4_pos, $consent_pos, 'md-consent must enqueue before md-ga4' );
		$this->assertSame( array( 'md-consent' ), $by_name['md-clarity']['deps'] );
		$this->assertSame( array( 'md-consent' ), $by_name['md-ga4']['deps'] );

		// Logged-in users skip consent + analytics scripts cleanly.
		$enqueued = array();
		WP_Mock::userFunction( 'is_user_logged_in' )->once()->andReturn( true );
		( new Assets() )->enqueue();
		$logged_in_handles = array_column( $enqueued, 'handle' );
		$this->assertNotContains( 'md-consent', $logged_in_handles );
		$this->assertNotContains( 'md-clarity', $logged_in_handles );
		$this->assertNotContains( 'md-ga4', $logged_in_handles );
	}

	/**
	 * Consent controller and analytics bootstrappers enforce zero-network-before-consent,
	 * idempotent `md:consent-granted` initialization, and phone-agnostic JS/CSS selectors.
	 */
	public function test_consent_gate_scripts_and_phone_agnostic_selectors(): void {
		$root       = $this->plugin_root();
		$consent_js = (string) file_get_contents( $root . '/assets/js/md-consent.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a repository file in a test.
		$ga4_js     = (string) file_get_contents( $root . '/assets/js/md-ga4.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a repository file in a test.
		$clarity_js = (string) file_get_contents( $root . '/assets/js/md-clarity.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a repository file in a test.
		$chrome_js  = (string) file_get_contents( $root . '/assets/js/md-chrome.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a repository file in a test.
		$custom_css = (string) file_get_contents( $root . '/content/windpress/custom-screens.css' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a repository file in a test.
		$chrome_css = (string) file_get_contents( $root . '/content/windpress/chrome.css' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a repository file in a test.
		$pdp_css    = (string) file_get_contents( $root . '/content/windpress/pdp.css' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a repository file in a test.

		// 1. md-consent.js contract.
		$this->assertFileExists( $root . '/assets/js/md-consent.js' );
		$this->assertStringContainsString( 'md_consent_analytics', $consent_js );
		$this->assertStringContainsString( 'md-consent-banner', $consent_js );
		$this->assertStringContainsString( '[data-md-consent-accept]', $consent_js );
		$this->assertStringContainsString( '[data-md-consent-reject]', $consent_js );
		$this->assertStringContainsString( '[data-md-consent-open]', $consent_js );
		$this->assertStringContainsString( 'md:consent-granted', $consent_js );
		$this->assertStringContainsString( 'Escape', $consent_js );

		// 2. md-ga4.js and md-clarity.js gate third-party script injection behind consent.
		$analytics_scripts = array(
			'md-ga4.js'     => $ga4_js,
			'md-clarity.js' => $clarity_js,
		);
		foreach ( $analytics_scripts as $name => $src ) {
			$this->assertStringContainsString( 'md_consent_analytics', $src, "{$name} must read md_consent_analytics" );
			$this->assertStringContainsString( 'md:consent-granted', $src, "{$name} must listen for md:consent-granted" );
			$this->assertStringContainsString( 'once: true', $src, "{$name} must register a one-shot consent listener" );
			$this->assertStringContainsString( 'if ( initialized )', $src, "{$name} must initialize idempotently" );
		}

		// 3. Phone-agnostic JS/CSS selectors (no hardcoded old HK number).
		$this->assertStringNotContainsString( '85264731687', $chrome_js );
		$this->assertStringContainsString( 'a[href^="https://wa.me/"]', $chrome_js );
		$this->assertDoesNotMatchRegularExpression( '~a\[href[^\]]*wa\.me/\d+~', $chrome_js );
		$this->assertStringNotContainsString( '85264731687', $custom_css );
		$this->assertStringContainsString( 'a[href^="https://wa.me/"]', $custom_css );

		// 4. Consent banner + footer button + PDP eyebrow link styles present and rem-free.
		$this->assertStringContainsString( '#md-consent-banner.md-consent', $chrome_css );
		$this->assertStringContainsString( '.md-footer__legal-btn', $chrome_css );
		$this->assertStringContainsString( 'a.pdp-eyebrow', $pdp_css );
		$consent_pos = strpos( $chrome_css, '/* --- Analytics Consent Banner' );
		$this->assertIsInt( $consent_pos );
		$consent_css = substr( $chrome_css, $consent_pos );
		$this->assertDoesNotMatchRegularExpression( '/\drem\b/i', $consent_css, 'consent CSS must use px only, never rem' );
	}
}
