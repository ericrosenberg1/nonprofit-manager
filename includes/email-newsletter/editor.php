<?php
defined('ABSPATH') || exit;

/**
 * Register Newsletter CPT
 */
add_action('init', 'npmp_register_newsletter_cpt');
function npmp_register_newsletter_cpt() {
    register_post_type('npmp_newsletter', [
        'labels' => npmp_post_type_labels('npmp_newsletter'),
        'public' => false,
        'show_ui' => true,
        'show_in_menu' => false, // We add it manually via our submenu
        // Lists "Newsletter" under + New in the admin bar. With show_in_menu
        // false WordPress would default this to false. Core shows the entry
        // only to users who hold create_posts, which is edit_npmp_newsletters.
        'show_in_admin_bar' => true,
        'menu_position' => 56,
        // A featured image shows on the public web version and in public
        // lists, the way an event's does. The email itself leaves it out.
        'supports' => ['title', 'editor', 'thumbnail'],
        'show_in_rest' => true, // enables Gutenberg
        // Own capability type so the Membership Manager role can write
        // newsletters without edit_posts. npmp_filter_staff_caps() grants
        // each newsletter capability to anyone holding the matching post
        // capability, so Editors, Authors and Contributors keep exactly the
        // access they had.
        'capability_type' => ['npmp_newsletter', 'npmp_newsletters'],
        'map_meta_cap' => true,
    ]);
}

add_action('init', 'npmp_register_newsletter_taxonomy');
function npmp_register_newsletter_taxonomy() {
    register_taxonomy(
        'npmp_newsletter_topic',
        ['npmp_newsletter'],
        [
            'labels' => [
                'name' => __('Newsletter Topics', 'nonprofit-manager'),
                'singular_name' => __('Newsletter Topic', 'nonprofit-manager'),
                'search_items' => __('Search Topics', 'nonprofit-manager'),
                'all_items' => __('All Topics', 'nonprofit-manager'),
                'edit_item' => __('Edit Topic', 'nonprofit-manager'),
                'update_item' => __('Update Topic', 'nonprofit-manager'),
                'add_new_item' => __('Add Topic', 'nonprofit-manager'),
                'new_item_name' => __('New Topic Name', 'nonprofit-manager'),
                'view_item' => __('View Topic', 'nonprofit-manager'),
                'popular_items' => __('Popular Topics', 'nonprofit-manager'),
                'separate_items_with_commas' => __('Separate topics with commas', 'nonprofit-manager'),
                'add_or_remove_items' => __('Add or remove topics', 'nonprofit-manager'),
                'choose_from_most_used' => __('Choose from the most used topics', 'nonprofit-manager'),
                'not_found' => __('No topics found.', 'nonprofit-manager'),
                'no_terms' => __('No topics', 'nonprofit-manager'),
                'back_to_items' => __('Go to Topics', 'nonprofit-manager'),
                'menu_name' => __('Topics', 'nonprofit-manager'),
            ],
            'public' => false,
            'show_ui' => true,
            'show_admin_column' => true,
            'show_in_rest' => true,
            'rewrite' => false,
            'hierarchical' => false,
            // Tagging a newsletter follows newsletter editing rights, so a
            // Membership Manager can file issues by topic. Renaming or
            // deleting topics stays with manage_categories, as before.
            'capabilities' => [
                'manage_terms' => 'manage_categories',
                'edit_terms'   => 'manage_categories',
                'delete_terms' => 'manage_categories',
                'assign_terms' => 'edit_npmp_newsletters',
            ],
        ]
    );
}

/**
 * Let users who edit newsletters without edit_posts (Membership Managers)
 * open the newsletter list and the block editor's "add new" screen.
 *
 * Both post types stay out of the menu (show_in_menu false), so WordPress
 * resolves edit.php / post-new.php for them against the Posts menu, which a
 * user without edit_posts can't open, and refuses the screen. Registering
 * the screens under Email Newsletters gives WordPress the right parent.
 * npmp_newsletter_hide_editor_screens() takes them back out of the rendered
 * menu, so nobody sees extra items.
 *
 * @return void
 */
function npmp_newsletter_register_editor_screens() {
    if (current_user_can('edit_posts') || !current_user_can('edit_npmp_newsletters')) {
        return;
    }
    foreach (['npmp_newsletter', 'npmp_nl_template', 'npmp_email_body'] as $type) {
        add_submenu_page('npmp-newsletters', '', '', 'edit_npmp_newsletters', 'edit.php?post_type=' . $type);
        if ('npmp_newsletter' !== $type) { // Add Newsletter is already a visible item.
            add_submenu_page('npmp-newsletters', '', '', 'edit_npmp_newsletters', 'post-new.php?post_type=' . $type);
        }
    }
}
add_action('admin_menu', 'npmp_newsletter_register_editor_screens', 20);

/**
 * Remove the entries added by npmp_newsletter_register_editor_screens() from
 * the menu before it renders. WordPress has already checked access by then.
 *
 * @return void
 */
function npmp_newsletter_hide_editor_screens() {
    global $submenu;
    if (empty($submenu['npmp-newsletters'])) {
        return;
    }
    foreach ($submenu['npmp-newsletters'] as $index => $item) {
        // Only the untitled entries. "Add Newsletter" is a real menu item.
        if (isset($item[2]) && '' === (string) ($item[0] ?? '') && preg_match('#^(edit|post-new)\.php\?post_type=npmp_(newsletter|nl_template|email_body)$#', $item[2])) {
            unset($submenu['npmp-newsletters'][$index]);
        }
    }
}
add_action('admin_head', 'npmp_newsletter_hide_editor_screens');

/**
 * Render New Newsletter Page
 */
function npmp_render_newsletter_editor() {
    npmp_verify_admin_access('edit_npmp_newsletters');
    // Old links to admin.php?page=npmp-newsletters land here. The menu's
    // Add Newsletter item opens the block editor directly.
    echo '<div class="wrap npmp-admin-page">';
    npmp_admin_page_title(__('Newsletters', 'nonprofit-manager'), array(__('Add Newsletter', 'nonprofit-manager') => admin_url('post-new.php?post_type=npmp_newsletter')));

    // List past newsletters
    $newsletters = get_posts([
        'post_type' => 'npmp_newsletter',
        'posts_per_page' => 10,
        'orderby' => 'date',
        'order' => 'DESC',
    ]);

    if ($newsletters) {
        echo '<h2>' . esc_html__('Recent Newsletters', 'nonprofit-manager') . '</h2><ul>';
        foreach ($newsletters as $post) {
            echo '<li><a href="' . esc_url(get_edit_post_link($post->ID)) . '">' . esc_html($post->post_title) . '</a></li>';
        }
        echo '</ul>';
    } else {
        echo '<p>' . esc_html__('No newsletters created yet.', 'nonprofit-manager') . '</p>';
    }

    echo '</div>';
}

/**
 * The Newsletter Archive screen's search, sort and filters, from a request
 * array ($_GET, or the npmp_view array a bulk form posts back). Returns only
 * what differs from the default view, every value cleaned, so a link built
 * from it stays short and can't carry anything else.
 *
 * @param array $src Request array, still slashed.
 * @return array<string,string> Any of s, npmp_topic, npmp_status, orderby, order, paged.
 */
function npmp_newsletter_archive_view_args(array $src) {
    $view = [];

    $search = isset($src['s']) && is_scalar($src['s']) ? trim(sanitize_text_field(wp_unslash((string) $src['s']))) : '';
    if ('' !== $search) {
        $view['s'] = $search;
    }

    $topic = isset($src['npmp_topic']) && is_scalar($src['npmp_topic']) ? sanitize_text_field(wp_unslash((string) $src['npmp_topic'])) : '';
    if ('' !== $topic) {
        $view['npmp_topic'] = $topic;
    }

    $status = isset($src['npmp_status']) && is_scalar($src['npmp_status']) ? sanitize_key(wp_unslash((string) $src['npmp_status'])) : '';
    if (in_array($status, ['publish', 'draft', 'pending'], true)) {
        $view['npmp_status'] = $status;
    }

    $sort = npmp_newsletter_archive_sort(
        isset($src['orderby']) && is_scalar($src['orderby']) ? sanitize_key(wp_unslash((string) $src['orderby'])) : '',
        isset($src['order']) && is_scalar($src['order']) ? sanitize_key(wp_unslash((string) $src['order'])) : ''
    );
    if ('' !== $sort['orderby']) {
        $view['orderby'] = $sort['orderby'];
        $view['order']   = strtolower($sort['order']);
    }

    $paged = isset($src['paged']) && is_scalar($src['paged']) ? absint($src['paged']) : 0;
    if ($paged > 1) {
        $view['paged'] = (string) $paged;
    }

    return $view;
}

/**
 * One sortable column header, in the markup WordPress list tables use, so the
 * arrows and the screen reader text come from core's own styles.
 *
 * @param string $label  Column label.
 * @param string $column Key from npmp_newsletter_archive_sort_columns().
 * @param array  $view   Current view from npmp_newsletter_archive_view_args().
 * @param array  $sort   Current sort from npmp_newsletter_archive_sort().
 * @return string HTML.
 */
function npmp_newsletter_archive_sort_header($label, $column, array $view, array $sort) {
    unset($view['paged']); // A new sort starts on page 1.
    $next   = npmp_newsletter_archive_sort_next($sort, $column);
    $sorted = $sort['orderby'] === $column;
    $url    = add_query_arg(
        array_merge($view, ['orderby' => $column, 'order' => $next]),
        admin_url('admin.php?page=npmp_newsletter_archive')
    );
    $class = 'manage-column sortable ' . ($sorted ? 'sorted ' . strtolower($sort['order']) : ('asc' === $next ? 'desc' : 'asc'));
    $aria  = $sorted ? ' aria-sort="' . ('ASC' === $sort['order'] ? 'ascending' : 'descending') . '"' : '';

    return '<th scope="col" class="' . esc_attr($class) . '"' . $aria . '><a href="' . esc_url($url) . '"><span>' . esc_html($label) . '</span>'
        . '<span class="sorting-indicators"><span class="sorting-indicator asc" aria-hidden="true"></span><span class="sorting-indicator desc" aria-hidden="true"></span></span>'
        . '<span class="screen-reader-text">' . esc_html('asc' === $next ? __('Sort ascending.', 'nonprofit-manager') : __('Sort descending.', 'nonprofit-manager')) . '</span></a></th>';
}

/**
 * Sort the Newsletter Archive in SQL. The sort columns that come from post
 * meta use one LEFT JOIN, so a newsletter with no value still lists. Only
 * queries that carry npmp_archive_sort (set by the screen, from a whitelist)
 * are touched.
 *
 * @param array    $clauses Query clauses.
 * @param WP_Query $query   Query.
 * @return array
 */
function npmp_newsletter_archive_sort_clauses($clauses, $query) {
    global $wpdb;
    $column = (string) $query->get('npmp_archive_sort');
    $order  = 'ASC' === strtoupper((string) $query->get('npmp_archive_order')) ? 'ASC' : 'DESC';
    if ('' === $column || !isset(npmp_newsletter_archive_sort_columns()[$column])) {
        return $clauses;
    }

    $metas = [
        'sent'       => ['_npmp_newsletter_queued_at', "COALESCE(npmp_sort.meta_value, '')"],
        'recipients' => ['_npmp_newsletter_recipient_total', 'CAST(COALESCE(npmp_sort.meta_value, 0) AS UNSIGNED)'],
        'public'     => [NPMP_NEWSLETTER_PUBLIC_META, "CASE WHEN npmp_sort.meta_value = '1' THEN 1 ELSE 0 END"],
    ];

    if ('title' === $column) {
        $expr = "{$wpdb->posts}.post_title";
    } else {
        list($key, $expr) = $metas[$column];
        $clauses['join'] .= $wpdb->prepare(" LEFT JOIN {$wpdb->postmeta} AS npmp_sort ON ({$wpdb->posts}.ID = npmp_sort.post_id AND npmp_sort.meta_key = %s)", $key); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names only.
    }

    // Ties fall back to newest first, so a page never reshuffles between loads.
    $clauses['orderby'] = "{$expr} {$order}, {$wpdb->posts}.post_date DESC, {$wpdb->posts}.ID DESC";
    return $clauses;
}
add_filter('posts_clauses', 'npmp_newsletter_archive_sort_clauses', 10, 2);

/**
 * Render the Newsletter Archive admin page.
 */
function npmp_render_newsletter_archive() {
    npmp_verify_admin_access('edit_npmp_newsletters');

    $per_page = 20;
    // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only query parameters drive archive filtering and are sanitized.
    $view  = npmp_newsletter_archive_view_args($_GET);
    $paged = isset($view['paged']) ? (int) $view['paged'] : 1;
    // phpcs:enable WordPress.Security.NonceVerification.Recommended
    $selected_topic  = $view['npmp_topic'] ?? '';
    $selected_status = $view['npmp_status'] ?? 'any';
    $search          = $view['s'] ?? '';
    $sort            = npmp_newsletter_archive_sort($view['orderby'] ?? '', $view['order'] ?? '');

    $query_args = [
        'post_type'      => 'npmp_newsletter',
        'posts_per_page' => $per_page,
        'paged'          => $paged,
        'orderby'        => 'date',
        'order'          => 'DESC',
    ];

    if ('' !== $search) {
        // Core searches the title, excerpt and body with one LIKE per word.
        $query_args['s'] = $search;
    }

    if ('' !== $sort['orderby']) {
        // Sorted in SQL by npmp_newsletter_archive_sort_clauses(), so a list
        // of thousands never loads into PHP.
        $query_args['npmp_archive_sort']  = $sort['orderby'];
        $query_args['npmp_archive_order'] = $sort['order'];
    }

    if ('any' !== $selected_status && '' !== $selected_status) {
        $query_args['post_status'] = $selected_status;
    } else {
        $query_args['post_status'] = ['publish', 'draft', 'pending', 'future'];
    }

    if ($selected_topic) {
        // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Topic filtering relies on taxonomy queries.
        $query_args['tax_query'] = [
            [
                'taxonomy' => 'npmp_newsletter_topic',
                'field'    => 'slug',
                'terms'    => $selected_topic,
            ],
        ];
    }

    $query = new WP_Query($query_args);

    $topics = get_terms(
        [
            'taxonomy'   => 'npmp_newsletter_topic',
            'hide_empty' => false,
        ]
    );

    echo '<div class="wrap npmp-admin-page">';
    npmp_admin_page_title(__('Newsletter Archive', 'nonprofit-manager'), array(__('Add Newsletter', 'nonprofit-manager') => admin_url('post-new.php?post_type=npmp_newsletter')));
    echo '<p class="npmp-page-description">' . esc_html__('Browse past newsletters, duplicate ones that worked, and see who got each one.', 'nonprofit-manager') . '</p>';

    echo '<form method="get" class="tablenav top npmp-filter-bar">';
    echo '<input type="hidden" name="page" value="npmp_newsletter_archive">';
    if ('' !== $sort['orderby']) {
        echo '<input type="hidden" name="orderby" value="' . esc_attr($sort['orderby']) . '">';
        echo '<input type="hidden" name="order" value="' . esc_attr(strtolower($sort['order'])) . '">';
    }
    echo '<p class="search-box">';
    echo '<label class="screen-reader-text" for="npmp-archive-search">' . esc_html__('Search newsletters', 'nonprofit-manager') . '</label>';
    echo '<input type="search" id="npmp-archive-search" name="s" value="' . esc_attr($search) . '">';
    submit_button(esc_html__('Search newsletters', 'nonprofit-manager'), '', '', false, ['id' => 'npmp-archive-search-submit']);
    echo '</p>';
    echo '<div class="alignleft actions">';

    echo '<label class="screen-reader-text" for="npmp_topic">' . esc_html__('Filter by topic', 'nonprofit-manager') . '</label>';
    echo '<select name="npmp_topic" id="npmp_topic">';
    echo '<option value="">' . esc_html__('All topics', 'nonprofit-manager') . '</option>';
    foreach ($topics as $topic) {
        echo '<option value="' . esc_attr($topic->slug) . '"' . selected($selected_topic, $topic->slug, false) . '>' . esc_html($topic->name) . '</option>';
    }
    echo '</select> ';

    echo '<label class="screen-reader-text" for="npmp_status">' . esc_html__('Filter by status', 'nonprofit-manager') . '</label>';
    echo '<select name="npmp_status" id="npmp_status">';
    $statuses = [
        'any'     => __('All statuses', 'nonprofit-manager'),
        'publish' => __('Published', 'nonprofit-manager'),
        'draft'   => __('Draft', 'nonprofit-manager'),
        'pending' => __('Pending', 'nonprofit-manager'),
    ];
    foreach ($statuses as $value => $label) {
        echo '<option value="' . esc_attr($value) . '"' . selected($selected_status, $value, false) . '>' . esc_html($label) . '</option>';
    }
    echo '</select> ';

    submit_button(esc_html__('Filter', 'nonprofit-manager'), 'secondary', '', false);
    if ($view) {
        echo ' <a class="button" href="' . esc_url(npmp_newsletter_public_bulk_back()) . '">' . esc_html__('Clear', 'nonprofit-manager') . '</a>';
    }
    echo '</div>';
    echo '</form>';

    if ('' !== $search) {
        echo '<p class="npmp-archive-search-note">' . esc_html(
            sprintf(
                /* translators: 1: number of newsletters, 2: the words searched for. */
                _n('%1$s newsletter matches "%2$s".', '%1$s newsletters match "%2$s".', (int) $query->found_posts, 'nonprofit-manager'),
                number_format_i18n((int) $query->found_posts),
                $search
            )
        ) . '</p>';
    }

    if (function_exists('npmp_newsletter_public_bulk_notices')) {
        npmp_newsletter_public_bulk_notices();
    }

    if ($query->have_posts()) {
        // Show in or hide from the public archive, for whoever can send.
        $bulk = function_exists('npmp_newsletter_public_bulk_controls') && npmp_newsletter_public_bulk_controls($view);
        // Scrolls sideways on a phone instead of pushing the whole screen wider.
        echo '<div class="npmp-archive-table-wrap" style="overflow-x:auto">';
        echo '<table class="widefat striped">';
        echo '<thead><tr>';
        if ($bulk) {
            echo npmp_newsletter_public_bulk_header(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped where it's built.
        }
        echo npmp_newsletter_archive_sort_header(__('Title', 'nonprofit-manager'), 'title', $view, $sort); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped where it's built.
        echo '<th scope="col">' . esc_html__('Topics', 'nonprofit-manager') . '</th>';
        echo '<th scope="col">' . esc_html__('Audience', 'nonprofit-manager') . '</th>';
        echo npmp_newsletter_archive_sort_header(__('Last Sent', 'nonprofit-manager'), 'sent', $view, $sort); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped where it's built.
        echo npmp_newsletter_archive_sort_header(__('Recipients', 'nonprofit-manager'), 'recipients', $view, $sort); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped where it's built.
        echo npmp_newsletter_archive_sort_header(__('Public', 'nonprofit-manager'), 'public', $view, $sort); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped where it's built.
        echo '<th scope="col">' . esc_html__('Actions', 'nonprofit-manager') . '</th>';
        echo '</tr></thead><tbody>';

        while ($query->have_posts()) {
            $query->the_post();
            $post_id       = get_the_ID();
            $topic_terms   = get_the_terms($post_id, 'npmp_newsletter_topic');
            $topic_labels  = [];
            if (!is_wp_error($topic_terms) && $topic_terms) {
                foreach ($topic_terms as $term) {
                    $topic_labels[] = $term->name;
                }
            }

            $audience = npmp_newsletter_get_audience_label($post_id);
            $sent_at  = get_post_meta($post_id, '_npmp_newsletter_queued_at', true);
            $recipient_total = get_post_meta($post_id, '_npmp_newsletter_recipient_total', true);
            $recipient_total = $recipient_total ? intval($recipient_total) : '—';

            $duplicate_url = wp_nonce_url(
                add_query_arg(
                    [
                        'action'        => 'npmp_duplicate_newsletter',
                        'newsletter_id' => $post_id,
                    ],
                    admin_url('admin.php')
                ),
                'npmp_duplicate_newsletter_' . $post_id
            );

            echo '<tr>';
            if ($bulk) {
                echo npmp_newsletter_public_bulk_checkbox($post_id, get_the_title()); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped where it's built.
            }
            echo '<td><a href="' . esc_url(get_edit_post_link($post_id)) . '">' . esc_html(get_the_title()) . '</a>' . (function_exists('npmp_newsletter_scheduled_badge') ? npmp_newsletter_scheduled_badge($post_id) : '') . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The badge is escaped where it's built.
            echo '<td>' . esc_html($topic_labels ? implode(', ', $topic_labels) : '—') . '</td>';
            echo '<td>' . esc_html($audience) . '</td>';
            echo '<td>' . esc_html($sent_at ? mysql2date(get_option('date_format') . ' ' . get_option('time_format'), $sent_at) : '—') . '</td>';
            echo '<td>' . esc_html($recipient_total) . '</td>';
            echo '<td>' . esc_html('1' === (string) get_post_meta($post_id, NPMP_NEWSLETTER_PUBLIC_META, true) ? __('Yes', 'nonprofit-manager') : __('No', 'nonprofit-manager')) . '</td>';
            echo '<td><a class="button button-small" href="' . esc_url(npmp_newsletter_preview_url($post_id)) . '" target="_blank" rel="noopener">' . esc_html__('Preview', 'nonprofit-manager') . '</a> ';
            echo '<a class="button button-small" href="' . esc_url($duplicate_url) . '">' . esc_html__('Duplicate', 'nonprofit-manager') . '</a></td>';
            echo '</tr>';
        }

        echo '</tbody></table></div>';

        $pagination = paginate_links(
            [
                'base'      => add_query_arg(array_merge($view, ['paged' => '%#%']), admin_url('admin.php?page=npmp_newsletter_archive')),
                'format'    => '',
                'prev_text' => __('&laquo;', 'nonprofit-manager'),
                'next_text' => __('&raquo;', 'nonprofit-manager'),
                'total'     => $query->max_num_pages,
                'current'   => $paged,
            ]
        );

        if ($pagination) {
            echo '<div class="tablenav"><div class="tablenav-pages">' . wp_kses_post($pagination) . '</div></div>';
        }
    } else {
        echo '<p>' . esc_html__('No newsletters match these filters.', 'nonprofit-manager') . ' <a href="' . esc_url(admin_url('post-new.php?post_type=npmp_newsletter')) . '">' . esc_html__('Add a newsletter', 'nonprofit-manager') . '</a></p>';
    }

    wp_reset_postdata();
    echo '</div>';
}

/**
 * Add Sidebar Metabox to Editor
 */
add_action('add_meta_boxes', function () {
    add_meta_box(
        'npmp_newsletter_send_controls',
        esc_html__('Send Newsletter', 'nonprofit-manager'),
        'npmp_newsletter_send_controls_html',
        'npmp_newsletter',
        'side',
        'high'
    );
});

function npmp_newsletter_send_controls_html($post) {
    // Imported from another plugin after it went out there: no send controls.
    if (function_exists('npmp_newsletter_imported_notice_html') && npmp_newsletter_imported_notice_html($post)) {
        return;
    }
    $send_nonce        = wp_create_nonce('npmp_send_newsletter_' . $post->ID);
    $test_nonce        = wp_create_nonce('npmp_send_test_' . $post->ID);
    $meta_nonce        = wp_create_nonce('npmp_save_newsletter_meta_' . $post->ID);
    $levels_option     = array_map('sanitize_text_field', (array) get_option('npmp_membership_levels', []));
    sort($levels_option);
    $selected_levels   = get_post_meta($post->ID, '_npmp_newsletter_levels', true);
    $selected_levels   = is_array($selected_levels) ? array_map('sanitize_text_field', $selected_levels) : [];
    $preheader         = get_post_meta($post->ID, '_npmp_newsletter_preheader', true);
    $queued_at         = get_post_meta($post->ID, '_npmp_newsletter_queued_at', true);
    $recipient_total   = get_post_meta($post->ID, '_npmp_newsletter_recipient_total', true);
    $audience_label    = npmp_newsletter_get_audience_label($post->ID);
    // Subscribed only, so each number matches who the send reaches. It
    // counted unsubscribed and inactive contacts too.
    $level_counts      = class_exists('NPMP_Member_Manager') ? NPMP_Member_Manager::get_instance()->count_by_level('subscribed') : [];
    $count_all         = class_exists('NPMP_Member_Manager') ? NPMP_Member_Manager::get_instance()->count_members(['status' => 'subscribed', 'per_page' => -1]) : 0;

    echo '<input type="hidden" name="npmp_newsletter_meta_nonce" value="' . esc_attr($meta_nonce) . '">';

    if ($queued_at) {
        echo '<p><strong>' . esc_html__('Last queued:', 'nonprofit-manager') . '</strong> ' . esc_html(mysql2date(get_option('date_format') . ' ' . get_option('time_format'), $queued_at)) . '</p>';
        if ($recipient_total) {
            echo '<p><strong>' . esc_html__('Recipients queued:', 'nonprofit-manager') . '</strong> ' . esc_html((int) $recipient_total) . '</p>';
        }
    }

    echo '<p><label for="npmp-newsletter-preheader"><strong>' . esc_html__('Preheader', 'nonprofit-manager') . '</strong></label>';
    echo '<input type="text" id="npmp-newsletter-preheader" name="npmp_newsletter_preheader" class="widefat" value="' . esc_attr($preheader) . '" placeholder="' . esc_attr__('Short summary that appears next to the subject line.', 'nonprofit-manager') . '"></p>';
    echo '<p class="description npmp-newsletter-tags">' . esc_html__('To greet each reader by name, type [first_name] in the subject, preheader, body or template. [first_name default="Member"] fills in a word for contacts with no name. You can also use the [last_name] and [name] tags.', 'nonprofit-manager') . wp_kses_post(npmp_email_recipient_tag_help_suffix()) . '</p>';

    echo '<fieldset class="npmp-newsletter-audience">';
    echo '<legend><strong>' . esc_html__('Audience', 'nonprofit-manager') . '</strong></legend>';
    echo '<p>' . esc_html__('Select who should receive this newsletter.', 'nonprofit-manager') . '</p>';

    // All Members option. Picked groups narrow the audience, so the box
    // stays unticked for a group newsletter, as the author left it. It came
    // back ticked on every reload, which read as "the group was ignored".
    $all_checked  = empty($selected_levels) && !npmp_newsletter_has_groups($post->ID);
    /* translators: %s: plural word for members, such as Members. */
    $all_label    = sprintf(__('All %s', 'nonprofit-manager'), npmp_label('members'));
    /* translators: %s: plural word for members, such as Members. */
    $none_label   = sprintf(__('%s without a level', 'nonprofit-manager'), npmp_label('members'));
    echo '<label style="display:block;margin-bottom:8px;font-weight:600;"><input type="checkbox" class="npmp-newsletter-level npmp-newsletter-all" data-label="' . esc_attr($all_label) . '" name="npmp_newsletter_levels[]" value="__all__"' . checked(true, $all_checked, false) . '> ' . esc_html($all_label);
    if ($count_all) {
        echo ' <span class="description">(' . esc_html($count_all) . ')</span>';
    }
    echo '</label>';

    echo '<div class="npmp-newsletter-specific-levels" style="' . ($all_checked ? 'opacity:0.5;pointer-events:none;' : '') . '">';
    // "Groups" are a Pro feature with their own picker below, so these say levels.
    echo '<p class="description" style="margin-top:0;">' . esc_html(sprintf(/* translators: %s: lowercase plural word for membership levels, such as membership levels or dues levels. */ __('Or pick %s:', 'nonprofit-manager'), npmp_label('levels_lc'))) . '</p>';

    foreach ($levels_option as $level_label) {
        $value   = $level_label;
        $checked = in_array($value, $selected_levels, true);
        $count   = isset($level_counts[$value]) ? (int) $level_counts[$value] : 0;
        echo '<label style="display:block;margin-bottom:4px;margin-left:20px;"><input type="checkbox" class="npmp-newsletter-level npmp-newsletter-specific" data-label="' . esc_attr($level_label) . '" name="npmp_newsletter_levels[]" value="' . esc_attr($value) . '"' . checked(true, $checked, false) . ' ' . disabled($all_checked, true, false) . '> ' . esc_html($level_label);
        if ($count) {
            echo ' <span class="description">(' . esc_html($count) . ')</span>';
        }
        echo '</label>';
    }

    $none_checked = in_array('__none__', $selected_levels, true);
    $none_count   = isset($level_counts['']) ? (int) $level_counts[''] : 0;
    echo '<label style="display:block;margin-bottom:4px;margin-left:20px;"><input type="checkbox" class="npmp-newsletter-level npmp-newsletter-specific" data-label="' . esc_attr($none_label) . '" name="npmp_newsletter_levels[]" value="__none__"' . checked(true, $none_checked, false) . ' ' . disabled($all_checked, true, false) . '> ' . esc_html($none_label);
    if ($none_count) {
        echo ' <span class="description">(' . esc_html($none_count) . ')</span>';
    }
    echo '</label>';
    echo '</div>';

    if ($count_all) {
        echo '<p class="description">' . esc_html(
            sprintf(
                /* translators: 1: lowercase plural word for members, such as members, 2: how many are subscribed. */
                __('Total subscribed %1$s: %2$d', 'nonprofit-manager'),
                npmp_label('members_lc'),
                $count_all
            )
        ) . '</p>';
    }

    // Inputs printed in this wrapper also ride the Send, Send test, and
    // Send later requests (newsletter-editor.js and npmp-scheduled-emails.js
    // serialize it), so an add-on's audience picker saves either way.
    echo '<div class="npmp-newsletter-audience-extra">';
    /**
     * Fires inside the newsletter's Audience box, after the level checkboxes.
     * Pro renders its Groups picker here, and free shows a greyed one. Read
     * your inputs back on `npmp_newsletter_audience_saved`.
     *
     * @param WP_Post $post The newsletter being edited.
     */
    do_action('npmp_newsletter_audience_fields', $post);
    echo '</div>';

    echo '</fieldset>';

    /**
     * Fires after the audience level checkboxes in the newsletter editor.
     *
     * Pro's segmentation feature renders its "Send to Segment" dropdown
     * through this hook. The Pro listener existed but nothing fired the
     * hook, so the segment picker never appeared in the editor.
     *
     * @param int $newsletter_id Newsletter post ID.
     */
    do_action('npmp_newsletter_recipient_options', $post->ID);

    $npmp_list_words = npmp_newsletter_list_words();
    echo '<p><strong>' . esc_html__('Current selection:', 'nonprofit-manager') . '</strong> <span class="npmp-newsletter-audience-label" data-default="' . esc_attr(sprintf(/* translators: %s: lowercase plural word for members, such as members. */ __('All subscribed %s', 'nonprofit-manager'), npmp_label('members_lc')))
        /* translators: %s: group names, such as "Art Club, Walking". */
        . '" data-groups-only="' . esc_attr__('Members of %s', 'nonprofit-manager')
        /* translators: 1: membership levels, 2: group names. */
        . '" data-groups-within="' . esc_attr__('%1$s in %2$s', 'nonprofit-manager')
        . '" data-list-between="' . esc_attr($npmp_list_words['between'])
        . '" data-list-last="' . esc_attr($npmp_list_words['between_last_two'])
        . '" data-list-two="' . esc_attr($npmp_list_words['between_only_two']) . '">' . esc_html($audience_label) . '</span></p>';

    $preview_link = npmp_newsletter_preview_url($post->ID);
    if ($preview_link) {
        echo '<p><a class="button" target="_blank" rel="noopener" href="' . esc_url($preview_link) . '">' . esc_html__('Preview in new tab', 'nonprofit-manager') . '</a></p>';
    }

    echo '<h4>' . esc_html__('Pre-send checklist', 'nonprofit-manager') . '</h4>';
    echo '<ul class="npmp-newsletter-checklist">';
    echo '<li>' . esc_html__('Review the preview link above for formatting issues.', 'nonprofit-manager') . '</li>';
    echo '<li>' . esc_html__('Confirm the audience matches your intent.', 'nonprofit-manager') . '</li>';
    echo '<li>' . esc_html(sprintf(/* translators: %s: lowercase plural word for members, such as members. */ __('Send a test email to yourself before mailing %s.', 'nonprofit-manager'), npmp_label('members_lc'))) . '</li>';
    echo '</ul>';

    echo '<p><button type="button" class="button" id="npmp-send-test" data-postid="' . esc_attr($post->ID) . '" data-nonce="' . esc_attr($test_nonce) . '" data-default="' . esc_attr__('Send Test Email', 'nonprofit-manager') . '" data-working="' . esc_attr__('Sending…', 'nonprofit-manager') . '">' . esc_html__('Send Test Email', 'nonprofit-manager') . '</button></p>';
    if (!current_user_can(npmp_newsletter_send_capability())) {
        echo '<p class="description">' . esc_html(sprintf(/* translators: %s: lowercase plural word for members, such as members. */ __('An editor, an administrator, or a Membership Manager sends newsletters to %s. Send yourself a test, then ask one of them to send it.', 'nonprofit-manager'), npmp_label('members_lc'))) . '</p>';
        return;
    }
    /* translators: %s: plural word for members, such as Members. */
    $send_label = sprintf(__('Send to Selected %s', 'nonprofit-manager'), npmp_label('members'));
    echo '<p><button type="button" class="button button-primary" id="npmp-send-newsletter" data-postid="' . esc_attr($post->ID) . '" data-nonce="' . esc_attr($send_nonce) . '" data-confirm="' . esc_attr(sprintf(/* translators: %s: lowercase plural word for members, such as members. */ __('Queue this newsletter for delivery to the selected %s?', 'nonprofit-manager'), npmp_label('members_lc'))) . '" data-default="' . esc_attr($send_label) . '" data-working="' . esc_attr__('Queuing…', 'nonprofit-manager') . '">' . esc_html($send_label) . '</button></p>';

    // "Send later": pick a time and the scheduled emails sweep sends it then.
    if (function_exists('npmp_scheduled_emails_render_send_later')) {
        npmp_scheduled_emails_render_send_later($post);
    }
}

/**
 * Enqueue Admin JS - Handled by npmp-scripts.php
 */

/**
 * AJAX: Send Test Email
 *
 * We answer this request and the send below in plain text, because we show
 * the answer with alert() in newsletter-editor.js, where you'd read an
 * escaped answer as "you can&#039;t send it again". Never put the answer into
 * the page as HTML.
 */
add_action('wp_ajax_npmp_send_test_newsletter', function () {
    $post_id = isset($_POST['post_id']) ? (int) sanitize_text_field(wp_unslash($_POST['post_id'])) : 0;
    $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';

    if (
        empty($post_id) ||
        !current_user_can('edit_post', $post_id) ||
        !wp_verify_nonce($nonce, 'npmp_send_test_' . $post_id)
    ) {
        wp_send_json_error(__('Permission denied', 'nonprofit-manager'));
    }

    $levels    = array_key_exists('levels', $_POST) ? array_map('sanitize_text_field', (array) wp_unslash($_POST['levels'])) : null;
    $preheader = array_key_exists('preheader', $_POST) ? sanitize_textarea_field(wp_unslash($_POST['preheader'])) : null;

    npmp_newsletter_store_meta($post_id, $levels, $preheader);

    $user = wp_get_current_user();
    $sent = NPMP_Newsletter_Manager::send_test_email($post_id, $user->user_email);

    if ($sent) {
        $message = sprintf(
            /* translators: %s: Email address the test email was sent to. */
            __('Sent a test email to %s.', 'nonprofit-manager'),
            $user->user_email
        );
        // Images left as SVG, WebP or AVIF, so the author hears before the real send.
        $image_notice = npmp_email_unconverted_images_notice();
        if ('' !== $image_notice) {
            $message .= ' ' . $image_notice;
        }
        wp_send_json_success($message);
    } else {
        wp_send_json_error(__('Failed to send test email.', 'nonprofit-manager'));
    }
});

/**
 * Capability needed to send a newsletter to the list. Editing a newsletter only
 * takes edit_npmp_newsletters (an Author or Contributor's edit_posts), so
 * without this a Contributor could email every member from the organization's
 * address. Editors, administrators and Membership Managers can send:
 * edit_others_npmp_newsletters follows edit_others_posts or the staff
 * capability (see npmp_filter_staff_caps()).
 *
 * @return string
 */
function npmp_newsletter_send_capability() {
    return (string) apply_filters('npmp_newsletter_send_capability', 'edit_others_npmp_newsletters');
}

/**
     * AJAX: Queue Newsletter for Delivery
     */
add_action('wp_ajax_npmp_send_newsletter_now', function () {
    $post_id = isset($_POST['post_id']) ? (int) sanitize_text_field(wp_unslash($_POST['post_id'])) : 0;
    $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';

    if (
        empty($post_id) ||
        !current_user_can('edit_post', $post_id) ||
        !current_user_can(npmp_newsletter_send_capability()) ||
        !wp_verify_nonce($nonce, 'npmp_send_newsletter_' . $post_id)
    ) {
        wp_send_json_error(__('Permission denied', 'nonprofit-manager'));
    }
    if (function_exists('npmp_newsletter_is_imported') && npmp_newsletter_is_imported($post_id)) {
        wp_send_json_error(__('You imported this newsletter after it went out from your old plugin, so you can\'t send it again. Duplicate it to send a new copy.', 'nonprofit-manager'));
    }

    $levels    = array_key_exists('levels', $_POST) ? array_map('sanitize_text_field', (array) wp_unslash($_POST['levels'])) : null;
    $preheader = array_key_exists('preheader', $_POST) ? sanitize_textarea_field(wp_unslash($_POST['preheader'])) : null;

    npmp_newsletter_store_meta($post_id, $levels, $preheader);

    $queued = NPMP_Newsletter_Manager::queue_newsletter($post_id);

    // Sent by hand, so a pending "Send later" for it must not send it again.
    if (function_exists('npmp_scheduled_emails_cancel_target')) {
        npmp_scheduled_emails_cancel_target('list', $post_id, __('You sent it by hand first.', 'nonprofit-manager'));
    }

    $already = NPMP_Newsletter_Manager::last_queue_already_sent();
    if ($queued > 0) {
        $message = sprintf(
            /* translators: 1: Number of queued recipients. 2: Audience description. */
            __('Queued for delivery to %1$d recipients (%2$s).', 'nonprofit-manager'),
            (int) $queued,
            npmp_newsletter_get_audience_label($post_id)
        );
        if ($already > 0) {
            $message .= ' ' . sprintf(
                /* translators: %d: number of recipients who already got this newsletter. */
                _n('We skipped %d recipient who already got this newsletter.', 'We skipped %d recipients who already got this newsletter.', $already, 'nonprofit-manager'),
                (int) $already
            );
        }
        wp_send_json_success($message);
    }
    if ($already > 0) {
        wp_send_json_error(__('Everyone in this audience already got this newsletter, so we sent nothing new.', 'nonprofit-manager'));
    }

    wp_send_json_error(sprintf(/* translators: %s: lowercase plural word for members, such as members. */ __('No subscribed %s matched your selected audience.', 'nonprofit-manager'), npmp_label('members_lc')));
});

/**
 * Human-readable audience label.
 *
 * @param int $post_id Newsletter ID.
 * @return string
 */
function npmp_newsletter_get_audience_label($post_id) {
    // An imported newsletter keeps the lists it went to in the old plugin.
    if (function_exists('npmp_newsletter_is_imported') && npmp_newsletter_is_imported($post_id)) {
        $stored = (string) get_post_meta($post_id, '_npmp_newsletter_audience_label', true);
        if ('' !== $stored) {
            return $stored;
        }
    }
    // Through the label filter, so a group newsletter reads "Members of
    // Art Club" with Pro on. It read "All subscribed members" here.
    return NPMP_Newsletter_Manager::audience_label($post_id);
}

/**
 * Whether a newsletter is aimed at groups (Pro's `_npmp_newsletter_groups`).
 * Groups narrow the audience, so the editor leaves "All Members" unticked.
 *
 * @param int $post_id Newsletter ID.
 * @return bool
 */
function npmp_newsletter_has_groups($post_id) {
    $groups = get_post_meta($post_id, '_npmp_newsletter_groups', true);
    return !empty($groups);
}

/**
 * Normalise level selections from the editor UI.
 *
 * @param array $levels Raw levels.
 * @return array
 */
function npmp_newsletter_normalize_levels($levels) {
    $levels = array_map('sanitize_text_field', (array) $levels);
    // The "All Members" checkbox posts value="__all__" (see the meta box markup
    // above and newsletter-editor.js's gatherAudience()). '__npmp_all__' is only
    // JS's fallback for the edge case where every checkbox is unchecked. Both
    // must collapse to [] here, otherwise a saved "__all__" stays in the stored
    // levels array, which makes $all_checked = empty($selected_levels) evaluate
    // false on reload and the "All Members" checkbox loses its checked state.
    if (in_array('__npmp_all__', $levels, true) || in_array('__all__', $levels, true)) {
        return [];
    }
    $levels = array_filter(
        $levels,
        static function ($level) {
            return '' !== $level;
        }
    );

    return array_values(array_unique($levels));
}

/**
 * Persist newsletter targeting meta data.
 *
 * @param int        $post_id   Newsletter ID.
 * @param array|null $levels    Membership levels (null to skip).
 * @param string|null $preheader Preheader text (null to skip).
 * @return void
 */
function npmp_newsletter_store_meta($post_id, $levels = null, $preheader = null) {
    if (null !== $levels) {
        $normalized = npmp_newsletter_normalize_levels($levels);
        update_post_meta($post_id, '_npmp_newsletter_levels', $normalized);

        /**
         * Fires after a newsletter's audience saves: on post save, and on the
         * Send, Send test, and Send later requests (each checks its own nonce
         * and capability first). Pro saves its Groups picker
         * (`_npmp_newsletter_groups`) from the request here. The request
         * carries whatever the `npmp_newsletter_audience_fields` inputs
         * posted.
         *
         * @param int   $post_id The newsletter ID.
         * @param array $levels  The saved levels (`__all__`, `__none__`, or names).
         * @param array $request The whole unslashed POST. Sanitize what you read.
         */
        do_action('npmp_newsletter_audience_saved', (int) $post_id, $normalized, wp_unslash($_POST)); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Every caller verifies its nonce first. Listeners sanitize what they read.

        // After the listeners, so the label names the groups Pro just saved.
        update_post_meta($post_id, '_npmp_newsletter_audience_label', NPMP_Newsletter_Manager::audience_label($post_id));
    }

    if (null !== $preheader) {
        $preheader = sanitize_textarea_field($preheader);
        if ('' === $preheader) {
            delete_post_meta($post_id, '_npmp_newsletter_preheader');
        } else {
            update_post_meta($post_id, '_npmp_newsletter_preheader', $preheader);
        }
    }
}

/**
 * Save newsletter meta on post save.
 *
 * @param int $post_id Post ID.
 * @return void
 */
function npmp_save_newsletter_meta($post_id) {
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
        return;
    }

    if (!current_user_can('edit_post', $post_id)) {
        return;
    }

    if (!isset($_POST['npmp_newsletter_meta_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['npmp_newsletter_meta_nonce'])), 'npmp_save_newsletter_meta_' . $post_id)) {
        return;
    }

    $levels    = isset($_POST['npmp_newsletter_levels']) ? array_map('sanitize_text_field', (array) wp_unslash($_POST['npmp_newsletter_levels'])) : [];
    $preheader = isset($_POST['npmp_newsletter_preheader']) ? sanitize_textarea_field(wp_unslash($_POST['npmp_newsletter_preheader'])) : '';

    npmp_newsletter_store_meta($post_id, $levels, $preheader);
}
add_action('save_post_npmp_newsletter', 'npmp_save_newsletter_meta');

/**
 * The words that join a list of names, the same ones wp_sprintf( '%l' ) uses
 * (Pro saves a group newsletter's label with it). The editor's script joins
 * group names with these, so the live label and the saved one read the same,
 * "Art and History" or "Art, History, and Walking", in the site's language.
 *
 * @return array{between:string,between_last_two:string,between_only_two:string}
 */
function npmp_newsletter_list_words() {
    $words = apply_filters(
        'wp_sprintf_l', // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core's own filter, so a site's change shows in both labels.
        array(
            /* translators: 1: first list item, 2: second list item. */
            'between'          => sprintf(__('%1$s, %2$s'), '', ''), // phpcs:ignore WordPress.WP.I18n.MissingArgDomain -- Core's own string, as wp_sprintf_l() reads it.
            /* translators: 1: next-to-last list item, 2: last list item. */
            'between_last_two' => sprintf(__('%1$s, and %2$s'), '', ''), // phpcs:ignore WordPress.WP.I18n.MissingArgDomain
            /* translators: 1: first list item, 2: second list item. */
            'between_only_two' => sprintf(__('%1$s and %2$s'), '', ''), // phpcs:ignore WordPress.WP.I18n.MissingArgDomain
        )
    );
    return array(
        'between'          => (string) ($words['between'] ?? ', '),
        'between_last_two' => (string) ($words['between_last_two'] ?? ', and '),
        'between_only_two' => (string) ($words['between_only_two'] ?? ' and '),
    );
}

/**
 * Add duplicate action to newsletter rows.
 *
 * @param array   $actions Existing actions.
 * @param WP_Post $post    Current post.
 * @return array
 */
function npmp_newsletter_row_actions($actions, $post) {
    if ('npmp_newsletter' !== $post->post_type) {
        return $actions;
    }

    $duplicate_url = wp_nonce_url(
        add_query_arg(
            [
                'action'        => 'npmp_duplicate_newsletter',
                'newsletter_id' => $post->ID,
            ],
            admin_url('admin.php')
        ),
        'npmp_duplicate_newsletter_' . $post->ID
    );

    $actions['npmp_duplicate'] = '<a href="' . esc_url($duplicate_url) . '">' . esc_html__('Duplicate to Draft', 'nonprofit-manager') . '</a>';
    return $actions;
}
add_filter('post_row_actions', 'npmp_newsletter_row_actions', 10, 2);

/**
 * Meta a duplicated newsletter keeps. Groups come along with the levels, or
 * a copy of a group newsletter would go to everyone. We copy the template
 * choice too. Before, you'd open the copy on "Use Default Template" and send
 * it in a different wrapper from the newsletter you copied.
 *
 * @return string[]
 */
function npmp_newsletter_duplicate_meta_keys() {
    return ['_npmp_newsletter_preheader', '_npmp_newsletter_levels', '_npmp_newsletter_groups', '_npmp_newsletter_template'];
}

/**
 * Handle duplication requests.
 *
 * @return void
 */
function npmp_handle_duplicate_newsletter() {
    $newsletter_id = isset($_GET['newsletter_id']) ? absint($_GET['newsletter_id']) : 0;
    if (!$newsletter_id) {
        wp_safe_redirect(admin_url('edit.php?post_type=npmp_newsletter'));
        exit;
    }

    if (!current_user_can('edit_post', $newsletter_id)) {
        wp_die(esc_html__('You are not allowed to duplicate this newsletter.', 'nonprofit-manager'));
    }

    check_admin_referer('npmp_duplicate_newsletter_' . $newsletter_id);

    $source = get_post($newsletter_id);
    if (!$source || 'npmp_newsletter' !== $source->post_type) {
        wp_safe_redirect(admin_url('edit.php?post_type=npmp_newsletter'));
        exit;
    }

    $new_post = [
        'post_type'    => 'npmp_newsletter',
        'post_status'  => 'draft',
        /* translators: %s: Source newsletter title. */
        'post_title'   => sprintf(__('%s (Copy)', 'nonprofit-manager'), $source->post_title),
        'post_content' => $source->post_content,
    ];

    $new_id = wp_insert_post($new_post);

    if (is_wp_error($new_id)) {
        wp_die(esc_html($new_id->get_error_message()));
    }

    $meta_to_copy = npmp_newsletter_duplicate_meta_keys();
    foreach ($meta_to_copy as $meta_key) {
        $value = get_post_meta($newsletter_id, $meta_key, true);
        if (!empty($value)) {
            update_post_meta($new_id, $meta_key, $value);
        }
    }

    $terms = wp_get_object_terms($newsletter_id, 'npmp_newsletter_topic', ['fields' => 'ids']);
    if (!is_wp_error($terms) && $terms) {
        wp_set_object_terms($new_id, $terms, 'npmp_newsletter_topic');
    }

    $edit_link = get_edit_post_link($new_id, 'redirect');
    if ($edit_link) {
        wp_safe_redirect(esc_url_raw($edit_link));
    } else {
        wp_safe_redirect(admin_url('edit.php?post_type=npmp_newsletter'));
    }
    exit;
}
add_action('admin_action_npmp_duplicate_newsletter', 'npmp_handle_duplicate_newsletter');

/**
 * Keep newsletters and newsletter templates out of the public REST API.
 *
 * Both types are private (public => false) but need show_in_rest for the
 * block editor, which also let logged-out visitors list every published
 * newsletter at /wp-json/wp/v2/npmp_newsletter, members-only issues included.
 * Only users who can edit newsletters get these routes. WordPress matches
 * routes in any letter case, so this pattern does too.
 */
add_filter('rest_pre_dispatch', function ($result, $server, $request) {
    if (null !== $result) {
        return $result;
    }
    $route = (string) $request->get_route();
    if (preg_match('#^/wp/v2/(npmp_newsletter|npmp_nl_template|npmp_newsletter_topic|npmp_email_body)(/|$)#i', $route) && !current_user_can('edit_npmp_newsletters')) {
        return new WP_Error('rest_forbidden', __('Sorry, you are not allowed to do that.', 'nonprofit-manager'), array('status' => rest_authorization_required_code()));
    }
    return $result;
}, 10, 3);
