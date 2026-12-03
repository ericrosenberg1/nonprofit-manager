<?php
/**
 * Real-WordPress check that the email jobs run only while they have work,
 * and that no email waits because of it.
 *
 * Through 2026.11.31 the queue drain (npmp_process_queued_newsletters) and
 * the scheduled-email sweep (npmp_scheduled_emails_sweep) sat on the
 * per-minute schedule forever. Overlapping cron runs then logged "Cron
 * reschedule event error ... could_not_set" for them. Now a 5-minute watch
 * (npmp_email_cron_watch) arms each job while its work waits, and each job
 * clears itself on its first idle run.
 *
 * Every cron pass here is a real request to wp-cron.php, the way a host's
 * system cron runs it, and the rig loads no other page. To skip the clock
 * forward we move a row's send_at, or an event's next run, never sleep.
 *
 * Run inside a throwaway WordPress with members, newsletters and calendar on,
 * DISABLE_WP_CRON set, the site served at its home URL with several workers,
 * and tests/rig/smtp-sink.py listening:
 *   PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:<port> -t <wp dir> &
 *   python3 tests/rig/smtp-sink.py 10379 /tmp/npmp-ecod-sink.jsonl &
 *   NPMP_RIG_SINK=/tmp/npmp-ecod-sink.jsonl NPMP_RIG_SINK_PORT=10379 \
 *   wp eval-file tests/rig/email-cron-on-demand.php
 * It points Email Settings at the sink and puts them back at the end. It
 * deletes every newsletter, contact, scheduled email and queue row first.
 * The deactivation check deactivates and reactivates the plugin.
 */

$GLOBALS['rig_fails'] = 0;
$rig_ok               = static function ( $label, $cond ) {
	if ( ! $cond ) {
		++$GLOBALS['rig_fails'];
	}
	printf( "  %s  %s\n", $cond ? 'PASS' : 'FAIL', $label );
};

if ( ! function_exists( 'npmp_scheduled_emails_work_waits' ) || ! class_exists( 'NPMP_Member_Manager' ) ) {
	echo "  FAIL  members and newsletters must be on, on a build with the email watch\n";
	exit( 1 );
}
if ( ! defined( 'DISABLE_WP_CRON' ) || ! DISABLE_WP_CRON ) {
	echo "  FAIL  set DISABLE_WP_CRON, so only this rig's wp-cron.php requests run cron\n";
	exit( 1 );
}
$rig_sink = (string) getenv( 'NPMP_RIG_SINK' );
$rig_port = (int) getenv( 'NPMP_RIG_SINK_PORT' );
if ( '' === $rig_sink || ! $rig_port ) {
	echo "  FAIL  start tests/rig/smtp-sink.py, then set NPMP_RIG_SINK and NPMP_RIG_SINK_PORT\n";
	exit( 1 );
}

global $wpdb;
$rig_table = npmp_scheduled_emails_table();
$rig_queue = $wpdb->prefix . 'npmp_newsletter_queue';
$rig_hooks = array( 'npmp_email_cron_watch', 'npmp_process_queued_newsletters', 'npmp_scheduled_emails_sweep' );

$rig_saved_mail     = get_option( 'npmp_email_settings' );
$rig_saved_features = get_option( 'npmp_enabled_features' );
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
@unlink( $rig_sink ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Count only this run's messages.

// phpcs:disable WordPress.DB -- Throwaway rig.
$rig_wipe = static function () use ( $wpdb, $rig_table, $rig_queue ) {
	$wpdb->query( "DELETE FROM {$rig_table}" );
	$wpdb->query( "DELETE FROM {$rig_queue}" );
};
$rig_wipe();
// Start with no late notice and no recent batch from an earlier run.
delete_option( 'npmp_scheduled_email_late' );
delete_option( 'npmp_newsletter_queue_last_batch' );
foreach ( get_posts( array( 'post_type' => array( 'npmp_newsletter', 'npmp_contact', 'npmp_event' ), 'numberposts' => -1, 'post_status' => 'any', 'fields' => 'ids' ) ) as $rig_id ) {
	wp_delete_post( $rig_id, true );
}
$rig_members = NPMP_Member_Manager::get_instance();
foreach ( array( 'ann@example.org', 'bob@example.org' ) as $rig_email ) {
	$rig_members->add_member( array( 'email' => $rig_email, 'name' => ucfirst( strtok( $rig_email, '@' ) ), 'status' => 'subscribed' ) );
}

/** The cron list as the database holds it now, not this process's copy. */
$rig_next = static function ( $hook ) {
	wp_cache_flush();
	return wp_next_scheduled( $hook );
};
$rig_schedule_of = static function ( $hook ) {
	wp_cache_flush();
	return wp_get_schedule( $hook );
};
/** Move a hook's next run to a second ago: the clock reached it. */
$rig_make_due = static function ( $hook ) use ( $rig_next ) {
	$at = $rig_next( $hook );
	if ( false === $at ) {
		return false;
	}
	$recurrence = wp_get_schedule( $hook );
	wp_unschedule_event( $at, $hook );
	wp_schedule_event( time() - 1, $recurrence, $hook );
	// Every job here runs a minute or more apart, so the last batch is at least
	// a minute old too. process_queue() mails nothing within 55 seconds of it.
	if ( (int) get_option( 'npmp_newsletter_queue_last_batch' ) > time() - 60 ) {
		update_option( 'npmp_newsletter_queue_last_batch', time() - 60, false );
	}
	return true;
};
/** One cron pass: a request to wp-cron.php, as a system cron makes. */
$rig_cron = static function () {
	delete_transient( 'doing_cron' );
	$res = wp_remote_get( site_url( 'wp-cron.php' ), array( 'timeout' => 120, 'blocking' => true ) );
	wp_cache_flush();
	return ! is_wp_error( $res ) && 200 === (int) wp_remote_retrieve_response_code( $res );
};
$rig_sent_to = static function ( $email ) use ( $rig_sink ) {
	$count = 0;
	clearstatcache();
	foreach ( file_exists( $rig_sink ) ? file( $rig_sink, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES ) : array() as $line ) {
		$msg = json_decode( $line, true );
		if ( in_array( $email, (array) ( $msg['rcpt_to'] ?? array() ), true ) ) {
			++$count;
		}
	}
	return $count;
};
$rig_newsletter = static function ( $title ) {
	return (int) wp_insert_post( array( 'post_type' => 'npmp_newsletter', 'post_status' => 'publish', 'post_title' => $title, 'post_content' => '<p>' . $title . '</p>' ) );
};
$rig_pending = static function () use ( $wpdb, $rig_queue ) {
	return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$rig_queue} WHERE status = 'pending'" );
};
$rig_clear_all = static function () use ( $rig_hooks ) {
	foreach ( $rig_hooks as $hook ) {
		wp_clear_scheduled_hook( $hook );
	}
};

echo "Nothing arms a per-minute job on init\n";
$rig_ok( 'the sweep has no init arming', false === has_action( 'init', 'npmp_scheduled_emails_schedule_sweep' ) );
$rig_ok( 'init arms the watch', false !== has_action( 'init', 'npmp_schedule_newsletter_cron' ) );

echo "Upgrade, idle site: one cron pass leaves only the watch\n";
// A site that updates from 2026.11.31: both per-minute events armed, no watch.
$rig_clear_all();
wp_schedule_event( time() - 1, 'every_minute', 'npmp_process_queued_newsletters' );
wp_schedule_event( time() - 1, 'every_minute', 'npmp_scheduled_emails_sweep' );
$rig_ok( 'cron pass answered 200', $rig_cron() );
$rig_ok( 'the watch is armed', false !== $rig_next( 'npmp_email_cron_watch' ) );
$rig_ok( 'on the 5-minute schedule', 'npmp_five_minutes' === $rig_schedule_of( 'npmp_email_cron_watch' ) );
$rig_ok( 'the drain cleared itself', false === $rig_next( 'npmp_process_queued_newsletters' ) );
$rig_ok( 'the sweep cleared itself', false === $rig_next( 'npmp_scheduled_emails_sweep' ) );
$rig_make_due( 'npmp_email_cron_watch' );
$rig_ok( 'a watch pass on the idle site answered 200', $rig_cron() );
$rig_ok( 'and arms neither job', false === $rig_next( 'npmp_process_queued_newsletters' ) && false === $rig_next( 'npmp_scheduled_emails_sweep' ) );

echo "Upgrade, mid-drain: the drain keeps going until the queue is empty\n";
update_option( 'npmp_newsletter_rate_limit', 1 );
$rig_nl = $rig_newsletter( 'Mid drain' );
$rig_now = current_time( 'mysql' );
foreach ( array( 'ann@example.org', 'bob@example.org' ) as $rig_email ) {
	$wpdb->insert( $rig_queue, array( 'newsletter_id' => $rig_nl, 'user_id' => 0, 'email' => $rig_email, 'status' => 'pending', 'queued_at' => $rig_now ) );
}
wp_schedule_event( time() - 1, 'every_minute', 'npmp_process_queued_newsletters' );
$rig_cron();
$rig_ok( 'one reader sent, one waiting', 1 === $rig_pending() );
$rig_ok( 'so the drain stays armed', false !== $rig_next( 'npmp_process_queued_newsletters' ) );
$rig_make_due( 'npmp_process_queued_newsletters' );
$rig_cron();
$rig_ok( 'the next minute sends the last one', 0 === $rig_pending() );
$rig_ok( 'and the drain cleared itself', false === $rig_next( 'npmp_process_queued_newsletters' ) );
$rig_ok( 'each reader got exactly one copy', 1 === $rig_sent_to( 'ann@example.org' ) && 1 === $rig_sent_to( 'bob@example.org' ) );
delete_option( 'npmp_newsletter_rate_limit' );

echo "A newsletter queued by hand drains with no page load\n";
// A raw INSERT skips queue_newsletter()'s arming, the way a writer we missed would.
$rig_wipe();
@unlink( $rig_sink ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
$rig_nl = $rig_newsletter( 'By hand' );
$wpdb->insert( $rig_queue, array( 'newsletter_id' => $rig_nl, 'user_id' => 0, 'email' => 'ann@example.org', 'status' => 'pending', 'queued_at' => current_time( 'mysql' ) ) );
$rig_ok( 'the raw insert armed nothing', false === $rig_next( 'npmp_process_queued_newsletters' ) );
// A minute passes since the last batch, so the watch may mail one.
update_option( 'npmp_newsletter_queue_last_batch', time() - 61, false );
$rig_make_due( 'npmp_email_cron_watch' );
$rig_cron();
// wp-cron.php reads the due list once, so a drain armed in this pass would
// run a pass later. The watch mails the batch itself.
$rig_ok( 'the next watch pass mailed the reader in that same pass', 1 === $rig_sent_to( 'ann@example.org' ) && 0 === $rig_pending() );
$rig_ok( 'and armed no drain, with nothing left', false === $rig_next( 'npmp_process_queued_newsletters' ) );
$rig_ok( 'the reader got it', 1 === $rig_sent_to( 'ann@example.org' ) && 0 === $rig_pending() );
$rig_cron_runs = 0;
while ( false !== $rig_next( 'npmp_process_queued_newsletters' ) && $rig_cron_runs < 3 ) {
	$rig_make_due( 'npmp_process_queued_newsletters' );
	$rig_cron();
	++$rig_cron_runs;
}
$rig_ok( 'and the drain cleared itself on its idle run', false === $rig_next( 'npmp_process_queued_newsletters' ) );

echo "Send now arms the drain at once\n";
$rig_nl = $rig_newsletter( 'Send now' );
$rig_count = NPMP_Newsletter_Manager::queue_newsletter( $rig_nl );
$rig_ok( 'two readers queued', 2 === (int) $rig_count );
$rig_ok( 'drain armed by queue_newsletter(), no watch needed', false !== $rig_next( 'npmp_process_queued_newsletters' ) );
// The watch mailed a batch moments ago, so the drain waits a minute from it.
wp_cache_flush();
$rig_floor = (int) get_option( 'npmp_newsletter_queue_last_batch' ) + 60;
$rig_ok( 'due a minute after the last batch, no later', abs( $rig_next( 'npmp_process_queued_newsletters' ) - max( time(), $rig_floor ) ) <= 2 );
$rig_make_due( 'npmp_process_queued_newsletters' );
$rig_cron();
$rig_ok( 'one cron pass sends both', 0 === $rig_pending() && 2 === $rig_sent_to( 'ann@example.org' ) && 1 === $rig_sent_to( 'bob@example.org' ) );

echo "A scheduled email due in 8 minutes arms the sweep and sends within its minute\n";
$rig_wipe();
$rig_clear_all();
npmp_schedule_newsletter_cron();
@unlink( $rig_sink ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
$rig_nl  = $rig_newsletter( 'Eight minutes' );
$rig_row = npmp_scheduled_emails_insert_row( array( 'target_type' => 'list', 'target_id' => $rig_nl, 'rule_key' => 'send_later', 'send_at' => gmdate( 'Y-m-d H:i:s', time() + 8 * 60 ), 'subject' => 'Eight minutes' ) );
$rig_ok( 'the insert armed the sweep', false !== $rig_next( 'npmp_scheduled_emails_sweep' ) );
$rig_ok( 'every minute', 'every_minute' === $rig_schedule_of( 'npmp_scheduled_emails_sweep' ) );
$rig_cron();
$rig_ok( 'a pass before the send time keeps the sweep armed', false !== $rig_next( 'npmp_scheduled_emails_sweep' ) );
$rig_ok( 'and sends nothing early', 'pending' === $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$rig_table} WHERE id = %d", $rig_row ) ) );
// Eight minutes pass.
$wpdb->query( $wpdb->prepare( "UPDATE {$rig_table} SET send_at = %s WHERE id = %d", gmdate( 'Y-m-d H:i:s', time() - 5 ), $rig_row ) );
$rig_next_run = $rig_next( 'npmp_scheduled_emails_sweep' );
$rig_ok( 'the sweep\'s next run is within a minute', $rig_next_run <= time() + 60 );
$rig_make_due( 'npmp_scheduled_emails_sweep' );
$rig_cron();
$rig_ok( 'the row went out', 'sent' === $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$rig_table} WHERE id = %d", $rig_row ) ) );
$rig_ok( 'the sweep cleared itself after the last row', false === $rig_next( 'npmp_scheduled_emails_sweep' ) );
if ( $rig_pending() ) {
	$rig_make_due( 'npmp_process_queued_newsletters' );
	$rig_cron();
}
$rig_ok( 'both readers have it', 1 === $rig_sent_to( 'ann@example.org' ) && 1 === $rig_sent_to( 'bob@example.org' ) );

echo "A scheduled email due in 3 days leaves the sweep off, then sends on time\n";
$rig_wipe();
@unlink( $rig_sink ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
$rig_nl  = $rig_newsletter( 'Three days' );
$rig_row = npmp_scheduled_emails_insert_row( array( 'target_type' => 'list', 'target_id' => $rig_nl, 'rule_key' => 'send_later', 'send_at' => gmdate( 'Y-m-d H:i:s', time() + 3 * DAY_IN_SECONDS ), 'subject' => 'Three days' ) );
$rig_ok( 'the insert left the sweep off', false === $rig_next( 'npmp_scheduled_emails_sweep' ) );
$rig_make_due( 'npmp_email_cron_watch' );
$rig_cron();
$rig_ok( 'a watch pass leaves it off', false === $rig_next( 'npmp_scheduled_emails_sweep' ) );
// Three days less 8 minutes pass. The watch looks 10 minutes ahead every 5.
$wpdb->query( $wpdb->prepare( "UPDATE {$rig_table} SET send_at = %s WHERE id = %d", gmdate( 'Y-m-d H:i:s', time() + 8 * 60 ), $rig_row ) );
$rig_make_due( 'npmp_email_cron_watch' );
$rig_cron();
$rig_ok( 'the watch pass 8 minutes out armed the sweep', false !== $rig_next( 'npmp_scheduled_emails_sweep' ) );
$rig_ok( 'still pending', 'pending' === $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$rig_table} WHERE id = %d", $rig_row ) ) );
// The rest of the wait passes. The worst case is a row 10 minutes and 1 second
// out at one watch pass: the next pass, 5 minutes on, sees it 5 minutes ahead.
$wpdb->query( $wpdb->prepare( "UPDATE {$rig_table} SET send_at = %s WHERE id = %d", gmdate( 'Y-m-d H:i:s', time() - 5 ), $rig_row ) );
$rig_make_due( 'npmp_scheduled_emails_sweep' );
$rig_cron();
$rig_ok( 'the row went out on time', 'sent' === $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$rig_table} WHERE id = %d", $rig_row ) ) );
$rig_ok( 'no late notice recorded', ! npmp_scheduled_emails_recent_lateness( 1 ) );
if ( $rig_pending() ) {
	$rig_make_due( 'npmp_process_queued_newsletters' );
	$rig_cron();
}
$rig_ok( 'both readers have it', 1 === $rig_sent_to( 'ann@example.org' ) && 1 === $rig_sent_to( 'bob@example.org' ) );

echo "A row stuck in sending still recovers\n";
$rig_wipe();
$rig_clear_all();
npmp_schedule_newsletter_cron();
@unlink( $rig_sink ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
$rig_nl   = $rig_newsletter( 'Stuck' );
$rig_old  = gmdate( 'Y-m-d H:i:s', time() - 20 * 60 );
$wpdb->insert( $rig_table, array( 'target_type' => 'list', 'target_id' => $rig_nl, 'rule_key' => 'send_later', 'send_at' => $rig_old, 'status' => 'sending', 'subject' => 'Stuck', 'created_at' => $rig_old, 'updated_at' => $rig_old ) );
$rig_row = (int) $wpdb->insert_id;
$rig_ok( 'the raw insert armed nothing', false === $rig_next( 'npmp_scheduled_emails_sweep' ) );
$rig_make_due( 'npmp_email_cron_watch' );
$rig_cron();
$rig_ok( 'the watch armed the sweep for the stuck row', false !== $rig_next( 'npmp_scheduled_emails_sweep' ) || 'sent' === $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$rig_table} WHERE id = %d", $rig_row ) ) );
for ( $rig_i = 0; $rig_i < 3 && 'sent' !== $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$rig_table} WHERE id = %d", $rig_row ) ); $rig_i++ ) {
	$rig_make_due( 'npmp_scheduled_emails_sweep' );
	$rig_cron();
}
$rig_ok( 'recover_stuck put it back and the sweep sent it', 'sent' === $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$rig_table} WHERE id = %d", $rig_row ) ) );
if ( $rig_pending() ) {
	$rig_make_due( 'npmp_process_queued_newsletters' );
	$rig_cron();
}
$rig_ok( 'both readers have it once', 1 === $rig_sent_to( 'ann@example.org' ) && 1 === $rig_sent_to( 'bob@example.org' ) );
for ( $rig_i = 0; $rig_i < 2 && false !== $rig_next( 'npmp_scheduled_emails_sweep' ); $rig_i++ ) {
	$rig_make_due( 'npmp_scheduled_emails_sweep' );
	$rig_cron();
}
$rig_ok( 'then the sweep cleared itself', false === $rig_next( 'npmp_scheduled_emails_sweep' ) );

echo "The 2026-11-19 case: newsletters turned on with no option row\n";
$rig_wipe();
$rig_clear_all();
@unlink( $rig_sink ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
delete_option( 'npmp_enabled_features' );
update_option( 'npmp_enabled_features', array( 'members' => true, 'newsletters' => true, 'donations' => true, 'calendar' => true, 'social' => false ) );
$rig_ok( 'the add_option() path armed nothing', false === $rig_next( 'npmp_email_cron_watch' ) && false === $rig_next( 'npmp_process_queued_newsletters' ) );
$rig_cron();
$rig_ok( 'the init inside the next wp-cron.php request armed the watch', false !== $rig_next( 'npmp_email_cron_watch' ) );
$rig_nl = $rig_newsletter( 'New install' );
$wpdb->insert( $rig_queue, array( 'newsletter_id' => $rig_nl, 'user_id' => 0, 'email' => 'bob@example.org', 'status' => 'pending', 'queued_at' => current_time( 'mysql' ) ) );
for ( $rig_i = 0; $rig_i < 3 && $rig_pending(); $rig_i++ ) {
	$rig_make_due( false !== $rig_next( 'npmp_process_queued_newsletters' ) ? 'npmp_process_queued_newsletters' : 'npmp_email_cron_watch' );
	$rig_cron();
}
$rig_ok( 'the reader got it', 1 === $rig_sent_to( 'bob@example.org' ) && 0 === $rig_pending() );

echo "Deactivation clears every email hook\n";
$rig_clear_all();
npmp_schedule_newsletter_cron();
npmp_newsletter_queue_arm();
npmp_scheduled_emails_arm_sweep();
$rig_ok( 'all three armed first', false !== $rig_next( 'npmp_email_cron_watch' ) && false !== $rig_next( 'npmp_process_queued_newsletters' ) && false !== $rig_next( 'npmp_scheduled_emails_sweep' ) );
$rig_plugin = 'nonprofit-manager/nonprofit-manager.php';
deactivate_plugins( $rig_plugin );
$rig_left = array();
foreach ( $rig_hooks as $rig_hook ) {
	if ( false !== $rig_next( $rig_hook ) ) {
		$rig_left[] = $rig_hook;
	}
}
$rig_ok( 'none left after deactivation' . ( $rig_left ? ' (left: ' . implode( ', ', $rig_left ) . ')' : '' ), array() === $rig_left );
activate_plugin( $rig_plugin );

update_option( 'npmp_email_settings', $rig_saved_mail );
update_option( 'npmp_enabled_features', $rig_saved_features );
$rig_wipe();

printf( "\n%s: %d failed\n", $GLOBALS['rig_fails'] ? 'FAILED' : 'OK', $GLOBALS['rig_fails'] );
exit( $GLOBALS['rig_fails'] ? 1 : 0 );
