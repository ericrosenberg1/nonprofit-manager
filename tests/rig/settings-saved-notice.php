<?php
/**
 * Real-WordPress check of the "Settings saved." notice on Newsletter Settings
 * (includes/email-newsletter/settings.php, a Settings API form that posts to
 * options.php from a page under our own top-level menu).
 *
 * options.php keeps its messages under the slug "general", and only the pages
 * under Settings print them. We print that slug on our page. The check logs in
 * as an administrator over HTTP, loads the page, saves the form, follows the
 * redirect, and counts the notice. It also saves with a second slug's error in
 * play, to show we print "general" alone and leave another section's errors to
 * that section.
 *
 * Run inside a throwaway WordPress with the plugin active and the site served
 * at its home URL (php -S works):
 *   NPMP_RIG_URL=http://127.0.0.1:10292 wp eval-file tests/rig/settings-saved-notice.php
 * It writes a must-use plugin for the second slug and removes it on exit.
 */

$fails = 0;
$ok    = function ( $label, $cond ) use ( &$fails ) {
	if ( ! $cond ) {
		$fails++;
	}
	printf( "  %s  %s\n", $cond ? 'PASS' : 'FAIL', $label );
};

$base = rtrim( (string) getenv( 'NPMP_RIG_URL' ), '/' );
if ( '' === $base ) {
	echo "  FAIL  set NPMP_RIG_URL to the site's home URL\n";
	exit( 1 );
}

$mu_dir  = WPMU_PLUGIN_DIR;
$mu_file = $mu_dir . '/npmp-rig-settings-notice.php';
register_shutdown_function(
	static function () use ( $mu_file ) {
		if ( file_exists( $mu_file ) ) {
			unlink( $mu_file );
		}
	}
);

// options.php saves every setting in the group, so a field we leave out of
// the post comes back empty (the CAN-SPAM footer, for one). We put the
// site's values back at the end, so a rig that runs after this one sees the
// footer it had.
global $wpdb;
$rig_before = $wpdb->get_results( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE 'npmp\\_%'", OBJECT_K ); // phpcs:ignore

$admin = get_users( array( 'role' => 'administrator', 'number' => 1 ) );
$uid   = $admin[0]->ID;
$exp   = time() + HOUR_IN_SECONDS;
$tok   = WP_Session_Tokens::get_instance( $uid )->create( $exp );
$cookies = array(
	new WP_Http_Cookie( array( 'name' => AUTH_COOKIE, 'value' => wp_generate_auth_cookie( $uid, $exp, 'auth', $tok ) ) ),
	new WP_Http_Cookie( array( 'name' => LOGGED_IN_COOKIE, 'value' => wp_generate_auth_cookie( $uid, $exp, 'logged_in', $tok ) ) ),
);
$page = $base . '/wp-admin/admin.php?page=npmp_newsletter_settings';

$get = function ( $url ) use ( $cookies ) {
	return wp_remote_get( $url, array( 'timeout' => 30, 'cookies' => $cookies, 'redirection' => 0 ) );
};
$abs = function ( $loc ) use ( $base ) {
	return 0 === strpos( $loc, '/' ) ? $base . $loc : $loc;
};
$saved = function ( $html ) {
	return substr_count( $html, 'Settings saved.' );
};
$save = function ( $html, $extra = array() ) use ( $base, $cookies ) {
	preg_match( '#name="_wpnonce" value="([^"]+)"#', $html, $n );
	preg_match( '#name="_wp_http_referer" value="([^"]+)"#', $html, $r );
	$body = array_merge(
		array(
			'option_page'                => 'npmp_newsletter_settings',
			'action'                     => 'update',
			'_wpnonce'                   => $n[1] ?? '',
			'_wp_http_referer'           => html_entity_decode( $r[1] ?? '' ),
			'npmp_newsletter_rate_limit' => '10',
		),
		$extra
	);
	return wp_remote_post( $base . '/wp-admin/options.php', array( 'timeout' => 30, 'cookies' => $cookies, 'redirection' => 0, 'body' => $body ) );
};

echo "Plain load\n";
$res  = $get( $page );
$html = wp_remote_retrieve_body( $res );
$ok( 'The page answers 200 as an administrator', 200 === wp_remote_retrieve_response_code( $res ) && false !== strpos( $html, 'Newsletter Settings' ) );
$ok( 'No saved notice on a plain load', 0 === $saved( $html ) );

echo "After a save\n";
$post = $save( $html );
$loc  = wp_remote_retrieve_header( $post, 'location' );
$ok( 'options.php redirects back with settings-updated=true', 302 === wp_remote_retrieve_response_code( $post ) && false !== strpos( $loc, 'settings-updated=true' ) && false !== strpos( $loc, 'npmp_newsletter_settings' ) );
$after = wp_remote_retrieve_body( $get( $abs( $loc ) ) );
preg_match( "#<div id='setting-error-settings_updated'[^>]*>#", $after, $nm );
echo '    notice tag: ' . ( $nm[0] ?? 'none' ) . "\n";
$ok( 'The saved notice shows exactly once', 1 === $saved( $after ) );
$ok( 'It is core\'s settings_updated notice', 1 === substr_count( $after, "id='setting-error-settings_updated'" ) );
$ok( 'It sits inside the page wrap, after the title', (bool) preg_match( '#npmp-admin-page.*<h1.*setting-error-settings_updated#s', $after ) );
$again = wp_remote_retrieve_body( $get( $page ) );
$ok( 'A reload without the flag shows none', 0 === $saved( $again ) );

echo "Another slug's errors\n";
file_put_contents(
	$mu_file,
	"<?php\nadd_action( 'admin_init', function () {\n" .
	"\tregister_setting( 'npmp_newsletter_settings', 'npmp_rig_other', array( 'sanitize_callback' => function ( \$v ) {\n" .
	"\t\tadd_settings_error( 'npmp_rig_other_slug', 'rig_other', 'Rig other-section error', 'error' );\n\t\treturn \$v;\n\t} ) );\n} );\n"
);
$html2 = wp_remote_retrieve_body( $get( $page ) );
$post2 = $save( $html2, array( 'npmp_rig_other' => 'x' ) );
$after2 = wp_remote_retrieve_body( $get( $abs( wp_remote_retrieve_header( $post2, 'location' ) ) ) );
$ok( 'We print no other slug\'s error (its section prints its own)', 0 === substr_count( $after2, 'Rig other-section error' ) );
$ok( 'No "Settings saved." beside an error, as in core', 0 === $saved( $after2 ) );
unlink( $mu_file );
delete_option( 'npmp_rig_other' );

foreach ( $wpdb->get_results( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE 'npmp\\_newsletter\\_%'", OBJECT_K ) as $name => $row ) { // phpcs:ignore
	if ( ! isset( $rig_before[ $name ] ) ) {
		$wpdb->delete( $wpdb->options, array( 'option_name' => $name ) ); // phpcs:ignore
	}
}
foreach ( $rig_before as $name => $row ) {
	$wpdb->update( $wpdb->options, array( 'option_value' => $row->option_value ), array( 'option_name' => $name ) ); // phpcs:ignore
}
wp_cache_flush();
$footer_now = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", 'npmp_newsletter_can_spam_footer' ) ); // phpcs:ignore
$ok( 'The site keeps its CAN-SPAM footer after the rig', ( isset( $rig_before['npmp_newsletter_can_spam_footer'] ) ? $rig_before['npmp_newsletter_can_spam_footer']->option_value : null ) === $footer_now );

printf( "\n%s: %d failed\n", $fails ? 'FAIL' : 'PASS', $fails );
exit( $fails ? 1 : 0 );
