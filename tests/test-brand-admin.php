<?php
/**
 * Brand pass 2026-12: wp-admin screens.
 *
 * The menu Pro badge, import result and card colors, setup wizard cards,
 * tour, dismiss links, and the one admin focus ring. WordPress's own
 * .button-primary stays on the admin color scheme.
 *
 * Run: php tests/test-brand-admin.php
 */

require_once __DIR__ . '/bootstrap.php';

$root = dirname( __DIR__ );
function brand_read( $root, $path ) {
	return (string) file_get_contents( $root . '/' . $path );
}
function brand_has( $haystack, $needle ) {
	return false !== strpos( $haystack, $needle );
}

$pro_pages = brand_read( $root, 'includes/npmp-pro-feature-pages.php' );
$import    = brand_read( $root, 'assets/css/npmp-import.css' );
$wizard    = brand_read( $root, 'assets/css/npmp-setup-wizard.css' );
$menu_css  = brand_read( $root, 'assets/css/npmp-admin-menu.css' );
$tour      = brand_read( $root, 'assets/css/tour.css' );
$admin     = brand_read( $root, 'assets/css/npmp-admin.css' );
$convert   = brand_read( $root, 'includes/npmp-convert-to-event.php' );

echo "F1 menu badge:\n";
check( 'fill #0f766e with a #fff label on any admin scheme', true, brand_has( $menu_css, '#adminmenu .npmp-pro-badge, #adminmenu .wp-has-current-submenu .npmp-pro-badge { background:#0f766e; color:#fff; }' ) );
check( 'no translucent menu badge left', false, brand_has( $pro_pages . $menu_css, 'rgba(240,246,252,.22)' ) );

echo "F2 F3 import and wizard:\n";
check( 'skipped number #996800', true, brand_has( $import, '.npmp-stat-skipped .npmp-stat-number  { color: #996800; }' ) );
check( 'import card edge #6b7280', true, brand_has( $import, 'border: 2px solid #6b7280;' ) );
check( 'wizard card edge #6b7280', true, brand_has( $wizard, 'border: 2px solid #6b7280;' ) );
check( 'wizard selected state stays #0f766e', true, brand_has( $wizard, ".feature-card.selected {\n\tborder-color: #0f766e;" ) );
check( 'wizard card radius 8px', true, brand_has( $wizard, "border: 2px solid #6b7280;\n\tpadding: 20px;\n\tborder-radius: 8px;" ) );
check( 'wizard muted text #6b7280 (F9)', 2, substr_count( $wizard, 'color: #6b7280;' ) );
check( 'no #666 left in the wizard', false, brand_has( $wizard, 'color: #666;' ) );

echo "F4 F5 tour:\n";
check( 'tour radius 8px', true, brand_has( $tour, '--npmp-t-radius: 8px;' ) );
check( 'no 6px tour button radius left', false, brand_has( $tour, 'border-radius: 6px;' ) );
check( 'backdrops on #111827', false, brand_has( $tour, 'rgba(15, 23, 42' ) );
check( 'backdrops use rgba(17, 24, 39)', true, brand_has( $tour, 'rgba(17, 24, 39, 0.65)' ) );
check( 'no slate text left', false, brand_has( $tour, '#475569' ) || brand_has( $tour, '#64748b' ) );
check( 'hover border #e5e7eb', true, brand_has( $tour, 'border-color: #e5e7eb;' ) );

echo "F6 F7 notices:\n";
foreach ( array( 'includes/npmp-pro-notice.php', 'includes/npmp-review-nudge.php', 'includes/npmp-credit-ask.php' ) as $f ) {
	$src = brand_read( $root, $f );
	check( $f . ' dismiss color #6b7280', true, brand_has( $src, 'color:#6b7280;' ) && ! brand_has( $src, '#64748b' ) );
}
check( 'review nudge border #10B981', true, brand_has( brand_read( $root, 'includes/npmp-review-nudge.php' ), 'border-left-color:#10B981;' ) );

echo "F8 convert dialog status colors:\n";
check( 'success tint, border, and text', true, brand_has( $convert, "'#ecfdf5'" ) && brand_has( $convert, "'#a7f3d0'" ) && brand_has( $convert, "'#0f766e'" ) );
check( 'error text #b32d2e', true, brand_has( $convert, "'#b32d2e'" ) );
check( 'status radius 8px', true, brand_has( $convert, "el.style.borderRadius = '8px';" ) );

echo "F11 admin focus ring:\n";
$pos  = strpos( $admin, '.npmp-icon-button:focus-visible' );
$end  = false === $pos ? 0 : strpos( $admin, '}', $pos );
$rule = false === $pos ? '' : substr( $admin, $pos, $end - $pos );
check( 'ring on plugin-owned controls', true, brand_has( $rule, 'outline: 2px solid #0f766e;' ) && brand_has( $rule, 'outline-offset: 2px;' ) );
check( 'ring never targets WordPress core buttons', false, brand_has( $rule, '.button' ) || brand_has( $rule, 'button-primary' ) );
check( 'ring uses :focus-visible', true, brand_has( $rule, ':focus-visible' ) );

printf( "\n%d passed, %d failed\n", $pass, $fail );
exit( $fail > 0 ? 1 : 0 );
