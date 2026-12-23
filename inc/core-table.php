<?php
/**
 * WordPress's Table block: a scrolling table can be reached by keyboard.
 *
 * Core's Table block puts the table in a `<figure>` with `overflow-x: auto`,
 * so a table wider than its box scrolls sideways. A box that scrolls must be
 * reachable by keyboard, or the columns past the edge cannot be read without
 * a mouse or touch (WCAG 2.1.1 Keyboard; axe `scrollable-region-focusable`;
 * reported by the AWT Premium session, 2026-12-23). The figure gets
 * `tabindex="0"`, as AWT's Data table container does: unconditionally, so it
 * holds with no JavaScript, at the cost of one tab stop on a table that
 * fits (owner's decision, 2026-12-23).
 *
 * With a caption, the figure is a `role="group"` named by it, so focus says
 * which table it entered; a group, not a region, so tables add no
 * landmarks. With no caption there is nothing truthful to name it, so only
 * the tab stop is added. The focus ring is theme.css's.
 *
 * @package AWT\Theme
 */

declare( strict_types = 1 );

namespace AWT\Theme\CoreTable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Make a Table block's scrolling figure reachable by keyboard.
 *
 * @param string $html The block's rendered HTML.
 * @return string The HTML, with the figure focusable and, with a caption,
 *                named by it.
 */
function keyboard_scroll( string $html ): string {
	$tags = new \WP_HTML_Tag_Processor( $html );
	if ( ! $tags->next_tag(
		array(
			'tag_name'   => 'figure',
			'class_name' => 'wp-block-table',
		)
	) ) {
		return $html;
	}
	if ( null === $tags->get_attribute( 'tabindex' ) ) {
		$tags->set_attribute( 'tabindex', '0' );
	}
	$named = null !== $tags->get_attribute( 'role' )
		|| null !== $tags->get_attribute( 'aria-label' )
		|| null !== $tags->get_attribute( 'aria-labelledby' );
	if ( $named || ! $tags->set_bookmark( 'figure' ) ) {
		return $tags->get_updated_html();
	}

	$caption_id = '';
	if ( $tags->next_tag( 'figcaption' ) ) {
		$id = $tags->get_attribute( 'id' );
		if ( ! is_string( $id ) || '' === $id ) {
			$id = wp_unique_id( 'awt-table-caption-' );
			$tags->set_attribute( 'id', $id );
		}
		$caption_id = $id;
	}
	if ( '' !== $caption_id && $tags->seek( 'figure' ) ) {
		$tags->set_attribute( 'role', 'group' );
		$tags->set_attribute( 'aria-labelledby', $caption_id );
	}
	$tags->release_bookmark( 'figure' );
	return $tags->get_updated_html();
}

add_filter( 'render_block_core/table', __NAMESPACE__ . '\\keyboard_scroll' );
