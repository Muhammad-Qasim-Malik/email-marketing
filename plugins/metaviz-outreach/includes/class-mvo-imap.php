<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * IMAP helper used by warm-up + reply/bounce detection.
 *
 * Backed by the pure-PHP {@see MVO_IMAP_Client} (sockets + TLS), so it works
 * WITHOUT the PHP `imap` C extension — only `openssl` is required.
 */
class MVO_IMAP {

	/**
	 * Whether IMAP support is available on this server.
	 *
	 * @return bool
	 */
	public static function available() {
		return MVO_IMAP_Client::supported();
	}

	/**
	 * Open a logged-in client for an account.
	 *
	 * @param object $account Decrypted account row.
	 * @return MVO_IMAP_Client|null
	 */
	protected static function open( $account ) {
		if ( ! self::available() || empty( $account->imap_host ) ) {
			return null;
		}
		$user   = $account->imap_username ? $account->imap_username : $account->username;
		$pass   = $account->imap_password ? $account->imap_password : $account->password;
		$enc    = $account->imap_encryption ? $account->imap_encryption : 'ssl';
		$client = new MVO_IMAP_Client();
		if ( ! $client->connect( $account->imap_host, (int) $account->imap_port, $enc, $user, $pass ) ) {
			return null;
		}
		return $client;
	}

	/**
	 * Test SMTP + IMAP connectivity for an account.
	 *
	 * @param object $account Decrypted account row.
	 * @return array { smtp: bool, imap: bool, message: string }
	 */
	public static function test_connection( $account ) {
		$out = array( 'smtp' => false, 'imap' => false, 'message' => '' );

		// SMTP test via PHPMailer.
		try {
			if ( ! class_exists( 'PHPMailer\\PHPMailer\\PHPMailer' ) ) {
				require_once ABSPATH . WPINC . '/PHPMailer/PHPMailer.php';
				require_once ABSPATH . WPINC . '/PHPMailer/SMTP.php';
				require_once ABSPATH . WPINC . '/PHPMailer/Exception.php';
			}
			$mail = new PHPMailer\PHPMailer\PHPMailer( true );
			$mail->isSMTP();
			$mail->Host     = $account->host;
			$mail->Port     = (int) $account->port;
			$mail->SMTPAuth = true;
			$mail->Username = $account->username;
			$mail->Password = $account->password;
			if ( 'ssl' === $account->encryption ) {
				$mail->SMTPSecure = 'ssl';
			} elseif ( 'tls' === $account->encryption ) {
				$mail->SMTPSecure = 'tls';
			}
			$mail->Timeout = 10;
			$out['smtp']   = (bool) $mail->smtpConnect();
			$mail->smtpClose();
		} catch ( \Exception $e ) {
			$out['message'] .= 'SMTP: ' . $e->getMessage() . ' ';
		}

		// IMAP test (pure-PHP client).
		if ( empty( $account->imap_host ) ) {
			$out['message'] .= 'IMAP: no host configured.';
		} else {
			$client = self::open( $account );
			if ( $client && $client->select( 'INBOX' ) ) {
				$out['imap'] = true;
				$client->close();
			} else {
				$err = $client ? $client->last_error() : 'connection/login failed';
				if ( $client ) {
					$client->close();
				}
				$out['message'] .= 'IMAP: ' . ( $err ? $err : 'INBOX select failed' );
			}
		}
		return $out;
	}

	/**
	 * Find warm-up mail by subject token, rescue from spam to inbox, mark seen.
	 *
	 * @param object $account Decrypted account row.
	 * @param string $token   Token expected in the subject.
	 * @return array { found, rescued, message_uids }
	 */
	public static function find_and_rescue( $account, $token ) {
		$res    = array( 'found' => 0, 'rescued' => 0, 'message_uids' => array() );
		$client = self::open( $account );
		if ( ! $client ) {
			return $res;
		}
		$spam_folders = array( 'INBOX.Spam', 'INBOX.Junk', 'Spam', 'Junk', 'Junk E-mail', '[Gmail]/Spam' );

		foreach ( $spam_folders as $folder ) {
			if ( ! $client->select( $folder ) ) {
				continue;
			}
			foreach ( $client->search_subject( $token ) as $uid ) {
				$res['found']++;
				$res['rescued']++;
				$client->add_flags( $uid, '\\Seen \\Flagged' );
				$client->move( $uid, 'INBOX' );
			}
		}

		if ( $client->select( 'INBOX' ) ) {
			foreach ( $client->search_subject( $token ) as $uid ) {
				$res['found']++;
				$res['message_uids'][] = $uid;
				$client->add_flags( $uid, '\\Seen \\Flagged' );
			}
		}
		$client->close();
		return $res;
	}

	/**
	 * Scan INBOX for replies and bounces; invoke callbacks per matched message.
	 *
	 * @param object   $account   Decrypted account row.
	 * @param callable $on_reply  function( $from_email, $subject ).
	 * @param callable $on_bounce function( $to_email, $subject ).
	 * @param int      $limit     Max recent unseen messages to scan.
	 */
	public static function scan_replies_bounces( $account, $on_reply, $on_bounce, $limit = 30 ) {
		$client = self::open( $account );
		if ( ! $client || ! $client->select( 'INBOX' ) ) {
			if ( $client ) {
				$client->close();
			}
			return;
		}
		$uids = $client->search_unseen();
		$uids = array_slice( array_reverse( $uids ), 0, $limit );
		foreach ( $uids as $uid ) {
			$h       = $client->fetch_from_subject( $uid );
			$subject = $h['subject'];
			$from    = $h['from'];
			// Skip our own warm-up chatter.
			if ( false !== stripos( $subject, 'warm-up [' ) || false !== stripos( $subject, '[wu-' ) ) {
				$client->add_flags( $uid, '\\Seen' );
				continue;
			}
			if ( self::looks_like_bounce( $from, $subject ) ) {
				$body   = $client->fetch_body( $uid );
				$failed = self::extract_failed_recipient( $body );
				call_user_func( $on_bounce, $failed, $subject );
			} elseif ( $from ) {
				call_user_func( $on_reply, $from, $subject );
			}
			$client->add_flags( $uid, '\\Seen' );
		}
		$client->close();
	}

	/**
	 * Heuristic for bounce / delivery-failure messages.
	 *
	 * @param string $from    From address.
	 * @param string $subject Subject.
	 * @return bool
	 */
	protected static function looks_like_bounce( $from, $subject ) {
		$from    = strtolower( $from );
		$subject = strtolower( $subject );
		foreach ( array( 'mailer-daemon', 'postmaster', 'mail-daemon' ) as $h ) {
			if ( false !== strpos( $from, $h ) ) {
				return true;
			}
		}
		foreach ( array( 'delivery status notification', 'undeliverable', 'returned mail', 'delivery failure', 'failure notice', 'mail delivery failed' ) as $h ) {
			if ( false !== strpos( $subject, $h ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Pull the failed recipient address from a bounce body.
	 *
	 * @param string $body Message body.
	 * @return string
	 */
	protected static function extract_failed_recipient( $body ) {
		if ( preg_match( '/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', (string) $body, $m ) ) {
			return strtolower( $m[0] );
		}
		return '';
	}
}
