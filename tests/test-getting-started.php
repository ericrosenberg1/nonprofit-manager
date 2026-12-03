<?php
/**
 * The Get started list on the Overview (includes/npmp-getting-started-pure.php)
 * and how the wizard, the Pro notice, and the tour hand off to it.
 *
 * On a fresh WordPress 7.1.5 install on 2026-12-03 the wizard and the tour
 * left a new owner with settings links and no public page: no donation form,
 * no calendar, and no signup form. These checks pin which steps show for the
 * parts the owner ticked, when each counts as done, which pages the wizard
 * makes and in what status, and that the Pro notice and the tour wait behind
 * the list. The real wizard post, pages, and screens are checked on a
 * WordPress rig (tests/rig/getting-started.php).
 *
 * Run: php tests/test-getting-started.php
 */

require_once __DIR__ . '/bootstrap.php';
require_once dirname( __DIR__ ) . '/includes/npmp-getting-started-pure.php';

/**
 * The IDs of the items, in order.
 *
 * @param array[] $items Items.
 * @return string
 */
function t_ids( array $items ) {
	return implode( ',', array_map( static function ( $i ) { return $i['id']; }, $items ) );
}

/**
 * One item by ID.
 *
 * @param array[] $items Items.
 * @param string  $id    ID.
 * @return array
 */
function t_item( array $items, $id ) {
	foreach ( $items as $item ) {
		if ( $id === $item['id'] ) {
			return $item;
		}
	}
	return array();
}

$urls = array(
	'add_contact'       => 'https://x.test/wp-admin/admin.php?page=npmp_members&action=new',
	'import'            => 'https://x.test/wp-admin/admin.php?page=npmp_import',
	'payment_settings'  => 'https://x.test/wp-admin/admin.php?page=npmp_payment_settings',
	'donation_settings' => 'https://x.test/wp-admin/admin.php?page=npmp_donation_settings',
	'add_event'         => 'https://x.test/wp-admin/post-new.php?post_type=npmp_event',
	'event_settings'    => 'https://x.test/wp-admin/admin.php?page=npmp_event_settings',
	'membership_forms'  => 'https://x.test/wp-admin/admin.php?page=npmp_membership_forms',
);
$all  = array(
	'members'   => true,
	'donations' => true,
	'calendar'  => true,
);

echo "Which steps show\n";
$items = npmp_getting_started_items( array( 'features' => $all, 'urls' => $urls ) );
check( 'every part on: six steps in order', 'contact,payment,donation_page,event,calendar_page,signup_page', t_ids( $items ) );
check( 'nothing done on a new site', 6, npmp_getting_started_open_count( $items ) );
$items = npmp_getting_started_items( array( 'features' => array( 'members' => true ), 'urls' => $urls ) );
check( 'contacts only: add a contact, then the signup page', 'contact,signup_page', t_ids( $items ) );
$items = npmp_getting_started_items( array( 'features' => array( 'donations' => true ), 'urls' => $urls ) );
check( 'donations only: payment, then the page', 'payment,donation_page', t_ids( $items ) );
$items = npmp_getting_started_items( array( 'features' => array( 'calendar' => true ), 'urls' => $urls ) );
check( 'events only: an event, then the calendar page', 'event,calendar_page', t_ids( $items ) );
check( 'no parts on: no steps', '', t_ids( npmp_getting_started_items( array( 'features' => array() ) ) ) );

echo "\nWhen a step counts as done\n";
$state = array(
	'features'      => $all,
	'urls'          => $urls,
	'contacts'      => 1,
	'payment_ready' => true,
	'events'        => 2,
	'pages'         => array(
		'donation' => array( 'id' => 10, 'status' => 'publish', 'edit' => 'e10', 'view' => 'https://x.test/donate/' ),
		'calendar' => array( 'id' => 11, 'status' => 'publish', 'edit' => 'e11', 'view' => 'https://x.test/events-calendar/' ),
		'signup'   => array( 'id' => 12, 'status' => 'publish', 'edit' => 'e12', 'view' => 'https://x.test/join/' ),
	),
);
$items = npmp_getting_started_items( $state );
check( 'everything in place: nothing left', 0, npmp_getting_started_open_count( $items ) );
check( 'a live page links to the page itself', array( 'View page' => 'https://x.test/donate/' ), t_item( $items, 'donation_page' )['links'] );

$draft                     = $state;
$draft['pages']['donation']['status'] = 'draft';
$draft['payment_ready']    = false;
$items                     = npmp_getting_started_items( $draft );
check( 'a draft Donate page is a step to do', false, t_item( $items, 'donation_page' )['done'] );
check( 'and links to the draft in the editor', array( 'Open the draft' => 'e10' ), t_item( $items, 'donation_page' )['links'] );
check( 'with no payment method, that step is open', false, t_item( $items, 'payment' )['done'] );
check( 'and links to Payment Settings', array( 'Payment Settings' => $urls['payment_settings'] ), t_item( $items, 'payment' )['links'] );

$none                     = $state;
$none['pages']['donation'] = array();
$items                    = npmp_getting_started_items( $none );
check( 'with no Donate page, the step points to Donation Settings', array( 'Donation Settings' => $urls['donation_settings'] ), t_item( $items, 'donation_page' )['links'] );
check( 'and stays open', false, t_item( $items, 'donation_page' )['done'] );

$zero             = $state;
$zero['contacts'] = 0;
$zero['events']   = 0;
$items            = npmp_getting_started_items( $zero );
check( 'no contacts: Add Contact and Import', array( 'Add Contact' => $urls['add_contact'], 'Import a list' => $urls['import'] ), t_item( $items, 'contact' )['links'] );
check( 'no events: open', false, t_item( $items, 'event' )['done'] );

$gone                      = $state;
$gone['pages']['calendar'] = array( 'id' => 11, 'status' => 'trash' );
$items                     = npmp_getting_started_items( $gone );
check( 'a calendar page that is not live leaves the step open', false, t_item( $items, 'calendar_page' )['done'] );
check( 'and points to Events Settings', array( 'Events Settings' => $urls['event_settings'] ), t_item( $items, 'calendar_page' )['links'] );

echo "\nThe words this site uses\n";
$church          = $state;
$church['words'] = array( 'donations_lc' => 'gifts', 'donation' => 'Gift' );
$church['pages']['donation']['status'] = 'draft';
$items           = npmp_getting_started_items( $church );
check( 'payment step says gifts', 'Turn on a way to take gifts', t_item( $items, 'payment' )['title'] );
check( 'page step says Gift', 'Publish your Gift page', t_item( $items, 'donation_page' )['title'] );

echo "\nThe pages the wizard makes\n";
check( 'every part, nothing there, no payment: a draft Donate page and two live pages', array( 'donation' => 'draft', 'calendar' => 'publish', 'signup' => 'publish' ), npmp_getting_started_page_plan( $all, array(), false ) );
check( 'with a payment method ready, the Donate page goes live', 'publish', npmp_getting_started_page_plan( $all, array(), true )['donation'] );
check( 'a page the site already has is never made twice', array( 'signup' => 'publish' ), npmp_getting_started_page_plan( $all, array( 'donation' => 4, 'calendar' => 5 ), false ) );
check( 'a part left off gets no page', array( 'donation' => 'draft' ), npmp_getting_started_page_plan( array( 'donations' => true ), array(), false ) );
check( 'no parts: no pages', array(), npmp_getting_started_page_plan( array(), array(), true ) );

echo "\nThe copy\n";
foreach ( npmp_getting_started_items( $draft ) as $item ) {
	foreach ( array( 'title', 'hint' ) as $field ) {
		check( "{$item['id']} {$field}: no em dash or semicolon", false, false !== strpos( $item[ $field ], "\xE2\x80\x94" ) || false !== strpos( $item[ $field ], ';' ) );
	}
}

echo "\nThe hand-offs\n";
$root   = dirname( __DIR__ );
$wizard = file_get_contents( $root . '/includes/npmp-setup-wizard.php' );
$tour   = file_get_contents( $root . '/includes/onboarding/class-tour.php' );
$notice = file_get_contents( $root . '/includes/npmp-pro-notice.php' );
$main   = file_get_contents( $root . '/nonprofit-manager.php' );
$wiring = file_get_contents( $root . '/includes/npmp-getting-started.php' );
check( 'the plugin loads the list', true, false !== strpos( $main, "includes/npmp-getting-started.php'" ) );
check( 'the wizard offers to make the pages, ticked', 1, preg_match( '/name="npmp_setup_make_pages" value="1" checked/', $wizard ) );
check( 'Complete Setup turns the list on and makes pages only when ticked', 1, preg_match( "/npmp_getting_started_turn_on\(\);\s*if \( ! empty\( \\\$_POST\['npmp_setup_make_pages'\] \) \) \{\s*npmp_getting_started_make_pages\( \\\$enabled \);/", $wizard ) );
check( 'Skip turns the list on too', 2, substr_count( $wizard, 'npmp_getting_started_turn_on()' ) );
check( 'the tour modal waits behind the list', 2, substr_count( $tour, 'self::getting_started_showing()' ) );
check( 'the Pro notice waits behind the list', true, false !== strpos( $notice, 'npmp_getting_started_should_show()' ) );
check( 'hiding the list is nonce-guarded', true, false !== strpos( $wiring, "check_admin_referer( 'npmp_getting_started_hide' )" ) );
check( 'a draft Donate page never becomes the saved donation page', 1, preg_match( "/'donation' === \\\$kind && 'publish' === \\\$status/", $wiring ) );

printf( "\n%d passed, %d failed\n", $pass, $fail );
exit( $fail ? 1 : 0 );
