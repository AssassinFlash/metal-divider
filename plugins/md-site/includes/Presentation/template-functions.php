<?php
/**
 * The template data functions LiveCanvas's [lc_wp_func] calls by name.
 *
 * @package MetalDivider\Site
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

/*
 * No namespace in this file. LiveCanvas's [lc_wp_func func="md_pdp_style"]
 * resolves a callback by its global name, so a function declared inside
 * MetalDivider\Site\Presentation would never be found — the template would
 * render a `call_user_func(): not a valid callback` error to visitors
 * (measured on production, 2026-10-25). LiveCanvas's [lc_if] resolves its
 * `condition` the same way, through call_user_func().
 */
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- the name is LiveCanvas's [lc_wp_func] contract, not ours to rename.
if ( ! function_exists( 'md_pdp_style' ) ) {
	/**
	 * The current pattern's formatted series name, for the PDP's eyebrow and
	 * spec-bar Style cell. The assembly itself is Shortcodes::style(); this
	 * is its global entry point.
	 *
	 * @return string The formatted series name, empty outside a product or without a series.
	 */
	function md_pdp_style(): string {
		return \MetalDivider\Site\Presentation\Shortcodes::style();
	}
}

if ( ! function_exists( 'md_pdp_slot_has_image' ) ) {
	/**
	 * Whether the PDP's image slot resolves to an image, for the template's
	 * `[lc_if condition="md_pdp_slot_has_image" param="plate"]` frames: a
	 * slot without an image leaves no empty frame in the DOM, so the
	 * converted markup's `:has()` solo layouts read the real state instead
	 * of an always-present wrapper.
	 *
	 * @param string $slot hero-bg|plate|square|wide.
	 * @return bool
	 */
	function md_pdp_slot_has_image( $slot = '' ): bool {
		return ( new \MetalDivider\Site\Presentation\Shortcodes() )->has_image( (string) $slot );
	}
}

if ( ! function_exists( 'md_pdp_has_design_intent' ) ) {
	/**
	 * Whether the PDP's design-intent slot resolves to text, for the
	 * template's `[lc_if condition="md_pdp_has_design_intent" param="lead"]`
	 * guards: a slot WooCommerce holds no prose for leaves its paragraph
	 * out of the DOM instead of printing an empty `.pdp-body` and the
	 * margin it carries. The predicate asks `design_intent()` itself, so a
	 * paragraph and its content can never disagree.
	 *
	 * @param string $slot hero|lead|supplemental.
	 * @return bool
	 */
	function md_pdp_has_design_intent( $slot = '' ): bool {
		return ( new \MetalDivider\Site\Presentation\Shortcodes() )->has_design_intent( (string) $slot );
	}
}

if ( ! function_exists( 'md_pdp_has_related' ) ) {
	/**
	 * Whether the PDP has at least one related pattern that can be drawn.
	 *
	 * The template's `[lc_if condition="md_pdp_has_related"]` asks this
	 * before it prints the "Adjacent patterns" heading. It calls
	 * `Shortcodes::related()` itself — the same WooCommerce selection, the
	 * same count, and the same imageless skip — so the section and the
	 * cards inside it can never disagree.
	 *
	 * @return bool
	 */
	function md_pdp_has_related(): bool {
		return '' !== ( new \MetalDivider\Site\Presentation\Shortcodes() )->related();
	}
}

if ( ! function_exists( 'md_pdp_has_style' ) ) {
	/**
	 * Whether the PDP eyebrow has a series word to lead with.
	 *
	 * The eyebrow is the series word plus "pattern". With no series that
	 * renders a leading space and the word "pattern" on its own. The
	 * template asks this before it prints the eyebrow, and the predicate
	 * is `md_pdp_style()` itself, so the span and its text can never disagree.
	 *
	 * @return bool
	 */
	function md_pdp_has_style(): bool {
		return '' !== md_pdp_style();
	}
}

if ( ! function_exists( 'md_pdp_has_numeric_open_area' ) ) {
	/**
	 * Whether the current pattern has a numeric open_area value (130 of 146 patterns).
	 *
	 * @return bool
	 */
	function md_pdp_has_numeric_open_area(): bool {
		return null !== ( new \MetalDivider\Site\Presentation\Shortcodes() )->open_area_numeric();
	}
}

if ( ! function_exists( 'md_pdp_is_custom_open_area' ) ) {
	/**
	 * Whether the current pattern has an "On request" custom open area (16 of 146 patterns).
	 *
	 * @return bool
	 */
	function md_pdp_is_custom_open_area(): bool {
		return null === ( new \MetalDivider\Site\Presentation\Shortcodes() )->open_area_numeric();
	}
}

if ( ! function_exists( 'md_pdp_has_plate_url' ) ) {
	/**
	 * Whether the current pattern has a resolvable swatch/plate image URL for the PVD studio.
	 *
	 * @return bool
	 */
	function md_pdp_has_plate_url(): bool {
		return '' !== ( new \MetalDivider\Site\Presentation\Shortcodes() )->plate_url();
	}
}

if ( ! function_exists( 'md_pdp_has_spec_card' ) ) {
	/**
	 * Whether the current pattern has a readable 1200x630 engineering spec card WebP on disk.
	 *
	 * @return bool
	 */
	function md_pdp_has_spec_card(): bool {
		return ( new \MetalDivider\Site\Presentation\Shortcodes() )->has_spec_card();
	}
}

if ( ! function_exists( 'md_is_series' ) ) {
	/**
	 * Whether the current queried object is a series archive (product_cat),
	 * optionally matching a specific canonical series slug.
	 *
	 * @param string $slug Optional canonical series slug (e.g. 'pattern-abstract').
	 * @return bool
	 */
	function md_is_series( $slug = '' ): bool {
		$term = \get_queried_object();
		if ( ! $term instanceof \WP_Term || 'product_cat' !== $term->taxonomy ) {
			return false;
		}
		$canonical = \MetalDivider\Site\Catalog::canonical_series_slug( $term );
		return '' === (string) $slug
			? '' !== $canonical
			: ( (string) $slug === $canonical || (string) $slug === (string) $term->slug );
	}
}
// phpcs:enable
