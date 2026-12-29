<?php
/**
 * File path: includes/payments/npmp-gateway-rules.php
 *
 * Which donation gateways a site can switch on.
 *
 * One-time gifts are free on every site: the PayPal donation link, the Venmo
 * link, the site owner's own payment links, and Stripe card checkout. Pro adds the PayPal API (Smart Buttons) and
 * recurring gifts. Stripe was free in 2.0.0, locked behind Pro in 2.0.1 while
 * the WordPress.org listing kept calling it free, and freed again in
 * 2026.09.19. tests/test-gateway-rules.php pins the split.
 *
 * @package NonprofitManager
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'npmp_allowed_gateways' ) ) {
	/**
	 * Gateway slugs this site may enable.
	 *
	 * @param bool $is_pro Whether Nonprofit Manager Pro is active.
	 * @return string[]
	 */
	function npmp_allowed_gateways( $is_pro ) {
		$free = array( 'paypal_link', 'venmo_link', 'payment_link', 'stripe' );
		return $is_pro ? array_merge( $free, array( 'paypal_api' ) ) : $free;
	}
}

if ( ! function_exists( 'npmp_paypal_api_secret_saved' ) ) {
	/**
	 * Whether the PayPal API secret for the mode in use (live or sandbox) is saved.
	 *
	 * Without it we can't ask PayPal about an order, so we show no PayPal API
	 * button and record no gift from one. The PayPal email button
	 * (paypal_link) never needs a secret.
	 *
	 * @return bool
	 */
	function npmp_paypal_api_secret_saved() {
		$option = 'sandbox' === get_option( 'npmp_paypal_mode', 'live' ) ? 'npmp_paypal_sandbox_secret' : 'npmp_paypal_live_secret';
		return '' !== trim( (string) get_option( $option, '' ) );
	}
}

if ( ! function_exists( 'npmp_drop_unverifiable_gateways' ) ) {
	/**
	 * The gateways a donor may see: the PayPal API drops out while its secret
	 * is missing. Every other gateway stays, in the same order.
	 *
	 * @param mixed $gateways Enabled gateway slugs.
	 * @return string[]
	 */
	function npmp_drop_unverifiable_gateways( $gateways ) {
		$gateways = is_array( $gateways ) ? $gateways : array();
		if ( in_array( 'paypal_api', $gateways, true ) && ! npmp_paypal_api_secret_saved() ) {
			$gateways = array_diff( $gateways, array( 'paypal_api' ) );
		}
		return array_values( $gateways );
	}
}
