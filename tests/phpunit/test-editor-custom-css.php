<?php
/**
 * The site's Custom CSS, as the editor canvas receives it.
 *
 * The canvas body carries no `cds--*` scope class, so the active family's
 * selectors are re-rooted onto `body.editor-styles-wrapper`. Which family is
 * active follows the site's colour-scheme setting — and when that setting is
 * `default` the site follows each visitor, the author included, so both
 * families have to reach the canvas with the dark one behind
 * `prefers-color-scheme`.
 *
 * That last case shipped wrong: only the light family was re-rooted, while the
 * scope tokens did honour the media query. An author on a dark desktop got the
 * site's light backgrounds under dark-mode text — near-white on near-white,
 * found while authoring at night on a live site (2026-09-18).
 *
 * The light family then stayed outside the media query until 2026-12-27, so a
 * colour set for the light themes only still reached a dark canvas.
 *
 * The original selectors are appended after the re-rooted copy, for sections
 * that carry their own scope class; without them a g100 section previewed in
 * Carbon's stock colours (2026-09-27).
 *
 * @package AWT\Theme
 */

declare( strict_types = 1 );

/**
 * The Custom CSS the editor canvas is handed.
 *
 * @covers \AWT\Theme\editor_custom_css
 * @covers \AWT\Theme\leading_imports
 */
class Test_Editor_Custom_Css extends WP_UnitTestCase {

	/** A stand-in for the shape real Custom CSS has. */
	private const CSS = '.cds--white,
.cds--g10 { --cds-background: #fcfdff; }
.cds--g90,
.cds--g100 { --cds-background: #11161f; }
.cds--g100 .awt-band { background: #16202b; }';

	/** What each half opens with when the canvas follows the desktop. */
	private const NOT_DARK = '@media not all and (prefers-color-scheme: dark){';
	private const DARK     = '@media (prefers-color-scheme: dark){';

	/**
	 * A site pinned to light previews the light family alone.
	 */
	public function test_a_pinned_light_site_gets_only_the_light_family(): void {
		$out = \AWT\Theme\editor_custom_css( self::CSS, 'light' );

		$this->assertStringContainsString( 'body.editor-styles-wrapper { --cds-background: #fcfdff; }', $out );
		$this->assertStringNotContainsString( '@media (prefers-color-scheme: dark)', $out );
		// The dark family is left alone; those selectors match nothing here.
		$this->assertStringContainsString( '.cds--g100 .awt-band', $out );
	}

	/**
	 * A site pinned to dark previews the dark family alone.
	 */
	public function test_a_pinned_dark_site_gets_only_the_dark_family(): void {
		$out = \AWT\Theme\editor_custom_css( self::CSS, 'dark' );

		$this->assertStringContainsString( 'body.editor-styles-wrapper { --cds-background: #11161f; }', $out );
		$this->assertStringContainsString( 'body.editor-styles-wrapper .awt-band', $out );
		$this->assertStringNotContainsString( '@media (prefers-color-scheme: dark)', $out );
	}

	/**
	 * A site that follows the visitor carries both, dark behind the media query.
	 */
	public function test_a_site_that_follows_the_visitor_carries_both(): void {
		$out = \AWT\Theme\editor_custom_css( self::CSS, 'default' );

		// Each family behind the system setting it belongs to.
		$this->assertStringStartsWith( self::NOT_DARK, $out );
		$this->assertStringContainsString( self::DARK, $out );
		list( $light, $dark ) = explode( self::DARK, $out );
		$this->assertStringContainsString( 'body.editor-styles-wrapper { --cds-background: #fcfdff; }', $light );
		$this->assertStringContainsString( 'body.editor-styles-wrapper { --cds-background: #11161f; }', $dark );
	}

	/**
	 * A colour set for the light themes only does not reach a dark canvas.
	 */
	public function test_a_light_only_colour_stays_out_of_a_dark_canvas(): void {
		$css = '.cds--white,.cds--g10{--cds-layer-01:#fff3e0}';

		$this->assertSame(
			self::NOT_DARK . 'body.editor-styles-wrapper,body.editor-styles-wrapper{--cds-layer-01:#fff3e0}}'
				. self::DARK . $css . '}' . "\n" . $css,
			\AWT\Theme\editor_custom_css( $css, 'default' )
		);
	}

	/**
	 * Imports stay ahead of the media queries, where browsers still read them.
	 *
	 * @dataProvider data_leading_imports
	 *
	 * @param string $imports What the Custom CSS opens with.
	 */
	public function test_imports_stay_in_front( string $imports ): void {
		$out = \AWT\Theme\editor_custom_css( $imports . self::CSS, 'default' );

		$this->assertStringStartsWith( $imports . self::NOT_DARK . 'body.editor-styles-wrapper', $out );
		$this->assertStringEndsWith( "}\n" . $imports . self::CSS, $out );
	}

	/**
	 * Ways to open a stylesheet with imports.
	 *
	 * @return array<string, array{string}>
	 */
	public function data_leading_imports(): array {
		return array(
			'none'                       => array( '' ),
			'a quoted address'           => array( "@import url('https://fonts.example/css2?family=Inter:wght@400;700&display=swap');\n" ),
			'an address with no quotes'  => array( "@import url(https://fonts.example/css2?family=Inter:wght@400;700&display=swap);\n" ),
			'no url()'                   => array( '@import "a;b.css" screen;' ),
			'several, among comments'    => array( "@charset \"utf-8\";\n/* Fonts; { */\n@import 'a.css';\n/* .cds--white */ @IMPORT url( \"b.css\" ) layer(b);\n\n" ),
			'after an order of layers'   => array( '@layer reset, b; @import url(b.css) layer(b);' ),
			'a comment and no import'    => array( "/* @import 'a.css'; */\n" ),
			'a very long comment before' => array( '/* ' . str_repeat( 'x ', 200000 ) . "*/ @import 'a.css';" ),
		);
	}

	/**
	 * What only looks like a line of imports is left among the rules.
	 */
	public function test_a_line_that_is_not_finished_is_not_an_import(): void {
		foreach ( array( "@import 'a.css'\n", '@layer base { a { color: red; } } ' ) as $opening ) {
			$this->assertStringStartsWith(
				self::NOT_DARK . $opening,
				\AWT\Theme\editor_custom_css( $opening . self::CSS, 'default' )
			);
		}
	}

	/**
	 * A section with its own theme still gets the site's colours for it.
	 */
	public function test_a_section_with_its_own_theme_keeps_the_site_colours(): void {
		foreach ( array( 'light', 'dark', 'default' ) as $scheme ) {
			$out = \AWT\Theme\editor_custom_css( self::CSS, $scheme );

			// The original rules follow the re-rooted copy, so a nested
			// `cds--g100` or `cds--white` section matches them.
			$this->assertStringEndsWith( self::CSS, $out, $scheme );
			$this->assertStringContainsString( 'body.editor-styles-wrapper', $out, $scheme );
		}
	}

	/**
	 * Custom CSS with no scope classes is handed over once, unchanged.
	 */
	public function test_css_without_scope_classes_is_not_repeated(): void {
		$css = 'h1 { letter-spacing: -0.02em; }';
		foreach ( array( 'light', 'dark', 'default' ) as $scheme ) {
			$this->assertSame( $css, \AWT\Theme\editor_custom_css( $css, $scheme ), $scheme );
		}
	}

	/**
	 * Empty Custom CSS produces nothing to inject.
	 */
	public function test_nothing_to_re_root_stays_nothing(): void {
		$this->assertSame( '', \AWT\Theme\editor_custom_css( '', 'default' ) );
	}
}
