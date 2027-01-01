<?php
/**
 * Payment Gateway Integrations
 *
 * @package NonprofitManager
 */

defined( 'ABSPATH' ) || exit;

/**
 * Render donation form based on selected gateway
 *
 * @param string $gateway Gateway type.
 * @return string HTML form output.
 */
function npmp_render_gateway_donation_form( $gateway ) {
	switch ( $gateway ) {
		case 'paypal_link':
			return npmp_render_paypal_link_form();
		case 'venmo_link':
			if ( ! npmp_venmo_available() ) {
				return '<div class="npmp-donation-form npmp-donation-form--inactive"><p>' . esc_html__( 'Venmo only accepts US dollars, so it is not offered for this currency.', 'nonprofit-manager' ) . '</p></div>';
			}
			return npmp_render_venmo_link_form();
		case 'payment_link':
			// One button per saved link, on the same form as the rest.
			return npmp_render_multi_gateway_donation_form( array( 'payment_link' ) );
		case 'paypal_api':
			if ( npmp_is_pro() ) {
				return npmp_render_paypal_api_form();
			}
			break;
		case 'stripe':
			// One-time Stripe gifts are free. Recurring ones stay Pro-only:
			// npmp_get_enabled_frequencies() offers only one-time without Pro,
			// and the session handler refuses anything else.
			return npmp_render_stripe_form();
	}

	return '<div class="npmp-donation-form npmp-donation-form--inactive"><p>' . esc_html__( 'Payment gateway not configured correctly.', 'nonprofit-manager' ) . '</p></div>';
}

/**
 * Render donation form with multiple payment gateways as buttons
 *
 * @param array $gateways Array of enabled gateway types.
 * @return string HTML form output.
 */
function npmp_render_multi_gateway_donation_form( $gateways ) {
	// Venmo only moves US dollars, and the PayPal API needs its secret.
	$gateways = npmp_drop_unverifiable_gateways( npmp_filter_gateways_for_currency( $gateways ) );

	if ( empty( $gateways ) ) {
		return '<div class="npmp-donation-form npmp-donation-form--inactive"><p>' . esc_html__( 'No payment gateways configured.', 'nonprofit-manager' ) . '</p></div>';
	}

	$opts     = npmp_get_donation_form_options();
	$currency = npmp_currency();
	$decimals = npmp_currency_decimals( $currency );
	$input    = npmp_currency_input_attrs( $currency );
	$min_msg  = npmp_currency_min_amount_message( 'enter', $currency );
	$prefill  = npmp_donation_prefill();
	$links    = in_array( 'payment_link', $gateways, true ) ? npmp_get_payment_links() : array();
	// PayPal and payment links can carry the donor's name, so ask for it.
	$ask_name = in_array( 'paypal_link', $gateways, true ) || ! empty( $links );

	if ( array( 'payment_link' ) === array_values( $gateways ) && empty( $links ) ) {
		return '<div class="npmp-donation-form npmp-donation-form--inactive"><p>' . esc_html__( 'Payment links are not configured. Please contact the administrator.', 'nonprofit-manager' ) . '</p></div>';
	}

	// Every comparison in the inline scripts below is written "min > amount",
	// never with a less-than sign. A block theme runs the whole page through
	// wptexturize(), which reads a less-than sign as the start of an HTML tag,
	// loses track of the script it is in, and turns each double ampersand after
	// it into an entity: a syntax error that left the donate buttons dead.
	// tests/test-inline-scripts.php holds the line.

	ob_start();
	?>
	<div class="npmp-donation-form npmp-multi-gateway" style="max-width:600px;">
		<h3><?php echo esc_html( $opts['title'] ); ?></h3>
		<p><?php echo wp_kses_post( $opts['intro'] ); ?></p>

		<form id="npmp-multi-gateway-form">
			<p><label><?php echo esc_html( $opts['amount_lbl'] ); ?><br>
			<input type="number" step="<?php echo esc_attr( $input['step'] ); ?>" min="<?php echo esc_attr( $input['min'] ); ?>" name="amount" id="npmp-donation-amount" required class="npmp-form-input" style="width:100%;"></label></p>

			<?php if ( $ask_name ) : ?>
				<p><label><?php esc_html_e( 'Your Name', 'nonprofit-manager' ); ?><br>
				<input type="text" name="name" id="npmp-donation-name" autocomplete="name" value="<?php echo esc_attr( $prefill['name'] ); ?>" class="npmp-form-input" style="width:100%;"></label></p>
			<?php endif; ?>

			<p><label><?php echo esc_html( $opts['email_lbl'] ); ?><br>
			<input type="email" name="email" id="npmp-donation-email" autocomplete="email" value="<?php echo esc_attr( $prefill['email'] ); ?>" required class="npmp-form-input" style="width:100%;"></label></p>

			<p><strong><?php esc_html_e( 'Choose a payment method', 'nonprofit-manager' ); ?></strong></p>

			<div class="npmp-payment-buttons" style="margin-top:20px;">
				<?php foreach ( $gateways as $gateway ) : ?>
					<?php
					switch ( $gateway ) {
						case 'paypal_link':
							$paypal_email = get_option( 'npmp_paypal_email', '' );
							if ( $paypal_email ) :
								?>
								<div style="margin-bottom: 10px;">
									<button type="button" class="npmp-paypal-button" data-gateway="paypal_link" style="background-color: #0070BA; color: white; border: none; padding: 12px 24px; font-size: 16px; border-radius: 8px; cursor: pointer; width: 100%; font-weight: bold;"><svg style="height: 20px; vertical-align: middle; margin-right: 8px; fill: white;" viewBox="0 0 24 24"><path d="M20.905 9.5c.21-1.342.09-2.252-.431-3.216C19.657 5.132 18.278 4.5 16.297 4.5H9.5c-.508 0-.944.368-1.025.866l-3.02 19.14c-.06.378.222.72.606.72h4.42l1.11-7.033-.035.222c.081-.498.515-.866 1.022-.866h2.128c4.182 0 7.456-1.699 8.412-6.614.028-.147.052-.29.073-.43.276-1.765.004-2.963-.812-4.005h-.474z"/></svg><?php esc_html_e( 'Pay with PayPal', 'nonprofit-manager' ); ?></button>
								</div>
							<?php endif; ?>
							<?php break; ?>

						<?php case 'venmo_link': ?>
							<?php
							$venmo_handle = get_option( 'npmp_venmo_handle', '' );
							if ( $venmo_handle ) :
								?>
								<div style="margin-bottom: 10px;">
									<button type="button" class="npmp-venmo-button" data-gateway="venmo_link" style="background-color: #008CFF; color: #111827; border: none; padding: 12px 24px; font-size: 16px; border-radius: 8px; cursor: pointer; width: 100%; font-weight: bold;">
										<svg style="height: 20px; vertical-align: middle; margin-right: 8px; fill: #111827;" viewBox="0 0 24 24">
											<path d="M19.83 4.18c1.26 2.01 1.84 4.23 1.84 7.07 0 6.74-5.74 14.6-10.38 14.6H0L3.14.55h6.88l-1.95 15.56c1.51-2.5 4.25-7.23 4.25-10.61 0-1.66-.35-2.87-.92-3.83l7.43-1.49z"/>
										</svg>
										<?php esc_html_e( 'Pay with Venmo', 'nonprofit-manager' ); ?>
									</button>
								</div>
							<?php endif; ?>
							<?php break; ?>

						<?php case 'payment_link': ?>
							<?php foreach ( $links as $link ) : ?>
								<div style="margin-bottom: 10px;">
									<button type="button" class="npmp-paylink-button" data-gateway="payment_link" data-template="<?php echo esc_attr( $link['url'] ); ?>" data-note="<?php echo esc_attr( '' !== $link['note'] ? $link['note'] : npmp_label( 'donation' ) ); ?>" style="background-color: var(--npmp-accent, #0f766e); color: var(--npmp-accent-text, #fff); border: none; padding: 12px 24px; font-size: 16px; border-radius: 8px; cursor: pointer; width: 100%; font-weight: bold;"><?php echo esc_html( $link['label'] ); ?></button>
								</div>
							<?php endforeach; ?>
							<?php break; ?>

						<?php case 'paypal_api': ?>
							<?php if ( npmp_is_pro() ) : ?>
								<div id="paypal-button-container-multi" style="margin-bottom: 10px;"></div>
							<?php endif; ?>
							<?php break; ?>

						<?php case 'stripe': ?>
							<div style="margin-bottom: 10px;">
								<button type="button" id="npmp-stripe-checkout-button" class="npmp-stripe-button" data-gateway="stripe" style="width:100%; padding: 12px; font-size: 16px; background-color: #635BFF; color: white; border: none; border-radius: 8px; cursor: pointer; font-weight: bold;">
									<svg style="height: 20px; vertical-align: middle; margin-right: 8px; fill: white;" viewBox="0 0 60 25">
										<path d="M59.64 14.28h-8.06c.19 1.93 1.6 2.55 3.2 2.55 1.64 0 2.96-.37 4.05-.95v3.32a8.33 8.33 0 0 1-4.56 1.1c-4.01 0-6.83-2.5-6.83-7.48 0-4.19 2.39-7.52 6.3-7.52 3.92 0 5.96 3.28 5.96 7.5 0 .4-.04 1.26-.06 1.48zm-5.92-5.62c-1.03 0-2.17.73-2.17 2.58h4.25c0-1.85-1.07-2.58-2.08-2.58zM40.95 20.3c-1.44 0-2.32-.6-2.9-1.04l-.02 4.63-4.12.87V5.57h3.76l.08 1.02a4.7 4.7 0 0 1 3.23-1.29c2.9 0 5.62 2.6 5.62 7.4 0 5.23-2.7 7.6-5.65 7.6zM40 8.95c-.95 0-1.54.34-1.97.81l.02 6.12c.4.44.98.78 1.95.78 1.52 0 2.54-1.65 2.54-3.87 0-2.15-1.04-3.84-2.54-3.84zM28.24 5.57h4.13v14.44h-4.13V5.57zm0-4.7L32.37 0v3.36l-4.13.88V.88zm-4.32 9.35v9.79H19.8V5.57h3.7l.12 1.22c1-1.77 3.07-1.41 3.62-1.22v3.79c-.52-.17-2.29-.43-3.32.86zm-8.55 4.72c0 2.43 2.6 1.68 3.12 1.46v3.36c-.55.3-1.54.54-2.89.54a4.15 4.15 0 0 1-4.27-4.24l.01-13.17 4.02-.86v3.54h3.14V9.1h-3.13v5.85zm-4.91.7c0 2.97-2.31 4.66-5.73 4.66a11.2 11.2 0 0 1-4.46-.93v-3.93c1.38.75 3.1 1.31 4.46 1.31.92 0 1.53-.24 1.53-1C6.26 13.77 0 14.51 0 9.95 0 7.04 2.28 5.3 5.62 5.3c1.36 0 2.72.2 4.09.75v3.88a9.23 9.23 0 0 0-4.1-1.06c-.86 0-1.44.25-1.44.9 0 1.85 6.29.97 6.29 5.88z"/>
									</svg>
									<?php esc_html_e( 'Pay with Stripe', 'nonprofit-manager' ); ?>
								</button>
							</div>
							<?php break; ?>
					<?php } ?>
				<?php endforeach; ?>
			</div>
			<div id="npmp-multi-error" role="alert" style="color: #d63638; margin-top: 10px; display: none;"></div>
		</form>

		<script>
		(function() {
			var amountInput = document.getElementById('npmp-donation-amount');
			var emailInput = document.getElementById('npmp-donation-email');
			var multiError = document.getElementById('npmp-multi-error');
			var nameInput = document.getElementById('npmp-donation-name');
			var npmpMinAmount = <?php echo (float) npmp_currency_min_donation( $currency ); ?>;

			if (!amountInput || !emailInput) {
				console.error('NPMP: Donation form inputs not found');
				return;
			}

			function npmpShowMultiError(message) {
				if (!multiError) {
					return;
				}
				multiError.textContent = '<?php echo esc_js( __( 'Error:', 'nonprofit-manager' ) ); ?> ' + message;
				multiError.style.display = 'block';
			}

			function npmpClearMultiError() {
				if (multiError) {
					multiError.style.display = 'none';
				}
			}

			// First word and the rest, for PayPal's first_name and last_name.
			function npmpNameParts() {
				var full = nameInput ? nameInput.value.trim() : '';
				var at = full.indexOf(' ');
				if (-1 === at) {
					return [full, ''];
				}
				return [full.slice(0, at), full.slice(at + 1).trim()];
			}

			// PayPal Link handler
			var paypalButtons = document.querySelectorAll('.npmp-paypal-button[data-gateway="paypal_link"]');
			paypalButtons.forEach(function(button) {
				button.addEventListener('click', function(e) {
					e.preventDefault();
					npmpClearMultiError();
					var amount = parseFloat(amountInput.value);
					var email = emailInput.value;

					if (!amount || npmpMinAmount > amount) {
						npmpShowMultiError('<?php echo esc_js( $min_msg ); ?>');
						return;
					}

					if (!email) {
						npmpShowMultiError('<?php echo esc_js( __( 'Please enter your email address.', 'nonprofit-manager' ) ); ?>');
						return;
					}

					// Open PayPal with donation amount
					var paypalEmail = '<?php echo esc_js( get_option( 'npmp_paypal_email', '' ) ); ?>';
					if (!paypalEmail) {
						npmpShowMultiError('<?php echo esc_js( __( 'PayPal email is not configured. Please contact the site administrator.', 'nonprofit-manager' ) ); ?>');
						return;
					}
					var paypalUrl = 'https://www.paypal.com/donate/?business=' + encodeURIComponent(paypalEmail) + '&amount=' + amount + '&currency_code=<?php echo esc_js( $currency ); ?>&item_name=' + encodeURIComponent('Donation');
					// PayPal's auto-fill variables for its payment buttons (email,
					// first_name, last_name), cut to the lengths PayPal lists.
					var nameParts = npmpNameParts();
					paypalUrl += '&email=' + encodeURIComponent(email.slice(0, 127));
					if (nameParts[0]) {
						paypalUrl += '&first_name=' + encodeURIComponent(nameParts[0].slice(0, 32));
					}
					if (nameParts[1]) {
						paypalUrl += '&last_name=' + encodeURIComponent(nameParts[1].slice(0, 32));
					}
					window.open(paypalUrl, '_blank');
				});
			});

			// Payment link handler: fill the site owner's template and go.
			var payLinkButtons = document.querySelectorAll('.npmp-paylink-button');
			payLinkButtons.forEach(function(button) {
				button.addEventListener('click', function(e) {
					e.preventDefault();
					npmpClearMultiError();
					var amount = parseFloat(amountInput.value);
					var email = emailInput.value;

					if (!amount || npmpMinAmount > amount) {
						npmpShowMultiError('<?php echo esc_js( $min_msg ); ?>');
						return;
					}

					if (!email) {
						npmpShowMultiError('<?php echo esc_js( __( 'Please enter your email address.', 'nonprofit-manager' ) ); ?>');
						return;
					}

					var values = {
						amount: amount.toFixed(<?php echo (int) $decimals; ?>),
						name: nameInput ? nameInput.value.trim() : '',
						email: email,
						currency: '<?php echo esc_js( $currency ); ?>',
						note: button.getAttribute('data-note') || ''
					};
					var url = (button.getAttribute('data-template') || '').replace(/\{(amount|name|email|currency|note)\}/g, function(match, key) {
						return encodeURIComponent(values[key]);
					});
					if (0 !== url.indexOf('https://')) {
						npmpShowMultiError('<?php echo esc_js( __( 'This payment link is not set up correctly. Please contact the site administrator.', 'nonprofit-manager' ) ); ?>');
						return;
					}
					window.open(url, '_blank', 'noopener');
				});
			});

			// Venmo handler
			var venmoButtons = document.querySelectorAll('.npmp-venmo-button');
			venmoButtons.forEach(function(button) {
				button.addEventListener('click', function(e) {
					e.preventDefault();
					npmpClearMultiError();
					var amount = parseFloat(amountInput.value);
					var email = emailInput.value;

					if (!amount || npmpMinAmount > amount) {
						npmpShowMultiError('<?php echo esc_js( $min_msg ); ?>');
						return;
					}

					if (!email) {
						npmpShowMultiError('<?php echo esc_js( __( 'Please enter your email address.', 'nonprofit-manager' ) ); ?>');
						return;
					}

					var venmoHandle = '<?php echo esc_js( get_option( 'npmp_venmo_handle', '' ) ); ?>';
					if (!venmoHandle) {
						npmpShowMultiError('<?php echo esc_js( __( 'Venmo handle is not configured. Please contact the site administrator.', 'nonprofit-manager' ) ); ?>');
						return;
					}
					var note = 'Donation';
					// Clean up handle - remove @ symbol if present
					var cleanHandle = venmoHandle.replace('@', '');
					// Use venmo:// deep link for mobile, fallback to web for desktop
					var venmoUrl = 'venmo://paycharge?txn=pay&recipients=' + encodeURIComponent(cleanHandle) + '&amount=' + amount + '&note=' + encodeURIComponent(note);

					// Try to open Venmo app, fallback to profile page
					var venmoWindow = window.open(venmoUrl, '_blank');

					// After a short delay, if still here, redirect to Venmo profile page
					setTimeout(function() {
						if (!venmoWindow || venmoWindow.closed || typeof venmoWindow.closed === 'undefined') {
							window.open('https://venmo.com/' + encodeURIComponent(cleanHandle), '_blank');
						}
					}, 1000);
				});
			});

			<?php if ( in_array( 'stripe', $gateways, true ) ) : ?>
				// Stripe handler
				var stripeButton = document.getElementById('npmp-stripe-checkout-button');
				if (stripeButton) {
					stripeButton.addEventListener('click', function() {
						var amount = parseFloat(amountInput.value);
						var email = emailInput.value;

						npmpClearMultiError();

						if (!amount || npmpMinAmount > amount) {
							npmpShowMultiError('<?php echo esc_js( $min_msg ); ?>');
							return;
						}

						if (!email) {
							npmpShowMultiError('<?php echo esc_js( __( 'Please enter your email address.', 'nonprofit-manager' ) ); ?>');
							return;
						}

						// Prevent a double click from creating two checkout sessions.
						stripeButton.disabled = true;

						// Call Stripe checkout
						var formData = new FormData();
						formData.append('action', 'npmp_create_stripe_session');
						formData.append('nonce', '<?php echo esc_js( wp_create_nonce( 'npmp_stripe_checkout' ) ); ?>');
						formData.append('amount', amount);
						formData.append('email', email);
						formData.append('page_url', window.location.href);

						fetch('<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>', {
							method: 'POST',
							body: formData
						})
						.then(function(response) { return response.json(); })
						.then(function(data) {
							if (data.success && data.data.url) {
								window.location.href = data.data.url;
							} else {
								stripeButton.disabled = false;
								npmpShowMultiError(typeof data.data === 'string' ? data.data : '<?php echo esc_js( __( 'An error occurred. Please try again.', 'nonprofit-manager' ) ); ?>');
							}
						})
						.catch(function(error) {
							stripeButton.disabled = false;
							npmpShowMultiError('<?php echo esc_js( __( 'An error occurred. Please try again.', 'nonprofit-manager' ) ); ?>');
						});
					});
				}
			<?php endif; ?>

			<?php if ( in_array( 'paypal_api', $gateways, true ) && npmp_is_pro() ) : ?>
				// PayPal API handler
				<?php
				$mode      = get_option( 'npmp_paypal_mode', 'live' );
				$client_id = 'sandbox' === $mode ? get_option( 'npmp_paypal_sandbox_client_id', '' ) : get_option( 'npmp_paypal_live_client_id', '' );
				if ( $client_id ) :
					$sdk_url = 'https://www.paypal.com/sdk/js?client-id=' . rawurlencode( $client_id ) . '&currency=' . rawurlencode( $currency );
					if ( 'sandbox' === $mode ) {
						$sdk_url .= '&debug=true';
					}
					wp_enqueue_script( 'npmp-paypal-sdk-multi', $sdk_url, array(), '1.0.0', true );
					?>

					var npmpInitMultiPayPal = function() {
						if (typeof paypal === 'undefined') {
							npmpShowMultiError('<?php echo esc_js( __( 'PayPal could not be loaded. Please refresh the page.', 'nonprofit-manager' ) ); ?>');
							return;
						}
						paypal.Buttons({
							createOrder: function(data, actions) {
								var amount = parseFloat(amountInput.value);
								var email = emailInput.value;

								if (!amount || npmpMinAmount > amount) {
									npmpShowMultiError('<?php echo esc_js( $min_msg ); ?>');
									return false;
								}

								if (!email) {
									npmpShowMultiError('<?php echo esc_js( __( 'Please enter your email address.', 'nonprofit-manager' ) ); ?>');
									return false;
								}

								var npmpOrderValue = amount.toFixed(<?php echo (int) $decimals; ?>);
								return actions.order.create({
									intent: 'CAPTURE',
									purchase_units: [<?php echo npmp_paypal_purchase_unit_js( 'npmpOrderValue', $currency ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_json_encode() output around a validated variable name. ?>]
								});
							},
							onApprove: function(data, actions) {
								return actions.order.capture().then(function(details) {
									// Record the gift the same way the single-gateway PayPal
									// form does. This button captured payment and reloaded,
									// so the donation never reached the site's records.
									var formData = new FormData();
									formData.append('action', 'npmp_log_donation');
									formData.append('nonce', '<?php echo esc_js( wp_create_nonce( 'npmp_donation' ) ); ?>');
									formData.append('email', emailInput.value);
									formData.append('amount', parseFloat(amountInput.value).toFixed(<?php echo (int) $decimals; ?>));
									formData.append('frequency', 'one_time');
									formData.append('gateway', 'paypal_api');
									formData.append('transaction_id', details.id);
									var done = function() {
										alert('<?php echo esc_js( sprintf( /* translators: %s: lowercase singular word for a donation, such as donation or contribution. */ __( 'Thank you for your %s!', 'nonprofit-manager' ), npmp_label( 'donation_lc' ) ) ); ?>');
										window.location.reload();
									};
									return fetch('<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>', {
										method: 'POST',
										body: formData
									}).then(done, done);
								});
							}
						}).render('#paypal-button-container-multi');
					};
					if ('loading' === document.readyState) {
						// The PayPal SDK loads in the footer, after this inline
						// script runs. Waiting for DOMContentLoaded guarantees the
						// SDK global exists before buttons initialize.
						document.addEventListener('DOMContentLoaded', npmpInitMultiPayPal);
					} else {
						npmpInitMultiPayPal();
					}
				<?php endif; ?>
			<?php endif; ?>
		})();
		</script>
	</div>
	<?php
	return ob_get_clean();
}

/* ==============================================================
 * PayPal Link (Free Tier)
 * ============================================================= */

/**
 * Render PayPal link donation form
 *
 * @return string
 */
function npmp_render_paypal_link_form() {
	$paypal_email = get_option( 'npmp_paypal_email', '' );

	if ( empty( $paypal_email ) ) {
		return '<div class="npmp-donation-form npmp-donation-form--inactive"><p>' . esc_html__( 'PayPal is not configured. Please contact the administrator.', 'nonprofit-manager' ) . '</p></div>';
	}

	$opts     = npmp_get_donation_form_options();
	$currency = npmp_currency();
	$input    = npmp_currency_input_attrs( $currency );
	$prefill  = npmp_donation_prefill();

	ob_start();
	?>
	<div class="npmp-donation-form" style="max-width:500px;">
		<h3><?php echo esc_html( $opts['title'] ); ?></h3>
		<p><?php echo wp_kses_post( $opts['intro'] ); ?></p>

		<form id="npmp-paypal-link-form" onsubmit="return npmpSubmitPayPalLink(event)">
			<p><label><?php echo esc_html( $opts['amount_lbl'] ); ?><br>
			<input type="number" step="<?php echo esc_attr( $input['step'] ); ?>" min="<?php echo esc_attr( $input['min'] ); ?>" name="amount" id="npmp-amount" required class="npmp-form-input" style="width:100%;"></label></p>

			<p><label><?php esc_html_e( 'Your Name', 'nonprofit-manager' ); ?><br>
			<input type="text" name="name" id="npmp-name" autocomplete="name" value="<?php echo esc_attr( $prefill['name'] ); ?>" class="npmp-form-input" style="width:100%;"></label></p>

			<p><label><?php echo esc_html( $opts['email_lbl'] ); ?><br>
			<input type="email" name="email" id="npmp-email" autocomplete="email" value="<?php echo esc_attr( $prefill['email'] ); ?>" required class="npmp-form-input" style="width:100%;"></label></p>

			<?php if ( npmp_has_multiple_frequencies( 'paypal_link' ) ) : ?>
				<p><label><?php esc_html_e( 'Frequency', 'nonprofit-manager' ); ?><br>
				<select name="frequency" id="npmp-frequency" style="width:100%;">
					<?php foreach ( npmp_get_enabled_frequencies( 'paypal_link' ) as $val => $label ) : ?>
						<option value="<?php echo esc_attr( $val ); ?>"><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select></label></p>
			<?php endif; ?>

			<input type="hidden" id="npmp-paypal-business" value="<?php echo esc_attr( $paypal_email ); ?>">

			<p style="margin-top:20px;">
				<button type="submit" class="button button-primary" style="width:100%; padding: 10px; font-size: 16px;">
					<img src="<?php echo esc_url( plugins_url( 'assets/images/paypal-mark.png', dirname( __DIR__, 2 ) . '/nonprofit-manager.php' ) ); ?>" alt="PayPal" style="height: 20px; vertical-align: middle; margin-right: 8px;">
					<?php echo esc_html( $opts['btn_lbl'] ); ?>
				</button>
			</p>
		</form>
	</div>

	<script>
	function npmpSubmitPayPalLink(e) {
		e.preventDefault();
		var form = document.getElementById('npmp-paypal-link-form');
		var amount = form.querySelector('#npmp-amount').value;
		var business = form.querySelector('#npmp-paypal-business').value;
		var email = form.querySelector('#npmp-email').value;
		var fullName = form.querySelector('#npmp-name').value.trim();
		var at = fullName.indexOf(' ');
		var firstName = -1 === at ? fullName : fullName.slice(0, at);
		var lastName = -1 === at ? '' : fullName.slice(at + 1).trim();

		var paypalUrl = 'https://www.paypal.com/donate/?business=' + encodeURIComponent(business) +
			'&amount=' + encodeURIComponent(amount) +
			'&currency_code=<?php echo esc_js( $currency ); ?>' +
			'&item_name=' + encodeURIComponent('Donation');
		// PayPal's auto-fill variables for its payment buttons, cut to the
		// lengths PayPal lists.
		if (email) {
			paypalUrl += '&email=' + encodeURIComponent(email.slice(0, 127));
		}
		if (firstName) {
			paypalUrl += '&first_name=' + encodeURIComponent(firstName.slice(0, 32));
		}
		if (lastName) {
			paypalUrl += '&last_name=' + encodeURIComponent(lastName.slice(0, 32));
		}

		window.open(paypalUrl, '_blank');
		return false;
	}
	</script>
	<?php
	return ob_get_clean();
}

/* ==============================================================
 * Venmo Link (Free Tier)
 * ============================================================= */

/**
 * Render Venmo link donation form
 *
 * @return string
 */
function npmp_render_venmo_link_form() {
	$venmo_handle = get_option( 'npmp_venmo_handle', '' );

	if ( empty( $venmo_handle ) ) {
		return '<div class="npmp-donation-form npmp-donation-form--inactive"><p>' . esc_html__( 'Venmo is not configured. Please contact the administrator.', 'nonprofit-manager' ) . '</p></div>';
	}

	$opts    = npmp_get_donation_form_options();
	$prefill = npmp_donation_prefill();

	ob_start();
	?>
	<div class="npmp-donation-form" style="max-width:500px;">
		<h3><?php echo esc_html( $opts['title'] ); ?></h3>
		<p><?php echo wp_kses_post( $opts['intro'] ); ?></p>

		<form id="npmp-venmo-link-form" onsubmit="return npmpSubmitVenmoLink(event)">
			<p><label><?php echo esc_html( $opts['amount_lbl'] ); ?><br>
			<input type="number" step="0.01" min="1" name="amount" id="npmp-venmo-amount" required class="npmp-form-input" style="width:100%;"></label></p>

			<p><label><?php echo esc_html( $opts['email_lbl'] ); ?><br>
			<input type="email" name="email" id="npmp-venmo-email" autocomplete="email" value="<?php echo esc_attr( $prefill['email'] ); ?>" required class="npmp-form-input" style="width:100%;"></label></p>

			<input type="hidden" id="npmp-venmo-handle" value="<?php echo esc_attr( $venmo_handle ); ?>">

			<p style="margin-top:20px;">
				<button type="submit" class="button button-primary" style="width:100%; padding: 10px; font-size: 16px; background-color: #3D95CE; color: #111827;">
					<svg style="height: 20px; vertical-align: middle; margin-right: 8px; fill: #111827;" viewBox="0 0 24 24">
						<path d="M19.36 2.72c.94 1.37 1.41 3.12 1.41 5.24 0 6.24-4.34 12.77-7.94 18.04H5.14l-3.86-20.8 6.93-.66 1.72 11.91c1.61-2.71 3.62-7.02 3.62-10.31 0-1.18-.15-2.09-.43-2.88l5.24-.54z"/>
					</svg>
					<?php echo esc_html( $opts['btn_lbl'] ); ?>
				</button>
			</p>
		</form>
	</div>

	<script>
	function npmpSubmitVenmoLink(e) {
		e.preventDefault();
		var form = document.getElementById('npmp-venmo-link-form');
		var amount = form.querySelector('#npmp-venmo-amount').value;
		var handle = form.querySelector('#npmp-venmo-handle').value;
		var note = 'Donation';

		// Clean up handle - remove @ symbol if present
		var cleanHandle = handle.replace('@', '');

		// Use venmo:// deep link for mobile devices
		var venmoUrl = 'venmo://paycharge?txn=pay&recipients=' + encodeURIComponent(cleanHandle) + '&amount=' + amount + '&note=' + encodeURIComponent(note);

		// Try to open Venmo app
		var venmoWindow = window.open(venmoUrl, '_blank');

		// Fallback: After a short delay, if we're still on the page, redirect to Venmo profile
		setTimeout(function() {
			if (!venmoWindow || venmoWindow.closed || typeof venmoWindow.closed === 'undefined') {
				window.open('https://venmo.com/' + encodeURIComponent(cleanHandle), '_blank');
			}
		}, 1000);

		return false;
	}
	</script>
	<?php
	return ob_get_clean();
}

/* ==============================================================
 * PayPal API (Pro Tier)
 * ============================================================= */

/**
 * The purchase unit a PayPal API order carries for one gift.
 *
 * By default the order holds an amount and a description, nothing more.
 * Pro's npmp_paypal_donation_item filter adds a single item with category
 * DONATION, the Orders v2 field PayPal reads to treat the payment as a
 * donation. PayPal accepts that item only on accounts it has enabled for
 * donations and refuses the order otherwise
 * (PERMISSION_DENIED_FOR_DONATION_ITEMS), so it stays off unless the site
 * owner turns it on. An item needs amount.breakdown.item_total equal to its
 * unit_amount times quantity, and here both equal the gift.
 *
 * @param string $value    Order amount as PayPal expects it, e.g. '25.00'.
 * @param string $currency ISO 4217 code.
 * @return array
 */
function npmp_paypal_purchase_unit( $value, $currency ) {
	$money = array(
		'value'         => (string) $value,
		'currency_code' => (string) $currency,
	);
	$unit  = array(
		'amount'      => $money,
		'description' => 'Donation',
	);

	if ( apply_filters( 'npmp_paypal_donation_item', false ) ) {
		$unit['amount']['breakdown'] = array( 'item_total' => $money );
		$unit['items']               = array(
			array(
				'name'        => 'Donation',
				'quantity'    => '1',
				'unit_amount' => $money,
				'category'    => 'DONATION',
			),
		);
	}

	return $unit;
}

/**
 * npmp_paypal_purchase_unit() as a JavaScript object literal for the Smart
 * Buttons createOrder callback, where the amount is only known in the
 * browser. Every value slot holds the named JavaScript variable.
 *
 * @param string $value_var JavaScript variable holding the amount string.
 * @param string $currency  ISO 4217 code.
 * @return string
 */
function npmp_paypal_purchase_unit_js( $value_var, $currency ) {
	if ( ! preg_match( '/^[A-Za-z_$][A-Za-z0-9_$]*$/', $value_var ) ) {
		$value_var = 'undefined';
	}
	$slot = '__npmp_paypal_value__';
	return str_replace( '"' . $slot . '"', $value_var, wp_json_encode( npmp_paypal_purchase_unit( $slot, $currency ) ) );
}

/**
 * Render PayPal API donation form with Smart Buttons
 *
 * @return string
 */
function npmp_render_paypal_api_form() {
	$mode      = get_option( 'npmp_paypal_mode', 'live' );
	$client_id = 'sandbox' === $mode ? get_option( 'npmp_paypal_sandbox_client_id', '' ) : get_option( 'npmp_paypal_live_client_id', '' );

	if ( empty( $client_id ) || ! npmp_paypal_api_secret_saved() ) {
		return '<div class="npmp-donation-form npmp-donation-form--inactive"><p>' . esc_html__( 'PayPal API is not configured. Please contact the administrator.', 'nonprofit-manager' ) . '</p></div>';
	}

	$opts     = npmp_get_donation_form_options();
	$currency = npmp_currency();
	// PayPal rejects decimals on a zero-decimal currency (JPY), so the order
	// value is rounded to whole units there. Two-decimal currencies send the
	// amount as typed, as they always have.
	$decimals = npmp_currency_decimals( $currency );
	$input    = npmp_currency_input_attrs( $currency );
	$prefill  = npmp_donation_prefill();

	// Enqueue PayPal SDK
	$sandbox_param = 'sandbox' === $mode ? '&buyer-country=US' : '';
	wp_enqueue_script(
		'paypal-sdk',
		'https://www.paypal.com/sdk/js?client-id=' . rawurlencode( $client_id ) . '&currency=' . rawurlencode( $currency ) . $sandbox_param,
		array(),
		null,
		true
	);

	ob_start();
	?>
	<div class="npmp-donation-form" style="max-width:500px;">
		<h3><?php echo esc_html( $opts['title'] ); ?></h3>
		<p><?php echo wp_kses_post( $opts['intro'] ); ?></p>

		<form id="npmp-paypal-api-form">
			<p><label><?php echo esc_html( $opts['amount_lbl'] ); ?><br>
			<input type="number" step="<?php echo esc_attr( $input['step'] ); ?>" min="<?php echo esc_attr( $input['min'] ); ?>" name="amount" id="npmp-paypal-api-amount" required class="npmp-form-input" style="width:100%;"></label></p>

			<p><label><?php echo esc_html( $opts['email_lbl'] ); ?><br>
			<input type="email" name="email" id="npmp-paypal-api-email" autocomplete="email" value="<?php echo esc_attr( $prefill['email'] ); ?>" required class="npmp-form-input" style="width:100%;"></label></p>

			<?php if ( npmp_has_multiple_frequencies( 'paypal_api' ) ) : ?>
				<p><label><?php esc_html_e( 'Frequency', 'nonprofit-manager' ); ?><br>
				<select name="frequency" id="npmp-paypal-api-frequency" style="width:100%;">
					<?php foreach ( npmp_get_enabled_frequencies( 'paypal_api' ) as $val => $label ) : ?>
						<option value="<?php echo esc_attr( $val ); ?>"><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select></label></p>
			<?php endif; ?>

			<div id="paypal-button-container" style="margin-top:20px;"></div>
			<div id="npmp-paypal-error" role="alert" style="color: #d63638; margin-top: 10px; display: none;"></div>
		</form>
	</div>

	<script>
	// The PayPal SDK is enqueued in the footer, so it does not exist yet when
	// this inline script is parsed. Initializing at DOMContentLoaded (after
	// footer scripts execute) is what makes the buttons actually render, the
	// previous parse-time paypal.Buttons() call threw and rendered nothing.
	function npmpInitPayPalApiForm() {
		var errorEl = document.getElementById('npmp-paypal-error');

		function showPayPalError(message) {
			errorEl.textContent = '<?php echo esc_js( __( 'Error:', 'nonprofit-manager' ) ); ?> ' + message;
			errorEl.style.display = 'block';
		}

		if (typeof paypal === 'undefined') {
			showPayPalError('<?php echo esc_js( __( 'PayPal could not be loaded. Please refresh the page.', 'nonprofit-manager' ) ); ?>');
			return;
		}

	paypal.Buttons({
		createOrder: function(data, actions) {
			var amount = document.getElementById('npmp-paypal-api-amount').value;
			var email = document.getElementById('npmp-paypal-api-email').value;

			if (!amount || <?php echo (float) npmp_currency_min_donation( $currency ); ?> > amount) {
				showPayPalError('<?php echo esc_js( sprintf( /* translators: %s: lowercase singular word for a donation, such as donation or contribution. */ __( 'Please enter a valid %s amount.', 'nonprofit-manager' ), npmp_label( 'donation_lc' ) ) ); ?>');
				return false;
			}

			if (!email) {
				showPayPalError('<?php echo esc_js( __( 'Please enter your email address.', 'nonprofit-manager' ) ); ?>');
				return false;
			}

			errorEl.style.display = 'none';

			var npmpOrderValue = <?php echo 2 === $decimals ? 'amount' : 'Number(amount).toFixed(' . (int) $decimals . ')'; ?>;
			return actions.order.create({
				intent: 'CAPTURE',
				purchase_units: [<?php echo npmp_paypal_purchase_unit_js( 'npmpOrderValue', $currency ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_json_encode() output around a validated variable name. ?>]
			});
		},
		onApprove: function(data, actions) {
			return actions.order.capture().then(function(details) {
				// Log donation via AJAX
				var formData = new FormData();
				formData.append('action', 'npmp_log_donation');
				formData.append('nonce', '<?php echo esc_js( wp_create_nonce( 'npmp_donation' ) ); ?>');
				formData.append('email', document.getElementById('npmp-paypal-api-email').value);
				formData.append('amount', document.getElementById('npmp-paypal-api-amount').value);
				formData.append('frequency', document.getElementById('npmp-paypal-api-frequency') ? document.getElementById('npmp-paypal-api-frequency').value : 'one_time');
				formData.append('gateway', 'paypal_api');
				formData.append('transaction_id', details.id);

				fetch('<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>', {
					method: 'POST',
					body: formData
				}).then(function() {
					alert('<?php echo esc_js( sprintf( /* translators: %s: lowercase singular word for a donation, such as donation or contribution. */ __( 'Thank you for your %s!', 'nonprofit-manager' ), npmp_label( 'donation_lc' ) ) ); ?>');
					window.location.reload();
				});
			});
		},
		onError: function(err) {
			console.error('PayPal Error:', err);
			var errorMessage = '<?php echo esc_js( __( 'An error occurred. Please try again.', 'nonprofit-manager' ) ); ?>';
			if (err && err.message) {
				errorMessage += ' (' + err.message + ')';
			}
			showPayPalError(errorMessage);
		}
	}).render('#paypal-button-container');
	}
	if ('loading' === document.readyState) {
		document.addEventListener('DOMContentLoaded', npmpInitPayPalApiForm);
	} else {
		npmpInitPayPalApiForm();
	}
	</script>
	<?php
	return ob_get_clean();
}

/* ==============================================================
 * Stripe: one-time gifts on every site, recurring with Pro
 * ============================================================= */

/**
 * Render Stripe donation form with Checkout
 *
 * @return string
 */
function npmp_render_stripe_form() {
	$mode            = get_option( 'npmp_stripe_mode', 'live' );
	$publishable_key = 'test' === $mode ? get_option( 'npmp_stripe_test_publishable_key', '' ) : get_option( 'npmp_stripe_live_publishable_key', '' );

	if ( empty( $publishable_key ) ) {
		return '<div class="npmp-donation-form npmp-donation-form--inactive"><p>' . esc_html__( 'Stripe is not configured. Please contact the administrator.', 'nonprofit-manager' ) . '</p></div>';
	}

	$opts     = npmp_get_donation_form_options();
	$currency = npmp_currency();
	$input    = npmp_currency_input_attrs( $currency );
	$prefill  = npmp_donation_prefill();

	// No Stripe.js needed: the server creates the Checkout Session and the
	// browser follows the session's own URL. redirectToCheckout() is
	// deprecated and required loading Stripe's SDK on the page for nothing.

	ob_start();
	?>
	<div class="npmp-donation-form" style="max-width:500px;">
		<h3><?php echo esc_html( $opts['title'] ); ?></h3>
		<p><?php echo wp_kses_post( $opts['intro'] ); ?></p>

		<form id="npmp-stripe-form">
			<p><label><?php echo esc_html( $opts['amount_lbl'] ); ?><br>
			<input type="number" step="<?php echo esc_attr( $input['step'] ); ?>" min="<?php echo esc_attr( $input['min'] ); ?>" name="amount" id="npmp-stripe-amount" required class="npmp-form-input" style="width:100%;"></label></p>

			<p><label><?php echo esc_html( $opts['email_lbl'] ); ?><br>
			<input type="email" name="email" id="npmp-stripe-email" autocomplete="email" value="<?php echo esc_attr( $prefill['email'] ); ?>" required class="npmp-form-input" style="width:100%;"></label></p>

			<?php if ( npmp_has_multiple_frequencies( 'stripe' ) ) : ?>
				<p><label><?php esc_html_e( 'Frequency', 'nonprofit-manager' ); ?><br>
				<select name="frequency" id="npmp-stripe-frequency" style="width:100%;">
					<?php foreach ( npmp_get_enabled_frequencies( 'stripe' ) as $val => $label ) : ?>
						<option value="<?php echo esc_attr( $val ); ?>"><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select></label></p>
			<?php endif; ?>

			<p style="margin-top:20px;">
				<button type="submit" class="button button-primary" style="width:100%; padding: 10px; font-size: 16px; background-color: #635BFF;">
					<svg style="height: 20px; vertical-align: middle; margin-right: 8px; fill: white;" viewBox="0 0 60 25">
						<path d="M59.64 14.28h-8.06c.19 1.93 1.6 2.55 3.2 2.55 1.64 0 2.96-.37 4.05-.95v3.32a8.33 8.33 0 0 1-4.56 1.1c-4.01 0-6.83-2.5-6.83-7.48 0-4.19 2.39-7.52 6.3-7.52 3.92 0 5.96 3.28 5.96 7.5 0 .4-.04 1.26-.06 1.48zm-5.92-5.62c-1.03 0-2.17.73-2.17 2.58h4.25c0-1.85-1.07-2.58-2.08-2.58zM40.95 20.3c-1.44 0-2.32-.6-2.9-1.04l-.02 4.63-4.12.87V5.57h3.76l.08 1.02a4.7 4.7 0 0 1 3.23-1.29c2.9 0 5.62 2.6 5.62 7.4 0 5.23-2.7 7.6-5.65 7.6zM40 8.95c-.95 0-1.54.34-1.97.81l.02 6.12c.4.44.98.78 1.95.78 1.52 0 2.54-1.65 2.54-3.87 0-2.15-1.04-3.84-2.54-3.84zM28.24 5.57h4.13v14.44h-4.13V5.57zm0-4.7L32.37 0v3.36l-4.13.88V.88zm-4.32 9.35v9.79H19.8V5.57h3.7l.12 1.22c1-1.77 3.07-1.41 3.62-1.22v3.79c-.52-.17-2.29-.43-3.32.86zm-8.55 4.72c0 2.43 2.6 1.68 3.12 1.46v3.36c-.55.3-1.54.54-2.89.54a4.15 4.15 0 0 1-4.27-4.24l.01-13.17 4.02-.86v3.54h3.14V9.1h-3.13v5.85zm-4.91.7c0 2.97-2.31 4.66-5.73 4.66a11.2 11.2 0 0 1-4.46-.93v-3.93c1.38.75 3.1 1.31 4.46 1.31.92 0 1.53-.24 1.53-1C6.26 13.77 0 14.51 0 9.95 0 7.04 2.28 5.3 5.62 5.3c1.36 0 2.72.2 4.09.75v3.88a9.23 9.23 0 0 0-4.1-1.06c-.86 0-1.44.25-1.44.9 0 1.85 6.29.97 6.29 5.88z"/>
					</svg>
					<?php echo esc_html( $opts['btn_lbl'] ); ?>
				</button>
			</p>

			<div id="npmp-stripe-error" role="alert" style="color: #d63638; margin-top: 10px; display: none;"></div>
		</form>
	</div>

	<script>
	document.getElementById('npmp-stripe-form').addEventListener('submit', function(e) {
		e.preventDefault();

		var form = e.target;
		var submitButton = form.querySelector('button[type="submit"]');
		var errorEl = document.getElementById('npmp-stripe-error');
		var amount = document.getElementById('npmp-stripe-amount').value;
		var email = document.getElementById('npmp-stripe-email').value;
		var frequency = document.getElementById('npmp-stripe-frequency') ? document.getElementById('npmp-stripe-frequency').value : 'one_time';

		function showError(message) {
			errorEl.textContent = '<?php echo esc_js( __( 'Error:', 'nonprofit-manager' ) ); ?> ' + message;
			errorEl.style.display = 'block';
			if (submitButton) {
				submitButton.disabled = false;
			}
		}

		if (!amount || <?php echo (float) npmp_currency_min_donation( $currency ); ?> > amount) {
			showError('<?php echo esc_js( sprintf( /* translators: %s: lowercase singular word for a donation, such as donation or contribution. */ __( 'Please enter a valid %s amount.', 'nonprofit-manager' ), npmp_label( 'donation_lc' ) ) ); ?>');
			return;
		}

		if (!email) {
			showError('<?php echo esc_js( __( 'Please enter your email address.', 'nonprofit-manager' ) ); ?>');
			return;
		}

		errorEl.style.display = 'none';
		if (submitButton) {
			// Prevent a double click from creating two checkout sessions.
			submitButton.disabled = true;
		}

		// Create checkout session via AJAX
		var formData = new FormData();
		formData.append('action', 'npmp_create_stripe_session');
		formData.append('nonce', '<?php echo esc_js( wp_create_nonce( 'npmp_stripe_checkout' ) ); ?>');
		formData.append('amount', amount);
		formData.append('email', email);
		formData.append('frequency', frequency);
		formData.append('page_url', window.location.href);

		fetch('<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>', {
			method: 'POST',
			body: formData
		})
		.then(function(response) { return response.json(); })
		.then(function(session) {
			if (session.success && session.data.url) {
				window.location.href = session.data.url;
			} else {
				throw new Error(typeof session.data === 'string' ? session.data : '<?php echo esc_js( __( 'Failed to create checkout session.', 'nonprofit-manager' ) ); ?>');
			}
		})
		.catch(function(error) {
			showError(error && error.message ? error.message : '<?php echo esc_js( __( 'An error occurred. Please try again.', 'nonprofit-manager' ) ); ?>');
		});
	});
	</script>
	<?php
	return ob_get_clean();
}

/* ==============================================================
 * AJAX Handlers
 * ============================================================= */

/**
 * Log donation via AJAX (for PayPal API)
 */
add_action( 'wp_ajax_npmp_log_donation', 'npmp_ajax_log_donation' );
add_action( 'wp_ajax_nopriv_npmp_log_donation', 'npmp_ajax_log_donation' );

function npmp_ajax_log_donation() {
	if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) ), 'npmp_donation' ) ) {
		npmp_payment_debug_log( 'donation log rejected: invalid nonce' );
		wp_send_json_error( array( 'message' => __( 'Invalid security token. Please refresh and try again.', 'nonprofit-manager' ) ) );
	}

	$email          = sanitize_email( wp_unslash( $_POST['email'] ?? '' ) );
	$name           = sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) );
	$amount         = floatval( wp_unslash( $_POST['amount'] ?? 0 ) );
	// A PayPal API gift is one captured order, so it's one-time whatever an
	// old cached form sends.
	$frequency      = 'one_time';
	$gateway        = sanitize_text_field( wp_unslash( $_POST['gateway'] ?? 'paypal_api' ) );
	$transaction_id = sanitize_text_field( wp_unslash( $_POST['transaction_id'] ?? '' ) );

	// The only legitimate caller of this nopriv endpoint is the PayPal API
	// onApprove handler, which always sends gateway=paypal_api and is
	// server-verified against PayPal below. Any other gateway value would
	// skip that verification entirely, letting a logged-out visitor holding
	// only the public page nonce log an unverified "donation" (and trigger a
	// thank-you email) for any amount/email with no payment behind it.
	if ( 'paypal_api' !== $gateway ) {
		npmp_payment_debug_log( 'donation log rejected: unsupported gateway' );
		wp_send_json_error( array( 'message' => __( 'Unsupported payment gateway.', 'nonprofit-manager' ) ) );
	}

	if ( ! $email || ! is_email( $email ) ) {
		npmp_payment_debug_log( 'donation log rejected: invalid email' );
		wp_send_json_error( array( 'message' => __( 'Please provide a valid email address.', 'nonprofit-manager' ) ) );
	}

	if ( $amount <= 0 ) {
		npmp_payment_debug_log( 'donation log rejected: invalid amount' );
		wp_send_json_error( array( 'message' => sprintf( /* translators: %s: lowercase singular word for a donation, such as donation or contribution. */ __( 'Please provide a valid %s amount.', 'nonprofit-manager' ), npmp_label( 'donation_lc' ) ) ) );
	}

	// Both PayPal buttons post the id of the order PayPal just captured, so a
	// claim with no order can't be a real gift. We refuse only claims we can't
	// check and never add a per-visitor or per-site cap here: the buttons post each
	// paid order once and ignore our answer, so a cap would lose a real gift
	// from a donor who shares an address with someone abusing the form.
	if ( '' === $transaction_id ) {
		npmp_payment_debug_log( 'donation log rejected: no order id' );
		wp_send_json_error( array( 'message' => __( 'We could not verify this payment with PayPal. If you completed the donation, please contact us.', 'nonprofit-manager' ) ) );
	}

	// PayPal order ids use only these characters. We refuse any other text
	// here, before the look for a duplicate, so we look for the same id that
	// we ask PayPal about.
	if ( ! preg_match( '/\A[A-Za-z0-9_-]+\z/', $transaction_id ) ) {
		npmp_payment_debug_log( 'donation log rejected: malformed order id' );
		wp_send_json_error( array( 'message' => __( 'We could not verify this payment with PayPal. If you completed the donation, please contact us.', 'nonprofit-manager' ) ) );
	}

	// A PayPal order already recorded is a replay (a double-fired onApprove,
	// or someone re-posting a real order id). Answer as the first call did
	// without re-verifying, re-logging the verification row, or emailing the
	// donor a second thank-you.
	if ( '' !== $transaction_id ) {
		$existing_id = NPMP_Donation_Manager::get_instance()->find_by_transaction_id( $transaction_id );
		if ( $existing_id ) {
			wp_send_json_success( array( 'donation_id' => $existing_id ) );
		}
	}

	// This endpoint is reachable by logged-out visitors holding only the
	// public page nonce, so a client-reported PayPal capture is verified
	// against PayPal's own API before anything is recorded or emailed.
	$paypal_order_data = null;
	if ( 'paypal_api' === $gateway ) {
		$verified = npmp_paypal_verify_order( $transaction_id, $amount, $paypal_order_data );
		if ( is_wp_error( $verified ) ) {
			npmp_payment_debug_log( 'donation log rejected: ' . $verified->get_error_code() );
			wp_send_json_error( array( 'message' => __( 'We could not verify this payment with PayPal. If you completed the donation, please contact us.', 'nonprofit-manager' ) ) );
		}
	}

	// Record the id as PayPal spells it, so two spellings of one order share
	// one record. The look below and the lock in log_donation() both use it.
	$paypal_order_id = is_array( $paypal_order_data ) && is_string( $paypal_order_data['id'] ?? null ) ? sanitize_text_field( $paypal_order_data['id'] ) : '';
	if ( '' !== $paypal_order_id ) {
		$transaction_id = $paypal_order_id;
	}

	try {
		$donation_manager = NPMP_Donation_Manager::get_instance();

		// Already recorded: a replay of the same PayPal order. Answer success
		// and stop, so a replay can't send another thank-you email to an
		// address of the caller's choosing, add members, or grow the log.
		if ( $transaction_id && $donation_manager->find_by_transaction_id( $transaction_id ) ) {
			npmp_payment_debug_log( 'donation log: duplicate transaction ignored' );
			wp_send_json_success( array( 'donation_id' => (int) $donation_manager->find_by_transaction_id( $transaction_id ) ) );
		}

		// The currency PayPal says it captured, when the order was checked
		// against PayPal (verification already refused any other currency).
		$currency = npmp_normalize_currency_code( $paypal_order_data['purchase_units'][0]['amount']['currency_code'] ?? '' );
		if ( '' === $currency ) {
			$currency = npmp_currency();
		}

		// Record what PayPal captured, when PayPal was asked. The browser's
		// figure is the typed amount, which can differ from the order value
		// (a yen gift is rounded to whole units before the order is made).
		$amount = npmp_paypal_recorded_amount( $amount, $paypal_order_data );

		// Log donation
		$created           = false;
		$donation_id       = $donation_manager->log_donation(
			array(
				'email'          => $email,
				'name'           => $name,
				'amount'         => $amount,
				'frequency'      => $frequency,
				'gateway'        => $gateway,
				'transaction_id' => $transaction_id,
				'currency'       => $currency,
			),
			$created
		);

		if ( is_wp_error( $donation_id ) || false === $donation_id ) {
			// A second request for this same order recorded it while this one
			// waited. Answer as any other replay gets answered, with no
			// second thank-you.
			$recorded_id = $transaction_id ? (int) $donation_manager->find_by_transaction_id( $transaction_id ) : 0;
			if ( $recorded_id ) {
				wp_send_json_success( array( 'donation_id' => $recorded_id ) );
			}
			npmp_payment_debug_log( 'donation insert failed' );
			wp_send_json_error( array( 'message' => __( 'Failed to record donation. Please contact support.', 'nonprofit-manager' ) ) );
		}

		// Another post of this same order wrote the row between the look
		// above and the lock in log_donation(). That request logs the
		// verification and thanks the donor.
		if ( ! $created ) {
			wp_send_json_success( array( 'donation_id' => (int) $donation_id ) );
		}

		// Persist the gateway verification result: an audit trail for
		// reconciliation and disputes/chargebacks, previously discarded
		// entirely once the server-side check passed. See
		// NPMP_Donation_Manager::log_payment_verification().
		if ( 'paypal_api' === $gateway ) {
			$capture_id = $paypal_order_data['purchase_units'][0]['payments']['captures'][0]['id'] ?? '';

			$donation_manager->log_payment_verification(
				array(
					'donation_id'        => $donation_id,
					'gateway'            => $gateway,
					'gateway_order_id'   => $transaction_id,
					'gateway_capture_id' => $capture_id,
					'status'             => $paypal_order_data['status'] ?? 'unverified',
					'verified'           => null !== $paypal_order_data,
					'raw_response'       => $paypal_order_data,
				)
			);

			npmp_payment_debug_log(
				sprintf(
					'donation %d captured via paypal_api, verified=%s',
					(int) $donation_id,
					null !== $paypal_order_data ? 'yes' : 'no'
				)
			);
		}

		// Send thank you email (Pro only)
		$email_sent = npmp_send_thank_you_email(
			array(
				'email'     => $email,
				'name'      => $name,
				'amount'    => $amount,
				'currency'  => $currency,
				'frequency' => $frequency,
				'date'      => date_i18n( get_option( 'date_format' ) ),
			)
		);

		if ( ! $email_sent && get_option( 'npmp_enable_thank_you_email', 1 ) ) {
			npmp_payment_debug_log( 'thank-you email failed for donation ' . (int) $donation_id );
		}

		// Add donor to membership if not already a member
		npmp_add_donor_to_membership( $email, $name );

		wp_send_json_success( array( 'donation_id' => $donation_id ) );
	} catch ( Exception $e ) {
		npmp_payment_debug_log( 'donation processing exception: ' . $e->getMessage() );
		wp_send_json_error( array( 'message' => __( 'An unexpected error occurred. Please try again.', 'nonprofit-manager' ) ) );
	}
}

/**
 * The amount to record for a PayPal API gift.
 *
 * The captured amount when PayPal's order was read during verification, and
 * the amount the browser reported otherwise (no API secret saved, so there
 * was nothing to read).
 *
 * @param float      $reported   Amount the browser sent.
 * @param array|null $order_data Decoded PayPal order, or null when unverified.
 * @return float
 */
function npmp_paypal_recorded_amount( $reported, $order_data ) {
	if ( ! is_array( $order_data ) ) {
		return (float) $reported;
	}
	$unit     = $order_data['purchase_units'][0] ?? array();
	$captured = $unit['payments']['captures'][0]['amount']['value'] ?? ( $unit['amount']['value'] ?? null );
	if ( ! is_numeric( $captured ) || (float) $captured <= 0 ) {
		return (float) $reported;
	}
	return (float) $captured;
}

/**
 * The message a donor sees when Stripe refuses to create a checkout.
 *
 * Stripe's own text goes to the donor for problems with the gift itself. A
 * 401 or 403 means the site's API key is wrong or lacks access, and Stripe's
 * text for that quotes part of the key, so the donor gets a plain message.
 *
 * @param int   $status HTTP status from Stripe.
 * @param mixed $body   Decoded response body.
 * @return string
 */
function npmp_stripe_session_error_message( $status, $body ) {
	if ( 401 === (int) $status || 403 === (int) $status ) {
		return __( 'This site can\'t connect to Stripe right now. Please contact the site administrator.', 'nonprofit-manager' );
	}
	$message = is_array( $body ) && isset( $body['error']['message'] ) ? (string) $body['error']['message'] : __( 'Unknown error', 'nonprofit-manager' );
	/* translators: %s: error message from Stripe. */
	return sprintf( __( 'Stripe error: %s', 'nonprofit-manager' ), $message );
}

/**
 * Create Stripe checkout session
 */
add_action( 'wp_ajax_npmp_create_stripe_session', 'npmp_ajax_create_stripe_session' );
add_action( 'wp_ajax_nopriv_npmp_create_stripe_session', 'npmp_ajax_create_stripe_session' );

function npmp_ajax_create_stripe_session() {
	if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) ), 'npmp_stripe_checkout' ) ) {
		npmp_payment_debug_log( 'stripe session rejected: invalid nonce' );
		wp_send_json_error( __( 'Invalid security token. Please refresh and try again.', 'nonprofit-manager' ) );
	}

	// Each call creates a Checkout Session with the site's Stripe secret key.
	// Cap it per visitor so a script can't burn the site's Stripe API quota or
	// use the form for card testing. A donor clicks once or twice.
	if ( ! npmp_rate_limit_allows( 'stripe_session', 10, 10 * MINUTE_IN_SECONDS ) ) {
		npmp_payment_debug_log( 'stripe session rejected: rate limit' );
		wp_send_json_error( __( 'Too many attempts. Please wait a few minutes and try again.', 'nonprofit-manager' ) );
	}

	$amount    = floatval( wp_unslash( $_POST['amount'] ?? 0 ) );
	$email     = sanitize_email( wp_unslash( $_POST['email'] ?? '' ) );
	$frequency = sanitize_text_field( wp_unslash( $_POST['frequency'] ?? 'one_time' ) );
	$page_url  = isset( $_POST['page_url'] ) ? wp_unslash( $_POST['page_url'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized in npmp_payment_return_base().

	// Recurring donations require Pro.
	if ( 'one_time' !== $frequency && ! npmp_is_pro() ) {
		wp_send_json_error( __( 'Recurring donations require Nonprofit Manager Pro.', 'nonprofit-manager' ) );
	}

	if ( ! $email || ! is_email( $email ) ) {
		npmp_payment_debug_log( 'stripe session rejected: invalid email' );
		wp_send_json_error( __( 'Please provide a valid email address.', 'nonprofit-manager' ) );
	}

	// The site currency, and never anything the browser sends: the amount is
	// charged in whatever this says.
	$currency = npmp_currency();

	// One whole unit, or Stripe's own minimum where that is higher (¥50).
	// Stripe refuses a charge below its minimum, so catching it here gives the
	// donor a clear message instead of a Stripe error.
	if ( ! npmp_currency_meets_minimum( $amount, $currency ) ) {
		npmp_payment_debug_log( 'stripe session rejected: invalid amount' );
		wp_send_json_error( npmp_currency_min_amount_message( 'provide', $currency ) );
	}

	$secret_key = npmp_stripe_secret_key();

	if ( empty( $secret_key ) ) {
		npmp_payment_debug_log( 'stripe session rejected: no API key configured' );
		wp_send_json_error( __( 'Stripe is not configured. Please contact the site administrator.', 'nonprofit-manager' ) );
	}

	// Send the donor back to the page they donated from, with a status flag
	// the form renderer turns into a visible confirmation banner. The
	// {CHECKOUT_SESSION_ID} placeholder must reach Stripe unencoded, so the
	// success URL is assembled by hand instead of add_query_arg().
	$return_base = npmp_payment_return_base( $page_url );
	$joiner      = ( false === strpos( $return_base, '?' ) ) ? '?' : '&';
	$success_url = $return_base . $joiner . 'npmp_donation=success&npmp_session_id={CHECKOUT_SESSION_ID}';
	$cancel_url  = add_query_arg( 'npmp_donation', 'cancelled', $return_base );

	$endpoint = 'https://api.stripe.com/v1/checkout/sessions';
	// Stripe takes the smallest unit of the currency: cents for USD, whole
	// yen for JPY. npmp_currency_to_minor() rounds before casting, so 19.99
	// becomes 1999 and not the 1998 a bare cast of 1998.9999999999998 gives.
	$amount_minor = npmp_currency_to_minor( $amount, $currency );

	$body = array(
		'payment_method_types[]' => 'card',
		'customer_email'         => $email,
		'line_items[0][price_data][currency]' => strtolower( $currency ),
		'line_items[0][price_data][unit_amount]' => $amount_minor,
		'line_items[0][quantity]' => 1,
		'success_url'            => $success_url,
		'cancel_url'             => $cancel_url,
		'metadata[frequency]'    => $frequency,
		'metadata[gateway]'      => 'stripe',
		// Which site made the session. Stripe sends every event on the
		// account to every endpoint, so a second site on the same account
		// gets this session's events too, and skips them by this tag.
		'metadata[npmp_site]'    => npmp_stripe_site_tag(),
	);

	// A donor who picks a recurring frequency gets a real Stripe subscription.
	// Before this, the session was always a one-time payment and the chosen
	// frequency only ever reached Stripe as metadata, so "monthly" donors were
	// silently charged once.
	$intervals = array(
		'weekly'    => array( 'week', 1 ),
		'monthly'   => array( 'month', 1 ),
		'quarterly' => array( 'month', 3 ),
		'annual'    => array( 'year', 1 ),
	);

	if ( isset( $intervals[ $frequency ] ) ) {
		$body['mode'] = 'subscription';
		$body['line_items[0][price_data][recurring][interval]']       = $intervals[ $frequency ][0];
		$body['line_items[0][price_data][recurring][interval_count]'] = $intervals[ $frequency ][1];
		$body['line_items[0][price_data][product_data][name]']        = sprintf( /* translators: %s: lowercase singular word for a donation, such as donation or contribution. */ __( 'Recurring %s', 'nonprofit-manager' ), npmp_label( 'donation_lc' ) );
		// Pro's webhook records each invoice of a subscription only when it can
		// tell the subscription is ours. Without this stamp it ignored every
		// recurring gift made through this form.
		$body['subscription_data[metadata][npmp_source]'] = 'donation';
		$body['subscription_data[metadata][frequency]']   = $frequency;
		$body['subscription_data[metadata][npmp_site]']   = npmp_stripe_site_tag();
	} else {
		$body['mode'] = 'payment';
		$body['line_items[0][price_data][product_data][name]'] = npmp_label( 'donation' );
	}

	$response = wp_remote_post(
		$endpoint,
		array(
			'headers' => array(
				'Authorization' => 'Bearer ' . $secret_key,
				'Content-Type'  => 'application/x-www-form-urlencoded',
			),
			'body'    => http_build_query( $body ),
			'timeout' => 15,
		)
	);

	if ( is_wp_error( $response ) ) {
		npmp_payment_debug_log( 'stripe session connection error: ' . $response->get_error_code() );
		wp_send_json_error( __( 'Could not reach the payment provider. Please try again.', 'nonprofit-manager' ) );
	}

	$response_code = wp_remote_retrieve_response_code( $response );
	$body          = json_decode( wp_remote_retrieve_body( $response ), true );

	if ( 200 !== $response_code && 201 !== $response_code ) {
		npmp_payment_debug_log( 'stripe API error HTTP ' . (int) $response_code );
		wp_send_json_error( npmp_stripe_session_error_message( $response_code, $body ) );
	}

	if ( isset( $body['id'] ) && ! empty( $body['url'] ) ) {
		// Nothing is recorded yet. The donation is logged only after Stripe
		// confirms payment, when the donor returns to the success URL (see
		// npmp_maybe_finalize_stripe_donation). Logging here booked every
		// abandoned checkout as a completed gift. The browser needs only the
		// checkout URL, so the rest of the session (customer email, metadata,
		// amounts) stays on the server.
		wp_send_json_success(
			array(
				'id'  => (string) $body['id'],
				'url' => (string) $body['url'],
			)
		);
	} else {
		npmp_payment_debug_log( 'stripe session creation failed: malformed response' );
		wp_send_json_error( $body['error']['message'] ?? __( 'Failed to create checkout session.', 'nonprofit-manager' ) );
	}
}

/**
 * Finalize a Stripe donation when the donor lands back on the site.
 *
 * The success URL carries the Checkout Session id. We fetch that session
 * from Stripe's API and only record the donation when Stripe itself says it
 * was paid, which keeps abandoned and cancelled checkouts out of the
 * donation reports. Subscription-mode sessions are not logged here: the Pro
 * webhook records each invoice payment, and double-logging the first cycle
 * would inflate totals.
 *
 * The checkout.session.completed webhook (npmp-stripe-webhook.php) records
 * the same one-time gift whether or not the donor comes back. Both go
 * through npmp_stripe_record_checkout_session(), so the donor gets one row
 * and one thank-you whichever lands first, or both at once.
 *
 * @return void
 */
function npmp_maybe_finalize_stripe_donation() {
	if ( is_admin() || empty( $_GET['npmp_donation'] ) || 'success' !== $_GET['npmp_donation'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only status flag. The session id is verified against Stripe's API below.
		return;
	}

	$session_id = isset( $_GET['npmp_session_id'] ) ? sanitize_text_field( wp_unslash( $_GET['npmp_session_id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( ! preg_match( '/^cs_[A-Za-z0-9_]+$/', $session_id ) ) {
		return;
	}

	// Cheap re-entry guard for refreshes. The durable dedupe is the
	// transaction-id check inside log_donation().
	$lock_key = 'npmp_stripe_fin_' . md5( $session_id );
	if ( get_transient( $lock_key ) ) {
		return;
	}
	set_transient( $lock_key, 1, 15 * MINUTE_IN_SECONDS );

	// Durable guard. A recorded donation for this session means it was
	// already finalized and the donor already thanked, by an earlier return
	// or by the webhook. Without this, a visit to the same success URL after
	// the 15-minute lock expired (browser history, a bookmark, a flushed
	// object cache) sent the thank-you email again, because log_donation()
	// dedupes the record but not the email.
	if ( class_exists( 'NPMP_Donation_Manager' ) && NPMP_Donation_Manager::get_instance()->find_by_transaction_id( $session_id ) ) {
		return;
	}

	$secret_key = npmp_stripe_secret_key();
	if ( empty( $secret_key ) ) {
		return;
	}

	$response = wp_remote_get(
		'https://api.stripe.com/v1/checkout/sessions/' . rawurlencode( $session_id ),
		array(
			'headers' => array(
				'Authorization' => 'Bearer ' . $secret_key,
				'Accept'        => 'application/json',
			),
			'timeout' => 15,
		)
	);

	if ( is_wp_error( $response ) ) {
		delete_transient( $lock_key ); // Let a refresh retry after a transient network failure.
		return;
	}

	// A Stripe 5xx or 429 is no answer at all. On a site with no webhook set
	// up, this return is the only place a one-time gift gets recorded, so
	// holding the lock here dropped the donation for anyone whose refresh
	// came inside the 15-minute window. Only a 200 is a definitive answer
	// worth locking on.
	if ( 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
		delete_transient( $lock_key );
		return;
	}

	$session = json_decode( wp_remote_retrieve_body( $response ), true );

	// A 200 whose body isn't a JSON object (a proxy or captive portal page, a
	// truncated read) is no answer either. Holding the lock on it dropped the
	// gift for any refresh inside the window, same as the 5xx case above.
	if ( ! is_array( $session ) ) {
		delete_transient( $lock_key );
		npmp_payment_debug_log( 'stripe return: unreadable session body, lock released for retry' );
		return;
	}

	if ( empty( $session['payment_status'] ) || 'paid' !== $session['payment_status'] ) {
		return;
	}

	// Only sessions this form created. A Stripe account shared with a store
	// (WooCommerce and the like) has other paid sessions, and those aren't
	// donations.
	if ( 'stripe' !== ( $session['metadata']['gateway'] ?? '' ) ) {
		return;
	}

	// Only sessions this site created. Another site on the same Stripe
	// account uses the same form, and a hand-made success URL with that
	// site's session id would otherwise record and thank its donor here.
	if ( ! npmp_stripe_session_is_this_site( $session ) ) {
		return;
	}

	if ( 'subscription' === ( $session['mode'] ?? '' ) ) {
		// Subscription sessions leave no donation record here (Pro's webhook
		// records each invoice), so the return only thanks the donor, and the
		// lock is held long enough to cover a revisit.
		$gift = npmp_stripe_session_gift( $session );
		if ( ! $gift ) {
			return;
		}
		npmp_send_thank_you_email(
			array(
				'email'     => $gift['email'],
				'name'      => $gift['name'],
				'amount'    => $gift['amount'],
				'currency'  => $gift['currency'],
				'frequency' => $gift['frequency'],
				'date'      => date_i18n( get_option( 'date_format' ) ),
			)
		);
		npmp_add_donor_to_membership( $gift['email'], $gift['name'] );
		set_transient( $lock_key, 1, 30 * DAY_IN_SECONDS );
		return;
	}

	// Stripe answered for the id in the URL, so that id is the transaction.
	$session['id'] = $session_id;
	$result        = npmp_stripe_record_checkout_session( $session );

	// The write failed (wp_insert_post() returned an error, say the database
	// went away mid-request). Stripe has the money, so thanking the donor and
	// then holding the 30-day lock below lost the gift for good on a site
	// with no webhook. Release the lock and stop, so the donor's refresh
	// tries again.
	if ( 'failed' === $result ) {
		delete_transient( $lock_key );
		npmp_payment_debug_log( 'stripe return: donation insert failed, lock released for retry' );
		return;
	}

	if ( 'recorded' === $result ) {
		set_transient( $lock_key, 1, 30 * DAY_IN_SECONDS );
	}
}
add_action( 'template_redirect', 'npmp_maybe_finalize_stripe_donation' );

/**
 * The donor and the money from a Stripe Checkout Session.
 *
 * Every value comes from the session Stripe sent or returned, never from
 * the browser: the email Stripe collected, the amount Stripe charged
 * (amount_total, in the currency's smallest unit), and the currency Stripe
 * charged in.
 *
 * @param array $session Checkout Session, decoded from Stripe's JSON.
 * @return array{email:string,name:string,amount:float,currency:string,frequency:string}|null
 *         Null when the session carries no usable email.
 */
function npmp_stripe_session_gift( $session ) {
	$email = '';
	if ( ! empty( $session['customer_details']['email'] ) && is_string( $session['customer_details']['email'] ) ) {
		$email = sanitize_email( $session['customer_details']['email'] );
	} elseif ( ! empty( $session['customer_email'] ) && is_string( $session['customer_email'] ) ) {
		$email = sanitize_email( $session['customer_email'] );
	}

	if ( ! $email || ! is_email( $email ) ) {
		return null;
	}

	// The currency Stripe charged in, from the session itself. The setting
	// may have changed since the donor started checkout.
	$currency = npmp_normalize_currency_code( $session['currency'] ?? '' );
	if ( '' === $currency ) {
		$currency = npmp_currency();
	}

	$amount    = isset( $session['amount_total'] ) && is_numeric( $session['amount_total'] ) ? npmp_currency_from_minor( $session['amount_total'], $currency ) : 0;
	$frequency = isset( $session['metadata']['frequency'] ) && is_string( $session['metadata']['frequency'] ) ? sanitize_text_field( $session['metadata']['frequency'] ) : 'one_time';
	$name      = isset( $session['customer_details']['name'] ) && is_string( $session['customer_details']['name'] ) ? sanitize_text_field( $session['customer_details']['name'] ) : '';

	return array(
		'email'     => $email,
		'name'      => $name,
		'amount'    => (float) $amount,
		'currency'  => $currency,
		'frequency' => '' === $frequency ? 'one_time' : $frequency,
	);
}

/**
 * Record a paid one-time Stripe gift from this site's donation form, and
 * thank the donor once.
 *
 * Three callers reach this, in any order and at the same moment: the
 * donor's return (npmp_maybe_finalize_stripe_donation()), the
 * checkout.session.completed webhook (npmp_stripe_webhook_dispatch()), and
 * Pro's older webhook address. log_donation() keeps one row per session id
 * under a lock, and only the call that wrote the row sends the thank-you
 * and adds the contact. A call that finds the row, waits for another
 * request's row, or takes the lock just after another request wrote the
 * row answers 'duplicate' and sends nothing. So the donor gets one row,
 * one receipt, and one run of Pro's donation automations however many of
 * those requests arrive.
 *
 * @param array $session Checkout Session, decoded from Stripe's JSON. The
 *                       caller vouches for it: a signed webhook event, or
 *                       Stripe's own API answer.
 * @param int   $paid_at When the donor paid, Unix time: the webhook event's
 *                       own time. 0 on the donor's return, which dates the
 *                       gift now.
 * @return string 'recorded' when this call wrote the row and thanked the
 *                donor. 'duplicate' when the gift was already on file or
 *                another request wrote it just now. 'skipped' when the
 *                session isn't a paid one-time gift from this form, so
 *                there's nothing to record. 'foreign' when another site
 *                on the same Stripe account created the session, so that
 *                site records the gift. 'failed' when the write failed
 *                and the caller should try again.
 */
function npmp_stripe_record_checkout_session( $session, $paid_at = 0 ) {
	if ( ! is_array( $session ) || ! class_exists( 'NPMP_Donation_Manager' ) ) {
		return 'skipped';
	}

	$session_id = isset( $session['id'] ) && is_string( $session['id'] ) ? $session['id'] : '';
	if ( ! preg_match( '/^cs_[A-Za-z0-9_]+$/', $session_id ) ) {
		return 'skipped';
	}

	// Only money Stripe actually took. A session can complete unpaid (a
	// delayed payment method) or with nothing to pay.
	if ( 'paid' !== ( $session['payment_status'] ?? '' ) ) {
		return 'skipped';
	}

	// Only sessions this form created. A Stripe account shared with a store
	// (WooCommerce and the like), or Pro's dues join form, has other paid
	// sessions, and those aren't one-time gifts from this form.
	if ( 'stripe' !== ( $session['metadata']['gateway'] ?? '' ) ) {
		return 'skipped';
	}

	// Only sessions this site created. Stripe sends every event on the
	// account to every endpoint, so two sites on one Stripe account each
	// get the other's gifts. Before this check, each recorded the other's
	// gifts, added the other's donors, and thanked them in its own name.
	if ( ! npmp_stripe_session_is_this_site( $session ) ) {
		return 'foreign';
	}

	// A one-time charge. Pro's webhook records each invoice of a
	// subscription.
	if ( 'payment' !== ( $session['mode'] ?? '' ) ) {
		return 'skipped';
	}

	$donations = NPMP_Donation_Manager::get_instance();
	if ( $donations->find_by_transaction_id( $session_id ) ) {
		return 'duplicate';
	}

	$gift = npmp_stripe_session_gift( $session );
	if ( ! $gift || $gift['amount'] <= 0 ) {
		return 'skipped';
	}

	// Stripe retries a delivery for about three days. Dating the gift when
	// the delivery got through put a December 31 gift in January's year.
	$paid_local = npmp_gift_paid_local( $paid_at );
	$row        = array(
		'email'          => $gift['email'],
		'name'           => $gift['name'],
		'amount'         => $gift['amount'],
		'frequency'      => $gift['frequency'],
		'gateway'        => 'stripe',
		'transaction_id' => $session_id,
		'currency'       => $gift['currency'],
	);
	if ( '' !== $paid_local ) {
		$row['created_at'] = $paid_local;
	}

	$created  = false;
	$recorded = $donations->log_donation( $row, $created );

	if ( ! $recorded ) {
		// Another request for this same session recorded the gift while
		// this one waited, and that request thanks the donor.
		return $donations->find_by_transaction_id( $session_id ) ? 'duplicate' : 'failed';
	}

	// Another request wrote the row between this call's first look and the
	// lock. That request thanks the donor.
	if ( ! $created ) {
		return 'duplicate';
	}

	npmp_send_thank_you_email(
		array(
			'email'     => $gift['email'],
			'name'      => $gift['name'],
			'amount'    => $gift['amount'],
			'currency'  => $gift['currency'],
			'frequency' => $gift['frequency'],
			'date'      => '' !== $paid_local ? wp_date( get_option( 'date_format' ), (int) $paid_at ) : date_i18n( get_option( 'date_format' ) ),
		)
	);

	npmp_add_donor_to_membership( $gift['email'], $gift['name'] );

	return 'recorded';
}

/**
 * A payment time in site time, the way log_donation() reads created_at.
 *
 * A time ahead of this server's clock answers '', so the gift gets today's
 * date. WordPress holds a post dated in the future as scheduled, and our
 * totals count only published gifts.
 *
 * @param mixed $paid_at Unix time, or 0 when the caller doesn't know it.
 * @return string Y-m-d H:i:s, or ''.
 */
function npmp_gift_paid_local( $paid_at ) {
	$paid_at = is_numeric( $paid_at ) ? (int) $paid_at : 0;
	return ( $paid_at > 0 && $paid_at <= time() ) ? (string) wp_date( 'Y-m-d H:i:s', $paid_at ) : '';
}

/* ==============================================================
 * Helper Functions
 * ============================================================= */

/**
 * Resolve the configured Stripe secret key for the current mode.
 *
 * Single source of truth for the free plugin (the AJAX session creator and
 * the success-return verifier both use it) instead of each call site reading
 * the two options itself.
 *
 * @return string Empty string when unconfigured.
 */
function npmp_stripe_secret_key() {
	$mode = get_option( 'npmp_stripe_mode', 'live' );
	return 'test' === $mode
		? get_option( 'npmp_stripe_test_secret_key', '' )
		: get_option( 'npmp_stripe_live_secret_key', '' );
}

/**
 * Debug-gated logger for the payment paths.
 *
 * These handlers are reachable by logged-out visitors, so unconditional
 * error_log() calls let anyone grow the server log and seed it with chosen
 * strings, and donor emails were being written to plaintext logs. Diagnostics
 * now only run when WP_DEBUG is on, and callers no longer pass PII.
 *
 * @param string $message Log message (no emails, names, or amounts).
 * @return void
 */
function npmp_payment_debug_log( $message ) {
	if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
		error_log( 'NPMP payments: ' . $message ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
	}
}

/**
 * Verify a PayPal order server-side before trusting a client-reported capture.
 *
 * The PayPal Smart Buttons flow captures in the browser and then reports the
 * result to our AJAX logger. Without this check, anyone holding the public
 * page nonce could report fake captures, creating donation records and
 * triggering thank-you emails with no payment. We confirm the order is
 * COMPLETED and covers the claimed amount. With no API credentials saved we
 * can't ask PayPal, so we refuse. The buttons stay hidden in that state
 * (npmp_drop_unverifiable_gateways()), so no donor pays through them.
 *
 * @param string     $order_id   PayPal order id from the client.
 * @param float      $amount     Claimed donation amount.
 * @param array|null $order_data Output. Set to PayPal's decoded order response when the
 *                                check passed. Left null when we refuse.
 * @return true|WP_Error True when verified. WP_Error when PayPal refuses or the order doesn't match.
 */
function npmp_paypal_verify_order( $order_id, $amount, &$order_data = null ) {
	$order_data = null;

	$mode      = get_option( 'npmp_paypal_mode', 'live' );
	$client_id = 'sandbox' === $mode ? get_option( 'npmp_paypal_sandbox_client_id', '' ) : get_option( 'npmp_paypal_live_client_id', '' );
	$secret    = 'sandbox' === $mode ? get_option( 'npmp_paypal_sandbox_secret', '' ) : get_option( 'npmp_paypal_live_secret', '' );

	if ( ! $client_id || ! npmp_paypal_api_secret_saved() ) {
		return new WP_Error( 'npmp_paypal_no_credentials', __( 'PayPal is not set up on this site, so we could not check the donation.', 'nonprofit-manager' ) );
	}

	$order_id = preg_replace( '/[^A-Za-z0-9\-_]/', '', (string) $order_id );
	if ( '' === $order_id ) {
		return new WP_Error( 'npmp_paypal_no_order', __( 'Missing PayPal order reference.', 'nonprofit-manager' ) );
	}

	$base = 'sandbox' === $mode ? 'https://api-m.sandbox.paypal.com' : 'https://api-m.paypal.com';

	$token_response = wp_remote_post(
		$base . '/v1/oauth2/token',
		array(
			'headers' => array(
				'Authorization' => 'Basic ' . base64_encode( $client_id . ':' . $secret ),
				'Content-Type'  => 'application/x-www-form-urlencoded',
			),
			'body'    => 'grant_type=client_credentials',
			'timeout' => 15,
		)
	);

	if ( is_wp_error( $token_response ) ) {
		return $token_response;
	}

	$token_body = json_decode( wp_remote_retrieve_body( $token_response ), true );
	if ( empty( $token_body['access_token'] ) ) {
		return new WP_Error( 'npmp_paypal_auth', __( 'Could not authenticate with PayPal to verify the donation.', 'nonprofit-manager' ) );
	}

	$order_response = wp_remote_get(
		$base . '/v2/checkout/orders/' . rawurlencode( $order_id ),
		array(
			'headers' => array(
				'Authorization' => 'Bearer ' . $token_body['access_token'],
				'Accept'        => 'application/json',
			),
			'timeout' => 15,
		)
	);

	if ( is_wp_error( $order_response ) ) {
		return $order_response;
	}

	$order = json_decode( wp_remote_retrieve_body( $order_response ), true );

	if ( empty( $order['status'] ) || 'COMPLETED' !== $order['status'] ) {
		return new WP_Error( 'npmp_paypal_not_completed', __( 'PayPal reports this donation as not completed.', 'nonprofit-manager' ) );
	}

	// Every form charges in the site currency. Without this, 100 JPY verified
	// as a $100 gift on a US-dollar site.
	$currency = isset( $order['purchase_units'][0]['amount']['currency_code'] ) ? strtoupper( (string) $order['purchase_units'][0]['amount']['currency_code'] ) : '';
	if ( strtoupper( (string) apply_filters( 'npmp_donation_currency', npmp_currency() ) ) !== $currency ) {
		return new WP_Error( 'npmp_paypal_currency_mismatch', __( 'The PayPal payment is in a different currency.', 'nonprofit-manager' ) );
	}

	$paid = isset( $order['purchase_units'][0]['amount']['value'] ) ? (float) $order['purchase_units'][0]['amount']['value'] : 0;
	if ( $paid + 0.001 < (float) $amount ) {
		return new WP_Error( 'npmp_paypal_amount_mismatch', __( 'The PayPal payment does not match the reported amount.', 'nonprofit-manager' ) );
	}

	// The money has to reach this organization. The Smart Buttons run in the
	// donor's browser with the site's public client id, so a crafted order can
	// name any payee, and a donation paid to someone else would otherwise
	// verify and be recorded (and receipted) here.
	$payee_check = npmp_paypal_payee_is_ours( $order, $base, $token_body['access_token'], $mode, $client_id );
	if ( is_wp_error( $payee_check ) ) {
		return $payee_check;
	}

	$order_data = $order;

	return true;
}

/**
 * Whether a PayPal order pays this site's own PayPal account.
 *
 * Checks the order's payee against, in order: the merchant id PayPal gives
 * orders this site's API credentials create (learned once per client id by
 * creating an order that is never approved, so nothing is charged), then the
 * PayPal email saved in Payment Settings.
 *
 * @param array  $order     Decoded PayPal order.
 * @param string $base      PayPal API base URL.
 * @param string $token     OAuth access token.
 * @param string $mode      live or sandbox.
 * @param string $client_id Client id in use.
 * @return true|WP_Error
 */
function npmp_paypal_payee_is_ours( $order, $base, $token, $mode, $client_id ) {
	$payee          = $order['purchase_units'][0]['payee'] ?? array();
	$payee_merchant = is_array( $payee ) ? (string) ( $payee['merchant_id'] ?? '' ) : '';
	$payee_email    = is_array( $payee ) ? strtolower( (string) ( $payee['email_address'] ?? '' ) ) : '';

	$own = npmp_paypal_own_merchant_id( $base, $token, $mode, $client_id );
	if ( '' !== $own && '' !== $payee_merchant ) {
		return hash_equals( $own, $payee_merchant )
			? true
			: new WP_Error( 'npmp_paypal_wrong_payee', __( 'This PayPal payment went to a different PayPal account.', 'nonprofit-manager' ) );
	}

	$own_email = strtolower( sanitize_email( (string) get_option( 'npmp_paypal_email', '' ) ) );
	if ( '' !== $own_email && '' !== $payee_email ) {
		return $own_email === $payee_email
			? true
			: new WP_Error( 'npmp_paypal_wrong_payee', __( 'This PayPal payment went to a different PayPal account.', 'nonprofit-manager' ) );
	}

	// Nothing to compare against (PayPal couldn't be asked and no email is
	// saved). Keep recording rather than lose a donation, as the no-secret
	// path does.
	return true;
}

/**
 * This site's PayPal merchant id, for the client id in use.
 *
 * PayPal fills in the payee on an order created with the site's own API
 * credentials, so creating one (never approved, expires unpaid) reveals the
 * merchant id with no charge. Cached per mode and client id, and retried at
 * most hourly when PayPal can't be reached.
 *
 * @param string $base      PayPal API base URL.
 * @param string $token     OAuth access token.
 * @param string $mode      live or sandbox.
 * @param string $client_id Client id in use.
 * @return string Merchant id, or '' when unknown.
 */
function npmp_paypal_own_merchant_id( $base, $token, $mode, $client_id ) {
	$option = 'npmp_paypal_merchant_' . md5( $mode . '|' . $client_id );
	$known  = (string) get_option( $option, '' );
	if ( '' !== $known ) {
		return $known;
	}
	if ( get_transient( $option . '_retry' ) ) {
		return '';
	}
	set_transient( $option . '_retry', 1, HOUR_IN_SECONDS );

	$response = wp_remote_post(
		$base . '/v2/checkout/orders',
		array(
			'headers' => array(
				'Authorization' => 'Bearer ' . $token,
				'Content-Type'  => 'application/json',
				'Prefer'        => 'return=representation',
			),
			'body'    => wp_json_encode(
				array(
					'intent'         => 'CAPTURE',
					'purchase_units' => array(
						array(
							'amount'      => array( 'currency_code' => npmp_currency(), 'value' => npmp_currency_api_amount( npmp_currency_min_donation(), npmp_currency() ) ),
							'description' => 'Nonprofit Manager account check (never charged)',
						),
					),
				)
			),
			'timeout' => 15,
		)
	);
	if ( is_wp_error( $response ) ) {
		return '';
	}
	$body     = json_decode( wp_remote_retrieve_body( $response ), true );
	$merchant = is_array( $body ) ? (string) ( $body['purchase_units'][0]['payee']['merchant_id'] ?? '' ) : '';
	if ( '' === $merchant || ! preg_match( '/^[A-Z0-9]{8,20}$/', $merchant ) ) {
		return '';
	}
	update_option( $option, $merchant, false );
	delete_transient( $option . '_retry' );
	return $merchant;
}

/**
 * Resolve the page a donation form was submitted from, so Stripe can send
 * the donor back there instead of the homepage. Only same-host URLs are
 * accepted. Never trusts an off-site value.
 *
 * @param string $raw_url Client-supplied page URL.
 * @return string Safe base URL for success/cancel redirects.
 */
function npmp_payment_return_base( $raw_url ) {
	$fallback = home_url( '/' );
	$raw_url  = esc_url_raw( (string) $raw_url );

	if ( ! $raw_url ) {
		return $fallback;
	}

	$home_host = wp_parse_url( home_url(), PHP_URL_HOST );
	$url_host  = wp_parse_url( $raw_url, PHP_URL_HOST );

	if ( ! $url_host || strtolower( (string) $url_host ) !== strtolower( (string) $home_host ) ) {
		return $fallback;
	}

	// Drop a #fragment. Stripe appends the status args after it otherwise
	// (/donate/#give?npmp_donation=success...), the browser never sends them,
	// and the donation is charged but never recorded.
	$hash = strpos( $raw_url, '#' );
	if ( false !== $hash ) {
		$raw_url = substr( $raw_url, 0, $hash );
	}

	// Strip any stale status args from a previous round trip.
	return remove_query_arg( array( 'npmp_donation', 'npmp_session_id' ), $raw_url );
}

/**
 * Get donation form options
 *
 * @return array
 */
function npmp_get_donation_form_options() {
	$defaults = npmp_donation_form_default_labels();
	$opts     = array(
		'title'      => get_option( 'npmp_donation_form_title', $defaults['title'] ),
		'intro'      => get_option( 'npmp_donation_form_intro', $defaults['intro'] ),
		'amount_lbl' => get_option( 'npmp_donation_amount_label', $defaults['amount_lbl'] ),
		'email_lbl'  => get_option( 'npmp_donation_email_label', $defaults['email_lbl'] ),
		'btn_lbl'    => get_option( 'npmp_donation_button_label', $defaults['btn_lbl'] ),
	);
	// A label saved empty on the Donation Settings screen left the form
	// with an unlabeled field and a blank button. Fall back to the default.
	foreach ( array( 'title', 'amount_lbl', 'email_lbl', 'btn_lbl' ) as $key ) {
		if ( '' === trim( (string) $opts[ $key ] ) ) {
			$opts[ $key ] = $defaults[ $key ];
		}
	}
	return $opts;
}

/**
 * The donation form's built-in labels, translated.
 *
 * @return array{title:string,intro:string,amount_lbl:string,email_lbl:string,btn_lbl:string}
 */
function npmp_donation_form_default_labels() {
	return array(
		'title'      => __( 'Support Our Mission', 'nonprofit-manager' ),
		'intro'      => __( 'Your gift supports our work.', 'nonprofit-manager' ),
		/* translators: %s: singular word for a donation, such as Donation or Contribution. */
		'amount_lbl' => sprintf( __( '%s Amount', 'nonprofit-manager' ), npmp_label( 'donation' ) ),
		'email_lbl'  => __( 'Your Email', 'nonprofit-manager' ),
		'btn_lbl'    => __( 'Donate Now', 'nonprofit-manager' ),
	);
}

/**
 * Get enabled donation frequencies for a specific gateway
 *
 * @param string $gateway Gateway type (paypal_api, stripe, etc.).
 * @return array
 */
function npmp_get_enabled_frequencies( $gateway = '' ) {
	$frequencies = array();

	// One-time is always enabled
	$frequencies['one_time'] = __( 'One-Time', 'nonprofit-manager' );

	// Pro-only recurring frequencies - gateway-specific
	if ( npmp_is_pro() && ! empty( $gateway ) ) {
		$prefix = '';

		// Only Stripe bills again. The PayPal API form captures one PayPal
		// order and nothing renews it, so a "Monthly" PayPal gift was charged
		// once and saved as monthly. PayPal stays one-time whatever the old
		// npmp_paypal_enable_* options hold (tests/test-paypal-one-time.php).
		if ( 'stripe' === $gateway ) {
			$prefix = 'npmp_stripe_enable_';
		}

		// If we have a valid gateway with frequency settings
		if ( ! empty( $prefix ) ) {
			if ( get_option( $prefix . 'weekly', 0 ) ) {
				$frequencies['weekly'] = __( 'Weekly', 'nonprofit-manager' );
			}
			if ( get_option( $prefix . 'monthly', 0 ) ) {
				$frequencies['monthly'] = __( 'Monthly', 'nonprofit-manager' );
			}
			if ( get_option( $prefix . 'quarterly', 0 ) ) {
				$frequencies['quarterly'] = __( 'Quarterly', 'nonprofit-manager' );
			}
			if ( get_option( $prefix . 'annual', 0 ) ) {
				$frequencies['annual'] = __( 'Annual', 'nonprofit-manager' );
			}
		}
	}

	return $frequencies;
}

/**
 * Check if multiple frequencies are enabled for a specific gateway
 *
 * @param string $gateway Gateway type (paypal_api, stripe, etc.).
 * @return bool
 */
function npmp_has_multiple_frequencies( $gateway = '' ) {
	return count( npmp_get_enabled_frequencies( $gateway ) ) > 1;
}

/**
 * Send thank you email to donor
 *
 * @param array $donation_data Donation information.
 * @return bool
 */
function npmp_send_thank_you_email( $donation_data ) {
	if ( ! npmp_is_pro() ) {
		return false;
	}

	if ( ! get_option( 'npmp_enable_thank_you_email', 1 ) ) {
		return false;
	}

	$donor_email = $donation_data['email'] ?? '';
	$donor_name  = $donation_data['name'] ?? '';
	$amount      = $donation_data['amount'] ?? 0;
	$currency    = npmp_resolve_currency( $donation_data['currency'] ?? null );
	$frequency   = $donation_data['frequency'] ?? 'one_time';
	$date        = $donation_data['date'] ?? date_i18n( get_option( 'date_format' ) );

	if ( empty( $donor_email ) ) {
		return false;
	}

	// Get email template
	$defaults = npmp_thank_you_defaults();
	$subject  = get_option( 'npmp_thank_you_subject', $defaults['subject'] );
	$message  = get_option( 'npmp_thank_you_message', $defaults['message'] );

	// Replace shortcodes
	$frequency_labels = array(
		'one_time'  => __( 'One-Time', 'nonprofit-manager' ),
		'weekly'    => __( 'Weekly', 'nonprofit-manager' ),
		'monthly'   => __( 'Monthly', 'nonprofit-manager' ),
		'quarterly' => __( 'Quarterly', 'nonprofit-manager' ),
		'annual'    => __( 'Annual', 'nonprofit-manager' ),
	);

	$replacements = array(
		'{donor_name}'         => $donor_name ?: $donor_email,
		'{donor_email}'        => $donor_email,
		// In the currency this gift was taken in, which may differ from the
		// current setting for a renewal of an older subscription.
		'{donation_amount}'    => npmp_format_amount( $amount, $currency ),
		'{donation_date}'      => $date,
		'{donation_frequency}' => $frequency_labels[ $frequency ] ?? $frequency,
		'{site_name}'          => get_bloginfo( 'name' ),
	);

	$subject = str_replace( array_keys( $replacements ), array_values( $replacements ), $subject );
	$message = str_replace( array_keys( $replacements ), array_values( $replacements ), $message );

	// Send email
	$headers = array( 'Content-Type: text/plain; charset=UTF-8' );
	return npmp_send_mail( $donor_email, $subject, $message, $headers );
}

/**
 * Add donor to membership list if not already a member
 *
 * @param string $email Donor email.
 * @param string $name  Donor name.
 * @return void
 */
function npmp_add_donor_to_membership( $email, $name = '' ) {
	// Check if Member Manager class exists
	if ( ! class_exists( 'NPMP_Member_Manager' ) ) {
		return;
	}

	$member_manager = NPMP_Member_Manager::get_instance();

	// Check if member already exists
	$existing_member = $member_manager->get_member_by_email( $email );

	if ( $existing_member ) {
		// Member exists, do nothing
		return;
	}

	// Get default membership level
	$default_level = get_option( 'npmp_default_membership_level', 'Subscriber' );

	// Add as new member
	$member_manager->add_member(
		array(
			'email'            => $email,
			'name'             => $name,
			'membership_level' => $default_level,
			'source'           => 'donation',
		)
	);
}

/**
 * Tell administrators the PayPal API secret is missing.
 *
 * With the PayPal API on and no secret saved for the mode in use, we hide its
 * buttons and refuse its gifts, so the owner has to hear about it. A site that
 * uses only the PayPal email button never sees this.
 */
function npmp_paypal_verification_admin_notice() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	// Payment Settings lists the same gap itself (npmp_payment_setup_gaps()),
	// after it saves, so a notice printed up here before the save would still
	// ask for a secret the owner just added.
	$screen = get_current_screen();
	if ( ! $screen || false !== strpos( (string) $screen->id, 'npmp_payment_settings' ) ) {
		return;
	}

	// The PayPal API form renders only with Pro active. A site that turned Pro
	// off takes no PayPal API gifts, so there is nothing to warn about.
	if ( ! npmp_is_pro() ) {
		return;
	}
	$enabled = get_option( 'npmp_enabled_payment_gateways', array() );
	if ( empty( $enabled ) ) {
		$enabled = array( get_option( 'npmp_payment_gateway', '' ) );
	}
	if ( ! is_array( $enabled ) || ! in_array( 'paypal_api', $enabled, true ) || npmp_paypal_api_secret_saved() ) {
		return;
	}

	printf(
		'<div class="notice notice-error"><p><strong>%1$s</strong> %2$s</p><p><a href="%3$s">%4$s</a></p></div>',
		esc_html__( 'Your PayPal API secret is missing.', 'nonprofit-manager' ),
		esc_html__( 'You turned on the PayPal API but haven\'t saved the secret key for the mode you picked, so we hid its buttons from donors. Add the secret key in Payment Settings to bring them back.', 'nonprofit-manager' ),
		esc_url( admin_url( 'admin.php?page=npmp_payment_settings' ) ),
		esc_html__( 'Open Payment Settings', 'nonprofit-manager' )
	);
}
add_action( 'admin_notices', 'npmp_paypal_verification_admin_notice' );

/**
 * Default thank-you email subject and message, translated.
 *
 * @return array{subject:string,message:string}
 */
function npmp_thank_you_defaults() {
	return array(
		'subject' => __( 'Thank You for Your Donation!', 'nonprofit-manager' ),
		/* translators: Keep the placeholders in braces as they are. */
		'message' => __( "Dear {donor_name},\n\nThank you for your generous donation of {donation_amount} on {donation_date}.\n\nYour support keeps our work going.\n\nBest regards,\n{site_name}", 'nonprofit-manager' ),
	);
}
