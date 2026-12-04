<?php
/**
 * The shop page is listed once, in the sitemap that owns it.
 *
 * @package MetalDivider\Site\Seo
 */

namespace MetalDivider\Site\Tests\Unit\Seo;

use MetalDivider\Site\Seo\SitemapDedupe;
use MetalDivider\Site\Tests\TestCase;
use WP_Mock;

/**
 * Guards the sitemap dedupe for the WooCommerce shop page.
 *
 * Measured on production 2026-10-29: `product-sitemap1.xml` listed 147 URLs for
 * 146 patterns — the extra one was `/shop/`, which `page-sitemap1.xml` also
 * lists. The two generators are the page list and the product post type's
 * archive link.
 *
 * The narrowness matters more than the exclusion: suppressing the archive link
 * for every post type would take `/blog/` out of its sitemap too, and nothing
 * would fail until someone noticed a missing page in Search Console.
 */
final class SitemapDedupeTest extends TestCase {

	/**
	 * Both archive links that name a page are removed.
	 *
	 * Two shapes exist today and both are pages, which is why one rule covers
	 * them: the archive of `product` is the WooCommerce shop page (ID 6,
	 * `woocommerce_shop_page_id` = 6) and the archive of `post` is the static
	 * Posts page (ID 1542, `page_for_posts` = 1542). Measured on production
	 * 2026-10-29, both URLs were listed by the page sitemap as well.
	 *
	 * The first version of this rule scoped to `product` alone and left the
	 * blog page duplicated — this test would have caught that.
	 */
	public function test_every_archive_link_that_names_a_page_is_dropped(): void {
		$rule = new SitemapDedupe();

		foreach ( array(
			'product' => '/shop/',
			'post'    => '/blog/',
		) as $type => $path ) {
			$this->assertSame(
				'',
				$rule->drop_archive_link( "<url>\n<loc>https://metal-divider.com" . $path . "</loc>\n</url>", $type ),
				'the ' . $type . ' archive is ' . $path . ', which the page generator already lists'
			);
		}
	}

	/**
	 * The rule never leaves a half-written `<url>` block behind.
	 *
	 * It returns the empty string rather than a stripped-out block, because
	 * SEOPress concatenates whatever it gets into the `<urlset>`. Returning
	 * markup with the `<loc>` removed would produce invalid XML that a crawler
	 * rejects for the whole file, not just that entry.
	 */
	public function test_the_removed_entry_is_an_empty_string_not_a_broken_block(): void {
		$rule   = new SitemapDedupe();
		$result = $rule->drop_archive_link( "<url>\n<loc>https://metal-divider.com/blog/</loc>\n</url>", 'post' );

		$this->assertSame( '', $result, 'the whole block must go; a partial block breaks the XML document' );
		$this->assertStringNotContainsString( '<url>', $result );
		$this->assertStringNotContainsString( '<loc>', $result );
	}

	/**
	 * The rule is hooking the archive-link filter, not the per-entry one.
	 *
	 * `seopress_sitemaps_url` fires for every `<url>` in every sitemap,
	 * including the page sitemap's own `/shop/` entry and every `/pattern/…`
	 * entry. Filtering that one would remove the URL from both sitemaps, which
	 * is the opposite of the fix.
	 */
	public function test_the_rule_is_registered_on_the_archive_link_filter(): void {
		$source = (string) file_get_contents(
			(string) ( new \ReflectionClass( SitemapDedupe::class ) )->getFileName()
		);
		$source = (string) preg_replace( '/\/\*.*?\*\//s', '', $source );

		$this->assertStringContainsString(
			'seopress_sitemaps_no_archive_link',
			$source,
			'the archive-link hook is the one that scopes to the product sitemap'
		);
		$this->assertStringNotContainsString(
			"'seopress_sitemaps_url'",
			$source,
			'the per-entry hook fires in every sitemap, including the page one that must keep /shop/'
		);
	}

	/**
	 * An empty post type's sitemap is removed from the index, and a non-empty
	 * one is kept.
	 *
	 * Without this the archive-link drop above leaves `post-sitemap1.xml` with
	 * zero entries while `sitemaps.xml` still points at it: one duplicate URL
	 * becomes one dead entry.
	 */
	public function test_an_empty_post_type_leaves_the_index(): void {
		$index = '<sitemapindex>'
			. '<sitemap><loc>https://site.test/post-sitemap1.xml</loc></sitemap>'
			. '<sitemap><loc>https://site.test/page-sitemap1.xml</loc></sitemap>'
			. '<sitemap><loc>https://site.test/product-sitemap1.xml</loc></sitemap>'
			. '</sitemapindex>';

		WP_Mock::userFunction( 'post_type_exists' )->andReturn( true );
		WP_Mock::userFunction( 'wp_count_posts' )->andReturnUsing(
			static function ( string $type ) {
				$counts          = new \stdClass();
				$counts->publish = 'post' === $type ? '0' : '146';
				return $counts;
			}
		);
		$this->mockTaxonomies(
			array(
				'category'    => 0,
				'product_cat' => 146,
				'post_tag'    => 0,
			)
		);

		$out = ( new SitemapDedupe() )->drop_empty_type_entries( $index );

		$this->assertStringNotContainsString( 'post-sitemap1.xml', $out, 'a type with no published posts must not be indexed' );
		$this->assertStringContainsString( 'page-sitemap1.xml', $out, 'a type with published entries keeps its sitemap' );
		$this->assertStringContainsString( 'product-sitemap1.xml', $out );
		$this->assertStringContainsString( '</sitemapindex>', $out, 'the document stays well-formed' );
	}

	/**
	 * The entry returns as soon as the type has a published post.
	 *
	 * This is the difference between "the blog is empty today" and "the blog is
	 * excluded forever": `GOAL.md:104` records that the blog has no content
	 * source yet, so the rule must react to state, not to a hard-coded list.
	 */
	public function test_a_populated_post_type_comes_back(): void {
		$index = '<sitemapindex><sitemap><loc>https://site.test/post-sitemap1.xml</loc></sitemap></sitemapindex>';

		WP_Mock::userFunction( 'post_type_exists' )->andReturn( true );
		WP_Mock::userFunction( 'wp_count_posts' )->andReturnUsing(
			static function () {
				$counts          = new \stdClass();
				$counts->publish = '3';
				return $counts;
			}
		);
		$this->mockTaxonomies(
			array(
				'category'    => 3,
				'product_cat' => 146,
				'post_tag'    => 0,
			)
		);

		$out = ( new SitemapDedupe() )->drop_empty_type_entries( $index );

		$this->assertStringContainsString( 'post-sitemap1.xml', $out );
	}

	/**
	 * Stubs the taxonomy lookups the index filter makes.
	 *
	 * @param array<string, int> $posts_per_term Sum of term counts, per taxonomy.
	 */
	private function mockTaxonomies( array $posts_per_term ): void {
		WP_Mock::userFunction( 'taxonomy_exists' )->andReturn( true );
		WP_Mock::userFunction( 'get_terms' )->andReturnUsing(
			static function ( array $args ) use ( $posts_per_term ) {
				$count = $posts_per_term[ (string) ( $args['taxonomy'] ?? '' ) ] ?? 0;
				if ( 0 === $count ) {
					return array();
				}
				$term        = new \stdClass();
				$term->count = $count;
				return array( $term );
			}
		);
	}

	/**
	 * A taxonomy with no posts in any term also leaves the index.
	 *
	 * The first version of the filter walked post types only, and
	 * `category-sitemap1.xml` answered with zero `<loc>` while staying in the
	 * index — the only category is `Uncategorized` with a count of 0 (measured
	 * on production 2026-10-29). A post type is not the only container a
	 * sitemap is built from.
	 */
	public function test_an_empty_taxonomy_leaves_the_index(): void {
		$index = '<sitemapindex>'
			. '<sitemap><loc>https://site.test/category-sitemap1.xml</loc></sitemap>'
			. '<sitemap><loc>https://site.test/product_cat-sitemap1.xml</loc></sitemap>'
			. '</sitemapindex>';

		WP_Mock::userFunction( 'post_type_exists' )->andReturn( true );
		WP_Mock::userFunction( 'wp_count_posts' )->andReturnUsing(
			static function () {
				$counts          = new \stdClass();
				$counts->publish = '5';
				return $counts;
			}
		);
		$this->mockTaxonomies(
			array(
				'category'    => 0,
				'product_cat' => 9,
				'post_tag'    => 0,
			)
		);

		$out = ( new SitemapDedupe() )->drop_empty_type_entries( $index );

		$this->assertStringNotContainsString( 'category-sitemap1.xml', $out, 'a taxonomy with zero posts anywhere is not worth indexing' );
		$this->assertStringContainsString( 'product_cat-sitemap1.xml', $out, 'a taxonomy with posts keeps its sitemap' );
	}

	/**
	 * WooCommerce's menu_order join is removed from the taxonomy sitemap query.
	 *
	 * SEOPress 10.4's term sitemap query carries a '_seopress_robots_index'
	 * meta_query. WooCommerce filters the same query for 'product_cat' and
	 * sets 'menu_order', whose INNER JOIN on 'wp_termmeta' dropped every series
	 * that has a thumbnail but no order meta. Measured on production
	 * 2026-11-10: 'product_cat-sitemap1.xml' was empty, and answering the
	 * filter with 'menu_order => false' and 'orderby => name' restored all
	 * nine series URLs (1,145 bytes) without touching the query's own filters.
	 */
	public function test_the_taxonomy_sitemap_query_drops_the_menu_order_join(): void {
		$query = array(
			'taxonomy'   => 'product_cat',
			'hide_empty' => true,
			'menu_order' => true,
			'orderby'    => 'term_order',
		);

		$out = ( new SitemapDedupe() )->disable_term_menu_order( $query );

		$this->assertFalse( $out['menu_order'], 'the join that requires order meta must be off' );
		$this->assertSame( 'name', $out['orderby'], 'the series sitemap is alphabetical, not menu-ordered' );
		$this->assertSame( 'product_cat', $out['taxonomy'], 'the query keeps its own taxonomy' );
		$this->assertTrue( $out['hide_empty'], 'the query keeps its own filters' );
	}

	/**
	 * Both SEOPress term-sitemap query filters are attached by register().
	 *
	 * The single-term template and the index build from the same query, so the
	 * rule has to cover both; attaching only one leaves the other file empty.
	 */
	public function test_the_term_sitemap_query_filters_are_registered(): void {
		$rule = new SitemapDedupe();

		WP_Mock::expectFilterAdded( 'seopress_sitemaps_no_archive_link', array( $rule, 'drop_archive_link' ), 10, 2 );
		WP_Mock::expectFilterAdded( 'seopress_sitemaps_xml_index', array( $rule, 'drop_empty_type_entries' ) );
		WP_Mock::expectFilterAdded( 'seopress_sitemaps_single_term_query', array( $rule, 'disable_term_menu_order' ) );
		WP_Mock::expectFilterAdded( 'seopress_sitemaps_index_tax_query', array( $rule, 'disable_term_menu_order' ) );
		WP_Mock::expectFilterAdded( 'seopress_sitemaps_single_query', array( $rule, 'include_all_languages_in_posts_query' ), 20, 2 );

		$rule->register();

		// WP_Mock's expected filters are verified in tearDown; this keeps the
		// five expectations counted as the assertions they are.
		$this->addToAssertionCount( 5 );
	}

	/**
	 * Single post sitemap queries suppress WPML language filtering so all languages are indexed.
	 */
	public function test_single_post_sitemap_query_suppresses_filters(): void {
		$query = array(
			'post_type' => 'product',
			'limit'     => 100,
		);

		$out = ( new SitemapDedupe() )->include_all_languages_in_posts_query( $query, 'product' );

		$this->assertTrue( $out['suppress_filters'], 'WPML language query filters must be suppressed' );
		$this->assertSame( 'product', $out['post_type'] );
	}

	/**
	 * Page sitemap excludes all translated `/blog/` page IDs when zero posts are
	 * published, and includes them again once a post is published.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_page_sitemap_excludes_blog_pages_until_posts_exist(): void {
		$published = 0;
		WP_Mock::userFunction( 'wp_count_posts' )->andReturnUsing(
			static function () use ( &$published ): object {
				return (object) array( 'publish' => $published );
			}
		);
		WP_Mock::userFunction( 'get_option' )->with( 'page_for_posts', 0 )->andReturn( 1542 );
		WP_Mock::userFunction( 'has_filter' )->with( 'wpml_object_id' )->andReturn( false );

		$rule = new SitemapDedupe();
		$out  = $rule->include_all_languages_in_posts_query( array( 'post_type' => 'page' ), 'page' );
		$this->assertContains( 1542, $out['post__not_in'] );

		$published = 1;
		$restored  = $rule->include_all_languages_in_posts_query( array( 'post_type' => 'page' ), 'page' );
		$this->assertArrayNotHasKey( 'post__not_in', $restored );
	}
}
