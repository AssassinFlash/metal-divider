<?php
/**
 * The `wp md-site sync-patterns` command.
 *
 * @package MetalDivider\Site
 */

declare( strict_types = 1 );

namespace MetalDivider\Site\Cli;

use MetalDivider\Site\I18n\Languages;
use MetalDivider\Site\Seo\LlmsTxt;
use MetalDivider\Site\Seo\PatternMetadata;
use WP_CLI;
use WP_Post;

/**
 * Idempotently normalizes the 19 historical noisy pattern display names,
 * writes the 6-branch (A–F) deterministic SEO titles (48–58 chars) and
 * meta descriptions (140–154 chars) across all 146 published English source
 * patterns without ever modifying URL slugs (`post_name`), and seeds missing
 * per-pattern ACF `summary` prose from `content/copy/pattern-summaries.json`.
 */
final class PatternSyncCommand {

	/**
	 * Default relative path to the curated pattern summaries seed JSON.
	 */
	public const DEFAULT_SUMMARIES_REL = 'content/copy/pattern-summaries.json';

	/**
	 * ACF field key for the pattern `summary` field (`pattern-copy.php`).
	 */
	private const SUMMARY_ACF_KEY = 'field_md_summary';

	/**
	 * Optional custom plugin root directory (used by unit tests).
	 *
	 * @var string|null
	 */
	private ?string $plugin_dir;

	/**
	 * Initializer.
	 *
	 * @param string|null $plugin_dir Optional custom plugin root for tests.
	 */
	public function __construct( ?string $plugin_dir = null ) {
		$this->plugin_dir = $plugin_dir;
	}

	/**
	 * Normalizes pattern display names, syncs 146 SEO titles/descriptions, and seeds summaries.
	 *
	 * ## OPTIONS
	 *
	 * [--dry-run]
	 * : Preview planned updates without writing to the database.
	 *
	 * [--check]
	 * : Read-only drift check; exits non-zero if any pattern diverges from target.
	 *
	 * [--summaries=<path>]
	 * : Path to curated pattern summaries JSON seed (defaults to `content/copy/pattern-summaries.json`).
	 *
	 * [--overwrite-summaries]
	 * : Also overwrite existing non-empty `summary` values when the seed file carries a different string.
	 *
	 * ## EXAMPLES
	 *
	 *     wp md-site sync-patterns --dry-run --user=1
	 *     wp md-site sync-patterns --user=1
	 *     wp md-site sync-patterns --check --user=1
	 *
	 * @subcommand sync-patterns
	 * @when after_wp_load
	 *
	 * @param array<int, string>   $args       Positional arguments (unused).
	 * @param array<string, mixed> $assoc_args Associative options.
	 */
	public function sync_patterns( array $args, array $assoc_args ): void {
		unset( $args );
		if ( ! current_user_can( 'manage_options' ) ) {
			WP_CLI::error( 'Run as an administrator: wp md-site sync-patterns --user=<admin>.' );
		}

		Languages::with_language(
			Languages::SOURCE,
			function () use ( $assoc_args ): void {
				$this->execute_sync( $assoc_args );
			}
		);
	}

	/**
	 * Executes the pattern sync or drift check in the canonical English language context.
	 *
	 * @param array<string, mixed> $assoc_args CLI options.
	 */
	private function execute_sync( array $assoc_args ): void {
		$dry_run             = isset( $assoc_args['dry-run'] );
		$check_only          = isset( $assoc_args['check'] );
		$overwrite_summaries = isset( $assoc_args['overwrite-summaries'] );
		$summaries_path      = isset( $assoc_args['summaries'] ) && is_string( $assoc_args['summaries'] ) && '' !== trim( $assoc_args['summaries'] )
			? trim( $assoc_args['summaries'] )
			: $this->default_summaries_path();

		$summaries_seed = PatternMetadata::load_summaries_seed( $summaries_path );
		$repaired_seed  = PatternMetadata::load_repaired_summaries_seed( $summaries_path );
		$products       = Languages::source_posts(
			'product',
			array(
				'orderby' => 'ID',
				'order'   => 'ASC',
			)
		);

		if ( array() === $products ) {
			WP_CLI::error( 'sync-patterns: no published English product patterns found.' );
		}

		$titles_updated      = 0;
		$skus_updated        = 0;
		$seo_titles_updated  = 0;
		$seo_descs_updated   = 0;
		$summaries_updated   = 0;
		$translations_synced = 0;
		$alts_updated        = 0;
		$drift_rows          = array();
		$seen_seo_titles     = array();

		global $wpdb;

		foreach ( $products as $product ) {
			$pid        = (int) $product->ID;
			$slug       = strtolower( trim( (string) $product->post_name ) );
			$raw_title  = (string) $product->post_title;
			$clean_name = PatternMetadata::clean_display_name( $slug, $raw_title );
			if ( '' === $clean_name ) {
				continue;
			}

			$target_post_title = PatternMetadata::canonical_post_title( $clean_name );
			$raw_open_area     = (string) \get_post_meta( $pid, 'open_area', true );
			$raw_density       = (string) \get_post_meta( $pid, 'visual_density', true );
			$current_sku       = (string) \get_post_meta( $pid, '_sku', true );
			$current_seo_title = (string) \get_post_meta( $pid, '_seopress_titles_title', true );
			$current_seo_desc  = (string) \get_post_meta( $pid, '_seopress_titles_desc', true );
			$current_summary   = (string) \get_post_meta( $pid, 'summary', true );

			$target_seo_title = PatternMetadata::build_seo_title( $clean_name, $raw_open_area );
			$target_seo_desc  = PatternMetadata::build_seo_description( $clean_name, $raw_open_area, $raw_density );

			$title_len = mb_strlen( $target_seo_title, 'UTF-8' );
			if ( $title_len < 48 || $title_len > 58 ) {
				$drift_rows[] = sprintf( 'pattern %s: generated seo title length %d outside [48, 58]', $slug, $title_len );
			}
			$desc_len = mb_strlen( $target_seo_desc, 'UTF-8' );
			if ( $desc_len < 140 || $desc_len > 154 ) {
				$drift_rows[] = sprintf( 'pattern %s: generated seo desc length %d outside [140, 154]', $slug, $desc_len );
			}
			if ( isset( $seen_seo_titles[ $target_seo_title ] ) ) {
				$drift_rows[] = sprintf( 'pattern %s: duplicate seo title with %s', $slug, $seen_seo_titles[ $target_seo_title ] );
			}
			$seen_seo_titles[ $target_seo_title ] = $slug;

			if ( $raw_title !== $target_post_title ) {
				if ( $check_only ) {
					$drift_rows[] = sprintf( 'pattern %s: post_title differs (%s -> %s)', $slug, $raw_title, $target_post_title );
				} else {
					++$titles_updated;
					if ( ! $dry_run ) {
						$this->update_post_title_preserving_slug( $pid, $target_post_title, $wpdb );
					}
				}
			}

			if ( $current_sku !== $clean_name ) {
				if ( $check_only ) {
					$drift_rows[] = sprintf( 'pattern %s: _sku differs (%s -> %s)', $slug, $current_sku, $clean_name );
				} else {
					++$skus_updated;
					if ( ! $dry_run ) {
						\update_post_meta( $pid, '_sku', \function_exists( 'wp_slash' ) ? \wp_slash( $clean_name ) : $clean_name );
					}
				}
			}

			if ( $current_seo_title !== $target_seo_title ) {
				if ( $check_only ) {
					$drift_rows[] = sprintf( 'pattern %s: _seopress_titles_title differs', $slug );
				} else {
					++$seo_titles_updated;
					if ( ! $dry_run ) {
						\update_post_meta( $pid, '_seopress_titles_title', \function_exists( 'wp_slash' ) ? \wp_slash( $target_seo_title ) : $target_seo_title );
					}
				}
			}

			if ( $current_seo_desc !== $target_seo_desc ) {
				if ( $check_only ) {
					$drift_rows[] = sprintf( 'pattern %s: _seopress_titles_desc differs', $slug );
				} else {
					++$seo_descs_updated;
					if ( ! $dry_run ) {
						\update_post_meta( $pid, '_seopress_titles_desc', \function_exists( 'wp_slash' ) ? \wp_slash( $target_seo_desc ) : $target_seo_desc );
					}
				}
			}

			if ( isset( $summaries_seed[ $slug ] ) ) {
				$seed_summary  = $summaries_seed[ $slug ];
				$is_repaired   = isset( $repaired_seed[ $slug ] );
				$should_write  = '' === trim( $current_summary )
					|| ( ( $overwrite_summaries || $is_repaired ) && trim( $current_summary ) !== $seed_summary );
				$repaired_sync = false;
				if ( $is_repaired ) {
					$cur_inspiration = trim( (string) \get_post_meta( $pid, 'inspiration', true ) );
					$cur_excerpt     = trim( (string) $product->post_excerpt );
					$notable_effect  = trim( (string) \get_post_meta( $pid, 'notable_effect', true ) );
					$target_content  = '<p>' . $seed_summary . '</p>' . ( '' !== $notable_effect ? '<p>' . $notable_effect . '</p>' : '' );
					if (
						( '' !== $cur_inspiration && $cur_inspiration !== $seed_summary )
						|| ( '' !== $cur_excerpt && $cur_excerpt !== $seed_summary )
						|| trim( (string) $product->post_content ) !== $target_content
					) {
						$repaired_sync = true;
					}
				}
				if ( $should_write || $repaired_sync ) {
					if ( $check_only ) {
						$drift_rows[] = sprintf( 'pattern %s: summary missing or stale', $slug );
					} else {
						++$summaries_updated;
						if ( ! $dry_run ) {
							\update_post_meta( $pid, 'summary', \function_exists( 'wp_slash' ) ? \wp_slash( $seed_summary ) : $seed_summary );
							if ( '' === (string) \get_post_meta( $pid, '_summary', true ) ) {
								\update_post_meta( $pid, '_summary', self::SUMMARY_ACF_KEY );
							}
							if ( $is_repaired ) {
								$cur_inspiration = trim( (string) \get_post_meta( $pid, 'inspiration', true ) );
								if ( '' !== $cur_inspiration && $cur_inspiration !== $seed_summary ) {
									\update_post_meta( $pid, 'inspiration', \function_exists( 'wp_slash' ) ? \wp_slash( $seed_summary ) : $seed_summary );
								}
								$notable_effect = trim( (string) \get_post_meta( $pid, 'notable_effect', true ) );
								$target_content = '<p>' . $seed_summary . '</p>' . ( '' !== $notable_effect ? '<p>' . $notable_effect . '</p>' : '' );
								$this->update_post_fields_preserving_slug(
									$pid,
									array(
										'post_excerpt' => $seed_summary,
										'post_content' => $target_content,
									),
									$wpdb
								);
							}
						}
					}
				}
			}

			// Keep existing WPML translations' proper pattern name prefix and _sku aligned without changing slugs.
			if ( ! $check_only && \function_exists( 'has_filter' ) && \has_filter( 'wpml_object_id' ) ) {
				$translations_synced += $this->sync_translated_pattern_names( $pid, $clean_name, $dry_run, $wpdb );
			}

			// Keep product thumbnail and gallery attachment `_wp_attachment_image_alt` free of legacy noisy prefixes across all languages.
			$alts_updated += $this->sync_product_attachment_alts( $pid, $slug, $clean_name, $check_only, $dry_run, $drift_rows );
		}

		if ( $check_only ) {
			if ( array() === $drift_rows ) {
				WP_CLI::success( sprintf( 'sync-patterns drift: 0 rows across %d pattern(s).', count( $products ) ) );
				return;
			}
			foreach ( $drift_rows as $row ) {
				WP_CLI::log( $row );
			}
			WP_CLI::error( sprintf( 'sync-patterns drift: %d row(s) detected.', count( $drift_rows ) ) );
		}

		$total_changes = $titles_updated + $skus_updated + $seo_titles_updated + $seo_descs_updated + $summaries_updated + $translations_synced + $alts_updated;
		if ( ! $dry_run && $total_changes > 0 ) {
			( new LlmsTxt() )->invalidate_cache();
			if ( \function_exists( 'wp_cache_flush' ) ) {
				\wp_cache_flush();
			}
		}

		WP_CLI::success(
			sprintf(
				'sync-patterns%s: %d patterns scanned; titles=%d, skus=%d, seo_titles=%d, seo_descs=%d, summaries=%d (seed=%d), tr_names=%d, alts=%d.',
				$dry_run ? ' (dry run)' : '',
				count( $products ),
				$titles_updated,
				$skus_updated,
				$seo_titles_updated,
				$seo_descs_updated,
				$summaries_updated,
				count( $summaries_seed ),
				$translations_synced,
				$alts_updated
			)
		);
	}

	/**
	 * Updates ONLY `post_title` on a product row without ever touching `post_name` (slug).
	 *
	 * @param int    $post_id    Product post ID.
	 * @param string $post_title New post_title.
	 * @param mixed  $wpdb       WordPress DB handle if available.
	 */
	private function update_post_title_preserving_slug( int $post_id, string $post_title, mixed $wpdb ): void {
		$this->update_post_fields_preserving_slug( $post_id, array( 'post_title' => $post_title ), $wpdb );
	}

	/**
	 * Updates specified post text columns without ever modifying `post_name` (slug).
	 *
	 * @param int                                                                      $post_id Product post ID.
	 * @param array{post_title?: string, post_excerpt?: string, post_content?: string} $fields  Allowed post columns.
	 * @param mixed                                                                    $wpdb    WordPress DB handle if available.
	 */
	private function update_post_fields_preserving_slug( int $post_id, array $fields, mixed $wpdb ): void {
		if ( array() === $fields ) {
			return;
		}
		if ( $wpdb instanceof \wpdb && '' !== $wpdb->posts ) {
			$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->posts,
				$fields,
				array( 'ID' => $post_id )
			);
			if ( \function_exists( 'clean_post_cache' ) ) {
				\clean_post_cache( $post_id );
			}
			return;
		}
		if ( \function_exists( 'wp_update_post' ) ) {
			$postarr = array( 'ID' => $post_id );
			if ( isset( $fields['post_title'] ) ) {
				$postarr['post_title'] = $fields['post_title'];
			}
			if ( isset( $fields['post_excerpt'] ) ) {
				$postarr['post_excerpt'] = $fields['post_excerpt'];
			}
			if ( isset( $fields['post_content'] ) ) {
				$postarr['post_content'] = $fields['post_content'];
			}
			\wp_update_post( $postarr );
		}
	}

	/**
	 * Aligns the leading proper pattern name before ` | ` and `_sku` on all WPML
	 * translations of an English pattern post without touching translated slugs.
	 *
	 * @param int    $source_id  English source product post ID.
	 * @param string $clean_name Canonical clean English pattern name.
	 * @param bool   $dry_run    Whether to skip writes.
	 * @param mixed  $wpdb       WordPress DB handle if available.
	 * @return int Count of translated posts updated.
	 */
	private function sync_translated_pattern_names( int $source_id, string $clean_name, bool $dry_run, mixed $wpdb ): int {
		$updated = 0;
		foreach ( Languages::TARGETS as $lang ) {
			$tr_id = Languages::post_translation( $source_id, $lang );
			if ( $tr_id <= 0 || $tr_id === $source_id ) {
				continue;
			}
			$tr_post = \function_exists( 'get_post' ) ? \get_post( $tr_id ) : null;
			if ( ! $tr_post instanceof WP_Post ) {
				continue;
			}

			$changed  = false;
			$tr_title = (string) $tr_post->post_title;
			if ( str_contains( $tr_title, ' | ' ) ) {
				list( $prefix, $suffix ) = explode( ' | ', $tr_title, 2 );
				if ( trim( $prefix ) !== $clean_name ) {
					$changed = true;
					if ( ! $dry_run ) {
						$this->update_post_title_preserving_slug( $tr_id, $clean_name . ' | ' . $suffix, $wpdb );
					}
				}
			}

			$tr_sku = (string) \get_post_meta( $tr_id, '_sku', true );
			if ( $tr_sku !== $clean_name ) {
				$changed = true;
				if ( ! $dry_run ) {
					\update_post_meta( $tr_id, '_sku', \function_exists( 'wp_slash' ) ? \wp_slash( $clean_name ) : $clean_name );
				}
			}

			if ( $changed ) {
				++$updated;
			}
		}

		return $updated;
	}

	/**
	 * Cleans legacy noisy display-name prefixes and third-party store strings from
	 * `_wp_attachment_image_alt` across a pattern's thumbnail, gallery images, and
	 * their WPML attachment translations.
	 *
	 * @param int               $product_id Product post ID.
	 * @param string            $slug       Canonical product `post_name`.
	 * @param string            $clean_name Canonical clean English pattern name.
	 * @param bool              $check_only Whether running in `--check` mode.
	 * @param bool              $dry_run    Whether to skip DB writes.
	 * @param array<int,string> $drift_rows Drift log accumulator (passed by reference).
	 * @return int Count of attachment alt rows updated.
	 */
	private function sync_product_attachment_alts(
		int $product_id,
		string $slug,
		string $clean_name,
		bool $check_only,
		bool $dry_run,
		array &$drift_rows
	): int {
		$att_ids = array();
		$thumb   = (int) \get_post_meta( $product_id, '_thumbnail_id', true );
		if ( $thumb > 0 ) {
			$att_ids[ $thumb ] = true;
		}
		$gallery = (string) \get_post_meta( $product_id, '_product_image_gallery', true );
		if ( '' !== trim( $gallery ) ) {
			foreach ( explode( ',', $gallery ) as $part ) {
				$gid = (int) trim( $part );
				if ( $gid > 0 ) {
					$att_ids[ $gid ] = true;
				}
			}
		}

		if ( array() === $att_ids ) {
			return 0;
		}

		$all_ids = array_keys( $att_ids );
		if ( \function_exists( 'has_filter' ) && \has_filter( 'wpml_object_id' ) ) {
			foreach ( array_keys( $att_ids ) as $src_att_id ) {
				foreach ( Languages::TARGETS as $lang ) {
					$tr_att_id = Languages::post_translation( $src_att_id, $lang );
					if ( $tr_att_id > 0 && ! isset( $att_ids[ $tr_att_id ] ) ) {
						$att_ids[ $tr_att_id ] = true;
						$all_ids[]             = $tr_att_id;
					}
				}
			}
		}

		$updated = 0;
		foreach ( $all_ids as $att_id ) {
			$cur_alt = (string) \get_post_meta( $att_id, '_wp_attachment_image_alt', true );
			if ( '' === trim( $cur_alt ) ) {
				continue;
			}
			$target_alt = PatternMetadata::clean_attachment_alt( $slug, $clean_name, $cur_alt );
			if ( $target_alt === $cur_alt ) {
				continue;
			}
			if ( $check_only ) {
				$drift_rows[] = sprintf( 'pattern %s: attachment %d alt carries legacy noise', $slug, $att_id );
				continue;
			}
			++$updated;
			if ( ! $dry_run ) {
				\update_post_meta( $att_id, '_wp_attachment_image_alt', \function_exists( 'wp_slash' ) ? \wp_slash( $target_alt ) : $target_alt );
			}
		}

		return $updated;
	}

	/**
	 * Resolves the default `content/copy/pattern-summaries.json` path inside the plugin.
	 */
	private function default_summaries_path(): string {
		$root = null !== $this->plugin_dir && '' !== trim( $this->plugin_dir )
			? rtrim( $this->plugin_dir, '/\\' )
			: dirname( __DIR__, 2 );
		return $root . '/' . self::DEFAULT_SUMMARIES_REL;
	}
}
