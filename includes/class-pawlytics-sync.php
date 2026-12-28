<?php
/**
 * The Pawlytics sync: reads Pets from Pawlytics on the server and keeps one
 * `pm_pet` post per Pet (ADR 0008–0010).
 *
 * Only an allow-list of fields is ever copied (see map_pet()); everything else
 * in a Pawlytics record, including foster carers' and surrenderers' details,
 * is dropped on the way in and never stored.
 *
 * @package Purrfect_Match
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Maps Pawlytics Pet records to Pet posts, and runs the sync.
 */
class Purrfect_Match_Pawlytics_Sync {

	const RESULT_OPTION = 'purrfect_match_pawlytics_sync';
	const FLUSHED_OPTION = 'purrfect_match_pet_rewrite';
	const LOCK          = 'pm_pawlytics_sync_lock';
	const ACTION        = 'pm_pawlytics_sync';
	const STATUSES      = array( 'adoptable', 'in-foster' );
	const CURSOR_OPTION = 'purrfect_match_pawlytics_cursor';
	const RETRY_OPTION  = 'purrfect_match_pawlytics_retry_at';
	const CRON_HOOK     = 'purrfect_match_pawlytics_sync';
	const LAST_OK_OPTION = 'purrfect_match_pawlytics_last_ok';
	const INTERVAL      = 'pm_pawlytics_quarter_hour';
	const MAX_CHANGE_PAGES = 5;
	const MAX_FETCH     = 25;
	const FULL_EVERY    = 86400;
	const LOCK_STALE    = 600;
	const DELETED_OPTION = 'purrfect_match_deleted_pets'; // Pawlytics ids of Pets deleted for good here.
	const EARLIER_HOOK   = 'purrfect_match_earlier_adoptions'; // The job; also its option: { time, state: waiting|done|a failure code, added }.
	const EARLIER_OPTION = 'purrfect_match_earlier_adoptions';
	const EARLIER_DAYS   = 90;

	/**
	 * Register the Sync now action and the post type.
	 *
	 * @return void
	 */
	public function hooks() {
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle' ) );
		add_action( 'init', array( $this, 'register_post_type' ) );
		add_action( 'init', array( $this, 'maybe_flush_rewrites' ), 20 );
		add_action( 'init', array( $this, 'schedule' ) );
		add_action( 'before_delete_post', array( $this, 'remember_deleted' ) );
		add_action( self::CRON_HOOK, array( __CLASS__, 'run_scheduled' ) );
		add_action( self::EARLIER_HOOK, array( __CLASS__, 'add_earlier_adoptions' ) );
		add_action( 'admin_init', array( $this, 'add_policy_text' ) );
		add_filter( 'cron_schedules', array( $this, 'add_interval' ) ); // phpcs:ignore WordPress.WP.CronInterval.ChangeDetected -- a fixed 15 minutes, only read by this plugin's own event.
	}

	/**
	 * Suggested privacy-policy wording while Pawlytics is the source.
	 *
	 * @return void
	 */
	public function add_policy_text() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) || ! self::source_is_pawlytics() ) {
			return;
		}
		$text = '<p>' . esc_html__( 'The pets on this site come from our records in Pawlytics, our animal-management system. This site\'s server reads only public details about each pet (such as its name, story, photos and adoption fee) and keeps them here; nothing about you is sent to Pawlytics when you visit.', 'purrfect-match' ) . '</p>'
			. '<p>' . esc_html__( 'Pet photos load from Pawlytics\' image servers, which receive ordinary connection details such as your IP address and browser, as any image host does.', 'purrfect-match' ) . '</p>';
		wp_add_privacy_policy_content( 'Purrfect Match (Pawlytics)', wp_kses_post( $text ) );
	}

	/**
	 * A 15-minute interval for the change feed.
	 *
	 * @param array $schedules Existing intervals.
	 * @return array
	 */
	public function add_interval( $schedules ) {
		$schedules[ self::INTERVAL ] = array(
			'interval' => 15 * MINUTE_IN_SECONDS,
			'display'  => __( 'Every 15 minutes', 'purrfect-match' ),
		);
		return $schedules;
	}

	/**
	 * Keep the scheduled sync running only while Pawlytics is the source and
	 * a key is set; stop it otherwise.
	 *
	 * @return void
	 */
	public function schedule() {
		if ( ! self::source_is_pawlytics() || '' === Purrfect_Match_Pawlytics::key() ) {
			// This runs on every request, so it only touches the database when there is something to stop.
			if ( wp_next_scheduled( self::CRON_HOOK ) ) {
				wp_clear_scheduled_hook( self::CRON_HOOK );
				delete_option( self::CURSOR_OPTION );
				delete_option( self::RETRY_OPTION );
			}
			return;
		}
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			delete_option( self::CURSOR_OPTION ); // Starting (again): a full read first, not an old cursor.
			wp_schedule_event( time() + MINUTE_IN_SECONDS, self::INTERVAL, self::CRON_HOOK );
		}
	}

	/**
	 * Is Pawlytics the Listing source?
	 *
	 * @return bool
	 */
	public static function source_is_pawlytics() {
		$options = Purrfect_Match_Settings::get_options();
		return isset( $options['listing_source'] ) && 'pawlytics' === $options['listing_source'];
	}

	/**
	 * The address base for Pet pages.
	 *
	 * @return string
	 */
	protected static function page_base() {
		$options = Purrfect_Match_Settings::get_options();
		$base    = isset( $options['pet_page_base'] ) && is_string( $options['pet_page_base'] ) ? sanitize_title( $options['pet_page_base'] ) : '';
		return '' !== $base ? $base : 'pets';
	}

	/**
	 * Register the Pet post type, only while Pawlytics is the source, so a
	 * site on Petfinder gains nothing.
	 *
	 * @return void
	 */
	public function register_post_type() {
		if ( ! self::source_is_pawlytics() ) {
			return;
		}
		register_post_type(
			Purrfect_Match_Pets::POST_TYPE,
			array(
				'labels'       => array(
					'name'          => __( 'Pets', 'purrfect-match' ),
					'singular_name' => __( 'Pet', 'purrfect-match' ),
				),
				'public'       => true,
				'show_ui'      => true,
				'has_archive'  => false,
				'menu_icon'    => 'dashicons-pets',
				'rewrite'      => array(
					'slug'       => self::page_base(),
					'with_front' => false,
				),
				'supports'     => array( 'title', 'editor', 'excerpt' ),
				'show_in_rest' => false,
			)
		);
	}

	/**
	 * Flush rewrite rules once whenever the source or address base changes,
	 * never on an ordinary request.
	 *
	 * @return void
	 */
	public function maybe_flush_rewrites() {
		$state = self::source_is_pawlytics() ? 'pawlytics:' . self::page_base() : 'off';
		$saved = get_option( self::FLUSHED_OPTION );
		if ( $saved === $state ) {
			return;
		}
		// A site that never used Pawlytics has nothing to flush: just remember.
		if ( false !== $saved || 'off' !== $state ) {
			flush_rewrite_rules( false );
		}
		update_option( self::FLUSHED_OPTION, $state );
	}

	/* ---- The mapper ------------------------------------------------------ */

	/**
	 * Map one Pawlytics Pet record to the fields this plugin keeps. This is
	 * the allow-list: a field not named here is never copied.
	 *
	 * @param mixed $record Decoded record.
	 * @return array|null Null when it is not a usable record.
	 */
	public static function map_pet( $record ) {
		if ( ! is_array( $record ) || ! isset( $record['id'] ) || ! is_string( $record['id'] ) || '' === trim( $record['id'] ) ) {
			return null;
		}
		$pet = isset( $record['pet'] ) && is_array( $record['pet'] ) ? $record['pet'] : array();
		$get = static function ( $key ) use ( $pet ) {
			return isset( $pet[ $key ] ) ? $pet[ $key ] : null;
		};

		$gender = is_string( $get( 'gender' ) ) ? strtolower( trim( $get( 'gender' ) ) ) : '';
		$birth  = '';
		if ( is_string( $get( 'estimated_birth_date' ) ) && 1 === preg_match( '/^(\d{4})-(\d{2})-(\d{2})/', $get( 'estimated_birth_date' ), $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
			$birth = $m[1] . '-' . $m[2] . '-' . $m[3];
		}
		$breed = array();
		if ( is_array( $get( 'breed' ) ) ) {
			foreach ( $get( 'breed' ) as $one ) {
				$one = is_string( $one ) ? Purrfect_Match_REST::clean_text( $one, 100 ) : '';
				if ( '' !== $one && count( $breed ) < 5 ) {
					$breed[] = $one;
				}
			}
		}
		$fee = null;
		if ( isset( $record['adoption_fee'] ) && is_array( $record['adoption_fee'] ) && isset( $record['adoption_fee']['amount'] ) && is_int( $record['adoption_fee']['amount'] ) ) {
			$currency = isset( $record['adoption_fee']['currency'] ) && is_string( $record['adoption_fee']['currency'] ) ? strtoupper( preg_replace( '/[^A-Za-z]/', '', $record['adoption_fee']['currency'] ) ) : '';
			$fee      = array(
				'amount'   => $record['adoption_fee']['amount'],
				'currency' => substr( $currency, 0, 3 ),
			);
		}

		return array(
			'id'                 => trim( $record['id'] ),
			'alt_id'             => is_string( $get( 'id' ) ) ? trim( $get( 'id' ) ) : '',
			'name'               => is_string( $get( 'name' ) ) ? Purrfect_Match_REST::clean_text( $get( 'name' ), 200 ) : '',
			'story'              => is_string( $get( 'description' ) ) ? Purrfect_Match_REST::clean_text( $get( 'description' ), 20000, true ) : '',
			'species'            => is_string( $get( 'species' ) ) ? Purrfect_Match_REST::clean_text( strtolower( $get( 'species' ) ), 40 ) : '',
			'breed'              => $breed,
			'mixed'              => self::flag( $get( 'mixed' ) ),
			'sex'                => in_array( $gender, array( 'male', 'female' ), true ) ? $gender : '',
			'birth'              => $birth,
			'images'             => self::map_images( $get( 'images' ) ),
			'good_with_dogs'     => self::flag( $get( 'good_with_dogs' ) ),
			'good_with_cats'     => self::flag( $get( 'good_with_cats' ) ),
			'good_with_children' => self::flag( $get( 'good_with_children' ) ),
			'housetrained'       => self::flag( $get( 'housetrained' ) ),
			'video'              => is_string( $get( 'youtube_video_url' ) ) ? self::youtube_url( $get( 'youtube_video_url' ) ) : '',
			'fee'                => $fee,
			'status'             => isset( $record['status'] ) && is_string( $record['status'] ) ? substr( Purrfect_Match_Pet_Outcomes::key( Purrfect_Match_REST::clean_text( $record['status'], 40 ) ), 0, 40 ) : '',
			'needs_foster'       => isset( $record['needs_foster'] ) && true === $record['needs_foster'],
			'since'              => self::since( $record ),
			'adopted_on'         => self::latest_event( $record, array_keys( array_filter( Purrfect_Match_Pet_Outcomes::TABLE, function ( $outcome ) { return 'adopted' === $outcome; } ) ) ),
		);
	}

	/**
	 * When the Pet came in: the date of its latest intake event, from the
	 * event's type and date only (never the people in it).
	 *
	 * @param array $record Raw record.
	 * @return string Y-m-d, or ''.
	 */
	protected static function since( array $record ) {
		return self::latest_event( $record, Purrfect_Match_Site_Numbers::INTAKE_TYPES );
	}

	/**
	 * The date of the latest event of the given types (type and date only).
	 *
	 * @param array    $record Raw record.
	 * @param string[] $types  Event types (the outcome table's wording).
	 * @return string Y-m-d, or ''.
	 */
	protected static function latest_event( array $record, array $types ) {
		$latest = '';
		foreach ( isset( $record['events'] ) && is_array( $record['events'] ) ? $record['events'] : array() as $event ) {
			$type = is_array( $event ) ? Purrfect_Match_Pet_Outcomes::key( isset( $event['type'] ) ? $event['type'] : null ) : '';
			$date = is_array( $event ) && isset( $event['date'] ) && is_string( $event['date'] ) ? substr( $event['date'], 0, 10 ) : '';
			if ( in_array( $type, $types, true ) && 1 === preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) && $date > $latest ) {
				$latest = $date;
			}
		}
		return $latest;
	}

	/**
	 * A flag is true, false, or unknown (null): nothing else.
	 *
	 * @param mixed $value Raw.
	 * @return bool|null
	 */
	protected static function flag( $value ) {
		return is_bool( $value ) ? $value : null;
	}

	/**
	 * A video link, only if it is on YouTube.
	 *
	 * @param string $url Raw.
	 * @return string '' when not acceptable.
	 */
	protected static function youtube_url( $url ) {
		$url   = trim( $url );
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) || empty( $parts['scheme'] ) || ! in_array( strtolower( $parts['scheme'] ), array( 'http', 'https' ), true ) ) {
			return '';
		}
		$host = strtolower( $parts['host'] );
		foreach ( array( 'youtube.com', 'youtube-nocookie.com' ) as $domain ) {
			if ( $host === $domain || substr( $host, -strlen( '.' . $domain ) ) === '.' . $domain ) {
				return esc_url_raw( $url );
			}
		}
		return 'youtu.be' === $host ? esc_url_raw( $url ) : '';
	}

	/**
	 * Photos in order, keeping only the three web sizes.
	 *
	 * @param mixed $images Raw.
	 * @return array List of array( url_256, url_640, url_1080 ).
	 */
	protected static function map_images( $images ) {
		if ( ! is_array( $images ) ) {
			return array();
		}
		$rows = array();
		foreach ( array_values( $images ) as $position => $image ) {
			if ( ! is_array( $image ) ) {
				continue;
			}
			$row = array();
			foreach ( array( 'url_256', 'url_640', 'url_1080' ) as $size ) {
				$url         = isset( $image[ $size ] ) && is_string( $image[ $size ] ) ? trim( $image[ $size ] ) : '';
				$scheme      = '' !== $url ? wp_parse_url( $url, PHP_URL_SCHEME ) : '';
				$row[ $size ] = is_string( $scheme ) && in_array( strtolower( $scheme ), array( 'http', 'https' ), true ) ? esc_url_raw( $url ) : '';
			}
			if ( '' === $row['url_256'] && '' === $row['url_640'] && '' === $row['url_1080'] ) {
				continue;
			}
			$rows[] = array( isset( $image['index'] ) && is_numeric( $image['index'] ) ? (int) $image['index'] : $position, $position, $row );
		}
		usort(
			$rows,
			static function ( $a, $b ) {
				return array( $a[0], $a[1] ) <=> array( $b[0], $b[1] );
			}
		);
		return array_slice( array_column( $rows, 2 ), 0, 10 );
	}

	/* ---- The sync -------------------------------------------------------- */

	/**
	 * A blank result, for the guards that stop a run before it starts.
	 *
	 * @param string $code    Code.
	 * @param string $message Fixed sentence.
	 * @return array
	 */
	protected static function result( $code, $message ) {
		return array(
			'ok'          => false,
			'code'        => $code,
			'created'     => 0,
			'updated'     => 0,
			'unchanged'   => 0,
			'unpublished' => 0,
			'retry_after' => 0,
			'time'        => time(),
			'message'     => $message,
		);
	}

	/**
	 * Why a run can't start now, or null.
	 *
	 * @return array|null A result.
	 */
	protected static function cannot_run() {
		if ( ! self::source_is_pawlytics() ) {
			return self::result( 'wrong_source', __( 'Choose Pawlytics as the Listing source and save first.', 'purrfect-match' ) );
		}
		if ( '' === Purrfect_Match_Pawlytics::key() ) {
			return self::result( 'no_key', Purrfect_Match_Pawlytics::message_for( 'no_key' ) );
		}
		return null;
	}

	/**
	 * Take the lock, in one database statement each way so that two runs in
	 * the same moment can't both have it. (add_option() checks first and then
	 * writes, and update_option() doesn't say who wrote last.) A lock older
	 * than LOCK_STALE is a crashed run's and is taken over.
	 *
	 * @param string $mine This run's "time:token".
	 * @return bool
	 */
	protected static function take_lock( $mine ) {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- the options API can't do this atomically; nothing reads the lock through it, so no cache to clear.
		if ( $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", self::LOCK, $mine ) ) ) {
			return true;
		}
		$held = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::LOCK ) );
		if ( null === $held || time() - (int) $held < self::LOCK_STALE ) {
			return false;
		}
		return (bool) $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", $mine, self::LOCK, $held ) );
		// phpcs:enable
	}

	/**
	 * Run $work holding the lock, so two runs (cron and Sync now) never overlap.
	 *
	 * @param callable $work Returns a result.
	 * @return array What $work returned, or a 'busy' result.
	 */
	protected static function locked( $work ) {
		global $wpdb;
		// "time:token": the token is this run's, so it only ever releases its own lock.
		$mine = time() . ':' . uniqid( '', true );
		if ( ! self::take_lock( $mine ) ) {
			return self::result( 'busy', __( 'A sync is already running. Try again in a minute.', 'purrfect-match' ) );
		}
		try {
			return call_user_func( $work );
		} finally {
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", self::LOCK, $mine ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- as in take_lock().
		}
	}

	/**
	 * Run a sync holding the lock, and record how it went.
	 *
	 * @param callable $work Returns a result.
	 * @return array
	 */
	protected static function with_lock( $work ) {
		$result = self::locked( $work );
		if ( 'busy' === $result['code'] ) {
			return $result;
		}
		update_option( self::RESULT_OPTION, $result, false );
		Purrfect_Match_Success_Stories::flush();
		if ( ! empty( $result['ok'] ) ) {
			update_option( self::LAST_OK_OPTION, $result, false );
			Purrfect_Match_Site_Numbers::recount();
		}
		return $result;
	}

	/**
	 * A full sync: the starting cursor, then every adoptable and in-foster
	 * Pet. This is the only run that may unpublish a Pet that has gone, and
	 * it runs on Sync now, when there is no saved cursor, and daily.
	 *
	 * @return array { ok, code, message, created, updated, unchanged, unpublished, retry_after, time }
	 */
	public static function run() {
		$stop = self::cannot_run();
		if ( $stop ) {
			return $stop;
		}
		if ( time() < (int) get_option( self::RETRY_OPTION, 0 ) ) {
			return self::result( 'waiting', __( 'Pawlytics asked us to wait a little. Try again in a few minutes.', 'purrfect-match' ) );
		}
		return self::with_lock( array( __CLASS__, 'full' ) );
	}

	/**
	 * The scheduled run: the change feed when there is a saved cursor, a full
	 * sync when there is none or the last one is a day old. Waits out a
	 * rate limit.
	 *
	 * @return array
	 */
	public static function run_scheduled() {
		$stop = self::cannot_run();
		if ( $stop ) {
			return $stop;
		}
		if ( time() < (int) get_option( self::RETRY_OPTION, 0 ) ) {
			return self::result( 'waiting', __( 'Waiting out a Pawlytics rate limit.', 'purrfect-match' ) );
		}
		$state = get_option( self::CURSOR_OPTION );
		if ( ! is_array( $state ) || time() - ( isset( $state['full'] ) ? (int) $state['full'] : 0 ) >= self::FULL_EVERY ) {
			return self::with_lock( array( __CLASS__, 'full' ) );
		}
		return self::with_lock( array( __CLASS__, 'incremental' ) );
	}

	/**
	 * The change feed's cursor from a response, or ''.
	 *
	 * @param array $data Decoded response.
	 * @return string
	 */
	protected static function cursor_in( $data ) {
		foreach ( array( 'next_cursor', 'cursor' ) as $key ) {
			if ( isset( $data[ $key ] ) && is_string( $data[ $key ] ) && '' !== $data[ $key ] && strlen( $data[ $key ] ) <= 500 ) {
				return $data[ $key ];
			}
		}
		return '';
	}

	/**
	 * Pawlytics asked us to slow down: every job waits a minute to an hour.
	 *
	 * @param int $retry_after Seconds Pawlytics asked for.
	 * @return int When to try again.
	 */
	public static function back_off( $retry_after ) {
		$until = time() + min( 3600, max( 60, (int) $retry_after ) );
		update_option( self::RETRY_OPTION, $until, false );
		return $until;
	}

	/**
	 * Fail a run: record it, set the retry for a rate limit, write nothing.
	 *
	 * @param string $code        Failure code.
	 * @param int    $retry_after Seconds from Pawlytics, if any.
	 * @return array
	 */
	protected static function failed( $code, $retry_after ) {
		$result                = self::result( $code, Purrfect_Match_Pawlytics::message_for( $code ) );
		$result['retry_after'] = (int) $retry_after;
		if ( 'rate_limited' === $code ) {
			wp_schedule_single_event( self::back_off( $retry_after ), self::CRON_HOOK );
		}
		return $result;
	}

	/**
	 * The body of a full sync (see run()).
	 *
	 * @return array
	 */
	public static function full() {
		// The starting cursor is taken before the full read, so a change made
		// while it runs is seen next time. It is saved only after the read is
		// applied. If the feed can't give one, there is none and the next run is full.
		$start    = Purrfect_Match_Pawlytics::request( '/changes' );
		$cursor   = '';
		if ( 'ok' === $start['code'] ) {
			$cursor = self::cursor_in( $start['data'] );
		} elseif ( in_array( $start['code'], array( 'rate_limited', 'rejected', 'forbidden' ), true ) ) {
			return self::failed( $start['code'], $start['retry_after'] );
		}

		$read = self::read_all();
		if ( 'ok' !== $read['code'] ) {
			return self::failed( $read['code'], $read['retry_after'] );
		}

		// What became of the Pets that dropped out, found before anything is written.
		$gone = self::resolve_gone( $read['pets'] );
		if ( 'ok' !== $gone['code'] ) {
			return self::failed( $gone['code'], $gone['retry_after'] );
		}

		$result       = self::result( 'ok', '' );
		$result       = array_merge( $result, self::apply( $read['pets'], $gone['gone'] ) );
		$result['ok'] = true;
		if ( '' !== $cursor ) {
			update_option( self::CURSOR_OPTION, array( 'cursor' => $cursor, 'full' => time() ), false );
		} else {
			delete_option( self::CURSOR_OPTION );
		}
		delete_option( self::RETRY_OPTION );
		// The organization's details ride along with each full read; a failure keeps the last good copy.
		Purrfect_Match_Pawlytics_Org::refresh();
		return $result;
	}

	/**
	 * The body of a change-feed run: read a few pages of changes, fetch only
	 * the Pets that changed, apply them, and only then move the cursor.
	 * Never infers that a Pet is gone: a failed or missing fetch changes
	 * nothing, and only a Pet Pawlytics now reports as not adoptable is
	 * unpublished.
	 *
	 * @return array
	 */
	public static function incremental() {
		$state  = get_option( self::CURSOR_OPTION );
		$cursor = is_array( $state ) && ! empty( $state['cursor'] ) ? (string) $state['cursor'] : '';
		if ( '' === $cursor ) {
			return self::full();
		}

		$ids  = array();
		$more = true;
		for ( $page = 0; $more && $page < self::MAX_CHANGE_PAGES; $page++ ) {
			$response = Purrfect_Match_Pawlytics::request( '/changes', array( 'cursor' => $cursor ) );
			if ( 'ok' !== $response['code'] ) {
				return self::failed( $response['code'], $response['retry_after'] );
			}
			$data = $response['data'];
			if ( ! isset( $data['data'] ) || ! is_array( $data['data'] ) ) {
				return self::failed( 'unexpected', 0 );
			}
			foreach ( $data['data'] as $change ) {
				if ( is_array( $change ) && isset( $change['id'], $change['resource'] ) && is_string( $change['id'] ) && is_string( $change['resource'] )
					&& 1 === preg_match( '/pet/i', $change['resource'] ) && '' !== $change['id'] && strlen( $change['id'] ) <= 100 ) {
					$ids[ $change['id'] ] = true;
				}
			}
			$next = self::cursor_in( $data );
			$more = ! empty( $data['has_more'] ) && '' !== $next;
			if ( '' !== $next ) {
				$cursor = $next;
			} elseif ( ! empty( $data['has_more'] ) ) {
				return self::failed( 'unexpected', 0 );
			}
		}
		$ids = array_keys( $ids );

		// Too many changes to fetch one by one: a full read is cheaper.
		if ( count( $ids ) > self::MAX_FETCH ) {
			return self::full();
		}

		// Match each id to a post by either id the post knows.
		$known = array();
		foreach ( self::existing() as $pl => $post_id ) {
			$known[ $pl ] = $pl;
			$alt          = Purrfect_Match_Pets::text( $post_id, 'alt_id' );
			if ( '' !== $alt ) {
				$known[ $alt ] = $pl;
			}
		}
		$pets    = array();
		$classes = array();
		foreach ( $ids as $id ) {
			$fetch    = isset( $known[ $id ] ) ? $known[ $id ] : $id;
			$response = Purrfect_Match_Pawlytics::request( '/pets/' . rawurlencode( $fetch ) );
			if ( 'ok' !== $response['code'] ) {
				if ( 'not_found' === $response['code'] ) {
					continue; // Deleted, or an id this endpoint doesn't know: the daily full read settles it.
				}
				return self::failed( $response['code'], $response['retry_after'] );
			}
			$record = isset( $response['data']['data'] ) && is_array( $response['data']['data'] ) ? $response['data']['data'] : $response['data'];
			$mapped = self::map_pet( $record );
			if ( null !== $mapped ) {
				$pets[ $mapped['id'] ]    = $mapped;
				$classes[ $mapped['id'] ] = Purrfect_Match_Pet_Outcomes::classify( $record );
			}
		}

		$result       = self::result( 'ok', '' );
		$result       = array_merge( $result, self::apply_changes( $pets, $classes ) );
		$result['ok'] = true;
		update_option( self::CURSOR_OPTION, array( 'cursor' => $cursor, 'full' => isset( $state['full'] ) ? (int) $state['full'] : 0 ), false );
		delete_option( self::RETRY_OPTION );
		return $result;
	}

	/**
	 * Read every page of every status. Unless the code is 'ok' the read is incomplete and must not be written.
	 *
	 * @return array { code: 'ok'|failure code, retry_after: int, pets: array Mapped Pets keyed by Pawlytics id }
	 */
	protected static function read_all() {
		$pets = array();
		$read = Purrfect_Match_Pawlytics::each_pet(
			self::STATUSES,
			static function ( $record ) use ( &$pets ) {
				$mapped = self::map_pet( $record );
				// A Pet Pawlytics returned but we can't show (no name) is "seen": it is left as it is, never unpublished as gone.
				if ( null !== $mapped ) {
					$pets[ $mapped['id'] ] = $mapped;
				}
			}
		);
		return $read + array( 'pets' => $pets );
	}

	/**
	 * The Pawlytics id => post id map, in one query. Trashed posts are
	 * included so a Pet staff trashed is not created again.
	 *
	 * @return array
	 */
	protected static function existing() {
		$ids = get_posts(
			array(
				'post_type'      => Purrfect_Match_Pets::POST_TYPE,
				'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future', 'trash' ),
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);
		$map = array();
		foreach ( $ids as $post_id ) {
			$pl = Purrfect_Match_Pets::text( $post_id, 'id' );
			if ( '' !== $pl ) {
				$map[ $pl ] = (int) $post_id;
			}
		}
		return $map;
	}

	/**
	 * Pawlytics ids of the Pets staff deleted for good.
	 *
	 * @return string[]
	 */
	public static function deleted_ids() {
		$ids = get_option( self::DELETED_OPTION, array() );
		return is_array( $ids ) ? array_values( array_map( 'strval', $ids ) ) : array();
	}

	/**
	 * A Pet post is being deleted for good (by staff, or from the trash after
	 * 30 days): remember it, or the next sync would publish it again.
	 *
	 * @param int $post_id Post.
	 * @return void
	 */
	public function remember_deleted( $post_id ) {
		if ( Purrfect_Match_Pets::POST_TYPE !== get_post_type( $post_id ) ) {
			return;
		}
		$pl_id = Purrfect_Match_Pets::text( $post_id, 'id' );
		$ids   = self::deleted_ids();
		if ( '' !== $pl_id && ! in_array( $pl_id, $ids, true ) ) {
			$ids[] = $pl_id;
			update_option( self::DELETED_OPTION, $ids, false );
		}
	}

	/**
	 * Create or update one Pet post.
	 *
	 * @param array $pet      Mapped Pet.
	 * @param array $existing Pawlytics id => post id, updated when a post is created.
	 * @param array $counts   Counts, updated.
	 * @return void
	 */
	protected static function write_pet( array $pet, array &$existing, array &$counts ) {
		if ( '' === $pet['name'] ) {
			return; // Returned, but nothing to show: leave any post as it is.
		}
		$id = $pet['id'];
		if ( ! isset( $existing[ $id ] ) ) {
			if ( in_array( (string) $id, self::deleted_ids(), true ) ) {
				return; // Staff deleted it here: it stays off the site until they bring it back.
			}
			$post_id = self::create( $pet );
			if ( $post_id ) {
				$existing[ $id ] = $post_id;
				$counts['created']++;
			}
			return;
		}
		// A Pet listed again forgets its outcome; one that was adopted has returned to the rescue.
		Purrfect_Match_Pet_Outcomes::listed_again( $existing[ $id ] );
		$counts[ self::update( $existing[ $id ], $pet ) ? 'updated' : 'unchanged' ]++;
	}

	/**
	 * Settle a Pet Pawlytics no longer lists as adoptable: apply its outcome.
	 * An adopted Pet keeps its page (its facts are refreshed); everything else
	 * comes down. Nothing is done when the status isn't clear.
	 *
	 * @param int        $post_id Pet post.
	 * @param array      $result  From Purrfect_Match_Pet_Outcomes::classify() (or outcome 'removed').
	 * @param array|null $pet     Mapped Pet, to refresh an adopted Pet's facts.
	 * @return bool Whether a published page was taken down.
	 */
	protected static function settle( $post_id, array $result, $pet ) {
		if ( in_array( $result['outcome'], array( 'listed', 'unclear' ), true ) ) {
			return false;
		}
		if ( 'adopted' === $result['outcome'] && is_array( $pet ) && '' !== $pet['name'] ) {
			self::update( $post_id, $pet );
		}
		return Purrfect_Match_Pet_Outcomes::apply( $post_id, $result['outcome'], $result['detail'] );
	}

	/**
	 * Find out what became of the published Pets that were not in a complete
	 * read, before anything is written: one fetch each (a few per run).
	 *
	 * @param array $pets Mapped Pets keyed by Pawlytics id (the complete read).
	 * @return array { code: 'ok'|failure code, retry_after: int, gone: id => array( class, pet ) }
	 */
	protected static function resolve_gone( array $pets ) {
		$gone = array();
		foreach ( self::existing() as $id => $post_id ) {
			if ( isset( $pets[ $id ] ) || count( $gone ) >= self::MAX_FETCH ) {
				continue;
			}
			$post = get_post( $post_id );
			if ( ! $post || 'publish' !== $post->post_status || '' !== get_post_meta( $post_id, Purrfect_Match_Pet_Outcomes::META_OUTCOME, true ) ) {
				continue; // Not live, or already settled (a memorial staff published stays).
			}
			$response = Purrfect_Match_Pawlytics::request( '/pets/' . rawurlencode( $id ) );
			if ( 'not_found' === $response['code'] ) {
				$gone[ $id ] = array( array( 'outcome' => 'removed', 'detail' => '' ), null );
				continue;
			}
			if ( in_array( $response['code'], array( 'rate_limited', 'rejected', 'forbidden' ), true ) ) {
				return array( 'code' => $response['code'], 'retry_after' => $response['retry_after'], 'gone' => array() );
			}
			if ( 'ok' !== $response['code'] ) {
				continue; // One Pet we can't look up now stays as it is; it is tried again next run.
			}
			$record      = isset( $response['data']['data'] ) && is_array( $response['data']['data'] ) ? $response['data']['data'] : $response['data'];
			$gone[ $id ] = array( Purrfect_Match_Pet_Outcomes::classify( $record ), self::map_pet( $record ) );
		}
		return array( 'code' => 'ok', 'retry_after' => 0, 'gone' => $gone );
	}

	/**
	 * Write a complete read: every Pet returned, and take down any Pet post
	 * that was not returned.
	 *
	 * @param array $pets Mapped Pets keyed by Pawlytics id.
	 * @param array $gone What became of the Pets not returned: id => array( class, pet ).
	 * @return array Counts.
	 */
	protected static function apply( array $pets, array $gone = array() ) {
		$counts   = array( 'created' => 0, 'updated' => 0, 'unchanged' => 0, 'unpublished' => 0 );
		$existing = self::existing();
		foreach ( $pets as $pet ) {
			self::write_pet( $pet, $existing, $counts );
		}
		foreach ( $existing as $id => $post_id ) {
			if ( ! isset( $pets[ $id ] ) && isset( $gone[ $id ] ) && self::settle( $post_id, $gone[ $id ][0], $gone[ $id ][1] ) ) {
				$counts['unpublished']++;
			}
		}
		return $counts;
	}

	/**
	 * Write the Pets the change feed named. A Pet Pawlytics now reports as
	 * anything but adoptable or in foster comes down; one it lists is written.
	 *
	 * @param array $pets    Mapped Pets keyed by Pawlytics id.
	 * @param array $classes Their outcomes, from Purrfect_Match_Pet_Outcomes::classify().
	 * @return array Counts.
	 */
	protected static function apply_changes( array $pets, array $classes ) {
		$counts   = array( 'created' => 0, 'updated' => 0, 'unchanged' => 0, 'unpublished' => 0 );
		$existing = self::existing();
		foreach ( $pets as $id => $pet ) {
			if ( 'listed' === $classes[ $id ]['outcome'] ) {
				self::write_pet( $pet, $existing, $counts );
			} elseif ( isset( $existing[ $id ] ) && self::settle( $existing[ $id ], $classes[ $id ], $pet ) ) {
				$counts['unpublished']++;
			}
		}
		return $counts;
	}

	/**
	 * The meta a Pet keeps, as stored values.
	 *
	 * @param array $pet Mapped Pet.
	 * @return array key => value
	 */
	protected static function meta_for( array $pet ) {
		$meta = array();
		foreach ( $pet as $field => $value ) {
			if ( in_array( $field, array( 'name', 'story' ), true ) ) {
				continue;
			}
			if ( is_bool( $value ) ) {
				$value = $value ? '1' : '0';
			} elseif ( null === $value ) {
				$value = '';
			}
			$meta[ Purrfect_Match_Pets::key( $field ) ] = $value;
		}
		return $meta;
	}

	/**
	 * The Story as post content: escaped, because it is plain text from a
	 * third party and the theme prints post content as HTML (ADR 0004).
	 * Square brackets too: WordPress runs shortcodes in post content.
	 *
	 * @param string $story Plain text.
	 * @return string
	 */
	protected static function story_html( $story ) {
		return self::no_shortcodes( esc_html( $story ) );
	}

	/**
	 * HTML whose square brackets show as text, so WordPress finds no shortcode
	 * in it. Written the way WordPress itself stores them (kses), so a saved
	 * Story still matches the one it came from.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public static function no_shortcodes( $html ) {
		return str_replace( array( '[', ']' ), array( '&#091;', '&#093;' ), $html );
	}

	/**
	 * A name as a post title: escaped, so it is the same after WordPress's
	 * filtering (kses) as before, and no theme can print it as markup.
	 * Read it back with Purrfect_Match_Pets::name().
	 *
	 * @param string $name Plain text.
	 * @return string
	 */
	protected static function title_html( $name ) {
		return esc_html( $name );
	}

	/**
	 * Create a Pet post.
	 *
	 * @param array  $pet     Mapped Pet.
	 * @param string $outcome Outcome it starts with ('' for a listed Pet), stored
	 *                        with the post, as every field is, so a run cut
	 *                        short never leaves a public page without them.
	 * @return int Post id, 0 when it couldn't be created.
	 */
	protected static function create( array $pet, $outcome = '' ) {
		$suffix  = substr( strtolower( preg_replace( '/[^A-Za-z0-9]/', '', $pet['id'] ) ), 0, 6 );
		$post_id = wp_insert_post(
			wp_slash(
				array(
					'post_type'    => Purrfect_Match_Pets::POST_TYPE,
					'post_status'  => 'publish',
					'post_title'   => self::title_html( $pet['name'] ),
					'post_content' => self::story_html( $pet['story'] ),
					'post_name'    => sanitize_title( $pet['name'] ) . '-' . $suffix,
					'meta_input'   => self::meta_for( $pet ) + ( '' === $outcome ? array() : array( Purrfect_Match_Pet_Outcomes::META_OUTCOME => $outcome ) ),
				)
			)
		);
		if ( ! $post_id || is_wp_error( $post_id ) ) {
			return 0;
		}
		Purrfect_Match_Pets::story_is_from_source( $post_id );
		return (int) $post_id;
	}

	/**
	 * Update a Pet post from Pawlytics. The title, facts and status follow
	 * Pawlytics; the Story only while staff haven't changed it; the web
	 * address never.
	 *
	 * @param int   $post_id Post.
	 * @param array $pet     Mapped Pet.
	 * @return bool Whether anything changed.
	 */
	protected static function update( $post_id, array $pet ) {
		$post = get_post( $post_id );
		if ( ! $post || 'trash' === $post->post_status ) {
			return false;
		}
		$changed = false;
		$fields  = array( 'ID' => $post_id );

		if ( self::title_html( $pet['name'] ) !== $post->post_title ) {
			$fields['post_title'] = self::title_html( $pet['name'] );
		}
		$unpublished = Purrfect_Match_Pets::text( $post_id, 'unpublished' );
		if ( 'draft' === $post->post_status && 'removed' === $unpublished ) {
			$fields['post_status'] = 'publish';
		}
		if ( Purrfect_Match_Pets::has_source_story( $post ) && self::story_html( $pet['story'] ) !== $post->post_content ) {
			$fields['post_content'] = self::story_html( $pet['story'] );
		}
		if ( count( $fields ) > 1 ) {
			wp_update_post( wp_slash( $fields ) );
			$changed = true;
			if ( isset( $fields['post_content'] ) ) {
				Purrfect_Match_Pets::story_is_from_source( $post_id );
			}
		}
		if ( '' !== $unpublished ) {
			delete_post_meta( $post_id, Purrfect_Match_Pets::key( 'unpublished' ) );
		}
		foreach ( self::meta_for( $pet ) as $key => $value ) {
			if ( get_post_meta( $post_id, $key, true ) !== $value ) {
				update_post_meta( $post_id, $key, wp_slash( $value ) );
				$changed = true;
			}
		}
		return $changed;
	}

	/* ---- Pets adopted before this site used Pawlytics ---------------------- */

	/**
	 * Add a page for each Pet adopted in the last EARLIER_DAYS that this site
	 * has none for. The sync only follows Pets it has seen listed, so these
	 * would never reach the Adopted gallery. Runs in the background, and only
	 * after staff ask: every page it adds is public. Pets that have a post in
	 * any state, or that staff deleted, are left alone, so asking again after
	 * an unfinished run carries on from there.
	 *
	 * @return array { time, state, added }
	 */
	public static function add_earlier_adoptions() {
		$result = self::cannot_run();
		if ( ! $result && time() < (int) get_option( self::RETRY_OPTION, 0 ) ) {
			$result = self::result( 'rate_limited', '' );
		}
		if ( ! $result ) {
			$result = self::locked( array( __CLASS__, 'earlier_adoptions' ) );
			Purrfect_Match_Success_Stories::flush();
		}
		$state = array( 'time' => time(), 'state' => $result['ok'] ? 'done' : $result['code'], 'added' => $result['created'] );
		update_option( self::EARLIER_OPTION, $state, false );
		return $state;
	}

	/**
	 * The body of add_earlier_adoptions(). Nothing is added unless the whole
	 * list was read.
	 *
	 * @return array A result.
	 */
	public static function earlier_adoptions() {
		$from = gmdate( 'Y-m-d', time() - self::EARLIER_DAYS * DAY_IN_SECONDS );
		$to   = gmdate( 'Y-m-d', time() + DAY_IN_SECONDS ); // Today, wherever the rescue is.
		$pets = array();
		$read = Purrfect_Match_Pawlytics::each_pet(
			array( 'adopted' ),
			static function ( $record ) use ( &$pets, $from, $to ) {
				$class = Purrfect_Match_Pet_Outcomes::classify( $record );
				$pet   = 'adopted' === $class['outcome'] ? self::map_pet( $record ) : null;
				// Without an adoption date there is no telling how long ago it was.
				if ( null !== $pet && '' !== $pet['name'] && $pet['adopted_on'] >= $from && $pet['adopted_on'] <= $to ) {
					$pets[ $pet['id'] ] = $pet;
				}
			}
		);
		if ( 'ok' !== $read['code'] ) {
			if ( 'rate_limited' === $read['code'] ) {
				self::back_off( $read['retry_after'] );
			}
			return self::result( $read['code'], '' );
		}
		$result       = self::result( 'ok', '' );
		$result['ok'] = true;
		$known        = self::existing() + array_flip( self::deleted_ids() );
		foreach ( array_diff_key( $pets, $known ) as $pet ) {
			if ( self::create( $pet, 'adopted' ) ) {
				$result['created']++;
			} else {
				$result['ok']   = false;
				$result['code'] = 'not_saved';
			}
		}
		return $result;
	}

	/**
	 * Print the button that adds them, and how the last time went.
	 *
	 * @param string $url The Sync now address, with its nonce.
	 * @return void
	 */
	protected static function render_earlier_adoptions( $url ) {
		echo '<p><a class="button" href="' . esc_url( add_query_arg( array( 'pm_earlier' => 1 ), $url ) ) . '">' . esc_html__( 'Add recent adoptions', 'purrfect-match' ) . '</a> ';
		/* translators: %d: how many days. */
		echo '<span class="description">' . esc_html( sprintf( __( 'Publishes a page for each Pet adopted in the last %d days that isn\'t on this site yet, for the Adopted gallery.', 'purrfect-match' ), self::EARLIER_DAYS ) ) . '</span></p>';

		$last = get_option( self::EARLIER_OPTION );
		if ( ! is_array( $last ) || ! isset( $last['time'], $last['state'], $last['added'] ) ) {
			return;
		}
		$ok = true;
		if ( 'done' === $last['state'] ) {
			/* translators: 1: how many Pets, 2: how long ago, e.g. "5 mins". */
			$line = sprintf( _n( '%1$d adopted Pet added %2$s ago.', '%1$d adopted Pets added %2$s ago.', (int) $last['added'], 'purrfect-match' ), (int) $last['added'], human_time_diff( (int) $last['time'], time() ) );
		} elseif ( 'waiting' === $last['state'] && time() - (int) $last['time'] < self::LOCK_STALE ) {
			$line = __( 'Adding recent adoptions in the background. Reload this page in a minute.', 'purrfect-match' );
		} else {
			$ok  = false;
			$why = Purrfect_Match_Pawlytics::message_for( $last['state'] );
			if ( 'busy' === $last['state'] ) {
				$why = __( 'A sync was running.', 'purrfect-match' );
			} elseif ( 'not_saved' === $last['state'] ) {
				$why = __( 'WordPress couldn\'t save every page.', 'purrfect-match' );
			} elseif ( 'waiting' === $last['state'] ) {
				$why = __( 'The job hasn\'t run, or didn\'t finish. It needs WordPress\'s scheduled tasks (WP-Cron) to be working.', 'purrfect-match' );
			} elseif ( 'rate_limited' === $last['state'] && time() < (int) get_option( self::RETRY_OPTION, 0 ) ) {
				/* translators: %s: how long, e.g. "5 mins". */
				$why = sprintf( __( 'Pawlytics asked us to wait another %s.', 'purrfect-match' ), human_time_diff( time(), (int) get_option( self::RETRY_OPTION, 0 ) ) );
			}
			/* translators: %s: why. */
			$line = sprintf( __( 'Recent adoptions weren\'t all added: %s Press the button to try again.', 'purrfect-match' ), $why );
		}
		echo '<p class="pm-pawlytics-result ' . ( $ok ? 'is-ok' : 'is-error' ) . '" role="status">' . esc_html( $line ) . '</p>';
	}

	/* ---- Sync now ---------------------------------------------------------- */

	/**
	 * The Sync now request: capability, then nonce, then the sync.
	 *
	 * @param array $get Query args.
	 * @return array|WP_Error
	 */
	public static function sync_request( array $get ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new WP_Error( 'pm_forbidden', __( 'You can\'t sync Pets.', 'purrfect-match' ), array( 'status' => 403 ) );
		}
		$nonce = isset( $get['_wpnonce'] ) && is_scalar( $get['_wpnonce'] ) ? sanitize_text_field( wp_unslash( (string) $get['_wpnonce'] ) ) : '';
		if ( '' === $nonce || ! wp_verify_nonce( $nonce, self::ACTION ) ) {
			return new WP_Error( 'pm_bad_nonce', __( 'This link has expired. Go back and try again.', 'purrfect-match' ), array( 'status' => 403 ) );
		}
		if ( ! empty( $get['pm_earlier'] ) ) {
			$stop = self::cannot_run();
			if ( ! $stop ) {
				// In the background: the adopted list can be years long.
				update_option( self::EARLIER_OPTION, array( 'time' => time(), 'state' => 'waiting', 'added' => 0 ), false );
				wp_schedule_single_event( time(), self::EARLIER_HOOK );
			}
			return $stop ? $stop : self::result( 'scheduled', '' );
		}
		if ( ! empty( $get['pm_bring_back'] ) ) {
			$deleted = self::deleted_ids();
			delete_option( self::DELETED_OPTION ); // The full sync below creates the listed ones again.
			$result = self::run();
			// The rest stay deleted: "Add recent adoptions" must not publish them.
			$rest = array_diff( $deleted, array_map( 'strval', array_keys( self::existing() ) ) );
			if ( $rest ) {
				update_option( self::DELETED_OPTION, array_values( $rest ), false );
			}
			return $result;
		}
		return self::run();
	}

	/**
	 * The admin-post.php handler: sync, then back to the settings page.
	 *
	 * @return void
	 */
	public function handle() {
		$result = self::sync_request( $_GET ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked in sync_request().
		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => (int) $result->data['status'] ) );
		}
		if ( ! empty( $result['ok'] ) ) {
			// Sync now also brings the Site numbers up to date, in the background (they read every list).
			wp_schedule_single_event( time(), Purrfect_Match_Site_Numbers::CRON_HOOK );
		}
		wp_safe_redirect( add_query_arg( array( 'page' => Purrfect_Match_Settings::PAGE ), admin_url( 'options-general.php' ) ) . '#pm_section_listing' );
		exit;
	}

	/**
	 * Print Sync now and the last result, under the key field.
	 *
	 * @return void
	 */
	public static function render_sync_controls() {
		$url = wp_nonce_url( add_query_arg( array( 'action' => self::ACTION ), admin_url( 'admin-post.php' ) ), self::ACTION );
		echo '<p><a class="button" href="' . esc_url( $url ) . '">' . esc_html__( 'Sync now', 'purrfect-match' ) . '</a> ';
		echo '<span class="description">' . esc_html__( 'Reads your Pets from Pawlytics now.', 'purrfect-match' ) . '</span></p>';
		self::render_earlier_adoptions( $url );

		$deleted = count( self::deleted_ids() );
		if ( $deleted ) {
			/* translators: %d: how many Pets. */
			echo '<p class="description">' . esc_html( sprintf( _n( '%d Pet deleted on this site is left out of every sync.', '%d Pets deleted on this site are left out of every sync.', $deleted, 'purrfect-match' ), $deleted ) ) . ' <a href="' . esc_url( add_query_arg( array( 'pm_bring_back' => 1 ), $url ) ) . '">' . esc_html__( 'Bring back any that are still listed', 'purrfect-match' ) . '</a></p>';
		}

		$org = Purrfect_Match_Pawlytics_Org::get();
		if ( $org && isset( $org['time'] ) ) {
			/* translators: %s: how long ago, e.g. "5 mins". */
			echo '<p class="description">' . esc_html( sprintf( __( 'Organization details updated %s ago.', 'purrfect-match' ), human_time_diff( (int) $org['time'], time() ) ) ) . '</p>';
		}
		$numbers = get_option( Purrfect_Match_Site_Numbers::OPTION );
		if ( is_array( $numbers ) && ! empty( $numbers['time'] ) ) {
			/* translators: %s: how long ago, e.g. "5 mins". */
			echo '<p class="description">' . esc_html( sprintf( __( 'Site numbers updated %s ago.', 'purrfect-match' ), human_time_diff( (int) $numbers['time'], time() ) ) ) . '</p>';
		}
		$numbers_error = get_option( Purrfect_Match_Site_Numbers::ERROR );
		if ( is_string( $numbers_error ) && '' !== $numbers_error ) {
			/* translators: %s: why, e.g. "Couldn't reach Pawlytics…". */
			echo '<p class="pm-pawlytics-result is-error">' . esc_html( sprintf( __( 'The site numbers couldn\'t be refreshed: %s The last ones are shown for three days, then your fallback text.', 'purrfect-match' ), Purrfect_Match_Pawlytics::message_for( $numbers_error ) ) ) . '</p>';
		}
		$org_error = get_option( Purrfect_Match_Pawlytics_Org::ERROR );
		if ( is_string( $org_error ) && '' !== $org_error ) {
			/* translators: %s: why, e.g. "Couldn't reach Pawlytics…". */
			echo '<p class="pm-pawlytics-result is-error">' . esc_html( sprintf( __( 'The organization details couldn\'t be refreshed: %s The last copy is still shown.', 'purrfect-match' ), Purrfect_Match_Pawlytics::message_for( $org_error ) ) ) . '</p>';
		}
		$ok = get_option( self::LAST_OK_OPTION );
		if ( is_array( $ok ) && isset( $ok['time'] ) ) {
			self::print_result_line( $ok );
		}
		$last = get_option( self::RESULT_OPTION );
		if ( is_array( $last ) && isset( $last['time'] ) && empty( $last['ok'] ) ) {
			self::print_result_line( $last );
		}
		$options = Purrfect_Match_Settings::get_options();
		if ( 'any' !== $options['type'] && ! Purrfect_Match_Pet_Pages::cards( $options['type'] ) && Purrfect_Match_Pet_Pages::cards( 'any' ) ) {
			echo '<p class="pm-pawlytics-result is-error">' . esc_html__( 'None of your Pets match the Animal type below, so your list is empty. Choose another type, or Any.', 'purrfect-match' ) . '</p>';
		}
	}

	/**
	 * One line about a sync result: what it did, or why it failed.
	 *
	 * @param array $last A stored result.
	 * @return void
	 */
	protected static function print_result_line( array $last ) {
		$when = human_time_diff( (int) $last['time'], time() );
		if ( ! empty( $last['ok'] ) ) {
			$line = sprintf(
				/* translators: 1: how long ago, 2: Pets added, 3: updated, 4: unchanged, 5: unpublished. */
				__( 'Last synced %1$s ago: %2$d added, %3$d updated, %4$d unchanged, %5$d unpublished.', 'purrfect-match' ),
				$when,
				(int) $last['created'],
				(int) $last['updated'],
				(int) $last['unchanged'],
				(int) $last['unpublished']
			);
			echo '<p class="pm-pawlytics-result is-ok" role="status">' . esc_html( $line ) . '</p>';
			return;
		}
		/* translators: 1: how long ago, 2: why it failed. */
		$line = sprintf( __( 'Last sync failed %1$s ago: %2$s Your Pets are unchanged.', 'purrfect-match' ), $when, isset( $last['message'] ) ? (string) $last['message'] : '' );
		echo '<p class="pm-pawlytics-result is-error" role="status">' . esc_html( $line ) . '</p>';
	}
}
