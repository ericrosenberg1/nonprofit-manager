<?php
/**
 * File path: includes/npmp-setup-wizard.php
 *
 * Setup wizard for first-time Nonprofit Manager users
 */
defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/npmp-getting-started-pure.php';

/*
 * Activation redirect.
 *
 * Activating the plugin on a fresh site leaves a flag (the option below). The
 * next admin page an administrator opens sends them to the wizard once, then
 * the flag is gone. The flag is an option rather than a 30-second transient
 * so a site set up by a host's installer still gets the wizard the first time
 * someone signs in.
 *
 * The flag used to be a transient that the redirect handler deleted before
 * asking npmp_should_show_setup_wizard(), which read that same transient, so
 * the redirect never fired. The decision is now a pure function of its inputs
 * (npmp_setup_redirect_decision) and tests/test-setup-wizard-redirect.php pins
 * every case.
 */
const NPMP_SETUP_REDIRECT_FLAG = 'npmp_setup_wizard_redirect';

/**
 * Options any earlier run of the plugin leaves behind. Each is written by an
 * activation or the first page load after one, or by the owner saving a
 * setting, so finding one means this site has run Nonprofit Manager before.
 */
const NPMP_PRIOR_INSTALL_OPTIONS = array(
	'npmp_roles_version',
	'npmp_newsletter_rate_limit',
	'npmp_newsletter_queue_table_created',
	'npmp_payment_log_table_created',
	'npmp_enabled_features',
	'npmp_membership_levels',
	'npmp_members_migrated_to_cpt',
	'npmp_donations_migrated_to_cpt',
);

/**
 * Whether the owner has finished or skipped the setup wizard.
 *
 * @return bool
 */
function npmp_setup_wizard_is_done() {
	return (bool) get_option( 'npmp_setup_completed', false );
}

/**
 * Whether this site ran Nonprofit Manager before the current activation.
 *
 * Call it before the activation tasks run, because those write the same
 * options. A previous install shows up as any option in
 * NPMP_PRIOR_INSTALL_OPTIONS, or as stored contacts or donations (which
 * outlive a cleared options table), or as rows in the legacy members table.
 *
 * @return bool
 */
function npmp_site_was_configured_before() {
	foreach ( NPMP_PRIOR_INSTALL_OPTIONS as $option ) {
		if ( false !== get_option( $option, false ) ) {
			return true;
		}
	}

	global $wpdb;
	if ( ! isset( $wpdb ) || ! is_object( $wpdb ) ) {
		return false;
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- One-off check at activation, nothing to cache.
	if ( $wpdb->get_var( "SELECT ID FROM {$wpdb->posts} WHERE post_type IN ( 'npmp_contact', 'npmp_donation' ) LIMIT 1" ) ) {
		return true;
	}

	$legacy = $wpdb->prefix . 'npmp_members';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- One-off check at activation, nothing to cache.
	if ( $legacy === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $legacy ) ) ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name built from $wpdb->prefix.
		return (bool) $wpdb->get_var( "SELECT 1 FROM {$legacy} LIMIT 1" );
	}

	return false;
}

/**
 * Whether an activation should leave the one-time wizard redirect behind.
 *
 * Only a fresh, single-site activation does. A network activation has no one
 * site to send anyone to, WP-CLI has no browser, and a site that finished the
 * wizard or ran the plugin before already knows its way around.
 *
 * @param array $ctx Booleans: network_wide (network-wide activation),
 *                   is_cli (WP-CLI), setup_completed (wizard finished or
 *                   skipped), configured_before (npmp_site_was_configured_before()).
 * @return bool
 */
function npmp_should_queue_setup_wizard( array $ctx ) {
	return empty( $ctx['network_wide'] )
		&& empty( $ctx['is_cli'] )
		&& empty( $ctx['setup_completed'] )
		&& empty( $ctx['configured_before'] );
}

/**
 * Set or clear the redirect flag for this activation. Runs first in the
 * activation tasks, before they write the options the prior-install check
 * looks for.
 *
 * @param bool $network_wide Network-wide activation on multisite.
 * @return void
 */
function npmp_queue_setup_wizard_on_activation( $network_wide = false ) {
	$queue = npmp_should_queue_setup_wizard(
		array(
			'network_wide'      => (bool) $network_wide,
			'is_cli'            => defined( 'WP_CLI' ) && WP_CLI,
			'setup_completed'   => npmp_setup_wizard_is_done(),
			'configured_before' => npmp_site_was_configured_before(),
		)
	);

	if ( $queue ) {
		update_option( NPMP_SETUP_REDIRECT_FLAG, 1, true );
	} else {
		delete_option( NPMP_SETUP_REDIRECT_FLAG );
	}
}

/**
 * Describe the current request for npmp_setup_redirect_decision().
 *
 * @return array
 */
function npmp_setup_redirect_request_context() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only routing checks, nothing is saved.
	$ctx = array(
		'can_manage'       => current_user_can( 'manage_options' ),
		'is_ajax'          => wp_doing_ajax(),
		'is_rest'          => defined( 'REST_REQUEST' ) && REST_REQUEST,
		'is_cron'          => wp_doing_cron(),
		'is_cli'           => defined( 'WP_CLI' ) && WP_CLI,
		'is_xmlrpc'        => defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST,
		'is_iframe'        => defined( 'IFRAME_REQUEST' ) && IFRAME_REQUEST,
		'headers_sent'     => headers_sent(),
		'method'           => isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : '',
		'is_bulk'          => isset( $_GET['activate-multi'] ),
		'is_network_admin' => is_network_admin() || is_user_admin(),
		'page'             => isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '',
	);
	// phpcs:enable

	return $ctx;
}

/**
 * Decide what to do with a pending wizard redirect on this request.
 *
 * Returns one of:
 *   'none'     no redirect is pending.
 *   'wait'     leave the flag for a later request: this one is a background
 *              call (AJAX, REST, cron, WP-CLI, XML-RPC), a form post, an
 *              iframe, a response already under way, or a user who can't
 *              open the wizard (a Membership Manager signing in first would
 *              otherwise use the flag up on a page they can't open).
 *   'clear'    drop the flag without redirecting: bulk activation, network
 *              or user admin, setup already done, or already on the wizard.
 *   'redirect' drop the flag and send the administrator to the wizard.
 *
 * @param bool   $pending     The redirect flag is set.
 * @param bool   $done        Setup was finished or skipped.
 * @param array  $ctx         npmp_setup_redirect_request_context().
 * @param string $wizard_slug The wizard's admin page slug.
 * @return string
 */
function npmp_setup_redirect_decision( $pending, $done, array $ctx, $wizard_slug = 'npmp_setup_wizard' ) {
	if ( ! $pending ) {
		return 'none';
	}

	$ctx = array_merge(
		array(
			'can_manage'       => false,
			'is_ajax'          => false,
			'is_rest'          => false,
			'is_cron'          => false,
			'is_cli'           => false,
			'is_xmlrpc'        => false,
			'is_iframe'        => false,
			'headers_sent'     => false,
			'method'           => 'GET',
			'is_bulk'          => false,
			'is_network_admin' => false,
			'page'             => '',
		),
		$ctx
	);

	if ( ! $ctx['can_manage'] ) {
		return 'wait';
	}
	if ( $ctx['is_ajax'] || $ctx['is_rest'] || $ctx['is_cron'] || $ctx['is_cli'] || $ctx['is_xmlrpc'] ) {
		return 'wait';
	}
	if ( $ctx['is_iframe'] || $ctx['headers_sent'] || 'GET' !== $ctx['method'] ) {
		return 'wait';
	}
	if ( $ctx['is_bulk'] || $ctx['is_network_admin'] ) {
		return 'clear';
	}
	if ( $done || $wizard_slug === $ctx['page'] ) {
		return 'clear';
	}

	return 'redirect';
}

/**
 * Whether the free wizard redirect is still waiting to happen.
 *
 * @return bool
 */
function npmp_setup_wizard_redirect_pending() {
	return (bool) get_option( NPMP_SETUP_REDIRECT_FLAG, false ) && ! npmp_setup_wizard_is_done();
}

/**
 * Whether the free wizard owns the screen right now: its redirect is pending
 * or the administrator is on it and hasn't finished or skipped it. Pro's
 * wizard waits on this, so activating both shows the free wizard first.
 *
 * @param string $page Current admin page slug. Read from the request when null.
 * @return bool
 */
function npmp_setup_wizard_in_progress( $page = null ) {
	if ( npmp_setup_wizard_redirect_pending() ) {
		return true;
	}
	if ( null === $page ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only routing check.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
	}
	return 'npmp_setup_wizard' === $page && ! npmp_setup_wizard_is_done();
}

/**
 * Redirect to the setup wizard once after a fresh activation.
 *
 * Runs at priority 1 so it acts before Pro's wizard redirect.
 *
 * @return void
 */
function npmp_maybe_redirect_to_setup_wizard() {
	$pending = (bool) get_option( NPMP_SETUP_REDIRECT_FLAG, false );
	if ( ! $pending ) {
		return;
	}

	$decision = npmp_setup_redirect_decision( $pending, npmp_setup_wizard_is_done(), npmp_setup_redirect_request_context() );
	if ( 'clear' !== $decision && 'redirect' !== $decision ) {
		return;
	}

	delete_option( NPMP_SETUP_REDIRECT_FLAG );

	if ( 'redirect' === $decision ) {
		wp_safe_redirect( admin_url( 'admin.php?page=npmp_setup_wizard' ) );
		exit;
	}
}
add_action( 'admin_init', 'npmp_maybe_redirect_to_setup_wizard', 1 );

/**
 * Register setup wizard page
 */
add_action(
	'admin_menu',
	static function () {
		$hook = add_submenu_page(
			null, // Hidden from menu
			__( 'Nonprofit Manager Setup', 'nonprofit-manager' ),
			__( 'Setup', 'nonprofit-manager' ),
			'manage_options',
			'npmp_setup_wizard',
			'npmp_render_setup_wizard'
		);

		// A null-parent page never lands in the $submenu array, so core's
		// get_admin_page_title() leaves the global $title null and PHP 8.1+
		// warns on strip_tags( null ) in admin-header.php. Set it ourselves
		// before the header renders.
		if ( $hook ) {
			add_action(
				'load-' . $hook,
				static function () {
					$GLOBALS['title'] = __( 'Nonprofit Manager Setup', 'nonprofit-manager' );
				}
			);
		}
	}
);

/**
 * Handle setup wizard form submission
 */
add_action(
	'admin_init',
	static function () {
		if (
			isset( $_POST['npmp_setup_nonce'] ) &&
			wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['npmp_setup_nonce'] ) ), 'npmp_setup_wizard' ) &&
			current_user_can( 'manage_options' )
		) {
			$step = isset( $_POST['npmp_setup_step'] ) ? sanitize_text_field( wp_unslash( $_POST['npmp_setup_step'] ) ) : '';

			// Skip leaves every setting as it is and counts as done, so the
			// wizard never comes back on its own. It can still be opened from
			// admin.php?page=npmp_setup_wizard.
			if ( isset( $_POST['npmp_setup_skip'] ) ) {
				update_option( 'npmp_setup_completed', true );
				if ( function_exists( 'npmp_getting_started_turn_on' ) ) {
					npmp_getting_started_turn_on();
				}
				delete_option( NPMP_SETUP_REDIRECT_FLAG );
				wp_safe_redirect( admin_url( 'admin.php?page=npmp_main' ) );
				exit;
			}

			if ( 'complete' === $step ) {
				// Kind of group: decides the words every screen shows
				// (npmp-org-type.php). A missing or unknown value saves
				// nonprofit, the labels the plugin has always used.
				npmp_set_org_type( isset( $_POST['npmp_org_type'] ) ? sanitize_key( wp_unslash( $_POST['npmp_org_type'] ) ) : '' );

				// Goals, role, and size (Step 1, every one optional). We keep
				// them on this site to order the Get started list. Only goals
				// and role leave the site, and only with the opt-in ticked.
				$setup_answers = array( 'goals' => array(), 'role' => '', 'size' => '' );
				if ( function_exists( 'npmp_setup_goals_save' ) ) {
					$setup_answers = npmp_setup_goals_clean(
						isset( $_POST['npmp_setup_goals'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['npmp_setup_goals'] ) ) : array(),
						isset( $_POST['npmp_setup_role'] ) ? sanitize_key( wp_unslash( $_POST['npmp_setup_role'] ) ) : '',
						isset( $_POST['npmp_setup_size'] ) ? sanitize_key( wp_unslash( $_POST['npmp_setup_size'] ) ) : ''
					);
					npmp_setup_goals_save( $setup_answers );
				}

				// Save selected features
				$enabled = array(
					'members'     => isset( $_POST['npmp_feature_members'] ),
					'newsletters' => isset( $_POST['npmp_feature_newsletters'] ),
					'donations'   => isset( $_POST['npmp_feature_donations'] ),
					'calendar'    => isset( $_POST['npmp_feature_calendar'] ),
					'social'      => isset( $_POST['npmp_feature_social'] ),
				);

				// Ensure newsletter dependency
				if ( ! $enabled['members'] ) {
					$enabled['newsletters'] = false;
				}

				update_option( 'npmp_enabled_features', $enabled );
				update_option( 'npmp_setup_completed', true );
				delete_option( NPMP_SETUP_REDIRECT_FLAG );

				// The Get started list, and a page for each part ticked when
				// the owner left "Make the pages for me" on (npmp-getting-started.php).
				if ( function_exists( 'npmp_getting_started_turn_on' ) ) {
					npmp_getting_started_turn_on();
					if ( ! empty( $_POST['npmp_setup_make_pages'] ) ) {
						npmp_getting_started_make_pages( $enabled );
					}
				}

				// The newsletter opt-in below is unchecked by default and only
				// acts on a checkbox the site owner ticked themselves
				// (WordPress.org requires any data leaving the site to be
				// opt-in). The "Powered by" link is no longer offered here. It
				// is asked once after the first donation (npmp-credit-ask.php).
				// The result rides on the redirect so the welcome screen can
				// say whether the confirmation email is on its way.
				$optin_result = '';
				if ( isset( $_POST['npmp_setup_email_optin'] ) && isset( $_POST['npmp_setup_email'] ) ) {
					$wizard_email = sanitize_email( wp_unslash( $_POST['npmp_setup_email'] ) );
					if ( is_email( $wizard_email ) && function_exists( 'npmp_subscribe_to_newsletter' ) ) {
						$current_user = wp_get_current_user();
						$optin_result = npmp_subscribe_to_newsletter( $wizard_email, $current_user ? $current_user->display_name : '', $setup_answers['goals'], $setup_answers['role'] ) ? 'sent' : 'failed';
					} else {
						$optin_result = 'invalid';
					}
				}

				$done_url = admin_url( 'admin.php?page=npmp_main&setup_complete=1' );
				if ( '' !== $optin_result ) {
					$done_url = add_query_arg( 'npmp_optin', $optin_result, $done_url );
				}
				wp_safe_redirect( $done_url );
				exit;
			}
		}
	}
);

/**
 * Render the setup wizard
 */
function npmp_render_setup_wizard() {
	$version  = npmp_get_version();
	$features = wp_parse_args(
		(array) get_option( 'npmp_enabled_features', array() ),
		array(
			'members'     => true,
			'newsletters' => false,
			'donations'   => true,
			'calendar'    => false,
			'social'      => false,
		)
	);
	?>
	<div class="wrap">
		<style>
			.npmp-setup-wizard {
				max-width: 800px;
				margin: 50px auto;
				background: #fff;
				padding: 40px;
				border-radius: 8px;
				box-shadow: 0 1px 3px rgba(0,0,0,0.1);
			}
			.npmp-setup-wizard h1 {
				text-align: center;
				margin-bottom: 10px;
			}
			.npmp-setup-wizard .subtitle {
				text-align: center;
				font-size: 16px;
				color: #6b7280;
				margin-bottom: 40px;
			}
			.npmp-setup-wizard .feature-grid {
				display: grid;
				grid-template-columns: 1fr 1fr;
				gap: 20px;
				margin: 30px 0;
			}
			.npmp-setup-wizard .feature-card {
				border: 2px solid #6b7280;
				padding: 20px;
				border-radius: 8px;
				transition: all 0.2s;
			}
			.npmp-setup-wizard .feature-card:hover {
				border-color: #0f766e;
			}
			.npmp-setup-wizard .feature-card.selected {
				border-color: #0f766e;
				background-color: #ecfdf5;
			}
			.npmp-setup-wizard .npmp-wizard-step {
				margin: 0;
				padding: 0;
				border: 0;
			}
			.npmp-setup-wizard .npmp-wizard-step legend {
				padding: 0;
			}
			.npmp-setup-wizard .feature-card input[type="checkbox"],
			.npmp-setup-wizard .feature-card input[type="radio"] {
				margin-right: 10px;
			}
			.npmp-setup-wizard .feature-card__title {
				display: block;
				font-weight: 600;
				margin: 0 0 10px 0;
				font-size: 18px;
			}
			.npmp-setup-wizard .feature-card p {
				margin: 0;
				color: #6b7280;
			}
			.npmp-setup-wizard .button-primary {
				display: block;
				margin: 30px auto 0;
				padding: 12px 40px;
				height: auto;
				font-size: 16px;
			}
			.npmp-setup-wizard .npmp-setup-skip {
				text-align: center;
				margin: 16px 0 0;
			}
			/*
			 * The Pro note. It used to be an inline notice whose only link was
			 * the word "Learn more" in body text, and GA4 recorded no click on
			 * the setup_wizard campaign. Brand tint, own heading, and the link
			 * is a filled button (#0f766e, 5.5:1 on white). It deliberately
			 * stays a secondary .button so it does not compete with Complete
			 * Setup, which .npmp-setup-wizard .button-primary centers below.
			 */
			.npmp-setup-wizard .npmp-pro-note {
				margin: 30px 0;
				padding: 20px 24px;
				background: #ecfdf5;
				border: 1px solid #a7f3d0;
				border-left: 4px solid #10B981;
				border-radius: 8px;
			}
			.npmp-setup-wizard .npmp-pro-note h3 {
				margin: 0 0 8px;
				font-size: 16px;
				color: #111827;
			}
			.npmp-setup-wizard .npmp-pro-note p {
				margin: 0 0 16px;
				color: #1f2937;
			}
			.npmp-setup-wizard a.npmp-pro-note-link,
			.npmp-setup-wizard a.npmp-pro-note-link:visited {
				background: #0f766e;
				border-color: #0f766e;
				color: #fff;
				text-decoration: none;
			}
			.npmp-setup-wizard a.npmp-pro-note-link:hover,
			.npmp-setup-wizard a.npmp-pro-note-link:focus {
				background: #115e59;
				border-color: #115e59;
				color: #fff;
			}
			@media (max-width: 600px) {
				.npmp-setup-wizard {
					margin: 16px auto;
					padding: 20px 16px;
				}
				.npmp-setup-wizard .feature-grid {
					grid-template-columns: 1fr;
					gap: 12px;
					margin: 20px 0;
				}
				.npmp-setup-wizard .subtitle {
					margin-bottom: 24px;
				}
			}
			.npmp-version-badge {
				display: inline-block;
				background: #0f766e;
				color: #fff;
				padding: 4px 12px;
				border-radius: 12px;
				font-size: 12px;
				font-weight: 600;
				text-transform: uppercase;
			}
		</style>

		<div class="npmp-setup-wizard">
			<h1>
				<?php echo esc_html( sprintf( /* translators: %s: admin menu name, such as Nonprofit Manager or Club Manager. */ __( 'Welcome to %s', 'nonprofit-manager' ), npmp_label( 'app_name' ) ) ); ?>
				<?php if ( 'pro' === $version ) : ?>
					<span class="npmp-version-badge"><?php esc_html_e( 'Pro', 'nonprofit-manager' ); ?></span>
				<?php endif; ?>
			</h1>
			<p class="subtitle">
				<?php
				if ( 'pro' === $version ) {
					esc_html_e( 'Thanks for upgrading to Pro. You can set up your site in four steps.', 'nonprofit-manager' );
				} else {
					esc_html_e( 'You can set up your site in four steps. Each stays easy to change later.', 'nonprofit-manager' );
				}
				?>
			</p>

			<form method="post" id="npmp-setup-form">
				<?php wp_nonce_field( 'npmp_setup_wizard', 'npmp_setup_nonce' ); ?>
				<input type="hidden" name="npmp_setup_step" value="complete">

				<fieldset class="npmp-wizard-step npmp-setup-goals">
				<legend><h2><?php esc_html_e( 'Step 1: What do you want to do first?', 'nonprofit-manager' ); ?></h2></legend>
				<p><?php esc_html_e( 'Tick what matters most, and Nonprofit Manager puts those steps first on your Get started list. Every question here is optional.', 'nonprofit-manager' ); ?></p>
				<?php $npmp_saved_goals = function_exists( 'npmp_setup_goals' ) ? npmp_setup_goals() : array( 'goals' => array(), 'role' => '', 'size' => '' ); ?>
				<div class="feature-grid npmp-goal-grid">
					<?php foreach ( npmp_setup_goal_choices() as $goal_key => $goal ) : ?>
						<div class="feature-card<?php echo in_array( $goal_key, $npmp_saved_goals['goals'], true ) ? ' selected' : ''; ?>">
							<label>
								<span class="feature-card__title">
									<input type="checkbox" name="npmp_setup_goals[]" value="<?php echo esc_attr( $goal_key ); ?>" data-features="<?php echo esc_attr( implode( ' ', $goal['features'] ) ); ?>" <?php checked( in_array( $goal_key, $npmp_saved_goals['goals'], true ) ); ?> onchange="npmpPickGoal(this)">
									<?php echo esc_html( $goal['label'] ); ?>
								</span>
							</label>
						</div>
					<?php endforeach; ?>
				</div>
				<p class="npmp-setup-about">
					<label for="npmp-setup-role"><?php esc_html_e( 'Your role', 'nonprofit-manager' ); ?></label>
					<select id="npmp-setup-role" name="npmp_setup_role">
						<option value=""><?php esc_html_e( 'Skip', 'nonprofit-manager' ); ?></option>
						<?php foreach ( npmp_setup_role_choices() as $role_key => $role_label ) : ?>
							<option value="<?php echo esc_attr( $role_key ); ?>" <?php selected( $npmp_saved_goals['role'], $role_key ); ?>><?php echo esc_html( $role_label ); ?></option>
						<?php endforeach; ?>
					</select>
					<label for="npmp-setup-size"><?php esc_html_e( 'People on your list', 'nonprofit-manager' ); ?></label>
					<select id="npmp-setup-size" name="npmp_setup_size">
						<option value=""><?php esc_html_e( 'Skip', 'nonprofit-manager' ); ?></option>
						<?php foreach ( npmp_setup_size_choices() as $size_key => $size_label ) : ?>
							<option value="<?php echo esc_attr( $size_key ); ?>" <?php selected( $npmp_saved_goals['size'], $size_key ); ?>><?php echo esc_html( $size_label ); ?></option>
						<?php endforeach; ?>
					</select>
				</p>
				</fieldset>

				<fieldset class="npmp-wizard-step">
				<legend><h2><?php esc_html_e( 'Step 2: What kind of group do you run?', 'nonprofit-manager' ); ?></h2></legend>
				<p><?php esc_html_e( 'Pick the closest match, and you\'ll see words that fit your group, like Supporters instead of Donors. You can change it later in General Settings.', 'nonprofit-manager' ); ?></p>

				<div class="feature-grid npmp-org-type-grid">
					<?php
					$current_type = npmp_get_org_type();
					foreach ( npmp_org_types() as $type_slug => $type_label ) :
						$type_words = npmp_org_labels( $type_slug );
						?>
						<div class="feature-card<?php echo $current_type === $type_slug ? ' selected' : ''; ?>">
							<label>
								<span class="feature-card__title">
									<input type="radio" name="npmp_org_type" value="<?php echo esc_attr( $type_slug ); ?>" <?php checked( $current_type, $type_slug ); ?> onchange="npmpSelectOrgType(this)">
									<?php echo esc_html( $type_label ); ?>
								</span>
								<p>
									<?php
									echo esc_html(
										sprintf(
											/* translators: 1: word for donors, 2: word for donations, 3: word for membership levels. */
											__( '%1$s, %2$s, %3$s', 'nonprofit-manager' ),
											$type_words['donors'],
											$type_words['donations'],
											$type_words['levels']
										)
									);
									?>
								</p>
							</label>
						</div>
					<?php endforeach; ?>
				</div>
				</fieldset>

				<fieldset class="npmp-wizard-step">
				<legend><h2><?php esc_html_e( 'Step 3: Which parts do you want?', 'nonprofit-manager' ); ?></h2></legend>
				<p><?php esc_html_e( 'Tick the parts you\'ll use. You can turn any of them on or off later on the Overview screen.', 'nonprofit-manager' ); ?></p>

				<?php $npmp_feature_names = npmp_feature_names(); ?>
				<div class="feature-grid">
					<div class="feature-card<?php echo ! empty( $features['members'] ) ? ' selected' : ''; ?>">
						<label>
							<span class="feature-card__title">
								<input type="checkbox" name="npmp_feature_members" id="npmp_feature_members" <?php checked( ! empty( $features['members'] ) ); ?> onchange="npmpToggleFeatureCard(this)">
								<?php echo esc_html( $npmp_feature_names['members'] ); ?>
							</span>
							<p><?php esc_html_e( 'A contact list with membership levels, plus signup forms you can put on any page.', 'nonprofit-manager' ); ?></p>
						</label>
					</div>

					<div class="feature-card<?php echo ! empty( $features['newsletters'] ) ? ' selected' : ''; ?>">
						<label>
							<span class="feature-card__title">
								<input type="checkbox" name="npmp_feature_newsletters" id="npmp_feature_newsletters" <?php checked( ! empty( $features['newsletters'] ) ); ?> onchange="npmpToggleFeatureCard(this)">
								<?php echo esc_html( $npmp_feature_names['newsletters'] ); ?>
							</span>
							<p><?php esc_html_e( 'Send newsletters and one scheduled email per event to your members. Tick this box and you turn on Member Tracking, which these emails require.', 'nonprofit-manager' ); ?></p>
						</label>
					</div>

					<div class="feature-card<?php echo ! empty( $features['donations'] ) ? ' selected' : ''; ?>">
						<label>
							<span class="feature-card__title">
								<input type="checkbox" name="npmp_feature_donations" id="npmp_feature_donations" <?php checked( ! empty( $features['donations'] ) ); ?> onchange="npmpToggleFeatureCard(this)">
								<?php echo esc_html( $npmp_feature_names['donations'] ); ?>
							</span>
							<p><?php esc_html_e( 'Take gifts online through Stripe, PayPal, or Venmo. Stripe gifts land in your records.', 'nonprofit-manager' ); ?></p>
						</label>
					</div>

					<div class="feature-card<?php echo ! empty( $features['calendar'] ) ? ' selected' : ''; ?>">
						<label>
							<span class="feature-card__title">
								<input type="checkbox" name="npmp_feature_calendar" id="npmp_feature_calendar" <?php checked( ! empty( $features['calendar'] ) ); ?> onchange="npmpToggleFeatureCard(this)">
								<?php echo esc_html( $npmp_feature_names['calendar'] ); ?>
							</span>
							<p><?php esc_html_e( 'A public event calendar with an iCal feed and a print button.', 'nonprofit-manager' ); ?></p>
						</label>
					</div>

					<div class="feature-card<?php echo ! empty( $features['social'] ) ? ' selected' : ''; ?>">
						<label>
							<span class="feature-card__title">
								<input type="checkbox" name="npmp_feature_social" id="npmp_feature_social" <?php checked( ! empty( $features['social'] ) ); ?> onchange="npmpToggleFeatureCard(this)">
								<?php echo esc_html( $npmp_feature_names['social'] ); ?>
							</span>
							<p><?php esc_html_e( 'Share each new post and event to Facebook and X as you publish.', 'nonprofit-manager' ); ?></p>
						</label>
					</div>
				</div>

				</fieldset>

				<fieldset class="npmp-wizard-step">
				<legend><h2><?php esc_html_e( 'Step 4: Pages for your visitors', 'nonprofit-manager' ); ?></h2></legend>
				<p class="npmp-setup-pages">
					<label>
						<input type="checkbox" name="npmp_setup_make_pages" value="1" checked>
						<?php esc_html_e( 'Make the pages for me', 'nonprofit-manager' ); ?>
					</label>
					<br>
					<span class="description"><?php esc_html_e( 'Nonprofit Manager adds a Donate page, an Events Calendar page, and a Join page with your signup form, one for each part you ticked, and skips any you already have. Nonprofit Manager keeps the Donate page as a draft until you turn on a payment method.', 'nonprofit-manager' ); ?></span>
				</p>
				</fieldset>

				<?php if ( 'free' === $version ) : ?>
					<?php /* The only Pro offer a new install meets. Its link is the setup_wizard campaign in GA4. */ ?>
					<div class="npmp-pro-note">
						<h3><?php esc_html_e( 'Want more features?', 'nonprofit-manager' ); ?></h3>
						<p><?php esc_html_e( 'With Nonprofit Manager Pro, you also get groups, recurring gifts, dues billing, email automations, custom fields, and segments.', 'nonprofit-manager' ); ?></p>
						<a class="button npmp-pro-note-link" href="<?php echo esc_url( npmp_get_upgrade_url( 'setup_wizard' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'See Pro', 'nonprofit-manager' ); ?></a>
					</div>
				<?php endif; ?>

				<h2><?php esc_html_e( 'Want a hand with setup?', 'nonprofit-manager' ); ?></h2>
				<p class="npmp-setup-optin">
					<label>
						<input type="checkbox" name="npmp_setup_email_optin" value="1" onchange="document.getElementById('npmp-setup-email').disabled = !this.checked;">
						<?php esc_html_e( 'Email me a short setup guide for the goals I picked, plus Nonprofit Manager news.', 'nonprofit-manager' ); ?>
					</label>
					<br>
					<label for="npmp-setup-email" class="screen-reader-text"><?php esc_html_e( 'Email address for setup tips', 'nonprofit-manager' ); ?></label>
					<input
						type="email"
						id="npmp-setup-email"
						name="npmp_setup_email"
						value="<?php echo esc_attr( wp_get_current_user()->user_email ); ?>"
						disabled
						style="margin-top: 6px; max-width: 320px;"
					>
					<br>
					<span class="description">
						<?php esc_html_e( 'Off unless you tick the box. With the box ticked, Nonprofit Manager sends this address, the goals and role you picked, and your plugin version to nonprofitmanager.app (Rosenberg Digital LLC), and we add you to our email list. You get a confirmation email first, and you can unsubscribe from any email.', 'nonprofit-manager' ); ?>
						<a href="https://nonprofitmanager.app/privacy-policy/" target="_blank" rel="noopener"><?php esc_html_e( 'Privacy policy', 'nonprofit-manager' ); ?></a>
					</span>
				</p>

				<?php submit_button( __( 'Complete Setup', 'nonprofit-manager' ), 'primary', 'submit', false ); ?>
				<p class="npmp-setup-skip">
					<button type="submit" name="npmp_setup_skip" value="1" class="button-link" formnovalidate>
						<?php esc_html_e( 'Skip setup for now', 'nonprofit-manager' ); ?>
					</button>
					<br>
					<span class="description"><?php esc_html_e( 'Keeps the features you have now. You can change them any time on the Overview screen.', 'nonprofit-manager' ); ?></span>
				</p>
			</form>
		</div>

		<script>
		function npmpSelectOrgType(radio) {
			document.querySelectorAll('.npmp-org-type-grid .feature-card').forEach(function (card) {
				card.classList.remove('selected');
			});
			radio.closest('.feature-card').classList.add('selected');
		}
		// A goal ticks the parts it needs. Unticking a goal leaves the parts alone.
		function npmpPickGoal(box) {
			box.closest('.feature-card').classList.toggle('selected', box.checked);
			if (! box.checked) {
				return;
			}
			box.getAttribute('data-features').split(' ').forEach(function (name) {
				var part = document.getElementById('npmp_feature_' + name);
				if (part && ! part.checked) {
					part.checked = true;
					npmpToggleFeatureCard(part);
				}
			});
		}
		function npmpToggleFeatureCard(checkbox) {
			var card = checkbox.closest('.feature-card');
			if (checkbox.checked) {
				card.classList.add('selected');
			} else {
				card.classList.remove('selected');
			}
			// Newsletters need Member Tracking. Ticking Newsletters ticks
			// Member Tracking, and unticking Member Tracking unticks
			// Newsletters, so the saved result matches the screen.
			var members = document.getElementById('npmp_feature_members');
			var letters = document.getElementById('npmp_feature_newsletters');
			if (checkbox === letters && letters.checked && ! members.checked) {
				members.checked = true;
				npmpToggleFeatureCard(members);
			}
			if (checkbox === members && ! members.checked && letters.checked) {
				letters.checked = false;
				npmpToggleFeatureCard(letters);
			}
		}
		</script>
	</div>
	<?php
}
