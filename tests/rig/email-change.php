<?php
// Usage: NPMP_RIG_WP=/path/to/wp php tests/rig/email-change.php
//
// A subscriber changes their email address from [npmp_manage_preferences]
// (includes/npmp-email-change.php), on a real WordPress. Pete at U3A asked.
// The form needs the signed link and a nonce. We email the new address a
// link, a GET changes nothing, and the button's POST moves the contact with
// their status, choices, gifts, and queued emails. Links in emails we already
// sent keep working. With Pro active we also check groups, queued automation
// emails, a contact we stopped after bounces, and the privacy tools.
// Leaves no contacts, gifts, or queue rows behind. Not run by the pre-push gate.
$wp_root = getenv( 'NPMP_RIG_WP' ) ?: '/tmp/npmp-rig/wp';
$_SERVER['HTTP_HOST']       = '127.0.0.1';
$_SERVER['REQUEST_URI']     = '/';
$_SERVER['SERVER_PROTOCOL'] = 'HTTP/1.1';
$_SERVER['REQUEST_METHOD']  = 'GET';
$_SERVER['REMOTE_ADDR']     = '127.0.0.1';
$GLOBALS['rig_errors'] = array();
set_error_handler( function ( $no, $str, $errfile, $line ) {
	if ( false !== strpos( $errfile, 'nonprofit-manager' ) ) {
		$GLOBALS['rig_errors'][] = "$str @ " . basename( $errfile ) . ":$line";
	}
	return false;
} );
require $wp_root . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/template.php';

$GLOBALS['rig_pass'] = 0;
$GLOBALS['rig_fail'] = 0;
function rig_check( $label, $expected, $actual ) {
	$ok = $expected === $actual;
	$GLOBALS[ $ok ? 'rig_pass' : 'rig_fail' ]++;
	printf( "  %s  %-76s %s\n", $ok ? 'PASS' : 'FAIL', $label, $ok ? '' : 'expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) );
}
class Rig_Stop extends Error { public $payload = ''; public $status = 0; }
add_filter( 'wp_die_handler', function () {
	return function ( $msg, $title = '', $args = array() ) {
		$e          = new Rig_Stop( 'die' );
		$e->payload = is_string( $msg ) ? $msg : '';
		$e->status  = (int) ( is_array( $args ) ? ( $args['response'] ?? 500 ) : 500 );
		throw $e;
	};
} );
$GLOBALS['rig_limits'] = false;
add_filter( 'npmp_rate_limit_max', function ( $max ) { return $GLOBALS['rig_limits'] ? $max : 0; } );
$GLOBALS['rig_mails'] = array();
add_filter( 'pre_wp_mail', function ( $null, $atts ) { $GLOBALS['rig_mails'][] = $atts; return true; }, 10, 2 );

global $wpdb;
$mm  = NPMP_Member_Manager::get_instance();
$pro = function_exists( 'npmp_pro_ensure_group' );
wp_set_current_user( 0 );

function rig_page( $email, $token = null, $post = array() ) {
	$_GET                      = array( 'email' => $email, 'token' => $token ?? npmp_generate_preferences_token( $email ) );
	$_POST                     = $post;
	$_REQUEST                  = array_merge( $_GET, $_POST );
	$_SERVER['REQUEST_METHOD'] = $post ? 'POST' : 'GET';
	return do_shortcode( '[npmp_manage_preferences]' );
}
function rig_ask( $id, $email, $new, $nonce = null ) {
	$GLOBALS['rig_mails'] = array();
	return rig_page( $email, null, array( 'npmp_change_email' => '1', 'npmp_new_email' => $new, '_npmp_change_nonce' => $nonce ?? wp_create_nonce( 'npmp_change_email_' . $id ) ) );
}
function rig_link( $method = 'GET', $over = array(), $mail = null ) {
	$mail = $mail ?? end( $GLOBALS['rig_mails'] );
	preg_match( '#https?://\S+npmp_confirm_email_change\S*#', html_entity_decode( (string) $mail['message'] ), $m );
	parse_str( (string) wp_parse_url( $m[0] ?? '', PHP_URL_QUERY ), $q );
	$q                         = array_merge( $q, $over );
	$_GET                      = 'GET' === $method ? $q : array();
	$_POST                     = 'POST' === $method ? $q : array();
	$_REQUEST                  = $q;
	$_SERVER['REQUEST_METHOD'] = $method;
	try { npmp_handle_confirm_email_change(); } catch ( Rig_Stop $e ) { return $e; }
	return null;
}
function rig_email( $id ) { return (string) get_post_meta( $id, 'npmp_email', true ); }

$ann = (int) $mm->add_member( array( 'name' => 'Ann Old', 'email' => 'ann.old@change.test', 'status' => 'subscribed' ) );
$bob = (int) $mm->add_member( array( 'name' => 'Bob', 'email' => 'bob@change.test', 'status' => 'subscribed' ) );
$cy  = (int) $mm->add_member( array( 'email' => 'cy.old@change.test', 'status' => 'unsubscribed' ) );
npmp_save_subscriber_preferences( $ann, array( 'weekly_digest' => true ) );
$gift = (int) NPMP_Donation_Manager::get_instance()->log_donation( array( 'email' => 'ann.old@change.test', 'name' => 'Ann Old', 'amount' => 25, 'gateway' => 'stripe', 'transaction_id' => 'rig_change_1' ) );
$nl   = (int) wp_insert_post( array( 'post_type' => 'npmp_newsletter', 'post_status' => 'publish', 'post_title' => 'Rig' ) );
$q    = $wpdb->prefix . 'npmp_newsletter_queue';
foreach ( array( 'pending', 'sent' ) as $status ) {
	$wpdb->insert( $q, array( 'newsletter_id' => $nl, 'user_id' => $ann, 'email' => 'ann.old@change.test', 'status' => $status, 'queued_at' => current_time( 'mysql' ) ) );
}
if ( $pro ) {
	$art = npmp_pro_ensure_group( 'Rig Art' );
	npmp_pro_set_member_groups( $ann, array( $art ) );
	$leave = npmp_pro_groups_leave_url( 'ann.old@change.test', $art );
	wp_schedule_single_event( time() + 9000, 'npmp_send_automation_email', array( 'rig', 'ann.old@change.test', 'Ann', 0 ) );
	$wpdb->insert( $wpdb->prefix . 'npmp_automation_log', array( 'automation_id' => 'rig', 'recipient_email' => 'ann.old@change.test', 'status' => 'sent', 'sent_at' => current_time( 'mysql' ) ) );
}

echo "The form\n";
$html = rig_page( 'ann.old@change.test' );
rig_check( 'the page shows the form', true, false !== strpos( $html, 'name="npmp_new_email"' ) );
rig_check( 'one form never sits inside the other', true, strpos( $html, '</form>' ) < strpos( $html, 'npmp-change-email' ) || false === strpos( $html, 'npmp_save_preferences' ) );
rig_check( 'a bad token shows no form', false, strpos( rig_page( 'ann.old@change.test', 'nope' ), 'npmp_new_email' ) );
rig_ask( $ann, 'ann.old@change.test', 'ann.new@change.test', 'bad-nonce' );
rig_check( 'a bad nonce sends no email', 0, count( $GLOBALS['rig_mails'] ) );
rig_check( 'a typed non-address gets an answer', true, false !== strpos( rig_ask( $ann, 'ann.old@change.test', 'nope' ), 'Enter a valid email' ) );
rig_check( 'the same address gets an answer', true, false !== strpos( rig_ask( $ann, 'ann.old@change.test', 'Ann.Old@change.test' ), 'already get our emails' ) );
rig_check( 'and neither sends an email', 0, count( $GLOBALS['rig_mails'] ) );

echo "An address on the list\n";
$taken = rig_ask( $ann, 'ann.old@change.test', 'bob@change.test' );
rig_check( 'one email, to that address', array( 'bob@change.test' ), array_column( $GLOBALS['rig_mails'], 'to' ) );
rig_check( 'with no confirmation link', false, strpos( $GLOBALS['rig_mails'][0]['message'], 'npmp_confirm_email_change' ) );
rig_check( 'and no open request', '', get_post_meta( $ann, '_npmp_email_change', true ) );

echo "Ask, open, confirm\n";
$free = rig_ask( $ann, 'ann.old@change.test', 'ann.new@change.test' );
rig_check( 'the visitor reads the same answer either way', str_replace( 'bob@', 'X@', preg_replace( '/value="[^"]*"/', '', $taken ) ), str_replace( 'ann.new@', 'X@', preg_replace( '/value="[^"]*"/', '', $free ) ) );
rig_check( 'one email, to the new address', array( 'ann.new@change.test' ), array_column( $GLOBALS['rig_mails'], 'to' ) );
rig_check( 'which never names the old one', false, strpos( $GLOBALS['rig_mails'][0]['message'], 'ann.old' ) );
$mail = $GLOBALS['rig_mails'][0];
rig_check( 'nothing changed yet', 'ann.old@change.test', rig_email( $ann ) );
$get = rig_link( 'GET', array(), $mail );
rig_check( 'the link shows a button', true, $get && 200 === $get->status && false !== strpos( $get->payload, '<button' ) );
rig_check( 'the page never names the old address', false, strpos( $get->payload, 'ann.old' ) );
rig_check( 'and opening it changes nothing', 'ann.old@change.test', rig_email( $ann ) );
rig_check( 'a wrong key gets a 400', 400, rig_link( 'POST', array( 'token' => 'x' ), $mail )->status );
rig_check( 'another contact\'s ID gets a 400', 400, rig_link( 'POST', array( 'contact' => $bob ), $mail )->status );
$GLOBALS['rig_mails'] = array();
rig_check( 'the button answers 200', 200, rig_link( 'POST', array(), $mail )->status );
rig_check( 'the contact has the new address', 'ann.new@change.test', rig_email( $ann ) );
rig_check( 'the old address gets a notice', array( 'ann.old@change.test' ), array_column( $GLOBALS['rig_mails'], 'to' ) );
rig_check( 'the notice never names the new one', false, strpos( $GLOBALS['rig_mails'][0]['message'], 'ann.new' ) );
rig_check( 'a second press gets a 400', 400, rig_link( 'POST', array(), $mail )->status );

echo "What came along\n";
$now = $mm->get_member_by_email( 'ann.new@change.test' );
rig_check( 'same contact, name, and status', array( $ann, 'Ann Old', 'subscribed' ), array( $now->id, $now->name, $now->status ) );
rig_check( 'nobody has the old address', null, $mm->get_member_by_email( 'ann.old@change.test' ) );
rig_check( 'their digest choice', true, npmp_get_subscriber_preferences( $ann )['weekly_digest'] );
rig_check( 'their gift', array( 1, 25.0 ), array( count( $mm->get_member_donations( $now ) ), (float) NPMP_Donation_Manager::get_instance()->get_totals_for_email( 'ann.new@change.test' )['total'] ) );
rig_check( 'the gift\'s title', 'Ann Old (ann.new@change.test)', get_the_title( $gift ) );
rig_check( 'the waiting email moves and the sent row stays', array( 'pending' => 'ann.new@change.test', 'sent' => 'ann.old@change.test' ), array_column( $wpdb->get_results( $wpdb->prepare( "SELECT status, email FROM {$q} WHERE newsletter_id = %d ORDER BY status", $nl ), ARRAY_A ), 'email', 'status' ) );
$old_page = rig_page( 'ann.old@change.test' );
rig_check( 'the old preferences link explains, and shows no form or new address', array( true, false, false ), array( false !== strpos( $old_page, 'You changed your email address' ), strpos( $old_page, 'npmp_new_email' ), strpos( $old_page, 'ann.new' ) ) );
if ( $pro ) {
	rig_check( 'Pro: their group', array( $art ), array_map( 'intval', npmp_pro_get_member_groups( $ann ) ) );
	rig_check( 'Pro: the queued automation email', array( false, true ), array( (bool) wp_next_scheduled( 'npmp_send_automation_email', array( 'rig', 'ann.old@change.test', 'Ann', 0 ) ), (bool) wp_next_scheduled( 'npmp_send_automation_email', array( 'rig', 'ann.new@change.test', 'Ann', 0 ) ) ) );
	parse_str( (string) wp_parse_url( $leave, PHP_URL_QUERY ), $lq );
	$_REQUEST = $lq;
	rig_check( 'Pro: the old leave link still reads', 'ok', npmp_pro_groups_read_link( 'leave' )['state'] );
	rig_check( 'Pro: and takes them out of the group', array( true, array() ), array( npmp_pro_groups_leave( 'ann.old@change.test', $art ), npmp_pro_get_member_groups( $ann ) ) );
	$export = wp_json_encode( npmp_pro_privacy_export( 'ann.new@change.test' ) );
	rig_check( 'Pro: the export covers emails sent to the old address', true, false !== strpos( $export, 'npmp-automation-log-' ) );
}
$export = wp_json_encode( npmp_privacy_export_contact( 'ann.new@change.test' ) );
rig_check( 'the export lists the earlier address', true, false !== strpos( $export, 'ann.old@change.test' ) );
rig_check( 'an unsubscribe link from an old email works', array( true, 'unsubscribed' ), array( npmp_unsubscribe_email_everywhere( 'ann.old@change.test' ), get_post_meta( $ann, 'npmp_status', true ) ) );
$dan = (int) $mm->add_member( array( 'email' => 'ann.old@change.test', 'name' => 'Dan', 'status' => 'subscribed' ) );
npmp_unsubscribe_email_everywhere( 'ann.old@change.test' );
rig_check( 'a contact who has the address now wins', 'unsubscribed', get_post_meta( $dan, 'npmp_status', true ) );
rig_check( 'and the privacy tools leave that address to them', array(), npmp_contact_former_emails( array( $ann ) ) );

echo "Late and repeat links\n";
rig_ask( $cy, 'cy.old@change.test', 'cy.first@change.test' );
$first = $GLOBALS['rig_mails'][0];
rig_ask( $cy, 'cy.old@change.test', 'cy.new@change.test' );
$second = $GLOBALS['rig_mails'][0];
rig_check( 'only the newest link works', 400, rig_link( 'POST', array(), $first )->status );
$p = get_post_meta( $cy, '_npmp_email_change', true );
update_post_meta( $cy, '_npmp_email_change', array_merge( $p, array( 'time' => time() - 8 * DAY_IN_SECONDS ) ) );
rig_check( 'an 8-day-old link gets a 400', 400, rig_link( 'POST', array(), $second )->status );
update_post_meta( $cy, '_npmp_email_change', $p );
$eve = (int) $mm->add_member( array( 'email' => 'cy.new@change.test', 'name' => 'Eve', 'status' => 'subscribed' ) );
rig_check( 'an address someone took since gets a 409', array( 409, 'cy.old@change.test' ), array( rig_link( 'POST', array(), $second )->status, rig_email( $cy ) ) );
$mm->delete_member( $eve );
$mm->forget_email();
rig_ask( $cy, 'cy.old@change.test', 'cy.new@change.test' );
rig_check( 'an unsubscribed contact can move', 200, rig_link( 'POST' )->status );
rig_check( 'stays unsubscribed, and the address stays the name', array( 'unsubscribed', 'cy.new@change.test' ), array( get_post_meta( $cy, 'npmp_status', true ), get_the_title( $cy ) ) );

echo "From the contact's edit screen\n";
$mm->update_member( $bob, array( 'email' => 'bob.two@change.test' ) );
rig_check( 'an admin\'s change keeps old links working', $bob, (int) ( npmp_contact_by_former_email( 'bob@change.test' )->id ?? 0 ) );
$mm->update_member( $bob, array( 'email' => 'bob@change.test' ) );
rig_check( 'moving back leaves one old address', array( 'bob.two@change.test' ), get_post_meta( $bob, '_npmp_former_email' ) );
$mm->update_member( $bob, array( 'email' => 'Bob@change.test' ) );
rig_check( 'a change of capitals is no move', array( 'bob.two@change.test' ), get_post_meta( $bob, '_npmp_former_email' ) );
if ( function_exists( 'npmp_pro_delivery_stop' ) ) {
	npmp_save_subscriber_preferences( $bob, array( 'weekly_digest' => true ) );
	npmp_pro_delivery_stop( $bob, 'no such user', 3 );
	rig_check( 'Pro: a stopped contact is inactive', 'inactive', get_post_meta( $bob, 'npmp_status', true ) );
	$mm->update_member( $bob, array( 'email' => 'bob.three@change.test' ) );
	rig_check( 'Pro: a new address starts their emails', array( 'subscribed', true ), array( get_post_meta( $bob, 'npmp_status', true ), npmp_get_subscriber_preferences( $bob )['weekly_digest'] ) );
}

echo "Limits\n";
// Counts from an earlier run of this rig last an hour.
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '%transient%npmp_rl_%'" );
wp_cache_flush();
$GLOBALS['rig_limits'] = true;
$sent = 0;
for ( $i = 1; $i <= 5; $i++ ) {
	rig_ask( $dan, 'ann.old@change.test', 'flood@change.test' );
	$sent += count( $GLOBALS['rig_mails'] );
}
rig_check( 'one address gets at most 3 an hour', 3, $sent );
rig_check( 'a sixth try hears to wait', true, false !== strpos( rig_ask( $dan, 'ann.old@change.test', 'other@change.test' ), 'try again later' ) );
$GLOBALS['rig_limits'] = false;

echo "Erase\n";
$mm->delete_member( $dan );
$mm->forget_email();
$mm->update_member( $ann, array( 'status' => 'subscribed' ) );
if ( $pro ) {
	npmp_pro_privacy_erase( 'ann.new@change.test' );
	rig_check( 'Pro: no log row names the old address', 0, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}npmp_automation_log WHERE recipient_email = 'ann.old@change.test'" ) );
}
npmp_privacy_erase( 'ann.new@change.test', 1 );
npmp_privacy_erase( 'ann.new@change.test', 2 );
rig_check( 'no queue row names either address', 0, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$q} WHERE email LIKE 'ann.%@change.test'" ) );
rig_check( 'the contact and both addresses are gone', 0, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_value LIKE '%ann.%@change.test%'" ) );

foreach ( array( $ann, $bob, $cy, $dan, $gift, $nl ) as $id ) {
	wp_delete_post( $id, true );
}
foreach ( get_posts( array( 'post_type' => 'npmp_contact', 'numberposts' => -1, 'post_status' => 'any', 's' => 'change.test' ) ) as $left ) {
	wp_delete_post( $left->ID, true );
}
$wpdb->query( $wpdb->prepare( "DELETE FROM {$q} WHERE newsletter_id = %d", $nl ) );
if ( $pro ) {
	wp_delete_term( $art, 'npmp_group' );
	wp_clear_scheduled_hook( 'npmp_send_automation_email', array( 'rig', 'ann.new@change.test', 'Ann', 0 ) );
}
rig_check( 'no PHP notices from the plugins', array(), $GLOBALS['rig_errors'] );
printf( "\n%d passed, %d failed\n", $GLOBALS['rig_pass'], $GLOBALS['rig_fail'] );
exit( $GLOBALS['rig_fail'] ? 1 : 0 );
