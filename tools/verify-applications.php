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

require __DIR__ . '/report.php';
require __DIR__ . '/wp-stubs.php';
require dirname( __DIR__ ) . '/purrfect-match.php';

function pm_apps_fail( $message ) {
	pm_report_failure( 'APPLICATIONS', $message );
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
pm_apps_same( '', $off['adoption_recipients'], 'no Adoption recipients are set by default' );
pm_apps_same( 180, $off['application_retention_days'], 'closed Applications are kept 180 days by default' );
pm_apps_same( 0, $off['pending_locked'], 'pets with an approved Application stay selectable by default' );
pm_apps_same( '', $off['adoption_prefill_param'], 'no prefill parameter by default: the hosted form opens unprefilled' );
foreach ( array( 'prefill_Pets' => 'prefill_Pets', '  prefill_Cats of interest ' => 'prefill_Cats of interest', 'entry.1234567' => 'entry.1234567', "prefill_<b>x</b>\n" => 'prefill_x' ) as $submitted => $expected ) {
	pm_apps_same( $expected, $settings->sanitize( array( 'adoption_prefill_param' => $submitted ) )['adoption_prefill_param'], 'prefill parameter "' . addcslashes( $submitted, "\n" ) . '" must save as "' . $expected . '"' );
}
pm_apps_same( 100, strlen( $settings->sanitize( array( 'adoption_prefill_param' => str_repeat( 'p', 150 ) ) )['adoption_prefill_param'] ), 'a prefill parameter is capped at 100 characters' );
pm_apps_same( str_repeat( 'p', 99 ), $settings->sanitize( array( 'adoption_prefill_param' => str_repeat( 'p', 99 ) . ' x' ) )['adoption_prefill_param'], 'a cut parameter never ends in a space' );
pm_apps_same( 1, $settings->sanitize( array( 'pending_locked' => '1' ) )['pending_locked'], 'a ticked "stop selecting pending pets" box saves as 1' );
foreach ( array( '5' => 30, '365' => 365, '99999' => 3650, 'abc' => 30 ) as $submitted => $expected ) {
	pm_apps_same( $expected, $settings->sanitize( array( 'application_retention_days' => (string) $submitted ) )['application_retention_days'], 'retention "' . $submitted . '" must save as ' . $expected );
}
foreach ( array(
	' adopt@rescue.example.org , Team@Rescue.example.org;nope, adopt@rescue.example.org ' => 'adopt@rescue.example.org, Team@Rescue.example.org',
	"a@x.test\r\nBcc: evil@x.test"                                                      => '',
	'not-an-email'                                                                       => '',
	'1@x.test,2@x.test,3@x.test,4@x.test,5@x.test,6@x.test'                              => '1@x.test, 2@x.test, 3@x.test, 4@x.test, 5@x.test',
) as $submitted => $expected ) {
	pm_apps_same( $expected, $settings->sanitize( array( 'adoption_recipients' => $submitted ) )['adoption_recipients'], 'recipients "' . addcslashes( $submitted, "\r\n" ) . '" must save as "' . $expected . '"' );
}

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
pm_apps_same( array( 'adoptionFormMode' => 'link', 'shortlistCap' => 2, 'pausedMessage' => 'Applications are paused right now. Please check back soon.', 'pendingIds' => array(), 'pendingSelectable' => true ), $config['applications'], 'the Widget must receive the Adoption form mode, Shortlist cap, paused message, and the (empty) pending Pets' );
pm_apps_same( 'https://rescue.example.org/apply/', $config['adoptionFormUrl'], 'Link mode must keep the Adoption form link' );
pm_apps_true( false === strpos( $html, 'pm-paused' ), 'Link mode must not show the paused message' );
pm_wp_save_settings( $base + array( 'applications' => '1', 'adoption_form_mode' => 'link', 'adoption_prefill_param' => 'prefill_Pets' ) );
list( , $prefill_config ) = pm_apps_render();
pm_apps_same( 'prefill_Pets', $prefill_config['applications']['prefillParam'], 'Link mode tells the Widget which form field to prefill' );
foreach ( array( 'off', 'builtin' ) as $other_mode ) {
	pm_wp_save_settings( $base + array( 'applications' => '1', 'adoption_form_mode' => $other_mode, 'adoption_prefill_param' => 'prefill_Pets' ) );
	list( , $prefill_config ) = pm_apps_render();
	pm_apps_true( ! isset( $prefill_config['applications']['prefillParam'] ), $other_mode . ' mode carries no prefill parameter' );
}
pm_wp_save_settings( $base + array( 'applications' => '1', 'adoption_form_mode' => 'link', 'shortlist_cap' => '2' ) );
list( $html, $config ) = pm_apps_render();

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
pm_apps_true( 1 === preg_match( '#data-pm-grid[^>]*></div>\s*<div class="pm-shortlist pm-shortlist-bar" data-pm-shortlist-bar></div>#', $link_html ), 'and the bar that keeps the picks in view, right after the Pets' );
pm_apps_true( false === strpos( $module_off_html, 'pm-shortlist-bar' ), 'which is only there with the module on' );
$without_strip = str_replace( array( "<div class=\"pm-shortlist\" data-pm-shortlist></div>\n\t\t\t", "<div class=\"pm-shortlist pm-shortlist-bar\" data-pm-shortlist-bar></div>\n\t\t\t" ), '', $link_html );
pm_apps_same( $strip_config( $module_off_html ), $strip_config( $without_strip ), 'the module may add only the Shortlist strip and bar in Link mode' );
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

/* ---- Application types: each fully defined in one place (audit finding 26) --- */

$settings->register_settings();
foreach ( Purrfect_Match_Application_Types::all() as $one_type ) {
	$definition = Purrfect_Match_Application_Types::get( $one_type );
	foreach ( array( 'label', 'form_name', 'apply', 'paused_setting', 'paused' ) as $part ) {
		pm_apps_true( is_string( $definition[ $part ] ) && '' !== $definition[ $part ], $one_type . ' has its ' . $part );
	}
	pm_apps_true( $definition['shortlist'] || '' !== $definition['too_many'], $one_type . ' says so when it names too many Pets' );
	foreach ( array( 'subject', 'staff', 'thanks' ) as $part ) {
		pm_apps_true( false !== strpos( $definition['emails'][ $part ], '%2$s' ), $one_type . ' has its ' . $part . ' sentence' );
		pm_apps_true( $definition['shortlist'] || is_string( $definition['emails'][ $part . '_no_pet' ] ), $one_type . ' can name no Pet, so it has a ' . $part . ' sentence without one' );
	}
	pm_apps_true( count( Purrfect_Match_Questions::defaults( $one_type ) ) > 1, $one_type . ' has its questions' );
	pm_apps_same( array(), array_diff_key( Purrfect_Match_Application_Types::settings_fields( $one_type ), Purrfect_Match_Settings::defaults() ), 'every setting ' . $one_type . ' shows has a default' );
	foreach ( array_keys( Purrfect_Match_Application_Types::settings_fields( $one_type ) ) as $field_key ) {
		pm_apps_same( 1, count( array_keys( $GLOBALS['pm_wp']['settings_fields'], 'pm_' . $field_key, true ) ), $field_key . ' is on the settings screen, once' );
	}
	pm_apps_same( array(), array_diff_key( Purrfect_Match_Application_Types::setting_defaults( $one_type ), $settings->sanitize( array() ) ), 'and every one it has is saved' );
}
pm_apps_same( null, Purrfect_Match_Application_Types::get( 'volunteer' ), 'an unknown type has no definition' );

/* ---- Question wording in settings (ticket 09) -------------------------- */

$wording = $settings->sanitize(
	array(
		'adoption_wording' => array(
			'why'        => array( 'label' => '  Why <b>these</b> cats?  ', 'help' => "Tell us\nabout you" ),
			'home_type'  => array( 'label' => '', 'options' => array( 'house' => 'Single-family house', 'castle' => 'Castle', 'apartment' => '' ) ),
			'email'      => array( 'label' => 'Email address', 'reset' => '1' ),
			'not_a_key'  => array( 'label' => 'Injected' ),
			'first_name' => 'not an array',
			'phone'      => array( 'label' => str_repeat( 'x', 300 ) ),
		),
	)
);
pm_apps_same(
	array(
		'phone'     => array( 'label' => str_repeat( 'x', 200 ) ),
		'home_type' => array( 'options' => array( 'house' => 'Single-family house' ) ),
		'why'       => array( 'label' => 'Why <b>these</b> cats?', 'help' => 'Tell us about you' ),
	),
	$wording['adoption_wording'],
	'saved wording keeps only overrides, in question order: known questions and choices, plain text, capped; blanks and reset questions use the default'
);
pm_apps_same( array(), $settings->sanitize( array( 'adoption_wording' => 'garbage' ) )['adoption_wording'], 'a non-array wording submission saves no overrides' );
pm_apps_same( array(), $off['adoption_wording'], 'no wording overrides by default' );

// The form and the server read the same, reworded set.
pm_wp_save_settings( $base + array( 'applications' => '1', 'adoption_form_mode' => 'builtin', 'adoption_wording' => array( 'why' => array( 'label' => 'Why these cats?', 'help' => 'A sentence or two.' ), 'home_type' => array( 'options' => array( 'house' => 'Single-family house' ) ) ) ) );
$reworded = Purrfect_Match_Questions::flat( 'adoption' );
pm_apps_same( 'Why these cats?', $reworded['why']['label'], 'a saved label replaces the default' );
pm_apps_same( 'A sentence or two.', $reworded['why']['help'], 'saved help text replaces the default' );
pm_apps_same( 'Single-family house', $reworded['home_type']['options']['house'], 'a saved choice label replaces the default' );
pm_apps_same( 'Apartment', $reworded['home_type']['options']['apartment'], 'unsaved choices keep their default' );
pm_apps_same( array( 'house', 'apartment', 'condo', 'mobile', 'other' ), array_keys( $reworded['home_type']['options'] ), 'choices themselves never change' );
pm_apps_same( 'textarea', $reworded['why']['kind'], 'nor do kinds' );
list( , $reworded_config ) = pm_apps_render();
( new Purrfect_Match_Applications() )->register_routes();
pm_apps_reset_store();
pm_apps_same( 200, pm_apps_status( pm_apps_call( Purrfect_Match_REST::NS . '/applications', 'POST', pm_apps_submission() ) ), 'the server accepts the same answers after rewording (keys and choices are unchanged)' );
$refused = pm_apps_call( Purrfect_Match_REST::NS . '/applications', 'POST', pm_apps_submission( 30, array( 'answers' => pm_apps_answers( array( 'home_type' => 'castle' ) ) ) ) );
pm_apps_same( array( 'home_type' ), array_keys( $refused->data['errors'] ), 'and still refuses choices outside the set' );
$GLOBALS['pm_wp']['routes'] = array();
pm_apps_same( 'Why these cats?', $reworded_config['applications']['questions']['home']['questions'][ array_search( 'why', array_column( $reworded_config['applications']['questions']['home']['questions'], 'key' ), true ) ]['label'], 'the Widget\'s form shows the saved wording' );

// The settings field: one group per question, defaults as placeholders, escaped.
ob_start();
$settings->render_field( array( 'key' => 'adoption_wording', 'type' => 'wording', 'desc' => '' ) );
$field = ob_get_clean();
pm_apps_true( 0 === strpos( $field, '<details class="pm-wording-set"><summary>Reword the questions (2 changed)</summary>' ) && '</details>' === substr( $field, -10 ), 'the questions are folded shut, saying how many were reworded' );
pm_apps_true( 1 === preg_match( '#<fieldset[^>]*>\s*<legend[^>]*>Why these pets\?</legend>#', $field ), 'each question gets a fieldset named by its default wording' );
pm_apps_true( 1 === preg_match( '#<label for="(pm_wording_why_label)">[^<]*</label>\s*<input[^>]*id="\1"[^>]*name="purrfect_match_options\[adoption_wording\]\[why\]\[label\]"[^>]*value="Why these cats\?"[^>]*placeholder="Why these pets\?"#', $field ), 'the label input shows the saved wording, with the default as placeholder' );
pm_apps_true( false !== strpos( $field, 'name="purrfect_match_options[adoption_wording][home_type][options][house]"' ) && false !== strpos( $field, 'value="Single-family house"' ), 'each choice can be relabelled' );
pm_apps_true( false !== strpos( $field, 'name="purrfect_match_options[adoption_wording][why][reset]"' ), 'each question can be reset to its default' );
pm_apps_true( false === strpos( $field, 'name="purrfect_match_options[adoption_wording][why][options]' ), 'questions without choices offer no choice inputs' );
pm_wp_save_settings( $base + array( 'applications' => '1', 'adoption_form_mode' => 'builtin', 'adoption_wording' => array( 'why' => array( 'label' => '"><script>x</script>' ) ) ) );
ob_start();
$settings->render_field( array( 'key' => 'adoption_wording', 'type' => 'wording', 'desc' => '' ) );
$field = ob_get_clean();
pm_apps_true( false === strpos( $field, '<script>' ), 'saved wording is escaped in the settings field' );
// Wording saved for a choice a later version removed is ignored, never added back.
$stale_options = $GLOBALS['pm_wp']['options'][ Purrfect_Match_Settings::OPTION ];
$stale_options['adoption_wording'] = array( 'home_type' => array( 'options' => array( 'castle' => 'Castle' ) ) );
$GLOBALS['pm_wp']['options'][ Purrfect_Match_Settings::OPTION ] = $stale_options;
$settings->sanitize( array() ); // Clears the settings cache, as a save does.
pm_apps_same( array( 'house', 'apartment', 'condo', 'mobile', 'other' ), array_keys( Purrfect_Match_Questions::flat( 'adoption' )['home_type']['options'] ), 'stale saved choices are ignored' );
pm_wp_save_settings( $base ); // Later sections use the default wording.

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
		if ( in_array( $method, array_map( 'trim', explode( ',', $endpoint['methods'] ) ), true ) ) {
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

/** Fresh rate limit and mail, keeping stored Applications. */
function pm_apps_reset_store_keep_posts() {
	$GLOBALS['pm_wp']['transients'] = array();
	$GLOBALS['pm_wp']['mail']       = array();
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
pm_apps_same( false, $type_args['can_export'], 'nor in WordPress\'s own export, which skips the review capability' );
pm_apps_true( 'pm_pet' !== Purrfect_Match_Application_Admin::PET_VAR && Purrfect_Match_Pets::POST_TYPE !== Purrfect_Match_Application_Admin::PET_VAR, 'the list\'s Pet filter must not share the Pet page query variable' );

// The Widget gets what the form needs, and nothing about anyone.
list( $html, $config ) = pm_apps_render();
pm_apps_true( ! isset( $config['applications']['listedAt'] ), 'a Petfinder Widget loads its Pets live, so it carries no print time' );
pm_apps_same( 'https://site.example.test/wp-json/purrfect-match/v1/applications', $config['applications']['applyUrl'], 'Built-in mode must tell the Widget where to send applications' );
pm_apps_same( 'https://site.example.test/wp-json/purrfect-match/v1/applications/token', $config['applications']['tokenUrl'], 'Built-in mode must tell the Widget where to get a form token' );
pm_apps_same( $steps, $config['applications']['questions'], 'the Widget must render the same question set the server validates' );
pm_apps_true( false === strpos( json_encode( $config ), 'token":' ) && ! isset( $config['applications']['token'] ), 'the Widget config must never carry a form token (cached pages would stale it)' );
pm_apps_same( 1, substr_count( $html, '<div class="pm-apply" data-pm-apply hidden></div>' ), 'Built-in mode must give the form a place in the Widget' );
$pm_controls_end = strpos( $html, '</section>' );
$pm_status_at    = strpos( $html, 'data-pm-status role="status"' );
pm_apps_true( 1 === substr_count( $html, 'data-pm-status' ) && false !== $pm_controls_end && $pm_status_at > $pm_controls_end, 'the Widget\'s one live region sits outside the filters, which hide while the form is open, so its announcements are still heard' );
pm_wp_save_settings( $base + array( 'applications' => '1', 'adoption_form_mode' => 'link' ) );
list( $html, $config ) = pm_apps_render();
pm_apps_true( false === strpos( $html, 'data-pm-apply' ) && ! isset( $config['applications']['applyUrl'] ), 'Link mode must not carry the built-in form' );
pm_wp_save_settings( $base + array( 'applications' => '1', 'adoption_form_mode' => 'builtin', 'shortlist_cap' => '2' ) );

// Every message the Widget script shows is translatable (in the strings map).
preg_match_all( "/message\\( '([a-zA-Z]+)'/", file_get_contents( dirname( __DIR__ ) . '/assets/js/purrfect-match.js' ), $pm_keys );
// Some keys (Sex, Good with) are only used, and only sent, on a Pawlytics site.
pm_wp_save_settings( $base + array( 'applications' => '1', 'adoption_form_mode' => 'builtin', 'shortlist_cap' => '2', 'listing_source' => 'pawlytics' ) );
list( , $pm_pl_config ) = pm_apps_render();
pm_wp_save_settings( $base + array( 'applications' => '1', 'adoption_form_mode' => 'builtin', 'shortlist_cap' => '2' ) );
// And some (choose at least one) only when the question set has a choices question.
add_filter( 'purrfect_match_questions', 'pm_apps_add_choices', 10, 2 );
list( , $pm_choices_config ) = pm_apps_render();
unset( $GLOBALS['pm_wp']['hooks']['purrfect_match_questions'] );
// And some only in a standalone form's config: checked with the form, below.
$pm_missing = array_diff( array_unique( $pm_keys[1] ), array_keys( $config['strings'] + $pm_pl_config['strings'] + $pm_choices_config['strings'] ), array( 'applyKind', 'applyReceivedNoPets', 'applyChoosePetsFirst', 'applyFosterPetStep', 'applyFosterNoPet', 'offerFoster', 'applyFoster', 'fosterEmptyTitle', 'fosterEmptyText' ) );
pm_apps_same( array(), array_values( $pm_missing ), 'every message() key in the Widget script must have a translatable string' );

// The token route hands out a fresh form token (page caches can't stale it).
pm_apps_reset_store();
$issued = pm_apps_call( $token_route, 'POST' );
pm_apps_true( false !== strpos( $issued->headers['Cache-Control'], 'no-store' ), 'a form token must never be cached: an old one refuses every visitor' );
pm_apps_same( 200, pm_apps_status( pm_apps_call( $token_route, 'GET' ) ), 'GET still answers, for pages cached before' );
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
pm_apps_same( 'Sam Rivera', $post['post_title'], 'the Application title is the applicant\'s name' );

// Backslashes survive: WordPress unslashes post and meta values on write, so they must be slashed first.
pm_apps_reset_store();
$bs_response = pm_apps_call( $route, 'POST', pm_apps_submission( 30, array( 'answers' => pm_apps_answers( array( 'city' => 'C:\\temp\\new', 'first_name' => 'Sam\\O' ) ), 'pets' => array( array( 'id' => '9\\1', 'name' => 'A\\B' ) ) ) ) );
pm_apps_same( 200, pm_apps_status( $bs_response ), 'an answer with a backslash must still save' );
$bs_post = reset( $GLOBALS['pm_wp']['posts'] );
$bs_id   = max( array_keys( $GLOBALS['pm_wp']['posts'] ) );
pm_apps_same( 'C:\\temp\\new', get_post_meta( $bs_id, '_pm_answers', true )['city'], 'a backslash in an answer is stored as typed' );
pm_apps_same( array( array( 'id' => '9\\1', 'name' => 'A\\B' ) ), get_post_meta( $bs_id, '_pm_pets', true ), 'and in a Pet name' );
pm_apps_same( 'Sam\\O Rivera', $bs_post['post_title'], 'and in the applicant\'s name (the Application title)' );
pm_apps_same( array( '9\\1' ), get_post_meta( $bs_id, '_pm_pet_id' ), 'Pet ids are stored as typed too' );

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

// Per-address limit: 10 applications an hour, against a hash, never the address.
pm_apps_reset_store();
$bad = function () use ( $route ) {
	return pm_apps_status( pm_apps_call( $route, 'POST', pm_apps_submission( 30, array( 'answers' => pm_apps_answers( array( 'email' => '' ) ) ) ) ) );
};
for ( $i = 0; $i < 12; $i++ ) {
	pm_apps_same( 400, $bad(), 'mistake ' . ( $i + 1 ) . ' is refused for its answers' );
}
for ( $i = 0; $i < 10; $i++ ) {
	pm_apps_same( 200, pm_apps_status( pm_apps_call( $route, 'POST', pm_apps_submission() ) ), 'application ' . ( $i + 1 ) . ' of 10 must be allowed: mistakes don\'t use them up' );
}
$response = pm_apps_call( $route, 'POST', pm_apps_submission() );
pm_apps_same( 429, pm_apps_status( $response ), 'an eleventh application in an hour from one address must be refused' );
pm_apps_same( 10, count( $GLOBALS['pm_wp']['posts'] ), 'the refused eleventh stores nothing' );
pm_apps_true( false === strpos( json_encode( $GLOBALS['pm_wp']['transients'] ) . implode( ',', array_keys( $GLOBALS['pm_wp']['transients'] ) ), '203.0.113.7' ), 'the visitor\'s IP address must never be stored' );
$_SERVER['REMOTE_ADDR'] = '198.51.100.4';
pm_apps_same( 200, pm_apps_status( pm_apps_call( $route, 'POST', pm_apps_submission() ) ), 'another address has its own limit' );
pm_apps_reset_store();
for ( $i = 0; $i < 60; $i++ ) {
	$bad();
}
pm_apps_same( 429, $bad(), 'a flood of bad submissions is limited too' );

// Counted before it is saved, so submissions arriving together see each other.
pm_apps_reset_store();
$seen_count = null;
$GLOBALS['pm_wp']['on_insert'] = function () use ( &$seen_count ) {
	$seen_count = array_sum( array_column( $GLOBALS['pm_wp']['transients'], 'count' ) );
};
pm_apps_call( $route, 'POST', pm_apps_submission() );
unset( $GLOBALS['pm_wp']['on_insert'] );
pm_apps_same( 1, $seen_count, 'an application is counted before it is saved' );

// Behind a proxy: only the header the site chose is believed.
$from = function ( $setting, array $server ) use ( $base, $route ) {
	pm_wp_save_settings( $base + array( 'applications' => '1', 'adoption_form_mode' => 'builtin', 'shortlist_cap' => '2', 'visitor_address' => $setting ) );
	$GLOBALS['pm_wp']['transients'] = array();
	$kept    = $_SERVER;
	$_SERVER = $server + array( 'REMOTE_ADDR' => '203.0.113.7' ) + $_SERVER;
	pm_apps_call( $route, 'POST', pm_apps_submission( 30, array( 'answers' => pm_apps_answers( array( 'email' => '' ) ) ) ) );
	$_SERVER = $kept;
	return array_keys( $GLOBALS['pm_wp']['transients'] );
};
$direct = $from( '', array() );
$cf     = array( 'HTTP_CF_CONNECTING_IP' => '192.0.2.9' );
pm_apps_same( 1, count( $direct ), 'one address, one count' );
pm_apps_same( $direct, $from( '', $cf + array( 'HTTP_X_FORWARDED_FOR' => '192.0.2.9', 'HTTP_X_REAL_IP' => '192.0.2.9' ) ), 'with no proxy chosen, a visitor\'s headers change nothing' );
pm_apps_true( $direct !== $from( 'cloudflare', $cf ), 'behind Cloudflare each visitor has their own limit' );
pm_apps_same( $from( 'cloudflare', $cf ), $from( 'real-ip', array( 'HTTP_X_REAL_IP' => '192.0.2.9' ) ), 'whichever header carries the address' );
pm_apps_same( $from( 'cloudflare', $cf ), $from( 'forwarded', array( 'HTTP_X_FORWARDED_FOR' => '1.1.1.1, 192.0.2.9' ) ), 'X-Forwarded-For: only the proxy\'s own (last) entry counts, never what the visitor put first' );
pm_apps_same( $direct, $from( 'cloudflare', array( 'HTTP_CF_CONNECTING_IP' => 'junk' ) ), 'a header that isn\'t an address is ignored' );
pm_apps_same( $direct, $from( 'cloudflare', array() ), 'and so is a missing one' );
pm_apps_same( $from( 'cloudflare', array( 'HTTP_CF_CONNECTING_IP' => '2001:db8:1:2::1' ) ), $from( 'cloudflare', array( 'HTTP_CF_CONNECTING_IP' => '2001:db8:1:2:ffff::9' ) ), 'one IPv6 connection (a /64) shares one limit' );
pm_apps_true( $from( 'cloudflare', array( 'HTTP_CF_CONNECTING_IP' => '2001:db8:1:2::1' ) ) !== $from( 'cloudflare', array( 'HTTP_CF_CONNECTING_IP' => '2001:db8:1:3::1' ) ), 'and the next has its own' );
pm_apps_same( $direct, $from( '', array( 'REMOTE_ADDR' => '::ffff:203.0.113.7' ) ), 'an IPv4 address written the IPv6 way is that address' );
pm_apps_true( $direct !== $from( '', array( 'REMOTE_ADDR' => '::ffff:203.0.113.8' ) ), 'so those visitors don\'t all share one limit' );
pm_apps_same( '', $settings->sanitize( array( 'visitor_address' => 'HTTP_HOST' ) )['visitor_address'], 'an unknown proxy choice saves as none' );
pm_apps_same( 'forwarded', $settings->sanitize( array( 'visitor_address' => 'forwarded' ) )['visitor_address'], 'a known one saves' );
$address_field = function () use ( $settings ) {
	return pm_apps_capture( array( $settings, 'render_field' ), array( 'key' => 'visitor_address', 'type' => 'address', 'desc' => '' ) );
};
pm_wp_save_settings( $base + array( 'applications' => '1', 'adoption_form_mode' => 'builtin', 'shortlist_cap' => '2' ) );
pm_apps_true( false === strpos( $address_field(), 'reached your site through Cloudflare' ), 'the setting makes no guess without a sign' );
$_SERVER['HTTP_CF_CONNECTING_IP'] = '192.0.2.9';
pm_apps_true( false !== strpos( $address_field(), 'reached your site through Cloudflare' ), 'and points out Cloudflare when it sees it' );
unset( $_SERVER['HTTP_CF_CONNECTING_IP'] );

// The same form sent again after a lost reply is one Application.
pm_apps_reset_store();
$GLOBALS['pm_wp']['mail'] = array();
$form = array( 'form' => 'f0rm-0123456789abcdef' );
$once = pm_apps_call( $route, 'POST', pm_apps_submission( 30, $form ) );
$mails = count( $GLOBALS['pm_wp']['mail'] );
$twice = pm_apps_call( $route, 'POST', pm_apps_submission( 40, $form ) );
pm_apps_same( array( 200, $once->data ), array( pm_apps_status( $twice ), $twice->data ), 'the second gets the same answer' );
pm_apps_same( array( 1, $mails ), array( count( $GLOBALS['pm_wp']['posts'] ), count( $GLOBALS['pm_wp']['mail'] ) ), 'with nothing saved or emailed twice' );
pm_apps_true( false === strpos( json_encode( $GLOBALS['pm_wp']['transients'] ) . implode( ',', array_keys( $GLOBALS['pm_wp']['transients'] ) ), 'Rivera' ), 'and nothing the applicant wrote is kept to do it' );
pm_apps_call( $route, 'POST', pm_apps_submission( 30, $form + array( 'answers' => pm_apps_answers( array( 'last_name' => 'Corrected' ) ) ) ) );
pm_apps_same( 2, count( $GLOBALS['pm_wp']['posts'] ), 'changed answers are saved, never dropped as a repeat' );
pm_apps_call( $route, 'POST', pm_apps_submission( 30, array( 'form' => 'another-form-0123456789' ) ) );
pm_apps_call( $route, 'POST', pm_apps_submission( 30, array( 'form' => 'short' ) ) );
pm_apps_call( $route, 'POST', pm_apps_submission( 30, array( 'form' => 'short' ) ) );
pm_apps_same( 5, count( $GLOBALS['pm_wp']['posts'] ), 'another form, or one with no usable id, is its own Application' );
for ( $i = 0; $i < 12; $i++ ) {
	pm_apps_same( 200, pm_apps_status( pm_apps_call( $route, 'POST', pm_apps_submission( 30, $form ) ) ), 'repeats are answered without using up the hour' );
}
wp_delete_post( min( array_keys( $GLOBALS['pm_wp']['posts'] ) ), true );
pm_apps_call( $route, 'POST', pm_apps_submission( 30, $form ) );
pm_apps_same( 5, count( $GLOBALS['pm_wp']['posts'] ), 'if the saved one is gone, sending again saves it' );
pm_apps_reset_store();
$during = null;
$GLOBALS['pm_wp']['on_insert'] = function () use ( &$during, $route, $form ) {
	$again = $GLOBALS['pm_wp']['on_insert'];
	unset( $GLOBALS['pm_wp']['on_insert'] );
	$during = pm_apps_call( $route, 'POST', pm_apps_submission( 30, $form ) );
	unset( $again );
};
pm_apps_call( $route, 'POST', pm_apps_submission( 30, $form ) );
pm_apps_same( array( 409, 1 ), array( pm_apps_status( $during ), count( $GLOBALS['pm_wp']['posts'] ) ), 'a repeat that arrives while the first is being saved waits' );
pm_apps_reset_store();
$GLOBALS['pm_wp']['insert_fails'] = true;
pm_apps_call( $route, 'POST', pm_apps_submission( 30, $form ) );
$GLOBALS['pm_wp']['insert_fails'] = false;
pm_apps_same( 200, pm_apps_status( pm_apps_call( $route, 'POST', pm_apps_submission( 30, $form ) ) ), 'after a save that failed, sending again works at once' );
pm_apps_same( 1, count( $GLOBALS['pm_wp']['posts'] ), 'and saves it' );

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

/* ---- Emails (ticket 06) ------------------------------------------------- */

$GLOBALS['pm_wp']['options']['admin_email'] = 'admin@site.example.test';
$mail_settings = $base + array( 'applications' => '1', 'adoption_form_mode' => 'builtin', 'shortlist_cap' => '2' );

// No recipients set: staff email goes to the site admin.
pm_wp_save_settings( $mail_settings );
pm_apps_reset_store();
$GLOBALS['pm_wp']['mail'] = array();
$response = pm_apps_call( $route, 'POST', pm_apps_submission( 30, array( 'answers' => pm_apps_answers( array( 'first_name' => 'Sam', 'why' => 'Private reason 123' ) ) ) ) );
pm_apps_same( 200, pm_apps_status( $response ), 'a submission still succeeds' );
pm_apps_same( 2, count( $GLOBALS['pm_wp']['mail'] ), 'one staff email and one confirmation' );
list( $staff_mail, $applicant_mail ) = $GLOBALS['pm_wp']['mail'];
$mail_id = max( array_keys( $GLOBALS['pm_wp']['posts'] ) );
pm_apps_same( array( 'admin@site.example.test' ), (array) $staff_mail['to'], 'with no recipients set, staff email goes to the site admin' );
pm_apps_same( 'New adoption application: Sam Rivera (Mochi, Juniper)', $staff_mail['subject'], 'the staff subject names the applicant and Pets' );
pm_apps_true( false !== strpos( $staff_mail['message'], 'post.php?post=' . $mail_id . '&action=edit' ), 'the staff email links to the Application' );
pm_apps_true( false === strpos( $staff_mail['message'], 'Private reason 123' ) && false === strpos( $staff_mail['message'], '555-0100' ), 'the staff email holds no answers beyond the name: they stay on the site' );
pm_apps_true( in_array( 'Reply-To: sam@example.test', $staff_mail['headers'], true ), 'staff can reply straight to the applicant (address only: names can hold commas)' );
pm_apps_same( 'sam@example.test', $applicant_mail['to'], 'the confirmation goes to the applicant' );
pm_apps_same( 'We received your application', $applicant_mail['subject'], 'the confirmation subject' );
pm_apps_true( false !== strpos( $applicant_mail['message'], 'adopt the pets you chose. Example Rescue has received' ) && false === strpos( $applicant_mail['message'], 'Mochi' ), 'the confirmation names the rescue, and no Pet this site can\'t vouch for' );
pm_apps_true( false === strpos( $applicant_mail['message'], 'Private reason 123' ), 'the confirmation doesn\'t repeat the answers' );
pm_apps_true( in_array( 'Reply-To: admin@site.example.test', $applicant_mail['headers'], true ), 'the applicant\'s replies reach staff' );
pm_apps_same( array( 'staff' => true, 'applicant' => true ), get_post_meta( $mail_id, '_pm_emails', true ), 'the Application records that both emails went' );

// Recipients set; a name trying header injection stays on one line.
pm_wp_save_settings( $mail_settings + array( 'adoption_recipients' => 'adopt@rescue.example.org, team@rescue.example.org' ) );
pm_apps_reset_store();
$GLOBALS['pm_wp']['mail'] = array();
pm_apps_call( $route, 'POST', pm_apps_submission( 30, array( 'answers' => pm_apps_answers( array( 'first_name' => "Sam\r\nBcc: evil@x.test" ) ) ) ) );
list( $staff_mail, $applicant_mail ) = $GLOBALS['pm_wp']['mail'];
pm_apps_same( array( 'adopt@rescue.example.org', 'team@rescue.example.org' ), (array) $staff_mail['to'], 'staff email goes to the recipients set for Adoption' );
pm_apps_true( false === strpbrk( $staff_mail['subject'] . implode( '', $staff_mail['headers'] ), "\r\n" ), 'no line breaks reach the subject or headers' );
pm_apps_true( in_array( 'Reply-To: adopt@rescue.example.org', $applicant_mail['headers'], true ), 'applicant replies go to the first recipient' );

// Defence in depth: send_new itself keeps headers to one line and skips a bad address.
$GLOBALS['pm_wp']['mail'] = array();
Purrfect_Match_Application_Emails::send_new( 999, 'adoption', array( array( 'id' => '1', 'name' => "Mo\nBcc: x@y.test" ) ), array( 'first_name' => "Sam\r\nBcc: evil@x.test", 'last_name' => 'R', 'email' => "not-an-email" ) );
pm_apps_same( 1, count( $GLOBALS['pm_wp']['mail'] ), 'no confirmation is sent to an invalid address' );
pm_apps_true( false === strpbrk( $GLOBALS['pm_wp']['mail'][0]['subject'] . implode( '', $GLOBALS['pm_wp']['mail'][0]['headers'] ), "\r\n" ), 'raw names never put a line break in the subject or headers' );
pm_apps_true( 1 === count( $GLOBALS['pm_wp']['mail'][0]['headers'] ), 'no Reply-To without a valid applicant address' );

// The confirmation can't carry a stranger's words: no links, no addresses, short names.
$GLOBALS['pm_wp']['mail'] = array();
Purrfect_Match_Application_Emails::send_new( 998, 'adoption', array( array( 'id' => '1', 'name' => 'Cheap pills at https://evil.test/buy now!!' ), array( 'id' => '2', 'name' => "Mr. O'Malley-Jones" ) ), array( 'first_name' => 'Win $$$ at evil.test', 'last_name' => 'R', 'email' => 'victim@example.test' ) );
$confirmation = $GLOBALS['pm_wp']['mail'][1]['message'];
pm_apps_true( false === strpos( $confirmation, 'evil.test' ) && false === strpos( $confirmation, '://' ) && false === strpos( $confirmation, '$' ), 'no link, address or symbol a visitor typed reaches the confirmation' );
pm_apps_true( false === strpos( $confirmation, 'pills' ) && false === strpos( $confirmation, 'Malley' ), 'nor any Pet name they typed' );
$confirm = function ( array $answers, $pets = 1 ) {
	$GLOBALS['pm_wp']['mail']       = array();
	$GLOBALS['pm_wp']['transients'] = array();
	Purrfect_Match_Application_Emails::send_new( 997, 'adoption', array_fill( 0, $pets, array( 'id' => '1', 'name' => 'x' ) ), $answers + array( 'last_name' => 'R', 'email' => 'victim@example.test' ) );
	return $GLOBALS['pm_wp']['mail'][1]['message'];
};
$scam = $confirm( array( 'first_name' => 'Call (800) 555-0100 ٣٤ now' ) );
pm_apps_true( 0 === preg_match( '/\p{N}/u', $scam ), 'no digits: a phone number can\'t be sent to a stranger' );
pm_apps_true( false !== strpos( $scam, 'adopt the pet you chose. ' ), 'one Pet reads as one' );
pm_apps_true( 0 === strpos( $confirm( array( 'first_name' => "Zoë-Mae O'Neil" ) ), "Hi Zoë-Mae O'Neil," ), 'ordinary names still read naturally' );
pm_apps_true( 0 === strpos( $confirm( array( 'first_name' => '555' ) ), 'Hello,' ), 'a name with nothing left is left out' );
pm_apps_true( 0 === strpos( $confirm( array( 'first_name' => str_repeat( 'Abcdefghij', 6 ) ) ), 'Hi ' . str_repeat( 'Abcdefghij', 4 ) . ',' ), 'and is cut to 40 characters' );

// One address gets a few confirmations a day, whoever types it.
$GLOBALS['pm_wp']['mail']       = array();
$GLOBALS['pm_wp']['transients'] = array();
foreach ( array( 'victim@example.test', 'Victim@Example.test', 'victim@example.test', 'victim@example.test', 'other@example.test' ) as $i => $to ) {
	Purrfect_Match_Application_Emails::send_new( 900 + $i, 'adoption', array( array( 'id' => '1', 'name' => 'x' ) ), array( 'first_name' => 'Sam', 'last_name' => 'R', 'email' => $to ) );
}
$to = array_map( 'strtolower', array_filter( array_column( $GLOBALS['pm_wp']['mail'], 'to' ), 'is_string' ) );
pm_apps_same( array( 'victim@example.test' => 3, 'other@example.test' => 1 ), array_count_values( $to ), 'three a day for one address, however it is typed; others are unaffected' );
pm_apps_same( 9, count( $GLOBALS['pm_wp']['mail'] ), 'staff are told about every one' );
pm_apps_same( 'skipped', get_post_meta( 903, '_pm_emails', true )['applicant'], 'the fourth is recorded as skipped' );
$review = pm_apps_capture( array( new Purrfect_Match_Application_Admin(), 'render_review' ), (object) array( 'ID' => 903 ) );
pm_apps_true( false !== strpos( $review, 'No confirmation was sent' ) && false === strpos( $review, 'failed' ), 'and staff see that, not a failure' );
pm_apps_true( false === strpos( implode( ',', array_keys( $GLOBALS['pm_wp']['transients'] ) ) . json_encode( $GLOBALS['pm_wp']['transients'] ), 'victim' ), 'the address isn\'t kept to count it' );
pm_apps_same( null, get_post_meta( 999, '_pm_emails', true )['applicant'], 'no valid applicant address: the confirmation is recorded as not attempted' );
$review = pm_apps_capture( array( new Purrfect_Match_Application_Admin(), 'render_review' ), (object) array( 'ID' => 999 ) );
pm_apps_true( false === strpos( $review, 'Confirmation email to the applicant failed' ), 'a confirmation never attempted is not reported as failed' );

// Email failures never lose the Application; staff see what failed.
pm_wp_save_settings( $mail_settings );
pm_apps_reset_store();
$GLOBALS['pm_wp']['mail']       = array();
$GLOBALS['pm_wp']['mail_fails'] = array( '*' );
$response = pm_apps_call( $route, 'POST', pm_apps_submission() );
$GLOBALS['pm_wp']['mail_fails'] = array();
pm_apps_same( 200, pm_apps_status( $response ), 'a failed email must not fail the submission' );
$mail_id = max( array_keys( $GLOBALS['pm_wp']['posts'] ) );
pm_apps_same( array( 'staff' => false, 'applicant' => false ), get_post_meta( $mail_id, '_pm_emails', true ), 'failed emails are recorded on the Application' );
$review = pm_apps_capture( array( new Purrfect_Match_Application_Admin(), 'render_review' ), (object) array( 'ID' => $mail_id ) );
pm_apps_true( false !== strpos( $review, 'Staff email failed' ) && false !== strpos( $review, 'Confirmation email to the applicant failed' ), 'the review box says which email failed' );

// A mailer that throws: the Application is kept and the visitor told it went through.
pm_apps_reset_store();
$GLOBALS['pm_wp']['mail_fails'] = array( 'throw' );
$response = pm_apps_call( $route, 'POST', pm_apps_submission() );
$GLOBALS['pm_wp']['mail_fails'] = array();
pm_apps_same( 200, pm_apps_status( $response ), 'a mailer exception must not fail the submission' );
pm_apps_same( 1, count( $GLOBALS['pm_wp']['posts'] ), 'and the Application is kept' );

/* ---- Privacy (ticket 07) ------------------------------------------------ */

$privacy = new Purrfect_Match_Application_Privacy();
$day     = DAY_IN_SECONDS;

// The daily job runs while the module is on, or while Applications are stored.
$GLOBALS['pm_wp']['cron'] = array();
pm_apps_reset_store();
$GLOBALS['pm_wp']['meta'] = array();
pm_wp_save_settings( $base );
$GLOBALS['pm_wp']['is_admin'] = true;
$privacy->schedule();
pm_apps_same( array(), $GLOBALS['pm_wp']['cron'], 'with the module off and nothing stored, no retention job is scheduled' );
pm_wp_save_settings( $mail_settings );
$privacy->schedule();
pm_apps_same( 'daily', $GLOBALS['pm_wp']['cron'][ Purrfect_Match_Application_Privacy::CRON_HOOK ][0][1], 'with the module on, retention runs daily' );
$privacy->schedule();
pm_apps_same( 1, count( $GLOBALS['pm_wp']['cron'][ Purrfect_Match_Application_Privacy::CRON_HOOK ] ), 'and is scheduled once' );
pm_wp_save_settings( $base );
$privacy->schedule();
pm_apps_same( array(), $GLOBALS['pm_wp']['cron'], 'turning the module off with nothing stored stops the job' );
pm_wp_save_settings( $mail_settings );
pm_apps_call( $route, 'POST', pm_apps_submission() );
$GLOBALS['pm_wp']['posts'][ max( array_keys( $GLOBALS['pm_wp']['posts'] ) ) ]['post_status'] = 'trash';
pm_wp_save_settings( $base );
$privacy->schedule();
pm_apps_same( 1, count( $GLOBALS['pm_wp']['cron'][ Purrfect_Match_Application_Privacy::CRON_HOOK ] ), 'with Applications stored (even trashed), retention keeps running after the module is turned off' );
// Only wp-admin asks the database whether any are stored: a visitor's page changes nothing.
$GLOBALS['pm_wp']['is_admin'] = false;
$pm_kept_cron                 = $GLOBALS['pm_wp']['cron'];
$GLOBALS['pm_wp']['cron']     = array();
$privacy->schedule();
pm_apps_same( array(), $GLOBALS['pm_wp']['cron'], 'with the module off, a visitor\'s page neither looks nor schedules' );
$GLOBALS['pm_wp']['is_admin'] = true;
$privacy->schedule();
pm_apps_same( 1, count( $GLOBALS['pm_wp']['cron'][ Purrfect_Match_Application_Privacy::CRON_HOOK ] ), 'and the next wp-admin page picks the job up again' );
$GLOBALS['pm_wp']['cron']     = $pm_kept_cron;
$GLOBALS['pm_wp']['is_admin'] = false;
$exporters = $privacy->register_exporter( array() );
pm_apps_true( isset( $exporters['purrfect-match-applications'] ), 'and export and erase stay available' );
pm_wp_save_settings( $mail_settings );

/** Store an Application from $email, then set its status and when it got there. */
function pm_apps_seed( $email, $status, $closed_days_ago, $submitted_days_ago = 0, $log = true ) {
	global $route;
	pm_apps_call( $route, 'POST', pm_apps_submission( 30, array( 'answers' => pm_apps_answers( array( 'email' => $email ) ) ) ) );
	$GLOBALS['pm_wp']['transients'] = array();
	$id = max( array_keys( $GLOBALS['pm_wp']['posts'] ) );
	$GLOBALS['pm_wp']['posts'][ $id ]['post_date_gmt'] = gmdate( 'Y-m-d H:i:s', time() - $submitted_days_ago * DAY_IN_SECONDS );
	update_post_meta( $id, '_pm_status', $status );
	update_post_meta( $id, '_pm_status_log', $log ? array( array( 'status' => 'new', 'user' => 0, 'time' => time() - 400 * DAY_IN_SECONDS ), array( 'status' => $status, 'user' => 7, 'time' => time() - $closed_days_ago * DAY_IN_SECONDS ) ) : array() );
	return $id;
}

pm_apps_reset_store();
$GLOBALS['pm_wp']['meta'] = array();
$old_approved  = pm_apps_seed( 'a@example.test', 'approved', 200 );
$new_declined  = pm_apps_seed( 'b@example.test', 'declined', 10 );
$old_open      = pm_apps_seed( 'c@example.test', 'new', 400, 400 );
$old_review    = pm_apps_seed( 'd@example.test', 'in_review', 300, 300 );
$old_withdrawn = pm_apps_seed( 'e@example.test', 'withdrawn', 181 );
$legacy        = pm_apps_seed( 'f@example.test', 'declined', 0, 200, false );
$trashed       = pm_apps_seed( 'g@example.test', 'declined', 200 );
$GLOBALS['pm_wp']['posts'][ $trashed ]['post_status'] = 'trash';
$pm_emails_seen = get_post_meta( $old_approved, '_pm_email', true );
pm_apps_same( 'a@example.test', $pm_emails_seen, 'each Application keeps its applicant\'s address for privacy requests' );
$privacy->run_retention();
pm_apps_same( array( $new_declined, $old_open, $old_review ), array_keys( $GLOBALS['pm_wp']['posts'] ), 'closed Applications older than 180 days go (counted from closing; submission date when there is no log); open ones stay' );
pm_apps_same( array(), get_post_meta( $old_approved, '_pm_answers' ), 'a deleted Application leaves no answers behind' );
pm_apps_true( ! isset( $GLOBALS['pm_wp']['posts'][ $trashed ] ), 'a trashed closed Application is deleted on time too' );

// A delete WordPress refuses never loops forever, and is reported.
$stuck = pm_apps_seed( 'h@example.test', 'approved', 300 );
$GLOBALS['pm_wp']['delete_fails'] = true;
pm_apps_same( 0, $privacy->run_retention(), 'refused deletes count as kept, and the job ends' );
$GLOBALS['pm_wp']['delete_fails'] = false;

// Personal-data export and erase, by applicant email.
pm_apps_reset_store();
$GLOBALS['pm_wp']['meta'] = array();
$mine  = pm_apps_seed( 'Sam@Example.test', 'in_review', 1 );
$mine2 = pm_apps_seed( 'sam@example.test', 'approved', 1 );
$other = pm_apps_seed( 'other@example.test', 'new', 1 );
$GLOBALS['pm_wp']['posts'][ $mine2 ]['post_status'] = 'trash';
update_post_meta( $mine, '_pm_answers', array_merge( get_post_meta( $mine, '_pm_answers', true ), array( 'why' => 'Because <3' ) ) );
update_post_meta( $mine, '_pm_notes', array( array( 'text' => 'Called <Sam>', 'author' => 7, 'time' => time() ) ) );

$exporters = $privacy->register_exporter( array() );
$exporter  = reset( $exporters );
pm_apps_true( is_callable( $exporter['callback'] ) && '' !== $exporter['exporter_friendly_name'], 'Applications register a personal-data exporter' );
$export = call_user_func( $exporter['callback'], 'SAM@example.test', 1 );
pm_apps_true( true === $export['done'], 'the export finishes' );
pm_apps_same( array( 'pm-application-' . $mine, 'pm-application-' . $mine2 ), array_column( $export['data'], 'item_id' ), 'the export holds exactly this applicant\'s Applications (trash included), whatever the case of the address' );
$fields = array_column( $export['data'][0]['data'], 'value', 'name' );
pm_apps_same( 'Because &lt;3', $fields['Why these pets?'], 'answers are exported, escaped' );
pm_apps_same( 'Mochi, Juniper', $fields['Pets'], 'the Pets are exported' );
pm_apps_same( 'In review', $fields['Status'], 'the status is exported' );
pm_apps_same( 'Called &lt;Sam&gt;', $fields['Staff notes'], 'staff notes about the applicant are exported' );

$erasers = $privacy->register_eraser( array() );
$eraser  = reset( $erasers );
$GLOBALS['pm_wp']['delete_fails'] = true;
$erased = call_user_func( $eraser['callback'], 'sam@example.test', 1 );
pm_apps_true( false === $erased['items_removed'] && true === $erased['items_retained'] && true === $erased['done'] && $erased['messages'], 'a refused erase is reported, and stops rather than repeating forever' );
$GLOBALS['pm_wp']['delete_fails'] = false;
$erased  = call_user_func( $eraser['callback'], 'sam@EXAMPLE.test', 1 );
pm_apps_true( true === $erased['items_removed'] && false === $erased['items_retained'] && true === $erased['done'], 'the eraser reports what it removed' );
pm_apps_same( array( $other ), array_keys( $GLOBALS['pm_wp']['posts'] ), 'erasing removes only this applicant\'s Applications' );
for ( $i = 0; $i < Purrfect_Match_Application_Privacy::BATCH; $i++ ) {
	pm_apps_seed( 'many@example.test', 'new', 1 );
}
$GLOBALS['pm_wp']['delete_fails'] = true;
$erased = call_user_func( $eraser['callback'], 'many@example.test', 1 );
$GLOBALS['pm_wp']['delete_fails'] = false;
pm_apps_true( true === $erased['done'], 'a full batch WordPress refuses to delete still ends the erase' );
$erased = call_user_func( $eraser['callback'], 'many@example.test', 1 );
pm_apps_true( false === $erased['done'] && true === $erased['items_removed'], 'a full batch deleted asks core for the next one' );
$erased = call_user_func( $eraser['callback'], 'nobody@example.test', 1 );
pm_apps_true( false === $erased['items_removed'], 'nothing to erase reports nothing removed' );

// Suggested privacy-policy text.
$GLOBALS['pm_wp']['policy'] = array();
$privacy->add_policy_text();
$policy = reset( $GLOBALS['pm_wp']['policy'] );
pm_apps_true( false !== strpos( $policy, '180 days' ) && false !== strpos( $policy, 'email' ) && false !== stripos( $policy, 'Petfinder' ), 'the suggested policy text names what is kept, for how long, and who receives it' );
pm_apps_true( false !== strpos( $policy, 'your email address (so they can reply)' ) && false !== strpos( $policy, 'one-way codes' ), 'including that staff are emailed the address, and how spam is counted' );
pm_apps_true( false !== strpos( $policy, 'offer to foster' ) && false !== strpos( $policy, 'the pets you chose, if any' ), 'and covers foster applications, which may name no pet' );

/* ---- Adoption pending (ticket 10) --------------------------------------- */

pm_wp_save_settings( $mail_settings );
pm_apps_reset_store();
$GLOBALS['pm_wp']['meta'] = array();
$apps = new Purrfect_Match_Applications();
$approve = function ( $id, $status ) use ( $apps ) {
	update_post_meta( $id, '_pm_status', $status );
	$apps->refresh_pending();
};
pm_apps_call( $route, 'POST', pm_apps_submission( 30, array( 'pets' => array( array( 'id' => '101', 'name' => 'Mochi' ), array( 'id' => '102', 'name' => 'Juniper' ) ) ) ) );
$app_a = max( array_keys( $GLOBALS['pm_wp']['posts'] ) );
pm_apps_call( $route, 'POST', pm_apps_submission( 30, array( 'pets' => array( array( 'id' => '101', 'name' => 'Mochi' ) ) ) ) );
$app_b = max( array_keys( $GLOBALS['pm_wp']['posts'] ) );
pm_apps_same( array(), Purrfect_Match_Applications::pending_pet_ids(), 'nothing is pending until an Application is approved' );
$approve( $app_a, 'approved' );
pm_apps_same( array( '101', '102' ), Purrfect_Match_Applications::pending_pet_ids(), 'approving an Application marks its Pets pending' );
$approve( $app_b, 'approved' );
$approve( $app_a, 'withdrawn' );
pm_apps_same( array( '101' ), Purrfect_Match_Applications::pending_pet_ids(), 'withdrawing clears a Pet unless another approved Application names it' );
$GLOBALS['pm_wp']['posts'][ $app_b ]['post_status'] = 'trash';
$apps->refresh_pending();
pm_apps_same( array(), Purrfect_Match_Applications::pending_pet_ids(), 'a trashed Application no longer counts' );
$GLOBALS['pm_wp']['posts'][ $app_b ]['post_status'] = 'private';
$apps->refresh_pending();

// The status change itself refreshes the list (staff never need a manual step).
$GLOBALS['pm_wp']['options']['purrfect_match_pending_pets'] = array();
$apps->on_status_change( $app_b, 'approved', 'in_review' );
pm_apps_same( array( '101' ), Purrfect_Match_Applications::pending_pet_ids(), 'the status-change action refreshes pending Pets' );
$GLOBALS['pm_wp']['options']['purrfect_match_pending_pets'] = array( 'stale' );
$apps->on_post_change( $app_b, (object) array( 'post_type' => 'page' ) );
pm_apps_same( array( 'stale' ), Purrfect_Match_Applications::pending_pet_ids(), 'other posts changing don\'t trigger a refresh' );
$apps->on_post_change( $app_b, (object) array( 'post_type' => Purrfect_Match_Applications::POST_TYPE ) );
pm_apps_same( array( '101' ), Purrfect_Match_Applications::pending_pet_ids(), 'an Application trashed, restored or deleted does' );
update_post_meta( $app_b, '_pm_status', 'declined' );
$apps->on_status_change( $app_b, 'declined', 'approved' );
pm_apps_same( array(), Purrfect_Match_Applications::pending_pet_ids(), 'leaving Approved refreshes too' );
update_post_meta( $app_b, '_pm_status', 'approved' );
$apps->refresh_pending();

// Wired to WordPress: a staff status change through the review box refreshes the list.
$GLOBALS['pm_wp']['hooks'] = array();
$apps->hooks();
foreach ( array( 'purrfect_match_application_status' => 3, 'trashed_post' => 1, 'untrashed_post' => 1, 'after_delete_post' => 2 ) as $hook => $args ) {
	pm_apps_same( $args, $GLOBALS['pm_wp']['hooks'][ $hook ][0][1], $hook . ' must be hooked, taking ' . $args . ' argument(s)' );
}
$GLOBALS['pm_wp']['caps'] = array( Purrfect_Match_Application_Admin::CAP );
$_POST = array( 'pm_review_nonce' => 'nonce:pm_review_' . $app_b, 'pm_status' => 'withdrawn' );
( new Purrfect_Match_Application_Admin() )->save_review( $app_b );
pm_apps_same( array(), Purrfect_Match_Applications::pending_pet_ids(), 'withdrawing in the review box clears the badge' );
$_POST = array( 'pm_review_nonce' => 'nonce:pm_review_' . $app_b, 'pm_status' => 'approved' );
( new Purrfect_Match_Application_Admin() )->save_review( $app_b );
$_POST = array();
$GLOBALS['pm_wp']['caps'] = array();
pm_apps_same( array( '101' ), Purrfect_Match_Applications::pending_pet_ids(), 'approving in the review box sets it' );
$GLOBALS['pm_wp']['hooks'] = array();

// The Widget gets the pending ids and the setting, nothing else about Applications.
list( , $pending_config ) = pm_apps_render();
pm_apps_same( array( '101' ), $pending_config['applications']['pendingIds'], 'the Widget learns which Pets are pending' );
pm_apps_same( true, $pending_config['applications']['pendingSelectable'], 'and whether they can still be selected' );
pm_apps_true( false === strpos( json_encode( $pending_config ), 'Rivera' ) && false === strpos( json_encode( $pending_config ), 'sam@example.test' ), 'the Widget config carries nothing about applicants' );

// Pending Pets not selectable: the server refuses Applications naming them.
pm_apps_same( 200, pm_apps_status( pm_apps_call( $route, 'POST', pm_apps_submission( 30, array( 'pets' => array( array( 'id' => '101', 'name' => 'Mochi' ) ) ) ) ) ), 'while pending Pets stay selectable, Applications for them are taken' );
pm_wp_save_settings( $mail_settings + array( 'pending_locked' => '1' ) );
pm_apps_reset_store_keep_posts();
$refused = pm_apps_call( $route, 'POST', pm_apps_submission( 30, array( 'pets' => array( array( 'id' => '102', 'name' => 'Juniper' ), array( 'id' => '101', 'name' => 'Mochi <3' ) ) ) ) );
pm_apps_same( 400, pm_apps_status( $refused ), 'with pending Pets unselectable, an Application naming one is refused' );
pm_apps_same( 'Mochi <3 already has an approved application.', $refused->data['errors']['pets'], 'and says which Pet (plain text; the form escapes it)' );
pm_apps_same( 200, pm_apps_status( pm_apps_call( $route, 'POST', pm_apps_submission( 30, array( 'pets' => array( array( 'id' => '102', 'name' => 'Juniper' ) ) ) ) ) ), 'Pets that are not pending are still taken' );
list( , $pending_config ) = pm_apps_render();
pm_apps_same( false, $pending_config['applications']['pendingSelectable'], 'the Widget learns pending Pets can\'t be selected' );
pm_wp_save_settings( $mail_settings );

/* ---- Staff review (ticket 05) -------------------------------------------- */

$admin = new Purrfect_Match_Application_Admin();
$cap   = Purrfect_Match_Application_Admin::CAP;

// The capability: given to administrators once, as a role capability a
// site can remove again; editors and others only if a site grants it.
$GLOBALS['pm_wp']['roles'] = array( 'administrator' => array(), 'editor' => array() );
$admin->grant_capability();
pm_apps_same( array( 'administrator' => array( $cap ), 'editor' => array() ), $GLOBALS['pm_wp']['roles'], 'administrators (only) must be given the review capability' );
$GLOBALS['pm_wp']['roles']['administrator'] = array(); // A site removes it…
$admin->grant_capability();
pm_apps_same( array(), $GLOBALS['pm_wp']['roles']['administrator'], '…and the plugin must not add it back' );

// The post type's screens and actions all need the capability; nobody creates one by hand.
$GLOBALS['pm_wp']['post_types'] = array();
$applications->register_post_type();
$type_args = $GLOBALS['pm_wp']['post_types'][ Purrfect_Match_Applications::POST_TYPE ];
pm_apps_true( true === $type_args['show_ui'], 'Applications must have staff screens' );
pm_apps_true( false === $type_args['show_in_rest'] && false === $type_args['public'], 'Applications stay out of the REST API and the front end' );
pm_apps_same( false, $type_args['map_meta_cap'], 'capabilities are mapped by hand, not by core' );
foreach ( array( 'edit_post', 'read_post', 'delete_post', 'edit_posts', 'edit_others_posts', 'publish_posts', 'read_private_posts', 'delete_posts', 'delete_private_posts', 'delete_others_posts', 'edit_private_posts' ) as $c ) {
	pm_apps_same( $cap, $type_args['capabilities'][ $c ], $c . ' must need the review capability' );
}
pm_apps_same( 'do_not_allow', $type_args['capabilities']['create_posts'], 'nobody may create an Application by hand' );
pm_apps_same( false, $type_args['supports'], 'the applicant\'s Application is not editable as a post' );

// A stored submission, as the form sends it.
pm_apps_reset_store();
$GLOBALS['pm_wp']['meta'] = array();
pm_apps_call( $route, 'POST', pm_apps_submission( 30, array( 'answers' => pm_apps_answers( array( 'why' => "They're a <b>bonded</b> pair\nand sweet" ) ), 'pets' => array( array( 'id' => '101', 'name' => 'Mochi <3' ), array( 'id' => '102', 'name' => 'Juniper' ) ) ) ) );
$app_id = max( array_keys( $GLOBALS['pm_wp']['posts'] ) );
pm_apps_same( array( '101', '102' ), get_post_meta( $app_id, '_pm_pet_id' ), 'each Pet id is stored on its own, so staff can list Applications per Pet' );
pm_apps_same( 'Sam Rivera', $GLOBALS['pm_wp']['posts'][ $app_id ]['post_title'], 'the Applicant column (title) holds just the applicant\'s name' );
$app_post = (object) array( 'ID' => $app_id, 'post_title' => 'Sam Rivera', 'post_type' => Purrfect_Match_Applications::POST_TYPE, 'post_date_gmt' => '2026-12-04 12:00:00' );

function pm_apps_capture( $callback ) {
	ob_start();
	call_user_func_array( $callback, array_slice( func_get_args(), 1 ) );
	return ob_get_clean();
}

// List columns.
$columns = $admin->columns( array( 'cb' => '<input type="checkbox">', 'title' => 'Title', 'date' => 'Date' ) );
pm_apps_same( array( 'cb', 'title', 'pm_type', 'pm_pets', 'pm_status', 'date' ), array_keys( $columns ), 'the list shows type, Pets, applicant (title), status and date' );
$pets_cell = pm_apps_capture( array( $admin, 'column' ), 'pm_pets', $app_id );
pm_apps_true( false !== strpos( $pets_cell, 'Mochi &lt;3' ) && false === strpos( $pets_cell, 'Mochi <3' ), 'Pet names are escaped in the list' );
pm_apps_true( false !== strpos( $pets_cell, 'pm_app_pet=101' ), 'each Pet links to every Application for that Pet' );
pm_apps_same( 'New', trim( strip_tags( pm_apps_capture( array( $admin, 'column' ), 'pm_status', $app_id ) ) ), 'the status column shows the status label' );
pm_apps_same( 'Adoption', trim( strip_tags( pm_apps_capture( array( $admin, 'column' ), 'pm_type', $app_id ) ) ), 'the type column shows the Application type' );

// Filters: status and Pet, on this list only, and only known statuses.
function pm_apps_query( $post_type, array $vars ) {
	return new class( $post_type, $vars ) {
		public $vars;
		public function __construct( $post_type, $vars ) {
			$this->vars = array_merge( array( 'post_type' => $post_type ), $vars );
		}
		public function is_main_query() {
			return true;
		}
		public function get( $key ) {
			return isset( $this->vars[ $key ] ) ? $this->vars[ $key ] : '';
		}
		public function set( $key, $value ) {
			$this->vars[ $key ] = $value;
		}
	};
}
$query = pm_apps_query( Purrfect_Match_Applications::POST_TYPE, array() );
$_GET  = array( 'pm_status' => 'approved', 'pm_app_pet' => '101' );
$admin->filter_list( $query, true );
pm_apps_same( array( array( 'key' => '_pm_status', 'value' => 'approved' ), array( 'key' => '_pm_pet_id', 'value' => '101' ) ), $query->get( 'meta_query' ), 'the list filters by status and by Pet' );
$query = pm_apps_query( Purrfect_Match_Applications::POST_TYPE, array( 'meta_query' => array( array( 'key' => 'other' ) ) ) );
$_GET  = array( 'pm_status' => 'new' );
$admin->filter_list( $query, true );
pm_apps_same( array( array( 'key' => 'other' ), array( 'key' => '_pm_status', 'value' => 'new' ) ), $query->get( 'meta_query' ), 'filters add to an existing meta query' );
$query = pm_apps_query( Purrfect_Match_Applications::POST_TYPE, array() );
$_GET  = array( 'pm_status' => 'deleted', 'pm_app_pet' => '' );
$admin->filter_list( $query, true );
pm_apps_same( '', $query->get( 'meta_query' ), 'an unknown status is ignored' );
$query = pm_apps_query( 'post', array() );
$_GET  = array( 'pm_status' => 'new' );
$admin->filter_list( $query, true );
pm_apps_same( '', $query->get( 'meta_query' ), 'other lists are untouched' );
$_GET = array();

// The single view: answers, Pets, status and notes, escaped.
$view = pm_apps_capture( array( $admin, 'render_answers' ), $app_post );
pm_apps_true( 1 === preg_match( '#<th scope="row">Why these pets\?</th><td>They&\#039;re a &lt;b&gt;bonded&lt;/b&gt; pair<br />\s*and sweet</td>#', $view ), 'every answer shows under its question, escaped, line breaks kept' );
pm_apps_true( false !== strpos( $view, 'pm_app_pet=102' ) && false !== strpos( $view, 'Mochi &lt;3' ), 'the single view lists the Pets with links' );
pm_apps_true( false !== strpos( $view, 'href="https://www.petfinder.com/petdetail/101"' ), 'each Pet links to its listing, where Cards link today' );
$GLOBALS['pm_wp']['meta_boxes'] = array();
$admin->add_meta_boxes();
pm_apps_same( array( 'removed:submitdiv', 'pm_application_answers', 'pm_application_review' ), array_keys( $GLOBALS['pm_wp']['meta_boxes'] ), 'the single view has the answers and review boxes, and no Publish box' );
pm_apps_true( false !== strpos( $view, 'Is everyone at home on board with adopting?' ) && false !== strpos( $view, '<td>Yes</td>' ), 'choices show their labels' );
$view = pm_apps_capture( array( $admin, 'render_review' ), $app_post );
pm_apps_true( 1 === preg_match( '/<select[^>]*name="pm_status"[^>]*>.*<option value="new" selected=\'selected\'>New<\/option>.*<option value="in_review"[^>]*>In review<\/option>.*<option value="approved"[^>]*>Approved<\/option>.*<option value="declined"[^>]*>Declined<\/option>.*<option value="withdrawn"[^>]*>Withdrawn<\/option>/s', $view ), 'the status control offers the five statuses, current one selected' );
pm_apps_true( false !== strpos( $view, 'name="pm_review_nonce" value="nonce:pm_review_' . $app_id . '"' ) && false !== strpos( $view, 'name="pm_note"' ), 'the review box carries a nonce for this Application and a note field' );
$nonce = 'nonce:pm_review_' . $app_id;

// Saving status and notes: only with the capability and a valid nonce.
$GLOBALS['pm_wp']['user'] = array( 'id' => 7, 'name' => 'Riley <Staff>' );
$save = function ( array $post, array $caps ) use ( $admin, $app_id ) {
	$GLOBALS['pm_wp']['caps'] = $caps;
	$_POST = $post;
	$admin->save_review( $app_id );
	$_POST = array();
};
$save( array( 'pm_review_nonce' => $nonce, 'pm_status' => 'approved', 'pm_note' => 'Hi' ), array() );
pm_apps_same( 'new', get_post_meta( $app_id, '_pm_status', true ), 'without the capability nothing changes' );
$save( array( 'pm_review_nonce' => 'stale', 'pm_status' => 'approved', 'pm_note' => 'Hi' ), array( $cap ) );
pm_apps_same( 'new', get_post_meta( $app_id, '_pm_status', true ), 'without a valid nonce nothing changes' );
$save( array( 'pm_review_nonce' => 'nonce:pm_review_' . ( $app_id + 1 ), 'pm_status' => 'approved', 'pm_note' => 'Hi' ), array( $cap ) );
pm_apps_same( 'new', get_post_meta( $app_id, '_pm_status', true ), 'another Application\'s nonce must not work here' );
pm_apps_same( '', get_post_meta( $app_id, '_pm_notes', true ), 'nor are notes added' );
$save( array( 'pm_review_nonce' => $nonce, 'pm_status' => 'adopted' ), array( $cap ) );
pm_apps_same( 'new', get_post_meta( $app_id, '_pm_status', true ), 'an unknown status is refused' );

$GLOBALS['pm_wp']['actions'] = array();
$before = time();
$save( array( 'pm_review_nonce' => $nonce, 'pm_status' => 'in_review', 'pm_note' => "Called Sam <3 & said <b>yes</b>.\nVisit Friday." ), array( $cap ) );
pm_apps_same( 'in_review', get_post_meta( $app_id, '_pm_status', true ), 'staff move an Application to In review' );
$notes = get_post_meta( $app_id, '_pm_notes', true );
pm_apps_same( 1, count( $notes ), 'a note is added' );
pm_apps_same( "Called Sam <3 & said <b>yes</b>.\nVisit Friday.", $notes[0]['text'], 'notes are plain text, stored as typed, line breaks kept' );
pm_apps_same( 7, $notes[0]['author'], 'a note records who wrote it' );
pm_apps_true( $notes[0]['time'] >= $before, 'and when' );
$log = get_post_meta( $app_id, '_pm_status_log', true );
pm_apps_same( array( 'new', 'in_review' ), array_column( $log, 'status' ), 'status changes are logged from New' );
pm_apps_same( 7, $log[1]['user'], 'the log records who changed the status' );
pm_apps_same( array( array( 'purrfect_match_application_status', array( $app_id, 'in_review', 'new' ) ) ), $GLOBALS['pm_wp']['actions'], 'a status change announces itself once (for emails and the pending badge)' );

$save( array( 'pm_review_nonce' => $nonce, 'pm_status' => 'in_review', 'pm_note' => '   ' ), array( $cap ) );
pm_apps_same( 1, count( get_post_meta( $app_id, '_pm_notes', true ) ), 'a blank note is not added' );
pm_apps_same( 2, count( get_post_meta( $app_id, '_pm_status_log', true ) ), 'an unchanged status is not logged again' );
pm_apps_same( 1, count( $GLOBALS['pm_wp']['actions'] ), 'nor announced again' );

$view = pm_apps_capture( array( $admin, 'render_review' ), $app_post );
pm_apps_true( false !== strpos( $view, 'Riley &lt;Staff&gt;' ) && false !== strpos( $view, 'Called Sam &lt;3 &amp; said &lt;b&gt;yes&lt;/b&gt;.<br' ), 'notes show escaped, with their author' );

// An Application stays private, whatever the edit form posts.
$type_name = Purrfect_Match_Applications::POST_TYPE;
pm_apps_same( 'private', $admin->keep_private( array( 'post_type' => $type_name, 'post_status' => 'publish' ), array() )['post_status'], 'an Application can never be published' );
pm_apps_same( 'trash', $admin->keep_private( array( 'post_type' => $type_name, 'post_status' => 'trash' ), array() )['post_status'], 'staff can still trash one' );
pm_apps_same( 'private', $admin->keep_private( array( 'post_type' => $type_name, 'post_status' => 'draft' ), array() )['post_status'], 'one restored from the trash (as a draft) becomes private again' );
pm_apps_same( 'publish', $admin->keep_private( array( 'post_type' => 'page', 'post_status' => 'publish' ), array() )['post_status'], 'other posts are untouched' );

// A staff note keeps its backslashes.
$GLOBALS['pm_wp']['user'] = array( 'id' => 7, 'name' => 'Riley' );
$GLOBALS['pm_wp']['caps'] = array( $cap );
$_POST = array( 'pm_review_nonce' => 'nonce:pm_review_' . $app_id, 'pm_status' => get_post_meta( $app_id, '_pm_status', true ), 'pm_note' => 'Saw the form at C:\\\\scans\\\\home' );
$admin->save_review( $app_id );
$_POST = array();
$GLOBALS['pm_wp']['caps'] = array();
$saved_notes = get_post_meta( $app_id, '_pm_notes', true );
pm_apps_same( 'Saw the form at C:\\scans\\home', end( $saved_notes )['text'], 'a staff note keeps its backslashes' );

// Applications are read-only in the list: no Quick Edit, no bulk Edit.
$actions = $admin->row_actions( array( 'edit' => 'Edit', 'inline hide-if-no-js' => 'Quick Edit', 'trash' => 'Trash' ), $app_post );
pm_apps_same( array( 'edit', 'trash' ), array_keys( $actions ), 'Quick Edit must be removed from Applications' );
pm_apps_same( array( 'trash' ), array_keys( $admin->bulk_actions( array( 'edit' => 'Edit', 'trash' => 'Move to Trash' ) ) ), 'bulk Edit must be removed from Applications' );

/* ---- Export (ticket 08) -------------------------------------------------- */

pm_wp_save_settings( $mail_settings );
$GLOBALS['pm_wp']['routes'] = array();
( new Purrfect_Match_Applications() )->register_routes();
$export = new Purrfect_Match_Application_Export();

// The formula guard: a cell that starts like a formula is made text.
foreach ( array( '=', '+', '-', '@', "\t", "\r" ) as $trigger ) {
	pm_apps_same( "'" . $trigger . 'SUM(1)', Purrfect_Match_Application_Export::csv_cell( $trigger . 'SUM(1)' ), 'a cell starting with ' . json_encode( $trigger ) . ' must be made text' );
}
foreach ( array( "  =1+1", "\n+1", " \t@x" ) as $hidden ) {
	pm_apps_same( "'" . $hidden, Purrfect_Match_Application_Export::csv_cell( $hidden ), 'a formula hidden behind leading space or line breaks (' . json_encode( $hidden ) . ') must be made text' );
}
foreach ( array( 'Sam', '', '1+1', 'a=b', ' x=1', "'quoted", ' ', "a\n=1" ) as $plain ) {
	pm_apps_same( $plain, Purrfect_Match_Application_Export::csv_cell( $plain ), 'ordinary cell "' . $plain . '" must be unchanged' );
}
// Lines: every cell quoted, quotes doubled, new lines kept inside the cell, CRLF to end.
pm_apps_same( "\"a\"\"b\",\"x,y\",\"l1\nl2\",\"'=1\"\r\n", Purrfect_Match_Application_Export::csv_line( array( 'a"b', 'x,y', "l1\nl2", '=1' ) ), 'a line quotes every cell, doubles quotes, keeps new lines in the cell, and ends with CRLF' );
pm_apps_same( "\"C:\\\"\"x\"\r\n", Purrfect_Match_Application_Export::csv_line( array( 'C:\\"x' ) ), 'a backslash before a quote does not break the cell' );

function pm_apps_submit_with( $status, array $pets, array $answers = array() ) {
	global $route;
	$GLOBALS['pm_wp']['transients'] = array();
	pm_apps_call( $route, 'POST', pm_apps_submission( 30, array( 'pets' => $pets, 'answers' => pm_apps_answers( $answers ) ) ) );
	$id = max( array_keys( $GLOBALS['pm_wp']['posts'] ) );
	$GLOBALS['pm_wp']['posts'][ $id ]['post_date_gmt'] = '2026-12-04 12:00:00';
	update_post_meta( $id, '_pm_status', $status );
	return $id;
}

pm_apps_reset_store();
$GLOBALS['pm_wp']['meta'] = array();
$exp_a = pm_apps_submit_with( 'approved', array( array( 'id' => '101', 'name' => 'Mochi' ), array( 'id' => '102', 'name' => 'Juniper' ) ), array( 'why' => '=HYPERLINK("http://evil.test","x")', 'phone' => '+1 555 0100' ) );
$exp_b = pm_apps_submit_with( 'approved', array( array( 'id' => '103', 'name' => 'Biscuit' ) ), array( 'email' => 'b@example.test' ) );
$exp_c = pm_apps_submit_with( 'declined', array( array( 'id' => '101', 'name' => 'Mochi' ) ), array( 'email' => 'c@example.test' ) );
$exp_d = pm_apps_submit_with( 'new', array( array( 'id' => '104', 'name' => 'Pepper' ) ), array( 'email' => 'd@example.test' ) );
$exp_t = pm_apps_submit_with( 'approved', array( array( 'id' => '105', 'name' => 'Olive' ) ), array( 'email' => 't@example.test' ) );
$GLOBALS['pm_wp']['posts'][ $exp_t ]['post_status'] = 'trash';
update_post_meta( $exp_b, '_pm_answers', array_merge( get_post_meta( $exp_b, '_pm_answers', true ), array( 'legacy_q' => 'old answer' ) ) );
update_post_meta( $exp_a, '_pm_answers', array_merge( get_post_meta( $exp_a, '_pm_answers', true ), array( 'zz_old' => 'older still' ) ) );
update_post_meta( $exp_a, '_pm_notes', array( array( 'text' => 'SECRET staff note', 'author' => 7, 'time' => time() ) ) );

// Rows: type, status, date, Pets, then one column per answer in question order.
$GLOBALS['pm_wp']['meta_primed'] = array();
$rows   = $export->rows( array( $exp_a, $exp_b ) );
pm_apps_same( array( array( 'post', array( $exp_a, $exp_b ) ) ), $GLOBALS['pm_wp']['meta_primed'], 'an export loads every Application\'s meta in one go' );
$header = array_shift( $rows );
pm_apps_same( array( 'Type', 'Status', 'Submitted (UTC)', 'Pets' ), array_slice( $header, 0, 4 ), 'columns start with type, status, date and Pets' );
pm_apps_same( array_merge( array_column( array_values( Purrfect_Match_Questions::flat( 'adoption' ) ), 'label' ), array( 'legacy_q', 'zz_old' ) ), array_slice( $header, 4 ), 'then one column per answer in question order, then answers no longer in the question set, sorted by name' );
$row_a = array_combine( $header, $rows[0] );
$row_b = array_combine( $header, $rows[1] );
foreach ( array(
	'Type'                                         => 'Adoption',
	'Status'                                       => 'Approved',
	'Submitted (UTC)'                              => '2026-12-04 12:00:00',
	'Pets'                                         => 'Mochi (ID 101), Juniper (ID 102)',
	'First name'                                   => 'Sam',
	'Email'                                        => 'sam@example.test',
	'Phone'                                        => '+1 555 0100',
	'Type of home'                                 => 'House',
	'Do you own or rent?'                          => 'Rent',
	'Is everyone at home on board with adopting?'  => 'Yes',
	'Who lives with you?'                          => "Two adults.\nOne child, 9.",
	'Other pets at home'                           => '',
	'Where will the pet live?'                     => 'Indoors only',
	'On a typical day, how long would the pet be alone?' => 'Under 4 hours',
	'Why these pets?'                              => '=HYPERLINK("http://evil.test","x")',
	'I confirm these answers are true.'            => 'Yes',
	'legacy_q'                                     => '',
	'zz_old'                                       => 'older still',
) as $column => $expected ) {
	pm_apps_same( $expected, $row_a[ $column ], 'first Application, column "' . $column . '"' );
}
pm_apps_same( array( 'Biscuit (ID 103)', 'b@example.test', 'old answer' ), array( $row_b['Pets'], $row_b['Email'], $row_b['legacy_q'] ), 'a second Application fills the same columns, and its extra answer gets its own column' );

// The file: BOM, guarded cells, no staff notes.
$csv = $export->csv( array( $exp_a ) );
pm_apps_same( "\xEF\xBB\xBF", substr( $csv, 0, 3 ), 'the file starts with a UTF-8 byte order mark, so Excel shows accents' );
pm_apps_true( false !== strpos( $csv, '"\'=HYPERLINK(""http://evil.test"",""x"")"' ), 'a formula in an answer is made text, quotes doubled' );
pm_apps_true( false !== strpos( $csv, '"\'+1 555 0100"' ), 'a phone number starting with + is made text too' );
pm_apps_true( false !== strpos( $csv, "\"Two adults.\nOne child, 9.\"" ), 'a multi-line answer stays in one cell' );
pm_apps_true( false === strpos( $csv, 'SECRET staff note' ), 'internal staff notes are never exported' );
pm_apps_same( "\r\n", substr( $csv, -2 ), 'rows end with CRLF' );

// Which Applications: the list filters, trash only on the Trash view.
pm_apps_same( array( $exp_a, $exp_b ), $export->ids_for( 'approved', '', false ), 'the status filter picks the Approved Applications' );
pm_apps_same( array( $exp_a ), $export->ids_for( 'approved', '101', false ), 'status and Pet filters combine' );
pm_apps_same( array( $exp_a, $exp_c ), $export->ids_for( '', '101', false ), 'the Pet filter picks every Application for that Pet' );
pm_apps_same( array( $exp_a, $exp_b, $exp_c, $exp_d ), $export->ids_for( '', '', false ), 'with no filter, every Application except trashed ones' );
pm_apps_same( array( $exp_a, $exp_b, $exp_c, $exp_d ), $export->ids_for( 'deleted', '', false ), 'an unknown status is ignored' );
pm_apps_same( array( $exp_t ), $export->ids_for( '', '', true ), 'the Trash view exports only trashed Applications' );
pm_apps_same( array( array( 'key' => '_pm_status', 'value' => 'approved' ), array( 'key' => '_pm_pet_id', 'value' => '101' ) ), Purrfect_Match_Application_Admin::filter_clauses( 'approved', '101' ), 'the list and the export build their filters from one helper' );

// The request: capability, then nonce (for this Application or this list), then the Application.
$nonce = function ( $action ) {
	return 'nonce:' . $action;
};
$GLOBALS['pm_wp']['caps'] = array();
$denied = $export->export_request( array( 'id' => (string) $exp_a, '_wpnonce' => $nonce( 'pm_export_' . $exp_a ) ) );
pm_apps_true( $denied instanceof WP_Error && 403 === $denied->data['status'], 'without the review capability, nothing is exported' );
$GLOBALS['pm_wp']['caps'] = array( $cap );
foreach ( array( 'no nonce' => '', 'a stale nonce' => 'stale', 'another Application\'s nonce' => $nonce( 'pm_export_' . $exp_b ), 'the list nonce' => $nonce( 'pm_export_list' ) ) as $case => $bad ) {
	$refused = $export->export_request( array( 'id' => (string) $exp_a, '_wpnonce' => $bad ) );
	pm_apps_true( $refused instanceof WP_Error && 403 === $refused->data['status'], 'a single export with ' . $case . ' is refused' );
}
$refused = $export->export_request( array( 'pm_status' => 'approved', '_wpnonce' => $nonce( 'pm_export_' . $exp_a ) ) );
pm_apps_true( $refused instanceof WP_Error && 403 === $refused->data['status'], 'a list export with an Application\'s nonce is refused' );
$ok = $export->export_request( array( 'id' => (string) $exp_a, '_wpnonce' => $nonce( 'pm_export_' . $exp_a ) ) );
pm_apps_same( array( 'filename' => 'application-' . $exp_a . '.csv', 'body' => $export->csv( array( $exp_a ) ) ), $ok, 'one Application exports as application-<id>.csv (never the applicant\'s name)' );
$ok = $export->export_request( array( 'pm_status' => 'approved', 'pm_app_pet' => '101', '_wpnonce' => $nonce( 'pm_export_list' ) ) );
pm_apps_same( array( 'filename' => 'applications-' . gmdate( 'Y-m-d' ) . '.csv', 'body' => $export->csv( array( $exp_a ) ) ), $ok, 'the filtered list exports as applications-<date>.csv' );
$ok = $export->export_request( array( 'post_status' => 'trash', 'pm_trash' => '1', '_wpnonce' => $nonce( 'pm_export_list' ) ) );
pm_apps_same( $export->csv( array( $exp_t ) ), $ok['body'], 'the Trash view\'s export holds the trashed Applications' );
$GLOBALS['pm_wp']['posts'][900] = array( 'post_type' => 'page', 'post_status' => 'publish' );
$missing = $export->export_request( array( 'id' => '900', '_wpnonce' => $nonce( 'pm_export_900' ) ) );
pm_apps_true( $missing instanceof WP_Error && 404 === $missing->data['status'], 'a post that is not an Application can\'t be exported' );
unset( $GLOBALS['pm_wp']['posts'][900] );
$GLOBALS['pm_wp']['caps'] = array();

// Only while the module is on.
$GLOBALS['pm_wp']['hooks'] = array();
pm_wp_save_settings( $base );
( new Purrfect_Match_Application_Export() )->hooks();
pm_apps_true( ! isset( $GLOBALS['pm_wp']['hooks']['admin_post_pm_export_applications'] ), 'with the module off, no export action is registered' );
pm_wp_save_settings( $mail_settings );
( new Purrfect_Match_Application_Export() )->hooks();
pm_apps_true( isset( $GLOBALS['pm_wp']['hooks']['admin_post_pm_export_applications'] ), 'with the module on, the export action is registered' );
$GLOBALS['pm_wp']['hooks'] = array();

// Links: Export as CSV in the single view, Export these on the list.
$single = pm_apps_capture( array( new Purrfect_Match_Application_Admin(), 'render_review' ), (object) array( 'ID' => $exp_a ) );
pm_apps_true( 1 === preg_match( '/<a [^>]*href="([^"]+)"[^>]*>Export as CSV<\/a>/', $single, $m ), 'the single view offers Export as CSV' );
parse_str( (string) parse_url( html_entity_decode( $m[1] ), PHP_URL_QUERY ), $q );
pm_apps_same( array( 'action' => 'pm_export_applications', 'id' => (string) $exp_a, '_wpnonce' => 'nonce:pm_export_' . $exp_a ), $q, 'the link carries this Application and its own nonce' );
$GLOBALS['pm_wp']['caps'] = array( $cap );
$_GET = array( 'pm_status' => 'approved', 'pm_app_pet' => '101' );
$list = pm_apps_capture( array( $export, 'render_list_link' ), Purrfect_Match_Applications::POST_TYPE );
pm_apps_true( 1 === preg_match( '/<a [^>]*href="([^"]+)"[^>]*>Export these as CSV<\/a>/', $list, $m ), 'the list offers Export these as CSV' );
parse_str( (string) parse_url( html_entity_decode( $m[1] ), PHP_URL_QUERY ), $q );
pm_apps_same( array( 'action' => 'pm_export_applications', 'pm_status' => 'approved', 'pm_app_pet' => '101', '_wpnonce' => 'nonce:pm_export_list' ), $q, 'the list link carries the current filters and the list nonce' );
$_GET = array( 'post_status' => 'trash', 'pm_status' => 'bogus' );
$list = pm_apps_capture( array( $export, 'render_list_link' ), Purrfect_Match_Applications::POST_TYPE );
preg_match( '/href="([^"]+)"/', $list, $m );
parse_str( (string) parse_url( html_entity_decode( $m[1] ), PHP_URL_QUERY ), $q );
pm_apps_same( array( 'action' => 'pm_export_applications', 'pm_trash' => '1', '_wpnonce' => 'nonce:pm_export_list' ), $q, 'on the Trash view the link says so, and an unknown status is dropped' );
pm_apps_same( '', pm_apps_capture( array( $export, 'render_list_link' ), 'post' ), 'other lists get no export link' );
$_GET = array();
$GLOBALS['pm_wp']['caps'] = array();
pm_apps_same( '', pm_apps_capture( array( $export, 'render_list_link' ), Purrfect_Match_Applications::POST_TYPE ), 'without the review capability the list shows no export link' );

/* ---- "Tick any that apply" questions (choices) ------------------------- */

/** Adds a choices question to the adoption set's last step, as a site's filter would. */
function pm_apps_add_choices( $set, $type ) {
	if ( Purrfect_Match_Questions::TYPE_ADOPTION !== $type ) {
		return $set;
	}
	$last = array_keys( $set );
	$last = end( $last );
	$set[ $last ]['questions'][] = array(
		'key'      => 'times',
		'label'    => 'When could you foster?',
		'kind'     => 'choices',
		'required' => true,
		'max'      => 0,
		'options'  => array( 'weekdays' => 'Weekdays', 'evenings' => 'Evenings & nights', 'weekends' => 'Weekends' ),
		'help'     => '',
		'autocomplete' => '',
	);
	$set[ $last ]['questions'][] = array(
		'key'      => 'skills',
		'label'    => 'Anything you can help with?',
		'kind'     => 'choices',
		'required' => false,
		'max'      => 0,
		'options'  => array( 'driving' => 'Driving', 'bottle' => 'Bottle feeding' ),
		'help'     => '',
		'autocomplete' => '',
	);
	return $set;
}

pm_wp_save_settings( $base + array( 'applications' => '1', 'adoption_form_mode' => 'builtin', 'shortlist_cap' => '2' ) );
list( , $plain_config ) = pm_apps_render();
pm_apps_true( ! isset( $plain_config['strings']['applyChooseOne'] ), 'a question set with no choices question sends no "choose at least one" message' );
pm_apps_same( '1', Purrfect_Match_Questions::answer_text( array( 'kind' => 'text' ), '1' ), 'answer text: a plain answer is itself' );
pm_apps_same( 'Yes', Purrfect_Match_Questions::answer_text( array( 'kind' => 'checkbox' ), '1' ), 'answer text: a ticked box reads Yes' );
pm_apps_same( 'No', Purrfect_Match_Questions::answer_text( array( 'kind' => 'checkbox' ), '' ), 'answer text: an unticked box reads No' );
pm_apps_same( 'Weekends', Purrfect_Match_Questions::answer_text( array( 'kind' => 'select', 'options' => array( 'weekends' => 'Weekends' ) ), 'weekends' ), 'answer text: a choice reads as its label' );
pm_apps_same( 'gone', Purrfect_Match_Questions::answer_text( array( 'kind' => 'select', 'options' => array() ), 'gone' ), 'answer text: a choice no longer offered keeps its key' );
pm_apps_same( 'House', Purrfect_Match_Questions::answer_text( array( 'kind' => 'choices', 'options' => array( 'house' => 'House' ) ), 'house' ), 'answer text: a single answer stored before the question became "choices" still shows' );
pm_apps_same( '', Purrfect_Match_Questions::answer_text( array( 'kind' => 'choices', 'options' => array() ), '' ), 'answer text: an empty answer to a choices question shows nothing' );

add_filter( 'purrfect_match_questions', 'pm_apps_add_choices', 10, 2 );
list( , $choices_config ) = pm_apps_render();
pm_apps_same( 'Please choose at least one.', $choices_config['strings']['applyChooseOne'], 'a question set with a choices question sends its message' );
$times = array_values( array_filter( Purrfect_Match_Questions::flat( Purrfect_Match_Questions::TYPE_ADOPTION ), function ( $q ) { return 'times' === $q['key']; } ) );
pm_apps_same( 'choices', $times[0]['kind'], 'the filter adds the choices question to the set the server validates' );

pm_apps_reset_store();
$GLOBALS['pm_wp']['meta'] = array();
$ok = pm_apps_call( $route, 'POST', pm_apps_submission( 30, array( 'answers' => pm_apps_answers( array( 'times' => array( 'weekends', 'weekdays' ) ) ) ) ) );
pm_apps_same( 200, pm_apps_status( $ok ), 'ticked options are accepted' );
$choices_id = max( array_keys( $GLOBALS['pm_wp']['posts'] ) );
$stored     = get_post_meta( $choices_id, '_pm_answers', true );
pm_apps_same( array( 'weekdays', 'weekends' ), $stored['times'], 'ticked options are stored as keys, in the options\' order' );
pm_apps_same( array(), $stored['skills'], 'an optional choices question left empty is accepted, as an empty list' );

pm_apps_reset_store_keep_posts();
$bad = pm_apps_call( $route, 'POST', pm_apps_submission( 30, array( 'answers' => pm_apps_answers( array( 'times' => array( 'weekdays', 'mornings' ) ) ) ) ) );
pm_apps_same( 400, pm_apps_status( $bad ), 'an option outside the set is refused' );
pm_apps_same( 'Please choose from the options listed.', $bad->data['errors']['times'], 'and says to choose from the options listed' );
pm_apps_reset_store_keep_posts();
$bad = pm_apps_call( $route, 'POST', pm_apps_submission( 30, array( 'answers' => pm_apps_answers( array( 'times' => array( array( 'weekdays' ) ) ) ) ) ) );
pm_apps_same( 'Please choose from the options listed.', $bad->data['errors']['times'], 'a nested list is refused' );
pm_apps_reset_store_keep_posts();
$bad = pm_apps_call( $route, 'POST', pm_apps_submission( 30, array( 'answers' => pm_apps_answers( array( 'times' => array() ) ) ) ) );
pm_apps_same( 'Please choose at least one.', $bad->data['errors']['times'], 'a required choices question with nothing ticked is refused' );
pm_apps_reset_store_keep_posts();
$bad = pm_apps_call( $route, 'POST', pm_apps_submission() );
pm_apps_same( 'Please choose at least one.', $bad->data['errors']['times'], 'a required choices question left out is refused' );
pm_apps_reset_store_keep_posts();
$one = pm_apps_call( $route, 'POST', pm_apps_submission( 30, array( 'answers' => pm_apps_answers( array( 'times' => 'evenings' ) ) ) ) );
pm_apps_same( 200, pm_apps_status( $one ), 'a single option sent as a plain value is accepted' );
$stored = get_post_meta( max( array_keys( $GLOBALS['pm_wp']['posts'] ) ), '_pm_answers', true );
pm_apps_same( array( 'evenings' ), $stored['times'], 'and stored as a list of one' );

// Staff see labels, not keys: the single view, the CSV and the privacy export.
$choices_post = (object) array( 'ID' => $choices_id, 'post_title' => 'Sam Rivera', 'post_type' => Purrfect_Match_Applications::POST_TYPE, 'post_date_gmt' => '2026-12-04 12:00:00' );
$view = pm_apps_capture( array( $admin, 'render_answers' ), $choices_post );
pm_apps_true( false !== strpos( $view, '<th scope="row">When could you foster?</th><td>Weekdays, Weekends</td>' ), 'the single view lists the ticked labels' );
$rows = $export->rows( array( $choices_id ) );
pm_apps_true( in_array( 'Weekdays; Weekends', $rows[1], true ), 'the CSV joins the ticked labels with semicolons' );
pm_apps_true( in_array( 'Rent', $rows[1], true ) && ! in_array( 'rent', $rows[1], true ), 'the CSV shows a select answer as its label' );
$export_data = call_user_func( $exporter['callback'], 'sam@example.test', 1 );
$found = false;
foreach ( $export_data['data'] as $item ) {
	$fields = array_column( $item['data'], 'value', 'name' );
	if ( isset( $fields['When could you foster?'] ) && 'Weekdays, Weekends' === $fields['When could you foster?'] ) {
		$found = true;
	}
	pm_apps_same( 'Rent', $fields['Do you own or rent?'], 'the privacy export shows a select answer as its label, not its key' );
}
pm_apps_true( $found, 'the privacy export lists the ticked labels' );

unset( $GLOBALS['pm_wp']['hooks']['purrfect_match_questions'] );

/* ---- Foster Application type (Foster ticket 02) ------------------------ */

/** Answers to the Foster questions, with overrides. */
function pm_apps_foster_answers( array $override = array() ) {
	return array_merge(
		array(
			'first_name' => 'Robin',
			'last_name'  => 'Ng',
			'email'      => 'robin@example.test',
			'phone'      => '555-0199',
			'city'       => 'Springfield',
			'home_type'  => 'apartment',
			'own_rent'   => 'rent',
			'landlord_ok' => 'yes',
			'household'  => 'Just me.',
			'space'      => 'yes',
			'can_foster' => array( 'kittens', 'adults' ),
			'how_long'   => '2_to_8w',
			'transport'  => 'sometimes',
			'agreement'  => true,
		),
		$override
	);
}

/** A Foster submission, with overrides. */
function pm_apps_foster( array $override = array() ) {
	return pm_apps_submission(
		30,
		array_merge(
			array(
				'type'    => 'foster',
				'token'   => Purrfect_Match_Applications::issue_token( time() - 30, 'foster' ),
				'pets'    => array(),
				'answers' => pm_apps_foster_answers(),
			),
			$override
		)
	);
}

// Settings: each Foster setting saves as its Adoption counterpart does.
$f_off = $settings->sanitize( array() );
pm_apps_same( 'link', $f_off['foster_form_mode'], 'the Foster form mode defaults to Link, like Adoption (with no URL, nothing shows)' );
pm_apps_same( '', $f_off['foster_form_url'], 'no Foster form URL by default' );
pm_apps_same( '', $f_off['foster_prefill_param'], 'no Foster prefill field by default' );
pm_apps_same( '', $f_off['foster_recipients'], 'no Foster recipients by default' );
pm_apps_same( array(), $f_off['foster_wording'], 'no Foster wording overrides by default' );
pm_apps_same( 'Foster applications are paused right now. Please check back soon.', $f_off['foster_paused_message'], 'an empty Foster paused message saves the default' );
pm_apps_same( 'Full until spring.', $settings->sanitize( array( 'foster_paused_message' => ' <b>Full</b> until spring. ' ) )['foster_paused_message'], 'the Foster paused message is plain text' );
foreach ( array( 'off', 'link', 'builtin' ) as $f_mode ) {
	pm_apps_same( $f_mode, $settings->sanitize( array( 'foster_form_mode' => $f_mode ) )['foster_form_mode'], 'Foster form mode ' . $f_mode . ' saves' );
}
pm_apps_same( 'link', $settings->sanitize( array( 'adoption_form_mode' => array( 'builtin' ) ) )['adoption_form_mode'], 'a non-text Adoption form mode saves the default' );
foreach ( array( 'hosted', '', array( 'builtin' ) ) as $f_mode ) {
	pm_apps_same( 'link', $settings->sanitize( array( 'foster_form_mode' => $f_mode ) )['foster_form_mode'], 'an unknown Foster form mode saves the default' );
}
foreach ( array( 'prefill_Pets' => 'prefill_Pets', '  prefill_Cats of interest ' => 'prefill_Cats of interest', "prefill_<b>x</b>\n" => 'prefill_x' ) as $submitted => $expected ) {
	pm_apps_same( $expected, $settings->sanitize( array( 'foster_prefill_param' => $submitted ) )['foster_prefill_param'], 'Foster prefill "' . addcslashes( $submitted, "\n" ) . '" saves as "' . $expected . '"' );
}
pm_apps_same( 100, strlen( $settings->sanitize( array( 'foster_prefill_param' => str_repeat( 'p', 150 ) ) )['foster_prefill_param'] ), 'the Foster prefill field is capped at 100 characters' );
pm_apps_same( str_repeat( 'p', 99 ), $settings->sanitize( array( 'foster_prefill_param' => str_repeat( 'p', 99 ) . ' x' ) )['foster_prefill_param'], 'a cut Foster prefill field never ends in a space' );
pm_apps_same( 'https://rescue.example.org/foster/', $settings->sanitize( array( 'foster_form_url' => 'https://rescue.example.org/foster/' ) )['foster_form_url'], 'the Foster form URL saves' );
pm_apps_same( '', $settings->sanitize( array( 'foster_form_url' => 'javascript:alert(1)' ) )['foster_form_url'], 'a script URL never saves as the Foster form URL' );
pm_apps_same( '', $settings->sanitize( array( 'foster_form_url' => array( 'https://x.test' ) ) )['foster_form_url'], 'a non-text Foster form URL saves as empty' );
pm_apps_same( 'foster@rescue.example.org, b@rescue.example.org', $settings->sanitize( array( 'foster_recipients' => ' foster@rescue.example.org ;nope, b@rescue.example.org' ) )['foster_recipients'], 'Foster recipients are cleaned like Adoption\'s' );
pm_apps_same( '', $settings->sanitize( array( 'foster_recipients' => "a@x.test\r\nBcc: evil@x.test" ) )['foster_recipients'], 'header injection never reaches the Foster recipients' );
$f_wording = $settings->sanitize(
	array(
		'foster_wording'   => array(
			'can_foster' => array( 'label' => 'Which cats could you take?', 'options' => array( 'bottle' => 'Bottle-fed kittens', 'lions' => 'Lions' ) ),
			'why'        => array( 'label' => 'Adoption-only question' ),
		),
		'adoption_wording' => array( 'space' => array( 'label' => 'Foster-only question' ) ),
	)
);
pm_apps_same( array( 'can_foster' => array( 'label' => 'Which cats could you take?', 'options' => array( 'bottle' => 'Bottle-fed kittens' ) ) ), $f_wording['foster_wording'], 'Foster wording keeps only Foster questions and choices' );
pm_apps_same( array(), $f_wording['adoption_wording'], 'and Adoption wording only Adoption questions' );

// The form mode is per type, and only while the module is on.
pm_wp_save_settings( $base + array( 'foster_form_mode' => 'builtin' ) );
pm_apps_same( null, Purrfect_Match_Settings::form_mode( 'foster' ), 'with the module off, no type has a form mode' );
pm_wp_save_settings( $base + array( 'applications' => '1', 'adoption_form_mode' => 'off', 'foster_form_mode' => 'builtin' ) );
pm_apps_same( 'builtin', Purrfect_Match_Settings::form_mode( 'foster' ), 'Foster has its own form mode' );
pm_apps_same( 'off', Purrfect_Match_Settings::form_mode( 'adoption' ), 'independent of Adoption\'s' );
pm_apps_same( null, Purrfect_Match_Settings::form_mode( 'volunteer' ), 'an unknown type has no form mode' );
pm_wp_save_settings( $base + array( 'applications' => '1' ) );
$GLOBALS['pm_wp']['options'][ Purrfect_Match_Settings::OPTION ]['foster_form_mode'] = 'sideways'; // As an old or hand-edited option might hold.
$settings->sanitize( array() ); // Clears the options cache.
pm_apps_same( 'link', Purrfect_Match_Settings::form_mode( 'foster' ), 'a stored Foster mode outside the list reads as the default' );

// The settings screen: Foster wording fields carry their own ids and names.
pm_wp_save_settings( $base + array( 'applications' => '1', 'foster_wording' => array( 'space' => array( 'label' => 'A spare room?' ) ) ) );
ob_start();
$settings->render_field( array( 'key' => 'foster_wording', 'type' => 'wording', 'desc' => '' ) );
$f_field = ob_get_clean();
pm_apps_true( 1 === preg_match( '#<label for="(pm_wording_foster_space_label)">[^<]*</label>\s*<input[^>]*id="\1"[^>]*name="purrfect_match_options\[foster_wording\]\[space\]\[label\]"[^>]*value="A spare room\?"#', $f_field ), 'the Foster wording field shows its own questions and saved wording' );
pm_apps_true( false !== strpos( $f_field, 'name="purrfect_match_options[foster_wording][can_foster][options][shy]"' ), 'each Foster choice can be relabelled' );
pm_apps_true( false === strpos( $f_field, 'id="pm_wording_first_name_label"' ) && false !== strpos( $f_field, 'id="pm_wording_foster_first_name_label"' ), 'Foster ids never clash with Adoption\'s on the same screen' );
pm_apps_true( false === strpos( $f_field, '[foster_wording][why]' ), 'Adoption-only questions are not in the Foster field' );

// Submissions: each type only while its own form is Built-in.
$foster_settings = $base + array( 'applications' => '1', 'adoption_form_mode' => 'link', 'foster_form_mode' => 'builtin', 'foster_recipients' => 'foster@rescue.example.org', 'adoption_recipients' => 'adopt@rescue.example.org', 'pending_locked' => '1' );
pm_wp_save_settings( $foster_settings );
$apps = new Purrfect_Match_Applications();
$GLOBALS['pm_wp']['routes'] = array();
$apps->register_routes();
pm_apps_reset_store();
$GLOBALS['pm_wp']['mail'] = array();
$GLOBALS['pm_wp']['meta'] = array();
pm_apps_same( 403, pm_apps_status( pm_apps_call( $route, 'POST', pm_apps_submission() ) ), 'an Adoption form in Link mode refuses built-in adoptions, whatever Foster\'s mode' );
pm_apps_same( 400, pm_apps_status( pm_apps_call( $route, 'POST', pm_apps_foster( array( 'type' => 'volunteer', 'token' => Purrfect_Match_Applications::issue_token( time() - 30 ) ) ) ) ), 'an unknown type is refused' );
pm_apps_same( 400, pm_apps_status( pm_apps_call( $route, 'POST', pm_apps_foster( array( 'type' => array( 'foster' ), 'token' => Purrfect_Match_Applications::issue_token( time() - 30 ) ) ) ) ), 'a non-text type is refused' );
pm_apps_same( array(), $GLOBALS['pm_wp']['posts'], 'nothing refused is stored' );

$f_ok = pm_apps_call( $route, 'POST', pm_apps_foster() );
pm_apps_same( 200, pm_apps_status( $f_ok ), 'a Foster application naming no pet is accepted (a general offer)' );
pm_apps_same( array(), $f_ok->data['pets'], 'and confirms no pet' );
$f_general = max( array_keys( $GLOBALS['pm_wp']['posts'] ) );
pm_apps_same( 'foster', get_post_meta( $f_general, '_pm_type', true ), 'it is stored as a Foster application' );
pm_apps_same( array(), get_post_meta( $f_general, '_pm_pets', true ), 'with no Pets' );
pm_apps_same( array(), get_post_meta( $f_general, '_pm_pet_id' ), 'and no Pet rows' );
$f_stored = get_post_meta( $f_general, '_pm_answers', true );
pm_apps_same( array( 'adults', 'kittens' ), $f_stored['can_foster'], 'its ticked choices are stored in the options\' order' );
pm_apps_true( ! isset( $f_stored['why'] ) && isset( $f_stored['space'] ), 'its answers follow the Foster questions' );

// Emails: to the Foster recipients, in Foster words, with or without a Pet.
$f_mail = $GLOBALS['pm_wp']['mail'];
pm_apps_same( array( 'foster@rescue.example.org' ), $f_mail[0]['to'], 'staff email goes to the Foster recipients' );
pm_apps_same( 'New foster application: Robin Ng', $f_mail[0]['subject'], 'a general offer\'s subject names no pet' );
pm_apps_true( 0 === strpos( $f_mail[0]['message'], 'Robin Ng offered to foster.' ), 'and its body says so' );
pm_apps_true( false !== strpos( $f_mail[1]['message'], 'Thank you for offering to foster. ' ), 'the applicant is thanked for the offer' );
pm_apps_true( false === stripos( $f_mail[0]['message'] . $f_mail[1]['message'], 'adopt' ), 'Foster emails never mention adopting' );

pm_apps_reset_store_keep_posts();
$f_pet = pm_apps_call( $route, 'POST', pm_apps_foster( array( 'pets' => array( array( 'id' => '101', 'name' => 'Mochi' ) ) ) ) );
pm_apps_same( 200, pm_apps_status( $f_pet ), 'a Foster application naming one pet is accepted' );
$f_named = max( array_keys( $GLOBALS['pm_wp']['posts'] ) );
pm_apps_same( array( '101' ), get_post_meta( $f_named, '_pm_pet_id' ), 'and lists under that Pet' );
pm_apps_same( 'New foster application: Robin Ng (Mochi)', $GLOBALS['pm_wp']['mail'][0]['subject'], 'its subject names the pet' );
pm_apps_true( 0 === strpos( $GLOBALS['pm_wp']['mail'][0]['message'], 'Robin Ng offered to foster Mochi.' ), 'and so does its body' );
pm_apps_true( false !== strpos( $GLOBALS['pm_wp']['mail'][1]['message'], 'Thank you for offering to foster the pet you chose. ' ), 'and the applicant\'s thanks' );

pm_apps_reset_store_keep_posts();
$f_two = pm_apps_call( $route, 'POST', pm_apps_foster( array( 'pets' => array( array( 'id' => '101', 'name' => 'Mochi' ), array( 'id' => '102', 'name' => 'Juniper' ) ) ) ) );
pm_apps_same( 'A foster application can name one pet at most.', $f_two->data['errors']['pets'], 'two pets on a Foster application are refused' );
pm_apps_reset_store_keep_posts();
$f_bad = pm_apps_call( $route, 'POST', pm_apps_foster( array( 'pets' => array( array( 'id' => '101' ) ) ) ) );
pm_apps_same( 400, pm_apps_status( $f_bad ), 'a pet that can\'t be read is refused, never saved as a general offer' );
pm_apps_true( isset( $f_bad->data['errors']['pets'] ), 'with a message on the pet' );
pm_apps_reset_store_keep_posts();
pm_apps_same( 400, pm_apps_status( pm_apps_call( $route, 'POST', pm_apps_foster( array( 'pets' => 'Mochi' ) ) ) ), 'pets sent as text are refused' );
pm_apps_reset_store_keep_posts();
$f_none = pm_apps_call( $route, 'POST', pm_apps_foster( array( 'answers' => pm_apps_foster_answers( array( 'can_foster' => array() ) ) ) ) );
pm_apps_same( 'Please choose at least one.', $f_none->data['errors']['can_foster'], 'the Foster questions are validated: "which fosters" needs a tick' );

// An approved foster never makes a Pet "Adoption pending", nor is blocked by it.
pm_apps_reset_store_keep_posts();
update_post_meta( $f_named, '_pm_status', 'approved' );
$apps->refresh_pending();
pm_apps_same( array(), Purrfect_Match_Applications::pending_pet_ids(), 'an approved Foster application leaves its Pet available to adopt' );
update_option( Purrfect_Match_Applications::PENDING_OPTION, array( '101' ) );
pm_apps_same( 200, pm_apps_status( pm_apps_call( $route, 'POST', pm_apps_foster( array( 'pets' => array( array( 'id' => '101', 'name' => 'Mochi' ) ) ) ) ) ), 'a Pet pending adoption can still be offered a foster' );
update_option( Purrfect_Match_Applications::PENDING_OPTION, array() );

// Adoption Built-in, Foster Link: the reverse.
pm_wp_save_settings( array_merge( $foster_settings, array( 'adoption_form_mode' => 'builtin', 'foster_form_mode' => 'link' ) ) );
pm_apps_reset_store_keep_posts();
pm_apps_same( 403, pm_apps_status( pm_apps_call( $route, 'POST', pm_apps_foster() ) ), 'a Foster form in Link mode refuses built-in fosters' );
pm_apps_reset_store_keep_posts();
pm_apps_same( 200, pm_apps_status( pm_apps_call( $route, 'POST', pm_apps_submission() ) ), 'while Adoption still takes them' );
$f_adopt = max( array_keys( $GLOBALS['pm_wp']['posts'] ) );
pm_apps_same( array( 'adopt@rescue.example.org' ), $GLOBALS['pm_wp']['mail'][0]['to'], 'Adoption emails still go to the Adoption recipients' );
pm_apps_same( 'New adoption application: Sam Rivera (Mochi, Juniper)', $GLOBALS['pm_wp']['mail'][0]['subject'], 'with the Adoption subject' );
pm_apps_reset_store_keep_posts();
$f_bot = pm_apps_call( $route, 'POST', pm_apps_submission( 30, array( 'type' => '', 'website' => 'spam' ) ) );
pm_apps_same( 200, pm_apps_status( $f_bot ), 'the honeypot still answers before the type is checked, so bots learn nothing' );
pm_apps_same( 403, pm_apps_status( pm_apps_call( $route, 'POST', pm_apps_submission( 30, array( 'type' => '', 'token' => 'bad' ) ) ) ), 'and a bad token is still refused as one' );
pm_wp_save_settings( array_merge( $foster_settings, array( 'adoption_form_mode' => 'link', 'foster_form_mode' => 'off' ) ) );
pm_apps_reset_store_keep_posts();
pm_apps_same( 'pm_paused', pm_apps_call( $route, 'POST', pm_apps_submission( 30, array( 'token' => 'bad' ) ) )->code, 'with no form Built-in, every submission is refused as paused before anything else is checked' );
pm_wp_save_settings( array_merge( $foster_settings, array( 'adoption_form_mode' => 'builtin', 'foster_form_mode' => 'off' ) ) );
pm_apps_reset_store_keep_posts();
pm_apps_same( 403, pm_apps_status( pm_apps_call( $route, 'POST', pm_apps_foster() ) ), 'a Foster form that is Off refuses fosters' );
pm_wp_save_settings( array_merge( $foster_settings, array( 'foster_recipients' => '' ) ) );
pm_apps_same( array( get_option( 'admin_email' ) ), Purrfect_Match_Application_Emails::recipients( 'foster' ), 'with no Foster recipients, the site admin gets Foster emails' );
pm_apps_same( array( get_option( 'admin_email' ) ), Purrfect_Match_Application_Emails::recipients( 'volunteer' ), 'an unknown type goes to the site admin' );
pm_wp_save_settings( $foster_settings );

// Staff: the type shows, the list and its export filter by type.
$f_admin = new Purrfect_Match_Application_Admin();
pm_apps_same( 'Foster', trim( pm_apps_capture( array( $f_admin, 'column' ), 'pm_type', $f_general ) ), 'the type column says Foster' );
pm_apps_same( '<span aria-hidden="true">—</span><span class="screen-reader-text">No pet named</span>', pm_apps_capture( array( $f_admin, 'column' ), 'pm_pets', $f_general ), 'a general offer\'s Pets column says no pet is named' );
pm_apps_true( false !== strpos( pm_apps_capture( array( $f_admin, 'column' ), 'pm_pets', $f_named ), '>Mochi</a>' ), 'a Foster application naming a pet lists it' );
$_GET = array( 'pm_type' => 'foster' );
pm_apps_true( false !== strpos( pm_apps_capture( array( $f_admin, 'column' ), 'pm_pets', $f_named ), 'pm_app_pet=101&amp;pm_type=foster' ), 'following a Pet keeps the list\'s type filter' );
$_GET = array( 'pm_type' => 'volunteer' );
pm_apps_true( false === strpos( pm_apps_capture( array( $f_admin, 'column' ), 'pm_pets', $f_named ), 'pm_type' ), 'an unknown type is not carried' );
$_GET = array();
update_post_meta( $f_adopt, '_pm_pets', array() );
pm_apps_same( '', pm_apps_capture( array( $f_admin, 'column' ), 'pm_pets', $f_adopt ), 'an Adoption application with no Pets stored shows a blank, as before' );
update_post_meta( $f_adopt, '_pm_pets', array( array( 'id' => '101', 'name' => 'Mochi' ), array( 'id' => '102', 'name' => 'Juniper' ) ) );
$query = pm_apps_query( Purrfect_Match_Applications::POST_TYPE, array() );
$_GET  = array( 'pm_type' => 'foster', 'pm_status' => 'new' );
$f_admin->filter_list( $query, true );
pm_apps_same( array( array( 'key' => '_pm_type', 'value' => 'foster' ), array( 'key' => '_pm_status', 'value' => 'new' ) ), $query->get( 'meta_query' ), 'the list filters by type' );
$query = pm_apps_query( Purrfect_Match_Applications::POST_TYPE, array() );
$_GET  = array( 'pm_type' => 'volunteer' );
$f_admin->filter_list( $query, true );
pm_apps_same( '', $query->get( 'meta_query' ), 'an unknown type filter is ignored' );
$_GET = array( 'pm_type' => 'foster' );
$f_filters = pm_apps_capture( array( $f_admin, 'status_filter' ), Purrfect_Match_Applications::POST_TYPE );
pm_apps_true( 1 === preg_match( '#<label class="screen-reader-text" for="pm-type-filter">Filter by type</label><select name="pm_type" id="pm-type-filter"><option value="">All types</option><option value="adoption">Adoption</option><option value="foster" selected=\'selected\'>Foster</option></select>#', $f_filters ), 'a labelled type dropdown offers each type, current one selected' );
$f_export = new Purrfect_Match_Application_Export();
$GLOBALS['pm_wp']['caps'] = array( Purrfect_Match_Application_Admin::CAP );
pm_apps_true( false !== strpos( pm_apps_capture( array( $f_export, 'render_list_link' ), Purrfect_Match_Applications::POST_TYPE ), 'pm_type=foster' ), 'Export keeps the type filter' );
pm_apps_true( false === strpos( Purrfect_Match_Application_Export::list_url( '', '', false, 'volunteer' ), 'pm_type' ), 'an unknown type is left off the export link' );
$_GET = array();
pm_apps_same( array( $f_general, $f_named ), array_values( array_intersect( $f_export->ids_for( '', '', false, 'foster' ), array( $f_general, $f_named, $f_adopt ) ) ), 'the export of the Foster list holds only Foster applications' );
pm_apps_true( in_array( $f_adopt, $f_export->ids_for( '', '', false, 'adoption' ), true ) && ! in_array( $f_general, $f_export->ids_for( '', '', false, 'adoption' ), true ), 'and the Adoption list only Adoption ones' );
$GLOBALS['pm_wp']['caps'] = array( Purrfect_Match_Application_Admin::CAP );
$f_file = $f_export->export_request( array( '_wpnonce' => 'nonce:' . Purrfect_Match_Application_Export::LIST_NONCE, 'pm_type' => 'foster' ) );
pm_apps_true( is_array( $f_file ) && false !== strpos( $f_file['body'], 'robin@example.test' ) && false === strpos( $f_file['body'], 'sam@example.test' ), 'a Foster list export holds Foster applicants only' );
$f_rows = $f_export->rows( array( $f_general ) );
pm_apps_true( in_array( 'Which fosters could you take?', $f_rows[0], true ) && ! in_array( 'Why these pets?', $f_rows[0], true ), 'a Foster CSV has the Foster questions as columns' );
pm_apps_true( in_array( 'Healthy adults; Kittens', $f_rows[1], true ) && in_array( 'Foster', $f_rows[1], true ), 'with the type and the ticked choices joined by semicolons' );
$f_mixed = $f_export->rows( array( $f_adopt, $f_general ) );
$f_head  = $f_mixed[0];
pm_apps_true( in_array( 'I confirm these answers are true.', $f_head, true ) && in_array( 'Foster: I understand fosters stay in the rescue\'s care and the rescue covers approved vet costs.', $f_head, true ), 'an export of both types heads each type\'s differently worded question separately' );
pm_apps_same( 1, count( array_keys( $f_head, 'Email', true ) ), 'questions both types word the same share one column' );
pm_apps_true( ! in_array( 'Foster: Email', $f_head, true ) && ! in_array( 'Foster: Type of home', $f_head, true ), 'and get no Foster copy' );
$f_agree = array_search( 'I confirm these answers are true.', $f_head, true );
$f_fagree = array_search( 'Foster: I understand fosters stay in the rescue\'s care and the rescue covers approved vet costs.', $f_head, true );
pm_apps_same( array( 'Yes', '' ), array( $f_mixed[1][ $f_agree ], $f_mixed[1][ $f_fagree ] ), 'an Adoption row answers only under the Adoption question' );
pm_apps_same( array( '', 'Yes' ), array( $f_mixed[2][ $f_agree ], $f_mixed[2][ $f_fagree ] ), 'a Foster row only under the Foster one' );
$GLOBALS['pm_wp']['caps'] = array();

// Privacy: a Foster applicant's data is exported like an adopter's.
$f_privacy   = new Purrfect_Match_Application_Privacy();
$f_exporters = $f_privacy->register_exporter( array() );
$f_exporter  = reset( $f_exporters );
$f_data      = call_user_func( $f_exporter['callback'], 'Robin@example.test', 1 );
pm_apps_true( count( $f_data['data'] ) >= 2, 'a Foster applicant\'s applications are found by email' );
$f_fields = array_column( $f_data['data'][0]['data'], 'value', 'name' );
pm_apps_same( 'Healthy adults, Kittens', $f_fields['Which fosters could you take?'], 'and exported with their answers as labels' );

/* ---- Standalone form shortcode and per-type tokens (Foster ticket 03) --- */

/** Render [purrfect_match_form] with $atts; return html and, if any, its config. */
function pm_apps_form( $atts ) {
	$html = Purrfect_Match::instance()->render_form_shortcode( $atts );
	$config = null;
	if ( preg_match( '/data-pm-config="([^"]*)"/', $html, $m ) ) {
		$config = json_decode( html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' ), true );
	}
	return array( $html, $config );
}

pm_apps_true( isset( $GLOBALS['pm_wp']['shortcodes']['purrfect_match_form'] ), 'the [purrfect_match_form] shortcode is registered' );
pm_wp_save_settings( $base + array( 'applications' => '1', 'adoption_form_mode' => 'builtin', 'foster_form_mode' => 'builtin' ) );
foreach ( array( 'foster' => 'Foster application', 'adoption' => 'Adoption application' ) as $kind_type => $kind ) {
	$kind_html = Purrfect_Match::instance()->render_form_shortcode( array( 'type' => $kind_type ) );
	pm_apps_same( 'adoption' === $kind_type, ! empty( pm_apps_form( array( 'type' => $kind_type ) )[1]['shortlist'] ), 'the ' . $kind . ' form knows whether it is for the Shortlist' );
	pm_apps_true( false !== strpos( html_entity_decode( $kind_html, ENT_QUOTES, 'UTF-8' ), '"applyKind":"' . $kind . '"' ), 'a standalone form can say it is the ' . $kind );
}
$admin_css = file_get_contents( dirname( __DIR__ ) . '/assets/css/admin.css' );
pm_apps_true( 1 === preg_match( '/input\[type="password"\],[^{}]*\{[^}]*min-height: 40px/', $admin_css ), 'the API key box is styled like the other settings' );
pm_wp_save_settings( $base + array( 'foster_form_mode' => 'builtin' ) );
pm_apps_same( '', pm_apps_form( array( 'type' => 'foster' ) )[0], 'with the module off, the form prints nothing' );
pm_wp_save_settings( $base + array( 'applications' => '1', 'foster_form_mode' => 'builtin', 'adoption_form_mode' => 'builtin', 'brand' => '#1a6b54' ) );
pm_apps_same( '', pm_apps_form( array( 'type' => 'volunteer' ) )[0], 'an unknown type prints nothing' );
pm_apps_same( '', pm_apps_form( array( 'type' => array( 'foster' ) ) )[0], 'a non-text type prints nothing' );
pm_apps_same( '', pm_apps_form( array( 'type' => 'fos ter' ) )[0], 'a misspelt type prints nothing' );
pm_apps_same( 'foster', pm_apps_form( array( 'type' => ' Foster ' ) )[1]['type'], 'case and spaces around the type are fine' );
$GLOBALS['pm_wp']['options'][ Purrfect_Match_Settings::OPTION ]['brand'] = 'red; background: url(x)'; // As an option written around the settings screen might hold.
$settings->sanitize( array() ); // Clears the options cache.
pm_apps_true( false !== strpos( pm_apps_form( array( 'type' => 'foster' ) )[0], 'style="--pm-brand: #e93396;' ), 'a brand colour that isn\'t a hex colour falls back to the default' );
pm_wp_save_settings( $base + array( 'applications' => '1', 'foster_form_mode' => 'builtin', 'adoption_form_mode' => 'builtin', 'brand' => '#1a6b54' ) );

list( $f_html, $f_config ) = pm_apps_form( array( 'type' => 'foster' ) );
pm_apps_true( 1 === preg_match( '#^<div class="pm-wrap pm-form-only" id="pm-\d+" style="--pm-brand: \#1a6b54; --pm-brand-rgb: [^"]+; --pm-on-brand: [^"]+;" data-pm-form data-pm-config="[^"]*"><div class="pm-apply" data-pm-apply hidden></div><div class="pm-sr-only" data-pm-status role="status" aria-live="polite" aria-atomic="true"></div><noscript>#', $f_html ), 'Built-in: a form root with the brand colours, a live region and a no-script note' );
pm_apps_same( 'foster', $f_config['type'], 'the form knows its type' );
pm_apps_same( 'https://site.example.test/wp-json/purrfect-match/v1/applications', $f_config['applyUrl'], 'and where to send it' );
pm_apps_true( false !== strpos( $f_config['tokenUrl'], '/applications/token' ) && false !== strpos( $f_config['tokenUrl'], 'type=foster' ), 'and asks for a Foster token' );
pm_apps_same( Purrfect_Match_Questions::for_type( 'foster' ), $f_config['questions'], 'it renders the question set the server validates' );
pm_apps_true( ! isset( $f_config['token'] ) && false === strpos( $f_html, 'token":"' ), 'the page never carries a form token (caches would stale it)' );
pm_apps_true( isset( $f_config['strings']['applyChooseOne'], $f_config['strings']['applyReceivedNoPets'], $f_config['strings']['applyNext'] ), 'it carries the form\'s strings' );
pm_apps_true( ! isset( $f_config['strings']['breed'] ) && ! isset( $f_config['pendingIds'] ) && ! isset( $f_config['source'] ), 'and nothing a Foster form doesn\'t use' );
pm_apps_same( pm_apps_form( array() )[1]['type'], 'foster', 'with no type, the form is for Foster' );
$f_again = pm_apps_form( array( 'type' => 'foster' ) )[0];
pm_apps_true( preg_match( '/id="(pm-\d+)"/', $f_html, $f_a ) && preg_match( '/id="(pm-\d+)"/', $f_again, $f_b ) && $f_a[1] !== $f_b[1], 'two forms on a page get their own ids' );

update_option( Purrfect_Match_Applications::PENDING_OPTION, array( '101' ) );
list( , $a_config ) = pm_apps_form( array( 'type' => 'adoption' ) );
pm_apps_same( 'adoption', $a_config['type'], 'an Adoption form works too' );
pm_apps_same( array( '101' ), $a_config['pendingIds'], 'and knows which pets are pending, as the Widget does' );
pm_apps_true( '/applications/token' === substr( $a_config['tokenUrl'], -19 ), 'and asks for an Adoption token (the default type)' );
update_option( Purrfect_Match_Applications::PENDING_OPTION, array() );

// Every message the form shows has a string in a Widget or form config
// (including a needs-foster list's).
pm_wp_save_settings( $base + array( 'applications' => '1', 'foster_form_mode' => 'builtin', 'listing_source' => 'pawlytics' ) );
list( , $nf_config ) = pm_apps_render( array( 'needs_foster' => '1' ) );
pm_wp_save_settings( $base + array( 'applications' => '1', 'foster_form_mode' => 'builtin', 'adoption_form_mode' => 'builtin', 'brand' => '#1a6b54' ) );
$pm_missing = array_diff( array_unique( $pm_keys[1] ), array_keys( $config['strings'] + $pm_pl_config['strings'] + $pm_choices_config['strings'] + $f_config['strings'] + $nf_config['strings'] ) );
pm_apps_same( array(), array_values( $pm_missing ), 'every message() key in the script has a translatable string' );

pm_wp_save_settings( $base + array( 'applications' => '1', 'foster_form_mode' => 'off', 'foster_paused_message' => 'Our foster homes are full & so are we "for now".' ) );
pm_apps_same( '<div class="pm-wrap pm-form-only" data-pm-form><p class="pm-form-paused">Our foster homes are full &amp; so are we &quot;for now&quot;.</p></div>', pm_apps_form( array( 'type' => 'foster' ) )[0], 'Off: the Foster paused message, escaped' );
pm_wp_save_settings( $base + array( 'applications' => '1', 'adoption_form_mode' => 'off', 'applications_paused_message' => 'Adoptions paused.' ) );
pm_apps_true( false !== strpos( pm_apps_form( array( 'type' => 'adoption' ) )[0], '>Adoptions paused.</p>' ), 'Off: Adoption shows its own paused message' );
pm_wp_save_settings( $base + array( 'applications' => '1', 'foster_form_mode' => 'link' ) );
pm_apps_same( '', pm_apps_form( array( 'type' => 'foster' ) )[0], 'Link with no form URL prints nothing (the default)' );
pm_wp_save_settings( $base + array( 'applications' => '1', 'foster_form_mode' => 'link', 'foster_form_url' => 'https://forms.example.test/foster?a=1&b=2' ) );
list( $f_link, $f_link_config ) = pm_apps_form( array( 'type' => 'foster' ) );
pm_apps_true( 1 === preg_match( '#<a class="pm-btn pm-btn-brand" href="https://forms\.example\.test/foster\?a=1&amp;b=2" target="_blank" rel="noopener noreferrer">Apply to foster<span class="pm-sr-only"> \(opens in a new tab\)</span></a>#', $f_link ), 'Link: a button to the hosted Foster form, escaped, saying it opens a new tab' );
pm_apps_true( null === $f_link_config && false !== strpos( $f_link, 'data-pm-form' ), 'with no form code, and marked so the Widget script leaves it alone' );
pm_wp_save_settings( $base + array( 'applications' => '1', 'adoption_form_mode' => 'link' ) );
pm_apps_true( false !== strpos( pm_apps_form( array( 'type' => 'adoption' ) )[0], 'href="https://rescue.example.org/apply/"' ), 'Link: Adoption links its own form' );

// Whatever the mode, the form brings its stylesheet; printing nothing brings none.
foreach ( array( 'off' => true, 'link' => true, 'builtin' => true, 'module off' => false ) as $f_mode => $f_wants ) {
	pm_wp_save_settings( $base + array( 'applications' => 'module off' === $f_mode ? '0' : '1', 'foster_form_mode' => 'module off' === $f_mode ? 'off' : $f_mode, 'foster_form_url' => 'https://forms.example.test/foster' ) );
	$GLOBALS['pm_wp']['styles'] = array();
	pm_apps_form( array( 'type' => 'foster' ) );
	pm_apps_same( $f_wants, in_array( 'purrfect-match', $GLOBALS['pm_wp']['styles'], true ), 'stylesheet for a form that is: ' . $f_mode );
}

// Tokens: each type signs its own; Adoption's are unchanged.
pm_apps_same( '1700000000.' . wp_hash( 'pm_apply|1700000000', 'nonce' ), Purrfect_Match_Applications::issue_token( 1700000000 ), 'an Adoption token is signed as before' );
pm_apps_same( Purrfect_Match_Applications::issue_token( 1700000000 ), Purrfect_Match_Applications::issue_token( 1700000000, 'adoption' ), 'whether or not the type is named' );
pm_apps_true( Purrfect_Match_Applications::issue_token( 1700000000, 'foster' ) !== Purrfect_Match_Applications::issue_token( 1700000000 ), 'a Foster token differs' );
pm_wp_save_settings( $base + array( 'applications' => '1', 'adoption_form_mode' => 'builtin', 'foster_form_mode' => 'builtin' ) );
$t_apps = new Purrfect_Match_Applications();
$GLOBALS['pm_wp']['routes'] = array();
$t_apps->register_routes();
$t_foster = pm_apps_call( $token_route, 'GET', array( 'type' => 'foster' ) )->data['token'];
$t_adopt  = pm_apps_call( $token_route, 'GET', array() )->data['token'];
pm_apps_same( Purrfect_Match_Applications::issue_token( (int) strtok( $t_foster, '.' ), 'foster' ), $t_foster, 'the token route issues a Foster token for ?type=foster' );
pm_apps_same( Purrfect_Match_Applications::issue_token( (int) strtok( $t_adopt, '.' ) ), $t_adopt, 'and an Adoption token by default' );
pm_apps_same( Purrfect_Match_Applications::issue_token( (int) strtok( $t_adopt, '.' ) ), pm_apps_call( $token_route, 'GET', array( 'type' => 'volunteer' ) )->data['token'], 'and for an unknown type' );
pm_apps_reset_store();
$t_old = time() - 30;
pm_apps_same( 403, pm_apps_status( pm_apps_call( $route, 'POST', pm_apps_foster( array( 'token' => Purrfect_Match_Applications::issue_token( $t_old ) ) ) ) ), 'an Adoption token never sends a Foster form' );
pm_apps_reset_store();
pm_apps_same( 403, pm_apps_status( pm_apps_call( $route, 'POST', pm_apps_submission( 30, array( 'token' => Purrfect_Match_Applications::issue_token( $t_old, 'foster' ) ) ) ) ), 'nor a Foster token an Adoption one' );
pm_apps_reset_store();
pm_apps_same( 200, pm_apps_status( pm_apps_call( $route, 'POST', pm_apps_foster( array( 'token' => Purrfect_Match_Applications::issue_token( $t_old, 'foster' ) ) ) ) ), 'a Foster token sends a Foster form' );

// Retention and erase reach Foster applications too (Foster ticket 05).
pm_wp_save_settings( $base + array( 'applications' => '1', 'foster_form_mode' => 'builtin' ) );
$GLOBALS['pm_wp']['routes'] = array();
( new Purrfect_Match_Applications() )->register_routes();
pm_apps_reset_store();
$GLOBALS['pm_wp']['meta'] = array();
$r_seed = function ( $email, $status, $closed_days_ago ) use ( $route ) {
	$GLOBALS['pm_wp']['transients'] = array();
	pm_apps_call( $route, 'POST', pm_apps_foster( array( 'answers' => pm_apps_foster_answers( array( 'email' => $email ) ) ) ) );
	$id = max( array_keys( $GLOBALS['pm_wp']['posts'] ) );
	update_post_meta( $id, '_pm_status', $status );
	update_post_meta( $id, '_pm_status_log', array( array( 'status' => 'new', 'user' => 0, 'time' => time() - 400 * DAY_IN_SECONDS ), array( 'status' => $status, 'user' => 7, 'time' => time() - $closed_days_ago * DAY_IN_SECONDS ) ) );
	return $id;
};
$r_old  = $r_seed( 'old@example.test', 'declined', 200 );
$r_new  = $r_seed( 'new@example.test', 'approved', 10 );
$r_open = $r_seed( 'open@example.test', 'in_review', 300 );
pm_apps_same( 'foster', get_post_meta( $r_old, '_pm_type', true ), 'these are Foster applications' );
$r_privacy = new Purrfect_Match_Application_Privacy();
$r_privacy->run_retention();
pm_apps_same( array( $r_new, $r_open ), array_keys( $GLOBALS['pm_wp']['posts'] ), 'retention deletes a Foster application closed over 180 days ago, and keeps the rest' );
$r_erasers = $r_privacy->register_eraser( array() );
$r_eraser  = reset( $r_erasers );
$r_erased  = call_user_func( $r_eraser['callback'], 'NEW@example.test', 1 );
pm_apps_true( true === $r_erased['items_removed'], 'the eraser removes a Foster applicant\'s application by email' );
pm_apps_same( array( $r_open ), array_keys( $GLOBALS['pm_wp']['posts'] ), 'and only theirs' );

pm_report_end( 'APPLICATIONS VERIFICATION PASSED' );
