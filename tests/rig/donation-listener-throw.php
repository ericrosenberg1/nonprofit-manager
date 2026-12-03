<?php
// Usage: NPMP_RIG_WP=/path/to/wp php tests/rig/donation-listener-throw.php
//
// A listener that throws on npmp_donation_recorded can't cost the donor a
// receipt. log_donation() fires that hook after it writes the row. A listener
// that threw there used to end the request before the caller sent the
// thank-you and added the contact. Every later request for the same gift (a
// refresh, Stripe's webhook) found the row, answered "duplicate", and sent
// nothing, so the donor never got a receipt.
//
// This runs the donor's return (npmp_maybe_finalize_stripe_donation) on a real
// WordPress with a real $wpdb, with api.stripe.com faked at the transport in
// Stripe's Checkout Session shape and a listener that throws once. It wants
// one donation row, one thank-you, the donor added as a contact, and a
// refresh that sends nothing more. Leaves no donations, members, or
// transients behind. Not run by the pre-push gate (it needs WordPress).
$wp_root = getenv( 'NPMP_RIG_WP' ) ?: '/tmp/npmp-rig/wp';
$_SERVER['HTTP_HOST']       = '127.0.0.1';
$_SERVER['REQUEST_URI']     = '/';
$_SERVER['SERVER_PROTOCOL'] = 'HTTP/1.1';
require $wp_root . '/wp-load.php';

$GLOBALS['rig_pass'] = 0;
$GLOBALS['rig_fail'] = 0;
function rig_check( $label, $expected, $actual ) {
	$ok = $expected === $actual;
	$GLOBALS[ $ok ? 'rig_pass' : 'rig_fail' ]++;
	printf( "  %s  %-66s %s\n", $ok ? 'PASS' : 'FAIL', $label, $ok ? '' : 'expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) );
}

$sid   = 'cs_test_rigthrow' . substr( md5( uniqid( '', true ) ), 0, 12 );
$email = 'rig-throw-' . substr( md5( $sid ), 0, 8 ) . '@example.test';

add_filter(
	'pre_http_request',
	function ( $pre, $args, $url ) use ( $sid, $email ) {
		if ( false === strpos( $url, 'api.stripe.com' ) ) {
			return $pre;
		}
		return array(
			'headers'  => array( 'content-type' => 'application/json', 'request-id' => 'req_rig' ),
			'body'     => wp_json_encode(
				array(
					'id'               => $sid,
					'object'           => 'checkout.session',
					'amount_subtotal'  => 2500,
					'amount_total'     => 2500,
					'currency'         => 'usd',
					'customer_details' => array( 'email' => $email, 'name' => 'Rig Donor' ),
					'customer_email'   => $email,
					'livemode'         => false,
					'metadata'         => array( 'gateway' => 'stripe', 'frequency' => 'one_time', 'npmp_site' => npmp_stripe_site_tag() ),
					'mode'             => 'payment',
					'payment_intent'   => 'pi_rig',
					'payment_status'   => 'paid',
					'status'           => 'complete',
				)
			),
			'response' => array( 'code' => 200, 'message' => 'OK' ),
			'cookies'  => array(),
			'filename' => null,
		);
	},
	10,
	3
);

$mails = array();
add_filter( 'pre_wp_mail', function ( $null, $atts ) use ( &$mails ) { $mails[] = $atts; return true; }, 10, 2 );

$throws = 0;
$armed  = true;
add_action(
	'npmp_donation_recorded',
	function () use ( &$throws, &$armed ) {
		if ( $armed ) {
			$armed = false;
			$throws++;
			throw new RuntimeException( 'rig: a donation listener threw' );
		}
	}
);

function rig_land( $session_id ) {
	$_GET = array( 'npmp_donation' => 'success', 'npmp_session_id' => $session_id );
	try {
		npmp_maybe_finalize_stripe_donation();
		$died = '';
	} catch ( Throwable $e ) {
		// On a live site the request ends here with a fatal error.
		$died = get_class( $e );
	}
	$_GET = array();
	return $died;
}

$prev_mode = get_option( 'npmp_stripe_mode', null );
$prev_key  = get_option( 'npmp_stripe_test_secret_key', null );
update_option( 'npmp_stripe_mode', 'test' );
update_option( 'npmp_stripe_test_secret_key', 'sk_test_rigdummy' );

$dm = NPMP_Donation_Manager::get_instance();
$mm = NPMP_Member_Manager::get_instance();

echo "== 1. The donor returns and a listener throws after the row is written ==\n";
$died = rig_land( $sid );
rig_check( 'the listener ran and threw', 1, $throws );
rig_check( 'the request went on', '', $died );
rig_check( 'the gift is on file', true, (bool) $dm->find_by_transaction_id( $sid ) );
rig_check( 'the donor got one thank-you', 1, count( $mails ) );
rig_check( 'and is a contact', true, (bool) $mm->get_member_by_email( $email ) );

echo "\n== 2. The donor refreshes the page ==\n";
delete_transient( 'npmp_stripe_fin_' . md5( $sid ) );
rig_land( $sid );
rig_check( 'still one thank-you', 1, count( $mails ) );
global $wpdb;
rig_check(
	'and one donation row',
	1,
	(int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = %s", NPMP_Donation_Manager::META_TXN_ID, $sid ) )
);

// Clean up.
$row = $dm->find_by_transaction_id( $sid );
$id  = is_object( $row ) ? (int) ( $row->id ?? $row->ID ?? 0 ) : (int) $row;
if ( $id ) {
	wp_delete_post( $id, true );
}
delete_transient( 'npmp_stripe_fin_' . md5( $sid ) );
$member = $mm->get_member_by_email( $email );
if ( $member ) {
	$mm->delete_member( $member->id );
}
null === $prev_mode ? delete_option( 'npmp_stripe_mode' ) : update_option( 'npmp_stripe_mode', $prev_mode );
null === $prev_key ? delete_option( 'npmp_stripe_test_secret_key' ) : update_option( 'npmp_stripe_test_secret_key', $prev_key );

printf( "\n%d passed, %d failed\n", $GLOBALS['rig_pass'], $GLOBALS['rig_fail'] );
exit( $GLOBALS['rig_fail'] > 0 ? 1 : 0 );
