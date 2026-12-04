<?php
/**
 * Tests for the SEOPress configuration plane's target state.
 *
 * @package MetalDivider\Site
 */

declare( strict_types = 1 );

namespace MetalDivider\Site\Tests\Unit\Seo;

use MetalDivider\Site\Seo\Config;
use MetalDivider\Site\Tests\TestCase;
use WP_Mock;

/**
 * Tests for Config: the declarative target — the templates of spec
 * 22 §2.2, the noindex faces of §2.1, the sitemap of §4.1, the
 * robots.txt of §4.2, the Knowledge Graph of §3.3 — and the
 * idempotent apply that writes it.
 *
 * @covers \MetalDivider\Site\Seo\Config
 */
final class ConfigTest extends TestCase {

	/**
	 * The option values update_option writes (the fixture's store).
	 *
	 * @var array<string, mixed>
	 */
	private array $store = array();

	/**
	 * The separator helper the robots file trims with.
	 */
	public function setUp(): void {
		parent::setUp();
		WP_Mock::userFunction( 'untrailingslashit' )->zeroOrMoreTimes()->andReturnUsing( static fn( string $value ) => rtrim( $value, '/' ) );
		WP_Mock::userFunction( 'get_term_by' )->zeroOrMoreTimes()->andReturn( false );
	}

	/**
	 * The separator and the hand-written home meta (T1: copy, not a
	 * template).
	 */
	public function test_titles_carry_the_sep_and_the_home_copy(): void {
		$titles = Config::titles();
		$this->assertSame( '—', $titles['seopress_titles_sep'] );
		$this->assertSame( 'Custom 304/316 Stainless Screen Factory — MetalDivider', $titles['seopress_titles_home_site_title'] );
		$this->assertStringContainsString( 'Foshan direct factory for custom 304/316 stainless steel', $titles['seopress_titles_home_site_desc'] );
		$this->assertSame( 'MetalDivider', Config::SITE_TITLE );
	}

	/**
	 * The single templates are the minimal fallback (O3): title and
	 * excerpt, the same three content types the site carries.
	 */
	public function test_titles_single_templates_are_the_minimal_fallback(): void {
		$single = Config::titles()['seopress_titles_single_titles'];
		$this->assertSame( array( 'post', 'page', 'product' ), array_keys( $single ) );
		foreach ( $single as $template ) {
			$this->assertSame( '%%post_title%% %%sep%% %%sitetitle%%', $template['title'] );
			$this->assertSame( '%%post_excerpt%%', $template['description'] );
		}
	}

	/**
	 * The taxonomy templates (T4/T7) carry the pagination variable;
	 * the series and blog-category descriptions stay unset (per-term
	 * hand copy, O4); tags are out of the index.
	 */
	public function test_titles_taxonomy_templates(): void {
		$tax = Config::titles()['seopress_titles_tax_titles'];
		$this->assertSame( '%%term_title%% %%sep%% %%sitetitle%%', $tax['product_cat']['title'] );
		$this->assertArrayNotHasKey( 'description', $tax['product_cat'] );
		$this->assertSame( '%%term_title%% %%current_pagination%% %%sep%% Blog %%sep%% %%sitetitle%%', $tax['category']['title'] );
		$this->assertSame( '1', $tax['post_tag']['noindex'] );
	}

	/**
	 * The shop archive is hand-written (T5) and the blog index carries
	 * its template (T6).
	 */
	public function test_titles_archive_templates(): void {
		$archives = Config::titles()['seopress_titles_archive_titles'];
		$this->assertSame( '146 Laser-Cut Stainless Screen Patterns — MetalDivider', $archives['product']['title'] );
		$this->assertStringContainsString( '146 custom 304/316 stainless steel', $archives['product']['description'] );
		$this->assertSame( 'Architectural Metal Screen Journal %%sep%% %%sitetitle%%', $archives['post']['title'] );
	}

	/**
	 * The four noindex faces of §2.1 (T12): search, date, author,
	 * attachment. The thank-you page's noindex is a page meta, not a
	 * global switch.
	 */
	public function test_titles_noindex_faces(): void {
		$titles = Config::titles();
		$this->assertSame( '1', $titles['seopress_titles_archives_search_title_noindex'] );
		$this->assertSame( '1', $titles['seopress_titles_archives_date_noindex'] );
		$this->assertSame( '1', $titles['seopress_titles_archives_author_noindex'] );
		$this->assertSame( '1', $titles['seopress_titles_attachments_noindex'] );
	}

	/**
	 * The sitemap (§4.1): page/post/product in, the two taxonomies in,
	 * the image extension on.
	 */
	public function test_sitemap_includes_and_image_extension(): void {
		$sitemap = Config::sitemap();
		$this->assertSame( '1', $sitemap['seopress_xml_sitemap_general_enable'] );
		$this->assertSame( '1', $sitemap['seopress_xml_sitemap_img_enable'] );
		$this->assertSame( array( 'post', 'page', 'product' ), array_keys( $sitemap['seopress_xml_sitemap_post_types_list'] ) );
		$this->assertSame( array( 'category', 'product_cat' ), array_keys( $sitemap['seopress_xml_sitemap_taxonomies_list'] ) );
	}

	/**
	 * The robots.txt (§4.2): the seven lines, no AI-crawler blocks,
	 * and the Sitemap directive at the native endpoint.
	 */
	public function test_robots_is_the_seven_lines_plus_the_native_sitemap(): void {
		$robots = Config::robots( 'https://metal-divider.com/' );
		$this->assertStringStartsWith(
			"User-agent: *\n"
			. "Content-Signal: search=yes, ai-input=yes, ai-train=yes\n"
			. "Allow: /\n"
			. "Disallow: /wp-admin/\n"
			. "Allow: /wp-admin/admin-ajax.php\n"
			. "Disallow: /?s=\n"
			. "Disallow: /search/\n",
			$robots
		);
		foreach ( array( 'GPTBot', 'OAI-SearchBot', 'ChatGPT-User', 'ClaudeBot', 'PerplexityBot', 'Google-Extended', 'Applebot-Extended' ) as $bot ) {
			$this->assertStringContainsString(
				"User-agent: {$bot}\nContent-Signal: search=yes, ai-input=yes, ai-train=yes\nAllow: /",
				$robots
			);
		}
		$this->assertStringEndsWith( 'Sitemap: https://metal-divider.com/sitemaps.xml', $robots );
	}

	/**
	 * The PRO features: breadcrumbs and their JSON-LD on, the builder
	 * on, the robots file in — and the WooCommerce cart/checkout
	 * noindex switches this target does not carry (§2.1: those pages
	 * do not exist).
	 */
	public function test_pro_carries_breadcrumbs_builder_and_robots(): void {
		$pro = Config::pro( 'https://metal-divider.com/' );
		$this->assertSame( '1', $pro['seopress_breadcrumbs_enable'] );
		$this->assertSame( '1', $pro['seopress_breadcrumbs_json_enable'] );
		$this->assertSame( '1', $pro['seopress_rich_snippets_enable'] );
		$this->assertSame( '1', $pro['seopress_robots_enable'] );
		$this->assertSame( Config::robots( 'https://metal-divider.com/' ), $pro['seopress_robots_file'] );
		$this->assertArrayNotHasKey( 'seopress_woocommerce_cart_page_no_index', $pro );
		$this->assertArrayNotHasKey( 'seopress_woocommerce_checkout_page_no_index', $pro );
	}

	/**
	 * The Knowledge Graph (§3.3): Organization — the entity name, the
	 * email, the phone, the sales contact type — and no logo keys
	 * until an attachment exists.
	 */
	public function test_social_knowledge_without_a_logo(): void {
		$social = Config::social( null );
		$this->assertSame( 'Organization', $social['seopress_social_knowledge_type'] );
		$this->assertSame( 'MetalDivider', $social['seopress_social_knowledge_name'] );
		$this->assertSame( 'info@metal-divider.com', $social['seopress_social_knowledge_email'] );
		$this->assertSame( '+8613068660419', $social['seopress_social_knowledge_phone'] );
		$this->assertSame( 'sales', $social['seopress_social_knowledge_contact_type'] );
		$this->assertSame( '1', $social['seopress_social_facebook_og'] );
		$this->assertSame( '1', $social['seopress_social_twitter_card_og'] );
		$this->assertSame( 'large', $social['seopress_social_twitter_card_img_size'] );
		$this->assertArrayNotHasKey( 'seopress_social_knowledge_img', $social );
		$this->assertArrayNotHasKey( 'seopress_social_facebook_img', $social );
		$this->assertArrayNotHasKey( 'seopress_social_facebook_img_default', $social );
	}

	/**
	 * With the chrome logo's attachment, the Knowledge Graph logo and
	 * the fallback og:image / twitter:image carry its URL while leaving
	 * `seopress_social_facebook_img_default` off (`''`) so per-pattern
	 * thumbnails are never overridden.
	 */
	public function test_social_carries_the_logo_when_it_exists(): void {
		$social = Config::social( 'https://metal-divider.com/wp-content/uploads/metal-divider-primary-logo--120w.webp' );
		$this->assertSame( 'https://metal-divider.com/wp-content/uploads/metal-divider-primary-logo--120w.webp', $social['seopress_social_knowledge_img'] );
		$this->assertSame( 'https://metal-divider.com/wp-content/uploads/metal-divider-primary-logo--120w.webp', $social['seopress_social_facebook_img'] );
		$this->assertSame( '', $social['seopress_social_facebook_img_default'] );
		$this->assertSame( 'https://metal-divider.com/wp-content/uploads/metal-divider-primary-logo--120w.webp', $social['seopress_social_twitter_card_img'] );
	}

	/**
	 * When no media-library attachment exists, logo_url() prefers the shipped
	 * 512×512 PNG brand mark over smaller webp variants.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_logo_url_prefers_shipped_512w_png_over_smaller_webp_assets(): void {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WordPress core constant defined in an isolated test process.
		define( 'WP_PLUGIN_DIR', dirname( __DIR__, 5 ) );
		WP_Mock::userFunction( 'get_page_by_path' )->andReturn( null );
		WP_Mock::userFunction( 'plugins_url' )->andReturnUsing(
			static fn( string $path ): string => 'https://metal-divider.com/wp-content/plugins/md-site/' . ltrim( $path, '/' )
		);

		$config = new Config();
		$method = new \ReflectionMethod( Config::class, 'logo_url' );
		$url    = $method->invoke( $config );

		$this->assertSame(
			'https://metal-divider.com/wp-content/plugins/md-site/assets/brand/metal-divider-icon-512.png',
			$url
		);

		$social_method = new \ReflectionMethod( Config::class, 'social_with_logo' );
		$social        = $social_method->invoke( $config );
		$this->assertIsArray( $social );
		$this->assertSame( $url, $social['seopress_social_knowledge_img'] );
		$this->assertSame(
			'https://metal-divider.com/wp-content/plugins/md-site/assets/brand/metal-divider-social-1200x630.png',
			$social['seopress_social_facebook_img']
		);
		$this->assertSame( '', $social['seopress_social_facebook_img_default'] );
		$this->assertSame(
			'https://metal-divider.com/wp-content/plugins/md-site/assets/brand/metal-divider-social-1200x630.png',
			$social['seopress_social_twitter_card_img']
		);
	}

	/**
	 * When the 512w PNG is absent, logo_url() falls back to 480w webp first
	 * and then 240w webp, preserving the declared priority order.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_logo_url_falls_back_from_480w_to_240w_when_512w_is_absent(): void {
		$tmp_root  = sys_get_temp_dir() . '/md-config-logo-test-' . uniqid( '', true );
		$brand_dir = $tmp_root . '/md-site/assets/brand';
		mkdir( $brand_dir, 0755, true );

		try {
			file_put_contents( $brand_dir . '/metal-divider-logo-480w.webp', '480w' );
			file_put_contents( $brand_dir . '/metal-divider-logo-240w.webp', '240w' );

			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WordPress core constant defined in an isolated test process.
			define( 'WP_PLUGIN_DIR', $tmp_root );
			WP_Mock::userFunction( 'get_page_by_path' )->andReturn( null );
			WP_Mock::userFunction( 'plugins_url' )->andReturnUsing(
				static fn( string $path ): string => 'https://metal-divider.com/wp-content/plugins/md-site/' . ltrim( $path, '/' )
			);

			$config = new Config();
			$method = new \ReflectionMethod( Config::class, 'logo_url' );

			$this->assertSame(
				'https://metal-divider.com/wp-content/plugins/md-site/assets/brand/metal-divider-logo-480w.webp',
				$method->invoke( $config )
			);

			unlink( $brand_dir . '/metal-divider-logo-480w.webp' );
			$this->assertSame(
				'https://metal-divider.com/wp-content/plugins/md-site/assets/brand/metal-divider-logo-240w.webp',
				$method->invoke( $config )
			);
		} finally {
			@unlink( $brand_dir . '/metal-divider-logo-480w.webp' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- cleanup.
			@unlink( $brand_dir . '/metal-divider-logo-240w.webp' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- cleanup.
			@rmdir( $brand_dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- cleanup.
			@rmdir( $tmp_root . '/md-site/assets' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- cleanup.
			@rmdir( $tmp_root . '/md-site' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- cleanup.
			@rmdir( $tmp_root ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- cleanup.
		}
	}

	/**
	 * The SEO-owned pages' metas (T9/T10/T11/T6): inquiry and privacy
	 * titles, the blog index's title, the thank-you noindex, and the
	 * seventeen page descriptions. Eighteen keys; the thank-you page stays noindex only.
	 */
	public function test_page_metas_table(): void {
		$metas = ( new Config() )->page_metas( '' );
		$this->assertCount( 18, $metas );
		$this->assertSame(
			array(
				'pattern-category',
				'inquiry',
				'faqs',
				'about-us',
				'manufacturing-process',
				'project-gallery',
				'laser-cut-geometric-metal-screens',
				'blog',
				'custom-metal-divider-screens',
				'privacy',
				'chinese-style-artistic-screens',
				'glass-hybrid-screens',
				'outdoor-privacy-landscape-screens',
				'expanded-metal-panels',
				'laser-cut-panels',
				'perforated-panels',
				'stainless-steel-screens',
				'inquiry/thank-you',
			),
			array_keys( $metas )
		);
		$this->assertSame( 'Request a Custom Stainless Screen Quote — MetalDivider', $metas['inquiry']['_seopress_titles_title'] );
		$this->assertSame( 'Project Inquiry & Data Privacy Policy — MetalDivider', $metas['privacy']['_seopress_titles_title'] );
		$this->assertSame( 'Architectural Metal Screen Journal %%sep%% %%sitetitle%% %%current_pagination%%', $metas['blog']['_seopress_titles_title'] );
		$this->assertSame(
			array( '_seopress_robots_index' => 'yes' ),
			$metas['inquiry/thank-you']
		);
		// All 16 indexable core pages carry approved titles (51-58 chars) and descriptions (143-154 chars).
		foreach ( $metas as $slug => $row ) {
			if ( 'inquiry/thank-you' === $slug || 'blog' === $slug ) {
				continue;
			}
			$this->assertArrayHasKey( '_seopress_titles_title', $row, "Missing approved title for {$slug}" );
			$this->assertArrayHasKey( '_seopress_titles_desc', $row, "Missing approved desc for {$slug}" );
			$t_len = strlen( $row['_seopress_titles_title'] );
			$d_len = strlen( $row['_seopress_titles_desc'] );
			$this->assertGreaterThanOrEqual( 48, $t_len, "{$slug} title too short: {$row['_seopress_titles_title']}" );
			$this->assertLessThanOrEqual( 60, $t_len, "{$slug} title too long: {$row['_seopress_titles_title']}" );
			$this->assertGreaterThanOrEqual( 140, $d_len, "{$slug} desc too short: {$row['_seopress_titles_desc']}" );
			$this->assertLessThanOrEqual( 158, $d_len, "{$slug} desc too long: {$row['_seopress_titles_desc']}" );
		}
		$this->assertCount( 17, array_filter( $metas, static fn( array $row ): bool => isset( $row['_seopress_titles_desc'] ) ) );

		// All 9 product_cat series carry approved titles (54-57 chars) and descriptions (150-155 chars).
		$series = Config::series_metas();
		$this->assertCount( 9, $series );
		$this->assertStringContainsString( 'Mashrabiya', $series['pattern-moroccan-arabic']['_seopress_titles_title'] );
		$this->assertStringContainsString( 'Chinese Lattice', $series['pattern-asian']['_seopress_titles_title'] );
		$this->assertStringContainsString( 'Art Deco', $series['pattern-vintage-retro']['_seopress_titles_title'] );
		foreach ( $series as $slug => $row ) {
			$this->assertGreaterThanOrEqual( 50, strlen( $row['_seopress_titles_title'] ), "{$slug} series title length" );
			$this->assertLessThanOrEqual( 60, strlen( $row['_seopress_titles_title'] ), "{$slug} series title length" );
			$this->assertGreaterThanOrEqual( 145, strlen( $row['_seopress_titles_desc'] ), "{$slug} series desc length" );
			$this->assertLessThanOrEqual( 158, strlen( $row['_seopress_titles_desc'] ), "{$slug} series desc length" );
		}
	}

	/**
	 * The install's sample page is not a meta target: it is not part of the
	 * site's information architecture and production does not publish it, so
	 * a row for it made `seo --check` report it missing on a correct site
	 * and asked config to create a page the site does not want. Its noindex
	 * belongs to the render-time rule (`Seo\PageNoindex`), which costs
	 * nothing when the page is absent.
	 */
	public function test_the_sample_page_is_not_a_meta_target(): void {
		$metas = ( new Config() )->page_metas( '' );
		$this->assertArrayNotHasKey( 'sample-page', $metas, 'config must not demand a page the site does not publish' );
	}

	/**
	 * Every noindex row stores SEOPress's checkbox value, never the string
	 * `noindex`: `seopress_titles_noindex_post_option()` reads only `yes`,
	 * so storing `noindex` in the meta silently drops the noindex instead of
	 * moving it (measured on dev, where the page became `index, follow`).
	 *
	 * The canonical is kept by normalizing the bypass return value at render
	 * time (`Seo\PageNoindex`), not by changing this meta. This test exists
	 * so a later "tidy-up" of the string cannot undo that.
	 */
	public function test_noindex_rows_use_the_checkbox_value_not_the_bypass_string(): void {
		$metas = ( new Config() )->page_metas( '' );
		$rows  = array_filter( $metas, static fn( array $m ): bool => isset( $m['_seopress_robots_index'] ) );
		$this->assertNotEmpty( $rows, 'the site has noindex pages to guard' );
		foreach ( $rows as $slug => $m ) {
			$this->assertSame(
				'yes',
				$m['_seopress_robots_index'],
				"{$slug} must store the checkbox value; 'noindex' there removes the noindex"
			);
		}
	}

	/**
	 * The /pages shell carries no meta target, because it is not a page:
	 * issue #4 makes it a URL prefix that 301s home, and the migration
	 * writes the content pages at the site root. A row for it asks the
	 * site for a page that must never exist — `apply()` can only report
	 * it pending and `check()` can only report it missing, forever, on a
	 * correct site.
	 *
	 * The shell's non-indexability is the redirect's job, so this test
	 * holds both halves: no meta row for it, and the redirect that makes
	 * the row unnecessary.
	 */
	public function test_the_pages_shell_is_a_redirect_not_a_meta_target(): void {
		$metas = ( new Config() )->page_metas( '' );
		$this->assertArrayNotHasKey( 'pages', $metas, 'the shell must not be demanded as a page' );

		$reflection = new \ReflectionClass( Config::class );
		$table      = $reflection->getConstant( 'REDIRECT_TARGETS' );
		$this->assertIsArray( $table );
		$this->assertSame(
			'/',
			$table['pages'],
			'the shell is expressed as the 301 that keeps it out of the index'
		);
		// This used to assert the table equalled exactly this one entry, which
		// made the incompleteness look correct: SEOPress matches a redirect
		// title as an exact path, so `pages` covered `/pages` and none of the
		// thirteen `/pages/<handle>` URLs. Completeness is now PageRedirectTest's
		// job; this one only pins the shell entry itself.
	}

	/**
	 * The apply() write: the four options land, every missing page is
	 * reported as pending (the migrator creates pages; a missing page
	 * is a report line, never a write), and the builder posts and the
	 * /pages redirect it made are in the report.
	 */
	public function test_apply_writes_the_target_and_reports_pending_pages(): void {
		$this->store = array();
		WP_Mock::userFunction( 'home_url' )->andReturnUsing( static fn( string $path = '/' ) => 'http://site.test' . $path );
		WP_Mock::userFunction( 'get_option' )->andReturnUsing(
			function ( string $name ) {
				return $this->store[ $name ] ?? false;
			}
		);
		WP_Mock::userFunction( 'update_option' )->andReturnUsing(
			function ( string $name, $value ): bool {
				$this->store[ $name ] = $value;
				return true;
			}
		);
		WP_Mock::userFunction( 'is_wp_error' )->zeroOrMoreTimes()->andReturn( false );
		// No pages and no logo attachment exist on this site.
		WP_Mock::userFunction( 'get_page_by_path' )->andReturn( null );
		WP_Mock::userFunction( 'wp_get_attachment_url' )->never();
		// The two builder posts that do not need a page (the FAQPage
		// needs /faqs/) insert once each; the redirect posts too.
		$made = 0;
		WP_Mock::userFunction( 'wp_insert_post' )->andReturnUsing(
			static function () use ( &$made ) {
				return ++$made;
			}
		);
		WP_Mock::userFunction( 'update_post_meta' )->andReturn( true );
		WP_Mock::userFunction( 'wp_slash' )->andReturnUsing( static fn( $value ) => $value );
		WP_Mock::userFunction( 'get_posts' )->andReturn( array() );

		$lines = ( new Config() )->apply();

		$this->assertSame( Config::titles(), $this->store[ Config::TITLES ] );
		$this->assertSame( Config::sitemap(), $this->store[ Config::SITEMAP ] );
		$this->assertSame( Config::social( '' ), $this->store[ Config::SOCIAL ], 'no logo attachment: the logo keys stay out' );
		$this->assertStringContainsString( 'Sitemap: http://site.test/sitemaps.xml', $this->store[ Config::PRO ]['seopress_robots_file'] );
		$joined = implode( "\n", $lines );
		$this->assertStringContainsString( 'schema md-schema-product: retired', $joined );
		$this->assertStringNotContainsString( 'schema md-schema-product (products): created', $joined );
		$this->assertStringContainsString( 'schema md-schema-article (articles): created', $joined );
		$this->assertStringContainsString( 'schema faq: /faqs/ is not installed', $joined );
		$this->assertStringContainsString( 'redirect /pages → /: created', $joined );
		$this->assertStringNotContainsString( 'redirect /pattern-category/pattern-gradient', $joined, 'the gradient series is live (issue #25): no 301 may take its visitors away' );
		$this->assertStringContainsString( 'page inquiry: not installed', $joined );
		$this->assertStringContainsString( 'page inquiry/thank-you: not installed', $joined );
		$this->assertStringNotContainsString( 'page pages:', $joined, 'the shell is a redirect, never a page the apply waits on' );
		$this->assertStringContainsString( 'no logo attachment yet', $joined );
	}

	/**
	 * A published legacy `md-schema-product` builder post is reported as drift by
	 * check(), demoted to draft by apply(), and clean/idempotent once drafted.
	 */
	public function test_retired_product_schema_is_demoted_to_draft_and_flagged_as_drift(): void {
		$this->store         = array();
		$legacy              = new \WP_Post( new \stdClass() );
		$legacy->ID          = 978;
		$legacy->post_type   = 'seopress_schemas';
		$legacy->post_name   = 'md-schema-product';
		$legacy->post_status = 'publish';

		WP_Mock::userFunction( 'home_url' )->andReturnUsing( static fn( string $path = '/' ) => 'http://site.test' . $path );
		WP_Mock::userFunction( 'get_option' )->andReturnUsing(
			function ( string $name ) {
				return $this->store[ $name ] ?? false;
			}
		);
		WP_Mock::userFunction( 'update_option' )->andReturnUsing(
			function ( string $name, $value ): bool {
				$this->store[ $name ] = $value;
				return true;
			}
		);
		WP_Mock::userFunction( 'is_wp_error' )->zeroOrMoreTimes()->andReturn( false );
		WP_Mock::userFunction( 'get_page_by_path' )->andReturnUsing(
			static fn( string $path ) => 'md-schema-product' === $path ? $legacy : null
		);
		WP_Mock::userFunction( 'get_posts' )->andReturn( array() );
		WP_Mock::userFunction( 'wp_insert_post' )->andReturn( 1 );
		WP_Mock::userFunction( 'update_post_meta' )->andReturn( true );
		WP_Mock::userFunction( 'wp_slash' )->andReturnUsing( static fn( $value ) => $value );

		$updated_args = array();
		WP_Mock::userFunction( 'wp_update_post' )->once()->andReturnUsing(
			static function ( array $args ) use ( &$updated_args, $legacy ): int {
				$updated_args        = $args;
				$legacy->post_status = 'draft';
				return (int) $legacy->ID;
			}
		);

		// 1. Before apply, check() reports the published retired post as drift.
		$drift_before = ( new Config() )->check();
		$this->assertContains(
			'schema md-schema-product: still published (retired; run wp md-site seo to draft)',
			$drift_before
		);

		// 2. First apply() demotes the legacy post to draft.
		$first_lines = ( new Config() )->apply();
		$this->assertSame( 978, $updated_args['ID'] );
		$this->assertSame( 'draft', $updated_args['post_status'] );
		$this->assertContains( 'schema md-schema-product: retired (set to draft)', $first_lines );

		// 3. Once drafted, check() no longer flags it and second apply() is a no-op (wp_update_post not called again).
		$drift_after = ( new Config() )->check();
		$this->assertNotContains(
			'schema md-schema-product: still published (retired; run wp md-site seo to draft)',
			$drift_after
		);
		$second_lines = ( new Config() )->apply();
		$this->assertContains( 'schema md-schema-product: retired', $second_lines );
	}

	/**
	 * When a non-empty ABSPATH is provided, apply() and check() synchronize the
	 * IndexNow key option and `<ABSPATH>/<key>.txt` verification file idempotently.
	 */
	public function test_apply_and_check_sync_indexnow_when_abspath_defined(): void {
		$tmp_dir = sys_get_temp_dir() . '/md-config-indexnow-' . bin2hex( random_bytes( 6 ) );
		$this->assertTrue( mkdir( $tmp_dir, 0700, true ) );

		$this->store = array();
		WP_Mock::userFunction( 'home_url' )->andReturnUsing( static fn( string $path = '/' ) => 'http://site.test' . $path );
		WP_Mock::userFunction( 'get_option' )->andReturnUsing(
			function ( string $name ) {
				return $this->store[ $name ] ?? false;
			}
		);
		WP_Mock::userFunction( 'update_option' )->andReturnUsing(
			function ( string $name, $value ): bool {
				$this->store[ $name ] = $value;
				return true;
			}
		);
		WP_Mock::userFunction( 'is_wp_error' )->zeroOrMoreTimes()->andReturn( false );
		WP_Mock::userFunction( 'get_page_by_path' )->andReturn( null );
		WP_Mock::userFunction( 'get_posts' )->andReturn( array() );
		WP_Mock::userFunction( 'wp_insert_post' )->andReturn( 1 );
		WP_Mock::userFunction( 'update_post_meta' )->andReturn( true );
		WP_Mock::userFunction( 'wp_slash' )->andReturnUsing( static fn( $value ) => $value );

		$config = new Config( $tmp_dir . '/' );

		try {
			$drift_before = $config->check();
			$this->assertStringContainsString( 'indexnow key: missing or invalid', implode( "\n", $drift_before ) );

			$first_lines = $config->apply();
			$this->assertContains( 'indexnow: key generated, file written', $first_lines );

			$key = (string) ( $this->store[ \MetalDivider\Site\Seo\IndexNow::OPTION_KEY ] ?? '' );
			$this->assertTrue( \MetalDivider\Site\Seo\IndexNow::is_valid_key( $key ) );
			$this->assertFileExists( $tmp_dir . '/' . $key . '.txt' );

			$second_lines = $config->apply();
			$this->assertContains( 'indexnow: key present, file unchanged', $second_lines );

			$drift_after = $config->check();
			$this->assertStringNotContainsString( 'indexnow', implode( "\n", $drift_after ) );
		} finally {
			foreach ( (array) glob( $tmp_dir . '/*' ) as $file ) {
				if ( is_string( $file ) && is_file( $file ) ) {
					unlink( $file );
				}
			}
			if ( is_dir( $tmp_dir ) ) {
				rmdir( $tmp_dir );
			}
		}
	}

	/**
	 * The surviving redirect ignores the query string. SEOPress reads an
	 * empty `_seopress_redirections_param` as `exact_match` and only fires
	 * when the mode is *not* `exact_match`, so without this field
	 * `/pages?utm_source=…` is a 404 while `/pages` redirects.
	 */
	public function test_apply_redirect_carries_the_without_param_mode(): void {
		$this->store = array();
		WP_Mock::userFunction( 'home_url' )->andReturnUsing( static fn( string $path = '/' ) => 'http://site.test' . $path );
		WP_Mock::userFunction( 'get_option' )->andReturn( false );
		WP_Mock::userFunction( 'update_option' )->andReturn( true );
		WP_Mock::userFunction( 'is_wp_error' )->zeroOrMoreTimes()->andReturn( false );
		WP_Mock::userFunction( 'get_page_by_path' )->andReturn( null );
		WP_Mock::userFunction( 'wp_get_attachment_url' )->never();
		$made = 0;
		WP_Mock::userFunction( 'wp_insert_post' )->andReturnUsing(
			static function () use ( &$made ) {
				return ++$made;
			}
		);
		$metas = array();
		WP_Mock::userFunction( 'update_post_meta' )->andReturnUsing(
			static function ( int $id, string $key, $value ) use ( &$metas ): bool {
				$metas[ $id ][ $key ] = $value;
				return true;
			}
		);
		WP_Mock::userFunction( 'wp_slash' )->andReturnUsing( static fn( $value ) => $value );
		WP_Mock::userFunction( 'get_posts' )->andReturn( array() );

		( new Config() )->apply();

		$redirect = null;
		foreach ( $metas as $id => $row ) {
			if ( '/' === ( $row['_seopress_redirections_value'] ?? null ) ) {
				$redirect = $row;
				break;
			}
		}
		$this->assertNotNull( $redirect, 'the /pages redirect was written' );
		$this->assertSame( 'without_param', $redirect['_seopress_redirections_param'] );
	}

	/**
	 * The drift check reads the query-string mode too: a site whose
	 * redirect predates the field is stale and repaired by apply.
	 */
	public function test_check_reports_a_redirect_without_the_param_mode(): void {
		WP_Mock::userFunction( 'home_url' )->andReturn( 'http://site.test/' );
		WP_Mock::userFunction( 'get_option' )->andReturnUsing(
			fn( string $name ) => match ( $name ) {
				Config::TITLES  => Config::titles(),
				Config::SITEMAP => Config::sitemap(),
				Config::SOCIAL  => Config::social( '' ),
				Config::PRO     => Config::pro( 'http://site.test/' ),
				default         => false,
			}
		);
		WP_Mock::userFunction( 'get_page_by_path' )->andReturn( null );
		WP_Mock::userFunction( 'is_wp_error' )->andReturn( false );
		$post     = new \WP_Post( new \stdClass() );
		$post->ID = 42;
		WP_Mock::userFunction( 'get_posts' )->andReturn( array( $post ) );
		// The redirect post exists with every field but the mode.
		$stored = array(
			'_seopress_redirections_enabled'       => 'yes',
			'_seopress_redirections_type'          => '301',
			'_seopress_redirections_value'         => '/',
			'_seopress_redirections_logged_status' => 'both',
			'_seopress_redirections_enabled_regex' => '',
		);
		WP_Mock::userFunction( 'get_post_meta' )->andReturnUsing(
			static fn( int $id, string $key ) => $stored[ $key ] ?? ''
		);

		$rows = ( new Config() )->check();

		$this->assertContains( 'redirect /pages → /: missing or stale', $rows );
	}
}
