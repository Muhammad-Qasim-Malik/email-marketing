<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Minimal pure-PHP IMAP client (RFC 3501 subset) over sockets + TLS.
 *
 * Implements only what the warm-up / reply-bounce features need:
 * login, select, UID search, UID store flags, UID move (with copy+delete
 * fallback), expunge, and a header fetch. Requires the `openssl` extension
 * for SSL/STARTTLS but NOT the PHP `imap` extension.
 */
class MVO_IMAP_Client {

	/** @var resource|null */
	private $stream = null;
	/** @var int */
	private $tag = 0;
	/** @var string */
	private $error = '';

	/**
	 * Whether this client can run on the current server.
	 *
	 * @return bool
	 */
	public static function supported() {
		return function_exists( 'stream_socket_client' ) && extension_loaded( 'openssl' );
	}

	/**
	 * Last error message.
	 *
	 * @return string
	 */
	public function last_error() {
		return $this->error;
	}

	/**
	 * Connect + login.
	 *
	 * @param string $host Host.
	 * @param int    $port Port.
	 * @param string $enc  ssl | tls | none.
	 * @param string $user Username.
	 * @param string $pass Password.
	 * @return bool
	 */
	public function connect( $host, $port, $enc, $user, $pass ) {
		$transport = ( 'ssl' === $enc ) ? 'ssl://' : 'tcp://';
		$ctx       = stream_context_create(
			array( 'ssl' => array( 'verify_peer' => false, 'verify_peer_name' => false ) )
		);
		$this->stream = @stream_socket_client(
			$transport . $host . ':' . (int) $port,
			$errno,
			$errstr,
			12,
			STREAM_CLIENT_CONNECT,
			$ctx
		);
		if ( ! $this->stream ) {
			$this->error = 'connect: ' . $errstr;
			return false;
		}
		stream_set_timeout( $this->stream, 12 );

		// Read the server greeting (untagged "* OK ...").
		$this->read_line();

		// STARTTLS upgrade for plaintext/TLS-on-143.
		if ( 'tls' === $enc ) {
			list( $ok ) = $this->send( 'STARTTLS' );
			if ( ! $ok ) {
				$this->error = 'STARTTLS failed';
				return false;
			}
			if ( ! @stream_socket_enable_crypto( $this->stream, true, STREAM_CRYPTO_METHOD_TLS_CLIENT ) ) {
				$this->error = 'TLS negotiation failed';
				return false;
			}
		}

		list( $ok ) = $this->send( 'LOGIN ' . $this->quote( $user ) . ' ' . $this->quote( $pass ) );
		if ( ! $ok ) {
			$this->error = 'login failed';
			return false;
		}
		return true;
	}

	/**
	 * Select a mailbox/folder.
	 *
	 * @param string $folder Folder name.
	 * @return bool
	 */
	public function select( $folder ) {
		list( $ok ) = $this->send( 'SELECT ' . $this->quote( $folder ) );
		return $ok;
	}

	/**
	 * UID search by subject substring.
	 *
	 * @param string $subject Subject token.
	 * @return array UIDs.
	 */
	public function search_subject( $subject ) {
		return $this->uid_search( 'SUBJECT ' . $this->quote( $subject ) );
	}

	/**
	 * UID search for unseen messages.
	 *
	 * @return array UIDs.
	 */
	public function search_unseen() {
		return $this->uid_search( 'UNSEEN' );
	}

	/**
	 * Run a UID SEARCH and parse the UID list.
	 *
	 * @param string $criteria Search criteria.
	 * @return array
	 */
	private function uid_search( $criteria ) {
		list( $ok, $lines ) = $this->send( 'UID SEARCH ' . $criteria );
		if ( ! $ok ) {
			return array();
		}
		$uids = array();
		foreach ( $lines as $line ) {
			if ( preg_match( '/^\*\s+SEARCH\s+(.+)$/i', trim( $line ), $m ) ) {
				foreach ( preg_split( '/\s+/', trim( $m[1] ) ) as $uid ) {
					if ( ctype_digit( $uid ) ) {
						$uids[] = (int) $uid;
					}
				}
			}
		}
		return $uids;
	}

	/**
	 * Add flags to a message by UID (e.g. "\\Seen \\Flagged").
	 *
	 * @param int    $uid   UID.
	 * @param string $flags Space-separated flags.
	 * @return bool
	 */
	public function add_flags( $uid, $flags ) {
		list( $ok ) = $this->send( 'UID STORE ' . (int) $uid . ' +FLAGS (' . $flags . ')' );
		return $ok;
	}

	/**
	 * Move a message by UID to a destination folder (MOVE, with COPY+delete fallback).
	 *
	 * @param int    $uid  UID.
	 * @param string $dest Destination folder.
	 * @return bool
	 */
	public function move( $uid, $dest ) {
		list( $ok ) = $this->send( 'UID MOVE ' . (int) $uid . ' ' . $this->quote( $dest ) );
		if ( $ok ) {
			return true;
		}
		// Fallback for servers without MOVE.
		list( $copied ) = $this->send( 'UID COPY ' . (int) $uid . ' ' . $this->quote( $dest ) );
		if ( ! $copied ) {
			return false;
		}
		$this->add_flags( $uid, '\\Deleted' );
		$this->send( 'EXPUNGE' );
		return true;
	}

	/**
	 * Fetch the From + Subject headers for a UID.
	 *
	 * @param int $uid UID.
	 * @return array { from, subject }
	 */
	public function fetch_from_subject( $uid ) {
		list( $ok, $lines ) = $this->send( 'UID FETCH ' . (int) $uid . ' (BODY.PEEK[HEADER.FIELDS (FROM SUBJECT)])' );
		$out = array( 'from' => '', 'subject' => '' );
		if ( ! $ok ) {
			return $out;
		}
		$blob = implode( '', $lines );
		if ( preg_match( '/^Subject:\s*(.+)$/im', $blob, $m ) ) {
			$out['subject'] = self::decode_header( trim( $m[1] ) );
		}
		if ( preg_match( '/^From:\s*(.+)$/im', $blob, $m ) ) {
			$from = $m[1];
			if ( preg_match( '/<([^>]+)>/', $from, $mm ) ) {
				$out['from'] = strtolower( trim( $mm[1] ) );
			} elseif ( preg_match( '/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', $from, $mm ) ) {
				$out['from'] = strtolower( $mm[0] );
			}
		}
		return $out;
	}

	/**
	 * Fetch the text body of a message (best-effort, for bounce parsing).
	 *
	 * @param int $uid UID.
	 * @return string
	 */
	public function fetch_body( $uid ) {
		list( $ok, $lines ) = $this->send( 'UID FETCH ' . (int) $uid . ' (BODY.PEEK[TEXT])' );
		if ( ! $ok ) {
			return '';
		}
		return implode( '', array_slice( $lines, 1 ) );
	}

	/**
	 * Logout + close.
	 */
	public function close() {
		if ( $this->stream ) {
			@$this->send( 'LOGOUT' );
			@fclose( $this->stream );
			$this->stream = null;
		}
	}

	/* ---- low level ---- */

	/**
	 * Send a tagged command and read until its tagged completion.
	 *
	 * @param string $cmd Command (without tag).
	 * @return array { 0: bool ok, 1: array lines }
	 */
	private function send( $cmd ) {
		if ( ! $this->stream ) {
			return array( false, array() );
		}
		$tag = 'A' . ( ++$this->tag );
		fwrite( $this->stream, $tag . ' ' . $cmd . "\r\n" );
		$lines = array();
		while ( true ) {
			$line = $this->read_line();
			if ( false === $line ) {
				return array( false, $lines );
			}
			// Literal block {n} → read exactly n bytes that follow.
			if ( preg_match( '/\{(\d+)\}\r?\n$/', $line, $m ) ) {
				$lines[] = $line;
				$lines[] = $this->read_bytes( (int) $m[1] );
				continue;
			}
			$lines[] = $line;
			if ( 0 === strpos( $line, $tag . ' ' ) ) {
				return array( (bool) preg_match( '/^' . $tag . ' OK/i', $line ), $lines );
			}
			// Continuation request (STARTTLS etc.) starting with "+".
			if ( '+' === substr( $line, 0, 1 ) ) {
				return array( true, $lines );
			}
		}
	}

	/**
	 * Read one CRLF-terminated line.
	 *
	 * @return string|false
	 */
	private function read_line() {
		$line = fgets( $this->stream );
		$meta = stream_get_meta_data( $this->stream );
		if ( ! empty( $meta['timed_out'] ) ) {
			return false;
		}
		return $line;
	}

	/**
	 * Read exactly N bytes.
	 *
	 * @param int $len Bytes.
	 * @return string
	 */
	private function read_bytes( $len ) {
		$data = '';
		while ( $len > 0 ) {
			$chunk = fread( $this->stream, $len );
			if ( false === $chunk || '' === $chunk ) {
				break;
			}
			$data .= $chunk;
			$len  -= strlen( $chunk );
		}
		return $data;
	}

	/**
	 * Quote a string for IMAP.
	 *
	 * @param string $s String.
	 * @return string
	 */
	private function quote( $s ) {
		return '"' . str_replace( array( '\\', '"' ), array( '\\\\', '\\"' ), $s ) . '"';
	}

	/**
	 * Decode a MIME-encoded header.
	 *
	 * @param string $text Header value.
	 * @return string
	 */
	private static function decode_header( $text ) {
		if ( function_exists( 'mb_decode_mimeheader' ) ) {
			return mb_decode_mimeheader( $text );
		}
		return $text;
	}
}
