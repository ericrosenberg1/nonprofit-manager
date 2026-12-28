<?php
/**
 * Email transport bootstrap for Nonprofit Manager.
 *
 * @package NonprofitManager
 */

defined( 'ABSPATH' ) || exit;

/**
 * Configure PHPMailer with the selected transport.
 *
 * @param PHPMailer $phpmailer PHPMailer instance.
 * @return void
 */
function npmp_email_apply_transport( $phpmailer ) {
	$settings = npmp_email_get_settings();
	$provider = $settings['provider'];
	$smtp     = npmp_email_get_transport_smtp( $settings );

	if ( null === $smtp ) {
		return;
	}

	$host     = trim( (string) $smtp['host'] );
	$username = trim( (string) $smtp['username'] );
	$password = trim( (string) $smtp['password'] );
	$port     = (int) $smtp['port'];

	if ( '' === $host || ! npmp_email_smtp_login_ready( $smtp ) || $port <= 0 ) {
		npmp_email_record_result(
			'warning',
			array(
				'message'  => __( 'SMTP provider selected but credentials are incomplete. Falling back to wp_mail.', 'nonprofit-manager' ),
				'provider' => $provider,
			)
		);
		return;
	}

	// The connection carries every message the site sends, so WordPress's
	// own notices and other plugins' mail reach the inbox too.
	$phpmailer->isSMTP();
	$phpmailer->Host       = $host;
	$phpmailer->Port       = $port;
	$phpmailer->SMTPAuth   = (bool) $smtp['auth'];
	$phpmailer->Username   = $username;
	$phpmailer->Password   = $password;
	$phpmailer->SMTPSecure = in_array( $smtp['encryption'], array( 'ssl', 'tls' ), true ) ? $smtp['encryption'] : '';
	$phpmailer->SMTPAutoTLS = ! empty( $smtp['auto_tls'] );

	if ( ! $phpmailer->SMTPAuth ) {
		$phpmailer->SMTPAuth = false;
		$phpmailer->Username = '';
		$phpmailer->Password = '';
	}

	// The From rewrite is narrower than the connection. Only Nonprofit
	// Manager's own mail takes the configured From, unless the site turned on
	// "Send all site email from this address". Everything else keeps the From
	// that wp_mail() already set (WordPress's default or the sender's own).
	if ( ! npmp_email_from_applies( $settings ) ) {
		return;
	}

	$from_email = $settings['from_email'];
	$from_name  = npmp_mail_from_name_override() ? npmp_mail_from_name_override() : $settings['from_name'];

	if ( $from_email && $from_name ) {
		$phpmailer->setFrom( $from_email, $from_name, false );
	} elseif ( $from_email ) {
		$phpmailer->setFrom( $from_email, $from_email, false );
	}

	if ( ! empty( $settings['set_return_path'] ) && $from_email ) {
		$phpmailer->Sender = $from_email;
	}
}
add_action( 'phpmailer_init', 'npmp_email_apply_transport' );

/**
 * Enforce the configured From address. Rewrites mail this plugin sends via
 * npmp_send_mail() (see includes/email/helpers.php), and every message on the site only when the admin turned on "Send all site
 * email from this address" (from_all_mail). A plain wp_mail() call from core
 * WordPress or another plugin keeps its own From otherwise.
 *
 * @param string $value Original email.
 * @return string
 */
function npmp_email_filter_from_address( $value ) {
	$settings = npmp_email_get_settings();

	if ( ! npmp_email_from_applies( $settings ) ) {
		return $value;
	}

	$from = sanitize_email( $settings['from_email'] );

	// Every save of Email Settings from 2.0.1 through 2026.12.12 stored
	// force_from as 0, because the form had lost its checkbox. A site saved
	// that way gets its own address back when the address is on the site's
	// domain. Any other address (a Gmail one, say) keeps WordPress's, since
	// mail servers often refuse it from a web host.
	if ( empty( $settings['from_all_mail'] ) && empty( $settings['force_from'] ) && ! npmp_email_from_is_on_site_domain( $from ) ) {
		return $value;
	}

	return $from ?: $value;
}
add_filter( 'wp_mail_from', 'npmp_email_filter_from_address' );

/**
 * Enforce the configured From name. Same scoping as
 * npmp_email_filter_from_address() above.
 *
 * @param string $value Original name.
 * @return string
 */
function npmp_email_filter_from_name( $value ) {
	$settings = npmp_email_get_settings();

	if ( ! npmp_email_from_applies( $settings ) ) {
		return $value;
	}

	// A sender name passed to npmp_send_mail() (a group's, in Pro) wins over
	// the configured one. The address above still follows the settings.
	$override = npmp_mail_from_name_override();
	if ( '' !== $override ) {
		return $override;
	}

	$name = trim( wp_strip_all_tags( $settings['from_name'] ) );
	return $name ?: $value;
}
add_filter( 'wp_mail_from_name', 'npmp_email_filter_from_name' );

/**
 * Log failed emails.
 *
 * @param WP_Error $error Error object.
 * @return void
 */
function npmp_email_capture_failure( $error ) {
	$data = $error->get_error_data();
	$message = $error->get_error_message();

	if ( is_array( $data ) ) {
		unset( $data['phpmailer_exception_code'] );
	}

	npmp_email_record_result(
		'error',
		array(
			'message' => $message,
			'data'    => $data,
		)
	);
}
add_action( 'wp_mail_failed', 'npmp_email_capture_failure' );

/**
 * Log successful emails (WordPress 5.5+).
 *
 * @param array $mail_data Mail context.
 * @return void
 */
function npmp_email_capture_success( $mail_data ) {
	$settings = npmp_email_get_settings();

	npmp_email_record_result(
		'success',
		array(
			'provider' => $settings['provider'],
			'to'       => $mail_data['to'],
			'subject'  => $mail_data['subject'],
		)
	);
}
if ( function_exists( 'add_action' ) ) {
	add_action( 'wp_mail_succeeded', 'npmp_email_capture_success' );
}

/**
 * Surface admin notice for incomplete SMTP configuration.
 *
 * @return void
 */
function npmp_email_admin_notices() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$screen = get_current_screen();
	if ( ! $screen ) {
		return;
	}

	$settings = npmp_email_get_settings();

	if ( ! npmp_email_provider_requires_smtp( $settings ) ) {
		return;
	}

	if ( npmp_email_smtp_is_configured( $settings ) ) {
		return;
	}

	echo '<div class="notice notice-warning"><p>';
	printf(
		/* translators: 1: admin menu name, such as Nonprofit Manager, 2: opening link tag to Email Settings, 3: closing link tag. */
		esc_html__( '%1$s is set to send email over SMTP, but the host, port, username, or password is missing. Until you fill them in on %2$sEmail Settings%3$s, email goes out through WordPress\'s built-in mailer.', 'nonprofit-manager' ),
		esc_html( function_exists( 'npmp_label' ) ? npmp_label( 'app_name' ) : 'Nonprofit Manager' ),
		'<a href="' . esc_url( admin_url( 'admin.php?page=npmp_email_settings' ) ) . '">',
		'</a>'
	);
	echo '</p></div>';
}
add_action( 'admin_notices', 'npmp_email_admin_notices' );
