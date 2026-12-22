<?php
/**
 * Organization details from Pawlytics: name, about, mission, contact,
 * address and logo, copied through an allow-list (ADR 0008), cached, and
 * printed by the [purrfect_match_org] shortcode.
 *
 * @package Purrfect_Match
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The organization's public details.
 */
class Purrfect_Match_Pawlytics_Org {

	const OPTION    = 'purrfect_match_pawlytics_org';
	const ERROR     = 'purrfect_match_pawlytics_org_error'; // The last refresh's failure code, until one succeeds.
	const SHORTCODE = 'purrfect_match_org';
	const FIELDS    = array( 'logo', 'name', 'about', 'mission', 'phone', 'email', 'website', 'address' );

	/**
	 * Register the shortcode.
	 *
	 * @return void
	 */
	public function hooks() {
		add_shortcode( self::SHORTCODE, array( $this, 'render_shortcode' ) );
	}

	/**
	 * A web (http/https) link, or ''.
	 *
	 * @param mixed $value Raw.
	 * @return string
	 */
	protected static function web_url( $value ) {
		if ( is_array( $value ) && isset( $value['url'] ) ) {
			$value = $value['url'];
		}
		$value = is_string( $value ) ? trim( $value ) : '';
		return 1 === preg_match( '#^https?://[^\s]+$#i', $value ) ? esc_url_raw( $value ) : '';
	}

	/**
	 * Text from the first key present.
	 *
	 * @param array    $data Source.
	 * @param string[] $keys Candidate keys.
	 * @param int      $max  Length cap.
	 * @param bool     $multiline Keep line breaks.
	 * @return string
	 */
	protected static function text( array $data, array $keys, $max, $multiline = false ) {
		foreach ( $keys as $key ) {
			if ( isset( $data[ $key ] ) && is_string( $data[ $key ] ) ) {
				return Purrfect_Match_REST::clean_text( $data[ $key ], $max, $multiline );
			}
		}
		return '';
	}

	/**
	 * The allow-listed details from a /organization answer. The address shape
	 * isn't in the API description, so common key names are tried.
	 *
	 * @param mixed $data Decoded answer.
	 * @return array|null Null when there is no organization name.
	 */
	public static function map( $data ) {
		if ( is_array( $data ) && isset( $data['organization'] ) && is_array( $data['organization'] ) ) {
			$data = $data['organization'];
		}
		if ( ! is_array( $data ) ) {
			return null;
		}
		$name = self::text( $data, array( 'name' ), 200 );
		if ( '' === $name ) {
			return null;
		}
		$email = self::text( $data, array( 'email' ), 200 );
		$email = is_email( $email ) ? $email : '';

		$address = array();
		$raw     = isset( $data['primary_address'] ) ? $data['primary_address'] : null;
		if ( is_string( $raw ) ) {
			$address['street'] = Purrfect_Match_REST::clean_text( $raw, 300 );
		} elseif ( is_array( $raw ) ) {
			$street = array_filter(
				array(
					self::text( $raw, array( 'address1', 'address_1', 'line1', 'line_1', 'street', 'street_address' ), 200 ),
					self::text( $raw, array( 'address2', 'address_2', 'line2', 'line_2' ), 200 ),
				)
			);
			$address = array_filter(
				array(
					'street'   => implode( ', ', $street ),
					'locality' => self::text( $raw, array( 'city', 'locality', 'town' ), 100 ),
					'region'   => self::text( $raw, array( 'state', 'region', 'province' ), 100 ),
					'postal'   => self::text( $raw, array( 'postal_code', 'postcode', 'zip', 'zipcode', 'zip_code' ), 20 ),
					'country'  => self::text( $raw, array( 'country', 'country_code' ), 60 ),
				)
			);
		}

		return array(
			'name'    => $name,
			'about'   => self::text( $data, array( 'about' ), 5000, true ),
			'mission' => self::text( $data, array( 'mission_statement', 'mission' ), 5000, true ),
			'phone'   => self::text( $data, array( 'phone', 'phone_number' ), 40 ),
			'email'   => $email,
			'website' => self::web_url( isset( $data['website'] ) ? $data['website'] : '' ),
			'address' => array_filter( $address ),
			'logo'    => self::web_url( isset( $data['logo'] ) ? $data['logo'] : '' ),
		);
	}

	/**
	 * Read the details from Pawlytics and keep them. On any failure the last
	 * good copy stays.
	 *
	 * @return string Result code ('ok' when refreshed).
	 */
	public static function refresh() {
		$response = Purrfect_Match_Pawlytics::request( '/organization' );
		$org      = 'ok' === $response['code'] ? self::map( $response['data'] ) : null;
		if ( null === $org ) {
			$code = 'ok' === $response['code'] ? 'unexpected' : $response['code'];
			update_option( self::ERROR, $code, false );
			return $code;
		}
		$org['time'] = time();
		update_option( self::OPTION, $org, false );
		delete_option( self::ERROR );
		return 'ok';
	}

	/**
	 * The kept details.
	 *
	 * @return array|null
	 */
	public static function get() {
		$org = get_option( self::OPTION );
		if ( ! is_array( $org ) || ! isset( $org['name'] ) || ! is_string( $org['name'] ) || '' === $org['name'] ) {
			return null;
		}
		// Every field present, whatever an older copy held.
		return array_merge( array( 'about' => '', 'mission' => '', 'phone' => '', 'email' => '', 'website' => '', 'address' => array(), 'logo' => '', 'time' => 0 ), $org );
	}

	/**
	 * The address as lines of plain text.
	 *
	 * @param array $address Mapped address.
	 * @return string[]
	 */
	protected static function address_lines( array $address ) {
		$place = trim( implode( ' ', array_filter( array( isset( $address['locality'] ) ? $address['locality'] . ( isset( $address['region'] ) ? ',' : '' ) : '', isset( $address['region'] ) ? $address['region'] : '', isset( $address['postal'] ) ? $address['postal'] : '' ) ) ) );
		return array_values( array_filter( array( isset( $address['street'] ) ? $address['street'] : '', $place, isset( $address['country'] ) ? $address['country'] : '' ) ) );
	}

	/**
	 * [purrfect_match_org show="name,about,..." fallback="..."]: the
	 * organization's details, each only when Pawlytics has it.
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public function render_shortcode( $atts ) {
		$atts     = shortcode_atts( array( 'show' => implode( ',', self::FIELDS ), 'fallback' => '' ), is_array( $atts ) ? $atts : array(), self::SHORTCODE );
		$fallback = '' === (string) $atts['fallback'] ? '' : '<span class="pm-org-fallback">' . esc_html( (string) $atts['fallback'] ) . '</span>';
		$org      = Purrfect_Match_Pawlytics_Sync::source_is_pawlytics() ? self::get() : null;
		if ( null === $org ) {
			return $fallback;
		}
		$show = array_intersect( array_map( 'trim', explode( ',', strtolower( (string) $atts['show'] ) ) ), self::FIELDS );
		$html = '';
		foreach ( $show as $field ) {
			$value = isset( $org[ $field ] ) ? $org[ $field ] : '';
			if ( '' === $value || array() === $value ) {
				continue; // Missing values print nothing.
			}
			switch ( $field ) {
				case 'logo':
					/* translators: %s: organization name. */
					$html .= '<img class="pm-org-logo" src="' . esc_url( $value ) . '" alt="' . esc_attr( sprintf( __( '%s logo', 'purrfect-match' ), $org['name'] ) ) . '" loading="lazy" decoding="async" />';
					break;
				case 'name':
					$html .= '<p class="pm-org-name">' . esc_html( $value ) . '</p>';
					break;
				case 'about':
				case 'mission':
					$html .= '<p class="pm-org-' . esc_attr( $field ) . '">' . nl2br( esc_html( $value ), false ) . '</p>';
					break;
				case 'phone':
					$dial  = (string) preg_replace( '/[^0-9+]/', '', $value );
					$html .= '<p class="pm-org-phone">' . ( '' !== $dial ? '<a href="' . esc_url( 'tel:' . $dial ) . '">' . esc_html( $value ) . '</a>' : esc_html( $value ) ) . '</p>';
					break;
				case 'email':
					$html .= '<p class="pm-org-email"><a href="' . esc_url( 'mailto:' . $value ) . '">' . esc_html( $value ) . '</a></p>';
					break;
				case 'website':
					$html .= '<p class="pm-org-website"><a href="' . esc_url( $value ) . '">' . esc_html( (string) preg_replace( '#^https?://(www\.)?#i', '', untrailingslashit( $value ) ) ) . '</a></p>';
					break;
				case 'address':
					$html .= '<address class="pm-org-address">' . implode( '<br>', array_map( 'esc_html', self::address_lines( $value ) ) ) . '</address>';
					break;
			}
		}
		if ( '' === $html ) {
			return $fallback;
		}
		Purrfect_Match::instance()->enqueue_style();
		return '<div class="pm-wrap pm-org" style="' . esc_attr( Purrfect_Match_Settings::brand_style() ) . '">' . $html . '</div>';
	}

	/**
	 * The publisher for structured data: Pawlytics' details where kept,
	 * else the Organization name and website settings.
	 *
	 * @param array $options Plugin settings.
	 * @return array|null
	 */
	public static function publisher( array $options ) {
		$org  = Purrfect_Match_Pawlytics_Sync::source_is_pawlytics() ? self::get() : null;
		$name = $org ? $org['name'] : Purrfect_Match_REST::clean_text( (string) $options['org_name'], 200 );
		if ( '' === $name ) {
			return null;
		}
		$out  = array( '@type' => 'AnimalShelter', 'name' => $name );
		$site = $org && '' !== $org['website'] ? $org['website'] : (string) $options['org_website'];
		if ( '' !== $site ) {
			$out['url'] = esc_url_raw( $site );
		}
		if ( $org ) {
			if ( '' !== $org['logo'] ) {
				$out['logo'] = $org['logo'];
			}
			if ( '' !== $org['phone'] ) {
				$out['telephone'] = $org['phone'];
			}
			if ( '' !== $org['email'] ) {
				$out['email'] = $org['email'];
			}
			$keys    = array( 'street' => 'streetAddress', 'locality' => 'addressLocality', 'region' => 'addressRegion', 'postal' => 'postalCode', 'country' => 'addressCountry' );
			$address = array();
			foreach ( $keys as $from => $to ) {
				if ( ! empty( $org['address'][ $from ] ) ) {
					$address[ $to ] = $org['address'][ $from ];
				}
			}
			if ( $address ) {
				$out['address'] = array( '@type' => 'PostalAddress' ) + $address;
			}
		}
		return $out;
	}
}
