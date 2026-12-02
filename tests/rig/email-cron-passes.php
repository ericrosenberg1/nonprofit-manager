<?php
/**
 * Cron passes until email goes out, on any build: run the same script on the
 * released plugin and on a branch and compare the table it prints.
 *
 * wp-cron.php reads the list of due events once, before it runs any. Through
 * 2026.11.31 the queue drain and the scheduled-email sweep sat on the
 * per-minute schedule forever, so the first pass after a row fell due ran
 * the sweep. A build that arms them on demand must not make a site with
 * sparse cron (a host's cron every 15 minutes, or a quiet site's visits)
 * wait extra passes, and must never mail two queue batches inside a minute.
 *
 * Every pass is a real request to wp-cron.php. To move the clock we shift
 * every cron event, each scheduled row's send_at and updated_at, each queue
 * row's queued_at and retry_at, and the last-batch stamp back by the same
 * seconds, never sleep.
 *
 * Run inside a throwaway WordPress with members, newsletters and calendar on,
 * DISABLE_WP_CRON set, the site served at its home URL with several workers,
 * and tests/rig/smtp-sink.py listening:
 *   PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:<port> -t <wp dir> &
 *   python3 tests/rig/smtp-sink.py 10379 /tmp/npmp-passes-sink.jsonl &
 *   NPMP_RIG_BUILD=branch NPMP_RIG_SINK=/tmp/npmp-passes-sink.jsonl NPMP_RIG_SINK_PORT=10379 \
 *   wp eval-file tests/rig/email-cron-passes.php
 * It deletes every newsletter, contact, scheduled email and queue row first,
 * and puts Email Settings and the rate limit back at the end.
 *
 * The checks describe on-demand arming. On 2026.11.31 the two single-pass
 * checks fail by design: init armed a missing sweep a minute out, so one
 * pass sent nothing. Read the printed table for the comparison.
 */

$GLOBALS['rig_fails'] = 0;
$rig_ok               = static function ( $label, $cond ) {
	if ( ! $cond ) {
		++$GLOBALS['rig_fails'];
	}
	printf( "  %s  %s\n", $cond ? 'PASS' : 'FAIL', $label );
};

if ( ! function_exists( 'npmp_scheduled_emails_table' ) || ! class_exists( 'NPMP_Member_Manager' ) ) {
	echo "  FAIL  members and newsletters must be on\n";
	exit( 1 );
}
if ( ! defined( 'DISABLE_WP_CRON' ) || ! DISABLE_WP_CRON ) {
	echo "  FAIL  set DISABLE_WP_CRON, so only this rig's wp-cron.php requests run cron\n";
	exit( 1 );
}
$rig_sink  = (string) getenv( 'NPMP_RIG_SINK' );
$rig_port  = (int) getenv( 'NPMP_RIG_SINK_PORT' );
$rig_build = (string) ( getenv( 'NPMP_RIG_BUILD' ) ? getenv( 'NPMP_RIG_BUILD' ) : 'this build' );
if ( '' === $rig_sink || ! $rig_port ) {
	echo "  FAIL  start tests/rig/smtp-sink.py, then set NPMP_RIG_SINK and NPMP_RIG_SINK_PORT\n";
	exit( 1 );
}

global $wpdb;
$rig_table   = npmp_scheduled_emails_table();
$rig_queue   = $wpdb->prefix . 'npmp_newsletter_queue';
$rig_hooks   = array( 'npmp_email_cron_watch', 'npmp_process_queued_newsletters', 'npmp_scheduled_emails_sweep' );
$rig_watched = false !== has_action( 'npmp_email_cron_watch' );
$rig_readers = array( 'r1@example.org', 'r2@example.org', 'r3@example.org', 'r4@example.org', 'r5@example.org', 'r6@example.org' );

$rig_saved_mail = get_option( 'npmp_email_settings' );
$rig_saved_rate = get_option( 'npmp_newsletter_rate_limit' );
// Rows here go out late on purpose, so keep the site's late notice as it was.
$rig_saved_late = get_option( 'npmp_scheduled_email_late' );
update_option(
	'npmp_email_settings',
	array(
		'provider'        => 'smtp',
		'from_email'      => 'hello@npmp-rig.test',
		'from_name'       => 'Rig Council',
		'force_from'      => 0,
		'set_return_path' => 0,
		'smtp'            => array(
			'host'       => '127.0.0.1',
			'port'       => $rig_port,
			'encryption' => 'none',
			'auth'       => 1,
			'username'   => 'rig-user',
			'password'   => 'rig-pass',
			'auto_tls'   => 0,
		),
		'aws'             => array( 'region' => 'us-west-2', 'port' => 587 ),
	)
);
// Six readers, two a batch: three batches.
update_option( 'npmp_newsletter_rate_limit', 2 );

// phpcs:disable WordPress.DB -- Throwaway rig.
foreach ( get_posts( array( 'post_type' => array( 'npmp_newsletter', 'npmp_contact', 'npmp_event' ), 'numberposts' => -1, 'post_status' => 'any', 'fields' => 'ids' ) ) as $rig_id ) {
	wp_delete_post( $rig_id, true );
}
$rig_members = NPMP_Member_Manager::get_instance();
foreach ( $rig_readers as $rig_email ) {
	$rig_members->add_member( array( 'email' => $rig_email, 'name' => ucfirst( strtok( $rig_email, '@' ) ), 'status' => 'subscribed' ) );
}

/** One cron pass: a request to wp-cron.php, as a system cron makes. */
$rig_cron = static function () {
	delete_transient( 'doing_cron' );
	$res = wp_remote_get( site_url( 'wp-cron.php' ), array( 'timeout' => 120, 'blocking' => true ) );
	wp_cache_flush();
	return ! is_wp_error( $res ) && 200 === (int) wp_remote_retrieve_response_code( $res );
};
/** Let $sec seconds pass: everything with a time moves back by that much. */
$rig_advance = static function ( $sec ) use ( $wpdb, $rig_table, $rig_queue ) {
	wp_cache_flush();
	$moved = array();
	foreach ( (array) _get_cron_array() as $ts => $hooks ) {
		$moved[ $ts - $sec ] = isset( $moved[ $ts - $sec ] ) ? array_merge( $moved[ $ts - $sec ], $hooks ) : $hooks;
	}
	ksort( $moved );
	_set_cron_array( $moved );
	$wpdb->query( $wpdb->prepare( "UPDATE {$rig_table} SET send_at = DATE_SUB( send_at, INTERVAL %d SECOND ), updated_at = DATE_SUB( updated_at, INTERVAL %d SECOND )", $sec, $sec ) );
	$wpdb->query( $wpdb->prepare( "UPDATE {$rig_queue} SET queued_at = DATE_SUB( queued_at, INTERVAL %d SECOND )", $sec ) );
	if ( $wpdb->get_var( "SHOW COLUMNS FROM {$rig_queue} LIKE 'retry_at'" ) ) {
		$wpdb->query( $wpdb->prepare( "UPDATE {$rig_queue} SET retry_at = DATE_SUB( retry_at, INTERVAL %d SECOND ) WHERE retry_at IS NOT NULL", $sec ) );
	}
	$last = (int) get_option( 'npmp_newsletter_queue_last_batch', 0 );
	if ( $last ) {
		update_option( 'npmp_newsletter_queue_last_batch', $last - $sec, false );
	}
	wp_cache_flush();
};
/** Messages the sink got for our readers. */
$rig_mailed = static function () use ( $rig_sink, $rig_readers ) {
	$count = 0;
	clearstatcache();
	foreach ( file_exists( $rig_sink ) ? file( $rig_sink, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES ) : array() as $line ) {
		$msg   = json_decode( $line, true );
		$count += count( array_intersect( $rig_readers, (array) ( $msg['rcpt_to'] ?? array() ) ) );
	}
	return $count;
};
$rig_status = static function ( $id ) use ( $wpdb, $rig_table ) {
	return (string) $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$rig_table} WHERE id = %d", $id ) );
};
$rig_queued = static function () use ( $wpdb, $rig_queue ) {
	return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$rig_queue}" );
};
$rig_next = static function ( $hook ) {
	wp_cache_flush();
	return wp_next_scheduled( $hook );
};
/** Make the watch due, if this build has one: a sparse site's watch always is. */
$rig_watch_due = static function () use ( $rig_watched, $rig_next ) {
	if ( ! $rig_watched ) {
		return;
	}
	$at = $rig_next( 'npmp_email_cron_watch' );
	if ( false !== $at ) {
		wp_unschedule_event( $at, 'npmp_email_cron_watch' );
	}
	wp_schedule_event( time() - 1, 'npmp_five_minutes', 'npmp_email_cron_watch' );
};
/**
 * A clean site in its idle state for this build: no rows, the hooks this
 * build keeps armed when nothing waits, reached by real passes $gap apart.
 */
$rig_fresh = static function ( $gap ) use ( $wpdb, $rig_table, $rig_queue, $rig_hooks, $rig_sink, $rig_cron, $rig_advance ) {
	$wpdb->query( "DELETE FROM {$rig_table}" );
	$wpdb->query( "DELETE FROM {$rig_queue}" );
	delete_option( 'npmp_newsletter_queue_last_batch' );
	foreach ( $rig_hooks as $hook ) {
		wp_clear_scheduled_hook( $hook );
	}
	$rig_cron();
	for ( $i = 0; $i < 3; $i++ ) {
		$rig_advance( $gap );
		$rig_cron();
	}
	@unlink( $rig_sink ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
};
/** A scheduled email written days ahead (so its writer armed nothing), now due at $offset seconds from now. */
$rig_row_due_at = static function ( $offset, $title ) use ( $wpdb, $rig_table ) {
	$nl  = (int) wp_insert_post( array( 'post_type' => 'npmp_newsletter', 'post_status' => 'publish', 'post_title' => $title, 'post_content' => '<p>' . $title . '</p>' ) );
	$row = npmp_scheduled_emails_insert_row( array( 'target_type' => 'list', 'target_id' => $nl, 'rule_key' => 'send_later', 'send_at' => gmdate( 'Y-m-d H:i:s', time() + 3 * DAY_IN_SECONDS ), 'subject' => $title ) );
	$wpdb->query( $wpdb->prepare( "UPDATE {$rig_table} SET send_at = %s WHERE id = %d", gmdate( 'Y-m-d H:i:s', time() + $offset ), $row ) );
	return (int) $row;
};
$rig_table_rows = array();

echo "Single pass: a row due 5 minutes ago, neither per-minute job armed\n";
$rig_fresh( 900 );
$rig_row = $rig_row_due_at( -300, 'Single pass' );
wp_clear_scheduled_hook( 'npmp_process_queued_newsletters' );
wp_clear_scheduled_hook( 'npmp_scheduled_emails_sweep' );
$rig_watch_due();
$rig_ok( 'one pass answered 200', $rig_cron() );
$rig_single = array( $rig_status( $rig_row ), $rig_queued(), $rig_mailed() );
$rig_ok( 'the row went out in that pass', 'sent' === $rig_single[0] );
$rig_ok( 'its newsletter queued all six readers', 6 === $rig_single[1] );
$rig_ok( 'one batch of two mailed in that pass, no more', $rig_single[2] <= 2 );
$rig_table_rows[] = sprintf( 'single pass | row %s, %d queued, %d mailed in the pass', $rig_single[0], $rig_single[1], $rig_single[2] );

echo "Two passes 10 seconds apart never mail two batches\n";
$rig_advance( 10 );
$rig_cron();
$rig_ok( 'still one batch after a second pass 10 seconds later', $rig_mailed() <= 2 );
$rig_table_rows[] = sprintf( 'pass +10 s    | %d mailed in all (one batch is 2)', $rig_mailed() );
$rig_fresh( 900 );
$rig_nl = (int) wp_insert_post( array( 'post_type' => 'npmp_newsletter', 'post_status' => 'publish', 'post_title' => 'Raw queue', 'post_content' => '<p>Raw queue</p>' ) );
foreach ( $rig_readers as $rig_email ) {
	$wpdb->insert( $rig_queue, array( 'newsletter_id' => $rig_nl, 'user_id' => 0, 'email' => $rig_email, 'status' => 'pending', 'queued_at' => current_time( 'mysql' ) ) );
}
wp_clear_scheduled_hook( 'npmp_process_queued_newsletters' );
$rig_watch_due();
$rig_cron();
$rig_first = $rig_mailed();
$rig_advance( 10 );
$rig_cron();
$rig_ok( 'readers queued with no drain armed: one batch over both passes', $rig_mailed() <= 2 && $rig_mailed() >= $rig_first );
$rig_table_rows[] = sprintf( 'raw queue     | %d mailed in pass 1, %d after a pass 10 s later', $rig_first, $rig_mailed() );

echo "Sparse cron: passes 15 minutes apart, three batches of readers\n";
$rig_fresh( 900 );
$rig_row    = $rig_row_due_at( 300, 'Sparse' );
$rig_passes = 0;
$rig_trail  = array();
while ( $rig_mailed() < 6 && $rig_passes < 12 ) {
	$rig_advance( 900 );
	$rig_cron();
	++$rig_passes;
	$rig_trail[] = $rig_mailed();
}
$rig_ok( 'every reader got the email', 6 === $rig_mailed() );
$rig_ok( 'row sent', 'sent' === $rig_status( $rig_row ) );
$rig_table_rows[] = sprintf( 'sparse 15 min | %d passes until the last reader (mailed after each: %s)', $rig_passes, implode( ', ', $rig_trail ) );

echo "Every minute: a row written due in 8 minutes goes out in its own minute\n";
$rig_fresh( 60 );
$rig_nl   = (int) wp_insert_post( array( 'post_type' => 'npmp_newsletter', 'post_status' => 'publish', 'post_title' => 'Eight minutes', 'post_content' => '<p>Eight minutes</p>' ) );
$rig_row  = npmp_scheduled_emails_insert_row( array( 'target_type' => 'list', 'target_id' => $rig_nl, 'rule_key' => 'send_later', 'send_at' => gmdate( 'Y-m-d H:i:s', time() + 8 * 60 - 30 ), 'subject' => 'Eight minutes' ) );
$rig_sent = 0;
$rig_mail = 0;
for ( $rig_i = 1; $rig_i <= 12 && ! $rig_mail; $rig_i++ ) {
	$rig_advance( 60 );
	$rig_cron();
	if ( ! $rig_sent && 'sent' === $rig_status( $rig_row ) ) {
		$rig_sent = $rig_i;
	}
	if ( $rig_mailed() ) {
		$rig_mail = $rig_i;
	}
}
$rig_ok( 'due 7.5 minutes out: sent on pass 8, the first pass after its time', 8 === $rig_sent );
$rig_ok( 'first reader mailed within a minute of the send (pass 8 or 9)', in_array( $rig_mail, array( 8, 9 ), true ) );
$rig_table_rows[] = sprintf( 'every minute  | row sent on pass %d, first reader on pass %d (due between passes 7 and 8)', $rig_sent, $rig_mail );

// The next three cases leave the drain event's own time alone: they wait on
// the real clock, since shifting the event with the clock hides hole A.
/** Seconds between the first and last message to our readers, and the count. */
$rig_spread = static function () use ( $rig_sink, $rig_readers ) {
	$at = array();
	clearstatcache();
	foreach ( file_exists( $rig_sink ) ? file( $rig_sink, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES ) : array() as $line ) {
		$msg = json_decode( $line, true );
		foreach ( array_intersect( $rig_readers, (array) ( $msg['rcpt_to'] ?? array() ) ) as $unused ) {
			$at[] = (float) ( $msg['at'] ?? 0 );
		}
	}
	return $at ? round( max( $at ) - min( $at ), 1 ) : 0;
};
$rig_clean = static function () use ( $wpdb, $rig_table, $rig_queue, $rig_hooks, $rig_sink ) {
	$wpdb->query( "DELETE FROM {$rig_table}" );
	$wpdb->query( "DELETE FROM {$rig_queue}" );
	delete_option( 'npmp_newsletter_queue_last_batch' );
	foreach ( $rig_hooks as $hook ) {
		wp_clear_scheduled_hook( $hook );
	}
	@unlink( $rig_sink ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	wp_cache_flush();
};

echo "Hole A: a late pass on the per-minute grid, then a pass 2 seconds later\n";
// WordPress puts an overdue recurring event at now + (60 - (now - ts) % 60),
// so a drain due 58 seconds ago runs again 2 seconds after this pass.
$rig_clean();
$rig_nl = (int) wp_insert_post( array( 'post_type' => 'npmp_newsletter', 'post_status' => 'publish', 'post_title' => 'Grid', 'post_content' => '<p>Grid</p>' ) );
NPMP_Newsletter_Manager::queue_newsletter( $rig_nl );
wp_clear_scheduled_hook( 'npmp_process_queued_newsletters' );
wp_schedule_event( time() - 58, 'every_minute', 'npmp_process_queued_newsletters' );
$rig_cron();
sleep( 2 ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Real time: the event's own clock is the point.
$rig_cron();
$rig_ok( 'one batch, never two seconds apart', 2 === $rig_mailed() );
$rig_table_rows[] = sprintf( 'hole A        | %d mailed over two passes 2 s apart, %.1f s between first and last', $rig_mailed(), $rig_spread() );

echo "Hole B: the sweep's drain_now() against a stamp another runner just wrote\n";
// Right after the sweep queues the newsletter (its arm read the stamp),
// another cron runner mails a batch in its own process.
$rig_clean();
$rig_nl  = (int) wp_insert_post( array( 'post_type' => 'npmp_newsletter', 'post_status' => 'publish', 'post_title' => 'Stale', 'post_content' => '<p>Stale</p>' ) );
$rig_row = npmp_scheduled_emails_insert_row( array( 'target_type' => 'list', 'target_id' => $rig_nl, 'rule_key' => 'send_later', 'send_at' => gmdate( 'Y-m-d H:i:s', time() + 3 * DAY_IN_SECONDS ), 'subject' => 'Stale' ) );
$wpdb->query( $wpdb->prepare( "UPDATE {$rig_table} SET send_at = %s WHERE id = %d", gmdate( 'Y-m-d H:i:s', time() - 60 ), $rig_row ) );
wp_cache_flush();
$GLOBALS['rig_other_ran'] = false;
$rig_other = static function ( $pre, $hook ) {
	if ( 'npmp_scheduled_emails_sweep' === $hook && ! $GLOBALS['rig_other_ran'] ) {
		$GLOBALS['rig_other_ran'] = true;
		shell_exec( 'cd ' . escapeshellarg( ABSPATH ) . ' && wp eval "NPMP_Newsletter_Manager::process_queue();" 2>/dev/null' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- Throwaway rig: a second process.
	}
	return $pre;
};
add_filter( 'pre_clear_scheduled_hook', $rig_other, 10, 2 );
npmp_scheduled_emails_sweep();
remove_filter( 'pre_clear_scheduled_hook', $rig_other, 10 );
$rig_ok( 'one batch in that second, not two', $rig_mailed() <= 2 );
$rig_table_rows[] = sprintf( 'hole B        | other runner %s, %d mailed in all, %.1f s between first and last', $GLOBALS['rig_other_ran'] ? 'ran' : 'never ran', $rig_mailed(), $rig_spread() );

echo "On-time per-minute passes still mail one batch each minute\n";
$rig_clean();
$rig_nl = (int) wp_insert_post( array( 'post_type' => 'npmp_newsletter', 'post_status' => 'publish', 'post_title' => 'Throughput', 'post_content' => '<p>Throughput</p>' ) );
NPMP_Newsletter_Manager::queue_newsletter( $rig_nl );
$rig_trail = array();
for ( $rig_i = 0; $rig_i < 4 && $rig_mailed() < 6; $rig_i++ ) {
	$rig_at = wp_next_scheduled( 'npmp_process_queued_newsletters' );
	if ( $rig_at && $rig_at > time() ) {
		sleep( $rig_at - time() ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Wait for the event's own time.
	}
	$rig_cron();
	$rig_trail[] = $rig_mailed();
}
$rig_ok( 'passes 1, 2, and 3 mail 2, 4, and 6 readers', array( 2, 4, 6 ) === $rig_trail );
$rig_table_rows[] = sprintf( 'on-time 1/min | mailed after each pass: %s', implode( ', ', $rig_trail ) );

echo "\nTable ({$rig_build}):\n";
foreach ( $rig_table_rows as $rig_line ) {
	echo "  {$rig_build} | {$rig_line}\n";
}

// Put the site back.
$wpdb->query( "DELETE FROM {$rig_table}" );
$wpdb->query( "DELETE FROM {$rig_queue}" );
// phpcs:enable WordPress.DB
update_option( 'npmp_email_settings', $rig_saved_mail );
if ( false === $rig_saved_late ) {
	delete_option( 'npmp_scheduled_email_late' );
} else {
	update_option( 'npmp_scheduled_email_late', $rig_saved_late );
}
delete_option( 'npmp_newsletter_queue_last_batch' );
if ( false === $rig_saved_rate ) {
	delete_option( 'npmp_newsletter_rate_limit' );
} else {
	update_option( 'npmp_newsletter_rate_limit', $rig_saved_rate );
}

echo $GLOBALS['rig_fails'] ? "FAILED: {$GLOBALS['rig_fails']} failed\n" : "ALL PASS\n";
exit( $GLOBALS['rig_fails'] ? 1 : 0 );
