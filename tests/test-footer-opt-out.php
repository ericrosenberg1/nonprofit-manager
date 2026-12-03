<?php
/**
 * Every email footer gives the reader a way out.
 *
 * Newsletter Settings saves any footer, an empty one included, and Pro can turn
 * off its "Leave [group] emails" link (Pete on wordpress.org, topic
 * remove-remove-x-emails-from-email-footer, 2026-12-02). A footer with no
 * [unsubscribe_url], and no [preferences_url] on a site with a preferences page,
 * sent every newsletter, event email, and notification with no unsubscribe link.
 * npmp_can_spam_shortcode() now adds one. This runs the real function.
 *
 * Run: php tests/test-footer-opt-out.php
 */

require_once __DIR__ . '/bootstrap.php';

$npmp_fo_options = array();
$npmp_fo_prefs   = 0;
$npmp_fo_links   = '';

function get_option( $name, $default = false ) {
	global $npmp_fo_options;
	return array_key_exists( $name, $npmp_fo_options ) ? $npmp_fo_options[ $name ] : $default;
}
function wp_kses_post( $html ) {
	return (string) $html;
}
function esc_url( $url ) {
	return (string) $url;
}
function absint( $n ) {
	return abs( (int) $n );
}
function sanitize_email( $email ) {
	return trim( (string) $email );
}
function is_email( $email ) {
	return false !== strpos( (string) $email, '@' );
}
function get_bloginfo( $what ) {
	return 'Test Org';
}
function site_url( $path = '' ) {
	return 'https://example.org' . $path;
}
function get_permalink( $id ) {
	return 'https://example.org/preferences/';
}
function apply_filters( $tag, $value, ...$args ) {
	global $npmp_fo_links;
	return 'npmp_newsletter_footer_links' === $tag ? $npmp_fo_links : $value;
}
function add_shortcode( ...$args ) {}
function npmp_get_preferences_page_id() {
	global $npmp_fo_prefs;
	return $npmp_fo_prefs;
}
function npmp_get_preferences_url( $email ) {
	return 'https://example.org/preferences/?npmp_email=' . rawurlencode( $email ) . '&npmp_token=p';
}
function npmp_get_one_click_unsubscribe_url( $email ) {
	return 'https://example.org/?npmp_one_click=' . rawurlencode( $email );
}
function npmp_generate_unsubscribe_token( $email ) {
	return 't';
}

require_once dirname( __DIR__ ) . '/includes/email-newsletter/can-spam-shortcode.php';

$one_click = 'https://example.org/?npmp_one_click=reader%40example.org';
$added     = '<p class="npmp-footer-unsubscribe"><a href="' . $one_click . '">Unsubscribe</a></p>';

/**
 * Render the footer for one saved value.
 *
 * @param string|false $footer Saved footer, or false for no row.
 * @param int          $prefs  Preferences page ID (0 for none).
 * @param string       $links  Extra footer links (Pro's leave links).
 * @return string
 */
function npmp_fo_render( $footer, $prefs = 0, $links = '' ) {
	global $npmp_fo_options, $npmp_fo_prefs, $npmp_fo_links;
	$npmp_fo_options = false === $footer ? array() : array( 'npmp_newsletter_can_spam_footer' => $footer );
	$npmp_fo_prefs   = $prefs;
	$npmp_fo_links   = $links;
	return npmp_can_spam_shortcode( array( 'email' => 'reader@example.org' ) );
}

// The default footer keeps its own link and gets no second one.
$out = npmp_fo_render( 'From [organization]. <a href="[unsubscribe_url]">Unsubscribe</a>' );
check( 'Default footer: one unsubscribe link', 1, substr_count( $out, $one_click ) );
check( 'Default footer: nothing added', 0, substr_count( $out, 'npmp-footer-unsubscribe' ) );

// The activation default puts the bare URL in text.
$out = npmp_fo_render( "To unsubscribe, click here: [unsubscribe_url]" );
check( 'Bare URL footer: nothing added', 0, substr_count( $out, 'npmp-footer-unsubscribe' ) );

// The bug: a footer with no way out sent mail with no unsubscribe link.
$out = npmp_fo_render( 'From [organization] at [address].' );
check( 'No token: Unsubscribe link added', 1, substr_count( $out, $added ) );
$out = npmp_fo_render( '' );
check( 'Empty footer: Unsubscribe link added', 1, substr_count( $out, $added ) );
$out = npmp_fo_render( false );
check( 'No footer row: Unsubscribe link added', 1, substr_count( $out, $added ) );

// [preferences_url] counts only with a preferences page.
$prefs_footer = 'From [organization]. <a href="[preferences_url]">Your email choices</a>';
$out          = npmp_fo_render( $prefs_footer, 12 );
check( 'Preferences link with a page: nothing added', 0, substr_count( $out, 'npmp-footer-unsubscribe' ) );
check( 'Preferences link with a page: link filled', 1, substr_count( $out, 'https://example.org/preferences/?npmp_email=reader%40example.org' ) );
$out = npmp_fo_render( $prefs_footer, 0 );
check( 'Preferences link, no page: Unsubscribe link added', 1, substr_count( $out, $added ) );
$out = npmp_fo_render( 'From us. <a href="[subscribe_url]">Choices</a>', 12 );
check( '[subscribe_url] with a page: nothing added', 0, substr_count( $out, 'npmp-footer-unsubscribe' ) );

// Pro's leave links never count as the way out, and the added link sits before them.
$out = npmp_fo_render( 'From [organization].', 0, '<a href="https://example.org/leave">Leave Walkers emails</a>' );
check( 'Leave link only: Unsubscribe link added', 1, substr_count( $out, $added ) );
check( 'Added link sits before the leave links', true, strpos( $out, $added ) < strpos( $out, 'npmp-footer-links' ) );

// The pure check.
check( 'Check: unsubscribe token', true, npmp_can_spam_footer_has_opt_out( 'x [unsubscribe_url]', false ) );
check( 'Check: preferences token, no page', false, npmp_can_spam_footer_has_opt_out( 'x [preferences_url]', false ) );
check( 'Check: preferences token, page', true, npmp_can_spam_footer_has_opt_out( 'x [preferences_url]', true ) );
check( 'Check: nothing', false, npmp_can_spam_footer_has_opt_out( 'From us.', true ) );

printf( "\n%d passed, %d failed\n", $pass, $fail );
exit( $fail > 0 ? 1 : 0 );
