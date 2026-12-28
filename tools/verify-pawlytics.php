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

require __DIR__ . '/report.php';
require __DIR__ . '/wp-stubs.php';
require dirname( __DIR__ ) . '/purrfect-match.php';

function pm_pl_fail( $message ) {
	pm_report_failure( 'PAWLYTICS', $message );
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
	array( 'id', 'alt_id', 'name', 'story', 'species', 'breed', 'mixed', 'sex', 'birth', 'images', 'good_with_dogs', 'good_with_cats', 'good_with_children', 'housetrained', 'video', 'fee', 'status', 'needs_foster', 'since', 'adopted_on' ),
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
		'since'              => '2026-01-01',
		'adopted_on'         => '',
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
function pm_pl_serve( array $pages, array $fail = array(), array $feed = array() ) {
	$GLOBALS['pm_wp']['http_calls'] = array();
	$GLOBALS['pm_wp']['http']       = function ( $url ) use ( $pages, $fail, $feed ) {
		$parts = wp_parse_url( $url );
		parse_str( isset( $parts['query'] ) ? $parts['query'] : '', $q );
		// The organization: $feed['org'] = array( code, body ).
		if ( '/rest/organization' === $parts['path'] && isset( $feed['org'] ) ) {
			return array( 'code' => $feed['org'][0], 'body' => $feed['org'][1], 'headers' => array() );
		}
		// The change feed: no cursor gives the starting cursor; "f<n>" reads page n of $feed['pages'].
		if ( '/rest/changes' === $parts['path'] ) {
			$n   = isset( $q['cursor'] ) ? (int) substr( $q['cursor'], 1 ) : -1;
			$key = 'changes|' . ( $n < 0 ? 'start' : $n );
			if ( isset( $fail[ $key ] ) ) {
				return array( 'code' => $fail[ $key ][0], 'body' => isset( $fail[ $key ][1] ) ? $fail[ $key ][1] : '', 'headers' => isset( $fail[ $key ][2] ) ? $fail[ $key ][2] : array() );
			}
			if ( ! isset( $feed['pages'] ) ) {
				return array( 'code' => 404, 'body' => '', 'headers' => array() );
			}
			if ( $n < 0 ) {
				return array( 'code' => 200, 'body' => json_encode( array( 'data' => array(), 'has_more' => false, 'next_cursor' => 'f0' ) ), 'headers' => array() );
			}
			$items = isset( $feed['pages'][ $n ] ) ? $feed['pages'][ $n ] : array();
			return array( 'code' => 200, 'body' => json_encode( array( 'data' => $items, 'has_more' => isset( $feed['pages'][ $n + 1 ] ), 'next_cursor' => 'f' . ( $n + 1 ) ) ), 'headers' => array() );
		}
		if ( 0 === strpos( $parts['path'], '/rest/pets/' ) ) {
			$id = rawurldecode( substr( $parts['path'], strlen( '/rest/pets/' ) ) );
			if ( isset( $fail[ 'pet:' . $id ] ) ) {
				return array( 'code' => $fail[ 'pet:' . $id ][0], 'body' => '', 'headers' => isset( $fail[ 'pet:' . $id ][2] ) ? $fail[ 'pet:' . $id ][2] : array() );
			}
			if ( isset( $feed['pets'][ $id ] ) ) {
				return array( 'code' => 200, 'body' => json_encode( $feed['pets'][ $id ] ), 'headers' => array() );
			}
			return array( 'code' => 404, 'body' => '', 'headers' => array() );
		}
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
		'https://api.pawlytics.com/rest/changes',
		'https://api.pawlytics.com/rest/pets?status=adoptable&limit=100',
		'https://api.pawlytics.com/rest/pets?status=adoptable&limit=100&cursor=c1',
		'https://api.pawlytics.com/rest/pets?status=in-foster&limit=100',
		'https://api.pawlytics.com/rest/organization',
	),
	array_column( $GLOBALS['pm_wp']['http_calls'], 0 ),
	'it takes the change feed\'s starting cursor first, then reads adoptable then in-foster, page by page by cursor, then the organization\'s details'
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
	unset( $GLOBALS['pm_wp']['options'][ Purrfect_Match_Pawlytics_Sync::RETRY_OPTION ] );
	$pages = $partial;
	$pages['adoptable'][] = array( $rec_b2 ); // …so that a later page exists to fail.
	pm_pl_serve( $pages, $fail );
	$run = Purrfect_Match_Pawlytics_Sync::run();
	pm_pl_same( false, $run['ok'], $case . ' fails the sync' );
	pm_pl_same( $snapshot, array( $GLOBALS['pm_wp']['posts'], $GLOBALS['pm_wp']['meta'] ), $case . ' leaves every post and meta untouched' );
}
unset( $GLOBALS['pm_wp']['options'][ Purrfect_Match_Pawlytics_Sync::RETRY_OPTION ] );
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
unset( $GLOBALS['pm_wp']['options'][ Purrfect_Match_Pawlytics_Sync::RETRY_OPTION ] );
$GLOBALS['pm_wp']['options'][ Purrfect_Match_Pawlytics_Sync::LOCK ] = time();
pm_pl_serve( $full );
pm_pl_same( 'busy', Purrfect_Match_Pawlytics_Sync::run()['code'], 'while another sync is running, a second does nothing' );
pm_pl_same( array(), $GLOBALS['pm_wp']['http_calls'], 'and calls nothing' );
unset( $GLOBALS['pm_wp']['options'][ Purrfect_Match_Pawlytics_Sync::LOCK ] );
Purrfect_Match_Pawlytics_Sync::run();
pm_pl_true( ! isset( $GLOBALS['pm_wp']['options'][ Purrfect_Match_Pawlytics_Sync::LOCK ] ), 'the lock is released after a sync' );
pm_pl_serve( $full, array( 'adoptable|0' => array( 500 ) ) );
Purrfect_Match_Pawlytics_Sync::run();
pm_pl_true( ! isset( $GLOBALS['pm_wp']['options'][ Purrfect_Match_Pawlytics_Sync::LOCK ] ), 'and after a failed one' );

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
pm_pl_same( array( $PET_A, true, 'https://img.example.test/1-640.jpg', 'Female', 'Domestic Shorthair Mix', 'https://example.test/pets/fixture-cat-one-a1b2c3/' ), array( $cat_a['id'], $cat_a['internal'], $cat_a['photo'], $cat_a['sex'], $cat_a['breed'], $cat_a['url'] ), 'a Card carries its id, the first photo, sex, breed and the Pet page link, marked as a page on this site' );
pm_pl_true( 'Staff rewrote this story.' === $cat_a['bio'] && false === strpos( $cat_a['bio'], '<' ), 'its bio is the Story as plain text' );
pm_pl_true( false === strpos( $html_pl . json_encode( $config_pl ), 'SENTINEL' ) && false === strpos( $html_pl, 'ABCDEF' ), 'no sensitive field and not the key reach the page' );
pm_pl_true( false === strpos( json_encode( $config_pl ), 'api.pawlytics.com' ), 'and the Pawlytics address is not in the page either' );
pm_pl_same( '', $config_pl['petfinderMemberUrl'], 'the Petfinder member link is not offered on a Pawlytics site' );
pm_pl_same( 3, preg_match_all( '#<li><a href="https://example\.test/pets/[a-z0-9-]+/">Fixture Cat#', $html_pl ), 'every Pet page is linked in plain HTML, no script needed' );
pm_pl_true( false !== strpos( $html_pl, 'data-pm-index' ), 'in a list the script hides once it has painted the Cards' );
pm_pl_true( false === strpos( preg_replace( '/data-pm-config="[^"]*"/', '', $html_pl ), 'Petfinder' ), 'and nothing a visitor sees on a Pawlytics Widget credits Petfinder' );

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

// Built-in form: Apply opens the form on the Listing page, naming the Pet.
$lp_opts = $base + array( 'listing_source' => 'pawlytics', 'pawlytics_key' => $KEY, 'applications' => 1, 'adoption_form_mode' => 'builtin' );
$lp_caps = isset( $GLOBALS['pm_wp']['caps'] ) ? $GLOBALS['pm_wp']['caps'] : array();
$GLOBALS['pm_wp']['posts'][990001] = array( 'post_type' => 'page', 'post_title' => 'Our cats', 'post_name' => 'our-cats', 'post_status' => 'publish' );
$GLOBALS['pm_wp']['caps'] = array();
pm_wp_save_settings( $lp_opts );
pm_pl_true( false === strpos( $hooks->add_details( '' ), 'Apply to adopt' ) && false === strpos( $hooks->add_details( '' ), 'Listing page' ), 'Built-in with no Listing page: no Apply, and visitors aren\'t told why' );
$GLOBALS['pm_wp']['caps'] = array( 'manage_options' );
pm_pl_true( 1 === preg_match( '#pm-staff-note.*Listing page.*<a href="[^"]*options-general\.php\?page=#s', $hooks->add_details( '' ) ), 'but an administrator is, with a link to the settings' );
$GLOBALS['pm_wp']['caps'] = array();
pm_wp_save_settings( $lp_opts + array( 'listing_page' => 990001 ) );
$lp_html = $hooks->add_details( '' );
pm_pl_true( 1 === preg_match( '#<a class="pm-cta pm-cta-adopt" href="https://example\.test/pets/our-cats/\#apply=' . $PET_A . '">Apply to adopt</a>#', $lp_html ), 'Built-in with a Listing page: Apply goes there, naming the Pet, in the same tab' );
$GLOBALS['pm_wp']['caps'] = array( 'manage_options' );
pm_pl_true( false === strpos( $hooks->add_details( '' ), 'pm-staff-note' ), 'and the administrator\'s note is gone' );
$GLOBALS['pm_wp']['caps'] = array();
ob_start();
( new Purrfect_Match_Settings() )->render_field( array( 'key' => 'listing_page', 'type' => 'page', 'desc' => 'Help' ) );
$lp_field = ob_get_clean();
pm_pl_true( 1 === preg_match( '#^<select aria-describedby="pm_listing_page_description" name=.purrfect_match_options\[listing_page\]. id=.pm_listing_page.><option value="0">— None —</option>.*<option value="990001" selected="selected">Our cats</option>#', $lp_field ), 'the setting lists published pages, with the saved one chosen and its help linked' );
$GLOBALS['pm_wp']['posts'][990001]['post_status'] = 'draft';
pm_pl_true( false === strpos( $hooks->add_details( '' ), 'Apply to adopt' ), 'an unpublished Listing page is never linked' );
$GLOBALS['pm_wp']['posts'][990001]['post_status'] = 'publish';
$GLOBALS['pm_wp']['posts'][990001]['post_type']   = 'post';
pm_pl_true( false === strpos( $hooks->add_details( '' ), 'Apply to adopt' ), 'nor anything but a page' );
$GLOBALS['pm_wp']['posts'][990001]['post_type'] = 'page';
update_option( Purrfect_Match_Applications::PENDING_OPTION, array( $PET_A ) );
pm_pl_true( false !== strpos( $hooks->add_details( '' ), 'Apply to adopt' ), 'a pending Pet can still be applied for as a backup' );
pm_wp_save_settings( $lp_opts + array( 'listing_page' => 990001, 'pending_locked' => 1 ) );
$GLOBALS['pm_wp']['caps'] = array( 'manage_options' );
pm_pl_true( false === strpos( $hooks->add_details( '' ), 'Apply to adopt' ), 'unless the site locks pending Pets' );
pm_wp_save_settings( $lp_opts + array( 'pending_locked' => 1 ) );
pm_pl_true( false === strpos( $hooks->add_details( '' ), 'pm-staff-note' ), 'where a missing Listing page isn\'t the reason, so there is no note' );
$GLOBALS['pm_wp']['caps'] = array();
update_option( Purrfect_Match_Applications::PENDING_OPTION, array() );
foreach ( array( 'off', 'link' ) as $lp_mode ) {
	pm_wp_save_settings( array( 'adoption_form_mode' => $lp_mode, 'listing_page' => 990001 ) + $lp_opts );
	pm_pl_true( false === strpos( $hooks->add_details( '' ), 'Apply to adopt' ), $lp_mode . ' mode never links to the Listing page' );
}
unset( $GLOBALS['pm_wp']['posts'][990001] );
$GLOBALS['pm_wp']['caps'] = $lp_caps;
pm_wp_save_settings( $base + array( 'listing_source' => 'pawlytics', 'pawlytics_key' => $KEY ) );
$GLOBALS['pm_wp']['query'] = array();

// Applications link a Pet to its page.
pm_pl_same( 'https://example.test/pets/fixture-cat-one-a1b2c3/', Purrfect_Match_Pet_Pages::url_for( $PET_A ), 'a Pet id resolves to its Pet page' );
pm_pl_same( '', Purrfect_Match_Pet_Pages::url_for( 'unknown-id' ), 'an unknown id has no page' );

/* ---- Ticket 04: change feed, schedule, lock, 429 ------------------------------- */

const PM_S4_CURSOR = Purrfect_Match_Pawlytics_Sync::CURSOR_OPTION;
function pm_s4_urls() {
	return array_map( function ( $call ) { return preg_replace( '#^https://api\.pawlytics\.com/rest#', '', $call[0] ); }, $GLOBALS['pm_wp']['http_calls'] );
}
function pm_s4_state() {
	return array( $GLOBALS['pm_wp']['posts'], $GLOBALS['pm_wp']['meta'] );
}
function pm_s4_fresh( array $full_pages ) {
	global $KEY, $base;
	pm_wp_save_settings( $base + array( 'listing_source' => 'pawlytics', 'pawlytics_key' => $KEY ) );
	$GLOBALS['pm_wp']['posts'] = array();
	$GLOBALS['pm_wp']['meta']  = array();
	$GLOBALS['pm_wp']['cron']  = array();
	foreach ( array( Purrfect_Match_Pawlytics_Sync::RESULT_OPTION, PM_S4_CURSOR, Purrfect_Match_Pawlytics_Sync::RETRY_OPTION, Purrfect_Match_Pawlytics_Sync::LOCK ) as $name ) {
		unset( $GLOBALS['pm_wp']['options'][ $name ] );
	}
	pm_pl_serve( $full_pages, array(), array( 'pages' => array() ) );
	return Purrfect_Match_Pawlytics_Sync::run();
}

$s4_a  = pm_pl_record( $PET_A, 'Feed Cat A' );
$s4_b  = pm_pl_record( $PET_B, 'Feed Cat B' );
$s4_c  = pm_pl_record( $PET_C, 'Feed Cat C' );
$s4_list = array( 'adoptable' => array( array( $s4_a, $s4_b, $s4_c ) ), 'in-foster' => array() );
$ALT_A = 'b1b2c3d4-0000-4000-8000-000000000001';

// A full run takes the starting cursor first and saves it last.
$run = pm_s4_fresh( $s4_list );
pm_pl_same( array( '/changes', '/pets?status=adoptable&limit=100', '/pets?status=in-foster&limit=100', '/organization' ), pm_s4_urls(), 'a full sync asks for the change feed\'s starting cursor before it reads any Pets' );
$state = get_option( PM_S4_CURSOR );
pm_pl_same( 'f0', $state['cursor'], 'and, once the Pets are written, saves that cursor' );
pm_pl_true( $state['full'] >= time() - 5, 'with the time of the full read' );
$GLOBALS['pm_wp']['options'][ PM_S4_CURSOR ] = array( 'cursor' => 'old', 'full' => 1 );
pm_pl_serve( $s4_list, array( 'adoptable|0' => array( 500 ) ), array( 'pages' => array() ) );
Purrfect_Match_Pawlytics_Sync::run();
pm_pl_same( array( 'cursor' => 'old', 'full' => 1 ), get_option( PM_S4_CURSOR ), 'a failed full read saves no new cursor (the changes since the last good one are not skipped)' );
unset( $GLOBALS['pm_wp']['options'][ PM_S4_CURSOR ] );

// A feed that can't give a cursor (unknown shape, or not there) means no cursor, and the Pets still sync.
foreach ( array( 'not found' => array( 404, '' ), 'no cursor in it' => array( 200, '{"data":[]}' ), 'cursor of the wrong type' => array( 200, '{"next_cursor":123}' ), 'an empty cursor' => array( 200, '{"next_cursor":""}' ) ) as $why => $answer ) {
	pm_pl_serve( $s4_list, array( 'changes|start' => $answer ), array( 'pages' => array() ) );
	$run = Purrfect_Match_Pawlytics_Sync::run();
	pm_pl_true( $run['ok'] && false === get_option( PM_S4_CURSOR ), 'a starting cursor that is ' . $why . ': the sync still succeeds and saves no cursor (so the next scheduled run is a full one)' );
}
$old_http = $GLOBALS['pm_wp']['http'];
$GLOBALS['pm_wp']['http'] = function ( $url ) use ( $old_http ) {
	return false !== strpos( $url, '/changes' ) ? array( 'code' => 200, 'body' => '{"cursor":"alt-shape"}', 'headers' => array() ) : $old_http( $url );
};
Purrfect_Match_Pawlytics_Sync::run();
pm_pl_same( 'alt-shape', get_option( PM_S4_CURSOR )['cursor'], 'a starting cursor under the key "cursor" is accepted too' );
foreach ( array( 'a rejected key' => 401, 'API access off' => 403, 'a rate limit' => 429 ) as $why => $code ) {
	$before = pm_s4_state();
	pm_pl_serve( $s4_list, array( 'changes|start' => array( $code, '', array( 'Retry-After' => '30' ) ) ), array( 'pages' => array() ) );
	$run = Purrfect_Match_Pawlytics_Sync::run();
	pm_pl_true( ! $run['ok'] && $before === pm_s4_state() && array( '/changes' ) === pm_s4_urls(), $why . ' on the starting cursor stops the sync at once, with nothing written' );
}

// Scheduled runs: no cursor means a full read; a recent cursor means only the feed.
$mk_feed = function ( array $pages, array $pets = array() ) { return array( 'pages' => $pages, 'pets' => $pets ); };
pm_s4_fresh( $s4_list );
$post_a4 = pm_pl_post_for( $PET_A );
$post_b4 = pm_pl_post_for( $PET_B );
$post_c4 = pm_pl_post_for( $PET_C );
unset( $GLOBALS['pm_wp']['options'][ PM_S4_CURSOR ] );
pm_pl_serve( $s4_list, array(), $mk_feed( array() ) );
$run = Purrfect_Match_Pawlytics_Sync::run_scheduled();
pm_pl_true( in_array( '/pets?status=adoptable&limit=100', pm_s4_urls(), true ) && $run['ok'], 'with no saved cursor a scheduled run is a full sync' );
pm_pl_same( 'f0', get_option( PM_S4_CURSOR )['cursor'], 'and saves a cursor' );

$b_new = pm_pl_record( $PET_B, 'Feed Cat B Renamed', 'adoptable', array( 'adoption_fee' => array( 'amount' => 200, 'currency' => 'USD' ) ) );
$feed  = $mk_feed(
	array( array( array( 'resource' => 'pet', 'id' => $PET_B ), array( 'resource' => 'person', 'id' => 'person-1' ), array( 'resource' => 'partner', 'id' => 'partner-1' ) ) ),
	array( $PET_B => $b_new )
);
pm_pl_serve( $s4_list, array(), $feed );
$run = Purrfect_Match_Pawlytics_Sync::run_scheduled();
pm_pl_same( array( '/changes?cursor=f0', '/pets/' . $PET_B ), pm_s4_urls(), 'a scheduled run with a cursor reads the feed and fetches only the Pet that changed (never a person, never the whole list)' );
pm_pl_same( array( true, 1, 0, 'Feed Cat B Renamed', array( 'amount' => 200, 'currency' => 'USD' ) ), array( $run['ok'], $run['updated'], $run['created'], $GLOBALS['pm_wp']['posts'][ $post_b4 ]['post_title'], get_post_meta( $post_b4, '_pm_pl_fee', true ) ), 'and applies it' );
pm_pl_same( 'f1', get_option( PM_S4_CURSOR )['cursor'], 'then moves the cursor on' );
pm_pl_same( 'Feed Cat A', $GLOBALS['pm_wp']['posts'][ $post_a4 ]['post_title'], 'the others are untouched' );

// The feed may name the animal's own id instead of the record id: the post is found by either, and fetched by the record id.
$a_new = pm_pl_record( $PET_A, 'Feed Cat A Renamed' );
pm_pl_serve( $s4_list, array(), $mk_feed( array( array( array( 'resource' => 'pets', 'id' => $ALT_A ) ) ), array( $PET_A => $a_new ) ) );
$GLOBALS['pm_wp']['options'][ PM_S4_CURSOR ] = array( 'cursor' => 'f0', 'full' => time() );
Purrfect_Match_Pawlytics_Sync::run_scheduled();
pm_pl_same( array( '/changes?cursor=f0', '/pets/' . $PET_A ), pm_s4_urls(), 'a change naming the animal\'s own id is fetched by the record id the list gave us' );
pm_pl_same( 'Feed Cat A Renamed', $GLOBALS['pm_wp']['posts'][ $post_a4 ]['post_title'], 'and updates the right post' );

// A Pet Pawlytics now reports as no longer adoptable: see the outcomes tests below. One we never listed is not created.
$e_adopted = pm_pl_record( 'e5f60718-0000-4000-8000-000000000005', 'Feed Never Listed', 'adopted' );
pm_pl_serve( $s4_list, array(), $mk_feed( array( array( array( 'resource' => 'pet', 'id' => $e_adopted['id'] ) ) ), array( $e_adopted['id'] => $e_adopted ) ) );
$GLOBALS['pm_wp']['options'][ PM_S4_CURSOR ] = array( 'cursor' => 'f0', 'full' => time() );
$run = Purrfect_Match_Pawlytics_Sync::run_scheduled();
pm_pl_same( array( 0, 0 ), array( $run['unpublished'], $run['created'] ), 'an adopted Pet we never listed is not created' );

// A new adoptable Pet is created.
$d_new = pm_pl_record( $PET_D, 'Feed Cat D', 'adoptable' );
pm_pl_serve( $s4_list, array(), $mk_feed( array( array( array( 'resource' => 'pet', 'id' => $PET_D ) ) ), array( $PET_D => $d_new ) ) );
$GLOBALS['pm_wp']['options'][ PM_S4_CURSOR ] = array( 'cursor' => 'f0', 'full' => time() );
$run = Purrfect_Match_Pawlytics_Sync::run_scheduled();
pm_pl_same( array( 1, 'Feed Cat D' ), array( $run['created'], $GLOBALS['pm_wp']['posts'][ pm_pl_post_for( $PET_D ) ]['post_title'] ), 'a new adoptable Pet in the feed gets a post' );

// Nothing is unpublished, updated or advanced on a failure or an unreadable answer.
$before = pm_s4_state();
foreach ( array(
	'a server error fetching a Pet'      => array( array( 'pet:' . $PET_B => array( 500 ) ), $PET_B ),
	'a rate limit fetching a Pet'        => array( array( 'pet:' . $PET_B => array( 429, '', array( 'Retry-After' => '120' ) ) ), $PET_B ),
	'a rejected key fetching a Pet'      => array( array( 'pet:' . $PET_B => array( 401 ) ), $PET_B ),
	'a server error on the feed'         => array( array( 'changes|0' => array( 500 ) ), $PET_B ),
	'an unreadable feed page'            => array( array( 'changes|0' => array( 200, 'not json' ) ), $PET_B ),
	'a feed page without a list'         => array( array( 'changes|0' => array( 200, '{"next_cursor":"f9"}' ) ), $PET_B ),
) as $why => $case ) {
	pm_pl_serve( $s4_list, $case[0], $mk_feed( array( array( array( 'resource' => 'pet', 'id' => $case[1] ) ) ), array( $case[1] => pm_pl_record( $case[1], 'Should Not Apply', 'adopted' ) ) ) );
	$GLOBALS['pm_wp']['options'][ PM_S4_CURSOR ] = array( 'cursor' => 'f0', 'full' => time() );
	unset( $GLOBALS['pm_wp']['options'][ Purrfect_Match_Pawlytics_Sync::RETRY_OPTION ] );
	$run = Purrfect_Match_Pawlytics_Sync::run_scheduled();
	pm_pl_true( ! $run['ok'] && pm_s4_state() === $before && 'f0' === get_option( PM_S4_CURSOR )['cursor'], $why . ': the run fails, every post is as it was and the cursor stays where it was' );
}
// A Pet the feed names but Pawlytics doesn't know (404) is skipped, not unpublished; the cursor moves on.
pm_pl_serve( $s4_list, array(), $mk_feed( array( array( array( 'resource' => 'pet', 'id' => 'unknown-id' ) ) ) ) );
$GLOBALS['pm_wp']['options'][ PM_S4_CURSOR ] = array( 'cursor' => 'f0', 'full' => time() );
$run = Purrfect_Match_Pawlytics_Sync::run_scheduled();
pm_pl_true( $run['ok'] && pm_s4_state() === $before && 'f1' === get_option( PM_S4_CURSOR )['cursor'], 'a Pet the feed names but the API doesn\'t know (404) is skipped, never unpublished, and the cursor moves on' );
pm_pl_same( array( '/changes?cursor=f0', '/pets/unknown-id' ), pm_s4_urls(), 'and an unknown id is fetched as given' );

// Only a few pages a run; the cursor is saved at the last page read.
$many = array();
for ( $i = 0; $i < 8; $i++ ) {
	$many[] = array();
}
pm_pl_serve( $s4_list, array(), $mk_feed( $many ) );
$GLOBALS['pm_wp']['options'][ PM_S4_CURSOR ] = array( 'cursor' => 'f0', 'full' => time() );
Purrfect_Match_Pawlytics_Sync::run_scheduled();
pm_pl_same( 5, count( $GLOBALS['pm_wp']['http_calls'] ), 'a run reads at most five pages of changes' );
pm_pl_same( 'f5', get_option( PM_S4_CURSOR )['cursor'], 'and saves the cursor after the last one it read, so the next run carries on' );

// Too many changes to fetch one by one: a full read instead.
$bulk = array();
for ( $i = 0; $i < 30; $i++ ) {
	$bulk[] = array( 'resource' => 'pet', 'id' => 'bulk-' . $i );
}
pm_pl_serve( $s4_list, array(), $mk_feed( array( $bulk ) ) );
$GLOBALS['pm_wp']['options'][ PM_S4_CURSOR ] = array( 'cursor' => 'f0', 'full' => time() );
Purrfect_Match_Pawlytics_Sync::run_scheduled();
pm_pl_true( in_array( '/pets?status=adoptable&limit=100', pm_s4_urls(), true ) && ! in_array( '/pets/bulk-0', pm_s4_urls(), true ), 'more changes than a run fetches turns into one full read' );

// A day after the last full read, the scheduled run is a full one (the only way a removed Pet is noticed).
pm_pl_serve( $s4_list, array(), $mk_feed( array() ) );
$GLOBALS['pm_wp']['options'][ PM_S4_CURSOR ] = array( 'cursor' => 'f0', 'full' => time() - 90000 );
Purrfect_Match_Pawlytics_Sync::run_scheduled();
pm_pl_true( in_array( '/pets?status=adoptable&limit=100', pm_s4_urls(), true ), 'a full sync runs once a day' );
pm_pl_serve( $s4_list, array(), $mk_feed( array() ) );
$GLOBALS['pm_wp']['options'][ PM_S4_CURSOR ] = array( 'cursor' => 'f0', 'full' => time() - 3600 );
Purrfect_Match_Pawlytics_Sync::run_scheduled();
pm_pl_true( ! in_array( '/pets?status=adoptable&limit=100', pm_s4_urls(), true ), 'but not within the day' );
// Sync now is always a full read.
pm_pl_serve( $s4_list, array(), $mk_feed( array() ) );
Purrfect_Match_Pawlytics_Sync::run();
pm_pl_true( in_array( '/pets?status=adoptable&limit=100', pm_s4_urls(), true ), 'Sync now is always a full read' );

// A rate limit stops the run, sets the next run from Retry-After, and later runs wait.
$GLOBALS['pm_wp']['cron'] = array();
unset( $GLOBALS['pm_wp']['options'][ Purrfect_Match_Pawlytics_Sync::RETRY_OPTION ] );
pm_pl_serve( $s4_list, array( 'changes|0' => array( 429, '', array( 'Retry-After' => '300' ) ) ), $mk_feed( array( array() ) ) );
$GLOBALS['pm_wp']['options'][ PM_S4_CURSOR ] = array( 'cursor' => 'f0', 'full' => time() );
$run = Purrfect_Match_Pawlytics_Sync::run_scheduled();
pm_pl_same( array( false, 'rate_limited', 300, 1 ), array( $run['ok'], $run['code'], $run['retry_after'], count( $GLOBALS['pm_wp']['http_calls'] ) ), 'a 429 stops the run at once (no further requests)' );
$event = $GLOBALS['pm_wp']['cron'][ Purrfect_Match_Pawlytics_Sync::CRON_HOOK ][0];
pm_pl_true( 'single' === $event[1] && $event[0] >= time() + 299 && $event[0] <= time() + 301, 'and schedules the next run from Retry-After' );
pm_pl_true( get_option( Purrfect_Match_Pawlytics_Sync::RETRY_OPTION ) >= time() + 299, 'and holds the recurring runs until then' );
pm_pl_serve( $s4_list, array(), $mk_feed( array() ) );
pm_pl_same( array( 'waiting', array() ), array( Purrfect_Match_Pawlytics_Sync::run_scheduled()['code'], $GLOBALS['pm_wp']['http_calls'] ), 'a scheduled run inside the wait makes no request' );
pm_pl_same( 'f0', get_option( PM_S4_CURSOR )['cursor'], 'and the cursor is where it was' );
foreach ( array( '' => 60, '0' => 60, '5' => 60, '999999' => 3600, 'Wed, 21 Oct 2026 07:28:00 GMT' => 60 ) as $given => $wait ) {
	unset( $GLOBALS['pm_wp']['options'][ Purrfect_Match_Pawlytics_Sync::RETRY_OPTION ] );
	$GLOBALS['pm_wp']['cron'] = array();
	pm_pl_serve( $s4_list, array( 'changes|0' => array( 429, '', array( 'Retry-After' => $given ) ) ), $mk_feed( array( array() ) ) );
	Purrfect_Match_Pawlytics_Sync::run_scheduled();
	$when = get_option( Purrfect_Match_Pawlytics_Sync::RETRY_OPTION );
	pm_pl_true( $when >= time() + $wait - 1 && $when <= time() + $wait + 1, 'Retry-After "' . $given . '" waits ' . $wait . ' seconds (never less than a minute, never more than an hour)' );
}
foreach ( array( 'a change-feed run' => time(), 'a full run' => time() - 90000 ) as $kind => $full_at ) {
	$GLOBALS['pm_wp']['options'][ Purrfect_Match_Pawlytics_Sync::RETRY_OPTION ] = time() - 1;
	$GLOBALS['pm_wp']['options'][ PM_S4_CURSOR ] = array( 'cursor' => 'f0', 'full' => $full_at );
	pm_pl_serve( $s4_list, array(), $mk_feed( array() ) );
	pm_pl_true( Purrfect_Match_Pawlytics_Sync::run_scheduled()['ok'], 'once the wait is over the next run goes ahead (' . $kind . ')' );
	pm_pl_same( false, get_option( Purrfect_Match_Pawlytics_Sync::RETRY_OPTION ), 'and ' . $kind . ' that succeeds clears the wait' );
}

// Overlap: a second run does nothing while one holds the lock; a crashed run's old lock is taken over.
$GLOBALS['pm_wp']['options'][ Purrfect_Match_Pawlytics_Sync::LOCK ] = time() - 30;
pm_pl_serve( $s4_list, array(), $mk_feed( array() ) );
$before = pm_s4_state();
pm_pl_same( array( 'busy', 'busy', array() ), array( Purrfect_Match_Pawlytics_Sync::run()['code'], Purrfect_Match_Pawlytics_Sync::run_scheduled()['code'], $GLOBALS['pm_wp']['http_calls'] ), 'while a run holds the lock, Sync now and the schedule both do nothing' );
pm_pl_same( $before, pm_s4_state(), 'and change nothing' );
pm_pl_true( time() - 40 <= $GLOBALS['pm_wp']['options'][ Purrfect_Match_Pawlytics_Sync::LOCK ], 'and a refused run leaves the holder\'s lock alone' );
$GLOBALS['pm_wp']['options'][ Purrfect_Match_Pawlytics_Sync::LOCK ] = time() - 700;
pm_pl_true( Purrfect_Match_Pawlytics_Sync::run()['ok'], 'a lock older than ten minutes is a crashed run and is taken over' );
pm_pl_true( ! array_key_exists( Purrfect_Match_Pawlytics_Sync::LOCK, $GLOBALS['pm_wp']['options'] ), 'and released afterwards' );

// Retry-After as an HTTP date; Sync now honours a wait too.
unset( $GLOBALS['pm_wp']['options'][ Purrfect_Match_Pawlytics_Sync::RETRY_OPTION ] );
$GLOBALS['pm_wp']['cron'] = array();
pm_pl_serve( $s4_list, array( 'changes|0' => array( 429, '', array( 'Retry-After' => gmdate( 'D, d M Y H:i:s', time() + 400 ) . ' GMT' ) ) ), $mk_feed( array( array() ) ) );
$GLOBALS['pm_wp']['options'][ PM_S4_CURSOR ] = array( 'cursor' => 'f0', 'full' => time() );
Purrfect_Match_Pawlytics_Sync::run_scheduled();
$when = get_option( Purrfect_Match_Pawlytics_Sync::RETRY_OPTION );
pm_pl_true( $when >= time() + 398 && $when <= time() + 402, 'a Retry-After given as an HTTP date is honoured' );
pm_pl_serve( $s4_list, array(), $mk_feed( array() ) );
pm_pl_same( array( 'waiting', array() ), array( Purrfect_Match_Pawlytics_Sync::run()['code'], $GLOBALS['pm_wp']['http_calls'] ), 'Sync now waits out a rate limit too, making no request' );
unset( $GLOBALS['pm_wp']['options'][ Purrfect_Match_Pawlytics_Sync::RETRY_OPTION ] );

// A record with no usable status never takes a Pet down.
$no_status = $s4_c;
$no_status['status'] = '';
unset( $no_status['pet']['status'] );
foreach ( array( '', null, 7 ) as $odd_status ) {
	$no_status['status'] = $odd_status;
	pm_pl_serve( $s4_list, array(), $mk_feed( array( array( array( 'resource' => 'pet', 'id' => $PET_C ) ) ), array( $PET_C => $no_status ) ) );
	$GLOBALS['pm_wp']['options'][ PM_S4_CURSOR ] = array( 'cursor' => 'f0', 'full' => time() );
	$before = pm_s4_state();
	Purrfect_Match_Pawlytics_Sync::run_scheduled();
	pm_pl_same( 'publish', $GLOBALS['pm_wp']['posts'][ $post_c4 ]['post_status'], 'a record whose status is ' . json_encode( $odd_status ) . ' does not unpublish a Pet' );
}

// A run only releases its own lock.
$GLOBALS['pm_wp']['http'] = function ( $url ) {
	$GLOBALS['pm_wp']['options'][ Purrfect_Match_Pawlytics_Sync::LOCK ] = time() . ':someone-else';
	return array( 'code' => 404, 'body' => '', 'headers' => array() );
};
Purrfect_Match_Pawlytics_Sync::run();
pm_pl_same( time() . ':someone-else', $GLOBALS['pm_wp']['options'][ Purrfect_Match_Pawlytics_Sync::LOCK ] ?? null, 'a run that outlived its lock does not delete the one a newer run holds' );
unset( $GLOBALS['pm_wp']['options'][ Purrfect_Match_Pawlytics_Sync::LOCK ] );

// The settings page keeps the last success beside a later failure.
pm_pl_serve( $s4_list, array(), $mk_feed( array() ) );
pm_pl_true( Purrfect_Match_Pawlytics_Sync::run()['ok'], 'a good sync' );
pm_pl_serve( $s4_list, array( 'adoptable|0' => array( 500 ) ), $mk_feed( array() ) );
Purrfect_Match_Pawlytics_Sync::run();
ob_start();
$settings->render_field( array( 'key' => 'pawlytics_key', 'type' => 'secret', 'desc' => '' ) );
$field = ob_get_clean();
pm_pl_true( 1 === preg_match( '/Last synced[^<]*: \d+ added/', $field ) && 1 === preg_match( '/Last sync failed[^<]*: Couldn/', $field ), 'after a failed sync the page shows both the last good sync and the failure' );

// Switching the source away forgets the cursor and any wait.
$GLOBALS['pm_wp']['options'][ PM_S4_CURSOR ] = array( 'cursor' => 'f0', 'full' => time() );
$GLOBALS['pm_wp']['options'][ Purrfect_Match_Pawlytics_Sync::RETRY_OPTION ] = time() + 100;
pm_wp_save_settings( $base + array( 'listing_source' => 'petfinder', 'pawlytics_key' => $KEY ) );
( new Purrfect_Match_Pawlytics_Sync() )->schedule();
pm_pl_same( array( false, false ), array( get_option( PM_S4_CURSOR ), get_option( Purrfect_Match_Pawlytics_Sync::RETRY_OPTION ) ), 'switching away from Pawlytics forgets the change cursor and any rate-limit wait' );
pm_wp_save_settings( $base + array( 'listing_source' => 'pawlytics', 'pawlytics_key' => $KEY ) );

// An outage leaves the Pets as they are and never falls back to Petfinder.
$before = pm_s4_state();
pm_pl_serve( $s4_list, array( 'adoptable|0' => array( 503 ) ), $mk_feed( array() ) );
$run = Purrfect_Match_Pawlytics_Sync::run();
list( $html_out, $config_out ) = pm_pl_render();
pm_pl_true( ! $run['ok'] && $before === pm_s4_state() && 'pawlytics' === $config_out['source'] && count( $config_out['pets'] ) > 0 && false === strpos( json_encode( $GLOBALS['pm_wp']['http_calls'] ), 'petfinder' ), 'a Pawlytics outage keeps the last-synced Pets on the page and makes no Petfinder request' );
pm_pl_same( false, $run['ok'], 'and records the failure for the settings page' );
pm_pl_same( 'unreachable', get_option( Purrfect_Match_Pawlytics_Sync::RESULT_OPTION )['code'], 'with its code' );

// The schedule: only while Pawlytics is the source and a key is set.
$GLOBALS['pm_wp']['cron'] = array();
$sched = new Purrfect_Match_Pawlytics_Sync();
$sched->schedule();
$sched->schedule();
pm_pl_same( array( 1, Purrfect_Match_Pawlytics_Sync::INTERVAL ), array( count( $GLOBALS['pm_wp']['cron'][ Purrfect_Match_Pawlytics_Sync::CRON_HOOK ] ), $GLOBALS['pm_wp']['cron'][ Purrfect_Match_Pawlytics_Sync::CRON_HOOK ][0][1] ), 'with Pawlytics and a key, one recurring sync is scheduled (once, however often init runs)' );
pm_pl_same( 900, $sched->add_interval( array() )[ Purrfect_Match_Pawlytics_Sync::INTERVAL ]['interval'], 'every fifteen minutes' );
pm_pl_true( isset( $GLOBALS['pm_wp']['hooks'][ Purrfect_Match_Pawlytics_Sync::CRON_HOOK ] ) && isset( $GLOBALS['pm_wp']['hooks']['cron_schedules'] ) && isset( $GLOBALS['pm_wp']['hooks']['init'] ), 'the plugin hooks the job, the interval and init' );
pm_wp_save_settings( $base + array( 'listing_source' => 'petfinder', 'pawlytics_key' => $KEY ) );
$sched->schedule();
pm_pl_same( array(), $GLOBALS['pm_wp']['cron'], 'switching to Petfinder stops it' );
pm_wp_save_settings( $base + array( 'listing_source' => 'pawlytics', 'pawlytics_key' => $KEY ) );
$sched->schedule();
pm_wp_save_settings( $base + array( 'listing_source' => 'pawlytics', 'pawlytics_key_clear' => '1' ) );
$sched->schedule();
pm_pl_same( array(), $GLOBALS['pm_wp']['cron'], 'removing the key stops it too' );
pm_pl_same( 'wrong_source', ( function () use ( $base ) { pm_wp_save_settings( $base + array( 'listing_source' => 'petfinder' ) ); return Purrfect_Match_Pawlytics_Sync::run_scheduled()['code']; } )(), 'a scheduled run on a Petfinder site does nothing' );
pm_wp_save_settings( $base + array( 'listing_source' => 'pawlytics', 'pawlytics_key' => $KEY ) );

/* ---- Audit findings 18, 35, 36, 43, 44 ------------------------------------------------ */

pm_s4_fresh( $s4_list );
$af_ids = function ( $type ) {
	$ids = array_column( Purrfect_Match_Pet_Pages::cards( $type ), 'id' );
	sort( $ids );
	return $ids;
};
$af_all   = $af_ids( 'any' );
$af_count = count( $af_all );
pm_pl_true( $af_count > 1, 'the fixtures give several Cards' );
pm_pl_same( $af_all, $af_ids( 'cat' ), 'all of them cats' );
$af_post = pm_pl_post_for( $af_all[0] );

// 18: Pawlytics species against Petfinder's groups.
foreach ( array(
	array( 'Guinea Pig', 'small-furry', 'barnyard' ),
	array( 'guinea_pig', 'small-furry', 'scales-fins-other' ),
	array( 'pig', 'barnyard', 'small-furry' ),
	array( 'pony', 'horse', 'barnyard' ),
	array( 'Parrot', 'bird', 'dog' ),
	array( 'bearded dragon', 'scales-fins-other', 'small-furry' ),
	array( 'dog', 'dog', 'scales-fins-other' ),
	array( '', 'any', 'scales-fins-other' ),
) as $case ) {
	list( $af_species, $af_in, $af_out ) = $case;
	update_post_meta( $af_post, '_pm_pl_species', $af_species );
	pm_pl_true( in_array( $af_all[0], $af_ids( $af_in ), true ), $af_species . ' is listed under ' . $af_in );
	pm_pl_true( ! in_array( $af_all[0], $af_ids( $af_out ), true ), $af_species . ' is not listed under ' . $af_out );
	pm_pl_true( in_array( $af_all[0], $af_ids( 'any' ), true ), $af_species . ' is listed under any' );
}
update_post_meta( $af_post, '_pm_pl_species', 'cat' );
pm_wp_save_settings( $base + array( 'listing_source' => 'pawlytics', 'pawlytics_key' => $KEY, 'type' => 'any' ) );
pm_pl_same( array( 'any', $af_count ), array( Purrfect_Match_Settings::get_options()['type'], count( pm_pl_render()[1]['pets'] ) ), 'with Pawlytics, Any can be saved and lists every Pet' );
$af_config = function ( array $atts ) {
	preg_match( '/data-pm-config="([^"]*)"/', Purrfect_Match::instance()->render_shortcode( $atts ), $m );
	return json_decode( html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' ), true );
};
$af_controls = function () {
	ob_start();
	Purrfect_Match_Pawlytics_Sync::render_sync_controls();
	return ob_get_clean();
};
pm_pl_true( false === strpos( $af_controls(), 'None of your Pets match' ), 'nothing to warn about' );
pm_wp_save_settings( $base + array( 'listing_source' => 'pawlytics', 'pawlytics_key' => $KEY, 'type' => 'cat' ) );
pm_pl_true( false === strpos( $af_controls(), 'None of your Pets match' ), 'nor with a type that has Pets' );
pm_wp_save_settings( $base + array( 'listing_source' => 'pawlytics', 'pawlytics_key' => $KEY, 'type' => 'dog' ) );
pm_pl_true( false !== strpos( $af_controls(), 'None of your Pets match the Animal type' ), 'a type that hides every Pet is pointed out in the settings' );
pm_pl_same( $af_count, count( $af_config( array( 'type' => 'ANY' ) )['pets'] ), 'and type="any" works in the shortcode' );
pm_wp_save_settings( $base + array( 'listing_source' => 'petfinder', 'type' => 'any' ) );
pm_pl_same( 'cat', Purrfect_Match_Settings::get_options()['type'], 'Petfinder has no Any: the default is saved' );
pm_pl_same( 'cat', $af_config( array( 'type' => 'any' ) )['type'], 'nor in the shortcode' );
pm_wp_save_settings( $base + array( 'listing_source' => 'pawlytics', 'pawlytics_key' => $KEY ) );

// 35: text from Pawlytics never reaches WordPress as a shortcode.
$af_record                       = $s4_list['adoptable'][0][0];
$af_record['pet']['description'] = 'Loves [gallery ids="1"] naps & <b>sun</b>';
$af_record['pet']['name']        = 'Mo [embed] Chi';
pm_s4_fresh( array( 'adoptable' => array( array( $af_record ) ), 'in-foster' => array() ) );
$af_post = pm_pl_post_for( $af_record['id'] );
pm_pl_same( 'Loves &#091;gallery ids=&quot;1&quot;&#093; naps &amp; &lt;b&gt;sun&lt;/b&gt;', $GLOBALS['pm_wp']['posts'][ $af_post ]['post_content'], 'square brackets in a Story are stored as text' );
pm_pl_same( array( 'Loves [gallery ids="1"] naps & <b>sun</b>', 'Mo [embed] Chi' ), array( Purrfect_Match_Pet_Pages::cards( 'any' )[0]['bio'], Purrfect_Match_Pet_Pages::cards( 'any' )[0]['name'] ), 'and read back as they were written' );
$GLOBALS['pm_wp']['query'] = array( 'singular' => 'pm_pet', 'id' => $af_post, 'loop' => true );
$af_page                   = ( new Purrfect_Match_Pet_Pages() )->add_details( 'STORY' );
pm_pl_true( false !== strpos( $af_page, 'Mo &#091;embed&#093; Chi' ) && false === strpos( $af_page, '[' ), 'nor does the name in the details below the Story' );

// A Pet saved by an earlier version, and never synced again, is covered where it is shown.
$GLOBALS['pm_wp']['posts'][ $af_post ]['post_content'] = 'Old [boom] story';
update_post_meta( $af_post, '_pm_pl_content_hash', md5( 'Old [boom] story' ) );
$af_pages = new Purrfect_Match_Pet_Pages();
pm_pl_same( '<p>Old &#091;boom&#093; story</p>', $af_pages->stop_shortcodes( '<p>Old [boom] story</p>' ), 'an old Story from Pawlytics runs no shortcode either' );
update_post_meta( $af_post, '_pm_pl_content_hash', 'edited since' );
pm_pl_same( '<p>[gallery]</p>', $af_pages->stop_shortcodes( '<p>[gallery]</p>' ), 'one staff edited keeps theirs' );
pm_pl_true( false !== array_search( array( array( $af_pages, 'stop_shortcodes' ), 1 ), $GLOBALS['pm_wp']['hooks']['the_content'] ), 'the filter is hooked' );

// 36: a password keeps the photos, the facts and the Card back.
$GLOBALS['pm_wp']['posts'][ $af_post ]['post_password'] = 'secret';
pm_pl_same( 'FORM', ( new Purrfect_Match_Pet_Pages() )->add_details( 'FORM' ), 'behind a password there is only the password form' );
pm_pl_same( array(), Purrfect_Match_Pet_Pages::cards( 'any' ), 'and no Card, photo or Story in the list' );
pm_pl_same( '', Purrfect_Match_Pet_Pages::index_html(), 'nor its name in the plain links' );
$GLOBALS['pm_wp']['password_given'] = true;
pm_pl_true( strlen( ( new Purrfect_Match_Pet_Pages() )->add_details( 'STORY' ) ) > 50, 'the details show once the password is given' );
unset( $GLOBALS['pm_wp']['password_given'], $GLOBALS['pm_wp']['posts'][ $af_post ]['post_password'] );
$GLOBALS['pm_wp']['query'] = array( 'singular' => '', 'id' => 0, 'loop' => false );

// 23: a page of Cards asks for everything at once, and carries only the start of a long Story.
$GLOBALS['pm_wp']['posts_primed'] = array();
Purrfect_Match_Pet_Pages::cards( 'any' );
pm_pl_same( array( array( array( $af_post ), false, true ) ), $GLOBALS['pm_wp']['posts_primed'], 'the posts and their meta are read together, before the Cards' );
$af_long = str_repeat( 'ünïcode words here ', 60 );
$GLOBALS['pm_wp']['posts'][ $af_post ]['post_content'] = $af_long;
$af_bio = Purrfect_Match_Pet_Pages::cards( 'any' )[0]['bio'];
pm_pl_true( mb_strlen( $af_bio ) <= 600 && mb_strlen( $af_bio ) > 580 && 1 === preg_match( '/ (ünïcode|words|here)…$/u', $af_bio ), 'a long Story is cut at a whole word, and says so' );
$GLOBALS['pm_wp']['posts'][ $af_post ]['post_content'] = str_repeat( 'x', 600 );
pm_pl_same( str_repeat( 'x', 600 ), Purrfect_Match_Pet_Pages::cards( 'any' )[0]['bio'], 'one that just fits is whole' );
$GLOBALS['pm_wp']['posts'][ $af_post ]['post_content'] = str_repeat( 'ü', 700 );
pm_pl_same( str_repeat( 'ü', 599 ) . '…', Purrfect_Match_Pet_Pages::cards( 'any' )[0]['bio'], 'one with no spaces is cut to the same length' );
foreach ( array(
	'ミケです。 ' . str_repeat( '🐈', 700 )             => 'ミケです。 ' . str_repeat( '🐈', 593 ) . '…',
	str_repeat( 'x', 590 ) . " abcd wxyz\nmore of it" => str_repeat( 'x', 590 ) . ' abcd…',
	str_repeat( 'x', 589 ) . " abcd wxyz\nmore of it" => str_repeat( 'x', 589 ) . ' abcd wxyz…',
) as $af_text => $af_cut ) {
	$GLOBALS['pm_wp']['posts'][ $af_post ]['post_content'] = $af_text;
	pm_pl_same( $af_cut, Purrfect_Match_Pet_Pages::cards( 'any' )[0]['bio'], 'cut exactly as the script cuts one (verify-newest-sort.mjs)' );
}

// 43: on a site not using Pawlytics, an ordinary request changes nothing.
$GLOBALS['pm_wp']['cron'] = array();
pm_wp_save_settings( $base + array( 'listing_source' => 'petfinder' ) );
$GLOBALS['pm_wp']['options'][ PM_S4_CURSOR ] = 'untouched';
( new Purrfect_Match_Pawlytics_Sync() )->schedule();
pm_pl_same( 'untouched', get_option( PM_S4_CURSOR ), 'with nothing scheduled there is nothing to clean up' );
pm_wp_save_settings( $base + array( 'listing_source' => 'pawlytics', 'pawlytics_key' => $KEY ) );
( new Purrfect_Match_Pawlytics_Sync() )->schedule();
pm_pl_same( false, get_option( PM_S4_CURSOR ), 'and starting the schedule starts from a full read, never an old cursor' );
$GLOBALS['pm_wp']['options'][ PM_S4_CURSOR ] = array( 'cursor' => 'f0', 'full' => 5 );
( new Purrfect_Match_Pawlytics_Sync() )->schedule();
pm_pl_same( array( 'cursor' => 'f0', 'full' => 5 ), get_option( PM_S4_CURSOR ), 'once running, the cursor is kept' );

// 43: two runs that find the same crashed lock in the same moment: only one takes it.
$GLOBALS['pm_wp']['options'][ Purrfect_Match_Pawlytics_Sync::LOCK ] = ( time() - 700 ) . ':crashed';
$GLOBALS['wpdb']->on_read = function () {
	$GLOBALS['pm_wp']['options'][ Purrfect_Match_Pawlytics_Sync::LOCK ] = time() . ':faster';
};
pm_pl_same( 'busy', Purrfect_Match_Pawlytics_Sync::run()['code'], 'the slower of two runs taking over a crashed lock stands back' );
pm_pl_same( ':faster', strstr( $GLOBALS['pm_wp']['options'][ Purrfect_Match_Pawlytics_Sync::LOCK ], ':' ), 'and leaves the lock with the faster' );
$GLOBALS['wpdb']->on_read = null;
unset( $GLOBALS['pm_wp']['options'][ Purrfect_Match_Pawlytics_Sync::LOCK ] );

// 44: turning the plugin off and on rebuilds the Pet page links.
$GLOBALS['pm_wp']['options'][ Purrfect_Match_Pawlytics_Sync::FLUSHED_OPTION ] = 'pawlytics:pets';
call_user_func( $GLOBALS['pm_wp']['deactivate'] );
pm_pl_same( false, get_option( Purrfect_Match_Pawlytics_Sync::FLUSHED_OPTION ), 'deactivating forgets that the links were built, so they are built again' );
$GLOBALS['pm_wp']['options'] = array_diff_key( $GLOBALS['pm_wp']['options'], array( PM_S4_CURSOR => 1 ) );

/* ---- Ticket 05: outcomes ------------------------------------------------------------ */

$class = function ( $status, array $events = array() ) {
	$record = array( 'status' => $status, 'events' => $events );
	return Purrfect_Match_Pet_Outcomes::classify( $record );
};
foreach ( array(
	'adoptable' => 'listed', 'in-foster' => 'listed', ' In_Foster ' => 'listed',
	'adopted' => 'adopted', 'Adopted' => 'adopted',
	'deceased' => 'died', 'Died' => 'died', 'died in care' => 'died',
	'transferred' => 'other', 'returned to owner' => 'other', 'return-to-field' => 'other',
	'mystery-status' => 'unknown', 'pending' => 'unknown',
	'' => 'unclear', '   ' => 'unclear',
) as $status => $outcome ) {
	pm_pl_same( $outcome, $class( $status )['outcome'], 'status "' . $status . '" is ' . $outcome );
}
pm_pl_same( 'unclear', Purrfect_Match_Pet_Outcomes::classify( array( 'events' => array() ) )['outcome'], 'a record with no status is unclear' );
foreach ( array( ' In_Foster ' => 'in-foster', 'ADOPTABLE' => 'adoptable', 'Died in care' => 'died-in-care' ) as $given => $kept ) {
	pm_pl_same( $kept, Purrfect_Match_Pawlytics_Sync::map_pet( pm_pl_record( $PET_A, 'X', $given ) )['status'], 'the mapper keeps status "' . $given . '" as "' . $kept . '", the same wording the outcome table reads' );
}
pm_pl_same( 'unclear', Purrfect_Match_Pet_Outcomes::classify( array( 'status' => 7 ) )['outcome'], 'and so is one whose status is not text' );
pm_pl_same( 'unclear', Purrfect_Match_Pet_Outcomes::classify( 'x' )['outcome'], 'and so is a non-record' );
pm_pl_same( 'mystery-status', $class( 'Mystery Status' )['detail'], 'an unknown status keeps what Pawlytics said, for staff' );
pm_pl_same( 'unknown', $class( 'closed', array( array( 'type' => 'adoption', 'date' => '2026-01-01T00:00:00Z' ), array( 'type' => 'death', 'date' => '2026-03-01T00:00:00Z' ) ) )['outcome'], 'events never decide an outcome: an unfamiliar status is unknown whatever its events say' );
$c = $class( "mys\x07tery", array() );
pm_pl_same( 'mys tery', $c['detail'], 'what Pawlytics said is cleaned before it is kept' );

// Run each outcome through a full sync.
function pm_o_pets( array $records ) {
	return array( 'adoptable' => array( $records ), 'in-foster' => array() );
}
$o = array();
foreach ( array( 'a' => 1, 'b' => 2, 'c' => 3, 'd' => 4, 'e' => 5 ) as $k => $n ) {
	$o[ $k ] = pm_pl_record( 'f' . $n . '000000-0000-4000-8000-00000000000' . $n, 'Outcome Cat ' . strtoupper( $k ) );
}
$all = array_values( $o );
pm_s4_fresh( pm_o_pets( $all ) );
$P = array();
foreach ( $o as $k => $rec ) {
	$P[ $k ] = pm_pl_post_for( $rec['id'] );
}
pm_pl_same( 5, count( pm_pl_pets() ), 'five Pets to settle' );

$gone_records = array(
	'a' => pm_pl_record( $o['a']['id'], 'Outcome Cat A', 'adopted' ),
	'b' => pm_pl_record( $o['b']['id'], 'Outcome Cat B', 'deceased' ),
	'c' => pm_pl_record( $o['c']['id'], 'Outcome Cat C', 'transferred' ),
	'd' => pm_pl_record( $o['d']['id'], 'Outcome Cat D', 'Strange' ),
);
$serve_gone = function ( array $keep, array $fail = array() ) use ( $gone_records, $o ) {
	$pets = array();
	foreach ( $gone_records as $k => $rec ) {
		$pets[ $rec['id'] ] = $rec;
	}
	pm_pl_serve( pm_o_pets( $keep ), $fail, array( 'pets' => $pets ) );
};

// A look-up Pawlytics refuses (rate limit, key) changes nothing at all; one it merely fails to answer skips that Pet.
foreach ( array( 429, 401, 403 ) as $refusal ) {
	$before = pm_s4_state();
	unset( $GLOBALS['pm_wp']['options'][ Purrfect_Match_Pawlytics_Sync::RETRY_OPTION ] );
	$serve_gone( array( $o['e'] ), array( 'pet:' . $o['b']['id'] => array( $refusal ) ) );
	$run = Purrfect_Match_Pawlytics_Sync::run();
	pm_pl_true( ! $run['ok'] && $before === pm_s4_state(), 'a ' . $refusal . ' while looking up a missing Pet fails the sync and writes nothing' );
}
unset( $GLOBALS['pm_wp']['options'][ Purrfect_Match_Pawlytics_Sync::RETRY_OPTION ] );
$serve_gone( array( $o['e'] ), array( 'pet:' . $o['b']['id'] => array( 500 ) ) );
$run = Purrfect_Match_Pawlytics_Sync::run();
pm_pl_same( array( true, 'publish', '' ), array( $run['ok'], $GLOBALS['pm_wp']['posts'][ $P['b'] ]['post_status'], get_post_meta( $P['b'], '_pm_pl_outcome', true ) ), 'a missing Pet that can\'t be looked up right now stays as it is, and the others still sync' );
pm_pl_same( 'draft', $GLOBALS['pm_wp']['posts'][ $P['c'] ]['post_status'], 'the others are settled in the same run' );
// Put C and D back as they were, so the one-by-one run below starts clean.
foreach ( array( 'c', 'd' ) as $k ) {
	$GLOBALS['pm_wp']['posts'][ $P[ $k ] ]['post_status'] = 'publish';
	delete_post_meta( $P[ $k ], '_pm_pl_outcome' );
	delete_post_meta( $P[ $k ], '_pm_pl_decision' );
	delete_post_meta( $P[ $k ], '_pm_pl_unpublished' );
}
delete_post_meta( $P['a'], '_pm_pl_outcome' );
$GLOBALS['pm_wp']['posts'][ $P['a'] ]['post_status'] = 'publish';

// Outcomes, one by one. The fifth Pet (E) stays listed; F (removed) is a 404.
$serve_gone( array( $o['e'] ) );
$run = Purrfect_Match_Pawlytics_Sync::run();
pm_pl_true( $run['ok'], 'the sync succeeds' );
pm_pl_same( array( 'publish', 'adopted', 'adopted' ), array( $GLOBALS['pm_wp']['posts'][ $P['a'] ]['post_status'], get_post_meta( $P['a'], '_pm_pl_outcome', true ), get_post_meta( $P['a'], '_pm_pl_status', true ) ), 'adopted: the page stays up as a Success story, marked adopted, status refreshed' );
pm_pl_same( array( 'draft', 'removed', 'died' ), array( $GLOBALS['pm_wp']['posts'][ $P['b'] ]['post_status'], get_post_meta( $P['b'], '_pm_pl_unpublished', true ), get_post_meta( $P['b'], '_pm_pl_outcome', true ) ), 'died in care: unpublished quietly' );
pm_pl_same( array( 'draft', 'other', 'transferred' ), array( $GLOBALS['pm_wp']['posts'][ $P['c'] ]['post_status'], get_post_meta( $P['c'], '_pm_pl_outcome', true ), get_post_meta( $P['c'], '_pm_pl_decision', true ) ), 'transferred: unpublished and left for staff to decide, with what Pawlytics said' );
pm_pl_same( array( 'draft', 'unknown', 'strange' ), array( $GLOBALS['pm_wp']['posts'][ $P['d'] ]['post_status'], get_post_meta( $P['d'], '_pm_pl_outcome', true ), get_post_meta( $P['d'], '_pm_pl_decision', true ) ), 'an unknown outcome: unpublished and left for staff, nothing guessed' );
pm_pl_same( array( 'publish', '' ), array( $GLOBALS['pm_wp']['posts'][ $P['e'] ]['post_status'], get_post_meta( $P['e'], '_pm_pl_outcome', true ) ), 'a Pet still listed is untouched' );
pm_pl_same( 3, $run['unpublished'], 'three pages came down (the adopted one did not)' );
pm_pl_same( array( $o['b']['id'] ), Purrfect_Match_Pet_Outcomes::died_ids(), 'the Pet that died is remembered, for flagging Applications' );
pm_pl_same( 2, Purrfect_Match_Pet_Outcomes::decision_count(), 'two Pets need a decision (the adopted and the died ones don\'t)' );
$everything = json_encode( array( $GLOBALS['pm_wp']['posts'], $GLOBALS['pm_wp']['meta'], $GLOBALS['pm_wp']['options'], $GLOBALS['pm_wp']['transients'] ) );
pm_pl_true( false === strpos( $everything, 'SENTINEL' ), 'nothing from the events (people, notes) is stored while settling outcomes' );
pm_pl_true( 0 === count( $GLOBALS['pm_wp']['mail'] ), 'and no email goes to anyone' );

// Cards leave the listing, the page and its link stay.
list( $html_o, $config_o ) = pm_pl_render();
pm_pl_same( array( 'Outcome Cat E' ), array_column( $config_o['pets'], 'name' ), 'only the listed Pet is a Card' );
pm_pl_true( 1 === preg_match( '#<li><a href="[^"]*outcome-cat-a-[a-z0-9]+/">#', $html_o ) && 0 === preg_match( '#<li><a href="[^"]*outcome-cat-b-#', $html_o ), 'the adopted Pet\'s page is still linked; the unpublished ones are not' );

// Settled Pets are not looked up again, and a page staff publish (a memorial) stays up.
$GLOBALS['pm_wp']['posts'][ $P['b'] ]['post_status'] = 'publish';
$before = pm_s4_state();
$serve_gone( array( $o['e'] ) );
$run = Purrfect_Match_Pawlytics_Sync::run();
pm_pl_same( array( '/changes', '/pets?status=adoptable&limit=100', '/pets?status=in-foster&limit=100', '/organization' ), pm_s4_urls(), 'a Pet whose outcome is settled costs no more requests' );
pm_pl_same( array( 'publish', 0 ), array( $GLOBALS['pm_wp']['posts'][ $P['b'] ]['post_status'], $run['unpublished'] ), 'and a memorial staff published is not taken down again' );
// A memorial is a tribute: it never puts the Pet back among those looking for a home.
update_post_meta( $P['b'], '_pm_pl_needs_foster', '1' );
pm_pl_same( 'adoptable', get_post_meta( $P['b'], '_pm_pl_status', true ), '(its last known status still says adoptable: the outcome is what counts)' );
list( $html_m, $config_m ) = pm_pl_render();
pm_pl_same( array( 'Outcome Cat E' ), array_column( $config_m['pets'], 'name' ), 'a published memorial is not a Card' );
foreach ( array( 'newest', 'longest', 'foster', 'staff' ) as $pick ) {
	pm_pl_true( ! in_array( 'Outcome Cat B', array_column( Purrfect_Match_Pet_Pages::featured( $pick, 12 ), 'name' ), true ), 'nor in a Featured strip (' . $pick . ')' );
}
pm_pl_same( array(), Purrfect_Match_Pet_Pages::needing_foster(), 'nor on the Foster listing' );
pm_pl_true( false === strpos( $html_m, 'outcome-cat-b-' ), 'nor in the no-script list of Pets' );
pm_pl_true( false !== strpos( $html_m, 'outcome-cat-a-' ), 'where an adopted Pet\'s page is still linked' );
pm_pl_same( array( 'Outcome Cat B' ), array_column( Purrfect_Match_Success_Stories::entries( 'died', 12 ), 'name' ), 'it shows in the memorial section only' );
// An adopted Pet whose last status was never refreshed is not offered either.
update_post_meta( $P['a'], '_pm_pl_status', 'adoptable' );
pm_pl_true( ! in_array( 'Outcome Cat A', array_column( Purrfect_Match_Pet_Pages::cards(), 'name' ), true ), 'an adopted Pet is never a Card, whatever status is stored' );
update_post_meta( $P['a'], '_pm_pl_status', 'adopted' );
// One staff publish again after an outcome Pawlytics didn't make clear is theirs to list.
$GLOBALS['pm_wp']['posts'][ $P['d'] ]['post_status'] = 'publish';
pm_pl_true( in_array( 'Outcome Cat D', array_column( Purrfect_Match_Pet_Pages::cards(), 'name' ), true ), 'a Pet staff publish again after an unclear outcome is a Card, as the notice says' );
$GLOBALS['pm_wp']['posts'][ $P['d'] ]['post_status'] = 'draft';
delete_post_meta( $P['b'], '_pm_pl_needs_foster' );
$GLOBALS['pm_wp']['posts'][ $P['b'] ]['post_status'] = 'draft';

// Staff decide: publishing or trashing clears the open decision; other changes don't.
$out = new Purrfect_Match_Pet_Outcomes();
$post_obj = (object) array( 'ID' => $P['c'], 'post_type' => 'pm_pet' );
$out->clear_decision( 'draft', 'draft', $post_obj );
$out->clear_decision( 'draft', 'publish', $post_obj ); // The sync taking a page down.
$out->clear_decision( 'pending', 'draft', $post_obj );
pm_pl_same( 'transferred', get_post_meta( $P['c'], '_pm_pl_decision', true ), 'saving a draft or sending it for review doesn\'t settle the decision' );
$out->clear_decision( 'publish', 'draft', (object) array( 'ID' => $P['c'], 'post_type' => 'post' ) );
pm_pl_same( 'transferred', get_post_meta( $P['c'], '_pm_pl_decision', true ), 'nor does another kind of post' );
$out->clear_decision( 'publish', 'draft', $post_obj );
pm_pl_same( '', get_post_meta( $P['c'], '_pm_pl_decision', true ), 'publishing settles it' );
$out->clear_decision( 'trash', 'draft', (object) array( 'ID' => $P['d'], 'post_type' => 'pm_pet' ) );
pm_pl_same( 1 + 0, 1 + Purrfect_Match_Pet_Outcomes::decision_count(), 'trashing settles it' );

// The staff list and notice.
$GLOBALS['pm_wp']['posts'][ $P['c'] ]['post_status'] = 'draft';
update_post_meta( $P['c'], '_pm_pl_decision', 'transferred' );
$views = $out->add_view( array( 'all' => 'All' ) );
pm_pl_true( isset( $views['pm_decision'] ) && false !== strpos( $views['pm_decision'], 'Needs a decision (1)' ) && false !== strpos( $views['pm_decision'], 'pm_decision=1' ), 'the Pets list offers "Needs a decision" with its count' );
update_post_meta( $P['c'], '_pm_pl_decision', '' );
delete_post_meta( $P['c'], '_pm_pl_decision' );
pm_pl_same( array( 'all' => 'All' ), $out->add_view( array( 'all' => 'All' ) ), 'and only while something needs one' );
update_post_meta( $P['c'], '_pm_pl_decision', 'transferred' );
$GLOBALS['pm_wp']['is_admin'] = true;
$_GET[ Purrfect_Match_Pet_Outcomes::QUERY_VAR ] = '1';
$fake_query = new class() {
	public $set = array();
	public function is_main_query() { return true; }
	public function get( $key ) { return 'pm_pet'; }
	public function set( $key, $value ) { $this->set[ $key ] = $value; }
};
$out->filter_list( $fake_query );
pm_pl_same( 'EXISTS', $fake_query->set['meta_query'][0]['compare'] ?? null, 'the list can be limited to Pets needing a decision' );
unset( $_GET[ Purrfect_Match_Pet_Outcomes::QUERY_VAR ] );
$fake_query->set = array();
$out->filter_list( $fake_query );
pm_pl_same( array(), $fake_query->set, 'and is not limited otherwise' );
$GLOBALS['pm_wp']['is_admin'] = false;
$_GET[ Purrfect_Match_Pet_Outcomes::QUERY_VAR ] = '1';
$out->filter_list( $fake_query );
pm_pl_same( array(), $fake_query->set, 'and never on the public site' );
unset( $_GET[ Purrfect_Match_Pet_Outcomes::QUERY_VAR ] );
$GLOBALS['pm_wp']['is_admin'] = true;
$GLOBALS['pm_wp']['is_admin'] = false;
$GLOBALS['pm_wp']['caps'] = array( 'edit_pages' );
$GLOBALS['pm_wp']['screen'] = 'edit-pm_pet';
ob_start();
$out->notice();
$notice = ob_get_clean();
pm_pl_true( false !== strpos( $notice, 'notice-warning' ) && false !== strpos( $notice, 'unpublished until you decide' ), 'the Pets list says so' );
$GLOBALS['pm_wp']['screen'] = 'dashboard';
ob_start();
$out->notice();
pm_pl_same( '', ob_get_clean(), 'and only there' );
$GLOBALS['pm_wp']['screen'] = '';
$GLOBALS['pm_wp']['caps'] = array( 'manage_options' );
delete_post_meta( $P['c'], '_pm_pl_decision' );

// Open Applications naming a Pet that died are flagged to staff; closed ones aren't; nothing is sent.
$mk_app = function ( $status, array $pets ) {
	$id = wp_insert_post( array( 'post_type' => 'pm_application', 'post_status' => 'publish', 'post_title' => 'App' ) );
	update_post_meta( $id, Purrfect_Match_Applications::META_STATUS, $status );
	update_post_meta( $id, Purrfect_Match_Applications::META_PETS, $pets );
	return $id;
};
$died_pet = array( 'id' => $o['b']['id'], 'name' => 'Outcome Cat B' );
$live_pet = array( 'id' => $o['e']['id'], 'name' => 'Outcome Cat E' );
$adm = new Purrfect_Match_Application_Admin();
$show = function ( $app ) use ( $adm ) {
	ob_start();
	$adm->column( 'pm_pets', $app );
	return ob_get_clean();
};
$flag = 'no longer available: check before replying';
pm_pl_true( false !== strpos( $show( $mk_app( 'new', array( $died_pet, $live_pet ) ) ), $flag ) && false !== strpos( $show( $mk_app( 'in_review', array( $died_pet ) ) ), $flag ) && false !== strpos( $show( $mk_app( 'approved', array( $died_pet ) ) ), $flag ), 'an open Application naming a Pet that died in care is flagged to staff' );
pm_pl_true( false === strpos( $show( $mk_app( 'declined', array( $died_pet ) ) ), $flag ) && false === strpos( $show( $mk_app( 'withdrawn', array( $died_pet ) ) ), $flag ), 'a closed one is not' );
pm_pl_true( false === strpos( $show( $mk_app( 'new', array( $live_pet ) ) ), $flag ), 'nor one naming only living Pets' );
pm_pl_same( array(), $GLOBALS['pm_wp']['mail'], 'and nothing is emailed to anyone' );

// A Pet listed again, or whose outcome was corrected, stops flagging Applications.
pm_pl_same( array( $o['b']['id'] ), Purrfect_Match_Pet_Outcomes::died_ids(), 'the Pet that died is flagged' );
$serve_gone( array( $o['e'], $o['b'] ) );
$gone_b = $gone_records['b'];
Purrfect_Match_Pawlytics_Sync::run();
pm_pl_same( array( array(), '' ), array( Purrfect_Match_Pet_Outcomes::died_ids(), get_post_meta( $P['b'], '_pm_pl_outcome', true ) ), 'a Pet that is listed again is no longer flagged' );
$serve_gone( array( $o['e'] ) );
Purrfect_Match_Pawlytics_Sync::run();
pm_pl_same( array( $o['b']['id'] ), Purrfect_Match_Pet_Outcomes::died_ids(), '(and flagged again if it dies again)' );
$GLOBALS['pm_wp']['posts'][ $P['b'] ]['post_status'] = 'publish';
delete_post_meta( $P['b'], '_pm_pl_outcome' );
$gone_records['b'] = pm_pl_record( $o['b']['id'], 'Outcome Cat B', 'adopted' );
$serve_gone = function ( array $keep ) use ( $gone_records ) {
	$pets = array();
	foreach ( $gone_records as $rec ) {
		$pets[ $rec['id'] ] = $rec;
	}
	pm_pl_serve( pm_o_pets( $keep ), array(), array( 'pets' => $pets ) );
};
$serve_gone( array( $o['e'] ) );
Purrfect_Match_Pawlytics_Sync::run();
pm_pl_same( array(), Purrfect_Match_Pet_Outcomes::died_ids(), 'a Pet whose outcome is corrected to another stops being flagged' );

// Staff can see the outcome and history on the Pet screen.
$out_box = new Purrfect_Match_Pet_Outcomes();
$box = function ( $id ) use ( $out_box ) {
	ob_start();
	$out_box->render_history( (object) array( 'ID' => $id ) );
	return ob_get_clean();
};
$GLOBALS['pm_wp']['meta'][ $P['a'] ]['_pm_pl_history'] = array( array( array( 'event' => 'returned', 'time' => 1700000000 ), array( 'event' => 'other', 'time' => 1 ) ) );
pm_pl_true( false !== strpos( $box( $P['a'] ), 'Returned to the rescue on 2023-11-14' ) && 1 === substr_count( $box( $P['a'] ), 'Returned to the rescue' ), 'a Pet that returned shows when, and that its old Success story is held back' );
unset( $GLOBALS['pm_wp']['meta'][ $P['a'] ]['_pm_pl_history'] );
pm_pl_true( false !== strpos( $box( $P['e'] ), 'Nothing to report' ), 'a Pet with nothing to report says so' );
update_post_meta( $P['c'], '_pm_pl_outcome', 'other' );
update_post_meta( $P['c'], '_pm_pl_decision', '<b>transferred</b>' );
$shown = $box( $P['c'] );
pm_pl_true( false !== strpos( $shown, 'Pawlytics said: &lt;b&gt;transferred&lt;/b&gt;' ) && false === strpos( $shown, '<b>' ), 'it shows what Pawlytics said, escaped' );
delete_post_meta( $P['c'], '_pm_pl_outcome' );
delete_post_meta( $P['c'], '_pm_pl_decision' );
$GLOBALS['pm_wp']['meta_boxes'] = array();
$out_box->add_meta_boxes();
pm_pl_true( isset( $GLOBALS['pm_wp']['hooks']['add_meta_boxes_pm_pet'] ), 'the box is registered on the Pet screen' );

// A Pet removed from Pawlytics with no outcome: unpublished, not on the decision list.
$o_gone = pm_pl_record( 'f9000000-0000-4000-8000-000000000009', 'Outcome Cat Gone' );
pm_pl_serve( pm_o_pets( array( $o['e'], $o_gone ) ), array(), array( 'pets' => array() ) );
Purrfect_Match_Pawlytics_Sync::run();
$post_gone = pm_pl_post_for( $o_gone['id'] );
pm_pl_serve( pm_o_pets( array( $o['e'] ) ), array(), array( 'pets' => array() ) );
$run = Purrfect_Match_Pawlytics_Sync::run();
pm_pl_same( array( 'draft', 'removed', '', 1 ), array( $GLOBALS['pm_wp']['posts'][ $post_gone ]['post_status'], get_post_meta( $post_gone, '_pm_pl_outcome', true ), get_post_meta( $post_gone, '_pm_pl_decision', true ), $run['unpublished'] ), 'a Pet Pawlytics no longer knows (404) is unpublished, never deleted, and needs no decision' );

// Returned to the rescue: an adopted Pet listed again.
pm_pl_serve( pm_o_pets( array( $o['e'], $o['a'] ) ), array(), array( 'pets' => array() ) );
$run = Purrfect_Match_Pawlytics_Sync::run();
pm_pl_same( array( 'publish', '', '1', 1 ), array( $GLOBALS['pm_wp']['posts'][ $P['a'] ]['post_status'], get_post_meta( $P['a'], '_pm_pl_outcome', true ), get_post_meta( $P['a'], '_pm_pl_success_held', true ), $run['updated'] ), 'an adopted Pet that returns is listed again, its outcome forgotten and its old Success story held back' );
$history = get_post_meta( $P['a'], '_pm_pl_history', true );
pm_pl_same( 'returned', $history[0]['event'], 'and staff can see the history' );
list( , $config_back ) = pm_pl_render();
pm_pl_true( in_array( 'Outcome Cat A', array_column( $config_back['pets'], 'name' ), true ), 'it is a Card again, with its Story' );
$run = Purrfect_Match_Pawlytics_Sync::run();
pm_pl_same( 1, count( $get = get_post_meta( $P['a'], '_pm_pl_history', true ) ), 'a second sync adds no history' );
// An unknown outcome later listed again comes back and the decision closes.
pm_pl_serve( pm_o_pets( array( $o['e'], $o['d'] ) ), array(), array( 'pets' => array() ) );
Purrfect_Match_Pawlytics_Sync::run();
pm_pl_same( array( 'publish', '', '' ), array( $GLOBALS['pm_wp']['posts'][ $P['d'] ]['post_status'], get_post_meta( $P['d'], '_pm_pl_decision', true ), get_post_meta( $P['d'], '_pm_pl_outcome', true ) ), 'a Pet that was left for a decision and is listed again comes back, decision closed' );

// A staff draft that is also gone is not looked up or marked.
$GLOBALS['pm_wp']['posts'][ $P['e'] ]['post_status'] = 'draft';
pm_pl_serve( pm_o_pets( array( $o['a'], $o['d'] ) ), array(), array( 'pets' => array() ) );
Purrfect_Match_Pawlytics_Sync::run();
pm_pl_true( ! in_array( '/pets/' . rawurlencode( $o['e']['id'] ), pm_s4_urls(), true ) && '' === get_post_meta( $P['e'], '_pm_pl_outcome', true ), 'a Pet staff drafted that is also gone is neither looked up nor marked' );
$GLOBALS['pm_wp']['posts'][ $P['e'] ]['post_status'] = 'publish';

// Only a few look-ups a run.
$many_records = array();
for ( $i = 10; $i < 40; $i++ ) {
	$many_records[] = pm_pl_record( 'aa0000' . $i . '-0000-4000-8000-0000000000' . $i, 'Bulk ' . $i );
}
pm_pl_serve( pm_o_pets( $many_records ), array(), array( 'pets' => array() ) );
Purrfect_Match_Pawlytics_Sync::run();
pm_pl_serve( pm_o_pets( array() ), array(), array( 'pets' => array() ) );
Purrfect_Match_Pawlytics_Sync::run();
pm_pl_same( 25, count( array_filter( pm_s4_urls(), function ( $u ) { return 0 === strpos( $u, '/pets/' ); } ) ), 'at most 25 missing Pets are looked up in one run (the rest wait for the next)' );

// A Pet back from an unknown outcome is not "returned after adoption": no held story, no history.
pm_pl_same( array( '', array() ), array( get_post_meta( $P['d'], '_pm_pl_success_held', true ), get_post_meta( $P['d'], '_pm_pl_history' ) ), 'only an adopted Pet that returns has its Success story held and a history entry' );

// Adopted, then "in care" (or any other word), then listed again: still a return.
$lc = pm_pl_record( 'f7000000-0000-4000-8000-000000000007', 'Left Care' );
pm_s4_fresh( pm_o_pets( array( $lc ) ) );
$post_lc = pm_pl_post_for( $lc['id'] );
$pending = function () { return in_array( 'f7000000-0000-4000-8000-000000000007', Purrfect_Match_Applications::pending_pet_ids(), true ); };
$approve_lc = function ( $time ) use ( $lc ) {
	$id = wp_insert_post( array( 'post_type' => 'pm_application', 'post_status' => 'private', 'post_title' => 'A' ) );
	update_post_meta( $id, Purrfect_Match_Applications::META_TYPE, 'adoption' );
	update_post_meta( $id, Purrfect_Match_Applications::META_STATUS, 'approved' );
	update_post_meta( $id, Purrfect_Match_Applications::META_STATUS_LOG, array( array( 'status' => 'new', 'user' => 0, 'time' => $time + 500 ), array( 'status' => 'approved', 'user' => 1, 'time' => $time ) ) );
	add_post_meta( $id, Purrfect_Match_Applications::META_PET_ID, $lc['id'] );
	( new Purrfect_Match_Applications() )->refresh_pending();
	return $id;
};
$app_lc = $approve_lc( time() - 60 );
pm_pl_true( $pending(), 'an approved Application holds its Pet' );
Purrfect_Match_Pet_Outcomes::apply( $post_lc, 'adopted' );
update_post_meta( $post_lc, Purrfect_Match_Success_Stories::META_TEXT, 'Happy at home.' );
update_post_meta( $post_lc, Purrfect_Match_Success_Stories::META_STATUS, 'publish' );
pm_pl_same( 'Happy at home.', Purrfect_Match_Success_Stories::published_story( $post_lc ), 'an adopted Pet shows its Success story' );
Purrfect_Match_Pet_Outcomes::apply( $post_lc, 'unknown', 'in care' );
pm_pl_same( '', Purrfect_Match_Success_Stories::published_story( $post_lc ), 'the story is held as soon as the Pet is no longer adopted' );
pm_pl_true( Purrfect_Match_Pet_Outcomes::listed_again( $post_lc ), 'then it is listed again' );
pm_pl_same( array( '1', 'returned', '' ), array( get_post_meta( $post_lc, '_pm_pl_success_held', true ), get_post_meta( $post_lc, '_pm_pl_history', true )[0]['event'], get_post_meta( $post_lc, '_pm_pl_left_adopted', true ) ), 'as a return: staff see why the story is held, and the history' );
pm_pl_true( ! $pending(), 'and the Application approved before it came back no longer holds it' );
Purrfect_Match_Pet_Outcomes::apply( $post_lc, 'unknown', 'in care' );
Purrfect_Match_Pet_Outcomes::listed_again( $post_lc );
pm_pl_same( 1, count( get_post_meta( $post_lc, '_pm_pl_history', true ) ), 'a later spell in care is not another return' );
$approve_lc( time() + 60 );
pm_pl_true( $pending(), 'a new approval after the return does hold it' );
$GLOBALS['pm_wp']['posts'][ $post_lc ]['post_status'] = 'draft';
update_post_meta( max( array_keys( $GLOBALS['pm_wp']['posts'] ) ), Purrfect_Match_Applications::META_STATUS, 'declined' );
( new Purrfect_Match_Applications() )->refresh_pending();
pm_pl_true( ! $pending(), 'an unpublished Pet\'s return still counts' );
Purrfect_Match_Pet_Outcomes::apply( $post_lc, 'adopted' );
Purrfect_Match_Pet_Outcomes::apply( $post_lc, 'unknown', 'x' );
Purrfect_Match_Pet_Outcomes::apply( $post_lc, 'adopted' );
pm_pl_same( '', get_post_meta( $post_lc, '_pm_pl_left_adopted', true ), 'adopted again: no return is waiting to be recorded' );
delete_post_meta( $post_lc, '_pm_pl_success_held' );
update_post_meta( $post_lc, Purrfect_Match_Success_Stories::META_STATUS, 'publish' );
Purrfect_Match_Pet_Outcomes::apply( $post_lc, 'unknown', 'x' );
Purrfect_Match_Pet_Outcomes::apply( $post_lc, 'adopted' );
ob_start();
( new Purrfect_Match_Success_Stories() )->render_box( (object) array( 'ID' => $post_lc ) );
pm_pl_true( false !== strpos( ob_get_clean(), 'held as a draft' ), 'and staff are told why its story is a draft again' );

// A Pet staff delete for good stays off the site.
$del = pm_pl_record( 'f6000000-0000-4000-8000-000000000006', 'Deleted Here' );
$kept_hooks = $GLOBALS['pm_wp']['hooks'];
$GLOBALS['pm_wp']['hooks'] = array();
( new Purrfect_Match_Pawlytics_Sync() )->hooks();
pm_s4_fresh( pm_o_pets( array( $lc, $del ) ) );
$post_del = pm_pl_post_for( $del['id'] );
$GLOBALS['pm_wp']['posts'][ $post_del ]['post_status'] = 'trash';
Purrfect_Match_Pawlytics_Sync::run();
pm_pl_same( array(), Purrfect_Match_Pawlytics_Sync::deleted_ids(), 'a trashed Pet is not deleted yet' );
wp_delete_post( $post_del, true );
$not_pet = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'x' ) );
update_post_meta( $not_pet, '_pm_pl_id', 'not-a-pet' );
wp_delete_post( $not_pet, true );
pm_pl_same( array( $del['id'] ), Purrfect_Match_Pawlytics_Sync::deleted_ids(), 'emptying the trash remembers the Pet (and only Pets)' );
$run = Purrfect_Match_Pawlytics_Sync::run();
pm_pl_same( array( true, 0, false ), array( $run['ok'], $run['created'], (bool) pm_pl_post_for( $del['id'] ) ), 'the next full sync does not create it again' );
ob_start();
Purrfect_Match_Pawlytics_Sync::render_sync_controls();
$del_html = ob_get_clean();
pm_pl_true( 1 === preg_match( '#1 Pet deleted on this site is left out.*<a href="[^"]*pm_bring_back=1[^"]*">#', $del_html ), 'settings say so, with a way back' );
$GLOBALS['pm_wp']['caps'] = array( 'manage_options' );
pm_pl_true( is_wp_error( Purrfect_Match_Pawlytics_Sync::sync_request( array( 'pm_bring_back' => '1' ) ) ) && 1 === count( Purrfect_Match_Pawlytics_Sync::deleted_ids() ), 'which needs the nonce' );
Purrfect_Match_Pawlytics_Sync::sync_request( array( 'pm_bring_back' => '1', '_wpnonce' => 'nonce:pm_pawlytics_sync' ) );
pm_pl_same( array( array(), true ), array( Purrfect_Match_Pawlytics_Sync::deleted_ids(), (bool) pm_pl_post_for( $del['id'] ) ), 'and brings the Pet back' );
ob_start();
Purrfect_Match_Pawlytics_Sync::render_sync_controls();
pm_pl_true( false === strpos( ob_get_clean(), 'pm_bring_back' ), 'then there is nothing to say' );
$GLOBALS['pm_wp']['hooks'] = $kept_hooks;

// The applicant's confirmation names Pets from this site's own pages, never as typed.
$mail_for = function ( array $pets ) {
	$GLOBALS['pm_wp']['mail']       = array();
	$GLOBALS['pm_wp']['transients'] = array();
	Purrfect_Match_Application_Emails::send_new( 1, 'adoption', $pets, array( 'first_name' => 'Sam', 'last_name' => 'R', 'email' => 'sam@example.test' ) );
	return end( $GLOBALS['pm_wp']['mail'] )['message'];
};
$GLOBALS['pm_wp']['posts'][ $post_lc ]['post_status'] = 'publish';
$named = $mail_for( array( array( 'id' => $del['id'], 'name' => 'Call 555-0100' ), array( 'id' => $lc['id'], 'name' => 'x' ) ) );
pm_pl_true( false !== strpos( $named, 'adopt Deleted Here, Left Care. ' ) && false === strpos( $named, '555' ), 'listed Pets are named as the site names them' );
pm_pl_true( false !== strpos( $mail_for( array( array( 'id' => $del['id'], 'name' => 'x' ), array( 'id' => 'nope', 'name' => 'Call 555-0100' ) ) ), 'adopt the pets you chose. ' ), 'if any isn\'t listed, none is named' );

// Setup is judged by the chosen source.
$setup = function ( array $o ) use ( $base ) {
	unset( $GLOBALS['pm_wp']['options'][ Purrfect_Match_Settings::OPTION ] ); // A blank key keeps the saved one.
	pm_wp_save_settings( $o + array( 'organization' => '' ) + $base );
	$GLOBALS['pm_wp']['screen'] = 'dashboard';
	ob_start();
	Purrfect_Match::instance()->maybe_setup_notice();
	return ob_get_clean();
};
pm_pl_same( '', $setup( array( 'listing_source' => 'pawlytics', 'pawlytics_key' => $KEY ) ), 'Pawlytics with a key needs no Petfinder ID' );
$nag = $setup( array( 'listing_source' => 'pawlytics', 'pawlytics_key' => '', 'organization' => 'XY1234' ) );
pm_pl_true( false !== strpos( $nag, 'Pawlytics API key' ) && false === strpos( $nag, 'Petfinder' ), 'without one it asks for the key, whatever the Petfinder ID' );
pm_pl_true( false !== strpos( $setup( array( 'listing_source' => 'petfinder', 'pawlytics_key' => $KEY ) ), 'Petfinder organization ID' ), 'Petfinder still needs its ID' );
pm_pl_same( '', $setup( array( 'listing_source' => 'petfinder', 'organization' => 'XY1234' ) ), 'and is ready with one' );
pm_wp_save_settings( $base + array( 'listing_source' => 'pawlytics', 'pawlytics_key' => $KEY ) );

// The change feed settles outcomes too.
$fresh = pm_pl_record( 'f8000000-0000-4000-8000-000000000008', 'Feed Outcome', 'adoptable' );
pm_s4_fresh( pm_o_pets( array( $fresh ) ) );
$post_f = pm_pl_post_for( $fresh['id'] );
foreach ( array(
	'adopted'     => array( 'publish', 'adopted' ),
	'deceased'    => array( 'draft', 'died' ),
	'transferred' => array( 'draft', 'other' ),
	'weird'       => array( 'draft', 'unknown' ),
	''            => array( 'publish', '' ),
	'In_Foster'   => array( 'publish', '' ),
) as $status => $expect ) {
	$GLOBALS['pm_wp']['posts'][ $post_f ]['post_status'] = 'publish';
	delete_post_meta( $post_f, '_pm_pl_outcome' );
	delete_post_meta( $post_f, '_pm_pl_decision' );
	$rec = pm_pl_record( $fresh['id'], 'Feed Outcome', $status );
	pm_pl_serve( pm_o_pets( array( $fresh ) ), array(), $mk_feed( array( array( array( 'resource' => 'pet', 'id' => $fresh['id'] ) ) ), array( $fresh['id'] => $rec ) ) );
	$GLOBALS['pm_wp']['options'][ PM_S4_CURSOR ] = array( 'cursor' => 'f0', 'full' => time() );
	Purrfect_Match_Pawlytics_Sync::run_scheduled();
	pm_pl_same( $expect, array( $GLOBALS['pm_wp']['posts'][ $post_f ]['post_status'], get_post_meta( $post_f, '_pm_pl_outcome', true ) ), 'a change-feed record with status "' . $status . '" is settled as ' . ( $expect[1] ?: 'nothing' ) );
	if ( 'In_Foster' === $status ) {
		pm_pl_same( 'in-foster', get_post_meta( $post_f, '_pm_pl_status', true ), 'and a listed record from the feed is written, its status in the table\'s wording' );
	}
}

// Via the feed: a memorial staff published stays, a trashed page is left alone, and every Pet that died is remembered.
unset( $GLOBALS['pm_wp']['options'][ Purrfect_Match_Pet_Outcomes::DIED_OPTION ] );
$memo = pm_pl_record( 'f7000000-0000-4000-8000-000000000007', 'Memorial Cat', 'adoptable' );
$memo2 = pm_pl_record( 'f6000000-0000-4000-8000-000000000006', 'Second Cat', 'adoptable' );
pm_s4_fresh( pm_o_pets( array( $memo, $memo2 ) ) );
$post_m = pm_pl_post_for( $memo['id'] );
$post_m2 = pm_pl_post_for( $memo2['id'] );
$died_feed = function ( $rec ) use ( $mk_feed ) {
	pm_pl_serve( pm_o_pets( array() ), array(), $mk_feed( array( array( array( 'resource' => 'pet', 'id' => $rec['id'] ) ) ), array( $rec['id'] => $rec ) ) );
	$GLOBALS['pm_wp']['options'][ PM_S4_CURSOR ] = array( 'cursor' => 'f0', 'full' => time() );
	Purrfect_Match_Pawlytics_Sync::run_scheduled();
};
$died_feed( pm_pl_record( $memo['id'], 'Memorial Cat', 'deceased' ) );
$died_feed( pm_pl_record( $memo2['id'], 'Second Cat', 'deceased' ) );
pm_pl_same( array( $memo['id'], $memo2['id'] ), Purrfect_Match_Pet_Outcomes::died_ids(), 'every Pet that died is remembered, not only the latest' );
$GLOBALS['pm_wp']['posts'][ $post_m ]['post_status'] = 'publish';
$died_feed( pm_pl_record( $memo['id'], 'Memorial Cat', 'deceased' ) );
pm_pl_same( 'publish', $GLOBALS['pm_wp']['posts'][ $post_m ]['post_status'], 'a memorial staff published stays up when the feed names the Pet again' );
$GLOBALS['pm_wp']['posts'][ $post_m2 ]['post_status'] = 'trash';
delete_post_meta( $post_m2, '_pm_pl_outcome' );
$died_feed( pm_pl_record( $memo2['id'], 'Second Cat', 'transferred' ) );
pm_pl_same( array( 'trash', '' ), array( $GLOBALS['pm_wp']['posts'][ $post_m2 ]['post_status'], get_post_meta( $post_m2, '_pm_pl_outcome', true ) ), 'a page staff trashed is left exactly as it is' );

/* ---- Ticket 06: structured data on Pet pages ----------------------------------------- */

$tricky = pm_pl_record( 'f5000000-0000-4000-8000-000000000005', "Tricky </script><b>Cat</b> & 'Co' \"Q\"", 'adoptable', array( 'pet' => array( 'description' => "Loves naps </script><script>alert(1)</script> & sun.\nSecond line." ) ) );
$plain  = pm_pl_record( 'f4000000-0000-4000-8000-000000000004', 'Plain Dog', 'adoptable', array( 'pet' => array( 'species' => 'dog', 'images' => array() ) ) );
pm_s4_fresh( pm_o_pets( array( $tricky, $plain ) ) );
pm_wp_save_settings( $base + array( 'listing_source' => 'pawlytics', 'pawlytics_key' => $KEY, 'org_name' => 'Example Rescue', 'org_website' => 'https://rescue.example.test/', 'seo' => 1 ) );
$post_t = pm_pl_post_for( $tricky['id'] );
$post_p = pm_pl_post_for( $plain['id'] );
$pages  = new Purrfect_Match_Pet_Pages();
$head   = function ( $id, $singular = 'pm_pet' ) use ( $pages ) {
	$GLOBALS['pm_wp']['query'] = array( 'singular' => $singular, 'id' => $id, 'loop' => false );
	ob_start();
	$pages->print_structured_data();
	$GLOBALS['pm_wp']['query'] = array();
	return ob_get_clean();
};
pm_pl_true( isset( $GLOBALS['pm_wp']['hooks']['wp_head'] ), 'structured data is printed from wp_head' );

$out = $head( $post_t );
pm_pl_true( 1 === preg_match( '#^<script type="application/ld\+json">(.*)</script>\n$#s', $out, $m ), 'a published Pet page gets one JSON-LD block' );
$body = $m[1];
pm_pl_true( false === strpbrk( $body, '<>&\'' ) && false === stripos( $body, '</script' ), 'markup characters inside it are escaped, so nothing in a name or Story can end the script element' );
$ld = json_decode( $body, true );
pm_pl_true( is_array( $ld ) && JSON_ERROR_NONE === json_last_error(), 'it is valid JSON' );
pm_pl_same( 'https://schema.org', $ld['@context'], 'with the schema.org context' );
list( $page, $crumbs ) = $ld['@graph'];
pm_pl_same( array( 'WebPage', get_permalink( $post_t ), get_permalink( $post_t ) ), array( $page['@type'], $page['@id'], $page['url'] ), 'the page is a WebPage at its own address' );
$about = $page['about'];
pm_pl_same( 'Thing', $about['@type'], 'about a Thing (schema.org has no Pet type)' );
pm_pl_same( "Tricky </script><b>Cat</b> & 'Co' \"Q\"", $about['name'], 'named as the Pet is, as plain text (the escaping is undone by any JSON reader)' );
pm_pl_same( $page['name'], $about['name'], 'the page has the same name' );
pm_pl_same( array( $tricky['id'], 'https://www.wikidata.org/wiki/Q146' ), array( $about['identifier'], $about['additionalType'] ), 'with its identifier and its species as a URL (Wikidata\'s "house cat")' );
pm_pl_same( array( $page['url'] . '#breadcrumb', $page['url'] . '#breadcrumb' ), array( $page['breadcrumb']['@id'], $crumbs['@id'] ), 'the page points to its breadcrumb trail' );
pm_pl_same( array( 'https://img.example.test/1-1080.jpg', 'https://img.example.test/2-1080.jpg' ), $about['image'], 'and its photos in order, largest size' );
pm_pl_same( 'Loves naps </script><script>alert(1)</script> & sun. Second line.', $about['description'], 'its description is the Story as plain text, on one line' );
pm_pl_same( array( 'AnimalShelter', 'Example Rescue', 'https://rescue.example.test/' ), array( $page['publisher']['@type'], $page['publisher']['name'], $page['publisher']['url'] ), 'the organization is the publisher' );
pm_pl_same( 'BreadcrumbList', $crumbs['@type'], 'and a breadcrumb trail' );
pm_pl_same( array( array( 1, 'https://site.example.test/' ), array( 2, $page['url'] ) ), array_map( function ( $c ) { return array( $c['position'], $c['item'] ); }, $crumbs['itemListElement'] ), 'from the home page to the Pet page' );
pm_pl_true( false === strpos( $out, 'SENTINEL' ) && false === strpos( $out, 'foster' ), 'no sensitive field reaches the markup' );

// A long Story is cut; a summary staff wrote wins.
$GLOBALS['pm_wp']['posts'][ $post_t ]['post_content'] = str_repeat( 'word ', 200 );
pm_pl_true( strlen( Purrfect_Match_Pet_Pages::structured_data( $post_t )['@graph'][0]['description'] ) <= 300, 'a long Story is cut to a short description' );
$GLOBALS['pm_wp']['posts'][ $post_t ]['post_excerpt'] = 'Staff <i>summary</i>.';
pm_pl_same( 'Staff summary.', Purrfect_Match_Pet_Pages::structured_data( $post_t )['@graph'][0]['description'], 'a summary staff wrote is used, as plain text' );

// Photos: web links only, at most ten; none means no image property.
$GLOBALS['pm_wp']['meta'][ $post_t ]['_pm_pl_images'] = array( array_merge( array( array( 'url_1080' => 'ftp://img.example.test/x.jpg', 'url_640' => 'https://img.example.test/x-640.jpg' ) ), array_fill( 0, 12, array( 'url_256' => 'https://img.example.test/s.jpg' ) ) ) );
// A shared Pet page has a picture.
$share = function ( $id, $singular = 'pm_pet' ) use ( $pages ) {
	$GLOBALS['pm_wp']['query'] = array( 'singular' => $singular, 'id' => $id, 'loop' => false );
	ob_start();
	$pages->print_share_image();
	$GLOBALS['pm_wp']['query'] = array();
	return ob_get_clean();
};
$kept_images = get_post_meta( $post_t, '_pm_pl_images', true );
$kept_title  = $GLOBALS['pm_wp']['posts'][ $post_t ]['post_title'];
update_post_meta( $post_t, '_pm_pl_images', array( array( 'url_256' => '', 'url_640' => 'https://img.example.test/1.jpg?w=640&h=2', 'url_1080' => 'javascript:alert(1)' ), array( 'url_1080' => 'https://img.example.test/2.jpg' ) ) );
$GLOBALS['pm_wp']['posts'][ $post_t ]['post_title'] = esc_html( 'Salt "&" <b>' );
$tags = $share( $post_t );
pm_pl_true( 1 === preg_match( '#<meta property="og:image" content="https://img\.example\.test/1\.jpg\?w=640&(amp;|\#038;)h=2" />#', $tags ) && 1 === substr_count( $tags, 'og:image"' ), 'a Pet page names its first usable photo for sharing' );
pm_pl_true( false !== strpos( $tags, '<meta property="og:image:alt" content="Photo of Salt &quot;&amp;&quot; &lt;b&gt;" />' ), 'described, and escaped once' );
pm_pl_true( false !== strpos( $tags, '<meta name="twitter:card" content="summary_large_image" />' ), 'and shown large' );
pm_pl_same( '', $share( $post_t, 'post' ), 'nothing on other kinds of page' );
$GLOBALS['pm_wp']['posts'][ $post_t ]['post_password'] = 'secret';
pm_pl_same( '', $share( $post_t ), 'nor for a password-protected Pet' );
unset( $GLOBALS['pm_wp']['posts'][ $post_t ]['post_password'] );
$GLOBALS['pm_wp']['posts'][ $post_t ]['post_status'] = 'draft';
pm_pl_same( '', $share( $post_t ), 'nor an unpublished one' );
$GLOBALS['pm_wp']['posts'][ $post_t ]['post_status'] = 'publish';
update_post_meta( $post_t, '_pm_pl_images', array() );
pm_pl_same( '', $share( $post_t ), 'and with no photo there is no tag' );
update_post_meta( $post_t, '_pm_pl_images', $kept_images );
$GLOBALS['pm_wp']['posts'][ $post_t ]['post_title'] = $kept_title;
$share_opts = get_option( Purrfect_Match_Settings::OPTION );
pm_wp_save_settings( array( 'seo' => '' ) + $share_opts );
pm_pl_same( '', $share( $post_t ), 'the SEO setting turns it off' );
pm_wp_save_settings( $share_opts );
pm_pl_true( '' !== $share( $post_t ), 'and on' );
pm_pl_true( in_array( 'print_share_image', array_map( function ( $h ) { return is_array( $h[0] ) ? $h[0][1] : ''; }, $GLOBALS['pm_wp']['hooks']['wp_head'] ), true ), 'it is printed in the head' );

$imgs = Purrfect_Match_Pet_Pages::structured_data( $post_t )['@graph'][0]['about']['image'];
pm_pl_same( array( 10, 'https://img.example.test/x-640.jpg' ), array( count( $imgs ), $imgs[0] ), 'only web photo links, at most ten' );
pm_pl_true( ! isset( Purrfect_Match_Pet_Pages::structured_data( $post_p )['@graph'][0]['about']['image'] ), 'a Pet with no photos has no image' );
pm_pl_same( 'https://www.wikidata.org/wiki/Q144', Purrfect_Match_Pet_Pages::structured_data( $post_p )['@graph'][0]['about']['additionalType'], 'a dog is Wikidata\'s "dog"' );
update_post_meta( $post_p, '_pm_pl_species', 'rabbit' );
pm_pl_true( ! isset( Purrfect_Match_Pet_Pages::structured_data( $post_p )['@graph'][0]['about']['additionalType'] ), 'a species without a known URL is left out rather than written as a bare word' );
update_post_meta( $post_p, '_pm_pl_species', 'dog' );
delete_post_meta( $post_p, '_pm_pl_id' );
pm_pl_true( ! array_key_exists( 'identifier', Purrfect_Match_Pet_Pages::structured_data( $post_p )['@graph'][0]['about'] ), 'no empty identifier' );
update_post_meta( $post_p, '_pm_pl_id', $plain['id'] );
pm_wp_save_settings( $base + array( 'listing_source' => 'pawlytics', 'pawlytics_key' => $KEY, 'org_name' => 'Cats & Dogs "Co"', 'seo' => 1 ) );
pm_pl_same( 'Cats & Dogs "Co"', Purrfect_Match_Pet_Pages::structured_data( $post_p )['@graph'][0]['publisher']['name'], 'the publisher\'s name is kept as plain text, as typed' );

// Without an organization name there is no publisher.
pm_wp_save_settings( $base + array( 'listing_source' => 'pawlytics', 'pawlytics_key' => $KEY, 'seo' => 1 ) );
pm_pl_true( ! isset( Purrfect_Match_Pet_Pages::structured_data( $post_p )['@graph'][0]['publisher'] ), 'without an organization name there is no publisher' );

// Only on published Pet pages, and only with the SEO setting on.
foreach ( array( 'draft', 'pending', 'private', 'trash' ) as $hidden ) {
	$GLOBALS['pm_wp']['posts'][ $post_p ]['post_status'] = $hidden;
	pm_pl_same( array( null, '' ), array( Purrfect_Match_Pet_Pages::structured_data( $post_p ), $head( $post_p ) ), 'a ' . $hidden . ' Pet page has no structured data' );
}
$GLOBALS['pm_wp']['posts'][ $post_p ]['post_status'] = 'publish';
$GLOBALS['pm_wp']['posts'][ $post_p ]['post_password'] = 'secret';
pm_pl_same( array( null, '' ), array( Purrfect_Match_Pet_Pages::structured_data( $post_p ), $head( $post_p ) ), 'a password-protected Pet page has no structured data' );
unset( $GLOBALS['pm_wp']['posts'][ $post_p ]['post_password'] );
update_post_meta( $post_p, '_pm_pl_outcome', 'adopted' );
pm_pl_true( '' !== $head( $post_p ), 'an adopted Pet\'s page (a Success story, still published) keeps its markup' );
pm_pl_same( '', $head( $post_p, 'post' ), 'nothing on other kinds of page' );
pm_pl_same( '', $head( $post_p, '' ), 'nor on archives and the home page' );
$other = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Blog' ) );
pm_pl_same( null, Purrfect_Match_Pet_Pages::structured_data( $other ), 'a post that isn\'t a Pet has none' );
pm_wp_save_settings( $base + array( 'listing_source' => 'pawlytics', 'pawlytics_key' => $KEY, 'seo' => 0 ) );
pm_pl_same( '', $head( $post_p ), 'with the SEO setting off there is none' );
pm_wp_save_settings( $base + array( 'listing_source' => 'pawlytics', 'pawlytics_key' => $KEY ) );

/* ---- Ticket 07: Good-with and Sex filters, real ages, galleries ------------------- */

$NOW = gmmktime( 12, 0, 0, 6, 10, 2026 ); // 10 June 2026, fixed.
foreach ( array(
	'2024-03-05' => array( '2 years, 3 months', 'Young' ),
	'2024-06-10' => array( '2 years', 'Young' ),
	'2025-06-10' => array( '1 year', 'Young' ),
	'2025-06-11' => array( '11 months', 'Baby' ),
	'2026-01-11' => array( '4 months', 'Baby' ),
	'2026-05-10' => array( '1 month', 'Baby' ),
	'2026-06-10' => array( 'Under 1 month', 'Baby' ),
	'2023-06-11' => array( '2 years, 11 months', 'Young' ),
	'2023-06-10' => array( '3 years', 'Adult' ),
	'2018-06-11' => array( '7 years, 11 months', 'Adult' ),
	'2018-06-10' => array( '8 years', 'Senior' ),
	'2026-06-11' => array( '', '' ),
	'not-a-date' => array( '', '' ),
	''           => array( '', '' ),
) as $birth => $expect ) {
	pm_pl_same( $expect, array( Purrfect_Match_Pet_Pages::age_text( $birth, $NOW ), Purrfect_Match_Pet_Pages::age_group( $birth, $NOW ) ), 'born ' . ( '' === $birth ? '(unknown)' : $birth ) . ' is "' . $expect[0] . '", group "' . $expect[1] . '" on 10 June 2026' );
}

$g_a = pm_pl_record( 'e1000000-0000-4000-8000-000000000001', 'Gallery Cat', 'adoptable' ); // dogs yes, cats no, children unknown; born 2024-03-05.
$g_b = pm_pl_record( 'e2000000-0000-4000-8000-000000000002', 'No Birth Cat', 'adoptable', array( 'pet' => array( 'estimated_birth_date' => null, 'gender' => 'Male', 'good_with_dogs' => false, 'good_with_cats' => null, 'good_with_children' => true, 'images' => array() ) ) );
pm_s4_fresh( pm_o_pets( array( $g_a, $g_b ) ) );
$post_ga = pm_pl_post_for( $g_a['id'] );
$post_gb = pm_pl_post_for( $g_b['id'] );
$cards = array();
foreach ( Purrfect_Match_Pet_Pages::cards( 'cat', '{breed} Mix', $NOW ) as $card ) {
	$cards[ $card['name'] ] = $card;
}
pm_pl_same( array( 'Young', '2 years, 3 months', 'Female', array( 'Dogs', 'Children' ) ), array( $cards['Gallery Cat']['age'], $cards['Gallery Cat']['ageText'], $cards['Gallery Cat']['sex'], $cards['Gallery Cat']['good'] ), 'a Card carries its age group (for the filter), its real age, its sex, and who it can live with: dogs yes, cats no, children unknown (still offered)' );
pm_pl_same( array( '', '', 'Male', array( 'Cats', 'Children' ) ), array( $cards['No Birth Cat']['age'], $cards['No Birth Cat']['ageText'], $cards['No Birth Cat']['sex'], $cards['No Birth Cat']['good'] ), 'with no birth date there is no age to show or filter by (Pawlytics gives no age group); a flag that is unknown never hides a Pet' );

// The Widget offers Sex and Good with on a Pawlytics site, and no Size (Pawlytics has none).
pm_wp_save_settings( $base + array( 'listing_source' => 'pawlytics', 'pawlytics_key' => $KEY ) );
list( $html_f, $config_f ) = pm_pl_render();
pm_pl_true( false !== strpos( $html_f, 'data-pm-filter="sex"' ) && false !== strpos( $html_f, 'data-pm-filter="good"' ) && false === strpos( $html_f, 'data-pm-filter="size"' ), 'a Pawlytics Widget offers Sex and Good with filters, and no Size' );
pm_pl_true( false !== strpos( $html_f, 'pm-filters pm-filters-4' ), 'four filters across' );
pm_pl_true( 1 === preg_match( '#<label class="pm-label" for="pm-\d+-sex">Sex</label>#', $html_f ) && 1 === preg_match( '#<label class="pm-label" for="pm-\d+-good">Good with</label>#', $html_f ), 'each with its label' );
pm_pl_same( array( 'Sex', 'Good with' ), array( $config_f['strings']['sex'], $config_f['strings']['goodWith'] ), 'and its Chip wording' );
pm_pl_same( array( 'Female', 'Male' ), $config_f['valueOrder']['sex'], 'and the dropdown order, in the site\'s language' );
pm_wp_save_settings( $base + array( 'listing_source' => 'pawlytics', 'pawlytics_key' => $KEY, 'hide_breed' => 1 ) );
list( $html_hb ) = pm_pl_render();
pm_pl_true( false !== strpos( $html_hb, 'pm-filters pm-filters-3' ) && false === strpos( $html_hb, 'data-pm-filter="breed"' ), 'with breeds hidden, three' );
pm_wp_save_settings( $base + array( 'listing_source' => 'petfinder' ) );
list( $html_pf7, $config_pf7 ) = pm_pl_render();
pm_pl_true( false === strpos( $html_pf7, 'data-pm-filter="sex"' ) && false !== strpos( $html_pf7, 'data-pm-filter="size"' ) && ! isset( $config_pf7['strings']['sex'] ), 'a Petfinder Widget keeps Size and gains nothing' );
pm_wp_save_settings( $base + array( 'listing_source' => 'pawlytics', 'pawlytics_key' => $KEY ) );

// The Pet page: real age, and an accessible gallery.
$GLOBALS['pm_wp']['posts'][ $post_ga ]['post_title'] = 'Gallery <b>Cat</b>';
$GLOBALS['pm_wp']['query'] = array( 'singular' => 'pm_pet', 'id' => $post_ga, 'loop' => true );
$pg = ( new Purrfect_Match_Pet_Pages() )->add_details( '' );
$GLOBALS['pm_wp']['query'] = array();
pm_pl_true( 1 === preg_match( '#<dt>Age</dt><dd>\d+ years?(, \d+ months?)?</dd>#', $pg ), 'the Pet page shows its real age' );
pm_pl_true( 1 === preg_match( '#<ul class="pm-gallery" aria-label="Photos of Gallery &lt;b&gt;Cat&lt;/b&gt;">#', $pg ), 'and a labelled photo gallery (the name escaped)' );
pm_pl_same( 2, substr_count( $pg, '<li><a class="pm-gallery-link"' ), 'with every photo' );
pm_pl_true( 1 === preg_match( '#<a class="pm-gallery-link" href="https://img\.example\.test/1-1080\.jpg"><img src="https://img\.example\.test/1-640\.jpg" srcset="https://img\.example\.test/1-256\.jpg 256w, https://img\.example\.test/1-640\.jpg 640w, https://img\.example\.test/1-1080\.jpg 1080w" sizes="[^"]+" width="640" height="640" alt="Photo 1 of 2 of Gallery &lt;b&gt;Cat&lt;/b&gt;" decoding="async" />#', $pg ), 'in order, each a link to its largest size, with every size offered, its box size fixed (no layout shift) and alt text' );
pm_pl_true( 1 === preg_match( '#alt="Photo 2 of 2 of [^"]*" loading="lazy"#', $pg ), 'later photos load lazily (the first doesn\'t)' );
pm_pl_true( false !== strpos( $pg, '<span class="pm-sr-only"> (full size)</span></a>' ), 'and each link says where it goes' );
$GLOBALS['pm_wp']['meta'][ $post_ga ]['_pm_pl_images'] = array( array( array( 'url_256' => 'javascript:alert(1)', 'url_640' => 'ftp://x.test/a.jpg' ), array( 'url_256' => 'https://img.example.test/only-256.jpg' ) ) );
$pg2 = Purrfect_Match_Pet_Pages::gallery_html( $post_ga );
pm_pl_true( 1 === substr_count( $pg2, '<li>' ) && false === stripos( $pg2, 'javascript' ) && false === strpos( $pg2, 'ftp:' ) && false !== strpos( $pg2, 'src="https://img.example.test/only-256.jpg"' ), 'only web photo links are shown, and a small-only photo still shows' );
pm_pl_same( '', Purrfect_Match_Pet_Pages::gallery_html( $post_gb ), 'a Pet with no photos has no gallery' );

/* ---- Ticket 08: organization details ------------------------------------------------- */

$ORG = array(
	'id'                => 'SENTINEL-org-id',
	'name'              => 'Example <b>Rescue</b> & Friends',
	'about'             => "We rescue cats.\nAnd dogs <i>too</i>.",
	'mission_statement' => 'Every pet a home.',
	'phone'             => '(555) 010-0199',
	'email'             => 'hello@rescue.example.test',
	'website'           => 'https://www.rescue.example.test/',
	'primary_address'   => array( 'address1' => '1 Main St', 'address2' => 'Unit 2', 'city' => 'Springfield', 'state' => 'XY', 'postal_code' => '00001', 'country' => 'US', 'notes' => 'SENTINEL-addr-note' ),
	'logo'              => array( 'url' => 'https://img.example.test/logo.png', 'id' => 'SENTINEL-logo-id' ),
	'locations'         => array( array( 'name' => 'SENTINEL-location', 'phone' => 'SENTINEL-555' ) ),
	'nonprofit_501_c_3' => 'SENTINEL-ein',
	'people'            => array( array( 'email' => 'SENTINEL-person@example.test' ) ),
);
$mapped_org = Purrfect_Match_Pawlytics_Org::map( $ORG );
pm_pl_same(
	array(
		'name'    => 'Example <b>Rescue</b> & Friends',
		'about'   => "We rescue cats.\nAnd dogs <i>too</i>.",
		'mission' => 'Every pet a home.',
		'phone'   => '(555) 010-0199',
		'email'   => 'hello@rescue.example.test',
		'website' => 'https://www.rescue.example.test/',
		'address' => array( 'street' => '1 Main St, Unit 2', 'locality' => 'Springfield', 'region' => 'XY', 'postal' => '00001', 'country' => 'US' ),
		'logo'    => 'https://img.example.test/logo.png',
	),
	$mapped_org,
	'the organization\'s details are copied through an allow-list, as plain text'
);
pm_pl_true( false === strpos( json_encode( $mapped_org ), 'SENTINEL' ), 'nothing else from the answer survives' );
pm_pl_same( 'Example <b>Rescue</b> & Friends', Purrfect_Match_Pawlytics_Org::map( array( 'organization' => $ORG ) )['name'], 'an answer wrapped in "organization" is read too' );
foreach ( array( 'no name' => array( 'about' => 'x' ), 'an empty name' => array( 'name' => '  ' ), 'not a record' => 'x', 'a list name' => array( 'name' => array( 'x' ) ) ) as $why => $bad ) {
	pm_pl_same( null, Purrfect_Match_Pawlytics_Org::map( $bad ), 'an answer with ' . $why . ' gives nothing' );
}
$odd = Purrfect_Match_Pawlytics_Org::map( array( 'name' => 'X', 'email' => 'not an email', 'website' => 'javascript:alert(1)', 'logo' => 'ftp://x.test/l.png', 'primary_address' => '9 Side Rd, Town', 'phone' => array( '1' ) ) );
pm_pl_same( array( '', '', '', array( 'street' => '9 Side Rd, Town' ), '' ), array( $odd['email'], $odd['website'], $odd['logo'], $odd['address'], $odd['phone'] ), 'a bad email, a non-web link or logo, and a phone that isn\'t text are dropped; an address given as text is kept' );
pm_pl_same( array( 'street' => '5 Elm', 'locality' => 'Town', 'postal' => '9' ), Purrfect_Match_Pawlytics_Org::map( array( 'name' => 'X', 'primary_address' => array( 'line1' => '5 Elm', 'locality' => 'Town', 'zip' => '9' ) ) )['address'], 'other common address key names are understood' );

// A full sync keeps the details; an outage or a bad answer keeps the last good copy.
pm_s4_fresh( pm_o_pets( array() ) );
unset( $GLOBALS['pm_wp']['options'][ Purrfect_Match_Pawlytics_Org::OPTION ] );
pm_pl_serve( pm_o_pets( array() ), array(), array( 'pages' => array(), 'org' => array( 200, json_encode( $ORG ) ) ) );
Purrfect_Match_Pawlytics_Sync::run();
$kept_org = get_option( Purrfect_Match_Pawlytics_Org::OPTION );
pm_pl_true( 'Example <b>Rescue</b> & Friends' === $kept_org['name'] && $kept_org['time'] >= time() - 5, 'a full sync keeps the organization\'s details, with the time' );
pm_pl_true( false === strpos( json_encode( $GLOBALS['pm_wp']['options'] ), 'SENTINEL' ), 'and nothing else from the answer is stored' );
foreach ( array( 'an outage' => array( 503, '' ), 'a rate limit' => array( 429, '' ), 'an answer without a name' => array( 200, '{"about":"x"}' ), 'an unreadable answer' => array( 200, 'nope' ) ) as $why => $answer ) {
	pm_pl_serve( pm_o_pets( array() ), array(), array( 'pages' => array(), 'org' => $answer ) );
	unset( $GLOBALS['pm_wp']['options'][ Purrfect_Match_Pawlytics_Sync::RETRY_OPTION ] );
	$run = Purrfect_Match_Pawlytics_Sync::run();
	pm_pl_true( $run['ok'] && $kept_org === get_option( Purrfect_Match_Pawlytics_Org::OPTION ), $why . ' from /organization keeps the last good copy (and doesn\'t fail the Pet sync)' );
}

// The settings page says when, and whether the last refresh failed.
ob_start();
$settings->render_field( array( 'key' => 'pawlytics_key', 'type' => 'secret', 'desc' => '' ) );
$org_field = ob_get_clean();
pm_pl_true( 1 === preg_match( '/Organization details updated [^<]+ ago\./', $org_field ), 'the settings page shows when the organization\'s details were last updated' );
pm_pl_true( false !== strpos( $org_field, 'couldn&#039;t be refreshed' ) || false !== strpos( $org_field, "couldn't be refreshed" ), 'and that the last refresh failed, keeping the last copy' );
pm_pl_serve( pm_o_pets( array() ), array(), array( 'pages' => array(), 'org' => array( 200, json_encode( $ORG ) ) ) );
Purrfect_Match_Pawlytics_Sync::run();
ob_start();
$settings->render_field( array( 'key' => 'pawlytics_key', 'type' => 'secret', 'desc' => '' ) );
pm_pl_true( false === strpos( ob_get_clean(), 'be refreshed' ), 'a good refresh clears the warning' );
$kept_org = get_option( Purrfect_Match_Pawlytics_Org::OPTION );

// The shortcode.
pm_pl_true( isset( $GLOBALS['pm_wp']['shortcodes']['purrfect_match_org'] ), 'the [purrfect_match_org] shortcode is registered' );
$org_sc = new Purrfect_Match_Pawlytics_Org();
$all    = $org_sc->render_shortcode( array() );
pm_pl_true( 0 === strpos( $all, '<div class="pm-wrap pm-org" style="--pm-brand: #e93396; --pm-brand-rgb: 233, 51, 150; --pm-on-brand: #1b1714;">' ), 'it prints the details in the plugin\'s wrapper' );
foreach ( array(
	'<img class="pm-org-logo" src="https://img.example.test/logo.png" alt="Example &lt;b&gt;Rescue&lt;/b&gt; &amp; Friends logo"',
	'<p class="pm-org-name">Example &lt;b&gt;Rescue&lt;/b&gt; &amp; Friends</p>',
	'<p class="pm-org-about">We rescue cats.<br>' . "\n" . 'And dogs &lt;i&gt;too&lt;/i&gt;.</p>',
	'<p class="pm-org-mission">Every pet a home.</p>',
	'<p class="pm-org-phone"><a href="tel:5550100199">(555) 010-0199</a></p>',
	'<p class="pm-org-email"><a href="mailto:hello@rescue.example.test">hello@rescue.example.test</a></p>',
	'<p class="pm-org-website"><a href="https://www.rescue.example.test/">rescue.example.test</a></p>',
	'<address class="pm-org-address">1 Main St, Unit 2<br>Springfield, XY 00001<br>US</address>',
) as $piece ) {
	pm_pl_true( false !== strpos( $all, $piece ), 'it prints ' . strip_tags( substr( $piece, 0, 40 ) ) . '… escaped' );
}
pm_pl_true( false === strpos( $all, '<b>' ) && false === strpos( $all, '<i>' ), 'no markup from Pawlytics gets through' );
pm_pl_same( '<div class="pm-wrap pm-org" style="--pm-brand: #e93396; --pm-brand-rgb: 233, 51, 150; --pm-on-brand: #1b1714;"><p class="pm-org-phone"><a href="tel:5550100199">(555) 010-0199</a></p><p class="pm-org-name">Example &lt;b&gt;Rescue&lt;/b&gt; &amp; Friends</p></div>', $org_sc->render_shortcode( array( 'show' => 'phone, NAME, bogus' ) ), 'show= picks the fields, in its order, ignoring unknown ones' );
update_option( Purrfect_Match_Pawlytics_Org::OPTION, array( 'name' => 'Only Name', 'about' => '', 'mission' => '', 'phone' => '', 'email' => '', 'website' => '', 'address' => array(), 'logo' => '', 'time' => time() ) );
pm_pl_same( '<div class="pm-wrap pm-org" style="--pm-brand: #e93396; --pm-brand-rgb: 233, 51, 150; --pm-on-brand: #1b1714;"><p class="pm-org-name">Only Name</p></div>', $org_sc->render_shortcode( array() ), 'missing values print nothing' );
pm_pl_same( '<span class="pm-org-fallback">Call us</span>', $org_sc->render_shortcode( array( 'show' => 'phone', 'fallback' => 'Call us' ) ), 'and when nothing asked for is there, the fallback shows instead' );
pm_pl_same( '', $org_sc->render_shortcode( array( 'show' => 'phone' ) ), 'or nothing, without one' );
update_option( Purrfect_Match_Pawlytics_Org::OPTION, array( 'name' => 'Old Copy', 'phone' => 'ask at the desk' ) );
pm_pl_same( '<div class="pm-wrap pm-org" style="--pm-brand: #e93396; --pm-brand-rgb: 233, 51, 150; --pm-on-brand: #1b1714;"><p class="pm-org-name">Old Copy</p><p class="pm-org-phone">ask at the desk</p></div>', $org_sc->render_shortcode( array( 'show' => 'name,phone,email' ) ), 'an older, partial copy prints what it has, and a phone with no number is text, not a call link' );
pm_pl_same( array( '@type' => 'AnimalShelter', 'name' => 'Old Copy', 'telephone' => 'ask at the desk' ), Purrfect_Match_Pawlytics_Org::publisher( array( 'org_name' => '', 'org_website' => '' ) ), 'and makes a publisher without notices' );
delete_option( Purrfect_Match_Pawlytics_Org::OPTION );
pm_pl_same( '<span class="pm-org-fallback">&lt;b&gt;Soon&lt;/b&gt;</span>', $org_sc->render_shortcode( array( 'fallback' => '<b>Soon</b>' ) ), 'with nothing kept yet, the fallback (escaped)' );
update_option( Purrfect_Match_Pawlytics_Org::OPTION, $kept_org );
pm_wp_save_settings( $base + array( 'listing_source' => 'petfinder' ) );
pm_pl_same( '', $org_sc->render_shortcode( array() ), 'on a Petfinder site it prints nothing' );

// The structured data's publisher uses the details.
pm_wp_save_settings( $base + array( 'listing_source' => 'pawlytics', 'pawlytics_key' => $KEY, 'org_name' => 'Settings Name', 'org_website' => 'https://settings.example.test/', 'seo' => 1 ) );
pm_pl_same(
	array(
		'@type'     => 'AnimalShelter',
		'name'      => 'Example <b>Rescue</b> & Friends',
		'url'       => 'https://www.rescue.example.test/',
		'logo'      => 'https://img.example.test/logo.png',
		'telephone' => '(555) 010-0199',
		'email'     => 'hello@rescue.example.test',
		'address'   => array( '@type' => 'PostalAddress', 'streetAddress' => '1 Main St, Unit 2', 'addressLocality' => 'Springfield', 'addressRegion' => 'XY', 'postalCode' => '00001', 'addressCountry' => 'US' ),
	),
	Purrfect_Match_Pawlytics_Org::publisher( Purrfect_Match_Settings::get_options() ),
	'the publisher is the organization as Pawlytics describes it'
);
delete_option( Purrfect_Match_Pawlytics_Org::OPTION );
pm_pl_same( array( '@type' => 'AnimalShelter', 'name' => 'Settings Name', 'url' => 'https://settings.example.test/' ), Purrfect_Match_Pawlytics_Org::publisher( Purrfect_Match_Settings::get_options() ), 'without kept details, the Organization settings' );
update_option( Purrfect_Match_Pawlytics_Org::OPTION, $kept_org );
pm_wp_save_settings( $base + array( 'listing_source' => 'pawlytics', 'pawlytics_key' => $KEY ) );

/* ---- Ticket 09: Site numbers -------------------------------------------------------------- */

$ev = function ( $type, $date ) {
	return array( 'type' => $type, 'date' => $date, 'intake' => array( 'from' => array( 'person' => array( 'first_name' => 'SENTINEL-person', 'email' => 'SENTINEL@example.test' ) ) ), 'note' => array( 'text' => 'SENTINEL-note' ) );
};
$n_recs = array(
	'adoptable' => array( array(
		pm_pl_record( 'n1000000-0000-4000-8000-000000000001', 'Num A', 'adoptable', array( 'adoption_fee' => array( 'amount' => 150, 'currency' => 'USD' ), 'needs_foster' => false, 'events' => array( $ev( 'intake', '2026-02-01T09:00:00Z' ), $ev( 'adoption', '2025-05-01' ) ) ) ),
		pm_pl_record( 'n2000000-0000-4000-8000-000000000002', 'Num B', 'adoptable', array( 'adoption_fee' => array( 'amount' => 200, 'currency' => 'usd' ), 'needs_foster' => true, 'events' => array( $ev( 'Owner Surrender', '2025-12-30' ) ) ) ),
	) ),
	'in-foster' => array( array(
		pm_pl_record( 'n3000000-0000-4000-8000-000000000003', 'Num C', 'in-foster', array( 'adoption_fee' => array( 'amount' => 100, 'currency' => 'USD' ), 'needs_foster' => true, 'events' => array( $ev( 'stray', '2026-03-05T10:00:00Z' ), $ev( 'vaccination', '2026-03-06' ) ) ) ),
		pm_pl_record( 'n8000000-0000-4000-8000-000000000008', 'Num H', 'in-foster', array( 'adoption_fee' => array( 'amount' => 120, 'currency' => 'EUR' ), 'needs_foster' => 'yes', 'events' => array( $ev( 'transferred', '2026-05-05' ), $ev( 'adoption', '2026-02-30' ) ) ) ),
		pm_pl_record( 'n9000000-0000-4000-8000-000000000009', 'Num I', 'in-foster', array( 'adoption_fee' => array( 'amount' => '300', 'currency' => 'EUR' ), 'events' => array() ) ),
	) ),
	'adopted' => array(
		array(
			pm_pl_record( 'n4000000-0000-4000-8000-000000000004', 'Num D', 'adopted', array( 'events' => array( $ev( 'intake', '2025-01-10' ), $ev( 'adoption', '2026-04-02' ) ) ) ),
			pm_pl_record( 'n5000000-0000-4000-8000-000000000005', 'Num E', 'adopted', array( 'events' => array() ) ),
		),
		array(
			pm_pl_record( 'n6000000-0000-4000-8000-000000000006', 'Num F', 'adopted', array( 'events' => array( $ev( 'adoption', 'not a date' ) ) ) ),
			pm_pl_record( 'n7000000-0000-4000-8000-000000000007', 'Num G', 'Adopted', array( 'adoption_fee' => array( 'amount' => 999, 'currency' => 'GBP' ), 'needs_foster' => true, 'events' => array( $ev( 'Adoption', '2026-01-15' ) ) ) ),
		),
	),
);
pm_wp_save_settings( $base + array( 'listing_source' => 'pawlytics', 'pawlytics_key' => $KEY ) );
unset( $GLOBALS['pm_wp']['options'][ Purrfect_Match_Site_Numbers::OPTION ], $GLOBALS['pm_wp']['options'][ Purrfect_Match_Pawlytics_Sync::RETRY_OPTION ] );
pm_pl_serve( $n_recs );
delete_option( Purrfect_Match_Pawlytics_Sync::LAST_OK_OPTION ); // Before the first sync there are no lists to agree with.
pm_pl_same( 'ok', Purrfect_Match_Site_Numbers::refresh(), 'the Site numbers are recomputed' );
pm_pl_same( array( '/pets?status=adoptable&limit=100', '/pets?status=in-foster&limit=100', '/pets?status=adopted&limit=100', '/pets?status=adopted&limit=100&cursor=c1' ), pm_s4_urls(), 'from the adoptable, in-foster and adopted lists, page by page (never people)' );
$nums = get_option( Purrfect_Match_Site_Numbers::OPTION );
unset( $nums['time'] );
pm_pl_same(
	array(
		'available'       => 5,
		'needing_foster'  => 2,
		'fee'             => array( 'amount' => 150, 'currency' => 'USD' ),
		'adoptions'       => array( '2025-05-01' => 1, '2026-01-15' => 1, '2026-04-02' => 1 ),
		'intakes'         => array( '2025-01-10' => 1, '2025-12-30' => 1, '2026-02-01' => 1, '2026-03-05' => 1 ),
	),
	$nums,
	'a worked example: 5 listed (2 needing a foster: "yes" isn\'t true, and the adopted one\'s flag is ignored); the typical fee is the median of the listed Pets\' whole-number fees in the most common currency (USD: 100, 150, 200, so 150; the EUR fee isn\'t mixed in); adoptions and intakes counted per day from event type and date (a transfer is neither; "not a date" and 30 February can\'t be placed, so aren\'t counted)'
);
$leaves = function ( $value ) use ( &$leaves ) {
	if ( is_array( $value ) ) {
		$out = array();
		foreach ( $value as $k => $v ) {
			$out = array_merge( $out, array( $k ), $leaves( $v ) );
		}
		return $out;
	}
	return array( $value );
};
foreach ( $leaves( get_option( Purrfect_Match_Site_Numbers::OPTION ) ) as $leaf ) {
	pm_pl_true( is_int( $leaf ) || 1 === preg_match( '/^(\d{4}-\d{2}-\d{2}|[A-Z]{3}|[a-z_]+)$/', (string) $leaf ), 'the stored option holds only numbers, dates, a currency code and its own key names (found ' . json_encode( $leaf ) . ')' );
}
pm_pl_true( false === strpos( json_encode( $GLOBALS['pm_wp']['options'] ), 'SENTINEL' ) && false === strpos( json_encode( $GLOBALS['pm_wp']['options'] ), 'Num ' ), 'no person, note or Pet name from the records is kept' );

$NOW9 = gmmktime( 12, 0, 0, 6, 10, 2026 );
foreach ( array(
	array( 'adopted', '2026', '', 2 ),
	array( 'adopted', '2025', '', 1 ),
	array( 'adopted', '', '', 2 ),
	array( 'adopted', '', '2025-06-01', 2 ),
	array( 'adopted', '', '2025-05-01', 3 ),
	array( 'taken_in', '2026', '', 2 ),
	array( 'taken_in', '', '2025-12-30', 3 ),
	array( 'available', '', '', 5 ),
	array( 'needing_foster', '', '', 2 ),
	array( 'taken_in', '2020', '', null ),
	array( 'bogus', '', '', null ),
) as $case ) {
	pm_pl_same( $case[3], Purrfect_Match_Site_Numbers::figure( $case[0], $case[1], $case[2], $NOW9 ), $case[0] . ' ' . $case[1] . $case[2] . ' is ' . json_encode( $case[3] ) . ' (a zero is no figure)' );
}
foreach ( array( array( 537, 100, '500+' ), array( 500, 100, '500' ), array( 37, 100, '37' ), array( 1234, 0, '1,234' ), array( 1234, 1, '1,234' ), array( 1290, 50, '1,250+' ) ) as $case ) {
	pm_pl_same( $case[2], Purrfect_Match_Site_Numbers::format( $case[0], $case[1] ), $case[0] . ' rounded to ' . $case[1] . ' reads "' . $case[2] . '"' );
}

// The shortcode.
pm_pl_true( isset( $GLOBALS['pm_wp']['shortcodes']['purrfect_match_stat'] ), 'the [purrfect_match_stat] shortcode is registered' );
$stat = new Purrfect_Match_Site_Numbers();
pm_pl_same( '<span class="pm-stat">2</span>', $stat->render_shortcode( array( 'show' => 'adopted', 'year' => '2026' ) ), 'it prints a figure' );
pm_pl_same( '<span class="pm-stat">5</span>', $stat->render_shortcode( array( 'show' => 'available' ) ), 'available now' );
pm_pl_same( '<span class="pm-stat pm-stat-fallback">many &amp; more</span>', $stat->render_shortcode( array( 'show' => 'taken_in', 'year' => '2020', 'fallback' => 'many & more' ) ), 'a zero shows the fallback (escaped), never 0' );
pm_pl_same( '', $stat->render_shortcode( array( 'show' => 'taken_in', 'year' => '2020' ) ), 'or nothing, without one' );
pm_pl_same( '<span class="pm-stat">$150</span>', $stat->render_shortcode( array( 'show' => 'fee' ) ), 'the typical fee, with its currency' );
$keep_nums = get_option( Purrfect_Match_Site_Numbers::OPTION );
$GLOBALS['pm_wp']['options'][ Purrfect_Match_Site_Numbers::OPTION ]['fee'] = array( 'amount' => 15000, 'currency' => 'XYZ' );
pm_pl_same( array( '<span class="pm-stat">150 XYZ</span>', '<span class="pm-stat">15,000 XYZ</span>' ), array( $stat->render_shortcode( array( 'show' => 'fee', 'cents' => '1' ) ), $stat->render_shortcode( array( 'show' => 'fee' ) ) ), 'cents="1" reads an amount in cents; an unknown currency prints its code' );
$GLOBALS['pm_wp']['options'][ Purrfect_Match_Site_Numbers::OPTION ]['fee'] = null;
pm_pl_same( '<span class="pm-stat pm-stat-fallback">ask us</span>', $stat->render_shortcode( array( 'show' => 'fee', 'fallback' => 'ask us' ) ), 'no fee: the fallback' );
update_option( Purrfect_Match_Site_Numbers::OPTION, $keep_nums );

// The fallback whenever Pawlytics can't supply the figure.
$fb = array( 'show' => 'available', 'fallback' => 'lots' );
$GLOBALS['pm_wp']['options'][ Purrfect_Match_Site_Numbers::OPTION ]['time'] = time() - 260000;
pm_pl_same( '<span class="pm-stat pm-stat-fallback">lots</span>', $stat->render_shortcode( $fb ), 'numbers more than three days old show the fallback' );
update_option( Purrfect_Match_Site_Numbers::OPTION, $keep_nums );
pm_wp_save_settings( $base + array( 'listing_source' => 'pawlytics', 'pawlytics_key_clear' => '1' ) );
pm_pl_same( '<span class="pm-stat pm-stat-fallback">lots</span>', $stat->render_shortcode( $fb ), 'with no key, the fallback' );
pm_wp_save_settings( $base + array( 'listing_source' => 'petfinder', 'pawlytics_key' => $KEY ) );
pm_pl_same( '<span class="pm-stat pm-stat-fallback">lots</span>', $stat->render_shortcode( $fb ), 'on a Petfinder site, the fallback' );
pm_wp_save_settings( $base + array( 'listing_source' => 'pawlytics', 'pawlytics_key' => $KEY ) );
delete_option( Purrfect_Match_Site_Numbers::OPTION );
pm_pl_same( '<span class="pm-stat pm-stat-fallback">lots</span>', $stat->render_shortcode( $fb ), 'before the first count, the fallback' );
update_option( Purrfect_Match_Site_Numbers::OPTION, $keep_nums );

// A failure keeps the last numbers; a rate-limit wait makes no request; Petfinder makes none.
foreach ( array( 'a server error' => array( 'adopted|1' => array( 500 ) ), 'a rate limit' => array( 'in-foster|0' => array( 429 ) ), 'an unreadable page' => array( 'adoptable|0' => array( 200, 'x' ) ) ) as $why => $fail ) {
	unset( $GLOBALS['pm_wp']['options'][ Purrfect_Match_Pawlytics_Sync::RETRY_OPTION ] );
	pm_pl_serve( $n_recs, $fail );
	pm_pl_true( 'ok' !== Purrfect_Match_Site_Numbers::refresh() && $keep_nums === get_option( Purrfect_Match_Site_Numbers::OPTION ), $why . ' keeps the last numbers' );
}
unset( $GLOBALS['pm_wp']['options'][ Purrfect_Match_Pawlytics_Sync::RETRY_OPTION ] );
pm_pl_serve( $n_recs, array( 'adopted|0' => array( 429, '', array( 'Retry-After' => '200' ) ) ) );
Purrfect_Match_Site_Numbers::refresh();
$wait = (int) get_option( Purrfect_Match_Pawlytics_Sync::RETRY_OPTION );
pm_pl_true( $wait >= time() + 199 && $wait <= time() + 201, 'a rate limit hit while counting sets the shared wait from Retry-After' );
unset( $GLOBALS['pm_wp']['options'][ Purrfect_Match_Pawlytics_Sync::RETRY_OPTION ] );
$GLOBALS['pm_wp']['http_calls'] = array();
$GLOBALS['pm_wp']['http'] = function () {
	return array( 'code' => 200, 'body' => json_encode( array( 'data' => array(), 'has_more' => true, 'next_cursor' => 'c1' ) ), 'headers' => array() );
};
pm_pl_true( 'unexpected' === Purrfect_Match_Site_Numbers::refresh() && count( $GLOBALS['pm_wp']['http_calls'] ) <= 50 && $keep_nums === get_option( Purrfect_Match_Site_Numbers::OPTION ), 'a cursor that never ends is cut off, keeping the last numbers' );
pm_pl_same( 2, count( $GLOBALS['pm_wp']['http_calls'] ), 'as soon as the same cursor comes round again' );
$n_page = 0;
$GLOBALS['pm_wp']['http_calls'] = array();
$GLOBALS['pm_wp']['http'] = function () use ( &$n_page ) {
	return array( 'code' => 200, 'body' => json_encode( array( 'data' => array(), 'has_more' => true, 'next_cursor' => 'c' . ( ++$n_page ) ) ), 'headers' => array() );
};
pm_pl_same( array( 'unexpected', Purrfect_Match_Pawlytics::MAX_PAGES ), array( Purrfect_Match_Site_Numbers::refresh(), count( $GLOBALS['pm_wp']['http_calls'] ) ), 'and one that only ever moves on stops at the page limit' );
$n_field = function () use ( $settings ) {
	ob_start();
	$settings->render_field( array( 'key' => 'pawlytics_key', 'type' => 'secret', 'desc' => '' ) );
	return ob_get_clean();
};
pm_pl_true( false !== strpos( $n_field(), 'The site numbers couldn&#039;t be refreshed: Pawlytics answered, but not in the shape expected.' ), 'the settings page says the numbers are not being refreshed, and why' );

// More than 5,000 adoptions are counted.
$n_many = array( 'adoptable' => array( array() ), 'in-foster' => array( array() ), 'adopted' => array() );
for ( $i = 0; $i < 60; $i++ ) {
	$n_many['adopted'][] = array_fill( 0, 100, array( 'id' => 'x', 'status' => 'adopted', 'events' => array( array( 'type' => 'adoption', 'date' => '2026-01-02' ) ) ) );
}
pm_pl_serve( $n_many );
pm_pl_same( array( 'ok', 6000 ), array( Purrfect_Match_Site_Numbers::refresh(), Purrfect_Match_Site_Numbers::figure( 'adopted', '2026', '' ) ), '6,000 adoptions are all counted' );
pm_pl_true( false === strpos( $n_field(), 'site numbers couldn' ), 'and a good refresh clears the message' );
update_option( Purrfect_Match_Site_Numbers::OPTION, $keep_nums );

$GLOBALS['pm_wp']['options'][ Purrfect_Match_Pawlytics_Sync::RETRY_OPTION ] = time() + 100;
pm_pl_serve( $n_recs );
pm_pl_same( array( 'waiting', array() ), array( Purrfect_Match_Site_Numbers::refresh(), $GLOBALS['pm_wp']['http_calls'] ), 'during a rate-limit wait nothing is asked' );
unset( $GLOBALS['pm_wp']['options'][ Purrfect_Match_Pawlytics_Sync::RETRY_OPTION ] );
pm_wp_save_settings( $base + array( 'listing_source' => 'petfinder', 'pawlytics_key' => $KEY ) );
pm_pl_same( array( 'off', array() ), array( Purrfect_Match_Site_Numbers::refresh(), $GLOBALS['pm_wp']['http_calls'] ), 'on a Petfinder site nothing is asked' );
pm_wp_save_settings( $base + array( 'listing_source' => 'pawlytics', 'pawlytics_key' => $KEY ) );

// A daily job, only while Pawlytics is the source with a key; Sync now updates them too; settings say when.
$GLOBALS['pm_wp']['cron'] = array();
$stat->schedule();
$stat->schedule();
pm_pl_same( array( 1, 'daily' ), array( count( $GLOBALS['pm_wp']['cron'][ Purrfect_Match_Site_Numbers::CRON_HOOK ] ), $GLOBALS['pm_wp']['cron'][ Purrfect_Match_Site_Numbers::CRON_HOOK ][0][1] ), 'the numbers are recomputed daily' );
pm_pl_true( isset( $GLOBALS['pm_wp']['hooks'][ Purrfect_Match_Site_Numbers::CRON_HOOK ] ), 'by a hooked job' );
pm_wp_save_settings( $base + array( 'listing_source' => 'petfinder' ) );
$stat->schedule();
pm_pl_true( empty( $GLOBALS['pm_wp']['cron'][ Purrfect_Match_Site_Numbers::CRON_HOOK ] ), 'and not on a Petfinder site' );
pm_wp_save_settings( $base + array( 'listing_source' => 'pawlytics', 'pawlytics_key' => $KEY ) );
$keep_nums = get_option( Purrfect_Match_Site_Numbers::OPTION );
$GLOBALS['pm_wp']['cron'] = array();
unset( $GLOBALS['pm_wp']['options'][ Purrfect_Match_Pawlytics_Sync::RETRY_OPTION ] );
pm_pl_serve( $n_recs );
$GLOBALS['pm_wp']['caps'] = array( 'manage_options' );
$_GET = array( '_wpnonce' => 'nonce:pm_pawlytics_sync' );
try {
	( new Purrfect_Match_Pawlytics_Sync() )->handle();
} catch ( RuntimeException $e ) {
	unset( $e );
}
$_GET = array();
$queued = isset( $GLOBALS['pm_wp']['cron'][ Purrfect_Match_Site_Numbers::CRON_HOOK ] ) ? $GLOBALS['pm_wp']['cron'][ Purrfect_Match_Site_Numbers::CRON_HOOK ] : array();
pm_pl_true( array( time(), 'single' ) === $queued[0] || ( 'single' === $queued[0][1] && $queued[0][0] <= time() ), 'Sync now also brings the Site numbers up to date, as a background job straight away' );
pm_pl_same( $keep_nums, get_option( Purrfect_Match_Site_Numbers::OPTION ), 'rather than making the admin wait for every list to be read' );
ob_start();
$settings->render_field( array( 'key' => 'pawlytics_key', 'type' => 'secret', 'desc' => '' ) );
pm_pl_true( 1 === preg_match( '/Site numbers updated [^<]+ ago\./', ob_get_clean() ), 'the settings page shows when the Site numbers were last updated' );

// Each sync brings the two figures it knows into step with the lists on the site.
$n_recs['adoptable'][0][0]['needs_foster'] = true;
pm_pl_serve( $n_recs );
pm_pl_true( Purrfect_Match_Pawlytics_Sync::run()['ok'], 'a sync' );
$n_after = get_option( Purrfect_Match_Site_Numbers::OPTION );
pm_pl_same( array( count( Purrfect_Match_Pet_Pages::cards( 'any' ) ), count( Purrfect_Match_Pet_Pages::needing_foster( 'any' ) ) ), array( $n_after['available'], $n_after['needing_foster'] ), 'after a sync, available and needing a foster agree with the lists' );
pm_pl_same( $keep_nums['needing_foster'] + 1, $n_after['needing_foster'], 'without waiting for the daily job' );
pm_pl_same( array( $keep_nums['time'], $keep_nums['adoptions'] ), array( $n_after['time'], $n_after['adoptions'] ), 'the other figures, and their age, are left to it' );
$n_hidden = pm_pl_post_for( $n_recs['adoptable'][0][0]['id'] );
$GLOBALS['pm_wp']['posts'][ $n_hidden ]['post_status'] = 'trash';
pm_pl_serve( $n_recs );
Purrfect_Match_Site_Numbers::refresh();
pm_pl_same( $n_after['available'] - 1, get_option( Purrfect_Match_Site_Numbers::OPTION )['available'], 'the daily job agrees with the lists too: a Pet staff put in the trash is not counted' );
$GLOBALS['pm_wp']['posts'][ $n_hidden ]['post_status'] = 'publish';
delete_option( Purrfect_Match_Site_Numbers::OPTION );
Purrfect_Match_Pawlytics_Sync::run();
pm_pl_same( false, get_option( Purrfect_Match_Site_Numbers::OPTION ), 'and a sync makes no numbers of its own' );
update_option( Purrfect_Match_Site_Numbers::OPTION, $keep_nums );
$n_recs['adoptable'][0][0]['needs_foster'] = false;

/* ---- Ticket 10: Featured Pets strip ------------------------------------------------------- */

$evt = function ( $type, $date ) {
	return array( 'type' => $type, 'date' => $date, 'intake' => array( 'from' => array( 'person' => array( 'email' => 'SENTINEL@example.test' ) ) ) );
};
pm_pl_same( '2026-02-02', Purrfect_Match_Pawlytics_Sync::map_pet( pm_pl_record( $PET_A, 'X', 'adoptable', array( 'events' => array( $evt( 'Owner Surrender', '2026-02-02T08:00:00Z' ), $evt( 'intake', '2025-01-01' ), $evt( 'adoption', '2026-03-03' ), $evt( 'intake', 'bad' ), $evt( 'intake', '2026-02-31' ) ) ) ) )['since'], 'a Pet came in on the date of its latest intake event (type and date only)' );
pm_pl_same( '', Purrfect_Match_Pawlytics_Sync::map_pet( pm_pl_record( $PET_A, 'X', 'adoptable', array( 'events' => array( $evt( 'adoption', '2026-03-03' ) ) ) ) )['since'], 'with no intake event, no date' );

$fp = array(
	'p1' => pm_pl_record( 'fe100000-0000-4000-8000-000000000001', 'Feat One', 'adoptable', array( 'needs_foster' => false, 'events' => array( $evt( 'intake', '2026-05-01' ) ) ) ),
	'p2' => pm_pl_record( 'fe200000-0000-4000-8000-000000000002', 'Feat Two', 'adoptable', array( 'needs_foster' => true, 'events' => array( $evt( 'intake', '2026-01-01' ) ) ) ),
	'p3' => pm_pl_record( 'fe300000-0000-4000-8000-000000000003', 'Feat Three', 'in-foster', array( 'needs_foster' => true, 'events' => array( $evt( 'stray', '2025-06-01' ) ) ) ),
	'p4' => pm_pl_record( 'fe400000-0000-4000-8000-000000000004', 'Feat Four', 'adoptable', array( 'events' => array() ) ),
	'dog' => pm_pl_record( 'fe500000-0000-4000-8000-000000000005', 'Feat Dog', 'adoptable', array( 'events' => array( $evt( 'intake', '2026-06-01' ) ), 'pet' => array( 'species' => 'dog' ) ) ),
);
pm_s4_fresh( pm_o_pets( array_values( $fp ) ) );
$fpost = array();
foreach ( $fp as $k => $rec ) {
	$fpost[ $k ] = pm_pl_post_for( $rec['id'] );
}
$GLOBALS['pm_wp']['posts'][ $fpost['p4'] ]['post_date_gmt'] = '2026-07-01 00:00:00'; // No intake date: its page's date counts instead (so it is the newest).
update_post_meta( $fpost['p3'], Purrfect_Match_Pet_Pages::FEATURED_META, '1' );
$names = function ( array $cards ) {
	return array_column( $cards, 'name' );
};
foreach ( array(
	array( 'newest', 2, array( 'Feat Four', 'Feat One' ) ),
	array( 'newest', 9, array( 'Feat Four', 'Feat One', 'Feat Two', 'Feat Three' ) ),
	array( 'longest', 2, array( 'Feat Three', 'Feat Two' ) ),
	array( 'longest', 9, array( 'Feat Three', 'Feat Two', 'Feat One', 'Feat Four' ) ),
	array( 'foster', 2, array( 'Feat Two', 'Feat Three' ) ),
	array( 'foster', 3, array( 'Feat Two', 'Feat Three', 'Feat Four' ) ),
	array( 'staff', 2, array( 'Feat Three', 'Feat Four' ) ),
	array( 'bogus', 2, array( 'Feat Four', 'Feat One' ) ),
) as $case ) {
	pm_pl_same( $case[2], $names( Purrfect_Match_Pet_Pages::featured( $case[0], $case[1], 'cat' ) ), 'featured "' . $case[0] . '", ' . $case[1] . ': ' . implode( ', ', $case[2] ) . ' (the pick first, filled with the newest; cats only, as the Animal type says)' );
}
update_post_meta( $fpost['p1'], '_pm_pl_since', '2025-06-01' );
pm_pl_same( array( 'Feat One', 'Feat Three' ), $names( Purrfect_Match_Pet_Pages::featured( 'longest', 2, 'cat' ) ), 'Pets that came in the same day are in name order' );
update_post_meta( $fpost['p1'], '_pm_pl_since', '2026-05-01' );
delete_post_meta( $fpost['p3'], Purrfect_Match_Pet_Pages::FEATURED_META );
pm_pl_same( array( 'Feat Four', 'Feat One' ), $names( Purrfect_Match_Pet_Pages::featured( 'staff', 2, 'cat' ) ), 'with no staff picks, the newest' );
update_post_meta( $fpost['p1'], '_pm_pl_status', 'adopted' );
pm_pl_same( array( 'Feat Four', 'Feat Two' ), $names( Purrfect_Match_Pet_Pages::featured( 'newest', 2, 'cat' ) ), 'an adopted Pet drops out on its own' );
update_post_meta( $fpost['p1'], '_pm_pl_status', 'adoptable' );
pm_pl_same( array(), Purrfect_Match_Pet_Pages::featured( 'newest', 2, 'bird' ), 'an empty pool is an empty list' );
pm_pl_true( ! array_key_exists( 'date', Purrfect_Match_Pet_Pages::featured( 'newest', 1, 'cat' )[0] ), 'the sorting facts stay on the server; a Featured Card has the Widget\'s Card fields only' );
pm_pl_same( array_keys( Purrfect_Match_Pet_Pages::cards( 'cat' )[0] ), array_keys( Purrfect_Match_Pet_Pages::featured( 'newest', 1, 'cat' )[0] ), 'the same Card fields as the Widget\'s' );

// The strip on the page.
update_post_meta( $fpost['p3'], Purrfect_Match_Pet_Pages::FEATURED_META, '1' );
pm_wp_save_settings( $base + array( 'listing_source' => 'pawlytics', 'pawlytics_key' => $KEY, 'type' => 'cat' ) );
$strip_html = Purrfect_Match::instance()->render_shortcode( array( 'featured' => ' Staff ', 'limit' => '2' ) );
pm_pl_true( 1 === preg_match( '/data-pm-config="([^"]*)"/', $strip_html, $mm ), 'a Featured strip is a Widget' );
$strip_cfg = json_decode( html_entity_decode( $mm[1], ENT_QUOTES, 'UTF-8' ), true );
pm_pl_same( array( 'staff', 2, array( 'Feat Three', 'Feat Four' ) ), array( $strip_cfg['featured'], $strip_cfg['perPage'], $names( $strip_cfg['pets'] ) ), 'whose Pets are the pick (case and spaces ignored), all shown at once' );
pm_pl_true( false !== strpos( $strip_html, 'class="pm-wrap pm-cols-3 pm-featured"' ) && false === strpos( $strip_html, 'pm-banner' ) && false === strpos( $strip_html, 'pm-controls' ) && false === strpos( $strip_html, 'data-pm-index' ), 'with just the Cards: no banner, filters or link list' );
pm_pl_true( false !== strpos( $strip_html, 'data-pm-grid' ), 'drawn by the same Card template as the Widget' );
$titled = Purrfect_Match::instance()->render_shortcode( array( 'featured' => 'newest', 'title' => 'Meet <our> cats' ) );
pm_pl_true( false !== strpos( $titled, 'aria-label="Meet &lt;our&gt; cats"' ) && 0 === preg_match( '/aria-labelledby="pm-\d+-title"/', $titled ), 'a titled strip is named by its title (its heading isn\'t printed)' );
pm_pl_true( 1 === preg_match( '#<h2 class="pm-sr-only" id="pm-\d+-results-title">Adoptable pets</h2>#', $strip_html ), 'its results heading is an h2, so no level is skipped' );
pm_pl_true( 1 === substr_count( $strip_html, 'data-pm-status role="status"' ), 'it has one live region, to announce what it shows' );
pm_pl_true( false === strpos( $strip_html, 'Every pet is listed above' ), 'and its no-script note doesn\'t promise a list it hasn\'t got' );
foreach ( array( '0' => 4, '3' => 3, '50' => 12 ) as $limit => $count ) {
	preg_match( '/data-pm-config="([^"]*)"/', Purrfect_Match::instance()->render_shortcode( array( 'featured' => 'newest', 'limit' => (string) $limit ) ), $mm );
	pm_pl_same( $count, json_decode( html_entity_decode( $mm[1], ENT_QUOTES, 'UTF-8' ), true )['perPage'], 'limit ' . $limit . ' shows ' . $count . ' (default 4, at most 12)' );
}
pm_pl_true( false === strpos( Purrfect_Match::instance()->render_shortcode( array( 'featured' => 'bogus' ) ), 'pm-featured' ), 'an unknown pick gives the ordinary Widget' );
pm_wp_save_settings( $base + array( 'listing_source' => 'pawlytics', 'pawlytics_key' => $KEY, 'type' => 'bird' ) );
pm_pl_same( '', Purrfect_Match::instance()->render_shortcode( array( 'featured' => 'newest' ) ), 'an empty pool prints nothing at all' );
pm_wp_save_settings( $base + array( 'listing_source' => 'petfinder' ) );
list( $pf_html_feat ) = array( Purrfect_Match::instance()->render_shortcode( array( 'featured' => 'newest' ) ) );
pm_pl_same( pm_pl_output( Purrfect_Match::instance()->render_shortcode( array() ) ), pm_pl_output( $pf_html_feat ), 'on Petfinder the attribute is ignored: the Widget is unchanged' );
// The needs-foster list (Foster ticket 04): only the Pets needing a foster.
pm_pl_same( array( 'Feat Two', 'Feat Three' ), $names( Purrfect_Match_Pet_Pages::needing_foster( 'cat' ) ), 'the needs-foster list holds only Pets flagged as needing a foster, newest first' );
$nf_since = get_post_meta( $fpost['p3'], '_pm_pl_since', true );
update_post_meta( $fpost['p3'], '_pm_pl_since', '2026-12-01' );
pm_pl_same( array( 'Feat Three', 'Feat Two' ), $names( Purrfect_Match_Pet_Pages::needing_foster( 'cat' ) ), 'a Pet taken in more recently comes first' );
update_post_meta( $fpost['p3'], '_pm_pl_since', $nf_since );
pm_pl_same( array_keys( Purrfect_Match_Pet_Pages::cards( 'cat' )[0] ), array_keys( Purrfect_Match_Pet_Pages::needing_foster( 'cat' )[0] ), 'with the same Card fields as the Widget\'s' );
$nf_totals = array( 'available' => 0, 'needing_foster' => 0, 'fees' => array(), 'adoptions' => array(), 'intakes' => array() );
foreach ( $fp as $rec ) {
	Purrfect_Match_Site_Numbers::tally( $rec, $nf_totals );
}
pm_pl_same( $nf_totals['needing_foster'], count( Purrfect_Match_Pet_Pages::needing_foster( '' ) ), 'its count matches the "needing a foster" Site number' );
update_post_meta( $fpost['p2'], '_pm_pl_status', 'adopted' );
pm_pl_same( array( 'Feat Three' ), $names( Purrfect_Match_Pet_Pages::needing_foster( 'cat' ) ), 'an adopted Pet leaves the list' );
update_post_meta( $fpost['p2'], '_pm_pl_status', 'adoptable' );

/** Render [purrfect_match needs_foster=1] with settings; return [html, config]. */
$nf_render = function ( array $settings, array $atts = array( 'needs_foster' => '1' ) ) use ( $base, $KEY ) {
	pm_wp_save_settings( $base + array( 'listing_source' => 'pawlytics', 'pawlytics_key' => $KEY, 'type' => 'cat' ) + $settings );
	$html = Purrfect_Match::instance()->render_shortcode( $atts );
	preg_match( '/data-pm-config="([^"]*)"/', $html, $m );
	return array( $html, json_decode( html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' ), true ) );
};
list( , $lim ) = $nf_render( array(), array( 'limit' => '2' ) );
list( , $all ) = $nf_render( array(), array() );
pm_pl_true( count( $all['pets'] ) > 2, 'without a limit every Pet is sent' );
pm_pl_same( array_slice( $names( $all['pets'] ), 0, 2 ), $names( $lim['pets'] ), 'limit sends only that many Pets, in the usual order' );
pm_pl_same( $names( $all['pets'] ), $names( $nf_render( array(), array( 'limit' => '99' ) )[1]['pets'] ), 'a limit above the number of Pets changes nothing' );
$by_new = $names( $nf_render( array(), array( 'featured' => 'newest', 'limit' => '12' ) )[1]['pets'] );
pm_pl_same( $by_new, $names( $nf_render( array(), array( 'sort' => 'newest' ) )[1]['pets'] ), 'sort="newest" lists the most recently taken in first' );
pm_pl_same( array_slice( $by_new, 0, 2 ), $names( $nf_render( array(), array( 'sort' => 'newest', 'limit' => '2' ) )[1]['pets'] ), 'before the limit is applied' );
pm_pl_same( 1, count( $nf_render( array(), array( 'needs_foster' => '1', 'limit' => '1' ) )[1]['pets'] ), 'the Foster listing keeps to its limit too' );
$sub = function ( $settings, $atts = array() ) use ( $nf_render ) {
	return 1 === preg_match( '#<p class="pm-subtitle">([^<]*)</p>#', $nf_render( $settings, $atts )[0], $m ) ? $m[1] : '';
};
pm_pl_same( 'Filter by breed, age, and more.', $sub( array() ), 'the default subtitle doesn\'t promise a Size filter Pawlytics lists don\'t have' );
pm_pl_same( 'Our cats.', $sub( array( 'subtitle' => 'Our cats.' ) ), 'the site\'s own subtitle is left alone' );
$nf_apps = array( 'applications' => '1', 'adoption_form_mode' => 'builtin', 'adoption_form_url' => 'https://rescue.example.org/adopt/' );
list( $nf_html, $nf_cfg ) = $nf_render( $nf_apps + array( 'foster_form_mode' => 'builtin' ) );
pm_pl_same( array( 'Feat Two', 'Feat Three' ), $names( $nf_cfg['pets'] ), 'the needs-foster Widget lists only Pets needing a foster' );
pm_pl_true( true === $nf_cfg['needsFoster'], 'and says so to the script' );
pm_pl_true( ! isset( $nf_cfg['applications'] ) && '' === $nf_cfg['adoptionFormUrl'], 'it never offers the adoption Shortlist or Apply to adopt' );
pm_pl_true( false === strpos( $nf_html, 'data-pm-shortlist' ), 'so it has no Shortlist strip' );
pm_pl_true( false === strpos( $nf_html, 'data-pm-index' ) && false === strpos( $nf_html, 'Every pet is listed above' ), 'nor the no-script list of every Pet' );
pm_pl_true( 1 === preg_match( '#<h3 class="pm-sr-only" id="pm-\d+-results-title">Pets needing a foster</h3>#', $nf_html ), 'its results are named for what they are' );
pm_pl_true( false !== strpos( $nf_html, 'aria-label="Filter pets needing a foster"' ) && false !== strpos( $nf_html, 'Turn on JavaScript to see the pets needing a foster' ) && false === strpos( preg_replace( '/data-pm-config="[^"]*"/', '', $nf_html ), 'adoptable pets' ), 'and none of the plugin\'s own wording speaks of adoptable pets (the banner text is the site\'s, set per shortcode)' );
pm_pl_same( 'builtin', $nf_cfg['foster']['mode'], 'Built-in: it carries the Foster form' );
pm_pl_same( Purrfect_Match_Questions::for_type( 'foster' ), $nf_cfg['foster']['questions'], 'with the Foster questions the server validates' );
pm_pl_true( false !== strpos( $nf_cfg['foster']['tokenUrl'], 'type=foster' ) && ! isset( $nf_cfg['foster']['token'] ), 'asking for a Foster token when it opens, never carrying one' );
pm_pl_same( 1, substr_count( $nf_html, '<div class="pm-apply" data-pm-apply hidden></div>' ), 'and has a place for the form' );
pm_pl_true( isset( $nf_cfg['strings']['applyFoster'], $nf_cfg['strings']['fosterEmptyTitle'], $nf_cfg['strings']['offerFoster'], $nf_cfg['strings']['applyFosterPetStep'] ), 'with the Foster copy' );
pm_pl_same( 'Please choose at least one.', $nf_cfg['strings']['applyChooseOne'] ?? null, 'including what its "tick any that apply" questions say, so it can be translated' );
list( $nf_html_l, $nf_cfg_l ) = $nf_render( $nf_apps + array( 'foster_form_mode' => 'link', 'foster_form_url' => 'https://forms.example.test/foster', 'foster_prefill_param' => 'prefill_Cat' ) );
pm_pl_same( array( 'mode' => 'link', 'pausedMessage' => 'Foster applications are paused right now. Please check back soon.', 'formUrl' => 'https://forms.example.test/foster', 'prefillParam' => 'prefill_Cat' ), $nf_cfg_l['foster'], 'Link: the hosted foster form and its prefill field' );
pm_pl_true( false === strpos( $nf_html_l, 'data-pm-apply' ) && ! isset( $nf_cfg_l['strings']['applyChooseOne'] ), 'with no built-in form' );
list( , $nf_cfg_n ) = $nf_render( $nf_apps + array( 'foster_form_mode' => 'link' ) );
pm_pl_true( ! isset( $nf_cfg_n['foster'] ), 'Link with no foster form URL: nothing to apply with' );
list( $nf_html_o, $nf_cfg_o ) = $nf_render( $nf_apps + array( 'foster_form_mode' => 'off', 'foster_paused_message' => 'Foster homes are full & so are we.' ) );
pm_pl_same( 'off', $nf_cfg_o['foster']['mode'], 'Off: no form' );
pm_pl_true( false !== strpos( $nf_html_o, '<p class="pm-paused" role="note">Foster homes are full &amp; so are we.</p>' ), 'and the Foster paused message, escaped' );
list( , $nf_cfg_m ) = $nf_render( array( 'foster_form_mode' => 'builtin' ) );
pm_pl_true( true === $nf_cfg_m['needsFoster'] && ! isset( $nf_cfg_m['foster'] ), 'with the Applications module off, the list still shows, without Apply' );
list( , $nf_plain ) = $nf_render( $nf_apps + array( 'foster_form_mode' => 'builtin' ), array() );
pm_pl_true( ! isset( $nf_plain['needsFoster'] ) && ! isset( $nf_plain['foster'] ) && isset( $nf_plain['applications'] ), 'the ordinary Widget is unchanged' );
pm_pl_same( count( Purrfect_Match_Pet_Pages::cards( 'cat' ) ), count( $nf_plain['pets'] ), 'and lists every Pet' );
pm_pl_true( abs( time() - $nf_plain['applications']['listedAt'] ) < 60, 'it says when it was printed, so a cached copy never drops a newer pick from the Shortlist' );
list( , $nf_off_attr ) = $nf_render( $nf_apps, array( 'needs_foster' => 'no' ) );
pm_pl_true( ! isset( $nf_off_attr['needsFoster'] ), 'needs_foster="no" is the ordinary Widget' );
list( , $nf_feat ) = $nf_render( $nf_apps, array( 'needs_foster' => '1', 'featured' => 'newest' ) );
pm_pl_true( ! isset( $nf_feat['needsFoster'] ) && 'newest' === $nf_feat['featured'], 'a Featured strip keeps its own pick' );
pm_wp_save_settings( $base + array( 'listing_source' => 'petfinder' ) + $nf_apps );
pm_pl_same( pm_pl_output( Purrfect_Match::instance()->render_shortcode( array() ) ), pm_pl_output( Purrfect_Match::instance()->render_shortcode( array( 'needs_foster' => '1' ) ) ), 'on Petfinder needs_foster is ignored: the Widget is unchanged' );
pm_wp_save_settings( $base + array( 'listing_source' => 'pawlytics', 'pawlytics_key' => $KEY ) );

// Staff pick: a box on the Pet screen, saved only with a nonce and the right; the sync leaves it alone.
$pp = new Purrfect_Match_Pet_Pages();
pm_pl_true( isset( $GLOBALS['pm_wp']['hooks']['add_meta_boxes_pm_pet'] ) && isset( $GLOBALS['pm_wp']['hooks']['save_post_pm_pet'] ), 'the Feature box is registered and saved' );
ob_start();
$pp->render_feature_box( (object) array( 'ID' => $fpost['p3'] ) );
$box = ob_get_clean();
pm_pl_true( false !== strpos( $box, 'name="pm_featured" value="1" checked' ) && false !== strpos( $box, 'nonce:pm_featured_nonce' ), 'it shows the tick and carries a nonce' );
$GLOBALS['pm_wp']['caps'] = array( 'edit_post' );
$_POST = array( 'pm_featured' => '1' );
$pp->save_feature( $fpost['p1'] );
pm_pl_same( '', get_post_meta( $fpost['p1'], '_pm_featured', true ), 'without the nonce nothing is saved' );
$_POST = array( 'pm_featured' => '1', 'pm_featured_nonce' => 'nonce:pm_featured_nonce' );
$GLOBALS['pm_wp']['caps'] = array();
$pp->save_feature( $fpost['p1'] );
pm_pl_same( '', get_post_meta( $fpost['p1'], '_pm_featured', true ), 'nor without the right to edit the Pet' );
$GLOBALS['pm_wp']['caps'] = array( 'edit_post' );
$pp->save_feature( $fpost['p1'] );
pm_pl_same( '1', get_post_meta( $fpost['p1'], '_pm_featured', true ), 'with both, the Pet is featured' );
$_POST = array( 'pm_featured_nonce' => 'nonce:pm_featured_nonce' );
$pp->save_feature( $fpost['p3'] );
pm_pl_same( '', get_post_meta( $fpost['p3'], '_pm_featured', true ), 'unticking it un-features it' );
$_POST = array();
$GLOBALS['pm_wp']['caps'] = array( 'manage_options' );
pm_pl_serve( pm_o_pets( array_values( $fp ) ), array(), array( 'pages' => array() ) );
Purrfect_Match_Pawlytics_Sync::run();
pm_pl_same( '1', get_post_meta( $fpost['p1'], '_pm_featured', true ), 'a sync leaves a staff pick alone' );

/* ---- Ticket 11: Adopted gallery and Success stories --------------------------------------- */

pm_pl_same( '2026-04-02', Purrfect_Match_Pawlytics_Sync::map_pet( pm_pl_record( $PET_A, 'X', 'adopted', array( 'events' => array( $evt( 'Adopted', '2026-04-02' ), $evt( 'adoption', '2025-05-01' ), $evt( 'intake', '2026-09-09' ), $evt( 'transferred', '2026-10-10' ) ) ) ) )['adopted_on'], 'the adoption date is the latest adoption event (type and date only)' );

$s11 = array(
	'a' => pm_pl_record( 'ad100000-0000-4000-8000-000000000001', 'Story Listed', 'adoptable', array( 'events' => array() ) ),
	'b' => pm_pl_record( 'ad200000-0000-4000-8000-000000000002', 'Story Bee', 'adoptable', array( 'events' => array() ) ),
	'c' => pm_pl_record( 'ad300000-0000-4000-8000-000000000003', 'Story <Cee>', 'adoptable', array( 'events' => array() ) ),
	'd' => pm_pl_record( 'ad400000-0000-4000-8000-000000000004', 'Story Dee', 'adoptable', array( 'events' => array() ) ),
	'e' => pm_pl_record( 'ad500000-0000-4000-8000-000000000005', 'Story Eee', 'adoptable', array( 'events' => array() ) ),
);
pm_s4_fresh( pm_o_pets( array_values( $s11 ) ) );
$sp = array();
foreach ( $s11 as $k => $rec ) {
	$sp[ $k ] = pm_pl_post_for( $rec['id'] );
}
$s11_gone = function ( array $keep, array $gone ) {
	$pets = array();
	foreach ( $gone as $rec ) {
		$pets[ $rec['id'] ] = $rec;
	}
	unset( $GLOBALS['pm_wp']['options'][ Purrfect_Match_Pawlytics_Sync::RETRY_OPTION ] );
	pm_pl_serve( pm_o_pets( $keep ), array(), array( 'pages' => array(), 'pets' => $pets ) );
	return Purrfect_Match_Pawlytics_Sync::run();
};
$s11_gone(
	array( $s11['a'] ),
	array(
		pm_pl_record( $s11['b']['id'], 'Story Bee', 'adopted', array( 'events' => array( $evt( 'adoption', '2026-03-10' ) ) ) ),
		pm_pl_record( $s11['c']['id'], 'Story <Cee>', 'adopted', array( 'events' => array( $evt( 'adoption', '2026-05-20' ) ) ) ),
		pm_pl_record( $s11['d']['id'], 'Story Dee', 'deceased' ),
		pm_pl_record( $s11['e']['id'], 'Story Eee', 'adopted', array( 'events' => array() ) ),
	)
);
pm_pl_same( array( 'Story <Cee>', 'Story Bee', 'Story Eee' ), array_column( Purrfect_Match_Success_Stories::entries( 'adopted', 12 ), 'name' ), 'the gallery lists adopted Pets with a published page, newest adoption first (no adoption date: last)' );
update_post_meta( $sp['e'], '_pm_pl_adopted_on', '2026-06-01' );
Purrfect_Match_Success_Stories::flush();
pm_pl_same( array( 'Story Eee' ), array_column( Purrfect_Match_Success_Stories::entries( 'adopted', 1 ), 'name' ), 'a short list holds the latest adoption, whatever its name' );
update_post_meta( $sp['e'], '_pm_pl_adopted_on', '' );
Purrfect_Match_Success_Stories::flush();
pm_pl_same( '2026-05-20', Purrfect_Match_Success_Stories::adopted_on( $sp['c'] ), 'with Pawlytics\' adoption date' );
pm_pl_same( array( 'Adopted in May 2026', 'Adopted' ), array( Purrfect_Match_Success_Stories::adopted_label( $sp['c'] ), Purrfect_Match_Success_Stories::adopted_label( $sp['e'] ) ), 'shown as the month; with no date from Pawlytics, no month is made up' );

$wall = Purrfect_Match_Success_Stories::gallery_html( 'adopted', 12, 'Happy <homes>' );
pm_pl_true( 0 === strpos( $wall, '<h2 class="pm-adopted-title">Happy &lt;homes&gt;</h2><ul class="pm-adopted">' ), 'a titled photo wall (title escaped)' );
pm_pl_true( false !== strpos( $wall, '<li><a class="pm-adopted-link" href="' . get_permalink( $sp['c'] ) . '"><img src="https://img.example.test/1-640.jpg" width="640" height="640" alt="" loading="lazy" decoding="async" /><span class="pm-adopted-name">Story &lt;Cee&gt;</span> <span class="pm-adopted-when">Adopted in May 2026</span></a></li>' ), 'each entry links to its Success story, with its photo (decorative: the link names the Pet), name and adoption month, escaped' );
pm_pl_true( false === strpos( $wall, 'Story Listed' ) && false === strpos( $wall, 'Story Dee' ), 'never a listed Pet or one that died' );
pm_pl_true( false === strpos( json_encode( $GLOBALS['pm_wp']['meta'] ), 'SENTINEL' ), 'and nothing about who adopted is kept anywhere' );

// The shortcode.
pm_pl_true( isset( $GLOBALS['pm_wp']['shortcodes']['purrfect_match_adopted'] ), 'the [purrfect_match_adopted] shortcode is registered' );
$ss = new Purrfect_Match_Success_Stories();
pm_pl_true( 0 === strpos( $ss->render_shortcode( array() ), '<div class="pm-wrap pm-adopted-wrap" style="--pm-brand: #e93396; --pm-brand-rgb: 233, 51, 150; --pm-on-brand: #1b1714;"><ul class="pm-adopted">' ), 'it prints the wall in the plugin\'s wrapper' );
pm_pl_same( 1, substr_count( $ss->render_shortcode( array( 'limit' => '1' ) ), '<li>' ), 'limit picks how many' );
pm_pl_same( '<p class="pm-adopted-fallback">Soon &amp; more</p>', $ss->render_shortcode( array( 'show' => 'memorial', 'fallback' => 'Soon & more' ) ), 'no memorial is shown unless staff publish one' );
$GLOBALS['pm_wp']['posts'][ $sp['d'] ]['post_status'] = 'publish';
Purrfect_Match_Success_Stories::flush();
$mem = $ss->render_shortcode( array( 'show' => 'Memorial' ) );
pm_pl_true( false !== strpos( $mem, 'Story Dee' ) && false !== strpos( $mem, 'In memory' ) && false === strpos( $mem, 'Adopted' ), 'a memorial staff published shows in the memorial section, quietly' );
pm_pl_true( false === strpos( $ss->render_shortcode( array() ), 'Story Dee' ), 'and never in the Adopted gallery' );
$GLOBALS['pm_wp']['posts'][ $sp['e'] ]['post_password'] = 'x';
Purrfect_Match_Success_Stories::flush();
pm_pl_true( false === strpos( $ss->render_shortcode( array() ), 'Story Eee' ), 'a password-protected page is left out' );
unset( $GLOBALS['pm_wp']['posts'][ $sp['e'] ]['post_password'] );
Purrfect_Match_Success_Stories::flush();
pm_wp_save_settings( $base + array( 'listing_source' => 'petfinder' ) );
pm_pl_same( '<p class="pm-adopted-fallback">x</p>', $ss->render_shortcode( array( 'fallback' => 'x' ) ), 'on a Petfinder site, the fallback' );
pm_wp_save_settings( $base + array( 'listing_source' => 'pawlytics', 'pawlytics_key' => $KEY, 'applications' => 1, 'adoption_form_mode' => 'link', 'adoption_form_url' => 'https://forms.example.test/adopt' ) );

// Staff add a Success story.
pm_pl_true( isset( $GLOBALS['pm_wp']['hooks']['add_meta_boxes_pm_pet'] ) && isset( $GLOBALS['pm_wp']['hooks']['save_post_pm_pet'] ), 'the Success story box is registered and saved' );
$save = function ( $post_id, array $post, array $caps = array( 'edit_post' ) ) use ( $ss ) {
	$GLOBALS['pm_wp']['caps'] = $caps;
	$_POST                    = wp_slash( $post ); // As WordPress delivers it.
	$ss->save( $post_id );
	$_POST                    = array();
	$GLOBALS['pm_wp']['caps'] = array( 'manage_options' );
};
$save( $sp['c'], array( 'pm_success_story' => 'x', 'pm_success_publish' => '1' ) );
$save( $sp['c'], array( 'pm_success_story' => 'x', 'pm_success_publish' => '1', 'pm_success_nonce' => 'nonce:pm_success_nonce' ), array() );
pm_pl_same( '', get_post_meta( $sp['c'], '_pm_success_story', true ), 'without the nonce, or the right to edit, nothing is saved' );
$save( $sp['c'], array( 'pm_success_story' => "Loves her <new> home\x07.\nSleeps a lot \\o/", 'pm_success_publish' => '1', 'pm_success_nonce' => 'nonce:pm_success_nonce' ) );
pm_pl_same( array( "Loves her <new> home .\nSleeps a lot \\o/", 'publish' ), array( get_post_meta( $sp['c'], '_pm_success_story', true ), get_post_meta( $sp['c'], '_pm_success_status', true ) ), 'a story is kept as plain text (backslashes too), and published when ticked' );
$save( $sp['b'], array( 'pm_success_story' => str_repeat( 'b', 3000 ), 'pm_success_nonce' => 'nonce:pm_success_nonce' ) );
pm_pl_same( array( 2000, 'draft' ), array( strlen( get_post_meta( $sp['b'], '_pm_success_story', true ) ), get_post_meta( $sp['b'], '_pm_success_status', true ) ), 'at most 2000 characters; unticked it is a draft' );
$save( $sp['b'], array( 'pm_success_story' => 'Bee is home.', 'pm_success_publish' => '1', 'pm_success_nonce' => 'nonce:pm_success_nonce' ) );

// The Success story page.
$GLOBALS['pm_wp']['query'] = array( 'singular' => 'pm_pet', 'id' => $sp['c'], 'loop' => true );
$cpage = ( new Purrfect_Match_Pet_Pages() )->add_details( '' );
pm_pl_true( false !== strpos( $cpage, '<p class="pm-adopted-row"><span class="pm-adopted-badge">Adopted in May 2026</span></p>' ) && false !== strpos( $cpage, '<div class="pm-success-story"><p>Loves her &lt;new&gt; home .<br>' . "\n" . 'Sleeps a lot \\o/</p></div>' ), 'an adopted Pet\'s page says when, with its Success story (escaped)' );
pm_pl_true( false === strpos( $cpage, 'Apply to adopt' ) && false === strpos( $cpage, 'Recently adopted' ), 'and offers no Apply' );
$GLOBALS['pm_wp']['query'] = array( 'singular' => 'pm_pet', 'id' => $sp['a'], 'loop' => true );
$apage = ( new Purrfect_Match_Pet_Pages() )->add_details( '' );
pm_pl_true( false !== strpos( $apage, '<h2 class="pm-adopted-title">Recently adopted</h2>' ) && false !== strpos( $apage, 'Story &lt;Cee&gt;' ) && 4 >= substr_count( substr( $apage, strpos( $apage, 'Recently adopted' ) ), '<li>' ), 'a listed Pet\'s page shows a "Recently adopted" strip (at most four)' );
pm_pl_true( false !== strpos( $apage, 'Apply to adopt' ), 'and still offers Apply' );
update_post_meta( $sp['d'], '_pm_success_story', 'Forever loved.' );
update_post_meta( $sp['d'], '_pm_success_status', 'publish' );
$GLOBALS['pm_wp']['query'] = array( 'singular' => 'pm_pet', 'id' => $sp['d'], 'loop' => true );
$dpage = ( new Purrfect_Match_Pet_Pages() )->add_details( '' );
pm_pl_true( false !== strpos( $dpage, 'Forever loved.' ) && false === strpos( $dpage, 'Adopted' ) && false === strpos( $dpage, 'Apply to adopt' ) && false === strpos( $dpage, 'pm-pet-facts' ), 'a memorial page shows its tribute only: no adoption label, no facts, no Apply' );
pm_pl_true( false !== strpos( $cpage, 'pm-pet-facts' ), '(a Success story keeps its facts)' );
$GLOBALS['pm_wp']['query'] = array();

// Every page that prints this plugin's markup gets its stylesheet.
$pm_plugin = Purrfect_Match::instance();
$pm_styled = function ( $render ) {
	$GLOBALS['pm_wp']['styles'] = array();
	$html = (string) $render();
	return array( in_array( 'purrfect-match', $GLOBALS['pm_wp']['styles'], true ), $html );
};
// In the head, before anything is painted: a Pet page, and any post holding one of the shortcodes.
$pm_head = function ( $content, $singular = '' ) use ( $pm_plugin, $pm_styled ) {
	$GLOBALS['wp_query']       = (object) array( 'posts' => array( (object) array( 'post_content' => $content ) ) );
	$GLOBALS['pm_wp']['query'] = array( 'singular' => $singular, 'id' => 0, 'loop' => false );
	$styled                    = $pm_styled( function () use ( $pm_plugin ) { $pm_plugin->register_assets(); } );
	$GLOBALS['pm_wp']['query'] = array();
	unset( $GLOBALS['wp_query'] );
	return $styled[0];
};
pm_pl_true( $pm_head( 'A story.', 'pm_pet' ), 'a Pet page loads the stylesheet in the head' );
foreach ( array( '[purrfect_match]', '[purrfect_match limit="4"]', '[purrfect_match_form type="foster"]', '[purrfect_match_adopted]', '[purrfect_match_org show="name"]' ) as $code ) {
	pm_pl_true( $pm_head( 'Hello ' . $code ), 'and so does a post holding ' . $code );
}
pm_pl_true( ! $pm_head( 'We have [purrfect_match_stat show="available"] cats.', 'page' ), 'a lone figure is plain text: it needs no stylesheet' );
pm_pl_true( ! $pm_head( 'Nothing here.', 'post' ), 'other pages are not charged for it' );
// Wherever a builder or widget area prints them, too late for the head.
$GLOBALS['pm_wp']['query'] = array( 'singular' => 'pm_pet', 'id' => $sp['a'], 'loop' => true );
list( $styled_page, $page_html ) = $pm_styled( function () { return ( new Purrfect_Match_Pet_Pages() )->add_details( '' ); } );
pm_pl_true( $styled_page, 'the Pet page\'s details bring the stylesheet with them' );
$GLOBALS['pm_wp']['query'] = array( 'singular' => 'post', 'id' => $sp['a'], 'loop' => true );
pm_pl_true( ! $pm_styled( function () { return ( new Purrfect_Match_Pet_Pages() )->add_details( 'x' ); } )[0], 'another post\'s content doesn\'t' );
$GLOBALS['pm_wp']['query'] = array();
list( $styled_wall, $wall_html ) = $pm_styled( function () use ( $ss ) { return $ss->render_shortcode( array() ); } );
pm_pl_true( $styled_wall && false !== strpos( $wall_html, 'pm-adopted-wrap' ), 'so does the Adopted gallery' );
$pm_kept = $GLOBALS['pm_wp']['options'][ Purrfect_Match_Settings::OPTION ];
pm_wp_save_settings( $base + array( 'listing_source' => 'petfinder' ) );
pm_pl_same( array( false, '<p class="pm-adopted-fallback">Soon</p>' ), $pm_styled( function () use ( $ss ) { return $ss->render_shortcode( array( 'fallback' => 'Soon' ) ); } ), 'a gallery with only its fallback text brings nothing' );
$GLOBALS['pm_wp']['options'][ Purrfect_Match_Settings::OPTION ] = $pm_kept;
( new Purrfect_Match_Settings() )->sanitize( array() ); // Clears the options cache.
$GLOBALS['pm_wp']['options'][ Purrfect_Match_Pawlytics_Org::OPTION ] = array( 'name' => 'Example Rescue' );
list( $styled_org, $org_html ) = $pm_styled( function () { return ( new Purrfect_Match_Pawlytics_Org() )->render_shortcode( array() ); } );
pm_pl_true( $styled_org && false !== strpos( $org_html, 'Example Rescue' ), 'so do the organization details' );
// In the site's own Brand color, as in the Widget.
$pm_opts = $GLOBALS['pm_wp']['options'][ Purrfect_Match_Settings::OPTION ];
pm_wp_save_settings( array_merge( $pm_opts, array( 'brand' => '#1a6b54' ) ) );
$GLOBALS['pm_wp']['query'] = array( 'singular' => 'pm_pet', 'id' => $sp['a'], 'loop' => true );
$green = ( new Purrfect_Match_Pet_Pages() )->add_details( '' );
$GLOBALS['pm_wp']['query'] = array();
$green_style = 'style="--pm-brand: #1a6b54; --pm-brand-rgb: 26, 107, 84; --pm-on-brand: ' . Purrfect_Match_Settings::brand_tokens( '#1a6b54' )['contrast'] . ';"';
pm_pl_true( 0 === strpos( $green, '<div class="pm-wrap pm-pet-panel" ' . $green_style . '>' ), 'a Pet page uses the site\'s Brand color' );
pm_pl_true( 0 === strpos( $ss->render_shortcode( array() ), '<div class="pm-wrap pm-adopted-wrap" ' . $green_style . '>' ), 'and so does the Adopted gallery' );
$GLOBALS['pm_wp']['options'][ Purrfect_Match_Settings::OPTION ]['brand'] = 'red; background: url(x)';
( new Purrfect_Match_Settings() )->sanitize( array() ); // Clears the options cache.
pm_pl_true( 0 === strpos( $ss->render_shortcode( array() ), '<div class="pm-wrap pm-adopted-wrap" style="--pm-brand: #e93396;' ), 'a stored color that isn\'t one falls back to the default' );
$GLOBALS['pm_wp']['options'][ Purrfect_Match_Settings::OPTION ] = $pm_opts;
( new Purrfect_Match_Settings() )->sanitize( array() );

// Returned to the rescue: Bee leaves the gallery and its Success story goes back to a draft.
$s11_gone( array( $s11['a'], $s11['b'] ), array() );
pm_pl_true( ! in_array( 'Story Bee', array_column( Purrfect_Match_Success_Stories::entries( 'adopted', 12 ), 'name' ), true ), 'a returned Pet leaves the Adopted gallery (the sync refreshes what the page shows)' );
pm_pl_same( array( 'draft', 'Bee is home.', '' ), array( get_post_meta( $sp['b'], '_pm_success_status', true ), get_post_meta( $sp['b'], '_pm_success_story', true ), '' ), 'its Success story is kept, as a draft' );
ob_start();
$ss->render_box( (object) array( 'ID' => $sp['b'] ) );
$bbox = ob_get_clean();
pm_pl_true( false !== strpos( $bbox, 'held as a draft' ) && false !== strpos( $bbox, '>Bee is home.</textarea>' ) && false === strpos( $bbox, 'value="1" checked' ) && false !== strpos( $bbox, 'nonce:pm_success_nonce' ), 'staff see it is held, with its text, unticked' );
$s11_gone( array( $s11['a'] ), array( pm_pl_record( $s11['b']['id'], 'Story Bee', 'adopted', array( 'events' => array( $evt( 'adoption', '2026-11-01' ) ) ) ) ) );
$GLOBALS['pm_wp']['query'] = array( 'singular' => 'pm_pet', 'id' => $sp['b'], 'loop' => true );
$bpage = ( new Purrfect_Match_Pet_Pages() )->add_details( '' );
$GLOBALS['pm_wp']['query'] = array();
pm_pl_true( false !== strpos( $bpage, 'Adopted in November 2026' ) && false === strpos( $bpage, 'Bee is home.' ), 'adopted again, it is back in the gallery, but its old story stays a draft until staff publish it' );
$save( $sp['b'], array( 'pm_success_story' => '', 'pm_success_nonce' => 'nonce:pm_success_nonce' ) );
pm_pl_same( array( '', '' ), array( get_post_meta( $sp['b'], '_pm_success_story', true ), get_post_meta( $sp['b'], '_pm_success_status', true ) ), 'emptying the box removes the story' );
pm_wp_save_settings( $base + array( 'listing_source' => 'pawlytics', 'pawlytics_key' => $KEY ) );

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

/* ---- Pet names survive WordPress's filtering, and can't inject markup --------------------- */

$GLOBALS['pm_wp']['kses'] = true; // A scheduled run: no user, so kses filters titles.
$salt = pm_pl_record( 'sa100000-0000-4000-8000-000000000001', 'Salt & Pepper <3 <b>x</b>', 'adoptable', array( 'events' => array() ) );
pm_s4_fresh( pm_o_pets( array( $salt ) ) );
$post_salt = pm_pl_post_for( $salt['id'] );
pm_pl_true( false === strpos( $GLOBALS['pm_wp']['posts'][ $post_salt ]['post_title'], '<' ), 'a name is stored so no theme can print it as markup' );
pm_pl_serve( pm_o_pets( array( $salt ) ), array(), array( 'pages' => array() ) );
pm_pl_same( array( 0, 1 ), array( Purrfect_Match_Pawlytics_Sync::run()['updated'], Purrfect_Match_Pawlytics_Sync::run()['unchanged'] ), 'and a second sync finds it unchanged under kses' );
pm_wp_save_settings( $base + array( 'listing_source' => 'pawlytics', 'pawlytics_key' => $KEY, 'seo' => 1 ) );
pm_pl_same( 'Salt & Pepper <3 <b>x</b>', Purrfect_Match_Pet_Pages::cards( 'cat' )[0]['name'], 'the Card shows the name exactly as Pawlytics has it' );
pm_pl_same( '<ul class="pm-pet-index" data-pm-index><li><a href="' . get_permalink( $post_salt ) . '">Salt &amp; Pepper &lt;3 &lt;b&gt;x&lt;/b&gt;</a></li></ul>', Purrfect_Match_Pet_Pages::index_html(), 'the plain link escapes it once' );
pm_pl_same( 'Salt & Pepper <3 <b>x</b>', Purrfect_Match_Pet_Pages::structured_data( $post_salt )['@graph'][0]['about']['name'], 'structured data carries it as plain text' );
pm_wp_save_settings( $base + array( 'listing_source' => 'pawlytics', 'pawlytics_key' => $KEY, 'applications' => 1, 'adoption_form_mode' => 'link', 'adoption_form_url' => 'https://forms.example.test/adopt' ) );
pm_pl_true( false !== strpos( Purrfect_Match_Pet_Pages::panel_html( $post_salt ), 'pet=Salt+%26+Pepper+%3C3+%3Cb%3Ex%3C%2Fb%3E' ), 'the Apply link names the Pet as it is' );
pm_pl_true( false !== strpos( Purrfect_Match_Pet_Pages::gallery_html( $post_salt ), 'aria-label="Photos of Salt &amp; Pepper &lt;3 &lt;b&gt;x&lt;/b&gt;"' ), 'and the gallery label escapes it once' );
update_post_meta( $post_salt, '_pm_pl_outcome', 'adopted' );
Purrfect_Match_Success_Stories::flush();
pm_pl_same( 'Salt & Pepper <3 <b>x</b>', Purrfect_Match_Success_Stories::entries( 'adopted', 1 )[0]['name'], 'the Adopted gallery too' );
$GLOBALS['pm_wp']['kses'] = false;
pm_wp_save_settings( $base + array( 'listing_source' => 'pawlytics', 'pawlytics_key' => $KEY ) );

/* ---- Pets adopted before this site used Pawlytics ------------------------------------------ */

$ea_day  = function ( $days_ago ) { return gmdate( 'Y-m-d', time() - $days_ago * 86400 ); };
$ea_rec  = function ( $n, $name, $days_ago, $status = 'adopted' ) use ( $evt, $ea_day ) {
	return pm_pl_record( 'ea' . $n . '00000-0000-4000-8000-000000000001', $name, $status, array( 'events' => null === $days_ago ? array() : array( $evt( 'adoption', $ea_day( $days_ago ) ) ) ) );
};
$ea_new  = $ea_rec( 1, 'Early New', 5 );
$ea_edge = $ea_rec( 2, 'Early Edge', 90 );
$ea_list = array(
	'adoptable' => array( array( $ea_rec( 3, 'Early Listed', null, 'adoptable' ) ) ),
	'adopted'   => array(
		array( $ea_new, $ea_rec( 4, 'Early Old', 91 ), $ea_rec( 5, 'Early Undated', null ), $ea_rec( 6, 'Early Future', -3 ) ),
		array( $ea_edge, $ea_rec( 7, 'Early Trashed', 6 ), $ea_rec( 8, 'Early Deleted', 7 ), $ea_rec( 9, 'Early Not Adopted', 8, 'deceased' ), $ea_rec( 0, '', 9 ) ),
	),
);
$ea_names = function () {
	return array_values( array_column( pm_pl_pets(), 'post_title' ) );
};
$ea_html = function () {
	ob_start();
	Purrfect_Match_Pawlytics_Sync::render_sync_controls();
	return ob_get_clean();
};
$ea_opt = Purrfect_Match_Pawlytics_Sync::EARLIER_OPTION;
unset( $GLOBALS['pm_wp']['options'][ $ea_opt ] );
pm_s4_fresh( $ea_list );
pm_pl_same( array( 'Early Listed' ), $ea_names(), 'a sync alone never publishes Pets that were already adopted' );
$ea_trash = wp_insert_post( array( 'post_type' => 'pm_pet', 'post_status' => 'trash', 'post_title' => 'Early Trashed' ) );
update_post_meta( $ea_trash, '_pm_pl_id', $ea_list['adopted'][1][1]['id'] );
update_option( Purrfect_Match_Pawlytics_Sync::DELETED_OPTION, array( $ea_list['adopted'][1][2]['id'] ) );
pm_pl_true( false !== strpos( $ea_html(), 'pm_earlier=1' ) && false !== strpos( $ea_html(), 'adopted in the last 90 days' ), 'settings offer to add recent adoptions, and say what that publishes' );

$ea_ask  = array( 'pm_earlier' => '1', '_wpnonce' => 'nonce:pm_pawlytics_sync' );
$GLOBALS['pm_wp']['cron'] = array();
pm_pl_serve( $ea_list );
pm_pl_true( is_wp_error( Purrfect_Match_Pawlytics_Sync::sync_request( array( 'pm_earlier' => '1' ) ) ) && empty( $GLOBALS['pm_wp']['cron'] ), 'asking needs the nonce' );
$ea_last_sync = get_option( Purrfect_Match_Pawlytics_Sync::RESULT_OPTION );
Purrfect_Match_Pawlytics_Sync::sync_request( $ea_ask );
pm_pl_same( array( 1, array() ), array( count( $GLOBALS['pm_wp']['cron'][ Purrfect_Match_Pawlytics_Sync::EARLIER_HOOK ] ), $GLOBALS['pm_wp']['http_calls'] ), 'it runs in the background, not while staff wait' );
pm_pl_true( false !== strpos( $ea_html(), 'in the background' ), 'and settings say so' );
update_option( $ea_opt, array( 'time' => time() - 601, 'state' => 'waiting', 'added' => 0 ) );
pm_pl_true( false !== strpos( $ea_html(), 'hasn&#039;t run, or didn&#039;t finish' ), 'a job that never finished says so' );

pm_pl_same( array( 'done', 2 ), array_values( array_intersect_key( Purrfect_Match_Pawlytics_Sync::add_earlier_adoptions(), array( 'state' => 1, 'added' => 1 ) ) ), 'the job adds the recent ones' );
pm_pl_same( array( 'Early Listed', 'Early Trashed', 'Early New', 'Early Edge' ), $ea_names(), 'only those with an adoption date in the last 90 days that staff haven\'t trashed or deleted' );
$ea_post = pm_pl_post_for( $ea_new['id'] );
pm_pl_same( array( 'publish', 'adopted', $ea_day( 5 ) ), array( $GLOBALS['pm_wp']['posts'][ $ea_post ]['post_status'], get_post_meta( $ea_post, '_pm_pl_outcome', true ), get_post_meta( $ea_post, '_pm_pl_adopted_on', true ) ), 'each has a published page, marked adopted, with its month' );
pm_pl_same( array( 'adopted', $ea_new['id'], $ea_day( 5 ) ), array( $GLOBALS['pm_wp']['posts'][ $ea_post ]['meta_input']['_pm_pl_outcome'], $GLOBALS['pm_wp']['posts'][ $ea_post ]['meta_input']['_pm_pl_id'], $GLOBALS['pm_wp']['posts'][ $ea_post ]['meta_input']['_pm_pl_adopted_on'] ), 'all of it stored with the page, so a job cut short leaves no half-made or second page, nor one with an Apply button' );
pm_pl_same( array( 'Early New', 'Early Edge' ), array_column( Purrfect_Match_Success_Stories::entries( 'adopted', 12 ), 'name' ), 'and is in the Adopted gallery' );
pm_pl_same( array( 'Early Listed' ), array_column( Purrfect_Match_Pet_Pages::cards( 'any' ), 'name' ), 'not in the list of Pets to adopt' );
pm_pl_true( false === strpos( serialize( $GLOBALS['pm_wp']['meta'] ) . serialize( $GLOBALS['pm_wp']['posts'] ), 'SENTINEL' ), 'nothing outside the allow-list is stored' );
pm_pl_same( $ea_last_sync, get_option( Purrfect_Match_Pawlytics_Sync::RESULT_OPTION ), 'the last sync\'s own result is untouched' );
pm_pl_true( false !== strpos( $ea_html(), '2 adopted Pets added' ), 'settings say how many' );
pm_pl_same( 0, Purrfect_Match_Pawlytics_Sync::add_earlier_adoptions()['added'], 'asking again adds nothing twice' );

$ea_feed = array( 'pages' => array(), 'pets' => array() );
pm_pl_serve( $ea_list, array(), $ea_feed );
Purrfect_Match_Pawlytics_Sync::run();
pm_pl_same( array( 'publish', 'adopted' ), array( $GLOBALS['pm_wp']['posts'][ $ea_post ]['post_status'], get_post_meta( $ea_post, '_pm_pl_outcome', true ) ), 'the next full sync leaves those pages up' );
$ea_back = $ea_list;
$ea_back['adoptable'][0][] = $ea_rec( 1, 'Early New', 5, 'adoptable' );
pm_pl_serve( $ea_back, array(), $ea_feed );
Purrfect_Match_Pawlytics_Sync::run();
pm_pl_same( '', get_post_meta( $ea_post, '_pm_pl_outcome', true ), 'one that returns to the rescue is listed again' );

// Failures add nothing and say why.
foreach ( array( $ea_new['id'], $ea_edge['id'] ) as $id ) {
	unset( $GLOBALS['pm_wp']['posts'][ pm_pl_post_for( $id ) ] );
}
$ea_before = $ea_names();
pm_pl_serve( $ea_list, array( 'adopted|1' => array( 500 ) ) );
pm_pl_true( 'done' !== Purrfect_Match_Pawlytics_Sync::add_earlier_adoptions()['state'] && $ea_before === $ea_names(), 'a list that can\'t be read to the end adds nothing' );
pm_pl_true( false !== strpos( $ea_html(), 'weren&#039;t all added' ), 'and settings say so' );
pm_pl_serve( $ea_list, array( 'adopted|0' => array( 429, '', array( 'retry-after' => '120' ) ) ) );
pm_pl_same( 'rate_limited', Purrfect_Match_Pawlytics_Sync::add_earlier_adoptions()['state'], 'a rate limit stops it' );
pm_pl_true( false !== strpos( $ea_html(), 'asked us to wait another' ), 'and settings say how long to wait' );
pm_pl_serve( $ea_list );
pm_pl_same( array( 'rate_limited', array(), $ea_before ), array( Purrfect_Match_Pawlytics_Sync::add_earlier_adoptions()['state'], $GLOBALS['pm_wp']['http_calls'], $ea_names() ), 'and nothing is asked until the wait is over' );
unset( $GLOBALS['pm_wp']['options'][ Purrfect_Match_Pawlytics_Sync::RETRY_OPTION ] );
$GLOBALS['pm_wp']['insert_fails'] = true;
pm_pl_same( 'not_saved', Purrfect_Match_Pawlytics_Sync::add_earlier_adoptions()['state'], 'pages WordPress can\'t save are not a success' );
$GLOBALS['pm_wp']['insert_fails'] = false;
// Bringing deleted Pets back is for those still listed: an adopted one staff deleted stays deleted.
$ea_gone = $ea_list['adopted'][1][2]['id'];
update_option( Purrfect_Match_Pawlytics_Sync::DELETED_OPTION, array( $ea_gone ) );
pm_pl_serve( $ea_list, array(), $ea_feed );
Purrfect_Match_Pawlytics_Sync::sync_request( array( 'pm_bring_back' => '1', '_wpnonce' => 'nonce:pm_pawlytics_sync' ) );
Purrfect_Match_Pawlytics_Sync::add_earlier_adoptions();
pm_pl_same( array( array( $ea_gone ), 0 ), array( Purrfect_Match_Pawlytics_Sync::deleted_ids(), pm_pl_post_for( $ea_gone ) ), 'an adopted Pet staff deleted never comes back' );
$GLOBALS['pm_wp']['http_calls'] = array();
pm_wp_save_settings( $base + array( 'listing_source' => 'petfinder' ) );
$GLOBALS['pm_wp']['cron'] = array();
Purrfect_Match_Pawlytics_Sync::sync_request( $ea_ask );
pm_pl_same( array( array(), 'wrong_source', array() ), array( $GLOBALS['pm_wp']['cron'], Purrfect_Match_Pawlytics_Sync::add_earlier_adoptions()['state'], $GLOBALS['pm_wp']['http_calls'] ), 'on a Petfinder site nothing is asked' );
pm_wp_save_settings( $base + array( 'listing_source' => 'pawlytics', 'pawlytics_key' => $KEY ) );
unset( $GLOBALS['pm_wp']['options'][ $ea_opt ], $GLOBALS['pm_wp']['options'][ Purrfect_Match_Pawlytics_Sync::DELETED_OPTION ] );

/* ---- Ticket 12: privacy wording ---------------------------------------------------------- */

$GLOBALS['pm_wp']['policy'] = array();
pm_wp_save_settings( $base + array( 'listing_source' => 'petfinder' ) );
( new Purrfect_Match_Pawlytics_Sync() )->add_policy_text();
pm_pl_same( array(), $GLOBALS['pm_wp']['policy'], 'a Petfinder site gets no Pawlytics privacy wording' );
pm_wp_save_settings( $base + array( 'listing_source' => 'pawlytics', 'pawlytics_key' => $KEY ) );
( new Purrfect_Match_Pawlytics_Sync() )->add_policy_text();
$policy = isset( $GLOBALS['pm_wp']['policy']['Purrfect Match (Pawlytics)'] ) ? $GLOBALS['pm_wp']['policy']['Purrfect Match (Pawlytics)'] : '';
pm_pl_true( false !== strpos( $policy, 'nothing about you is sent to Pawlytics' ) && false !== strpos( $policy, 'image servers' ), 'a Pawlytics site gets suggested privacy wording: what is read, and that photos load from Pawlytics' );
pm_pl_true( isset( $GLOBALS['pm_wp']['hooks']['admin_init'] ), 'added from admin_init' );

/* ---- Ticket 12: uninstall leaves nothing behind -------------------------------------------- */

// Seed: Pet posts in every state, with staff and sync meta; every option; the schedules.
pm_s4_fresh( pm_o_pets( array( pm_pl_record( 'un100000-0000-4000-8000-000000000001', 'Gone One' ), pm_pl_record( 'un200000-0000-4000-8000-000000000002', 'Gone Two' ) ) ) );
$un_posts = array_keys( pm_pl_pets() );
$GLOBALS['pm_wp']['posts'][ $un_posts[1] ]['post_status'] = 'trash';
$un_draft = wp_insert_post( array( 'post_type' => 'pm_pet', 'post_status' => 'draft', 'post_title' => 'Draft Pet' ) );
update_post_meta( $un_posts[0], '_pm_success_story', 'A story.' );
update_post_meta( $un_posts[0], '_pm_featured', '1' );
$un_other = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'A blog post' ) );
foreach ( array( 'purrfect_match_pawlytics_last_ok', 'purrfect_match_pawlytics_org', 'purrfect_match_pawlytics_org_error', 'purrfect_match_site_numbers', 'purrfect_match_pawlytics_cursor', 'purrfect_match_pawlytics_retry_at', 'pm_pawlytics_sync_lock', 'purrfect_match_pet_rewrite', 'purrfect_match_died_pets', Purrfect_Match_Pawlytics_Sync::RESULT_OPTION ) as $name ) {
	update_option( $name, array( 'x' ) );
}
$GLOBALS['pm_wp']['options']['unrelated_option'] = 'keep';
$GLOBALS['pm_wp']['options']['rewrite_rules'] = array( 'pets/([^/]+)/?$' => 'index.php?pm_pet=$matches[1]' );
foreach ( array( Purrfect_Match_Pawlytics_Sync::CRON_HOOK, Purrfect_Match_Pawlytics_Sync::EARLIER_HOOK, Purrfect_Match_Site_Numbers::CRON_HOOK ) as $hook ) {
	wp_schedule_event( time(), 'daily', $hook );
}
// The plugin's own option names, as the code knows them: uninstall.php must remove each.
$plugin_options = array( Purrfect_Match_Settings::OPTION, Purrfect_Match_Pawlytics_Sync::RESULT_OPTION, Purrfect_Match_Site_Numbers::ERROR, Purrfect_Match_Pawlytics_Sync::LAST_OK_OPTION, Purrfect_Match_Pawlytics_Sync::CURSOR_OPTION, Purrfect_Match_Pawlytics_Sync::RETRY_OPTION, Purrfect_Match_Pawlytics_Sync::LOCK, Purrfect_Match_Pawlytics_Sync::FLUSHED_OPTION, Purrfect_Match_Pawlytics_Org::OPTION, Purrfect_Match_Pawlytics_Org::ERROR, Purrfect_Match_Site_Numbers::OPTION, Purrfect_Match_Pet_Outcomes::DIED_OPTION, Purrfect_Match_Pawlytics_Sync::DELETED_OPTION, Purrfect_Match_Pawlytics_Sync::EARLIER_OPTION, Purrfect_Match_Applications::PENDING_OPTION );

// WordPress pieces uninstall.php uses.
if ( ! function_exists( 'wp_roles' ) ) {
	function wp_roles() {
		return (object) array( 'role_objects' => array() );
	}
}
if ( ! function_exists( 'is_multisite' ) ) {
	function is_multisite() {
		return false;
	}
}
$GLOBALS['wpdb'] = new class() {
	public $options = 'wp_options';
	public $queries = array();
	public function esc_like( $text ) {
		return addcslashes( $text, '_%\\' );
	}
	public function prepare( $query, ...$args ) {
		return vsprintf( str_replace( '%s', "'%s'", $query ), $args );
	}
	public function query( $sql ) {
		$this->queries[] = $sql;
		return 0;
	}
};
foreach ( $plugin_options as $name ) {
	// Every one of them exists, so its absence afterwards means something.
	if ( ! array_key_exists( $name, $GLOBALS['pm_wp']['options'] ) ) {
		$GLOBALS['pm_wp']['options'][ $name ] = 'left over';
	}
}
define( 'WP_UNINSTALL_PLUGIN', 'purrfect-match/purrfect-match.php' );
require dirname( __DIR__ ) . '/uninstall.php';

$left = array_filter( $GLOBALS['pm_wp']['posts'], function ( $post ) { return 'pm_pet' === $post['post_type']; } );
pm_pl_same( array(), $left, 'uninstall deletes every Pet post, published, draft or trashed' );
foreach ( array_merge( $un_posts, array( $un_draft ) ) as $id ) {
	pm_pl_true( ! isset( $GLOBALS['pm_wp']['meta'][ $id ] ), 'and all its meta (sync fields, Success story, staff pick)' );
}
pm_pl_true( isset( $GLOBALS['pm_wp']['posts'][ $un_other ] ), 'leaving other posts alone' );
foreach ( $plugin_options as $name ) {
	pm_pl_true( ! array_key_exists( $name, $GLOBALS['pm_wp']['options'] ), 'uninstall deletes the option ' . $name );
}
pm_pl_same( 'keep', $GLOBALS['pm_wp']['options']['unrelated_option'], 'and leaves other plugins\' options alone' );
pm_pl_true( ! array_key_exists( 'rewrite_rules', $GLOBALS['pm_wp']['options'] ), 'the Pet page addresses go too (WordPress rebuilds its rewrite rules)' );
pm_pl_true( empty( $GLOBALS['pm_wp']['cron'][ Purrfect_Match_Pawlytics_Sync::CRON_HOOK ] ) && empty( $GLOBALS['pm_wp']['cron'][ Purrfect_Match_Pawlytics_Sync::EARLIER_HOOK ] ) && empty( $GLOBALS['pm_wp']['cron'][ Purrfect_Match_Site_Numbers::CRON_HOOK ] ), 'it stops the sync and Site numbers jobs' );
pm_pl_true( false !== strpos( implode( "\n", $GLOBALS['wpdb']->queries ), '_transient\_pm\_pawlytics\_%' ) && false !== strpos( implode( "\n", $GLOBALS['wpdb']->queries ), '_transient\_timeout\_pm\_pawlytics\_%' ), 'and deletes the Pawlytics transients (test results), with their timeouts' );

pm_report_end( 'PAWLYTICS VERIFICATION PASSED' );
