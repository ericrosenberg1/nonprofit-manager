<?php
/**
 * The email cron contract on the real code: init arms the watch,
 * queue_newsletter() arms the drain when it queues readers, and the drain
 * clears itself only when its own idle check finds nothing pending.
 * tests/test-scheduled-emails.php pinned these with source-text checks
 * until the review of PR 113.
 *
 * Run: php tests/test-email-cron-writers.php
 */

require_once __DIR__ . '/bootstrap.php';

$GLOBALS['t_options'] = array();
$GLOBALS['t_meta']    = array();
$GLOBALS['t_cron']    = array();
$GLOBALS['t_actions'] = array();
$GLOBALS['t_members'] = array();

function add_action( $hook, $cb, $priority = 10, $args = 1 ) {
	$GLOBALS['t_actions'][ $hook ][] = $cb;
}
function add_filter( $hook, $cb, $priority = 10, $args = 1 ) {}
function has_filter( $hook ) {
	return false;
}
function apply_filters( $hook, $value, ...$args ) {
	return $value;
}
function do_action( $hook, ...$args ) {}
function register_activation_hook( $file, $cb ) {}
function register_deactivation_hook( $file, $cb ) {}
function plugin_dir_path( $file ) {
	return dirname( $file ) . '/';
}
function get_option( $name, $default = false ) {
	return array_key_exists( $name, $GLOBALS['t_options'] ) ? $GLOBALS['t_options'][ $name ] : $default;
}
function update_option( $name, $value, $autoload = null ) {
	$GLOBALS['t_options'][ $name ] = $value;
	return true;
}
function wp_cache_delete( $key, $group = '' ) {
	return true;
}
function wp_cache_get( $key, $group = '' ) {
	return false;
}
function wp_cache_set( $key, $value, $group = '', $ttl = 0 ) {
	return true;
}
function wp_next_scheduled( $hook ) {
	return $GLOBALS['t_cron'][ $hook ] ?? false;
}
function wp_schedule_event( $time, $recurrence, $hook ) {
	$GLOBALS['t_cron'][ $hook ] = $time;
	return true;
}
function wp_clear_scheduled_hook( $hook ) {
	unset( $GLOBALS['t_cron'][ $hook ] );
	return 1;
}
function wp_unschedule_event( $time, $hook ) {
	unset( $GLOBALS['t_cron'][ $hook ] );
	return true;
}
function absint( $v ) {
	return abs( (int) $v );
}
function sanitize_email( $v ) {
	return strtolower( trim( (string) $v ) );
}
function sanitize_key( $v ) {
	return strtolower( preg_replace( '/[^a-z0-9_\-]/i', '', (string) $v ) );
}
function sanitize_text_field( $v ) {
	return trim( (string) $v );
}
function current_time( $type, $gmt = false ) {
	return gmdate( 'Y-m-d H:i:s' );
}
function get_post_meta( $id, $key, $single = false ) {
	return $GLOBALS['t_meta'][ $id ][ $key ] ?? '';
}
function update_post_meta( $id, $key, $value ) {
	$GLOBALS['t_meta'][ $id ][ $key ] = $value;
	return true;
}
function __( $text, $domain = '' ) {
	return $text;
}
function _n( $one, $many, $n, $domain = '' ) {
	return 1 === (int) $n ? $one : $many;
}

/** The members module, as far as get_recipient_list() asks. */
class NPMP_Member_Manager {
	public static function get_instance() {
		return new self();
	}
	public function get_members( $args = array() ) {
		return $GLOBALS['t_members'];
	}
}

class T_Query {
	public $sql;
	public $args;
	public function __construct( $sql, $args ) {
		$this->sql  = $sql;
		$this->args = $args;
	}
}

/** The queue table (status per row) and the options rows the lock uses. */
class T_Wpdb {
	public $prefix  = 'wp_';
	public $options = 'wp_options';
	public $queue   = array();
	public $opts    = array();

	public function prepare( $sql, ...$args ) {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		return new T_Query( $sql, $args );
	}
	public function get_results( $q ) {
		$sql = $q instanceof T_Query ? $q->sql : (string) $q;
		if ( 0 === strpos( $sql, 'SELECT id, email, status FROM wp_npmp_newsletter_queue WHERE newsletter_id' ) ) {
			return array();
		}
		throw new Exception( 'Unexpected get_results: ' . $sql );
	}
	public function get_var( $q ) {
		$sql  = $q instanceof T_Query ? $q->sql : (string) $q;
		$args = $q instanceof T_Query ? $q->args : array();
		if ( "SELECT id FROM wp_npmp_newsletter_queue WHERE status = 'pending' LIMIT 1" === $sql ) {
			$id = array_search( 'pending', $this->queue, true );
			return false === $id ? null : (string) $id;
		}
		if ( false !== strpos( $sql, 'SELECT option_value FROM wp_options' ) ) {
			return $this->opts[ $args[0] ] ?? null;
		}
		throw new Exception( 'Unexpected get_var: ' . $sql );
	}
	public function query( $q ) {
		$sql  = $q instanceof T_Query ? $q->sql : (string) $q;
		$args = $q instanceof T_Query ? $q->args : array();
		if ( 0 === strpos( $sql, 'INSERT INTO wp_npmp_newsletter_queue' ) ) {
			$n = intdiv( count( $args ), 5 );
			for ( $i = 0; $i < $n; $i++ ) {
				$this->queue[] = 'pending';
			}
			return $n;
		}
		if ( false !== strpos( $sql, 'INSERT IGNORE INTO wp_options' ) ) {
			if ( array_key_exists( $args[0], $this->opts ) ) {
				return 0;
			}
			$this->opts[ $args[0] ] = $args[1];
			return 1;
		}
		throw new Exception( 'Unexpected query: ' . $sql );
	}
	public function delete( $table, $where, $formats = null ) {
		if ( 'wp_options' === $table && isset( $this->opts[ $where['option_name'] ] ) ) {
			unset( $this->opts[ $where['option_name'] ] );
			return 1;
		}
		return 0;
	}
}
$GLOBALS['wpdb'] = new T_Wpdb();

require_once dirname( __DIR__ ) . '/includes/email/helpers.php';
require_once dirname( __DIR__ ) . '/includes/activation-hooks.php';
require_once dirname( __DIR__ ) . '/includes/email-newsletter/class-newsletter-manager.php';

$on = array(
	'members'     => true,
	'newsletters' => true,
);

echo "init arms the watch while newsletters are on\n";
$GLOBALS['t_options']['npmp_enabled_features'] = $on;
check( 'npmp_schedule_newsletter_cron is on init', true, in_array( 'npmp_schedule_newsletter_cron', $GLOBALS['t_actions']['init'] ?? array(), true ) );
npmp_schedule_newsletter_cron();
check( 'which arms the watch', true, false !== wp_next_scheduled( 'npmp_email_cron_watch' ) );
check( 'and no per-minute job', false, wp_next_scheduled( 'npmp_process_queued_newsletters' ) );
check( 'the watch runs npmp_email_cron_arm_if_needed', true, in_array( 'npmp_email_cron_arm_if_needed', $GLOBALS['t_actions']['npmp_email_cron_watch'] ?? array(), true ) );

echo "queue_newsletter() arms the drain when it queues readers\n";
$GLOBALS['t_members'] = array();
NPMP_Newsletter_Manager::queue_newsletter( 5 );
check( 'no readers: no drain', false, wp_next_scheduled( 'npmp_process_queued_newsletters' ) );
$GLOBALS['t_members'] = array(
	(object) array( 'id' => 1, 'email' => 'ann@example.org', 'name' => 'Ann' ),
	(object) array( 'id' => 2, 'email' => 'bob@example.org', 'name' => 'Bob' ),
);
check( 'two readers queued', 2, NPMP_Newsletter_Manager::queue_newsletter( 6 ) );
check( 'the drain is armed', true, false !== wp_next_scheduled( 'npmp_process_queued_newsletters' ) );
check( 'for now, with no batch before it', true, abs( time() - (int) wp_next_scheduled( 'npmp_process_queued_newsletters' ) ) <= 1 );

echo "The drain clears itself only on its own idle check\n";
npmp_newsletter_queue_disarm_if_idle();
check( 'readers pending: the drain stays armed', true, false !== wp_next_scheduled( 'npmp_process_queued_newsletters' ) );
$wpdb->queue = array_fill( 0, 2, 'sent' );
npmp_newsletter_queue_disarm_if_idle();
check( 'nothing pending: the drain clears itself', false, wp_next_scheduled( 'npmp_process_queued_newsletters' ) );

printf( "\n%d passed, %d failed\n", $pass, $fail );
exit( $fail ? 1 : 0 );
