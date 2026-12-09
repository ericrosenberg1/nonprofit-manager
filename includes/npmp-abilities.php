<?php
/**
 * File path: includes/npmp-abilities.php
 *
 * Read-only abilities for AI assistants (WordPress Abilities API, 6.9 and up).
 *
 * With option `npmp_ai_abilities` on (General Settings, "AI assistants",
 * default off), we register six abilities in category `nonprofit-manager`.
 * WordPress's MCP Adapter plugin hands public abilities to Claude Code,
 * Claude Desktop, and other MCP clients. Every ability:
 * - reads and never writes (annotations readonly, not destructive, idempotent),
 * - requires the staff capability (npmp_staff_cap()), the same one the
 *   Contacts and Donations screens check,
 * - returns at most NPMP_ABILITIES_MAX_PER_PAGE rows a call,
 * - shows an event's meeting link only where the event page shows it.
 *
 * With the option off, or on WordPress before 6.9, we register nothing. We
 * never require the MCP Adapter plugin, so sites that never use an assistant
 * install nothing new.
 *
 * Unit tests/test-abilities.php, rig tests/rig/abilities.php.
 */

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'NPMP_AI_ABILITIES_OPTION' ) ) {
	define( 'NPMP_AI_ABILITIES_OPTION', 'npmp_ai_abilities' );
}
if ( ! defined( 'NPMP_ABILITIES_MAX_PAGE' ) ) {
	// Keeps ( page - 1 ) * per_page an integer (a page near PHP_INT_MAX overflowed to a float).
	define( 'NPMP_ABILITIES_MAX_PAGE', 100000 );
}
if ( ! defined( 'NPMP_ABILITIES_MAX_PER_PAGE' ) ) {
	define( 'NPMP_ABILITIES_MAX_PER_PAGE', 50 );
}

/**
 * Whether this WordPress has the Abilities API (6.9 and up).
 *
 * @return bool
 */
function npmp_abilities_supported() {
	return function_exists( 'wp_register_ability' ) && function_exists( 'wp_register_ability_category' );
}

/**
 * Whether the site owner turned the abilities on.
 *
 * @return bool
 */
function npmp_abilities_enabled() {
	return 1 === (int) get_option( NPMP_AI_ABILITIES_OPTION, 0 );
}

/**
 * Whether WordPress's MCP Adapter plugin is running.
 *
 * @return bool
 */
function npmp_abilities_adapter_active() {
	return class_exists( 'WP\MCP\Core\McpAdapter' );
}

/**
 * Permission callback for every ability.
 *
 * @return bool
 */
function npmp_abilities_permission() {
	return current_user_can( npmp_staff_cap() );
}

/**
 * Meta for every ability: read-only, and public to the REST API and MCP.
 *
 * `public` is core's flag (WordPress 7.0 and the MCP Adapter 0.6 and up).
 * `mcp.public` is the flag the MCP Adapter read before 0.6.
 *
 * @return array
 */
function npmp_abilities_meta() {
	return array(
		'annotations'  => array(
			'readonly'    => true,
			'destructive' => false,
			'idempotent'  => true,
		),
		'public'       => true,
		'show_in_rest' => true,
		'mcp'          => array( 'public' => true ),
	);
}

/**
 * Clamp a page number and page size from an ability's input.
 *
 * @param array $input Ability input.
 * @return array{0:int,1:int} Page (1 and up), per page (1 to the maximum).
 */
function npmp_abilities_paging( $input ) {
	$input    = is_array( $input ) ? $input : array();
	$page     = max( 1, min( NPMP_ABILITIES_MAX_PAGE, (int) ( $input['page'] ?? 1 ) ) );
	$per_page = (int) ( $input['per_page'] ?? 20 );
	$per_page = max( 1, min( NPMP_ABILITIES_MAX_PER_PAGE, $per_page ) );
	return array( $page, $per_page );
}

/**
 * A Y-m-d date from input, or '' when the value isn't a real date.
 *
 * @param mixed $value Raw value.
 * @return string
 */
function npmp_abilities_date( $value ) {
	$value = is_string( $value ) ? trim( $value ) : '';
	if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m ) ) {
		return '';
	}
	return checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ? $value : '';
}

/**
 * Shared JSON Schema pieces for paged inputs.
 *
 * @return array
 */
function npmp_abilities_paging_schema() {
	return array(
		'page'     => array(
			'type'        => 'integer',
			'minimum'     => 1,
			'maximum'     => NPMP_ABILITIES_MAX_PAGE,
			'default'     => 1,
			'description' => __( 'Page number, starting at 1.', 'nonprofit-manager' ),
		),
		'per_page' => array(
			'type'        => 'integer',
			'minimum'     => 1,
			'maximum'     => NPMP_ABILITIES_MAX_PER_PAGE,
			'default'     => 20,
			'description' => __( 'Rows per page.', 'nonprofit-manager' ),
		),
	);
}

/**
 * One contact as an ability returns it.
 *
 * @param object $member A member from NPMP_Member_Manager.
 * @param bool   $full   True for every field, false for the list fields.
 * @return array
 */
function npmp_abilities_contact_row( $member, $full = false ) {
	$row = array(
		'id'               => (int) $member->id,
		'name'             => (string) $member->name,
		'email'            => (string) $member->email,
		'status'           => (string) $member->status,
		'membership_level' => (string) $member->membership_level,
		'tags'             => (string) $member->tags,
		'created_at'       => (string) $member->created_at,
		'donation_count'   => (int) $member->donation_count,
		'last_donation_at' => (string) $member->last_donation_at,
	);
	if ( ! $full ) {
		return $row;
	}
	foreach ( array( 'phone', 'mobile', 'address_line1', 'address_line2', 'city', 'state', 'postal_code', 'country', 'source', 'last_contacted', 'notes', 'updated_at' ) as $key ) {
		$row[ $key ] = (string) ( $member->$key ?? '' );
	}
	$row['donation_totals'] = ! empty( $member->donation_totals ) && is_array( $member->donation_totals )
		? $member->donation_totals
		: ( $member->donation_total > 0 ? array( (string) $member->donation_currency => (float) $member->donation_total ) : array() );
	return $row;
}

/**
 * One gift as an ability returns it.
 *
 * @param WP_Post $post An npmp_donation post.
 * @return array
 */
function npmp_abilities_donation_row( $post ) {
	$id     = (int) $post->ID;
	$email  = (string) get_post_meta( $id, NPMP_Donation_Manager::META_EMAIL, true );
	$erased = '' !== (string) get_post_meta( $id, '_npmp_privacy_erased', true );
	return array(
		'id'        => $id,
		'date'      => (string) $post->post_date,
		'amount'    => (float) get_post_meta( $id, NPMP_Donation_Manager::META_AMOUNT, true ),
		'currency'  => NPMP_Donation_Manager::get_instance()->get_donation_currency( $id ),
		'frequency' => (string) get_post_meta( $id, NPMP_Donation_Manager::META_FREQUENCY, true ),
		'gateway'   => (string) get_post_meta( $id, NPMP_Donation_Manager::META_GATEWAY, true ),
		'donor'     => npmp_donation_donor_name( $post->post_title, $email, $id ),
		'email'     => $erased ? '' : $email,
	);
}

/**
 * One event as an ability returns it. The meeting link, ID, and passcode
 * come back only where the event page shows them.
 *
 * @param WP_Post $post An npmp_event post.
 * @param bool    $full True to add the description and categories.
 * @return array
 */
function npmp_abilities_event_row( $post, $full = false ) {
	$id      = (int) $post->ID;
	$details = npmp_get_event_details( $id );
	$row     = array(
		'id'         => $id,
		'title'      => html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' ),
		'start'      => (string) $details['start'],
		'end'        => (string) $details['end'],
		'location'   => (string) $details['location'],
		'url'        => (string) get_permalink( $post ),
		'meeting'    => array(
			'url'        => (string) $details['url'],
			'meeting_id' => (string) $details['meeting_id'],
			'passcode'   => (string) $details['passcode'],
		),
	);
	if ( ! $full ) {
		return $row;
	}
	$text = function_exists( 'npmp_events_loop_text_from_content' )
		? npmp_events_loop_text_from_content( $post->post_content )
		: wp_strip_all_tags( $post->post_content );
	if ( function_exists( 'mb_substr' ) && mb_strlen( $text ) > 4000 ) {
		$text = mb_substr( $text, 0, 4000 ) . '…';
	}
	$terms              = get_the_terms( $post, 'npmp_event_category' );
	$row['description'] = $text;
	$row['categories']  = is_array( $terms ) ? array_values( wp_list_pluck( $terms, 'name' ) ) : array();
	return $row;
}

/**
 * Level counts with a readable key for contacts at no level.
 *
 * @param array $counts Level => count, '' for no level.
 * @return array
 */
function npmp_abilities_level_counts( $counts ) {
	$out = array();
	foreach ( (array) $counts as $level => $count ) {
		$out[ '' === (string) $level ? '(no level)' : (string) $level ] = (int) $count;
	}
	return $out;
}

/**
 * Ability: an overview of contacts, gifts, and upcoming events.
 *
 * @return array
 */
function npmp_ability_get_overview() {
	$out = array(
		'organization' => html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' ),
		'currency'     => npmp_currency(),
		'contacts'     => null,
		'donations'    => null,
		'events'       => null,
	);

	if ( class_exists( 'NPMP_Member_Manager' ) ) {
		$members         = NPMP_Member_Manager::get_instance();
		$statuses        = $members->get_status_counts();
		$out['contacts'] = array(
			'total'     => (int) array_sum( $statuses ),
			'by_status' => $statuses,
			'by_level'  => npmp_abilities_level_counts( $members->count_by_level() ),
		);
		if ( class_exists( 'NPMP_Donation_Manager' ) ) {
			$money            = $members->get_financial_overview();
			$out['donations'] = array(
				'gifts'                    => (int) $money['total_transactions'],
				'total_by_currency'        => $money['total_by_currency'],
				'last_30_days_by_currency' => $money['thirty_day_by_currency'],
			);
		}
	} elseif ( class_exists( 'NPMP_Donation_Manager' ) ) {
		// Contacts off, Donations on: the same totals from the gift query, by whole days.
		$all    = npmp_ability_list_donations( array( 'per_page' => 1 ) );
		$recent = npmp_ability_list_donations(
			array(
				'per_page' => 1,
				'after'    => wp_date( 'Y-m-d', time() - 30 * DAY_IN_SECONDS ),
			)
		);
		if ( is_array( $all ) && is_array( $recent ) ) {
			$out['donations'] = array(
				'gifts'                    => (int) $all['total'],
				'total_by_currency'        => $all['total_by_currency'],
				'last_30_days_by_currency' => $recent['total_by_currency'],
			);
		}
	}

	if ( function_exists( 'npmp_get_event_details' ) ) {
		$next          = npmp_ability_list_events( array( 'per_page' => 5 ) );
		$out['events'] = array(
			'upcoming' => $next['total'],
			'next'     => $next['events'],
		);
	}

	return $out;
}

/**
 * Ability: search contacts.
 *
 * @param array $input search, status, level, tag, page, per_page.
 * @return array
 */
function npmp_ability_search_contacts( $input = array() ) {
	$input              = is_array( $input ) ? $input : array();
	list( $page, $per ) = npmp_abilities_paging( $input );
	$members            = NPMP_Member_Manager::get_instance();
	$args               = array(
		'search'   => sanitize_text_field( (string) ( $input['search'] ?? '' ) ),
		'status'   => sanitize_key( (string) ( $input['status'] ?? '' ) ),
		'level'    => sanitize_text_field( (string) ( $input['level'] ?? '' ) ),
		'tag'      => sanitize_text_field( (string) ( $input['tag'] ?? '' ) ),
		'orderby'  => 'name',
		'order'    => 'ASC',
		'paged'    => $page,
		'per_page' => $per,
	);
	if ( '' !== $args['status'] && ! isset( $members->get_statuses()[ $args['status'] ] ) ) {
		return new WP_Error( 'npmp_bad_status', __( 'Unknown contact status.', 'nonprofit-manager' ) );
	}

	$rows = array();
	foreach ( $members->get_members( $args ) as $member ) {
		$rows[] = npmp_abilities_contact_row( $member );
	}

	return array(
		'total'    => $members->count_members( $args ),
		'page'     => $page,
		'per_page' => $per,
		'contacts' => $rows,
	);
}

/**
 * Ability: one contact, by ID or email, with their latest gifts.
 *
 * @param array $input id or email.
 * @return array|WP_Error
 */
function npmp_ability_get_contact( $input = array() ) {
	$input   = is_array( $input ) ? $input : array();
	$members = NPMP_Member_Manager::get_instance();
	$member  = null;
	if ( ! empty( $input['id'] ) ) {
		$member = $members->get_member_by_id( (int) $input['id'] );
	} elseif ( ! empty( $input['email'] ) ) {
		$member = $members->get_member_by_email( (string) $input['email'] );
	} else {
		return new WP_Error( 'npmp_missing_contact', __( 'Send a contact ID or an email address.', 'nonprofit-manager' ) );
	}
	if ( ! $member ) {
		return new WP_Error( 'npmp_no_contact', __( 'No contact matches.', 'nonprofit-manager' ) );
	}

	$row                     = npmp_abilities_contact_row( $member, true );
	$row['recent_donations'] = array();
	if ( class_exists( 'NPMP_Donation_Manager' ) && '' !== $row['email'] ) {
		$gifts                   = npmp_ability_list_donations( array( 'email' => $row['email'], 'per_page' => 10 ) );
		$row['recent_donations'] = $gifts['donations'];
	}
	return $row;
}

/**
 * The WHERE clause and values shared by the gift list and its totals.
 *
 * @param string $after  Y-m-d or ''.
 * @param string $before Y-m-d or ''.
 * @param string $email  Donor email or ''.
 * @return array{0:string,1:array} SQL with %s placeholders, and the values.
 */
function npmp_abilities_donation_where( $after, $before, $email ) {
	global $wpdb;
	$sql    = 'p.post_type = %s AND p.post_status = %s';
	$values = array( NPMP_Donation_Manager::POST_TYPE, 'publish' );
	if ( '' !== $after ) {
		$sql     .= ' AND p.post_date >= %s';
		$values[] = $after . ' 00:00:00';
	}
	if ( '' !== $before ) {
		$sql     .= ' AND p.post_date <= %s';
		$values[] = $before . ' 23:59:59';
	}
	if ( '' !== $email ) {
		$sql     .= " AND EXISTS ( SELECT 1 FROM {$wpdb->postmeta} e WHERE e.post_id = p.ID AND e.meta_key = %s AND e.meta_value = %s )";
		$values[] = NPMP_Donation_Manager::META_EMAIL;
		$values[] = $email;
	}
	return array( $sql, $values );
}

/**
 * Ability: gifts in a date range, newest first, with totals per currency for
 * the whole range.
 *
 * @param array $input after, before (Y-m-d, site time, inclusive), email, page, per_page.
 * @return array|WP_Error
 */
function npmp_ability_list_donations( $input = array() ) {
	global $wpdb;
	$input              = is_array( $input ) ? $input : array();
	list( $page, $per ) = npmp_abilities_paging( $input );
	$after              = npmp_abilities_date( $input['after'] ?? '' );
	$before             = npmp_abilities_date( $input['before'] ?? '' );
	$email              = sanitize_email( (string) ( $input['email'] ?? '' ) );

	foreach ( array( 'after' => $after, 'before' => $before ) as $key => $clean ) {
		if ( ! empty( $input[ $key ] ) && '' === $clean ) {
			/* translators: %s: input field name, after or before. */
			return new WP_Error( 'npmp_bad_date', sprintf( __( 'Send %s as a date like 2026-12-31.', 'nonprofit-manager' ), $key ) );
		}
	}
	if ( '' !== $after && '' !== $before && $after > $before ) {
		return new WP_Error( 'npmp_bad_range', __( 'The after date comes later than the before date.', 'nonprofit-manager' ) );
	}

	list( $where, $values ) = npmp_abilities_donation_where( $after, $before, $email );

	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,PluginCheck.Security.DirectDB.UnescapedDBParameter -- The values go in one array. $where holds fixed SQL with placeholders from npmp_abilities_donation_where(). One aggregate per call.
	$totals = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT COALESCE( c.meta_value, '' ) AS currency, COUNT(*) AS gifts, COALESCE( SUM( CAST( a.meta_value AS DECIMAL(20,4) ) ), 0 ) AS total
			 FROM {$wpdb->posts} p
			 LEFT JOIN {$wpdb->postmeta} c ON c.post_id = p.ID AND c.meta_key = %s
			 LEFT JOIN {$wpdb->postmeta} a ON a.post_id = p.ID AND a.meta_key = %s
			 WHERE {$where}
			 GROUP BY COALESCE( c.meta_value, '' )",
			array_merge( array( NPMP_Donation_Manager::META_CURRENCY, NPMP_Donation_Manager::META_AMOUNT ), $values )
		),
		ARRAY_A
	);

	$offset = ( $page - 1 ) * $per;
	$ids    = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT p.ID FROM {$wpdb->posts} p WHERE {$where} ORDER BY p.post_date DESC, p.ID DESC LIMIT %d OFFSET %d",
			array_merge( $values, array( $per, $offset ) )
		)
	);
	// phpcs:enable

	$count = 0;
	foreach ( (array) $totals as $row ) {
		$count += (int) $row['gifts'];
	}

	$ids = array_map( 'intval', (array) $ids );
	if ( $ids ) {
		_prime_post_caches( $ids, false, true );
	}
	$rows = array();
	foreach ( $ids as $id ) {
		$post = get_post( $id );
		if ( $post ) {
			$rows[] = npmp_abilities_donation_row( $post );
		}
	}

	return array(
		'total'             => $count,
		'total_by_currency' => npmp_group_totals_by_currency( (array) $totals, 'total' ),
		'page'              => $page,
		'per_page'          => $per,
		'donations'         => $rows,
	);
}

/**
 * Ability: events, upcoming by default.
 *
 * @param array $input when (upcoming, past, all), search, page, per_page.
 * @return array|WP_Error
 */
function npmp_ability_list_events( $input = array() ) {
	$input              = is_array( $input ) ? $input : array();
	list( $page, $per ) = npmp_abilities_paging( $input );
	$when               = (string) ( $input['when'] ?? 'upcoming' );
	if ( ! in_array( $when, array( 'upcoming', 'past', 'all' ), true ) ) {
		return new WP_Error( 'npmp_bad_when', __( 'Send when as upcoming, past, or all.', 'nonprofit-manager' ) );
	}

	$args = array(
		'post_type'      => 'npmp_event',
		'post_status'    => 'publish',
		'posts_per_page' => $per,
		'paged'          => $page,
		'orderby'        => 'meta_value',
		// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Events sort by their start, as every event list does.
		'meta_key'       => '_npmp_event_start',
		'order'          => 'upcoming' === $when ? 'ASC' : 'DESC',
	);
	if ( 'all' !== $when ) {
		// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Upcoming and past filtering compares the start.
		$args['meta_query'] = array(
			array(
				'key'     => '_npmp_event_start',
				'value'   => current_time( 'mysql' ),
				'compare' => 'past' === $when ? '<' : '>=',
				'type'    => 'DATETIME',
			),
		);
	}
	$search = sanitize_text_field( (string) ( $input['search'] ?? '' ) );
	if ( '' !== $search ) {
		$args['s'] = $search;
	}

	$query = new WP_Query( $args );
	$rows  = array();
	foreach ( $query->posts as $post ) {
		$rows[] = npmp_abilities_event_row( $post );
	}

	return array(
		'total'    => (int) $query->found_posts,
		'page'     => $page,
		'per_page' => $per,
		'events'   => $rows,
	);
}

/**
 * Ability: one event with its description and categories.
 *
 * @param array $input id.
 * @return array|WP_Error
 */
function npmp_ability_get_event( $input = array() ) {
	$id   = is_array( $input ) ? (int) ( $input['id'] ?? 0 ) : 0;
	$post = $id ? get_post( $id ) : null;
	if ( ! $post || 'npmp_event' !== $post->post_type || 'publish' !== $post->post_status ) {
		return new WP_Error( 'npmp_no_event', __( 'No published event has that ID.', 'nonprofit-manager' ) );
	}
	return npmp_abilities_event_row( $post, true );
}

/**
 * Every ability we offer on this site, keyed by name. Modules that are off
 * offer nothing.
 *
 * @return array<string,array>
 */
function npmp_abilities_definitions() {
	$paging = npmp_abilities_paging_schema();
	$defs   = array();

	$defs['nonprofit-manager/get-overview'] = array(
		'label'            => __( 'Nonprofit Manager overview', 'nonprofit-manager' ),
		'description'      => __( 'Read the organization\'s contact counts by status and membership level, gift totals by currency (all time and the last 30 days), and the next upcoming events. Start here before you search for anything.', 'nonprofit-manager' ),
		'input_schema'     => array(
			// No `properties` key: core's validator reads properties as an array, and a
			// (object) array() there made any unknown key a fatal before the permission check.
			'type'                 => 'object',
			'additionalProperties' => false,
			'default'              => array(),
		),
		'execute_callback' => 'npmp_ability_get_overview',
	);

	if ( class_exists( 'NPMP_Member_Manager' ) ) {
		$defs['nonprofit-manager/search-contacts'] = array(
			'label'            => __( 'Search contacts', 'nonprofit-manager' ),
			'description'      => __( 'Find contacts (members, donors, volunteers, and subscribers) by name, email, notes, or tag, and filter by status or membership level. Returns a page of rows and the total that match.', 'nonprofit-manager' ),
			'input_schema'     => array(
				'type'                 => 'object',
				'properties'           => array_merge(
					array(
						'search' => array(
							'type'        => 'string',
							'description' => __( 'Text to find in the name, email, notes, or tags.', 'nonprofit-manager' ),
						),
						'status' => array(
							'type'        => 'string',
							'enum'        => array_keys( NPMP_Member_Manager::get_instance()->get_statuses() ),
							'description' => __( 'Only contacts with this status. subscribed means active.', 'nonprofit-manager' ),
						),
						'level'  => array(
							'type'        => 'string',
							'description' => __( 'Only contacts at this membership level, as the overview names it.', 'nonprofit-manager' ),
						),
						'tag'    => array(
							'type'        => 'string',
							'description' => __( 'Only contacts with this tag.', 'nonprofit-manager' ),
						),
					),
					$paging
				),
				'additionalProperties' => false,
				'default'              => array(),
			),
			'execute_callback' => 'npmp_ability_search_contacts',
		);

		$defs['nonprofit-manager/get-contact'] = array(
			'label'            => __( 'Get a contact', 'nonprofit-manager' ),
			'description'      => __( 'Read one contact\'s full record by ID or email: status, level, tags, phone, address, notes, gift totals, and up to 10 latest gifts.', 'nonprofit-manager' ),
			'input_schema'     => array(
				'type'                 => 'object',
				'properties'           => array(
					'id'    => array(
						'type'        => 'integer',
						'minimum'     => 1,
						'description' => __( 'Contact ID from a search.', 'nonprofit-manager' ),
					),
					'email' => array(
						'type'        => 'string',
						'format'      => 'email',
						'description' => __( 'Contact email address.', 'nonprofit-manager' ),
					),
				),
				'additionalProperties' => false,
				'default'              => array(),
			),
			'execute_callback' => 'npmp_ability_get_contact',
		);
	}

	if ( class_exists( 'NPMP_Donation_Manager' ) ) {
		$defs['nonprofit-manager/list-donations'] = array(
			'label'            => __( 'List gifts', 'nonprofit-manager' ),
			'description'      => __( 'List gifts newest first, filtered by date range (site time, both ends included) and donor email. Returns a page of gifts plus the count and totals per currency for every gift in the range, so you never need to add up pages.', 'nonprofit-manager' ),
			'input_schema'     => array(
				'type'                 => 'object',
				'properties'           => array_merge(
					array(
						'after'  => array(
							'type'        => 'string',
							'pattern'     => '^\d{4}-\d{2}-\d{2}$',
							'description' => __( 'First day to include, like 2026-01-01.', 'nonprofit-manager' ),
						),
						'before' => array(
							'type'        => 'string',
							'pattern'     => '^\d{4}-\d{2}-\d{2}$',
							'description' => __( 'Last day to include, like 2026-12-31.', 'nonprofit-manager' ),
						),
						'email'  => array(
							'type'        => 'string',
							'format'      => 'email',
							'description' => __( 'Only gifts from this donor email.', 'nonprofit-manager' ),
						),
					),
					$paging
				),
				'additionalProperties' => false,
				'default'              => array(),
			),
			'execute_callback' => 'npmp_ability_list_donations',
		);
	}

	if ( function_exists( 'npmp_get_event_details' ) ) {
		$defs['nonprofit-manager/list-events'] = array(
			'label'            => __( 'List events', 'nonprofit-manager' ),
			'description'      => __( 'List published events with start, end, location, and page link. Upcoming events come soonest first, past events latest first.', 'nonprofit-manager' ),
			'input_schema'     => array(
				'type'                 => 'object',
				'properties'           => array_merge(
					array(
						'when'   => array(
							'type'        => 'string',
							'enum'        => array( 'upcoming', 'past', 'all' ),
							'default'     => 'upcoming',
							'description' => __( 'Which events to list.', 'nonprofit-manager' ),
						),
						'search' => array(
							'type'        => 'string',
							'description' => __( 'Text to find in the title or description.', 'nonprofit-manager' ),
						),
					),
					$paging
				),
				'additionalProperties' => false,
				'default'              => array(),
			),
			'execute_callback' => 'npmp_ability_list_events',
		);

		$defs['nonprofit-manager/get-event'] = array(
			'label'            => __( 'Get an event', 'nonprofit-manager' ),
			'description'      => __( 'Read one published event by ID: times, location, page link, description, categories, and the meeting link when the event page shows it.', 'nonprofit-manager' ),
			'input_schema'     => array(
				'type'                 => 'object',
				'properties'           => array(
					'id' => array(
						'type'        => 'integer',
						'minimum'     => 1,
						'description' => __( 'Event ID from the event list.', 'nonprofit-manager' ),
					),
				),
				'required'             => array( 'id' ),
				'additionalProperties' => false,
			),
			'execute_callback' => 'npmp_ability_get_event',
		);
	}

	return $defs;
}

/**
 * Register our category.
 *
 * @return void
 */
function npmp_abilities_register_category() {
	if ( ! npmp_abilities_enabled() ) {
		return;
	}
	wp_register_ability_category(
		'nonprofit-manager',
		array(
			'label'       => __( 'Nonprofit Manager', 'nonprofit-manager' ),
			'description' => __( 'Read contacts, gifts, and events from Nonprofit Manager.', 'nonprofit-manager' ),
		)
	);
}

/**
 * Register our abilities.
 *
 * @return void
 */
function npmp_abilities_register() {
	if ( ! npmp_abilities_enabled() ) {
		return;
	}
	foreach ( npmp_abilities_definitions() as $name => $def ) {
		wp_register_ability(
			$name,
			array_merge(
				$def,
				array(
					'category'            => 'nonprofit-manager',
					'permission_callback' => 'npmp_abilities_permission',
					'meta'                => npmp_abilities_meta(),
				)
			)
		);
	}
}

if ( npmp_abilities_supported() ) {
	add_action( 'wp_abilities_api_categories_init', 'npmp_abilities_register_category' );
	add_action( 'wp_abilities_api_init', 'npmp_abilities_register' );
}

/**
 * Save the General Settings "AI assistants" box.
 *
 * Runs inside npmp_general_settings_handle_post(), after its page and
 * manage_options checks.
 *
 * @return bool True when this form was the one posted.
 */
function npmp_abilities_handle_settings_post() {
	if (
		! isset( $_POST['npmp_ai_abilities_nonce'] ) ||
		! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['npmp_ai_abilities_nonce'] ) ), 'npmp_save_ai_abilities' )
	) {
		return false;
	}
	update_option( NPMP_AI_ABILITIES_OPTION, isset( $_POST['npmp_ai_abilities'] ) ? 1 : 0 );
	return true;
}

/**
 * Print the General Settings "AI assistants" card.
 *
 * @return void
 */
function npmp_abilities_render_settings_card() {
	global $wp_version;
	$supported = npmp_abilities_supported();
	?>
	<div class="npmp-settings-card" id="npmp-ai-assistants">
		<h2><?php esc_html_e( 'AI assistants', 'nonprofit-manager' ); ?></h2>
		<p><?php esc_html_e( 'Nonprofit Manager can give Claude and other AI assistants that speak MCP read-only access to your contacts, gifts, and events through WordPress\'s MCP Adapter plugin. The plugin never lets an assistant change a record.', 'nonprofit-manager' ); ?></p>
		<form method="post">
			<?php wp_nonce_field( 'npmp_save_ai_abilities', 'npmp_ai_abilities_nonce' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Read-only access', 'nonprofit-manager' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="npmp_ai_abilities" value="1" <?php checked( npmp_abilities_enabled() ); ?> <?php disabled( ! $supported ); ?>>
							<?php esc_html_e( 'Let AI assistants read Nonprofit Manager records', 'nonprofit-manager' ); ?>
						</label>
						<p class="description"><?php esc_html_e( 'Nonprofit Manager shows an assistant only what its WordPress user can see, so connect it as an administrator or a Membership Manager. The company behind the assistant, such as Anthropic or OpenAI, receives every record the assistant reads.', 'nonprofit-manager' ); ?></p>
						<?php if ( ! $supported ) : ?>
							<p class="description"><?php echo esc_html( sprintf( /* translators: %s: the site's WordPress version. */ __( 'This needs WordPress 6.9 or later. Your site runs WordPress %s.', 'nonprofit-manager' ), (string) $wp_version ) ); ?></p>
						<?php elseif ( npmp_abilities_enabled() && ! npmp_abilities_adapter_active() ) : ?>
							<p class="description"><?php esc_html_e( 'Install and activate the MCP Adapter plugin from WordPress.org to connect an assistant.', 'nonprofit-manager' ); ?></p>
						<?php endif; ?>
						<p class="description"><a href="<?php echo esc_url( npmp_help_url( 'ai-assistants' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'How to connect an AI assistant', 'nonprofit-manager' ); ?></a></p>
					</td>
				</tr>
			</table>
			<?php submit_button( __( 'Save AI assistant setting', 'nonprofit-manager' ), 'primary' ); ?>
		</form>
	</div>
	<?php
}
