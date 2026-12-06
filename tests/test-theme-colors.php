<?php
/**
 * The block theme's ground and text for the calendar and archive cards
 * (handoff decision 194e, review of PR 130).
 *
 * We hand the stylesheets the theme's pair only when the palette names both
 * `base` and `contrast`, so a theme with a dark base and no contrast color
 * never gets our #1f2937 text on its dark ground (about 1.1:1). We mark a
 * dark pair with body class npmp-theme-dark, which turns on the lifted accent.
 *
 * Run: php tests/test-theme-colors.php
 */

require_once __DIR__ . '/bootstrap.php';

$GLOBALS['tc_filters'] = array();
$GLOBALS['tc_actions'] = array();
$GLOBALS['tc_inline']  = array();
$GLOBALS['tc_styles']  = array( 'npmp-calendar' );
function add_action( $hook, $cb, $priority = 10 ) {
	$GLOBALS['tc_actions'][ $hook ][] = array( $cb, $priority );
}
function add_filter( $hook, $cb, $priority = 10 ) {
	$GLOBALS['tc_filters'][ $hook ][] = $cb;
}
function wp_style_is( $handle, $what ) {
	return in_array( $handle, $GLOBALS['tc_styles'], true );
}
function wp_add_inline_style( $handle, $css ) {
	$GLOBALS['tc_inline'][] = array( $handle, $css );
}
function wp_get_global_settings( $path ) {
	return $GLOBALS['tc_palette'];
}

require_once dirname( __DIR__ ) . '/includes/npmp-theme-colors.php';

$root = dirname( __DIR__ );
$cal  = (string) file_get_contents( $root . '/assets/css/npmp-calendar.css' );
$nl   = (string) file_get_contents( $root . '/assets/css/npmp-newsletter-archive.css' );
$main = (string) file_get_contents( $root . '/nonprofit-manager.php' );

$tt5_light    = array(
	'default' => array( array( 'slug' => 'black', 'color' => '#000000' ) ),
	'theme'   => array(
		array( 'slug' => 'base', 'color' => '#FFFFFF' ),
		array( 'slug' => 'contrast', 'color' => '#111111' ),
	),
);
$tt5_twilight = array(
	'theme' => array(
		array( 'slug' => 'base', 'color' => '#131313' ),
		array( 'slug' => 'contrast', 'color' => '#FFFFFF' ),
	),
);
$base_only    = array( 'theme' => array( array( 'slug' => 'base', 'color' => '#1b1b1b' ) ) );
$contrast_only = array( 'theme' => array( array( 'slug' => 'contrast', 'color' => '#f5f5f5' ) ) );
$user_variant = array(
	'theme'  => array(
		array( 'slug' => 'base', 'color' => '#FFFFFF' ),
		array( 'slug' => 'contrast', 'color' => '#111111' ),
	),
	'custom' => array( array( 'slug' => 'base', 'color' => '#0b0b0b' ) ),
);

echo "Pair only when the theme names both:\n";
check( 'TT5 default: both found', array( 'ground' => '#FFFFFF', 'ink' => '#111111' ), npmp_theme_colors_pick( $tt5_light ) );
check( 'TT5 Twilight: both found', array( 'ground' => '#131313', 'ink' => '#FFFFFF' ), npmp_theme_colors_pick( $tt5_twilight ) );
check( 'dark base with no contrast: no pair', null, npmp_theme_colors_pick( $base_only ) );
check( 'contrast with no base: no pair', null, npmp_theme_colors_pick( $contrast_only ) );
check( 'no palette: no pair', null, npmp_theme_colors_pick( null ) );
check( 'a user color wins over the theme color, as in WordPress CSS', '#0b0b0b', npmp_theme_colors_pick( $user_variant )['ground'] );
check( 'no pair prints no CSS', '', npmp_theme_colors_css( null ) );
check( 'a pair prints both variables together', ':root{--npmp-theme-ground:var(--wp--preset--color--base);--npmp-theme-ink:var(--wp--preset--color--contrast);}', npmp_theme_colors_css( npmp_theme_colors_pick( $tt5_light ) ) );

echo "\nDark only when the ground is darker than the text:\n";
check( 'TT5 default is light', false, npmp_theme_colors_is_dark( npmp_theme_colors_pick( $tt5_light ) ) );
check( 'TT5 Twilight is dark', true, npmp_theme_colors_is_dark( npmp_theme_colors_pick( $tt5_twilight ) ) );
check( 'short hex works', true, npmp_theme_colors_is_dark( array( 'ground' => '#111', 'ink' => '#eee' ) ) );
check( 'a color we cannot measure never counts as dark', false, npmp_theme_colors_is_dark( array( 'ground' => 'var(--x)', 'ink' => '#fff' ) ) );
check( 'no pair is never dark', false, npmp_theme_colors_is_dark( null ) );
check( 'white luminance 1', 1.0, npmp_theme_colors_luminance( '#ffffff' ) );
check( 'black luminance 0', 0.0, npmp_theme_colors_luminance( '#000' ) );

echo "\nWordPress wiring:\n";
$GLOBALS['tc_palette'] = $tt5_twilight;
check( 'dark theme adds body class npmp-theme-dark', array( 'home', 'npmp-theme-dark' ), npmp_theme_colors_body_class( array( 'home' ) ) );
npmp_theme_colors_attach();
npmp_theme_colors_attach();
check( 'attaches once to the registered calendar stylesheet', 1, count( $GLOBALS['tc_inline'] ) );
$GLOBALS['tc_styles'][] = 'npmp-newsletter-archive';
npmp_theme_colors_attach();
check( 'attaches to the archive stylesheet once it registers', array( 'npmp-calendar', 'npmp-newsletter-archive' ), array_column( $GLOBALS['tc_inline'], 0 ) );
check( 'hooked at wp_enqueue_scripts and before late styles print', true, isset( $GLOBALS['tc_actions']['wp_enqueue_scripts'], $GLOBALS['tc_actions']['wp_footer'] ) );
check( 'body_class filter hooked', true, isset( $GLOBALS['tc_filters']['body_class'] ) );
check( 'main plugin file loads it', true, false !== strpos( $main, "includes/npmp-theme-colors.php'" ) );

echo "\nThe stylesheets read the pair, never one preset beside a fallback:\n";
foreach ( array( 'calendar' => $cal, 'archive' => $nl ) as $name => $css ) {
	check( "$name: ground reads Perdita, then the pair, then white", 1, substr_count( $css, '--npmp-ground: var(--perdita-color-surface, var(--npmp-theme-ground, #fff));' ) );
	check( "$name: text reads Perdita, then the pair, then #1f2937", 1, substr_count( $css, '--npmp-ink: var(--perdita-color-text, var(--npmp-theme-ink, #1f2937));' ) );
	check( "$name: no direct read of a block preset", false, false !== strpos( $css, '--wp--preset--color--' ) );
}

printf( "\n%d passed, %d failed\n", $pass, $fail );
exit( $fail > 0 ? 1 : 0 );
