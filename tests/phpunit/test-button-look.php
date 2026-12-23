<?php
/**
 * A button kind or size Carbon does not have draws as one it has.
 *
 * Another design system can offer a kind of its own, and the block keeps it
 * when the site goes back to Carbon. The Modal opener and the Menu button put
 * it straight in a class no stylesheet has, and drew as the browser's own grey
 * button; only the Button fell back.
 *
 * @package AWT\Theme
 */

declare( strict_types = 1 );

use AWT\Theme\DesignSystem\Registry;

/**
 * Carbon's classes for the blocks that draw a button.
 *
 * @covers \AWT\Theme\DesignSystem\Carbon
 */
class Test_Button_Look extends WP_UnitTestCase {

	/**
	 * Component, element, and the classes with no kind or size that is known.
	 *
	 * @return array[] Data-provider shape: [ component, element, classes ].
	 */
	public function buttons(): array {
		return array(
			'button'       => array( 'button', null, 'cds--btn cds--btn--primary cds--btn--lg cds--layout--size-lg' ),
			'modal opener' => array( 'modal', 'opener', 'cds--btn cds--btn--primary cds--btn--md cds--layout--size-md' ),
			'menu button'  => array( 'menu-button', 'trigger', 'cds--btn cds--btn--primary cds--btn--lg cds--layout--size-lg cds--menu-button__trigger' ),
		);
	}

	/**
	 * Unknown and missing ones fall back; known ones stay.
	 *
	 * @dataProvider buttons
	 *
	 * @param string      $component Component name.
	 * @param string|null $element   Its element, or null for the root.
	 * @param string      $fallback  The classes it falls back to.
	 */
	public function test_unknown_kind_and_size_fall_back( string $component, ?string $element, string $fallback ): void {
		$carbon  = Registry::all()['carbon'];
		$classes = static fn( array $look ): string => $carbon->classes_for( $component, $look + array_filter( array( 'element' => $element ) ) );

		$this->assertSame( $fallback, $classes( array() ) );
		$unknown = array(
			'kind' => 'inverse',
			'size' => 'huge',
		);
		$this->assertSame( $fallback, $classes( $unknown ) );
		$known = array(
			'kind' => 'tertiary',
			'size' => 'sm',
		);
		$this->assertStringContainsString( 'cds--btn cds--btn--tertiary cds--btn--sm cds--layout--size-sm', $classes( $known ) );
	}
}
