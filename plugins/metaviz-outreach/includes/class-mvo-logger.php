<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tiny ring-buffer logger stored in an option for admin visibility.
 */
class MVO_Logger {

	const OPTION = 'mvo_log';
	const MAX    = 200;

	/**
	 * Append a log line.
	 *
	 * @param string $message Message.
	 */
	public static function log( $message ) {
		$log   = get_option( self::OPTION, array() );
		if ( ! is_array( $log ) ) {
			$log = array();
		}
		$log[] = array(
			'time' => current_time( 'mysql' ),
			'msg'  => is_scalar( $message ) ? (string) $message : wp_json_encode( $message ),
		);
		if ( count( $log ) > self::MAX ) {
			$log = array_slice( $log, -self::MAX );
		}
		update_option( self::OPTION, $log, false );
	}

	/**
	 * Get the log (newest first).
	 *
	 * @return array
	 */
	public static function all() {
		$log = get_option( self::OPTION, array() );
		if ( ! is_array( $log ) ) {
			return array();
		}
		return array_reverse( $log );
	}

	/**
	 * Clear the log.
	 */
	public static function clear() {
		update_option( self::OPTION, array(), false );
	}
}
