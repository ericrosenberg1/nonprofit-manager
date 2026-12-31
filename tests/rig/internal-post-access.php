<?php
/**
 * Which roles reach contacts, gifts, and newsletter tracking rows through core's
 * XML-RPC server and post capabilities. Only administrators and the Membership
 * Manager may. Run on a throwaway site: wp eval-file tests/rig/internal-post-access.php
 */

$failed = 0;
require_once ABSPATH . WPINC . '/class-IXR.php';
require_once ABSPATH . WPINC . '/class-wp-xmlrpc-server.php';
add_filter( 'pre_option_enable_xmlrpc', '__return_true' );
$server = new wp_xmlrpc_server();
$types  = array( 'npmp_contact', 'npmp_donation', 'npmp_nl_queue', 'npmp_nl_event' );
$roles  = array( 'administrator', 'editor', 'author', 'contributor', 'subscriber', 'npmp_membership_manager' );
foreach ( $roles as $role ) {
	$login = 'u_' . $role;
	$u = get_user_by( 'login', $login );
	$pass = wp_generate_password( 20, false );
	if ( ! $u ) { $id = wp_insert_user( array( 'user_login' => $login, 'user_pass' => $pass, 'role' => $role, 'user_email' => "$login@example.com" ) ); } else { $id = $u->ID; wp_set_password( $pass, $id ); }
	foreach ( $types as $t ) {
		$found = get_posts( array( 'post_type' => $t, 'post_status' => 'any', 'numberposts' => 1 ) );
		$pid = $found ? $found[0]->ID : wp_insert_post( array( 'post_type' => $t, 'post_title' => "secret $t", 'post_status' => 'publish', 'post_author' => 1 ) );
		$server->error = null;
		$one  = $server->wp_getPost( array( 1, $login, $pass, $pid ) );
		$many = $server->wp_getPosts( array( 1, $login, $pass, array( 'post_type' => $t ) ) );
		$new  = $server->wp_newPost( array( 1, $login, $pass, array( 'post_type' => $t, 'post_title' => 'made', 'post_status' => 'publish' ) ) );
		if ( is_string( $new ) ) { wp_delete_post( (int) $new, true ); }
		wp_set_current_user( $id );
		$got  = array( is_array( $one ), is_array( $many ) && count( $many ) > 0, is_string( $new ), current_user_can( 'edit_post', $pid ) );
		$want = in_array( $role, array( 'administrator', 'npmp_membership_manager' ), true );
		$ok   = array_fill( 0, 4, $want ) === $got;
		$failed += $ok ? 0 : 1;
		printf( "%s %-24s %-14s get=%d list=%d new=%d edit=%d\n", $ok ? 'PASS' : 'FAIL', $role, $t, ...array_map( 'intval', $got ) );
		wp_set_current_user( 0 );
	}
}
printf( "%d failed\n", $failed );
if ( $failed ) {
	exit( 1 );
}
