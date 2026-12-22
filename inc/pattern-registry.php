<?php
/**
 * Design-system-aware pattern registration.
 *
 * §A "Pattern ownership". Two jobs:
 *
 *   1. Every pattern file in /patterns/ declares a `Design system:` header
 *      (alongside Title / Slug / etc.): `*` for a pattern that works under
 *      every design system, or the slug(s) of the system(s) it depends on
 *      (`carbon`, or a comma-separated list).
 *
 *      `*` means the pattern is built from AWT blocks and core blocks only,
 *      and carries no design system's class names or CSS variables. Those
 *      blocks ask the active design system for their classes when they
 *      render, so the pattern looks right under whichever system is active.
 *      Every pattern shipped today is `*`. A system slug is for a pattern
 *      that really depends on one, for example one that styles itself with
 *      `cds--` classes or `--cds-` variables; `test-patterns.php` holds a `*`
 *      pattern to having neither. (Until 2026-12-22 `*` meant "no AWT blocks
 *      at all", every pattern said `carbon`, and so under any other system
 *      none of them was offered.)
 *
 *      WordPress auto-registers theme patterns from /patterns/ on `init`.
 *      filter_by_design_system() runs just after that and unregisters any
 *      pattern whose header names other systems but not the active one.
 *      Untagged patterns are left alone (never hide a pattern because a
 *      header is missing).
 *
 *   2. The four header presets are not files. register_header_presets()
 *      registers them from the active design system's get_header_presets(),
 *      the same content the welcome wizard and AWT Settings → Appearance
 *      apply, so a system's presets are its Site Editor patterns too and
 *      there is one copy of each. They were files until 2026-12-22: static
 *      copies of Carbon's presets that had drifted from them, and that left
 *      out the header bar's own wrapper group, so replacing the header with
 *      one in the Site Editor dropped the bar's styling.
 *
 * @package AWT\Theme
 */

declare( strict_types = 1 );

namespace AWT\Theme\PatternRegistry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Unregister patterns whose `Design system:` header names neither the active
 * system's slug nor `*`.
 */
function filter_by_design_system(): void {
	if ( ! class_exists( '\\WP_Block_Patterns_Registry' ) || ! class_exists( '\\AWT\\Theme\\DesignSystem\\Registry' ) ) {
		return;
	}

	$active = \AWT\Theme\DesignSystem\Registry::get_active()->slug();
	$dir    = get_stylesheet_directory() . '/patterns/';
	$files  = glob( $dir . '*.php' );
	if ( ! is_array( $files ) ) {
		return;
	}

	$registry = \WP_Block_Patterns_Registry::get_instance();

	foreach ( $files as $file ) {
		$headers = get_file_data(
			$file,
			array(
				'slug'         => 'Slug',
				'designSystem' => 'Design system',
			)
		);

		$slug = trim( (string) $headers['slug'] );
		$ds   = trim( (string) $headers['designSystem'] );

		if ( $slug === '' || $ds === '' ) {
			continue; // No slug or untagged → leave registered.
		}

		$systems = array_map( 'trim', explode( ',', $ds ) );
		if ( in_array( '*', $systems, true ) || in_array( $active, $systems, true ) ) {
			continue; // Works under every system, or depends on the active one.
		}

		if ( $registry->is_registered( $slug ) ) {
			unregister_block_pattern( $slug );
		}
	}
}

/**
 * Search keywords per header preset. They describe what each layout is for,
 * which is the same under every design system. A system can replace them by
 * giving a preset its own `keywords`; a preset slug not listed here gets
 * "header" and "preset" only.
 *
 * @param string $slug Header preset slug.
 * @return string[] Keywords.
 */
function header_preset_keywords( string $slug ): array {
	$base = array( _x( 'header', 'Pattern keywords', 'awt' ), _x( 'preset', 'Pattern keywords', 'awt' ) );
	$own  = array(
		'marketing'     => array( _x( 'marketing', 'Pattern keywords', 'awt' ), _x( 'landing', 'Pattern keywords', 'awt' ), _x( 'brand', 'Pattern keywords', 'awt' ) ),
		'documentation' => array( _x( 'docs', 'Pattern keywords', 'awt' ), _x( 'knowledge base', 'Pattern keywords', 'awt' ), _x( 'reference', 'Pattern keywords', 'awt' ) ),
		'application'   => array( _x( 'app', 'Pattern keywords', 'awt' ), _x( 'dashboard', 'Pattern keywords', 'awt' ), _x( 'saas', 'Pattern keywords', 'awt' ) ),
		'public-sector' => array( _x( 'public sector', 'Pattern keywords', 'awt' ), _x( 'government', 'Pattern keywords', 'awt' ), _x( 'agency', 'Pattern keywords', 'awt' ), _x( 'accessibility', 'Pattern keywords', 'awt' ) ),
	);
	return array_merge( $base, $own[ $slug ] ?? array() );
}

/**
 * Register the active design system's header presets as Site Editor
 * patterns, `awt/header-preset-<slug>`, offered when an author replaces the
 * header template part.
 */
function register_header_presets(): void {
	if ( ! function_exists( 'register_block_pattern' ) || ! class_exists( '\\AWT\\Theme\\DesignSystem\\Registry' ) ) {
		return;
	}

	$presets = \AWT\Theme\DesignSystem\Registry::get_active()->get_header_presets();

	foreach ( $presets as $slug => $preset ) {
		$content = (string) ( $preset['content'] ?? '' );
		if ( $content === '' ) {
			continue;
		}
		$label = (string) ( $preset['label'] ?? $slug );

		register_block_pattern(
			'awt/header-preset-' . $slug,
			array(
				/* translators: %s: name of a header layout, for example "Marketing". */
				'title'       => sprintf( __( 'AWT header preset: %s', 'awt' ), $label ),
				'description' => (string) ( $preset['description'] ?? '' ),
				'content'     => $content,
				'categories'  => array( 'awt-theme-section', 'header' ),
				'keywords'    => $preset['keywords'] ?? header_preset_keywords( (string) $slug ),
				'blockTypes'  => array( 'core/template-part/header' ),
				'inserter'    => true,
			)
		);
	}
}

// Before WordPress registers the theme's pattern files (`init`, priority
// 10), so these slugs are taken first: a site whose cached list of pattern
// files still names the old header-preset files then skips them instead of
// warning that they are missing.
add_action( 'init', __NAMESPACE__ . '\\register_header_presets', 9 );

// WordPress registers theme patterns on `init` (default priority). Run after
// that so the patterns exist to be unregistered.
add_action( 'init', __NAMESPACE__ . '\\filter_by_design_system', 20 );
