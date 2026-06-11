<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lightweight per-contact website fetch used for AI context + industry detection.
 * NOT a lead source. Results are cached as transients to avoid repeat fetches.
 */
class MVO_Website_Scanner {

	const CACHE_TTL = DAY_IN_SECONDS;
	const MAX_CHARS = 4000;

	/**
	 * Fetch and cache the plain-text content of a website.
	 *
	 * @param string $url Website URL.
	 * @return string Plain text (possibly empty on failure).
	 */
	public static function get_text( $url ) {
		$url = self::normalize_url( $url );
		if ( ! $url ) {
			return '';
		}
		$key    = 'mvo_scan_' . md5( $url );
		$cached = get_transient( $key );
		if ( false !== $cached ) {
			return $cached;
		}

		$response = wp_remote_get(
			$url,
			array(
				'timeout'     => 12,
				'redirection' => 3,
				'user-agent'  => 'Mozilla/5.0 (compatible; MetavizOutreach/1.0)',
			)
		);

		$text = '';
		if ( ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response ) ) {
			$html = wp_remote_retrieve_body( $response );
			$text = self::html_to_text( $html );
		}

		set_transient( $key, $text, self::CACHE_TTL );
		return $text;
	}

	/**
	 * Fetch a small structured summary for AI context.
	 *
	 * @param string $url Website URL.
	 * @return array { title, text }
	 */
	public static function summary( $url ) {
		$url = self::normalize_url( $url );
		if ( ! $url ) {
			return array( 'title' => '', 'text' => '' );
		}
		$response = wp_remote_get(
			$url,
			array(
				'timeout'     => 12,
				'redirection' => 3,
				'user-agent'  => 'Mozilla/5.0 (compatible; MetavizOutreach/1.0)',
			)
		);
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return array( 'title' => '', 'text' => '' );
		}
		$html  = wp_remote_retrieve_body( $response );
		$title = '';
		if ( preg_match( '/<title[^>]*>(.*?)<\/title>/is', $html, $m ) ) {
			$title = trim( wp_strip_all_tags( $m[1] ) );
		}
		return array(
			'title' => $title,
			'text'  => self::html_to_text( $html ),
		);
	}

	/**
	 * Strip a URL down to a usable absolute http(s) URL.
	 *
	 * @param string $url Raw URL.
	 * @return string
	 */
	protected static function normalize_url( $url ) {
		$url = trim( (string) $url );
		if ( '' === $url ) {
			return '';
		}
		if ( ! preg_match( '#^https?://#i', $url ) ) {
			$url = 'https://' . ltrim( $url, '/' );
		}
		return esc_url_raw( $url );
	}

	/**
	 * Convert HTML to compact plain text.
	 *
	 * @param string $html Raw HTML.
	 * @return string
	 */
	protected static function html_to_text( $html ) {
		// Remove scripts/styles.
		$html = preg_replace( '#<(script|style|noscript)[^>]*>.*?</\1>#is', ' ', $html );
		$text = wp_strip_all_tags( $html );
		$text = preg_replace( '/\s+/', ' ', $text );
		$text = trim( $text );
		if ( strlen( $text ) > self::MAX_CHARS ) {
			$text = substr( $text, 0, self::MAX_CHARS );
		}
		return $text;
	}
}
