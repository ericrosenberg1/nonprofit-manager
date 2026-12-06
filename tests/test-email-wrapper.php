<?php
/**
 * The email frame around post notifications, event notifications, and the
 * weekly digest (includes/npmp-email-wrapper.php, handoff decision 194d).
 *
 * Eric's four conditions, each pinned here:
 *   1. The owner's content stays byte for byte. With the frame off, every
 *      email matches release 2026.12.2 byte for byte. With it on, the body
 *      inside the card is the same bytes, and only our own Powered by line
 *      changes color.
 *   2. The frame forces no Nonprofit Manager color or logo. It uses neutral
 *      grays and the owner's own saved Button color.
 *   3. A setting (option npmp_email_wrapper, "Email Frame") and a filter
 *      (npmp_email_wrapper_enabled) turn it off.
 *   4. Dark rules name only the frame's own classes.
 * Plus the starting value: off on a site that ran the plugin before (an
 * upgrade from 2026.12.4 included), on for a new install. And FE3: the
 * Powered by line inside the frame reads 4.5:1 or better.
 *
 * Release 2026.12.2 is tests/fixtures/email-main-preferences.php.txt and
 * email-main-powered-by.php.txt. Each setup runs the real senders in its own
 * PHP process through tests/email-wrapper-harness.php.
 *
 * Run: php tests/test-email-wrapper.php
 */

require_once __DIR__ . '/bootstrap.php';

/**
 * Every email one setup sends.
 *
 * @param string $src  'main' (release 2026.12.2) or 'now'.
 * @param array  $opts Harness options.
 * @return array { mail: array[], contexts: string[] }
 */
function ew_run( $src, array $opts ) {
	$cmd = escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __DIR__ . '/email-wrapper-harness.php' ) . ' '
		. escapeshellarg( $src ) . ' ' . escapeshellarg( (string) json_encode( $opts ) ) . ' 2>&1';
	$out = (string) shell_exec( $cmd );
	$res = json_decode( $out, true );
	if ( ! is_array( $res ) || empty( $res['mail'] ) ) {
		echo "Harness failed for $src: $out\n";
		return array(
			'mail'     => array(),
			'contexts' => array(),
		);
	}
	return $res;
}

/**
 * The bytes between the frame's body markers, or null with no frame.
 *
 * @param string $doc Email body.
 * @return string|null
 */
function ew_inner( $doc ) {
	$open  = "<!-- npmp-email-body -->\n";
	$close = "\n<!-- /npmp-email-body -->";
	$a     = strpos( $doc, $open );
	$b     = strrpos( $doc, $close );
	if ( false === $a || false === $b ) {
		return null;
	}
	$a += strlen( $open );
	return substr( $doc, $a, $b - $a );
}

/**
 * The frame alone: the document with the body taken out.
 *
 * @param string $doc Email body.
 * @return string
 */
function ew_chrome( $doc ) {
	$inner = ew_inner( $doc );
	return null === $inner ? $doc : str_replace( $inner, '', $doc );
}

/**
 * WCAG contrast ratio of two six-digit hex colors.
 *
 * @param string $a Hex.
 * @param string $b Hex.
 * @return float
 */
function ew_ratio( $a, $b ) {
	$lum = static function ( $hex ) {
		$hex = ltrim( $hex, '#' );
		$c   = array();
		foreach ( array( 0, 2, 4 ) as $i ) {
			$v   = hexdec( substr( $hex, $i, 2 ) ) / 255;
			$c[] = $v <= 0.03928 ? $v / 12.92 : pow( ( $v + 0.055 ) / 1.055, 2.4 );
		}
		return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
	};
	$l1 = $lum( $a );
	$l2 = $lum( $b );
	return ( max( $l1, $l2 ) + 0.05 ) / ( min( $l1, $l2 ) + 0.05 );
}

/**
 * Whether two runs sent the same emails, byte for byte.
 *
 * @param array $a Run.
 * @param array $b Run.
 * @return bool
 */
function ew_same( $a, $b ) {
	return count( $a['mail'] ) > 0 && serialize( $a['mail'] ) === serialize( $b['mail'] );
}

$main_plain   = ew_run( 'main', array( 'powered' => 0 ) );
$main_powered = ew_run( 'main', array( 'powered' => 1 ) );

check( 'release 2026.12.2 sends 6 emails (2 post, 2 event, 2 digest)', 6, count( $main_plain['mail'] ) );

echo "\n3. Off switch: the setting and the filter (and frame off = release 2026.12.2 byte for byte):\n";
check( 'off, Powered by off: every email matches 2026.12.2', true, ew_same( $main_plain, ew_run( 'now', array( 'wrapper' => 0, 'powered' => 0 ) ) ) );
check( 'off, Powered by on: every email matches 2026.12.2', true, ew_same( $main_powered, ew_run( 'now', array( 'wrapper' => 0, 'powered' => 1 ) ) ) );
check( 'off, owner accent saved: every email matches 2026.12.2', true, ew_same( $main_powered, ew_run( 'now', array( 'wrapper' => 0, 'powered' => 1, 'accent' => '#aa3300' ) ) ) );
check( 'no option row: every email matches 2026.12.2', true, ew_same( $main_powered, ew_run( 'now', array( 'wrapper' => null, 'powered' => 1 ) ) ) );
$filter_off = ew_run( 'now', array( 'wrapper' => 1, 'powered' => 1, 'filter' => false ) );
check( 'setting on, filter returns false: every email matches 2026.12.2', true, ew_same( $main_powered, $filter_off ) );
check( 'the filter hears post, event, and digest', array( 'digest', 'event', 'post' ), array_values( array_unique( ( static function ( $c ) {
	sort( $c );
	return $c;
} )( $filter_off['contexts'] ) ) ) );
$filter_on = ew_run( 'now', array( 'wrapper' => 0, 'powered' => 0, 'filter' => true ) );
check( 'setting off, filter returns true: all 6 emails framed', 6, count( array_filter( $filter_on['mail'], static function ( $m ) {
	return null !== ew_inner( $m['body'] );
} ) ) );

$prefs_src = (string) file_get_contents( dirname( __DIR__ ) . '/includes/npmp-subscription-preferences.php' );
check( 'Newsletter Settings registers the npmp_email_wrapper setting', 1, substr_count( $prefs_src, "\t\t'npmp_newsletter_settings',\n\t\t'npmp_email_wrapper',\n" ) );
check( 'the settings field reads "Email Frame"', 1, substr_count( $prefs_src, "__( 'Email Frame', 'nonprofit-manager' )" ) );

echo "\n1. Owner content byte for byte inside the frame:\n";
$on_plain   = ew_run( 'now', array( 'wrapper' => 1, 'powered' => 0 ) );
$on_powered = ew_run( 'now', array( 'wrapper' => 1, 'powered' => 1, 'accent' => '#aa3300' ) );
check( 'frame on sends the same 6 emails', 6, count( $on_plain['mail'] ) );
foreach ( $on_plain['mail'] as $i => $m ) {
	$was = $main_plain['mail'][ $i ];
	check( "email $i: same recipient, subject, and headers", true, $was['to'] === $m['to'] && $was['subject'] === $m['subject'] && $was['headers'] === $m['headers'] );
	check( "email $i: body inside the card is 2026.12.2's body byte for byte", $was['body'], ew_inner( $m['body'] ) );
	check( "email $i: the body appears once", 1, substr_count( $m['body'], $was['body'] ) );
}
foreach ( $on_powered['mail'] as $i => $m ) {
	$was    = $main_powered['mail'][ $i ]['body'];
	$inner  = (string) ew_inner( $m['body'] );
	$expect = str_replace( 'color:#8a8a8a;', 'color:#6b7280;', $was );
	check( "email $i with Powered by: only our line changes color", $expect, $inner );
	check( "email $i with Powered by: 2026.12.2 had exactly 2 #8a8a8a (the line and its link)", 2, substr_count( $was, 'color:#8a8a8a;' ) );
}

echo "\n2. No Nonprofit Manager color or logo in the frame:\n";
$brand = array( '#10b981', '#0f766e', '#34d399', '#059669', '#115e59', '#ecfdf5', '#a7f3d0' );
foreach ( array( 'no accent' => $on_plain, 'owner accent #aa3300' => $on_powered ) as $label => $run ) {
	$chrome = strtolower( ew_chrome( $run['mail'][0]['body'] ) );
	$hits   = array_values( array_filter( $brand, static function ( $hex ) use ( $chrome ) {
		return false !== strpos( $chrome, $hex );
	} ) );
	check( "$label: no brand hex in the frame", array(), $hits );
	check( "$label: no image or logo in the frame", false, false !== strpos( $chrome, '<img' ) );
	check( "$label: no Nonprofit Manager name or link in the frame", false, false !== strpos( $chrome, 'nonprofit' ) );
}
check( 'owner accent: the card strip uses the owner\'s color', true, false !== strpos( ew_chrome( $on_powered['mail'][0]['body'] ), 'border-top:4px solid #aa3300;' ) );
check( 'no owner accent: no strip', false, false !== strpos( ew_chrome( $on_plain['mail'][0]['body'] ), 'border-top:4px' ) );
$default_teal = ew_run( 'now', array( 'wrapper' => 1, 'powered' => 0, 'accent' => '#0f766e' ) );
check( 'saved accent equal to our default teal: no strip, no teal', false, false !== stripos( ew_chrome( $default_teal['mail'][0]['body'] ), '#0f766e' ) );

echo "\n4. Dark rules name only the frame's classes:\n";
$doc = $on_powered['mail'][0]['body'];
preg_match( '#<style>(.*?)</style>#s', $doc, $m );
$css = isset( $m[1] ) ? $m[1] : '';
check( 'has a prefers-color-scheme dark block', true, false !== strpos( $css, '@media (prefers-color-scheme: dark)' ) );
check( 'keeps the Outlook.com ground rule (no text sits on the outer ground)', true, false !== strpos( $css, '[data-ogsb] .npmp-email-bg{background-color:#111827 !important;}' ) );
// Outlook.com lightens text it marks [data-ogsc] across the whole email, so a
// card we forced white would put that lightened gray on white.
check( 'no Outlook.com rule on the card', false, (bool) preg_match( '#\[data-og(?:sc|sb)\] \.npmp-email-card#', $css ) );
check( 'no [data-ogsc] text rule at all', false, false !== strpos( $css, '[data-ogsc]' ) );
$flat      = preg_replace( '#@media[^{]*\{#', '', $css );
$selectors = array();
foreach ( explode( '}', (string) $flat ) as $rule ) {
	$pos = strpos( $rule, '{' );
	if ( false === $pos ) {
		continue;
	}
	foreach ( explode( ',', substr( $rule, 0, $pos ) ) as $sel ) {
		if ( '' !== trim( $sel ) ) {
			$selectors[] = trim( $sel );
		}
	}
}
require_once dirname( __DIR__ ) . '/includes/npmp-email-wrapper.php';
$own = npmp_email_wrapper_classes();
$bad = array_values( array_filter( $selectors, static function ( $sel ) use ( $own ) {
	if ( ! preg_match( '#^(?:\[data-og(?:sc|sb)\] )?\.([a-z-]+)$#', $sel, $mm ) ) {
		return true;
	}
	return ! in_array( $mm[1], $own, true );
} ) );
check( 'found the rules', true, count( $selectors ) >= 3 );
check( 'every selector is one frame class (optionally under [data-ogsc] or [data-ogsb])', array(), $bad );
foreach ( $main_powered['mail'] as $i => $m ) {
	check( "email $i: owner body carries none of the frame's classes", false, (bool) preg_match( '#npmp-email-(bg|card)#', $m['body'] ) );
}
check( 'the card stays white in dark mode', true, false !== strpos( $css, '.npmp-email-card{background-color:#ffffff !important;' ) );
check( 'color-scheme asks mail apps to leave the card light', true, false !== strpos( $doc, '<meta name="color-scheme" content="light only">' ) );

echo "\nFE3: contrast inside the frame:\n";
preg_match( '#<p style="[^"]*color:(\#[0-9a-f]{6});[^"]*">Powered by#', $doc, $pm );
$pb = isset( $pm[1] ) ? $pm[1] : '';
check( 'Powered by line found', '#6b7280', $pb );
check( 'Powered by on the white card reads 4.5:1 or better (4.83)', true, '' !== $pb && ew_ratio( $pb, '#ffffff' ) >= 4.5 );
check( 'card text #1f2937 on white reads 4.5:1 or better', true, ew_ratio( '#1f2937', '#ffffff' ) >= 4.5 );
check( 'Powered by would fail at 2026.12.2\'s #8a8a8a (3.45)', true, ew_ratio( '#8a8a8a', '#ffffff' ) < 4.5 );

echo "\nStarting value (npmp_maybe_set_email_wrapper_default):\n";
$GLOBALS['t_options'] = array();
if ( ! function_exists( 'get_option' ) ) {
	function get_option( $name, $default = false ) {
		return array_key_exists( $name, $GLOBALS['t_options'] ) ? $GLOBALS['t_options'][ $name ] : $default;
	}
	function add_option( $name, $value = '', $deprecated = '', $autoload = null ) {
		if ( array_key_exists( $name, $GLOBALS['t_options'] ) ) {
			return false;
		}
		$GLOBALS['t_options'][ $name ] = $value;
		return true;
	}
	function apply_filters( $hook, $value ) {
		return $value;
	}
	function add_action( $hook, $callback, $priority = 10, $args = 1 ) {}
	function add_filter( $hook, $callback, $priority = 10, $args = 1 ) {}
}
require_once dirname( __DIR__ ) . '/includes/npmp-setup-wizard.php';

npmp_maybe_set_email_wrapper_default();
check( 'new install: frame on', 1, get_option( 'npmp_email_wrapper' ) );
check( 'new install: npmp_email_wrapper_enabled() says yes', true, npmp_email_wrapper_enabled( 'post' ) );

// A 2026.12.4 site: activation wrote the roles version, the queue flag, and
// the activation time, and the calendar check ran. No npmp_email_wrapper row.
$GLOBALS['t_options'] = array(
	'npmp_roles_version'                  => 2,
	'npmp_newsletter_queue_table_created' => 1,
	'npmp_activated_at'                   => 1764000000,
	'npmp_calendar_accent_checked'        => 1,
	'npmp_enabled_features'               => array( 'newsletters' => true ),
);
npmp_maybe_set_email_wrapper_default();
check( 'upgrade from 2026.12.4: frame off', 0, get_option( 'npmp_email_wrapper' ) );
check( 'upgrade from 2026.12.4: npmp_email_wrapper_enabled() says no', false, npmp_email_wrapper_enabled( 'digest' ) );
check( 'upgrade from 2026.12.4 sends 2026.12.2\'s emails byte for byte', true, ew_same( $main_powered, ew_run( 'now', array( 'wrapper' => 0, 'powered' => 1 ) ) ) );

$GLOBALS['t_options'] = array( 'npmp_roles_version' => 2, 'npmp_email_wrapper' => 1 );
npmp_maybe_set_email_wrapper_default();
check( 'existing site that turned it on keeps it on', 1, get_option( 'npmp_email_wrapper' ) );
$GLOBALS['t_options'] = array( 'npmp_email_wrapper' => 0 );
npmp_maybe_set_email_wrapper_default();
check( 'new install that turned it off keeps it off', 0, get_option( 'npmp_email_wrapper' ) );

$act = (string) file_get_contents( dirname( __DIR__ ) . '/includes/activation-hooks.php' );
$a   = strpos( $act, 'npmp_maybe_set_email_wrapper_default();' );
check( 'activation decides before it writes the options that mark a configured site', true, false !== $a && $a < strpos( $act, "add_option( 'npmp_activated_at'" ) && $a < strpos( $act, 'npmp_install_roles();' ) );
$main_php = (string) file_get_contents( dirname( __DIR__ ) . '/nonprofit-manager.php' );
check( 'the frame file loads before activation-hooks.php', true, strpos( $main_php, 'npmp-email-wrapper.php' ) < strpos( $main_php, 'activation-hooks.php' ) );

printf( "\n%d passed, %d failed\n", $pass, $fail );
exit( $fail > 0 ? 1 : 0 );
