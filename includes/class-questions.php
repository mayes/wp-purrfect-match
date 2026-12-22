<?php
/**
 * Question sets: the questions each Application type asks, in one place.
 *
 * Each set is a list of steps; each step a list of questions. A question has
 * a key, a label, a kind (text, email, tel, textarea, select, checkbox, and
 * choices: tick any that apply, stored as a list of option keys),
 * whether it's required, a length cap, an autocomplete hint, and, for
 * selects, its allowed options. The built-in form renders from this and the submission route
 * validates against it, so the two can't drift.
 *
 * Adoption and Foster are here; Rehoming and Volunteer add theirs later
 * (roadmap steps 4–5).
 * Sites change the wording in Settings → Applications (labels, help text and
 * choice labels; never keys, kinds or choices), and code can change it with
 * the `purrfect_match_questions` filter, which runs after the saved wording.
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
	/** Application type: offering to foster, for one Pet or whoever needs it. */
	const TYPE_FOSTER = 'foster';

	/**
	 * The question set for an Application type, as steps of questions.
	 *
	 * @param string $type Application type.
	 * @return array Step key => array( 'title' => string, 'questions' => array ).
	 */
	public static function for_type( $type ) {
		$set = self::reword( self::defaults( $type ), $type );

		/**
		 * Filter an Application type's question set (labels, help text, options).
		 *
		 * @param array  $set  Steps of questions.
		 * @param string $type Application type.
		 */
		return function_exists( 'apply_filters' ) ? apply_filters( 'purrfect_match_questions', $set, $type ) : $set;
	}

	/**
	 * An Application type's default question set, before any rewording.
	 *
	 * @param string $type Application type.
	 * @return array
	 */
	public static function defaults( $type ) {
		if ( self::TYPE_ADOPTION === $type ) {
			return self::adoption();
		}
		return self::TYPE_FOSTER === $type ? self::foster() : array();
	}

	/**
	 * Apply the wording saved in settings: labels, help text and choice
	 * labels of known questions only.
	 *
	 * @param array  $set  Steps of questions.
	 * @param string $type Application type.
	 * @return array
	 */
	protected static function reword( array $set, $type ) {
		$options = Purrfect_Match_Settings::get_options();
		$wording = isset( $options[ $type . '_wording' ] ) && is_array( $options[ $type . '_wording' ] ) ? $options[ $type . '_wording' ] : array();
		foreach ( $set as $step_key => $step ) {
			foreach ( $step['questions'] as $i => $question ) {
				$saved = isset( $wording[ $question['key'] ] ) ? $wording[ $question['key'] ] : array();
				foreach ( array( 'label', 'help' ) as $field ) {
					if ( isset( $saved[ $field ] ) && '' !== $saved[ $field ] ) {
						$set[ $step_key ]['questions'][ $i ][ $field ] = $saved[ $field ];
					}
				}
				foreach ( isset( $saved['options'] ) ? $saved['options'] : array() as $value => $label ) {
					if ( isset( $question['options'][ $value ] ) && '' !== $label ) {
						$set[ $step_key ]['questions'][ $i ]['options'][ $value ] = $label;
					}
				}
			}
		}
		return $set;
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
	 * An answer as staff read it: Yes / No for a checkbox, the label of a
	 * select's option, the labels of the choices ticked. Plain text.
	 *
	 * @param array|null $question  The question, when its type still has it.
	 * @param mixed      $value     Stored answer.
	 * @param string     $separator Between choices.
	 * @return string
	 */
	public static function answer_text( $question, $value, $separator = ', ' ) {
		$kind = is_array( $question ) && isset( $question['kind'] ) ? $question['kind'] : '';
		if ( 'choices' === $kind || is_array( $value ) ) {
			$labels = array();
			// An answer stored before the question became "choices" is a list of one.
			$value = is_array( $value ) ? $value : ( is_scalar( $value ) && '' !== (string) $value ? array( $value ) : array() );
			foreach ( $value as $one ) {
				if ( is_scalar( $one ) ) {
					$labels[] = is_array( $question ) && isset( $question['options'][ (string) $one ] ) ? (string) $question['options'][ (string) $one ] : (string) $one;
				}
			}
			return implode( $separator, $labels );
		}
		$value = is_scalar( $value ) ? (string) $value : '';
		if ( 'checkbox' === $kind ) {
			return '1' === $value ? __( 'Yes', 'purrfect-match' ) : __( 'No', 'purrfect-match' );
		}
		if ( 'select' === $kind && isset( $question['options'][ $value ] ) ) {
			return (string) $question['options'][ $value ];
		}
		return $value;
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
	 * Contact questions every type starts with.
	 *
	 * @return array
	 */
	protected static function about_you() {
		return array(
			self::question( 'first_name', __( 'First name', 'purrfect-match' ), array( 'max' => 100, 'autocomplete' => 'given-name' ) ),
			self::question( 'last_name', __( 'Last name', 'purrfect-match' ), array( 'max' => 100, 'autocomplete' => 'family-name' ) ),
			self::question( 'email', __( 'Email', 'purrfect-match' ), array( 'kind' => 'email', 'autocomplete' => 'email' ) ),
			self::question( 'phone', __( 'Phone', 'purrfect-match' ), array( 'kind' => 'tel', 'max' => 40, 'autocomplete' => 'tel' ) ),
			self::question( 'city', __( 'City', 'purrfect-match' ), array( 'max' => 100, 'autocomplete' => 'address-level2' ) ),
		);
	}

	/**
	 * Home questions Adoption and Foster share: type of home, own or rent,
	 * landlord, household.
	 *
	 * @return array
	 */
	protected static function home() {
		return array(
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
		);
	}

	/**
	 * Other pets at home (Adoption and Foster).
	 *
	 * @return array
	 */
	protected static function other_pets() {
		return self::question( 'other_pets', __( 'Other pets at home', 'purrfect-match' ), array( 'kind' => 'textarea', 'max' => 1000, 'required' => false, 'help' => __( 'Species, ages, and whether they\'re spayed or neutered.', 'purrfect-match' ) ) );
	}

	/**
	 * Default Adoption questions: contact details, home, household and other
	 * pets, daily routine, experience, agreement. Rationale and the other
	 * Application types' sets: .scratch/applications/question-sets.md.
	 *
	 * @return array
	 */
	protected static function adoption() {
		return array(
			'about'  => array(
				'title'     => __( 'About you', 'purrfect-match' ),
				'questions' => self::about_you(),
			),
			'home'   => array(
				'title'     => __( 'Home', 'purrfect-match' ),
				'questions' => array_merge(
					self::home(),
					array(
						self::question(
							'household_agree',
							__( 'Is everyone at home on board with adopting?', 'purrfect-match' ),
							array(
								'kind'    => 'select',
								'options' => array(
									'yes'     => __( 'Yes', 'purrfect-match' ),
									'talking' => __( 'We\'re still talking it over', 'purrfect-match' ),
								),
							)
						),
						self::other_pets(),
						self::question(
							'living',
							__( 'Where will the pet live?', 'purrfect-match' ),
							array(
								'kind'    => 'select',
								'options' => array(
									'indoors'    => __( 'Indoors only', 'purrfect-match' ),
									'supervised' => __( 'Indoors, with supervised time outside', 'purrfect-match' ),
									'both'       => __( 'Indoors and outdoors', 'purrfect-match' ),
								),
							)
						),
						self::question(
							'hours_alone',
							__( 'On a typical day, how long would the pet be alone?', 'purrfect-match' ),
							array(
								'kind'    => 'select',
								'options' => array(
									'under_4' => __( 'Under 4 hours', 'purrfect-match' ),
									'4_to_8'  => __( '4 to 8 hours', 'purrfect-match' ),
									'over_8'  => __( 'Over 8 hours', 'purrfect-match' ),
								),
							)
						),
						self::question( 'experience', __( 'Your experience with pets', 'purrfect-match' ), array( 'kind' => 'textarea', 'max' => 1000, 'required' => false ) ),
						self::question( 'vet', __( 'Your current or past vet clinic, if any', 'purrfect-match' ), array( 'max' => 200, 'required' => false ) ),
						self::question( 'why', __( 'Why these pets?', 'purrfect-match' ), array( 'kind' => 'textarea', 'max' => 2000 ) ),
					)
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

	/**
	 * Default Foster questions: contact details, home and household, the
	 * space and kinds of foster on offer, how long, vet trips, experience,
	 * agreement. Pets are optional (at most one). Rationale:
	 * .scratch/applications/question-sets.md.
	 *
	 * @return array
	 */
	protected static function foster() {
		return array(
			'about'  => array(
				'title'     => __( 'About you', 'purrfect-match' ),
				'questions' => self::about_you(),
			),
			'home'   => array(
				'title'     => __( 'Home', 'purrfect-match' ),
				'questions' => array_merge(
					self::home(),
					array(
						self::other_pets(),
						self::question(
							'space',
							__( 'Do you have a room or area you can close off for a foster?', 'purrfect-match' ),
							array(
								'kind'    => 'select',
								'options' => array(
									'yes' => __( 'Yes', 'purrfect-match' ),
									'no'  => __( 'No', 'purrfect-match' ),
								),
							)
						),
						self::question(
							'can_foster',
							__( 'Which fosters could you take?', 'purrfect-match' ),
							array(
								'kind'    => 'choices',
								'max'     => 0,
								'help'    => __( 'Tick any that apply.', 'purrfect-match' ),
								'options' => array(
									'adults'  => __( 'Healthy adults', 'purrfect-match' ),
									'kittens' => __( 'Kittens', 'purrfect-match' ),
									'bottle'  => __( 'Bottle babies', 'purrfect-match' ),
									'moms'    => __( 'Moms with litters', 'purrfect-match' ),
									'seniors' => __( 'Seniors', 'purrfect-match' ),
									'medical' => __( 'Medical or recovering', 'purrfect-match' ),
									'shy'     => __( 'Shy or undersocialized', 'purrfect-match' ),
								),
							)
						),
						self::question(
							'how_long',
							__( 'How long could you usually foster?', 'purrfect-match' ),
							array(
								'kind'    => 'select',
								'options' => array(
									'under_2w' => __( 'Up to 2 weeks', 'purrfect-match' ),
									'2_to_8w'  => __( '2 to 8 weeks', 'purrfect-match' ),
									'over_2m'  => __( '2 months or more', 'purrfect-match' ),
								),
							)
						),
						self::question(
							'transport',
							__( 'Can you bring a foster to vet visits?', 'purrfect-match' ),
							array(
								'kind'    => 'select',
								'options' => array(
									'yes'       => __( 'Yes', 'purrfect-match' ),
									'sometimes' => __( 'Sometimes', 'purrfect-match' ),
									'no'        => __( 'No', 'purrfect-match' ),
								),
							)
						),
						self::question( 'experience', __( 'Fostering or pet experience', 'purrfect-match' ), array( 'kind' => 'textarea', 'max' => 1000, 'required' => false ) ),
					)
				),
			),
			'review' => array(
				'title'     => __( 'Review', 'purrfect-match' ),
				'questions' => array(
					self::question( 'agreement', __( 'I understand fosters stay in the rescue\'s care and the rescue covers approved vet costs.', 'purrfect-match' ), array( 'kind' => 'checkbox', 'max' => 1 ) ),
				),
			),
		);
	}
}
