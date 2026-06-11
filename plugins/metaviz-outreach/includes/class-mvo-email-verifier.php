<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Email verification: syntax, MX, disposable/role detection, optional SMTP handshake.
 */
class MVO_Email_Verifier {

	/**
	 * A small built-in disposable-domain list. Extendable via filter.
	 *
	 * @return array
	 */
	protected static function disposable_domains() {
		$list = array(
			'mailinator.com', 'guerrillamail.com', '10minutemail.com', 'tempmail.com',
			'temp-mail.org', 'throwawaymail.com', 'yopmail.com', 'getnada.com',
			'trashmail.com', 'sharklasers.com', 'maildrop.cc', 'dispostable.com',
			'fakeinbox.com', 'mailnesia.com', 'mintemail.com', 'mohmal.com',
		);
		return apply_filters( 'mvo_disposable_domains', $list );
	}

	/**
	 * Role-based local parts to flag.
	 *
	 * @return array
	 */
	protected static function role_prefixes() {
		$list = array(
			'admin', 'info', 'support', 'sales', 'contact', 'help', 'office',
			'billing', 'webmaster', 'postmaster', 'noreply', 'no-reply', 'hello',
			'team', 'marketing', 'hr', 'jobs', 'careers',
		);
		return apply_filters( 'mvo_role_prefixes', $list );
	}

	/**
	 * Verify a single email address.
	 *
	 * @param string $email Email.
	 * @return array { status: valid|invalid|risky|catch_all, reason }
	 */
	public static function verify( $email ) {
		$email = trim( strtolower( $email ) );

		// 1. Syntax.
		if ( ! is_email( $email ) ) {
			return array( 'status' => 'invalid', 'reason' => 'syntax' );
		}
		$parts  = explode( '@', $email );
		$local  = $parts[0];
		$domain = $parts[1];

		// 2. Disposable.
		if ( in_array( $domain, self::disposable_domains(), true ) ) {
			return array( 'status' => 'invalid', 'reason' => 'disposable' );
		}

		// 3. MX record.
		$mx_hosts = array();
		if ( function_exists( 'getmxrr' ) && ! getmxrr( $domain, $mx_hosts ) ) {
			// No MX; fall back to A record check.
			if ( ! checkdnsrr( $domain, 'A' ) ) {
				return array( 'status' => 'invalid', 'reason' => 'no_mx' );
			}
		}

		// 4. Role-based -> risky (still deliverable, lower quality).
		$is_role = in_array( $local, self::role_prefixes(), true );

		// 5. Optional SMTP handshake.
		if ( MVO_Settings::get( 'verify_smtp_check' ) && $mx_hosts ) {
			$smtp = self::smtp_probe( $mx_hosts[0], $email );
			if ( 'invalid' === $smtp ) {
				return array( 'status' => 'invalid', 'reason' => 'mailbox' );
			}
			if ( 'catch_all' === $smtp ) {
				return array( 'status' => 'catch_all', 'reason' => 'catch_all' );
			}
		}

		if ( $is_role ) {
			return array( 'status' => 'risky', 'reason' => 'role' );
		}
		return array( 'status' => 'valid', 'reason' => 'ok' );
	}

	/**
	 * Lightweight SMTP RCPT probe. Many servers block this; best-effort only.
	 *
	 * @param string $mx_host MX hostname.
	 * @param string $email   Target email.
	 * @return string valid|invalid|catch_all|unknown
	 */
	protected static function smtp_probe( $mx_host, $email ) {
		$fp = @fsockopen( $mx_host, 25, $errno, $errstr, 8 );
		if ( ! $fp ) {
			return 'unknown';
		}
		stream_set_timeout( $fp, 8 );
		$read = function() use ( $fp ) {
			$data = '';
			while ( $line = fgets( $fp, 515 ) ) {
				$data .= $line;
				if ( isset( $line[3] ) && ' ' === $line[3] ) {
					break;
				}
			}
			return $data;
		};
		$send = function( $cmd ) use ( $fp, $read ) {
			fwrite( $fp, $cmd . "\r\n" );
			return $read();
		};

		$read(); // greeting.
		$helo_domain = wp_parse_url( home_url(), PHP_URL_HOST );
		$send( 'HELO ' . $helo_domain );
		$send( 'MAIL FROM: <verify@' . $helo_domain . '>' );
		$rcpt = $send( 'RCPT TO: <' . $email . '>' );
		// Probe a definitely-nonexistent address to detect catch-all.
		$random = 'mvo_' . substr( md5( $email . microtime() ), 0, 12 );
		$domain = substr( strrchr( $email, '@' ), 1 );
		$rcpt2  = $send( 'RCPT TO: <' . $random . '@' . $domain . '>' );
		$send( 'QUIT' );
		fclose( $fp );

		$ok_real = (bool) preg_match( '/^25\d/', $rcpt );
		$ok_fake = (bool) preg_match( '/^25\d/', $rcpt2 );

		if ( $ok_real && $ok_fake ) {
			return 'catch_all';
		}
		if ( $ok_real ) {
			return 'valid';
		}
		if ( preg_match( '/^5\d\d/', $rcpt ) ) {
			return 'invalid';
		}
		return 'unknown';
	}

	/**
	 * Verify a contact and persist the result.
	 *
	 * @param int $contact_id Contact ID.
	 * @return string Resulting status.
	 */
	public static function verify_contact( $contact_id ) {
		global $wpdb;
		$contact = MVO_Contacts::get( $contact_id );
		if ( ! $contact ) {
			return 'invalid';
		}
		$res = self::verify( $contact->email );
		$wpdb->update(
			MVO_Contacts::table(),
			array(
				'verification_status' => $res['status'],
				'verified_at'         => current_time( 'mysql' ),
			),
			array( 'id' => (int) $contact_id )
		);
		// Mark invalid addresses as bounced so they are suppressed.
		if ( 'invalid' === $res['status'] ) {
			MVO_Contacts::set_status( $contact_id, 'bounced' );
		}
		return $res['status'];
	}

	/**
	 * Cron batch: verify a chunk of unverified contacts.
	 *
	 * @param int $limit How many to process.
	 */
	public static function process_batch( $limit = 20 ) {
		global $wpdb;
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT id FROM ' . MVO_Contacts::table() .
				" WHERE verification_status = 'unverified' AND status = 'active' LIMIT %d",
				$limit
			)
		);
		foreach ( $ids as $id ) {
			self::verify_contact( (int) $id );
		}
	}

	/**
	 * Can this contact be sent to?
	 *
	 * @param object $contact Contact row.
	 * @return bool
	 */
	public static function is_sendable( $contact ) {
		if ( 'active' !== $contact->status ) {
			return false;
		}
		if ( 'invalid' === $contact->verification_status ) {
			return false;
		}
		if ( in_array( $contact->verification_status, array( 'risky', 'catch_all' ), true )
			&& ! MVO_Settings::get( 'send_risky' ) ) {
			return false;
		}
		return true;
	}
}
