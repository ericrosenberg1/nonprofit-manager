<?php
/**
 * Two overlapping cron runs never log "could_not_set" for an npmp_ hook
 * (includes/npmp-cron-guard.php).
 *
 * plord12 on wordpress.org, 2026-11-29: "Cron reschedule event error for hook:
 * npmp_scheduled_emails_sweep, Error code: could_not_set". Run B reads the
 * cron list, run A moves the due sweep on, and B then saves the same list A
 * saved: MySQL changes no row and update_option() returns false. Worse, B's
 * stale copy then takes the old entry off and saves a list with no sweep at
 * all.
 *
 * We port the parts of WordPress core that matter (wp_reschedule_event(),
 * wp_schedule_event(), wp_unschedule_event(), _set_cron_array(), and
 * update_option()'s two ways to return false) over one fake options row and
 * one option cache per request, then replay the race with and without the
 * guard. Rig check on a real WordPress: see the PR.
 *
 * Run: php tests/test-cron-guard.php
 */

require_once __DIR__ . '/bootstrap.php';

$GLOBALS['t_filters']  = array();
$GLOBALS['t_guard_on'] = true;
$GLOBALS['t_db_cron']  = serialize( array( 'version' => 2 ) );
$GLOBALS['t_shared']   = false; // True plays a persistent object cache.
$GLOBALS['t_cache']    = array();
$GLOBALS['t_req']      = 'A';
$GLOBALS['t_now']      = 1800000000;

function add_filter( $hook, $cb, $priority = 10, $args = 1 ) {
	$GLOBALS['t_filters'][ $hook ][] = array( $cb, $args );
}
function apply_filters( $hook, $value, ...$args ) {
	if ( ! $GLOBALS['t_guard_on'] ) {
		return $value;
	}
	foreach ( $GLOBALS['t_filters'][ $hook ] ?? array() as $f ) {
		$value = call_user_func_array( $f[0], array_slice( array_merge( array( $value ), $args ), 0, $f[1] ) );
	}
	return $value;
}
function maybe_serialize( $data ) {
	return ( is_array( $data ) || is_object( $data ) ) ? serialize( $data ) : $data;
}
function t_cache_slot() {
	return $GLOBALS['t_shared'] ? 'shared' : $GLOBALS['t_req'];
}
function get_option( $name, $default = false ) {
	$slot = t_cache_slot();
	if ( ! isset( $GLOBALS['t_cache'][ $slot ] ) ) {
		$GLOBALS['t_cache'][ $slot ] = $GLOBALS['t_db_cron'];
	}
	return unserialize( $GLOBALS['t_cache'][ $slot ] );
}
/** update_option(): false when the value matches the cached copy, or when MySQL changes 0 rows. */
function update_option( $name, $value, $autoload = null ) {
	$old = get_option( $name );
	if ( serialize( $value ) === serialize( $old ) ) {
		return false;
	}
	if ( serialize( $value ) === $GLOBALS['t_db_cron'] ) {
		return false;
	}
	$GLOBALS['t_db_cron']                     = serialize( $value );
	$GLOBALS['t_cache'][ t_cache_slot() ] = $GLOBALS['t_db_cron'];
	return true;
}
function wp_cache_delete( $key, $group = '' ) {
	unset( $GLOBALS['t_cache'][ t_cache_slot() ] );
	return true;
}
function _get_cron_array() {
	$crons = get_option( 'cron' );
	unset( $crons['version'] );
	return $crons;
}

class T_Wpdb {
	public $options = 'wp_options';
	public $reads   = 0;
	public function prepare( $sql, ...$args ) {
		return $sql;
	}
	public function get_var( $sql ) {
		++$this->reads;
		return $GLOBALS['t_db_cron'];
	}
}
$GLOBALS['wpdb'] = new T_Wpdb();

// WordPress core, trimmed to the cron paths wp-cron.php takes.
function t_set_cron_array( $crons ) {
	$crons['version'] = 2;
	return update_option( 'cron', $crons, true ) ? true : 'could_not_set';
}
function t_reschedule( $timestamp, $hook, $args = array() ) {
	$event = (object) array(
		'hook'      => $hook,
		'timestamp' => $timestamp,
		'schedule'  => 'every_minute',
		'args'      => $args,
		'interval'  => 60,
	);
	$pre   = apply_filters( 'pre_reschedule_event', null, $event, true );
	if ( null !== $pre ) {
		return $pre;
	}
	$now  = $GLOBALS['t_now'];
	$next = $timestamp >= $now ? $now + 60 : $now + ( 60 - ( ( $now - $timestamp ) % 60 ) );
	return t_schedule( $next, $hook, $args );
}
function t_schedule( $timestamp, $hook, $args = array() ) {
	$crons = _get_cron_array();
	$crons[ $timestamp ][ $hook ][ md5( serialize( $args ) ) ] = array(
		'schedule' => 'every_minute',
		'args'     => $args,
		'interval' => 60,
	);
	uksort( $crons, 'strnatcasecmp' );
	return t_set_cron_array( $crons );
}
function t_unschedule( $timestamp, $hook, $args = array() ) {
	$pre = apply_filters( 'pre_unschedule_event', null, $timestamp, $hook, $args, true );
	if ( null !== $pre ) {
		return $pre;
	}
	$crons = _get_cron_array();
	$key   = md5( serialize( $args ) );
	unset( $crons[ $timestamp ][ $hook ][ $key ] );
	if ( empty( $crons[ $timestamp ][ $hook ] ) ) {
		unset( $crons[ $timestamp ][ $hook ] );
	}
	if ( empty( $crons[ $timestamp ] ) ) {
		unset( $crons[ $timestamp ] );
	}
	return t_set_cron_array( $crons );
}
/** Every time the hook sits on the list in the database. */
function t_db_times( $hook ) {
	$times = array();
	foreach ( unserialize( $GLOBALS['t_db_cron'] ) as $ts => $hooks ) {
		if ( is_array( $hooks ) && isset( $hooks[ $hook ] ) ) {
			$times[] = $ts;
		}
	}
	return $times;
}
/** Fresh site: the sweep due 5 seconds ago, every request cache empty. */
function t_reset( $shared = false ) {
	$GLOBALS['t_db_cron'] = serialize( array( 'version' => 2 ) );
	$GLOBALS['t_cache']   = array();
	$GLOBALS['t_shared']  = $shared;
	$GLOBALS['t_req']     = 'setup';
	$GLOBALS['t_guard_on'] = false;
	t_schedule( $GLOBALS['t_now'] - 5, 'npmp_scheduled_emails_sweep' );
	$GLOBALS['t_cache']   = array();
	$GLOBALS['t_guard_on'] = true;
}
/**
 * The overlap PR 113 reproduced on WordPress 7.1.5: B reads the list, A
 * moves the sweep on, B moves it on, A takes the old entry off, B takes it off.
 */
function t_race( $guard, $shared = false, $hook = 'npmp_scheduled_emails_sweep' ) {
	t_reset( $shared );
	if ( 'npmp_scheduled_emails_sweep' !== $hook ) {
		$GLOBALS['t_guard_on'] = false;
		t_unschedule( $GLOBALS['t_now'] - 5, 'npmp_scheduled_emails_sweep' );
		t_schedule( $GLOBALS['t_now'] - 5, $hook );
		$GLOBALS['t_cache'] = array();
	}
	$GLOBALS['t_guard_on'] = $guard;
	$due                   = $GLOBALS['t_now'] - 5;
	$GLOBALS['t_req']      = 'B';
	get_option( 'cron' );
	$GLOBALS['t_req'] = 'A';
	$a1               = t_reschedule( $due, $hook );
	$GLOBALS['t_req'] = 'B';
	$b1               = t_reschedule( $due, $hook );
	$GLOBALS['t_req'] = 'A';
	$a2               = t_unschedule( $due, $hook );
	$GLOBALS['t_req'] = 'B';
	$b2               = t_unschedule( $due, $hook );
	$GLOBALS['t_guard_on'] = true;
	return array( $a1, $b1, $a2, $b2, t_db_times( $hook ) );
}

require_once dirname( __DIR__ ) . '/includes/npmp-cron-guard.php';

$next = $GLOBALS['t_now'] + 55;

echo "Without the guard, WordPress core alone\n";
$r = t_race( false );
check( 'run B logs could_not_set on the reschedule', 'could_not_set', $r[1] );
check( 'and its stale copy saves a list with no sweep', array(), $r[4] );
$r = t_race( false, true );
check( 'shared object cache: run B logs could_not_set too', 'could_not_set', $r[1] );
check( 'and its unschedule logs could_not_set', 'could_not_set', $r[3] );

echo "\nWith the guard, per-request option cache\n";
$r = t_race( true );
check( 'run A moves the sweep on', true, $r[0] );
check( 'run B gets true, no could_not_set', true, $r[1] );
check( 'run A takes the old entry off', true, $r[2] );
check( 'run B gets true for the entry already gone', true, $r[3] );
check( 'one sweep left, a minute after the old one', array( $next ), $r[4] );

echo "\nWith the guard, shared object cache\n";
$r = t_race( true, true );
check( 'run B gets true on the reschedule', true, $r[1] );
check( 'and on the unschedule', true, $r[3] );
check( 'one sweep left', array( $next ), $r[4] );

echo "\nEvery npmp_ hook, the watch and the drain included\n";
foreach ( array( 'npmp_email_cron_watch', 'npmp_process_queued_newsletters' ) as $hook ) {
	$r = t_race( true, false, $hook );
	check( $hook . ': no could_not_set', array( true, true, true, true ), array_slice( $r, 0, 4 ) );
	check( $hook . ': one event left', array( $next ), $r[4] );
}

echo "\nOne cron run alone goes through WordPress as before\n";
t_reset();
$GLOBALS['t_req'] = 'A';
$event            = (object) array(
	'hook'      => 'npmp_scheduled_emails_sweep',
	'timestamp' => $GLOBALS['t_now'] - 5,
	'args'      => array(),
);
check( 'the guard hands the reschedule back to WordPress', null, npmp_cron_guard_reschedule( null, $event ) );
check( 'WordPress moves the sweep on', true, t_reschedule( $GLOBALS['t_now'] - 5, 'npmp_scheduled_emails_sweep' ) );
check( 'the guard hands the unschedule back too', null, npmp_cron_guard_unschedule( null, $GLOBALS['t_now'] - 5, 'npmp_scheduled_emails_sweep', array() ) );
check( 'WordPress takes the old entry off', true, t_unschedule( $GLOBALS['t_now'] - 5, 'npmp_scheduled_emails_sweep' ) );
check( 'one sweep left', array( $next ), t_db_times( 'npmp_scheduled_emails_sweep' ) );
$GLOBALS['wpdb']->reads = 0;
$GLOBALS['t_cache']     = array( 'A' => $GLOBALS['t_db_cron'] );
npmp_cron_guard_fresh_list();
check( 'a current copy costs one read and keeps the cache', array( 1, true ), array( $GLOBALS['wpdb']->reads, isset( $GLOBALS['t_cache']['A'] ) ) );

echo "\nA job that cleared itself in another run stays cleared\n";
t_reset();
$GLOBALS['t_req'] = 'B';
get_option( 'cron' );
$GLOBALS['t_req'] = 'A';
t_unschedule( $GLOBALS['t_now'] - 5, 'npmp_scheduled_emails_sweep' ); // A's idle run cleared the sweep.
$GLOBALS['t_req'] = 'B';
check( 'run B adds nothing back', true, t_reschedule( $GLOBALS['t_now'] - 5, 'npmp_scheduled_emails_sweep' ) );
check( 'and gets true taking off what is gone', true, t_unschedule( $GLOBALS['t_now'] - 5, 'npmp_scheduled_emails_sweep' ) );
check( 'no sweep on the list', array(), t_db_times( 'npmp_scheduled_emails_sweep' ) );

echo "\nOther hooks and other filters\n";
$other = (object) array(
	'hook'      => 'wp_version_check',
	'timestamp' => 1,
	'args'      => array(),
);
check( 'a core hook passes through', null, npmp_cron_guard_reschedule( null, $other ) );
check( 'a core unschedule passes through', null, npmp_cron_guard_unschedule( null, 1, 'wp_version_check', array() ) );
check( 'an earlier filter\'s answer wins', 'x', npmp_cron_guard_reschedule( 'x', $event ) );
check( 'on unschedule too', false, npmp_cron_guard_unschedule( false, 1, 'npmp_scheduled_emails_sweep', array() ) );
check( 'a Pro hook counts', true, npmp_cron_guard_applies( 'npmp_check_membership_expiry' ) );
check( 'a lookalike prefix does not', false, npmp_cron_guard_applies( 'npm_thing' ) );

printf( "\n%d passed, %d failed\n", $pass, $fail );
exit( $fail ? 1 : 0 );
