<?php
/**
 * "Delete all data on uninstall" (handoff item 162(a), Eric, 2026-12-08).
 *
 * Off by default: deleting the plugin leaves the role, options, tables,
 * posts, and cron events where they were, so a reinstall finds every record.
 * Ticked: uninstall.php deletes free's and Pro's data, and nothing outside
 * the npmp_ prefix. On a network we check each site's own box.
 *
 * Real WordPress: tests/rig/uninstall.php.
 *
 * Run: php tests/test-uninstall.php
 */

require_once __DIR__ . '/bootstrap.php';

class T_Role {
	public $capabilities;
	public function __construct( $caps ) { $this->capabilities = $caps; }
	public function remove_cap( $cap ) {
		unset( $this->capabilities[ $cap ] );
		$GLOBALS['t_removed_caps'][] = $cap;
	}
}
class T_Roles {
	public $roles = array( 'administrator' => array(), 'editor' => array(), 'npmp_membership_manager' => array() );
}
class T_WPDB {
	public $prefix             = 'wp_';
	public $posts              = 'wp_posts';
	public $postmeta           = 'wp_postmeta';
	public $comments           = 'wp_comments';
	public $commentmeta        = 'wp_commentmeta';
	public $terms              = 'wp_terms';
	public $termmeta           = 'wp_termmeta';
	public $term_taxonomy      = 'wp_term_taxonomy';
	public $term_relationships = 'wp_term_relationships';
	public $options            = 'wp_options';
	public $usermeta           = 'wp_usermeta';
	public $queries            = array();
	public function esc_like( $t ) { return addcslashes( $t, '_%\\' ); }
	public function prepare( $sql, ...$args ) {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		$GLOBALS['t_placeholders_ok'] = $GLOBALS['t_placeholders_ok'] && substr_count( $sql, '%s' ) === count( $args );
		foreach ( $args as $a ) {
			$sql = preg_replace( '/%s/', "'" . str_replace( '\\', '\\\\', $a ) . "'", $sql, 1 );
		}
		return $sql;
	}
	public function query( $sql ) { $this->queries[] = $sql; return 1; }
}

function t_reset() {
	global $wpdb;
	$wpdb                          = new T_WPDB();
	$GLOBALS['t_options']          = array();
	$GLOBALS['t_removed_roles']    = array();
	$GLOBALS['t_removed_caps']     = array();
	$GLOBALS['t_cron_set']         = null;
	$GLOBALS['t_flushed']          = 0;
	$GLOBALS['t_placeholders_ok']  = true;
	$GLOBALS['t_multisite']        = false;
	$GLOBALS['t_blog']             = 1;
	$GLOBALS['t_site_options']     = array();
	$GLOBALS['t_role_objs']        = array(
		'administrator'           => new T_Role( array( 'manage_options' => true, 'npmp_manage_members' => true ) ),
		'editor'                  => new T_Role( array( 'edit_posts' => true ) ),
		'npmp_membership_manager' => new T_Role( array( 'read' => true, 'npmp_manage_members' => true ) ),
	);
}
function get_option( $name, $default = false ) {
	$opts = $GLOBALS['t_multisite'] ? ( $GLOBALS['t_site_options'][ $GLOBALS['t_blog'] ] ?? array() ) : $GLOBALS['t_options'];
	return array_key_exists( $name, $opts ) ? $opts[ $name ] : $default;
}
function remove_role( $role ) { $GLOBALS['t_removed_roles'][] = $role; }
function wp_roles() { return new T_Roles(); }
function get_role( $name ) { return $GLOBALS['t_role_objs'][ $name ] ?? null; }
function _get_cron_array() {
	return array(
		100 => array( 'npmp_process_queued_newsletters' => array( 'a' => array() ), 'wp_version_check' => array( 'b' => array() ) ),
		200 => array( 'npmp_send_automation_email' => array( 'c' => array() ) ),
		300 => array( 'other_plugin_job' => array( 'd' => array() ) ),
	);
}
function _set_cron_array( $c ) { $GLOBALS['t_cron_set'] = $c; return true; }
function wp_cache_flush() { $GLOBALS['t_flushed']++; }
function is_multisite() { return $GLOBALS['t_multisite']; }
function get_sites( $args ) { return array( 1, 2, 3 ); }
function switch_to_blog( $id ) { $GLOBALS['t_blog'] = $id; $GLOBALS['wpdb']->prefix = 1 === $id ? 'wp_' : 'wp_' . $id . '_'; }
function restore_current_blog() { $GLOBALS['t_blog'] = 1; $GLOBALS['wpdb']->prefix = 'wp_'; }
function is_main_site() { return 1 === $GLOBALS['t_blog']; }

require_once dirname( __DIR__ ) . '/includes/npmp-uninstall.php';

echo "The box\n";
check( 'Unset is off', false, npmp_uninstall_wants_delete( false ) );
check( '0 is off', false, npmp_uninstall_wants_delete( 0 ) );
check( "'0' is off", false, npmp_uninstall_wants_delete( '0' ) );
check( "'' is off", false, npmp_uninstall_wants_delete( '' ) );
check( '1 is on', true, npmp_uninstall_wants_delete( 1 ) );
check( "'1' is on (how WordPress hands it back)", true, npmp_uninstall_wants_delete( '1' ) );

echo "Default uninstall leaves everything\n";
t_reset();
check( 'No site deleted', 0, npmp_uninstall_run() );
check( 'No query ran', array(), $wpdb->queries );
check( 'Role stays', array(), $GLOBALS['t_removed_roles'] );
check( 'Capability stays', array(), $GLOBALS['t_removed_caps'] );
check( 'Cron untouched', null, $GLOBALS['t_cron_set'] );
check( 'No cache flush', 0, $GLOBALS['t_flushed'] );

t_reset();
$GLOBALS['t_options'][ NPMP_UNINSTALL_OPTION ] = 0;
check( 'Saved as 0 (box unticked): nothing deleted', 0, npmp_uninstall_run() );
check( 'Saved as 0: no query', 0, count( $wpdb->queries ) );

echo "Ticked\n";
t_reset();
$GLOBALS['t_options'][ NPMP_UNINSTALL_OPTION ] = '1';
check( 'One site deleted', 1, npmp_uninstall_run() );
check( 'Membership Manager role removed', array( 'npmp_membership_manager' ), $GLOBALS['t_removed_roles'] );
check( 'Capability taken off administrators and the role', array( 'npmp_manage_members', 'npmp_manage_members' ), $GLOBALS['t_removed_caps'] );
check( 'Editor untouched', array( 'edit_posts' => true ), $GLOBALS['t_role_objs']['editor']->capabilities );
check( 'Our cron hooks gone, others kept', array( 100 => array( 'wp_version_check' => array( 'b' => array() ) ), 300 => array( 'other_plugin_job' => array( 'd' => array() ) ) ), $GLOBALS['t_cron_set'] );
check( 'Placeholders match arguments in every prepare()', true, $GLOBALS['t_placeholders_ok'] );
check( 'Cache flushed', 1, $GLOBALS['t_flushed'] );
$all = implode( "\n", $wpdb->queries );
foreach ( npmp_uninstall_tables() as $t ) {
	check( "Drops wp_$t", 1, substr_count( $all, "DROP TABLE IF EXISTS `wp_$t`" ) );
}
check( '14 tables (9 free, 5 Pro)', 14, count( npmp_uninstall_tables() ) );
check( 'Posts deleted by our prefix', 1, substr_count( $all, "DELETE FROM wp_posts WHERE post_type LIKE 'npmp\\_%'" ) );
check( 'Options, transients, and locks by our prefix', 1, substr_count( $all, "option_name LIKE 'npmp\\_%' OR option_name LIKE '\\_transient\\_npmp\\_%'" ) );
check( 'Terms by our taxonomy prefix', 1, substr_count( $all, "DELETE FROM wp_term_taxonomy WHERE taxonomy LIKE 'npmp\\_%'" ) );
check( 'User meta by our prefix', 1, substr_count( $all, "DELETE FROM wp_usermeta WHERE meta_key LIKE 'npmp\\_%'" ) );
check( 'The prefix is escaped, so npmpx_ never matches', 0, substr_count( $all, "LIKE 'npmp_%'" ) );
check( 'Every LIKE names npmp', 0, preg_match( "/LIKE '(?![^']*npmp)/", $all ) );
check( 'Meta goes before its posts', true, strpos( $all, 'DELETE pm FROM wp_postmeta pm INNER JOIN wp_posts p' ) < strpos( $all, 'DELETE FROM wp_posts WHERE' ) );
check( 'Revisions go before their parents', true, strpos( $all, 'DELETE r FROM wp_posts r' ) < strpos( $all, 'DELETE FROM wp_posts WHERE' ) );
check( 'Term links go before the terms', true, strpos( $all, 'DELETE tr FROM wp_term_relationships tr INNER JOIN wp_term_taxonomy' ) < strpos( $all, 'DELETE FROM wp_term_taxonomy' ) );
check( 'No attachment or media delete', 0, substr_count( $all, 'attachment' ) );

echo "Network\n";
t_reset();
$GLOBALS['t_multisite']    = true;
$GLOBALS['t_site_options'] = array( 1 => array(), 2 => array( NPMP_UNINSTALL_OPTION => 1 ), 3 => array( NPMP_UNINSTALL_OPTION => 0 ) );
check( 'Only site 2 ticked: one site deleted', 1, npmp_uninstall_run() );
$all = implode( "\n", $wpdb->queries );
check( "Site 2's tables dropped", 1, substr_count( $all, 'DROP TABLE IF EXISTS `wp_2_npmp_contacts`' ) );
check( "Main site's tables stay", 0, substr_count( $all, 'DROP TABLE IF EXISTS `wp_npmp_contacts`' ) );
check( "Site 3's tables stay", 0, substr_count( $all, 'wp_3_npmp' ) );
check( 'Shared user meta stays when the main site kept its data', 0, substr_count( $all, 'wp_usermeta' ) );

t_reset();
$GLOBALS['t_multisite']    = true;
$GLOBALS['t_site_options'] = array( 1 => array( NPMP_UNINSTALL_OPTION => 1 ) );
npmp_uninstall_run();
check( 'Main site ticked: shared user meta goes', 1, substr_count( implode( "\n", $wpdb->queries ), 'wp_usermeta' ) );

echo "Wiring\n";
$root = dirname( __DIR__ );
$un   = file_get_contents( $root . '/uninstall.php' );
check( 'uninstall.php exits without WP_UNINSTALL_PLUGIN', 1, preg_match( "/if \( ! defined\( 'WP_UNINSTALL_PLUGIN' \) \) \{\s*exit;/", $un ) );
check( 'uninstall.php runs the delete', 1, substr_count( $un, 'npmp_uninstall_run();' ) );
check( 'uninstall.php ships (not export-ignored)', 0, substr_count( file_get_contents( $root . '/.gitattributes' ), 'uninstall' ) );
$gs = file_get_contents( $root . '/includes/npmp-general-settings.php' );
check( 'General Settings saves the box with its own nonce', 1, substr_count( $gs, "update_option( NPMP_UNINSTALL_OPTION, isset( \$_POST['npmp_delete_data_on_uninstall'] ) ? 1 : 0, false );" ) );
check( 'The save sits behind manage_options and the page check', true, strpos( $gs, "current_user_can( 'manage_options' )" ) < strpos( $gs, 'npmp_uninstall_nonce' ) );
check( 'The box starts unticked (reads the saved option, default 0)', 1, substr_count( $gs, 'checked( npmp_uninstall_wants_delete( get_option( NPMP_UNINSTALL_OPTION, 0 ) ) )' ) );
check( 'Main file loads the helpers', 1, substr_count( file_get_contents( $root . '/nonprofit-manager.php' ), "includes/npmp-uninstall.php'" ) );

printf( "\n%d passed, %d failed\n", $pass, $fail );
exit( $fail ? 1 : 0 );
