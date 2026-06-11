<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Campaign CRUD, recipient queueing, and the cron sender (rotation + timing).
 */
class MVO_Campaign {

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'mvo_campaigns';
	}

	public static function queue_table() {
		global $wpdb;
		return $wpdb->prefix . 'mvo_queue';
	}

	public static function enroll_table() {
		global $wpdb;
		return $wpdb->prefix . 'mvo_enrollments';
	}

	/**
	 * Get a campaign.
	 *
	 * @param int $id Campaign ID.
	 * @return object|null
	 */
	public static function get( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE id = %d', $id ) );
	}

	/**
	 * List campaigns.
	 *
	 * @return array
	 */
	public static function all() {
		global $wpdb;
		return $wpdb->get_results( 'SELECT * FROM ' . self::table() . ' ORDER BY id DESC' );
	}

	/**
	 * Create a campaign.
	 *
	 * @param array $data { name, mode }
	 * @return int Campaign ID.
	 */
	public static function create( array $data ) {
		global $wpdb;
		$wpdb->insert(
			self::table(),
			array(
				'name'        => sanitize_text_field( $data['name'] ),
				'mode'        => isset( $data['mode'] ) ? sanitize_text_field( $data['mode'] ) : 'hybrid',
				'template_id' => ! empty( $data['template_id'] ) ? (int) $data['template_id'] : null,
				'status'      => 'draft',
				'created_at'  => current_time( 'mysql' ),
			)
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * Update a campaign's editable settings (name / mode / template).
	 * Does NOT rebuild the recipient queue — changes apply to pending sends.
	 *
	 * @param int   $id   Campaign ID.
	 * @param array $data { name, mode, template_id }.
	 */
	public static function update( $id, array $data ) {
		global $wpdb;
		$wpdb->update(
			self::table(),
			array(
				'name'        => sanitize_text_field( $data['name'] ),
				'mode'        => isset( $data['mode'] ) ? sanitize_text_field( $data['mode'] ) : 'hybrid',
				'template_id' => ! empty( $data['template_id'] ) ? (int) $data['template_id'] : null,
			),
			array( 'id' => (int) $id )
		);
	}

	/**
	 * Replace the follow-up step definitions for a campaign.
	 *
	 * @param int   $campaign_id Campaign ID.
	 * @param array $steps       Array of { delay_days, mode, template_id, subject_override }.
	 */
	public static function set_followup_steps( $campaign_id, array $steps ) {
		global $wpdb;
		$table = $wpdb->prefix . 'mvo_followup_steps';
		$wpdb->delete( $table, array( 'campaign_id' => (int) $campaign_id ) );
		$n = 0;
		foreach ( $steps as $step ) {
			if ( empty( $step['delay_days'] ) ) {
				continue;
			}
			$n++;
			$wpdb->insert(
				$table,
				array(
					'campaign_id'      => (int) $campaign_id,
					'step_no'          => $n,
					'delay_days'       => (int) $step['delay_days'],
					'mode'             => isset( $step['mode'] ) ? sanitize_text_field( $step['mode'] ) : 'inherit',
					'template_id'      => ! empty( $step['template_id'] ) ? (int) $step['template_id'] : null,
					'subject_override' => isset( $step['subject_override'] ) ? sanitize_text_field( $step['subject_override'] ) : '',
				)
			);
		}
	}

	/**
	 * Get follow-up steps for a campaign ordered by step number.
	 *
	 * @param int $campaign_id Campaign ID.
	 * @return array
	 */
	public static function followup_steps( $campaign_id ) {
		global $wpdb;
		$table = $wpdb->prefix . 'mvo_followup_steps';
		return $wpdb->get_results(
			$wpdb->prepare( 'SELECT * FROM ' . $table . ' WHERE campaign_id = %d ORDER BY step_no ASC', $campaign_id )
		);
	}

	/**
	 * Build the recipient queue + enrollments for a campaign, then mark it running.
	 *
	 * @param int   $campaign_id Campaign ID.
	 * @param array $filters     Contact filters { status, industry }.
	 * @return int Number of recipients queued.
	 */
	public static function start( $campaign_id, array $filters = array() ) {
		global $wpdb;
		$filters['status'] = isset( $filters['status'] ) && $filters['status'] ? $filters['status'] : 'active';
		$filters['limit']  = 100000;
		$contacts          = MVO_Contacts::query( $filters );

		$queued = 0;
		foreach ( $contacts as $contact ) {
			if ( ! MVO_Email_Verifier::is_sendable( $contact ) ) {
				continue;
			}
			// Skip if already queued for this campaign.
			$exists = $wpdb->get_var(
				$wpdb->prepare(
					'SELECT id FROM ' . self::queue_table() . ' WHERE campaign_id = %d AND contact_id = %d AND step_no = 0',
					$campaign_id,
					$contact->id
				)
			);
			if ( $exists ) {
				continue;
			}
			$wpdb->insert(
				self::queue_table(),
				array(
					'campaign_id'    => (int) $campaign_id,
					'contact_id'     => (int) $contact->id,
					'step_no'        => 0,
					'status'         => 'pending',
					'tracking_token' => MVO_Tracker::token(),
				)
			);
			// Enrollment for follow-up tracking.
			$wpdb->insert(
				self::enroll_table(),
				array(
					'campaign_id'  => (int) $campaign_id,
					'contact_id'   => (int) $contact->id,
					'current_step' => 0,
					'next_send_at' => null,
					'status'       => 'active',
				)
			);
			$queued++;
		}

		$wpdb->update(
			self::table(),
			array( 'status' => 'running', 'total' => $queued ),
			array( 'id' => (int) $campaign_id )
		);
		return $queued;
	}

	/**
	 * Delete a campaign and all its queue rows, enrollments and follow-up steps.
	 *
	 * @param int $id Campaign ID.
	 */
	public static function delete( $id ) {
		global $wpdb;
		$id = (int) $id;
		$wpdb->delete( self::queue_table(), array( 'campaign_id' => $id ) );
		$wpdb->delete( self::enroll_table(), array( 'campaign_id' => $id ) );
		$wpdb->delete( $wpdb->prefix . 'mvo_followup_steps', array( 'campaign_id' => $id ) );
		$wpdb->delete( self::table(), array( 'id' => $id ) );
	}

	/**
	 * Pause or resume a campaign.
	 *
	 * @param int    $campaign_id Campaign ID.
	 * @param string $status      'paused' | 'running'.
	 */
	public static function set_status( $campaign_id, $status ) {
		global $wpdb;
		$wpdb->update( self::table(), array( 'status' => $status ), array( 'id' => (int) $campaign_id ) );
	}

	/**
	 * The cron sender: send pending queue rows from running campaigns,
	 * respecting per-account daily caps, rotation and the inter-send delay.
	 */
	public static function process_sending() {
		global $wpdb;

		$delay = (int) MVO_Settings::get( 'send_delay_seconds', 60 );
		$batch = max( 1, (int) MVO_Settings::get( 'batch_size', 5 ) );

		// Pending rows from running campaigns.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT q.* FROM ' . self::queue_table() . ' q
				 JOIN ' . self::table() . " c ON c.id = q.campaign_id
				 WHERE q.status = 'pending' AND c.status = 'running'
				 ORDER BY q.id ASC LIMIT %d",
				$batch
			)
		);
		if ( ! $rows ) {
			return;
		}

		foreach ( $rows as $row ) {
			// Inter-send timing gate.
			$last = (int) get_option( 'mvo_last_send_ts', 0 );
			$now  = time();
			$wait = $delay;
			if ( MVO_Settings::get( 'send_randomize' ) ) {
				$wait = (int) round( $delay * ( wp_rand( 80, 120 ) / 100 ) );
			}
			if ( $now - $last < $wait ) {
				break; // not time yet; try again next tick.
			}

			$contact = MVO_Contacts::get( $row->contact_id );
			if ( ! $contact ) {
				self::mark_queue( $row->id, 'skipped', null, '', '', 'not_sendable' );
				continue;
			}
			// Optional: verify right before sending (fits the throttled cadence).
			if ( MVO_Settings::get( 'verify_before_send' ) && 'unverified' === $contact->verification_status ) {
				MVO_Email_Verifier::verify_contact( $contact->id );
				$contact = MVO_Contacts::get( $row->contact_id ); // reload with fresh status.
			}
			if ( ! MVO_Email_Verifier::is_sendable( $contact ) ) {
				self::mark_queue( $row->id, 'skipped', null, '', '', 'not_sendable' );
				continue;
			}

			$campaign = self::get( $row->campaign_id );
			$step_cfg = array();
			if ( $row->step_no > 0 ) {
				$step_cfg = self::step_config( $row->campaign_id, $row->step_no );
			} elseif ( $campaign && ! empty( $campaign->template_id ) ) {
				// Initial email: use the campaign's chosen template.
				$step_cfg = array( 'template_id' => (int) $campaign->template_id );
			}

			$email = MVO_Email_Generator::generate( $contact, $campaign ? $campaign->mode : '', $step_cfg );

			$send = MVO_Mailer::send_campaign_email( $row, $contact, $email['subject'], $email['body'] );
			if ( $send['sent'] ) {
				self::mark_queue( $row->id, 'sent', $send['account_id'], $email['subject'], $email['body'], '' );
				$wpdb->query( $wpdb->prepare( 'UPDATE ' . self::table() . ' SET sent = sent + 1 WHERE id = %d', $row->campaign_id ) );
				update_option( 'mvo_last_send_ts', time(), false );
				// Schedule the first follow-up after the initial send.
				if ( 0 === (int) $row->step_no ) {
					self::schedule_first_followup( $row->campaign_id, $row->contact_id );
				} else {
					self::advance_enrollment( $row->campaign_id, $row->contact_id, (int) $row->step_no );
				}
			} else {
				if ( 'no_eligible_smtp' === $send['error'] ) {
					// All accounts capped; stop this tick and retry later.
					break;
				}
				self::mark_queue( $row->id, 'failed', $send['account_id'], $email['subject'], $email['body'], $send['error'] );
				$wpdb->query( $wpdb->prepare( 'UPDATE ' . self::table() . ' SET failed = failed + 1 WHERE id = %d', $row->campaign_id ) );
			}
		}

		self::maybe_complete_campaigns();
	}

	/**
	 * Update a queue row after a send attempt.
	 */
	protected static function mark_queue( $id, $status, $account_id, $subject, $body, $error ) {
		global $wpdb;
		$wpdb->update(
			self::queue_table(),
			array(
				'status'          => $status,
				'smtp_account_id' => $account_id,
				'subject'         => $subject,
				'body'            => $body,
				'error'           => $error,
				'sent_at'         => 'sent' === $status ? current_time( 'mysql' ) : null,
			),
			array( 'id' => (int) $id )
		);
	}

	/**
	 * Get a follow-up step config as an array.
	 *
	 * @param int $campaign_id Campaign ID.
	 * @param int $step_no     Step number.
	 * @return array
	 */
	protected static function step_config( $campaign_id, $step_no ) {
		global $wpdb;
		$table = $wpdb->prefix . 'mvo_followup_steps';
		$row   = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM ' . $table . ' WHERE campaign_id = %d AND step_no = %d', $campaign_id, $step_no ),
			ARRAY_A
		);
		return $row ? $row : array();
	}

	/**
	 * After the initial send, schedule follow-up step 1 (if any).
	 */
	protected static function schedule_first_followup( $campaign_id, $contact_id ) {
		$steps = self::followup_steps( $campaign_id );
		if ( ! $steps ) {
			self::set_enrollment( $campaign_id, $contact_id, 0, null, 'done' );
			return;
		}
		$first = $steps[0];
		$when  = gmdate( 'Y-m-d H:i:s', time() + ( (int) $first->delay_days * DAY_IN_SECONDS ) );
		self::set_enrollment( $campaign_id, $contact_id, 0, $when, 'active' );
	}

	/**
	 * After a follow-up step is sent, schedule the next (or finish).
	 */
	protected static function advance_enrollment( $campaign_id, $contact_id, $sent_step ) {
		$steps = self::followup_steps( $campaign_id );
		$next  = null;
		foreach ( $steps as $s ) {
			if ( (int) $s->step_no === $sent_step + 1 ) {
				$next = $s;
				break;
			}
		}
		if ( $next ) {
			$when = gmdate( 'Y-m-d H:i:s', time() + ( (int) $next->delay_days * DAY_IN_SECONDS ) );
			self::set_enrollment( $campaign_id, $contact_id, $sent_step, $when, 'active' );
		} else {
			self::set_enrollment( $campaign_id, $contact_id, $sent_step, null, 'done' );
		}
	}

	/**
	 * Upsert enrollment row fields.
	 */
	protected static function set_enrollment( $campaign_id, $contact_id, $current_step, $next_send_at, $status ) {
		global $wpdb;
		$wpdb->update(
			self::enroll_table(),
			array(
				'current_step' => (int) $current_step,
				'next_send_at' => $next_send_at,
				'status'       => $status,
			),
			array( 'campaign_id' => (int) $campaign_id, 'contact_id' => (int) $contact_id )
		);
	}

	/**
	 * Mark campaigns done when no pending queue rows and no active enrollments remain.
	 */
	protected static function maybe_complete_campaigns() {
		global $wpdb;
		$running = $wpdb->get_col( "SELECT id FROM " . self::table() . " WHERE status = 'running'" );
		foreach ( $running as $cid ) {
			$pending = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . self::queue_table() . " WHERE campaign_id = %d AND status = 'pending'", $cid ) );
			$active  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . self::enroll_table() . " WHERE campaign_id = %d AND status = 'active'", $cid ) );
			if ( 0 === $pending && 0 === $active ) {
				$wpdb->update( self::table(), array( 'status' => 'done' ), array( 'id' => (int) $cid ) );
			}
		}
	}

	/**
	 * Mark a contact (and its enrollments) as replied, stopping follow-ups.
	 *
	 * @param string $email Reply sender email.
	 */
	public static function mark_replied_by_email( $email ) {
		global $wpdb;
		$contact = MVO_Contacts::get_by_email( strtolower( $email ) );
		if ( ! $contact ) {
			return;
		}
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . self::queue_table() . ' SET replied = 1 WHERE contact_id = %d', $contact->id ) );
		self::stop_enrollments_for_contact( $contact->id, 'replied' );
	}

	/**
	 * Mark a contact as bounced, suppress, and stop follow-ups.
	 *
	 * @param string $email Bounced recipient email.
	 */
	public static function mark_bounced_by_email( $email ) {
		global $wpdb;
		$contact = MVO_Contacts::get_by_email( strtolower( $email ) );
		if ( ! $contact ) {
			return;
		}
		MVO_Contacts::set_status( $contact->id, 'bounced' );
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . self::queue_table() . ' SET bounced = 1 WHERE contact_id = %d', $contact->id ) );
		self::stop_enrollments_for_contact( $contact->id, 'bounced' );
	}

	/**
	 * Stop all active enrollments for a contact.
	 *
	 * @param int    $contact_id Contact ID.
	 * @param string $status     Terminal status.
	 */
	public static function stop_enrollments_for_contact( $contact_id, $status ) {
		global $wpdb;
		$wpdb->update(
			self::enroll_table(),
			array( 'status' => $status, 'next_send_at' => null ),
			array( 'contact_id' => (int) $contact_id, 'status' => 'active' )
		);
	}

	/**
	 * Aggregate stats for a campaign (for the Reports page).
	 *
	 * @param int $campaign_id Campaign ID.
	 * @return array
	 */
	public static function stats( $campaign_id ) {
		global $wpdb;
		$q = self::queue_table();
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT
					COUNT(*) AS total,
					SUM(status='sent') AS sent,
					SUM(status='failed') AS failed,
					SUM(status='skipped') AS skipped,
					SUM(opened=1) AS opened,
					SUM(clicked=1) AS clicked,
					SUM(replied=1) AS replied,
					SUM(bounced=1) AS bounced
				 FROM $q WHERE campaign_id = %d",
				$campaign_id
			),
			ARRAY_A
		);
		return $row ? $row : array();
	}

	/**
	 * Per-recipient rows for a campaign (Reports drill-down).
	 *
	 * @param int $campaign_id Campaign ID.
	 * @return array
	 */
	public static function recipients( $campaign_id ) {
		global $wpdb;
		$q = self::queue_table();
		$c = $wpdb->prefix . 'mvo_contacts';
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT q.*, ct.email, ct.name, ct.company
				 FROM $q q JOIN $c ct ON ct.id = q.contact_id
				 WHERE q.campaign_id = %d ORDER BY q.id DESC LIMIT 500",
				$campaign_id
			)
		);
	}
}
