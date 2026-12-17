<?php
/**
 * File path: includes/npmp-uninstall.php
 *
 * The "Delete all data on uninstall" setting and the delete itself.
 *
 * WordPress runs uninstall.php when an owner deletes the plugin from the
 * Plugins screen. Deactivating never runs it. By default we keep everything,
 * so a reinstall finds every contact, gift, and setting where the owner left
 * them. Only when the owner ticks the box on General Settings (option
 * npmp_delete_data_on_uninstall) do we delete the Nonprofit Manager data:
 * the Membership Manager role and its capability, every npmp_ option,
 * transient, and queue lock, our tables (Pro's too, since Pro can't run
 * without this plugin), our posts with their meta, comments, and revisions,
 * our taxonomy terms, our user meta, and our WP-Cron events. Media library
 * files stay, since the site owns them.
 *
 * One box covers free and Pro. Pro's uninstall.php reads the same option and
 * deletes only Pro's part, since free still holds the contacts then.
 *
 * Eric's ruling on handoff item 162(a), 2026-12-08. Unit
 * tests/test-uninstall.php.
 */
defined( 'ABSPATH' ) || exit;

if ( ! defined( 'NPMP_UNINSTALL_OPTION' ) ) {
	define( 'NPMP_UNINSTALL_OPTION', 'npmp_delete_data_on_uninstall' );
}

/**
 * True when the owner ticked "Delete all data on uninstall".
 *
 * @param mixed $value Saved option value.
 * @return bool
 */
function npmp_uninstall_wants_delete( $value ) {
	return in_array( $value, array( 1, '1', true, 'yes', 'on' ), true );
}

/**
 * Free's and Pro's tables, without the site prefix.
 *
 * @return string[]
 */
function npmp_uninstall_tables() {
	return array(
		// Free.
		'npmp_members',
		'npmp_donations',
		'npmp_contacts',
		'npmp_newsletter_queue',
		'npmp_newsletter_opens',
		'npmp_newsletter_clicks',
		'npmp_payment_log',
		'npmp_digest_queue',
		'npmp_scheduled_emails',
		// Pro.
		'npmp_automation_log',
		'npmp_custom_fields',
		'npmp_recurring_donations',
		'npmp_stripe_events',
		'npmp_mailer_queue',
		'npmp_email_sends',
	);
}

/**
 * The SQL that deletes one site's Nonprofit Manager data.
 *
 * Every post type, taxonomy, option, and user meta key we write starts with
 * npmp_, so we match that prefix. Order matters: meta, comments, revisions,
 * and term links go before the posts and terms they point at.
 *
 * @param object $wpdb $wpdb or a stand-in with prefix, the table names, esc_like(), and prepare().
 * @return string[]
 */
function npmp_uninstall_queries( $wpdb ) {
	$like = $wpdb->esc_like( 'npmp_' ) . '%';
	$q    = array();

	// Posts: contacts, gifts, events, newsletters, templates, email bodies.
	// Revisions and their meta first, then meta, comments, and term links.
	$q[] = $wpdb->prepare( "DELETE pm FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} r ON r.ID = pm.post_id INNER JOIN {$wpdb->posts} p ON p.ID = r.post_parent WHERE r.post_type = 'revision' AND p.post_type LIKE %s", $like );
	$q[] = $wpdb->prepare( "DELETE r FROM {$wpdb->posts} r INNER JOIN {$wpdb->posts} p ON p.ID = r.post_parent WHERE r.post_type = 'revision' AND p.post_type LIKE %s", $like );
	$q[] = $wpdb->prepare( "DELETE pm FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.post_type LIKE %s", $like );
	$q[] = $wpdb->prepare( "DELETE cm FROM {$wpdb->commentmeta} cm INNER JOIN {$wpdb->comments} c ON c.comment_ID = cm.comment_id INNER JOIN {$wpdb->posts} p ON p.ID = c.comment_post_ID WHERE p.post_type LIKE %s", $like );
	$q[] = $wpdb->prepare( "DELETE c FROM {$wpdb->comments} c INNER JOIN {$wpdb->posts} p ON p.ID = c.comment_post_ID WHERE p.post_type LIKE %s", $like );
	$q[] = $wpdb->prepare( "DELETE tr FROM {$wpdb->term_relationships} tr INNER JOIN {$wpdb->posts} p ON p.ID = tr.object_id WHERE p.post_type LIKE %s", $like );
	$q[] = $wpdb->prepare( "DELETE FROM {$wpdb->posts} WHERE post_type LIKE %s", $like );

	// Terms: event categories and tags, newsletter topics, Pro's groups.
	$q[] = $wpdb->prepare( "DELETE tr FROM {$wpdb->term_relationships} tr INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id WHERE tt.taxonomy LIKE %s", $like );
	$q[] = $wpdb->prepare( "DELETE tm FROM {$wpdb->termmeta} tm INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = tm.term_id WHERE tt.taxonomy LIKE %s", $like );
	$q[] = $wpdb->prepare( "DELETE t FROM {$wpdb->terms} t INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id WHERE tt.taxonomy LIKE %s", $like );
	$q[] = $wpdb->prepare( "DELETE FROM {$wpdb->term_taxonomy} WHERE taxonomy LIKE %s", $like );

	// Options, transients, and queue locks (npmp_queue_lock_*).
	$q[] = $wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
		$like,
		$wpdb->esc_like( '_transient_npmp_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_npmp_' ) . '%',
		$wpdb->esc_like( '_site_transient_npmp_' ) . '%',
		$wpdb->esc_like( '_site_transient_timeout_npmp_' ) . '%'
	);

	foreach ( npmp_uninstall_tables() as $table ) {
		$q[] = 'DROP TABLE IF EXISTS `' . $wpdb->prefix . $table . '`';
	}

	return $q;
}

/**
 * Take every npmp_ event off one site's WP-Cron.
 *
 * @param array $crons _get_cron_array() result.
 * @return array The cron array without our hooks.
 */
function npmp_uninstall_strip_cron( $crons ) {
	foreach ( (array) $crons as $timestamp => $hooks ) {
		if ( ! is_array( $hooks ) ) {
			continue;
		}
		foreach ( array_keys( $hooks ) as $hook ) {
			if ( 0 === strpos( (string) $hook, 'npmp_' ) ) {
				unset( $crons[ $timestamp ][ $hook ] );
			}
		}
		if ( empty( $crons[ $timestamp ] ) ) {
			unset( $crons[ $timestamp ] );
		}
	}
	return $crons;
}

/**
 * Delete one site's data when its owner ticked the box.
 *
 * @return bool True when we deleted.
 */
function npmp_uninstall_site() {
	global $wpdb;

	if ( ! npmp_uninstall_wants_delete( get_option( NPMP_UNINSTALL_OPTION, 0 ) ) ) {
		return false;
	}

	if ( function_exists( 'remove_role' ) ) {
		remove_role( 'npmp_membership_manager' );
	}
	if ( function_exists( 'wp_roles' ) ) {
		foreach ( array_keys( (array) wp_roles()->roles ) as $name ) {
			$role = get_role( $name );
			if ( $role && ! empty( $role->capabilities['npmp_manage_members'] ) ) {
				$role->remove_cap( 'npmp_manage_members' );
			}
		}
	}

	if ( function_exists( '_get_cron_array' ) && function_exists( '_set_cron_array' ) ) {
		_set_cron_array( npmp_uninstall_strip_cron( _get_cron_array() ) );
	}

	foreach ( npmp_uninstall_queries( $wpdb ) as $sql ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Uninstall. Each query is prepared in npmp_uninstall_queries(), and the table names come from a fixed list.
		$wpdb->query( $sql );
	}

	return true;
}

/**
 * Run the uninstall on this site, or on every site of a network.
 *
 * User meta is shared across a network, so we delete ours only when the
 * main site (or the one site) asked for it.
 *
 * @return int Sites we deleted data from.
 */
function npmp_uninstall_run() {
	global $wpdb;

	$deleted = 0;
	$main    = false;
	if ( function_exists( 'is_multisite' ) && is_multisite() && function_exists( 'get_sites' ) ) {
		foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $site_id ) {
			switch_to_blog( (int) $site_id );
			if ( npmp_uninstall_site() ) {
				++$deleted;
				$main = $main || ( function_exists( 'is_main_site' ) && is_main_site() );
			}
			restore_current_blog();
		}
	} elseif ( npmp_uninstall_site() ) {
		$deleted = 1;
		$main    = true;
	}

	if ( $main ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $wpdb->esc_like( 'npmp_' ) . '%' ) );
	}

	if ( $deleted && function_exists( 'wp_cache_flush' ) ) {
		wp_cache_flush();
	}

	return $deleted;
}
