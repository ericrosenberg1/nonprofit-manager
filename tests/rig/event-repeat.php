<?php
/**
 * Real-WordPress check of repeating events (includes/npmp-event-repeat.php),
 * through the real edit screens over HTTP: the classic form, and the block
 * editor's two requests.
 *
 * Needs the site served at its home URL by a server that answers more than
 * one request at a time (PHP_CLI_SERVER_WORKERS=6 php -S), DISABLE_WP_CRON on,
 * the calendar and social sharing on (npmp_enabled_features), and PHP's curl
 * and dom extensions. Then:
 *   wp eval-file tests/rig/event-repeat.php
 * Run it with Pro active and with Pro inactive, and with the ActivityPub
 * plugin active for the fediverse checks. It writes one mu-plugin (the
 * classic editor by query string), deletes what it makes, and puts the
 * site's settings back.
 */

$fails  = 0;
$passes = 0;
$ok     = function ( $label, $cond, $detail = '' ) use ( &$fails, &$passes ) {
	$cond ? ++$passes : ++$fails;
	printf( "  %s  %s%s\n", $cond ? 'PASS' : 'FAIL', $label, ( ! $cond && '' !== (string) $detail ) ? '  (' . $detail . ')' : '' );
};
if ( ! function_exists( 'npmp_event_repeat_create' ) || ! function_exists( 'npmp_social_maybe_share' ) ) {
	echo "  FAIL  turn on the calendar and social sharing first (npmp_enabled_features)\n";
	exit( 1 );
}
global $wpdb;
$rig_pro = defined( 'NPMP_PRO_VERSION' );
$rig_ap  = defined( 'ACTIVITYPUB_CONTENT_VISIBILITY_LOCAL' );
echo ( $rig_pro ? 'Pro is active' : 'Pro is inactive' ) . ', ' . ( $rig_ap ? 'ActivityPub is active' : 'ActivityPub is inactive' ) . "\n";

$rig_keep = array();
$rig_set  = function ( $name, $value ) use ( &$rig_keep ) {
	if ( ! array_key_exists( $name, $rig_keep ) ) {
		$rig_keep[ $name ] = get_option( $name, null );
	}
	update_option( $name, $value );
};
$rig_mu = WPMU_PLUGIN_DIR . '/npmp-rig-classic.php';
wp_mkdir_p( WPMU_PLUGIN_DIR );
file_put_contents( $rig_mu, "<?php\nadd_filter( 'use_block_editor_for_post', function ( \$use ) { return isset( \$_GET['npmp_rig_classic'] ) ? false : \$use; }, 99 );\nadd_filter( 'npmp_event_repeat_seconds', function ( \$s ) { return isset( \$_GET['npmp_rig_slow'] ) ? 0 : \$s; } );\nadd_action( 'npmp_event_repeat_before_publish', function ( \$id ) { if ( isset( \$_GET['npmp_rig_federate'] ) ) { delete_post_meta( \$id, 'activitypub_content_visibility' ); } } );\n" ); // phpcs:ignore

$rig_set( 'timezone_string', 'Europe/London' );
$rig_set( 'npmp_enable_event_notifications', 1 );
$rig_social = NPMP_Social_Share_Manager::SETTINGS_OPTION;
$rig_set( $rig_social, array( 'auto_share' => true ) );
$rig_set( 'npmp_scheduled_email_defaults', array( 'enabled' => 1, 'minutes_before' => 1440, 'late_mode' => 'send', 'late_min_hours' => 1 ) );
if ( $rig_ap ) {
	$rig_set( 'activitypub_support_post_types', array( 'post', 'npmp_event' ) );
}

$rig_uid = (int) get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) )[0];
wp_set_current_user( $rig_uid );
$rig_cookies = function ( $uid ) {
	$exp = time() + 3600;
	return AUTH_COOKIE . '=' . rawurlencode( wp_generate_auth_cookie( $uid, $exp, 'auth' ) ) . '; ' . LOGGED_IN_COOKIE . '=' . rawurlencode( wp_generate_auth_cookie( $uid, $exp, 'logged_in' ) );
};
$rig_cookie = $rig_cookies( $rig_uid );

// Several requests at once. Each: array( url, post fields or null, headers ).
$rig_http = function ( $requests, $cookie = null ) use ( $rig_cookie ) {
	$multi = curl_multi_init();
	$list  = array();
	foreach ( $requests as $i => $r ) {
		$ch = curl_init( $r[0] );
		curl_setopt_array( $ch, array( CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 180, CURLOPT_COOKIE => $cookie ?? $rig_cookie, CURLOPT_HTTPHEADER => $r[2] ?? array() ) );
		if ( isset( $r[1] ) ) {
			curl_setopt( $ch, CURLOPT_POST, true );
			curl_setopt( $ch, CURLOPT_POSTFIELDS, is_array( $r[1] ) ? http_build_query( $r[1] ) : $r[1] );
		}
		curl_multi_add_handle( $multi, $ch );
		$list[ $i ] = $ch;
	}
	do {
		curl_multi_exec( $multi, $running );
		curl_multi_select( $multi, 0.2 );
	} while ( $running );
	$out = array();
	foreach ( $list as $i => $ch ) {
		$out[ $i ] = array( (int) curl_getinfo( $ch, CURLINFO_RESPONSE_CODE ), (string) curl_multi_getcontent( $ch ), (float) curl_getinfo( $ch, CURLINFO_TOTAL_TIME ) );
	}
	wp_cache_flush();
	return $out;
};

// Every field a browser would send from some forms.
$rig_fields = function ( $html, $xpath_forms ) {
	$doc = new DOMDocument();
	libxml_use_internal_errors( true );
	$doc->loadHTML( '<?xml encoding="utf-8"?>' . $html );
	$xp    = new DOMXPath( $doc );
	$pairs = array();
	foreach ( $xp->query( $xpath_forms ) as $form ) {
		foreach ( $xp->query( './/input[@name]|.//select[@name]|.//textarea[@name]', $form ) as $el ) {
			$type = strtolower( $el->getAttribute( 'type' ) );
			if ( $el->hasAttribute( 'disabled' ) || in_array( $type, array( 'submit', 'button', 'image', 'reset', 'file' ), true ) || ( in_array( $type, array( 'checkbox', 'radio' ), true ) && ! $el->hasAttribute( 'checked' ) ) ) {
				continue;
			}
			$value = 'input' === $el->nodeName ? ( $el->hasAttribute( 'value' ) ? $el->getAttribute( 'value' ) : ( 'checkbox' === $type ? 'on' : '' ) ) : $el->textContent;
			if ( 'select' === $el->nodeName ) {
				$chosen = $xp->query( './/option[@selected]', $el );
				$chosen = $chosen->length ? $chosen : $xp->query( './/option', $el );
				$value  = $chosen->length ? $chosen->item( 0 )->getAttribute( 'value' ) : '';
			}
			$pairs[] = rawurlencode( $el->getAttribute( 'name' ) ) . '=' . rawurlencode( $value );
		}
	}
	parse_str( implode( '&', $pairs ), $fields );
	return $fields;
};
$rig_edit_url = function ( $id, $classic ) {
	return admin_url( 'post.php?post=' . (int) $id . '&action=edit' . ( $classic ? '&npmp_rig_classic=1' : '' ) );
};
// Load the classic edit screen, change some fields, and save it.
$rig_classic = function ( $id, $change, $times = 1, $query = '' ) use ( $rig_http, $rig_fields, $rig_edit_url ) {
	$page   = $rig_http( array( array( $rig_edit_url( $id, true ) ) ) )[0][1];
	$fields = array_replace_recursive( $rig_fields( $page, "//form[@id='post']" ), $change );
	return $rig_http( array_fill( 0, $times, array( admin_url( 'post.php' . $query ), $fields ) ) );
};
$rig_ajax = function ( $id, $op, $extra = array(), $cookie = null, $nonce = null ) use ( $rig_http, $rig_edit_url ) {
	if ( null === $nonce ) {
		$page  = $rig_http( array( array( $rig_edit_url( $id, true ) ) ) )[0][1];
		$nonce = preg_match( '/class="npmp-repeat"[^>]*data-nonce="([^"]+)"/', $page, $m ) ? $m[1] : '';
	}
	$res = $rig_http( array( array( admin_url( 'admin-ajax.php' ), array( 'action' => 'npmp_event_repeat', 'op' => $op, 'event_id' => $id, 'nonce' => $nonce ) + $extra ) ), $cookie );
	return json_decode( $res[0][1], true );
};
$rig_dates = function ( $id ) {
	return npmp_event_repeat_dates( npmp_event_repeat_series_id( $id ) );
};
$rig_days = function ( $dates ) {
	return array_map( static function ( $d ) { return substr( $d['start'], 0, 10 ); }, $dates );
};
// The Mondays (or any weekday) a person would read off a wall calendar,
// worked out with PHP's own calendar words and not our math.
$rig_nth = function ( $first, $count, $words ) {
	$out = array();
	$ym  = new DateTimeImmutable( substr( $first, 0, 7 ) . '-01 12:00', new DateTimeZone( 'UTC' ) );
	for ( $i = 0; $i < $count; $i++ ) {
		$out[] = $ym->modify( "+$i months" )->modify( $words . ' of this month' )->format( 'Y-m-d' );
	}
	return $out;
};
$rig_made  = array();
$rig_draft = function ( $title, $args = array() ) use ( &$rig_made, $rig_uid ) {
	$id         = (int) wp_insert_post( array( 'post_type' => 'npmp_event', 'post_status' => 'draft', 'post_title' => $title, 'post_author' => $rig_uid ) + $args );
	$rig_made[] = $id;
	return $id;
};
$rig_crons = function ( $hook ) {
	$out = array();
	foreach ( (array) _get_cron_array() as $events ) {
		foreach ( (array) ( $events[ $hook ] ?? array() ) as $event ) {
			$out[] = (int) $event['args'][0];
		}
	}
	return $out;
};
$rig_outbox = function () use ( $wpdb ) {
	return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'ap_outbox'" );
};

// Another person's name on the event, a category, a tag, a picture, a group.
$rig_author = (int) wp_insert_user( array( 'user_login' => 'rigauthor' . wp_rand(), 'user_pass' => wp_generate_password(), 'role' => 'editor' ) );
$rig_sub    = (int) wp_insert_user( array( 'user_login' => 'rigsub' . wp_rand(), 'user_pass' => wp_generate_password(), 'role' => 'subscriber' ) );
$rig_cat    = (int) wp_insert_term( 'Rig cat ' . wp_rand(), 'npmp_event_category' )['term_id'];
$rig_tag    = wp_insert_term( 'Rig tag ' . wp_rand(), 'npmp_event_tag' );
// A picture with a file, or the edit form sends "no picture" back.
$rig_up  = wp_upload_bits( 'npmp-rig.png', null, base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==' ) ); // phpcs:ignore
$rig_pic = (int) wp_insert_attachment( array( 'post_title' => 'Rig pic', 'post_mime_type' => 'image/png' ), $rig_up['file'] );
wp_update_attachment_metadata( $rig_pic, array( 'width' => 1, 'height' => 1, 'file' => _wp_relative_upload_path( $rig_up['file'] ) ) );
$rig_group_tt = 0;
if ( $rig_pro ) {
	$rig_group = (int) npmp_pro_ensure_group( 'Rig Art Group ' . wp_rand() );
	npmp_pro_sched_update_group_schedule( $rig_group, 'own', array( array( 'key' => 'rigweek', 'minutes_before' => 10080 ), array( 'key' => 'rigday', 'minutes_before' => 1440 ) ) );
} else {
	// What Pro leaves behind when it's off.
	$wpdb->insert( $wpdb->terms, array( 'name' => 'Rig off group', 'slug' => 'rig-off-group-' . wp_rand() ) );
	$rig_group = (int) $wpdb->insert_id;
	$wpdb->insert( $wpdb->term_taxonomy, array( 'term_id' => $rig_group, 'taxonomy' => 'npmp_group', 'description' => '' ) );
	$rig_group_tt = (int) $wpdb->insert_id;
}
$rig_groups_of = function ( $id ) use ( $wpdb ) {
	return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT tt.term_id FROM {$wpdb->term_relationships} tr JOIN {$wpdb->term_taxonomy} tt USING ( term_taxonomy_id ) WHERE tr.object_id = %d AND tt.taxonomy = 'npmp_group'", $id ) ) );
};
$rig_give_group = function ( $id ) use ( $wpdb, $rig_pro, $rig_group, &$rig_group_tt ) {
	$rig_pro ? wp_set_object_terms( $id, array( $rig_group ), 'npmp_group' ) : $wpdb->insert( $wpdb->term_relationships, array( 'object_id' => $id, 'term_taxonomy_id' => $rig_group_tt ) );
};

// The first Monday, two months out, so every send time is still ahead.
$rig_first = $rig_nth( gmdate( 'Y-m-d', strtotime( 'first day of +2 months' ) ), 1, 'first monday' )[0];

echo "\nClassic editor: a draft keeps the choice and makes nothing\n";
$rig_html = "<!-- wp:paragraph -->\n<p>Bring a \"pen\" &amp; a back\\slash.</p>\n<!-- /wp:paragraph -->\n<iframe src=\"https://example.org/map\"></iframe>";
$e1 = $rig_draft( 'Rig O\'Brien \\ Art', array( 'post_content' => wp_slash( $rig_html ), 'post_excerpt' => 'Short', 'comment_status' => 'open' ) );
wp_update_post( array( 'ID' => $e1, 'post_title' => wp_slash( 'Rig O\'Brien \\ Art' ) ) );
set_post_thumbnail( $e1, $rig_pic );
wp_set_object_terms( $e1, array( $rig_cat ), 'npmp_event_category' );
wp_set_object_terms( $e1, array( (int) $rig_tag['term_id'] ), 'npmp_event_tag' );
$rig_give_group( $e1 );
$repeat = array( 'npmp_event_start_date' => $rig_first, 'npmp_event_start_time' => '14:00', 'npmp_event_end_date' => $rig_first, 'npmp_event_end_time' => '16:30', 'npmp_repeat' => array( 'freq' => 'monthly_weekday', 'ends' => 'count', 'count' => '12' ) );
$rig_classic( $e1, $repeat + array( 'post_status' => 'draft', 'save' => 'Save Draft' ) );
$ok( 'the draft is still a draft', 'draft' === get_post_status( $e1 ) );
$ok( 'with the choice saved', 'monthly_weekday' === ( get_post_meta( $e1, '_npmp_repeat', true )['freq'] ?? '' ) );
$ok( 'and no series', '' === npmp_event_repeat_series_id( $e1 ) );
$page = $rig_http( array( array( $rig_edit_url( $e1, true ) ) ) )[0][1];
$ok( 'the menu says first Monday', false !== strpos( $page, 'Monthly, first Monday' ) );

// ActivityPub schedules its own jobs from a cron list it read earlier, so on
// two saves at once WordPress can drop our "new event" job with no repeat in
// sight. With it on we save once here.
echo "\nClassic editor: publish" . ( $rig_ap ? '' : ', twice at the same moment' ) . "\n";
$box = $rig_ap ? $rig_outbox() : 0;
$rig_classic( $e1, array( 'publish' => 'Publish', 'post_status' => 'publish', 'post_author_override' => (string) $rig_author, 'post_author' => (string) $rig_author ), $rig_ap ? 1 : 2 );
$dates = $rig_dates( $e1 );
$ok( '12 dates', 12 === count( $dates ), count( $dates ) );
$ok( 'on the first Monday of 12 months in a row', $rig_nth( $rig_first, 12, 'first monday' ) === $rig_days( $dates ), implode( ' ', $rig_days( $dates ) ) );
$ok( 'all published', array( 'publish' ) === array_values( array_unique( array_column( $dates, 'status' ) ) ) );
$ok( 'no cron job left', ! in_array( $e1, $rig_crons( 'npmp_event_repeat_resume' ), true ) );
$bad   = array();
$slugs = array();
$want  = get_post( $e1 );
foreach ( $dates as $d ) {
	$p       = get_post( $d['id'] );
	$t       = npmp_event_repeat_times( $d['id'] );
	$slugs[] = $p->post_name;
	$checks  = array(
		'title'    => $p->post_title === 'Rig O\'Brien \\ Art',
		'content'  => $p->post_content === $want->post_content && false !== strpos( $p->post_content, '<iframe' ),
		'excerpt'  => 'Short' === $p->post_excerpt,
		'author'   => (int) $p->post_author === $rig_author,
		'comments' => $p->comment_status === $want->comment_status,
		'times'    => ' 14:00:00' === substr( $t[0], 10 ) && substr( $t[0], 0, 10 ) . ' 16:30:00' === $t[1],
		'picture'  => (int) get_post_thumbnail_id( $p ) === $rig_pic,
		'category' => wp_get_object_terms( $p->ID, 'npmp_event_category', array( 'fields' => 'ids' ) ) === array( $rig_cat ),
		'tag'      => wp_get_object_terms( $p->ID, 'npmp_event_tag', array( 'fields' => 'ids' ) ) === array( (int) $rig_tag['term_id'] ),
		'group'    => $rig_groups_of( $p->ID ) === array( $rig_group ),
		'settled'  => '' === get_post_meta( $p->ID, '_npmp_series_making', true ),
	);
	foreach ( $checks as $k => $good ) {
		$good || $bad[] = $d['id'] . ' ' . $k;
	}
}
$ok( 'each has the title, text, embed, author, picture, terms, group, and times', ! $bad, implode( ', ', $bad ) );
$ok( 'addresses end in the date', count( array_unique( $slugs ) ) === 12 && substr( $slugs[1], -10 ) === substr( $dates[1]['start'], 0, 10 ), $slugs[1] );
$ids = array_column( $dates, 'id' );
preg_match_all( '/^UID:(\d+)@/m', $rig_http( array( array( home_url( '/?npmp-ical=1' ) ) ) )[0][1], $m );
$ok( 'the iCal feed has all 12, each with its own UID', 12 === count( array_intersect( array_unique( array_map( 'intval', $m[1] ) ), $ids ) ) && count( $m[1] ) === count( array_unique( $m[1] ) ), implode( ' ', $m[1] ) );
$ok( 'one "new event" email, for the first date', array( $e1 ) === array_values( array_intersect( $rig_crons( 'npmp_async_post_notification' ), $ids ) ), implode( ' ', array_intersect( $rig_crons( 'npmp_async_post_notification' ), $ids ) ) );
$shared = array_values( array_filter( $ids, static function ( $id ) { return '' !== (string) get_post_meta( $id, '_npmp_shared_on', true ); } ) );
$ok( 'one social share, for the first date', array( $e1 ) === $shared, implode( ' ', $shared ) );
$ok( 'category count is 12', 12 === (int) get_term( $rig_cat )->count, get_term( $rig_cat )->count );
$ok( 'the first date is no copy and the rest are', ! npmp_event_repeat_is_copy( $e1 ) && 11 === count( array_filter( $ids, 'npmp_event_repeat_is_copy' ) ) );
if ( $rig_ap ) {
	$ok( 'one fediverse post for 12 dates', 1 === $rig_outbox() - $box, $rig_outbox() - $box );
}

echo "\nEvent emails for each date\n";
$london = new DateTimeZone( 'Europe/London' );
$bad    = array();
$total  = 0;
foreach ( $dates as $d ) {
	$rows   = npmp_scheduled_emails_get_rows( 'event', $d['id'] );
	$total += count( $rows );
	$got    = array();
	foreach ( $rows as $row ) {
		$got[] = $row->audience_type . ' ' . $row->status . ' ' . $row->send_at;
	}
	$want_rows = array();
	foreach ( $rig_pro ? array( 7, 1 ) : array() as $days ) {
		$want_rows[] = 'group pending ' . ( new DateTimeImmutable( $d['start'], $london ) )->modify( "-$days days" )->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
	}
	if ( $got !== $want_rows ) {
		$bad[] = $d['id'] . ': ' . implode( ' | ', $got ) . ' not ' . implode( ' | ', $want_rows );
	}
}
$ok( $rig_pro ? 'the group\'s two emails for every date, at 2 pm London time' : 'none without Pro, since each date belongs to a group', ! $bad, implode( '; ', array_slice( $bad, 0, 2 ) ) );
$ok( 'rows in all: ' . $total, ( $rig_pro ? 24 : 0 ) === $total );

echo "\nBlock editor: REST save, then two box requests at once\n";
$e2    = $rig_draft( 'Rig block' );
$start = gmdate( 'Y-m-d', strtotime( '+40 days' ) );
$page  = $rig_http( array( array( $rig_edit_url( $e2, false ) ) ) )[0][1];
$ok( 'the block editor loads', false !== strpos( $page, '_wpMetaBoxUrl' ) );
preg_match( '/_wpMetaBoxUrl = ("[^;]+");/', $page, $m );
$box_url = html_entity_decode( (string) json_decode( $m[1] ?? '""' ) );
preg_match( '/createNonceMiddleware\( "([^"]+)" \)/', $page, $m );
$rest_nonce = $m[1] ?? '';
$fields     = $rig_fields( $page, "//form[contains(@class,'metabox-base-form') or contains(@class,'metabox-location-')]" );
$fields     = array_replace_recursive( $fields, array( 'npmp_event_start_date' => $start, 'npmp_event_start_time' => '10:00', 'npmp_event_end_date' => '', 'npmp_event_end_time' => '', 'npmp_repeat' => array( 'freq' => 'weekly', 'ends' => 'count', 'count' => '8' ) ) );
$rest       = $rig_http( array( array( rest_url( 'wp/v2/' . ( get_post_type_object( 'npmp_event' )->rest_base ?: 'npmp_event' ) . '/' . $e2 ), wp_json_encode( array( 'status' => 'publish', 'title' => 'Rig block published' ) ), array( 'Content-Type: application/json', 'X-WP-Nonce: ' . $rest_nonce ) ) ) );
$ok( 'REST publishes it', 200 === $rest[0][0] && 'publish' === get_post_status( $e2 ), $rest[0][0] . ' ' . substr( $rest[0][1], 0, 200 ) );
$ok( 'and makes no dates yet', '' === npmp_event_repeat_series_id( $e2 ) );
$rig_http( array( array( $box_url, $fields ), array( $box_url, $fields ), array( $box_url, $fields ) ) );
$dates = $rig_dates( $e2 );
$ok( '8 dates from three overlapping box requests', 8 === count( $dates ), count( $dates ) );
$ok( 'a week apart', npmp_event_repeat_slots( $start, 'weekly', '', 8 ) === $rig_days( $dates ), implode( ' ', $rig_days( $dates ) ) );
$ok( 'copies have the published title', 'Rig block published' === get_the_title( $dates[7]['id'] ) );
$ok( 'no end stays no end', '' === npmp_event_repeat_times( $dates[3]['id'] )[1], npmp_event_repeat_times( $dates[3]['id'] )[1] );

echo "\nREST only (an app, with no boxes): cron makes the dates\n";
$e3 = $rig_draft( 'Rig REST only' );
update_post_meta( $e3, '_npmp_event_start', $start . ' 09:00:00' );
update_post_meta( $e3, '_npmp_repeat', array( 'freq' => 'weekly', 'ends' => 'count', 'count' => 3 ) );
$rig_http( array( array( rest_url( 'wp/v2/' . ( get_post_type_object( 'npmp_event' )->rest_base ?: 'npmp_event' ) . '/' . $e3 ), wp_json_encode( array( 'status' => 'publish' ) ), array( 'Content-Type: application/json', 'X-WP-Nonce: ' . $rest_nonce ) ) ) );
$ok( 'a cron job waits', in_array( $e3, $rig_crons( 'npmp_event_repeat_resume' ), true ) );
do_action( 'npmp_event_repeat_resume', $e3 );
$ok( 'and makes 3 dates', 3 === count( $rig_dates( $e3 ) ), count( $rig_dates( $e3 ) ) );

echo "\nEdit one date, then this and later\n";
$dates = $rig_dates( $e1 );
$third = $dates[2]['id'];
$rig_classic( $third, array( 'post_title' => 'Only the third', 'save' => 'Update' ) );
$ok( 'an edit changes one date', 1 === count( array_filter( $dates, static function ( $d ) { return 'Only the third' === get_the_title( $d['id'] ); } ) ) );
$ok( 'and makes no more', 12 === count( $rig_dates( $e1 ) ) );
$before = array_column( $dates, 'start', 'id' );
$rig_classic( $third, array( 'post_title' => 'Third and later', 'npmp_event_start_time' => '18:15', 'npmp_event_end_time' => '19:00', 'npmp_repeat_apply' => '1', 'save' => 'Update' ) );
$after = $rig_dates( $e1 );
$bad   = array();
foreach ( $after as $i => $d ) {
	$late = $i >= 2;
	$t    = npmp_event_repeat_times( $d['id'] );
	$good = substr( $before[ $d['id'] ], 0, 10 ) === substr( $t[0], 0, 10 )
		&& ( $late ? ' 18:15:00' : ' 14:00:00' ) === substr( $t[0], 10 ) && ( $late ? ' 19:00:00' : ' 16:30:00' ) === substr( $t[1], 10 )
		&& ( 'Third and later' === get_the_title( $d['id'] ) ) === $late && 'publish' === $d['status'] && $rig_groups_of( $d['id'] ) === array( $rig_group );
	$good || $bad[] = $i . ':' . implode( '/', $t ) . ' ' . get_the_title( $d['id'] );
}
$ok( 'later dates get the title and times, keep their day, and the first two stay', 12 === count( $after ) && ! $bad, implode( ', ', $bad ) );
if ( $rig_pro ) {
	$rows = npmp_scheduled_emails_get_rows( 'event', $after[5]['id'] );
	$want = ( new DateTimeImmutable( $after[5]['start'], $london ) )->modify( '-7 days' )->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
	$ok( 'their emails move to the new time', $rows && $want === $rows[0]->send_at, $rows ? $rows[0]->send_at . ' not ' . $want : 'no rows' );
}

if ( $rig_ap ) {
	$copies = array_filter( array_column( array_merge( $rig_dates( $e1 ), $rig_dates( $e2 ), $rig_dates( $e3 ) ), 'id' ), 'npmp_event_repeat_is_copy' );
	$sent   = array();
	foreach ( $wpdb->get_col( "SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_activitypub_object_id'" ) as $object ) {
		$sent[] = preg_match( '/[?&]p=(\d+)/', $object, $m ) ? (int) $m[1] : 0;
	}
	$ok( 'followers got the first dates and no later one, edits included', in_array( $e1, $sent, true ) && in_array( $e2, $sent, true ) && 20 === count( $copies ) && ! array_intersect( $copies, $sent ), implode( ' ', $sent ) );
	$e8  = $rig_draft( 'Rig federate' );
	$box = $rig_outbox();
	$rig_classic( $e8, array( 'npmp_event_start_date' => $start, 'npmp_repeat' => array( 'freq' => 'weekly', 'ends' => 'count', 'count' => '4' ), 'publish' => 'Publish', 'post_status' => 'publish' ), 1, '?npmp_rig_federate=1' );
	$ok( 'without our setting on the copies they would get 4 for 4 dates', 4 === $rig_outbox() - $box, $rig_outbox() - $box );
}

echo "\nTrash later dates, add more\n";
$ok( 'a bad nonce is refused', false === ( $rig_ajax( $e1, 'trash', array(), null, 'nope' )['success'] ?? null ) );
wp_set_current_user( $rig_sub );
$sub_cookie = $rig_cookies( $rig_sub );
preg_match( '/' . preg_quote( LOGGED_IN_COOKIE, '/' ) . '=([^;]+)/', $sub_cookie, $m );
$_COOKIE[ LOGGED_IN_COOKIE ] = rawurldecode( $m[1] );
$sub_nonce = wp_create_nonce( 'npmp_event_repeat_' . $e1 );
unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
wp_set_current_user( $rig_uid );
$ok( 'a subscriber with a good nonce is refused', false === ( $rig_ajax( $e1, 'trash', array(), $sub_cookie, $sub_nonce )['success'] ?? null ) && 12 === count( $rig_dates( $e1 ) ) );
$res = $rig_ajax( $after[8]['id'], 'trash' );
$ok( 'three later dates move', ! empty( $res['success'] ) && 9 === count( $rig_dates( $e1 ) ), wp_json_encode( $res['data']['message'] ?? $res ) );
$ok( 'to the Trash, with their posts intact', 'trash' === get_post_status( $after[11]['id'] ) );
if ( $rig_pro ) {
	$live = array_filter( npmp_scheduled_emails_get_rows( 'event', $after[11]['id'] ), static function ( $r ) { return 'pending' === $r->status; } );
	$ok( 'and their emails stop', ! $live );
}
$res = $rig_ajax( $after[8]['id'], 'add', array( 'count' => 5 ) );
$now = $rig_dates( $e1 );
$ok( 'five more dates carry on the pattern', $rig_nth( $rig_first, 14, 'first monday' ) === $rig_days( $now ), implode( ' ', $rig_days( $now ) ) . ' ' . wp_json_encode( $res['data']['message'] ?? '' ) );
$ok( 'the box shows them', false !== strpos( $res['data']['html'] ?? '', 'Date 9 of 14' ) );

echo "\nLate emails: the first date is in 3 days, the email goes 7 days ahead\n";
$e4 = $rig_draft( 'Rig late' );
update_post_meta( $e4, '_npmp_event_start', gmdate( 'Y-m-d', strtotime( '+3 days' ) ) . ' 19:00:00' );
$rig_set( 'npmp_scheduled_email_defaults', array( 'enabled' => 1, 'minutes_before' => 21 * 1440, 'late_mode' => 'send', 'late_min_hours' => 1 ) );
update_post_meta( $e4, '_npmp_repeat', array( 'freq' => 'weekly', 'ends' => 'count', 'count' => 6 ) );
wp_update_post( array( 'ID' => $e4, 'post_status' => 'publish' ) );
npmp_scheduled_emails_sync_event( $e4 );
$got = array();
foreach ( $rig_dates( $e4 ) as $d ) {
	npmp_scheduled_emails_sync_event( $d['id'] );
	npmp_scheduled_emails_sync_event( $d['id'] );
	$rows  = npmp_scheduled_emails_get_rows( 'event', $d['id'] );
	$got[] = $rows ? $rows[0]->status . ( strtotime( $rows[0]->send_at . ' UTC' ) <= time() ? '-due' : '' ) : 'none';
}
$ok( 'the first follows the site\'s late rule, the past ones skip, and the rest wait', 6 === count( $got ) && 'pending-due' === $got[0] && ! in_array( 'pending-due', array_slice( $got, 1 ), true ) && array( 'pending', 'pending', 'pending' ) === array_slice( $got, 3 ), implode( ' ', $got ) );

echo "\n60 dates, all-day over two days, on the 31st rules\n";
$rig_set( 'npmp_scheduled_email_defaults', array( 'enabled' => 1, 'minutes_before' => 1440 ) );
$e5 = $rig_draft( 'Rig sixty' );
$t0 = microtime( true );
$r  = $rig_classic( $e5, array( 'npmp_event_start_date' => $start, 'npmp_event_start_time' => '', 'npmp_event_end_date' => gmdate( 'Y-m-d', strtotime( $start . ' +1 day' ) ), 'npmp_event_end_time' => '', 'npmp_repeat' => array( 'freq' => 'weekly', 'ends' => 'count', 'count' => '500' ), 'publish' => 'Publish', 'post_status' => 'publish' ) );
$d5 = $rig_dates( $e5 );
$ok( '500 becomes 60, in one request', 60 === count( $d5 ), count( $d5 ) );
printf( "        that request took %.2f s\n", $r[0][2] );
$t = npmp_event_repeat_times( $d5[59]['id'] );
$ok( 'the last one still runs two days', '00:00:00' === substr( $t[0], 11 ) && gmdate( 'Y-m-d', strtotime( substr( $t[0], 0, 10 ) . ' +1 day' ) ) . ' 23:59:00' === $t[1], implode( '/', $t ) );

echo "\nA request that runs out of time\n";
$e6 = $rig_draft( 'Rig slow' );
$rig_classic( $e6, array( 'npmp_event_start_date' => $start, 'npmp_repeat' => array( 'freq' => 'weekly', 'ends' => 'count', 'count' => '5' ), 'publish' => 'Publish', 'post_status' => 'publish' ), 1, '?npmp_rig_slow=1' );
$ok( 'leaves the rest to cron', count( $rig_dates( $e6 ) ) < 5 && in_array( $e6, $rig_crons( 'npmp_event_repeat_resume' ), true ), count( $rig_dates( $e6 ) ) );
do_action( 'npmp_event_repeat_resume', $e6 );
$ok( 'and cron finishes', 5 === count( $rig_dates( $e6 ) ), count( $rig_dates( $e6 ) ) );
$half = $rig_dates( $e6 )[3]['id'];
$wpdb->update( $wpdb->posts, array( 'post_status' => 'draft' ), array( 'ID' => $half ) );
clean_post_cache( $half );
update_post_meta( $half, '_npmp_series_making', '1' );
update_post_meta( $e6, '_npmp_series_todo', array( get_post_meta( $half, '_npmp_series_slot', true ) ) );
do_action( 'npmp_event_repeat_resume', $e6 );
$ok( 'a half-made date gets finished, not doubled', 5 === count( $rig_dates( $e6 ) ) && 'publish' === get_post_status( $half ) );

echo "\nLists and scheduled posts\n";
$list = $rig_http( array( array( admin_url( 'edit.php?post_type=npmp_event' ) ), array( admin_url( 'admin.php?page=npmp-events' ) ) ) );
$ok( 'All Events marks them', false !== strpos( $list[0][1], 'Repeats</span>' ) );
$ok( 'so does the Events Overview', false !== strpos( $list[1][1], '(Repeats)</span>' ) );
$e7     = $rig_draft( 'Rig future' );
$future = gmdate( 'Y-m-d H:i:s', time() + 5 * DAY_IN_SECONDS );
update_post_meta( $e7, '_npmp_event_start', $start . ' 09:00:00' );
update_post_meta( $e7, '_npmp_repeat', array( 'freq' => 'yearly', 'ends' => 'count', 'count' => 3 ) );
wp_update_post( array( 'ID' => $e7, 'post_status' => 'future', 'post_date' => get_date_from_gmt( $future ), 'post_date_gmt' => $future, 'edit_date' => true ) );
$d7 = $rig_dates( $e7 );
$ok( 'a scheduled event\'s dates are scheduled for the same moment', 3 === count( $d7 ) && array( 'future' ) === array_values( array_unique( array_column( $d7, 'status' ) ) ) && get_post( $d7[2]['id'] )->post_date_gmt === get_post( $e7 )->post_date_gmt, implode( ' ', array_column( $d7, 'status' ) ) );
wp_publish_post( $d7[2]['id'] );
$ok( 'publishing one later sends no "new event" email', ! in_array( $d7[2]['id'], $rig_crons( 'npmp_async_post_notification' ), true ) );

// Clean up.
$rig_all = $rig_made;
foreach ( $rig_made as $id ) {
	$sid = npmp_event_repeat_series_id( $id );
	if ( $sid ) {
		$rig_all = array_merge( $rig_all, array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_npmp_series_id' AND meta_value = %s", $sid ) ) ) );
	}
}
if ( ! getenv( 'NPMP_RIG_KEEP' ) ) {
	foreach ( array_unique( $rig_all ) as $id ) {
		wp_clear_scheduled_hook( 'npmp_event_repeat_resume', array( $id ) );
		wp_clear_scheduled_hook( 'npmp_async_post_notification', array( $id, '_npmp_notify_events' ) );
		wp_delete_post( $id, true );
	}
	wp_delete_attachment( $rig_pic, true );
	wp_delete_term( $rig_cat, 'npmp_event_category' );
	wp_delete_term( (int) $rig_tag['term_id'], 'npmp_event_tag' );
	$rig_pro ? wp_delete_term( $rig_group, 'npmp_group' ) : $wpdb->query( $wpdb->prepare( "DELETE t, tt FROM {$wpdb->terms} t JOIN {$wpdb->term_taxonomy} tt USING ( term_id ) WHERE t.term_id = %d", $rig_group ) );
}
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $rig_author, $rig_uid );
wp_delete_user( $rig_sub );
unlink( $rig_mu ); // phpcs:ignore
foreach ( $rig_keep as $name => $value ) {
	null === $value ? delete_option( $name ) : update_option( $name, $value );
}
printf( "\n%d passed, %d failed\n", $passes, $fails );
exit( $fails ? 1 : 0 );
