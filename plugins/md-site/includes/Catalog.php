<?php
/**
 * The pattern catalog's data plane: the card, the pagination, the result
 * count, and the archive query's search/sort inputs.
 *
 * @package MetalDivider\Site
 */

declare( strict_types = 1 );

namespace MetalDivider\Site;

/**
 * The shop archive and the series archives render the same card. The
 * converted templates carried one card's literal text inside the loop
 * (every card would repeat "Agave"), so the card is assembled here from
 * the current product — semantic markup and class names only, no design
 * decisions (AGENTS §5). The pagination and the result summary are here
 * for the same reason: WordPress's native mechanisms need a place to
 * print, and LiveCanvas's loop has no counter or pager tag.
 *
 * The search and sort controls post back to the archive itself; the
 * pre_get_posts filter turns their GET parameters into the main query.
 * This is the server-side replacement for the old theme's Shopify
 * predictive-search JavaScript (stripped from the templates, spec 19 T3).
 */
final class Catalog {

	/**
	 * The card renderer: the markup is the templates' (AGENTS §5), so this
	 * class assembles data and hands it over.
	 *
	 * @var \MetalDivider\Site\Presentation\Cards
	 */
	private readonly \MetalDivider\Site\Presentation\Cards $cards;

	/**
	 * Takes the card renderer.
	 *
	 * @param \MetalDivider\Site\Presentation\Cards|null $cards The renderer, the site's own by default.
	 */
	public function __construct( ?\MetalDivider\Site\Presentation\Cards $cards = null ) {
		$this->cards = $cards ?? new \MetalDivider\Site\Presentation\Cards();
	}

	/**
	 * Resolves a product_cat term's canonical English slug across all 9 languages.
	 *
	 * @param \WP_Term $term The taxonomy term.
	 * @return string The canonical series slug, or '' for non-product_cat terms.
	 */
	public static function canonical_series_slug( \WP_Term $term ): string {
		if ( 'product_cat' !== $term->taxonomy ) {
			return '';
		}

		if ( \function_exists( 'has_filter' ) && \has_filter( 'wpml_object_id' ) ) {
			$en_id = \MetalDivider\Site\I18n\Languages::term_translation( (int) $term->term_id, 'product_cat', 'en' );
			if ( $en_id > 0 && (int) $term->term_id !== $en_id ) {
				$en_term = \MetalDivider\Site\I18n\Languages::with_language(
					'en',
					static function () use ( $en_id ) {
						return \get_term( $en_id, 'product_cat' );
					}
				);
				if ( $en_term instanceof \WP_Term && '' !== $en_term->slug ) {
					return (string) $en_term->slug;
				}
			}
		}

		$slug = (string) $term->slug;
		// Fallback: strip language suffix like -zh, -zh-hans, -pt-br, -es, etc. if the base is in SERIES_ORDER.
		foreach ( \MetalDivider\Site\I18n\Languages::ALL as $code ) {
			$suffixes = array( '-' . $code, '-' . \MetalDivider\Site\I18n\Languages::to_wpml( $code ) );
			foreach ( $suffixes as $suffix ) {
				if ( str_ends_with( $slug, $suffix ) ) {
					$base = substr( $slug, 0, -strlen( $suffix ) );
					if ( in_array( $base, self::SERIES_ORDER, true ) ) {
						return $base;
					}
				}
			}
		}

		return $slug;
	}

	/**
	 * The card shortcode.
	 */
	public const CARD = 'md_pattern_card';

	/**
	 * The pager shortcode.
	 */
	public const PAGINATION = 'md_pattern_pagination';

	/**
	 * The result-count shortcode.
	 */
	public const SUMMARY = 'md_pattern_results_summary';

	/**
	 * The archive sidebar's series navigation.
	 */
	public const SERIES_NAV = 'md_series_nav';

	/**
	 * The current series archive's own URL.
	 */
	public const SERIES_CURRENT_URL = 'md_series_current_url';

	/**
	 * The current series archive's link label.
	 */
	public const SERIES_CURRENT_LABEL = 'md_series_current_label';

	/**
	 * The custom-screens pattern library's tiles, one panel at a time.
	 */
	public const TILES = 'md_pattern_tiles';

	/**
	 * The home page's pattern-direction cards.
	 */
	public const CARDS = 'md_pattern_cards';

	/**
	 * The published catalog's size, for the sidebar's "All Patterns" link.
	 */
	public const TOTAL = 'md_pattern_total';

	/**
	 * The count of one editorial card group's resolvable cards.
	 */
	public const GROUP_COUNT = 'md_pattern_group_count';

	/**
	 * The archive tools' form state: the hidden field that carries the other
	 * control's value through a submission, and the `selected` marker the
	 * sort menu needs so it shows the order actually in force.
	 */
	public const PRESERVE = 'md_preserve_param';

	/**
	 * The sort menu's selected option marker.
	 */
	public const SORT_SELECTED = 'md_sort_selected';

	/**
	 * The search box's current term, so a submitted search stays in the box.
	 */
	public const SEARCH_VALUE = 'md_search_value';

	/**
	 * The archive tools' form action: the archive's own page-one URL.
	 */
	public const ARCHIVE_ACTION = 'md_archive_form_action';

	/**
	 * The catalog's empty state, when the main query found no pattern.
	 */
	public const EMPTY_STATE = 'md_catalog_empty';

	/**
	 * The sort values the archive accepts (filter_query's switch cases, plus
	 * the default). Anything else is treated as the default, so the menu
	 * never shows a selection the query did not apply.
	 *
	 * @var list<string>
	 */
	private const SORT_VALUES = array( 'created-descending', 'title-ascending', 'title-descending' );

	/**
	 * The sort the archive applies when the request names none.
	 */
	private const SORT_DEFAULT = 'title-ascending';

	/**
	 * The sidebar's series order: the old sidebar's sequence with the
	 * gradient series inserted after geometric, the series it was carved
	 * out of (issue #25 moved La Pente, Nara and Skyfall there). The old
	 * list had no gradient entry at all because the Shopify collection was
	 * empty, which is also why the old counts are stale against the
	 * migration (geometric 15 → 12, gradient 0 → 3). A term outside this
	 * list is rendered after these, ordered by name, so a series can never
	 * disappear from the navigation by being forgotten here.
	 *
	 * @var list<string>
	 */
	private const SERIES_ORDER = array(
		'pattern-perforated',
		'pattern-geometric',
		'pattern-gradient',
		'pattern-abstract',
		'pattern-organic',
		'pattern-landscape',
		'pattern-vintage-retro',
		'pattern-asian',
		'pattern-moroccan-arabic',
	);

	/*
	 * The best-fit word table and the "On request" wording moved to
	 * Presentation\PatternFacts, which is where the cards read them. They are
	 * not repeated here: one rule with two copies is a rule that drifts, and
	 * the copy that stops being read is the one nobody notices is wrong.
	 */


	/**
	 * Canonical ACF motif keys.
	 *
	 * @var list<string>
	 */
	private const MOTIF_KEYS = array(
		'abstract',
		'organic',
		'geometric',
		'moroccan',
		'arabic',
		'landscape',
		'leaf',
		'vine',
		'floral',
		'asian',
		'vintage-retro',
		'garden',
		'bamboo',
		'lattice',
		'perforated',
	);

	/**
	 * Memoized 9-language semantic search index keyed by normalized phrase.
	 *
	 * @var array<string, array{motifs: list<string>, series: list<string>, keywords: list<string>}>|null
	 */
	private static ?array $semantic_index = null;

	/**
	 * Registers the shortcodes and the query filter.
	 */
	public function register(): void {
		\add_shortcode( self::CARD, array( $this, 'card' ) );
		\add_shortcode( self::PAGINATION, array( $this, 'pagination' ) );
		\add_shortcode( self::SUMMARY, array( $this, 'summary' ) );
		\add_shortcode( self::SERIES_NAV, array( $this, 'series_nav' ) );
		\add_shortcode( self::SERIES_CURRENT_URL, array( $this, 'series_current_url' ) );
		\add_shortcode( self::SERIES_CURRENT_LABEL, array( $this, 'series_current_label' ) );
		\add_shortcode( self::TILES, array( $this, 'tiles' ) );
		\add_shortcode( self::CARDS, array( $this, 'cards' ) );
		\add_shortcode( self::TOTAL, array( $this, 'total' ) );
		\add_shortcode( self::GROUP_COUNT, array( $this, 'group_count' ) );
		\add_shortcode( self::PRESERVE, array( $this, 'preserve_param' ) );
		\add_shortcode( self::SORT_SELECTED, array( $this, 'sort_selected' ) );
		\add_shortcode( self::SEARCH_VALUE, array( $this, 'search_value' ) );
		\add_shortcode( 'md_open_area_url', array( $this, 'open_area_url' ) );
		\add_shortcode( 'md_open_area_pressed', array( $this, 'open_area_pressed' ) );
		\add_shortcode( self::ARCHIVE_ACTION, array( $this, 'archive_form_action' ) );
		\add_shortcode( self::EMPTY_STATE, array( $this, 'empty_state' ) );
		\add_action( 'pre_get_posts', array( $this, 'filter_query' ), 20 );
		\add_action( 'template_redirect', array( $this, 'redirect_blog_search' ), 5 );
		\add_filter( 'posts_search', array( $this, 'expand_semantic_product_search' ), 20, 2 );
	}

	/**
	 * Sends a search on the static posts page to the localized article search.
	 */
	public function redirect_blog_search(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- a public GET search has no state to change.
		if ( ! isset( $_GET['s'] ) || ! \is_home() ) {
			return;
		}
		$term = \sanitize_text_field( \wp_unslash( $_GET['s'] ) );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$url = \MetalDivider\Site\I18n\Languages::home_url( '/' ) . '?post_type=post&s=' . rawurlencode( $term );
		if ( \wp_safe_redirect( $url, 302 ) ) {
			exit;
		}
	}

	/**
	 * The catalog sidebar's series links, with the current series marked.
	 *
	 * Both catalog faces (the shop and the series archive) carried the
	 * same hand-written list, with one `is-active` on a literal link: the
	 * archive named Organic, so every series showed Organic as the
	 * visitor's position. This renders the list from the site's own terms
	 * instead — the label, count and URL come from the `product_cat` term,
	 * and `is-active` from the queried object, the term WordPress resolved
	 * for this request. Nothing here names a series, so a new series needs
	 * no template edit, and the gradient series (which the old list
	 * omitted entirely, its Shopify collection being empty) is rendered
	 * with its three patterns.
	 *
	 * The face is declared by the template, not inferred: `face="shop"`
	 * (the shop's own sidebar, which marks its "All Patterns" link itself)
	 * renders the list unmarked, and no attribute means "mark the queried
	 * term". Inferring it from `is_shop()` would put a WooCommerce
	 * conditional in the data arm and leave the branch untestable off a
	 * live store; the template already knows which face it is.
	 *
	 * Only series that hold at least one catalog-visible published pattern
	 * are listed: a series whose last pattern was unpublished, or hidden
	 * from the catalog, has an archive page with nothing on it, so offering
	 * it in the sidebar sends the visitor to an empty grid. That is the same
	 * coupling the grids have — the term is the curation, and a visible
	 * published product is what makes it real. The count is
	 * series_visible_counts(), the same membership the grids render, never
	 * `$term->count` (that value is context-dependent on this stack).
	 *
	 * @param array<string, mixed>|string $atts Shortcode attributes: face = shop.
	 * @return string The nav's links, empty when there is no series to list.
	 */
	public function series_nav( $atts = array() ): string {
		$atts    = \shortcode_atts(
			array(
				'face'   => '',
				'images' => '',
			),
			(array) $atts,
			self::SERIES_NAV
		);
		$face    = (string) $atts['face'];
		$current = \get_queried_object();
		if ( ! $current instanceof \WP_Term || 'product_cat' !== $current->taxonomy ) {
			$current = null;
			if ( 'shop' !== $face ) {
				return '';
			}
		}
		$terms = \get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
			)
		);
		if ( \is_wp_error( $terms ) || array() === $terms ) {
			return '';
		}
		// Membership is the same catalog-visible set the grids render, not
		// the term's own count: `hide_empty` decides on the raw column and
		// `$term->count` is a cached meta value, so the term alone can list a
		// series that has no visible pattern and omit one that has
		// (series_visible_counts() carries the measurements).
		$counts = self::series_visible_counts();

		$by_slug      = array();
		$current_lang = \MetalDivider\Site\I18n\Languages::current();
		foreach ( $terms as $term ) {
			if ( ! \MetalDivider\Site\I18n\Languages::is_term_in_language( $term, 'product_cat', $current_lang ) ) {
				continue;
			}
			$canonical = self::canonical_series_slug( $term );
			if ( ( $counts[ $canonical ] ?? $counts[ $term->slug ] ?? 0 ) > 0 ) {
				$by_slug[ $canonical ] = $term;
			}
		}
		if ( array() === $by_slug ) {
			return '';
		}
		$ordered = array();
		foreach ( self::SERIES_ORDER as $slug ) {
			if ( isset( $by_slug[ $slug ] ) ) {
				$ordered[] = $by_slug[ $slug ];
				unset( $by_slug[ $slug ] );
			}
		}
		usort( $by_slug, static fn( \WP_Term $a, \WP_Term $b ): int => strcasecmp( $a->name, $b->name ) );
		$ordered = array_merge( $ordered, $by_slug );

		$filters = array_filter(
			array(
				'pattern_search' => rawurlencode( $this->requested_search() ),
				'sort_by'        => $this->named_sort(),
				'open_area'      => self::requested_open_area(),
			),
			static fn( string $value ): bool => '' !== $value
		);
		$out     = '';
		foreach ( $ordered as $term ) {
			$link = \get_term_link( $term );
			if ( \is_wp_error( $link ) ) {
				continue;
			}
			if ( array() !== $filters ) {
				$link = \add_query_arg( $filters, $link );
			}
			$canonical  = self::canonical_series_slug( $term );
			$is_current = null !== $current && (
				(int) $term->term_id === (int) $current->term_id
				|| ( '' !== $canonical && self::canonical_series_slug( $current ) === $canonical )
			);
			$count      = (int) ( $counts[ $canonical ] ?? $counts[ $term->slug ] ?? 0 );
			$out       .= sprintf(
				'<a href="%s" data-md-series="%s"%s class="pattern-catalog__nav-link%s"%s><span>%s</span><span class="pattern-catalog__count">%d</span></a>',
				\esc_url( $link ),
				\esc_attr( $canonical ),
				'1' === $atts['images'] ? $this->series_image_attributes( $term ) : '',
				$is_current ? ' is-active' : '',
				$is_current ? ' aria-current="page"' : '',
				\esc_html( self::series_label( $term ) ),
				$count
			);
		}
		return $out;
	}

	/**
	 * The menu thumbnail and responsive search candidates from the same series attachment.
	 *
	 * @param \WP_Term $term The current language's series.
	 */
	private function series_image_attributes( \WP_Term $term ): string {
		$id = (int) \get_term_meta( $term->term_id, 'thumbnail_id', true );
		if ( $id <= 0 ) {
			return '';
		}
		$set = \MetalDivider\Site\Presentation\PatternFacts::attachment_srcset( $id );
		preg_match_all( '~([^\s,]+)\s+([0-9]+)w~', $set['srcset'], $rungs, PREG_SET_ORDER );
		if ( array() === $rungs ) {
			$thumbnail = (string) \wp_get_attachment_image_url( $id, 'thumbnail' );
			return '' === $thumbnail ? '' : ' data-md-series-photo="' . \esc_url( $thumbnail ) . '"';
		}
		usort( $rungs, static fn( array $a, array $b ): int => (int) $a[2] <=> (int) $b[2] );
		return ' data-md-series-photo="' . \esc_url( $rungs[0][1] ) . '" data-md-series-srcset="' . \esc_attr( $set['srcset'] ) . '"';
	}

	/**
	 * The current series archive's own URL, for the breadcrumb's
	 * `aria-current` item.
	 *
	 * @return string The term archive link, empty outside a series archive.
	 */
	public function series_current_url(): string {
		$current = \get_queried_object();
		if ( ! $current instanceof \WP_Term || 'product_cat' !== $current->taxonomy ) {
			return '';
		}
		$link = \get_term_link( $current );
		return \is_wp_error( $link ) ? '' : \esc_url( $link );
	}

	/**
	 * The series link's display label: the term name plus the noun the
	 * old sidebar and breadcrumb carried ("Organic Patterns" for the term
	 * "Organic"). The term name is the family name the migrator wrote
	 * (build_terms_plan stores the collection's `family` metafield), so a
	 * name that already ends in the plural noun is left alone rather than
	 * doubled.
	 *
	 * @param \WP_Term $term The series term.
	 * @return string The label text.
	 */
	private static function series_label( \WP_Term $term ): string {
		$name = (string) $term->name;
		if ( \MetalDivider\Site\I18n\Languages::current() === 'en' ) {
			return str_ends_with( $name, 'Patterns' ) ? $name : $name . ' Patterns';
		}
		$fmt = \MetalDivider\Site\I18n\Dictionary::text( 'series_patterns_label' );
		if ( str_contains( $fmt, '%s' ) ) {
			$suffix = str_replace( '%s', '', $fmt );
			if ( '' !== $suffix && str_ends_with( $name, $suffix ) ) {
				return $name;
			}
			return sprintf( $fmt, $name );
		}
		return $name;
	}

	/**
	 * The current series archive's label, for the breadcrumb's
	 * `aria-current` item — the same wording the sidebar's own link
	 * carries, so the two never disagree.
	 *
	 * @return string The label, empty outside a series archive.
	 */
	public function series_current_label(): string {
		$current = \get_queried_object();
		if ( ! $current instanceof \WP_Term || 'product_cat' !== $current->taxonomy ) {
			return '';
		}
		return \esc_html( self::series_label( $current ) );
	}

	/**
	 * The custom-screens pattern library's tiles for one series.
	 *
	 * The page used to carry nineteen hand-written tiles: a literal name, a
	 * literal image path and a literal count per tile, plus one name with no
	 * product behind it (Kasbah never existed in the catalog). Nothing tied a
	 * tile to a product, so a renamed or unpublished pattern kept its card
	 * and a new one never appeared.
	 *
	 * The tiles are the series' curated members, and the curation is
	 * WooCommerce's own `menu_order`: the column behind the Products list's
	 * Order field and behind WooCommerce's built-in "Default sorting (custom
	 * ordering + name)" catalog order. A product with `menu_order` 0 is not
	 * curated and does not appear on this page; a product with a positive
	 * `menu_order` does, and the values decide both membership and sequence.
	 * That is one WooCommerce field the owner already edits in the admin, so
	 * the page needs no handle list at render time and no sync step: set the
	 * order and the panel follows.
	 *
	 * The series term still decides which panel a product can appear on, and
	 * WooCommerce's catalog visibility still decides whether it appears at
	 * all — an unpublished product, or one hidden from the catalog, drops out
	 * of the panel exactly as it drops out of the shop archive.
	 *
	 * The markup is the converted page's own: the same `.pattern-item` /
	 * `.pattern-main-card` / `.pattern-thumbs` / `.pattern-meta` structure
	 * and the same per-pattern lightbox with its strip, so the WindPress
	 * volume and any interaction layer bind to exactly what they bound to
	 * before. The only addition is the canonical pattern link on the name
	 * (the old tiles were not links at all, and pointed nowhere).
	 *
	 * @param array<string, mixed>|string $atts Shortcode attributes: term (required), limit, panel.
	 * @return string The tiles and their lightboxes, empty without a series.
	 */
	public function tiles( $atts = array() ): string {
		$atts  = \shortcode_atts(
			array(
				'term'  => '',
				'limit' => '0',
				'panel' => '',
			),
			(array) $atts,
			self::TILES
		);
		$slug  = \sanitize_title( (string) $atts['term'] );
		$ids   = $this->tile_ids( $slug, (int) $atts['limit'] );
		$panel = (string) $atts['panel'];

		$out = '';
		foreach ( $ids as $id ) {
			$out .= $this->tile( $id, $panel );
		}
		return $out;
	}

	/**
	 * The home page's pattern-direction cards for one series.
	 *
	 * The section shipped nine hand-written cards in three panes, each with
	 * a literal eyebrow, title, best-fit word, series slug and open area —
	 * five facts about a product, none of them read from the product. Two
	 * had already drifted from the catalog (the Winderoo card advertised a
	 * best-fit word the product does not carry, and the eyebrow said
	 * "Mashrabiya pattern" for a Moroccan & Arabic series). The cards are
	 * now read from the products at request time.
	 *
	 * The home page curates differently from the custom-screens panels, and
	 * it uses a different WooCommerce field for it: the featured flag
	 * (`product_visibility` → `featured`, the checkbox beside a product's
	 * Publish box). A configured editorial selection leads with its named
	 * visible members. Unfilled slots follow the featured and catalog order.
	 *
	 * @param array<string, mixed>|string $atts Shortcode attributes: term (required), limit, eyebrow, featured, source_module, or a comma-separated list of pattern codes.
	 * @return string The cards, empty without a series.
	 */
	public function cards( $atts = array() ): string {
		$atts     = \shortcode_atts(
			array(
				'term'          => '',
				'limit'         => '3',
				'eyebrow'       => '',
				'featured'      => '1',
				'codes'         => '',
				'source_module' => 'home-pattern-library',
			),
			(array) $atts,
			self::CARDS
		);
		$slug     = \sanitize_title( (string) $atts['term'] );
		$featured = '0' !== (string) $atts['featured'];
		$codes    = array_values( array_filter( array_map( 'trim', explode( ',', (string) $atts['codes'] ) ) ) );
		$ids      = $this->card_ids( $slug, (int) $atts['limit'], $featured, $codes );
		$eyebrow  = (string) $atts['eyebrow'];

		$media = array() !== $codes ? new \MetalDivider\Site\Presentation\Shortcodes( $this->cards ) : null;
		$out   = '';
		foreach ( $ids as $id ) {
			$photo = null !== $media ? (int) $media->slot_attachment( 'hero-bg', $id ) : 0;
			$out  .= $this->cards->editorial( $id, $eyebrow, (string) $atts['source_module'], $photo );
		}
		return $out;
	}

	/**
	 * The curated tiles of one series, in WooCommerce's custom order.
	 *
	 * `menu_order` is the curation: 0 means "not on this page", and the
	 * positive values sequence the tiles. The seed command writes the initial
	 * values once; after that the field is the owner's, so adding, removing
	 * or reordering a tile is a product edit in the admin and nothing else.
	 *
	 * @param string $slug  The `product_cat` term slug.
	 * @param int    $limit Maximum tiles, 0 for every curated member.
	 * @return int[] The product ids, empty for an uncurated or unknown series.
	 */
	private function tile_ids( string $slug, int $limit ): array {
		$ids = array();
		foreach ( $this->series_member_ids( $slug ) as $id ) {
			if ( $this->menu_order_of( $id ) <= 0 ) {
				continue;
			}
			$ids[] = $id;
			if ( $limit > 0 && count( $ids ) >= $limit ) {
				break;
			}
		}
		return $ids;
	}

	/**
	 * A product's WooCommerce `menu_order`.
	 *
	 * @param int $post_id The product id.
	 * @return int The order, 0 when unset.
	 */
	private function menu_order_of( int $post_id ): int {
		$post = \get_post( $post_id );
		return null === $post ? 0 : (int) $post->menu_order;
	}

	/**
	 * The home page's cards for one series: the featured patterns first, then
	 * the rest of the series' visible members for any slots left over.
	 *
	 * @param string   $slug     The `product_cat` term slug.
	 * @param int      $limit    Maximum cards, 0 for every member.
	 * @param bool     $featured Whether the featured flag leads the order.
	 * @param string[] $codes Codes selected for this series, in editorial order.
	 * @return int[] The product ids.
	 */
	private function card_ids( string $slug, int $limit, bool $featured, array $codes ): array {
		$members = $this->series_member_ids( $slug );
		if ( array() === $members ) {
			return array();
		}
		$ordered = array();
		if ( array() !== $codes ) {
			$by_code = array();
			foreach ( $members as $id ) {
				$by_code[ \MetalDivider\Site\Presentation\PatternFacts::code( $id ) ] = $id;
			}
			foreach ( $codes as $code ) {
				if ( isset( $by_code[ $code ] ) ) {
					$ordered[] = $by_code[ $code ];
					unset( $by_code[ $code ] );
				}
			}
		}
		if ( $featured ) {
			foreach ( $members as $id ) {
				if ( ! in_array( $id, $ordered, true ) && self::is_featured( $id ) ) {
					$ordered[] = $id;
				}
			}
		}
		foreach ( $members as $id ) {
			if ( $limit > 0 && count( $ordered ) >= $limit ) {
				break;
			}
			if ( ! in_array( $id, $ordered, true ) ) {
				$ordered[] = $id;
			}
		}
		return $limit > 0 ? array_slice( $ordered, 0, $limit ) : $ordered;
	}

	/**
	 * The per-request tally of series_visible_counts(), scoped by language.
	 *
	 * A property rather than a function-static so tests can reset it: the
	 * suite runs every case in one process, and a function-static would
	 * carry the first case's catalog into all the rest.
	 *
	 * @var array<string, array<string, int>>
	 */
	private static array $visible_counts = array();

	/**
	 * How many catalog-visible published patterns each series holds.
	 *
	 * This is the number the catalog faces must agree on, and it cannot come
	 * from the term: `$term->count` is not one value on this stack.
	 * WooCommerce's `wc_change_term_counts` filter (hooked to `get_terms`)
	 * replaces it with the `product_count_<taxonomy>` term meta on the front
	 * end, with the raw `wp_term_taxonomy.count` column in admin and AJAX,
	 * and with **0** when that meta was never written — while `hide_empty`
	 * is applied in SQL against the column, before the filter runs. One
	 * `WP_Term` therefore carries two different counts, and neither is a
	 * live catalog-visible count:
	 *
	 * - a series whose products are all hidden from the catalog has
	 *   `hide_empty` keep it (column 1) while its badge reads 0, so an empty
	 *   series sits in the navigation and links to an archive listing
	 *   nothing;
	 * - a series whose recount never ran reads 0 and is dropped by
	 *   `hide_empty`, so a non-empty series disappears.
	 *
	 * The count is computed here instead, from the same membership the grids
	 * use: published, catalog-visible products, tallied by their
	 * `product_cat` term. It costs two bounded queries for the whole page —
	 * one id projection, one term lookup — no matter how many series exist,
	 * and the tally is memoized because the navigation, the hub grid and the
	 * custom-screens badges all ask for it in the same request.
	 *
	 * @return array<string, int> Count by term slug, absent for an empty series.
	 */
	public static function series_visible_counts(): array {
		$lang = \MetalDivider\Site\I18n\Languages::current();
		if ( isset( self::$visible_counts[ $lang ] ) ) {
			return self::$visible_counts[ $lang ];
		}
		$counts   = array();
		$excluded = ( new self() )->catalog_excluded_term_ids();
		$tax      = array();
		if ( array() !== $excluded ) {
			$tax[] = array(
				'taxonomy'         => 'product_visibility',
				'field'            => 'term_taxonomy_id',
				'terms'            => $excluded,
				'operator'         => 'NOT IN',
				'include_children' => false,
			);
		}
		$ids = \get_posts(
			array(
				'post_type'        => 'product',
				'post_status'      => 'publish',
				'numberposts'      => -1,
				'fields'           => 'ids',
				'orderby'          => 'none',
				'no_found_rows'    => true,
				'suppress_filters' => false,
				'tax_query'        => $tax, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- one id projection for the whole page.
			)
		);
		if ( array() === $ids ) {
			self::$visible_counts[ $lang ] = $counts;
			return $counts;
		}
		$terms = \wp_get_object_terms(
			array_map( 'intval', $ids ),
			'product_cat',
			array(
				'fields' => 'all_with_object_id',
			)
		);
		if ( \is_wp_error( $terms ) ) {
			self::$visible_counts[ $lang ] = $counts;
			return $counts;
		}
		foreach ( $terms as $term ) {
			$canonical = self::canonical_series_slug( $term );
			if ( '' !== $canonical ) {
				$counts[ $canonical ] = ( $counts[ $canonical ] ?? 0 ) + 1;
			}
			$slug = (string) $term->slug;
			if ( '' !== $slug && $slug !== $canonical ) {
				$counts[ $slug ] = ( $counts[ $slug ] ?? 0 ) + 1;
			}
		}
		self::$visible_counts[ $lang ] = $counts;
		return $counts;
	}

	/**
	 * Forgets the memoized tally. For tests, which share one process; a real
	 * request builds it once and exits.
	 */
	public static function reset_visible_counts(): void {
		self::$visible_counts = array();
	}

	/**
	 * Whether the owner marked a product featured in WooCommerce.
	 *
	 * @param int $post_id The product id.
	 * @return bool
	 */
	private static function is_featured( int $post_id ): bool {
		$terms = \get_the_terms( $post_id, 'product_visibility' );
		if ( ! is_array( $terms ) ) {
			return false;
		}
		foreach ( $terms as $term ) {
			if ( 'featured' === $term->slug ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * A series' published, catalog-visible patterns in WooCommerce's custom
	 * order (`menu_order`, then title).
	 *
	 * Catalog visibility is WooCommerce's, not this file's: a product the
	 * owner hid from the catalog carries `exclude-from-catalog`, and the shop
	 * archive leaves it out, so these editorial faces must leave it out too —
	 * otherwise the same product is on the custom-screens page and absent
	 * from the catalog it advertises. `wc_get_product_visibility_term_ids()`
	 * is the function WooCommerce's own query uses, so the exclusion cannot
	 * drift from it.
	 *
	 * The series' members are read as ids; `menu_order` is a column, not
	 * meta, so the curation needs one ordered read rather than a lookup per
	 * product. The same project assigns the menu_order and the visibility
	 * clause, so neither can drift from the other.
	 *
	 * @param string $slug The `product_cat` term slug.
	 * @return int[] The product ids in custom order, empty for an unknown series.
	 */
	private function series_member_ids( string $slug ): array {
		if ( '' === $slug ) {
			return array();
		}

		$current_lang = \MetalDivider\Site\I18n\Languages::current();
		$tax_field    = 'slug';
		$tax_terms    = $slug;

		if ( 'en' !== $current_lang && \function_exists( 'has_filter' ) && \has_filter( 'wpml_object_id' ) ) {
			$en_term = \MetalDivider\Site\I18n\Languages::with_language(
				'en',
				static function () use ( $slug ) {
					return \get_term_by( 'slug', $slug, 'product_cat' );
				}
			);
			if ( $en_term instanceof \WP_Term && (int) $en_term->term_id > 0 ) {
				$tr_term_id = \MetalDivider\Site\I18n\Languages::term_translation( (int) $en_term->term_id, 'product_cat', $current_lang );
				if ( $tr_term_id > 0 ) {
					$tax_field = 'term_id';
					$tax_terms = $tr_term_id;
				}
			}
		}

		$tax_query = array(
			array(
				'taxonomy'         => 'product_cat',
				'field'            => $tax_field,
				'terms'            => $tax_terms,
				'include_children' => false,
			),
		);
		$excluded  = $this->catalog_excluded_term_ids();
		if ( array() !== $excluded ) {
			$tax_query[] = array(
				'taxonomy'         => 'product_visibility',
				'field'            => 'term_taxonomy_id',
				'terms'            => $excluded,
				'operator'         => 'NOT IN',
				'include_children' => false,
			);
		}
		$ids = \get_posts(
			array(
				'post_type'        => 'product',
				'post_status'      => 'publish',
				'numberposts'      => -1,
				'fields'           => 'ids',
				'orderby'          => array(
					'menu_order' => 'ASC',
					'title'      => 'ASC',
				),
				'no_found_rows'    => true,
				'suppress_filters' => false,
				'tax_query'        => $tax_query, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- the editorial faces' only source of membership.
			)
		);
		return array_map( 'intval', $ids );
	}
	/**
	 * The adjacent patterns of one pattern: its own series' other members.
	 *
	 * The PDP's heading reads "Adjacent patterns in this family", and that is
	 * what this returns — the patterns in the same `product_cat` series, in
	 * the owner's curated `menu_order`, minus the pattern itself.
	 *
	 * Why not `wc_get_related_products()`: that function unions the shared
	 * categories with the shared *tags* and then shuffles the result
	 * (wc-product-functions.php: `woocommerce_product_related_posts_relate_by_tag`,
	 * `woocommerce_product_related_posts_shuffle`), so its answer can leave
	 * the family the heading names and can differ on every page load.
	 * Measured 2026-10-30 on the dev store: BirdBlindC (Abstract, term 18)
	 * returned Arboreal I, Bluestem, Dora and Creative Moment, while the old
	 * site's own page for that pattern returned Apiary, Zelda, Winter
	 * Branches and Wild Spinach — all Abstract members, curated order. The
	 * heading, the old behaviour and this site's single source of pattern
	 * classification (the Woo series) all say "same family", so that is what
	 * this returns.
	 *
	 * @param int $post_id The pattern whose neighbours to list.
	 * @param int $limit   Maximum neighbours.
	 * @return int[] The neighbouring product ids, empty when the pattern has no series.
	 */
	public function adjacent( int $post_id, int $limit ): array {
		$candidates = array();
		foreach ( $this->series_slugs( $post_id ) as $slug ) {
			foreach ( $this->series_member_ids( $slug ) as $id ) {
				if ( $id === $post_id || in_array( $id, $candidates, true ) ) {
					continue;
				}
				$candidates[] = $id;
			}
		}

		if ( array() === $candidates ) {
			return array();
		}

		// When the current pattern carries a numeric open_area (130 of 146
		// patterns), rank same-series neighbours by ascending open-area
		// proximity so architects compare similar privacy/daylight ratios,
		// breaking ties by curated menu_order. The 16 "On request" patterns
		// keep the curated series menu_order directly.
		$self_raw = \function_exists( 'get_post_meta' ) ? \get_post_meta( $post_id, 'open_area', true ) : '';
		if ( is_scalar( $self_raw ) && '' !== trim( (string) $self_raw ) && is_numeric( $self_raw ) ) {
			$self_oa = (float) $self_raw;
			$scored  = array();
			foreach ( $candidates as $index => $cand_id ) {
				$cand_raw = \get_post_meta( $cand_id, 'open_area', true );
				$has_num  = is_scalar( $cand_raw ) && '' !== trim( (string) $cand_raw ) && is_numeric( $cand_raw );
				$scored[] = array(
					'id'      => $cand_id,
					'missing' => $has_num ? 0 : 1,
					'diff'    => $has_num ? abs( (float) $cand_raw - $self_oa ) : PHP_FLOAT_MAX,
					'index'   => $index,
				);
			}
			usort(
				$scored,
				static function ( array $a, array $b ): int {
					if ( $a['missing'] !== $b['missing'] ) {
						return $a['missing'] <=> $b['missing'];
					}
					if ( $a['diff'] !== $b['diff'] ) {
						return $a['diff'] <=> $b['diff'];
					}
					return $a['index'] <=> $b['index'];
				}
			);
			$candidates = array_map( static fn( array $row ): int => $row['id'], $scored );
		}

		return $limit > 0 ? array_slice( $candidates, 0, $limit ) : $candidates;
	}

	/**
	 * The `product_cat` slugs a pattern belongs to.
	 *
	 * A pattern can sit in more than one series; the first is its own family
	 * and the rest are cross-listings. They are returned in the term order
	 * WordPress gives, which for this catalogue is the order the owner
	 * assigned, so a pattern in two series leads with the one it was filed
	 * under.
	 *
	 * @param int $post_id The product id.
	 * @return string[] The series slugs, empty when the product has none.
	 */
	private function series_slugs( int $post_id ): array {
		$terms = \get_the_terms( $post_id, 'product_cat' );
		if ( ! is_array( $terms ) ) {
			return array();
		}
		$out = array();
		foreach ( $terms as $term ) {
			$canonical = self::canonical_series_slug( $term );
			if ( '' !== $canonical ) {
				$out[] = $canonical;
			} elseif ( '' !== $term->slug ) {
				$out[] = (string) $term->slug;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * The `product_visibility` term ids WooCommerce's catalog excludes.
	 *
	 * Empty when WooCommerce is absent (the face then renders the term's
	 * members unfiltered rather than nothing) and empty when the taxonomy has
	 * no `exclude-from-catalog` term, which is WooCommerce's own answer.
	 *
	 * @return int[] The excluded term taxonomy ids.
	 */
	private function catalog_excluded_term_ids(): array {
		if ( ! \function_exists( 'wc_get_product_visibility_term_ids' ) ) {
			return array();
		}
		$ids = \wc_get_product_visibility_term_ids();
		if ( ! is_array( $ids ) || empty( $ids['exclude-from-catalog'] ) ) {
			return array();
		}
		return array( (int) $ids['exclude-from-catalog'] );
	}

	/**
	 * One pattern tile and its lightbox, for the pattern library.
	 *
	 * @param int    $post_id The product id.
	 * @param string $panel   The panel's label (the tile's category and the lightbox eyebrow).
	 * @return string The tile, empty when the product cannot be drawn.
	 */
	private function tile( int $post_id, string $panel ): string {
		return $this->cards->tile( $post_id, $panel );
	}

	/**
	 * How many catalog-visible patterns the site carries — the sidebar's "All
	 * Patterns" count, which the two catalog faces had written as a literal
	 * 146 (right once, stale the first time a pattern was unpublished).
	 *
	 * The number has to be the same set the shop archive paginates, so it
	 * applies WooCommerce's catalog visibility (a product hidden from the
	 * catalog is not on the archive and must not be in its total) and not
	 * `wp_count_posts()`, which counts every published product regardless.
	 *
	 * @return string The count.
	 */
	public function total(): string {
		$tax_query = array();
		$excluded  = $this->catalog_excluded_term_ids();
		if ( array() !== $excluded ) {
			$tax_query[] = array(
				'taxonomy'         => 'product_visibility',
				'field'            => 'term_taxonomy_id',
				'terms'            => $excluded,
				'operator'         => 'NOT IN',
				'include_children' => false,
			);
		}
		$ids = \get_posts(
			array(
				'post_type'        => 'product',
				'post_status'      => 'publish',
				'numberposts'      => -1,
				'fields'           => 'ids',
				'orderby'          => 'none',
				'no_found_rows'    => true,
				'suppress_filters' => false,
				'tax_query'        => $tax_query, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- one bounded id projection, memoized per request.
			)
		);
		return (string) count( $ids );
	}

	/**
	 * How many tiles one custom-screens panel renders: the same query and the
	 * same curation the tiles use, so a panel's badge cannot disagree with
	 * its grid.
	 *
	 * @param array<string, mixed>|string $atts Shortcode attributes: term (required), limit.
	 * @return string The count.
	 */
	public function group_count( $atts = array() ): string {
		$atts = \shortcode_atts(
			array(
				'term'  => '',
				'limit' => '0',
			),
			(array) $atts,
			self::GROUP_COUNT
		);
		return (string) count(
			$this->tile_ids(
				\sanitize_title( (string) $atts['term'] ),
				(int) $atts['limit']
			)
		);
	}

	/**
	 * The main archive query's search and sort inputs.
	 *
	 * @param \WP_Query $query The query being prepared.
	 */
	public function filter_query( $query ): void {
		if ( is_admin() || ! $query->is_main_query() ) {
			return;
		}
		if ( ! $query->is_post_type_archive( 'product' ) && ! $query->is_tax( 'product_cat' ) ) {
			return;
		}

		// The old collection rendered 24 patterns per page — the live
		// /collections/pattern-abstract shows 24 .pattern-card items and a
		// "1 2 3 4 Next" pager, /collections/all the same (measured in real
		// Chrome 2026-10-26). 21 put one row fewer on every page and added
		// two pages to the series pager.
		$query->set( 'posts_per_page', 24 );

		$search = $this->requested_search();
		if ( '' !== $search ) {
			$query->set( 's', $search );
		}

		$tier = self::requested_open_area();
		if ( '' !== $tier ) {
			$existing = $query->get( 'meta_query' );
			$area     = self::area_clause( $tier );
			$query->set(
				'meta_query',
				$existing ? array(
					'relation' => 'AND',
					$existing,
					$area,
				) : array( $area )
			);
		}

		$sort = $this->requested_sort();
		switch ( $sort ) {
			case 'title-descending':
				$query->set( 'orderby', 'title' );
				$query->set( 'order', 'DESC' );
				break;
			case 'created-descending':
				$query->set( 'orderby', 'date' );
				$query->set( 'order', 'DESC' );
				break;
			default:
				$query->set( 'orderby', 'title' );
				$query->set( 'order', 'ASC' );
				break;
		}
	}

	/**
	 * The selected catalog open-area band, or an empty string for all patterns.
	 */
	public static function requested_open_area(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public catalog filter.
		$tier = isset( $_GET['open_area'] ) && is_string( $_GET['open_area'] ) ? \sanitize_key( \wp_unslash( $_GET['open_area'] ) ) : '';
		return in_array( $tier, array( 'dense', 'balanced', 'open', 'on-request' ), true ) ? $tier : '';
	}

	/**
	 * Returns the published-pattern archive URL for a menu band.
	 *
	 * @param array<string, mixed>|string $atts Shortcode attributes.
	 */
	public function open_area_url( $atts = array() ): string {
		$tier = (string) ( ( (array) $atts )['tier'] ?? '' );
		$link = \MetalDivider\Site\I18n\Languages::home_url( '/patterns/' );
		return \esc_url( in_array( $tier, array( 'dense', 'balanced', 'open', 'on-request' ), true ) ? \add_query_arg( 'open_area', $tier, $link ) : $link );
	}

	/**
	 * ARIA state of one native submit button in the open-area filter group.
	 *
	 * @param array<string, mixed>|string $atts Shortcode attributes.
	 */
	public function open_area_pressed( $atts = array() ): string {
		$tier = (string) ( ( (array) $atts )['tier'] ?? '' );
		return self::requested_open_area() === $tier ? 'true' : 'false';
	}

	/**
	 * A missing measurement is its own band. Decimal comparisons keep fractional Woo measurements.
	 *
	 * @param string $tier Selected catalog band.
	 * @return array<string|int, mixed>
	 */
	private static function area_clause( string $tier ): array {
		$field = array( 'key' => 'open_area' );
		if ( 'on-request' === $tier ) {
			return array(
				'relation' => 'OR',
				$field + array( 'compare' => 'NOT EXISTS' ),
				$field + array(
					'value'   => '',
					'compare' => '=',
				),
			);
		}
		$numeric = $field + array( 'type' => 'DECIMAL(7,3)' );
		if ( 'open' === $tier ) {
			return $numeric + array(
				'value'   => 36,
				'compare' => '>=',
			);
		}
		$lower = 'dense' === $tier ? $field + array(
			'value'   => '',
			'compare' => '!=',
		) : $numeric + array(
			'value'   => 21,
			'compare' => '>=',
		);
		$upper = $numeric + array(
			'value'   => 'dense' === $tier ? 21 : 36,
			'compare' => '<',
		);
		return array(
			'relation' => 'AND',
			$lower,
			$upper,
		);
	}

	/**
	 * The order this request asked for, as one of SORT_VALUES.
	 *
	 * The tools' two forms each submit alone, so the sort menu must know
	 * which option the archive is actually ordered by, and anything the
	 * request does not name — or names unrecognisably — is the default. One
	 * reader for both the query and the menu, so the selected option can
	 * never claim an order the archive did not apply.
	 *
	 * @return string One of SORT_VALUES.
	 */
	private function requested_sort(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only ordering choice, no state change.
		$raw = isset( $_GET['sort_by'] ) ? \sanitize_text_field( \wp_unslash( (string) $_GET['sort_by'] ) ) : '';
		return in_array( $raw, self::SORT_VALUES, true ) ? $raw : self::SORT_DEFAULT;
	}

	/**
	 * The order the request named, '' when it named none or named one the
	 * archive does not apply.
	 *
	 * Distinct from requested_sort() on purpose: that one answers "what do I
	 * order by" and falls back to the default, this one answers "did the
	 * visitor choose an order" and has to stay empty when they did not — an
	 * order the request never named must not be written into a hidden field
	 * or a link, or the default would be pinned into every later submission.
	 *
	 * @return string One of SORT_VALUES, or ''.
	 */
	private function named_sort(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only ordering choice, no state change.
		$raw = isset( $_GET['sort_by'] ) ? \sanitize_text_field( \wp_unslash( (string) $_GET['sort_by'] ) ) : '';
		return in_array( $raw, self::SORT_VALUES, true ) ? $raw : '';
	}

	/**
	 * The search this request asked for.
	 *
	 * Reads `pattern_search` first (the archive search control) and falls back
	 * to `q` (the predictive-search modal form when submitted with Enter), so
	 * `/<lang>/patterns/?q=...` filters the query, updates the result summary,
	 * preserves the search across sort changes, and refills the input.
	 *
	 * @return string The sanitized term, '' when the request names none.
	 */
	private function requested_search(): string {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only display of the query the filter already read.
		$term = isset( $_GET['pattern_search'] ) ? trim( \sanitize_text_field( \wp_unslash( (string) $_GET['pattern_search'] ) ) ) : '';
		if ( '' === $term && isset( $_GET['q'] ) ) {
			$term = trim( \sanitize_text_field( \wp_unslash( (string) $_GET['q'] ) ) );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		return $term;
	}

	/**
	 * Expands WP_Query's native text search so native-language motif and series
	 * terms across all 9 languages also match pattern `motifs` ACF meta,
	 * `product_cat` series assignments, and canonical English title stems.
	 *
	 * Pattern titles keep their proper English design names (`Leaf Skeleton`,
	 * `Bamboo`, `Skyfall Gradient`), so a raw title/content `LIKE` misses
	 * queries like `树叶`, `竹`, `几何`, `Blätter`, or `أوراق شجر`. Wrapping the
	 * OR branch inside `posts_search` preserves WPML's language filter,
	 * `post_status = 'publish'`, and `exclude-from-catalog` visibility across
	 * the main archive, Woo Store API, and core `/wp/v2/search`.
	 *
	 * @param string    $search WordPress's assembled search SQL fragment.
	 * @param \WP_Query $query  The active WP_Query instance.
	 * @return string Expanded SQL fragment when semantic targets match, unchanged otherwise.
	 */
	public function expand_semantic_product_search( string $search, \WP_Query $query ): string {
		if ( '' === trim( $search ) || ! $this->query_targets_products( $query ) ) {
			return $search;
		}
		$raw_term = $query->get( 's' );
		if ( ! is_string( $raw_term ) || '' === trim( $raw_term ) ) {
			return $search;
		}

		$targets = self::resolve_semantic_targets( $raw_term );
		if ( array() === $targets['motifs'] && array() === $targets['series'] && array() === $targets['keywords'] ) {
			return $search;
		}

		global $wpdb;
		if ( ! isset( $wpdb ) || ! $wpdb instanceof \wpdb || '' === $wpdb->posts ) {
			return $search;
		}

		$clauses = $this->build_semantic_sql_clauses( $wpdb, $targets );
		if ( array() === $clauses ) {
			return $search;
		}

		$product_type_check = (string) $wpdb->prepare( "%i.post_type = 'product'", $wpdb->posts );
		if ( '' === $product_type_check ) {
			return $search;
		}

		$product_branch = sprintf(
			'(%s AND (%s))',
			$product_type_check,
			implode( ' OR ', $clauses )
		);

		$matches = array();
		if ( 1 === preg_match( '/^(.*?)\s+AND\s+\(([^()]*\.post_password\s*=\s*\'\')\)\s*$/s', $search, $matches ) ) {
			$inner = (string) preg_replace( '/^\s*AND\s+/i', '', trim( $matches[1] ) );
			if ( '' !== $inner ) {
				return ' AND ( ' . $inner . ' OR ' . $product_branch . ' ) AND (' . $matches[2] . ') ';
			}
		}

		$inner = (string) preg_replace( '/^\s*AND\s+/i', '', trim( $search ) );
		if ( '' === $inner ) {
			return $search;
		}
		return ' AND ( ' . $inner . ' OR ' . $product_branch . ' ) ';
	}

	/**
	 * Resolves a raw search string into canonical motif keys, series slugs, and
	 * English title stems across all 9 supported languages.
	 *
	 * @param string $raw_query Raw visitor search query.
	 * @return array{motifs: list<string>, series: list<string>, keywords: list<string>}
	 */
	public static function resolve_semantic_targets( string $raw_query ): array {
		$normalized = self::lowercase( trim( $raw_query ) );
		if ( '' === $normalized ) {
			return array(
				'motifs'   => array(),
				'series'   => array(),
				'keywords' => array(),
			);
		}

		$raw_tokens = preg_split( '/[\s,.;:!?\/|｜\-_"\'“”‘’«»„‟()\[\]]+/u', $normalized, -1, PREG_SPLIT_NO_EMPTY );
		$tokens     = is_array( $raw_tokens ) ? $raw_tokens : array( $normalized );
		$motifs     = array();
		$series     = array();
		$keywords   = array();

		foreach ( self::semantic_index() as $phrase => $entry ) {
			if ( ! self::phrase_matches_query( $phrase, $normalized, $tokens ) ) {
				continue;
			}
			foreach ( $entry['motifs'] as $motif ) {
				$motifs[ $motif ] = true;
			}
			foreach ( $entry['series'] as $series_slug ) {
				$series[ $series_slug ] = true;
			}
			foreach ( $entry['keywords'] as $keyword ) {
				$keywords[ $keyword ] = true;
			}
		}

		return array(
			'motifs'   => array_keys( $motifs ),
			'series'   => array_keys( $series ),
			'keywords' => array_keys( $keywords ),
		);
	}

	/**
	 * Whether a WP_Query searches products (main archive, series tax, Woo Store
	 * API, or core multi-type REST search).
	 *
	 * @param \WP_Query $query Active query.
	 * @return bool
	 */
	private function query_targets_products( \WP_Query $query ): bool {
		$post_type = $query->get( 'post_type' );
		if ( 'product' === $post_type ) {
			return true;
		}
		if ( is_array( $post_type ) && in_array( 'product', $post_type, true ) ) {
			return true;
		}
		return $query->is_post_type_archive( 'product' ) || $query->is_tax( 'product_cat' );
	}

	/**
	 * Builds prepared SQL predicates for matched motifs, series, and keywords.
	 *
	 * @param \wpdb                                                                     $wpdb    Global wpdb instance.
	 * @param array{motifs: list<string>, series: list<string>, keywords: list<string>} $targets Semantic targets.
	 * @return list<string>
	 */
	private function build_semantic_sql_clauses( \wpdb $wpdb, array $targets ): array {
		$clauses = array();

		if ( '' !== $wpdb->postmeta ) {
			foreach ( $targets['motifs'] as $motif ) {
				$like     = '%' . $wpdb->esc_like( '"' . $motif . '"' ) . '%';
				$prepared = (string) $wpdb->prepare(
					"EXISTS (SELECT 1 FROM %i md_pm WHERE md_pm.post_id = %i.ID AND md_pm.meta_key = 'motifs' AND md_pm.meta_value LIKE %s)",
					$wpdb->postmeta,
					$wpdb->posts,
					$like
				);
				if ( '' !== $prepared ) {
					$clauses[] = $prepared;
				}
			}
		}

		if ( '' !== $wpdb->term_relationships && '' !== $wpdb->term_taxonomy && '' !== $wpdb->terms && array() !== $targets['series'] ) {
			$slug_candidates = array();
			foreach ( $targets['series'] as $series_slug ) {
				$slug_candidates[ $series_slug ] = true;
				foreach ( \MetalDivider\Site\I18n\Languages::ALL as $code ) {
					$slug_candidates[ $series_slug . '-' . $code ] = true;
					$wpml_code                                     = \MetalDivider\Site\I18n\Languages::to_wpml( $code );
					$slug_candidates[ $series_slug . '-' . $wpml_code ] = true;
				}
			}
			$slug_equals = array();
			foreach ( array_keys( $slug_candidates ) as $candidate_slug ) {
				$eq = (string) $wpdb->prepare( 'md_t.slug = %s', $candidate_slug );
				if ( '' !== $eq ) {
					$slug_equals[] = $eq;
				}
			}
			if ( array() !== $slug_equals ) {
				$head = (string) $wpdb->prepare(
					"EXISTS (SELECT 1 FROM %i md_tr INNER JOIN %i md_tt ON md_tr.term_taxonomy_id = md_tt.term_taxonomy_id INNER JOIN %i md_t ON md_tt.term_id = md_t.term_id WHERE md_tr.object_id = %i.ID AND md_tt.taxonomy = 'product_cat' AND (",
					$wpdb->term_relationships,
					$wpdb->term_taxonomy,
					$wpdb->terms,
					$wpdb->posts
				);
				if ( '' !== $head ) {
					$clauses[] = $head . implode( ' OR ', $slug_equals ) . '))';
				}
			}
		}

		foreach ( $targets['keywords'] as $keyword ) {
			$like     = '%' . $wpdb->esc_like( $keyword ) . '%';
			$prepared = (string) $wpdb->prepare(
				'%i.post_title LIKE %s',
				$wpdb->posts,
				$like
			);
			if ( '' !== $prepared ) {
				$clauses[] = $prepared;
			}
		}

		return $clauses;
	}

	/**
	 * Checks whether a normalized synonym phrase matches the query safely.
	 *
	 * @param string             $phrase     Normalized index phrase.
	 * @param string             $normalized Normalized full query.
	 * @param array<int, string> $tokens     Tokenized query words.
	 * @return bool
	 */
	private static function phrase_matches_query( string $phrase, string $normalized, array $tokens ): bool {
		if ( '' === $phrase ) {
			return false;
		}
		if ( $phrase === $normalized ) {
			return true;
		}
		if ( 1 === preg_match( '/\p{Han}/u', $phrase ) ) {
			return str_contains( $normalized, $phrase );
		}
		if ( str_contains( $phrase, ' ' ) ) {
			return str_contains( $normalized, $phrase );
		}
		return in_array( $phrase, $tokens, true );
	}

	/**
	 * Builds (once per process) the 9-language synonym index from Dictionary
	 * motif/series labels plus natural morphological stems and plurals.
	 *
	 * @return array<string, array{motifs: list<string>, series: list<string>, keywords: list<string>}>
	 */
	private static function semantic_index(): array {
		if ( null !== self::$semantic_index ) {
			return self::$semantic_index;
		}

		$index          = array();
		$motif_to_extra = array(
			'abstract'      => array(
				'series'   => array( 'pattern-abstract' ),
				'keywords' => array( 'Abstract' ),
			),
			'organic'       => array(
				'series'   => array( 'pattern-organic' ),
				'keywords' => array( 'Organic' ),
			),
			'geometric'     => array(
				'series'   => array( 'pattern-geometric' ),
				'keywords' => array( 'Geometric' ),
			),
			'moroccan'      => array(
				'series'   => array( 'pattern-moroccan-arabic' ),
				'keywords' => array( 'Moroccan' ),
			),
			'arabic'        => array(
				'series'   => array( 'pattern-moroccan-arabic' ),
				'keywords' => array( 'Arabic' ),
			),
			'landscape'     => array(
				'series'   => array( 'pattern-landscape' ),
				'keywords' => array( 'Landscape' ),
			),
			'leaf'          => array(
				'series'   => array(),
				'keywords' => array( 'Leaf' ),
			),
			'vine'          => array(
				'series'   => array(),
				'keywords' => array( 'Vine' ),
			),
			'floral'        => array(
				'series'   => array(),
				'keywords' => array( 'Floral', 'Flower', 'Blossom' ),
			),
			'asian'         => array(
				'series'   => array( 'pattern-asian' ),
				'keywords' => array( 'Asian' ),
			),
			'vintage-retro' => array(
				'series'   => array( 'pattern-vintage-retro' ),
				'keywords' => array( 'Vintage', 'Retro' ),
			),
			'garden'        => array(
				'series'   => array(),
				'keywords' => array( 'Garden' ),
			),
			'bamboo'        => array(
				'series'   => array(),
				'keywords' => array( 'Bamboo' ),
			),
			'lattice'       => array(
				'series'   => array(),
				'keywords' => array( 'Lattice' ),
			),
			'perforated'    => array(
				'series'   => array( 'pattern-perforated' ),
				'keywords' => array( 'Perforated' ),
			),
		);

		foreach ( self::MOTIF_KEYS as $motif ) {
			$target = array(
				'motifs'   => array( $motif ),
				'series'   => $motif_to_extra[ $motif ]['series'],
				'keywords' => $motif_to_extra[ $motif ]['keywords'],
			);
			self::add_semantic_phrase( $index, $motif, $target );
			foreach ( \MetalDivider\Site\I18n\Languages::ALL as $lang ) {
				$label = \MetalDivider\Site\I18n\Dictionary::text( 'motif.' . $motif, $lang );
				self::add_semantic_label_variants( $index, $label, $target );
			}
		}

		$series_to_motifs = array(
			'pattern-abstract'        => array(
				'motifs'   => array( 'abstract' ),
				'keywords' => array( 'Abstract' ),
			),
			'pattern-geometric'       => array(
				'motifs'   => array( 'geometric' ),
				'keywords' => array( 'Geometric' ),
			),
			'pattern-moroccan-arabic' => array(
				'motifs'   => array( 'moroccan', 'arabic' ),
				'keywords' => array( 'Moroccan', 'Arabic' ),
			),
			'pattern-organic'         => array(
				'motifs'   => array( 'organic' ),
				'keywords' => array( 'Organic' ),
			),
			'pattern-perforated'      => array(
				'motifs'   => array( 'perforated' ),
				'keywords' => array( 'Perforated' ),
			),
			'pattern-gradient'        => array(
				'motifs'   => array(),
				'keywords' => array( 'Gradient' ),
			),
			'pattern-landscape'       => array(
				'motifs'   => array( 'landscape' ),
				'keywords' => array( 'Landscape' ),
			),
			'pattern-asian'           => array(
				'motifs'   => array( 'asian' ),
				'keywords' => array( 'Asian' ),
			),
			'pattern-vintage-retro'   => array(
				'motifs'   => array( 'vintage-retro' ),
				'keywords' => array( 'Vintage', 'Retro' ),
			),
		);

		foreach ( self::SERIES_ORDER as $series_slug ) {
			$short  = substr( $series_slug, strlen( 'pattern-' ) );
			$target = array(
				'motifs'   => $series_to_motifs[ $series_slug ]['motifs'],
				'series'   => array( $series_slug ),
				'keywords' => $series_to_motifs[ $series_slug ]['keywords'],
			);
			self::add_semantic_phrase( $index, $short, $target );
			foreach ( \MetalDivider\Site\I18n\Languages::ALL as $lang ) {
				$label = \MetalDivider\Site\I18n\Dictionary::text( 'series.' . $short, $lang );
				self::add_semantic_label_variants( $index, $label, $target );
			}
		}

		$aliases = array(
			'leaf'          => array(
				'树叶',
				'叶片',
				'叶',
				'leaves',
				'foliage',
				'hojas',
				'folhas',
				'blätter',
				'blaetter',
				'feuilles',
				'ورق',
				'أوراق',
				'اوراق',
				'ورقة',
				'شجر',
				'dedaunan',
				'lá',
			),
			'bamboo'        => array(
				'竹',
				'竹子',
				'竹叶',
				'bambu',
				'خيزران',
				'بامبو',
				'tre',
				'trúc',
			),
			'floral'        => array(
				'花卉',
				'花朵',
				'花',
				'flower',
				'flowers',
				'blossom',
				'botanical',
				'flores',
				'flor',
				'blumen',
				'blume',
				'fleurs',
				'fleur',
				'زهرة',
				'زهور',
				'ورد',
				'bunga-bunga',
				'hoa',
			),
			'vine'          => array(
				'藤蔓',
				'藤',
				'vines',
				'enredaderas',
				'vinhas',
				'ranken',
				'vignes',
				'كرمة',
				'dây leo',
			),
			'geometric'     => array(
				'几何',
				'geométricos',
				'geometrico',
				'geométricas',
				'geométrico',
				'géométriques',
				'geometrique',
				'هندسية',
				'hình học',
			),
			'moroccan'      => array(
				'摩洛哥',
				'marroquíes',
				'marroqui',
				'marroquinos',
				'marokkanische',
				'marocains',
				'مغربية',
				'ma-rốc',
				'ma rốc',
			),
			'arabic'        => array(
				'阿拉伯',
				'islamic',
				'árabes',
				'arabe',
				'arabes',
				'arabische',
				'عربية',
				'إسلامي',
				'اسلامي',
				'ả rập',
			),
			'perforated'    => array(
				'冲孔',
				'穿孔',
				'圆孔',
				'perforation',
				'perforados',
				'perfurados',
				'perforiert',
				'lochblech',
				'perforés',
				'perfore',
				'مثقبة',
				'perforasi',
				'đục lỗ',
			),
			'landscape'     => array(
				'山水',
				'风景',
				'景观',
				'mountain',
				'paisajes',
				'paisagens',
				'landschaften',
				'paysages',
				'طبيعة',
				'مناظر',
				'phong cảnh',
			),
			'asian'         => array(
				'东方',
				'中式',
				'亚洲',
				'oriental',
				'chinese',
				'japanese',
				'asiáticos',
				'asiatico',
				'asiatiques',
				'آسيوية',
				'شرقي',
				'á đông',
			),
			'vintage-retro' => array(
				'复古',
				'古典',
				'classic',
				'clásico',
				'clássico',
				'klassisch',
				'classique',
				'كلاسيكي',
				'ريترو',
				'antik',
				'cổ điển',
			),
			'abstract'      => array(
				'抽象',
				'abstractos',
				'abstratos',
				'abstraits',
				'تجريدية',
				'trừu tượng',
			),
			'organic'       => array(
				'自然',
				'有机',
				'nature',
				'natural',
				'orgánicos',
				'organico',
				'orgânicos',
				'organiques',
				'عضوية',
				'alami',
				'tự nhiên',
			),
			'garden'        => array(
				'园林',
				'花园',
				'庭院',
				'gardens',
				'jardines',
				'jardins',
				'gärten',
				'gaerten',
				'حدائق',
			),
			'lattice'       => array(
				'格栅',
				'网格',
				'花格',
				'grid',
				'mesh',
				'celosías',
				'celosia',
				'treliças',
				'trelica',
				'treillis',
				'مشربيات',
				'شبكة',
				'kisi',
				'mắt cáo',
			),
		);

		foreach ( $aliases as $motif => $words ) {
			$target = array(
				'motifs'   => array( $motif ),
				'series'   => $motif_to_extra[ $motif ]['series'],
				'keywords' => $motif_to_extra[ $motif ]['keywords'],
			);
			foreach ( $words as $word ) {
				self::add_semantic_phrase( $index, $word, $target );
			}
		}

		$gradient_target = array(
			'motifs'   => array(),
			'series'   => array( 'pattern-gradient' ),
			'keywords' => array( 'Gradient' ),
		);
		foreach (
			array(
				'渐变',
				'渐变色',
				'degradados',
				'degradado',
				'gradientes',
				'verlauf',
				'farbverlauf',
				'dégradés',
				'degrade',
				'متدرج',
				'متدرجة',
				'تدرج',
				'gradasi',
				'chuyển sắc',
			) as $gradient_word
		) {
			self::add_semantic_phrase( $index, $gradient_word, $gradient_target );
		}

		self::$semantic_index = $index;
		return self::$semantic_index;
	}

	/**
	 * Registers a Dictionary label and its split/stripped sub-phrases into the
	 * semantic index (e.g. "Vintage / Retro", "渐变系列" -> "渐变").
	 *
	 * @param array<string, array{motifs: list<string>, series: list<string>, keywords: list<string>}> $index  Index by reference.
	 * @param string                                                                                   $label  Raw Dictionary label.
	 * @param array{motifs: list<string>, series: list<string>, keywords: list<string>}                $target Target mapping.
	 */
	private static function add_semantic_label_variants( array &$index, string $label, array $target ): void {
		self::add_semantic_phrase( $index, $label, $target );

		if ( str_ends_with( $label, '系列' ) ) {
			$stem = substr( $label, 0, -strlen( '系列' ) );
			self::add_semantic_phrase( $index, $stem, $target );
		}

		$parts = preg_split( '/\s*(?:\/|&|\by\b|\be\b|\bet\b|与)\s*/iu', $label, -1, PREG_SPLIT_NO_EMPTY );
		if ( is_array( $parts ) && count( $parts ) > 1 ) {
			foreach ( $parts as $part ) {
				self::add_semantic_phrase( $index, $part, $target );
			}
		}
	}

	/**
	 * Merges one phrase into the semantic index.
	 *
	 * @param array<string, array{motifs: list<string>, series: list<string>, keywords: list<string>}> $index  Index by reference.
	 * @param string                                                                                   $phrase Candidate phrase.
	 * @param array{motifs: list<string>, series: list<string>, keywords: list<string>}                $target Target mapping.
	 */
	private static function add_semantic_phrase( array &$index, string $phrase, array $target ): void {
		$clean = self::lowercase( trim( $phrase ) );
		if ( '' === $clean ) {
			return;
		}
		if ( ! isset( $index[ $clean ] ) ) {
			$index[ $clean ] = array(
				'motifs'   => array(),
				'series'   => array(),
				'keywords' => array(),
			);
		}
		$index[ $clean ]['motifs']   = array_values( array_unique( array_merge( $index[ $clean ]['motifs'], $target['motifs'] ) ) );
		$index[ $clean ]['series']   = array_values( array_unique( array_merge( $index[ $clean ]['series'], $target['series'] ) ) );
		$index[ $clean ]['keywords'] = array_values( array_unique( array_merge( $index[ $clean ]['keywords'], $target['keywords'] ) ) );
	}

	/**
	 * UTF-8 lowercase helper.
	 *
	 * @param string $value Input string.
	 * @return string Lowercased string.
	 */
	private static function lowercase( string $value ): string {
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $value, 'UTF-8' ) : strtolower( $value );
	}

	/**
	 * A hidden field carrying one value of the *other* tool's form through a
	 * submission.
	 *
	 * The search box and the sort menu are two separate GET forms on the same
	 * archive. Each used to submit only its own control, so typing a search
	 * discarded the chosen order and changing the order discarded the search
	 * — and because the sort menu's own `selected` attribute was a literal in
	 * the template, it kept showing "A-Z" whatever order the archive was
	 * really using. `[md_preserve_param name="sort_by"]` prints the current
	 * order into the search form and vice versa, so either submission
	 * carries the other's state.
	 *
	 * @param array<string, mixed>|string $atts Shortcode attributes: name (required), except.
	 * @return string The hidden input, empty when there is nothing to carry.
	 */
	public function preserve_param( $atts = array() ): string {
		$atts = \shortcode_atts(
			array(
				'name'   => '',
				'except' => '',
			),
			(array) $atts,
			self::PRESERVE
		);
		$name = (string) $atts['name'];
		if ( '' === $name || $name === (string) $atts['except'] ) {
			return '';
		}
		$value = '';
		if ( 'pattern_search' === $name ) {
			$value = $this->requested_search();
		} elseif ( 'open_area' === $name ) {
			$value = self::requested_open_area();
		} elseif ( 'sort_by' === $name ) {
			// Only carry an order the request actually named: printing the
			// default would pin the default into every later submission.
			$value = $this->named_sort();
		}
		if ( '' === $value ) {
			return '';
		}
		return sprintf(
			'<input type="hidden" name="%s" value="%s">',
			\esc_attr( $name ),
			\esc_attr( $value )
		);
	}

	/**
	 * The search box's current term.
	 *
	 * @return string The escaped term, '' when the request names none.
	 */
	public function search_value(): string {
		$term = $this->requested_search();
		if ( '' === $term ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display of the native journal search query.
			$term = isset( $_GET['s'] ) ? \sanitize_text_field( \wp_unslash( (string) $_GET['s'] ) ) : '';
		}
		return \esc_attr( $term );
	}

	/**
	 * The address the archive's two tools submit to: this face's page one.
	 *
	 * Both forms carried `action=""`, which a browser resolves to the address
	 * it is on — page 2 included. Submitting a search from `/patterns/page/2/`
	 * therefore asked for `/patterns/page/2/?pattern_search=…`, and a search that
	 * matched one pattern has no page 2: WordPress resolves the page number
	 * against the narrowed result set and the visitor gets a 404 instead of
	 * the pattern they searched for. The same held on every series archive
	 * wide enough to paginate.
	 *
	 * The action is the face's own base address instead, so a submission
	 * always starts at page one and the pager's own links carry the page
	 * number: the series term's link on an archive (the series the request
	 * actually resolved to, never a literal), and the product archive's base
	 * on the shop — WooCommerce points that base at its shop page, so the
	 * shop's own address is what it answers with, one function and no branch
	 * on the shop id. The GET parameters are unaffected — the search box, the
	 * sort menu and `preserve_param()`'s hidden field still carry the state,
	 * and the action carries none of it, so a submission cannot resurrect a
	 * stale page number or drop a parameter the other control set.
	 *
	 * Neither answer carries a page suffix, so a submission from page 2
	 * resolves to page one without a suffix to strip here.
	 *
	 * @return string The escaped action URL, '' when this face has no base.
	 */
	public function archive_form_action(): string {
		$current = \get_queried_object();
		if ( $current instanceof \WP_Term && 'product_cat' === $current->taxonomy ) {
			$link = \get_term_link( $current );
			return \is_string( $link ) ? \esc_url( $link ) : '';
		}
		return $this->shop_base();
	}

	/**
	 * The shop's own base address, escaped — the product archive's link, which
	 * WooCommerce points at its shop page. '' when the post type carries no
	 * archive, the one case `get_post_type_archive_link()` answers `false` in.
	 *
	 * @return string The escaped URL, '' when there is none.
	 */
	private function shop_base(): string {
		$link = \get_post_type_archive_link( 'product' );
		return \is_string( $link ) ? \esc_url( $link ) : '';
	}

	/**
	 * The sort menu's `selected` attribute for one option.
	 *
	 * @param array<string, mixed>|string $atts Shortcode attributes: value (required).
	 * @return string ` selected` for the order in force, empty otherwise.
	 */
	public function sort_selected( $atts = array() ): string {
		$atts  = \shortcode_atts(
			array( 'value' => '' ),
			(array) $atts,
			self::SORT_SELECTED
		);
		$value = (string) $atts['value'];
		if ( '' === $value || ! in_array( $value, self::SORT_VALUES, true ) ) {
			return '';
		}
		return $value === $this->requested_sort() ? ' selected' : '';
	}

	/**
	 * One pattern card for the product the loop is on.
	 *
	 * @return string The card markup, empty outside a product.
	 */
	public function card(): string {
		$post = \get_post();
		if ( null === $post || 'product' !== $post->post_type ) {
			return '';
		}
		return $this->cards->catalog( (int) $post->ID );
	}

	/**
	 * The archive's pager, from the main query.
	 *
	 * @return string The nav, empty when there is one page or no query.
	 */
	public function pagination(): string {
		$query = $GLOBALS['wp_query'] ?? null;
		if ( ! $query instanceof \WP_Query ) {
			return '';
		}
		$total = (int) $query->max_num_pages;
		if ( $total < 2 ) {
			return '';
		}
		$lang  = \MetalDivider\Site\I18n\Languages::current();
		$links = \paginate_links(
			array(
				'total'     => $total,
				'current'   => max( 1, (int) \get_query_var( 'paged' ) ),
				'type'      => 'array',
				'prev_text' => 'en' === $lang ? 'Previous' : \MetalDivider\Site\I18n\Dictionary::text( 'pager_prev', $lang ),
				'next_text' => 'en' === $lang ? 'Next' : \MetalDivider\Site\I18n\Dictionary::text( 'pager_next', $lang ),
			)
		);
		if ( array() === $links ) {
			return '';
		}
		$aria = 'en' === $lang ? 'Pattern pages' : \esc_attr( \MetalDivider\Site\I18n\Dictionary::text( 'pager_aria', $lang ) );
		return '<nav class="pattern-catalog__pagination" aria-label="' . $aria . '">' . implode( '', $links ) . '</nav>';
	}

	/**
	 * The results bar's count and page position, from the main query.
	 *
	 * @return string The summary text.
	 */
	public function summary(): string {
		$query = $GLOBALS['wp_query'] ?? null;
		if ( ! $query instanceof \WP_Query ) {
			return '';
		}
		$found  = (int) $query->found_posts;
		$pages  = max( 1, (int) $query->max_num_pages );
		$page   = max( 1, (int) \get_query_var( 'paged' ) );
		$search = $this->requested_search();
		$lang   = \MetalDivider\Site\I18n\Languages::current();
		$noun   = 1 === $found
			? ( 'en' === $lang ? 'pattern' : \MetalDivider\Site\I18n\Dictionary::text( 'pattern_singular', $lang ) )
			: ( 'en' === $lang ? 'patterns' : \MetalDivider\Site\I18n\Dictionary::text( 'pattern_plural', $lang ) );
		if ( '' !== $search ) {
			$fmt = 'en' === $lang
				? 'Search results for "%1$s" — <strong>%2$d</strong> %3$s'
				: \MetalDivider\Site\I18n\Dictionary::text( 'catalog_search_summary', $lang );
			return sprintf( $fmt, \esc_html( $search ), $found, $noun );
		}
		$fmt = 'en' === $lang
			? 'Showing <strong>%1$d</strong> %2$s &middot; Page %3$d of %4$d'
			: \MetalDivider\Site\I18n\Dictionary::text( 'catalog_summary', $lang );
		return sprintf( $fmt, $found, $noun, $page, $pages );
	}

	/**
	 * The catalog's empty state, from the main query.
	 *
	 * Both faces rendered nothing at all when the query found no pattern: the
	 * results bar said "… 0 patterns" over an empty grid, and the pager did not
	 * print (`pagination()` needs two pages), so a visitor who searched for
	 * something the catalog does not carry got a heading, a zero, and the rest
	 * of the page — with no way back except the browser's own back button and
	 * no statement that the search had failed. The styling for this state was
	 * already in `pattern-grid.css` (`.pattern-catalog__empty`: the card
	 * surface, the Playfair heading, and the grid-span rule for sitting inside
	 * `.pattern-catalog__products`), so the markup that goes into it is what
	 * was missing.
	 *
	 * Two ways to arrive at nothing, and they need different wording:
	 *
	 * - a search that matched nothing — the visitor typed something, so the
	 *   state names the term and offers the way out: a link to this face's own
	 *   base address (`archive_form_action()`), which drops the search and the
	 *   order and returns to the full catalog;
	 * - a series with nothing in it, which the shop cannot reach (its series
	 *   links are the series with visible patterns) but a hand-typed archive
	 *   URL can. There is no term to clear, so the state says so and links the
	 *   shop, where every series that does carry patterns is listed.
	 *
	 * The condition is the query WordPress already ran, not a second query:
	 * `found_posts` is what the loop and the pager read, so the state can never
	 * appear beside a grid that has cards, or stay hidden beside an empty one.
	 * Rendering nothing when the query cannot be read keeps a template unit
	 * test (no `$wp_query`) from printing a state the visitor would never see.
	 *
	 * @return string The empty state, '' when the query found patterns.
	 */
	public function empty_state(): string {
		$query = $GLOBALS['wp_query'] ?? null;
		if ( ! $query instanceof \WP_Query || (int) $query->found_posts > 0 ) {
			return '';
		}
		$search = $this->requested_search();
		$lang   = \MetalDivider\Site\I18n\Languages::current();
		if ( '' !== $search ) {
			$title_fmt = 'en' === $lang
				? 'No patterns match &ldquo;%s&rdquo;'
				: \MetalDivider\Site\I18n\Dictionary::text( 'empty_search_title', $lang );
			$body_fmt  = 'en' === $lang
				? 'Try a pattern name or a family, or <a href="%s">clear the search</a> to see everything this page lists.'
				: \MetalDivider\Site\I18n\Dictionary::text( 'empty_search_body', $lang );
			return '<div class="pattern-catalog__empty" data-pattern-empty><h3>' .
				sprintf( $title_fmt, \esc_html( $search ) ) .
				'</h3><p>' .
				sprintf( $body_fmt, \esc_url( $this->archive_form_action() ) ) .
				'</p></div>';
		}
		$title_text = 'en' === $lang
			? 'No patterns here yet'
			: \esc_html( \MetalDivider\Site\I18n\Dictionary::text( 'empty_series_title', $lang ) );
		$body_fmt   = 'en' === $lang
			? 'This series carries no published patterns at the moment. <a href="%s">Browse all patterns</a> to find the families that do.'
			: \MetalDivider\Site\I18n\Dictionary::text( 'empty_series_body', $lang );
		return '<div class="pattern-catalog__empty" data-pattern-empty><h3>' .
			$title_text .
			'</h3><p>' .
			sprintf( $body_fmt, $this->shop_base() ) .
			'</p></div>';
	}
}
