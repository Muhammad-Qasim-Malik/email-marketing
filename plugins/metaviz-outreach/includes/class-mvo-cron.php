<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WP-Cron scheduling and dispatch for all background processors.
 */
class MVO_Cron {

	const HOOK_MAIN  = 'mvo_cron_minute';   // sender + followups + verifier (every minute).
	const HOOK_WARM  = 'mvo_cron_warmup';   // peer-to-peer warm-up (every 5 min).
	const HOOK_IMAP  = 'mvo_cron_imap';     // reply/bounce poller (every 15 min).
	const HOOK_RESET = 'mvo_cron_reset';    // daily counter reset.

	/**
	 * Register cron handler hooks (called on every load).
	 */
	public static function init() {
		add_filter( 'cron_schedules', array( __CLASS__, 'add_schedules' ) );
		add_action( self::HOOK_MAIN, array( __CLASS__, 'run_minute' ) );
		add_action( self::HOOK_WARM, array( __CLASS__, 'run_warmup' ) );
		add_action( self::HOOK_IMAP, array( __CLASS__, 'run_imap' ) );
		add_action( self::HOOK_RESET, array( __CLASS__, 'run_reset' ) );
	}

	/**
	 * Add custom cron intervals.
	 *
	 * @param array $schedules Existing schedules.
	 * @return array
	 */
	public static function add_schedules( $schedules ) {
		$schedules['mvo_minute'] = array(
			'interval' => 60,
			'display'  => __( 'Every Minute (MVO)', 'metaviz-outreach' ),
		);
		$schedules['mvo_5min'] = array(
			'interval' => 300,
			'display'  => __( 'Every 5 Minutes (MVO)', 'metaviz-outreach' ),
		);
		$schedules['mvo_15min'] = array(
			'interval' => 900,
			'display'  => __( 'Every 15 Minutes (MVO)', 'metaviz-outreach' ),
		);
		return $schedules;
	}

	/**
	 * Schedule events on activation.
	 */
	public static function schedule_events() {
		if ( ! wp_next_scheduled( self::HOOK_MAIN ) ) {
			wp_schedule_event( time() + 60, 'mvo_minute', self::HOOK_MAIN );
		}
		if ( ! wp_next_scheduled( self::HOOK_WARM ) ) {
			wp_schedule_event( time() + 120, 'mvo_5min', self::HOOK_WARM );
		}
		if ( ! wp_next_scheduled( self::HOOK_IMAP ) ) {
			wp_schedule_event( time() + 180, 'mvo_15min', self::HOOK_IMAP );
		}
		if ( ! wp_next_scheduled( self::HOOK_RESET ) ) {
			wp_schedule_event( time() + 240, 'daily', self::HOOK_RESET );
		}
	}

	/**
	 * Clear events on deactivation.
	 */
	public static function clear_events() {
		foreach ( array( self::HOOK_MAIN, self::HOOK_WARM, self::HOOK_IMAP, self::HOOK_RESET ) as $hook ) {
			wp_clear_scheduled_hook( $hook );
		}
	}

	/**
	 * Every-minute processor: reset rollover check, send campaign + follow-up emails, verify a batch.
	 */
	public static function run_minute() {
		MVO_SMTP_Pool::maybe_rollover_day();
		MVO_Campaign::process_sending();
		MVO_Followups::process_due();
		MVO_Email_Verifier::process_batch();
	}

	/**
	 * Warm-up processor.
	 */
	public static function run_warmup() {
		if ( MVO_Settings::get( 'warmup_enabled' ) ) {
			MVO_Warmup_Engine::run();
		}
	}

	/**
	 * IMAP reply/bounce poller.
	 */
	public static function run_imap() {
		MVO_Warmup_Engine::poll_inboxes();
	}

	/**
	 * Daily counter reset.
	 */
	public static function run_reset() {
		MVO_SMTP_Pool::reset_daily_counters();
	}
}
