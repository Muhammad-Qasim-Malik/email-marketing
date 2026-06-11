<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Template engine: default + custom templates and variable replacement.
 */
class MVO_Templates {

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'mvo_templates';
	}

	/**
	 * Built-in default templates keyed by industry category (from spec).
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'generic' => array(
				'name'    => __( 'Generic', 'metaviz-outreach' ),
				'subject' => 'Quick Question About {COMPANY_NAME}',
				'body'    => "Hi {CONTACT_NAME},\n\nI came across {COMPANY_NAME} and reviewed your website.\n\nAt {SENDER_COMPANY}, we help businesses improve their online presence through website development, automation and digital solutions.\n\nI would love to share a few ideas that may help improve your online growth.\n\nWould you be open to a quick conversation?\n\nBest Regards,\n{SENDER_NAME}",
			),
			'agency'  => array(
				'name'    => __( 'Agency', 'metaviz-outreach' ),
				'subject' => 'Ideas for Growing {COMPANY_NAME}',
				'body'    => "Hi {CONTACT_NAME},\n\nI recently reviewed your agency website and noticed opportunities that may help improve lead generation and client acquisition.\n\nAt {SENDER_COMPANY}, we work with businesses looking to improve conversion rates and digital performance.\n\nWould you be open to discussing a few ideas?\n\nBest Regards,\n{SENDER_NAME}",
			),
			'directory' => array(
				'name'    => __( 'Directory', 'metaviz-outreach' ),
				'subject' => 'Directory Growth Ideas for {COMPANY_NAME}',
				'body'    => "Hi {CONTACT_NAME},\n\nI came across your directory platform and noticed opportunities related to member engagement, search experience and platform growth.\n\nAt {SENDER_COMPANY}, we specialize in directory solutions and community-driven platforms.\n\nWould you be available for a brief discussion?\n\nBest Regards,\n{SENDER_NAME}",
			),
			'medical' => array(
				'name'    => __( 'Medical', 'metaviz-outreach' ),
				'subject' => 'Website Improvement Ideas for {COMPANY_NAME}',
				'body'    => "Hi {CONTACT_NAME},\n\nWhile reviewing your website, I noticed opportunities that may help improve patient engagement and lead generation.\n\nWe help healthcare organizations improve their digital presence through modern website and automation solutions.\n\nWould you be interested in learning more?\n\nBest Regards,\n{SENDER_NAME}",
			),
		);
	}

	/**
	 * Get a template for a category. Custom DB template (latest) wins over default.
	 *
	 * @param string $category Industry category slug.
	 * @return array { subject, body }
	 */
	public static function for_category( $category ) {
		global $wpdb;
		$category = $category ? strtolower( $category ) : 'generic';
		$custom   = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT subject, body FROM ' . self::table() . ' WHERE category = %s ORDER BY id DESC LIMIT 1',
				$category
			),
			ARRAY_A
		);
		if ( $custom ) {
			return $custom;
		}
		$defaults = self::defaults();
		if ( isset( $defaults[ $category ] ) ) {
			return array(
				'subject' => $defaults[ $category ]['subject'],
				'body'    => $defaults[ $category ]['body'],
			);
		}
		return array(
			'subject' => $defaults['generic']['subject'],
			'body'    => $defaults['generic']['body'],
		);
	}

	/**
	 * Get a custom template by ID.
	 *
	 * @param int $id Template ID.
	 * @return object|null
	 */
	public static function get( $id ) {
		global $wpdb;
		return $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE id = %d', $id )
		);
	}

	/**
	 * List custom templates.
	 *
	 * @return array
	 */
	public static function all_custom() {
		global $wpdb;
		return $wpdb->get_results( 'SELECT * FROM ' . self::table() . ' ORDER BY id DESC' );
	}

	/**
	 * Save a custom template.
	 *
	 * @param array $data { id?, name, category, subject, body }
	 * @return int Template ID.
	 */
	public static function save( array $data ) {
		global $wpdb;
		$row = array(
			'name'     => sanitize_text_field( $data['name'] ),
			'category' => strtolower( sanitize_text_field( $data['category'] ) ),
			'subject'  => wp_kses_post( $data['subject'] ),
			'body'     => wp_kses_post( $data['body'] ),
			'is_custom'=> 1,
		);
		if ( ! empty( $data['id'] ) ) {
			$wpdb->update( self::table(), $row, array( 'id' => (int) $data['id'] ) );
			return (int) $data['id'];
		}
		$row['created_at'] = current_time( 'mysql' );
		$wpdb->insert( self::table(), $row );
		return (int) $wpdb->insert_id;
	}

	/**
	 * Delete a custom template.
	 *
	 * @param int $id Template ID.
	 */
	public static function delete( $id ) {
		global $wpdb;
		$wpdb->delete( self::table(), array( 'id' => (int) $id ) );
	}

	/**
	 * Build the variable map for a contact.
	 *
	 * @param object $contact  Contact row.
	 * @param array  $settings Settings array.
	 * @return array
	 */
	public static function variables( $contact, $settings ) {
		$vars = array(
			'{COMPANY_NAME}'   => $contact->company ? $contact->company : __( 'your company', 'metaviz-outreach' ),
			'{CONTACT_NAME}'   => $contact->name ? $contact->name : __( 'there', 'metaviz-outreach' ),
			'{WEBSITE_URL}'    => $contact->website,
			'{EMAIL}'          => $contact->email,
			'{PHONE}'          => $contact->phone,
			'{INDUSTRY}'       => $contact->industry,
			'{CURRENT_DATE}'   => date_i18n( get_option( 'date_format' ) ),
			'{SENDER_NAME}'    => isset( $settings['sender_name'] ) ? $settings['sender_name'] : '',
			'{SENDER_COMPANY}' => isset( $settings['sender_company'] ) ? $settings['sender_company'] : '',
		);
		// Custom fields imported from CSV become {VARNAME} placeholders.
		foreach ( MVO_Contacts::meta( $contact ) as $key => $value ) {
			$vars[ '{' . strtoupper( $key ) . '}' ] = $value;
		}
		return $vars;
	}

	/**
	 * Replace placeholders in a string.
	 *
	 * Conditional blocks are resolved first, then the remaining {TOKENS} are
	 * substituted, so a line that depends on an empty variable can be dropped
	 * entirely (see self::apply_conditionals()).
	 *
	 * @param string $text     Text with placeholders.
	 * @param object $contact  Contact row.
	 * @param array  $settings Settings.
	 * @return string
	 */
	public static function render( $text, $contact, $settings ) {
		$vars = self::variables( $contact, $settings );
		$text = self::apply_conditionals( (string) $text, $vars );
		return strtr( $text, $vars );
	}

	/**
	 * Resolve conditional blocks before variable substitution.
	 *
	 * Syntax (the condition name is a variable WITHOUT braces):
	 *   {IF LOCATION}Based in {LOCATION}.{ENDIF}
	 *   {IF LOCATION}Based in {LOCATION}.{ELSE}Somewhere great.{ENDIF}
	 *   {IF NOT PHONE}Reply to this email to reach me.{ENDIF}
	 *
	 * A condition is TRUE when the variable resolves to a non-empty value. When
	 * a block collapses to nothing, the trailing line break is consumed too so
	 * an omitted line leaves no blank gap. Blocks may be nested.
	 *
	 * @param string $text Raw template text.
	 * @param array  $vars Variable map ({TOKEN} => value).
	 * @return string
	 */
	private static function apply_conditionals( $text, array $vars ) {
		if ( false === strpos( $text, '{IF' ) ) {
			return $text;
		}
		$pattern = '/\{IF\s+(NOT\s+)?([A-Za-z0-9_]+)\s*\}(.*?)(?:\{ELSE\}(.*?))?\{ENDIF\}([ \t]*\r?\n?)/s';
		$prev    = null;
		$guard   = 0;
		// Re-run until stable so nested blocks resolve innermost-first.
		while ( $text !== $prev && $guard < 50 ) {
			$prev  = $text;
			$guard++;
			$text  = preg_replace_callback(
				$pattern,
				function ( $m ) use ( $vars ) {
					$negate  = ! empty( $m[1] );
					$token   = '{' . strtoupper( $m[2] ) . '}';
					$value   = isset( $vars[ $token ] ) ? trim( (string) $vars[ $token ] ) : '';
					$truthy  = ( '' !== $value );
					$show    = $negate ? ! $truthy : $truthy;
					$content = $show ? $m[3] : ( isset( $m[4] ) ? $m[4] : '' );
					$trail   = isset( $m[5] ) ? $m[5] : '';
					// Drop the trailing newline when nothing is left, so the
					// omitted line doesn't survive as a blank line.
					if ( '' === trim( $content ) ) {
						return '';
					}
					return $content . $trail;
				},
				$text
			);
		}
		return $text;
	}
}
