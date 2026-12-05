<?php
/**
 * Pattern engineering spec card asset locator and low-res OG upgrade rules.
 *
 * @package MetalDivider\Site\Seo
 */

declare( strict_types = 1 );

namespace MetalDivider\Site\Seo;

use MetalDivider\Site\I18n\Languages;

/**
 * Resolves static `1200×630` WebP engineering spec cards stored under
 * `plugins/md-site/assets/spec-cards/<slug>.webp` without touching WooCommerce
 * `_thumbnail_id` or original gallery media attachments.
 */
final class SpecCards {

	/**
	 * Relative plugin directory holding the 146 static WebP engineering spec cards.
	 */
	public const RELATIVE_DIR = 'assets/spec-cards';

	/**
	 * Canonical spec card image dimensions (1200×630 Open Graph / social landscape ratio).
	 */
	public const WIDTH  = 1200;
	public const HEIGHT = 630;

	/**
	 * The six patterns whose legacy source media includes sub-300px original frames
	 * (research 03 §2.3), automatically promoted to crisp 1200×630 spec-card OG images
	 * without ever upscaling or altering their original attachment pixels.
	 *
	 * @var list<string>
	 */
	public const LOW_RES_OG_SLUGS = array(
		'atherton-architectural-metal-screen-pattern',
		'coconut-dreaming-architectural-metal-screen-pattern',
		'forrest-perforated-architectural-metal-screen-pattern',
		'ripples-architectural-metal-screen-pattern',
		'funk-architectural-metal-screen-pattern',
		'sampoerna-architectural-metal-screen-pattern',
	);

	/**
	 * Minimum short-edge pixel floor below which a pattern's OG image is also
	 * upgraded to its 1200×630 spec card when available.
	 */
	private const MIN_OG_SHORT_EDGE = 600;

	/**
	 * Resolves the canonical English pattern slug for any product post ID (including
	 * WPML translations), stripping any trailing language suffix when needed.
	 *
	 * @param int $post_id Pattern post ID.
	 * @return string Canonical English slug, or empty string when unavailable.
	 */
	public static function canonical_slug( int $post_id ): string {
		if ( $post_id <= 0 || ! \function_exists( 'get_post' ) ) {
			return '';
		}

		$source_id = $post_id;
		if ( \function_exists( 'has_filter' ) && \has_filter( 'wpml_object_id' ) ) {
			$en_id = Languages::post_translation( $post_id, Languages::SOURCE );
			if ( $en_id > 0 ) {
				$source_id = $en_id;
			}
		}

		$post = \get_post( $source_id );
		if ( ! $post instanceof \WP_Post || '' === trim( (string) $post->post_name ) ) {
			$post = \get_post( $post_id );
		}
		if ( ! $post instanceof \WP_Post ) {
			return '';
		}

		return self::normalize_slug( (string) $post->post_name );
	}

	/**
	 * Normalizes a raw pattern post_name to a safe filesystem basename.
	 *
	 * @param string $slug Raw pattern slug.
	 */
	public static function normalize_slug( string $slug ): string {
		$clean = strtolower( trim( $slug ) );
		if ( '' === $clean || 1 !== preg_match( '/^[a-z0-9-]+$/', $clean ) ) {
			return '';
		}
		return $clean;
	}

	/**
	 * Extracts the canonical pattern slug from a pattern URL across any language edition
	 * (e.g. `https://metal-divider.com/de/pattern/agave-architectural-metal-screen-pattern/`).
	 *
	 * @param string $url Pattern permalink URL.
	 */
	public static function slug_from_url( string $url ): string {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Guarded fallback when wp_parse_url() is unavailable in tests.
		$path = \function_exists( 'wp_parse_url' ) ? \wp_parse_url( $url, PHP_URL_PATH ) : parse_url( $url, PHP_URL_PATH );
		if ( ! is_string( $path ) || '' === $path ) {
			return '';
		}
		if ( 1 === preg_match( '#/pattern/([a-z0-9-]+)/?$#i', $path, $matches ) ) {
			return self::normalize_slug( $matches[1] );
		}
		return '';
	}

	/**
	 * Builds a clean download filename for a pattern's engineering spec card.
	 *
	 * @param int $post_id Pattern post ID.
	 */
	public static function download_filename_for_post( int $post_id ): string {
		$slug = self::canonical_slug( $post_id );
		if ( '' === $slug ) {
			return 'metal-divider-spec-card.webp';
		}
		$short = str_ends_with( $slug, '-architectural-metal-screen-pattern' )
			? substr( $slug, 0, -strlen( '-architectural-metal-screen-pattern' ) )
			: $slug;
		return ( '' !== $short ? $short : $slug ) . '-spec-card.webp';
	}

	/**
	 * Resolves the filesystem path to the plugin root (`plugins/md-site`).
	 *
	 * @param string|null $plugin_dir Optional plugin directory override for tests.
	 */
	public static function plugin_root( ?string $plugin_dir = null ): string {
		if ( null !== $plugin_dir && '' !== trim( $plugin_dir ) ) {
			return rtrim( $plugin_dir, '/\\' );
		}
		return dirname( __DIR__, 2 );
	}

	/**
	 * Resolves the readable local file path for a pattern slug's WebP spec card,
	 * checking both `<slug>.webp` and the short slug without `-architectural-metal-screen-pattern`.
	 *
	 * @param string      $slug       Canonical pattern slug.
	 * @param string|null $plugin_dir Optional plugin directory override for tests.
	 * @return string Readable relative path under plugin root (e.g. `assets/spec-cards/agave-....webp`), or `''`.
	 */
	public static function relative_path_for_slug( string $slug, ?string $plugin_dir = null ): string {
		$norm = self::normalize_slug( $slug );
		if ( '' === $norm ) {
			return '';
		}

		$root       = self::plugin_root( $plugin_dir );
		$candidates = array( $norm );
		$suffix     = '-architectural-metal-screen-pattern';
		if ( str_ends_with( $norm, $suffix ) ) {
			$short = substr( $norm, 0, -strlen( $suffix ) );
			if ( '' !== $short ) {
				$candidates[] = $short;
			}
		}

		foreach ( $candidates as $stem ) {
			$rel = self::RELATIVE_DIR . '/' . $stem . '.webp';
			if ( is_readable( $root . '/' . $rel ) ) {
				return $rel;
			}
		}

		return '';
	}

	/**
	 * Resolves the asset URL for a pattern slug's engineering spec card,
	 * or empty string when no spec card file exists on disk yet.
	 *
	 * @param string      $slug       Canonical pattern slug.
	 * @param string|null $plugin_dir Optional plugin directory override for tests.
	 */
	public static function url_for_slug( string $slug, ?string $plugin_dir = null ): string {
		$rel = self::relative_path_for_slug( $slug, $plugin_dir );
		if ( '' === $rel ) {
			return '';
		}

		$root = self::plugin_root( $plugin_dir );
		$url  = '';
		if ( \function_exists( 'plugins_url' ) ) {
			$url = (string) \plugins_url( $rel, $root . '/md-site.php' );
		}
		if ( '' === $url ) {
			$base = rtrim( Languages::unfiltered_home_url( '/' ), '/' );
			$url  = $base . '/wp-content/plugins/md-site/' . $rel;
		}

		return (string) preg_replace( '#^http://(?=(?:www\.|staging\.)?metal-divider\.com/)#i', 'https://', $url );
	}

	/**
	 * Resolves the spec card URL for a WordPress product post ID.
	 *
	 * @param int         $post_id    Pattern post ID.
	 * @param string|null $plugin_dir Optional plugin directory override for tests.
	 */
	public static function url_for_post( int $post_id, ?string $plugin_dir = null ): string {
		$slug = self::canonical_slug( $post_id );
		return '' === $slug ? '' : self::url_for_slug( $slug, $plugin_dir );
	}

	/**
	 * Determines whether a pattern should automatically upgrade its social OG/Twitter
	 * card image to the crisp `1200×630` engineering spec card (the 6 legacy sub-300px
	 * original patterns, or any pattern whose featured image short edge is below 600px).
	 *
	 * @param int         $post_id    Pattern post ID.
	 * @param string|null $plugin_dir Optional plugin directory override for tests.
	 */
	public static function should_upgrade_og_image( int $post_id, ?string $plugin_dir = null ): bool {
		$slug = self::canonical_slug( $post_id );
		if ( '' === $slug || '' === self::relative_path_for_slug( $slug, $plugin_dir ) ) {
			return false;
		}

		if ( in_array( $slug, self::LOW_RES_OG_SLUGS, true ) ) {
			return true;
		}

		if ( \function_exists( 'get_post_thumbnail_id' ) && \function_exists( 'wp_get_attachment_image_src' ) ) {
			$thumb_id = (int) \get_post_thumbnail_id( $post_id );
			if ( $thumb_id <= 0 ) {
				return true;
			}
			$src = \wp_get_attachment_image_src( $thumb_id, 'full' );
			if ( is_array( $src ) ) {
				$w = (int) $src[1];
				$h = (int) $src[2];
				if ( $w > 0 && $h > 0 && min( $w, $h ) < self::MIN_OG_SHORT_EDGE ) {
					return true;
				}
			}
		}

		return false;
	}
}
