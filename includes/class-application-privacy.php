<?php
/**
 * Privacy for stored Applications (ticket 07, ADR 0007):
 *   - a daily job deletes closed Applications after the retention setting;
 *   - WordPress's personal-data exporter and eraser find Applications by
 *     the applicant's email;
 *   - suggested privacy-policy text.
 * Uninstall (uninstall.php) deletes every Application.
 *
 * @package PurrfectMatch
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Retention, export, erase, and policy text for Applications.
 */
class Purrfect_Match_Application_Privacy {

	/** Daily retention event. */
	const CRON_HOOK = 'purrfect_match_application_retention';

	/** Applications handled per export/erase page or retention batch. */
	const BATCH = 50;

	/**
	 * Register hooks. Retention, export and erase keep working for stored
	 * Applications even after the module is turned off; only the policy text
	 * follows the module.
	 *
	 * @return void
	 */
	public function hooks() {
		add_action( 'init', array( $this, 'schedule' ) );
		add_action( self::CRON_HOOK, array( $this, 'run_retention' ) );
		add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'register_eraser' ) );
		if ( Purrfect_Match_Settings::applications_on() ) {
			add_action( 'admin_init', array( $this, 'add_policy_text' ) );
		}
	}

	/**
	 * Whether any Application is stored (trash included).
	 *
	 * @return bool
	 */
	protected static function any_stored() {
		return (bool) get_posts(
			array(
				'post_type'      => Purrfect_Match_Applications::POST_TYPE,
				'post_status'    => Purrfect_Match_Applications::all_statuses(),
				'fields'         => 'ids',
				'posts_per_page' => 1,
			)
		);
	}

	/**
	 * Schedule the daily job while the module is on or Applications are
	 * stored; clear it otherwise. Whether any are stored takes a database
	 * query, so with the module off only wp-admin asks, never a visitor's page.
	 *
	 * @return void
	 */
	public function schedule() {
		if ( null === Purrfect_Match_Settings::adoption_form_mode() && ! is_admin() ) {
			return;
		}
		if ( null === Purrfect_Match_Settings::adoption_form_mode() && ! self::any_stored() ) {
			if ( wp_next_scheduled( self::CRON_HOOK ) ) {
				wp_clear_scheduled_hook( self::CRON_HOOK );
			}
			return;
		}
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	/**
	 * Statuses after which an Application is closed.
	 *
	 * @return string[]
	 */
	public static function closed_statuses() {
		return array(
			Purrfect_Match_Applications::STATUS_APPROVED,
			Purrfect_Match_Applications::STATUS_DECLINED,
			Purrfect_Match_Applications::STATUS_WITHDRAWN,
		);
	}

	/**
	 * When an Application was closed: its last status change, or (with no
	 * log) when it was submitted.
	 *
	 * @param int $id Application.
	 * @return int Unix time.
	 */
	protected static function closed_at( $id ) {
		$log = get_post_meta( $id, Purrfect_Match_Applications::META_STATUS_LOG, true );
		if ( is_array( $log ) && $log ) {
			$last = end( $log );
			if ( is_array( $last ) && isset( $last['time'] ) ) {
				return (int) $last['time'];
			}
		}
		$post = get_post( $id );
		return $post ? (int) strtotime( $post->post_date_gmt . ' UTC' ) : time();
	}

	/**
	 * Delete closed Applications older than the retention setting.
	 *
	 * @return int How many were deleted.
	 */
	public function run_retention() {
		$options = Purrfect_Match_Settings::get_options();
		$cutoff  = time() - (int) $options['application_retention_days'] * DAY_IN_SECONDS;
		$deleted = 0;
		$page    = 1;
		do {
			$ids = get_posts(
				array(
					'post_type'      => Purrfect_Match_Applications::POST_TYPE,
					'post_status'    => Purrfect_Match_Applications::all_statuses(),
					'fields'         => 'ids',
					'posts_per_page' => self::BATCH,
					'paged'          => $page,
					'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- daily job.
						array(
							'key'     => Purrfect_Match_Applications::META_STATUS,
							'value'   => self::closed_statuses(),
							'compare' => 'IN',
						),
					),
				)
			);
			$found = count( $ids );
			$kept  = 0;
			foreach ( $ids as $id ) {
				// A delete WordPress refuses counts as kept, so the loop ends.
				if ( self::closed_at( $id ) < $cutoff && wp_delete_post( $id, true ) ) {
					$deleted++;
				} else {
					$kept++;
				}
			}
			// Deleting shifts later pages up: only move on past kept ones.
			if ( $found === $kept ) {
				$page++;
			}
		} while ( self::BATCH === $found );
		return $deleted;
	}

	/**
	 * A page of this applicant's Applications.
	 *
	 * @param string $email Applicant email.
	 * @param int    $page  Page, from 1.
	 * @return int[]
	 */
	protected static function find( $email, $page ) {
		return get_posts(
			array(
				'post_type'      => Purrfect_Match_Applications::POST_TYPE,
				'post_status'    => Purrfect_Match_Applications::all_statuses(),
				'fields'         => 'ids',
				'posts_per_page' => self::BATCH,
				'paged'          => max( 1, (int) $page ),
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- privacy request.
					array(
						'key'   => Purrfect_Match_Applications::META_EMAIL,
						'value' => Purrfect_Match_Applications::normalize_email( $email ),
					),
				),
			)
		);
	}

	/**
	 * Add the Applications exporter.
	 *
	 * @param array $exporters Exporters.
	 * @return array
	 */
	public function register_exporter( $exporters ) {
		$exporters['purrfect-match-applications'] = array(
			'exporter_friendly_name' => __( 'Pet applications', 'purrfect-match' ),
			'callback'               => array( $this, 'export' ),
		);
		return $exporters;
	}

	/**
	 * Add the Applications eraser.
	 *
	 * @param array $erasers Erasers.
	 * @return array
	 */
	public function register_eraser( $erasers ) {
		$erasers['purrfect-match-applications'] = array(
			'eraser_friendly_name' => __( 'Pet applications', 'purrfect-match' ),
			'callback'             => array( $this, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * Export one page of an applicant's Applications. Values are escaped
	 * plain text: answers are stored as typed (ADR 0004), and core's report
	 * would otherwise strip text like "<Sam>" as an unknown tag.
	 *
	 * @param string $email Applicant email.
	 * @param int    $page  Page, from 1.
	 * @return array
	 */
	public function export( $email, $page = 1 ) {
		$ids      = self::find( $email, $page );
		$statuses = Purrfect_Match_Application_Admin::statuses();
		$items    = array();
		foreach ( $ids as $id ) {
			$type   = (string) get_post_meta( $id, Purrfect_Match_Applications::META_TYPE, true );
			$status = (string) get_post_meta( $id, Purrfect_Match_Applications::META_STATUS, true );
			$post   = get_post( $id );
			$names  = array();
			foreach ( (array) get_post_meta( $id, Purrfect_Match_Applications::META_PETS, true ) as $pet ) {
				if ( is_array( $pet ) && isset( $pet['name'] ) ) {
					$names[] = $pet['name'];
				}
			}
			$data = array(
				array(
					'name'  => __( 'Submitted', 'purrfect-match' ),
					'value' => esc_html( $post ? $post->post_date_gmt . ' UTC' : '' ),
				),
				array(
					'name'  => __( 'Pets', 'purrfect-match' ),
					'value' => esc_html( implode( ', ', $names ) ),
				),
				array(
					'name'  => __( 'Status', 'purrfect-match' ),
					'value' => esc_html( isset( $statuses[ $status ] ) ? $statuses[ $status ] : $status ),
				),
			);
			$answers   = get_post_meta( $id, Purrfect_Match_Applications::META_ANSWERS, true );
			$answers   = is_array( $answers ) ? $answers : array();
			$questions = Purrfect_Match_Questions::flat( $type );
			foreach ( $answers as $key => $value ) {
				$data[] = array(
					'name'  => isset( $questions[ $key ] ) ? $questions[ $key ]['label'] : $key,
					'value' => esc_html( Purrfect_Match_Questions::answer_text( isset( $questions[ $key ] ) ? $questions[ $key ] : null, $value ) ),
				);
			}
			$notes = get_post_meta( $id, Purrfect_Match_Applications::META_NOTES, true );
			if ( is_array( $notes ) && $notes ) {
				$data[] = array(
					'name'  => __( 'Staff notes', 'purrfect-match' ),
					'value' => esc_html( implode( "\n\n", array_column( $notes, 'text' ) ) ),
				);
			}
			$items[] = array(
				'group_id'    => 'purrfect-match-applications',
				'group_label' => __( 'Pet applications', 'purrfect-match' ),
				'item_id'     => 'pm-application-' . $id,
				'data'        => $data,
			);
		}
		return array(
			'data' => $items,
			'done' => count( $ids ) < self::BATCH,
		);
	}

	/**
	 * Erase an applicant's Applications (one batch per call).
	 *
	 * @param string $email Applicant email.
	 * @param int    $page  Page (each call takes the first batch: erased
	 *                      Applications leave the results).
	 * @return array
	 */
	public function erase( $email, $page = 1 ) {
		unset( $page );
		$ids      = self::find( $email, 1 );
		$removed  = 0;
		$retained = 0;
		foreach ( $ids as $id ) {
			if ( wp_delete_post( $id, true ) ) {
				$removed++;
			} else {
				$retained++;
			}
		}
		return array(
			'items_removed'  => $removed > 0,
			'items_retained' => $retained > 0,
			'messages'       => $retained ? array( __( 'Some pet applications could not be deleted. Please try again or delete them under Applications.', 'purrfect-match' ) ) : array(),
			// Stop when a batch was short, or when nothing more could be deleted.
			'done'           => count( $ids ) < self::BATCH || 0 === $removed,
		);
	}

	/**
	 * Suggested privacy-policy text for Tools → Privacy.
	 *
	 * @return void
	 */
	public function add_policy_text() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$options = Purrfect_Match_Settings::get_options();
		$days    = (int) $options['application_retention_days'];
		$text    = '<p>' . esc_html__( 'When you apply to adopt or offer to foster through this site, we store your application on this site: your contact details (including your name and email address), your answers to the application questions, and the pets you chose, if any. Staff who review applications are emailed your name, your email address (so they can reply) and the pets you chose, and you receive a confirmation email. Your application is not sent to Petfinder or any other service.', 'purrfect-match' ) . '</p>'
			/* translators: %d: number of days. */
			. '<p>' . esc_html( sprintf( __( 'Once an application is approved, declined or withdrawn, we delete it automatically after %d days. You can ask us for a copy of your application or to delete it at any time.', 'purrfect-match' ), $days ) ) . '</p>'
			. '<p>' . esc_html__( 'The pets you select while browsing are remembered only in your own browser, and hold nothing about you.', 'purrfect-match' ) . '</p>';
		$text   .= '<p>' . esc_html__( 'To prevent spam, we count applications by connection for an hour and confirmation emails by address for a day. Both are kept only as one-way codes, not as your IP address or email.', 'purrfect-match' ) . '</p>';
		wp_add_privacy_policy_content( 'Purrfect Match', wp_kses_post( $text ) );
	}
}
