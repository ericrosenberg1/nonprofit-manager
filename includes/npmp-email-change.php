<?php
/**
 * File path: includes/npmp-email-change.php
 *
 * Changing a contact's email address.
 *
 * 1. A subscriber asks for a new address on the [npmp_manage_preferences]
 *    page. We email the new address a link, and only the button behind the
 *    link changes anything, so a typo or a mail scanner moves nobody. We
 *    then tell the old address.
 * 2. After any change of address, here or on the contact's edit screen
 *    (NPMP_Member_Manager::update_member()), npmp_contact_email_moved() takes
 *    along what we store by address: gifts and queued emails. It also keeps
 *    the old address with the contact, so the unsubscribe links in emails we
 *    already sent still work.
 *
 * Contact meta: _npmp_email_change (the open request) and
 * _npmp_former_email (one row per old address, lowercase).
 *
 * @package NonprofitManager
 */

defined( 'ABSPATH' ) || exit;

/* ====================================================================
 * After an address changed
 * ==================================================================== */

/**
 * Take a contact's gifts and queued emails to their new address, and keep
 * the old address so old email links still find them.
 *
 * @param int    $contact_id Contact post ID.
 * @param string $old        Address before.
 * @param string $new        Address now.
 * @return void
 */
function npmp_contact_email_moved( $contact_id, $old, $new ) {
	global $wpdb;
	$contact_id = (int) $contact_id;
	$old        = sanitize_email( (string) $old );
	$new        = sanitize_email( (string) $new );
	if ( ! $contact_id || ! is_email( $old ) || ! is_email( $new ) || strtolower( $old ) === strtolower( $new ) ) {
		return;
	}

	delete_post_meta( $contact_id, '_npmp_former_email', strtolower( $new ) );
	delete_post_meta( $contact_id, '_npmp_former_email', strtolower( $old ) );
	add_post_meta( $contact_id, '_npmp_former_email', strtolower( $old ) );

	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
	$gifts = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT p.ID, p.post_title FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID
			 WHERE p.post_type = 'npmp_donation' AND m.meta_key = '_npmp_donation_email' AND LOWER( m.meta_value ) = %s",
			strtolower( $old )
		)
	);
	foreach ( (array) $gifts as $gift ) {
		update_post_meta( (int) $gift->ID, '_npmp_donation_email', $new );
		// The title is "Name (address)". We write it straight to the row, so
		// the gift keeps its last-changed date and no save hook runs.
		$title = str_ireplace( $old, $new, (string) $gift->post_title );
		if ( $title !== (string) $gift->post_title ) {
			$wpdb->update( $wpdb->posts, array( 'post_title' => $title ), array( 'ID' => (int) $gift->ID ), array( '%s' ), array( '%d' ) );
			clean_post_cache( (int) $gift->ID );
		}
	}

	// Emails still waiting to go. We look each address up right before we send,
	// so a row with the old address would leave the queue unsent.
	foreach ( array( 'npmp_newsletter_queue', 'npmp_digest_queue' ) as $name ) {
		$table = $wpdb->prefix . $name;
		if ( $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
			$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET email = %s WHERE status = 'pending' AND LOWER( email ) = %s", $new, strtolower( $old ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our own table names.
		}
	}
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

	/**
	 * Fires after a contact's email address changed and their gifts and
	 * queued emails moved along. Pro moves its own rows here.
	 *
	 * @param int    $contact_id Contact post ID.
	 * @param string $old        Address before.
	 * @param string $new        Address now.
	 */
	do_action( 'npmp_contact_email_changed', $contact_id, $old, $new );
}

/**
 * The contact who had this address before they changed it. Ask only after
 * get_member_by_email() finds nobody, since a contact who has the address now
 * wins.
 *
 * @param string $email Address from a signed link.
 * @return object|null Contact, or null.
 */
function npmp_contact_by_former_email( $email ) {
	$email = strtolower( sanitize_email( (string) $email ) );
	if ( ! $email || ! class_exists( 'NPMP_Member_Manager' ) ) {
		return null;
	}
	$ids = get_posts(
		array(
			'post_type'      => 'npmp_contact',
			'post_status'    => 'publish',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'orderby'        => 'modified',
			'no_found_rows'  => true,
			'meta_key'       => '_npmp_former_email', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Lookup by address.
			'meta_value'     => $email, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Lookup by address.
		)
	);
	return $ids ? NPMP_Member_Manager::get_instance()->get_member_by_id( (int) $ids[0] ) : null;
}

/**
 * The old addresses kept with these contacts, less any address another
 * contact has now. The personal data tools clear rows by these too.
 *
 * @param int[] $contact_ids Contact post IDs.
 * @return string[]
 */
function npmp_contact_former_emails( $contact_ids ) {
	$out = array();
	foreach ( (array) $contact_ids as $id ) {
		foreach ( (array) get_post_meta( (int) $id, '_npmp_former_email' ) as $email ) {
			$out[] = (string) $email;
		}
	}
	return array_values(
		array_filter(
			array_unique( $out ),
			static function ( $email ) {
				return '' !== $email && ( ! class_exists( 'NPMP_Member_Manager' ) || ! NPMP_Member_Manager::get_instance()->get_member_by_email( $email ) );
			}
		)
	);
}

/* ====================================================================
 * The form on the preferences page
 * ==================================================================== */

/**
 * The "Change your email address" form. The page around it already checked
 * the signed link.
 *
 * @param int $contact_id Contact post ID.
 * @return string HTML.
 */
function npmp_email_change_form( $contact_id ) {
	$html  = '<form method="post" class="npmp-manage-preferences npmp-change-email" style="max-width:500px;">';
	$html .= '<h3>' . esc_html__( 'Change your email address', 'nonprofit-manager' ) . '</h3>';
	$html .= '<p>' . esc_html__( 'We\'ll email the new address a link to confirm the change. Until you confirm, we keep using the old one.', 'nonprofit-manager' ) . '</p>';
	$html .= '<p><label for="npmp-new-email">' . esc_html__( 'New email address', 'nonprofit-manager' ) . '</label>';
	$html .= '<input type="email" id="npmp-new-email" name="npmp_new_email" required autocomplete="email"></p>';
	$html .= wp_nonce_field( 'npmp_change_email_' . (int) $contact_id, '_npmp_change_nonce', true, false );
	$html .= '<p><button type="submit" name="npmp_change_email" value="1" class="button">' . esc_html__( 'Send the link', 'nonprofit-manager' ) . '</button></p>';
	return $html . '</form>';
}

/**
 * Answer the form.
 *
 * @param int    $contact_id Contact the signed link names.
 * @param string $email      Their address now, from the signed link.
 * @return string Notice HTML, or '' when nobody sent the form.
 */
function npmp_email_change_handle_form( $contact_id, $email ) {
	if ( empty( $_POST['npmp_change_email'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_npmp_change_nonce'] ?? '' ) ), 'npmp_change_email_' . (int) $contact_id ) ) {
		return '';
	}
	$new    = sanitize_email( wp_unslash( $_POST['npmp_new_email'] ?? '' ) );
	$result = npmp_email_change_request( $contact_id, $email, $new );
	$ok     = 'sent' === $result;
	$text   = array(
		/* translators: %s: the new email address. */
		'sent'    => sprintf( __( 'Check your inbox at %s. Open the link in our email and press the button to finish the change.', 'nonprofit-manager' ), $new ),
		'invalid' => __( 'Enter a valid email address.', 'nonprofit-manager' ),
		'same'    => __( 'You already get our emails at that address.', 'nonprofit-manager' ),
		'busy'    => __( 'You asked for several changes in the last hour. Please try again later.', 'nonprofit-manager' ),
	);
	$colors = $ok ? array( '#d4edda', '#c3e6cb', '#155724' ) : array( '#f8d7da', '#f5c6cb', '#721c24' );
	return '<div role="status" style="background:' . $colors[0] . ';border:1px solid ' . $colors[1] . ';padding:12px;border-radius:8px;margin-bottom:16px;"><p style="color:' . $colors[2] . ';margin:0;">' . esc_html( $text[ $result ] ) . '</p></div>';
}

/**
 * Save the request on the contact and email the new address.
 *
 * @param int    $contact_id Contact post ID.
 * @param string $email      Their address now.
 * @param string $new        Address they typed.
 * @return string sent, invalid, same, or busy. The answer never says whether
 *                the new address is on the list.
 */
function npmp_email_change_request( $contact_id, $email, $new ) {
	$contact_id = (int) $contact_id;
	if ( ! $new || ! is_email( $new ) ) {
		return 'invalid';
	}
	if ( strtolower( $new ) === strtolower( (string) $email ) ) {
		return 'same';
	}
	if ( ! npmp_rate_limit_allows( 'email_change', 5, HOUR_IN_SECONDS, 'contact:' . $contact_id ) ) {
		return 'busy';
	}
	// We send any one address at most 3 of these and the signup form's emails
	// an hour, and give the same answer past the cap.
	if ( ! npmp_signup_address_mail_allows( $new ) ) {
		return 'sent';
	}

	$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	if ( NPMP_Member_Manager::get_instance()->get_member_by_email( $new ) ) {
		npmp_send_mail(
			$new,
			/* translators: %s: site name. */
			sprintf( __( 'You\'re already on the %s list', 'nonprofit-manager' ), $site ),
			sprintf(
				/* translators: %s: site name. */
				__( "We got a request to send someone's %s emails to this address, but this address is already on our list, so we changed nothing.

If that was you, use the unsubscribe link in an email to your old address to stop getting two copies.

If you didn't ask for this, ignore this email.", 'nonprofit-manager' ),
				$site
			)
		);
		return 'sent';
	}

	$key = wp_generate_password( 32, false );
	update_post_meta(
		$contact_id,
		'_npmp_email_change',
		array(
			'key'  => $key,
			'old'  => (string) $email,
			'new'  => $new,
			'time' => time(),
		)
	);
	$url = add_query_arg(
		array(
			'action'  => 'npmp_confirm_email_change',
			'contact' => $contact_id,
			'token'   => $key,
		),
		admin_url( 'admin-post.php' )
	);
	// A typo can land with a stranger, so this email never names the old address.
	npmp_send_mail(
		$new,
		/* translators: %s: site name. */
		sprintf( __( 'Confirm your new email address for %s', 'nonprofit-manager' ), $site ),
		sprintf(
			/* translators: 1: site name, 2: confirmation URL. */
			__( "We got a request to send emails from %1\$s to this address in place of an older one.

To confirm, open this link and press the button:
%2\$s

If you didn't ask for this, ignore this email and nothing will change.", 'nonprofit-manager' ),
			$site,
			$url
		)
	);
	return 'sent';
}

/* ====================================================================
 * The link in the email
 * ==================================================================== */

add_action( 'admin_post_nopriv_npmp_confirm_email_change', 'npmp_handle_confirm_email_change' );
add_action( 'admin_post_npmp_confirm_email_change', 'npmp_handle_confirm_email_change' );

/**
 * Confirm a new address from the emailed link. A GET shows a button and only
 * the POST changes the address, so a mail scanner that opens the link changes
 * nothing.
 *
 * @return void
 */
function npmp_handle_confirm_email_change() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Key-authenticated email link.
	$contact_id = isset( $_REQUEST['contact'] ) ? absint( $_REQUEST['contact'] ) : 0;
	$token      = isset( $_REQUEST['token'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['token'] ) ) : '';
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	$method  = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
	$title   = __( 'Confirm your new email address', 'nonprofit-manager' );
	$manager = class_exists( 'NPMP_Member_Manager' ) ? NPMP_Member_Manager::get_instance() : null;
	$contact = $manager && $contact_id && 'publish' === get_post_status( $contact_id ) ? $manager->get_member_by_id( $contact_id ) : null;
	$pending = $contact ? get_post_meta( $contact_id, '_npmp_email_change', true ) : null;
	$valid   = is_array( $pending ) && '' !== $token
		&& hash_equals( (string) ( $pending['key'] ?? '' ), $token )
		&& npmp_signup_confirm_is_fresh( (int) ( $pending['time'] ?? 0 ) )
		// The address changed some other way since they asked.
		&& strtolower( (string) $contact->email ) === strtolower( (string) ( $pending['old'] ?? '' ) );

	if ( ! $valid ) {
		wp_die( esc_html__( 'This link has expired or was already used. To change your address, open "Manage your email preferences" in one of our emails.', 'nonprofit-manager' ), esc_html( $title ), array( 'response' => 400 ) );
	}

	$new = (string) $pending['new'];
	if ( 'POST' !== $method ) {
		npmp_render_email_link_confirm_page(
			$title,
			__( 'Press the button to get our emails at this address.', 'nonprofit-manager' ),
			__( 'Confirm', 'nonprofit-manager' ),
			'npmp_confirm_email_change',
			$new,
			$token,
			array( 'contact' => $contact_id )
		);
	}

	$old    = (string) $contact->email;
	$result = $manager->update_member( $contact_id, array( 'email' => $new ) );
	delete_post_meta( $contact_id, '_npmp_email_change' );
	if ( is_wp_error( $result ) ) {
		// Someone signed up with the new address after they asked.
		wp_die( esc_html__( 'That address is already on our list, so we changed nothing.', 'nonprofit-manager' ), esc_html( $title ), array( 'response' => 409 ) );
	}

	$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	npmp_send_mail(
		$old,
		/* translators: %s: site name. */
		sprintf( __( 'Your email address for %s changed', 'nonprofit-manager' ), $site ),
		sprintf(
			/* translators: 1: site name, 2: site address. */
			__( "You asked us to send emails from %1\$s to a new address, and we made the change. We won't send them here anymore.

If you didn't ask for this, tell us through our website:
%2\$s", 'nonprofit-manager' ),
			$site,
			home_url( '/' )
		)
	);

	/* translators: %s: the new email address. */
	wp_die( esc_html( sprintf( __( 'Done. We\'ll use %s from now on.', 'nonprofit-manager' ), $new ) ), esc_html( $title ), array( 'response' => 200 ) );
}
