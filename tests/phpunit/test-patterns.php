<?php
/**
 * Patterns follow the active design system: the pattern files work under
 * every system, and the header presets are the active system's own.
 *
 * @package AWT\Theme
 */

declare( strict_types = 1 );

use AWT\Theme\DesignSystem\Carbon;
use AWT\Theme\DesignSystem\Registry;

/**
 * Checks pattern tags and header preset registration.
 *
 * @covers \AWT\Theme\PatternRegistry\register_header_presets
 * @covers \AWT\Theme\PatternRegistry\filter_by_design_system
 */
class Test_Patterns extends WP_UnitTestCase {

	/** Back to Carbon and its patterns. */
	public function tear_down(): void {
		Registry::reset();
		\AWT\Theme\DesignSystem\bootstrap();
		\AWT\Theme\Settings\set( 'designSystem.slug', 'carbon' );
		$this->reregister_presets();
		parent::tear_down();
	}

	/** Drop every header preset pattern and register the active system's. */
	private function reregister_presets(): void {
		$registry = WP_Block_Patterns_Registry::get_instance();
		foreach ( $registry->get_all_registered() as $pattern ) {
			if ( str_starts_with( $pattern['name'], 'awt/header-preset-' ) ) {
				unregister_block_pattern( $pattern['name'] );
			}
		}
		\AWT\Theme\PatternRegistry\register_header_presets();
	}

	/**
	 * The pattern files.
	 *
	 * @return array<string, array{0: string}> File name => [ path ].
	 */
	public function pattern_files(): array {
		$out = array();
		foreach ( glob( dirname( __DIR__, 2 ) . '/patterns/*.php' ) as $file ) {
			$out[ basename( $file ) ] = array( $file );
		}
		return $out;
	}

	/**
	 * A pattern with the page's main heading in it says which template goes with
	 * it. Every other one prints the page title as a second main heading.
	 *
	 * @dataProvider pattern_files
	 * @param string $file Pattern file.
	 */
	public function test_pattern_with_main_heading_names_the_template( string $file ): void {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local file.
		$source = (string) file_get_contents( $file );
		if ( ! str_contains( $source, '<!-- wp:heading {"level":1' ) ) {
			$this->expectNotToPerformAssertions();
			return;
		}
		$this->assertMatchesRegularExpression( '/^ \* Description: .*"Page without title" template/m', $source );
	}

	/**
	 * A pattern that says it works under every design system carries no
	 * Carbon class name or variable in its content.
	 *
	 * @dataProvider pattern_files
	 * @param string $file Pattern file.
	 */
	public function test_any_system_pattern_has_no_carbon_names( string $file ): void {
		$headers = get_file_data( $file, array( 'designSystem' => 'Design system' ) );
		$this->assertNotSame( '', trim( $headers['designSystem'] ), 'Every pattern says which design systems it works under.' );
		if ( trim( $headers['designSystem'] ) !== '*' ) {
			return;
		}
		// The content is what follows the end of the header comment.
		$source  = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local theme file.
		$content = substr( $source, (int) strpos( $source, '*/' ) );
		$this->assertStringNotContainsString( 'cds--', $content );
		$this->assertStringNotContainsString( '--cds-', $content );
	}

	/**
	 * The header presets are patterns, registered from the active design
	 * system, with the same content the wizard applies.
	 */
	public function test_header_presets_are_the_active_systems(): void {
		$this->assertSame( array(), glob( dirname( __DIR__, 2 ) . '/patterns/header-preset-*.php' ) );

		$registry = WP_Block_Patterns_Registry::get_instance();
		foreach ( array_keys( Registry::get_active()->get_header_presets() ) as $slug ) {
			$pattern = $registry->get_registered( 'awt/header-preset-' . $slug );
			$this->assertIsArray( $pattern, $slug );
			$this->assertSame( array( 'core/template-part/header' ), $pattern['blockTypes'] );
			$this->assertSame( array( 'awt-theme-section', 'header' ), $pattern['categories'] );
			$this->assertContains( 'header', $pattern['keywords'] );
			$this->assertSame(
				serialize_blocks( parse_blocks( \AWT\Theme\HeaderPresets\preset_content( $slug ) ) ),
				serialize_blocks( parse_blocks( $pattern['content'] ) ),
				$slug
			);
			// The header bar's own wrapper comes with it.
			$this->assertSame( 'core/group', parse_blocks( $pattern['content'] )[0]['blockName'], $slug );
		}
		$this->assertContains( 'docs', $registry->get_registered( 'awt/header-preset-documentation' )['keywords'] );
	}

	/**
	 * Under another design system its own presets are the patterns, and the
	 * pattern files are all still offered.
	 */
	public function test_another_system_gets_its_presets_and_every_pattern(): void {
		// A second design system with one header preset of its own.
		Registry::register(
			new class() extends Carbon {
				/** Slug. */
				public function slug(): string {
					return 'other-test';
				}

				/** One preset, no keywords of its own. */
				public function get_header_presets(): array {
					return array(
						'marketing' => array(
							'label'       => 'Marketing',
							'description' => 'Other description.',
							'content'     => '<!-- wp:group {"tagName":"header","className":"other-header"} --><header class="wp-block-group other-header"><!-- wp:awt/header-brand /--></header><!-- /wp:group -->',
							'svg'         => '',
						),
					);
				}
			}
		);
		\AWT\Theme\Settings\set( 'designSystem.slug', 'other-test' );
		$this->assertSame( 'other-test', Registry::get_active()->slug() );

		$this->reregister_presets();
		\AWT\Theme\PatternRegistry\filter_by_design_system();

		$registry  = WP_Block_Patterns_Registry::get_instance();
		$marketing = $registry->get_registered( 'awt/header-preset-marketing' );
		$this->assertStringContainsString( 'other-header', $marketing['content'] );
		$this->assertSame( 'Other description.', $marketing['description'] );
		$this->assertContains( 'marketing', $marketing['keywords'] );
		$this->assertFalse( $registry->is_registered( 'awt/header-preset-documentation' ) );

		foreach ( array( 'awt/hero', 'awt/carbon-card', 'awt/page-home', 'awt/logo-cloud' ) as $slug ) {
			$this->assertTrue( $registry->is_registered( $slug ), $slug );
		}
	}
}
