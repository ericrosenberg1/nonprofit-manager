<?php
/**
 * Custom SMTP is free (handoff 191, Eric 2026-12-08).
 *
 * Until the release after 2026.12.6 the free Email Settings screen disabled
 * the whole Delivery Provider select, so a free site could never pick Custom
 * SMTP, even though the save handler and the transport took it without Pro.
 * Now WordPress Default and Custom SMTP are free and Amazon SES and the API
 * services stay Pro. Real-WordPress check: tests/rig/free-smtp.php.
 *
 * Run: php tests/test-free-smtp.php
 */

require_once __DIR__ . '/bootstrap.php';

$GLOBALS['t_pro'] = false;
if ( ! function_exists( 'npmp_is_pro' ) ) {
	function npmp_is_pro() {
		return $GLOBALS['t_pro'];
	}
}

$src = file_get_contents( __DIR__ . '/../includes/email/helpers.php' );
foreach ( array( 'npmp_email_free_providers', 'npmp_email_provider_needs_pro', 'npmp_email_get_provider_choices', 'npmp_email_get_transport_smtp', 'npmp_email_provider_requires_smtp', 'npmp_email_smtp_is_configured', 'npmp_email_smtp_login_ready' ) as $fn ) {
	$start = strpos( $src, "function $fn(" );
	$end   = strpos( $src, "\n}", $start ) + 2;
	eval( substr( $src, $start, $end - $start ) ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- Test harness.
}

echo "Which providers need Pro, free site\n";
check( 'WordPress Default is free', false, npmp_email_provider_needs_pro( 'wordpress' ) );
check( 'Custom SMTP is free', false, npmp_email_provider_needs_pro( 'smtp' ) );
foreach ( array( 'aws_ses', 'brevo', 'mailgun', 'postmark', 'sendgrid', 'made_up' ) as $p ) {
	check( "$p needs Pro", true, npmp_email_provider_needs_pro( $p ) );
}

echo "Which providers need Pro, Pro site\n";
$GLOBALS['t_pro'] = true;
foreach ( array( 'wordpress', 'smtp', 'aws_ses', 'sendgrid' ) as $p ) {
	check( "$p open with Pro", false, npmp_email_provider_needs_pro( $p ) );
}
$GLOBALS['t_pro'] = false;

echo "Labels on a free site\n";
$choices = npmp_email_get_provider_choices( true );
check( 'Custom SMTP has no (Pro) tag', 'Custom SMTP', $choices['smtp'] );
check( 'Amazon SES keeps its (Pro) tag', 'Amazon SES (Pro)', $choices['aws_ses'] );

echo "Transport on a free site\n";
$smtp = array( 'host' => 'smtp.example.org', 'port' => 587, 'username' => 'u', 'password' => 'p', 'encryption' => 'tls', 'auth' => 1 );
check( 'Custom SMTP connects without Pro', $smtp, npmp_email_get_transport_smtp( array( 'provider' => 'smtp', 'smtp' => $smtp ) ) );
$open = array( 'host' => 'localhost', 'port' => 25, 'auth' => 0, 'no_login' => 1, 'username' => '', 'password' => '' );
check( 'a server with no login needs no username', true, npmp_email_smtp_is_configured( array( 'provider' => 'smtp', 'smtp' => $open ) ) );
check( 'a site that left both blank before 2026.12.10 keeps WordPress\'s mailer until it saves again', false, npmp_email_smtp_is_configured( array( 'provider' => 'smtp', 'smtp' => array_diff_key( $open, array( 'no_login' => 1 ) ) ) ) );
check( 'a server with a login still needs one', false, npmp_email_smtp_is_configured( array( 'provider' => 'smtp', 'smtp' => array( 'auth' => 1 ) + $open ) ) );
check( 'Amazon SES falls back without Pro', null, npmp_email_get_transport_smtp( array( 'provider' => 'aws_ses', 'smtp' => $smtp ) ) );

echo "Email Settings screen\n";
$es = file_get_contents( __DIR__ . '/../includes/npmp-email-settings.php' );
check( 'the provider select is never disabled', true, false !== strpos( $es, '<select name="npmp_email_provider" id="npmp_email_provider">' ) );
check( 'each option asks npmp_email_provider_needs_pro()', true, false !== strpos( $es, '$is_pro_provider = npmp_email_provider_needs_pro( $value );' ) );
check( 'the save handler asks npmp_email_provider_needs_pro()', true, false !== strpos( $es, 'if ( npmp_email_provider_needs_pro( $provider ) ) {' ) );
check( 'no upsell sells SMTP', false, strpos( $es, 'own SMTP server' ) );

echo "Copy\n";
$tour = file_get_contents( __DIR__ . '/../includes/onboarding/tour-data.php' );
check( 'tour never sells SMTP as Pro', false, strpos( $tour, 'Pro adds Amazon SES, your own SMTP server' ) );
$readme = file_get_contents( __DIR__ . '/../readme.txt' );
check( 'readme lists SMTP as free', true, false !== strpos( $readme, "* Send through any SMTP server instead of WordPress's built-in mailer\n" ) );
check( 'readme never stars SMTP', false, strpos( $readme, 'or any SMTP server*' ) );

echo "\n$pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );
