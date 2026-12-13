<?php
/**
 * The optional deactivation form (includes/npmp-deactivation-form.php,
 * assets/js/npmp-deactivation.js).
 *
 * Pinned here: we load the form only on plugins.php and only for someone with
 * activate_plugins, the browser gets only the endpoint, the plugin's basename,
 * three version numbers, and the saved goals (never an email, site address,
 * or user name), the dialog lists the six reasons the site route accepts, and
 * the script sends only on Send, caps the wait at 2 seconds, and always goes
 * on to the Deactivate link.
 *
 * Run: php tests/test-deactivation-form.php
 */

require_once __DIR__ . '/bootstrap.php';

$root = dirname( __DIR__ );

$GLOBALS['t_actions']   = array();
$GLOBALS['t_scripts']   = array();
$GLOBALS['t_styles']    = array();
$GLOBALS['t_localized'] = array();
$GLOBALS['t_caps']      = array( 'activate_plugins' => true );
$GLOBALS['t_goals']     = array( 'goals' => array( 'events', 'donations' ), 'role' => 'board', 'size' => 'small', 'saved_at' => 1 );

function add_action( $hook, $cb, $prio = 10 ) {
	$GLOBALS['t_actions'][ $hook ][] = $cb;
}
function current_user_can( $cap ) {
	return ! empty( $GLOBALS['t_caps'][ $cap ] );
}
function plugins_url( $rel, $file ) {
	return 'https://example.test/wp-content/plugins/nonprofit-manager/' . $rel;
}
function plugin_basename( $file ) {
	return 'nonprofit-manager/' . basename( $file ); // The folder name on a real site.
}
function wp_enqueue_script( $handle, $src = '', $deps = array(), $ver = false, $footer = false ) {
	$GLOBALS['t_scripts'][ $handle ] = array( 'src' => $src, 'footer' => $footer );
}
function wp_enqueue_style( $handle, $src = '', $deps = array(), $ver = false ) {
	$GLOBALS['t_styles'][ $handle ] = $src;
}
function wp_localize_script( $handle, $name, $data ) {
	$GLOBALS['t_localized'][ $handle ] = array( $name, $data );
}
function wp_script_is( $handle, $what ) {
	return isset( $GLOBALS['t_scripts'][ $handle ] );
}
function get_bloginfo( $what ) {
	return 'version' === $what ? '7.1.5' : 'https://owner-site.example/';
}
function npmp_get_free_version() {
	return '2026.12.9';
}
function npmp_setup_goals() {
	return $GLOBALS['t_goals'];
}
function sanitize_key( $k ) {
	return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $k ) );
}
function esc_html_e( $t, $d = null ) {
	echo esc_html( $t );
}
function esc_attr( $t ) {
	return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' );
}
function esc_url( $u ) {
	return $u;
}
function npmp_admin_enqueue_css( $handle, $rel ) {
	wp_enqueue_style( $handle, $rel );
}

require_once $root . '/includes/npmp-deactivation-form.php';

/** Run every admin_enqueue_scripts callback for one hook suffix. */
function t_enqueue( $hook ) {
	$GLOBALS['t_scripts']   = array();
	$GLOBALS['t_styles']    = array();
	$GLOBALS['t_localized'] = array();
	foreach ( $GLOBALS['t_actions']['admin_enqueue_scripts'] as $cb ) {
		$cb( $hook );
	}
}
/** Capture the admin footer. */
function t_footer() {
	ob_start();
	foreach ( $GLOBALS['t_actions']['admin_footer'] as $cb ) {
		$cb();
	}
	return (string) ob_get_clean();
}

echo "Enqueue gate\n";
check( 'applies on plugins.php for activate_plugins', true, npmp_deactivation_form_applies( 'plugins.php' ) );
foreach ( array( 'index.php', 'plugin-install.php', 'toplevel_page_npmp_main', 'update-core.php', '' ) as $hook ) {
	t_enqueue( $hook );
	check( "no script on $hook", false, isset( $GLOBALS['t_scripts']['npmp-deactivation'] ) );
}
$GLOBALS['t_caps'] = array( 'manage_options' => true, 'edit_posts' => true );
t_enqueue( 'plugins.php' );
check( 'no script for a user without activate_plugins', false, isset( $GLOBALS['t_scripts']['npmp-deactivation'] ) );
check( 'no stylesheet for that user', false, isset( $GLOBALS['t_styles']['npmp-deactivation'] ) );
check( 'and no dialog in the footer', '', trim( t_footer() ) );
$GLOBALS['t_caps'] = array( 'activate_plugins' => true );
t_enqueue( 'plugins.php' );
check( 'script on plugins.php', true, isset( $GLOBALS['t_scripts']['npmp-deactivation'] ) );
check( 'script loads in the footer', true, $GLOBALS['t_scripts']['npmp-deactivation']['footer'] );
check( 'stylesheet on plugins.php', 'assets/css/npmp-deactivation.css', $GLOBALS['t_styles']['npmp-deactivation'] ?? '' );
check( 'script file exists', true, file_exists( $root . '/assets/js/npmp-deactivation.js' ) );
check( 'stylesheet file exists', true, file_exists( $root . '/assets/css/npmp-deactivation.css' ) );

echo "\nWhat the browser gets\n";
list( $name, $data ) = $GLOBALS['t_localized']['npmp-deactivation'];
check( 'object name', 'npmpDeactivation', $name );
check( 'only four keys', array( 'url', 'plugin', 'payload', 'maxChars' ), array_keys( $data ) );
check( 'endpoint on nonprofitmanager.app over https', 'https://nonprofitmanager.app/wp-json/npm/v1/deactivation', $data['url'] );
check( 'our basename', 'nonprofit-manager/nonprofit-manager.php', $data['plugin'] );
check( 'note cap', 500, $data['maxChars'] );
check( 'payload keys', array( 'plugin_version', 'wp_version', 'php_version', 'goals' ), array_keys( $data['payload'] ) );
check( 'plugin version', '2026.12.9', $data['payload']['plugin_version'] );
check( 'WordPress version', '7.1.5', $data['payload']['wp_version'] );
check( 'PHP version', PHP_VERSION, $data['payload']['php_version'] );
check( 'goals only, never role or size', 'events,donations', $data['payload']['goals'] );
$flat = json_encode( $data );
check( 'no site address', false, false !== strpos( $flat, 'owner-site' ) );
check( 'no role or size', false, false !== strpos( $flat, 'board' ) || false !== strpos( $flat, 'small' ) );
$GLOBALS['t_goals'] = array( 'goals' => array(), 'role' => '', 'size' => '', 'saved_at' => 0 );
check( 'no saved goals sends a blank list', '', npmp_deactivation_payload()['goals'] );

echo "\nThe dialog\n";
t_enqueue( 'plugins.php' );
$html = t_footer();
check( 'a native dialog with a label', 1, preg_match( '/<dialog id="npmp-deactivation"[^>]*aria-labelledby="npmp-deactivation-title"/', $html ) );
preg_match_all( '/name="npmp_deactivation_reason" value="([a-z_]+)"/', $html, $m );
$reasons = array( 'short_time', 'setup', 'missing_feature', 'better_plugin', 'broke_site', 'other' );
check( 'six reasons in order', $reasons, $m[1] );
check( 'a text box for four of them', 4, substr_count( $html, '<textarea' ) );
check( 'each text box caps at 500', 4, substr_count( $html, 'maxlength="500"' ) );
check( 'each text box has a label', 4, preg_match_all( '/<label for="npmp-deactivation-details-/', $html ) );
check( 'Send starts disabled', 1, preg_match( '/data-npmp-deactivation="send" disabled>Send and deactivate</', $html ) );
check( 'Skip button', true, false !== strpos( $html, '>Skip and deactivate<' ) );
check( 'Cancel button', true, false !== strpos( $html, '>Cancel<' ) );
check( 'discloses the destination', true, false !== strpos( $html, 'with nonprofitmanager.app, never your email, site address, or name.' ) );
check( 'links the privacy policy', true, false !== strpos( $html, 'href="https://nonprofitmanager.app/privacy-policy/"' ) );
check( 'every string carries the text domain', 0, preg_match_all( "/(?:__|esc_html_e)\\( '[^']*'\\s*\\)/", file_get_contents( $root . '/includes/npmp-deactivation-form.php' ) ) );

$site = getenv( 'SITE_DIR' ) ? getenv( 'SITE_DIR' ) : $root . '/nonprofit-manager-site';
$mu   = $site . '/wordpress/mu-plugins/npm-deactivation.php';
if ( file_exists( $mu ) ) {
	preg_match( "/NPM_DEACTIVATION_REASONS\s*=\s*array\(([^)]*)\)/", file_get_contents( $mu ), $sm );
	preg_match_all( "/'([a-z_]+)'/", $sm[1] ?? '', $keys );
	check( 'the site route accepts the same six reasons', $reasons, $keys[1] );
} else {
	echo "  SKIP  site repo not found beside this one, reason list not compared\n";
}

echo "\nThe script\n";
$js = file_get_contents( $root . '/assets/js/npmp-deactivation.js' );
check( 'uses sendBeacon', true, false !== strpos( $js, 'navigator.sendBeacon(cfg.url, body)' ) );
check( 'falls back to fetch with keepalive', true, false !== strpos( $js, 'keepalive: true' ) );
check( 'sends no cookies on the fallback', true, false !== strpos( $js, "credentials: 'omit'" ) );
check( 'caps the wait at 2 seconds', true, false !== strpos( $js, 'setTimeout(go, 2000)' ) );
check( 'Skip goes straight to the link', true, false !== strpos( $js, "skipBtn.addEventListener('click', go)" ) );
check( 'the link stays plain without dialog support', true, false !== strpos( $js, "typeof dialog.showModal !== 'function'" ) );
check( 'sends only the reason, the note, and the payload', 2, substr_count( $js, 'body.append(' ) - 1 );
check( 'never reads an email field', false, (bool) preg_match( '/email|location\.host|document\.domain|userName/i', $js ) );
check( 'goes to the Deactivate link', true, false !== strpos( $js, 'window.location.href = link.href' ) );
check( 'loads nothing from another host', false, (bool) preg_match( '/https?:\/\//', $js ) );

printf( "\n%d passed, %d failed\n", $pass, $fail );
exit( $fail ? 1 : 0 );
