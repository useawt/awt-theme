<?php
/**
 * The automatic breadcrumb steps aside when the page has a trail of its own.
 *
 * A page whose content has AWT's Breadcrumb block, or WordPress's own
 * Breadcrumbs block (WordPress 7), already shows a trail; so does one whose
 * template or header has one. The automatic trail above <main> would be a
 * second, with the same name.
 *
 * @package AWT\Theme
 */

declare( strict_types = 1 );

use AWT\Theme\Breadcrumb;

/**
 * What has_own_trail() and render() answer for each kind of page content.
 *
 * @covers \AWT\Theme\Breadcrumb\has_own_trail
 * @covers \AWT\Theme\Breadcrumb\trail_state
 * @covers \AWT\Theme\Breadcrumb\render
 */
class Test_Breadcrumb_Own_Trail extends WP_UnitTestCase {

	/**
	 * Each test starts as a fresh request would: no trail drawn yet.
	 */
	public function set_up(): void {
		parent::set_up();
		Breadcrumb\trail_state()->rendered   = false;
		Breadcrumb\trail_state()->loop_depth = 0;
	}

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

	/**
	 * A Breadcrumbs block that rendered before <main> finished (in the
	 * template, the header or a pattern) leaves no room for the automatic
	 * trail.
	 */
	public function test_no_automatic_trail_after_a_template_breadcrumb(): void {
		$page = $this->child_page( '<!-- wp:paragraph --><p>Text</p><!-- /wp:paragraph -->' );
		$this->go_to( get_permalink( $page ) );
		$this->assertStringContainsString( 'aria-label="Breadcrumbs"', Breadcrumb\render() );

		$this->assertStringContainsString( 'wp-block-breadcrumbs', do_blocks( '<!-- wp:breadcrumbs /-->' ) );
		$this->assertSame( '', Breadcrumb\render() );
	}

	/**
	 * A Breadcrumbs block inside a query loop belongs to one listed post, so
	 * the page keeps its automatic trail.
	 */
	public function test_a_breadcrumb_in_a_query_loop_does_not_count(): void {
		self::factory()->post->create_many( 2 );
		$page = $this->child_page( '<!-- wp:paragraph --><p>Text</p><!-- /wp:paragraph -->' );
		$this->go_to( get_permalink( $page ) );

		$loop = do_blocks( '<!-- wp:query {"queryId":1,"query":{"postType":"post","perPage":2,"inherit":false}} --><div class="wp-block-query"><!-- wp:post-template --><!-- wp:breadcrumbs /--><!-- /wp:post-template --></div><!-- /wp:query -->' );
		$this->assertStringContainsString( 'wp-block-breadcrumbs', $loop );
		$this->assertSame( 0, Breadcrumb\trail_state()->loop_depth );
		$this->assertStringContainsString( 'aria-label="Breadcrumbs"', Breadcrumb\render() );
	}
}
