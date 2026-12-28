<?php
/**
 * Real-WordPress check of Failed Sends: the reason for each failure, resend
 * to the addresses someone picks, the daily limit, SMTP without a login, and
 * the queue table's upgrade from schema 2 (last_error).
 *
 * Run inside a throwaway WordPress with members and newsletters on, with two
 * addresses the sink refuses:
 *   python3 tests/rig/smtp-sink.py 10283 /tmp/npmp-failed.jsonl --queue-ids 4Rig \
 *     --fail-rcpt typo@exmaple.org --fail-rcpt gone@example.org &
 *   NPMP_RIG_SINK=/tmp/npmp-failed.jsonl NPMP_RIG_SINK_PORT=10283 wp eval-file tests/rig/failed-sends.php
 * It deletes every newsletter, contact, and queue row first.
 */

// phpcs:disable WordPress.DB, WordPress.PHP -- Throwaway rig.
$fails = 0;
$ok    = function ( $label, $cond, $got = null ) use ( &$fails ) {
	$fails += $cond ? 0 : 1;
	printf( "  %s  %s%s\n", $cond ? 'PASS' : 'FAIL', $label, $cond ? '' : ' GOT ' . wp_json_encode( $got ) );
};
global $wpdb;
$queue = $wpdb->prefix . 'npmp_newsletter_queue';
$sink  = (string) getenv( 'NPMP_RIG_SINK' );
$port  = (int) getenv( 'NPMP_RIG_SINK_PORT' );
if ( '' === $sink || ! $port ) {
	exit( "  FAIL  set NPMP_RIG_SINK and NPMP_RIG_SINK_PORT\n" );
}
@unlink( $sink );
$mailed = static function () use ( $sink ) {
	$out = array();
	foreach ( is_file( $sink ) ? file( $sink ) : array() as $line ) {
		$out = array_merge( $out, json_decode( $line, true )['rcpt_to'] );
	}
	sort( $out );
	return $out;
};
// No message may reach this machine's own mail program.
add_action(
	'phpmailer_init',
	static function ( $m ) {
		if ( 'smtp' !== $m->Mailer || '127.0.0.1' !== $m->Host ) {
			throw new PHPMailer\PHPMailer\Exception( 'rig: mail is not going to the sink' );
		}
	},
	PHP_INT_MAX
);
// No login: the case a Postfix server on the same machine needs.
update_option( 'npmp_email_settings', array( 'provider' => 'smtp', 'from_email' => 'hello@npmp-rig.test', 'from_name' => 'Rig', 'smtp' => array( 'host' => '127.0.0.1', 'port' => $port, 'encryption' => 'none', 'auth' => 0, 'no_login' => 1, 'username' => '', 'password' => '', 'auto_tls' => 0 ) ) );
foreach ( array( 'npmp_email_daily_cap', 'npmp_email_sent_hours', 'npmp_newsletter_retry_window', 'npmp_newsletter_queue_last_batch' ) as $o ) {
	delete_option( $o );
}
foreach ( get_posts( array( 'post_type' => array( 'npmp_newsletter', 'npmp_contact' ), 'numberposts' => -1, 'post_status' => 'any', 'fields' => 'ids' ) ) as $id ) {
	wp_delete_post( $id, true );
}
wp_set_current_user( get_users( array( 'role' => 'administrator', 'number' => 1 ) )[0]->ID );

echo "Upgrading a schema 2 table\n";
$wpdb->query( "DROP TABLE IF EXISTS {$queue}" );
$wpdb->query( "CREATE TABLE {$queue} ( id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, newsletter_id BIGINT UNSIGNED NOT NULL, user_id BIGINT UNSIGNED NOT NULL DEFAULT 0, email VARCHAR(191) NOT NULL, status ENUM('pending','sent','failed') NOT NULL DEFAULT 'pending', queued_at DATETIME NOT NULL, sent_at DATETIME NULL, attempts TINYINT UNSIGNED NOT NULL DEFAULT 0, retry_at DATETIME NULL, PRIMARY KEY (id), KEY newsletter_status (newsletter_id, status), KEY status_queued (status, queued_at, id, retry_at) )" );
$wpdb->query( "INSERT INTO {$queue} ( newsletter_id, email, status, queued_at, attempts ) VALUES ( 999999, 'old@example.org', 'failed', NOW(), 4 )" );
update_option( 'npmp_newsletter_queue_db_version', '2' );
delete_transient( 'npmp_newsletter_queue_db_retry_later' );
npmp_maybe_create_newsletter_queue_table();
$ok( 'the table gets last_error', null !== $wpdb->get_row( "SHOW COLUMNS FROM {$queue} LIKE 'last_error'" ) );
$ok( 'gets sent_via', null !== $wpdb->get_row( "SHOW COLUMNS FROM {$queue} LIKE 'sent_via'" ) );
$ok( 'and the version', NPMP_NEWSLETTER_QUEUE_DB_VERSION === get_option( 'npmp_newsletter_queue_db_version' ) );
$ok( 'and keeps its row', '1' === $wpdb->get_var( "SELECT COUNT(*) FROM {$queue} WHERE email = 'old@example.org' AND attempts = 4" ) );

echo "A newsletter with two bad addresses\n";
$members = NPMP_Member_Manager::get_instance();
$ids     = array();
foreach ( array( 'ann@example.org', 'typo@exmaple.org', 'gone@example.org' ) as $email ) {
	$ids[ $email ] = $members->add_member( array( 'name' => $email, 'email' => $email, 'status' => 'subscribed' ) );
}
$nl = wp_insert_post( array( 'post_type' => 'npmp_newsletter', 'post_title' => 'Rig letter', 'post_content' => '<p>Hi</p>', 'post_status' => 'publish' ) );
NPMP_Newsletter_Manager::queue_newsletter( $nl );
$drain = static function () use ( $wpdb, $queue ) {
	$wpdb->query( "UPDATE {$queue} SET retry_at = '2000-01-01 00:00:00' WHERE retry_at IS NOT NULL" );
	update_option( 'npmp_newsletter_queue_last_batch', 0 );
	NPMP_Newsletter_Manager::process_queue();
};
$drain();
$ok( 'Ann got hers, with no SMTP login', array( 'ann@example.org' ) === $mailed(), $mailed() );
npmp_send_mail( 'ann@example.org', 'One more', 'x' );
$last = npmp_mail_last_send();
$sent = json_decode( array_slice( file( $sink ), -1 )[0], true );
$ok( 'we know the server\'s queue ID and the Message-ID', '' !== $sent['queue_id'] && $sent['queue_id'] === $last['server_id'] && false !== strpos( $sent['data'], '<' . $last['message_id'] . '>' ), $last );
$reason = (string) $wpdb->get_var( "SELECT last_error FROM {$queue} WHERE email = 'gone@example.org'" );
$ok( 'a refused address has the server\'s words', '550 5.1.1 No such user' === $reason, $reason );
$screen = static function ( $get = array() ) {
	$_GET = $get;
	ob_start();
	npmp_render_failed_sends();
	return ob_get_clean();
};
$html = $screen();
$ok( 'the screen lists it as waiting for a retry', false !== strpos( $html, 'gone@example.org' ) && false !== strpos( $html, 'Next try' ) );
$drain();
$drain();
$drain();
$ok( 'after four tries both failed', '2' === $wpdb->get_var( "SELECT COUNT(*) FROM {$queue} WHERE newsletter_id = {$nl} AND status = 'failed' AND attempts = 4" ) );
$html = $screen( array( 'newsletter' => (string) $nl ) );
$ok( 'the screen shows both, with the reason', 2 === substr_count( $html, 'name="rows[]"' ) && 2 <= substr_count( $html, 'No such user' ) );
$ok( 'and a link to fix the contact', false !== strpos( $html, 'action=edit&#038;id=' . $ids['typo@exmaple.org'] ) );
$ok( 'and leaves out the other newsletter', false === strpos( $html, 'old@example.org' ) );
ob_start();
npmp_render_newsletter_reports();
$ok( 'Newsletter Reports links the count', false !== strpos( ob_get_clean(), '2, see why' ) );

echo "Resend\n";
$row = static fn( $email ) => (int) $GLOBALS['wpdb']->get_var( $GLOBALS['wpdb']->prepare( "SELECT id FROM {$GLOBALS['wpdb']->prefix}npmp_newsletter_queue WHERE email = %s", $email ) );
$members->update_member( $ids['typo@exmaple.org'], array( 'email' => 'typo@example.org' ) );
$done = NPMP_Newsletter_Manager::resend_failed( array( $row( 'typo@exmaple.org' ) ) );
$ok( 'one picked address goes back', array( 'resent' => 1, 'left' => 0 ) === $done, $done );
$ok( 'the drain is armed', false !== wp_next_scheduled( 'npmp_process_queued_newsletters' ) );
$drain();
$ok( 'only that person got mail, at the fixed address', array( 'ann@example.org', 'ann@example.org', 'typo@example.org' ) === $mailed(), $mailed() );
$ok( 'the other stays failed', '1' === $wpdb->get_var( "SELECT COUNT(*) FROM {$queue} WHERE email = 'gone@example.org' AND status = 'failed'" ) );
$ok( 'the newsletter reads sent again', 'sent' === get_post_meta( $nl, '_npmp_newsletter_status', true ) );
$members->update_member( $ids['gone@example.org'], array( 'status' => 'unsubscribed' ) );
$done = NPMP_Newsletter_Manager::resend_failed( null, $nl );
$ok( 'we leave out someone who unsubscribed', array( 'resent' => 0, 'left' => 1 ) === $done, $done );
$done = NPMP_Newsletter_Manager::resend_failed( array( $row( 'ann@example.org' ) ) );
$ok( 'a sent row can\'t go twice', array( 'resent' => 0, 'left' => 0 ) === $done, $done );
$done = NPMP_Newsletter_Manager::resend_failed( array( $row( 'old@example.org' ) ) );
$ok( 'a deleted newsletter stays put', array( 'resent' => 0, 'left' => 1 ) === $done, $done );
$ok( 'a late bounce turns a sent row failed', NPMP_Newsletter_Manager::mark_bounced( $row( 'ann@example.org' ), '550 5.1.1 gone' ) && ! NPMP_Newsletter_Manager::mark_bounced( $row( 'ann@example.org' ), 'again' ) );
$wpdb->insert( $queue, array( 'newsletter_id' => $nl, 'user_id' => $ids['ann@example.org'], 'email' => 'ann@example.org', 'status' => 'sent', 'queued_at' => current_time( 'mysql' ) ) );
$done = NPMP_Newsletter_Manager::resend_failed( array( $row( 'ann@example.org' ) ) );
$ok( 'and we don\'t resend to someone who has a sent copy', array( 'resent' => 0, 'left' => 1 ) === $done, $done );

echo "The daily limit\n";
@unlink( $sink );
$people = array();
for ( $i = 1; $i <= 5; $i++ ) {
	$people[] = $members->add_member( array( 'name' => "p$i", 'email' => "p$i@example.org", 'status' => 'subscribed' ) );
}
update_option( 'npmp_email_daily_cap', 3 );
$nl2 = wp_insert_post( array( 'post_type' => 'npmp_newsletter', 'post_title' => 'Rig letter 2', 'post_content' => '<p>Hi</p>', 'post_status' => 'publish' ) );
NPMP_Newsletter_Manager::queue_newsletter( $nl2 );
wp_mail( 'other-plugin@example.org', 'Not ours', 'x' );
$drain();
$ok( 'another plugin\'s email counts too, so 2 newsletters go', 3 === count( $mailed() ), $mailed() );
$drain();
$ok( 'the rest wait', 3 === count( $mailed() ) );
$ok( 'receipts still go out', npmp_send_mail( 'donor@example.org', 'Receipt', 'x' ) && 4 === count( $mailed() ) );
$wpdb->query( "UPDATE {$queue} SET queued_at = '2020-01-01 00:00:00' WHERE newsletter_id = {$nl2} AND status = 'pending'" );
$health = npmp_newsletter_queue_health_test();
$ok( 'Site Health says why, and calls nothing stuck', 'good' === $health['status'] && false !== strpos( $health['description'], '3 emails a day' ), $health );
update_option( 'npmp_email_sent_hours', array( (int) floor( time() / 3600 ) - 25 => 4 ) );
$drain();
$ok( 'a day later 3 more go', 7 === count( $mailed() ), $mailed() );

echo $fails ? "\n{$fails} FAILED\n" : "\nALL PASSED\n";
delete_option( 'npmp_email_daily_cap' );
exit( $fails ? 1 : 0 );
