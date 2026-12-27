<?php
/**
 * Right-to-left sites: what the stylesheets cannot do on their own.
 *
 * Theme.json's button. Carbon's button leaves 15px before its text and 63px after it. In CSS that is
 * a start and an end, but theme.json only knows left and right, so on a
 * right-to-left site the empty space of a WordPress button ("Post Comment",
 * "Log In", the Button block) was before the words (reported by the AWT Premium
 * session, 2026-12-27). The theme's own value is swapped here, before
 * WordPress puts the site owner's styles on top, so padding set in the Site
 * Editor stays as it was set.
 *
 * Arabic letters in the editor. theme.css takes the letter spacing away for
 * languages in Arabic script, by the page's language. The editor's canvas has no
 * language, so there it goes by the site's.
 *
 * @package AWT\Theme
 */

declare( strict_types = 1 );

namespace AWT\Theme\RightToLeft;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Swap the left and right padding of theme.json's button on a right-to-left
 * site.
 *
 * @param \WP_Theme_JSON_Data $theme The theme's data.
 * @return \WP_Theme_JSON_Data The same data, or with the two sides swapped.
 */
function mirror_button_padding( \WP_Theme_JSON_Data $theme ): \WP_Theme_JSON_Data {
	if ( ! is_rtl() ) {
		return $theme;
	}
	$data    = $theme->get_data();
	$padding = $data['styles']['elements']['button']['spacing']['padding'] ?? array();
	if ( ! isset( $padding['left'], $padding['right'] ) ) {
		return $theme;
	}
	return $theme->update_with(
		array(
			'version' => $data['version'],
			'styles'  => array(
				'elements' => array(
					'button' => array(
						'spacing' => array(
							'padding' => array(
								'left'  => $padding['right'],
								'right' => $padding['left'],
							),
						),
					),
				),
			),
		)
	);
}
add_filter( 'wp_theme_json_data_theme', __NAMESPACE__ . '\mirror_button_padding' );

/**
 * The languages written in Arabic script, whose letters join. The same list as
 * the `:lang()` rule in src/theme.css.
 */
const JOINED_LETTERS = array( 'ar', 'ary', 'arz', 'azb', 'ckb', 'fa', 'haz', 'ks', 'ps', 'sd', 'skr', 'ug', 'ur' );

/**
 * Take the letter spacing away in the editor's canvas on a site in one of
 * those languages.
 *
 * @param array $settings The block editor's settings.
 * @return array The settings, with a style more on such a site.
 */
function join_letters_in_editor( array $settings ): array {
	$language = strtolower( strtok( get_locale(), '_-' ) );
	if ( in_array( $language, JOINED_LETTERS, true ) ) {
		$settings['styles']   = is_array( $settings['styles'] ?? null ) ? $settings['styles'] : array();
		$settings['styles'][] = array(
			'css'            => '* { letter-spacing: normal !important; }',
			'__unstableType' => 'theme',
		);
	}
	return $settings;
}
add_filter( 'block_editor_settings_all', __NAMESPACE__ . '\\join_letters_in_editor' );
