<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Unsubscribe link generation + handling, and suppression checks.
 */
class MVO_Unsubscribe {

	/**
	 * Build a signed unsubscribe token for a contact.
	 *
	 * @param object $contact Contact row.
	 * @return string
	 */
	public static function token( $contact ) {
		$payload = $contact->id . '|' . $contact->email;
		$sig     = hash_hmac( 'sha256', $payload, wp_salt( 'auth' ) );
		return rtrim( strtr( base64_encode( $contact->id . '|' . substr( $sig, 0, 20 ) ), '+/', '-_' ), '=' );
	}

	/**
	 * Public unsubscribe URL for a contact.
	 *
	 * @param object $contact Contact row.
	 * @return string
	 */
	public static function link( $contact ) {
		return add_query_arg( 'mvo_unsub', rawurlencode( self::token( $contact ) ), home_url( '/' ) );
	}

	/**
	 * Handle an unsubscribe request.
	 *
	 * @param string $token Token from the URL.
	 */
	public static function handle( $token ) {
		$decoded = base64_decode( strtr( $token, '-_', '+/' ) );
		$parts   = explode( '|', $decoded );
		if ( count( $parts ) === 2 ) {
			$id      = (int) $parts[0];
			$contact = MVO_Contacts::get( $id );
			if ( $contact && hash_equals( self::token( $contact ), $token ) ) {
				MVO_Contacts::set_status( $id, 'unsubscribed' );
				MVO_Campaign::stop_enrollments_for_contact( $id, 'unsubscribed' );
			}
		}
		wp_die(
			esc_html__( 'You have been unsubscribed. You will no longer receive these emails.', 'metaviz-outreach' ),
			esc_html__( 'Unsubscribed', 'metaviz-outreach' ),
			array( 'response' => 200 )
		);
	}
}
