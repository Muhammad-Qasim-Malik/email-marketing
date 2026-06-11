<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Open + click tracking via public query-string endpoints.
 */
class MVO_Tracker {

	/**
	 * Queue table.
	 *
	 * @return string
	 */
	public static function queue_table() {
		global $wpdb;
		return $wpdb->prefix . 'mvo_queue';
	}

	/**
	 * Events table.
	 *
	 * @return string
	 */
	public static function events_table() {
		global $wpdb;
		return $wpdb->prefix . 'mvo_events';
	}

	/**
	 * Generate a unique tracking token.
	 *
	 * @return string
	 */
	public static function token() {
		return wp_generate_password( 32, false );
	}

	/**
	 * The tracking pixel HTML for a token.
	 *
	 * @param string $token Tracking token.
	 * @return string
	 */
	public static function pixel( $token ) {
		$url = add_query_arg( 'mvo_o', rawurlencode( $token ), home_url( '/' ) );
		return '<img src="' . esc_url( $url ) . '" width="1" height="1" alt="" style="display:none;" />';
	}

	/**
	 * Rewrite anchor hrefs to go through the click-tracking endpoint.
	 *
	 * @param string $html  Body HTML.
	 * @param string $token Tracking token.
	 * @return string
	 */
	public static function rewrite_links( $html, $token ) {
		return preg_replace_callback(
			'/<a\s([^>]*?)href=("|\')(https?:\/\/[^"\']+)(\2)/i',
			function( $m ) use ( $token ) {
				$target = $m[3];
				// Don't rewrite the unsubscribe or our own tracking links.
				if ( false !== strpos( $target, 'mvo_unsub' ) || false !== strpos( $target, 'mvo_o=' ) ) {
					return $m[0];
				}
				$click = add_query_arg(
					array(
						'mvo_c' => rawurlencode( $token ),
						'u'     => rawurlencode( $target ),
					),
					home_url( '/' )
				);
				return '<a ' . $m[1] . 'href=' . $m[2] . esc_url_raw( $click ) . $m[4];
			},
			$html
		);
	}

	/**
	 * Handle an open: 1x1 gif + record.
	 *
	 * @param string $token Tracking token.
	 */
	public static function handle_open( $token ) {
		global $wpdb;
		$row = self::find_by_token( $token );
		if ( $row ) {
			$wpdb->query(
				$wpdb->prepare(
					'UPDATE ' . self::queue_table() . ' SET opened = 1, open_count = open_count + 1, opened_at = COALESCE(opened_at, %s) WHERE id = %d',
					current_time( 'mysql' ),
					(int) $row->id
				)
			);
			self::record_event( $row->id, 'open', '' );
		}
		self::output_pixel();
	}

	/**
	 * Handle a click: record + redirect.
	 *
	 * @param string $token Tracking token.
	 * @param string $url   Target URL.
	 */
	public static function handle_click( $token, $url ) {
		global $wpdb;
		$row = self::find_by_token( $token );
		if ( $row ) {
			$wpdb->query(
				$wpdb->prepare(
					'UPDATE ' . self::queue_table() . ' SET clicked = 1, click_count = click_count + 1, clicked_at = COALESCE(clicked_at, %s), opened = 1 WHERE id = %d',
					current_time( 'mysql' ),
					(int) $row->id
				)
			);
			self::record_event( $row->id, 'click', $url );
		}
		if ( $url && wp_http_validate_url( $url ) ) {
			wp_redirect( $url );
		} else {
			wp_redirect( home_url( '/' ) );
		}
		exit;
	}

	/**
	 * Look up a queue row by tracking token.
	 *
	 * @param string $token Token.
	 * @return object|null
	 */
	protected static function find_by_token( $token ) {
		global $wpdb;
		return $wpdb->get_row(
			$wpdb->prepare( 'SELECT id FROM ' . self::queue_table() . ' WHERE tracking_token = %s', $token )
		);
	}

	/**
	 * Record a granular tracking event.
	 *
	 * @param int    $queue_id Queue row ID.
	 * @param string $type     open|click.
	 * @param string $url      URL (for clicks).
	 */
	protected static function record_event( $queue_id, $type, $url ) {
		global $wpdb;
		$wpdb->insert(
			self::events_table(),
			array(
				'queue_id'   => (int) $queue_id,
				'type'       => $type,
				'url'        => $url,
				'ip'         => isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '',
				'user_agent' => isset( $_SERVER['HTTP_USER_AGENT'] ) ? substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ), 0, 255 ) : '',
				'created_at' => current_time( 'mysql' ),
			)
		);
	}

	/**
	 * Output a transparent 1x1 GIF and exit.
	 */
	protected static function output_pixel() {
		nocache_headers();
		header( 'Content-Type: image/gif' );
		// 1x1 transparent GIF.
		echo base64_decode( 'R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7' ); // phpcs:ignore
		exit;
	}
}
