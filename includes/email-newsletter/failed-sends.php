<?php
/**
 * Failed Sends: every newsletter email we couldn't send, or that bounced,
 * with the mail server's reason, and a resend to the addresses you pick.
 *
 * @package NonprofitManager
 */

defined( 'ABSPATH' ) || exit;

/**
 * One page of failed rows, and of rows waiting for another try.
 *
 * @param int $newsletter_id Only this newsletter, 0 for all.
 * @param int $paged         Page number, from 1.
 * @param int $per_page      Rows per page.
 * @return array{rows:object[],failed:int,waiting:int}
 */
function npmp_failed_sends_query( $newsletter_id = 0, $paged = 1, $per_page = 50 ) {
	global $wpdb;
	$table   = $wpdb->prefix . 'npmp_newsletter_queue';
	$retries = npmp_newsletter_queue_has_retries();
	$reason  = npmp_newsletter_queue_has_errors() ? 'q.last_error' : "''";
	$tries   = $retries ? 'q.attempts' : '1';
	$next    = $retries ? 'q.retry_at' : 'NULL';
	// A bounced email waiting for the backup server has a reason and no tries yet.
	$bounced = npmp_newsletter_queue_has_errors() ? " OR q.last_error <> ''" : '';
	$waiting = $retries ? "( q.status = 'pending' AND ( q.attempts > 0{$bounced} ) )" : '0 = 1';
	$only    = $newsletter_id ? $wpdb->prepare( ' AND q.newsletter_id = %d', (int) $newsletter_id ) : '';

	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- Fixed names and expressions, every value prepared. An admin screen read fresh.
	$counts = $wpdb->get_row( "SELECT SUM( q.status = 'failed' ) AS failed, SUM( {$waiting} ) AS waiting FROM {$table} q WHERE q.status IN ('failed','pending'){$only}" );
	$rows   = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT q.id, q.newsletter_id, q.user_id, q.email, q.status, q.sent_at, {$reason} AS reason, {$tries} AS tries, {$next} AS next_try FROM {$table} q WHERE ( q.status = 'failed' OR {$waiting} ){$only} ORDER BY q.newsletter_id DESC, q.status DESC, q.id ASC LIMIT %d OFFSET %d",
			max( 1, (int) $per_page ),
			max( 0, ( (int) $paged - 1 ) * (int) $per_page )
		)
	);
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared

	return array(
		'rows'    => (array) $rows,
		'failed'  => $counts ? (int) $counts->failed : 0,
		'waiting' => $counts ? (int) $counts->waiting : 0,
	);
}

/**
 * The Failed Sends screen.
 *
 * @return void
 */
function npmp_render_failed_sends() {
	npmp_verify_admin_access( 'edit_npmp_newsletters' );

	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only view state.
	$newsletter_id = isset( $_GET['newsletter'] ) ? absint( $_GET['newsletter'] ) : 0;
	$paged         = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
	$resent        = isset( $_GET['resent'] ) ? absint( $_GET['resent'] ) : null;
	$left          = isset( $_GET['left'] ) ? absint( $_GET['left'] ) : 0;
	// phpcs:enable WordPress.Security.NonceVerification.Recommended

	$per_page = 50;
	$found    = npmp_failed_sends_query( $newsletter_id, $paged, $per_page );
	$can_send = current_user_can( npmp_newsletter_send_capability() );
	$total    = $found['failed'] + $found['waiting'];

	npmp_admin_page_header(
		__( 'Failed Sends', 'nonprofit-manager' ),
		__( 'Newsletter emails your mail server refused, with the reason it gave. Fix the cause, then resend to those addresses only.', 'nonprofit-manager' )
	);

	if ( null !== $resent ) {
		echo '<div class="notice notice-' . ( $resent ? 'success' : 'warning' ) . ' is-dismissible"><p>';
		if ( $resent ) {
			/* translators: %s: number of addresses. */
			echo esc_html( sprintf( _n( 'You queued %s address for a resend.', 'You queued %s addresses for a resend.', $resent, 'nonprofit-manager' ), number_format_i18n( $resent ) ) ) . ' ';
		}
		if ( $left ) {
			/* translators: %s: number of addresses. */
			echo esc_html( sprintf( _n( 'We left out %s address: no longer subscribed, or already sent that newsletter.', 'We left out %s addresses: no longer subscribed, or already sent that newsletter.', $left, 'nonprofit-manager' ), number_format_i18n( $left ) ) );
		} elseif ( ! $resent ) {
			esc_html_e( 'Pick at least one address to resend.', 'nonprofit-manager' );
		}
		echo '</p></div>';
	}

	/**
	 * Fires above the Failed Sends table. Pro lists the contacts it stopped
	 * emailing here.
	 *
	 * @param int $newsletter_id Newsletter the screen shows, 0 for all.
	 */
	do_action( 'npmp_failed_sends_before_table', $newsletter_id );

	if ( $newsletter_id ) {
		echo '<p><strong>' . esc_html( get_the_title( $newsletter_id ) ) . '</strong> &middot; <a href="' . esc_url( admin_url( 'admin.php?page=npmp_failed_sends' ) ) . '">' . esc_html__( 'See every newsletter', 'nonprofit-manager' ) . '</a></p>';
	}

	if ( ! $total ) {
		echo '<p>' . esc_html__( 'No failed sends.', 'nonprofit-manager' ) . '</p>';
		npmp_admin_page_footer();
		return;
	}

	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	echo '<input type="hidden" name="action" value="npmp_resend_failed"><input type="hidden" name="newsletter" value="' . esc_attr( (string) $newsletter_id ) . '">';
	wp_nonce_field( 'npmp_resend_failed' );

	echo '<div style="overflow-x:auto"><table class="widefat striped npmp-failed-sends"><thead><tr>';
	if ( $can_send ) {
		echo '<td class="check-column"><input type="checkbox" aria-label="' . esc_attr__( 'Select every address on this page', 'nonprofit-manager' ) . '"></td>';
	}
	foreach ( array( __( 'Address', 'nonprofit-manager' ), __( 'Newsletter', 'nonprofit-manager' ), __( 'Reason', 'nonprofit-manager' ), __( 'Tries', 'nonprofit-manager' ), __( 'Status', 'nonprofit-manager' ) ) as $heading ) {
		echo '<th scope="col">' . esc_html( $heading ) . '</th>';
	}
	echo '</tr></thead><tbody>';

	$format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
	foreach ( $found['rows'] as $row ) {
		$failed = 'failed' === $row->status;
		echo '<tr>';
		if ( $can_send ) {
			echo '<th scope="row" class="check-column">';
			if ( $failed ) {
				/* translators: %s: email address. */
				echo '<input type="checkbox" name="rows[]" value="' . esc_attr( (string) (int) $row->id ) . '" aria-label="' . esc_attr( sprintf( __( 'Select %s', 'nonprofit-manager' ), $row->email ) ) . '">';
			}
			echo '</th>';
		}
		$contact = $row->user_id ? get_post( (int) $row->user_id ) : null;
		$link    = $contact && 'npmp_contact' === $contact->post_type && current_user_can( npmp_staff_cap() )
			? add_query_arg( array( 'page' => 'npmp_members', 'action' => 'edit', 'id' => (int) $row->user_id ), admin_url( 'admin.php' ) )
			: '';
		echo '<td>' . ( $link ? '<a href="' . esc_url( $link ) . '">' . esc_html( $row->email ) . '</a>' : esc_html( $row->email ) ) . '</td>';
		echo '<td>' . esc_html( get_the_title( (int) $row->newsletter_id ) ) . '</td>';
		echo '<td>' . esc_html( '' !== (string) $row->reason ? $row->reason : __( 'We have no reason on file. You\'ll see one for sends from this version on.', 'nonprofit-manager' ) ) . '</td>';
		echo '<td>' . esc_html( (string) max( 1, (int) $row->tries ) ) . '</td>';
		echo '<td>';
		if ( $failed ) {
			/* translators: %s: date and time. */
			echo esc_html( $row->sent_at ? sprintf( __( 'Failed %s', 'nonprofit-manager' ), mysql2date( $format, $row->sent_at ) ) : __( 'Failed', 'nonprofit-manager' ) );
		} else {
			/* translators: %s: date and time. */
			$next = sprintf( __( 'Next try %s', 'nonprofit-manager' ), get_date_from_gmt( (string) $row->next_try, $format ) );
			echo esc_html( 0 === (int) $row->tries ? __( 'Bounced.', 'nonprofit-manager' ) . ' ' . $next : $next );
		}
		echo '</td></tr>';
	}
	echo '</tbody></table></div>';

	if ( $can_send && $found['failed'] ) {
		echo '<p class="submit"><button type="submit" class="button button-primary" name="scope" value="selected">' . esc_html__( 'Resend to selected', 'nonprofit-manager' ) . '</button> ';
		// One newsletter at a time, so one click never sends last year's news.
		if ( $newsletter_id ) {
			/* translators: %s: number of failed addresses. */
			echo '<button type="submit" class="button" name="scope" value="all">' . esc_html( sprintf( __( 'Resend to all %s failed', 'nonprofit-manager' ), number_format_i18n( $found['failed'] ) ) ) . '</button>';
		}
		echo '</p>';
		echo '<p class="description">' . esc_html__( 'We use the address on the contact today, so you can fix a typo on the contact first. We skip anyone who unsubscribed.', 'nonprofit-manager' ) . '</p>';
	}
	echo '</form>';

	if ( $total > $per_page ) {
		echo '<div class="tablenav"><div class="tablenav-pages">' . wp_kses_post(
			paginate_links(
				array(
					'base'    => add_query_arg( 'paged', '%#%', remove_query_arg( array( 'resent', 'left' ) ) ),
					'format'  => '',
					'total'   => (int) ceil( $total / $per_page ),
					'current' => $paged,
				)
			)
		) . '</div></div>';
	}
	npmp_admin_page_footer();
}

/**
 * Queue the resend someone asked for on the Failed Sends screen.
 *
 * @return void
 */
function npmp_handle_resend_failed() {
	check_admin_referer( 'npmp_resend_failed' );
	if ( ! current_user_can( 'edit_npmp_newsletters' ) || ! current_user_can( npmp_newsletter_send_capability() ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- See npmp_filter_staff_caps().
		wp_die( esc_html__( 'You can\'t send newsletters.', 'nonprofit-manager' ), '', array( 'response' => 403 ) );
	}
	$newsletter_id = isset( $_POST['newsletter'] ) ? absint( $_POST['newsletter'] ) : 0;
	$all           = $newsletter_id && isset( $_POST['scope'] ) && 'all' === sanitize_key( wp_unslash( $_POST['scope'] ) );
	$ids           = isset( $_POST['rows'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['rows'] ) ) : array();
	$done          = NPMP_Newsletter_Manager::resend_failed( $all ? null : $ids, $newsletter_id );

	$args = array(
		'page'   => 'npmp_failed_sends',
		'resent' => $done['resent'],
		'left'   => $done['left'],
	);
	if ( $newsletter_id ) {
		$args['newsletter'] = $newsletter_id;
	}
	wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
	exit;
}
add_action( 'admin_post_npmp_resend_failed', 'npmp_handle_resend_failed' );
