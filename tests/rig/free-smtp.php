<?php
// Usage:
//   python3 tests/rig/smtp-sink.py 10025 /tmp/npmp-sink.jsonl &
//   NPMP_RIG_WP=/path/to/wp NPMP_RIG_SINK=/tmp/npmp-sink.jsonl php tests/rig/free-smtp.php
//
// Custom SMTP on the free plugin, Pro inactive (handoff 191). On a real
// WordPress, we render Email Settings as an admin and check that the provider
// select takes input and offers Custom SMTP while Amazon SES stays locked.
// Then we post the form the way a browser would, with Custom SMTP pointed at
// smtp-sink.py, and check what we saved. Last, we post the test-email form and
// read the message off the sink. A Pro provider posted by hand still falls
// back to WordPress Default. Restores the email settings it found. Not run by
// the pre-push gate (it needs MySQL and WordPress).
$wp_root   = getenv( 'NPMP_RIG_WP' ) ?: '/tmp/npmp-rig/wp';
$sink_file = getenv( 'NPMP_RIG_SINK' ) ?: '/tmp/npmp-sink.jsonl';
$sink_port = (int) ( getenv( 'NPMP_RIG_SINK_PORT' ) ?: 10025 );
$_SERVER['HTTP_HOST']       = 'npmp-rig.test';
$_SERVER['REQUEST_URI']     = '/wp-admin/admin.php?page=npmp_email_settings';
$_SERVER['SERVER_PROTOCOL'] = 'HTTP/1.1';
define( 'WP_ADMIN', true );
require $wp_root . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/admin.php';

$GLOBALS['rig_pass'] = 0;
$GLOBALS['rig_fail'] = 0;
function rig_check( $label, $expected, $actual ) {
	$ok = $expected === $actual;
	$GLOBALS[ $ok ? 'rig_pass' : 'rig_fail' ]++;
	printf( "  %s  %-66s %s\n", $ok ? 'PASS' : 'FAIL', $label, $ok ? var_export( $actual, true ) : 'expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) );
}

/**
 * Render Email Settings with the given POST body and return the HTML.
 */
function rig_render( $post ) {
	$_POST    = $post;
	$_REQUEST = $post;
	ob_start();
	npmp_render_email_settings_page();
	$html     = ob_get_clean();
	$_POST    = array();
	$_REQUEST = array();
	return $html;
}

if ( npmp_is_pro() ) {
	fwrite( STDERR, "Deactivate Nonprofit Manager Pro first: this rig checks the free plugin alone.\n" );
	exit( 2 );
}

$admin = get_users( array( 'role' => 'administrator', 'number' => 1 ) );
wp_set_current_user( $admin[0]->ID );
set_current_screen( 'nonprofit-manager_page_npmp_email_settings' );

$saved_settings = get_option( 'npmp_email_settings' );
$saved_method   = get_option( 'npmp_email_method' );

try {
	echo "== Free screen, before any save ==\n";
	$html = rig_render( array() );
	rig_check( 'provider select renders', 1, preg_match( '/<select name="npmp_email_provider" id="npmp_email_provider"[^>]*>/', $html, $m ) );
	rig_check( 'provider select takes input', false, false !== strpos( $m[0] ?? '', 'disabled' ) );
	rig_check( 'Custom SMTP option is open', 1, preg_match( '/<option value="smtp"\s*(selected=\'selected\')?\s*>/', $html ) );
	rig_check( 'Amazon SES option stays locked', 1, preg_match( '/<option value="aws_ses"[^>]*disabled=\'disabled\'/', $html ) );
	rig_check( 'no upsell sells SMTP', false, strpos( $html, 'own SMTP server' ) );
	rig_check( 'WordPress Default points at Custom SMTP', true, false !== strpos( $html, 'choose Custom SMTP above' ) );

	echo "== Save Custom SMTP without Pro ==\n";
	$html = rig_render(
		array(
			'npmp_email_settings_nonce' => wp_create_nonce( 'npmp_email_settings' ),
			'npmp_email_from_name'      => 'Rig Council',
			'npmp_email_from_email'     => 'hello@npmp-rig.test',
			'npmp_email_provider'       => 'smtp',
			'npmp_smtp_host'            => '127.0.0.1',
			'npmp_smtp_port'            => (string) $sink_port,
			'npmp_smtp_encryption'      => 'none',
			'npmp_smtp_auth'            => '1',
			'npmp_smtp_username'        => 'rig-user',
			'npmp_smtp_password'        => 'rig-pass',
		)
	);
	$s = npmp_email_get_settings();
	rig_check( 'save notice shows', true, false !== strpos( $html, 'Email settings saved.' ) );
	rig_check( 'no Pro error', false, false !== strpos( $html, 'requires Nonprofit Manager Pro' ) );
	rig_check( 'provider saved as smtp', 'smtp', $s['provider'] );
	rig_check( 'host saved', '127.0.0.1', $s['smtp']['host'] );
	rig_check( 'port saved', $sink_port, (int) $s['smtp']['port'] );
	rig_check( 'email method is smtp', 'smtp', get_option( 'npmp_email_method' ) );
	rig_check( 'screen shows Custom SMTP selected', 1, preg_match( '/<option value="smtp"\s*selected=\'selected\'/', $html ) );

	echo "== Test email through Custom SMTP ==\n";
	@unlink( $sink_file );
	$html = rig_render(
		array(
			'npmp_test_email_nonce' => wp_create_nonce( 'npmp_test_email' ),
			'npmp_test_email'       => 'donor@example.org',
			'npmp_test_subject'     => 'Rig free SMTP',
			'npmp_test_message'     => 'Hello from the rig.',
		)
	);
	clearstatcache();
	$lines = file_exists( $sink_file ) ? file( $sink_file, FILE_IGNORE_NEW_LINES ) : array();
	$msg   = $lines ? json_decode( end( $lines ), true ) : null;
	rig_check( 'screen says the server accepted it', true, false !== strpos( $html, 'Your mail server accepted the test email.' ) );
	rig_check( 'sink received one message', 1, count( $lines ) );
	rig_check( 'sink saw the SMTP login', true, $msg['auth'] ?? null );
	rig_check( 'recipient', array( 'donor@example.org' ), $msg['rcpt_to'] ?? null );
	rig_check( 'subject', 1, preg_match( '/^Subject: Rig free SMTP\r?$/mi', $msg['data'] ?? '' ) );
	rig_check( 'From header', 1, preg_match( '/^From: Rig Council <hello@npmp-rig\.test>\r?$/mi', $msg['data'] ?? '' ) );

	echo "== A Pro provider posted by hand ==\n";
	$html = rig_render(
		array(
			'npmp_email_settings_nonce' => wp_create_nonce( 'npmp_email_settings' ),
			'npmp_email_from_name'      => 'Rig Council',
			'npmp_email_from_email'     => 'hello@npmp-rig.test',
			'npmp_email_provider'       => 'sendgrid',
		)
	);
	rig_check( 'Pro error shows', true, false !== strpos( $html, 'The selected email provider requires Nonprofit Manager Pro.' ) );
	rig_check( 'provider not saved as sendgrid', 'smtp', npmp_email_get_settings()['provider'] );
} finally {
	if ( false === $saved_settings ) {
		delete_option( 'npmp_email_settings' );
	} else {
		update_option( 'npmp_email_settings', $saved_settings );
	}
	if ( false === $saved_method ) {
		delete_option( 'npmp_email_method' );
	} else {
		update_option( 'npmp_email_method', $saved_method );
	}
}

printf( "\n%d passed, %d failed\n", $GLOBALS['rig_pass'], $GLOBALS['rig_fail'] );
exit( $GLOBALS['rig_fail'] ? 1 : 0 );
