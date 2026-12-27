<?php
/**
 * Runs when the plugin is deleted from the WordPress admin.
 *
 * Removes the plugin's saved options (which hold the Pawlytics key), its
 * transients (the shared cache, pm_cache_*, the application rate limit,
 * pm_apply_*, and Pawlytics test results, pm_pawlytics_*), the "review
 * applications" capability, the retention, sync and Site numbers jobs, every
 * stored Application, every Pet post synced from Pawlytics (with its meta:
 * Success stories and staff picks included) and all Pawlytics sync state. No
 * custom tables are created. The readme warns that deleting the plugin
 * deletes Applications and Pet pages.
 *
 * @package PurrfectMatch
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Delete this plugin's data for the current site.
 *
 * @return void
 */
function purrfect_match_delete_site_data() {
	global $wpdb;

	delete_option( 'purrfect_match_options' );
	delete_option( 'purrfect_match_caps_granted' );
	delete_option( 'purrfect_match_pending_pets' ); // Purrfect_Match_Applications::PENDING_OPTION.
	wp_clear_scheduled_hook( 'purrfect_match_application_retention' );
	wp_clear_scheduled_hook( 'purrfect_match_pawlytics_sync' ); // Purrfect_Match_Pawlytics_Sync::CRON_HOOK.
	wp_clear_scheduled_hook( 'purrfect_match_site_numbers' ); // Purrfect_Match_Site_Numbers::CRON_HOOK (also its option).
	wp_clear_scheduled_hook( 'purrfect_match_earlier_adoptions' ); // Purrfect_Match_Pawlytics_Sync::EARLIER_HOOK (also its option).
	// Note: 'purrfect_match_pawlytics_sync' is both the cron hook above and the last-result option below.
	foreach ( array( 'purrfect_match_pawlytics_sync', 'purrfect_match_pawlytics_last_ok', 'purrfect_match_earlier_adoptions', 'purrfect_match_pawlytics_org', 'purrfect_match_pawlytics_org_error', 'purrfect_match_site_numbers', 'purrfect_match_site_numbers_error', 'purrfect_match_pawlytics_cursor', 'purrfect_match_pawlytics_retry_at', 'pm_pawlytics_sync_lock', 'purrfect_match_pet_rewrite', 'purrfect_match_died_pets' ) as $pm_option ) {
		delete_option( $pm_option ); // Sync results, organization copy, Site numbers, change cursor, retry time, lock, rewrite state, Pets that died.
	}

	// Every Application, trash included, with its meta (applicants' personal
	// data). Names match Purrfect_Match_Applications::POST_TYPE / all_statuses()
	// and Purrfect_Match_Application_Privacy::CRON_HOOK; the plugin isn't loaded here.
	do {
		$ids     = get_posts(
			array(
				'post_type'      => 'pm_application',
				'post_status'    => array( 'private', 'publish', 'draft', 'pending', 'future', 'trash', 'auto-draft' ),
				'fields'         => 'ids',
				'posts_per_page' => 100,
				'no_found_rows'  => true,
			)
		);
		$deleted = 0;
		foreach ( $ids as $id ) {
			if ( wp_delete_post( $id, true ) ) {
				$deleted++;
			}
		}
	} while ( $ids && $deleted ); // Stop if WordPress refuses every delete.

	// Every Pet post from Pawlytics, in any status, with its meta. The name
	// matches Purrfect_Match_Pets::POST_TYPE.
	do {
		$ids     = get_posts(
			array(
				'post_type'      => 'pm_pet',
				'post_status'    => array( 'publish', 'private', 'draft', 'pending', 'future', 'trash', 'auto-draft', 'inherit' ),
				'fields'         => 'ids',
				'posts_per_page' => 100,
				'no_found_rows'  => true,
			)
		);
		$deleted = 0;
		foreach ( $ids as $id ) {
			if ( wp_delete_post( $id, true ) ) {
				$deleted++;
			}
		}
	} while ( $ids && $deleted );

	delete_option( 'purrfect_match_deleted_pets' ); // Purrfect_Match_Pawlytics_Sync::DELETED_OPTION: after the Pets, whose deletion can add to it.
	delete_option( 'rewrite_rules' ); // WordPress rebuilds it without the Pet page addresses.

	foreach ( wp_roles()->role_objects as $role ) {
		$role->remove_cap( 'pm_review_applications' );
	}

	// Remove the shared-cache transients (value + timeout rows) created by the
	// REST cache. `_` is escaped so it is treated literally in the LIKE.
	foreach ( array( 'pm_cache_', 'pm_apply_', 'pm_pawlytics_' ) as $prefix ) {
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- WordPress has no way to delete transients by prefix.
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( '_transient_' . $prefix ) . '%',
				$wpdb->esc_like( '_transient_timeout_' . $prefix ) . '%'
			)
		);
	}
}

purrfect_match_delete_site_data();

// Multisite: clean up every site too.
if ( is_multisite() ) {
	$site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);

	foreach ( (array) $site_ids as $site_id ) {
		switch_to_blog( $site_id );
		purrfect_match_delete_site_data();
		restore_current_blog();
	}
}
