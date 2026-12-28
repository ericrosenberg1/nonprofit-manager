<?php
/**
 * Brand pass 2026-12: what subscribers receive does not change.
 *
 * Post, event, and digest emails carry the site owner's words under the
 * owner's brand, so the brand pass leaves their HTML alone. The fixtures in
 * tests/fixtures/email-main-*.php.txt are release 2026.12.2's files. Each
 * function that builds one of those emails must match the fixture
 * character for character once we take out the lines that call the email
 * frame (decision 194d), and the email "Powered by" line must match too.
 * tests/test-email-wrapper.php runs the senders and compares the emails
 * themselves, byte for byte, with the frame on and off.
 *
 * The newsletter web page (a page, not an email) takes the light
 * color-scheme metas.
 *
 * Run: php tests/test-brand-email.php
 */

require_once __DIR__ . '/bootstrap.php';

$root = dirname( __DIR__ );

/**
 * The source of one function: from its "function name(" line to the first
 * closing brace in column 0.
 *
 * @param string $src  File text.
 * @param string $name Function name.
 * @return string
 */
function brand_fn_source( $src, $name ) {
	$start = strpos( $src, 'function ' . $name . '(' );
	if ( false === $start ) {
		return '';
	}
	$end = strpos( $src, "\n}\n", $start );
	return false === $end ? '' : substr( $src, $start, $end - $start + 3 );
}

$now  = (string) file_get_contents( $root . '/includes/npmp-subscription-preferences.php' );
// The email frame's lines, and nothing else, come out before we compare.
$frame_lines = array(
	"\t// The email frame (Newsletter Settings, off on sites from before it\n\t// shipped) goes around the finished body and never changes it.\n\t\$wrap = function_exists( 'npmp_email_wrapper_enabled' )\n\t\t&& npmp_email_wrapper_enabled( 'npmp_event' === \$post->post_type ? 'event' : 'post' );\n\n",
	"\t\tif ( \$wrap ) {\n\t\t\t\$body = npmp_email_wrap( \$body );\n\t\t}\n",
	"\t\tif ( \$wrap ) {\n\t\t\t\$personal_body = npmp_email_wrap( \$personal_body );\n\t\t}\n",
	"\n\t// The email frame (Newsletter Settings), around the finished body only.\n\t\$wrap = function_exists( 'npmp_email_wrapper_enabled' ) && npmp_email_wrapper_enabled( 'digest' );\n",
);
// So do the daily limit's, which only decide how many go out per run.
$frame_lines[] = "\n\t// The site's daily limit. With no room left, we pick up here in an hour.\n\t\$room = function_exists( 'npmp_email_daily_room' ) ? npmp_email_daily_room() : null;\n\tif ( 0 === \$room ) {\n\t\twp_schedule_single_event( time() + HOUR_IN_SECONDS, 'npmp_async_post_notification', array( (int) \$post_id, \$meta_key, \$after_id ) );\n\t\treturn;\n\t}\n\tif ( null !== \$room ) {\n\t\t\$batch_size = min( \$batch_size, \$room );\n\t}\n";
$frame_lines[] = "\n\t// The site's daily limit. The rest of the queue waits for room.\n\t\$room = function_exists( 'npmp_email_daily_room' ) ? npmp_email_daily_room() : null;\n\tif ( 0 === \$room ) {\n\t\treturn;\n\t}\n\tif ( null !== \$room ) {\n\t\t\$limit = min( \$limit, \$room );\n\t}\n";
// And the digest's one line per repeating event, which picks events and leaves the email's look alone.
$frame_lines[] = "\t\t// A repeating event gets one line, for its first date.\n\t\t// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Weekly digest batch query.\n\t\t'meta_query'     => array( array( 'key' => '_npmp_series_copy', 'compare' => 'NOT EXISTS' ) ),\n";
foreach ( $frame_lines as $line ) {
	check( 'frame line found once', 1, substr_count( $now, $line ) );
}
$now = str_replace( $frame_lines, '', $now );
$main = (string) file_get_contents( __DIR__ . '/fixtures/email-main-preferences.php.txt' );

echo "Emails match release 2026.12.2:\n";
foreach ( array( 'npmp_process_post_notification', 'npmp_process_weekly_digest', 'npmp_drain_digest_batch', 'npmp_email_recipient_footer' ) as $fn ) {
	$expected = brand_fn_source( $main, $fn );
	if ( '' === $expected ) {
		// The footer builder lives in the can-spam file, which this pass never edits.
		continue;
	}
	check( $fn . ' is not empty in the fixture', true, strlen( $expected ) > 200 );
	check( $fn . ' builds the same email', true, $expected === brand_fn_source( $now, $fn ) );
}
check( 'no 12-03 wrapper that restyled the body', 0, (int) shell_exec( 'grep -rl npmp_notification_email_html ' . escapeshellarg( $root . '/includes' ) . ' | wc -l' ) );

$pb_now  = (string) file_get_contents( $root . '/includes/npmp-powered-by.php' );
$pb_main = (string) file_get_contents( __DIR__ . '/fixtures/email-main-powered-by.php.txt' );
$email_lines = static function ( $src ) {
	$a = strpos( $src, "'email' === \$context" );
	$b = strpos( $src, "\$link = '<a href=\"' . \$url . '\" target", $a );
	return substr( $src, $a, $b - $a );
};
check( 'email "Powered by" line is main\'s', true, $email_lines( $pb_main ) === $email_lines( $pb_now ) );

echo "Newsletter web page (not an email):\n";
$ar = (string) file_get_contents( $root . '/includes/email-newsletter/archive.php' );
check( 'color-scheme light meta', true, false !== strpos( $ar, '<meta name="color-scheme" content="light">' ) );
check( 'theme-color meta', true, false !== strpos( $ar, '<meta name="theme-color" content="#ffffff">' ) );
check( 'color-scheme light in the css', true, false !== strpos( $ar, ':root{color-scheme:light}' ) );

printf( "\n%d passed, %d failed\n", $pass, $fail );
exit( $fail > 0 ? 1 : 0 );
