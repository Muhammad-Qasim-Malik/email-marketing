<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reversible encryption for stored credentials (SMTP/IMAP/API passwords).
 *
 * Uses AES-256-CBC with the plugin's stored key. Falls back to base64 if the
 * OpenSSL extension is unavailable (still better than plaintext columns).
 */
class MVO_Crypto {

	const CIPHER = 'aes-256-cbc';
	const PREFIX = 'mvo1:'; // version marker so we can change schemes later.

	/**
	 * Encrypt a string for storage.
	 *
	 * @param string $plain Plaintext.
	 * @return string
	 */
	public static function encrypt( $plain ) {
		if ( '' === (string) $plain ) {
			return '';
		}
		if ( ! function_exists( 'openssl_encrypt' ) ) {
			return self::PREFIX . 'b64:' . base64_encode( $plain );
		}
		$key = hash( 'sha256', MVO_Settings::encryption_key(), true );
		$iv  = openssl_random_pseudo_bytes( openssl_cipher_iv_length( self::CIPHER ) );
		$ct  = openssl_encrypt( $plain, self::CIPHER, $key, OPENSSL_RAW_DATA, $iv );
		if ( false === $ct ) {
			return self::PREFIX . 'b64:' . base64_encode( $plain );
		}
		return self::PREFIX . 'enc:' . base64_encode( $iv . $ct );
	}

	/**
	 * Decrypt a stored string.
	 *
	 * @param string $stored Stored value.
	 * @return string
	 */
	public static function decrypt( $stored ) {
		if ( '' === (string) $stored ) {
			return '';
		}
		if ( strpos( $stored, self::PREFIX ) !== 0 ) {
			return $stored; // legacy / plaintext.
		}
		$payload = substr( $stored, strlen( self::PREFIX ) );
		if ( strpos( $payload, 'b64:' ) === 0 ) {
			return base64_decode( substr( $payload, 4 ) );
		}
		if ( strpos( $payload, 'enc:' ) === 0 && function_exists( 'openssl_decrypt' ) ) {
			$raw = base64_decode( substr( $payload, 4 ) );
			$ivlen = openssl_cipher_iv_length( self::CIPHER );
			$iv  = substr( $raw, 0, $ivlen );
			$ct  = substr( $raw, $ivlen );
			$key = hash( 'sha256', MVO_Settings::encryption_key(), true );
			$pt  = openssl_decrypt( $ct, self::CIPHER, $key, OPENSSL_RAW_DATA, $iv );
			return false === $pt ? '' : $pt;
		}
		return '';
	}
}
