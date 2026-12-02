<?php
/**
 * Featured image size on a single event page (includes/npmp-calendar.php).
 *
 * A theme prints the event's image at the default post-thumbnail size, and
 * many themes hard-crop it. On the event's own page we ask for the original
 * upload (full) instead. A size the theme named stays, and so do lists,
 * other posts, admin, feeds, and a thumbnail of another post on the same
 * page. The real-WordPress check is tests/rig/event-featured-image.php.
 *
 * Run: php tests/test-event-featured-image.php
 */

require_once __DIR__ . '/bootstrap.php';

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}

$GLOBALS['t_hooks'] = array();
$GLOBALS['t_ctx']   = array();

function add_action() {
	return true;
}
function add_filter( $tag, $cb, $prio = 10, $args = 1 ) {
	$GLOBALS['t_hooks'][ $tag ][] = array( $cb, $args );
	return true;
}
function add_shortcode() {
	return true;
}
function apply_filters( $tag, $value, ...$rest ) {
	foreach ( $GLOBALS['t_hooks'][ $tag ] ?? array() as $h ) {
		$value = call_user_func_array( $h[0], array_slice( array_merge( array( $value ), $rest ), 0, $h[1] ) );
	}
	return $value;
}
function is_admin() {
	return ! empty( $GLOBALS['t_ctx']['admin'] );
}
function is_feed() {
	return ! empty( $GLOBALS['t_ctx']['feed'] );
}
function is_singular( $type = '' ) {
	return ( $GLOBALS['t_ctx']['singular'] ?? '' ) === $type;
}
function get_queried_object_id() {
	return $GLOBALS['t_ctx']['queried'] ?? 0;
}
function get_post_type( $id ) {
	return $GLOBALS['t_ctx']['types'][ $id ] ?? false;
}

require_once dirname( __DIR__ ) . '/includes/npmp-calendar.php';

$ctx = function ( array $c ) {
	$GLOBALS['t_hooks'] = array( 'post_thumbnail_size' => $GLOBALS['t_hooks']['post_thumbnail_size'] );
	$GLOBALS['t_ctx']   = $c + array( 'types' => array( 10 => 'npmp_event', 11 => 'npmp_event', 20 => 'post' ) );
};

echo "Wiring\n";
check( 'Hooked on post_thumbnail_size with two arguments', array( 'npmp_event_featured_image_size', 2 ), $GLOBALS['t_hooks']['post_thumbnail_size'][0] );

echo "Single event page\n";
$ctx( array( 'singular' => 'npmp_event', 'queried' => 10 ) );
check( 'Default size becomes full', 'full', npmp_event_featured_image_size( 'post-thumbnail', 10 ) );
check( 'A size the theme named stays', 'large', npmp_event_featured_image_size( 'large', 10 ) );
check( 'An array size stays', array( 300, 200 ), npmp_event_featured_image_size( array( 300, 200 ), 10 ) );

echo "Other posts on the page\n";
check( 'Another event keeps the default', 'post-thumbnail', npmp_event_featured_image_size( 'post-thumbnail', 11 ) );
check( 'A normal post keeps the default', 'post-thumbnail', npmp_event_featured_image_size( 'post-thumbnail', 20 ) );
check( 'No post ID keeps the default', 'post-thumbnail', npmp_event_featured_image_size( 'post-thumbnail', 0 ) );

echo "Other requests\n";
$ctx( array( 'singular' => 'post', 'queried' => 20 ) );
check( 'Normal post page, normal post', 'post-thumbnail', npmp_event_featured_image_size( 'post-thumbnail', 20 ) );
check( 'Normal post page, an event in a list', 'post-thumbnail', npmp_event_featured_image_size( 'post-thumbnail', 10 ) );
$ctx( array( 'singular' => '', 'queried' => 0 ) );
check( 'Archive or list page', 'post-thumbnail', npmp_event_featured_image_size( 'post-thumbnail', 10 ) );
$ctx( array( 'singular' => 'npmp_event', 'queried' => 10, 'admin' => true ) );
check( 'Admin', 'post-thumbnail', npmp_event_featured_image_size( 'post-thumbnail', 10 ) );
$ctx( array( 'singular' => 'npmp_event', 'queried' => 10, 'feed' => true ) );
check( 'Feed', 'post-thumbnail', npmp_event_featured_image_size( 'post-thumbnail', 10 ) );

echo "Filter\n";
$ctx( array( 'singular' => 'npmp_event', 'queried' => 10 ) );
$seen = array();
add_filter(
	'npmp_event_featured_image_size',
	function ( $picked, $id, $asked ) use ( &$seen ) {
		$seen = array( $picked, $id, $asked );
		return $asked;
	},
	10,
	3
);
check( 'Opt-out: returning the theme size keeps it', 'post-thumbnail', npmp_event_featured_image_size( 'post-thumbnail', 10 ) );
check( 'Filter gets picked size, post ID, asked size', array( 'full', 10, 'post-thumbnail' ), $seen );
add_filter( 'npmp_event_featured_image_size', function () {
	return 'medium_large';
}, 11, 3 );
check( 'Forcing a size', 'medium_large', npmp_event_featured_image_size( 'post-thumbnail', 10 ) );
$seen = array();
npmp_event_featured_image_size( 'post-thumbnail', 20 );
check( 'Filter never runs for a normal post', array(), $seen );

echo "\n$pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );
