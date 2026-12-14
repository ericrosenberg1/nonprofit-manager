<?php
/**
 * The wordpress.org preview blueprint (blueprints/) still matches the plugin.
 *
 * Pinned here: blueprint.json is what scripts/build-blueprint.php writes,
 * it installs the free plugin from wordpress.org and nothing else, the demo
 * people use example.org, the group's name sits in one spot, and every
 * npmp_ function, class, option, post type, meta key, and shortcode the seed
 * names still exists in the plugin. So a rename fails here, not in a
 * visitor's preview. scripts/check-blueprint.sh boots the whole thing.
 *
 * Run: php tests/test-blueprint.php
 */

require_once __DIR__ . '/bootstrap.php';

$root = dirname( __DIR__ );
require_once $root . '/scripts/build-blueprint.php';

$seed = (string) file_get_contents( $root . '/blueprints/seed.php' );
$json = (string) file_get_contents( $root . '/blueprints/blueprint.json' );
$data = json_decode( $json, true );

echo "The committed file:\n";
check( 'blueprint.json is valid JSON', true, is_array( $data ) );
check( 'blueprint.json matches seed.php (run scripts/build-blueprint.php)', npmp_build_blueprint( $root ), $json );
check( 'under 64 KB', true, strlen( $json ) < 65536 );

$installs = array();
foreach ( (array) ( $data['steps'] ?? array() ) as $step ) {
	if ( in_array( $step['step'], array( 'installPlugin', 'installTheme' ), true ) ) {
		$installs[] = $step['pluginData'] ?? $step['themeData'];
	}
}
check(
	'installs only the free plugin from wordpress.org',
	array(
		array(
			'resource' => 'wordpress.org/plugins',
			'slug'     => 'nonprofit-manager',
		),
	),
	$installs
);
check( 'names no Pro zip', 0, preg_match( '/nonprofit-manager-pro|\.zip/i', $json ) );
check( 'no preview step fetches another file', 0, preg_match( '/"resource": "(url|git:directory)"/', $json ) );

echo "\nThe demo data:\n";
preg_match_all( '/[\w.+-]+@[\w-]+(?:\.[\w-]+)+/', $seed, $emails );
check( 'every written address is example.org', array(), array_values( preg_grep( '/@example\.org$/', $emails[0], PREG_GREP_INVERT ) ) );
check( 'the group is named in one spot', 1, substr_count( $seed, 'Cedar Fork Neighbors Alliance' ) );

echo "\nThe plugin still has what the seed uses:\n";
$source = (string) file_get_contents( $root . '/nonprofit-manager.php' );
$files  = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root . '/includes', FilesystemIterator::SKIP_DOTS ) );
foreach ( $files as $path ) {
	if ( 'php' === $path->getExtension() ) {
		$source .= (string) file_get_contents( $path->getPathname() );
	}
}

// Names the seed makes up for itself.
$own = static function ( $name ) {
	return 0 === strpos( $name, 'npmp_demo' ) || 0 === strpos( $name, 'NPMP_DEMO' );
};

preg_match_all( '/(?<![\w$>:])(npmp_\w+)\s*\(/', $seed, $calls );
foreach ( array_unique( $calls[1] ) as $name ) {
	if ( ! $own( $name ) ) {
		check( "function $name()", true, (bool) preg_match( '/function\s+' . $name . '\s*\(/', $source ) );
	}
}

preg_match_all( '/\b(NPMP_\w+)::(\w+)/', $seed, $statics, PREG_SET_ORDER );
foreach ( $statics as $use ) {
	check( "class {$use[1]}", true, (bool) preg_match( '/class\s+' . $use[1] . '\b/', $source ) );
	check( "{$use[1]}::{$use[2]}", true, (bool) preg_match( '/(function|const)\s+' . $use[2] . '\b/', $source ) );
}

preg_match_all( '/->(add_member|log_donation)\(/', $seed, $methods );
foreach ( array_unique( $methods[1] ) as $name ) {
	check( "method $name()", true, false !== strpos( $source, "function $name(" ) );
}

// Options, meta keys, post types, taxonomies, tables, and shortcodes. A
// shortcode inside the seed's text counts too.
preg_match_all( '/\b_?npmp_\w+/', preg_replace( '/(?<![\w$>:])npmp_\w+\s*\(/', '', $seed ), $strings );
foreach ( array_unique( $strings[0] ) as $name ) {
	if ( $own( $name ) || $own( ltrim( $name, '_' ) ) ) {
		continue;
	}
	check( "name $name", true, false !== strpos( $source, $name ) );
}

printf( "\n%d passed, %d failed\n", $pass, $fail );
exit( $fail > 0 ? 1 : 0 );
