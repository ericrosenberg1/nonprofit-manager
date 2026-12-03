<?php
/**
 * Keep two overlapping cron runs from logging "could_not_set" for our jobs.
 *
 * wp-cron.php moves each due recurring event to its next time
 * (wp_reschedule_event()), takes the old entry off (wp_unschedule_event()),
 * then runs the callback. Two cron runs overlap on many sites: a system cron
 * job plus page-load cron, or a run that outlives WordPress's 60-second lock.
 * Both runs then handle the same due event. The second run works from the
 * cron list it read when it started, writes the list the first run already
 * saved, MySQL changes no row, update_option() returns false, and WordPress
 * logs "Cron reschedule event error for hook: npmp_scheduled_emails_sweep,
 * Error code: could_not_set" (plord12 on wordpress.org, 2026-11-29). No email
 * goes missing, since every job claims its rows, but site owners see the line.
 *
 * In 2026.11.32 we run the email jobs only while they have work, which makes
 * the overlap rarer, but the 5-minute watch and an armed job still meet it.
 * So for every npmp_ hook we read the cron list from the database first and
 * skip the write when another run already did it: the event already sits at
 * a later time or is gone, or the entry to remove is already off the list.
 * Otherwise WordPress writes as usual, from the fresh list, so a stale copy
 * can't put back an entry another run removed.
 *
 * @package NonprofitManager
 */

defined( 'ABSPATH' ) || exit;

/**
 * Whether we guard this cron hook. Every hook free and Pro schedule starts
 * with npmp_.
 *
 * @param mixed $hook Hook name.
 * @return bool
 */
function npmp_cron_guard_applies( $hook ) {
	return is_string( $hook ) && 0 === strpos( $hook, 'npmp_' );
}

/**
 * Bring this request's copy of the cron list up to what the database holds.
 *
 * WordPress keeps the list in the option cache, read once per request. When
 * the row in the database differs, we drop the cached copy and let
 * get_option() read it again. We never write a cached value, so a stale copy
 * of another option can't reach a shared object cache.
 *
 * @return array The cron list as the database holds it.
 */
function npmp_cron_guard_fresh_list() {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Read past this request's option cache on purpose: another cron run may have saved the list since we read it.
	$raw = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", 'cron' ) );
	if ( null !== $raw && maybe_serialize( get_option( 'cron' ) ) !== $raw ) {
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'cron', 'options' );
	}
	$crons = _get_cron_array();
	return is_array( $crons ) ? $crons : array();
}

/**
 * Before WordPress moves one of our recurring events to its next time.
 *
 * @param null|bool|WP_Error $pre   Value another filter returned, null when none did.
 * @param object             $event Event: hook, timestamp, schedule, args, interval.
 * @return null|bool|WP_Error True when another run already moved or removed the event.
 */
function npmp_cron_guard_reschedule( $pre, $event ) {
	if ( null !== $pre || ! is_object( $event ) || ! isset( $event->hook, $event->timestamp ) || ! npmp_cron_guard_applies( $event->hook ) ) {
		return $pre;
	}
	$crons = npmp_cron_guard_fresh_list();
	$key   = md5( serialize( isset( $event->args ) ? $event->args : array() ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Same key WordPress uses for cron args.
	$when  = (int) $event->timestamp;

	if ( ! isset( $crons[ $when ][ $event->hook ][ $key ] ) ) {
		// Another run took this entry off: it moved the event on, or the job
		// cleared itself with nothing to send. Either way we add nothing.
		return true;
	}
	foreach ( $crons as $timestamp => $hooks ) {
		if ( (int) $timestamp > $when && isset( $hooks[ $event->hook ][ $key ] ) ) {
			// Another run already moved the event on, so a second copy would
			// only run the job twice as often.
			return true;
		}
	}
	return $pre;
}
add_filter( 'pre_reschedule_event', 'npmp_cron_guard_reschedule', 10, 2 );

/**
 * Before WordPress takes one of our events off the cron list.
 *
 * @param null|bool|WP_Error $pre       Value another filter returned, null when none did.
 * @param int                $timestamp Event time.
 * @param string             $hook      Hook name.
 * @param array              $args      Event args.
 * @return null|bool|WP_Error True when the entry is already off the list.
 */
function npmp_cron_guard_unschedule( $pre, $timestamp, $hook, $args ) {
	if ( null !== $pre || ! npmp_cron_guard_applies( $hook ) ) {
		return $pre;
	}
	$crons = npmp_cron_guard_fresh_list();
	$key   = md5( serialize( is_array( $args ) ? $args : array() ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Same key WordPress uses for cron args.
	if ( ! isset( $crons[ (int) $timestamp ][ $hook ][ $key ] ) ) {
		return true;
	}
	return $pre;
}
add_filter( 'pre_unschedule_event', 'npmp_cron_guard_unschedule', 10, 4 );
