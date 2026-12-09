<?php
/**
 * Read-only abilities for AI assistants (includes/npmp-abilities.php).
 *
 * Pinned here:
 * - On WordPress before 6.9 (no Abilities API) we hook nothing.
 * - With the box off we register nothing, and the box starts off.
 * - With it on, every ability is read-only, public, and gated on the staff
 *   capability, and modules that are off offer no ability.
 * - Paging clamps to NPMP_ABILITIES_MAX_PER_PAGE, dates must be real dates.
 * - The file never writes a record (a source scan for write calls).
 * - The settings form needs its nonce.
 *
 * Real WordPress with the MCP Adapter: tests/rig/abilities.php.
 *
 * Run: php tests/test-abilities.php
 */

require_once __DIR__ . '/bootstrap.php';

$GLOBALS['t_actions']   = array();
$GLOBALS['t_options']   = array();
$GLOBALS['t_abilities'] = array();
$GLOBALS['t_cats']      = array();
$GLOBALS['t_caps']      = array();

function add_action( $hook, $cb ) { $GLOBALS['t_actions'][] = $hook; }
function get_option( $name, $default = false ) { return array_key_exists( $name, $GLOBALS['t_options'] ) ? $GLOBALS['t_options'][ $name ] : $default; }
function update_option( $name, $value ) { $GLOBALS['t_options'][ $name ] = $value; return true; }
function current_user_can( $cap ) { return ! empty( $GLOBALS['t_caps'][ $cap ] ); }
function npmp_staff_cap() { return 'npmp_manage_members'; }
function wp_verify_nonce( $nonce, $action ) { return 'good-' . $action === $nonce; }
function sanitize_text_field( $v ) { return trim( (string) $v ); }
function wp_unslash( $v ) { return $v; }

$root = dirname( __DIR__ );

echo "Before WordPress 6.9\n";
require_once $root . '/includes/npmp-abilities.php';
check( 'No Abilities API: supported() is false', false, npmp_abilities_supported() );
check( 'No Abilities API: no hooks added', array(), $GLOBALS['t_actions'] );

// WordPress 6.9: the API arrives. Declared inside a block so PHP defines
// them here at run time, not before the first require.
if ( true ) {
	function wp_register_ability( $name, $args ) { $GLOBALS['t_abilities'][ $name ] = $args; return true; }
	function wp_register_ability_category( $slug, $args ) { $GLOBALS['t_cats'][ $slug ] = $args; return true; }
}
check( 'With the API: supported() is true', true, npmp_abilities_supported() );

echo "\nBox off (the default)\n";
check( 'Box starts off', false, npmp_abilities_enabled() );
npmp_abilities_register_category();
npmp_abilities_register();
check( 'Off: no category', array(), $GLOBALS['t_cats'] );
check( 'Off: no abilities', array(), $GLOBALS['t_abilities'] );

echo "\nBox on, every module off\n";
$GLOBALS['t_options']['npmp_ai_abilities'] = 1;
npmp_abilities_register_category();
npmp_abilities_register();
check( 'On: our category', array( 'nonprofit-manager' ), array_keys( $GLOBALS['t_cats'] ) );
check( 'Modules off: overview only', array( 'nonprofit-manager/get-overview' ), array_keys( $GLOBALS['t_abilities'] ) );

echo "\nBox on, every module on\n";
if ( true ) {
	class NPMP_Member_Manager {
		public static function get_instance() { return new self(); }
		public function get_statuses() { return array( 'subscribed' => 'Active', 'unsubscribed' => 'Unsubscribed' ); }
	}
	class NPMP_Donation_Manager {
		const POST_TYPE = 'npmp_donation';
	}
	function npmp_get_event_details( $id ) { return array(); }
}
$GLOBALS['t_abilities'] = array();
npmp_abilities_register();
$names = array_keys( $GLOBALS['t_abilities'] );
sort( $names );
check(
	'Six abilities',
	array(
		'nonprofit-manager/get-contact',
		'nonprofit-manager/get-event',
		'nonprofit-manager/get-overview',
		'nonprofit-manager/list-donations',
		'nonprofit-manager/list-events',
		'nonprofit-manager/search-contacts',
	),
	$names
);
foreach ( $GLOBALS['t_abilities'] as $name => $args ) {
	check( "$name is read-only", true, $args['meta']['annotations']['readonly'] );
	check( "$name is not destructive", false, $args['meta']['annotations']['destructive'] );
	check( "$name is public (core and MCP Adapter 0.6+)", true, $args['meta']['public'] );
	check( "$name is public (MCP Adapter before 0.6)", true, $args['meta']['mcp']['public'] );
	check( "$name checks the staff capability", 'npmp_abilities_permission', $args['permission_callback'] );
	check( "$name sits in our category", 'nonprofit-manager', $args['category'] );
	check( "$name has a label and a description", true, '' !== $args['label'] && strlen( $args['description'] ) > 40 );
	check( "$name rejects unknown input", false, $args['input_schema']['additionalProperties'] );
	check( "$name keeps properties an array (core reads it as one)", true, ! isset( $args['input_schema']['properties'] ) || is_array( $args['input_schema']['properties'] ) );
	check( "$name caps page", true, ! isset( $args['input_schema']['properties']['page'] ) || NPMP_ABILITIES_MAX_PAGE === $args['input_schema']['properties']['page']['maximum'] );
	check( "$name runs a function we define", true, function_exists( $args['execute_callback'] ) );
}
$statuses = $GLOBALS['t_abilities']['nonprofit-manager/search-contacts']['input_schema']['properties']['status']['enum'];
check( 'Status filter lists the real statuses', array( 'subscribed', 'unsubscribed' ), $statuses );
check( 'get-event requires an id', array( 'id' ), $GLOBALS['t_abilities']['nonprofit-manager/get-event']['input_schema']['required'] );

echo "\nPermission\n";
check( 'Anyone without the staff capability: no', false, npmp_abilities_permission() );
$GLOBALS['t_caps']['npmp_manage_members'] = true;
check( 'Staff capability: yes', true, npmp_abilities_permission() );
$GLOBALS['t_caps'] = array( 'edit_posts' => true );
check( 'An author without the staff capability: no', false, npmp_abilities_permission() );

echo "\nPaging and dates\n";
check( 'Defaults', array( 1, 20 ), npmp_abilities_paging( array() ) );
check( 'Clamps per_page to 50', array( 1, 50 ), npmp_abilities_paging( array( 'per_page' => 500 ) ) );
check( 'Clamps page and per_page up to 1', array( 1, 1 ), npmp_abilities_paging( array( 'page' => 0, 'per_page' => -3 ) ) );
check( 'Null input', array( 1, 20 ), npmp_abilities_paging( null ) );
check( 'Clamps page to the maximum', array( NPMP_ABILITIES_MAX_PAGE, 20 ), npmp_abilities_paging( array( 'page' => PHP_INT_MAX ) ) );
check( 'Offset of the last page stays an integer', true, is_int( ( NPMP_ABILITIES_MAX_PAGE - 1 ) * NPMP_ABILITIES_MAX_PER_PAGE ) );
check( 'A real date', '2026-02-28', npmp_abilities_date( '2026-02-28' ) );
check( 'An impossible date', '', npmp_abilities_date( '2026-02-30' ) );
check( 'A date with a time', '', npmp_abilities_date( '2026-02-28 10:00' ) );
check( 'Not a string', '', npmp_abilities_date( array( '2026-02-28' ) ) );
check( 'No level becomes a readable key', array( '(no level)' => 3, 'Gold' => 2 ), npmp_abilities_level_counts( array( '' => 3, 'Gold' => '2' ) ) );

echo "\nSettings form\n";
$GLOBALS['t_options'] = array();
$_POST                = array( 'npmp_ai_abilities_nonce' => 'bad', 'npmp_ai_abilities' => '1' );
check( 'Bad nonce: not our form', false, npmp_abilities_handle_settings_post() );
check( 'Bad nonce: nothing saved', array(), $GLOBALS['t_options'] );
$_POST = array( 'npmp_ai_abilities_nonce' => 'good-npmp_save_ai_abilities', 'npmp_ai_abilities' => '1' );
check( 'Ticked: handled', true, npmp_abilities_handle_settings_post() );
check( 'Ticked: saves 1', 1, $GLOBALS['t_options']['npmp_ai_abilities'] );
$_POST = array( 'npmp_ai_abilities_nonce' => 'good-npmp_save_ai_abilities' );
npmp_abilities_handle_settings_post();
check( 'Unticked: saves 0', 0, $GLOBALS['t_options']['npmp_ai_abilities'] );
$_POST = array();

echo "\nSource scan\n";
$src = file_get_contents( $root . '/includes/npmp-abilities.php' );
foreach ( array( 'wp_insert_post', 'wp_update_post', 'wp_delete_post', 'wp_trash_post', 'update_post_meta', 'add_post_meta', 'delete_post_meta', 'add_member', 'update_member', 'delete_member', 'log_donation', '$wpdb->query', '$wpdb->insert', '$wpdb->update', '$wpdb->delete', '$wpdb->replace', 'wp_mail', 'npmp_send_mail', 'wp_remote_' ) as $write ) {
	check( "No $write in the abilities file", 0, substr_count( $src, $write ) );
}
check( 'One update_option, the settings save', 1, substr_count( $src, 'update_option(' ) );
check( 'Meeting details come from the public reader (no include_private flag)', 0, preg_match( '/npmp_get_event_details\(\s*\$id\s*,/', $src ) );
check( 'No %i placeholder (WordPress 6.0 support)', 0, substr_count( $src, '%i' ) );
$gs = file_get_contents( $root . '/includes/npmp-general-settings.php' );
check( 'General Settings saves the box after its manage_options check', true, strpos( $gs, "current_user_can( 'manage_options' )" ) < strpos( $gs, 'npmp_abilities_handle_settings_post()' ) );
check( 'General Settings prints the card', 1, substr_count( $gs, 'npmp_abilities_render_settings_card();' ) );
check( 'Main file loads the abilities', 1, substr_count( file_get_contents( $root . '/nonprofit-manager.php' ), "includes/npmp-abilities.php'" ) );
check( 'We never require the MCP Adapter plugin', 0, substr_count( file_get_contents( $root . '/nonprofit-manager.php' ), 'Requires Plugins' ) );

printf( "\n%d passed, %d failed\n", $pass, $fail );
exit( $fail ? 1 : 0 );
