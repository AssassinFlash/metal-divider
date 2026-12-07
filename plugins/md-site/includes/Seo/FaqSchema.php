<?php
/**
 * The FAQPage schema's single source: the Q&A of the FAQs face.
 *
 * @package MetalDivider\Site\Seo
 */

declare( strict_types = 1 );

namespace MetalDivider\Site\Seo;

/**
 * Extracts the Q&A pairs from the single-source FAQ component (the
 * faqs face's markup, spec 08 D2: the PDP FAQ component and the
 * /pages/faqs face render the same set) and builds the FAQPage
 * JSON-LD from them, so the schema can never drift from what the
 * page shows (spec 22 S5: the builder's FAQ type carries one pair
 * per post, the Custom type carries the payload — the data still
 * has exactly one source, this plugin's template).
 */
final class FaqSchema {

	/**
	 * Multilingual regex markers identifying a genuine FAQ `<h2>` section heading.
	 */
	private const FAQ_HEADING_MARKERS = '/(?:\bfaq\b|frequently\s+asked|questions\s+we\s+are\s+asked|common\s+questions|常见问题|常见疑问|常问.*问题|preguntas\s+(?:frecuentes|que\s+nos\s+hacen|habituales)|perguntas\s+(?:frequentes|que\s+recebemos|comuns)|häufig\s+gestellte|häufige\s+fragen|questions\s+(?:fréquentes|courantes|qu[\x27’]on\s+nous\s+pose)|foire\s+aux\s+questions|الأسئلة\s+الشائعة|أسئلة\s+نُسأل|أسئلة\s+متكررة|pertanyaan\s+yang\s+sering|câu\s+hỏi\s+(?:thường\s+gặp|chúng\s+tôi\s+thường))/iu';

	/**
	 * Checks whether a plain-text `<h2>` heading introduces an FAQ section.
	 *
	 * @param string $heading_text Plain heading text (without HTML tags or Markdown hashes).
	 */
	public static function is_faq_heading( string $heading_text ): bool {
		return 1 === preg_match( self::FAQ_HEADING_MARKERS, trim( $heading_text ) );
	}

	/**
	 * The Q&A pairs of the single-source FAQ component.
	 *
	 * @param string $html The faqs face's markup (Templates::read of faqs.html).
	 * @return array<int, array{question: string, answer: string}> The pairs, in template order.
	 */
	public static function pairs( string $html ): array {
		$pairs = array();
		if ( preg_match_all( '/x-on:click="toggle\(\'(faq_[0-9a-z_-]+)\'\)"/', $html, $buttons, PREG_SET_ORDER ) < 1 ) {
			return $pairs;
		}
		foreach ( $buttons as $button ) {
			$id = $button[1];
			// The button block carrying this toggle; its first span is the
			// question (the second is the plus/minus icon).
			if ( 1 !== preg_match( '/toggle\(\'' . preg_quote( $id, '/' ) . '\'\)[^>]*>(.*?)<\/button>/s', $html, $block ) ) {
				continue;
			}
			if ( 1 !== preg_match( '/<span[^>]*>(.*?)<\/span>/s', $block[1], $question ) ) {
				continue;
			}
			// The answer div's id ends with the same toggle id; the replica's
			// answers hold paragraphs only (verified: no nested div), so the
			// first closing div is the answer's own.
			if ( 1 !== preg_match( '/id="faq-download-answer-[^"]*-' . preg_quote( $id, '/' ) . '"[^>]*>(.*?)<\/div>/s', $html, $answer ) ) {
				continue;
			}
			$pairs[] = array(
				'question' => self::text( $question[1] ),
				'answer'   => self::text( $answer[1] ),
			);
		}
		return $pairs;
	}

	/**
	 * The FAQPage JSON-LD: the complete script element, ready for the
	 * builder's Custom field (which passes a payload carrying its own
	 * script tags through untouched).
	 *
	 * @param string $html      The faqs face's markup.
	 * @param string $faqs_url  The /pages/faqs/ permalink, the @id's base.
	 * @return string The <script type="application/ld+json"> element, '' without pairs.
	 */
	public static function json_ld( string $html, string $faqs_url ): string {
		$pairs = self::pairs( $html );
		return self::encode_pairs( $pairs, $faqs_url );
	}

	/**
	 * Extracts Q&A pairs from a published blog post's compiled HTML body when — and only
	 * when — the article natively includes an FAQ `<h2>` section followed by `<h3>` questions.
	 *
	 * Articles without an FAQ section return `array()` so zero `FAQPage` JSON-LD is emitted.
	 *
	 * @param string $html Compiled `post_content` HTML.
	 * @return array<int, array{question: string, answer: string}>
	 */
	public static function post_pairs( string $html ): array {
		if ( '' === trim( $html ) ) {
			return array();
		}

		$faq_heading_pattern = '/<h2\b[^>]*>(.*?)<\/h2>/isu';
		if ( preg_match_all( $faq_heading_pattern, $html, $headings, PREG_OFFSET_CAPTURE ) < 1 ) {
			return array();
		}

		$section_html = '';
		$total_h2     = count( $headings[0] );
		for ( $idx = 0; $idx < $total_h2; $idx++ ) {
			$heading_inner = self::text( (string) $headings[1][ $idx ][0] );
			$full_h2       = (string) $headings[0][ $idx ][0];
			if ( ! self::is_faq_heading( $heading_inner ) && 1 !== preg_match( '/\bid="[^"]*faq[^"]*"/i', $full_h2 ) ) {
				continue;
			}
			$start = (int) $headings[0][ $idx ][1] + strlen( $full_h2 );
			$end   = ( $idx + 1 ) < $total_h2 ? (int) $headings[0][ $idx + 1 ][1] : strlen( $html );
			$slice = substr( $html, $start, $end - $start );
			// Stop before `<section class="md-blog-references"` or `<hr>` if present inside the slice.
			$ref_pos = stripos( $slice, '<section' );
			if ( false !== $ref_pos ) {
				$slice = substr( $slice, 0, $ref_pos );
			}
			$hr_pos = stripos( $slice, '<hr' );
			if ( false !== $hr_pos ) {
				$slice = substr( $slice, 0, $hr_pos );
			}
			$section_html = $slice;
			break;
		}

		if ( '' === trim( $section_html ) ) {
			return array();
		}

		// Primary format: conditional `<details class="md-blog-faq-item">` Accordion cards.
		if ( preg_match_all( '/<details\b[^>]*class="[^"]*md-blog-faq-item[^"]*"[^>]*>(.*?)<\/details>/isu', $section_html, $detail_matches, PREG_SET_ORDER ) >= 1 ) {
			$pairs = array();
			foreach ( $detail_matches as $detail_match ) {
				$inner = (string) $detail_match[1];
				if ( 1 !== preg_match( '/<summary\b[^>]*>(.*?)<\/summary>(.*)$/isu', $inner, $qa_parts ) ) {
					continue;
				}
				$q_clean = (string) preg_replace( '/<sup\b[^>]*>.*?<\/sup>/isu', '', (string) $qa_parts[1] );
				$a_clean = (string) preg_replace( '/<sup\b[^>]*>.*?<\/sup>/isu', '', (string) $qa_parts[2] );
				$q_text  = self::text( $q_clean );
				$a_text  = self::text( $a_clean );
				if ( '' !== $q_text && '' !== $a_text ) {
					$pairs[] = array(
						'question' => $q_text,
						'answer'   => $a_text,
					);
				}
			}
			return $pairs;
		}

		if ( preg_match_all( '/<h3\b[^>]*>(.*?)<\/h3>/isu', $section_html, $q_matches, PREG_OFFSET_CAPTURE ) < 1 ) {
			return array();
		}

		$pairs   = array();
		$q_total = count( $q_matches[0] );
		for ( $q_idx = 0; $q_idx < $q_total; $q_idx++ ) {
			$full_h3 = (string) $q_matches[0][ $q_idx ][0];
			$q_text  = self::text( (string) $q_matches[1][ $q_idx ][0] );
			$a_start = (int) $q_matches[0][ $q_idx ][1] + strlen( $full_h3 );
			$a_end   = ( $q_idx + 1 ) < $q_total ? (int) $q_matches[0][ $q_idx + 1 ][1] : strlen( $section_html );
			$a_raw   = substr( $section_html, $a_start, $a_end - $a_start );
			// Strip superscript endnote markers `[1]` from plain-text FAQ schema answers.
			$a_clean = (string) preg_replace( '/<sup\b[^>]*>.*?<\/sup>/isu', '', $a_raw );
			$a_text  = self::text( $a_clean );
			if ( '' !== $q_text && '' !== $a_text ) {
				$pairs[] = array(
					'question' => $q_text,
					'answer'   => $a_text,
				);
			}
		}

		return $pairs;
	}

	/**
	 * Builds conditional `FAQPage` JSON-LD `<script>` for a blog post when — and only when —
	 * `post_pairs()` extracts at least one genuine Q&A pair from the post body.
	 *
	 * @param string $html     Compiled `post_content` HTML.
	 * @param string $post_url Canonical post permalink.
	 * @return string Complete `<script type="application/ld+json">` tag, or `''` when absent.
	 */
	public static function post_json_ld( string $html, string $post_url ): string {
		return self::encode_pairs( self::post_pairs( $html ), $post_url );
	}

	/**
	 * Encodes extracted Q&A pairs into a `FAQPage` JSON-LD script element.
	 *
	 * @param array<int, array{question: string, answer: string}> $pairs    Extracted Q&A pairs.
	 * @param string                                              $page_url Canonical page URL.
	 */
	private static function encode_pairs( array $pairs, string $page_url ): string {
		if ( array() === $pairs || '' === trim( $page_url ) ) {
			return '';
		}
		$entities = array();
		foreach ( $pairs as $pair ) {
			$entities[] = array(
				'@type'          => 'Question',
				'name'           => $pair['question'],
				'acceptedAnswer' => array(
					'@type' => 'Answer',
					'text'  => $pair['answer'],
				),
			);
		}
		$base    = \function_exists( 'untrailingslashit' ) ? \untrailingslashit( $page_url ) : rtrim( $page_url, '/' );
		$json    = array(
			'@context'   => 'https://schema.org',
			'@type'      => 'FAQPage',
			'@id'        => $base . '/#faqpage',
			'mainEntity' => $entities,
		);
		$encoded = \function_exists( 'wp_json_encode' )
			? (string) \wp_json_encode( $json, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE )
			: (string) json_encode( $json, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Pure PHP unit-test fallback.
		return '<script type="application/ld+json">' . $encoded . '</script>';
	}

	/**
	 * A Q&A fragment's plain text: tags stripped, entities decoded,
	 * whitespace collapsed (block joins become single spaces).
	 *
	 * @param string $fragment The markup fragment.
	 * @return string The text.
	 */
	private static function text( string $fragment ): string {
		// A space before every tag, so a block join ("<\/p><p>") does not
		// collapse two sentences into one word after the strip.
		$spaced   = str_replace( '<', ' <', $fragment );
		$stripped = wp_strip_all_tags( $spaced );
		$decoded  = html_entity_decode( $stripped, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5 );
		return trim( (string) preg_replace( '/\s+/u', ' ', $decoded ) );
	}
}
