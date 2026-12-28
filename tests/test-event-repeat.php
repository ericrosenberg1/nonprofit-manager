<?php
/**
 * Repeating events (includes/npmp-event-repeat.php): the date math, and
 * making dates against a small in-memory WordPress. The real edit screens,
 * overlapping requests, and event emails are in tests/rig/event-repeat.php.
 *
 * Run: php tests/test-event-repeat.php
 */

require_once __DIR__ . '/bootstrap.php';

define( 'EMPTY_TRASH_DAYS', 30 );
define( 'ACTIVITYPUB_CONTENT_VISIBILITY_LOCAL', 'local' );

#[AllowDynamicProperties]
class WP_Post { // phpcs:ignore
	public function __construct( $row ) {
		foreach ( $row as $k => $v ) {
			$this->$k = $v;
		}
	}
}
class WP_Error { // phpcs:ignore
	public $message;
	public function __construct( $code, $message ) {
		$this->message = $message;
	}
	public function get_error_message() {
		return $this->message;
	}
}
#[AllowDynamicProperties]
class T_Wpdb { // phpcs:ignore
	public $term_relationships = 'tr';
	public $term_taxonomy      = 'tt';
	public function prepare( $sql, ...$args ) {
		return $args;
	}
	public function get_col( $args ) {
		return $GLOBALS['t_raw_terms'][ $args[0] ] ?? array();
	}
	public function insert( $table, $row ) {
		$GLOBALS['t_raw_terms'][ $row['object_id'] ][] = $row['term_taxonomy_id'];
	}
	public function delete( $table, $row ) {
		$GLOBALS['t_raw_terms'][ $row['object_id'] ] = array_values( array_diff( $GLOBALS['t_raw_terms'][ $row['object_id'] ], array( $row['term_taxonomy_id'] ) ) );
	}
}
$wpdb          = new T_Wpdb();
$t_posts       = array();
$t_meta        = array();
$t_terms       = array();
$t_raw_terms   = array();
$t_locks       = array();
$t_cron        = array();
$t_transitions = array();
$t_seconds     = 100;
$t_deny        = array();
$t_crash_at    = 0;

function add_action( ...$a ) {}
function add_filter( ...$a ) {}
function remove_filter( ...$a ) {}
function has_filter( ...$a ) {
	return false;
}
function do_action( ...$a ) {}
function apply_filters( $hook, $value, ...$rest ) {
	return 'npmp_event_repeat_seconds' === $hook ? $GLOBALS['t_seconds'] : $value;
}
function _n( $one, $many, $n, $d = '' ) {
	return 1 === $n ? $one : $many;
}
function home_url( $p = '' ) {
	return 'https://example.org' . $p;
}
function is_wp_error( $x ) {
	return $x instanceof WP_Error;
}
function wp_slash( $v ) {
	return is_array( $v ) ? array_map( 'wp_slash', $v ) : ( is_string( $v ) ? addslashes( $v ) : $v );
}
function wp_unslash( $v ) {
	return is_array( $v ) ? array_map( 'wp_unslash', $v ) : ( is_string( $v ) ? stripslashes( $v ) : $v );
}
function maybe_unserialize( $v ) {
	return is_string( $v ) && preg_match( '/^[aObis]:/', $v ) ? unserialize( $v ) : $v;
}
function sanitize_title( $t ) {
	return trim( strtolower( preg_replace( '/[^a-z0-9]+/i', '-', $t ) ), '-' );
}
function _truncate_post_slug( $slug, $length ) {
	return rtrim( substr( $slug, 0, $length ), '-' );
}
function current_time( $f ) {
	return '2026-06-15 12:00:00';
}
function current_user_can( $cap, $id = 0 ) {
	return ! in_array( $id, $GLOBALS['t_deny'], true );
}
function wp_defer_term_counting( $d ) {}
function clean_post_cache( $id ) {}
function get_post( $id ) {
	$id = $id instanceof WP_Post ? $id->ID : (int) $id;
	return isset( $GLOBALS['t_posts'][ $id ] ) ? new WP_Post( $GLOBALS['t_posts'][ $id ] ) : null;
}
function get_post_type( $id ) {
	return $GLOBALS['t_posts'][ $id ]['post_type'] ?? false;
}
function get_post_status( $id ) {
	return $GLOBALS['t_posts'][ $id ]['post_status'] ?? false;
}
function get_post_meta( $id, $key = '', $single = false ) {
	$all = $GLOBALS['t_meta'][ $id ] ?? array();
	if ( '' === $key ) {
		return array_map( static function ( $v ) { return array( is_array( $v ) ? serialize( $v ) : $v ); }, $all );
	}
	return $all[ $key ] ?? '';
}
function update_post_meta( $id, $key, $value ) {
	$GLOBALS['t_meta'][ $id ][ $key ] = wp_unslash( $value );
}
function delete_post_meta( $id, $key ) {
	unset( $GLOBALS['t_meta'][ $id ][ $key ] );
}
// The side effects on publish, with the marks they check, and what the
// request's form held when they ran.
function t_transition( $id, $old ) {
	$post = $GLOBALS['t_posts'][ $id ];
	if ( $old !== $post['post_status'] ) {
		$GLOBALS['t_transitions'][] = array(
			'id'    => $id,
			'to'    => $post['post_status'],
			'copy'  => npmp_event_repeat_is_copy( $id ),
			'start' => $GLOBALS['t_meta'][ $id ]['_npmp_event_start'] ?? '',
			'terms' => $GLOBALS['t_terms'][ $id ] ?? array(),
			'form'  => count( $_POST ),
			'ap'    => $GLOBALS['t_meta'][ $id ]['activitypub_content_visibility'] ?? '',
		);
	}
}
function wp_insert_post( $row, $error = false ) {
	$row = wp_unslash( $row );
	$id  = count( $GLOBALS['t_posts'] ) + 1;
	foreach ( $row['meta_input'] ?? array() as $k => $v ) {
		$GLOBALS['t_meta'][ $id ][ $k ] = $v;
	}
	unset( $row['meta_input'] );
	$GLOBALS['t_posts'][ $id ] = array( 'ID' => $id ) + $row + array(
		'post_name'      => '',
		'post_content'   => '',
		'post_excerpt'   => '',
		'post_author'    => 1,
		'post_date'      => '2026-06-15 12:00:00',
		'post_date_gmt'  => '2026-06-15 12:00:00',
		'post_password'  => '',
		'comment_status' => 'closed',
		'ping_status'    => 'closed',
	);
	t_transition( $id, 'new' );
	if ( $GLOBALS['t_crash_at'] && $id === $GLOBALS['t_crash_at'] ) {
		throw new RuntimeException( 'the server died' );
	}
	return $id;
}
function wp_update_post( $row ) {
	$row = wp_unslash( $row );
	$old = $GLOBALS['t_posts'][ $row['ID'] ]['post_status'];
	unset( $row['edit_date'] );
	$GLOBALS['t_posts'][ $row['ID'] ] = array_merge( $GLOBALS['t_posts'][ $row['ID'] ], $row );
	t_transition( $row['ID'], $old );
	return $row['ID'];
}
function wp_trash_post( $id ) {
	$GLOBALS['t_posts'][ $id ]['post_status'] = 'trash';
	return true;
}
function get_posts( $args ) {
	$out = array();
	foreach ( $GLOBALS['t_posts'] as $id => $row ) {
		if ( in_array( $row['post_status'], $args['post_status'], true ) && ( $GLOBALS['t_meta'][ $id ][ $args['meta_key'] ] ?? '' ) === $args['meta_value'] ) {
			$out[] = new WP_Post( $row );
		}
	}
	return $out;
}
function taxonomy_exists( $t ) {
	return 'npmp_group' !== $t;
}
function wp_get_object_terms( $id, $tax, $args ) {
	return $GLOBALS['t_terms'][ $id ][ $tax ] ?? array();
}
function wp_set_object_terms( $id, $terms, $tax, $append ) {
	$GLOBALS['t_terms'][ $id ][ $tax ] = $terms;
}
function npmp_mail_queue_lock( $name, $ttl ) {
	if ( isset( $GLOBALS['t_locks'][ $name ] ) ) {
		return false;
	}
	$GLOBALS['t_locks'][ $name ] = 1;
	return true;
}
function npmp_mail_queue_lock_refresh( $name ) {
	return isset( $GLOBALS['t_locks'][ $name ] );
}
function npmp_mail_queue_unlock( $name ) {
	unset( $GLOBALS['t_locks'][ $name ] );
}
function npmp_cron_guard_fresh_list() {
	return array();
}
function wp_clear_scheduled_hook( $hook, $args ) {
	unset( $GLOBALS['t_cron'][ $args[0] ] );
}
function wp_schedule_single_event( $time, $hook, $args ) {
	$GLOBALS['t_cron'][ $args[0] ] = $hook;
}
function npmp_get_event_details( $id, $private = false ) {
	return array(
		'start' => $GLOBALS['t_meta'][ $id ]['_npmp_event_start'] ?? '',
		'end'   => $GLOBALS['t_meta'][ $id ]['_npmp_event_end'] ?? '',
	);
}

require_once dirname( __DIR__ ) . '/includes/npmp-event-repeat.php';

echo "Monthly by weekday\n";
check( 'first Monday across a year end', array( '2026-11-02', '2026-12-07', '2027-01-04', '2027-02-01', '2027-03-01' ), npmp_event_repeat_slots( '2026-11-02', 'monthly_weekday', '', 5 ) );
check( 'fourth Thursday', array( '2026-10-22', '2026-11-26', '2026-12-24' ), npmp_event_repeat_slots( '2026-10-22', 'monthly_weekday', '', 3 ) );
check( 'last Monday, in 4- and 5-Monday months', array( '2026-10-26', '2026-11-30', '2026-12-28', '2027-01-25', '2027-02-22' ), npmp_event_repeat_slots( '2026-10-26', 'monthly_last', '', 5 ) );
check( 'fifth Monday skips months without one', array( '2026-11-30', '2027-03-29', '2027-05-31' ), npmp_event_repeat_slots( '2026-11-30', 'monthly_weekday', '', 3 ) );

echo "Monthly by date, weekly, and yearly\n";
check( 'the 31st skips short months and stays the 31st', array( '2026-12-31', '2027-01-31', '2027-03-31', '2027-05-31' ), npmp_event_repeat_slots( '2026-12-31', 'monthly_date', '', 4 ) );
check( 'the 30th skips only February', array( '2027-01-30', '2027-03-30', '2027-04-30' ), npmp_event_repeat_slots( '2027-01-30', 'monthly_date', '', 3 ) );
check( 'February 29 comes every leap year', array( '2028-02-29', '2032-02-29', '2036-02-29' ), npmp_event_repeat_slots( '2028-02-29', 'yearly', '', 3 ) );
check( 'and 2100 has none', array( '2096-02-29', '2104-02-29' ), npmp_event_repeat_slots( '2096-02-29', 'yearly', '', 2 ) );
check( 'weekly across a year end', array( '2026-12-28', '2027-01-04', '2027-01-11' ), npmp_event_repeat_slots( '2026-12-28', 'weekly', '', 3 ) );
check( 'every 2 weeks across the London clock change', array( '2026-10-12', '2026-10-26', '2026-11-09' ), npmp_event_repeat_slots( '2026-10-12', 'biweekly', '', 3 ) );

echo "Ends, caps, and bad input\n";
check( 'an end date on a slot counts', array( '2026-11-02', '2026-12-07' ), npmp_event_repeat_slots( '2026-11-02', 'monthly_weekday', '', 60, '2026-12-07' ) );
check( 'never more than 60', 60, count( npmp_event_repeat_slots( '2026-11-02', 'weekly', '', 5000 ) ) );
check( 'an end date far off stops at 60', 60, count( npmp_event_repeat_choice_slots( '2026-11-02', npmp_event_repeat_clean_choice( array( 'freq' => 'weekly', 'ends' => 'until', 'until' => '2099-01-01' ) ) ) ) );
check( 'dates after a day', array( '2027-01-04', '2027-02-01' ), npmp_event_repeat_slots( '2026-11-02', 'monthly_weekday', '2026-12-07', 2 ) );
check( 'no such first day', array(), npmp_event_repeat_slots( '2026-02-30', 'weekly', '', 5 ) );
check( 'no such pattern', array(), npmp_event_repeat_slots( '2026-11-02', 'daily', '', 5 ) );
check( 'a choice of 500 becomes 60', 60, npmp_event_repeat_clean_choice( array( 'freq' => 'weekly', 'count' => '500' ) )['count'] );
check( 'no count becomes 12', 12, npmp_event_repeat_clean_choice( array( 'freq' => 'weekly', 'count' => '' ) )['count'] );
check( 'a bad end date falls back to a count', 'count', npmp_event_repeat_clean_choice( array( 'freq' => 'weekly', 'ends' => 'until', 'until' => 'soon' ) )['ends'] );
check( 'does not repeat', null, npmp_event_repeat_clean_choice( array( 'freq' => '' ) ) );
check( 'arrays where text belongs', null, npmp_event_repeat_clean_choice( array( 'freq' => array( 'weekly' ) ) ) );

echo "Words\n";
check( 'first Monday', 'Monthly, first Monday', npmp_event_repeat_label( 'monthly_weekday', '2026-11-02' ) );
check( 'last Monday', 'Monthly, last Monday', npmp_event_repeat_label( 'monthly_last', '2026-10-26' ) );
check( 'the day', 'Monthly, on day 31', npmp_event_repeat_label( 'monthly_date', '2026-12-31' ) );
check( 'Oct 25, 2026 is in the last week', true, npmp_event_repeat_in_last_week( '2026-10-25' ) );
check( 'Oct 24, 2026 is not', false, npmp_event_repeat_in_last_week( '2026-10-24' ) );
check( '"last" on a date moved to the first week', 'monthly_weekday', npmp_event_repeat_fit_freq( 'monthly_last', '2026-11-02' ) );

echo "Times: the wall clock stays, the clock change moves UTC\n";
check( 'same times', array( '2026-11-02 19:00:00', '2026-11-02 21:30:00' ), npmp_event_repeat_move( '2026-10-05 19:00:00', '2026-10-05 21:30:00', '2026-11-02' ) );
check( 'past midnight', array( '2026-11-02 22:00:00', '2026-11-03 01:00:00' ), npmp_event_repeat_move( '2026-10-05 22:00:00', '2026-10-06 01:00:00', '2026-11-02' ) );
check( 'three days across the US change', array( '2026-10-31 00:00:00', '2026-11-02 23:59:00' ), npmp_event_repeat_move( '2026-10-03 00:00:00', '2026-10-05 23:59:00', '2026-10-31' ) );
check( 'no end', array( '2026-11-02 19:00:00', '' ), npmp_event_repeat_move( '2026-10-05 19:00:00', '', '2026-11-02' ) );
check( 'no start', null, npmp_event_repeat_move( '', '', '2026-11-02' ) );
foreach ( array( 'Europe/London' => array( '18:00', '19:00' ), 'America/Los_Angeles' => array( '02:00', '03:00' ) ) as $zone => $utc ) {
	$first = '2026-10-05 19:00:00';
	$next  = npmp_event_repeat_move( $first, '', npmp_event_repeat_nth( '2026-10-05', 'monthly_weekday', 2 ) )[0];
	$to    = static function ( $t ) use ( $zone ) {
		return ( new DateTimeImmutable( $t, new DateTimeZone( $zone ) ) )->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'H:i' );
	};
	check( "$zone: 7 pm in October and December, an hour apart in UTC", $utc, array( $to( $first ), $to( $next ) ) );
}

echo "Which settings go along\n";
foreach ( array( '_npmp_event_location' => true, '_npmp_sched_email' => true, '_npmp_pro_sched_emails' => true, '_npmp_event_email_template' => true, '_npmp_event_all_day' => true, '_thumbnail_id' => true, '_npmp_notification_sent' => false, '_npmp_shared_on' => false, '_npmp_share_results' => false, '_npmp_import_key' => false, '_npmp_tec_source_id' => false, '_npmp_sched_email_skips' => false, '_npmp_sched_email_updates' => false, '_npmp_event_start' => false, '_npmp_series_id' => false, '_edit_lock' => false, 'other_plugin' => false ) as $key => $goes ) {
	check( $key, $goes, npmp_event_repeat_copies_key( $key ) );
}

echo "Making the dates\n";
$_POST = array( 'npmp_event_start_date' => '2026-07-06' );
$first = wp_insert_post(
	array(
		'post_type'    => 'npmp_event',
		'post_status'  => 'draft',
		'post_title'   => 'O\\\'Brien \\\\ Art',
		'post_content' => 'Text',
		'post_name'    => 'art',
		'post_author'  => 7,
	)
);
$t_meta[ $first ] = array(
	'_npmp_event_start'       => '2026-07-06 14:00:00',
	'_npmp_event_end'         => '2026-07-06 16:00:00',
	'_npmp_event_location'    => 'Back\\slash Hall',
	'_npmp_sched_email'       => array( 'mode' => 'on' ),
	'_npmp_notification_sent' => '1',
	'_npmp_import_key'        => 'x',
	'_npmp_repeat'            => array( 'freq' => 'monthly_weekday', 'ends' => 'count', 'count' => 12 ),
);
$t_terms[ $first ]     = array( 'npmp_event_category' => array( 5 ), 'npmp_event_tag' => array( 6 ) );
$t_raw_terms[ $first ] = array( 44 );
npmp_event_repeat_create( $first );
check( 'a draft makes nothing', 1, count( $t_posts ) );
$t_posts[ $first ]['post_status'] = 'publish';
$t_transitions                    = array();
npmp_event_repeat_create( $first );
$series = npmp_event_repeat_series_id( $first );
$dates  = npmp_event_repeat_dates( $series );
check( '12 dates', 12, count( $dates ) );
check( 'the last is the first Monday of June 2027', '2027-06-07 14:00:00', $dates[11]['start'] );
$copy = $dates[1]['id'];
check( 'title with a quote and a backslash', 'O\'Brien \\ Art', $t_posts[ $copy ]['post_title'] );
check( 'a setting with a backslash', 'Back\\slash Hall', $t_meta[ $copy ]['_npmp_event_location'] );
check( 'a setting that is a list', array( 'mode' => 'on' ), $t_meta[ $copy ]['_npmp_sched_email'] );
check( 'end', '2026-08-03 16:00:00', $t_meta[ $copy ]['_npmp_event_end'] );
check( 'author', 7, $t_posts[ $copy ]['post_author'] );
check( 'address', 'art-2026-08-03', $t_posts[ $copy ]['post_name'] );
check( 'no sent mark', '', get_post_meta( $copy, '_npmp_notification_sent', true ) );
check( 'no import mark', '', get_post_meta( $copy, '_npmp_import_key', true ) );
check( 'the group link, with Pro off', array( 44 ), $t_raw_terms[ $copy ] );
$published = array_values( array_filter( $t_transitions, static function ( $t ) { return 'publish' === $t['to']; } ) );
check( 'each copy publishes once', 11, count( $published ) );
check( 'marked as a copy at that moment', 11, count( array_filter( array_column( $published, 'copy' ) ) ) );
check( 'with its own start', '2026-08-03 14:00:00', $published[0]['start'] );
check( 'its terms', array( 'npmp_event_category' => array( 5 ), 'npmp_event_tag' => array( 6 ) ), $published[0]['terms'] );
check( 'ActivityPub\'s "Do not federate"', 'local', $published[0]['ap'] );
check( 'and none of the first event\'s form', 0, array_sum( array_column( $published, 'form' ) ) );
check( 'the form comes back', '2026-07-06', $_POST['npmp_event_start_date'] );
check( 'the first event keeps no "local" mark', '', get_post_meta( $first, 'activitypub_content_visibility', true ) );
check( 'the first is no copy', false, npmp_event_repeat_is_copy( $first ) );
check( 'no lock or cron job left', array( array(), array() ), array( $t_locks, $t_cron ) );

echo "Never twice\n";
npmp_event_repeat_create( $first );
$t_meta[ $first ]['_npmp_repeat'] = array( 'freq' => 'weekly', 'ends' => 'count', 'count' => 60 );
npmp_event_repeat_create( $first );
check( 'a second save, even with a new pattern, makes nothing', 12, count( npmp_event_repeat_dates( $series ) ) );

$new_event = static function ( $freq, $count, $start ) {
	$id = wp_insert_post( array( 'post_type' => 'npmp_event', 'post_status' => 'publish', 'post_title' => 'Event' ) );
	$GLOBALS['t_meta'][ $id ] = array( '_npmp_event_start' => $start, '_npmp_repeat' => array( 'freq' => $freq, 'ends' => 'count', 'count' => $count ) );
	return $id;
};
$busy = $new_event( 'weekly', 4, '2026-07-07 09:00:00' );
$name = 'event_repeat_' . $busy . '-' . substr( md5( home_url( '/' ) ), 0, 8 );
$t_locks[ $name ] = 1;
npmp_event_repeat_create( $busy );
check( 'while another request has the lock, nothing', '', npmp_event_repeat_series_id( $busy ) );
unset( $t_locks[ $name ] );

$t_crash_at = count( $t_posts ) + 2;
try {
	npmp_event_repeat_create( $busy );
} catch ( RuntimeException $e ) {
	check( 'a request dies on the second copy', 'the server died', $e->getMessage() );
}
check( 'the form still comes back', '2026-07-06', $_POST['npmp_event_start_date'] );
check( 'a cron job waits', true, isset( $t_cron[ $busy ] ) );
$t_crash_at = 0;
npmp_event_repeat_resume( $busy );
$dates = npmp_event_repeat_dates( npmp_event_repeat_series_id( $busy ) );
check( 'cron finishes with 4', array( '2026-07-07', '2026-07-14', '2026-07-21', '2026-07-28' ), array_column( $dates, 'slot' ) );
check( 'all published, the half-made one included', array( 'publish' ), array_values( array_unique( array_column( $dates, 'status' ) ) ) );

$slow      = $new_event( 'weekly', 5, '2026-07-08 09:00:00' );
$t_seconds = 0;
npmp_event_repeat_create( $slow );
check( 'out of time: cron gets it', true, isset( $t_cron[ $slow ] ) );
$t_seconds = 100;
npmp_event_repeat_resume( $slow );
check( 'and makes the 5', 5, count( npmp_event_repeat_dates( npmp_event_repeat_series_id( $slow ) ) ) );

$one = $new_event( 'weekly', 4, '' );
npmp_event_repeat_create( $one );
check( 'no start date, no series', '', npmp_event_repeat_series_id( $one ) );

echo "This and later dates\n";
$now   = '2026-06-15 12:00:00';
$mixed = array(
	array( 'id' => 1, 'start' => '2026-04-01 10:00:00' ),
	array( 'id' => 2, 'start' => '2026-05-01 10:00:00' ),
	array( 'id' => 3, 'start' => '2026-07-01 10:00:00' ),
	array( 'id' => 4, 'start' => '2026-08-01 10:00:00' ),
);
check( 'from a past date, only dates to come', array( 3, 4 ), npmp_event_repeat_later_ids( 1, $mixed, $now ) );
check( 'from the third, only the fourth', array( 4 ), npmp_event_repeat_later_ids( 3, $mixed, $now ) );
check( 'from the last, none', array(), npmp_event_repeat_later_ids( 4, $mixed, $now ) );

$dates = npmp_event_repeat_dates( $series );
$third = $dates[2]['id'];
$t_posts[ $third ]['post_title']            = 'New title';
$t_meta[ $third ]['_npmp_event_start']      = '2026-09-07 18:15:00';
$t_meta[ $third ]['_npmp_event_end']        = '2026-09-07 19:00:00';
unset( $t_meta[ $third ]['_npmp_event_location'] );
$t_deny                                     = array( $dates[5]['id'] );
$t_posts[ $dates[4]['id'] ]['post_status']  = 'draft';
$t_meta[ $dates[4]['id'] ]['_npmp_shared_on'] = 'yes';
npmp_event_repeat_apply_later( $third );
check( 'the one before keeps its title', 'O\'Brien \\ Art', $t_posts[ $dates[1]['id'] ]['post_title'] );
check( 'the one after changes', 'New title', $t_posts[ $dates[3]['id'] ]['post_title'] );
check( 'its time changes and its day stays', '2026-10-05 18:15:00', $t_meta[ $dates[3]['id'] ]['_npmp_event_start'] );
check( 'a setting someone emptied goes', false, isset( $t_meta[ $dates[3]['id'] ]['_npmp_event_location'] ) );
check( 'a draft date stays a draft', 'draft', $t_posts[ $dates[4]['id'] ]['post_status'] );
check( 'its own share mark stays', 'yes', $t_meta[ $dates[4]['id'] ]['_npmp_shared_on'] );
check( 'a date this person can\'t edit stays', 'O\'Brien \\ Art', $t_posts[ $dates[5]['id'] ]['post_title'] );
check( 'the first stays the only one that is no copy', false, npmp_event_repeat_is_copy( $first ) );
$t_deny = array();

echo "Trash and add more\n";
check( 'moves the 2 after the tenth', array( 'moved' => 2, 'kept' => 0 ), npmp_event_repeat_trash_later( $dates[9]['id'] ) );
check( 'to the Trash', 'trash', $t_posts[ $dates[11]['id'] ]['post_status'] );
check( 'add 3', 3, npmp_event_repeat_add( $dates[9]['id'], 3 ) );
check( 'the pattern goes on from the last one', array( '2027-04-05', '2027-05-03', '2027-06-07', '2027-07-05' ), array_slice( array_column( npmp_event_repeat_dates( $series ), 'slot' ), 9 ) );
npmp_event_repeat_add( $first, 60 );
check( 'at most 60 to come', 60, count( npmp_event_repeat_dates( $series ) ) );
check( 'then a plain answer', true, is_wp_error( npmp_event_repeat_add( $first, 1 ) ) );
check( 'an event with no series', true, is_wp_error( npmp_event_repeat_add( $one, 3 ) ) );
check( 'late emails: a copy always skips', array( 'send', 'skip' ), array( npmp_event_repeat_late_mode( 'send', $first ), npmp_event_repeat_late_mode( 'send', $copy ) ) );

printf( "\n%d passed, %d failed\n", $pass, $fail );
exit( $fail ? 1 : 0 );
