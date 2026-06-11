<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Peer-to-peer warm-up: pool accounts email each other, the receiver rescues the
 * mail from spam (via IMAP) and replies to a percentage, building reputation.
 */
class MVO_Warmup_Engine {

	/**
	 * Warm-up log table.
	 *
	 * @return string
	 */
	public static function log_table() {
		global $wpdb;
		return $wpdb->prefix . 'mvo_warmup_log';
	}

	/**
	 * Natural-looking warm-up subject lines.
	 *
	 * @return array
	 */
	protected static function subjects() {
		return array(
			'Quick update', 'Following up', 'Thoughts on this', 'Re: our chat',
			'Notes from today', 'A quick question', 'Plan for next week', 'Checking in',
			'Idea I had', 'Catching up', 'Project status', 'Some feedback',
		);
	}

	/**
	 * Natural-looking warm-up bodies.
	 *
	 * @return array
	 */
	protected static function bodies() {
		return array(
			"Hi,\n\nJust wanted to share a quick note and see how things are going on your end. Let me know if you have a few minutes this week.\n\nThanks!",
			"Hello,\n\nHope you're doing well. I was thinking about our last conversation and wanted to follow up with a couple of ideas.\n\nBest",
			"Hi there,\n\nThanks again for the time earlier. Looking forward to catching up soon — let me know what works for you.\n\nCheers",
			"Hey,\n\nQuick one — wanted to make sure you got my last note. Happy to jump on a short call whenever suits.\n\nTalk soon",
		);
	}

	/**
	 * One warm-up cycle: send a small batch, then process delivery/rescue/reply
	 * of previously sent warm-up mail.
	 */
	public static function run() {
		$accounts = MVO_SMTP_Pool::all();
		$active   = array_filter( $accounts, function( $a ) { return 'active' === $a->status && $a->warmup_enabled; } );
		$active   = array_values( $active );
		if ( count( $active ) < 2 ) {
			return; // need at least two warm-up mailboxes to talk to each other.
		}

		self::send_batch( $active );
		self::process_pending( $accounts );
	}

	/**
	 * Send a batch of warm-up emails between accounts (respecting warm-up caps).
	 *
	 * @param array $active Active warm-up accounts.
	 */
	protected static function send_batch( $active ) {
		$batch = max( 1, min( count( $active ), (int) MVO_Settings::get( 'batch_size', 5 ) ) );
		$subjects = self::subjects();
		$bodies   = self::bodies();

		for ( $i = 0; $i < $batch; $i++ ) {
			$sender = MVO_SMTP_Pool::pick_next_account( true );
			if ( ! $sender || empty( $sender->warmup_enabled ) ) {
				return;
			}
			// Pick a recipient that is a different active account.
			$candidates = array_filter( $active, function( $a ) use ( $sender ) { return $a->id != $sender->id && ! empty( $a->from_email ); } );
			$candidates = array_values( $candidates );
			if ( ! $candidates ) {
				return;
			}
			$recipient = $candidates[ ( $sender->id + $i ) % count( $candidates ) ];

			$token   = 'wu-' . wp_generate_password( 16, false );
			$subject = $subjects[ array_rand( $subjects ) ] . ' [' . $token . ']';
			$body    = $bodies[ array_rand( $bodies ) ];

			$ok = MVO_Mailer::send_with_account(
				$sender,
				$recipient->from_email,
				$subject,
				$body,
				array( 'X-MVO-Warmup: ' . $token )
			);
			if ( $ok ) {
				MVO_SMTP_Pool::record_send( $sender->id, true );
				self::log( $sender->id, $recipient->id, 'sent', $token );
			}
		}
	}

	/**
	 * Process previously-sent warm-up mail: rescue from spam + reply.
	 *
	 * @param array $accounts All accounts (decrypted), keyed by index.
	 */
	protected static function process_pending( $accounts ) {
		global $wpdb;
		$by_id = array();
		foreach ( $accounts as $a ) {
			$by_id[ $a->id ] = $a;
		}

		// Items sent at least 2 minutes ago and not yet processed.
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - 120 );
		$rows   = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM ' . self::log_table() . " WHERE status = 'sent' AND created_at <= %s ORDER BY id ASC LIMIT 20",
				$cutoff
			)
		);
		$reply_rate = (int) MVO_Settings::get( 'warmup_reply_rate', 30 );
		$rescue_on  = (int) MVO_Settings::get( 'warmup_spam_rescue', 1 );

		foreach ( $rows as $row ) {
			$recipient = isset( $by_id[ $row->to_account_id ] ) ? $by_id[ $row->to_account_id ] : null;
			$sender    = isset( $by_id[ $row->from_account_id ] ) ? $by_id[ $row->from_account_id ] : null;
			if ( ! $recipient ) {
				self::set_status( $row->id, 'received' );
				continue;
			}

			$status = 'received';
			if ( $rescue_on && MVO_IMAP::available() ) {
				$find = MVO_IMAP::find_and_rescue( $recipient, $row->token );
				if ( ! empty( $find['rescued'] ) ) {
					$status = 'rescued_from_spam';
				}
			}

			// Reply to a percentage to build a real conversation.
			if ( $sender && ! empty( $recipient->from_email ) && wp_rand( 1, 100 ) <= $reply_rate ) {
				MVO_Mailer::send_with_account(
					$recipient,
					$sender->from_email,
					'Re: warm-up [' . $row->token . ']',
					"Thanks for your note — sounds good, let's continue.\n\nBest",
					array( 'X-MVO-Warmup: ' . $row->token )
				);
				if ( ! empty( $recipient->warmup_enabled ) ) {
					MVO_SMTP_Pool::record_send( $recipient->id, true );
				}
				$status = 'replied';
			}

			self::set_status( $row->id, $status );
		}
	}

	/**
	 * IMAP poller: detect replies and bounces for ALL accounts, update contacts/queue.
	 */
	public static function poll_inboxes() {
		if ( ! MVO_IMAP::available() ) {
			return;
		}
		$accounts = MVO_SMTP_Pool::all();
		foreach ( $accounts as $account ) {
			if ( empty( $account->imap_host ) ) {
				continue;
			}
			MVO_IMAP::scan_replies_bounces(
				$account,
				function( $from_email, $subject ) {
					MVO_Campaign::mark_replied_by_email( $from_email );
				},
				function( $to_email, $subject ) {
					if ( $to_email ) {
						MVO_Campaign::mark_bounced_by_email( $to_email );
					}
				}
			);
		}
	}

	/**
	 * Insert a warm-up log row.
	 *
	 * @param int    $from   From account ID.
	 * @param int    $to     To account ID.
	 * @param string $status Status.
	 * @param string $token  Token.
	 */
	protected static function log( $from, $to, $status, $token ) {
		global $wpdb;
		$wpdb->insert(
			self::log_table(),
			array(
				'from_account_id' => (int) $from,
				'to_account_id'   => (int) $to,
				'status'          => $status,
				'token'           => $token,
				'created_at'      => current_time( 'mysql' ),
			)
		);
	}

	/**
	 * Update a warm-up log row's status.
	 *
	 * @param int    $id     Row ID.
	 * @param string $status New status.
	 */
	protected static function set_status( $id, $status ) {
		global $wpdb;
		$wpdb->update( self::log_table(), array( 'status' => $status ), array( 'id' => (int) $id ) );
	}

	/**
	 * Recent warm-up activity for the admin page.
	 *
	 * @param int $limit Rows.
	 * @return array
	 */
	public static function recent_activity( $limit = 50 ) {
		global $wpdb;
		return $wpdb->get_results(
			$wpdb->prepare( 'SELECT * FROM ' . self::log_table() . ' ORDER BY id DESC LIMIT %d', $limit )
		);
	}
}
