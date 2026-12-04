<?php
/**
 * CLI checks for the Applications module (`.scratch/roadmap.md`, step 1), driven through the
 * settings save path and the shortcode's rendered output.
 *
 * Usage: php tools/verify-applications.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 2 );
}

require __DIR__ . '/wp-stubs.php';
require dirname( __DIR__ ) . '/purrfect-match.php';

function pm_apps_fail( $message ) {
	fwrite( STDERR, 'APPLICATIONS FAILURE: ' . $message . "\n" );
	exit( 1 );
}

function pm_apps_same( $expected, $actual, $message ) {
	if ( $expected !== $actual ) {
		pm_apps_fail( $message . "\n  expected: " . var_export( $expected, true ) . "\n  actual:   " . var_export( $actual, true ) );
	}
}

function pm_apps_true( $condition, $message ) {
	if ( ! $condition ) {
		pm_apps_fail( $message );
	}
}

/** Render [purrfect_match] with the saved settings; return [html, config]. */
function pm_apps_render( array $atts = array() ) {
	$html = Purrfect_Match::instance()->render_shortcode( $atts );
	pm_apps_true( 1 === preg_match( '/data-pm-config="([^"]*)"/', $html, $m ), 'the Widget must carry its config' );
	return array( $html, json_decode( html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' ), true ) );
}

$base = array(
	'organization'      => 'XY1234',
	'adoption_form_url' => 'https://rescue.example.org/apply/',
);

/* ---- Settings save path ------------------------------------------------ */

$settings = new Purrfect_Match_Settings();
$off      = $settings->sanitize( array() );
pm_apps_same( 0, $off['applications'], 'the Applications module must be off unless ticked' );
pm_apps_same( 'link', $off['adoption_form_mode'], 'the Adoption form mode must default to Link (today\'s behaviour)' );
pm_apps_same( 3, $off['shortlist_cap'], 'the most Pets per Application must default to 3' );
pm_apps_same( 'Applications are paused right now. Please check back soon.', $off['applications_paused_message'], 'an empty paused message must save the default' );

$saved = $settings->sanitize(
	array(
		'applications'                => '1',
		'adoption_form_mode'          => 'off',
		'shortlist_cap'               => '2',
		'applications_paused_message' => 'We are full until March.',
	)
);
pm_apps_same( 1, $saved['applications'], 'a ticked Applications module must save as 1' );
pm_apps_same( 'off', $saved['adoption_form_mode'], 'the Off mode must be kept' );
pm_apps_same( 2, $saved['shortlist_cap'], 'a valid cap must be kept' );
pm_apps_same( 'We are full until March.', $saved['applications_paused_message'], 'the paused message must be kept' );

foreach ( array( 'builtin' => 'builtin', 'off' => 'off', 'link' => 'link', 'BUILTIN' => 'link', 'delete' => 'link', '' => 'link' ) as $submitted => $expected ) {
	pm_apps_same( $expected, $settings->sanitize( array( 'adoption_form_mode' => $submitted ) )['adoption_form_mode'], 'mode "' . $submitted . '" must save as ' . $expected );
}
foreach ( array( '0' => 1, '1' => 1, '10' => 10, '25' => 10, 'abc' => 1 ) as $submitted => $expected ) {
	pm_apps_same( $expected, $settings->sanitize( array( 'shortlist_cap' => (string) $submitted ) )['shortlist_cap'], 'cap "' . $submitted . '" must save as ' . $expected );
}

/* ---- Module off: the Widget is exactly as before ------------------------ */

pm_wp_save_settings( $base );
list( $html, $config ) = pm_apps_render();
pm_apps_true( ! array_key_exists( 'applications', $config ), 'with the module off, the Widget config must not mention Applications' );
pm_apps_same( 'https://rescue.example.org/apply/', $config['adoptionFormUrl'], 'with the module off, the Adoption form link must be unchanged' );
pm_apps_true( false === strpos( $html, 'pm-paused' ), 'with the module off, no paused message may render' );

/* ---- Module on, Link mode ------------------------------------------------ */

pm_wp_save_settings( $base + array( 'applications' => '1', 'adoption_form_mode' => 'link', 'shortlist_cap' => '2' ) );
list( $html, $config ) = pm_apps_render();
pm_apps_same( array( 'adoptionFormMode' => 'link', 'shortlistCap' => 2, 'pausedMessage' => 'Applications are paused right now. Please check back soon.' ), $config['applications'], 'the Widget must receive the Adoption form mode, Shortlist cap and paused message' );
pm_apps_same( 'https://rescue.example.org/apply/', $config['adoptionFormUrl'], 'Link mode must keep the Adoption form link' );
pm_apps_true( false === strpos( $html, 'pm-paused' ), 'Link mode must not show the paused message' );

/* ---- Link mode adds no markup: same HTML as module off, config aside ---- */

$strip_config = function ( $html ) {
	// Ignore the config and the per-instance id (pm-1, pm-2, …).
	return preg_replace( array( '/data-pm-config="[^"]*"/', '/\bpm-\d+\b/' ), array( 'data-pm-config=""', 'pm-N' ), $html );
};
pm_wp_save_settings( $base );
list( $module_off_html ) = pm_apps_render();
pm_wp_save_settings( $base + array( 'applications' => '1', 'adoption_form_mode' => 'link' ) );
list( $link_html ) = pm_apps_render();
pm_apps_same( 1, substr_count( $link_html, '<div class="pm-shortlist" data-pm-shortlist></div>' ), 'with the module on, the Widget must carry one Shortlist strip' );
pm_apps_true( false === strpos( $module_off_html, 'data-pm-shortlist' ), 'with the module off, there must be no Shortlist strip' );
$without_strip = str_replace( "<div class=\"pm-shortlist\" data-pm-shortlist></div>\n\t\t\t", '', $link_html );
pm_apps_same( $strip_config( $module_off_html ), $strip_config( $without_strip ), 'the module may add only the Shortlist strip in Link mode' );
pm_apps_true( false !== strpos( $module_off_html, "</div>\n\t\t\t<div class=\"pm-grid\"" ) || false !== strpos( $module_off_html, "\t\t\t<div class=\"pm-grid\"" ), 'the grid must keep its original indentation' );
pm_apps_true( false === strpos( $module_off_html, "\t\t\t\t\t\t<div class=\"pm-grid\"" ), 'the module must not leave stray whitespace before the grid' );

/* ---- Module on, Off mode: paused, no Apply ------------------------------ */

pm_wp_save_settings( $base + array( 'applications' => '1', 'adoption_form_mode' => 'off', 'applications_paused_message' => 'We are full until March.' ) );
list( $html, $config ) = pm_apps_render( array( 'adoption_form_url' => 'https://rescue.example.org/other/' ) );
pm_apps_same( '', $config['adoptionFormUrl'], 'Off mode must remove the Apply link, even one set on the shortcode' );
pm_apps_same( 'off', $config['applications']['adoptionFormMode'], 'Off mode must reach the Widget config' );
pm_apps_same( 1, substr_count( $html, 'class="pm-paused"' ), 'Off mode must show the paused message once' );
pm_apps_true( 1 === preg_match( '#<p class="pm-paused" role="note">We are full until March\.</p>#', $html ), 'the paused message must render in the admin\'s words' );

// Several Widgets on one page: each shows the message once.
list( $second_html ) = pm_apps_render();
pm_apps_same( 1, substr_count( $second_html, 'class="pm-paused"' ), 'a second Widget on the page must show its own paused message once' );

/* ---- Question sets ------------------------------------------------------ */

$steps = Purrfect_Match_Questions::for_type( 'adoption' );
pm_apps_same( array( 'about', 'home', 'review' ), array_keys( $steps ), 'the Adoption form must have About you, Home and Review steps (Pets is the first step, from the Shortlist)' );
$adoption = Purrfect_Match_Questions::flat( 'adoption' );
pm_apps_same( array( 'first_name', 'last_name', 'email', 'phone', 'city', 'home_type', 'own_rent', 'landlord_ok', 'household', 'household_agree', 'other_pets', 'living', 'hours_alone', 'experience', 'vet', 'why', 'agreement' ), array_keys( $adoption ), 'the default Adoption questions' );
pm_apps_same( array(), Purrfect_Match_Questions::for_type( 'surrender' ), 'an unknown Application type has no questions' );

/* ---- Submission (Built-in mode) ----------------------------------------- */

/** Call a registered route's callback (and its permission check) the way WordPress does. */
function pm_apps_call( $route, $method, array $params = array() ) {
	pm_apps_true( isset( $GLOBALS['pm_wp']['routes'][ $route ] ), 'route ' . $route . ' must be registered' );
	foreach ( $GLOBALS['pm_wp']['routes'][ $route ] as $endpoint ) {
		if ( $endpoint['methods'] === $method ) {
			$request = new PM_WP_Request( $params );
			$allowed = call_user_func( $endpoint['permission_callback'], $request );
			if ( true !== $allowed ) {
				return $allowed;
			}
			return call_user_func( $endpoint['callback'], $request );
		}
	}
	pm_apps_fail( $method . ' ' . $route . ' must be registered' );
}

function pm_apps_status( $response ) {
	return $response instanceof WP_Error ? (int) $response->data['status'] : (int) $response->status;
}

function pm_apps_answers( array $override = array() ) {
	return array_merge(
		array(
			'first_name' => 'Sam',
			'last_name'  => 'Rivera',
			'email'      => 'sam@example.test',
			'phone'      => '555-0100',
			'city'       => 'Springfield',
			'home_type'  => 'house',
			'own_rent'   => 'rent',
			'landlord_ok' => 'yes',
			'household'  => "Two adults.\nOne child, 9.",
			'household_agree' => 'yes',
			'living'     => 'indoors',
			'hours_alone' => 'under_4',
			'vet'        => '',
			'other_pets' => '',
			'experience' => 'Cats all my life.',
			'why'        => 'They are a bonded pair <3',
			'agreement'  => true,
		),
		$override
	);
}

/** A complete submission whose form was opened $age seconds ago. */
function pm_apps_submission( $age = 30, array $override = array() ) {
	$token = Purrfect_Match_Applications::issue_token( time() - $age );
	return array_merge(
		array(
			'type'    => 'adoption',
			'token'   => $token,
			'website' => '',
			'pets'    => array( array( 'id' => '101', 'name' => 'Mochi' ), array( 'id' => '102', 'name' => 'Juniper' ) ),
			'answers' => pm_apps_answers(),
		),
		$override
	);
}

function pm_apps_reset_store() {
	$GLOBALS['pm_wp']['posts']        = array();
	$GLOBALS['pm_wp']['transients']   = array();
	$GLOBALS['pm_wp']['insert_fails'] = false;
	$GLOBALS['pm_wp']['meta_fails']   = false;
	$_SERVER['REMOTE_ADDR']           = '203.0.113.7';
}

$route = Purrfect_Match_REST::NS . '/applications';
$token_route = Purrfect_Match_REST::NS . '/applications/token';

// Module off: fully inert. No routes, no post type.
pm_wp_save_settings( $base );
$GLOBALS['pm_wp']['routes'] = array();
$GLOBALS['pm_wp']['post_types'] = array();
$applications = new Purrfect_Match_Applications();
$applications->register_routes();
$applications->register_post_type();
pm_apps_same( array(), $GLOBALS['pm_wp']['routes'], 'with the module off, no Application routes may exist' );
pm_apps_same( array(), $GLOBALS['pm_wp']['post_types'], 'with the module off, no Application post type may exist' );

// Link mode: routes exist but refuse submissions.
pm_wp_save_settings( $base + array( 'applications' => '1', 'adoption_form_mode' => 'link' ) );
$applications->register_routes();
pm_apps_reset_store();
pm_apps_same( 403, pm_apps_status( pm_apps_call( $route, 'POST', pm_apps_submission() ) ), 'Link mode must refuse built-in submissions' );
pm_apps_same( array(), $GLOBALS['pm_wp']['posts'], 'a refused submission stores nothing' );

// Built-in mode.
pm_wp_save_settings( $base + array( 'applications' => '1', 'adoption_form_mode' => 'builtin', 'shortlist_cap' => '2' ) );
pm_apps_same( 'builtin', Purrfect_Match_Settings::adoption_form_mode(), 'Built-in mode must save' );
$applications->register_post_type();
$type_args = $GLOBALS['pm_wp']['post_types'][ Purrfect_Match_Applications::POST_TYPE ];
pm_apps_true( false === $type_args['public'] && false === $type_args['publicly_queryable'] && false === $type_args['show_in_rest'] && true === $type_args['exclude_from_search'], 'Applications must be private: not public, not queryable, not in the REST API' );

// The Widget gets what the form needs, and nothing about anyone.
list( $html, $config ) = pm_apps_render();
pm_apps_same( 'https://site.example.test/wp-json/purrfect-match/v1/applications', $config['applications']['applyUrl'], 'Built-in mode must tell the Widget where to send applications' );
pm_apps_same( 'https://site.example.test/wp-json/purrfect-match/v1/applications/token', $config['applications']['tokenUrl'], 'Built-in mode must tell the Widget where to get a form token' );
pm_apps_same( $steps, $config['applications']['questions'], 'the Widget must render the same question set the server validates' );
pm_apps_true( false === strpos( json_encode( $config ), 'token":' ) && ! isset( $config['applications']['token'] ), 'the Widget config must never carry a form token (cached pages would stale it)' );
pm_apps_same( 1, substr_count( $html, '<div class="pm-apply" data-pm-apply hidden></div>' ), 'Built-in mode must give the form a place in the Widget' );
pm_wp_save_settings( $base + array( 'applications' => '1', 'adoption_form_mode' => 'link' ) );
list( $html, $config ) = pm_apps_render();
pm_apps_true( false === strpos( $html, 'data-pm-apply' ) && ! isset( $config['applications']['applyUrl'] ), 'Link mode must not carry the built-in form' );
pm_wp_save_settings( $base + array( 'applications' => '1', 'adoption_form_mode' => 'builtin', 'shortlist_cap' => '2' ) );

// Every message the Widget script shows is translatable (in the strings map).
preg_match_all( "/message\\( '([a-zA-Z]+)'/", file_get_contents( dirname( __DIR__ ) . '/assets/js/purrfect-match.js' ), $pm_keys );
$pm_missing = array_diff( array_unique( $pm_keys[1] ), array_keys( $config['strings'] ) );
pm_apps_same( array(), array_values( $pm_missing ), 'every message() key in the Widget script must have a translatable string' );

// The token route hands out a fresh form token (page caches can't stale it).
pm_apps_reset_store();
$issued = pm_apps_call( $token_route, 'GET' );
pm_apps_same( 200, pm_apps_status( $issued ), 'the form token route must answer' );
pm_apps_true( is_string( $issued->data['token'] ) && '' !== $issued->data['token'], 'the form token route must return a token' );

// A good submission is stored as a private Application.
$response = pm_apps_call( $route, 'POST', pm_apps_submission() );
pm_apps_same( 200, pm_apps_status( $response ), 'a complete submission must succeed' );
pm_apps_same( array( 'ok' => true, 'pets' => array( 'Mochi', 'Juniper' ) ), $response->data, 'success must name the Pets, and nothing about the applicant' );
pm_apps_same( 1, count( $GLOBALS['pm_wp']['posts'] ), 'a submission must store one Application' );
$post = reset( $GLOBALS['pm_wp']['posts'] );
pm_apps_same( Purrfect_Match_Applications::POST_TYPE, $post['post_type'], 'stored as an Application' );
pm_apps_same( 'private', $post['post_status'], 'Applications must be private posts' );
pm_apps_same( 'adoption', $post['meta_input']['_pm_type'], 'the Application type must be stored' );
pm_apps_same( 'new', $post['meta_input']['_pm_status'], 'a new Application has status New' );
pm_apps_same( array( array( 'id' => '101', 'name' => 'Mochi' ), array( 'id' => '102', 'name' => 'Juniper' ) ), $post['meta_input']['_pm_pets'], 'the Pets must be stored as submitted' );
$stored = $post['meta_input']['_pm_answers'];
pm_apps_same( array_keys( $adoption ), array_keys( $stored ), 'every question must have an answer slot, in order, and nothing else' );
pm_apps_same( "Two adults.\nOne child, 9.", $stored['household'], 'long answers keep their line breaks' );
pm_apps_same( 'They are a bonded pair <3', $stored['why'], 'answers are plain text, stored as typed (escaped where shown)' );
pm_apps_same( '1', $stored['agreement'], 'a ticked agreement is stored as 1' );
pm_apps_same( '', $stored['other_pets'], 'an optional blank answer is stored empty' );
pm_apps_same( 'Adoption: Sam Rivera', $post['post_title'], 'the Application title names its type and applicant' );

// Unknown answers are dropped; stray HTML and control characters cleaned.
pm_apps_reset_store();
pm_apps_call( $route, 'POST', pm_apps_submission( 30, array( 'answers' => pm_apps_answers( array( 'admin' => 'yes', 'city' => "Spring\x07field  \n", 'first_name' => array( 'Sam' ) ) ) ) ) );
pm_apps_same( 0, count( $GLOBALS['pm_wp']['posts'] ), 'a non-text answer must be refused' );
pm_apps_call( $route, 'POST', pm_apps_submission( 30, array( 'answers' => pm_apps_answers( array( 'admin' => 'yes', 'city' => "Spring\x07field  \n" ) ) ) ) );
$post = reset( $GLOBALS['pm_wp']['posts'] );
pm_apps_true( ! array_key_exists( 'admin', $post['meta_input']['_pm_answers'] ), 'answers outside the question set must be dropped' );
pm_apps_same( 'Spring field', $post['meta_input']['_pm_answers']['city'], 'control characters and extra whitespace must be cleaned' );

// Validation: friendly per-field errors, nothing stored.
$invalid = array(
	'missing email'      => array( array( 'email' => '' ), 'email' ),
	'bad email'          => array( array( 'email' => 'not-an-email' ), 'email' ),
	'unknown option'     => array( array( 'home_type' => 'castle' ), 'home_type' ),
	'no agreement'       => array( array( 'agreement' => false ), 'agreement' ),
	'too long'           => array( array( 'first_name' => str_repeat( 'a', 101 ) ), 'first_name' ),
	'blank required'     => array( array( 'why' => "  \n " ), 'why' ),
);
foreach ( $invalid as $case => $spec ) {
	pm_apps_reset_store();
	$response = pm_apps_call( $route, 'POST', pm_apps_submission( 30, array( 'answers' => pm_apps_answers( $spec[0] ) ) ) );
	pm_apps_same( 400, pm_apps_status( $response ), $case . ' must be refused' );
	pm_apps_same( array( $spec[1] ), array_keys( $response->data['errors'] ), $case . ' must name exactly the field to fix' );
	pm_apps_same( array(), $GLOBALS['pm_wp']['posts'], $case . ' must store nothing' );
	pm_apps_true( false === strpos( json_encode( $response ), 'Rivera' ), $case . ': an error must not echo the applicant\'s answers' );
}

// Pets: at least one, at most the cap, plain text.
foreach ( array(
	'no pets'     => array(),
	'over cap'    => array( array( 'id' => '1', 'name' => 'A' ), array( 'id' => '2', 'name' => 'B' ), array( 'id' => '3', 'name' => 'C' ) ),
	'not a list'  => 'Mochi',
	'nameless'    => array( array( 'id' => '1', 'name' => '' ) ),
) as $case => $pets ) {
	pm_apps_reset_store();
	$response = pm_apps_call( $route, 'POST', pm_apps_submission( 30, array( 'pets' => $pets ) ) );
	pm_apps_same( 400, pm_apps_status( $response ), $case . ' must be refused' );
	pm_apps_same( array( 'pets' ), array_keys( $response->data['errors'] ), $case . ' must point at the Pets step' );
	pm_apps_same( array(), $GLOBALS['pm_wp']['posts'], $case . ' must store nothing' );
}
pm_apps_reset_store();
pm_apps_call( $route, 'POST', pm_apps_submission( 30, array( 'pets' => array( array( 'id' => '<b>9</b>', 'name' => "Mo\x00chi <i>" ) ) ) ) );
$post = reset( $GLOBALS['pm_wp']['posts'] );
pm_apps_same( array( array( 'id' => '<b>9</b>', 'name' => 'Mo chi <i>' ) ), $post['meta_input']['_pm_pets'], 'Pet snapshots are plain text (escaped where shown)' );

// Spam checks.
pm_apps_reset_store();
$response = pm_apps_call( $route, 'POST', pm_apps_submission( 30, array( 'website' => 'http://spam.example' ) ) );
pm_apps_same( 200, pm_apps_status( $response ), 'a filled honeypot looks like success to the bot' );
pm_apps_same( array(), $GLOBALS['pm_wp']['posts'], 'a filled honeypot stores nothing' );

pm_apps_reset_store();
$response = pm_apps_call( $route, 'POST', pm_apps_submission( 2 ) );
pm_apps_same( 400, pm_apps_status( $response ), 'a form filled in under the minimum time must be refused' );
pm_apps_same( 'pm_too_fast', $response->code, 'too fast must say so' );
pm_apps_same( array(), $GLOBALS['pm_wp']['posts'], 'too fast stores nothing' );

foreach ( array(
	'expired'  => Purrfect_Match_Applications::issue_token( time() - DAY_IN_SECONDS - 1 ),
	'tampered' => preg_replace( '/^\d+/', (string) ( time() - 60 ), Purrfect_Match_Applications::issue_token( time() - 30 ) ),
	'missing'  => '',
	'garbage'  => 'abc',
	'future'   => Purrfect_Match_Applications::issue_token( time() + 600 ),
) as $case => $token ) {
	pm_apps_reset_store();
	$response = pm_apps_call( $route, 'POST', pm_apps_submission( 30, array( 'token' => $token ) ) );
	pm_apps_same( 403, pm_apps_status( $response ), 'a ' . $case . ' form token must be refused' );
	pm_apps_same( 'pm_bad_token', $response->code, 'a ' . $case . ' token must ask the visitor to reload' );
	pm_apps_same( array(), $GLOBALS['pm_wp']['posts'], 'a ' . $case . ' token stores nothing' );
}

// An unknown Application type is refused.
pm_apps_reset_store();
$response = pm_apps_call( $route, 'POST', pm_apps_submission( 30, array( 'type' => 'surrender' ) ) );
pm_apps_same( 400, pm_apps_status( $response ), 'an Application type this site doesn\'t take must be refused' );
pm_apps_same( array(), $GLOBALS['pm_wp']['posts'], 'an unknown type stores nothing' );

// Per-address limit: 10 attempts an hour (refused answers count too, so a
// flood of bad submissions is limited), against a hash, never the address.
pm_apps_reset_store();
for ( $i = 0; $i < 3; $i++ ) {
	pm_apps_same( 400, pm_apps_status( pm_apps_call( $route, 'POST', pm_apps_submission( 30, array( 'answers' => pm_apps_answers( array( 'email' => '' ) ) ) ) ) ), 'attempt ' . ( $i + 1 ) . ' is refused for its answers' );
}
for ( $i = 3; $i < 10; $i++ ) {
	pm_apps_same( 200, pm_apps_status( pm_apps_call( $route, 'POST', pm_apps_submission() ) ), 'attempt ' . ( $i + 1 ) . ' of 10 must be allowed' );
}
$response = pm_apps_call( $route, 'POST', pm_apps_submission() );
pm_apps_same( 429, pm_apps_status( $response ), 'an eleventh attempt in an hour from one address must be refused' );
pm_apps_same( 7, count( $GLOBALS['pm_wp']['posts'] ), 'the refused eleventh stores nothing' );
pm_apps_true( false === strpos( json_encode( $GLOBALS['pm_wp']['transients'] ) . implode( ',', array_keys( $GLOBALS['pm_wp']['transients'] ) ), '203.0.113.7' ), 'the visitor\'s IP address must never be stored' );
$_SERVER['REMOTE_ADDR'] = '198.51.100.4';
pm_apps_same( 200, pm_apps_status( pm_apps_call( $route, 'POST', pm_apps_submission() ) ), 'another address has its own limit' );

// Storage failure: friendly error, nothing half-stored, nothing echoed.
pm_apps_reset_store();
$GLOBALS['pm_wp']['insert_fails'] = true;
$response = pm_apps_call( $route, 'POST', pm_apps_submission() );
pm_apps_same( 500, pm_apps_status( $response ), 'a storage failure must fail the submission' );
pm_apps_same( 'pm_not_saved', $response->code, 'a storage failure must say the application was not saved' );
pm_apps_true( false === strpos( json_encode( $response ), 'Rivera' ) && false === strpos( json_encode( $response ), 'db_insert_error' ), 'a storage failure must not echo answers or internals' );
pm_apps_same( array(), $GLOBALS['pm_wp']['transients'], 'a failed submission must not count against the visitor\'s limit' );

// The post saved but its answers didn't: roll back, so nothing is half-stored.
pm_apps_reset_store();
$GLOBALS['pm_wp']['meta_fails'] = true;
$response = pm_apps_call( $route, 'POST', pm_apps_submission() );
pm_apps_same( 'pm_not_saved', $response->code, 'an Application whose answers didn\'t save must fail' );
pm_apps_same( array(), $GLOBALS['pm_wp']['posts'], 'and must leave no empty Application behind' );

// Expired forms: the form fetches a new token itself, so the advice is to send again (a reload would lose the answers).
pm_apps_reset_store();
$response = pm_apps_call( $route, 'POST', pm_apps_submission( 30, array( 'token' => 'abc' ) ) );
pm_apps_true( false === stripos( $response->message, 'reload' ), 'the expired-form message must not tell the visitor to reload' );

echo "APPLICATIONS VERIFICATION PASSED\n";
