<?php
/**
 * "Sent So Far" and "Sent by Backup Server" on Newsletter Reports
 * (includes/email-newsletter/reports.php): one grouped query for the whole
 * list, and a dash, never a 0, for emails that went before we recorded which
 * server sent them.
 *
 * Run: php tests/test-newsletter-send-counts.php
 */

require_once __DIR__ . '/bootstrap.php';

$GLOBALS['t_cache']   = array();
$GLOBALS['t_route']   = true;
$GLOBALS['t_filters'] = array();

function absint( $v ) {
	return abs( (int) $v );
}
function wp_cache_get( $key, $group = '' ) {
	return $GLOBALS['t_cache'][ $key ] ?? false;
}
function wp_cache_set( $key, $value, $group = '', $ttl = 0 ) {
	$GLOBALS['t_cache'][ $key ] = $value;
}
function wp_cache_delete( $key, $group = '' ) {
	unset( $GLOBALS['t_cache'][ $key ] );
}
function apply_filters( $hook, $value ) {
	return $GLOBALS['t_filters'][ $hook ] ?? $value;
}
function npmp_newsletter_queue_has_route() {
	return $GLOBALS['t_route'];
}
define( 'HOUR_IN_SECONDS', 3600 );

class T_Wpdb {
	public $prefix  = 'wp_';
	public $queries = array();
	public $rows    = array();
	public function prepare( $sql, $args ) {
		return array( $sql, $args );
	}
	public function get_results( $q ) {
		$this->queries[] = $q;
		return array_values( array_filter( $this->rows, static fn( $r ) => in_array( $r->newsletter_id, $q[1], true ) ) );
	}
}
$GLOBALS['wpdb'] = new T_Wpdb();
$row             = static fn( $id, $sent, $routed, $backup ) => (object) array(
	'newsletter_id' => $id,
	'sent'          => (string) $sent,
	'routed'        => (string) $routed,
	'backup'        => (string) $backup,
);
// 1: recorded. 2: all sent before we recorded. 3: nothing sent.
$wpdb->rows = array( $row( 1, 20, 20, 3 ), $row( 2, 15, 0, 0 ) );

require_once dirname( __DIR__ ) . '/includes/email-newsletter/reports.php';
$stats = NPMP_Newsletter_Stats::get_instance();

echo "One query for the list\n";
$counts = $stats->get_send_counts( array( 1, 2, 3 ) );
check( 'each newsletter\'s counts', array( 'sent' => 20, 'routed' => 20, 'backup' => 3 ), $counts[1] );
check( 'none sent is all 0', array( 'sent' => 0, 'routed' => 0, 'backup' => 0 ), $counts[3] );
foreach ( array( 1, 2, 3 ) as $id ) {
	$stats->get_sent_count( $id );
	$stats->get_backup_count( $id );
}
check( 'one query serves the whole screen', 1, count( $wpdb->queries ) );
check( 'grouped, sent rows only', true, false !== strpos( $wpdb->queries[0][0], "status = 'sent' AND newsletter_id IN (%d,%d,%d) GROUP BY newsletter_id" ) );

echo "What a screen shows\n";
check( 'sent', 15, $stats->get_sent_count( 2 ) );
check( 'backup count', 3, $stats->get_backup_count( 1 ) );
check( 'no recorded route: unknown, never 0', null, $stats->get_backup_count( 2 ) );
check( 'nothing sent: 0', 0, $stats->get_backup_count( 3 ) );
check( 'the column shows when a newsletter used the backup', true, $stats->show_backup_count( array( 1, 2 ) ) );
check( 'and not when none did and no backup is on', false, $stats->show_backup_count( array( 2, 3 ) ) );
$GLOBALS['t_filters']['npmp_newsletter_reports_show_backup'] = true;
check( 'an add-on with a backup server on shows it', true, $stats->show_backup_count( array( 3 ) ) );
$GLOBALS['t_filters'] = array();

echo "Before the table has sent_via\n";
$GLOBALS['t_route'] = false;
$GLOBALS['t_cache'] = array();
$wpdb->rows         = array( $row( 1, 20, 0, 0 ) );
check( 'still counts sends', 20, $stats->get_sent_count( 1 ) );
check( 'and never names the column', false, strpos( end( $wpdb->queries )[0], 'sent_via' ) );
check( 'the backup count is unknown', null, $stats->get_backup_count( 1 ) );

echo "Wiring\n";
$manager = file_get_contents( dirname( __DIR__ ) . '/includes/email-newsletter/class-newsletter-manager.php' );
check( 'forget_counts() clears the sends cache', true, false !== strpos( $manager, "wp_cache_delete( 'npmp_sends_' . (int) \$newsletter_id" ) );
check( 'a resend clears the old route', true, false !== strpos( $manager, "\$fresh['sent_via'] = null;" ) );

printf( "\n%d passed, %d failed\n", $pass, $fail );
exit( $fail > 0 ? 1 : 0 );
