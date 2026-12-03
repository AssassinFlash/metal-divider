<?php
/**
 * The value shortcodes the card partials call, and the render scope.
 *
 * @package MetalDivider\Site
 */

declare( strict_types = 1 );

namespace MetalDivider\Site\Presentation;

/**
 * The partials' data arm: every shortcode here prints a value and nothing
 * else — no element, no class, no attribute pair. The element around it, and
 * the class list that positions it, are the partial's (`Partials`).
 *
 * The split is the AGENTS §5 one, made mechanical: a value shortcode returns
 * escaped text, so a template can put it inside a heading, an attribute or a
 * URL without the caller deciding how to escape. Each one names the position
 * it is safe in:
 *
 * - `[md_pattern_id]`, `[md_pattern_image_width]`,
 *   `[md_pattern_image_height]`, `[md_media_width]`, `[md_media_height]` —
 *   integers, cast;
 * - `[md_pattern_permalink]`, `[md_pattern_image_url]`, `[md_media_url]` —
 *   URLs (`esc_url()`);
 * - `[md_pattern_code]`, `[md_pattern_family]`, `[md_pattern_series]`,
 *   `[md_pattern_best_fit]`, `[md_pattern_open_area]`, `[md_pattern_badge]`,
 *   `[md_pattern_image_alt]`, `[md_media_alt]`, `[md_pattern_context name="…"]`
 *   — HTML text (`esc_html()`, which escapes the quotes an attribute also
 *   needs, so a template may put one inside an attribute value);
 * - `[md_pattern_image_srcset sizes="…"]` — an attribute *pair*, empty when
 *   the image has no alternatives, so the attribute list stays in the
 *   template and only whether it exists travels.
 *
 * No value shortcode is ever written inside a `class` attribute: a class
 * token is the template's (AGENTS §5) and a data value in one is both a
 * design decision in PHP and, mechanically, a class the WindPress compiler
 * tries to build (`pattern-lightbox-thumb[md_media_state]` — measured, and the
 * reason the strip's selection state moved to the interaction layer, which
 * already sets it on open).
 *
 * A partial is rendered for one product (`Partials::render_post()`), so the
 * current post is the pattern being drawn and these need no arguments for
 * it. The values a *call site* supplies (the home card's eyebrow, the
 * panel's label, the thumbnail an image fragment draws) arrive through the
 * scope that render pushed — never through WooCommerce, because they are the
 * caller's wording and the caller's item, not the product's.
 *
 * The scope is instance state, so the class is testable without globals; the
 * site's one instance is `shared()`, because a shortcode can only reach the
 * object its global name was registered on. `Partials::shared()` builds
 * itself on that same instance, which is what makes a pushed frame visible to
 * the value shortcodes inside it.
 */
final class PartialFields {

	/**
	 * The current pattern's id.
	 */
	public const ID = 'md_pattern_id';

	/**
	 * The current pattern's short code.
	 */
	public const CODE = 'md_pattern_code';

	/**
	 * The current pattern's URL slug.
	 */
	public const SLUG = 'md_pattern_slug';

	/**
	 * The current pattern's canonical URL.
	 */
	public const PERMALINK = 'md_pattern_permalink';

	/**
	 * The current pattern's family (its series term's name).
	 */
	public const FAMILY = 'md_pattern_family';

	/**
	 * The current pattern's series word.
	 */
	public const SERIES = 'md_pattern_series';

	/**
	 * The current pattern's best-fit display word.
	 */
	public const BEST_FIT = 'md_pattern_best_fit';

	/**
	 * The current pattern's open-area wording.
	 */
	public const OPEN_AREA = 'md_pattern_open_area';

	/**
	 * The card's second badge (open area, or the fit word as "Effect").
	 */
	public const BADGE = 'md_pattern_badge';

	/**
	 * The current pattern's featured image URL.
	 */
	public const IMAGE_URL = 'md_pattern_image_url';

	/**
	 * The current pattern's featured image width.
	 */
	public const IMAGE_WIDTH = 'md_pattern_image_width';

	/**
	 * The current pattern's featured image height.
	 */
	public const IMAGE_HEIGHT = 'md_pattern_image_height';

	/**
	 * The current pattern's featured image alt text.
	 */
	public const IMAGE_ALT = 'md_pattern_image_alt';

	/**
	 * The current pattern's featured image `srcset`/`sizes` attributes.
	 */
	public const IMAGE_SRCSET = 'md_pattern_image_srcset';

	/**
	 * The 1:1 `srcset`/`sizes` pair for a square media box.
	 */
	public const SQUARE_SRCSET = 'md_pattern_square_srcset';

	/**
	 * A value the current render's call site supplied.
	 */
	public const CONTEXT = 'md_pattern_context';

	/**
	 * The current item's image URL.
	 */
	public const MEDIA_URL = 'md_media_url';

	/**
	 * The current item's image width.
	 */
	public const MEDIA_WIDTH = 'md_media_width';

	/**
	 * The current item's image height.
	 */
	public const MEDIA_HEIGHT = 'md_media_height';

	/**
	 * The current item's image alt text.
	 */
	public const MEDIA_ALT = 'md_media_alt';

	/**
	 * The current item's image dimensions, as an attribute pair or nothing.
	 */
	public const MEDIA_DIMENSIONS = 'md_media_dimensions';

	/**
	 * The current item's optional image attributes, as one suffix: the
	 * loading tier and, when the item declares them, the dimensions.
	 */
	public const MEDIA_ATTRIBUTES = 'md_media_attributes';

	/**
	 * The current item's `srcset`/`sizes` pair for one particular box, as an
	 * attribute pair or nothing.
	 */
	public const MEDIA_SRCSET = 'md_media_srcset';

	/**
	 * The current item's `srcset` list alone, for a `data-srcset` carrier.
	 */
	public const MEDIA_SRCSET_LIST = 'md_media_srcset_list';

	/**
	 * The current item's own link (a card that is not the current post).
	 */
	public const ITEM_LINK = 'md_item_link';

	/**
	 * The current item's display name (a related pattern's code, a series'
	 * term name) — the card's heading.
	 */
	public const MEDIA_NAME = 'md_media_name';

	/**
	 * The current item's body copy (a series' description); empty when the
	 * item carries none.
	 */
	public const MEDIA_TEXT = 'md_media_text';

	/**
	 * Original Woo attachment suffixes for the catalog plates outside the 01-400w finish-mask series.
	 * The seven detail references in this index are the pattern artwork itself.
	 * Source: data/media-final/products/<pattern>/manifest.json.
	 *
	 * @var array<string,string>
	 */
	private const ARCHIVED_PLATE_SUFFIXES = array(
		'akira'              => '01-500w',
		'alhambra'           => '04-500w',
		'athelstan'          => '01-500w',
		'atherton'           => '02-500w',
		'autumn-leaves'      => '01-500w',
		'aztec'              => '01-500w',
		'baleine'            => '01-1000w',
		'bamboo'             => '01-500w',
		'birds-nest'         => '01-500w',
		'breeze-block'       => '01-500w',
		'cellular-flow'      => '04-400w',
		'chase-blossom'      => '01-500w',
		'coconut-dreaming'   => '02-1000w',
		'davinci'            => '01-500w',
		'flight-path'        => '04-400w',
		'floral-geo'         => '03-500w',
		'forrest-perforated' => '02-1000w',
		'funk'               => '02-499w',
		'geo-criss-cross'    => '01-500w',
		'herringbone'        => '01-500w',
		'hiroko'             => '01-500w',
		'indian-nights'      => '01-500w',
		'kirra'              => '01-1000w',
		'kyoto-dynasty'      => '01-500w',
		'la-pente-gradient'  => '01-500w',
		'lace-circles'       => '01-500w',
		'leaf-skeleton'      => '04-500w',
		'leaf-vines'         => '03-500w',
		'licorice-fern'      => '01-500w',
		'lime-leaves'        => '01-494w',
		'lombok'             => '01-500w',
		'long-island'        => '01-500w',
		'lots-of-bubbles'    => '04-501w',
		'moroccan-love'      => '01-500w',
		'nara-gradient'      => '02-500w',
		'naughts-x-plus'     => '01-500w',
		'noodle'             => '01-500w',
		'painted-daisy'      => '01-500w',
		'papyrus'            => '02-500w',
		'pebble-creek'       => '02-500w',
		'poseidon'           => '03-500w',
		'quill'              => '01-500w',
		'ripples'            => '02-1000w',
		'skyfall-gradient'   => '01-500w',
		'square-rage'        => '01-500w',
		'sunfire'            => '04-500w',
		'the-vlahos'         => '01-499w',
		'tiger-lily'         => '04-500w',
		'tree-of-life'       => '01-1000w',
		'vines'              => '01-500w',
		'winderoo'           => '01-500w',
	);

	/**
	 * The render scope: one frame per render in progress, innermost last.
	 *
	 * @var list<array<string, mixed>>
	 */
	private array $scope = array();

	/**
	 * The request's instance, created on first use.
	 *
	 * @var self|null
	 */
	private static ?self $shared = null;

	/**
	 * The site's instance: the one the shortcodes are registered on, and the
	 * one a renderer must push its scope onto.
	 */
	public static function shared(): self {
		return self::$shared ??= new self();
	}

	/**
	 * Forgets the request's instance (tests only: the scope must not leak
	 * between cases).
	 */
	public static function forget(): void {
		self::$shared = null;
	}

	/**
	 * Adds the shortcodes.
	 */
	public function register(): void {
		\add_shortcode( self::ID, array( $this, 'id' ) );
		\add_shortcode( self::CODE, array( $this, 'code' ) );
		\add_shortcode( self::SLUG, array( $this, 'slug' ) );
		\add_shortcode( self::PERMALINK, array( $this, 'permalink' ) );
		\add_shortcode( self::FAMILY, array( $this, 'series_name' ) );
		\add_shortcode( self::SERIES, array( $this, 'series' ) );
		\add_shortcode( self::BEST_FIT, array( $this, 'best_fit' ) );
		\add_shortcode( self::OPEN_AREA, array( $this, 'open_area' ) );
		\add_shortcode( self::BADGE, array( $this, 'badge' ) );
		\add_shortcode( self::IMAGE_URL, array( $this, 'image_url' ) );
		\add_shortcode( 'md_pattern_stencil', array( $this, 'stencil' ) );
		\add_shortcode( self::IMAGE_WIDTH, array( $this, 'image_width' ) );
		\add_shortcode( self::IMAGE_HEIGHT, array( $this, 'image_height' ) );
		\add_shortcode( self::IMAGE_ALT, array( $this, 'image_alt' ) );
		\add_shortcode( self::IMAGE_SRCSET, array( $this, 'image_srcset' ) );
		\add_shortcode( self::SQUARE_SRCSET, array( $this, 'square_srcset' ) );
		\add_shortcode( self::CONTEXT, array( $this, 'context' ) );
		\add_shortcode( self::MEDIA_URL, array( $this, 'media_url' ) );
		\add_shortcode( self::MEDIA_WIDTH, array( $this, 'media_width' ) );
		\add_shortcode( self::MEDIA_HEIGHT, array( $this, 'media_height' ) );
		\add_shortcode( self::MEDIA_ALT, array( $this, 'media_alt' ) );
		\add_shortcode( self::MEDIA_DIMENSIONS, array( $this, 'media_dimensions' ) );
		\add_shortcode( self::MEDIA_ATTRIBUTES, array( $this, 'media_attributes' ) );
		\add_shortcode( self::MEDIA_SRCSET, array( $this, 'media_srcset' ) );
		\add_shortcode( self::MEDIA_SRCSET_LIST, array( $this, 'media_srcset_list' ) );
		\add_shortcode( self::ITEM_LINK, array( $this, 'item_link' ) );
		\add_shortcode( self::MEDIA_NAME, array( $this, 'media_name' ) );
		\add_shortcode( self::MEDIA_TEXT, array( $this, 'media_text' ) );
	}

	/**
	 * Pushes a scope frame; every `pop()` must match one.
	 *
	 * @param array<string, mixed> $frame The values this render supplies.
	 */
	public function push( array $frame ): void {
		$this->scope[] = $frame;
	}

	/**
	 * Pops the newest scope frame.
	 */
	public function pop(): void {
		array_pop( $this->scope );
	}

	/**
	 * A value from the current render's scope, '' when the key is absent or
	 * no render is in progress. The newest frame wins, so a fragment
	 * rendered from inside a partial sees its own values.
	 *
	 * @param string $key The scope key.
	 * @return string The value, '' for a non-scalar (use `list()` for those).
	 */
	public function value( string $key ): string {
		$found = $this->lookup( $key );
		return is_scalar( $found ) ? (string) $found : '';
	}

	/**
	 * A list from the current render's scope — the images a fragment renders
	 * one at a time, which `Partials::each()` walks.
	 *
	 * @param string $key The scope key.
	 * @return list<array<string, mixed>> The items, empty when the key holds no list.
	 */
	public function items( string $key ): array {
		$found = $this->lookup( $key );
		if ( ! is_array( $found ) ) {
			return array();
		}
		$items = array();
		foreach ( $found as $item ) {
			if ( is_array( $item ) ) {
				$items[] = $item;
			}
		}
		return $items;
	}

	/**
	 * A scalar fact about the product this render is drawing.
	 *
	 * `[md_if fact="family"]` asks this, and the value shortcode inside that
	 * row asks the same `PatternFacts` method, so a row is omitted only when
	 * the text it would print is empty. An unknown name is empty: a typo
	 * hides the row rather than printing a blank cell.
	 *
	 * @param string $name series, family, or best_fit.
	 * @return string The fact, '' when it is absent or the name is unknown.
	 */
	public function fact( string $name ): string {
		$id = $this->current();
		if ( $id <= 0 ) {
			return '';
		}
		if ( 'series' === $name ) {
			return PatternFacts::series( $id );
		}
		if ( 'family' === $name ) {
			return PatternFacts::series_name( $id );
		}
		if ( 'best_fit' === $name ) {
			return PatternFacts::best_fit( $id );
		}
		return '';
	}

	/**
	 * The newest frame's value for a key.
	 *
	 * @param string $key The scope key.
	 * @return mixed The raw value.
	 */
	private function lookup( string $key ): mixed {
		for ( $i = count( $this->scope ) - 1; $i >= 0; $i-- ) {
			if ( array_key_exists( $key, $this->scope[ $i ] ) ) {
				return $this->scope[ $i ][ $key ];
			}
		}
		return null;
	}

	/**
	 * The current pattern's id.
	 *
	 * @param array<string, mixed>|string $atts    Shortcode attributes (unused).
	 * @param string|null                 $content Enclosed content (unused).
	 */
	public function id( $atts = array(), ?string $content = '' ): string {
		unset( $atts, $content );
		return (string) $this->current();
	}

	/**
	 * The current pattern's code.
	 *
	 * @param array<string, mixed>|string $atts    Shortcode attributes (unused).
	 * @param string|null                 $content Enclosed content (unused).
	 */
	public function code( $atts = array(), ?string $content = '' ): string {
		unset( $atts, $content );
		return \esc_html( PatternFacts::code( $this->current() ) );
	}

	/**
	 * The current pattern's URL slug, derived from its canonical permalink.
	 *
	 * @param array<string, mixed>|string $atts    Shortcode attributes (unused).
	 * @param string|null                 $content Enclosed content (unused).
	 */
	public function slug( $atts = array(), ?string $content = '' ): string {
		unset( $atts, $content );
		$permalink = (string) \get_permalink( $this->current() );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- native URL path extraction works in both runtime and WP_Mock unit tests.
		$path = trim( (string) parse_url( $permalink, PHP_URL_PATH ), '/' );
		if ( '' === $path ) {
			return '';
		}
		$segments = explode( '/', $path );
		return \esc_attr( (string) end( $segments ) );
	}

	/**
	 * The current pattern's canonical URL.
	 *
	 * @param array<string, mixed>|string $atts    Shortcode attributes (unused).
	 * @param string|null                 $content Enclosed content (unused).
	 */
	public function permalink( $atts = array(), ?string $content = '' ): string {
		unset( $atts, $content );
		return \esc_url( (string) \get_permalink( $this->current() ) );
	}

	/**
	 * The current pattern's family: its series term's name, the word the
	 * card's Family row carries.
	 *
	 * The tag is `md_pattern_family` (the row's own label) and the method is
	 * `series_name()`; the name is not `family()` because PHPCompatibility's
	 * removed-extension sniff reads any call whose name starts with `fam` as
	 * the long-deleted FAM extension, static calls included.
	 *
	 * @param array<string, mixed>|string $atts    Shortcode attributes (unused).
	 * @param string|null                 $content Enclosed content (unused).
	 */
	public function series_name( $atts = array(), ?string $content = '' ): string {
		unset( $atts, $content );
		return \esc_html( PatternFacts::series_name( $this->current() ) );
	}

	/**
	 * The current pattern's series word.
	 *
	 * @param array<string, mixed>|string $atts    Shortcode attributes (unused).
	 * @param string|null                 $content Enclosed content (unused).
	 */
	public function series( $atts = array(), ?string $content = '' ): string {
		unset( $atts, $content );
		return \esc_html( PatternFacts::series( $this->current() ) );
	}

	/**
	 * The current pattern's best-fit display word.
	 *
	 * @param array<string, mixed>|string $atts    Shortcode attributes (unused).
	 * @param string|null                 $content Enclosed content (unused).
	 */
	public function best_fit( $atts = array(), ?string $content = '' ): string {
		unset( $atts, $content );
		return \esc_html( PatternFacts::best_fit( $this->current() ) );
	}

	/**
	 * The current pattern's open-area wording.
	 *
	 * @param array<string, mixed>|string $atts    Shortcode attributes (unused).
	 * @param string|null                 $content Enclosed content (unused).
	 */
	public function open_area( $atts = array(), ?string $content = '' ): string {
		unset( $atts, $content );
		return \esc_html( PatternFacts::open_area( $this->current() ) );
	}

	/**
	 * The card's second badge.
	 *
	 * @param array<string, mixed>|string $atts    Shortcode attributes (unused).
	 * @param string|null                 $content Enclosed content (unused).
	 */
	public function badge( $atts = array(), ?string $content = '' ): string {
		unset( $atts, $content );
		return \esc_html( PatternFacts::badge( $this->current() ) );
	}

	/**
	 * The featured image URL.
	 *
	 * @param array<string, mixed>|string $atts    Shortcode attributes (unused).
	 * @param string|null                 $content Enclosed content (unused).
	 */
	public function image_url( $atts = array(), ?string $content = '' ): string {
		unset( $atts, $content );
		return \esc_url( PatternFacts::image( $this->current(), (int) $this->value( 'image_id' ) )['url'] );
	}

	/**
	 * The Woo pattern's original line drawing for its editorial hover preview.
	 */
	public function stencil(): string {
		$id         = $this->current();
		$source     = \MetalDivider\Site\Seo\SpecCards::canonical_slug( $id );
		$attachment = 0;
		if ( '' !== $source ) {
			$key    = str_replace( '-architectural-metal-screen-pattern', '', $source );
			$suffix = self::ARCHIVED_PLATE_SUFFIXES[ $key ] ?? '01-400w';
			$plate  = \get_page_by_path( $source . '-' . $suffix, OBJECT, 'attachment' );
			if ( $plate instanceof \WP_Post && ( isset( self::ARCHIVED_PLATE_SUFFIXES[ $key ] ) || 'finish preview' === \get_post_meta( $plate->ID, '_md_role', true ) ) ) {
				$attachment = (int) $plate->ID;
			}
		}
		if ( 0 === $attachment && $id > 0 ) {
			$gallery = (string) \get_post_meta( $id, '_product_image_gallery', true );
			foreach ( array_filter( array_map( 'intval', explode( ',', $gallery ) ) ) as $candidate ) {
				if ( in_array( \get_post_meta( $candidate, '_md_role', true ), array( 'finish preview', 'cut sheet' ), true ) ) {
					$attachment = $candidate;
					break;
				}
			}
		}
		if ( 0 === $attachment ) {
			return '';
		}
		return \wp_get_attachment_image(
			$attachment,
			'medium',
			false,
			array(
				'class'   => 'md-ed-pattern-stencil',
				'role'    => 'presentation',
				'alt'     => '',
				'loading' => 'lazy',
				'sizes'   => '(min-width: 1181px) 20vw, (min-width: 681px) 40vw, 80vw',
			)
		);
	}

	/**
	 * The featured image width.
	 *
	 * @param array<string, mixed>|string $atts    Shortcode attributes (unused).
	 * @param string|null                 $content Enclosed content (unused).
	 */
	public function image_width( $atts = array(), ?string $content = '' ): string {
		unset( $atts, $content );
		return (string) PatternFacts::image( $this->current(), (int) $this->value( 'image_id' ) )['width'];
	}

	/**
	 * The featured image height.
	 *
	 * @param array<string, mixed>|string $atts    Shortcode attributes (unused).
	 * @param string|null                 $content Enclosed content (unused).
	 */
	public function image_height( $atts = array(), ?string $content = '' ): string {
		unset( $atts, $content );
		return (string) PatternFacts::image( $this->current(), (int) $this->value( 'image_id' ) )['height'];
	}

	/**
	 * The featured image's alt text: the pattern code, which is what the
	 * card's image announces (the lightbox and the gallery carry their own).
	 *
	 * @param array<string, mixed>|string $atts    Shortcode attributes (unused).
	 * @param string|null                 $content Enclosed content (unused).
	 */
	public function image_alt( $atts = array(), ?string $content = '' ): string {
		unset( $atts, $content );
		return \esc_html( PatternFacts::code( $this->current() ) );
	}

	/**
	 * `[md_pattern_image_srcset sizes="…"]`: the `srcset`/`sizes` attribute
	 * pair, or nothing. The attributes are written here rather than in the
	 * partial because whether they exist is a fact about the file
	 * (`PatternFacts::srcset()`), and an empty `srcset=""` would make the
	 * browser fetch nothing.
	 *
	 * @param array<string, mixed>|string $atts    Shortcode attributes: sizes.
	 * @param string|null                 $content Enclosed content (unused).
	 */
	public function image_srcset( $atts = array(), ?string $content = '' ): string {
		unset( $content );
		$atts       = \shortcode_atts( array( 'sizes' => '' ), (array) $atts, self::IMAGE_SRCSET );
		$attachment = (int) $this->value( 'image_id' );
		$pair       = $attachment > 0
			? PatternFacts::attachment_srcset( $attachment, (string) $atts['sizes'] )
			: PatternFacts::srcset( $this->current(), (string) $atts['sizes'] );
		if ( '' === $pair['srcset'] ) {
			return '';
		}
		return $this->attributes_for( $pair );
	}

	/**
	 * `[md_pattern_square_srcset sizes="…"]`: the 1:1 pair, or nothing.
	 *
	 * The catalog card's media box is `aspect-ratio: 1/1`, so the attachment's
	 * same-aspect ladder is the wrong shape for it — a portrait pattern hands
	 * the card a 480x960 file and `object-fit: cover` discards more than half.
	 * This pair names the square sides instead, and is empty when the corpus
	 * has not been regenerated yet; `card-catalog.html` therefore also carries
	 * the wide pair as its fallback.
	 *
	 * @param array<string, mixed>|string $atts    Shortcode attributes: sizes.
	 * @param string|null                 $content Enclosed content (unused).
	 */
	public function square_srcset( $atts = array(), ?string $content = '' ): string {
		unset( $content );
		$atts = \shortcode_atts( array( 'sizes' => '' ), (array) $atts, self::SQUARE_SRCSET );
		$pair = PatternFacts::square_srcset( $this->current(), (string) $atts['sizes'] );
		if ( '' === $pair['srcset'] ) {
			return '';
		}
		return $this->attributes_for( $pair );
	}

	/**
	 * `[md_pattern_context name="eyebrow"]`: a value the call site of the
	 * current render supplied. Empty outside a render that set the key.
	 *
	 * @param array<string, mixed>|string $atts    Shortcode attributes: name (required).
	 * @param string|null                 $content Enclosed content (unused).
	 */
	public function context( $atts = array(), ?string $content = '' ): string {
		unset( $content );
		$atts = \shortcode_atts( array( 'name' => '' ), (array) $atts, self::CONTEXT );
		$name = (string) $atts['name'];
		return '' === $name ? '' : \esc_html( $this->value( $name ) );
	}

	/**
	 * The current item's image URL.
	 *
	 * @param array<string, mixed>|string $atts    Shortcode attributes (unused).
	 * @param string|null                 $content Enclosed content (unused).
	 */
	public function media_url( $atts = array(), ?string $content = '' ): string {
		unset( $atts, $content );
		return \esc_url( $this->value( 'url' ) );
	}

	/**
	 * The current item's image width.
	 *
	 * @param array<string, mixed>|string $atts    Shortcode attributes (unused).
	 * @param string|null                 $content Enclosed content (unused).
	 */
	public function media_width( $atts = array(), ?string $content = '' ): string {
		unset( $atts, $content );
		return (string) (int) $this->value( 'width' );
	}

	/**
	 * The current item's image height.
	 *
	 * @param array<string, mixed>|string $atts    Shortcode attributes (unused).
	 * @param string|null                 $content Enclosed content (unused).
	 */
	public function media_height( $atts = array(), ?string $content = '' ): string {
		unset( $atts, $content );
		return (string) (int) $this->value( 'height' );
	}

	/**
	 * The current item's alt text.
	 *
	 * @param array<string, mixed>|string $atts    Shortcode attributes (unused).
	 * @param string|null                 $content Enclosed content (unused).
	 */
	public function media_alt( $atts = array(), ?string $content = '' ): string {
		unset( $atts, $content );
		return \esc_html( $this->value( 'alt' ) );
	}

	/**
	 * The current item's image dimensions as a `width`/`height` attribute
	 * pair, or nothing when the item declares none.
	 *
	 * A suffix like `[md_media_state]`'s rule: the attributes are emitted here
	 * rather than in the partial because whether they exist is a fact about
	 * the item, and `width="0" height="0"` describes no image.
	 *
	 * @param array<string, mixed>|string $atts    Shortcode attributes (unused).
	 * @param string|null                 $content Enclosed content (unused).
	 */
	public function media_dimensions( $atts = array(), ?string $content = '' ): string {
		unset( $atts, $content );
		return $this->dimension_suffix();
	}

	/**
	 * The `width`/`height` suffix, or '' when the item declares no size.
	 */
	private function dimension_suffix(): string {
		$width  = (int) $this->value( 'width' );
		$height = (int) $this->value( 'height' );
		if ( $width <= 0 || $height <= 0 ) {
			return '';
		}
		return sprintf( ' width="%d" height="%d"', $width, $height );
	}

	/**
	 * The current item's optional image attributes, as one suffix: the
	 * loading tier, then the dimensions when the item declares them.
	 *
	 * **One shortcode, not two, and that is a WordPress constraint, not a
	 * preference.** Two *adjacent* shortcodes in an HTML tag —
	 * `alt="[a]"[b][c]` — make `wp_kses_attr_parse()` fail on the element,
	 * which makes `do_shortcodes_in_html_tags()` entity-encode every bracket
	 * in it: nothing expands and the visitor gets the raw tags. Measured on
	 * the dev instance, 2026-10-26; a single suffix, or two separated by
	 * whitespace, expand normally. Whitespace is not an option here because
	 * it would land in the markup as a stray space or newline and the output
	 * has to stay byte-identical to the element this replaced.
	 *
	 * The two facts stay distinct — the loading tier is always emitted (every
	 * image is eager or lazy) and the dimensions only when the attachment
	 * metadata carries them — so the composition is a concatenation of two
	 * independent answers, not a merged decision.
	 *
	 * @param array<string, mixed>|string $atts    Shortcode attributes (unused).
	 * @param string|null                 $content Enclosed content (unused).
	 */
	public function media_attributes( $atts = array(), ?string $content = '' ): string {
		unset( $atts, $content );
		$loading = 'eager' === $this->value( 'priority' )
			? ' loading="eager" fetchpriority="high"'
			: ' loading="lazy"';
		$cutout  = '1' === $this->value( 'cutout' ) ? ' data-pdp-cutout' : '';
		return $loading . $this->dimension_suffix() . $cutout;
	}

	/**
	 * `[md_media_srcset sizes="…"]`: the current item's own `srcset`/`sizes`,
	 * as an attribute pair or nothing.
	 *
	 * `sizes` is the template's because it describes the *box*, and the box is
	 * a layout fact the volume stylesheet owns. The ladder itself is the
	 * attachment's, which is why this reads the item's id rather than the
	 * product's featured image — a tile's grid, its thumb frame and the
	 * lightbox strip each draw a different attachment.
	 *
	 * @param array<string, mixed>|string $atts    Shortcode attributes: sizes (required in practice).
	 * @param string|null                 $content Enclosed content (unused).
	 */
	public function media_srcset( $atts = array(), ?string $content = '' ): string {
		unset( $content );
		$atts = \shortcode_atts( array( 'sizes' => '' ), (array) $atts, self::MEDIA_SRCSET );
		// A caller that already resolved the pair for *this* box wins: it knows
		// which slot the image is drawn in, and only it can. The `sizes`
		// attribute is then ignored rather than merged — two sources of one
		// value is the drift this class exists to prevent.
		$given = $this->value_pair( 'srcset' );
		if ( '' !== $given['srcset'] ) {
			return $this->attributes_for( $given );
		}
		$pair = PatternFacts::attachment_srcset( (int) $this->value( 'id' ), (string) $atts['sizes'] );
		if ( '' === $pair['srcset'] ) {
			return '';
		}
		return $this->attributes_for( $pair );
	}

	/**
	 * The `srcset`/`sizes` attribute pair for a resolved ladder.
	 *
	 * @param array{srcset: string, sizes: string} $pair The ladder and its box.
	 */
	private function attributes_for( array $pair ): string {
		if ( '' === $pair['srcset'] ) {
			return '';
		}
		$attrs = ' srcset="' . \esc_attr( $pair['srcset'] ) . '"';
		if ( '' !== $pair['sizes'] ) {
			$attrs .= ' sizes="' . \esc_attr( $pair['sizes'] ) . '"';
		}
		return $attrs;
	}

	/**
	 * A list/scalar pair from the scope, as the `srcset` pair shape.
	 *
	 * @param string $key The scope key holding the `srcset` string.
	 * @return array{srcset: string, sizes: string}
	 */
	private function value_pair( string $key ): array {
		$raw = $this->lookup( $key );
		if ( ! is_array( $raw ) ) {
			return array(
				'srcset' => '',
				'sizes'  => '',
			);
		}
		return array(
			'srcset' => is_string( $raw['srcset'] ?? null ) ? $raw['srcset'] : '',
			'sizes'  => is_string( $raw['sizes'] ?? null ) ? $raw['sizes'] : '',
		);
	}

	/**
	 * `[md_media_srcset_list sizes="…"]`: the current item's switching
	 * carriers — ` data-srcset="…"` and ` data-sizes="…"` — or nothing.
	 *
	 * The interaction layer moves these two onto the stage when a strip button
	 * is pressed, so they travel together: a `data-srcset` without the
	 * `data-sizes` it was chosen for would hand the browser a 100vw hint.
	 *
	 * Both appear, or neither does. Returning `''` for "no ladder" would leave
	 * `data-srcset=""` in the markup, a carrier the interaction layer would
	 * have to special-case; the whole suffix is therefore the shortcode's, and
	 * the partial writes a shortcode directly after the previous attribute
	 * (measured: a shortcode adjacent to a closing quote expands, while two
	 * shortcodes or a quoted-empty pair adjacent to one do not).
	 *
	 * @param array<string, mixed>|string $atts    Shortcode attributes: sizes.
	 * @param string|null                 $content Enclosed content (unused).
	 */
	public function media_srcset_list( $atts = array(), ?string $content = '' ): string {
		unset( $content );
		$atts = \shortcode_atts( array( 'sizes' => '' ), (array) $atts, self::MEDIA_SRCSET_LIST );
		$pair = PatternFacts::attachment_srcset( (int) $this->value( 'id' ), (string) $atts['sizes'] );
		if ( '' === $pair['srcset'] ) {
			return '';
		}
		$suffix = ' data-srcset="' . \esc_attr( $pair['srcset'] ) . '"';
		if ( '' !== $pair['sizes'] ) {
			$suffix .= ' data-sizes="' . \esc_attr( $pair['sizes'] ) . '"';
		}
		return $suffix;
	}

	/**
	 * The current item's own link.
	 *
	 * The cards this serves list *other* things than the post being rendered
	 * — the PDP's related patterns, the hub's series — so their href is the
	 * item's, not `[md_pattern_permalink]`'s (which is always the current
	 * post).
	 *
	 * @param array<string, mixed>|string $atts    Shortcode attributes (unused).
	 * @param string|null                 $content Enclosed content (unused).
	 */
	public function item_link( $atts = array(), ?string $content = '' ): string {
		unset( $atts, $content );
		return \esc_url( $this->value( 'link' ) );
	}

	/**
	 * The current item's display name: the card's heading.
	 *
	 * @param array<string, mixed>|string $atts    Shortcode attributes (unused).
	 * @param string|null                 $content Enclosed content (unused).
	 */
	public function media_name( $atts = array(), ?string $content = '' ): string {
		unset( $atts, $content );
		return \esc_html( $this->value( 'name' ) );
	}

	/**
	 * The current item's body copy; the paragraph is rendered only when the
	 * item carries text, so a series without a description draws no empty
	 * line (the caller wraps it in `[md_if items=text]`).
	 *
	 * @param array<string, mixed>|string $atts    Shortcode attributes (unused).
	 * @param string|null                 $content Enclosed content (unused).
	 */
	public function media_text( $atts = array(), ?string $content = '' ): string {
		unset( $atts, $content );
		return \esc_html( $this->value( 'text' ) );
	}


	/**
	 * The product the current render is for: the id the renderer put in the
	 * scope, else the loop's own post (a partial rendered straight from a
	 * LiveCanvas loop rather than through `Partials::render_post()`).
	 *
	 * Reading the scope first is what makes a render deterministic: the
	 * renderer states which product it is drawing instead of inferring it
	 * from a global another plugin can move between two cards.
	 */
	private function current(): int {
		$scoped = $this->value( 'post_id' );
		return '' === $scoped ? (int) \get_the_ID() : (int) $scoped;
	}
}
