<?php
/**
 * Real-WordPress check of the read-only abilities (includes/npmp-abilities.php)
 * on WordPress 6.9 or later, with WordPress's MCP Adapter plugin for the http phase.
 *
 * Run each phase in its own process, since WordPress builds the abilities
 * registry once a request:
 *   wp eval-file tests/rig/abilities.php seed   (contacts, gifts, events; box off)
 *   wp eval-file tests/rig/abilities.php off    (box off: none of ours registered)
 *   wp eval-file tests/rig/abilities.php enable (turns the box on)
 *   wp eval-file tests/rig/abilities.php on     (box on: runs every ability)
 *   wp eval-file tests/rig/abilities.php members-off, then nocontacts, then members-on
 *                                               (overview with Contacts off and Donations on)
 *   NPMP_RIG_URL=http://127.0.0.1:8899 wp eval-file tests/rig/abilities.php http
 *                                               (MCP JSON-RPC over HTTP with an application password)
 *   wp eval-file tests/rig/abilities.php clean  (deletes what seed made, box off)
 *
 * The http phase needs the site served at NPMP_RIG_URL (PHP_CLI_SERVER_WORKERS=4 php -S),
 * WP_ENVIRONMENT_TYPE local (application passwords over plain http), and the MCP Adapter active.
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
	printf( "  %s  %-66s %s\n", $ok ? 'PASS' : 'FAIL', $label, $ok ? '' : 'expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) );
}

$npmp_rig_phase = isset( $args[0] ) ? (string) $args[0] : '';

if ( ! function_exists( 'npmp_abilities_supported' ) ) {
	echo "NEEDS: Nonprofit Manager active with includes/npmp-abilities.php\n";
	exit( 2 );
}
if ( ! npmp_abilities_supported() ) {
	echo "NEEDS: WordPress 6.9 or later (this site runs " . get_bloginfo( 'version' ) . ")\n";
	exit( 2 );
}
$npmp_rig_features = (array) get_option( 'npmp_enabled_features', array() );
if ( ! in_array( $npmp_rig_phase, array( 'seed', 'nocontacts', 'members-on' ), true ) && ( empty( $npmp_rig_features['members'] ) || empty( $npmp_rig_features['donations'] ) || empty( $npmp_rig_features['calendar'] ) ) ) {
	echo "NEEDS: run the seed phase first (it turns on Members, Donations, and Events)\n";
	exit( 2 );
}

/**
 * The rig's posts, by marker meta.
 *
 * @param string $type Post type.
 * @return int[]
 */
function npmp_rig_posts( $type ) {
	return get_posts(
		array(
			'post_type'   => $type,
			'post_status' => 'any',
			'numberposts' => -1,
			'fields'      => 'ids',
			'meta_key'    => '_npmp_rig_abilities', // phpcs:ignore WordPress.DB.SlowDBQuery
		)
	);
}

/**
 * A user with one role, made once.
 *
 * @param string $role Role.
 * @return int
 */
function npmp_rig_user( $role ) {
	$login = 'rig_' . $role;
	$user  = get_user_by( 'login', $login );
	if ( $user ) {
		return (int) $user->ID;
	}
	return (int) wp_insert_user( array( 'user_login' => $login, 'user_pass' => wp_generate_password(), 'user_email' => $login . '@example.test', 'role' => $role ) );
}

if ( 'seed' === $npmp_rig_phase ) {
	update_option( 'npmp_enabled_features', array_merge( $npmp_rig_features, array( 'members' => true, 'donations' => true, 'calendar' => true ) ) );
	update_option( NPMP_AI_ABILITIES_OPTION, 0 );
	$contacts = array(
		array( 'Ada Rigsby', 'ada@example.test', 'subscribed', 'Gold' ),
		array( 'Ben Rigsby', 'ben@example.test', 'subscribed', '' ),
		array( 'Cy Rigsby', 'cy@example.test', 'unsubscribed', 'Gold' ),
	);
	foreach ( $contacts as $c ) {
		$id = wp_insert_post( array( 'post_type' => 'npmp_contact', 'post_status' => 'publish', 'post_title' => $c[0] ) );
		update_post_meta( $id, 'npmp_email', $c[1] );
		update_post_meta( $id, 'npmp_status', $c[2] );
		update_post_meta( $id, 'npmp_membership_level', $c[3] );
		update_post_meta( $id, 'npmp_phone', '555-0100' );
		update_post_meta( $id, '_npmp_rig_abilities', 1 );
	}
	$gifts = array(
		array( 'ada@example.test', 'Ada Rigsby', '50', 'USD', '2026-11-03 10:00:00' ),
		array( 'ada@example.test', 'Ada Rigsby', '25', 'USD', '2026-12-01 09:00:00' ),
		array( 'ben@example.test', 'Ben Rigsby', '40', 'EUR', '2026-11-20 12:00:00' ),
		array( 'ben@example.test', 'Ben Rigsby', '10', 'USD', '2026-10-31 23:59:00' ),
	);
	foreach ( $gifts as $g ) {
		$id = wp_insert_post(
			array(
				'post_type'   => 'npmp_donation',
				'post_status' => 'publish',
				'post_title'  => $g[1] . ' (' . $g[0] . ')',
				'post_date'   => $g[4],
			)
		);
		update_post_meta( $id, '_npmp_donation_email', $g[0] );
		update_post_meta( $id, '_npmp_donation_amount', $g[2] );
		update_post_meta( $id, '_npmp_donation_currency', $g[3] );
		update_post_meta( $id, '_npmp_donation_frequency', 'one_time' );
		update_post_meta( $id, '_npmp_donation_gateway', 'stripe' );
		update_post_meta( $id, '_npmp_rig_abilities', 1 );
	}
	$soon  = wp_date( 'Y-m-d H:i:s', time() + 7 * DAY_IN_SECONDS );
	$later = wp_date( 'Y-m-d H:i:s', time() + 14 * DAY_IN_SECONDS );
	$past  = wp_date( 'Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS );
	$events = array(
		array( 'Rig Board Meeting', $soon, 'https://meet.example.test/board', '1' ),
		array( 'Rig Open House', $later, 'https://meet.example.test/open', '' ),
		array( 'Rig Past Picnic', $past, '', '' ),
	);
	foreach ( $events as $e ) {
		$id = wp_insert_post( array( 'post_type' => 'npmp_event', 'post_status' => 'publish', 'post_title' => $e[0], 'post_content' => '<p>Bring a friend.</p>' ) );
		update_post_meta( $id, '_npmp_event_start', $e[1] );
		update_post_meta( $id, '_npmp_event_location', 'Rig Hall' );
		update_post_meta( $id, '_npmp_event_url', $e[2] );
		update_post_meta( $id, '_npmp_event_passcode', $e[2] ? '4321' : '' );
		update_post_meta( $id, '_npmp_event_link_email_only', $e[3] );
		update_post_meta( $id, '_npmp_rig_abilities', 1 );
	}
	npmp_rig_user( 'subscriber' );
	npmp_rig_user( NPMP_STAFF_ROLE );
	echo "Seeded 3 contacts, 4 gifts, 3 events, a subscriber, and a Membership Manager.\n";
	exit( 0 );
}

if ( 'off' === $npmp_rig_phase ) {
	echo "Box off\n";
	npmp_rig_check( 'Option reads off', false, npmp_abilities_enabled() );
	$ours = array_filter( array_keys( wp_get_abilities() ), function ( $n ) { return 0 === strpos( $n, 'nonprofit-manager/' ); } );
	npmp_rig_check( 'No ability of ours registered', array(), array_values( $ours ) );
	npmp_rig_check( 'Core abilities still there', true, (bool) wp_get_ability( 'core/get-site-info' ) );
}

if ( 'enable' === $npmp_rig_phase ) {
	update_option( NPMP_AI_ABILITIES_OPTION, 1 );
	echo "Box on.\n";
	exit( 0 );
}

if ( 'on' === $npmp_rig_phase ) {
	if ( ! npmp_abilities_enabled() ) {
		echo "NEEDS: run the enable phase first\n";
		exit( 2 );
	}
	echo "Box on\n";
	$ours = array_values( array_filter( array_keys( wp_get_abilities() ), function ( $n ) { return 0 === strpos( $n, 'nonprofit-manager/' ); } ) );
	sort( $ours );
	npmp_rig_check( 'Six abilities registered', 6, count( $ours ) );
	foreach ( $ours as $name ) {
		$ability = wp_get_ability( $name );
		$meta    = $ability->get_meta();
		npmp_rig_check( "$name readonly annotation", true, $meta['annotations']['readonly'] );
		npmp_rig_check( "$name show_in_rest", true, $meta["show_in_rest"] );
	}

	echo "\nPermission\n";
	wp_set_current_user( 0 );
	$r = wp_get_ability( 'nonprofit-manager/search-contacts' )->execute( array() );
	npmp_rig_check( 'Logged out: refused', true, is_wp_error( $r ) );
	wp_set_current_user( npmp_rig_user( 'subscriber' ) );
	$r = wp_get_ability( 'nonprofit-manager/list-donations' )->execute( array() );
	npmp_rig_check( 'Subscriber: refused', true, is_wp_error( $r ) );
	wp_set_current_user( npmp_rig_user( NPMP_STAFF_ROLE ) );
	$r = wp_get_ability( 'nonprofit-manager/search-contacts' )->execute( array( 'search' => 'Rigsby' ) );
	npmp_rig_check( 'Membership Manager: allowed', false, is_wp_error( $r ) );

	$admin = get_users( array( 'role' => 'administrator', 'number' => 1 ) );
	wp_set_current_user( $admin[0]->ID );

	echo "\nContacts\n";
	$r = wp_get_ability( 'nonprofit-manager/search-contacts' )->execute( array( 'search' => 'Rigsby' ) );
	npmp_rig_check( 'Search finds 3', 3, $r['total'] );
	npmp_rig_check( 'Sorted by name', array( 'Ada Rigsby', 'Ben Rigsby', 'Cy Rigsby' ), wp_list_pluck( $r['contacts'], 'name' ) );
	npmp_rig_check( 'List rows leave the phone out', false, isset( $r['contacts'][0]['phone'] ) );
	$r = wp_get_ability( 'nonprofit-manager/search-contacts' )->execute( array( 'search' => 'Rigsby', 'status' => 'unsubscribed' ) );
	npmp_rig_check( 'Status filter', array( 'Cy Rigsby' ), wp_list_pluck( $r['contacts'], 'name' ) );
	$r = wp_get_ability( 'nonprofit-manager/search-contacts' )->execute( array( 'search' => 'Rigsby', 'level' => 'Gold', 'per_page' => 1, 'page' => 2 ) );
	npmp_rig_check( 'Level filter, page 2 of 1-row pages', array( 2, 1, 'Cy Rigsby' ), array( $r['total'], count( $r['contacts'] ), $r['contacts'][0]['name'] ?? '' ) );
	$r = wp_get_ability( 'nonprofit-manager/search-contacts' )->execute( array( 'per_page' => 500 ) );
	npmp_rig_check( 'per_page 500 refused by the schema', true, is_wp_error( $r ) );
	$r = wp_get_ability( 'nonprofit-manager/search-contacts' )->execute( array( 'status' => 'deleted' ) );
	npmp_rig_check( 'Unknown status refused', true, is_wp_error( $r ) );
	$r = wp_get_ability( 'nonprofit-manager/search-contacts' )->execute( array( 'drop' => 'table' ) );
	npmp_rig_check( 'Unknown input key refused', true, is_wp_error( $r ) );

	$r = wp_get_ability( 'nonprofit-manager/get-contact' )->execute( array( 'email' => 'ada@example.test' ) );
	npmp_rig_check( 'Get contact by email', 'Ada Rigsby', $r['name'] ?? null );
	npmp_rig_check( 'Full record has the phone', '555-0100', $r['phone'] ?? null );
	npmp_rig_check( 'Recent gifts newest first', array( 25.0, 50.0 ), wp_list_pluck( $r['recent_donations'] ?? array(), 'amount' ) );
	$r = wp_get_ability( 'nonprofit-manager/get-contact' )->execute( array( 'id' => 999999 ) );
	npmp_rig_check( 'Missing contact: error', true, is_wp_error( $r ) );

	echo "\nGifts\n";
	$r = wp_get_ability( 'nonprofit-manager/list-donations' )->execute( array( 'after' => '2026-11-01', 'before' => '2026-11-30' ) );
	npmp_rig_check( 'November: 2 gifts', 2, $r['total'] );
	$totals = array_map( 'floatval', $r['total_by_currency'] );
	ksort( $totals );
	npmp_rig_check( 'November totals per currency', array( 'EUR' => 40.0, 'USD' => 50.0 ), $totals );
	npmp_rig_check( 'Newest first', array( 'Ben Rigsby', 'Ada Rigsby' ), wp_list_pluck( $r['donations'], 'donor' ) );
	$r = wp_get_ability( 'nonprofit-manager/list-donations' )->execute( array( 'after' => '2026-10-31', 'before' => '2026-10-31' ) );
	npmp_rig_check( 'Both ends inclusive (23:59 on the last day)', 1, $r['total'] );
	$r = wp_get_ability( 'nonprofit-manager/list-donations' )->execute( array( 'email' => 'ben@example.test', 'per_page' => 1 ) );
	npmp_rig_check( 'Email filter totals the whole range, page holds 1', array( 2, 1 ), array( $r['total'], count( $r['donations'] ) ) );
	$r = wp_get_ability( 'nonprofit-manager/list-donations' )->execute( array( 'after' => '2026-02-30' ) );
	npmp_rig_check( 'Impossible date refused', true, is_wp_error( $r ) );
	$r = wp_get_ability( 'nonprofit-manager/list-donations' )->execute( array( 'after' => '2026-12-31', 'before' => '2026-01-01' ) );
	npmp_rig_check( 'Backward range refused', true, is_wp_error( $r ) );

	echo "\nEvents\n";
	$r = wp_get_ability( 'nonprofit-manager/list-events' )->execute( array( 'search' => 'Rig' ) );
	npmp_rig_check( 'Upcoming, soonest first', array( 'Rig Board Meeting', 'Rig Open House' ), wp_list_pluck( $r['events'], 'title' ) );
	npmp_rig_check( 'Email-only meeting link stays hidden', '', $r['events'][0]['meeting']['url'] );
	npmp_rig_check( 'Email-only passcode stays hidden', '', $r['events'][0]['meeting']['passcode'] );
	npmp_rig_check( 'Public meeting link shows', 'https://meet.example.test/open', $r['events'][1]['meeting']['url'] );
	$r = wp_get_ability( 'nonprofit-manager/list-events' )->execute( array( 'when' => 'past', 'search' => 'Rig' ) );
	npmp_rig_check( 'Past events', array( 'Rig Past Picnic' ), wp_list_pluck( $r['events'], 'title' ) );
	$r = wp_get_ability( 'nonprofit-manager/get-event' )->execute( array( 'id' => (int) $r['events'][0]['id'] ) );
	npmp_rig_check( 'Get event has the description', 'Bring a friend.', $r['description'] ?? null );
	$draft = wp_insert_post( array( 'post_type' => 'npmp_event', 'post_status' => 'draft', 'post_title' => 'Rig Draft' ) );
	$r     = wp_get_ability( 'nonprofit-manager/get-event' )->execute( array( 'id' => $draft ) );
	npmp_rig_check( 'Draft event: error', true, is_wp_error( $r ) );
	wp_delete_post( $draft, true );

	echo "\nOverview\n";
	$r = wp_get_ability( 'nonprofit-manager/get-overview' )->execute();
	npmp_rig_check( 'Organization name', 'Rig Org', $r['organization'] );
	npmp_rig_check( 'Contacts total counts ours', true, $r['contacts']['total'] >= 3 );
	npmp_rig_check( 'Gold level counted', true, ( $r['contacts']['by_level']['Gold'] ?? 0 ) >= 2 );
	npmp_rig_check( 'Gifts counted', true, $r['donations']['gifts'] >= 4 );
	npmp_rig_check( 'Upcoming events listed', true, $r['events']['upcoming'] >= 2 );

	echo "\nBad input\n";
	foreach ( $ours as $name ) {
		$input = array( 'npmp_rig_unknown' => 1 );
		if ( 'nonprofit-manager/get-event' === $name ) {
			$input['id'] = 1;
		}
		npmp_rig_check( "$name refuses an unknown key without a fatal", true, is_wp_error( wp_get_ability( $name )->execute( $input ) ) );
	}
	$r = wp_get_ability( 'nonprofit-manager/list-donations' )->execute( array( 'page' => PHP_INT_MAX ) );
	npmp_rig_check( 'A page past the maximum: error', true, is_wp_error( $r ) );
	$r = wp_get_ability( 'nonprofit-manager/list-donations' )->execute( array( 'page' => NPMP_ABILITIES_MAX_PAGE ) );
	npmp_rig_check( 'The last allowed page: empty, never page 1', array(), is_array( $r ) ? $r['donations'] : 'error' );

	echo "\nRead only\n";
	global $wpdb;
	$before = $wpdb->get_var( "SELECT MD5( GROUP_CONCAT( CONCAT( meta_id, meta_key, meta_value ) ORDER BY meta_id ) ) FROM {$wpdb->postmeta}" ); // phpcs:ignore
	$posts  = $wpdb->get_var( "SELECT MD5( GROUP_CONCAT( CONCAT( ID, post_status, post_modified ) ORDER BY ID ) ) FROM {$wpdb->posts}" ); // phpcs:ignore
	foreach ( $ours as $name ) {
		wp_get_ability( $name )->execute( 'nonprofit-manager/get-event' === $name ? array( 'id' => 1 ) : array() );
	}
	npmp_rig_check( 'Post meta unchanged after every ability', $before, $wpdb->get_var( "SELECT MD5( GROUP_CONCAT( CONCAT( meta_id, meta_key, meta_value ) ORDER BY meta_id ) ) FROM {$wpdb->postmeta}" ) ); // phpcs:ignore
	npmp_rig_check( 'Posts unchanged after every ability', $posts, $wpdb->get_var( "SELECT MD5( GROUP_CONCAT( CONCAT( ID, post_status, post_modified ) ORDER BY ID ) ) FROM {$wpdb->posts}" ) ); // phpcs:ignore
}

if ( 'http' === $npmp_rig_phase ) {
	$url = getenv( 'NPMP_RIG_URL' );
	if ( ! $url || ! class_exists( 'WP\MCP\Core\McpAdapter' ) ) {
		echo "NEEDS: NPMP_RIG_URL set to the served site and the MCP Adapter plugin active\n";
		exit( 2 );
	}
	if ( ! npmp_abilities_enabled() ) {
		echo "NEEDS: run the enable phase first\n";
		exit( 2 );
	}
	$admin = get_users( array( 'role' => 'administrator', 'number' => 1 ) );
	list( $pass, $item ) = WP_Application_Passwords::create_new_application_password( $admin[0]->ID, array( 'name' => 'npmp-rig-' . wp_generate_password( 6, false ) ) );
	$sub_id               = npmp_rig_user( 'subscriber' );
	list( $sub_pass, $sub_item ) = WP_Application_Passwords::create_new_application_password( $sub_id, array( 'name' => 'npmp-rig-sub' ) );
	$endpoint = rtrim( $url, '/' ) . '/?rest_route=/mcp/mcp-adapter-default-server';
	$session  = '';
	$rpc      = function ( $method, $params, $login, $password ) use ( $endpoint, &$session ) {
		static $id = 0;
		$headers = array(
			'Content-Type'  => 'application/json',
			'Accept'        => 'application/json, text/event-stream',
			'Authorization' => 'Basic ' . base64_encode( $login . ':' . $password ),
		);
		if ( $session ) {
			$headers['Mcp-Session-Id'] = $session;
		}
		$res = wp_remote_post( $endpoint, array( 'timeout' => 30, 'headers' => $headers, 'body' => wp_json_encode( array( 'jsonrpc' => '2.0', 'id' => ++$id, 'method' => $method, 'params' => (object) $params ) ) ) );
		if ( is_wp_error( $res ) ) {
			return array( 'error' => $res->get_error_message() );
		}
		$sid = wp_remote_retrieve_header( $res, 'mcp-session-id' );
		if ( $sid ) {
			$session = $sid;
		}
		return array( 'code' => wp_remote_retrieve_response_code( $res ), 'body' => json_decode( wp_remote_retrieve_body( $res ), true ), 'raw' => wp_remote_retrieve_body( $res ) );
	};

	echo "MCP over HTTP\n";
	$init = $rpc( 'initialize', array( 'protocolVersion' => '2025-11-25', 'capabilities' => (object) array(), 'clientInfo' => array( 'name' => 'npmp-rig', 'version' => '1' ) ), $admin[0]->user_login, $pass );
	npmp_rig_check( 'initialize answers 200', 200, $init['code'] ?? null );
	$rpc( 'notifications/initialized', array(), $admin[0]->user_login, $pass );
	$list  = $rpc( 'tools/list', array(), $admin[0]->user_login, $pass );
	$tools = wp_list_pluck( $list['body']['result']['tools'] ?? array(), 'name' );
	echo '  tools: ' . implode( ', ', $tools ) . "\n";
	$discover = '';
	$execute  = '';
	foreach ( $tools as $t ) {
		if ( false !== strpos( $t, 'discover' ) ) {
			$discover = $t;
		}
		if ( false !== strpos( $t, 'execute' ) ) {
			$execute = $t;
		}
	}
	npmp_rig_check( 'Default server offers discover and execute', true, '' !== $discover && '' !== $execute );
	$d = $rpc( 'tools/call', array( 'name' => $discover, 'arguments' => (object) array() ), $admin[0]->user_login, $pass );
	$text = str_replace( '\\/', '/', (string) ( $d['body']['result']['content'][0]['text'] ?? $d['raw'] ?? '' ) );
	if ( false === strpos( $text, 'nonprofit-manager/' ) ) {
		echo '  discover answer: ' . substr( $text, 0, 800 ) . "\n";
	}
	foreach ( array( 'get-overview', 'search-contacts', 'get-contact', 'list-donations', 'list-events', 'get-event' ) as $short ) {
		npmp_rig_check( "Discover lists nonprofit-manager/$short", true, false !== strpos( $text, 'nonprofit-manager/' . $short ) );
	}
	$x    = $rpc( 'tools/call', array( 'name' => $execute, 'arguments' => array( 'ability_name' => 'nonprofit-manager/list-donations', 'parameters' => array( 'after' => '2026-11-01', 'before' => '2026-11-30' ) ) ), $admin[0]->user_login, $pass );
	$body = (string) ( $x['body']['result']['content'][0]['text'] ?? $x['raw'] ?? '' );
	npmp_rig_check( 'Execute list-donations returns the November gifts', true, false !== strpos( $body, 'Ben Rigsby' ) && false !== strpos( $body, '"total":2' ) );
	if ( false === strpos( $body, 'Ben Rigsby' ) ) {
		echo '  execute answer: ' . substr( $body, 0, 600 ) . "\n";
	}

	$session = '';
	$rpc( 'initialize', array( 'protocolVersion' => '2025-11-25', 'capabilities' => (object) array(), 'clientInfo' => array( 'name' => 'npmp-rig', 'version' => '1' ) ), 'rig_subscriber', $sub_pass );
	$x    = $rpc( 'tools/call', array( 'name' => $execute, 'arguments' => array( 'ability_name' => 'nonprofit-manager/list-donations', 'parameters' => (object) array() ) ), 'rig_subscriber', $sub_pass );
	$body = (string) ( $x['raw'] ?? '' );
	npmp_rig_check( 'A subscriber gets no gifts over MCP', false, false !== strpos( $body, 'Ben Rigsby' ) );

	WP_Application_Passwords::delete_application_password( $admin[0]->ID, $item['uuid'] );
	WP_Application_Passwords::delete_application_password( $sub_id, $sub_item['uuid'] );
}

if ( 'members-off' === $npmp_rig_phase ) {
	update_option( 'npmp_enabled_features', array_merge( $npmp_rig_features, array( 'members' => false ) ) );
	echo "Members off.\n";
	exit( 0 );
}

if ( 'nocontacts' === $npmp_rig_phase ) {
	echo "\nContacts off, Donations on\n";
	npmp_rig_check( 'Contact abilities gone', false, (bool) wp_get_ability( 'nonprofit-manager/search-contacts' ) );
	wp_set_current_user( npmp_rig_user( 'administrator' ) );
	$r = wp_get_ability( 'nonprofit-manager/get-overview' )->execute();
	npmp_rig_check( 'Overview has no contacts', null, $r['contacts'] );
	npmp_rig_check( 'Overview still counts gifts', true, ( $r['donations']['gifts'] ?? 0 ) >= 4 );
	npmp_rig_check( 'Overview totals match list-donations', wp_get_ability( 'nonprofit-manager/list-donations' )->execute( array( 'per_page' => 1 ) )['total_by_currency'], $r['donations']['total_by_currency'] ?? null );
}

if ( 'members-on' === $npmp_rig_phase ) {
	update_option( 'npmp_enabled_features', array_merge( $npmp_rig_features, array( 'members' => true ) ) );
	echo "Members on.\n";
	exit( 0 );
}

if ( 'clean' === $npmp_rig_phase ) {
	foreach ( array( 'npmp_contact', 'npmp_donation', 'npmp_event' ) as $type ) {
		foreach ( npmp_rig_posts( $type ) as $id ) {
			wp_delete_post( $id, true );
		}
	}
	update_option( NPMP_AI_ABILITIES_OPTION, 0 );
	echo "Cleaned.\n";
	exit( 0 );
}

printf( "\n%d passed, %d failed\n", $GLOBALS['npmp_rig_pass'], $GLOBALS['npmp_rig_fail'] );
exit( $GLOBALS['npmp_rig_fail'] ? 1 : 0 );
