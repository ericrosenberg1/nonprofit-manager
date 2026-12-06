<?php
/**
 * Brand pass 2026-12: front-end CSS and payment buttons.
 *
 * Reads each stylesheet and asserts the changed rules, and that the accent
 * variables a site owner overrides (--npmp-accent, --npmp-accent-dark,
 * --npmp-accent-text, --npmp-cal-accent) still drive the colors.
 *
 * Run: php tests/test-brand-front-end.php
 */

require_once __DIR__ . '/bootstrap.php';

$root = dirname( __DIR__ );

/**
 * The declaration block that follows a selector, or ''.
 *
 * @param string $css      Stylesheet text.
 * @param string $selector Selector as written, ending right before " {".
 * @return string
 */
function brand_rule( $css, $selector ) {
	$pos = strpos( $css, $selector . ' {' );
	if ( false === $pos ) {
		return '';
	}
	$start = strpos( $css, '{', $pos );
	$end   = strpos( $css, '}', $start );
	return substr( $css, $start + 1, $end - $start - 1 );
}

function brand_has( $haystack, $needle ) {
	return false !== strpos( $haystack, $needle );
}

$forms = (string) file_get_contents( $root . '/assets/css/npmp-forms.css' );
$cal   = (string) file_get_contents( $root . '/assets/css/npmp-calendar.css' );
$nl    = (string) file_get_contents( $root . '/assets/css/npmp-newsletter-archive.css' );
$pay   = (string) file_get_contents( $root . '/includes/payments/npmp-payment-gateways.php' );
$prefs = (string) file_get_contents( $root . '/includes/npmp-subscription-preferences.php' );
$accent = (string) file_get_contents( $root . '/includes/npmp-forms-accent.php' );

echo "FF1 FF5 inputs:\n";
foreach ( array( '.npmp-email-signup input[type="email"],
.npmp-email-unsubscribe input[type="email"]', '.npmp-join-form input[type="email"]' ) as $sel ) {
	$rule = brand_rule( $forms, $sel );
	check( 'input text #111827 (' . substr( $sel, 0, 24 ) . ')', true, brand_has( $rule, 'color: #111827;' ) );
	check( 'input edge #6b7280', true, brand_has( $rule, 'border: 1px solid #6b7280;' ) );
	check( 'input keeps its white ground', true, brand_has( $rule, 'background: #fff;' ) );
}
check( 'no #c3c4c7 input edge left', false, brand_has( $forms, '#c3c4c7' ) );

echo "FF2 banner:\n";
$rule = brand_rule( $forms, '.npmp-form-banner' );
check( 'banner text #1f2937', true, brand_has( $rule, 'color: #1f2937;' ) );
check( 'banner radius 8px', true, brand_has( $rule, 'border-radius: 8px;' ) );
check( 'banner left bar stays 4px', true, brand_has( $rule, 'border-left-width: 4px;' ) );

echo "FF3 FF12 share button:\n";
$rule = brand_rule( $forms, '.npmp-share-btn' );
check( 'share text #1f2937', true, brand_has( $rule, 'color: #1f2937;' ) );
check( 'share radius 8px', true, brand_has( $rule, 'border-radius: 8px;' ) );
check( 'share focus-visible ring reads the accent var', true, brand_has( brand_rule( $forms, '.npmp-share-btn:focus-visible' ), 'outline: 2px solid var(--npmp-accent, #0f766e);' ) );

echo "FF6 focus rings keep the accent vars and add the white band:\n";
foreach ( array( '.npmp-join-submit:focus-visible', '.npmp-join-form input:focus-visible' ) as $sel ) {
	$rule = brand_rule( $forms, $sel );
	check( $sel . ' reads --npmp-accent', true, brand_has( $rule, 'var(--npmp-accent, #0f766e)' ) );
	check( $sel . ' white band', true, brand_has( $rule, 'box-shadow: 0 0 0 2px #fff;' ) );
}
check( 'button hover still reads --npmp-accent-dark', true, brand_has( $forms, 'background: var(--npmp-accent-dark, #115e59);' ) );
check( 'button label still reads --npmp-accent-text', true, brand_has( $forms, 'color: var(--npmp-accent-text, #fff);' ) );

echo "FF7 join error box:\n";
$rule = brand_rule( $forms, '.npmp-join-error' );
check( 'error on a pale box', true, brand_has( $rule, 'background: #fcf0f1;' ) );
check( 'error radius 8px', true, brand_has( $rule, 'border-radius: 8px;' ) );

echo "FF11 default contact form styled in the stylesheet:\n";
$rule = brand_rule( $forms, '.npmp-contact-form button[type="submit"]' );
check( 'button fill reads --npmp-accent', true, brand_has( $rule, 'background: var(--npmp-accent, #0f766e);' ) );
check( 'button label reads --npmp-accent-text', true, brand_has( $rule, 'color: var(--npmp-accent-text, #fff);' ) );
check( 'button hover reads --npmp-accent-dark', true, brand_has( brand_rule( $forms, '.npmp-contact-form button[type="submit"]:hover' ), 'var(--npmp-accent-dark, #115e59)' ) );
check( 'button ring reads --npmp-accent', true, brand_has( brand_rule( $forms, '.npmp-contact-form button[type="submit"]:focus-visible' ), 'var(--npmp-accent, #0f766e)' ) );
check( 'contact input edge #6b7280', true, brand_has( $forms, ".npmp-contact-form textarea {\n\twidth: 100%;\n\tmax-width: 100%;\n\tbox-sizing: border-box;\n\tpadding: 0.6rem 0.7rem;\n\tfont-size: 1rem;\n\tline-height: 1.4;\n\tborder: 1px solid #6b7280;" ) );
check( 'owner override CSS still prints :root vars for a non-default color', true, brand_has( $accent, "return ':root{--npmp-accent:'" ) );
check( 'owner override still prints nothing for the default', true, brand_has( $accent, "if ( '' === \$accent || npmp_forms_accent_default() === \$accent ) {\n\t\treturn '';" ) );
check( 'owner override still sets the three vars on :root', true, brand_has( $accent, '--npmp-accent-dark:' ) && brand_has( $accent, '--npmp-accent-text:' ) );

echo "FF9 FF10 FF12 payment buttons:\n";
check( 'donate button reads --npmp-accent', true, brand_has( $pay, 'class="npmp-paylink-button"' ) && brand_has( $pay, 'background-color: var(--npmp-accent, #0f766e); color: var(--npmp-accent-text, #fff); border: none; padding: 12px 24px; font-size: 16px; border-radius: 8px;' ) );
check( 'donate button hover reads --npmp-accent-dark', true, brand_has( brand_rule( $forms, '.npmp-paylink-button:hover' ), 'var(--npmp-accent-dark, #115e59)' ) );
check( 'Venmo keeps its #008CFF fill with a #111827 label', true, brand_has( $pay, 'background-color: #008CFF; color: #111827;' ) );
check( 'second Venmo button keeps #3D95CE with a #111827 label', true, brand_has( $pay, 'background-color: #3D95CE; color: #111827;' ) );
check( 'no white Venmo label left', false, brand_has( $pay, 'background-color: #008CFF; color: white;' ) );
check( 'PayPal keeps its fill', true, brand_has( $pay, 'background-color: #0070BA; color: white;' ) );
check( 'Stripe keeps its fill', true, brand_has( $pay, 'background-color: #635BFF; color: white;' ) );
check( 'no 4px payment button radius', false, brand_has( $pay, 'border-radius: 4px' ) );

echo "FF13 preferences page:\n";
check( 'fieldset edge #6b7280 and 8px', true, brand_has( $prefs, 'border:1px solid #6b7280;border-radius:8px;' ) );
check( 'helper text #6b7280 first, then follows the theme', true, brand_has( $prefs, '<p style="color:#6b7280;color:color-mix(' ) );

echo "FF4 cards:\n";
check( 'event card text follows the theme at zero specificity', true, brand_has( $cal, ":where(.npmp-event) {\n\tcolor: var(--npmp-ink);" ) );
check( 'event card yields to a block color', true, brand_has( $cal, '.wp-block-nonprofit-manager-events.has-text-color .npmp-event' ) );
check( 'newsletter card text follows the theme', true, brand_has( $nl, ":where(.npmp-newsletter-item) {\n\tcolor: var(--npmp-ink);" ) );
check( 'newsletter card yields to a block color', true, brand_has( $nl, '.wp-block-nonprofit-manager-newsletters.has-text-color .npmp-newsletter-item' ) );

echo "FF8 FF15 FF16 calendar:\n";
check( 'weekday text reads --npmp-cal-weekday, falls back to --npmp-cal-muted', true, brand_has( brand_rule( $cal, '.npmp-calendar-table th' ), 'color: var(--npmp-cal-weekday, var(--npmp-cal-muted));' ) );
check( '--npmp-cal-weekday is the theme text', true, brand_has( $cal, '--npmp-cal-weekday: var(--npmp-ink);' ) );
check( '--npmp-cal-accent still declared with its teal fallback', true, brand_has( $cal, '--npmp-cal-accent: #0f766e;' ) );
check( 'phone font 0.75rem, none at 0.7rem', false, brand_has( $cal, 'font-size: 0.7rem;' ) );
check( 'phone font 0.75rem present', 2, substr_count( $cal, 'font-size: 0.75rem;' ) );
$ring = brand_rule( $cal, ".npmp-calendar-views a:focus-visible,\n.npmp-calendar-nav a:focus-visible,\n.npmp-calendar-events a:focus-visible" );
check( 'nav, view, chip rings read --npmp-cal-accent', true, brand_has( $ring, 'outline: 2px solid var(--npmp-cal-accent, #0f766e);' ) );
check( 'then the dark-ground accent', true, brand_has( $ring, 'outline: 2px solid var(--npmp-cal-accent-text, var(--npmp-cal-accent, #0f766e));' ) );
check( 'print button ring reads --npmp-cal-accent', true, brand_has( brand_rule( $cal, '.npmp-print-button:focus' ), 'outline: 3px solid var(--npmp-cal-accent, #0f766e);' ) );
check( 'then the dark-ground accent', true, brand_has( brand_rule( $cal, '.npmp-print-button:focus' ), 'outline: 3px solid var(--npmp-cal-accent-text, var(--npmp-cal-accent, #0f766e));' ) );

echo "194e the calendar, event cards, and archive cards follow the theme:\n";
$ground = '--npmp-ground: var(--perdita-color-surface, var(--wp--preset--color--base, #fff));';
$ink    = '--npmp-ink: var(--perdita-color-text, var(--wp--preset--color--contrast, #1f2937));';
check( 'calendar and event list: ground reads Perdita, then the block preset, then white', true, brand_has( brand_rule( $cal, ".npmp-calendar-wrapper,\n.npmp-events-list" ), $ground ) );
check( 'calendar and event list: text reads Perdita, then the block preset, then #1f2937', true, brand_has( brand_rule( $cal, ".npmp-calendar-wrapper,\n.npmp-events-list" ), $ink ) );
check( 'archive: same ground', true, brand_has( brand_rule( $nl, '.npmp-newsletters' ), $ground ) );
check( 'archive: same text', true, brand_has( brand_rule( $nl, '.npmp-newsletters' ), $ink ) );
check( 'event card ground follows the theme', true, brand_has( brand_rule( $cal, '.npmp-event' ), 'background: var(--npmp-ground);' ) );
check( 'archive card ground follows the theme', true, brand_has( brand_rule( $nl, '.npmp-newsletter-item' ), 'background: var(--npmp-ground);' ) );
check( 'calendar day ground follows the theme', true, brand_has( brand_rule( $cal, '.npmp-calendar-day' ), 'background: var(--npmp-ground);' ) );
check( 'no white card or #f0f3f6 header left in the calendar', 0, preg_match_all( '/background: (#fff|#f0f3f6|#fafbfc);/', $cal ) );
check( 'no white card left in the archive', 0, preg_match_all( '/background: #fff;/', $nl ) );
check( 'owner accent var still declared on the calendar and list', 2, substr_count( $cal, '--npmp-cal-accent: #0f766e;' ) );
check( 'owner edge vars still exist (border, muted, edge, weekday, today)', true, brand_has( $cal, '--npmp-cal-border:' ) && brand_has( $cal, '--npmp-cal-muted:' ) && brand_has( $cal, '--npmp-cal-control-edge:' ) && brand_has( $cal, '--npmp-cal-weekday:' ) && brand_has( $cal, '--npmp-cal-today:' ) );
check( 'archive accent still reads --npmp-accent', true, brand_has( $nl, '--npmp-nl-accent: var(--npmp-accent, #0f766e);' ) );
$lift = 'rgb(from color-mix(in srgb, var(--npmp-cal-accent) 60%, var(--npmp-ink-if-dark)) r g b / 1)';
check( 'accent text lifts only when the theme text is light', true, brand_has( $cal, '--npmp-ink-if-dark: oklch(from var(--npmp-ink) l c h / clamp(0, (l - 0.6) * 1000, 1));' ) && brand_has( $cal, '--npmp-cal-accent-text: ' . $lift . ';' ) );
check( 'lift sits behind @supports, so an older browser reads the plain accent', true, brand_has( $cal, "@supports (color: rgb(from red r g b / 1)) {\n\t.npmp-calendar-wrapper,\n\t.npmp-events-list {\n\t\t--npmp-ink-if-dark" ) );
check( 'archive lifts its accent the same way', true, brand_has( $nl, '--npmp-nl-accent-text: rgb(from color-mix(in srgb, var(--npmp-nl-accent) 60%, var(--npmp-ink-if-dark)) r g b / 1);' ) );
check( 'event date: accent first, then the lifted accent', true, brand_has( brand_rule( $cal, '.npmp-event-date' ), "color: var(--npmp-cal-accent);\n\tcolor: var(--npmp-cal-accent-text, var(--npmp-cal-accent));" ) );
check( 'archive date: accent first, then the lifted accent', true, brand_has( brand_rule( $nl, '.npmp-newsletter-date' ), "color: var(--npmp-nl-accent);\n\tcolor: var(--npmp-nl-accent-text, var(--npmp-nl-accent));" ) );
check( 'controls outrank a theme link color (.perdita-styled a)', true, brand_has( $cal, ".npmp-calendar-wrapper .npmp-calendar-views a {" ) && brand_has( $cal, ".npmp-calendar-wrapper .npmp-calendar-nav a,\n.npmp-calendar-wrapper .npmp-calendar-nav span {" ) && brand_has( $cal, ".npmp-calendar-wrapper .npmp-calendar-events a {" ) );
check( 'no prefers-color-scheme rule outside a Perdita opt-in', 0, preg_match_all( '/@media[^{]*prefers-color-scheme/', $cal . $nl ) - preg_match_all( '/@media[^{]*prefers-color-scheme[^{]*\{\s*\.perdita-dark-ready/', $cal . $nl ) );

printf( "\n%d passed, %d failed\n", $pass, $fail );
exit( $fail > 0 ? 1 : 0 );
