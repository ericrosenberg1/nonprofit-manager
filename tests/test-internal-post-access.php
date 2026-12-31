<?php
/**
 * Contacts, gifts, and newsletter tracking rows take the staff capability, not
 * the post capabilities an Editor or Author holds. The rig
 * tests/rig/internal-post-access.php asks core's XML-RPC server with real users.
 */

require __DIR__ . '/bootstrap.php';

$GLOBALS['t_types'] = array();
function register_post_type( $type, $args = array() ) {
	$GLOBALS['t_types'][ $type ] = $args;
}
function post_type_exists() {
	return false;
}
function add_action() {}
function add_filter() {}
function npmp_label( $key ) {
	return $key;
}

$root = dirname( __DIR__ );
require $root . '/includes/npmp-staff-access.php';
require $root . '/includes/npmp-content-types.php';
require $root . '/includes/npmp-members-settings.php';

npmp_register_internal_post_types();
npmp_register_contact_post_type();

$primitives = array( 'edit_posts', 'edit_others_posts', 'edit_private_posts', 'edit_published_posts', 'create_posts', 'publish_posts', 'read_private_posts', 'delete_posts', 'delete_others_posts', 'delete_private_posts', 'delete_published_posts' );
foreach ( array( 'npmp_contact', 'npmp_donation', 'npmp_nl_queue', 'npmp_nl_event' ) as $type ) {
	$caps = $GLOBALS['t_types'][ $type ]['capabilities'] ?? array();
	foreach ( $primitives as $cap ) {
		check( "$type $cap", NPMP_STAFF_CAP, $caps[ $cap ] ?? 'the post capability' );
	}
	check( "$type leaves the meta capabilities to core", array(), array_values( array_intersect( array( 'edit_post', 'read_post', 'delete_post', 'read' ), array_keys( $caps ) ) ) );
	check( "$type maps meta capabilities", true, ! empty( $GLOBALS['t_types'][ $type ]['map_meta_cap'] ) );
}

$admin = npmp_filter_staff_caps( array( 'manage_options' => true ) );
check( 'manage_options still implies the staff capability', true, ! empty( $admin[ NPMP_STAFF_CAP ] ) );
$editor = npmp_filter_staff_caps( array( 'edit_posts' => true, 'edit_others_posts' => true ) );
check( 'an Editor gets no staff capability', true, empty( $editor[ NPMP_STAFF_CAP ] ) );

printf( "\n%d passed, %d failed\n", $pass, $fail );
exit( $fail ? 1 : 0 );
