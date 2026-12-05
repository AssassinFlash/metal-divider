<?php
/**
 * The SEOPress configuration plane (spec 22, branch research/spec-seo).
 *
 * @package MetalDivider\Site\Seo
 */

declare( strict_types = 1 );

namespace MetalDivider\Site\Seo;

use MetalDivider\Site\Cache\CacheHeaders;
use MetalDivider\Site\Presentation\Templates;

/**
 * Installs the site's SEOPress state as one declarative target: the
 * title/description templates (the fallback layer under the 146
 * migrated per-pattern metas), the noindex faces, the sitemap, the
 * robots.txt virtual file, the Knowledge Graph fields, the structured
 * data builder posts (Product without offers, FAQPage on /faqs/
 * only, BlogPosting), the /pages shell's 301, and the per-page metas
 * of the SEO-owned pages. Every write is idempotent; `check` reports
 * the drift between the site and this target.
 *
 * The values are the spec's, with one filed deviation: the Sitemap
 * directive points at SEOPress's native endpoint /sitemaps.xml (the
 * spec's /sitemap.xml is a permanent 301 to it — a directive should
 * name the canonical).
 */
final class Config {

	/**
	 * SEOPress's option rows this plane owns, as option names.
	 */
	public const TITLES     = 'seopress_titles_option_name';
	public const SOCIAL     = 'seopress_social_option_name';
	public const SITEMAP    = 'seopress_xml_sitemap_option_name';
	public const PRO        = 'seopress_pro_option_name';
	public const BLOGNAME   = 'blogname';
	public const SITE_TITLE = 'MetalDivider';

	/**
	 * The post type of SEOPress PRO's structured data builder and
	 * redirections (the migrator writes the same two).
	 */
	private const SCHEMAS   = 'seopress_schemas';
	private const REDIRECTS = 'seopress_404';

	/**
	 * Legacy SEOPress builder posts retired from publication.
	 *
	 * `md-schema-product` emitted `@type: "Product"` without `offers`, triggering
	 * Google Search Console Product snippets critical errors on all 1,314 pattern
	 * URLs. Pattern structured data is now emitted as an acyclic single-block
	 * `@graph` (`ItemPage` + `Thing`) by `SchemaFilters::unified_graph()`.
	 *
	 * @var list<string>
	 */
	public const RETIRED_SCHEMAS = array( 'md-schema-product' );

	/**
	 * The PRO keys this plane removes, each with its reason for the
	 * drift report: the WooCommerce noindex switches for pages that do
	 * not exist on this site (§2.1 — the migrator removed them), and
	 * the og:price tags that would assert the empty price as $0 on
	 * every pattern page (the same honesty rule that keeps offers out
	 * of the Product schema, §3.2, applied to the social face).
	 */
	private const PRO_KEYS_OFF = array(
		'seopress_woocommerce_cart_page_no_index'     => 'the cart page does not exist',
		'seopress_woocommerce_checkout_page_no_index' => 'the checkout page does not exist',
		'seopress_woocommerce_customer_account_page_no_index' => 'the account page does not exist',
		'seopress_woocommerce_product_og_price'       => 'the empty price must not be asserted as $0',
		'seopress_woocommerce_product_og_currency'    => 'the empty price must not be asserted as $0',
	);

	/**
	 * The separator (spec 22 §2.1: em dash, site-wide).
	 */
	private const SEP = '—';

	/**
	 * The one entity name the site carries (spec 22 §2.1: sitetitle and
	 * Organization.name are the same single name).
	 */
	private const ENTITY = 'MetalDivider';

	/**
	 * The contact facts of the Organization schema (AGENTS.md: public
	 * site information, never secrets).
	 */
	private const EMAIL = 'info@metal-divider.com';
	private const PHONE = '+8613068660419';

	/**
	 * Optional WordPress root directory override for testing (defaults to `ABSPATH`).
	 *
	 * @var string|null
	 */
	private ?string $abspath;

	/**
	 * Constructs the SEO configuration plane.
	 *
	 * @param string|null $abspath Optional WordPress root path override for tests.
	 */
	public function __construct( ?string $abspath = null ) {
		$this->abspath = $abspath;
	}

	/**
	 * Resolves the effective WordPress root directory path.
	 */
	private function resolve_abspath(): string {
		if ( null !== $this->abspath ) {
			return $this->abspath;
		}
		return \defined( 'ABSPATH' ) ? (string) ABSPATH : '';
	}

	/**
	 * The title/description templates (spec 22 §2.2). The per-pattern
	 * metas the migrator wrote win over every one of these (SEOPress:
	 * metabox value > template); the templates are the fallback for
	 * pages that have no meta of their own.
	 *
	 * @return array<string, mixed> The full titles option value.
	 */
	public static function titles(): array {
		return array(
			'seopress_titles_sep'                     => self::SEP,
			// T1: Foshan direct factory home page title (54 chars) & meta desc (152 chars).
			'seopress_titles_home_site_title'         => 'Custom 304/316 Stainless Screen Factory — MetalDivider',
			'seopress_titles_home_site_desc'          => 'Foshan direct factory for custom 304/316 stainless steel laser-cut screens, welded frames & PVD finishes. Explore 146 patterns; quote in 1 business day.',
			'seopress_titles_single_titles'           => array(
				// T2/T3/T8: the minimal fallback (O3) — title and excerpt.
				'post'    => array(
					'title'       => '%%post_title%% %%sep%% %%sitetitle%%',
					'description' => '%%post_excerpt%%',
				),
				'page'    => array(
					'title'       => '%%post_title%% %%sep%% %%sitetitle%%',
					'description' => '%%post_excerpt%%',
				),
				'product' => array(
					'title'       => '%%post_title%% %%sep%% %%sitetitle%%',
					'description' => '%%post_excerpt%%',
				),
			),
			'seopress_titles_tax_titles'              => array(
				// T4: series archives — each of the 9 series carries its own
				// declarative `_seopress_titles_title` and `_seopress_titles_desc`
				// via `series_metas()`; `SchemaFilters::title()` formats page 2+
				// as `— Page N — MetalDivider`.
				'product_cat' => array(
					'title' => '%%term_title%% %%sep%% %%sitetitle%%',
				),
				// T7: the blog's cluster hubs.
				'category'    => array(
					'title' => '%%term_title%% %%current_pagination%% %%sep%% Blog %%sep%% %%sitetitle%%',
				),
				// Tags are thin duplicates of their posts (SEOPress's own
				// advice, spec 22 §4.1): keep them out of the index.
				'post_tag'    => array(
					'noindex' => '1',
				),
			),
			'seopress_titles_archive_titles'          => array(
				// T6: the blog index.
				'post'    => array(
					'title' => 'Architectural Metal Screen Journal %%sep%% %%sitetitle%%',
				),
				// T5: the 146-pattern catalog archive (54 chars title, 154 chars desc).
				// Pagination page 2+ is formatted by `SchemaFilters::title()` as
				// `146 Laser-Cut Stainless Screen Patterns — Page N — MetalDivider`.
				'product' => array(
					'title'       => '146 Laser-Cut Stainless Screen Patterns — MetalDivider',
					'description' => 'Browse 146 custom 304/316 stainless steel screen patterns across 9 architectural series. Compare open area & density, then request a Foshan factory quote.',
				),
			),
			// T12: the thin faces stay out of the index.
			'seopress_titles_archives_search_title_noindex' => '1',
			'seopress_titles_archives_date_noindex'   => '1',
			'seopress_titles_archives_author_noindex' => '1',
			'seopress_titles_attachments_noindex'     => '1',
		);
	}

	/**
	 * The Knowledge Graph and social card fields (spec 22 §2.1 and
	 * §3.3: Organization with name, email and WhatsApp — no address,
	 * so no LocalBusiness; OG on with the page's own meta and image).
	 *
	 * @param string|null $logo_url        The logo attachment's URL, null when no attachment exists yet.
	 * @param string|null $social_card_url Optional 1200×630 brand social card URL (falls back to $logo_url).
	 * @return array<string, mixed> The full social option value.
	 */
	public static function social( ?string $logo_url, ?string $social_card_url = null ): array {
		$social = array(
			'seopress_social_knowledge_type'         => 'Organization',
			'seopress_social_knowledge_name'         => self::ENTITY,
			'seopress_social_knowledge_email'        => self::EMAIL,
			'seopress_social_knowledge_phone'        => self::PHONE,
			'seopress_social_knowledge_contact_type' => 'sales',
			'seopress_social_facebook_og'            => '1',
			'seopress_social_twitter_card'           => '1',
			'seopress_social_twitter_card_og'        => '1',
			'seopress_social_twitter_card_img_size'  => 'large',
		);
		if ( null !== $logo_url && '' !== $logo_url ) {
			$logo_url = (string) \preg_replace( '#^http://#i', 'https://', $logo_url );
			$card_url = ( null !== $social_card_url && '' !== $social_card_url )
				? (string) \preg_replace( '#^http://#i', 'https://', $social_card_url )
				: $logo_url;

			$social['seopress_social_knowledge_img']        = $logo_url;
			$social['seopress_social_facebook_img']         = $card_url;
			$social['seopress_social_facebook_img_default'] = '';
			$social['seopress_social_twitter_card_img']     = $card_url;
		}
		return $social;
	}

	/**
	 * The XML sitemap (spec 22 §4.1): page/post/product in, attachment
	 * and tags out, the image extension on (the 1063 product finals'
	 * image-search entry), no author archives.
	 *
	 * @return array<string, mixed> The full sitemap option value.
	 */
	public static function sitemap(): array {
		return array(
			'seopress_xml_sitemap_general_enable'  => '1',
			'seopress_xml_sitemap_img_enable'      => '1',
			'seopress_xml_sitemap_post_types_list' => array(
				'post'    => array( 'include' => '1' ),
				'page'    => array( 'include' => '1' ),
				'product' => array( 'include' => '1' ),
			),
			'seopress_xml_sitemap_taxonomies_list' => array(
				'category'    => array( 'include' => '1' ),
				'product_cat' => array( 'include' => '1' ),
			),
		);
	}

	/**
	 * The PRO features this plane owns (spec 22 §3.1 S4, §4.2, D6):
	 * breadcrumbs and their JSON-LD, the robots.txt virtual file, the
	 * structured data builder toggle. The WooCommerce cart/checkout
	 * noindex switches stay off (spec 22 §2.1: those pages do not
	 * exist on this site).
	 *
	 * @param string $home The site's home URL (the Sitemap directive's base).
	 * @return array<string, mixed> The full PRO option value.
	 */
	public static function pro( string $home ): array {
		return array(
			'seopress_breadcrumbs_enable'      => '1',
			'seopress_breadcrumbs_json_enable' => '1',
			'seopress_rich_snippets_enable'    => '1',
			'seopress_robots_enable'           => '1',
			'seopress_robots_file'             => self::robots( $home ),
		);
	}

	/**
	 * The robots.txt (spec 22 §4.2): the seven lines, no AI-crawler
	 * blocks (the default is full allow), and the Sitemap directive at
	 * SEOPress's native endpoint.
	 *
	 * @param string $home The site's home URL.
	 * @return string The virtual robots.txt file.
	 */
	public static function robots( string $home ): string {
		$rules = "Content-Signal: search=yes, ai-input=yes, ai-train=yes\n"
			. "Allow: /\n"
			. "Disallow: /wp-admin/\n"
			. "Allow: /wp-admin/admin-ajax.php\n"
			. "Disallow: /?s=\n"
			. "Disallow: /search/\n";

		$agents = array(
			'*',
			'GPTBot',
			'OAI-SearchBot',
			'ChatGPT-User',
			'ClaudeBot',
			'PerplexityBot',
			'Google-Extended',
			'Applebot-Extended',
		);

		$blocks = array();
		foreach ( $agents as $agent ) {
			$blocks[] = 'User-agent: ' . $agent . "\n" . $rules;
		}

		return implode( "\n", $blocks )
			. "\n"
			. 'Sitemap: ' . untrailingslashit( $home ) . '/sitemaps.xml';
	}

	/**
	 * The per-page metas of the SEO-owned pages (spec 22 §2.2 T9/T10/
	 * T11/T6): the inquiry and privacy titles, the blog index's title, the
	 * thank-you page's noindex, and the descriptions of the ten pages whose
	 * excerpt fallback is empty. A metabox description wins over the
	 * `%%post_excerpt%%` template, so these rows are the description; the
	 * fallback template stays the fallback.
	 *
	 * The noindex row stores `yes`, not `noindex`, and that is not a
	 * cosmetic choice: `_seopress_robots_index` is SEOPress's checkbox, and
	 * `seopress_titles_noindex_post_option()` returns a value only for
	 * `=== 'yes'` — storing `noindex` there removes the noindex entirely
	 * (measured on dev: the page became `index, follow`). The value that
	 * decides whether the canonical survives is the *bypass* return, not
	 * this meta, so `Seo\PageNoindex` normalizes `yes` → `noindex` at
	 * render time and the page keeps a self-referencing canonical.
	 *
	 * Two pages are deliberately absent because they are not pages this
	 * site owns, and demanding them made `seo --check` fail on a correct
	 * site:
	 *
	 * - **The install's sample page.** It is not part of the information
	 *   architecture and production does not publish it, so a row here
	 *   reported "page sample-page: not installed" on every run and asked
	 *   config to create a page the site does not want. Its noindex — which
	 *   only matters if the page ever exists — is `Seo\PageNoindex`'s job
	 *   at render time: no drift row, and the coverage survives a fresh
	 *   WordPress install that ships the page.
	 * - **The `/pages` shell.** Issue #4 rules that `/pages` is a URL
	 *   prefix, not a page: the migration writes the content pages at the
	 *   site root (`post_parent` 0 on every one of them) and nothing
	 *   creates a `pages` page. A row here demanded a page that must not
	 *   exist, and no write could ever satisfy it — `apply()` only writes
	 *   metas, so it reported "meta is pending the page" on every run and
	 *   `check()` reported permanent drift on a correct site. The shell
	 *   needs no meta anyway: `REDIRECT_TARGETS`
	 * sends the prefix home with a 301, which SEOPress fires on
	 * `template_redirect` before any page at that path could render, so
	 * there is nothing to keep out of the index (measured: `/pages`,
	 * `/pages/` and `/pages?utm_source=…` all 301 to `/`).
	 *
	 * @param string $home The site's home URL (unused here, kept for the table's symmetry).
	 * @return array<string, array<string, string>> Page path → meta key → value.
	 */
	public function page_metas( string $home ): array {
		unset( $home );
		return array(
			'pattern-category'                  => array(
				'_seopress_titles_title' => '9 Stainless Steel Screen Pattern Series — MetalDivider',
				'_seopress_titles_desc'  => 'Compare all 9 architectural stainless steel pattern series by privacy, airflow & light: Abstract, Geometric, Mashrabiya, Organic, Asian, Art Deco & more.',
			),
			'inquiry'                           => array(
				'_seopress_titles_title' => 'Request a Custom Stainless Screen Quote — MetalDivider',
				'_seopress_titles_desc'  => 'Send dimensions, 304/316 grade, PVD finish & pattern code or CAD files to our Foshan factory. Receive an itemized project quote in 1 business day.',
			),
			'faqs'                              => array(
				'_seopress_titles_title' => 'Stainless Steel Screen Specs, CAD & FAQs — MetalDivider',
				'_seopress_titles_desc'  => 'Technical answers on 304 vs 316 coastal corrosion, laser sheet thickness, PVD sampling, mounting tracks, export crating & CAD shop drawings from Foshan.',
			),
			'about-us'                          => array(
				'_seopress_titles_title' => 'Foshan Direct Stainless Screen Factory — MetalDivider',
				'_seopress_titles_desc'  => 'MetalDivider is a Foshan, China direct manufacturer of 304/316 stainless steel architectural screens with in-house laser cutting, TIG welding & PVD.',
			),
			'manufacturing-process'             => array(
				'_seopress_titles_title' => 'Foshan Stainless Screen Fabrication & PVD — MetalDivider',
				'_seopress_titles_desc'  => 'Inside our Foshan workshop: fiber laser cutting, 40×40 TIG frame welding, seamless polishing, vacuum PVD coating, caliper QC & export plywood crating.',
			),
			'project-gallery'                   => array(
				'_seopress_titles_title' => 'Hotel & Commercial Metal Screen Gallery — MetalDivider',
				'_seopress_titles_desc'  => 'Explore installed 304/316 stainless steel partition screens in hotel lobbies, restaurants, offices & villas. Review finishes, open areas & framing builds.',
			),
			'laser-cut-geometric-metal-screens' => array(
				'_seopress_titles_title' => 'Laser-Cut Geometric Stainless Screens — MetalDivider',
				'_seopress_titles_desc'  => 'Custom laser-cut geometric 304/316 stainless steel screens with 40×40 welded frames & PVD finishes for hotel dividers, feature walls & lobbies.',
			),
			'blog'                              => array(
				'_seopress_titles_title' => 'Architectural Metal Screen Journal %%sep%% %%sitetitle%% %%current_pagination%%',
				'_seopress_titles_desc'  => 'Metal Divider journal: technical guidance for architects, contractors and dealers. Browse patterns, read the FAQs, or send an inquiry.',
			),
			'custom-metal-divider-screens'      => array(
				'_seopress_titles_title' => 'Custom Stainless Room Divider Factory — MetalDivider',
				'_seopress_titles_desc'  => 'Build custom 304/316 stainless steel room dividers from your CAD drawings or 146 patterns. Welded frames, PVD finishes & export plywood crating in Foshan.',
			),
			'privacy'                           => array(
				'_seopress_titles_title' => 'Project Inquiry & Data Privacy Policy — MetalDivider',
				'_seopress_titles_desc'  => 'Learn how MetalDivider collects, stores & protects your project drawings, specifications & contact details submitted via inquiry forms, email or WhatsApp.',
			),
			'chinese-style-artistic-screens'    => array(
				'_seopress_titles_title' => 'Chinese Lattice & Oriental Metal Screens — MetalDivider',
				'_seopress_titles_desc'  => 'Custom Chinese lattice & East Asian 304/316 stainless steel screens in Champagne Gold or dark PVD finishes for luxury hotels, dining rooms & villas.',
			),
			'glass-hybrid-screens'              => array(
				'_seopress_titles_title' => 'Stainless Steel & Glass Hybrid Partitions — MetalDivider',
				'_seopress_titles_desc'  => 'Custom 304/316 stainless steel framed glass hybrid screens for hotel lobbies, dining zones & executive offices. Acoustic zoning with PVD finishes.',
			),
			'outdoor-privacy-landscape-screens' => array(
				'_seopress_titles_title' => '316 Stainless Steel Outdoor Privacy Screens — MetalDivider',
				'_seopress_titles_desc'  => 'Marine-grade 316 & 304 stainless steel outdoor privacy and landscape screens built for coastal facades, pool decks & courtyards. Direct Foshan factory.',
			),
			'expanded-metal-panels'             => array(
				'_seopress_titles_title' => 'Expanded Stainless Steel Mesh Panels — MetalDivider',
				'_seopress_titles_desc'  => 'Slit-and-stretch expanded 304/316 stainless steel mesh panels in diamond, hex & fine strands for zero-waste facades, ceilings & commercial partitions.',
			),
			'laser-cut-panels'                  => array(
				'_seopress_titles_title' => 'Custom Laser-Cut Stainless Steel Panels — MetalDivider',
				'_seopress_titles_desc'  => 'Direct Foshan laser-cut 304/316 stainless steel panels cut to your CAD file or 146 patterns. Flat, edge-return or welded-frame builds with PVD coating.',
			),
			'perforated-panels'                 => array(
				'_seopress_titles_title' => 'Custom Perforated Stainless Steel Panels — MetalDivider',
				'_seopress_titles_desc'  => 'Custom CNC perforated 304/316 stainless steel architectural panels engineered to your hole pitch & open area for facades, sunscreens & ceilings.',
			),
			'stainless-steel-screens'           => array(
				'_seopress_titles_title' => '304/316 Stainless Architectural Screens — MetalDivider',
				'_seopress_titles_desc'  => 'Foshan factory-direct 304/316 stainless steel screens for hotel lobbies, facades & courtyards. Compare laser-cut, perforated, expanded & hybrid systems.',
			),
			'inquiry/thank-you'                 => array(
				'_seopress_robots_index' => 'yes',
			),
		);
	}

	/**
	 * Declarative SEO metadata for all 9 English source `product_cat` pattern
	 * series archives (Ticket 09 approved matrix §2: 54–57 char titles, 150–155
	 * char descriptions, embedding Mashrabiya, Art Deco & Chinese Lattice roots).
	 *
	 * @return array<string, array<string, string>> Series slug => meta key => value.
	 */
	public static function series_metas(): array {
		return array(
			'pattern-abstract'        => array(
				'_seopress_titles_title' => 'Abstract Stainless Steel Screen Patterns — MetalDivider',
				'_seopress_titles_desc'  => 'Explore 90 custom abstract laser-cut 304/316 stainless steel screen patterns (6%–60% open area) for hotel feature walls, lobbies & architectural facades.',
			),
			'pattern-geometric'       => array(
				'_seopress_titles_title' => 'Geometric Stainless Steel Screen Patterns — MetalDivider',
				'_seopress_titles_desc'  => 'Browse 12 geometric laser-cut 304/316 stainless steel screen patterns (29%–55% open area) built for aligned multi-panel dividers & commercial facades.',
			),
			'pattern-moroccan-arabic' => array(
				'_seopress_titles_title' => 'Mashrabiya & Arabic Metal Screen Patterns — MetalDivider',
				'_seopress_titles_desc'  => 'Custom Mashrabiya, Moroccan & Arabic 304/316 stainless steel screen patterns (26%–58% open area) for sun-shading facades, hospitality lobbies & villas.',
			),
			'pattern-organic'         => array(
				'_seopress_titles_title' => 'Organic & Botanical Metal Screen Patterns — MetalDivider',
				'_seopress_titles_desc'  => 'Explore 16 organic & botanical laser-cut 304/316 stainless steel screen patterns (17%–85% open area) for resort terraces, spas, lobbies & courtyard walls.',
			),
			'pattern-landscape'       => array(
				'_seopress_titles_title' => 'Landscape & Scenic Metal Screen Patterns — MetalDivider',
				'_seopress_titles_desc'  => 'Discover 8 scenic landscape 304/316 stainless steel screen patterns engineered for continuous multi-panel horizons across villas, courtyards & hotel walls.',
			),
			'pattern-asian'           => array(
				'_seopress_titles_title' => 'Asian & Chinese Lattice Screen Patterns — MetalDivider',
				'_seopress_titles_desc'  => 'Custom East Asian, Japanese wave & Chinese lattice 304/316 stainless steel screen patterns (21%–54% open area) with PVD finishes for hospitality & dining.',
			),
			'pattern-vintage-retro'   => array(
				'_seopress_titles_title' => 'Art Deco & Vintage Metal Screen Patterns — MetalDivider',
				'_seopress_titles_desc'  => 'Browse 4 Art Deco & mid-century 304/316 stainless steel screen patterns (22%–55% open area) made in Foshan with brushed or PVD finishes for feature walls.',
			),
			'pattern-gradient'        => array(
				'_seopress_titles_title' => 'Gradient Open-Area Metal Screen Patterns — MetalDivider',
				'_seopress_titles_desc'  => 'Custom gradient 304/316 stainless steel screen patterns transitioning from dense privacy zones to open daylight bands, scaled to your facade elevation.',
			),
			'pattern-perforated'      => array(
				'_seopress_titles_title' => 'Perforated Stainless Steel Screen Patterns — MetalDivider',
				'_seopress_titles_desc'  => 'Architectural perforated 304/316 stainless steel screen patterns built for uniform airflow, solar shading & crisp acoustic grain. Custom Foshan CNC builds.',
			),
		);
	}

	/**
	 * Applies the whole target: the four options, the builder posts,
	 * the /pages redirect, the per-page metas. Idempotent — a second
	 * run writes nothing — and it reports what it did and what it
	 * could not (pages that do not exist yet).
	 *
	 * The titles, social and sitemap options are written whole: they
	 * are this plane's own surfaces and nothing else writes them. The
	 * PRO option is an overlay, because it also carries the features
	 * this plane does not own (404 monitoring, AI, white label): only
	 * this plane's keys move, and the three WooCommerce noindex
	 * switches the spec rules out (§2.1) go.
	 *
	 * @return array<int, string> One report line per surface.
	 */
	public function apply(): array {
		return \MetalDivider\Site\I18n\Languages::with_language(
			'en',
			function (): array {
				return $this->execute_apply();
			}
		);
	}

	/**
	 * Executes apply in the canonical language context.
	 *
	 * @return array<int, string> One report line per surface.
	 */
	private function execute_apply(): array {
		$home_for_pro = \function_exists( 'has_filter' ) && \has_filter( 'wpml_current_language' )
			? \MetalDivider\Site\I18n\Languages::unfiltered_home_url( '/' )
			: (string) home_url( '/' );

		$lines = array();
		foreach ( array(
			array( self::TITLES, self::titles(), 'titles', false ),
			array( self::SITEMAP, self::sitemap(), 'sitemap', false ),
			array( self::PRO, self::pro( $home_for_pro ), 'pro (breadcrumbs, robots.txt, builder)', true ),
			array( self::SOCIAL, $this->social_with_logo(), 'social (knowledge, cards)', false ),
		) as list( $name, $value, $label, $overlay ) ) {
			if ( $overlay ) {
				$existing = get_option( $name );
				$existing = is_array( $existing ) ? $existing : array();
				$value    = array_merge( $existing, $value );
				foreach ( array_keys( self::PRO_KEYS_OFF ) as $off ) {
					unset( $value[ $off ] );
				}
			}
			$changed = get_option( $name ) !== $value;
			update_option( $name, $value );
			$lines[] = $label . ': ' . ( $changed ? 'written' : 'unchanged' );
		}
		if ( '' === $this->logo_url() ) {
			$lines[] = 'social: no logo attachment yet — Organization logo and the default og:image stay unset until the chrome logo lands';
		}
		$blogname_changed = (string) get_option( self::BLOGNAME ) !== self::ENTITY;
		update_option( self::BLOGNAME, self::ENTITY );
		$lines[] = 'blogname: ' . ( $blogname_changed ? 'written' : 'unchanged' );
		$lines   = array_merge( $lines, $this->apply_builder_posts() );
		$lines   = array_merge( $lines, $this->apply_redirects() );
		$lines   = array_merge( $lines, $this->apply_page_metas() );
		$lines   = array_merge( $lines, $this->apply_series_metas() );

		$abspath   = $this->resolve_abspath();
		$hostinger = LlmsTxt::disable_hostinger_generator( $abspath );
		$lines[]   = sprintf(
			'hostinger llms.txt: option %s, legacy file %s',
			$hostinger['option_updated'] ? 'disabled' : 'unchanged',
			$hostinger['file_deleted'] ? 'removed' : 'absent'
		);
		if ( '' !== trim( $abspath ) ) {
			$indexnow = IndexNow::ensure_key_file( $abspath );
			$lines[]  = '' !== $indexnow['error']
				? sprintf( 'indexnow: error (%s)', $indexnow['error'] )
				: sprintf(
					'indexnow: key %s, file %s',
					$indexnow['key_generated'] ? 'generated' : 'present',
					$indexnow['file_written'] ? 'written' : 'unchanged'
				);
			$bypass   = AgentMarkdown::ensure_litespeed_bypass( $abspath );
			$lines[]  = '' !== $bypass['error']
				? sprintf( 'agent-markdown .htaccess: error (%s)', $bypass['error'] )
				: sprintf( 'agent-markdown .htaccess: %s', $bypass['status'] );
			$media    = CacheHeaders::ensure_static_media_cache( $abspath );
			$lines[]  = '' !== $media['error']
				? sprintf( 'static-media .htaccess: error (%s)', $media['error'] )
				: sprintf( 'static-media .htaccess: %s', $media['status'] );
		}

		return $lines;
	}

	/**
	 * The drift report: every surface whose live value differs from
	 * this target, one line each. Zero lines is the pass. The PRO
	 * option reports only this plane's keys (the overlay's own
	 * contract) plus the switched-off WooCommerce trio.
	 *
	 * @return array<int, string> The drift rows.
	 */
	public function check(): array {
		return \MetalDivider\Site\I18n\Languages::with_language(
			'en',
			function (): array {
				return $this->execute_check();
			}
		);
	}

	/**
	 * Executes check in the canonical language context.
	 *
	 * @return array<int, string> The drift rows.
	 */
	private function execute_check(): array {
		$home_for_pro = \function_exists( 'has_filter' ) && \has_filter( 'wpml_current_language' )
			? \MetalDivider\Site\I18n\Languages::unfiltered_home_url( '/' )
			: (string) home_url( '/' );

		$rows = array();
		foreach ( array(
			array( self::TITLES, self::titles(), 'titles', false ),
			array( self::SITEMAP, self::sitemap(), 'sitemap', false ),
			array( self::PRO, self::pro( $home_for_pro ), 'pro', true ),
			array( self::SOCIAL, $this->social_with_logo(), 'social', false ),
		) as list( $name, $value, $label, $overlay ) ) {
			$live    = get_option( $name );
			$differs = false;
			if ( $overlay ) {
				$live = is_array( $live ) ? $live : array();
				foreach ( array_keys( self::PRO_KEYS_OFF ) as $off ) {
					if ( array_key_exists( $off, $live ) ) {
						$rows[] = sprintf( 'pro %s: set although the page does not exist (spec 22 §2.1)', $off );
					}
				}
				foreach ( $value as $key => $target_value ) {
					if ( ( $live[ $key ] ?? null ) !== $target_value ) {
						$differs = true;
						break;
					}
				}
			} else {
				$differs = $live !== $value;
			}
			if ( $differs ) {
				$rows[] = sprintf( '%s option: differs from the target (run wp md-site seo to repair)', $label );
			}
		}
		if ( (string) get_option( self::BLOGNAME ) !== self::ENTITY ) {
			$rows[] = 'blogname option: differs from the target (run wp md-site seo to repair)';
		}
		$rows = array_merge( $rows, $this->check_builder_posts() );
		$rows = array_merge( $rows, $this->check_redirects() );
		foreach ( $this->page_metas( '' ) as $slug => $metas ) {
			$page = get_page_by_path( $slug );
			if ( null === $page ) {
				$rows[] = sprintf( 'page %s: not installed (the migrator creates it) — its meta is pending', $slug );
				continue;
			}
			foreach ( $metas as $key => $value ) {
				if ( (string) get_post_meta( $page->ID, $key, true ) !== $value ) {
					$rows[] = sprintf( 'page %s: %s differs from the target', $slug, $key );
				}
			}
		}
		$rows = array_merge( $rows, $this->check_series_metas() );

		$abspath = $this->resolve_abspath();
		$rows    = array_merge( $rows, LlmsTxt::hostinger_drift( $abspath ) );
		if ( '' !== trim( $abspath ) ) {
			$rows = array_merge( $rows, IndexNow::drift( $abspath ) );
			$rows = array_merge( $rows, AgentMarkdown::litespeed_bypass_drift( $abspath ) );
			$rows = array_merge( $rows, CacheHeaders::static_media_cache_drift( $abspath ) );
		}

		return $rows;
	}

	/**
	 * The active structured data builder posts: FAQPage on /faqs/ only and
	 * BlogPosting on journal posts. `md-schema-product` is retired (see
	 * `self::RETIRED_SCHEMAS`) because non-priced patterns are modeled via
	 * `SchemaFilters::unified_graph()` as `ItemPage` + `Thing`.
	 *
	 * @return array<int, array{slug: string, type: string, title: string, rules: array<int, array<int, array<string, string>>>, metas: array<string, string>}> The builder targets.
	 */
	private function builder_posts(): array {
		$posts  = array();
		$faqs   = get_page_by_path( 'faqs' );
		$faq_ld = null === $faqs ? '' : FaqSchema::json_ld( Templates::read( Templates::path( 'faqs' ) ), (string) get_permalink( $faqs ) );
		if ( '' !== $faq_ld ) {
			$posts[] = array(
				'slug'  => 'md-schema-faq',
				'type'  => 'custom',
				'title' => 'FAQPage — /faqs/',
				'rules' => array(
					array(
						array(
							'filter' => 'postId',
							'postId' => (string) $faqs->ID,
							'cond'   => 'equal',
						),
					),
				),
				'metas' => array(
					'_seopress_pro_rich_snippets_custom' => $faq_ld,
				),
			);
		}
		$posts[] = array(
			'slug'  => 'md-schema-article',
			'type'  => 'articles',
			'title' => 'BlogPosting — journal posts',
			'rules' => array(
				array(
					array(
						'filter' => 'post_type',
						'cpt'    => 'post',
						'cond'   => 'equal',
					),
				),
			),
			'metas' => array(
				'_seopress_pro_rich_snippets_article_type' => 'BlogPosting',
				'_seopress_pro_rich_snippets_article_title' => 'post_title',
				'_seopress_pro_rich_snippets_article_desc' => 'post_excerpt',
				'_seopress_pro_rich_snippets_article_img'  => 'post_thumbnail',
				'_seopress_pro_rich_snippets_article_author' => 'none',
			),
		);
		return $posts;
	}

	/**
	 * Retires deprecated builder posts (demoting published ones to draft) and
	 * writes active builder posts (idempotent by post name).
	 *
	 * @return array<int, string> One line per post.
	 */
	private function apply_builder_posts(): array {
		$lines = array();
		foreach ( self::RETIRED_SCHEMAS as $retired_slug ) {
			$retired = get_page_by_path( $retired_slug, OBJECT, self::SCHEMAS );
			if ( $retired instanceof \WP_Post && 'publish' === (string) $retired->post_status ) {
				$updated = wp_update_post(
					array(
						'ID'          => (int) $retired->ID,
						'post_status' => 'draft',
						'post_name'   => $retired_slug,
					),
					true
				);
				if ( is_wp_error( $updated ) ) {
					$lines[] = sprintf( 'schema %s: retire refused (%s)', $retired_slug, $updated->get_error_message() );
				} else {
					$lines[] = sprintf( 'schema %s: retired (set to draft)', $retired_slug );
				}
			} else {
				$lines[] = sprintf( 'schema %s: retired', $retired_slug );
			}
		}
		foreach ( $this->builder_posts() as $target ) {
			$post = get_page_by_path( $target['slug'], OBJECT, self::SCHEMAS );
			$args = array(
				'post_type'   => self::SCHEMAS,
				'post_status' => 'publish',
				'post_title'  => $target['title'],
				'post_name'   => $target['slug'],
			);
			if ( null !== $post ) {
				$args['ID'] = $post->ID;
			}
			$made = wp_insert_post( $args, true );
			if ( is_wp_error( $made ) ) {
				$lines[] = sprintf( 'schema %s: refused (%s)', $target['slug'], $made->get_error_message() );
				continue;
			}
			update_post_meta( (int) $made, '_seopress_pro_rich_snippets_type', $target['type'] );
			update_post_meta( (int) $made, '_seopress_pro_rich_snippets_rules', $target['rules'] );
			foreach ( $target['metas'] as $key => $value ) {
				update_post_meta( (int) $made, $key, wp_slash( $value ) );
			}
			$lines[] = sprintf( 'schema %s (%s): %s', $target['slug'], $target['type'], null === $post ? 'created' : 'synced' );
		}
		$faqs = get_page_by_path( 'faqs' );
		if ( null === $faqs ) {
			$lines[] = 'schema faq: /faqs/ is not installed — the FAQPage schema is pending the page';
		}
		return $lines;
	}

	/**
	 * The builder posts' drift rows (including retired schemas still published).
	 *
	 * @return array<int, string> The rows.
	 */
	private function check_builder_posts(): array {
		$rows = array();
		foreach ( self::RETIRED_SCHEMAS as $retired_slug ) {
			$retired = get_page_by_path( $retired_slug, OBJECT, self::SCHEMAS );
			if ( $retired instanceof \WP_Post && 'publish' === (string) $retired->post_status ) {
				$rows[] = sprintf( 'schema %s: still published (retired; run wp md-site seo to draft)', $retired_slug );
			}
		}
		$faqs   = get_page_by_path( 'faqs' );
		$expect = $this->builder_posts();
		if ( null === $faqs ) {
			$expect = array_values(
				array_filter(
					$expect,
					static function ( array $target ): bool {
						return 'md-schema-faq' !== $target['slug'];
					}
				)
			);
			$rows[] = 'schema faq: /faqs/ is not installed — the FAQPage schema is pending the page';
		}
		foreach ( $expect as $target ) {
			$post = get_page_by_path( $target['slug'], OBJECT, self::SCHEMAS );
			if ( null === $post ) {
				$rows[] = sprintf( 'schema %s: not installed', $target['slug'] );
				continue;
			}
			if ( (string) get_post_meta( $post->ID, '_seopress_pro_rich_snippets_type', true ) !== $target['type']
				|| get_post_meta( $post->ID, '_seopress_pro_rich_snippets_rules', true ) !== $target['rules'] ) {
				$rows[] = sprintf( 'schema %s: type or rules differ from the target', $target['slug'] );
				continue;
			}
			foreach ( $target['metas'] as $key => $value ) {
				if ( (string) get_post_meta( $post->ID, $key, true ) !== $value ) {
					$rows[] = sprintf( 'schema %s: %s differs from the target', $target['slug'], $key );
				}
			}
		}
		return $rows;
	}

	/**
	 * The redirects this plane owns: SEOPress redirection post title (the path
	 * it matches) => 301 target.
	 *
	 * `pages` is the shell prefix (spec 22 F1 via #4). It is the only one:
	 * `pattern-category/pattern-gradient` is a live series, not a retired one —
	 * issue #25 restored it with its three real patterns (La Pente, Nara,
	 * Skyfall; data/shopify-admin-export/products.json, and
	 * build_terms_plan() expects one member in the fixtures), so a 301 there
	 * would send the series' own visitors away from a page that exists.
	 *
	 * **The prefix entry alone does not cover the pages behind it.** SEOPress
	 * matches a redirect's post title as an exact path, so `pages` only fires
	 * for `/pages` itself. Measured on production 2026-10-29: of the 24 old
	 * `/pages/<handle>` URLs that answered 200 on metalpartition.com, 11
	 * redirects existed and **13 returned 404** — eight family pages, `faqs`,
	 * `about-us`, `manufacturing-process`, `project-gallery` and
	 * `custom-metal-divider-screens`. Those are the site's content pages, and
	 * the old URLs were live, so leaving them 404 breaks the rule that an old
	 * channel is only retired once the new one carries the same traffic.
	 *
	 * Most of them land on the same handle at the site root, which is how the
	 * migration wrote them (`post_parent` 0 on every content page). The three
	 * that do not are spelled out below.
	 *
	 * @var array<string, string>
	 */
	private const REDIRECT_TARGETS = array(
		'pages'                                   => '/',
		'pages/about-us'                          => '/about-us/',
		'pages/chinese-style-artistic-screens'    => '/chinese-style-artistic-screens/',
		'pages/custom-metal-divider'              => '/custom-metal-divider-screens/',
		'pages/custom-metal-divider-screens'      => '/custom-metal-divider-screens/',
		'pages/expanded-metal-panels'             => '/expanded-metal-panels/',
		'pages/faqs'                              => '/faqs/',
		'pages/glass-hybrid-screens'              => '/glass-hybrid-screens/',
		'pages/laser-cut-geometric-metal-screens' => '/laser-cut-geometric-metal-screens/',
		'pages/laser-cut-panels'                  => '/laser-cut-panels/',
		'pages/manufacturing-process'             => '/manufacturing-process/',
		'pages/outdoor-privacy-landscape-screens' => '/outdoor-privacy-landscape-screens/',
		'pages/perforated-panels'                 => '/perforated-panels/',
		'pages/project-gallery'                   => '/project-gallery/',
		'pages/stainless-steel-screens'           => '/stainless-steel-screens/',
	);

	/**
	 * The redirection's query-string mode: `without_param` matches the
	 * origin whatever query string rides on it (SEOPress's own option,
	 * `_seopress_redirections_param`). Without it the stored value is
	 * empty, and the plugin reads an empty value as `exact_match`
	 * (wp-seopress-pro/src/Services/Redirection.php: an empty
	 * `$query_param` becomes `'exact_match'`, and the redirect only fires
	 * when the mode is *not* `exact_match`) — so `/pages?utm_source=…`
	 * would fall through to a 404 while `/pages` redirected. The shell
	 * prefix collects stray paths, and those arrive with campaign
	 * parameters on them.
	 */
	private const REDIRECT_PARAM = 'without_param';

	/**
	 * The redirects' install: one line per redirect.
	 *
	 * @return array<int, string> The report lines.
	 */
	private function apply_redirects(): array {
		$lines = array();
		foreach ( self::REDIRECT_TARGETS as $title => $target ) {
			$lines[] = sprintf( 'redirect /%s → %s: %s', $title, $target, $this->apply_redirect( $title, $target ) );
		}
		return $lines;
	}

	/**
	 * The drift rows of the redirects.
	 *
	 * @return array<int, string> The rows.
	 */
	private function check_redirects(): array {
		$rows = array();
		foreach ( self::REDIRECT_TARGETS as $title => $target ) {
			$post = $this->post_by_title( self::REDIRECTS, $title );
			if ( null === $post || ! $this->redirect_is_current( (int) $post->ID, $target ) ) {
				$rows[] = sprintf( 'redirect /%s → %s: missing or stale', $title, $target );
			}
		}
		return $rows;
	}

	/**
	 * One SEOPress redirection post, created or synced to the target.
	 *
	 * @param string $title  The redirection's post title (the path it matches).
	 * @param string $target The 301 target.
	 * @return string 'created', 'synced', or 'refused (…)'.
	 */
	private function apply_redirect( string $title, string $target ): string {
		$post = $this->post_by_title( self::REDIRECTS, $title );
		$args = array(
			'post_type'   => self::REDIRECTS,
			'post_status' => 'publish',
			'post_title'  => $title,
		);
		if ( null !== $post ) {
			$args['ID'] = $post->ID;
		}
		$made = wp_insert_post( $args, true );
		if ( is_wp_error( $made ) ) {
			return 'refused (' . $made->get_error_message() . ')';
		}
		update_post_meta( (int) $made, '_seopress_redirections_enabled', 'yes' );
		update_post_meta( (int) $made, '_seopress_redirections_type', '301' );
		update_post_meta( (int) $made, '_seopress_redirections_value', $target );
		update_post_meta( (int) $made, '_seopress_redirections_param', self::REDIRECT_PARAM );
		update_post_meta( (int) $made, '_seopress_redirections_logged_status', 'both' );
		update_post_meta( (int) $made, '_seopress_redirections_enabled_regex', '' );
		return null === $post ? 'created' : 'synced';
	}

	/**
	 * The per-page metas of the pages that exist (a missing page is a
	 * report line, not a write).
	 *
	 * @return array<int, string> One line per page.
	 */
	private function apply_page_metas(): array {
		$lines = array();
		foreach ( $this->page_metas( '' ) as $slug => $metas ) {
			$page = get_page_by_path( $slug );
			if ( null === $page ) {
				$lines[] = sprintf( 'page %s: not installed — its meta is pending the page', $slug );
				continue;
			}
			foreach ( $metas as $key => $value ) {
				update_post_meta( (int) $page->ID, $key, wp_slash( $value ) );
			}
			$lines[] = sprintf( 'page %s: meta synced', $slug );

			if ( 'inquiry/thank-you' === $slug && isset( $metas['_seopress_robots_index'] ) && 'yes' === $metas['_seopress_robots_index'] ) {
				if ( \function_exists( 'has_filter' ) && \has_filter( 'wpml_object_id' ) ) {
					foreach ( \MetalDivider\Site\I18n\Languages::TARGETS as $target_lang ) {
						$tr_id = \MetalDivider\Site\I18n\Languages::post_translation( (int) $page->ID, $target_lang );
						if ( $tr_id > 0 && $tr_id !== (int) $page->ID ) {
							update_post_meta( $tr_id, '_seopress_robots_index', 'yes' );
							$lines[] = sprintf( 'page %s (%s): meta synced', $slug, $target_lang );
						}
					}
				}
			}
		}
		return $lines;
	}

	/**
	 * Writes declarative `_seopress_titles_title` and `_seopress_titles_desc` term meta
	 * onto each of the 9 English source `product_cat` series archives.
	 *
	 * @return array<int, string> One line per series.
	 */
	private function apply_series_metas(): array {
		if ( ! \function_exists( 'get_term_by' ) || ! \function_exists( 'update_term_meta' ) ) {
			return array();
		}

		$lines = array();
		foreach ( self::series_metas() as $slug => $metas ) {
			$term = \get_term_by( 'slug', $slug, 'product_cat' );
			if ( ! $term instanceof \WP_Term ) {
				$lines[] = sprintf( 'series %s: not installed — its meta is pending', $slug );
				continue;
			}
			foreach ( $metas as $key => $value ) {
				\update_term_meta( (int) $term->term_id, $key, wp_slash( $value ) );
			}
			$lines[] = sprintf( 'series %s: meta synced', $slug );
		}
		return $lines;
	}

	/**
	 * Drift rows for the 9 English source `product_cat` series archives.
	 *
	 * @return array<int, string> Drift messages (empty when all 9 series match target).
	 */
	private function check_series_metas(): array {
		if ( ! \function_exists( 'get_term_by' ) || ! \function_exists( 'get_term_meta' ) ) {
			return array();
		}

		$rows = array();
		foreach ( self::series_metas() as $slug => $metas ) {
			$term = \get_term_by( 'slug', $slug, 'product_cat' );
			if ( ! $term instanceof \WP_Term ) {
				$rows[] = sprintf( 'series %s: not installed — its meta is pending', $slug );
				continue;
			}
			foreach ( $metas as $key => $value ) {
				if ( (string) \get_term_meta( (int) $term->term_id, $key, true ) !== $value ) {
					$rows[] = sprintf( 'series %s: %s differs from the target', $slug, $key );
				}
			}
		}
		return $rows;
	}

	/**
	 * The brand logo's URL, the one image the Knowledge Graph and the
	 * default og:image share. Prefers the shipped 512×512 PNG brand mark
	 * (falling back to 480w / 240w webp) when no media-library attachment
	 * is installed, so structured data never settles for a 240w asset.
	 *
	 * @return string The URL, '' when no attachment or shipped brand asset is available.
	 */
	private function logo_url(): string {
		// The brand mark ships with the plugin and the header template already
		// points at it; only the media-library copy was ever awaited, and on
		// production that attachment has never existed — so the Organization
		// logo and the default og:image were blank on eight of eleven pages.
		// Prefer the native 512×512 PNG original for Knowledge Graph / OG use,
		// falling back to the 480w and 240w assets without upscaling.
		$attachment = get_page_by_path( 'metal-divider-primary-logo--120w', OBJECT, 'attachment' );
		if ( null !== $attachment ) {
			$url = (string) wp_get_attachment_url( (int) $attachment->ID );
			if ( '' !== $url ) {
				return $url;
			}
		}
		$root = \defined( 'WP_PLUGIN_DIR' ) ? WP_PLUGIN_DIR . '/md-site' : '';
		foreach ( array( 'metal-divider-icon-512.png', 'metal-divider-logo-480w.webp', 'metal-divider-logo-240w.webp' ) as $file ) {
			if ( '' !== $root && \is_readable( $root . '/assets/brand/' . $file ) ) {
				return \plugins_url( 'assets/brand/' . $file, $root . '/md-site.php' );
			}
		}
		return '';
	}

	/**
	 * Resolves the shipped 1200×630 landscape brand social card asset URL
	 * (`assets/brand/metal-divider-social-1200x630.png`), falling back to `logo_url()`.
	 */
	private function social_card_url(): string {
		$root = \defined( 'WP_PLUGIN_DIR' ) ? WP_PLUGIN_DIR . '/md-site' : '';
		if ( '' !== $root && \is_readable( $root . '/assets/brand/metal-divider-social-1200x630.png' ) ) {
			return \plugins_url( 'assets/brand/metal-divider-social-1200x630.png', $root . '/md-site.php' );
		}
		return $this->logo_url();
	}

	/**
	 * The social target with the logo and landscape social card resolved.
	 *
	 * @return array<string, mixed> The full social option value.
	 */
	private function social_with_logo(): array {
		return self::social( $this->logo_url(), $this->social_card_url() );
	}

	/**
	 * Whether a redirect post already carries this target.
	 *
	 * @param int    $id     The redirect post's ID.
	 * @param string $target The expected destination.
	 * @return bool True when every redirect field matches.
	 */
	private function redirect_is_current( int $id, string $target ): bool {
		return 'yes' === (string) get_post_meta( $id, '_seopress_redirections_enabled', true )
			&& '301' === (string) get_post_meta( $id, '_seopress_redirections_type', true )
			&& (string) get_post_meta( $id, '_seopress_redirections_value', true ) === $target
			&& self::REDIRECT_PARAM === (string) get_post_meta( $id, '_seopress_redirections_param', true )
			&& 'both' === (string) get_post_meta( $id, '_seopress_redirections_logged_status', true )
			&& '' === (string) get_post_meta( $id, '_seopress_redirections_enabled_regex', true );
	}

	/**
	 * A post of a type by its exact title (the redirections CPT is
	 * matched by title, its slug is not the lookup key).
	 *
	 * @param string $type  The post type.
	 * @param string $title The exact title.
	 * @return \WP_Post|null The post, null when absent.
	 */
	private function post_by_title( string $type, string $title ) {
		$posts = get_posts(
			array(
				'post_type'      => $type,
				'post_status'    => 'any',
				'title'          => $title,
				'posts_per_page' => 1,
			)
		);
		return $posts[0] ?? null;
	}
}
