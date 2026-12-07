<?php
/**
 * Deterministic Markdown-to-HTML compiler for approved B2B engineering blog manuscripts.
 *
 * @package MetalDivider\Site\Seo
 */

declare( strict_types = 1 );

namespace MetalDivider\Site\Seo;

use MetalDivider\Site\I18n\Languages;

/**
 * Compiles approved GFM + endnote Markdown manuscripts into theme-safe semantic HTML
 * for `#md-blog-single` (`wpautop`-immune, zero raw HTML escaping from Yansir SafeMode):
 * - Strips the leading `# H1` (rendered once by `#md-blog-single-hero`).
 * - Wraps every `<table>` in `<div class="md-table-scroll">` so wide specification
 *   matrices scroll cleanly on narrow viewports without `table-layout: fixed` word-splitting.
 * - Converts `$$...$$` display math blocks into zero-JS `<div class="md-formula-block">`.
 * - Compiles sequential `[^1]..[^n]` citations into unique `<sup id="fnref-n">` anchors and
 *   a localized `<section class="md-blog-references" aria-label="...">` `<ol>` with `↩` backlinks.
 */
final class BlogMarkdownCompiler {

	/**
	 * Localized heading labels for the bottom `References` section across all 9 languages.
	 *
	 * @var array<string, string>
	 */
	private const REFERENCES_HEADINGS = array(
		'en'    => 'References',
		'zh'    => '参考标准与文献',
		'es'    => 'Referencias y normas técnicas',
		'pt-br' => 'Referências e normas técnicas',
		'de'    => 'Normen und Quellen',
		'fr'    => 'Références et normes',
		'ar'    => 'المراجع والمعايير المعتمدة',
		'id'    => 'Referensi dan Standar Teknis',
		'vi'    => 'Tài liệu tham khảo và tiêu chuẩn',
	);

	/**
	 * Extracts the leading `# H1` title from a Markdown manuscript, if present.
	 *
	 * @param string $markdown Raw Markdown text.
	 */
	public static function extract_h1( string $markdown ): string {
		$normalized = str_replace( array( "\r\n", "\r" ), "\n", $markdown );
		foreach ( explode( "\n", $normalized ) as $line ) {
			$trimmed = trim( $line );
			if ( '' === $trimmed ) {
				continue;
			}
			if ( 1 === preg_match( '/^#\s+(.+)$/u', $trimmed, $m ) ) {
				return trim( $m[1] );
			}
			break;
		}
		return '';
	}

	/**
	 * Strips the leading `# H1` line from a Markdown manuscript so `AgentMarkdown`
	 * and `post_content` never duplicate the article title.
	 *
	 * @param string $markdown Raw Markdown text.
	 */
	public static function strip_leading_h1( string $markdown ): string {
		$normalized = str_replace( array( "\r\n", "\r" ), "\n", $markdown );
		$lines      = explode( "\n", $normalized );
		$out        = array();
		$stripped   = false;

		foreach ( $lines as $line ) {
			if ( ! $stripped && '' === trim( $line ) ) {
				continue;
			}
			if ( ! $stripped && 1 === preg_match( '/^#\s+.+$/u', trim( $line ) ) ) {
				$stripped = true;
				continue;
			}
			$stripped = true;
			$out[]    = $line;
		}

		return ltrim( implode( "\n", $out ), "\n" );
	}

	/**
	 * Strips a standalone leading hero cover image (`![...](...)`) immediately after `# H1`
	 * so `#md-blog-single-hero .reader-cover` and `post_content` never render the cover twice.
	 *
	 * @param string $body_md Markdown body after `strip_leading_h1()`.
	 */
	private static function strip_leading_cover_image( string $body_md ): string {
		$lines = explode( "\n", $body_md );
		foreach ( $lines as $idx => $line ) {
			$trimmed = trim( $line );
			if ( '' === $trimmed ) {
				continue;
			}
			if ( 1 === preg_match( '/^!\[[^\]]*\]\([^)]+\)$/u', $trimmed ) ) {
				unset( $lines[ $idx ] );
				return ltrim( implode( "\n", $lines ), "\n" );
			}
			break;
		}
		return $body_md;
	}

	/**
	 * Compiles a Markdown manuscript into theme-safe HTML for `wp_posts.post_content`.
	 *
	 * @param string                                        $markdown         Approved Markdown manuscript.
	 * @param string                                        $lang             Canonical language code (`en`, `zh`, ...).
	 * @param array<string, array{width: int, height: int}> $image_dimensions Optional map of filename -> `{width, height}`.
	 * @return string Compact semantic HTML immune to `wpautop()` blank-paragraph injection.
	 */
	public static function compile( string $markdown, string $lang = 'en', array $image_dimensions = array() ): string {
		$canonical_lang = Languages::from_wpml( $lang );
		$body_md        = self::strip_leading_cover_image( self::strip_leading_h1( $markdown ) );
		$lines          = explode( "\n", $body_md );

		// 1. Extract `[^n]: ...` endnote definitions and remove any immediately preceding `---` divider.
		$endnotes   = array();
		$body_lines = array();
		foreach ( $lines as $line ) {
			if ( 1 === preg_match( '/^\[\^(\d+)\]:\s*(.+)$/u', trim( $line ), $m ) ) {
				$endnotes[ (int) $m[1] ] = trim( $m[2] );
				continue;
			}
			$body_lines[] = $line;
		}

		while ( array() !== $body_lines && '' === trim( (string) end( $body_lines ) ) ) {
			array_pop( $body_lines );
		}
		if ( array() !== $endnotes && array() !== $body_lines && 1 === preg_match( '/^-{3,}$/', trim( (string) end( $body_lines ) ) ) ) {
			array_pop( $body_lines );
			while ( array() !== $body_lines && '' === trim( (string) end( $body_lines ) ) ) {
				array_pop( $body_lines );
			}
		}

		$citation_counts = array();
		$heading_counts  = array();
		$sec_index       = 0;
		$blocks          = self::compile_blocks(
			$body_lines,
			$citation_counts,
			$heading_counts,
			$sec_index,
			$image_dimensions,
			true
		);

		// Append bidirectional References section when endnotes exist.
		if ( array() !== $endnotes ) {
			ksort( $endnotes );
			$ref_heading = self::REFERENCES_HEADINGS[ $canonical_lang ] ?? self::REFERENCES_HEADINGS['en'];
			$ref_items   = array();
			foreach ( $endnotes as $num => $note_raw ) {
				$note_html   = self::compile_endnote_text( $note_raw );
				$backref     = '<a class="md-fn-backref" href="#fnref-' . $num . '" aria-label="Back to reference ' . $num . '">↩</a>';
				$ref_items[] = '<li id="fn-' . $num . '">' . $note_html . ' ' . $backref . '</li>';
			}
			$blocks[] = '<section class="md-blog-references" aria-label="' . self::esc_attr( $ref_heading ) . '">'
				. '<h2 id="references">' . self::esc_html( $ref_heading ) . '</h2>'
				. '<ol>' . implode( '', $ref_items ) . '</ol>'
				. '</section>';
		}

		return implode( "\n", $blocks );
	}

	/**
	 * Compiles a slice of Markdown body lines into HTML blocks.
	 *
	 * @param array<int, string>                            $body_lines          Normalized Markdown lines.
	 * @param array<int, int>                               $citation_counts     Mutable endnote citation counter.
	 * @param array<string, int>                            $heading_counts      Mutable heading ID slug counter.
	 * @param int                                           $sec_index           Mutable 1-based heading sequence.
	 * @param array<string, array{width: int, height: int}> $image_dimensions    Image filename -> dimensions map.
	 * @param bool                                          $allow_faq_accordion Whether `## FAQ` sections compile `###` items into `<details>` accordions.
	 * @return array<int, string>
	 */
	private static function compile_blocks(
		array $body_lines,
		array &$citation_counts,
		array &$heading_counts,
		int &$sec_index,
		array $image_dimensions,
		bool $allow_faq_accordion = true
	): array {
		$blocks = array();
		$total  = count( $body_lines );
		$i      = 0;

		while ( $i < $total ) {
			$raw_line = $body_lines[ $i ];
			$trimmed  = trim( $raw_line );

			if ( '' === $trimmed ) {
				++$i;
				continue;
			}

			// Fenced code block.
			if ( 1 === preg_match( '/^```([a-zA-Z0-9_-]*)\s*$/', $trimmed, $fence ) ) {
				$code_lang  = strtolower( $fence[1] );
				$code_lines = array();
				++$i;
				while ( $i < $total && 1 !== preg_match( '/^```\s*$/', trim( $body_lines[ $i ] ) ) ) {
					$code_lines[] = $body_lines[ $i ];
					++$i;
				}
				if ( $i < $total ) {
					++$i;
				}
				$class_attr = '' !== $code_lang ? ' class="language-' . self::esc_attr( $code_lang ) . '"' : '';
				$blocks[]   = '<pre><code' . $class_attr . '>' . self::esc_html( implode( "\n", $code_lines ) ) . '</code></pre>';
				continue;
			}

			// Display math block $$...$$ (single-line or multi-line).
			if ( str_starts_with( $trimmed, '$$' ) ) {
				if ( strlen( $trimmed ) > 4 && str_ends_with( $trimmed, '$$' ) ) {
					$tex = substr( $trimmed, 2, -2 );
					++$i;
				} else {
					$math_lines = array( substr( $trimmed, 2 ) );
					++$i;
					while ( $i < $total ) {
						$cur = trim( $body_lines[ $i ] );
						if ( str_ends_with( $cur, '$$' ) ) {
							$math_lines[] = substr( $cur, 0, -2 );
							++$i;
							break;
						}
						$math_lines[] = $body_lines[ $i ];
						++$i;
					}
					$tex = implode( ' ', $math_lines );
				}
				$blocks[] = '<div class="md-formula-block" role="math"><code>' . self::esc_html( self::clean_tex_formula( $tex ) ) . '</code></div>';
				continue;
			}

			// Section headings (H2 to H4).
			if ( 1 === preg_match( '/^(#{2,4})\s+(.+)$/u', $trimmed, $hm ) ) {
				$level    = strlen( $hm[1] );
				$raw_text = trim( $hm[2] );
				++$sec_index;
				$id       = self::heading_id( $raw_text, $sec_index, $heading_counts );
				$tag      = 'h' . $level;
				$blocks[] = '<' . $tag . ' id="' . self::esc_attr( $id ) . '">' . self::compile_inline( $raw_text, $citation_counts ) . '</' . $tag . '>';
				++$i;

				if ( $allow_faq_accordion && 2 === $level && FaqSchema::is_faq_heading( self::plain_heading_text( $raw_text ) ) ) {
					$section_end = $i;
					while ( $section_end < $total ) {
						$peek = trim( $body_lines[ $section_end ] );
						if ( 1 === preg_match( '/^#{1,2}\s+/u', $peek ) || 1 === preg_match( '/^-{3,}$/', $peek ) ) {
							break;
						}
						++$section_end;
					}
					$faq_blocks = self::compile_faq_section(
						array_slice( $body_lines, $i, $section_end - $i ),
						$citation_counts,
						$heading_counts,
						$sec_index,
						$image_dimensions
					);
					foreach ( $faq_blocks as $fb ) {
						$blocks[] = $fb;
					}
					$i = $section_end;
				}
				continue;
			}

			// Horizontal divider rule.
			if ( 1 === preg_match( '/^-{3,}$/', $trimmed ) ) {
				$blocks[] = '<hr>';
				++$i;
				continue;
			}

			// Standalone Markdown image block.
			if ( 1 === preg_match( '/^!\[([^\]]*)\]\(([^)\s]+)(?:\s+"([^"]*)")?\)$/u', $trimmed, $im ) ) {
				$blocks[] = self::compile_image_figure( $im[1], $im[2], $im[3] ?? '', $image_dimensions );
				++$i;
				continue;
			}

			// GFM table with header row and delimiter row.
			if (
				str_contains( $trimmed, '|' )
				&& ( $i + 1 ) < $total
				&& self::is_table_delimiter_row( trim( $body_lines[ $i + 1 ] ) )
			) {
				$header_cells = self::split_table_row( $trimmed );
				$alignments   = self::parse_table_alignments( trim( $body_lines[ $i + 1 ] ) );
				$i           += 2;
				$rows_html    = array();

				$ths = array();
				foreach ( $header_cells as $c_idx => $cell ) {
					$align_attr = self::align_style_attr( $alignments[ $c_idx ] ?? '' );
					$ths[]      = '<th scope="col"' . $align_attr . '>' . self::compile_inline( $cell, $citation_counts ) . '</th>';
				}
				$thead = '<thead><tr>' . implode( '', $ths ) . '</tr></thead>';

				while ( $i < $total ) {
					$row_trim = trim( $body_lines[ $i ] );
					if ( '' === $row_trim || ! str_contains( $row_trim, '|' ) ) {
						break;
					}
					$cells = self::split_table_row( $row_trim );
					$tds   = array();
					foreach ( $header_cells as $c_idx => $_unused ) {
						$cell_val   = $cells[ $c_idx ] ?? '';
						$align_attr = self::align_style_attr( $alignments[ $c_idx ] ?? '' );
						$tds[]      = '<td' . $align_attr . '>' . self::compile_inline( $cell_val, $citation_counts ) . '</td>';
					}
					$rows_html[] = '<tr>' . implode( '', $tds ) . '</tr>';
					++$i;
				}

				$tbody    = '<tbody>' . implode( '', $rows_html ) . '</tbody>';
				$blocks[] = '<div class="md-table-scroll"><table>' . $thead . $tbody . '</table></div>';
				continue;
			}

			// Blockquote > ...
			if ( 1 === preg_match( '/^>\s?(.*)$/u', $trimmed ) ) {
				$quote_lines = array();
				while ( $i < $total && 1 === preg_match( '/^>\s?(.*)$/u', trim( $body_lines[ $i ] ), $qm ) ) {
					if ( '' !== trim( $qm[1] ) ) {
						$quote_lines[] = trim( $qm[1] );
					}
					++$i;
				}
				if ( array() !== $quote_lines ) {
					$blocks[] = '<blockquote><p>' . self::compile_inline( implode( ' ', $quote_lines ), $citation_counts ) . '</p></blockquote>';
				}
				continue;
			}

			// Unordered list - ... or * ...
			if ( 1 === preg_match( '/^[-*]\s+(.+)$/u', $trimmed ) ) {
				$items = array();
				while ( $i < $total ) {
					$li_trim = trim( $body_lines[ $i ] );
					if ( 1 === preg_match( '/^[-*]\s+(.+)$/u', $li_trim, $lm ) ) {
						$items[] = '<li>' . self::compile_inline( trim( $lm[1] ), $citation_counts ) . '</li>';
						++$i;
						continue;
					}
					break;
				}
				$blocks[] = '<ul>' . implode( '', $items ) . '</ul>';
				continue;
			}

			// Ordered list 1. ...
			if ( 1 === preg_match( '/^\d+\.\s+(.+)$/u', $trimmed ) ) {
				$items = array();
				while ( $i < $total ) {
					$li_trim = trim( $body_lines[ $i ] );
					if ( 1 === preg_match( '/^\d+\.\s+(.+)$/u', $li_trim, $lm ) ) {
						$items[] = '<li>' . self::compile_inline( trim( $lm[1] ), $citation_counts ) . '</li>';
						++$i;
						continue;
					}
					break;
				}
				$blocks[] = '<ol>' . implode( '', $items ) . '</ol>';
				continue;
			}

			// Regular paragraph (merge consecutive plain lines until blank line or block starter).
			$para_lines = array( $trimmed );
			++$i;
			while ( $i < $total ) {
				$next = trim( $body_lines[ $i ] );
				if (
					'' === $next
					|| str_starts_with( $next, '```' )
					|| str_starts_with( $next, '$$' )
					|| 1 === preg_match( '/^(?:#{1,6}\s|-{3,}$|!\[|>\s?|[-*]\s+|\d+\.\s+)/u', $next )
					|| ( str_contains( $next, '|' ) && ( $i + 1 ) < $total && self::is_table_delimiter_row( trim( $body_lines[ $i + 1 ] ) ) )
				) {
					break;
				}
				$para_lines[] = $next;
				++$i;
			}

			$blocks[] = '<p>' . self::compile_inline( implode( ' ', $para_lines ), $citation_counts ) . '</p>';
		}

		return $blocks;
	}

	/**
	 * Compiles an FAQ `<h2>` body slice into an optional intro plus a `wpautop`-immune
	 * `<div class="md-blog-faq-list">` of `<details class="md-blog-faq-item">` Accordion cards.
	 *
	 * @param array<int, string>                            $section_lines    Lines inside the FAQ `<h2>` section.
	 * @param array<int, int>                               $citation_counts  Mutable endnote citation counter.
	 * @param array<string, int>                            $heading_counts   Mutable heading ID slug counter.
	 * @param int                                           $sec_index        Mutable 1-based heading sequence.
	 * @param array<string, array{width: int, height: int}> $image_dimensions Image filename -> dimensions map.
	 * @return array<int, string>
	 */
	private static function compile_faq_section(
		array $section_lines,
		array &$citation_counts,
		array &$heading_counts,
		int &$sec_index,
		array $image_dimensions
	): array {
		$q_indices = array();
		foreach ( $section_lines as $idx => $line ) {
			if ( 1 === preg_match( '/^###\s+.+$/u', trim( $line ) ) ) {
				$q_indices[] = $idx;
			}
		}

		if ( array() === $q_indices ) {
			return self::compile_blocks(
				$section_lines,
				$citation_counts,
				$heading_counts,
				$sec_index,
				$image_dimensions,
				false
			);
		}

		$out = array();
		if ( $q_indices[0] > 0 ) {
			$intro_blocks = self::compile_blocks(
				array_slice( $section_lines, 0, $q_indices[0] ),
				$citation_counts,
				$heading_counts,
				$sec_index,
				$image_dimensions,
				false
			);
			foreach ( $intro_blocks as $ib ) {
				$out[] = $ib;
			}
		}

		$items   = array();
		$q_total = count( $q_indices );
		for ( $q_pos = 0; $q_pos < $q_total; $q_pos++ ) {
			$start_line = $q_indices[ $q_pos ];
			$end_line   = ( $q_pos + 1 ) < $q_total ? $q_indices[ $q_pos + 1 ] : count( $section_lines );
			$q_raw      = (string) preg_replace( '/^###\s+/u', '', trim( $section_lines[ $start_line ] ) );
			$a_lines    = array_slice( $section_lines, $start_line + 1, $end_line - $start_line - 1 );
			$q_html     = self::compile_inline( trim( $q_raw ), $citation_counts );
			$a_blocks   = self::compile_blocks(
				$a_lines,
				$citation_counts,
				$heading_counts,
				$sec_index,
				$image_dimensions,
				false
			);
			if ( array() === $a_blocks ) {
				continue;
			}
			$open_attr = 0 === count( $items ) ? ' open' : '';
			$items[]   = '<details class="md-blog-faq-item"' . $open_attr . '>'
				. '<summary class="md-blog-faq-q"><span class="md-blog-faq-q-text">' . $q_html . '</span><span class="md-blog-faq-icon" aria-hidden="true"></span></summary>'
				. '<div class="md-blog-faq-a">' . implode( '', $a_blocks ) . '</div>'
				. '</details>';
		}

		if ( array() !== $items ) {
			$out[] = '<div class="md-blog-faq-list">' . implode( '', $items ) . '</div>';
		}

		return $out;
	}

	/**
	 * Strips inline Markdown markers (`**`, `*`, `` ` ``, `[label](url)`, `[^n]`) from a heading string.
	 *
	 * @param string $raw_heading Raw Markdown heading text.
	 */
	private static function plain_heading_text( string $raw_heading ): string {
		$plain = (string) preg_replace( '/\[\^\d+\]/', '', $raw_heading );
		$plain = (string) preg_replace( '/\[([^\]]+)\]\([^)]+\)/u', '$1', $plain );
		$plain = (string) preg_replace( '/[*_`]/', '', $plain );
		return trim( $plain );
	}

	/**
	 * Compiles inline Markdown syntax (code spans, links, bold, italic, and `[^n]` superscripts).
	 *
	 * @param string          $text            Raw inline Markdown text.
	 * @param array<int, int> $citation_counts Mutable per-endnote occurrence counter for unique `fnref` IDs.
	 */
	private static function compile_inline( string $text, array &$citation_counts ): string {
		$placeholders = array();
		$seq          = 0;

		// 1. Protect inline code spans `...`.
		$working = (string) preg_replace_callback(
			'/`([^`]+)`/u',
			static function ( array $m ) use ( &$placeholders, &$seq ): string {
				$key                  = "\x1A" . ( ++$seq ) . "\x1A";
				$placeholders[ $key ] = '<code>' . self::esc_html( $m[1] ) . '</code>';
				return $key;
			},
			$text
		);

		// 2. Protect inline Markdown links `[label](url "title")` or `[label](url)`.
		$working = (string) preg_replace_callback(
			'/\[([^\]]+)\]\(([^)\s]+)(?:\s+"([^"]*)")?\)/u',
			static function ( array $m ) use ( &$placeholders, &$seq, &$citation_counts ): string {
				$key        = "\x1A" . ( ++$seq ) . "\x1A";
				$href       = self::normalize_href( $m[2] );
				$title_attr = isset( $m[3] ) && '' !== trim( $m[3] ) ? ' title="' . self::esc_attr( trim( $m[3] ) ) . '"' : '';
				$ext_attr   = self::is_external_url( $href ) ? ' target="_blank" rel="noopener noreferrer"' : '';
				$label_html = self::compile_inline_emphasis( self::esc_html( $m[1] ) );
				unset( $citation_counts );
				$placeholders[ $key ] = '<a href="' . self::esc_attr( $href ) . '"' . $title_attr . $ext_attr . '>' . $label_html . '</a>';
				return $key;
			},
			$working
		);

		// 3. Protect superscript endnote citations `[^n]`.
		$working = (string) preg_replace_callback(
			'/\[\^(\d+)\]/',
			static function ( array $m ) use ( &$placeholders, &$seq, &$citation_counts ): string {
				$num                     = (int) $m[1];
				$count                   = ( $citation_counts[ $num ] ?? 0 ) + 1;
				$citation_counts[ $num ] = $count;
				$ref_id                  = 1 === $count ? 'fnref-' . $num : 'fnref-' . $num . '-' . $count;
				$key                     = "\x1A" . ( ++$seq ) . "\x1A";
				$placeholders[ $key ]    = '<sup id="' . $ref_id . '"><a href="#fn-' . $num . '">[' . $num . ']</a></sup>';
				return $key;
			},
			$working
		);

		// 4. Escape remaining plain text and apply **bold** / *italic*.
		$escaped = self::compile_inline_emphasis( self::esc_html( $working ) );

		return '' !== $escaped && array() !== $placeholders ? strtr( $escaped, $placeholders ) : $escaped;
	}

	/**
	 * Applies `**bold**` and `*italic*` to already HTML-escaped text.
	 *
	 * @param string $escaped HTML-escaped string.
	 */
	private static function compile_inline_emphasis( string $escaped ): string {
		$out = (string) preg_replace( '/\*\*(.+?)\*\*/u', '<strong>$1</strong>', $escaped );
		$out = (string) preg_replace( '/(?<!\*)\*(?!\*)(.+?)(?<!\*)\*(?!\*)/u', '<em>$1</em>', $out );
		return $out;
	}

	/**
	 * Compiles an endnote definition line, turning bare `https://...` URLs into external anchors.
	 *
	 * @param string $raw Raw endnote definition after `[^n]:`.
	 */
	private static function compile_endnote_text( string $raw ): string {
		$placeholders = array();
		$seq          = 0;

		$working = (string) preg_replace_callback(
			'#https?://[^\s<>()]+#iu',
			static function ( array $m ) use ( &$placeholders, &$seq ): string {
				$url   = $m[0];
				$trail = '';
				while ( '' !== $url && 1 === preg_match( '/[.,;:!?]$/', $url ) ) {
					$trail = substr( $url, -1 ) . $trail;
					$url   = substr( $url, 0, -1 );
				}
				$key                  = "\x1A" . ( ++$seq ) . "\x1A";
				$placeholders[ $key ] = '<a href="' . self::esc_attr( $url ) . '" target="_blank" rel="noopener noreferrer">' . self::esc_html( $url ) . '</a>';
				return $key . $trail;
			},
			$raw
		);

		$escaped = self::compile_inline_emphasis( self::esc_html( $working ) );
		return array() !== $placeholders ? strtr( $escaped, $placeholders ) : $escaped;
	}

	/**
	 * Compiles a standalone Markdown image into a `<figure>` with explicit dimensions when known.
	 *
	 * @param string                                        $alt              Image alt text.
	 * @param string                                        $url              Image URL.
	 * @param string                                        $title            Optional title/caption.
	 * @param array<string, array{width: int, height: int}> $image_dimensions Filename dimension map.
	 */
	private static function compile_image_figure( string $alt, string $url, string $title, array $image_dimensions ): string {
		$src       = self::normalize_href( $url );
		$basename  = basename( (string) preg_replace( '/[?#].*$/', '', $src ) );
		$dims      = $image_dimensions[ $basename ] ?? null;
		$wh_attr   = '';
		$fig_class = 'md-blog-figure';
		if ( is_array( $dims ) && $dims['width'] > 0 && $dims['height'] > 0 ) {
			$wh_attr = ' width="' . (int) $dims['width'] . '" height="' . (int) $dims['height'] . '"';
			if ( $dims['height'] > $dims['width'] ) {
				$fig_class .= ' md-blog-figure--portrait';
			}
		}
		$img = '<img src="' . self::esc_attr( $src ) . '" alt="' . self::esc_attr( $alt ) . '"' . $wh_attr . ' loading="lazy" decoding="async">';
		$cap = '' !== trim( $title ) ? '<figcaption>' . self::esc_html( trim( $title ) ) . '</figcaption>' : '';
		return '<figure class="' . $fig_class . '">' . $img . $cap . '</figure>';
	}

	/**
	 * Converts basic LaTeX display math tokens (`\text{...}`, `\%`, `\times`, `\cdot`) into clean Unicode.
	 *
	 * @param string $tex Raw LaTeX expression inside `$$...$$`.
	 */
	private static function clean_tex_formula( string $tex ): string {
		$clean = trim( $tex );
		$clean = (string) preg_replace( '/\\\\text\{([^}]*)\}/u', '$1', $clean );
		$clean = str_replace(
			array( '\\%', '\\times', '\\cdot', '\\geq', '\\leq', '\\pm', '\\,', '\\;' ),
			array( '%', '×', '·', '≥', '≤', '±', ' ', ' ' ),
			$clean
		);
		return trim( (string) preg_replace( '/\s+/u', ' ', $clean ) );
	}

	/**
	 * Generates a deterministic, unique heading anchor ID (`sec-...`) safe across Latin, CJK, and Arabic scripts.
	 *
	 * @param string             $heading_text   Raw Markdown heading text.
	 * @param int                $sec_index      1-based heading counter.
	 * @param array<string, int> $heading_counts Mutable slug collision counter.
	 */
	private static function heading_id( string $heading_text, int $sec_index, array &$heading_counts ): string {
		$plain = (string) preg_replace( '/\[\^\d+\]/', '', $heading_text );
		$plain = (string) preg_replace( '/[*_`]/', '', $plain );
		$slug  = strtolower( trim( (string) preg_replace( '/[^a-zA-Z0-9]+/', '-', $plain ), '-' ) );
		if ( '' === $slug || strlen( $slug ) < 3 ) {
			$slug = 'section-' . $sec_index;
		} elseif ( 1 === preg_match( '/^\d/', $slug ) ) {
			$slug = 'sec-' . $slug;
		}

		$count                   = ( $heading_counts[ $slug ] ?? 0 ) + 1;
		$heading_counts[ $slug ] = $count;
		return 1 === $count ? $slug : $slug . '-' . $count;
	}

	/**
	 * Normalizes internal `https://metal-divider.com/...` URLs to root-relative `/...`
	 * so local dev, staging, and production all resolve to their own host and language route.
	 *
	 * @param string $href Raw URL.
	 */
	private static function normalize_href( string $href ): string {
		$trimmed = trim( $href );
		if ( 1 === preg_match( '#^https?://(?:www\.|staging\.)?metal-divider\.com(/.*)$#i', $trimmed, $m ) ) {
			return $m[1];
		}
		return $trimmed;
	}

	/**
	 * Checks whether a normalized href points to an external domain.
	 *
	 * @param string $href Normalized URL.
	 */
	private static function is_external_url( string $href ): bool {
		return 1 === preg_match( '#^https?://#i', $href );
	}

	/**
	 * Checks whether a Markdown line is a GFM table alignment delimiter row (`| :--- | --- |`).
	 *
	 * @param string $line Trimmed line.
	 */
	private static function is_table_delimiter_row( string $line ): bool {
		if ( ! str_contains( $line, '|' ) || ! str_contains( $line, '-' ) ) {
			return false;
		}
		$cells = self::split_table_row( $line );
		if ( array() === $cells ) {
			return false;
		}
		foreach ( $cells as $cell ) {
			if ( 1 !== preg_match( '/^:?-{3,}:?$/', trim( $cell ) ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Splits a GFM table row into unescaped cell strings.
	 *
	 * @param string $line Trimmed row string.
	 * @return list<string>
	 */
	private static function split_table_row( string $line ): array {
		$trimmed = trim( $line );
		if ( str_starts_with( $trimmed, '|' ) ) {
			$trimmed = substr( $trimmed, 1 );
		}
		if ( str_ends_with( $trimmed, '|' ) && ! str_ends_with( $trimmed, '\\|' ) ) {
			$trimmed = substr( $trimmed, 0, -1 );
		}
		$parts = preg_split( '/(?<!\\\\)\|/', $trimmed );
		if ( ! is_array( $parts ) ) {
			return array();
		}
		return array_map(
			static fn( string $cell ): string => str_replace( '\\|', '|', trim( $cell ) ),
			$parts
		);
	}

	/**
	 * Parses column alignments (`start`, `center`, `end`, or `''`) from a GFM delimiter row.
	 *
	 * @param string $line Trimmed delimiter row.
	 * @return list<string>
	 */
	private static function parse_table_alignments( string $line ): array {
		$out = array();
		foreach ( self::split_table_row( $line ) as $cell ) {
			$c    = trim( $cell );
			$left = str_starts_with( $c, ':' );
			$end  = str_ends_with( $c, ':' );
			if ( $left && $end ) {
				$out[] = 'center';
			} elseif ( $end ) {
				$out[] = 'end';
			} else {
				$out[] = '';
			}
		}
		return $out;
	}

	/**
	 * Returns an alignment attribute/class if centered or end-aligned (zero inline style by default).
	 *
	 * @param string $align Alignment token.
	 */
	private static function align_style_attr( string $align ): string {
		unset( $align );
		return '';
	}

	/**
	 * Escapes HTML text nodes without requiring WordPress runtime bootstrap in unit tests.
	 *
	 * @param string $value Raw text.
	 */
	private static function esc_html( string $value ): string {
		return htmlspecialchars( $value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8' );
	}

	/**
	 * Escapes HTML attribute values without requiring WordPress runtime bootstrap in unit tests.
	 *
	 * @param string $value Raw attribute string.
	 */
	private static function esc_attr( string $value ): string {
		return htmlspecialchars( $value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8' );
	}
}
