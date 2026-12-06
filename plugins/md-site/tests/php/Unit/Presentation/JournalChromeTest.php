<?php
/**
 * The journal renders inside the site's own chrome, on the site's own surface.
 *
 * @package MetalDivider\Site\Tests\Unit\Presentation
 */

declare( strict_types = 1 );

namespace MetalDivider\Site\Tests\Unit\Presentation;

use MetalDivider\Site\Presentation\Templates;
use MetalDivider\Site\Tests\TestCase;

/**
 * Journal discovery, technical downloads and the article reading workspace.
 *
 * @coversNothing
 */
final class JournalChromeTest extends TestCase {

	/**
	 * The discovery faces.
	 *
	 * @var array<int, string>
	 */
	private const DISCOVERY = array( 'blog-index', 'blog-category', 'blog-search' );

	/** The three discovery routes share a topic rail and searchable journal. */
	public function test_discovery_navigation_and_featured_stream(): void {
		foreach ( self::DISCOVERY as $face ) {
			$html = (string) file_get_contents( Templates::path( $face ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A repository template.
			foreach ( array( 'journal-shell', 'journal-sidebar', 'journal-home', 'journal-mark', 'journal-topics', 'journal-topbar', 'journal-stream', 'journal-grid', 'journal-pagination' ) as $part ) {
				$this->assertStringContainsString( $part, $html, $face );
			}
			$this->assertStringContainsString( 'value="[md_search_value]"', $html );
			$this->assertStringContainsString( '<p>Topics</p>[lc_get_cats title_li="0"', $html, 'LiveCanvas removes empty quoted attributes before WordPress renders the category list.' );
			$this->assertStringContainsString( 'show_option_none="0"', $html, 'An empty query has neither a category title nor a placeholder.' );
			$this->assertStringContainsString( 'href="/patterns/"', $html );
			$this->assertStringNotContainsString( 'linker', strtolower( $html ) );
		}
		$index = (string) file_get_contents( Templates::path( 'blog-index' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A repository template.
		$this->assertStringContainsString( 'class="journal-feature"', $index );
		$this->assertStringContainsString( 'class="journal-suggestions"', $index );
		$this->assertMatchesRegularExpression( '/<loop (?=[^>]*count="4")(?=[^>]*offset="1")/', $index );
	}

	/**
	 * The reader keeps its article header.
	 *
	 * `#md-blog-single-hero` is the article's own title-and-cover block, not
	 * site chrome — it is the `<header>` of the `<article>`, which is correct
	 * markup and is what the removal above must not take with it.
	 */
	public function test_the_reader_keeps_its_article_header(): void {
		$source = (string) file_get_contents( Templates::path( 'blog-single' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a repository file in a test.

		$this->assertStringContainsString( '<article id="md-blog-single"', $source, 'the article element is the reader face' );
		$this->assertStringContainsString( '<header id="md-blog-single-hero"', $source, 'the article keeps its own header' );
		$this->assertStringContainsString( '<h1 class="md-blog-single-hero-title">', $source, 'with the post title inside it' );
	}

	/** The index and the reader use the same page and card surfaces as the rest of the site. */
	public function test_the_journal_paints_the_site_surface(): void {
		foreach ( array( 'blog-index', 'blog' ) as $volume ) {
			$css = (string) file_get_contents( $this->volume_path( $volume . '.css' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A repository stylesheet.
			$this->assertStringContainsString( 'background: var(--md-bg-page)', $css );
			$this->assertStringContainsString( 'background: var(--md-bg-card)', $css );
		}
	}


	/** The reader exposes references, engineering contacts and native sharing. */
	public function test_article_reading_workspace(): void {
		$html = (string) file_get_contents( Templates::path( 'blog-single' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A repository template.
		foreach ( array( 'reader-topbar', 'reader-search', '<details class="reader-toc" open', 'md-blog-single-map-nav', 'md-blog-single-main-card', 'reader-author', 'reader-meta', 'reader-actions', 'reader-adjacent', 'md-blog-single-related-card', '[lc_the_sharing', '[lc_get_partial slug="md-inquiry-cta"]', 'mailto:info@metal-divider.com', 'https://wa.me/8613068660419', 'https://www.facebook.com/stainlesssteeleverywhere' ) as $part ) {
			$this->assertStringContainsString( $part, $html );
		}
		$this->assertStringNotContainsString( '<script', $html );
	}

	/** A fragment jump and ordinary scrolling agree about the current article section. */
	public function test_article_map_tracks_the_visible_section_below_the_sticky_header(): void {
		$script = dirname( __DIR__, 4 ) . '/tests/js/journal-toc.cjs';
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_open -- Exercise the shipped article map with viewport geometry.
		$process = proc_open( array( 'node', $script ), array( 2 => array( 'pipe', 'w' ) ), $pipes );
		$this->assertIsResource( $process );
		$stderr = stream_get_contents( $pipes[2] );
		fclose( $pipes[2] );
		$this->assertSame( 0, proc_close( $process ), (string) $stderr );
	}

	/** The category title must resolve from the current term even when its article loop is empty. */
	public function test_empty_category_uses_the_queried_archive_heading(): void {
		$html = (string) file_get_contents( Templates::path( 'blog-category' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A repository template.
		$this->assertSame( 1, substr_count( $html, '<h1>' ) );
		$this->assertMatchesRegularExpression( '~<h1>\s*\[lc_the_archive_title strip_label="1"\]\s*</h1>~', $html );
		$this->assertStringContainsString( '<tangible', $html );
	}

	/** The empty journal uses real technical downloads and preserves a reader's search in the pattern archive. */
	public function test_empty_archives_and_cross_catalog_search_are_actionable(): void {
		foreach ( array( 'blog-index', 'blog-category' ) as $face ) {
			$html = (string) file_get_contents( Templates::path( $face ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A repository template.
			$this->assertStringContainsString( '<if previous_total="" value="0">', $html );
			$this->assertStringContainsString( 'href="/#specification-library"', $html );
			$this->assertSame( 4, preg_match_all( '/<a class="md-spec-download" href="[^"]+\.pdf"/', $html ) );
		}
		$search = (string) file_get_contents( Templates::path( 'blog-search' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A repository template.
		$this->assertMatchesRegularExpression( '~<form method="get" action="/patterns/"><input type="hidden" name="pattern_search" value="\[md_search_value\]">~', $search );
		$reader = (string) file_get_contents( Templates::path( 'blog-single' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A repository template.
		$this->assertStringContainsString( 'data-journal-content', $reader );
		$this->assertStringContainsString( 'data-journal-toc', $reader );
		$this->assertStringContainsString( '<field name="content"></field>', $reader );
	}

	/**
	 * No blog volume keeps a light-surface literal in a rule.
	 *
	 * The fork's palette was spread over four files as hex literals: a page
	 * ground, white panels, a hairline and two greys. Reading the colours from
	 * the surface variables is what makes the four faces one object; a literal
	 * that survives is a rule still painting the old page.
	 */
	public function test_no_blog_volume_keeps_a_light_surface_literal(): void {
		$literals = array( '#f7f8f8', '#e2e5e5', '#5a6363', '#c8cdcd', '#eef0f0', '#ffffff' );
		foreach ( array( 'blog.css', 'blog-index.css', 'blog-category.css', 'blog-search.css' ) as $volume ) {
			$css = (string) preg_replace(
				'/\/\*.*?\*\//s',
				'',
				(string) file_get_contents( $this->volume_path( $volume ) ) // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a repository file in a test.
			);
			foreach ( $literals as $literal ) {
				$this->assertStringNotContainsString( $literal, strtolower( $css ), "{$volume}: {$literal} is a light-surface value; the journal reads the surface variables" );
			}
		}
	}

	/** The reading measure, native lists and related thumbnails survive the volume build. */
	public function test_article_typography_and_related_card(): void {
		$css = (string) file_get_contents( $this->volume_path( 'blog.css' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A repository stylesheet.
		foreach ( array( '68ch', '.reader-layout', '.reader-topbar', '.reader-search', '.reader-back', 'list-style: disc', 'list-style: decimal', '.md-blog-single-content code', '.md-blog-single-related-arrow', '.md-blog-single-related-card' ) as $part ) {
			$this->assertStringContainsString( $part, $css );
		}
		$this->assertMatchesRegularExpression( '~\.md-blog-single-related-arrow[^}]*display:\s*none~', $css );
	}

	/**
	 * A volume's path, under the plugin's content directory.
	 *
	 * @param string $name The file name.
	 */
	private function volume_path( string $name ): string {
		return dirname( (string) ( new \ReflectionClass( Templates::class ) )->getFileName() ) . '/../../content/windpress/' . $name;
	}
}
