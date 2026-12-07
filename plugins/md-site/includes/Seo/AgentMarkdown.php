<?php
/**
 * Content-negotiated `Accept: text/markdown` protocol view with strict zero-cache-poisoning guards.
 *
 * @package MetalDivider\Site\Seo
 */

declare( strict_types = 1 );

namespace MetalDivider\Site\Seo;

use MetalDivider\Site\I18n\Dictionary;
use MetalDivider\Site\I18n\Languages;

/**
 * Serves clean, high-signal Markdown representations of public pattern pages,
 * series archives, the pattern library, the front page, and core commercial pages
 * when an AI agent or HTTP client explicitly prefers `text/markdown` via `HTTP_ACCEPT`.
 *
 * Never caches Markdown responses into LiteSpeed or shared CDN caches (`DONOTCACHEPAGE`,
 * `litespeed_control_set_nocache`, `Cache-Control: private, no-store...`,
 * `X-LiteSpeed-Cache-Control: no-cache, no-store`, `Vary: Accept, Accept-Encoding`) so
 * browser HTML visitors can never receive Markdown by cache poisoning.
 */
final class AgentMarkdown {

	/**
	 * Canonical site-wide material wording in English.
	 */
	private const MATERIAL_EN = 'Stainless Steel (304 / 316)';

	/**
	 * `.htaccess` marker block delimiters for the LiteSpeed Markdown cache bypass.
	 */
	public const HTACCESS_BEGIN = '# BEGIN MD_AGENT_MARKDOWN';
	public const HTACCESS_END   = '# END MD_AGENT_MARKDOWN';

	/**
	 * Returns the canonical `.htaccess` marker block instructing LiteSpeed Web Server
	 * to bypass its page cache when `Accept` mentions `text/markdown`, so already-warmed
	 * HTML URLs still reach `AgentMarkdown::maybe_serve()` without poisoning HTML caches.
	 */
	public static function htaccess_block(): string {
		return implode(
			"\n",
			array(
				self::HTACCESS_BEGIN,
				'<IfModule LiteSpeed>',
				'RewriteEngine On',
				'RewriteCond %{HTTP:Accept} text/markdown [NC]',
				'RewriteRule .* - [E=Cache-Control:no-cache]',
				'RewriteCond %{REQUEST_METHOD} =OPTIONS',
				'RewriteRule .* - [E=Cache-Control:no-cache]',
				'</IfModule>',
				self::HTACCESS_END,
			)
		);
	}

	/**
	 * Idempotently injects or updates the `MD_AGENT_MARKDOWN` LiteSpeed bypass block
	 * in `<abspath>/.htaccess`, placed right before `# BEGIN WordPress` so it executes
	 * after `# END LSCACHE` and before WordPress's `[L]` rewrite rule.
	 *
	 * Skips cleanly when `<abspath>/.htaccess` does not exist.
	 *
	 * @param string $abspath WordPress root directory path (`ABSPATH`).
	 * @return array{status: string, file_path: string, error: string} Sync report.
	 */
	public static function ensure_litespeed_bypass( string $abspath ): array {
		$trimmed = rtrim( trim( $abspath ), '/\\' );
		if ( '' === $trimmed ) {
			return array(
				'status'    => 'skipped',
				'file_path' => '',
				'error'     => '',
			);
		}

		$file_path = $trimmed . '/.htaccess';
		clearstatcache( true, $file_path );
		if ( ! is_file( $file_path ) || ! is_readable( $file_path ) ) {
			return array(
				'status'    => 'absent',
				'file_path' => $file_path,
				'error'     => '',
			);
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local site .htaccess sync.
		$current = file_get_contents( $file_path );
		if ( false === $current ) {
			return array(
				'status'    => 'error',
				'file_path' => $file_path,
				'error'     => sprintf( 'failed reading %s', $file_path ),
			);
		}

		$updated = self::apply_htaccess_block( $current );
		if ( $updated === $current ) {
			return array(
				'status'    => 'unchanged',
				'file_path' => $file_path,
				'error'     => '',
			);
		}

		if ( ! is_writable( $file_path ) || ! is_writable( $trimmed ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- Pure filesystem guard before atomic temp file write.
			return array(
				'status'    => 'error',
				'file_path' => $file_path,
				'error'     => sprintf( 'not writable: %s', $file_path ),
			);
		}

		$perms    = fileperms( $file_path );
		$tmp_path = $trimmed . '/.md-htaccess-' . bin2hex( random_bytes( 6 ) ) . '.tmp';
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Atomic temp write before rename.
		$written = file_put_contents( $tmp_path, $updated, LOCK_EX );
		if ( false === $written || strlen( $updated ) !== $written ) {
			if ( file_exists( $tmp_path ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink, WordPress.PHP.NoSilencedErrors.Discouraged -- Temp cleanup after failed write.
				@unlink( $tmp_path );
			}
			return array(
				'status'    => 'error',
				'file_path' => $file_path,
				'error'     => sprintf( 'failed writing temp file for %s', $file_path ),
			);
		}

		if ( false !== $perms ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod, WordPress.PHP.NoSilencedErrors.Discouraged -- Preserve original .htaccess mode bits.
			@chmod( $tmp_path, $perms & 0777 );
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Atomic POSIX rename into ABSPATH/.htaccess.
		if ( ! rename( $tmp_path, $file_path ) ) {
			if ( file_exists( $tmp_path ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink, WordPress.PHP.NoSilencedErrors.Discouraged -- Temp cleanup after failed rename.
				@unlink( $tmp_path );
			}
			return array(
				'status'    => 'error',
				'file_path' => $file_path,
				'error'     => sprintf( 'failed renaming temp file into %s', $file_path ),
			);
		}

		clearstatcache( true, $file_path );
		return array(
			'status'    => 'written',
			'file_path' => $file_path,
			'error'     => '',
		);
	}

	/**
	 * Read-only drift check for the `MD_AGENT_MARKDOWN` `.htaccess` block.
	 *
	 * @param string $abspath WordPress root directory path (`ABSPATH`).
	 * @return list<string> Drift rows (empty when clean or when `.htaccess` is absent).
	 */
	public static function litespeed_bypass_drift( string $abspath ): array {
		$trimmed = rtrim( trim( $abspath ), '/\\' );
		if ( '' === $trimmed ) {
			return array();
		}

		$file_path = $trimmed . '/.htaccess';
		clearstatcache( true, $file_path );
		if ( ! is_file( $file_path ) || ! is_readable( $file_path ) ) {
			return array();
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Read-only drift inspection of .htaccess.
		$current = file_get_contents( $file_path );
		if ( false === $current ) {
			return array( sprintf( 'agent-markdown .htaccess: unreadable at %s', $file_path ) );
		}

		if ( self::apply_htaccess_block( $current ) !== $current ) {
			return array(
				sprintf(
					'agent-markdown .htaccess: LiteSpeed Accept:text/markdown bypass missing or stale in %s (run wp md-site seo to repair)',
					$file_path
				),
			);
		}

		return array();
	}

	/**
	 * Pure transformation that inserts or updates `MD_AGENT_MARKDOWN` in `.htaccess` contents.
	 *
	 * @param string $contents Existing `.htaccess` text.
	 */
	public static function apply_htaccess_block( string $contents ): string {
		$eol        = str_contains( $contents, "\r\n" ) ? "\r\n" : "\n";
		$normalized = str_replace( "\r\n", "\n", $contents );
		$block      = self::htaccess_block();
		$pattern    = '/^' . preg_quote( self::HTACCESS_BEGIN, '/' ) . '.*?^' . preg_quote( self::HTACCESS_END, '/' ) . '/ms';

		if ( 1 === preg_match( $pattern, $normalized ) ) {
			$result = (string) preg_replace( $pattern, $block, $normalized, 1 );
		} elseif ( 1 === preg_match( '/^# BEGIN WordPress/m', $normalized ) ) {
			$result = (string) preg_replace( '/^# BEGIN WordPress/m', $block . "\n# BEGIN WordPress", $normalized, 1 );
		} else {
			$result = $block . "\n" . ltrim( $normalized, "\n" );
		}

		return "\r\n" === $eol ? str_replace( "\n", "\r\n", $result ) : $result;
	}

	/**
	 * Optional HTTP header emitter override for testing.
	 *
	 * @var (callable(string): void)|null
	 */
	private $header_sender;

	/**
	 * Optional request terminator override for testing.
	 *
	 * @var (callable(): void)|null
	 */
	private $terminator;

	/**
	 * Constructs the Markdown negotiation controller with optional test doubles.
	 *
	 * @param (callable(string): void)|null $header_sender Optional HTTP header sender callback.
	 * @param (callable(): void)|null       $terminator    Optional termination callback replacing exit.
	 */
	public function __construct( ?callable $header_sender = null, ?callable $terminator = null ) {
		$this->header_sender = $header_sender;
		$this->terminator    = $terminator;
	}

	/**
	 * Registers the `template_redirect` Markdown negotiation listener.
	 */
	public function register(): void {
		\add_action( 'template_redirect', array( $this, 'maybe_serve' ), 20 );
	}

	/**
	 * Parses an RFC 9110 `Accept` header and returns true only when `text/markdown`
	 * is explicitly requested with `q > 0` and quality factor >= `text/html`.
	 *
	 * Wildcards (`*\/*`, `text/*`) and standard browser headers
	 * (`text/html,application/xhtml+xml,application/xml;q=0.9,*\/*;q=0.8`) never match.
	 *
	 * @param string $accept Raw HTTP `Accept` header value.
	 */
	public static function wants_markdown( string $accept ): bool {
		$raw = trim( $accept );
		if ( '' === $raw ) {
			return false;
		}

		$markdown_q = null;
		$html_q     = null;

		foreach ( explode( ',', $raw ) as $entry ) {
			$entry = trim( $entry );
			if ( '' === $entry ) {
				continue;
			}

			$parts = explode( ';', $entry );
			$type  = strtolower( trim( $parts[0] ) );
			if ( 'text/markdown' !== $type && 'text/html' !== $type ) {
				continue;
			}

			$q = 1.0;
			foreach ( array_slice( $parts, 1 ) as $param ) {
				$param = trim( $param );
				if ( '' === $param || ! str_contains( $param, '=' ) ) {
					continue;
				}
				list( $k, $v ) = array_map( 'trim', explode( '=', $param, 2 ) );
				if ( 'q' !== strtolower( $k ) ) {
					continue;
				}
				if ( 1 === preg_match( '/^(?:0(?:\.\d{0,3})?|1(?:\.0{0,3})?)$/', $v ) ) {
					$q = (float) $v;
				} else {
					$q = 0.0;
				}
				break;
			}

			if ( 'text/markdown' === $type ) {
				$markdown_q = null === $markdown_q ? $q : max( $markdown_q, $q );
			} else {
				$html_q = null === $html_q ? $q : max( $html_q, $q );
			}
		}

		if ( null === $markdown_q || $markdown_q <= 0.0 ) {
			return false;
		}

		$effective_html_q = $html_q ?? 0.0;
		return $markdown_q >= $effective_html_q;
	}

	/**
	 * Checks whether a request URI path is strictly excluded from Markdown negotiation.
	 *
	 * Excludes `/wp-admin`, `/wp-json`, `/chat/`, `/inquiry/thank-you/`, `/blog/`
	 * across all 9 languages, as well as `.txt` and `.xml` machine files.
	 *
	 * @param string $request_uri Raw request URI.
	 */
	public static function is_excluded_path( string $request_uri ): bool {
		$uri = trim( $request_uri );
		if ( '' === $uri ) {
			return false;
		}

		$path = $uri;
		$qpos = strpos( $path, '?' );
		if ( false !== $qpos ) {
			$path = substr( $path, 0, $qpos );
		}
		$hpos = strpos( $path, '#' );
		if ( false !== $hpos ) {
			$path = substr( $path, 0, $hpos );
		}

		if ( 1 === preg_match( '#^/(?:(?:zh|es|pt-br|de|fr|ar|id|vi)/)?(?:wp-admin|wp-json|chat)(?:/|$)#i', $path ) ) {
			return true;
		}

		if ( ! BlogState::has_published_posts() && 1 === preg_match( '#^/(?:(?:zh|es|pt-br|de|fr|ar|id|vi)/)?blog(?:/|$)#i', $path ) ) {
			return true;
		}

		if ( 1 === preg_match( '#/(?:inquiry/)?thank-you(?:/|$)#i', $path ) ) {
			return true;
		}

		$trimmed = rtrim( $path, '/' );
		if ( '' !== $trimmed && 1 === preg_match( '/\.(?:txt|xml)$/i', $trimmed ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Intercepts eligible public requests preferring `text/markdown` and renders the response.
	 */
	public function maybe_serve(): void {
		if ( ( \defined( 'WP_CLI' ) && WP_CLI ) || ( \defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Read-only exact HTTP method check.
		$method = isset( $_SERVER['REQUEST_METHOD'] ) && is_string( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( trim( $_SERVER['REQUEST_METHOD'] ) ) : 'GET';
		if ( 'GET' !== $method && 'HEAD' !== $method ) {
			return;
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Read-only Accept header content negotiation parser.
		$accept = isset( $_SERVER['HTTP_ACCEPT'] ) && is_string( $_SERVER['HTTP_ACCEPT'] ) ? $_SERVER['HTTP_ACCEPT'] : '';
		if ( ! self::wants_markdown( $accept ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Read-only path exclusion check.
		$raw_uri = isset( $_SERVER['REQUEST_URI'] ) && is_string( $_SERVER['REQUEST_URI'] ) ? $_SERVER['REQUEST_URI'] : '';
		if ( self::is_excluded_path( $raw_uri ) ) {
			return;
		}

		if (
			( \function_exists( 'is_admin' ) && \is_admin() )
			|| ( \function_exists( 'is_user_logged_in' ) && \is_user_logged_in() )
			|| ( \function_exists( 'is_404' ) && \is_404() )
			|| ( \function_exists( 'is_search' ) && \is_search() )
			|| ( \function_exists( 'wp_doing_ajax' ) && \wp_doing_ajax() )
			|| ( \function_exists( 'wp_doing_cron' ) && \wp_doing_cron() )
		) {
			return;
		}

		$rendered = $this->render_current_view();
		if ( null === $rendered ) {
			return;
		}

		$this->emit_response( $method, $rendered['markdown'], $rendered['canonical'] );
	}

	/**
	 * Converts an HTML fragment to clean Markdown using DOMDocument, stripping navigation,
	 * headers, footers, scripts, styles, SVGs, dialogs, forms, templates, and hidden nodes.
	 *
	 * @param string $html Rendered HTML markup.
	 * @return string Clean UTF-8 Markdown.
	 */
	public static function html_to_markdown( string $html ): string {
		if ( '' === trim( $html ) ) {
			return '';
		}

		$doc = new \DOMDocument();
		$doc->loadHTML(
			'<!DOCTYPE html><html><head><meta charset="utf-8"></head><body>' . $html . '</body></html>',
			LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING
		);

		$bodies = $doc->getElementsByTagName( 'body' );
		$root   = $bodies->length > 0 && null !== $bodies->item( 0 ) ? $bodies->item( 0 ) : $doc;

		return self::clean_markdown( self::dom_node_to_markdown( $root ) );
	}

	/**
	 * Formats a single GitHub-Flavored Markdown table row with escaped pipe characters.
	 *
	 * @param array<int, string> $cells Cell values.
	 */
	public static function row( array $cells ): string {
		$escaped = array_map(
			static fn( string $cell ): string => str_replace( '|', '\\|', trim( (string) preg_replace( '/\s+/u', ' ', $cell ) ) ),
			$cells
		);
		return '| ' . implode( ' | ', $escaped ) . ' |';
	}

	/**
	 * Renders the current WordPress view into Markdown + canonical URL, or null if unsupported.
	 *
	 * @return array{markdown: string, canonical: string}|null Rendered payload.
	 */
	private function render_current_view(): ?array {
		if ( \function_exists( 'is_singular' ) && \is_singular( 'product' ) ) {
			$post_id = \function_exists( 'get_queried_object_id' ) ? (int) \get_queried_object_id() : 0;
			if ( $post_id <= 0 && \function_exists( 'get_the_ID' ) ) {
				$post_id = (int) \get_the_ID();
			}
			if ( $post_id <= 0 ) {
				return null;
			}
			return $this->render_pattern( $post_id );
		}

		if ( \function_exists( 'is_tax' ) && \is_tax( 'product_cat' ) ) {
			$term = \function_exists( 'get_queried_object' ) ? \get_queried_object() : null;
			if ( $term instanceof \WP_Term ) {
				return $this->render_series_archive( $term );
			}
			return null;
		}

		if (
			( \function_exists( 'is_shop' ) && \is_shop() )
			|| ( \function_exists( 'is_post_type_archive' ) && \is_post_type_archive( 'product' ) )
		) {
			return $this->render_catalog_archive();
		}

		if ( \function_exists( 'is_singular' ) && \is_singular( 'post' ) ) {
			$post_id = \function_exists( 'get_queried_object_id' ) ? (int) \get_queried_object_id() : 0;
			if ( $post_id <= 0 && \function_exists( 'get_the_ID' ) ) {
				$post_id = (int) \get_the_ID();
			}
			return $post_id > 0 ? $this->render_blog_post( $post_id ) : null;
		}

		if ( \function_exists( 'is_category' ) && \is_category() ) {
			$term = \function_exists( 'get_queried_object' ) ? \get_queried_object() : null;
			return $term instanceof \WP_Term ? $this->render_blog_category( $term ) : null;
		}

		if ( \function_exists( 'is_home' ) && \is_home() && BlogState::has_published_posts() ) {
			return $this->render_blog_index();
		}

		if (
			( \function_exists( 'is_front_page' ) && \is_front_page() )
			|| ( \function_exists( 'is_page' ) && \is_page() )
		) {
			return $this->render_page();
		}

		return null;
	}

	/**
	 * Renders a single pattern page (`is_singular('product')`) as high-signal Markdown.
	 *
	 * @param int $post_id Pattern post ID.
	 * @return array{markdown: string, canonical: string}|null
	 */
	private function render_pattern( int $post_id ): ?array {
		$url = \function_exists( 'get_permalink' ) ? (string) \get_permalink( $post_id ) : '';
		if ( '' === $url ) {
			return null;
		}

		$lang      = Languages::current();
		$all_langs = Languages::all();
		$hreflang  = $all_langs[ $lang ]['hreflang'] ?? 'en';

		$raw_title = \function_exists( 'get_the_title' ) ? (string) \get_the_title( $post_id ) : '';
		$name      = LlmsTxt::sanitize_label( $raw_title );
		if ( '' === $name ) {
			$name = self::decode_text( $raw_title );
		}

		$desc = $this->read_meta( $post_id, '_seopress_titles_desc' );
		$desc = self::decode_text( $desc );

		$sku = $this->read_meta( $post_id, '_sku' );
		if ( '' === $sku && \function_exists( 'wc_get_product' ) ) {
			$wc_product = \wc_get_product( $post_id );
			if ( is_object( $wc_product ) && method_exists( $wc_product, 'get_sku' ) ) {
				$sku = trim( (string) $wc_product->get_sku() );
			}
		}

		$series = $this->pattern_series_name( $post_id );

		$material = 'en' === $lang ? self::MATERIAL_EN : Dictionary::text( 'material_wording', $lang );

		$raw_open_area = $this->read_meta( $post_id, 'open_area' );
		$open_area     = self::format_open_area( $raw_open_area, $lang );

		$visual_density  = self::localized_enum( 'visual_density', $this->read_meta( $post_id, 'visual_density' ), $lang );
		$repeat_behavior = self::localized_enum( 'repeat_behavior', $this->read_meta( $post_id, 'repeat_behavior' ), $lang );
		$best_fit        = self::localized_enum( 'best_fit', $this->read_meta( $post_id, 'best_fit' ), $lang );

		$lines   = array();
		$lines[] = '# ' . $name;
		$lines[] = '';
		if ( '' !== $desc ) {
			$lines[] = '> ' . $desc;
		}
		$lines[] = '> URL: ' . $url;
		$lines[] = '> Language: ' . $hreflang;
		if ( \function_exists( 'get_post_modified_time' ) ) {
			$modified = (string) \get_post_modified_time( 'c', true, $post_id );
			if ( '' !== $modified ) {
				$lines[] = '> Last modified: ' . $modified;
			}
		}
		$lines[] = '';
		$lines[] = '## Specifications';
		$lines[] = '';
		$lines[] = self::row( array( 'Specification', 'Value' ) );
		$lines[] = '| --- | --- |';
		$lines[] = self::row( array( 'Pattern Code', '' !== $sku ? $sku : '—' ) );
		$lines[] = self::row( array( 'Series', '' !== $series ? $series : '—' ) );
		$lines[] = self::row( array( 'en' === $lang ? 'Material' : Dictionary::text( 'spec_material', $lang ), $material ) );
		$lines[] = self::row( array( 'en' === $lang ? 'Open Area' : Dictionary::text( 'spec_open_area', $lang ), $open_area ) );
		$lines[] = self::row( array( 'en' === $lang ? 'Visual Density' : Dictionary::text( 'spec_visual_density', $lang ), '' !== $visual_density ? $visual_density : '—' ) );
		$lines[] = self::row( array( 'en' === $lang ? 'Repeat Behavior' : Dictionary::text( 'spec_repeat_behavior', $lang ), '' !== $repeat_behavior ? $repeat_behavior : '—' ) );
		$lines[] = self::row( array( 'en' === $lang ? 'Best Fit' : Dictionary::text( 'spec_best_fit', $lang ), '' !== $best_fit ? $best_fit : '—' ) );

		$spec_slug     = SpecCards::slug_from_url( $url );
		$spec_card_url = '' !== $spec_slug ? SpecCards::url_for_slug( $spec_slug ) : '';
		if ( '' !== $spec_card_url ) {
			$lines[] = self::row( array( 'Engineering Spec Card', $spec_card_url ) );
		}

		$lines[] = '';
		$lines[] = '## Optical & Structural Performance';
		$lines[] = '';
		$oa_num  = self::parse_open_area_numeric( $raw_open_area );
		if ( null !== $oa_num ) {
			$privacy  = (int) round( 100.0 - $oa_num );
			$daylight = (int) round( $oa_num );
			$rigidity = max( 35, min( 95, (int) round( 100.0 - ( $oa_num * 0.55 ) ) ) );
			$zone     = $oa_num < 25.0
				? 'Dense Privacy (0%–24%)'
				: ( $oa_num <= 55.0 ? 'Balanced Semi-Private (25%–55%)' : 'Open Ventilation (56%–100%)' );
			$lines[]  = self::row( array( 'Engineering Metric', 'Value' ) );
			$lines[]  = '| --- | --- |';
			$lines[]  = self::row( array( 'Open Area Zone', $zone ) );
			$lines[]  = self::row( array( 'Visual Privacy / Sightline Screening', $privacy . '%' ) );
			$lines[]  = self::row( array( 'Daylight & Airflow Pass-Through', $daylight . '%' ) );
			$lines[]  = self::row( array( 'Relative Panel Structural Rigidity Index', $rigidity . ' / 100' ) );
		} else {
			$lines[] = 'Open area for this pattern is **On request (Custom Scale)**: aperture percentage, visual privacy, daylight pass-through, and web stiffness are calculated directly from your project panel dimensions and sheet gauge during shop-drawing review.';
		}

		$lines[] = '';
		$lines[] = '## Stainless Steel Grade & Thickness Matrix (AISI 304 vs AISI 316)';
		$lines[] = '';
		$lines[] = self::row( array( 'Parameter', 'AISI 304 (Interior Architectural)', 'AISI 316 / 316L (Exterior & Coastal)' ) );
		$lines[] = '| --- | --- | --- |';
		$lines[] = self::row( array( 'Standard', 'ASTM A240 SS 304', 'ASTM A240 SS 316 / 316L (Molybdenum-alloyed)' ) );
		$lines[] = self::row( array( 'Target Environments', 'Hotel lobbies, fine dining partitions, corporate reception, dry interiors', 'Coastal facades, pool surrounds, balconies, marine & high-humidity zones' ) );
		$lines[] = self::row( array( 'Recommended Sheet Gauge', '1.5 mm – 2.0 mm (up to 3.0 mm for wide spans)', '2.5 mm – 3.0 mm+ (structural exterior & wind-load spans)' ) );
		$lines[] = self::row( array( 'Perimeter Frame', '40×40 mm full-seam TIG welded stainless tube, ground flush', '40×40 mm full-seam TIG welded SS 316 tube with sealed drainage' ) );
		$lines[] = self::row( array( 'Cutting & QC', 'CNC fiber laser kerf verified per approved shop drawing + 100% pre-ship photo QC', 'CNC fiber laser kerf verified per approved shop drawing + 100% pre-ship photo QC' ) );

		$lines[] = '';
		$lines[] = '## Vacuum PVD Architectural Finishes';
		$lines[] = '';
		$lines[] = '- **Brushed Champagne Gold (PVD)** — Satin hairline base with warm architectural champagne titanium nitride tone.';
		$lines[] = '- **Matte Black Titanium (PVD)** — Deep low-glare obsidian PVD coating for modern hospitality & corporate interiors.';
		$lines[] = '- **Brushed Antique Bronze (PVD)** — Rich brushed bronze tone suited to heritage, hotel, and dining spaces.';
		$lines[] = '- **PVD Rose Gold** — Warm metallic rose-gold finish over brushed stainless steel.';
		$lines[] = '- **Natural Hairline Brushed (SS 304 / 316)** — Raw directional #4 satin stainless finish with zero applied color coating.';
		$lines[] = '- **8K Mirror Stainless** — High-reflectivity architectural mirror polish for luxury feature partitions.';
		$lines[] = '- **Physical Swatches**: Paid 200 × 200 mm SS 304/316 finish swatches available for approval and credited toward the production order.';

		$lines[] = '';
		$lines[] = '## Concealed Architectural Mounting Nodes (CAD Details)';
		$lines[] = '';
		$lines[] = '1. **40×40 Full-Seam TIG Frame** — Mitered 40×40×1.5 mm stainless perimeter tube continuously TIG-welded and hand-blended flush before PVD coating, with concealed internal mounting tabs.';
		$lines[] = '2. **Floor-to-Ceiling Track** — Recessed stainless U-channel ceiling and floor tracks (50×30 mm) with acoustic EPDM isolation gaskets and leveling shim clearance for rigid full-height lobby dividers.';
		$lines[] = '3. **Concealed Wall Z-Clip** — Interlocking 2.0 mm stainless steel Z-clip cleats creating a ventilated 15–25 mm rear shadow gap with zero exposed front fasteners for feature wall cladding.';
		$lines[] = '4. **Pre-Cut Standoff** — CNC laser pre-cut Ø10–12 mm perimeter mounting holes engineered for stainless architectural standoffs (25–50 mm projection) with nylon isolation washers.';

		$summary = self::decode_text( $this->read_meta( $post_id, 'summary' ) );
		$effect  = self::decode_text( $this->read_meta( $post_id, 'notable_effect' ) );
		if ( '' === $summary && \function_exists( 'get_post' ) ) {
			$post = \get_post( $post_id );
			if ( $post instanceof \WP_Post && '' !== trim( (string) $post->post_excerpt ) ) {
				$summary = self::decode_text( (string) $post->post_excerpt );
			}
		}

		if ( '' !== $summary || '' !== $effect ) {
			$lines[] = '';
			$lines[] = '## Pattern Summary';
			if ( '' !== $summary ) {
				$lines[] = '';
				$lines[] = $summary;
			}
			if ( '' !== $effect && $effect !== $summary ) {
				$lines[] = '';
				$lines[] = $effect;
			}
		}

		$lines = array_merge( $lines, $this->factory_inquiry_footer( $lang ) );

		return array(
			'markdown'  => implode( "\n", $lines ) . "\n",
			'canonical' => $url,
		);
	}

	/**
	 * Renders a series archive (`is_tax('product_cat')`) as Markdown with a GFM pattern table.
	 *
	 * @param \WP_Term $term Queried pattern series term.
	 * @return array{markdown: string, canonical: string}|null
	 */
	private function render_series_archive( \WP_Term $term ): ?array {
		$link = \function_exists( 'get_term_link' ) ? \get_term_link( $term ) : '';
		if ( ! is_string( $link ) || '' === $link ) {
			return null;
		}

		$lang      = Languages::current();
		$all_langs = Languages::all();
		$hreflang  = $all_langs[ $lang ]['hreflang'] ?? 'en';
		$title     = self::decode_text( (string) $term->name );
		$desc      = self::decode_text( (string) $term->description );
		if ( '' === $desc && \function_exists( 'get_term_meta' ) ) {
			$seo_desc = \get_term_meta( (int) $term->term_id, '_seopress_titles_desc', true );
			if ( is_string( $seo_desc ) && '' !== trim( $seo_desc ) ) {
				$desc = self::decode_text( $seo_desc );
			}
		}

		$lines   = array();
		$lines[] = '# ' . $title;
		$lines[] = '';
		if ( '' !== $desc ) {
			$lines[] = '> ' . $desc;
		}
		$lines[] = '> URL: ' . $link;
		$lines[] = '> Language: ' . $hreflang;
		$lines   = array_merge( $lines, $this->queried_patterns_table( $lang, $title ) );
		$lines   = array_merge( $lines, $this->factory_inquiry_footer( $lang ) );

		return array(
			'markdown'  => implode( "\n", $lines ) . "\n",
			'canonical' => $link,
		);
	}

	/**
	 * Renders the full pattern library archive (`is_shop()` / `is_post_type_archive('product')`).
	 *
	 * @return array{markdown: string, canonical: string}
	 */
	private function render_catalog_archive(): array {
		$lang      = Languages::current();
		$all_langs = Languages::all();
		$hreflang  = $all_langs[ $lang ]['hreflang'] ?? 'en';
		$url       = Languages::home_url( '/patterns/', $lang );
		$title     = Dictionary::text( 'item_list_name', $lang );
		$desc      = Dictionary::text( 'seo_shop_desc', $lang );

		$lines   = array();
		$lines[] = '# ' . $title;
		$lines[] = '';
		if ( '' !== $desc ) {
			$lines[] = '> ' . $desc;
		}
		$lines[] = '> URL: ' . $url;
		$lines[] = '> Language: ' . $hreflang;
		$lines   = array_merge( $lines, $this->queried_patterns_table( $lang, '' ) );
		$lines   = array_merge( $lines, $this->factory_inquiry_footer( $lang ) );

		return array(
			'markdown'  => implode( "\n", $lines ) . "\n",
			'canonical' => $url,
		);
	}

	/**
	 * Renders the front page or a core commercial page (`is_front_page()` / `is_page()`).
	 *
	 * @return array{markdown: string, canonical: string}|null
	 */
	private function render_page(): ?array {
		$lang      = Languages::current();
		$all_langs = Languages::all();
		$hreflang  = $all_langs[ $lang ]['hreflang'] ?? 'en';
		$post_id   = \function_exists( 'get_queried_object_id' ) ? (int) \get_queried_object_id() : 0;
		if ( $post_id <= 0 && \function_exists( 'get_the_ID' ) ) {
			$post_id = (int) \get_the_ID();
		}

		$is_front = \function_exists( 'is_front_page' ) && \is_front_page();
		$post     = $post_id > 0 && \function_exists( 'get_post' ) ? \get_post( $post_id ) : null;
		if ( ! $post instanceof \WP_Post && ! $is_front ) {
			return null;
		}

		$url = $is_front
			? Languages::home_url( '/', $lang )
			: ( \function_exists( 'get_permalink' ) ? (string) \get_permalink( $post_id ) : '' );
		if ( '' === $url ) {
			return null;
		}

		$title = '';
		if ( $post instanceof \WP_Post ) {
			$title = self::decode_text( (string) $post->post_title );
		}
		if ( '' === $title && $is_front ) {
			$title = 'Metal Divider — ' . Dictionary::text( 'seo_home_title', $lang );
		}

		$desc = $post_id > 0 ? self::decode_text( $this->read_meta( $post_id, '_seopress_titles_desc' ) ) : '';
		if ( '' === $desc && $is_front ) {
			$desc = Dictionary::text( 'seo_home_desc', $lang );
		} elseif ( '' === $desc && '' !== trim( (string) $post->post_excerpt ) ) {
			$desc = self::decode_text( (string) $post->post_excerpt );
		}

		$body_md = $post instanceof \WP_Post ? self::html_to_markdown( (string) $post->post_content ) : '';

		$lines   = array();
		$lines[] = '# ' . $title;
		$lines[] = '';
		if ( '' !== $desc ) {
			$lines[] = '> ' . $desc;
		}
		$lines[] = '> URL: ' . $url;
		$lines[] = '> Language: ' . $hreflang;
		if ( $post_id > 0 && \function_exists( 'get_post_modified_time' ) ) {
			$modified = (string) \get_post_modified_time( 'c', true, $post_id );
			if ( '' !== $modified ) {
				$lines[] = '> Last modified: ' . $modified;
			}
		}

		if ( '' !== $body_md ) {
			$lines[] = '';
			$lines[] = $body_md;
		}

		$lines = array_merge( $lines, $this->factory_inquiry_footer( $lang ) );

		return array(
			'markdown'  => implode( "\n", $lines ) . "\n",
			'canonical' => $url,
		);
	}

	/**
	 * Renders a single engineering journal article (`is_singular('post')`) as clean Markdown.
	 *
	 * @param int $post_id Blog post ID.
	 * @return array{markdown: string, canonical: string}|null
	 */
	private function render_blog_post( int $post_id ): ?array {
		$post = \function_exists( 'get_post' ) ? \get_post( $post_id ) : null;
		if ( ! $post instanceof \WP_Post || 'publish' !== $post->post_status ) {
			return null;
		}

		$url = \function_exists( 'get_permalink' ) ? (string) \get_permalink( $post_id ) : '';
		if ( '' === $url ) {
			return null;
		}

		$lang      = Languages::current();
		$all_langs = Languages::all();
		$hreflang  = $all_langs[ $lang ]['hreflang'] ?? 'en';
		$title     = self::decode_text( (string) $post->post_title );
		$desc      = self::decode_text( $this->read_meta( $post_id, '_seopress_titles_desc' ) );
		if ( '' === $desc && '' !== trim( (string) $post->post_excerpt ) ) {
			$desc = self::decode_text( (string) $post->post_excerpt );
		}

		$raw_md  = trim( (string) $post->post_content_filtered );
		$body_md = '' !== $raw_md
			? BlogMarkdownCompiler::strip_leading_h1( $raw_md )
			: self::html_to_markdown( (string) $post->post_content );

		$lines   = array();
		$lines[] = '# ' . $title;
		$lines[] = '';
		if ( '' !== $desc ) {
			$lines[] = '> ' . $desc;
		}
		$lines[] = '> URL: ' . $url;
		$lines[] = '> Language: ' . $hreflang;
		if ( \function_exists( 'get_the_terms' ) ) {
			$cats = \get_the_terms( $post_id, 'category' );
			if ( is_array( $cats ) ) {
				foreach ( $cats as $cat ) {
					if ( 'uncategorized' !== strtolower( (string) $cat->slug ) ) {
						$lines[] = '> Category: ' . self::decode_text( (string) $cat->name );
						break;
					}
				}
			}
		}
		if ( \function_exists( 'get_post_modified_time' ) ) {
			$modified = (string) \get_post_modified_time( 'c', true, $post_id );
			if ( '' !== $modified ) {
				$lines[] = '> Last modified: ' . $modified;
			}
		}

		if ( '' !== $body_md ) {
			$lines[] = '';
			$lines[] = $body_md;
		}

		$lines = array_merge( $lines, $this->factory_inquiry_footer( $lang ) );

		return array(
			'markdown'  => implode( "\n", $lines ) . "\n",
			'canonical' => $url,
		);
	}

	/**
	 * Renders the engineering journal index (`is_home()` when published posts exist).
	 *
	 * @return array{markdown: string, canonical: string}
	 */
	private function render_blog_index(): array {
		$lang      = Languages::current();
		$all_langs = Languages::all();
		$hreflang  = $all_langs[ $lang ]['hreflang'] ?? 'en';
		$url       = Languages::home_url( '/blog/', $lang );

		$lines   = array();
		$lines[] = '# Technical Journal & Engineering Guides — Metal Divider';
		$lines[] = '';
		$lines[] = '> URL: ' . $url;
		$lines[] = '> Language: ' . $hreflang;
		$lines   = array_merge( $lines, $this->queried_blog_posts_list() );
		$lines   = array_merge( $lines, $this->factory_inquiry_footer( $lang ) );

		return array(
			'markdown'  => implode( "\n", $lines ) . "\n",
			'canonical' => $url,
		);
	}

	/**
	 * Renders a journal category archive (`is_category()`) as Markdown.
	 *
	 * @param \WP_Term $term Queried category term.
	 * @return array{markdown: string, canonical: string}|null
	 */
	private function render_blog_category( \WP_Term $term ): ?array {
		$link = \function_exists( 'get_term_link' ) ? \get_term_link( $term ) : '';
		if ( ! is_string( $link ) || '' === $link ) {
			return null;
		}

		$lang      = Languages::current();
		$all_langs = Languages::all();
		$hreflang  = $all_langs[ $lang ]['hreflang'] ?? 'en';
		$title     = self::decode_text( (string) $term->name );
		$desc      = self::decode_text( (string) $term->description );

		$lines   = array();
		$lines[] = '# ' . $title;
		$lines[] = '';
		if ( '' !== $desc ) {
			$lines[] = '> ' . $desc;
		}
		$lines[] = '> URL: ' . $link;
		$lines[] = '> Language: ' . $hreflang;
		$lines   = array_merge( $lines, $this->queried_blog_posts_list() );
		$lines   = array_merge( $lines, $this->factory_inquiry_footer( $lang ) );

		return array(
			'markdown'  => implode( "\n", $lines ) . "\n",
			'canonical' => $link,
		);
	}

	/**
	 * Formats the current main query's published blog posts as a Markdown list.
	 *
	 * @return list<string>
	 */
	private function queried_blog_posts_list(): array {
		$query = isset( $GLOBALS['wp_query'] ) && $GLOBALS['wp_query'] instanceof \WP_Query ? $GLOBALS['wp_query'] : null;
		$posts = null !== $query && is_array( $query->posts ) ? $query->posts : array();

		$items = array();
		foreach ( $posts as $item ) {
			$pid = is_object( $item ) ? (int) $item->ID : (int) $item;
			if ( $pid <= 0 ) {
				continue;
			}
			$purl = \function_exists( 'get_permalink' ) ? (string) \get_permalink( $pid ) : '';
			if ( '' === $purl ) {
				continue;
			}
			$ptitle  = self::decode_text( \function_exists( 'get_the_title' ) ? (string) \get_the_title( $pid ) : '' );
			$summary = self::decode_text( $this->read_meta( $pid, '_seopress_titles_desc' ) );
			$items[] = '' !== $summary
				? '- [' . $ptitle . '](' . $purl . '): ' . $summary
				: '- [' . $ptitle . '](' . $purl . ')';
		}

		if ( array() === $items ) {
			return array();
		}

		return array_merge(
			array(
				'',
				'## Articles',
				'',
			),
			$items
		);
	}

	/**
	 * Builds the GFM table of patterns displayed by the current main query.
	 *
	 * @param string $lang           Canonical language code.
	 * @param string $default_series Fallback series name (for series archives).
	 * @return list<string> Markdown lines.
	 */
	private function queried_patterns_table( string $lang, string $default_series ): array {
		$query = isset( $GLOBALS['wp_query'] ) && $GLOBALS['wp_query'] instanceof \WP_Query ? $GLOBALS['wp_query'] : null;
		$posts = null !== $query && is_array( $query->posts ) ? $query->posts : array();

		$rows = array();
		foreach ( $posts as $item ) {
			$pid = is_object( $item ) ? (int) $item->ID : (int) $item;
			if ( $pid <= 0 ) {
				continue;
			}
			$purl = \function_exists( 'get_permalink' ) ? (string) \get_permalink( $pid ) : '';
			if ( '' === $purl ) {
				continue;
			}
			$raw_name = \function_exists( 'get_the_title' ) ? (string) \get_the_title( $pid ) : '';
			$name     = LlmsTxt::sanitize_label( $raw_name );
			if ( '' === $name ) {
				$name = self::decode_text( $raw_name );
			}
			$sku       = $this->read_meta( $pid, '_sku' );
			$series    = '' !== $default_series ? $default_series : $this->pattern_series_name( $pid );
			$open_area = self::format_open_area( $this->read_meta( $pid, 'open_area' ), $lang );
			$density   = self::localized_enum( 'visual_density', $this->read_meta( $pid, 'visual_density' ), $lang );

			$rows[] = self::row(
				array(
					$name,
					'' !== $sku ? $sku : '—',
					'' !== $series ? $series : '—',
					$open_area,
					'' !== $density ? $density : '—',
					$purl,
				)
			);
		}

		if ( array() === $rows ) {
			return array();
		}

		return array_merge(
			array(
				'',
				'## Patterns',
				'',
				self::row( array( 'Pattern', 'Code', 'Series', 'Open Area', 'Visual Density', 'URL' ) ),
				'| --- | --- | --- | --- | --- | --- |',
			),
			$rows
		);
	}

	/**
	 * Direct Foshan factory identity and unique inquiry contact footer appended to Markdown views.
	 *
	 * @param string $lang Canonical language code.
	 * @return list<string> Markdown lines.
	 */
	private function factory_inquiry_footer( string $lang ): array {
		$inquiry_url = Languages::home_url( '/inquiry/', $lang );
		$quote_label = Dictionary::text( 'request_a_quote', $lang );

		return array(
			'',
			'## Direct Factory Fabrication & Inquiry',
			'',
			'- **Manufacturer**: Metal Divider · Foshan, Guangdong, China (direct 304 / 316 stainless steel architectural screen factory; in-house fiber laser cutting, 40×40 full-seam welded framing, PVD vacuum coating, export crating)',
			'- **Commercial Model**: Custom B2B fabrication; quote-only (no cart or retail list pricing); drawing review first response within 1 business day',
			'- **Inquiry Form**: [' . $quote_label . '](' . $inquiry_url . ')',
			'- **Email**: info@metal-divider.com',
			'- **WhatsApp / Phone**: +86 13068660419 (https://wa.me/8613068660419)',
		);
	}

	/**
	 * Marks the request uncacheable across WordPress/LiteSpeed/hCDN and emits headers + body.
	 *
	 * @param string $method        HTTP request method (`GET` or `HEAD`).
	 * @param string $markdown      Rendered Markdown body.
	 * @param string $canonical_url Canonical HTML URL for the `Link` header.
	 */
	private function emit_response( string $method, string $markdown, string $canonical_url ): void {
		if ( ! \defined( 'DONOTCACHEPAGE' ) ) {
			\define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WordPress page-cache convention.
		}

		if ( \function_exists( 'do_action' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WooCommerce.Commenting.CommentHooks.MissingHookComment -- LiteSpeed Cache public API.
			\do_action( 'litespeed_control_set_nocache', 'agent-markdown' );
		}

		if ( \function_exists( 'status_header' ) ) {
			\status_header( 200 );
		}

		$this->send_header( 'Content-Type: text/markdown; charset=utf-8' );
		$this->send_header( 'X-Robots-Tag: noindex, follow' );
		$this->send_header( 'Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0' );
		$this->send_header( 'X-LiteSpeed-Cache-Control: no-cache, no-store' );
		$this->send_header( 'Vary: Accept, Accept-Encoding' );
		if ( '' !== $canonical_url ) {
			$safe_url = \function_exists( 'esc_url_raw' ) ? \esc_url_raw( $canonical_url ) : $canonical_url;
			if ( '' !== $safe_url ) {
				$this->send_header( 'Link: <' . $safe_url . '>; rel="canonical"' );
			}
		}
		$this->send_header( 'X-Content-Type-Options: nosniff' );

		if ( 'HEAD' !== $method ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Plain-text Markdown document served with text/markdown and nosniff.
			echo $markdown;
		}

		$this->terminate();
	}

	// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHP DOM uses native camelCase properties.

	/**
	 * Recursively walks a DOM tree and converts visible semantic HTML into Markdown.
	 *
	 * @param \DOMNode $node Current DOM node.
	 */
	private static function dom_node_to_markdown( \DOMNode $node ): string {
		if ( $node instanceof \DOMText ) {
			return (string) preg_replace( '/\s+/u', ' ', $node->textContent );
		}

		if ( $node instanceof \DOMElement ) {
			$tag = strtolower( $node->tagName );
			if (
				$node->hasAttribute( 'hidden' )
				|| 'true' === strtolower( trim( $node->getAttribute( 'aria-hidden' ) ) )
				|| in_array(
					$tag,
					array( 'header', 'nav', 'footer', 'script', 'style', 'svg', 'noscript', 'dialog', 'form', 'template', 'button' ),
					true
				)
			) {
				return '';
			}

			if ( 'table' === $tag ) {
				return self::dom_table_to_markdown( $node );
			}

			if ( 'pre' === $tag ) {
				return "\n\n```\n" . rtrim( $node->textContent ) . "\n```\n\n";
			}
		}

		$body = '';
		foreach ( $node->childNodes as $child ) {
			$piece = self::dom_node_to_markdown( $child );
			if ( str_ends_with( $body, ')' ) && str_starts_with( $piece, '[' ) ) {
				$body .= ' ';
			}
			$body .= $piece;
		}

		$value = trim( $body );
		$tag   = strtolower( $node->nodeName );

		return match ( $tag ) {
			'h1', 'h2', 'h3', 'h4', 'h5', 'h6' => '' === $value ? '' : "\n\n" . str_repeat( '#', (int) substr( $tag, 1 ) ) . ' ' . $value . "\n\n",
			'a' => self::dom_link_to_markdown( $node, $value, $body ),
			'strong', 'b' => '' === $value ? '' : '**' . $value . '**',
			'em', 'i' => '' === $value ? '' : '*' . $value . '*',
			'code' => '' === $value ? '' : '`' . $value . '`',
			'dt' => '' === $value ? '' : "\n- **" . $value . '**: ',
			'dd' => '' === $value ? '' : $value . "\n",
			'li' => '' === $value ? '' : "\n- " . $value . "\n",
			'hr' => "\n\n---\n\n",
			'br' => "\n",
			'p', 'section', 'div', 'aside', 'article', 'main', 'details', 'summary' => '' === $value ? '' : "\n" . $value . "\n",
			default => $body,
		};
	}

	/**
	 * Formats an anchor DOMElement as a Markdown link when it carries a valid non-fragment href.
	 *
	 * @param \DOMNode $node  Anchor node.
	 * @param string   $value Trimmed anchor label.
	 * @param string   $body  Raw inner text fallback.
	 */
	private static function dom_link_to_markdown( \DOMNode $node, string $value, string $body ): string {
		if ( ! $node instanceof \DOMElement || '' === $value ) {
			return $body;
		}
		$raw_href = trim( $node->getAttribute( 'href' ) );
		if ( '' === $raw_href || str_starts_with( strtolower( $raw_href ), 'javascript:' ) ) {
			return $value;
		}
		$href = \function_exists( 'esc_url_raw' ) ? \esc_url_raw( $raw_href ) : $raw_href;
		return '' !== $href ? '[' . $value . '](' . $href . ')' : $value;
	}

	/**
	 * Converts an HTML `<table>` element into a GFM Markdown table.
	 *
	 * @param \DOMElement $table Table DOM element.
	 */
	private static function dom_table_to_markdown( \DOMElement $table ): string {
		$rows = array();
		foreach ( $table->getElementsByTagName( 'tr' ) as $tr ) {
			$cells = array();
			foreach ( $tr->childNodes as $cell ) {
				if ( in_array( strtolower( $cell->nodeName ), array( 'th', 'td' ), true ) ) {
					$cells[] = self::dom_node_to_markdown( $cell );
				}
			}
			if ( array() !== $cells ) {
				$rows[] = self::row( $cells );
				if ( 1 === count( $rows ) ) {
					$rows[] = self::row( array_fill( 0, count( $cells ), '---' ) );
				}
			}
		}
		return array() === $rows ? '' : "\n\n" . implode( "\n", $rows ) . "\n\n";
	}

	// phpcs:enable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase

	/**
	 * Strips residual shortcodes and normalizes blank lines in converted Markdown.
	 *
	 * @param string $text Raw converted Markdown.
	 */
	private static function clean_markdown( string $text ): string {
		if ( \function_exists( 'strip_shortcodes' ) ) {
			$text = \strip_shortcodes( $text );
		}
		$text = (string) preg_replace( '/\[\/?(?:md|lc)_[a-z0-9_]+[^\]]*\]/i', '', $text );
		$text = (string) preg_replace( '/[ \t]+\n/', "\n", $text );
		$text = (string) preg_replace( "/\n[ \t]*\n(?:[ \t]*\n)+/", "\n\n", $text );
		return trim( $text );
	}

	/**
	 * Reads a single string post meta value safely.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $key     Meta key.
	 */
	private function read_meta( int $post_id, string $key ): string {
		if ( ! \function_exists( 'get_post_meta' ) ) {
			return '';
		}
		$val = \get_post_meta( $post_id, $key, true );
		return is_string( $val ) ? trim( $val ) : ( is_numeric( $val ) ? trim( (string) $val ) : '' );
	}

	/**
	 * Reads a pattern's primary `product_cat` series display name.
	 *
	 * @param int $post_id Pattern post ID.
	 */
	private function pattern_series_name( int $post_id ): string {
		if ( \function_exists( 'wp_get_post_terms' ) ) {
			$terms = \wp_get_post_terms( $post_id, 'product_cat', array( 'fields' => 'names' ) );
			if ( is_array( $terms ) && isset( $terms[0] ) ) {
				return self::decode_text( (string) $terms[0] );
			}
		}
		if ( \function_exists( 'get_the_terms' ) ) {
			$terms = \get_the_terms( $post_id, 'product_cat' );
			if ( is_array( $terms ) && isset( $terms[0] ) ) {
				return self::decode_text( (string) $terms[0]->name );
			}
		}
		return '';
	}

	/**
	 * Parses numeric open-area percentage (`> 0` and `<= 100`), or null when custom/missing.
	 *
	 * @param string $raw Raw `open_area` meta value.
	 */
	private static function parse_open_area_numeric( string $raw ): ?float {
		$trimmed = rtrim( trim( $raw ), '%' );
		if ( '' !== $trimmed && is_numeric( $trimmed ) ) {
			$number = (float) $trimmed;
			if ( $number > 0.0 && $number <= 100.0 ) {
				return $number;
			}
		}
		return null;
	}

	/**
	 * Formats open area as `NN%` when numeric, or localized "On request" when missing.
	 *
	 * @param string $raw  Raw `open_area` meta value.
	 * @param string $lang Canonical language code.
	 */
	private static function format_open_area( string $raw, string $lang ): string {
		$number = self::parse_open_area_numeric( $raw );
		if ( null !== $number ) {
			$digits = floor( $number ) === $number ? 0 : 2;
			return number_format( $number, $digits ) . '%';
		}
		return 'en' === $lang ? 'On request' : Dictionary::text( 'on_request', $lang );
	}

	/**
	 * Translates a pattern enum field (`visual_density`, `repeat_behavior`, `best_fit`) via Dictionary.
	 *
	 * @param string $field Enum field prefix.
	 * @param string $value Stored raw enum key.
	 * @param string $lang  Canonical language code.
	 */
	private static function localized_enum( string $field, string $value, string $lang ): string {
		if ( '' === $value ) {
			return '';
		}
		$dict_key   = $field . '.' . $value;
		$translated = Dictionary::text( $dict_key, $lang );
		return $translated !== $dict_key ? $translated : $value;
	}

	/**
	 * Strips tags, decodes HTML entities, and collapses whitespace into clean single-line text.
	 *
	 * @param string $raw Raw HTML or entity-encoded string.
	 */
	private static function decode_text( string $raw ): string {
		if ( '' === trim( $raw ) ) {
			return '';
		}
		$cleaned = (string) preg_replace( '@<(script|style)[^>]*?>.*?</\1>@si', '', $raw );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- Pure unit-testable cleaner without WP dependency.
		$text = strip_tags( $cleaned );
		$text = (string) preg_replace( '/&amp;(#\d+|#x[0-9a-fA-F]+|[a-zA-Z0-9]+);/', '&$1;', $text );
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8' );
		return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
	}

	/**
	 * Emits a single HTTP header line (or delegates to the injected test double).
	 *
	 * @param string $line Raw HTTP header line.
	 */
	private function send_header( string $line ): void {
		if ( null !== $this->header_sender ) {
			( $this->header_sender )( $line );
			return;
		}
		if ( ! headers_sent() ) {
			header( $line );
		}
	}

	/**
	 * Terminates request execution after serving Markdown (or delegates to the injected test double).
	 */
	private function terminate(): void {
		if ( null !== $this->terminator ) {
			( $this->terminator )();
			return;
		}
		exit;
	}
}
