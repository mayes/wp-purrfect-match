<?php
/**
 * Site numbers from Pawlytics (spec "Site numbers"): totals recomputed from
 * Pet statuses and from the type and date of events only, never the people in
 * events, and kept as numbers. [purrfect_match_stat] prints one.
 *
 * @package Purrfect_Match
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Computes, keeps and prints Site numbers.
 */
class Purrfect_Match_Site_Numbers {

	const OPTION    = 'purrfect_match_site_numbers';
	const CRON_HOOK = 'purrfect_match_site_numbers';
	const SHORTCODE = 'purrfect_match_stat';
	const STATUSES  = array( 'adoptable', 'in-foster', 'adopted' );
	const MAX_PAGES = 50;
	const STALE     = 259200; // Three days: older numbers show the fallback.

	/**
	 * Event types that mean "taken in" (lower case, words joined by "-").
	 * A best guess until checked against a live key; edit here.
	 */
	const INTAKE_TYPES = array( 'intake', 'surrender', 'owner-surrender', 'stray', 'transfer-in', 'born-in-care', 'return' );

	/**
	 * Register the shortcode and the daily job.
	 *
	 * @return void
	 */
	public function hooks() {
		add_shortcode( self::SHORTCODE, array( $this, 'render_shortcode' ) );
		add_action( self::CRON_HOOK, array( __CLASS__, 'refresh' ) );
		add_action( 'init', array( $this, 'schedule' ) );
	}

	/**
	 * Keep the daily job running only while Pawlytics is the source and a key is set.
	 *
	 * @return void
	 */
	public function schedule() {
		if ( ! Purrfect_Match_Pawlytics_Sync::source_is_pawlytics() || '' === Purrfect_Match_Pawlytics::key() ) {
			if ( wp_next_scheduled( self::CRON_HOOK ) ) {
				wp_clear_scheduled_hook( self::CRON_HOOK );
			}
			return;
		}
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + 10 * MINUTE_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	/**
	 * A date (Y-m-d) from an event, or ''.
	 *
	 * @param mixed $event Event.
	 * @return string
	 */
	protected static function event_date( $event ) {
		$date = is_array( $event ) && isset( $event['date'] ) && is_string( $event['date'] ) ? substr( $event['date'], 0, 10 ) : '';
		return 1 === preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ? $date : '';
	}

	/**
	 * Add one Pawlytics record to the running totals. Reads only its status,
	 * needs_foster, adoption_fee and its events' type and date.
	 *
	 * @param mixed $record Raw record.
	 * @param array $totals Running totals, updated.
	 * @return void
	 */
	public static function tally( $record, array &$totals ) {
		if ( ! is_array( $record ) ) {
			return;
		}
		$status = Purrfect_Match_Pet_Outcomes::key( isset( $record['status'] ) ? $record['status'] : null );
		if ( in_array( $status, Purrfect_Match_Pet_Outcomes::LISTED, true ) ) {
			$totals['available']++;
			if ( isset( $record['needs_foster'] ) && true === $record['needs_foster'] ) {
				$totals['needing_foster']++;
			}
			if ( isset( $record['adoption_fee']['amount'] ) && is_int( $record['adoption_fee']['amount'] ) && $record['adoption_fee']['amount'] > 0 ) {
				$currency                      = isset( $record['adoption_fee']['currency'] ) && is_string( $record['adoption_fee']['currency'] ) ? strtoupper( substr( (string) preg_replace( '/[^A-Za-z]/', '', $record['adoption_fee']['currency'] ), 0, 3 ) ) : '';
				$totals['fees'][ $currency ][] = $record['adoption_fee']['amount'];
			}
		}
		foreach ( isset( $record['events'] ) && is_array( $record['events'] ) ? $record['events'] : array() as $event ) {
			$type = is_array( $event ) ? Purrfect_Match_Pet_Outcomes::key( isset( $event['type'] ) ? $event['type'] : null ) : '';
			$date = self::event_date( $event );
			$kind = '';
			if ( isset( Purrfect_Match_Pet_Outcomes::TABLE[ $type ] ) && 'adopted' === Purrfect_Match_Pet_Outcomes::TABLE[ $type ] ) {
				$kind = 'adoptions';
			} elseif ( in_array( $type, self::INTAKE_TYPES, true ) ) {
				$kind = 'intakes';
			}
			// Counted by day; an event without a usable date can't be placed in a year, so isn't counted.
			if ( '' !== $kind && '' !== $date ) {
				$totals[ $kind ][ $date ] = ( isset( $totals[ $kind ][ $date ] ) ? $totals[ $kind ][ $date ] : 0 ) + 1;
			}
		}
	}

	/**
	 * Empty totals.
	 *
	 * @return array
	 */
	protected static function blank() {
		return array(
			'available'      => 0,
			'needing_foster' => 0,
			'fees'           => array(), // Currency code => list of amounts.
			'adoptions'      => array(),
			'intakes'        => array(),
		);
	}

	/**
	 * Recompute the numbers from Pawlytics. Nothing is saved unless every
	 * page was read, so a failure keeps the last numbers.
	 *
	 * @return string Result code ('ok' when saved).
	 */
	public static function refresh() {
		if ( ! Purrfect_Match_Pawlytics_Sync::source_is_pawlytics() || '' === Purrfect_Match_Pawlytics::key() ) {
			return 'off';
		}
		if ( time() < (int) get_option( Purrfect_Match_Pawlytics_Sync::RETRY_OPTION, 0 ) ) {
			return 'waiting';
		}
		$totals = self::blank();
		foreach ( self::STATUSES as $status ) {
			$cursor = '';
			for ( $page = 0; ; $page++ ) {
				if ( $page >= self::MAX_PAGES ) {
					return 'unexpected';
				}
				$query = array( 'status' => $status, 'limit' => 100 );
				if ( '' !== $cursor ) {
					$query['cursor'] = $cursor;
				}
				$response = Purrfect_Match_Pawlytics::request( '/pets', $query );
				if ( 'rate_limited' === $response['code'] ) {
					// Back off, as the sync does: every Pawlytics job waits until then.
					update_option( Purrfect_Match_Pawlytics_Sync::RETRY_OPTION, time() + min( 3600, max( 60, (int) $response['retry_after'] ) ), false );
				}
				if ( 'ok' !== $response['code'] ) {
					return $response['code'];
				}
				if ( ! isset( $response['data']['data'] ) || ! is_array( $response['data']['data'] ) ) {
					return 'unexpected';
				}
				foreach ( $response['data']['data'] as $record ) {
					self::tally( $record, $totals );
				}
				if ( empty( $response['data']['has_more'] ) ) {
					break;
				}
				$cursor = isset( $response['data']['next_cursor'] ) && is_string( $response['data']['next_cursor'] ) ? $response['data']['next_cursor'] : '';
				if ( '' === $cursor ) {
					return 'unexpected';
				}
			}
		}

		// Just the numbers: counts, a median fee and its currency code, per-day tallies.
		// The typical fee: the median of the fees in the most common currency.
		$fee = null;
		if ( $totals['fees'] ) {
			uasort(
				$totals['fees'],
				static function ( $a, $b ) {
					return count( $b ) - count( $a );
				}
			);
			$currency = (string) key( $totals['fees'] );
			$amounts  = reset( $totals['fees'] );
			sort( $amounts );
			$n      = count( $amounts );
			$median = 1 === $n % 2 ? $amounts[ ( $n - 1 ) / 2 ] : (int) round( ( $amounts[ $n / 2 - 1 ] + $amounts[ $n / 2 ] ) / 2 );
			$fee    = array( 'amount' => (int) $median, 'currency' => $currency );
		}
		ksort( $totals['adoptions'] );
		ksort( $totals['intakes'] );
		update_option(
			self::OPTION,
			array(
				'time'           => time(),
				'available'      => $totals['available'],
				'needing_foster' => $totals['needing_foster'],
				'fee'            => $fee,
				'adoptions'      => $totals['adoptions'],
				'intakes'        => $totals['intakes'],
			),
			false
		);
		return 'ok';
	}

	/**
	 * One figure, or null when it can't be given (no data, stale, zero).
	 *
	 * @param string $show  adopted|taken_in|available|needing_foster.
	 * @param string $year  YYYY (adopted, taken_in).
	 * @param string $since Y-m-d (adopted, taken_in).
	 * @param int    $now   Timestamp.
	 * @return int|null
	 */
	public static function figure( $show, $year = '', $since = '', $now = null ) {
		$now  = null === $now ? time() : (int) $now;
		$data = self::fresh( $now );
		if ( null === $data ) {
			return null;
		}
		switch ( $show ) {
			case 'available':
				$value = (int) $data['available'];
				break;
			case 'needing_foster':
				$value = (int) $data['needing_foster'];
				break;
			case 'adopted':
			case 'taken_in':
				$days  = 'adopted' === $show ? $data['adoptions'] : $data['intakes'];
				$value = 0;
				if ( 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/', $since ) ) {
					$from = $since;
					$to   = '9999-99-99';
				} else {
					$y    = 1 === preg_match( '/^\d{4}$/', $year ) ? $year : gmdate( 'Y', $now );
					$from = $y . '-01-01';
					$to   = $y . '-12-31';
				}
				foreach ( is_array( $days ) ? $days : array() as $day => $count ) {
					if ( $day >= $from && $day <= $to ) {
						$value += (int) $count;
					}
				}
				break;
			default:
				return null;
		}
		return $value > 0 ? $value : null;
	}

	/**
	 * The kept numbers, if Pawlytics is the source and they are recent.
	 *
	 * @param int $now Timestamp.
	 * @return array|null
	 */
	protected static function fresh( $now ) {
		if ( ! Purrfect_Match_Pawlytics_Sync::source_is_pawlytics() || '' === Purrfect_Match_Pawlytics::key() ) {
			return null;
		}
		$data = get_option( self::OPTION );
		if ( ! is_array( $data ) || empty( $data['time'] ) || $now - (int) $data['time'] > self::STALE ) {
			return null;
		}
		return $data;
	}

	/**
	 * A figure for display: "537", or "500+" when rounded down.
	 *
	 * @param int $value Figure.
	 * @param int $round Round down to a multiple of this (0: exact).
	 * @return string
	 */
	public static function format( $value, $round ) {
		$round = max( 0, (int) $round );
		if ( $round > 1 && $value >= $round && 0 !== $value % $round ) {
			return number_format_i18n( $value - $value % $round ) . '+';
		}
		return number_format_i18n( $value );
	}

	/**
	 * [purrfect_match_stat show="adopted" year="2026" since="2025-01-01" round="100" fallback="…"]
	 * Never prints 0 or an error: without a figure it prints the fallback.
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public function render_shortcode( $atts ) {
		$atts     = shortcode_atts(
			array(
				'show'     => 'available',
				'year'     => '',
				'since'    => '',
				'round'    => '0',
				'cents'    => '0',
				'fallback' => '',
			),
			is_array( $atts ) ? $atts : array(),
			self::SHORTCODE
		);
		$show     = strtolower( trim( (string) $atts['show'] ) );
		$fallback = '' === (string) $atts['fallback'] ? '' : '<span class="pm-stat pm-stat-fallback">' . esc_html( (string) $atts['fallback'] ) . '</span>';
		if ( 'fee' === $show ) {
			$data = self::fresh( time() );
			$fee  = $data && is_array( $data['fee'] ) ? $data['fee'] : null;
			if ( ! $fee || (int) $fee['amount'] <= 0 ) {
				return $fallback;
			}
			// The unit of Pawlytics' amount isn't documented: cents="1" divides by 100.
			$amount  = ! empty( $atts['cents'] ) && '0' !== (string) $atts['cents'] ? (int) round( $fee['amount'] / 100 ) : (int) $fee['amount'];
			$symbols = array( 'USD' => '$', 'CAD' => '$', 'AUD' => '$', 'NZD' => '$', 'GBP' => '£', 'EUR' => '€' );
			$text    = isset( $symbols[ $fee['currency'] ] ) ? $symbols[ $fee['currency'] ] . number_format_i18n( $amount ) : trim( number_format_i18n( $amount ) . ' ' . $fee['currency'] );
			return '<span class="pm-stat">' . esc_html( $text ) . '</span>';
		}
		$value = self::figure( $show, trim( (string) $atts['year'] ), trim( (string) $atts['since'] ) );
		return null === $value ? $fallback : '<span class="pm-stat">' . esc_html( self::format( $value, (int) $atts['round'] ) ) . '</span>';
	}
}
