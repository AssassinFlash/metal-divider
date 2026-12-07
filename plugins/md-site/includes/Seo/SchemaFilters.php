<?php
/**
 * The schema filters: what SEOPress's builders cannot express.
 *
 * @package MetalDivider\Site\Seo
 */

declare( strict_types = 1 );

namespace MetalDivider\Site\Seo;

/**
 * The data-assembly hooks of the SEO plane (spec 22 §3, ticket #34). The
 * builders own every field they can map — these hooks converge the
 * WebSite and Organization blocks onto single global root-domain
 * entities (without a disallowed SearchAction), attach the
 * Organization's 512w logo and two contact points, complete the
 * Product's material / ACF properties / QuoteAction and gallery, attach
 * the article's publisher reference, shape the breadcrumb trails (the
 * pixel-gate replica's two-level trails, not SEOPress's four-level
 * defaults), and normalize title whitespace and entities.
 * Values still come from the site's data — nothing here invents a fact.
 */
final class SchemaFilters {

	/**
	 * The site-wide material wording (owner ruling 2026-10-24
	 * revision 6 — the same constant the spec bar renders).
	 */
	private const MATERIAL = 'Stainless Steel (304 / 316)';

	/**
	 * Canonical Foshan direct-factory Organization identity constants.
	 */
	private const ORG_NAME        = 'Metal Divider';
	private const ORG_ALT_NAME    = 'MetalDivider';
	private const ORG_DESCRIPTION = 'Direct architectural 304 / 316 stainless steel decorative screen and custom metalwork factory in Foshan, Guangdong, China.';
	private const ORG_EMAIL       = 'info@metal-divider.com';
	private const ORG_PHONE       = '+8613068660419';

	/** Official public factory profile. */
	public const FACEBOOK = 'https://www.facebook.com/stainlesssteeleverywhere';

	/**
	 * The nine languages supported across the Organization's ContactPoints.
	 *
	 * @var list<string>
	 */
	private const ORG_LANGUAGES = array(
		'English',
		'Chinese',
		'Spanish',
		'Portuguese',
		'German',
		'French',
		'Arabic',
		'Indonesian',
		'Vietnamese',
	);

	/**
	 * The ACF specification keys carried as Schema.org `Thing.identifier`
	 * `PropertyValue` entries on pattern pages (`open_area` is handled
	 * separately so missing values emit localized `On request`).
	 *
	 * @var array<string, string>
	 */
	private const ENUM_PROPERTIES = array(
		'visual_density'  => 'Visual density',
		'repeat_behavior' => 'Repeat behavior',
		'best_fit'        => 'Best fit',
	);

	/**
	 * Adds the filters and actions. Locks out WooCommerce and SEOPress retail
	 * `Product` / `OnlineStore` structured data, suppresses split SEOPress
	 * breadcrumb JSON-LD on pattern and series pages, and prints a single
	 * acyclic `@graph` (`#md-schema-graph`) on those routes.
	 */
	public function register(): void {
		add_filter( 'seopress_schemas_website', array( $this, 'website' ) );
		add_filter( 'seopress_get_json_data_organization', array( $this, 'organization' ) );
		add_filter( 'seopress_schemas_auto_article_json', array( $this, 'article' ) );
		add_filter( 'seopress_schemas_auto_product_html', '__return_empty_string' );
		add_filter( 'woocommerce_structured_data_product', '__return_false' );
		add_filter( 'woocommerce_structured_data_online_store', '__return_false' );
		add_filter( 'woocommerce_structured_data_type_for_page', array( $this, 'strip_retail_wc_types' ) );
		add_filter( 'seopress_pro_breadcrumbs_crumbs', array( $this, 'crumbs' ) );
		add_filter( 'seopress_titles_title', array( $this, 'title' ) );
		add_filter( 'seopress_titles_desc', array( $this, 'description' ) );
		add_filter( 'seopress_social_og_type', array( $this, 'og_type' ) );
		add_filter( 'seopress_social_og_title', array( $this, 'og_title' ) );
		add_filter( 'seopress_social_og_desc', array( $this, 'og_desc' ) );
		add_filter( 'seopress_social_og_thumb', array( $this, 'og_thumb' ) );
		add_filter( 'seopress_social_twitter_card_thumb', array( $this, 'twitter_thumb' ) );
		add_filter( 'pre_get_document_title', array( $this, 'title' ), 20 );
		add_filter( 'seopress_pro_breadcrumbs_json_remove_home', '__return_false' );

		add_action( 'wp_head', array( $this, 'suppress_split_breadcrumbs_json' ), 1 );
		add_action( 'wp_head', array( $this, 'unified_graph' ), 99 );

		// The catalogue is a page listing 146 patterns, and no SEOPress builder
		// emits an ItemList for a page: its CollectionPage is a WooCommerce
		// archive, which /patterns/ needs its own ItemList for.
		add_action( 'wp_head', array( $this, 'catalog_item_list' ), 99 );
		add_action( 'wp_head', array( $this, 'localized_faq_schema' ), 99 );
		add_action( 'wp_head', array( $this, 'post_faq_schema' ), 99 );
	}

	/**
	 * Strips WooCommerce retail structured-data entity types (`product` and
	 * `onlinestore`) so WooCommerce core never emits a retail Product node.
	 *
	 * @param array<int, string> $types Structured data types WooCommerce plans to emit.
	 * @return list<string> Filtered types without retail entities.
	 */
	public function strip_retail_wc_types( array $types ): array {
		return array_values(
			array_filter(
				$types,
				static fn( string $type ): bool => ! in_array( strtolower( $type ), array( 'product', 'onlinestore' ), true )
			)
		);
	}

	/**
	 * Unhooks SEOPress PRO's standalone breadcrumb JSON-LD on pattern single pages
	 * and series archive pages so each route prints exactly one unified `@graph`
	 * `<script type="application/ld+json" id="md-schema-graph">` block.
	 */
	public function suppress_split_breadcrumbs_json(): void {
		$is_pattern = \function_exists( 'is_singular' ) && \is_singular( 'product' );
		$is_series  = \function_exists( 'is_tax' ) && \is_tax( 'product_cat' );
		if ( ! $is_pattern && ! $is_series ) {
			return;
		}
		if ( \function_exists( 'remove_action' ) ) {
			\remove_action( 'wp_head', 'seopress_jsonld_breadcrumbs', 2 );
		}
	}

	/**
	 * Emits a single unified acyclic JSON-LD `@graph` (`#md-schema-graph`) on
	 * pattern single pages (`is_singular('product')`) and series archive pages
	 * (`is_tax('product_cat')`).
	 */
	public function unified_graph(): void {
		$graph = array();

		if ( \function_exists( 'is_singular' ) && \is_singular( 'product' ) ) {
			$post_id = \function_exists( 'get_queried_object_id' ) ? (int) \get_queried_object_id() : 0;
			if ( $post_id <= 0 && \function_exists( 'get_the_ID' ) ) {
				$post_id = (int) \get_the_ID();
			}
			if ( $post_id > 0 ) {
				$graph = $this->build_pattern_graph( $post_id );
			}
		} elseif ( \function_exists( 'is_tax' ) && \is_tax( 'product_cat' ) ) {
			$term = \function_exists( 'get_queried_object' ) ? \get_queried_object() : null;
			if ( $term instanceof \WP_Term ) {
				$graph = $this->build_series_graph( $term );
			}
		} elseif ( \function_exists( 'is_front_page' ) && \is_front_page() ) {
			$graph = $this->build_home_graph();
		} elseif ( \function_exists( 'is_page' ) && \is_page() ) {
			$post_id = \function_exists( 'get_queried_object_id' ) ? (int) \get_queried_object_id() : 0;
			if ( $post_id > 0 ) {
				$graph = $this->build_commercial_page_graph( $post_id );
			}
		}

		if ( array() === $graph ) {
			return;
		}

		echo "\n<script type=\"application/ld+json\" id=\"md-schema-graph\">" . (string) \wp_json_encode( $graph, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_json_encode output inside a script tag.
	}

	/**
	 * The catalogue's ItemList: the patterns the page actually renders.
	 *
	 * Reads the main query — the one `Catalog::filter_query()` shapes with the
	 * 24-per-page pager, the search term and the sort — so the list and the
	 * grid cannot disagree. A fixed "first 24 by title" query (the first
	 * version) described page one on every page: page 2+ carried the same
	 * items, and a search or a sort carried the unfiltered set, which is a
	 * false statement about the visible list on exactly the pages the robots
	 * rules mark noindex. When the main query has no posts this prints nothing:
	 * an empty result set must not be padded from elsewhere.
	 *
	 * The fixed query remains as the fallback for a runtime with no main query
	 * (a test, a headless render before `wp()`), so the block is still
	 * assembled where no loop exists. Item urls are the patterns' own
	 * permalinks; the order is the page's order.
	 */
	public function catalog_item_list(): void {
		// `/patterns/` is WooCommerce's product archive, not a page: its body class
		// is `post-type-archive-product woocommerce-shop`. `is_page('shop')` is
		// therefore always false here, which is why the first version emitted
		// nothing and the page still had a single JSON-LD block.
		$is_catalog = \function_exists( 'is_shop' ) ? \is_shop() : \is_post_type_archive( 'product' );
		if ( ! $is_catalog ) {
			return;
		}

		$query    = isset( $GLOBALS['wp_query'] ) && $GLOBALS['wp_query'] instanceof \WP_Query ? $GLOBALS['wp_query'] : null;
		$products = array();
		if ( null !== $query ) {
			$posts = is_array( $query->posts ) ? $query->posts : array();
			foreach ( $posts as $post ) {
				$product_id = is_object( $post ) ? (int) $post->ID : (int) $post;
				if ( $product_id > 0 ) {
					$products[] = $product_id;
				}
			}
			if ( array() === $products ) {
				return;
			}
		} else {
			$products = \get_posts(
				array(
					'post_type'      => 'product',
					'post_status'    => 'publish',
					'posts_per_page' => 24,
					'orderby'        => 'title',
					'order'          => 'ASC',
					'fields'         => 'ids',
				)
			);
			if ( array() === $products ) {
				return;
			}
		}
		$items    = array();
		$position = 0;
		foreach ( $products as $product_id ) {
			++$position;
			$items[] = array(
				'@type'    => 'ListItem',
				'position' => $position,
				'url'      => (string) \get_permalink( (int) $product_id ),
				'name'     => (string) \get_the_title( (int) $product_id ),
			);
		}
		// `numberOfItems` is the size of the list this page renders, not the
		// catalogue total: schema.org defines it as the number of items in the
		// list, and claiming 146 while listing 24 would be a false statement
		// about the markup. The total is already visible on the page.
		$schema = array(
			'@context'        => 'https://schema.org',
			'@type'           => 'ItemList',
			'name'            => \MetalDivider\Site\I18n\Dictionary::text( 'item_list_name' ),
			'numberOfItems'   => \count( $items ),
			'itemListOrder'   => 'https://schema.org/ItemListOrderAscending',
			'itemListElement' => $items,
		);
		echo "\n<script type=\"application/ld+json\">" . \wp_json_encode( $schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_json_encode output inside a script tag.
	}

	/**
	 * The WebSite block: converges to one global singleton entity at the root
	 * domain across all WPML languages and removes SearchAction because `/?s=`
	 * is disallowed in robots.txt.
	 *
	 * @param array<string, mixed> $schema The WebSite schema.
	 * @return array<string, mixed> The converged WebSite schema without SearchAction.
	 */
	public function website( array $schema ): array {
		$lang                  = \MetalDivider\Site\I18n\Languages::current();
		$all_langs             = \MetalDivider\Site\I18n\Languages::all();
		$schema['@id']         = $this->entity_id( 'website' );
		$schema['url']         = $this->root_home_url();
		$schema['name']        = 'MetalDivider';
		$schema['description'] = \MetalDivider\Site\I18n\Dictionary::text( 'seo_home_desc', $lang );
		$schema['inLanguage']  = $all_langs[ $lang ]['hreflang'] ?? 'en';
		$schema['publisher']   = array( '@id' => $this->entity_id( 'organization' ) );

		$alternate = isset( $schema['alternateName'] ) && is_string( $schema['alternateName'] ) ? trim( $schema['alternateName'] ) : '';
		if (
			'' === $alternate
			|| 0 === strcasecmp( $alternate, 'MetalDivider' )
			|| 1 === preg_match( '#^(?:https?://)?(?:www\.)?[a-z0-9-]+(?:\.[a-z0-9-]+)+/?$#i', $alternate )
		) {
			$schema['alternateName'] = 'Metal Divider';
		} else {
			$schema['alternateName'] = $alternate;
		}

		unset( $schema['potentialAction'] );
		return $schema;
	}

	/**
	 * The Organization block: converges to one global singleton Foshan direct
	 * factory entity at the root domain across all WPML languages, upgrades any
	 * empty or 240w logo to the 512×512 PNG brand mark over https, attaches the
	 * PostalAddress and both official ContactPoints, links the verified factory profile, and
	 * removes top-level `telephone`.
	 *
	 * @param array<string, mixed> $schema The incoming Organization schema.
	 * @return array<string, mixed> The converged Organization schema.
	 */
	public function organization( array $schema ): array {
		return $this->build_organization_node( $schema );
	}

	/**
	 * Builds the canonical Foshan direct-factory `Organization` node reused by
	 * both SEOPress's front-page filter and `unified_graph()`.
	 *
	 * @param array<string, mixed> $schema Optional existing Organization fields to merge over.
	 * @return array<string, mixed> Complete clean Organization node.
	 */
	public function build_organization_node( array $schema = array() ): array {
		$schema['@type']         = 'Organization';
		$schema['@id']           = $this->entity_id( 'organization' );
		$schema['url']           = $this->root_home_url();
		$schema['name']          = self::ORG_NAME;
		$schema['alternateName'] = self::ORG_ALT_NAME;
		$schema['description']   = self::ORG_DESCRIPTION;
		$schema['address']       = array(
			'@type'           => 'PostalAddress',
			'addressLocality' => 'Foshan',
			'addressRegion'   => 'Guangdong',
			'addressCountry'  => 'CN',
		);

		$email = '';
		$phone = '';
		if ( function_exists( 'seopress_get_service' ) ) {
			$social = seopress_get_service( 'SocialOption' );
			if ( is_object( $social ) && method_exists( $social, 'getSocialKnowledgeEmail' ) ) {
				$email = trim( (string) $social->getSocialKnowledgeEmail() );
			}
			if ( is_object( $social ) && method_exists( $social, 'getSocialKnowledgePhone' ) ) {
				$phone = trim( (string) $social->getSocialKnowledgePhone() );
			}
		}
		if ( '' === $email ) {
			$email = self::ORG_EMAIL;
		}
		if ( '' === $phone ) {
			$phone = self::ORG_PHONE;
		}

		$schema['email']     = $email;
		$schema['telephone'] = $phone;

		$schema['contactPoint'] = array(
			array(
				'@type'             => 'ContactPoint',
				'contactType'       => 'sales',
				'email'             => $email,
				'availableLanguage' => self::ORG_LANGUAGES,
			),
			array(
				'@type'             => 'ContactPoint',
				'contactType'       => 'WhatsApp',
				'telephone'         => $phone,
				'availableLanguage' => self::ORG_LANGUAGES,
			),
		);

		$schema['sameAs'] = $this->same_as();

		// Upgrade an empty or legacy 240w logo to the native 512×512 PNG brand
		// mark and force https on all URL fields so structured data never emits
		// http or an undersized 240w image.
		$schema['logo'] = $this->normalize_logo( $schema['logo'] ?? null );

		return $schema;
	}

	/**
	 * Builds the canonical root `WebSite` node referenced inside `unified_graph()`.
	 *
	 * @return array<string, mixed> Root WebSite node.
	 */
	private function build_website_node(): array {
		return array(
			'@type'         => 'WebSite',
			'@id'           => $this->entity_id( 'website' ),
			'name'          => self::ORG_NAME,
			'alternateName' => self::ORG_ALT_NAME,
			'url'           => $this->root_home_url(),
			'publisher'     => array( '@id' => $this->entity_id( 'organization' ) ),
		);
	}

	/**
	 * Verified public third-party directory and profile URLs for Organization.sameAs.
	 *
	 * @return list<string>
	 */
	private function same_as(): array {
		return array( self::FACEBOOK );
	}

	/**
	 * The canonical 512×512 PNG brand mark URL over https on the root origin.
	 *
	 * @return string The absolute https URL to the 512w logo asset.
	 */
	private function brand_logo_url(): string {
		$relative = 'assets/brand/metal-divider-icon-512.png';
		$root     = \defined( 'WP_PLUGIN_DIR' ) ? WP_PLUGIN_DIR . '/md-site' : '';
		if ( '' !== $root && \is_readable( $root . '/' . $relative ) ) {
			$url = (string) \plugins_url( $relative, $root . '/md-site.php' );
			if ( '' !== $url ) {
				$https = $this->https( $url );
				return is_string( $https ) ? $https : $url;
			}
		}
		$fallback = \rtrim( $this->root_home_url(), '/' ) . '/wp-content/plugins/md-site/' . $relative;
		$https    = $this->https( $fallback );
		return is_string( $https ) ? $https : $fallback;
	}

	/**
	 * Normalizes the Organization logo value: upgrades an empty value or the
	 * legacy 240w asset to the 512×512 PNG brand mark and forces https on all
	 * URL fields.
	 *
	 * @param mixed $value The incoming logo field (string, ImageObject array, or empty).
	 * @return mixed The normalized logo value over https.
	 */
	private function normalize_logo( $value ) {
		$canonical = $this->brand_logo_url();
		if ( null === $value || '' === $value || array() === $value ) {
			return $canonical;
		}
		if ( is_string( $value ) ) {
			$trimmed = trim( $value );
			if ( '' === $trimmed || str_contains( $trimmed, 'metal-divider-logo-240w.webp' ) ) {
				return $canonical;
			}
			return $this->https( $trimmed );
		}
		if ( is_array( $value ) ) {
			$upgraded = false;
			$has_url  = false;
			foreach ( array( 'url', 'contentUrl' ) as $key ) {
				if ( ! isset( $value[ $key ] ) || ! is_string( $value[ $key ] ) ) {
					continue;
				}
				$trimmed = trim( $value[ $key ] );
				if ( '' === $trimmed || str_contains( $trimmed, 'metal-divider-logo-240w.webp' ) ) {
					$value[ $key ] = $canonical;
					$upgraded      = true;
					$has_url       = true;
				} else {
					$has_url = true;
				}
			}
			if ( isset( $value['@id'] ) && is_string( $value['@id'] ) ) {
				$trimmed_id = trim( $value['@id'] );
				if ( str_contains( $trimmed_id, 'metal-divider-logo-240w.webp' ) ) {
					$value['@id'] = $canonical;
					$upgraded     = true;
				}
			}
			if ( ! $has_url ) {
				$value['url'] = $canonical;
				$upgraded     = true;
			}
			if ( $upgraded ) {
				if ( array_key_exists( 'width', $value ) ) {
					$value['width'] = 512;
				}
				if ( array_key_exists( 'height', $value ) ) {
					$value['height'] = 512;
				}
			}
			return $this->https( $value );
		}
		return $canonical;
	}

	/**
	 * An image value forced onto https.
	 *
	 * SEOPress emits the logo either as a URL string or as an ImageObject
	 * (url / contentUrl / @id); both shapes are normalized, anything else is
	 * returned untouched.
	 *
	 * @param mixed $value The logo value.
	 * @return mixed The same shape, with an https scheme on its URL fields.
	 */
	private function https( $value ) {
		if ( is_string( $value ) ) {
			return (string) \preg_replace( '#^http://#i', 'https://', $value );
		}
		if ( is_array( $value ) ) {
			foreach ( array( 'url', 'contentUrl', '@id' ) as $key ) {
				if ( isset( $value[ $key ] ) && is_string( $value[ $key ] ) ) {
					$value[ $key ] = (string) \preg_replace( '#^http://#i', 'https://', $value[ $key ] );
				}
			}
		}
		return $value;
	}

	/**
	 * Builds the 5-node acyclic JSON-LD `@graph` for a single pattern page:
	 * `Organization` + `WebSite` + `["ItemPage", "WebPage"]` + `Thing` + `BreadcrumbList`.
	 *
	 * Strictly conforms to Schema.org `Thing` domain/range rules:
	 * - `Thing.mainEntityOfPage` is the plain canonical URL string (never an `@id`
	 *   reference back to `#webpage`, keeping the graph strictly acyclic).
	 * - Zero `Product` or `ProductGroup` types and zero Product-only top-level keys
	 *   (`offers`, `price`, `sku`, `brand`, `material`, `category`, `additionalProperty`).
	 * - All pattern facts are carried inside `Thing.identifier` (`PropertyValue[]`)
	 *   alongside `Thing.potentialAction` (`QuoteAction`).
	 *
	 * @param int $post_id Pattern post ID.
	 * @return array<string, mixed> Complete `@graph` document, or empty array when permalink is absent.
	 */
	public function build_pattern_graph( int $post_id ): array {
		$url = (string) \get_permalink( $post_id );
		if ( '' === $url ) {
			return array();
		}

		$lang        = \MetalDivider\Site\I18n\Languages::current();
		$all_langs   = \MetalDivider\Site\I18n\Languages::all();
		$in_language = $all_langs[ $lang ]['hreflang'] ?? 'en';

		$raw_title  = (string) \get_the_title( $post_id );
		$clean_name = LlmsTxt::sanitize_label( $raw_title );
		if ( '' === $clean_name ) {
			$clean_name = trim( self::decode_title_entities( wp_strip_all_tags( $raw_title ) ) );
		}

		$seo_title  = (string) \get_post_meta( $post_id, '_seopress_titles_title', true );
		$page_title = '' !== trim( $seo_title ) && ! str_contains( $seo_title, '%%' )
			? trim( (string) preg_replace( '/ {2,}/u', ' ', self::decode_title_entities( $seo_title ) ) )
			: $clean_name;

		$material    = 'en' === $lang ? self::MATERIAL : \MetalDivider\Site\I18n\Dictionary::text( 'material_wording', $lang );
		$description = $this->pattern_description( $post_id, $clean_name, $material );

		$thing = array(
			'@type'            => 'Thing',
			'@id'              => $url . '#pattern',
			'name'             => $clean_name,
			'url'              => $url,
			'mainEntityOfPage' => $url,
			'description'      => $description,
		);

		$images = $this->images( $post_id, array(), $url );
		if ( array() !== $images ) {
			$thing['image'] = $images;
		}

		$identifiers = $this->pattern_identifiers( $post_id, $clean_name, $material, $lang );
		if ( array() !== $identifiers ) {
			$thing['identifier'] = $identifiers;
		}

		$thing['potentialAction'] = array(
			'@type'  => 'QuoteAction',
			'name'   => \MetalDivider\Site\I18n\Dictionary::text( 'request_a_quote', $lang ),
			'target' => array(
				'@type'       => 'EntryPoint',
				'urlTemplate' => \MetalDivider\Site\I18n\Languages::home_url( '/inquiry/', $lang ),
			),
		);

		$webpage = array(
			'@type'       => array( 'ItemPage', 'WebPage' ),
			'@id'         => $url . '#webpage',
			'url'         => $url,
			'name'        => $page_title,
			'description' => $description,
			'inLanguage'  => $in_language,
			'isPartOf'    => array( '@id' => $this->entity_id( 'website' ) ),
			'publisher'   => array( '@id' => $this->entity_id( 'organization' ) ),
			'mainEntity'  => array( '@id' => $url . '#pattern' ),
			'breadcrumb'  => array( '@id' => $url . '#breadcrumb' ),
		);

		$breadcrumb = $this->build_three_level_breadcrumb( $url, $clean_name, $lang );

		return array(
			'@context' => 'https://schema.org',
			'@graph'   => array(
				$this->build_organization_node(),
				$this->build_website_node(),
				$webpage,
				$thing,
				$breadcrumb,
			),
		);
	}

	/**
	 * Builds the unified acyclic JSON-LD `@graph` for a pattern series archive
	 * (`is_tax('product_cat')`): `Organization` + `WebSite` +
	 * `["CollectionPage", "WebPage"]` (with `mainEntity` `ItemList`) + 3-level
	 * `BreadcrumbList`.
	 *
	 * @param \WP_Term $term Queried `product_cat` series term.
	 * @return array<string, mixed> Complete `@graph` document, or empty array when URL is absent.
	 */
	public function build_series_graph( \WP_Term $term ): array {
		$link = \function_exists( 'get_term_link' ) ? \get_term_link( $term ) : '';
		if ( ! is_string( $link ) || '' === $link ) {
			return array();
		}
		$link  = self::normalize_crumb_url( $link );
		$paged = $this->current_page_number();
		if ( $paged > 1 && 1 !== preg_match( '#/page/\d+/?$#i', $link ) ) {
			$link = rtrim( $link, '/' ) . '/page/' . $paged . '/';
		}

		$lang        = \MetalDivider\Site\I18n\Languages::current();
		$all_langs   = \MetalDivider\Site\I18n\Languages::all();
		$in_language = $all_langs[ $lang ]['hreflang'] ?? 'en';
		$series_name = trim( self::decode_title_entities( (string) $term->name ) );

		$description = '';
		if ( \function_exists( 'get_term_meta' ) ) {
			$meta_desc = \get_term_meta( (int) $term->term_id, '_seopress_titles_desc', true );
			if ( is_string( $meta_desc ) && '' !== trim( $meta_desc ) ) {
				$description = trim( self::decode_title_entities( $meta_desc ) );
			}
		}
		if ( '' === $description && '' !== trim( (string) $term->description ) ) {
			$description = trim( self::decode_title_entities( wp_strip_all_tags( (string) $term->description ) ) );
		}
		if ( '' === $description && \function_exists( 'get_term_meta' ) ) {
			$blurb = \get_term_meta( (int) $term->term_id, 'style_blurb', true );
			if ( is_string( $blurb ) && '' !== trim( $blurb ) ) {
				$description = trim( self::decode_title_entities( $blurb ) );
			}
		}
		if ( '' === $description ) {
			$material    = 'en' === $lang ? self::MATERIAL : \MetalDivider\Site\I18n\Dictionary::text( 'material_wording', $lang );
			$description = $series_name . ' — ' . $material;
		}

		$items    = array();
		$position = 0;
		$query    = isset( $GLOBALS['wp_query'] ) && $GLOBALS['wp_query'] instanceof \WP_Query ? $GLOBALS['wp_query'] : null;
		if ( null !== $query && is_array( $query->posts ) ) {
			foreach ( $query->posts as $post ) {
				$pid = is_object( $post ) ? (int) $post->ID : (int) $post;
				if ( $pid <= 0 ) {
					continue;
				}
				$purl = (string) \get_permalink( $pid );
				if ( '' === $purl ) {
					continue;
				}
				$pname = LlmsTxt::sanitize_label( (string) \get_the_title( $pid ) );
				if ( '' === $pname ) {
					$pname = trim( self::decode_title_entities( (string) \get_the_title( $pid ) ) );
				}
				++$position;
				$items[] = array(
					'@type'    => 'ListItem',
					'position' => $position,
					'url'      => $purl,
					'name'     => $pname,
				);
			}
		}

		$collection = array(
			'@type'       => array( 'CollectionPage', 'WebPage' ),
			'@id'         => $link . '#webpage',
			'url'         => $link,
			'name'        => $series_name,
			'description' => $description,
			'inLanguage'  => $in_language,
			'isPartOf'    => array( '@id' => $this->entity_id( 'website' ) ),
			'publisher'   => array( '@id' => $this->entity_id( 'organization' ) ),
			'mainEntity'  => array(
				'@type'           => 'ItemList',
				'@id'             => $link . '#itemlist',
				'name'            => $series_name,
				'numberOfItems'   => count( $items ),
				'itemListOrder'   => 'https://schema.org/ItemListOrderAscending',
				'itemListElement' => $items,
			),
			'breadcrumb'  => array( '@id' => $link . '#breadcrumb' ),
		);

		$breadcrumb = $this->build_three_level_breadcrumb( $link, $series_name, $lang );

		return array(
			'@context' => 'https://schema.org',
			'@graph'   => array(
				$this->build_organization_node(),
				$this->build_website_node(),
				$collection,
				$breadcrumb,
			),
		);
	}

	/**
	 * Builds a localized 3-level `BreadcrumbList` (`Home -> Patterns -> Current Item`).
	 *
	 * @param string $url        Canonical URL of the current page.
	 * @param string $item_label Clean display name of the current pattern or series.
	 * @param string $lang       Canonical language code.
	 * @return array<string, mixed> BreadcrumbList node.
	 */
	private function build_three_level_breadcrumb( string $url, string $item_label, string $lang ): array {
		return array(
			'@type'           => 'BreadcrumbList',
			'@id'             => $url . '#breadcrumb',
			'itemListElement' => array(
				array(
					'@type'    => 'ListItem',
					'position' => 1,
					'name'     => \MetalDivider\Site\I18n\Dictionary::text( 'home_breadcrumb', $lang ),
					'item'     => \MetalDivider\Site\I18n\Languages::home_url( '/', $lang ),
				),
				array(
					'@type'    => 'ListItem',
					'position' => 2,
					'name'     => \MetalDivider\Site\I18n\Dictionary::text( 'patterns_breadcrumb', $lang ),
					'item'     => \MetalDivider\Site\I18n\Languages::home_url( '/patterns/', $lang ),
				),
				array(
					'@type'    => 'ListItem',
					'position' => 3,
					'name'     => $item_label,
					'item'     => $url,
				),
			),
		);
	}

	/**
	 * The article's author and publisher (spec 22 S6): both the one
	 * Organization entity, by reference.
	 *
	 * @param array<string, mixed> $json The builder's article schema.
	 * @return array<string, mixed> The schema with the entity reference.
	 */
	public function article( array $json ): array {
		$entity            = array( '@id' => $this->entity_id( 'organization' ) );
		$json['author']    = $entity;
		$json['publisher'] = $entity;
		return $json;
	}

	/**
	 * WooCommerce default shop/product archive breadcrumb labels across locales
	 * that must be normalized to the pattern catalog label.
	 */
	private const SHOP_CRUMB_LABELS = array(
		'shop',
		'products',
		'商店',
		'商品',
		'产品',
		'tienda',
		'productos',
		'loja',
		'produtos',
		'boutique',
		'produits',
		'produkte',
		'المتجر',
		'المنتجات',
		'toko',
		'produk',
		'cửa hàng',
		'sản phẩm',
	);

	/**
	 * The breadcrumb trails (spec 22 S4): the pixel-gate replica's
	 * own markup is the visible truth, and its trails are two-level —
	 * Home, then the page — so the JSON-LD carries the same shape.
	 * SEOPress's defaults would walk the shop base and the series
	 * term on pattern pages and the /pages shell on content pages.
	 *
	 * Localizes the root Home crumb and replaces any WooCommerce Shop
	 * archive crumb ("Shop" / "商店" / "Tienda" / etc.) with the
	 * localized pattern library label.
	 *
	 * @param array<int, array<int, mixed>> $crumbs The crumbs.
	 * @return array<int, array<int, mixed>> The shaped crumbs.
	 */
	public function crumbs( array $crumbs ): array {
		if ( array() === $crumbs ) {
			return $crumbs;
		}

		$lang = \MetalDivider\Site\I18n\Languages::current();
		if ( isset( $crumbs[0] ) ) {
			$crumbs[0][0] = \MetalDivider\Site\I18n\Dictionary::text( 'home_breadcrumb', $lang );
			if ( 'en' !== $lang && isset( $crumbs[0][1] ) && is_string( $crumbs[0][1] ) && '' !== $crumbs[0][1] ) {
				$crumbs[0][1] = \MetalDivider\Site\I18n\UrlLocalizer::rewrite_url( $crumbs[0][1], $lang );
			}
		}

		foreach ( $crumbs as $index => $crumb ) {
			if ( 0 === $index ) {
				if ( isset( $crumbs[0][1] ) && is_string( $crumbs[0][1] ) && '' !== $crumbs[0][1] ) {
					$crumbs[0][1] = self::normalize_crumb_url( $crumbs[0][1] );
				}
				continue;
			}
			if ( $this->is_patterns_archive_crumb( $crumb ) ) {
				$crumbs[ $index ][0] = \MetalDivider\Site\I18n\Dictionary::text( 'patterns_breadcrumb', $lang );
				if ( 'en' !== $lang && isset( $crumbs[ $index ][1] ) && is_string( $crumbs[ $index ][1] ) && '' !== $crumbs[ $index ][1] ) {
					$crumbs[ $index ][1] = \MetalDivider\Site\I18n\UrlLocalizer::rewrite_url( $crumbs[ $index ][1], $lang );
				}
			} elseif ( isset( $crumbs[ $index ][0] ) && is_string( $crumbs[ $index ][0] ) ) {
				$crumbs[ $index ][0] = self::decode_title_entities( $crumbs[ $index ][0] );
			}
			if ( isset( $crumbs[ $index ][1] ) && is_string( $crumbs[ $index ][1] ) && '' !== $crumbs[ $index ][1] ) {
				$crumbs[ $index ][1] = self::normalize_crumb_url( $crumbs[ $index ][1] );
			}
		}

		if ( is_singular( 'product' ) ) {
			// Home > Pattern (the replica's PDP trail).
			return array( $crumbs[0], $crumbs[ count( $crumbs ) - 1 ] );
		}
		if ( is_page() ) {
			// The /pages shell is a URL prefix, not a trail level: drop
			// every crumb between Home and the page itself.
			return array( $crumbs[0], $crumbs[ count( $crumbs ) - 1 ] );
		}
		return $crumbs;
	}

	/**
	 * The final title: localizes front-page and pattern-catalog titles on
	 * non-default languages, decodes residual numeric/named HTML entities
	 * (such as `&#038;` / `&amp;#038;` / `&#8217;`), and collapses doubled
	 * or trailing pagination whitespace.
	 *
	 * @param string $title The assembled title.
	 * @return string The localized, entity-clean, whitespace-normalized title.
	 */
	public function title( string $title ): string {
		$localized = $this->localized_archive_or_home_title();
		if ( null !== $localized ) {
			$title = $localized;
		}
		$title = self::decode_title_entities( $title );
		$title = trim( (string) preg_replace( '/ {2,}/u', ' ', $title ) );
		if ( $this->is_paginated_archive() ) {
			$title = self::format_paginated_title(
				$title,
				$this->current_page_number(),
				\MetalDivider\Site\I18n\Languages::current()
			);
		}
		return $title;
	}

	/**
	 * Meta description filter (`seopress_titles_desc`): supplies localized
	 * descriptions for the front page and pattern catalog archive on
	 * non-default frontend requests.
	 *
	 * @param string $desc The assembled meta description.
	 * @return string The localized meta description.
	 */
	public function description( string $desc ): string {
		$localized = $this->localized_archive_or_home_desc();
		if ( null !== $localized ) {
			$desc = $localized;
		} else {
			$desc = self::decode_title_entities( $desc );
		}
		if ( $this->is_paginated_archive() ) {
			$desc = self::format_paginated_description(
				$desc,
				$this->current_page_number(),
				\MetalDivider\Site\I18n\Languages::current()
			);
		}
		return $desc;
	}

	/**
	 * Open Graph type filter (`seopress_social_og_type`): normalizes WooCommerce
	 * pattern (`product`) and archive (`object`) Open Graph types to `website`
	 * so social parsers never expect retail `product:price:amount` offers, while
	 * preserving `article` on journal posts.
	 *
	 * @param string $value Current SEOPress `<meta property="og:type" ...>` tag or string.
	 */
	public function og_type( string $value ): string {
		if ( '' === $value ) {
			return $value;
		}
		if ( str_starts_with( ltrim( $value ), '<meta ' ) ) {
			return (string) preg_replace_callback(
				'/(content\s*=\s*")(?:product|object)(")/i',
				static fn( array $m ): string => $m[1] . 'website' . $m[2],
				$value
			);
		}
		$lower = strtolower( trim( $value ) );
		return in_array( $lower, array( 'product', 'object' ), true ) ? 'website' : $value;
	}

	/**
	 * Open Graph title filter (`seopress_social_og_title`): handles both
	 * SEOPress's `<meta property="og:title" content="...">` tag string and
	 * plain string specifications.
	 *
	 * @param string $value Current OG title tag or string.
	 * @return string Localized OG title tag or string.
	 */
	public function og_title( string $value ): string {
		$localized = $this->localized_archive_or_home_title();
		if ( null !== $localized ) {
			return self::replace_meta_tag_or_plain( $value, $localized );
		}
		if ( '' === $value ) {
			return $value;
		}
		$is_paged = $this->is_paginated_archive();
		$paged    = $is_paged ? $this->current_page_number() : 1;
		$lang     = \MetalDivider\Site\I18n\Languages::current();
		if ( str_starts_with( ltrim( $value ), '<meta ' ) ) {
			return (string) preg_replace_callback(
				'/(content\s*=\s*")([^"]*)(")/i',
				static function ( array $m ) use ( $is_paged, $paged, $lang ): string {
					$clean = self::decode_title_entities( $m[2] );
					if ( $is_paged ) {
						$clean = self::format_paginated_title( $clean, $paged, $lang );
					}
					return $m[1] . self::escape_meta_attr( $clean ) . $m[3];
				},
				$value
			);
		}
		$clean = self::decode_title_entities( $value );
		return $is_paged ? self::format_paginated_title( $clean, $paged, $lang ) : $clean;
	}

	/**
	 * Open Graph description filter (`seopress_social_og_desc`): handles both
	 * SEOPress's `<meta property="og:description" content="...">` tag string and
	 * plain string specifications.
	 *
	 * @param string $value Current OG description tag or string.
	 * @return string Localized OG description tag or string.
	 */
	public function og_desc( string $value ): string {
		$is_paged  = $this->is_paginated_archive();
		$paged     = $is_paged ? $this->current_page_number() : 1;
		$lang      = \MetalDivider\Site\I18n\Languages::current();
		$localized = $this->localized_archive_or_home_desc();
		if ( null !== $localized ) {
			$final = $is_paged ? self::format_paginated_description( $localized, $paged, $lang ) : $localized;
			return self::replace_meta_tag_or_plain( $value, $final );
		}
		if ( '' === $value || ! $is_paged ) {
			return $value;
		}
		if ( str_starts_with( ltrim( $value ), '<meta ' ) ) {
			return (string) preg_replace_callback(
				'/(content\s*=\s*")([^"]*)(")/i',
				static function ( array $m ) use ( $paged, $lang ): string {
					$clean = self::decode_title_entities( $m[2] );
					$clean = self::format_paginated_description( $clean, $paged, $lang );
					return $m[1] . self::escape_meta_attr( $clean ) . $m[3];
				},
				$value
			);
		}
		return self::format_paginated_description( self::decode_title_entities( $value ), $paged, $lang );
	}

	/**
	 * Open Graph image filter (`seopress_social_og_thumb`): automatically upgrades
	 * the 6 legacy sub-300px original patterns (or any pattern with featured image
	 * short edge < 600px) to their crisp 1200×630 WebP engineering spec card when present,
	 * and enriches the shipped 1200×630 brand fallback card with explicit dimensions and alt.
	 *
	 * @param string $value Current SEOPress `og:image` meta tag markup.
	 */
	public function og_thumb( string $value ): string {
		$spec_url = $this->upgraded_social_spec_card_url();
		if ( '' !== $spec_url ) {
			$escaped = self::escape_meta_attr( $spec_url );
			return '<meta property="og:image" content="' . $escaped . '">' . "\n"
				. '<meta property="og:image:secure_url" content="' . $escaped . '">' . "\n"
				. '<meta property="og:image:width" content="' . SpecCards::WIDTH . '">' . "\n"
				. '<meta property="og:image:height" content="' . SpecCards::HEIGHT . '">' . "\n";
		}

		if (
			str_contains( $value, 'metal-divider-social-1200x630.png' )
			&& ! str_contains( $value, 'og:image:width' )
			&& 1 === preg_match( '/content\s*=\s*"([^"]*metal-divider-social-1200x630\.png[^"]*)"/i', $value, $m )
		) {
			$escaped = self::escape_meta_attr( $m[1] );
			$alt     = self::escape_meta_attr( \MetalDivider\Site\I18n\Dictionary::text( 'seo_home_title' ) );
			return '<meta property="og:image" content="' . $escaped . '">' . "\n"
				. '<meta property="og:image:secure_url" content="' . $escaped . '">' . "\n"
				. '<meta property="og:image:width" content="1200">' . "\n"
				. '<meta property="og:image:height" content="630">' . "\n"
				. '<meta property="og:image:alt" content="' . $alt . '">' . "\n";
		}

		return $value;
	}

	/**
	 * Twitter Card image filter (`seopress_social_twitter_card_thumb`): mirrors
	 * the `og_thumb()` upgrade onto `twitter:image` for low-res source patterns.
	 *
	 * @param string $value Current SEOPress `twitter:image` meta tag markup.
	 */
	public function twitter_thumb( string $value ): string {
		$spec_url = $this->upgraded_social_spec_card_url();
		if ( '' === $spec_url ) {
			return $value;
		}
		return '<meta name="twitter:image" content="' . self::escape_meta_attr( $spec_url ) . '">';
	}

	/**
	 * Formats an archive title on page 2+ as `{Base} — {Page N} — MetalDivider`
	 * (localized via `Dictionary::text('seo_page_num', $lang)`), stripping any
	 * legacy bare trailing page number left by SEOPress `%%current_pagination%%`.
	 *
	 * Strictly idempotent so calling on both `seopress_titles_title` and
	 * `pre_get_document_title` never duplicates the pagination suffix.
	 *
	 * @param string $title Assembled page title.
	 * @param int    $paged Current 1-based page number.
	 * @param string $lang  Canonical language code.
	 */
	public static function format_paginated_title( string $title, int $paged, string $lang = 'en' ): string {
		$clean = trim( (string) preg_replace( '/ {2,}/u', ' ', self::decode_title_entities( $title ) ) );
		if ( $paged <= 1 || '' === $clean ) {
			return $clean;
		}

		$page_label = sprintf( \MetalDivider\Site\I18n\Dictionary::text( 'seo_page_num', $lang ), $paged );
		if ( str_contains( $clean, $page_label ) ) {
			return $clean;
		}

		$quoted_num = preg_quote( (string) $paged, '/' );
		$clean      = trim( (string) preg_replace( '/\s+' . $quoted_num . '(?=\s*(?:—\s*Metal\s*Divider)?$)/iu', '', $clean ) );

		if ( 1 === preg_match( '/^(.*?)\s+—\s+(Metal\s*Divider)$/iu', $clean, $m ) ) {
			return trim( $m[1] ) . ' — ' . $page_label . ' — ' . $m[2];
		}

		return $clean . ' — ' . $page_label . ' — MetalDivider';
	}

	/**
	 * Formats an archive meta description on page 2+ as `{Page N} — {Description}`
	 * so paginated catalog and series pages never share Page 1's verbatim description.
	 *
	 * Strictly idempotent across repeated invocations.
	 *
	 * @param string $desc  Assembled meta description.
	 * @param int    $paged Current 1-based page number.
	 * @param string $lang  Canonical language code.
	 */
	public static function format_paginated_description( string $desc, int $paged, string $lang = 'en' ): string {
		$clean = trim( (string) preg_replace( '/ {2,}/u', ' ', self::decode_title_entities( $desc ) ) );
		if ( $paged <= 1 || '' === $clean ) {
			return $clean;
		}

		$page_label = sprintf( \MetalDivider\Site\I18n\Dictionary::text( 'seo_page_num', $lang ), $paged );
		if ( str_contains( $clean, $page_label ) ) {
			return $clean;
		}

		return $page_label . ' — ' . $clean;
	}

	/**
	 * Builds the front-page JSON-LD `@graph` (`WebPage` + quote-only B2B `Service`
	 * + `ItemList` of the 8 architectural screen systems rendered on `home.html`),
	 * linked to the root `#organization` and `#website` singletons without retail
	 * `Product` or `Offer` nodes.
	 *
	 * @return array<string, mixed>
	 */
	public function build_home_graph(): array {
		$lang        = \MetalDivider\Site\I18n\Languages::current();
		$all_langs   = \MetalDivider\Site\I18n\Languages::all();
		$in_language = $all_langs[ $lang ]['hreflang'] ?? 'en';
		$url         = \MetalDivider\Site\I18n\Languages::home_url( '/', $lang );
		$inquiry_url = \MetalDivider\Site\I18n\Languages::home_url( '/inquiry/', $lang );
		$material    = 'en' === $lang ? self::MATERIAL : \MetalDivider\Site\I18n\Dictionary::text( 'material_wording', $lang );
		$page_title  = \MetalDivider\Site\I18n\Dictionary::text( 'seo_home_title', $lang );
		$page_desc   = \MetalDivider\Site\I18n\Dictionary::text( 'seo_home_desc', $lang );

		$systems = array(
			array( 'Laser-Cut Geometric Stainless Steel Screens', '/laser-cut-geometric-metal-screens/' ),
			array( 'Stainless Steel & Glass Hybrid Screens', '/glass-hybrid-screens/' ),
			array( 'Chinese-Style Artistic Stainless Steel Screens', '/chinese-style-artistic-screens/' ),
			array( 'Outdoor Privacy & Landscape Stainless Steel Screens', '/outdoor-privacy-landscape-screens/' ),
			array( '304 / 316 Stainless Steel Architectural Screens', '/stainless-steel-screens/' ),
			array( 'Custom Laser-Cut Stainless Steel Panels', '/laser-cut-panels/' ),
			array( 'Custom Perforated Stainless Steel Panels', '/perforated-panels/' ),
			array( 'Expanded Stainless Steel Mesh Panels', '/expanded-metal-panels/' ),
		);

		$list_items = array();
		foreach ( $systems as $idx => list( $sys_name, $sys_path ) ) {
			$list_items[] = array(
				'@type'    => 'ListItem',
				'position' => $idx + 1,
				'name'     => $sys_name,
				'url'      => \MetalDivider\Site\I18n\Languages::home_url( $sys_path, $lang ),
			);
		}

		$webpage = array(
			'@type'       => 'WebPage',
			'@id'         => $url . '#webpage',
			'url'         => $url,
			'name'        => $page_title,
			'description' => $page_desc,
			'inLanguage'  => $in_language,
			'isPartOf'    => array( '@id' => $this->entity_id( 'website' ) ),
			'about'       => array( '@id' => $this->entity_id( 'organization' ) ),
			'mainEntity'  => array( '@id' => $url . '#service' ),
		);

		$service = array(
			'@type'           => 'Service',
			'@id'             => $url . '#service',
			'name'            => $page_title . ' (' . $material . ')',
			'serviceType'     => $material,
			'description'     => $page_desc,
			'provider'        => array( '@id' => $this->entity_id( 'organization' ) ),
			'areaServed'      => 'Worldwide',
			'potentialAction' => array(
				'@type'  => 'QuoteAction',
				'name'   => \MetalDivider\Site\I18n\Dictionary::text( 'request_a_quote', $lang ),
				'target' => array(
					'@type'       => 'EntryPoint',
					'urlTemplate' => $inquiry_url,
				),
			),
		);

		$item_list = array(
			'@type'           => 'ItemList',
			'@id'             => $url . '#screen-systems',
			'name'            => \MetalDivider\Site\I18n\Dictionary::text( 'item_list_name', $lang ),
			'numberOfItems'   => count( $list_items ),
			'itemListOrder'   => 'https://schema.org/ItemListOrderAscending',
			'itemListElement' => $list_items,
		);

		return array(
			'@context' => 'https://schema.org',
			'@graph'   => array(
				$webpage,
				$service,
				$item_list,
			),
		);
	}

	/**
	 * Builds `AboutPage` (for `/about-us/`) or `ContactPage` (for `/inquiry/`) JSON-LD
	 * graph nodes linked to the global `#organization` and `#website` singletons.
	 *
	 * @param int $post_id Queried WordPress page ID.
	 * @return array<string, mixed> JSON-LD graph or empty array for non-matching pages.
	 */
	private function build_commercial_page_graph( int $post_id ): array {
		if ( ! \function_exists( 'get_post' ) ) {
			return array();
		}
		$source_id = $post_id;
		if ( \function_exists( 'has_filter' ) && \has_filter( 'wpml_object_id' ) ) {
			$en_id = \MetalDivider\Site\I18n\Languages::post_translation( $post_id, \MetalDivider\Site\I18n\Languages::SOURCE );
			if ( $en_id > 0 ) {
				$source_id = $en_id;
			}
		}
		$source_post = \get_post( $source_id );
		if ( ! $source_post instanceof \WP_Post ) {
			return array();
		}
		$slug = strtolower( trim( (string) $source_post->post_name ) );
		if ( 'about-us' !== $slug && 'inquiry' !== $slug ) {
			return array();
		}

		$lang      = \MetalDivider\Site\I18n\Languages::current();
		$all_langs = \MetalDivider\Site\I18n\Languages::all();
		$url       = \function_exists( 'get_permalink' ) ? (string) \get_permalink( $post_id ) : '';
		if ( '' === $url ) {
			$url = \MetalDivider\Site\I18n\Languages::home_url( '/' . $slug . '/', $lang );
		}
		$title = \function_exists( 'get_the_title' ) ? trim( (string) \get_the_title( $post_id ) ) : '';

		$node = array(
			'@type'      => 'about-us' === $slug ? 'AboutPage' : 'ContactPage',
			'@id'        => $url . '#webpage',
			'url'        => $url,
			'name'       => '' !== $title ? $title : ( 'about-us' === $slug ? 'About MetalDivider' : 'Request a Quote' ),
			'inLanguage' => $all_langs[ $lang ]['hreflang'] ?? 'en',
			'isPartOf'   => array( '@id' => $this->entity_id( 'website' ) ),
			'about'      => array( '@id' => $this->entity_id( 'organization' ) ),
		);

		if ( 'inquiry' === $slug ) {
			$node['mainEntity']      = array( '@id' => $this->entity_id( 'organization' ) );
			$node['potentialAction'] = array(
				'@type'  => 'QuoteAction',
				'name'   => \MetalDivider\Site\I18n\Dictionary::text( 'request_a_quote', $lang ),
				'target' => $url,
			);
		}

		return array(
			'@context' => 'https://schema.org',
			'@graph'   => array(
				$this->build_organization_node(),
				$node,
			),
		);
	}

	/**
	 * Resolves localized SEO title for front page or pattern catalog archive on
	 * non-default frontend languages, or null when current route uses per-post/term meta.
	 */
	private function localized_archive_or_home_title(): ?string {
		$lang = \MetalDivider\Site\I18n\Languages::current();
		if ( \MetalDivider\Site\I18n\Languages::SOURCE === $lang || ! \MetalDivider\Site\I18n\Languages::is_frontend_non_default() ) {
			return null;
		}

		$paged = $this->current_page_number();

		if ( \function_exists( 'is_front_page' ) && \is_front_page() ) {
			$base = \MetalDivider\Site\I18n\Dictionary::text( 'seo_home_title', $lang );
			return $paged > 1 ? self::format_paginated_title( $base, $paged, $lang ) : $base;
		}

		if ( $this->is_pattern_catalog_archive() ) {
			$base = \MetalDivider\Site\I18n\Dictionary::text( 'seo_shop_title', $lang );
			return $paged > 1 ? self::format_paginated_title( $base, $paged, $lang ) : $base;
		}

		if ( \function_exists( 'is_home' ) && \is_home() ) {
			$base = \MetalDivider\Site\I18n\Dictionary::text( 'seo_blog_title', $lang );
			return $paged > 1 ? self::format_paginated_title( $base, $paged, $lang ) : $base;
		}

		return null;
	}

	/**
	 * Resolves whether the current view is a paginated catalog, series, or journal archive (page >= 2).
	 */
	private function is_paginated_archive(): bool {
		if ( $this->current_page_number() <= 1 ) {
			return false;
		}
		if ( $this->is_pattern_catalog_archive() ) {
			return true;
		}
		if ( \function_exists( 'is_tax' ) && \is_tax( 'product_cat' ) ) {
			return true;
		}
		if ( \function_exists( 'is_category' ) && \is_category() ) {
			return true;
		}
		return \function_exists( 'is_home' ) && \is_home();
	}

	/**
	 * Returns the upgraded spec card URL for the current singular pattern when its
	 * original social image is low-res, or empty string otherwise.
	 */
	private function upgraded_social_spec_card_url(): string {
		if ( ! \function_exists( 'is_singular' ) || ! \is_singular( 'product' ) ) {
			return '';
		}
		$post_id = \function_exists( 'get_queried_object_id' ) ? (int) \get_queried_object_id() : 0;
		if ( $post_id <= 0 && \function_exists( 'get_the_ID' ) ) {
			$post_id = (int) \get_the_ID();
		}
		if ( $post_id <= 0 || ! SpecCards::should_upgrade_og_image( $post_id ) ) {
			return '';
		}
		return SpecCards::url_for_post( $post_id );
	}

	/**
	 * Ensures breadcrumb URLs (especially paginated `/page/N` URLs) carry a canonical
	 * trailing slash so structured data never points to a 301-redirecting URL.
	 *
	 * @param string $url Raw crumb URL.
	 */
	public static function normalize_crumb_url( string $url ): string {
		$trimmed = trim( $url );
		if ( '' === $trimmed || 1 !== preg_match( '#^https?://#i', $trimmed ) ) {
			return $trimmed;
		}

		$qpos  = strpos( $trimmed, '?' );
		$base  = false === $qpos ? $trimmed : substr( $trimmed, 0, $qpos );
		$query = false === $qpos ? '' : substr( $trimmed, $qpos );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
		$path = \function_exists( 'wp_parse_url' ) ? \wp_parse_url( $base, PHP_URL_PATH ) : parse_url( $base, PHP_URL_PATH );
		if ( ! is_string( $path ) || '' === $path ) {
			return rtrim( $base, '/' ) . '/' . $query;
		}
		if ( str_ends_with( $path, '/' ) ) {
			return $trimmed;
		}
		// Leave direct file paths (.xml, .txt, .webp, .html, etc.) untouched.
		if ( 1 === preg_match( '/\.[a-z0-9]{2,6}$/i', $path ) ) {
			return $trimmed;
		}

		return $base . '/' . $query;
	}

	/**
	 * Resolves localized SEO description for front page or pattern catalog archive on
	 * non-default frontend languages, or null when current route uses per-post/term meta.
	 */
	private function localized_archive_or_home_desc(): ?string {
		$lang = \MetalDivider\Site\I18n\Languages::current();
		if ( \MetalDivider\Site\I18n\Languages::SOURCE === $lang || ! \MetalDivider\Site\I18n\Languages::is_frontend_non_default() ) {
			return null;
		}

		if ( \function_exists( 'is_front_page' ) && \is_front_page() ) {
			return \MetalDivider\Site\I18n\Dictionary::text( 'seo_home_desc', $lang );
		}

		if ( $this->is_pattern_catalog_archive() ) {
			return \MetalDivider\Site\I18n\Dictionary::text( 'seo_shop_desc', $lang );
		}

		if ( \function_exists( 'is_home' ) && \is_home() ) {
			return \MetalDivider\Site\I18n\Dictionary::text( 'seo_blog_desc', $lang );
		}

		return null;
	}

	/**
	 * Determines whether the current request is the pattern catalog archive (and not a search query).
	 */
	private function is_pattern_catalog_archive(): bool {
		if ( \function_exists( 'is_search' ) && \is_search() ) {
			return false;
		}
		if ( \function_exists( 'is_shop' ) && \is_shop() ) {
			return true;
		}
		return \function_exists( 'is_post_type_archive' ) && \is_post_type_archive( 'product' );
	}

	/**
	 * Reads current pagination page number (`paged` or `page`), >= 1.
	 */
	private function current_page_number(): int {
		if ( ! \function_exists( 'get_query_var' ) ) {
			return 1;
		}
		return max( 1, (int) \get_query_var( 'paged' ), (int) \get_query_var( 'page' ) );
	}

	/**
	 * Checks whether a breadcrumb item represents the WooCommerce shop / patterns archive.
	 *
	 * @param array<int, mixed> $crumb Breadcrumb tuple `[label, url]`.
	 */
	private function is_patterns_archive_crumb( array $crumb ): bool {
		$url = isset( $crumb[1] ) && is_string( $crumb[1] ) ? trim( $crumb[1] ) : '';
		if ( '' !== $url ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
			$path = \function_exists( 'wp_parse_url' ) ? \wp_parse_url( $url, PHP_URL_PATH ) : parse_url( $url, PHP_URL_PATH );
			if ( is_string( $path ) && 1 === preg_match( '#^(?:/(?:en|zh|es|pt-br|de|fr|ar|id|vi))?/(?:patterns|shop)(?:/page/\d+)?/?$#i', $path ) ) {
				return true;
			}
		}

		$label = isset( $crumb[0] ) && is_string( $crumb[0] ) ? mb_strtolower( trim( $crumb[0] ) ) : '';
		return '' !== $label && in_array( $label, self::SHOP_CRUMB_LABELS, true );
	}

	/**
	 * Decodes residual single- or double-encoded HTML entities (e.g. `&#038;`, `&amp;#038;`, `&#8217;`)
	 * while keeping angle brackets safe.
	 *
	 * @param string $text Input title or label text.
	 */
	private static function decode_title_entities( string $text ): string {
		if ( '' === $text || ! str_contains( $text, '&' ) ) {
			return $text;
		}

		// Unwrap double-escaped entities produced when esc_attr() ran after wptexturize().
		$unwrapped = (string) preg_replace( '/&amp;(#\d+|#x[0-9a-fA-F]+|[a-zA-Z0-9]+);/', '&$1;', $text );
		$decoded   = html_entity_decode( $unwrapped, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8' );
		return str_replace( array( '<', '>' ), array( '&lt;', '&gt;' ), $decoded );
	}

	/**
	 * Replaces `content="..."` when `$current` is an HTML `<meta>` tag, or returns plain `$replacement` otherwise.
	 *
	 * @param string $current     Filter input (HTML `<meta ...>` tag or plain string).
	 * @param string $replacement Unescaped localized text.
	 */
	private static function replace_meta_tag_or_plain( string $current, string $replacement ): string {
		if ( str_starts_with( ltrim( $current ), '<meta ' ) ) {
			$escaped = self::escape_meta_attr( $replacement );
			return (string) preg_replace_callback(
				'/(content\s*=\s*")[^"]*(")/i',
				static fn( array $m ): string => $m[1] . $escaped . $m[2],
				$current,
				1
			);
		}
		return $replacement;
	}

	/**
	 * Escapes a value for placement inside a double-quoted HTML `<meta content="...">` attribute.
	 *
	 * @param string $value Plain text value.
	 */
	private static function escape_meta_attr( string $value ): string {
		return htmlspecialchars( $value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8' );
	}

	/**
	 * The featured image followed by the gallery, in order, capped at
	 * six (spec 22 §3.3's image array), plus the static 1200x630 engineering
	 * spec card when present on disk.
	 *
	 * @param int                $post_id     The product's ID.
	 * @param array<int, string> $current     The builder's resolved image(s).
	 * @param string             $pattern_url Optional canonical pattern permalink for slug resolution.
	 * @return array<int, string> The image URLs.
	 */
	private function images( int $post_id, array $current, string $pattern_url = '' ): array {
		$images   = array();
		$featured = (string) get_the_post_thumbnail_url( $post_id, 'full' );
		if ( '' !== $featured ) {
			$images[] = $featured;
		} elseif ( isset( $current[0] ) && '' !== $current[0] ) {
			$images[] = $current[0];
		}
		if ( function_exists( 'wc_get_product' ) ) {
			$product = wc_get_product( $post_id );
			if ( is_object( $product ) && method_exists( $product, 'get_gallery_image_ids' ) ) {
				foreach ( array_slice( $product->get_gallery_image_ids(), 0, 6 ) as $attachment_id ) {
					$url = (string) wp_get_attachment_url( (int) $attachment_id );
					if ( '' !== $url ) {
						$images[] = $url;
					}
				}
			}
		}
		$spec_slug = '' !== $pattern_url ? SpecCards::slug_from_url( $pattern_url ) : '';
		$spec_card = '' !== $spec_slug
			? SpecCards::url_for_slug( $spec_slug )
			: SpecCards::url_for_post( $post_id );
		if ( '' !== $spec_card ) {
			$images[] = $spec_card;
		}
		$https_images = array();
		foreach ( array_unique( $images ) as $img ) {
			$normalized = $this->https( $img );
			if ( is_string( $normalized ) && '' !== $normalized ) {
				$https_images[] = $normalized;
			}
		}
		return $https_images;
	}

	/**
	 * Resolves the pattern description from SEOPress meta, ACF summary, post
	 * excerpt, or a factual name + material fallback.
	 *
	 * @param int    $post_id    Pattern post ID.
	 * @param string $clean_name Clean pattern name.
	 * @param string $material   Localized material wording.
	 */
	private function pattern_description( int $post_id, string $clean_name, string $material ): string {
		$meta_desc = trim( (string) \get_post_meta( $post_id, '_seopress_titles_desc', true ) );
		if ( '' !== $meta_desc ) {
			return html_entity_decode( $meta_desc, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8' );
		}
		$summary = trim( (string) \get_post_meta( $post_id, 'summary', true ) );
		if ( '' !== $summary ) {
			return html_entity_decode( $summary, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8' );
		}
		if ( \function_exists( 'get_post' ) ) {
			$post = \get_post( $post_id );
			if ( $post instanceof \WP_Post && '' !== trim( (string) $post->post_excerpt ) ) {
				return trim( self::decode_title_entities( wp_strip_all_tags( (string) $post->post_excerpt ) ) );
			}
		}
		return $clean_name . ' — ' . $material;
	}

	/**
	 * The pattern's series name (the first product_cat term's display
	 * name, the same term the visible series archive link carries).
	 *
	 * @param int $post_id The product's ID.
	 * @return string The name, '' without a term.
	 */
	private function series_name( int $post_id ): string {
		$terms = wp_get_post_terms( $post_id, 'product_cat', array( 'fields' => 'names' ) );
		if ( is_wp_error( $terms ) || array() === $terms ) {
			return '';
		}
		return trim( self::decode_title_entities( (string) $terms[0] ) );
	}

	/**
	 * Assembles `PropertyValue[]` identifiers for a pattern `Thing` node:
	 * `pattern_code`, `pattern_name`, `manufacturer`, `material`, `series`,
	 * `open_area` (`NN%` or localized `On request`), `visual_density`,
	 * `repeat_behavior`, and `best_fit`.
	 *
	 * @param int    $post_id    Pattern post ID.
	 * @param string $clean_name Clean pattern name.
	 * @param string $material   Localized material wording.
	 * @param string $lang       Canonical language code.
	 * @return list<array<string, string>> PropertyValue list.
	 */
	private function pattern_identifiers( int $post_id, string $clean_name, string $material, string $lang ): array {
		$entries = array();

		$sku = trim( (string) \get_post_meta( $post_id, '_sku', true ) );
		if ( '' === $sku && \function_exists( 'wc_get_product' ) ) {
			$wc_product = \wc_get_product( $post_id );
			if ( is_object( $wc_product ) && method_exists( $wc_product, 'get_sku' ) ) {
				$sku = trim( (string) $wc_product->get_sku() );
			}
		}
		if ( '' !== $sku ) {
			$entries[] = array(
				'@type'      => 'PropertyValue',
				'propertyID' => 'pattern_code',
				'name'       => 'Pattern code',
				'value'      => $sku,
			);
		}

		if ( '' !== $clean_name ) {
			$entries[] = array(
				'@type'      => 'PropertyValue',
				'propertyID' => 'pattern_name',
				'name'       => 'Pattern name',
				'value'      => $clean_name,
			);
		}

		$entries[] = array(
			'@type'      => 'PropertyValue',
			'propertyID' => 'manufacturer',
			'name'       => 'Manufacturer',
			'value'      => self::ORG_NAME,
		);

		$entries[] = array(
			'@type'      => 'PropertyValue',
			'propertyID' => 'material',
			'name'       => 'en' === $lang ? 'Material' : \MetalDivider\Site\I18n\Dictionary::text( 'spec_material', $lang ),
			'value'      => $material,
		);

		$series = $this->series_name( $post_id );
		if ( '' !== $series ) {
			$entries[] = array(
				'@type'      => 'PropertyValue',
				'propertyID' => 'series',
				'name'       => 'en' === $lang ? 'Series' : \MetalDivider\Site\I18n\Dictionary::text( 'spec_style', $lang ),
				'value'      => $series,
			);
		}

		$raw_open_area = trim( (string) \get_post_meta( $post_id, 'open_area', true ) );
		$open_area_val = $this->format_open_area_for_schema( $raw_open_area, $lang );
		$entries[]     = array(
			'@type'      => 'PropertyValue',
			'propertyID' => 'open_area',
			'name'       => 'en' === $lang ? 'Open area' : \MetalDivider\Site\I18n\Dictionary::text( 'spec_open_area', $lang ),
			'value'      => $open_area_val,
		);

		foreach ( self::ENUM_PROPERTIES as $key => $en_label ) {
			$raw = trim( (string) \get_post_meta( $post_id, $key, true ) );
			if ( '' === $raw ) {
				continue;
			}
			$dict_key   = $key . '.' . $raw;
			$translated = \MetalDivider\Site\I18n\Dictionary::text( $dict_key, $lang );
			$val        = $translated !== $dict_key ? $translated : $raw;
			$entries[]  = array(
				'@type'      => 'PropertyValue',
				'propertyID' => $key,
				'name'       => 'en' === $lang ? $en_label : \MetalDivider\Site\I18n\Dictionary::text( 'spec_' . $key, $lang ),
				'value'      => $val,
			);
		}

		return $entries;
	}

	/**
	 * Formats numeric open area as `NN%` or returns localized "On request" when absent.
	 *
	 * @param string $raw  Raw `open_area` post meta value.
	 * @param string $lang Canonical language code.
	 */
	private function format_open_area_for_schema( string $raw, string $lang ): string {
		$trimmed = rtrim( trim( $raw ), '%' );
		if ( '' !== $trimmed && is_numeric( $trimmed ) ) {
			$number = (float) $trimmed;
			if ( $number > 0.0 && $number <= 100.0 ) {
				$digits = floor( $number ) === $number ? 0 : 2;
				return number_format( $number, $digits ) . '%';
			}
		}
		return 'en' === $lang ? 'On request' : \MetalDivider\Site\I18n\Dictionary::text( 'on_request', $lang );
	}

	/**
	 * The site's canonical root home URL without any WPML language prefix,
	 * always ending with a single trailing slash (e.g. `https://metal-divider.com/`).
	 *
	 * @return string The unprefixed root home URL.
	 */
	private function root_home_url(): string {
		$raw   = \MetalDivider\Site\I18n\Languages::unfiltered_home_url( '/' );
		$clean = (string) \preg_replace( '#/(?:zh|es|pt-br|de|fr|ar|id|vi)/?$#i', '', \rtrim( $raw, '/' ) );
		return \rtrim( $clean, '/' ) . '/';
	}

	/**
	 * A site entity's global singleton @id at the root domain.
	 *
	 * Under WPML, SEOPress's `SchemaEntityId::for_home()` reads the language-filtered
	 * `home_url()` and splits `@id` per locale (`/de/#website`, `/zh/#organization`).
	 * Resolving through `root_home_url()` keeps one canonical entity graph across
	 * all nine languages.
	 *
	 * @param string $entity The entity name (organization, website).
	 * @return string The absolute @id.
	 */
	private function entity_id( string $entity ): string {
		if (
			( \function_exists( 'has_filter' ) && \has_filter( 'wpml_current_language' ) )
			|| \MetalDivider\Site\I18n\Languages::SOURCE !== \MetalDivider\Site\I18n\Languages::current()
		) {
			return $this->root_home_url() . '#' . $entity;
		}
		if ( class_exists( '\SEOPress\Helpers\SchemaEntityId' ) ) {
			return (string) \SEOPress\Helpers\SchemaEntityId::for_home( $entity );
		}
		return $this->root_home_url() . '#' . $entity;
	}

	/**
	 * Emits localized FAQPage schema on non-default language translated /faqs/ pages.
	 */
	public function localized_faq_schema(): void {
		if ( ! \MetalDivider\Site\I18n\Languages::is_frontend_non_default() ) {
			return;
		}
		if ( ! \function_exists( 'is_page' ) || ! \is_page() ) {
			return;
		}
		$post_id = (int) \get_queried_object_id();
		if ( $post_id <= 0 ) {
			return;
		}
		$en_id       = \MetalDivider\Site\I18n\Languages::post_translation( $post_id, 'en' );
		$source_id   = $en_id > 0 ? $en_id : $post_id;
		$source_post = \get_post( $source_id );
		if ( ! $source_post instanceof \WP_Post || 'faqs' !== $source_post->post_name ) {
			return;
		}

		$fallback_html = \MetalDivider\Site\Presentation\Templates::read(
			\MetalDivider\Site\Presentation\Templates::path( 'faqs' )
		);
		$current_lang  = \MetalDivider\Site\I18n\Languages::current();
		$html          = \MetalDivider\Site\I18n\TemplateStore::get_template( 'faqs', $fallback_html, $current_lang );
		$permalink     = (string) \get_permalink( $post_id );
		$json_ld       = FaqSchema::json_ld( $html, $permalink );
		if ( '' !== $json_ld ) {
			echo "\n" . $json_ld . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON-LD output.
		}
	}

	/**
	 * Conditionally emits `FAQPage` JSON-LD on single journal posts (`is_singular('post')`)
	 * across all 9 languages when — and only when — the published post natively contains
	 * an FAQ section (`FaqSchema::post_json_ld()`).
	 */
	public function post_faq_schema(): void {
		if ( ! \function_exists( 'is_singular' ) || ! \is_singular( 'post' ) ) {
			return;
		}
		$post_id = \function_exists( 'get_queried_object_id' ) ? (int) \get_queried_object_id() : 0;
		if ( $post_id <= 0 && \function_exists( 'get_the_ID' ) ) {
			$post_id = (int) \get_the_ID();
		}
		if ( $post_id <= 0 || ! \function_exists( 'get_post' ) ) {
			return;
		}
		$post = \get_post( $post_id );
		if ( ! $post instanceof \WP_Post || 'post' !== $post->post_type || 'publish' !== $post->post_status ) {
			return;
		}
		$permalink = \function_exists( 'get_permalink' ) ? (string) \get_permalink( $post_id ) : '';
		$json_ld   = FaqSchema::post_json_ld( (string) $post->post_content, $permalink );
		if ( '' !== $json_ld ) {
			echo "\n" . $json_ld . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON-LD output.
		}
	}
}
