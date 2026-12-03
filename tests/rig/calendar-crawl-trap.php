<?php
/**
 * Real-WordPress check of the calendar crawl trap: status codes, robots
 * directives, navigation limits, and the runaway-event slowdown.
 *
 * Needs a site served over HTTP with post-name permalinks (CLAUDE.md,
 * "Testing beyond unit tests"), the plugin active, and the calendar module on:
 *   NPMP_RIG_URL=http://127.0.0.1:8099 wp eval-file tests/rig/calendar-crawl-trap.php
 * It makes a page and three events, and deletes them again.
 */

$fails = 0;
$ok    = function ( $label, $cond ) use ( &$fails ) {
	if ( ! $cond ) {
		$fails++;
	}
	printf( "  %s  %s\n", $cond ? 'PASS' : 'FAIL', $label );
};

if ( ! function_exists( 'npmp_calendar_shortcode' ) ) {
	echo "  FAIL  calendar module is off. Turn on 'calendar' in npmp_enabled_features first.\n";
	exit( 1 );
}
$base = rtrim( (string) getenv( 'NPMP_RIG_URL' ), '/' );
if ( '' === $base ) {
	echo "  FAIL  set NPMP_RIG_URL to the rig's address.\n";
	exit( 1 );
}

$tz    = wp_timezone();
$year  = (int) ( new DateTimeImmutable( 'now', $tz ) )->format( 'Y' );
$ids   = array();
$page  = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Rig Calendar Trap', 'post_name' => 'rig-calendar-trap', 'post_content' => '[npmp_calendar]' ) );
$mk    = function ( $start, $end = '' ) use ( &$ids ) {
	$id = wp_insert_post( array( 'post_type' => 'npmp_event', 'post_status' => 'publish', 'post_title' => 'Rig event ' . $start ) );
	update_post_meta( $id, '_npmp_event_start', $start );
	if ( '' !== $end ) {
		update_post_meta( $id, '_npmp_event_end', $end );
	}
	$ids[] = $id;
	return $id;
};
$first = $mk( ( $year - 1 ) . '-03-10 18:00:00' );
$last  = $mk( ( $year + 1 ) . '-09-20 19:00:00' );
delete_transient( 'npmp_calendar_bounds' );

$get = function ( $query ) use ( $base ) {
	$res = wp_remote_get( $base . '/rig-calendar-trap/' . $query, array( 'timeout' => 60, 'redirection' => 0 ) );
	return is_wp_error( $res ) ? array( 0, array(), $res->get_error_message() ) : array( wp_remote_retrieve_response_code( $res ), wp_remote_retrieve_headers( $res ), wp_remote_retrieve_body( $res ) );
};

echo "Status codes\n";
list( $code, $headers, $body ) = $get( '' );
$ok( 'base page answers 200', 200 === $code );
$ok( 'base page has no X-Robots-Tag', empty( $headers['x-robots-tag'] ) );
$ok( 'base page robots meta has no noindex', ! preg_match( '/<meta name=.robots.[^>]*noindex/', $body ) );
list( $code ) = $get( '?npmp_view=month&npmp_date=2039-06-10' );
$ok( '2039 month view answers 404', 404 === $code );
list( $code ) = $get( '?npmp_view=list&npmp_date=2018-09-01' );
$ok( '2018 list view answers 404', 404 === $code );
list( $code ) = $get( '?npmp_view=week&npmp_date=2033-12-08' );
$ok( '2033 week view answers 404', 404 === $code );
list( $code ) = $get( '?npmp_view=bogus' );
$ok( 'unknown view answers 404', 404 === $code );
list( $code ) = $get( '?npmp_view=month&npmp_date=2026-02-31' );
$ok( 'impossible date answers 404', 404 === $code );
list( $code ) = $get( '?npmp_view=month&npmp_date=zzz' );
$ok( 'malformed date answers 404', 404 === $code );

echo "Views inside the range\n";
$mid = sprintf( '%d-06-10', $year );
foreach ( array( 'month', 'week', 'list' ) as $view ) {
	list( $code, $headers, $body ) = $get( '?npmp_view=' . $view . '&npmp_date=' . $mid );
	$ok( "$view view in range answers 200", 200 === $code );
	$ok( "$view view sends X-Robots-Tag noindex, follow", 'noindex, follow' === ( $headers['x-robots-tag'] ?? '' ) );
	$ok( "$view view robots meta says noindex and follow", (bool) preg_match( '/<meta name=.robots.[^>]*noindex[^>]*follow/', $body ) );
}
list( $code ) = $get( '?npmp_view=month&npmp_date=' . ( $year - 1 ) . '-02-01' );
$ok( 'the month before the first event answers 200', 200 === $code );
list( $code ) = $get( '?npmp_view=month&npmp_date=' . ( $year - 1 ) . '-01-01' );
$ok( 'two months before the first event answers 404', 404 === $code );
list( $code, $headers, $body ) = $get( '?npmp_view=month&npmp_date=' . ( $year + 1 ) . '-10-01' );
$ok( 'the month after the last event answers 200', 200 === $code );
$ok( 'there, Next is not a link', ! preg_match( '/<a[^>]*aria-label="Next"/', $body ) );
list( $code ) = $get( '?npmp_view=month&npmp_date=' . ( $year + 1 ) . '-11-01' );
$ok( 'two months after the last event answers 404', 404 === $code );

echo "Navigation links\n";
list( , , $body ) = $get( '?npmp_view=month&npmp_date=' . $mid );
preg_match( '#<div class="npmp-calendar-toolbar">.*?<h2#s', $body, $nav );
preg_match_all( '/<a\b[^>]*>/', $nav[0] ?? '', $links );
$ok( 'the toolbar has links', count( $links[0] ) >= 5 );
$ok( 'every toolbar link has rel="nofollow"', ! array_filter( $links[0], function ( $a ) {
	return false === strpos( $a, 'rel="nofollow"' );
} ) );
list( , , $body ) = $get( '?npmp_view=month&npmp_date=' . ( $year + 1 ) . '-10-01' );
$ok( 'a month past the last event shows an empty grid', false !== strpos( $body, 'npmp-calendar-table' ) );
// Pro's tests/rig/group-events.php reads the Next link as href="..." aria-label="Next".
list( , , $body ) = $get( '?npmp_view=month&npmp_date=' . $mid );
$ok( 'the Next link keeps aria-label right after href (Pro rig)', (bool) preg_match( '/href="[^"]*npmp_date=[^"]*" aria-label="Next"/', $body ) );
$ok( 'a disabled nav button has role="link" for its aria-label', ! preg_match( '/<span(?![^>]*role="link")[^>]*aria-disabled/', $body ) );

echo "Multi-day events across the range edge\n";
$cross = $mk( $year . '-11-28 18:00:00', $year . '-12-03 14:00:00' );
list( , , $body ) = $get( '?npmp_view=month&npmp_date=' . $year . '-12-01' );
$ok( 'an event from Nov 28 to Dec 3 shows in the December grid', false !== strpos( $body, 'Rig event ' . $year . '-11-28' ) );
list( , , $body ) = $get( '?npmp_view=week&npmp_date=' . $year . '-12-02' );
$ok( 'and in the week of Dec 2', false !== strpos( $body, 'Rig event ' . $year . '-11-28' ) );
wp_delete_post( $cross, true );
$ids = array_values( array_diff( $ids, array( $cross ) ) );

echo "A runaway event\n";
$runaway = $mk( ( $year - 1 ) . '-01-01 10:00:00', '9999-12-31 10:00:00' );
delete_transient( 'npmp_calendar_bounds' );
$t0   = microtime( true );
$days = npmp_calendar_query_events_by_day( new DateTimeImmutable( $mid, $tz ), new DateTimeImmutable( $mid, $tz ), '', $tz );
$secs = microtime( true ) - $t0;
$ok( sprintf( 'a one-day query returns fast (%.2fs)', $secs ), $secs < 3 );
$ok( 'the runaway event still shows on that day', ! empty( $days[ $mid ] ) );
$bounds = npmp_calendar_date_bounds();
$ok( 'its end date in 9999 does not stretch the bounds (' . $bounds['max'] . ')', ( $year + 1 ) . '-10' === $bounds['max'] );
list( $code ) = $get( '?npmp_view=week&npmp_date=' . $mid );
$ok( 'its week view answers 200', 200 === $code );
wp_delete_post( $runaway, true );

echo "Bounds cache\n";
delete_transient( 'npmp_calendar_bounds' );
npmp_calendar_date_bounds();
$ok( 'the bounds are cached', is_array( get_transient( 'npmp_calendar_bounds' ) ) );
update_post_meta( $last, '_npmp_event_start', ( $year + 2 ) . '-01-05 10:00:00' );
$ok( 'changing an event date drops the cache', false === get_transient( 'npmp_calendar_bounds' ) );
$ok( 'the new last month is allowed', npmp_calendar_date_in_range( new DateTimeImmutable( ( $year + 2 ) . '-02-01', $tz ) ) );
$far = ( $year + 2 ) . '-01-10';
npmp_calendar_date_bounds();
list( $code ) = $get( '?npmp_view=month&npmp_date=' . $far );
$ok( 'over HTTP, the new month answers 200', 200 === $code );
wp_trash_post( $last );
list( $code ) = $get( '?npmp_view=month&npmp_date=' . $far );
$ok( 'trash the event and its month answers 404', 404 === $code );
wp_untrash_post( $last );
wp_publish_post( $last );
list( $code ) = $get( '?npmp_view=month&npmp_date=' . $far );
$ok( 'untrash and publish it and the month answers 200 again', 200 === $code );

foreach ( $ids as $id ) {
	wp_delete_post( $id, true );
}
wp_delete_post( $page, true );
delete_transient( 'npmp_calendar_bounds' );

echo $fails ? "\n$fails FAILED\n" : "\nAll passed\n";
exit( $fails ? 1 : 0 );
