<?php
/**
 * File path: includes/npmp-getting-started-pure.php
 *
 * The Get started list on the Overview screen, as pure functions: no
 * database, no hooks. includes/npmp-getting-started.php reads the site and
 * hands the state in, and tests/test-getting-started.php drives every case.
 *
 * On a fresh install (2026-12-03, WordPress 7.1.5) the wizard and the tour
 * left a new owner on the Overview with settings links and no public page:
 * no donation form, no calendar, and no signup form anywhere a visitor could
 * see. This list names the next few steps for the parts the owner ticked and
 * links each one.
 *
 * @package NonprofitManager
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'npmp_getting_started_items' ) ) {
	/**
	 * The steps to show, in order.
	 *
	 * @param array $state {
	 *     @type array $features      npmp_enabled_features (members, donations, calendar).
	 *     @type int   $contacts      Contacts on this site.
	 *     @type bool  $payment_ready At least one payment method donors can use.
	 *     @type int   $events        Published events.
	 *     @type array $pages         Per kind (donation, calendar, signup): id, status, edit, view. Empty when there is no page.
	 *     @type array $urls          add_contact, import, payment_settings, donation_settings, add_event, event_settings, membership_forms.
	 *     @type array $words         donations_lc, donation (from npmp_label()).
	 * }
	 * @return array[] Each: id, done, title, hint, links (label => url).
	 */
	function npmp_getting_started_items( array $state ) {
		$state    = array_merge(
			array(
				'features'      => array(),
				'contacts'      => 0,
				'payment_ready' => false,
				'events'        => 0,
				'pages'         => array(),
				'urls'          => array(),
				'words'         => array(),
			),
			$state
		);
		$features = (array) $state['features'];
		$urls     = (array) $state['urls'];
		$words    = array_merge(
			array(
				'donations_lc' => 'donations',
				'donation'     => 'Donation',
			),
			(array) $state['words']
		);
		$url      = static function ( $key ) use ( $urls ) {
			return isset( $urls[ $key ] ) ? (string) $urls[ $key ] : '';
		};
		$page     = static function ( $kind ) use ( $state ) {
			$p = isset( $state['pages'][ $kind ] ) && is_array( $state['pages'][ $kind ] ) ? $state['pages'][ $kind ] : array();
			return array_merge(
				array(
					'id'     => 0,
					'status' => '',
					'edit'   => '',
					'view'   => '',
				),
				$p
			);
		};

		$items = array();

		if ( ! empty( $features['members'] ) ) {
			$items[] = array(
				'id'    => 'contact',
				'done'  => (int) $state['contacts'] > 0,
				'title' => __( 'Add your first contact', 'nonprofit-manager' ),
				'hint'  => __( 'Type one in, or bring your list over from a spreadsheet, Mailchimp, or another plugin.', 'nonprofit-manager' ),
				'links' => array_filter(
					array(
						__( 'Add Contact', 'nonprofit-manager' )   => $url( 'add_contact' ),
						__( 'Import a list', 'nonprofit-manager' ) => $url( 'import' ),
					)
				),
			);
		}

		if ( ! empty( $features['donations'] ) ) {
			$items[] = array(
				'id'    => 'payment',
				'done'  => (bool) $state['payment_ready'],
				/* translators: %s: lowercase plural word for donations, such as donations or contributions. */
				'title' => sprintf( __( 'Turn on a way to take %s', 'nonprofit-manager' ), $words['donations_lc'] ),
				'hint'  => __( 'You need only your email address for PayPal or your username for Venmo. Nonprofit Manager records each Stripe gift for you.', 'nonprofit-manager' ),
				'links' => array_filter( array( __( 'Payment Settings', 'nonprofit-manager' ) => $url( 'payment_settings' ) ) ),
			);

			$donate = $page( 'donation' );
			if ( $donate['id'] ) {
				$published = 'publish' === $donate['status'];
				$items[]   = array(
					'id'    => 'donation_page',
					'done'  => $published,
					/* translators: %s: singular word for a donation, such as Donation or Contribution. */
					'title' => sprintf( __( 'Publish your %s page', 'nonprofit-manager' ), $words['donation'] ),
					'hint'  => $published
						? __( 'Visitors can give on this page now.', 'nonprofit-manager' )
						: __( 'Nonprofit Manager saved it as a draft. Publish it once a payment method is on, so visitors never see an empty form.', 'nonprofit-manager' ),
					'links' => array_filter(
						$published
							? array( __( 'View page', 'nonprofit-manager' ) => $donate['view'] )
							: array( __( 'Open the draft', 'nonprofit-manager' ) => $donate['edit'] )
					),
				);
			} else {
				$items[] = array(
					'id'    => 'donation_page',
					'done'  => false,
					/* translators: %s: singular word for a donation, such as Donation or Contribution. */
					'title' => sprintf( __( 'Put the %s form on a page', 'nonprofit-manager' ), $words['donation'] ),
					/* translators: %s: singular word for a donation, such as Donation or Contribution. */
					'hint'  => sprintf( __( 'Pick a page in %s Settings, and Nonprofit Manager adds the form to the bottom of that page.', 'nonprofit-manager' ), $words['donation'] ),
					/* translators: %s: singular word for a donation, such as Donation or Contribution. */
					'links' => array_filter( array( sprintf( __( '%s Settings', 'nonprofit-manager' ), $words['donation'] ) => $url( 'donation_settings' ) ) ),
				);
			}
		}

		if ( ! empty( $features['calendar'] ) ) {
			$items[] = array(
				'id'    => 'event',
				'done'  => (int) $state['events'] > 0,
				'title' => __( 'Add your first event', 'nonprofit-manager' ),
				'hint'  => __( 'Give the event a date and a place, then publish the event.', 'nonprofit-manager' ),
				'links' => array_filter( array( __( 'Add Event', 'nonprofit-manager' ) => $url( 'add_event' ) ) ),
			);

			$cal     = $page( 'calendar' );
			$items[] = array(
				'id'    => 'calendar_page',
				'done'  => 'publish' === $cal['status'],
				'title' => __( 'Show your calendar to visitors', 'nonprofit-manager' ),
				'hint'  => 'publish' === $cal['status']
					? __( 'Your calendar page is live, with an iCal feed and a print button.', 'nonprofit-manager' )
					: __( 'Pick a calendar page in Events Settings, or make one there with one click.', 'nonprofit-manager' ),
				'links' => array_filter(
					'publish' === $cal['status']
						? array( __( 'View page', 'nonprofit-manager' ) => $cal['view'] )
						: array( __( 'Events Settings', 'nonprofit-manager' ) => $url( 'event_settings' ) )
				),
			);
		}

		if ( ! empty( $features['members'] ) ) {
			$signup  = $page( 'signup' );
			$items[] = array(
				'id'    => 'signup_page',
				'done'  => 'publish' === $signup['status'],
				'title' => __( 'Let people join your list', 'nonprofit-manager' ),
				'hint'  => 'publish' === $signup['status']
					? __( 'Share this page, and everyone who signs up lands in your contacts.', 'nonprofit-manager' )
					: __( 'Pick a signup page in Membership Settings, or paste the signup form on any page.', 'nonprofit-manager' ),
				'links' => array_filter(
					'publish' === $signup['status']
						? array( __( 'View page', 'nonprofit-manager' ) => $signup['view'] )
						: array( __( 'Membership Settings', 'nonprofit-manager' ) => $url( 'membership_forms' ) )
				),
			);
		}

		return $items;
	}
}

if ( ! function_exists( 'npmp_getting_started_open_count' ) ) {
	/**
	 * How many steps are still to do.
	 *
	 * @param array[] $items npmp_getting_started_items().
	 * @return int
	 */
	function npmp_getting_started_open_count( array $items ) {
		$open = 0;
		foreach ( $items as $item ) {
			if ( empty( $item['done'] ) ) {
				++$open;
			}
		}
		return $open;
	}
}

if ( ! function_exists( 'npmp_getting_started_page_plan' ) ) {
	/**
	 * Which pages the wizard makes, and in what status.
	 *
	 * The wizard makes a page only for a part the owner ticked and only where
	 * the site has none of that kind yet. The donation page starts as a draft
	 * until a payment method works, since a published form with no payment
	 * method tells visitors "not set up yet".
	 *
	 * @param array $enabled       npmp_enabled_features as the wizard saved it.
	 * @param array $existing      Kind => page ID the site already has (0 for none).
	 * @param bool  $payment_ready At least one payment method donors can use.
	 * @return array Kind => post status ('publish' or 'draft').
	 */
	function npmp_getting_started_page_plan( array $enabled, array $existing, $payment_ready ) {
		$plan = array();
		if ( ! empty( $enabled['donations'] ) && empty( $existing['donation'] ) ) {
			$plan['donation'] = $payment_ready ? 'publish' : 'draft';
		}
		if ( ! empty( $enabled['calendar'] ) && empty( $existing['calendar'] ) ) {
			$plan['calendar'] = 'publish';
		}
		if ( ! empty( $enabled['members'] ) && empty( $existing['signup'] ) ) {
			$plan['signup'] = 'publish';
		}
		return $plan;
	}
}
