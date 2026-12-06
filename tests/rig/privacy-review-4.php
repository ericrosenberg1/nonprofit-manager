<?php
/**
 * Real-WordPress check of review 4's F1 and F2 (includes/npmp-privacy.php,
 * includes/class-npmp-privacy-store.php) on MySQL.
 *
 * F1: an address stored with a space at either end, written straight to the
 * database, and an accented address in a latin1 legacy table, both found by
 * the eraser's match, and jose@ still never found for josé@.
 * F2: the General Settings card's held-plan lookup with 1,000 open erase
 * requests and 20,000 contacts: the same rows as one contacts() call per
 * address, in a few queries instead of one per request.
 *
 * Runs on the release before the fix too, so you can compare:
 *   wp eval-file tests/rig/privacy-review-4.php
 * Never against a live site: it seeds and deletes contacts, requests, and plans.
 */

global $wpdb;

$GLOBALS['r4_pass'] = 0;
$GLOBALS['r4_fail'] = 0;

/**
 * Record one check.
 *
 * @param string $label    What we checked.
 * @param mixed  $expected Expected value.
 * @param mixed  $actual   Actual value.
 * @return void
 */
function r4_check( $label, $expected, $actual ) {
	if ( $expected === $actual ) {
		++$GLOBALS['r4_pass'];
		printf( "  PASS  %s\n", $label );
	} else {
		++$GLOBALS['r4_fail'];
		printf( "  FAIL  %s: expected %s, got %s\n", $label, var_export( $expected, true ), var_export( $actual, true ) );
	}
}

if ( ! function_exists( 'npmp_privacy_store' ) || ! function_exists( 'npmp_privacy_held_plans' ) ) {
	echo "  FAIL  free plugin's privacy tools not loaded\n";
	exit( 1 );
}

$r4_store  = npmp_privacy_store();
// The held-plans card shows to an admin only.
$r4_admins = get_users( array( 'role' => 'administrator', 'number' => 1 ) );
if ( $r4_admins ) {
	wp_set_current_user( $r4_admins[0]->ID );
}
$r4_domain = '@r4-rig.example';

/**
 * A contact post, with its address written straight to postmeta so no
 * sanitize_email() runs.
 *
 * @param string $email Stored address, spaces and all.
 * @return int
 */
function r4_raw_contact( $email ) {
	global $wpdb;
	$id = (int) wp_insert_post( array( 'post_type' => 'npmp_contact', 'post_status' => 'publish', 'post_title' => 'Rig R4' ) );
	$wpdb->insert( $wpdb->postmeta, array( 'post_id' => $id, 'meta_key' => 'npmp_email', 'meta_value' => $email ) );
	$wpdb->insert( $wpdb->postmeta, array( 'post_id' => $id, 'meta_key' => 'npmp_status', 'meta_value' => 'subscribed' ) );
	return $id;
}

// ---------------------------------------------------------------------------
echo "F1: a latin1 legacy table\n";
// ---------------------------------------------------------------------------
$r4_legacy = $wpdb->prefix . 'npmp_contacts';
$r4_aside  = $wpdb->prefix . 'npmp_contacts_r4aside';
$r4_had    = $r4_legacy === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $r4_legacy ) );
if ( $r4_had ) {
	$wpdb->query( "RENAME TABLE {$r4_legacy} TO {$r4_aside}" );
}
$wpdb->query( "CREATE TABLE {$r4_legacy} ( id bigint(20) NOT NULL AUTO_INCREMENT, email varchar(191) NOT NULL, name varchar(191) DEFAULT '', status varchar(20) DEFAULT '', created_at datetime DEFAULT NULL, updated_at datetime DEFAULT NULL, PRIMARY KEY (id) ) DEFAULT CHARSET=latin1" );
// A new store forgets which tables it already looked for. This runs first,
// since wpdb keeps each table's charset for the rest of the request.
$r4_fresh = new NPMP_Privacy_Store();
foreach ( array( 'josé', 'JOSÉ', 'jose', 'bob' ) as $r4_local ) {
	$wpdb->insert( $r4_legacy, array( 'email' => $r4_local . $r4_domain, 'name' => 'Rig ' . $r4_local ) );
}
r4_check( 'the column really is latin1', 'latin1', $wpdb->get_col_charset( $r4_legacy, 'email' ) );
r4_check( 'the latin1 bytes hold é as one byte', 'E9', (string) $wpdb->get_var( "SELECT HEX( SUBSTRING( email, 4, 1 ) ) FROM {$r4_legacy} WHERE name = 'Rig josé'" ) );
$r4_rows = $r4_fresh->legacy_rows( 'josé' . $r4_domain );
r4_check( 'josé@ finds josé@ and JOSÉ@', array( 'Rig josé', 'Rig JOSÉ' ), wp_list_pluck( (array) ( $r4_rows['npmp_contacts'] ?? array() ), 'name' ) );
$r4_rows = $r4_fresh->legacy_rows( 'jose' . $r4_domain );
r4_check( 'jose@ finds only jose@', array( 'Rig jose' ), wp_list_pluck( (array) ( $r4_rows['npmp_contacts'] ?? array() ), 'name' ) );
$r4_rows = $r4_fresh->legacy_rows( 'BOB' . $r4_domain );
r4_check( 'plain ASCII in any case still matches', array( 'Rig bob' ), wp_list_pluck( (array) ( $r4_rows['npmp_contacts'] ?? array() ), 'name' ) );
$r4_gone = $r4_fresh->erase_legacy( 'josé' . $r4_domain );
r4_check( 'the erase removes both josé rows', 2, (int) ( $r4_gone['removed'] ?? 0 ) );
r4_check( 'and leaves jose and bob', 2, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$r4_legacy}" ) );
$wpdb->query( "DROP TABLE {$r4_legacy}" );
if ( $r4_had ) {
	$wpdb->query( "RENAME TABLE {$r4_aside} TO {$r4_legacy}" );
}

// ---------------------------------------------------------------------------
echo "\nF1: a stored space\n";
// ---------------------------------------------------------------------------
$r4_trail = r4_raw_contact( 'trail' . $r4_domain . ' ' );
$r4_lead  = r4_raw_contact( ' lead' . $r4_domain );
r4_check( 'trailing space: the contact is found', array( $r4_trail ), wp_list_pluck( $r4_store->contacts( 'trail' . $r4_domain ), 'id' ) );
r4_check( 'leading space: the contact is found', array( $r4_lead ), wp_list_pluck( $r4_store->contacts( 'lead' . $r4_domain ), 'id' ) );
if ( method_exists( $r4_store, 'contact_ids_by_email' ) ) {
	r4_check( 'the batched lookup finds both', array( 'trail' . $r4_domain => array( $r4_trail ), 'lead' . $r4_domain => array( $r4_lead ) ), $r4_store->contact_ids_by_email( array( 'trail' . $r4_domain, ' lead' . $r4_domain ) ) );
}
if ( $r4_store->has_table( 'npmp_newsletter_queue' ) ) {
	$wpdb->insert( $wpdb->prefix . 'npmp_newsletter_queue', array( 'newsletter_id' => 999999, 'user_id' => 0, 'email' => 'trail' . $r4_domain . ' ', 'status' => 'sent', 'queued_at' => current_time( 'mysql' ) ) );
	r4_check( 'a queue row with a trailing space is counted', 1, $r4_store->count_sent( 'trail' . $r4_domain ) );
}
$r4_erase = npmp_privacy_erase( 'trail' . $r4_domain, 1 );
clean_post_cache( $r4_trail );
r4_check( 'the erase deletes the contact', null, get_post( $r4_trail ) );
r4_check( 'and its queue row', 0, (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}npmp_newsletter_queue WHERE email = %s", 'trail' . $r4_domain . ' ' ) ) );
npmp_privacy_erase( 'lead' . $r4_domain, 1 );
clean_post_cache( $r4_lead );
r4_check( 'the leading-space contact goes too', null, get_post( $r4_lead ) );

// ---------------------------------------------------------------------------
echo "\nF2: the card's lookup with 1,000 open requests and 20,000 contacts\n";
// ---------------------------------------------------------------------------
$r4_plans_table = $wpdb->prefix . 'npmp_recurring_donations';
$r4_has_plans   = $r4_plans_table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $r4_plans_table ) );
$r4_first       = (int) $wpdb->get_var( "SELECT COALESCE( MAX( ID ), 0 ) + 1 FROM {$wpdb->posts}" );
$r4_now         = current_time( 'mysql' );
$r4_gmt         = current_time( 'mysql', true );
// Seed straight through SQL, 1,000 rows a statement.
for ( $r4_chunk = 0; $r4_chunk < 20; $r4_chunk++ ) {
	$r4_posts = array();
	$r4_meta  = array();
	for ( $i = 0; $i < 1000; $i++ ) {
		$n          = $r4_chunk * 1000 + $i;
		$id         = $r4_first + $n;
		$r4_posts[] = $wpdb->prepare( "(%d, 1, %s, %s, '', %s, '', 'publish', 'closed', 'closed', '', %s, '', '', %s, %s, '', 0, '', 0, 'npmp_contact', '', 0)", $id, $r4_now, $r4_gmt, 'R4 ' . $n, 'r4-' . $n, $r4_now, $r4_gmt );
		// Every 7th contact stores its address in capitals, every 11th with a trailing space.
		$addr      = 'p' . $n . $r4_domain;
		$addr      = 0 === $n % 7 ? strtoupper( $addr ) : $addr;
		$addr      = 0 === $n % 11 ? $addr . ' ' : $addr;
		$r4_meta[] = $wpdb->prepare( "(%d, 'npmp_email', %s)", $id, $addr );
	}
	$wpdb->query( "INSERT INTO {$wpdb->posts} (ID, post_author, post_date, post_date_gmt, post_content, post_title, post_excerpt, post_status, comment_status, ping_status, post_password, post_name, to_ping, pinged, post_modified, post_modified_gmt, post_content_filtered, post_parent, guid, menu_order, post_type, post_mime_type, comment_count) VALUES " . implode( ',', $r4_posts ) );
	$wpdb->query( "INSERT INTO {$wpdb->postmeta} (post_id, meta_key, meta_value) VALUES " . implode( ',', $r4_meta ) );
}
r4_check( '20,000 contacts seeded', 20000, (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'npmp_contact' AND ID >= %d", $r4_first ) ) );
// 1,000 open requests for every 20th contact.
$r4_requests = array();
for ( $i = 0; $i < 1000; $i++ ) {
	$r4_requests[] = (int) wp_insert_post( array( 'post_type' => 'user_request', 'post_name' => 'remove_personal_data', 'post_status' => 0 === $i % 2 ? 'request-pending' : 'request-confirmed', 'post_title' => 'p' . ( $i * 20 ) . $r4_domain ) );
}
r4_check( '1,000 open requests seeded', 1000, count( array_filter( $r4_requests ) ) );
$r4_plan_ids = array();
if ( $r4_has_plans ) {
	// A plan on every 50th requested contact, in a status that holds or one that doesn't.
	foreach ( array( 'active', 'lapsed', 'cancelled', 'paused', 'failed' ) as $k => $r4_status ) {
		for ( $i = $k; $i < 1000; $i += 50 ) {
			$wpdb->insert( $r4_plans_table, array( 'member_id' => $r4_first + $i * 20, 'external_id' => 'sub_r4_' . $i . '_' . $r4_status, 'amount' => 5, 'frequency' => 'monthly', 'status' => $r4_status, 'payment_method' => 'pm_r4', 'source' => 'donation', 'currency' => 'USD' ) );
			$r4_plan_ids[] = (int) $wpdb->insert_id;
		}
	}
}

// The answer one contacts() call per address gives, as before the fix.
$r4_reference = static function () use ( $r4_store ) {
	$out = array();
	foreach ( $r4_store->open_erase_emails() as $email ) {
		$ids = array_map( 'intval', wp_list_pluck( $r4_store->contacts( $email ), 'id' ) );
		foreach ( $r4_store->plans( $ids ) as $plan ) {
			if ( npmp_privacy_plan_can_charge( $plan ) ) {
				$out[] = array( 'email' => $email, 'plan' => $plan );
			}
		}
	}
	return $out;
};
$t        = microtime( true );
$r4_want  = $r4_reference();
$r4_old_s = microtime( true ) - $t;
$q        = $wpdb->num_queries;
$t        = microtime( true );
$r4_got   = npmp_privacy_held_plans();
$r4_new_s = microtime( true ) - $t;
$r4_q     = $wpdb->num_queries - $q;
printf( "  note  one lookup per address: %.2f s, npmp_privacy_held_plans(): %.2f s in %d queries\n", $r4_old_s, $r4_new_s, $r4_q );
r4_check( 'same rows as one lookup per address', $r4_want, $r4_got );
r4_check( 'held plans found (active, lapsed, paused, failed on 20 people each)', $r4_has_plans ? 80 : 0, count( $r4_got ) );
r4_check( 'under 30 queries for 1,000 requests', true, $r4_q < 30 );
r4_check( 'under 2 seconds', true, $r4_new_s < 2.0 );
ob_start();
npmp_privacy_settings_card();
$r4_card = (string) ob_get_clean();
r4_check( 'the card lists a held plan from the batch', $r4_has_plans, false !== strpos( $r4_card, 'p0' . $r4_domain ) );

// ---------------------------------------------------------------------------
// Clean up.
// ---------------------------------------------------------------------------
foreach ( array_merge( $r4_requests, array( $r4_trail, $r4_lead ) ) as $r4_id ) {
	if ( get_post( $r4_id ) ) {
		wp_delete_post( $r4_id, true );
	}
}
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}npmp_newsletter_queue WHERE newsletter_id = 999999 AND email LIKE %s", '%' . $wpdb->esc_like( $r4_domain ) . '%' ) );
if ( $r4_plan_ids ) {
	$wpdb->query( "DELETE FROM {$r4_plans_table} WHERE id IN (" . implode( ',', array_map( 'intval', $r4_plan_ids ) ) . ')' );
}
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE post_id >= %d AND post_id < %d", $r4_first, $r4_first + 20000 ) );
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->posts} WHERE ID >= %d AND ID < %d AND post_type = 'npmp_contact'", $r4_first, $r4_first + 20000 ) );
r4_check( 'seeded contacts removed', 0, (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = 'npmp_email' AND meta_value LIKE %s", '%' . $wpdb->esc_like( $r4_domain ) . '%' ) ) );

printf( "\n%d passed, %d failed\n", $GLOBALS['r4_pass'], $GLOBALS['r4_fail'] );
