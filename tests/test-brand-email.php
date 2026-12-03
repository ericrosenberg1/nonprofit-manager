<?php
/**
 * Brand pass 2026-12: the HTML the plugin builds for post, event, and digest
 * emails, the "Powered by" line, and the newsletter web view metas.
 *
 * Emails take literal hex only (mail clients drop var()), the color-scheme
 * metas, a dark block, and [data-ogsc] / [data-ogsb] rules. A site owner's
 * newsletter body never goes through the wrapper.
 *
 * Run: php tests/test-brand-email.php
 */

require_once __DIR__ . '/bootstrap.php';

function add_action( $hook, $callback, $priority = 10, $args = 1 ) {}
function add_filter( $hook, $callback, $priority = 10, $args = 1 ) {}
function add_shortcode( $tag, $callback ) {}

$root = dirname( __DIR__ );
require_once $root . '/includes/npmp-subscription-preferences.php';

$html = npmp_notification_email_html(
	'<p style="' . NPMP_EMAIL_P_STYLE . '">Hi</p>',
	'<p><a href="https://example.org/u">Unsubscribe</a></p><p><a style="color:#123456;" href="#">Own</a></p>'
);

echo "Wrapper metas and structure:\n";
check( 'color-scheme meta', true, false !== strpos( $html, '<meta name="color-scheme" content="light dark">' ) );
check( 'supported-color-schemes meta', true, false !== strpos( $html, '<meta name="supported-color-schemes" content="light dark">' ) );
check( 'one 600px table wrapper', true, false !== strpos( $html, 'max-width:600px' ) );
check( 'light ground is a literal hex', true, false !== strpos( $html, 'background-color:#ffffff' ) );
check( 'no var() in the email', false, false !== strpos( $html, 'var(' ) );

echo "Dark block:\n";
check( 'prefers-color-scheme dark media', true, false !== strpos( $html, '@media (prefers-color-scheme: dark)' ) );
check( 'dark page ground', true, false !== strpos( $html, 'background-color:#111827 !important' ) );
check( 'dark text', true, false !== strpos( $html, 'color:#e5e7eb !important' ) );
check( 'dark heading', true, false !== strpos( $html, 'color:#f9fafb !important' ) );
check( 'dark link', true, false !== strpos( $html, 'color:#34D399 !important' ) );
check( '[data-ogsc] text rule', true, false !== strpos( $html, '[data-ogsc] .npmp-email-text' ) );
check( '[data-ogsb] ground rule', true, false !== strpos( $html, '[data-ogsb] body' ) );

echo "Light colors:\n";
check( 'body text', true, false !== strpos( $html, 'color:#1f2937' ) );
check( 'footer rule', true, false !== strpos( $html, 'border-top:1px solid #e5e7eb' ) );
check( 'footer text', true, false !== strpos( $html, 'color:#6b7280' ) );
check( 'footer link without a color gets #0f766e', true, false !== strpos( $html, '<a style="color:#0f766e;text-decoration:underline;" href="https://example.org/u">' ) );
check( 'footer link with its own style is left alone', true, false !== strpos( $html, '<a style="color:#123456;" href="#">' ) );
check( 'heading style uses #111827', true, false !== strpos( NPMP_EMAIL_H_STYLE, '#111827' ) );
check( 'link style uses #0f766e', true, false !== strpos( NPMP_EMAIL_A_STYLE, '#0f766e' ) );

echo "Wrapper wired into the three senders:\n";
$src = (string) file_get_contents( $root . '/includes/npmp-subscription-preferences.php' );
check( 'post and event notification wrap their body', true, false !== strpos( $src, '$body = npmp_notification_email_html( $body, npmp_email_recipient_footer( $email ) );' ) );
check( 'digest wraps its body', true, false !== strpos( $src, '$personal_body = npmp_notification_email_html( $content, npmp_email_recipient_footer( $email ) );' ) );
check( 'old #eee rule is gone', false, false !== strpos( $src, 'border-top:1px solid #eee' ) );

echo "Powered by:\n";
$pb = (string) file_get_contents( $root . '/includes/npmp-powered-by.php' );
check( 'no #8a8a8a left', false, false !== strpos( $pb, '#8a8a8a' ) );
check( 'uses #6b7280', true, false !== strpos( $pb, 'color:#6b7280' ) );

echo "Newsletter web view:\n";
$ar = (string) file_get_contents( $root . '/includes/email-newsletter/archive.php' );
check( 'color-scheme light meta', true, false !== strpos( $ar, '<meta name="color-scheme" content="light">' ) );
check( 'theme-color meta', true, false !== strpos( $ar, '<meta name="theme-color" content="#ffffff">' ) );
check( 'color-scheme light in the css', true, false !== strpos( $ar, ':root{color-scheme:light}' ) );

printf( "\n%d passed, %d failed\n", $pass, $fail );
exit( $fail > 0 ? 1 : 0 );
