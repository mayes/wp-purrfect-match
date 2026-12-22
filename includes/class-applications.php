<?php
/**
 * Applications stored in WordPress (ADR 0007): the built-in form's
 * submission route and the private Application post type.
 *
 * Inert while the Applications module is off: no routes, no post type.
 * Spam checks need no third party:
 *   - a signed form token, fetched when the form opens, so cached pages
 *     never carry a stale one;
 *   - a minimum fill time measured from that token;
 *   - a honeypot field;
 *   - a per-address hourly limit, counted against a hash of the address.
 * Nothing about applicants is logged, cached, or sent to the Widget config.
 *
 * @package PurrfectMatch
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Built-in Application submission.
 */
class Purrfect_Match_Applications {

	/** Private post type holding Applications. */
	const POST_TYPE = 'pm_application';

	/** Application statuses: a fixed set (labels: Purrfect_Match_Application_Admin::statuses()). */
	const STATUS_NEW       = 'new';
	const STATUS_IN_REVIEW = 'in_review';
	const STATUS_APPROVED  = 'approved';
	const STATUS_DECLINED  = 'declined';
	const STATUS_WITHDRAWN = 'withdrawn';

	/** Meta keys of an Application. */
	const META_TYPE       = '_pm_type';
	const META_STATUS     = '_pm_status';
	const META_STATUS_LOG = '_pm_status_log'; // list of { status, user, time }.
	const META_PETS       = '_pm_pets';       // list of { id, name } as submitted.
	const META_PET_ID     = '_pm_pet_id';     // one row per Pet id, for per-Pet lists.
	const META_ANSWERS    = '_pm_answers';    // question key => plain-text answer.
	const META_NOTES      = '_pm_notes';      // list of { text, author, time }.
	const META_EMAIL      = '_pm_email';      // applicant email, lower case, for privacy requests.

	/** Option holding the ids of Pets named on an approved Application. */
	const PENDING_OPTION = 'purrfect_match_pending_pets';

	/** Seconds a person needs, at least, to fill the form in. */
	const MIN_FILL_SECONDS = 5;

	/** Seconds a form token stays valid. */
	const TOKEN_TTL = DAY_IN_SECONDS;

	/**
	 * Attempts allowed per address per hour. Refused answers count too, so a
	 * flood of bad submissions is limited; a save that fails on our side
	 * doesn't.
	 */
	const HOURLY_LIMIT = 10;

	/**
	 * Refused attempts (a missing answer, say) an address may make in an hour.
	 * Counted apart, so honest mistakes never use up the applications.
	 */
	const HOURLY_MISTAKES = 60;

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function hooks() {
		add_action( 'init', array( $this, 'register_post_type' ) );
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
		add_action( Purrfect_Match_Application_Admin::STATUS_ACTION, array( $this, 'on_status_change' ), 10, 3 );
		add_action( 'trashed_post', array( $this, 'on_post_change' ) );
		add_action( 'untrashed_post', array( $this, 'on_post_change' ) );
		add_action( 'after_delete_post', array( $this, 'on_post_change' ), 10, 2 );
	}

	/**
	 * Ids of Pets with an approved Application ("Adoption pending").
	 * Public facts only: no Application or applicant data.
	 *
	 * @return string[]
	 */
	public static function pending_pet_ids() {
		$ids = get_option( self::PENDING_OPTION, array() );
		return is_array( $ids ) ? array_values( array_map( 'strval', $ids ) ) : array();
	}

	/**
	 * Recompute the pending Pets from approved, untrashed Applications.
	 *
	 * @return void
	 */
	public function refresh_pending() {
		$approved = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => array_diff( self::all_statuses(), array( 'trash', 'auto-draft' ) ),
				'fields'         => 'ids',
				'posts_per_page' => -1,
				'no_found_rows'  => true,
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- runs on status changes only.
					array(
						'key'   => self::META_STATUS,
						'value' => self::STATUS_APPROVED,
					),
					// Only an approved adoption makes a Pet "Adoption pending"; an approved foster doesn't.
					array(
						'key'   => self::META_TYPE,
						'value' => Purrfect_Match_Questions::TYPE_ADOPTION,
					),
				),
			)
		);
		$ids      = array();
		$returned = array(); // Pet id => when it last came back.
		foreach ( $approved as $id ) {
			$approved_at = self::approved_at( $id );
			foreach ( get_post_meta( $id, self::META_PET_ID ) as $pet_id ) {
				$pet_id = (string) $pet_id;
				if ( ! isset( $returned[ $pet_id ] ) ) {
					$post_id             = Purrfect_Match_Pet_Pages::post_for( $pet_id, array( 'publish', 'draft', 'pending', 'private', 'future' ) );
					$returned[ $pet_id ] = $post_id ? Purrfect_Match_Pet_Outcomes::returned_at( $post_id ) : 0;
				}
				// An approval from before the Pet came back was for the adoption that ended.
				if ( ! $returned[ $pet_id ] || $approved_at > $returned[ $pet_id ] ) {
					$ids[ $pet_id ] = true;
				}
			}
		}
		$ids = array_map( 'strval', array_keys( $ids ) ); // Numeric-looking keys come back as ints.
		sort( $ids, SORT_STRING );
		update_option( self::PENDING_OPTION, $ids );
	}

	/**
	 * When an Application was last approved.
	 *
	 * @param int $post_id Application.
	 * @return int Unix time; 0 when its log doesn't say.
	 */
	protected static function approved_at( $post_id ) {
		$at  = 0;
		$log = get_post_meta( $post_id, self::META_STATUS_LOG, true );
		foreach ( is_array( $log ) ? $log : array() as $entry ) {
			if ( is_array( $entry ) && isset( $entry['status'], $entry['time'] ) && self::STATUS_APPROVED === $entry['status'] ) {
				$at = max( $at, (int) $entry['time'] );
			}
		}
		return $at;
	}

	/**
	 * Staff changed a status: refresh the pending Pets.
	 *
	 * @param int    $post_id Application.
	 * @param string $status  New status.
	 * @param string $old     Previous status.
	 * @return void
	 */
	public function on_status_change( $post_id, $status, $old ) {
		unset( $post_id );
		if ( self::STATUS_APPROVED === $status || self::STATUS_APPROVED === $old ) {
			$this->refresh_pending();
		}
	}

	/**
	 * An Application was trashed, restored or deleted: refresh.
	 *
	 * @param int          $post_id Post.
	 * @param WP_Post|null $post    Post (after_delete_post passes it).
	 * @return void
	 */
	public function on_post_change( $post_id, $post = null ) {
		$type = $post ? $post->post_type : get_post_type( $post_id );
		if ( self::POST_TYPE === $type ) {
			$this->refresh_pending();
		}
	}

	/**
	 * Register the private Application post type (module on only).
	 *
	 * Staff review them on WordPress's own screens, extended by
	 * Purrfect_Match_Application_Admin. Every screen and action needs its
	 * capability; nobody creates an Application by hand.
	 *
	 * @return void
	 */
	public function register_post_type() {
		if ( null === Purrfect_Match_Settings::adoption_form_mode() ) {
			return;
		}
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => array(
					'name'               => __( 'Applications', 'purrfect-match' ),
					'singular_name'      => __( 'Application', 'purrfect-match' ),
					'menu_name'          => __( 'Applications', 'purrfect-match' ),
					'all_items'          => __( 'All applications', 'purrfect-match' ),
					'edit_item'          => __( 'Review application', 'purrfect-match' ),
					'search_items'       => __( 'Search applications', 'purrfect-match' ),
					'not_found'          => __( 'No applications yet.', 'purrfect-match' ),
					'not_found_in_trash' => __( 'No applications in the trash.', 'purrfect-match' ),
				),
				'public'              => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'show_ui'             => true,
				'show_in_menu'        => true,
				'menu_position'       => 26,
				'menu_icon'           => 'dashicons-heart',
				'show_in_nav_menus'   => false,
				'show_in_admin_bar'   => false,
				'show_in_rest'        => false,
				'can_export'          => false, // Tools → Export skips the review capability; CSV export and Export Personal Data don't.
				'has_archive'         => false,
				'rewrite'             => false,
				'query_var'           => false,
				'supports'            => false,
				'map_meta_cap'        => false,
				'capabilities'        => self::capabilities(),
			)
		);
	}

	/**
	 * Every post capability of the Application type needs the review
	 * capability; creating one by hand is never allowed.
	 *
	 * @return array
	 */
	protected static function capabilities() {
		$caps = array();
		foreach ( array( 'edit_post', 'read_post', 'delete_post', 'edit_posts', 'edit_others_posts', 'publish_posts', 'read_private_posts', 'delete_posts', 'delete_private_posts', 'delete_published_posts', 'delete_others_posts', 'edit_private_posts', 'edit_published_posts' ) as $cap ) {
			$caps[ $cap ] = Purrfect_Match_Application_Admin::CAP;
		}
		$caps['create_posts'] = 'do_not_allow';
		return $caps;
	}

	/**
	 * Register the form-token and submission routes (module on only).
	 *
	 * @return void
	 */
	public function register_routes() {
		if ( null === Purrfect_Match_Settings::adoption_form_mode() ) {
			return;
		}
		register_rest_route(
			Purrfect_Match_REST::NS,
			'/applications/token',
			array(
				array(
					'methods'             => 'GET, POST', // The form uses POST, which caches don't keep.
					'callback'            => array( $this, 'get_token' ),
					'permission_callback' => '__return_true',
				),
			)
		);
		register_rest_route(
			Purrfect_Match_REST::NS,
			'/applications',
			array(
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'submit' ),
					'permission_callback' => '__return_true',
				),
			)
		);
	}

	/**
	 * A form token for a form opened at $time: "time.signature". Each type
	 * signs its own, so one type's token never sends another's form
	 * (Adoption's signature is unchanged from before Foster).
	 *
	 * @param int    $time Unix time the form was opened.
	 * @param string $type Application type.
	 * @return string
	 */
	public static function issue_token( $time, $type = Purrfect_Match_Questions::TYPE_ADOPTION ) {
		$time = (int) $time;
		$sign = Purrfect_Match_Questions::TYPE_ADOPTION === $type ? 'pm_apply|' . $time : 'pm_apply|' . $type . '|' . $time;
		return $time . '.' . wp_hash( $sign, 'nonce' );
	}

	/**
	 * The Application type a request names, when it's one this plugin knows.
	 *
	 * @param mixed $type Raw type.
	 * @return string Type, or '' when unknown.
	 */
	protected static function known_type( $type ) {
		return is_string( $type ) && in_array( $type, Purrfect_Match_Settings::application_types(), true ) ? $type : '';
	}

	/**
	 * When a genuine, unexpired token was issued, or null.
	 *
	 * @param mixed  $token Submitted token.
	 * @param string $type  Application type it was issued for.
	 * @return int|null
	 */
	protected static function token_time( $token, $type = Purrfect_Match_Questions::TYPE_ADOPTION ) {
		if ( ! is_string( $token ) || ! preg_match( '/^(\d{1,12})\.([a-f0-9]+)$/', $token, $m ) ) {
			return null;
		}
		$time = (int) $m[1];
		if ( ! hash_equals( self::issue_token( $time, $type ), $token ) ) {
			return null;
		}
		$age = time() - $time;
		if ( $age < -60 || $age > self::TOKEN_TTL ) {
			return null;
		}
		return $time;
	}

	/**
	 * A fresh form token (never cached: an old one would refuse every visitor), for ?type= (Adoption when absent or unknown).
	 *
	 * @param WP_REST_Request|null $request Request.
	 * @return WP_REST_Response
	 */
	public function get_token( $request = null ) {
		$type = $request ? self::known_type( $request->get_param( 'type' ) ) : '';
		$response = new WP_REST_Response( array( 'token' => self::issue_token( time(), '' !== $type ? $type : Purrfect_Match_Questions::TYPE_ADOPTION ) ), 200 );
		$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0, private' );
		return $response;
	}

	/**
	 * POST: check, validate and store one Application.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function submit( $request ) {
		// Nothing is taken unless some type's form is Built-in; each type's
		// own mode is checked after the spam checks, as the type always was.
		$builtin = array();
		foreach ( Purrfect_Match_Settings::application_types() as $one ) {
			if ( Purrfect_Match_Settings::FORM_MODE_BUILTIN === Purrfect_Match_Settings::form_mode( $one ) ) {
				$builtin[] = $one;
			}
		}
		if ( ! $builtin ) {
			return new WP_Error( 'pm_paused', __( 'Applications aren\'t open on this site right now.', 'purrfect-match' ), array( 'status' => 403 ) );
		}

		// The token is checked against the type the request names (the type
		// itself is validated below, after the spam checks, as before).
		$named  = self::known_type( $request->get_param( 'type' ) );
		$opened = self::token_time( $request->get_param( 'token' ), '' !== $named ? $named : Purrfect_Match_Questions::TYPE_ADOPTION );
		if ( null === $opened ) {
			return new WP_Error( 'pm_bad_token', __( 'This form timed out. Please send it again; your answers are still here.', 'purrfect-match' ), array( 'status' => 403 ) );
		}

		// Honeypot: people never see this field. Tell the bot it worked.
		$honeypot = $request->get_param( 'website' );
		if ( null !== $honeypot && '' !== $honeypot ) {
			return new WP_REST_Response( array( 'ok' => true, 'pets' => array() ), 200 );
		}

		if ( time() - $opened < self::MIN_FILL_SECONDS ) {
			return new WP_Error( 'pm_too_fast', __( 'That was quick! Please check your answers and send again.', 'purrfect-match' ), array( 'status' => 400 ) );
		}

		// Sent again after a lost reply: the same form with the same answers
		// is one Application, already saved. (Changed answers are a new one.)
		$repeat_key = $this->repeat_key( $request, $named );
		$earlier    = '' !== $repeat_key ? get_transient( $repeat_key ) : false;
		if ( is_array( $earlier ) ) {
			if ( ! empty( $earlier['id'] ) && self::POST_TYPE === get_post_type( $earlier['id'] ) ) {
				$kept = get_post_meta( $earlier['id'], self::META_PETS, true );
				return new WP_REST_Response( array( 'ok' => true, 'pets' => is_array( $kept ) ? array_column( $kept, 'name' ) : array() ), 200 );
			}
			if ( empty( $earlier['id'] ) && time() - (int) $earlier['time'] < MINUTE_IN_SECONDS ) {
				return new WP_Error( 'pm_saving', __( 'We\'re still saving your application. Please try again in a minute.', 'purrfect-match' ), array( 'status' => 409 ) );
			}
		}

		$limit_key   = $this->limit_key();
		$mistake_key = $this->limit_key( 'mistakes' );
		$attempts    = $this->attempts( $limit_key );
		$mistakes    = $this->attempts( $mistake_key );
		if ( $attempts['count'] >= self::HOURLY_LIMIT || $mistakes['count'] >= self::HOURLY_MISTAKES ) {
			return new WP_Error( 'pm_rate_limited', __( 'We\'ve received several applications from your connection. Please try again in an hour.', 'purrfect-match' ), array( 'status' => 429 ) );
		}

		$type = $named;
		if ( '' === $type ) {
			return new WP_Error( 'pm_bad_type', __( 'This site doesn\'t take that kind of application.', 'purrfect-match' ), array( 'status' => 400 ) );
		}
		if ( ! in_array( $type, $builtin, true ) ) {
			return new WP_Error( 'pm_paused', __( 'Applications aren\'t open on this site right now.', 'purrfect-match' ), array( 'status' => 403 ) );
		}

		$errors = array();
		$pets   = $this->clean_pets( $type, $request->get_param( 'pets' ), $errors );
		$answers = $this->clean_answers( $type, $request->get_param( 'answers' ), $errors );
		if ( $errors ) {
			$this->count_attempt( $mistake_key, $mistakes );
			return new WP_REST_Response(
				array(
					'code'    => 'pm_invalid',
					'message' => __( 'Please check the highlighted answers.', 'purrfect-match' ),
					'errors'  => $errors,
				),
				400
			);
		}

		// Counted before saving, so many sent at once can't all slip past the
		// limit (transients can't close that gap completely). A save that fails
		// on our side is given back.
		$this->count_attempt( $limit_key, $attempts );
		if ( '' !== $repeat_key ) {
			set_transient( $repeat_key, array( 'id' => 0, 'time' => time() ), MINUTE_IN_SECONDS );
		}

		// WordPress unslashes post fields and each meta value as it writes them
		// (as it does for request data), so everything here is slashed first;
		// otherwise a backslash in an answer is lost and the check below fails.
		$id = wp_insert_post(
			wp_slash(
				array(
					'post_type'   => self::POST_TYPE,
					'post_status' => 'private',
					'post_title'  => $this->applicant_name( $answers ),
					'meta_input'  => array(
						self::META_TYPE       => $type,
						self::META_STATUS     => self::STATUS_NEW,
						self::META_STATUS_LOG => array( self::log_entry( self::STATUS_NEW, 0 ) ),
						self::META_PETS       => $pets,
						self::META_ANSWERS    => $answers,
						self::META_EMAIL      => self::normalize_email( isset( $answers['email'] ) ? $answers['email'] : '' ),
					),
				)
			),
			true
		);
		$not_saved = new WP_Error( 'pm_not_saved', __( 'Sorry, we couldn\'t save your application. Nothing was sent; please try again in a few minutes.', 'purrfect-match' ), array( 'status' => 500 ) );
		if ( ! $id || is_wp_error( $id ) ) {
			$this->uncount( $limit_key, $attempts, $repeat_key );
			return $not_saved;
		}
		// meta_input doesn't report failures: check, and leave nothing half-stored.
		if ( get_post_meta( $id, self::META_ANSWERS, true ) !== $answers || get_post_meta( $id, self::META_PETS, true ) !== $pets ) {
			wp_delete_post( $id, true );
			$this->uncount( $limit_key, $attempts, $repeat_key );
			return $not_saved;
		}
		// One row per Pet id, so staff can list every Application for a Pet.
		foreach ( $pets as $pet ) {
			add_post_meta( $id, self::META_PET_ID, wp_slash( $pet['id'] ) );
		}

		// Before the emails: a slow mail server is a likely reason to send again.
		if ( '' !== $repeat_key ) {
			set_transient( $repeat_key, array( 'id' => (int) $id, 'time' => time() ), DAY_IN_SECONDS );
		}

		// Stored: now email staff and the applicant. A failed email is
		// recorded on the Application, never lost with it.
		try {
			Purrfect_Match_Application_Emails::send_new( $id, $type, $pets, $answers );
		} catch ( Throwable $e ) {
			// The Application is stored; a mail problem must not make the
			// visitor think it failed (and send it twice).
			unset( $e );
		}

		$names = array();
		foreach ( $pets as $pet ) {
			$names[] = $pet['name'];
		}
		return new WP_REST_Response( array( 'ok' => true, 'pets' => $names ), 200 );
	}

	/**
	 * Every post status an Application can have, trash included: WordPress's
	 * 'any' leaves trashed posts out, and privacy work must reach them.
	 *
	 * @return string[]
	 */
	public static function all_statuses() {
		return array( 'private', 'publish', 'draft', 'pending', 'future', 'trash', 'auto-draft' );
	}

	/**
	 * An applicant email as stored for lookups: trimmed, lower case.
	 *
	 * @param string $email Email.
	 * @return string
	 */
	public static function normalize_email( $email ) {
		return strtolower( trim( (string) $email ) );
	}

	/**
	 * One status-log entry.
	 *
	 * @param string $status New status.
	 * @param int    $user   User who set it (0: the applicant, on submission).
	 * @return array
	 */
	public static function log_entry( $status, $user ) {
		return array(
			'status' => $status,
			'user'   => (int) $user,
			'time'   => time(),
		);
	}

	/**
	 * An address's count for the hour under way.
	 *
	 * @param string $limit_key Transient name.
	 * @return array { count, started }
	 */
	protected function attempts( $limit_key ) {
		$attempts = get_transient( $limit_key );
		return is_array( $attempts ) ? $attempts : array( 'count' => 0, 'started' => time() );
	}

	/**
	 * Undo one count, and forget the form was being saved: nothing was stored.
	 *
	 * @param string $limit_key  Transient name.
	 * @param array  $before     The count before this attempt.
	 * @param string $repeat_key Repeat marker ('' for none).
	 * @return void
	 */
	protected function uncount( $limit_key, array $before, $repeat_key ) {
		if ( $before['count'] > 0 ) {
			set_transient( $limit_key, $before, max( 1, HOUR_IN_SECONDS - ( time() - $before['started'] ) ) );
		} else {
			delete_transient( $limit_key );
		}
		if ( '' !== $repeat_key ) {
			delete_transient( $repeat_key );
		}
	}

	/**
	 * Transient name for one form sent with one set of answers: a keyed hash,
	 * so nothing the applicant wrote is stored in it.
	 *
	 * @param WP_REST_Request $request Request.
	 * @param string          $type    Application type.
	 * @return string '' when the form sent no usable id.
	 */
	protected function repeat_key( $request, $type ) {
		$form = $request->get_param( 'form' );
		if ( ! is_string( $form ) || 1 !== preg_match( '/^[A-Za-z0-9-]{16,64}$/', $form ) ) {
			return '';
		}
		$sent = wp_json_encode( array( $type, $form, $request->get_param( 'pets' ), $request->get_param( 'answers' ) ) );
		return is_string( $sent ) ? 'pm_apply_form_' . substr( wp_hash( $sent, 'nonce' ), 0, 32 ) : '';
	}

	/**
	 * Count one attempt against this address for the rest of its hour.
	 *
	 * @param string $limit_key Transient name.
	 * @param array  $attempts  { count, started }.
	 * @return void
	 */
	protected function count_attempt( $limit_key, array $attempts ) {
		$attempts['count']++;
		set_transient( $limit_key, $attempts, max( 1, HOUR_IN_SECONDS - ( time() - $attempts['started'] ) ) );
	}

	/**
	 * The applicant's name for the Application's title (staff screens).
	 *
	 * @param array $answers Clean answers.
	 * @return string
	 */
	protected function applicant_name( array $answers ) {
		$name = trim( ( isset( $answers['first_name'] ) ? $answers['first_name'] : '' ) . ' ' . ( isset( $answers['last_name'] ) ? $answers['last_name'] : '' ) );
		return '' !== $name ? $name : ( isset( $answers['email'] ) ? $answers['email'] : __( 'Applicant', 'purrfect-match' ) );
	}

	/**
	 * Transient name for this visitor's hourly count: a keyed hash of the
	 * address, never the address itself.
	 *
	 * @param string $what 'mistakes' for refused attempts; '' for applications.
	 * @return string
	 */
	protected function limit_key( $what = '' ) {
		$address = self::visitor_address();
		$packed  = false !== filter_var( $address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ? inet_pton( $address ) : false;
		if ( is_string( $packed ) && 0 === strpos( $packed, str_repeat( "\0", 10 ) . "\xff\xff" ) ) {
			$address = (string) inet_ntop( substr( $packed, 12 ) ); // An IPv4 address, written the IPv6 way.
		} elseif ( is_string( $packed ) ) {
			$address = bin2hex( substr( $packed, 0, 8 ) ); // One IPv6 connection has a whole /64 to pick addresses from.
		}
		return 'pm_apply_' . substr( wp_hash( 'pm_apply_ip|' . ( '' !== $what ? $what . '|' : '' ) . $address, 'nonce' ), 0, 20 );
	}

	/**
	 * The visitor's address. A header is read only when the site says it is
	 * behind a proxy that sets it: anyone else could forge one.
	 *
	 * @return string
	 */
	protected static function visitor_address() {
		$options = Purrfect_Match_Settings::get_options();
		$names   = Purrfect_Match_Settings::ADDRESS_HEADERS;
		$chosen  = isset( $options['visitor_address'] ) ? (string) $options['visitor_address'] : '';
		if ( isset( $names[ $chosen ] ) ) {
			$sent  = isset( $_SERVER[ $names[ $chosen ] ] ) && is_string( $_SERVER[ $names[ $chosen ] ] ) ? sanitize_text_field( wp_unslash( $_SERVER[ $names[ $chosen ] ] ) ) : '';
			$parts = explode( ',', $sent );
			$last  = trim( end( $parts ) ); // The proxy adds its own entry last; the visitor can write the rest.
			if ( false !== filter_var( $last, FILTER_VALIDATE_IP ) ) {
				return $last;
			}
		}
		return isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	}

	/**
	 * The submitted Pets as plain-text snapshots of { id, name }: 1..cap for
	 * an Adoption, 0 or 1 for a Foster (a general offer names none).
	 *
	 * @param string $type   Application type.
	 * @param mixed  $pets   Raw Pets.
	 * @param array  $errors Field errors, added to.
	 * @return array
	 */
	protected function clean_pets( $type, $pets, array &$errors ) {
		$options  = Purrfect_Match_Settings::get_options();
		$adoption = Purrfect_Match_Questions::TYPE_ADOPTION === $type;
		$cap      = $adoption ? max( 1, (int) $options['shortlist_cap'] ) : 1;
		$out     = array();
		if ( is_array( $pets ) ) {
			foreach ( $pets as $pet ) {
				$id   = is_array( $pet ) && isset( $pet['id'] ) && is_scalar( $pet['id'] ) ? Purrfect_Match_REST::clean_text( $pet['id'], 100 ) : '';
				$name = is_array( $pet ) && isset( $pet['name'] ) && is_scalar( $pet['name'] ) ? Purrfect_Match_REST::clean_text( $pet['name'], 200 ) : '';
				if ( '' === $id || '' === $name ) {
					$out = array();
					break;
				}
				$out[] = array( 'id' => $id, 'name' => $name );
			}
		}
		// The pending lock guards adoptions; anyone may still offer to foster.
		if ( $adoption && ! empty( $options['pending_locked'] ) ) {
			$pending = self::pending_pet_ids();
			foreach ( $out as $pet ) {
				if ( in_array( $pet['id'], $pending, true ) ) {
					/* translators: %s: pet name. */
					$errors['pets'] = sprintf( __( '%s already has an approved application.', 'purrfect-match' ), $pet['name'] );
					return $out;
				}
			}
		}
		// Something was sent but none of it reads as a Pet: never save it as "no pet".
		$sent = null !== $pets && '' !== $pets && array() !== $pets;
		if ( ! $out && $adoption ) {
			$errors['pets'] = __( 'Choose at least one pet to apply for.', 'purrfect-match' );
		} elseif ( ! $out && $sent ) {
			$errors['pets'] = __( 'We couldn\'t read the pet you chose. Please choose it again.', 'purrfect-match' );
		} elseif ( ! $adoption && count( $out ) > $cap ) {
			$errors['pets'] = __( 'A foster application can name one pet at most.', 'purrfect-match' );
		} elseif ( count( $out ) > $cap ) {
			/* translators: %d: most pets one application may include. */
			$errors['pets'] = sprintf( __( 'One application can include up to %d pets.', 'purrfect-match' ), $cap );
		}
		return $out;
	}

	/**
	 * The answers, one per question in order, as plain text. Answers to
	 * anything outside the question set are dropped.
	 *
	 * @param string $type    Application type.
	 * @param mixed  $answers Raw answers.
	 * @param array  $errors  Field errors, added to.
	 * @return array
	 */
	protected function clean_answers( $type, $answers, array &$errors ) {
		$answers = is_array( $answers ) ? $answers : array();
		$out     = array();
		foreach ( Purrfect_Match_Questions::flat( $type ) as $key => $question ) {
			$raw = array_key_exists( $key, $answers ) ? $answers[ $key ] : '';
			if ( 'choices' === $question['kind'] ) {
				// Tick any that apply: a list of option keys, in the options' order.
				$given  = is_array( $raw ) ? $raw : ( '' === $raw || null === $raw ? array() : array( $raw ) );
				$picked = array();
				foreach ( $given as $one ) {
					if ( ! is_scalar( $one ) || ! array_key_exists( (string) $one, $question['options'] ) ) {
						$errors[ $key ] = __( 'Please choose from the options listed.', 'purrfect-match' );
						continue 2;
					}
					$picked[ (string) $one ] = true;
				}
				$out[ $key ] = array();
				foreach ( array_keys( $question['options'] ) as $option ) {
					if ( isset( $picked[ (string) $option ] ) ) {
						$out[ $key ][] = (string) $option;
					}
				}
				if ( ! $out[ $key ] && $question['required'] ) {
					$errors[ $key ] = __( 'Please choose at least one.', 'purrfect-match' );
				}
				continue;
			}
			if ( null !== $raw && ! is_scalar( $raw ) ) {
				$out[ $key ]    = '';
				$errors[ $key ] = __( 'Please answer this question.', 'purrfect-match' );
				continue;
			}
			if ( 'checkbox' === $question['kind'] ) {
				$value = ( true === $raw || '1' === $raw || 1 === $raw || 'true' === $raw ) ? '1' : '';
			} else {
				$value = Purrfect_Match_REST::clean_text( (string) $raw, $question['max'] + 1, 'textarea' === $question['kind'] );
			}
			$out[ $key ] = $value;

			if ( '' === $value ) {
				if ( $question['required'] ) {
					$errors[ $key ] = 'checkbox' === $question['kind'] ? __( 'Please tick this box to continue.', 'purrfect-match' ) : __( 'Please answer this question.', 'purrfect-match' );
				}
				continue;
			}
			$length = function_exists( 'mb_strlen' ) ? mb_strlen( $value ) : strlen( $value );
			if ( $length > $question['max'] ) {
				/* translators: %d: maximum number of characters. */
				$errors[ $key ] = sprintf( __( 'Please keep this under %d characters.', 'purrfect-match' ), $question['max'] );
			} elseif ( 'email' === $question['kind'] && ! is_email( $value ) ) {
				$errors[ $key ] = __( 'Please enter an email address like name@example.com.', 'purrfect-match' );
			} elseif ( 'select' === $question['kind'] && ! array_key_exists( $value, $question['options'] ) ) {
				$errors[ $key ] = __( 'Please choose one of the options.', 'purrfect-match' );
			}
		}
		return $out;
	}
}
