<?php
/**
 * The inquiry form's WindPress layout and controls.
 *
 * @package MetalDivider\Inquiry
 */

declare( strict_types = 1 );

namespace MetalDivider\Inquiry\Tests\Unit;

use MetalDivider\Inquiry\Tests\TestCase;

/**
 * Visual contracts for the semantic fields and actions rendered by Form.
 *
 * @coversNothing
 */
final class InquiryStylesheetTest extends TestCase {

	/**
	 * The inquiry page's stylesheet.
	 *
	 * @var string
	 */
	private string $css = '';

	/**
	 * Loads the stylesheet used by both the inquiry page and quote form.
	 */
	public function setUp(): void {
		parent::setUp();
		$path = dirname( __DIR__, 4 ) . '/md-site/content/windpress/inquiry.css';
		$this->assertFileExists( $path );
		$this->css = (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A repository stylesheet.
	}

	/** The anti-spam fields take no grid space, and an unselected pattern has no visible card. */
	public function test_the_honeypot_and_unselected_pattern_stay_out_of_the_layout(): void {
		$honeypot = $this->rule( '.md-inquiry-app .md-inquiry-honeypot' );
		$this->assertMatchesRegularExpression( '/position:\s*absolute\b/', $honeypot );
		$this->assertMatchesRegularExpression( '/(?:overflow:\s*hidden\b|clip-path:\s*inset\(50%\))/', $honeypot );

		$hidden = $this->rule( '.md-inquiry-app .md-inquiry-pattern[hidden], .md-inquiry-app .md-inquiry-pattern [hidden]' );
		$this->assertStringContainsString( 'display: none;', $hidden );
	}

	/** Names, project-detail selects and both actions fit the same single column at phone widths. */
	public function test_the_narrow_layout_stacks_all_three_control_groups(): void {
		$this->assertMatchesRegularExpression(
			'/@media\s*\(max-width:\s*680px\)\s*\{[\s\S]*?\.md-inquiry-app \.md-inquiry-fields,\s*\.md-inquiry-app \.md-inquiry-optional__body,\s*\.md-inquiry-app \.md-inquiry-actions,[^{]+\{\s*grid-template-columns:\s*1fr;/',
			$this->css
		);
		$field = $this->rule( '.md-inquiry-app .md-inquiry-field__input' );
		$this->assertStringContainsString( 'width: 100%;', $field );
		$this->assertStringContainsString( 'box-sizing: border-box;', $field );
		$this->assertStringContainsString( 'height: 54px;', $field );
		$this->assertStringContainsString( 'min-width: 0;', $this->rule( '.md-inquiry-app .md-inquiry-field, #md-inquiry .md-inquiry-field' ) );
	}

	/** The submit has a gold fill and the alternate action remains outlined at the same 56px height. */
	public function test_the_two_visible_actions_keep_their_hierarchy_and_height(): void {
		$buttons = $this->rule( '.md-inquiry-app :is(.md-inquiry-submit,.md-inquiry-whatsapp)' );
		$submit  = $this->rule( '.md-inquiry-app .md-inquiry-submit' );
		$this->assertStringContainsString( 'min-height: 56px;', $buttons );
		$this->assertStringContainsString( 'width: 100%;', $buttons );
		$this->assertStringContainsString( 'border: 1px solid var(--md-line-strong);', $buttons );
		$this->assertStringContainsString( 'background: var(--md-bg-card);', $buttons );
		$this->assertStringContainsString( 'background: var(--md-accent);', $submit );
		$this->assertStringContainsString( 'color: #fff;', $submit );
	}

	/** Only name and email share a desktop row. The message and project-details disclosure span it. */
	public function test_the_full_row_fields_span_both_columns(): void {
		$grid = $this->rule( '.md-inquiry-app .md-inquiry-fields, .md-inquiry-app .md-inquiry-optional__body' );
		$this->assertStringContainsString( 'grid-template-columns: repeat(2,minmax(0,1fr));', $grid );

		$full = $this->rule( '.md-inquiry-app .md-inquiry-fields > :not(.md-inquiry-field--name):not(.md-inquiry-field--email)' );
		$this->assertMatchesRegularExpression( '/grid-column:\s*1\s*\/\s*-1;/', $full );

		$message = $this->rule( '.md-inquiry-app textarea.md-inquiry-field__input' );
		$this->assertStringContainsString( 'min-height: 148px;', $message );
		$this->assertStringContainsString( 'resize: vertical;', $message );
	}

	/**
	 * Declarations of one of the form's layout rules.
	 *
	 * @param string $selector Complete CSS selector.
	 */
	private function rule( string $selector ): string {
		$pattern = '~' . preg_quote( $selector, '~' ) . '\s*\{([^}]*)\}~';
		if ( 1 !== preg_match( $pattern, $this->css, $matches ) ) {
			$this->fail( 'Missing inquiry form rule ' . $selector );
		}
		return $matches[1];
	}
}
