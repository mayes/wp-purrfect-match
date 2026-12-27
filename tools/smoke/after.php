<?php
/**
 * Smoke test, step 4 (wp eval-file, after the browser): what the browser's
 * Application left behind.
 */

$apps = get_posts( array( 'post_type' => 'pm_application', 'post_status' => 'private', 'numberposts' => -1 ) );
$mail = (array) get_option( 'pm_smoke_mail', array() );
$pets = $apps ? (array) get_post_meta( $apps[0]->ID, '_pm_pets', true ) : array();
if ( 1 !== count( $apps ) || 2 !== count( $pets ) || ! $mail ) {
	echo 'FAIL  one Application for two Pets, and an email about it. Got ' . count( $apps ) . ' Application(s), ' . count( $pets ) . ' Pet(s), ' . count( $mail ) . " email(s)\n";
	exit( 1 );
}
echo "ok    the browser's Application is stored once, with both Pets, and announced by email\n";
