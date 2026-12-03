<?php
/**
 * Real-WordPress check of the Get started list and the pages the setup wizard
 * makes (includes/npmp-getting-started.php).
 *
 * Run on a throwaway site with the plugin active and the wizard not yet run:
 *   wp eval-file tests/rig/getting-started.php
 *
 * It makes the pages twice (the second run must make none), reads each page's
 * status and the options that point at it, renders the list as an
 * administrator, turns on PayPal with a test address, and hides the list. It
 * deletes the pages it made and puts every option back at the end.
 */

defined( 'ABSPATH' ) || exit( 'Run with wp eval-file.' );

$GLOBALS['npmp_rig_pass'] = 0;
$GLOBALS['npmp_rig_fail'] = 0;
/**
 * Print one check.
 *
 * @param string $label    What.
 * @param mixed  $expected Expected.
 * @param mixed  $actual   Actual.
 */
function npmp_rig_check( $label, $expected, $actual ) {
	$ok = $expected === $actual;
	$ok ? ++$GLOBALS['npmp_rig_pass'] : ++$GLOBALS['npmp_rig_fail'];
	printf( "  %s  %-62s %s\n", $ok ? 'PASS' : 'FAIL', $label, $ok ? '' : 'expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) );
}

if ( ! function_exists( 'npmp_getting_started_make_pages' ) ) {
	echo "NEEDS: Nonprofit Manager active with includes/npmp-getting-started.php\n";
	exit( 2 );
}

// The payment checks need the Donations module, which loads only when the
// site had Donations on before this script started.
if ( ! function_exists( 'npmp_payment_setup_gaps' ) ) {
	echo "NEEDS: Donations on before the run: wp eval 'update_option( \"npmp_enabled_features\", array( \"members\" => true, \"newsletters\" => true, \"donations\" => true, \"calendar\" => true ) );'\n";
	exit( 2 );
}

$npmp_rig_keep = array();
foreach ( array( 'npmp_enabled_features', 'npmp_getting_started', 'npmp_getting_started_dismissed', 'npmp_getting_started_pages', 'npmp_calendar_page_id', 'npmp_donation_page_id', 'npmp_membership_form_settings', 'npmp_enabled_payment_gateways', 'npmp_paypal_email', 'npmp_setup_goals' ) as $npmp_rig_opt ) {
	$npmp_rig_keep[ $npmp_rig_opt ] = get_option( $npmp_rig_opt, null );
}
$npmp_rig_admin = get_users( array( 'role' => 'administrator', 'number' => 1 ) );
wp_set_current_user( $npmp_rig_admin ? $npmp_rig_admin[0]->ID : 1 );

// Set aside any page this site already has for these forms, so the run
// starts like a new site. Each goes back to its status at the end.
$npmp_rig_aside = array();
foreach ( array( 'donation', 'signup', 'calendar' ) as $npmp_rig_kind ) {
	while ( $npmp_rig_found = npmp_form_page_find( $npmp_rig_kind ) ) {
		$npmp_rig_aside[ $npmp_rig_found ] = get_post_status( $npmp_rig_found );
		wp_update_post( array( 'ID' => $npmp_rig_found, 'post_status' => 'private' ) );
	}
}

delete_option( 'npmp_setup_goals' );

echo "The wizard's pages\n";
delete_option( 'npmp_calendar_page_id' );
delete_option( 'npmp_donation_page_id' );
delete_option( 'npmp_getting_started_pages' );
update_option( 'npmp_enabled_payment_gateways', array() );
$npmp_rig_settings = (array) get_option( 'npmp_membership_form_settings', array() );
unset( $npmp_rig_settings['signup_page_id'] );
update_option( 'npmp_membership_form_settings', $npmp_rig_settings );
$npmp_rig_enabled = array(
	'members'     => true,
	'newsletters' => true,
	'donations'   => true,
	'calendar'    => true,
	'social'      => false,
);
update_option( 'npmp_enabled_features', $npmp_rig_enabled );
npmp_getting_started_turn_on();

$npmp_rig_made = npmp_getting_started_make_pages( $npmp_rig_enabled );
npmp_rig_check( 'three pages made', array( 'calendar', 'donation', 'signup' ), array_values( array_intersect( array( 'calendar', 'donation', 'signup' ), array_keys( $npmp_rig_made ) ) ) );
npmp_rig_check( 'Donate page is a draft with no payment method', 'draft', get_post_status( $npmp_rig_made['donation'] ?? 0 ) );
npmp_rig_check( 'and is not the saved donation page', 0, absint( get_option( 'npmp_donation_page_id', 0 ) ) );
npmp_rig_check( 'Events Calendar page is live', 'publish', get_post_status( $npmp_rig_made['calendar'] ?? 0 ) );
npmp_rig_check( 'and is the saved calendar page', (int) ( $npmp_rig_made['calendar'] ?? -1 ), (int) get_option( 'npmp_calendar_page_id' ) );
npmp_rig_check( 'Join page is live', 'publish', get_post_status( $npmp_rig_made['signup'] ?? 0 ) );
$npmp_rig_settings = (array) get_option( 'npmp_membership_form_settings', array() );
npmp_rig_check( 'and is the saved signup page', (int) ( $npmp_rig_made['signup'] ?? -1 ), (int) ( $npmp_rig_settings['signup_page_id'] ?? 0 ) );
npmp_rig_check( 'the Join page counts as the clear signup page', true, npmp_form_page_is_clear( get_post( $npmp_rig_made['signup'] ?? 0 ), 'signup' ) );
npmp_rig_check( 'a second run makes nothing', array(), npmp_getting_started_make_pages( $npmp_rig_enabled ) );

echo "\nThe pages visitors see\n";
foreach ( array( 'calendar' => 'npmp-calendar-wrapper', 'signup' => 'npmp-email-signup' ) as $npmp_rig_kind => $npmp_rig_class ) {
	$GLOBALS['post'] = get_post( $npmp_rig_made[ $npmp_rig_kind ] );
	$GLOBALS['wp_query'] = new WP_Query( array( 'page_id' => $npmp_rig_made[ $npmp_rig_kind ] ) );
	$GLOBALS['wp_query']->the_post();
	$npmp_rig_html = apply_filters( 'the_content', get_post_field( 'post_content', $npmp_rig_made[ $npmp_rig_kind ] ) );
	npmp_rig_check( "$npmp_rig_kind page prints its form once", 1, preg_match_all( '/class="' . preg_quote( $npmp_rig_class, '/' ) . '[ "]/', $npmp_rig_html ) );
	wp_reset_postdata();
}

echo "\nThe list\n";
ob_start();
npmp_getting_started_render();
$npmp_rig_list = ob_get_clean();
npmp_rig_check( 'shows to an administrator', true, false !== strpos( $npmp_rig_list, 'npmp-getting-started' ) );
npmp_rig_check( 'counts 2 of 7 done (both live pages)', true, false !== strpos( $npmp_rig_list, '2 of 7' ) );
npmp_rig_check( 'the Pro notice waits', false, npmp_pro_notice_should_show() );

echo "\nGoals from setup\n";
delete_option( 'npmp_setup_goals' );
npmp_rig_check( 'no goals: plain heading', true, false !== strpos( $npmp_rig_list, '>Get started<' ) );
npmp_setup_goals_save( npmp_setup_goals_clean( array( 'email', 'events' ), 'board', 'under_100' ) );
$npmp_rig_goals = npmp_setup_goals();
npmp_rig_check( 'goals saved in wizard order', array( 'events', 'email' ), $npmp_rig_goals['goals'] );
npmp_rig_check( 'with a time', true, abs( time() - (int) $npmp_rig_goals['saved_at'] ) < 60 );
npmp_rig_check( 'and never autoloaded', true, in_array( $GLOBALS['wpdb']->get_var( "SELECT autoload FROM {$GLOBALS['wpdb']->options} WHERE option_name = 'npmp_setup_goals'" ), array( 'no', 'off' ), true ) );
$npmp_rig_first = $npmp_rig_goals;
$npmp_rig_first['saved_at'] = time() - 5 * DAY_IN_SECONDS;
update_option( 'npmp_setup_goals', $npmp_rig_first, false );
npmp_setup_goals_save( npmp_setup_goals_clean( array( 'members' ), 'staff', '' ) );
npmp_rig_check( 'a wizard rerun saves the new goals', array( 'members' ), npmp_setup_goals()['goals'] );
npmp_rig_check( 'and keeps the first date', $npmp_rig_first['saved_at'], npmp_setup_goals()['saved_at'] );
update_option( 'npmp_setup_goals', $npmp_rig_goals, false );
ob_start();
npmp_getting_started_render();
$npmp_rig_list = ob_get_clean();
npmp_rig_check( 'heading names the picks', true, false !== strpos( $npmp_rig_list, 'Get started with what you picked' ) );
npmp_rig_check( 'the first event comes first', true, strpos( $npmp_rig_list, 'Add your first event' ) < strpos( $npmp_rig_list, 'Add your first contact' ) );
npmp_rig_check( 'three steps fold under More steps', true, false !== strpos( $npmp_rig_list, 'More steps (3)' ) );
npmp_rig_check( 'open goal steps fill the front', true, strpos( $npmp_rig_list, 'Send your first newsletter' ) < strpos( $npmp_rig_list, 'More steps' ) );
npmp_rig_check( 'and a finished page folds', true, strpos( $npmp_rig_list, 'Show your calendar to visitors' ) > strpos( $npmp_rig_list, 'More steps' ) );
npmp_rig_check( 'the count still covers every step', true, false !== strpos( $npmp_rig_list, '2 of 7' ) );

$npmp_rig_nl = array();
foreach ( array( '_npmp_import_key' => 'mailpoet:rig1', '_npmp_newsletter_scheduled_event' => 1, '' => '' ) as $npmp_rig_key => $npmp_rig_val ) {
	$npmp_rig_id = wp_insert_post( array( 'post_type' => 'npmp_newsletter', 'post_status' => 'publish', 'post_title' => 'Rig newsletter' ) );
	update_post_meta( $npmp_rig_id, '_npmp_newsletter_status', 'sent' );
	if ( '' !== $npmp_rig_key ) {
		update_post_meta( $npmp_rig_id, $npmp_rig_key, $npmp_rig_val );
	}
	$npmp_rig_nl[] = $npmp_rig_id;
	if ( 2 === count( $npmp_rig_nl ) ) {
		npmp_rig_check( 'an imported or event newsletter leaves the step open', 0, npmp_getting_started_sent_newsletters() );
	}
}
npmp_rig_check( 'a newsletter the owner sent counts', 1, npmp_getting_started_sent_newsletters() );
foreach ( $npmp_rig_nl as $npmp_rig_id ) {
	wp_delete_post( $npmp_rig_id, true );
}

define( 'WP_ADMIN', true );
require_once ABSPATH . 'wp-admin/includes/screen.php';
require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
set_current_screen( 'nonprofit-manager_page_npmp_general_settings' );
npmp_rig_check( 'no reminder on day one', null, npmp_goal_nudge_item() );
$npmp_rig_goals['saved_at'] = time() - 4 * DAY_IN_SECONDS;
update_option( 'npmp_setup_goals', $npmp_rig_goals, false );
$npmp_rig_nudge = npmp_goal_nudge_item();
npmp_rig_check( 'on day four the reminder names the first event', 'event', $npmp_rig_nudge['id'] ?? '' );
ob_start();
do_action( 'admin_notices' );
$npmp_rig_notices = ob_get_clean();
npmp_rig_check( 'the notice prints with a hand offered', true, false !== strpos( $npmp_rig_notices, 'Want a hand?' ) );
npmp_rig_check( 'and no Pro notice beside it', false, false !== strpos( $npmp_rig_notices, 'See Pro plans' ) );
set_current_screen( 'toplevel_page_npmp_main' );
npmp_rig_check( 'no reminder over the list itself', null, npmp_goal_nudge_item() );
set_current_screen( 'nonprofit-manager_page_npmp_general_settings' );
update_user_meta( get_current_user_id(), NPMP_GOAL_NUDGE_DISMISSED, 1 );
npmp_rig_check( 'dismissed: gone', null, npmp_goal_nudge_item() );
delete_user_meta( get_current_user_id(), NPMP_GOAL_NUDGE_DISMISSED );

update_option( 'npmp_enabled_payment_gateways', array( 'paypal_link' ) );
update_option( 'npmp_paypal_email', 'rig@example.test' );
npmp_rig_check( 'PayPal with an address counts as a payment method', true, npmp_getting_started_payment_ready() );
update_option( 'npmp_paypal_email', '' );
npmp_rig_check( 'PayPal with no address does not', false, npmp_getting_started_payment_ready() );

update_option( 'npmp_getting_started_dismissed', 1 );
npmp_rig_check( 'hidden: the list stops', false, npmp_getting_started_should_show() );

foreach ( $npmp_rig_made as $npmp_rig_id ) {
	wp_delete_post( $npmp_rig_id, true );
}
foreach ( $npmp_rig_aside as $npmp_rig_id => $npmp_rig_status ) {
	wp_update_post( array( 'ID' => $npmp_rig_id, 'post_status' => $npmp_rig_status ) );
}
foreach ( $npmp_rig_keep as $npmp_rig_opt => $npmp_rig_val ) {
	null === $npmp_rig_val ? delete_option( $npmp_rig_opt ) : update_option( $npmp_rig_opt, $npmp_rig_val );
}

printf( "\n%d passed, %d failed\n", $GLOBALS['npmp_rig_pass'], $GLOBALS['npmp_rig_fail'] );
exit( $GLOBALS['npmp_rig_fail'] ? 1 : 0 );
