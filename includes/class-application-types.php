<?php
/**
 * Application types: everything that differs between adopting and fostering,
 * in one place. Settings, forms, emails, the staff list and the submission
 * route all read a type from here.
 *
 * To add a type (Rehoming and Volunteer are next, roadmap steps 4–5), add its
 * definition here and its questions to Purrfect_Match_Questions::defaults(),
 * and offer its form somewhere: [purrfect_match_form type="…"] works at once.
 *
 * @package PurrfectMatch
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The definition of each Application type.
 */
class Purrfect_Match_Application_Types {

	/**
	 * Every type, in the order staff see them.
	 *
	 * @return string[]
	 */
	public static function all() {
		return array( Purrfect_Match_Questions::TYPE_ADOPTION, Purrfect_Match_Questions::TYPE_FOSTER );
	}

	/**
	 * One type's definition, or null for an unknown one. Texts are
	 * translated, so not before `init`.
	 *
	 * - label:          its name in the staff list.
	 * - form_name:      what the form on its own page calls itself.
	 * - apply:          the button to its hosted form.
	 * - paused_setting: the setting that holds its paused message.
	 * - paused:         that message's default.
	 * - shortlist:      applies for the visitor's Shortlist, so needs at least
	 *                   one Pet, takes as many as the site allows, and can't
	 *                   name a locked Adoption pending one (which only an approved
	 *                   adoption makes a Pet). Otherwise one Pet or none.
	 * - too_many:       said when it names more than one Pet but may not.
	 * - settings:       its own settings on the Applications screen, as
	 *                   suffix => array( label, field type, description ).
	 * - emails:         sentences for the staff and applicant emails, with
	 *                   Pets named and (…_no_pet) without. Null: the same.
	 *
	 * @param string $type Application type.
	 * @return array|null
	 */
	public static function get( $type ) {
		if ( Purrfect_Match_Questions::TYPE_ADOPTION === $type ) {
			return self::adoption();
		}
		return Purrfect_Match_Questions::TYPE_FOSTER === $type ? self::foster() : null;
	}

	/**
	 * A type's settings with their defaults, by option key.
	 *
	 * @param string $type Application type.
	 * @return array
	 */
	public static function setting_defaults( $type ) {
		$definition = self::get( $type );
		return array(
			$type . '_form_mode'          => Purrfect_Match_Settings::FORM_MODE_LINK,
			$type . '_form_url'           => '',
			$type . '_prefill_param'      => '',
			$definition['paused_setting'] => $definition['paused'],
			$type . '_recipients'         => '',
			$type . '_wording'            => array(),
		);
	}

	/**
	 * A type's submitted settings, cleaned.
	 *
	 * @param string $type  Application type.
	 * @param array  $input The submitted settings form.
	 * @return array Option key => value.
	 */
	public static function sanitize_settings( $type, array $input ) {
		$out        = self::setting_defaults( $type );
		$paused_key = self::get( $type )['paused_setting'];
		$text       = static function ( $key ) use ( $input ) {
			return isset( $input[ $key ] ) && is_scalar( $input[ $key ] ) ? (string) $input[ $key ] : '';
		};
		$mode = $text( $type . '_form_mode' );
		if ( in_array( $mode, Purrfect_Match_Settings::form_modes(), true ) ) {
			$out[ $type . '_form_mode' ] = $mode;
		}
		$out[ $type . '_form_url' ]      = esc_url_raw( $text( $type . '_form_url' ) );
		$out[ $type . '_prefill_param' ] = trim( mb_substr( sanitize_text_field( $text( $type . '_prefill_param' ) ), 0, 100 ) ); // Cut, then trim; encoded where used.
		$paused                          = sanitize_text_field( $text( $paused_key ) );
		if ( '' !== $paused ) {
			$out[ $paused_key ] = $paused;
		}
		$out[ $type . '_recipients' ] = implode( ', ', Purrfect_Match_Settings::parse_recipients( $text( $type . '_recipients' ) ) );
		$out[ $type . '_wording' ]    = Purrfect_Match_Settings::sanitize_wording( $type, isset( $input[ $type . '_wording' ] ) ? $input[ $type . '_wording' ] : array() );
		return $out;
	}

	/**
	 * A type's settings fields, by option key.
	 *
	 * @param string $type Application type.
	 * @return array Option key => array( label, field type, description ).
	 */
	public static function settings_fields( $type ) {
		$definition = self::get( $type );
		$fields     = array();
		foreach ( $definition['settings'] as $suffix => $field ) {
			$fields[ 'paused_message' === $suffix ? $definition['paused_setting'] : $type . '_' . $suffix ] = $field;
		}
		return $fields;
	}

	/**
	 * Adopting one or more Pets.
	 *
	 * @return array
	 */
	protected static function adoption() {
		return array(
			'label'          => __( 'Adoption', 'purrfect-match' ),
			'form_name'      => __( 'Adoption application', 'purrfect-match' ),
			'apply'          => __( 'Apply to adopt', 'purrfect-match' ),
			'paused_setting' => 'applications_paused_message', // From before there were other types.
			'paused'         => __( 'Applications are paused right now. Please check back soon.', 'purrfect-match' ),
			'shortlist'      => true,
			'too_many'       => '',
			// The Adoption form URL is a Listing setting: it works without Applications.
			'settings'       => array(
				'form_mode'     => array( __( 'Adoption form', 'purrfect-match' ), 'form_mode', __( 'Off pauses applications and shows your message. Link sends visitors to your Adoption form URL. Built-in opens a step-by-step application in the Widget and keeps each one as a private Application on this site.', 'purrfect-match' ) ),
				'paused_message' => array( __( 'Adoption paused message', 'purrfect-match' ), 'text', __( 'Shown instead of Apply while the Adoption form is Off.', 'purrfect-match' ) ),
				'prefill_param' => array( __( 'Hosted form prefill field', 'purrfect-match' ), 'text', __( 'Link mode only. The query parameter your form uses to prefill a field, e.g. prefill_Pets for an Airtable field named Pets, or entry.1234567 for Google Forms. Apply then fills it with the selected pets, as "Name (ID 123), …". Leave empty to open the form unprefilled.', 'purrfect-match' ) ),
				'wording'       => array( __( 'Adoption questions', 'purrfect-match' ), 'wording', __( 'Change how each question in the built-in Adoption form is worded. Leave a box empty to keep the default (shown in grey). Questions and choices themselves can\'t be added or removed.', 'purrfect-match' ) ),
				'recipients'    => array( __( 'Email new Adoption applications to', 'purrfect-match' ), 'text', __( 'Up to 5 addresses, separated by commas. Empty: the site admin email. Emails name the applicant and pets and link here; the answers stay on this site.', 'purrfect-match' ) ),
			),
			'emails'         => array(
				/* translators: 1: applicant's name, 2: comma-separated pet names. */
				'subject'        => __( 'New adoption application: %1$s (%2$s)', 'purrfect-match' ),
				/* translators: 1: applicant's name, 2: comma-separated pet names. */
				'staff'          => __( '%1$s applied to adopt %2$s.', 'purrfect-match' ),
				/* translators: 1: comma-separated pet names, 2: rescue (site) name. */
				'thanks'         => __( 'Thank you for applying to adopt %1$s. %2$s has received your application and will be in touch by email.', 'purrfect-match' ),
				'subject_no_pet' => null,
				'staff_no_pet'   => null,
				'thanks_no_pet'  => null,
			),
		);
	}

	/**
	 * Offering to foster, for one Pet or whoever needs it.
	 *
	 * @return array
	 */
	protected static function foster() {
		return array(
			'label'          => __( 'Foster', 'purrfect-match' ),
			'form_name'      => __( 'Foster application', 'purrfect-match' ),
			'apply'          => __( 'Apply to foster', 'purrfect-match' ),
			'paused_setting' => 'foster_paused_message',
			'paused'         => __( 'Foster applications are paused right now. Please check back soon.', 'purrfect-match' ),
			'shortlist'      => false,
			'too_many'       => __( 'A foster application can name one pet at most.', 'purrfect-match' ),
			'settings'       => array(
				'form_mode'     => array( __( 'Foster form', 'purrfect-match' ), 'form_mode', __( 'Off pauses foster applications and shows the Foster paused message. Link sends visitors to your Foster form URL. Built-in shows a step-by-step application on this site and keeps each one as a private Application. A foster application can name one pet, or none.', 'purrfect-match' ) ),
				'form_url'      => array( __( 'Foster form URL', 'purrfect-match' ), 'url', __( 'Link mode only. Your hosted foster form, opened with ?pet=Name&pet_id=… when a visitor offers to foster a particular pet.', 'purrfect-match' ) ),
				'prefill_param' => array( __( 'Foster form prefill field', 'purrfect-match' ), 'text', __( 'Link mode only. As the Adoption prefill field, for your foster form. Leave empty to open the form unprefilled.', 'purrfect-match' ) ),
				'paused_message' => array( __( 'Foster paused message', 'purrfect-match' ), 'text', __( 'Shown instead of the foster form while the Foster form is Off.', 'purrfect-match' ) ),
				'wording'       => array( __( 'Foster questions', 'purrfect-match' ), 'wording', __( 'Change how each question in the built-in Foster form is worded. Leave a box empty to keep the default (shown in grey). Questions and choices themselves can\'t be added or removed.', 'purrfect-match' ) ),
				'recipients'    => array( __( 'Email new Foster applications to', 'purrfect-match' ), 'text', __( 'Up to 5 addresses, separated by commas. Empty: the site admin email.', 'purrfect-match' ) ),
			),
			'emails'         => array(
				/* translators: 1: applicant's name, 2: pet name. */
				'subject'        => __( 'New foster application: %1$s (%2$s)', 'purrfect-match' ),
				/* translators: 1: applicant's name, 2: pet name. */
				'staff'          => __( '%1$s offered to foster %2$s.', 'purrfect-match' ),
				/* translators: 1: pet name, 2: rescue (site) name. */
				'thanks'         => __( 'Thank you for offering to foster %1$s. %2$s has received your application and will be in touch by email.', 'purrfect-match' ),
				/* translators: %s: applicant's name. */
				'subject_no_pet' => __( 'New foster application: %s', 'purrfect-match' ),
				/* translators: %s: applicant's name. */
				'staff_no_pet'   => __( '%s offered to foster.', 'purrfect-match' ),
				/* translators: %s: rescue (site) name. */
				'thanks_no_pet'  => __( 'Thank you for offering to foster. %s has received your application and will be in touch by email.', 'purrfect-match' ),
			),
		);
	}
}
