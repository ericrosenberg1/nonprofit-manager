<?php
/**
 * File path: includes/npmp-deactivation-form.php
 *
 * Optional "why are you deactivating?" form on the Plugins screen.
 *
 * A click on Nonprofit Manager's Deactivate link opens a small dialog with six
 * reasons. "Skip and deactivate" sends nothing. Only "Send and deactivate"
 * posts, from the owner's browser, to NPMP_DEACTIVATION_URL (the site repo's
 * wordpress/mu-plugins/npm-deactivation.php): the reason, the owner's note
 * (500 characters at most), the plugin, WordPress, and PHP versions, and the
 * setup goals the site saved. Never an email, site address, user name, or
 * anything from the IP. We follow wordpress.org guideline 7 that way: we send
 * nothing until the owner clicks Send, and we say in one sentence what we
 * send and where.
 *
 * In assets/js/npmp-deactivation.js we post with navigator.sendBeacon (fetch
 * with keepalive and a 2-second cap where sendBeacon is missing) and go on to
 * the Deactivate link every time. Without JavaScript, or in a browser without
 * <dialog>, the owner deactivates through the plain link as before.
 *
 * @package NonprofitManager
 */

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'NPMP_DEACTIVATION_URL' ) ) {
	define( 'NPMP_DEACTIVATION_URL', 'https://nonprofitmanager.app/wp-json/npm/v1/deactivation' );
}
if ( ! defined( 'NPMP_DEACTIVATION_PRIVACY_URL' ) ) {
	define( 'NPMP_DEACTIVATION_PRIVACY_URL', 'https://nonprofitmanager.app/privacy-policy/' );
}

if ( ! function_exists( 'npmp_deactivation_form_applies' ) ) {
	/**
	 * Load the form only on the Plugins screen, and only for someone who can
	 * deactivate plugins.
	 *
	 * @param string $hook_suffix Admin hook suffix from admin_enqueue_scripts.
	 * @return bool
	 */
	function npmp_deactivation_form_applies( $hook_suffix ) {
		return 'plugins.php' === (string) $hook_suffix && current_user_can( 'activate_plugins' );
	}
}

if ( ! function_exists( 'npmp_deactivation_reasons' ) ) {
	/**
	 * The reasons, in order. Keys match the site route's list. A reason with
	 * a prompt shows a text box when picked.
	 *
	 * @return array key => array( label, prompt ).
	 */
	function npmp_deactivation_reasons() {
		return array(
			'short_time'      => array( __( 'I only needed it for a short time', 'nonprofit-manager' ), '' ),
			'setup'           => array( __( 'I couldn\'t get it set up', 'nonprofit-manager' ), '' ),
			'missing_feature' => array( __( 'It\'s missing a feature I need', 'nonprofit-manager' ), __( 'Which feature do you need?', 'nonprofit-manager' ) ),
			'better_plugin'   => array( __( 'I found a better plugin', 'nonprofit-manager' ), __( 'Which plugin?', 'nonprofit-manager' ) ),
			'broke_site'      => array( __( 'It broke my site or conflicts with another plugin', 'nonprofit-manager' ), __( 'What broke? Name the other plugin if you know its name.', 'nonprofit-manager' ) ),
			'other'           => array( __( 'Other', 'nonprofit-manager' ), __( 'Tell us more.', 'nonprofit-manager' ) ),
		);
	}
}

if ( ! function_exists( 'npmp_deactivation_payload' ) ) {
	/**
	 * Everything Send adds to the owner's answer: three version numbers and
	 * the saved setup goals. Nothing that names the site or a person.
	 *
	 * @return array plugin_version, wp_version, php_version, goals (comma list).
	 */
	function npmp_deactivation_payload() {
		$goals = array();
		if ( function_exists( 'npmp_setup_goals' ) ) {
			$saved = npmp_setup_goals();
			$goals = isset( $saved['goals'] ) ? (array) $saved['goals'] : array();
		}
		return array(
			'plugin_version' => function_exists( 'npmp_get_free_version' ) ? (string) npmp_get_free_version() : '',
			'wp_version'     => (string) get_bloginfo( 'version' ),
			'php_version'    => PHP_VERSION,
			'goals'          => implode( ',', array_map( 'sanitize_key', $goals ) ),
		);
	}
}

add_action(
	'admin_enqueue_scripts',
	static function ( $hook_suffix ) {
		if ( ! npmp_deactivation_form_applies( $hook_suffix ) ) {
			return;
		}
		$base = dirname( __DIR__ ) . '/nonprofit-manager.php';
		$js   = dirname( __DIR__ ) . '/assets/js/npmp-deactivation.js';
		npmp_admin_enqueue_css( 'npmp-deactivation', 'assets/css/npmp-deactivation.css' );
		wp_enqueue_script(
			'npmp-deactivation',
			plugins_url( 'assets/js/npmp-deactivation.js', $base ),
			array(),
			file_exists( $js ) ? (string) filemtime( $js ) : '1',
			true
		);
		wp_localize_script(
			'npmp-deactivation',
			'npmpDeactivation',
			array(
				'url'      => NPMP_DEACTIVATION_URL,
				'plugin'   => plugin_basename( $base ),
				'payload'  => npmp_deactivation_payload(),
				'maxChars' => 500,
			)
		);
	}
);

add_action(
	'admin_footer',
	static function () {
		if ( ! function_exists( 'wp_script_is' ) || ! wp_script_is( 'npmp-deactivation', 'enqueued' ) || ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		?>
		<dialog id="npmp-deactivation" class="npmp-deactivation" aria-labelledby="npmp-deactivation-title" aria-describedby="npmp-deactivation-intro">
			<form method="dialog" class="npmp-deactivation__form">
				<h2 id="npmp-deactivation-title"><?php esc_html_e( 'Why are you deactivating Nonprofit Manager?', 'nonprofit-manager' ); ?></h2>
				<p id="npmp-deactivation-intro"><?php esc_html_e( 'This is optional. You help us pick the next fix.', 'nonprofit-manager' ); ?></p>
				<fieldset>
					<legend class="screen-reader-text"><?php esc_html_e( 'Reason', 'nonprofit-manager' ); ?></legend>
					<?php foreach ( npmp_deactivation_reasons() as $key => $reason ) : ?>
						<div class="npmp-deactivation__reason">
							<label>
								<input type="radio" name="npmp_deactivation_reason" value="<?php echo esc_attr( $key ); ?>">
								<?php echo esc_html( $reason[0] ); ?>
							</label>
							<?php if ( '' !== $reason[1] ) : ?>
								<div class="npmp-deactivation__details" hidden>
									<label for="npmp-deactivation-details-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $reason[1] ); ?></label>
									<textarea id="npmp-deactivation-details-<?php echo esc_attr( $key ); ?>" rows="2" maxlength="500"></textarea>
								</div>
							<?php endif; ?>
						</div>
					<?php endforeach; ?>
				</fieldset>
				<p class="npmp-deactivation__fine">
					<?php esc_html_e( 'If you click Send, you share your answer, your note, your Nonprofit Manager, WordPress, and PHP versions, and your setup goals with nonprofitmanager.app, never your email, site address, or name.', 'nonprofit-manager' ); ?>
					<a href="<?php echo esc_url( NPMP_DEACTIVATION_PRIVACY_URL ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Privacy policy', 'nonprofit-manager' ); ?></a>
				</p>
				<div class="npmp-deactivation__buttons">
					<button type="button" class="button button-primary" data-npmp-deactivation="send" disabled><?php esc_html_e( 'Send and deactivate', 'nonprofit-manager' ); ?></button>
					<button type="button" class="button" data-npmp-deactivation="skip"><?php esc_html_e( 'Skip and deactivate', 'nonprofit-manager' ); ?></button>
					<button type="button" class="button-link npmp-deactivation__cancel" data-npmp-deactivation="cancel"><?php esc_html_e( 'Cancel', 'nonprofit-manager' ); ?></button>
				</div>
			</form>
		</dialog>
		<?php
	}
);
