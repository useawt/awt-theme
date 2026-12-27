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
 * the pair a Section's "Light" and "Dark" use. The scope class also sets a
 * background, a text color and the palette, and these stay as they were
 * (`content_css()`):
 *
 * - The Cover's own text, and any color the author picked in it. A heading
 *   picked in white from the palette would turn black otherwise.
 * - What is on a background of its own that the author picked, such as a white
 *   Group in a dark Cover: it has the colors around the Cover
 *   (`own_background_css()`).
 *
 * A color picked for something on a Tile or a filled Section does follow the
 * scope, because the background it is on does.
 *
 * The Cover itself gets the site's light scope where the page can be light or
 * dark (owner, 2026-12-26). Palette colors follow the scope they are in
 * (`palette_scope_css()`), and a photo and WordPress's white or black do not:
 * on a dark page a black palette overlay turned light grey under white text,
 * 1.1:1, and a heading picked in white turned black on a dark photo. With the
 * light scope the whole Cover looks as it does on a light page, which is also
 * how WordPress tells light from dark: by the palette's light values.
 *
 * Not on a site that is always light or always dark, nor in a Section with a
 * theme of its own: nothing changes there, and its author has seen the Cover
 * as it is. A light Cover whose overlay is a palette color that is dark there
 * is left alone.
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

/** On a Cover that keeps its light-page colors, beside the light scope class. */
const COVER_CLASS = 'awt-cover';

/** On the box around a Cover's content, beside the scope class. */
const CONTENT_CLASS = 'awt-cover-content';

/** The scope classes. */
const SCOPE_CLASSES = array( 'cds--white', 'cds--g10', 'cds--g90', 'cds--g100' );

/**
 * Whether pages of this site can be light for one visitor and dark for another.
 */
function scheme_varies(): bool {
	$settings = \AWT\Theme\color_scheme_settings();
	return $settings['honorSystemPreference'] || $settings['allowVisitorOverride'];
}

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
 * The rules for a Cover and the box around its content.
 *
 * On the Cover, the scope class sets a background and a text color it must not
 * have: WordPress's white and black are given back, at the weight of one class,
 * so a color set for the Cover in Styles or in CSS still wins.
 *
 * On the box it sets a background, a text color, a color scheme and the
 * palette, and the Cover's own have to stay. The blocks that draw a background
 * from the tokens take the palette of the scope again.
 *
 * @return string CSS.
 */
function content_css(): string {
	$box = '.' . CONTENT_CLASS;
	return '.' . COVER_CLASS . '{background-color:transparent;color:#fff}'
		. '.' . COVER_CLASS . ':where(.is-light){color:#000}'
		. $box . '{background-color:transparent;color:inherit;color-scheme:inherit;' . palette_as( 'inherit' ) . '}'
		. $box . ' :is(.wp-block-awt-tile,.wp-block-awt-pricing-tile,.wp-block-awt-modal,.awt-section[style*="background"]){'
		. palette_as( 'var(--cds-%s)' ) . '}';
}

/**
 * The rules that give the colors around the content back to anything in a Cover
 * with a background the author picked.
 *
 * A custom property cannot be read from further out than the nearest element
 * that sets it, so every real scope (the page, a Section with its own theme,
 * the Cover) also keeps its tokens under a second name, which the Cover's
 * content does not change. The tokens of Carbon's AI, chat and code highlighting styles are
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
	// Which of the Site Logo's two versions shows goes with the scope too
	// (theme.css, "Site Logo light/dark swap").
	foreach ( array( 'logo-light', 'logo-dark' ) as $logo ) {
		$keep .= '--awt-page-' . $logo . ':var(--awt-' . $logo . ');';
		$back .= '--awt-' . $logo . ':var(--awt-page-' . $logo . ');';
	}
	return ( '' === $root ? '' : $root . ',' ) . ':is(.cds--white,.cds--g10,.cds--g90,.cds--g100):not(.' . CONTENT_CLASS . '){' . $keep . '}'
		. '.' . CONTENT_CLASS . ' .has-background{' . $back . palette_as( 'var(--cds-%s)' ) . '}';
}

/**
 * Give a Cover and the box around its content their scopes.
 *
 * @param string $html  The block's rendered HTML.
 * @param array  $block The parsed block.
 * @return string The HTML.
 */
function content_scope( string $html, array $block ): string {
	$tags = new \WP_HTML_Tag_Processor( $html );
	if ( ! $tags->next_tag( array( 'class_name' => 'wp-block-cover' ) ) || ! $tags->set_bookmark( 'cover' ) ) {
		return $html;
	}
	// An author's own scope class on the Cover already decides.
	foreach ( SCOPE_CLASSES as $scope_class ) {
		if ( $tags->has_class( $scope_class ) ) {
			return $html;
		}
	}
	$scopes  = \AWT\Theme\theme_scopes();
	$varies  = scheme_varies();
	$light   = (bool) $tags->has_class( 'is-light' );
	$overlay = $block['attrs']['overlayColor'] ?? '';
	if ( ! $varies && $light && '' !== $overlay && in_array( $overlay, page_colors(), true ) ) {
		return $html;
	}
	if ( ! $tags->next_tag( array( 'class_name' => 'wp-block-cover__inner-container' ) ) ) {
		return $html;
	}
	$tags->add_class( CONTENT_CLASS );
	$tags->add_class( 'cds--' . $scopes[ $light ? 'light' : 'dark' ] );
	$has_box = $tags->next_tag( array( 'class_name' => 'has-background' ) );
	if ( $varies && $tags->seek( 'cover' ) ) {
		$tags->add_class( COVER_CLASS );
		$tags->add_class( 'cds--' . $scopes['light'] );
	}

	// Only a page with a Cover carries the rules. A block theme renders its
	// blocks before the head, so they are printed there, after the scope classes.
	if ( ! wp_style_is( 'awt-cover', 'registered' ) ) {
		wp_register_style( 'awt-cover', false, array( 'awt-theme-carbon' ), \AWT\Theme\AWT_THEME_VERSION );
		wp_add_inline_style( 'awt-cover', content_css() );
	}
	wp_enqueue_style( 'awt-cover' );

	// About 25 KB before compression, so only where such a box is.
	if ( $has_box ) {
		if ( ! wp_style_is( 'awt-cover-boxes', 'registered' ) ) {
			wp_register_style( 'awt-cover-boxes', false, array( 'awt-cover' ), \AWT\Theme\AWT_THEME_VERSION );
			wp_add_inline_style( 'awt-cover-boxes', own_background_css() );
		}
		wp_enqueue_style( 'awt-cover-boxes' );
	}

	return $tags->get_updated_html();
}

add_filter( 'render_block_core/cover', __NAMESPACE__ . '\\content_scope', 10, 2 );

/**
 * In a Section with a theme of its own, Covers take the Section's palette.
 *
 * A block is rendered before the Section around it, so what `content_scope()`
 * added for the page is taken off again here.
 *
 * @param string $html  The Section's rendered HTML.
 * @param array  $block The parsed block.
 * @return string The HTML.
 */
function in_themed_section( string $html, array $block ): string {
	if ( 'inherit' === ( $block['attrs']['themeScope'] ?? 'inherit' ) || false === strpos( $html, COVER_CLASS ) ) {
		return $html;
	}
	$tags  = new \WP_HTML_Tag_Processor( $html );
	$alone = array_map( static fn( string $slug ): string => 'has-' . $slug . '-background-color', page_colors() );
	while ( $tags->next_tag( array( 'class_name' => COVER_CLASS ) ) ) {
		$light = $tags->has_class( 'is-light' );
		foreach ( array( COVER_CLASS, ...SCOPE_CLASSES ) as $name ) {
			$tags->remove_class( $name );
		}
		if ( ! $light || ! $tags->next_tag( array( 'class_name' => 'wp-block-cover__background' ) ) ) {
			continue;
		}
		$overlay = preg_split( '/\s+/', (string) $tags->get_attribute( 'class' ) );
		if ( array_intersect( $alone, $overlay ) && $tags->next_tag( array( 'class_name' => CONTENT_CLASS ) ) ) {
			foreach ( array( CONTENT_CLASS, ...SCOPE_CLASSES ) as $name ) {
				$tags->remove_class( $name );
			}
		}
	}
	return $tags->get_updated_html();
}

add_filter( 'render_block_awt/section', __NAMESPACE__ . '\\in_themed_section', 10, 2 );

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
			array( 'wp-hooks', 'wp-compose', 'wp-element', 'wp-data', 'wp-block-editor' ),
			(string) filemtime( $path ),
			true
		);
		wp_add_inline_script(
			'awt-cover-editor',
			'window.awtCover=' . wp_json_encode(
				array(
					'scopes'     => \AWT\Theme\theme_scopes(),
					'pageColors' => page_colors(),
					'varies'     => scheme_varies(),
				)
			) . ';',
			'before'
		);
	}
);
