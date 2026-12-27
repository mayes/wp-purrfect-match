<?php
/**
 * Smoke test, step 1 (wp eval-file, plugin active): settings and pages.
 */

$listing  = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Pets for adoption', 'post_name' => 'adopt', 'post_content' => '[purrfect_match per_page="12"]' ) );
$settings = new Purrfect_Match_Settings();
update_option(
	Purrfect_Match_Settings::OPTION,
	$settings->sanitize(
		array_merge(
			Purrfect_Match_Settings::defaults(),
			array(
				'listing_source'     => 'pawlytics',
				'pawlytics_key'      => 'smoke-test-key',
				'type'               => 'any',
				'applications'       => 1,
				'adoption_form_mode' => 'builtin',
				'foster_form_mode'   => 'builtin',
				'listing_page'       => $listing,
			)
		)
	)
);
wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Happy tails', 'post_name' => 'adopted', 'post_content' => '[purrfect_match_adopted limit="3"]' ) );
echo "Smoke test site ready\n";
