<?php
/**
 * Success stories and the Adopted gallery (Pawlytics source). An adopted Pet
 * keeps its Pet page as a Success story; staff may add a short story to it.
 * [purrfect_match_adopted] shows adopted Pets as a photo wall, newest first,
 * and Pet pages show a "Recently adopted" strip. Nothing about who adopted is
 * ever shown, or known.
 *
 * @package Purrfect_Match
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Success stories, the Adopted gallery and memorials.
 */
class Purrfect_Match_Success_Stories {

	const META_TEXT   = '_pm_success_story';  // Staff-written, plain text.
	const META_STATUS = '_pm_success_status'; // publish | draft.
	const NONCE       = 'pm_success_nonce';
	const SHORTCODE   = 'purrfect_match_adopted';
	const MAX_LENGTH  = 2000;
	const META_ADOPTED_ON = '_pm_pl_adopted_on'; // From the sync: Pawlytics' latest adoption event date.

	/**
	 * Entries already read in this request, by outcome and limit.
	 *
	 * @var array
	 */
	protected static $cache = array();

	/**
	 * Register the staff box and the shortcode.
	 *
	 * @return void
	 */
	public function hooks() {
		add_action( 'add_meta_boxes_' . Purrfect_Match_Pawlytics_Sync::POST_TYPE, array( $this, 'add_box' ) );
		add_action( 'save_post_' . Purrfect_Match_Pawlytics_Sync::POST_TYPE, array( $this, 'save' ) );
		add_shortcode( self::SHORTCODE, array( $this, 'render_shortcode' ) );
	}

	/**
	 * When the Pet was adopted (Y-m-d), as Pawlytics says; '' when it doesn't
	 * (no month is made up).
	 *
	 * @param int $post_id Pet post.
	 * @return string
	 */
	public static function adopted_on( $post_id ) {
		return (string) get_post_meta( $post_id, self::META_ADOPTED_ON, true );
	}

	/**
	 * A Pet returned to the rescue: its published Success story goes back to a
	 * draft until staff publish it again.
	 *
	 * @param int $post_id Pet post.
	 * @return void
	 */
	public static function hold( $post_id ) {
		if ( 'publish' === get_post_meta( $post_id, self::META_STATUS, true ) ) {
			update_post_meta( $post_id, self::META_STATUS, 'draft' );
		}
		self::$cache = array();
	}

	/**
	 * "Adopted in March 2026", or "Adopted".
	 *
	 * @param int $post_id Pet post.
	 * @return string
	 */
	public static function adopted_label( $post_id ) {
		$date = self::adopted_on( $post_id );
		if ( 1 !== preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			return __( 'Adopted', 'purrfect-match' );
		}
		/* translators: %s: month and year, e.g. "March 2026". */
		return sprintf( __( 'Adopted in %s', 'purrfect-match' ), wp_date( 'F Y', (int) strtotime( $date . ' 12:00:00 UTC' ) ) );
	}

	/**
	 * The published Success story text, or ''.
	 *
	 * @param int $post_id Pet post.
	 * @return string
	 */
	public static function published_story( $post_id ) {
		return 'publish' === get_post_meta( $post_id, self::META_STATUS, true ) ? (string) get_post_meta( $post_id, self::META_TEXT, true ) : '';
	}

	/**
	 * Gallery entries: published Pet pages with this outcome, newest first.
	 *
	 * @param string $outcome adopted | died (a memorial staff published).
	 * @param int    $limit   How many.
	 * @return array[] { name, url, photo, date }
	 */
	public static function entries( $outcome, $limit ) {
		$limit = max( 1, (int) $limit );
		$key   = $outcome . ':' . $limit;
		if ( isset( self::$cache[ $key ] ) ) {
			return self::$cache[ $key ];
		}
		// The database picks and sorts them, so a Pet page showing four reads four.
		$ids = get_posts(
			array(
				'post_type'      => Purrfect_Match_Pawlytics_Sync::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => $limit,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'has_password'   => false,
				'orderby'        => array( 'adopted_on' => 'DESC', 'title' => 'ASC' ),
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- a short list of adopted Pets.
					'outcome'    => array( 'key' => Purrfect_Match_Pet_Outcomes::META_OUTCOME, 'value' => $outcome, 'compare' => '=' ),
					'adopted_on' => array( 'key' => self::META_ADOPTED_ON, 'compare' => 'EXISTS' ), // The sync writes it for every Pet, empty when unknown.
				),
			)
		);
		_prime_post_caches( $ids, false, true );
		$out = array();
		foreach ( $ids as $post_id ) {
			$post = get_post( $post_id );
			if ( ! $post ) {
				continue;
			}
			$images = get_post_meta( $post_id, '_pm_pl_images', true );
			$first  = is_array( $images ) && $images && is_array( reset( $images ) ) ? reset( $images ) : array();
			$photo  = '';
			foreach ( array( 'url_640', 'url_1080', 'url_256' ) as $size ) {
				if ( ! empty( $first[ $size ] ) && 1 === preg_match( '#^https?://#i', (string) $first[ $size ] ) ) {
					$photo = (string) $first[ $size ];
					break;
				}
			}
			$out[] = array(
				'id'    => (int) $post_id,
				'name'  => Purrfect_Match_Pet_Pages::title( $post ),
				'url'   => (string) get_permalink( $post_id ),
				'photo' => $photo,
			);
		}
		self::$cache[ $key ] = $out;
		return $out;
	}

	/**
	 * Forget entries read in this request (after a sync or in tests).
	 *
	 * @return void
	 */
	public static function flush() {
		self::$cache = array();
	}

	/**
	 * The photo wall.
	 *
	 * @param string $outcome adopted | died.
	 * @param int    $limit   How many.
	 * @param string $title   Heading ('' for none).
	 * @return string HTML ('' when empty).
	 */
	public static function gallery_html( $outcome, $limit, $title = '' ) {
		$entries = self::entries( $outcome, $limit );
		if ( ! $entries ) {
			return '';
		}
		$html = '' !== $title ? '<h2 class="pm-adopted-title">' . esc_html( $title ) . '</h2>' : '';
		$html .= '<ul class="pm-adopted">';
		foreach ( $entries as $entry ) {
			$note  = 'died' === $outcome ? __( 'In memory', 'purrfect-match' ) : self::adopted_label( $entry['id'] );
			$html .= '<li><a class="pm-adopted-link" href="' . esc_url( $entry['url'] ) . '">';
			if ( '' !== $entry['photo'] ) {
				// The link already says the name: the photo is decorative here.
				$html .= '<img src="' . esc_url( $entry['photo'] ) . '" width="640" height="640" alt="" loading="lazy" decoding="async" />';
			}
			$html .= '<span class="pm-adopted-name">' . esc_html( $entry['name'] ) . '</span> <span class="pm-adopted-when">' . esc_html( $note ) . '</span></a></li>';
		}
		return $html . '</ul>';
	}

	/**
	 * [purrfect_match_adopted show="adopted|memorial" limit="12" title="" fallback=""].
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public function render_shortcode( $atts ) {
		$atts     = shortcode_atts( array( 'show' => 'adopted', 'limit' => '12', 'title' => '', 'fallback' => '' ), is_array( $atts ) ? $atts : array(), self::SHORTCODE );
		$fallback = '' === (string) $atts['fallback'] ? '' : '<p class="pm-adopted-fallback">' . esc_html( (string) $atts['fallback'] ) . '</p>';
		if ( ! Purrfect_Match_Pawlytics_Sync::source_is_pawlytics() ) {
			return $fallback;
		}
		$outcome = 'memorial' === strtolower( trim( (string) $atts['show'] ) ) ? 'died' : 'adopted';
		$limit   = absint( $atts['limit'] );
		$html    = self::gallery_html( $outcome, min( 48, $limit > 0 ? $limit : 12 ), (string) $atts['title'] );
		if ( '' === $html ) {
			return $fallback;
		}
		Purrfect_Match::instance()->enqueue_style();
		return '<div class="pm-wrap pm-adopted-wrap" style="' . esc_attr( Purrfect_Match_Settings::brand_style() ) . '">' . $html . '</div>';
	}

	/**
	 * The Success story box on the Pet screen.
	 *
	 * @return void
	 */
	public function add_box() {
		add_meta_box( 'pm_success_story', __( 'Success story', 'purrfect-match' ), array( $this, 'render_box' ), Purrfect_Match_Pawlytics_Sync::POST_TYPE, 'normal', 'default' );
	}

	/**
	 * Print the box.
	 *
	 * @param WP_Post $post Pet post.
	 * @return void
	 */
	public function render_box( $post ) {
		wp_nonce_field( self::NONCE, self::NONCE );
		$text = (string) get_post_meta( $post->ID, self::META_TEXT, true );
		if ( '1' === get_post_meta( $post->ID, Purrfect_Match_Pet_Outcomes::META_HELD, true ) && '' !== $text && 'publish' !== get_post_meta( $post->ID, self::META_STATUS, true ) ) {
			echo '<p class="description">' . esc_html__( 'Pawlytics stopped listing this Pet as adopted at some point, so its earlier Success story is held as a draft. Publish it again only if it still fits.', 'purrfect-match' ) . '</p>';
		}
		echo '<p><label for="pm_success_story">' . esc_html__( 'A short story for this Pet\'s page once adopted (or a tribute, if staff publish a memorial). Never name who adopted.', 'purrfect-match' ) . '</label></p>';
		echo '<textarea id="pm_success_story" name="pm_success_story" rows="4" class="widefat" maxlength="' . (int) self::MAX_LENGTH . '">' . esc_textarea( $text ) . '</textarea>';
		echo '<p><label><input type="checkbox" name="pm_success_publish" value="1"' . ( 'publish' === get_post_meta( $post->ID, self::META_STATUS, true ) ? ' checked' : '' ) . '> ' . esc_html__( 'Show this story on the Pet page', 'purrfect-match' ) . '</label></p>';
	}

	/**
	 * Save the box (staff-owned: the sync never touches it).
	 *
	 * @param int $post_id Pet post.
	 * @return void
	 */
	public function save( $post_id ) {
		$nonce = isset( $_POST[ self::NONCE ] ) && is_string( $_POST[ self::NONCE ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::NONCE ] ) ) : '';
		if ( '' === $nonce || ! wp_verify_nonce( $nonce, self::NONCE ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$text = isset( $_POST['pm_success_story'] ) && is_string( $_POST['pm_success_story'] ) ? Purrfect_Match_REST::clean_text( wp_unslash( $_POST['pm_success_story'] ), self::MAX_LENGTH, true ) : '';
		if ( '' === $text ) {
			delete_post_meta( $post_id, self::META_TEXT );
			delete_post_meta( $post_id, self::META_STATUS );
			return;
		}
		update_post_meta( $post_id, self::META_TEXT, wp_slash( $text ) );
		update_post_meta( $post_id, self::META_STATUS, empty( $_POST['pm_success_publish'] ) ? 'draft' : 'publish' );
	}
}
