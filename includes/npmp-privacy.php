<?php
/**
 * WordPress's own personal data tools: Tools, Export Personal Data and
 * Tools, Erase Personal Data.
 *
 * Loaded on every request, whatever modules are on, since a site that
 * switched a module off still holds the data it stored before.
 *
 * Exporters (core filter wp_privacy_personal_data_exporters):
 *   nonprofit-manager-contact  contact record and email subscription, one page.
 *   nonprofit-manager-gifts    gift records, NPMP_PRIVACY_PAGE_SIZE a page.
 *
 * Eraser (core filter wp_privacy_personal_data_erasers), npmp_privacy_erase():
 *   - Deletes every contact with the address, its newsletter and digest
 *     queue rows (pending and sent), its open and click rows, the signup
 *     confirmation key (contact meta), and the old members and contacts
 *     table rows.
 *   - Keeps each gift for the books: strips the name and email from the
 *     gift and the payer details from its payment log row, and keeps the
 *     date, amount, currency, frequency, gateway, and transaction ID.
 *   - Keeps a published contact whose status is unsubscribed with only its
 *     email and status (filter npmp_privacy_keep_unsubscribed, default
 *     true), so a later import or signup never mails the address again.
 *   - Keeps the contact, its gifts, and its old table rows, and says why,
 *     when Pro's plan table holds a row that can still charge (active,
 *     failed, lapsed, or paused), when Pro data is left after Pro's eraser
 *     ran or with no Pro eraser on the list (Pro off or older), or when the
 *     filter npmp_privacy_erase_holds names a reason. A filter can add a
 *     reason but never drop a plan hold. We read Pro's tables
 *     directly, with no Pro code. Pro's eraser asks the same holds through
 *     npmp_privacy_erase_holds_for(). Queue and tracking rows still go, on
 *     the first page only.
 *   - An admin who cancelled a held plan in the Stripe dashboard marks the
 *     row cancelled on General Settings, Personal data requests
 *     (npmp_privacy_mark_plan_cancelled()), only while the row still has
 *     the status, failed attempts, and next payment date the card showed.
 *     We cancel nothing at Stripe.
 *   - Stores no name on an erased gift. The Donations screen prints
 *     "Erased on request" from _npmp_privacy_erased, in the reader's language.
 *   - Never calls a payment gateway and never touches a WordPress user.
 *
 * Every database read and write goes through NPMP_Privacy_Store
 * (includes/class-npmp-privacy-store.php), so the
 * unit test (tests/test-privacy.php) runs the rules on an in-memory store
 * and the rig (tests/rig/privacy.php) runs them on a real WordPress.
 *
 * @package NonprofitManager
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/npmp-mb-compat.php';
require_once __DIR__ . '/class-npmp-privacy-store.php';

if ( ! defined( 'NPMP_PRIVACY_PAGE_SIZE' ) ) {
	// Gifts handled in one exporter or eraser request.
	define( 'NPMP_PRIVACY_PAGE_SIZE', 100 );
}

/**
 * The store the privacy tools use. Tests hand in their own.
 *
 * @param object|null $store Replacement store, or null to read.
 * @return NPMP_Privacy_Store|object
 */
function npmp_privacy_store( $store = null ) {
	static $current = null;
	if ( null !== $store ) {
		$current = $store;
	}
	if ( null === $current ) {
		$current = new NPMP_Privacy_Store();
	}
	return $current;
}

/**
 * Register our exporters with WordPress.
 *
 * @param array $exporters Core's exporter list.
 * @return array
 */
function npmp_privacy_register_exporters( $exporters ) {
	$exporters['nonprofit-manager-contact'] = array(
		'exporter_friendly_name' => __( 'Nonprofit Manager contacts', 'nonprofit-manager' ),
		'callback'               => 'npmp_privacy_export_contact',
	);
	$exporters['nonprofit-manager-gifts']   = array(
		'exporter_friendly_name' => __( 'Nonprofit Manager gifts', 'nonprofit-manager' ),
		'callback'               => 'npmp_privacy_export_gifts',
	);
	return $exporters;
}
add_filter( 'wp_privacy_personal_data_exporters', 'npmp_privacy_register_exporters' );

/**
 * Register our eraser with WordPress.
 *
 * @param array $erasers Core's eraser list.
 * @return array
 */
function npmp_privacy_register_erasers( $erasers ) {
	$erasers['nonprofit-manager'] = array(
		'eraser_friendly_name' => __( 'Nonprofit Manager', 'nonprofit-manager' ),
		'callback'             => 'npmp_privacy_erase',
	);
	return $erasers;
}
add_filter( 'wp_privacy_personal_data_erasers', 'npmp_privacy_register_erasers' );

/**
 * A word from the label map, or the default when the map isn't loaded.
 *
 * @param string $key      npmp_label() key.
 * @param string $fallback Default word.
 * @return string
 */
function npmp_privacy_label( $key, $fallback ) {
	return function_exists( 'npmp_label' ) ? (string) npmp_label( $key ) : $fallback;
}

/**
 * One name and value pair, or nothing when the value is empty.
 *
 * @param array  $data  Pairs so far.
 * @param string $name  Field name.
 * @param mixed  $value Value.
 * @return array
 */
function npmp_privacy_pair( array $data, $name, $value ) {
	if ( is_array( $value ) ) {
		$parts = array();
		foreach ( $value as $k => $v ) {
			$parts[] = is_int( $k ) ? (string) $v : $k . ': ' . ( is_scalar( $v ) ? (string) $v : wp_json_encode( $v ) );
		}
		$value = implode( ', ', $parts );
	}
	$value = trim( (string) $value );
	if ( '' !== $value ) {
		$data[] = array(
			'name'  => $name,
			'value' => $value,
		);
	}
	return $data;
}

/**
 * The words for a contact status.
 *
 * @param string $status Stored status.
 * @return string
 */
function npmp_privacy_status_label( $status ) {
	$labels = array(
		'subscribed'   => __( 'Active', 'nonprofit-manager' ),
		'pending'      => __( 'Pending', 'nonprofit-manager' ),
		'donor'        => npmp_privacy_label( 'donor', __( 'Donor', 'nonprofit-manager' ) ),
		'volunteer'    => __( 'Volunteer', 'nonprofit-manager' ),
		'partner'      => __( 'Partner', 'nonprofit-manager' ),
		'inactive'     => __( 'Inactive', 'nonprofit-manager' ),
		'unsubscribed' => __( 'Unsubscribed', 'nonprofit-manager' ),
	);
	return $labels[ $status ] ?? (string) $status;
}

/**
 * Yes or No for a stored flag, or '' when never set.
 *
 * @param mixed $value Stored value.
 * @return string
 */
function npmp_privacy_yes_no( $value ) {
	if ( '' === $value || null === $value ) {
		return '';
	}
	return ( ! empty( $value ) && 'no' !== $value && '0' !== (string) $value ) ? __( 'Yes', 'nonprofit-manager' ) : __( 'No', 'nonprofit-manager' );
}

/**
 * Exporter: every contact with the address, plus its email subscription.
 *
 * @param string $email Email address from the request.
 * @param int    $page  Page, from 1. One page holds everything.
 * @return array{data:array,done:bool}
 */
function npmp_privacy_export_contact( $email, $page = 1 ) {
	$email = trim( (string) $email );
	$store = npmp_privacy_store();
	$items = array();
	$ids   = array();

	foreach ( $store->contacts( $email ) as $contact ) {
		$record = $store->contact_record( $contact['id'] );
		if ( ! $record ) {
			continue;
		}
		$ids[] = (int) $contact['id'];
		$m     = $record['meta'];
		$get   = static function ( $key ) use ( $m ) {
			return $m[ $key ] ?? '';
		};

		$data = array();
		$data = npmp_privacy_pair( $data, __( 'Name', 'nonprofit-manager' ), $record['title'] );
		$data = npmp_privacy_pair( $data, __( 'Email', 'nonprofit-manager' ), $get( 'npmp_email' ) );
		$data = npmp_privacy_pair( $data, __( 'Status', 'nonprofit-manager' ), npmp_privacy_status_label( $contact['status'] ) );
		$data = npmp_privacy_pair( $data, npmp_privacy_label( 'level', __( 'Membership Level', 'nonprofit-manager' ) ), $get( 'npmp_membership_level' ) );
		$data = npmp_privacy_pair( $data, __( 'Tags', 'nonprofit-manager' ), $get( 'npmp_tags' ) );
		$data = npmp_privacy_pair( $data, __( 'Phone', 'nonprofit-manager' ), $get( 'npmp_phone' ) );
		$data = npmp_privacy_pair( $data, __( 'Mobile', 'nonprofit-manager' ), $get( 'npmp_mobile' ) );
		$data = npmp_privacy_pair( $data, __( 'Address line 1', 'nonprofit-manager' ), $get( 'npmp_address_line1' ) );
		$data = npmp_privacy_pair( $data, __( 'Address line 2', 'nonprofit-manager' ), $get( 'npmp_address_line2' ) );
		$data = npmp_privacy_pair( $data, __( 'City', 'nonprofit-manager' ), $get( 'npmp_city' ) );
		$data = npmp_privacy_pair( $data, __( 'State or region', 'nonprofit-manager' ), $get( 'npmp_state' ) );
		$data = npmp_privacy_pair( $data, __( 'Postal code', 'nonprofit-manager' ), $get( 'npmp_postal_code' ) );
		$data = npmp_privacy_pair( $data, __( 'Country', 'nonprofit-manager' ), $get( 'npmp_country' ) );
		/**
		 * Filter whether the export includes a contact's Notes. Your team
		 * writes Notes, and a note can name other people, so a site can
		 * leave them out and send what the person may see by hand.
		 *
		 * @param bool   $include    Default true.
		 * @param int    $contact_id Contact post ID.
		 * @param string $email      Address in the request.
		 */
		if ( apply_filters( 'npmp_privacy_export_notes', true, (int) $contact['id'], $email ) ) {
			$data = npmp_privacy_pair( $data, __( 'Notes', 'nonprofit-manager' ), wp_strip_all_tags( (string) $get( 'npmp_notes' ) ) );
		}
		$data = npmp_privacy_pair( $data, __( 'Source', 'nonprofit-manager' ), $get( 'npmp_source' ) );
		$data = npmp_privacy_pair( $data, __( 'Added', 'nonprofit-manager' ), $record['date'] );
		$data = npmp_privacy_pair( $data, __( 'Last updated', 'nonprofit-manager' ), $record['modified'] );
		$data = npmp_privacy_pair( $data, __( 'Last contacted', 'nonprofit-manager' ), $get( 'npmp_last_contacted' ) );
		$data = npmp_privacy_pair( $data, __( 'Last gift', 'nonprofit-manager' ), $get( 'npmp_last_donation_at' ) );
		$data = npmp_privacy_pair( $data, __( 'Number of gifts', 'nonprofit-manager' ), $get( 'npmp_donation_count' ) );
		$total = $get( 'npmp_donation_totals' );
		if ( ! is_array( $total ) || ! $total ) {
			$amount = $get( 'npmp_donation_total' );
			$total  = '' === (string) $amount ? '' : trim( $amount . ' ' . $get( 'npmp_donation_currency' ) );
		}
		$data = npmp_privacy_pair( $data, __( 'Total given', 'nonprofit-manager' ), $total );
		$data = npmp_privacy_pair( $data, __( 'Erased on request', 'nonprofit-manager' ), $get( '_npmp_privacy_erased' ) );

		$items[] = array(
			'group_id'          => 'npmp-contact',
			'group_label'       => __( 'Contact record', 'nonprofit-manager' ),
			'group_description' => __( 'What we keep about you in Nonprofit Manager.', 'nonprofit-manager' ),
			'item_id'           => 'npmp-contact-' . (int) $contact['id'],
			'data'              => $data,
		);

		$sub = array();
		$sub = npmp_privacy_pair( $sub, __( 'Email status', 'nonprofit-manager' ), npmp_privacy_status_label( $contact['status'] ) );
		$sub = npmp_privacy_pair( $sub, __( 'Weekly digest', 'nonprofit-manager' ), npmp_privacy_yes_no( $get( '_npmp_weekly_digest' ) ) );
		$sub = npmp_privacy_pair( $sub, __( 'New post emails', 'nonprofit-manager' ), npmp_privacy_yes_no( $get( '_npmp_notify_posts' ) ) );
		$sub = npmp_privacy_pair( $sub, __( 'New event emails', 'nonprofit-manager' ), npmp_privacy_yes_no( $get( '_npmp_notify_events' ) ) );
		$sub = npmp_privacy_pair( $sub, __( 'Waiting for email confirmation', 'nonprofit-manager' ), is_array( $get( '_npmp_signup_confirm' ) ) ? __( 'Yes', 'nonprofit-manager' ) : '' );
		$change = $get( '_npmp_email_change' );
		$sub    = npmp_privacy_pair( $sub, __( 'New email address waiting for confirmation', 'nonprofit-manager' ), is_array( $change ) ? (string) ( $change['new'] ?? '' ) : '' );
		$sub    = npmp_privacy_pair( $sub, __( 'Earlier email addresses', 'nonprofit-manager' ), implode( ', ', array_unique( array_map( 'strval', (array) ( $record['former_emails'] ?? array() ) ) ) ) );
		$items[] = array(
			'group_id'          => 'npmp-subscription',
			'group_label'       => __( 'Email subscription', 'nonprofit-manager' ),
			'group_description' => __( 'Your email choices on this site.', 'nonprofit-manager' ),
			'item_id'           => 'npmp-subscription-' . (int) $contact['id'],
			'data'              => $sub,
		);
	}

	// Rows in the tables from before contacts and gifts became posts. The
	// eraser deletes or blanks these too, so the person sees them first.
	$legacy_labels = array(
		'npmp_members'   => __( 'Older contact record', 'nonprofit-manager' ),
		'npmp_contacts'  => __( 'Older email signup', 'nonprofit-manager' ),
		'npmp_donations' => __( 'Older gift record', 'nonprofit-manager' ),
	);
	foreach ( $store->legacy_rows( $email ) as $table => $rows ) {
		foreach ( array_values( $rows ) as $n => $row ) {
			$data = array();
			foreach ( $row as $column => $value ) {
				// Same Notes choice as the contact record. Old rows have no contact ID.
				if ( 'notes' === $column && ! apply_filters( 'npmp_privacy_export_notes', true, 0, $email ) ) {
					continue;
				}
				$data = npmp_privacy_pair( $data, ucfirst( str_replace( '_', ' ', (string) $column ) ), $value );
			}
			$items[] = array(
				'group_id'          => 'npmp-legacy',
				'group_label'       => __( 'Older records', 'nonprofit-manager' ),
				'group_description' => __( 'Records from an earlier version of Nonprofit Manager.', 'nonprofit-manager' ),
				'item_id'           => 'npmp-legacy-' . $table . '-' . ( $n + 1 ),
				'data'              => npmp_privacy_pair( $data, __( 'Kind', 'nonprofit-manager' ), $legacy_labels[ $table ] ?? $table ),
			);
		}
	}

	$sent     = $store->count_sent( $email );
	$tracking = $store->count_tracking( $ids );
	if ( $sent || $tracking['opens'] || $tracking['clicks'] ) {
		$activity = array();
		$activity = npmp_privacy_pair( $activity, __( 'Newsletters sent to you', 'nonprofit-manager' ), $sent ? (string) $sent : '' );
		$activity = npmp_privacy_pair( $activity, __( 'Newsletter opens recorded', 'nonprofit-manager' ), $tracking['opens'] ? (string) $tracking['opens'] : '' );
		$activity = npmp_privacy_pair( $activity, __( 'Newsletter link clicks recorded', 'nonprofit-manager' ), $tracking['clicks'] ? (string) $tracking['clicks'] : '' );
		$items[]  = array(
			'group_id'    => 'npmp-subscription',
			'group_label' => __( 'Email subscription', 'nonprofit-manager' ),
			'item_id'     => 'npmp-newsletter-activity',
			'data'        => $activity,
		);
	}

	return array(
		'data' => $items,
		'done' => true,
	);
}

/**
 * Exporter: the address's gifts, a page at a time, never a card number or
 * a gateway's raw answer.
 *
 * @param string $email Email address from the request.
 * @param int    $page  Page, from 1.
 * @return array{data:array,done:bool}
 */
function npmp_privacy_export_gifts( $email, $page = 1 ) {
	$page  = max( 1, (int) $page );
	$limit = (int) NPMP_PRIVACY_PAGE_SIZE;
	$rows  = npmp_privacy_store()->gifts( trim( (string) $email ), $limit, ( $page - 1 ) * $limit );
	$items = array();
	$label = npmp_privacy_label( 'donations', __( 'Donations', 'nonprofit-manager' ) );

	foreach ( $rows as $row ) {
		$currency = '' !== (string) $row['currency'] ? (string) $row['currency'] : 'USD';
		$data     = array();
		$data     = npmp_privacy_pair( $data, __( 'Date', 'nonprofit-manager' ), $row['date'] );
		$data     = npmp_privacy_pair( $data, __( 'Amount', 'nonprofit-manager' ), number_format( (float) $row['amount'], 2, '.', '' ) );
		$data     = npmp_privacy_pair( $data, __( 'Currency', 'nonprofit-manager' ), $currency );
		$data     = npmp_privacy_pair( $data, __( 'Frequency', 'nonprofit-manager' ), function_exists( 'npmp_frequency_label' ) ? npmp_frequency_label( $row['frequency'] ) : $row['frequency'] );
		$data     = npmp_privacy_pair( $data, __( 'Payment method', 'nonprofit-manager' ), function_exists( 'npmp_gateway_label' ) ? npmp_gateway_label( $row['gateway'] ) : $row['gateway'] );
		$items[]  = array(
			'group_id'    => 'npmp-gifts',
			'group_label' => $label,
			'item_id'     => 'npmp-gift-' . (int) $row['id'],
			'data'        => $data,
		);
	}

	return array(
		'data' => $items,
		'done' => count( $rows ) < $limit,
	);
}

/**
 * Whether a contact stays, cut down to its email and Unsubscribed status.
 *
 * @param array  $contact Contact row from the store.
 * @param string $email   Address.
 * @return bool
 */
function npmp_privacy_keeps_unsubscribed( array $contact, $email ) {
	if ( 'unsubscribed' !== $contact['status'] || 'publish' !== $contact['post_status'] ) {
		return false;
	}
	/**
	 * Filter whether an erase request keeps an unsubscribed contact's email
	 * and status, so a later import or signup never mails the address again.
	 * Return false to delete the contact like any other.
	 *
	 * @param bool   $keep       Default true.
	 * @param int    $contact_id Contact post ID.
	 * @param string $email      Address in the request.
	 */
	return (bool) apply_filters( 'npmp_privacy_keep_unsubscribed', true, (int) $contact['id'], $email );
}

/**
 * Plan statuses that can still produce a charge. Pro writes five statuses
 * to npmp_recurring_donations: active and failed (Stripe retries the card)
 * can charge. lapsed can too: Pro marks a dues row lapsed when failures
 * reach its limit while Stripe may still retry, and also after Stripe
 * deletes the subscription, and the row can't tell the two apart. paused
 * can too: "Stop after this period" sets cancel_at_period_end at Stripe, and
 * Resume (NPMP_Recurring_Manager::resume_subscription()) clears it and bills
 * again, as does a pause the admin set in Stripe's dashboard. Only cancelled
 * is closed.
 *
 * @return string[]
 */
function npmp_privacy_billing_statuses() {
	return array( 'active', 'failed', 'lapsed', 'paused' );
}

/**
 * Whether a plan row can still charge the person.
 *
 * @param array $plan Row with status and frequency.
 * @return bool
 */
function npmp_privacy_plan_can_charge( array $plan ) {
	return 'one_time' !== (string) ( $plan['frequency'] ?? '' ) && in_array( (string) ( $plan['status'] ?? '' ), npmp_privacy_billing_statuses(), true );
}

/**
 * Whether Pro's eraser is on the list core runs for this request. Pro
 * registers it at priority 9, so core runs it before ours. We ask once a
 * request.
 *
 * @param bool $forget Ask again (tests).
 * @return bool
 */
function npmp_privacy_pro_eraser_present( $forget = false ) {
	static $present = null;
	if ( $forget || null === $present ) {
		$erasers = (array) apply_filters( 'wp_privacy_personal_data_erasers', array() );
		$present = isset( $erasers['nonprofit-manager-pro'] );
	}
	return $present;
}

/**
 * Whether Pro's Cancel button can reach Stripe here.
 *
 * @return string ready, unlicensed, no_keys, old (a Pro too old to say), or off (Pro not running).
 */
function npmp_privacy_cancel_reach() {
	if ( ! defined( 'NPMP_PRO_VERSION' ) ) {
		return 'off';
	}
	if ( ! function_exists( 'npmp_pro_privacy_cancel_state' ) ) {
		return 'old';
	}
	$state = (string) npmp_pro_privacy_cancel_state();
	return in_array( $state, array( 'ready', 'unlicensed', 'no_keys' ), true ) ? $state : 'old';
}

/**
 * The link to the held plans on General Settings.
 *
 * @return string
 */
function npmp_privacy_card_url() {
	return admin_url( 'admin.php?page=npmp_general_settings#npmp-privacy-requests' );
}

/**
 * What the admin does next about a held plan, as HTML.
 *
 * @param string $reach npmp_privacy_cancel_reach().
 * @return string
 */
function npmp_privacy_cancel_steps( $reach ) {
	if ( 'ready' === $reach ) {
		return esc_html__( 'Cancel the plan on the Recurring Donations or Membership Dues screen, then run this request a second time.', 'nonprofit-manager' );
	}
	$why = array(
		'unlicensed' => __( 'Nonprofit Manager Pro\'s Cancel button needs an active licence.', 'nonprofit-manager' ),
		'no_keys'    => __( 'Nonprofit Manager Pro\'s Cancel button needs your Stripe secret key for the current mode, and Payment Settings has none.', 'nonprofit-manager' ),
		'old'        => __( 'This version of Nonprofit Manager Pro may not reach Stripe from its Cancel button.', 'nonprofit-manager' ),
		'off'        => __( 'Nonprofit Manager Pro is off, so you have no Cancel button here.', 'nonprofit-manager' ),
	);
	return esc_html( ( $why[ $reach ] ?? $why['off'] ) . ' ' . __( 'Cancel the plan in your Stripe dashboard, mark the plan canceled under', 'nonprofit-manager' ) )
		. ' <a href="' . esc_url( npmp_privacy_card_url() ) . '">' . esc_html__( 'Personal data requests', 'nonprofit-manager' ) . '</a>'
		. esc_html__( ', then run this request a second time.', 'nonprofit-manager' );
}

/**
 * Our own reasons to keep the contact and gifts, read from Pro's tables
 * without Pro's code, so they hold with Pro off, unlicensed, old, or
 * current. Each reason is HTML.
 *
 * @param string $email   Address.
 * @param int[]  $ids     Contact IDs.
 * @param string $context free when our eraser asks, pro when Pro's eraser
 *                        asks before it deletes its own rows.
 * @return string[]
 */
function npmp_privacy_hold_reasons( $email, array $ids, $context = 'free' ) {
	$store    = npmp_privacy_store();
	$gifts    = npmp_privacy_label( 'donations_lc', __( 'donations', 'nonprofit-manager' ) );
	$statuses = array();
	foreach ( $store->plans( $ids ) as $plan ) {
		if ( npmp_privacy_plan_can_charge( $plan ) ) {
			$statuses[ $plan['status'] ] = true;
		}
	}
	$reasons = array();
	$steps   = $statuses ? npmp_privacy_cancel_steps( npmp_privacy_cancel_reach() ) : '';
	foreach ( array_keys( $statuses ) as $status ) {
		if ( 'failed' === $status ) {
			/* translators: %s: lowercase plural word for donations, such as donations or contributions. */
			$what = __( 'This person has a recurring plan with a failed payment that Stripe may still retry, so you keep their contact record and %s for billing.', 'nonprofit-manager' );
		} elseif ( 'lapsed' === $status ) {
			/* translators: %s: lowercase plural word for donations, such as donations or contributions. */
			$what = __( 'This person has a lapsed plan that Stripe may still retry, so you keep their contact record and %s for billing.', 'nonprofit-manager' );
		} elseif ( 'paused' === $status ) {
			/* translators: %s: lowercase plural word for donations, such as donations or contributions. */
			$what = __( 'This person has a plan set to end after this period, and Stripe bills again if anyone resumes the plan, so you keep their contact record and %s for billing.', 'nonprofit-manager' );
		} else {
			/* translators: %s: lowercase plural word for donations, such as donations or contributions. */
			$what = __( 'This person has an active recurring plan, so you keep their contact record and %s for billing.', 'nonprofit-manager' );
		}
		$reasons[] = esc_html( sprintf( $what, $gifts ) ) . ' ' . $steps;
	}
	// Pro's eraser asks before it deletes its rows, so only we look for leftovers.
	if ( ! $reasons && 'pro' !== $context && $store->pro_leftovers( $email, $ids ) > 0 ) {
		$reasons[] = esc_html(
			sprintf(
				npmp_privacy_pro_eraser_present()
					/* translators: %s: lowercase plural word for donations, such as donations or contributions. */
					? __( 'Nonprofit Manager Pro left data about this person, such as custom fields, groups, or queued emails, so you keep their contact record and %s for now. Run this request a second time.', 'nonprofit-manager' )
					/* translators: %s: lowercase plural word for donations, such as donations or contributions. */
					: __( 'This person has data from Nonprofit Manager Pro, such as plans, custom fields, or groups, so you keep their contact record and %s for now. Activate or update Nonprofit Manager Pro (this step needs no licence), then run this request a second time.', 'nonprofit-manager' ),
				$gifts
			)
		);
	}
	return $reasons;
}

/**
 * The final reasons to keep this person, after the npmp_privacy_erase_holds
 * filter. Our eraser and Pro's both ask here, so a hold any plugin adds
 * keeps Pro's rows too. Each reason is HTML: we escape any reason the filter
 * added.
 *
 * @param string     $email   Address.
 * @param string     $context free or pro, see npmp_privacy_hold_reasons().
 * @param int[]|null $ids     Contact IDs, or null to look them up.
 * @return string[]
 */
function npmp_privacy_erase_holds_for( $email, $context = 'free', $ids = null ) {
	$email = trim( (string) $email );
	if ( null === $ids ) {
		$ids = array_map( 'intval', wp_list_pluck( npmp_privacy_store()->contacts( $email ), 'id' ) );
	}
	// Plans first. The leftovers check comes after the filter, only when
	// nothing else holds, since a held Pro eraser leaves its rows on purpose.
	$own = npmp_privacy_hold_reasons( $email, $ids, 'pro' );

	/**
	 * Filter the reasons an erase request must keep this person's contact
	 * record, gifts, and Pro data. We add our own first: a Pro plan that can
	 * still charge. A filter can add reasons, but we keep our plan holds
	 * whatever it returns, so neither eraser erases a person Stripe can
	 * still bill, and both erasers get the same answer. When nothing holds,
	 * our eraser then holds for any Pro data only Pro's eraser clears. Each
	 * reason is a sentence the admin reads on Erase Personal Data, shown as
	 * text.
	 *
	 * @param string[] $holds       Reasons.
	 * @param string   $email       Address in the request.
	 * @param int[]    $contact_ids Contacts with the address.
	 * @param string   $context     free or pro: which eraser asks.
	 */
	$holds = array_merge( $own, (array) apply_filters( 'npmp_privacy_erase_holds', $own, $email, $ids, $context ) );
	if ( 'pro' !== $context && ! array_filter( array_map( 'trim', array_map( 'strval', $holds ) ), 'strlen' ) ) {
		// No plan holds here, so this adds only the leftovers check.
		$own   = npmp_privacy_hold_reasons( $email, $ids, $context );
		$holds = $own;
	}
	$out   = array();
	foreach ( $holds as $hold ) {
		$hold = (string) $hold;
		if ( '' !== trim( $hold ) ) {
			$out[] = in_array( $hold, $own, true ) ? $hold : esc_html( $hold );
		}
	}
	return array_values( array_unique( $out ) );
}

/**
 * Eraser: see the top of this file for the rules. Each request strips up to
 * NPMP_PRIVACY_PAGE_SIZE gifts and answers done=false while gifts remain.
 * The contacts go in the request that finds no gifts left. A second run
 * finds nothing left to change.
 *
 * @param string $email Email address from the request.
 * @param int    $page  Page, from 1.
 * @return array{items_removed:bool,items_retained:bool,messages:string[],done:bool}
 */
function npmp_privacy_erase( $email, $page = 1 ) {
	$email    = trim( (string) $email );
	$page     = max( 1, (int) $page );
	$store    = npmp_privacy_store();
	$removed  = false;
	$retained = false;
	$messages = array();

	if ( '' === $email ) {
		return array(
			'items_removed'  => false,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}

	$contacts = $store->contacts( $email );
	$ids      = array_map( 'intval', wp_list_pluck( $contacts, 'id' ) );

	$holds = npmp_privacy_erase_holds_for( $email, 'free', $ids );

	// Queued and sent newsletter rows, digest rows, opens, and clicks name
	// the person and nothing bills from them, so they go even with a hold.
	// Each needs a read of a table with no index on the address, so we do
	// it on the first page only.
	if ( 1 === $page ) {
		if ( $store->delete_queue( $email, $ids ) > 0 ) {
			$removed = true;
		}
		// Rows from before they changed their address.
		foreach ( function_exists( 'npmp_contact_former_emails' ) ? npmp_contact_former_emails( $ids ) : array() as $former ) {
			if ( $store->delete_queue( $former ) > 0 ) {
				$removed = true;
			}
		}
		if ( $store->delete_tracking( $ids ) > 0 ) {
			$removed = true;
		}
	}

	if ( $holds ) {
		return array(
			'items_removed'  => $removed,
			'items_retained' => true,
			'messages'       => $holds,
			'done'           => true,
		);
	}

	$limit    = (int) NPMP_PRIVACY_PAGE_SIZE;
	$gift_ids = $store->gift_ids_to_strip( $email, $limit );
	foreach ( $gift_ids as $gift_id ) {
		$store->strip_gift( $gift_id );
	}
	if ( count( $gift_ids ) >= $limit ) {
		return array(
			'items_removed'  => true,
			'items_retained' => true,
			'messages'       => array(),
			'done'           => false,
		);
	}
	// Gifts stripped on this page, or on an earlier page of this request.
	if ( $gift_ids || $page > 1 ) {
		$removed    = true;
		$retained   = true;
		$messages[] = esc_html(
			sprintf(
				/* translators: %s: lowercase plural word for donations, such as donations or contributions. */
				__( 'You keep this person\'s %s for your accounting records, with the date, amount, currency, and frequency, and without the name, email, or payer details.', 'nonprofit-manager' ),
				npmp_privacy_label( 'donations_lc', __( 'donations', 'nonprofit-manager' ) )
			)
		);
	}

	$formers = function_exists( 'npmp_contact_former_emails' ) ? npmp_contact_former_emails( $ids ) : array();
	$kept    = false;
	foreach ( $contacts as $contact ) {
		if ( ! $kept && npmp_privacy_keeps_unsubscribed( $contact, $email ) ) {
			$kept = true;
			if ( $store->strip_contact( $contact['id'], $email ) ) {
				$removed = true;
			}
			$retained   = true;
			$messages[] = esc_html__( 'You keep this email address and its Unsubscribed status, so nobody emails the address after a later import or signup. You erased the rest of the contact record.', 'nonprofit-manager' );
			continue;
		}
		if ( $store->delete_contact( $contact['id'], $email ) ) {
			$removed = true;
		}
	}

	foreach ( array_merge( array( $email ), $formers ) as $address ) {
		$legacy = $store->erase_legacy( $address );
		if ( $legacy['removed'] > 0 || $legacy['retained'] > 0 ) {
			$removed = true;
		}
	}

	return array(
		'items_removed'  => $removed,
		'items_retained' => $retained,
		'messages'       => $messages,
		'done'           => true,
	);
}

/**
 * Suggested text for the site's privacy policy (Settings, Privacy).
 *
 * @return string HTML.
 */
function npmp_privacy_policy_text() {
	$p = static function ( $text, $class = '' ) {
		return '<p' . ( $class ? ' class="' . esc_attr( $class ) . '"' : '' ) . '>' . esc_html( $text ) . '</p>';
	};
	return $p( __( 'Nonprofit Manager suggests the text below. Change this text to match what your group collects, which services you use, and how long you keep each record.', 'nonprofit-manager' ), 'privacy-policy-tutorial' )
		. '<strong class="privacy-policy-tutorial">' . esc_html__( 'Suggested text:', 'nonprofit-manager' ) . ' </strong>'
		. $p( __( 'When you sign up for our emails, join, or give, we keep your name, your email address, and the details you give us, such as your postal address, phone number, and membership level. We may also add contacts from a list we bring over from another service we used.', 'nonprofit-manager' ) )
		. $p( __( 'When you give online, you pay through Stripe, PayPal, or Venmo, and that company receives your payment and the details you enter. For each gift we keep the date, amount, currency, frequency, and the payment company\'s transaction ID for our accounting records. If our forms use spam protection, Cloudflare Turnstile or Google reCAPTCHA checks each form you send.', 'nonprofit-manager' ) )
		. $p( __( 'We send our emails through the email service we set up, such as our own mail server, Amazon SES, SendGrid, Mailgun, Postmark, Brevo, or Nonprofit Mailer, and that service receives your email address with each message. If we use Nonprofit Mailer, we also keep a copy of our contact list in Nonprofit Mailer. Unless we turn it off, we record when you open a newsletter. If we turn on link tracking, we also record which links in a newsletter you click.', 'nonprofit-manager' ) )
		. $p( __( 'You can ask for a copy of the personal data we keep about you, or ask us to erase that data. When we erase your data, we delete your contact record or cut the record down, and we take your name and email address off your gift records. We keep each gift\'s date, amount, currency, frequency, and transaction ID, and the amount, frequency, and dates of any canceled recurring plan, for our accounting records. Each payment company and email service keeps its own records under its own policy. While we can still charge you through a recurring plan, including a plan set to end that we could resume, we keep your record until you or we cancel the plan. If you unsubscribed, we keep your email address and that choice, so we can keep honoring your choice.', 'nonprofit-manager' ) );
}

/**
 * Hand the suggested text to Settings, Privacy.
 *
 * @return void
 */
function npmp_privacy_policy_content() {
	if ( function_exists( 'wp_add_privacy_policy_content' ) ) {
		wp_add_privacy_policy_content( __( 'Nonprofit Manager', 'nonprofit-manager' ), wp_kses_post( npmp_privacy_policy_text() ) );
	}
}
add_action( 'admin_init', 'npmp_privacy_policy_content' );

/**
 * Held plans with an open erase request: each plan row that can still charge
 * a contact whose address has an erase request in Tools, Erase Personal Data.
 *
 * @return array<int,array{email:string,plan:array}>
 */
function npmp_privacy_held_plans() {
	$store  = npmp_privacy_store();
	$emails = $store->open_erase_emails();
	if ( ! $emails ) {
		return array();
	}
	// One lookup for every address and one plan read for every contact
	// (review 4, F2). A store without the batch method asks per address.
	if ( method_exists( $store, 'contact_ids_by_email' ) ) {
		$found = $store->contact_ids_by_email( $emails );
	} else {
		$found = array();
		foreach ( $emails as $email ) {
			$found[ trim( (string) $email ) ] = array_map( 'intval', wp_list_pluck( $store->contacts( $email ), 'id' ) );
		}
	}
	$all = array();
	foreach ( $found as $ids ) {
		foreach ( (array) $ids as $id ) {
			$all[ (int) $id ] = true;
		}
	}
	$by_member = array();
	foreach ( $all ? $store->plans( array_keys( $all ) ) : array() as $plan ) {
		$by_member[ (int) $plan['member_id'] ][] = $plan;
	}
	$out = array();
	foreach ( $emails as $email ) {
		$plans = array();
		foreach ( (array) ( $found[ trim( (string) $email ) ] ?? array() ) as $id ) {
			foreach ( $by_member[ (int) $id ] ?? array() as $plan ) {
				$plans[ (int) $plan['id'] ] = $plan;
			}
		}
		ksort( $plans );
		foreach ( $plans as $plan ) {
			if ( npmp_privacy_plan_can_charge( $plan ) ) {
				$out[] = array(
					'email' => $email,
					'plan'  => $plan,
				);
			}
		}
	}
	return $out;
}

/**
 * A short mark of what the card showed for a plan: its status, failed
 * attempts, and next payment date. The mark action compares it, so a plan
 * that recovered and lapsed again after the card loaded reads as changed,
 * though its status reads the same (review 4, F3).
 *
 * @param array $plan Plan row from the store.
 * @return string
 */
function npmp_privacy_plan_version( array $plan ) {
	$attempts = $plan['failed_attempts'] ?? null;
	$next     = $plan['next_payment_date'] ?? null;
	return md5(
		implode(
			'|',
			array(
				(string) ( $plan['status'] ?? '' ),
				null === $attempts ? '-' : (string) (int) $attempts,
				null === $next ? '-' : (string) $next,
			)
		)
	);
}

/**
 * The words for a plan status on the card.
 *
 * @param string $status Stored status.
 * @return string
 */
function npmp_privacy_plan_status_label( $status ) {
	$labels = array(
		'active' => __( 'Active', 'nonprofit-manager' ),
		'failed' => __( 'Payment failed', 'nonprofit-manager' ),
		'lapsed' => __( 'Lapsed', 'nonprofit-manager' ),
		'paused' => __( 'Ending', 'nonprofit-manager' ),
	);
	return $labels[ $status ] ?? (string) $status;
}

/**
 * The note on General Settings that points to WordPress's own tools, and
 * the plans that keep an erase request waiting.
 *
 * @return void
 */
function npmp_privacy_settings_card() {
	$export = current_user_can( 'export_others_personal_data' ) ? admin_url( 'export-personal-data.php' ) : '';
	$erase  = current_user_can( 'erase_others_personal_data' ) ? admin_url( 'erase-personal-data.php' ) : '';
	$link   = static function ( $url, $text ) {
		return $url ? '<a href="' . esc_url( $url ) . '">' . esc_html( $text ) . '</a>' : esc_html( $text );
	};
	echo '<div class="npmp-settings-card" id="npmp-privacy-requests">';
	echo '<h2>' . esc_html__( 'Personal data requests', 'nonprofit-manager' ) . '</h2>';
	echo '<p>' . sprintf(
		/* translators: 1: link to Tools, Export Personal Data, 2: link to Tools, Erase Personal Data. */
		esc_html__( 'When someone asks for a copy of their data or asks you to erase their data, use %1$s or %2$s under Tools. You\'ll find their contact record, gifts, and email history from Nonprofit Manager in both.', 'nonprofit-manager' ),
		$link( $export, __( 'Export Personal Data', 'nonprofit-manager' ) ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in $link.
		$link( $erase, __( 'Erase Personal Data', 'nonprofit-manager' ) ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in $link.
	) . '</p>';
	echo '<p class="description">' . esc_html(
		sprintf(
			/* translators: %s: lowercase plural word for donations, such as donations or contributions. */
			__( 'When you erase someone, you keep the date, amount, currency, and frequency of their %s for your accounting records, and you keep an unsubscribed address so nobody can email that address by mistake.', 'nonprofit-manager' ),
			npmp_privacy_label( 'donations_lc', __( 'donations', 'nonprofit-manager' ) )
		)
	) . '</p>';

	if ( current_user_can( 'manage_options' ) ) {
		npmp_privacy_held_plans_section();
	}
	echo '</div>';
}

/**
 * The held plans table and the "I cancelled this plan in Stripe" forms.
 *
 * @return void
 */
function npmp_privacy_held_plans_section() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Display of our own redirect flags.
	$marked = isset( $_GET['npmp_privacy_marked'] ) ? absint( $_GET['npmp_privacy_marked'] ) : 0;
	$error  = isset( $_GET['npmp_privacy_error'] ) ? sanitize_key( wp_unslash( $_GET['npmp_privacy_error'] ) ) : '';
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	if ( $marked ) {
		/* translators: %d: plan number. */
		echo '<div class="notice notice-success inline"><p>' . esc_html( sprintf( __( 'You marked plan #%d canceled. Run the erase request a second time.', 'nonprofit-manager' ), $marked ) ) . '</p></div>';
	}
	$errors = array(
		'confirm' => __( 'Tick the box to confirm you canceled the plan in Stripe first.', 'nonprofit-manager' ),
		'held'    => __( 'You changed nothing. We found no open erase request for that plan, or someone already closed the plan.', 'nonprofit-manager' ),
		'changed' => __( 'You changed nothing. The plan\'s status changed after you opened this page, maybe from a Stripe payment. Check the plan in Stripe, then try again.', 'nonprofit-manager' ),
	);
	if ( isset( $errors[ $error ] ) ) {
		echo '<div class="notice notice-error inline"><p>' . esc_html( $errors[ $error ] ) . '</p></div>';
	}

	$held = npmp_privacy_held_plans();
	echo '<h3>' . esc_html__( 'Held plans with an open erase request', 'nonprofit-manager' ) . '</h3>';
	if ( ! $held ) {
		echo '<p>' . esc_html__( 'No open erase request waits on a plan.', 'nonprofit-manager' ) . '</p>';
	} else {
		echo '<p>' . esc_html__( 'We keep a person\'s record while Stripe can still charge their card. Cancel each plan with Nonprofit Manager Pro\'s Cancel button. If you can\'t reach that button, cancel the plan in your Stripe dashboard first, then mark it here. Marking a plan here cancels nothing at Stripe.', 'nonprofit-manager' ) . '</p>';
		echo '<table class="widefat striped"><thead><tr>';
		echo '<th>' . esc_html__( 'Email', 'nonprofit-manager' ) . '</th>';
		echo '<th>' . esc_html__( 'Plan', 'nonprofit-manager' ) . '</th>';
		echo '<th>' . esc_html__( 'Status', 'nonprofit-manager' ) . '</th>';
		echo '<th>' . esc_html__( 'Frequency', 'nonprofit-manager' ) . '</th>';
		echo '<th></th></tr></thead><tbody>';
		$question = __( 'Did you cancel this plan in your Stripe dashboard? We cancel nothing at Stripe. We only mark the plan canceled here.', 'nonprofit-manager' );
		foreach ( $held as $row ) {
			$plan = $row['plan'];
			$id   = (int) $plan['id'];
			echo '<tr><td>' . esc_html( $row['email'] ) . '</td>';
			echo '<td>#' . esc_html( (string) $id ) . '</td>';
			echo '<td>' . esc_html( npmp_privacy_plan_status_label( $plan['status'] ) ) . '</td>';
			echo '<td>' . esc_html( function_exists( 'npmp_frequency_label' ) ? npmp_frequency_label( $plan['frequency'] ) : $plan['frequency'] ) . '</td><td>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" onsubmit="return window.confirm(' . esc_attr( wp_json_encode( $question ) ) . ');">';
			echo '<input type="hidden" name="action" value="npmp_privacy_mark_plan_cancelled">';
			echo '<input type="hidden" name="plan_id" value="' . esc_attr( (string) $id ) . '">';
			echo '<input type="hidden" name="plan_status" value="' . esc_attr( (string) $plan['status'] ) . '">';
			echo '<input type="hidden" name="plan_version" value="' . esc_attr( npmp_privacy_plan_version( $plan ) ) . '">';
			wp_nonce_field( 'npmp_privacy_mark_plan_' . $id );
			echo '<label><input type="checkbox" name="npmp_cancelled_in_stripe" value="1" required> ' . esc_html__( 'I canceled this plan in my Stripe dashboard.', 'nonprofit-manager' ) . '</label> ';
			echo '<button type="submit" class="button">' . esc_html__( 'I canceled this plan in Stripe', 'nonprofit-manager' ) . '</button>';
			echo '</form></td></tr>';
		}
		echo '</tbody></table>';
	}

	$log = array_slice( array_reverse( (array) get_option( 'npmp_privacy_plan_overrides', array() ) ), 0, 20 );
	if ( $log ) {
		echo '<h3>' . esc_html__( 'Plans marked canceled here', 'nonprofit-manager' ) . '</h3><ul>';
		foreach ( $log as $entry ) {
			$user = get_userdata( (int) ( $entry['user_id'] ?? 0 ) );
			echo '<li>' . esc_html(
				sprintf(
					/* translators: 1: plan number, 2: status before, 3: person who marked it, 4: date and time. */
					__( 'Plan #%1$d, %2$s before, marked by %3$s on %4$s', 'nonprofit-manager' ),
					(int) ( $entry['plan_id'] ?? 0 ),
					npmp_privacy_plan_status_label( (string) ( $entry['from_status'] ?? '' ) ),
					$user ? $user->display_name : '#' . (int) ( $entry['user_id'] ?? 0 ),
					wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) ( $entry['time'] ?? 0 ) )
				)
			) . '</li>';
		}
		echo '</ul>';
	}
}

/**
 * Why we refuse to mark a plan canceled, or '' to go ahead. We go ahead only
 * for a plan that can still charge, held by an open erase request, whose
 * status and version still read what the admin saw on the card.
 *
 * @param array|null $plan    Plan row from the store, or null.
 * @param string     $seen    Status the card showed, posted with the form.
 * @param bool       $holder  Whether the plan's contact has an open erase request.
 * @param string     $version npmp_privacy_plan_version() the card showed, posted with the form.
 * @return string '', held, or changed.
 */
function npmp_privacy_mark_refusal( $plan, $seen, $holder, $version = '' ) {
	// A closed or one-time plan, a replay, or a person with no open request.
	if ( ! is_array( $plan ) || ! $holder || ! npmp_privacy_plan_can_charge( $plan ) ) {
		return 'held';
	}
	if ( '' === (string) $seen || (string) $seen !== (string) $plan['status'] ) {
		return 'changed';
	}
	// No version (a card from before this release) or another one: the row
	// may have moved and come back, so the admin loads the card again.
	if ( '' === (string) $version || ! hash_equals( npmp_privacy_plan_version( $plan ), (string) $version ) ) {
		return 'changed';
	}
	return '';
}

/**
 * Handle admin-post.php?action=npmp_privacy_mark_plan_cancelled: mark one held plan
 * row cancelled after the admin cancelled it in Stripe's dashboard. We call
 * no gateway. We log the plan, the user, the time, and the old status in
 * option npmp_privacy_plan_overrides, never the address.
 *
 * @return void
 */
function npmp_privacy_mark_plan_cancelled() {
	if ( 'POST' !== strtoupper( sanitize_text_field( wp_unslash( (string) ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) ) ) {
		wp_die( esc_html__( 'Send this form from General Settings.', 'nonprofit-manager' ), '', array( 'response' => 405 ) );
	}
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You need permission to manage options for this step.', 'nonprofit-manager' ), '', array( 'response' => 403 ) );
	}
	$id = isset( $_POST['plan_id'] ) ? absint( $_POST['plan_id'] ) : 0;
	check_admin_referer( 'npmp_privacy_mark_plan_' . $id );

	$back = admin_url( 'admin.php?page=npmp_general_settings' );
	if ( '1' !== ( isset( $_POST['npmp_cancelled_in_stripe'] ) ? sanitize_key( wp_unslash( $_POST['npmp_cancelled_in_stripe'] ) ) : '' ) ) {
		wp_safe_redirect( add_query_arg( 'npmp_privacy_error', 'confirm', $back ) . '#npmp-privacy-requests' );
		exit;
	}

	// The status and version the card showed. We mark the row only while it
	// still reads both, so a plan Stripe recovered after the admin loaded the
	// page stays open, even when a later failure put the old status back.
	$seen    = isset( $_POST['plan_status'] ) ? sanitize_key( wp_unslash( $_POST['plan_status'] ) ) : '';
	$version = isset( $_POST['plan_version'] ) ? sanitize_key( wp_unslash( $_POST['plan_version'] ) ) : '';
	$store   = npmp_privacy_store();
	$plan    = $id ? $store->plan( $id ) : null;
	$holder  = false;
	if ( $plan && npmp_privacy_plan_can_charge( $plan ) ) {
		$address = npmp_mb_lower( trim( (string) get_post_meta( $plan['member_id'], 'npmp_email', true ) ) );
		foreach ( $store->open_erase_emails() as $email ) {
			if ( '' !== $address && npmp_mb_lower( $email ) === $address ) {
				$holder = true;
				break;
			}
		}
	}
	$refusal = npmp_privacy_mark_refusal( $plan, $seen, $holder, $version );
	if ( '' === $refusal && ! $store->mark_plan_cancelled( $id, $seen, $plan ) ) {
		// The row changed between our read and our write.
		$refusal = 'changed';
	}
	if ( '' !== $refusal ) {
		wp_safe_redirect( add_query_arg( 'npmp_privacy_error', $refusal, $back ) . '#npmp-privacy-requests' );
		exit;
	}

	$log   = (array) get_option( 'npmp_privacy_plan_overrides', array() );
	$log[] = array(
		'plan_id'     => $id,
		'user_id'     => get_current_user_id(),
		'time'        => time(),
		'from_status' => $plan['status'],
	);
	update_option( 'npmp_privacy_plan_overrides', array_slice( $log, -500 ), false );

	wp_safe_redirect( add_query_arg( 'npmp_privacy_marked', $id, $back ) . '#npmp-privacy-requests' );
	exit;
}
add_action( 'admin_post_npmp_privacy_mark_plan_cancelled', 'npmp_privacy_mark_plan_cancelled' );
