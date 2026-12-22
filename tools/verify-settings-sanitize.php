<?php
/**
 * CLI checks for the settings save path: the sanitize callback WordPress calls
 * with the submitted Settings → Purrfect Match form.
 *
 * WordPress itself is not loaded: the few functions the callback uses are
 * stubbed below with minimal stand-ins. Expected values are worked examples.
 *
 * Usage: php tools/verify-settings-sanitize.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 2 );
}

define( 'ABSPATH', __DIR__ . DIRECTORY_SEPARATOR );

/* ---- WordPress stand-ins -------------------------------------------- */

function __( $text ) {
	return $text;
}
function sanitize_title( $t ) { return trim( (string) preg_replace( '/[^a-z0-9]+/', '-', strtolower( strip_tags( (string) $t ) ) ), '-' ); }
function absint( $value ) {
	return abs( (int) $value );
}
function sanitize_text_field( $value ) {
	return trim( preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( (string) $value ) ) );
}
function add_settings_error() {} // Notices aren't asserted here.
function get_option( $name, $default = false ) { // Nothing saved yet: sanitize keeps no earlier values.
	return $default;
}
function esc_url_raw( $url ) {
	$url = trim( (string) $url );
	return preg_match( '#^https?://#i', $url ) ? $url : '';
}
function trailingslashit( $value ) {
	return rtrim( $value, '/\\' ) . '/';
}

require dirname( __DIR__ ) . '/includes/class-settings.php';
require dirname( __DIR__ ) . '/includes/class-questions.php'; // Saving question wording reads the default question set.
require dirname( __DIR__ ) . '/includes/class-rest.php';      // …and cleans it with the shared plain-text cleaner.

/* ---- helpers --------------------------------------------------------- */

function pm_settings_fail( $message ) {
	fwrite( STDERR, 'SETTINGS SANITIZE FAILURE: ' . $message . "\n" );
	exit( 1 );
}

function pm_settings_same( $expected, $actual, $message ) {
	if ( $expected !== $actual ) {
		pm_settings_fail( $message . "\n  expected: " . var_export( $expected, true ) . "\n  actual:   " . var_export( $actual, true ) );
	}
}

/** Save a submitted form (normally an array) through the real callback. */
function pm_settings_save( $submitted ) {
	$settings = new Purrfect_Match_Settings();
	return $settings->sanitize( $submitted );
}

/* ---- Organization Display IDs / UUIDs -------------------------------- */

pm_settings_same( 'XY1234, 12345678-1234-4123-8123-123456789abc', pm_settings_save( array( 'organization' => " XY1234 ,, 12345678-1234-4123-8123-123456789abc , " ) )['organization'], 'an Organization list must be trimmed and blanks dropped' );
pm_settings_same( 'XY1234, NY45', pm_settings_save( array( 'organization' => 'XY 1234!, #NY45.' ) )['organization'], 'stray characters must be stripped from Display IDs' );
pm_settings_same( '', pm_settings_save( array( 'organization' => ' , ; ' ) )['organization'], 'a list with no usable IDs must save as empty' );

/* ---- Animal type and adoption status --------------------------------- */

pm_settings_same( 'dog', pm_settings_save( array( 'type' => 'dog' ) )['type'], 'a known Animal type must be kept' );
pm_settings_same( 'cat', pm_settings_save( array( 'type' => 'dragon' ) )['type'], 'an unknown Animal type must fall back to cat' );
pm_settings_same( 'adopted', pm_settings_save( array( 'status' => 'adopted' ) )['status'], 'a known status must be kept' );
pm_settings_same( 'adoptable', pm_settings_save( array( 'status' => 'sold' ) )['status'], 'an unknown status must fall back to adoptable' );

/* ---- Numbers: clamped to their ranges --------------------------------- */

// field => array( submitted value => saved value ).
$numbers = array(
	'limit'         => array(
		'0'    => 0,
		'24'   => 24,
		'5000' => 1000,
		'-5'   => 5,
		'abc'  => 0,
	),
	'per_page'      => array(
		'0'   => 0,
		'24'  => 24,
		'250' => 100,
	),
	'columns'       => array(
		'1' => 2,
		'3' => 3,
		'9' => 4,
		''  => 2,
	),
	'cache_minutes' => array(
		'0'     => 1,
		'120'   => 120,
		'99999' => 1440,
	),
);
foreach ( $numbers as $field => $cases ) {
	foreach ( $cases as $submitted => $saved ) {
		$submitted = (string) $submitted;
		pm_settings_same( $saved, pm_settings_save( array( $field => $submitted ) )[ $field ], $field . ' "' . $submitted . '" must save as ' . $saved );
	}
}

/* ---- Checkboxes: present and truthy => 1, otherwise 0 ------------------ */

$boxes = array( 'hide_breed', 'show_bios', 'show_location', 'show_badge', 'show_credit', 'seo', 'server_cache' );
$on    = pm_settings_save( array_fill_keys( $boxes, '1' ) );
$off   = pm_settings_save( array() );
foreach ( $boxes as $box ) {
	pm_settings_same( 1, $on[ $box ], $box . ' must save as 1 when ticked' );
	pm_settings_same( 0, $off[ $box ], $box . ' must save as 0 when unticked (absent from the form)' );
}

/* ---- Brand color ----------------------------------------------------- */

pm_settings_same( '#1A2b3C', pm_settings_save( array( 'brand' => '#1A2b3C' ) )['brand'], 'a valid six-digit Brand color must be kept' );
foreach ( array( 'red', '#fff', '1a2b3c', '#12345g', '' ) as $bad ) {
	pm_settings_same( '#e93396', pm_settings_save( array( 'brand' => $bad ) )['brand'], 'an invalid Brand color "' . $bad . '" must fall back to #e93396' );
}

/* ---- Copy: defaults when absent ---------------------------------------- */
// How text is cleaned is WordPress's sanitize_text_field (stubbed here), so
// only the callback's own rule is checked: absent copy saves the default.

pm_settings_same( 'Find your purr-fect match', $off['title'], 'a missing heading must save the default' );
pm_settings_same( 'Adoptable Pets', $off['eyebrow'], 'a missing eyebrow must save the default' );
pm_settings_same( 'Filter by breed, size, and age.', $off['subtitle'], 'a missing subheading must save the default' );

/* ---- URLs: kept when valid; empty endpoints reset to Petfinder ---------- */
// Which links are unsafe is WordPress's esc_url_raw (stubbed here), so only
// the callback's own rules are checked.

$urls = pm_settings_save(
	array(
		'org_website'       => 'https://rescue.example.org',
		'adoptapet_url'     => 'https://www.adoptapet.com/shelter/1',
		'api_base'          => '',
		's3_url'            => 'https://cdn.example.test/photos',
		'petfinder_url'     => '   ',
	)
);
pm_settings_same( 'https://rescue.example.org', $urls['org_website'], 'a valid website must be kept' );
pm_settings_same( 'https://www.adoptapet.com/shelter/1', $urls['adoptapet_url'], 'a valid Adopt-a-Pet Fallback link must be kept' );
pm_settings_same( '', $urls['adoption_form_url'], 'an absent Adoption form URL must save as empty (no default)' );
pm_settings_same( 'https://psl.petfinder.com/graphql', $urls['api_base'], 'an empty GraphQL endpoint must reset to Petfinder' );
pm_settings_same( 'https://cdn.example.test/photos/', $urls['s3_url'], 'the photo CDN URL must end with a slash' );
pm_settings_same( 'https://www.petfinder.com/', $urls['petfinder_url'], 'a blank Petfinder base URL must reset to Petfinder' );
pm_settings_same( 'https://dbw3zep4prcju.cloudfront.net/', pm_settings_save( array( 's3_url' => '' ) )['s3_url'], 'an empty photo CDN URL must reset to Petfinder (not save as "/")' );

/* ---- Listing page (a page id) ------------------------------------------ */

foreach ( array( '42' => 42, '' => 0, '0' => 0, 'abc' => 0 ) as $raw => $saved ) {
	pm_settings_same( $saved, pm_settings_save( array( 'listing_page' => (string) $raw ) )['listing_page'], 'Listing page "' . $raw . '" must save as ' . $saved );
}
pm_settings_same( 0, pm_settings_save( array( 'listing_page' => array( 42 ) ) )['listing_page'], 'a non-text Listing page must save as none' );
pm_settings_same( 0, $off['listing_page'], 'no Listing page by default' );

/* ---- Garbage in: a non-array submission saves the defaults ------------- */

pm_settings_same( $off, pm_settings_save( 'not an array' ), 'a non-array submission must save the same as an empty form' );

echo "SETTINGS SANITIZE VERIFICATION PASSED\n";
