<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Central settings store. Single option array `mvo_settings`.
 */
class MVO_Settings {

	const OPTION = 'mvo_settings';

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			// Generation.
			'generation_mode'  => 'hybrid', // ai | template | hybrid.
			'ai_enabled'       => 0,
			'ai_provider'      => 'openai', // openai | anthropic.
			'openai_api_key'   => '',
			'openai_model'     => 'gpt-4o-mini',
			'anthropic_api_key' => '',
			'anthropic_model'  => 'claude-haiku-4-5', // cost-friendly default for bulk; claude-opus-4-8 available.

			// Sender identity / template variables.
			'sender_name'      => '',
			'sender_company'   => 'Metaviz',
			'reply_to'         => '',

			// Sending behaviour.
			'send_delay_seconds' => 60,   // ~1 minute between emails.
			'send_randomize'     => 1,    // jitter the delay.
			'default_daily_cap'  => 25,
			'batch_size'         => 5,    // max emails processed per cron tick.

			// Verification.
			'verify_on_import'   => 1,
			'verify_before_send' => 0,    // verify each unverified contact right before sending.
			'verify_smtp_check'  => 0,    // RCPT TO handshake (slow / can be blocked).
			'send_risky'         => 0,    // send to risky/catch_all addresses?

			// Warm-up.
			'warmup_enabled'     => 0,
			'warmup_default_start'  => 5,
			'warmup_default_step'   => 5,
			'warmup_default_target' => 25,
			'warmup_reply_rate'     => 30,
			'warmup_spam_rescue'    => 1,

			// White-label / access control.
			'brand_name'        => 'Email Marketing',
			'whitelabel_admin'  => 1, // hide WP default menus + chrome.
			'lock_frontend'     => 1, // block public site for anonymous visitors.
			'frontend_message'  => 'This website is not accessible. Please log in to continue.',

			// Security.
			'encryption_key'     => '', // generated on first save if empty.
		);
	}

	/**
	 * Get full settings array (merged with defaults).
	 *
	 * @return array
	 */
	public static function all() {
		$saved = get_option( self::OPTION, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return array_merge( self::defaults(), $saved );
	}

	/**
	 * Get a single setting.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Fallback.
	 * @return mixed
	 */
	public static function get( $key, $default = null ) {
		$all = self::all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $default;
	}

	/**
	 * Persist a full settings array (merged over existing).
	 *
	 * @param array $values Values to update.
	 */
	public static function update( array $values ) {
		$current = self::all();
		$merged  = array_merge( $current, $values );
		if ( empty( $merged['encryption_key'] ) ) {
			$merged['encryption_key'] = wp_generate_password( 64, true, true );
		}
		update_option( self::OPTION, $merged );
	}

	/**
	 * Encryption key, generated and stored on first use.
	 *
	 * @return string
	 */
	public static function encryption_key() {
		$key = self::get( 'encryption_key' );
		if ( empty( $key ) ) {
			$key = wp_generate_password( 64, true, true );
			self::update( array( 'encryption_key' => $key ) );
		}
		return $key;
	}
}
