<?php
/**
 * CLI checks for the Shared cache REST endpoint, driven through the callbacks
 * the route registers (read, write, permission), the way WordPress calls them.
 *
 * WordPress itself is not loaded: tools/wp-stubs.php stands in for it.
 * Covers the endpoint's own capability check; the REST nonce for cookie logins
 * is enforced by WordPress core before the endpoint runs.
 *
 * Usage: php tools/verify-shared-cache.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 2 );
}

require __DIR__ . '/report.php';
require __DIR__ . '/wp-stubs.php';

class PM_Test_Request {
	private $params;
	public function __construct( array $params ) {
		$this->params = $params;
	}
	public function get_param( $key ) {
		return array_key_exists( $key, $this->params ) ? $this->params[ $key ] : null;
	}
}

require dirname( __DIR__ ) . '/includes/class-settings.php';
require dirname( __DIR__ ) . '/includes/class-rest.php';
require dirname( __DIR__ ) . '/includes/class-application-types.php';
require dirname( __DIR__ ) . '/includes/class-questions.php'; // Settings saves read the default question set.

/* ---- helpers --------------------------------------------------------- */

function pm_cache_fail( $message ) {
	pm_report_failure( 'SHARED CACHE', $message );
}

function pm_cache_assert( $condition, $message ) {
	if ( ! $condition ) {
		pm_cache_fail( $message );
	}
}

function pm_cache_same( $expected, $actual, $message ) {
	if ( $expected !== $actual ) {
		pm_cache_fail( $message . "\n  expected: " . var_export( $expected, true ) . "\n  actual:   " . var_export( $actual, true ) );
	}
}

/** Save settings through the real sanitize callback, as the settings page does. */
function pm_cache_save_settings( array $submitted ) {
	$settings = new Purrfect_Match_Settings();
	$GLOBALS['pm_wp']['options'][ Purrfect_Match_Settings::OPTION ] = $settings->sanitize( $submitted );
}

/** Turn the Shared cache setting on or off (Cache lifetime 30 minutes). */
function pm_cache_set_shared( $on ) {
	pm_cache_save_settings(
		array(
			'server_cache'  => $on ? 1 : 0,
			'cache_minutes' => 30,
		)
	);
}

function pm_cache_reset( array $caps ) {
	$GLOBALS['pm_wp']['transients'] = array();
	$GLOBALS['pm_wp']['transient_expiry']     = array();
	$GLOBALS['pm_wp']['caps']       = $caps;
	pm_cache_set_shared( true );
}

/* ---- the seam: the registered route callbacks ------------------------ */

$endpoint = new Purrfect_Match_REST();
$endpoint->register_routes();
$route = $GLOBALS['pm_wp']['routes'][ Purrfect_Match_REST::NS . '/pets' ];
pm_cache_assert( is_array( $route ) && 2 === count( $route ), 'the pets route must register a read and a write handler' );
$read  = null;
$write = null;
foreach ( $route as $handler ) {
	if ( 'GET' === $handler['methods'] ) {
		$read = $handler;
	} elseif ( 'POST' === $handler['methods'] ) {
		$write = $handler;
	}
}
pm_cache_assert( $read && $write, 'the pets route must register GET and POST' );

function pm_cache_allowed( $handler ) {
	return (bool) call_user_func( $handler['permission_callback'] );
}

function pm_cache_put( $write, $key, $cats ) {
	return call_user_func( $write['callback'], new PM_Test_Request( array( 'key' => $key, 'cats' => $cats ) ) );
}

function pm_cache_get( $read, $key ) {
	// WordPress applies the route's declared sanitize_callback before the handler.
	$key      = call_user_func( $read['args']['key']['sanitize_callback'], $key );
	$response = call_user_func( $read['callback'], new PM_Test_Request( array( 'key' => $key ) ) );
	pm_cache_assert( $response instanceof WP_REST_Response && 200 === $response->status, 'reads must answer 200' );
	return $response->data;
}

$key = 'pmcache:v2:https://psl.petfinder.com/graphql|...|XY1234|cat|adoptable|default|0|rich';

/* Permission: only Refreshers (page editors) write; anyone reads. */
pm_cache_reset( array() );
pm_cache_assert( ! pm_cache_allowed( $write ), 'anonymous visitors must not write the Shared cache' );
pm_cache_assert( pm_cache_allowed( $read ), 'anonymous visitors must be able to read the Shared cache' );
pm_cache_reset( array( 'edit_posts' ) );
pm_cache_assert( ! pm_cache_allowed( $write ), 'authors/contributors (edit_posts only) must not write the Shared cache' );
pm_cache_reset( array( 'edit_posts', 'edit_pages' ) );
pm_cache_assert( pm_cache_allowed( $write ), 'Refreshers (edit_pages) must be able to write the Shared cache' );

/* Missing entry reads back as "no data". */
pm_cache_same( array( 'cats' => null ), pm_cache_get( $read, $key ), 'a missing entry must read back as no data' );
pm_cache_same( array( 'cats' => null ), pm_cache_get( $read, '' ), 'an empty key must read back as no data' );

/* Malformed writes are rejected and store nothing. */
foreach ( array( array( '', array() ), array( $key, 'not a list' ), array( $key, null ) ) as $bad ) {
	$result = pm_cache_put( $write, $bad[0], $bad[1] );
	pm_cache_assert( $result instanceof WP_Error && 400 === $result->data['status'], 'a malformed write must be rejected with 400' );
}
pm_cache_same( array(), $GLOBALS['pm_wp']['transients'], 'a rejected write must store nothing' );

/* Round trip: plain text survives exactly; unsafe parts are removed. */
$pets = array(
	array(
		'id'      => 'pet-1',
		'name'    => 'Luna <3',
		'breed'   => 'Tabby & friends',
		'size'    => 'Small',
		'age'     => 'Young',
		'bio'     => "She loves cuddles <3\r\n\r\n\r\n  and a < b > c naps.",
		'city'    => 'Springfield',
		'state'   => 'FL',
		'photo'   => 'https://images.example.test/pet-1.jpg',
		'url'     => 'https://www.petfinder.com/cat/pet-1/details',
		'extra'   => 'must be dropped',
	),
	array(
		'id'    => "pet-2\x00\x07",
		'name'  => "Bad\xC3\x28bytes",
		'breed' => "Mid\x01dle",
		'city'  => "Saint\tPete\nFL",
		'photo' => 'javascript:alert(1)',
		'url'   => 'data:text/html,hi',
	),
	'not a pet',
);
$result = pm_cache_put( $write, $key, $pets );
pm_cache_assert( $result instanceof WP_REST_Response && 200 === $result->status, 'a valid write must succeed' );
$stored = pm_cache_get( $read, $key );
pm_cache_assert( is_array( $stored['cats'] ), 'a written entry must read back' );
pm_cache_same( 2, count( $stored['cats'] ), 'non-Pet entries must be skipped' );
pm_cache_same(
	array(
		'id'    => 'pet-1',
		'name'  => 'Luna <3',
		'breed' => 'Tabby & friends',
		'size'  => 'Small',
		'age'   => 'Young',
		'bio'   => "She loves cuddles <3\n\nand a < b > c naps.",
		'city'  => 'Springfield',
		'state' => 'FL',
		'photo' => 'https://images.example.test/pet-1.jpg',
		'url'   => 'https://www.petfinder.com/cat/pet-1/details',
	),
	$stored['cats'][0],
	'a Pet must round-trip as plain text with only the rendered fields'
);
pm_cache_same( 'pet-2', $stored['cats'][1]['id'], 'control characters must be removed' );
pm_cache_same( '', $stored['cats'][1]['name'], 'invalid UTF-8 must be dropped' );
pm_cache_same( 'Mid dle', $stored['cats'][1]['breed'], 'a control character inside a value must become a space' );
pm_cache_same( 'Saint Pete FL', $stored['cats'][1]['city'], 'tabs and line breaks in a one-line field must become single spaces' );
pm_cache_same( '', $stored['cats'][1]['photo'], 'a non-http(s) photo link must not be stored' );
pm_cache_same( '', $stored['cats'][1]['url'], 'a non-http(s) profile link must not be stored' );
pm_cache_same( '', $stored['cats'][1]['bio'], 'missing fields must be stored as empty text' );

/* Length caps (characters, not bytes). */
$long = array(
	'id'    => str_repeat( 'i', 150 ),
	'name'  => str_repeat( 'é', 250 ),
	'bio'   => str_repeat( 'ü', 700 ),
	'state' => str_repeat( 's', 150 ),
);
pm_cache_put( $write, $key, array( $long ) );
$capped = pm_cache_get( $read, $key );
pm_cache_same( 100, mb_strlen( $capped['cats'][0]['id'] ), 'the id must be capped at 100 characters' );
pm_cache_same( 200, mb_strlen( $capped['cats'][0]['name'] ), 'the name must be capped at 200 characters' );
pm_cache_same( 600, mb_strlen( $capped['cats'][0]['bio'] ), 'the Story must be capped at 600 characters' );
pm_cache_same( 100, mb_strlen( $capped['cats'][0]['state'] ), 'the state must be capped at 100 characters' );

/* At most 1000 Pets per entry; lifetime follows the Cache lifetime setting. */
pm_cache_put( $write, $key, array_fill( 0, 1005, array( 'id' => 'x' ) ) );
pm_cache_same( 1000, count( pm_cache_get( $read, $key )['cats'] ), 'an entry must hold at most 1000 Pets' );
pm_cache_same( array( 30 * 60 ), array_values( $GLOBALS['pm_wp']['transient_expiry'] ), 'the entry must live for the Cache lifetime setting' );

/* Different keys are stored separately. */
pm_cache_put( $write, $key . '|other', array( array( 'id' => 'other' ) ) );
pm_cache_same( 'x', pm_cache_get( $read, $key )['cats'][0]['id'], 'writing one key must not overwrite another' );
pm_cache_same( 'other', pm_cache_get( $read, $key . '|other' )['cats'][0]['id'], 'each key must read back its own entry' );

/* Turning the Shared cache setting off stops the endpoint storing and serving. */
pm_cache_reset( array( 'edit_posts', 'edit_pages' ) );
pm_cache_put( $write, $key, array( array( 'id' => 'before-off' ) ) );
pm_cache_set_shared( false );
pm_cache_assert( ! pm_cache_allowed( $write ), 'with the Shared cache off, even Refreshers must not write it' );
pm_cache_same( array( 'cats' => null ), pm_cache_get( $read, $key ), 'with the Shared cache off, reads must return no data' );
pm_cache_set_shared( true );
pm_cache_assert( pm_cache_allowed( $write ), 'turning the Shared cache back on must restore Refresher writes' );

pm_report_end( 'SHARED CACHE VERIFICATION PASSED' );
