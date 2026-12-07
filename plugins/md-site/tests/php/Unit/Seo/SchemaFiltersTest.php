<?php
/**
 * Tests for the SEO schema filters.
 *
 * @package MetalDivider\Site
 */

declare( strict_types = 1 );

namespace MetalDivider\Site\Tests\Unit\Seo;

use MetalDivider\Site\I18n\Dictionary;
use MetalDivider\Site\I18n\Languages;
use MetalDivider\Site\Seo\SchemaFilters;
use MetalDivider\Site\Tests\TestCase;
use WP_Mock;

// The runtime doubles of seopress_get_service and wc_get_product live
// in tests/php/Doubles/seopress-woocommerce.php (the global namespace,
// where the filters' function_exists() probes look).

/**
 * Tests for SchemaFilters: the data-assembly hooks of the schema
 * plane — the global singleton WebSite block (without SearchAction),
 * the global singleton Organization with 512w logo and two contact
 * points, the Product's completed facts (never offers), the article's
 * entity reference, and the two-level breadcrumb trails.
 *
 * @covers \MetalDivider\Site\Seo\SchemaFilters
 */
final class SchemaFiltersTest extends TestCase {

	/**
	 * The service doubles the locator above hands out (static, because
	 * the locator is a plain function).
	 *
	 * @var array<string, object>
	 */
	public static array $services = array();

	/**
	 * The SocialOption double: the two Knowledge Graph getters the
	 * Organization filter reads (SEOPress's own names, hence the ignores).
	 */
	private function social_service(): object {
		return new class() {
			/**
			 * The knowledge email.
			 *
			 * @return string
			 */
			public function getSocialKnowledgeEmail(): string { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- SEOPress's API name.
				return 'info@metal-divider.com';
			}

			/**
			 * The knowledge phone. Still returned by the service, no longer
			 * published: the channel it belonged to is gone.
			 *
			 * @return string
			 */
			public function getSocialKnowledgePhone(): string { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- SEOPress's API name.
				return '+8613068660419';
			}
		};
	}

	/**
	 * Simulated `paged` query var for pagination tests.
	 *
	 * @var int
	 */
	private int $paged = 0;

	/**
	 * A clean service registry and the home URL.
	 */
	public function setUp(): void { // phpcs:ignore Generic.Commenting.DocComment.ShortNotCapital -- setUp is the PHPUnit API name.
		parent::setUp();
		self::$services = array();
		$this->paged    = 0;
		WP_Mock::userFunction( 'home_url' )->andReturnUsing( static fn( string $path = '/' ) => 'https://metal-divider.com' . $path );
		WP_Mock::userFunction( 'is_wp_error' )->zeroOrMoreTimes()->andReturn( false );
		WP_Mock::userFunction( 'untrailingslashit' )->zeroOrMoreTimes()->andReturnUsing( static fn( string $value ) => rtrim( $value, '/' ) );
		WP_Mock::userFunction( 'get_query_var' )->zeroOrMoreTimes()->andReturnUsing(
			function ( string $query_var ): int {
				return 'paged' === $query_var ? $this->paged : 0;
			}
		);
	}

	/**
	 * No leaked product double, query double, or forced language between tests.
	 */
	public function tearDown(): void {
		unset( $GLOBALS['md_wc_product_double'], $GLOBALS['wp_query'] );
		Languages::force_for_tests( null );
		parent::tearDown();
	}

	/**
	 * The register() hook: schema assemblies, WooCommerce/SEOPress retail Product
	 * locks, split breadcrumb suppression, unified `@graph`, breadcrumb trails,
	 * localized titles/descriptions/OG metadata, and wp_head JSON-LD actions.
	 */
	public function test_register_adds_the_hooks(): void {
		$filters = new SchemaFilters();
		WP_Mock::expectFilterAdded( 'seopress_schemas_website', array( $filters, 'website' ) );
		WP_Mock::expectFilterAdded( 'seopress_get_json_data_organization', array( $filters, 'organization' ) );
		WP_Mock::expectFilterAdded( 'seopress_schemas_auto_article_json', array( $filters, 'article' ) );
		WP_Mock::expectFilterAdded( 'seopress_schemas_auto_product_html', '__return_empty_string' );
		WP_Mock::expectFilterAdded( 'woocommerce_structured_data_product', '__return_false' );
		WP_Mock::expectFilterAdded( 'woocommerce_structured_data_online_store', '__return_false' );
		WP_Mock::expectFilterAdded( 'woocommerce_structured_data_type_for_page', array( $filters, 'strip_retail_wc_types' ) );
		WP_Mock::expectFilterAdded( 'seopress_pro_breadcrumbs_crumbs', array( $filters, 'crumbs' ) );
		WP_Mock::expectFilterAdded( 'seopress_titles_title', array( $filters, 'title' ) );
		WP_Mock::expectFilterAdded( 'seopress_titles_desc', array( $filters, 'description' ) );
		WP_Mock::expectFilterAdded( 'seopress_social_og_type', array( $filters, 'og_type' ) );
		WP_Mock::expectFilterAdded( 'seopress_social_og_title', array( $filters, 'og_title' ) );
		WP_Mock::expectFilterAdded( 'seopress_social_og_desc', array( $filters, 'og_desc' ) );
		WP_Mock::expectFilterAdded( 'seopress_social_og_thumb', array( $filters, 'og_thumb' ) );
		WP_Mock::expectFilterAdded( 'seopress_social_twitter_card_thumb', array( $filters, 'twitter_thumb' ) );
		WP_Mock::expectFilterAdded( 'pre_get_document_title', array( $filters, 'title' ), 20 );
		WP_Mock::expectFilterAdded( 'seopress_pro_breadcrumbs_json_remove_home', '__return_false' );
		WP_Mock::expectActionAdded( 'wp_head', array( $filters, 'suppress_split_breadcrumbs_json' ), 1 );
		WP_Mock::expectActionAdded( 'wp_head', array( $filters, 'unified_graph' ), 99 );
		WP_Mock::expectActionAdded( 'wp_head', array( $filters, 'catalog_item_list' ), 99 );
		WP_Mock::expectActionAdded( 'wp_head', array( $filters, 'localized_faq_schema' ), 99 );
		WP_Mock::expectActionAdded( 'wp_head', array( $filters, 'post_faq_schema' ), 99 );

		$filters->register();

		$this->assertConditionsMet();
	}

	/**
	 * WooCommerce retail structured-data types (`product` and `onlinestore`) are stripped.
	 */
	public function test_strip_retail_wc_types_removes_product_and_onlinestore(): void {
		$filters = new SchemaFilters();
		$this->assertSame(
			array( 'breadcrumblist', 'webpage' ),
			$filters->strip_retail_wc_types( array( 'product', 'onlinestore', 'breadcrumblist', 'Product', 'OnlineStore', 'webpage' ) )
		);
	}

	/**
	 * Split SEOPress breadcrumb JSON-LD is unhooked on pattern and series pages only.
	 */
	public function test_suppress_split_breadcrumbs_json_unhooks_only_on_pattern_and_series(): void {
		$view = new class() {
			/**
			 * Whether singular product view is active.
			 *
			 * @var bool
			 */
			public bool $pattern = true;

			/**
			 * Whether product_cat taxonomy view is active.
			 *
			 * @var bool
			 */
			public bool $series = false;
		};
		WP_Mock::userFunction( 'is_singular' )->andReturnUsing(
			static function ( string $type = '' ) use ( $view ): bool {
				return 'product' === $type && $view->pattern;
			}
		);
		WP_Mock::userFunction( 'is_tax' )->andReturnUsing(
			static function ( string $tax = '' ) use ( $view ): bool {
				return 'product_cat' === $tax && $view->series;
			}
		);
		WP_Mock::userFunction( 'remove_action' )
			->with( 'wp_head', 'seopress_jsonld_breadcrumbs', 2 )
			->twice();

		$filters = new SchemaFilters();
		// 1. Pattern single page -> removes split breadcrumb action.
		$filters->suppress_split_breadcrumbs_json();

		// 2. Series archive -> removes split breadcrumb action.
		$view->pattern = false;
		$view->series  = true;
		$filters->suppress_split_breadcrumbs_json();

		// 3. Regular page -> does not touch SEOPress breadcrumbs.
		$view->series = false;
		$filters->suppress_split_breadcrumbs_json();

		$this->assertConditionsMet();
	}

	/**
	 * The catalogue's ItemList lists what the page renders, and only there.
	 *
	 * The defect this covers: /shop/ is WooCommerce's product archive, so
	 * `is_page('shop')` is always false and the first version of this method
	 * emitted nothing at all. A test that only checked "some JSON is printed"
	 * would have passed an empty string.
	 */
	public function test_the_catalog_item_list_lists_the_rendered_products(): void {
		WP_Mock::userFunction( 'is_shop', array( 'return' => true ) );
		WP_Mock::userFunction(
			'get_posts',
			array(
				'return' => array( 11, 12, 13 ),
			)
		);
		WP_Mock::userFunction(
			'get_permalink',
			array(
				'return' => function ( int $id ) {
					return 'https://metal-divider.com/pattern/p' . $id . '/';
				},
			)
		);
		WP_Mock::userFunction(
			'get_the_title',
			array(
				'return' => function ( int $id ) {
					return 'Pattern ' . $id;
				},
			)
		);
		WP_Mock::userFunction(
			'wp_json_encode',
			array(
				// Mirror the real call's flags: the production code passes
				// JSON_UNESCAPED_SLASHES, and a stub without them turns every
				// "/" into "\/" so a url assertion fails on the stub, not the code.
				'return' => function ( $data, $flags = 0 ) {
					return (string) json_encode( $data, $flags ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- the test stub for wp_json_encode.
				},
			)
		);

		ob_start();
		( new SchemaFilters() )->catalog_item_list();
		$output = (string) ob_get_clean();

		$this->assertStringContainsString( 'ItemList', $output, 'a list is emitted' );
		$this->assertStringContainsString( '"numberOfItems":3', $output, 'the count matches the items' );
		$this->assertStringContainsString( 'Pattern 11', $output, 'the items are named' );
		$this->assertStringContainsString( '/pattern/p13/', $output, 'the items carry their urls' );
	}

	/**
	 * Every other page stays list-free.
	 *
	 * The block is only meaningful on the catalogue; emitting it site-wide
	 * would tell a search engine that every page is a 24-item list.
	 */
	public function test_the_catalog_item_list_is_silent_elsewhere(): void {
		WP_Mock::userFunction( 'is_shop', array( 'return' => false ) );
		WP_Mock::userFunction( 'is_post_type_archive', array( 'return' => false ) );

		ob_start();
		( new SchemaFilters() )->catalog_item_list();
		$output = (string) ob_get_clean();

		$this->assertSame( '', $output, 'no list outside the catalogue' );
	}

	/**
	 * The WebSite block converges onto one global singleton entity at the root
	 * domain across English and non-English WPML locales, fixes `name` and
	 * `alternateName`, links `publisher` to the root Organization, and strips
	 * `potentialAction` (`SearchAction` points at `/?s=` which robots.txt disallows).
	 */
	public function test_website_is_global_singleton_without_search_action(): void {
		$filters = new SchemaFilters();

		// English home with SEOPress's long page title, bare domain alternateName, and SearchAction.
		$en = $filters->website(
			array(
				'@type'           => 'WebSite',
				'@id'             => 'https://metal-divider.com/#website',
				'url'             => 'https://metal-divider.com/',
				'name'            => 'Laser-Cut Stainless Steel Metal Screen Patterns — MetalDivider',
				'alternateName'   => 'metal-divider.com',
				'publisher'       => array( '@id' => 'https://metal-divider.com/#organization' ),
				'potentialAction' => array(
					'@type'  => 'SearchAction',
					'target' => 'https://metal-divider.com/?s={search_term_string}',
				),
			)
		);
		$this->assertSame( 'https://metal-divider.com/#website', $en['@id'] );
		$this->assertSame( 'https://metal-divider.com/', $en['url'] );
		$this->assertSame( 'MetalDivider', $en['name'] );
		$this->assertSame( 'Metal Divider', $en['alternateName'] );
		$this->assertSame( array( '@id' => 'https://metal-divider.com/#organization' ), $en['publisher'] );
		$this->assertArrayNotHasKey( 'potentialAction', $en );

		// Empty / missing alternateName normalizes to 'Metal Divider'.
		$minimal = $filters->website( array( '@type' => 'WebSite' ) );
		$this->assertSame( 'Metal Divider', $minimal['alternateName'] );
		$this->assertArrayNotHasKey( 'potentialAction', $minimal );

		// Non-English WPML page (/de/) where SEOPress emitted split /de/ entity IDs and URLs.
		Languages::force_for_tests( 'de' );
		WP_Mock::userFunction( 'get_option' )->zeroOrMoreTimes()->with( 'home' )->andReturn( 'https://metal-divider.com' );
		WP_Mock::userFunction( 'home_url' )->zeroOrMoreTimes()->andReturnUsing(
			static fn( string $path = '/' ): string => 'https://metal-divider.com/de' . $path
		);

		$de = $filters->website(
			array(
				'@type'           => 'WebSite',
				'@id'             => 'https://metal-divider.com/de/#website',
				'url'             => 'https://metal-divider.com/de/',
				'name'            => 'Laser-Cut Stainless Steel Metal Screen Patterns — MetalDivider',
				'alternateName'   => 'https://metal-divider.com/',
				'publisher'       => array( '@id' => 'https://metal-divider.com/de/#organization' ),
				'potentialAction' => array(
					'@type'  => 'SearchAction',
					'target' => 'https://metal-divider.com/de/?s={search_term_string}',
				),
			)
		);
		$this->assertSame( 'https://metal-divider.com/#website', $de['@id'] );
		$this->assertSame( 'https://metal-divider.com/', $de['url'] );
		$this->assertSame( 'MetalDivider', $de['name'] );
		$this->assertSame( 'Metal Divider', $de['alternateName'] );
		$this->assertSame( array( '@id' => 'https://metal-divider.com/#organization' ), $de['publisher'] );
		$this->assertArrayNotHasKey( 'potentialAction', $de );
	}

	/**
	 * The Organization carries the two contact points — sales with the
	 * email, WhatsApp with the phone — both read from the Knowledge Graph
	 * fields, converges onto the root singleton identity, upgrades empty logo
	 * to the 512w PNG over https, and removes top-level telephone.
	 */
	public function test_organization_carries_the_two_contact_points(): void {
		self::$services['SocialOption'] = $this->social_service();
		$schema                         = ( new SchemaFilters() )->organization(
			array(
				'@type'        => 'Organization',
				'telephone'    => '+8613068660419',
				'contactPoint' => array( array( '@type' => 'ContactPoint' ) ),
				'sameAs'       => array( 'https://www.linkedin.com/in/chester-john-1800b4312/' ),
			)
		);
		$this->assertSame( 'Organization', $schema['@type'] );
		$this->assertSame( 'https://metal-divider.com/#organization', $schema['@id'] );
		$this->assertSame( 'https://metal-divider.com/', $schema['url'] );
		$this->assertSame( 'Metal Divider', $schema['name'] );
		$this->assertSame( 'MetalDivider', $schema['alternateName'] );
		$this->assertSame(
			'Direct architectural 304 / 316 stainless steel decorative screen and custom metalwork factory in Foshan, Guangdong, China.',
			$schema['description']
		);
		$this->assertSame(
			array(
				'@type'           => 'PostalAddress',
				'addressLocality' => 'Foshan',
				'addressRegion'   => 'Guangdong',
				'addressCountry'  => 'CN',
			),
			$schema['address']
		);
		$this->assertSame(
			'https://metal-divider.com/wp-content/plugins/md-site/assets/brand/metal-divider-icon-512.png',
			$schema['logo']
		);
		$this->assertSame(
			array(
				array(
					'@type'             => 'ContactPoint',
					'contactType'       => 'sales',
					'email'             => 'info@metal-divider.com',
					'availableLanguage' => array( 'English', 'Chinese', 'Spanish', 'Portuguese', 'German', 'French', 'Arabic', 'Indonesian', 'Vietnamese' ),
				),
				array(
					'@type'             => 'ContactPoint',
					'contactType'       => 'WhatsApp',
					'telephone'         => '+8613068660419',
					'availableLanguage' => array( 'English', 'Chinese', 'Spanish', 'Portuguese', 'German', 'French', 'Arabic', 'Indonesian', 'Vietnamese' ),
				),
			),
			$schema['contactPoint']
		);
		$this->assertSame( array( 'https://www.facebook.com/stainlesssteeleverywhere' ), $schema['sameAs'] );
		$this->assertSame( 'info@metal-divider.com', $schema['email'] );
		$this->assertSame( '+8613068660419', $schema['telephone'] );
	}

	/**
	 * Under non-English WPML locales, Organization converges `@id` and `url`
	 * onto the root domain and upgrades empty or legacy 240w logos (string or
	 * ImageObject) to the 512w PNG over https while enforcing https on custom logos.
	 */
	public function test_organization_converges_singleton_identity_and_upgrades_logo_to_512w(): void {
		Languages::force_for_tests( 'de' );
		WP_Mock::userFunction( 'get_option' )->zeroOrMoreTimes()->with( 'home' )->andReturn( 'https://metal-divider.com/de/' );
		WP_Mock::userFunction( 'home_url' )->zeroOrMoreTimes()->andReturnUsing(
			static fn( string $path = '/' ): string => 'https://metal-divider.com/de' . $path
		);

		$filters       = new SchemaFilters();
		$expected_logo = 'https://metal-divider.com/wp-content/plugins/md-site/assets/brand/metal-divider-icon-512.png';

		// Legacy 240w http string logo + split /de/ entity ID and URL.
		$from_240w = $filters->organization(
			array(
				'@type' => 'Organization',
				'@id'   => 'https://metal-divider.com/de/#organization',
				'url'   => 'https://metal-divider.com/de/',
				'logo'  => 'http://metal-divider.com/wp-content/plugins/md-site/assets/brand/metal-divider-logo-240w.webp',
			)
		);
		$this->assertSame( 'https://metal-divider.com/#organization', $from_240w['@id'] );
		$this->assertSame( 'https://metal-divider.com/', $from_240w['url'] );
		$this->assertSame( $expected_logo, $from_240w['logo'] );

		// Legacy 240w ImageObject array logo with stale 240w dimensions.
		$from_image_object = $filters->organization(
			array(
				'@type' => 'Organization',
				'logo'  => array(
					'@type'      => 'ImageObject',
					'url'        => 'http://metal-divider.com/wp-content/plugins/md-site/assets/brand/metal-divider-logo-240w.webp',
					'contentUrl' => 'http://metal-divider.com/wp-content/plugins/md-site/assets/brand/metal-divider-logo-240w.webp',
					'width'      => 240,
					'height'     => 106,
				),
			)
		);
		$this->assertSame(
			array(
				'@type'      => 'ImageObject',
				'url'        => $expected_logo,
				'contentUrl' => $expected_logo,
				'width'      => 512,
				'height'     => 512,
			),
			$from_image_object['logo']
		);

		// Custom non-240w http logo keeps its path and is forced onto https.
		$from_custom = $filters->organization(
			array(
				'@type' => 'Organization',
				'logo'  => 'http://metal-divider.com/wp-content/uploads/brand-mark-512.png',
			)
		);
		$this->assertSame( 'https://metal-divider.com/wp-content/uploads/brand-mark-512.png', $from_custom['logo'] );
	}

	/**
	 * Even without SEOPress's SocialOption service, Organization emits the
	 * complete Foshan direct-factory entity with canonical contact points,
	 * publishes the official Facebook profile and both factory contact points.
	 */
	public function test_organization_without_seopress_carries_canonical_factory_defaults(): void {
		$schema = ( new SchemaFilters() )->organization(
			array(
				'@type'     => 'Organization',
				'telephone' => '+8613068660419',
				'sameAs'    => array( 'https://www.facebook.com/metaldivider' ),
			)
		);
		$this->assertSame( 'Metal Divider', $schema['name'] );
		$this->assertSame( 'MetalDivider', $schema['alternateName'] );
		$this->assertSame( 'Foshan', $schema['address']['addressLocality'] );
		$this->assertCount( 2, $schema['contactPoint'] );
		$this->assertSame( 'info@metal-divider.com', $schema['contactPoint'][0]['email'] );
		$this->assertSame( '+8613068660419', $schema['contactPoint'][1]['telephone'] );
		$this->assertSame( 'info@metal-divider.com', $schema['email'] );
		$this->assertSame( '+8613068660419', $schema['telephone'] );
		$this->assertSame( array( 'https://www.facebook.com/stainlesssteeleverywhere' ), $schema['sameAs'] );
	}

	/**
	 * Pattern single pages output a single `<script id="md-schema-graph">` block
	 * carrying an acyclic 5-node `@graph` (`Organization` + `WebSite` +
	 * `["ItemPage", "WebPage"]` + `Thing` + 3-level `BreadcrumbList`) with zero
	 * `Product`/`ProductGroup` types, zero retail keys on `Thing`, and all
	 * engineering specifications in `Thing.identifier`.
	 */
	public function test_unified_graph_on_english_pattern_page_is_acyclic_5_node_graph(): void {
		$url = 'https://metal-divider.com/pattern/akira-architectural-metal-screen-pattern/';
		WP_Mock::userFunction( 'is_singular' )->with( 'product' )->andReturn( true );
		WP_Mock::userFunction( 'get_queried_object_id' )->andReturn( 184 );
		WP_Mock::userFunction( 'get_permalink' )->with( 184 )->andReturn( $url );
		WP_Mock::userFunction( 'get_the_title' )->with( 184 )->andReturn( 'Akira | Architectural Metal Screen Pattern' );
		WP_Mock::userFunction( 'get_post_meta' )->andReturnUsing(
			static function ( int $id, string $key ) {
				$meta = array(
					'_seopress_titles_title' => 'Akira Metal Screen Pattern — MetalDivider',
					'_seopress_titles_desc'  => 'Review the Akira&#039;s laser-cut stainless steel screen pattern.',
					'_sku'                   => 'MD-1001',
					'open_area'              => '17',
					'visual_density'         => 'dense',
					'repeat_behavior'        => 'repeating',
					'best_fit'               => 'architectural-screening',
				);
				return $meta[ $key ] ?? '';
			}
		);
		WP_Mock::userFunction( 'get_the_post_thumbnail_url' )->with( 184, 'full' )->andReturn( 'http://metal-divider.com/wp-content/uploads/akira-01-2048w.webp' );
		WP_Mock::userFunction( 'wp_get_post_terms' )->with( 184, 'product_cat', array( 'fields' => 'names' ) )->andReturn( array( 'Geometric' ) );
		WP_Mock::userFunction( 'wp_get_attachment_url' )->andReturnUsing(
			static fn( int $id ) => "https://metal-divider.com/wp-content/uploads/akira-0{$id}-2048w.webp"
		);
		WP_Mock::userFunction( 'wp_json_encode' )->andReturnUsing(
			static fn( $data, $flags = 0 ) => (string) json_encode( $data, $flags )
		);
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- test double handoff.
		$GLOBALS['md_wc_product_double'] = new \FakeGalleryProduct( array( 2, 3, 4, 5, 6, 7, 8 ) );

		ob_start();
		( new SchemaFilters() )->unified_graph();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( '<script type="application/ld+json" id="md-schema-graph">', $html );
		$this->assertStringNotContainsString( '"Product"', $html );
		$this->assertStringNotContainsString( '"ProductGroup"', $html );

		$this->assertSame( 1, preg_match( '#<script type="application/ld\+json" id="md-schema-graph">(.*?)</script>#s', $html, $m ) );
		$json_body = $m[1] ?? '';
		$this->assertNotSame( '', $json_body );
		$doc = json_decode( $json_body, true );
		$this->assertIsArray( $doc );
		$this->assertSame( 'https://schema.org', $doc['@context'] );
		$this->assertCount( 5, $doc['@graph'] );

		list( $org, $website, $webpage, $thing, $breadcrumb ) = $doc['@graph'];

		// 1. Organization node.
		$this->assertSame( 'Organization', $org['@type'] );
		$this->assertSame( 'https://metal-divider.com/#organization', $org['@id'] );
		$this->assertSame( 'Foshan', $org['address']['addressLocality'] );
		$this->assertSame( 'info@metal-divider.com', $org['email'] );
		$this->assertSame( '+8613068660419', $org['telephone'] );
		$this->assertSame( array( 'https://www.facebook.com/stainlesssteeleverywhere' ), $org['sameAs'] );

		// 2. WebSite node.
		$this->assertSame( 'WebSite', $website['@type'] );
		$this->assertSame( 'https://metal-divider.com/#website', $website['@id'] );
		$this->assertSame( 'Metal Divider', $website['name'] );
		$this->assertSame( 'MetalDivider', $website['alternateName'] );
		$this->assertSame( array( '@id' => 'https://metal-divider.com/#organization' ), $website['publisher'] );

		// 3. ItemPage + WebPage node.
		$this->assertSame( array( 'ItemPage', 'WebPage' ), $webpage['@type'] );
		$this->assertSame( $url . '#webpage', $webpage['@id'] );
		$this->assertSame( 'en', $webpage['inLanguage'] );
		$this->assertSame( array( '@id' => $url . '#pattern' ), $webpage['mainEntity'] );
		$this->assertSame( array( '@id' => $url . '#breadcrumb' ), $webpage['breadcrumb'] );

		// 4. Acyclic Thing node with strict Thing-only top-level keys.
		$this->assertSame( 'Thing', $thing['@type'] );
		$this->assertSame( $url . '#pattern', $thing['@id'] );
		$this->assertSame( 'Akira', $thing['name'] );
		$this->assertSame( $url, $thing['mainEntityOfPage'], 'mainEntityOfPage must be a plain URL string to keep the graph acyclic' );
		$this->assertSame( "Review the Akira's laser-cut stainless steel screen pattern.", $thing['description'] );
		$this->assertCount( 8, $thing['image'] );
		$this->assertSame( 'https://metal-divider.com/wp-content/uploads/akira-01-2048w.webp', $thing['image'][0] );
		$this->assertStringContainsString( '/assets/spec-cards/akira-architectural-metal-screen-pattern.webp', $thing['image'][7] );

		foreach ( array( 'offers', 'price', 'priceCurrency', 'sku', 'brand', 'material', 'category', 'additionalProperty', 'inLanguage' ) as $forbidden ) {
			$this->assertArrayNotHasKey( $forbidden, $thing, "Thing node must not contain Product-only key '{$forbidden}'." );
		}

		$by_prop = array();
		foreach ( $thing['identifier'] as $prop ) {
			$by_prop[ $prop['propertyID'] ] = $prop['value'];
		}
		$this->assertSame( 'MD-1001', $by_prop['pattern_code'] );
		$this->assertSame( 'Akira', $by_prop['pattern_name'] );
		$this->assertSame( 'Metal Divider', $by_prop['manufacturer'] );
		$this->assertSame( 'Stainless Steel (304 / 316)', $by_prop['material'] );
		$this->assertSame( 'Geometric', $by_prop['series'] );
		$this->assertSame( '17%', $by_prop['open_area'] );
		$this->assertSame( 'Dense', $by_prop['visual_density'] );
		$this->assertSame( 'Repeating', $by_prop['repeat_behavior'] );
		$this->assertSame( 'Architectural screening', $by_prop['best_fit'] );

		$this->assertSame( 'QuoteAction', $thing['potentialAction']['@type'] );
		$this->assertSame( 'https://metal-divider.com/inquiry/', $thing['potentialAction']['target']['urlTemplate'] );

		// 5. 3-level BreadcrumbList.
		$this->assertSame( 'BreadcrumbList', $breadcrumb['@type'] );
		$this->assertSame( $url . '#breadcrumb', $breadcrumb['@id'] );
		$this->assertCount( 3, $breadcrumb['itemListElement'] );
		$this->assertSame( 'Home', $breadcrumb['itemListElement'][0]['name'] );
		$this->assertSame( 'Patterns', $breadcrumb['itemListElement'][1]['name'] );
		$this->assertSame( 'https://metal-divider.com/patterns/', $breadcrumb['itemListElement'][1]['item'] );
		$this->assertSame( 'Akira', $breadcrumb['itemListElement'][2]['name'] );
		$this->assertSame( $url, $breadcrumb['itemListElement'][2]['item'] );
	}

	/**
	 * Non-English pattern pages localize `inLanguage`, `open_area` ("On request" fallback),
	 * `material`, `QuoteAction`, and 3-level breadcrumbs while keeping global root `#organization`.
	 */
	public function test_build_pattern_graph_localizes_zh_and_marks_missing_open_area_on_request(): void {
		Languages::force_for_tests( 'zh' );
		WP_Mock::userFunction( 'get_option' )->zeroOrMoreTimes()->with( 'home' )->andReturn( 'https://metal-divider.com' );

		$url = 'https://metal-divider.com/zh/pattern/timothys-vine-architectural-metal-screen-pattern/';
		WP_Mock::userFunction( 'get_permalink' )->with( 205 )->andReturn( $url );
		WP_Mock::userFunction( 'get_the_title' )->with( 205 )->andReturn( 'Timothy Vine | 金属屏风图案' );
		WP_Mock::userFunction( 'get_post_meta' )->andReturnUsing(
			static fn( int $id, string $key ): string => match ( $key ) {
				'_seopress_titles_desc' => '自然藤蔓激光切割不锈钢屏风图案。',
				'_sku'                  => 'MD-205',
				'open_area'             => '',
				'visual_density'        => 'dense',
				'repeat_behavior'       => 'flowing',
				'best_fit'              => 'decorative-screening',
				default                 => '',
			}
		);
		WP_Mock::userFunction( 'get_the_post_thumbnail_url' )->with( 205, 'full' )->andReturn( '' );
		WP_Mock::userFunction( 'wp_get_post_terms' )->with( 205, 'product_cat', array( 'fields' => 'names' ) )->andReturn( array( '自然系列' ) );

		$doc = ( new SchemaFilters() )->build_pattern_graph( 205 );
		list( $org, $website, $webpage, $thing, $breadcrumb ) = $doc['@graph'];

		$this->assertSame( 'https://metal-divider.com/#organization', $org['@id'] );
		$this->assertSame( 'https://metal-divider.com/#website', $website['@id'] );
		$this->assertSame( 'zh-Hans', $webpage['inLanguage'] );

		$by_prop = array();
		foreach ( $thing['identifier'] as $prop ) {
			$by_prop[ $prop['propertyID'] ] = $prop['value'];
		}
		$this->assertSame( Dictionary::text( 'material_wording', 'zh' ), $by_prop['material'] );
		$this->assertSame( Dictionary::text( 'on_request', 'zh' ), $by_prop['open_area'] );
		$this->assertSame( Dictionary::text( 'visual_density.dense', 'zh' ), $by_prop['visual_density'] );
		$this->assertSame( Dictionary::text( 'repeat_behavior.flowing', 'zh' ), $by_prop['repeat_behavior'] );
		$this->assertSame( Dictionary::text( 'best_fit.decorative-screening', 'zh' ), $by_prop['best_fit'] );
		$this->assertSame( 'https://metal-divider.com/zh/inquiry/', $thing['potentialAction']['target']['urlTemplate'] );

		$this->assertSame( '首页', $breadcrumb['itemListElement'][0]['name'] );
		$this->assertSame( 'https://metal-divider.com/zh/', $breadcrumb['itemListElement'][0]['item'] );
		$this->assertSame( '图案库', $breadcrumb['itemListElement'][1]['name'] );
		$this->assertSame( 'https://metal-divider.com/zh/patterns/', $breadcrumb['itemListElement'][1]['item'] );
	}

	/**
	 * Series archive pages (`is_tax('product_cat')`) emit a single unified `@graph`
	 * containing `Organization` + `WebSite` + `["CollectionPage", "WebPage"]` (with
	 * `ItemList` `mainEntity`) + 3-level `BreadcrumbList`, with zero `Product` nodes.
	 */
	public function test_unified_graph_on_series_archive_emits_collection_page_item_list(): void {
		$term              = new \WP_Term( new \stdClass() );
		$term->term_id     = 14;
		$term->taxonomy    = 'product_cat';
		$term->name        = 'Geometric';
		$term->description = 'Architectural geometric stainless steel screen patterns.';

		$p1     = new \WP_Post( new \stdClass() );
		$p1->ID = 41;
		$p2     = new \WP_Post( new \stdClass() );
		$p2->ID = 42;
		$query  = new \WP_Query();
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- WordPress main query global double.
		$query->posts        = array( $p1, $p2 );
		$GLOBALS['wp_query'] = $query;

		WP_Mock::userFunction( 'is_singular' )->with( 'product' )->andReturn( false );
		WP_Mock::userFunction( 'is_tax' )->with( 'product_cat' )->andReturn( true );
		WP_Mock::userFunction( 'get_queried_object' )->andReturn( $term );
		WP_Mock::userFunction( 'get_term_link' )->with( $term )->andReturn( 'https://metal-divider.com/pattern-category/pattern-geometric/' );
		WP_Mock::userFunction( 'get_term_meta' )->andReturn( '' );
		WP_Mock::passthruFunction( 'wp_strip_all_tags' );
		WP_Mock::userFunction( 'get_permalink' )->andReturnUsing(
			static fn( int $id ): string => 'https://metal-divider.com/pattern/p-' . $id . '/'
		);
		WP_Mock::userFunction( 'get_the_title' )->andReturnUsing(
			static fn( int $id ): string => 'Pattern ' . $id . ' | MetalDivider'
		);
		WP_Mock::userFunction( 'wp_json_encode' )->andReturnUsing(
			static fn( $data, $flags = 0 ) => (string) json_encode( $data, $flags )
		);

		ob_start();
		( new SchemaFilters() )->unified_graph();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( '<script type="application/ld+json" id="md-schema-graph">', $html );
		$this->assertStringNotContainsString( '"Product"', $html );
		$this->assertStringNotContainsString( '"ProductGroup"', $html );

		$this->assertSame( 1, preg_match( '#<script type="application/ld\+json" id="md-schema-graph">(.*?)</script>#s', $html, $m ) );
		$doc = json_decode( $m[1] ?? '', true );
		$this->assertCount( 4, $doc['@graph'] );

		list( $org, $website, $collection, $breadcrumb ) = $doc['@graph'];
		$this->assertSame( 'Organization', $org['@type'] );
		$this->assertSame( 'WebSite', $website['@type'] );
		$this->assertSame( array( 'CollectionPage', 'WebPage' ), $collection['@type'] );
		$this->assertSame( 'ItemList', $collection['mainEntity']['@type'] );
		$this->assertSame( 2, $collection['mainEntity']['numberOfItems'] );
		$this->assertSame( 'Pattern 41', $collection['mainEntity']['itemListElement'][0]['name'] );
		$this->assertSame( 'https://metal-divider.com/pattern/p-42/', $collection['mainEntity']['itemListElement'][1]['url'] );

		$this->assertSame( 'BreadcrumbList', $breadcrumb['@type'] );
		$this->assertCount( 3, $breadcrumb['itemListElement'] );
		$this->assertSame( 'Home', $breadcrumb['itemListElement'][0]['name'] );
		$this->assertSame( 'Patterns', $breadcrumb['itemListElement'][1]['name'] );
		$this->assertSame( 'Geometric', $breadcrumb['itemListElement'][2]['name'] );
	}

	/**
	 * The article's author and publisher are the one Organization
	 * entity, by reference (spec 22 S6).
	 */
	public function test_article_references_the_organization(): void {
		$json = ( new SchemaFilters() )->article(
			array(
				'@type'     => 'BlogPosting',
				'publisher' => array(
					'@type' => 'Organization',
					'name'  => 'MetalDivider',
				),
			)
		);
		$this->assertSame( array( '@id' => 'https://metal-divider.com/#organization' ), $json['author'] );
		$this->assertSame( array( '@id' => 'https://metal-divider.com/#organization' ), $json['publisher'] );
	}

	/**
	 * Pattern pages carry the replica's two-level trail — Home, then
	 * the pattern — whatever SEOPress walked in between (the shop
	 * base, the series term).
	 */
	public function test_crumbs_pattern_page_is_two_level(): void {
		WP_Mock::userFunction( 'is_singular' )->andReturn( true );
		$this->assertSame(
			array(
				array( 'Home', 'https://metal-divider.com/' ),
				array( "Timothy's Vine", 'https://metal-divider.com/pattern/timothys-vine/' ),
			),
			( new SchemaFilters() )->crumbs(
				array(
					array( 'Home', 'https://metal-divider.com/' ),
					array( 'Shop', 'https://metal-divider.com/shop/' ),
					array( 'Organic', 'https://metal-divider.com/collections/pattern-organic/' ),
					array( "Timothy's Vine", 'https://metal-divider.com/pattern/timothys-vine/' ),
				)
			)
		);
	}

	/**
	 * Content pages carry the same two-level shape (the /pages shell
	 * is a URL prefix, not a trail level).
	 */
	public function test_crumbs_content_page_is_two_level(): void {
		WP_Mock::userFunction( 'is_singular' )->andReturn( false );
		WP_Mock::userFunction( 'is_page' )->andReturn( true );
		$this->assertSame(
			array(
				array( 'Home', 'https://metal-divider.com/' ),
				array( 'FAQs & Downloads', 'https://metal-divider.com/faqs/' ),
			),
			( new SchemaFilters() )->crumbs(
				array(
					array( 'Home', 'https://metal-divider.com/' ),
					array( 'Pages', 'https://metal-divider.com/pages/' ),
					array( 'FAQs & Downloads', 'https://metal-divider.com/faqs/' ),
				)
			)
		);
	}

	/**
	 * The final title collapses the doubled and trailing spaces the
	 * empty pagination variable leaves behind (T13's dedup suffix).
	 */
	public function test_title_collapses_the_pagination_whitespace(): void {
		$filters = new SchemaFilters();
		$this->assertSame( 'Organic — MetalDivider', $filters->title( 'Organic  — MetalDivider' ) );
		$this->assertSame( 'Pattern Library — Laser Cut Metal Screen Patterns', $filters->title( 'Pattern Library — Laser Cut Metal Screen Patterns ' ) );
		$this->assertSame( 'Pattern Library — Laser Cut Metal Screen Patterns 2', $filters->title( 'Pattern Library — Laser Cut Metal Screen Patterns 2' ) );
	}

	/**
	 * Blog posts and series archives keep SEOPress's own shape (Home
	 * > Blog > Article, Home > Series).
	 */
	public function test_crumbs_leave_posts_and_archives_alone(): void {
		WP_Mock::userFunction( 'is_singular' )->andReturn( false );
		WP_Mock::userFunction( 'is_page' )->andReturn( false );
		$filters = new SchemaFilters();
		$trail   = array(
			array( 'Home', 'https://metal-divider.com/' ),
			array( 'Blog', 'https://metal-divider.com/blog/' ),
			array( 'Article', 'https://metal-divider.com/blog/article/' ),
		);
		$this->assertSame( $trail, $filters->crumbs( $trail ) );
		$this->assertSame( array(), $filters->crumbs( array() ) );
	}

	/**
	 * Verifies title() and og_title() decode residual numeric and double-escaped entities
	 * such as `&#038;`, `&amp;#038;`, and `&#8217;`.
	 */
	public function test_title_decodes_residual_numeric_and_double_escaped_entities(): void {
		$filters = new SchemaFilters();

		$this->assertSame(
			'Laser-Cut & Geometric Metal Screens — MetalDivider',
			$filters->title( 'Laser-Cut &#038; Geometric Metal Screens — MetalDivider' )
		);
		$this->assertSame(
			'FAQs & Downloads — MetalDivider',
			$filters->title( 'FAQs &amp;#038; Downloads — MetalDivider' )
		);
		$this->assertSame(
			'Timothy’s Vine — MetalDivider',
			$filters->title( 'Timothy&#8217;s Vine — MetalDivider' )
		);
		$this->assertSame(
			'<meta property="og:title" content="FAQs &amp; Downloads — MetalDivider">',
			$filters->og_title( '<meta property="og:title" content="FAQs &amp;#038; Downloads — MetalDivider">' )
		);
	}

	/**
	 * Verifies non-English front page and pattern catalog archive return localized
	 * `<title>`, `<meta description>`, `og:title`, and `og:description` (including pagination).
	 */
	public function test_non_english_home_and_shop_seo_titles_descriptions_and_og_tags(): void {
		WP_Mock::userFunction( 'is_admin' )->zeroOrMoreTimes()->andReturn( false );
		WP_Mock::userFunction( 'wp_doing_ajax' )->zeroOrMoreTimes()->andReturn( false );
		WP_Mock::userFunction( 'wp_doing_cron' )->zeroOrMoreTimes()->andReturn( false );

		$is_front    = true;
		$is_shop     = false;
		$this->paged = 1;

		WP_Mock::userFunction( 'is_front_page' )->andReturnUsing(
			static function () use ( &$is_front ): bool {
				return $is_front;
			}
		);
		WP_Mock::userFunction( 'is_search' )->andReturn( false );
		WP_Mock::userFunction( 'is_shop' )->andReturnUsing(
			static function () use ( &$is_shop ): bool {
				return $is_shop;
			}
		);
		WP_Mock::userFunction( 'is_post_type_archive' )->andReturn( false );

		$filters = new SchemaFilters();
		Languages::force_for_tests( 'zh' );

		// 1. Chinese front page.
		$this->assertSame(
			Dictionary::text( 'seo_home_title', 'zh' ),
			$filters->title( 'Laser-Cut Stainless Steel Metal Screen Patterns — MetalDivider' )
		);
		$this->assertSame(
			Dictionary::text( 'seo_home_desc', 'zh' ),
			$filters->description( '146 laser-cut stainless steel screen patterns...' )
		);
		$this->assertSame(
			'<meta property="og:title" content="' . Dictionary::text( 'seo_home_title', 'zh' ) . '">',
			$filters->og_title( '<meta property="og:title" content="Laser-Cut Stainless Steel Metal Screen Patterns — MetalDivider">' )
		);
		$this->assertSame(
			'<meta property="og:description" content="' . Dictionary::text( 'seo_home_desc', 'zh' ) . '">',
			$filters->og_desc( '<meta property="og:description" content="English desc">' )
		);

		// 2. Chinese pattern catalog archive (page 1 & page 2).
		$is_front = false;
		$is_shop  = true;
		$this->assertSame(
			Dictionary::text( 'seo_shop_title', 'zh' ),
			$filters->title( 'Pattern Library — Laser Cut Metal Screen Patterns' )
		);
		$this->assertSame(
			Dictionary::text( 'seo_shop_desc', 'zh' ),
			$filters->description( 'Browse all 146 laser-cut stainless steel screen patterns...' )
		);

		$this->paged = 2;
		$this->assertSame(
			'146 款激光切割不锈钢屏风图案库 — 第 2 页 — MetalDivider',
			$filters->title( '146 Laser-Cut Stainless Screen Patterns — MetalDivider' )
		);
	}

	/**
	 * Verifies crumbs() localizes Home and replaces WooCommerce Shop ("商店" / "Shop" / "Tienda")
	 * with the localized pattern library label across languages.
	 */
	public function test_crumbs_localizes_home_and_replaces_woocommerce_shop_across_languages(): void {
		WP_Mock::userFunction( 'is_singular' )->andReturn( false );
		WP_Mock::userFunction( 'is_page' )->andReturn( false );
		WP_Mock::userFunction( 'get_option' )->zeroOrMoreTimes()->with( 'home' )->andReturn( 'https://metal-divider.com' );

		$filters = new SchemaFilters();

		// Chinese pattern catalog trail: Home -> 首页, 商店 -> 图案库.
		Languages::force_for_tests( 'zh' );
		$zh_crumbs = $filters->crumbs(
			array(
				array( 'Home', 'https://metal-divider.com/' ),
				array( '商店', 'https://metal-divider.com/zh/patterns/' ),
			)
		);
		$this->assertSame(
			array(
				array( '首页', 'https://metal-divider.com/zh/' ),
				array( '图案库', 'https://metal-divider.com/zh/patterns/' ),
			),
			$zh_crumbs
		);

		// Arabic series archive trail: Home -> الرئيسية, المتجر -> مكتبة الأنماط.
		Languages::force_for_tests( 'ar' );
		$ar_crumbs = $filters->crumbs(
			array(
				array( 'Home', 'https://metal-divider.com/' ),
				array( 'المتجر', 'https://metal-divider.com/patterns/' ),
				array( 'هندسي', 'https://metal-divider.com/ar/pattern-category/pattern-geometric-ar/' ),
			)
		);
		$this->assertSame(
			array(
				array( 'الرئيسية', 'https://metal-divider.com/ar/' ),
				array( 'مكتبة الأنماط', 'https://metal-divider.com/ar/patterns/' ),
				array( 'هندسي', 'https://metal-divider.com/ar/pattern-category/pattern-geometric-ar/' ),
			),
			$ar_crumbs
		);
	}

	/**
	 * Verifies paginated title formatting produces `— Page N — MetalDivider` without double brand suffixes
	 * and breadcrumb URLs always end with a canonical trailing slash (preventing `/patterns/page/2` 301s).
	 */
	public function test_paginated_title_separator_and_breadcrumb_trailing_slash(): void {
		$this->assertSame(
			'146 Laser-Cut Metal Screen Patterns — Page 2 — MetalDivider',
			SchemaFilters::format_paginated_title( '146 Laser-Cut Metal Screen Patterns — MetalDivider', 2, 'en' )
		);
		$this->assertSame(
			'Geometric Stainless Steel Metal Screen Patterns — Page 3 — MetalDivider',
			SchemaFilters::format_paginated_title( 'Geometric Stainless Steel Metal Screen Patterns — MetalDivider', 3, 'en' )
		);
		// Idempotent when already formatted.
		$this->assertSame(
			'146 Laser-Cut Metal Screen Patterns — Page 2 — MetalDivider',
			SchemaFilters::format_paginated_title( '146 Laser-Cut Metal Screen Patterns — Page 2 — MetalDivider', 2, 'en' )
		);

		WP_Mock::userFunction( 'is_singular' )->andReturn( false );
		WP_Mock::userFunction( 'is_page' )->andReturn( false );
		$filters = new SchemaFilters();
		$crumbs  = $filters->crumbs(
			array(
				array( 'Home', 'https://metal-divider.com' ),
				array( 'Patterns', 'https://metal-divider.com/patterns/page/2' ),
			)
		);
		$this->assertSame( 'https://metal-divider.com/', $crumbs[0][1] );
		$this->assertSame( 'https://metal-divider.com/patterns/page/2/', $crumbs[1][1] );
	}

	/**
	 * Verifies paginated meta description formatting, Open Graph type normalization,
	 * and localized `/blog/` (`is_home()`) title/description overrides.
	 */
	public function test_paginated_descriptions_og_type_and_localized_blog_titles(): void {
		$this->assertSame(
			'Page 2 — Browse 146 custom 304/316 stainless steel screen patterns.',
			SchemaFilters::format_paginated_description( 'Browse 146 custom 304/316 stainless steel screen patterns.', 2, 'en' )
		);
		$this->assertSame(
			'Seite 3 — Entdecken Sie 146 Muster.',
			SchemaFilters::format_paginated_description( 'Entdecken Sie 146 Muster.', 3, 'de' )
		);
		// Strictly idempotent.
		$this->assertSame(
			'Seite 3 — Entdecken Sie 146 Muster.',
			SchemaFilters::format_paginated_description( 'Seite 3 — Entdecken Sie 146 Muster.', 3, 'de' )
		);

		$filters = new SchemaFilters();
		$this->assertSame(
			'<meta property="og:type" content="website">',
			$filters->og_type( '<meta property="og:type" content="product">' )
		);
		$this->assertSame(
			'<meta property="og:type" content="website">',
			$filters->og_type( '<meta property="og:type" content="object">' )
		);
		$this->assertSame(
			'<meta property="og:type" content="article">',
			$filters->og_type( '<meta property="og:type" content="article">' )
		);

		$titles = array();
		foreach ( Languages::ALL as $lang ) {
			$titles[] = Dictionary::text( 'seo_blog_title', $lang );
		}
		$this->assertCount( 9, array_unique( $titles ), 'all 9 languages carry distinct localized journal titles' );

		$home_graph = $filters->build_home_graph();
		$this->assertSame( 'https://schema.org', $home_graph['@context'] );
		$this->assertCount( 3, $home_graph['@graph'] );
		$this->assertSame( 'WebPage', $home_graph['@graph'][0]['@type'] );
		$this->assertSame( 'Service', $home_graph['@graph'][1]['@type'] );
		$this->assertSame( 'ItemList', $home_graph['@graph'][2]['@type'] );
		$this->assertSame( 8, $home_graph['@graph'][2]['numberOfItems'] );
		$this->assertArrayNotHasKey( 'offers', $home_graph['@graph'][1] );
	}
}
