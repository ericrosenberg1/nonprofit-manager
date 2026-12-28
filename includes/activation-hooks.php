<?php
/**
 * Plugin activation and cron utilities.
 *
 * @package NonprofitManager
 */

defined( 'ABSPATH' ) || exit;

$npmp_main_file = plugin_dir_path( __DIR__ ) . 'nonprofit-manager.php';

register_activation_hook( $npmp_main_file, 'npmp_run_plugin_activation_tasks' );
register_deactivation_hook( $npmp_main_file, 'npmp_clear_newsletter_cron' );

/**
 * Keep the calendar highlight color an existing site already shows.
 *
 * Before 2026.10.11 a calendar with no saved highlight fell back to WordPress
 * blue #2271b1. The fallback is now the brand teal, so an upgraded site that
 * never picked a color gets blue saved once and its public calendar doesn't
 * change. A fresh install keeps the teal. Runs once, from activation (before
 * activation writes any of the options that mark a configured site) and on
 * the first load after an update.
 *
 * @return void
 */
function npmp_maybe_pin_legacy_calendar_accent() {
	if ( get_option( 'npmp_calendar_accent_checked', false ) ) {
		return;
	}
	if ( npmp_site_was_configured_before() ) {
		// add_option leaves a color the admin already saved alone.
		add_option( 'npmp_calendar_accent', '#2271b1' );
	}
	update_option( 'npmp_calendar_accent_checked', 1 );
}
add_action( 'plugins_loaded', 'npmp_maybe_pin_legacy_calendar_accent', 20 );

/**
 * Perform setup tasks on activation.
 *
 * @param bool $network_wide Network-wide activation on multisite.
 * @return void
 */
function npmp_run_plugin_activation_tasks( $network_wide = false ) {
	ob_start();

	// First, before the tasks below write the options it checks for: queue
	// the one-time setup wizard redirect on a fresh install only.
	npmp_queue_setup_wizard_on_activation( $network_wide );
	npmp_maybe_pin_legacy_calendar_accent();
	if ( function_exists( 'npmp_maybe_set_email_wrapper_default' ) ) {
		npmp_maybe_set_email_wrapper_default();
	}

	// When the plugin first ran here. add_option so a reactivation keeps the
	// original date. The review nudge's tenure milestone reads it.
	add_option( 'npmp_activated_at', time(), '', false );

	npmp_create_members_table();
	npmp_create_donations_table();
	npmp_create_contacts_table();
	npmp_upgrade_newsletter_queue_table();
	npmp_create_newsletter_opens_table();
	npmp_create_newsletter_clicks_table();
	npmp_create_payment_log_table();
	npmp_create_digest_queue_table();
	npmp_initialize_default_newsletter_settings();
	npmp_maybe_create_unsubscribe_page();
	npmp_schedule_newsletter_cron();
	npmp_install_roles();

	$features = get_option(
		'npmp_enabled_features',
		array(
			'members'     => true,
			'newsletters' => false,
			'donations'   => true,
			'calendar'    => false,
			'social'      => false,
		)
	);

	if ( ! empty( $features['calendar'] ) ) {
		$calendar_file = plugin_dir_path( __FILE__ ) . 'npmp-calendar.php';
		if ( file_exists( $calendar_file ) ) {
			require_once $calendar_file;
			if ( function_exists( 'npmp_register_event_post_type' ) ) {
				npmp_register_event_post_type();
			}
			if ( function_exists( 'npmp_register_event_taxonomy' ) ) {
				npmp_register_event_taxonomy();
			}
			if ( function_exists( 'npmp_register_event_tag_taxonomy' ) ) {
				npmp_register_event_tag_taxonomy();
			}
		}
	}

	flush_rewrite_rules();

	ob_end_clean();
}

/**
 * Migrate legacy donations stored in the custom table into the CPT.
 *
 * @return void
 */
function npmp_maybe_migrate_legacy_donations() {
	if ( get_option( 'npmp_donations_migrated_to_cpt', false ) ) {
		return;
	}

	if ( ! class_exists( 'NPMP_Donation_Manager' ) ) {
		return;
	}

	global $wpdb;

	$table = $wpdb->prefix . 'npmp_donations';
	$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
	if ( $found !== $table ) {
		update_option( 'npmp_donations_migrated_to_cpt', 1 );
		return;
	}

		$rows = $wpdb->get_results( "SELECT * FROM {$table}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name is derived from $wpdb->prefix for this one-time migration.
	if ( empty( $rows ) ) {
		update_option( 'npmp_donations_migrated_to_cpt', 1 );
		return;
	}

	$manager = NPMP_Donation_Manager::get_instance();

	foreach ( $rows as $row ) {
		$email  = sanitize_email( $row->email );
		$amount = (float) $row->amount;

		if ( ! $email || $amount <= 0 ) {
			continue;
		}

		$existing = get_posts(
			array(
				'post_type'      => NPMP_Donation_Manager::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'fields'         => 'ids',
					'no_found_rows'  => true,
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Legacy migration must locate donations by stored legacy ID.
					'meta_query'     => array(
					array(
						'key'   => '_npmp_legacy_donation_id',
						'value' => (int) $row->id,
					),
				),
			)
		);

		if ( $existing ) {
			continue;
		}

		$manager->log_donation(
			array(
				'email'      => $email,
				'name'       => sanitize_text_field( $row->name ),
				'amount'     => $amount,
				'frequency'  => sanitize_text_field( $row->frequency ),
				'gateway'    => sanitize_text_field( $row->gateway ),
				'created_at' => $row->created_at,
				'legacy_id'  => (int) $row->id,
				// The legacy table predates currency support: every row is USD,
				// whatever the site's currency is now.
				'currency'   => 'USD',
			)
		);
	}

	update_option( 'npmp_donations_migrated_to_cpt', 1 );
}
add_action( 'plugins_loaded', 'npmp_maybe_migrate_legacy_donations', 40 );

/**
 * Migrate newsletter open/click tracking events off wp_posts and into the
 * dedicated wp_npmp_newsletter_opens / wp_npmp_newsletter_clicks tables (see
 * NPMP_Newsletter_Tracker, which now writes new events straight to those
 * tables instead of creating a post per open/click).
 *
 * Processes a bounded batch per plugins_loaded call rather than loading
 * every historical event at once. A site that's been sending newsletters
 * for a while can have tens of thousands of these posts, and migrating them
 * in a single unbounded query would risk exactly the kind of timeout/memory
 * problem this whole tracking-storage fix is about. Tracks a cursor (last
 * migrated post ID) in an option and re-runs on the next admin page load
 * until a pass finds nothing left, then marks itself done.
 *
 * @return void
 */
function npmp_maybe_migrate_newsletter_events() {
	if ( get_option( 'npmp_newsletter_events_migrated', false ) ) {
		return;
	}

	if ( ! class_exists( 'NPMP_Newsletter_Manager' ) ) {
		return;
	}

	// Guarantee the destination tables exist before migrating into them,
	// regardless of plugins_loaded hook registration order (dbDelta is
	// idempotent, so this is cheap on every call after the first).
	npmp_create_newsletter_opens_table();
	npmp_create_newsletter_clicks_table();

	global $wpdb;

	$batch_size = 500;
	$cursor     = (int) get_option( 'npmp_newsletter_events_migration_cursor', 0 );

	// Pivot postmeta into one row per event in a single query, far cheaper
	// than a WP_Query + get_post_meta() per post for a bulk one-time job.
	$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time bulk migration, not a per-request query.
		$wpdb->prepare(
			"SELECT p.ID,
					MAX(CASE WHEN pm.meta_key = %s THEN pm.meta_value END) AS newsletter_id,
					MAX(CASE WHEN pm.meta_key = %s THEN pm.meta_value END) AS user_id,
					MAX(CASE WHEN pm.meta_key = %s THEN pm.meta_value END) AS event_type,
					MAX(CASE WHEN pm.meta_key = %s THEN pm.meta_value END) AS event_url,
					MAX(CASE WHEN pm.meta_key = %s THEN pm.meta_value END) AS event_time
			 FROM {$wpdb->posts} p
			 INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID
			 WHERE p.post_type = %s AND p.ID > %d
			 GROUP BY p.ID
			 ORDER BY p.ID ASC
			 LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $wpdb->posts/$wpdb->postmeta are the table-name properties, not user input.
			NPMP_Newsletter_Manager::EVENT_NEWSLETTER_META,
			NPMP_Newsletter_Manager::EVENT_USER_META,
			NPMP_Newsletter_Manager::EVENT_TYPE_META,
			NPMP_Newsletter_Manager::EVENT_URL_META,
			NPMP_Newsletter_Manager::EVENT_TIME_META,
			NPMP_Newsletter_Manager::EVENT_POST_TYPE,
			$cursor,
			$batch_size
		)
	);

	if ( empty( $rows ) ) {
		delete_option( 'npmp_newsletter_events_migration_cursor' );
		update_option( 'npmp_newsletter_events_migrated', 1 );
		return;
	}

	$opens_table  = $wpdb->prefix . 'npmp_newsletter_opens';
	$clicks_table = $wpdb->prefix . 'npmp_newsletter_clicks';
	$migrated_ids = array();

	foreach ( $rows as $row ) {
		$newsletter_id = absint( $row->newsletter_id );
		$user_id       = absint( $row->user_id );
		$event_time    = $row->event_time ? $row->event_time : current_time( 'mysql' );

		if ( ! $newsletter_id || ! $user_id ) {
			$migrated_ids[] = (int) $row->ID; // Malformed legacy row. Drop it, nothing to carry over.
			continue;
		}

		if ( NPMP_Newsletter_Manager::ACTION_OPEN === $row->event_type ) {
			$result = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time bulk migration. IGNORE relies on the destination table's unique key for dedup.
				$wpdb->prepare(
					"INSERT IGNORE INTO {$opens_table} (user_id, newsletter_id, opened_at) VALUES (%d, %d, %s)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fixed table name.
					$user_id,
					$newsletter_id,
					$event_time
				)
			);
			// false means a real DB error (e.g. table genuinely still
			// missing): leave the post in place so the next batch retries
			// it, instead of deleting source data an insert never captured.
			// 0 (IGNORE'd as an existing duplicate) still counts as success.
			if ( false !== $result ) {
				$migrated_ids[] = (int) $row->ID;
			}
		} elseif ( NPMP_Newsletter_Manager::ACTION_CLICK === $row->event_type ) {
			$result = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time bulk migration.
				$clicks_table,
				array(
					'newsletter_id' => $newsletter_id,
					'user_id'       => $user_id,
					'url'           => esc_url_raw( (string) $row->event_url ),
					'clicked_at'    => $event_time,
				),
				array( '%d', '%d', '%s', '%s' )
			);
			if ( false !== $result ) {
				$migrated_ids[] = (int) $row->ID;
			}
		} else {
			// Unrecognized event_type: leave the post alone rather than
			// silently drop data an unexpected future event type might have
			// carried.
			continue;
		}
	}

	if ( ! empty( $migrated_ids ) ) {
		$id_list = implode( ',', array_map( 'absint', $migrated_ids ) );
		$wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE post_id IN ({$id_list})" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- IDs are absint()-sanitized above, not raw user input.
		$wpdb->query( "DELETE FROM {$wpdb->posts} WHERE ID IN ({$id_list})" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- IDs are absint()-sanitized above, not raw user input.

		// Raw SQL deletes above don't go through wp_delete_post(), so they
		// never clear WordPress's post object cache. Harmless on a default
		// (non-persistent, per-request) cache, but a site running Redis or
		// Memcached would keep serving a deleted post's cached copy from
		// get_post() until that cache entry's own TTL expired.
		foreach ( $migrated_ids as $migrated_id ) {
			clean_post_cache( $migrated_id );
		}
	}

	$last_id = (int) $rows[ count( $rows ) - 1 ]->ID;
	update_option( 'npmp_newsletter_events_migration_cursor', $last_id );

	if ( count( $rows ) < $batch_size ) {
		delete_option( 'npmp_newsletter_events_migration_cursor' );
		update_option( 'npmp_newsletter_events_migrated', 1 );
	}
}
add_action( 'plugins_loaded', 'npmp_maybe_migrate_newsletter_events', 40 );

/**
 * Migrate newsletter send-queue entries off wp_posts and into the dedicated
 * wp_npmp_newsletter_queue table (see NPMP_Newsletter_Manager, which now
 * queues and drains straight through that table instead of creating an
 * npmp_nl_queue post + a batch of postmeta rows per recipient).
 *
 * Carries over both in-flight pending entries (so a send interrupted by the
 * upgrade still finishes on the next cron tick) and recently sent/failed
 * entries (so Newsletter Reports keep their recipient and failure counts).
 * Bounded per-call batch with a cursor, the same reasoning and shape as
 * npmp_maybe_migrate_newsletter_events() above: a busy site can hold a row
 * per recipient per newsletter, too many to move in one unbounded query.
 *
 * @return void
 */
function npmp_maybe_migrate_newsletter_queue() {
	if ( get_option( 'npmp_newsletter_queue_migrated', false ) ) {
		return;
	}

	if ( ! class_exists( 'NPMP_Newsletter_Manager' ) ) {
		return;
	}

	// Guarantee the destination table exists before migrating into it,
	// regardless of plugins_loaded hook registration order (dbDelta is
	// idempotent, so this is cheap on every call after the first).
	npmp_create_newsletter_queue_table();

	global $wpdb;

	$batch_size = 500;
	$cursor     = (int) get_option( 'npmp_newsletter_queue_migration_cursor', 0 );

	// Pivot postmeta into one row per queue entry in a single query, far
	// cheaper than a WP_Query + get_post_meta() per post for a bulk job.
	$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time bulk migration, not a per-request query.
		$wpdb->prepare(
			"SELECT p.ID,
					MAX(CASE WHEN pm.meta_key = %s THEN pm.meta_value END) AS newsletter_id,
					MAX(CASE WHEN pm.meta_key = %s THEN pm.meta_value END) AS user_id,
					MAX(CASE WHEN pm.meta_key = %s THEN pm.meta_value END) AS email,
					MAX(CASE WHEN pm.meta_key = %s THEN pm.meta_value END) AS status,
					MAX(CASE WHEN pm.meta_key = %s THEN pm.meta_value END) AS queued_at,
					MAX(CASE WHEN pm.meta_key = %s THEN pm.meta_value END) AS sent_at
			 FROM {$wpdb->posts} p
			 INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID
			 WHERE p.post_type = %s AND p.ID > %d
			 GROUP BY p.ID
			 ORDER BY p.ID ASC
			 LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $wpdb->posts/$wpdb->postmeta are the table-name properties, not user input.
			NPMP_Newsletter_Manager::QUEUE_NEWSLETTER_META,
			NPMP_Newsletter_Manager::QUEUE_USER_META,
			NPMP_Newsletter_Manager::QUEUE_EMAIL_META,
			NPMP_Newsletter_Manager::QUEUE_STATUS_META,
			NPMP_Newsletter_Manager::QUEUE_QUEUED_META,
			NPMP_Newsletter_Manager::QUEUE_SENT_META,
			NPMP_Newsletter_Manager::QUEUE_POST_TYPE,
			$cursor,
			$batch_size
		)
	);

	if ( empty( $rows ) ) {
		delete_option( 'npmp_newsletter_queue_migration_cursor' );
		update_option( 'npmp_newsletter_queue_migrated', 1 );
		return;
	}

	$table        = $wpdb->prefix . 'npmp_newsletter_queue';
	$migrated_ids = array();

	foreach ( $rows as $row ) {
		$newsletter_id = absint( $row->newsletter_id );
		$email         = sanitize_email( (string) $row->email );

		if ( ! $newsletter_id || ! $email ) {
			$migrated_ids[] = (int) $row->ID; // Malformed legacy row. Drop it, nothing to carry over.
			continue;
		}

		$status = in_array( $row->status, array( 'pending', 'sent', 'failed' ), true ) ? $row->status : 'pending';

		$result = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time bulk migration.
			$table,
			array(
				'newsletter_id' => $newsletter_id,
				'user_id'       => absint( $row->user_id ),
				'email'         => $email,
				'status'        => $status,
				'queued_at'     => $row->queued_at ? $row->queued_at : current_time( 'mysql' ),
				'sent_at'       => $row->sent_at ? $row->sent_at : null,
			),
			array( '%d', '%d', '%s', '%s', '%s', '%s' )
		);

		// false means a real DB error: leave the post in place so the next
		// batch retries it, instead of deleting source data an insert never
		// captured.
		if ( false !== $result ) {
			$migrated_ids[] = (int) $row->ID;
		}
	}

	if ( ! empty( $migrated_ids ) ) {
		$id_list = implode( ',', array_map( 'absint', $migrated_ids ) );
		$wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE post_id IN ({$id_list})" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- IDs are absint()-sanitized above, not raw user input.
		$wpdb->query( "DELETE FROM {$wpdb->posts} WHERE ID IN ({$id_list})" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- IDs are absint()-sanitized above, not raw user input.

		// Raw SQL deletes don't clear WordPress's post object cache. Harmless
		// on the default per-request cache, but a persistent object cache
		// (Redis/Memcached) would keep serving the deleted post otherwise.
		foreach ( $migrated_ids as $migrated_id ) {
			clean_post_cache( $migrated_id );
		}
	}

	// A send the upgrade interrupted finishes on the drain.
	if ( in_array( 'pending', wp_list_pluck( $rows, 'status' ), true ) || in_array( null, wp_list_pluck( $rows, 'status' ), true ) ) {
		npmp_newsletter_queue_arm();
	}

	$last_id = (int) $rows[ count( $rows ) - 1 ]->ID;
	update_option( 'npmp_newsletter_queue_migration_cursor', $last_id );

	if ( count( $rows ) < $batch_size ) {
		delete_option( 'npmp_newsletter_queue_migration_cursor' );
		update_option( 'npmp_newsletter_queue_migrated', 1 );
	}
}
add_action( 'plugins_loaded', 'npmp_maybe_migrate_newsletter_queue', 40 );

/**
 * Create (or update) the members table.
 *
 * @return void
 */
function npmp_create_members_table() {
	global $wpdb;

	$table   = $wpdb->prefix . 'npmp_members';
	$charset = $wpdb->get_charset_collate();

	$sql = "CREATE TABLE {$table} (
		id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
		name VARCHAR(255) NOT NULL,
		email VARCHAR(255) NOT NULL,
		membership_level VARCHAR(100) DEFAULT '',
		status VARCHAR(50) DEFAULT 'subscribed',
		phone VARCHAR(50) DEFAULT '',
		mobile VARCHAR(50) DEFAULT '',
		address_line1 VARCHAR(255) DEFAULT '',
		address_line2 VARCHAR(255) DEFAULT '',
		city VARCHAR(120) DEFAULT '',
		state VARCHAR(120) DEFAULT '',
		postal_code VARCHAR(30) DEFAULT '',
		country VARCHAR(120) DEFAULT '',
		tags VARCHAR(255) DEFAULT '',
		source VARCHAR(120) DEFAULT '',
		last_contacted DATETIME NULL,
		last_donation_at DATETIME NULL,
		donation_count INT UNSIGNED DEFAULT 0,
		donation_total DECIMAL(12,2) DEFAULT 0,
		notes TEXT,
		created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
		updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
		PRIMARY KEY (id),
		UNIQUE KEY email (email),
		KEY status (status),
		KEY last_donation (last_donation_at)
	) {$charset};";

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta( $sql );
}

/**
 * Create (or update) the donations table.
 *
 * @return void
 */
function npmp_create_donations_table() {
	global $wpdb;

	$table   = $wpdb->prefix . 'npmp_donations';
	$charset = $wpdb->get_charset_collate();

	$sql = "CREATE TABLE {$table} (
		id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
		name VARCHAR(255) NOT NULL,
		email VARCHAR(255) NOT NULL,
		amount DECIMAL(10,2) NOT NULL,
		frequency VARCHAR(20) DEFAULT 'one_time',
		gateway VARCHAR(50) DEFAULT 'paypal',
		created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
		PRIMARY KEY (id)
	) {$charset};";

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta( $sql );
}

/**
 * Create (or update) the contacts table.
 *
 * @return void
 */
function npmp_create_contacts_table() {
	global $wpdb;

	$table   = $wpdb->prefix . 'npmp_contacts';
	$charset = $wpdb->get_charset_collate();

	$sql = "CREATE TABLE {$table} (
		id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		email VARCHAR(255) NOT NULL UNIQUE,
		name VARCHAR(255),
		status ENUM('subscribed','unsubscribed','pending') DEFAULT 'pending',
		token VARCHAR(64),
		created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
		updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
		PRIMARY KEY (id)
	) {$charset};";

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta( $sql );
}

/**
 * The newsletter queue table's schema version. Raise it with every change to
 * npmp_create_newsletter_queue_table(), and teach
 * npmp_newsletter_queue_schema_complete() the new pieces.
 *
 * 2 (the release after 2026.11.26): attempts and retry_at, so a failed send
 * waits and tries again, and the status_queued index the per-minute drain
 * reads.
 * 3 (the release after 2026.12.9): last_error, the reason a send failed.
 * 4 (the release after 2026.12.11): sent_via, how a sent row went ('main' or
 * 'backup'). Rows sent before it stay NULL.
 */
const NPMP_NEWSLETTER_QUEUE_DB_VERSION = '4';

/**
 * Create (or update) the newsletter queue table.
 *
 * dbDelta() adds what an existing table lacks, so this upgrades a table from
 * an older release too. It only adds: it never drops a column or touches a
 * row.
 *
 * attempts counts the sends tried for a row, and retry_at (UTC) holds a row
 * that failed back until its next try. status_queued serves the drain's
 * query (status = 'pending', ordered by queued_at and id), and its last
 * column lets MySQL skip rows waiting for a retry without reading them.
 *
 * @return void
 */
function npmp_create_newsletter_queue_table() {
	global $wpdb;

	$table   = $wpdb->prefix . 'npmp_newsletter_queue';
	$charset = $wpdb->get_charset_collate();

	$sql = "CREATE TABLE {$table} (
		id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		newsletter_id BIGINT NOT NULL,
		user_id BIGINT,
		email VARCHAR(255),
		status ENUM('pending','sent','failed') DEFAULT 'pending',
		queued_at DATETIME,
		sent_at DATETIME NULL,
		attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
		retry_at DATETIME NULL,
		last_error VARCHAR(500) NULL,
		sent_via VARCHAR(20) NULL,
		PRIMARY KEY (id),
		KEY newsletter_status (newsletter_id,status),
		KEY status_queued (status,queued_at,id,retry_at)
	) {$charset};";

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta( $sql );
}

/**
 * Whether the queue table has everything schema version
 * NPMP_NEWSLETTER_QUEUE_DB_VERSION adds, read from the live table.
 *
 * @return bool
 */
function npmp_newsletter_queue_schema_complete() {
	global $wpdb;
	$table = $wpdb->prefix . 'npmp_newsletter_queue';

	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Schema check on a fixed table name, the same reads dbDelta() makes.
	$columns = (array) $wpdb->get_results( "SHOW COLUMNS FROM {$table}" );
	$indexes = (array) $wpdb->get_results( "SHOW INDEX FROM {$table}" );
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared

	return npmp_newsletter_queue_schema_missing( wp_list_pluck( $columns, 'Field' ), wp_list_pluck( $indexes, 'Key_name' ) ) === array();
}

/**
 * What the queue table still lacks, by name.
 *
 * @param string[] $columns Column names the table has.
 * @param string[] $indexes Index names the table has.
 * @return string[] Missing column and index names, empty when it's complete.
 */
function npmp_newsletter_queue_schema_missing( $columns, $indexes ) {
	$have = array_map( 'strtolower', array_merge( (array) $columns, (array) $indexes ) );
	return array_values( array_diff( array( 'attempts', 'retry_at', 'status_queued', 'last_error', 'sent_via' ), $have ) );
}

/**
 * Whether the queue table has attempts and retry_at (schema 2), so the drain
 * may use them. Until it does, the drain runs the way 2026.11.26 did.
 *
 * @return bool
 */
function npmp_newsletter_queue_has_retries() {
	return (int) get_option( 'npmp_newsletter_queue_db_version', 0 ) >= 2;
}

/**
 * Whether the queue table has last_error (schema 3). A database that refuses
 * the new column keeps its retries and shows no reasons.
 *
 * @return bool
 */
function npmp_newsletter_queue_has_errors() {
	return (int) get_option( 'npmp_newsletter_queue_db_version', 0 ) >= 3;
}

/**
 * Whether the queue table has sent_via (schema 4). Until it does, sends run as
 * before and Reports shows no backup count.
 *
 * @return bool
 */
function npmp_newsletter_queue_has_route() {
	return (int) get_option( 'npmp_newsletter_queue_db_version', 0 ) >= 4;
}

/**
 * Bring the queue table up to the current schema and record the version.
 *
 * One request at a time: a second request that arrives while the first one
 * alters the table skips the upgrade, and its drain runs the old way. If the
 * database refuses the change (a user without ALTER, say), we record nothing
 * and wait an hour before we try again, and the queue keeps sending the old
 * way meanwhile.
 *
 * @return bool True when the table is on the current schema.
 */
function npmp_upgrade_newsletter_queue_table() {
	if ( ! npmp_mail_queue_lock( 'newsletter_queue_schema', 600 ) ) {
		return false;
	}
	try {
		npmp_create_newsletter_queue_table();
		if ( ! npmp_newsletter_queue_schema_complete() ) {
			set_transient( 'npmp_newsletter_queue_db_retry_later', 1, HOUR_IN_SECONDS );
			return false;
		}
		update_option( 'npmp_newsletter_queue_db_version', NPMP_NEWSLETTER_QUEUE_DB_VERSION );
		// The setup wizard reads this flag as a sign of an earlier install.
		update_option( 'npmp_newsletter_queue_table_created', 1 );
		delete_transient( 'npmp_newsletter_queue_db_retry_later' );
		return true;
	} finally {
		npmp_mail_queue_unlock( 'newsletter_queue_schema' );
	}
}

/**
 * Create or upgrade the newsletter queue table once after an install or an
 * update. Activation runs only on a fresh activation, never on an update, so
 * this is how an existing site gets the new schema.
 *
 * Until 2026.11.26 a flag (npmp_newsletter_queue_table_created) ran this
 * once, so no later change could reach an existing table. The schema version
 * option decides now.
 *
 * We call it from the queue drain (NPMP_Newsletter_Manager::process_queue())
 * and from an admin's screen load, never from a visitor's page: on a table
 * with millions of sent rows the new index takes a while to build, and a
 * visitor's request could time out waiting for it.
 *
 * @return bool True when the table is on the current schema.
 */
function npmp_maybe_create_newsletter_queue_table() {
	if ( (int) get_option( 'npmp_newsletter_queue_db_version', 0 ) >= (int) NPMP_NEWSLETTER_QUEUE_DB_VERSION ) {
		return true;
	}
	if ( get_transient( 'npmp_newsletter_queue_db_retry_later' ) ) {
		return false;
	}
	return npmp_upgrade_newsletter_queue_table();
}

/**
 * Upgrade the queue table when an admin opens a wp-admin screen, so a site
 * whose cron rarely runs still gets the new schema. Visitors' forms post to
 * admin-ajax.php and admin-post.php, which fire admin_init too, so we skip
 * Ajax and anyone who can't manage options.
 *
 * @return void
 */
function npmp_maybe_upgrade_newsletter_queue_in_admin() {
	if ( wp_doing_ajax() || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	npmp_maybe_create_newsletter_queue_table();
}
add_action( 'admin_init', 'npmp_maybe_upgrade_newsletter_queue_in_admin' );

/**
 * Create (or update) the newsletter opens table.
 *
 * @return void
 */
function npmp_create_newsletter_opens_table() {
	global $wpdb;

	$table   = $wpdb->prefix . 'npmp_newsletter_opens';
	$charset = $wpdb->get_charset_collate();

	$sql = "CREATE TABLE {$table} (
		id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		user_id BIGINT NOT NULL,
		newsletter_id BIGINT NOT NULL,
		opened_at DATETIME DEFAULT CURRENT_TIMESTAMP,
		ip_address VARCHAR(100) DEFAULT '',
		user_agent TEXT,
		PRIMARY KEY (id),
		UNIQUE KEY user_newsletter (user_id, newsletter_id)
	) {$charset};";

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta( $sql );
}

/**
 * Create (or update) the newsletter clicks table.
 *
 * @return void
 */
function npmp_create_newsletter_clicks_table() {
	global $wpdb;

	$table   = $wpdb->prefix . 'npmp_newsletter_clicks';
	$charset = $wpdb->get_charset_collate();

	$sql = "CREATE TABLE {$table} (
		id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		newsletter_id BIGINT NOT NULL,
		user_id BIGINT NOT NULL,
		url TEXT NOT NULL,
		clicked_at DATETIME DEFAULT CURRENT_TIMESTAMP,
		ip_address VARCHAR(100) DEFAULT '',
		user_agent TEXT,
		PRIMARY KEY (id),
		KEY newsletter_user (newsletter_id,user_id)
	) {$charset};";

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta( $sql );
}

/**
 * Ensure the newsletter opens/clicks tracking tables exist on sites that
 * activated the plugin before these tables were introduced. Belt-and-braces
 * alongside the activation-time creation above, same reasoning as the other
 * npmp_maybe_create_*_table() functions in this file.
 *
 * @return void
 */
function npmp_maybe_create_newsletter_tracking_tables() {
	if ( get_option( 'npmp_newsletter_tracking_tables_created', false ) ) {
		return;
	}

	npmp_create_newsletter_opens_table();
	npmp_create_newsletter_clicks_table();
	update_option( 'npmp_newsletter_tracking_tables_created', 1 );
}
add_action( 'plugins_loaded', 'npmp_maybe_create_newsletter_tracking_tables', 40 );

/**
 * Create (or update) the gateway payment-verification audit log table.
 *
 * Stores the server-side verification result for each gateway capture
 * (PayPal today): capture id, verified status, and the raw API response,
 * so a successful donation leaves an audit trail instead of the
 * verification response being checked once and discarded. See
 * NPMP_Donation_Manager::log_payment_verification().
 *
 * @return void
 */
function npmp_create_payment_log_table() {
	global $wpdb;

	$table   = $wpdb->prefix . 'npmp_payment_log';
	$charset = $wpdb->get_charset_collate();

	$sql = "CREATE TABLE {$table} (
		id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		donation_id BIGINT UNSIGNED NOT NULL,
		gateway VARCHAR(50) NOT NULL,
		gateway_order_id VARCHAR(100) DEFAULT '',
		gateway_capture_id VARCHAR(100) DEFAULT '',
		status VARCHAR(50) DEFAULT '',
		verified TINYINT(1) NOT NULL DEFAULT 0,
		raw_response LONGTEXT,
		created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
		PRIMARY KEY (id),
		KEY donation_id (donation_id),
		KEY gateway_order (gateway, gateway_order_id)
	) {$charset};";

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta( $sql );
}

/**
 * Ensure the payment log table exists on sites that activated the plugin
 * before this table was introduced (activation hooks only run on a fresh
 * activation, not on every version's already-active install).
 *
 * @return void
 */
function npmp_maybe_create_payment_log_table() {
	if ( get_option( 'npmp_payment_log_table_created', false ) ) {
		return;
	}

	npmp_create_payment_log_table();
	update_option( 'npmp_payment_log_table_created', 1 );
}
add_action( 'plugins_loaded', 'npmp_maybe_create_payment_log_table', 40 );

/**
 * Create (or update) the weekly digest send queue table.
 *
 * The digest used to build its recipient list and mail everyone inline
 * inside a single wp-cron run, so a large subscriber list risked hitting
 * max_execution_time partway through with no way to resume. This table
 * lets npmp_process_weekly_digest() (includes/npmp-subscription-preferences.php)
 * enqueue recipients instead of mailing them directly, and a throttled
 * per-minute cron (npmp_process_digest_queue) drains it in small batches,
 * the same pattern the newsletter queue already uses.
 *
 * @return void
 */
function npmp_create_digest_queue_table() {
	global $wpdb;

	$table   = $wpdb->prefix . 'npmp_digest_queue';
	$charset = $wpdb->get_charset_collate();

	$sql = "CREATE TABLE {$table} (
		id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		email VARCHAR(255) NOT NULL,
		status ENUM('pending','sent','failed') DEFAULT 'pending',
		queued_at DATETIME DEFAULT CURRENT_TIMESTAMP,
		sent_at DATETIME NULL,
		PRIMARY KEY (id),
		KEY status_queued (status, queued_at)
	) {$charset};";

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta( $sql );
}

/**
 * Ensure the digest queue table exists on sites that activated the plugin
 * before this table was introduced.
 *
 * @return void
 */
function npmp_maybe_create_digest_queue_table() {
	if ( get_option( 'npmp_digest_queue_table_created', false ) ) {
		return;
	}

	npmp_create_digest_queue_table();
	update_option( 'npmp_digest_queue_table_created', 1 );
}
add_action( 'plugins_loaded', 'npmp_maybe_create_digest_queue_table', 40 );

/**
 * Seed default newsletter-related options.
 *
 * @return void
 */
function npmp_initialize_default_newsletter_settings() {
	if ( false === get_option( 'npmp_newsletter_can_spam_footer' ) ) {
		update_option(
			'npmp_newsletter_can_spam_footer',
			__(
				"You're receiving this email from [organization] at [address].\nTo unsubscribe, click here: [unsubscribe_url]",
				'nonprofit-manager'
			)
		);
	}

	if ( false === get_option( 'npmp_newsletter_rate_limit' ) ) {
		update_option( 'npmp_newsletter_rate_limit', 10 );
	}
}

/**
 * Ensure a working unsubscribe page exists and is wired to the form settings.
 *
 * Creates a published page containing [npmp_email_unsubscribe] on first
 * activation, then records its ID so CAN-SPAM unsubscribe links resolve out of
 * the box. Skips when an unsubscribe page is already configured and published.
 * Reuses an existing page only when it is clearly the unsubscribe page (named
 * for it and holding the form, npmp_form_page_is_clear()). Until the release
 * 2026.11.21 any page whose text mentioned the shortcode won, notes
 * pages included.
 *
 * @return void
 */
function npmp_maybe_create_unsubscribe_page() {
	$option   = 'npmp_membership_form_settings';
	$settings = get_option( $option, array() );
	if ( ! is_array( $settings ) ) {
		$settings = array();
	}

	$existing = absint( $settings['unsubscribe_page_id'] ?? 0 );
	if ( $existing && 'publish' === get_post_status( $existing ) ) {
		return; // Already set up.
	}

	$found = function_exists( 'npmp_form_page_find' ) ? npmp_form_page_find( 'unsubscribe' ) : 0;

	if ( $found ) {
		$page_id = (int) $found;
	} else {
		$page_id = wp_insert_post(
			array(
				'post_title'   => __( 'Unsubscribe', 'nonprofit-manager' ),
				'post_name'    => 'unsubscribe',
				'post_content' => '[npmp_email_unsubscribe]',
				'post_status'  => 'publish',
				'post_type'    => 'page',
			)
		);
	}

	if ( ! $page_id || is_wp_error( $page_id ) ) {
		return;
	}

	$settings['unsubscribe_page_id'] = (int) $page_id;
	update_option( $option, $settings );
}

/**
 * Determine if newsletter functionality is currently enabled.
 *
 * @return bool
 */
function npmp_newsletters_enabled() {
	$features = get_option(
		'npmp_enabled_features',
		array(
			'members'     => true,
			'newsletters' => false,
		)
	);

	return ( ! empty( $features['members'] ) && ! empty( $features['newsletters'] ) );
}

/**
 * Whether the email jobs need the watch: the newsletters module is on. The
 * scheduled-email sweep loads only with that module, and the queue drain
 * also needs members (npmp_newsletters_enabled()).
 *
 * @return bool
 */
function npmp_email_cron_watch_wanted() {
	$features = get_option( 'npmp_enabled_features', array( 'newsletters' => false ) );
	return is_array( $features ) && ! empty( $features['newsletters'] );
}

/**
 * Keep the email watch on its 5-minute schedule.
 *
 * Through 2026.11.31 the queue drain and the scheduled-email sweep sat on the
 * per-minute schedule forever, 2,880 runs a day with nothing to send on most
 * of them. When two cron runs overlap (a system cron plus page loads, or a run
 * that outlives WordPress's 60-second lock), the slower run writes the same
 * event list the faster one just saved, MySQL changes no row, and WordPress
 * logs "Cron reschedule event error ... could_not_set". No email goes missing,
 * but site owners see the line. Now each job runs only while it has work:
 * we arm it where the work starts (npmp_newsletter_queue_arm(),
 * npmp_scheduled_emails_arm_sweep()), it clears itself on its first idle run,
 * and this watch looks every 5 minutes for work any other path left waiting.
 *
 * Hooked to init as well as activation, because neither of those alone puts
 * the email jobs on a schedule. A new install has no npmp_enabled_features
 * row, so the first save of the Features screen, and the setup wizard, reach
 * update_option() while the option is still missing. WordPress then writes it
 * with add_option() and fires add_option_npmp_enabled_features, never the
 * update_option_ hook npmp_handle_feature_toggle() listens on. Newsletters
 * came on and the queue drain was never scheduled, so every newsletter queued
 * and none sent: the Scheduled Emails tab read "Sent to 2 members" while
 * nothing reached the mail server (plord12 on wordpress.org, 2026-11-19).
 * The init check costs one wp_next_scheduled() read per request and no query.
 * wp-cron.php fires init too, so a site that runs cron from a system job and
 * never serves a page still gets the watch.
 *
 * @return void
 */
function npmp_schedule_newsletter_cron() {
	if ( ! npmp_email_cron_watch_wanted() ) {
		return;
	}

	if ( ! wp_next_scheduled( 'npmp_email_cron_watch' ) ) {
		wp_schedule_event( time(), 'npmp_five_minutes', 'npmp_email_cron_watch' );
	}
}
add_action( 'init', 'npmp_schedule_newsletter_cron' );

/**
 * The watch: run or arm each email job that has work waiting. Same tests the
 * jobs use to clear themselves, so the two can never disagree.
 *
 * wp-cron.php reads the list of due events once, before it runs any of them,
 * so a job armed here runs on the next cron pass, not this one. On a site
 * whose cron runs every 15 minutes that next pass is 15 minutes away, where
 * a job armed forever would have run in this pass. So when work is due now
 * and its job wasn't armed before we looked (an armed job runs on its own),
 * we run that job here, once: the sweep first, since it can queue a
 * newsletter, then one drain batch (npmp_newsletter_queue_drain_now()).
 * Anything left gets its job armed.
 *
 * @return void
 */
function npmp_email_cron_arm_if_needed() {
	if ( ! npmp_email_cron_watch_wanted() ) {
		wp_clear_scheduled_hook( 'npmp_email_cron_watch' );
		return;
	}
	$sweep_armed = (bool) wp_next_scheduled( 'npmp_scheduled_emails_sweep' );
	$drain_armed = (bool) wp_next_scheduled( 'npmp_process_queued_newsletters' );

	if ( function_exists( 'npmp_scheduled_emails_work_waits' ) ) {
		if ( ! $sweep_armed && npmp_scheduled_emails_due_now() ) {
			npmp_scheduled_emails_sweep();
		}
		if ( npmp_scheduled_emails_work_waits() ) {
			npmp_scheduled_emails_arm_sweep();
		}
	}

	if ( npmp_newsletter_queue_work_waits() ) {
		npmp_newsletter_queue_drain_now( $drain_armed );
		if ( npmp_newsletter_queue_work_waits() ) {
			npmp_newsletter_queue_arm();
		}
	}
}
add_action( 'npmp_email_cron_watch', 'npmp_email_cron_arm_if_needed' );

/**
 * Whether the newsletter queue has a reader still to mail: any pending row,
 * a row waiting for its next try included.
 *
 * @return bool
 */
function npmp_newsletter_queue_work_waits() {
	global $wpdb;
	$table = $wpdb->prefix . 'npmp_newsletter_queue';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Dedicated queue table, fixed name, read fresh for the cron decision.
	return null !== $wpdb->get_var( "SELECT id FROM {$table} WHERE status = 'pending' LIMIT 1" );
}

/**
 * Mail one drain batch in this cron pass, through process_queue() and its
 * lock, when readers wait and the drain wasn't armed when the caller started
 * (an armed drain runs on its own). The watch and the sweep call this, since
 * a drain they arm would wait for the next pass. The spacing between batches
 * is enforced inside process_queue()'s lock. The check here only saves a lock
 * round trip, and afterwards we put the drain no sooner than a minute after
 * the last batch.
 *
 * @param bool $was_armed Whether the drain was armed when the caller started.
 * @return void
 */
function npmp_newsletter_queue_drain_now( $was_armed ) {
	if ( $was_armed || ! npmp_newsletters_enabled() || ! class_exists( 'NPMP_Newsletter_Manager' ) ) {
		return;
	}
	if ( time() < npmp_newsletter_queue_earliest_batch() || ! npmp_newsletter_queue_work_waits() ) {
		return;
	}
	NPMP_Newsletter_Manager::process_queue();
	// queue_newsletter() may have armed the drain for now, before our batch,
	// and a site can carry more than one drain event. Clear every one that
	// would run before the next batch may start, then arm once.
	$earliest = npmp_newsletter_queue_earliest_batch();
	for ( $i = 0; $i < 20; $i++ ) {
		$next = wp_next_scheduled( 'npmp_process_queued_newsletters' );
		if ( ! $next || $next >= $earliest ) {
			break;
		}
		wp_unschedule_event( $next, 'npmp_process_queued_newsletters' );
	}
	if ( npmp_newsletter_queue_work_waits() ) {
		npmp_newsletter_queue_arm();
	}
}

/**
 * When the last drain batch started (option npmp_newsletter_queue_last_batch,
 * written by the drain inside its lock before it mails). Read past this
 * request's option cache: another cron runner may have written it since this
 * request first read it, and a stale copy let two batches go out in the same
 * second (review of PR 113).
 *
 * A stamp ahead of the clock (the server's time moved back) counts as now,
 * so the queue waits one spacing and never until that future time.
 *
 * @return int Unix time, 0 when no batch has run.
 */
function npmp_newsletter_queue_last_batch() {
	$name = 'npmp_newsletter_queue_last_batch';
	wp_cache_delete( $name, 'options' );
	$missing = wp_cache_get( 'notoptions', 'options' );
	if ( is_array( $missing ) && isset( $missing[ $name ] ) ) {
		unset( $missing[ $name ] );
		wp_cache_set( 'notoptions', $missing, 'options' );
	}
	return min( (int) get_option( $name, 0 ), time() );
}

/**
 * The time to arm the drain for: a minute after the last batch began. The
 * rate limit is rows per batch, and through 2026.11.31 the drain sat on its
 * per-minute schedule, so batches came about a minute apart.
 *
 * @return int Unix time.
 */
function npmp_newsletter_queue_earliest_batch() {
	return npmp_newsletter_queue_last_batch() + 60;
}

/**
 * Put the queue drain on the per-minute schedule, while newsletters are on,
 * no sooner than a minute after the last batch.
 *
 * A writer in a request that read the cron list while the drain was armed
 * can miss a drain that cleared itself after that read: wp_next_scheduled()
 * answers from the request's copy, says armed, and we arm nothing. The watch
 * finds the row within 5 minutes and runs or arms the drain.
 *
 * @return void
 */
function npmp_newsletter_queue_arm() {
	if ( npmp_newsletters_enabled() && ! wp_next_scheduled( 'npmp_process_queued_newsletters' ) ) {
		wp_schedule_event( max( time(), npmp_newsletter_queue_earliest_batch() ), 'every_minute', 'npmp_process_queued_newsletters' );
	}
}

/**
 * End of a drain run: clear the per-minute drain once the queue is empty.
 * We look again after the clear, so a newsletter queued in between (its
 * writer saw the drain still armed and armed nothing) gets the drain back
 * right away instead of waiting for the watch.
 *
 * @return void
 */
function npmp_newsletter_queue_disarm_if_idle() {
	if ( npmp_newsletter_queue_work_waits() ) {
		return;
	}
	wp_clear_scheduled_hook( 'npmp_process_queued_newsletters' );
	if ( npmp_newsletter_queue_work_waits() ) {
		npmp_newsletter_queue_arm();
	}
}

/**
 * Clear the newsletter processing cron hook.
 *
 * @return void
 */
function npmp_clear_newsletter_cron() {
	wp_clear_scheduled_hook( 'npmp_email_cron_watch' );
	wp_clear_scheduled_hook( 'npmp_process_queued_newsletters' );
	wp_clear_scheduled_hook( 'npmp_send_weekly_digest' );
	wp_clear_scheduled_hook( 'npmp_process_digest_queue' );
	wp_clear_scheduled_hook( 'npmp_scheduled_emails_sweep' );
	// Pending async notification blasts carry per-post args, so clear every
	// instance regardless of args.
	if ( function_exists( 'wp_unschedule_hook' ) ) {
		wp_unschedule_hook( 'npmp_async_post_notification' );
	}
}

/**
 * Handle feature flag changes to keep cron in sync.
 *
 * @param array $old_value Previous option value.
 * @param array $value     New option value.
 * @return void
 */
function npmp_handle_feature_toggle( $old_value, $value ) {
	$old_enabled = ! empty( $old_value['members'] ) && ! empty( $old_value['newsletters'] );
	$new_enabled = ! empty( $value['members'] ) && ! empty( $value['newsletters'] );
	$old_calendar = ! empty( $old_value['calendar'] );
	$new_calendar = ! empty( $value['calendar'] );

	if ( $new_enabled && ! $old_enabled ) {
		npmp_schedule_newsletter_cron();
		// Readers queued while newsletters were off start going out on the
		// next cron pass. Arm only: running the sweep or a drain batch here
		// would mail for up to 240 seconds inside the admin's settings save.
		if ( npmp_newsletter_queue_work_waits() ) {
			npmp_newsletter_queue_arm();
		}
		if ( function_exists( 'npmp_scheduled_emails_work_waits' ) && npmp_scheduled_emails_work_waits() ) {
			npmp_scheduled_emails_arm_sweep();
		}
	} elseif ( ! $new_enabled && $old_enabled ) {
		npmp_clear_newsletter_cron();
	}

	if ( $new_calendar && ! $old_calendar ) {
		$calendar_file = plugin_dir_path( __FILE__ ) . 'npmp-calendar.php';
		if ( file_exists( $calendar_file ) ) {
			require_once $calendar_file;
			if ( function_exists( 'npmp_register_event_post_type' ) ) {
				npmp_register_event_post_type();
			}
			if ( function_exists( 'npmp_register_event_taxonomy' ) ) {
				npmp_register_event_taxonomy();
			}
			if ( function_exists( 'npmp_register_event_tag_taxonomy' ) ) {
				npmp_register_event_tag_taxonomy();
			}
		}
		flush_rewrite_rules();
	} elseif ( ! $new_calendar && $old_calendar ) {
		flush_rewrite_rules();
	}
}
add_action( 'update_option_npmp_enabled_features', 'npmp_handle_feature_toggle', 10, 2 );

/**
 * Register the cron callback once all plugin files have loaded.
 *
 * @return void
 */
function npmp_register_newsletter_cron_handler() {
	if ( class_exists( 'NPMP_Newsletter_Manager' ) ) {
		add_action( 'npmp_process_queued_newsletters', array( 'NPMP_Newsletter_Manager', 'process_queue' ) );
	}
}
add_action( 'plugins_loaded', 'npmp_register_newsletter_cron_handler' );

/**
 * Add a 60-second cron interval for the email jobs while they have work, and
 * a 5-minute one for the watch that arms them.
 *
 * @param array $schedules Existing schedules.
 * @return array
 */
function npmp_register_minutely_schedule( $schedules ) {
	$schedules['every_minute']      = array(
		'interval' => 60,
		'display'  => __( 'Every Minute', 'nonprofit-manager' ),
	);
	$schedules['npmp_five_minutes'] = array(
		'interval' => 300,
		'display'  => __( 'Every 5 Minutes', 'nonprofit-manager' ),
	);
	return $schedules;
}
add_filter( 'cron_schedules', 'npmp_register_minutely_schedule' );
