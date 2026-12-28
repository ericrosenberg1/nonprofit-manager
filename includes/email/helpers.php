<?php
/**
 * Shared helpers for Nonprofit Manager email handling.
 *
 * @package NonprofitManager
 */

defined( 'ABSPATH' ) || exit;

/**
 * Default email settings.
 *
 * @return array
 */
function npmp_email_default_settings() {
	return array(
		'provider'        => 'wordpress',
		'from_email'      => get_option( 'admin_email' ) ?: 'noreply@example.com',
		'from_name'       => get_option( 'blogname' ) ?: 'Nonprofit Manager',
		'force_from'      => 1,
		// Off by default: the From above rewrites only Nonprofit Manager's
		// own mail. On, it rewrites every wp_mail() message on the site.
		'from_all_mail'   => 0,
		'set_return_path' => 1,
		'smtp'            => array(
			'host'       => '',
			'port'       => 587,
			'encryption' => 'tls',
			'auth'       => 1,
			'username'   => '',
			'password'   => '',
			'auto_tls'   => 1,
		),
		'aws'             => array(
			'region' => 'us-east-1',
			'port'   => 587,
		),
	);
}

/**
 * Retrieve email settings (with migration from legacy options).
 *
 * @return array
 */
function npmp_email_get_settings() {
	$settings = get_option( 'npmp_email_settings' );

	if ( ! is_array( $settings ) ) {
		$settings = npmp_email_default_settings();
		npmp_email_migrate_legacy_settings( $settings );
	} else {
		$defaults           = npmp_email_default_settings();
		$settings           = wp_parse_args( $settings, $defaults );
		$settings['smtp']   = wp_parse_args( $settings['smtp'] ?? array(), $defaults['smtp'] );
		$settings['aws']    = wp_parse_args( $settings['aws'] ?? array(), $defaults['aws'] );

		// Validate provider. SparkPost left in 2026.09.20 (Pro dropped its
		// sender in 2026.05.9), so a saved 'sparkpost' reads as WordPress
		// default mail, which is what those sites were already getting.
		$valid_providers = array( 'wordpress', 'smtp', 'aws_ses', 'brevo', 'sendgrid', 'mailgun', 'postmark' );
		$settings['provider'] = in_array( $settings['provider'] ?? '', $valid_providers, true )
			? $settings['provider']
			: 'wordpress';
	}

	// Ensure all values have proper defaults to prevent null errors
	$settings['from_name']  = ! empty( $settings['from_name'] ) ? $settings['from_name'] : ( get_option( 'blogname' ) ?: 'Nonprofit Manager' );
	$settings['from_email'] = ! empty( $settings['from_email'] ) ? $settings['from_email'] : ( get_option( 'admin_email' ) ?: 'noreply@example.com' );
	$settings['provider']   = ! empty( $settings['provider'] ) ? $settings['provider'] : 'wordpress';

	// Ensure nested arrays have defaults
	if ( ! isset( $settings['smtp'] ) || ! is_array( $settings['smtp'] ) ) {
		$settings['smtp'] = array();
	}
	$smtp_defaults = npmp_email_default_settings()['smtp'];
	foreach ( $smtp_defaults as $key => $default_value ) {
		// Ensure each SMTP value is never null
		if ( ! isset( $settings['smtp'][ $key ] ) || is_null( $settings['smtp'][ $key ] ) ) {
			$settings['smtp'][ $key ] = $default_value;
		}
		// Ensure string values are actually strings, not null
		if ( is_string( $default_value ) && ! is_string( $settings['smtp'][ $key ] ) ) {
			$settings['smtp'][ $key ] = (string) $settings['smtp'][ $key ];
		}
	}

	if ( ! isset( $settings['aws'] ) || ! is_array( $settings['aws'] ) ) {
		$settings['aws'] = array();
	}
	$settings['aws']['region'] = $settings['aws']['region'] ?? 'us-east-1';
	$settings['aws']['port']   = in_array( (int) ( $settings['aws']['port'] ?? 587 ), npmp_email_get_aws_smtp_ports(), true ) ? (int) $settings['aws']['port'] : 587;

	return $settings;
}

/**
 * Persist settings to the database.
 *
 * @param array $settings Sanitised settings.
 * @return void
 */
function npmp_email_update_settings( $settings ) {
	update_option( 'npmp_email_settings', $settings );
}

/**
 * Clean a password typed on Email Settings without changing it.
 *
 * We used sanitize_text_field() here, and it's for text, not secrets. With
 * it we saved a password typed as "ab%41cd<ef>  gh" as "abcd gh" (percent
 * escapes and anything shaped like a tag come out, runs of spaces fold into
 * one), and every send failed to log in. Here we drop only control
 * characters, line breaks included, so none can reach a mail header, and the
 * spaces at either end.
 *
 * @param mixed $value Unslashed input.
 * @return string
 */
function npmp_email_clean_secret( $value ) {
	if ( ! is_scalar( $value ) ) {
		return '';
	}
	return trim( (string) preg_replace( '/[\x00-\x1F\x7F]/', '', (string) $value ) );
}

/**
 * Tracks whether execution is currently inside a Nonprofit Manager-originated
 * wp_mail() call. Backed by a counter rather than a bool so a reentrant
 * wp_mail() call (e.g. a hook fired during a send that itself sends mail)
 * doesn't clear the flag early while the outer send is still in progress.
 *
 * @param int $delta Amount to adjust the depth by (0 to just read it).
 * @return int Current depth.
 */
function npmp_mail_send_depth( $delta = 0 ) {
	static $depth = 0;
	$depth += $delta;
	return $depth;
}

/**
 * Whether the current call stack is inside an npmp_send_mail() call.
 * npmp_email_filter_from_address()/_name() in smtp.php use this so the
 * force_from setting only rewrites mail this plugin sends, not every
 * wp_mail() call on the site (core notifications, other plugins, etc).
 *
 * @return bool
 */
function npmp_is_internal_mail_send() {
	return npmp_mail_send_depth( 0 ) > 0;
}

/**
 * Whether the configured From name and address belong on the message being
 * sent right now: always for Nonprofit Manager's own mail, and for every
 * message on the site only when the admin turned on "Send all site email from
 * this address". Core notices and other plugins' mail keep their own From
 * otherwise, even though the SMTP connection still carries them.
 *
 * @param array|null $settings Email settings, read fresh when omitted.
 * @return bool
 */
function npmp_email_from_applies( $settings = null ) {
	if ( npmp_is_internal_mail_send() ) {
		return true;
	}

	if ( null === $settings ) {
		$settings = npmp_email_get_settings();
	}

	return ! empty( $settings['from_all_mail'] );
}

/**
 * Whether an address is on this site's own domain, or a parent or subdomain.
 *
 * @param string $email Address.
 * @return bool
 */
function npmp_email_from_is_on_site_domain( $email ) {
	$domain = strtolower( (string) substr( (string) strrchr( (string) $email, '@' ), 1 ) );
	$host   = preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
	if ( '' === $domain || '' === $host || false === strpos( $domain, '.' ) ) {
		return false;
	}
	return $domain === $host || str_ends_with( $host, '.' . $domain ) || str_ends_with( $domain, '.' . $host );
}

/**
 * Send mail as Nonprofit Manager. Use this instead of calling wp_mail()
 * directly anywhere in the plugin, so the force_from setting (see
 * includes/email/smtp.php) only ever rewrites the plugin's own mail.
 *
 * @param string|array $to          Recipient(s).
 * @param string       $subject     Subject line.
 * @param string       $message     Message body.
 * @param string|array $headers     Optional headers.
 * @param string|array $attachments Optional attachments.
 * @return bool Whether the email was sent successfully.
 */
function npmp_send_mail( $to, $subject, $message, $headers = '', $attachments = array() ) {
	npmp_mail_send_depth( 1 );
	npmp_mail_from_name_override( npmp_mail_header_from_name( $headers ) );
	npmp_mail_start_send();
	$skip = npmp_mail_skip_main();
	try {
		if ( null !== $skip ) {
			npmp_mail_last_send(
				array(
					'error'  => $skip,
					'unsent' => true,
				)
			);
		} elseif ( wp_mail( $to, $subject, $message, $headers, $attachments ) ) {
			npmp_email_count_send();
			return true;
		} elseif ( '' === npmp_mail_last_send()['error'] ) {
			npmp_mail_last_send( array( 'error' => __( 'WordPress couldn\'t send this email and gave no reason.', 'nonprofit-manager' ) ) );
		}

		/**
		 * Filter a send that failed, to try it another way. Pro sends it
		 * through the backup SMTP server here. Return true once it's sent.
		 *
		 * @param bool  $sent Whether a fallback sent the email.
		 * @param array $mail to, subject, message, headers, attachments, as
		 *                    passed to wp_mail().
		 */
		$refused = npmp_mail_last_send()['error'];
		$sent    = (bool) apply_filters( 'npmp_mail_fallback', false, compact( 'to', 'subject', 'message', 'headers', 'attachments' ) );
		if ( $sent ) {
			npmp_mail_last_send( array( 'error' => '', 'via' => 'backup', 'main_error' => $refused ) );
		}
		return $sent;
	} finally {
		npmp_mail_from_name_override( false );
		npmp_mail_send_depth( -1 );
	}
}

/**
 * The sender name the npmp_send_mail() call in progress asked for, or ''.
 *
 * A caller that passes a "From: Art Group <hello@example.org>" header keeps
 * that display name, while the configured From address still applies, so SPF
 * and DKIM keep passing. Pro uses this for each group's sender name, and its
 * API senders read it too. Calls nest, so this keeps a stack.
 *
 * @param string|false|null $set A name to push, false to pop, null to read.
 * @return string
 */
function npmp_mail_from_name_override( $set = null ) {
	static $stack = array();
	if ( null === $set ) {
		return $stack ? (string) end( $stack ) : '';
	}
	if ( false === $set ) {
		array_pop( $stack );
		return '';
	}
	$stack[] = (string) $set;
	return (string) $set;
}

/**
 * The display name in a "From: Name <address>" header, or ''.
 *
 * @param string|array $headers Headers as wp_mail() takes them.
 * @return string
 */
function npmp_mail_header_from_name( $headers ) {
	$lines = is_array( $headers ) ? $headers : preg_split( '/\r\n|\r|\n/', (string) $headers );
	foreach ( (array) $lines as $line ) {
		if ( preg_match( '/^\s*From:\s*(.*?)\s*<[^>]+>\s*$/i', (string) $line, $m ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- wp_strip_all_tags() also drops the text inside script and style tags, which changes the From name.
			$name = trim( preg_replace( '/[\r\n]+/', ' ', strip_tags( $m[1] ) ), " \t\"'" );
			return $name;
		}
	}
	return '';
}

/**
 * Take a send queue's run lock, or say another run holds it.
 *
 * The newsletter and digest queues drain on a per-minute cron. WordPress's
 * own cron lock lasts 60 seconds and a system cron running
 * `wp cron event run --due-now` skips it, so a slow batch could overlap the
 * next tick and both runs read the same pending rows and mailed them twice.
 * INSERT IGNORE on the options table is atomic, so only one run gets the row.
 * A lock older than $ttl seconds belongs to a run that died and is taken over.
 * The row holds the time this run last wrote it, and the run remembers that
 * stamp, so it can keep the lock fresh (npmp_mail_queue_lock_refresh()) and
 * release only its own lock.
 *
 * @param string $name Queue name, e.g. 'newsletter'.
 * @param int    $ttl  Seconds before a held lock counts as stale.
 * @return bool True when this run holds the lock.
 */
function npmp_mail_queue_lock( $name, $ttl = 300 ) {
	global $wpdb;
	$option = 'npmp_queue_lock_' . sanitize_key( $name );
	$stamp  = (string) time();

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic lock, must skip the options cache.
	$got = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} ( option_name, option_value, autoload ) VALUES ( %s, %s, 'no' )", $option, $stamp ) );
	if ( $got ) {
		npmp_mail_queue_lock_stamp( $name, $stamp );
		return true;
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Read the live lock, not a cached copy.
	$since = (int) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $option ) );
	if ( $since && $since > time() - (int) $ttl ) {
		return false;
	}

	// Stale. Take it over only if nobody else did in the meantime.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Compare-and-swap on the lock row.
	$got = (bool) $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", $stamp, $option, (string) $since ) );
	if ( $got ) {
		npmp_mail_queue_lock_stamp( $name, $stamp );
	}
	return $got;
}

/**
 * The stamp this request last wrote into a lock it holds.
 *
 * '' means this request never took the lock, and 'lost' means another run
 * took it over as stale.
 *
 * @param string      $name  Queue name.
 * @param string|null $stamp A stamp to remember, '' to forget, null to read.
 * @return string
 */
function npmp_mail_queue_lock_stamp( $name, $stamp = null ) {
	static $stamps = array();
	$key = sanitize_key( $name );
	if ( '' === $stamp ) {
		unset( $stamps[ $key ] );
	} elseif ( null !== $stamp ) {
		$stamps[ $key ] = (string) $stamp;
	}
	return $stamps[ $key ] ?? '';
}

/**
 * Write the time into a lock this request holds, so it stays fresh through a
 * long run, or learn that another run took it over.
 *
 * A run that outlives the lock's $ttl looks dead to the next cron tick, which
 * takes the lock and reads the same pending rows. Refreshing the lock while
 * the run still works stops that.
 *
 * @param string $name Queue name.
 * @return bool True while this run still holds the lock.
 */
function npmp_mail_queue_lock_refresh( $name ) {
	global $wpdb;
	$held = npmp_mail_queue_lock_stamp( $name );
	if ( '' === $held || 'lost' === $held ) {
		return false;
	}
	$stamp = (string) time();
	if ( $stamp === $held ) {
		return true;
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Compare-and-swap on the lock row.
	$changed = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", $stamp, 'npmp_queue_lock_' . sanitize_key( $name ), $held ) );
	npmp_mail_queue_lock_stamp( $name, $changed ? $stamp : 'lost' );
	return (bool) $changed;
}

/**
 * Whether a queue batch may send one more message.
 *
 * The run lock goes stale after 300 seconds. A batch stops once it has worked
 * $budget seconds, so it ends well inside that, and it refreshes its lock
 * every 30 seconds in case one slow send carries it past the budget. It stops
 * as soon as another run holds the lock.
 *
 * @param string $name    Queue name, as passed to npmp_mail_queue_lock().
 * @param float  $started microtime( true ) when the batch began.
 * @param float  $budget  Seconds of work the batch may use.
 * @return bool
 */
function npmp_mail_queue_batch_continues( $name, $started, $budget ) {
	if ( microtime( true ) - (float) $started >= (float) $budget ) {
		return false;
	}
	$held = npmp_mail_queue_lock_stamp( $name );
	if ( 'lost' === $held ) {
		return false;
	}
	if ( '' !== $held && time() - (int) $held >= 30 ) {
		return npmp_mail_queue_lock_refresh( $name );
	}
	return true;
}

/**
 * Read one queue row and its contact fresh, right before a send.
 *
 * A drain reads its batch and the contacts once, then sends for up to 240
 * seconds. In that time an admin can erase a contact (the queue row goes with
 * a privacy erase), a reader can unsubscribe, or another request can settle
 * the row. This is one query on the queue table's primary key, joined to the
 * contact's post and its status meta by primary key, so the drain can skip a
 * reader who left after the batch was read. It reads past the object cache on
 * purpose: a cache this process filled minutes ago is the stale copy.
 *
 * @param string $table      Queue table, with prefix.
 * @param int    $queue_id   Queue row ID.
 * @param int    $contact_id Contact post ID, or 0 when the row has none.
 * @param string $flag_key   A contact meta key to read too, or '' for none.
 * @return array{row:?string,contact:?array{exists:bool,status:string,flag:string}}
 *               row is the queue row's status, or null when it is gone.
 *               contact is null when there was no contact ID to check.
 */
function npmp_queue_recheck_send( $table, $queue_id, $contact_id, $flag_key = '' ) {
	global $wpdb;
	$found = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- A fresh read is the point.
		$wpdb->prepare(
			"SELECT q.status AS queue_status, p.post_status AS contact_post, s.meta_value AS contact_status, f.meta_value AS contact_flag FROM {$table} q LEFT JOIN {$wpdb->posts} p ON p.ID = %d AND p.post_type = 'npmp_contact' LEFT JOIN {$wpdb->postmeta} s ON s.post_id = p.ID AND s.meta_key = 'npmp_status' LEFT JOIN {$wpdb->postmeta} f ON f.post_id = p.ID AND f.meta_key = %s WHERE q.id = %d LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fixed table names, every value is a placeholder.
			(int) $contact_id,
			(string) $flag_key,
			(int) $queue_id
		)
	);
	if ( ! $found ) {
		return array(
			'row'     => null,
			'contact' => null,
		);
	}
	$contact = null;
	if ( (int) $contact_id > 0 ) {
		$contact = array(
			'exists' => 'publish' === (string) $found->contact_post,
			// A contact with no status meta counts as subscribed, as lookup_emails() reads it.
			'status' => '' === (string) $found->contact_status ? 'subscribed' : (string) $found->contact_status,
			'flag'   => (string) $found->contact_flag,
		);
	}
	return array(
		'row'     => (string) $found->queue_status,
		'contact' => $contact,
	);
}

/**
 * Release a lock taken with npmp_mail_queue_lock().
 *
 * Deletes the lock only while it still holds this run's stamp, so a run that
 * lost its lock to another can't free that other run's lock.
 *
 * @param string $name Queue name.
 * @return void
 */
function npmp_mail_queue_unlock( $name ) {
	global $wpdb;
	$option = 'npmp_queue_lock_' . sanitize_key( $name );
	$held   = npmp_mail_queue_lock_stamp( $name );
	npmp_mail_queue_lock_stamp( $name, '' );
	if ( 'lost' === $held ) {
		return;
	}
	$where   = array( 'option_name' => $option );
	$formats = array( '%s' );
	if ( '' !== $held ) {
		$where['option_value'] = $held;
		$formats[]             = '%s';
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Pairs with the direct insert above.
	$wpdb->delete( $wpdb->options, $where, $formats );
	wp_cache_delete( $option, 'options' );
}

/**
 * Attempt to migrate legacy option values.
 *
 * @param array &$settings Current settings array (passed by reference).
 * @return void
 */
function npmp_email_migrate_legacy_settings( &$settings ) {
	$method     = get_option( 'npmp_email_method', 'wp_mail' );
	$from_email = get_option( 'npmp_email_from_email', get_option( 'admin_email' ) );
	$from_name  = get_option( 'npmp_email_from_name', get_option( 'blogname' ) );

	$settings['from_email'] = $from_email;
	$settings['from_name']  = $from_name;

	if ( 'smtp' === $method ) {
		$settings['provider']          = 'smtp';
		$settings['smtp']['host']      = get_option( 'npmp_smtp_host', '' );
		$settings['smtp']['port']      = (int) get_option( 'npmp_smtp_port', 587 );
		$settings['smtp']['encryption'] = get_option( 'npmp_smtp_encryption', 'tls' );
		$settings['smtp']['auth']      = (int) get_option( 'npmp_smtp_auth', 1 );
		$settings['smtp']['username']  = get_option( 'npmp_smtp_username', '' );
		$settings['smtp']['password']  = get_option( 'npmp_smtp_password', '' );
	}
}

/**
 * Delivery providers the free plugin sends through without Pro. Custom SMTP
 * has been free since the release after 2026.12.6 (handoff 191). Amazon SES
 * and the API services stay Pro.
 *
 * @return string[]
 */
function npmp_email_free_providers() {
	return array( 'wordpress', 'smtp' );
}

/**
 * Whether a delivery provider needs Pro on this site.
 *
 * @param string $provider Provider key.
 * @return bool
 */
function npmp_email_provider_needs_pro( $provider ) {
	return ! npmp_is_pro() && ! in_array( (string) $provider, npmp_email_free_providers(), true );
}

/**
 * Provider choices for the settings select.
 *
 * @param bool $include_pro Whether to include Pro providers.
 * @return array
 */
function npmp_email_get_provider_choices( $include_pro = false ) {
	$choices = array(
		'wordpress' => __( 'WordPress Default', 'nonprofit-manager' ),
		'smtp'      => __( 'Custom SMTP', 'nonprofit-manager' ),
	);

	// Pro providers (API-based integrations) - alphabetized
	if ( npmp_is_pro() || $include_pro ) {
		$pro_providers = array(
			'aws_ses'   => __( 'Amazon SES', 'nonprofit-manager' ),
			'brevo'     => __( 'Brevo (Sendinblue)', 'nonprofit-manager' ),
			'mailgun'   => __( 'Mailgun', 'nonprofit-manager' ),
			'postmark'  => __( 'Postmark', 'nonprofit-manager' ),
			'sendgrid'  => __( 'SendGrid', 'nonprofit-manager' ),
		);

		// Add "(Pro)" suffix for free version users
		if ( ! npmp_is_pro() ) {
			foreach ( $pro_providers as $key => $label ) {
				$pro_providers[ $key ] = $label . ' ' . __( '(Pro)', 'nonprofit-manager' );
			}
		}

		$choices = array_merge( $choices, $pro_providers );
	}

	return $choices;
}

/**
 * Retrieve available AWS regions.
 *
 * @return array
 */
function npmp_email_get_aws_regions() {
	return array(
		'us-east-1'      => __( 'US East (N. Virginia)', 'nonprofit-manager' ),
		'us-east-2'      => __( 'US East (Ohio)', 'nonprofit-manager' ),
		'us-west-1'      => __( 'US West (N. California)', 'nonprofit-manager' ),
		'us-west-2'      => __( 'US West (Oregon)', 'nonprofit-manager' ),
		'ca-central-1'   => __( 'Canada (Central)', 'nonprofit-manager' ),
		'eu-central-1'   => __( 'Europe (Frankfurt)', 'nonprofit-manager' ),
		'eu-west-1'      => __( 'Europe (Ireland)', 'nonprofit-manager' ),
		'eu-west-2'      => __( 'Europe (London)', 'nonprofit-manager' ),
		'eu-west-3'      => __( 'Europe (Paris)', 'nonprofit-manager' ),
		'eu-north-1'     => __( 'Europe (Stockholm)', 'nonprofit-manager' ),
		'ap-south-1'     => __( 'Asia Pacific (Mumbai)', 'nonprofit-manager' ),
		'ap-northeast-1' => __( 'Asia Pacific (Tokyo)', 'nonprofit-manager' ),
		'ap-northeast-2' => __( 'Asia Pacific (Seoul)', 'nonprofit-manager' ),
		'ap-southeast-1' => __( 'Asia Pacific (Singapore)', 'nonprofit-manager' ),
		'ap-southeast-2' => __( 'Asia Pacific (Sydney)', 'nonprofit-manager' ),
		'sa-east-1'      => __( 'South America (Sao Paulo)', 'nonprofit-manager' ),
	);
}

/**
 * Ports Amazon SES accepts SMTP on. 2587 (STARTTLS) and 2465 (TLS wrapper)
 * work on hosts that block 587 and 465, DigitalOcean droplets among them.
 *
 * @return int[]
 */
function npmp_email_get_aws_smtp_ports() {
	return array( 587, 2587, 465, 2465 );
}

/**
 * Turn an IAM secret access key into the Amazon SES SMTP password for a
 * region (AWS's documented SigV4 derivation, version byte 4). The SMTP
 * username is the access key ID itself.
 *
 * @param string $secret_key IAM secret access key.
 * @param string $region     SES region, e.g. us-west-2.
 * @return string Base64 SMTP password, or '' without a key.
 */
function npmp_email_ses_smtp_password( $secret_key, $region ) {
	$secret_key = trim( (string) $secret_key );
	if ( '' === $secret_key ) {
		return '';
	}

	$signature = hash_hmac( 'sha256', '11111111', 'AWS4' . $secret_key, true );
	foreach ( array( (string) $region, 'ses', 'aws4_request', 'SendRawEmail' ) as $part ) {
		$signature = hash_hmac( 'sha256', $part, $signature, true );
	}

	return base64_encode( chr( 4 ) . $signature ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- AWS's documented SMTP password format.
}

/**
 * The SMTP connection details for the selected provider, or null when the
 * provider doesn't send over SMTP (WordPress default, or a Pro API provider).
 *
 * Custom SMTP uses the SMTP settings as entered. Amazon SES builds them from
 * the region, the chosen port and the IAM access key pair, which Pro stores
 * (encrypted). Without Pro, or with a key this site can no longer decrypt,
 * Amazon SES returns null and mail falls back to WordPress's default mailer.
 *
 * @param array $settings Email settings.
 * @return array|null
 */
function npmp_email_get_transport_smtp( $settings ) {
	$provider = $settings['provider'] ?? 'wordpress';

	if ( 'smtp' === $provider ) {
		return $settings['smtp'];
	}

	if ( 'aws_ses' !== $provider || ! npmp_is_pro() ) {
		return null;
	}

	if ( function_exists( 'npmp_pro_secret_option_unreadable' ) && npmp_pro_secret_option_unreadable( 'npmp_aws_ses_secret_key' ) ) {
		return null;
	}

	$region = sanitize_key( $settings['aws']['region'] ?? 'us-east-1' );
	$port   = (int) ( $settings['aws']['port'] ?? 587 );
	if ( ! in_array( $port, npmp_email_get_aws_smtp_ports(), true ) ) {
		$port = 587;
	}

	return array(
		'host'       => npmp_email_get_aws_smtp_host( $region ),
		'port'       => $port,
		// 465 and 2465 wrap the whole connection in TLS. 587 and 2587 start
		// plain and upgrade with STARTTLS.
		'encryption' => in_array( $port, array( 465, 2465 ), true ) ? 'ssl' : 'tls',
		'auth'       => 1,
		'username'   => trim( (string) get_option( 'npmp_aws_ses_access_key', '' ) ),
		'password'   => npmp_email_ses_smtp_password( get_option( 'npmp_aws_ses_secret_key', '' ), $region ),
		'auto_tls'   => 1,
	);
}

/**
 * Generate the Amazon SES SMTP host for a region.
 *
 * @param string $region AWS region.
 * @return string
 */
function npmp_email_get_aws_smtp_host( $region ) {
	$region = sanitize_key( $region );
	// phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Amazon SES SMTP host the site mails through, no content loads from it.
	return sprintf( 'email-smtp.%s.amazonaws.com', $region );
}

/**
 * Store the latest email result.
 *
 * @param string $status  success|error|warning.
 * @param array  $details Additional context.
 * @return void
 */
function npmp_email_record_result( $status, $details = array() ) {
	$log = array(
		'status'    => sanitize_key( $status ),
		'details'   => $details,
		'timestamp' => time(),
	);

	// autoload=false: this option is rewritten on every email the site sends
	// (newsletter cron ticks included). Autoloading it meant every send
	// invalidated the alloptions cache sitewide for a value only the email
	// status screen reads.
	update_option( 'npmp_email_last_result', $log, false );
}

/**
 * Determine if the current provider requires SMTP credentials.
 *
 * @param array $settings Settings array.
 * @return bool
 */
function npmp_email_provider_requires_smtp( $settings ) {
	// Only Custom SMTP uses the SMTP fields on the settings screen. Amazon SES
	// sends over SMTP too, but npmp_email_get_transport_smtp() builds its
	// connection from the region and the IAM key pair.
	return 'smtp' === $settings['provider'];
}

/**
 * Whether we have the login this SMTP server needs, or it needs none.
 *
 * A mail server on the same machine often takes mail with no login. Through
 * 2026.12.9 we sent a site with the authentication box off and no login
 * through WordPress's mailer, so we use the server only once someone has saved
 * Email Settings since ('no_login').
 *
 * @param array $smtp SMTP settings.
 * @return bool
 */
function npmp_email_smtp_login_ready( $smtp ) {
	if ( '' !== trim( (string) $smtp['username'] ) && '' !== trim( (string) $smtp['password'] ) ) {
		return true;
	}
	return empty( $smtp['auth'] ) && ! empty( $smtp['no_login'] );
}

/**
 * Helper to detect if SMTP configuration appears complete.
 *
 * @param array $settings Settings array.
 * @return bool
 */
function npmp_email_smtp_is_configured( $settings ) {
	if ( ! npmp_email_provider_requires_smtp( $settings ) ) {
		return true;
	}

	$host = trim( $settings['smtp']['host'] );
	$port = (int) $settings['smtp']['port'];

	return ( '' !== $host && npmp_email_smtp_login_ready( $settings['smtp'] ) && $port > 0 );
}

/**
 * Make the images in an email body survive a mail client.
 *
 * Newsletter and event-email bodies are rendered through the `the_content`
 * filters, so every `<img>` arrives dressed for a browser: core adds
 * `srcset`, `sizes="auto, ..."`, `loading="lazy"`, `decoding="async"` and
 * sometimes `fetchpriority`. None of those mean anything in email, no mail
 * client implements responsive images, and a client that reads `srcset` or
 * `sizes` before `src` can end up showing nothing at all. A relative or
 * protocol-relative `src` is worse: it has no page to resolve against once
 * the message leaves the site, so the image is simply missing (ROS-4261).
 *
 * So: drop the browser-only attributes and resolve every `src` to an
 * absolute URL. `data:` and `cid:` sources are left alone, since both are
 * already self-contained.
 *
 * @param string $html     Email body HTML.
 * @param string $base_url Site URL to resolve relative sources against.
 *                         Defaults to home_url().
 * @return string
 */
function npmp_email_prepare_images( $html, $base_url = '' ) {
	$html = (string) $html;
	if ( '' === $html || false === stripos( $html, '<img' ) ) {
		return $html;
	}

	if ( '' === $base_url ) {
		$base_url = function_exists( 'home_url' ) ? (string) home_url() : '';
	}
	$base_url = rtrim( $base_url, '/' );

	// An image set to expand on click arrives with core's lightbox button. An
	// email carries no script or stylesheet to hide it, so it shows as a stray
	// empty button beside the image.
	$html = (string) preg_replace( '/<button\b[^>]*\blightbox-trigger\b[^>]*>.*?<\/button>/is', '', $html );

	return (string) preg_replace_callback(
		'/<img\b[^>]*>/i',
		static function ( $m ) use ( $base_url ) {
			return npmp_email_prepare_image_tag( $m[0], $base_url );
		},
		$html
	);
}

/**
 * One `<img>` tag, made email-safe. Split out from
 * npmp_email_prepare_images() so it can be tested on its own.
 *
 * @param string $tag      The whole `<img ...>` tag.
 * @param string $base_url Site URL without a trailing slash.
 * @return string
 */
function npmp_email_prepare_image_tag( $tag, $base_url ) {
	// Browser-only attributes. Quoted, single-quoted and bare forms, plus the
	// valueless shape a hand-written body can carry.
	$tag = (string) preg_replace(
		'/\s+(?:srcset|sizes|loading|decoding|fetchpriority|data-wp-[a-z0-9_-]+)\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]*)/i',
		'',
		$tag
	);

	return (string) preg_replace_callback(
		'/(\ssrc\s*=\s*)("([^"]*)"|\'([^\']*)\')/i',
		static function ( $m ) use ( $base_url ) {
			$double = '"' === $m[2][0];
			$quote  = $double ? '"' : "'";
			$url    = $double ? $m[3] : ( isset( $m[4] ) ? $m[4] : '' );
			return $m[1] . $quote . npmp_email_safe_image_url( npmp_email_absolute_image_url( $url, $base_url ) ) . $quote;
		},
		$tag
	);
}

/**
 * Resolve one image source against the site URL.
 *
 * Kept as its own name because it is the image half of the pair and reads
 * that way at the call site. The rules are shared with links.
 *
 * @param string $url      Source as written in the body.
 * @param string $base_url Site URL without a trailing slash.
 * @return string
 */
function npmp_email_absolute_image_url( $url, $base_url ) {
	return npmp_email_absolute_url( $url, $base_url );
}

/**
 * Image formats a browser shows and a mail app often doesn't, by file
 * extension. Gmail and Outlook drop SVG, desktop Outlook drops WebP and AVIF,
 * and almost nothing outside Apple shows HEIC.
 *
 * @return string[]
 */
function npmp_email_unsafe_image_extensions() {
	return array( 'svg', 'svgz', 'webp', 'avif', 'heic', 'heif' );
}

/**
 * The lowercase file extension of an image address, without its query.
 *
 * @param string $url Image address.
 * @return string
 */
function npmp_email_image_extension( $url ) {
	$path = (string) preg_replace( '/[?#].*$/', '', (string) $url );
	// Drop the scheme and host, or the ".org" of a bare site address reads as an extension.
	$path = (string) preg_replace( '#^(?:[a-z][a-z0-9+.-]*:)?//[^/]*#i', '', $path );
	return strtolower( (string) pathinfo( $path, PATHINFO_EXTENSION ) );
}

/**
 * True when a WebP, AVIF or HEIC file carries transparency, read from the
 * file's own header so no image library has to decode it.
 *
 * WebP: the extended header (VP8X) has an alpha flag, lossless (VP8L) has an
 * alpha bit after its size, and plain lossy (VP8) has no alpha at all. AVIF
 * and HEIC list an alpha plane as an auxiliary image with a fixed name.
 *
 * @param string $bytes The first bytes of the file. 64 KB is plenty.
 * @param string $ext   Lowercase extension.
 * @return bool
 */
function npmp_email_image_bytes_have_alpha( $bytes, $ext ) {
	$bytes = (string) $bytes;

	if ( 'webp' === $ext ) {
		if ( strlen( $bytes ) < 25 || 'RIFF' !== substr( $bytes, 0, 4 ) || 'WEBP' !== substr( $bytes, 8, 4 ) ) {
			return false;
		}
		$chunk = substr( $bytes, 12, 4 );
		if ( 'VP8X' === $chunk ) {
			return (bool) ( ord( $bytes[20] ) & 0x10 );
		}
		if ( 'VP8L' === $chunk ) {
			return (bool) ( ord( $bytes[24] ) & 0x10 );
		}
		return false;
	}

	return false !== strpos( $bytes, 'auxiliary:alpha' ) || false !== strpos( $bytes, 'auxid:1' );
}

/**
 * The file on this server behind an uploads address, or '' when the address
 * points anywhere else. Scheme and host case are ignored, and the resolved
 * path has to stay inside the uploads folder.
 *
 * @param string $url Absolute image address.
 * @return string
 */
function npmp_email_local_upload_path( $url ) {
	if ( ! function_exists( 'wp_get_upload_dir' ) ) {
		return '';
	}
	$uploads = wp_get_upload_dir();
	if ( empty( $uploads['baseurl'] ) || empty( $uploads['basedir'] ) ) {
		return '';
	}

	$strip   = static function ( $address ) {
		return (string) preg_replace( '#^https?://(www\.)?#i', '', (string) $address );
	};
	$base    = rtrim( $strip( $uploads['baseurl'] ), '/' ) . '/';
	$address = $strip( preg_replace( '/[?#].*$/', '', (string) $url ) );

	if ( 0 !== stripos( $address, $base ) ) {
		return '';
	}

	$relative = rawurldecode( substr( $address, strlen( $base ) ) );
	$root     = realpath( $uploads['basedir'] );
	$path     = realpath( $uploads['basedir'] . '/' . $relative );

	if ( false === $root || false === $path || 0 !== strpos( $path, $root . DIRECTORY_SEPARATOR ) || ! is_file( $path ) ) {
		return '';
	}
	return $path;
}

/**
 * Images this request left in a format some mail apps can't show: an SVG, a
 * file on another server, or a file this server couldn't convert. The test
 * send reads the list so the author hears about it before the real send.
 *
 * @param string|null $url   Address to add, or null to only read.
 * @param bool        $reset True to empty the list.
 * @return string[]
 */
function npmp_email_unconverted_images( $url = null, $reset = false ) {
	static $urls = array();
	if ( $reset ) {
		$urls = array();
	}
	if ( null !== $url && '' !== $url ) {
		$urls[ $url ] = $url;
	}
	return array_values( $urls );
}

/**
 * A sentence for the author about images that stayed in a risky format, or
 * '' when every image is fine.
 *
 * @return string
 */
function npmp_email_unconverted_images_notice() {
	$count = count( npmp_email_unconverted_images() );
	if ( 0 === $count ) {
		return '';
	}
	return sprintf(
		/* translators: %d: number of images. */
		_n(
			'%d image is an SVG, WebP, or AVIF file that Gmail or Outlook may not show. Use a PNG or JPG file instead.',
			'%d images are SVG, WebP, or AVIF files that Gmail or Outlook may not show. Use PNG or JPG files instead.',
			$count,
			'nonprofit-manager'
		),
		$count
	);
}

/**
 * Swap an image some mail apps can't show for a PNG or JPG copy.
 *
 * WordPress and most image plugins now store uploads as WebP or AVIF. Both
 * are fine on a web page and both go missing in desktop Outlook. The copy is
 * made once, with the site's own image library, and kept in
 * uploads/npmp-email-images/ under a name tied to the original's size and
 * date, so a replaced file gets a new copy. A file with transparency becomes
 * a PNG, anything else a JPG no wider than 1200 pixels.
 *
 * An SVG stays as it is. Turning one into pixels takes a renderer most hosts
 * don't have, and rendering an uploaded SVG on the server is a known way to
 * read files off it. The address goes on the unconverted list instead, and
 * so does anything on another server or anything the image library refuses.
 *
 * @param string $url Absolute image address.
 * @return string The address to send.
 */
function npmp_email_safe_image_url( $url ) {
	$ext = npmp_email_image_extension( $url );
	if ( '' === $ext || ! in_array( $ext, npmp_email_unsafe_image_extensions(), true ) ) {
		return $url;
	}

	/**
	 * Return false to send every image in the format it was uploaded in.
	 *
	 * @param bool   $convert Whether to swap in a PNG or JPG copy.
	 * @param string $url     Image address.
	 */
	if ( function_exists( 'apply_filters' ) && ! apply_filters( 'npmp_email_convert_images', true, $url ) ) {
		return $url;
	}

	$path = ( 'svg' === $ext || 'svgz' === $ext ) ? '' : npmp_email_local_upload_path( $url );
	if ( '' === $path || ! function_exists( 'wp_get_image_editor' ) ) {
		npmp_email_unconverted_images( $url );
		return $url;
	}

	$uploads = wp_get_upload_dir();
	$alpha   = npmp_email_image_bytes_have_alpha( (string) file_get_contents( $path, false, null, 0, 65536 ), $ext ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file header, 64 KB.
	$to      = $alpha ? 'png' : 'jpg';
	$name    = sanitize_file_name( pathinfo( $path, PATHINFO_FILENAME ) ) . '-' . substr( md5( $path . '|' . filemtime( $path ) . '|' . filesize( $path ) ), 0, 10 ) . '.' . $to;
	$dir     = rtrim( $uploads['basedir'], '/' ) . '/npmp-email-images';
	$copy    = $dir . '/' . $name;
	$address = rtrim( $uploads['baseurl'], '/' ) . '/npmp-email-images/' . $name;

	if ( is_file( $copy ) && filesize( $copy ) > 0 ) {
		return $address;
	}

	if ( ! wp_mkdir_p( $dir ) ) {
		npmp_email_unconverted_images( $url );
		return $url;
	}

	$editor = wp_get_image_editor( $path );
	if ( is_wp_error( $editor ) ) {
		npmp_email_unconverted_images( $url );
		return $url;
	}

	$size = $editor->get_size();
	if ( ! empty( $size['width'] ) && $size['width'] > 1200 ) {
		$editor->resize( 1200, null, false );
	}

	$saved = $editor->save( $copy, $alpha ? 'image/png' : 'image/jpeg' );
	if ( is_wp_error( $saved ) || empty( $saved['path'] ) || ! is_file( $saved['path'] ) ) {
		npmp_email_unconverted_images( $url );
		return $url;
	}

	return rtrim( $uploads['baseurl'], '/' ) . '/npmp-email-images/' . basename( $saved['path'] );
}

/**
 * Callbacks other plugins hang on `the_content` that only make sense in a
 * browser, as array( class, method ) pairs or function names.
 *
 * Creative Commons wraps every image in an attribution box: a second, SVG
 * image and a caption that its stylesheet keeps hidden until the reader
 * hovers. An email carries no stylesheet, so the box shows in full beside
 * every image, and its unclosed alt attribute swallows the markup after it.
 *
 * @return array
 */
function npmp_email_browser_only_content_filters() {
	$filters = array(
		array( 'CreativeCommonsImage', 'add_attribution_boxes' ),
		// The calendar's Event Details box. An event email has its own
		// placeholders for the date, time and place.
		'npmp_append_event_details_to_content',
	);
	/**
	 * Add or remove `the_content` callbacks that stay out of sent email.
	 *
	 * @param array $filters array( class, method ) pairs or function names.
	 */
	return function_exists( 'apply_filters' ) ? (array) apply_filters( 'npmp_email_browser_only_content_filters', $filters ) : $filters;
}

/**
 * True when a hooked callback is one of the listed ones.
 *
 * @param mixed $callback A callback as WordPress stores it.
 * @param array $listed   array( class, method ) pairs or function names.
 * @return bool
 */
function npmp_email_callback_is_listed( $callback, $listed ) {
	foreach ( (array) $listed as $entry ) {
		if ( is_string( $entry ) ) {
			if ( is_string( $callback ) && 0 === strcasecmp( ltrim( $callback, '\\' ), ltrim( $entry, '\\' ) ) ) {
				return true;
			}
			continue;
		}
		if ( ! is_array( $entry ) || 2 !== count( $entry ) || ! is_array( $callback ) || 2 !== count( $callback ) ) {
			continue;
		}
		list( $class, $method )   = array_values( $entry );
		list( $target, $hooked )  = array_values( $callback );
		if ( ! is_string( $hooked ) || 0 !== strcasecmp( $hooked, (string) $method ) ) {
			continue;
		}
		$target_class = is_object( $target ) ? get_class( $target ) : (string) $target;
		if ( 0 === strcasecmp( ltrim( $target_class, '\\' ), ltrim( (string) $class, '\\' ) ) || is_subclass_of( $target, (string) $class ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Run an email body through `the_content` without the browser-only callbacks
 * other plugins add, then put those callbacks back for the next web page.
 *
 * @param string $content Email body as saved.
 * @return string
 */
function npmp_email_the_content( $content ) {
	global $wp_filter;

	$listed  = npmp_email_browser_only_content_filters();
	$removed = array();

	if ( $listed && isset( $wp_filter['the_content'] ) && is_object( $wp_filter['the_content'] ) && ! empty( $wp_filter['the_content']->callbacks ) ) {
		foreach ( $wp_filter['the_content']->callbacks as $priority => $callbacks ) {
			foreach ( $callbacks as $hooked ) {
				if ( npmp_email_callback_is_listed( $hooked['function'], $listed ) ) {
					$removed[] = array( $hooked['function'], $priority, $hooked['accepted_args'] );
				}
			}
		}
		foreach ( $removed as $entry ) {
			remove_filter( 'the_content', $entry[0], $entry[1] );
		}
	}

	// Blocks and shortcodes ask npmp_email_is_rendering() to print an
	// email-safe version (the donation form becomes a Donate button link).
	npmp_email_rendering_depth( 1 );
	try {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core filter, so blocks and shortcodes in an email body render the way they do in a post.
		$content = apply_filters( 'the_content', $content );
	} finally {
		npmp_email_rendering_depth( -1 );
	}

	foreach ( $removed as $entry ) {
		add_filter( 'the_content', $entry[0], $entry[1], $entry[2] );
	}

	return $content;
}

/**
 * How many npmp_email_the_content() renders are running right now.
 *
 * @param int $delta 1 to enter a render, -1 to leave it, 0 to read.
 * @return int
 */
function npmp_email_rendering_depth( $delta = 0 ) {
	static $depth = 0;
	$depth = max( 0, $depth + (int) $delta );
	return $depth;
}

/**
 * True while an email body renders through npmp_email_the_content(), so a
 * block or shortcode can print markup a mail app can use instead of a form.
 *
 * @return bool
 */
function npmp_email_is_rendering() {
	return npmp_email_rendering_depth( 0 ) > 0;
}

/**
 * Make the links in an email body survive a mail client.
 *
 * The same trouble the images had, one tag over. A link typed into the image
 * block's link field, or into any link field, is stored exactly as typed:
 * `/news` and `newsletter/archive` are both legal there and both resolve in
 * the editor, against the page the editor is on. An email has no page, so a
 * mail client has nothing to resolve them against and the link is dead. An
 * image linked to its own media file is the common case, which is what Eric
 * asked for on ROS-4272: the email has to link back to the image's real
 * public URL.
 *
 * `mailto:`, `tel:` and any other scheme are left alone. So is a `#fragment`,
 * which points inside the message itself, and so is a value still holding an
 * unfilled `[token]` or `{token}` placeholder, where guessing a site URL
 * would only bury the token in a longer broken link.
 *
 * @param string $html     Email body HTML.
 * @param string $base_url Site URL to resolve relative links against.
 *                         Defaults to home_url().
 * @return string
 */
function npmp_email_prepare_links( $html, $base_url = '' ) {
	$html = (string) $html;
	if ( '' === $html || false === stripos( $html, '<a' ) ) {
		return $html;
	}

	if ( '' === $base_url ) {
		$base_url = function_exists( 'home_url' ) ? (string) home_url() : '';
	}
	$base_url = rtrim( $base_url, '/' );

	return (string) preg_replace_callback(
		'/<a\b[^>]*>/i',
		static function ( $m ) use ( $base_url ) {
			return npmp_email_prepare_link_tag( $m[0], $base_url );
		},
		$html
	);
}

/**
 * One `<a>` tag, made email-safe. Split out from npmp_email_prepare_links()
 * so it can be tested on its own.
 *
 * @param string $tag      The whole `<a ...>` tag.
 * @param string $base_url Site URL without a trailing slash.
 * @return string
 */
function npmp_email_prepare_link_tag( $tag, $base_url ) {
	return (string) preg_replace_callback(
		'/(\shref\s*=\s*)("([^"]*)"|\'([^\']*)\')/i',
		static function ( $m ) use ( $base_url ) {
			$double = '"' === $m[2][0];
			$quote  = $double ? '"' : "'";
			$url    = $double ? $m[3] : ( isset( $m[4] ) ? $m[4] : '' );
			return $m[1] . $quote . npmp_email_absolute_url( $url, $base_url ) . $quote;
		},
		$tag
	);
}

/**
 * Resolve one URL written in an email body against the site URL.
 *
 * @param string $url      URL as written in the body.
 * @param string $base_url Site URL without a trailing slash.
 * @return string
 */
function npmp_email_absolute_url( $url, $base_url ) {
	$url     = trim( (string) $url );
	$trimmed = ltrim( $url );

	if ( '' === $trimmed ) {
		return $url;
	}

	// Points inside this message, not at the site.
	if ( '#' === $trimmed[0] ) {
		return $trimmed;
	}

	// A placeholder nothing filled in. Resolving it would only make the
	// broken link longer.
	if ( '[' === $trimmed[0] || '{' === $trimmed[0] ) {
		return $trimmed;
	}

	// Already self-contained, or already absolute.
	if ( preg_match( '#^(?:[a-z][a-z0-9+.-]*:)#i', $trimmed ) ) {
		return $trimmed;
	}

	if ( '' === $base_url ) {
		return $trimmed;
	}

	// Protocol-relative: //host/path takes the site's scheme.
	if ( 0 === strpos( $trimmed, '//' ) ) {
		$scheme = preg_match( '#^(https?)://#i', $base_url, $m ) ? strtolower( $m[1] ) : 'https';
		return $scheme . ':' . $trimmed;
	}

	// Root-relative and document-relative both resolve against the site root.
	// A newsletter has no page of its own to be relative to.
	return $base_url . '/' . ltrim( $trimmed, '/' );
}

/**
 * The per-recipient tags a newsletter can use, for one contact.
 *
 * A contact stores one name, so first_name is its first word and last_name
 * the rest. A contact saved without a name has its email as the title, which
 * counts as no name.
 *
 * @param string $name Contact name.
 * @return array<string,string> Tag => raw value.
 */
function npmp_email_recipient_tag_values( $name ) {
	$name = trim( preg_replace( '/\s+/u', ' ', (string) $name ) );
	if ( false !== strpos( $name, '@' ) ) {
		$name = '';
	}
	$parts = '' === $name ? array() : explode( ' ', $name, 2 );
	return array(
		'first_name' => $parts[0] ?? '',
		'last_name'  => $parts[1] ?? '',
		'name'       => $name,
	);
}

/**
 * More per-recipient tags for the help lines beside the name tags, as one
 * escaped string with a leading space, or ''.
 *
 * Free fills only the name tags. Pro adds [groups], filled through the
 * npmp_email_recipient_tags filter, and names it here.
 *
 * @return string
 */
function npmp_email_recipient_tag_help_suffix() {
	/**
	 * Filter sentences about the extra per-recipient tags an add-on fills.
	 * Plain text, shown after the name-tag help in the newsletter editor.
	 *
	 * @param string[] $sentences Plain-text sentences (none in free).
	 */
	$sentences = function_exists( 'apply_filters' ) ? (array) apply_filters( 'npmp_email_recipient_tag_help', array() ) : array();
	$sentences = array_values( array_filter( array_map( 'trim', array_filter( $sentences, 'is_scalar' ) ), 'strlen' ) );
	return $sentences ? ' ' . esc_html( implode( ' ', $sentences ) ) : '';
}

/**
 * Swap per-recipient tags like [first_name default="Member"] for their values.
 *
 * Runs after the_content, which curls the quotes of a tag WordPress doesn't
 * know (default=&#8221;Member&#8221;), so the default may sit in straight,
 * curly or entity quotes. A tag with no value and no default becomes empty.
 *
 * @param string               $text   Body (HTML) or subject (plain text).
 * @param array<string,string> $values Tag => raw value.
 * @param bool                 $html   True to escape values for HTML.
 * @return string
 */
function npmp_email_fill_recipient_tags( $text, $values, $html = true ) {
	$text = (string) $text;
	if ( '' === $text || false === strpos( $text, '[' ) || empty( $values ) ) {
		return $text;
	}
	$names   = implode(
		'|',
		array_map(
			function ( $key ) {
				return preg_quote( (string) $key, '/' );
			},
			array_keys( (array) $values )
		)
	);
	$pattern = '/\[(' . $names . ')(?:\s+default\s*=\s*([^\]]*))?\s*\]/u';

	return (string) preg_replace_callback(
		$pattern,
		function ( $m ) use ( $values, $html ) {
			$value = trim( (string) ( $values[ $m[1] ] ?? '' ) );
			if ( '' === $value && isset( $m[2] ) ) {
				$value = html_entity_decode( $m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
				$value = trim( $value, " \t\"'\u{201C}\u{201D}\u{2018}\u{2019}\u{2032}\u{2033}" );
			}
			return $html ? esc_html( $value ) : wp_strip_all_tags( $value );
		},
		$text
	);
}
