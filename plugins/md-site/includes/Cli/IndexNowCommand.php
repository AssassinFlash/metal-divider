<?php
/**
 * WP-CLI commands for IndexNow verification key inspection and proactive URL submission.
 *
 * @package MetalDivider\Site\Seo
 */

declare( strict_types = 1 );

namespace MetalDivider\Site\Cli;

use MetalDivider\Site\I18n\Languages;
use MetalDivider\Site\Seo\IndexNow;
use WP_CLI;

/**
 * Provides `wp md-site indexnow key` and `wp md-site indexnow submit` to manage the
 * IndexNow verification key file and proactively notify Bing / Yandex / IndexNow
 * partners of core pages, 9 language editions, 8 family pages, 9 pattern series,
 * and published pattern URLs.
 */
final class IndexNowCommand {

	/**
	 * The eight product family page slugs submitted across all nine languages.
	 *
	 * @var list<string>
	 */
	private const FAMILY_SLUGS = array(
		'stainless-steel-screens',
		'laser-cut-geometric-metal-screens',
		'glass-hybrid-screens',
		'outdoor-privacy-landscape-screens',
		'chinese-style-artistic-screens',
		'laser-cut-panels',
		'perforated-panels',
		'expanded-metal-panels',
	);

	/**
	 * Additional indexable core commercial and legal page slugs submitted when `--all` is passed.
	 * Strictly excludes `/blog/` and `/inquiry/thank-you/`.
	 *
	 * @var list<string>
	 */
	private const EXTRA_CORE_SLUGS = array(
		'pattern-category',
		'custom-metal-divider-screens',
		'project-gallery',
		'manufacturing-process',
		'faqs',
		'about-us',
		'inquiry',
		'privacy',
	);

	/**
	 * Displays (and ensures) the site's IndexNow key and its canonical `keyLocation` URL.
	 *
	 * ## EXAMPLES
	 *
	 *     wp md-site indexnow key
	 *
	 * @when after_wp_load
	 *
	 * @param array<int, string>   $args       Positional arguments.
	 * @param array<string, mixed> $assoc_args Options.
	 */
	public function key( array $args, array $assoc_args ): void {
		unset( $args, $assoc_args );

		$abspath = \defined( 'ABSPATH' ) ? (string) ABSPATH : '';
		$sync    = IndexNow::ensure_key_file( $abspath );
		if ( '' !== $sync['error'] ) {
			WP_CLI::warning( 'indexnow file sync: ' . $sync['error'] );
		}

		$home_url     = Languages::unfiltered_home_url( '/' );
		$key_location = IndexNow::key_location( $home_url, $sync['key'] );

		WP_CLI::log( 'key: ' . $sync['key'] );
		WP_CLI::log( 'keyLocation: ' . $key_location );
		if ( '' !== $sync['file_path'] ) {
			WP_CLI::log(
				sprintf(
					'file: %s (%s)',
					$sync['file_path'],
					$sync['file_written'] ? 'written' : 'present'
				)
			);
		}
		WP_CLI::success( 'IndexNow key ready.' );
	}

	/**
	 * Collects canonical URLs (home, 9 languages, 8 family pages × 9, /patterns/ × 9,
	 * 9 series × 9, and published patterns) and submits them in batches to IndexNow.
	 *
	 * ## OPTIONS
	 *
	 * [--batch-size=<int>]
	 * : Maximum URLs per IndexNow POST batch.
	 * ---
	 * default: 50
	 * ---
	 *
	 * [--limit-patterns=<int>]
	 * : Maximum number of published English pattern URLs to include in this submission.
	 *   Ignored when `--all` is passed.
	 * ---
	 * default: 60
	 * ---
	 *
	 * [--all]
	 * : Submit the entire canonical site across all 9 languages (all 18 indexable core pages,
	 *   all 9 pattern series, and all published patterns across all 9 language editions,
	 *   covering all 4 XML sub-sitemaps while excluding `/blog/` and `/inquiry/thank-you/`).
	 *
	 * [--dry-run]
	 * : Collect URLs and print batch plan without making HTTP POST requests.
	 *
	 * ## EXAMPLES
	 *
	 *     wp md-site indexnow submit --dry-run
	 *     wp md-site indexnow submit --batch-size=50 --limit-patterns=60
	 *     wp md-site indexnow submit --all --batch-size=100
	 *
	 * @when after_wp_load
	 *
	 * @param array<int, string>   $args       Positional arguments.
	 * @param array<string, mixed> $assoc_args Options.
	 */
	public function submit( array $args, array $assoc_args ): void {
		unset( $args );

		$batch_size     = isset( $assoc_args['batch-size'] ) && is_numeric( $assoc_args['batch-size'] ) ? max( 1, (int) $assoc_args['batch-size'] ) : 50;
		$limit_patterns = isset( $assoc_args['limit-patterns'] ) && is_numeric( $assoc_args['limit-patterns'] ) ? max( 0, (int) $assoc_args['limit-patterns'] ) : 60;
		$include_all    = isset( $assoc_args['all'] );
		$dry_run        = isset( $assoc_args['dry-run'] );

		$abspath = \defined( 'ABSPATH' ) ? (string) ABSPATH : '';
		$sync    = IndexNow::ensure_key_file( $abspath );
		if ( ! IndexNow::is_valid_key( $sync['key'] ) ) {
			WP_CLI::error( 'IndexNow key could not be resolved.' );
		}
		if ( '' !== $sync['error'] ) {
			WP_CLI::warning( 'indexnow file sync: ' . $sync['error'] );
		}

		$home_url     = Languages::unfiltered_home_url( '/' );
		$key_location = IndexNow::key_location( $home_url, $sync['key'] );
		$urls         = $this->collect_urls( $limit_patterns, $include_all );

		if ( array() === $urls ) {
			WP_CLI::error( 'No canonical URLs collected for IndexNow submission.' );
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Guarded fallback when wp_parse_url() is unavailable in tests.
		$parsed_host = \function_exists( 'wp_parse_url' ) ? \wp_parse_url( $home_url, PHP_URL_HOST ) : parse_url( $home_url, PHP_URL_HOST );
		$host        = is_string( $parsed_host ) && '' !== trim( $parsed_host ) ? strtolower( trim( $parsed_host ) ) : 'metal-divider.com';

		if ( $dry_run ) {
			$batches = array_chunk( $urls, $batch_size );
			WP_CLI::log( 'host: ' . $host );
			WP_CLI::log( 'keyLocation: ' . $key_location );
			WP_CLI::log( sprintf( 'urls: %d (batch size %d -> %d batch(es))', count( $urls ), $batch_size, count( $batches ) ) );
			foreach ( array_slice( $urls, 0, 10 ) as $sample ) {
				WP_CLI::log( '  sample: ' . $sample );
			}
			WP_CLI::success( sprintf( 'Dry run complete: %d URL(s) ready in %d batch(es).', count( $urls ), count( $batches ) ) );
			return;
		}

		$results = IndexNow::submit_urls( $urls, $host, $sync['key'], $batch_size );
		IndexNow::record_submission_log( $include_all ? 'cli:all' : 'cli:subset', count( $urls ), $results );
		$failed = 0;
		foreach ( $results as $row ) {
			$suffix = '' !== $row['error'] ? ' (' . $row['error'] . ')' : '';
			WP_CLI::log( sprintf( 'batch %d: %d URL(s) -> HTTP %d%s', $row['batch'], $row['count'], $row['status'], $suffix ) );
			if ( ! $row['ok'] ) {
				++$failed;
			}
		}

		if ( $failed > 0 ) {
			WP_CLI::error( sprintf( 'IndexNow submission completed with %d failed batch(es) out of %d.', $failed, count( $results ) ) );
		}

		WP_CLI::success( sprintf( 'Submitted %d URL(s) across %d batch(es) to IndexNow.', count( $urls ), count( $results ) ) );
	}

	/**
	 * Collects deduplicated canonical URLs across all 9 languages: home, 8 family pages
	 * (plus the 8 extra commercial/legal core pages when `$include_all` is true), `/patterns/`,
	 * 9 pattern series, and published patterns (either up to `$limit_patterns` English patterns
	 * or every published pattern across all 9 languages when `$include_all` is true).
	 *
	 * @param int  $limit_patterns Maximum published English pattern URLs to append (ignored when `$include_all` is true).
	 * @param bool $include_all    When true, collect every indexable canonical URL across all 9 languages.
	 * @return list<string> Deduplicated canonical URLs.
	 */
	public function collect_urls( int $limit_patterns = 60, bool $include_all = false ): array {
		$urls = array();

		// 1. Home & all 9 language roots.
		foreach ( Languages::ALL as $lang ) {
			$urls[] = Languages::home_url( '/', $lang );
		}

		// 2. Pattern library `/patterns/` across all 9 languages.
		foreach ( Languages::ALL as $lang ) {
			$urls[] = Languages::home_url( '/patterns/', $lang );
		}

		// 3. 8 product family pages (+ 8 extra core commercial/legal pages in `--all` mode) across all 9 languages.
		$page_slugs = $include_all
			? array_merge( self::FAMILY_SLUGS, self::EXTRA_CORE_SLUGS )
			: self::FAMILY_SLUGS;

		foreach ( $page_slugs as $slug ) {
			$source_page = \function_exists( 'get_page_by_path' ) ? \get_page_by_path( $slug ) : null;
			foreach ( Languages::ALL as $lang ) {
				$resolved = '';
				if ( $source_page instanceof \WP_Post && (int) $source_page->ID > 0 ) {
					$tr_id = Languages::SOURCE === $lang
						? (int) $source_page->ID
						: Languages::post_translation( (int) $source_page->ID, $lang );
					if ( $tr_id > 0 && \function_exists( 'get_permalink' ) ) {
						$link = Languages::with_language(
							$lang,
							static fn(): string => (string) \get_permalink( $tr_id )
						);
						if ( is_string( $link ) && '' !== $link ) {
							$resolved = $link;
						}
					}
				}
				$urls[] = '' !== $resolved ? $resolved : Languages::home_url( '/' . $slug . '/', $lang );
			}
		}

		// 4. 9 pattern series archives across all 9 languages.
		$source_terms = Languages::source_terms( 'product_cat' );
		foreach ( $source_terms as $term ) {
			$term_slug = strtolower( (string) $term->slug );
			if ( '' === $term_slug || 'uncategorized' === $term_slug ) {
				continue;
			}
			foreach ( Languages::ALL as $lang ) {
				$tr_term_id = Languages::SOURCE === $lang
					? (int) $term->term_id
					: Languages::term_translation( (int) $term->term_id, 'product_cat', $lang );
				if ( $tr_term_id <= 0 || ! \function_exists( 'get_term_link' ) ) {
					continue;
				}
				$link = Languages::with_language(
					$lang,
					static function () use ( $tr_term_id ): string {
						$res = \get_term_link( $tr_term_id, 'product_cat' );
						return is_string( $res ) ? $res : '';
					}
				);
				if ( is_string( $link ) && '' !== $link ) {
					$urls[] = $link;
				}
			}
		}

		// 5. Published pattern URLs (English subset by default, or all 9 languages when `--all` is set).
		if ( ( $include_all || $limit_patterns > 0 ) && \function_exists( 'get_posts' ) ) {
			$query_args = array(
				'post_type'        => 'product',
				'post_status'      => 'publish',
				'posts_per_page'   => $include_all ? -1 : $limit_patterns,
				'orderby'          => 'title',
				'order'            => 'ASC',
				'suppress_filters' => false,
			);
			if ( \function_exists( 'wc_get_product_visibility_term_ids' ) ) {
				$vis_ids = \wc_get_product_visibility_term_ids();
				if ( is_array( $vis_ids ) && isset( $vis_ids['exclude-from-catalog'] ) && (int) $vis_ids['exclude-from-catalog'] > 0 ) {
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Bounded CLI batch query.
					$query_args['tax_query'] = array(
						array(
							'taxonomy'         => 'product_visibility',
							'field'            => 'term_taxonomy_id',
							'terms'            => array( (int) $vis_ids['exclude-from-catalog'] ),
							'operator'         => 'NOT IN',
							'include_children' => false,
						),
					);
				}
			}

			$raw_posts = Languages::with_language(
				Languages::SOURCE,
				static fn(): array => (array) \get_posts( $query_args )
			);

			$added = 0;
			foreach ( $raw_posts as $post ) {
				if ( ! $include_all && $added >= $limit_patterns ) {
					break;
				}
				$pid = $post instanceof \WP_Post ? (int) $post->ID : ( is_numeric( $post ) ? (int) $post : 0 );
				if ( $pid <= 0 || ! Languages::is_post_in_language( $pid, 'product', Languages::SOURCE ) ) {
					continue;
				}
				$permalink = \function_exists( 'get_permalink' ) ? (string) \get_permalink( $pid ) : '';
				if ( '' !== $permalink ) {
					$urls[] = $permalink;
					++$added;
				}
				if ( $include_all ) {
					foreach ( Languages::TARGETS as $lang ) {
						$tr_id = Languages::post_translation( $pid, $lang );
						if ( $tr_id > 0 && \function_exists( 'get_permalink' ) ) {
							$tr_link = Languages::with_language(
								$lang,
								static fn(): string => (string) \get_permalink( $tr_id )
							);
							if ( is_string( $tr_link ) && '' !== $tr_link ) {
								$urls[] = $tr_link;
							}
						} elseif ( $post instanceof \WP_Post && '' !== trim( (string) $post->post_name ) ) {
							$urls[] = Languages::home_url( '/pattern/' . trim( (string) $post->post_name ) . '/', $lang );
						}
					}
				}
			}
		}

		// 6. Published engineering journal (`/blog/`, non-empty categories, and published posts × 9 languages).
		if ( \MetalDivider\Site\Seo\BlogState::has_published_posts() ) {
			foreach ( Languages::ALL as $lang ) {
				$urls[] = Languages::home_url( '/blog/', $lang );
			}

			$blog_categories = Languages::source_terms( 'category' );
			foreach ( $blog_categories as $cat_term ) {
				$cat_slug = strtolower( (string) $cat_term->slug );
				if ( '' === $cat_slug || 'uncategorized' === $cat_slug || (int) $cat_term->count <= 0 ) {
					continue;
				}
				foreach ( Languages::ALL as $lang ) {
					$tr_cat_id = Languages::SOURCE === $lang
						? (int) $cat_term->term_id
						: Languages::term_translation( (int) $cat_term->term_id, 'category', $lang );
					if ( $tr_cat_id > 0 && \function_exists( 'get_term_link' ) ) {
						$cat_link = Languages::with_language(
							$lang,
							static function () use ( $tr_cat_id ): string {
								$res = \get_term_link( $tr_cat_id, 'category' );
								return is_string( $res ) ? $res : '';
							}
						);
						if ( is_string( $cat_link ) && '' !== $cat_link ) {
							$urls[] = $cat_link;
							continue;
						}
					}
					$localized_cat_slug = Languages::SOURCE === $lang ? $cat_slug : $cat_slug . '-' . $lang;
					$urls[]             = Languages::home_url( '/category/' . $localized_cat_slug . '/', $lang );
				}
			}

			$blog_posts = Languages::source_posts( 'post' );
			foreach ( $blog_posts as $blog_post ) {
				$bpid  = (int) $blog_post->ID;
				$bslug = trim( (string) $blog_post->post_name );
				if ( $bpid <= 0 || '' === $bslug ) {
					continue;
				}
				foreach ( Languages::ALL as $lang ) {
					$tr_post_id = Languages::SOURCE === $lang
						? $bpid
						: Languages::post_translation( $bpid, $lang );
					if ( $tr_post_id > 0 && \function_exists( 'get_permalink' ) ) {
						$post_link = Languages::with_language(
							$lang,
							static fn(): string => (string) \get_permalink( $tr_post_id )
						);
						if ( is_string( $post_link ) && '' !== $post_link ) {
							$urls[] = $post_link;
							continue;
						}
					}
					$urls[] = Languages::home_url( '/blog/' . $bslug . '/', $lang );
				}
			}
		}

		// Deduplicate and reject excluded routes.
		$seen = array();
		$out  = array();
		foreach ( $urls as $raw ) {
			$url = trim( $raw );
			if ( '' === $url || isset( $seen[ $url ] ) ) {
				continue;
			}
			if ( 1 !== preg_match( '#^https?://[^/\s]+(?:/[^\s]*)?$#i', $url ) ) {
				continue;
			}
			if ( 1 === preg_match( '#/(?:inquiry/)?thank-you(?:/|$)#i', $url ) ) {
				continue;
			}
			if ( ! \MetalDivider\Site\Seo\BlogState::has_published_posts() && 1 === preg_match( '#/blog(?:/|$)#i', $url ) ) {
				continue;
			}
			$seen[ $url ] = true;
			$out[]        = $url;
		}

		return $out;
	}

	/**
	 * Displays the IndexNow key health and the recent submission ring buffer.
	 *
	 * ## EXAMPLES
	 *
	 *     wp md-site indexnow status
	 *
	 * @when after_wp_load
	 *
	 * @param array<int, string>   $args       Positional arguments.
	 * @param array<string, mixed> $assoc_args Options.
	 */
	public function status( array $args, array $assoc_args ): void {
		unset( $args, $assoc_args );

		$abspath = \defined( 'ABSPATH' ) ? (string) ABSPATH : '';
		$drift   = IndexNow::drift( $abspath );
		$log     = IndexNow::get_submission_log();

		WP_CLI::log( sprintf( 'key_configured: %s', '' !== IndexNow::get_key() ? 'yes' : 'no' ) );
		WP_CLI::log( sprintf( 'drift_issues: %d', count( $drift ) ) );
		foreach ( $drift as $d ) {
			WP_CLI::warning( $d );
		}
		WP_CLI::log( sprintf( 'logged_runs: %d', count( $log ) ) );
		foreach ( array_slice( $log, -10 ) as $entry ) {
			WP_CLI::log(
				sprintf(
					'  [%s] trigger=%s urls=%d batches=%d/%d ok',
					(string) ( $entry['ts'] ?? '' ),
					(string) ( $entry['trigger'] ?? '' ),
					(int) ( $entry['urls'] ?? 0 ),
					(int) ( $entry['ok_batches'] ?? 0 ),
					(int) ( $entry['batches'] ?? 0 )
				)
			);
		}
		WP_CLI::success( 'IndexNow status read.' );
	}
}
