<?php
/**
 * Links and AWT blocks in WordPress's Cover block suit its background.
 *
 * The box around the content carries the light or the dark scope class, and the
 * Cover the light one where pages can be light or dark, so its palette colors
 * stay the same in both. What that looks like is measured in awt-blocks,
 * tests/e2e/cover-colors.spec.js.
 *
 * @package AWT\Theme
 */

declare( strict_types = 1 );

/**
 * What the theme's filter puts on a Cover's content.
 *
 * @covers \AWT\Theme\CoreCover\content_scope
 * @covers \AWT\Theme\CoreCover\in_themed_section
 * @covers \AWT\Theme\CoreCover\scheme_varies
 * @covers \AWT\Theme\CoreCover\content_css
 * @covers \AWT\Theme\CoreCover\own_background_css
 * @covers \AWT\Theme\CoreCover\page_colors
 */
class Test_Core_Cover extends WP_UnitTestCase {

	/**
	 * Start and leave with no Cover styles.
	 */
	public function set_up(): void {
		parent::set_up();
		$this->forget_styles();
	}

	/**
	 * Put the settings back.
	 */
	public function tear_down(): void {
		$this->forget_styles();
		\AWT\Theme\Settings\set( 'welcome.choices.styleVariation', '' );
		\AWT\Theme\Settings\set( 'site.colorScheme', 'default' );
		parent::tear_down();
	}

	/** Deregister the two styles a Cover brings. */
	private function forget_styles(): void {
		foreach ( array( 'awt-cover', 'awt-cover-boxes' ) as $handle ) {
			wp_dequeue_style( $handle );
			wp_deregister_style( $handle );
		}
	}

	/**
	 * Render a Cover.
	 *
	 * @param array  $attrs   Block attributes.
	 * @param string $classes More classes on the Cover, such as 'is-light'.
	 * @param string $content What is in it.
	 * @return string HTML.
	 */
	private function cover( array $attrs = array(), string $classes = '', string $content = 'x' ): string {
		return do_blocks(
			'<!-- wp:cover ' . wp_json_encode( $attrs + array( 'customOverlayColor' => '#123456' ) ) . ' --><div class="' . trim( 'wp-block-cover ' . $classes ) . '">'
			. '<span aria-hidden="true" class="wp-block-cover__background has-background-dim"></span><div class="wp-block-cover__inner-container">' . $content . '</div></div><!-- /wp:cover -->'
		);
	}

	/**
	 * The scope classes on a Cover's content, in order.
	 *
	 * @param string $html Rendered HTML.
	 * @return string[] One entry per Cover: its content's classes from the theme.
	 */
	private function scopes( string $html ): array {
		$tags = new WP_HTML_Tag_Processor( $html );
		$out  = array();
		while ( $tags->next_tag( array( 'class_name' => 'wp-block-cover__inner-container' ) ) ) {
			preg_match_all( '/(?:awt-cover-content|cds--\w+)/', (string) $tags->get_attribute( 'class' ), $m );
			$out[] = implode( ' ', $m[0] );
		}
		return $out;
	}

	/**
	 * The scope classes on the Covers themselves, in order.
	 *
	 * @param string $html Rendered HTML.
	 * @return string[] One entry per Cover.
	 */
	private function covers( string $html ): array {
		$tags = new WP_HTML_Tag_Processor( $html );
		$out  = array();
		while ( $tags->next_tag( array( 'class_name' => 'wp-block-cover' ) ) ) {
			preg_match_all( '/(?:awt-cover|cds--\w+)/', (string) $tags->get_attribute( 'class' ), $m );
			$out[] = implode( ' ', $m[0] );
		}
		return $out;
	}

	/**
	 * Dark unless WordPress marks it light.
	 */
	public function test_content_follows_the_covers_background(): void {
		$dark = $this->cover();
		$this->assertSame( array( 'awt-cover-content cds--g100' ), $this->scopes( $dark ) );
		$this->assertSame( array( 'awt-cover-content cds--white' ), $this->scopes( $this->cover( array( 'isDark' => false ), 'is-light' ) ) );
	}

	/**
	 * A Cover keeps its light-page colors where a visitor can get a dark page,
	 * and is untouched on a site that is always light or always dark.
	 */
	public function test_cover_keeps_its_colors_where_the_scheme_varies(): void {
		$this->assertTrue( \AWT\Theme\CoreCover\scheme_varies() );
		$this->assertSame( array( 'awt-cover cds--white' ), $this->covers( $this->cover() ) );
		$this->assertSame( array( 'awt-cover cds--white' ), $this->covers( $this->cover( array( 'isDark' => false ), 'is-light' ) ) );
		foreach ( array( 'light', 'dark' ) as $scheme ) {
			\AWT\Theme\Settings\set( 'site.colorScheme', $scheme );
			$html = $this->cover();
			$this->assertSame( array( '' ), $this->covers( $html ), $scheme );
			$this->assertSame( array( 'awt-cover-content cds--g100' ), $this->scopes( $html ), $scheme );
		}
	}

	/**
	 * In a Section with a theme of its own, Covers take the Section's palette.
	 */
	public function test_in_a_section_with_its_own_theme(): void {
		$covers  = $this->cover()
			. $this->cover( array( 'isDark' => false ), 'is-light' );
		$layer   = '<!-- wp:cover {"overlayColor":"layer-01","isDark":false} --><div class="wp-block-cover is-light"><span aria-hidden="true" class="wp-block-cover__background has-layer-01-background-color has-background-dim-100 has-background-dim"></span><div class="wp-block-cover__inner-container">x</div></div><!-- /wp:cover -->';
		$section = static fn( string $attrs ): string => do_blocks( '<!-- wp:awt/section ' . $attrs . ' -->' . $layer . '<!-- /wp:awt/section -->' );

		$own = $section( '{"themeScope":"dark"}' );
		$this->assertSame( array( '' ), $this->covers( $own ) );
		$this->assertSame( array( '' ), $this->scopes( $own ) );
		foreach ( array( $section( '{}' ), $section( '{"themeScope":"inherit"}' ) ) as $page ) {
			$this->assertSame( array( 'awt-cover cds--white' ), $this->covers( $page ) );
			$this->assertSame( array( 'awt-cover-content cds--white' ), $this->scopes( $page ) );
		}

		$html = \AWT\Theme\CoreCover\in_themed_section( $covers, array( 'attrs' => array( 'themeScope' => 'g100' ) ) );
		$this->assertSame( array( '', '' ), $this->covers( $html ) );
		$this->assertSame( array( 'awt-cover-content cds--g100', 'awt-cover-content cds--white' ), $this->scopes( $html ) );
	}

	/**
	 * The scopes are the site's own pair, as for a Section.
	 */
	public function test_takes_the_sites_scopes(): void {
		\AWT\Theme\Settings\set( 'welcome.choices.styleVariation', 'g10-plus-g90' );
		$this->assertSame( array( 'awt-cover-content cds--g90' ), $this->scopes( $this->cover() ) );
		$this->assertSame( array( 'awt-cover-content cds--g10' ), $this->scopes( $this->cover( array( 'isDark' => false ), 'is-light' ) ) );
	}

	/**
	 * On a site that is always dark, a light palette overlay is dark too, and
	 * needs nothing; a dark one and one that stays light do.
	 */
	public function test_palette_overlays(): void {
		$this->assertSame(
			array( 'awt-cover-content cds--white' ),
			$this->scopes(
				$this->cover(
					array(
						'isDark'       => false,
						'overlayColor' => 'layer-01',
					),
					'is-light'
				)
			)
		);
		\AWT\Theme\Settings\set( 'site.colorScheme', 'dark' );
		$colors = \AWT\Theme\CoreCover\page_colors();
		$this->assertContains( 'background', $colors );
		$this->assertContains( 'layer-01', $colors );
		$this->assertNotContains( 'text-primary', $colors );
		$this->assertNotContains( 'text-on-color', $colors );

		$light = array( 'isDark' => false );
		$this->assertSame( array( '' ), $this->scopes( $this->cover( $light + array( 'overlayColor' => 'layer-01' ), 'is-light' ) ) );
		$this->assertSame( array( 'awt-cover-content cds--white' ), $this->scopes( $this->cover( $light + array( 'overlayColor' => 'text-on-color' ), 'is-light' ) ) );
		$this->assertSame( array( 'awt-cover-content cds--g100' ), $this->scopes( $this->cover( array( 'overlayColor' => 'text-primary' ) ) ) );
		// A dark photo under it: WordPress calls the Cover dark, so it is.
		$this->assertSame( array( 'awt-cover-content cds--g100' ), $this->scopes( $this->cover( array( 'overlayColor' => 'background' ) ) ) );
	}

	/**
	 * An author's own scope class on the Cover decides, and a Cover in a Cover
	 * has its own.
	 */
	public function test_own_class_and_nested(): void {
		$own = $this->cover( array( 'className' => 'cds--g90' ), 'cds--g90' );
		$this->assertSame( array( '' ), $this->scopes( $own ) );
		$this->assertSame( array( 'cds--g90' ), $this->covers( $own ) );
		$this->assertSame(
			array( 'awt-cover-content cds--g100', 'awt-cover-content cds--white' ),
			$this->scopes( $this->cover( array(), '', $this->cover( array( 'isDark' => false ), 'is-light' ) ) )
		);
	}

	/**
	 * Markup from before the inner box existed comes out as it was.
	 */
	public function test_old_markup_is_left_alone(): void {
		$old = '<div class="wp-block-cover has-background-dim"><p class="wp-block-cover-text">Old <a href="/x">link</a></p></div>';
		$this->assertSame( $old, \AWT\Theme\CoreCover\content_scope( $old, array( 'attrs' => array() ) ) );
	}

	/**
	 * The rules are printed only where they are needed.
	 */
	public function test_styles_come_with_the_cover(): void {
		do_blocks( '<!-- wp:paragraph --><p>No cover.</p><!-- /wp:paragraph -->' );
		$this->assertFalse( wp_style_is( 'awt-cover', 'enqueued' ) );

		// "has-background-color" is the text color "Background", not a box.
		$this->cover( array(), '', '<p class="has-background-color has-text-color">x</p>' );
		$this->assertTrue( wp_style_is( 'awt-cover', 'enqueued' ) );
		$this->assertFalse( wp_style_is( 'awt-cover-boxes', 'enqueued' ) );

		$this->cover( array(), '', '<div class="wp-block-group has-background" style="background-color:#fff">x</div>' );
		$this->assertTrue( wp_style_is( 'awt-cover-boxes', 'enqueued' ) );
	}

	/**
	 * The rules carry no comment, and every token they set is one they kept.
	 */
	public function test_the_rules(): void {
		$css = \AWT\Theme\CoreCover\content_css() . \AWT\Theme\CoreCover\own_background_css();
		$this->assertStringNotContainsString( '/*', $css );
		$this->assertStringContainsString( '--wp--preset--color--text-primary:inherit;', $css );
		$this->assertStringContainsString( '--awt-page-link-primary:var(--cds-link-primary);', $css );
		preg_match_all( '/(?<=[;{])--cds-([a-z0-9-]+):var\(--awt-page-\1\)/', $css, $back );
		preg_match_all( '/--awt-page-([a-z0-9-]+):var\(--cds-\1\)/', $css, $kept );
		$this->assertGreaterThan( 100, count( $back[1] ) );
		$this->assertSame( $kept[1], $back[1] );
	}
}
