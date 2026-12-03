<?php
/**
 * Real-WordPress check of an event's featured image on its own page
 * (npmp_event_featured_image_size() in includes/npmp-calendar.php).
 *
 * A theme prints the featured image at the default post-thumbnail size and
 * hard-crops that size to 840x560. On the event's page we hand the theme the
 * original upload (full) with its srcset. A normal post, another event printed
 * on the same page, and a size the theme named keep what they had.
 *
 * Run inside a throwaway WordPress with the plugin active, the theme under
 * test active, and the site served at its home URL (php -S works). Run it
 * once per theme, a classic theme with a cropped post-thumbnail and a block
 * theme:
 *   NPMP_RIG_URL=http://127.0.0.1:10292 NPMP_RIG_THEME=classic wp eval-file tests/rig/event-featured-image.php
 * It writes a must-use plugin that registers the 840x560 crop (a block theme
 * has none) and can switch the fix off for the "before" read, and it puts
 * every post, file, and option back on exit.
 */

$fails = 0;
$ok    = function ( $label, $cond ) use ( &$fails ) {
	if ( ! $cond ) {
		$fails++;
	}
	printf( "  %s  %s\n", $cond ? 'PASS' : 'FAIL', $label );
};

$base  = rtrim( (string) getenv( 'NPMP_RIG_URL' ), '/' );
$theme = (string) getenv( 'NPMP_RIG_THEME' ) ?: 'classic';
if ( '' === $base ) {
	echo "  FAIL  set NPMP_RIG_URL to the site's home URL\n";
	exit( 1 );
}
if ( ! function_exists( 'npmp_event_featured_image_size' ) ) {
	echo "  FAIL  the calendar module must be on (npmp_enabled_features)\n";
	exit( 1 );
}

$mu_dir  = WPMU_PLUGIN_DIR;
$mu_file = $mu_dir . '/npmp-rig-event-image.php';
$made    = array();
register_shutdown_function(
	static function () use ( &$made, $mu_file ) {
		foreach ( $made as $rig_id ) {
			wp_delete_post( $rig_id, true );
		}
		delete_option( 'npmp_rig_fix_off' );
		if ( file_exists( $mu_file ) ) {
			unlink( $mu_file );
		}
	}
);
if ( ! is_dir( $mu_dir ) ) {
	mkdir( $mu_dir, 0755, true );
}
// Registers the hard crop the customer's theme has (a block theme has none), and
// takes our filter off when option npmp_rig_fix_off is on, for the "before" read.
file_put_contents(
	$mu_file,
	"<?php\nadd_action( 'after_setup_theme', function () { add_theme_support( 'post-thumbnails' ); set_post_thumbnail_size( 840, 560, true ); }, 99 );\n" .
	"add_action( 'init', function () { if ( get_option( 'npmp_rig_fix_off' ) ) { remove_filter( 'post_thumbnail_size', 'npmp_event_featured_image_size', 10 ); remove_filter( 'render_block_data', 'npmp_event_featured_image_block_data', 10 ); } }, 99 );\n"
);
// The crop must exist while the image is uploaded, so register it here too.
add_theme_support( 'post-thumbnails' );
set_post_thumbnail_size( 840, 560, true );

$admin = get_users( array( 'role' => 'administrator', 'number' => 1 ) );
wp_set_current_user( $admin[0]->ID );

// A 1672x941 JPEG with real detail, so core makes every same-ratio size.
$uploads = wp_upload_dir();
$path    = trailingslashit( $uploads['path'] ) . 'npmp-rig-event-' . $theme . '.jpg';
$img     = imagecreatetruecolor( 1672, 941 );
for ( $y = 0; $y < 941; $y += 20 ) {
	imagefilledrectangle( $img, 0, $y, 1672, $y + 19, imagecolorallocate( $img, ( $y * 3 ) % 255, 118, 255 - ( $y % 200 ) ) );
}
imagejpeg( $img, $path, 85 );
$att = wp_insert_attachment( array( 'post_mime_type' => 'image/jpeg', 'post_title' => 'Rig event image', 'post_status' => 'inherit' ), $path );
require_once ABSPATH . 'wp-admin/includes/image.php';
wp_update_attachment_metadata( $att, wp_generate_attachment_metadata( $att, $path ) );
$made[] = $att;
$meta   = wp_get_attachment_metadata( $att );
$file   = basename( $meta['file'] );

$event = wp_insert_post( array( 'post_type' => 'npmp_event', 'post_status' => 'publish', 'post_title' => 'Rig Event One', 'post_content' => 'Body one.' ) );
$other = wp_insert_post( array( 'post_type' => 'npmp_event', 'post_status' => 'publish', 'post_title' => 'Rig Event Two', 'post_content' => 'Body two.' ) );
$post  = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Rig Normal Post', 'post_content' => 'Body post.' ) );
$made  = array_merge( $made, array( $event, $other, $post ) );
foreach ( array( $event, $other, $post ) as $pid ) {
	update_post_meta( $pid, '_npmp_event_start', '2099-01-01 19:00:00' );
	set_post_thumbnail( $pid, $att );
}

echo "Setup ($theme theme)\n";
$ok( 'The upload is 1672x941', 1672 === (int) $meta['width'] && 941 === (int) $meta['height'] );
$ok( 'Core made the 840x560 crop', isset( $meta['sizes']['post-thumbnail'] ) && 840 === (int) $meta['sizes']['post-thumbnail']['width'] && 560 === (int) $meta['sizes']['post-thumbnail']['height'] );

$imgs = function ( $id ) {
	clean_post_cache( $id );
	$res = wp_remote_get( get_permalink( $id ), array( 'timeout' => 30 ) );
	if ( is_wp_error( $res ) || 200 !== wp_remote_retrieve_response_code( $res ) ) {
		return null;
	}
	preg_match_all( '#<img\b[^>]*wp-post-image[^>]*>#', wp_remote_retrieve_body( $res ), $m );
	return $m[0];
};
$src   = function ( $tag ) {
	return preg_match( '#\ssrc="([^"]+)"#', $tag, $m ) ? $m[1] : '';
};
$widths = function ( $tag ) {
	preg_match_all( '#\s(\d+)w[,"]#', $tag, $m );
	return array_unique( array_map( 'intval', $m[1] ) );
};

$run = function ( $label, $fix_off ) use ( $imgs, $src, $widths, $ok, $event, $other, $post, $file ) {
	update_option( 'npmp_rig_fix_off', $fix_off ? 1 : 0, false );
	echo "$label\n";
	$e = $imgs( $event );
	$p = $imgs( $post );
	if ( empty( $e ) || empty( $p ) ) {
		$ok( 'Event page and normal page answered 200 with a featured image', false );
		return array( null, null );
	}
	echo '    event  <img> ' . $e[0] . "\n";
	echo '    post   <img> ' . $p[0] . "\n";
	return array( $e, $p );
};

list( $e0, $p0 ) = $run( 'Before the fix (filter taken off)', true );
if ( $e0 ) {
	$ok( 'Event image is the cropped -840x560 file', (bool) preg_match( '#-840x560\.jpg$#', $src( $e0[0] ) ) );
	$ok( 'Event image has size-post-thumbnail', false !== strpos( $e0[0], 'size-post-thumbnail' ) );
}

list( $e1, $p1 ) = $run( 'After the fix', false );
if ( $e1 ) {
	$ok( 'Event image src is the original file', substr( $src( $e1[0] ), - strlen( $file ) - 1 ) === '/' . $file );
	$ok( 'Event image has size-full', false !== strpos( $e1[0], 'size-full' ) );
	$ok( 'Event image has no attachment-post-thumbnail class', false === strpos( $e1[0], 'attachment-post-thumbnail' ) );
	$ok( 'Event srcset lists more than one width', count( $widths( $e1[0] ) ) > 1 );
	$ok( 'Event srcset reaches the original 1672', in_array( 1672, $widths( $e1[0] ), true ) );
}
// Twenty Twenty-Five's Featured Image block crops through aspectRatio 3/2 and object-fit: cover.
$crops = function ( $tag ) {
	return (bool) preg_match( '#style="[^"]*aspect-ratio#', $tag );
};
if ( 'block' === $theme && $e0 && $e1 ) {
	$ok( 'Before: the block crops the event image through aspect-ratio', $crops( $e0[0] ) );
	$ok( 'After: the event image has no aspect-ratio, so the block shows it whole', ! $crops( $e1[0] ) );
	$ok( 'After: the normal post image keeps its aspect-ratio crop', $p1 && $crops( $p1[0] ) );
}
if ( $p0 && $p1 ) {
	$ok( 'Normal post image is the same before and after', $p0[0] === $p1[0] );
	$ok( 'Normal post image is still the cropped file', (bool) preg_match( '#-840x560\.jpg$#', $src( $p1[0] ) ) );
}
if ( 'classic' === $theme && $e1 && 'rig-classic' !== get_stylesheet() ) {
	// Only the rig theme prints another event's thumbnail on the page (Twenty Twenty-One prints none).
	echo '  SKIP  another event on the page: ' . get_stylesheet() . " prints no related event image\n";
} elseif ( 'classic' === $theme && $e1 ) {
	// The rig theme prints another event's thumbnail in an aside on the same page.
	$ok( 'Another event printed on the page keeps its crop', isset( $e1[1] ) && (bool) preg_match( '#-840x560\.jpg$#', $src( $e1[1] ) ) );
	$ok( 'The related event image is the same before and after', isset( $e0[1], $e1[1] ) && $e0[1] === $e1[1] );
}

echo "Other requests\n";
$feed = wp_remote_get( $base . '/?feed=rss2&post_type=npmp_event', array( 'timeout' => 30 ) );
$ok( 'The event feed still answers', ! is_wp_error( $feed ) && 200 === wp_remote_retrieve_response_code( $feed ) );
$ok( 'The feed carries no full-size image tag from us', ! is_wp_error( $feed ) && false === strpos( wp_remote_retrieve_body( $feed ), 'size-full wp-post-image' ) );
$arch = wp_remote_get( $base . '/?post_type=npmp_event', array( 'timeout' => 30 ) );
$ok( 'The event archive answers', ! is_wp_error( $arch ) && 200 === wp_remote_retrieve_response_code( $arch ) );
if ( ! is_wp_error( $arch ) ) {
	preg_match_all( '#<img\b[^>]*wp-post-image[^>]*>#', wp_remote_retrieve_body( $arch ), $am );
	$ok( 'Event archive thumbnails keep the cropped size', ! empty( $am[0] ) && 0 === count( array_filter( $am[0], function ( $t ) { return false !== strpos( $t, 'size-full' ); } ) ) );
	if ( 'block' === $theme ) {
		$ok( 'Event archive images keep the block\'s aspect-ratio crop', ! empty( $am[0] ) && count( $am[0] ) === count( array_filter( $am[0], $crops ) ) );
	}
}

echo "Opt-out filter\n";
update_option( 'npmp_rig_fix_off', 0, false );
file_put_contents( $mu_file, file_get_contents( $mu_file ) . "add_filter( 'npmp_event_featured_image_size', function ( \$picked, \$id, \$asked ) { return \$asked; }, 10, 3 );\n" );
$e2 = $imgs( $event );
$ok( 'Returning the theme size brings the crop back', ! empty( $e2 ) && (bool) preg_match( '#-840x560\.jpg$#', $src( $e2[0] ) ) );
if ( 'block' === $theme ) {
	$ok( 'Returning the theme size brings the block\'s aspect-ratio back', ! empty( $e2 ) && $crops( $e2[0] ) );
}

printf( "\n%s: %d failed\n", $fails ? 'FAIL' : 'PASS', $fails );
exit( $fails ? 1 : 0 );
