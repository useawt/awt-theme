<?php
/**
 * Right-to-left sites (inc/right-to-left.php, the Card pattern).
 *
 * @package AWT\Theme
 */

declare( strict_types = 1 );

/**
 * What the theme turns by itself on a right-to-left site.
 */
class Test_Right_To_Left extends WP_UnitTestCase {

	/**
	 * Back to left to right, and nothing kept from a test's own direction.
	 */
	public function tear_down(): void {
		$GLOBALS['wp_locale']->text_direction = 'ltr';
		WP_Theme_JSON_Resolver::clean_cached_data();
		parent::tear_down();
	}

	/**
	 * Show the site from right to left.
	 */
	private function turn(): void {
		$GLOBALS['wp_locale']->text_direction = 'rtl';
		WP_Theme_JSON_Resolver::clean_cached_data();
	}

	/**
	 * The button padding the site ends up with.
	 *
	 * @return array The four sides.
	 */
	private function button_padding(): array {
		return wp_get_global_styles( array( 'elements', 'button', 'spacing', 'padding' ) );
	}

	/**
	 * The space after a button's text is on the left.
	 */
	public function test_a_wordpress_button_is_mirrored(): void {
		WP_Theme_JSON_Resolver::clean_cached_data();
		$before = $this->button_padding();
		$this->assertSame( array( '15px', '63px' ), array( $before['left'], $before['right'] ) );

		$this->turn();
		$after = $this->button_padding();
		$this->assertSame( array( '63px', '15px' ), array( $after['left'], $after['right'] ) );
		$this->assertSame( $before['top'], $after['top'] );
		$this->assertSame( $before['bottom'], $after['bottom'] );
	}

	/**
	 * Padding the site owner set in the Site Editor is not swapped.
	 */
	public function test_the_owners_padding_stays(): void {
		$own = static function ( WP_Theme_JSON_Data $data ): WP_Theme_JSON_Data {
			return $data->update_with(
				array(
					'version' => 3,
					'styles'  => array(
						'elements' => array(
							'button' => array(
								'spacing' => array(
									'padding' => array(
										'left'  => '20px',
										'right' => '40px',
									),
								),
							),
						),
					),
				)
			);
		};
		add_filter( 'wp_theme_json_data_user', $own );
		$this->turn();
		$padding = $this->button_padding();
		remove_filter( 'wp_theme_json_data_user', $own );

		$this->assertSame( array( '20px', '40px' ), array( $padding['left'], $padding['right'] ) );
	}

	/**
	 * The Card pattern's arrow points the way the text goes.
	 */
	public function test_the_cards_arrow_points_forward(): void {
		$card = static function (): string {
			ob_start();
			include get_template_directory() . '/patterns/carbon-card.php';
			return (string) ob_get_clean();
		};
		$this->assertStringContainsString( '"iconName":"arrow--right"', $card() );
		$this->turn();
		$this->assertStringContainsString( '"iconName":"arrow--left"', $card() );
	}

	/**
	 * The editor's canvas joins the letters on a site in Arabic script only.
	 */
	public function test_letters_are_joined_in_the_editor(): void {
		$added = function ( string $locale ): bool {
			$in       = static fn(): string => $locale;
			add_filter( 'locale', $in );
			$settings = \AWT\Theme\RightToLeft\join_letters_in_editor( array( 'styles' => array() ) );
			remove_filter( 'locale', $in );
			return array() !== $settings['styles'];
		};
		foreach ( array( 'ar', 'fa_IR', 'ur', 'ckb', 'ug_CN' ) as $locale ) {
			$this->assertTrue( $added( $locale ), $locale );
		}
		foreach ( array( 'en_US', 'he_IL', 'sv_SE', 'arg' ) as $locale ) {
			$this->assertFalse( $added( $locale ), $locale );
		}
	}

	/**
	 * The page and the editor know the same languages.
	 */
	public function test_the_stylesheet_has_the_same_languages(): void {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local file, not a URL.
		$css = (string) file_get_contents( get_template_directory() . '/src/theme.css' );
		preg_match_all( '/:lang\((\w+)\)/', $css, $found );
		$this->assertSame( \AWT\Theme\RightToLeft\JOINED_LETTERS, $found[1] );
	}
}
