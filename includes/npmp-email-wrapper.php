<?php
/**
 * File path: includes/npmp-email-wrapper.php
 *
 * The email frame for post notifications, event notifications, and the
 * weekly digest (handoff decision 194d, since the release after 2026.12.4).
 *
 * The frame goes around the email those three senders build and never into
 * it: the body, footer included, comes out byte for byte what the sender
 * built. The one exception is our own "Powered by" line, which takes
 * #6b7280 inside the frame (4.83:1 on the white card, #8a8a8a read 3.45:1).
 *
 * The frame carries no Nonprofit Manager logo or color. It uses neutral grays
 * and, when the owner saved a Button color of their own (Membership Settings,
 * option npmp_forms_accent), a strip in that color across the top of the card.
 * Its dark rules paint only the frame's own classes, so the owner's content
 * keeps its colors on a white card in dark mode.
 *
 * Option npmp_email_wrapper turns it on (Newsletter Settings, "Email frame").
 * Sites that ran the plugin before this release start with it off, and a new
 * install starts with it on (npmp_maybe_set_email_wrapper_default()). Filter
 * npmp_email_wrapper_enabled overrides the option per email.
 *
 * Unit tests/test-email-wrapper.php.
 *
 * @package NonprofitManager
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'npmp_email_wrapper_enabled' ) ) {
	/**
	 * Whether to put the frame around one kind of email.
	 *
	 * @param string $context 'post', 'event', or 'digest'.
	 * @return bool
	 */
	function npmp_email_wrapper_enabled( $context = '' ) {
		$enabled = (bool) get_option( 'npmp_email_wrapper', false );

		/**
		 * Turn the email frame on or off for post notifications, event
		 * notifications, and the weekly digest.
		 *
		 * @param bool   $enabled The Newsletter Settings choice (option npmp_email_wrapper).
		 * @param string $context 'post', 'event', or 'digest'.
		 */
		return (bool) apply_filters( 'npmp_email_wrapper_enabled', $enabled, (string) $context );
	}
}

if ( ! function_exists( 'npmp_maybe_set_email_wrapper_default' ) ) {
	/**
	 * Save the frame's starting value once: off on a site that ran the plugin
	 * before, on for a new install.
	 *
	 * Runs from activation (before activation writes the options that mark a
	 * configured site) and on every load until the option has a row. An owner's
	 * own choice is a row, so this never changes it.
	 *
	 * @return void
	 */
	function npmp_maybe_set_email_wrapper_default() {
		if ( false !== get_option( 'npmp_email_wrapper', false ) ) {
			return;
		}
		$existing = function_exists( 'npmp_site_was_configured_before' ) && npmp_site_was_configured_before();
		add_option( 'npmp_email_wrapper', $existing ? 0 : 1 );
	}
}
if ( function_exists( 'add_action' ) ) {
	add_action( 'plugins_loaded', 'npmp_maybe_set_email_wrapper_default', 20 );
}

if ( ! function_exists( 'npmp_email_wrapper_accent' ) ) {
	/**
	 * The owner's own accent for the strip at the top of the card, or ''.
	 *
	 * Only a Button color the owner saved counts. The default teal is ours,
	 * so a site that never picked a color gets the neutral edge.
	 *
	 * @return string Six-digit hex or ''.
	 */
	function npmp_email_wrapper_accent() {
		if ( ! function_exists( 'npmp_forms_accent_normalize' ) || ! function_exists( 'npmp_forms_accent_default' ) ) {
			return '';
		}
		$saved = npmp_forms_accent_normalize( get_option( 'npmp_forms_accent', '' ) );
		return ( '' !== $saved && npmp_forms_accent_default() !== $saved ) ? $saved : '';
	}
}

if ( ! function_exists( 'npmp_email_wrapper_classes' ) ) {
	/**
	 * Every class the frame puts on its own elements. The dark rules may name
	 * only these (tests/test-email-wrapper.php checks).
	 *
	 * @return string[]
	 */
	function npmp_email_wrapper_classes() {
		return array( 'npmp-email-bg', 'npmp-email-card' );
	}
}

if ( ! function_exists( 'npmp_email_wrap' ) ) {
	/**
	 * Put the frame around an email body.
	 *
	 * @param string $body The email exactly as the sender built it.
	 * @return string A full HTML document with $body inside the card.
	 */
	function npmp_email_wrap( $body ) {
		$body = (string) $body;

		// Our own attribution line, never the owner's words: swap the released
		// #8a8a8a line for the same line in #6b7280, which reads 4.83:1 on the
		// white card. The footer builder appends it once, so the last copy is ours.
		if ( function_exists( 'npmp_powered_by_html' ) ) {
			$released = npmp_powered_by_html( 'email' );
			$at       = '' !== $released ? strrpos( $body, $released ) : false;
			if ( false !== $at ) {
				$framed = str_replace( 'color:#8a8a8a;', 'color:#6b7280;', $released );
				$body   = substr_replace( $body, $framed, $at, strlen( $released ) );
			}
		}

		$accent = npmp_email_wrapper_accent();
		$edge   = '' !== $accent ? 'border-top:4px solid ' . $accent . ';' : '';

		// Dark rules name only the frame's classes. Where the mail app honors
		// the media query, we keep the card white with its own text color, so
		// the owner's HTML keeps every color it set. Outlook.com ignores it and
		// recolors the whole email instead, lightening text it marks
		// [data-ogsc] and darkening grounds it marks [data-ogsb]. We give it
		// no card rule, since a card we forced white would sit under the text
		// it lightened. We keep its ground rule: no text sits on the outer
		// ground, so its color can't hurt a word of the owner's.
		$css = '@media (prefers-color-scheme: dark){'
			. '.npmp-email-bg{background-color:#111827 !important;}'
			. '.npmp-email-card{background-color:#ffffff !important;color:#1f2937 !important;}'
			. '}'
			. '[data-ogsb] .npmp-email-bg{background-color:#111827 !important;}';

		$lang = function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'language' ) : '';
		$lang = '' !== $lang ? ' lang="' . esc_attr( $lang ) . '"' : '';

		return '<!DOCTYPE html><html' . $lang . '><head><meta charset="utf-8">'
			. '<meta name="viewport" content="width=device-width, initial-scale=1">'
			// "light only" asks Apple Mail not to recolor the card. The dark
			// rules above still darken the ground around it.
			. '<meta name="color-scheme" content="light only">'
			. '<meta name="supported-color-schemes" content="light">'
			. '<style>' . $css . '</style></head>'
			. '<body style="margin:0;padding:0;">'
			. '<table role="presentation" class="npmp-email-bg" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#f3f4f6;"><tr>'
			. '<td align="center" style="padding:24px 12px;">'
			. '<table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" style="width:100%;max-width:600px;"><tr>'
			. '<td class="npmp-email-card" style="padding:24px;background-color:#ffffff;border:1px solid #e5e7eb;' . $edge . 'border-radius:8px;font-family:Arial,Helvetica,sans-serif;font-size:16px;line-height:1.6;color:#1f2937;">'
			. "<!-- npmp-email-body -->\n" . $body . "\n<!-- /npmp-email-body -->"
			. '</td></tr></table></td></tr></table></body></html>';
	}
}
