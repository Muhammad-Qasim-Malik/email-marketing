<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Detect a contact's industry to pick the most relevant template.
 */
class MVO_Industry_Detector {

	/**
	 * Keyword sets per industry (checked against website text + company name).
	 *
	 * @return array
	 */
	protected static function keywords() {
		return array(
			'agency'        => array( 'agency', 'marketing', 'advertising', 'branding', 'creative studio', 'seo services', 'digital agency' ),
			'directory'     => array( 'directory', 'listings', 'business listing', 'find a', 'browse members', 'member directory', 'classifieds' ),
			'medical'       => array( 'clinic', 'hospital', 'doctor', 'dental', 'dentist', 'health', 'patient', 'medical', 'physician', 'wellness' ),
			'real_estate'   => array( 'real estate', 'realtor', 'property', 'homes for sale', 'listings', 'mls', 'apartments', 'realty' ),
			'law_firm'      => array( 'law firm', 'attorney', 'lawyer', 'legal services', 'litigation', 'counsel', 'solicitor' ),
			'saas'          => array( 'saas', 'software', 'platform', 'dashboard', 'api', 'free trial', 'pricing plans', 'cloud' ),
			'ecommerce'     => array( 'shop', 'store', 'cart', 'checkout', 'buy now', 'add to cart', 'products', 'free shipping' ),
			'education'     => array( 'school', 'university', 'college', 'courses', 'students', 'enroll', 'academy', 'learning' ),
			'nonprofit'     => array( 'nonprofit', 'non-profit', 'donate', 'charity', 'foundation', 'volunteer', 'ngo' ),
			'local_business'=> array( 'restaurant', 'salon', 'plumber', 'electrician', 'cafe', 'near you', 'book appointment', 'opening hours' ),
		);
	}

	/**
	 * Map a detected industry slug to a template category we ship.
	 * Industries without a dedicated template fall back to generic.
	 *
	 * @param string $industry Detected industry slug.
	 * @return string
	 */
	public static function template_category( $industry ) {
		$has_template = array( 'generic', 'agency', 'directory', 'medical' );
		$industry     = strtolower( str_replace( array( ' ', '-' ), '_', (string) $industry ) );
		return in_array( $industry, $has_template, true ) ? $industry : 'generic';
	}

	/**
	 * Detect industry for a contact.
	 *
	 * Priority: explicit industry field -> website keyword scan -> generic.
	 *
	 * @param object $contact Contact row.
	 * @return string Industry slug.
	 */
	public static function detect( $contact ) {
		// 1. Explicit CSV industry.
		if ( ! empty( $contact->industry ) ) {
			return strtolower( str_replace( array( ' ', '-' ), '_', $contact->industry ) );
		}

		// 2. Keyword scan of website + company name.
		$haystack = strtolower( $contact->company . ' ' );
		if ( ! empty( $contact->website ) ) {
			$haystack .= ' ' . MVO_Website_Scanner::get_text( $contact->website );
		}
		if ( trim( $haystack ) ) {
			$best   = '';
			$scores = array();
			foreach ( self::keywords() as $industry => $words ) {
				$count = 0;
				foreach ( $words as $w ) {
					$count += substr_count( $haystack, $w );
				}
				if ( $count > 0 ) {
					$scores[ $industry ] = $count;
				}
			}
			if ( $scores ) {
				arsort( $scores );
				$best = key( $scores );
				return $best;
			}
		}

		// 3. Fallback.
		return 'generic';
	}
}
