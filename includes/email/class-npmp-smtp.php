<?php
/**
 * PHPMailer's SMTP client, plus a memory for refused recipients.
 *
 * When a server refuses a recipient, PHPMailer keeps the server's sentence and
 * drops its codes ("550 5.1.1"). The codes say whether the address or the mail
 * server is at fault, so we keep the whole answer. We change nothing else.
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
