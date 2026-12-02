<?php
/**
 * Tests for Dictionary class.
 *
 * @package MetalDivider\Site
 */

declare( strict_types = 1 );

namespace MetalDivider\Site\Tests\Unit\I18n;

use MetalDivider\Site\I18n\Dictionary;
use MetalDivider\Site\I18n\Languages;
use MetalDivider\Site\Tests\TestCase;

/**
 * Tests dictionary retrieval and 304/316 preservation across all nine languages.
 *
 * @covers \MetalDivider\Site\I18n\Dictionary
 */
final class DictionaryTest extends TestCase {

	/**
	 * Tears down the fixture.
	 */
	public function tearDown(): void {
		Languages::force_for_tests( null );
		parent::tearDown();
	}

	/**
	 * Verifies material_wording preserves 304 and 316 in all 9 languages.
	 */
	public function test_material_wording_preserves_304_316_in_all_nine_languages(): void {
		foreach ( Languages::ALL as $code ) {
			$text = Dictionary::text( 'material_wording', $code );
			$this->assertStringContainsString( '304', $text, "304 missing in language {$code}" );
			$this->assertStringContainsString( '316', $text, "316 missing in language {$code}" );
			$this->assertStringContainsString( '304 / 316', $text, "304 / 316 format missing in language {$code}" );
		}
	}

	/**
	 * Verifies spec bar labels exist in all 9 languages.
	 */
	public function test_spec_bar_labels_exist_in_all_nine_languages(): void {
		$keys = array(
			'spec_material',
			'spec_style',
			'spec_open_area',
			'spec_visual_density',
			'spec_repeat_behavior',
			'spec_best_fit',
			'spec_motifs',
		);

		foreach ( Languages::ALL as $code ) {
			foreach ( $keys as $k ) {
				$val = Dictionary::text( $k, $code );
				$this->assertNotEmpty( $val );
				$this->assertNotSame( $k, $val, "Key {$k} untranslated in {$code}" );
			}
		}
	}

	/**
	 * Verifies ACF choices exist in all 9 languages.
	 */
	public function test_acf_choices_exist_in_all_nine_languages(): void {
		$choice_keys = array(
			'best_fit.architectural-screening',
			'best_fit.decorative-screening',
			'visual_density.open',
			'visual_density.balanced',
			'visual_density.dense',
			'visual_density.custom',
			'repeat_behavior.repeating',
			'repeat_behavior.flowing',
			'motif.abstract',
			'motif.geometric',
			'series.abstract',
			'series.geometric',
		);

		foreach ( Languages::ALL as $code ) {
			foreach ( $choice_keys as $ck ) {
				$val = Dictionary::text( $ck, $code );
				$this->assertNotEmpty( $val );
				$this->assertNotSame( $ck, $val, "Choice key {$ck} untranslated in {$code}" );
			}
		}
	}

	/**
	 * Verifies chrome_config returns complete keys for all languages.
	 */
	public function test_chrome_config_returns_complete_keys_for_all_languages(): void {
		$required_keys = array(
			'noResults',
			'kindPattern',
			'kindPage',
			'kindArticle',
			'copied',
			'copyFailed',
			'copyEmailSuccess',
			'copyEmailFallback',
			'viewAllResults',
			'clearSearch',
			'closeLabel',
			'selectLanguage',
		);

		foreach ( Languages::ALL as $code ) {
			$cfg = Dictionary::chrome_config( $code );
			foreach ( $required_keys as $rk ) {
				$this->assertArrayHasKey( $rk, $cfg );
				$this->assertNotEmpty( $cfg[ $rk ] );
			}
		}
	}

	/**
	 * Verifies fallback behavior for unknown keys.
	 */
	public function test_fallback_behavior(): void {
		// Missing key falls back to key.
		$this->assertSame( 'non_existent_key', Dictionary::text( 'non_existent_key', 'en' ) );
		$this->assertSame( 'non_existent_key', Dictionary::text( 'non_existent_key', 'zh' ) );
	}

	/**
	 * Verifies catalog summary, pagination, empty-state, and PDP hero sentence keys are localized across all target languages.
	 */
	public function test_catalog_and_pdp_hero_ui_keys_localized_across_all_target_languages(): void {
		$keys = array(
			'hero_sentence',
			'hero_sentence_fit',
			'catalog_summary',
			'catalog_search_summary',
			'pattern_plural',
			'pager_prev',
			'pager_next',
			'pager_aria',
			'empty_search_title',
			'empty_search_body',
			'empty_series_title',
			'empty_series_body',
		);

		foreach ( Languages::TARGETS as $code ) {
			foreach ( $keys as $key ) {
				$en_val = Dictionary::text( $key, 'en' );
				$tr_val = Dictionary::text( $key, $code );
				$this->assertNotEmpty( $tr_val, "Key {$key} empty in {$code}" );
				$this->assertNotSame( $key, $tr_val, "Key {$key} missing in {$code}" );
				$this->assertNotSame( $en_val, $tr_val, "Key {$key} still in English in {$code}" );
			}
		}
	}

	/**
	 * Verifies SEO metadata keys and breadcrumb labels exist in all 9 languages and obey Chinese glossary rules.
	 */
	public function test_seo_and_breadcrumb_keys_localized_and_glossary_clean(): void {
		$seo_keys = array(
			'patterns_breadcrumb',
			'seo_home_title',
			'seo_home_desc',
			'seo_shop_title',
			'seo_shop_desc',
			'seo_page_num',
		);

		foreach ( Languages::ALL as $code ) {
			foreach ( $seo_keys as $key ) {
				$val = Dictionary::text( $key, $code );
				$this->assertNotEmpty( $val, "Key {$key} empty in {$code}" );
				$this->assertNotSame( $key, $val, "Key {$key} missing in {$code}" );
				if ( 'en' !== $code && 'seo_page_num' !== $key ) {
					$this->assertNotSame( Dictionary::text( $key, 'en' ), $val, "Key {$key} untranslated in {$code}" );
				}
			}
		}

		// Simplified Chinese SEO and breadcrumb strings must never contain banned terms 订单 / 产品 / 商店.
		foreach ( $seo_keys as $key ) {
			$zh_val = Dictionary::text( $key, 'zh' );
			$this->assertStringNotContainsString( '订单', $zh_val );
			$this->assertStringNotContainsString( '产品', $zh_val );
			$this->assertStringNotContainsString( '商店', $zh_val );
		}
	}

	/**
	 * Verifies item_list_name across all 9 languages uses Pattern Library wording
	 * and contains no legacy inquiry-list or banned glossary terms.
	 */
	public function test_item_list_name_is_localized_and_glossary_clean_across_all_nine_languages(): void {
		$expected = array(
			'en'    => 'Metal Screen Pattern Library',
			'zh'    => '金属屏风图案库',
			'es'    => 'Biblioteca de patrones de celosías metálicas',
			'pt-br' => 'Biblioteca de padrões de painéis metálicos',
			'de'    => 'Metalltrennwand-Musterbibliothek',
			'fr'    => 'Bibliothèque de motifs de claustras métalliques',
			'ar'    => 'مكتبة أنماط الفواصل المعدنية',
			'id'    => 'Pustaka Pola Partisi Logam',
			'vi'    => 'Thư viện mẫu vách ngăn kim loại',
		);

		foreach ( Languages::ALL as $code ) {
			$val = Dictionary::text( 'item_list_name', $code );
			$this->assertNotEmpty( $val, "item_list_name empty in {$code}" );
			$this->assertSame( $expected[ $code ], $val, "Unexpected item_list_name in {$code}" );
			$this->assertStringNotContainsStringIgnoringCase( 'inquir', $val, "Legacy inquiry wording in {$code}" );
		}

		$zh_val = Dictionary::text( 'item_list_name', 'zh' );
		foreach ( array( '清单', '款式', '花型', '订单', '产品', '商店' ) as $banned ) {
			$this->assertStringNotContainsString( $banned, $zh_val );
		}

		$en_val = Dictionary::text( 'item_list_name', 'en' );
		$this->assertStringNotContainsStringIgnoringCase( 'product', $en_val );
	}

	/**
	 * Verifies pdp_eyebrow_pattern exists across all 9 locales with native word order
	 * (including Arabic modifier order) and seo_home_desc avoids 24-hour promises.
	 */
	public function test_pdp_eyebrow_pattern_and_business_day_sla_across_all_nine_languages(): void {
		$expected = array(
			'en'    => '%s Pattern',
			'zh'    => '%s图案',
			'es'    => 'Patrón %s',
			'pt-br' => 'Padrão %s',
			'de'    => 'Muster %s',
			'fr'    => 'Motif %s',
			'ar'    => 'نمط %s',
			'id'    => 'Pola %s',
			'vi'    => 'Hoa văn %s',
		);

		foreach ( Languages::ALL as $code ) {
			$tpl = Dictionary::text( 'pdp_eyebrow_pattern', $code );
			$this->assertSame( $expected[ $code ], $tpl, "Unexpected pdp_eyebrow_pattern for {$code}" );
			$this->assertStringContainsString( '%s', $tpl, "Missing placeholder in {$code}" );

			$desc = Dictionary::text( 'seo_home_desc', $code );
			$this->assertStringNotContainsStringIgnoringCase( '24 hour', $desc, "24-hour claim leaked in {$code} seo_home_desc" );
			$this->assertStringNotContainsString( '24 小时', $desc, "24-hour Chinese claim leaked in {$code} seo_home_desc" );
		}

		$this->assertSame( 'نمط هندسي', sprintf( Dictionary::text( 'pdp_eyebrow_pattern', 'ar' ), Dictionary::text( 'series.geometric', 'ar' ) ) );
		$this->assertStringContainsString( '1 个工作日内', Dictionary::text( 'seo_home_desc', 'zh' ) );

		// German dictionary must never carry Abschirmung; Arabic must never carry شاشات; French must never carry Écran.
		$this->assertStringNotContainsStringIgnoringCase( 'abschirm', Dictionary::text( 'best_fit.architectural-screening', 'de' ) );
		$this->assertStringNotContainsStringIgnoringCase( 'abschirm', Dictionary::text( 'best_fit.decorative-screening', 'de' ) );
		$this->assertStringNotContainsStringIgnoringCase( 'abschirm', Dictionary::text( 'seo_home_title', 'de' ) );
		$this->assertStringNotContainsString( 'شاشات', Dictionary::text( 'seo_home_title', 'ar' ) );
		$this->assertStringNotContainsString( 'شاشات', Dictionary::text( 'seo_shop_title', 'ar' ) );
		$this->assertStringNotContainsStringIgnoringCase( 'écran', Dictionary::text( 'best_fit.architectural-screening', 'fr' ) );
	}
}
