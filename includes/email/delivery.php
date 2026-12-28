<?php
/**
 * What happened to each email we handed off: the reason a send failed, the
 * IDs the mail server gave a send it took, and the daily sending limit.
 *
 * @package NonprofitManager
 */

defined( 'ABSPATH' ) || exit;

/**
 * What happened to the npmp_send_mail() call in progress, or the last one.
 *
 * @param array|null $set Values to change, or null to read. Pass an empty
 *                        array to start over.
 * @return array{error:string,message_id:string,server_id:string,via:string,main_error:string,unsent:bool}
 *         error      Why the send failed, '' when it didn't.
 *         message_id The email's Message-ID header, without the < and >.
 *         server_id  The ID the SMTP server gave the email, such as Postfix's
 *                    queue ID, '' when it gave none.
 *         via        'main', or 'backup' when an add-on's fallback sent it.
 *         main_error Why the main server refused an email the fallback sent.
 *         unsent     After a failure, whether we know nobody got a copy. A
 *                    server that went quiet may have sent the email on.
 */
function npmp_mail_last_send( $set = null ) {
	static $last = null;
	$blank = array(
		'error'      => '',
		'message_id' => '',
		'server_id'  => '',
		'via'        => 'main',
		'main_error' => '',
		'unsent'     => false,
	);
	if ( null === $last || array() === $set ) {
		$last = $blank;
	}
	if ( is_array( $set ) ) {
		$last = array_merge( $last, array_intersect_key( $set, $blank ) );
	}
	return $last;
}

/**
 * Send the next npmp_send_mail() email through the fallback alone, for an
 * address the main mail server already gave up on.
 *
 * It covers one email: reading the value clears it.
 *
 * @param string|null $reason Why the main server is out, '' for no reason, or
 *                            null to read.
 * @return string|null The value before this call, null for a normal send.
 */
function npmp_mail_skip_main( $reason = null ) {
	static $next = null;
	$was  = $next;
	$next = $reason;
	return $was;
}

/**
 * A mail server's words as one plain line, at most 500 characters.
 *
 * @param string $text Raw text.
 * @return string
 */
function npmp_mail_clean_reason( $text ) {
	$text = wp_check_invalid_utf8( (string) $text, true );
	// An address comes in angle brackets, which a tag stripper would eat.
	$text = preg_replace( '/<([^<>\s]+@[^<>\s]+)>/', '$1', $text );
	$text = trim( (string) preg_replace( '/[\s\x00-\x1F\x7F]+/u', ' ', wp_strip_all_tags( $text ) ) );
	return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, 500 ) : substr( $text, 0, 500 );
}

/**
 * Use our SMTP client for our own email, so we hear why a server refused a
 * recipient. A client another plugin put in place stays.
 *
 * @param PHPMailer\PHPMailer\PHPMailer $phpmailer Mailer.
 * @return void
 */
function npmp_mail_watch_smtp( $phpmailer ) {
	if ( ! npmp_is_internal_mail_send() || ! method_exists( $phpmailer, 'getSMTPInstance' ) ) {
		return;
	}
	$smtp = $phpmailer->getSMTPInstance();
	if ( is_object( $smtp ) && 'PHPMailer\\PHPMailer\\SMTP' === get_class( $smtp ) && ! $smtp->connected() ) {
		require_once __DIR__ . '/class-npmp-smtp.php';
		$smtp = new NPMP_SMTP();
		$phpmailer->setSMTPInstance( $smtp );
	}
	if ( $smtp instanceof NPMP_SMTP ) {
		$smtp->npmp_reset();
	}
}
add_action( 'phpmailer_init', 'npmp_mail_watch_smtp', 20 );

/**
 * Start over before a new email, since WordPress reuses one mailer for the
 * whole request and a provider's API never touches the mailer.
 *
 * @return void
 */
function npmp_mail_start_send() {
	global $phpmailer;
	npmp_mail_last_send( array() );
	$smtp = is_object( $phpmailer ) && method_exists( $phpmailer, 'getSMTPInstance' ) ? $phpmailer->getSMTPInstance() : null;
	if ( $smtp instanceof NPMP_SMTP ) {
		$smtp->npmp_reset();
	}
}

/**
 * Keep the reason WordPress or PHPMailer gave for a failed send.
 *
 * PHPMailer's exception says "data not accepted" and leaves the server's own
 * words in ErrorInfo, so the longer of the two wins when it has both.
 *
 * @param WP_Error $error From wp_mail().
 * @return void
 */
function npmp_mail_note_failure( $error ) {
	if ( ! npmp_is_internal_mail_send() ) {
		return;
	}
	global $phpmailer;
	$reason = npmp_mail_clean_reason( $error->get_error_message() );
	$data   = $error->get_error_data();
	if ( is_array( $data ) && isset( $data['npmp_unsent'] ) ) {
		// A provider's API, which never touched WordPress's mailer.
		npmp_mail_last_send(
			array(
				'error'  => $reason,
				'unsent' => (bool) $data['npmp_unsent'],
			)
		);
		return;
	}
	$detail = is_object( $phpmailer ) && isset( $phpmailer->ErrorInfo ) ? npmp_mail_clean_reason( $phpmailer->ErrorInfo ) : '';
	if ( '' !== $detail && ( '' === $reason || ( strlen( $detail ) > strlen( $reason ) && 0 === strpos( $detail, rtrim( $reason, '. ' ) ) ) ) ) {
		$reason = $detail;
	}
	// The same answer with its codes, when the server refused the recipient.
	$smtp = is_object( $phpmailer ) && 'smtp' === ( $phpmailer->Mailer ?? '' ) && method_exists( $phpmailer, 'getSMTPInstance' ) ? $phpmailer->getSMTPInstance() : null;
	if ( $smtp instanceof NPMP_SMTP && '' !== $smtp->npmp_refused ) {
		$reason = npmp_mail_clean_reason( $smtp->npmp_refused );
	}
	$by_smtp = is_object( $phpmailer ) && 'smtp' === ( $phpmailer->Mailer ?? '' );
	npmp_mail_last_send(
		array(
			'error'  => $reason,
			// PHP's own mailer says no before it sends. Over SMTP, we know only
			// with our client.
			'unsent' => $by_smtp ? $smtp instanceof NPMP_SMTP && ! $smtp->npmp_maybe_taken : true,
		)
	);
}
add_action( 'wp_mail_failed', 'npmp_mail_note_failure', 5 );

/**
 * Keep the IDs of an email the mail server took, and count it toward the
 * daily limit.
 *
 * @return void
 */
function npmp_mail_note_success() {
	if ( ! npmp_is_internal_mail_send() ) {
		// WordPress's own notices and other plugins' mail use the same mail
		// server, so they use up the same daily limit.
		npmp_email_count_send();
		return;
	}
	global $phpmailer;
	if ( ! is_object( $phpmailer ) || ! method_exists( $phpmailer, 'getLastMessageID' ) ) {
		return;
	}
	$server_id = '';
	if ( 'smtp' === ( $phpmailer->Mailer ?? '' ) && method_exists( $phpmailer, 'getSMTPInstance' ) ) {
		$smtp      = $phpmailer->getSMTPInstance();
		$server_id = is_object( $smtp ) && method_exists( $smtp, 'getLastTransactionID' ) ? $smtp->getLastTransactionID() : '';
	}
	npmp_mail_last_send(
		array(
			'message_id' => substr( trim( (string) $phpmailer->getLastMessageID(), " \t<>" ), 0, 191 ),
			'server_id'  => is_string( $server_id ) ? substr( trim( $server_id ), 0, 100 ) : '',
		)
	);
}
add_action( 'wp_mail_succeeded', 'npmp_mail_note_success', 5 );

/* =========================================================================
 * Daily limit
 * ====================================================================== */

/**
 * The most emails the site may send in 24 hours, 0 for no limit.
 *
 * @return int
 */
function npmp_email_daily_cap() {
	return max( 0, (int) get_option( 'npmp_email_daily_cap', 0 ) );
}

/**
 * How many emails went out in the last 24 hours, from hourly counts. An hour
 * counts until all of it is more than 24 hours old, so we run up to an hour
 * late and never early.
 *
 * @param array $hours Counts by hour number (Unix time / 3600).
 * @param int   $now   Unix time.
 * @return int
 */
function npmp_email_sent_since( $hours, $now ) {
	$first = (int) floor( $now / 3600 ) - 24;
	$total = 0;
	foreach ( (array) $hours as $hour => $count ) {
		if ( (int) $hour >= $first ) {
			$total += max( 0, (int) $count );
		}
	}
	return $total;
}

/**
 * Count one email the main mail server took. Only while a limit is set, so a
 * site without one writes nothing.
 *
 * @return void
 */
function npmp_email_count_send() {
	if ( ! npmp_email_daily_cap() ) {
		return;
	}
	$now   = (int) floor( time() / 3600 );
	$hours = npmp_email_sent_hours();
	$keep  = array();
	foreach ( $hours as $hour => $count ) {
		if ( (int) $hour >= $now - 24 ) {
			$keep[ (int) $hour ] = (int) $count;
		}
	}
	$keep[ $now ] = ( $keep[ $now ] ?? 0 ) + 1;
	update_option( 'npmp_email_sent_hours', $keep, false );
}

/**
 * The hourly counts, read past this request's cache, since another cron run
 * may have sent since.
 *
 * @return array
 */
function npmp_email_sent_hours() {
	wp_cache_delete( 'npmp_email_sent_hours', 'options' );
	$hours = get_option( 'npmp_email_sent_hours', array() );
	return is_array( $hours ) ? $hours : array();
}

/**
 * How many more emails the daily limit allows right now.
 *
 * Newsletters, the weekly digest, and post and event notifications wait for
 * room. Receipts, sign-up confirmations, and other one-off email always go
 * out, and they count.
 *
 * @return int|null Null when there's no limit.
 */
function npmp_email_daily_room() {
	$cap = npmp_email_daily_cap();
	if ( ! $cap ) {
		return null;
	}
	return max( 0, $cap - npmp_email_sent_since( npmp_email_sent_hours(), time() ) );
}
