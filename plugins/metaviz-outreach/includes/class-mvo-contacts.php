<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Contact storage, CSV import and dedupe.
 */
class MVO_Contacts {

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'mvo_contacts';
	}

	/**
	 * Insert or update a contact (dedupe by email).
	 *
	 * @param array $data Contact fields.
	 * @return int|false Contact ID or false on failure.
	 */
	public static function upsert( array $data ) {
		global $wpdb;
		$email = isset( $data['email'] ) ? sanitize_email( $data['email'] ) : '';
		if ( ! $email || ! is_email( $email ) ) {
			return false;
		}
		$row = array(
			'name'     => isset( $data['name'] ) ? sanitize_text_field( $data['name'] ) : '',
			'email'    => $email,
			'company'  => isset( $data['company'] ) ? sanitize_text_field( $data['company'] ) : '',
			'website'  => isset( $data['website'] ) ? esc_url_raw( $data['website'] ) : '',
			'phone'    => isset( $data['phone'] ) ? sanitize_text_field( $data['phone'] ) : '',
			'industry' => isset( $data['industry'] ) ? sanitize_text_field( $data['industry'] ) : '',
			'source'   => isset( $data['source'] ) ? sanitize_text_field( $data['source'] ) : '',
		);

		$meta = ( isset( $data['meta'] ) && is_array( $data['meta'] ) ) ? $data['meta'] : array();

		$existing = self::get_by_email( $email );
		if ( $existing ) {
			// Only fill empty fields, don't clobber existing data.
			$update = array();
			foreach ( $row as $k => $v ) {
				if ( '' !== $v && empty( $existing->$k ) ) {
					$update[ $k ] = $v;
				}
			}
			if ( $meta ) {
				$merged = array_merge( self::meta( $existing ), $meta );
				$update['meta'] = wp_json_encode( $merged );
			}
			if ( $update ) {
				$wpdb->update( self::table(), $update, array( 'id' => $existing->id ) );
			}
			return (int) $existing->id;
		}

		$row['status']              = 'active';
		$row['verification_status'] = 'unverified';
		$row['meta']                = $meta ? wp_json_encode( $meta ) : null;
		$row['created_at']          = current_time( 'mysql' );
		$ok = $wpdb->insert( self::table(), $row );
		return $ok ? (int) $wpdb->insert_id : false;
	}

	/**
	 * Standard (table-column) fields available to show in the contacts list.
	 *
	 * @return array column key => label.
	 */
	public static function standard_columns() {
		return array(
			'email'               => __( 'Email', 'metaviz-outreach' ),
			'name'                => __( 'Name', 'metaviz-outreach' ),
			'company'             => __( 'Company', 'metaviz-outreach' ),
			'website'             => __( 'Website', 'metaviz-outreach' ),
			'phone'               => __( 'Phone', 'metaviz-outreach' ),
			'industry'            => __( 'Industry', 'metaviz-outreach' ),
			'source'              => __( 'Source', 'metaviz-outreach' ),
			'status'              => __( 'Status', 'metaviz-outreach' ),
			'verification_status' => __( 'Verification', 'metaviz-outreach' ),
			'created_at'          => __( 'Created', 'metaviz-outreach' ),
			'verified_at'         => __( 'Verified', 'metaviz-outreach' ),
		);
	}

	/**
	 * Default columns shown when the user has not chosen any.
	 *
	 * @return array column keys.
	 */
	public static function default_columns() {
		return array( 'email', 'name', 'company', 'industry', 'status', 'verification_status' );
	}

	/**
	 * Distinct custom-field (meta) variable names used across all contacts.
	 *
	 * @return array Sorted list of variable names.
	 */
	public static function meta_keys() {
		global $wpdb;
		$rows = $wpdb->get_col(
			'SELECT meta FROM ' . self::table() . " WHERE meta IS NOT NULL AND meta <> '' LIMIT 5000"
		);
		$keys = array();
		foreach ( $rows as $json ) {
			$data = json_decode( $json, true );
			if ( is_array( $data ) ) {
				foreach ( array_keys( $data ) as $k ) {
					$keys[ $k ] = true;
				}
			}
		}
		$keys = array_keys( $keys );
		sort( $keys );
		return $keys;
	}

	/**
	 * All columns the user may show: standard fields plus custom meta fields.
	 *
	 * Meta fields are keyed as "meta:VARNAME".
	 *
	 * @return array column key => label.
	 */
	public static function available_columns() {
		$cols = self::standard_columns();
		foreach ( self::meta_keys() as $k ) {
			$cols[ 'meta:' . $k ] = $k;
		}
		return $cols;
	}

	/**
	 * Allowed contact statuses.
	 *
	 * @return array
	 */
	public static function statuses() {
		return array( 'active', 'unsubscribed', 'bounced' );
	}

	/**
	 * Create or fully update a single contact (admin add/edit form).
	 *
	 * Unlike upsert(), this overwrites the standard fields with the submitted
	 * values and keeps meta/verification untouched.
	 *
	 * @param array $data Fields incl. optional 'id' (0 = create).
	 * @return array { ok: bool, id: int, error: string }
	 */
	public static function save( array $data ) {
		global $wpdb;
		$id    = isset( $data['id'] ) ? (int) $data['id'] : 0;
		$email = isset( $data['email'] ) ? sanitize_email( $data['email'] ) : '';
		if ( ! $email || ! is_email( $email ) ) {
			return array( 'ok' => false, 'id' => $id, 'error' => 'invalid_email' );
		}

		// Email must stay unique across contacts.
		$dupe = self::get_by_email( $email );
		if ( $dupe && (int) $dupe->id !== $id ) {
			return array( 'ok' => false, 'id' => $id, 'error' => 'duplicate' );
		}

		$status = isset( $data['status'] ) ? sanitize_text_field( $data['status'] ) : 'active';
		if ( ! in_array( $status, self::statuses(), true ) ) {
			$status = 'active';
		}
		$row = array(
			'name'     => isset( $data['name'] ) ? sanitize_text_field( $data['name'] ) : '',
			'email'    => $email,
			'company'  => isset( $data['company'] ) ? sanitize_text_field( $data['company'] ) : '',
			'website'  => isset( $data['website'] ) ? esc_url_raw( $data['website'] ) : '',
			'phone'    => isset( $data['phone'] ) ? sanitize_text_field( $data['phone'] ) : '',
			'industry' => isset( $data['industry'] ) ? sanitize_text_field( $data['industry'] ) : '',
			'status'   => $status,
		);

		// Custom fields (meta): when provided, fully replace the stored set.
		if ( array_key_exists( 'meta', $data ) ) {
			$meta        = is_array( $data['meta'] ) ? array_filter( $data['meta'], 'strlen' ) : array();
			$row['meta'] = $meta ? wp_json_encode( $meta ) : null;
		}

		if ( $id ) {
			$wpdb->update( self::table(), $row, array( 'id' => $id ) );
			return array( 'ok' => true, 'id' => $id, 'error' => '' );
		}

		$row['verification_status'] = 'unverified';
		$row['source']              = 'manual';
		$row['created_at']          = current_time( 'mysql' );
		$ok                         = $wpdb->insert( self::table(), $row );
		return $ok
			? array( 'ok' => true, 'id' => (int) $wpdb->insert_id, 'error' => '' )
			: array( 'ok' => false, 'id' => 0, 'error' => 'db' );
	}

	/**
	 * Decode a contact's custom-field meta into an array.
	 *
	 * @param object $contact Contact row.
	 * @return array variable name => value.
	 */
	public static function meta( $contact ) {
		if ( empty( $contact->meta ) ) {
			return array();
		}
		$data = json_decode( $contact->meta, true );
		return is_array( $data ) ? $data : array();
	}

	/**
	 * Find contact by email.
	 *
	 * @param string $email Email.
	 * @return object|null
	 */
	public static function get_by_email( $email ) {
		global $wpdb;
		return $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE email = %s', $email )
		);
	}

	/**
	 * Get a contact by ID.
	 *
	 * @param int $id Contact ID.
	 * @return object|null
	 */
	public static function get( $id ) {
		global $wpdb;
		return $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE id = %d', $id )
		);
	}

	/**
	 * Query contacts with optional filters.
	 *
	 * @param array $args Filters: search, status, industry, limit, offset.
	 * @return array
	 */
	public static function query( array $args = array() ) {
		global $wpdb;
		$where  = array( '1=1' );
		$params = array();
		if ( ! empty( $args['status'] ) ) {
			$where[]  = 'status = %s';
			$params[] = $args['status'];
		}
		if ( ! empty( $args['industry'] ) ) {
			$where[]  = 'industry = %s';
			$params[] = $args['industry'];
		}
		if ( ! empty( $args['search'] ) ) {
			$like     = '%' . $wpdb->esc_like( $args['search'] ) . '%';
			$where[]  = '(email LIKE %s OR name LIKE %s OR company LIKE %s)';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}
		$limit  = isset( $args['limit'] ) ? (int) $args['limit'] : 100;
		$offset = isset( $args['offset'] ) ? (int) $args['offset'] : 0;
		$sql    = 'SELECT * FROM ' . self::table() . ' WHERE ' . implode( ' AND ', $where ) .
			' ORDER BY id DESC LIMIT %d OFFSET %d';
		$params[] = $limit;
		$params[] = $offset;
		return $wpdb->get_results( $wpdb->prepare( $sql, $params ) );
	}

	/**
	 * Count contacts matching the same filters as query() (search/status/industry).
	 *
	 * @param array $args Filters: search, status, industry.
	 * @return int
	 */
	public static function count_query( array $args = array() ) {
		global $wpdb;
		$where  = array( '1=1' );
		$params = array();
		if ( ! empty( $args['status'] ) ) {
			$where[]  = 'status = %s';
			$params[] = $args['status'];
		}
		if ( ! empty( $args['industry'] ) ) {
			$where[]  = 'industry = %s';
			$params[] = $args['industry'];
		}
		if ( ! empty( $args['search'] ) ) {
			$like     = '%' . $wpdb->esc_like( $args['search'] ) . '%';
			$where[]  = '(email LIKE %s OR name LIKE %s OR company LIKE %s)';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}
		$sql = 'SELECT COUNT(*) FROM ' . self::table() . ' WHERE ' . implode( ' AND ', $where );
		if ( $params ) {
			return (int) $wpdb->get_var( $wpdb->prepare( $sql, $params ) );
		}
		return (int) $wpdb->get_var( $sql );
	}

	/**
	 * Count contacts matching optional status.
	 *
	 * @param string $status Optional status.
	 * @return int
	 */
	public static function count( $status = '' ) {
		global $wpdb;
		if ( $status ) {
			return (int) $wpdb->get_var(
				$wpdb->prepare( 'SELECT COUNT(*) FROM ' . self::table() . ' WHERE status = %s', $status )
			);
		}
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::table() );
	}

	/**
	 * Update a contact's status.
	 *
	 * @param int    $id     Contact ID.
	 * @param string $status New status.
	 */
	public static function set_status( $id, $status ) {
		global $wpdb;
		$wpdb->update( self::table(), array( 'status' => $status ), array( 'id' => (int) $id ) );
	}

	/**
	 * Delete a contact.
	 *
	 * @param int $id Contact ID.
	 */
	public static function delete( $id ) {
		global $wpdb;
		$wpdb->delete( self::table(), array( 'id' => (int) $id ) );
	}

	/**
	 * Import contacts from a CSV file path.
	 *
	 * Expected/auto-mapped headers: name, email, company, website, phone, industry.
	 *
	 * @param string $file Path to uploaded CSV.
	 * @return array { imported, skipped, errors }
	 */
	public static function import_csv( $file ) {
		$result = array(
			'imported' => 0,
			'skipped'  => 0,
			'errors'   => array(),
		);
		if ( ! file_exists( $file ) || ! is_readable( $file ) ) {
			$result['errors'][] = __( 'File not readable.', 'metaviz-outreach' );
			return $result;
		}
		$handle = fopen( $file, 'r' );
		if ( ! $handle ) {
			$result['errors'][] = __( 'Could not open file.', 'metaviz-outreach' );
			return $result;
		}

		$header = fgetcsv( $handle );
		if ( ! $header ) {
			fclose( $handle );
			$result['errors'][] = __( 'Empty CSV.', 'metaviz-outreach' );
			return $result;
		}
		// Normalize header -> column index map.
		$map = array();
		foreach ( $header as $i => $col ) {
			$key = strtolower( trim( preg_replace( '/[^a-z0-9]+/i', '_', $col ), '_' ) );
			$map[ $key ] = $i;
		}
		// Accept some aliases.
		$aliases = array(
			'email'   => array( 'email', 'email_address', 'e_mail' ),
			'name'    => array( 'name', 'full_name', 'contact_name', 'contact' ),
			'company' => array( 'company', 'company_name', 'business', 'organization' ),
			'website' => array( 'website', 'url', 'site', 'domain' ),
			'phone'   => array( 'phone', 'phone_number', 'mobile', 'tel' ),
			'industry'=> array( 'industry', 'category', 'niche', 'sector' ),
		);
		$resolve = function( $field ) use ( $map, $aliases ) {
			foreach ( $aliases[ $field ] as $a ) {
				if ( isset( $map[ $a ] ) ) {
					return $map[ $a ];
				}
			}
			return null;
		};
		$idx = array();
		foreach ( array_keys( $aliases ) as $field ) {
			$idx[ $field ] = $resolve( $field );
		}
		if ( null === $idx['email'] ) {
			fclose( $handle );
			$result['errors'][] = __( 'CSV must contain an "email" column.', 'metaviz-outreach' );
			return $result;
		}

		while ( ( $rowdata = fgetcsv( $handle ) ) !== false ) {
			$get = function( $field ) use ( $rowdata, $idx ) {
				$i = $idx[ $field ];
				return ( null !== $i && isset( $rowdata[ $i ] ) ) ? trim( $rowdata[ $i ] ) : '';
			};
			$data = array(
				'email'    => $get( 'email' ),
				'name'     => $get( 'name' ),
				'company'  => $get( 'company' ),
				'website'  => $get( 'website' ),
				'phone'    => $get( 'phone' ),
				'industry' => $get( 'industry' ),
				'source'   => 'csv',
			);
			if ( self::upsert( $data ) ) {
				$result['imported']++;
			} else {
				$result['skipped']++;
			}
		}
		fclose( $handle );
		return $result;
	}

	/**
	 * Field aliases used for auto-guessing the column mapping.
	 *
	 * @return array field => array of accepted header keys.
	 */
	public static function field_aliases() {
		return array(
			'email'    => array( 'email', 'email_address', 'e_mail', 'mail' ),
			'name'     => array( 'name', 'full_name', 'contact_name', 'contact', 'first_name' ),
			'company'  => array( 'company', 'company_name', 'business', 'organization', 'org' ),
			'website'  => array( 'website', 'url', 'site', 'domain', 'web' ),
			'phone'    => array( 'phone', 'phone_number', 'mobile', 'tel', 'telephone' ),
			'industry' => array( 'industry', 'category', 'niche', 'sector', 'type' ),
		);
	}

	/**
	 * Normalize a header label into a comparison key.
	 *
	 * @param string $col Header label.
	 * @return string
	 */
	protected static function header_key( $col ) {
		return strtolower( trim( preg_replace( '/[^a-z0-9]+/i', '_', (string) $col ), '_' ) );
	}

	/**
	 * Read the header row + a few preview rows from a CSV file.
	 *
	 * @param string $file  File path.
	 * @param int    $limit Preview rows.
	 * @return array { header: array, rows: array }
	 */
	public static function read_preview( $file, $limit = 5 ) {
		$out = array( 'header' => array(), 'rows' => array() );
		if ( ! file_exists( $file ) || ! ( $handle = fopen( $file, 'r' ) ) ) {
			return $out;
		}
		$header = fgetcsv( $handle );
		if ( $header ) {
			$out['header'] = $header;
			$n = 0;
			while ( $n < $limit && ( $row = fgetcsv( $handle ) ) !== false ) {
				$out['rows'][] = $row;
				$n++;
			}
		}
		fclose( $handle );
		return $out;
	}

	/**
	 * Auto-guess a field => column-index mapping from a header row.
	 *
	 * @param array $header Header columns.
	 * @return array field => int|null
	 */
	public static function guess_mapping( $header ) {
		$keys = array();
		foreach ( $header as $i => $col ) {
			$keys[ self::header_key( $col ) ] = $i;
		}
		$map = array();
		foreach ( self::field_aliases() as $field => $aliases ) {
			$map[ $field ] = null;
			foreach ( $aliases as $a ) {
				if ( isset( $keys[ $a ] ) ) {
					$map[ $field ] = (int) $keys[ $a ];
					break;
				}
			}
		}
		return $map;
	}

	/**
	 * Import contacts using an explicit field => column-index mapping.
	 *
	 * @param string $file   File path.
	 * @param array  $map    field => int column index (email required).
	 * @param array  $custom int column index => custom variable name (uppercased).
	 * @return array { imported, skipped, errors }
	 */
	public static function import_with_mapping( $file, array $map, array $custom = array() ) {
		$result = array( 'imported' => 0, 'skipped' => 0, 'errors' => array() );
		if ( ! isset( $map['email'] ) || null === $map['email'] || $map['email'] < 0 ) {
			$result['errors'][] = __( 'Email column must be mapped.', 'metaviz-outreach' );
			return $result;
		}
		if ( ! file_exists( $file ) || ! ( $handle = fopen( $file, 'r' ) ) ) {
			$result['errors'][] = __( 'File not readable.', 'metaviz-outreach' );
			return $result;
		}
		fgetcsv( $handle ); // skip header.

		$get = function( $row, $field ) use ( $map ) {
			if ( ! isset( $map[ $field ] ) || null === $map[ $field ] || $map[ $field ] < 0 ) {
				return '';
			}
			$i = (int) $map[ $field ];
			return isset( $row[ $i ] ) ? trim( $row[ $i ] ) : '';
		};

		// Columns already used by standard fields — don't double-import as custom.
		$used = array_filter( $map, function( $v ) { return null !== $v && $v >= 0; } );
		$used = array_map( 'intval', array_values( $used ) );

		while ( ( $row = fgetcsv( $handle ) ) !== false ) {
			$data = array(
				'email'    => $get( $row, 'email' ),
				'name'     => $get( $row, 'name' ),
				'company'  => $get( $row, 'company' ),
				'website'  => $get( $row, 'website' ),
				'phone'    => $get( $row, 'phone' ),
				'industry' => $get( $row, 'industry' ),
				'source'   => 'csv',
			);
			// Custom fields → meta.
			$meta = array();
			foreach ( $custom as $i => $var ) {
				$i = (int) $i;
				if ( '' === $var || in_array( $i, $used, true ) ) {
					continue;
				}
				$val = isset( $row[ $i ] ) ? trim( $row[ $i ] ) : '';
				if ( '' !== $val ) {
					$meta[ $var ] = $val;
				}
			}
			if ( $meta ) {
				$data['meta'] = $meta;
			}
			if ( self::upsert( $data ) ) {
				$result['imported']++;
			} else {
				$result['skipped']++;
			}
		}
		fclose( $handle );
		return $result;
	}
}
