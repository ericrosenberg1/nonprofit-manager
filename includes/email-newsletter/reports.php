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
    echo '<p class="npmp-page-description">' . esc_html__('Opens, clicks, and failed sends for your 10 latest newsletters.', 'nonprofit-manager') . '</p>';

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

    echo '<table class="widefat fixed striped">';
    echo '<thead>
            <tr>
                <th scope="col">' . esc_html__('Title', 'nonprofit-manager') . '</th>
                <th scope="col">' . esc_html__('Audience', 'nonprofit-manager') . '</th>
                <th scope="col">' . esc_html__('Sent On', 'nonprofit-manager') . '</th>
                <th scope="col">' . esc_html__('Total Recipients', 'nonprofit-manager') . '</th>
                <th scope="col">' . esc_html__('Opens', 'nonprofit-manager') . '</th>
                <th scope="col">' . esc_html__('Clicks', 'nonprofit-manager') . '</th>
                <th scope="col">' . esc_html__('Failed', 'nonprofit-manager') . '</th>
            </tr>
          </thead><tbody>';
          
    // Get stats instance
    $stats = NPMP_Newsletter_Stats::get_instance();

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
        foreach (array($total, $opens, $clicks) as $number) {
            echo '<td>' . esc_html($no_stats ? '—' : (string) intval($number)) . '</td>';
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
