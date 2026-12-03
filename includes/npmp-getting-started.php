<?php
/**
 * File path: includes/npmp-getting-started.php
 *
 * The Get started list on the Overview screen, and the pages the setup wizard
 * makes for it. The steps themselves are pure (npmp-getting-started-pure.php).
 *
 * Options:
 *   npmp_getting_started            'on' once the wizard is finished or skipped
 *                                   on this version or later. Sites set up
 *                                   before never get the list.
 *   npmp_getting_started_dismissed  Set when an administrator hides the list.
 *   npmp_getting_started_pages      Kind => page ID of each page the wizard made.
 *
 * While the list shows, the post-setup Pro notice (npmp-pro-notice.php) and
 * the tour's modal and banner (onboarding/class-tour.php) wait, so a new
 * owner meets one set of next steps at a time.
 *
 * @package NonprofitManager
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/npmp-getting-started-pure.php';

const NPMP_GETTING_STARTED_OPTION    = 'npmp_getting_started';
const NPMP_GETTING_STARTED_DISMISSED = 'npmp_getting_started_dismissed';
const NPMP_GETTING_STARTED_PAGES     = 'npmp_getting_started_pages';

/**
 * Turn the list on. The wizard calls it on Complete Setup and on Skip.
 *
 * @return void
 */
function npmp_getting_started_turn_on() {
	update_option( NPMP_GETTING_STARTED_OPTION, 'on', false );
	delete_option( NPMP_GETTING_STARTED_DISMISSED );
}

/**
 * Whether donors can use at least one payment method right now: switched on,
 * allowed in the site currency, and with the account details saved.
 *
 * @return bool
 */
function npmp_getting_started_payment_ready() {
	$enabled = (array) get_option( 'npmp_enabled_payment_gateways', array() );
	if ( empty( $enabled ) ) {
		$old = (string) get_option( 'npmp_payment_gateway', '' );
		if ( '' !== $old && 'none' !== $old ) {
			$enabled = array( $old );
		}
	}
	if ( function_exists( 'npmp_filter_gateways_for_currency' ) ) {
		$enabled = npmp_filter_gateways_for_currency( $enabled );
	}
	$is_pro = function_exists( 'npmp_is_pro' ) && npmp_is_pro();
	foreach ( $enabled as $gateway ) {
		if ( 'paypal_api' === $gateway && ! $is_pro ) {
			continue;
		}
		if ( ! function_exists( 'npmp_payment_setup_gaps' ) || ! npmp_payment_setup_gaps( array( $gateway ), $is_pro ) ) {
			return true;
		}
	}
	return false;
}

/**
 * A page ID when that page exists and isn't in the trash, else 0.
 *
 * @param int $id Page ID.
 * @return int
 */
function npmp_getting_started_live_page( $id ) {
	$id = absint( $id );
	if ( ! $id ) {
		return 0;
	}
	$status = get_post_status( $id );
	return ( $status && 'trash' !== $status && 'page' === get_post_type( $id ) ) ? $id : 0;
}

/**
 * The page of each kind this site already has, 0 when it has none.
 *
 * @return array donation, calendar, signup => page ID.
 */
function npmp_getting_started_existing_pages() {
	$made     = (array) get_option( NPMP_GETTING_STARTED_PAGES, array() );
	$settings = get_option( 'npmp_membership_form_settings', array() );
	$settings = is_array( $settings ) ? $settings : array();
	$find     = static function ( $kind ) {
		return function_exists( 'npmp_form_page_find' ) ? (int) npmp_form_page_find( $kind ) : 0;
	};

	$donation = npmp_getting_started_live_page( get_option( 'npmp_donation_page_id', 0 ) );
	if ( ! $donation ) {
		$donation = npmp_getting_started_live_page( $made['donation'] ?? 0 );
	}
	if ( ! $donation ) {
		$donation = $find( 'donation' );
	}

	$calendar = npmp_getting_started_live_page( get_option( 'npmp_calendar_page_id', 0 ) );
	if ( ! $calendar ) {
		$calendar = npmp_getting_started_live_page( $made['calendar'] ?? 0 );
	}

	$signup = npmp_getting_started_live_page( $settings['signup_page_id'] ?? 0 );
	if ( ! $signup ) {
		$signup = npmp_getting_started_live_page( $made['signup'] ?? 0 );
	}
	if ( ! $signup ) {
		$signup = $find( 'signup' );
	}

	return array(
		'donation' => $donation,
		'calendar' => $calendar,
		'signup'   => $signup,
	);
}

/**
 * Make the pages the wizard promised, for the parts the owner ticked.
 *
 * Each page holds the plugin's shortcode inside a Shortcode block, the same
 * content the calendar's "make a page" button writes, so the filters that
 * add a form to a chosen page see it and never add a second copy.
 *
 * @param array $enabled npmp_enabled_features as the wizard saved it.
 * @return array Kind => new page ID.
 */
function npmp_getting_started_make_pages( array $enabled ) {
	$plan = npmp_getting_started_page_plan( $enabled, npmp_getting_started_existing_pages(), npmp_getting_started_payment_ready() );
	if ( ! $plan ) {
		return array();
	}

	$block = static function ( $code ) {
		return "<!-- wp:shortcode -->\n" . $code . "\n<!-- /wp:shortcode -->";
	};
	$defs  = array(
		'donation' => array(
			/* translators: Title of the donation page the setup wizard makes. */
			'title'   => __( 'Donate', 'nonprofit-manager' ),
			'slug'    => 'donate',
			'content' => $block( '[npmp_donation_form]' ),
		),
		'calendar' => array(
			'title'   => __( 'Events Calendar', 'nonprofit-manager' ),
			'slug'    => 'events-calendar',
			'content' => $block( '[npmp_calendar]' ) . "\n\n" . $block( '[npmp_events limit="10"]' ),
		),
		'signup'   => array(
			/* translators: Title of the email signup page the setup wizard makes. */
			'title'   => __( 'Join', 'nonprofit-manager' ),
			'slug'    => 'join',
			'content' => $block( '[npmp_email_signup]' ),
		),
	);

	$made = (array) get_option( NPMP_GETTING_STARTED_PAGES, array() );
	$new  = array();
	foreach ( $plan as $kind => $status ) {
		$def = $defs[ $kind ];
		$id  = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_title'   => $def['title'],
				'post_name'    => $def['slug'],
				'post_content' => $def['content'],
				'post_status'  => $status,
			),
			true
		);
		if ( ! $id || is_wp_error( $id ) ) {
			continue;
		}
		$id            = (int) $id;
		$made[ $kind ] = $id;
		$new[ $kind ]  = $id;

		if ( 'calendar' === $kind ) {
			update_option( 'npmp_calendar_page_id', $id );
		} elseif ( 'signup' === $kind ) {
			$settings                   = get_option( 'npmp_membership_form_settings', array() );
			$settings                   = is_array( $settings ) ? $settings : array();
			$settings['signup_page_id'] = $id;
			update_option( 'npmp_membership_form_settings', $settings );
		} elseif ( 'donation' === $kind && 'publish' === $status ) {
			// A draft never becomes the donation page, so an email's Donate
			// button never links to a page visitors can't open. Once the owner
			// publishes the draft, the email button finds it as the oldest
			// published page holding the form.
			update_option( 'npmp_donation_page_id', $id );
		}
	}
	update_option( NPMP_GETTING_STARTED_PAGES, $made, false );

	return $new;
}

/**
 * Page details for the list.
 *
 * @param int $id Page ID.
 * @return array id, status, edit, view. Empty for 0.
 */
function npmp_getting_started_page_info( $id ) {
	$id = absint( $id );
	if ( ! $id ) {
		return array();
	}
	return array(
		'id'     => $id,
		'status' => (string) get_post_status( $id ),
		'edit'   => (string) get_edit_post_link( $id, 'raw' ),
		'view'   => (string) get_permalink( $id ),
	);
}

/**
 * Read the site into the state npmp_getting_started_items() takes.
 *
 * @return array
 */
function npmp_getting_started_state() {
	$features = wp_parse_args(
		(array) get_option( 'npmp_enabled_features', array() ),
		array(
			'members'   => true,
			'donations' => true,
			'calendar'  => false,
		)
	);
	$pages    = npmp_getting_started_existing_pages();
	$contacts = wp_count_posts( 'npmp_contact' );
	$events   = wp_count_posts( 'npmp_event' );

	return array(
		'features'      => $features,
		'contacts'      => (int) ( $contacts->publish ?? 0 ) + (int) ( $contacts->private ?? 0 ),
		'payment_ready' => npmp_getting_started_payment_ready(),
		'events'        => (int) ( $events->publish ?? 0 ),
		'pages'         => array(
			'donation' => npmp_getting_started_page_info( $pages['donation'] ),
			'calendar' => npmp_getting_started_page_info( $pages['calendar'] ),
			'signup'   => npmp_getting_started_page_info( $pages['signup'] ),
		),
		'urls'          => array(
			'add_contact'       => admin_url( 'admin.php?page=npmp_members&action=new' ),
			'import'            => admin_url( 'admin.php?page=npmp_import' ),
			'payment_settings'  => admin_url( 'admin.php?page=npmp_payment_settings' ),
			'donation_settings' => admin_url( 'admin.php?page=npmp_donation_settings' ),
			'add_event'         => admin_url( 'post-new.php?post_type=npmp_event' ),
			'event_settings'    => admin_url( 'admin.php?page=npmp_event_settings' ),
			'membership_forms'  => admin_url( 'admin.php?page=npmp_membership_forms' ),
		),
		'words'         => array(
			'donations_lc' => npmp_label( 'donations_lc' ),
			'donation'     => npmp_label( 'donation' ),
		),
	);
}

/**
 * The steps for this site, read once per request.
 *
 * @return array[]
 */
function npmp_getting_started_current_items() {
	static $items = null;
	if ( null === $items ) {
		$items = npmp_getting_started_items( npmp_getting_started_state() );
	}
	return $items;
}

/**
 * Whether the list shows for this administrator now: turned on by the wizard,
 * not hidden, and with a step still to do.
 *
 * @return bool
 */
function npmp_getting_started_should_show() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return false;
	}
	if ( 'on' !== get_option( NPMP_GETTING_STARTED_OPTION, '' ) || get_option( NPMP_GETTING_STARTED_DISMISSED, false ) ) {
		return false;
	}
	return npmp_getting_started_open_count( npmp_getting_started_current_items() ) > 0;
}

/*
 * Hide the list, nonce-guarded.
 */
add_action(
	'admin_init',
	static function () {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The nonce is checked below, before anything is saved.
		$action = isset( $_GET['npmp_getting_started'] ) ? sanitize_key( wp_unslash( $_GET['npmp_getting_started'] ) ) : '';
		if ( 'hide' !== $action || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		check_admin_referer( 'npmp_getting_started_hide' );
		update_option( NPMP_GETTING_STARTED_DISMISSED, 1, false );
		wp_safe_redirect( admin_url( 'admin.php?page=npmp_main' ) );
		exit;
	}
);

/**
 * Print the list. The Overview screen calls it under its notices.
 *
 * @return void
 */
function npmp_getting_started_render() {
	if ( ! npmp_getting_started_should_show() ) {
		return;
	}
	$items    = npmp_getting_started_current_items();
	$total    = count( $items );
	$done     = $total - npmp_getting_started_open_count( $items );
	$hide_url = wp_nonce_url( admin_url( 'admin.php?page=npmp_main&npmp_getting_started=hide' ), 'npmp_getting_started_hide' );
	$first    = true;
	?>
	<style>
		.npmp-getting-started { background: #fff; border: 1px solid #a7f3d0; border-left: 4px solid #10B981; border-radius: 8px; padding: 16px 20px; margin: 16px 0 20px; max-width: 960px; }
		.npmp-getting-started h2 { margin: 0 0 4px; font-size: 18px; color: #111827; }
		.npmp-getting-started__count { margin: 0 0 12px; color: #1f2937; }
		.npmp-getting-started ol { list-style: none; margin: 0; padding: 0; }
		.npmp-getting-started li { display: flex; gap: 12px; align-items: flex-start; padding: 10px 0; border-top: 1px solid #ecfdf5; margin: 0; }
		.npmp-getting-started__mark { flex: 0 0 24px; height: 24px; border-radius: 50%; border: 2px solid #0f766e; color: #0f766e; font-weight: 600; line-height: 20px; text-align: center; box-sizing: border-box; }
		.npmp-getting-started li.is-done .npmp-getting-started__mark { background: #0f766e; color: #fff; }
		.npmp-getting-started__body { flex: 1 1 auto; min-width: 0; }
		.npmp-getting-started__title { display: block; font-weight: 600; color: #111827; }
		.npmp-getting-started li.is-done .npmp-getting-started__title { color: #1f2937; }
		.npmp-getting-started__hint { display: block; margin: 2px 0 6px; color: #1f2937; }
		.npmp-getting-started__links .button { margin: 0 6px 6px 0; }
		.npmp-getting-started a.npmp-getting-started__go, .npmp-getting-started a.npmp-getting-started__go:visited { background: #0f766e; border-color: #0f766e; color: #fff; }
		.npmp-getting-started a.npmp-getting-started__go:hover, .npmp-getting-started a.npmp-getting-started__go:focus { background: #115e59; border-color: #115e59; color: #fff; }
		.npmp-getting-started__hide { margin: 8px 0 0; }
	</style>
	<div class="npmp-getting-started" role="region" aria-labelledby="npmp-getting-started-title">
		<h2 id="npmp-getting-started-title"><?php esc_html_e( 'Get started', 'nonprofit-manager' ); ?></h2>
		<p class="npmp-getting-started__count">
			<?php
			echo esc_html(
				sprintf(
					/* translators: 1: steps done, 2: all steps. */
					__( 'You\'ve done %1$d of %2$d steps.', 'nonprofit-manager' ),
					$done,
					$total
				)
			);
			?>
		</p>
		<ol>
			<?php foreach ( $items as $n => $item ) : ?>
				<li class="<?php echo $item['done'] ? 'is-done' : 'is-open'; ?>">
					<span class="npmp-getting-started__mark" aria-hidden="true"><?php echo $item['done'] ? '&#10003;' : esc_html( (string) ( $n + 1 ) ); ?></span>
					<span class="npmp-getting-started__body">
						<span class="npmp-getting-started__title">
							<?php echo esc_html( $item['title'] ); ?>
							<?php if ( $item['done'] ) : ?>
								<span class="screen-reader-text"><?php esc_html_e( '(done)', 'nonprofit-manager' ); ?></span>
							<?php endif; ?>
						</span>
						<span class="npmp-getting-started__hint"><?php echo esc_html( $item['hint'] ); ?></span>
						<?php if ( ! empty( $item['links'] ) ) : ?>
							<span class="npmp-getting-started__links">
								<?php
								foreach ( $item['links'] as $label => $link ) {
									$go    = $first && ! $item['done'];
									$first = $first && ! $go;
									printf(
										'<a class="button%1$s" href="%2$s">%3$s</a>',
										$go ? ' npmp-getting-started__go' : '',
										esc_url( $link ),
										esc_html( $label )
									);
								}
								?>
							</span>
						<?php endif; ?>
					</span>
				</li>
			<?php endforeach; ?>
		</ol>
		<p class="npmp-getting-started__hide"><a href="<?php echo esc_url( $hide_url ); ?>"><?php esc_html_e( 'Hide this list', 'nonprofit-manager' ); ?></a></p>
	</div>
	<?php
}
