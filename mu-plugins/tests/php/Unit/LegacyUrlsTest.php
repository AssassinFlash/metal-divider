<?php
/**
 * Tests for the legacy-URL alias.
 *
 * @package Md\Mu
 */

declare( strict_types = 1 );

namespace Md\Mu\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * The old Shopify addresses and their one destination each: `/shop/` to
 * `/patterns/`, `/collections/<series>` to `/pattern-category/<series>`, with
 * the pager and the query string carried along, and the two Shopify handles
 * that have no series here landing on the catalogue (owner ruling 2026-10-30,
 * GOAL.md: Shopify semantics are not the site's).
 *
 * @covers ::md_legacy_urls_is_under
 * @covers ::md_legacy_urls_rest
 * @covers ::md_legacy_urls_lowercase_target
 * @covers ::md_legacy_urls_target
 * @covers ::md_legacy_urls_localize_series_target
 * @covers ::md_legacy_urls_url
 * @covers ::md_legacy_urls_series_exists
 * @covers ::md_legacy_urls_resolve_product_slug
 * @covers ::md_legacy_urls_is_prior_owner_gone
 * @covers ::md_legacy_urls_redirect
 */
final class LegacyUrlsTest extends TestCase {

	/**
	 * The series the tests treat as live: one per shape the mapping has to
	 * tell apart from a deleted collection.
	 *
	 * @var array<int, string>
	 */
	private const SERIES = array( 'pattern-organic', 'pattern-abstract', 'pattern-gradient' );

	/**
	 * Resets the request globals the alias reads.
	 */
	protected function setUp(): void {
		parent::setUp();
		$GLOBALS['md_mu_test_series']   = self::SERIES;
		$GLOBALS['md_mu_test_products'] = array();
		$GLOBALS['md_mu_test_is_admin'] = false;
		unset( $GLOBALS['md_mu_test_doing_ajax'], $GLOBALS['md_mu_test_redirect'] );
	}

	/**
	 * Resets the request globals the alias reads.
	 */
	protected function tearDown(): void {
		unset(
			$GLOBALS['md_mu_test_series'],
			$GLOBALS['md_mu_test_products'],
			$GLOBALS['md_mu_test_is_admin'],
			$GLOBALS['md_mu_test_doing_ajax'],
			$GLOBALS['md_mu_test_redirect']
		);
		parent::tearDown();
	}

	/**
	 * The catalogue moves even though only its base word changed.
	 *
	 * @dataProvider catalogue_paths
	 *
	 * @param string $path     The legacy request path.
	 * @param string $expected The destination.
	 */
	public function test_the_catalogue_paths_keep_everything_after_the_base( string $path, string $expected ): void {
		self::assertSame( $expected, md_legacy_urls_target( $path, static fn ( string $slug ): bool => in_array( $slug, self::SERIES, true ) ) );
	}

	/**
	 * `/shop/` in every shape a visitor or a crawler arrives with: bare, with
	 * the trailing slash, with the pager, and without any slash at all.
	 *
	 * @return array<string, array{0: string, 1: string}> The shapes and destinations.
	 */
	public static function catalogue_paths(): array {
		return array(
			'bare'                 => array( '/shop/', '/patterns/' ),
			'no slash'             => array( '/shop', '/patterns/' ),
			'page two'             => array( '/shop/page/2/', '/patterns/page/2/' ),
			'page two no slash'    => array( '/shop/page/2', '/patterns/page/2/' ),
			'page five no slash'   => array( '/shop/page/5', '/patterns/page/5/' ),
			'page ten'             => array( '/shop/page/10/', '/patterns/page/10/' ),
			'deep fragment'        => array( '/shop/anything/else', '/patterns/anything/else/' ),
			'de bare'              => array( '/de/shop/', '/de/patterns/' ),
			'de page two no slash' => array( '/de/shop/page/2', '/de/patterns/page/2/' ),
			'zh bare'              => array( '/zh/shop/', '/zh/patterns/' ),
			'zh no slash'          => array( '/zh/shop', '/zh/patterns/' ),
			'pt-br bare'           => array( '/pt-br/shop/', '/pt-br/patterns/' ),
			'fr no slash'          => array( '/fr/shop', '/fr/patterns/' ),
			'es page two'          => array( '/es/shop/page/2/', '/es/patterns/page/2/' ),
			'es page two no slash' => array( '/es/shop/page/2', '/es/patterns/page/2/' ),
			'ar deep'              => array( '/ar/shop/anything/else', '/ar/patterns/anything/else/' ),
		);
	}

	/**
	 * A live series keeps its slug; only the base word moves.
	 *
	 * @dataProvider series_paths
	 *
	 * @param string $path     The legacy series path.
	 * @param string $expected The destination.
	 */
	public function test_a_live_series_keeps_its_slug( string $path, string $expected ): void {
		self::assertSame( $expected, md_legacy_urls_target( $path, static fn ( string $slug ): bool => in_array( $slug, self::SERIES, true ) ) );
	}

	/**
	 * The series shapes: with and without the trailing slash, and with the
	 * pager the archives carry.
	 *
	 * @return array<string, array{0: string, 1: string}> The shapes and destinations.
	 */
	public static function series_paths(): array {
		return array(
			'trailing slash'  => array( '/collections/pattern-organic/', '/pattern-category/pattern-organic/' ),
			'no slash'        => array( '/collections/pattern-organic', '/pattern-category/pattern-organic/' ),
			'pager'           => array( '/collections/pattern-abstract/page/3/', '/pattern-category/pattern-abstract/page/3/' ),
			'pager no slash'  => array( '/collections/pattern-abstract/page/3', '/pattern-category/pattern-abstract/page/3/' ),
			'gradient'        => array( '/collections/pattern-gradient/', '/pattern-category/pattern-gradient/' ),
			'de series'       => array( '/de/collections/pattern-organic/', '/de/pattern-category/pattern-organic/' ),
			'zh series'       => array( '/zh/collections/pattern-organic', '/zh/pattern-category/pattern-organic/' ),
			'zh series slash' => array( '/zh/collections/pattern-organic/', '/zh/pattern-category/pattern-organic/' ),
			'pt-br series'    => array( '/pt-br/collections/pattern-abstract/page/3/', '/pt-br/pattern-category/pattern-abstract/page/3/' ),
			'pt-br no slash'  => array( '/pt-br/collections/pattern-abstract/page/3', '/pt-br/pattern-category/pattern-abstract/page/3/' ),
		);
	}

	/**
	 * An old product address moves to the pattern page, not to a catalogue
	 * child path.
	 *
	 * `/shop/<slug>` was a product on the old storefront, and the site's PDP
	 * base is `/pattern/` (owner ruling 2026-10-24). Mapping it to
	 * `/patterns/<slug>/` — the catalogue's word with a product slug under it —
	 * sent a visitor to a 404: no such route exists. The pager and any deeper
	 * path are not products and keep the catalogue mapping.
	 */
	public function test_an_old_product_path_moves_to_the_pattern_page(): void {
		$live = static fn ( string $slug ): bool => in_array( $slug, self::SERIES, true );

		self::assertSame( '/pattern/agave/', md_legacy_urls_target( '/shop/agave/', $live ) );
		self::assertSame( '/pattern/agave/', md_legacy_urls_target( '/shop/agave', $live ) );
		self::assertSame( '/pattern/agave/', md_legacy_urls_target( '/products/agave/', $live ) );
		self::assertSame( '/pattern/agave/', md_legacy_urls_target( '/products/agave', $live ) );
		self::assertSame( '/de/pattern/agave/', md_legacy_urls_target( '/de/products/agave', $live ) );
		self::assertSame( '/patterns/', md_legacy_urls_target( '/products/', $live ) );
		self::assertSame( '/patterns/', md_legacy_urls_target( '/products', $live ) );
		self::assertSame( '/patterns/page/2/', md_legacy_urls_target( '/shop/page/2/', $live ), 'the pager is not a product' );
		self::assertSame( '/patterns/page/2/', md_legacy_urls_target( '/shop/page/2', $live ), 'the pager without a trailing slash still lands in one hop' );
		self::assertSame( '/patterns/page/2/?sort_by=name', md_legacy_urls_url( '/shop/page/2?sort_by=name', $live ), 'the pager query string travels with the trailing slash' );
		self::assertSame( '/patterns/anything/else/', md_legacy_urls_target( '/shop/anything/else', $live ), 'a deeper path is not a product either' );
		self::assertSame(
			'/pattern/agave/?pattern_search=lattice',
			md_legacy_urls_url( '/shop/agave/?pattern_search=lattice', $live ),
			'the query string travels to the pattern page too'
		);
	}

	/**
	 * An old storefront handle lands on the real product slug in one hop.
	 *
	 * The product slugs this site publishes carry the presentation suffix
	 * ('-architectural-metal-screen-pattern'), so '/shop/agave/' used to stop
	 * at '/pattern/agave/' and let WordPress's canonical redirect spend a
	 * second 301. When the short slug has no product but its suffixed form
	 * does, the alias answers with the suffixed URL directly.
	 */
	public function test_an_old_product_path_resolves_the_suffixed_slug_in_one_hop(): void {
		$GLOBALS['md_mu_test_products'] = array(
			array(
				'ID'          => 101,
				'post_title'  => 'Agave | Architectural Metal Screen Pattern',
				'post_name'   => 'agave-architectural-metal-screen-pattern',
				'post_status' => 'publish',
				'post_type'   => 'product',
			),
		);

		self::assertSame(
			'/pattern/agave-architectural-metal-screen-pattern/',
			md_legacy_urls_target( '/shop/agave/' ),
			'the product lookup resolves the suffixed permalink without an intermediate 301'
		);
		self::assertSame(
			'/pattern/agave-architectural-metal-screen-pattern/?pattern_search=lattice',
			md_legacy_urls_url( '/shop/agave/?pattern_search=lattice' ),
			'the query string still travels on the one-hop destination'
		);
	}

	/**
	 * A product whose slug really is the short path keeps it.
	 *
	 * The suffix fallback must only fire when the plain slug has no product;
	 * otherwise a product published at '/pattern/agave/' would be moved to a
	 * suffixed URL that does not exist.
	 */
	public function test_a_product_that_already_uses_the_short_slug_keeps_it(): void {
		$GLOBALS['md_mu_test_products'] = array(
			array(
				'ID'          => 102,
				'post_title'  => 'Agave',
				'post_name'   => 'agave',
				'post_status' => 'publish',
				'post_type'   => 'product',
			),
		);

		self::assertSame( '/pattern/agave/', md_legacy_urls_target( '/shop/agave/' ) );
	}

	/**
	 * The product lookup is injectable, so a caller can resolve a slug without
	 * touching the database — and the alias stays correct with no product at
	 * all, which is the unit suite's default.
	 */
	public function test_the_product_lookup_can_be_injected(): void {
		$product = static fn ( string $slug ): string => $slug . '-architectural-metal-screen-pattern';

		self::assertSame(
			'/pattern/agave-architectural-metal-screen-pattern/',
			md_legacy_urls_target( '/shop/agave/', null, $product ),
			'the injected lookup answers the destination'
		);
		self::assertSame(
			'/pattern/agave/',
			md_legacy_urls_target( '/shop/agave/' ),
			'without a product row the alias still makes its first hop'
		);
	}

	/**
	 * The addresses that changed name rather than base land on the pages the
	 * site publishes today.
	 *
	 * `pattern-arabic` is the old site's name for the series published here as
	 * `pattern-moroccan-arabic`, in both shapes it ever had; the two family
	 * pages were linked under longer names.
	 */
	public function test_the_renamed_addresses_land_on_their_current_pages(): void {
		$live = static fn (): bool => true;

		self::assertSame( '/pattern-category/pattern-moroccan-arabic/', md_legacy_urls_target( '/collections/pattern-arabic/', $live ) );
		self::assertSame( '/pattern-category/pattern-moroccan-arabic/', md_legacy_urls_target( '/collections/pattern-arabic', $live ) );
		self::assertSame( '/pattern-category/pattern-moroccan-arabic/', md_legacy_urls_target( '/pattern-category/pattern-arabic/', $live ) );
		self::assertSame( '/pattern-category/pattern-moroccan-arabic/', md_legacy_urls_target( '/pattern-category/pattern-arabic', $live ) );
		self::assertSame( '/perforated-panels/', md_legacy_urls_target( '/perforated-metal-panels', $live ) );
		self::assertSame( '/perforated-panels/', md_legacy_urls_target( '/perforated-metal-panels/', $live ) );
		self::assertSame( '/outdoor-privacy-landscape-screens/', md_legacy_urls_target( '/outdoor-privacy-screens/', $live ) );
		self::assertSame( '/', md_legacy_urls_target( '/pages', $live ) );
		self::assertSame( '/', md_legacy_urls_target( '/pages/', $live ) );
		self::assertSame( '/fr/', md_legacy_urls_target( '/fr/pages', $live ) );
		self::assertSame( '/faqs/', md_legacy_urls_target( '/pages/faqs', $live ) );
		self::assertSame( '/fr/faqs/', md_legacy_urls_target( '/fr/pages/faqs', $live ) );
		self::assertSame( '/zh/faqs/', md_legacy_urls_target( '/zh/pages/faqs/', $live ) );
		self::assertSame( '/ar/custom-metal-divider-screens/', md_legacy_urls_target( '/ar/pages/custom-metal-divider', $live ) );
	}

	/**
	 * The two Shopify handles with no series behind them land on the
	 * catalogue.
	 *
	 * `/collections/all` was the whole catalogue on the old site, and the
	 * redirect map exported from Shopify points four deleted test collections
	 * at the shop — one of them at another deleted collection, a target that
	 * 404s on the old site too. A `/pattern-category/` page for a series that
	 * does not exist would be this site inventing a 404, so both go where the
	 * migration plan already sends them.
	 */
	public function test_the_shopify_handles_without_a_series_land_on_the_catalogue(): void {
		$live = static fn ( string $slug ): bool => in_array( $slug, self::SERIES, true );

		self::assertSame( '/patterns/', md_legacy_urls_target( '/collections/all/', $live ), 'the old all-collections handle was the catalogue' );
		self::assertSame( '/patterns/', md_legacy_urls_target( '/collections/frontpage/', $live ), 'a deleted test collection lands where the migration plan sends it' );
		self::assertSame( '/patterns/', md_legacy_urls_target( '/collections/pattern-1/', $live ) );
		self::assertSame( '/patterns/', md_legacy_urls_target( '/collections/arabesque-patterns/', $live ) );
	}

	/**
	 * The old series base on its own is the series index, which the site
	 * publishes as its own page: it moves there rather than to the catalogue.
	 */
	public function test_the_old_series_index_moves_to_the_new_one(): void {
		self::assertSame( '/pattern-category/', md_legacy_urls_target( '/collections/', static fn (): bool => false ) );
		self::assertSame( '/pattern-category/', md_legacy_urls_target( '/collections', static fn (): bool => false ) );
	}

	/**
	 * A path that is not a legacy one asks for nothing.
	 *
	 * The prefix test is a segment test: `/shopkeeper`, `/collections-x` and
	 * `/pattern-category/…` itself are different addresses, and a redirect
	 * that swallowed them would take a working page away.
	 *
	 * @dataProvider foreign_paths
	 *
	 * @param string $path The path that must not redirect.
	 */
	public function test_a_path_that_is_not_legacy_is_left_alone( string $path ): void {
		self::assertSame( '', md_legacy_urls_target( $path, static fn (): bool => true ) );
	}

	/**
	 * The near misses: a word that merely starts with the base, the new paths
	 * themselves, and the site's other faces.
	 *
	 * @return array<string, array{0: string}> The paths.
	 */
	public static function foreign_paths(): array {
		return array(
			'shopkeeper'    => array( '/shopkeeper/' ),
			'shopping'      => array( '/shopping-cart/' ),
			'collections-x' => array( '/collections-x/' ),
			'new catalogue' => array( '/patterns/' ),
			'new series'    => array( '/pattern-category/pattern-organic/' ),
			'pattern pdp'   => array( '/pattern/agave/' ),
			'inquiry'       => array( '/inquiry/' ),
			'root'          => array( '/' ),
		);
	}

	/**
	 * The query string the old address arrived with travels with it.
	 *
	 * The catalogue's own tools submit `?pattern_search=` and `?sort_by=`, so
	 * an indexed or bookmarked filtered view must land on the same filtered
	 * view at its new address, not on a bare page that silently drops what the
	 * visitor asked for.
	 */
	public function test_the_query_string_travels_with_the_path(): void {
		$live = static fn ( string $slug ): bool => in_array( $slug, self::SERIES, true );

		self::assertSame( '/patterns/?pattern_search=lattice', md_legacy_urls_url( '/shop/?pattern_search=lattice', $live ) );
		self::assertSame( '/patterns/?sort_by=name', md_legacy_urls_url( '/shop/?sort_by=name', $live ) );
		self::assertSame(
			'/pattern-category/pattern-organic/?pattern_search=moroccan',
			md_legacy_urls_url( '/collections/pattern-organic/?pattern_search=moroccan', $live )
		);
		self::assertSame( '', md_legacy_urls_url( '/patterns/?pattern_search=lattice', $live ) );
	}

	/**
	 * The alias fires on `template_redirect` at priority 1 — after WordPress
	 * has parsed the request (so the rule answers whether the legacy path
	 * still resolves or already 404s) and before `redirect_canonical` at 10,
	 * so a legacy URL reaches its new home in one hop.
	 */
	public function test_the_alias_runs_before_wordpress_own_canonical_redirect(): void {
		$hooked = $GLOBALS['md_mu_test_hooks']['template_redirect'] ?? array();
		$found  = array();
		foreach ( $hooked as $entry ) {
			if ( 'md_legacy_urls_redirect' === $entry[0] ) {
				$found[] = $entry[1];
			}
		}
		self::assertSame( array( 1 ), $found, 'the alias is attached once, ahead of redirect_canonical' );
	}

	/**
	 * The 301 itself: status, absolute destination, and the request read from
	 * `REQUEST_URI`.
	 *
	 * `md_mu_test_redirect_fails` is set because the plugin stops the request
	 * (`exit`) only once the redirect was issued — WordPress's own idiom, and
	 * the reason a failed redirect still renders the page it was on. The
	 * stand-in answers "issued" by default, which would end the test process,
	 * so the recording is read while pretending the header could not go out:
	 * the destination and the status are what this asserts, and they are
	 * decided before the redirect is attempted.
	 */
	public function test_the_request_redirects_permanently_to_the_new_address(): void {
		$GLOBALS['md_mu_test_redirect_fails'] = true;
		$_SERVER['REQUEST_URI']               = '/collections/pattern-organic/?pattern_search=moroccan';

		try {
			md_legacy_urls_redirect();
		} finally {
			unset( $GLOBALS['md_mu_test_redirect_fails'] );
		}

		self::assertSame(
			array( 'https://site.test/pattern-category/pattern-organic/?pattern_search=moroccan', 301 ),
			$GLOBALS['md_mu_test_redirect'] ?? null
		);
	}

	/**
	 * When the home option is set, md_legacy_urls_redirect uses the unfiltered
	 * home value directly so WPML hooks on home_url do not hijack bare English 301s.
	 */
	public function test_redirect_uses_unfiltered_home_option_when_set(): void {
		$GLOBALS['md_mu_test_redirect_fails']  = true;
		$GLOBALS['md_mu_test_options']['home'] = 'https://metal-divider.com';
		$_SERVER['REQUEST_URI']                = '/de/shop/';

		try {
			md_legacy_urls_redirect();
		} finally {
			unset( $GLOBALS['md_mu_test_redirect_fails'], $GLOBALS['md_mu_test_options']['home'] );
		}

		self::assertSame(
			array( 'https://metal-divider.com/de/patterns/', 301 ),
			$GLOBALS['md_mu_test_redirect'] ?? null
		);
	}

	/**
	 * `/zh/shop/` and `/zh/shop` redirect in a single 301 hop to `/zh/patterns/`,
	 * keeping both the `/zh/` prefix and query parameters even when WPML rewrites
	 * `REQUEST_URI` or appends `/zh/` to the `home` option.
	 */
	public function test_zh_shop_redirects_preserve_lang_prefix_and_query_in_single_hop(): void {
		$GLOBALS['md_mu_test_redirect_fails']  = true;
		$GLOBALS['md_mu_test_options']['home'] = 'https://metal-divider.com/zh/';
		$_SERVER['REQUEST_URI']                = '/zh/shop/?q=bamboo';

		try {
			md_legacy_urls_redirect();
			self::assertSame(
				array( 'https://metal-divider.com/zh/patterns/?q=bamboo', 301 ),
				$GLOBALS['md_mu_test_redirect'] ?? null
			);

			unset( $GLOBALS['md_mu_test_redirect'] );
			$GLOBALS['md_mu_test_options']['home'] = 'https://metal-divider.com';
			$_SERVER['REQUEST_URI']                = '/shop/?q=bamboo';
			$wpml_cb                               = static fn (): string => 'zh-hans';
			add_filter( 'wpml_current_language', $wpml_cb );
			try {
				md_legacy_urls_redirect();
			} finally {
				remove_filter( 'wpml_current_language', $wpml_cb );
			}

			self::assertSame(
				array( 'https://metal-divider.com/zh/patterns/?q=bamboo', 301 ),
				$GLOBALS['md_mu_test_redirect'] ?? null
			);
		} finally {
			unset( $GLOBALS['md_mu_test_redirect_fails'], $GLOBALS['md_mu_test_options']['home'] );
		}
	}

	/**
	 * Localized series targets always carry a trailing slash so `/zh/collections/<series>`
	 * lands on `/zh/pattern-category/<localized-slug>/` in a single 301 hop.
	 */
	public function test_localized_series_targets_keep_trailing_slash_in_one_hop(): void {
		$resolver = static function ( string $slug, string $wpml_code ): string {
			return 'zh-hans' === $wpml_code ? $slug . '-zh' : $slug . '-' . $wpml_code;
		};

		self::assertSame(
			'/zh/pattern-category/pattern-organic-zh/',
			md_legacy_urls_localize_series_target( '/zh', '/pattern-category/pattern-organic', $resolver )
		);
		self::assertSame(
			'/zh/pattern-category/pattern-organic-zh/',
			md_legacy_urls_localize_series_target( '/zh', '/pattern-category/pattern-organic/', $resolver )
		);
		self::assertSame(
			'/zh/pattern-category/pattern-abstract-zh/page/3/',
			md_legacy_urls_localize_series_target( '/zh', '/pattern-category/pattern-abstract/page/3', $resolver )
		);
		self::assertSame(
			'/de/pattern-category/pattern-organic-de/',
			md_legacy_urls_localize_series_target( '/de', '/pattern-category/pattern-organic', $resolver )
		);
	}

	/**
	 * A request that is not a legacy path redirects nowhere.
	 */
	public function test_a_current_path_is_not_redirected(): void {
		$_SERVER['REQUEST_URI'] = '/patterns/?pattern_search=lattice';

		md_legacy_urls_redirect();

		self::assertArrayNotHasKey( 'md_mu_test_redirect', $GLOBALS );
	}

	/**
	 * An admin screen is left alone: it is not a customer following an old
	 * link, and a redirect there would break the thing that keeps the site
	 * running.
	 */
	public function test_an_admin_request_is_not_redirected(): void {
		$GLOBALS['md_mu_test_is_admin'] = true;
		$_SERVER['REQUEST_URI']         = '/shop/';

		md_legacy_urls_redirect();

		self::assertArrayNotHasKey( 'md_mu_test_redirect', $GLOBALS );
	}

	/**
	 * An AJAX request is left alone for the same reason.
	 */
	public function test_an_ajax_request_is_not_redirected(): void {
		$GLOBALS['md_mu_test_doing_ajax'] = true;
		$_SERVER['REQUEST_URI']           = '/shop/';

		md_legacy_urls_redirect();

		self::assertArrayNotHasKey( 'md_mu_test_redirect', $GLOBALS );
	}

	/**
	 * The REST API is left alone too.
	 *
	 * `REST_REQUEST` is a constant WP defines before the request is routed,
	 * so it cannot be undefined inside one process: the case runs in its own
	 * process, where the bootstrap has not seen it yet.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_the_rest_api_is_not_redirected(): void {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- REST_REQUEST is WordPress's own constant, and defining it is how a process says "this request is the REST API".
		define( 'REST_REQUEST', true );
		$_SERVER['REQUEST_URI'] = '/shop/';

		md_legacy_urls_redirect();

		self::assertArrayNotHasKey( 'md_mu_test_redirect', $GLOBALS );
	}

	/**
	 * The live-series lookup asks WordPress for a `product_cat` term and
	 * answers false when none carries the slug.
	 */
	public function test_the_live_series_lookup_reads_the_product_category(): void {
		self::assertTrue( md_legacy_urls_series_exists( 'pattern-organic' ) );
		self::assertFalse( md_legacy_urls_series_exists( 'arabesque-patterns' ), 'a deleted old-site collection is not a series here' );
	}

	/**
	 * Mixed-case and uppercase content paths normalize to lowercase with a
	 * trailing slash in a single 301 hop while preserving percent-encoded
	 * octets (`%XX`) and query strings.
	 *
	 * @dataProvider uppercase_paths
	 *
	 * @param string $path     The uppercase request path.
	 * @param string $expected The normalized lowercase destination.
	 */
	public function test_uppercase_paths_normalize_to_lowercase_in_one_hop( string $path, string $expected ): void {
		self::assertSame( $expected, md_legacy_urls_target( $path ) );
	}

	/**
	 * Uppercase public paths that must normalize to lowercase.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function uppercase_paths(): array {
		return array(
			'Patterns with slash'      => array( '/Patterns/', '/patterns/' ),
			'Patterns without slash'   => array( '/Patterns', '/patterns/' ),
			'localized path uppercase' => array( '/de/Patterns/', '/de/patterns/' ),
			'localized prefix upper'   => array( '/DE/patterns/', '/de/patterns/' ),
			'localized prefix bare'    => array( '/DE', '/de/' ),
			'series slug uppercase'    => array( '/Pattern-Category/Pattern-Geometric/', '/pattern-category/pattern-geometric/' ),
			'series slug no slash'     => array( '/Pattern-Category/Pattern-Geometric', '/pattern-category/pattern-geometric/' ),
			'percent octet preserved'  => array( '/zh/Pattern-Category/%E5%87%A0%E4%BD%95/', '/zh/pattern-category/%E5%87%A0%E4%BD%95/' ),
			'percent octet plus slash' => array( '/zh/Pattern-Category/%E5%87%A0%E4%BD%95', '/zh/pattern-category/%E5%87%A0%E4%BD%95/' ),
		);
	}

	/**
	 * Uppercase query-bearing paths preserve the query string untouched.
	 */
	public function test_uppercase_paths_keep_the_query_string(): void {
		self::assertSame(
			'/patterns/?pattern_search=Lattice',
			md_legacy_urls_url( '/Patterns/?pattern_search=Lattice' )
		);
		self::assertSame(
			'/de/patterns/?sort_by=Name',
			md_legacy_urls_url( '/DE/Patterns?sort_by=Name' )
		);
	}

	/**
	 * Already-lowercase paths, percent-only uppercase hex octets, excluded
	 * system/blog bases, and static/protocol files must never case-redirect.
	 *
	 * @dataProvider case_excluded_paths
	 *
	 * @param string $path The path that must return empty string.
	 */
	public function test_case_normalization_skips_lowercase_percent_encoded_and_excluded_paths( string $path ): void {
		self::assertSame( '', md_legacy_urls_target( $path ) );
	}

	/**
	 * Paths that must not trigger case normalization.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function case_excluded_paths(): array {
		return array(
			'lowercase catalogue'      => array( '/patterns/' ),
			'lowercase blog'           => array( '/blog/' ),
			'uppercase blog'           => array( '/Blog/' ),
			'uppercase blog post'      => array( '/blog/My-Post/' ),
			'localized uppercase blog' => array( '/de/blog/My-Post/' ),
			'zh percent-encoded slug'  => array( '/zh/pattern-category/%E5%87%A0%E4%BD%95/' ),
			'ar percent-encoded slug'  => array( '/ar/pattern-category/%D8%B9%D8%B1%D8%A8%D9%8A/' ),
			'llms.txt'                 => array( '/llms.txt' ),
			'uppercase txt file'       => array( '/LLMS.TXT' ),
			'uppercase xml sitemap'    => array( '/Sitemaps.XML' ),
			'wp-admin uppercase'       => array( '/WP-Admin/' ),
			'wp-content upload image'  => array( '/wp-content/uploads/2026/Hero-Image.JPG' ),
			'wp-includes script'       => array( '/wp-includes/js/App.JS' ),
			'wp-json uppercase'        => array( '/wp-json/MD/v1/Chat' ),
			'chat uppercase'           => array( '/chat/Session-ABC' ),
			'xmlrpc.php uppercase'     => array( '/XMLRPC.php' ),
			'wp-login.php uppercase'   => array( '/WP-Login.php' ),
			'static webp'              => array( '/assets/Photo.WEBP' ),
			'static png'               => array( '/assets/Photo.PNG' ),
			'static jpeg'              => array( '/assets/Photo.JPEG' ),
			'static svg'               => array( '/assets/Logo.SVG' ),
			'static css'               => array( '/assets/Main.CSS' ),
			'static woff2'             => array( '/assets/Font.WOFF2' ),
			'static pdf'               => array( '/assets/Spec-Sheet.PDF' ),
			'static mp4'               => array( '/assets/Demo.MP4' ),
			'uppercase html file'      => array( '/product_381068_Metallic_cloth.html' ),
		);
	}

	/**
	 * Prior-owner `/product_<id>_<slug>.html` URLs are detected for 410 Gone
	 * without touching legitimate pattern or static paths.
	 */
	public function test_prior_owner_product_html_urls_are_marked_gone(): void {
		self::assertTrue( md_legacy_urls_is_prior_owner_gone( '/product_387417_ceiling_pannel.html' ) );
		self::assertTrue( md_legacy_urls_is_prior_owner_gone( '/product_381068_Metallic_cloth.html' ) );
		self::assertTrue( md_legacy_urls_is_prior_owner_gone( '/product_381068_metallic_cloth.html/' ) );
		self::assertTrue( md_legacy_urls_is_prior_owner_gone( '/zh/product_426760_metal_bead_fabric.html' ) );
		self::assertFalse( md_legacy_urls_is_prior_owner_gone( '/pattern/agave-architectural-metal-screen-pattern/' ) );
		self::assertFalse( md_legacy_urls_is_prior_owner_gone( '/products/agave' ) );
		self::assertSame( '/inquiry/', md_legacy_urls_target( '/contact/' ) );
		self::assertSame( '/inquiry/', md_legacy_urls_target( '/contact-us' ) );
		self::assertSame( '/de/inquiry/', md_legacy_urls_target( '/de/contact/' ) );
	}
}
