<?php
/**
 * Two overlapping recoveries of one stuck scheduled email, in two processes.
 *
 * npmp_scheduled_emails_recover_stuck() takes a row left in 'sending' for 15
 * minutes whose newsletter was made but never queued, and queues it. Two
 * cron runs that read that row at once both called queue_newsletter(), and
 * when both read the queue before either wrote, every reader got two pending
 * rows and two emails. Process A reads the row and holds right before its
 * queue INSERT, process B runs the whole recovery, then A goes on.
 *
 * Run inside a throwaway WordPress with members and newsletters on:
 *   wp eval-file tests/rig/recover-stuck-race.php
 * It runs process A itself (wp eval-file this file with NPMP_RIG_ROLE=a).
 * It deletes every newsletter, contact, scheduled email and queue row first.
 */

global $wpdb;
$rig_table = npmp_scheduled_emails_table();
$rig_queue = $wpdb->prefix . 'npmp_newsletter_queue';
$rig_dir   = sys_get_temp_dir() . '/npmp-recover-race';
$rig_role  = (string) getenv( 'NPMP_RIG_ROLE' );

// phpcs:disable WordPress.DB -- Throwaway rig.
if ( 'a' === $rig_role ) {
	// Hold at the queue INSERT until B has finished.
	add_filter(
		'query',
		static function ( $sql ) use ( $rig_queue, $rig_dir ) {
			if ( 0 === strpos( ltrim( $sql ), "INSERT INTO {$rig_queue}" ) && ! file_exists( "{$rig_dir}/a.held" ) ) {
				touch( "{$rig_dir}/a.held" );
				for ( $i = 0; $i < 600 && ! file_exists( "{$rig_dir}/b.done" ); $i++ ) {
					usleep( 100000 );
				}
			}
			return $sql;
		}
	);
	npmp_scheduled_emails_recover_stuck( npmp_scheduled_emails_now() );
	touch( "{$rig_dir}/a.done" );
	return;
}

$GLOBALS['rig_fails'] = 0;
$rig_ok               = static function ( $label, $cond ) {
	if ( ! $cond ) {
		++$GLOBALS['rig_fails'];
	}
	printf( "  %s  %s\n", $cond ? 'PASS' : 'FAIL', $label );
};

@mkdir( $rig_dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
array_map( 'unlink', glob( "{$rig_dir}/*" ) );
$wpdb->query( "DELETE FROM {$rig_table}" );
$wpdb->query( "DELETE FROM {$rig_queue}" );
foreach ( get_posts( array( 'post_type' => array( 'npmp_newsletter', 'npmp_contact' ), 'numberposts' => -1, 'post_status' => 'any', 'fields' => 'ids' ) ) as $rig_id ) {
	wp_delete_post( $rig_id, true );
}
$rig_readers = array( 'r1@example.org', 'r2@example.org', 'r3@example.org' );
foreach ( $rig_readers as $rig_email ) {
	NPMP_Member_Manager::get_instance()->add_member( array( 'email' => $rig_email, 'name' => strtok( $rig_email, '@' ), 'status' => 'subscribed' ) );
}
$rig_nl  = (int) wp_insert_post( array( 'post_type' => 'npmp_newsletter', 'post_status' => 'publish', 'post_title' => 'Stuck', 'post_content' => '<p>Stuck</p>' ) );
$rig_old = gmdate( 'Y-m-d H:i:s', time() - 20 * 60 );
$wpdb->insert( $rig_table, array( 'target_type' => 'list', 'target_id' => $rig_nl, 'rule_key' => 'send_later', 'send_at' => $rig_old, 'status' => 'sending', 'newsletter_id' => $rig_nl, 'subject' => 'Stuck', 'created_at' => $rig_old, 'updated_at' => $rig_old ) );
$rig_row = (int) $wpdb->insert_id;

echo "Two recoveries of one stuck row, A held at its queue INSERT\n";
// The whole group gets the redirect. With it on wp alone, the backgrounded
// subshell keeps shell_exec()'s pipe open and B waits for A to finish.
$rig_cmd  = '( cd ' . escapeshellarg( ABSPATH ) . ' && NPMP_RIG_ROLE=a wp eval-file ' . escapeshellarg( __FILE__ ) . ' ) >/dev/null 2>&1 &';
shell_exec( $rig_cmd ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- Throwaway rig: process A.
for ( $i = 0; $i < 300 && ! file_exists( "{$rig_dir}/a.held" ) && ! file_exists( "{$rig_dir}/a.done" ); $i++ ) {
	usleep( 100000 );
}
$rig_ok( 'A is holding at its queue INSERT, not finished', file_exists( "{$rig_dir}/a.held" ) && ! file_exists( "{$rig_dir}/a.done" ) );
wp_cache_flush();
npmp_scheduled_emails_recover_stuck( npmp_scheduled_emails_now() );
touch( "{$rig_dir}/b.done" );
for ( $i = 0; $i < 600 && ! file_exists( "{$rig_dir}/a.done" ); $i++ ) {
	usleep( 100000 );
}
$rig_ok( 'A finished', file_exists( "{$rig_dir}/a.done" ) );

$rig_counts = array();
foreach ( $rig_readers as $rig_email ) {
	$rig_counts[] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$rig_queue} WHERE newsletter_id = %d AND email = %s", $rig_nl, $rig_email ) );
}
printf( "  queue rows per reader: %s\n", implode( ', ', $rig_counts ) );
$rig_ok( 'one queue row per reader', array( 1, 1, 1 ) === $rig_counts );
$rig_ok( 'the row reads sent', 'sent' === $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$rig_table} WHERE id = %d", $rig_row ) ) );

$wpdb->query( "DELETE FROM {$rig_table}" );
$wpdb->query( "DELETE FROM {$rig_queue}" );
// phpcs:enable WordPress.DB
echo $GLOBALS['rig_fails'] ? "FAILED: {$GLOBALS['rig_fails']} failed\n" : "ALL PASS\n";
