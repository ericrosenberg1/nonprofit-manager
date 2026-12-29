<?php
/**
 * The PayPal API with no secret saved (Eric's rule, 2026-12-29).
 *
 * - The PayPal email button needs no secret, so a site that uses it keeps it.
 * - With the PayPal API on and no secret for the mode in use, donors see no
 *   PayPal API button, administrators see a missing-secret error, and the
 *   logger refuses a posted order, so nobody can record an unchecked gift.
 *
 * Runs the real form, notice, logger, and verifier code with WordPress stubbed.
 *
 * Run: php tests/test-paypal-missing-secret.php
 */

require_once __DIR__ . '/bootstrap.php';

/** Stands in for wp_send_json_*(), which exits. */
class Npmp_Test_Json_Exit extends Error {
	public $success;
	public function __construct( $success ) {
		parent::__construct( 'json exit' );
		$this->success = $success;
	}
}
class WP_Error {
	private $code;
	public function __construct( $code = '', $message = '' ) { $this->code = $code; }
	public function get_error_code() { return $this->code; }
}
/** Counts what the logger writes. */
class NPMP_Donation_Manager {
	public static $rows = 0;
	public static function get_instance() { return new self(); }
	public function find_by_transaction_id( $txn ) { return 0; }
	public function log_donation( $data, &$created = null ) { $created = true; return ++self::$rows; }
	public function log_payment_verification( $data ) {}
}

$GLOBALS['t_options'] = array();
$GLOBALS['t_pro']     = true;
$GLOBALS['t_admin']   = true;
$GLOBALS['t_screen']  = 'dashboard';
$GLOBALS['t_scripts'] = array();
$GLOBALS['t_http']    = 0;
$GLOBALS['t_emails']  = 0;

function get_option( $key, $default = false ) { return array_key_exists( $key, $GLOBALS['t_options'] ) ? $GLOBALS['t_options'][ $key ] : $default; }
function apply_filters( $tag, $value, ...$args ) { return $value; }
function is_wp_error( $v ) { return $v instanceof WP_Error; }
function sanitize_text_field( $v ) { return trim( (string) $v ); }
function sanitize_email( $v ) { return trim( (string) $v ); }
function is_email( $v ) { return false !== filter_var( $v, FILTER_VALIDATE_EMAIL ); }
function wp_unslash( $v ) { return $v; }
function wp_verify_nonce( $nonce, $action ) { return 'good' === $nonce; }
function wp_create_nonce( $action ) { return 'good'; }
function wp_json_encode( $v ) { return json_encode( $v ); }
function wp_kses_post( $v ) { return $v; }
function esc_attr( $v ) { return htmlspecialchars( (string) $v, ENT_QUOTES, 'UTF-8' ); }
function esc_url( $v ) { return $v; }
function esc_js( $v ) { return addslashes( (string) $v ); }
function esc_html_e( $v, $domain = null ) { echo htmlspecialchars( (string) $v, ENT_QUOTES, 'UTF-8' ); }
function plugins_url( $path = '', $file = '' ) { return 'https://example.org/wp-content/plugins/' . $path; }
function admin_url( $path = '' ) { return 'https://example.org/wp-admin/' . $path; }
function wp_enqueue_script( $handle, $src = '', ...$rest ) { $GLOBALS['t_scripts'][] = $src; }
function current_user_can( $cap ) { return $GLOBALS['t_admin'] && 'manage_options' === $cap; }
function get_current_screen() { return (object) array( 'id' => $GLOBALS['t_screen'] ); }
function date_i18n( $format ) { return '2026-12-29'; }
function wp_send_json_success( $data = null ) { throw new Npmp_Test_Json_Exit( true ); }
function wp_send_json_error( $data = null ) { throw new Npmp_Test_Json_Exit( false ); }
function wp_remote_post( $url, $args = array() ) { $GLOBALS['t_http']++; return new WP_Error( 'http_request_failed' ); }
function npmp_is_pro() { return $GLOBALS['t_pro']; }
function npmp_label( $key ) { return 'donation'; }
function npmp_payment_debug_log( $msg ) {}
function npmp_send_thank_you_email( $args ) { $GLOBALS['t_emails']++; return true; }
function npmp_add_donor_to_membership( $email, $name ) {}
function npmp_donation_prefill() { return array( 'name' => '', 'email' => '' ); }
function npmp_get_donation_form_options() { return array( 'title' => 'Give', 'intro' => '', 'amount_lbl' => 'Amount', 'email_lbl' => 'Email', 'btn_lbl' => 'Give' ); }
function npmp_donation_form_attribution() { return ''; }
if ( ! function_exists( 'esc_html' ) ) {
	function esc_html( $v ) { return htmlspecialchars( (string) $v, ENT_QUOTES, 'UTF-8' ); }
}
if ( ! function_exists( 'esc_html__' ) ) {
	function esc_html__( $v, $domain = null ) { return esc_html( $v ); }
}

require_once __DIR__ . '/../includes/npmp-currency.php';
require_once __DIR__ . '/../includes/payments/npmp-gateway-rules.php';

// Take the functions out of files that need WordPress to load.
foreach ( array(
	'includes/payments/npmp-payment-gateways.php' => array( 'npmp_render_gateway_donation_form', 'npmp_render_multi_gateway_donation_form', 'npmp_render_paypal_link_form', 'npmp_render_paypal_api_form', 'npmp_paypal_purchase_unit', 'npmp_paypal_purchase_unit_js', 'npmp_get_enabled_frequencies', 'npmp_has_multiple_frequencies', 'npmp_ajax_log_donation', 'npmp_paypal_recorded_amount', 'npmp_paypal_verify_order', 'npmp_paypal_verification_admin_notice' ),
	'includes/npmp-payments-settings.php'         => array( 'npmp_payment_setup_gaps', 'npmp_donation_form_admin_setup_link', 'npmp_render_donation_form' ),
) as $file => $functions ) {
	$src = file_get_contents( __DIR__ . '/../' . $file );
	foreach ( $functions as $fn ) {
		$start = strpos( $src, "function {$fn}(" );
		$end   = strpos( $src, "\n}", $start ) + 2;
		eval( substr( $src, $start, $end - $start ) ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- Test harness: extracting the functions rather than booting WordPress.
	}
}

function site( array $gateways, array $options = array() ) {
	$GLOBALS['t_options'] = $options + array(
		'npmp_enabled_payment_gateways' => $gateways,
		'npmp_paypal_email'             => 'giving@example.org',
		'npmp_paypal_mode'              => 'live',
		'npmp_paypal_live_client_id'    => 'LIVECLIENT',
		'npmp_paypal_sandbox_client_id' => 'SANDCLIENT',
	);
	$GLOBALS['t_scripts'] = array();
}
/** What a donor sees: the email button, the PayPal API button box, and PayPal's script. */
function donor_sees() {
	$html = npmp_render_donation_form();
	return array(
		'email' => false !== strpos( $html, 'giving@example.org' ),
		'api'   => false !== strpos( $html, 'id="paypal-button-container' ) || false !== strpos( $html, 'paypal.Buttons' ),
		'sdk'   => array() !== $GLOBALS['t_scripts'],
	);
}
function notice() {
	ob_start();
	npmp_paypal_verification_admin_notice();
	return ob_get_clean();
}
/** Post an order straight to the endpoint, as someone skipping the button would. */
function post_order() {
	$_POST = array( 'nonce' => 'good', 'gateway' => 'paypal_api', 'email' => 'donor@example.com', 'amount' => '25', 'transaction_id' => '5O190127TN364715T' );
	NPMP_Donation_Manager::$rows = 0;
	$GLOBALS['t_emails']         = 0;
	$GLOBALS['t_http']           = 0;
	try {
		npmp_ajax_log_donation();
	} catch ( Npmp_Test_Json_Exit $e ) {
		return array( $e->success, NPMP_Donation_Manager::$rows, $GLOBALS['t_emails'] );
	}
	return null;
}
$email_only = array( 'email' => true, 'api' => false, 'sdk' => false );
$nothing    = array( 'email' => false, 'api' => false, 'sdk' => false );
$secret     = array( 'npmp_paypal_live_secret' => 'livesecret' );

echo "\n== 1. PayPal email only ==\n";
foreach ( array( true, false ) as $pro ) {
	$GLOBALS['t_pro'] = $pro;
	$who              = $pro ? 'Pro' : 'free';
	site( array( 'paypal_link' ) );
	check( "$who: the email button works with no secret", $email_only, donor_sees() );
	check( "$who: no notice", '', notice() );
	check( "$who: no gap in Payment Settings", array(), npmp_payment_setup_gaps( array( 'paypal_link' ), $pro ) );
	check( "$who: a posted order records and emails nothing", array( false, 0, 0 ), post_order() );
}
$GLOBALS['t_pro'] = true;

echo "\n== 2. PayPal API with no secret ==\n";
site( array( 'paypal_api' ) );
check( 'no button and no PayPal script', $nothing, donor_sees() );
check( 'the form says donations are not set up', true, false !== strpos( npmp_render_donation_form(), 'not set up yet' ) );
check( 'the single PayPal API form shows no button either', false, strpos( npmp_render_gateway_donation_form( 'paypal_api' ), 'paypal.Buttons' ) );
check( 'the Dashboard shows a missing-secret error', true, false !== strpos( notice(), 'notice-error' ) && false !== strpos( notice(), 'secret is missing' ) );
check( 'Payment Settings lists the gap', true, 1 === count( npmp_payment_setup_gaps( array( 'paypal_api' ), true ) ) );
check( 'a posted order records and emails nothing', array( false, 0, 0 ), post_order() );
check( 'and we never call PayPal', 0, $GLOBALS['t_http'] );

$GLOBALS['t_screen'] = 'donations_page_npmp_payment_settings';
check( 'Payment Settings gets no second copy of the notice', '', notice() );
$GLOBALS['t_screen'] = 'dashboard';
$GLOBALS['t_admin']  = false;
check( 'nobody but an administrator sees the notice', '', notice() );
$GLOBALS['t_admin'] = true;
$GLOBALS['t_pro']   = false;
check( 'no notice with Pro off', '', notice() );
$GLOBALS['t_pro'] = true;

site( array( 'paypal_api' ), array( 'npmp_paypal_live_secret' => '  ' ) );
check( 'a blank secret counts as missing', array( $nothing, array( false, 0, 0 ) ), array( donor_sees(), post_order() ) );
site( array(), array( 'npmp_payment_gateway' => 'paypal_api' ) );
check( 'the old single-gateway option follows the same rule', array( $nothing, true ), array( donor_sees(), '' !== notice() ) );

echo "\n== 3. Both on, no secret ==\n";
site( array( 'paypal_link', 'paypal_api' ) );
check( 'the email button stays and the API button goes', $email_only, donor_sees() );
check( 'the multi-method form drops the API button by itself', false, strpos( npmp_render_multi_gateway_donation_form( array( 'paypal_link', 'paypal_api' ) ), 'paypal.Buttons' ) );
check( 'the administrator still sees the error', true, '' !== notice() );

echo "\n== 4. The secret for the mode in use ==\n";
site( array( 'paypal_api' ), $secret );
check( 'live secret saved: the button shows', array( 'email' => false, 'api' => true, 'sdk' => true ), donor_sees() );
check( 'and the notice goes', '', notice() );
check( 'and Payment Settings lists no gap', array(), npmp_payment_setup_gaps( array( 'paypal_api' ), true ) );
post_order();
check( 'and we ask PayPal about a posted order', 1, $GLOBALS['t_http'] );
site( array( 'paypal_link', 'paypal_api' ), $secret );
check( 'both buttons show together', array( 'email' => true, 'api' => true, 'sdk' => true ), donor_sees() );
site( array( 'paypal_api' ), $secret + array( 'npmp_paypal_mode' => 'sandbox' ) );
check( 'a live secret does not cover sandbox mode', array( $nothing, true ), array( donor_sees(), '' !== notice() ) );

printf( "\n%d passed, %d failed\n", $pass, $fail );
exit( $fail > 0 ? 1 : 0 );
