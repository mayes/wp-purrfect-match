<?php
/**
 * Smoke test, step 2 (wp eval-file, a new request): the plugin against real
 * WordPress and a real database. Covers what the verifiers' stand-ins can't:
 * SQL, WP_Query, caching, the lock, and WordPress's own filters.
 */

// wp eval-file runs this inside a function, so shared state is named as global.
$GLOBALS['pm_failures'] = array();
function pm_smoke( $expected, $actual, $what ) {
	$ok = $expected === $actual;
	echo ( $ok ? 'ok    ' : 'FAIL  ' ) . $what . "\n";
	if ( ! $ok ) {
		echo '      expected ' . var_export( $expected, true ) . "\n      got      " . var_export( $actual, true ) . "\n";
		$GLOBALS['pm_failures'][] = $what;
	}
}
function pm_smoke_lock( $value ) {
	global $wpdb;
	$wpdb->replace( $wpdb->options, array( 'option_name' => Purrfect_Match_Pawlytics_Sync::LOCK, 'option_value' => $value, 'autoload' => 'no' ) );
}
function pm_smoke_lock_held() {
	global $wpdb;
	return $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", Purrfect_Match_Pawlytics_Sync::LOCK ) );
}
function pm_smoke_page( $path ) {
	// The one real request made: to this site itself.
	return (string) shell_exec( 'curl -sS --max-time 20 ' . escapeshellarg( home_url( $path ) ) );
}

global $wpdb;

// The sync and its lock.
$run = Purrfect_Match_Pawlytics_Sync::run();
pm_smoke( array( true, 150 ), array( $run['ok'], $run['created'] ?? null ), 'a sync reads two pages and creates 150 Pets' );
pm_smoke( null, pm_smoke_lock_held(), 'and lets go of its lock' );
pm_smoke_lock( time() . ':someone-else' );
pm_smoke( 'busy', Purrfect_Match_Pawlytics_Sync::run()['code'], 'a held lock keeps a second sync out' );
pm_smoke_lock( ( time() - 700 ) . ':crashed' );
pm_smoke( true, Purrfect_Match_Pawlytics_Sync::run()['ok'], 'a crashed run\'s lock is taken over' );
pm_smoke( null, pm_smoke_lock_held(), 'and released' );

// The list: every kind, few queries, short stories.
wp_cache_flush();
$before = $wpdb->num_queries;
$cards  = Purrfect_Match_Pet_Pages::cards( 'any' );
$used   = $wpdb->num_queries - $before;
pm_smoke( 150, count( $cards ), 'Any lists every Pet' );
pm_smoke( true, $used <= 10, "150 Cards take a handful of queries ($used)" );
pm_smoke( 1, count( Purrfect_Match_Pet_Pages::cards( 'small-furry' ) ), 'a guinea pig is Small & furry' );
pm_smoke( true, max( array_map( 'mb_strlen', array_column( $cards, 'bio' ) ) ) <= 601, 'Cards carry the start of a long Story' );

// Adoptions: the gallery's own query and order.
update_option( 'pm_smoke_adopted', 6 );
$run = Purrfect_Match_Pawlytics_Sync::run();
pm_smoke( array( true, 144 ), array( $run['ok'], count( Purrfect_Match_Pet_Pages::cards( 'any' ) ) ), 'six adopted Pets leave the list' );
pm_smoke( array( 'Smoke Pet 6', 'Smoke Pet 5', 'Smoke Pet 4' ), array_column( Purrfect_Match_Success_Stories::entries( 'adopted', 3 ), 'name' ), 'the gallery shows the latest adoptions first' );
$pets = get_posts( array( 'post_type' => 'pm_pet', 'title' => 'Smoke Pet 6', 'numberposts' => 1 ) );
wp_update_post( array( 'ID' => $pets[0]->ID, 'post_password' => 'secret' ) );
Purrfect_Match_Success_Stories::flush();
pm_smoke( array( 'Smoke Pet 5', 'Smoke Pet 4', 'Smoke Pet 3' ), array_column( Purrfect_Match_Success_Stories::entries( 'adopted', 3 ), 'name' ), 'and leaves out one behind a password' );
pm_smoke( 'ok', Purrfect_Match_Site_Numbers::refresh(), 'the Site numbers are counted' );
pm_smoke( array( 6, 144 ), array( Purrfect_Match_Site_Numbers::figure( 'adopted', '2026' ), Purrfect_Match_Site_Numbers::figure( 'available' ) ), 'and are right' );

// A second identical sync, with nobody logged in, writes nothing.
wp_set_current_user( 0 );
kses_init();
$run = Purrfect_Match_Pawlytics_Sync::run();
$run = Purrfect_Match_Pawlytics_Sync::run();
pm_smoke( array( 0, 0 ), array( $run['created'] ?? null, $run['updated'] ?? null ), 'syncing the same Pets again changes nothing' );

// Pet pages as visitors get them.
$by_name = function ( $name ) {
	$found = get_posts( array( 'post_type' => 'pm_pet', 'title' => $name, 'numberposts' => 1 ) );
	return $found ? $found[0] : null;
};
$path = function ( $post ) {
	return (string) wp_parse_url( get_permalink( $post ), PHP_URL_PATH );
};
$page = pm_smoke_page( $path( $by_name( 'Smoke Pet 11' ) ) );
pm_smoke( array( true, false ), array( false !== strpos( $page, '[pm_smoke_shortcode]' ) || false !== strpos( $page, '&#91;pm_smoke_shortcode&#93;' ), false !== strpos( $page, 'SHORTCODE-RAN' ) ), 'a shortcode in a Story shows as text and never runs' );
pm_smoke( true, false !== strpos( $page, 'pm-pet-panel' ) && false !== strpos( $page, 'og:image' ) && false !== strpos( $page, 'application/ld+json' ), 'a Pet page has its details, share picture and structured data' );
$old = $by_name( 'Smoke Pet 1' ); // Adopted, so never synced again: as an earlier version saved it.
$wpdb->update( $wpdb->posts, array( 'post_content' => 'Old [pm_smoke_shortcode] story' ), array( 'ID' => $old->ID ) );
clean_post_cache( $old->ID );
update_post_meta( $old->ID, '_pm_pl_content_hash', md5( 'Old [pm_smoke_shortcode] story' ) );
$page = pm_smoke_page( $path( $old ) );
pm_smoke( array( true, false ), array( false !== strpos( $page, 'Old ' ), false !== strpos( $page, 'SHORTCODE-RAN' ) ), 'nor in a Story saved by an earlier version' );
pm_smoke( false, strpos( pm_smoke_page( $path( $by_name( 'Smoke Pet 13' ) ) ), 'javascript:' ), 'an unsafe photo address never reaches a Pet page' );
$locked = $by_name( 'Smoke Pet 20' );
wp_update_post( array( 'ID' => $locked->ID, 'post_password' => 'secret' ) );
$page = pm_smoke_page( $path( $locked ) );
pm_smoke( array( true, false, false ), array( false !== strpos( $page, 'post_password' ), false !== strpos( $page, 'pm-pet-panel' ), false !== strpos( $page, 'Loves sunny windows' ) ), 'behind a password there is only the password form' );
$list = pm_smoke_page( '/adopt/' );
pm_smoke( array( true, false ), array( false !== strpos( $list, 'Smoke Pet 21' ), false !== strpos( $list, 'Smoke Pet 20&quot;' ) ), 'and the list leaves that Pet out' );
pm_smoke( 3, substr_count( pm_smoke_page( '/adopted/' ), 'pm-adopted-link' ), 'the Adopted gallery page shows three' );

echo $GLOBALS['pm_failures'] ? count( $GLOBALS['pm_failures'] ) . " SMOKE TEST FAILURE(S)\n" : "WORDPRESS SMOKE TEST PASSED\n";
exit( $GLOBALS['pm_failures'] ? 1 : 0 );
