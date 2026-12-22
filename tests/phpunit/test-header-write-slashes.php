<?php
/**
 * AWT Settings' header icon switches keep the header's escaped characters.
 * The Site Editor writes `--` inside block attributes as \u002d\u002d and a
 * quote as \u0022; the switches used to strip the backslashes.
 *
 * @package AWT\Theme
 */

declare( strict_types = 1 );

use function AWT\Theme\HeaderPresets\header_has_icon;
use function AWT\Theme\HeaderPresets\set_header_icon;

/**
 * Checks the header part write against WordPress's unslashing.
 *
 * @covers \AWT\Theme\HeaderPresets\write_header_content
 */
class Test_Header_Write_Slashes extends WP_UnitTestCase {

	/** A header part as the Site Editor saves it. */
	const SAVED = '<!-- wp:group {"tagName":"header","className":"cds\u002d\u002dheader","metadata":{"name":"Say \u0022hi\u0022"}} -->' . "\n"
		. '<header class="wp-block-group cds--header"><!-- wp:awt/header-global -->' . "\n"
		. '<!-- /wp:awt/header-global --></header>' . "\n"
		. '<!-- /wp:group -->';

	/**
	 * Turning an icon on and off leaves the escapes as they were.
	 */
	public function test_icon_switch_keeps_escaped_characters(): void {
		$id = wp_insert_post(
			wp_slash(
				array(
					'post_type'    => 'wp_template_part',
					'post_status'  => 'publish',
					'post_name'    => 'header',
					'post_title'   => 'header',
					'post_content' => self::SAVED,
				)
			)
		);
		wp_set_object_terms( $id, get_stylesheet(), 'wp_theme' );
		wp_set_object_terms( $id, 'header', 'wp_template_part_area' );
		$this->assertSame( self::SAVED, get_post( $id )->post_content );

		$this->assertTrue( set_header_icon( 'notifications', true ) );
		$this->assertTrue( header_has_icon( 'notifications' ) );
		$on = get_post( $id )->post_content;
		$this->assertStringContainsString( '"className":"cds\u002d\u002dheader"', $on );
		$this->assertStringContainsString( '"name":"Say \u0022hi\u0022"', $on );
		$this->assertSame( 'cds--header', parse_blocks( $on )[0]['attrs']['className'] );

		$this->assertTrue( set_header_icon( 'notifications', false ) );
		$this->assertFalse( header_has_icon( 'notifications' ) );
		$off = get_post( $id )->post_content;
		$this->assertStringContainsString( '"className":"cds\u002d\u002dheader"', $off );
		$this->assertStringContainsString( '"name":"Say \u0022hi\u0022"', $off );
	}
}
