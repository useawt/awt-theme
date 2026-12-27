<?php
/**
 * AWT theme bootstrap (Stage 1).
 *
 * Responsibilities:
 *   - Carbon stylesheet enqueue (foundation; per-block CSS comes from awt-blocks).
 *   - Visitor color-scheme infrastructure: pre-paint inline script, scope class
 *     application via body_class + admin_body_class, exposure of theme.json
 *     ui-shell parameters to JS.
 *   - Theme support flags.
 *
 * @package AWT\Theme
 */

declare( strict_types = 1 );

namespace AWT\Theme;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const AWT_THEME_VERSION = '2026.12.5';

/**
 * The name this theme goes by, from its own header: "AWT", or the name a build
 * of AWT carries in its place. Read from the parent theme, so a child theme of
 * AWT still says AWT.
 */
function product_name(): string {
	$name = (string) wp_get_theme( get_template() )->get( 'Name' );
	return '' !== $name ? $name : 'AWT';
}

require_once __DIR__ . '/inc/settings.php';
require_once __DIR__ . '/inc/upgrade.php';
// §A Design system layer — interface + registry + Carbon. Loaded before the
// contrast / header-preset / style-variation files, which are thin shims
// delegating to Registry::get_active().
require_once __DIR__ . '/inc/design-system/interface.php';
require_once __DIR__ . '/inc/design-system/carbon.php';
require_once __DIR__ . '/inc/design-system/locked-premium.php';
require_once __DIR__ . '/inc/design-system/registry.php';
require_once __DIR__ . '/inc/contrast.php';
require_once __DIR__ . '/inc/header-presets.php';
require_once __DIR__ . '/inc/style-variations.php';
require_once __DIR__ . '/inc/admin-settings-page.php';
require_once __DIR__ . '/inc/admin-bar.php';
require_once __DIR__ . '/inc/breadcrumb-auto-emit.php';
require_once __DIR__ . '/inc/welcome-wizard.php';
// §A: block-inserter filter + design-system-aware pattern registration.
require_once __DIR__ . '/inc/inserter-filter.php';
require_once __DIR__ . '/inc/pattern-registry.php';
// §4: per-page document-language override (meta + language_attributes filter).
require_once __DIR__ . '/inc/page-language.php';
// WordPress's Table block: a scrolling table can be reached by keyboard.
require_once __DIR__ . '/inc/core-table.php';
// WordPress's Cover block: links and AWT blocks are readable on it.
require_once __DIR__ . '/inc/core-cover.php';
// Right-to-left sites: what the stylesheets cannot do on their own.
require_once __DIR__ . '/inc/right-to-left.php';
// What's new — release-notes panel + menu indicator (Stage 1 spec §6).
require_once __DIR__ . '/inc/whats-new.php';
require_once __DIR__ . '/inc/spread-the-word.php';
require_once __DIR__ . '/inc/updates.php';
require_once __DIR__ . '/inc/update-notice.php';
require_once __DIR__ . '/inc/dashboard-widget.php';
require_once __DIR__ . '/inc/blocks-required.php';

// Register Carbon early so the design system is resolvable by everything
// that runs on `init` (block + pattern registration, the inserter filter).
add_action( 'after_setup_theme', '\\AWT\\Theme\\DesignSystem\\bootstrap', 5 );

/**
 * Resolve the active ui-shell settings block from theme.json
 * (settings.custom.ui-shell), including any style-variation overrides.
 *
 * The block holds exactly two keys, and both have a reader:
 *
 *   - `colorScheme` — read here, by color_scheme_settings().
 *   - `themeScope`  — the declared light/dark variant pairing. Style variations
 *     restate it; theme_scopes() carries the same default, and explains below
 *     why it cannot read this key back for a user-applied variation.
 *
 * Nothing else belongs in it. `header`, `sideNav`, `content` and `footer` blocks
 * lived here until 2026-07-30 and were read by nothing at all, which made
 * theme.json advertise knobs (a configurable header height and position, a
 * side-nav width, a content max-width) that turning did nothing to. The header
 * is Carbon's UI Shell header — `position: fixed`, 3rem tall — and that is a
 * design-system invariant, not a site setting. Add a key here only alongside
 * the code that reads it.
 *
 * Cached per request — repeated calls return the same array reference.
 *
 * @return array
 */
function ui_shell_settings(): array {
	static $cache = null;
	if ( $cache !== null ) {
		return $cache;
	}
	$data   = function_exists( 'wp_get_global_settings' ) ? wp_get_global_settings() : array();
	$custom = $data['custom'] ?? array();
	$cache  = is_array( $custom['ui-shell'] ?? null ) ? $custom['ui-shell'] : array();
	return $cache;
}

/**
 * Pull the active light + dark Carbon variant slugs.
 *
 * The applied style variation is stored as a `wp_global_styles` post under
 * `settings.custom.ui-shell.themeScope`. BUT WordPress strips `settings.custom.*`
 * from *user-origin* global styles during sanitization
 * (`WP_Theme_JSON_Resolver::get_user_data()` returns an empty `custom.ui-shell`),
 * so `wp_get_global_settings()` only ever reports the theme.json *default*
 * (`white` / `g100`) regardless of which variation was applied. Reading the scope
 * from there meant every non-default variation (g10 light, g90 dark) silently had
 * no effect on the front-end `cds--{scope}` body class.
 *
 * Source of truth instead: the applied variation slug in `awt_theme_settings`
 * (`welcome.choices.styleVariation`), which both apply-paths (welcome wizard +
 * Appearance/Carbon tab) write and which is NOT subject to global-styles
 * sanitization. The slug encodes both scopes as `{light}-plus-{dark}`. Falls back
 * to the theme.json default when no variation has been applied (fresh install).
 *
 * @return array{light: string, dark: string}
 */
function theme_scopes(): array {
	$light = 'white';
	$dark  = 'g100';

	$slug = function_exists( '\\AWT\\Theme\\Settings\\get' )
		? (string) ( \AWT\Theme\Settings\get( 'welcome.choices.styleVariation' ) ?? '' )
		: '';

	if ( $slug !== '' && strpos( $slug, '-plus-' ) !== false ) {
		[ $maybe_light, $maybe_dark ] = explode( '-plus-', $slug, 2 );
		if ( in_array( $maybe_light, array( 'white', 'g10' ), true ) ) {
			$light = $maybe_light;
		}
		if ( in_array( $maybe_dark, array( 'g90', 'g100' ), true ) ) {
			$dark = $maybe_dark;
		}
	}

	return array(
		'light' => $light,
		'dark'  => $dark,
	);
}

/**
 * Carbon's token declarations for one theme scope, re-rooted onto the editor
 * canvas body.
 *
 * The canvas iframe body carries no `cds--*` scope class, so nothing in it
 * inherits the site's colour scheme the way the front end does through the
 * class on `<body>`. `assets/css/editor-scope.css` covers that by hardcoding
 * the light (`white`) values, which is right for a light site and wrong for
 * every other case: a site pinned to dark previewed unscoped body copy as
 * near-black on white while publishing it as near-white on dark. Blocks that
 * pin their own `themeScope` were never affected, because they render their
 * own scope class and Carbon resolves inside it — which is why this survived
 * a month unnoticed (see the Stage 1 spec, outstanding-accessibility item 8).
 *
 * The values are read out of `foundation.min.css` rather than restated here.
 * That file is the compiled Carbon subset we already ship, it carries all four
 * scopes as single-selector blocks, and taking them from it means the editor
 * cannot drift from the front end the way a hand-maintained list does.
 *
 * @param string $scope One of `white`, `g10`, `g90`, `g100`.
 * @return string CSS, or '' when the scope block cannot be read.
 */
function editor_scope_tokens( string $scope ): string {
	static $cache = array();
	if ( isset( $cache[ $scope ] ) ) {
		return $cache[ $scope ];
	}
	$cache[ $scope ] = '';

	if ( ! in_array( $scope, array( 'white', 'g10', 'g90', 'g100' ), true ) ) {
		return '';
	}

	$file = get_theme_file_path( 'assets/css/foundation.min.css' );
	if ( ! is_readable( $file ) ) {
		return '';
	}
	$css = file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- bundled theme asset.
	if ( ! is_string( $css ) || $css === '' ) {
		return '';
	}

	// The bare single-scope block, e.g. `.cds--g100{--cds-…:…;…}`. The lookbehind
	// keeps `.cds--g10` from matching inside `.cds--g100`, and the negative
	// lookahead does the same from the other side.
	$pattern = '/(?<![\w-])\.cds--' . preg_quote( $scope, '/' ) . '(?![\w-])\s*\{([^}]*)\}/';
	if ( ! preg_match( $pattern, $css, $m ) ) {
		return '';
	}
	$declarations = trim( $m[1] );
	if ( $declarations === '' ) {
		return '';
	}

	$cache[ $scope ] = 'body.editor-styles-wrapper{' . $declarations . '}';
	return $cache[ $scope ];
}

/**
 * The dark logo in the canvas, in place of the light one.
 *
 * On the front end the swap keys on `data-awt-color-scheme` on `<html>`, which
 * the pre-paint script sets. The canvas `<html>` never carries it, so a header
 * with a light and a dark logo previewed the light one on a dark site. This
 * keys the same swap on the canvas root instead, and it travels with the dark
 * scope tokens. A header pinned to its own colour (`.cds--header.cds--g100 …`)
 * is more specific and still wins, as it does on the front end.
 */
const EDITOR_DARK_LOGO_CSS = 'body.editor-styles-wrapper .cds--header__logo--light{display:none}body.editor-styles-wrapper .cds--header__logo--dark{display:block}';

/**
 * The scope CSS the editor canvas should carry, for this author.
 *
 * `editor_scheme()` answers which scheme that is — the site's pin, else the
 * author's own choice on the site, else the desktop. A pinned or chosen scheme
 * gets that one scope; "follow the desktop" gets the light scope with the dark
 * one behind `prefers-color-scheme`, so the canvas moves with the desktop the
 * way the page would.
 *
 * A caller can ask for one scheme instead, to preview it without changing the
 * site: the canvas then carries exactly what it would on a site pinned to it.
 *
 * @param string $scheme 'light' or 'dark' to ask for that scheme; '' (the
 *                       default) for the one `editor_scheme()` resolves.
 * @return string CSS, or '' when nothing could be resolved.
 */
function editor_scope_css( string $scheme = '' ): string {
	$scopes = theme_scopes();

	$site_cs = $scheme !== '' ? $scheme : editor_scheme();

	if ( $site_cs === 'dark' ) {
		$dark = editor_scope_tokens( $scopes['dark'] );
		return $dark === '' ? '' : $dark . EDITOR_DARK_LOGO_CSS;
	}

	$light = editor_scope_tokens( $scopes['light'] );

	if ( $site_cs === 'light' ) {
		return $light;
	}

	$dark = editor_scope_tokens( $scopes['dark'] );
	if ( $dark === '' ) {
		return $light;
	}

	return $light . '@media (prefers-color-scheme: dark){' . $dark . EDITOR_DARK_LOGO_CSS . '}';
}

/**
 * Re-root one scope family's selectors onto the canvas root.
 *
 * @param string   $css    The Custom CSS.
 * @param string[] $family The scope classes to replace.
 */
function reroot_scope( string $css, array $family ): string {
	$patterns = array_map(
		static function ( string $sel ): string {
			return '/' . preg_quote( $sel, '/' ) . '\b/';
		},
		$family
	);
	$out      = preg_replace( $patterns, 'body.editor-styles-wrapper', $css );
	return is_string( $out ) ? $out : '';
}

/**
 * The `@charset`, `@import` and `@layer` lines a stylesheet opens with, and any
 * comments and spaces among them.
 *
 * A font address can hold semicolons (`wght@400;700`), so a line ends at the
 * first one outside quotes and `url()`. A line that reaches a `{` first is a
 * rule, or misses its semicolon, and is left where it is.
 *
 * @param string $css The stylesheet.
 * @return string The start of `$css`, or '' when it opens with something else.
 */
function leading_imports( string $css ): string {
	$comment = '/\*.*?\*/';
	$line    = '@(?:charset|import|layer)\b(?:"[^"]*"|\'[^\']*\'|url\(\s*[^"\'\s][^)]*\)|[^;"\'{])*+;';
	return preg_match( '~^(?:\s++|' . $comment . '|' . $line . ')++~is', $css, $found ) ? $found[0] : '';
}

/**
 * The site's Custom CSS, re-rooted for the editor canvas.
 *
 * On the front end the colour overrides are keyed to the scope classes
 * (`.cds--white` … `.cds--g100`) and the body carries the one in force. The
 * canvas body carries none, so the active family's selectors are re-rooted
 * onto `body.editor-styles-wrapper`, which is always there.
 *
 * Which family is active is the same answer the scope tokens use, from
 * `editor_scheme()`. A scheme the site pins, or the author has chosen on the
 * site, applies that family alone. **"Follow the desktop" means the author is
 * a visitor like any other**, so each family goes behind the
 * `prefers-color-scheme` it belongs to.
 *
 * Getting that last case wrong is what made a dark desktop unusable for
 * authoring: the tokens went dark, the site's own backgrounds stayed light,
 * and the canvas showed near-white text on a near-white page (found on a live
 * site, 2026-09-18). The light family stayed outside the media query until
 * 2026-12-27, so a color set for the light themes and not for the dark ones
 * still reached a dark canvas. `editor_scope_css()` can leave its light tokens
 * outside, because its dark block sets every one of them again.
 *
 * `@import` works only ahead of every rule and never inside a media query, so
 * the imports at the top (`leading_imports()`) stay in front of both copies.
 *
 * **The original selectors are kept too, after the re-rooted copy.** A section
 * with its own theme (awt/section `themeScope`) carries a scope class in the
 * canvas, and re-rooting alone removed every rule that could match it: on a
 * dark site whose Custom CSS recolours `.cds--g100`, a g100 section previewed
 * in Carbon's stock blue while the rest of the canvas and the whole front end
 * used the site's green (clsdir.com, 2026-09-27). The editor prefixes the kept
 * rules with `.editor-styles-wrapper`, so they reach nested sections only and
 * never the canvas root.
 *
 * @param string $css      The Custom CSS.
 * @param string $site_cs  'light', 'dark', or 'default' for "follow the
 *                         desktop" — what `editor_scheme()` resolved.
 */
function editor_custom_css( string $css, string $site_cs ): string {
	$light = array( '.cds--white', '.cds--g10' );
	$dark  = array( '.cds--g90', '.cds--g100' );

	if ( $site_cs === 'dark' ) {
		$rerooted = reroot_scope( $css, $dark );
	} elseif ( $site_cs === 'light' ) {
		$rerooted = reroot_scope( $css, $light );
	} elseif ( reroot_scope( $css, array_merge( $light, $dark ) ) === $css ) {
		$rerooted = $css;
	} else {
		$imports  = leading_imports( $css );
		$rules    = substr( $css, strlen( $imports ) );
		$rerooted = $imports
			. '@media not all and (prefers-color-scheme: dark){' . reroot_scope( $rules, $light ) . '}'
			. '@media (prefers-color-scheme: dark){' . reroot_scope( $rules, $dark ) . '}';
	}

	if ( $rerooted === $css ) {
		return $css;
	}
	return $rerooted . "\n" . $css;
}

/**
 * The CSS printed after the theme's own: AWT Settings → Custom CSS, plus
 * whatever the `awt_custom_css` filter adds to it.
 *
 * The front end prints it at the end of the head and the editor canvas
 * re-roots it (`editor_custom_css()`), so CSS added through the filter is
 * handled exactly like the owner's. A plugin that adds token overrides
 * should put them before the owner's CSS, so the owner's still wins. AWT
 * Premium's brand colors do.
 */
function custom_css(): string {
	$css = function_exists( '\\AWT\\Theme\\Settings\\get' ) ? (string) \AWT\Theme\Settings\get( 'customCss' ) : '';
	return (string) apply_filters( 'awt_custom_css', $css );
}

/**
 * Palette colors that follow the light or dark theme they sit in.
 *
 * `theme.json` holds the palette as Carbon White's hex values, so the block
 * color picker has real colors to show and the editor's contrast checks have
 * numbers to measure. WordPress prints them once, on `:root`, and the classes
 * it gives a picked color (`.has-text-secondary-color` and the like) read
 * them from there. Nothing redefined them, so a picked color kept its light
 * value on a dark page and inside a dark section: "Text secondary" measured
 * 2.32:1 on #161616, and a "Layer 01" box kept its light grey under light
 * text, 1.00:1 (awt-workspace #24, 2026-10-07).
 *
 * This points each palette color at its Carbon token instead
 * (`--wp--preset--color--text-secondary: var(--cds-text-secondary)`). It has
 * to be declared on the scope classes, where the tokens live: a custom
 * property's `var()` resolves on the element that declares it, and `:root`
 * has no color tokens at all, so declaring it there would empty every picked
 * color. Putting `var()` in `theme.json` itself does exactly that, which is
 * why the hex values stay.
 *
 * A color is left alone, keeping its fixed value, when:
 *
 * - its Carbon token is missing in any of the four scopes, so the result
 *   could never be empty;
 * - the site owner changed it in the Site Editor (Styles → Colors). That
 *   value is printed on `:root` too, and the scope classes would hide it;
 * - Custom CSS, or WordPress's Additional CSS, sets it. Those rules are
 *   usually written on `:root` or `body` and would lose the same way.
 *
 * AWT Premium's brand colors set the tokens, not the palette, so palette
 * colors follow them in both schemes with no help from here.
 *
 * With it, the three cases above measure 10.59:1, 13.76:1 and 10.59:1.
 *
 * @return string[] Slugs of the palette colors that follow.
 */
function palette_scope_slugs(): array {
	$resolved = DesignSystem\Registry::get_active()->get_resolved_palette();
	if ( empty( $resolved ) ) {
		return array();
	}

	$theme_data = \WP_Theme_JSON_Resolver::get_theme_data()->get_settings();
	$palette    = $theme_data['color']['palette']['theme'] ?? array();

	// The same palette after the owner's Site Editor edits are merged in.
	$merged = array();
	foreach ( (array) wp_get_global_settings( array( 'color', 'palette', 'theme' ) ) as $entry ) {
		if ( isset( $entry['slug'], $entry['color'] ) ) {
			$merged[ $entry['slug'] ] = strtolower( (string) $entry['color'] );
		}
	}

	$owner_css = custom_css() . "\n" . wp_get_custom_css();

	$out = array();
	foreach ( (array) $palette as $entry ) {
		$slug = (string) ( $entry['slug'] ?? '' );
		if ( ! preg_match( '/^[a-z0-9-]+$/', $slug ) ) {
			continue;
		}
		foreach ( array( 'white', 'g10', 'g90', 'g100' ) as $scope ) {
			if ( ! isset( $resolved[ $scope ][ $slug ] ) ) {
				continue 2;
			}
		}
		if ( isset( $merged[ $slug ] ) && strtolower( (string) ( $entry['color'] ?? '' ) ) !== $merged[ $slug ] ) {
			continue;
		}
		if ( preg_match( '/--wp--preset--color--' . preg_quote( $slug, '/' ) . '\s*:/', $owner_css ) ) {
			continue;
		}
		$out[] = $slug;
	}
	return $out;
}

/**
 * The declarations that point those palette colors at their tokens.
 *
 * @return string Declarations, e.g. `--wp--preset--color--text-secondary:var(--cds-text-secondary);`, or ''.
 */
function palette_scope_declarations(): string {
	$out = '';
	foreach ( palette_scope_slugs() as $slug ) {
		$out .= '--wp--preset--color--' . $slug . ':var(--cds-' . $slug . ');';
	}
	return $out;
}

/**
 * The palette rule for the front end: one block on the four scope classes,
 * which is where the page and every themed section get their tokens.
 */
function palette_scope_css(): string {
	$declarations = palette_scope_declarations();
	return $declarations === '' ? '' : '.cds--white,.cds--g10,.cds--g90,.cds--g100{' . $declarations . '}';
}

/**
 * The palette rule for the editor canvas.
 *
 * The canvas body carries no scope class; it gets the site's tokens on
 * `body.editor-styles-wrapper` from `editor_scope_css()`. So the rule goes on
 * that body as well as on the scope classes, which themed sections in the
 * canvas do carry. Without the body selector a dark canvas still previewed
 * "Text secondary" at 2.32:1 (measured 2026-10-07).
 *
 * It is the same for both schemes, because `var()` resolves on the canvas body
 * against whichever tokens are there. That is also why it stays a separate
 * entry from `editor_scope_css()`: AWT Premium's light/dark switch in the
 * editor swaps that entry by its exact text, and has nothing to swap here.
 */
function editor_palette_scope_css(): string {
	$declarations = palette_scope_declarations();
	return $declarations === '' ? '' : 'body.editor-styles-wrapper,.cds--white,.cds--g10,.cds--g90,.cds--g100{' . $declarations . '}';
}

/**
 * Default scheme + honor-system-preference + allow-visitor-override flags.
 *
 * @return array{default: string, honorSystemPreference: bool, allowVisitorOverride: bool}
 */
function color_scheme_settings(): array {
	$settings = ui_shell_settings();
	$cs       = $settings['colorScheme'] ?? array();
	$default  = ( $cs['default'] ?? 'light' ) === 'dark' ? 'dark' : 'light';
	$honor    = ! isset( $cs['honorSystemPreference'] ) || ! empty( $cs['honorSystemPreference'] );
	$allow    = ! isset( $cs['allowVisitorOverride'] ) || ! empty( $cs['allowVisitorOverride'] );

	// AWT Settings → Carbon → Site appearance overrides the theme.json default.
	// 'light' / 'dark' PIN the site's active scheme: the pin must win over the
	// visitor's system preference AND any stored visitor-toggle cookie, so we
	// force BOTH honorSystemPreference and allowVisitorOverride off. (Leaving
	// allowVisitorOverride on let a stale `awt_color_scheme` cookie flip the
	// page back in the pre-paint script — so "Always dark" appeared to do
	// nothing for anyone who'd ever used the toggle.) With override off, the
	// color-scheme toggle block also self-removes, which is correct: a manual
	// toggle is meaningless when the admin has forced the scheme. 'default'
	// leaves theme.json behavior intact.
	$site = function_exists( '\\AWT\\Theme\\Settings\\get' )
		? (string) ( \AWT\Theme\Settings\get( 'site.colorScheme' ) ?? 'default' )
		: 'default';
	if ( $site === 'light' || $site === 'dark' ) {
		$default = $site;
		$honor   = false;
		$allow   = false;
	}

	$resolved = array(
		'default'               => $default,
		'honorSystemPreference' => $honor,
		'allowVisitorOverride'  => $allow,
	);

	/**
	 * Filters how the page picks its colour scheme, for this request.
	 *
	 * Everything on the front end that decides light or dark reads this: the
	 * pre-paint script, the server's guess at the body's scope class, and
	 * whether the colour-scheme toggle shows.
	 *
	 * @param array{default: string, honorSystemPreference: bool, allowVisitorOverride: bool} $resolved
	 */
	$filtered = apply_filters( 'awt_color_scheme_settings', $resolved );
	if ( ! is_array( $filtered ) ) {
		return $resolved;
	}

	return array(
		'default'               => ( $filtered['default'] ?? $default ) === 'dark' ? 'dark' : 'light',
		'honorSystemPreference' => (bool) ( $filtered['honorSystemPreference'] ?? $honor ),
		'allowVisitorOverride'  => (bool) ( $filtered['allowVisitorOverride'] ?? $allow ),
	);
}

/**
 * The colour schemes visitors can see the site in.
 *
 * Both when the page follows the visitor's system setting or offers the
 * toggle, else only the site's own. The editor's contrast checks judge a
 * block in each of these (AWT Blocks reads it through `awtEditorData`).
 *
 * @return string[] 'light' and/or 'dark'.
 */
function visitor_schemes(): array {
	$settings = color_scheme_settings();
	if ( $settings['honorSystemPreference'] || $settings['allowVisitorOverride'] ) {
		return array( 'light', 'dark' );
	}
	return array( $settings['default'] );
}

/**
 * Used by awt/color-scheme-toggle's render.php to decide whether to self-remove.
 */
function color_scheme_allow_visitor_override(): bool {
	return (bool) color_scheme_settings()['allowVisitorOverride'];
}

/**
 * Resolve the active scheme (light/dark) for the current request from the
 * cookie when the visitor has set one. Returns the site default otherwise.
 * Used only as the server-side best guess; the pre-paint script reconciles on
 * the client before first paint.
 *
 * @return string 'light' | 'dark'
 */
function active_scheme_server_guess(): string {
	$settings      = color_scheme_settings();
	$cookie_scheme = isset( $_COOKIE['awt_color_scheme'] )
		? sanitize_key( wp_unslash( $_COOKIE['awt_color_scheme'] ) )
		: '';
	if ( $settings['allowVisitorOverride']
		&& in_array( $cookie_scheme, array( 'light', 'dark' ), true )
	) {
		return $cookie_scheme;
	}
	return $settings['default'];
}

/**
 * The colour scheme the editor canvas should preview, for this author.
 *
 * The canvas is a preview of the page, so it has to answer the same question
 * the page answers for the person looking at it — and the site is allowed to
 * give three different answers:
 *
 * 1. The site pins light or dark for everyone. The canvas takes that.
 * 2. The site follows each visitor, and this author has chosen one with the
 *    site's own toggle. The choice is a cookie on the site's domain with
 *    `Path=/`, so an admin request carries it, and the canvas takes it.
 * 3. Neither. The canvas follows the desktop, through `prefers-color-scheme`,
 *    which is what the page would do for this person too.
 *
 * Only the first and third were read before, so an author who had set the
 * site to light while their desktop was dark authored in dark against a light
 * site — two preferences, and the editor honoured the wrong one.
 *
 * `auto` is a real value of that cookie and means "follow the desktop", so it
 * resolves to the third case rather than to a scheme.
 *
 * @return string 'light', 'dark', or 'default' for "follow the desktop".
 */
function editor_scheme(): string {
	$site = function_exists( '\\AWT\\Theme\\Settings\\get' )
		? (string) \AWT\Theme\Settings\get( 'site.colorScheme' )
		: 'default';

	if ( 'light' === $site || 'dark' === $site ) {
		return $site;
	}

	$cookie = isset( $_COOKIE['awt_color_scheme'] )
		? sanitize_key( wp_unslash( $_COOKIE['awt_color_scheme'] ) )
		: '';

	if ( color_scheme_settings()['allowVisitorOverride']
		&& in_array( $cookie, array( 'light', 'dark' ), true )
	) {
		return $cookie;
	}

	return 'default';
}

add_action(
	'after_setup_theme',
	static function (): void {
		add_theme_support( 'wp-block-styles' );
		add_theme_support( 'editor-styles' );
		add_theme_support( 'responsive-embeds' );
		add_theme_support( 'html5', array( 'search-form', 'comment-form', 'comment-list', 'gallery', 'caption', 'style', 'script' ) );
		add_theme_support( 'title-tag' );

		// Suppress WordPress core's auto-injected block-template skip-link.
		// WP 6.4+ adds a JS-generated `<a class="skip-link" id="wp-skip-link">`
		// at wp_footer for every block theme. AWT ships its own canonical
		// skip-link block (`awt/skip-link`) in default header.html and in
		// every header preset, so WP's injection produces a duplicate —
		// two skip-to-content announcements for screen-reader users.
		//
		// WP's function tries to be smart by checking the template content
		// for `<a class="skip-link screen-reader-text"` and skipping if
		// it's already there. Our skip-link uses Carbon's `cds--skip-to-content`
		// class instead, so WP's check doesn't recognize it. Cleanest path
		// is to remove the action entirely.
		//
		// Both function names handled: current is wp_enqueue_block_template_skip_link
		// (WP 6.4+); the_block_template_skip_link is the older name we may
		// see in older installs.
		remove_action( 'wp_footer', 'wp_enqueue_block_template_skip_link' );
		remove_action( 'wp_footer', 'the_block_template_skip_link' );

		// Load the same Carbon foundation + AWT theme overrides into the
		// block-editor canvas as the front-end uses. Without this, each block's
		// edit.js preview drifts from the rendered output (Carbon classes apply
		// no styles in the editor, so blocks fall back to whatever inline styles
		// the edit.js authored). With this, the editor iframe and front-end
		// share a single CSS source of truth — buttons/radios/tags/accordions
		// look the same in both contexts.
		add_editor_style(
			array(
				'assets/css/foundation.min.css',
				'assets/css/theme.min.css',
				// Baseline only. Mirrors Carbon's `.cds--white` declarations
				// onto `body.editor-styles-wrapper` so Carbon variables
				// resolve in the editor iframe without depending on a runtime
				// body-class injection (which is racy with the iframe's async
				// mount). The site's ACTUAL scope is layered over this by
				// `editor_scope_css()` further down; this file is what remains
				// if that cannot read the scope block.
				'assets/css/editor-scope.min.css',
			)
		);
	}
);

/**
 * Register AWT pattern categories so theme-provided patterns surface under a
 * dedicated heading in the editor's pattern inserter.
 */
add_action(
	'init',
	static function (): void {
		if ( ! function_exists( 'register_block_pattern_category' ) ) {
			return;
		}
		register_block_pattern_category(
			'awt-theme-section',
			array( 'label' => __( 'AWT: Sections', 'awt' ) )
		);
	}
);

/**
 * Dev-only pattern cache invalidation.
 *
 * `WP_Theme::get_block_patterns()` caches the patterns/ directory scan results
 * across requests (see WP core wp-includes/block-patterns.php). When a new
 * pattern file is added to /patterns/, the cache survives and WP keeps serving
 * the old list — new patterns never appear in the inserter until the cache is
 * manually invalidated.
 *
 * In production this is the right behavior (theme distribution is stable).
 * In development it's a constant friction point. We invalidate the cache on
 * every page load when WP_DEBUG is on, which mirrors the modify-and-reload
 * workflow expected during theme development.
 *
 * Cost: one extra filesystem stat per request (the cache rebuild). Negligible.
 */
add_action(
	'init',
	static function (): void {
		if ( ! defined( 'WP_DEBUG' ) || ! WP_DEBUG ) {
			return;
		}
		$theme = wp_get_theme();
		if ( $theme && method_exists( $theme, 'delete_pattern_cache' ) ) {
			$theme->delete_pattern_cache();
		}
	}
);

/**
 * Apply the active Carbon scope class to <body> based on the server-side guess.
 * The pre-paint script may swap it client-side before first paint.
 *
 * Also carries the link-underline classes (AWT Settings → Links), which the
 * D6 rules in `theme.css` key off region by region, and the button focus class
 * (AWT Settings → Focus), which D2 keys off.
 */
add_filter(
	'body_class',
	static function ( array $classes ): array {
		$scopes    = theme_scopes();
		$active    = active_scheme_server_guess();
		$variant   = $active === 'dark' ? $scopes['dark'] : $scopes['light'];
		$classes[] = 'cds--' . $variant;
		if ( function_exists( '\\AWT\\Theme\\Settings\\link_underline_body_classes' ) ) {
			$classes = array_merge( $classes, \AWT\Theme\Settings\link_underline_body_classes() );
		}
		if ( function_exists( '\\AWT\\Theme\\Settings\\button_focus_body_classes' ) ) {
			$classes = array_merge( $classes, \AWT\Theme\Settings\button_focus_body_classes() );
		}
		if ( function_exists( '\\AWT\\Theme\\Settings\\form_text_body_classes' ) ) {
			$classes = array_merge( $classes, \AWT\Theme\Settings\form_text_body_classes() );
		}
		return $classes;
	}
);

/**
 * Block-editor iframe <body> needs the scope class too.
 */
add_filter(
	'admin_body_class',
	static function ( string $classes ): string {
		$scopes = theme_scopes();
		return trim( $classes . ' cds--' . $scopes['light'] );
	}
);

/**
 * Retitle the default page template "Pages" → "Page" so the editor's Template
 * picker reads as a set of single-page choices: "Page" (default, shows the
 * title) and "Page without title".
 */
add_filter(
	'default_template_types',
	static function ( array $types ): array {
		if ( isset( $types['page'] ) ) {
			$types['page']['title'] = _x( 'Page', 'template name', 'awt' );
		}
		return $types;
	}
);

/**
 * "Header color" setting (AWT Settings → Carbon → Header color). When pinned to
 * light or dark, force the active variation's corresponding Carbon scope class
 * onto the `.cds--header` wrapper. That locally redefines --cds-* for the header
 * subtree, so the header keeps its chosen appearance regardless of the page
 * scope (the color-scheme toggle only swaps the <body> class, never the header).
 *
 * Any scope class ALREADY on the header is stripped first. Adding without
 * stripping is not enough: the four scope classes carry equal specificity, so
 * the winner is whichever Carbon defines last in the stylesheet (g100), not
 * whichever we inject. A header that had picked up `cds--g100` by hand in the
 * Site Editor therefore stayed dark under every one of the three choices, with
 * no hint why (2026-08-06, found on the marketing site). Pinning is the
 * authoritative answer to "what color is the header" — it replaces, not adds.
 *
 * 'default' is still a no-op: it means "we don't manage the header's scope", so
 * a scope class set deliberately in the Site Editor survives. The setting's
 * help text says so.
 */
add_filter(
	'render_block',
	static function ( string $html, array $block ): string {
		$class = (string) ( $block['attrs']['className'] ?? '' );
		// Only the header wrapper (class token `cds--header`), not its
		// `cds--header__*` sub-elements or any other block.
		if ( ! in_array( 'cds--header', preg_split( '/\s+/', trim( $class ) ), true ) ) {
			return $html;
		}

		$scheme = '';
		if ( function_exists( '\\AWT\\Theme\\Settings\\get' ) ) {
			$scheme = (string) ( \AWT\Theme\Settings\get( 'header.colorScheme' ) ?? 'default' );
		}
		if ( $scheme !== 'light' && $scheme !== 'dark' ) {
			return $html;
		}

		$scopes      = theme_scopes();
		$scope_class = 'cds--' . ( $scheme === 'dark' ? $scopes['dark'] : $scopes['light'] );

		// Rewrite the first <header …> tag's class list: drop every Carbon scope
		// class already there, then add ours. Token-wise, so `cds--g10` never
		// half-matches `cds--g100`.
		return (string) preg_replace_callback(
			'/(<header\b[^>]*\bclass=")([^"]*)(")/',
			static function ( array $m ) use ( $scope_class ): string {
				$tokens = preg_split( '/\s+/', trim( $m[2] ), -1, PREG_SPLIT_NO_EMPTY );
				$tokens = array_values(
					array_filter(
						is_array( $tokens ) ? $tokens : array(),
						static fn( string $t ): bool => ! in_array(
							$t,
							array( 'cds--white', 'cds--g10', 'cds--g90', 'cds--g100' ),
							true
						)
					)
				);
				array_unshift( $tokens, $scope_class );
				return $m[1] . implode( ' ', $tokens ) . $m[3];
			},
			$html,
			1
		);
	},
	10,
	2
);

/**
 * The Site Logo block with the light-mode and dark-mode logos from AWT
 * Settings → Identity.
 *
 * Only `awt/header-brand` used those two logos, so a Site Logo in a hero or a
 * footer showed the one WordPress logo in both modes, and a logo drawn for a
 * dark background lost its letters on a light page (clsdir.com, 2026-09-27).
 * With both logos set and different, the block's image is printed twice, once
 * per logo, and theme.css shows the one that suits the nearest scope. Its link,
 * alt text and width stay as the block has them. The logo files carry no
 * srcset of their own, so the attachment's srcset, sizes and height go.
 *
 * Nothing changes when either logo is empty, when they are the same, or when
 * the block has no image. The editor draws this block itself and keeps showing
 * the WordPress logo.
 *
 * @param string $html The Site Logo block's markup.
 * @param string $light Light-mode logo URL.
 * @param string $dark  Dark-mode logo URL.
 */
function site_logo_dual( string $html, string $light, string $dark ): string {
	if ( $light === '' || $dark === '' || $light === $dark || ! preg_match( '/<img\b[^>]*>/i', $html, $m ) ) {
		return $html;
	}

	$variant = static function ( string $img, string $src, string $modifier ): string {
		$tags = new \WP_HTML_Tag_Processor( $img );
		if ( ! $tags->next_tag( 'img' ) ) {
			return $img;
		}
		$tags->set_attribute( 'src', $src );
		$tags->remove_attribute( 'srcset' );
		$tags->remove_attribute( 'sizes' );
		$tags->remove_attribute( 'height' );
		$tags->add_class( 'awt-logo--' . $modifier );
		return $tags->get_updated_html();
	};

	$pair = $variant( $m[0], $light, 'light' ) . $variant( $m[0], $dark, 'dark' );
	$pos  = strpos( $html, $m[0] );
	return substr_replace( $html, $pair, (int) $pos, strlen( $m[0] ) );
}

add_filter(
	'render_block_core/site-logo',
	static function ( string $html ): string {
		if ( ! function_exists( '\\AWT\\Theme\\Settings\\get' ) ) {
			return $html;
		}
		return site_logo_dual(
			$html,
			(string) \AWT\Theme\Settings\get( 'identity.logoUrl' ),
			(string) \AWT\Theme\Settings\get( 'identity.logoUrlDark' )
		);
	}
);

/**
 * Stylesheet enqueue for front-end + block-editor iframe.
 *
 * Stage 1 still ships the pre-built Carbon CSS in full. CSS tree-shaking
 * (§6 phase-1 spec) is tracked work; until then both contexts get the full
 * bundle so editor and front-end visuals match.
 */
// NOTE: Carbon + theme CSS is intentionally NOT loaded via `enqueue_block_assets`.
// That hook injects styles into the block editor's MAIN document (chrome), not
// just the canvas iframe, so Carbon's `body`/reset rules (line-height, etc.)
// would override WordPress's own admin/editor UI — a regression users see as
// "everything in wp-admin got a tighter line-height." The two contexts we
// actually want are covered without touching the editor chrome:
// • Front end      → the `wp_enqueue_scripts` enqueue below.
// • Editor CANVAS  → `add_editor_style()` (see after_setup_theme above), the
// WP-canonical mechanism that scopes styles to the iframe.
// Never reintroduce an `enqueue_block_assets` / `admin_enqueue_scripts` load of
// the full Carbon/theme bundle — keep our CSS off WordPress-supplied UI.

// Inline per-block styles into the document instead of loading each as a
// render-blocking request. WordPress inlines block styles that carry a
// 'path' (block.json styles do) up to this byte budget; the default 20 KB
// covers only 2-3 AWT blocks. 150 KB raw (~20 KB gz inside the HTML)
// inlines every block on a typical page — Lighthouse showed the request
// chain of separate per-block stylesheets was the main LCP cost on
// HTTP/1.1 hosts.
add_filter(
	'styles_inline_size_limit',
	static fn(): int => 150000
);

/**
 * The typography size scale, as CSS.
 *
 * AWT Settings → Typography offers Compact, Default and Comfortable. The
 * setting was being stored and sanitized and shown as a chosen radio, and
 * then nothing rendered it: no rule existed anywhere that read it, so the
 * three choices all looked the same on the page.
 *
 * It lands on the root element, because every Carbon size — including the
 * line heights — is expressed in rem, so scaling the root scales the whole
 * type system proportionally rather than one heading at a time.
 *
 * @return string CSS, or an empty string at the default scale.
 */
function type_scale_css(): string {
	if ( ! function_exists( '\\AWT\\Theme\\Settings\\get' ) ) {
		return '';
	}

	$scale = (float) \AWT\Theme\Settings\get( 'typography.sizeScale' );
	if ( $scale <= 0 || abs( $scale - 1.0 ) < 0.0001 ) {
		return '';
	}

	return sprintf( 'html{font-size:calc(100%% * %s)}', rtrim( rtrim( number_format( $scale, 4, '.', '' ), '0' ), '.' ) );
}

/**
 * The slug a font preset reference names, or '' for anything else.
 *
 * Styles saves `var:preset|font-family|slug`; theme.json writes the var().
 *
 * @param string $value A fontFamily value from Styles or theme.json.
 * @return string The preset's slug, or ''.
 */
function font_preset_slug( string $value ): string {
	$value = trim( $value );
	if ( preg_match( '/^var:preset\|font-family\|([a-z0-9-]+)$/i', $value, $m )
		|| preg_match( '/^var\(\s*--wp--preset--font-family--([a-z0-9-]+)\s*\)$/i', $value, $m ) ) {
		return strtolower( $m[1] );
	}
	return '';
}

/**
 * The address of a font family's regular face: upright, weight 400 (or a
 * variable face whose range holds 400), else its first upright face.
 *
 * @param array $faces A font family's fontFace entries.
 * @return string An http(s) address, or '' when there is none.
 */
function regular_face_url( array $faces ): string {
	$pick = null;
	foreach ( $faces as $face ) {
		if ( ! is_array( $face ) || 'italic' === strtolower( (string) ( $face['fontStyle'] ?? 'normal' ) ) ) {
			continue;
		}
		$pick    = $pick ?? $face;
		$weights = array_map( 'intval', preg_split( '/\s+/', trim( (string) ( $face['fontWeight'] ?? '400' ) ) ) );
		$has_400 = 1 === count( $weights ) ? 400 === $weights[0] : ( $weights[0] <= 400 && 400 <= end( $weights ) );
		if ( $has_400 ) {
			$pick = $face;
			break;
		}
	}
	if ( null === $pick ) {
		return '';
	}

	$sources = (array) ( $pick['src'] ?? array() );
	usort( $sources, static fn( $a, $b ): int => (int) str_ends_with( strtok( (string) $b, '?' ), '.woff2' ) - (int) str_ends_with( strtok( (string) $a, '?' ), '.woff2' ) );
	$url = (string) ( $sources[0] ?? '' );
	if ( str_starts_with( $url, 'file:./' ) ) {
		$url = get_theme_file_uri( substr( $url, 7 ) );
	}
	return preg_match( '#^https?://#i', $url ) ? $url : '';
}

/**
 * Ask for the fonts chosen in Styles at the top of the page.
 *
 * A browser only learns it needs a font after it has read the stylesheets
 * and laid out text in it. A font chosen in Styles therefore started
 * downloading late, and a page drawn before it arrived showed its text in a
 * fallback font first and then changed. A preload starts the download with
 * the stylesheets instead. It covers the regular face of the text font, and
 * of the headings font when that is a different one. A site that kept IBM
 * Plex gets nothing new.
 */
function styles_font_preloads(): void {
	$families = array();
	foreach ( (array) wp_get_global_settings( array( 'typography', 'fontFamilies' ) ) as $origin ) {
		foreach ( (array) $origin as $family ) {
			if ( isset( $family['slug'] ) ) {
				$families[ (string) $family['slug'] ] = $family;
			}
		}
	}

	$styles = (array) wp_get_global_styles();
	$chosen = array(
		array( $styles['typography']['fontFamily'] ?? '', 'plex-sans' ),
		array( $styles['elements']['heading']['typography']['fontFamily'] ?? '', '' ),
	);
	$urls   = array();
	foreach ( $chosen as list( $value, $default ) ) {
		$slug = is_string( $value ) ? font_preset_slug( $value ) : '';
		if ( '' === $slug || $default === $slug || empty( $families[ $slug ]['fontFace'] ) ) {
			continue;
		}
		$url = regular_face_url( (array) $families[ $slug ]['fontFace'] );
		if ( '' !== $url ) {
			$urls[ $url ] = true;
		}
	}

	foreach ( array_keys( $urls ) as $url ) {
		printf(
			'<link rel="preload" href="%s" as="font"%s crossorigin />' . "\n",
			esc_url( $url ),
			str_ends_with( strtok( $url, '?' ), '.woff2' ) ? ' type="font/woff2"' : ''
		);
	}
}
add_action( 'wp_head', __NAMESPACE__ . '\\styles_font_preloads', 1 );

/**
 * The fonts chosen in Styles (Editor → Styles → Typography), as CSS.
 *
 * WordPress prints those choices as `body { font-family }` and element rules
 * such as `h1, h2, h3, h4, h5, h6 { font-family }`, before the theme's
 * stylesheets. The foundation then sets the body font, and Carbon's reset sets
 * `font-family: inherit` on nearly every element, at the same weight and
 * later, so no choice ever reached the page (awt-theme #3). This hands them
 * back:
 *
 * - The text font becomes --awt-font-sans, the headings font
 *   --awt-font-headings and the Code block's font --awt-font-mono, so the
 *   Carbon components and all code follow too, not only what WordPress names.
 *   (A Code block font already reached Code blocks; this carries it to inline
 *   code and the Code snippet block.)
 * - Every other element choice (one heading level, links, buttons, captions,
 *   citations, form fields) is printed again with WordPress's own selector,
 *   after the theme's stylesheet and before Custom CSS.
 *
 * A preset is written out as its stack, not as var(): the IBM Plex presets
 * read these same variables (theme.css), so `--awt-font-sans:
 * var(--wp--preset--font-family--plex-sans)` would be a cycle and resolve to
 * nothing. Text set to IBM Plex Sans and code set to IBM Plex Mono, the
 * theme's own defaults, print nothing, so a site that has not chosen a font
 * gets no new CSS.
 *
 * @return string CSS, or an empty string when no font was chosen.
 */
function styles_font_css(): string {
	if ( ! class_exists( 'WP_Theme_JSON' ) ) {
		return '';
	}

	$stacks = array();
	foreach ( (array) wp_get_global_settings( array( 'typography', 'fontFamilies' ) ) as $origin ) {
		foreach ( (array) $origin as $family ) {
			if ( isset( $family['slug'], $family['fontFamily'] ) ) {
				$stacks[ (string) $family['slug'] ] = (string) $family['fontFamily'];
			}
		}
	}

	$slug_of  = static fn( string $value ): string => font_preset_slug( $value );
	$stack_of = static function ( $value ) use ( $stacks, $slug_of ): string {
		if ( ! is_string( $value ) || '' === trim( $value ) ) {
			return '';
		}
		$slug  = $slug_of( trim( $value ) );
		$stack = '' !== $slug ? ( $stacks[ $slug ] ?? '' ) : trim( $value );
		// A keyword is not a font choice: WordPress's own defaults give buttons
		// `inherit`, and printing it again would move it past the theme's CSS.
		if ( preg_match( '/^(inherit|initial|unset|revert|revert-layer)$/i', $stack ) ) {
			return '';
		}
		// Nothing that could close the declaration or the <style> it sits in.
		return preg_match( '/[;{}<>\\\\]/', $stack ) ? '' : $stack;
	};

	$styles = (array) wp_get_global_styles();
	$vars   = '';
	$rules  = '';

	// The text font, and the Code block's font for all code. Each one's own
	// IBM Plex default prints nothing.
	$picks = array(
		'sans' => array( $styles['typography']['fontFamily'] ?? '', 'plex-sans' ),
		'mono' => array( $styles['blocks']['core/code']['typography']['fontFamily'] ?? '', 'plex-mono' ),
	);
	foreach ( $picks as $name => list( $value, $default ) ) {
		if ( ! is_string( $value ) || $default === $slug_of( trim( $value ) ) ) {
			continue;
		}
		$stack = $stack_of( $value );
		if ( '' !== $stack ) {
			$vars .= '--awt-font-' . $name . ':' . $stack . ';';
		}
	}

	foreach ( \WP_Theme_JSON::ELEMENTS as $element => $selector ) {
		$stack = $stack_of( $styles['elements'][ $element ]['typography']['fontFamily'] ?? '' );
		if ( '' === $stack ) {
			continue;
		}
		if ( 'heading' === $element ) {
			$vars .= '--awt-font-headings:' . $stack . ';';
		} else {
			$rules .= $selector . '{font-family:' . $stack . '}';
		}
	}

	return ( '' !== $vars ? ':root{' . $vars . '}' : '' ) . $rules;
}

/**
 * "Header width" setting (AWT Settings → Appearance → Header). Off by default:
 * Carbon's UI Shell header is `position: fixed; inset-inline: 0`, so it spans
 * the screen and its contents sit at the two edges.
 *
 * On, the bar still spans the screen — the background and the bottom rule are
 * full-bleed — and only its CONTENTS are pulled in, to the same width the page
 * content uses, so the logo lines up with the text below it on a wide screen.
 * That is what ibm.com does: its masthead host is full width and the row
 * inside it is capped at the grid width and centred.
 *
 * One padding declaration does it, and the `max()` keeps it self-limiting:
 * below the content width the padding is zero, so no breakpoint is involved
 * and the collapsed (hamburger) header is untouched.
 *
 * It does need one thing on the JavaScript side. `fitHeader()` in header-nav's
 * view.js decides whether the menu still fits by comparing `scrollWidth` with
 * `clientWidth`, and on a box that overflows visibly `scrollWidth` counts only
 * content that escapes the PADDING box — so a contained header reported no
 * overflow at all while its menu spilled into the gutter. That measurement is
 * taken under `overflow: hidden` for this reason.
 *
 * @return string CSS, or an empty string when the header spans the screen.
 */
function header_contain_css(): string {
	if ( ! function_exists( '\\AWT\\Theme\\Settings\\get' ) ) {
		return '';
	}
	if ( ! \AWT\Theme\Settings\get( 'header.containWidth' ) ) {
		return '';
	}

	// `100%` is the header's own containing block: the viewport while it is
	// fixed, the canvas while it is not. The fallback matches the width map in
	// the Section block, so a theme.json without a contentSize still lands on
	// the same number.
	//
	// `!important` because the header template part is a group block with its
	// padding set to zero, and a block's spacing lands in the tag's own `style`
	// attribute — which no stylesheet can outrank. Without it the rule is in
	// the cascade and loses silently, which is exactly how it first read.
	return '.cds--header{padding-inline:max(0px,(100% - var(--wp--style--global--content-size,66rem))/2) !important}';
}

/*
 * Four lines core prints in every page's head that say nothing to a reader.
 *
 * The version number is the one with a cost: it tells anyone scanning which
 * WordPress a site is on, which is the first thing a scan for known holes looks
 * for. It is not a secret and not a defence — but there is no reason to publish
 * it, and none of these four is anything a visitor or a search engine uses.
 *
 * The other three are the "Really Simple Discovery" pointer to `xmlrpc.php`
 * (the remote-publishing interface, which few sites now use), and the two
 * oEmbed links, which let another WordPress site turn a pasted link to this one
 * into a preview card. That last one is a real if narrow feature, so it is on
 * its own filter: `add_filter( 'awt_oembed_discovery', '__return_true' )` in a
 * child theme or a one-line plugin brings the cards back.
 *
 * A site with comments switched off also stops advertising a comments feed —
 * `feed_links_extra()` prints one whatever the setting says, and a feed of
 * comments nobody can leave is a dead link in every reader.
 */
remove_action( 'wp_head', 'wp_generator' );
remove_action( 'wp_head', 'rsd_link' );

if ( ! apply_filters( 'awt_oembed_discovery', false ) ) {
	remove_action( 'wp_head', 'wp_oembed_add_discovery_links' );
}

add_filter(
	'feed_links_show_comments_feed',
	static function ( bool $show ): bool {
		return $show && 'open' === get_default_comment_status();
	}
);

/*
 * WordPress's emoji fallback, off on the front end.
 *
 * Core ships a script that tests what the browser can draw and, on the ones
 * that fall short, swaps every emoji in the page for an image from a CDN. It
 * costs 3.3 KB of JavaScript and a small stylesheet on every view, and the
 * browsers it rescues have not been in use for years — the font handles emoji
 * on every platform AWT supports.
 *
 * The admin keeps it. That is WordPress's own screen, not ours to thin out,
 * and the same rule that keeps Carbon's CSS off wp-admin applies here.
 */
remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
remove_action( 'wp_enqueue_scripts', 'wp_enqueue_emoji_styles' );
remove_action( 'wp_print_styles', 'print_emoji_styles' );
remove_action( 'embed_head', 'print_emoji_detection_script' );
remove_action( 'enqueue_embed_scripts', 'wp_enqueue_emoji_styles' );

add_action(
	'wp_enqueue_scripts',
	static function (): void {
		$carbon_path = get_template_directory() . '/assets/css/foundation.min.css';
		$theme_path  = get_template_directory() . '/assets/css/theme.min.css';

		wp_enqueue_style( 'awt-theme-carbon', get_template_directory_uri() . '/assets/css/foundation.min.css', array(), (string) filemtime( $carbon_path ) );
		wp_enqueue_style( 'awt-theme', get_template_directory_uri() . '/assets/css/theme.min.css', array( 'awt-theme-carbon' ), (string) filemtime( $theme_path ) );

		// Palette colors follow the light or dark scope they sit in.
		$palette_css = palette_scope_css();
		if ( $palette_css !== '' ) {
			wp_add_inline_style( 'awt-theme-carbon', $palette_css );
		}

		$scale_css = type_scale_css();
		if ( $scale_css !== '' ) {
			wp_add_inline_style( 'awt-theme', $scale_css );
		}

		$font_css = styles_font_css();
		if ( $font_css !== '' ) {
			wp_add_inline_style( 'awt-theme', $font_css );
		}

		$contain_css = header_contain_css();
		if ( $contain_css !== '' ) {
			wp_add_inline_style( 'awt-theme', $contain_css );
		}
	}
);

/**
 * Emit the pre-paint script in <head> as the very first script so it runs
 * before paint. Reads cookie → prefers-color-scheme → site default, applies
 * the matching cds--{variant} scope class to <body>, and sets
 * data-awt-color-scheme on <html>.
 *
 * Per phase-1 spec §1 "Visitor color-scheme behavior → Performance": hand-
 * written, dependency-free, ≤ 1 KB (size enforced in CI in production builds).
 *
 * <body> does not exist yet while this runs in <head>, so the scope class is
 * applied by the companion `wp_body_open` script below — the earliest moment
 * <body> exists, and still before any content has been parsed, so before any
 * contentful paint. The DOMContentLoaded listener stays as a fallback for
 * documents that never fire `wp_body_open` (a custom template, a plugin that
 * builds its own <body>); it is idempotent, so running twice is harmless.
 */
add_action(
	'wp_head',
	static function (): void {
		$scopes = theme_scopes();
		$cs     = color_scheme_settings();
		// JSON_HEX_TAG keeps < / > out of the encoded values so nothing can
		// close the inline script element early.
		$variants = wp_json_encode( $scopes, JSON_HEX_TAG );

		$honour_pref = $cs['honorSystemPreference'] ? 'true' : 'false';
		$allow_user  = $cs['allowVisitorOverride'] ? 'true' : 'false';
		$default     = wp_json_encode( $cs['default'], JSON_HEX_TAG );

		// Pre-paint script: ≤ 1 KB minified. Inline so it executes before
		// the first stylesheet has parsed.
		echo '<script id="awt-color-scheme-prepaint">(function(){var v=' . $variants . ',H=' . $honour_pref . ',A=' . $allow_user . ',D=' . $default . ';'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- inline script: wp_json_encode( ..., JSON_HEX_TAG ) values + literal true/false strings.
		echo 'window.AWT_THEME_SCOPES=v;';
		echo 'var c="";if(A){var m=document.cookie.match(/(?:^|; )awt_color_scheme=(light|dark|auto)/);if(m){c=m[1]}}';
		echo 'var s=D;if(A&&(c==="light"||c==="dark")){s=c}else if(H){try{if(window.matchMedia&&matchMedia("(prefers-color-scheme: dark)").matches){s="dark"}}catch(e){}}';
		echo 'var html=document.documentElement;html.setAttribute("data-awt-color-scheme",s);';
		echo 'var apply=window.AWT_APPLY_SCHEME=function(){var b=document.body;if(!b){return false}["white","g10","g90","g100"].forEach(function(x){b.classList.remove("cds--"+x)});b.classList.add("cds--"+(s==="dark"?v.dark:v.light));return true};';
		echo 'if(!apply()){document.addEventListener("DOMContentLoaded",apply)}})();</script>';
	},
	0
);

/**
 * Apply the resolved Carbon scope class to <body> the instant <body> opens.
 *
 * The server renders a best-guess scope class (`active_scheme_server_guess()`),
 * which is exact whenever the visitor has an `awt_color_scheme` cookie. It
 * cannot be exact for a first-time visitor with no cookie, because
 * `prefers-color-scheme` is a client-only fact — so a visitor whose device is
 * set to dark was served the light scope and only got the dark one at
 * DOMContentLoaded, which on a throttled connection lands well after first
 * paint. That is the flash-of-wrong-theme this closes: reconciling here means
 * the correct scope is in place before any page content has been parsed, let
 * alone painted.
 *
 * Priority 0 so it runs before anything else hooked to `wp_body_open`.
 */
add_action(
	'wp_body_open',
	static function (): void {
		echo '<script id="awt-color-scheme-scope">window.AWT_APPLY_SCHEME&&window.AWT_APPLY_SCHEME();</script>';
	},
	0
);

/**
 * Keep the fixed UI shell under the WordPress admin bar, wherever the bar is.
 *
 * At 600px and below WordPress makes the admin bar `position: absolute`, so it
 * scrolls away with the page. The header is `position: fixed` and holds a 46px
 * offset for it, so once the bar had scrolled off the header floated 46px
 * below the top of the screen with page content showing through the gap. (The
 * better-known 782px line is the bar's HEIGHT, 46px below it and 32px above;
 * the position changes lower down, which is why this only shows on a phone.)
 *
 * `--awt-admin-bar-offset` is the bar's own bottom edge, never below zero —
 * the same expression whether the bar is fixed (a constant 32px or 46px) or
 * scrolling (46px, falling to 0), so neither breakpoint is written down here.
 * theme.css carries WP's two heights as fallbacks, so with no JavaScript
 * nothing changes.
 *
 * Printed only for viewers who actually see the bar, at `wp_footer` so the
 * element exists. Logged-out visitors get nothing.
 */
add_action(
	'wp_footer',
	static function (): void {
		if ( ! is_admin_bar_showing() ) {
			return;
		}
		echo '<script id="awt-admin-bar-offset">(function(){var b=document.getElementById("wpadminbar");if(!b){return}'
			. 'var r=document.documentElement,q=0;'
			. 'function set(){q=0;r.style.setProperty("--awt-admin-bar-offset",Math.max(0,b.getBoundingClientRect().bottom)+"px")}'
			. 'function go(){if(q){return}q=1;requestAnimationFrame(set)}'
			. 'set();addEventListener("scroll",go,{passive:true});addEventListener("resize",go)})();</script>';
	},
	100
);

/**
 * Front-end emission of AWT Settings → Typography size multiplier.
 *
 * Applies `font-size: calc(100% * X)` at the html root so every rem-based
 * Carbon token scales proportionally. Compact = 0.875×, Default = 1.0×,
 * Comfortable = 1.125×. Inline because it's tiny (one CSS declaration)
 * and needs to be in the cascade before Carbon's stylesheet to avoid a
 * flash of unscaled type.
 *
 * Priority 1 so it lands very early in `<head>` — even before the
 * color-scheme pre-paint script (which only sets classes, not styles).
 */
add_action(
	'wp_head',
	static function (): void {
		if ( ! function_exists( '\\AWT\\Theme\\Settings\\get' ) ) {
			return;
		}
		$scale = (float) \AWT\Theme\Settings\get( 'typography.sizeScale' );
		if ( $scale === 1.0 || $scale <= 0 ) {
			return; // Default — no override needed.
		}
		echo '<style id="awt-type-scale">html{font-size:calc(100% * ' . esc_html( (string) $scale ) . ')}</style>';
	},
	1
);

/**
 * Front-end emission of AWT Settings → Custom CSS field, with what the
 * `awt_custom_css` filter adds (`custom_css()`).
 *
 * Priority 999 so it lands at the very end of `<head>`, after every
 * other stylesheet and inline style — ensures site owner overrides win
 * the cascade fight against Carbon + theme.css without authors having
 * to write higher-specificity selectors.
 */
add_action(
	'wp_head',
	static function (): void {
		$css = custom_css();
		if ( trim( $css ) === '' ) {
			return;
		}
		// Raw output — the spec's §5 warning block puts the responsibility
		// for safe CSS on the site owner. wp_strip_all_tags would strip
		// `<` characters that are valid in CSS selectors (attribute
		// selectors, child combinators), so we don't sanitize here.
		echo '<style id="awt-custom-css">' . $css . '</style>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- deliberately raw: site-owner Custom CSS feature (capability-gated save path); see spec §5.
	},
	999
);

/*
 * Nothing here injects author-supplied code into the page. The Custom code
 * capability moved to AWT Premium: injecting arbitrary markup into the head or
 * the body is not design or presentation, which is the line the Theme
 * Directory draws for themes. See the note in inc/admin-settings-page.php.
 */

/**
 * Expose ui-shell config + active variants to the editor iframe so blocks
 * (notably awt/color-scheme-toggle) can render preview state accurately.
 */
add_filter(
	'block_editor_settings_all',
	static function ( array $settings ): array {
		$scopes     = theme_scopes();
		$existing   = $settings['styles'] ?? array();
		$existing[] = array(
			'css'            => 'body.editor-styles-wrapper { background: var(--cds-background, #fff); color: var(--cds-text-primary, #161616); }',
			'__unstableType' => 'theme',
		);

		// The site's own theme scope, so unscoped content in the canvas inherits
		// the scheme the way it does on the front end. `editor-scope.css` stays
		// as the baseline: if the scope block cannot be read this adds nothing
		// and behaviour is unchanged. Appended before the Custom CSS below, so a
		// site's own colour overrides still win.
		$scope_css = editor_scope_css();
		if ( $scope_css !== '' ) {
			$existing[] = array(
				'css'            => $scope_css,
				'__unstableType' => 'theme',
			);
		}

		// Palette colors follow the canvas scheme and themed sections, as on
		// the page. A separate entry: see editor_palette_scope_css().
		$palette_css = editor_palette_scope_css();
		if ( $palette_css !== '' ) {
			$existing[] = array(
				'css'            => $palette_css,
				'__unstableType' => 'theme',
			);
		}

		// The type scale, so the canvas is the size the page will be. The
		// editor rewrites a stylesheet's selectors to sit under
		// `.editor-styles-wrapper`, and `html` would not survive that — but
		// rem resolves against the root, so the root is what has to move.
		// `:root` is left alone by the rewrite and is the same element.
		$scale_css = type_scale_css();
		if ( $scale_css !== '' ) {
			$existing[] = array(
				'css'            => str_replace( 'html{', ':root{', $scale_css ),
				'__unstableType' => 'theme',
			);
		}

		// The fonts chosen in Styles. WordPress prints its own rules after the
		// theme's in the canvas, so they already win there; this carries the
		// font variables to the Carbon blocks, as on the page.
		$font_css = styles_font_css();
		if ( $font_css !== '' ) {
			$existing[] = array(
				'css'            => $font_css,
				'__unstableType' => 'theme',
			);
		}

		// The header width, so the Site Editor shows the header the width the
		// page will. Prefixed here rather than left to the editor's selector
		// rewrite, the same way the underline and form-text rules below are.
		$contain_css = header_contain_css();
		if ( $contain_css !== '' ) {
			$existing[] = array(
				'css'            => 'body.editor-styles-wrapper ' . $contain_css,
				'__unstableType' => 'theme',
			);
		}

		// AWT Settings → Custom CSS into the editor canvas. On the front end the
		// Custom CSS is a <style> in the head and its colour overrides are keyed
		// to the scope classes (`.cds--white` … `.cds--g100`). The canvas differs:
		// • WP's editor-style transform re-roots Carbon's own body-level token
		// defaults to `body.editor-styles-wrapper` (0,1,1), out-ranking a
		// plain `.cds--white` (0,1,0) override; and
		// • the canvas body doesn't reliably carry a `cds--*` scope class.
		// So re-target the ACTIVE scope's selectors to `body.editor-styles-wrapper`
		// (the always-present canvas root — the same selector WP uses for the
		// defaults) and append AFTER the reset above so it wins by source order.
		// The inactive scope family is left as-is: those selectors match nothing
		// in the canvas. Injected via `styles` (not a wp_head-style <style>) so it
		// survives the editor's canvas re-renders. Unlike the front end, only the
		// active scheme's colours apply — the editor previews one scheme at a time.
		$site_cs    = editor_scheme();
		$custom_css = custom_css();
		if ( trim( $custom_css ) !== '' ) {
			$editor_css = editor_custom_css( $custom_css, $site_cs );
			if ( $editor_css !== '' ) {
				$existing[] = array(
					'css'            => $editor_css,
					'__unstableType' => 'user',
				);
			}
		}

		// Link underlines (D6) in the canvas. The canvas <body> carries
		// `editor-styles-wrapper` and never our `awt-underline-*` classes, so
		// theme.css's region rules cannot match there and every region would
		// fall back to its no-underline reset. This re-roots the decision onto
		// the canvas body — one short declaration per region, because
		// theme.css keeps the underline itself behind an inherited custom
		// property. A header or footer block is edited in the Site Editor,
		// where the canvas is the only preview there is, so all five regions
		// matter here and not just post content.
		if ( function_exists( '\\AWT\\Theme\\Settings\\link_underline_editor_css' ) ) {
			$underline_css = \AWT\Theme\Settings\link_underline_editor_css();
			if ( $underline_css !== '' ) {
				$existing[] = array(
					'css'            => $underline_css,
					'__unstableType' => 'theme',
				);
			}
		}

		// Form label / hint / error text at body size (D8) in the canvas, for
		// the same reason as the underlines above: the class the front-end rule
		// keys off never reaches the canvas body, and a label's size is a
		// resting state an author has to be able to see while editing.
		if ( function_exists( '\\AWT\\Theme\\Settings\\form_text_editor_css' ) ) {
			$form_text_css = \AWT\Theme\Settings\form_text_editor_css();
			if ( $form_text_css !== '' ) {
				$existing[] = array(
					'css'            => $form_text_css,
					'__unstableType' => 'theme',
				);
			}
		}

		$settings['styles']         = $existing;
		$settings['awtThemeScopes'] = $scopes;
		return $settings;
	}
);

/**
 * Add the active Carbon scope class (cds--white / g10 / g90 / g100) to the
 * editor canvas iframe's body so Carbon's class-scoped CSS variables resolve
 * inside the editor. Without this, foundation.min.css loads but every `.cds--*`
 * variable declaration is gated behind a scope class that the editor body
 * doesn't have — so the editor preview shows unstyled Carbon fallbacks
 * (transparent buttons, missing tag colors, etc.) and drifts from the
 * front-end render.
 *
 * Implementation: a MutationObserver watches for the editor-canvas iframe
 * being created (it appears asynchronously after the editor mounts) and
 * adds the scope class to its body. The class derives from the same
 * theme_scopes() helper the front-end body_class filter uses, so editor and
 * front-end stay in sync.
 *
 * The script does a first pass for any iframe already present, then watches
 * for iframes added later (the editor mounts them asynchronously). It prints
 * in the head, before <body> exists, so it waits for the document before it
 * starts watching. The empty catch guards against a cross-origin frame, which
 * is never ours.
 */
add_action(
	'enqueue_block_editor_assets',
	static function (): void {
		$scopes = theme_scopes();
		// Honor the "Site appearance" override (AWT Settings) so the editor
		// canvas matches the front end: forced-dark → the dark scope, else light.
		$site_cs = function_exists( '\\AWT\\Theme\\Settings\\get' ) ? (string) \AWT\Theme\Settings\get( 'site.colorScheme' ) : 'default';
		$variant = $site_cs === 'dark' ? $scopes['dark'] : $scopes['light'];
		$script  = <<<'JS'
(function() {
	var variant = %s;
	function applyToIframe(iframe) {
		try {
			var apply = function() {
				var body = iframe.contentDocument && iframe.contentDocument.body;
				if (!body) return false;
				['white','g10','g90','g100'].forEach(function(s){ body.classList.remove('cds--' + s); });
				body.classList.add('cds--' + variant);
				return true;
			};
			if (!apply()) {
				iframe.addEventListener('load', apply, { once: true });
			}
		} catch (e) {}
	}
	function start() {
		document.querySelectorAll('iframe[name="editor-canvas"]').forEach(applyToIframe);
		var obs = new MutationObserver(function(records) {
			records.forEach(function(r) {
				r.addedNodes && r.addedNodes.forEach(function(node) {
					if (node.nodeType === 1) {
						if (node.tagName === 'IFRAME' && node.name === 'editor-canvas') {
							applyToIframe(node);
						}
						if (node.querySelectorAll) {
							node.querySelectorAll('iframe[name="editor-canvas"]').forEach(applyToIframe);
						}
					}
				});
			});
		});
		obs.observe(document.body, { childList: true, subtree: true });
	}
	if (document.body) {
		start();
	} else {
		document.addEventListener('DOMContentLoaded', start);
	}
})();
JS;
		wp_add_inline_script(
			'wp-blocks',
			sprintf( $script, wp_json_encode( $variant ) ),
			'after'
		);
	}
);

/**
 * Expose the AWT Settings the header blocks resolve at render time to the
 * block editor as `window.awtSettings`, so the editor previews of skip-link /
 * header-brand (and the header appearance scope) match the front end instead
 * of showing defaults/placeholders. These settings live in wp_options and are
 * otherwise applied only server-side in render.php; the editor renders blocks
 * client-side and can't read them without this bridge.
 */
add_action(
	'enqueue_block_editor_assets',
	static function (): void {
		if ( ! function_exists( '\\AWT\\Theme\\Settings\\get' ) ) {
			return;
		}
		$scopes = theme_scopes();
		$data   = array(
			'skipLinkText'      => (string) Settings\get( 'navigation.skipLinkText' ),
			'skipLinkDefault'   => __( 'Skip to main content', 'awt' ),
			// Sent unresolved: 'auto' means "use the logo/prefix that are set",
			// and edit.js resolves it against the block's own logo + prefix
			// attributes the same way render.php does.
			'brandMode'         => (string) ( Settings\get( 'identity.brandMode' ) ? Settings\get( 'identity.brandMode' ) : 'auto' ),
			'prefix'            => (string) Settings\get( 'identity.prefix' ),
			'logoUrl'           => (string) Settings\get( 'identity.logoUrl' ),
			'logoUrlDark'       => (string) Settings\get( 'identity.logoUrlDark' ),
			'logoAlt'           => (string) Settings\get( 'identity.logoAlt' ),
			'siteTitle'         => (string) get_bloginfo( 'name' ),
			'headerColorScheme' => (string) Settings\get( 'header.colorScheme' ),
			'siteColorScheme'   => (string) Settings\get( 'site.colorScheme' ),
			'lightScope'        => 'cds--' . $scopes['light'],
			'darkScope'         => 'cds--' . $scopes['dark'],
		);
		wp_add_inline_script(
			'wp-blocks',
			'window.awtSettings = ' . wp_json_encode( $data ) . ';',
			'before'
		);
	}
);
