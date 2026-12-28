<?php
/**
 * File path: includes/npmp-event-repeat.php
 *
 * Repeating events. Every date is its own npmp_event post, so calendars,
 * lists, the iCal feed, event emails, and Pro's groups treat each one like
 * an event someone typed in by hand.
 *
 * A person picks a pattern in the event editor's Repeat box. We keep the
 * choice on the event (`_npmp_repeat`) and make the later dates the first
 * time we save the event as published or scheduled. After that the pattern
 * is locked: the box lists the dates and offers "add more dates", "change
 * the later dates too", and "move later dates to Trash".
 *
 * Post meta:
 * - `_npmp_repeat`              The choice, on an event with no later dates yet.
 * - `_npmp_series_id`           Shared by every date.
 * - `_npmp_series_rule`         array( freq, anchor ), on every date.
 * - `_npmp_series_slot`         Y-m-d the pattern gave this date. One live event per slot.
 * - `_npmp_series_copy`         1 on every date but the first. No "new event" email, social share, or digest line.
 * - `_npmp_series_making`       On a copy only while we make it.
 * - `_npmp_series_todo`         On the source event: slots still to make.
 * - `_npmp_series_apply_todo`   On the source event: dates still to change.
 *
 * @package NonprofitManager
 */

defined( 'ABSPATH' ) || exit;

// Most dates one series may have, counting the first. "Add more dates"
// counts only the dates still to come, so a weekly series can go on for years.
define( 'NPMP_EVENT_REPEAT_MAX', 60 );
define( 'NPMP_EVENT_REPEAT_DEFAULT', 12 );

/* =========================================================================
 * Dates (pure)
 * ====================================================================== */

/**
 * The patterns, in menu order.
 *
 * @return string[]
 */
function npmp_event_repeat_freqs() {
	return array( 'weekly', 'biweekly', 'monthly_date', 'monthly_weekday', 'monthly_last', 'yearly' );
}

/**
 * Split a Y-m-d day into year, month, and day.
 *
 * @param string $day Y-m-d.
 * @return int[]|null Null for a day that doesn't exist.
 */
function npmp_event_repeat_parse_day( $day ) {
	if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', (string) $day, $m ) || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
		return null;
	}
	return array( (int) $m[1], (int) $m[2], (int) $m[3] );
}

/**
 * Move a day by whole days. We do day math in UTC, where no day is 23 or 25
 * hours long.
 *
 * @param string $day    Y-m-d.
 * @param int    $offset Days.
 * @return string Y-m-d, or ''.
 */
function npmp_event_repeat_shift_day( $day, $offset ) {
	$p = npmp_event_repeat_parse_day( $day );
	return $p ? gmdate( 'Y-m-d', gmmktime( 0, 0, 0, $p[1], $p[2] + (int) $offset, $p[0] ) ) : '';
}

/**
 * Whether a day falls in the last seven days of its month.
 *
 * @param string $day Y-m-d.
 * @return bool
 */
function npmp_event_repeat_in_last_week( $day ) {
	$p = npmp_event_repeat_parse_day( $day );
	return $p && $p[2] > (int) gmdate( 't', gmmktime( 0, 0, 0, $p[1], 1, $p[0] ) ) - 7;
}

/**
 * The pattern's nth date, counted from the first one (0).
 *
 * We count every date from the first, never from the one before, so a
 * meeting on the 31st comes back on the 31st after a short month.
 *
 * @param string $anchor First date, Y-m-d.
 * @param string $freq   Pattern.
 * @param int    $n      Which one.
 * @return string Y-m-d, or '' when that month or year has no such day.
 */
function npmp_event_repeat_nth( $anchor, $freq, $n ) {
	$p = npmp_event_repeat_parse_day( $anchor );
	$n = (int) $n;
	if ( ! $p || $n < 0 ) {
		return '';
	}
	if ( 0 === $n ) {
		return (string) $anchor;
	}
	list( $y, $m, $d ) = $p;

	if ( 'weekly' === $freq || 'biweekly' === $freq ) {
		return npmp_event_repeat_shift_day( $anchor, $n * ( 'weekly' === $freq ? 7 : 14 ) );
	}
	if ( 'yearly' === $freq ) {
		return checkdate( $m, $d, $y + $n ) ? sprintf( '%04d-%02d-%02d', $y + $n, $m, $d ) : '';
	}

	$months = ( $y * 12 ) + ( $m - 1 ) + $n;
	$year   = intdiv( $months, 12 );
	$month  = ( $months % 12 ) + 1;
	$first  = gmmktime( 0, 0, 0, $month, 1, $year );
	$length = (int) gmdate( 't', $first );

	if ( 'monthly_date' === $freq ) {
		return $d <= $length ? sprintf( '%04d-%02d-%02d', $year, $month, $d ) : '';
	}
	if ( 'monthly_weekday' === $freq || 'monthly_last' === $freq ) {
		$weekday = (int) gmdate( 'w', gmmktime( 0, 0, 0, $m, $d, $y ) );
		$day     = 1 + ( ( $weekday - (int) gmdate( 'w', $first ) + 7 ) % 7 );
		if ( 'monthly_weekday' === $freq ) {
			$day += 7 * intdiv( $d - 1, 7 );
			return $day <= $length ? sprintf( '%04d-%02d-%02d', $year, $month, $day ) : '';
		}
		while ( $day + 7 <= $length ) {
			$day += 7;
		}
		return sprintf( '%04d-%02d-%02d', $year, $month, $day );
	}
	return '';
}

/**
 * The pattern's dates after a given day.
 *
 * @param string $anchor First date, Y-m-d.
 * @param string $freq   Pattern.
 * @param string $after  Only dates after this day. '' starts with the first date.
 * @param int    $count  Most dates to return.
 * @param string $until  Last day allowed, or ''.
 * @return string[] Y-m-d, oldest first.
 */
function npmp_event_repeat_slots( $anchor, $freq, $after = '', $count = NPMP_EVENT_REPEAT_MAX, $until = '' ) {
	$count = min( (int) $count, NPMP_EVENT_REPEAT_MAX );
	if ( $count < 1 || ! npmp_event_repeat_parse_day( $anchor ) || ! in_array( $freq, npmp_event_repeat_freqs(), true ) ) {
		return array();
	}
	$out = array();
	// 5,000 steps is 96 years of weeks, far past any real series, and stops a
	// loop that finds nothing.
	for ( $n = 0; $n < 5000 && count( $out ) < $count; $n++ ) {
		$day = npmp_event_repeat_nth( $anchor, $freq, $n );
		if ( '' === $day ) {
			continue;
		}
		if ( strlen( $day ) > 10 || ( '' !== (string) $until && $day > $until ) ) {
			break;
		}
		if ( '' === (string) $after || $day > $after ) {
			$out[] = $day;
		}
	}
	return $out;
}

/**
 * Start and end for another day: same wall-clock times, same number of days.
 *
 * Times stay as the person typed them, so a 7 pm meeting is at 7 pm on both
 * sides of a clock change.
 *
 * @param string $start "Y-m-d H:i:s" in site time.
 * @param string $end   Same, or ''.
 * @param string $day   Y-m-d to move to.
 * @return string[]|null array( start, end ), or null when the start isn't a date.
 */
function npmp_event_repeat_move( $start, $end, $day ) {
	$from = substr( (string) $start, 0, 10 );
	$p    = npmp_event_repeat_parse_day( $from );
	$q    = npmp_event_repeat_parse_day( $day );
	if ( ! $p || ! $q ) {
		return null;
	}
	$time    = preg_match( '/^.{10}[ T](\d{2}:\d{2})(:\d{2})?/', (string) $start, $m ) ? $m[1] . ( $m[2] ?? ':00' ) : '00:00:00';
	$new_end = '';
	$end_day = substr( (string) $end, 0, 10 );
	$e       = npmp_event_repeat_parse_day( $end_day );
	if ( $e ) {
		$days     = (int) round( ( gmmktime( 0, 0, 0, $e[1], $e[2], $e[0] ) - gmmktime( 0, 0, 0, $p[1], $p[2], $p[0] ) ) / 86400 );
		$end_time = preg_match( '/^.{10}[ T](\d{2}:\d{2})(:\d{2})?/', (string) $end, $m ) ? $m[1] . ( $m[2] ?? ':00' ) : '23:59:00';
		$new_end  = npmp_event_repeat_shift_day( $day, $days ) . ' ' . $end_time;
	}
	return array( $day . ' ' . $time, $new_end );
}

/**
 * Clean a pattern choice from the form or the database.
 *
 * @param mixed $in freq, ends (count or until), count, until.
 * @return array|null Null for "Does not repeat".
 */
function npmp_event_repeat_clean_choice( $in ) {
	$in   = is_array( $in ) ? $in : array();
	$freq = isset( $in['freq'] ) && is_scalar( $in['freq'] ) ? (string) $in['freq'] : '';
	if ( ! in_array( $freq, npmp_event_repeat_freqs(), true ) ) {
		return null;
	}
	$count = isset( $in['count'] ) && is_numeric( $in['count'] ) ? (int) $in['count'] : NPMP_EVENT_REPEAT_DEFAULT;
	$until = isset( $in['until'] ) && is_scalar( $in['until'] ) && npmp_event_repeat_parse_day( (string) $in['until'] ) ? (string) $in['until'] : '';
	return array(
		'freq'  => $freq,
		'ends'  => 'until' === ( $in['ends'] ?? '' ) && '' !== $until ? 'until' : 'count',
		'count' => max( 2, min( NPMP_EVENT_REPEAT_MAX, $count ) ),
		'until' => $until,
	);
}

/**
 * Every date a choice gives, the first included.
 *
 * @param string $anchor First date, Y-m-d.
 * @param array  $choice From npmp_event_repeat_clean_choice().
 * @return string[]
 */
function npmp_event_repeat_choice_slots( $anchor, $choice ) {
	return 'until' === $choice['ends']
		? npmp_event_repeat_slots( $anchor, $choice['freq'], '', NPMP_EVENT_REPEAT_MAX, $choice['until'] )
		: npmp_event_repeat_slots( $anchor, $choice['freq'], '', $choice['count'] );
}

/**
 * The pattern we keep for a first date. "Last Monday" needs a date in the
 * month's last week. When someone moved the date after they picked it, we
 * use the date's own place in the month.
 *
 * @param string $freq   Pattern.
 * @param string $anchor First date, Y-m-d.
 * @return string
 */
function npmp_event_repeat_fit_freq( $freq, $anchor ) {
	return 'monthly_last' === $freq && ! npmp_event_repeat_in_last_week( $anchor ) ? 'monthly_weekday' : $freq;
}

/* =========================================================================
 * Words
 * ====================================================================== */

/**
 * Menu words. The weekday patterns have a %s for the weekday, and the date
 * pattern has a %d for the day of the month. The editor script uses the same
 * list to redo the labels when the start date changes.
 *
 * @return array
 */
function npmp_event_repeat_words() {
	return array(
		'weekly'          => __( 'Every week', 'nonprofit-manager' ),
		'biweekly'        => __( 'Every 2 weeks', 'nonprofit-manager' ),
		'yearly'          => __( 'Every year', 'nonprofit-manager' ),
		'monthly_date'    => __( 'Every month on the same date', 'nonprofit-manager' ),
		'monthly_weekday' => __( 'Every month on the same weekday', 'nonprofit-manager' ),
		'monthly_last'    => __( 'Every month on the last such weekday', 'nonprofit-manager' ),
		/* translators: %d: day of the month, 1 to 31. */
		'date'            => __( 'Monthly, on day %d', 'nonprofit-manager' ),
		'nth'             => array(
			/* translators: %s: weekday, such as Monday. */
			__( 'Monthly, first %s', 'nonprofit-manager' ),
			/* translators: %s: weekday, such as Monday. */
			__( 'Monthly, second %s', 'nonprofit-manager' ),
			/* translators: %s: weekday, such as Monday. */
			__( 'Monthly, third %s', 'nonprofit-manager' ),
			/* translators: %s: weekday, such as Monday. */
			__( 'Monthly, fourth %s', 'nonprofit-manager' ),
			/* translators: %s: weekday, such as Monday. */
			__( 'Monthly, fifth %s', 'nonprofit-manager' ),
		),
		/* translators: %s: weekday, such as Monday. */
		'last'            => __( 'Monthly, last %s', 'nonprofit-manager' ),
	);
}

/**
 * Weekday names from Sunday, in the reader's language.
 *
 * @return string[]
 */
function npmp_event_repeat_weekdays() {
	global $wp_locale;
	$out = array();
	for ( $i = 0; $i < 7; $i++ ) {
		$out[] = is_object( $wp_locale ) ? $wp_locale->get_weekday( $i ) : gmdate( 'l', gmmktime( 0, 0, 0, 1, 4 + $i, 1970 ) );
	}
	return $out;
}

/**
 * A pattern in words: "Monthly, first Monday". Short, or the block editor
 * sidebar cuts the weekday off.
 *
 * @param string $freq   Pattern.
 * @param string $anchor First date, Y-m-d, or '' when there's none yet.
 * @return string
 */
function npmp_event_repeat_label( $freq, $anchor = '' ) {
	$words = npmp_event_repeat_words();
	$p     = npmp_event_repeat_parse_day( $anchor );
	if ( $p && 0 === strpos( $freq, 'monthly_' ) ) {
		if ( 'monthly_date' === $freq ) {
			return sprintf( $words['date'], $p[2] );
		}
		$weekdays = npmp_event_repeat_weekdays();
		$weekday  = $weekdays[ (int) gmdate( 'w', gmmktime( 0, 0, 0, $p[1], $p[2], $p[0] ) ) ];
		return sprintf( 'monthly_last' === $freq ? $words['last'] : $words['nth'][ intdiv( $p[2] - 1, 7 ) ], $weekday );
	}
	return isset( $words[ $freq ] ) && is_string( $words[ $freq ] ) ? $words[ $freq ] : '';
}

/* =========================================================================
 * Reading a series
 * ====================================================================== */

/**
 * The series an event belongs to, or ''.
 *
 * @param int $event_id Event ID.
 * @return string
 */
function npmp_event_repeat_series_id( $event_id ) {
	return (string) get_post_meta( (int) $event_id, '_npmp_series_id', true );
}

/**
 * Whether we made this event as a later date of a repeating one. The "new
 * event" email, the social share on publish, and the weekly digest skip
 * these, since the first date already had its turn.
 *
 * @param int $event_id Event ID.
 * @return bool
 */
function npmp_event_repeat_is_copy( $event_id ) {
	return (bool) get_post_meta( (int) $event_id, '_npmp_series_copy', true );
}

/**
 * An event's start and end as saved.
 *
 * @param int $event_id Event ID.
 * @return string[] array( start, end ).
 */
function npmp_event_repeat_times( $event_id ) {
	$details = npmp_get_event_details( (int) $event_id, true );
	return array( (string) $details['start'], (string) $details['end'] );
}

/**
 * Every date of a series that isn't in the Trash, oldest first.
 *
 * @param string $series_id Series.
 * @return array[] Each: id, start, slot, status.
 */
function npmp_event_repeat_dates( $series_id ) {
	if ( '' === (string) $series_id ) {
		return array();
	}
	$posts = get_posts(
		array(
			'post_type'              => 'npmp_event',
			'post_status'            => array( 'publish', 'future', 'draft', 'pending', 'private' ),
			'posts_per_page'         => -1,
			'no_found_rows'          => true,
			'update_post_term_cache' => false,
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Indexed key, one series.
			'meta_key'               => '_npmp_series_id',
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Indexed key, one series.
			'meta_value'             => (string) $series_id,
		)
	);
	$out = array();
	foreach ( $posts as $post ) {
		$times = npmp_event_repeat_times( $post->ID );
		$out[] = array(
			'id'     => (int) $post->ID,
			'start'  => $times[0],
			'slot'   => (string) get_post_meta( $post->ID, '_npmp_series_slot', true ),
			'status' => (string) $post->post_status,
		);
	}
	usort(
		$out,
		static function ( $a, $b ) {
			return array( $a['start'], $a['id'] ) <=> array( $b['start'], $b['id'] );
		}
	);
	return $out;
}

/**
 * The dates a bulk action may touch: after this event, and still to come.
 *
 * @param int    $event_id Event ID.
 * @param array  $dates    From npmp_event_repeat_dates().
 * @param string $now      Site time, "Y-m-d H:i:s".
 * @return int[] Event IDs.
 */
function npmp_event_repeat_later_ids( $event_id, $dates, $now ) {
	$start = '';
	foreach ( $dates as $date ) {
		if ( (int) $event_id === $date['id'] ) {
			$start = $date['start'];
		}
	}
	$out = array();
	foreach ( $dates as $date ) {
		if ( (int) $event_id !== $date['id'] && '' !== $start && $date['start'] > $start && $date['start'] > $now ) {
			$out[] = $date['id'];
		}
	}
	return $out;
}

/**
 * How many later dates this site has published, so 12 dates of one meeting
 * don't count as 12 events someone set up.
 *
 * @return int
 */
function npmp_event_repeat_count_copies() {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- One count, only until the site's first milestone.
	return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = '_npmp_series_copy' AND p.post_type = 'npmp_event' AND p.post_status = 'publish'" );
}

/* =========================================================================
 * Copying
 * ====================================================================== */

/**
 * Whether an event setting goes along to the other dates.
 *
 * Every `_npmp_` setting does, Pro's included, except the record of what
 * already happened to one post: emails and shares sent, emails someone
 * skipped, where an import found it, a cancelled date, and our own series
 * notes. Start and end are worked out for each date.
 *
 * @param string $key Meta key.
 * @return bool
 */
function npmp_event_repeat_copies_key( $key ) {
	$key  = (string) $key;
	$copy = in_array( $key, array( '_thumbnail_id', '_wp_page_template' ), true );
	if ( 0 === strpos( $key, '_npmp_' ) ) {
		$copy = ! in_array(
			$key,
			array(
				'_npmp_event_start',
				'_npmp_event_end',
				'_npmp_event_date',
				'_npmp_event_status',
				'_npmp_event_cancelled',
				'_npmp_notification_sent',
				'_npmp_shared_on',
				'_npmp_share_results',
				'_npmp_sched_email_skips',
				'_npmp_sched_email_updates',
				'_npmp_repeat',
			),
			true
		) && ! preg_match( '/^_npmp_(import|tec|series)_/', $key );
	}
	/**
	 * Filter whether one meta key goes from an event to its other dates.
	 *
	 * @param bool   $copy True to copy.
	 * @param string $key  Meta key.
	 */
	return (bool) apply_filters( 'npmp_event_repeat_copies_key', $copy, $key );
}

/**
 * The settings to copy from an event.
 *
 * @param int $event_id Event ID.
 * @return array Key => value.
 */
function npmp_event_repeat_settings( $event_id ) {
	$out = array();
	foreach ( (array) get_post_meta( (int) $event_id ) as $key => $values ) {
		if ( npmp_event_repeat_copies_key( $key ) && is_array( $values ) && isset( $values[0] ) ) {
			$out[ $key ] = maybe_unserialize( $values[0] );
		}
	}
	return $out;
}

/**
 * Give an event the same categories, tags, and Pro groups as another.
 *
 * Without Pro, WordPress doesn't know the group taxonomy. We still copy the
 * links, since a group's meeting with no group on it would email everyone.
 *
 * @param int $from Source event.
 * @param int $to   Target event.
 * @return void
 */
function npmp_event_repeat_copy_terms( $from, $to ) {
	global $wpdb;
	/**
	 * Filter the taxonomies that go from an event to its other dates.
	 *
	 * @param string[] $taxonomies Taxonomy names.
	 */
	$taxonomies = (array) apply_filters( 'npmp_event_repeat_taxonomies', array( 'npmp_event_category', 'npmp_event_tag', 'npmp_group' ) );
	foreach ( $taxonomies as $taxonomy ) {
		if ( taxonomy_exists( $taxonomy ) ) {
			$terms = wp_get_object_terms( (int) $from, $taxonomy, array( 'fields' => 'ids' ) );
			if ( is_array( $terms ) ) {
				wp_set_object_terms( (int) $to, array_map( 'intval', $terms ), $taxonomy, false );
			}
			continue;
		}
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- WordPress has no API for a taxonomy nobody registered.
		$want = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT tr.term_taxonomy_id FROM {$wpdb->term_relationships} tr INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id WHERE tr.object_id = %d AND tt.taxonomy = %s", (int) $from, $taxonomy ) ) );
		$have = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT tr.term_taxonomy_id FROM {$wpdb->term_relationships} tr INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id WHERE tr.object_id = %d AND tt.taxonomy = %s", (int) $to, $taxonomy ) ) );
		foreach ( array_diff( $want, $have ) as $tt_id ) {
			$wpdb->insert( $wpdb->term_relationships, array( 'object_id' => (int) $to, 'term_taxonomy_id' => $tt_id ), array( '%d', '%d' ) );
		}
		foreach ( array_diff( $have, $want ) as $tt_id ) {
			$wpdb->delete( $wpdb->term_relationships, array( 'object_id' => (int) $to, 'term_taxonomy_id' => $tt_id ), array( '%d', '%d' ) );
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
	}
}

/**
 * Run a write to other dates with this request's form out of the way.
 *
 * Every box on the event editor saves on save_post from $_POST. Each copy we
 * write fires save_post too, and the person's nonce is good for it, so with
 * the form in place each box would save this event's start date onto every
 * copy. We also hold the content filters: we copy text WordPress already
 * cleaned for its author, and a cron run has no user, so WordPress would
 * strip an admin's embed from every later date.
 *
 * @param callable $callback Writes.
 * @return mixed What the callback returns.
 */
function npmp_event_repeat_quietly( $callback ) {
	// phpcs:disable WordPress.Security.NonceVerification -- Set aside and put back, never read.
	$post    = $_POST;
	$request = $_REQUEST;
	$kses    = false !== has_filter( 'content_save_pre', 'wp_filter_post_kses' );
	$_POST   = array();
	$_REQUEST = array();
	if ( $kses ) {
		kses_remove_filters();
	}
	npmp_event_repeat_busy( true );
	add_filter( 'pre_schedule_event', 'npmp_event_repeat_fresh_cron', 1 );
	wp_defer_term_counting( true );
	try {
		return $callback();
	} finally {
		wp_defer_term_counting( false );
		remove_filter( 'pre_schedule_event', 'npmp_event_repeat_fresh_cron', 1 );
		npmp_event_repeat_busy( false );
		if ( $kses ) {
			kses_init_filters();
		}
		$_POST    = $post;
		$_REQUEST = $request;
	}
	// phpcs:enable WordPress.Security.NonceVerification
}

/**
 * Whether this request is writing other dates right now.
 *
 * @param bool|null $set New state, or null to read.
 * @return bool
 */
function npmp_event_repeat_busy( $set = null ) {
	static $busy = false;
	if ( null !== $set ) {
		$busy = (bool) $set;
	}
	return $busy;
}

/**
 * Whether this request has run long enough. Cron picks up what's left.
 *
 * @return bool
 */
function npmp_event_repeat_out_of_time() {
	static $started = 0;
	if ( ! $started ) {
		$started = microtime( true );
	}
	$limit  = (int) ini_get( 'max_execution_time' );
	$budget = $limit > 0 ? min( 15, max( 3, $limit / 2 ) ) : 15;
	/**
	 * Filter how many seconds one request spends on later dates before we
	 * leave the rest to WP-Cron.
	 *
	 * @param float $budget Seconds.
	 */
	return microtime( true ) - $started >= (float) apply_filters( 'npmp_event_repeat_seconds', $budget );
}

/**
 * Make one later date.
 *
 * We write the copy as a draft with its settings and terms, then publish it,
 * so everything that runs on publish (event emails, Pro's group rules, other
 * plugins) sees the finished event.
 *
 * @param WP_Post $source    Event to copy.
 * @param string  $slot      Y-m-d for the copy.
 * @param string  $series_id Series.
 * @param array   $rule      freq and anchor.
 * @return int New event ID, or 0.
 */
function npmp_event_repeat_insert_copy( $source, $slot, $series_id, $rule ) {
	$times = npmp_event_repeat_times( $source->ID );
	$moved = npmp_event_repeat_move( $times[0], $times[1], $slot );
	if ( ! $moved ) {
		return 0;
	}
	$meta                         = npmp_event_repeat_settings( $source->ID );
	$meta['_npmp_event_start']    = $moved[0];
	$meta['_npmp_series_id']      = $series_id;
	$meta['_npmp_series_rule']    = $rule;
	$meta['_npmp_series_slot']    = $slot;
	$meta['_npmp_series_copy']    = '1';
	$meta['_npmp_series_making']  = '1';
	if ( '' !== $moved[1] ) {
		$meta['_npmp_event_end'] = $moved[1];
	}
	// The ActivityPub plugin sends every new post to the site's followers.
	// This is its own "Do not federate" choice, so followers hear about the
	// first date only, and the owner can switch any date back in its editor.
	if ( defined( 'ACTIVITYPUB_CONTENT_VISIBILITY_LOCAL' ) ) {
		$meta['activitypub_content_visibility'] = ACTIVITYPUB_CONTENT_VISIBILITY_LOCAL;
	}

	$base = '' !== $source->post_name ? $source->post_name : sanitize_title( $source->post_title );
	$id   = wp_insert_post(
		wp_slash(
			array(
				'post_type'      => 'npmp_event',
				'post_status'    => 'draft',
				'post_title'     => $source->post_title,
				'post_content'   => $source->post_content,
				'post_excerpt'   => $source->post_excerpt,
				'post_author'    => (int) $source->post_author,
				'post_date'      => $source->post_date,
				'post_date_gmt'  => $source->post_date_gmt,
				'post_password'  => $source->post_password,
				'comment_status' => $source->comment_status,
				'ping_status'    => $source->ping_status,
				// The date in the address keeps each one readable, and saves
				// WordPress from trying meeting-2, meeting-3, and on up.
				'post_name'      => _truncate_post_slug( (string) preg_replace( '/-\d{4}-\d{2}-\d{2}(-\d+)?$/', '', $base ), 189 ) . '-' . $slot,
				'meta_input'     => $meta,
			)
		),
		true
	);
	if ( is_wp_error( $id ) || ! $id ) {
		return 0;
	}
	npmp_event_repeat_finish_copy( (int) $id, $source );
	return (int) $id;
}

/**
 * Give a new copy its terms and the source's status. We also call this for a
 * copy a dead request left half made.
 *
 * @param int     $id     Copy.
 * @param WP_Post $source Event we copied.
 * @return void
 */
function npmp_event_repeat_finish_copy( $id, $source ) {
	npmp_event_repeat_copy_terms( $source->ID, $id );
	/**
	 * Fires when a later date has its text, settings, and terms, right
	 * before we publish it. Set another plugin's "don't announce this post"
	 * meta here.
	 *
	 * @param int $id        New event ID.
	 * @param int $source_id Event we copied.
	 */
	do_action( 'npmp_event_repeat_before_publish', $id, (int) $source->ID );
	if ( 'draft' === get_post_status( $id ) ) {
		wp_update_post(
			array(
				'ID'            => $id,
				'post_status'   => $source->post_status,
				'post_date'     => $source->post_date,
				'post_date_gmt' => $source->post_date_gmt,
				'edit_date'     => true,
			)
		);
	}
	delete_post_meta( $id, '_npmp_series_making' );
}

/**
 * Copy an edit onto another date. The date keeps its day, status, author,
 * and web address.
 *
 * @param WP_Post $source Event someone edited.
 * @param int     $id     Date to change.
 * @return void
 */
function npmp_event_repeat_change_copy( $source, $id ) {
	$settings = npmp_event_repeat_settings( $source->ID );
	foreach ( array_keys( (array) get_post_meta( $id ) ) as $key ) {
		if ( ! array_key_exists( $key, $settings ) && npmp_event_repeat_copies_key( $key ) ) {
			delete_post_meta( $id, $key );
		}
	}
	foreach ( $settings as $key => $value ) {
		update_post_meta( $id, $key, wp_slash( $value ) );
	}
	$times = npmp_event_repeat_times( $source->ID );
	$own   = npmp_event_repeat_times( $id );
	$moved = npmp_event_repeat_move( $times[0], $times[1], substr( $own[0], 0, 10 ) );
	if ( $moved ) {
		update_post_meta( $id, '_npmp_event_start', $moved[0] );
		if ( '' !== $moved[1] ) {
			update_post_meta( $id, '_npmp_event_end', $moved[1] );
		} else {
			delete_post_meta( $id, '_npmp_event_end' );
		}
	}
	npmp_event_repeat_copy_terms( $source->ID, $id );
	// Last, since the event emails update on save_post.
	wp_update_post(
		wp_slash(
			array(
				'ID'             => $id,
				'post_title'     => $source->post_title,
				'post_content'   => $source->post_content,
				'post_excerpt'   => $source->post_excerpt,
				'post_password'  => $source->post_password,
				'comment_status' => $source->comment_status,
				'ping_status'    => $source->ping_status,
			)
		)
	);
}

/* =========================================================================
 * The work: make dates, change dates
 * ====================================================================== */

/**
 * Take the series lock, run a callback, and let go. Two requests can save
 * one event at the same moment (a double click, the block editor's second
 * request), and only one of them may make dates.
 *
 * @param string   $series_id Series.
 * @param callable $callback  Work.
 * @return mixed The callback's answer, or null when another request has the lock.
 */
function npmp_event_repeat_with_lock( $series_id, $callback ) {
	$name = 'event_repeat_' . $series_id;
	if ( ! npmp_mail_queue_lock( $name, 300 ) ) {
		return null;
	}
	try {
		return $callback( $name );
	} finally {
		npmp_mail_queue_unlock( $name );
	}
}

/**
 * Read WordPress's cron list fresh before someone writes it.
 *
 * WordPress reads the list once per request and saves the whole list back.
 * On a double-clicked Publish, the request that makes the dates read its
 * copy before the other one scheduled the "new event" email, and its next
 * write dropped that email from the list (rig, tests/rig/event-repeat.php).
 *
 * @param mixed $pre Passed through, for the pre_schedule_event filter.
 * @return mixed
 */
function npmp_event_repeat_fresh_cron( $pre = null ) {
	npmp_cron_guard_fresh_list();
	return $pre;
}

/**
 * Take our cron job for an event off the list.
 *
 * @param int $event_id Event ID.
 * @return void
 */
function npmp_event_repeat_stop_resume( $event_id ) {
	npmp_event_repeat_fresh_cron();
	wp_clear_scheduled_hook( 'npmp_event_repeat_resume', array( (int) $event_id ) );
}

/**
 * Ask WP-Cron to finish an event's dates.
 *
 * @param int $event_id Event ID.
 * @param int $seconds  How soon.
 * @return void
 */
function npmp_event_repeat_resume_in( $event_id, $seconds ) {
	npmp_event_repeat_stop_resume( $event_id );
	wp_schedule_single_event( time() + (int) $seconds, 'npmp_event_repeat_resume', array( (int) $event_id ) );
}

/**
 * Turn an event's saved choice into dates, once. Safe to call any number of
 * times.
 *
 * @param int $event_id Event ID.
 * @return void
 */
function npmp_event_repeat_create( $event_id ) {
	$event_id = (int) $event_id;
	$post     = get_post( $event_id );
	if ( ! $post || 'npmp_event' !== $post->post_type || ! in_array( $post->post_status, array( 'publish', 'future' ), true ) ) {
		return;
	}
	// The same for every request that saves this event, so they share a lock.
	$series_id = npmp_event_repeat_series_id( $event_id );
	$series_id = '' !== $series_id ? $series_id : $event_id . '-' . substr( md5( home_url( '/' ) ), 0, 8 );
	npmp_event_repeat_with_lock(
		$series_id,
		static function ( $lock ) use ( $event_id, $series_id ) {
			// Another request may have finished since this one read the event.
			clean_post_cache( $event_id );
			if ( '' === npmp_event_repeat_series_id( $event_id ) ) {
				$choice = npmp_event_repeat_clean_choice( get_post_meta( $event_id, '_npmp_repeat', true ) );
				$times  = npmp_event_repeat_times( $event_id );
				$anchor = substr( $times[0], 0, 10 );
				if ( ! $choice || ! npmp_event_repeat_parse_day( $anchor ) ) {
					return;
				}
				$choice['freq'] = npmp_event_repeat_fit_freq( $choice['freq'], $anchor );
				$slots          = array_slice( npmp_event_repeat_choice_slots( $anchor, $choice ), 1 );
				if ( ! $slots ) {
					return;
				}
				// The to-do list first and the series ID last: a request that
				// dies in between starts over from the choice.
				update_post_meta( $event_id, '_npmp_series_todo', $slots );
				update_post_meta( $event_id, '_npmp_series_rule', array( 'freq' => $choice['freq'], 'anchor' => $anchor ) );
				update_post_meta( $event_id, '_npmp_series_slot', $anchor );
				update_post_meta( $event_id, '_npmp_series_id', $series_id );
			}
			delete_post_meta( $event_id, '_npmp_repeat' );
			npmp_event_repeat_work( $event_id, $lock );
		}
	);
}

/**
 * Do an event's to-do lists. Call with the series lock held.
 *
 * @param int    $event_id Source event.
 * @param string $lock     Lock name, kept fresh as we go.
 * @return void
 */
function npmp_event_repeat_work( $event_id, $lock ) {
	$slots = array_filter( (array) get_post_meta( $event_id, '_npmp_series_todo', true ) );
	$ids   = array_filter( (array) get_post_meta( $event_id, '_npmp_series_apply_todo', true ) );
	if ( ! $slots && ! $ids ) {
		npmp_event_repeat_stop_resume( $event_id );
		return;
	}
	// If this request dies partway, cron finishes once the lock goes stale.
	npmp_event_repeat_resume_in( $event_id, 330 );

	$done = npmp_event_repeat_quietly(
		static function () use ( $event_id, $lock, $slots, $ids ) {
			$source    = get_post( $event_id );
			$series_id = npmp_event_repeat_series_id( $event_id );
			$rule      = (array) get_post_meta( $event_id, '_npmp_series_rule', true );
			if ( ! $source || '' === $series_id ) {
				return true;
			}
			$have = array();
			foreach ( $slots ? npmp_event_repeat_dates( $series_id ) : array() as $date ) {
				$have[ $date['slot'] ] = $date['id'];
			}
			foreach ( $slots as $i => $slot ) {
				if ( npmp_event_repeat_out_of_time() || ! npmp_mail_queue_lock_refresh( $lock ) ) {
					return false;
				}
				if ( ! isset( $have[ $slot ] ) ) {
					$have[ $slot ] = npmp_event_repeat_insert_copy( $source, $slot, $series_id, $rule );
				} elseif ( get_post_meta( $have[ $slot ], '_npmp_series_making', true ) ) {
					npmp_event_repeat_finish_copy( $have[ $slot ], $source );
				}
				unset( $slots[ $i ] );
			}
			delete_post_meta( $event_id, '_npmp_series_todo' );
			foreach ( $ids as $i => $id ) {
				if ( npmp_event_repeat_out_of_time() || ! npmp_mail_queue_lock_refresh( $lock ) ) {
					update_post_meta( $event_id, '_npmp_series_apply_todo', array_values( $ids ) );
					return false;
				}
				if ( 'npmp_event' === get_post_type( $id ) && 'trash' !== get_post_status( $id ) && npmp_event_repeat_series_id( $id ) === $series_id ) {
					npmp_event_repeat_change_copy( $source, (int) $id );
				}
				unset( $ids[ $i ] );
			}
			delete_post_meta( $event_id, '_npmp_series_apply_todo' );
			return true;
		}
	);
	if ( $done ) {
		npmp_event_repeat_stop_resume( $event_id );
	} else {
		npmp_event_repeat_resume_in( $event_id, 5 );
	}
}

/**
 * Cron: finish what a request left.
 *
 * @param int $event_id Event ID.
 * @return void
 */
function npmp_event_repeat_resume( $event_id ) {
	npmp_event_repeat_create( (int) $event_id );
}
add_action( 'npmp_event_repeat_resume', 'npmp_event_repeat_resume' );

/**
 * Copy an event's edit to its later dates.
 *
 * @param int $event_id Event ID.
 * @return void
 */
function npmp_event_repeat_apply_later( $event_id ) {
	$series_id = npmp_event_repeat_series_id( $event_id );
	$later     = array_values(
		array_filter(
			npmp_event_repeat_later_ids( $event_id, npmp_event_repeat_dates( $series_id ), current_time( 'mysql' ) ),
			static function ( $id ) {
				return current_user_can( 'edit_post', $id );
			}
		)
	);
	if ( ! $later ) {
		return;
	}
	update_post_meta( $event_id, '_npmp_series_apply_todo', $later );
	$ran = npmp_event_repeat_with_lock(
		$series_id,
		static function ( $lock ) use ( $event_id ) {
			npmp_event_repeat_work( $event_id, $lock );
			return true;
		}
	);
	if ( ! $ran ) {
		npmp_event_repeat_resume_in( $event_id, 30 );
	}
}

/**
 * Add dates to the end of a series, copied from this event as saved.
 *
 * @param int $event_id Event ID.
 * @param int $count    How many.
 * @return int|WP_Error Dates planned.
 */
function npmp_event_repeat_add( $event_id, $count ) {
	$event_id  = (int) $event_id;
	$series_id = npmp_event_repeat_series_id( $event_id );
	$post      = get_post( $event_id );
	if ( '' === $series_id || ! $post ) {
		return new WP_Error( 'npmp_repeat', __( 'This event doesn\'t repeat yet.', 'nonprofit-manager' ) );
	}
	if ( ! in_array( $post->post_status, array( 'publish', 'future' ), true ) ) {
		return new WP_Error( 'npmp_repeat', __( 'Publish this event first, then add more dates.', 'nonprofit-manager' ) );
	}
	$added = npmp_event_repeat_with_lock(
		$series_id,
		static function ( $lock ) use ( $event_id, $series_id, $count ) {
			clean_post_cache( $event_id );
			if ( array_filter( (array) get_post_meta( $event_id, '_npmp_series_todo', true ) ) ) {
				return new WP_Error( 'npmp_repeat', __( 'We\'re still adding this event\'s dates. Try again in a minute.', 'nonprofit-manager' ) );
			}
			$rule  = (array) get_post_meta( $event_id, '_npmp_series_rule', true );
			$dates = npmp_event_repeat_dates( $series_id );
			$last  = '';
			$ahead = 0;
			$now   = current_time( 'mysql' );
			foreach ( $dates as $date ) {
				$last   = max( $last, $date['slot'] );
				$ahead += $date['start'] > $now ? 1 : 0;
			}
			$room = NPMP_EVENT_REPEAT_MAX - $ahead;
			if ( $room < 1 ) {
				/* translators: %d: the most dates allowed, 60. */
				return new WP_Error( 'npmp_repeat', sprintf( __( 'You already have %d dates to come, the most one event can have. You can add more as they pass.', 'nonprofit-manager' ), NPMP_EVENT_REPEAT_MAX ) );
			}
			$slots = npmp_event_repeat_slots( (string) ( $rule['anchor'] ?? '' ), (string) ( $rule['freq'] ?? '' ), $last, min( $room, max( 1, (int) $count ) ) );
			if ( ! $slots ) {
				return new WP_Error( 'npmp_repeat', __( 'We couldn\'t work out the next dates for this event.', 'nonprofit-manager' ) );
			}
			update_post_meta( $event_id, '_npmp_series_todo', $slots );
			npmp_event_repeat_work( $event_id, $lock );
			return count( $slots );
		}
	);
	return null === $added ? new WP_Error( 'npmp_repeat', __( 'We\'re still adding this event\'s dates. Try again in a minute.', 'nonprofit-manager' ) ) : $added;
}

/**
 * Move the later dates to the Trash. Never deletes: on a site that turned
 * the Trash off, wp_trash_post() deletes for good, so we stop there.
 *
 * @param int $event_id Event ID.
 * @return array|WP_Error moved and kept counts.
 */
function npmp_event_repeat_trash_later( $event_id ) {
	if ( ! EMPTY_TRASH_DAYS ) {
		return new WP_Error( 'npmp_repeat', __( 'Your site has the Trash turned off, so WordPress would delete these dates for good. We left them alone. You can delete them from the Events list.', 'nonprofit-manager' ) );
	}
	$moved = 0;
	$kept  = 0;
	foreach ( npmp_event_repeat_later_ids( $event_id, npmp_event_repeat_dates( npmp_event_repeat_series_id( $event_id ) ), current_time( 'mysql' ) ) as $id ) {
		if ( npmp_event_repeat_out_of_time() || ! current_user_can( 'delete_post', $id ) || ! wp_trash_post( $id ) ) {
			++$kept;
			continue;
		}
		++$moved;
	}
	return array(
		'moved' => $moved,
		'kept'  => $kept,
	);
}

/* =========================================================================
 * Saving
 * ====================================================================== */

/**
 * Whether this request sent the event's Repeat box, from someone who may
 * edit the event.
 *
 * @param int $event_id Event ID.
 * @return bool
 */
function npmp_event_repeat_box_sent( $event_id ) {
	return isset( $_POST['npmp_event_repeat_nonce'] )
		&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['npmp_event_repeat_nonce'] ) ), 'npmp_event_repeat_save_' . (int) $event_id )
		&& current_user_can( 'edit_post', (int) $event_id );
}

/**
 * Save the choice with the event's other boxes.
 *
 * @param int $event_id Event ID.
 * @return void
 */
function npmp_event_repeat_save_box( $event_id ) {
	if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || npmp_event_repeat_busy() || ! npmp_event_repeat_box_sent( $event_id ) ) {
		return;
	}
	// The pattern is locked once the dates exist.
	if ( ! isset( $_POST['npmp_repeat'] ) || '' !== npmp_event_repeat_series_id( $event_id ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked in npmp_event_repeat_box_sent().
		return;
	}
	$choice = npmp_event_repeat_clean_choice( map_deep( wp_unslash( (array) $_POST['npmp_repeat'] ), 'sanitize_text_field' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce checked in npmp_event_repeat_box_sent(), and map_deep() sanitizes every field.
	if ( $choice ) {
		update_post_meta( $event_id, '_npmp_repeat', $choice );
	} else {
		delete_post_meta( $event_id, '_npmp_repeat' );
	}
}
add_action( 'save_post_npmp_event', 'npmp_event_repeat_save_box', 12 );

/**
 * After WordPress and every box saved the event: make its dates, or copy the
 * edit to the later ones.
 *
 * The block editor saves twice, first the event over REST and then the boxes.
 * In the first request the boxes still have their old values, a start date
 * included, so we wait for the second. An app that publishes over REST never
 * sends it, and cron makes the dates 2 minutes later.
 *
 * @param int     $event_id Post ID.
 * @param WP_Post $post     Post.
 * @return void
 */
function npmp_event_repeat_after_save( $event_id, $post ) {
	if ( ! $post instanceof WP_Post || 'npmp_event' !== $post->post_type || npmp_event_repeat_busy() || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) ) {
		return;
	}
	if ( '' !== npmp_event_repeat_series_id( $event_id ) ) {
		if ( ! empty( $_POST['npmp_repeat_apply'] ) && npmp_event_repeat_box_sent( $event_id ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked in npmp_event_repeat_box_sent().
			npmp_event_repeat_apply_later( (int) $event_id );
		} elseif ( get_post_meta( $event_id, '_npmp_series_todo', true ) ) {
			npmp_event_repeat_create( (int) $event_id );
		}
		return;
	}
	if ( ! in_array( $post->post_status, array( 'publish', 'future' ), true ) || ! get_post_meta( $event_id, '_npmp_repeat', true ) ) {
		return;
	}
	if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
		npmp_event_repeat_resume_in( (int) $event_id, 120 );
		return;
	}
	npmp_event_repeat_create( (int) $event_id );
}
add_action( 'wp_after_insert_post', 'npmp_event_repeat_after_save', 20, 2 );

/**
 * Never send a later date's event email the moment we make the date.
 *
 * With "send it right away when I save late" on, 12 weekly dates and an email
 * 4 weeks ahead would put 4 emails in every inbox at once. A later date whose
 * send time already passed skips that email, whatever the site's late rule.
 *
 * @param string $mode     'send_if', 'skip', or 'send'.
 * @param int    $event_id Event ID.
 * @return string
 */
function npmp_event_repeat_late_mode( $mode, $event_id ) {
	return npmp_event_repeat_is_copy( $event_id ) ? 'skip' : $mode;
}
add_filter( 'npmp_scheduled_emails_late_mode', 'npmp_event_repeat_late_mode', 10, 2 );

/* =========================================================================
 * The Repeat box
 * ====================================================================== */

/**
 * Add the box, under Event Details.
 *
 * @return void
 */
function npmp_event_repeat_add_box() {
	add_meta_box( 'npmp-event-repeat', __( 'Repeat', 'nonprofit-manager' ), 'npmp_event_repeat_render_box', 'npmp_event', 'side', 'high' );
}
add_action( 'add_meta_boxes_npmp_event', 'npmp_event_repeat_add_box', 15 );

/**
 * Print the box.
 *
 * @param WP_Post $post Event.
 * @return void
 */
function npmp_event_repeat_render_box( $post ) {
	wp_nonce_field( 'npmp_event_repeat_save_' . $post->ID, 'npmp_event_repeat_nonce' );
	echo '<div class="npmp-repeat" data-event="' . esc_attr( (string) $post->ID ) . '" data-nonce="' . esc_attr( wp_create_nonce( 'npmp_event_repeat_' . $post->ID ) ) . '">';
	npmp_event_repeat_render_fields( $post );
	echo '</div><p class="npmp-repeat-message" role="status" aria-live="polite"></p>';
}

/**
 * The part of the box that changes after a save.
 *
 * @param WP_Post $post Event.
 * @return void
 */
function npmp_event_repeat_render_fields( $post ) {
	if ( '' === npmp_event_repeat_series_id( $post->ID ) ) {
		npmp_event_repeat_render_choice( $post );
	} else {
		npmp_event_repeat_render_series( $post );
	}
}

/**
 * The pattern fields, for an event with no later dates yet.
 *
 * @param WP_Post $post Event.
 * @return void
 */
function npmp_event_repeat_render_choice( $post ) {
	$saved  = npmp_event_repeat_clean_choice( get_post_meta( $post->ID, '_npmp_repeat', true ) );
	$times  = npmp_event_repeat_times( $post->ID );
	$anchor = substr( $times[0], 0, 10 );
	$last   = npmp_event_repeat_in_last_week( $anchor );
	$freq   = $saved ? npmp_event_repeat_fit_freq( $saved['freq'], $anchor ) : '';
	$ends   = $saved ? $saved['ends'] : 'count';

	echo '<p><label for="npmp-repeat-freq"><strong>' . esc_html__( 'Repeats', 'nonprofit-manager' ) . '</strong></label><br>';
	echo '<select id="npmp-repeat-freq" name="npmp_repeat[freq]" class="widefat">';
	echo '<option value="">' . esc_html__( 'Does not repeat', 'nonprofit-manager' ) . '</option>';
	foreach ( npmp_event_repeat_freqs() as $value ) {
		echo '<option value="' . esc_attr( $value ) . '"' . selected( $freq, $value, false ) . ( 'monthly_last' === $value && ! $last ? ' hidden disabled' : '' ) . '>' . esc_html( npmp_event_repeat_label( $value, $anchor ) ) . '</option>';
	}
	echo '</select></p>';

	echo '<div class="npmp-repeat-more"' . ( $freq ? '' : ' hidden' ) . '>';
	echo '<fieldset class="npmp-repeat-ends"><legend><strong>' . esc_html__( 'Ends', 'nonprofit-manager' ) . '</strong></legend>';
	echo '<p><input type="radio" id="npmp-repeat-ends-count" name="npmp_repeat[ends]" value="count"' . checked( $ends, 'count', false ) . '> <label for="npmp-repeat-ends-count">' . esc_html__( 'After', 'nonprofit-manager' ) . '</label> ';
	echo '<input type="number" id="npmp-repeat-count" name="npmp_repeat[count]" min="2" max="' . esc_attr( (string) NPMP_EVENT_REPEAT_MAX ) . '" value="' . esc_attr( (string) ( $saved ? $saved['count'] : NPMP_EVENT_REPEAT_DEFAULT ) ) . '" aria-label="' . esc_attr__( 'Number of dates, this one included', 'nonprofit-manager' ) . '"> ' . esc_html__( 'dates in total', 'nonprofit-manager' ) . '</p>';
	echo '<p><input type="radio" id="npmp-repeat-ends-until" name="npmp_repeat[ends]" value="until"' . checked( $ends, 'until', false ) . '> <label for="npmp-repeat-ends-until">' . esc_html__( 'On', 'nonprofit-manager' ) . '</label> ';
	echo '<input type="date" id="npmp-repeat-until" name="npmp_repeat[until]" value="' . esc_attr( $saved ? $saved['until'] : '' ) . '" aria-label="' . esc_attr__( 'Last day this event can repeat', 'nonprofit-manager' ) . '"></p>';
	echo '</fieldset>';

	if ( $freq && in_array( $post->post_status, array( 'publish', 'future' ), true ) ) {
		$note = '' === $anchor
			? __( 'Add a start date, and we\'ll make the other dates when you save.', 'nonprofit-manager' )
			: ( count( npmp_event_repeat_choice_slots( $anchor, $saved ) ) < 2 ? __( 'You picked an end date before the second date, so this event has only one date. Pick a later end date and save again.', 'nonprofit-manager' ) : __( 'We\'re adding the other dates. Reload this page in a minute.', 'nonprofit-manager' ) );
		echo '<p class="npmp-repeat-note">' . esc_html( $note ) . '</p>';
	}
	echo '<p class="description">' . esc_html(
		sprintf(
			/* translators: %d: the most dates allowed, 60. */
			__( 'When you publish, you get an event for each date, up to %d. Your members get the usual event emails for each one. You can edit any date by itself later.', 'nonprofit-manager' ),
			NPMP_EVENT_REPEAT_MAX
		)
	) . '</p>';
	echo '<p class="description">' . esc_html__( 'We skip a month or year without that day, such as the 31st, February 29, or a fifth Monday.', 'nonprofit-manager' ) . '</p>';
	echo '</div>';
}

/**
 * The dates and the bulk actions, for an event in a series.
 *
 * @param WP_Post $post Event.
 * @return void
 */
function npmp_event_repeat_render_series( $post ) {
	$dates    = npmp_event_repeat_dates( npmp_event_repeat_series_id( $post->ID ) );
	$rule     = (array) get_post_meta( $post->ID, '_npmp_series_rule', true );
	$later    = npmp_event_repeat_later_ids( $post->ID, $dates, current_time( 'mysql' ) );
	$position = array_search( (int) $post->ID, array_column( $dates, 'id' ), true );
	$format   = (string) get_option( 'date_format' );

	echo '<p>';
	if ( false !== $position ) {
		/* translators: 1: this date's place, 2: how many dates. */
		echo '<strong>' . esc_html( sprintf( __( 'Date %1$d of %2$d', 'nonprofit-manager' ), $position + 1, count( $dates ) ) ) . '</strong><br>';
	}
	echo esc_html( npmp_event_repeat_label( (string) ( $rule['freq'] ?? '' ), (string) ( $rule['anchor'] ?? '' ) ) ) . '</p>';

	if ( array_filter( (array) get_post_meta( $post->ID, '_npmp_series_todo', true ) ) || array_filter( (array) get_post_meta( $post->ID, '_npmp_series_apply_todo', true ) ) ) {
		echo '<p class="npmp-repeat-note">' . esc_html__( 'We\'re still working on the other dates. Reload this page in a minute.', 'nonprofit-manager' ) . '</p>';
	}

	echo '<ol class="npmp-repeat-dates" tabindex="0" aria-label="' . esc_attr__( 'Dates of this event', 'nonprofit-manager' ) . '">';
	foreach ( $dates as $date ) {
		$ts    = npmp_event_datetime_to_timestamp( $date['start'] );
		$label = $ts ? wp_date( $format, $ts ) : __( 'No date', 'nonprofit-manager' );
		$state = 'publish' === $date['status'] ? '' : get_post_status_object( $date['status'] );
		$state = $state ? ' (' . $state->label . ')' : '';
		echo '<li>';
		if ( $date['id'] === (int) $post->ID ) {
			echo '<strong aria-current="true">' . esc_html( $label ) . '</strong>';
		} elseif ( current_user_can( 'edit_post', $date['id'] ) ) {
			echo '<a href="' . esc_url( (string) get_edit_post_link( $date['id'], 'raw' ) ) . '">' . esc_html( $label ) . '</a>';
		} else {
			echo esc_html( $label );
		}
		echo esc_html( $state ) . '</li>';
	}
	echo '</ol>';

	$n = count( $later );
	if ( $n ) {
		echo '<p><label><input type="checkbox" name="npmp_repeat_apply" value="1"> ';
		/* translators: %d: number of later dates. */
		echo '<strong>' . esc_html( sprintf( _n( 'Also change the %d later date', 'Also change the %d later dates', $n, 'nonprofit-manager' ), $n ) ) . '</strong></label></p>';
		echo '<p class="description">' . esc_html__( 'Leave this empty and you change only this date. Tick it before you save, and we copy this event\'s title, text, picture, times, place, links, categories, tags, groups, and email settings to every later date. Each one keeps its own day. Past dates stay as they are.', 'nonprofit-manager' ) . '</p>';
	}

	if ( in_array( $post->post_status, array( 'publish', 'future' ), true ) ) {
		echo '<p><label for="npmp-repeat-add"><strong>' . esc_html__( 'Add more dates', 'nonprofit-manager' ) . '</strong></label><br>';
		echo '<input type="number" id="npmp-repeat-add" min="1" max="' . esc_attr( (string) NPMP_EVENT_REPEAT_MAX ) . '" value="' . esc_attr( (string) NPMP_EVENT_REPEAT_DEFAULT ) . '"> ';
		echo '<button type="button" class="button npmp-repeat-op" data-op="add">' . esc_html__( 'Add dates', 'nonprofit-manager' ) . '</button></p>';
		echo '<p class="description">' . esc_html__( 'We copy this event\'s last saved version.', 'nonprofit-manager' ) . '</p>';
	}
	if ( $n ) {
		/* translators: %d: number of later dates. */
		$confirm = sprintf( _n( 'Move the %d later date to the Trash? You can restore it from there.', 'Move the %d later dates to the Trash? You can restore them from there.', $n, 'nonprofit-manager' ), $n );
		echo '<p><button type="button" class="button-link button-link-delete npmp-repeat-op" data-op="trash" data-confirm="' . esc_attr( $confirm ) . '">' . esc_html__( 'Move later dates to Trash', 'nonprofit-manager' ) . '</button></p>';
	}
	echo '<p class="description">' . esc_html__( 'You can\'t change how this event repeats. To use another pattern, move the later dates to the Trash and set up a new event.', 'nonprofit-manager' ) . '</p>';
}

/**
 * AJAX: the box after a save (status), more dates (add), and the Trash.
 *
 * @return void
 */
function npmp_event_repeat_ajax() {
	$event_id = isset( $_POST['event_id'] ) ? absint( $_POST['event_id'] ) : 0;
	$nonce    = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
	$op       = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
	if ( ! $event_id || ! wp_verify_nonce( $nonce, 'npmp_event_repeat_' . $event_id ) || 'npmp_event' !== get_post_type( $event_id ) || ! current_user_can( 'edit_post', $event_id ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied', 'nonprofit-manager' ) ) );
	}

	$message = '';
	if ( 'add' === $op ) {
		$type = get_post_type_object( 'npmp_event' );
		if ( ! current_user_can( $type->cap->publish_posts ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied', 'nonprofit-manager' ) ) );
		}
		$added = npmp_event_repeat_add( $event_id, isset( $_POST['count'] ) ? absint( $_POST['count'] ) : 0 );
		if ( is_wp_error( $added ) ) {
			wp_send_json_error( array( 'message' => $added->get_error_message() ) );
		}
		/* translators: %d: number of dates. */
		$message = sprintf( _n( 'You added %d date.', 'You added %d dates.', $added, 'nonprofit-manager' ), $added );
	} elseif ( 'trash' === $op ) {
		$result = npmp_event_repeat_trash_later( $event_id );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		/* translators: %d: number of dates. */
		$message = sprintf( _n( 'You moved %d date to the Trash.', 'You moved %d dates to the Trash.', $result['moved'], 'nonprofit-manager' ), $result['moved'] );
		if ( $result['kept'] ) {
			/* translators: %d: number of dates. */
			$message .= ' ' . sprintf( _n( 'We couldn\'t move %d date. Try again, or ask someone who can delete it.', 'We couldn\'t move %d dates. Try again, or ask someone who can delete them.', $result['kept'], 'nonprofit-manager' ), $result['kept'] );
		}
	} elseif ( 'status' !== $op ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied', 'nonprofit-manager' ) ) );
	}

	ob_start();
	npmp_event_repeat_render_fields( get_post( $event_id ) );
	wp_send_json_success(
		array(
			'message' => $message,
			'html'    => (string) ob_get_clean(),
		)
	);
}
add_action( 'wp_ajax_npmp_event_repeat', 'npmp_event_repeat_ajax' );

/**
 * Load the box's script and styles on the event editor.
 *
 * @param string $hook_suffix Admin page.
 * @return void
 */
function npmp_event_repeat_enqueue( $hook_suffix ) {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! in_array( $hook_suffix, array( 'post.php', 'post-new.php' ), true ) || ! $screen || 'npmp_event' !== $screen->post_type ) {
		return;
	}
	npmp_admin_enqueue_css( 'npmp-event-repeat', 'assets/css/npmp-event-repeat.css' );
	$rel = 'assets/js/npmp-event-repeat.js';
	wp_enqueue_script( 'npmp-event-repeat', plugins_url( $rel, __DIR__ ), array( 'jquery' ), npmp_get_asset_version( $rel ), true );
	wp_localize_script(
		'npmp-event-repeat',
		'npmpEventRepeat',
		array(
			'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
			'words'    => npmp_event_repeat_words(),
			'weekdays' => npmp_event_repeat_weekdays(),
			'working'  => __( 'Working…', 'nonprofit-manager' ),
			'failed'   => __( 'That didn\'t go through. Please try again.', 'nonprofit-manager' ),
		)
	);
}
add_action( 'admin_enqueue_scripts', 'npmp_event_repeat_enqueue' );

/**
 * "Repeats" beside the title on the All Events list.
 *
 * @param string[] $states Post states.
 * @param WP_Post  $post   Post.
 * @return string[]
 */
function npmp_event_repeat_post_state( $states, $post ) {
	if ( $post instanceof WP_Post && 'npmp_event' === $post->post_type && '' !== npmp_event_repeat_series_id( $post->ID ) ) {
		$states['npmp_repeats'] = __( 'Repeats', 'nonprofit-manager' );
	}
	return $states;
}
add_filter( 'display_post_states', 'npmp_event_repeat_post_state', 10, 2 );

/**
 * The same mark for the Events Overview tables.
 *
 * @param int $event_id Event ID.
 * @return string Escaped HTML, or ''.
 */
function npmp_event_repeat_mark( $event_id ) {
	return '' === npmp_event_repeat_series_id( $event_id ) ? '' : ' <span class="post-state">(' . esc_html__( 'Repeats', 'nonprofit-manager' ) . ')</span>';
}
