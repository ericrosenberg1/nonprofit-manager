<?php
/**
 * The "Subscribe in your calendar app" link on a calendar that isn't narrowed
 * to a group, the ?category= iCal feed it points at, and the setting
 * (includes/npmp-calendar.php).
 *
 * Run: php tests/test-calendar-subscribe.php
 */

require_once __DIR__ . '/bootstrap.php';

$GLOBALS['t_options'] = array();
$GLOBALS['t_filters'] = array();

function get_option( $name, $default = false ) {
	return array_key_exists( $name, $GLOBALS['t_options'] ) ? $GLOBALS['t_options'][ $name ] : $default;
}
function apply_filters( $hook, $value, ...$args ) {
	foreach ( $GLOBALS['t_filters'][ $hook ] ?? array() as $callback ) {
		$value = $callback( $value, ...$args );
	}
	return $value;
}
function home_url( $path = '' ) {
	return 'https://example.org' . $path;
}
function add_query_arg( $args, $url ) {
	$pairs = array();
	foreach ( $args as $k => $v ) {
		$pairs[] = $k . '=' . $v;
	}
	return $url . '?' . implode( '&', $pairs );
}
function esc_url( $url ) {
	return str_replace( '&', '&#038;', (string) $url );
}
function esc_html( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
}
function sanitize_title( $t ) {
	return trim( preg_replace( '/[^a-z0-9%_-]+/', '-', strtolower( trim( (string) $t ) ) ), '-' );
}
// Two categories exist: talks (7) and walks (3).
function get_terms( $args ) {
	$known = array(
		'talks' => 7,
		'walks' => 3,
	);
	return array_values( array_intersect_key( $known, array_flip( $args['slug'] ) ) );
}

$src = file_get_contents( dirname( __DIR__ ) . '/includes/npmp-calendar.php' );
foreach ( array( 'npmp_calendar_subscribe_link_html', 'npmp_calendar_ical_category_args' ) as $fn ) {
	preg_match( '/^function ' . $fn . '\(.*?^}\n/ms', $src, $m );
	eval( $m[0] ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- One function out of a file that registers hooks.
}

$link = static function ( $atts = array(), $category = '' ) {
	return npmp_calendar_subscribe_link_html(
		array(
			'source'   => 'calendar',
			'category' => $category,
			'atts'     => $atts,
		)
	);
};

echo "The link\n";
check( 'unset setting shows it, pointing at the site feed', '<p class="npmp-calendar-subscribe"><a href="https://example.org/?npmp-ical=1" rel="nofollow">Subscribe in your calendar app</a></p>', $link() );
check( 'a blank group attribute is no group', true, '' !== $link( array( 'group' => ' , ' ) ) );
check( 'a group calendar gets none from free', '', $link( array( 'group' => 'art' ) ) );
check( 'a category calendar links to that category', true, false !== strpos( $link( array(), 'talks, Walks' ), '?npmp-ical=1&#038;category=talks,walks"' ) );
$GLOBALS['t_options']['npmp_calendar_subscribe_link'] = 0;
check( 'the setting off hides it', '', $link() );
$GLOBALS['t_options']['npmp_calendar_subscribe_link'] = 1;
$GLOBALS['t_filters']['npmp_calendar_subscribe_label'][] = static function () {
	return 'Subscribe <all>';
};
check( 'an add-on changes the words, escaped', true, false !== strpos( $link(), '>Subscribe &lt;all&gt;</a>' ) );

echo "The feed's ?category=\n";
$base = array( 'post_type' => 'npmp_event' );
check( 'no category, the same query and cache key', $base, npmp_calendar_ical_category_args( $base, '' ) );
$args = npmp_calendar_ical_category_args( $base, 'talks,walks' );
check( 'known categories narrow by term', array( 3, 7 ), $args['tax_query'][0]['terms'] );
check( 'order in the address makes no second cache entry', $args, npmp_calendar_ical_category_args( $base, 'walks,talks,nope' ) );
$none = $base + array( 'post__in' => array( 0 ) );
check( 'an unknown category matches nothing', $none, npmp_calendar_ical_category_args( $base, 'nope' ) );
check( 'so does junk', $none, npmp_calendar_ical_category_args( $base, '!!!' ) );
check( 'and an array', $none, npmp_calendar_ical_category_args( $base, array( 'talks' ) ) );

echo "Wiring\n";
check( 'the feed applies ?category= before the add-on filter', true, false !== strpos( $src, "npmp_calendar_ical_category_args( \$args, isset( \$_GET['category'] )" ) );
check( 'the calendar prints the link above the grid', true, false !== strpos( $src, 'npmp_calendar_subscribe_link_html( $print_context ) . (string) ob_get_clean()' ) );
check( 'the settings screen saves the checkbox', true, false !== strpos( $src, "update_option( 'npmp_calendar_subscribe_link', empty( \$_POST['npmp_calendar_subscribe_link'] ) ? 0 : 1 )" ) );
check( 'the printout leaves it off', 1, preg_match( '/\.npmp-calendar-subscribe,\s*\.npmp-event-more \{\s*display: none !important;/', file_get_contents( dirname( __DIR__ ) . '/assets/css/npmp-calendar-print.css' ) ) );

printf( "\n%d passed, %d failed\n", $pass, $fail );
exit( $fail > 0 ? 1 : 0 );
