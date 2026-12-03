<?php
/**
 * The .ics on event emails is one file per event and per set of details
 * (npmp_event_ics_file() in includes/npmp-event-ics.php).
 *
 * One newsletter batch mails many readers in one request. Pro gives a
 * group's meeting link, ID, and passcode only to readers in one of the
 * event's groups, so
 * two readers of one event email can need different files. Until this fix we
 * wrote one file per event per request, and every later reader in the batch
 * got the first reader's file, a group's passcode included.
 *
 * Checked on a real WordPress in Pro's tests/rig/group-meeting-exposure.php.
 *
 * Run: php tests/test-ics-file-per-details.php
 */

require_once __DIR__ . '/bootstrap.php';
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', sys_get_temp_dir() . '/' );
}
function absint( $v ) { return abs( (int) $v ); }
function wp_timezone() { return new DateTimeZone( 'UTC' ); }
function trailingslashit( $p ) { return rtrim( $p, '/' ) . '/'; }
require_once dirname( __DIR__ ) . '/includes/npmp-ics.php';

$GLOBALS['t_meeting'] = array( 'url' => '', 'meeting_id' => '', 'passcode' => '', 'email_only' => false );
$GLOBALS['t_dir']     = sys_get_temp_dir() . '/npmp-ics-test-' . getmypid() . '/';
function add_filter( ...$a ) {}
function add_action( ...$a ) {}
function apply_filters( $hook, $value ) { return $value; }
function get_post_type( $id ) { return 'npmp_event'; }
function get_post( $id ) { return (object) array( 'ID' => (int) $id, 'post_modified_gmt' => '2026-12-01 10:00:00' ); }
function home_url( $p = '' ) { return 'https://example.org/'; }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function get_the_title( $p ) { return 'Rig Meetup'; }
function npmp_get_event_details( $id, $private = false ) { return array( 'start' => '2026-12-10 18:00:00', 'end' => '2026-12-10 19:00:00', 'location' => 'Hall' ); }
function npmp_event_meeting_details( $id ) { return $GLOBALS['t_meeting']; }
function get_temp_dir() { return $GLOBALS['t_dir']; }
function wp_generate_password( $n = 12, $s = true ) { return bin2hex( random_bytes( 8 ) ); }
function wp_mkdir_p( $d ) { return is_dir( $d ) || mkdir( $d, 0700, true ); }
function sanitize_file_name( $n ) { return preg_replace( '/[^a-z0-9\-]/i', '', (string) $n ); }
function get_post_field( $f, $id ) { return 'rig-meetup'; }
function wp_delete_file( $f ) { @unlink( $f ); }
require_once dirname( __DIR__ ) . '/includes/npmp-event-ics.php';

echo "One file per set of details\n";
$member                 = npmp_event_ics_file( 7 );
$GLOBALS['t_meeting']   = array( 'url' => 'https://zoom.example/j/1', 'meeting_id' => '123 456', 'passcode' => 'secret77', 'email_only' => true );
$with_code              = npmp_event_ics_file( 7 );
$GLOBALS['t_meeting']   = array( 'url' => '', 'meeting_id' => '', 'passcode' => '', 'email_only' => false );
$again                  = npmp_event_ics_file( 7 );
check( 'the reader with no group values gets a file', true, '' !== $member && is_readable( $member ) );
check( 'a reader with the group\'s values gets a different file', true, $with_code !== $member && false !== strpos( (string) file_get_contents( $with_code ), 'secret77' ) );
check( 'the next reader with no values gets the first file back, without the passcode', $member, $again );
check( 'and that file never holds the passcode', false, strpos( (string) file_get_contents( $again ), 'secret77' ) );
check( 'free says so to Pro', true, defined( 'NPMP_EVENT_ICS_PER_DETAILS' ) && NPMP_EVENT_ICS_PER_DETAILS );

echo "A batch with one set of details writes one file\n";
// The file key is a hash of the text, so the text must hold nothing that
// changes per call: DTSTAMP comes from the event's last edit, and the UID
// from the event ID and the site's host, never time() or a random value.
$text_a = npmp_event_ics_for_email( 7 );
sleep( 1 );
$text_b = npmp_event_ics_for_email( 7 );
check( 'the .ics text is the same a second later', $text_a, $text_b );
check( 'its DTSTAMP is the event\'s last edit', true, false !== strpos( $text_a, 'DTSTAMP:20261201T100000Z' ) );
$paths = array();
for ( $i = 0; $i < 25; $i++ ) {
	$paths[] = npmp_event_ics_file( 7 );
}
check( '25 readers with no group values get one path', array( $member ), array_values( array_unique( $paths ) ) );
check( 'and the whole run made two temp folders, one per set of details', 2, count( glob( $GLOBALS['t_dir'] . 'npmp-ics-*', GLOB_ONLYDIR ) ) );

foreach ( array( $member, $with_code ) as $f ) {
	@unlink( $f );
	@rmdir( dirname( $f ) );
}
@rmdir( $GLOBALS['t_dir'] );
echo "\n$pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );
