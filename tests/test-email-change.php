<?php
/**
 * A subscriber's change of email address (includes/npmp-email-change.php):
 * what we answer, and who we email. The move itself, the link, and the
 * privacy tools run on a real WordPress in tests/rig/email-change.php.
 *
 * Run: php tests/test-email-change.php
 */

require_once __DIR__ . '/bootstrap.php';

function t_def( $name, $cb ) {
	if ( ! function_exists( $name ) ) {
		$GLOBALS['t_fn'][ $name ] = $cb;
		eval( "function {$name}( ...\$a ) { return \$GLOBALS['t_fn']['{$name}']( ...\$a ); }" ); // phpcs:ignore
	}
}
defined( 'HOUR_IN_SECONDS' ) || define( 'HOUR_IN_SECONDS', 3600 );
foreach ( array( 'add_action', 'add_filter' ) as $f ) { t_def( $f, static fn() => true ); }
foreach ( array( '__', 'esc_html__', 'esc_html', 'admin_url', 'sanitize_text_field', 'wp_unslash' ) as $f ) { t_def( $f, static fn( $t = '' ) => $t ); }
t_def( 'sanitize_email', static fn( $t ) => trim( (string) $t ) );
t_def( 'is_email', static fn( $t ) => false !== filter_var( $t, FILTER_VALIDATE_EMAIL ) ? $t : false );
t_def( 'get_bloginfo', static fn() => 'Rig' );
t_def( 'wp_specialchars_decode', static fn( $t ) => $t );
t_def( 'wp_generate_password', static fn() => 'KEY' );
t_def( 'add_query_arg', static fn( $q, $u ) => $u . '?' . http_build_query( $q ) );
t_def( 'update_post_meta', static function ( $id, $k, $v ) { $GLOBALS['t_meta'][ $id ][ $k ] = $v; return true; } );
function npmp_rate_limit_allows( ...$a ) { return $GLOBALS['t_contact_ok']; }
function npmp_signup_address_mail_allows( $e ) { return $GLOBALS['t_address_ok']; }
function npmp_send_mail( $to, $subject, $body ) { $GLOBALS['t_mail'][] = array( $to, $body ); return true; }
class NPMP_Member_Manager {
	public static function get_instance() { return new self(); }
	public function get_member_by_email( $e ) { return 'taken@x.org' === $e ? (object) array( 'id' => 2 ) : null; }
}
require_once dirname( __DIR__ ) . '/includes/npmp-email-change.php';

$fails = 0;
$passes = 0;
function t_check( $label, $cond ) {
	global $fails, $passes;
	$cond ? ++$passes : ++$fails;
	echo ( $cond ? '  PASS  ' : '  FAIL  ' ) . $label . "\n";
}
function ask( $new, $contact_ok = true, $address_ok = true ) {
	$GLOBALS['t_mail']       = array();
	$GLOBALS['t_meta']       = array();
	$GLOBALS['t_contact_ok'] = $contact_ok;
	$GLOBALS['t_address_ok'] = $address_ok;
	return array( npmp_email_change_request( 1, 'old@x.org', $new ), count( $GLOBALS['t_mail'] ), isset( $GLOBALS['t_meta'][1] ) );
}

t_check( 'no address', array( 'invalid', 0, false ) === ask( '' ) );
t_check( 'not an address', array( 'invalid', 0, false ) === ask( 'nope' ) );
t_check( 'the same address in capitals', array( 'same', 0, false ) === ask( 'OLD@x.org' ) );
t_check( 'too many tries by one contact', array( 'busy', 0, false ) === ask( 'new@x.org', false ) );
t_check( 'too many emails to one address: the usual answer, and none sent', array( 'sent', 0, false ) === ask( 'new@x.org', true, false ) );
t_check( 'a taken address: the usual answer, one email, no request', array( 'sent', 1, false ) === ask( 'taken@x.org' ) );
t_check( 'and that email has no confirmation link', false === strpos( $GLOBALS['t_mail'][0][1], 'npmp_confirm_email_change' ) );
t_check( 'a new address: one email and a request', array( 'sent', 1, true ) === ask( 'new@x.org' ) );
t_check( 'we send it to the new address', 'new@x.org' === $GLOBALS['t_mail'][0][0] );
t_check( 'with the link, and never the old address', false !== strpos( $GLOBALS['t_mail'][0][1], 'token=KEY' ) && false === strpos( $GLOBALS['t_mail'][0][1], 'old@x.org' ) );

echo "\n$passes passed, $fails failed\n";
exit( $fails ? 1 : 0 );
