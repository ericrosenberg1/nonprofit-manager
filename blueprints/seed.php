<?php
/**
 * Demo data for the WordPress Playground preview on wordpress.org.
 *
 * scripts/build-blueprint.php copies this file into blueprints/blueprint.json,
 * which runs it once, after the released free plugin is active with every
 * feature on. Every person here is made up and uses example.org. We send no
 * email and call no payment service.
 *
 * Dates count from the day the preview opens, so events stay upcoming and
 * gifts stay recent.
 *
 * @package NonprofitManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	require_once '/wordpress/wp-load.php';
}

if ( ! defined( 'NPMP_DEMO_ORG' ) ) {
	// The one place to rename the demo group.
	define( 'NPMP_DEMO_ORG', 'Cedar Fork Neighbors Alliance' );
}

if ( get_option( 'npmp_demo_seeded' ) ) {
	return;
}

global $wpdb;

wp_set_current_user( 1 );

$npmp_demo_now = time();
$npmp_demo_at  = static function ( $days, $hour = 12, $minute = 0 ) use ( $npmp_demo_now ) {
	return gmdate( 'Y-m-d', $npmp_demo_now + $days * DAY_IN_SECONDS ) . sprintf( ' %02d:%02d:00', $hour, $minute );
};

/* ------------------------------------------------------------------ Site */

// WordPress's own sample post and page.
wp_delete_post( 1, true );
wp_delete_post( 2, true );

update_option( 'blogname', NPMP_DEMO_ORG );
update_option( 'blogdescription', 'Neighbors looking after the creek, the park, and each other' );
update_option( 'timezone_string', 'America/Chicago' );
update_option( 'permalink_structure', '/%postname%/' );

update_option(
	'npmp_org_settings',
	array(
		'name'          => NPMP_DEMO_ORG,
		'type'          => 'community',
		'ein'           => '',
		'address_line1' => '100 Example Street',
		'address_line2' => '',
		'city'          => 'Cedar Fork',
		'state'         => 'IL',
		'postal_code'   => '60000',
		'country'       => 'US',
		'contact_email' => 'hello@example.org',
		'website'       => home_url( '/' ),
		'phone'         => '',
	)
);
update_option( 'npmp_org_mailing_address', NPMP_DEMO_ORG . ', 100 Example Street, Cedar Fork, IL 60000' );
update_option( 'npmp_email_from_name', NPMP_DEMO_ORG );
update_option( 'npmp_email_from_email', 'hello@example.org' );

$npmp_demo_levels = array( 'Neighbor', 'Household', 'Business Friend' );
update_option( 'npmp_membership_levels', $npmp_demo_levels );
update_option( 'npmp_default_membership_level', 'Neighbor' );

// PayPal's button needs only an address. example.org can't receive money.
update_option( 'npmp_enabled_payment_gateways', array( 'paypal_link' ) );
update_option( 'npmp_paypal_email', 'gifts@example.org' );
update_option( 'npmp_donation_form_title', 'Give to ' . NPMP_DEMO_ORG );
update_option( 'npmp_donation_form_intro', 'Your gift pays for creek cleanups, the tool library, and the fall block party.' );

/* ---------------------------------------------------------------- People */

// Name, level, status, days since joining, tags.
$npmp_demo_people = array(
	array( 'Ada Fenwick', 'Household', 'subscribed', 640, 'board, volunteer' ),
	array( 'Benito Arroyo', 'Household', 'subscribed', 610, 'board' ),
	array( 'Cora Lindqvist', 'Neighbor', 'subscribed', 560, 'volunteer' ),
	array( 'Dmitri Halloran', 'Business Friend', 'subscribed', 520, 'sponsor' ),
	array( 'Esme Okafor', 'Neighbor', 'volunteer', 470, 'volunteer, creek crew' ),
	array( 'Felix Marchetti', 'Household', 'subscribed', 430, '' ),
	array( 'Greta Nakamura', 'Neighbor', 'subscribed', 400, 'garden' ),
	array( 'Hollis Brandt', 'Business Friend', 'partner', 380, 'sponsor' ),
	array( 'Imani Castellanos', 'Household', 'subscribed', 350, 'volunteer' ),
	array( 'Jonah Pettibone', 'Neighbor', 'subscribed', 320, '' ),
	array( 'Kavya Ramaswamy', 'Household', 'subscribed', 290, 'garden' ),
	array( 'Lionel Ostrowski', 'Neighbor', 'inactive', 700, '' ),
	array( 'Marisol Vantongeren', 'Neighbor', 'subscribed', 250, 'creek crew' ),
	array( 'Nico Abernathy', 'Household', 'subscribed', 220, '' ),
	array( 'Opal Fitzgerald', 'Neighbor', 'subscribed', 190, 'volunteer' ),
	array( 'Priyam Desai', 'Business Friend', 'subscribed', 160, 'sponsor' ),
	array( 'Quentin Moreau', 'Neighbor', 'pending', 6, '' ),
	array( 'Rosalind Achterberg', 'Household', 'subscribed', 130, 'garden' ),
	array( 'Sunniva Kjellberg', 'Neighbor', 'subscribed', 110, '' ),
	array( 'Tobiah Mensah', 'Neighbor', 'volunteer', 90, 'volunteer' ),
	array( 'Ursula Quintanilla', 'Household', 'subscribed', 74, 'creek crew' ),
	array( 'Vikram Stellhorn', 'Neighbor', 'subscribed', 52, '' ),
	array( 'Wren Gallagher', 'Household', 'subscribed', 31, '' ),
	array( 'Xiomara Delacroix', 'Neighbor', 'subscribed', 18, 'volunteer' ),
	array( 'Yusuf Hartwell', 'Neighbor', 'unsubscribed', 300, '' ),
	array( 'Zelda Kowalczyk', 'Household', 'subscribed', 9, '' ),
);

$npmp_demo_members = NPMP_Member_Manager::get_instance();
$npmp_demo_ids     = array();
foreach ( $npmp_demo_people as $i => $person ) {
	list( $name, $level, $status, $days, $tags ) = $person;
	$email = str_replace( ' ', '.', strtolower( $name ) ) . '@example.org';
	$id    = $npmp_demo_members->add_member(
		array(
			'name'             => $name,
			'email'            => $email,
			'membership_level' => $level,
			'status'           => $status,
			'tags'             => $tags,
			'city'             => 'Cedar Fork',
			'state'            => 'IL',
			'source'           => 0 === $i % 3 ? 'signup form' : 'manual',
			'created_at'       => $npmp_demo_at( -$days, 10 ),
		)
	);
	if ( ! is_wp_error( $id ) ) {
		$npmp_demo_ids[ $email ] = array( (int) $id, $name, $status );
	}
}
$npmp_demo_emails = array_keys( $npmp_demo_ids );

/* ----------------------------------------------------------------- Gifts */

// Person, amount, days ago. Free records Stripe gifts, so each one is Stripe.
$npmp_demo_gifts = array(
	array( 0, 120, 2 ), array( 3, 500, 5 ), array( 6, 35, 8 ), array( 22, 50, 11 ),
	array( 1, 75, 16 ), array( 15, 250, 24 ), array( 9, 25, 29 ), array( 4, 40, 37 ),
	array( 7, 750, 48 ), array( 12, 60, 63 ), array( 0, 120, 79 ), array( 17, 100, 96 ),
	array( 2, 45, 118 ), array( 10, 80, 137 ), array( 5, 150, 158 ), array( 3, 500, 182 ),
	array( 14, 20, 204 ), array( 8, 65, 231 ), array( 1, 75, 262 ), array( 11, 30, 295 ),
	array( 7, 500, 318 ), array( 0, 100, 340 ),
);

$npmp_demo_donations = NPMP_Donation_Manager::get_instance();
$npmp_demo_last      = array();
foreach ( $npmp_demo_gifts as $n => $gift ) {
	list( $who, $amount, $days ) = $gift;
	$email = $npmp_demo_emails[ $who ];
	$when  = $npmp_demo_at( -$days, 15, 20 );
	$npmp_demo_donations->log_donation(
		array(
			'email'          => $email,
			'name'           => $npmp_demo_ids[ $email ][1],
			'amount'         => $amount,
			'currency'       => 'USD',
			'frequency'      => 'one_time',
			'gateway'        => 'stripe',
			'transaction_id' => 'demo-gift-' . ( $n + 1 ),
			'created_at'     => $when,
		)
	);
	if ( ! isset( $npmp_demo_last[ $email ] ) ) {
		$npmp_demo_last[ $email ] = $when;
	}
}
// The plugin stamps the last gift with today's date, so set each real date.
foreach ( $npmp_demo_last as $email => $when ) {
	update_post_meta( $npmp_demo_ids[ $email ][0], 'npmp_last_donation_at', $when );
}

/* ---------------------------------------------------------------- Events */

$npmp_demo_events = array(
	// Title, days from today, start hour, hours long, place, category, tags, text.
	array( 'Creek Cleanup Saturday', 6, 9, 3, 'Footbridge at Alder Park', 'Volunteering', 'creek', 'Bring boots and a water bottle. We supply gloves, grabbers, and bags.' ),
	array( 'Board Meeting', 11, 18, 2, 'Cedar Fork Library, Room B', 'Meetings', 'board', 'Neighbors are welcome. We open with 15 minutes of public comment.' ),
	array( 'Tool Library Open Hours', 15, 10, 2, 'Shed behind 100 Example Street', 'Community', 'tools', 'Borrow a tiller, a ladder, or a pressure washer with your membership.' ),
	array( 'Fall Block Party', 24, 16, 4, 'Example Street between 1st and 3rd', 'Community', 'blockparty', 'Potluck, music, and a kids\' chalk table. Sign up to bring a dish.' ),
	array( 'Seed Swap', 40, 13, 2, 'Community garden', 'Community', 'garden', 'Trade seeds and cuttings. Newcomers leave with a starter packet.' ),
	array( 'Annual Meeting', 58, 18, 2, 'Cedar Fork Library, Room B', 'Meetings', 'board', 'We vote on the budget and two board seats.' ),
	array( 'Summer Picnic', -34, 12, 3, 'Alder Park pavilion', 'Community', 'blockparty', 'Thanks to everyone who came out.' ),
	array( 'Storm Drain Stenciling', -75, 9, 2, 'Corner of 2nd and Example', 'Volunteering', 'creek', 'Fourteen drains painted.' ),
);

$npmp_demo_event_ids = array();
foreach ( $npmp_demo_events as $event ) {
	list( $title, $days, $hour, $hours, $place, $category, $tag, $text ) = $event;
	$id = wp_insert_post(
		array(
			'post_type'    => 'npmp_event',
			'post_status'  => 'publish',
			'post_title'   => $title,
			'post_content' => "<!-- wp:paragraph -->\n<p>" . $text . "</p>\n<!-- /wp:paragraph -->",
		)
	);
	update_post_meta( $id, '_npmp_event_start', $npmp_demo_at( $days, $hour ) );
	update_post_meta( $id, '_npmp_event_end', $npmp_demo_at( $days, $hour + $hours ) );
	update_post_meta( $id, '_npmp_event_location', $place );
	wp_set_object_terms( $id, $category, 'npmp_event_category' );
	wp_set_object_terms( $id, $tag, 'npmp_event_tag' );
	$npmp_demo_event_ids[] = (int) $id;
}

/* ----------------------------------------------------------------- Pages */

npmp_getting_started_make_pages(
	array(
		'members'   => true,
		'donations' => true,
		'calendar'  => true,
	)
);

$npmp_demo_page = static function ( $title, $slug, $content ) {
	return (int) wp_insert_post(
		array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => $title,
			'post_name'    => $slug,
			'post_content' => $content,
		)
	);
};
$npmp_demo_code = static function ( $code ) {
	return "<!-- wp:shortcode -->\n" . $code . "\n<!-- /wp:shortcode -->";
};
// A front page, so the site name leads somewhere.
$npmp_demo_home = $npmp_demo_page(
	'Welcome',
	'welcome',
	"<!-- wp:paragraph -->\n<p>We look after Cedar Fork's creek, park, and each other. Come to an event, give, or join our email list.</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">Next events</h2>\n<!-- /wp:heading -->\n\n" . $npmp_demo_code( '[npmp_events limit="3"]' )
);
update_option( 'show_on_front', 'page' );
update_option( 'page_on_front', $npmp_demo_home );
$npmp_demo_page( 'News', 'news', $npmp_demo_code( '[npmp_newsletters]' ) );
$npmp_demo_page( 'Contact', 'contact', $npmp_demo_code( '[npmp_contact_form]' ) . "\n\n" . $npmp_demo_code( '[npmp_social_share]' ) );

/* ----------------------------------------------------------- Newsletters */

$npmp_demo_template = wp_insert_post(
	array(
		'post_type'    => 'npmp_nl_template',
		'post_status'  => 'publish',
		'post_title'   => 'Monthly update',
		'post_content' => "<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">News from " . NPMP_DEMO_ORG . "</h2>\n<!-- /wp:heading -->\n\n<!-- wp:shortcode -->\n[email_content]\n<!-- /wp:shortcode -->",
	)
);

$npmp_demo_readers = array();
foreach ( $npmp_demo_ids as $email => $row ) {
	if ( in_array( $row[2], array( 'subscribed', 'volunteer', 'partner', 'donor' ), true ) ) {
		$npmp_demo_readers[ $email ] = $row[0];
	}
}

// Title, days ago (null for a draft), opens, clicks, public, text.
$npmp_demo_letters = array(
	array( 'September: the creek crew needs you', 72, 15, 5, true, 'We pulled 31 bags out of the creek last month. Our next cleanup starts at the footbridge at 9 a.m.' ),
	array( 'October: block party dish sign-up', 43, 18, 8, true, 'The fall block party is coming. Reply with the dish you plan to bring.' ),
	array( 'November: tool library hours and thank yous', 12, 17, 6, true, 'You gave enough to buy a second ladder. Stop by the shed during open hours to borrow tools.' ),
	array( 'December: annual meeting preview', null, 0, 0, false, 'Draft: budget, two open board seats, and the garden expansion.' ),
);

$npmp_demo_queue  = $wpdb->prefix . 'npmp_newsletter_queue';
$npmp_demo_opens  = $wpdb->prefix . 'npmp_newsletter_opens';
$npmp_demo_clicks = $wpdb->prefix . 'npmp_newsletter_clicks';
foreach ( $npmp_demo_letters as $letter ) {
	list( $title, $days, $opens, $clicks, $public, $text ) = $letter;
	$when = null === $days ? '' : $npmp_demo_at( -$days, 8, 30 );
	$args = array(
		'post_type'    => 'npmp_newsletter',
		'post_status'  => null === $days ? 'draft' : 'publish',
		'post_title'   => $title,
		'post_content' => "<!-- wp:paragraph -->\n<p>Hi [first_name default=\"neighbor\"],</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:paragraph -->\n<p>" . $text . "</p>\n<!-- /wp:paragraph -->",
	);
	if ( $when ) {
		$args['post_date'] = $when;
	}
	$id = (int) wp_insert_post( $args );
	update_post_meta( $id, '_npmp_newsletter_template', $npmp_demo_template );
	if ( ! $when ) {
		continue;
	}
	update_post_meta( $id, '_npmp_newsletter_status', 'sent' );
	update_post_meta( $id, '_npmp_newsletter_queued_at', $when );
	update_post_meta( $id, '_npmp_newsletter_recipient_total', count( $npmp_demo_readers ) );
	update_post_meta( $id, '_npmp_newsletter_audience_label', 'All subscribed members' );
	if ( $public ) {
		update_post_meta( $id, '_npmp_newsletter_public', '1' );
	}
	$n = 0;
	foreach ( $npmp_demo_readers as $email => $contact ) {
		$wpdb->insert(
			$npmp_demo_queue,
			array(
				'newsletter_id' => $id,
				'user_id'       => $contact,
				'email'         => $email,
				'status'        => 'sent',
				'queued_at'     => $when,
				'sent_at'       => $when,
			)
		);
		if ( $n < $opens ) {
			$wpdb->insert(
				$npmp_demo_opens,
				array(
					'user_id'       => $contact,
					'newsletter_id' => $id,
					'opened_at'     => $when,
				)
			);
		}
		if ( $n < $clicks ) {
			$wpdb->insert(
				$npmp_demo_clicks,
				array(
					'newsletter_id' => $id,
					'user_id'       => $contact,
					'url'           => home_url( '/events-calendar/' ),
					'clicked_at'    => $when,
				)
			);
		}
		++$n;
	}
}

/* ------------------------------------------------------ Scheduled emails */

// One email the day before each upcoming event.
npmp_maybe_create_scheduled_emails_table();
npmp_scheduled_emails_seed_bodies();
update_option(
	'npmp_scheduled_email_defaults',
	npmp_scheduled_email_sanitize_defaults(
		array(
			'enabled'        => 1,
			'minutes_before' => 1440,
		)
	)
);
foreach ( $npmp_demo_event_ids as $npmp_demo_event ) {
	npmp_scheduled_emails_sync_event( $npmp_demo_event );
}

/* ------------------------------------------------------------ First run */

// Setup is done, so no wizard, tour, or ask sits on top of the demo data.
update_option( 'npmp_setup_completed', true );
delete_option( 'npmp_setup_wizard_redirect' );
update_option( 'npmp_credit_ask_done', $npmp_demo_now );
update_user_meta( 1, 'npmp_pro_notice_dismissed', 1 );
update_user_meta( 1, 'npmp_review_nudge_dismissed', 1 );
update_user_meta(
	1,
	NPMP_Tour::META_KEY,
	array(
		'step'       => 0,
		'dismissed'  => true,
		'completed'  => true,
		'started_at' => $npmp_demo_now,
	)
);

update_option( 'npmp_demo_seeded', $npmp_demo_now );
flush_rewrite_rules();
