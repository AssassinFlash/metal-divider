<?php
/**
 * Shared state helper for the static Posts page (`/blog/`) across all 9 languages.
 *
 * @package MetalDivider\Site\Seo
 */

declare( strict_types = 1 );

namespace MetalDivider\Site\Seo;

use MetalDivider\Site\I18n\Languages;

/**
 * Determines whether the site currently publishes any journal `post` entries and
 * resolves all WPML-translated `/blog/` page IDs.
 *
 * While published `post` count is zero, `/blog/` and its language variants carry
 * no editorial articles yet (`AGENTS.md` §2), so `PageNoindex`, `Hreflang`, and
 * `SitemapDedupe` keep them out of search indexes and `page-sitemap*.xml` without
 * mutating `_seopress_robots_index` postmeta — restoring full indexability the
 * moment the first article is published.
 */
final class BlogState {

	/**
	 * Optional test override so unit tests can simulate published/empty journal states
	 * without defining global `wp_count_posts` in WP_Mock across unrelated suites.
	 *
	 * @var bool|null
	 */
	private static ?bool $forced_for_tests = null;

	/**
	 * Forces `has_published_posts()` for unit tests (`null` restores normal runtime resolution).
	 *
	 * @param bool|null $value Forced state or null.
	 */
	public static function force_for_tests( ?bool $value ): void {
		self::$forced_for_tests = $value;
	}

	/**
	 * Whether at least one `post` entry has `post_status = 'publish'`.
	 */
	public static function has_published_posts(): bool {
		if ( null !== self::$forced_for_tests ) {
			return self::$forced_for_tests;
		}
		if ( ! \function_exists( 'wp_count_posts' ) ) {
			return false;
		}
		$counts = \wp_count_posts( 'post' );
		return isset( $counts->publish ) && (int) $counts->publish > 0;
	}

	/**
	 * Collects the English `page_for_posts` ID plus all WPML language translation IDs.
	 *
	 * @return list<int> Positive unique page IDs representing `/blog/` across languages.
	 */
	public static function blog_page_ids(): array {
		$ids = array();

		if ( \function_exists( 'get_option' ) ) {
			$page_for_posts = (int) \get_option( 'page_for_posts', 0 );
			if ( $page_for_posts > 0 ) {
				$ids[ $page_for_posts ] = $page_for_posts;
			}
		}

		if ( array() === $ids && \function_exists( 'get_page_by_path' ) ) {
			$blog_page = \get_page_by_path( 'blog' );
			if ( $blog_page instanceof \WP_Post && (int) $blog_page->ID > 0 ) {
				$ids[ (int) $blog_page->ID ] = (int) $blog_page->ID;
			}
		}

		if ( array() !== $ids && \function_exists( 'has_filter' ) && \has_filter( 'wpml_object_id' ) ) {
			$seed_ids = array_values( $ids );
			foreach ( $seed_ids as $seed_id ) {
				foreach ( Languages::ALL as $lang ) {
					$tr_id = Languages::post_translation( $seed_id, $lang );
					if ( $tr_id > 0 ) {
						$ids[ $tr_id ] = $tr_id;
					}
				}
			}
		}

		$sorted = array_values( $ids );
		sort( $sorted );
		return $sorted;
	}
}
