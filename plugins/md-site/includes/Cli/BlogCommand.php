<?php
/**
 * Idempotent 9-language engineering journal seeder (`wp md-site seed-blog`).
 *
 * @package MetalDivider\Site
 */

declare( strict_types = 1 );

namespace MetalDivider\Site\Cli;

use MetalDivider\Site\I18n\Languages;
use MetalDivider\Site\I18n\UrlLocalizer;
use MetalDivider\Site\Seo\BlogMarkdownCompiler;
use MetalDivider\Site\Seo\LlmsTxt;
use WP_CLI;

/**
 * Seeds and reconciles the git-tracked B2B engineering journal categories and
 * 9-language approved manuscripts under `plugins/md-site/content/blog/` into
 * WordPress + WPML without runtime LLM drift:
 * - Creates/updates the 3 formal categories (`materials-finishes`,
 *   `engineering-mounting`, `fabrication-specifying`) across all 9 languages
 *   (`en` + `${slug}-${lang}`), keeping `Uncategorized` at `count = 0`.
 * - Resolves or registers attachment posts for already-uploaded `<=2048px`
 *   WebP assets under `wp-content/uploads/` with zero server-side resizing.
 * - Compiles each language's `.md` manuscript into theme-safe HTML via
 *   `BlogMarkdownCompiler::compile()` (`_yansir_md_enabled` removed so Yansir's
 *   `Parsedown::setSafeMode(true)` never escapes tables or endnotes), binds all
 *   9 language posts to one WPML `post_post` `trid` with identical `post_name`
 *   (`/<lang>/blog/<en-slug>/`), and locks SEOPress titles, social cards, and
 *   primary category IDs.
 */
final class BlogCommand {

	/**
	 * Relative path under `plugins/md-site/` to the checked-in journal content root.
	 */
	private const BLOG_ROOT = 'content/blog';

	/**
	 * Seeds or updates checked-in 9-language engineering journal categories and posts.
	 *
	 * ## OPTIONS
	 *
	 * [--slug=<slug>]
	 * : Optional single English article slug to seed (defaults to all checked-in posts).
	 *
	 * [--dry-run]
	 * : Report planned category, attachment, and post writes without mutating the database.
	 *
	 * ## EXAMPLES
	 *
	 *     wp md-site seed-blog --dry-run
	 *     wp md-site seed-blog --user=1
	 *     wp md-site seed-blog --slug=304-vs-316-stainless-steel-architectural-screens --user=1
	 *
	 * @subcommand seed-blog
	 * @when after_wp_load
	 *
	 * @param array<int, string>   $args       Positional arguments (unused).
	 * @param array<string, mixed> $assoc_args Options: slug, dry-run.
	 */
	public function seed_blog( array $args, array $assoc_args ): void {
		unset( $args );

		if ( \function_exists( 'current_user_can' ) && ! \current_user_can( 'manage_options' ) ) {
			WP_CLI::error( 'Run as an administrator: wp md-site seed-blog --user=<admin>.' );
			return;
		}

		$dry_run     = isset( $assoc_args['dry-run'] );
		$filter_slug = isset( $assoc_args['slug'] ) ? trim( (string) $assoc_args['slug'] ) : '';
		$root        = dirname( __DIR__, 2 ) . '/' . self::BLOG_ROOT;

		if ( ! is_dir( $root ) ) {
			WP_CLI::error( 'seed-blog: missing content directory ' . $root );
			return;
		}

		if ( \function_exists( 'kses_remove_filters' ) ) {
			\kses_remove_filters();
		}

		$categories_file = $root . '/categories.json';
		if ( ! is_readable( $categories_file ) ) {
			WP_CLI::error( 'seed-blog: missing ' . $categories_file );
			return;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$categories_cfg = json_decode( (string) file_get_contents( $categories_file ), true );
		if ( ! is_array( $categories_cfg ) ) {
			WP_CLI::error( 'seed-blog: invalid JSON in ' . $categories_file );
			return;
		}

		$cat_map      = $this->sync_categories( $categories_cfg, $dry_run );
		$posts_dir    = $root . '/posts';
		$post_dirs    = is_dir( $posts_dir ) ? glob( $posts_dir . '/*', GLOB_ONLYDIR ) : array();
		$post_dirs    = is_array( $post_dirs ) ? $post_dirs : array();
		$seeded_posts = 0;

		sort( $post_dirs );
		foreach ( $post_dirs as $post_dir ) {
			$slug = basename( $post_dir );
			if ( '' !== $filter_slug && $slug !== $filter_slug ) {
				continue;
			}
			$seeded_posts += $this->sync_article( $slug, $post_dir, $cat_map, $dry_run );
		}

		if ( ! $dry_run ) {
			( new LlmsTxt() )->invalidate_cache();
			if ( \function_exists( 'wp_cache_flush' ) ) {
				\wp_cache_flush();
			}
		}

		WP_CLI::success(
			sprintf(
				'seed-blog%s: %d category family(ies) × 9 languages synced; %d localized post row(s) synced.',
				$dry_run ? ' (dry run)' : '',
				count( $categories_cfg ),
				$seeded_posts
			)
		);
	}

	/**
	 * Syncs all 3 engineering categories across all 9 languages and binds WPML `tax_category` trids.
	 *
	 * @param array<string, mixed> $categories_cfg Decoded `categories.json`.
	 * @param bool                 $dry_run        Dry-run flag.
	 * @return array<string, array<string, int>> Map of `en_cat_slug -> [lang => term_id]`.
	 */
	private function sync_categories( array $categories_cfg, bool $dry_run ): array {
		$sitepress = $GLOBALS['sitepress'] ?? null;
		$has_wpml  = is_object( $sitepress )
			&& method_exists( $sitepress, 'get_element_trid' )
			&& method_exists( $sitepress, 'set_element_language_details' );
		$resolved  = array();

		foreach ( $categories_cfg as $en_slug => $locales ) {
			if ( '' === trim( $en_slug ) || ! is_array( $locales ) || ! isset( $locales['en'] ) || ! is_array( $locales['en'] ) ) {
				continue;
			}

			$resolved[ $en_slug ] = array();
			$en_data              = $locales['en'];
			$en_term_res          = $this->upsert_category_term(
				$en_slug,
				(string) ( $en_data['name'] ?? $en_slug ),
				(string) ( $en_data['description'] ?? '' ),
				(string) ( $en_data['seo_title'] ?? '' ),
				(string) ( $en_data['seo_desc'] ?? '' ),
				'en',
				$dry_run
			);

			$en_term_id                 = $en_term_res['term_id'];
			$en_tt_id                   = $en_term_res['term_taxonomy_id'];
			$resolved[ $en_slug ]['en'] = $en_term_id;

			$trid = 0;
			if ( ! $dry_run && $en_tt_id > 0 && $has_wpml ) {
				$sitepress->set_element_language_details( $en_tt_id, 'tax_category', null, 'en' );
				$trid = (int) $sitepress->get_element_trid( $en_tt_id, 'tax_category' );
			}

			foreach ( Languages::TARGETS as $lang ) {
				$loc_data = isset( $locales[ $lang ] ) && is_array( $locales[ $lang ] ) ? $locales[ $lang ] : $en_data;
				$loc_slug = $en_slug . '-' . $lang;
				$loc_res  = $this->upsert_category_term(
					$loc_slug,
					(string) ( $loc_data['name'] ?? $en_data['name'] ?? $loc_slug ),
					(string) ( $loc_data['description'] ?? '' ),
					(string) ( $loc_data['seo_title'] ?? '' ),
					(string) ( $loc_data['seo_desc'] ?? '' ),
					$lang,
					$dry_run
				);

				$resolved[ $en_slug ][ $lang ] = $loc_res['term_id'];
				if ( $trid > 0 && $loc_res['term_taxonomy_id'] > 0 ) {
					$sitepress->set_element_language_details(
						$loc_res['term_taxonomy_id'],
						'tax_category',
						$trid,
						Languages::to_wpml( $lang ),
						'en'
					);
				}
			}
		}

		return $resolved;
	}

	/**
	 * Inserts or updates a single `category` term by exact slug (bypassing WPML term-query filters).
	 *
	 * @param string $slug      Exact term slug.
	 * @param string $name      Display name.
	 * @param string $desc      Term description.
	 * @param string $seo_title SEOPress meta title.
	 * @param string $seo_desc  SEOPress meta description.
	 * @param string $lang      Canonical language code.
	 * @param bool   $dry_run   Dry-run flag.
	 * @return array{term_id: int, term_taxonomy_id: int}
	 */
	private function upsert_category_term(
		string $slug,
		string $name,
		string $desc,
		string $seo_title,
		string $seo_desc,
		string $lang,
		bool $dry_run
	): array {
		global $wpdb;
		$existing_term_id = 0;
		$existing_tt_id   = 0;

		if ( isset( $wpdb ) && $wpdb instanceof \wpdb ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$row = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT t.term_id, tt.term_taxonomy_id FROM %i t INNER JOIN %i tt ON tt.term_id = t.term_id WHERE t.slug = %s AND tt.taxonomy = 'category' LIMIT 1",
					$wpdb->terms,
					$wpdb->term_taxonomy,
					$slug
				)
			);
			if ( is_object( $row ) ) {
				$existing_term_id = (int) $row->term_id;
				$existing_tt_id   = (int) $row->term_taxonomy_id;
			}
		}

		if ( $dry_run ) {
			WP_CLI::log( sprintf( '[dry-run] category (%s) %s -> %s (existing=%d)', $lang, $slug, $name, $existing_term_id ) );
			return array(
				'term_id'          => $existing_term_id,
				'term_taxonomy_id' => $existing_tt_id,
			);
		}

		if ( $existing_term_id <= 0 ) {
			$inserted = Languages::with_language(
				$lang,
				static fn() => \wp_insert_term(
					$name,
					'category',
					array(
						'slug'        => $slug,
						'description' => $desc,
					)
				)
			);
			if ( \is_wp_error( $inserted ) || ! is_array( $inserted ) ) {
				$msg = \is_wp_error( $inserted ) ? $inserted->get_error_message() : 'unknown error';
				WP_CLI::error( sprintf( 'seed-blog: failed creating category %s (%s): %s', $slug, $lang, $msg ) );
				return array(
					'term_id'          => 0,
					'term_taxonomy_id' => 0,
				);
			}
			$existing_term_id = (int) $inserted['term_id'];
			$existing_tt_id   = (int) $inserted['term_taxonomy_id'];
		} else {
			Languages::with_language(
				$lang,
				static fn() => \wp_update_term(
					$existing_term_id,
					'category',
					array(
						'name'        => $name,
						'slug'        => $slug,
						'description' => $desc,
					)
				)
			);
		}

		// Ensure exact slug in wp_terms in case WP appended a numeric suffix.
		if ( $existing_term_id > 0 && isset( $wpdb ) && $wpdb instanceof \wpdb ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->update(
				$wpdb->terms,
				array( 'slug' => $slug ),
				array( 'term_id' => $existing_term_id )
			);
			if ( \function_exists( 'clean_term_cache' ) ) {
				\clean_term_cache( $existing_term_id, 'category' );
			}
		}

		if ( $existing_term_id > 0 && \function_exists( 'update_term_meta' ) ) {
			if ( '' !== $seo_title ) {
				\update_term_meta( $existing_term_id, '_seopress_titles_title', \wp_slash( $seo_title ) );
			}
			if ( '' !== $seo_desc ) {
				\update_term_meta( $existing_term_id, '_seopress_titles_desc', \wp_slash( $seo_desc ) );
			}
		}

		return array(
			'term_id'          => $existing_term_id,
			'term_taxonomy_id' => $existing_tt_id,
		);
	}

	/**
	 * Syncs one checked-in 9-language article directory into WordPress + WPML.
	 *
	 * @param string                            $slug     Canonical English article slug.
	 * @param string                            $post_dir Absolute path to `content/blog/posts/<slug>`.
	 * @param array<string, array<string, int>> $cat_map  Map of `en_cat_slug -> [lang => term_id]`.
	 * @param bool                              $dry_run  Dry-run flag.
	 * @return int Number of localized post rows synced (9 on a normal run).
	 */
	private function sync_article( string $slug, string $post_dir, array $cat_map, bool $dry_run ): int {
		$meta_file = $post_dir . '/meta.json';
		if ( ! is_readable( $meta_file ) ) {
			WP_CLI::error( 'seed-blog: missing ' . $meta_file );
			return 0;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$meta = json_decode( (string) file_get_contents( $meta_file ), true );
		if ( ! is_array( $meta ) ) {
			WP_CLI::error( 'seed-blog: invalid JSON in ' . $meta_file );
			return 0;
		}

		$cat_slug     = (string) ( $meta['category'] ?? 'materials-finishes' );
		$publish_date = (string) ( $meta['publish_date'] ?? '2026-12-07 09:00:00' );
		$publish_gmt  = (string) ( $meta['publish_date_gmt'] ?? '2026-12-07 01:00:00' );
		$author_id    = $this->resolve_author_id( $dry_run );
		$images_cfg   = isset( $meta['images'] ) && is_array( $meta['images'] ) ? $meta['images'] : array();
		$cover_rel    = (string) ( $meta['cover'] ?? '' );

		// Build filename -> {width, height} map and ensure all attachments exist in DB.
		$image_dims = array();
		$cover_id   = 0;
		foreach ( $images_cfg as $rel_path => $img_info ) {
			if ( ! is_string( $rel_path ) || ! is_array( $img_info ) ) {
				continue;
			}
			$w = (int) ( $img_info['width'] ?? 0 );
			$h = (int) ( $img_info['height'] ?? 0 );
			if ( $w > 0 && $h > 0 ) {
				$image_dims[ basename( $rel_path ) ] = array(
					'width'  => $w,
					'height' => $h,
				);
			}
			$att_id = $this->ensure_attachment(
				$rel_path,
				(string) ( $img_info['title'] ?? basename( $rel_path, '.webp' ) ),
				(string) ( $img_info['alt'] ?? '' ),
				$w,
				$h,
				$dry_run
			);
			if ( $rel_path === $cover_rel ) {
				$cover_id = $att_id;
			}
		}

		$locales_meta = isset( $meta['locales'] ) && is_array( $meta['locales'] ) ? $meta['locales'] : array();
		$sitepress    = $GLOBALS['sitepress'] ?? null;
		$en_post_id   = 0;
		$trid         = 0;
		$synced       = 0;

		foreach ( Languages::ALL as $lang ) {
			$md_file = $post_dir . '/' . $lang . '.md';
			if ( ! is_readable( $md_file ) ) {
				WP_CLI::error( sprintf( 'seed-blog: missing localized manuscript %s', $md_file ) );
				return $synced;
			}

			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$raw_md   = (string) file_get_contents( $md_file );
			$loc_meta = isset( $locales_meta[ $lang ] ) && is_array( $locales_meta[ $lang ] ) ? $locales_meta[ $lang ] : array();
			$title    = trim( (string) ( $loc_meta['title'] ?? BlogMarkdownCompiler::extract_h1( $raw_md ) ) );
			if ( '' === $title ) {
				WP_CLI::error( sprintf( 'seed-blog: empty title for %s (%s)', $slug, $lang ) );
				return $synced;
			}

			$compiled_html = BlogMarkdownCompiler::compile( $raw_md, $lang, $image_dims );
			if ( Languages::SOURCE !== $lang ) {
				$compiled_html = UrlLocalizer::rewrite_html( $compiled_html, $lang );
			}

			$seo_title = trim( (string) ( $loc_meta['seo_title'] ?? $title ) );
			$seo_desc  = trim( (string) ( $loc_meta['seo_desc'] ?? '' ) );
			$excerpt   = trim( (string) ( $loc_meta['excerpt'] ?? $seo_desc ) );
			$cat_id    = (int) ( $cat_map[ $cat_slug ][ $lang ] ?? 0 );

			$post_id = $this->find_post_in_language( $slug, $lang, $en_post_id );
			if ( $dry_run ) {
				WP_CLI::log(
					sprintf(
						'[dry-run] post (%s) /blog/%s/ -> existing=%d cat=%d cover=%d html_bytes=%d',
						$lang,
						$slug,
						$post_id,
						$cat_id,
						$cover_id,
						strlen( $compiled_html )
					)
				);
				++$synced;
				continue;
			}

			$post_arr = array(
				'post_type'             => 'post',
				'post_status'           => 'publish',
				'post_author'           => $author_id,
				'post_title'            => \wp_slash( $title ),
				'post_name'             => $slug,
				'post_excerpt'          => \wp_slash( $excerpt ),
				'post_content'          => \wp_slash( $compiled_html ),
				'post_content_filtered' => \wp_slash( $raw_md ),
				'post_date'             => $publish_date,
				'post_date_gmt'         => $publish_gmt,
				'comment_status'        => 'closed',
				'ping_status'           => 'closed',
			);

			if ( $post_id > 0 ) {
				$post_arr['ID'] = $post_id;
				$updated_id     = \wp_update_post( $post_arr, true );
				if ( \is_wp_error( $updated_id ) ) {
					WP_CLI::error( sprintf( 'seed-blog: failed updating %s (%s): %s', $slug, $lang, $updated_id->get_error_message() ) );
					return $synced;
				}
			} else {
				$inserted_id = \wp_insert_post( $post_arr, true );
				if ( \is_wp_error( $inserted_id ) ) {
					WP_CLI::error( sprintf( 'seed-blog: failed inserting %s (%s): %s', $slug, $lang, $inserted_id->get_error_message() ) );
					return $synced;
				}
				$post_id = (int) $inserted_id;
			}

			// Enforce identical canonical post_name across all 9 languages (`/<lang>/blog/<en-slug>/`).
			global $wpdb;
			if ( isset( $wpdb ) && $wpdb instanceof \wpdb ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->update(
					$wpdb->posts,
					array(
						'post_name'             => $slug,
						'post_content_filtered' => $raw_md,
					),
					array( 'ID' => $post_id )
				);
				if ( \function_exists( 'clean_post_cache' ) ) {
					\clean_post_cache( $post_id );
				}
			}

			// Bind WPML `post_post` translation group.
			if ( Languages::SOURCE === $lang ) {
				$en_post_id = $post_id;
				if ( is_object( $sitepress ) && method_exists( $sitepress, 'get_element_trid' ) && method_exists( $sitepress, 'set_element_language_details' ) ) {
					$sitepress->set_element_language_details( $en_post_id, 'post_post', null, 'en' );
					$trid = (int) $sitepress->get_element_trid( $en_post_id, 'post_post' );
				}
			} elseif ( $trid > 0 && is_object( $sitepress ) && method_exists( $sitepress, 'set_element_language_details' ) ) {
				$sitepress->set_element_language_details( $post_id, 'post_post', $trid, Languages::to_wpml( $lang ), 'en' );
			}

			// Assign exclusively to the localized engineering category (keeping Uncategorized at count=0).
			if ( $cat_id > 0 && \function_exists( 'wp_set_post_terms' ) ) {
				\wp_set_post_terms( $post_id, array( $cat_id ), 'category', false );
				\update_post_meta( $post_id, '_seopress_robots_primary_cat', (string) $cat_id );
			}

			// Never enable Yansir SafeMode Markdown parser on compiled HTML posts.
			\delete_post_meta( $post_id, '_yansir_md_enabled' );

			if ( $cover_id > 0 ) {
				\update_post_meta( $post_id, '_thumbnail_id', (string) $cover_id );
				$upload_dir = \wp_get_upload_dir();
				$cover_url  = rtrim( $upload_dir['baseurl'], '/' ) . '/' . ltrim( $cover_rel, '/' );
				\update_post_meta( $post_id, '_seopress_social_fb_img', $cover_url );
				\update_post_meta( $post_id, '_seopress_social_twitter_img', $cover_url );
			}

			\update_post_meta( $post_id, '_seopress_titles_title', \wp_slash( $seo_title ) );
			\update_post_meta( $post_id, '_seopress_titles_desc', \wp_slash( $seo_desc ) );
			\update_post_meta( $post_id, '_seopress_social_fb_title', \wp_slash( $seo_title ) );
			\update_post_meta( $post_id, '_seopress_social_fb_desc', \wp_slash( $seo_desc ) );
			\update_post_meta( $post_id, '_seopress_social_twitter_title', \wp_slash( $seo_title ) );
			\update_post_meta( $post_id, '_seopress_social_twitter_desc', \wp_slash( $seo_desc ) );

			if ( \function_exists( 'clean_post_cache' ) ) {
				\clean_post_cache( $post_id );
			}

			++$synced;
		}

		return $synced;
	}

	/**
	 * Finds an existing `post` ID for `$slug` in `$lang` via WPML translation binding or `icl_translations`.
	 *
	 * @param string $slug       English canonical post slug.
	 * @param string $lang       Canonical language code.
	 * @param int    $en_post_id Resolved English post ID (for non-English lookups).
	 */
	private function find_post_in_language( string $slug, string $lang, int $en_post_id ): int {
		if ( Languages::SOURCE !== $lang && $en_post_id > 0 ) {
			$tr_id = Languages::post_translation( $en_post_id, $lang );
			if ( $tr_id > 0 ) {
				return $tr_id;
			}
		}

		global $wpdb;
		if ( ! isset( $wpdb ) || ! $wpdb instanceof \wpdb ) {
			return 0;
		}

		$wpml_lang = Languages::to_wpml( $lang );
		$icl_table = $wpdb->prefix . 'icl_translations';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$has_icl = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $icl_table ) );
		if ( is_string( $has_icl ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$found = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT p.ID FROM %i p INNER JOIN %i icl ON icl.element_id = p.ID AND icl.element_type = 'post_post' WHERE p.post_type = 'post' AND p.post_name = %s AND icl.language_code = %s AND p.post_status != 'trash' ORDER BY p.ID ASC LIMIT 1",
					$wpdb->posts,
					$icl_table,
					$slug,
					$wpml_lang
				)
			);
			if ( $found > 0 ) {
				return $found;
			}
		}

		if ( Languages::SOURCE === $lang ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			return (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT ID FROM %i WHERE post_type = 'post' AND post_name = %s AND post_status != 'trash' ORDER BY ID ASC LIMIT 1",
					$wpdb->posts,
					$slug
				)
			);
		}

		return 0;
	}

	/**
	 * Looks up or registers an attachment post for an existing finalized WebP file in `wp-content/uploads/`.
	 *
	 * @param string $rel_path Relative path under `uploads/` (e.g. `2026/12/foo.webp`).
	 * @param string $title    Attachment title.
	 * @param string $alt      Attachment `_wp_attachment_image_alt`.
	 * @param int    $width    Exact pixel width.
	 * @param int    $height   Exact pixel height.
	 * @param bool   $dry_run  Dry-run flag.
	 */
	private function ensure_attachment( string $rel_path, string $title, string $alt, int $width, int $height, bool $dry_run ): int {
		global $wpdb;
		$att_id = 0;

		if ( isset( $wpdb ) && $wpdb instanceof \wpdb ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$att_id = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT p.ID FROM %i p INNER JOIN %i pm ON pm.post_id = p.ID AND pm.meta_key = '_wp_attached_file' WHERE p.post_type = 'attachment' AND pm.meta_value = %s ORDER BY p.ID ASC LIMIT 1",
					$wpdb->posts,
					$wpdb->postmeta,
					$rel_path
				)
			);
		}

		$upload_dir = \wp_get_upload_dir();
		$abs_file   = rtrim( $upload_dir['basedir'], '/' ) . '/' . ltrim( $rel_path, '/' );
		$url        = rtrim( $upload_dir['baseurl'], '/' ) . '/' . ltrim( $rel_path, '/' );

		if ( $dry_run ) {
			WP_CLI::log( sprintf( '[dry-run] attachment %s -> existing=%d file_exists=%s', $rel_path, $att_id, is_file( $abs_file ) ? 'yes' : 'no' ) );
			return $att_id;
		}

		if ( $att_id <= 0 ) {
			if ( ! is_file( $abs_file ) ) {
				WP_CLI::error( 'seed-blog: missing media file on disk: ' . $abs_file );
				return 0;
			}
			$inserted = \wp_insert_attachment(
				array(
					'guid'           => $url,
					'post_mime_type' => 'image/webp',
					'post_title'     => \wp_slash( $title ),
					'post_content'   => '',
					'post_status'    => 'inherit',
				),
				$abs_file,
				0,
				true
			);
			if ( \is_wp_error( $inserted ) ) {
				WP_CLI::error( sprintf( 'seed-blog: failed registering attachment %s: %s', $rel_path, $inserted->get_error_message() ) );
				return 0;
			}
			$att_id = (int) $inserted;
		}

		\update_post_meta( $att_id, '_wp_attached_file', $rel_path );
		\update_post_meta(
			$att_id,
			'_wp_attachment_metadata',
			array(
				'width'    => $width,
				'height'   => $height,
				'file'     => $rel_path,
				'filesize' => is_file( $abs_file ) ? (int) filesize( $abs_file ) : 0,
				'sizes'    => array(),
			)
		);
		if ( '' !== $alt ) {
			\update_post_meta( $att_id, '_wp_attachment_image_alt', \wp_slash( $alt ) );
		}

		return $att_id;
	}

	/**
	 * Resolves the canonical administrator author ID for engineering journal posts
	 * and ensures its public `display_name` never leaks raw login identifiers (`md_admin`).
	 *
	 * @param bool $dry_run Whether `--dry-run` is active.
	 */
	private function resolve_author_id( bool $dry_run = false ): int {
		$author_id = 0;
		if ( \function_exists( 'get_current_user_id' ) ) {
			$current = (int) \get_current_user_id();
			if ( $current > 0 ) {
				$author_id = $current;
			}
		}
		if ( $author_id <= 0 && \function_exists( 'get_users' ) ) {
			$admins = \get_users(
				array(
					'role'    => 'administrator',
					'number'  => 1,
					'orderby' => 'ID',
					'order'   => 'ASC',
					'fields'  => 'ID',
				)
			);
			if ( isset( $admins[0] ) && (int) $admins[0] > 0 ) {
				$author_id = (int) $admins[0];
			}
		}

		if ( ! $dry_run && $author_id > 0 && \function_exists( 'get_userdata' ) && \function_exists( 'wp_update_user' ) ) {
			$user = \get_userdata( $author_id );
			if ( false !== $user ) {
				$display = trim( (string) $user->display_name );
				$login   = trim( (string) $user->user_login );
				if ( '' === $display || $display === $login || in_array( strtolower( $display ), array( 'md_admin', 'local-admin', 'admin' ), true ) ) {
					\wp_update_user(
						array(
							'ID'           => $author_id,
							'display_name' => 'Foshan Engineering Desk · Metal Divider',
							'nickname'     => 'Foshan Engineering Desk · Metal Divider',
						)
					);
				}
			}
		}

		return $author_id > 0 ? $author_id : 1;
	}
}
