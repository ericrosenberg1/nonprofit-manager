<?php
/**
 * Two real processes play the overlapping cron runs from plord12's report
 * ("Cron reschedule event error for hook: npmp_scheduled_emails_sweep, Error
 * code: could_not_set", wordpress.org, 2026-11-29), in the order PR 113 found:
 * B reads the cron list, A moves the due sweep on, B moves it on, A takes the
 * old entry off, B takes it off. Each step calls WordPress core's own
 * wp_reschedule_event() and wp_unschedule_event() with $wp_error on, as
 * wp-cron.php does.
 *
 * Run inside a throwaway WordPress with DISABLE_WP_CRON set, from its folder:
 *   d=$(mktemp -d); export NPMP_RIG_DIR=$d
 *   wp eval-file <repo>/tests/rig/cron-guard-race.php setup
 *   wp eval-file <repo>/tests/rig/cron-guard-race.php b & wp eval-file <repo>/tests/rig/cron-guard-race.php a; wait
 *   wp eval-file <repo>/tests/rig/cron-guard-race.php check
 * Add NPMP_RIG_NO_GUARD=1 to every step to see WordPress core alone.
 */

$rig_role = isset( $args[0] ) ? (string) $args[0] : '';
$rig_dir  = (string) getenv( 'NPMP_RIG_DIR' );
$rig_hook = 'npmp_scheduled_emails_sweep';

if ( '' === $rig_dir || ! is_dir( $rig_dir ) ) {
	echo "  FAIL  set NPMP_RIG_DIR to an empty folder\n";
	exit( 1 );
}
if ( getenv( 'NPMP_RIG_NO_GUARD' ) ) {
	remove_filter( 'pre_reschedule_event', 'npmp_cron_guard_reschedule', 10 );
	remove_filter( 'pre_unschedule_event', 'npmp_cron_guard_unschedule', 10 );
}

$rig_signal = static function ( $name ) use ( $rig_dir ) {
	file_put_contents( $rig_dir . '/' . $name, '1' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Rig flag file.
};
$rig_wait   = static function ( $name ) use ( $rig_dir ) {
	for ( $i = 0; $i < 300; $i++ ) {
		if ( file_exists( $rig_dir . '/' . $name ) ) {
			return;
		}
		usleep( 100000 );
	}
	echo "  FAIL  waited 30 seconds for {$name}\n";
	exit( 1 );
};
$rig_show   = static function ( $result ) {
	return is_wp_error( $result ) ? 'WP_Error ' . $result->get_error_code() : var_export( $result, true );
};

switch ( $rig_role ) {
	case 'setup':
		wp_clear_scheduled_hook( $rig_hook );
		$rig_due = time() - 5;
		wp_schedule_event( $rig_due, 'every_minute', $rig_hook );
		file_put_contents( $rig_dir . '/due', (string) $rig_due ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Rig state.
		echo "  setup: sweep due at {$rig_due}\n";
		break;

	case 'b':
		$rig_due = (int) file_get_contents( $rig_dir . '/due' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Rig state.
		_get_cron_array(); // B reads the list, as wp-cron.php does before its first event.
		$rig_signal( 'b-read' );
		$rig_wait( 'a-rescheduled' );
		echo '  B wp_reschedule_event: ' . $rig_show( wp_reschedule_event( $rig_due, 'every_minute', $rig_hook, array(), true ) ) . "\n";
		$rig_signal( 'b-rescheduled' );
		$rig_wait( 'a-unscheduled' );
		echo '  B wp_unschedule_event: ' . $rig_show( wp_unschedule_event( $rig_due, $rig_hook, array(), true ) ) . "\n";
		break;

	case 'a':
		$rig_due = (int) file_get_contents( $rig_dir . '/due' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Rig state.
		$rig_wait( 'b-read' );
		echo '  A wp_reschedule_event: ' . $rig_show( wp_reschedule_event( $rig_due, 'every_minute', $rig_hook, array(), true ) ) . "\n";
		$rig_signal( 'a-rescheduled' );
		$rig_wait( 'b-rescheduled' );
		echo '  A wp_unschedule_event: ' . $rig_show( wp_unschedule_event( $rig_due, $rig_hook, array(), true ) ) . "\n";
		$rig_signal( 'a-unscheduled' );
		break;

	case 'check':
		$rig_times = array();
		foreach ( _get_cron_array() as $rig_ts => $rig_hooks ) {
			if ( isset( $rig_hooks[ $rig_hook ] ) ) {
				$rig_times[] = $rig_ts;
			}
		}
		$rig_due = (int) file_get_contents( $rig_dir . '/due' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Rig state.
		printf( "  check: %d sweep event(s) on the list%s\n", count( $rig_times ), $rig_times ? ', next at due + ' . ( $rig_times[0] - $rig_due ) . ' s' : '' );
		break;

	default:
		echo "  FAIL  role must be setup, a, b, or check\n";
		exit( 1 );
}
