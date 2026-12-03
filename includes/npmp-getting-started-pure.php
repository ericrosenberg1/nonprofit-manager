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
	 *     @type array $features      npmp_enabled_features (members, newsletters, donations, calendar).
	 *     @type array $goals         Goals the owner picked in setup (npmp_setup_goal_choices() keys).
	 *     @type int   $newsletters   Newsletters sent.
	 *     @type int   $contacts      Contacts on this site.
	 *     @type bool  $payment_ready At least one payment method donors can use.
	 *     @type int   $events        Published events.
	 *     @type array $pages         Per kind (donation, calendar, signup): id, status, edit, view. Empty when there is no page.
	 *     @type array $urls          add_contact, import, switch_plugins, add_newsletter, payment_settings, donation_settings, add_event, event_settings, membership_forms.
	 *     @type array $words         donations_lc, donation (from npmp_label()).
	 * }
	 * @return array[] Each: id, goals (setup goals the step serves), done, title, hint, links (label => url).
	 */
	function npmp_getting_started_items( array $state ) {
		$state    = array_merge(
			array(
				'features'      => array(),
				'goals'         => array(),
				'newsletters'   => 0,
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

		$switching = in_array( 'switch', (array) $state['goals'], true );

		if ( ! empty( $features['members'] ) ) {
			$items[] = $switching
				? array(
					'id'    => 'contact',
					'goals' => array( 'members', 'switch', 'email' ),
					'done'  => (int) $state['contacts'] > 0,
					'title' => __( 'Move your contacts to Nonprofit Manager', 'nonprofit-manager' ),
					'hint'  => __( 'Import from a spreadsheet or another plugin. Switch Plugins walks you through moving off an old plugin, one step at a time.', 'nonprofit-manager' ),
					'links' => array_filter(
						array(
							__( 'Switch Plugins', 'nonprofit-manager' ) => $url( 'switch_plugins' ),
							__( 'Import a list', 'nonprofit-manager' )  => $url( 'import' ),
						)
					),
				)
				: array(
					'id'    => 'contact',
					'goals' => array( 'members', 'switch', 'email' ),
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
				'goals' => array( 'donations' ),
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
					'goals' => array( 'donations' ),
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
					'goals' => array( 'donations' ),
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
				'goals' => array( 'events' ),
				'done'  => (int) $state['events'] > 0,
				'title' => __( 'Add your first event', 'nonprofit-manager' ),
				'hint'  => __( 'Give the event a date and a place, then publish the event.', 'nonprofit-manager' ),
				'links' => array_filter( array( __( 'Add Event', 'nonprofit-manager' ) => $url( 'add_event' ) ) ),
			);

			$cal     = $page( 'calendar' );
			$items[] = array(
				'id'    => 'calendar_page',
				'goals' => array( 'events' ),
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
				'goals' => array( 'members', 'email' ),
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

		if ( ! empty( $features['members'] ) && ! empty( $features['newsletters'] ) ) {
			$items[] = array(
				'id'    => 'newsletter',
				'goals' => array( 'email' ),
				'done'  => (int) $state['newsletters'] > 0,
				'title' => __( 'Send your first newsletter', 'nonprofit-manager' ),
				'hint'  => __( 'Write it in the WordPress editor, send a test to yourself, then send it to your list. You can start with a short meeting reminder.', 'nonprofit-manager' ),
				'links' => array_filter( array( __( 'Add Newsletter', 'nonprofit-manager' ) => $url( 'add_newsletter' ) ) ),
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

if ( ! function_exists( 'npmp_setup_goal_choices' ) ) {
	/**
	 * What an owner can pick as a first goal in setup, in the order the wizard
	 * lists them. Each names the part of the plugin it needs, so the wizard can
	 * tick that part for them.
	 *
	 * @return array[] Goal key => label, features (npmp_enabled_features keys).
	 */
	function npmp_setup_goal_choices() {
		return array(
			'donations' => array(
				'label'    => __( 'Take donations online', 'nonprofit-manager' ),
				'features' => array( 'donations' ),
			),
			'events'    => array(
				'label'    => __( 'Share events and a calendar', 'nonprofit-manager' ),
				'features' => array( 'calendar' ),
			),
			'members'   => array(
				'label'    => __( 'Keep a member or contact list', 'nonprofit-manager' ),
				'features' => array( 'members' ),
			),
			'email'     => array(
				'label'    => __( 'Send newsletters and emails', 'nonprofit-manager' ),
				'features' => array( 'members', 'newsletters' ),
			),
			'switch'    => array(
				'label'    => __( 'Move off another plugin or a spreadsheet', 'nonprofit-manager' ),
				'features' => array( 'members' ),
			),
		);
	}
}

if ( ! function_exists( 'npmp_setup_role_choices' ) ) {
	/**
	 * The role question in setup.
	 *
	 * @return array Role key => label.
	 */
	function npmp_setup_role_choices() {
		return array(
			'board'     => __( 'Board member or officer', 'nonprofit-manager' ),
			'staff'     => __( 'Director or staff', 'nonprofit-manager' ),
			'volunteer' => __( 'Volunteer', 'nonprofit-manager' ),
			'developer' => __( 'Web developer or consultant', 'nonprofit-manager' ),
			'other'     => __( 'Something else', 'nonprofit-manager' ),
		);
	}
}

if ( ! function_exists( 'npmp_setup_size_choices' ) ) {
	/**
	 * The size question in setup: people on the group's list today.
	 *
	 * @return array Size key => label.
	 */
	function npmp_setup_size_choices() {
		return array(
			'under_100' => __( 'Fewer than 100', 'nonprofit-manager' ),
			'100_500'   => __( '100 to 500', 'nonprofit-manager' ),
			'500_2000'  => __( '500 to 2,000', 'nonprofit-manager' ),
			'over_2000' => __( 'More than 2,000', 'nonprofit-manager' ),
		);
	}
}

if ( ! function_exists( 'npmp_setup_goals_clean' ) ) {
	/**
	 * Keep only known answers. Goals come back in the wizard's order, so the
	 * first goal is always the same one for the same picks.
	 *
	 * @param mixed $goals Picked goal keys.
	 * @param mixed $role  Picked role key.
	 * @param mixed $size  Picked size key.
	 * @return array goals (list), role, size ('' when skipped).
	 */
	function npmp_setup_goals_clean( $goals, $role, $size ) {
		$goals = array_map( 'strval', is_array( $goals ) ? $goals : array() );
		return array(
			'goals' => array_values( array_intersect( array_keys( npmp_setup_goal_choices() ), $goals ) ),
			'role'  => is_string( $role ) && isset( npmp_setup_role_choices()[ $role ] ) ? $role : '',
			'size'  => is_string( $size ) && isset( npmp_setup_size_choices()[ $size ] ) ? $size : '',
		);
	}
}

if ( ! function_exists( 'npmp_setup_goal_features' ) ) {
	/**
	 * The parts of the plugin the picked goals need.
	 *
	 * @param array $goals Clean goal keys.
	 * @return array Feature keys.
	 */
	function npmp_setup_goal_features( array $goals ) {
		$choices  = npmp_setup_goal_choices();
		$features = array();
		foreach ( $goals as $goal ) {
			if ( isset( $choices[ $goal ] ) ) {
				$features = array_merge( $features, $choices[ $goal ]['features'] );
			}
		}
		return array_values( array_unique( $features ) );
	}
}

if ( ! function_exists( 'npmp_getting_started_focus' ) ) {
	/**
	 * Order the steps for the goals the owner picked (in the order of those
	 * goals, then the others in list order) and split off the first $max.
	 *
	 * @param array[] $items npmp_getting_started_items().
	 * @param array   $goals Clean goal keys.
	 * @param int     $max   Steps shown up front.
	 * @return array focus (array[]), rest (array[]).
	 */
	function npmp_getting_started_focus( array $items, array $goals, $max = 4 ) {
		$focus = array();
		$taken = array();
		foreach ( $goals as $goal ) {
			foreach ( $items as $i => $item ) {
				if ( ! isset( $taken[ $i ] ) && in_array( $goal, (array) ( $item['goals'] ?? array() ), true ) ) {
					$focus[]     = $item;
					$taken[ $i ] = true;
				}
			}
		}
		$rest = array();
		foreach ( $items as $i => $item ) {
			if ( ! isset( $taken[ $i ] ) ) {
				$rest[] = $item;
			}
		}
		if ( ! $focus ) {
			$rest = $items;
		}
		// Show at most $max steps up front, topped up from the rest when the
		// goals matched fewer, and fold the others under "More steps".
		// Open steps go ahead of finished ones, so a done step never pushes an
		// open one under "More steps".
		$all  = array_merge( $focus, $rest );
		$open = array();
		$done = array();
		foreach ( $all as $item ) {
			if ( empty( $item['done'] ) ) {
				$open[] = $item;
			} else {
				$done[] = $item;
			}
		}
		$all = array_merge( $open, $done );
		return array(
			'focus' => array_slice( $all, 0, $max ),
			'rest'  => array_slice( $all, $max ),
		);
	}
}

if ( ! function_exists( 'npmp_setup_goals_saved_at' ) ) {
	/**
	 * The date to store with the setup answers: the first save's, or now.
	 *
	 * @param int $previous Stored saved_at, 0 for never.
	 * @param int $now      Unix time.
	 * @return int
	 */
	function npmp_setup_goals_saved_at( $previous, $now ) {
		return (int) $previous > 0 ? (int) $previous : (int) $now;
	}
}

if ( ! function_exists( 'npmp_goal_nudge_pick' ) ) {
	/**
	 * The step the goal reminder points to, or null when none should show.
	 * It waits three days after setup and names the first open step for the
	 * goals the owner picked, never a step for a goal they didn't pick.
	 *
	 * @param array[] $items    npmp_getting_started_items().
	 * @param array   $goals    Clean goal keys.
	 * @param int     $saved_at When setup saved the goals (Unix time), 0 for never.
	 * @param int     $now      Unix time.
	 * @param int     $wait     Seconds to wait after setup.
	 * @return array|null An item.
	 */
	function npmp_goal_nudge_pick( array $items, array $goals, $saved_at, $now, $wait = 259200 ) {
		if ( ! $goals || (int) $saved_at <= 0 || (int) $now - (int) $saved_at < (int) $wait ) {
			return null;
		}
		foreach ( $goals as $goal ) {
			foreach ( $items as $item ) {
				if ( empty( $item['done'] ) && in_array( $goal, (array) ( $item['goals'] ?? array() ), true ) ) {
					return $item;
				}
			}
		}
		return null;
	}
}
