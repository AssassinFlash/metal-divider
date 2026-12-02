<?php
/**
 * Deterministic display-name cleaner and SEO Title/Meta Description generator
 * for all 146 stainless steel screen patterns (Ticket 09 approved matrix).
 *
 * @package MetalDivider\Site\Seo
 */

declare( strict_types = 1 );

namespace MetalDivider\Site\Seo;

/**
 * Pure domain rules for:
 * 1. Cleaning the 19 historical noisy pattern names (removing Corten mentions,
 *    third-party store suffixes, and redundant trailing category phrases) without
 *    ever mutating URL slugs (`post_name`).
 * 2. Computing the 6-branch (A–F) deterministic English SEO title (48–58 chars,
 *    100% unique across all 146 patterns).
 * 3. Computing the deterministic English SEO meta description (140–154 chars,
 *    never emitting fake `0%` for the 16 `On request` patterns).
 */
final class PatternMetadata {

	/**
	 * Canonical English product post title suffix appended after ` | `.
	 */
	public const POST_TITLE_SUFFIX = 'Architectural Metal Screen Pattern';

	/**
	 * Canonical site brand suffix appended to every pattern SEO title.
	 */
	public const BRAND_SUFFIX = 'MetalDivider';

	/**
	 * Exact 19 historical noisy pattern slugs mapped to their approved clean
	 * display names (4–20 chars, §3.1 of the Chester-approved SEO matrix).
	 *
	 * @var array<string, string>
	 */
	public const CLEAN_NAMES = array(
		'aztec-architectural-metal-screen-pattern'         => 'Aztec',
		'geo-criss-cross-architectural-metal-screen-pattern' => 'Geo Criss Cross',
		'indian-nights-architectural-metal-screen-pattern' => 'Indian Nights',
		'square-rage-architectural-metal-screen-pattern'   => 'Square Rage',
		'kyoto-dynasty-architectural-metal-screen-pattern' => 'Kyoto Dynasty',
		'baleine-architectural-metal-screen-pattern'       => 'Baleine',
		'tiger-lily-architectural-metal-screen-pattern'    => 'Tiger Lily',
		'la-pente-gradient-architectural-metal-screen-pattern' => 'La Pente Gradient',
		'nara-gradient-architectural-metal-screen-pattern' => 'Nara Gradient',
		'forrest-perforated-architectural-metal-screen-pattern' => 'Forrest Perforated',
		'lombok-architectural-metal-screen-pattern'        => 'Lombok',
		'winderoo-architectural-metal-screen-pattern'      => 'Winderoo',
		'chase-blossom-architectural-metal-screen-pattern' => 'Chase Blossom',
		'birds-nest-architectural-metal-screen-pattern'    => 'Birds Nest',
		'poseidon-architectural-metal-screen-pattern'      => 'Poseidon',
		'lace-circles-architectural-metal-screen-pattern'  => 'Lace Circles',
		'leaf-skeleton-architectural-metal-screen-pattern' => 'Leaf Skeleton',
		'leaf-vines-architectural-metal-screen-pattern'    => 'Leaf Vines',
		'funk-architectural-metal-screen-pattern'          => 'Funk',
	);

	/**
	 * Legacy noisy name prefixes previously stamped into attachment `_wp_attachment_image_alt`
	 * metadata across the 19 cleaned patterns (ordered longest-first per slug).
	 *
	 * @var array<string, list<string>>
	 */
	public const LEGACY_NOISY_PREFIXES = array(
		'aztec-architectural-metal-screen-pattern'         => array( 'Aztec Corten Steel', 'Aztec Corten' ),
		'geo-criss-cross-architectural-metal-screen-pattern' => array( 'Geo Criss Cross Corten Steel', 'Geo Criss Cross Corten' ),
		'indian-nights-architectural-metal-screen-pattern' => array( 'Indian Nights Corten Steel', 'Indian Nights Corten', 'Indian Nights Laser Cut Screens' ),
		'square-rage-architectural-metal-screen-pattern'   => array( 'Square Rage Decorative Screens Direct' ),
		'kyoto-dynasty-architectural-metal-screen-pattern' => array( 'Kyoto Dynasty Lasercut Decorative Screens', 'Kyoto Dynasty Laser Cut Decorative Screens' ),
		'baleine-architectural-metal-screen-pattern'       => array( 'Baleine Laser Cut Decorative Wall Art' ),
		'tiger-lily-architectural-metal-screen-pattern'    => array( 'Tiger Lily Decorative Screening Panel' ),
		'la-pente-gradient-architectural-metal-screen-pattern' => array( 'La Pente Gradient Screen Design' ),
		'nara-gradient-architectural-metal-screen-pattern' => array( 'Nara Decorative Gradient Screening', 'Nara Gradient Screening' ),
		'forrest-perforated-architectural-metal-screen-pattern' => array( 'Forrest Perforated Screens' ),
		'lombok-architectural-metal-screen-pattern'        => array( 'Lombok Decorative Garden Screen' ),
		'winderoo-architectural-metal-screen-pattern'      => array( 'Winderoo Decorative Room Divider' ),
		'chase-blossom-architectural-metal-screen-pattern' => array( 'Chase Blossom Decorative Screens' ),
		'birds-nest-architectural-metal-screen-pattern'    => array( 'Birds Nest Decorative Panel Designs' ),
		'poseidon-architectural-metal-screen-pattern'      => array( 'Poseidon Decorative Screens' ),
		'lace-circles-architectural-metal-screen-pattern'  => array( 'Lace Circles Laser Cut' ),
		'leaf-skeleton-architectural-metal-screen-pattern' => array( 'Leaf Skeleton Laser Cut' ),
		'leaf-vines-architectural-metal-screen-pattern'    => array( 'Leaf Vines Laser Cut' ),
		'funk-architectural-metal-screen-pattern'          => array( 'Funk Divider' ),
	);

	/**
	 * Normalizes a pattern attachment's `_wp_attachment_image_alt` string so legacy
	 * third-party store suffixes, Corten mentions, and noisy display-name prefixes are
	 * replaced with the pattern's canonical clean display name.
	 *
	 * @param string $slug       Canonical product `post_name`.
	 * @param string $clean_name Canonical clean display name.
	 * @param string $alt        Existing `_wp_attachment_image_alt` value.
	 */
	public static function clean_attachment_alt( string $slug, string $clean_name, string $alt ): string {
		if ( '' === trim( $alt ) ) {
			return $alt;
		}

		$norm_slug = strtolower( trim( $slug ) );
		$result    = $alt;
		$prefixes  = self::LEGACY_NOISY_PREFIXES[ $norm_slug ] ?? array();
		foreach ( $prefixes as $prefix ) {
			$pattern = '/^' . preg_quote( $prefix, '/' ) . '(?=\s|[|｜]|$)/iu';
			$next    = (string) preg_replace( $pattern, $clean_name, $result, 1 );
			if ( $next !== $result ) {
				$result = $next;
				break;
			}
		}

		$result = (string) preg_replace( '/\s+Decorative\s+Screens\s+Direct\b/iu', '', $result );
		$result = (string) preg_replace( '/\bCorten\s+Steel\b/iu', '', $result );
		$result = (string) preg_replace( '/\bCorten\b/iu', '', $result );
		$result = (string) preg_replace( '/ {2,}/u', ' ', $result );

		return trim( $result );
	}

	/**
	 * Resolves the canonical clean English display name (4–20 chars) for a pattern.
	 *
	 * Never modifies URL slugs; cleans the 19 approved slugs deterministically and
	 * strips any residual `| ...`, HTML entities, Corten, or third-party suffixes.
	 *
	 * @param string $slug      WordPress `post_name`.
	 * @param string $raw_title Current WordPress `post_title` or SKU.
	 */
	public static function clean_display_name( string $slug, string $raw_title ): string {
		$norm_slug = strtolower( trim( $slug ) );
		if ( isset( self::CLEAN_NAMES[ $norm_slug ] ) ) {
			return self::CLEAN_NAMES[ $norm_slug ];
		}

		$decoded = html_entity_decode( $raw_title, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8' );
		$parts   = (array) preg_split( '/\s*[|｜]\s*/u', $decoded, 2 );
		$name    = trim( (string) ( $parts[0] ?? '' ) );

		// Strip any residual forbidden metal or third-party brand suffix.
		$name = (string) preg_replace( '/\s+Decorative\s+Screens\s+Direct\b/iu', '', $name );
		$name = (string) preg_replace( '/\bCorten\s+Steel\b/iu', '', $name );
		$name = (string) preg_replace( '/\bCorten\b/iu', '', $name );
		$name = (string) preg_replace( '/ {2,}/u', ' ', $name );

		return trim( $name );
	}

	/**
	 * Builds the canonical English WordPress `post_title` (`{CleanName} | Architectural Metal Screen Pattern`).
	 *
	 * @param string $clean_name Clean pattern display name.
	 */
	public static function canonical_post_title( string $clean_name ): string {
		return trim( $clean_name ) . ' | ' . self::POST_TITLE_SUFFIX;
	}

	/**
	 * Parses a numeric open-area value strictly within (0, 100], or null for `On request`.
	 *
	 * @param string $raw_open_area Raw `open_area` post meta value.
	 */
	public static function parse_open_area( string $raw_open_area ): ?float {
		$trimmed = rtrim( trim( $raw_open_area ), '%' );
		if ( '' === $trimmed || ! is_numeric( $trimmed ) ) {
			return null;
		}
		$value = (float) $trimmed;
		if ( $value <= 0.0 || $value > 100.0 ) {
			return null;
		}
		return $value;
	}

	/**
	 * Builds the 6-branch (A–F) deterministic English SEO Title (48–58 chars) from §3.2:
	 *
	 * Numeric open area (rounded integer `%`):
	 * - A (`L <= 9`):     `{Name} ({OA}%) 304/316 Laser-Cut Screen — MetalDivider`
	 * - B (`10..14`):     `{Name} ({OA}%) 304/316 Screen Pattern — MetalDivider`
	 * - C (`15..20`):     `{Name} ({OA}%) 304/316 Screen — MetalDivider`
	 *
	 * On-request open area:
	 * - D (`L <= 10`):    `{Name} Custom 304/316 Laser-Cut Screen — MetalDivider`
	 * - E (`11..16`):     `{Name} 304/316 Laser-Cut Pattern — MetalDivider`
	 * - F (`17..20`):     `{Name} 304/316 Screen Pattern — MetalDivider`
	 *
	 * @param string $clean_name    Clean pattern display name.
	 * @param string $raw_open_area Raw `open_area` post meta value (or empty for On request).
	 */
	public static function build_seo_title( string $clean_name, string $raw_open_area ): string {
		$name = trim( $clean_name );
		$len  = mb_strlen( $name, 'UTF-8' );
		$oa   = self::parse_open_area( $raw_open_area );

		if ( null !== $oa ) {
			$oa_int = (int) round( $oa );
			if ( $len <= 9 ) {
				return sprintf( '%s (%d%%) 304/316 Laser-Cut Screen — %s', $name, $oa_int, self::BRAND_SUFFIX );
			}
			if ( $len <= 14 ) {
				return sprintf( '%s (%d%%) 304/316 Screen Pattern — %s', $name, $oa_int, self::BRAND_SUFFIX );
			}
			return sprintf( '%s (%d%%) 304/316 Screen — %s', $name, $oa_int, self::BRAND_SUFFIX );
		}

		if ( $len <= 10 ) {
			return sprintf( '%s Custom 304/316 Laser-Cut Screen — %s', $name, self::BRAND_SUFFIX );
		}
		if ( $len <= 16 ) {
			return sprintf( '%s 304/316 Laser-Cut Pattern — %s', $name, self::BRAND_SUFFIX );
		}
		return sprintf( '%s 304/316 Screen Pattern — %s', $name, self::BRAND_SUFFIX );
	}

	/**
	 * Builds the deterministic English Meta Description (strictly 140–154 chars across all 146 patterns).
	 *
	 * Numeric open-area patterns include `({OA}% open area, {density} density)`;
	 * the 16 `On request` patterns use `(custom open area scaled to panel)` with zero fake `0%`.
	 *
	 * @param string $clean_name     Clean pattern display name.
	 * @param string $raw_open_area  Raw `open_area` post meta value.
	 * @param string $visual_density Raw `visual_density` ACF key (`dense`, `balanced`, `open`, `custom`).
	 */
	public static function build_seo_description( string $clean_name, string $raw_open_area, string $visual_density ): string {
		$name = trim( $clean_name );
		$oa   = self::parse_open_area( $raw_open_area );

		if ( null !== $oa ) {
			$oa_int  = (int) round( $oa );
			$density = strtolower( trim( $visual_density ) );
			if ( ! in_array( $density, array( 'dense', 'balanced', 'open', 'custom' ), true ) ) {
				$density = $oa < 25.0 ? 'dense' : ( $oa <= 55.0 ? 'balanced' : 'open' );
			}
			$inner      = sprintf( '%d%% open area, %s density', $oa_int, $density );
			$candidates = array(
				sprintf( 'Custom %s laser-cut 304/316 stainless steel screen (%s) with welded frame & PVD finishes from Foshan. Quote in 1 business day.', $name, $inner ),
				sprintf( 'Custom %s laser-cut 304/316 stainless screen (%s) with welded frame & PVD finishes from Foshan. Quote in 1 business day.', $name, $inner ),
				sprintf( 'Custom %s 304/316 stainless steel screen (%s) with welded frame & PVD finishes from Foshan. Quote in 1 business day.', $name, $inner ),
				sprintf( 'Custom %s 304/316 stainless screen (%s) with welded frame & PVD finishes from Foshan. Quote in 1 business day.', $name, $inner ),
				sprintf( 'Custom %s 304/316 stainless screen (%s), welded frame & PVD finishes in Foshan. Quote in 1 business day.', $name, $inner ),
			);
		} else {
			$inner      = 'custom open area scaled to panel';
			$candidates = array(
				sprintf( 'Custom %s laser-cut 304/316 stainless screen (%s) with welded frame & PVD finishes from Foshan. Quote in 1 business day.', $name, $inner ),
				sprintf( 'Custom %s 304/316 stainless steel screen (%s) with welded frame & PVD finishes from Foshan. Quote in 1 business day.', $name, $inner ),
				sprintf( 'Custom %s 304/316 stainless screen (%s) with welded frame & PVD finishes from Foshan. Quote in 1 business day.', $name, $inner ),
				sprintf( 'Custom %s 304/316 screen (%s) with welded frame & PVD finishes from Foshan. Quote in 1 business day.', $name, $inner ),
				sprintf( 'Custom %s 304/316 screen (%s), welded frame & PVD finishes in Foshan. Quote in 1 business day.', $name, $inner ),
			);
		}

		foreach ( $candidates as $candidate ) {
			$length = mb_strlen( $candidate, 'UTF-8' );
			if ( $length >= 140 && $length <= 154 ) {
				return $candidate;
			}
		}

		foreach ( $candidates as $candidate ) {
			if ( mb_strlen( $candidate, 'UTF-8' ) <= 154 ) {
				return $candidate;
			}
		}

		return $candidates[ count( $candidates ) - 1 ];
	}

	/**
	 * Loads curated per-pattern English summaries from a JSON seed file.
	 *
	 * Supports:
	 * - Full Ticket 09 bundle (`{ "new_summaries": { slug: { "en": "..." } }, "repaired_existing_summaries": { slug: "..." } }`),
	 * - `{ "patterns": [ { "slug": "...", "summary": "..." } ] }` wrapper,
	 * - Direct `slug => summary` or `slug => { "en"|"summary": "..." }` maps.
	 *
	 * @param string $path Absolute JSON file path.
	 * @return array<string, string> Map of canonical slug => trimmed English summary text.
	 */
	public static function load_summaries_seed( string $path ): array {
		$decoded = self::decode_seed_json( $path );
		if ( null === $decoded ) {
			return array();
		}

		if ( isset( $decoded['new_summaries'] ) && is_array( $decoded['new_summaries'] ) ) {
			$out = self::extract_summary_map( $decoded['new_summaries'] );
			if ( isset( $decoded['repaired_existing_summaries'] ) && is_array( $decoded['repaired_existing_summaries'] ) ) {
				foreach ( self::extract_summary_map( $decoded['repaired_existing_summaries'] ) as $slug => $text ) {
					$out[ $slug ] = $text;
				}
			}
			return $out;
		}

		// Support `{ "patterns": ... }` wrapper if present.
		if ( isset( $decoded['patterns'] ) && is_array( $decoded['patterns'] ) ) {
			$decoded = $decoded['patterns'];
		}

		return self::extract_summary_map( $decoded );
	}

	/**
	 * Loads the set of repaired existing summaries (e.g. removing legacy false origin
	 * claims or series misattributions) that must always overwrite stale DB values.
	 *
	 * @param string $path Absolute JSON file path.
	 * @return array<string, string> Map of canonical slug => repaired English summary text.
	 */
	public static function load_repaired_summaries_seed( string $path ): array {
		$decoded = self::decode_seed_json( $path );
		if ( null === $decoded || ! isset( $decoded['repaired_existing_summaries'] ) || ! is_array( $decoded['repaired_existing_summaries'] ) ) {
			return array();
		}
		return self::extract_summary_map( $decoded['repaired_existing_summaries'] );
	}

	/**
	 * Decodes a local JSON seed file into an array or null when absent/invalid.
	 *
	 * @param string $path Absolute JSON file path.
	 * @return array<int|string, mixed>|null
	 */
	private static function decode_seed_json( string $path ): ?array {
		if ( '' === trim( $path ) || ! is_readable( $path ) ) {
			return null;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local repository seed JSON.
		$raw = file_get_contents( $path );
		if ( false === $raw ) {
			return null;
		}

		$decoded = json_decode( $raw, true );
		return is_array( $decoded ) ? $decoded : null;
	}

	/**
	 * Extracts a normalized `slug => English summary` map from a decoded JSON block.
	 *
	 * @param array<int|string, mixed> $block Decoded map or list.
	 * @return array<string, string>
	 */
	private static function extract_summary_map( array $block ): array {
		$out = array();
		foreach ( $block as $key => $val ) {
			if ( is_string( $key ) && is_string( $val ) && '' !== trim( $val ) ) {
				$out[ strtolower( trim( $key ) ) ] = trim( $val );
			} elseif ( is_string( $key ) && is_array( $val ) ) {
				$text = '';
				if ( isset( $val['en'] ) && is_string( $val['en'] ) ) {
					$text = trim( $val['en'] );
				} elseif ( isset( $val['summary'] ) && is_string( $val['summary'] ) ) {
					$text = trim( $val['summary'] );
				}
				if ( '' !== $text ) {
					$out[ strtolower( trim( $key ) ) ] = $text;
				}
			} elseif ( is_array( $val ) && isset( $val['slug'] ) && is_string( $val['slug'] ) ) {
				$text = '';
				if ( isset( $val['en'] ) && is_string( $val['en'] ) ) {
					$text = trim( $val['en'] );
				} elseif ( isset( $val['summary'] ) && is_string( $val['summary'] ) ) {
					$text = trim( $val['summary'] );
				}
				if ( '' !== $text ) {
					$out[ strtolower( trim( $val['slug'] ) ) ] = $text;
				}
			}
		}
		return $out;
	}
}
