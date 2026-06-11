<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sends mail via wp_mail(), injecting per-send SMTP credentials from the pool.
 */
class MVO_Mailer {

	/**
	 * The account whose SMTP settings should be used for the current send.
	 *
	 * @var object|null
	 */
	protected static $current = null;

	/**
	 * Configure PHPMailer for the current account (hooked to phpmailer_init).
	 *
	 * @param PHPMailer\PHPMailer\PHPMailer $phpmailer PHPMailer instance.
	 */
	public static function configure_phpmailer( $phpmailer ) {
		$account = self::$current;
		if ( ! $account ) {
			return;
		}
		$phpmailer->isSMTP();
		$phpmailer->Host       = $account->host;
		$phpmailer->Port       = (int) $account->port;
		$phpmailer->SMTPAuth   = true;
		$phpmailer->Username   = $account->username;
		$phpmailer->Password   = $account->password;
		if ( 'ssl' === $account->encryption ) {
			$phpmailer->SMTPSecure = 'ssl';
		} elseif ( 'tls' === $account->encryption ) {
			$phpmailer->SMTPSecure = 'tls';
		} else {
			$phpmailer->SMTPSecure  = '';
			$phpmailer->SMTPAutoTLS = false;
		}
		if ( $account->from_email ) {
			$phpmailer->setFrom( $account->from_email, $account->from_name ? $account->from_name : '' );
		}
		$reply = MVO_Settings::get( 'reply_to' );
		if ( $reply ) {
			$phpmailer->clearReplyTos();
			$phpmailer->addReplyTo( $reply );
		}
	}

	/**
	 * Low-level send using a specific account.
	 *
	 * @param object $account Decrypted account row.
	 * @param string $to      Recipient.
	 * @param string $subject Subject.
	 * @param string $body    HTML body.
	 * @param array  $headers Extra headers.
	 * @return bool
	 */
	public static function send_with_account( $account, $to, $subject, $body, $headers = array() ) {
		self::$current = $account;
		$default_headers = array( 'Content-Type: text/html; charset=UTF-8' );
		$headers = array_merge( $default_headers, $headers );
		$sent    = wp_mail( $to, $subject, $body, $headers );
		self::$current = null;
		return (bool) $sent;
	}

	/**
	 * Send a campaign email: pick an account via rotation, inject tracking,
	 * respect the inter-send delay, then send.
	 *
	 * @param object $queue_row Queue row (must have id, tracking_token, contact).
	 * @param object $contact   Contact row.
	 * @param string $subject   Subject.
	 * @param string $body      Plain/HTML body.
	 * @return array { sent: bool, account_id: int|null, error: string }
	 */
	public static function send_campaign_email( $queue_row, $contact, $subject, $body ) {
		$account = MVO_SMTP_Pool::pick_next_account( false );
		if ( ! $account ) {
			return array( 'sent' => false, 'account_id' => null, 'error' => 'no_eligible_smtp' );
		}

		// Build the HTML body with tracking + unsubscribe footer.
		$html = self::build_html_body( $body, $queue_row, $contact, $account );

		$ok = self::send_with_account( $account, $contact->email, $subject, $html, array(
			'List-Unsubscribe: <' . MVO_Unsubscribe::link( $contact ) . '>',
		) );

		if ( $ok ) {
			MVO_SMTP_Pool::record_send( $account->id, false );
			return array( 'sent' => true, 'account_id' => (int) $account->id, 'error' => '' );
		}
		return array( 'sent' => false, 'account_id' => (int) $account->id, 'error' => 'smtp_send_failed' );
	}

	/**
	 * Wrap a plain/HTML body with tracking pixel, click-tracked links and footer.
	 *
	 * @param string $body      Body text.
	 * @param object $queue_row Queue row.
	 * @param object $contact   Contact.
	 * @param object $account   Sending account.
	 * @return string
	 */
	protected static function build_html_body( $body, $queue_row, $contact, $account ) {
		// Convert plain text to HTML if it has no tags.
		if ( $body === wp_strip_all_tags( $body ) ) {
			$body = wpautop( esc_html( $body ) );
		}
		$body = MVO_Tracker::rewrite_links( $body, $queue_row->tracking_token );
		$pixel = MVO_Tracker::pixel( $queue_row->tracking_token );
		$footer = '<p style="font-size:11px;color:#999;margin-top:24px;">'
			. esc_html__( 'If you prefer not to receive these emails, ', 'metaviz-outreach' )
			. '<a href="' . esc_url( MVO_Unsubscribe::link( $contact ) ) . '">' . esc_html__( 'unsubscribe here', 'metaviz-outreach' ) . '</a>.</p>';
		return $body . $footer . $pixel;
	}
}
