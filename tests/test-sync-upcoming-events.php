<?php
/**
 * A change to the site's event emails reaches every upcoming event. The query
 * stopped at 500, and 50 groups with a year of monthly meetings are 600.
 *
 * Run: php tests/test-sync-upcoming-events.php
 */

require_once __DIR__ . '/bootstrap.php';

$GLOBALS['t_synced'] = array();
function add_action() {}
function add_filter() {}
function apply_filters( $hook, $value ) {
	return $value;
}
function wp_date( $format, $ts ) {
	return gmdate( $format, $ts );
}
function get_posts( $args ) {
	$ids = range( 1, 700 );
	return $args['posts_per_page'] > 0 ? array_slice( $ids, 0, $args['posts_per_page'] ) : $ids;
}
// npmp_scheduled_emails_sync_event() reads the event first and stops on null.
function get_post( $id ) {
	$GLOBALS['t_synced'][ (int) $id ] = true;
	return null;
}
$GLOBALS['wpdb'] = new class() {
	public $prefix = 'wp_';
	public function get_col( $sql ) {
		return array( '700', '901' );
	}
	public function get_results( $sql ) {
		return array();
	}
	public function prepare( $sql, ...$args ) {
		return $sql;
	}
};
require_once dirname( __DIR__ ) . '/includes/npmp-scheduled-emails.php';

npmp_scheduled_emails_sync_upcoming_events();
$ok = 701 === count( $GLOBALS['t_synced'] ) && isset( $GLOBALS['t_synced'][501], $GLOBALS['t_synced'][901] );
echo $ok ? "PASS  all 700 upcoming events and the 1 past event with a waiting email\n" : 'FAIL  synced ' . count( $GLOBALS['t_synced'] ) . "\n";
exit( $ok ? 0 : 1 );
