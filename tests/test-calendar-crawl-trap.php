<?php
/**
 * Calendar crawl trap (includes/npmp-calendar.php).
 *
 * Crawlers followed Next to 2039 on one site (2,144 URLs, every one a 200).
 * The calendar now stops its navigation one month past the first and last
 * event, marks every navigation link rel="nofollow", answers a bad view or
 * date with a 404, and marks parameter views noindex,follow.
 *
 * Run: php tests/test-calendar-crawl-trap.php
 */

require_once __DIR__ . '/bootstrap.php';

$GLOBALS['t_options']   = array();
$GLOBALS['t_transient'] = false;
$GLOBALS['t_db_rows']   = 0;
$GLOBALS['t_row']       = array( 'first_start' => '2026-03-10 18:00:00', 'last_start' => '2026-09-20 19:00:00', 'last_end' => '2026-09-20 21:00:00' );
$GLOBALS['t_actions']   = array();
$GLOBALS['t_status']    = null;
$GLOBALS['t_404']       = false;
$GLOBALS['t_removed']   = array();
$GLOBALS['t_post']      = null;
$GLOBALS['t_singular']  = true;

class T_WP_Post {
	public $ID           = 7;
	public $post_content = '[npmp_calendar]';
}
class WP_Post extends T_WP_Post {}
class T_WP_Query {
	public function set_404() {
		$GLOBALS['t_404'] = true;
	}
}
class T_WPDB {
	public $postmeta = 'wp_postmeta';
	public $posts    = 'wp_posts';
	public function prepare( $sql ) {
		return $sql;
	}
	public function get_row() {
		$GLOBALS['t_db_rows']++;
		return $GLOBALS['t_row'];
	}
}
$wpdb     = new T_WPDB();
$wp_query = new T_WP_Query();
define( 'ARRAY_A', 'ARRAY_A' );
define( 'DAY_IN_SECONDS', 86400 );

function get_option( $name, $default = false ) {
	return array_key_exists( $name, $GLOBALS['t_options'] ) ? $GLOBALS['t_options'][ $name ] : $default;
}
function get_transient() {
	return $GLOBALS['t_transient'];
}
function set_transient( $k, $v ) {
	$GLOBALS['t_transient'] = $v;
	return true;
}
function delete_transient() {
	$GLOBALS['t_transient'] = false;
	return true;
}
function add_action( $hook, $fn ) {
	$GLOBALS['t_actions'][] = array( $hook, $fn );
	return true;
}
function add_filter( $hook, $fn ) {
	$GLOBALS['t_actions'][] = array( $hook, $fn );
	return true;
}
function remove_action( $hook, $fn ) {
	$GLOBALS['t_removed'][] = array( $hook, $fn );
}
function add_shortcode() {
	return true;
}
function apply_filters( $hook, $value ) {
	return $value;
}
function wp_timezone() {
	return new DateTimeZone( 'America/Los_Angeles' );
}
function wp_unslash( $v ) {
	return $v;
}
function sanitize_text_field( $v ) {
	return trim( (string) $v );
}
function esc_attr( $t ) {
	return $t;
}
function esc_attr__( $t ) {
	return $t;
}
function esc_url( $u ) {
	return $u;
}
function remove_query_arg() {
	return '/events-calendar/';
}
function add_query_arg( $args, $base ) {
	return $base . '?' . http_build_query( $args );
}
function wp_date( $format, $ts, $tz = null ) {
	return ( new DateTimeImmutable( '@' . $ts ) )->setTimezone( $tz ? $tz : new DateTimeZone( 'UTC' ) )->format( $format );
}
function is_singular() {
	return $GLOBALS['t_singular'];
}
function get_queried_object() {
	return $GLOBALS['t_post'];
}
function has_shortcode( $content, $tag ) {
	return false !== strpos( $content, '[' . $tag );
}
function has_block( $name, $content ) {
	return false !== strpos( $content, '<!-- wp:' . $name );
}
function status_header( $code ) {
	$GLOBALS['t_status'] = $code;
}
function nocache_headers() {}

require_once dirname( __DIR__ ) . '/includes/npmp-calendar.php';

$tz = new DateTimeZone( 'America/Los_Angeles' );
// Freeze "now" by putting the events around the real current month, so the
// current-month rule stays out of the way in most cases.
$now = new DateTimeImmutable( 'now', $tz );

function set_events( $first, $last ) {
	$GLOBALS['t_transient'] = false;
	$GLOBALS['t_row']       = array( 'first_start' => $first, 'last_start' => $last, 'last_end' => '' );
}
function req( $get ) {
	$_GET = $get;
	$GLOBALS['t_status'] = null;
	$GLOBALS['t_404']    = false;
}
$post          = new WP_Post();
$GLOBALS['t_post'] = $post;

echo "Date parsing\n";
check( 'a real date parses', '2026-06-10', npmp_calendar_parse_date( '2026-06-10', $tz )->format( 'Y-m-d' ) );
check( 'Feb 31 is rejected, not rolled to March', null, npmp_calendar_parse_date( '2026-02-31', $tz ) );
check( 'garbage is rejected', null, npmp_calendar_parse_date( 'zzz', $tz ) );
check( 'month 13 is rejected', null, npmp_calendar_parse_date( '2026-13-01', $tz ) );
check( 'year 2150 is rejected', null, npmp_calendar_parse_date( '2150-01-01', $tz ) );
check( 'year 1900 is rejected', null, npmp_calendar_parse_date( '1900-01-01', $tz ) );
check( 'a date with a time is rejected', null, npmp_calendar_parse_date( '2026-06-10 10:00', $tz ) );

echo "Bounds\n";
set_events( '2026-03-10 18:00:00', '2026-09-20 21:00:00' );
$b = npmp_calendar_date_bounds();
check( 'one month before the first event, or the current month if earlier', min( '2026-02', $now->format( 'Y-m' ) ), $b['min'] );
check( 'one month after the last event, or the current month if later', max( '2026-10', $now->format( 'Y-m' ) ), $b['max'] );
$GLOBALS['t_db_rows'] = 0;
npmp_calendar_date_bounds();
npmp_calendar_date_bounds();
check( 'the cache answers the next calls without a query', 0, $GLOBALS['t_db_rows'] );
set_events( '', '' );
$b = npmp_calendar_date_bounds();
check( 'no events: the current month only (min)', $now->format( 'Y-m' ), $b['min'] );
check( 'no events: the current month only (max)', $now->format( 'Y-m' ), $b['max'] );
set_events( '2012-01-05 09:00:00', '2039-06-10 10:00:00' );
$b = npmp_calendar_date_bounds();
check( 'an event in 2039 still allows 2039-07 and no later (max)', '2039-07', $b['max'] );
check( 'an event in 2012 allows 2011-12 (min)', '2011-12', $b['min'] );
npmp_calendar_flush_bounds_on_meta( 1, 5, '_npmp_event_start' );
check( 'an event date change drops the cache', false, $GLOBALS['t_transient'] );
set_events( '2026-03-10 18:00:00', '2026-09-20 21:00:00' );
npmp_calendar_date_bounds();
npmp_calendar_flush_bounds_on_meta( 1, 5, 'some_other_key' );
check( 'an unrelated meta key keeps the cache', true, is_array( $GLOBALS['t_transient'] ) );

echo "Navigation stops at the event range\n";
set_events( '2026-03-10 18:00:00', '2026-03-20 21:00:00' );
$b      = npmp_calendar_date_bounds();
$edge   = new DateTimeImmutable( $b['max'] . '-15', $tz );
$html   = npmp_calendar_render_toolbar( 'month', $edge, $tz, '' );
check( 'at the last month, Next is not a link', false, strpos( $html, 'aria-label="Next"' ) !== false && preg_match( '/<a[^>]*aria-label="Next"/', $html ) === 1 );
check( 'at the last month, Next year is not a link', 0, preg_match( '/<a[^>]*aria-label="Next year"/', $html ) );
check( 'at the last month, Next stays as a disabled span', 1, preg_match( '/<span[^>]*aria-disabled="true"[^>]*aria-label="Next"/', $html ) );
$edge = new DateTimeImmutable( $b['min'] . '-15', $tz );
$html = npmp_calendar_render_toolbar( 'month', $edge, $tz, '' );
check( 'at the first month, Previous is not a link', 0, preg_match( '/<a[^>]*aria-label="Previous"/', $html ) );
check( 'at the first month, Previous year is not a link', 0, preg_match( '/<a[^>]*aria-label="Previous year"/', $html ) );
$mid  = new DateTimeImmutable( '2026-03-15', $tz );
set_events( '2025-01-10 10:00:00', '2030-01-10 10:00:00' );
$html = npmp_calendar_render_toolbar( 'month', $mid, $tz, '' );
check( 'mid range: Previous is a link', 1, preg_match( '/<a[^>]*aria-label="Previous"/', $html ) );
check( 'mid range: Next year is a link', 1, preg_match( '/<a[^>]*aria-label="Next year"/', $html ) );
$html = npmp_calendar_render_toolbar( 'week', new DateTimeImmutable( '2030-02-25', $tz ), $tz, '' );
check( 'week view at the end: Next week is not a link', 0, preg_match( '/<a[^>]*aria-label="Next"/', $html ) );
check( 'week view at the end: Next year is not a link', 0, preg_match( '/<a[^>]*aria-label="Next year"/', $html ) );

echo "rel=nofollow on every navigation link\n";
$html = npmp_calendar_render_toolbar( 'month', $mid, $tz, '', false );
preg_match_all( '/<a\b[^>]*>/', $html, $m );
check( 'the toolbar has links', true, count( $m[0] ) >= 8 );
$bad = array_filter( $m[0], static function ( $a ) {
	return false === strpos( $a, 'rel="nofollow"' );
} );
check( 'no toolbar link lacks rel="nofollow"', array(), array_values( $bad ) );
check( 'Today carries it', 1, preg_match( '/<a class="npmp-cal-today"[^>]*rel="nofollow"/', $html ) );
check( 'the three view links carry it', 3, preg_match_all( '#<div class="npmp-calendar-views">.*#', $html, $x ) ? substr_count( $x[0][0], 'rel="nofollow"' ) : 0 );
// Pro's tests/rig/group-events.php matches href="..." aria-label="Next", so rel goes after title.
check( 'aria-label still follows href on Next (Pro rig)', 1, preg_match( '/href="[^"]*npmp_date=[^"]*" aria-label="Next"/', $html ) );
$edge = new DateTimeImmutable( '2030-02-15', $tz );
$html = npmp_calendar_render_toolbar( 'month', $edge, $tz, '' );
check( 'a disabled button carries role="link", so its aria-label is allowed', 0, preg_match( '/<span(?![^>]*role="link")[^>]*aria-disabled/', $html ) );
$list = npmp_calendar_render_toolbar( 'list', $mid, $tz, '' );
check( 'list view: view links carry it', 3, substr_count( $list, 'rel="nofollow"' ) );

echo "Request validity and the 404\n";
set_events( '2026-03-10 18:00:00', '2026-09-20 21:00:00' );
$in = $now->format( 'Y-m-d' );
req( array() );
check( 'no parameters: valid', true, npmp_calendar_request_is_valid() );
req( array( 'npmp_view' => 'month', 'npmp_date' => $in ) );
check( 'today, month view: valid', true, npmp_calendar_request_is_valid() );
req( array( 'npmp_view' => 'month', 'npmp_date' => '2039-06-10' ) );
check( '2039 month view: invalid', false, npmp_calendar_request_is_valid() );
req( array( 'npmp_view' => 'list', 'npmp_date' => '2018-09-01' ) );
check( '2018 list view: invalid', false, npmp_calendar_request_is_valid() );
req( array( 'npmp_view' => 'week', 'npmp_date' => '2033-12-08' ) );
check( '2033 week view: invalid', false, npmp_calendar_request_is_valid() );
req( array( 'npmp_view' => 'bogus', 'npmp_date' => $in ) );
check( 'unknown view: invalid', false, npmp_calendar_request_is_valid() );
req( array( 'npmp_view' => 'month', 'npmp_date' => 'zzz' ) );
check( 'malformed date: invalid', false, npmp_calendar_request_is_valid() );
req( array( 'npmp_view' => 'month', 'npmp_date' => '2026-02-31' ) );
check( 'impossible date: invalid', false, npmp_calendar_request_is_valid() );
req( array( 'npmp_view' => '' ) );
check( 'empty view: invalid', false, npmp_calendar_request_is_valid() );
req( array( 'npmp_view' => array( 'month' ) ) );
check( 'array view: invalid', false, npmp_calendar_request_is_valid() );
req( array( 'npmp_date' => $in, 'npmp_month' => 'junk' ) );
check( 'a good date with a junk legacy month: invalid', false, npmp_calendar_request_is_valid() );
req( array( 'npmp_month' => '2039-06' ) );
check( 'legacy month out of range: invalid', false, npmp_calendar_request_is_valid() );
req( array( 'npmp_month' => substr( $in, 0, 7 ) ) );
check( 'legacy month in range: valid', true, npmp_calendar_request_is_valid() );

req( array( 'npmp_view' => 'month', 'npmp_date' => '2039-06-10' ) );
npmp_calendar_template_redirect();
check( 'out of range: status 404', 404, $GLOBALS['t_status'] );
check( 'out of range: the query is a 404', true, $GLOBALS['t_404'] );
check( 'out of range: canonical redirect is removed', true, (bool) $GLOBALS['t_removed'] );
req( array( 'npmp_view' => 'month', 'npmp_date' => $in ) );
npmp_calendar_template_redirect();
check( 'in range: no status change', null, $GLOBALS['t_status'] );
req( array() );
npmp_calendar_template_redirect();
check( 'base page: no status change', null, $GLOBALS['t_status'] );
$GLOBALS['t_post']->post_content = 'No calendar here';
req( array( 'npmp_view' => 'month', 'npmp_date' => '2039-06-10' ) );
npmp_calendar_template_redirect();
check( 'a page without the calendar is left alone', null, $GLOBALS['t_status'] );
$GLOBALS['t_post']->post_content = '<!-- wp:nonprofit-manager/calendar /-->';
req( array( 'npmp_date' => 'zzz' ) );
npmp_calendar_template_redirect();
check( 'the calendar block counts', 404, $GLOBALS['t_status'] );
$GLOBALS['t_post']->post_content = 'Page picked in settings';
$GLOBALS['t_options']['npmp_calendar_page_id'] = 7;
req( array( 'npmp_date' => 'zzz' ) );
npmp_calendar_template_redirect();
check( 'the page set in Events settings counts', 404, $GLOBALS['t_status'] );
$GLOBALS['t_options'] = array();
$GLOBALS['t_post']->post_content = '[npmp_calendar]';
$GLOBALS['t_singular'] = false;
req( array( 'npmp_date' => 'zzz' ) );
npmp_calendar_template_redirect();
check( 'an archive request is left alone', null, $GLOBALS['t_status'] );
$GLOBALS['t_singular'] = true;

echo "Robots\n";
req( array() );
check( 'base page: robots untouched', array( 'max-image-preview' => 'large' ), npmp_calendar_filter_robots( array( 'max-image-preview' => 'large' ) ) );
req( array( 'npmp_view' => 'week', 'npmp_date' => $in ) );
$r = npmp_calendar_filter_robots( array( 'index' => true, 'max-image-preview' => 'large' ) );
check( 'parameter view: noindex', true, ! empty( $r['noindex'] ) && ! isset( $r['index'] ) );
check( 'parameter view: follow', true, ! empty( $r['follow'] ) );
req( array( 'npmp_groups' => array( 'art' ) ) );
$r = npmp_calendar_filter_robots( array() );
check( 'Pro group filter view: noindex', true, ! empty( $r['noindex'] ) );
$hooked = array_filter( $GLOBALS['t_actions'], static function ( $a ) {
	return 'wp_robots' === $a[0] && 'npmp_calendar_filter_robots' === $a[1];
} );
check( 'the filter is hooked to wp_robots', 1, count( $hooked ) );
$hooked = array_filter( $GLOBALS['t_actions'], static function ( $a ) {
	return 'template_redirect' === $a[0] && 'npmp_calendar_template_redirect' === $a[1];
} );
check( 'the 404 check is hooked to template_redirect', 1, count( $hooked ) );

echo "Plugin sets no noindex on the base page\n";
$src = file_get_contents( dirname( __DIR__ ) . '/includes/npmp-calendar.php' );
check( 'the calendar file only sends X-Robots-Tag behind a parameter check', true, 1 === substr_count( $src, "header( 'X-Robots-Tag" ) );

echo "\n$pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );
