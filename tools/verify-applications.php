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

// Built-in isn't offered until the built-in form exists (ticket 04).
foreach ( array( 'builtin' => 'link', 'off' => 'off', 'link' => 'link', 'BUILTIN' => 'link', 'delete' => 'link', '' => 'link' ) as $submitted => $expected ) {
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

echo "APPLICATIONS VERIFICATION PASSED\n";
