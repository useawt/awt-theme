<?php
/**
 * The setup guide's last step names each choice as its step did.
 *
 * It printed what is saved: `white-plus-g100`, `Default`, `marketing`
 * (reported by the AWT Premium session, 2026-12-27).
 *
 * @package AWT\Theme
 */

declare( strict_types = 1 );

use AWT\Theme\Settings;

/**
 * The recap table.
 *
 * @covers \AWT\Theme\Wizard\render_step_5
 * @covers \AWT\Theme\Wizard\appearance_options
 */
class Test_Welcome_Recap extends WP_UnitTestCase {

	/**
	 * Start each test with nothing saved.
	 */
	public function set_up(): void {
		parent::set_up();
		delete_option( Settings\OPTION_KEY );
		Settings\flush_cache();
	}

	/**
	 * Leave nothing in the settings cache for the next test class.
	 */
	public function tear_down(): void {
		delete_option( Settings\OPTION_KEY );
		Settings\flush_cache();
		parent::tear_down();
	}

	/**
	 * What the recap says, row by row.
	 *
	 * @return array<string, string> Row heading => its text, tags included.
	 */
	private function recap(): array {
		ob_start();
		\AWT\Theme\Wizard\render_step_5();
		preg_match_all( '~<th scope="row">(.*?)</th>\s*<td>(.*?)</td>~s', (string) ob_get_clean(), $rows );
		return array_map( 'trim', array_combine( $rows[1], $rows[2] ) );
	}

	/**
	 * Every choice the steps offer shows under the name it had there.
	 */
	public function test_choices_show_their_names(): void {
		foreach ( \AWT\Theme\StyleVariations\variation_metadata() as $slug => $variation ) {
			Settings\set( 'welcome.choices.styleVariation', $slug );
			$this->assertSame( esc_html( $variation['label'] ), $this->recap()['Style variation'] );
		}
		foreach ( \AWT\Theme\HeaderPresets\preset_metadata() as $slug => $preset ) {
			Settings\set( 'welcome.choices.headerPreset', $slug );
			$this->assertSame( esc_html( $preset['label'] ), $this->recap()['Header preset'] );
		}
		foreach ( \AWT\Theme\Wizard\appearance_options() as $value => $label ) {
			Settings\set( 'site.colorScheme', $value );
			$this->assertSame( esc_html( $label ), $this->recap()['Site appearance'] );
		}
	}

	/**
	 * A saved choice the design system no longer has shows as it was saved.
	 */
	public function test_an_unknown_choice_shows_as_saved(): void {
		Settings\set( 'welcome.choices.styleVariation', 'gone<b>' );
		Settings\set( 'welcome.choices.headerPreset', 'gone-too' );

		$recap = $this->recap();
		$this->assertStringNotContainsString( '<b>', $recap['Style variation'] );
		$this->assertStringStartsWith( 'gone', $recap['Style variation'] );
		$this->assertSame( 'gone-too', $recap['Header preset'] );
	}

	/**
	 * Skipped steps say what the site has instead.
	 */
	public function test_skipped_steps_name_the_default(): void {
		$recap = $this->recap();
		$this->assertStringContainsString( 'Theme default', $recap['Style variation'] );
		$this->assertStringContainsString( 'Default (Marketing)', $recap['Header preset'] );
	}
}
