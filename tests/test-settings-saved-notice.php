<?php
/**
 * "Settings saved." on pages that post to options.php.
 *
 * options.php stores its messages under the slug "general", and WordPress
 * prints them only on pages under Settings. Our pages sit under our own menu,
 * so each page that calls settings_fields() prints that one slug itself. A
 * bare settings_errors() would also print another section's errors (Pro's) a
 * second time. The save-and-redirect run is tests/rig/settings-saved-notice.php.
 *
 * Run: php tests/test-settings-saved-notice.php
 */

require_once __DIR__ . '/bootstrap.php';

$root  = dirname( __DIR__ );
$files = array();
$it    = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root . '/includes', FilesystemIterator::SKIP_DOTS ) );
foreach ( $it as $f ) {
	if ( 'php' === $f->getExtension() ) {
		$files[] = $f->getPathname();
	}
}
foreach ( glob( $root . '/*.php' ) as $f ) {
	$files[] = $f;
}

echo "Pages that post to options.php\n";
$pages = array();
foreach ( $files as $path ) {
	$src = file_get_contents( $path );
	if ( preg_match( '/settings_fields\s*\(/', $src ) ) {
		$pages[] = str_replace( $root . '/', '', $path );
		$rel     = str_replace( $root . '/', '', $path );
		check( $rel . ' prints settings_errors( \'general\' )', 1, preg_match( '/settings_errors\(\s*[\'"]general[\'"]\s*\)/', $src ) );
		check( $rel . ' never calls a bare settings_errors()', 0, preg_match( '/settings_errors\(\s*\)/', $src ) );
		check( $rel . ' prints it before the form', true, strpos( $src, 'settings_errors' ) < strpos( $src, 'settings_fields' ) );
	}
}
check( 'Free has one such page', array( 'includes/email-newsletter/settings.php' ), $pages );

echo "Slugs free adds errors under\n";
$slugs = array();
foreach ( $files as $path ) {
	if ( preg_match_all( '/add_settings_error\(\s*[\'"]([^\'"]+)[\'"]/', file_get_contents( $path ), $m ) ) {
		$slugs = array_merge( $slugs, $m[1] );
	}
}
check( 'Free calls add_settings_error() nowhere', array(), $slugs );

echo "\n$pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );
