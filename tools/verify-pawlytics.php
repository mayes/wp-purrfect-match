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
foreach ( array( 'petfinder', 'pawlytics' ) as $source ) {
	pm_wp_save_settings( $base + array( 'listing_source' => $source, 'pawlytics_key' => $KEY ) );
		list( $html, $config ) = pm_pl_render();
	pm_pl_same( pm_pl_output( $baseline_html ), pm_pl_output( $html ), 'with ' . $source . ' chosen and a key saved, the Widget\'s HTML and config are unchanged' );
	pm_pl_same( $baseline_config, $config, 'and its config' );
	pm_pl_true( false === strpos( json_encode( $config ), 'ABCDEF' ) && false === stripos( $html, 'pawlytics' ), 'the key and the source never reach the page' );
}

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
