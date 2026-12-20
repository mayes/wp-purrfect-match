<?php
/**
 * CLI checks for the Pawlytics Listing source (`.scratch/pawlytics-source/`),
 * driven through the settings save path, the Test connection request and the
 * rendered Widget. HTTP is stood in: nothing here calls Pawlytics, and every
 * Pet, organization and key below is invented.
 *
 * Usage: php tools/verify-pawlytics.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 2 );
}

require __DIR__ . '/wp-stubs.php';
require dirname( __DIR__ ) . '/purrfect-match.php';

function pm_pl_fail( $message ) {
	fwrite( STDERR, 'PAWLYTICS FAILURE: ' . $message . "\n" );
	exit( 1 );
}

function pm_pl_same( $expected, $actual, $message ) {
	if ( $expected !== $actual ) {
		pm_pl_fail( $message . "\n  expected: " . var_export( $expected, true ) . "\n  actual:   " . var_export( $actual, true ) );
	}
}

function pm_pl_true( $condition, $message ) {
	if ( ! $condition ) {
		pm_pl_fail( $message );
	}
}

/** Answer the next Pawlytics request. */
function pm_pl_respond( $code, $body = '', array $headers = array() ) {
	$GLOBALS['pm_wp']['http']       = function () use ( $code, $body, $headers ) {
		return array(
			'code'    => $code,
			'body'    => $body,
			'headers' => $headers,
		);
	};
	$GLOBALS['pm_wp']['http_calls'] = array();
}

/** Render the shortcode with the saved settings; return [html, config]. */
function pm_pl_render() {
	$html = Purrfect_Match::instance()->render_shortcode( array() );
	pm_pl_true( 1 === preg_match( '/data-pm-config="([^"]*)"/', $html, $m ), 'the Widget must carry its config' );
	return array( $html, json_decode( html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' ), true ) );
}

function pm_pl_output( $html ) {
	// Ignore the per-instance id (pm-1, pm-2, …).
	return preg_replace( '/\bpm-\d+\b/', 'pm-N', $html );
}

$KEY  = 'pk_test_ABCDEF123456';
$base = array( 'organization' => 'XY1234' );

pm_pl_true( isset( $GLOBALS['pm_wp']['hooks']['admin_post_pm_pawlytics_test'] ), 'the Test connection action must be registered when the plugin loads' );

/* ---- Settings save path ------------------------------------------------ */

$settings = new Purrfect_Match_Settings();
$default  = $settings->sanitize( array() );
pm_pl_same( 'petfinder', $default['listing_source'], 'the Listing source must default to Petfinder' );
pm_pl_same( '', $default['pawlytics_key'], 'no Pawlytics key is saved by default' );

foreach ( array( 'pawlytics' => 'pawlytics', 'petfinder' => 'petfinder', 'PAWLYTICS' => 'petfinder', 'managed' => 'petfinder', '' => 'petfinder', 'delete' => 'petfinder' ) as $submitted => $expected ) {
	pm_pl_same( $expected, $settings->sanitize( array( 'listing_source' => $submitted ) )['listing_source'], 'source "' . $submitted . '" must save as ' . $expected );
}
pm_pl_same( 'petfinder', $settings->sanitize( array( 'listing_source' => array( 'pawlytics' ) ) )['listing_source'], 'a non-text source must save as Petfinder' );

// A key is saved exactly as typed (trimmed): any printable ASCII, so nothing legitimate is altered.
foreach ( array(
	$KEY                           => $KEY,
	"  pk_test_ABC\n"              => 'pk_test_ABC',
	'a.b-c_d~e+f/g=h:i!j"k<l>m'    => 'a.b-c_d~e+f/g=h:i!j"k<l>m',
	str_repeat( 'k', 200 )         => str_repeat( 'k', 200 ),
) as $submitted => $expected ) {
	pm_pl_same( $expected, $settings->sanitize( array( 'pawlytics_key' => $submitted ) )['pawlytics_key'], 'key "' . addcslashes( substr( $submitted, 0, 30 ), "\n" ) . '" must save as "' . substr( $expected, 0, 30 ) . '"' );
}
// A bad paste is refused with a notice, never altered, and the saved key stays.
$GLOBALS['pm_wp']['options'][ Purrfect_Match_Settings::OPTION ] = array( 'pawlytics_key' => 'KEEP1234' );
foreach ( array( 'pk test', "pk\nlines", 'pk_é', str_repeat( 'k', 201 ), "pk\x07bell" ) as $bad ) {
	$GLOBALS['pm_wp']['settings_errors'] = array();
	pm_pl_same( 'KEEP1234', $settings->sanitize( array( 'pawlytics_key' => $bad ) )['pawlytics_key'], 'a malformed key ' . json_encode( substr( $bad, 0, 12 ) ) . ' must not be saved' );
	pm_pl_same( 1, count( $GLOBALS['pm_wp']['settings_errors'] ), 'and the admin is told' );
}
$GLOBALS['pm_wp']['options'] = array();
$GLOBALS['pm_wp']['settings_errors'] = array();
pm_pl_same( '', $settings->sanitize( array( 'pawlytics_key' => 'bad key' ) )['pawlytics_key'], 'with no saved key, a malformed paste saves nothing' );
pm_pl_same( '', $settings->sanitize( array( 'pawlytics_key' => array( $KEY ) ) )['pawlytics_key'], 'a non-text key must be ignored' );

// A blank box keeps the saved key (the field never prints it back); the Remove box clears it.
$GLOBALS['pm_wp']['options'][ Purrfect_Match_Settings::OPTION ] = array( 'pawlytics_key' => 'KEEP1234' );
pm_pl_same( 'KEEP1234', $settings->sanitize( array( 'pawlytics_key' => '' ) )['pawlytics_key'], 'a blank key box must keep the saved key' );
pm_pl_same( 'KEEP1234', $settings->sanitize( array() )['pawlytics_key'], 'a form without the key box must keep the saved key' );
pm_pl_same( 'NEW5678', $settings->sanitize( array( 'pawlytics_key' => 'NEW5678' ) )['pawlytics_key'], 'a typed key replaces the saved one' );
pm_pl_same( '', $settings->sanitize( array( 'pawlytics_key' => '', 'pawlytics_key_clear' => '1' ) )['pawlytics_key'], 'the Remove box clears the saved key' );
pm_pl_same( 'NEW5678', $settings->sanitize( array( 'pawlytics_key' => 'NEW5678', 'pawlytics_key_clear' => '1' ) )['pawlytics_key'], 'a newly typed key wins over the Remove box' );
$GLOBALS['pm_wp']['options'] = array();

/* ---- Test connection ----------------------------------------------------- */

pm_wp_save_settings( $base + array( 'listing_source' => 'pawlytics' ) );
pm_pl_respond( 200, json_encode( array( 'name' => 'Example Rescue' ) ) );
$result = Purrfect_Match_Pawlytics::test_connection();
pm_pl_same( 'no_key', $result['code'], 'with no key, Test connection says so' );
pm_pl_same( array(), $GLOBALS['pm_wp']['http_calls'], 'and calls nothing' );

pm_wp_save_settings( $base + array( 'listing_source' => 'pawlytics', 'pawlytics_key' => $KEY ) );
pm_pl_respond( 200, json_encode( array( 'id' => 'o1', 'name' => 'Example <Rescue> & Friends' ) ) );
$result = Purrfect_Match_Pawlytics::test_connection();
pm_pl_same( true, $result['ok'], 'a working key connects' );
pm_pl_same( 'Example <Rescue> & Friends', $result['name'], 'the organization name is kept as plain text (escaped where shown)' );
pm_pl_same( 1, count( $GLOBALS['pm_wp']['http_calls'] ), 'Test connection makes exactly one request' );
list( $url, $args ) = $GLOBALS['pm_wp']['http_calls'][0];
pm_pl_same( 'https://api.pawlytics.com/rest/organization', $url, 'and only to the organization endpoint' );
pm_pl_same( 'Bearer ' . $KEY, $args['headers']['Authorization'], 'with the key as a Bearer token' );
pm_pl_same( 0, $args['redirection'], 'never following a redirect (the key must not travel elsewhere)' );
pm_pl_true( $args['timeout'] > 0 && $args['timeout'] <= 15, 'with a short timeout' );

pm_pl_respond( 200, json_encode( array( 'name' => "Example\nRescue\x07  " . str_repeat( 'x', 300 ) ) ) );
$cleaned = Purrfect_Match_Pawlytics::test_connection()['name'];
pm_pl_true( 0 === strpos( $cleaned, 'Example Rescue xxx' ) && 200 === strlen( $cleaned ) && false === strpbrk( $cleaned, "\n\x07" ), 'a name from Pawlytics is cleaned to one plain line of at most 200 characters' );

pm_pl_respond( 200, json_encode( array( 'organization' => array( 'name' => 'Wrapped Rescue' ) ) ) );
pm_pl_same( 'Wrapped Rescue', Purrfect_Match_Pawlytics::test_connection()['name'], 'a name inside an "organization" object is found too' );

$failures = array(
	'rejected key'         => array( 401, 'rejected', array() ),
	'api access off'       => array( 403, 'forbidden', array() ),
	'rate limited'         => array( 429, 'rate_limited', array( 'Retry-After' => '30' ) ),
	'server error'         => array( 500, 'unreachable', array() ),
	'not json'             => array( 200, 'unexpected', array() ),
);
foreach ( $failures as $case => $spec ) {
	pm_pl_respond( $spec[0], 'not json SENTINEL-BODY ' . $KEY, $spec[2] );
	$result = Purrfect_Match_Pawlytics::test_connection();
	pm_pl_same( false, $result['ok'], $case . ' must not connect' );
	pm_pl_same( $spec[1], $result['code'], $case . ' must be reported as ' . $spec[1] );
	pm_pl_true( '' !== $result['message'] && false === strpos( $result['message'], $KEY ) && false === strpos( $result['message'], 'SENTINEL-BODY' ), $case . ': the message is a fixed sentence, never the key or the response body' );
}
pm_pl_respond( 429, '', array( 'Retry-After' => '30' ) );
pm_pl_same( 30, Purrfect_Match_Pawlytics::test_connection()['retry_after'], 'a 429 reports Retry-After' );
pm_pl_respond( 200, json_encode( array( 'id' => 'o1' ) ) );
pm_pl_same( 'unexpected', Purrfect_Match_Pawlytics::test_connection()['code'], 'a 200 without an organization name is unexpected' );
$GLOBALS['pm_wp']['http'] = function () {
	return new WP_Error( 'http_request_failed', 'cURL error 6: could not resolve host with Bearer pk_test_ABCDEF123456' );
};
$result = Purrfect_Match_Pawlytics::test_connection();
pm_pl_same( 'unreachable', $result['code'], 'a network failure is reported as unreachable' );
pm_pl_true( false === strpos( $result['message'], 'pk_test' ) && false === strpos( $result['message'], 'cURL' ), 'and never echoes the transport error (it can contain the key)' );

/* ---- The request: capability, then nonce ---------------------------------- */

$nonce = 'nonce:pm_pawlytics_test';
pm_pl_respond( 200, json_encode( array( 'name' => 'Example Rescue' ) ) );
$GLOBALS['pm_wp']['caps'] = array();
$denied = Purrfect_Match_Pawlytics::test_request( array( '_wpnonce' => $nonce ) );
pm_pl_true( $denied instanceof WP_Error && 403 === $denied->data['status'], 'without the capability nothing is tested' );
pm_pl_same( array(), $GLOBALS['pm_wp']['http_calls'], 'and nothing is sent to Pawlytics' );
$GLOBALS['pm_wp']['caps'] = array( 'manage_options' );
foreach ( array( '', 'stale', 'nonce:pm_export_list' ) as $bad ) {
	$refused = Purrfect_Match_Pawlytics::test_request( array( '_wpnonce' => $bad ) );
	pm_pl_true( $refused instanceof WP_Error && 403 === $refused->data['status'], 'nonce "' . $bad . '" is refused' );
}
pm_pl_same( array(), $GLOBALS['pm_wp']['http_calls'], 'a refused request sends nothing to Pawlytics' );
$ok = Purrfect_Match_Pawlytics::test_request( array( '_wpnonce' => $nonce ) );
pm_pl_same( 'ok', $ok['code'], 'with the capability and nonce the test runs' );

// The handler keeps the result for this user's next settings page view, then goes back.
$GLOBALS['pm_wp']['user']      = array( 'id' => 7, 'name' => 'Riley' );
$_GET                          = array( '_wpnonce' => $nonce );
$GLOBALS['pm_wp']['redirects'] = array();
try {
	( new Purrfect_Match_Pawlytics() )->handle();
	pm_pl_fail( 'the handler must redirect back to the settings page' );
} catch ( RuntimeException $e ) {
	pm_pl_same( 'redirect', $e->getMessage(), 'the handler redirects' );
}
$_GET = array();
pm_pl_true( 1 === count( $GLOBALS['pm_wp']['redirects'] ) && false !== strpos( $GLOBALS['pm_wp']['redirects'][0], 'page=' . Purrfect_Match_Settings::PAGE ), 'back to the settings page' );
pm_pl_true( isset( $GLOBALS['pm_wp']['transients']['pm_pawlytics_test_7'] ), 'with the result kept for that user' );

/* ---- The settings fields --------------------------------------------------- */

pm_wp_save_settings( $base + array( 'listing_source' => 'pawlytics', 'pawlytics_key' => $KEY ) );
ob_start();
$settings->render_field( array( 'key' => 'pawlytics_key', 'type' => 'secret', 'desc' => 'Help.' ) );
$field = ob_get_clean();
pm_pl_true( false === strpos( $field, $KEY ) && false === strpos( $field, 'ABCDEF' ), 'the key field never prints the saved key' );
pm_pl_true( 1 === preg_match( '/<input type="password"[^>]*name="purrfect_match_options\[pawlytics_key\]"[^>]*value=""[^>]*autocomplete="new-password"/', $field ), 'it is an empty password box that browsers won\'t fill' );
pm_pl_true( false !== strpos( $field, '3456' ), 'it shows the last four characters so staff can recognise the key' );
pm_pl_true( false !== strpos( $field, 'name="purrfect_match_options[pawlytics_key_clear]"' ), 'and offers to remove it' );
pm_pl_true( false !== strpos( $field, 'Example Rescue' ) && false === strpos( $field, 'Example <Rescue>' ), 'the last test result shows, escaped' );
pm_pl_true( ! isset( $GLOBALS['pm_wp']['transients']['pm_pawlytics_test_7'] ), 'and is shown once' );
pm_pl_true( 1 === preg_match( '#href="[^"]*action=pm_pawlytics_test[^"]*_wpnonce=nonce%3Apm_pawlytics_test"[^>]*>Test connection#', $field ), 'a Test connection link carries the nonce' );
ob_start();
$settings->render_field( array( 'key' => 'listing_source', 'type' => 'listing_source', 'desc' => '' ) );
$source_field = ob_get_clean();
pm_pl_true( 1 === preg_match( '/<option value="petfinder"\s*>[^<]*<\/option>\s*<option value="pawlytics"\s+selected=\'selected\'>/', $source_field ), 'the source field offers Petfinder and Pawlytics, with the saved one selected' );
pm_pl_true( false === strpos( $source_field, 'managed' ), 'Managed in WordPress isn\'t offered yet' );
pm_wp_save_settings( $base + array( 'pawlytics_key_clear' => '1' ) );
ob_start();
$settings->render_field( array( 'key' => 'pawlytics_key', 'type' => 'secret', 'desc' => '' ) );
$empty_field = ob_get_clean();
pm_pl_true( false === strpos( $empty_field, 'pawlytics_key_clear' ) && false === strpos( $empty_field, 'Test connection' ), 'with no key saved, there is nothing to remove or test' );

/* ---- Nothing reaches visitors ---------------------------------------------- */

// The new settings add nothing to the Widget, whatever the source, until the sync feeds it.
pm_wp_save_settings( $base + array( 'pawlytics_key_clear' => '1' ) );
list( $baseline_html, $baseline_config ) = pm_pl_render();
foreach ( array( 'petfinder' ) as $source ) {
	pm_wp_save_settings( $base + array( 'listing_source' => $source, 'pawlytics_key' => $KEY ) );
	list( $html, $config ) = pm_pl_render();
	pm_pl_same( pm_pl_output( $baseline_html ), pm_pl_output( $html ), 'with ' . $source . ' chosen and a key saved, the Widget\'s HTML and config are unchanged' );
	pm_pl_same( $baseline_config, $config, 'and its config' );
	pm_pl_true( false === strpos( json_encode( $config ), 'ABCDEF' ) && false === stripos( $html, 'pawlytics' ), 'the key and the source never reach the page' );
}


/* ======================================================================== *
 * Ticket 02: the allow-list mapper, the sync, and the Pet post type.
 * ======================================================================== */

/**
 * An invented Pawlytics Pet record, shaped like the published API description.
 * Every field the plugin must never copy holds a "SENTINEL" string, so one
 * search of everything stored proves none of them got through.
 */
function pm_pl_record( $id, $name, $status = 'adoptable', array $over = array() ) {
	$inner = 'b' . substr( $id, 1 );
	$pet   = array(
		'id'                        => $inner,
		'name'                      => $name,
		'name_timeseries'           => array( array( 'name' => 'SENTINEL-oldname', 'date' => '2026-01-01T00:00:00Z' ) ),
		'description'               => "Fixture story for {$name}.\nSecond line.",
		'species'                   => 'cat',
		'breed'                     => array( 'Domestic Shorthair' ),
		'mixed'                     => true,
		'color'                     => 'SENTINEL-color',
		'gender'                    => 'Female',
		'altered'                   => true,
		'estimated_birth_date'      => '2024-03-05T00:00:00Z',
		'weight'                    => 'SENTINEL-weight',
		'microchip'                 => 'SENTINEL-microchip',
		'rabies_tag'                => 'SENTINEL-rabies',
		'license'                   => 'SENTINEL-license',
		'distinguishing_marks'      => 'SENTINEL-marks',
		'special_needs'             => 'SENTINEL-needs',
		'housetrained'              => true,
		'declawed'                  => false,
		'needs_experienced_adopter' => true,
		'good_with_dogs'            => true,
		'good_with_cats'            => false,
		'good_with_children'        => null,
		'has_bite_history'          => true,
		'status_details'            => 'SENTINEL-status-details',
		'youtube_video_url'         => 'https://www.youtube.com/watch?v=fixture',
		'organization'              => array( 'organization' => array( 'id' => 'SENTINEL-org', 'name' => 'SENTINEL-orgname' ) ),
		'mother'                    => array( 'id' => 'SENTINEL-mother', 'name' => 'SENTINEL-mothername' ),
		'father'                    => array( 'id' => 'SENTINEL-father', 'name' => 'SENTINEL-fathername' ),
		'siblings'                  => array( array( 'id' => 'SENTINEL-sib', 'name' => 'SENTINEL-sibname' ) ),
		'images'                    => array(
			array( 'id' => 'i2', 'index' => 2, 'url' => 'https://img.example.test/SENTINEL-full-2.jpg', 'url_256' => 'https://img.example.test/2-256.jpg', 'url_640' => 'https://img.example.test/2-640.jpg', 'url_1080' => 'https://img.example.test/2-1080.jpg', 'description' => 'SENTINEL-imgdesc', 'date' => '2026-02-02T00:00:00Z', 'tags' => array( 'SENTINEL-tag' ) ),
			array( 'id' => 'i1', 'index' => 1, 'url' => 'https://img.example.test/SENTINEL-full-1.jpg', 'url_256' => 'https://img.example.test/1-256.jpg', 'url_640' => 'https://img.example.test/1-640.jpg', 'url_1080' => 'https://img.example.test/1-1080.jpg', 'description' => 'SENTINEL-imgdesc', 'date' => '2026-02-01T00:00:00Z', 'tags' => array( 'SENTINEL-tag' ) ),
		),
		'documents'                 => array( array( 'id' => 'SENTINEL-doc', 'url' => 'https://docs.example.test/SENTINEL-doc.pdf' ) ),
		'notes'                     => array( array( 'text' => 'SENTINEL-note' ) ),
		'diet'                      => array( 'notes' => array( array( 'text' => 'SENTINEL-diet' ) ) ),
		'behavior'                  => array( 'notes' => array( array( 'text' => 'SENTINEL-behavior' ) ) ),
		'medical'                   => array( 'appointments' => array( array( 'date' => 'SENTINEL-appt' ) ) ),
		'medical_events'            => array( array( 'type' => 'SENTINEL-medevent', 'notes' => array( array( 'text' => 'SENTINEL-medical-note' ) ) ) ),
	);
	$record = array(
		'id'               => $id,
		'internal_id'      => 'SENTINEL-internal',
		'status'           => $status,
		'adoption_fee'     => array( 'amount' => 150, 'currency' => 'USD' ),
		'needs_foster'     => false,
		'location'         => array( 'foster' => array( 'name' => 'SENTINEL-foster-name', 'email' => 'SENTINEL-foster@example.test', 'phone' => 'SENTINEL-555-0100' ), 'address' => 'SENTINEL-address' ),
		'location_history' => array( array( 'date' => '2026-01-01T00:00:00Z', 'location' => 'SENTINEL-history' ) ),
		'events'           => array( array( 'type' => 'intake', 'date' => '2026-01-01T00:00:00Z', 'intake' => array( 'from' => array( 'person' => array( 'first_name' => 'SENTINEL-surrenderer', 'email' => 'SENTINEL-owner@example.test' ) ) ), 'note' => array( 'text' => 'SENTINEL-event-note' ) ) ),
		'pet'              => $pet,
	);
	foreach ( $over as $key => $value ) {
		if ( 'pet' === $key ) {
			$record['pet'] = array_merge( $record['pet'], $value );
		} else {
			$record[ $key ] = $value;
		}
	}
	return $record;
}

$PET_A = 'a1b2c3d4-0000-4000-8000-000000000001';
$PET_B = 'b2c3d4e5-0000-4000-8000-000000000002';
$PET_C = 'c3d4e5f6-0000-4000-8000-000000000003';
$PET_D = 'd4e5f607-0000-4000-8000-000000000004';
$GLOBALS['PET_A_ID'] = $PET_A;

/* ---- The mapper ----------------------------------------------------------- */

$mapped = Purrfect_Match_Pawlytics_Sync::map_pet( pm_pl_record( $PET_A, 'Fixture <Cat> One' ) );
pm_pl_same(
	array( 'id', 'alt_id', 'name', 'story', 'species', 'breed', 'mixed', 'sex', 'birth', 'images', 'good_with_dogs', 'good_with_cats', 'good_with_children', 'housetrained', 'video', 'fee', 'status', 'needs_foster' ),
	array_keys( $mapped ),
	'the mapper returns exactly the allow-list and nothing else (a new field must be added here deliberately)'
);
pm_pl_same(
	array(
		'id'                 => $PET_A,
		'alt_id'             => 'b1b2c3d4-0000-4000-8000-000000000001',
		'name'               => 'Fixture <Cat> One',
		'story'              => "Fixture story for Fixture <Cat> One.\nSecond line.",
		'species'            => 'cat',
		'breed'              => array( 'Domestic Shorthair' ),
		'mixed'              => true,
		'sex'                => 'female',
		'birth'              => '2024-03-05',
		'images'             => array(
			array( 'url_256' => 'https://img.example.test/1-256.jpg', 'url_640' => 'https://img.example.test/1-640.jpg', 'url_1080' => 'https://img.example.test/1-1080.jpg' ),
			array( 'url_256' => 'https://img.example.test/2-256.jpg', 'url_640' => 'https://img.example.test/2-640.jpg', 'url_1080' => 'https://img.example.test/2-1080.jpg' ),
		),
		'good_with_dogs'     => true,
		'good_with_cats'     => false,
		'good_with_children' => null,
		'housetrained'       => true,
		'video'              => 'https://www.youtube.com/watch?v=fixture',
		'fee'                => array( 'amount' => 150, 'currency' => 'USD' ),
		'status'             => 'adoptable',
		'needs_foster'       => false,
	),
	$mapped,
	'a worked example: text as typed (escaped where shown), sex lower-cased, date only, photos in order with just the three sizes, flags kept as true/false/unknown'
);
pm_pl_true( false === strpos( json_encode( $mapped ), 'SENTINEL' ), 'no sensitive field survives the mapper' );

pm_pl_same( null, Purrfect_Match_Pawlytics_Sync::map_pet( 'not a record' ), 'a non-record maps to nothing' );
pm_pl_same( null, Purrfect_Match_Pawlytics_Sync::map_pet( pm_pl_record( '', 'No id' ) ), 'a record with no id maps to nothing' );
pm_pl_same( null, Purrfect_Match_Pawlytics_Sync::map_pet( pm_pl_record( null, 'No id' ) ), 'nor does one with a null id' );
foreach ( array( 'Male' => 'male', 'FEMALE' => 'female', 'Unknown' => '', 'other' => '', '' => '' ) as $given => $sex ) {
	pm_pl_same( $sex, Purrfect_Match_Pawlytics_Sync::map_pet( pm_pl_record( $PET_A, 'X', 'adoptable', array( 'pet' => array( 'gender' => $given ) ) ) )['sex'], 'gender "' . $given . '" must map to "' . $sex . '"' );
}
$edge = Purrfect_Match_Pawlytics_Sync::map_pet( pm_pl_record( $PET_A, "Name\x07 with\n\tbreaks", 'adoptable', array(
	'adoption_fee' => array( 'amount' => 'free', 'currency' => 'USD' ),
	'needs_foster' => 'yes',
	'pet'          => array(
		'estimated_birth_date' => 'not a date',
		'good_with_dogs'       => 'true',
		'youtube_video_url'    => 'https://youtube.com.evil.example.test/watch?v=x',
		'breed'                => array( 'One', 'Two', 'Three', 'Four', 'Five', 'Six', ' Seven ' ),
		'images'               => array(
			array( 'index' => 1, 'url_256' => 'javascript:alert(1)', 'url_640' => 'ftp://img.example.test/a.jpg', 'url_1080' => '' ),
			array( 'index' => 2, 'url_256' => 'https://img.example.test/ok-256.jpg', 'url_640' => 'javascript:alert(1)', 'url_1080' => null ),
		),
	),
) ) );
pm_pl_same( 'Name with breaks', $edge['name'], 'control characters and line breaks are cleaned from a name' );
pm_pl_same( null, $edge['fee'], 'a fee that isn\'t a whole amount is dropped' );
pm_pl_same( false, $edge['needs_foster'], 'needs-foster is a strict true/false' );
pm_pl_same( '', $edge['birth'], 'an unreadable birth date is dropped' );
pm_pl_same( null, $edge['good_with_dogs'], 'a flag that isn\'t true or false is unknown' );
pm_pl_same( '', $edge['video'], 'a video link must be on YouTube (youtube.com.evil.example.test is not)' );
pm_pl_same( array( 'One', 'Two', 'Three', 'Four', 'Five' ), $edge['breed'], 'at most five breeds' );
pm_pl_same( array( array( 'url_256' => 'https://img.example.test/ok-256.jpg', 'url_640' => '', 'url_1080' => '' ) ), $edge['images'], 'only web (http/https) photo links survive, and a photo with none is dropped' );
foreach ( array( 'https://youtu.be/abc', 'https://m.youtube.com/watch?v=abc', 'https://www.youtube-nocookie.com/embed/abc' ) as $ok_video ) {
	pm_pl_same( $ok_video, Purrfect_Match_Pawlytics_Sync::map_pet( pm_pl_record( $PET_A, 'X', 'adoptable', array( 'pet' => array( 'youtube_video_url' => $ok_video ) ) ) )['video'], $ok_video . ' is a YouTube link' );
}
$many = array();
for ( $i = 1; $i <= 14; $i++ ) {
	$many[] = array( 'index' => $i, 'url_256' => "https://img.example.test/$i-256.jpg" );
}
pm_pl_same( 10, count( Purrfect_Match_Pawlytics_Sync::map_pet( pm_pl_record( $PET_A, 'X', 'adoptable', array( 'pet' => array( 'images' => $many ) ) ) )['images'] ), 'at most ten photos' );
pm_pl_same( null, Purrfect_Match_Pawlytics_Sync::map_pet( pm_pl_record( $PET_A, 'X', 'adoptable', array( 'adoption_fee' => array( 'amount' => '150', 'currency' => 'USD' ) ) ) )['fee'], 'a fee amount that is text, not a whole number, is dropped' );
pm_pl_same( array( array( 'url_256' => 'https://img.example.test/a-256.jpg', 'url_640' => '', 'url_1080' => '' ) ), Purrfect_Match_Pawlytics_Sync::map_pet( pm_pl_record( $PET_A, 'X', 'adoptable', array( 'pet' => array( 'images' => array( array( 'index' => 1, 'url_256' => 'https://img.example.test/a-256.jpg', 'url_640' => 'ftp://img.example.test/b.jpg', 'url_1080' => 'mailto:x@example.test' ) ) ) ) ) )['images'], 'a photo link must be http or https, even where WordPress would allow ftp or mailto' );
pm_pl_same( 200, strlen( Purrfect_Match_Pawlytics_Sync::map_pet( pm_pl_record( $PET_A, str_repeat( 'n', 300 ) ) )['name'] ), 'a name is capped at 200 characters' );
pm_pl_same( 20000, strlen( Purrfect_Match_Pawlytics_Sync::map_pet( pm_pl_record( $PET_A, 'X', 'adoptable', array( 'pet' => array( 'description' => str_repeat( 's', 25000 ) ) ) ) )['story'] ), 'a story is capped at 20000 characters' );

/* ---- The sync -------------------------------------------------------------- */

/**
 * Serve a fake Pawlytics /pets list. $pages: status => list of pages (each a list of records).
 * $fail: "status|page" => array( code, body, headers ) answered instead of that page.
 */
function pm_pl_serve( array $pages, array $fail = array() ) {
	$GLOBALS['pm_wp']['http_calls'] = array();
	$GLOBALS['pm_wp']['http']       = function ( $url ) use ( $pages, $fail ) {
		$parts = wp_parse_url( $url );
		parse_str( isset( $parts['query'] ) ? $parts['query'] : '', $q );
		$status = isset( $q['status'] ) ? $q['status'] : '';
		$page   = isset( $q['cursor'] ) ? (int) substr( $q['cursor'], 1 ) : 0;
		if ( '/rest/pets' !== $parts['path'] ) {
			return array( 'code' => 404, 'body' => '', 'headers' => array() );
		}
		if ( isset( $fail[ $status . '|' . $page ] ) ) {
			$f = $fail[ $status . '|' . $page ];
			return array( 'code' => $f[0], 'body' => isset( $f[1] ) ? $f[1] : '', 'headers' => isset( $f[2] ) ? $f[2] : array() );
		}
		$list = isset( $pages[ $status ] ) ? $pages[ $status ] : array();
		$more = isset( $list[ $page + 1 ] );
		return array(
			'code'    => 200,
			'body'    => json_encode( array( 'data' => isset( $list[ $page ] ) ? $list[ $page ] : array(), 'has_more' => $more, 'next_cursor' => $more ? 'c' . ( $page + 1 ) : null ) ),
			'headers' => array(),
		);
	};
}

function pm_pl_pets() {
	$out = array();
	foreach ( $GLOBALS['pm_wp']['posts'] as $id => $post ) {
		if ( 'pm_pet' === $post['post_type'] ) {
			$out[ $id ] = $post;
		}
	}
	return $out;
}

function pm_pl_post_for( $pawlytics_id ) {
	foreach ( pm_pl_pets() as $id => $post ) {
		if ( get_post_meta( $id, '_pm_pl_id', true ) === $pawlytics_id ) {
			return $id;
		}
	}
	return 0;
}

pm_wp_save_settings( $base + array( 'listing_source' => 'pawlytics', 'pawlytics_key' => $KEY ) );
$GLOBALS['pm_wp']['posts']      = array();
$GLOBALS['pm_wp']['meta']       = array();
$GLOBALS['pm_wp']['transients'] = array();
$GLOBALS['pm_wp']['options'][ Purrfect_Match_Pawlytics_Sync::RESULT_OPTION ] = null;
unset( $GLOBALS['pm_wp']['options'][ Purrfect_Match_Pawlytics_Sync::RESULT_OPTION ] );

$rec_a = pm_pl_record( $PET_A, 'Fixture Cat One' );
$rec_b = pm_pl_record( $PET_B, 'Fixture Cat Two' );
$rec_c = pm_pl_record( $PET_C, 'Fixture Dog Three', 'adoptable', array( 'pet' => array( 'species' => 'dog' ) ) );
$rec_d = pm_pl_record( $PET_D, 'Fixture Cat Four', 'in-foster', array( 'needs_foster' => true ) );
$full  = array( 'adoptable' => array( array( $rec_a, $rec_b ), array( $rec_c ) ), 'in-foster' => array( array( $rec_d ) ) );

// With the source on Petfinder, the sync does nothing.
pm_wp_save_settings( $base + array( 'listing_source' => 'petfinder' ) );
pm_pl_serve( $full );
pm_pl_same( 'wrong_source', Purrfect_Match_Pawlytics_Sync::run()['code'], 'the sync only runs while Pawlytics is the Listing source' );
pm_pl_same( array(), $GLOBALS['pm_wp']['http_calls'], 'and calls nothing' );
pm_wp_save_settings( $base + array( 'listing_source' => 'pawlytics', 'pawlytics_key' => $KEY ) );

// First run: every Pet becomes a post.
pm_pl_serve( $full );
$run = Purrfect_Match_Pawlytics_Sync::run();
pm_pl_same( true, $run['ok'], 'the first sync succeeds' );
pm_pl_same( array( 'created' => 4, 'updated' => 0, 'unchanged' => 0, 'unpublished' => 0 ), array_intersect_key( $run, array_flip( array( 'created', 'updated', 'unchanged', 'unpublished' ) ) ), 'four Pets are created' );
pm_pl_same(
	array(
		'https://api.pawlytics.com/rest/pets?status=adoptable&limit=100',
		'https://api.pawlytics.com/rest/pets?status=adoptable&limit=100&cursor=c1',
		'https://api.pawlytics.com/rest/pets?status=in-foster&limit=100',
	),
	array_column( $GLOBALS['pm_wp']['http_calls'], 0 ),
	'it reads adoptable then in-foster, page by page by cursor'
);
pm_pl_same( 4, count( pm_pl_pets() ), 'one post per Pet (every species: filtering by Animal type belongs to the Widget)' );
$post_a = pm_pl_post_for( $PET_A );
$row_a  = $GLOBALS['pm_wp']['posts'][ $post_a ];
pm_pl_same( 'publish', $row_a['post_status'], 'a synced Pet is published' );
pm_pl_same( 'Fixture Cat One', $row_a['post_title'], 'titled with its name' );
pm_pl_same( "Fixture story for Fixture Cat One.\nSecond line.", $row_a['post_content'], 'with its Story as the content' );
pm_pl_same( 'fixture-cat-one-a1b2c3', $row_a['post_name'], 'and an address of its name plus a short id, so two Pets named alike never collide' );
pm_pl_same( $PET_A, get_post_meta( $post_a, '_pm_pl_id', true ), 'its Pawlytics id is kept in meta' );
pm_pl_same( 'b1b2c3d4-0000-4000-8000-000000000001', get_post_meta( $post_a, '_pm_pl_alt_id', true ), 'and the animal\'s own id, so the change feed matches whichever it uses' );
pm_pl_same( array( 'amount' => 150, 'currency' => 'USD' ), get_post_meta( $post_a, '_pm_pl_fee', true ), 'the fee is kept as it came (no formatting yet)' );
pm_pl_same( '1', get_post_meta( $post_a, '_pm_pl_good_with_dogs', true ), 'flags are stored as 1, 0 or empty (unknown)' );
pm_pl_same( '0', get_post_meta( $post_a, '_pm_pl_good_with_cats', true ), 'including false' );
pm_pl_same( '', get_post_meta( $post_a, '_pm_pl_good_with_children', true ), 'and unknown' );
pm_pl_same( '1', get_post_meta( pm_pl_post_for( $PET_D ), '_pm_pl_needs_foster', true ), 'needs-foster is kept' );

// Nothing sensitive reached anything: posts, meta, options, transients.
$everything = json_encode( array( $GLOBALS['pm_wp']['posts'], $GLOBALS['pm_wp']['meta'], $GLOBALS['pm_wp']['options'], $GLOBALS['pm_wp']['transients'] ) );
pm_pl_true( false === strpos( $everything, 'SENTINEL' ), 'no sensitive Pawlytics field is stored in any post, meta, option or transient' );
pm_pl_true( false !== strpos( $everything, 'Fixture story for' ), '(and the allowed ones are)' );

// Running it again changes nothing.
$before = array( $GLOBALS['pm_wp']['posts'], $GLOBALS['pm_wp']['meta'] );
pm_pl_serve( $full );
$run = Purrfect_Match_Pawlytics_Sync::run();
pm_pl_same( array( 'created' => 0, 'updated' => 0, 'unchanged' => 4, 'unpublished' => 0 ), array_intersect_key( $run, array_flip( array( 'created', 'updated', 'unchanged', 'unpublished' ) ) ), 'a second sync finds everything unchanged' );
pm_pl_same( $before, array( $GLOBALS['pm_wp']['posts'], $GLOBALS['pm_wp']['meta'] ), 'and changes nothing stored' );

// A change in Pawlytics updates the post, but never the address.
$rec_b2 = pm_pl_record( $PET_B, 'Fixture Cat Two Renamed', 'adoptable', array( 'adoption_fee' => array( 'amount' => 175, 'currency' => 'USD' ), 'pet' => array( 'description' => 'A new story.' ) ) );
pm_pl_serve( array( 'adoptable' => array( array( $rec_a, $rec_b2 ), array( $rec_c ) ), 'in-foster' => array( array( $rec_d ) ) ) );
$run  = Purrfect_Match_Pawlytics_Sync::run();
$post_b = pm_pl_post_for( $PET_B );
pm_pl_same( array( 1, 3 ), array( $run['updated'], $run['unchanged'] ), 'one Pet changed, three didn\'t' );
pm_pl_same( array( 'Fixture Cat Two Renamed', 'A new story.', 'fixture-cat-two-b2c3d4' ), array( $GLOBALS['pm_wp']['posts'][ $post_b ]['post_title'], $GLOBALS['pm_wp']['posts'][ $post_b ]['post_content'], $GLOBALS['pm_wp']['posts'][ $post_b ]['post_name'] ), 'its title and Story follow Pawlytics, its web address doesn\'t' );
pm_pl_same( array( 'amount' => 175, 'currency' => 'USD' ), get_post_meta( $post_b, '_pm_pl_fee', true ), 'and its fee' );

// Staff edits to the Story are kept; the title and facts still follow Pawlytics.
$GLOBALS['pm_wp']['posts'][ $post_a ]['post_content'] = 'Staff rewrote this story.';
$rec_a2 = pm_pl_record( $PET_A, 'Fixture Cat One Updated', 'adoptable', array( 'pet' => array( 'description' => 'Pawlytics changed it too.' ) ) );
pm_pl_serve( array( 'adoptable' => array( array( $rec_a2, $rec_b2 ), array( $rec_c ) ), 'in-foster' => array( array( $rec_d ) ) ) );
Purrfect_Match_Pawlytics_Sync::run();
pm_pl_same( 'Staff rewrote this story.', $GLOBALS['pm_wp']['posts'][ $post_a ]['post_content'], 'a Story staff have edited is never overwritten' );
pm_pl_same( 'Fixture Cat One Updated', $GLOBALS['pm_wp']['posts'][ $post_a ]['post_title'], 'but the title still follows Pawlytics' );
$run = Purrfect_Match_Pawlytics_Sync::run();
pm_pl_same( 4, $run['unchanged'], 'and a staff-edited Story doesn\'t make every later sync look like a change' );

// Backslashes survive the round trip through WordPress's slashing, in a new post and in an update.
$rec_bs = pm_pl_record( 'e5f60718-0000-4000-8000-000000000005', 'Back\\slash Cat', 'adoptable', array( 'pet' => array( 'description' => 'C:\\path and \\n literal' ) ) );
pm_pl_serve( array( 'adoptable' => array( array( $rec_a2, $rec_b2, $rec_bs ), array( $rec_c ) ), 'in-foster' => array( array( $rec_d ) ) ) );
Purrfect_Match_Pawlytics_Sync::run();
$post_bs = pm_pl_post_for( 'e5f60718-0000-4000-8000-000000000005' );
pm_pl_same( array( 'Back\\slash Cat', 'C:\\path and \\n literal' ), array( $GLOBALS['pm_wp']['posts'][ $post_bs ]['post_title'], $GLOBALS['pm_wp']['posts'][ $post_bs ]['post_content'] ), 'a name and Story with backslashes are stored as they came' );
pm_pl_same( 4 + 1, Purrfect_Match_Pawlytics_Sync::run()['unchanged'], 'and a second sync still finds them unchanged (the stored copy matches)' );
$rec_bs2 = pm_pl_record( 'e5f60718-0000-4000-8000-000000000005', 'Back\\slash Cat Two', 'adoptable', array( 'pet' => array( 'description' => 'D:\\new' ) ) );
pm_pl_serve( array( 'adoptable' => array( array( $rec_a2, $rec_b2, $rec_bs2 ), array( $rec_c ) ), 'in-foster' => array( array( $rec_d ) ) ) );
Purrfect_Match_Pawlytics_Sync::run();
pm_pl_same( array( 'Back\\slash Cat Two', 'D:\\new' ), array( $GLOBALS['pm_wp']['posts'][ $post_bs ]['post_title'], $GLOBALS['pm_wp']['posts'][ $post_bs ]['post_content'] ), 'an update with backslashes is stored as it came' );
// Drop it again so later counts are the original four.
unset( $GLOBALS['pm_wp']['posts'][ $post_bs ], $GLOBALS['pm_wp']['meta'][ $post_bs ] );
pm_pl_serve( array( 'adoptable' => array( array( $rec_a2, $rec_b2 ), array( $rec_c ) ), 'in-foster' => array( array( $rec_d ) ) ) );

// A Story is escaped where it is stored (the theme prints post content as HTML), and stays stable across syncs.
$rec_xss = pm_pl_record( 'f6071829-0000-4000-8000-000000000006', 'Markup Cat', 'adoptable', array( 'pet' => array( 'description' => 'Loves <3 and <script>alert(1)</script> & naps' ) ) );
$feed_xss = array( 'adoptable' => array( array( $rec_a2, $rec_b2, $rec_xss ), array( $rec_c ) ), 'in-foster' => array( array( $rec_d ) ) );
pm_pl_serve( $feed_xss );
Purrfect_Match_Pawlytics_Sync::run();
$post_xss = pm_pl_post_for( 'f6071829-0000-4000-8000-000000000006' );
pm_pl_same( 'Loves &lt;3 and &lt;script&gt;alert(1)&lt;/script&gt; &amp; naps', $GLOBALS['pm_wp']['posts'][ $post_xss ]['post_content'], 'a Story with markup is stored escaped, never as live HTML' );
pm_pl_same( 5, Purrfect_Match_Pawlytics_Sync::run()['unchanged'], 'and a second sync finds it unchanged' );
// A Pet returned without a name is neither shown nor unpublished as gone.
$rec_xss_noname = pm_pl_record( 'f6071829-0000-4000-8000-000000000006', '' );
pm_pl_serve( array( 'adoptable' => array( array( $rec_a2, $rec_b2, $rec_xss_noname ), array( $rec_c ) ), 'in-foster' => array( array( $rec_d ) ) ) );
$run = Purrfect_Match_Pawlytics_Sync::run();
pm_pl_same( array( 0, 'publish', 'Markup Cat' ), array( $run['unpublished'], $GLOBALS['pm_wp']['posts'][ $post_xss ]['post_status'], $GLOBALS['pm_wp']['posts'][ $post_xss ]['post_title'] ), 'a Pet Pawlytics returned without a name is left as it is, not unpublished as gone' );
unset( $GLOBALS['pm_wp']['posts'][ $post_xss ], $GLOBALS['pm_wp']['meta'][ $post_xss ] );
pm_pl_serve( array( 'adoptable' => array( array( $rec_a2, $rec_b2 ), array( $rec_c ) ), 'in-foster' => array( array( $rec_d ) ) ) );

// A staff-trashed page stays trashed; a staff draft stays a draft.
$post_c = pm_pl_post_for( $PET_C );
$post_d = pm_pl_post_for( $PET_D );
$GLOBALS['pm_wp']['posts'][ $post_c ]['post_status'] = 'trash';
$GLOBALS['pm_wp']['posts'][ $post_d ]['post_status'] = 'draft';
Purrfect_Match_Pawlytics_Sync::run();
pm_pl_same( array( 'trash', 'draft' ), array( $GLOBALS['pm_wp']['posts'][ $post_c ]['post_status'], $GLOBALS['pm_wp']['posts'][ $post_d ]['post_status'] ), 'a page staff trashed or drafted is left as they set it');
$GLOBALS['pm_wp']['posts'][ $post_c ]['post_status'] = 'publish';
$GLOBALS['pm_wp']['posts'][ $post_d ]['post_status'] = 'publish';

// A Pet staff drafted that also drops out of Pawlytics is not marked as removed by the sync (so it never self-publishes later).
$post_b_row = $GLOBALS['pm_wp']['posts'][ $post_b ]['post_status'];
$GLOBALS['pm_wp']['posts'][ $post_b ]['post_status'] = 'draft';
pm_pl_serve( array( 'adoptable' => array( array( $rec_a2 ), array( $rec_c ) ), 'in-foster' => array( array( $rec_d ) ) ) );
$run = Purrfect_Match_Pawlytics_Sync::run();
pm_pl_same( array( 0, '' ), array( $run['unpublished'], get_post_meta( $post_b, '_pm_pl_unpublished', true ) ), 'a staff draft that is also gone from Pawlytics is not counted or marked' );
pm_pl_serve( array( 'adoptable' => array( array( $rec_a2, $rec_b2 ), array( $rec_c ) ), 'in-foster' => array( array( $rec_d ) ) ) );
Purrfect_Match_Pawlytics_Sync::run();
pm_pl_same( 'draft', $GLOBALS['pm_wp']['posts'][ $post_b ]['post_status'], 'and when it returns it is still the staff draft' );
$GLOBALS['pm_wp']['posts'][ $post_b ]['post_status'] = $post_b_row;

// A Pet no longer returned is unpublished (never deleted), and comes back when it returns.
pm_pl_serve( array( 'adoptable' => array( array( $rec_a2, $rec_b2 ) ), 'in-foster' => array( array( $rec_d ) ) ) );
$run = Purrfect_Match_Pawlytics_Sync::run();
pm_pl_same( 1, $run['unpublished'], 'a Pet missing from a complete read is unpublished' );
pm_pl_same( array( 'draft', 'removed' ), array( $GLOBALS['pm_wp']['posts'][ $post_c ]['post_status'], get_post_meta( $post_c, '_pm_pl_unpublished', true ) ), 'to a draft, marked as removed by the sync, not deleted' );
pm_pl_same( 4, count( pm_pl_pets() ), 'every post is still there' );
pm_pl_serve( $full );
$run = Purrfect_Match_Pawlytics_Sync::run();
pm_pl_same( array( 'publish', '' ), array( $GLOBALS['pm_wp']['posts'][ $post_c ]['post_status'], get_post_meta( $post_c, '_pm_pl_unpublished', true ) ), 'when it returns it is published again and the mark goes' );

// An incomplete read changes nothing: no Pet may be unpublished or updated on partial data.
$snapshot = array( $GLOBALS['pm_wp']['posts'], $GLOBALS['pm_wp']['meta'] );
$partial  = array( 'adoptable' => array( array( $rec_a2 ) ), 'in-foster' => array( array( $rec_d ) ) ); // B and C missing…
foreach ( array(
	'a rate limit on the second status'  => array( 'in-foster|0' => array( 429, 'SENTINEL-BODY', array( 'Retry-After' => '45' ) ) ),
	'a server error on a later page'     => array( 'adoptable|1' => array( 500, 'SENTINEL-BODY' ) ),
	'a rejected key'                     => array( 'adoptable|0' => array( 401, 'SENTINEL-BODY' ) ),
	'API access off'                     => array( 'adoptable|0' => array( 403, 'SENTINEL-BODY' ) ),
	'an unreadable answer'               => array( 'adoptable|0' => array( 200, 'not json SENTINEL-BODY' ) ),
) as $case => $fail ) {
	$pages = $partial;
	$pages['adoptable'][] = array( $rec_b2 ); // …so that a later page exists to fail.
	pm_pl_serve( $pages, $fail );
	$run = Purrfect_Match_Pawlytics_Sync::run();
	pm_pl_same( false, $run['ok'], $case . ' fails the sync' );
	pm_pl_same( $snapshot, array( $GLOBALS['pm_wp']['posts'], $GLOBALS['pm_wp']['meta'] ), $case . ' leaves every post and meta untouched' );
}
pm_pl_same( 45, ( function () use ( $partial, $rec_b2 ) {
	$pages                = $partial;
	$pages['adoptable'][] = array( $rec_b2 );
	pm_pl_serve( $pages, array( 'in-foster|0' => array( 429, '', array( 'Retry-After' => '45' ) ) ) );
	return Purrfect_Match_Pawlytics_Sync::run()['retry_after'];
} )(), 'a 429 reports Retry-After' );
pm_pl_same( 'rate_limited', get_option( Purrfect_Match_Pawlytics_Sync::RESULT_OPTION )['code'], 'and the last result records the code' );
pm_pl_true( false === strpos( json_encode( get_option( Purrfect_Match_Pawlytics_Sync::RESULT_OPTION ) ), 'SENTINEL' ), 'never the response body' );

// A cursor that never ends is cut off.
$GLOBALS['pm_wp']['http_calls'] = array();
$GLOBALS['pm_wp']['http']       = function () {
	return array( 'code' => 200, 'body' => json_encode( array( 'data' => array(), 'has_more' => true, 'next_cursor' => 'c1' ) ), 'headers' => array() );
};
$run = Purrfect_Match_Pawlytics_Sync::run();
pm_pl_same( false, $run['ok'], 'an endless cursor fails the sync' );
pm_pl_true( count( $GLOBALS['pm_wp']['http_calls'] ) <= 101, 'after a bounded number of requests' );
pm_pl_same( $snapshot, array( $GLOBALS['pm_wp']['posts'], $GLOBALS['pm_wp']['meta'] ), 'leaving everything untouched' );

// A missing key makes no request; a running sync blocks another.
$GLOBALS['pm_wp']['http_calls'] = array();
pm_wp_save_settings( $base + array( 'listing_source' => 'pawlytics', 'pawlytics_key_clear' => '1' ) );
pm_pl_same( 'no_key', Purrfect_Match_Pawlytics_Sync::run()['code'], 'with no key the sync says so' );
pm_pl_same( array(), $GLOBALS['pm_wp']['http_calls'], 'without calling Pawlytics' );
pm_wp_save_settings( $base + array( 'listing_source' => 'pawlytics', 'pawlytics_key' => $KEY ) );
$GLOBALS['pm_wp']['transients'][ Purrfect_Match_Pawlytics_Sync::LOCK ] = time();
pm_pl_serve( $full );
pm_pl_same( 'busy', Purrfect_Match_Pawlytics_Sync::run()['code'], 'while another sync is running, a second does nothing' );
pm_pl_same( array(), $GLOBALS['pm_wp']['http_calls'], 'and calls nothing' );
unset( $GLOBALS['pm_wp']['transients'][ Purrfect_Match_Pawlytics_Sync::LOCK ] );
Purrfect_Match_Pawlytics_Sync::run();
pm_pl_true( ! isset( $GLOBALS['pm_wp']['transients'][ Purrfect_Match_Pawlytics_Sync::LOCK ] ), 'the lock is released after a sync' );
pm_pl_serve( $full, array( 'adoptable|0' => array( 500 ) ) );
Purrfect_Match_Pawlytics_Sync::run();
pm_pl_true( ! isset( $GLOBALS['pm_wp']['transients'][ Purrfect_Match_Pawlytics_Sync::LOCK ] ), 'and after a failed one' );

// The last result is kept for the settings page.
pm_pl_serve( $full );
$run = Purrfect_Match_Pawlytics_Sync::run();
$kept = get_option( Purrfect_Match_Pawlytics_Sync::RESULT_OPTION );
pm_pl_true( true === $kept['ok'] && 'ok' === $kept['code'] && $kept['time'] >= time() - 5 && 4 === $kept['unchanged'], 'the last result (time, code, counts) is saved' );

/* ---- The Pet post type ------------------------------------------------------ */

$GLOBALS['pm_wp']['post_types'] = array();
pm_wp_save_settings( $base + array( 'listing_source' => 'petfinder' ) );
( new Purrfect_Match_Pawlytics_Sync() )->register_post_type();
pm_pl_same( array(), $GLOBALS['pm_wp']['post_types'], 'with Petfinder as the source, no Pet post type exists (nothing changes on the site)' );
pm_wp_save_settings( $base + array( 'listing_source' => 'pawlytics', 'pawlytics_key' => $KEY ) );
( new Purrfect_Match_Pawlytics_Sync() )->register_post_type();
$type = $GLOBALS['pm_wp']['post_types']['pm_pet'];
pm_pl_true( true === $type['public'] && true === $type['show_ui'] && false === $type['has_archive'], 'Pet pages are public and editable by staff, with no archive page' );
pm_pl_same( array( 'slug' => 'pets', 'with_front' => false ), $type['rewrite'], 'at the default address base "pets"' );
pm_pl_same( array( 'title', 'editor', 'excerpt' ), $type['supports'], 'staff can edit the title, Story and summary' );
$GLOBALS['pm_wp']['post_types'] = array();
pm_wp_save_settings( $base + array( 'listing_source' => 'pawlytics', 'pet_page_base' => 'Meet Us!' ) );
( new Purrfect_Match_Pawlytics_Sync() )->register_post_type();
pm_pl_same( 'meet-us', $GLOBALS['pm_wp']['post_types']['pm_pet']['rewrite']['slug'], 'the address base is a setting' );
pm_pl_same( 'pets', $settings->sanitize( array() )['pet_page_base'], 'which defaults to "pets"' );
foreach ( array( 'Meet Us!' => 'meet-us', '' => 'pets', '!!!' => 'pets', 'Our/Cats' => 'our-cats', 'adopt-a-pet' => 'adopt-a-pet' ) as $given => $expected ) {
	pm_pl_same( $expected, $settings->sanitize( array( 'pet_page_base' => $given ) )['pet_page_base'], 'address base "' . $given . '" must save as "' . $expected . '"' );
}

// Rewrite rules are flushed when the source or base changes, and only then.
$GLOBALS['pm_wp']['rewrite_flushes'] = 0;
unset( $GLOBALS['pm_wp']['options'][ Purrfect_Match_Pawlytics_Sync::FLUSHED_OPTION ] );
pm_wp_save_settings( $base + array( 'listing_source' => 'petfinder' ) );
( new Purrfect_Match_Pawlytics_Sync() )->maybe_flush_rewrites();
pm_pl_same( 0, $GLOBALS['pm_wp']['rewrite_flushes'], 'a site that never used Pawlytics is never flushed' );
$GLOBALS['pm_wp']['rewrite_flushes'] = 0;
unset( $GLOBALS['pm_wp']['options'][ Purrfect_Match_Pawlytics_Sync::FLUSHED_OPTION ] );
pm_wp_save_settings( $base + array( 'listing_source' => 'pawlytics', 'pawlytics_key' => $KEY ) );
$sync_obj = new Purrfect_Match_Pawlytics_Sync();
$sync_obj->maybe_flush_rewrites();
$sync_obj->maybe_flush_rewrites();
pm_pl_same( 1, $GLOBALS['pm_wp']['rewrite_flushes'], 'pages are made reachable once, not on every request' );
pm_wp_save_settings( $base + array( 'listing_source' => 'pawlytics', 'pet_page_base' => 'meet-us' ) );
$sync_obj->maybe_flush_rewrites();
pm_pl_same( 2, $GLOBALS['pm_wp']['rewrite_flushes'], 'and again when the address base changes' );
pm_wp_save_settings( $base + array( 'listing_source' => 'petfinder' ) );
$sync_obj->maybe_flush_rewrites();
pm_pl_same( 3, $GLOBALS['pm_wp']['rewrite_flushes'], 'and when the source is switched away' );
$sync_obj->maybe_flush_rewrites();
pm_pl_same( 3, $GLOBALS['pm_wp']['rewrite_flushes'], 'but not again' );
pm_wp_save_settings( $base + array( 'listing_source' => 'pawlytics', 'pawlytics_key' => $KEY ) );

/* ---- Sync now: the request and the settings line ----------------------------- */

$sync_nonce = 'nonce:pm_pawlytics_sync';
$GLOBALS['pm_wp']['caps'] = array();
$denied = Purrfect_Match_Pawlytics_Sync::sync_request( array( '_wpnonce' => $sync_nonce ) );
pm_pl_true( $denied instanceof WP_Error && 403 === $denied->data['status'], 'without the capability nothing is synced' );
$GLOBALS['pm_wp']['caps'] = array( 'manage_options' );
foreach ( array( '', 'stale', 'nonce:pm_pawlytics_test' ) as $bad ) {
	$refused = Purrfect_Match_Pawlytics_Sync::sync_request( array( '_wpnonce' => $bad ) );
	pm_pl_true( $refused instanceof WP_Error && 403 === $refused->data['status'], 'sync nonce "' . $bad . '" is refused' );
}
pm_pl_serve( $full );
$GLOBALS['pm_wp']['redirects'] = array();
$_GET = array( '_wpnonce' => $sync_nonce );
try {
	( new Purrfect_Match_Pawlytics_Sync() )->handle();
	pm_pl_fail( 'the sync handler must redirect back to the settings page' );
} catch ( RuntimeException $e ) {
	pm_pl_same( 'redirect', $e->getMessage(), 'the sync handler redirects' );
}
$_GET = array();
pm_pl_true( 1 === count( $GLOBALS['pm_wp']['redirects'] ) && false !== strpos( $GLOBALS['pm_wp']['redirects'][0], 'page=' . Purrfect_Match_Settings::PAGE ), 'back to the settings page' );
pm_pl_true( isset( $GLOBALS['pm_wp']['hooks']['admin_post_pm_pawlytics_sync'] ), 'the Sync now action is registered' );

ob_start();
$settings->render_field( array( 'key' => 'pawlytics_key', 'type' => 'secret', 'desc' => '' ) );
$field = ob_get_clean();
pm_pl_true( 1 === preg_match( '#href="[^"]*action=pm_pawlytics_sync[^"]*_wpnonce=nonce%3Apm_pawlytics_sync"[^>]*>Sync now#', $field ), 'with a key and Pawlytics chosen, the field offers Sync now with a nonce' );
pm_pl_true( 1 === preg_match( '/Last synced[^<]*: 0 added, 0 updated, 4 unchanged, 0 unpublished/', $field ), 'and shows the last sync: when, and what changed' );
update_option( Purrfect_Match_Pawlytics_Sync::RESULT_OPTION, array( 'ok' => false, 'code' => 'rate_limited', 'time' => time(), 'created' => 0, 'updated' => 0, 'unchanged' => 0, 'unpublished' => 0, 'message' => '<b>Busy</b> & slow' ) );
ob_start();
$settings->render_field( array( 'key' => 'pawlytics_key', 'type' => 'secret', 'desc' => '' ) );
$field = ob_get_clean();
pm_pl_true( false !== strpos( $field, '&lt;b&gt;Busy&lt;/b&gt; &amp; slow' ) && false === strpos( $field, '<b>Busy</b>' ), 'a failed sync shows its message, escaped' );
pm_wp_save_settings( $base + array( 'listing_source' => 'petfinder', 'pawlytics_key' => $KEY ) );
ob_start();
$settings->render_field( array( 'key' => 'pawlytics_key', 'type' => 'secret', 'desc' => '' ) );
$field = ob_get_clean();
pm_pl_true( false === strpos( $field, 'Sync now' ), 'with Petfinder chosen there is no Sync now' );

/* ---- Ticket 03: the Widget is served from Pet posts ---------------------------- */

// Petfinder: the Widget is byte-identical with or without synced Pet posts around.
pm_wp_save_settings( $base + array( 'listing_source' => 'petfinder', 'pawlytics_key' => $KEY ) );
list( $html_pf, $config_pf ) = pm_pl_render();
pm_pl_same( pm_pl_output( $baseline_html ), pm_pl_output( $html_pf ), 'on Petfinder, synced Pet posts change nothing in the Widget HTML' );
pm_pl_true( ! isset( $config_pf['pets'] ) && ! isset( $config_pf['source'] ), 'and the config carries no Pet data and no source' );
pm_pl_true( false === strpos( $html_pf, 'data-pm-index' ), 'nor any Pet links' );

// Pawlytics: the server prints the Cards' data; Petfinder is not in the picture.
$GLOBALS['pm_wp']['posts'][ pm_pl_post_for( $PET_C ) ]['post_status'] = 'publish';
pm_pl_serve( $full );
Purrfect_Match_Pawlytics_Sync::run();
pm_wp_save_settings( $base + array( 'listing_source' => 'pawlytics', 'pawlytics_key' => $KEY, 'type' => 'cat' ) );
list( $html_pl, $config_pl ) = pm_pl_render();
pm_pl_same( 'pawlytics', $config_pl['source'], 'with Pawlytics, the config names the source' );
$by_name = array();
foreach ( $config_pl['pets'] as $card ) {
	$by_name[ $card['name'] ] = $card;
}
pm_pl_same( array( 'Fixture Cat Four', 'Fixture Cat One', 'Fixture Cat Two' ), ( function () use ( $by_name ) {
	$names = array_keys( $by_name );
	sort( $names );
	return $names;
} )(), 'the Animal type setting (cat) lists the cats and leaves the dog out' );
$cat_a = $by_name['Fixture Cat One'];
pm_pl_same( array( $PET_A, true, 'https://img.example.test/1-640.jpg', 'female', 'Domestic Shorthair Mix', 'https://example.test/pets/fixture-cat-one-a1b2c3/' ), array( $cat_a['id'], $cat_a['internal'], $cat_a['photo'], $cat_a['sex'], $cat_a['breed'], $cat_a['url'] ), 'a Card carries its id, the first photo, sex, breed and the Pet page link, marked as a page on this site' );
pm_pl_true( 'Staff rewrote this story.' === $cat_a['bio'] && false === strpos( $cat_a['bio'], '<' ), 'its bio is the Story as plain text' );
pm_pl_true( false === strpos( $html_pl . json_encode( $config_pl ), 'SENTINEL' ) && false === strpos( $html_pl, 'ABCDEF' ), 'no sensitive field and not the key reach the page' );
pm_pl_true( false === strpos( json_encode( $config_pl ), 'api.pawlytics.com' ), 'and the Pawlytics address is not in the page either' );
pm_pl_same( '', $config_pl['petfinderMemberUrl'], 'the Petfinder member link is not offered on a Pawlytics site' );
pm_pl_same( 3, preg_match_all( '#<li><a href="https://example\.test/pets/[a-z0-9-]+/">Fixture Cat#', $html_pl ), 'every Pet page is linked in plain HTML, no script needed' );
pm_pl_true( false !== strpos( $html_pl, 'data-pm-index' ), 'in a list the script hides once it has painted the Cards' );

// The plain links cover every Pet page, whatever the Animal type; adopted Pets are links but not Cards.
pm_wp_save_settings( $base + array( 'listing_source' => 'pawlytics', 'pawlytics_key' => $KEY, 'type' => 'dog' ) );
list( $html_dogs, $config_dogs ) = pm_pl_render();
pm_pl_true( 1 === preg_match( '#<li><a href="[^"]*fixture-cat-one-a1b2c3/">#', $html_dogs ) && 1 === preg_match( '#<li><a href="[^"]*fixture-dog-three-c3d4e5/">#', $html_dogs ), 'with the Animal type set to dogs, the plain links still reach every Pet page' );
pm_pl_true( false !== strpos( $html_dogs, 'Every pet is listed above.' ), 'and the no-script note says so' );
pm_wp_save_settings( $base + array( 'listing_source' => 'pawlytics', 'pawlytics_key' => $KEY, 'type' => 'cat' ) );
update_post_meta( pm_pl_post_for( $PET_B ), '_pm_pl_status', 'adopted' );
list( $html_ad, $config_ad ) = pm_pl_render();
pm_pl_true( ! in_array( 'Fixture Cat Two', array_column( $config_ad['pets'], 'name' ), true ) && 1 === preg_match( '#<li><a href="[^"]*fixture-cat-two-b2c3d4/">#', $html_ad ), 'an adopted Pet is not a Card, but its page is still linked' );
update_post_meta( pm_pl_post_for( $PET_B ), '_pm_pl_status', 'adoptable' );

// Staff may put HTML in a Story and markup in a name: Cards get plain text, the link list is escaped.
$post_a_row = $GLOBALS['pm_wp']['posts'][ pm_pl_post_for( $PET_A ) ];
$GLOBALS['pm_wp']['posts'][ pm_pl_post_for( $PET_A ) ]['post_content'] = '<p>Hello <b>there</b> &amp; welcome<script>alert(1)</script></p>';
$GLOBALS['pm_wp']['posts'][ pm_pl_post_for( $PET_A ) ]['post_title']   = 'Odd <i>Name</i> & Co';
list( $html_x, $config_x ) = pm_pl_render();
$odd = array_values( array_filter( $config_x['pets'], function ( $c ) { return $c['id'] === $GLOBALS['PET_A_ID']; } ) );
pm_pl_same( 'Hello there & welcome', $odd[0]['bio'], 'a Story with HTML becomes plain text on the Card' );
pm_pl_true( false !== strpos( $html_x, '>Odd &lt;i&gt;Name&lt;/i&gt; &amp; Co</a>' ) && false === strpos( $html_x, '<i>Name</i>' ), 'a name with markup is escaped in the plain Pet links' );
$GLOBALS['pm_wp']['posts'][ pm_pl_post_for( $PET_A ) ] = $post_a_row;

// Dogs when asked; drafts and trash never show.
pm_wp_save_settings( $base + array( 'listing_source' => 'pawlytics', 'pawlytics_key' => $KEY, 'type' => 'dog' ) );
list( , $config_dog ) = pm_pl_render();
pm_pl_same( array( 'Fixture Dog Three' ), array_column( $config_dog['pets'], 'name' ), 'the Animal type setting can choose dogs' );
$post_a_now = pm_pl_post_for( $PET_A );
pm_wp_save_settings( $base + array( 'listing_source' => 'pawlytics', 'pawlytics_key' => $KEY, 'type' => 'cat' ) );
foreach ( array( 'draft', 'trash' ) as $hidden ) {
	$GLOBALS['pm_wp']['posts'][ $post_a_now ]['post_status'] = $hidden;
	list( $html_h, $config_h ) = pm_pl_render();
	pm_pl_true( ! in_array( 'Fixture Cat One', array_column( $config_h['pets'], 'name' ), true ) && false === strpos( $html_h, 'fixture-cat-one-a1b2c3' ), 'a ' . $hidden . ' Pet is in neither the Cards nor the plain links' );
}
$GLOBALS['pm_wp']['posts'][ $post_a_now ]['post_status'] = 'publish';

// No Pets yet: nothing to list, and no empty link list.
$saved_posts = $GLOBALS['pm_wp']['posts'];
$saved_meta  = $GLOBALS['pm_wp']['meta'];
$GLOBALS['pm_wp']['posts'] = array();
list( $html_none, $config_none ) = pm_pl_render();
pm_pl_same( array( array(), false ), array( $config_none['pets'], false !== strpos( $html_none, 'data-pm-index' ) ), 'with no Pets synced the Widget has an empty list and no link list' );
$GLOBALS['pm_wp']['posts'] = $saved_posts;
$GLOBALS['pm_wp']['meta']  = $saved_meta;

// The Pet page panel.
$GLOBALS['pm_wp']['query'] = array( 'singular' => '', 'id' => 0, 'loop' => false );
$hooks = new Purrfect_Match_Pet_Pages();
pm_pl_same( '<p>x</p>', $hooks->add_details( '<p>x</p>' ), 'outside a Pet page the content is untouched' );
pm_pl_true( isset( $GLOBALS['pm_wp']['hooks']['the_content'] ), 'the details panel is registered on the_content' );
$GLOBALS['pm_wp']['query'] = array( 'singular' => 'post', 'id' => $post_a_now, 'loop' => true );
pm_pl_same( '<p>x</p>', $hooks->add_details( '<p>x</p>' ), 'nor on another kind of page' );
$GLOBALS['pm_wp']['query'] = array( 'singular' => 'pm_pet', 'id' => $post_a_now, 'loop' => false );
pm_pl_same( '<p>x</p>', $hooks->add_details( '<p>x</p>' ), 'nor outside the main loop (excerpts, widgets)' );
$GLOBALS['pm_wp']['query'] = array( 'singular' => 'pm_pet', 'id' => $post_a_now, 'loop' => true );
$page = $hooks->add_details( '<p>x</p>' );
pm_pl_true( 0 === strpos( $page, '<p>x</p>' ), 'on a Pet page the Story stays first' );
pm_pl_true( 1 === preg_match( '#<dt>Sex</dt><dd>Female</dd>#', $page ) && 1 === preg_match( '#<dt>Good with dogs</dt><dd>Yes</dd>#', $page ) && 1 === preg_match( '#<dt>Good with cats</dt><dd>No</dd>#', $page ) && 1 === preg_match( '#<dt>House-trained</dt><dd>Yes</dd>#', $page ), 'the panel shows sex and the flags that are known' );
pm_pl_true( false === strpos( $page, 'children' ), 'and leaves out a flag Pawlytics doesn\'t know' );
pm_pl_true( false === strpos( $page, 'Adoption pending' ) && false === strpos( $page, 'Apply to adopt' ), 'with no pending Application and no hosted form, neither a badge nor Apply' );
update_option( Purrfect_Match_Applications::PENDING_OPTION, array( $PET_A ) );
pm_pl_true( false !== strpos( $hooks->add_details( '' ), 'Adoption pending' ), 'an approved Application shows the Adoption pending badge' );
update_option( Purrfect_Match_Applications::PENDING_OPTION, array() );
pm_wp_save_settings( $base + array( 'listing_source' => 'pawlytics', 'pawlytics_key' => $KEY, 'applications' => 1, 'adoption_form_mode' => 'link', 'adoption_form_url' => 'https://forms.example.test/adopt' ) );
pm_pl_true( 1 === preg_match( '#href="https://forms\.example\.test/adopt\?pet=Fixture(\+|%20)Cat(\+|%20)One&(amp;|\#038;)?pet_id=' . $PET_A . '"[^>]*>Apply to adopt#', $hooks->add_details( '' ) ), 'in hosted-form mode the panel offers Apply, naming the Pet' );
update_option( Purrfect_Match_Applications::PENDING_OPTION, array( $PET_A ) );
pm_wp_save_settings( $base + array( 'listing_source' => 'pawlytics', 'pawlytics_key' => $KEY, 'applications' => 1, 'adoption_form_mode' => 'link', 'pending_locked' => 1, 'adoption_form_url' => 'https://forms.example.test/adopt' ) );
pm_pl_true( false === strpos( $hooks->add_details( '' ), 'Apply to adopt' ) && false !== strpos( $hooks->add_details( '' ), 'Adoption pending' ), 'a Pet held by an approved Application shows the badge and no Apply, as on its Card' );
pm_wp_save_settings( $base + array( 'listing_source' => 'pawlytics', 'pawlytics_key' => $KEY, 'applications' => 1, 'adoption_form_mode' => 'link', 'adoption_form_url' => 'https://forms.example.test/adopt' ) );
pm_pl_true( false !== strpos( $hooks->add_details( '' ), 'Apply to adopt' ), 'unless the site lets pending Pets still be applied for' );
update_option( Purrfect_Match_Applications::PENDING_OPTION, array() );
pm_wp_save_settings( $base + array( 'listing_source' => 'pawlytics', 'pawlytics_key' => $KEY, 'applications' => 1, 'adoption_form_mode' => 'off', 'adoption_form_url' => 'https://forms.example.test/adopt' ) );
pm_pl_true( false === strpos( $hooks->add_details( '' ), 'Apply to adopt' ), 'with the form Off there is no Apply' );
pm_wp_save_settings( $base + array( 'listing_source' => 'pawlytics', 'pawlytics_key' => $KEY, 'adoption_form_url' => 'https://forms.example.test/adopt' ) );
pm_pl_true( false !== strpos( $hooks->add_details( '' ), 'Apply to adopt' ), 'with Applications off, a configured hosted form still gets its Apply link, as on Cards' );
pm_wp_save_settings( $base + array( 'listing_source' => 'pawlytics', 'pawlytics_key' => $KEY ) );
$GLOBALS['pm_wp']['query'] = array();

// Applications link a Pet to its page.
pm_pl_same( 'https://example.test/pets/fixture-cat-one-a1b2c3/', Purrfect_Match_Pet_Pages::url_for( $PET_A ), 'a Pet id resolves to its Pet page' );
pm_pl_same( '', Purrfect_Match_Pet_Pages::url_for( 'unknown-id' ), 'an unknown id has no page' );

/* ---- The wp-config constant overrides the option ---------------------------- */

define( 'PURRFECT_MATCH_PAWLYTICS_KEY', 'const_key_ZZZZ9999' );
pm_wp_save_settings( $base + array( 'listing_source' => 'pawlytics', 'pawlytics_key' => $KEY ) );
pm_pl_same( 'const_key_ZZZZ9999', Purrfect_Match_Pawlytics::key(), 'a wp-config constant overrides the saved key' );
pm_pl_same( 'constant', Purrfect_Match_Pawlytics::key_source(), 'and is reported as the source' );
pm_pl_respond( 200, json_encode( array( 'name' => 'Example Rescue' ) ) );
Purrfect_Match_Pawlytics::test_connection();
pm_pl_same( 'Bearer const_key_ZZZZ9999', $GLOBALS['pm_wp']['http_calls'][0][1]['headers']['Authorization'], 'Test connection uses the constant' );
ob_start();
$settings->render_field( array( 'key' => 'pawlytics_key', 'type' => 'secret', 'desc' => '' ) );
$const_field = ob_get_clean();
pm_pl_true( false === strpos( $const_field, 'type="password"' ) && false === strpos( $const_field, 'ZZZZ9999' ) && false !== strpos( $const_field, 'wp-config' ), 'with the constant set the field is a note, with no input and no key' );

echo "PAWLYTICS VERIFICATION PASSED\n";
