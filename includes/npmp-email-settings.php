<?php
/**
 * File path: includes/npmp-email-settings-new.php
 *
 * Simplified Email Settings page for Nonprofit Manager
 */
defined( 'ABSPATH' ) || exit;

/**
 * Render the Email Settings page
 */
function npmp_render_email_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'nonprofit-manager' ) );
	}

	$settings         = npmp_email_get_settings();
	$notices          = array();
	$is_pro           = npmp_is_pro();
	$provider_choices = npmp_email_get_provider_choices( true ); // Always show all providers
	$aws_regions      = npmp_email_get_aws_regions();

	// Ensure settings have default values to prevent null errors
	$settings['from_name']  = $settings['from_name'] ?? get_option( 'blogname' );
	$settings['from_email'] = $settings['from_email'] ?? get_option( 'admin_email' );
	$settings['smtp']['host'] = $settings['smtp']['host'] ?? '';
	$settings['smtp']['port'] = $settings['smtp']['port'] ?? 587;
	$settings['smtp']['username'] = $settings['smtp']['username'] ?? '';
	$settings['smtp']['password'] = $settings['smtp']['password'] ?? '';
	$settings['smtp']['encryption'] = $settings['smtp']['encryption'] ?? 'tls';
	$settings['smtp']['auth'] = $settings['smtp']['auth'] ?? 1;

	// Handle settings save
	if (
		isset( $_POST['npmp_email_settings_nonce'] ) &&
		wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['npmp_email_settings_nonce'] ) ), 'npmp_email_settings' )
	) {
		$new_settings = $settings;
		$errors       = array();

		$new_settings['from_name']       = sanitize_text_field( wp_unslash( $_POST['npmp_email_from_name'] ?? '' ) );
		$new_settings['from_email']      = sanitize_email( wp_unslash( $_POST['npmp_email_from_email'] ?? '' ) );
		$new_settings['from_all_mail']   = isset( $_POST['npmp_email_from_all_mail'] ) ? 1 : 0;

		$provider = sanitize_key( wp_unslash( $_POST['npmp_email_provider'] ?? 'wordpress' ) );

		// WordPress Default and Custom SMTP are free. The rest need Pro.
		if ( npmp_email_provider_needs_pro( $provider ) ) {
			$errors[] = __( 'The selected email provider requires Nonprofit Manager Pro.', 'nonprofit-manager' );
			$provider = 'wordpress';
		}

		if ( ! array_key_exists( $provider, $provider_choices ) ) {
			$provider = 'wordpress';
		}
		$new_settings['provider'] = $provider;

		$new_settings['smtp']['host']       = sanitize_text_field( wp_unslash( $_POST['npmp_smtp_host'] ?? '' ) );
		$new_settings['smtp']['port']       = absint( wp_unslash( $_POST['npmp_smtp_port'] ?? $new_settings['smtp']['port'] ) );
		$new_settings['smtp']['encryption'] = sanitize_key( wp_unslash( $_POST['npmp_smtp_encryption'] ?? $new_settings['smtp']['encryption'] ) );
		if ( ! in_array( $new_settings['smtp']['encryption'], array( 'none', 'ssl', 'tls' ), true ) ) {
			$new_settings['smtp']['encryption'] = 'tls';
		}
		$new_settings['smtp']['auth']     = isset( $_POST['npmp_smtp_auth'] ) ? 1 : 0;
		// The owner chose a server with no login (npmp_email_smtp_login_ready()).
		$new_settings['smtp']['no_login'] = $new_settings['smtp']['auth'] ? 0 : 1;
		$new_settings['smtp']['auto_tls'] = isset( $_POST['npmp_smtp_auto_tls'] ) ? 1 : 0;
		$new_settings['smtp']['username'] = sanitize_text_field( wp_unslash( $_POST['npmp_smtp_username'] ?? '' ) );

		// Never sanitize_text_field() here. With it we saved passwords with
		// "%41", a tag shape, or doubled spaces as different passwords
		// (npmp_email_clean_secret()).
		$password_input = isset( $_POST['npmp_smtp_password'] ) ? npmp_email_clean_secret( wp_unslash( $_POST['npmp_smtp_password'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- npmp_email_clean_secret() strips control characters. A password must keep every other character.
		if ( '' !== $password_input ) {
			$new_settings['smtp']['password'] = $password_input;
		}

		// Handle Pro provider API keys. Secrets and keys skip
		// sanitize_text_field() too, the same as the SMTP password above.
		if ( $is_pro ) {
			// AWS SES credentials
			$aws_access = isset( $_POST['npmp_aws_ses_access_key'] ) ? sanitize_text_field( wp_unslash( $_POST['npmp_aws_ses_access_key'] ) ) : '';
			if ( '' !== $aws_access ) {
				update_option( 'npmp_aws_ses_access_key', $aws_access );
			}
			$aws_secret = isset( $_POST['npmp_aws_ses_secret_key'] ) ? npmp_email_clean_secret( wp_unslash( $_POST['npmp_aws_ses_secret_key'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- npmp_email_clean_secret() strips control characters. A key must keep every other character.
			if ( '' !== $aws_secret ) {
				update_option( 'npmp_aws_ses_secret_key', $aws_secret );
			}

			// Brevo API key
			$brevo_key = isset( $_POST['npmp_brevo_api_key'] ) ? npmp_email_clean_secret( wp_unslash( $_POST['npmp_brevo_api_key'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- npmp_email_clean_secret() strips control characters. A key must keep every other character.
			if ( '' !== $brevo_key ) {
				update_option( 'npmp_brevo_api_key', $brevo_key );
			}

			// SendGrid API key
			$sendgrid_key = isset( $_POST['npmp_sendgrid_api_key'] ) ? npmp_email_clean_secret( wp_unslash( $_POST['npmp_sendgrid_api_key'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- npmp_email_clean_secret() strips control characters. A key must keep every other character.
			if ( '' !== $sendgrid_key ) {
				update_option( 'npmp_sendgrid_api_key', $sendgrid_key );
			}

			// Mailgun API key and domain
			$mailgun_key = isset( $_POST['npmp_mailgun_api_key'] ) ? npmp_email_clean_secret( wp_unslash( $_POST['npmp_mailgun_api_key'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- npmp_email_clean_secret() strips control characters. A key must keep every other character.
			if ( '' !== $mailgun_key ) {
				update_option( 'npmp_mailgun_api_key', $mailgun_key );
			}
			$mailgun_domain = isset( $_POST['npmp_mailgun_domain'] ) ? sanitize_text_field( wp_unslash( $_POST['npmp_mailgun_domain'] ) ) : '';
			if ( '' !== $mailgun_domain ) {
				update_option( 'npmp_mailgun_domain', $mailgun_domain );
			}

			// Postmark API key
			$postmark_key = isset( $_POST['npmp_postmark_api_key'] ) ? npmp_email_clean_secret( wp_unslash( $_POST['npmp_postmark_api_key'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- npmp_email_clean_secret() strips control characters. A key must keep every other character.
			if ( '' !== $postmark_key ) {
				update_option( 'npmp_postmark_api_key', $postmark_key );
			}

		}

		$region = sanitize_key( wp_unslash( $_POST['npmp_aws_region'] ?? $new_settings['aws']['region'] ?? 'us-east-1' ) );
		if ( ! array_key_exists( $region, $aws_regions ) ) {
			$region = 'us-east-1';
		}
		$new_settings['aws']['region'] = $region;

		$aws_port                    = absint( wp_unslash( $_POST['npmp_aws_port'] ?? $new_settings['aws']['port'] ?? 587 ) );
		$new_settings['aws']['port'] = in_array( $aws_port, npmp_email_get_aws_smtp_ports(), true ) ? $aws_port : 587;

		if ( empty( $new_settings['smtp']['port'] ) ) {
			$new_settings['smtp']['port'] = ( 'ssl' === $new_settings['smtp']['encryption'] ) ? 465 : 587;
		}

		if ( 'aws_ses' === $new_settings['provider'] && empty( $new_settings['smtp']['host'] ) ) {
			$new_settings['smtp']['host'] = npmp_email_get_aws_smtp_host( $region );
		}

		if ( empty( $new_settings['from_email'] ) || ! is_email( $new_settings['from_email'] ) ) {
			$errors[] = __( 'Please provide a valid "From" email address.', 'nonprofit-manager' );
		}

		if ( npmp_email_provider_requires_smtp( $new_settings ) ) {
			if ( '' === trim( $new_settings['smtp']['host'] ) ) {
				$errors[] = __( 'SMTP host is required for this email provider.', 'nonprofit-manager' );
			}
			if ( $new_settings['smtp']['port'] <= 0 ) {
				$errors[] = __( 'SMTP port must be a positive number.', 'nonprofit-manager' );
			}
			if ( $new_settings['smtp']['auth'] ) {
				if ( '' === trim( $new_settings['smtp']['username'] ) ) {
					$errors[] = __( 'SMTP username is required when authentication is enabled.', 'nonprofit-manager' );
				}
				if ( '' === trim( $new_settings['smtp']['password'] ) ) {
					$errors[] = __( 'SMTP password is required when authentication is enabled.', 'nonprofit-manager' );
				}
			}
		}

		if ( empty( $errors ) ) {
			npmp_email_update_settings( $new_settings );

			update_option( 'npmp_email_method', npmp_email_provider_requires_smtp( $new_settings ) ? 'smtp' : 'wp_mail' );
			update_option( 'npmp_email_from_email', $new_settings['from_email'] );
			update_option( 'npmp_email_from_name', $new_settings['from_name'] );
			update_option( 'npmp_smtp_host', $new_settings['smtp']['host'] );
			update_option( 'npmp_smtp_port', $new_settings['smtp']['port'] );
			update_option( 'npmp_smtp_encryption', $new_settings['smtp']['encryption'] );
			update_option( 'npmp_smtp_auth', $new_settings['smtp']['auth'] );
			update_option( 'npmp_smtp_username', $new_settings['smtp']['username'] );
			update_option( 'npmp_smtp_password', $new_settings['smtp']['password'] );

			$settings  = $new_settings;
			$notices[] = array(
				'type'    => 'success',
				'message' => __( 'Email settings saved.', 'nonprofit-manager' ),
			);
		} else {
			$settings  = $new_settings;
			$notices[] = array(
				'type'    => 'error',
				'message' => implode( '<br>', array_map( 'esc_html', $errors ) ),
			);
		}
	}

	// Handle test email
	$test_result = '';
	if (
		isset( $_POST['npmp_test_email_nonce'] ) &&
		wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['npmp_test_email_nonce'] ) ), 'npmp_test_email' )
	) {
		$to      = sanitize_email( wp_unslash( $_POST['npmp_test_email'] ?? '' ) );
		$subject = sanitize_text_field( wp_unslash( $_POST['npmp_test_subject'] ?? '' ) );
		$message = sanitize_textarea_field( wp_unslash( $_POST['npmp_test_message'] ?? '' ) );

		if ( $to && $subject && $message ) {
			delete_option( 'npmp_email_last_error' );
			add_action(
				'wp_mail_failed',
				static function ( $wp_error ) {
					update_option( 'npmp_email_last_error', $wp_error );
				}
			);

			$headers = array( 'Content-Type: text/html; charset=UTF-8' );
			$success = npmp_send_mail( $to, $subject, nl2br( $message ), $headers );

			$sent_by = npmp_mail_last_send();
			if ( $success && 'backup' === $sent_by['via'] ) {
				// The email arrives, so without this nobody learns that the
				// settings on this screen don't work.
				$test_result = '<div class="notice notice-warning is-dismissible"><p>' . esc_html__( 'Your main mail server refused the test email, so we sent the test through your backup server. Fix the main server\'s settings below, then send another test. The main server\'s answer:', 'nonprofit-manager' ) . '<br><code class="npmp-error-detail">' . esc_html( '' !== $sent_by['main_error'] ? $sent_by['main_error'] : __( 'WordPress couldn\'t send this email and gave no reason.', 'nonprofit-manager' ) ) . '</code></p></div>';
			} elseif ( $success ) {
				$test_result = '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Your mail server accepted the test email. Check the inbox you sent it to, and the spam folder too.', 'nonprofit-manager' ) . '</p></div>';
			} else {
				$error_msg = esc_html__( 'Failed to send test email.', 'nonprofit-manager' );
				if ( $err = get_option( 'npmp_email_last_error' ) ) {
					$err_details = is_wp_error( $err ) ? $err->get_error_message() : wp_json_encode( $err );
					$error_msg  .= '<br><code class="npmp-error-detail">' . esc_html( $err_details ) . '</code>';
				}
				$test_result = '<div class="notice notice-error is-dismissible"><p>' . wp_kses_post( $error_msg ) . '</p></div>';
			}
		}
	}

	?>
	<div class="wrap npmp-admin-page">
		<?php npmp_admin_page_title( __( 'Email Settings', 'nonprofit-manager' ) ); ?>
		<p><?php echo esc_html( sprintf( /* translators: %s: admin menu name, such as Nonprofit Manager or Club Manager. */ __( 'Choose how %s sends email.', 'nonprofit-manager' ), npmp_label( 'app_name' ) ) ); ?></p>

		<?php foreach ( $notices as $notice ) : ?>
			<div class="notice notice-<?php echo esc_attr( $notice['type'] ); ?> is-dismissible">
				<p><?php echo wp_kses_post( $notice['message'] ); ?></p>
			</div>
		<?php endforeach; ?>

		<?php
		// Display provider test results
		if ( isset( $_GET['provider_test'] ) && 'success' === $_GET['provider_test'] && isset( $_GET['provider_name'] ) ) {
			?>
			<div class="notice notice-success is-dismissible">
				<p><?php /* translators: %s: email service name, such as SendGrid */ echo esc_html( sprintf( __( '%s accepted your credentials.', 'nonprofit-manager' ), sanitize_text_field( wp_unslash( $_GET['provider_name'] ) ) ) ); ?></p>
			</div>
			<?php
		}
		if ( isset( $_GET['provider_test'] ) && 'error' === $_GET['provider_test'] && isset( $_GET['provider_message'] ) ) {
			?>
			<div class="notice notice-error is-dismissible">
				<p><?php echo esc_html( sanitize_text_field( wp_unslash( $_GET['provider_message'] ) ) ); ?></p>
			</div>
			<?php
		}
		/**
		 * Print above the Email Settings form. Pro shows its provider
		 * picker here. Anything printed here sits outside the form.
		 */
		do_action( 'npmp_email_settings_before_form' );
		?>

		<form method="post">
			<?php wp_nonce_field( 'npmp_email_settings', 'npmp_email_settings_nonce' ); ?>

			<!-- Public Email Sender Settings -->
			<div class="npmp-email-card">
				<h2><?php esc_html_e( 'Public email sender', 'nonprofit-manager' ); ?></h2>
				<table class="form-table">
					<tr>
						<th><label for="npmp_email_from_name"><?php esc_html_e( 'Email "From" Name', 'nonprofit-manager' ); ?></label></th>
						<td>
							<input type="text" id="npmp_email_from_name" name="npmp_email_from_name" class="regular-text" value="<?php echo esc_attr( $settings['from_name'] ); ?>">
							<p class="description"><?php esc_html_e( 'This name appears in the "From" field of outgoing emails.', 'nonprofit-manager' ); ?></p>
						</td>
					</tr>
					<tr>
						<th><label for="npmp_email_from_email"><?php esc_html_e( 'Email "From" Address', 'nonprofit-manager' ); ?></label></th>
						<td>
							<input type="email" id="npmp_email_from_email" name="npmp_email_from_email" class="regular-text" value="<?php echo esc_attr( $settings['from_email'] ); ?>" required>
							<p class="description"><?php esc_html_e( 'Use an email address authorized by your mail provider.', 'nonprofit-manager' ); ?></p>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Other Site Email', 'nonprofit-manager' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="npmp_email_from_all_mail" value="1" <?php checked( ! empty( $settings['from_all_mail'] ) ); ?>>
								<?php esc_html_e( 'Send all site email from this address', 'nonprofit-manager' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'Off by default. Nonprofit Manager\'s own email always goes out from the name and address above, and WordPress and your other plugins keep their own From address. Turn this on only if your mail provider accepts no other sender. With SendGrid, Mailgun, Postmark, or Brevo selected, every message goes out from the address above either way.', 'nonprofit-manager' ); ?></p>
						</td>
					</tr>
				</table>
			</div>

			<!-- Email System Settings -->
			<div class="npmp-email-card">
				<h2><?php esc_html_e( 'Email delivery', 'nonprofit-manager' ); ?></h2>
				<table class="form-table">
					<tr>
						<th><label for="npmp_email_provider"><?php esc_html_e( 'Delivery Provider', 'nonprofit-manager' ); ?></label></th>
						<td>
							<select name="npmp_email_provider" id="npmp_email_provider">
								<?php foreach ( $provider_choices as $value => $label ) : ?>
									<?php $is_pro_provider = npmp_email_provider_needs_pro( $value ); ?>
									<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $settings['provider'], $value ); ?> <?php disabled( $is_pro_provider ); ?>>
										<?php echo esc_html( $label ); ?>
									</option>
								<?php endforeach; ?>
							</select>
							<?php if ( ! $is_pro ) : ?>
								<p class="description">
									<?php
									printf(
										/* translators: %s: URL to upgrade page */
										wp_kses_post( __( 'Want to send through Amazon SES, Brevo, SendGrid, Mailgun, or Postmark? <a href="%s" target="_blank">Upgrade to Nonprofit Manager Pro</a>.', 'nonprofit-manager' ) ),
										esc_url( npmp_get_upgrade_url( 'email_provider' ) )
									);
									?>
								</p>
							<?php endif; ?>
						</td>
					</tr>
				</table>

				<!-- WordPress Default Provider -->
				<div class="npmp-provider-block npmp-provider-wordpress" <?php echo 'wordpress' === $settings['provider'] ? '' : 'style="display:none;"'; ?>>
					<div class="npmp-upgrade-notice">
						<p class="npmp-flush">
							<strong><?php esc_html_e( 'Using WordPress Default (wp_mail)', 'nonprofit-manager' ); ?></strong><br>
							<?php esc_html_e( 'Your site sends email through WordPress\'s built-in mailer. On shared hosting, that mail often lands in spam or never arrives.', 'nonprofit-manager' ); ?>
							<?php esc_html_e( 'To send through your own mail server or an email service\'s SMTP login, choose Custom SMTP above.', 'nonprofit-manager' ); ?>
						</p>
					</div>
				</div>

				<!-- Custom SMTP Provider -->
				<div class="npmp-provider-block npmp-provider-smtp" <?php echo 'smtp' === $settings['provider'] ? '' : 'style="display:none;"'; ?>>
					<hr>
					<h3 class="npmp-provider-title"><?php esc_html_e( 'Custom SMTP Configuration', 'nonprofit-manager' ); ?></h3>

					<table class="form-table">
						<tr>
							<th><label for="npmp_smtp_host"><?php esc_html_e( 'SMTP Host', 'nonprofit-manager' ); ?></label></th>
							<td>
								<input type="text" id="npmp_smtp_host" name="npmp_smtp_host" class="regular-text" value="<?php echo esc_attr( $settings['smtp']['host'] ); ?>" placeholder="smtp.example.com">
							</td>
						</tr>
						<tr>
							<th><label for="npmp_smtp_port"><?php esc_html_e( 'SMTP Port', 'nonprofit-manager' ); ?></label></th>
							<td>
								<input type="number" id="npmp_smtp_port" name="npmp_smtp_port" class="small-text" value="<?php echo esc_attr( $settings['smtp']['port'] ); ?>">
								<p class="description"><?php esc_html_e( 'Common: 587 (TLS) or 465 (SSL). Amazon SES also takes 2587 (TLS) and 2465 (SSL), which work on hosts that block 587 and 465, such as DigitalOcean.', 'nonprofit-manager' ); ?></p>
							</td>
						</tr>
						<tr>
							<th><label for="npmp_smtp_encryption"><?php esc_html_e( 'Encryption', 'nonprofit-manager' ); ?></label></th>
							<td>
								<select id="npmp_smtp_encryption" name="npmp_smtp_encryption">
									<option value="tls" <?php selected( $settings['smtp']['encryption'], 'tls' ); ?>><?php esc_html_e( 'TLS (recommended)', 'nonprofit-manager' ); ?></option>
									<option value="ssl" <?php selected( $settings['smtp']['encryption'], 'ssl' ); ?>><?php esc_html_e( 'SSL', 'nonprofit-manager' ); ?></option>
									<option value="none" <?php selected( $settings['smtp']['encryption'], 'none' ); ?>><?php esc_html_e( 'None', 'nonprofit-manager' ); ?></option>
								</select>
							</td>
						</tr>
						<tr>
							<th><label for="npmp_smtp_username"><?php esc_html_e( 'Username', 'nonprofit-manager' ); ?></label></th>
							<td>
								<input type="text" id="npmp_smtp_username" name="npmp_smtp_username" class="regular-text" value="<?php echo esc_attr( $settings['smtp']['username'] ); ?>">
							</td>
						</tr>
						<tr>
							<th><label for="npmp_smtp_password"><?php esc_html_e( 'Password', 'nonprofit-manager' ); ?></label></th>
							<td>
								<input type="password" id="npmp_smtp_password" name="npmp_smtp_password" class="regular-text" autocomplete="new-password" placeholder="<?php echo $settings['smtp']['password'] ? '••••••••' : ''; ?>">
							</td>
						</tr>
						<tr>
							<th><?php esc_html_e( 'Authentication', 'nonprofit-manager' ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="npmp_smtp_auth" value="1" <?php checked( ! empty( $settings['smtp']['auth'] ) ); ?>>
									<?php esc_html_e( 'My SMTP server requires authentication (usually yes)', 'nonprofit-manager' ); ?>
								</label>
								<p class="description"><?php esc_html_e( 'Untick this for a mail server that takes email without a username and password, such as Postfix on the same machine (host localhost, port 25, encryption None).', 'nonprofit-manager' ); ?></p>
							</td>
						</tr>
					</table>
				</div>

				<!-- Pro API Providers -->
				<?php if ( $is_pro ) : ?>
					<!-- AWS SES -->
					<div class="npmp-provider-block npmp-provider-aws_ses" <?php echo 'aws_ses' === $settings['provider'] ? '' : 'style="display:none;"'; ?>>
						<hr>
						<h3 class="npmp-provider-title"><?php esc_html_e( 'Amazon SES Configuration', 'nonprofit-manager' ); ?></h3>
						<p class="description"><?php esc_html_e( 'You connect to Amazon SES over SMTP with an IAM access key that can send email (ses:SendRawEmail). Already have SMTP credentials from the SES console? Choose Custom SMTP instead and enter them there.', 'nonprofit-manager' ); ?></p>
						<?php
						if ( function_exists( 'npmp_pro_get_provider_help' ) ) {
							$help_url = npmp_pro_get_provider_help( 'aws_ses' );
							if ( ! empty( $help_url ) ) {
								?>
								<div class="npmp-provider-help">
									<p class="npmp-flush">
										<a href="<?php echo esc_url( $help_url ); ?>" target="_blank"><?php esc_html_e( 'Get your credentials here', 'nonprofit-manager' ); ?> &rarr;</a>
									</p>
								</div>
								<?php
							}
						}
						?>
						<table class="form-table">
							<tr>
								<th><label for="npmp_aws_region"><?php esc_html_e( 'AWS Region', 'nonprofit-manager' ); ?></label></th>
								<td>
									<select name="npmp_aws_region" id="npmp_aws_region" class="regular-text">
										<?php foreach ( $aws_regions as $region_key => $region_name ) : ?>
											<option value="<?php echo esc_attr( $region_key ); ?>" <?php selected( $settings['aws']['region'], $region_key ); ?>>
												<?php echo esc_html( $region_name ); ?>
											</option>
										<?php endforeach; ?>
									</select>
									<p class="description"><?php esc_html_e( 'Select the AWS region where your SES service is configured.', 'nonprofit-manager' ); ?></p>
								</td>
							</tr>
							<tr>
								<th><label for="npmp_aws_port"><?php esc_html_e( 'SMTP Port', 'nonprofit-manager' ); ?></label></th>
								<td>
									<select name="npmp_aws_port" id="npmp_aws_port">
										<?php foreach ( npmp_email_get_aws_smtp_ports() as $aws_port_option ) : ?>
											<option value="<?php echo esc_attr( $aws_port_option ); ?>" <?php selected( (int) $settings['aws']['port'], $aws_port_option ); ?>><?php echo esc_html( $aws_port_option ); ?></option>
										<?php endforeach; ?>
									</select>
									<p class="description"><?php esc_html_e( 'Use 587 unless your host blocks it. DigitalOcean and some other hosts block 587 and 465, so pick 2587 there.', 'nonprofit-manager' ); ?></p>
								</td>
							</tr>
							<tr>
								<th><label for="npmp_aws_ses_access_key"><?php esc_html_e( 'Access Key ID', 'nonprofit-manager' ); ?></label></th>
								<td>
									<input type="password" id="npmp_aws_ses_access_key" name="npmp_aws_ses_access_key" class="regular-text" autocomplete="new-password" placeholder="<?php echo get_option( 'npmp_aws_ses_access_key', '' ) ? '••••••••' : ''; ?>">
									<p class="description"><?php esc_html_e( 'Enter your AWS Access Key ID. Leave blank to keep existing key.', 'nonprofit-manager' ); ?></p>
								</td>
							</tr>
							<tr>
								<th><label for="npmp_aws_ses_secret_key"><?php esc_html_e( 'Secret Access Key', 'nonprofit-manager' ); ?></label></th>
								<td>
									<input type="password" id="npmp_aws_ses_secret_key" name="npmp_aws_ses_secret_key" class="regular-text" autocomplete="new-password" placeholder="<?php echo get_option( 'npmp_aws_ses_secret_key', '' ) ? '••••••••' : ''; ?>">
									<p class="description"><?php esc_html_e( 'Enter your AWS Secret Access Key. Leave blank to keep existing key.', 'nonprofit-manager' ); ?></p>
								</td>
							</tr>
						</table>
</div>

					<!-- Brevo -->
					<div class="npmp-provider-block npmp-provider-brevo" <?php echo 'brevo' === $settings['provider'] ? '' : 'style="display:none;"'; ?>>
						<hr>
						<h3 class="npmp-provider-title"><?php esc_html_e( 'Brevo (Sendinblue) API Configuration', 'nonprofit-manager' ); ?></h3>
						<?php
						if ( function_exists( 'npmp_pro_get_provider_help' ) ) {
							$help_url = npmp_pro_get_provider_help( 'brevo' );
							if ( ! empty( $help_url ) ) {
								?>
								<div class="npmp-provider-help">
									<p class="npmp-flush">
										<a href="<?php echo esc_url( $help_url ); ?>" target="_blank"><?php esc_html_e( 'Get your credentials here', 'nonprofit-manager' ); ?> &rarr;</a>
									</p>
								</div>
								<?php
							}
						}
						?>
						<table class="form-table">
							<tr>
								<th><label for="npmp_brevo_api_key"><?php esc_html_e( 'API Key', 'nonprofit-manager' ); ?></label></th>
								<td>
									<input type="password" id="npmp_brevo_api_key" name="npmp_brevo_api_key" class="regular-text" autocomplete="new-password" placeholder="<?php echo get_option( 'npmp_brevo_api_key', '' ) ? '••••••••' : ''; ?>">
									<p class="description"><?php esc_html_e( 'Enter your Brevo v3 API key. Leave blank to keep existing key.', 'nonprofit-manager' ); ?></p>
								</td>
							</tr>
						</table>
</div>

					<!-- SendGrid -->
					<div class="npmp-provider-block npmp-provider-sendgrid" <?php echo 'sendgrid' === $settings['provider'] ? '' : 'style="display:none;"'; ?>>
						<hr>
						<h3 class="npmp-provider-title"><?php esc_html_e( 'SendGrid API Configuration', 'nonprofit-manager' ); ?></h3>
						<?php
						if ( function_exists( 'npmp_pro_get_provider_help' ) ) {
							$help_url = npmp_pro_get_provider_help( 'sendgrid' );
							if ( ! empty( $help_url ) ) {
								?>
								<div class="npmp-provider-help">
									<p class="npmp-flush">
										<a href="<?php echo esc_url( $help_url ); ?>" target="_blank"><?php esc_html_e( 'Get your credentials here', 'nonprofit-manager' ); ?> &rarr;</a>
									</p>
								</div>
								<?php
							}
						}
						?>
						<table class="form-table">
							<tr>
								<th><label for="npmp_sendgrid_api_key"><?php esc_html_e( 'API Key', 'nonprofit-manager' ); ?></label></th>
								<td>
									<input type="password" id="npmp_sendgrid_api_key" name="npmp_sendgrid_api_key" class="regular-text" autocomplete="new-password" placeholder="<?php echo get_option( 'npmp_sendgrid_api_key', '' ) ? '••••••••' : ''; ?>">
									<p class="description"><?php esc_html_e( 'Enter your SendGrid API key with Mail Send permission. Leave blank to keep existing key.', 'nonprofit-manager' ); ?></p>
								</td>
							</tr>
						</table>
</div>

					<!-- Mailgun -->
					<div class="npmp-provider-block npmp-provider-mailgun" <?php echo 'mailgun' === $settings['provider'] ? '' : 'style="display:none;"'; ?>>
						<hr>
						<h3 class="npmp-provider-title"><?php esc_html_e( 'Mailgun API Configuration', 'nonprofit-manager' ); ?></h3>
						<?php
						if ( function_exists( 'npmp_pro_get_provider_help' ) ) {
							$help_url = npmp_pro_get_provider_help( 'mailgun' );
							if ( ! empty( $help_url ) ) {
								?>
								<div class="npmp-provider-help">
									<p class="npmp-flush">
										<a href="<?php echo esc_url( $help_url ); ?>" target="_blank"><?php esc_html_e( 'Get your credentials here', 'nonprofit-manager' ); ?> &rarr;</a>
									</p>
								</div>
								<?php
							}
						}
						?>
						<table class="form-table">
							<tr>
								<th><label for="npmp_mailgun_api_key"><?php esc_html_e( 'API Key', 'nonprofit-manager' ); ?></label></th>
								<td>
									<input type="password" id="npmp_mailgun_api_key" name="npmp_mailgun_api_key" class="regular-text" autocomplete="new-password" placeholder="<?php echo get_option( 'npmp_mailgun_api_key', '' ) ? '••••••••' : ''; ?>">
									<p class="description"><?php esc_html_e( 'Enter your Mailgun API key. Leave blank to keep existing key.', 'nonprofit-manager' ); ?></p>
								</td>
							</tr>
							<tr>
								<th><label for="npmp_mailgun_domain"><?php esc_html_e( 'Domain', 'nonprofit-manager' ); ?></label></th>
								<td>
									<input type="text" id="npmp_mailgun_domain" name="npmp_mailgun_domain" class="regular-text" value="<?php echo esc_attr( get_option( 'npmp_mailgun_domain', '' ) ); ?>" placeholder="mg.yourdomain.com">
									<p class="description"><?php esc_html_e( 'Enter your Mailgun sending domain.', 'nonprofit-manager' ); ?></p>
								</td>
							</tr>
						</table>
</div>

					<!-- Postmark -->
					<div class="npmp-provider-block npmp-provider-postmark" <?php echo 'postmark' === $settings['provider'] ? '' : 'style="display:none;"'; ?>>
						<hr>
						<h3 class="npmp-provider-title"><?php esc_html_e( 'Postmark API Configuration', 'nonprofit-manager' ); ?></h3>
						<?php
						if ( function_exists( 'npmp_pro_get_provider_help' ) ) {
							$help_url = npmp_pro_get_provider_help( 'postmark' );
							if ( ! empty( $help_url ) ) {
								?>
								<div class="npmp-provider-help">
									<p class="npmp-flush">
										<a href="<?php echo esc_url( $help_url ); ?>" target="_blank"><?php esc_html_e( 'Get your credentials here', 'nonprofit-manager' ); ?> &rarr;</a>
									</p>
								</div>
								<?php
							}
						}
						?>
						<table class="form-table">
							<tr>
								<th><label for="npmp_postmark_api_key"><?php esc_html_e( 'Server API Token', 'nonprofit-manager' ); ?></label></th>
								<td>
									<input type="password" id="npmp_postmark_api_key" name="npmp_postmark_api_key" class="regular-text" autocomplete="new-password" placeholder="<?php echo get_option( 'npmp_postmark_api_key', '' ) ? '••••••••' : ''; ?>">
									<p class="description"><?php esc_html_e( 'Enter your Postmark Server API Token. Leave blank to keep existing token.', 'nonprofit-manager' ); ?></p>
								</td>
							</tr>
						</table>
</div>

				<?php endif; ?>

				<?php submit_button( __( 'Save email settings', 'nonprofit-manager' ), 'primary', 'submit', false ); ?>
			</div>
		</form>

		<!-- Test Email Section -->
		<div class="npmp-email-card">
			<h2><?php esc_html_e( 'Send a test email', 'nonprofit-manager' ); ?></h2>
			<p><?php esc_html_e( 'Send yourself a test email to check your settings.', 'nonprofit-manager' ); ?></p>

			<?php echo wp_kses_post( $test_result ); ?>

			<form method="post">
				<?php wp_nonce_field( 'npmp_test_email', 'npmp_test_email_nonce' ); ?>
				<table class="form-table">
					<tr>
						<th><label for="npmp_test_email"><?php esc_html_e( 'Recipient Email', 'nonprofit-manager' ); ?></label></th>
						<td>
							<input type="email" id="npmp_test_email" name="npmp_test_email" class="regular-text" value="<?php echo esc_attr( wp_get_current_user()->user_email ); ?>" required>
						</td>
					</tr>
					<tr>
						<th><label for="npmp_test_subject"><?php esc_html_e( 'Subject', 'nonprofit-manager' ); ?></label></th>
						<td>
							<input type="text" id="npmp_test_subject" name="npmp_test_subject" class="regular-text" value="<?php echo esc_attr__( 'Test Email from Nonprofit Manager', 'nonprofit-manager' ); ?>" required>
						</td>
					</tr>
					<tr>
						<th><label for="npmp_test_message"><?php esc_html_e( 'Message', 'nonprofit-manager' ); ?></label></th>
						<td>
							<textarea id="npmp_test_message" name="npmp_test_message" rows="4" class="large-text" required><?php echo esc_textarea( __( "This is a test email from Nonprofit Manager.\n\nIf it reached you, your email settings work.", 'nonprofit-manager' ) ); ?></textarea>
						</td>
					</tr>
				</table>
				<?php submit_button( __( 'Send test email', 'nonprofit-manager' ), 'secondary' ); ?>
			</form>
		</div>

		<script>
		jQuery(document).ready(function($) {
			$('#npmp_email_provider').on('change', function() {
				var provider = $(this).val();
				$('.npmp-provider-block').hide();

				if (provider === 'wordpress') {
					$('.npmp-provider-wordpress').show();
				} else if (provider === 'smtp') {
					$('.npmp-provider-smtp').show();
				} else {
					// Show provider-specific API configuration
					$('.npmp-provider-' + provider).show();
				}
			});
		});
		</script>
	</div>
	<?php
}
class NPMP_Member_Manager {

	private static $instance = null;

	/**
	 * Addresses already looked up in this request: lowercase email => contact
	 * ID, or 0 when no contact holds it. lookup_emails() fills it one batch at
	 * a time, so an import's add_member() and get_member_by_email() calls skip
	 * the unindexed meta_value scan they would each run otherwise. Cleared for
	 * an address whenever its npmp_email meta changes.
	 *
	 * @var array<string,int>
	 */
	private $email_index = array();

	/**
	 * Singleton accessor.
	 *
	 * @return self
	 */
	public static function get_instance() {
		return self::$instance ?: ( self::$instance = new self() );
	}

	/**
	 * Map logical member fields to stored post meta keys.
	 *
	 * @return array
	 */
	private function meta_keys() {
		return array(
			'email'            => 'npmp_email',
			'membership_level' => 'npmp_membership_level',
			'status'           => 'npmp_status',
			'phone'            => 'npmp_phone',
			'mobile'           => 'npmp_mobile',
			'address_line1'    => 'npmp_address_line1',
			'address_line2'    => 'npmp_address_line2',
			'city'             => 'npmp_city',
			'state'            => 'npmp_state',
			'postal_code'      => 'npmp_postal_code',
			'country'          => 'npmp_country',
			'tags'             => 'npmp_tags',
			'source'           => 'npmp_source',
			'last_contacted'   => 'npmp_last_contacted',
			'notes'            => 'npmp_notes',
			'last_donation_at' => 'npmp_last_donation_at',
			'donation_count'   => 'npmp_donation_count',
			'donation_total'   => 'npmp_donation_total',
			// Currency donation_total is in. Absent on donors recorded before
			// currency support, whose totals are US dollars.
			'donation_currency' => 'npmp_donation_currency',
			// Per-currency totals, stored only for a donor who has given in
			// more than one currency. Amounts in different currencies are never
			// added together.
			'donation_totals'  => 'npmp_donation_totals',
		);
	}

	/**
	 * Allowed columns for updates.
	 *
	 * @return array
	 */
	private function allowed_columns() {
		return array(
			'name',
			'email',
			'membership_level',
			'status',
			'phone',
			'mobile',
			'address_line1',
			'address_line2',
			'city',
			'state',
			'postal_code',
			'country',
			'tags',
			'source',
			'last_contacted',
			'notes',
			'last_donation_at',
			'donation_count',
			'donation_total',
			'donation_currency',
			'donation_totals',
		);
	}

	/**
	 * Available member statuses.
	 *
	 * @return array
	 */
	public function get_statuses() {
		return array(
			'subscribed'   => __( 'Active', 'nonprofit-manager' ),
			'pending'      => __( 'Pending', 'nonprofit-manager' ),
			'donor'        => __( 'Donor', 'nonprofit-manager' ),
			'volunteer'    => __( 'Volunteer', 'nonprofit-manager' ),
			'partner'      => __( 'Partner', 'nonprofit-manager' ),
			'inactive'     => __( 'Inactive', 'nonprofit-manager' ),
			'unsubscribed' => __( 'Unsubscribed', 'nonprofit-manager' ),
		);
	}

	/**
	 * Normalise a status value.
	 *
	 * @param string $status Raw status.
	 * @return string
	 */
	private function normalize_status( $status ) {
		$status  = sanitize_key( $status );
		$choices = $this->get_statuses();
		if ( array_key_exists( $status, $choices ) ) {
			return $status;
		}
		return 'subscribed';
	}

	/**
	 * Normalise a tag string.
	 *
	 * @param string|array $tags Raw tags.
	 * @return string
	 */
	private function normalize_tags( $tags ) {
		if ( is_array( $tags ) ) {
			$tags = implode( ',', $tags );
		}
		$list = array_filter(
			array_map(
				static function ( $tag ) {
					$tag = trim( $tag );
					if ( '' === $tag ) {
						return '';
					}
					return sanitize_text_field( $tag );
				},
				preg_split( '/[,;]/', (string) $tags )
			)
		);

		$list = array_unique( $list );
		return implode( ',', $list );
	}

	/**
	 * Read a "Date Added" value from incoming member data.
	 *
	 * @param array $data Raw data. Reads created_at.
	 * @return array{local:string,gmt:string}|null
	 */
	private function parse_added_date( $data ) {
		if ( ! is_array( $data ) || empty( $data['created_at'] ) || ! function_exists( 'npmp_import_parse_added_date' ) ) {
			return null;
		}
		return npmp_import_parse_added_date( $data['created_at'] );
	}

	/**
	 * Sanitise incoming member data.
	 *
	 * @param array  $data    Raw data.
	 * @param string $context create|update|system.
	 * @return array
	 */
	private function sanitize_member_data( $data, $context = 'update' ) {
		$clean   = array();
		$allowed = $this->allowed_columns();

		foreach ( (array) $data as $key => $value ) {
			if ( ! in_array( $key, $allowed, true ) ) {
				continue;
			}

			switch ( $key ) {
				case 'email':
					$value = sanitize_email( $value );
					if ( empty( $value ) ) {
						continue 2;
					}
					break;
				case 'notes':
					$value = wp_kses_post( $value );
					break;
				case 'tags':
					$value = $this->normalize_tags( $value );
					break;
				case 'status':
					$value = $this->normalize_status( $value );
					break;
				case 'donation_total':
					$value = floatval( $value );
					break;
				case 'donation_currency':
					$value = npmp_normalize_currency_code( $value );
					break;
				case 'donation_totals':
					$totals = array();
					foreach ( is_array( $value ) ? $value : array() as $code => $total ) {
						$code = npmp_normalize_currency_code( $code );
						if ( '' !== $code ) {
							$totals[ $code ] = (float) $total;
						}
					}
					// One currency (or none) needs no breakdown: donation_total
					// and donation_currency already say it all.
					$value = count( $totals ) > 1 ? $totals : null;
					break;
				case 'donation_count':
					$value = intval( $value );
					break;
				case 'last_contacted':
				case 'last_donation_at':
					// strtotime() returns false for a string it can't parse. Guard it
					// so an unparsable value clears the field instead of silently
					// storing the Unix epoch (1970-01-01), which gmdate( …, false )
					// would otherwise coerce to and save as if it were real data.
					$parsed_time = $value ? strtotime( $value ) : false;
					$value       = $parsed_time ? gmdate( 'Y-m-d H:i:s', $parsed_time ) : null;
					break;
				default:
					$value = sanitize_text_field( $value );
					break;
			}

			$clean[ $key ] = $value;
		}

		if ( 'create' === $context ) {
			if ( ! isset( $clean['status'] ) ) {
				$clean['status'] = 'subscribed';
			}
		}

		return $clean;
	}

	/**
	 * Build a member object from a post.
	 *
	 * @param WP_Post $post Contact post.
	 * @return object
	 */
	private function hydrate_member_from_post( $post ) {
		$meta_keys = $this->meta_keys();
		$meta      = array();

		foreach ( $meta_keys as $property => $meta_key ) {
			$meta[ $property ] = get_post_meta( $post->ID, $meta_key, true );
		}

		$member = (object) array(
			'id'               => $post->ID,
			'name'             => $post->post_title,
			'email'            => isset( $meta['email'] ) ? sanitize_email( $meta['email'] ) : '',
			'membership_level' => isset( $meta['membership_level'] ) ? sanitize_text_field( $meta['membership_level'] ) : '',
			'status'           => isset( $meta['status'] ) ? $this->normalize_status( $meta['status'] ) : 'subscribed',
			'phone'            => isset( $meta['phone'] ) ? $meta['phone'] : '',
			'mobile'           => isset( $meta['mobile'] ) ? $meta['mobile'] : '',
			'address_line1'    => isset( $meta['address_line1'] ) ? $meta['address_line1'] : '',
			'address_line2'    => isset( $meta['address_line2'] ) ? $meta['address_line2'] : '',
			'city'             => isset( $meta['city'] ) ? $meta['city'] : '',
			'state'            => isset( $meta['state'] ) ? $meta['state'] : '',
			'postal_code'      => isset( $meta['postal_code'] ) ? $meta['postal_code'] : '',
			'country'          => isset( $meta['country'] ) ? $meta['country'] : '',
			'tags'             => isset( $meta['tags'] ) ? $meta['tags'] : '',
			'source'           => isset( $meta['source'] ) ? $meta['source'] : '',
			'last_contacted'   => isset( $meta['last_contacted'] ) ? $meta['last_contacted'] : '',
			'notes'            => isset( $meta['notes'] ) ? $meta['notes'] : '',
			'last_donation_at' => isset( $meta['last_donation_at'] ) ? $meta['last_donation_at'] : '',
			'donation_count'   => isset( $meta['donation_count'] ) ? (int) $meta['donation_count'] : 0,
			'donation_total'   => isset( $meta['donation_total'] ) ? (float) $meta['donation_total'] : 0.0,
			'donation_currency' => npmp_record_currency( $meta['donation_currency'] ?? '' ),
			'donation_totals'  => ! empty( $meta['donation_totals'] ) && is_array( $meta['donation_totals'] ) ? $meta['donation_totals'] : array(),
			'created_at'       => $post->post_date,
			'updated_at'       => $post->post_modified,
		);

		if ( empty( $member->name ) && $member->email ) {
			$member->name = $member->email;
		}

		return $member;
	}

	/**
	 * Store a member in the object cache.
	 *
	 * @param object $member Member object.
	 * @return void
	 */
	private function cache_member( $member ) {
		if ( ! $member || empty( $member->id ) ) {
			return;
		}

		wp_cache_set( 'npmp_member_' . $member->id, $member, 'npmp_members', 300 );

		if ( ! empty( $member->email ) ) {
			wp_cache_set( 'npmp_member_email_' . strtolower( $member->email ), $member, 'npmp_members', 300 );
		}
	}

	/**
	 * Clear cached member data.
	 *
	 * @param int    $member_id Member ID.
	 * @param string $email     Email address.
	 * @return void
	 */
	private function clear_cache( $member_id = 0, $email = '' ) {
		if ( $member_id ) {
			wp_cache_delete( 'npmp_member_' . $member_id, 'npmp_members' );
		}
		if ( $email ) {
			wp_cache_delete( 'npmp_member_email_' . strtolower( $email ), 'npmp_members' );
		}
		wp_cache_delete( 'npmp_members_all', 'npmp_members' );
	}

	/**
	 * Contact IDs whose name, notes, email, or tags contain the search text.
	 *
	 * @param string $search Search text.
	 * @return int[] Never empty, so WP_Query matches nothing on no hits.
	 */
	private function search_member_ids( $search ) {
		global $wpdb;
		$like = '%' . $wpdb->esc_like( (string) $search ) . '%';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- One search query per list load.
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT p.ID FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key IN ( 'npmp_email', 'npmp_tags' ) WHERE p.post_type = 'npmp_contact' AND ( p.post_title LIKE %s OR p.post_content LIKE %s OR m.meta_value LIKE %s )",
				$like,
				$like,
				$like
			)
		);
		$ids = array_map( 'intval', (array) $ids );
		return $ids ? $ids : array( 0 );
	}

	/**
	 * Build WP_Query arguments for member lookups.
	 *
	 * @param array $args Raw arguments.
	 * @return array
	 */
	private function build_query_args( $args = array() ) {
		$args = wp_parse_args(
			$args,
			array(
				'status'   => '',
				'level'    => '',
				'tag'      => '',
				'search'   => '',
				'orderby'  => 'created_at',
				'order'    => 'DESC',
				'paged'    => 1,
				'per_page' => 20,
				// Free stores no groups. Pro reads this (a term ID or slug) in
				// the npmp_members_query_args filter below.
				'group'    => '',
			)
		);

		$per_page = (int) $args['per_page'];
		if ( 0 === $per_page ) {
			$per_page = 20;
		}

		$query = array(
			'post_type'      => 'npmp_contact',
			'post_status'    => array( 'publish' ),
			'paged'          => max( 1, absint( $args['paged'] ) ),
			'posts_per_page' => $per_page,
			'no_found_rows'  => false,
		);

		if ( -1 === $per_page ) {
			$query['posts_per_page'] = -1;
			$query['no_found_rows']  = true;
		}

		// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- CRM export filters rely on post meta values.
		$meta_query = array( 'relation' => 'AND' );

		if ( $args['status'] && 'all' !== $args['status'] ) {
			$meta_query[] = array(
				'key'   => 'npmp_status',
				'value' => $this->normalize_status( $args['status'] ),
				'compare' => '=',
			);
		}

		if ( $args['level'] ) {
			$meta_query[] = array(
				'key'   => 'npmp_membership_level',
				'value' => sanitize_text_field( $args['level'] ),
				'compare' => '=',
			);
		}

		if ( $args['tag'] ) {
			$meta_query[] = array(
				'key'     => 'npmp_tags',
				'value'   => sanitize_text_field( $args['tag'] ),
				'compare' => 'LIKE',
			);
		}

		if ( $args['search'] ) {
			// Match the name, notes, email, or tags. WordPress's 's' ANDs with a
			// meta_query, so "Smith" used to miss Jane Smith at jane.doe@.
			$query['post__in'] = $this->search_member_ids( $args['search'] );
		}

		if ( count( $meta_query ) > 1 ) {
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- CRM export filters rely on post meta values.
			$query['meta_query'] = $meta_query;
		}

		$orderby = sanitize_key( $args['orderby'] );
		$order   = strtoupper( $args['order'] );
		if ( ! in_array( $order, array( 'ASC', 'DESC' ), true ) ) {
			$order = 'DESC';
		}

		switch ( $orderby ) {
			case 'name':
				$query['orderby'] = 'title';
				break;
			case 'status':
				$query['orderby']  = 'meta_value';
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Sorting by status relies on member metadata.
				$query['meta_key'] = 'npmp_status';
				break;
			case 'membership_level':
				$query['orderby']  = 'meta_value';
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Sorting by membership level relies on member metadata.
				$query['meta_key'] = 'npmp_membership_level';
				break;
			case 'donation_total':
				$query['orderby']  = 'meta_value_num';
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Sorting by donation total relies on member metadata.
				$query['meta_key'] = 'npmp_donation_total';
				break;
			case 'last_donation_at':
				$query['orderby']   = 'meta_value';
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Sorting by last donation timestamp relies on member metadata.
				$query['meta_key']  = 'npmp_last_donation_at';
				$query['meta_type'] = 'DATETIME';
				break;
			case 'created_at':
			default:
				$query['orderby'] = 'date';
				break;
		}

		$query['order'] = $order;

		/**
		 * Filter the WP_Query arguments behind get_members() and
		 * count_members(). Pro answers "members in group X": when
		 * `$args['group']` holds a term ID or slug it adds a tax_query on
		 * its `npmp_group` taxonomy.
		 *
		 * @param array $query WP_Query arguments for npmp_contact posts.
		 * @param array $args  The caller's arguments after defaults (status,
		 *                     level, tag, search, orderby, order, paged,
		 *                     per_page, group, and anything else passed).
		 */
		return (array) apply_filters( 'npmp_members_query_args', $query, $args );
	}

	/**
	 * Retrieve a member by ID.
	 *
	 * @param int $id Member ID.
	 * @return object|null
	 */
	public function get_member_by_id( $id ) {
		$id = absint( $id );
		if ( ! $id ) {
			return null;
		}

		$cache_key = 'npmp_member_' . $id;
		$member    = wp_cache_get( $cache_key, 'npmp_members' );

		if ( false !== $member ) {
			return $member;
		}

		$post = get_post( $id );
		if ( ! $post || 'npmp_contact' !== $post->post_type || 'publish' !== $post->post_status ) {
			return null;
		}

		$member = $this->hydrate_member_from_post( $post );
		$this->cache_member( $member );

		return $member;
	}

	/**
	 * Retrieve a member by email address.
	 *
	 * @param string $email Email.
	 * @return object|null
	 */
	public function get_member_by_email( $email ) {
		$email = sanitize_email( $email );
		if ( ! $email ) {
			return null;
		}

		$cache_key = 'npmp_member_email_' . strtolower( $email );
		$member    = wp_cache_get( $cache_key, 'npmp_members' );

		if ( false !== $member ) {
			return $member;
		}

		$lower = strtolower( $email );
		if ( isset( $this->email_index[ $lower ] ) ) {
			if ( 0 === $this->email_index[ $lower ] ) {
				return null;
			}
			$member = $this->get_member_by_id( $this->email_index[ $lower ] );
			if ( $member && strtolower( (string) $member->email ) === $lower ) {
				return $member;
			}
			unset( $this->email_index[ $lower ] );
		}

		$query = new WP_Query(
			array(
				'post_type'      => 'npmp_contact',
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'no_found_rows'  => true,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Member lookup by email depends on meta storage.
				'meta_query'     => array(
					array(
						'key'   => 'npmp_email',
						'value' => $email,
						'compare' => '=',
					),
				),
			)
		);

		if ( empty( $query->posts ) ) {
			return null;
		}

		$member = $this->hydrate_member_from_post( $query->posts[0] );
		$this->cache_member( $member );

		return $member;
	}

	/**
	 * Determine if an email already exists.
	 *
	 * @param string $email Email address.
	 * @return bool
	 */
	public function email_exists( $email ) {
		return (bool) $this->get_member_by_email( $email );
	}

	/**
	 * Look up a batch of addresses in one query and remember the answers for
	 * this request, so later get_member_by_email() and add_member() calls for
	 * them cost no query. Every importer calls it once per batch.
	 *
	 * Matches the way get_member_by_email() matches (published contacts, the
	 * database's own comparison), and the oldest contact wins an address two
	 * contacts share.
	 *
	 * @param string[] $emails Email addresses.
	 * @return array<string,array{id:int,status:string}> Contacts found, keyed by lowercase email.
	 */
	public function lookup_emails( array $emails ) {
		global $wpdb;
		$emails = array_values( array_unique( array_filter( array_map( 'sanitize_email', array_map( 'strval', $emails ) ) ) ) );
		if ( ! $emails ) {
			return array();
		}

		$found = array();
		foreach ( array_chunk( $emails, 500 ) as $chunk ) {
			$in = implode( ',', array_fill( 0, count( $chunk ), '%s' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $in is a placeholder list.
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT e.post_id AS id, e.meta_value AS email, s.meta_value AS status FROM {$wpdb->postmeta} e INNER JOIN {$wpdb->posts} p ON p.ID = e.post_id LEFT JOIN {$wpdb->postmeta} s ON s.post_id = e.post_id AND s.meta_key = 'npmp_status' WHERE e.meta_key = 'npmp_email' AND p.post_type = 'npmp_contact' AND p.post_status = 'publish' AND e.meta_value IN ($in) ORDER BY e.post_id DESC", $chunk ) );
			foreach ( (array) $rows as $row ) {
				// Ordered newest first, so the oldest contact for an address wins.
				$found[ strtolower( (string) $row->email ) ] = array(
					'id'     => (int) $row->id,
					'status' => '' === (string) $row->status ? 'subscribed' : (string) $row->status,
				);
			}
		}

		foreach ( $emails as $email ) {
			$lower                       = strtolower( $email );
			$this->email_index[ $lower ] = isset( $found[ $lower ] ) ? $found[ $lower ]['id'] : 0;
		}
		foreach ( $found as $lower => $contact ) {
			$this->email_index[ $lower ] = $contact['id'];
		}
		return $found;
	}

	/**
	 * Drop what lookup_emails() remembered about an address.
	 *
	 * @param string $email Email address, or '' to drop everything.
	 * @return void
	 */
	public function forget_email( $email = '' ) {
		if ( '' === (string) $email ) {
			$this->email_index = array();
			return;
		}
		unset( $this->email_index[ strtolower( (string) $email ) ] );
	}

	/**
	 * Add a new member.
	 *
	 * @param array $data Member data.
	 * @return int|WP_Error
	 */
	public function add_member( $data ) {
		$clean = $this->sanitize_member_data( $data, 'create' );

		 if ( empty( $clean['email'] ) ) {
			return new WP_Error( 'npmp_missing_email', __( 'An email address is required for every contact.', 'nonprofit-manager' ) );
		 }

		if ( $this->email_exists( $clean['email'] ) ) {
			return new WP_Error( 'npmp_member_exists', __( 'A contact with this email already exists.', 'nonprofit-manager' ) );
		}

		$clean = wp_parse_args(
			$clean,
			array(
				'name'             => '',
				'membership_level' => '',
				'status'           => 'subscribed',
				'source'           => 'manual',
			)
		);

		$name = $clean['name'];
		unset( $clean['name'] );

		$meta_keys  = $this->meta_keys();
		$meta_input = array();

		foreach ( $clean as $property => $value ) {
			if ( ! array_key_exists( $property, $meta_keys ) ) {
				continue;
			}

			if ( null === $value ) {
				continue;
			}

			$meta_input[ $meta_keys[ $property ] ] = $value;
		}

		$postarr = array(
			'post_type'   => 'npmp_contact',
			'post_status' => 'publish',
			'post_title'  => $name ? $name : $clean['email'],
			'meta_input'  => $meta_input,
		);

		// The day the contact first joined, from an import's "Date Added"
		// column. The contact list's Added column reads post_date.
		$added = $this->parse_added_date( $data );
		if ( $added ) {
			$postarr['post_date']     = $added['local'];
			$postarr['post_date_gmt'] = $added['gmt'];
		}

		$post_id = wp_insert_post( $postarr, true );

		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		$this->email_index[ strtolower( $clean['email'] ) ] = (int) $post_id;
		$member = $this->get_member_by_id( $post_id );
		$this->cache_member( $member );

		return $post_id;
	}

	/**
	 * Update an existing member.
	 *
	 * @param int   $id   Member ID.
	 * @param array $data Data to update.
	 * @return bool|WP_Error
	 */
	public function update_member( $id, $data ) {
		$member = $this->get_member_by_id( $id );
		if ( ! $member ) {
			return new WP_Error( 'npmp_member_not_found', __( 'Contact not found.', 'nonprofit-manager' ) );
		}

		$clean = $this->sanitize_member_data( $data, 'update' );

		if ( isset( $clean['email'] ) && $clean['email'] && $clean['email'] !== $member->email && $this->email_exists( $clean['email'] ) ) {
			return new WP_Error( 'npmp_member_exists', __( 'Another contact already uses that email address.', 'nonprofit-manager' ) );
		}

		if ( empty( $clean ) && empty( $data['created_at'] ) ) {
			return true;
		}

		$dirty_email = $member->email;
		$post_update = array( 'ID' => $member->id );

		if ( isset( $clean['name'] ) ) {
			$post_update['post_title'] = $clean['name'] ? $clean['name'] : ( $clean['email'] ?? $member->email );
			unset( $clean['name'] );
		} elseif ( ! empty( $clean['email'] ) && 0 === strcasecmp( (string) $member->name, (string) $member->email ) ) {
			// A contact with no name shows their address as the name.
			$post_update['post_title'] = $clean['email'];
		}

		// An import that updates existing contacts can only move "Added"
		// earlier. A contact who joined in 2019 and again in a 2024 export
		// keeps 2019.
		$added = $this->parse_added_date( $data );
		if ( $added && ( empty( $member->created_at ) || strtotime( $added['local'] ) < strtotime( $member->created_at ) ) ) {
			$post_update['post_date']     = $added['local'];
			$post_update['post_date_gmt'] = $added['gmt'];
			$post_update['edit_date']     = true;
		}

		if ( count( $post_update ) > 1 ) {
			$result = wp_update_post( $post_update, true );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}

		$meta_keys = $this->meta_keys();

		foreach ( $meta_keys as $property => $meta_key ) {
			if ( ! array_key_exists( $property, $clean ) ) {
				continue;
			}

			$value = $clean[ $property ];

			if ( null === $value || '' === $value ) {
				delete_post_meta( $member->id, $meta_key );
			} else {
				update_post_meta( $member->id, $meta_key, $value );
			}
		}

		$new_email = $clean['email'] ?? $member->email;
		$this->clear_cache( $member->id, $dirty_email );
		if ( strtolower( (string) $new_email ) !== strtolower( (string) $dirty_email ) ) {
			$this->forget_email( $dirty_email );
			$this->forget_email( $new_email );
			wp_cache_delete( 'npmp_member_email_' . strtolower( (string) $new_email ), 'npmp_members' );
			if ( function_exists( 'npmp_contact_email_moved' ) ) {
				npmp_contact_email_moved( (int) $member->id, (string) $dirty_email, (string) $new_email );
			}
		}
		$this->cache_member( $this->get_member_by_id( $member->id ) );

		return true;
	}

	/**
	 * Delete a member permanently.
	 *
	 * @param int $id Member ID.
	 * @return int|false
	 */
	public function delete_member( $id ) {
		$member = $this->get_member_by_id( $id );
		if ( ! $member ) {
			return false;
		}

		$result = wp_delete_post( $member->id, true );
		if ( ! $result ) {
			return false;
		}

		$this->clear_cache( $member->id, $member->email );
		$this->forget_email( $member->email );

		return 1;
	}

	/**
	 * Delete multiple members.
	 *
	 * @param array $ids Member IDs.
	 * @return int
	 */
	public function delete_members( $ids ) {
		$deleted = 0;
		foreach ( (array) $ids as $id ) {
			$deleted += (int) $this->delete_member( $id );
		}
		return $deleted;
	}

	/**
	 * Retrieve members with optional filters.
	 *
	 * @param array $args Query arguments.
	 * @return array
	 */
	public function get_members( $args = array() ) {
		$query_args = $this->build_query_args( $args );
		$query      = new WP_Query( $query_args );
		$members    = array();

		// A paged list caches each contact for the screens that open it next.
		// An unbounded read (every subscriber for a send) skips that: two
		// object-cache writes per contact bought nothing and, on a persistent
		// cache, cost thousands of round trips per newsletter.
		$cache = -1 !== (int) $query_args['posts_per_page'];

		foreach ( $query->posts as $post ) {
			$member = $this->hydrate_member_from_post( $post );
			if ( $cache ) {
				$this->cache_member( $member );
			}
			$members[] = $member;
		}

		return $members;
	}

	/**
	 * Count members matching the specified filters.
	 *
	 * @param array $args Filters.
	 * @return int
	 */
	public function count_members( $args = array() ) {
		$query_args = $this->build_query_args( $args );
		$query_args['posts_per_page'] = 1;
		$query_args['no_found_rows']  = false;
		$query_args['fields']         = 'ids';

		$query = new WP_Query( $query_args );

		return (int) $query->found_posts;
	}

	/**
	 * Count contacts per membership level, '' for contacts with none.
	 *
	 * One grouped query. It used to load and hydrate every contact to read one
	 * field, which the newsletter editor did on every load.
	 *
	 * @param string $status Count only contacts with this status (for example
	 *                       'subscribed', which is who a newsletter reaches).
	 *                       '' counts everyone, as before.
	 * @return array Level => count.
	 */
	public function count_by_level( $status = '' ) {
		global $wpdb;

		$status_join  = '';
		$status_where = '';
		$params       = array( 'npmp_membership_level' );
		if ( '' !== (string) $status ) {
			// Same exact match get_members( array( 'status' => ... ) ) uses.
			$status_join  = "INNER JOIN {$wpdb->postmeta} s ON s.post_id = p.ID AND s.meta_key = %s AND s.meta_value = %s";
			$params[]     = 'npmp_status';
			$params[]     = $this->normalize_status( $status );
		}
		$params[] = 'npmp_contact';

		// GROUP BY the raw bytes so "Gold" and "gold" stay two levels, the way
		// the PHP tally kept them.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Grouped aggregate over a joined meta table. $status_join is a fixed string with placeholders.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT MIN( COALESCE( l.meta_value, '' ) ) AS level, COUNT( DISTINCT p.ID ) AS total
				 FROM {$wpdb->posts} p
				 LEFT JOIN {$wpdb->postmeta} l ON l.post_id = p.ID AND l.meta_key = %s
				 {$status_join}
				 WHERE p.post_type = %s AND p.post_status = 'publish'
				 GROUP BY CAST( COALESCE( l.meta_value, '' ) AS BINARY )",
				$params
			),
			ARRAY_A
		);
		// phpcs:enable

		$count = array();
		foreach ( (array) $rows as $row ) {
			$key           = sanitize_text_field( (string) $row['level'] );
			$count[ $key ] = ( $count[ $key ] ?? 0 ) + (int) $row['total'];
		}

		return $count;
	}

	/**
	 * Status summary used on the dashboard.
	 *
	 * @return array
	 */
	public function get_status_counts() {
		global $wpdb;

		// Count in the database instead of loading every contact ID and its
		// status meta to tally them in PHP. The LEFT JOIN matters: a contact
		// with no npmp_status row, or an empty one, counted as 'subscribed'
		// before and an INNER JOIN would quietly drop them from the totals.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Grouped aggregate over a joined meta table.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT COALESCE(NULLIF(m.meta_value, ''), 'subscribed') AS status, COUNT(*) AS total
				 FROM {$wpdb->posts} p
				 LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s
				 WHERE p.post_type = %s AND p.post_status = 'publish'
				 GROUP BY status",
				'npmp_status',
				'npmp_contact'
			),
			ARRAY_A
		);

		$stats = array();

		foreach ( (array) $rows as $row ) {
			$status = (string) $row['status'];
			// Collation may or may not fold case in the GROUP BY, so add
			// rather than assign.
			$stats[ $status ] = ( isset( $stats[ $status ] ) ? $stats[ $status ] : 0 ) + (int) $row['total'];
		}

		foreach ( $this->get_statuses() as $key => $label ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
			if ( ! isset( $stats[ $key ] ) ) {
				$stats[ $key ] = 0;
			}
		}

		return $stats;
	}

	/**
	 * Count members by tier/level.
	 *
	 * @param string $tier Tier name.
	 * @return int
	 */
	public function count_members_by_tier( $tier ) {
		$args = array(
			'post_type'      => 'npmp_contact',
			'post_status'    => 'publish',
			// Only found_posts is used below, so fetch a single row instead of
			// materializing every matching post ID (found_posts reflects the
			// full match count regardless of posts_per_page, same pattern as
			// count_members() above).
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'no_found_rows'  => false,
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Required for filtering by membership level.
			'meta_query'     => array(
				array(
					'key'   => 'npmp_membership_level',
					'value' => $tier,
				),
			),
		);

		$query = new WP_Query( $args );
		return (int) $query->found_posts;
	}

	/**
	 * Retrieve a list of tags.
	 *
	 * @return array
	 */
	public function get_tags_list() {
		global $wpdb;

		/*
		 * Read the distinct tag strings straight from the meta table instead of
		 * loading and hydrating every contact. The old version pulled all published
		 * contacts through get_members(), which builds a full member object per row
		 * with 19 meta lookups each, only to read one field off it.
		 *
		 * GROUP BY on the binary value, not SELECT DISTINCT: meta_value collates
		 * case- and accent-insensitively, so DISTINCT would fold "Donor" into
		 * "donor" and "Café" into "Cafe" and quietly drop tags the old code kept.
		 * Grouping on the raw bytes makes every row in a group byte-identical, so
		 * MIN() returns that exact value.
		 */
		$rows = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				"SELECT MIN( pm.meta_value )
				 FROM {$wpdb->postmeta} pm
				 INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
				 WHERE pm.meta_key = %s
				   AND p.post_type = %s
				   AND p.post_status = %s
				   AND pm.meta_value <> ''
				 GROUP BY CAST( pm.meta_value AS BINARY )",
				'npmp_tags',
				'npmp_contact',
				'publish'
			)
		);

		$tags = array();

		foreach ( (array) $rows as $tag_list ) {
			// empty(), not just a blank check, so the literal tag string "0" keeps
			// being skipped the way it always was.
			if ( empty( $tag_list ) ) {
				continue;
			}

			foreach ( explode( ',', (string) $tag_list ) as $tag ) {
				$tag = trim( $tag );
				if ( '' !== $tag ) {
					$tags[ $tag ] = $tag;
				}
			}
		}

		ksort( $tags );

		return array_values( $tags );
	}

	/**
	 * Retrieve high-level financial metrics from the donations table.
	 *
	 * Amounts are summed per currency. total_amount and thirty_day_amount are
	 * the site currency's figures (on a site that only ever took one currency,
	 * that is everything), and total_by_currency and thirty_day_by_currency carry
	 * each currency on its own.
	 *
	 * @return array
	 */
	public function get_financial_overview() {
		$empty = array(
			'total_amount'           => 0.0,
			'total_transactions'     => 0,
			'thirty_day_amount'      => 0.0,
			'total_by_currency'      => array(),
			'thirty_day_by_currency' => array(),
		);

		if ( ! class_exists( 'NPMP_Donation_Manager' ) ) {
			return $empty;
		}

		global $wpdb;

		/*
		 * Totals in one aggregate query, a row per currency. The old version pulled
		 * every published donation post into memory and summed the amounts in PHP,
		 * which grows with the whole donation history every time the members screen
		 * loads.
		 *
		 * post_date_gmt is compared against a GMT string built here rather than with
		 * MySQL's FROM_UNIXTIME(), which would read the database session timezone.
		 */
		$cutoff = gmdate( 'Y-m-d H:i:s', strtotime( '-30 days' ) );

		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				"SELECT COALESCE( c.meta_value, '' ) AS currency,
				        COUNT(*) AS total_transactions,
				        COALESCE( SUM( CAST( pm.meta_value AS DECIMAL(20,4) ) ), 0 ) AS total_amount,
				        COALESCE( SUM( CASE WHEN p.post_date_gmt >= %s
				                            THEN CAST( pm.meta_value AS DECIMAL(20,4) )
				                            ELSE 0 END ), 0 ) AS thirty_day_amount
				 FROM {$wpdb->postmeta} pm
				 INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
				 LEFT JOIN {$wpdb->postmeta} c ON c.post_id = p.ID AND c.meta_key = %s
				 WHERE pm.meta_key = %s
				   AND p.post_type = %s
				   AND p.post_status = %s
				   AND CAST( pm.meta_value AS DECIMAL(20,4) ) > 0
				 GROUP BY COALESCE( c.meta_value, '' )",
				$cutoff,
				NPMP_Donation_Manager::META_CURRENCY,
				NPMP_Donation_Manager::META_AMOUNT,
				NPMP_Donation_Manager::POST_TYPE,
				'publish'
			),
			ARRAY_A
		);

		if ( ! $rows ) {
			return $empty;
		}

		$transactions = 0;
		foreach ( $rows as $row ) {
			$transactions += (int) $row['total_transactions'];
		}

		$totals = npmp_group_totals_by_currency( $rows, 'total_amount' );
		$recent = npmp_group_totals_by_currency( $rows, 'thirty_day_amount' );
		$site   = npmp_currency();

		return array(
			'total_amount'           => (float) ( $totals[ $site ] ?? ( 1 === count( $totals ) ? reset( $totals ) : 0.0 ) ),
			'total_transactions'     => $transactions,
			'thirty_day_amount'      => (float) ( $recent[ $site ] ?? ( 1 === count( $recent ) ? reset( $recent ) : 0.0 ) ),
			'total_by_currency'      => $totals,
			'thirty_day_by_currency' => $recent,
		);
	}

	/**
	 * Count members who have recorded donations.
	 *
	 * @return int
	 */
	public function count_donors() {
		global $wpdb;

		$sql = $wpdb->prepare(
			"SELECT COUNT(*)
			 FROM {$wpdb->postmeta} pm
			 INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
			 WHERE pm.meta_key = %s
			   AND CAST(pm.meta_value AS UNSIGNED) > 0
			   AND p.post_type = %s
			   AND p.post_status = %s",
			'npmp_donation_count',
			'npmp_contact',
			'publish'
		 );

		return (int) $wpdb->get_var( $sql ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * Retrieve recently active donors.
	 *
	 * @param int $limit Number of donors.
	 * @return array
	 */
	public function get_recent_donors( $limit = 5 ) {
		$limit = absint( $limit );
		if ( ! $limit ) {
			$limit = 5;
		}

		$query = new WP_Query(
			array(
				'post_type'      => 'npmp_contact',
				'post_status'    => 'publish',
				'posts_per_page' => $limit,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Recent donors list is ordered by donation timestamp meta.
				'meta_key'       => 'npmp_last_donation_at',
				'orderby'        => 'meta_value',
				'order'          => 'DESC',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Filtering donors by donation count relies on meta data.
				'meta_query'     => array(
					array(
						'key'     => 'npmp_donation_count',
						'value'   => 0,
						'compare' => '>',
						'type'    => 'NUMERIC',
					),
				),
			)
		);

		$donors = array();

		foreach ( $query->posts as $post ) {
			$member = $this->hydrate_member_from_post( $post );
			$this->cache_member( $member );
			$donors[] = $member;
		}

		return $donors;
	}

	/**
	 * A contact's status after they give.
	 *
	 * Newsletters go to Active (subscribed) contacts only, and Active is also
	 * what a current member is, so a gift keeps whatever status a contact
	 * already has and only fills in Donor when there is none. Until this
	 * change a gift turned an Active, Pending, Volunteer, or Partner contact
	 * into a Donor, and a past-gift import took every giving subscriber off
	 * the newsletter without a word.
	 *
	 * @param string $current Status now.
	 * @return string
	 */
	public static function status_after_gift( $current ) {
		$current = (string) $current;
		return '' === $current ? 'donor' : $current;
	}

	/**
	 * Record a donation against the CRM.
	 *
	 * @param array $donation Donation data.
	 * @return void
	 */
	public function record_donation( $donation ) {
		$email = sanitize_email( $donation['email'] ?? '' );
		if ( ! $email ) {
			return;
		}

		$member      = $this->get_member_by_email( $email );
		$member_id   = $member ? $member->id : 0;
		$donor_name  = sanitize_text_field( $donation['name'] ?? '' );
		$created_at  = ! empty( $donation['created_at'] ) ? gmdate( 'Y-m-d H:i:s', strtotime( $donation['created_at'] ) ) : current_time( 'mysql' );
		$gateway     = sanitize_text_field( $donation['gateway'] ?? 'donation' );

		if ( ! $member ) {
			$result = $this->add_member(
				array(
					'email'            => $email,
					'name'             => $donor_name,
					'status'           => 'donor',
					'source'           => $gateway,
					'membership_level' => '',
				)
			);

			if ( is_wp_error( $result ) ) {
				return;
			}

			$member_id = $result;
		} else {
			$update = array();

			if ( $donor_name && empty( $member->name ) ) {
				$update['name'] = $donor_name;
			}

			$after = self::status_after_gift( $member->status );
			if ( $after !== $member->status ) {
				$update['status'] = $after;
			}

			if ( $gateway && empty( $member->source ) ) {
				$update['source'] = $gateway;
			}

			if ( $update ) {
				$this->update_member( $member_id, $update );
			}
		}

		$this->update_donation_totals( $member_id, $email, $created_at );
	}

	/**
	 * Update donation statistics for a member.
	 *
	 * @param int    $member_id Member ID.
	 * @param string $email     Email.
	 * @param string $latest    Timestamp of most recent donation.
	 * @return void
	 */
	private function update_donation_totals( $member_id, $email, $latest ) {
		if ( ! class_exists( 'NPMP_Donation_Manager' ) ) {
			return;
		}

		$totals = NPMP_Donation_Manager::get_instance()->get_totals_for_email( $email );

		$this->update_member(
			$member_id,
			array(
				'donation_count'    => (int) $totals['count'],
				'donation_total'    => (float) $totals['total'],
				'donation_currency' => (string) $totals['currency'],
				'donation_totals'   => (array) $totals['totals'],
				'last_donation_at'  => $totals['last'] ? gmdate( 'Y-m-d H:i:s', strtotime( $totals['last'] ) ) : $latest,
			)
		);
	}

	/**
	 * Retrieve donation records for a member.
	 *
	 * @param object $member Member object.
	 * @param int    $limit  Number of donations to fetch.
	 * @return array
	 */
	public function get_member_donations( $member, $limit = 20 ) {
		if ( ! $member || empty( $member->email ) ) {
			return array();
		}

		$query = new WP_Query(
			array(
				'post_type'      => NPMP_Donation_Manager::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => absint( $limit ),
				'orderby'        => 'date',
				'order'          => 'DESC',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Donation records are keyed by donor email in post meta.
				'meta_query'     => array(
					array(
						'key'   => NPMP_Donation_Manager::META_EMAIL,
						'value' => sanitize_email( $member->email ),
					),
				),
			)
		);

		$donations = array();

		foreach ( $query->posts as $post ) {
			$donations[] = (object) array(
				'id'        => $post->ID,
				'amount'    => (float) get_post_meta( $post->ID, NPMP_Donation_Manager::META_AMOUNT, true ),
				'frequency' => get_post_meta( $post->ID, NPMP_Donation_Manager::META_FREQUENCY, true ),
				'gateway'   => get_post_meta( $post->ID, NPMP_Donation_Manager::META_GATEWAY, true ),
				'currency'  => npmp_record_currency( get_post_meta( $post->ID, NPMP_Donation_Manager::META_CURRENCY, true ) ),
				'created_at'=> get_post_time( 'Y-m-d H:i:s', true, $post ),
			);
		}

		return $donations;
	}
}

/**
 * Invalidate NPMP_Member_Manager's object cache when a contact changes
 * outside the manager (direct wp_update_post, another plugin's
 * update_post_meta, WP-CLI). The manager clears its own cache on its own
 * writes, but external writes previously served up to five minutes of
 * stale member data.
 *
 * @param int $post_id Contact post ID.
 * @return void
 */
function npmp_member_cache_invalidate( $post_id ) {
	$post_id = absint( $post_id );
	if ( ! $post_id || 'npmp_contact' !== get_post_type( $post_id ) ) {
		return;
	}
	wp_cache_delete( 'npmp_member_' . $post_id, 'npmp_members' );
	$email = get_post_meta( $post_id, 'npmp_email', true );
	if ( $email ) {
		wp_cache_delete( 'npmp_member_email_' . strtolower( $email ), 'npmp_members' );
		NPMP_Member_Manager::get_instance()->forget_email( $email );
	}
}
add_action( 'save_post_npmp_contact', 'npmp_member_cache_invalidate' );

/**
 * Forget a looked-up address when anything writes a contact's npmp_email
 * meta, so NPMP_Member_Manager::lookup_emails() never answers from a stale
 * batch.
 *
 * @param mixed  $meta_ids   Meta ID or IDs (unused).
 * @param int    $object_id  Post ID (unused).
 * @param string $meta_key   Meta key.
 * @param mixed  $meta_value Meta value.
 * @return void
 */
function npmp_member_forget_email_meta( $meta_ids, $object_id, $meta_key, $meta_value = '' ) {
	if ( 'npmp_email' !== $meta_key ) {
		return;
	}
	NPMP_Member_Manager::get_instance()->forget_email( is_string( $meta_value ) ? $meta_value : '' );
}
add_action( 'added_post_meta', 'npmp_member_forget_email_meta', 10, 4 );
add_action( 'updated_post_meta', 'npmp_member_forget_email_meta', 10, 4 );
add_action( 'deleted_post_meta', 'npmp_member_forget_email_meta', 10, 4 );
add_action( 'deleted_post', 'npmp_member_cache_invalidate' );
add_action( 'trashed_post', 'npmp_member_cache_invalidate' );

/*
 * Sites that chose SparkPost before it was removed (2026.09.20) get their
 * email sent through WordPress's default mail. Say so on our screens until an
 * admin picks another service, instead of switching them silently.
 */
add_action(
	'admin_notices',
	static function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$raw = get_option( 'npmp_email_settings' );
		if ( ! is_array( $raw ) || 'sparkpost' !== ( $raw['provider'] ?? '' ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || false === strpos( (string) $screen->id, 'npmp' ) ) {
			return;
		}
		$message = sprintf(
			/* translators: %s: URL of the Email Settings screen. */
			__( 'SparkPost is no longer offered, so Nonprofit Manager is sending your email through WordPress\'s default mail. Choose another sending service in <a href="%s">Email Settings</a>.', 'nonprofit-manager' ),
			esc_url( admin_url( 'admin.php?page=npmp_email_settings' ) )
		);
		echo '<div class="notice notice-warning"><p>' . wp_kses_post( $message ) . '</p></div>';
	}
);

/**
 * Provider credential tests (Pro). They redirect back with the result, so they
 * run on admin_init, before any admin markup is sent. Inside the page render
 * the redirect came after the header and the screen half-drew.
 *
 * @return void
 */
function npmp_handle_email_provider_tests() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Routing only. Each test verifies its own nonce.
	if ( ! isset( $_GET['page'] ) || 'npmp_email_settings' !== sanitize_key( wp_unslash( $_GET['page'] ) ) ) {
		return;
	}
	if ( empty( $_POST ) || ! current_user_can( 'manage_options' ) || ! npmp_is_pro() ) {
		return;
	}

	// AWS SES test
	if (
		isset( $_POST['npmp_test_aws_ses_nonce'] ) &&
		wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['npmp_test_aws_ses_nonce'] ) ), 'npmp_test_aws_ses' )
	) {
		$result = function_exists( 'npmp_pro_test_aws_ses' ) ? npmp_pro_test_aws_ses() : false;
		if ( is_wp_error( $result ) ) {
			wp_safe_redirect( admin_url( 'admin.php?page=npmp_email_settings&provider_test=error&provider_message=' . urlencode( $result->get_error_message() ) ) );
		} else {
			wp_safe_redirect( admin_url( 'admin.php?page=npmp_email_settings&provider_test=success&provider_name=Amazon SES' ) );
		}
		exit;
	}

	// Brevo test
	if (
		isset( $_POST['npmp_test_brevo_nonce'] ) &&
		wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['npmp_test_brevo_nonce'] ) ), 'npmp_test_brevo' )
	) {
		$result = function_exists( 'npmp_pro_test_brevo' ) ? npmp_pro_test_brevo() : false;
		if ( is_wp_error( $result ) ) {
			wp_safe_redirect( admin_url( 'admin.php?page=npmp_email_settings&provider_test=error&provider_message=' . urlencode( $result->get_error_message() ) ) );
		} else {
			wp_safe_redirect( admin_url( 'admin.php?page=npmp_email_settings&provider_test=success&provider_name=Brevo' ) );
		}
		exit;
	}

	// SendGrid test
	if (
		isset( $_POST['npmp_test_sendgrid_nonce'] ) &&
		wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['npmp_test_sendgrid_nonce'] ) ), 'npmp_test_sendgrid' )
	) {
		$result = function_exists( 'npmp_pro_test_sendgrid' ) ? npmp_pro_test_sendgrid() : false;
		if ( is_wp_error( $result ) ) {
			wp_safe_redirect( admin_url( 'admin.php?page=npmp_email_settings&provider_test=error&provider_message=' . urlencode( $result->get_error_message() ) ) );
		} else {
			wp_safe_redirect( admin_url( 'admin.php?page=npmp_email_settings&provider_test=success&provider_name=SendGrid' ) );
		}
		exit;
	}

	// Mailgun test
	if (
		isset( $_POST['npmp_test_mailgun_nonce'] ) &&
		wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['npmp_test_mailgun_nonce'] ) ), 'npmp_test_mailgun' )
	) {
		$result = function_exists( 'npmp_pro_test_mailgun' ) ? npmp_pro_test_mailgun() : false;
		if ( is_wp_error( $result ) ) {
			wp_safe_redirect( admin_url( 'admin.php?page=npmp_email_settings&provider_test=error&provider_message=' . urlencode( $result->get_error_message() ) ) );
		} else {
			wp_safe_redirect( admin_url( 'admin.php?page=npmp_email_settings&provider_test=success&provider_name=Mailgun' ) );
		}
		exit;
	}

	// Postmark test
	if (
		isset( $_POST['npmp_test_postmark_nonce'] ) &&
		wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['npmp_test_postmark_nonce'] ) ), 'npmp_test_postmark' )
	) {
		$result = function_exists( 'npmp_pro_test_postmark' ) ? npmp_pro_test_postmark() : false;
		if ( is_wp_error( $result ) ) {
			wp_safe_redirect( admin_url( 'admin.php?page=npmp_email_settings&provider_test=error&provider_message=' . urlencode( $result->get_error_message() ) ) );
		} else {
			wp_safe_redirect( admin_url( 'admin.php?page=npmp_email_settings&provider_test=success&provider_name=Postmark' ) );
		}
		exit;
	}
}
add_action( 'admin_init', 'npmp_handle_email_provider_tests' );
