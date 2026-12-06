<?php
/**
 * Runs the real post notification, event notification, and weekly digest
 * senders against stub WordPress and prints every email they hand to
 * npmp_send_mail() as JSON. tests/test-email-wrapper.php runs it once per
 * setup in its own PHP process, so release 2026.12.2's file
 * (tests/fixtures/email-main-preferences.php.txt) and today's file can each
 * define the same functions.
 *
 * Usage: php tests/email-wrapper-harness.php <main|now> <json options>
 * Options: wrapper (null = no row, 0, 1), powered (0|1), accent ('' or hex),
 * filter (null, true, false: what an npmp_email_wrapper_enabled callback returns).
 *
 * Not a test on its own (no test- prefix), so scripts/ci-gates.sh skips it.
 */

$npmp_h_src  = isset( $argv[1] ) ? $argv[1] : 'now';
$npmp_h_opts = isset( $argv[2] ) ? json_decode( $argv[2], true ) : array();
$npmp_h_opts = is_array( $npmp_h_opts ) ? $npmp_h_opts : array();

define( 'ABSPATH', __DIR__ . '/' );

$GLOBALS['h_options'] = array(
	'npmp_enable_weekly_digest' => 1,
	'npmp_powered_by_optin'     => ! empty( $npmp_h_opts['powered'] ) ? 1 : 0,
	'date_format'               => 'F j, Y',
	'time_format'               => 'g:i a',
);
if ( array_key_exists( 'wrapper', $npmp_h_opts ) && null !== $npmp_h_opts['wrapper'] ) {
	$GLOBALS['h_options']['npmp_email_wrapper'] = (int) $npmp_h_opts['wrapper'];
}
if ( ! empty( $npmp_h_opts['accent'] ) ) {
	$GLOBALS['h_options']['npmp_forms_accent'] = $npmp_h_opts['accent'];
}
$GLOBALS['h_mail']    = array();
$GLOBALS['h_filters'] = array();

if ( array_key_exists( 'filter', $npmp_h_opts ) && null !== $npmp_h_opts['filter'] ) {
	$npmp_h_filter_value = (bool) $npmp_h_opts['filter'];
	$GLOBALS['h_filters']['npmp_email_wrapper_enabled'][] = static function ( $on, $context ) use ( $npmp_h_filter_value ) {
		$GLOBALS['h_contexts'][] = $context;
		return $npmp_h_filter_value;
	};
}

function add_action( $hook, $callback, $priority = 10, $args = 1 ) {}
function add_shortcode( $tag, $callback ) {}
function add_filter( $hook, $callback, $priority = 10, $args = 1 ) {}
function remove_filter( $hook, $callback, $priority = 10 ) {}
function apply_filters( $hook, $value, ...$args ) {
	foreach ( isset( $GLOBALS['h_filters'][ $hook ] ) ? $GLOBALS['h_filters'][ $hook ] : array() as $cb ) {
		$value = $cb( $value, ...$args );
	}
	return $value;
}
function get_option( $name, $default = false ) {
	return array_key_exists( $name, $GLOBALS['h_options'] ) ? $GLOBALS['h_options'][ $name ] : $default;
}
function update_option( $name, $value, $autoload = null ) {
	$GLOBALS['h_options'][ $name ] = $value;
	return true;
}
function add_option( $name, $value = '', $deprecated = '', $autoload = null ) {
	if ( array_key_exists( $name, $GLOBALS['h_options'] ) ) {
		return false;
	}
	$GLOBALS['h_options'][ $name ] = $value;
	return true;
}
function delete_option( $name ) {
	unset( $GLOBALS['h_options'][ $name ] );
	return true;
}
function __( $t, $d = null ) {
	return $t;
}
function esc_html__( $t, $d = null ) {
	return htmlspecialchars( $t, ENT_QUOTES, 'UTF-8' );
}
function esc_html( $t ) {
	return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' );
}
function esc_attr( $t ) {
	return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' );
}
function esc_url( $u ) {
	return str_replace( '&', '&#038;', (string) $u );
}
function add_query_arg( $args, $url ) {
	return $url . '?' . http_build_query( $args );
}
function wp_strip_all_tags( $t ) {
	return trim( strip_tags( (string) $t ) );
}
function strip_shortcodes( $t ) {
	return preg_replace( '/\[[^\]]+\]/', '', (string) $t );
}
function wp_trim_words( $t, $n = 55 ) {
	$w = preg_split( '/\s+/', trim( (string) $t ) );
	return count( $w ) > $n ? implode( ' ', array_slice( $w, 0, $n ) ) . '&hellip;' : implode( ' ', $w );
}
function is_email( $e ) {
	return false !== strpos( (string) $e, '@' );
}
function sanitize_email( $e ) {
	return strtolower( trim( (string) $e ) );
}
function get_bloginfo( $what ) {
	return 'language' === $what ? 'en-US' : 'Riverside Friends & Neighbors';
}
function wp_timezone() {
	return new DateTimeZone( 'America/Los_Angeles' );
}
function wp_date( $format, $ts ) {
	return ( new DateTimeImmutable( '@' . $ts ) )->setTimezone( wp_timezone() )->format( $format );
}
function current_time( $type ) {
	return '2026-12-06 09:00:00';
}
function wp_schedule_single_event() {}
function wp_schedule_event() {}
function wp_next_scheduled() {
	return false;
}
function wp_clear_scheduled_hook() {}
function update_meta_cache() {}

// One post, one event, and two contacts. The owner's post carries its own
// inline colors and a link with no color, so a restyle would show.
$GLOBALS['h_posts'] = array(
	11 => (object) array(
		'ID'           => 11,
		'post_type'    => 'post',
		'post_status'  => 'publish',
		'post_title'   => 'Spring <b>Cleanup</b> & "Potluck"',
		'post_content' => '<p style="color:#7c2d12;background:#fef3c7">Bring gloves.</p> [gallery ids="1,2"] Sign up at <a href="https://example.org/s">the table</a>.',
	),
	12 => (object) array(
		'ID'           => 12,
		'post_type'    => 'npmp_event',
		'post_status'  => 'publish',
		'post_title'   => 'Board Meeting',
		'post_content' => 'Agenda: budget, garden, and the fall drive.',
	),
	101 => (object) array( 'ID' => 101, 'post_title' => 'Ana Lopez' ),
	102 => (object) array( 'ID' => 102, 'post_title' => 'ben@example.org' ),
);
$GLOBALS['h_meta'] = array(
	101 => array( 'npmp_email' => 'ana@example.org' ),
	102 => array( 'npmp_email' => 'ben@example.org' ),
	12  => array( '_npmp_event_start' => '2026-12-10 18:30:00' ),
);
function get_post( $id ) {
	return isset( $GLOBALS['h_posts'][ $id ] ) ? $GLOBALS['h_posts'][ $id ] : null;
}
function get_posts( $args ) {
	if ( 'npmp_contact' === $args['post_type'] ) {
		return array( 101, 102 );
	}
	if ( 'post' === $args['post_type'] ) {
		return array( $GLOBALS['h_posts'][11] );
	}
	return array( $GLOBALS['h_posts'][12] );
}
function get_post_meta( $id, $key, $single = false ) {
	return isset( $GLOBALS['h_meta'][ $id ][ $key ] ) ? $GLOBALS['h_meta'][ $id ][ $key ] : '';
}
function get_the_title( $id ) {
	return $GLOBALS['h_posts'][ $id ]->post_title;
}
function get_permalink( $p ) {
	$id = is_object( $p ) ? $p->ID : (int) $p;
	return 'https://example.org/?p=' . $id . '&ref=email';
}

// The reader's footer as can-spam-shortcode.php builds it: the owner's saved
// footer, our Powered by line when the owner opted in, then the preferences link.
function npmp_email_recipient_footer( $email ) {
	return '<p style="color:#334155">Riverside Friends &amp; Neighbors, 1 Main St</p>'
		. '<p><a href="https://example.org/unsub?e=' . rawurlencode( $email ) . '">Unsubscribe</a></p>'
		. npmp_powered_by_html( 'email' )
		. '<p class="npmp-footer-preferences"><a href="https://example.org/prefs?e=' . rawurlencode( $email ) . '">Manage your email preferences</a></p>';
}
function npmp_get_list_unsubscribe_headers( $email ) {
	return array( 'List-Unsubscribe: <https://example.org/unsub?e=' . rawurlencode( $email ) . '>' );
}
function npmp_send_mail( $to, $subject, $message, $headers = '' ) {
	$GLOBALS['h_mail'][] = array(
		'to'      => $to,
		'subject' => $subject,
		'body'    => $message,
		'headers' => $headers,
	);
	return true;
}
function npmp_mail_queue_batch_continues() {
	return true;
}
function npmp_queue_recheck_send( $table, $id, $contact_id, $flag ) {
	return array(
		'row'     => 'pending',
		'contact' => null,
	);
}

/** Enough of $wpdb for the digest queue. */
class H_WPDB {
	public $prefix = 'wp_';
	public $posts  = 'wp_posts';
	public $queued = array();
	public function prepare( $sql, ...$args ) {
		return $sql;
	}
	public function query( $sql ) {
		if ( 0 === strpos( $sql, 'INSERT' ) ) {
			$this->queued = array(
				(object) array( 'id' => 1, 'email' => 'ana@example.org' ),
				(object) array( 'id' => 2, 'email' => 'ben@example.org' ),
			);
		}
		return 1;
	}
	public function get_results( $sql ) {
		return $this->queued;
	}
	public function get_var( $sql ) {
		return 0;
	}
	public function delete() {
		return 1;
	}
	public function update() {
		return 1;
	}
}
$GLOBALS['wpdb'] = new H_WPDB();

$npmp_h_root = dirname( __DIR__ );
require $npmp_h_root . '/includes/npmp-forms-accent.php';
if ( 'main' === $npmp_h_src ) {
	require __DIR__ . '/fixtures/email-main-powered-by.php.txt';
	require __DIR__ . '/fixtures/email-main-preferences.php.txt';
} else {
	require $npmp_h_root . '/includes/npmp-powered-by.php';
	require $npmp_h_root . '/includes/npmp-email-wrapper.php';
	require $npmp_h_root . '/includes/npmp-subscription-preferences.php';
}

npmp_process_post_notification( 11, '_npmp_notify_posts' );
npmp_process_post_notification( 12, '_npmp_notify_events' );
npmp_process_weekly_digest();
npmp_drain_digest_batch();

echo json_encode(
	array(
		'mail'     => $GLOBALS['h_mail'],
		'contexts' => isset( $GLOBALS['h_contexts'] ) ? $GLOBALS['h_contexts'] : array(),
	)
);
