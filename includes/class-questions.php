<?php
/**
 * Question sets: the questions each Application type asks, in one place.
 *
 * Each set is a list of steps; each step a list of questions. A question has
 * a key, a label, a kind (text, email, tel, textarea, select, checkbox),
 * whether it's required, a length cap, an autocomplete hint, and, for
 * selects, its allowed options. The built-in form renders from this and the submission route
 * validates against it, so the two can't drift.
 *
 * Foster, Rehoming and Volunteer add their own sets here (roadmap steps 3–5).
 * Sites change the wording with the `purrfect_match_questions` filter.
 *
 * @package PurrfectMatch
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Question sets per Application type.
 */
class Purrfect_Match_Questions {

	/** Application type: adopting one or more Pets. */
	const TYPE_ADOPTION = 'adoption';

	/**
	 * The question set for an Application type, as steps of questions.
	 *
	 * @param string $type Application type.
	 * @return array Step key => array( 'title' => string, 'questions' => array ).
	 */
	public static function for_type( $type ) {
		$sets = array(
			self::TYPE_ADOPTION => self::adoption(),
		);
		$set  = isset( $sets[ $type ] ) ? $sets[ $type ] : array();

		/**
		 * Filter an Application type's question set (labels, help text, options).
		 *
		 * @param array  $set  Steps of questions.
		 * @param string $type Application type.
		 */
		return function_exists( 'apply_filters' ) ? apply_filters( 'purrfect_match_questions', $set, $type ) : $set;
	}

	/**
	 * Every question of a set, keyed by question key.
	 *
	 * @param string $type Application type.
	 * @return array
	 */
	public static function flat( $type ) {
		$out = array();
		foreach ( self::for_type( $type ) as $step ) {
			foreach ( $step['questions'] as $question ) {
				$out[ $question['key'] ] = $question;
			}
		}
		return $out;
	}

	/**
	 * One question, with defaults filled in.
	 *
	 * @param string $key   Answer key.
	 * @param string $label Label shown to the applicant.
	 * @param array  $more  kind, required, max, options, help, autocomplete.
	 * @return array
	 */
	protected static function question( $key, $label, array $more = array() ) {
		return array_merge(
			array(
				'key'      => $key,
				'label'    => $label,
				'kind'     => 'text',
				'required' => true,
				'max'      => 200,
				'options'  => array(),
				'help'     => '',
				// HTML autocomplete token, so browsers can fill contact details.
				'autocomplete' => '',
			),
			$more
		);
	}

	/**
	 * Default Adoption questions: contact details, home, household and other
	 * pets, experience, agreement.
	 *
	 * @return array
	 */
	protected static function adoption() {
		return array(
			'about' => array(
				'title'     => __( 'About you', 'purrfect-match' ),
				'questions' => array(
					self::question( 'first_name', __( 'First name', 'purrfect-match' ), array( 'max' => 100, 'autocomplete' => 'given-name' ) ),
					self::question( 'last_name', __( 'Last name', 'purrfect-match' ), array( 'max' => 100, 'autocomplete' => 'family-name' ) ),
					self::question( 'email', __( 'Email', 'purrfect-match' ), array( 'kind' => 'email', 'autocomplete' => 'email' ) ),
					self::question( 'phone', __( 'Phone', 'purrfect-match' ), array( 'kind' => 'tel', 'max' => 40, 'autocomplete' => 'tel' ) ),
					self::question( 'city', __( 'City', 'purrfect-match' ), array( 'max' => 100, 'autocomplete' => 'address-level2' ) ),
				),
			),
			'home'  => array(
				'title'     => __( 'Home', 'purrfect-match' ),
				'questions' => array(
					self::question(
						'home_type',
						__( 'Type of home', 'purrfect-match' ),
						array(
							'kind'    => 'select',
							'options' => array(
								'house'     => __( 'House', 'purrfect-match' ),
								'apartment' => __( 'Apartment', 'purrfect-match' ),
								'condo'     => __( 'Condo or townhouse', 'purrfect-match' ),
								'mobile'    => __( 'Mobile home', 'purrfect-match' ),
								'other'     => __( 'Other', 'purrfect-match' ),
							),
						)
					),
					self::question(
						'own_rent',
						__( 'Do you own or rent?', 'purrfect-match' ),
						array(
							'kind'    => 'select',
							'options' => array(
								'own'  => __( 'Own', 'purrfect-match' ),
								'rent' => __( 'Rent', 'purrfect-match' ),
							),
						)
					),
					self::question(
						'landlord_ok',
						__( 'If you rent, does your landlord allow pets?', 'purrfect-match' ),
						array(
							'kind'     => 'select',
							'required' => false,
							'options'  => array(
								'yes' => __( 'Yes', 'purrfect-match' ),
								'no'  => __( 'Not yet confirmed', 'purrfect-match' ),
							),
						)
					),
					self::question( 'household', __( 'Who lives with you?', 'purrfect-match' ), array( 'kind' => 'textarea', 'max' => 1000, 'help' => __( 'Adults and children, with children\'s ages.', 'purrfect-match' ) ) ),
					self::question( 'other_pets', __( 'Other pets at home', 'purrfect-match' ), array( 'kind' => 'textarea', 'max' => 1000, 'required' => false ) ),
					self::question( 'experience', __( 'Your experience with pets', 'purrfect-match' ), array( 'kind' => 'textarea', 'max' => 1000, 'required' => false ) ),
					self::question( 'why', __( 'Why these pets?', 'purrfect-match' ), array( 'kind' => 'textarea', 'max' => 2000 ) ),
				),
			),
			'review' => array(
				'title'     => __( 'Review', 'purrfect-match' ),
				'questions' => array(
					self::question( 'agreement', __( 'I confirm these answers are true.', 'purrfect-match' ), array( 'kind' => 'checkbox', 'max' => 1 ) ),
				),
			),
		);
	}
}
