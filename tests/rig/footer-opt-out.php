<?php
// Usage: NPMP_RIG_WP=/path/to/wp php tests/rig/footer-opt-out.php
//
// Every newsletter footer gives the reader a way out, on a real WordPress. A
// saved footer with no [unsubscribe_url], and no [preferences_url] on a site
// with a preferences page, gets an Unsubscribe link with the reader's signed
// link, and Newsletter Settings says so under the footer box. A footer that
// already has a way out stays byte for byte. Puts back the footer and the
// membership settings and deletes what it made. Not run by the pre-push gate.
$wp_root = getenv( 'NPMP_RIG_WP' ) ?: '/tmp/npmp-rig/wp';
$_SERVER['HTTP_HOST']       = '127.0.0.1';
$_SERVER['REQUEST_URI']     = '/';
$_SERVER['SERVER_PROTOCOL'] = 'HTTP/1.1';
require $wp_root . '/wp-load.php';

$GLOBALS['rig_pass'] = 0;
$GLOBALS['rig_fail'] = 0;
function rig_check( $label, $expected, $actual ) {
	$ok = $expected === $actual;
	$GLOBALS[ $ok ? 'rig_pass' : 'rig_fail' ]++;
	printf( "  %s  %-66s %s\n", $ok ? 'PASS' : 'FAIL', $label, $ok ? '' : 'expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) );
}

$mm    = NPMP_Member_Manager::get_instance();
$email = 'rig-footer-opt-out@example.org';
$old   = $mm->get_member_by_email( $email );
if ( $old ) {
	$mm->delete_member( $old->id );
}
$contact = $mm->add_member( array( 'email' => $email, 'name' => 'Rig Reader', 'status' => 'subscribed' ) );

$footer_before   = get_option( 'npmp_newsletter_can_spam_footer', null );
$settings_before = get_option( 'npmp_membership_form_settings' );
$unsub_page      = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Rig Unsubscribe', 'post_name' => 'rig-unsubscribe', 'post_content' => '[npmp_email_unsubscribe]' ) );
$settings        = npmp_get_membership_form_settings();
$settings['unsubscribe_page_id']  = $unsub_page;
$settings['preferences_page_id']  = 0;
update_option( 'npmp_membership_form_settings', $settings );
npmp_get_membership_form_settings( true );
if ( function_exists( 'npmp_forget_preferences_page_miss' ) ) {
	npmp_forget_preferences_page_miss();
}

$nl = wp_insert_post( array( 'post_type' => 'npmp_newsletter', 'post_status' => 'draft', 'post_title' => 'Rig', 'post_content' => '<p>Hello</p>' ) );
update_post_meta( $nl, '_npmp_newsletter_template', 'none' );
$signed = npmp_can_spam_get_unsubscribe_url( $email );
$added  = '<p class="npmp-footer-unsubscribe"><a href="' . esc_url( $signed ) . '">Unsubscribe</a></p>';

function rig_body( $footer ) {
	global $nl, $contact, $email;
	update_option( 'npmp_newsletter_can_spam_footer', $footer );
	return NPMP_Newsletter_Manager::get_newsletter_content( $nl, false, $contact, $email );
}

echo "== Footers with a way out stay as they were ==\n";
$body = rig_body( 'From [organization]. <a href="[unsubscribe_url]">Unsubscribe</a>' );
rig_check( 'Default footer: one signed link', 1, substr_count( $body, esc_url( $signed ) ) );
rig_check( 'Default footer: nothing added', 0, substr_count( $body, 'npmp-footer-unsubscribe' ) );

echo "== Footers with no way out get one ==\n";
$body = rig_body( 'From [organization] at [address].' );
rig_check( 'No token: Unsubscribe link with the signed link', 1, substr_count( $body, $added ) );
rig_check( 'Signed link names the reader', true, false !== strpos( $signed, rawurlencode( $email ) ) );
$body = rig_body( '' );
rig_check( 'Empty footer: Unsubscribe link added', 1, substr_count( $body, $added ) );
$body = rig_body( 'From us. <a href="[preferences_url]">Choices</a>' );
rig_check( 'Preferences link, no preferences page: link added', 1, substr_count( $body, $added ) );
rig_check( 'Preferences link, no page: dead link dropped', 0, substr_count( $body, 'Choices' ) );

echo "== Newsletter Settings note ==\n";
define( 'WP_ADMIN', true );
require_once ABSPATH . 'wp-admin/includes/template.php';
npmp_register_newsletter_settings();
function rig_field_html() {
	global $wp_settings_fields;
	ob_start();
	call_user_func( $wp_settings_fields['npmp_newsletter_settings']['npmp_newsletter_main']['npmp_newsletter_can_spam_footer']['callback'] );
	return ob_get_clean();
}
update_option( 'npmp_newsletter_can_spam_footer', 'From [organization].' );
rig_check( 'Footer with no way out: note shows', 1, substr_count( rig_field_html(), 'npmp-footer-opt-out-note' ) );
update_option( 'npmp_newsletter_can_spam_footer', 'From [organization]. <a href="[unsubscribe_url]">Unsubscribe</a>' );
rig_check( 'Footer with the token: no note', 0, substr_count( rig_field_html(), 'npmp-footer-opt-out-note' ) );

// Clean up.
wp_delete_post( $nl, true );
wp_delete_post( $unsub_page, true );
$mm->delete_member( $contact );
update_option( 'npmp_membership_form_settings', $settings_before );
if ( null === $footer_before ) {
	delete_option( 'npmp_newsletter_can_spam_footer' );
} else {
	update_option( 'npmp_newsletter_can_spam_footer', $footer_before );
}

printf( "\n%d passed, %d failed\n", $GLOBALS['rig_pass'], $GLOBALS['rig_fail'] );
exit( $GLOBALS['rig_fail'] > 0 ? 1 : 0 );
