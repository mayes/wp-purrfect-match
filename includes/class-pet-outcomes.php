<?php
/**
 * Pet outcomes: what the site does when Pawlytics says a Pet's stay has ended
 * (spec "Outcomes"; ADR 0010). One table decides it, so a wrong guess about
 * Pawlytics' wording is a one-line fix. Anything not in the table is
 * unknown: the Pet comes down and goes on the staff "Needs a decision" list.
 *
 * Only a Pet's status is read (never its events, which hold people's details).
 *
 * @package Purrfect_Match
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Classifies Pawlytics outcomes and applies them to Pet posts.
 */
class Purrfect_Match_Pet_Outcomes {

	const META_OUTCOME  = Purrfect_Match_Pets::PREFIX . 'outcome';      // adopted | died | other | unknown | removed.
	const META_DECISION = Purrfect_Match_Pets::PREFIX . 'decision';     // What Pawlytics said, for staff, while a decision is needed.
	const META_HELD     = Purrfect_Match_Pets::PREFIX . 'success_held'; // '1': the story of a Pet that stopped being adopted is held back as a draft.
	const META_LEFT     = Purrfect_Match_Pets::PREFIX . 'left_adopted'; // '1': was adopted, then left that status; settled when it is listed again.
	const META_HISTORY  = Purrfect_Match_Pets::PREFIX . 'history';      // List of { event, time } for staff.
	const DIED_OPTION   = 'purrfect_match_died_pets';
	const QUERY_VAR     = 'pm_decision';

	/** Statuses that mean the Pet is listed. */
	const LISTED = array( 'adoptable', 'in-foster' );

	/**
	 * The outcome table: Pawlytics' status or event type (lower case, words
	 * joined by "-") => what the site does. The wording is a best guess until
	 * checked against a live key (roadmap): edit this table, nothing else.
	 *
	 *   adopted: leaves the listing; the page stays as a Success story.
	 *   died:    unpublished quietly; open Applications flagged to staff.
	 *   other:   unpublished; staff decide (transferred, returned to owner, return to field).
	 */
	const TABLE = array(
		'adopted'         => 'adopted',
		'adoption'        => 'adopted',
		'deceased'        => 'died',
		'died'            => 'died',
		'died-in-care'    => 'died',
		'death'           => 'died',
		'transferred'     => 'other',
		'transfer'        => 'other',
		'returned-to-owner' => 'other',
		'return-to-owner' => 'other',
		'return-to-field' => 'other',
	);

	/**
	 * Register the staff list and the clean-up of decisions.
	 *
	 * @return void
	 */
	public function hooks() {
		add_filter( 'views_edit-' . Purrfect_Match_Pets::POST_TYPE, array( $this, 'add_view' ) );
		add_action( 'pre_get_posts', array( $this, 'filter_list' ) );
		add_action( 'admin_notices', array( $this, 'notice' ) );
		add_action( 'transition_post_status', array( $this, 'clear_decision' ), 10, 3 );
		add_action( 'add_meta_boxes_' . Purrfect_Match_Pets::POST_TYPE, array( $this, 'add_meta_boxes' ) );
	}

	/**
	 * Normalise a Pawlytics word for the table.
	 *
	 * @param mixed $value Raw.
	 * @return string
	 */
	public static function key( $value ) {
		return is_string( $value ) ? trim( (string) preg_replace( '/[\s_]+/', '-', strtolower( trim( $value ) ) ), '-' ) : '';
	}

	/**
	 * What a Pawlytics record says about the Pet's stay.
	 *
	 * @param array $record Raw record (only its status is read).
	 * @return array { outcome: listed|adopted|died|other|unknown|unclear, detail: string }
	 */
	public static function classify( $record ) {
		$status = is_array( $record ) ? self::key( isset( $record['status'] ) ? $record['status'] : null ) : '';
		if ( '' === $status ) {
			return array( 'outcome' => 'unclear', 'detail' => '' ); // No status to go on: never act.
		}
		if ( in_array( $status, self::LISTED, true ) ) {
			return array( 'outcome' => 'listed', 'detail' => '' );
		}
		if ( isset( self::TABLE[ $status ] ) ) {
			return array( 'outcome' => self::TABLE[ $status ], 'detail' => 'other' === self::TABLE[ $status ] ? $status : '' );
		}
		return array( 'outcome' => 'unknown', 'detail' => Purrfect_Match_REST::clean_text( $status, 60 ) );
	}

	/**
	 * Ids of Pets that died in care (for flagging open Applications).
	 *
	 * @return string[]
	 */
	public static function died_ids() {
		$ids = get_option( self::DIED_OPTION, array() );
		return is_array( $ids ) ? array_values( array_map( 'strval', $ids ) ) : array();
	}

	/**
	 * Take a published Pet down quietly (never deleted).
	 *
	 * @param int $post_id Post.
	 * @return bool Whether a published page was taken down.
	 */
	protected static function take_down( $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post || 'publish' !== $post->post_status ) {
			return false;
		}
		wp_update_post( wp_slash( array( 'ID' => $post_id, 'post_status' => 'draft' ) ) );
		update_post_meta( $post_id, Purrfect_Match_Pets::key( 'unpublished' ), 'removed' );
		return true;
	}

	/**
	 * Apply an outcome to a Pet post. Idempotent: an outcome already applied
	 * is left alone, so a page staff republished (a memorial) stays up.
	 *
	 * @param int    $post_id Pet post.
	 * @param string $outcome adopted|died|other|unknown|removed.
	 * @param string $detail  What Pawlytics said (unknown outcomes).
	 * @return bool Whether a published page was taken down.
	 */
	public static function apply( $post_id, $outcome, $detail = '' ) {
		$before = get_post_meta( $post_id, self::META_OUTCOME, true );
		if ( $before === $outcome ) {
			return false;
		}
		$post = get_post( $post_id );
		if ( ! $post || 'trash' === $post->post_status ) {
			return false;
		}
		update_post_meta( $post_id, self::META_OUTCOME, $outcome );
		if ( 'adopted' === $outcome ) {
			delete_post_meta( $post_id, self::META_LEFT );
		} elseif ( 'adopted' === $before ) {
			// No longer adopted, whatever comes next: its Success story isn't true now.
			update_post_meta( $post_id, self::META_LEFT, '1' );
			update_post_meta( $post_id, self::META_HELD, '1' );
			Purrfect_Match_Success_Stories::hold( $post_id );
		}
		delete_post_meta( $post_id, self::META_DECISION );
		if ( 'died' !== $outcome ) {
			self::forget_died( $post_id ); // A corrected outcome stops flagging Applications.
		}

		if ( 'adopted' === $outcome ) {
			// The page stays as a Success story; one that an earlier unknown outcome took down comes back.
			if ( 'draft' === $post->post_status && 'removed' === Purrfect_Match_Pets::text( $post_id, 'unpublished' ) ) {
				wp_update_post( wp_slash( array( 'ID' => $post_id, 'post_status' => 'publish' ) ) );
				delete_post_meta( $post_id, Purrfect_Match_Pets::key( 'unpublished' ) );
			}
			return false;
		}
		if ( 'died' === $outcome ) {
			$ids   = self::died_ids();
			$pl_id = Purrfect_Match_Pets::text( $post_id, 'id' );
			if ( '' !== $pl_id && ! in_array( $pl_id, $ids, true ) ) {
				$ids[] = $pl_id;
				update_option( self::DIED_OPTION, $ids, false );
			}
		}
		if ( 'other' === $outcome || 'unknown' === $outcome ) {
			update_post_meta( $post_id, self::META_DECISION, wp_slash( '' !== $detail ? $detail : $outcome ) );
		}
		return self::take_down( $post_id );
	}

	/**
	 * A Pet that Pawlytics lists again: forget its outcome. One that was
	 * adopted (even if it was in care, say, in between) has returned to the rescue: it is listed again with its Story, its
	 * old Success story is held back as a draft, and staff see the history.
	 *
	 * @param int $post_id Pet post.
	 * @return bool Whether it had an outcome to forget.
	 */
	public static function listed_again( $post_id ) {
		$outcome = get_post_meta( $post_id, self::META_OUTCOME, true );
		if ( '' === $outcome ) {
			return false;
		}
		$returned = 'adopted' === $outcome || '1' === get_post_meta( $post_id, self::META_LEFT, true );
		if ( $returned ) {
			update_post_meta( $post_id, self::META_HELD, '1' );
			Purrfect_Match_Success_Stories::hold( $post_id );
			$history   = get_post_meta( $post_id, self::META_HISTORY, true );
			$history   = is_array( $history ) ? $history : array();
			$history[] = array( 'event' => 'returned', 'time' => time() );
			update_post_meta( $post_id, self::META_HISTORY, $history );
		}
		delete_post_meta( $post_id, self::META_OUTCOME );
		delete_post_meta( $post_id, self::META_DECISION );
		delete_post_meta( $post_id, self::META_LEFT );
		self::forget_died( $post_id );
		if ( $returned && in_array( Purrfect_Match_Pets::text( $post_id, 'id' ), Purrfect_Match_Applications::pending_pet_ids(), true ) ) {
			// The Application approved for that adoption no longer holds the Pet.
			( new Purrfect_Match_Applications() )->refresh_pending();
		}
		return true;
	}

	/**
	 * When a Pet last returned to the rescue after an adoption.
	 *
	 * @param int $post_id Pet post.
	 * @return int Unix time; 0 when it never did.
	 */
	public static function returned_at( $post_id ) {
		$at      = 0;
		$history = get_post_meta( $post_id, self::META_HISTORY, true );
		foreach ( is_array( $history ) ? $history : array() as $entry ) {
			if ( is_array( $entry ) && isset( $entry['event'], $entry['time'] ) && 'returned' === $entry['event'] ) {
				$at = max( $at, (int) $entry['time'] );
			}
		}
		return $at;
	}

	/**
	 * Stop flagging Applications for a Pet (it is listed again, or its
	 * outcome was corrected).
	 *
	 * @param int $post_id Pet post.
	 * @return void
	 */
	protected static function forget_died( $post_id ) {
		$pl_id = Purrfect_Match_Pets::text( $post_id, 'id' );
		$ids   = self::died_ids();
		if ( '' !== $pl_id && in_array( $pl_id, $ids, true ) ) {
			update_option( self::DIED_OPTION, array_values( array_diff( $ids, array( $pl_id ) ) ), false );
		}
	}

	/* ---- Needs a decision (staff) ---------------------------------------- */

	/**
	 * Pet posts waiting for a staff decision.
	 *
	 * @return int
	 */
	public static function decision_count() {
		return count(
			get_posts(
				array(
					'post_type'      => Purrfect_Match_Pets::POST_TYPE,
					'post_status'    => 'any',
					'posts_per_page' => -1,
					'fields'         => 'ids',
					'no_found_rows'  => true,
					'meta_query'     => array( array( 'key' => self::META_DECISION, 'compare' => 'EXISTS' ) ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- an admin-only list.
				)
			)
		);
	}

	/**
	 * Add "Needs a decision" to the Pets list.
	 *
	 * @param array $views Views.
	 * @return array
	 */
	public function add_view( $views ) {
		$count = self::decision_count();
		if ( $count > 0 ) {
			$url = add_query_arg( array( 'post_type' => Purrfect_Match_Pets::POST_TYPE, self::QUERY_VAR => 1 ), admin_url( 'edit.php' ) );
			/* translators: %d: how many Pets need a decision. */
			$views['pm_decision'] = '<a href="' . esc_url( $url ) . '">' . esc_html( sprintf( __( 'Needs a decision (%d)', 'purrfect-match' ), $count ) ) . '</a>';
		}
		return $views;
	}

	/**
	 * Limit the Pets list to those needing a decision, when asked.
	 *
	 * @param WP_Query $query Query.
	 * @return void
	 */
	public function filter_list( $query ) {
		if ( ! is_admin() || ! $query->is_main_query() || Purrfect_Match_Pets::POST_TYPE !== $query->get( 'post_type' ) || empty( $_GET[ self::QUERY_VAR ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a read-only list filter.
			return;
		}
		$query->set( 'meta_query', array( array( 'key' => self::META_DECISION, 'compare' => 'EXISTS' ) ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- an admin-only list.
	}

	/**
	 * Tell staff on the Pets list that Pets need a decision.
	 *
	 * @return void
	 */
	public function notice() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'edit-' . Purrfect_Match_Pets::POST_TYPE !== $screen->id || ! current_user_can( 'edit_pages' ) ) {
			return;
		}
		$count = self::decision_count();
		if ( $count > 0 ) {
			/* translators: %d: how many Pets need a decision. */
			echo '<div class="notice notice-warning"><p>' . esc_html( sprintf( _n( '%d Pet left Pawlytics\' listing in a way this plugin can\'t classify. It is unpublished until you decide: publish it again, or move it to the trash.', '%d Pets left Pawlytics\' listing in a way this plugin can\'t classify. They are unpublished until you decide: publish each again, or move it to the trash.', $count, 'purrfect-match' ), $count ) ) . '</p></div>';
		}
	}

	/**
	 * A read-only box on the Pet screen: its outcome, what Pawlytics said if a
	 * decision is open, and any return to the rescue.
	 *
	 * @return void
	 */
	public function add_meta_boxes() {
		add_meta_box( 'pm_pet_history', __( 'Pawlytics outcome and history', 'purrfect-match' ), array( $this, 'render_history' ), Purrfect_Match_Pets::POST_TYPE, 'side', 'default' );
	}

	/**
	 * Print the history box.
	 *
	 * @param WP_Post $post Pet post.
	 * @return void
	 */
	public function render_history( $post ) {
		$labels  = array(
			'adopted' => __( 'Adopted: this page is a Success story.', 'purrfect-match' ),
			'died'    => __( 'Left Pawlytics\' listing quietly. The page is unpublished unless you publish a memorial.', 'purrfect-match' ),
			'other'   => __( 'Left Pawlytics\' listing (transferred, returned to its owner or similar).', 'purrfect-match' ),
			'unknown' => __( 'Left Pawlytics\' listing in a way this plugin can\'t classify.', 'purrfect-match' ),
			'removed' => __( 'No longer in Pawlytics.', 'purrfect-match' ),
		);
		$outcome = (string) get_post_meta( $post->ID, self::META_OUTCOME, true );
		$said    = (string) get_post_meta( $post->ID, self::META_DECISION, true );
		$history = get_post_meta( $post->ID, self::META_HISTORY, true );
		$shown   = false;
		if ( isset( $labels[ $outcome ] ) ) {
			echo '<p>' . esc_html( $labels[ $outcome ] ) . '</p>';
			$shown = true;
		}
		if ( '' !== $said ) {
			/* translators: %s: the status Pawlytics reported. */
			echo '<p>' . esc_html( sprintf( __( 'Pawlytics said: %s', 'purrfect-match' ), $said ) ) . '</p>';
		}
		foreach ( is_array( $history ) ? $history : array() as $entry ) {
			if ( is_array( $entry ) && isset( $entry['event'], $entry['time'] ) && 'returned' === $entry['event'] ) {
				/* translators: %s: a date. */
				echo '<p>' . esc_html( sprintf( __( 'Returned to the rescue on %s. Its old Success story is held back.', 'purrfect-match' ), gmdate( 'Y-m-d', (int) $entry['time'] ) ) ) . '</p>';
				$shown = true;
			}
		}
		if ( ! $shown && '' === $said ) {
			echo '<p>' . esc_html__( 'Nothing to report.', 'purrfect-match' ) . '</p>';
		}
	}

	/**
	 * Staff decided (published or trashed it): the decision is no longer open.
	 *
	 * @param string  $new  New status.
	 * @param string  $old  Old status.
	 * @param WP_Post $post Post.
	 * @return void
	 */
	public function clear_decision( $new, $old, $post ) {
		if ( $new === $old || ! is_object( $post ) || Purrfect_Match_Pets::POST_TYPE !== $post->post_type ) {
			return;
		}
		if ( in_array( $new, array( 'publish', 'private', 'future', 'trash' ), true ) ) {
			delete_post_meta( $post->ID, self::META_DECISION );
		}
	}
}
