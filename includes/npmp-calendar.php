<?php
/**
 * Event management module.
 *
 * @package NonprofitManager
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/npmp-calendar-print.php';

/**
 * Register event post type and taxonomy on init.
 *
 * @return void
 */
function npmp_register_events_module() {
	npmp_register_event_post_type();
	npmp_register_event_taxonomy();
	npmp_register_event_tag_taxonomy();
}
add_action( 'init', 'npmp_register_events_module' );

/**
 * Register the Events admin menu alongside other plugin modules.
 *
 * @return void
 */
function npmp_register_events_admin_menu() {
	add_menu_page(
		__( 'Events', 'nonprofit-manager' ),
		__( 'Events', 'nonprofit-manager' ),
		'edit_posts',
		'npmp-events',
		'npmp_render_events_dashboard',
		'dashicons-calendar-alt',
		3.15
	);
	// Keep the screen IDs (events_page_npmp_event_settings) the same on a
	// translated site, where "Events" would otherwise rename them.
	npmp_pin_menu_hook( 'npmp-events', 'events' );

	add_submenu_page(
		'npmp-events',
		__( 'Events Overview', 'nonprofit-manager' ),
		__( 'Overview', 'nonprofit-manager' ),
		'edit_posts',
		'npmp-events',
		'npmp_render_events_dashboard'
	);

	add_submenu_page(
		'npmp-events',
		__( 'All Events', 'nonprofit-manager' ),
		__( 'All Events', 'nonprofit-manager' ),
		'edit_posts',
		'edit.php?post_type=npmp_event'
	);

	add_submenu_page(
		'npmp-events',
		__( 'Add Event', 'nonprofit-manager' ),
		__( 'Add Event', 'nonprofit-manager' ),
		'edit_posts',
		'post-new.php?post_type=npmp_event'
	);

	// The events post type sits outside core's menu, so core never links its
	// category screen. Without this the categories on All Events had no screen.
	add_submenu_page(
		'npmp-events',
		__( 'Event Categories', 'nonprofit-manager' ),
		__( 'Categories', 'nonprofit-manager' ),
		'manage_categories',
		'edit-tags.php?taxonomy=npmp_event_category&post_type=npmp_event'
	);

	add_submenu_page(
		'npmp-events',
		__( 'Event Tags', 'nonprofit-manager' ),
		__( 'Tags', 'nonprofit-manager' ),
		'manage_categories',
		'edit-tags.php?taxonomy=npmp_event_tag&post_type=npmp_event'
	);

	add_submenu_page(
		'npmp-events',
		__( 'Calendar Settings', 'nonprofit-manager' ),
		__( 'Settings', 'nonprofit-manager' ),
		'manage_options',
		'npmp_event_settings',
		'npmp_render_event_settings_page'
	);
}
add_action( 'admin_menu', 'npmp_register_events_admin_menu', 9 );

/**
 * Register the custom post type for events.
 *
 * @return void
 */
function npmp_register_event_post_type() {
	if ( post_type_exists( 'npmp_event' ) ) {
		return;
	}

	$labels = npmp_post_type_labels( 'npmp_event' );

	$args = array(
		'labels'             => $labels,
		'public'             => true,
		'show_in_menu'       => false,
		// Events live under the custom Nonprofit Manager menu, so show_in_menu is
		// false. WordPress then defaults show_in_admin_bar to false too, which
		// hides the front-end "Edit Event" toolbar button that posts and pages
		// get by default. Force it on so admins can jump straight to the editor.
		'show_in_admin_bar'  => true,
		'show_in_rest'       => true,
		'has_archive'        => true,
		'rewrite'            => array( 'slug' => 'events' ),
		'menu_icon'          => 'dashicons-calendar-alt',
		'supports'           => array( 'title', 'editor', 'excerpt', 'thumbnail', 'author' ),
		'capability_type'    => 'post',
		'map_meta_cap'       => true,
	);

	register_post_type( 'npmp_event', $args );
}

/**
 * Register event categories taxonomy.
 *
 * @return void
 */
function npmp_register_event_taxonomy() {
	if ( taxonomy_exists( 'npmp_event_category' ) ) {
		return;
	}

	$labels = array(
		'name'              => __( 'Event Categories', 'nonprofit-manager' ),
		'singular_name'     => __( 'Event Category', 'nonprofit-manager' ),
		'search_items'      => __( 'Search Event Categories', 'nonprofit-manager' ),
		'all_items'         => __( 'All Event Categories', 'nonprofit-manager' ),
		'parent_item'       => __( 'Parent Event Category', 'nonprofit-manager' ),
		'parent_item_colon' => __( 'Parent Event Category:', 'nonprofit-manager' ),
		'edit_item'         => __( 'Edit Event Category', 'nonprofit-manager' ),
		'update_item'       => __( 'Update Event Category', 'nonprofit-manager' ),
		'add_new_item'      => __( 'Add New Event Category', 'nonprofit-manager' ),
		'new_item_name'     => __( 'New Event Category Name', 'nonprofit-manager' ),
		'menu_name'         => __( 'Event Categories', 'nonprofit-manager' ),
	);

	$args = array(
		'labels'            => $labels,
		'hierarchical'      => true,
		'show_ui'           => true,
		'show_in_rest'      => true,
		'show_admin_column' => true,
		'rewrite'           => array( 'slug' => 'event-category' ),
	);

	register_taxonomy( 'npmp_event_category', array( 'npmp_event' ), $args );
}

/**
 * Register event tags: flat labels like "walking" or "history group". When
 * we share an event to social networks, its tags go out as hashtags
 * (includes/social-sharing/hashtags.php). No public archive, so no rewrite
 * rules change.
 *
 * @return void
 */
function npmp_register_event_tag_taxonomy() {
	if ( taxonomy_exists( 'npmp_event_tag' ) ) {
		return;
	}

	register_taxonomy(
		'npmp_event_tag',
		array( 'npmp_event' ),
		array(
			'labels'            => array(
				'name'                       => __( 'Event Tags', 'nonprofit-manager' ),
				'singular_name'              => __( 'Event Tag', 'nonprofit-manager' ),
				'search_items'               => __( 'Search Event Tags', 'nonprofit-manager' ),
				'popular_items'              => __( 'Popular Event Tags', 'nonprofit-manager' ),
				'all_items'                  => __( 'All Event Tags', 'nonprofit-manager' ),
				'edit_item'                  => __( 'Edit Event Tag', 'nonprofit-manager' ),
				'view_item'                  => __( 'View Event Tag', 'nonprofit-manager' ),
				'update_item'                => __( 'Update Event Tag', 'nonprofit-manager' ),
				'add_new_item'               => __( 'Add Event Tag', 'nonprofit-manager' ),
				'new_item_name'              => __( 'New Event Tag Name', 'nonprofit-manager' ),
				'separate_items_with_commas' => __( 'Separate tags with commas. We add them as hashtags when you share the event.', 'nonprofit-manager' ),
				'add_or_remove_items'        => __( 'Add or remove tags', 'nonprofit-manager' ),
				'choose_from_most_used'      => __( 'Choose from the most used tags', 'nonprofit-manager' ),
				'not_found'                  => __( 'No tags found.', 'nonprofit-manager' ),
				'no_terms'                   => __( 'No tags', 'nonprofit-manager' ),
				'back_to_items'              => __( 'Go to Event Tags', 'nonprofit-manager' ),
				'menu_name'                  => __( 'Tags', 'nonprofit-manager' ),
			),
			'public'            => false,
			'show_ui'           => true,
			'show_in_rest'      => true,
			'show_admin_column' => true,
			'show_tagcloud'     => false,
			'hierarchical'      => false,
			'rewrite'           => false,
		)
	);
}

/**
 * Extra columns on the Events Overview tables, after Event, When, and Location.
 *
 * @return array Column key => label.
 */
function npmp_events_overview_extra_columns() {
	/**
	 * Filter the extra columns on the Events Overview's Upcoming and Recent
	 * Past tables. Pro adds `'groups' => 'Groups'`. Print each cell on
	 * `npmp_events_overview_cell`.
	 *
	 * @param array $columns Column key => label.
	 */
	$columns = apply_filters( 'npmp_events_overview_columns', array() );
	$clean   = array();
	foreach ( is_array( $columns ) ? $columns : array() as $key => $label ) {
		$key = sanitize_key( (string) $key );
		if ( '' !== $key && is_scalar( $label ) && ! in_array( $key, array( 'event', 'when', 'location' ), true ) ) {
			$clean[ $key ] = (string) $label;
		}
	}
	return $clean;
}

/**
 * Print one row's extra Events Overview cells.
 *
 * @param array $columns  Column key => label, from npmp_events_overview_extra_columns().
 * @param int   $event_id Event post ID.
 * @return void
 */
function npmp_events_overview_extra_cells( $columns, $event_id ) {
	foreach ( array_keys( $columns ) as $key ) {
		ob_start();
		/**
		 * Print the inner HTML of one extra Events Overview cell, escaped.
		 *
		 * @param string $key      Column key from npmp_events_overview_columns.
		 * @param int    $event_id Event post ID.
		 */
		do_action( 'npmp_events_overview_cell', $key, (int) $event_id );
		$html = trim( (string) ob_get_clean() );
		echo '<td>' . ( '' === $html ? '&mdash;' : $html ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Each cell's callback escapes its own output.
	}
}

/**
 * Events module dashboard page.
 *
 * @return void
 */
function npmp_render_events_dashboard() {

	if ( ! current_user_can( 'edit_posts' ) ) {
		wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'nonprofit-manager' ) );
	}

	$current_time = current_time( 'mysql' );

	// Query upcoming events
	$upcoming_query = new WP_Query(
		array(
			'post_type'      => 'npmp_event',
			// Overview widget: cap the upcoming list. Unbounded -1 grew without
			// limit over time. The full list lives in the Events admin screen.
			'posts_per_page' => 50,
			'no_found_rows'  => true,
			'orderby'        => 'meta_value',
			'meta_key'       => '_npmp_event_start', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Event scheduling relies on an indexed meta key.
			'order'          => 'ASC',
			'post_status'    => 'publish',
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key,WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Event scheduling relies on indexed meta keys.
			'meta_query'     => array(
				array(
					'key'     => '_npmp_event_start',
					'value'   => $current_time,
					'compare' => '>=',
					'type'    => 'DATETIME',
				),
			),
		)
	);

	// Query past events
	$past_query = new WP_Query(
		array(
			'post_type'      => 'npmp_event',
			'posts_per_page' => 10,
			'no_found_rows'  => true,
			'orderby'        => 'meta_value',
			'meta_key'       => '_npmp_event_start', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Event scheduling relies on an indexed meta key.
			'order'          => 'DESC',
			'post_status'    => 'publish',
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key,WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Event scheduling relies on indexed meta keys.
			'meta_query'     => array(
				array(
					'key'     => '_npmp_event_start',
					'value'   => $current_time,
					'compare' => '<',
					'type'    => 'DATETIME',
				),
			),
		)
	);

	$calendar_page_id = absint( get_option( 'npmp_calendar_page_id', 0 ) );
	$calendar_link    = $calendar_page_id ? get_permalink( $calendar_page_id ) : '';

	echo '<div class="wrap npmp-admin-page">';
	npmp_admin_page_title(
		__( 'Events Overview', 'nonprofit-manager' ),
		array(
			__( 'Add Event', 'nonprofit-manager' )  => admin_url( 'post-new.php?post_type=npmp_event' ),
			__( 'All Events', 'nonprofit-manager' ) => admin_url( 'edit.php?post_type=npmp_event' ),
		)
	);
	echo '<p>' . esc_html__( 'Create in-person or virtual events, promote them on the calendar, and keep your community up to date.', 'nonprofit-manager' ) . '</p>';

	if ( $calendar_link ) {
		echo '<p>' . sprintf(
			wp_kses_post(
				/* translators: %1$s: Public calendar page URL. */
				__( 'Your public calendar page: <a href="%1$s" target="_blank" rel="noopener">%1$s</a>', 'nonprofit-manager' )
			),
			esc_url( $calendar_link )
		) . '</p>';
	} else {
		echo '<p>' . esc_html__( 'Tip: Pick a calendar page so visitors can always find your schedule.', 'nonprofit-manager' ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=npmp_event_settings' ) ) . '">' . esc_html__( 'Choose one in Settings', 'nonprofit-manager' ) . '</a></p>';
	}

	/** This action is documented in includes/npmp-pro-feature-pages.php. */
	do_action( 'npmp_admin_table_toolbar', 'events', array( 'view' => 'overview' ) );

	$extra_columns = npmp_events_overview_extra_columns();

	// Upcoming Events Card
	echo '<div class="card npmp-events-card">';
	echo '<h2 class="title">' . esc_html__( 'Upcoming Events', 'nonprofit-manager' ) . '</h2>';

	if ( $upcoming_query->have_posts() ) {
		echo '<table class="widefat striped">';
		echo '<thead><tr>';
		echo '<th scope="col">' . esc_html__( 'Event', 'nonprofit-manager' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'When', 'nonprofit-manager' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Location', 'nonprofit-manager' ) . '</th>';
		foreach ( $extra_columns as $column_label ) {
			echo '<th scope="col">' . esc_html( $column_label ) . '</th>';
		}
		echo '</tr></thead><tbody>';

		while ( $upcoming_query->have_posts() ) {
			$upcoming_query->the_post();
			// npmp_get_event_details() already fetches location meta into
			// $details['location']. Re-fetching it separately was redundant.
			$details  = npmp_get_event_details( get_the_ID() );
			$location = $details['location'];

			echo '<tr>';
			echo '<td><a href="' . esc_url( get_edit_post_link() ) . '">' . esc_html( get_the_title() ) . '</a>' . npmp_event_repeat_mark( get_the_ID() ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in npmp_event_repeat_mark().
			echo '<td>' . wp_kses_post( npmp_format_event_datetime( $details ) ) . '</td>';
			echo '<td>' . esc_html( $location ? $location : '—' ) . '</td>';
			npmp_events_overview_extra_cells( $extra_columns, get_the_ID() );
			echo '</tr>';
		}
		echo '</tbody></table>';
	} else {
		echo '<p>' . esc_html__( 'No upcoming events yet.', 'nonprofit-manager' ) . ' <a href="' . esc_url( admin_url( 'post-new.php?post_type=npmp_event' ) ) . '">' . esc_html__( 'Add Event', 'nonprofit-manager' ) . '</a></p>';
	}
	wp_reset_postdata();
	echo '</div>';

	// Past Events Card
	echo '<div class="card npmp-events-card">';
	echo '<h2 class="title">' . esc_html__( 'Recent Past Events', 'nonprofit-manager' ) . '</h2>';

	if ( $past_query->have_posts() ) {
		echo '<table class="widefat striped">';
		echo '<thead><tr>';
		echo '<th scope="col">' . esc_html__( 'Event', 'nonprofit-manager' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'When', 'nonprofit-manager' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Location', 'nonprofit-manager' ) . '</th>';
		foreach ( $extra_columns as $column_label ) {
			echo '<th scope="col">' . esc_html( $column_label ) . '</th>';
		}
		echo '</tr></thead><tbody>';

		while ( $past_query->have_posts() ) {
			$past_query->the_post();
			// npmp_get_event_details() already fetches location meta into
			// $details['location']. Re-fetching it separately was redundant.
			$details  = npmp_get_event_details( get_the_ID() );
			$location = $details['location'];

			echo '<tr>';
			echo '<td><a href="' . esc_url( get_edit_post_link() ) . '">' . esc_html( get_the_title() ) . '</a>' . npmp_event_repeat_mark( get_the_ID() ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in npmp_event_repeat_mark().
			echo '<td>' . wp_kses_post( npmp_format_event_datetime( $details ) ) . '</td>';
			echo '<td>' . esc_html( $location ? $location : '—' ) . '</td>';
			npmp_events_overview_extra_cells( $extra_columns, get_the_ID() );
			echo '</tr>';
		}
		echo '</tbody></table>';
		echo '<p class="description">' . esc_html__( 'Showing up to 10 recent past events.', 'nonprofit-manager' ) . '</p>';
	} else {
		echo '<p>' . esc_html__( 'No past events found.', 'nonprofit-manager' ) . '</p>';
	}
	wp_reset_postdata();
	echo '</div>';

	// The event-registration upsell card and Registrations column were
	// removed: no registration feature exists in either plugin, so the card
	// advertised (and Pro customers saw a permanently empty column for) a
	// capability nobody could get.

	echo '</div>';
}

/**
 * The admin table toolbar above the All Events list (edit.php), next to its
 * filters.
 *
 * @param string $which 'top' or 'bottom'.
 * @return void
 */
function npmp_events_list_table_toolbar( $which ) {
	if ( 'top' !== $which || ! isset( $GLOBALS['typenow'] ) || 'npmp_event' !== $GLOBALS['typenow'] ) {
		return;
	}
	echo '<div class="alignleft actions npmp-admin-table-toolbar">';
	/** This action is documented in includes/npmp-pro-feature-pages.php. */
	do_action( 'npmp_admin_table_toolbar', 'events', array( 'view' => 'all', 'request' => wp_unslash( $_GET ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Read-only list filters. Listeners sanitize what they read.
	echo '</div>';
}
add_action( 'manage_posts_extra_tablenav', 'npmp_events_list_table_toolbar' );

/**
 * Register event details meta box.
 *
 * @return void
 */
function npmp_register_event_meta_boxes() {
	add_meta_box(
		'npmp-event-details',
		__( 'Event Details', 'nonprofit-manager' ),
		'npmp_render_event_meta_box',
		'npmp_event',
		// The sidebar, beside the publish date, like the newsletter editor's boxes. Until
		// 2026.11.8 it sat under the content, where the block editor tucks boxes into a
		// "Meta Boxes" panel that reads as a different screen (Pete at U3A, 2026-11-12).
		'side',
		'high'
	);
}
add_action( 'add_meta_boxes_npmp_event', 'npmp_register_event_meta_boxes' );

/**
 * Render the event details meta box.
 *
 * @param WP_Post $post Current post object.
 * @return void
 */
function npmp_render_event_meta_box( $post ) {
	wp_nonce_field( 'npmp_save_event_details', 'npmp_event_details_nonce' );

	$start        = get_post_meta( $post->ID, '_npmp_event_start', true );
	$end          = get_post_meta( $post->ID, '_npmp_event_end', true );
	$location     = get_post_meta( $post->ID, '_npmp_event_location', true );
	$external_url = get_post_meta( $post->ID, '_npmp_event_url', true );
	$meeting      = npmp_event_meeting_own( $post->ID );

	// Back-compat with legacy meta.
	if ( empty( $start ) ) {
		$legacy_date = get_post_meta( $post->ID, '_npmp_event_date', true );
		if ( $legacy_date ) {
			$start = $legacy_date . ' 00:00:00';
		}
	}

	$start_date = $start ? substr( $start, 0, 10 ) : '';
	$start_time = $start && strlen( $start ) > 10 ? substr( $start, 11, 5 ) : '';
	$end_date   = $end ? substr( $end, 0, 10 ) : '';
	$end_time   = $end && strlen( $end ) > 10 ? substr( $end, 11, 5 ) : '';

	echo '<p><label for="npmp_event_start_date"><strong>' . esc_html__( 'Start Date', 'nonprofit-manager' ) . '</strong></label><br>';
	echo '<input type="date" id="npmp_event_start_date" name="npmp_event_start_date" value="' . esc_attr( $start_date ) . '" class="widefat" required></p>';

	echo '<p><label for="npmp_event_start_time">' . esc_html__( 'Start Time', 'nonprofit-manager' ) . '</label><br>';
	echo '<input type="time" id="npmp_event_start_time" name="npmp_event_start_time" value="' . esc_attr( $start_time ) . '" class="widefat"></p>';

	echo '<hr>';

	echo '<p><label for="npmp_event_end_date"><strong>' . esc_html__( 'End Date (optional)', 'nonprofit-manager' ) . '</strong></label><br>';
	echo '<input type="date" id="npmp_event_end_date" name="npmp_event_end_date" value="' . esc_attr( $end_date ) . '" class="widefat"></p>';

	echo '<p><label for="npmp_event_end_time">' . esc_html__( 'End Time (optional)', 'nonprofit-manager' ) . '</label><br>';
	echo '<input type="time" id="npmp_event_end_time" name="npmp_event_end_time" value="' . esc_attr( $end_time ) . '" class="widefat"></p>';

	echo '<hr>';

	echo '<p><label for="npmp_event_location"><strong>' . esc_html__( 'Location', 'nonprofit-manager' ) . '</strong></label><br>';
	echo '<input type="text" id="npmp_event_location" name="npmp_event_location" value="' . esc_attr( $location ) . '" class="widefat" placeholder="' . esc_attr__( 'Venue name or address', 'nonprofit-manager' ) . '"></p>';

	echo '<p><label for="npmp_event_url"><strong>' . esc_html__( 'Event Link', 'nonprofit-manager' ) . '</strong></label><br>';
	echo '<input type="url" id="npmp_event_url" name="npmp_event_url" value="' . esc_attr( $external_url ) . '" class="widefat" placeholder="' . esc_attr__( 'https://example.org', 'nonprofit-manager' ) . '"></p>';

	echo '<p><label for="npmp_event_meeting_id">' . esc_html__( 'Meeting ID', 'nonprofit-manager' ) . '</label><br>';
	echo '<input type="text" id="npmp_event_meeting_id" name="npmp_event_meeting_id" value="' . esc_attr( $meeting['meeting_id'] ) . '" class="widefat" maxlength="100" autocomplete="off"></p>';

	echo '<p><label for="npmp_event_passcode">' . esc_html__( 'Passcode', 'nonprofit-manager' ) . '</label><br>';
	echo '<input type="text" id="npmp_event_passcode" name="npmp_event_passcode" value="' . esc_attr( $meeting['passcode'] ) . '" class="widefat" maxlength="100" autocomplete="off"></p>';

	echo '<p><label><input type="checkbox" id="npmp_event_link_email_only" name="npmp_event_link_email_only" value="1"' . checked( $meeting['email_only'], true, false ) . '> ' . esc_html__( 'Show the meeting link only in emails', 'nonprofit-manager' ) . '</label><br>';
	echo '<span class="description">' . esc_html__( 'Visitors to your site won\'t see the link, meeting ID, or passcode. Your members still get all three in event emails.', 'nonprofit-manager' ) . '</span></p>';

	/**
	 * Fires at the end of the Event Details box, after the Event Link field.
	 * Pro renders its Group picker here, and free shows a greyed one. The
	 * box's nonce (`npmp_event_details_nonce`) covers anything you print, so
	 * save it on `npmp_event_meta_saved`.
	 *
	 * @param WP_Post $post The event being edited.
	 */
	do_action( 'npmp_event_details_fields', $post );
}

/**
 * Persist event meta data.
 *
 * @param int $post_id Post ID.
 * @return void
 */
function npmp_save_event_meta( $post_id ) {
	if ( ! isset( $_POST['npmp_event_details_nonce'] ) ||
		! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['npmp_event_details_nonce'] ) ), 'npmp_save_event_details' )
	) {
		return;
	}

	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
		return;
	}

	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}

	$start_date = sanitize_text_field( wp_unslash( $_POST['npmp_event_start_date'] ?? '' ) );
	$start_time = sanitize_text_field( wp_unslash( $_POST['npmp_event_start_time'] ?? '' ) );
	$end_date   = sanitize_text_field( wp_unslash( $_POST['npmp_event_end_date'] ?? '' ) );
	$end_time   = sanitize_text_field( wp_unslash( $_POST['npmp_event_end_time'] ?? '' ) );
	$location   = sanitize_text_field( wp_unslash( $_POST['npmp_event_location'] ?? '' ) );
	$url        = esc_url_raw( wp_unslash( $_POST['npmp_event_url'] ?? '' ) );
	$meeting_id = npmp_event_meeting_clean( wp_unslash( $_POST['npmp_event_meeting_id'] ?? '' ) );
	$passcode   = npmp_event_meeting_clean( wp_unslash( $_POST['npmp_event_passcode'] ?? '' ) );
	$email_only = ! empty( $_POST['npmp_event_link_email_only'] );

	$start = '';
	if ( $start_date ) {
		$start_time = $start_time ?: '00:00';
		$start      = $start_date . ' ' . $start_time . ':00';
	}

	// An end time with no end date (the usual way to enter a same-day
	// event) ends on the start day. It used to be dropped without a word.
	if ( ! $end_date && $end_time && $start_date ) {
		$end_date = $start_date;
	}

	$end = '';
	if ( $end_date ) {
		$end_time = $end_time ?: '23:59';
		$end      = $end_date . ' ' . $end_time . ':00';
	}

	if ( $start ) {
		update_post_meta( $post_id, '_npmp_event_start', $start );
	} else {
		delete_post_meta( $post_id, '_npmp_event_start' );
	}

	if ( $end ) {
		update_post_meta( $post_id, '_npmp_event_end', $end );
	} else {
		delete_post_meta( $post_id, '_npmp_event_end' );
	}

	if ( $location ) {
		update_post_meta( $post_id, '_npmp_event_location', $location );
	} else {
		delete_post_meta( $post_id, '_npmp_event_location' );
	}

	if ( $url ) {
		update_post_meta( $post_id, '_npmp_event_url', $url );
	} else {
		delete_post_meta( $post_id, '_npmp_event_url' );
	}

	foreach ( array( NPMP_EVENT_MEETING_ID_META => $meeting_id, NPMP_EVENT_PASSCODE_META => $passcode, NPMP_EVENT_EMAIL_ONLY_META => $email_only ? '1' : '' ) as $meta_key => $meta_value ) {
		if ( '' !== $meta_value ) {
			update_post_meta( $post_id, $meta_key, $meta_value );
		} else {
			delete_post_meta( $post_id, $meta_key );
		}
	}

	/**
	 * Fires after the Event Details box saves its meta, once the nonce,
	 * autosave, and capability checks have passed. Pro saves the event's
	 * groups here.
	 *
	 * @param int   $post_id The event ID.
	 * @param array $details The saved values: start, end (Y-m-d H:i:s or ''),
	 *                       location, url.
	 * @param array $request The whole unslashed POST. Sanitize what you read.
	 */
	do_action(
		'npmp_event_meta_saved',
		(int) $post_id,
		array(
			'start'    => $start,
			'end'      => $end,
			'location' => $location,
			'url'      => $url,
		),
		wp_unslash( $_POST ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Listeners sanitize the fields they read.
	);
}
add_action( 'save_post_npmp_event', 'npmp_save_event_meta' );

/**
 * Retrieve structured event details.
 *
 * Safe for web pages by default: when the event shows its meeting link only
 * in emails, url, meeting_id, and passcode come back blank. Pass true to get
 * them anyway (emails, admin screens).
 *
 * @param int  $post_id         Event ID.
 * @param bool $include_private Return meeting details kept for emails.
 * @return array start, end, location, url, meeting_id, passcode (strings), email_only (bool).
 */
function npmp_get_event_details( $post_id, $include_private = false ) {
	$meeting = npmp_event_meeting_own( $post_id );
	$details = array(
		'start'      => get_post_meta( $post_id, '_npmp_event_start', true ),
		'end'        => get_post_meta( $post_id, '_npmp_event_end', true ),
		'location'   => get_post_meta( $post_id, '_npmp_event_location', true ),
		'url'        => $meeting['url'],
		'meeting_id' => $meeting['meeting_id'],
		'passcode'   => $meeting['passcode'],
		'email_only' => $meeting['email_only'],
	);
	if ( ! $include_private ) {
		$details = npmp_event_meeting_public( $details );
	}

	if ( empty( $details['start'] ) ) {
		$legacy_date = get_post_meta( $post_id, '_npmp_event_date', true );
		if ( $legacy_date ) {
			$details['start'] = $legacy_date . ' 00:00:00';
		}
	}

	return $details;
}

/**
 * Convert a stored "Y-m-d H:i:s" event date/time (entered by the admin as a
 * local wall-clock value in the site's configured WordPress timezone, see
 * npmp_save_event_meta()) into a true Unix timestamp.
 *
 * WordPress forces PHP's default timezone to UTC on every request (see
 * wp-settings.php), so a bare strtotime() on this naive string always parses
 * it as UTC rather than as the site's real timezone. Formatting that result
 * with wp_date()/$timezone then shifts the displayed time by the site's UTC
 * offset, e.g. an event entered as "10:00" on a UTC-7 site would display as
 * "3:00". Parsing explicitly against wp_timezone() avoids that shift.
 *
 * @param string $mysql_datetime Stored "Y-m-d H:i:s" value.
 * @return int|false Unix timestamp, or false if the value can't be parsed.
 */
function npmp_event_datetime_to_timestamp( $mysql_datetime ) {
	if ( empty( $mysql_datetime ) ) {
		return false;
	}

	try {
		$date = new DateTimeImmutable( $mysql_datetime, wp_timezone() );
	} catch ( Exception $e ) {
		return false;
	}

	return $date->getTimestamp();
}

/**
 * Render formatted event date/time for lists.
 *
 * @param array $details Event details.
 * @return string
 */
function npmp_format_event_datetime( $details ) {
	$start = ! empty( $details['start'] ) ? npmp_event_datetime_to_timestamp( $details['start'] ) : false;
	$end   = ! empty( $details['end'] ) ? npmp_event_datetime_to_timestamp( $details['end'] ) : false;

	if ( ! $start ) {
		return '';
	}

	// wp_date(), not date_i18n(), because $start/$end are now true Unix
	// timestamps (see npmp_event_datetime_to_timestamp()). date_i18n()
	// assumes a timestamp already carries the site's UTC offset baked in and
	// re-applies the offset itself, which would double-shift a real one.
	$timezone    = wp_timezone();
	$date_format = get_option( 'date_format' );
	$time_format = get_option( 'time_format' );

	$formatted = wp_date( $date_format, $start, $timezone );

	if ( $time_format ) {
		$formatted .= ' ' . wp_date( $time_format, $start, $timezone );
	}

	// An end at or before the start (imports often save the start twice)
	// would print "7:00 pm – 7:00 pm", so the start stands alone.
	if ( $end && $end > $start ) {
		$formatted .= ' &ndash; ';
		// A same-day event repeats only the time: "Sept 25, 2024 7:00 pm – 9:00 pm".
		$same_day = wp_date( 'Y-m-d', $start, $timezone ) === wp_date( 'Y-m-d', $end, $timezone );
		if ( ! $same_day || ! $time_format ) {
			$formatted .= wp_date( $date_format, $end, $timezone );
		}
		if ( $time_format ) {
			$formatted .= ( $same_day ? '' : ' ' ) . wp_date( $time_format, $end, $timezone );
		}
	}

	return $formatted;
}

/**
 * Shortcode handler for the calendar. Renders a month grid, a single-week grid,
 * or an upcoming-events list, with a toolbar to switch views and move between
 * periods. The view and anchor date come from the URL (npmp_view / npmp_date),
 * then the shortcode attributes, then the admin default. Navigation links are
 * read-only and shareable, so no nonce is used. All values are validated.
 *
 * @param array $atts Shortcode attributes.
 * @return string
 */
function npmp_calendar_shortcode( $atts ) {
	$atts = shortcode_atts( npmp_calendar_shortcode_defaults(), $atts, 'npmp_calendar' );

	$timezone = wp_timezone();
	$category = sanitize_text_field( $atts['category'] );
	$allowed  = array( 'month', 'week', 'list' );

	// Resolve the view: URL param > shortcode attribute > admin default > month.
	$view = '';
	if ( isset( $_GET['npmp_view'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display switch. Value allowlisted below.
		$maybe = sanitize_key( wp_unslash( $_GET['npmp_view'] ) );
		if ( in_array( $maybe, $allowed, true ) ) {
			$view = $maybe;
		}
	}
	if ( '' === $view && in_array( $atts['view'], $allowed, true ) ) {
		$view = $atts['view'];
	}
	if ( '' === $view ) {
		$default = get_option( 'npmp_calendar_default_view', 'month' );
		$view    = in_array( $default, $allowed, true ) ? $default : 'month';
	}

	// Resolve the anchor date (strictly validated, npmp_date preferred, npmp_month legacy).
	$anchor = new DateTimeImmutable( 'today', $timezone );
	if ( isset( $_GET['npmp_date'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only date navigation, validated below.
		$maybe = npmp_calendar_parse_date( sanitize_text_field( wp_unslash( $_GET['npmp_date'] ) ), $timezone );
		if ( $maybe instanceof DateTimeImmutable ) {
			$anchor = $maybe;
		}
	} elseif ( isset( $_GET['npmp_month'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Legacy read-only nav param, validated below.
		$maybe = npmp_calendar_parse_date( sanitize_text_field( wp_unslash( $_GET['npmp_month'] ) ) . '-01', $timezone );
		if ( $maybe instanceof DateTimeImmutable ) {
			$anchor = $maybe;
		}
	} elseif ( '' !== $atts['month'] && '' !== $atts['year'] ) {
		$mm = absint( $atts['month'] );
		$yy = absint( $atts['year'] );
		if ( $mm >= 1 && $mm <= 12 && $yy >= 1970 ) {
			$maybe = DateTimeImmutable::createFromFormat( 'Y-m-d', sprintf( '%04d-%02d-01', $yy, $mm ), $timezone );
			if ( $maybe instanceof DateTimeImmutable ) {
				$anchor = $maybe;
			}
		}
	}

	$accent = sanitize_hex_color( (string) get_option( 'npmp_calendar_accent', '#0f766e' ) );
	$style  = $accent ? ' style="--npmp-cal-accent:' . esc_attr( $accent ) . '"' : '';

	$show_print = npmp_calendar_print_wants_button( $atts['print'] );
	npmp_calendar_print_enqueue( $show_print );

	$print_context = array(
		'source'   => 'calendar',
		'view'     => $view,
		'category' => $category,
		'atts'     => $atts,
	);
	// The same context rides every query, so an add-on can filter by its
	// own attribute (Pro's group="art").
	$query_context = $print_context;

	if ( 'list' === $view ) {
		$body  = npmp_calendar_render_list_view( $category, $query_context );
		$range = npmp_events_loop_last_range();

		$print_context['start'] = $range[0];
		$print_context['end']   = $range[1];

		$header = npmp_calendar_print_header_html(
			npmp_calendar_list_title(),
			npmp_calendar_print_range_label( $range[0], $range[1], $timezone ),
			$print_context
		);
	} elseif ( 'week' === $view ) {
		$week_start = npmp_calendar_week_start( $anchor, (int) get_option( 'start_of_week', 0 ) );
		$week_end   = $week_start->modify( '+6 days' );

		$print_context['start'] = $week_start->getTimestamp();
		$print_context['end']   = $week_end->getTimestamp();

		$body   = npmp_calendar_render_week_view( $anchor, $timezone, $category, $query_context );
		$header = npmp_calendar_print_header_html(
			npmp_calendar_print_range_label( $week_start->getTimestamp(), $week_end->getTimestamp(), $timezone ),
			'',
			$print_context
		);
	} else {
		$month_start = $anchor->modify( 'first day of this month' )->setTime( 0, 0, 0 );

		$print_context['start'] = $month_start->getTimestamp();
		$print_context['end']   = $anchor->modify( 'last day of this month' )->setTime( 23, 59, 59 )->getTimestamp();

		$body   = npmp_calendar_render_month_view( $anchor, $timezone, $category, $query_context );
		$header = npmp_calendar_print_header_html( wp_date( 'F Y', $anchor->getTimestamp(), $timezone ), '', $print_context );
	}

	ob_start();
	/**
	 * Fires between the calendar's toolbar and its grid or list, on every
	 * view. Echo your markup. Pro prints its row of group checkboxes here
	 * (it keeps the choices in the URL, which the toolbar's links carry).
	 *
	 * @param array $context source ('calendar'), view, category, start and
	 *                       end (Unix), and atts, as `npmp_calendar_print_heading`
	 *                       receives it.
	 */
	do_action( 'npmp_calendar_before_grid', $print_context );
	// Where Pro puts a group calendar's own subscribe link.
	$before_grid = npmp_calendar_subscribe_link_html( $print_context ) . (string) ob_get_clean();

	$out  = '<div class="npmp-calendar-wrapper npmp-print-region" data-view="' . esc_attr( $view ) . '"' . $style . '>';
	$out .= npmp_calendar_render_toolbar( $view, $anchor, $timezone, $category, $show_print );
	$out .= $header;
	$out .= $before_grid;
	$out .= $body;
	$out .= '</div>';

	return $out;
}

/**
 * The "Subscribe in your calendar app" link for a calendar that isn't
 * narrowed to a group, pointing at the whole site's iCal feed, or at one
 * category's when the calendar shows one. Pro prints its own link on a group
 * calendar, so we print none there and no calendar gets two. The setting is
 * option `npmp_calendar_subscribe_link`, and an unset option means on.
 *
 * @param array $context source, view, category, and atts.
 * @return string
 */
function npmp_calendar_subscribe_link_html( $context ) {
	if ( ! (int) get_option( 'npmp_calendar_subscribe_link', 1 ) ) {
		return '';
	}
	$atts  = isset( $context['atts'] ) && is_array( $context['atts'] ) ? $context['atts'] : array();
	$group = $atts['group'] ?? '';
	if ( '' !== trim( is_array( $group ) ? implode( '', $group ) : (string) $group, " ,\t\n\r" ) ) {
		return '';
	}

	$query    = array( 'npmp-ical' => '1' );
	$category = trim( (string) ( $context['category'] ?? '' ) );
	if ( '' !== $category ) {
		$query['category'] = implode( ',', array_map( 'sanitize_title', explode( ',', $category ) ) );
	}

	/**
	 * Filter the words of the calendar's subscribe link. Pro adds
	 * "(all groups)" on a site whose groups have events.
	 *
	 * @param string $label   The words.
	 * @param array  $context source, view, category, and atts.
	 */
	$label = (string) apply_filters( 'npmp_calendar_subscribe_label', __( 'Subscribe in your calendar app', 'nonprofit-manager' ), $context );

	return '<p class="npmp-calendar-subscribe"><a href="' . esc_url( add_query_arg( $query, home_url( '/' ) ) ) . '" rel="nofollow">' . esc_html( $label ) . '</a></p>';
}

/**
 * Narrow the iCal feed's query to ?category= (slugs, comma separated), the
 * same events a [npmp_calendar category="..."] shows. A category that doesn't
 * exist matches nothing, never everything, and every unknown one gives the
 * same query, so they share one cached copy.
 *
 * @param array $args     WP_Query arguments.
 * @param mixed $category The raw query value.
 * @return array
 */
function npmp_calendar_ical_category_args( $args, $category ) {
	if ( is_scalar( $category ) && '' === trim( (string) $category ) ) {
		return $args;
	}
	$slugs = is_scalar( $category ) ? array_filter( array_map( 'sanitize_title', explode( ',', (string) $category ) ) ) : array();
	$ids   = $slugs ? get_terms(
		array(
			'taxonomy'   => 'npmp_event_category',
			'slug'       => array_values( $slugs ),
			'hide_empty' => false,
			'fields'     => 'ids',
		)
	) : array();
	if ( ! is_array( $ids ) || ! $ids ) {
		$args['post__in'] = array( 0 );
		return $args;
	}
	$ids = array_map( 'intval', $ids );
	sort( $ids );
	// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Event categories are taxonomy filters.
	$args['tax_query'] = array(
		array(
			'taxonomy' => 'npmp_event_category',
			'field'    => 'term_id',
			'terms'    => $ids,
		),
	);
	return $args;
}

/**
 * The calendar's own attributes, before add-ons extend them.
 *
 * @return array
 */
function npmp_calendar_core_atts() {
	return array(
		'view'     => '',
		'month'    => '',
		'year'     => '',
		'category' => '',
		// Blank follows the Calendar Settings checkbox, "no" hides the
		// Print or save as PDF button here, "yes" shows it.
		'print'    => '',
	);
}

/**
 * Default [npmp_calendar] attributes, extended by add-ons.
 *
 * @return array
 */
function npmp_calendar_shortcode_defaults() {
	/**
	 * Filter the attributes [npmp_calendar] and the Calendar block accept.
	 * shortcode_atts() drops any attribute that isn't here, so Pro adds
	 * `'group' => ''` to accept `[npmp_calendar group="art"]`. Attributes you
	 * add reach `npmp_events_query_args` and `npmp_calendar_before_grid` in
	 * `$context['atts']`, and the list view passes any that
	 * `npmp_events_shortcode_defaults` also accepts on to the events loop.
	 *
	 * @param array $defaults view, month, year, category, print.
	 */
	$defaults = apply_filters( 'npmp_calendar_shortcode_defaults', npmp_calendar_core_atts() );
	return array_merge( npmp_calendar_core_atts(), is_array( $defaults ) ? $defaults : array() );
}

/**
 * Let add-ons adjust an event query. Every front-end event list and calendar
 * query (and the iCal feed) runs through here.
 *
 * @param array $query_args WP_Query arguments.
 * @param array $context    What the query is for, see the filter docblock.
 * @return array
 */
function npmp_events_filter_query_args( $query_args, $context ) {
	/**
	 * Filter the WP_Query arguments of a front-end event query. Pro filters
	 * by a `group` attribute (adds a tax_query on `npmp_group`) and by the
	 * visitor's group checkboxes on the default calendar.
	 *
	 * @param array $query_args WP_Query arguments for npmp_event posts.
	 * @param array $context {
	 *     @type string $source   'calendar' (month, week, or list view of
	 *                            [npmp_calendar] and the Calendar block),
	 *                            'events' ([npmp_events] and the Events
	 *                            block), or 'ical' (the iCal feed).
	 *     @type string $view     'month', 'week', or 'list'.
	 *     @type string $category The category attribute.
	 *     @type array  $atts     The shortcode or block attributes, after
	 *                            defaults. For 'ical', the feed's GET vars.
	 *     @type bool   $block    True when the Events block rendered it.
	 * }
	 */
	$filtered = apply_filters( 'npmp_events_query_args', $query_args, $context );
	return is_array( $filtered ) ? $filtered : $query_args;
}

/**
 * Query events overlapping a date range and bucket them by Y-m-d.
 *
 * @param DateTimeImmutable $start    Range start.
 * @param DateTimeImmutable $end      Range end.
 * @param string            $category Optional category slug filter.
 * @param DateTimeZone      $timezone Site timezone.
 * @param array             $context  Query context for npmp_events_query_args.
 * @return array<string, array<int, array>>
 */
function npmp_calendar_query_events_by_day( $start, $end, $category, $timezone, $context = array() ) {
	$range_start = $start->setTime( 0, 0, 0 );
	$range_end   = $end->setTime( 23, 59, 59 );
	$start_sql   = $range_start->format( 'Y-m-d H:i:s' );
	$end_sql     = $range_end->format( 'Y-m-d H:i:s' );

	$query_args = array(
		'post_type'      => 'npmp_event',
		'post_status'    => 'publish',
		'posts_per_page' => -1,
		'orderby'        => 'meta_value',
		'meta_key'       => '_npmp_event_start', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Calendar ordering relies on event start timestamps.
		'order'          => 'ASC',
		// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Calendar filtering needs date-range meta comparisons.
		'meta_query'     => array(
			'relation' => 'OR',
			array(
				'key'     => '_npmp_event_start',
				'value'   => array( $start_sql, $end_sql ),
				'compare' => 'BETWEEN',
				'type'    => 'DATETIME',
			),
			array(
				'relation' => 'AND',
				array(
					'key'     => '_npmp_event_start',
					'value'   => $start_sql,
					'compare' => '<',
					'type'    => 'DATETIME',
				),
				// Started before the range and still running at its start.
				// This compared against the range end, so an event from
				// Nov 28 to Dec 3 was missing from December 1 to 3.
				array(
					'key'     => '_npmp_event_end',
					'value'   => $start_sql,
					'compare' => '>=',
					'type'    => 'DATETIME',
				),
			),
		),
	);

	if ( '' !== $category ) {
		// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Event categories are taxonomy filters.
		$query_args['tax_query'] = array(
			array(
				'taxonomy' => 'npmp_event_category',
				'field'    => 'slug',
				'terms'    => array_map( 'sanitize_title', explode( ',', $category ) ),
			),
		);
	}

	$context = array_merge(
		array(
			'source'   => 'calendar',
			'view'     => 'month',
			'category' => $category,
			'atts'     => array(),
			'block'    => false,
		),
		(array) $context
	);
	$events_query  = new WP_Query( npmp_events_filter_query_args( $query_args, $context ) );
	$events_by_day = array();
	$start_key     = $range_start->format( 'Y-m-d' );
	$end_key       = $range_end->format( 'Y-m-d' );

	if ( $events_query->have_posts() ) {
		while ( $events_query->have_posts() ) {
			$events_query->the_post();
			$details  = npmp_get_event_details( get_the_ID() );
			$start_ts = ! empty( $details['start'] ) ? npmp_event_datetime_to_timestamp( $details['start'] ) : 0;
			$end_ts   = ! empty( $details['end'] ) ? npmp_event_datetime_to_timestamp( $details['end'] ) : $start_ts;

			if ( ! $start_ts ) {
				continue;
			}
			if ( $end_ts < $start_ts ) {
				$end_ts = $start_ts;
			}

			$event_start_key = wp_date( 'Y-m-d', $start_ts, $timezone );
			$event_end_key   = wp_date( 'Y-m-d', $end_ts, $timezone );

			$event_data = array(
				'title'     => get_the_title(),
				'permalink' => get_permalink(),
				'start_ts'  => $start_ts,
				'end_ts'    => $end_ts,
				'start_key' => $event_start_key,
				'location'  => isset( $details['location'] ) ? (string) $details['location'] : '',
				'classes'   => npmp_calendar_event_category_classes( get_the_ID() ),
			);

			// Step one calendar day at a time in the site's own timezone
			// (not with raw +86400s arithmetic, which would misalign across
			// a DST transition) from the event's first day through its last
			// day, comparing calendar-day keys rather than full timestamps.
			// Comparing timestamps instead (as this used to) drops a
			// multi-day event's last day whenever its end time-of-day is
			// earlier than its start time-of-day, e.g. a Friday 6pm to
			// Sunday 2pm event would stop at Saturday, since "start + 2
			// days" (Sunday 6pm) already falls after the Sunday 2pm end.
			//
			// Only the days inside the requested range are kept, so walk
			// only those. An event that ends in the year 9999 used to make
			// every week and month view step through millions of days
			// (28 seconds a request in a test), enough to time out.
			$first_key = max( $event_start_key, $start_key );
			$last_key  = min( $event_end_key, $end_key );
			if ( $first_key <= $last_key ) {
				// Noon, so a zone that skips midnight on a DST day can't skip a date.
				$loop_date = new DateTimeImmutable( $first_key . ' 12:00:00', $timezone );
				$loop_key  = $first_key;
				while ( $loop_key <= $last_key ) {
					$events_by_day[ $loop_key ][] = $event_data;
					$loop_date = $loop_date->modify( '+1 day' );
					$loop_key  = $loop_date->format( 'Y-m-d' );
				}
			}
		}
	}
	wp_reset_postdata();

	foreach ( $events_by_day as &$day_events ) {
		usort(
			$day_events,
			static function ( $a, $b ) {
				return $a['start_ts'] <=> $b['start_ts'];
			}
		);
	}
	unset( $day_events );

	return $events_by_day;
}

/**
 * Render the events for a single day as a list.
 *
 * @param array        $day_events List of event arrays.
 * @param string       $day_key    Y-m-d for the cell.
 * @param DateTimeZone $timezone   Site timezone.
 * @return string
 */
function npmp_calendar_day_events_html( $day_events, $day_key, $timezone ) {
	if ( empty( $day_events ) ) {
		return '';
	}

	$show_times  = (bool) get_option( 'npmp_calendar_show_times', 1 );
	$time_format = get_option( 'time_format' );
	$html        = '<ul class="npmp-calendar-events">';

	foreach ( $day_events as $event ) {
		$is_start_day = ( $event['start_key'] === $day_key );
		$time_label   = '';

		if ( $show_times && $is_start_day && $time_format ) {
			$time_label = wp_date( $time_format, $event['start_ts'], $timezone );
		} elseif ( ! $is_start_day && $event['start_ts'] !== $event['end_ts'] ) {
			$time_label = __( 'Continues', 'nonprofit-manager' );
		}

		$classes = isset( $event['classes'] ) ? trim( (string) $event['classes'] ) : '';
		$html   .= '<li' . ( '' !== $classes ? ' class="' . esc_attr( $classes ) . '"' : '' ) . '><a href="' . esc_url( $event['permalink'] ) . '">';
		if ( $time_label ) {
			$html .= '<span class="npmp-calendar-event-time">' . esc_html( $time_label ) . '</span> ';
		}
		$html .= '<span class="npmp-calendar-event-title">' . esc_html( $event['title'] ) . '</span>';
		// Off screen, on paper: the grid has no room for it, a printout does.
		if ( ! empty( $event['location'] ) ) {
			$html .= '<span class="npmp-calendar-event-location" hidden>' . esc_html( $event['location'] ) . '</span>';
		}
		$html .= '</a></li>';
	}

	$html .= '</ul>';

	return $html;
}

/**
 * One npmp-cat-<slug> class per event category, so a category's accent color
 * (Pro, or your own CSS) reaches its events.
 *
 * @param int $post_id Event ID.
 * @return string Space-separated classes, or ''.
 */
function npmp_calendar_event_category_classes( $post_id ) {
	$terms = get_the_terms( (int) $post_id, 'npmp_event_category' );
	if ( ! $terms || is_wp_error( $terms ) ) {
		return '';
	}
	$classes = array();
	foreach ( $terms as $term ) {
		$classes[] = 'npmp-cat-' . sanitize_html_class( $term->slug );
	}
	return implode( ' ', $classes );
}

/**
 * Build a navigation URL for a view + anchor date, preserving the current page.
 *
 * @param string            $view   month|week|list.
 * @param DateTimeImmutable $anchor Anchor date.
 * @return string
 */
function npmp_calendar_nav_url( $view, $anchor ) {
	$base = remove_query_arg( array( 'npmp_view', 'npmp_date', 'npmp_month', 'npmp_calendar_nonce' ) );
	return add_query_arg(
		array(
			'npmp_view' => $view,
			'npmp_date' => $anchor->format( 'Y-m-d' ),
		),
		$base
	);
}

/**
 * Parse a strict Y-m-d date. Rejects anything that isn't a real calendar day
 * (2026-02-31 would otherwise roll over to March) and years outside 1970 to 2100.
 *
 * @param string       $raw      Candidate date.
 * @param DateTimeZone $timezone Site timezone.
 * @return DateTimeImmutable|null Midnight of the day, or null.
 */
function npmp_calendar_parse_date( $raw, $timezone ) {
	if ( ! is_string( $raw ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $raw ) ) {
		return null;
	}
	$date = DateTimeImmutable::createFromFormat( '!Y-m-d', $raw, $timezone );
	if ( ! $date instanceof DateTimeImmutable || $date->format( 'Y-m-d' ) !== $raw ) {
		return null;
	}
	$year = (int) $date->format( 'Y' );
	return ( $year >= 1970 && $year <= 2100 ) ? $date : null;
}

/**
 * The first and last month (Y-m) the calendar may show: one empty month
 * before the first event and one after the last (an event's end counts), and
 * always the current month. Without this a crawler could follow Next to the
 * year 2100. Cached until an event changes.
 *
 * @return array{min:string,max:string}
 */
function npmp_calendar_date_bounds() {
	$timezone = wp_timezone();
	$current  = ( new DateTimeImmutable( 'now', $timezone ) )->format( 'Y-m' );

	$cached = get_transient( 'npmp_calendar_bounds' );
	if ( ! is_array( $cached ) || ! array_key_exists( 'first', $cached ) ) {
		global $wpdb;
		// An event's end counts toward the last month only when it falls
		// within a year of its start, so one event with an end date in the
		// year 9999 can't stretch the calendar (and its Next links) that far.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Cached in a transient just below.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT MIN(s.meta_value) AS first_start, MAX(s.meta_value) AS last_start,
					MAX(CASE WHEN e.meta_value <= DATE_ADD(s.meta_value, INTERVAL 1 YEAR) THEN e.meta_value END) AS last_end
				FROM {$wpdb->posts} p
				INNER JOIN {$wpdb->postmeta} s ON s.post_id = p.ID AND s.meta_key = %s AND s.meta_value <> ''
				LEFT JOIN {$wpdb->postmeta} e ON e.post_id = p.ID AND e.meta_key = %s AND e.meta_value <> ''
				WHERE p.post_type = %s AND p.post_status = %s",
				'_npmp_event_start',
				'_npmp_event_end',
				'npmp_event',
				'publish'
			),
			ARRAY_A
		);
		$month = static function ( $row, $key ) {
			return ( is_array( $row ) && ! empty( $row[ $key ] ) && preg_match( '/^\d{4}-\d{2}/', (string) $row[ $key ] ) ) ? substr( (string) $row[ $key ], 0, 7 ) : '';
		};
		$first = $month( $row, 'first_start' );
		$last  = max( $month( $row, 'last_start' ), $month( $row, 'last_end' ) );
		$cached = array(
			'first' => $first,
			'last'  => $last,
		);
		set_transient( 'npmp_calendar_bounds', $cached, DAY_IN_SECONDS );
	}

	$min = $current;
	$max = $current;
	if ( '' !== $cached['first'] ) {
		$lo  = ( new DateTimeImmutable( $cached['first'] . '-01' ) )->modify( '-1 month' )->format( 'Y-m' );
		$min = min( $min, $lo );
	}
	if ( '' !== $cached['last'] ) {
		$hi  = ( new DateTimeImmutable( $cached['last'] . '-01' ) )->modify( '+1 month' )->format( 'Y-m' );
		$max = max( $max, $hi );
	}

	/**
	 * Filter the months the calendar may show.
	 *
	 * @param array $bounds min and max, both Y-m.
	 */
	$bounds = apply_filters( 'npmp_calendar_date_bounds', array( 'min' => $min, 'max' => $max ) );
	return ( is_array( $bounds ) && isset( $bounds['min'], $bounds['max'] ) ) ? array( 'min' => (string) $bounds['min'], 'max' => (string) $bounds['max'] ) : array( 'min' => $min, 'max' => $max );
}

/**
 * Whether a date's month sits inside npmp_calendar_date_bounds().
 *
 * @param DateTimeInterface $date Date to test.
 * @return bool
 */
function npmp_calendar_date_in_range( $date ) {
	$bounds = npmp_calendar_date_bounds();
	$key    = $date->format( 'Y-m' );
	return $key >= $bounds['min'] && $key <= $bounds['max'];
}

/**
 * Forget the cached bounds when an event's dates, status, or existence change.
 *
 * @return void
 */
function npmp_calendar_flush_bounds() {
	delete_transient( 'npmp_calendar_bounds' );
}

/**
 * Drop the cached bounds when an event date meta key changes.
 *
 * @param int|array $unused  Meta ID or IDs.
 * @param int       $post_id Post ID.
 * @param string    $key     Meta key.
 * @return void
 */
function npmp_calendar_flush_bounds_on_meta( $unused, $post_id, $key ) {
	if ( '_npmp_event_start' === $key || '_npmp_event_end' === $key ) {
		npmp_calendar_flush_bounds();
	}
}
add_action( 'added_post_meta', 'npmp_calendar_flush_bounds_on_meta', 10, 3 );
add_action( 'updated_post_meta', 'npmp_calendar_flush_bounds_on_meta', 10, 3 );
add_action( 'deleted_post_meta', 'npmp_calendar_flush_bounds_on_meta', 10, 3 );
add_action( 'transition_post_status', 'npmp_calendar_flush_bounds' );
add_action( 'before_delete_post', 'npmp_calendar_flush_bounds' );

/**
 * The calendar's URL parameters on this request, raw.
 *
 * @return array{view:?string,date:?string,month:?string,groups:bool}
 */
function npmp_calendar_request_params() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Read-only display parameters, validated by the caller.
	$get = static function ( $key ) {
		if ( ! isset( $_GET[ $key ] ) ) {
			return null;
		}
		$value = wp_unslash( $_GET[ $key ] );
		return is_string( $value ) ? $value : '';
	};
	$out = array(
		'view'   => $get( 'npmp_view' ),
		'date'   => $get( 'npmp_date' ),
		'month'  => $get( 'npmp_month' ),
		'groups' => isset( $_GET['npmp_groups'] ),
	);
	// phpcs:enable
	return $out;
}

/**
 * True when the request carries any calendar parameter.
 *
 * @return bool
 */
function npmp_calendar_request_has_params() {
	$p = npmp_calendar_request_params();
	return null !== $p['view'] || null !== $p['date'] || null !== $p['month'] || $p['groups'];
}

/**
 * True when every calendar parameter on the request is valid: a known view,
 * a real date and legacy month inside the bounds. A request with no
 * parameters is valid.
 *
 * @return bool
 */
function npmp_calendar_request_is_valid() {
	$p        = npmp_calendar_request_params();
	$timezone = wp_timezone();

	if ( null !== $p['view'] && ! in_array( $p['view'], array( 'month', 'week', 'list' ), true ) ) {
		return false;
	}
	if ( null !== $p['date'] ) {
		$date = npmp_calendar_parse_date( sanitize_text_field( $p['date'] ), $timezone );
		if ( ! $date || ! npmp_calendar_date_in_range( $date ) ) {
			return false;
		}
	}
	if ( null !== $p['month'] ) {
		$date = npmp_calendar_parse_date( sanitize_text_field( $p['month'] ) . '-01', $timezone );
		if ( ! $date || ! npmp_calendar_date_in_range( $date ) ) {
			return false;
		}
	}
	return true;
}

/**
 * Whether the page being requested shows the calendar: it holds the
 * shortcode or the block, or it is the page picked in the Events settings.
 * Decided before output, because the status code and robots meta go out first.
 *
 * @return bool
 */
function npmp_calendar_request_has_calendar() {
	$found = false;
	if ( function_exists( 'is_singular' ) && is_singular() ) {
		$post = get_queried_object();
		if ( $post instanceof WP_Post ) {
			$content = (string) $post->post_content;
			$found   = has_shortcode( $content, 'npmp_calendar' ) || has_block( 'nonprofit-manager/calendar', $content ) || ( (int) get_option( 'npmp_calendar_page_id', 0 ) === (int) $post->ID );
		}
	}
	/**
	 * Filter whether this request renders the calendar (for a page builder or
	 * theme template that prints it without the shortcode or block).
	 *
	 * @param bool $found Detected by the plugin.
	 */
	return (bool) apply_filters( 'npmp_calendar_request_has_calendar', $found );
}

/**
 * Answer a calendar page with a bad parameter as a 404 (an unknown view, a
 * malformed date, or a month outside the events' range), and tell crawlers
 * not to index a good parameter view. The base page gets no directive here.
 * Crawlers had followed Next to the year 2039, 2,144 URLs on one site, and
 * every one answered 200. A 404 (the newsletter archive's pattern) says the
 * page doesn't exist, where a 301 to the base page would hand the same month
 * to anyone who bookmarked a bad URL.
 *
 * @return void
 */
function npmp_calendar_template_redirect() {
	if ( ! npmp_calendar_request_has_params() || ! npmp_calendar_request_has_calendar() ) {
		return;
	}
	if ( ! npmp_calendar_request_is_valid() ) {
		global $wp_query;
		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();
		// Otherwise core may guess a post from the slug and 301 to it.
		remove_action( 'template_redirect', 'redirect_canonical' );
		return;
	}
	// A header, because an SEO plugin prints its own robots meta tag.
	if ( ! headers_sent() ) {
		header( 'X-Robots-Tag: noindex, follow' );
	}
}
add_action( 'template_redirect', 'npmp_calendar_template_redirect', 1 );

/**
 * Robots meta for a calendar parameter view: noindex, follow.
 *
 * @param array $robots Directives.
 * @return array
 */
function npmp_calendar_filter_robots( $robots ) {
	if ( npmp_calendar_request_has_params() && npmp_calendar_request_has_calendar() ) {
		unset( $robots['index'] );
		$robots['noindex'] = true;
		$robots['follow']  = true;
	}
	return $robots;
}
add_filter( 'wp_robots', 'npmp_calendar_filter_robots', PHP_INT_MAX );

/**
 * First day of the week containing $date, honoring the WordPress start_of_week.
 *
 * @param DateTimeImmutable $date          Any date in the target week.
 * @param int               $start_of_week 0 (Sun) – 6 (Sat).
 * @return DateTimeImmutable
 */
function npmp_calendar_week_start( $date, $start_of_week ) {
	$offset = ( 7 + (int) $date->format( 'w' ) - $start_of_week ) % 7;
	return $date->setTime( 0, 0, 0 )->modify( '-' . $offset . ' days' );
}

/**
 * Localized weekday labels indexed 0 (Sunday) – 6 (Saturday).
 *
 * @return array
 */
function npmp_calendar_weekday_labels() {
	return array(
		__( 'Sunday', 'nonprofit-manager' ),
		__( 'Monday', 'nonprofit-manager' ),
		__( 'Tuesday', 'nonprofit-manager' ),
		__( 'Wednesday', 'nonprofit-manager' ),
		__( 'Thursday', 'nonprofit-manager' ),
		__( 'Friday', 'nonprofit-manager' ),
		__( 'Saturday', 'nonprofit-manager' ),
	);
}

/**
 * One weekday column heading for the month and week grids.
 *
 * Phones show the short name ("Wed"), since a full "Wednesday" can't fit a
 * seventh of a 375px screen and ran into the next column. Screen readers
 * always hear the full name.
 *
 * @param int $index 0 (Sunday) - 6 (Saturday).
 * @return string
 */
function npmp_calendar_weekday_heading( $index ) {
	global $wp_locale;

	$index  = ( (int) $index % 7 + 7 ) % 7;
	$labels = npmp_calendar_weekday_labels();
	$full   = $labels[ $index ];
	$short  = ( $wp_locale instanceof WP_Locale ) ? $wp_locale->get_weekday_abbrev( $wp_locale->get_weekday( $index ) ) : '';
	if ( '' === (string) $short ) {
		$short = function_exists( 'mb_substr' ) ? mb_substr( $full, 0, 3 ) : substr( $full, 0, 3 );
	}

	return '<th scope="col" abbr="' . esc_attr( $full ) . '">'
		. '<span class="npmp-calendar-weekday-full">' . esc_html( $full ) . '</span>'
		. '<span class="npmp-calendar-weekday-short" aria-hidden="true">' . esc_html( $short ) . '</span>'
		. '</th>';
}

/**
 * Render the toolbar: date navigation, period title, and view-switch tabs.
 *
 * @param string            $view     Current view.
 * @param DateTimeImmutable $anchor   Anchor date.
 * @param DateTimeZone      $timezone Site timezone.
 * @param string            $category   Active category.
 * @param bool              $show_print Whether to add the Print or save as PDF button.
 * @return string
 */
function npmp_calendar_render_toolbar( $view, $anchor, $timezone, $category, $show_print = false ) {
	$today = new DateTimeImmutable( 'today', $timezone );

	if ( 'week' === $view ) {
		$start_of_week = (int) get_option( 'start_of_week', 0 );
		$week_start    = npmp_calendar_week_start( $anchor, $start_of_week );
		$week_end      = $week_start->modify( '+6 days' );
		$title         = wp_date( 'M j', $week_start->getTimestamp(), $timezone ) . ' – ' . wp_date( 'M j, Y', $week_end->getTimestamp(), $timezone );
		$prev          = $anchor->modify( '-1 week' );
		$next          = $anchor->modify( '+1 week' );
	} elseif ( 'list' === $view ) {
		$title = npmp_calendar_list_title();
		$prev  = null;
		$next  = null;
	} else {
		$title = wp_date( 'F Y', $anchor->getTimestamp(), $timezone );
		$prev  = $anchor->modify( 'first day of -1 month' );
		$next  = $anchor->modify( 'first day of +1 month' );
	}

	$views = array(
		'month' => __( 'Month', 'nonprofit-manager' ),
		'week'  => __( 'Week', 'nonprofit-manager' ),
		'list'  => __( 'List', 'nonprofit-manager' ),
	);

	$html = '<div class="npmp-calendar-toolbar">';

	if ( null !== $prev && null !== $next ) {
		$prev_year = $anchor->modify( '-1 year' );
		$next_year = $anchor->modify( '+1 year' );
		// Past the last event month (or before the first) a link becomes a
		// dead button, so a crawler can't walk the calendar to the year 2100.
		// Every link carries rel="nofollow" for the same reason.
		$link = static function ( $target, $glyph, $label, $class = '' ) use ( $view ) {
			$class_attr = '' === $class ? '' : ' class="' . esc_attr( $class ) . '"';
			if ( ! npmp_calendar_date_in_range( $target ) ) {
				// role="link" makes aria-label and aria-disabled valid on a span.
				return '<span' . $class_attr . ' role="link" aria-disabled="true" aria-label="' . esc_attr( $label ) . '" title="' . esc_attr( $label ) . '">' . $glyph . '</span>';
			}
			// rel goes last: Pro's rig reads href="..." aria-label="Next" side by side.
			return '<a' . $class_attr . ' href="' . esc_url( npmp_calendar_nav_url( $view, $target ) ) . '" aria-label="' . esc_attr( $label ) . '" title="' . esc_attr( $label ) . '" rel="nofollow">' . $glyph . '</a>';
		};
		$html .= '<div class="npmp-calendar-nav">';
		$html .= $link( $prev_year, '&laquo;', __( 'Previous year', 'nonprofit-manager' ) );
		$html .= $link( $prev, '&lsaquo;', __( 'Previous', 'nonprofit-manager' ) );
		$html .= '<a class="npmp-cal-today" href="' . esc_url( npmp_calendar_nav_url( $view, $today ) ) . '" rel="nofollow">' . esc_html__( 'Today', 'nonprofit-manager' ) . '</a>';
		$html .= $link( $next, '&rsaquo;', __( 'Next', 'nonprofit-manager' ) );
		$html .= $link( $next_year, '&raquo;', __( 'Next year', 'nonprofit-manager' ) );
		$html .= '</div>';
	}

	$html .= '<h2 class="npmp-calendar-title">' . esc_html( $title ) . '</h2>';

	$html .= '<div class="npmp-calendar-views">';
	foreach ( $views as $key => $label ) {
		$current = ( $key === $view ) ? ' aria-current="true"' : '';
		$html   .= '<a href="' . esc_url( npmp_calendar_nav_url( $key, $anchor ) ) . '" rel="nofollow"' . $current . '>' . esc_html( $label ) . '</a>';
	}
	$html .= '</div>';

	if ( $show_print ) {
		$html .= npmp_calendar_print_button_html();
	}

	$html .= '</div>';

	return $html;
}

/**
 * Render the month grid.
 *
 * @param DateTimeImmutable $anchor   Any date in the target month.
 * @param DateTimeZone      $timezone Site timezone.
 * @param string            $category Optional category filter.
 * @param array             $context  Query context for npmp_events_query_args.
 * @return string
 */
function npmp_calendar_render_month_view( $anchor, $timezone, $category, $context = array() ) {
	$first         = $anchor->modify( 'first day of this month' )->setTime( 0, 0, 0 );
	$last          = $anchor->modify( 'last day of this month' );
	$events_by_day = npmp_calendar_query_events_by_day( $first, $last, $category, $timezone, array_merge( (array) $context, array( 'view' => 'month' ) ) );

	$today_key     = wp_date( 'Y-m-d', time(), $timezone );
	$start_of_week = (int) get_option( 'start_of_week', 0 );
	$days_in_month = (int) $anchor->format( 't' );
	$month_key     = $anchor->format( 'Y-m' );

	$offset = ( 7 + (int) $first->format( 'w' ) - $start_of_week ) % 7;

	$html = '<table class="npmp-calendar-table"><thead><tr>';
	for ( $i = 0; $i < 7; $i++ ) {
		$html .= npmp_calendar_weekday_heading( $start_of_week + $i );
	}
	$html .= '</tr></thead><tbody><tr>';

	for ( $blank = 0; $blank < $offset; $blank++ ) {
		$html .= '<td class="npmp-calendar-day npmp-calendar-day--pad"></td>';
	}

	$cell = $offset;
	for ( $day = 1; $day <= $days_in_month; $day++ ) {
		$day_key = sprintf( '%s-%02d', $month_key, $day );
		$classes = array( 'npmp-calendar-day' );
		if ( ! empty( $events_by_day[ $day_key ] ) ) {
			$classes[] = 'npmp-calendar-day--has-events';
		}
		if ( $day_key === $today_key ) {
			$classes[] = 'npmp-calendar-day--today';
		}

		$html .= '<td class="' . esc_attr( implode( ' ', $classes ) ) . '">';
		$html .= '<div class="npmp-calendar-day-number">' . esc_html( $day ) . '</div>';
		$html .= npmp_calendar_day_events_html( $events_by_day[ $day_key ] ?? array(), $day_key, $timezone );
		$html .= '</td>';

		$cell++;
		if ( 0 === $cell % 7 && $day < $days_in_month ) {
			$html .= '</tr><tr>';
		}
	}

	if ( 0 !== $cell % 7 ) {
		for ( $pad = $cell % 7; $pad < 7; $pad++ ) {
			$html .= '<td class="npmp-calendar-day npmp-calendar-day--pad"></td>';
		}
	}

	$html .= '</tr></tbody></table>';

	return $html;
}

/**
 * Render a single-week grid.
 *
 * @param DateTimeImmutable $anchor   Any date in the target week.
 * @param DateTimeZone      $timezone Site timezone.
 * @param string            $category Optional category filter.
 * @param array             $context  Query context for npmp_events_query_args.
 * @return string
 */
function npmp_calendar_render_week_view( $anchor, $timezone, $category, $context = array() ) {
	$start_of_week = (int) get_option( 'start_of_week', 0 );
	$week_start    = npmp_calendar_week_start( $anchor, $start_of_week );
	$week_end      = $week_start->modify( '+6 days' );
	$events_by_day = npmp_calendar_query_events_by_day( $week_start, $week_end, $category, $timezone, array_merge( (array) $context, array( 'view' => 'week' ) ) );

	$today_key = wp_date( 'Y-m-d', time(), $timezone );

	$html = '<table class="npmp-calendar-table"><thead><tr>';
	for ( $i = 0; $i < 7; $i++ ) {
		$html .= npmp_calendar_weekday_heading( $start_of_week + $i );
	}
	$html .= '</tr></thead><tbody><tr>';

	for ( $i = 0; $i < 7; $i++ ) {
		$day     = $week_start->modify( '+' . $i . ' days' );
		$day_key = $day->format( 'Y-m-d' );
		$classes = array( 'npmp-calendar-day' );
		if ( ! empty( $events_by_day[ $day_key ] ) ) {
			$classes[] = 'npmp-calendar-day--has-events';
		}
		if ( $day_key === $today_key ) {
			$classes[] = 'npmp-calendar-day--today';
		}

		$html .= '<td class="' . esc_attr( implode( ' ', $classes ) ) . '">';
		$html .= '<div class="npmp-calendar-day-number">';
		$html .= '<span class="npmp-calendar-weekday-name">' . esc_html( wp_date( 'D', $day->getTimestamp(), $timezone ) ) . '</span>';
		$html .= '<span class="npmp-calendar-weekday-date">' . esc_html( wp_date( 'j', $day->getTimestamp(), $timezone ) ) . '</span>';
		$html .= '</div>';
		$html .= npmp_calendar_day_events_html( $events_by_day[ $day_key ] ?? array(), $day_key, $timezone );
		$html .= '</td>';
	}

	$html .= '</tr></tbody></table>';

	return $html;
}

/**
 * Title for the calendar's list view, on screen and on the printout.
 *
 * With "Include past events in the list view" on, the list holds past
 * events too, so "Upcoming events" would be wrong.
 *
 * @return string
 */
function npmp_calendar_list_title() {
	return get_option( 'npmp_calendar_list_show_past', 0 ) ? __( 'Events', 'nonprofit-manager' ) : __( 'Upcoming events', 'nonprofit-manager' );
}

/**
 * Render the upcoming-events list view, honoring the admin display options.
 *
 * @param string $category Optional category filter.
 * @param array  $context  Query context for npmp_events_query_args.
 * @return string
 */
function npmp_calendar_render_list_view( $category, $context = array() ) {
	$limit = (int) get_option( 'npmp_calendar_list_limit', 10 );
	if ( $limit < 1 ) {
		$limit = 10;
	}
	// "Include past events in the list view": past and upcoming together.
	$past = get_option( 'npmp_calendar_list_show_past', 0 ) ? 'all' : 'false';

	// Attributes an add-on registered on the calendar (Pro's group) pass on to
	// the list when the events loop accepts them too.
	$extra = array_diff_key( isset( $context['atts'] ) ? (array) $context['atts'] : array(), npmp_calendar_core_atts() );

	$atts = shortcode_atts(
		npmp_events_shortcode_defaults(),
		array_merge(
			$extra,
			array(
				'category' => $category,
				'limit'    => $limit,
				'past'     => $past,
				// The calendar's own list view stays a plain list in date order.
				'layout'   => 'list',
				'order'    => 'asc',
				'image'    => 'no',
			)
		),
		'npmp_events'
	);

	$context = array_merge(
		array(
			'source'   => 'calendar',
			'category' => $category,
			'atts'     => $atts,
			'block'    => false,
		),
		(array) $context,
		// With past events on, upcoming events still come first (soonest
		// first), then past ones (newest first), so the limit never fills
		// with the oldest events.
		array(
			'view'           => 'list',
			'upcoming_first' => 'all' === $past,
		)
	);

	// Embedded: the calendar around it carries the print button and header.
	return npmp_events_loop_render( $atts, false, true, $context );
}

/**
 * Default [npmp_events] attributes.
 *
 * @return array
 */
function npmp_events_shortcode_defaults() {
	$defaults = npmp_events_core_atts();
	/**
	 * Filter the attributes [npmp_events] and the Events block accept.
	 * shortcode_atts() drops any attribute that isn't here, so Pro adds
	 * `'group' => ''` to accept `[npmp_events group="art"]`. Attributes you
	 * add reach `npmp_events_query_args` in `$context['atts']`.
	 *
	 * @param array $defaults category, limit, past, layout, columns, order,
	 *                        ratio, image, excerpt, excerpt_length, date,
	 *                        location, readmore, print.
	 */
	$filtered = apply_filters( 'npmp_events_shortcode_defaults', $defaults );
	return array_merge( $defaults, is_array( $filtered ) ? $filtered : array() );
}

/**
 * The events list's own attributes, before add-ons extend them.
 *
 * @return array
 */
function npmp_events_core_atts() {
	return array(
		'category'       => '',
		'limit'          => -1,
		'past'           => 'false',
		// Display options. Blank means "use the saved Events setting".
		'layout'         => '',
		'columns'        => '',
		'order'          => '',
		'ratio'          => '',
		'image'          => '',
		'excerpt'        => '',
		'excerpt_length' => '',
		'date'           => '',
		'location'       => '',
		'readmore'       => '',
		// Blank follows the Calendar Settings checkbox, "no" hides the
		// Print or save as PDF button on this list, "yes" shows it.
		'print'          => '',
	);
}

/**
 * Shortcode handler for displaying events.
 *
 * @param array $atts Shortcode attributes.
 * @return string
 */
function npmp_events_shortcode( $atts ) {
	$atts = shortcode_atts( npmp_events_shortcode_defaults(), $atts, 'npmp_events' );

	return npmp_events_loop_render( $atts );
}
add_shortcode( 'npmp_events', 'npmp_events_shortcode' );
add_shortcode( 'npmp_calendar', 'npmp_calendar_shortcode' );

/**
 * Enqueue the front-end calendar stylesheet, but only on pages that actually
 * show a calendar or event list, so it never loads site-wide.
 *
 * @return void
 */
function npmp_calendar_enqueue_styles() {
	if ( is_admin() ) {
		return;
	}

	$load = is_singular( 'npmp_event' ) || is_post_type_archive( 'npmp_event' );

	if ( ! $load && is_singular() ) {
		$post = get_post();
		if ( $post instanceof WP_Post ) {
			if (
				has_shortcode( $post->post_content, 'npmp_calendar' )
				|| has_shortcode( $post->post_content, 'npmp_events' )
				|| has_block( 'nonprofit-manager/calendar', $post )
				|| has_block( 'nonprofit-manager/events', $post )
			) {
				$load = true;
			} elseif ( (int) get_option( 'npmp_calendar_page_id', 0 ) === $post->ID ) {
				$load = true;
			}
		}
	}

	if ( ! $load ) {
		return;
	}

	$rel         = 'assets/css/npmp-calendar.css';
	$plugin_file = dirname( __DIR__ ) . '/nonprofit-manager.php';
	wp_enqueue_style(
		'npmp-calendar',
		plugins_url( $rel, $plugin_file ),
		array(),
		function_exists( 'npmp_get_asset_version' ) ? npmp_get_asset_version( $rel ) : null
	);
	$inline = npmp_calendar_inline_css();
	if ( '' !== $inline ) {
		wp_add_inline_style( 'npmp-calendar', $inline );
	}
}
add_action( 'wp_enqueue_scripts', 'npmp_calendar_enqueue_styles' );

/**
 * Saved calendar appearance values that add-ons keep (Pro's custom CSS).
 *
 * @return array
 */
function npmp_calendar_appearance() {
	$saved = get_option( 'npmp_calendar_appearance', array() );
	return is_array( $saved ) ? $saved : array();
}

/**
 * CSS printed after the calendar stylesheet, only where it loads.
 *
 * Free adds nothing. Pro adds its category colors and the custom CSS from
 * Calendar Settings through the npmp_calendar_inline_css filter.
 *
 * @return string
 */
function npmp_calendar_inline_css() {
	/**
	 * Filter the CSS printed after the calendar stylesheet.
	 *
	 * @param string $css        CSS, empty in Free.
	 * @param array  $appearance npmp_calendar_appearance().
	 */
	return trim( (string) apply_filters( 'npmp_calendar_inline_css', '', npmp_calendar_appearance() ) );
}

/**
 * Save the appearance values posted with Calendar Settings.
 *
 * Starts from what's saved, so turning Pro off and saving keeps Pro's custom
 * CSS for when it comes back.
 *
 * @param array $incoming Raw npmp_calendar_appearance from the form.
 * @return array The saved values.
 */
function npmp_calendar_save_appearance( $incoming ) {
	/**
	 * Filter the appearance values before they're saved. Each add-on
	 * sanitizes its own keys from $incoming.
	 *
	 * @param array $clean    Values to save.
	 * @param array $incoming Raw posted values.
	 */
	$clean = apply_filters( 'npmp_calendar_save_appearance', npmp_calendar_appearance(), is_array( $incoming ) ? $incoming : array() );
	$clean = is_array( $clean ) ? $clean : array();
	update_option( 'npmp_calendar_appearance', $clean, false );
	return $clean;
}

/**
 * Append event details on single event pages.
 *
 * @param string $content Post content.
 * @return string
 */
function npmp_append_event_details_to_content( $content ) {
	if ( ! is_singular( 'npmp_event' ) || ! in_the_loop() || ! is_main_query() ) {
		return $content;
	}

	$details = npmp_get_event_details( get_the_ID() );

	$date_label = npmp_format_event_datetime( $details );
	$location   = $details['location'] ?? '';
	$url        = $details['url'] ?? '';

	$meta = '<section class="npmp-event-details">';
	$meta .= '<h2>' . esc_html__( 'Event Details', 'nonprofit-manager' ) . '</h2><ul>';

	if ( $date_label ) {
		$meta .= '<li><strong>' . esc_html__( 'When:', 'nonprofit-manager' ) . '</strong> ' . wp_kses_post( $date_label ) . '</li>';
	}

	if ( $location ) {
		$meta .= '<li><strong>' . esc_html__( 'Where:', 'nonprofit-manager' ) . '</strong> ' . esc_html( $location ) . '</li>';
	}

	if ( $url ) {
		$meta .= '<li><strong>' . esc_html__( 'More information:', 'nonprofit-manager' ) . '</strong> <a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html( $url ) . '</a></li>';
	}

	// Blank already when the event keeps its meeting details for emails.
	if ( ! empty( $details['meeting_id'] ) ) {
		$meta .= '<li><strong>' . esc_html__( 'Meeting ID:', 'nonprofit-manager' ) . '</strong> ' . esc_html( $details['meeting_id'] ) . '</li>';
	}

	if ( ! empty( $details['passcode'] ) ) {
		$meta .= '<li><strong>' . esc_html__( 'Passcode:', 'nonprofit-manager' ) . '</strong> ' . esc_html( $details['passcode'] ) . '</li>';
	}

	$meta .= '</ul></section>';

	return $content . $meta;
}
add_filter( 'the_content', 'npmp_append_event_details_to_content' );

/**
 * Show an event's featured image uncropped on its own page.
 *
 * Themes print the featured image at the default `post-thumbnail` size, and
 * many hard-crop that size (840x560, say). On the single page of an event we
 * swap the default for the original upload (`full`), so the theme prints the
 * whole image with a srcset. A size the theme named itself stays, and so does
 * every list, calendar, email, other post type, and thumbnail of another post
 * printed on the same page. No size is registered and nothing is regenerated.
 *
 * @param string|int[] $size    Size the theme asked for.
 * @param int          $post_id Post the thumbnail belongs to.
 * @return string|int[]
 */
function npmp_event_featured_image_size( $size, $post_id = 0 ) {
	$post_id = (int) $post_id;
	if ( $post_id < 1 || is_admin() || is_feed() || 'npmp_event' !== get_post_type( $post_id ) ) {
		return $size;
	}
	if ( ! is_singular( 'npmp_event' ) || (int) get_queried_object_id() !== $post_id ) {
		return $size;
	}

	$picked = ( 'post-thumbnail' === $size ) ? 'full' : $size;

	/**
	 * Filter the featured image size on a single event page.
	 *
	 * Return the theme's size to keep it, or any registered size to force it.
	 *
	 * @param string|int[] $picked  Size we picked: `full` when the theme asked for
	 *                              `post-thumbnail`, otherwise the theme's own size.
	 * @param int          $post_id Event ID.
	 * @param string|int[] $size    Size the theme asked for.
	 */
	return apply_filters( 'npmp_event_featured_image_size', $picked, $post_id, $size );
}
add_filter( 'post_thumbnail_size', 'npmp_event_featured_image_size', 10, 2 );

/**
 * Whether the single event page shows its whole featured image in a block
 * theme's Featured Image block.
 *
 * On by default. Returning the theme's size from npmp_event_featured_image_size
 * turns it off along with the full-size file, and npmp_event_featured_image_uncrop
 * turns it off alone.
 *
 * @param int $post_id Event ID.
 * @return bool
 */
function npmp_event_featured_image_uncrops( $post_id ) {
	$full = 'full' === apply_filters( 'npmp_event_featured_image_size', 'full', (int) $post_id, 'post-thumbnail' );

	/**
	 * Filter whether a single event page drops the Featured Image block's
	 * aspect ratio and height, so the block shows the whole image.
	 *
	 * @param bool $uncrop  True unless npmp_event_featured_image_size keeps the theme's size.
	 * @param int  $post_id Event ID.
	 */
	return (bool) apply_filters( 'npmp_event_featured_image_uncrop', $full, (int) $post_id );
}

/**
 * Depth of Query Loop post templates we're inside, so a list of events on an
 * event's page keeps its crop.
 *
 * @param int $change +1 entering a post template, -1 leaving, 0 to read.
 * @return int
 */
function npmp_event_image_loop_depth( $change = 0 ) {
	static $depth = 0;
	$depth = max( 0, $depth + (int) $change );
	return $depth;
}

/**
 * Show the whole featured image on a single event page in a block theme.
 *
 * The Featured Image block crops through its aspectRatio (and height)
 * attributes with object-fit: cover, so Twenty Twenty-Five's 3/2 cut the top
 * and bottom off a wide poster even after we served the full file. For the
 * queried event only, outside any Query Loop, we drop those two attributes
 * before the block renders. Archives, lists, other posts, and a sizeSlug the
 * theme set keep what they had.
 *
 * @param array $parsed_block Block being rendered.
 * @return array
 */
function npmp_event_featured_image_block_data( $parsed_block ) {
	$name = isset( $parsed_block['blockName'] ) ? (string) $parsed_block['blockName'] : '';
	if ( 'core/post-template' === $name ) {
		npmp_event_image_loop_depth( 1 );
		return $parsed_block;
	}
	if ( 'core/post-featured-image' !== $name || npmp_event_image_loop_depth() > 0 ) {
		return $parsed_block;
	}
	if ( is_admin() || is_feed() || ! is_singular( 'npmp_event' ) ) {
		return $parsed_block;
	}
	$event_id = (int) get_queried_object_id();
	if ( $event_id < 1 || (int) get_the_ID() !== $event_id || ! npmp_event_featured_image_uncrops( $event_id ) ) {
		return $parsed_block;
	}
	$attrs = isset( $parsed_block['attrs'] ) && is_array( $parsed_block['attrs'] ) ? $parsed_block['attrs'] : array();
	unset( $attrs['aspectRatio'], $attrs['height'] );
	$parsed_block['attrs'] = $attrs;
	return $parsed_block;
}
add_filter( 'render_block_data', 'npmp_event_featured_image_block_data', 10, 1 );

/**
 * Leave a Query Loop post template (pairs with npmp_event_featured_image_block_data()).
 *
 * @param string $content Rendered block.
 * @return string
 */
function npmp_event_image_leave_loop( $content ) {
	npmp_event_image_loop_depth( -1 );
	return $content;
}
add_filter( 'render_block_core/post-template', 'npmp_event_image_leave_loop', 10, 1 );

/**
 * Output an iCal feed when requested via ?npmp-ical=1.
 *
 * @return void
 */
function npmp_maybe_render_ical_feed() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public iCal feed intentionally responds to a query parameter.
	if ( empty( $_GET['npmp-ical'] ) || '1' !== sanitize_text_field( wp_unslash( $_GET['npmp-ical'] ) ) ) {
		return;
	}

	$args = array(
		'post_type'      => 'npmp_event',
		'post_status'    => 'publish',
		'posts_per_page' => -1,
		'orderby'        => 'meta_value',
		// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- iCal feed ordering relies on event start meta.
		'meta_key'       => '_npmp_event_start',
		'order'          => 'ASC',
	);

	// ?category= narrows the feed here, and Pro narrows it to one group
	// (?npmp-ical=1&group=art) in the filter. A narrowed feed caches under its
	// own key, tied to a counter that every event save bumps, so it never
	// serves the whole feed's copy.
	$filtered  = npmp_events_filter_query_args(
		npmp_calendar_ical_category_args( $args, isset( $_GET['category'] ) ? wp_unslash( $_GET['category'] ) : '' ), // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Public read-only feed. sanitize_title() on each slug.
		array(
			'source'   => 'ical',
			'view'     => 'list',
			'category' => '',
			'atts'     => wp_unslash( $_GET ), // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Public read-only feed. Listeners sanitize what they read.
			'block'    => false,
		)
	);
	$cache_key = 'npmp_ical_feed';
	if ( $filtered !== $args ) {
		$cache_key = 'npmp_ical_feed_' . absint( get_option( 'npmp_ical_feed_gen', 0 ) ) . '_' . substr( md5( (string) wp_json_encode( $filtered ) ), 0, 12 );
		$args      = $filtered;
	}

	// This endpoint is public and rebuilt the full feed from an unbounded
	// query on every hit. Calendar apps poll iCal URLs on a schedule, so
	// serve a short-lived cached copy instead.
	$cached = get_transient( $cache_key );
	if ( false !== $cached ) {
		header( 'Content-Type: text/calendar; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=events.ics' );
		echo $cached; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Pre-built iCal payload assembled from escaped fields below.
		exit;
	}

	$events = get_posts( $args );

	header( 'Content-Type: text/calendar; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename=events.ics' );

	$vevents = '';
	foreach ( $events as $event ) {
		// Public details only: an event that keeps its meeting link for emails
		// gets it blank here (npmp_event_meeting_public()).
		$vevents .= npmp_ics_vevent( npmp_event_ics_data( $event, npmp_get_event_details( $event->ID ) ) );
	}
	$output = npmp_ics_calendar( $vevents );

	// Cache for 15 minutes. Saving any event clears it immediately.
	set_transient( $cache_key, $output, 15 * MINUTE_IN_SECONDS );
	echo $output; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	exit;
}
add_action( 'init', 'npmp_maybe_render_ical_feed' );

/**
 * Render the Calendar settings page.
 *
 * @return void
 */
function npmp_render_event_settings_page() {

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'nonprofit-manager' ) );
	}

	$notices             = array();
	$current_calendar_id = absint( get_option( 'npmp_calendar_page_id', 0 ) );

	if (
		isset( $_POST['npmp_save_calendar_settings'] ) &&
		isset( $_POST['npmp_event_settings_nonce'] ) &&
		wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['npmp_event_settings_nonce'] ) ), 'npmp_save_calendar_settings' )
	) {
		$selected = isset( $_POST['npmp_calendar_page_id'] ) ? sanitize_text_field( wp_unslash( $_POST['npmp_calendar_page_id'] ) ) : '0';

		// Check if user selected "create_new"
		if ( 'create_new' === $selected ) {
			// Create a new page
			$page_id = wp_insert_post(
				array(
					'post_title'   => __( 'Events Calendar', 'nonprofit-manager' ),
					'post_status'  => 'publish',
					'post_type'    => 'page',
					'post_content' => "[npmp_calendar]\n\n[npmp_events limit=\"10\"]",
				)
			);

			if ( is_wp_error( $page_id ) ) {
				$notices[] = array(
					'type'    => 'error',
					'message' => $page_id->get_error_message(),
				);
			} else {
				update_option( 'npmp_calendar_page_id', absint( $page_id ) );
				$current_calendar_id = absint( $page_id );
				$notices[]           = array(
					'type'    => 'success',
					'message' => __( 'A new calendar page was created and set as the default.', 'nonprofit-manager' ),
				);
			}
		} else {
			update_option( 'npmp_calendar_page_id', absint( $selected ) );
			$current_calendar_id = absint( $selected );
			$notices[]           = array(
				'type'    => 'success',
				'message' => __( 'Calendar settings saved.', 'nonprofit-manager' ),
			);
		}

		// Display options (saved on every settings submit, nonce verified above).
		$view_choice = isset( $_POST['npmp_calendar_default_view'] ) ? sanitize_key( wp_unslash( $_POST['npmp_calendar_default_view'] ) ) : 'month';
		update_option( 'npmp_calendar_default_view', in_array( $view_choice, array( 'month', 'week', 'list' ), true ) ? $view_choice : 'month' );
		update_option( 'npmp_calendar_show_times', empty( $_POST['npmp_calendar_show_times'] ) ? 0 : 1 );
		$accent_choice = isset( $_POST['npmp_calendar_accent'] ) ? sanitize_hex_color( wp_unslash( $_POST['npmp_calendar_accent'] ) ) : '';
		update_option( 'npmp_calendar_accent', $accent_choice ? $accent_choice : '#0f766e' );
		update_option( 'npmp_calendar_list_limit', max( 1, absint( wp_unslash( $_POST['npmp_calendar_list_limit'] ?? 10 ) ) ) );
		update_option( 'npmp_calendar_list_show_past', empty( $_POST['npmp_calendar_list_show_past'] ) ? 0 : 1 );
		update_option( 'npmp_calendar_print_button', empty( $_POST['npmp_calendar_print_button'] ) ? 0 : 1 );
		update_option( 'npmp_calendar_subscribe_link', empty( $_POST['npmp_calendar_subscribe_link'] ) ? 0 : 1 );
		npmp_events_loop_save_from_post();
		npmp_calendar_save_appearance( isset( $_POST['npmp_calendar_appearance'] ) && is_array( $_POST['npmp_calendar_appearance'] ) ? wp_unslash( $_POST['npmp_calendar_appearance'] ) : array() ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each add-on sanitizes its own keys in npmp_calendar_save_appearance.
	}

	if (
		isset( $_POST['npmp_create_calendar_page'] ) &&
		isset( $_POST['npmp_event_create_nonce'] ) &&
		wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['npmp_event_create_nonce'] ) ), 'npmp_create_calendar_page' )
	) {
		$title = sanitize_text_field( wp_unslash( $_POST['npmp_calendar_page_title'] ?? __( 'Events Calendar', 'nonprofit-manager' ) ) );
		if ( '' === $title ) {
			$title = __( 'Events Calendar', 'nonprofit-manager' );
		}

		$page_id = wp_insert_post(
			array(
				'post_title'   => $title,
				'post_status'  => 'publish',
				'post_type'    => 'page',
				'post_content' => "[npmp_calendar]\n\n[npmp_events limit=\"10\"]",
			)
		);

		if ( is_wp_error( $page_id ) ) {
			$notices[] = array(
				'type'    => 'error',
				'message' => $page_id->get_error_message(),
			);
		} else {
			update_option( 'npmp_calendar_page_id', absint( $page_id ) );
			$current_calendar_id = absint( $page_id );
			$notices[]           = array(
				'type'    => 'success',
				'message' => __( 'A calendar page was created and set as the default destination.', 'nonprofit-manager' ),
			);
		}
	}

	echo '<div class="wrap npmp-admin-page">';
	npmp_admin_page_title( __( 'Calendar Settings', 'nonprofit-manager' ) );

	foreach ( $notices as $notice ) {
		$class = 'notice';
		if ( 'success' === $notice['type'] ) {
			$class .= ' notice-success';
		} elseif ( 'error' === $notice['type'] ) {
			$class .= ' notice-error';
		} else {
			$class .= ' notice-info';
		}
		echo '<div class="' . esc_attr( $class . ' is-dismissible' ) . '"><p>' . esc_html( $notice['message'] ) . '</p></div>';
	}

	// Calendar Settings Card
	echo '<div class="card npmp-settings-narrow">';
	echo '<h2 class="title">' . esc_html__( 'Calendar page and display', 'nonprofit-manager' ) . '</h2>';

	echo '<form method="post">';
	wp_nonce_field( 'npmp_save_calendar_settings', 'npmp_event_settings_nonce' );

	echo '<table class="form-table"><tbody>';
	echo '<tr>';
	echo '<th scope="row"><label for="npmp_calendar_page_id">' . esc_html__( 'Calendar page', 'nonprofit-manager' ) . '</label></th>';
	echo '<td>';
	echo '<p class="description npmp-flush-top">' . esc_html__( 'Select the WordPress page that should display your public events calendar.', 'nonprofit-manager' ) . '</p>';

	echo '<select name="npmp_calendar_page_id" id="npmp_calendar_page_id">';
	echo '<option value="0">' . esc_html__( '— Select a page —', 'nonprofit-manager' ) . '</option>';
	echo '<option value="create_new">' . esc_html__( 'Create a new page', 'nonprofit-manager' ) . '</option>';

	$pages = get_pages();
	foreach ( $pages as $page ) {
		echo '<option value="' . esc_attr( $page->ID ) . '"' . ( absint( $current_calendar_id ) === $page->ID ? ' selected="selected"' : '' ) . '>' . esc_html( $page->post_title ) . '</option>';
	}
	echo '</select>';

	if ( $current_calendar_id ) {
		$calendar_url = get_permalink( $current_calendar_id );
		if ( $calendar_url ) {
			echo '<p class="description">' . sprintf(
				/* translators: %1$s: Calendar page URL. */
				wp_kses_post( __( 'View your calendar: <a href="%1$s" target="_blank" rel="noopener">%1$s</a>', 'nonprofit-manager' ) ),
				esc_url( $calendar_url )
			) . '</p>';
		}
	}

	echo '</td>';
	echo '</tr>';

	// --- Display options ---
	$opt_view    = get_option( 'npmp_calendar_default_view', 'month' );
	$opt_times   = (int) get_option( 'npmp_calendar_show_times', 1 );
	$opt_accent  = sanitize_hex_color( (string) get_option( 'npmp_calendar_accent', '#0f766e' ) );
	$opt_accent  = $opt_accent ? $opt_accent : '#0f766e';
	$opt_limit   = (int) get_option( 'npmp_calendar_list_limit', 10 );
	$opt_past    = (int) get_option( 'npmp_calendar_list_show_past', 0 );
	$opt_print   = npmp_calendar_print_site_enabled() ? 1 : 0;
	$opt_sub     = (int) get_option( 'npmp_calendar_subscribe_link', 1 ) ? 1 : 0;
	$view_labels = array(
		'month' => __( 'Month grid', 'nonprofit-manager' ),
		'week'  => __( 'Week', 'nonprofit-manager' ),
		'list'  => __( 'List of upcoming events', 'nonprofit-manager' ),
	);

	echo '<tr>';
	echo '<th scope="row"><label for="npmp_calendar_default_view">' . esc_html__( 'Default view', 'nonprofit-manager' ) . '</label></th>';
	echo '<td><select name="npmp_calendar_default_view" id="npmp_calendar_default_view">';
	foreach ( $view_labels as $key => $label ) {
		echo '<option value="' . esc_attr( $key ) . '"' . selected( $opt_view, $key, false ) . '>' . esc_html( $label ) . '</option>';
	}
	echo '</select>';
	echo '<p class="description">' . esc_html__( 'How the calendar opens. Visitors can still switch with the Month / Week / List buttons.', 'nonprofit-manager' ) . '</p></td>';
	echo '</tr>';

	echo '<tr>';
	echo '<th scope="row">' . esc_html__( 'Event times', 'nonprofit-manager' ) . '</th>';
	echo '<td><label><input type="checkbox" name="npmp_calendar_show_times" value="1"' . checked( $opt_times, 1, false ) . '> ' . esc_html__( 'Show the start time next to each event', 'nonprofit-manager' ) . '</label></td>';
	echo '</tr>';

	echo '<tr>';
	echo '<th scope="row"><label for="npmp_calendar_accent">' . esc_html__( 'Highlight color', 'nonprofit-manager' ) . '</label></th>';
	echo '<td><input type="color" name="npmp_calendar_accent" id="npmp_calendar_accent" value="' . esc_attr( $opt_accent ) . '">';
	echo '<p class="description">' . esc_html__( 'Used for today, event chips, and buttons.', 'nonprofit-manager' ) . '</p></td>';
	echo '</tr>';

	echo '<tr>';
	echo '<th scope="row"><label for="npmp_calendar_list_limit">' . esc_html__( 'Events in list view', 'nonprofit-manager' ) . '</label></th>';
	echo '<td><input type="number" min="1" max="100" name="npmp_calendar_list_limit" id="npmp_calendar_list_limit" value="' . esc_attr( $opt_limit ) . '" class="small-text"></td>';
	echo '</tr>';

	echo '<tr>';
	echo '<th scope="row">' . esc_html__( 'Past events', 'nonprofit-manager' ) . '</th>';
	echo '<td><label><input type="checkbox" name="npmp_calendar_list_show_past" value="1"' . checked( $opt_past, 1, false ) . '> ' . esc_html__( 'Include past events in the list view', 'nonprofit-manager' ) . '</label></td>';
	echo '</tr>';

	echo '<tr>';
	echo '<th scope="row">' . esc_html__( 'Printing', 'nonprofit-manager' ) . '</th>';
	echo '<td><label><input type="checkbox" name="npmp_calendar_print_button" value="1"' . checked( $opt_print, 1, false ) . '> ' . esc_html__( 'Show a Print or save as PDF button on calendars', 'nonprofit-manager' ) . '</label>';
	echo '<p class="description">' . esc_html__( 'Visitors can print a calendar or event list, or save it as a PDF from the print dialog. Your theme\'s header, menus, and sidebars stay off the printout. To hide the button on one calendar, add print="no" to its shortcode.', 'nonprofit-manager' ) . '</p></td>';
	echo '</tr>';

	echo '<tr>';
	echo '<th scope="row">' . esc_html__( 'Subscribing', 'nonprofit-manager' ) . '</th>';
	echo '<td><label><input type="checkbox" name="npmp_calendar_subscribe_link" value="1"' . checked( $opt_sub, 1, false ) . '> ' . esc_html__( 'Show a Subscribe in your calendar app link on calendars', 'nonprofit-manager' ) . '</label>';
	echo '<p class="description">' . esc_html__( 'Visitors can add your events to Google Calendar, Apple Calendar, Outlook, and other apps. They see your changes the next time their app checks. A calendar with category="..." links to those categories only.', 'nonprofit-manager' ) . '</p></td>';
	echo '</tr>';

	npmp_events_loop_render_settings_rows();

	/**
	 * Print add-on rows inside the Calendar Settings form table. Pro adds
	 * its custom CSS field here.
	 *
	 * @param array $appearance npmp_calendar_appearance().
	 */
	do_action( 'npmp_calendar_settings_fields', npmp_calendar_appearance() );

	$wp_days       = array( __( 'Sunday' ), __( 'Monday' ), __( 'Tuesday' ), __( 'Wednesday' ), __( 'Thursday' ), __( 'Friday' ), __( 'Saturday' ) ); // phpcs:ignore WordPress.WP.I18n.MissingArgDomain -- Reusing WordPress core weekday translations.
	$start_of_week = (int) get_option( 'start_of_week', 0 );
	echo '<tr>';
	echo '<th scope="row">' . esc_html__( 'Week starts on', 'nonprofit-manager' ) . '</th>';
	echo '<td><p class="npmp-flush-top">' . sprintf(
		/* translators: %s: weekday name */
		esc_html__( 'The calendar follows your WordPress setting: %s.', 'nonprofit-manager' ),
		'<strong>' . esc_html( $wp_days[ $start_of_week ] ?? $wp_days[0] ) . '</strong>'
	) . '</p>';
	echo '<p class="description"><a href="' . esc_url( admin_url( 'options-general.php' ) ) . '">' . esc_html__( 'Change it under Settings → General → Week Starts On.', 'nonprofit-manager' ) . '</a></p></td>';
	echo '</tr>';

	echo '</tbody></table>';

	submit_button( esc_html__( 'Save settings', 'nonprofit-manager' ), 'primary', 'npmp_save_calendar_settings' );
	echo '</form>';
	echo '</div>';

	// Embed Instructions Section
	echo '<div class="card npmp-settings-narrow">';
	echo '<h2 class="title">' . esc_html__( 'Embed the calendar', 'nonprofit-manager' ) . '</h2>';
	echo '<p>' . esc_html__( 'Use these shortcodes to display your calendar and events on any page or post:', 'nonprofit-manager' ) . '</p>';

	echo '<table class="widefat striped">';
	echo '<thead><tr><th scope="col">' . esc_html__( 'Shortcode', 'nonprofit-manager' ) . '</th><th scope="col">' . esc_html__( 'Description', 'nonprofit-manager' ) . '</th></tr></thead>';
	echo '<tbody>';

	echo '<tr>';
	echo '<td><code>[npmp_calendar]</code></td>';
	echo '<td>' . esc_html__( 'Displays the monthly calendar grid with navigation.', 'nonprofit-manager' ) . '</td>';
	echo '</tr>';

	echo '<tr>';
	echo '<td><code>[npmp_events limit="5"]</code></td>';
	echo '<td>' . esc_html__( 'Shows a list of upcoming events. Change the limit to display more or fewer events.', 'nonprofit-manager' ) . '</td>';
	echo '</tr>';

	echo '<tr>';
	echo '<td><code>[npmp_events past="true"]</code></td>';
	echo '<td>' . esc_html__( 'Lists past events for an archive page.', 'nonprofit-manager' ) . '</td>';
	echo '</tr>';

	echo '<tr>';
	echo '<td><code>[npmp_events past="all"]</code></td>';
	echo '<td>' . esc_html__( 'Lists past and upcoming events together, newest first.', 'nonprofit-manager' ) . '</td>';
	echo '</tr>';

	echo '<tr>';
	echo '<td><code>[npmp_events category="fundraisers"]</code></td>';
	echo '<td>' . esc_html__( 'Filter events by category slug (replace "fundraisers" with your category).', 'nonprofit-manager' ) . '</td>';
	echo '</tr>';

	echo '<tr>';
	echo '<td><code>[npmp_calendar print="no"]</code></td>';
	echo '<td>' . esc_html__( 'Hides the Print or save as PDF button on this calendar. You can set it in the [npmp_events] shortcode.', 'nonprofit-manager' ) . '</td>';
	echo '</tr>';

	echo '</tbody></table>';
	echo '</div>';

	echo '</div>';
}

/**
 * Keep the Events menu highlighted when managing event content.
 *
 * @param string $parent_file Parent menu slug.
 * @return string
 */
function npmp_events_parent_menu( $parent_file ) {
	$screen = get_current_screen();

	if ( $screen && 'npmp_event' === $screen->post_type ) {
		return 'npmp-events';
	}

	if ( isset( $screen->id ) && 'events_page_npmp_event_settings' === $screen->id ) {
		return 'npmp-events';
	}

	return $parent_file;
}
add_filter( 'parent_file', 'npmp_events_parent_menu' );

/**
 * Match the correct submenu entry for Events pages.
 *
 * @param string $submenu_file Current submenu slug.
 * @return string
 */
function npmp_events_submenu_highlight( $submenu_file ) {
	global $plugin_page;
	$screen = get_current_screen();

	if ( $screen && 'npmp_event_category' === $screen->taxonomy ) {
		return 'edit-tags.php?taxonomy=npmp_event_category&post_type=npmp_event';
	}

	if ( $screen && 'npmp_event_tag' === $screen->taxonomy ) {
		return 'edit-tags.php?taxonomy=npmp_event_tag&post_type=npmp_event';
	}

	if ( $screen && 'npmp_event' === $screen->post_type ) {
		if ( 'post-new.php' === $screen->base ) {
			return 'post-new.php?post_type=npmp_event';
		}

		return 'edit.php?post_type=npmp_event';
	}

	if ( 'npmp_event_settings' === $plugin_page ) {
		return 'npmp_event_settings';
	}

	return $submenu_file;
}
add_filter( 'submenu_file', 'npmp_events_submenu_highlight' );

/**
 * Automatically embed the calendar on the configured page.
 *
 * @param string $content Original post content.
 * @return string
 */
function npmp_auto_inject_calendar_page( $content ) {
	if ( ! is_main_query() || ! in_the_loop() || ! is_page() ) {
		return $content;
	}

	$page_id = (int) get_option( 'npmp_calendar_page_id', 0 );
	if ( ! $page_id || get_the_ID() !== $page_id ) {
		return $content;
	}

	// By this priority $content has already run through do_shortcode, so the
	// literal "[npmp_calendar]" is gone and a strpos on $content would never
	// match. That double-rendered the calendar on pages that include the
	// shortcode. Check the raw stored content instead.
	$raw = (string) get_post_field( 'post_content', $page_id );
	if ( has_shortcode( $raw, 'npmp_calendar' ) || has_shortcode( $raw, 'npmp_events' ) ) {
		return $content;
	}

	return $content . "\n\n" . do_shortcode( '[npmp_calendar]' );
}
add_filter( 'the_content', 'npmp_auto_inject_calendar_page', 12 );

/**
 * Drop the cached iCal feed whenever an event changes so subscribers never
 * see stale data for longer than a page refresh.
 *
 * @param int $post_id Post ID.
 * @return void
 */
function npmp_calendar_flush_ical_cache( $post_id ) {
	if ( 'npmp_event' === get_post_type( $post_id ) ) {
		delete_transient( 'npmp_ical_feed' );
		// Retires every narrowed feed's cache key (see npmp_maybe_render_ical_feed()).
		update_option( 'npmp_ical_feed_gen', absint( get_option( 'npmp_ical_feed_gen', 0 ) ) + 1, false );
	}
}
add_action( 'save_post_npmp_event', 'npmp_calendar_flush_ical_cache' );
// before_delete_post, since get_post_type() is already false on deleted_post.
add_action( 'before_delete_post', 'npmp_calendar_flush_ical_cache' );
add_action( 'trashed_post', 'npmp_calendar_flush_ical_cache' );
