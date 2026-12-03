<?php
/**
 * The email jobs run on the per-minute schedule only while they have work
 * (includes/activation-hooks.php, includes/npmp-scheduled-emails.php).
 *
 * Through 2026.11.31 the queue drain and the scheduled-email sweep ran every
 * minute forever. Overlapping cron runs then logged "Cron reschedule event
 * error ... could_not_set" for them. Now a 5-minute watch stays armed while
 * newsletters are on, each job is armed where its work starts and by the
 * watch, and each clears itself on the same test the watch arms it on.
 *
 * Run: php tests/test-email-cron-on-demand.php
 */

require_once __DIR__ . '/bootstrap.php';

$GLOBALS['t_options'] = array();
$GLOBALS['t_actions'] = array();
$GLOBALS['t_filters'] = array();
$GLOBALS['t_cron']    = array();
$GLOBALS['t_now']     = 1800000000;

function add_action( $hook, $cb, $priority = 10, $args = 1 ) {
	$GLOBALS['t_actions'][ $hook ][] = $cb;
}
function has_action( $hook, $cb ) {
	return in_array( $cb, $GLOBALS['t_actions'][ $hook ] ?? array(), true );
}
function add_filter( $hook, $cb, $priority = 10, $args = 1 ) {
	$GLOBALS['t_filters'][ $hook ][] = $cb;
}
function apply_filters( $hook, $value, ...$args ) {
	if ( 'npmp_scheduled_emails_now' === $hook ) {
		return $GLOBALS['t_now'];
	}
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
$GLOBALS['t_cron_dups'] = array();
/** Every time one hook is on the fake cron list, the main event and any duplicates. */
function t_times( $hook ) {
	$times = $GLOBALS['t_cron_dups'][ $hook ] ?? array();
	if ( isset( $GLOBALS['t_cron'][ $hook ] ) ) {
		$times[] = $GLOBALS['t_cron'][ $hook ]['time'];
	}
	sort( $times );
	return $times;
}
function t_drain_times() {
	return t_times( 'npmp_process_queued_newsletters' );
}
function wp_next_scheduled( $hook ) {
	$times = t_times( $hook );
	return $times ? $times[0] : false;
}
function wp_schedule_event( $time, $recurrence, $hook ) {
	$GLOBALS['t_cron'][ $hook ] = array(
		'time'       => $time,
		'recurrence' => $recurrence,
	);
	return true;
}
function wp_clear_scheduled_hook( $hook ) {
	unset( $GLOBALS['t_cron'][ $hook ], $GLOBALS['t_cron_dups'][ $hook ] );
	return 1;
}
function wp_unschedule_hook( $hook ) {
	unset( $GLOBALS['t_cron'][ $hook ] );
}
function wp_unschedule_event( $time, $hook ) {
	if ( isset( $GLOBALS['t_cron'][ $hook ] ) && $GLOBALS['t_cron'][ $hook ]['time'] === $time ) {
		unset( $GLOBALS['t_cron'][ $hook ] );
	} elseif ( isset( $GLOBALS['t_cron_dups'][ $hook ] ) ) {
		$at = array_search( $time, $GLOBALS['t_cron_dups'][ $hook ], true );
		if ( false !== $at ) {
			array_splice( $GLOBALS['t_cron_dups'][ $hook ], $at, 1 );
		}
	}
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
function get_post_meta( $id, $key, $single = false ) {
	return $GLOBALS['t_meta'][ $id ][ $key ] ?? '';
}
function update_post_meta( $id, $key, $value ) {
	$GLOBALS['t_meta'][ $id ][ $key ] = $value;
	return true;
}
function wp_list_pluck( $list, $field ) {
	return array_map(
		static function ( $item ) use ( $field ) {
			return is_object( $item ) ? ( $item->$field ?? null ) : ( $item[ $field ] ?? null );
		},
		(array) $list
	);
}

class T_Query {
	public $sql;
	public $args;
	public function __construct( $sql, $args ) {
		$this->sql  = $sql;
		$this->args = $args;
	}
}

/**
 * Two tables: the newsletter queue (status only) and the scheduled emails
 * (status, send_at). Answers the two "work waits" queries the way MySQL does.
 */
class T_Wpdb {
	public $prefix    = 'wp_';
	public $queue     = array();
	public $sched     = array();
	public $insert_id = 0;
	public $reads     = 0;
	public $results   = array();
	public $stuck_snapshot = array();
	public $released  = 0;
	public $queued_count = 0;

	public function prepare( $sql, ...$args ) {
		return new T_Query( $sql, $args );
	}

	public function get_var( $q ) {
		$sql  = $q instanceof T_Query ? $q->sql : (string) $q;
		$args = $q instanceof T_Query ? $q->args : array();
		++$this->reads;
		if ( "SELECT id FROM wp_npmp_newsletter_queue WHERE status = 'pending' LIMIT 1" === $sql ) {
			foreach ( $this->queue as $id => $status ) {
				if ( 'pending' === $status ) {
					return (string) $id;
				}
			}
			return null;
		}
		if ( "SELECT id FROM wp_npmp_scheduled_emails WHERE ( status = 'pending' AND send_at <= %s ) OR status = 'sending' LIMIT 1" === $sql ) {
			foreach ( $this->sched as $id => $row ) {
				if ( ( 'pending' === $row['status'] && $row['send_at'] <= $args[0] ) || 'sending' === $row['status'] ) {
					return (string) $id;
				}
			}
			return null;
		}
		if ( "SELECT id FROM wp_npmp_scheduled_emails WHERE ( status = 'pending' AND send_at <= %s ) OR ( status = 'sending' AND updated_at <= %s ) LIMIT 1" === $sql ) {
			foreach ( $this->sched as $id => $row ) {
				if ( ( 'pending' === $row['status'] && $row['send_at'] <= $args[0] ) || ( 'sending' === $row['status'] && ( $row['updated_at'] ?? $row['send_at'] ) <= $args[1] ) ) {
					return (string) $id;
				}
			}
			return null;
		}
		if ( false !== strpos( $sql, 'SELECT COUNT(*) FROM wp_npmp_newsletter_queue WHERE newsletter_id = %d' ) ) {
			return (string) $this->queued_count;
		}
		throw new Exception( 'Unexpected get_var: ' . $sql );
	}

	/** The stuck-row claim (compare-and-swap on updated_at) and the release. */
	public function query( $q ) {
		$sql  = $q instanceof T_Query ? $q->sql : (string) $q;
		$args = $q instanceof T_Query ? $q->args : array();
		if ( false !== strpos( $sql, "SET updated_at = %s WHERE id = %d AND status = 'sending' AND updated_at = %s" ) ) {
			$row = &$this->sched[ $args[1] ];
			if ( isset( $row ) && 'sending' === $row['status'] && $row['updated_at'] === $args[2] ) {
				$row['updated_at'] = $args[0];
				return 1;
			}
			return 0;
		}
		if ( false !== strpos( $sql, "SET status = 'pending', note = %s" ) ) {
			++$this->released;
			if ( isset( $this->sched[ $args[2] ] ) && 'sending' === $this->sched[ $args[2] ]['status'] ) {
				$this->sched[ $args[2] ]['status'] = 'pending';
				return 1;
			}
			return 0;
		}
		throw new Exception( 'Unexpected query: ' . $sql );
	}

	/** The sweep's reads: logged, and answered with no rows. */
	public function get_results( $q ) {
		$this->results[] = $q instanceof T_Query ? $q->sql : (string) $q;
		if ( false !== strpos( end( $this->results ), "WHERE status = 'sending' AND updated_at <= %s LIMIT 20" ) ) {
			// Each overlapping run read the same snapshot before either claimed.
			return array_map( static fn( $r ) => (object) $r, $this->stuck_snapshot );
		}
		if ( isset( $GLOBALS['t_on_sweep'] ) && false !== strpos( end( $this->results ), 'ORDER BY send_at' ) ) {
			( $GLOBALS['t_on_sweep'] )();
		}
		return array();
	}

	public function insert( $table, $fields ) {
		$this->insert_id                 = count( $this->sched ) + 100;
		$this->sched[ $this->insert_id ] = array(
			'status'  => $fields['status'],
			'send_at' => $fields['send_at'],
		);
		return 1;
	}

	public function update( $table, $fields, $where ) {
		foreach ( array( 'status', 'send_at', 'updated_at', 'recipient_count' ) as $col ) {
			if ( isset( $fields[ $col ] ) ) {
				$this->sched[ $where['id'] ][ $col ] = $fields[ $col ];
			}
		}
		return 1;
	}
}
$GLOBALS['wpdb'] = new T_Wpdb();

require_once dirname( __DIR__ ) . '/includes/activation-hooks.php';
require_once dirname( __DIR__ ) . '/includes/npmp-scheduled-emails.php';

/**
 * Reset the fake site.
 *
 * @param array $features npmp_enabled_features, or null for no row.
 * @return void
 */
function t_reset( $features = array( 'members' => true, 'newsletters' => true ) ) {
	$GLOBALS['t_cron']    = array();
	$GLOBALS['t_cron_dups'] = array();
	$GLOBALS['t_options'] = null === $features ? array() : array( 'npmp_enabled_features' => $features );
	$GLOBALS['wpdb']->queue = array();
	$GLOBALS['wpdb']->sched = array();
	$GLOBALS['wpdb']->reads = 0;
	$GLOBALS['wpdb']->results = array();
	$GLOBALS['t_drains']      = 0;
}
function t_utc( $offset ) {
	return gmdate( 'Y-m-d H:i:s', $GLOBALS['t_now'] + $offset );
}
function t_armed( $hook ) {
	return isset( $GLOBALS['t_cron'][ $hook ] );
}

echo "What runs on init and on the watch\n";
check( 'npmp_schedule_newsletter_cron runs on init', true, has_action( 'init', 'npmp_schedule_newsletter_cron' ) );
check( 'nothing arms the sweep on init any more', false, has_action( 'init', 'npmp_scheduled_emails_schedule_sweep' ) );
check( 'the watch calls npmp_email_cron_arm_if_needed', true, has_action( 'npmp_email_cron_watch', 'npmp_email_cron_arm_if_needed' ) );
$schedules = npmp_register_minutely_schedule( array() );
check( 'every_minute is 60 seconds', 60, $schedules['every_minute']['interval'] );
check( 'npmp_five_minutes is 300 seconds', 300, $schedules['npmp_five_minutes']['interval'] );
check( 'the sweep looks further ahead than the watch interval', true, NPMP_SCHEDULED_EMAILS_ARM_AHEAD > $schedules['npmp_five_minutes']['interval'] );

echo "The watch is armed while newsletters are on, with no query\n";
t_reset();
npmp_schedule_newsletter_cron();
check( 'newsletters on: watch armed', true, t_armed( 'npmp_email_cron_watch' ) );
check( 'on the 5-minute schedule', 'npmp_five_minutes', $GLOBALS['t_cron']['npmp_email_cron_watch']['recurrence'] ?? '' );
check( 'neither per-minute job armed by init', false, t_armed( 'npmp_process_queued_newsletters' ) || t_armed( 'npmp_scheduled_emails_sweep' ) );
check( 'init read the database 0 times', 0, $GLOBALS['wpdb']->reads );
$first = $GLOBALS['t_cron']['npmp_email_cron_watch']['time'];
npmp_schedule_newsletter_cron();
check( 'a second init keeps the first event', $first, $GLOBALS['t_cron']['npmp_email_cron_watch']['time'] );
t_reset( array( 'members' => true, 'newsletters' => false ) );
npmp_schedule_newsletter_cron();
check( 'newsletters off: no watch', false, t_armed( 'npmp_email_cron_watch' ) );
t_reset( null );
npmp_schedule_newsletter_cron();
check( 'no npmp_enabled_features row: no watch (newsletters default off)', false, t_armed( 'npmp_email_cron_watch' ) );
// The 2026-11-19 hole: the row arrives through add_option(), which fires no
// update_option_ hook. The next request's init still arms the watch.
$GLOBALS['t_options']['npmp_enabled_features'] = array( 'members' => true, 'newsletters' => true );
npmp_schedule_newsletter_cron();
check( 'row added without the update hook: next init arms the watch', true, t_armed( 'npmp_email_cron_watch' ) );

echo "The watch arms each job only while it has work\n";
t_reset();
npmp_email_cron_arm_if_needed();
check( 'idle site: drain not armed', false, t_armed( 'npmp_process_queued_newsletters' ) );
check( 'idle site: sweep not armed', false, t_armed( 'npmp_scheduled_emails_sweep' ) );
$GLOBALS['wpdb']->queue = array( 1 => 'sent', 2 => 'failed' );
npmp_email_cron_arm_if_needed();
check( 'only sent and failed rows: drain not armed', false, t_armed( 'npmp_process_queued_newsletters' ) );
$GLOBALS['wpdb']->queue[3] = 'pending';
npmp_email_cron_arm_if_needed();
check( 'a pending reader: drain armed', true, t_armed( 'npmp_process_queued_newsletters' ) );
check( 'every minute', 'every_minute', $GLOBALS['t_cron']['npmp_process_queued_newsletters']['recurrence'] ?? '' );
t_reset( array( 'members' => false, 'newsletters' => true ) );
$GLOBALS['wpdb']->queue = array( 1 => 'pending' );
npmp_email_cron_arm_if_needed();
check( 'members off: drain stays off, as before', false, t_armed( 'npmp_process_queued_newsletters' ) );

foreach (
	array(
		array( 'pending row 8 minutes out arms the sweep', 'pending', 8 * 60, true ),
		array( 'pending row exactly 10 minutes out arms the sweep', 'pending', 600, true ),
		array( 'pending row 11 minutes out waits for the watch', 'pending', 11 * 60, false ),
		array( 'pending row 3 days out leaves the sweep off', 'pending', 3 * 86400, false ),
		array( 'pending row an hour overdue arms the sweep', 'pending', -3600, true ),
		array( 'a row stuck in sending arms the sweep', 'sending', -86400, true ),
		array( 'a sent row leaves the sweep off', 'sent', -60, false ),
		array( 'a skipped row leaves the sweep off', 'skipped', 60, false ),
	) as $case
) {
	t_reset();
	$GLOBALS['wpdb']->sched = array( 1 => array( 'status' => $case[1], 'send_at' => t_utc( $case[2] ) ) );
	npmp_email_cron_arm_if_needed();
	check( $case[0], $case[3], t_armed( 'npmp_scheduled_emails_sweep' ) );
}

t_reset( array( 'members' => true, 'newsletters' => false ) );
$GLOBALS['t_cron']['npmp_email_cron_watch'] = array( 'time' => 1, 'recurrence' => 'npmp_five_minutes' );
npmp_email_cron_arm_if_needed();
check( 'a watch that runs with newsletters off clears itself', false, t_armed( 'npmp_email_cron_watch' ) );

echo "Each job clears itself on the same test\n";
t_reset();
npmp_newsletter_queue_arm();
npmp_newsletter_queue_disarm_if_idle();
check( 'empty queue: drain cleared', false, t_armed( 'npmp_process_queued_newsletters' ) );
npmp_newsletter_queue_arm();
$GLOBALS['wpdb']->queue = array( 9 => 'pending' );
npmp_newsletter_queue_disarm_if_idle();
check( 'mid-drain: drain kept', true, t_armed( 'npmp_process_queued_newsletters' ) );
t_reset();
npmp_scheduled_emails_arm_sweep();
$GLOBALS['wpdb']->sched = array( 1 => array( 'status' => 'pending', 'send_at' => t_utc( 3 * 86400 ) ) );
npmp_scheduled_emails_disarm_if_idle();
check( 'only a row days out: sweep cleared', false, t_armed( 'npmp_scheduled_emails_sweep' ) );
npmp_scheduled_emails_arm_sweep();
$GLOBALS['wpdb']->sched[2] = array( 'status' => 'pending', 'send_at' => t_utc( -30 ) );
npmp_scheduled_emails_disarm_if_idle();
check( 'a due row: sweep kept', true, t_armed( 'npmp_scheduled_emails_sweep' ) );
// Whatever the state, the watch's verdict and the job's own match.
foreach ( array( array(), array( 1 => array( 'status' => 'pending', 'send_at' => t_utc( 300 ) ) ), array( 1 => array( 'status' => 'sending', 'send_at' => t_utc( -5 ) ) ) ) as $rows ) {
	t_reset();
	$GLOBALS['wpdb']->sched = $rows;
	npmp_email_cron_arm_if_needed();
	$watch = t_armed( 'npmp_scheduled_emails_sweep' );
	npmp_scheduled_emails_arm_sweep();
	npmp_scheduled_emails_disarm_if_idle();
	check( 'watch and sweep agree (' . count( $rows ) . ' rows)', $watch, t_armed( 'npmp_scheduled_emails_sweep' ) );
}

echo "A write that makes due work arms the sweep at once\n";
t_reset();
npmp_scheduled_emails_insert_row( array( 'target_type' => 'list', 'target_id' => 5, 'rule_key' => 'send_later', 'send_at' => t_utc( 120 ) ) );
check( 'insert due in 2 minutes: sweep armed', true, t_armed( 'npmp_scheduled_emails_sweep' ) );
check( 'with no extra query', 0, $GLOBALS['wpdb']->reads );
t_reset();
npmp_scheduled_emails_insert_row( array( 'target_type' => 'list', 'target_id' => 5, 'rule_key' => 'send_later', 'send_at' => t_utc( 3 * 86400 ) ) );
check( 'insert due in 3 days: sweep stays off', false, t_armed( 'npmp_scheduled_emails_sweep' ) );
check( 'and no query', 0, $GLOBALS['wpdb']->reads );
t_reset();
npmp_scheduled_emails_insert_row( array( 'target_type' => 'event', 'target_id' => 5, 'rule_key' => 'r', 'status' => 'skipped', 'send_at' => t_utc( -60 ) ) );
check( 'insert as skipped: sweep stays off', false, t_armed( 'npmp_scheduled_emails_sweep' ) );
t_reset();
$GLOBALS['wpdb']->sched = array( 7 => array( 'status' => 'sent', 'send_at' => t_utc( -86400 ) ) );
// The Update action on a sent event email.
npmp_scheduled_emails_update_row( 7, array( 'status' => 'pending', 'send_at' => t_utc( 0 ) ) );
check( 'update to pending, due now: sweep armed', true, t_armed( 'npmp_scheduled_emails_sweep' ) );
t_reset();
$GLOBALS['wpdb']->sched = array( 7 => array( 'status' => 'pending', 'send_at' => t_utc( 86400 ) ) );
npmp_scheduled_emails_update_row( 7, array( 'send_at' => t_utc( 60 ) ) );
check( 'send time moved into the window, status untouched: sweep armed after one read', true, t_armed( 'npmp_scheduled_emails_sweep' ) );
t_reset();
$GLOBALS['wpdb']->sched = array( 7 => array( 'status' => 'skipped', 'send_at' => t_utc( 86400 ) ) );
npmp_scheduled_emails_update_row( 7, array( 'send_at' => t_utc( 60 ) ) );
check( 'send time moved on a skipped row: sweep stays off', false, t_armed( 'npmp_scheduled_emails_sweep' ) );
t_reset();
$GLOBALS['wpdb']->sched = array( 7 => array( 'status' => 'sending', 'send_at' => t_utc( -60 ) ) );
npmp_scheduled_emails_update_row( 7, array( 'status' => 'sent' ) );
check( 'update to sent: no read, nothing armed', array( 0, false ), array( $GLOBALS['wpdb']->reads, t_armed( 'npmp_scheduled_emails_sweep' ) ) );

echo "The watch runs work that is due now, once, when its job wasn't armed\n";
// wp-cron.php reads the due list once, so a job the watch arms runs a pass
// later. A stand-in drain: one call is one batch, which stamps its start the
// way process_queue() does.
if ( ! class_exists( 'NPMP_Newsletter_Manager' ) ) {
	class NPMP_Newsletter_Manager { // phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound
		public static function queue_newsletter( $id ) {
			++$GLOBALS['t_queued_calls'];
			return 2;
		}
		public static function process_queue() {
			++$GLOBALS['t_drains'];
			if ( isset( $GLOBALS['t_on_drain'] ) ) {
				( $GLOBALS['t_on_drain'] )();
			}
			foreach ( $GLOBALS['wpdb']->queue as $id => $status ) {
				if ( 'pending' === $status ) {
					$GLOBALS['wpdb']->queue[ $id ] = 'sent';
					break;
				}
			}
			update_option( 'npmp_newsletter_queue_last_batch', time() );
			npmp_newsletter_queue_disarm_if_idle();
		}
	}
}
$t_sweeps = static function () {
	return count( array_filter( $GLOBALS['wpdb']->results, static function ( $sql ) {
		return false !== strpos( $sql, "status = 'pending' AND send_at <= %s ORDER BY" );
	} ) );
};
t_reset();
$GLOBALS['wpdb']->sched = array( 1 => array( 'status' => 'pending', 'send_at' => t_utc( -300 ) ) );
npmp_email_cron_arm_if_needed();
check( 'a row due 5 minutes ago, sweep not armed: the watch runs the sweep', 1, $t_sweeps() );
t_reset();
$GLOBALS['wpdb']->sched = array( 1 => array( 'status' => 'pending', 'send_at' => t_utc( -300 ) ) );
$GLOBALS['t_cron']['npmp_scheduled_emails_sweep'] = array( 'time' => 1, 'recurrence' => 'every_minute' );
npmp_email_cron_arm_if_needed();
check( 'sweep already armed: the watch leaves it to the sweep', 0, $t_sweeps() );
t_reset();
$GLOBALS['wpdb']->sched = array( 1 => array( 'status' => 'pending', 'send_at' => t_utc( 480 ) ) );
npmp_email_cron_arm_if_needed();
check( 'a row due in 8 minutes: no sweep now', 0, $t_sweeps() );
check( 'but the sweep is armed', true, t_armed( 'npmp_scheduled_emails_sweep' ) );
t_reset();
$GLOBALS['wpdb']->sched = array( 1 => array( 'status' => 'sending', 'send_at' => t_utc( -60 ), 'updated_at' => t_utc( -60 ) ) );
npmp_email_cron_arm_if_needed();
check( 'a row sending for a minute: no sweep now', 0, $t_sweeps() );
$GLOBALS['wpdb']->sched[1]['updated_at'] = t_utc( -16 * 60 );
$GLOBALS['t_cron'] = array();
npmp_email_cron_arm_if_needed();
check( 'stuck in sending 16 minutes, sweep not armed: the watch runs it', 1, $t_sweeps() );

t_reset();
$GLOBALS['wpdb']->queue = array( 1 => 'pending', 2 => 'pending' );
npmp_email_cron_arm_if_needed();
check( 'readers waiting, drain not armed: the watch runs one batch', 1, $GLOBALS['t_drains'] );
check( 'the rest gets the drain armed', true, t_armed( 'npmp_process_queued_newsletters' ) );
check( 'a minute after the batch, not now', true, abs( time() + 60 - ( $GLOBALS['t_cron']['npmp_process_queued_newsletters']['time'] ?? 0 ) ) <= 2 );
npmp_email_cron_arm_if_needed();
check( 'the next watch leaves the armed drain alone', 1, $GLOBALS['t_drains'] );
t_reset();
$GLOBALS['wpdb']->queue = array( 1 => 'pending' );
npmp_email_cron_arm_if_needed();
check( 'one reader: the watch mails it', array( 1, 'sent' ), array( $GLOBALS['t_drains'], $GLOBALS['wpdb']->queue[1] ) );
check( 'and leaves the drain off', false, t_armed( 'npmp_process_queued_newsletters' ) );
t_reset();
$GLOBALS['wpdb']->queue = array( 1 => 'pending', 2 => 'pending' );
$GLOBALS['wpdb']->sched = array( 1 => array( 'status' => 'pending', 'send_at' => t_utc( -60 ) ) );
// The sweep's queue_newsletter() armed the drain for now, in this same pass.
$GLOBALS['t_on_sweep'] = static function () {
	$GLOBALS['t_cron']['npmp_process_queued_newsletters'] = array( 'time' => time(), 'recurrence' => 'every_minute' );
};
npmp_email_cron_arm_if_needed();
unset( $GLOBALS['t_on_sweep'] );
check( 'drain armed by the sweep this pass: the watch still runs one batch', 1, $GLOBALS['t_drains'] );
check( 'and moves the drain to a minute after it', true, abs( time() + 60 - ( $GLOBALS['t_cron']['npmp_process_queued_newsletters']['time'] ?? 0 ) ) <= 2 );
t_reset();
$GLOBALS['wpdb']->queue = array( 1 => 'pending', 2 => 'pending' );
$GLOBALS['t_options']['npmp_newsletter_queue_last_batch'] = time() - 10;
npmp_email_cron_arm_if_needed();
check( 'a batch went out 10 seconds ago: the watch mails none now', 0, $GLOBALS['t_drains'] );
check( 'and arms the drain 50 seconds out', true, abs( time() + 50 - ( $GLOBALS['t_cron']['npmp_process_queued_newsletters']['time'] ?? 0 ) ) <= 2 );
t_reset();
$GLOBALS['wpdb']->queue = array( 1 => 'pending', 2 => 'pending', 3 => 'pending' );
$GLOBALS['t_options']['npmp_newsletter_queue_last_batch'] = time() - 10;
npmp_newsletter_queue_arm();
check( 'a batch 10 seconds ago: queue_newsletter() arms the drain 50 seconds out', true, abs( time() + 50 - ( $GLOBALS['t_cron']['npmp_process_queued_newsletters']['time'] ?? 0 ) ) <= 2 );
t_reset();
$GLOBALS['t_options']['npmp_newsletter_queue_last_batch'] = time() - 3600;
$GLOBALS['wpdb']->queue = array( 1 => 'pending' );
npmp_newsletter_queue_arm();
check( 'no batch for an hour: armed for now', true, abs( time() - ( $GLOBALS['t_cron']['npmp_process_queued_newsletters']['time'] ?? 0 ) ) <= 2 );

echo "Deactivation and newsletters off clear every email hook\n";
t_reset();
npmp_schedule_newsletter_cron();
npmp_newsletter_queue_arm();
npmp_scheduled_emails_arm_sweep();
npmp_clear_newsletter_cron();
check( 'watch cleared', false, t_armed( 'npmp_email_cron_watch' ) );
check( 'drain cleared', false, t_armed( 'npmp_process_queued_newsletters' ) );
check( 'sweep cleared', false, t_armed( 'npmp_scheduled_emails_sweep' ) );

echo "Turning newsletters on arms the watch and any waiting work\n";
t_reset( array( 'members' => true, 'newsletters' => true ) );
$GLOBALS['wpdb']->queue = array( 1 => 'pending', 2 => 'pending' );
npmp_handle_feature_toggle( array( 'members' => true, 'newsletters' => false ), array( 'members' => true, 'newsletters' => true ) );
check( 'watch armed', true, t_armed( 'npmp_email_cron_watch' ) );
check( 'readers queued while off: no mail inside the settings save', 0, $GLOBALS['t_drains'] );
check( 'the drain is armed for the next cron pass', true, t_armed( 'npmp_process_queued_newsletters' ) );
t_reset( array( 'members' => true, 'newsletters' => true ) );
$GLOBALS['wpdb']->sched = array( 1 => array( 'status' => 'pending', 'send_at' => t_utc( -300 ) ) );
npmp_handle_feature_toggle( array( 'members' => false, 'newsletters' => true ), array( 'members' => true, 'newsletters' => true ) );
check( 'a due scheduled email: the save runs no sweep', 0, $t_sweeps() );
check( 'it arms the sweep instead', true, t_armed( 'npmp_scheduled_emails_sweep' ) );

echo "drain_now() clears every drain event that would run too soon\n";
t_reset();
$GLOBALS['wpdb']->queue = array( 1 => 'pending', 2 => 'pending', 3 => 'pending' );
// Two early duplicates, as a site with a race in its past can carry.
$GLOBALS['t_cron']['npmp_process_queued_newsletters'] = array( 'time' => time() - 5, 'recurrence' => 'every_minute' );
$GLOBALS['t_cron_dups']['npmp_process_queued_newsletters'] = array( time() + 10 );
$GLOBALS['t_on_drain'] = static function () {
	$GLOBALS['t_cron_dups']['npmp_process_queued_newsletters'][] = time();
};
npmp_newsletter_queue_drain_now( false );
unset( $GLOBALS['t_on_drain'] );
check( 'one batch', 1, $GLOBALS['t_drains'] );
check( 'one drain event left', 1, count( t_drain_times() ) );
check( 'a minute after the batch', true, abs( time() + 60 - ( t_drain_times()[0] ?? 0 ) ) <= 2 );

echo "Two overlapping recoveries of one stuck row queue its newsletter once\n";
t_reset();
$GLOBALS['t_meta']         = array();
$GLOBALS['t_queued_calls'] = 0;
$stuck_at                  = t_utc( -20 * 60 );
$GLOBALS['wpdb']->sched    = array( 4 => array( 'status' => 'sending', 'send_at' => $stuck_at, 'updated_at' => $stuck_at ) );
$GLOBALS['wpdb']->stuck_snapshot = array( array( 'id' => 4, 'newsletter_id' => 9, 'status' => 'sending', 'updated_at' => $stuck_at ) );
npmp_scheduled_emails_recover_stuck( $GLOBALS['t_now'] );
npmp_scheduled_emails_recover_stuck( $GLOBALS['t_now'] );
check( 'queue_newsletter() ran once, not twice', 1, $GLOBALS['t_queued_calls'] );
check( 'the row reads sent', 'sent', $GLOBALS['wpdb']->sched[4]['status'] );
t_reset();
$GLOBALS['wpdb']->sched          = array( 5 => array( 'status' => 'sending', 'send_at' => $stuck_at, 'updated_at' => $stuck_at ) );
$GLOBALS['wpdb']->stuck_snapshot = array( array( 'id' => 5, 'newsletter_id' => 0, 'status' => 'sending', 'updated_at' => $stuck_at ) );
npmp_scheduled_emails_recover_stuck( $GLOBALS['t_now'] );
npmp_scheduled_emails_recover_stuck( $GLOBALS['t_now'] );
check( 'no newsletter yet: one release, not two', 1, $GLOBALS['wpdb']->released );

echo "A run that dies after its claim leaves the row for the next recovery\n";
t_reset();
$GLOBALS['t_queued_calls'] = 0;
$GLOBALS['wpdb']->sched    = array( 6 => array( 'status' => 'sending', 'send_at' => $stuck_at, 'updated_at' => $stuck_at ) );
// The dead run claimed it: updated_at moved to its now, status still sending.
$GLOBALS['wpdb']->sched[6]['updated_at'] = t_utc( 0 );
check( 'right after: not stuck long enough to take', false, npmp_scheduled_emails_due_now() );
$GLOBALS['wpdb']->sched[6]['updated_at'] = t_utc( -16 * 60 );
check( '16 minutes later the watch sees it due', true, npmp_scheduled_emails_due_now() );
$GLOBALS['wpdb']->stuck_snapshot = array( array( 'id' => 6, 'newsletter_id' => 9, 'status' => 'sending', 'updated_at' => $GLOBALS['wpdb']->sched[6]['updated_at'] ) );
npmp_scheduled_emails_recover_stuck( $GLOBALS['t_now'] );
check( 'and the next recovery takes it', array( 1, 'sent' ), array( $GLOBALS['t_queued_calls'], $GLOBALS['wpdb']->sched[6]['status'] ) );

// A stamp ahead of the clock (server time moved back) never holds the queue past one spacing.
$GLOBALS['t_options']['npmp_newsletter_queue_last_batch'] = time() + 86400;
$rig_read = npmp_newsletter_queue_last_batch();
check( 'a future stamp reads as now', true, $rig_read <= time() && $rig_read >= time() - 2 );
check( 'so the next batch is at most a minute out', true, npmp_newsletter_queue_earliest_batch() <= time() + 60 );
$GLOBALS['t_options']['npmp_newsletter_queue_last_batch'] = time() - 3600;
check( 'a past stamp reads as stored', time() - 3600, npmp_newsletter_queue_last_batch() );

printf( "\n%d passed, %d failed\n", $pass, $fail );
exit( $fail ? 1 : 0 );
