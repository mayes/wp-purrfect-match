<?php
/**
 * CSV export of Applications for staff (ticket 08): one Application from its
 * review box, or the current filtered list, for importing approved people
 * into another system by hand.
 *
 * Needs the review capability and a nonce for that Application (or list).
 * Cells that could run as spreadsheet formulas are made text. Staff notes
 * are internal and never exported. Inert while the module is off.
 *
 * @package PurrfectMatch
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Application CSV export.
 */
class Purrfect_Match_Application_Export {

	/** admin-post.php action. */
	const ACTION = 'pm_export_applications';

	/** Nonce action for the list export (a single export uses "pm_export_<id>"). */
	const LIST_NONCE = 'pm_export_list';

	/**
	 * Register hooks (module on only).
	 *
	 * @return void
	 */
	public function hooks() {
		if ( null === Purrfect_Match_Settings::adoption_form_mode() ) {
			return;
		}
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle' ) );
		add_action( 'restrict_manage_posts', array( $this, 'render_list_link' ) );
	}

	/**
	 * Make a cell safe to open in a spreadsheet: one that starts with =, +,
	 * -, @, a tab or a carriage return (also after leading spaces or line
	 * breaks) would be run as a formula, so it gets a leading apostrophe and
	 * is read as text. The cost: ordinary cells that start that way, such as
	 * a phone number beginning with + or a negative number, are shown with
	 * the apostrophe. That's the safe default.
	 *
	 * @param mixed $value Cell value.
	 * @return string
	 */
	public static function csv_cell( $value ) {
		$value = (string) $value;
		$bare  = ltrim( $value, " \t\r\n" );
		if ( '' !== $value && ( false !== strpos( "=+-@\t\r", $value[0] ) || ( '' !== $bare && false !== strpos( '=+-@', $bare[0] ) ) ) ) {
			return "'" . $value;
		}
		return $value;
	}

	/**
	 * One CSV line: every cell guarded and quoted, quotes doubled, line
	 * breaks kept inside the cell, CRLF at the end. Written by hand:
	 * fputcsv can't switch off its escape character before PHP 7.4, so a
	 * backslash before a quote would corrupt the cell.
	 *
	 * @param array $cells Cell values.
	 * @return string
	 */
	public static function csv_line( array $cells ) {
		$out = array();
		foreach ( $cells as $cell ) {
			$out[] = '"' . str_replace( '"', '""', self::csv_cell( $cell ) ) . '"';
		}
		return implode( ',', $out ) . "\r\n";
	}

	/**
	 * The header row and one row per Application: type, status, date, Pets,
	 * then an answer column per question (in question order, headed by the
	 * current wording), then answers no longer in any question set.
	 *
	 * @param int[] $ids Applications.
	 * @return array[] Rows of plain values.
	 */
	public function rows( array $ids ) {
		if ( $ids ) {
			update_meta_cache( 'post', $ids ); // One query for every Application's meta, not one each.
		}
		$apps      = array();
		$questions = array();
		// Column => { label, key, types it answers for }. Types share a column
		// only where the question reads the same; otherwise each gets its own,
		// so a Foster answer never sits under an Adoption question.
		$columns = array();
		foreach ( $ids as $id ) {
			$type = (string) get_post_meta( $id, Purrfect_Match_Applications::META_TYPE, true );
			if ( ! isset( $questions[ $type ] ) ) {
				$questions[ $type ] = Purrfect_Match_Questions::flat( $type );
				foreach ( $questions[ $type ] as $key => $question ) {
					$column = $key;
					if ( isset( $columns[ $key ] ) && $columns[ $key ]['label'] !== $question['label'] ) {
						$column = $type . ':' . $key;
						/* translators: 1: Application type, 2: question. */
						$question['label'] = sprintf( __( '%1$s: %2$s', 'purrfect-match' ), Purrfect_Match_Application_Admin::label( Purrfect_Match_Application_Admin::types(), $type ), $question['label'] );
					}
					if ( ! isset( $columns[ $column ] ) ) {
						$columns[ $column ] = array(
							'label' => $question['label'],
							'key'   => $key,
							'types' => array(),
						);
					}
					$columns[ $column ]['types'][ $type ] = true;
				}
			}
			$answers = get_post_meta( $id, Purrfect_Match_Applications::META_ANSWERS, true );
			$apps[]  = array(
				'id'      => $id,
				'type'    => $type,
				'answers' => is_array( $answers ) ? $answers : array(),
			);
		}
		// Answers to questions no type asks any more: one column each, by key.
		$extra = array();
		foreach ( $apps as $app ) {
			foreach ( array_keys( $app['answers'] ) as $key ) {
				if ( ! isset( $columns[ $key ] ) ) {
					$extra[ $key ] = array(
						'label' => (string) $key,
						'key'   => (string) $key,
						'types' => null,
					);
				}
			}
		}
		ksort( $extra );
		$columns += $extra;

		$rows   = array();
		$rows[] = array_merge( array( __( 'Type', 'purrfect-match' ), __( 'Status', 'purrfect-match' ), __( 'Submitted (UTC)', 'purrfect-match' ), __( 'Pets', 'purrfect-match' ) ), array_column( $columns, 'label' ) );
		foreach ( $apps as $app ) {
			$id     = $app['id'];
			$post   = get_post( $id );
			$status = (string) get_post_meta( $id, Purrfect_Match_Applications::META_STATUS, true );
			$pets   = array();
			foreach ( (array) get_post_meta( $id, Purrfect_Match_Applications::META_PETS, true ) as $pet ) {
				if ( is_array( $pet ) && isset( $pet['id'], $pet['name'] ) ) {
					/* translators: 1: pet name, 2: pet id. */
					$pets[] = sprintf( __( '%1$s (ID %2$s)', 'purrfect-match' ), $pet['name'], $pet['id'] );
				}
			}
			$row = array(
				Purrfect_Match_Application_Admin::label( Purrfect_Match_Application_Admin::types(), $app['type'] ),
				Purrfect_Match_Application_Admin::label( Purrfect_Match_Application_Admin::statuses(), $status ),
				$post ? $post->post_date_gmt : '',
				implode( ', ', $pets ),
			);
			foreach ( $columns as $column ) {
				$key = $column['key'];
				if ( null !== $column['types'] && ! isset( $column['types'][ $app['type'] ] ) ) {
					$row[] = ''; // Another type's question.
					continue;
				}
				$row[] = self::answer_text( isset( $questions[ $app['type'] ][ $key ] ) ? $questions[ $app['type'] ][ $key ] : null, isset( $app['answers'][ $key ] ) ? $app['answers'][ $key ] : '' );
			}
			$rows[] = $row;
		}
		return $rows;
	}

	/**
	 * An answer as staff read it: choices by label, checkboxes as Yes / No.
	 *
	 * @param array|null $question The question, when its type has one.
	 * @param mixed      $value    Stored answer.
	 * @return string
	 */
	protected static function answer_text( $question, $value ) {
		return Purrfect_Match_Questions::answer_text( $question, $value, '; ' );
	}

	/**
	 * The CSV file: a UTF-8 byte order mark (so Excel shows accents), then
	 * the rows.
	 *
	 * @param int[] $ids Applications.
	 * @return string
	 */
	public function csv( array $ids ) {
		$out = "\xEF\xBB\xBF";
		foreach ( $this->rows( $ids ) as $row ) {
			$out .= self::csv_line( $row );
		}
		return $out;
	}

	/**
	 * Applications for the list export: the list's type, status and Pet filters
	 * (the search box isn't carried over); trashed ones only on the Trash
	 * view. Built in one go, so very large lists are slow: fine for a rescue.
	 *
	 * @param string $status Status key ('' for any).
	 * @param string $pet    Pet id ('' for any).
	 * @param bool   $trash  Whether the Trash view is being exported.
	 * @param string $type   Application type ('' for any).
	 * @return int[]
	 */
	public function ids_for( $status, $pet, $trash, $type = '' ) {
		$args = array(
			'post_type'      => Purrfect_Match_Applications::POST_TYPE,
			'post_status'    => $trash ? array( 'trash' ) : array_values( array_diff( Purrfect_Match_Applications::all_statuses(), array( 'trash', 'auto-draft' ) ) ),
			'fields'         => 'ids',
			'posts_per_page' => -1,
			'no_found_rows'  => true,
			'orderby'        => 'ID',
			'order'          => 'ASC',
		);
		$meta = Purrfect_Match_Application_Admin::filter_clauses( $status, $pet, $type );
		if ( $meta ) {
			$args['meta_query'] = $meta; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- staff export.
		}
		return array_map( 'intval', get_posts( $args ) );
	}

	/**
	 * Check an export request and build the file. Capability first, then
	 * the nonce for this Application (or the list), then the Application.
	 *
	 * @param array $get Request fields (the query string).
	 * @return array|WP_Error { filename, body }
	 */
	public function export_request( array $get ) {
		if ( ! current_user_can( Purrfect_Match_Application_Admin::CAP ) ) {
			return new WP_Error( 'pm_forbidden', __( 'You can\'t export applications.', 'purrfect-match' ), array( 'status' => 403 ) );
		}
		$nonce  = Purrfect_Match_Application_Admin::field( $get, '_wpnonce' );
		$id     = (int) Purrfect_Match_Application_Admin::field( $get, 'id' );
		$failed = new WP_Error( 'pm_bad_nonce', __( 'This export link has expired. Go back and try again.', 'purrfect-match' ), array( 'status' => 403 ) );
		if ( $id > 0 ) {
			if ( ! wp_verify_nonce( $nonce, 'pm_export_' . $id ) ) {
				return $failed;
			}
			if ( Purrfect_Match_Applications::POST_TYPE !== get_post_type( $id ) ) {
				return new WP_Error( 'pm_not_found', __( 'That application wasn\'t found.', 'purrfect-match' ), array( 'status' => 404 ) );
			}
			return array(
				'filename' => 'application-' . $id . '.csv',
				'body'     => $this->csv( array( $id ) ),
			);
		}
		if ( ! wp_verify_nonce( $nonce, self::LIST_NONCE ) ) {
			return $failed;
		}
		$ids = $this->ids_for( sanitize_key( Purrfect_Match_Application_Admin::field( $get, 'pm_status' ) ), Purrfect_Match_Application_Admin::field( $get, Purrfect_Match_Application_Admin::PET_VAR ), '1' === Purrfect_Match_Application_Admin::field( $get, 'pm_trash' ), sanitize_key( Purrfect_Match_Application_Admin::field( $get, 'pm_type' ) ) );
		return array(
			'filename' => 'applications-' . gmdate( 'Y-m-d' ) . '.csv',
			'body'     => $this->csv( $ids ),
		);
	}

	/**
	 * The admin-post.php handler: send the file, or the error.
	 *
	 * @return void
	 */
	public function handle() {
		$result = $this->export_request( $_GET ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked in export_request().
		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => (int) $result->data['status'] ) );
		}
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $result['filename'] . '"' );
		header( 'X-Content-Type-Options: nosniff' );
		echo $result['body']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a CSV file: every cell is quoted and formula-guarded.
		exit;
	}

	/**
	 * Link that exports one Application.
	 *
	 * @param int $id Application.
	 * @return string URL (escape where printed).
	 */
	public static function single_url( $id ) {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => self::ACTION,
					'id'     => (int) $id,
				),
				admin_url( 'admin-post.php' )
			),
			'pm_export_' . (int) $id
		);
	}

	/**
	 * Link that exports the list as filtered.
	 *
	 * @param string $status Status key ('' for any).
	 * @param string $pet    Pet id ('' for any).
	 * @param bool   $trash  Whether the Trash view is shown.
	 * @param string $type   Application type ('' for any).
	 * @return string URL (escape where printed).
	 */
	public static function list_url( $status, $pet, $trash, $type = '' ) {
		$args = array( 'action' => self::ACTION );
		if ( array_key_exists( $type, Purrfect_Match_Application_Admin::types() ) ) {
			$args['pm_type'] = $type;
		}
		if ( array_key_exists( $status, Purrfect_Match_Application_Admin::statuses() ) ) {
			$args['pm_status'] = $status;
		}
		if ( '' !== $pet ) {
			$args[ Purrfect_Match_Application_Admin::PET_VAR ] = $pet;
		}
		if ( $trash ) {
			$args['pm_trash'] = '1';
		}
		return wp_nonce_url( add_query_arg( $args, admin_url( 'admin-post.php' ) ), self::LIST_NONCE );
	}

	/**
	 * "Export these" next to the list's filters.
	 *
	 * @param string $post_type Listed post type.
	 * @return void
	 */
	public function render_list_link( $post_type ) {
		if ( Purrfect_Match_Applications::POST_TYPE !== $post_type || ! current_user_can( Purrfect_Match_Application_Admin::CAP ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only list state.
		$url = self::list_url(
			sanitize_key( Purrfect_Match_Application_Admin::field( $_GET, 'pm_status' ) ),
			Purrfect_Match_Application_Admin::field( $_GET, Purrfect_Match_Application_Admin::PET_VAR ),
			'trash' === sanitize_key( Purrfect_Match_Application_Admin::field( $_GET, 'post_status' ) ),
			sanitize_key( Purrfect_Match_Application_Admin::field( $_GET, 'pm_type' ) )
		);
		// phpcs:enable
		echo '<a class="button" href="' . esc_url( $url ) . '">' . esc_html__( 'Export these as CSV', 'purrfect-match' ) . '</a>';
	}
}
