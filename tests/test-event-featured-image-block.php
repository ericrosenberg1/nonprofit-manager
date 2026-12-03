<?php
/**
 * The Featured Image block on a single event page (includes/npmp-calendar.php,
 * npmp_event_featured_image_block_data()).
 *
 * Twenty Twenty-Five's single template prints core/post-featured-image with
 * aspectRatio 3/2, and the block crops through object-fit: cover. On the
 * queried event's own page, outside any Query Loop, we drop aspectRatio and
 * height so the whole image shows. Archives, other posts, lists inside a Query
 * Loop, and a site that keeps the theme's size through
 * npmp_event_featured_image_size keep the crop. The real-WordPress check is
 * tests/rig/event-featured-image.php on Twenty Twenty-Five.
 *
 * Run: php tests/test-event-featured-image-block.php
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
function get_the_ID() {
	return $GLOBALS['t_ctx']['current'] ?? 0;
}
function get_post_type( $id ) {
	return 'npmp_event';
}

require_once dirname( __DIR__ ) . '/includes/npmp-calendar.php';

$keep = $GLOBALS['t_hooks'];
$ctx  = function ( array $c ) use ( $keep ) {
	$GLOBALS['t_hooks'] = $keep;
	$GLOBALS['t_ctx']   = $c;
};
$tt25  = array( 'blockName' => 'core/post-featured-image', 'attrs' => array( 'aspectRatio' => '3/2', 'height' => '300px', 'scale' => 'cover', 'sizeSlug' => 'large' ) );
$after = array( 'blockName' => 'core/post-featured-image', 'attrs' => array( 'scale' => 'cover', 'sizeSlug' => 'large' ) );
$run   = function ( $block ) {
	return apply_filters( 'render_block_data', $block, $block, null );
};

echo "Wiring\n";
check( 'Hooked on render_block_data', 'npmp_event_featured_image_block_data', $keep['render_block_data'][0][0] ?? '' );
check( 'Leaves a post template on render_block_core/post-template', 'npmp_event_image_leave_loop', $keep['render_block_core/post-template'][0][0] ?? '' );

echo "Single event page\n";
$ctx( array( 'singular' => 'npmp_event', 'queried' => 10, 'current' => 10 ) );
check( 'Drops aspectRatio and height, keeps scale and sizeSlug', $after, $run( $tt25 ) );
check( 'A block with no attrs stays valid', array( 'blockName' => 'core/post-featured-image', 'attrs' => array() ), $run( array( 'blockName' => 'core/post-featured-image' ) ) );
check( 'Another block keeps its attributes', array( 'blockName' => 'core/image', 'attrs' => array( 'aspectRatio' => '3/2' ) ), $run( array( 'blockName' => 'core/image', 'attrs' => array( 'aspectRatio' => '3/2' ) ) ) );

echo "Query Loop on the event page\n";
$run( array( 'blockName' => 'core/post-template', 'attrs' => array() ) );
check( 'Inside a post template the crop stays', $tt25, $run( $tt25 ) );
apply_filters( 'render_block_core/post-template', '<ul></ul>' );
check( 'After the post template the event image uncrops again', $after, $run( $tt25 ) );
apply_filters( 'render_block_core/post-template', '' );
check( 'An extra leave never goes below zero', 0, npmp_event_image_loop_depth() );
$ctx( array( 'singular' => 'npmp_event', 'queried' => 10, 'current' => 11 ) );
check( 'Another event as the current post keeps the crop', $tt25, $run( $tt25 ) );

echo "Other requests\n";
$ctx( array( 'singular' => 'post', 'queried' => 20, 'current' => 20 ) );
check( 'A normal post keeps the crop', $tt25, $run( $tt25 ) );
$ctx( array( 'singular' => '', 'queried' => 0, 'current' => 10 ) );
check( 'An archive keeps the crop', $tt25, $run( $tt25 ) );
$ctx( array( 'singular' => 'npmp_event', 'queried' => 10, 'current' => 10, 'admin' => true ) );
check( 'Admin keeps the crop', $tt25, $run( $tt25 ) );
$ctx( array( 'singular' => 'npmp_event', 'queried' => 10, 'current' => 10, 'feed' => true ) );
check( 'A feed keeps the crop', $tt25, $run( $tt25 ) );

echo "Off switches\n";
$ctx( array( 'singular' => 'npmp_event', 'queried' => 10, 'current' => 10 ) );
add_filter( 'npmp_event_featured_image_size', function ( $picked, $id, $asked ) {
	return $asked;
}, 10, 3 );
check( 'Keeping the theme size through npmp_event_featured_image_size keeps the crop', $tt25, $run( $tt25 ) );
$ctx( array( 'singular' => 'npmp_event', 'queried' => 10, 'current' => 10 ) );
$seen = array();
add_filter( 'npmp_event_featured_image_uncrop', function ( $on, $id ) use ( &$seen ) {
	$seen = array( $on, $id );
	return false;
}, 10, 2 );
check( 'npmp_event_featured_image_uncrop false keeps the crop', $tt25, $run( $tt25 ) );
check( 'The uncrop filter gets true and the event ID', array( true, 10 ), $seen );

echo "\n$pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );
