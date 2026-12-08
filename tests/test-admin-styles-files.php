<?php
/**
 * Brand pass leftovers (handoff A219): F10 and the newsletter archive accent.
 *
 * F10: the admin screens printed their CSS as <style> blocks inside the page.
 * The rules now live in enqueued files under assets/css/, versioned by file
 * time like npmp-admin.css, at admin_enqueue_scripts priority 100 so they
 * still land after the plugin's other sheets (Pro's too), where the printed
 * block sat. The rules moved byte for byte, so the screens look the same.
 *
 * Archive accent: the newsletter list read --npmp-accent, which only the
 * npmp-forms sheet carried, so on a page with no form the owner's Form color
 * never reached it. The archive sheet now carries the three custom
 * properties itself.
 *
 * Run: php tests/test-admin-styles-files.php
 */

require_once __DIR__ . '/bootstrap.php';

$root = dirname( __DIR__ );

$GLOBALS['t_actions']  = array();
$GLOBALS['t_enqueued'] = array();
$GLOBALS['t_inline']   = array();
$GLOBALS['t_reg']      = array();
$GLOBALS['t_options']  = array();
$GLOBALS['t_is_pro']   = false;

function add_action( $hook, $cb, $prio = 10 ) { $GLOBALS['t_actions'][] = array( $hook, $cb, $prio ); }
function add_filter( ...$a ) {}
function add_shortcode( ...$a ) {}
function is_admin() { return true; }
function plugins_url( $rel, $file ) { return 'https://example.test/wp-content/plugins/nonprofit-manager/' . $rel; }
function plugin_dir_url( $f ) { return 'https://example.test/wp-content/plugins/nonprofit-manager/'; }
function wp_enqueue_style( $handle, $src = '', $deps = array(), $ver = false ) {
	$GLOBALS['t_enqueued'][ $handle ] = array( 'src' => $src, 'deps' => $deps, 'ver' => $ver );
	if ( $src ) {
		$GLOBALS['t_reg'][ $handle ] = true;
	}
}
function wp_enqueue_script( ...$a ) {}
function wp_register_style( $handle, $src, $deps = array(), $ver = false ) { $GLOBALS['t_reg'][ $handle ] = true; return true; }
function wp_style_is( $handle, $status = 'enqueued' ) { return ! empty( $GLOBALS['t_reg'][ $handle ] ); }
function wp_add_inline_style( $handle, $css ) { $GLOBALS['t_inline'][] = array( $handle, $css ); return true; }
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['t_options'] ) ? $GLOBALS['t_options'][ $k ] : $d; }
function npmp_is_pro() { return $GLOBALS['t_is_pro']; }
function npmp_get_asset_version( $rel ) { return 'v'; }

/** Every <style tag a PHP file prints, outside comments. */
function t_style_tags( $path ) {
	$out = 0;
	foreach ( token_get_all( (string) file_get_contents( $path ) ) as $tok ) {
		if ( is_array( $tok ) && in_array( $tok[0], array( T_COMMENT, T_DOC_COMMENT ), true ) ) {
			continue;
		}
		$out += substr_count( is_array( $tok ) ? $tok[1] : $tok, '<style' );
	}
	return $out;
}

echo "No printed <style> block on the admin screens\n";
$moved = array(
	'includes/npmp-getting-started.php',
	'includes/npmp-setup-wizard.php',
	'includes/npmp-pro-feature-pages.php',
	'includes/import/admin-import.php',
	'includes/import/gift-csv-source.php',
);
foreach ( $moved as $f ) {
	check( "$f prints no <style>", 0, t_style_tags( $root . '/' . $f ) );
}

// The only <style> blocks left in includes/ go in an email (which needs them
// inline) or in the newsletter's standalone public page (its own <head>).
$allowed = array( 'includes/npmp-email-wrapper.php', 'includes/email-newsletter/archive.php' );
$found   = array();
$it      = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root . '/includes', FilesystemIterator::SKIP_DOTS ) );
foreach ( $it as $f ) {
	if ( 'php' !== $f->getExtension() ) {
		continue;
	}
	$rel = substr( $f->getPathname(), strlen( $root ) + 1 );
	if ( t_style_tags( $f->getPathname() ) > 0 && ! in_array( $rel, $allowed, true ) ) {
		$found[] = $rel;
	}
}
check( 'no other file in includes/ prints a <style> block', '', implode( ', ', $found ) );

echo "The rules moved into files\n";
$files = array(
	'assets/css/npmp-admin-menu.css'      => array( '#adminmenu .npmp-pro-badge, #adminmenu .wp-has-current-submenu .npmp-pro-badge { background:#0f766e; color:#fff; }', '.npmp-pro-locked {', '.tablenav .npmp-admin-print-locked { margin:0; }' ),
	'assets/css/npmp-getting-started.css' => array( '.npmp-getting-started { background: #fff;', '.npmp-getting-started__hide { margin: 8px 0 0; }' ),
	'assets/css/npmp-setup-wizard.css'    => array( '.npmp-setup-wizard .feature-card.selected {', '.npmp-version-badge {', '@media (max-width: 600px) {' ),
	'assets/css/npmp-import.css'          => array( '.npmp-import-source-card:has(input:focus-visible) {', '.npmp-stat-errors .npmp-stat-number   { color: #d63638; }', '.notice.inline { margin: 12px 0; }' ),
	'assets/css/npmp-gift-csv.css'        => array( '.npmp-gift-csv { max-width: 900px; }', '.npmp-gift-csv .npmp-gift-csv-map tr { display: block; padding: 8px 0; border-bottom: 1px solid #dcdcde; }' ),
);
foreach ( $files as $f => $needles ) {
	$css = is_file( $root . '/' . $f ) ? (string) file_get_contents( $root . '/' . $f ) : '';
	foreach ( $needles as $n ) {
		check( "$f has " . substr( $n, 0, 48 ), true, false !== strpos( $css, $n ) );
	}
	check( "$f braces balance", substr_count( $css, '{' ), substr_count( $css, '}' ) );
	check( "$f holds no PHP", false, false !== strpos( $css, '<?' ) );
}

defined( 'ABSPATH' ) || define( 'ABSPATH', '/tmp/' );
require_once $root . '/includes/npmp-admin-helpers.php';
require_once $root . '/includes/npmp-pro-feature-pages.php';

$prio = static function ( $cb ) {
	foreach ( $GLOBALS['t_actions'] as $a ) {
		if ( 'admin_enqueue_scripts' === $a[0] && $cb === $a[1] ) {
			return $a[2];
		}
	}
	return null;
};

echo "Each screen loads its own sheet, after the plugin's others\n";
check( 'screen sheets hook at priority 100', 100, $prio( 'npmp_admin_enqueue_screen_styles' ) );
check( 'menu sheet hooks at priority 100', 100, $prio( 'npmp_pro_preview_enqueue_styles' ) );

$cases = array(
	'toplevel_page_npmp_main'                    => 'npmp-getting-started',
	'admin_page_npmp_setup_wizard'               => 'npmp-setup-wizard',
	'membership_page_npmp_import'                => 'npmp-import',
	'nonprofit-manager_page_npmp_import'         => 'npmp-import',
);
foreach ( $cases as $hook => $handle ) {
	$GLOBALS['t_enqueued'] = array();
	npmp_admin_enqueue_screen_styles( $hook );
	check( "$hook loads $handle", array( $handle ), array_keys( $GLOBALS['t_enqueued'] ) );
	$e = $GLOBALS['t_enqueued'][ $handle ] ?? array();
	check( "$handle points at its file", true, isset( $e['src'] ) && '.css' === substr( $e['src'], -4 ) && false !== strpos( $e['src'], 'assets/css/' . $handle . '.css' ) );
	check( "$handle is versioned by file time", (string) filemtime( $root . '/assets/css/' . $handle . '.css' ), $e['ver'] ?? '' );
}
foreach ( array( 'nonprofit-manager_page_npmp_import_hub', 'nonprofit-manager_page_npmp_general_settings', 'index.php', 'toplevel_page_npmp_mainx' ) as $hook ) {
	$GLOBALS['t_enqueued'] = array();
	npmp_admin_enqueue_screen_styles( $hook );
	check( "$hook loads none of them", array(), array_keys( $GLOBALS['t_enqueued'] ) );
}

echo "The menu sheet loads on every admin screen while Pro is off\n";
$GLOBALS['t_enqueued'] = array();
npmp_pro_preview_enqueue_styles();
check( 'Pro off: npmp-admin-menu', array( 'npmp-admin-menu' ), array_keys( $GLOBALS['t_enqueued'] ) );
$GLOBALS['t_is_pro']   = true;
$GLOBALS['t_enqueued'] = array();
npmp_pro_preview_enqueue_styles();
check( 'Pro on: nothing, as the printed block did', array(), array_keys( $GLOBALS['t_enqueued'] ) );
$GLOBALS['t_is_pro'] = false;

echo "The gift file screen loads its sheet after the hub's\n";
require_once $root . '/includes/import/gift-csv-source.php';
$GLOBALS['t_enqueued'] = array();
npmp_gift_csv_enqueue( 'nonprofit-manager_page_npmp_gift_csv_import' );
check( 'hub sheet, then the screen sheet', array( 'npmp-import-hub', 'npmp-gift-csv' ), array_keys( $GLOBALS['t_enqueued'] ) );
check( 'screen sheet depends on the hub sheet', array( 'npmp-import-hub' ), $GLOBALS['t_enqueued']['npmp-gift-csv']['deps'] ?? null );
$GLOBALS['t_enqueued'] = array();
npmp_gift_csv_enqueue( 'nonprofit-manager_page_npmp_general_settings' );
check( 'other screens: nothing', array(), array_keys( $GLOBALS['t_enqueued'] ) );

echo "The newsletter archive reads the owner's Form color\n";
require_once $root . '/includes/npmp-forms-accent.php';
require_once $root . '/includes/email-newsletter/archive.php';

check( 'default color: no vars', '', npmp_forms_accent_vars_css( '#0f766e' ) );
check( 'junk: no vars', '', npmp_forms_accent_vars_css( 'red;}' ) );
check( 'chosen color: the three vars', ':root{--npmp-accent:#1d4ed8;--npmp-accent-dark:#173ead;--npmp-accent-text:#ffffff;}', npmp_forms_accent_vars_css( '#1d4ed8' ) );
check( 'the form sheet CSS still starts with the same vars', 0, strpos( npmp_forms_accent_css( '#1d4ed8' ), npmp_forms_accent_vars_css( '#1d4ed8' ) ) );
check( 'and still styles the contact button', true, false !== strpos( npmp_forms_accent_css( '#1d4ed8' ), '.npmp-contact-form button[type="submit"]{' ) );

// Nothing saved: the archive sheet carries nothing extra, as before.
$GLOBALS['t_inline'] = array();
check( 'archive handle', 'npmp-newsletter-archive', npmp_newsletter_archive_register_style() );
check( 'nothing saved: no inline CSS on the archive', array(), $GLOBALS['t_inline'] );

// A saved color, and no npmp-forms sheet on the page.
$GLOBALS['t_options']['npmp_forms_accent'] = '#7c2d12';
unset( $GLOBALS['t_reg']['npmp-forms'] );
$GLOBALS['t_inline'] = array();
npmp_newsletter_archive_register_style();
npmp_newsletter_archive_register_style();
check( 'saved color: one inline block', 1, count( $GLOBALS['t_inline'] ) );
check( 'on the archive sheet', 'npmp-newsletter-archive', $GLOBALS['t_inline'][0][0] ?? '' );
check( 'it defines --npmp-accent with the saved color', true, false !== strpos( $GLOBALS['t_inline'][0][1] ?? '', '--npmp-accent:#7c2d12;' ) );
check( 'and only the vars, not the contact form rules', false, false !== strpos( $GLOBALS['t_inline'][0][1] ?? '', 'npmp-contact-form' ) );
$sheet = (string) file_get_contents( $root . '/assets/css/npmp-newsletter-archive.css' );
check( 'the archive sheet reads --npmp-accent', true, false !== strpos( $sheet, '--npmp-nl-accent: var(--npmp-accent, #0f766e);' ) );

echo "The standalone newsletter page reads the owner's Form color too\n";
// That page prints its own head with no wp_head, so it sets the vars itself.
$page_css = npmp_newsletter_archive_page_css();
check( 'saved color: page CSS starts with the vars', 0, strpos( $page_css, ':root{--npmp-accent:#7c2d12;' ) );
check( 'no bare #0f766e left in the page CSS', 0, preg_match_all( '/(?<!, )#0f766e/', $page_css ) );
check( 'four accent reads with the #0f766e fallback', 4, substr_count( $page_css, 'var(--npmp-accent, #0f766e)' ) );
check( 'hovers read --npmp-accent-dark', 2, substr_count( $page_css, 'var(--npmp-accent-dark, #115e59)' ) );
unset( $GLOBALS['t_options']['npmp_forms_accent'] );
check( 'nothing saved: no vars, fallbacks apply', 0, strpos( npmp_newsletter_archive_page_css(), ':root{color-scheme:light}' ) );

printf( "\n%d passed, %d failed\n", $pass, $fail );
exit( $fail > 0 ? 1 : 0 );
