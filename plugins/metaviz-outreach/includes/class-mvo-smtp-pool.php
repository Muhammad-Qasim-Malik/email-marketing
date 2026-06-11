<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages the pool of SMTP/IMAP accounts: CRUD, CSV import, round-robin rotation,
 * daily caps and warm-up volume calculation.
 */
class MVO_SMTP_Pool {

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'mvo_smtp_accounts';
	}

	/**
	 * All columns the user may show in the accounts list.
	 *
	 * @return array column key => label.
	 */
	public static function available_columns() {
		return array(
			'label'        => __( 'Label', 'metaviz-outreach' ),
			'host'         => __( 'Host', 'metaviz-outreach' ),
			'port'         => __( 'Port', 'metaviz-outreach' ),
			'username'     => __( 'Username', 'metaviz-outreach' ),
			'from_email'   => __( 'From', 'metaviz-outreach' ),
			'from_name'    => __( 'From name', 'metaviz-outreach' ),
			'usage'        => __( 'Sent today / cap', 'metaviz-outreach' ),
			'sent_total'   => __( 'Sent total', 'metaviz-outreach' ),
			'daily_limit'  => __( 'Daily limit', 'metaviz-outreach' ),
			'warmup'       => __( 'Warm-up', 'metaviz-outreach' ),
			'status'       => __( 'Status', 'metaviz-outreach' ),
			'last_sent_at' => __( 'Last sent', 'metaviz-outreach' ),
		);
	}

	/**
	 * Default columns shown when the user has not chosen any.
	 *
	 * @return array column keys.
	 */
	public static function default_columns() {
		return array( 'label', 'host', 'from_email', 'usage', 'warmup', 'status' );
	}

	/**
	 * Get an account by ID (passwords decrypted).
	 *
	 * @param int $id Account ID.
	 * @return object|null
	 */
	public static function get( $id ) {
		global $wpdb;
		$row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE id = %d', $id )
		);
		return $row ? self::decrypt_row( $row ) : null;
	}

	/**
	 * All accounts (passwords decrypted).
	 *
	 * @return array
	 */
	public static function all() {
		global $wpdb;
		$rows = $wpdb->get_results( 'SELECT * FROM ' . self::table() . ' ORDER BY id ASC' );
		return array_map( array( __CLASS__, 'decrypt_row' ), $rows );
	}

	/**
	 * Count accounts.
	 *
	 * @return int
	 */
	public static function count() {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::table() );
	}

	/**
	 * Decrypt stored credential columns on a row.
	 *
	 * @param object $row Row.
	 * @return object
	 */
	protected static function decrypt_row( $row ) {
		$row->password      = MVO_Crypto::decrypt( $row->password );
		$row->imap_password = MVO_Crypto::decrypt( $row->imap_password );
		return $row;
	}

	/**
	 * Insert or update an account.
	 *
	 * @param array $data Account fields.
	 * @return int Account ID.
	 */
	public static function save( array $data ) {
		global $wpdb;
		$row = array(
			'label'           => isset( $data['label'] ) ? sanitize_text_field( $data['label'] ) : '',
			'host'            => isset( $data['host'] ) ? sanitize_text_field( $data['host'] ) : '',
			'port'            => isset( $data['port'] ) ? (int) $data['port'] : 587,
			'username'        => isset( $data['username'] ) ? sanitize_text_field( $data['username'] ) : '',
			'encryption'      => isset( $data['encryption'] ) ? sanitize_text_field( $data['encryption'] ) : 'tls',
			'from_email'      => isset( $data['from_email'] ) ? sanitize_email( $data['from_email'] ) : '',
			'from_name'       => isset( $data['from_name'] ) ? sanitize_text_field( $data['from_name'] ) : '',
			'imap_host'       => isset( $data['imap_host'] ) ? sanitize_text_field( $data['imap_host'] ) : '',
			'imap_port'       => isset( $data['imap_port'] ) ? (int) $data['imap_port'] : 993,
			'imap_username'   => isset( $data['imap_username'] ) ? sanitize_text_field( $data['imap_username'] ) : '',
			'imap_encryption' => isset( $data['imap_encryption'] ) ? sanitize_text_field( $data['imap_encryption'] ) : 'ssl',
			'daily_limit'     => isset( $data['daily_limit'] ) ? (int) $data['daily_limit'] : 25,
			'warmup_enabled'  => ! empty( $data['warmup_enabled'] ) ? 1 : 0,
			'warmup_step'     => isset( $data['warmup_step'] ) ? (int) $data['warmup_step'] : 5,
			'warmup_target'   => isset( $data['warmup_target'] ) ? (int) $data['warmup_target'] : 25,
			'warmup_reply_rate' => isset( $data['warmup_reply_rate'] ) ? (int) $data['warmup_reply_rate'] : 30,
			'status'          => isset( $data['status'] ) ? sanitize_text_field( $data['status'] ) : 'active',
		);

		// Only overwrite passwords if provided (so edits don't wipe them).
		if ( isset( $data['password'] ) && '' !== $data['password'] ) {
			$row['password'] = MVO_Crypto::encrypt( $data['password'] );
		}
		if ( isset( $data['imap_password'] ) && '' !== $data['imap_password'] ) {
			$row['imap_password'] = MVO_Crypto::encrypt( $data['imap_password'] );
		}

		if ( ! empty( $data['id'] ) ) {
			$wpdb->update( self::table(), $row, array( 'id' => (int) $data['id'] ) );
			return (int) $data['id'];
		}

		// New account: set warm-up start date if warm-up enabled.
		if ( $row['warmup_enabled'] ) {
			$row['warmup_start_date'] = current_time( 'Y-m-d' );
		}
		$wpdb->insert( self::table(), $row );
		return (int) $wpdb->insert_id;
	}

	/**
	 * Delete an account.
	 *
	 * @param int $id Account ID.
	 */
	public static function delete( $id ) {
		global $wpdb;
		$wpdb->delete( self::table(), array( 'id' => (int) $id ) );
	}

	/**
	 * Update only the status of an account (safe, no field wipe).
	 *
	 * @param int    $id     Account ID.
	 * @param string $status active | paused | cooldown.
	 */
	public static function set_status( $id, $status ) {
		global $wpdb;
		$wpdb->update( self::table(), array( 'status' => sanitize_text_field( $status ) ), array( 'id' => (int) $id ) );
	}

	/**
	 * Effective daily cap for an account, accounting for warm-up ramp.
	 *
	 * @param object $account Account row.
	 * @return int
	 */
	public static function effective_cap( $account ) {
		if ( empty( $account->warmup_enabled ) ) {
			return (int) $account->daily_limit;
		}
		$start = $account->warmup_start_date ? $account->warmup_start_date : current_time( 'Y-m-d' );
		$days  = (int) floor( ( strtotime( current_time( 'Y-m-d' ) ) - strtotime( $start ) ) / DAY_IN_SECONDS );
		$days  = max( 0, $days );
		$base  = (int) MVO_Settings::get( 'warmup_default_start', 5 );
		$step  = (int) $account->warmup_step;
		$target = (int) $account->warmup_target;
		$cap   = $base + ( $days * $step );
		return (int) min( $target, max( $base, $cap ) );
	}

	/**
	 * Roll over daily counters if the stored date is not today.
	 * Cheap per-tick safety net in addition to the midnight cron.
	 */
	public static function maybe_rollover_day() {
		global $wpdb;
		$today = current_time( 'Y-m-d' );
		$wpdb->query(
			$wpdb->prepare(
				'UPDATE ' . self::table() . " SET sent_today = 0, warmup_sent_today = 0, today_date = %s WHERE today_date IS NULL OR today_date <> %s",
				$today,
				$today
			)
		);
	}

	/**
	 * Reset daily counters (midnight cron).
	 */
	public static function reset_daily_counters() {
		global $wpdb;
		$wpdb->query(
			$wpdb->prepare(
				'UPDATE ' . self::table() . ' SET sent_today = 0, warmup_sent_today = 0, today_date = %s',
				current_time( 'Y-m-d' )
			)
		);
	}

	/**
	 * Pick the next eligible account using a persisted round-robin pointer.
	 *
	 * @param bool $for_warmup Whether to evaluate warm-up volume budget.
	 * @return object|null Decrypted account or null if none eligible.
	 */
	public static function pick_next_account( $for_warmup = false ) {
		$accounts = self::all();
		if ( ! $accounts ) {
			return null;
		}
		self::maybe_rollover_day();
		// Refresh counters after rollover.
		$accounts = self::all();

		$pointer = (int) get_option( 'mvo_rotation_pointer', 0 );
		$n       = count( $accounts );

		for ( $i = 0; $i < $n; $i++ ) {
			$idx     = ( $pointer + $i ) % $n;
			$account = $accounts[ $idx ];
			if ( 'active' !== $account->status ) {
				continue;
			}
			$cap = self::effective_cap( $account );
			if ( $for_warmup ) {
				// Warm-up uses the warm-up ramp as the daily volume budget.
				if ( (int) $account->warmup_sent_today >= $cap ) {
					continue;
				}
			} else {
				if ( (int) $account->sent_today >= $cap ) {
					continue;
				}
			}
			// Advance the pointer past the chosen account for strict cycling.
			update_option( 'mvo_rotation_pointer', ( $idx + 1 ) % $n );
			return $account;
		}
		return null;
	}

	/**
	 * Record a successful send for an account (atomic increment).
	 *
	 * @param int  $id        Account ID.
	 * @param bool $is_warmup Whether this was a warm-up send.
	 */
	public static function record_send( $id, $is_warmup = false ) {
		global $wpdb;
		$col = $is_warmup ? 'warmup_sent_today' : 'sent_today';
		$wpdb->query(
			$wpdb->prepare(
				'UPDATE ' . self::table() . " SET {$col} = {$col} + 1, sent_total = sent_total + 1, last_sent_at = %s WHERE id = %d",
				current_time( 'mysql' ),
				(int) $id
			)
		);
	}

	/**
	 * Import accounts from a CSV file.
	 * Columns: label,host,port,username,password,encryption,from_email,from_name,
	 *          imap_host,imap_port,imap_username,imap_password,imap_encryption,daily_limit
	 *
	 * @param string $file File path.
	 * @return array { imported, skipped, errors }
	 */
	public static function import_csv( $file ) {
		$result = array( 'imported' => 0, 'skipped' => 0, 'errors' => array() );
		if ( ! file_exists( $file ) || ! ( $handle = fopen( $file, 'r' ) ) ) {
			$result['errors'][] = __( 'File not readable.', 'metaviz-outreach' );
			return $result;
		}
		$header = fgetcsv( $handle );
		if ( ! $header ) {
			fclose( $handle );
			$result['errors'][] = __( 'Empty CSV.', 'metaviz-outreach' );
			return $result;
		}
		$map = array();
		foreach ( $header as $i => $col ) {
			$map[ strtolower( trim( preg_replace( '/[^a-z0-9]+/i', '_', $col ), '_' ) ) ] = $i;
		}
		if ( ! isset( $map['host'] ) || ! isset( $map['username'] ) ) {
			fclose( $handle );
			$result['errors'][] = __( 'CSV must contain at least host and username columns.', 'metaviz-outreach' );
			return $result;
		}
		$g = function( $rowdata, $key ) use ( $map ) {
			return ( isset( $map[ $key ] ) && isset( $rowdata[ $map[ $key ] ] ) ) ? trim( $rowdata[ $map[ $key ] ] ) : '';
		};
		while ( ( $rowdata = fgetcsv( $handle ) ) !== false ) {
			$host = $g( $rowdata, 'host' );
			$user = $g( $rowdata, 'username' );
			if ( '' === $host || '' === $user ) {
				$result['skipped']++;
				continue;
			}
			self::save(
				array(
					'label'           => $g( $rowdata, 'label' ) ?: $user,
					'host'            => $host,
					'port'            => $g( $rowdata, 'port' ) ?: 587,
					'username'        => $user,
					'password'        => $g( $rowdata, 'password' ),
					'encryption'      => $g( $rowdata, 'encryption' ) ?: 'tls',
					'from_email'      => $g( $rowdata, 'from_email' ) ?: $user,
					'from_name'       => $g( $rowdata, 'from_name' ),
					'imap_host'       => $g( $rowdata, 'imap_host' ),
					'imap_port'       => $g( $rowdata, 'imap_port' ) ?: 993,
					'imap_username'   => $g( $rowdata, 'imap_username' ) ?: $user,
					'imap_password'   => $g( $rowdata, 'imap_password' ) ?: $g( $rowdata, 'password' ),
					'imap_encryption' => $g( $rowdata, 'imap_encryption' ) ?: 'ssl',
					'daily_limit'     => $g( $rowdata, 'daily_limit' ) ?: 25,
				)
			);
			$result['imported']++;
		}
		fclose( $handle );
		return $result;
	}
}
