<?php
/**
 * File path: includes/onboarding/class-tour.php
 *
 * Guided product tour engine for Nonprofit Manager.
 *
 * Drives a multi-step onboarding flow that overlays the WordPress admin
 * with a dark backdrop, highlights one element at a time via a spotlight
 * cutout, and shows a tooltip popover with copy + Next/Back/End buttons.
 *
 * Architecture:
 *
 *   - Step definitions live in `tour-data.php` (free) and Pro's
 *     `includes/onboarding/pro-tour-data.php`. Both go through the
 *     `npmp_tour_steps` filter so Pro can append.
 *   - Per-user state lives in user-meta `npmp_tour_progress` (a JSON
 *     blob: step, dismissed, completed, started_at).
 *   - The JS engine reads the localized step list, finds the step
 *     matching the current admin screen, and renders. Step navigation
 *     between admin pages uses `window.location` with a continuation
 *     param so the next page picks up where we left off.
 *   - A modal triggers on the first NPM admin pageview (never on the
 *     setup wizards, and not while a wizard redirect is pending). A
 *     dismissible banner shows on every NPM admin screen until the user
 *     completes or explicitly dismisses the tour.
 *
 * @package NonprofitManager
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/tour-data.php';

class NPMP_Tour {

	const META_KEY        = 'npmp_tour_progress';
	const SCRIPT_HANDLE   = 'npmp-tour';
	const STYLE_HANDLE    = 'npmp-tour';
	const REST_NAMESPACE  = 'npmp/v1';

	/**
	 * Boot the controller. Idempotent, safe to call multiple times.
	 */
	public static function init() {
		static $booted = false;
		if ( $booted ) {
			return;
		}
		$booted = true;

		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'admin_notices', array( __CLASS__, 'render_banner' ) );
		add_action( 'admin_footer', array( __CLASS__, 'render_modal_container' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'register_rest_routes' ) );

		// "Re-run setup tour" trigger via query arg (admin link).
		add_action(
			'admin_init',
			static function () {
				if ( ! current_user_can( 'manage_options' ) ) {
					return;
				}
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Idempotent UI reset, gated by manage_options.
				if ( isset( $_GET['npmp_tour_restart'] ) && '1' === $_GET['npmp_tour_restart'] ) {
					self::set_progress(
						array(
							'step'       => 0,
							'dismissed'  => false,
							'completed'  => false,
							'started_at' => time(),
						)
					);
					wp_safe_redirect( admin_url( 'admin.php?page=npmp_main' ) );
					exit;
				}
			}
		);
	}

	/**
	 * Current user's tour progress, with defaults applied.
	 *
	 * @return array
	 */
	public static function get_progress() {
		$raw = get_user_meta( get_current_user_id(), self::META_KEY, true );
		if ( ! is_array( $raw ) ) {
			$raw = array();
		}
		return wp_parse_args(
			$raw,
			array(
				'step'       => 0,
				'dismissed'  => false,
				'completed'  => false,
				'started_at' => 0,
			)
		);
	}

	/**
	 * Persist progress to user-meta. Caller is responsible for current_user check.
	 *
	 * @param array $progress
	 */
	public static function set_progress( $progress ) {
		$current = self::get_progress();
		$merged  = wp_parse_args( $progress, $current );

		// Defensive type coercion: never trust client JSON values.
		$merged['step']       = max( 0, (int) $merged['step'] );
		$merged['dismissed']  = (bool) $merged['dismissed'];
		$merged['completed']  = (bool) $merged['completed'];
		$merged['started_at'] = max( 0, (int) $merged['started_at'] );

		update_user_meta( get_current_user_id(), self::META_KEY, $merged );
	}

	/**
	 * Should the modal show on this request?
	 *
	 * Logic: NPM-admin page + tour not started + not dismissed + not completed.
	 *
	 * @return bool
	 */
	public static function should_show_modal() {
		if ( ! self::is_npmp_admin_screen() ) {
			return false;
		}
		// One onboarding surface at a time: a setup wizard goes first.
		if ( self::setup_wizard_pending() ) {
			return false;
		}
		// Then the Get started list on the Overview (npmp-getting-started.php).
		if ( self::getting_started_showing() ) {
			return false;
		}
		// Never over a Pro preview page, where the modal covered the page's
		// only Upgrade button (npmp-pro-feature-pages.php).
		if ( function_exists( 'npmp_pro_feature_page_slug' ) && '' !== npmp_pro_feature_page_slug() ) {
			return false;
		}
		$p = self::get_progress();
		return ( 0 === $p['step'] ) && ! $p['dismissed'] && ! $p['completed'] && ! $p['started_at'];
	}

	/**
	 * Should the dismissible banner show?
	 *
	 * Logic: NPM-admin page + tour incomplete + user hasn't dismissed.
	 *
	 * @return bool
	 */
	public static function should_show_banner() {
		if ( ! self::is_npmp_admin_screen() ) {
			return false;
		}
		$p = self::get_progress();
		if ( $p['completed'] || $p['dismissed'] ) {
			return false;
		}
		if ( self::getting_started_showing() ) {
			return false;
		}
		// If the modal would fire on this request, the banner is redundant.
		if ( self::should_show_modal() ) {
			return false;
		}
		return true;
	}

	/**
	 * The tour walks through settings screens, so it's for administrators.
	 * A Membership Manager would be sent to pages they can't open.
	 *
	 * @return bool
	 */
	public static function user_can_take_tour() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Test whether the current admin screen is one of ours.
	 *
	 * @return bool
	 */
	public static function is_npmp_admin_screen() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen ) {
			return false;
		}
		$is_block_editor = method_exists( $screen, 'is_block_editor' ) && $screen->is_block_editor();
		return self::screen_is_ours( (string) $screen->id, isset( $screen->base ) ? (string) $screen->base : '', $is_block_editor );
	}

	/**
	 * Whether the tour may show on a screen.
	 *
	 * Only the plugin's own admin.php?page= screens qualify. Those have a
	 * screen ID with "_page_" in it (toplevel_page_npmp_main,
	 * nonprofit-manager_page_npmp_general_settings). Post editors and post
	 * lists for npmp_event, npmp_newsletter and the rest carry "npmp" in
	 * their IDs too, and the modal used to cover the block editor there.
	 *
	 * @param string $id              Screen ID.
	 * @param string $base            Screen base ('post', 'edit', ...).
	 * @param bool   $is_block_editor Whether the screen runs the block editor.
	 * @return bool
	 */
	public static function screen_is_ours( $id, $base = '', $is_block_editor = false ) {
		$id = (string) $id;
		if ( $is_block_editor || in_array( (string) $base, array( 'post', 'edit', 'edit-tags', 'term' ), true ) ) {
			return false;
		}
		if ( self::is_setup_wizard_screen_id( $id ) ) {
			// The wizards are ours, but the tour has nothing to say there.
			return false;
		}
		return false !== strpos( $id, '_page_' ) && false !== strpos( $id, 'npmp' );
	}

	/**
	 * Whether a screen ID is the free or Pro setup wizard. Both are hidden
	 * pages, so their screen IDs are admin_page_<slug>.
	 *
	 * @param string $id Screen ID.
	 * @return bool
	 */
	public static function is_setup_wizard_screen_id( $id ) {
		$id = (string) $id;
		foreach ( array( 'npmp_setup_wizard', 'npmp_pro_setup_wizard' ) as $slug ) {
			if ( substr( $id, -strlen( '_page_' . $slug ) ) === '_page_' . $slug ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether the Get started list shows on the Overview. The tour holds its
	 * modal and banner until every step is done or the list is hidden.
	 *
	 * @return bool
	 */
	public static function getting_started_showing() {
		return function_exists( 'npmp_getting_started_should_show' ) && npmp_getting_started_should_show();
	}

	/**
	 * Whether a setup wizard redirect (free or Pro) is still waiting to
	 * happen. The tour holds its modal until the wizard is finished or
	 * skipped.
	 *
	 * @return bool
	 */
	public static function setup_wizard_pending() {
		if ( function_exists( 'npmp_setup_wizard_redirect_pending' ) && npmp_setup_wizard_redirect_pending() ) {
			return true;
		}
		// Pro's flag only counts while Pro's redirect is loaded (Pro active,
		// licensed, and new enough), or an idle flag would hold the tour back.
		return function_exists( 'npmp_pro_maybe_redirect_to_setup_wizard' )
			&& get_option( 'npmp_pro_setup_wizard_redirect', false )
			&& ! get_option( 'npmp_pro_setup_completed', false );
	}

	/**
	 * Compiled list of tour steps for the current user (Free + Pro merged
	 * via filter). Each step gets a `_resolved_skip` flag set if its
	 * `skip_if` predicate already returns true. The JS engine skips
	 * those without ever rendering them.
	 *
	 * @return array[]
	 */
	public static function get_steps() {
		$steps = npmp_tour_get_free_steps();
		/**
		 * Filter the tour step list. Pro hooks this to append its own
		 * steps. Themes can hook it to inject custom steps too.
		 *
		 * @param array $steps Ordered step array.
		 */
		$steps = apply_filters( 'npmp_tour_steps', $steps );

		// Pre-evaluate skip predicates so the JS engine doesn't need to.
		foreach ( $steps as $idx => $step ) {
			$steps[ $idx ]['_resolved_skip'] = ! empty( $step['skip_if'] )
				? (bool) call_user_func( array( __CLASS__, 'resolve_skip_predicate' ), $step['skip_if'] )
				: false;
		}

		return array_values( $steps );
	}

	/**
	 * Resolve a `skip_if` predicate. Three forms supported:
	 *   - string callable: 'my_function_name'
	 *   - 'option:KEY[.path]' -> skip if option is non-empty (dot-paths supported one level)
	 *   - 'usermeta:KEY'       -> skip if current-user meta is non-empty
	 *
	 * @param string $predicate
	 * @return bool
	 */
	private static function resolve_skip_predicate( $predicate ) {
		$predicate = (string) $predicate;
		if ( '' === $predicate ) {
			return false;
		}
		if ( strpos( $predicate, 'option:' ) === 0 ) {
			$path = substr( $predicate, strlen( 'option:' ) );
			$dot  = strpos( $path, '.' );
			if ( false !== $dot ) {
				$opt = get_option( substr( $path, 0, $dot ), '' );
				$sub = substr( $path, $dot + 1 );
				return is_array( $opt ) && ! empty( $opt[ $sub ] );
			}
			$opt = get_option( $path, '' );
			return ! empty( $opt );
		}
		if ( strpos( $predicate, 'usermeta:' ) === 0 ) {
			$key = substr( $predicate, strlen( 'usermeta:' ) );
			$val = get_user_meta( get_current_user_id(), $key, true );
			return ! empty( $val );
		}
		if ( is_callable( $predicate ) ) {
			return (bool) call_user_func( $predicate );
		}
		return false;
	}

	/**
	 * Enqueue the engine JS + CSS on the plugin's own admin.php?page= screens.
	 */
	public static function enqueue_assets( $hook_suffix ) {
		if ( ! self::user_can_take_tour() ) {
			return;
		}

		// Don't waste bytes on non-NPM admin pages.
		if ( ! self::is_npmp_admin_screen() ) {
			return;
		}

		$plugin_file = dirname( __DIR__, 2 ) . '/nonprofit-manager.php';
		$version     = '2026.05.8';
		if ( function_exists( 'get_file_data' ) ) {
			$data = get_file_data( $plugin_file, array( 'Version' => 'Version' ) );
			if ( ! empty( $data['Version'] ) ) {
				$version = $data['Version'];
			}
		}

		$base_url = plugins_url( '', $plugin_file );

		wp_enqueue_style(
			self::STYLE_HANDLE,
			$base_url . '/assets/css/tour.css',
			array(),
			$version
		);

		wp_enqueue_script(
			self::SCRIPT_HANDLE,
			$base_url . '/assets/js/tour.js',
			array( 'wp-api-fetch' ),
			$version,
			true
		);

		wp_localize_script(
			self::SCRIPT_HANDLE,
			'npmpTour',
			array(
				'steps'       => self::get_steps(),
				'progress'    => self::get_progress(),
				'showModal'   => self::should_show_modal(),
				'showBanner'  => self::should_show_banner(),
				'restRoot'    => esc_url_raw( rest_url( self::REST_NAMESPACE . '/tour' ) ),
				'restNonce'   => wp_create_nonce( 'wp_rest' ),
				'adminUrl'    => admin_url(),
				'currentScreen' => ( function_exists( 'get_current_screen' ) && get_current_screen() ) ? get_current_screen()->id : '',
				'restartUrl'  => admin_url( 'admin.php?page=npmp_main&npmp_tour_restart=1' ),
				'i18n'        => array(
					'next'      => __( 'Next', 'nonprofit-manager' ),
					'back'      => __( 'Back', 'nonprofit-manager' ),
					'end'       => __( 'End tour', 'nonprofit-manager' ),
					'skip'      => __( 'Skip', 'nonprofit-manager' ),
					'start'     => __( 'Start the tour', 'nonprofit-manager' ),
					'dismiss'   => __( 'Not right now', 'nonprofit-manager' ),
					'rerun'     => __( 'Rerun the setup tour', 'nonprofit-manager' ),
					'ok'        => __( 'OK', 'nonprofit-manager' ),
					/* translators: 1: current step number, 2: total steps. */
					'stepLabel' => __( 'Step %1$d of %2$d', 'nonprofit-manager' ),
					/* translators: %s: the plugin's menu name, such as Nonprofit Manager or Club Manager. */
					'modalTitle'   => sprintf( __( 'Welcome to %s', 'nonprofit-manager' ), function_exists( 'npmp_label' ) ? npmp_label( 'app_name' ) : __( 'Nonprofit Manager', 'nonprofit-manager' ) ),
					'modalBody'    => __( 'A three-minute tour shows you how to set up your organization and email, and where everything lives. You can leave it at any step.', 'nonprofit-manager' ),
					'bannerTitle'  => self::banner_title(),
					'bannerBody'   => self::banner_body(),
					'finishedTitle' => __( "You're set up", 'nonprofit-manager' ),
					'finishedBody'  => __( 'You can rerun the tour any time from the Overview screen.', 'nonprofit-manager' ),
				),
			)
		);
	}

	/**
	 * Banner heading, shared by the PHP banner and the JS strings.
	 *
	 * @return string
	 */
	public static function banner_title() {
		$app = function_exists( 'npmp_label' ) ? npmp_label( 'app_name' ) : __( 'Nonprofit Manager', 'nonprofit-manager' );
		/* translators: %s: the plugin's menu name, such as Nonprofit Manager or Club Manager. */
		return sprintf( __( 'Set up %s', 'nonprofit-manager' ), $app );
	}

	/**
	 * Banner text, shared by the PHP banner and the JS strings.
	 *
	 * @return string
	 */
	public static function banner_body() {
		return __( 'A short tour walks you through your organization details, email delivery, and where everything lives.', 'nonprofit-manager' );
	}

	/**
	 * Render the dismissible banner. Appears on every NPM admin screen
	 * until the user completes or explicitly dismisses.
	 */
	public static function render_banner() {
		if ( ! self::user_can_take_tour() || ! self::should_show_banner() ) {
			return;
		}
		?>
		<div class="notice notice-info npmp-tour-banner">
			<span class="npmp-tour-banner__icon" aria-hidden="true">🎯</span>
			<div class="npmp-tour-banner__text">
				<p class="npmp-tour-banner__title"><strong><?php echo esc_html( self::banner_title() ); ?></strong></p>
				<p class="npmp-tour-banner__body"><?php echo esc_html( self::banner_body() ); ?></p>
			</div>
			<button type="button" class="button button-primary npmp-tour-banner__start" data-npmp-tour-action="start"><?php esc_html_e( 'Start the tour', 'nonprofit-manager' ); ?></button>
			<button type="button" class="button-link npmp-tour-banner__dismiss" data-npmp-tour-action="dismiss-banner" aria-label="<?php esc_attr_e( 'Dismiss banner', 'nonprofit-manager' ); ?>"><span aria-hidden="true">&times;</span></button>
		</div>
		<?php
	}

	/**
	 * Empty container the JS mounts the modal + overlay into.
	 */
	public static function render_modal_container() {
		if ( ! self::user_can_take_tour() ) {
			return;
		}
		if ( ! self::is_npmp_admin_screen() ) {
			return;
		}
		echo '<div id="npmp-tour-root" aria-live="polite"></div>';
	}

	/**
	 * REST: GET /npmp/v1/tour, POST /npmp/v1/tour (state save).
	 */
	public static function register_rest_routes() {
		register_rest_route(
			self::REST_NAMESPACE,
			'/tour',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( __CLASS__, 'rest_get_progress' ),
					'permission_callback' => array( __CLASS__, 'rest_permission_check' ),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, 'rest_set_progress' ),
					'permission_callback' => array( __CLASS__, 'rest_permission_check' ),
					'args'                => array(
						'step'      => array( 'type' => 'integer' ),
						'dismissed' => array( 'type' => 'boolean' ),
						'completed' => array( 'type' => 'boolean' ),
					),
				),
			)
		);
	}

	public static function rest_permission_check() {
		return current_user_can( 'edit_posts' );
	}

	public static function rest_get_progress() {
		return rest_ensure_response( self::get_progress() );
	}

	public static function rest_set_progress( WP_REST_Request $request ) {
		$incoming = array();
		foreach ( array( 'step', 'dismissed', 'completed', 'started_at' ) as $key ) {
			$val = $request->get_param( $key );
			if ( null !== $val ) {
				$incoming[ $key ] = $val;
			}
		}
		// If `started_at` is not provided but step > 0 and was 0, stamp it.
		$current = self::get_progress();
		if ( ! isset( $incoming['started_at'] ) && isset( $incoming['step'] ) && (int) $incoming['step'] > 0 && empty( $current['started_at'] ) ) {
			$incoming['started_at'] = time();
		}

		self::set_progress( $incoming );
		return rest_ensure_response( self::get_progress() );
	}
}

NPMP_Tour::init();
