<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Follow-up scheduler: turns due enrollments into pending queue rows.
 * The campaign sender then delivers them with the same rotation + timing.
 */
class MVO_Followups {

	/**
	 * Process enrollments whose next follow-up is due.
	 *
	 * @param int $limit Max enrollments to process per tick.
	 */
	public static function process_due( $limit = 50 ) {
		global $wpdb;
		$enroll = MVO_Campaign::enroll_table();
		$queue  = MVO_Campaign::queue_table();
		$now    = gmdate( 'Y-m-d H:i:s', time() );

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM ' . $enroll . " WHERE status = 'active' AND next_send_at IS NOT NULL AND next_send_at <= %s ORDER BY id ASC LIMIT %d",
				$now,
				$limit
			)
		);
		if ( ! $rows ) {
			return;
		}

		foreach ( $rows as $en ) {
			$contact = MVO_Contacts::get( $en->contact_id );
			if ( ! $contact || ! MVO_Email_Verifier::is_sendable( $contact ) ) {
				// Suppressed/unsubscribed/bounced — stop this enrollment.
				$wpdb->update( $enroll, array( 'status' => 'done', 'next_send_at' => null ), array( 'id' => (int) $en->id ) );
				continue;
			}

			$next_step = (int) $en->current_step + 1;
			$step      = MVO_Campaign::followup_steps( $en->campaign_id );
			$has_step  = false;
			foreach ( $step as $s ) {
				if ( (int) $s->step_no === $next_step ) {
					$has_step = true;
					break;
				}
			}
			if ( ! $has_step ) {
				$wpdb->update( $enroll, array( 'status' => 'done', 'next_send_at' => null ), array( 'id' => (int) $en->id ) );
				continue;
			}

			// Avoid duplicate pending rows for the same step.
			$exists = $wpdb->get_var(
				$wpdb->prepare(
					'SELECT id FROM ' . $queue . ' WHERE campaign_id = %d AND contact_id = %d AND step_no = %d',
					$en->campaign_id,
					$en->contact_id,
					$next_step
				)
			);
			if ( ! $exists ) {
				$wpdb->insert(
					$queue,
					array(
						'campaign_id'    => (int) $en->campaign_id,
						'contact_id'     => (int) $en->contact_id,
						'step_no'        => $next_step,
						'status'         => 'pending',
						'tracking_token' => MVO_Tracker::token(),
					)
				);
			}
			// Park the enrollment until the sender delivers this step (then it reschedules).
			$wpdb->update( $enroll, array( 'next_send_at' => null ), array( 'id' => (int) $en->id ) );
		}
	}
}
