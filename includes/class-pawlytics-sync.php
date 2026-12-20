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

	const POST_TYPE     = 'pm_pet';
	const RESULT_OPTION = 'purrfect_match_pawlytics_sync';
	const FLUSHED_OPTION = 'purrfect_match_pet_rewrite';
	const LOCK          = 'pm_pawlytics_sync_lock';
	const ACTION        = 'pm_pawlytics_sync';
	const STATUSES      = array( 'adoptable', 'in-foster' );
	const PAGE_SIZE     = 100;
	const MAX_PAGES     = 50;

	/**
	 * Register the Sync now action and the post type.
	 *
	 * @return void
	 */
	public function hooks() {
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle' ) );
		add_action( 'init', array( $this, 'register_post_type' ) );
		add_action( 'init', array( $this, 'maybe_flush_rewrites' ), 20 );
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
			self::POST_TYPE,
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
			'status'             => isset( $record['status'] ) && is_string( $record['status'] ) ? Purrfect_Match_REST::clean_text( strtolower( $record['status'] ), 40 ) : '',
			'needs_foster'       => isset( $record['needs_foster'] ) && true === $record['needs_foster'],
		);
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
	 * Read every adoptable and in-foster Pet, then write them.
	 *
	 * Nothing is written unless every request succeeded, so a rate limit or
	 * an outage never unpublishes a Pet, and the last-synced Pets stay up.
	 *
	 * @return array { ok, code, message, created, updated, unchanged, unpublished, retry_after, time }
	 */
	public static function run() {
		$result = array(
			'ok'          => false,
			'code'        => 'wrong_source',
			'created'     => 0,
			'updated'     => 0,
			'unchanged'   => 0,
			'unpublished' => 0,
			'retry_after' => 0,
			'time'        => time(),
		);
		if ( ! self::source_is_pawlytics() ) {
			$result['message'] = __( 'Choose Pawlytics as the Listing source and save first.', 'purrfect-match' );
			return $result;
		}
		if ( '' === Purrfect_Match_Pawlytics::key() ) {
			$result['code']    = 'no_key';
			$result['message'] = Purrfect_Match_Pawlytics::message_for( 'no_key' );
			return $result;
		}
		if ( get_transient( self::LOCK ) ) {
			$result['code']    = 'busy';
			$result['message'] = __( 'A sync is already running. Try again in a minute.', 'purrfect-match' );
			return $result;
		}
		set_transient( self::LOCK, time(), 5 * MINUTE_IN_SECONDS );

		$read = self::read_all();
		if ( 'ok' !== $read['code'] ) {
			$result['code']        = $read['code'];
			$result['retry_after'] = $read['retry_after'];
			$result['message']     = Purrfect_Match_Pawlytics::message_for( $read['code'] );
			delete_transient( self::LOCK );
			update_option( self::RESULT_OPTION, $result, false );
			return $result;
		}

		$result = array_merge( $result, self::apply( $read['pets'] ) );
		$result['ok']      = true;
		$result['code']    = 'ok';
		$result['message'] = '';
		delete_transient( self::LOCK );
		update_option( self::RESULT_OPTION, $result, false );
		return $result;
	}

	/**
	 * Read every page of every status.
	 *
	 * @return array { code: 'ok'|failure code, retry_after: int, pets: array Mapped Pets keyed by Pawlytics id }
	 */
	protected static function read_all() {
		$pets = array();
		foreach ( self::STATUSES as $status ) {
			$cursor = '';
			for ( $page = 0; ; $page++ ) {
				if ( $page >= self::MAX_PAGES ) {
					return self::read_failed( 'unexpected', 0 );
				}
				$query = array( 'status' => $status, 'limit' => self::PAGE_SIZE );
				if ( '' !== $cursor ) {
					$query['cursor'] = $cursor;
				}
				$response = Purrfect_Match_Pawlytics::request( '/pets', $query );
				if ( 'ok' !== $response['code'] ) {
					return self::read_failed( $response['code'], $response['retry_after'] );
				}
				$data = $response['data'];
				if ( ! isset( $data['data'] ) || ! is_array( $data['data'] ) ) {
					return self::read_failed( 'unexpected', 0 );
				}
				foreach ( $data['data'] as $record ) {
					$mapped = self::map_pet( $record );
					if ( null === $mapped ) {
						continue;
					}
					// A Pet Pawlytics returned but we can't show (no name) is "seen": it is left as it is, never unpublished as gone.
					$pets[ $mapped['id'] ] = $mapped;
				}
				if ( empty( $data['has_more'] ) ) {
					break;
				}
				$cursor = isset( $data['next_cursor'] ) && is_string( $data['next_cursor'] ) ? $data['next_cursor'] : '';
				if ( '' === $cursor ) {
					return self::read_failed( 'unexpected', 0 );
				}
			}
		}
		return array( 'code' => 'ok', 'retry_after' => 0, 'pets' => $pets );
	}

	/**
	 * A failed read: nothing from it may be written.
	 *
	 * @param string $code        Failure code.
	 * @param int    $retry_after Seconds, when Pawlytics said.
	 * @return array
	 */
	protected static function read_failed( $code, $retry_after ) {
		return array( 'code' => $code, 'retry_after' => (int) $retry_after, 'pets' => array() );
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
				'post_type'      => self::POST_TYPE,
				'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future', 'trash' ),
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);
		$map = array();
		foreach ( $ids as $post_id ) {
			$pl = get_post_meta( $post_id, '_pm_pl_id', true );
			if ( is_string( $pl ) && '' !== $pl ) {
				$map[ $pl ] = (int) $post_id;
			}
		}
		return $map;
	}

	/**
	 * Write the Pets read from Pawlytics.
	 *
	 * @param array $pets Mapped Pets keyed by Pawlytics id.
	 * @return array Counts.
	 */
	protected static function apply( array $pets ) {
		$counts   = array( 'created' => 0, 'updated' => 0, 'unchanged' => 0, 'unpublished' => 0 );
		$existing = self::existing();

		foreach ( $pets as $id => $pet ) {
			if ( '' === $pet['name'] ) {
				continue;
			}
			if ( ! isset( $existing[ $id ] ) ) {
				if ( self::create( $pet ) ) {
					$counts['created']++;
				}
				continue;
			}
			$counts[ self::update( $existing[ $id ], $pet ) ? 'updated' : 'unchanged' ]++;
		}
		foreach ( $existing as $id => $post_id ) {
			if ( isset( $pets[ $id ] ) ) {
				continue;
			}
			$post = get_post( $post_id );
			if ( $post && 'publish' === $post->post_status ) {
				wp_update_post( wp_slash( array( 'ID' => $post_id, 'post_status' => 'draft' ) ) );
				update_post_meta( $post_id, '_pm_pl_unpublished', 'removed' );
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
			$meta[ '_pm_pl_' . $field ] = $value;
		}
		return $meta;
	}

	/**
	 * The Story as post content: escaped, because it is plain text from a
	 * third party and the theme prints post content as HTML (ADR 0004).
	 *
	 * @param string $story Plain text.
	 * @return string
	 */
	protected static function story_html( $story ) {
		return esc_html( $story );
	}

	/**
	 * Create a Pet post.
	 *
	 * @param array $pet Mapped Pet.
	 * @return bool
	 */
	protected static function create( array $pet ) {
		$suffix  = substr( strtolower( preg_replace( '/[^A-Za-z0-9]/', '', $pet['id'] ) ), 0, 6 );
		$post_id = wp_insert_post(
			wp_slash(
				array(
					'post_type'    => self::POST_TYPE,
					'post_status'  => 'publish',
					'post_title'   => $pet['name'],
					'post_content' => self::story_html( $pet['story'] ),
					'post_name'    => sanitize_title( $pet['name'] ) . '-' . $suffix,
				)
			)
		);
		if ( ! $post_id || is_wp_error( $post_id ) ) {
			return false;
		}
		foreach ( self::meta_for( $pet ) as $key => $value ) {
			update_post_meta( $post_id, $key, wp_slash( $value ) );
		}
		$stored = get_post( $post_id );
		update_post_meta( $post_id, '_pm_pl_content_hash', md5( $stored ? $stored->post_content : '' ) );
		return true;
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

		if ( $post->post_title !== $pet['name'] ) {
			$fields['post_title'] = $pet['name'];
		}
		$unpublished = get_post_meta( $post_id, '_pm_pl_unpublished', true );
		if ( 'draft' === $post->post_status && 'removed' === $unpublished ) {
			$fields['post_status'] = 'publish';
		}
		$hash = get_post_meta( $post_id, '_pm_pl_content_hash', true );
		if ( md5( $post->post_content ) === $hash && $post->post_content !== self::story_html( $pet['story'] ) ) {
			$fields['post_content'] = self::story_html( $pet['story'] );
		}
		if ( count( $fields ) > 1 ) {
			wp_update_post( wp_slash( $fields ) );
			$changed = true;
			if ( isset( $fields['post_content'] ) ) {
				$stored = get_post( $post_id );
				update_post_meta( $post_id, '_pm_pl_content_hash', md5( $stored ? $stored->post_content : '' ) );
			}
		}
		if ( '' !== $unpublished ) {
			delete_post_meta( $post_id, '_pm_pl_unpublished' );
		}
		foreach ( self::meta_for( $pet ) as $key => $value ) {
			if ( get_post_meta( $post_id, $key, true ) !== $value ) {
				update_post_meta( $post_id, $key, wp_slash( $value ) );
				$changed = true;
			}
		}
		return $changed;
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

		$last = get_option( self::RESULT_OPTION );
		if ( ! is_array( $last ) || ! isset( $last['time'] ) ) {
			return;
		}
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
