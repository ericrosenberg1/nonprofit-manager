<?php
defined('ABSPATH') || exit;

/**
 * Class to handle newsletter stats
 */
class NPMP_Newsletter_Stats {
    private static $instance = null;

    /**
     * Count queue rows for a newsletter, optionally filtered by status, with
     * an hour of caching. Backed by the dedicated wp_npmp_newsletter_queue
     * table (see NPMP_Newsletter_Manager::process_queue()) rather than a
     * WP_Query/meta_query scan over wp_posts.
     *
     * @param string $cache_key     Cache key suffix.
     * @param int    $newsletter_id Newsletter ID.
     * @param string $status        Optional status filter ('' for any).
     * @return int
     */
    private function get_cached_queue_count( $cache_key, $newsletter_id, $status = '' ) {
        $cached = wp_cache_get( $cache_key, 'npmp_newsletters' );

        if ( false !== $cached ) {
            return (int) $cached;
        }

        global $wpdb;
        $table = $wpdb->prefix . 'npmp_newsletter_queue';

        if ( '' !== $status ) {
            $count = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Result is cached via wp_cache_set() below. Dedicated queue table.
                $wpdb->prepare(
                    "SELECT COUNT(*) FROM {$table} WHERE newsletter_id = %d AND status = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fixed table name.
                    absint( $newsletter_id ),
                    $status
                )
            );
        } else {
            $count = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Result is cached via wp_cache_set() below. Dedicated queue table.
                $wpdb->prepare(
                    "SELECT COUNT(*) FROM {$table} WHERE newsletter_id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fixed table name.
                    absint( $newsletter_id )
                )
            );
        }

        wp_cache_set( $cache_key, $count, 'npmp_newsletters', HOUR_IN_SECONDS );

        return $count;
    }

    // Get the singleton instance
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    // Get total recipients for a newsletter
    public function get_total_recipients($newsletter_id) {
        $cache_key = 'npmp_total_' . $newsletter_id;
        return $this->get_cached_queue_count( $cache_key, $newsletter_id );
    }
    
    // Get opens count for a newsletter. Backed by the dedicated
    // wp_npmp_newsletter_opens table (see NPMP_Newsletter_Tracker::track_open())
    // instead of a WP_Query/meta_query scan over wp_posts.
    public function get_opens_count($newsletter_id) {
        $cache_key = 'npmp_opens_' . $newsletter_id;
        $cached    = wp_cache_get( $cache_key, 'npmp_newsletters' );

        if ( false !== $cached ) {
            return (int) $cached;
        }

        global $wpdb;
        $table = $wpdb->prefix . 'npmp_newsletter_opens';
        $count = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Result is cached via wp_cache_set() below. Dedicated tracking table.
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$table} WHERE newsletter_id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fixed table name.
                absint( $newsletter_id )
            )
        );

        wp_cache_set( $cache_key, $count, 'npmp_newsletters', HOUR_IN_SECONDS );

        return $count;
    }
    
    // Get link clicks for a newsletter. Click tracking (Newsletter Settings)
    // writes wp_npmp_newsletter_clicks, one row per click. Before the
    // Clicks column, nothing showed these.
    public function get_clicks_count($newsletter_id) {
        $cache_key = 'npmp_clicks_' . $newsletter_id;
        $cached    = wp_cache_get( $cache_key, 'npmp_newsletters' );

        if ( false !== $cached ) {
            return (int) $cached;
        }

        global $wpdb;
        $table = $wpdb->prefix . 'npmp_newsletter_clicks';
        $count = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Result is cached via wp_cache_set() below. Dedicated tracking table.
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$table} WHERE newsletter_id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fixed table name.
                absint( $newsletter_id )
            )
        );

        wp_cache_set( $cache_key, $count, 'npmp_newsletters', HOUR_IN_SECONDS );

        return $count;
    }

    /**
     * Sent rows for several newsletters in one grouped query, with an hour of
     * caching: how many went out, how many have a recorded route, and how many
     * of those went through the backup server. Ask once with every ID on a
     * screen, and the single-newsletter reads below then come from the cache.
     *
     * @param int[] $newsletter_ids Newsletter IDs.
     * @return array<int,array{sent:int,routed:int,backup:int}>
     */
    public function get_send_counts( $newsletter_ids ) {
        $out  = array();
        $miss = array();
        foreach ( array_unique( array_filter( array_map( 'absint', (array) $newsletter_ids ) ) ) as $id ) {
            $cached = wp_cache_get( 'npmp_sends_' . $id, 'npmp_newsletters' );
            if ( is_array( $cached ) ) {
                $out[ $id ] = $cached;
            } else {
                $miss[] = $id;
            }
        }
        if ( ! $miss ) {
            return $out;
        }

        global $wpdb;
        $table = $wpdb->prefix . 'npmp_newsletter_queue';
        // Until the table has sent_via, no row has a recorded route.
        $route = function_exists( 'npmp_newsletter_queue_has_route' ) && npmp_newsletter_queue_has_route()
            ? "COUNT(sent_via) AS routed, SUM(CASE WHEN sent_via = 'backup' THEN 1 ELSE 0 END) AS backup"
            : '0 AS routed, 0 AS backup';
        $marks = implode( ',', array_fill( 0, count( $miss ), '%d' ) );
        $rows  = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Result is cached via wp_cache_set() below. Dedicated queue table.
            $wpdb->prepare(
                "SELECT newsletter_id, COUNT(*) AS sent, {$route} FROM {$table} WHERE status = 'sent' AND newsletter_id IN ({$marks}) GROUP BY newsletter_id", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Fixed table and column names, one %d per ID.
                $miss
            )
        );

        $found = array();
        foreach ( (array) $rows as $row ) {
            $found[ (int) $row->newsletter_id ] = array(
                'sent'   => (int) $row->sent,
                'routed' => (int) $row->routed,
                'backup' => (int) $row->backup,
            );
        }
        foreach ( $miss as $id ) {
            $out[ $id ] = $found[ $id ] ?? array( 'sent' => 0, 'routed' => 0, 'backup' => 0 );
            wp_cache_set( 'npmp_sends_' . $id, $out[ $id ], 'npmp_newsletters', HOUR_IN_SECONDS );
        }
        return $out;
    }

    // Emails the mail server has taken so far.
    public function get_sent_count( $newsletter_id ) {
        $counts = $this->get_send_counts( array( $newsletter_id ) );
        return $counts[ absint( $newsletter_id ) ]['sent'] ?? 0;
    }

    /**
     * Emails the backup server sent. Null when emails went out and none has a
     * recorded route (they went before we started recording it), so a screen
     * can show a dash instead of a made-up 0.
     *
     * @param int $newsletter_id Newsletter ID.
     * @return int|null
     */
    public function get_backup_count( $newsletter_id ) {
        $counts = $this->get_send_counts( array( $newsletter_id ) );
        $one    = $counts[ absint( $newsletter_id ) ] ?? array( 'sent' => 0, 'routed' => 0, 'backup' => 0 );
        return $one['sent'] > 0 && 0 === $one['routed'] ? null : $one['backup'];
    }

    /**
     * Whether a list of newsletters should show the backup count: an add-on's
     * backup server is on, or one of them already went through it.
     *
     * @param int[] $newsletter_ids Newsletter IDs.
     * @return bool
     */
    public function show_backup_count( $newsletter_ids ) {
        /**
         * Filter whether Newsletter Reports shows "Sent by Backup Server". Pro
         * returns true while its backup SMTP server is on.
         *
         * @param bool $show False.
         */
        if ( apply_filters( 'npmp_newsletter_reports_show_backup', false ) ) {
            return true;
        }
        foreach ( $this->get_send_counts( $newsletter_ids ) as $one ) {
            if ( $one['backup'] > 0 ) {
                return true;
            }
        }
        return false;
    }

    // Get failure count for a newsletter
    public function get_failed_count($newsletter_id) {
        $cache_key = 'npmp_failed_' . $newsletter_id;
        return $this->get_cached_queue_count( $cache_key, $newsletter_id, 'failed' );
    }
}

/**
 * Render the Newsletter Reports Page
 * File: includes/email-newsletter/reports.php
 */

function npmp_render_newsletter_reports() {
    npmp_verify_admin_access('edit_npmp_newsletters');
    echo '<div class="wrap npmp-admin-page">';
    npmp_admin_page_title(__('Newsletter Reports', 'nonprofit-manager'));
    echo '<p class="npmp-page-description">' . esc_html__('Sends, opens, clicks, and failed sends for your 10 latest newsletters.', 'nonprofit-manager') . '</p>';

    $newsletters = get_posts([
        'post_type' => 'npmp_newsletter',
        'posts_per_page' => 10,
        'orderby' => 'date',
        'order' => 'DESC',
    ]);

    if (!$newsletters) {
        echo '<p>' . esc_html__('No newsletters sent yet.', 'nonprofit-manager') . ' <a href="' . esc_url(admin_url('post-new.php?post_type=npmp_newsletter')) . '">' . esc_html__('Add a newsletter', 'nonprofit-manager') . '</a></p>';
        echo '</div>';
        return;
    }

    /** This action is documented in includes/npmp-pro-feature-pages.php. */
    do_action('npmp_admin_table_toolbar', 'newsletter_reports', array('limit' => 10));

    // Get stats instance. One query reads every listed newsletter's sends.
    $stats       = NPMP_Newsletter_Stats::get_instance();
    $show_backup = $stats->show_backup_count( wp_list_pluck( $newsletters, 'ID' ) );

    echo '<table class="widefat fixed striped">';
    echo '<thead>
            <tr>
                <th scope="col">' . esc_html__('Title', 'nonprofit-manager') . '</th>
                <th scope="col">' . esc_html__('Audience', 'nonprofit-manager') . '</th>
                <th scope="col">' . esc_html__('Sent On', 'nonprofit-manager') . '</th>
                <th scope="col">' . esc_html__('Total Recipients', 'nonprofit-manager') . '</th>
                <th scope="col">' . esc_html__('Sent So Far', 'nonprofit-manager') . '</th>
                ' . ($show_backup ? '<th scope="col">' . esc_html__('Sent by Backup Server', 'nonprofit-manager') . '</th>' : '') . '
                <th scope="col">' . esc_html__('Opens', 'nonprofit-manager') . '</th>
                <th scope="col">' . esc_html__('Clicks', 'nonprofit-manager') . '</th>
                <th scope="col">' . esc_html__('Failed', 'nonprofit-manager') . '</th>
            </tr>
          </thead><tbody>';

    foreach ($newsletters as $newsletter) {
        $newsletter_id = $newsletter->ID;

        // Get stats using the manager class
        $total = $stats->get_total_recipients($newsletter_id);
        $opens = $stats->get_opens_count($newsletter_id);
        $clicks = $stats->get_clicks_count($newsletter_id);
        $failed = $stats->get_failed_count($newsletter_id);

        $sent_date = get_post_meta($newsletter_id, '_npmp_newsletter_queued_at', true);
        $edit_link = get_edit_post_link($newsletter_id);
        $title     = get_the_title($newsletter_id);
        $audience  = get_post_meta($newsletter_id, '_npmp_newsletter_audience_label', true);
        if (!$audience) {
            $levels   = get_post_meta($newsletter_id, '_npmp_newsletter_levels', true);
            $audience = NPMP_Newsletter_Manager::describe_audience($levels);
        }

        echo '<tr>';
        echo '<td><a href="' . esc_url($edit_link) . '">' . esc_html($title) . '</a>' . (function_exists('npmp_newsletter_scheduled_badge') ? npmp_newsletter_scheduled_badge($newsletter_id) : '') . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The badge is escaped where it's built.
        echo '<td>' . esc_html($audience) . '</td>';
        echo '<td>' . esc_html($sent_date ? mysql2date(get_option('date_format') . ' ' . get_option('time_format'), $sent_date) : '-') . '</td>';
        // An imported newsletter's numbers stayed in the old plugin, so a 0
        // here would be a made-up number.
        $no_stats = function_exists('npmp_newsletter_is_imported') && npmp_newsletter_is_imported($newsletter_id);
        $numbers = array($total, $stats->get_sent_count($newsletter_id));
        if ($show_backup) {
            $numbers[] = $stats->get_backup_count($newsletter_id);
        }
        array_push($numbers, $opens, $clicks);
        foreach ($numbers as $number) {
            echo '<td>' . esc_html($no_stats || null === $number ? '—' : number_format_i18n((int) $number)) . '</td>';
        }
        if ($failed && !$no_stats) {
            $failed_url = add_query_arg('newsletter', (int) $newsletter_id, admin_url('admin.php?page=npmp_failed_sends'));
            /* translators: %d: number of failed sends. */
            $failed_text = sprintf(_n('%d, see why', '%d, see why', (int) $failed, 'nonprofit-manager'), (int) $failed);
            echo '<td><a href="' . esc_url($failed_url) . '">' . esc_html($failed_text) . '</a></td>';
        } else {
            echo '<td>' . esc_html($no_stats ? '—' : '0') . '</td>';
        }
        echo '</tr>';
    }

    echo '</tbody></table>';
    echo '</div>';
}
