<?php
/**
 * WordPress's Table block can be reached by keyboard.
 *
 * Its figure scrolls sideways when the table is wider than the page, and a
 * box that scrolls must be reachable by keyboard (WCAG 2.1.1). The figure
 * gets `tabindex="0"`, as AWT's Data table container does, and with a
 * caption becomes a group named by it.
 *
 * @package AWT\Theme
 */

declare( strict_types = 1 );

/**
 * What the Table block's figure carries after the theme's filter.
 *
 * @covers \AWT\Theme\CoreTable\keyboard_scroll
 */
class Test_Core_Table extends WP_UnitTestCase {

	/**
	 * Render a Table block.
	 *
	 * @param string $caption The caption's HTML, or '' for none.
	 * @param string $figure  Extra attributes on the figure.
	 * @return string The figure's opening tag and the rest.
	 */
	private function table( string $caption = '', string $figure = '' ): string {
		$markup = '<!-- wp:table --><figure class="wp-block-table"' . $figure . '><table><tbody><tr><td>A</td><td>B</td></tr></tbody></table>'
			. ( '' !== $caption ? $caption : '' )
			. '</figure><!-- /wp:table -->';
		return do_blocks( $markup );
	}

	/**
	 * The figure's opening tag.
	 *
	 * @param string $html Rendered HTML.
	 * @return string The tag.
	 */
	private function figure( string $html ): string {
		preg_match( '/<figure\b[^>]*>/', $html, $m );
		return $m[0] ?? '';
	}

	/**
	 * No caption: a tab stop only, nothing to name it by.
	 */
	public function test_table_without_caption_gets_a_tab_stop(): void {
		$figure = $this->figure( $this->table() );
		$this->assertStringContainsString( 'tabindex="0"', $figure );
		$this->assertStringNotContainsString( 'role=', $figure );
		$this->assertStringNotContainsString( 'aria-labelledby', $figure );
	}

	/**
	 * A caption: a group named by it, through an id given to the caption.
	 */
	public function test_caption_names_the_group(): void {
		$html   = $this->table( '<figcaption class="wp-element-caption">Prices</figcaption>' );
		$figure = $this->figure( $html );
		$this->assertStringContainsString( 'tabindex="0"', $figure );
		$this->assertStringContainsString( 'role="group"', $figure );
		$this->assertSame( 1, preg_match( '/aria-labelledby="([^"]+)"/', $figure, $by ) );
		$this->assertStringContainsString( '<figcaption id="' . $by[1] . '"', $html );
	}

	/**
	 * A caption with an id keeps it.
	 */
	public function test_caption_keeps_its_own_id(): void {
		$figure = $this->figure( $this->table( '<figcaption id="prices" class="wp-element-caption">Prices</figcaption>' ) );
		$this->assertStringContainsString( 'aria-labelledby="prices"', $figure );
	}

	/**
	 * What the figure already has stays: its tab order, its own name.
	 */
	public function test_existing_attributes_stay(): void {
		$figure = $this->figure( $this->table( '<figcaption class="wp-element-caption">Prices</figcaption>', ' tabindex="-1" aria-label="Price list"' ) );
		$this->assertStringContainsString( 'tabindex="-1"', $figure );
		$this->assertStringContainsString( 'aria-label="Price list"', $figure );
		$this->assertStringNotContainsString( 'role=', $figure );
		$this->assertStringNotContainsString( 'aria-labelledby', $figure );
	}

	/**
	 * Other blocks are left alone.
	 */
	public function test_other_blocks_unchanged(): void {
		$image = '<!-- wp:image --><figure class="wp-block-image"><img src="a.png" alt=""/><figcaption class="wp-element-caption">A</figcaption></figure><!-- /wp:image -->';
		$this->assertStringNotContainsString( 'tabindex', do_blocks( $image ) );
	}
}
