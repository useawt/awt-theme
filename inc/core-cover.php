<?php
/**
 * WordPress's Cover block: what is in it is readable on it.
 *
 * WordPress writes a Cover's own text in white, or in black when its
 * background is light (`is-light`), whatever the page looks like. Links and
 * AWT blocks take their colors from the page instead, so on a light page a
 * link in a dark Cover measured 3.1:1 and the text of a Tile, white from the
 * Cover on the page's light grey, 1.1:1; a light Cover on a dark page was as
 * bad the other way round (reported by the AWT Premium session, 2026-12-26).
 *
 * The box around the Cover's content gets the light or the dark scope class,
 * the pair a Section's "Light" and "Dark" use. Only what is drawn with the
 * design system's tokens changes. These stay as they were:
 *
 * - The Cover itself. Its overlay can be a palette color, and those follow
 *   the scope they are in (`palette_scope_css()`), so a class on the Cover
 *   would turn a black overlay white.
 * - The Cover's own text, and any color the author picked in it: the box
 *   inherits both (`content_css()`). A heading picked in white from the
 *   palette would turn black otherwise.
 * - What is on a background of its own that the author picked, such as a white
 *   Group in a dark Cover: it has the page's colors (`own_background_css()`).
 *
 * A color picked for something on a Tile or a filled Section does follow the
 * scope, because the background it is on does.
 *
 * A light Cover whose overlay is a palette color that turns dark with the
 * page is left alone: the page's own links suit it in both schemes.
 *
 * `src/cover-editor.js` does the same in the editor.
 *
 * @package AWT\Theme
 */

declare( strict_types = 1 );

namespace AWT\Theme\CoreCover;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** On the box around a Cover's content, beside the scope class. */
const CONTENT_CLASS = 'awt-cover-content';

/**
 * Palette colors that are light on a light page and dark on a dark one, such
 * as "Background" and the layers.
 *
 * @return string[] Slugs.
 */
function page_colors(): array {
	$palettes = \AWT\Theme\DesignSystem\Registry::get_active()->get_resolved_palette();
	$scopes   = \AWT\Theme\theme_scopes();
	$is_light = static fn( string $hex ): bool => \AWT\Theme\Contrast\ratio( $hex, '#000000' ) >= \AWT\Theme\Contrast\ratio( $hex, '#ffffff' );
	return array_values(
		array_filter(
			\AWT\Theme\palette_scope_slugs(),
			static fn( string $slug ): bool => $is_light( (string) $palettes[ $scopes['light'] ][ $slug ] )
				&& ! $is_light( (string) $palettes[ $scopes['dark'] ][ $slug ] )
		)
	);
}

/**
 * Declarations for each palette color that follows the scopes.
 *
 * @param string $value The value, with `%s` for the color's slug.
 * @return string CSS declarations.
 */
function palette_as( string $value ): string {
	$css = '';
	foreach ( \AWT\Theme\palette_scope_slugs() as $slug ) {
		$css .= '--wp--preset--color--' . $slug . ':' . str_replace( '%s', $slug, $value ) . ';';
	}
	return $css;
}

/**
 * The rules for the box around the content.
 *
 * The scope class sets a background, a text color, a color scheme and the
 * palette there, and the Cover's own have to stay. The blocks that draw a
 * background from the tokens take the palette of the scope again.
 *
 * @return string CSS.
 */
function content_css(): string {
	$box = '.' . CONTENT_CLASS;
	return $box . '{background-color:transparent;color:inherit;color-scheme:inherit;' . palette_as( 'inherit' ) . '}'
		. $box . ' :is(.wp-block-awt-tile,.wp-block-awt-pricing-tile,.wp-block-awt-modal,.awt-section[style*="background"]){'
		. palette_as( 'var(--cds-%s)' ) . '}';
}

/**
 * The rules that give the page's colors back to anything in a Cover with a
 * background the author picked.
 *
 * A custom property cannot be read from further out than the nearest element
 * that sets it, so every real scope (the page, a Section with its own theme)
 * also keeps its tokens under a second name, which the Cover's content does
 * not change. The tokens of Carbon's AI, chat and code highlighting styles are
 * left out: no AWT block draws with them.
 *
 * @param string $root A selector for the page itself, when it carries no scope
 *                     class: the editor canvas.
 * @return string CSS.
 */
function own_background_css( string $root = '' ): string {
	$palette = \AWT\Theme\DesignSystem\Registry::get_active()->get_resolved_palette();
	$keep    = '';
	$back    = '';
	foreach ( array_keys( $palette[ \AWT\Theme\theme_scopes()['light'] ] ?? array() ) as $token ) {
		if ( ! preg_match( '/^(ai|chat|syntax)-/', $token ) ) {
			$keep .= '--awt-page-' . $token . ':var(--cds-' . $token . ');';
			$back .= '--cds-' . $token . ':var(--awt-page-' . $token . ');';
		}
	}
	if ( '' === $keep ) {
		return '';
	}
	return ( '' === $root ? '' : $root . ',' ) . ':is(.cds--white,.cds--g10,.cds--g90,.cds--g100):not(.' . CONTENT_CLASS . '){' . $keep . '}'
		. '.' . CONTENT_CLASS . ' .has-background{' . $back . palette_as( 'var(--cds-%s)' ) . '}';
}

/**
 * Give the box around a Cover's content the scope its background asks for.
 *
 * @param string $html  The block's rendered HTML.
 * @param array  $block The parsed block.
 * @return string The HTML.
 */
function content_scope( string $html, array $block ): string {
	$tags = new \WP_HTML_Tag_Processor( $html );
	if ( ! $tags->next_tag( array( 'class_name' => 'wp-block-cover' ) ) ) {
		return $html;
	}
	$classes = (string) $tags->get_attribute( 'class' );
	// An author's own scope class on the Cover already decides.
	if ( preg_match( '/(^|\s)cds--(white|g10|g90|g100)(\s|$)/', $classes ) ) {
		return $html;
	}
	$light   = (bool) $tags->has_class( 'is-light' );
	$overlay = $block['attrs']['overlayColor'] ?? '';
	if ( $light && '' !== $overlay && in_array( $overlay, page_colors(), true ) ) {
		return $html;
	}
	if ( ! $tags->next_tag( array( 'class_name' => 'wp-block-cover__inner-container' ) ) ) {
		return $html;
	}
	$tags->add_class( CONTENT_CLASS );
	$tags->add_class( 'cds--' . \AWT\Theme\theme_scopes()[ $light ? 'light' : 'dark' ] );

	// Only a page with a Cover carries the rules. A block theme renders its
	// blocks before the head, so they are printed there, after the scope classes.
	if ( ! wp_style_is( 'awt-cover', 'registered' ) ) {
		wp_register_style( 'awt-cover', false, array( 'awt-theme-carbon' ), \AWT\Theme\AWT_THEME_VERSION );
		wp_add_inline_style( 'awt-cover', content_css() );
	}
	wp_enqueue_style( 'awt-cover' );

	// About 25 KB before compression, so only where such a box is.
	if ( $tags->next_tag( array( 'class_name' => 'has-background' ) ) ) {
		if ( ! wp_style_is( 'awt-cover-boxes', 'registered' ) ) {
			wp_register_style( 'awt-cover-boxes', false, array( 'awt-cover' ), \AWT\Theme\AWT_THEME_VERSION );
			wp_add_inline_style( 'awt-cover-boxes', own_background_css() );
		}
		wp_enqueue_style( 'awt-cover-boxes' );
	}

	return $tags->get_updated_html();
}

add_filter( 'render_block_core/cover', __NAMESPACE__ . '\\content_scope', 10, 2 );

// The same rules in the editor canvas, after the scope classes and the palette
// (functions.php adds those at the default priority).
add_filter(
	'block_editor_settings_all',
	static function ( array $settings ): array {
		$settings['styles']   = is_array( $settings['styles'] ?? null ) ? $settings['styles'] : array();
		$settings['styles'][] = array(
			'css'            => content_css() . own_background_css( 'body.editor-styles-wrapper' ),
			'__unstableType' => 'theme',
		);
		return $settings;
	},
	20
);

add_action(
	'enqueue_block_editor_assets',
	static function (): void {
		$rel  = '/assets/js/cover-editor.min.js';
		$path = get_template_directory() . $rel;
		if ( ! file_exists( $path ) ) {
			return;
		}
		wp_enqueue_script(
			'awt-cover-editor',
			get_template_directory_uri() . $rel,
			array( 'wp-hooks', 'wp-compose', 'wp-element' ),
			(string) filemtime( $path ),
			true
		);
		wp_add_inline_script(
			'awt-cover-editor',
			'window.awtCover=' . wp_json_encode(
				array(
					'scopes'     => \AWT\Theme\theme_scopes(),
					'pageColors' => page_colors(),
				)
			) . ';',
			'before'
		);
	}
);
