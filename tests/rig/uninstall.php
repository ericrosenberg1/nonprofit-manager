<?php
// Usage: NPMP_RIG_WP=/path/to/wp NPMP_RIG_PHASE=<phase> php tests/rig/uninstall.php
//
// End-to-end check of "Delete all data on uninstall" (handoff 162(a)) on a
// real WordPress with MySQL. Each phase runs in its own PHP process, since
// WordPress runs uninstall.php in a request where the plugin is inactive.
// Run the phases in this order, once with the box off and once with it on:
//
//   seed       activate free and Pro, write a contact, an event term, a group,
//              options, a transient, user meta, cron events, plus a post, an
//              option, and a cron event that aren't ours. NPMP_RIG_BOX=1 ticks
//              the box. Then deactivate both.
//   pro        run WordPress's uninstall_plugin() for Pro, then check
//   free       run uninstall_plugin() for free, then check
//
// NPMP_RIG_BOX=0: every check expects our data still there.
// NPMP_RIG_BOX=1: after pro, Pro's tables, options, groups, and cron are gone
// and free's are kept; after free, all of ours is gone. What isn't ours stays
// in every case.
//
// Not run by the pre-push gate (it needs a WordPress).

$wp_root = getenv( 'NPMP_RIG_WP' ) ?: '/tmp/npmp-rig/wp';
$phase   = getenv( 'NPMP_RIG_PHASE' ) ?: 'seed';
$box     = '1' === getenv( 'NPMP_RIG_BOX' );
define( 'WP_ADMIN', true );
$_SERVER['HTTP_HOST']   = 'npm-rig.test';
$_SERVER['REQUEST_URI'] = '/wp-admin/plugins.php';
require $wp_root . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';

$GLOBALS['rig_pass'] = 0;
$GLOBALS['rig_fail'] = 0;
function rig_check( $label, $expected, $actual ) {
	$ok = $expected === $actual;
	$GLOBALS[ $ok ? 'rig_pass' : 'rig_fail' ]++;
	printf( "  %s  %-70s %s\n", $ok ? 'PASS' : 'FAIL', $label, $ok ? '' : 'expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) );
}
function rig_table( $name ) {
	global $wpdb;
	return $wpdb->prefix . $name === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . $name ) ) );
}
function rig_count( $sql ) {
	global $wpdb;
	return (int) $wpdb->get_var( $sql );
}
function rig_option( $name ) {
	global $wpdb;
	return 1 === rig_count( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name = %s", $name ) );
}
function rig_cron_has( $hook ) {
	global $wpdb;
	$cron = maybe_unserialize( $wpdb->get_var( "SELECT option_value FROM {$wpdb->options} WHERE option_name = 'cron'" ) );
	foreach ( (array) $cron as $hooks ) {
		if ( is_array( $hooks ) && isset( $hooks[ $hook ] ) ) {
			return true;
		}
	}
	return false;
}

$free = 'nonprofit-manager/nonprofit-manager.php';
$pro  = 'nonprofit-manager-pro/nonprofit-manager-pro.php';
wp_set_current_user( 1 );

if ( 'seed' === $phase ) {
	foreach ( array( $free, $pro ) as $p ) {
		$r = activate_plugin( $p );
		rig_check( "activate $p", false, is_wp_error( $r ) );
	}
	echo "Seeded with the box " . ( $box ? 'ticked' : 'unticked (default)' ) . "\n";
	exit( $GLOBALS['rig_fail'] ? 1 : 0 );
}

if ( 'seed2' === $phase ) {
	// A second process, so both plugins' init hooks have registered the
	// post types and taxonomies.
	global $wpdb;
	$contact = wp_insert_post( array( 'post_type' => 'npmp_contact', 'post_status' => 'publish', 'post_title' => 'Rig Contact', 'meta_input' => array( 'npmp_email' => 'rig@example.test' ) ) );
	wp_update_post( array( 'ID' => $contact, 'post_title' => 'Rig Contact 2' ) ); // A revision, if the type keeps them.
	// Taxonomies a feature switch may leave unregistered on a new site.
	foreach ( array( 'npmp_event_category' => 'npmp_event', 'npmp_group' => 'npmp_contact' ) as $tax => $type ) {
		if ( ! taxonomy_exists( $tax ) ) {
			register_taxonomy( $tax, $type );
		}
	}
	$event   = wp_insert_post( array( 'post_type' => 'npmp_event', 'post_status' => 'publish', 'post_title' => 'Rig Event' ) );
	$term    = wp_insert_term( 'Rig Category', 'npmp_event_category' );
	wp_set_object_terms( $event, array( (int) $term['term_id'] ), 'npmp_event_category' );
	$group   = wp_insert_term( 'Rig Group', 'npmp_group' );
	rig_check( 'event term made', false, is_wp_error( $term ) );
	rig_check( 'group term made', false, is_wp_error( $group ) );
	$keep    = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Rig keep post', 'meta_input' => array( 'rig_keep' => 1 ) ) );
	update_option( 'rig_keep_option', 'yes' );
	update_option( 'npmp_pro_rig_option', 'pro' );
	update_option( 'npmp_automations', array( 'x' => array( 'id' => 'x', 'status' => 'active' ) ) );
	set_transient( 'npmp_rig_transient', 'yes', 3600 );
	update_user_meta( 1, 'npmp_review_nudge_dismissed', 1 );
	update_user_meta( 1, 'rig_keep_meta', 1 );
	wp_schedule_single_event( time() + 3600, 'npmp_rig_hook' );
	wp_schedule_single_event( time() + 3600, 'npmp_send_automation_email', array( 'x', 'a@example.test', 'A', 0 ) );
	wp_schedule_single_event( time() + 3600, 'rig_other_plugin_hook' );
	update_option( 'npmp_delete_data_on_uninstall', $box ? 1 : 0, false );
	$tables = array_map( 'strval', (array) $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'npmp_' ) . '%' ) ) );
	update_option( 'rig_ids', array( 'contact' => $contact, 'event' => $event, 'keep' => $keep, 'tables' => $tables ) );
	echo '  tables after activation: ' . implode( ', ', $tables ) . "\n";
	rig_check( 'contact table exists after activation', true, rig_table( 'npmp_contacts' ) );
	rig_check( 'Pro automation log table exists after activation', true, rig_table( 'npmp_automation_log' ) );
	rig_check( 'role exists', true, (bool) get_role( 'npmp_membership_manager' ) );
	deactivate_plugins( array( $pro, $free ) );
	rig_check( 'both deactivated', false, is_plugin_active( $free ) || is_plugin_active( $pro ) );
	printf( "\n%d passed, %d failed\n", $GLOBALS['rig_pass'], $GLOBALS['rig_fail'] );
	exit( $GLOBALS['rig_fail'] ? 1 : 0 );
}

// pro or free: uninstall, then check.
global $wpdb;
$target = 'pro' === $phase ? $pro : $free;
rig_check( "$target is inactive before uninstall", false, is_plugin_active( $target ) );
uninstall_plugin( $target );
wp_cache_flush();
$ids = get_option( 'rig_ids', array() );

$pro_gone  = $box;                       // After either phase, with the box on.
$free_gone = $box && 'free' === $phase;  // Only after free's own uninstall.
echo "After uninstalling $phase, box " . ( $box ? 'on' : 'off' ) . "\n";

$made = array_map( function ( $t ) use ( $wpdb ) { return substr( $t, strlen( $wpdb->prefix ) ); }, (array) ( $ids['tables'] ?? array() ) );
foreach ( array_intersect( array( 'npmp_automation_log', 'npmp_custom_fields', 'npmp_recurring_donations', 'npmp_stripe_events', 'npmp_mailer_queue' ), $made ) as $t ) {
	rig_check( "Pro table $t " . ( $pro_gone ? 'gone' : 'kept' ), ! $pro_gone, rig_table( $t ) );
}
foreach ( array_diff( $made, array( 'npmp_automation_log', 'npmp_custom_fields', 'npmp_recurring_donations', 'npmp_stripe_events', 'npmp_mailer_queue' ) ) as $t ) {
	rig_check( "free table $t " . ( $free_gone ? 'gone' : 'kept' ), ! $free_gone, rig_table( $t ) );
}
rig_check( 'npmp_pro_rig_option ' . ( $pro_gone ? 'gone' : 'kept' ), ! $pro_gone, rig_option( 'npmp_pro_rig_option' ) );
rig_check( 'npmp_automations ' . ( $pro_gone ? 'gone' : 'kept' ), ! $pro_gone, rig_option( 'npmp_automations' ) );
rig_check( 'group term ' . ( $pro_gone ? 'gone' : 'kept' ), $pro_gone ? 0 : 1, rig_count( "SELECT COUNT(*) FROM {$wpdb->term_taxonomy} WHERE taxonomy = 'npmp_group'" ) );
rig_check( 'automation cron ' . ( $pro_gone ? 'gone' : 'kept' ), ! $pro_gone, rig_cron_has( 'npmp_send_automation_email' ) );

rig_check( 'the box ' . ( $free_gone ? 'gone' : 'kept' ), ! $free_gone, rig_option( 'npmp_delete_data_on_uninstall' ) );
rig_check( 'free option npmp_roles_version ' . ( $free_gone ? 'gone' : 'kept' ), ! $free_gone, rig_option( 'npmp_roles_version' ) );
rig_check( 'transient ' . ( $free_gone ? 'gone' : 'kept' ), ! $free_gone, rig_option( '_transient_npmp_rig_transient' ) );
rig_check( 'contact post ' . ( $free_gone ? 'gone' : 'kept' ), $free_gone ? 0 : 1, rig_count( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE ID = %d", $ids['contact'] ?? 0 ) ) );
rig_check( 'contact meta ' . ( $free_gone ? 'gone' : 'kept' ), $free_gone ? 0 : 1, rig_count( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = 'npmp_email'", $ids['contact'] ?? 0 ) ) );
rig_check( 'no revision left of any npmp_ post' . ( $free_gone ? '' : ' (n/a)' ), true, ! $free_gone || 0 === rig_count( "SELECT COUNT(*) FROM {$wpdb->posts} r LEFT JOIN {$wpdb->posts} p ON p.ID = r.post_parent WHERE r.post_type = 'revision' AND p.ID IS NULL" ) );
rig_check( 'event category ' . ( $free_gone ? 'gone' : 'kept' ), $free_gone ? 0 : 1, rig_count( "SELECT COUNT(*) FROM {$wpdb->term_taxonomy} WHERE taxonomy = 'npmp_event_category'" ) );
rig_check( 'no orphan term link', 0, rig_count( "SELECT COUNT(*) FROM {$wpdb->term_relationships} tr LEFT JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id WHERE tt.term_taxonomy_id IS NULL" ) );
rig_check( 'user meta ' . ( $free_gone ? 'gone' : 'kept' ), $free_gone ? 0 : 1, rig_count( "SELECT COUNT(*) FROM {$wpdb->usermeta} WHERE meta_key = 'npmp_review_nudge_dismissed'" ) );
rig_check( 'npmp_rig_hook cron ' . ( $free_gone ? 'gone' : 'kept' ), ! $free_gone, rig_cron_has( 'npmp_rig_hook' ) );
$roles = maybe_unserialize( $wpdb->get_var( "SELECT option_value FROM {$wpdb->options} WHERE option_name = '{$wpdb->prefix}user_roles'" ) );
rig_check( 'Membership Manager role ' . ( $free_gone ? 'gone' : 'kept' ), ! $free_gone, isset( $roles['npmp_membership_manager'] ) );
rig_check( 'administrator capability ' . ( $free_gone ? 'gone' : 'kept' ), ! $free_gone, ! empty( $roles['administrator']['capabilities']['npmp_manage_members'] ) );

echo "Never ours\n";
rig_check( 'administrator keeps manage_options', true, ! empty( $roles['administrator']['capabilities']['manage_options'] ) );
rig_check( 'ordinary post kept', 1, rig_count( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE ID = %d", $ids['keep'] ?? 0 ) ) );
rig_check( 'ordinary post meta kept', 1, rig_count( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = 'rig_keep'", $ids['keep'] ?? 0 ) ) );
rig_check( 'other option kept', true, rig_option( 'rig_keep_option' ) );
rig_check( 'other user meta kept', 1, rig_count( "SELECT COUNT(*) FROM {$wpdb->usermeta} WHERE meta_key = 'rig_keep_meta'" ) );
rig_check( 'other cron kept', true, rig_cron_has( 'rig_other_plugin_hook' ) );
rig_check( 'core cron kept', true, rig_cron_has( 'wp_version_check' ) );
rig_check( 'core options kept', true, rig_option( 'siteurl' ) && rig_option( 'active_plugins' ) );

printf( "\n%d passed, %d failed\n", $GLOBALS['rig_pass'], $GLOBALS['rig_fail'] );
exit( $GLOBALS['rig_fail'] ? 1 : 0 );
