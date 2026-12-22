<?php
/**
 * Emails for a new Application: one to staff, one confirmation to the
 * applicant (ticket 06).
 *
 * The staff email names the applicant and Pets and links to the
 * Application. The answers stay on the site, so applicants' details don't
 * spread through inboxes. Emails are plain text. A failed email never loses
 * the stored Application; the result is recorded on it for staff to see.
 *
 * The confirmation goes to an address the visitor typed, so it must not be
 * usable to send a stranger someone else's words: names in it are cut to
 * letters, numbers, spaces and simple punctuation (no links), 40 characters
 * each, and no other visitor text is included.
 *
 * @package PurrfectMatch
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Application emails.
 */
class Purrfect_Match_Application_Emails {

	/** Meta key: array( 'staff' => bool, 'applicant' => bool|null ); null: not attempted (no valid address). */
	const META_RESULT = '_pm_emails';

	/** The applicant's result when their address has had enough confirmations for a day. */
	const SKIPPED = 'skipped';

	/** Confirmations one address can be sent in a day, however many forms name it. */
	const DAILY_CONFIRMATIONS = 3;

	/** Every email is plain text. */
	const CONTENT_TYPE = 'Content-Type: text/plain; charset=UTF-8';

	/**
	 * Staff recipients for an Application type: the setting, or the site
	 * admin email.
	 *
	 * @param string $type Application type.
	 * @return string[]
	 */
	public static function recipients( $type ) {
		$options = Purrfect_Match_Settings::get_options();
		$key     = $type . '_recipients';
		$list    = in_array( $type, Purrfect_Match_Settings::application_types(), true ) && isset( $options[ $key ] ) ? Purrfect_Match_Settings::parse_recipients( $options[ $key ] ) : array();
		if ( ! $list ) {
			$admin = (string) get_option( 'admin_email', '' );
			$list  = is_email( $admin ) ? array( $admin ) : array();
		}
		return $list;
	}

	/**
	 * Send both emails for a stored Application and record the outcome.
	 *
	 * @param int    $post_id Application.
	 * @param string $type    Application type.
	 * @param array  $pets    Pets as stored ({ id, name }).
	 * @param array  $answers Answers as stored.
	 * @return array { staff: bool, applicant: bool }
	 */
	public static function send_new( $post_id, $type, array $pets, array $answers ) {
		$site       = self::line( wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ) );
		$recipients = self::recipients( $type );
		$name       = self::line( trim( self::answer( $answers, 'first_name' ) . ' ' . self::answer( $answers, 'last_name' ) ) );
		$email      = self::answer( $answers, 'email' );
		$email      = is_email( $email ) ? $email : '';
		$names      = array();
		foreach ( $pets as $pet ) {
			$names[] = self::line( $pet['name'] );
		}
		$pet_list = implode( ', ', $names );
		$copy     = self::copy( $type, $name, $pet_list );

		$subject = $copy['subject'];
		$body    = implode(
			"\n\n",
			array(
				$copy['staff'],
				__( 'Review the application (you\'ll need to log in):', 'purrfect-match' ) . "\n" . admin_url( 'post.php?post=' . (int) $post_id . '&action=edit' ),
				__( 'The answers stay on your site; reply to this email to write to the applicant.', 'purrfect-match' ),
			)
		);
		$headers = array( self::CONTENT_TYPE );
		if ( '' !== $email ) {
			// Address only: wp_mail splits Reply-To on commas, which names can hold.
			$headers[] = 'Reply-To: ' . $email;
		}
		$result = array(
			'staff'     => $recipients ? self::mail( $recipients, $subject, $body, $headers ) : false,
			'applicant' => null,
		);

		if ( '' !== $email && ! self::may_confirm( $email ) ) {
			$result['applicant'] = self::SKIPPED;
		} elseif ( '' !== $email ) {
			$first = self::safe_name( self::answer( $answers, 'first_name' ) );
			$body  = implode(
				"\n\n",
				array(
					/* translators: %s: applicant's first name. */
					'' !== $first ? sprintf( __( 'Hi %s,', 'purrfect-match' ), $first ) : __( 'Hello,', 'purrfect-match' ),
					self::thanks( $type, self::known_names( $pets ), $site ),
					__( 'You can reply to this email with any questions.', 'purrfect-match' ),
					$site,
				)
			);
			$headers = array( self::CONTENT_TYPE );
			if ( $recipients ) {
				$headers[] = 'Reply-To: ' . $recipients[0];
			}
			$result['applicant'] = self::mail( $email, __( 'We received your application', 'purrfect-match' ), $body, $headers );
		}

		update_post_meta( $post_id, self::META_RESULT, $result );
		return $result;
	}

	/**
	 * The staff email's subject and opening line for a type.
	 *
	 * @param string $type     Application type.
	 * @param string $name     Applicant's name.
	 * @param string $pet_list Comma-separated pet names ('' for none).
	 * @return array { subject, staff }
	 */
	protected static function copy( $type, $name, $pet_list ) {
		if ( Purrfect_Match_Questions::TYPE_FOSTER === $type ) {
			if ( '' === $pet_list ) {
				return array(
					/* translators: %s: applicant's name. */
					'subject' => sprintf( __( 'New foster application: %s', 'purrfect-match' ), $name ),
					/* translators: %s: applicant's name. */
					'staff'   => sprintf( __( '%s offered to foster.', 'purrfect-match' ), $name ),
				);
			}
			return array(
				/* translators: 1: applicant's name, 2: pet name. */
				'subject' => sprintf( __( 'New foster application: %1$s (%2$s)', 'purrfect-match' ), $name, $pet_list ),
				/* translators: 1: applicant's name, 2: pet name. */
				'staff'   => sprintf( __( '%1$s offered to foster %2$s.', 'purrfect-match' ), $name, $pet_list ),
			);
		}
		return array(
			/* translators: 1: applicant's name, 2: comma-separated pet names. */
			'subject' => sprintf( __( 'New adoption application: %1$s (%2$s)', 'purrfect-match' ), $name, $pet_list ),
			/* translators: 1: applicant's name, 2: comma-separated pet names. */
			'staff'   => sprintf( __( '%1$s applied to adopt %2$s.', 'purrfect-match' ), $name, $pet_list ),
		);
	}

	/**
	 * The applicant email's thank-you line for a type.
	 *
	 * @param string $type  Application type.
	 * @param string $names Comma-separated safe pet names ('' for none).
	 * @param string $site  Rescue (site) name.
	 * @return string
	 */
	protected static function thanks( $type, $names, $site ) {
		if ( Purrfect_Match_Questions::TYPE_FOSTER === $type ) {
			if ( '' === $names ) {
				/* translators: %s: rescue (site) name. */
				return sprintf( __( 'Thank you for offering to foster. %s has received your application and will be in touch by email.', 'purrfect-match' ), $site );
			}
			/* translators: 1: pet name, 2: rescue (site) name. */
			return sprintf( __( 'Thank you for offering to foster %1$s. %2$s has received your application and will be in touch by email.', 'purrfect-match' ), $names, $site );
		}
		/* translators: 1: comma-separated pet names, 2: rescue (site) name. */
		return sprintf( __( 'Thank you for applying to adopt %1$s. %2$s has received your application and will be in touch by email.', 'purrfect-match' ), $names, $site );
	}

	/**
	 * One answer as a string.
	 *
	 * @param array  $answers Answers.
	 * @param string $key     Question key.
	 * @return string
	 */
	protected static function answer( array $answers, $key ) {
		return isset( $answers[ $key ] ) ? (string) $answers[ $key ] : '';
	}

	/**
	 * Text for a subject or header: one line, short.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	protected static function line( $text ) {
		return Purrfect_Match_REST::clean_text( $text, 120 );
	}

	/**
	 * How the confirmation names the Pets. The address was typed by a visitor
	 * and may be a stranger's, so nothing else they sent is repeated: names
	 * come from this site's own Pet pages, or the Pets aren't named.
	 *
	 * @param array $pets Submitted Pets.
	 * @return string '' for none.
	 */
	protected static function known_names( array $pets ) {
		if ( ! $pets ) {
			return '';
		}
		$names = array();
		foreach ( Purrfect_Match_Pawlytics_Sync::source_is_pawlytics() ? $pets : array() as $pet ) {
			$post_id = Purrfect_Match_Pet_Pages::post_for( $pet['id'] );
			if ( $post_id ) {
				$names[] = self::line( Purrfect_Match_Pet_Pages::title( $post_id ) );
			}
		}
		return count( $names ) === count( $pets ) ? implode( ', ', $names ) : _n( 'the pet you chose', 'the pets you chose', count( $pets ), 'purrfect-match' );
	}

	/**
	 * Whether this address may be sent another confirmation today; counts it
	 * if so. Kept as a keyed hash, never the address.
	 *
	 * @param string $email Applicant's address.
	 * @return bool
	 */
	protected static function may_confirm( $email ) {
		$key  = 'pm_apply_mail_' . substr( wp_hash( 'pm_apply_mail|' . Purrfect_Match_Applications::normalize_email( $email ), 'nonce' ), 0, 20 );
		$sent = get_transient( $key );
		$sent = is_array( $sent ) ? $sent : array( 'count' => 0, 'started' => time() );
		if ( $sent['count'] >= self::DAILY_CONFIRMATIONS ) {
			return false;
		}
		$sent['count']++;
		set_transient( $key, $sent, max( 1, DAY_IN_SECONDS - ( time() - $sent['started'] ) ) );
		return true;
	}

	/**
	 * A first name safe to send to an address the visitor typed: letters,
	 * spaces and simple punctuation only (no digits, dots, slashes or @, so no
	 * phone numbers, links or addresses), at most 40 characters.
	 *
	 * @param string $text Name.
	 * @return string
	 */
	protected static function safe_name( $text ) {
		$text = (string) preg_replace( "/[^\\p{L}\\p{M} '’-]+/u", ' ', (string) $text );
		return Purrfect_Match_REST::clean_text( $text, 40 );
	}

	/**
	 * Send one email; a mailer error counts as a failure, never an exception.
	 *
	 * @param string|string[] $to      Recipients.
	 * @param string          $subject Subject.
	 * @param string          $body    Plain-text body.
	 * @param string[]        $headers Headers.
	 * @return bool
	 */
	protected static function mail( $to, $subject, $body, array $headers ) {
		try {
			return (bool) wp_mail( $to, $subject, $body, $headers );
		} catch ( Throwable $e ) {
			return false;
		}
	}
}
