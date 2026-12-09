<?php
/**
 * Unsubscribed contacts don't count toward the free import total (handoff
 * item 30(j), Eric, 2026-12-08), and neither do contacts in the Trash.
 *
 * Runs npmp_import_free_used()'s real SQL on SQLite in memory, with
 * WordPress's posts and postmeta columns the query reads. The MySQL rig
 * check is tests/rig/import-cap-total.php.
 *
 * Run: php tests/test-import-cap-unsubscribed.php
 */

require_once __DIR__ . '/bootstrap.php';

class T_Cap_WPDB {
	public $posts    = 'wp_posts';
	public $postmeta = 'wp_postmeta';
	public $pdo;
	public function __construct() {
		$this->pdo = new PDO( 'sqlite::memory:' );
		$this->pdo->exec( 'CREATE TABLE wp_posts ( ID INTEGER PRIMARY KEY, post_type TEXT, post_status TEXT )' );
		$this->pdo->exec( 'CREATE TABLE wp_postmeta ( meta_id INTEGER PRIMARY KEY, post_id INTEGER, meta_key TEXT, meta_value TEXT )' );
	}
	public function prepare( $sql, ...$args ) {
		foreach ( $args as $a ) {
			$sql = preg_replace( '/%s/', $this->pdo->quote( (string) $a ), $sql, 1 );
		}
		return $sql;
	}
	public function get_var( $sql ) {
		return $this->pdo->query( $sql )->fetchColumn();
	}
	public function add( $id, $type, $status, $meta ) {
		$this->pdo->exec( "INSERT INTO wp_posts VALUES ( $id, '$type', '$status' )" );
		foreach ( $meta as $k => $v ) {
			$this->pdo->exec( 'INSERT INTO wp_postmeta ( post_id, meta_key, meta_value ) VALUES ( ' . (int) $id . ', ' . $this->pdo->quote( $k ) . ', ' . $this->pdo->quote( (string) $v ) . ' )' );
		}
	}
}
if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( $hook, $value ) { return $value; }
}

require_once dirname( __DIR__ ) . '/includes/import/import-cap.php';

global $wpdb;
$wpdb = new T_Cap_WPDB();
$mark = array( NPMP_IMPORT_FREE_META => 1 );
$wpdb->add( 1, 'npmp_contact', 'publish', $mark + array( 'npmp_status' => 'subscribed' ) );
$wpdb->add( 2, 'npmp_contact', 'publish', $mark + array( 'npmp_status' => 'pending' ) );
$wpdb->add( 3, 'npmp_contact', 'publish', $mark + array( 'npmp_status' => 'donor' ) );
$wpdb->add( 4, 'npmp_contact', 'publish', $mark );                                        // No status saved.
$wpdb->add( 5, 'npmp_contact', 'publish', $mark + array( 'npmp_status' => 'unsubscribed' ) );
$wpdb->add( 6, 'npmp_contact', 'trash', $mark + array( 'npmp_status' => 'subscribed' ) );
$wpdb->add( 7, 'npmp_contact', 'publish', array( 'npmp_status' => 'subscribed' ) );         // Added by hand, never counted.
$wpdb->add( 8, 'post', 'publish', $mark );                                                  // Not a contact.

check( 'Counts subscribed, pending, donor, and no-status imports', 4, npmp_import_free_used( true ) );
check( 'Places left out of 100', 96, npmp_import_places_left( NPMP_IMPORT_FREE_MAX_ROWS, npmp_import_free_used() ) );

$wpdb->pdo->exec( "UPDATE wp_postmeta SET meta_value = 'unsubscribed' WHERE post_id = 1 AND meta_key = 'npmp_status'" );
check( 'An unsubscribe gives the place back', 3, npmp_import_free_used( true ) );
$wpdb->pdo->exec( "UPDATE wp_postmeta SET meta_value = 'subscribed' WHERE post_id = 5 AND meta_key = 'npmp_status'" );
check( 'A resubscribe takes a place again', 4, npmp_import_free_used( true ) );
$wpdb->pdo->exec( "UPDATE wp_posts SET post_status = 'publish' WHERE ID = 6" );
check( 'Restored from the Trash counts again', 5, npmp_import_free_used( true ) );
check( 'The count stays cached without a refresh', 5, npmp_import_free_used() );

printf( "\n%d passed, %d failed\n", $pass, $fail );
exit( $fail ? 1 : 0 );
