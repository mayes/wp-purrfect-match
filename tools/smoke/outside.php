<?php
/**
 * Must-use plugin for the smoke test site: the outside world, made up.
 *
 * Answers Pawlytics' API with invented Pets and refuses every other request,
 * so the test site never contacts anyone. Email is kept, not sent.
 */

/** One invented Pawlytics record. */
function pm_smoke_record( $n, $status = 'adoptable' ) {
	$id     = sprintf( '%08d-0000-4000-8000-000000000000', $n );
	$photo  = 'http://127.0.0.1:8080/wp-includes/images/media/default.png';
	$events = array( array( 'type' => 'intake', 'date' => sprintf( '2026-01-%02dT00:00:00Z', 1 + $n % 28 ) ) );
	if ( 'adopted' === $status ) {
		$events[] = array( 'type' => 'adoption', 'date' => sprintf( '2026-03-%02dT00:00:00Z', $n ) );
	}
	return array(
		'id'           => $id,
		'status'       => $status,
		'needs_foster' => 0 === $n % 10,
		'events'       => $events,
		'pet'          => array(
			'id'          => 'b' . substr( $id, 1 ),
			'name'        => 'Smoke Pet ' . $n,
			'description' => 11 === $n ? 'Before [pm_smoke_shortcode] after' : 'Story of pet ' . $n . '. ' . str_repeat( 'Loves sunny windows. ', 60 ),
			'species'     => 12 === $n ? 'Guinea Pig' : 'cat',
			'breed'       => array( 'Tabby' ),
			'gender'      => 'Female',
			'images'      => 13 === $n ? array( array( 'index' => 1, 'url_256' => 'javascript:alert(1)', 'url_640' => 'javascript:alert(1)', 'url_1080' => 'javascript:alert(1)' ) ) : array( array( 'index' => 1, 'url_256' => $photo, 'url_640' => $photo, 'url_1080' => $photo ) ),
		),
	);
}

add_shortcode(
	'pm_smoke_shortcode',
	function () {
		return 'SHORTCODE-RAN';
	}
);

add_filter(
	'pre_http_request',
	function ( $answer, $args, $url ) {
		if ( 0 !== strpos( $url, 'https://api.pawlytics.com/rest/' ) ) {
			return new WP_Error( 'pm_smoke', 'The smoke test site makes no outside requests.' );
		}
		$path    = substr( (string) wp_parse_url( $url, PHP_URL_PATH ), 5 );
		$adopted = (int) get_option( 'pm_smoke_adopted', 0 ); // Pets 1 to this many have been adopted.
		$code    = 200;
		parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
		if ( '/changes' === $path ) {
			$data = array( 'data' => array(), 'has_more' => false, 'next_cursor' => 'start' );
		} elseif ( '/organization' === $path ) {
			$data = array( 'name' => 'Smoke Test Rescue' );
		} elseif ( '/pets' === $path ) {
			$all = array();
			for ( $n = $adopted + 1; 'adoptable' === $query['status'] && $n <= 150; $n++ ) {
				$all[] = pm_smoke_record( $n );
			}
			for ( $n = 1; 'adopted' === $query['status'] && $n <= $adopted; $n++ ) {
				$all[] = pm_smoke_record( $n, 'adopted' );
			}
			$from = isset( $query['cursor'] ) ? (int) $query['cursor'] : 0;
			$to   = $from + (int) $query['limit'];
			$data = array( 'data' => array_slice( $all, $from, (int) $query['limit'] ), 'has_more' => $to < count( $all ), 'next_cursor' => (string) $to );
		} else {
			$n    = (int) substr( $path, strlen( '/pets/' ), 8 );
			$data = array( 'data' => pm_smoke_record( $n, $n <= $adopted ? 'adopted' : 'adoptable' ) );
		}
		return array( 'headers' => array(), 'body' => wp_json_encode( $data ), 'response' => array( 'code' => $code, 'message' => 'OK' ), 'cookies' => array(), 'filename' => null );
	},
	10,
	3
);

// WordPress lets a plugin replace wp_mail(): the subject is kept and nothing is sent.
function wp_mail( $to, $subject, $message, $headers = '', $attachments = array() ) {
	$sent   = get_option( 'pm_smoke_mail', array() );
	$sent[] = $subject;
	update_option( 'pm_smoke_mail', $sent );
	return true;
}
