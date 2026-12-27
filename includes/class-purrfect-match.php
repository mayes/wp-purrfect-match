<?php
/**
 * Core plugin: assets, shortcode, and the runtime config passed to the browser.
 *
 * @package PurrfectMatch
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Main plugin controller (singleton).
 */
class Purrfect_Match {

	/**
	 * Singleton instance.
	 *
	 * @var Purrfect_Match|null
	 */
	protected static $instance = null;

	/**
	 * Settings handler.
	 *
	 * @var Purrfect_Match_Settings
	 */
	public $settings;

	/**
	 * REST controller (shared cache).
	 *
	 * @var Purrfect_Match_REST
	 */
	public $rest;

	/**
	 * The Pawlytics connection (key and Test connection).
	 *
	 * @var Purrfect_Match_Pawlytics
	 */
	public $pawlytics;

	/**
	 * The Pawlytics sync and the Pet post type.
	 *
	 * @var Purrfect_Match_Pawlytics_Sync
	 */
	public $pawlytics_sync;

	/**
	 * Pet pages: the Pawlytics Widget data and the details panel.
	 *
	 * @var Purrfect_Match_Pet_Pages
	 */
	public $pet_pages;

	/**
	 * Pet outcomes: the staff "Needs a decision" list.
	 *
	 * @var Purrfect_Match_Pet_Outcomes
	 */
	public $pet_outcomes;

	/**
	 * Organization details from Pawlytics ([purrfect_match_org]).
	 *
	 * @var Purrfect_Match_Pawlytics_Org
	 */
	public $pawlytics_org;

	/**
	 * Site numbers ([purrfect_match_stat]).
	 *
	 * @var Purrfect_Match_Site_Numbers
	 */
	public $site_numbers;

	/**
	 * Success stories and the Adopted gallery.
	 *
	 * @var Purrfect_Match_Success_Stories
	 */
	public $success_stories;

	/**
	 * Built-in Applications (module on only).
	 *
	 * @var Purrfect_Match_Applications
	 */
	public $applications;

	/**
	 * Staff review screens for Applications (module on only).
	 *
	 * @var Purrfect_Match_Application_Admin
	 */
	public $application_admin;

	/**
	 * Retention, export, erase and policy text for Applications.
	 *
	 * @var Purrfect_Match_Application_Privacy
	 */
	public $application_privacy;

	/**
	 * CSV export of Applications (module on only).
	 *
	 * @var Purrfect_Match_Application_Export
	 */
	public $application_export;

	/**
	 * Counter to give each widget instance a unique id.
	 *
	 * @var int
	 */
	protected $instance_count = 0;

	/**
	 * Whether the page-level structured data has been emitted yet.
	 *
	 * @var bool
	 */
	protected $schema_emitted = false;

	/**
	 * Get the singleton.
	 *
	 * @return Purrfect_Match
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
			self::$instance->boot();
		}

		return self::$instance;
	}

	/**
	 * Wire up hooks.
	 *
	 * @return void
	 */
	protected function boot() {
		$this->settings = new Purrfect_Match_Settings();
		$this->settings->hooks();

		$this->rest = new Purrfect_Match_REST();
		$this->rest->hooks();

		$this->pawlytics = new Purrfect_Match_Pawlytics();
		$this->pawlytics->hooks();
		$this->pawlytics_sync = new Purrfect_Match_Pawlytics_Sync();
		$this->pawlytics_sync->hooks();
		$this->pet_pages = new Purrfect_Match_Pet_Pages();
		$this->pet_pages->hooks();
		$this->pet_outcomes = new Purrfect_Match_Pet_Outcomes();
		$this->pet_outcomes->hooks();
		$this->pawlytics_org = new Purrfect_Match_Pawlytics_Org();
		$this->pawlytics_org->hooks();
		$this->site_numbers = new Purrfect_Match_Site_Numbers();
		$this->site_numbers->hooks();
		$this->success_stories = new Purrfect_Match_Success_Stories();
		$this->success_stories->hooks();

		$this->applications = new Purrfect_Match_Applications();
		$this->applications->hooks();

		$this->application_admin = new Purrfect_Match_Application_Admin();
		$this->application_admin->hooks();

		$this->application_privacy = new Purrfect_Match_Application_Privacy();
		$this->application_privacy->hooks();

		$this->application_export = new Purrfect_Match_Application_Export();
		$this->application_export->hooks();

		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );
		add_action( 'wp_footer', array( $this, 'print_late_styles' ), 1 );
		add_action( 'admin_enqueue_scripts', array( $this, 'admin_assets' ) );
		add_shortcode( 'purrfect_match', array( $this, 'render_shortcode' ) );
		add_shortcode( 'purrfect_match_form', array( $this, 'render_form_shortcode' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( PURRFECT_MATCH_FILE ), array( $this, 'action_links' ) );
		add_action( 'admin_notices', array( $this, 'maybe_setup_notice' ) );
	}

	/**
	 * Enqueue admin assets, only on the plugin's settings screen.
	 *
	 * @param string $hook Current admin page hook suffix.
	 * @return void
	 */
	public function admin_assets( $hook ) {
		// Settings screen.
		if ( 'settings_page_' . Purrfect_Match_Settings::PAGE === $hook ) {
			wp_enqueue_style(
				'purrfect-match-admin',
				PURRFECT_MATCH_URL . 'assets/css/admin.css',
				array(),
				PURRFECT_MATCH_VERSION
			);
			wp_enqueue_script(
				'purrfect-match-admin',
				PURRFECT_MATCH_URL . 'assets/js/admin.js',
				array(),
				PURRFECT_MATCH_VERSION,
				true
			);
			wp_localize_script(
				'purrfect-match-admin',
				'PM_ADMIN',
				array(
					'copied'       => __( 'Copied!', 'purrfect-match' ),
					'copyFailed'   => __( 'Copy failed', 'purrfect-match' ),
					'previewOrg'   => __( 'Your rescue', 'purrfect-match' ),
					// Same foreground candidates the widget uses, so the live
					// preview picks the color visitors will actually see.
					'onBrand'      => Purrfect_Match_Settings::ON_BRAND_CANDIDATES,
				)
			);
			return;
		}

		// Petfinder Explorer tool screen.
		if ( 'tools_page_' . Purrfect_Match_Settings::PAGE . '-explorer' === $hook ) {
			$options = Purrfect_Match_Settings::get_options();
			$orgs    = Purrfect_Match_Settings::parse_organizations( $options['organization'] );

			wp_enqueue_style(
				'purrfect-match-explorer',
				PURRFECT_MATCH_URL . 'assets/css/explorer.css',
				array(),
				PURRFECT_MATCH_VERSION
			);
			wp_enqueue_script(
				'purrfect-match-explorer',
				PURRFECT_MATCH_URL . 'assets/js/explorer.js',
				array(),
				PURRFECT_MATCH_VERSION,
				true
			);
			wp_localize_script(
				'purrfect-match-explorer',
				'PM_EXPLORER',
				array(
					'org'     => $orgs ? $orgs[0] : '',
					'type'    => $options['type'],
					'apiBase' => $options['api_base'],
				)
			);
		}
	}

	/**
	 * Show a setup nudge in wp-admin until the Listing source is set up. It is not
	 * dismissible on purpose: the widget shows nothing until this is done.
	 *
	 * @return void
	 */
	public function maybe_setup_notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// Don't nag on the plugin's own settings screen.
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && 'settings_page_' . Purrfect_Match_Settings::PAGE === $screen->id ) {
			return;
		}

		if ( Purrfect_Match_Settings::is_configured() ) {
			return;
		}

		$url = admin_url( 'options-general.php?page=' . Purrfect_Match_Settings::PAGE );
		echo '<div class="notice notice-info"><p>';
		printf(
			esc_html(
				Purrfect_Match_Pawlytics_Sync::source_is_pawlytics()
					/* translators: %s: settings page link. */
					? __( 'Purrfect Match is almost ready — add your Pawlytics API key in %s to start showing adoptable pets.', 'purrfect-match' )
					/* translators: %s: settings page link. */
					: __( 'Purrfect Match is almost ready — add your Petfinder organization ID in %s to start showing adoptable pets.', 'purrfect-match' )
			),
			'<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings → Purrfect Match', 'purrfect-match' ) . '</a>'
		);
		echo '</p></div>';
	}

	/**
	 * Register public assets and enqueue styles early when the current query
	 * contains the shortcode.
	 *
	 * @return void
	 */
	public function register_assets() {
		wp_register_style(
			'purrfect-match',
			PURRFECT_MATCH_URL . 'assets/css/purrfect-match.css',
			array(),
			PURRFECT_MATCH_VERSION
		);

		wp_register_script(
			'purrfect-match',
			PURRFECT_MATCH_URL . 'assets/js/purrfect-match.js',
			array(),
			PURRFECT_MATCH_VERSION,
			true
		);

		// A Pet page always prints this plugin's markup.
		if ( is_singular( Purrfect_Match_Pets::POST_TYPE ) ) {
			wp_enqueue_style( 'purrfect-match' );
			return;
		}

		// Most shortcodes render after wp_head(). Detect them from the queried
		// posts so the stylesheet can still be printed in the document head,
		// without charging every front-end request for widget CSS.
		$tags = array( 'purrfect_match', 'purrfect_match_form', Purrfect_Match_Success_Stories::SHORTCODE, Purrfect_Match_Pawlytics_Org::SHORTCODE );
		global $wp_query;
		$posts = isset( $wp_query->posts ) && is_array( $wp_query->posts ) ? $wp_query->posts : array();
		foreach ( $posts as $post ) {
			if ( ! is_object( $post ) || ! isset( $post->post_content ) ) {
				continue;
			}
			foreach ( $tags as $tag ) {
				if ( has_shortcode( $post->post_content, $tag ) ) {
					wp_enqueue_style( 'purrfect-match' );
					return;
				}
			}
		}
	}

	/**
	 * Enqueue the public stylesheet. Everything that prints this plugin's
	 * markup calls this, so no page depends on a Widget being on it too.
	 *
	 * @return void
	 */
	public function enqueue_style() {
		if ( ! wp_style_is( 'purrfect-match', 'registered' ) || ! wp_script_is( 'purrfect-match', 'registered' ) ) {
			$this->register_assets();
		}
		wp_enqueue_style( 'purrfect-match' );
	}

	/**
	 * Print the widget stylesheet for shortcodes injected after wp_head(), such
	 * as a dynamic sidebar or builder module. Conventional post shortcodes are
	 * detected early by register_assets() and never use this fallback.
	 *
	 * @return void
	 */
	public function print_late_styles() {
		if ( wp_style_is( 'purrfect-match', 'enqueued' ) && ! wp_style_is( 'purrfect-match', 'done' ) ) {
			wp_print_styles( 'purrfect-match' );
		}
	}

	/**
	 * Add a Settings link on the Plugins screen.
	 *
	 * @param array $links Existing links.
	 * @return array
	 */
	public function action_links( $links ) {
		$url      = admin_url( 'options-general.php?page=' . Purrfect_Match_Settings::PAGE );
		$settings = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'purrfect-match' ) . '</a>';
		array_unshift( $links, $settings );

		return $links;
	}

	/**
	 * Interpret a value as a boolean ("true"/"1"/"yes"/"on" => true).
	 *
	 * @param mixed $value Raw value.
	 * @return bool
	 */
	protected function truthy( $value ) {
		if ( is_bool( $value ) ) {
			return $value;
		}

		return in_array( strtolower( (string) $value ), array( '1', 'true', 'yes', 'on' ), true );
	}

	/**
	 * Resolve the effective attributes for a shortcode instance, merging
	 * saved settings with any per-shortcode overrides.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return array
	 */
	protected function resolve_atts( $atts ) {
		$options = Purrfect_Match_Settings::get_options();

		$atts = shortcode_atts(
			array(
				'organization'         => $options['organization'],
				'type'                 => $options['type'],
				'status'               => $options['status'],
				'sort'                 => 'default',
				'limit'                => $options['limit'],
				'per_page'             => $options['per_page'],
				'columns'              => $options['columns'],
				'hide_breed'           => $options['hide_breed'],
				'show_credit'          => $options['show_credit'],
				'title'                => $options['title'],
				'eyebrow'              => $options['eyebrow'],
				'subtitle'             => $options['subtitle'],
				'brand'                => $options['brand'],
				'org_name'             => $options['org_name'],
				'org_website'          => $options['org_website'],
				'adoption_form_url'    => $options['adoption_form_url'],
				'adoptapet_url'        => $options['adoptapet_url'],
				'petfinder_member_url' => $options['petfinder_member_url'],
				'api_base'             => $options['api_base'],
				's3_url'               => $options['s3_url'],
				'petfinder_url'        => $options['petfinder_url'],
				'featured'             => '',
				'needs_foster'         => '',
			),
			$atts,
			'purrfect_match'
		);

		// Normalize types. limit 0 = "all".
		$atts['limit']       = min( 1000, absint( $atts['limit'] ) );
		$atts['per_page']    = min( 100, absint( $atts['per_page'] ) );
		$atts['columns']     = max( 2, min( 4, absint( $atts['columns'] ) ) );
		$atts['hide_breed']  = $this->truthy( $atts['hide_breed'] );
		$atts['show_credit'] = $this->truthy( $atts['show_credit'] );

		// Enumerations are matched like sort: case- and whitespace-insensitive.
		foreach ( array( 'type' => Purrfect_Match_Settings::allowed_types( $options['listing_source'] ), 'status' => Purrfect_Match_Settings::allowed_statuses() ) as $key => $allowed ) {
			$value = is_scalar( $atts[ $key ] ) ? strtolower( trim( (string) $atts[ $key ] ) ) : '';
			$atts[ $key ] = in_array( $value, $allowed, true ) ? $value : $options[ $key ];
		}

		// Sort is intentionally shortcode-only. Convert the caller's value to
		// one of two internal modes before it reaches the browser/GraphQL layer.
		$sort         = is_scalar( $atts['sort'] ) ? strtolower( trim( (string) $atts['sort'] ) ) : 'default';
		$atts['sort'] = in_array( $sort, array( 'default', 'newest' ), true ) ? $sort : 'default';

		// Featured strip (Pawlytics only): newest, longest, foster or staff.
		$featured         = is_scalar( $atts['featured'] ) ? strtolower( trim( (string) $atts['featured'] ) ) : '';
		$atts['featured'] = in_array( $featured, array( 'newest', 'longest', 'foster', 'staff' ), true ) ? $featured : '';
		// Needs-foster list (Pawlytics only; ignored on Petfinder).
		$atts['needs_foster'] = $this->truthy( $atts['needs_foster'] );

		// The default subtitle names a Size filter; Pawlytics has no sizes.
		if ( Purrfect_Match_Pawlytics_Sync::source_is_pawlytics() && Purrfect_Match_Settings::defaults()['subtitle'] === $atts['subtitle'] ) {
			$atts['subtitle'] = __( 'Filter by breed, age, and more.', 'purrfect-match' );
		}

		$atts['organization'] = Purrfect_Match_Settings::parse_organizations( $atts['organization'] );

		if ( ! preg_match( '/^#[0-9a-fA-F]{6}$/', (string) $atts['brand'] ) ) {
			$atts['brand'] = '#e93396';
		}

		return $atts;
	}

	/**
	 * Derive CSS-ready brand tokens, including a readable foreground color.
	 *
	 * @param string $hex Six-digit hexadecimal color.
	 * @return array RGB channels and a contrast-safe foreground.
	 */
	protected function brand_tokens( $hex ) {
		return Purrfect_Match_Settings::brand_tokens( $hex );
	}

	/**
	 * Localized copy used by the browser-rendered portions of the widget.
	 *
	 * @return array
	 */
	protected function frontend_strings() {
		return array(
			'breed'              => __( 'Breed', 'purrfect-match' ),
			'size'               => __( 'Size', 'purrfect-match' ),
			'age'                => __( 'Age', 'purrfect-match' ),
			/* translators: {name} is replaced with the pet's name at runtime; keep the token unchanged. */
			'readStory'          => __( 'Read {name}\'s story', 'purrfect-match' ),
			'readStoryShort'     => __( 'Read story', 'purrfect-match' ),
			/* translators: {name} is replaced with the pet's name at runtime; keep the token unchanged. */
			'hideStory'          => __( 'Hide {name}\'s story', 'purrfect-match' ),
			'back'               => __( 'Back', 'purrfect-match' ),
			'apply'              => __( 'Apply to adopt', 'purrfect-match' ),
			'viewProfile'        => __( 'View profile', 'purrfect-match' ),
			/* translators: {name} is replaced with the pet's name at runtime; keep the token unchanged. */
			'meetPet'            => __( 'Meet {name}', 'purrfect-match' ),
			'newTab'             => __( '(opens in a new tab)', 'purrfect-match' ),
			/* translators: {name} is replaced with the pet's name at runtime; keep the token unchanged. */
			'photoOf'            => __( 'Photo of {name}', 'purrfect-match' ),
			/* translators: {breed} is replaced with a breed name (e.g. Domestic Short Hair) at runtime; keep the token unchanged. */
			'breedMix'           => __( '{breed} Mix', 'purrfect-match' ),
			/* translators: button on phones; {count} is how many filters are in use; keep the token unchanged. */
			'filtersActive'      => __( 'Filters ({count})', 'purrfect-match' ),
			'filtersLabel'       => __( 'Filters', 'purrfect-match' ),
			'filterTip'          => __( 'Choose a filter to narrow the list.', 'purrfect-match' ),
			/* translators: {label} is replaced with the filter name (e.g. Breed) at runtime; keep the token unchanged. */
			'removeFilter'       => __( 'Remove {label} filter', 'purrfect-match' ),
			/* translators: {shown} and {total} are replaced with numbers at runtime; keep the tokens unchanged. */
			'showingCount'       => __( 'Showing {shown} of {total}', 'purrfect-match' ),
			'noMatchesTitle'     => __( 'No pets match those filters', 'purrfect-match' ),
			'noMatchesText'      => __( 'Try removing a filter to see more friends.', 'purrfect-match' ),
			'clearFilters'       => __( 'Clear filters', 'purrfect-match' ),
			'loading'            => __( 'Finding adoptable pets…', 'purrfect-match' ),
			'fallbackTitle'      => __( 'Our live listings are taking a cat nap', 'purrfect-match' ),
			'fallbackText'       => __( 'You can still browse adoptable pets on these platforms.', 'purrfect-match' ),
			'viewAdoptapet'      => __( 'View on Adopt-a-Pet', 'purrfect-match' ),
			'viewPetfinder'      => __( 'View on Petfinder', 'purrfect-match' ),
			'tryAgain'           => __( 'Try again', 'purrfect-match' ),
			'errorTitle'         => __( 'We couldn’t load the pets right now', 'purrfect-match' ),
			'errorText'          => __( 'Please try again in a moment.', 'purrfect-match' ),
			'emptyTitle'         => __( 'No adoptable pets right now', 'purrfect-match' ),
			'emptyText'          => __( 'Please check back soon — new friends arrive all the time.', 'purrfect-match' ),
			'notConfiguredTitle' => __( 'Purrfect Match isn’t set up yet', 'purrfect-match' ),
			'notConfiguredText'  => __( 'Add your Petfinder organization ID to start showing adoptable pets.', 'purrfect-match' ),
			'openSettings'       => __( 'Open settings', 'purrfect-match' ),
			'visitorEmptyTitle'  => __( 'No pets to show right now', 'purrfect-match' ),
			'visitorEmptyText'   => __( 'Please check back soon.', 'purrfect-match' ),
			// Shortlist (Applications module).
			'selectPet'          => _x( 'Select', 'checkbox on a pet card: add this pet to the Shortlist', 'purrfect-match' ),
			/* translators: {max} is replaced with a number at runtime; keep the token unchanged. */
			'shortlistHint'      => __( 'Select up to {max} pets to apply for together', 'purrfect-match' ),
			/* translators: {names} is replaced with a comma-separated list of pet names at runtime; keep the token unchanged. */
			'shortlistSelected'  => __( 'Selected: {names}', 'purrfect-match' ),
			/* translators: {count} is replaced with the number of selected pets at runtime; keep the token unchanged. */
			'shortlistApply'     => __( 'Apply ({count})', 'purrfect-match' ),
			'shortlistClear'     => _x( 'Clear', 'button: unselect every pet in the Shortlist', 'purrfect-match' ),
			'shortlistCleared'   => __( 'Selection cleared', 'purrfect-match' ),
			/* translators: {name} is a pet's name, {count} and {max} are numbers; keep the tokens unchanged. */
			'petSelected'        => __( '{name} selected ({count} of {max})', 'purrfect-match' ),
			/* translators: {name} is a pet's name, {count} and {max} are numbers; keep the tokens unchanged. */
			'petUnselected'      => __( '{name} unselected ({count} of {max})', 'purrfect-match' ),
			/* translators: {max} is a number and {name} a pet's name; keep the tokens unchanged. */
			'shortlistFull'      => __( 'You can select up to {max} pets. Unselect one to add {name}.', 'purrfect-match' ),
			/* translators: {name} is one pet's name; keep the token unchanged. Never say why the pet is gone. */
			'petUnavailable'     => __( '{name} is no longer available', 'purrfect-match' ),
			/* translators: {names} is a comma-separated list of two or more pet names; keep the token unchanged. Never say why. */
			'petsUnavailable'    => __( '{names} are no longer available', 'purrfect-match' ),
			/* translators: how a pet is written into a hosted form's prefilled field; {name} and {id} are replaced at runtime, keep the tokens unchanged. */
			'prefillPet'         => __( '{name} (ID {id})', 'purrfect-match' ),
			// Adoption pending (a pet with an approved application).
			'adoptionPending'    => _x( 'Adoption pending', 'badge on a pet with an approved application', 'purrfect-match' ),
			'applyPendingNote'   => __( '(an application is already approved)', 'purrfect-match' ),
			/* translators: {name} is a pet's name; keep the token unchanged. */
			'petPendingLocked'   => __( '{name} already has an approved application', 'purrfect-match' ),
			/* translators: {names} is a comma-separated list of two or more pet names; keep the token unchanged. */
			'petsPendingLocked'  => __( '{names} already have an approved application', 'purrfect-match' ),
			// Built-in application form.
			'applyPetsStep'      => _x( 'Pets', 'first step of the application form', 'purrfect-match' ),
			/* translators: {n} and {total} are step numbers; keep the tokens unchanged. */
			'applyProgress'      => __( 'Step {n} of {total}', 'purrfect-match' ),
			'applyRemove'        => _x( 'Remove', 'button: take a pet off the application', 'purrfect-match' ),
			'applyNoPets'        => __( 'Choose at least one pet to apply for.', 'purrfect-match' ),
			'applyOptional'      => __( '(optional)', 'purrfect-match' ),
			'applyChoose'        => _x( 'Choose…', 'empty choice in a form select', 'purrfect-match' ),
			'applyRequired'      => __( 'Please answer this question.', 'purrfect-match' ),
			'applyTick'          => __( 'Please tick this box to continue.', 'purrfect-match' ),
			/* translators: {max} is a number of characters; keep the token unchanged. */
			'applyTooLong'       => __( 'Please keep this under {max} characters.', 'purrfect-match' ),
			'applyEmail'         => __( 'Please enter an email address like name@example.com.', 'purrfect-match' ),
			'applyCheck'         => __( 'Please check the highlighted answers.', 'purrfect-match' ),
			'applyYes'           => _x( 'Yes', 'answer shown on the Review step', 'purrfect-match' ),
			'applyNo'            => _x( 'No', 'answer shown on the Review step', 'purrfect-match' ),
			'applyNext'          => _x( 'Next', 'button: next step of the application', 'purrfect-match' ),
			'applyCancel'        => _x( 'Cancel', 'button: leave the application form', 'purrfect-match' ),
			'applySubmit'        => __( 'Send application', 'purrfect-match' ),
			'applySending'       => __( 'Sending…', 'purrfect-match' ),
			'applyOffline'       => __( 'We couldn\'t send your application. Please check your connection and try again.', 'purrfect-match' ),
			'applyThanks'        => __( 'Thank you!', 'purrfect-match' ),
			/* translators: {names} is a comma-separated list of pet names; keep the token unchanged. */
			'applyReceived'      => __( 'We received your application for {names}. We\'ll be in touch by email.', 'purrfect-match' ),
			'applyBackToPets'    => __( 'Back to pets', 'purrfect-match' ),
		);
	}

	/**
	 * Build the configuration object handed to the browser script.
	 *
	 * @param array $atts Resolved attributes.
	 * @return array
	 */
	protected function build_config( $atts ) {
		$s3_url        = esc_url_raw( $atts['s3_url'] );
		$adoption_mode = Purrfect_Match_Settings::adoption_form_mode();

		$options = Purrfect_Match_Settings::get_options();

		$config = array(
			'apiBase'      => esc_url_raw( $atts['api_base'] ),
			's3Url'        => $s3_url ? trailingslashit( $s3_url ) : '',
			'petfinderUrl' => esc_url_raw( $atts['petfinder_url'] ),
			'organization'      => $atts['organization'],
			'type'              => sanitize_text_field( $atts['type'] ),
			'status'            => sanitize_text_field( $atts['status'] ),
			'sort'              => 'newest' === $atts['sort'] ? 'newest' : 'default',
			'limit'             => (int) $atts['limit'],
			'perPage'           => (int) $atts['per_page'],
			'hideBreed'         => (bool) $atts['hide_breed'],
			'showBios'          => ! empty( $options['show_bios'] ),
			'showLocation'      => ! empty( $options['show_location'] ),
			'showBadge'         => ! empty( $options['show_badge'] ),
			'orgName'           => sanitize_text_field( $atts['org_name'] ),
			// While the Adoption form is Off, no Card may offer Apply.
			'adoptionFormUrl'   => Purrfect_Match_Settings::FORM_MODE_OFF === $adoption_mode ? '' : esc_url_raw( $atts['adoption_form_url'] ),
			'adoptapetUrl'      => esc_url_raw( $atts['adoptapet_url'] ),
			'petfinderMemberUrl' => esc_url_raw( $atts['petfinder_member_url'] ),
			'canConfigure'      => current_user_can( 'manage_options' ),
			'settingsUrl'       => admin_url( 'options-general.php?page=' . Purrfect_Match_Settings::PAGE ),
			'serverCache'       => Purrfect_Match_Settings::shared_cache_enabled(),
			'seo'               => ! empty( $options['seo'] ),
			'restUrl'           => esc_url_raw( rest_url( Purrfect_Match_REST::NS . '/pets' ) ),
			// Only emit a write nonce for users who can actually write, so a
			// cached/anonymous page never carries a usable REST nonce.
			'restNonce'         => current_user_can( 'edit_pages' ) ? wp_create_nonce( 'wp_rest' ) : '',
			'canWrite'          => current_user_can( 'edit_pages' ),
			'strings'           => $this->frontend_strings(),
		);

		// Pawlytics: the server prints the Pets (ADR 0010). One data path: the
		// script renders these exactly as it renders Petfinder results.
		if ( Purrfect_Match_Pawlytics_Sync::source_is_pawlytics() ) {
			$config['source']             = 'pawlytics';
			$mix                          = (string) ( $config['strings']['breedMix'] ?? '{breed} Mix' );
			$config['pets']               = Purrfect_Match_Pet_Pages::cards( $config['type'], $mix, null, 'newest' === $config['sort'] );
			if ( '' !== $atts['featured'] ) {
				$count              = $atts['limit'] > 0 ? min( 12, $atts['limit'] ) : 4;
				$config['pets']     = Purrfect_Match_Pet_Pages::featured( $atts['featured'], $count, $config['type'], $mix );
				$config['featured'] = $atts['featured'];
				$config['perPage']  = $count;
			}
			if ( $atts['needs_foster'] && '' === $atts['featured'] ) {
				$config['pets']        = Purrfect_Match_Pet_Pages::needing_foster( $config['type'], $mix );
				$config['needsFoster'] = true;
			}
			if ( $config['limit'] > 0 ) {
				$config['pets'] = array_slice( $config['pets'], 0, $config['limit'] );
			}
			$config['petfinderMemberUrl'] = '';
			$config['strings']['sex']      = __( 'Sex', 'purrfect-match' );
			$config['strings']['goodWith'] = __( 'Good with', 'purrfect-match' );
			// Dropdown order in the site's language (the script's own list is English).
			$config['valueOrder'] = array(
				'age'  => array( __( 'Baby', 'purrfect-match' ), __( 'Young', 'purrfect-match' ), __( 'Adult', 'purrfect-match' ), __( 'Senior', 'purrfect-match' ) ),
				'sex'  => array( __( 'Female', 'purrfect-match' ), __( 'Male', 'purrfect-match' ) ),
				'good' => array( __( 'Dogs', 'purrfect-match' ), __( 'Cats', 'purrfect-match' ), __( 'Children', 'purrfect-match' ) ),
			);
		}

		// A needs-foster list offers Apply to foster, never the adoption
		// Shortlist or Apply to adopt.
		if ( ! empty( $config['needsFoster'] ) ) {
			$config['adoptionFormUrl'] = '';
			$config['strings']         = array_merge( $config['strings'], $this->foster_strings() );
			$foster                    = $this->foster_config();
			if ( $foster ) {
				$config['foster'] = $foster;
				if ( isset( $foster['questions'] ) ) {
					$config['strings'] += $this->builtin_form_strings( Purrfect_Match_Questions::TYPE_FOSTER );
				}
			}
			return $config;
		}

		// Only sites with the Applications module on carry its settings.
		if ( null !== $adoption_mode ) {
			$config['applications'] = array(
				'adoptionFormMode' => $adoption_mode,
				'shortlistCap'     => (int) $options['shortlist_cap'],
				'pausedMessage'    => (string) $options['applications_paused_message'],
				// Public facts only: which Pets have an approved Application.
				'pendingIds'        => Purrfect_Match_Applications::pending_pet_ids(),
				'pendingSelectable' => empty( $options['pending_locked'] ),
			);
			if ( isset( $config['source'] ) ) {
				// When these Pets were printed: a page cache may serve them much later.
				$config['applications']['listedAt'] = time();
			}
			if ( Purrfect_Match_Settings::FORM_MODE_LINK === $adoption_mode && '' !== (string) $options['adoption_prefill_param'] ) {
				$config['applications']['prefillParam'] = (string) $options['adoption_prefill_param'];
			}
			if ( Purrfect_Match_Settings::FORM_MODE_BUILTIN === $adoption_mode ) {
				$config['applications'] += $this->builtin_form( Purrfect_Match_Questions::TYPE_ADOPTION );
				$config['strings']      += $this->builtin_form_strings( Purrfect_Match_Questions::TYPE_ADOPTION );
				if ( isset( $config['source'] ) ) {
					$config['strings']['petNotInList'] = __( 'That pet isn\'t in this list. Choose a pet below to apply.', 'purrfect-match' );
				}
			}
		}

		return $config;
	}

	/**
	 * Build the page-level JSON-LD (the shelter as an AnimalShelter), at most
	 * once per page. Returns a JSON string, or '' when disabled, already
	 * emitted, or no organization name is set.
	 *
	 * @param array $atts Resolved attributes.
	 * @return string
	 */
	protected function build_schema_ld( $atts ) {
		$options = Purrfect_Match_Settings::get_options();
		if ( empty( $options['seo'] ) || $this->schema_emitted || '' === (string) $atts['org_name'] ) {
			return '';
		}

		$shelter = array(
			'@context' => 'https://schema.org',
			'@type'    => 'AnimalShelter',
			// A shortcode org_name override bypasses option sanitization.
			'name'     => sanitize_text_field( (string) $atts['org_name'] ),
		);
		if ( ! empty( $atts['org_website'] ) ) {
			$shelter['url'] = esc_url_raw( $atts['org_website'] );
		}

		$this->schema_emitted = true;

		// Hex-escape < > & so nothing in the data can end or alter the
		// surrounding <script type="application/ld+json"> element.
		return (string) wp_json_encode( $shelter, JSON_HEX_TAG | JSON_HEX_AMP );
	}

	/**
	 * Shortcode callback: enqueue assets and render the widget markup.
	 *
	 * @param array|string $atts Shortcode attributes.
	 * @return string
	 */
	public function render_shortcode( $atts ) {
		$atts = is_array( $atts ) ? $atts : array();
		$atts = $this->resolve_atts( $atts );

		$this->enqueue_style();
		wp_enqueue_script( 'purrfect-match' );

		$this->instance_count++;
		$instance_id = 'pm-' . $this->instance_count;
		$config      = $this->build_config( $atts );
		if ( ! empty( $config['featured'] ) && empty( $config['pets'] ) ) {
			return ''; // An empty Featured strip shows nothing, not an empty box.
		}
		$schema_ld   = $this->build_schema_ld( $atts );
		$brand_tokens = $this->brand_tokens( $atts['brand'] );

		ob_start();
		include PURRFECT_MATCH_PATH . 'templates/widget.php';

		return ob_get_clean();
	}

	/**
	 * What the browser needs to run one Application type's built-in form,
	 * wherever it is shown. No form token: a page cache would serve a stale
	 * one, so the form fetches its own when it opens.
	 *
	 * @param string $type Application type.
	 * @return array { applyUrl, tokenUrl, questions }
	 */
	protected function builtin_form( $type ) {
		// Adoption is what a token is for unless the address says otherwise.
		$token_url = rest_url( Purrfect_Match_REST::NS . '/applications/token' );
		if ( Purrfect_Match_Questions::TYPE_ADOPTION !== $type ) {
			$token_url = add_query_arg( array( 'type' => $type ), $token_url );
		}
		return array(
			'applyUrl'  => esc_url_raw( rest_url( Purrfect_Match_REST::NS . '/applications' ) ),
			'tokenUrl'  => esc_url_raw( $token_url ),
			'questions' => Purrfect_Match_Questions::for_type( $type ),
		);
	}

	/**
	 * Copy only some question sets need: the message for "tick any that apply".
	 *
	 * @param string $type Application type.
	 * @return array
	 */
	protected function builtin_form_strings( $type ) {
		$kinds = array_column( Purrfect_Match_Questions::flat( $type ), 'kind' );
		return in_array( 'choices', $kinds, true ) ? array( 'applyChooseOne' => __( 'Please choose at least one.', 'purrfect-match' ) ) : array();
	}

	/**
	 * Copy for a needs-foster list (only sent with one).
	 *
	 * @return array
	 */
	protected function foster_strings() {
		return array(
			'applyFoster'         => __( 'Apply to foster', 'purrfect-match' ),
			'fosterEmptyTitle'    => __( 'No pets need a foster right now', 'purrfect-match' ),
			'fosterEmptyText'     => __( 'You can still offer to foster: we\'ll be in touch when a pet needs you.', 'purrfect-match' ),
			'offerFoster'         => __( 'Offer to foster', 'purrfect-match' ),
			'applyReceivedNoPets' => __( 'We received your application. We\'ll be in touch by email.', 'purrfect-match' ),
			'applyFosterPetStep'  => _x( 'Pet', 'first step of the foster form: the pet named, if any', 'purrfect-match' ),
			'applyFosterNoPet'    => __( 'No particular pet: you\'re offering to foster whoever needs it.', 'purrfect-match' ),
		);
	}

	/**
	 * The Foster form a needs-foster list opens, or null when there is none
	 * to offer (module off, or Link with no form URL).
	 *
	 * @return array|null { mode, pausedMessage } plus { applyUrl, tokenUrl,
	 *                    questions } (Built-in) or { formUrl, prefillParam } (Link).
	 */
	protected function foster_config() {
		$type = Purrfect_Match_Questions::TYPE_FOSTER;
		$mode = Purrfect_Match_Settings::form_mode( $type );
		if ( null === $mode ) {
			return null;
		}
		$options = Purrfect_Match_Settings::get_options();
		$out     = array(
			'mode'          => $mode,
			'pausedMessage' => (string) $options['foster_paused_message'],
		);
		if ( Purrfect_Match_Settings::FORM_MODE_LINK === $mode ) {
			$url = esc_url_raw( (string) $options['foster_form_url'] );
			if ( '' === $url ) {
				return null;
			}
			$out['formUrl'] = $url;
			if ( '' !== (string) $options['foster_prefill_param'] ) {
				$out['prefillParam'] = (string) $options['foster_prefill_param'];
			}
		} elseif ( Purrfect_Match_Settings::FORM_MODE_BUILTIN === $mode ) {
			$out += $this->builtin_form( $type );
		}
		return $out;
	}

	/**
	 * [purrfect_match_form type="foster|adoption"]: one Application type's
	 * form on its own, without a grid. Built-in: the step-by-step form (the
	 * same code the Widget uses). Link: a button to the hosted form. Off: the
	 * paused message. An unknown type, the module off, or Link with no form
	 * URL prints nothing.
	 *
	 * @param array|string $atts Shortcode attributes.
	 * @return string
	 */
	public function render_form_shortcode( $atts ) {
		$atts = shortcode_atts( array( 'type' => Purrfect_Match_Questions::TYPE_FOSTER ), is_array( $atts ) ? $atts : array(), 'purrfect_match_form' );
		$type = is_string( $atts['type'] ) ? strtolower( trim( $atts['type'] ) ) : '';
		$mode = Purrfect_Match_Settings::form_mode( $type );
		if ( null === $mode ) {
			return '';
		}
		$options = Purrfect_Match_Settings::get_options();
		$rules   = Purrfect_Match_Application_Types::get( $type );

		if ( Purrfect_Match_Settings::FORM_MODE_OFF === $mode ) {
			$this->enqueue_style();
			$paused = $options[ $rules['paused_setting'] ];
			return '<div class="pm-wrap pm-form-only" data-pm-form><p class="pm-form-paused">' . esc_html( (string) $paused ) . '</p></div>';
		}

		$style = Purrfect_Match_Settings::brand_style();
		if ( Purrfect_Match_Settings::FORM_MODE_LINK === $mode ) {
			$url = esc_url( (string) $options[ $type . '_form_url' ] );
			if ( '' === $url ) {
				return '';
			}
			$this->enqueue_style();
			return '<div class="pm-wrap pm-form-only" style="' . esc_attr( $style ) . '" data-pm-form><p><a class="pm-btn pm-btn-brand" href="' . $url . '" target="_blank" rel="noopener noreferrer">' . esc_html( $rules['apply'] ) . '<span class="pm-sr-only"> ' . esc_html__( '(opens in a new tab)', 'purrfect-match' ) . '</span></a></p></div>';
		}

		$this->enqueue_style();
		wp_enqueue_script( 'purrfect-match' );
		$this->instance_count++;
		$instance_id = 'pm-' . $this->instance_count;

		// Only what the form needs; no form token (page caches would serve a
		// stale one: the form fetches its own).
		$strings = array();
		foreach ( $this->frontend_strings() as $key => $text ) {
			if ( 0 === strpos( $key, 'apply' ) || in_array( $key, array( 'back', 'newTab' ), true ) ) {
				$strings[ $key ] = $text;
			}
		}
		$strings['applyKind'] = $rules['form_name'];
		$strings['applyReceivedNoPets'] = __( 'We received your application. We\'ll be in touch by email.', 'purrfect-match' );
		$strings['applyChoosePetsFirst'] = __( 'Choose the pets you\'d like to adopt first, then come back to this form.', 'purrfect-match' );
		$config = array(
			'type'    => $type,
			'strings' => $strings + $this->builtin_form_strings( $type ),
		) + $this->builtin_form( $type );
		if ( $rules['shortlist'] ) {
			// This form applies for the visitor's Shortlist, as in the Widget.
			$config['shortlist']  = true;
			$config['pendingIds'] = Purrfect_Match_Applications::pending_pet_ids();
			if ( Purrfect_Match_Pawlytics_Sync::source_is_pawlytics() ) {
				$config['source'] = 'pawlytics';
			}
		}

		return '<div class="pm-wrap pm-form-only" id="' . esc_attr( $instance_id ) . '" style="' . esc_attr( $style ) . '" data-pm-form data-pm-config="' . esc_attr( wp_json_encode( $config ) ) . '">'
			. '<div class="pm-apply" data-pm-apply hidden></div>'
			. '<div class="pm-sr-only" data-pm-status role="status" aria-live="polite" aria-atomic="true"></div>'
			. '<noscript><p>' . esc_html__( 'This form needs JavaScript. Please turn it on, or contact us to apply.', 'purrfect-match' ) . '</p></noscript>'
			. '</div>';
	}
}
