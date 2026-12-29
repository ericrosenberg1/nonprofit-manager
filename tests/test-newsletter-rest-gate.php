<?php
/**
 * Newsletters, templates, topics, and email bodies stay out of the public REST
 * API in any letter case.
 *
 * WordPress matches REST routes without regard to case, so our block has to
 * match them the same way. This runs the real rest_pre_dispatch callback from
 * editor.php. tests/rig/security-regressions.php asks a real WordPress.
 *
 * Run: php tests/test-newsletter-rest-gate.php
 */

require_once __DIR__ . '/bootstrap.php';

class WP_Error {
	public $code;
	public $data;
	public function __construct( $code = '', $message = '', $data = null ) {
		$this->code = $code;
		$this->data = $data;
	}
}
/** The one method the callback calls on a request. */
class Npmp_Test_Rest_Request {
	private $route;
	public function __construct( $route ) { $this->route = $route; }
	public function get_route() { return $this->route; }
}
$GLOBALS['t_user'] = 'anonymous';
$GLOBALS['t_gate'] = null;
function current_user_can( $cap ) { return 'editor' === $GLOBALS['t_user'] && 'edit_npmp_newsletters' === $cap; }
function rest_authorization_required_code() { return 'anonymous' === $GLOBALS['t_user'] ? 401 : 403; }
function npmp_test_take_gate( $tag, $callback, $priority = 10, $args = 1 ) { $GLOBALS['t_gate'] = $callback; }

// Take the one filter out of a file that needs WordPress to load.
$src   = file_get_contents( __DIR__ . '/../includes/email-newsletter/editor.php' );
$start = strpos( $src, "add_filter('rest_pre_dispatch'" );
$end   = strpos( $src, "}, 10, 3);", $start ) + strlen( "}, 10, 3);" );
eval( str_replace( "add_filter('rest_pre_dispatch'", "npmp_test_take_gate('rest_pre_dispatch'", substr( $src, $start, $end - $start ) ) ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- Test harness: extracting the callback rather than booting WordPress.

/** The status the callback answers with, or null when it lets the request through. */
function gate( $route, $user = 'anonymous' ) {
	$GLOBALS['t_user'] = $user;
	$result            = ( $GLOBALS['t_gate'] )( null, null, new Npmp_Test_Rest_Request( $route ) );
	return $result instanceof WP_Error ? $result->data['status'] : $result;
}

foreach ( array( 'npmp_newsletter', 'npmp_nl_template', 'npmp_newsletter_topic', 'npmp_email_body' ) as $type ) {
	echo "\n== $type ==\n";
	foreach ( array( "/wp/v2/$type", '/wp/v2/' . strtoupper( $type ), '/wp/v2/NPMP' . substr( $type, 4 ), "/WP/V2/$type", '/wp/v2/' . ucfirst( $type ) . '/12' ) as $route ) {
		check( "anonymous $route", 401, gate( $route ) );
		check( "signed in without the capability $route", 403, gate( $route, 'subscriber' ) );
		check( "newsletter editor $route passes", null, gate( $route, 'editor' ) );
	}
}

echo "\n== Other routes ==\n";
foreach ( array( '/wp/v2/posts', '/wp/v2/npmp_event', '/wp/v2/NPMP_event', '/wp/v2/npmp_newsletters_other' ) as $route ) {
	check( "anonymous $route passes", null, gate( $route ) );
}

printf( "\n%d passed, %d failed\n", $pass, $fail );
exit( $fail > 0 ? 1 : 0 );
