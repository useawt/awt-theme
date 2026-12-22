<?php
/**
 * The automatic breadcrumb steps aside when the page has a trail of its own.
 *
 * A page whose content has AWT's Breadcrumb block, or WordPress's own
 * Breadcrumbs block (WordPress 7), already shows a trail; the automatic one
 * above <main> would be a second, with the same name.
 *
 * @package AWT\Theme
 */

declare( strict_types = 1 );

use AWT\Theme\Breadcrumb;

/**
 * What has_own_trail() and render() answer for each kind of page content.
 *
 * @covers \AWT\Theme\Breadcrumb\has_own_trail
 * @covers \AWT\Theme\Breadcrumb\render
 */
class Test_Breadcrumb_Own_Trail extends WP_UnitTestCase {

	/**
	 * A child page with the given content.
	 *
	 * @param string $content Post content.
	 * @return WP_Post
	 */
	private function child_page( string $content ): WP_Post {
		$parent = self::factory()->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'Parent',
			)
		);
		return get_post(
			self::factory()->post->create(
				array(
					'post_type'    => 'page',
					'post_title'   => 'Child',
					'post_parent'  => $parent,
					'post_content' => $content,
				)
			)
		);
	}

	/**
	 * Either breadcrumb block counts as the page's own trail; other content
	 * does not.
	 */
	public function test_either_breadcrumb_block_is_a_trail_of_its_own(): void {
		$this->assertFalse( Breadcrumb\has_own_trail( $this->child_page( '<!-- wp:paragraph --><p>Text</p><!-- /wp:paragraph -->' ) ) );
		$this->assertTrue( Breadcrumb\has_own_trail( $this->child_page( '<!-- wp:awt/breadcrumb /-->' ) ) );
		$this->assertTrue( Breadcrumb\has_own_trail( $this->child_page( '<!-- wp:breadcrumbs /-->' ) ) );
	}

	/**
	 * On a child page, the automatic trail shows unless the content has
	 * WordPress's own Breadcrumbs block.
	 */
	public function test_no_automatic_trail_beside_core_breadcrumbs(): void {
		$plain = $this->child_page( '<!-- wp:paragraph --><p>Text</p><!-- /wp:paragraph -->' );
		$this->go_to( get_permalink( $plain ) );
		$this->assertStringContainsString( 'aria-label="Breadcrumbs"', Breadcrumb\render() );

		$core = $this->child_page( '<!-- wp:breadcrumbs /-->' );
		$this->go_to( get_permalink( $core ) );
		$this->assertSame( '', Breadcrumb\render() );
	}
}
