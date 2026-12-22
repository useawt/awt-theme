<?php
/**
 * Carbon draws a button kind or size it does not have as its primary, large
 * button: a kind saved by another design system had no styles at all.
 *
 * @package AWT\Theme
 */

declare( strict_types = 1 );

use AWT\Theme\DesignSystem\Registry;

/**
 * Checks the Button classes for unknown kinds and sizes.
 */
class Test_Button_Unknown_Kind extends WP_UnitTestCase {

	/**
	 * An unknown kind is primary, an unknown size is large.
	 */
	public function test_unknown_kind_and_size_draw_as_primary_large(): void {
		$carbon = Registry::all()['carbon'];

		$this->assertSame(
			$carbon->classes_for(
				'button',
				array(
					'kind' => 'primary',
					'size' => 'md',
				)
			),
			$carbon->classes_for(
				'button',
				array(
					'kind' => 'start',
					'size' => 'md',
				)
			)
		);
		$this->assertSame(
			$carbon->classes_for(
				'button',
				array(
					'kind' => 'secondary',
					'size' => 'lg',
				)
			),
			$carbon->classes_for(
				'button',
				array(
					'kind' => 'secondary',
					'size' => 'huge',
				)
			)
		);
		$this->assertStringNotContainsString( 'start', $carbon->classes_for( 'button', array( 'kind' => 'start' ) ) );
	}

	/**
	 * Every kind and size Carbon has is kept as it is.
	 */
	public function test_known_kinds_and_sizes_kept(): void {
		$carbon = Registry::all()['carbon'];

		foreach ( array( 'primary', 'secondary', 'tertiary', 'ghost', 'danger', 'danger--tertiary', 'danger--ghost' ) as $kind ) {
			$this->assertStringContainsString( 'cds--btn--' . $kind . ' ', $carbon->classes_for( 'button', array( 'kind' => $kind ) ) );
		}
		foreach ( array( 'sm', 'md', 'lg', 'xl', '2xl' ) as $size ) {
			$this->assertStringContainsString( 'cds--layout--size-' . $size, $carbon->classes_for( 'button', array( 'size' => $size ) ) );
		}
	}
}
