<?php
/**
 * Tests for LiveCanvasLocalizer class.
 *
 * @package MetalDivider\Site
 */

declare( strict_types = 1 );

namespace MetalDivider\Site\Tests\Unit\I18n;

use MetalDivider\Site\I18n\Languages;
use MetalDivider\Site\I18n\LiveCanvasLocalizer;
use MetalDivider\Site\I18n\TemplateStore;
use MetalDivider\Site\Tests\TestCase;
use WP_Mock;

/**
 * Tests LiveCanvas dynamic template and partial priming filters and RTL language attributes.
 *
 * @covers \MetalDivider\Site\I18n\LiveCanvasLocalizer
 */
final class LiveCanvasLocalizerTest extends TestCase {

	/**
	 * Tears down the fixture.
	 */
	public function tearDown(): void {
		Languages::force_for_tests( null );
		TemplateStore::set_storage_dir_for_tests( null );
		parent::tearDown();
	}

	/**
	 * Verifies filter_language_attributes for LTR and RTL.
	 */
	public function test_filter_language_attributes_for_ltr_and_rtl(): void {
		$localizer = new LiveCanvasLocalizer();

		Languages::force_for_tests( 'zh' );
		$zh_attr = $localizer->filter_language_attributes( 'class="html-root"' );
		$this->assertStringContainsString( 'lang="zh-Hans"', $zh_attr );
		$this->assertStringContainsString( 'dir="ltr"', $zh_attr );

		Languages::force_for_tests( 'pt-br' );
		$pt_attr = $localizer->filter_language_attributes( 'lang="en-US" dir="ltr"' );
		$this->assertStringContainsString( 'lang="pt-BR"', $pt_attr );
		$this->assertStringContainsString( 'dir="ltr"', $pt_attr );

		// Arabic must have dir="rtl".
		Languages::force_for_tests( 'ar' );
		$ar_attr = $localizer->filter_language_attributes( 'lang="en-US" dir="ltr"' );
		$this->assertStringContainsString( 'lang="ar"', $ar_attr );
		$this->assertStringContainsString( 'dir="rtl"', $ar_attr );
	}

	/**
	 * Verifies hook and filter registration.
	 */
	public function test_register_hooks_filters(): void {
		$localizer = new LiveCanvasLocalizer();

		WP_Mock::expectFilterAdded( 'lc_modify_template_id', array( $localizer, 'prime_dynamic_template' ), 20, 1 );
		WP_Mock::expectFilterAdded( 'wpml_object_id', array( $localizer, 'prime_chrome_partial' ), 20, 2 );
		WP_Mock::expectFilterAdded( 'pre_do_shortcode_tag', array( $localizer, 'render_lc_partial_shortcode' ), 20, 3 );
		WP_Mock::expectFilterAdded( 'lc_modify_template_content', array( $localizer, 'rewrite_urls' ), 20, 1 );
		WP_Mock::expectFilterAdded( 'lc_modify_header_content', array( $localizer, 'rewrite_urls' ), 20, 1 );
		WP_Mock::expectFilterAdded( 'lc_modify_footer_content', array( $localizer, 'rewrite_urls' ), 20, 1 );
		WP_Mock::expectFilterAdded( 'language_attributes', array( $localizer, 'filter_language_attributes' ), 20, 1 );

		$localizer->register();
		$this->assertConditionsMet();
	}

	/**
	 * LiveCanvas reads raw post fields; concurrent requests must still read the English source.
	 *
	 * @dataProvider cache_modes
	 * @param bool $persistent Whether the backend shares groups across requests.
	 */
	public function test_raw_templates_and_chrome_are_localized_only_in_the_current_request( bool $persistent ): void {
		TemplateStore::set_storage_dir_for_tests( __DIR__ );
		WP_Mock::userFunction( 'is_admin' )->andReturn( false );
		WP_Mock::userFunction( 'get_post_meta' )->andReturn( '' );
		$keys    = array(
			10 => 'tpl:home',
			20 => 'part:header',
			30 => 'part:footer',
		);
		$phrases = array(
			'en' => array(
				10 => 'Screen',
				20 => 'Welcome',
				30 => 'Contact',
			),
			'ar' => array(
				10 => 'شاشة',
				20 => 'مرحباً',
				30 => 'اتصل بنا',
			),
			'de' => array(
				10 => 'Sichtschutz',
				20 => 'Willkommen',
				30 => 'Kontakt',
			),
		);
		$source  = array();
		foreach ( $keys as $id => $key ) {
			$post               = new \WP_Post( (object) array() );
			$post->ID           = $id;
			$post->post_name    = array(
				10 => 'md-home',
				20 => 'header',
				30 => 'footer',
			)[ $id ];
			$post->post_content = $phrases['en'][ $id ];
			$source[ $id ]      = $post;
		}
		foreach ( array( 'ar', 'de' ) as $lang ) {
			$store = array();
			foreach ( $keys as $id => $key ) {
				$store[ $key ] = array(
					'src_hash' => hash( 'sha256', $source[ $id ]->post_content ),
					'html'     => $phrases[ $lang ][ $id ],
				);
			}
			WP_Mock::userFunction( 'get_option' )->with( 'md_i18n_templates_' . $lang, array() )->andReturn( $store );
		}
		$shared = $source;
		/**
		 * Post entries visible to the current request.
		 *
		 * @var array<int, \WP_Post> $runtime
		 */
		$runtime    = array();
		$local_only = array();
		WP_Mock::userFunction( 'wp_cache_add_non_persistent_groups' )->andReturnUsing(
			static function ( $groups ) use ( &$local_only ): void {
				$local_only = array_merge( $local_only, (array) $groups );
			}
		);
		WP_Mock::userFunction( 'get_post' )->andReturnUsing(
			static function ( int $id ) use ( &$runtime, &$shared, &$local_only, $source, $persistent ): \WP_Post {
				$visible = $persistent && ! in_array( 'posts', $local_only, true ) ? $shared : $source;
				return clone ( $runtime[ $id ] ?? $visible[ $id ] );
			}
		);
		WP_Mock::userFunction( 'wp_cache_set' )->andReturnUsing(
			static function ( int $id, \WP_Post $post, string $group ) use ( &$runtime, &$shared, &$local_only, $persistent ): bool {
				$runtime[ $id ] = clone $post;
				if ( $persistent && ! in_array( $group, $local_only, true ) ) {
					$shared[ $id ] = clone $post;
				}
				return true;
			}
		);
		foreach ( array( 'ar', 'en', 'de', 'ar', 'en' ) as $lang ) {
			$runtime    = array();
			$local_only = array();
			Languages::force_for_tests( $lang );
			$localizer = new LiveCanvasLocalizer();
			foreach ( $keys as $id => $key ) {
				$resolved = 'tpl:home' === $key ? $localizer->prime_dynamic_template( $id ) : $localizer->prime_chrome_partial( $id, 'lc_partial' );
				$this->assertSame( $id, $resolved );
				$rendered = \get_post( $id );
				$this->assertInstanceOf( \WP_Post::class, $rendered );
				$this->assertSame( $phrases[ $lang ][ $id ], $rendered->post_content, 'raw ' . $key . ' in ' . $lang );
				$this->assertSame( $phrases['en'][ $id ], $shared[ $id ]->post_content, 'another request sees the canonical ' . $key );
			}
			if ( 'en' === $lang ) {
				$this->assertSame( array(), $local_only, 'the source-language request keeps its normal cache policy' );
			}
		}
	}

	/**
	 * WordPress and the persistent object-cache configuration exercise the same renderer.
	 *
	 * @return array<string, array{bool}>
	 */
	public static function cache_modes(): array {
		return array(
			'WordPress request cache' => array( false ),
			'shared object cache'     => array( true ),
		);
	}

	/**
	 * Verifies rewrite_urls preserves rendered RTL arrows for Arabic and cleans banned glossary terms for Chinese.
	 */
	public function test_rewrite_urls_preserves_rtl_arrows_and_sanitizes_zh_glossary(): void {
		WP_Mock::userFunction( 'is_admin' )->zeroOrMoreTimes()->andReturn( false );
		WP_Mock::userFunction( 'wp_doing_ajax' )->zeroOrMoreTimes()->andReturn( false );
		WP_Mock::userFunction( 'wp_doing_cron' )->zeroOrMoreTimes()->andReturn( false );
		WP_Mock::userFunction( 'get_option' )->zeroOrMoreTimes()->with( 'home' )->andReturn( 'https://metal-divider.com' );

		$localizer = new LiveCanvasLocalizer();

		Languages::force_for_tests( 'ar' );
		$ar_out = $localizer->rewrite_urls( '<a href="/inquiry/">اطلب عرض سعر ←</a><span>→</span>' );
		$this->assertSame( '<a href="/ar/inquiry/">اطلب عرض سعر ←</a><span>→</span>', $ar_out );

		Languages::force_for_tests( 'zh' );
		$zh_out = $localizer->rewrite_urls( '<a href="/patterns/">浏览产品目录与批量订单</a>' );
		$this->assertSame( '<a href="/zh/patterns/">浏览图案目录与批量项目</a>', $zh_out );
	}
}
