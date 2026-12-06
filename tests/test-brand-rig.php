<?php
/**
 * Brand pass 2026-12, rig findings: dark customer themes.
 *
 * R1 calendar title follows the theme, painted blocks carry their own text.
 * R2 the contact shortcode loads the form stylesheet.
 * R3 donation inputs take the form input class.
 * R6 muted text on the theme's ground follows the theme.
 *
 * Run: php tests/test-brand-rig.php
 */

require_once __DIR__ . '/bootstrap.php';

$root = dirname( __DIR__ );
function brand_src( $root, $path ) {
	return (string) file_get_contents( $root . '/' . $path );
}
function brand_has( $haystack, $needle ) {
	return false !== strpos( $haystack, $needle );
}
function brand_block( $css, $selector ) {
	$pos = strpos( $css, $selector . ' {' );
	if ( false === $pos ) {
		return '';
	}
	$start = strpos( $css, '{', $pos );
	return substr( $css, $start + 1, strpos( $css, '}', $start ) - $start - 1 );
}

$cal   = brand_src( $root, 'assets/css/npmp-calendar.css' );
$forms = brand_src( $root, 'assets/css/npmp-forms.css' );
$pay   = brand_src( $root, 'includes/payments/npmp-payment-gateways.php' );
$scr   = brand_src( $root, 'includes/npmp-scripts.php' );
$prefs = brand_src( $root, 'includes/npmp-subscription-preferences.php' );
$pb    = brand_src( $root, 'includes/npmp-powered-by.php' );
$mix   = 'color:#6b7280;color:color-mix(in srgb, currentColor 75%, transparent);';

echo "R1 calendar:\n";
check( 'title inherits the theme color', true, brand_has( brand_block( $cal, '.npmp-calendar-title' ), 'color: inherit;' ) );
check( 'wrapper paints no text color', false, brand_has( brand_block( $cal, '.npmp-calendar-wrapper' ), "\n\tcolor:" ) );
$edge = 'var(--npmp-cal-control-edge, var(--npmp-cal-border))';
// Since decision 194e the text and edges follow the theme: --npmp-ink is
// #1f2937 on a theme with no tokens, and the edge mixes 62% of it into the
// ground (#6b7280's role, 4.6:1 on white).
check( '--npmp-cal-control-edge mixes the theme text into the ground', true, brand_has( $cal, '--npmp-cal-control-edge: color-mix(in srgb, var(--npmp-ink) 62%, var(--npmp-ground));' ) );
check( 'view tabs: theme text, edge reads the var', true, brand_has( brand_block( $cal, '.npmp-calendar-wrapper .npmp-calendar-views a' ), 'color: var(--npmp-ink);' ) && brand_has( brand_block( $cal, '.npmp-calendar-views' ), 'border: 1px solid ' . $edge . ';' ) && brand_has( brand_block( $cal, '.npmp-calendar-wrapper .npmp-calendar-views a' ), 'border-left: 1px solid ' . $edge . ';' ) );
check( 'nav buttons: theme text, edge reads the var', true, brand_has( brand_block( $cal, ".npmp-calendar-wrapper .npmp-calendar-nav a,\n.npmp-calendar-wrapper .npmp-calendar-nav span" ), 'color: var(--npmp-ink);' ) && brand_has( brand_block( $cal, ".npmp-calendar-wrapper .npmp-calendar-nav a,\n.npmp-calendar-wrapper .npmp-calendar-nav span" ), 'border: 1px solid ' . $edge . ';' ) );
check( 'no literal #6b7280 edge on the toolbar', false, brand_has( brand_block( $cal, '.npmp-calendar-views' ), 'solid #6b7280' ) );
check( 'grid carries the theme text', true, brand_has( brand_block( $cal, '.npmp-calendar-table' ), 'color: var(--npmp-ink);' ) );
check( 'chips carry the theme text', true, brand_has( brand_block( $cal, '.npmp-calendar-wrapper .npmp-calendar-events a' ), 'color: var(--npmp-ink);' ) );
check( 'no #1d2327 left', false, brand_has( $cal, '#1d2327' ) );
check( 'legacy calendar accent var still declared', true, brand_has( $cal, '--npmp-cal-accent: #0f766e;' ) );
check( 'empty message follows the theme', true, brand_has( brand_block( $cal, '.npmp-events-empty' ), 'color: #6b7280;' ) && brand_has( brand_block( $cal, '.npmp-events-empty' ), 'color-mix(in srgb, currentColor 75%, transparent)' ) );

echo "R2 contact form stylesheet:\n";
check( 'contact shortcode loads the stylesheet', true, brand_has( $scr, "'npmp_join_form', 'npmp_contact_form'" ) );
check( 'contact shortcode also enqueues it', true, brand_has( brand_src( $root, 'includes/npmp-content-blocks.php' ), "wp_enqueue_style( 'npmp-forms' );" ) );

echo "R3 donation inputs:\n";
check( '12 gateway inputs take the class', 12, substr_count( $pay, 'class="npmp-form-input" style="width:100%;"' ) );
$rule = brand_block( $forms, ".npmp-donation-form .npmp-form-input,\n.npmp-form-input" );
check( 'input edge #6b7280, radius 8px, 16px text', true, brand_has( $rule, 'border: 1px solid #6b7280;' ) && brand_has( $rule, 'border-radius: 8px;' ) && brand_has( $rule, 'font-size: 1rem;' ) );
check( 'input text #111827 on white', true, brand_has( $rule, 'color: #111827;' ) && brand_has( $rule, 'background: #fff;' ) );
check( 'input ring reads --npmp-accent', true, brand_has( brand_block( $forms, '.npmp-form-input:focus-visible' ), 'var(--npmp-accent, #0f766e)' ) );
check( 'gateway colors kept', true, brand_has( $pay, '#0070BA' ) && brand_has( $pay, '#635BFF' ) && brand_has( $pay, '#008CFF' ) );

echo "R6 muted text on the theme ground:\n";
check( 'preferences helper follows the theme', true, brand_has( $prefs, '<p style="' . $mix . '">' ) );
check( 'form powered-by line follows the theme', true, brand_has( $pb, 'font-size:12px;' . $mix . 'text-align:center;' ) );
check( 'email powered-by line stays as released (the owner brands the email)', true, brand_has( $pb, 'line-height:1.5;color:#8a8a8a;text-align:center;' ) );

printf( "\n%d passed, %d failed\n", $pass, $fail );
exit( $fail > 0 ? 1 : 0 );
