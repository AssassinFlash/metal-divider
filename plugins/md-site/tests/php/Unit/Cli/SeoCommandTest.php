<?php
/**
 * Tests for the SEO configuration command.
 *
 * @package MetalDivider\Site
 */

declare( strict_types = 1 );

namespace MetalDivider\Site\Tests\Unit\Cli;

use MetalDivider\Site\Cli\SeoCommand;
use MetalDivider\Site\Seo\Config;
use MetalDivider\Site\Seo\FaqSchema;
use MetalDivider\Site\Tests\TestCase;
use WP_Mock;
use WP_Post;

/**
 * Tests for SeoCommand: the administrator gate, the check mode's
 * drift report, and the apply it drives.
 *
 * @covers \MetalDivider\Site\Cli\SeoCommand
 */
final class SeoCommandTest extends TestCase {

	/**
	 * The option values update_option writes (the fixture's store).
	 *
	 * @var array<string, mixed>
	 */
	private array $state = array();

	/**
	 * The command refuses anyone but an administrator.
	 */
	public function test_gate_refuses_non_administrators(): void {
		WP_Mock::userFunction( 'current_user_can' )->once()->with( 'manage_options' )->andReturn( false );
		$this->expectException( 'WP_CLI\ExitException' );
		$this->expectExceptionMessage( 'Run as an administrator' );
		( new SeoCommand() )->seo( array(), array() );
	}

	/**
	 * On a fully provisioned site — every option at the target, every
	 * page and builder post installed — check reports zero drift.
	 */
	public function test_check_reports_zero_drift_on_a_provisioned_site(): void {
		WP_Mock::userFunction( 'current_user_can' )->once()->with( 'manage_options' )->andReturn( true );
		$this->given_provisioned_site();

		ob_start();
		( new SeoCommand() )->seo( array(), array( 'check' => true ) );
		$output = (string) ob_get_clean();

		$this->assertSame( "wp-cli success: seo drift: 0 rows — the site matches the target.\n", $output );
	}

	/**
	 * The check mode exits 1 with one line per drift row.
	 */
	public function test_check_exits_with_one_line_per_drift_row(): void {
		WP_Mock::userFunction( 'current_user_can' )->once()->with( 'manage_options' )->andReturn( true );
		$this->given_provisioned_site( array( Config::TITLES => array( 'seopress_titles_sep' => '-' ) ) );
		$this->expectOutputString( "wp-cli log: titles option: differs from the target (run wp md-site seo to repair)\n" );
		$this->expectException( 'WP_CLI\ExitException' );
		$this->expectExceptionMessage( 'seo drift: 1 rows (run wp md-site seo to repair)' );
		( new SeoCommand() )->seo( array(), array( 'check' => true ) );
	}

	/**
	 * The apply mode logs every surface's report line and succeeds.
	 */
	public function test_apply_logs_the_report_and_succeeds(): void {
		WP_Mock::userFunction( 'current_user_can' )->once()->with( 'manage_options' )->andReturn( true );
		$this->given_provisioned_site(
			array(
				Config::BLOGNAME => 'metal-divider.com',
				Config::TITLES   => false,
				Config::SITEMAP  => false,
				Config::PRO      => false,
				Config::SOCIAL   => false,
			),
			false
		);

		$deleted_transients = array();
		WP_Mock::userFunction( 'delete_transient' )->andReturnUsing(
			static function ( string $key ) use ( &$deleted_transients ): bool {
				$deleted_transients[] = $key;
				return true;
			}
		);

		ob_start();
		( new SeoCommand() )->seo( array(), array() );
		$output = (string) ob_get_clean();

		$this->assertStringStartsWith( "wp-cli log: titles: written\nwp-cli log: sitemap: written\n", $output );
		$this->assertStringContainsString( 'wp-cli log: blogname: written', $output );
		$this->assertStringContainsString( 'wp-cli log: schema md-schema-product: retired', $output );
		$this->assertStringContainsString( 'wp-cli log: indexnow:', $output );
		$this->assertStringContainsString( 'wp-cli log: llms.txt cache: invalidated (llms.txt + llms-full.txt)', $output );
		$this->assertContains( \MetalDivider\Site\Seo\LlmsTxt::TRANSIENT_KEY, $deleted_transients );
		$this->assertContains( \MetalDivider\Site\Seo\LlmsTxt::FULL_TRANSIENT_KEY, $deleted_transients );
		$this->assertStringEndsWith( "wp-cli success: SEO configuration installed.\n", $output );
	}

	/**
	 * The site both modes run against: the options at their target
	 * (or overridden by $options), every page in page_metas() and the
	 * three builder posts installed with their target metas, the
	 * /pages redirect in place. With $installed false every post
	 * lookup misses, so apply has everything to create.
	 *
	 * @param array<string, mixed> $options  Option overrides against the target.
	 * @param bool                 $installed Whether the pages and posts exist.
	 */
	private function given_provisioned_site( array $options = array(), bool $installed = true ): void {
		$this->state = array();
		WP_Mock::userFunction( 'home_url' )->zeroOrMoreTimes()->andReturnUsing( static fn( string $path = '/' ) => 'http://site.test' . $path );
		WP_Mock::userFunction( 'get_permalink' )->zeroOrMoreTimes()->andReturn( 'http://site.test/faqs/' );
		WP_Mock::passthruFunction( 'wp_strip_all_tags', true );
		WP_Mock::passthruFunction( 'untrailingslashit', true );
		WP_Mock::userFunction( 'wp_json_encode' )->zeroOrMoreTimes()->andReturnUsing(
			static fn( $data, $flags = 0 ) => json_encode( $data, $flags ) // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
		);
		WP_Mock::userFunction( 'get_option' )->zeroOrMoreTimes()->andReturnUsing(
			function ( string $name ) use ( $options ) {
				if ( array_key_exists( $name, $options ) ) {
					return $options[ $name ];
				}
				if ( array_key_exists( $name, $this->state ) ) {
					return $this->state[ $name ];
				}
				return match ( $name ) {
					Config::BLOGNAME => Config::SITE_TITLE,
					Config::TITLES   => Config::titles(),
					Config::SITEMAP  => Config::sitemap(),
					Config::SOCIAL   => Config::social( '' ),
					Config::PRO      => Config::pro( 'http://site.test/' ),
					default          => false,
				};
			}
		);
		WP_Mock::userFunction( 'update_option' )->zeroOrMoreTimes()->andReturnUsing(
			function ( string $name, $value ): bool {
				$this->state[ $name ] = $value;
				return true;
			}
		);

		$faqs_ld = FaqSchema::json_ld(
			\MetalDivider\Site\Presentation\Templates::read( \MetalDivider\Site\Presentation\Templates::path( 'faqs' ) ),
			'http://site.test/faqs/'
		);
		$metas   = $this->target_metas( $faqs_ld );
		$next    = 10;
		WP_Mock::userFunction( 'get_page_by_path' )->zeroOrMoreTimes()->andReturnUsing(
			static function ( string $path ) use ( $installed, $metas ) {
				if ( ! $installed || ! array_key_exists( $path, $metas['posts'] ) ) {
					return null;
				}
				$post              = new WP_Post( new \stdClass() );
				$post->ID          = $metas['posts'][ $path ]['id'];
				$post->post_type   = $metas['posts'][ $path ]['type'];
				$post->post_title  = $metas['posts'][ $path ]['title'];
				$post->post_status = $metas['posts'][ $path ]['status'] ?? 'publish';
				return $post;
			}
		);
		WP_Mock::userFunction( 'get_post_meta' )->zeroOrMoreTimes()->andReturnUsing(
			static function ( int $id, string $key ) use ( $installed, $metas ) {
				if ( ! $installed ) {
					return '';
				}
				return $metas['meta'][ $id ][ $key ] ?? '';
			}
		);
		WP_Mock::userFunction( 'get_posts' )->zeroOrMoreTimes()->andReturnUsing(
			static function ( array $args = array() ) use ( $installed, $metas ) {
				if ( ! $installed ) {
					return array();
				}
				$post     = new WP_Post( new \stdClass() );
				$post->ID = $metas['redirects'][ $args['title'] ?? '' ] ?? 0;
				return array( $post );
			}
		);
		WP_Mock::userFunction( 'wp_insert_post' )->zeroOrMoreTimes()->andReturnUsing(
			static function () use ( &$next ) {
				return ++$next;
			}
		);
		WP_Mock::userFunction( 'update_post_meta' )->zeroOrMoreTimes()->andReturn( true );
		$series_metas = Config::series_metas();
		$series_ids   = array();
		$series_num   = 500;
		foreach ( array_keys( $series_metas ) as $series_slug ) {
			$series_ids[ $series_slug ] = ++$series_num;
		}
		WP_Mock::userFunction( 'get_term_by' )->zeroOrMoreTimes()->andReturnUsing(
			static function ( string $field, string $value, string $taxonomy ) use ( $installed, $series_ids ) {
				if ( ! $installed || 'slug' !== $field || 'product_cat' !== $taxonomy || ! isset( $series_ids[ $value ] ) ) {
					return false;
				}
				$term           = new \WP_Term( new \stdClass() );
				$term->term_id  = $series_ids[ $value ];
				$term->slug     = $value;
				$term->taxonomy = $taxonomy;
				return $term;
			}
		);
		$series_meta_by_id = array();
		foreach ( $series_metas as $series_slug => $s_meta ) {
			$series_meta_by_id[ $series_ids[ $series_slug ] ] = $s_meta;
		}
		WP_Mock::userFunction( 'get_term_meta' )->zeroOrMoreTimes()->andReturnUsing(
			static function ( int $term_id, string $key ) use ( $installed, $series_meta_by_id ) {
				if ( ! $installed ) {
					return '';
				}
				return $series_meta_by_id[ $term_id ][ $key ] ?? '';
			}
		);
		WP_Mock::userFunction( 'update_term_meta' )->zeroOrMoreTimes()->andReturn( true );
		WP_Mock::userFunction( 'wp_slash' )->zeroOrMoreTimes()->andReturnUsing( static fn( $value ) => $value );
		WP_Mock::userFunction( 'is_wp_error' )->zeroOrMoreTimes()->andReturn( false );
		WP_Mock::userFunction( 'untrailingslashit' )->zeroOrMoreTimes()->andReturnUsing( static fn( string $value ) => rtrim( $value, '/' ) );
	}

	/**
	 * The fixture's post table: every page and builder post the check
	 * walks (keys are the paths Config looks up), with the exact metas
	 * of the target (so the fixture itself exercises Config's own
	 * builders against the real faqs template).
	 *
	 * @param string $faqs_ld The FAQPage payload built from the real template.
	 * @return array{posts: array<string, array{id: int<1, max>, type: non-empty-string, title: string, status?: non-empty-string}>, meta: array<int, array<string, mixed>>, redirects: array<string, int<1, max>>}
	 */
	private function target_metas( string $faqs_ld ): array {
		$inquiry       = 101;
		$privacy       = 102;
		$blog          = 103;
		$thank_you     = 104;
		$faqs          = 105;
		$hub           = 106;
		$about         = 107;
		$manufacturing = 108;
		$gallery       = 109;
		$geometric     = 110;
		$custom        = 111;
		$chinese       = 112;
		$glass         = 113;
		$outdoor       = 114;
		$expanded      = 115;
		$laser_panels  = 116;
		$perforated    = 117;
		$stainless     = 118;
		$s_product     = 201;
		$s_faq         = 202;
		$s_article     = 203;
		$redirect      = 301;
		$config        = new Config();
		$page_metas    = $config->page_metas( '' );

		$posts = array(
			'inquiry'                           => array(
				'id'    => $inquiry,
				'type'  => 'page',
				'title' => 'Inquiry',
			),
			'privacy'                           => array(
				'id'    => $privacy,
				'type'  => 'page',
				'title' => 'Privacy policy',
			),
			'blog'                              => array(
				'id'    => $blog,
				'type'  => 'page',
				'title' => 'Blog',
			),
			'inquiry/thank-you'                 => array(
				'id'    => $thank_you,
				'type'  => 'page',
				'title' => 'Inquiry thank you',
			),
			'faqs'                              => array(
				'id'    => $faqs,
				'type'  => 'page',
				'title' => 'FAQs & Downloads',
			),
			'pattern-category'                  => array(
				'id'    => $hub,
				'type'  => 'page',
				'title' => 'Pattern series hub',
			),
			'about-us'                          => array(
				'id'    => $about,
				'type'  => 'page',
				'title' => 'About us',
			),
			'manufacturing-process'             => array(
				'id'    => $manufacturing,
				'type'  => 'page',
				'title' => 'Manufacturing process',
			),
			'project-gallery'                   => array(
				'id'    => $gallery,
				'type'  => 'page',
				'title' => 'Project gallery',
			),
			'laser-cut-geometric-metal-screens' => array(
				'id'    => $geometric,
				'type'  => 'page',
				'title' => 'Laser-cut geometric screens',
			),
			'custom-metal-divider-screens'      => array(
				'id'    => $custom,
				'type'  => 'page',
				'title' => 'Custom metal divider screens',
			),
			'chinese-style-artistic-screens'    => array(
				'id'    => $chinese,
				'type'  => 'page',
				'title' => 'Chinese style screens',
			),
			'glass-hybrid-screens'              => array(
				'id'    => $glass,
				'type'  => 'page',
				'title' => 'Glass hybrid screens',
			),
			'outdoor-privacy-landscape-screens' => array(
				'id'    => $outdoor,
				'type'  => 'page',
				'title' => 'Outdoor privacy screens',
			),
			'expanded-metal-panels'             => array(
				'id'    => $expanded,
				'type'  => 'page',
				'title' => 'Expanded metal panels',
			),
			'laser-cut-panels'                  => array(
				'id'    => $laser_panels,
				'type'  => 'page',
				'title' => 'Laser-cut panels',
			),
			'perforated-panels'                 => array(
				'id'    => $perforated,
				'type'  => 'page',
				'title' => 'Perforated panels',
			),
			'stainless-steel-screens'           => array(
				'id'    => $stainless,
				'type'  => 'page',
				'title' => 'Stainless steel screens',
			),
			'md-schema-product'                 => array(
				'id'     => $s_product,
				'type'   => 'seopress_schemas',
				'title'  => 'Product — pattern pages',
				'status' => 'draft',
			),
			'md-schema-faq'                     => array(
				'id'    => $s_faq,
				'type'  => 'seopress_schemas',
				'title' => 'FAQPage — /pages/faqs',
			),
			'md-schema-article'                 => array(
				'id'    => $s_article,
				'type'  => 'seopress_schemas',
				'title' => 'BlogPosting — journal posts',
			),
		);

		$meta = array(
			$inquiry       => $page_metas['inquiry'],
			$privacy       => $page_metas['privacy'],
			$blog          => $page_metas['blog'],
			$thank_you     => $page_metas['inquiry/thank-you'],
			$hub           => $page_metas['pattern-category'],
			$faqs          => $page_metas['faqs'],
			$about         => $page_metas['about-us'],
			$manufacturing => $page_metas['manufacturing-process'],
			$gallery       => $page_metas['project-gallery'],
			$geometric     => $page_metas['laser-cut-geometric-metal-screens'],
			$custom        => $page_metas['custom-metal-divider-screens'],
			$chinese       => $page_metas['chinese-style-artistic-screens'],
			$glass         => $page_metas['glass-hybrid-screens'],
			$outdoor       => $page_metas['outdoor-privacy-landscape-screens'],
			$expanded      => $page_metas['expanded-metal-panels'],
			$laser_panels  => $page_metas['laser-cut-panels'],
			$perforated    => $page_metas['perforated-panels'],
			$stainless     => $page_metas['stainless-steel-screens'],
			$s_product     => array(
				'_seopress_pro_rich_snippets_type'         => 'products',
				'_seopress_pro_rich_snippets_rules'        => array(
					array(
						array(
							'filter' => 'post_type',
							'cpt'    => 'product',
							'cond'   => 'equal',
						),
					),
				),
				'_seopress_pro_rich_snippets_product_name' => 'post_title',
				'_seopress_pro_rich_snippets_product_description' => 'post_excerpt',
				'_seopress_pro_rich_snippets_product_img'  => 'post_thumbnail',
				'_seopress_pro_rich_snippets_product_sku'  => 'product_sku',
				'_seopress_pro_rich_snippets_product_brand' => 'manual_global',
				'_seopress_pro_rich_snippets_product_brand_manual_global' => 'MetalDivider',
				'_seopress_pro_rich_snippets_product_price' => 'none',
				'_seopress_pro_rich_snippets_product_price_valid_date' => 'none',
				'_seopress_pro_rich_snippets_product_price_currency' => 'none',
				'_seopress_pro_rich_snippets_product_condition' => 'none',
				'_seopress_pro_rich_snippets_product_availability' => 'none',
				'_seopress_pro_rich_snippets_product_global_ids' => 'none',
				'_seopress_pro_rich_snippets_product_global_ids_value' => 'none',
				'_seopress_pro_rich_snippets_product_positive_notes' => 'none',
				'_seopress_pro_rich_snippets_product_negative_notes' => 'none',
			),
			$s_faq         => array(
				'_seopress_pro_rich_snippets_type'   => 'custom',
				'_seopress_pro_rich_snippets_rules'  => array(
					array(
						array(
							'filter' => 'postId',
							'postId' => (string) $faqs,
							'cond'   => 'equal',
						),
					),
				),
				'_seopress_pro_rich_snippets_custom' => $faqs_ld,
			),
			$s_article     => array(
				'_seopress_pro_rich_snippets_type'         => 'articles',
				'_seopress_pro_rich_snippets_rules'        => array(
					array(
						array(
							'filter' => 'post_type',
							'cpt'    => 'post',
							'cond'   => 'equal',
						),
					),
				),
				'_seopress_pro_rich_snippets_article_type' => 'BlogPosting',
				'_seopress_pro_rich_snippets_article_title' => 'post_title',
				'_seopress_pro_rich_snippets_article_desc' => 'post_excerpt',
				'_seopress_pro_rich_snippets_article_img'  => 'post_thumbnail',
				'_seopress_pro_rich_snippets_article_author' => 'none',
			),
			$redirect      => array(
				'_seopress_redirections_enabled'       => 'yes',
				'_seopress_redirections_type'          => '301',
				'_seopress_redirections_value'         => '/',
				'_seopress_redirections_param'         => 'without_param',
				'_seopress_redirections_logged_status' => 'both',
				'_seopress_redirections_enabled_regex' => '',
			),
		);

		// Every other redirect the table declares, each on its own post with its
		// own target: `redirect_is_current()` compares the stored value against
		// that row's target, so a shared post would make all but one look stale.
		// Derived from the table so this fixture cannot fall behind it again.
		$redirect_ids = array( 'pages' => $redirect );
		$next_id      = $redirect;
		foreach ( (array) ( new \ReflectionClass( Config::class ) )->getConstant( 'REDIRECT_TARGETS' ) as $r_title => $r_target ) {
			if ( 'pages' === $r_title ) {
				continue;
			}
			++$next_id;
			$redirect_ids[ (string) $r_title ] = $next_id;
			$meta[ $next_id ]                  = array(
				'_seopress_redirections_enabled'       => 'yes',
				'_seopress_redirections_type'          => '301',
				'_seopress_redirections_value'         => (string) $r_target,
				'_seopress_redirections_param'         => 'without_param',
				'_seopress_redirections_logged_status' => 'both',
				'_seopress_redirections_enabled_regex' => '',
			);
		}

		return array(
			'posts'     => $posts,
			'meta'      => $meta,
			'redirects' => $redirect_ids,
		);
	}
}
