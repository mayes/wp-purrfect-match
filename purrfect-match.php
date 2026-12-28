<?php
/**
 * Plugin Name:       Purrfect Match
 * Plugin URI:        https://www.andrewmayes.com/
 * Description:       Display your shelter's adoptable pets from Petfinder in a beautiful, filterable grid — "Find your purr-fect match." Listings load live in the visitor's browser, so no API key is required.
 * Version:           1.10.0
 * Requires at least: 5.6
 * Requires PHP:      7.0
 * Author:            Andrew Mayes
 * Author URI:        https://www.andrewmayes.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       purrfect-match
 *
 * @package PurrfectMatch
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PURRFECT_MATCH_VERSION', '1.10.0' );
define( 'PURRFECT_MATCH_FILE', __FILE__ );
define( 'PURRFECT_MATCH_PATH', plugin_dir_path( __FILE__ ) );
define( 'PURRFECT_MATCH_URL', plugin_dir_url( __FILE__ ) );

require_once PURRFECT_MATCH_PATH . 'includes/class-settings.php';
require_once PURRFECT_MATCH_PATH . 'includes/class-rest.php';
require_once PURRFECT_MATCH_PATH . 'includes/class-questions.php';
require_once PURRFECT_MATCH_PATH . 'includes/class-application-types.php';
require_once PURRFECT_MATCH_PATH . 'includes/class-pets.php';
require_once PURRFECT_MATCH_PATH . 'includes/class-pawlytics.php';
require_once PURRFECT_MATCH_PATH . 'includes/class-pawlytics-sync.php';
require_once PURRFECT_MATCH_PATH . 'includes/class-pet-pages.php';
require_once PURRFECT_MATCH_PATH . 'includes/class-pet-outcomes.php';
require_once PURRFECT_MATCH_PATH . 'includes/class-pawlytics-org.php';
require_once PURRFECT_MATCH_PATH . 'includes/class-site-numbers.php';
require_once PURRFECT_MATCH_PATH . 'includes/class-success-stories.php';
require_once PURRFECT_MATCH_PATH . 'includes/class-applications.php';
require_once PURRFECT_MATCH_PATH . 'includes/class-application-admin.php';
require_once PURRFECT_MATCH_PATH . 'includes/class-application-emails.php';
require_once PURRFECT_MATCH_PATH . 'includes/class-application-privacy.php';
require_once PURRFECT_MATCH_PATH . 'includes/class-application-export.php';
require_once PURRFECT_MATCH_PATH . 'includes/class-purrfect-match.php';

/**
 * Boot the plugin.
 *
 * @return Purrfect_Match
 */
function purrfect_match() {
	return Purrfect_Match::instance();
}

purrfect_match();

// Deactivating stops the daily Application retention job and the Pawlytics
// sync; both reschedule themselves when the plugin is active again.
register_deactivation_hook(
	__FILE__,
	function () {
		wp_clear_scheduled_hook( Purrfect_Match_Application_Privacy::CRON_HOOK );
		wp_clear_scheduled_hook( Purrfect_Match_Pawlytics_Sync::CRON_HOOK );
		wp_clear_scheduled_hook( Purrfect_Match_Pawlytics_Sync::EARLIER_HOOK );
		wp_clear_scheduled_hook( Purrfect_Match_Site_Numbers::CRON_HOOK );
		// WordPress may rebuild its links while the plugin is off, without the Pet pages: rebuild them on the way back.
		delete_option( Purrfect_Match_Pawlytics_Sync::FLUSHED_OPTION );
	}
);
