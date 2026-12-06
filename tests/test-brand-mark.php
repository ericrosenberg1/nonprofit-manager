<?php
/**
 * The plugin's mark is the tile (handoff decision 194a, 2026-12-06): a white
 * heart with two people on a rounded #10B981 square, exported from the site
 * kit (nonprofit-manager-site brand/live/wporg/). Never a new drawing.
 *
 * Pinned here: assets/icon.svg is the tile and not the old disc, and when the
 * site repo is beside this one (SITE_DIR, then the usual paths), all three
 * files match the kit byte for byte.
 *
 * Run: php tests/test-brand-mark.php
 */

require_once __DIR__ . '/bootstrap.php';

$root = dirname( __DIR__ );
$svg  = (string) file_get_contents( $root . '/assets/icon.svg' );

echo "The tile, not the disc:\n";
check( 'rounded #10B981 square', true, false !== strpos( $svg, '<rect x="0" y="0" width="256" height="256" rx="38.4" fill="#10B981"/>' ) );
check( 'white heart', true, false !== strpos( $svg, 'fill="#FFFFFF"' ) );
check( 'no disc background', false, false !== strpos( $svg, '<circle cx="128" cy="128" r="120"' ) );
check( 'has a title for screen readers', true, false !== strpos( $svg, '<title>Nonprofit Manager</title>' ) );

echo "\nNo other heart or disc drawing, and no old raster logo, in what the plugin ships:\n";
$hits = (string) shell_exec(
	'grep -rlE ' . escapeshellarg( 'nonprofit-manager-logo|circle cx="128" cy="128" r="120"' ) . ' '
	. escapeshellarg( $root . '/includes' ) . ' ' . escapeshellarg( $root . '/assets' ) . ' ' . escapeshellarg( $root . '/nonprofit-manager.php' ) . ' 2>/dev/null'
);
check( 'no match', '', trim( $hits ) );

$site_dirs = array_filter( array( (string) getenv( 'SITE_DIR' ) ) );
if ( ! $site_dirs ) {
	$site_dirs = array( $root . '/nonprofit-manager-site', getenv( 'HOME' ) . '/Code/nonprofit-manager/nonprofit-manager-site' );
}
$kit = '';
foreach ( $site_dirs as $dir ) {
	if ( is_file( $dir . '/brand/live/wporg/icon.svg' ) ) {
		$kit = $dir . '/brand/live/wporg';
		break;
	}
}

echo "\nMatches the site kit:\n";
if ( '' === $kit ) {
	if ( getenv( 'NPM_ALLOW_MISSING_REPOS' ) ) {
		echo "  SKIP  site repo not found (NPM_ALLOW_MISSING_REPOS)\n";
	} else {
		check( 'site kit found (set SITE_DIR or NPM_ALLOW_MISSING_REPOS=1)', true, false );
	}
} else {
	foreach ( array( 'icon.svg', 'icon-128x128.png', 'icon-256x256.png' ) as $name ) {
		check( "assets/$name is the kit's $name", hash_file( 'sha256', $kit . '/' . $name ), hash_file( 'sha256', $root . '/assets/' . $name ) );
	}
}

printf( "\n%d passed, %d failed\n", $pass, $fail );
exit( $fail > 0 ? 1 : 0 );
