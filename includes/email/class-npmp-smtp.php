<?php
/**
 * PHPMailer's SMTP client, plus a memory for refused recipients.
 *
 * When a server refuses a recipient, PHPMailer keeps the server's sentence and
 * drops its codes ("550 5.1.1"). The codes say whether the address or the mail
 * server is at fault, so we keep the whole answer. We also note whether the
 * server may have the message, since a lost answer after DATA can mean yes.
 *
 * Loaded from npmp_mail_watch_smtp(), after WordPress loads PHPMailer.
 *
 * @package NonprofitManager
 */

defined( 'ABSPATH' ) || exit;

/**
 * SMTP client that remembers the last refused recipient.
 */
class NPMP_SMTP extends PHPMailer\PHPMailer\SMTP {
	/**
	 * The server's answer, codes first, or '' when it refused nobody.
	 *
	 * @var string
	 */
	public $npmp_refused = '';

	/**
	 * Whether the server has the message, or may have it: we sent DATA and
	 * heard no clear refusal.
	 *
	 * @var bool
	 */
	public $npmp_maybe_taken = false;

	/**
	 * Forget the last message.
	 *
	 * @return void
	 */
	public function npmp_reset() {
		$this->npmp_refused     = '';
		$this->npmp_maybe_taken = false;
	}

	/**
	 * Open the connection. Pro shortens the wait while a backup server stands
	 * by.
	 *
	 * @param string $host    Host.
	 * @param int    $port    Port.
	 * @param int    $timeout Seconds to wait.
	 * @param array  $options Stream options.
	 * @return bool
	 */
	public function connect( $host, $port = null, $timeout = 30, $options = array() ) {
		/**
		 * Filter how many seconds our own email waits for the mail server to
		 * answer a new connection.
		 *
		 * @param int $timeout Seconds, PHPMailer's 300 by default.
		 */
		return parent::connect( $host, $port, (int) apply_filters( 'npmp_smtp_connect_timeout', $timeout ), $options );
	}

	/**
	 * Send the message.
	 *
	 * @param string $msg_data Headers and body.
	 * @return bool
	 */
	public function data( $msg_data ) {
		$this->npmp_maybe_taken = true;
		$taken                  = parent::data( $msg_data );
		if ( ! $taken && (int) ( $this->getError()['smtp_code'] ?? 0 ) >= 400 ) {
			$this->npmp_maybe_taken = false;
		}
		return $taken;
	}

	/**
	 * Name a recipient to the server.
	 *
	 * @param string $address Address.
	 * @param string $dsn     Delivery notice options.
	 * @return bool
	 */
	public function recipient( $address, $dsn = '' ) {
		$taken = parent::recipient( $address, $dsn );
		if ( ! $taken ) {
			$error              = $this->getError();
			$this->npmp_refused = trim( implode( ' ', array_filter( array( $error['smtp_code'] ?? '', $error['smtp_code_ex'] ?? '', $error['detail'] ?? '' ) ) ) );
		}
		return $taken;
	}
}
