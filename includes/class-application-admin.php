<?php
/**
 * Staff review of Applications in wp-admin (ADR 0007).
 *
 * Uses WordPress's own screens for the private Application post type:
 *   - the list gains type, Pets, status columns and status / per-Pet filters;
 *   - the single view shows every answer, the status control and notes.
 * Everything needs the "review applications" capability. Administrators
 * are given it once, as a role capability a site can take away again; other
 * roles get it only when granted (for example with a role editor). Inert
 * while the Applications module is off.
 *
 * @package PurrfectMatch
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Staff screens for Applications.
 */
class Purrfect_Match_Application_Admin {

	/** Capability needed to see or change Applications. */
	const CAP = 'pm_review_applications';

	/** The list's Pet filter. Not "pm_pet": that is the Pet page post type's own query variable, so WordPress would look for a page by that name. */
	const PET_VAR = 'pm_app_pet';

	/** Option recording that administrators were given CAP (once). */
	const CAP_OPTION = 'purrfect_match_caps_granted';

	/** Action fired after staff change an Application's status. */
	const STATUS_ACTION = 'purrfect_match_application_status';

	/**
	 * Register hooks (module on only).
	 *
	 * @return void
	 */
	public function hooks() {
		if ( ! Purrfect_Match_Settings::applications_on() ) {
			return;
		}
		$type = Purrfect_Match_Applications::POST_TYPE;
		add_action( 'admin_init', array( $this, 'grant_capability' ) );
		add_action( 'add_meta_boxes_' . $type, array( $this, 'add_meta_boxes' ) );
		add_action( 'save_post_' . $type, array( $this, 'save_review' ) );
		add_filter( 'wp_insert_post_data', array( $this, 'keep_private' ), 10, 2 );
		add_filter( 'manage_' . $type . '_posts_columns', array( $this, 'columns' ) );
		add_action( 'manage_' . $type . '_posts_custom_column', array( $this, 'column' ), 10, 2 );
		add_action( 'pre_get_posts', array( $this, 'filter_list' ) );
		add_action( 'restrict_manage_posts', array( $this, 'status_filter' ) );
		add_filter( 'post_row_actions', array( $this, 'row_actions' ), 10, 2 );
		add_filter( 'bulk_actions-edit-' . $type, array( $this, 'bulk_actions' ) );
	}

	/**
	 * Give administrators the review capability, once. It's stored on the
	 * role, so a site can remove it again without the plugin re-adding it.
	 *
	 * @return void
	 */
	public function grant_capability() {
		if ( get_option( self::CAP_OPTION ) ) {
			return;
		}
		$role = get_role( 'administrator' );
		if ( $role ) {
			$role->add_cap( self::CAP );
		}
		update_option( self::CAP_OPTION, 1 );
	}

	/**
	 * The status labels, keyed by status.
	 *
	 * @return array
	 */
	public static function statuses() {
		return array(
			Purrfect_Match_Applications::STATUS_NEW       => __( 'New', 'purrfect-match' ),
			Purrfect_Match_Applications::STATUS_IN_REVIEW => __( 'In review', 'purrfect-match' ),
			Purrfect_Match_Applications::STATUS_APPROVED  => __( 'Approved', 'purrfect-match' ),
			Purrfect_Match_Applications::STATUS_DECLINED  => __( 'Declined', 'purrfect-match' ),
			Purrfect_Match_Applications::STATUS_WITHDRAWN => __( 'Withdrawn', 'purrfect-match' ),
		);
	}

	/**
	 * Application types' labels.
	 *
	 * @return array
	 */
	public static function types() {
		$labels = array();
		foreach ( Purrfect_Match_Application_Types::all() as $type ) {
			$labels[ $type ] = Purrfect_Match_Application_Types::get( $type )['label'];
		}
		return $labels;
	}

	/**
	 * The label for a key, or the key itself when it has none.
	 *
	 * @param array  $labels Key => label.
	 * @param string $key    Key.
	 * @return string
	 */
	public static function label( array $labels, $key ) {
		return isset( $labels[ $key ] ) ? $labels[ $key ] : $key;
	}

	/**
	 * <option>s for each status, the current one selected.
	 *
	 * @param string $current Selected status.
	 * @return string
	 */
	protected static function status_options( $current ) {
		$html = '';
		foreach ( self::statuses() as $value => $label ) {
			$html .= '<option value="' . esc_attr( $value ) . '"' . selected( $current, $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		return $html;
	}

	/**
	 * A stored list-valued meta field, or an empty list.
	 *
	 * @param int    $post_id Application.
	 * @param string $key     Meta key.
	 * @return array
	 */
	protected static function meta_list( $post_id, $key ) {
		$value = get_post_meta( $post_id, $key, true );
		return is_array( $value ) ? $value : array();
	}

	/**
	 * Read a request field as plain text.
	 *
	 * @param array  $source $_GET or $_POST.
	 * @param string $key    Field.
	 * @return string
	 */
	public static function field( array $source, $key ) {
		return isset( $source[ $key ] ) && is_scalar( $source[ $key ] ) ? sanitize_text_field( wp_unslash( (string) $source[ $key ] ) ) : '';
	}

	/* ---- List ---------------------------------------------------------- */

	/**
	 * List columns: applicant (title), type, Pets, status, date.
	 *
	 * @param array $columns Core columns.
	 * @return array
	 */
	public function columns( $columns ) {
		$out = array();
		foreach ( $columns as $key => $label ) {
			if ( 'date' === $key ) {
				continue;
			}
			$out[ $key ] = 'title' === $key ? __( 'Applicant', 'purrfect-match' ) : $label;
			if ( 'title' === $key ) {
				$out['pm_type']   = __( 'Type', 'purrfect-match' );
				$out['pm_pets']   = __( 'Pets', 'purrfect-match' );
				$out['pm_status'] = __( 'Status', 'purrfect-match' );
			}
		}
		$out['date'] = isset( $columns['date'] ) ? $columns['date'] : __( 'Date', 'purrfect-match' );
		return $out;
	}

	/**
	 * Print one list cell.
	 *
	 * @param string $column  Column key.
	 * @param int    $post_id Application.
	 * @return void
	 */
	public function column( $column, $post_id ) {
		if ( 'pm_type' === $column ) {
			echo esc_html( self::label( self::types(), (string) get_post_meta( $post_id, Purrfect_Match_Applications::META_TYPE, true ) ) );
		} elseif ( 'pm_status' === $column ) {
			$status = (string) get_post_meta( $post_id, Purrfect_Match_Applications::META_STATUS, true );
			echo '<span class="pm-app-status pm-app-status--' . esc_attr( $status ) . '">' . esc_html( self::label( self::statuses(), $status ) ) . '</span>';
		} elseif ( 'pm_pets' === $column ) {
			$this->print_pets( $post_id );
		}
	}

	/**
	 * The Pets on an Application, each linking to every Application for it,
	 * and (single view) to the Pet's listing, where Cards link today.
	 *
	 * @param int  $post_id  Application.
	 * @param bool $listings Also link each Pet's listing.
	 * @return void
	 */
	protected function print_pets( $post_id, $listings = false ) {
		$options = Purrfect_Match_Settings::get_options();
		$links   = array();
		$open    = ! in_array( (string) get_post_meta( $post_id, Purrfect_Match_Applications::META_STATUS, true ), array( Purrfect_Match_Applications::STATUS_DECLINED, Purrfect_Match_Applications::STATUS_WITHDRAWN ), true );
		foreach ( self::meta_list( $post_id, Purrfect_Match_Applications::META_PETS ) as $pet ) {
			if ( ! is_array( $pet ) || ! isset( $pet['id'], $pet['name'] ) ) {
				continue;
			}
			$args = array(
				'post_type' => Purrfect_Match_Applications::POST_TYPE,
				self::PET_VAR => $pet['id'],
			);
			// Keep the list's type filter when following a Pet.
			$list_type = sanitize_key( self::field( $_GET, 'pm_type' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only list state.
			if ( array_key_exists( $list_type, self::types() ) ) {
				$args['pm_type'] = $list_type;
			}
			$url = add_query_arg( $args, admin_url( 'edit.php' ) );
			/* translators: %s: pet name. */
			$link = '<a href="' . esc_url( $url ) . '" title="' . esc_attr( sprintf( __( 'Every application for %s', 'purrfect-match' ), $pet['name'] ) ) . '">' . esc_html( $pet['name'] ) . '</a>';
			if ( $listings ) {
				// Pawlytics: the Pet's page on this site; Petfinder: its listing there.
				$listing = Purrfect_Match_Pawlytics_Sync::source_is_pawlytics() ? Purrfect_Match_Pet_Pages::url_for( $pet['id'] ) : trailingslashit( $options['petfinder_url'] ) . 'petdetail/' . rawurlencode( $pet['id'] );
				if ( '' === $listing ) {
					$links[] = $link;
					continue;
				}
				/* translators: %s: pet name. */
				$link .= ' (<a href="' . esc_url( $listing ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'listing', 'purrfect-match' ) . '<span class="screen-reader-text"> ' . esc_html( sprintf( __( 'for %s (opens in a new tab)', 'purrfect-match' ), $pet['name'] ) ) . '</span></a>)';
			}
			// An open Application naming a Pet that died in care: staff only, nothing is sent to the applicant.
			if ( $open && in_array( (string) $pet['id'], Purrfect_Match_Pet_Outcomes::died_ids(), true ) ) {
				$link .= ' <strong class="pm-pet-flag">' . esc_html__( '(no longer available: check before replying)', 'purrfect-match' ) . '</strong>';
			}
			$links[] = $link;
		}
		// Some types may name no Pet: say so rather than leave a blank.
		$type = Purrfect_Match_Application_Types::get( (string) get_post_meta( $post_id, Purrfect_Match_Applications::META_TYPE, true ) );
		if ( ! $links && $type && $type['shortlist'] ) {
			return;
		}
		echo $links ? implode( ', ', $links ) : '<span aria-hidden="true">—</span><span class="screen-reader-text">' . esc_html__( 'No pet named', 'purrfect-match' ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- each link escaped above.
	}

	/**
	 * Meta-query clauses for the status, Pet and type filters, shared by the
	 * list and the CSV export. An unknown status or type, or an empty Pet,
	 * adds nothing.
	 *
	 * @param string $status Status key ('' for any).
	 * @param string $pet    Pet id ('' for any).
	 * @param string $type   Application type ('' for any).
	 * @return array
	 */
	public static function filter_clauses( $status, $pet, $type = '' ) {
		$meta = array();
		if ( array_key_exists( $type, self::types() ) ) {
			$meta[] = array(
				'key'   => Purrfect_Match_Applications::META_TYPE,
				'value' => $type,
			);
		}
		if ( array_key_exists( $status, self::statuses() ) ) {
			$meta[] = array(
				'key'   => Purrfect_Match_Applications::META_STATUS,
				'value' => $status,
			);
		}
		if ( '' !== $pet ) {
			$meta[] = array(
				'key'   => Purrfect_Match_Applications::META_PET_ID,
				'value' => $pet,
			);
		}
		return $meta;
	}

	/**
	 * Filter the Applications list by status and by Pet.
	 *
	 * @param WP_Query  $query    The query.
	 * @param bool|null $in_admin Whether this is wp-admin; null asks WordPress.
	 * @return void
	 */
	public function filter_list( $query, $in_admin = null ) {
		$in_admin = null === $in_admin ? is_admin() : $in_admin;
		if ( ! $in_admin || ! $query->is_main_query() || Purrfect_Match_Applications::POST_TYPE !== $query->get( 'post_type' ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only list filters.
		$meta = self::filter_clauses( sanitize_key( self::field( $_GET, 'pm_status' ) ), self::field( $_GET, self::PET_VAR ), sanitize_key( self::field( $_GET, 'pm_type' ) ) );
		// phpcs:enable
		if ( $meta ) {
			$existing = $query->get( 'meta_query' );
			$query->set( 'meta_query', is_array( $existing ) ? array_merge( $existing, $meta ) : $meta );
		}
	}

	/**
	 * The type and status dropdowns above the Applications list.
	 *
	 * @param string $post_type Listed post type.
	 * @return void
	 */
	public function status_filter( $post_type ) {
		if ( Purrfect_Match_Applications::POST_TYPE !== $post_type ) {
			return;
		}
		$type = sanitize_key( self::field( $_GET, 'pm_type' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only filters the list.
		echo '<label class="screen-reader-text" for="pm-type-filter">' . esc_html__( 'Filter by type', 'purrfect-match' ) . '</label>';
		echo '<select name="pm_type" id="pm-type-filter"><option value="">' . esc_html__( 'All types', 'purrfect-match' ) . '</option>';
		foreach ( self::types() as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '"' . selected( $type, $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
		$current = sanitize_key( self::field( $_GET, 'pm_status' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only filters the list.
		echo '<label class="screen-reader-text" for="pm-status-filter">' . esc_html__( 'Filter by status', 'purrfect-match' ) . '</label>';
		echo '<select name="pm_status" id="pm-status-filter"><option value="">' . esc_html__( 'All statuses', 'purrfect-match' ) . '</option>' . self::status_options( $current ) . '</select>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- options escaped in status_options().
		$pet = self::field( $_GET, self::PET_VAR ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only filters the list.
		if ( '' !== $pet ) {
			echo '<input type="hidden" name="' . esc_attr( self::PET_VAR ) . '" value="' . esc_attr( $pet ) . '">';
		}
	}

	/**
	 * No Quick Edit: Applications change only through the review box.
	 *
	 * @param array   $actions Row actions.
	 * @param WP_Post $post    Row post.
	 * @return array
	 */
	public function row_actions( $actions, $post ) {
		if ( isset( $post->post_type ) && Purrfect_Match_Applications::POST_TYPE === $post->post_type ) {
			unset( $actions['inline hide-if-no-js'] );
		}
		return $actions;
	}

	/**
	 * No bulk Edit for Applications.
	 *
	 * @param array $actions Bulk actions.
	 * @return array
	 */
	public function bulk_actions( $actions ) {
		unset( $actions['edit'] );
		return $actions;
	}

	/* ---- Single Application ------------------------------------------- */

	/**
	 * The answers box and the review box; no Publish box (an Application
	 * stays private whatever the form posts).
	 *
	 * @return void
	 */
	public function add_meta_boxes() {
		$type = Purrfect_Match_Applications::POST_TYPE;
		remove_meta_box( 'submitdiv', $type, 'side' );
		add_meta_box( 'pm_application_answers', __( 'Application', 'purrfect-match' ), array( $this, 'render_answers' ), $type, 'normal', 'high' );
		add_meta_box( 'pm_application_review', __( 'Review', 'purrfect-match' ), array( $this, 'render_review' ), $type, 'side', 'high' );
	}

	/**
	 * An Application is always a private post.
	 *
	 * @param array $data    Post data about to be saved.
	 * @param array $postarr Raw post array.
	 * @return array
	 */
	public function keep_private( $data, $postarr ) {
		unset( $postarr );
		if ( isset( $data['post_type'] ) && Purrfect_Match_Applications::POST_TYPE === $data['post_type'] && 'trash' !== $data['post_status'] && 'auto-draft' !== $data['post_status'] ) {
			$data['post_status'] = 'private';
		}
		return $data;
	}

	/**
	 * Every answer, under its question, plus the Pets.
	 *
	 * @param WP_Post $post Application.
	 * @return void
	 */
	public function render_answers( $post ) {
		$application_type = (string) get_post_meta( $post->ID, Purrfect_Match_Applications::META_TYPE, true );
		$answers          = self::meta_list( $post->ID, Purrfect_Match_Applications::META_ANSWERS );

		echo '<p><strong>' . esc_html__( 'Type:', 'purrfect-match' ) . '</strong> ' . esc_html( self::label( self::types(), $application_type ) ) . '</p>';
		echo '<p><strong>' . esc_html__( 'Pets:', 'purrfect-match' ) . '</strong> ';
		$this->print_pets( $post->ID, true );
		echo '</p>';

		echo '<table class="widefat striped pm-app-answers"><tbody>';
		$questions = Purrfect_Match_Questions::flat( $application_type );
		foreach ( $questions as $key => $question ) {
			$this->answer_row( $question['label'], Purrfect_Match_Questions::answer_text( $question, isset( $answers[ $key ] ) ? $answers[ $key ] : '' ) );
		}
		// Answers to questions a site has since removed still show.
		foreach ( array_diff_key( $answers, $questions ) as $key => $value ) {
			$this->answer_row( $key, Purrfect_Match_Questions::answer_text( null, $value ) );
		}
		echo '</tbody></table>';
	}

	/**
	 * One answer row: plain text, escaped, line breaks kept.
	 *
	 * @param string $label Question.
	 * @param string $value Answer.
	 * @return void
	 */
	protected function answer_row( $label, $value ) {
		echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . ( '' === $value ? '&mdash;' : nl2br( esc_html( $value ) ) ) . '</td></tr>';
	}

	/**
	 * The status control, the notes, and a note field.
	 *
	 * @param WP_Post $post Application.
	 * @return void
	 */
	public function render_review( $post ) {
		wp_nonce_field( 'pm_review_' . $post->ID, 'pm_review_nonce' );
		$current = (string) get_post_meta( $post->ID, Purrfect_Match_Applications::META_STATUS, true );

		echo '<p><label for="pm-status"><strong>' . esc_html__( 'Status', 'purrfect-match' ) . '</strong></label><br>';
		echo '<select name="pm_status" id="pm-status">' . self::status_options( $current ) . '</select></p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- options escaped in status_options().

		$emails = get_post_meta( $post->ID, Purrfect_Match_Application_Emails::META_RESULT, true );
		$staff_failed     = is_array( $emails ) && false === $emails['staff'];
		$applicant_failed = is_array( $emails ) && false === $emails['applicant']; // null: not attempted.
		if ( is_array( $emails ) && Purrfect_Match_Application_Emails::SKIPPED === $emails['applicant'] ) {
			echo '<p class="description">' . esc_html__( 'No confirmation was sent: this address had already been sent several today. The application itself is saved.', 'purrfect-match' ) . '</p>';
		}
		if ( $staff_failed || $applicant_failed ) {
			echo '<div class="notice notice-warning inline"><p>';
			if ( $staff_failed ) {
				echo esc_html__( 'Staff email failed: this application was saved, but nobody was notified.', 'purrfect-match' ) . '<br>';
			}
			if ( $applicant_failed ) {
				echo esc_html__( 'Confirmation email to the applicant failed: they may not know it arrived.', 'purrfect-match' );
			}
			echo '</p></div>';
		}

		$notes = self::meta_list( $post->ID, Purrfect_Match_Applications::META_NOTES );
		if ( $notes ) {
			$format = trim( get_option( 'date_format', 'Y-m-d' ) . ' ' . get_option( 'time_format', 'H:i' ) );
			echo '<ol class="pm-app-notes">';
			foreach ( $notes as $note ) {
				$author = get_the_author_meta( 'display_name', (int) $note['author'] );
				/* translators: 1: staff member's name, 2: date and time the note was written. */
				$byline = sprintf( __( '%1$s, %2$s', 'purrfect-match' ), '' !== $author ? $author : __( 'Former user', 'purrfect-match' ), wp_date( $format, (int) $note['time'] ) );
				echo '<li><p>' . nl2br( esc_html( $note['text'] ) ) . '</p><p class="description">' . esc_html( $byline ) . '</p></li>';
			}
			echo '</ol>';
		}

		echo '<p><label for="pm-note"><strong>' . esc_html__( 'Add a private note', 'purrfect-match' ) . '</strong></label>';
		echo '<textarea name="pm_note" id="pm-note" rows="4" class="widefat"></textarea>';
		echo '<span class="description">' . esc_html__( 'Only staff who review applications see notes.', 'purrfect-match' ) . '</span></p>';
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Save review', 'purrfect-match' ) . '</button> ';
		echo '<a class="button" href="' . esc_url( Purrfect_Match_Application_Export::single_url( $post->ID ) ) . '">' . esc_html__( 'Export as CSV', 'purrfect-match' ) . '</a></p>';
	}

	/**
	 * Save the status and any new note (capability and nonce checked).
	 *
	 * @param int $post_id Application.
	 * @return void
	 */
	public function save_review( $post_id ) {
		if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) {
			return;
		}
		$nonce = self::field( $_POST, 'pm_review_nonce' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- this is the nonce, checked next.
		if ( '' === $nonce || ! wp_verify_nonce( $nonce, 'pm_review_' . $post_id ) || ! current_user_can( self::CAP ) ) {
			return;
		}
		$user = get_current_user_id();

		$status  = sanitize_key( self::field( $_POST, 'pm_status' ) );
		$current = (string) get_post_meta( $post_id, Purrfect_Match_Applications::META_STATUS, true );
		if ( array_key_exists( $status, self::statuses() ) && $status !== $current ) {
			update_post_meta( $post_id, Purrfect_Match_Applications::META_STATUS, $status );
			$log   = self::meta_list( $post_id, Purrfect_Match_Applications::META_STATUS_LOG );
			$log[] = Purrfect_Match_Applications::log_entry( $status, $user );
			update_post_meta( $post_id, Purrfect_Match_Applications::META_STATUS_LOG, $log );

			/**
			 * After staff change an Application's status (emails, Adoption pending badge).
			 *
			 * @param int    $post_id Application.
			 * @param string $status  New status.
			 * @param string $current Previous status.
			 */
			do_action( self::STATUS_ACTION, $post_id, $status, $current );
		}

		// Plain text, stored as typed and escaped wherever shown (ADR 0004):
		// sanitize_textarea_field would turn "<3" into a literal "&lt;3".
		$note = isset( $_POST['pm_note'] ) && is_string( $_POST['pm_note'] ) ? Purrfect_Match_REST::clean_text( wp_unslash( $_POST['pm_note'] ), 5000, true ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- plain text, escaped on output.

		if ( '' !== $note ) {
			$notes   = self::meta_list( $post_id, Purrfect_Match_Applications::META_NOTES );
			$notes[] = array(
				'text'   => $note,
				'author' => $user,
				'time'   => time(),
			);
			update_post_meta( $post_id, Purrfect_Match_Applications::META_NOTES, wp_slash( $notes ) ); // WordPress unslashes meta values.
		}
	}
}
