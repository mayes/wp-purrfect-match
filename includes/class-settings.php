<?php
/**
 * Settings: options storage, defaults, and the admin settings page.
 *
 * @package PurrfectMatch
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles the plugin's options and the Settings → Purrfect Match screen.
 */
class Purrfect_Match_Settings {

	/**
	 * Option key used in wp_options.
	 *
	 * @var string
	 */
	const OPTION = 'purrfect_match_options';

	/**
	 * Settings group / page slug.
	 *
	 * @var string
	 */
	const PAGE = 'purrfect-match';

	/**
	 * Cached, merged options.
	 *
	 * @var array
	 */
	protected static $cache = array();

	/**
	 * Default option values.
	 *
	 * Defaults are intentionally generic so the plugin ships with no
	 * organization preset — each site must enter its own Petfinder
	 * organization ID before any listings appear. Endpoint defaults match
	 * Petfinder's public Custom Pet List Widget (pet-scroller).
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			// Listing source / query.
			'listing_source'      => 'petfinder',
			'pawlytics_key'       => '',
			'pet_page_base'       => 'pets',
			'organization'        => '',
			'type'                => 'cat',
			'status'              => 'adoptable',
			'limit'               => 0,
			'per_page'            => 24,
			'columns'             => 3,
			'hide_breed'          => 0,
			'adoption_form_url'   => '',

			// Presentation / copy (translated until the site saves its own).
			'title'               => __( 'Find your purr-fect match', 'purrfect-match' ),
			'eyebrow'             => __( 'Adoptable Pets', 'purrfect-match' ),
			'subtitle'            => __( 'Filter by breed, size, and age.', 'purrfect-match' ),
			'show_bios'           => 1,
			'show_location'       => 1,
			'show_badge'          => 1,
			'show_credit'         => 1,
			'seo'                 => 1,
			'brand'               => '#e93396',
			'org_name'            => '',
			'org_website'         => '',

			// Fallback links (shown if the live listings can't load).
			'adoptapet_url'       => '',
			'petfinder_member_url' => '',

			// Performance. The shared cache ships enabled with a 2-hour lifetime.
			'server_cache'        => 1,
			'cache_minutes'       => 120,

			// Applications module (off by default; see ADR 0007).
			'applications'                => 0,
			'adoption_form_mode'          => self::FORM_MODE_LINK,
			'shortlist_cap'               => 3,
			'applications_paused_message' => __( 'Applications are paused right now. Please check back soon.', 'purrfect-match' ),
			'adoption_recipients'         => '',
			'application_retention_days'  => 180,
			'adoption_wording'            => array(),
			'pending_locked'              => 0,
			'adoption_prefill_param'      => '',
			'listing_page'                => 0,
			'visitor_address'             => '',
			// Foster: the same settings as Adoption, for its own form.
			'foster_form_mode'            => self::FORM_MODE_LINK,
			'foster_form_url'             => '',
			'foster_prefill_param'        => '',
			'foster_paused_message'       => __( 'Foster applications are paused right now. Please check back soon.', 'purrfect-match' ),
			'foster_recipients'           => '',
			'foster_wording'              => array(),

			// Endpoints (advanced — rarely changed).
			'api_base'      => 'https://psl.petfinder.com/graphql',
			's3_url'        => 'https://dbw3zep4prcju.cloudfront.net/',
			'petfinder_url' => 'https://www.petfinder.com/',
		);
	}

	/**
	 * Whether the site owner has the Shared cache turned on.
	 *
	 * @return bool
	 */
	public static function shared_cache_enabled() {
		$options = self::get_options();
		return ! empty( $options['server_cache'] );
	}

	/** Adoption form mode: applications paused, the paused message shows. */
	const FORM_MODE_OFF = 'off';
	/** Adoption form mode: Apply links to the Organization's hosted form. */
	const FORM_MODE_LINK = 'link';
	/** Adoption form mode: Apply opens the built-in form on this site. */
	const FORM_MODE_BUILTIN = 'builtin';
	/** The most Pets one Application may include. */
	const SHORTLIST_CAP_MAX = 10;
	/** Days a closed Application may be kept: bounds. */
	const RETENTION_MIN = 30;
	const RETENTION_MAX = 3650;

	/**
	 * Headers a proxy can carry the visitor's address in: setting => $_SERVER key.
	 */
	const ADDRESS_HEADERS = array(
		'cloudflare' => 'HTTP_CF_CONNECTING_IP',
		'real-ip'    => 'HTTP_X_REAL_IP',
		'forwarded'  => 'HTTP_X_FORWARDED_FOR',
	);

	/**
	 * Adoption form modes, in settings-screen order.
	 *
	 * @return string[]
	 */
	public static function form_modes() {
		return array( self::FORM_MODE_OFF, self::FORM_MODE_LINK, self::FORM_MODE_BUILTIN );
	}

	/**
	 * Whether the Applications module is on, for code that runs while plugins
	 * load. get_options() can't be used that early: it fills in default texts,
	 * and WordPress (6.7 on) warns about translating before `init`.
	 *
	 * @return bool
	 */
	public static function applications_on() {
		$saved = get_option( self::OPTION );
		return is_array( $saved ) && ! empty( $saved['applications'] );
	}

	/**
	 * The Adoption form mode in effect, or null while the Applications module
	 * is off (the Widget then behaves exactly as before the module existed).
	 *
	 * @return string|null
	 */
	public static function adoption_form_mode() {
		$options = self::get_options();
		if ( empty( $options['applications'] ) ) {
			return null;
		}
		return in_array( $options['adoption_form_mode'], self::form_modes(), true ) ? $options['adoption_form_mode'] : self::defaults()['adoption_form_mode'];
	}

	/**
	 * Is the chosen Listing source set up: an organization for Petfinder, an
	 * API key (saved, or in wp-config.php) for Pawlytics?
	 *
	 * @return bool
	 */
	public static function is_configured() {
		if ( Purrfect_Match_Pawlytics_Sync::source_is_pawlytics() ) {
			return '' !== Purrfect_Match_Pawlytics::key();
		}
		$options = self::get_options();
		return '' !== trim( (string) $options['organization'] );
	}

	/**
	 * The Listing page's address: where a Pet page's Apply button opens the
	 * built-in Adoption form. '' unless it is a published page.
	 *
	 * @return string
	 */
	public static function listing_page_url() {
		$options = self::get_options();
		$page    = $options['listing_page'] > 0 ? get_post( (int) $options['listing_page'] ) : null;
		if ( ! $page || 'page' !== $page->post_type || 'publish' !== $page->post_status ) {
			return '';
		}
		return (string) get_permalink( $page->ID );
	}

	/**
	 * An Application type's form mode, or null while the Applications module
	 * is off or the type is unknown.
	 *
	 * @param string $type Application type.
	 * @return string|null
	 */
	public static function form_mode( $type ) {
		if ( ! in_array( $type, self::application_types(), true ) ) {
			return null;
		}
		$options = self::get_options();
		if ( empty( $options['applications'] ) ) {
			return null;
		}
		$key = $type . '_form_mode';
		return isset( $options[ $key ] ) && in_array( $options[ $key ], self::form_modes(), true ) ? $options[ $key ] : self::defaults()[ $key ];
	}

	/**
	 * The Application types a site can take, in settings-screen order.
	 *
	 * @return string[]
	 */
	public static function application_types() {
		return array( Purrfect_Match_Questions::TYPE_ADOPTION, Purrfect_Match_Questions::TYPE_FOSTER );
	}

	/**
	 * Valid, distinct email addresses from a comma- or semicolon-separated
	 * list, at most 5. A malformed entry is dropped whole.
	 *
	 * @param mixed $value Submitted list.
	 * @return string[]
	 */
	public static function parse_recipients( $value ) {
		$out  = array();
		$seen = array();
		foreach ( preg_split( '/[,;]/', is_scalar( $value ) ? (string) $value : '' ) as $entry ) {
			$entry = trim( $entry );
			if ( '' === $entry || preg_match( '/\s/', $entry ) || sanitize_email( $entry ) !== $entry || ! is_email( $entry ) ) {
				continue;
			}
			$key = strtolower( $entry );
			if ( ! isset( $seen[ $key ] ) && count( $out ) < 5 ) {
				$seen[ $key ] = true;
				$out[]        = $entry;
			}
		}
		return $out;
	}

	/**
	 * Saved question wording: overrides only, for known questions and
	 * choices, as plain text (escaped where shown, ADR 0004). Blank boxes and
	 * questions marked "reset" keep the default.
	 *
	 * @param string $type  Application type.
	 * @param mixed  $input Submitted wording.
	 * @return array
	 */
	public static function sanitize_wording( $type, $input ) {
		$input = is_array( $input ) ? $input : array();
		$out   = array();
		foreach ( Purrfect_Match_Questions::defaults( $type ) as $step ) {
			foreach ( $step['questions'] as $question ) {
				$key   = $question['key'];
				$given = isset( $input[ $key ] ) && is_array( $input[ $key ] ) ? $input[ $key ] : array();
				if ( ! empty( $given['reset'] ) ) {
					continue;
				}
				$saved = array();
				foreach ( array( 'label' => 200, 'help' => 300 ) as $field => $max ) {
					$text = isset( $given[ $field ] ) && is_scalar( $given[ $field ] ) ? Purrfect_Match_REST::clean_text( $given[ $field ], $max ) : '';
					if ( '' !== $text ) {
						$saved[ $field ] = $text;
					}
				}
				$choices = isset( $given['options'] ) && is_array( $given['options'] ) ? $given['options'] : array();
				foreach ( $question['options'] as $value => $default ) {
					$text = isset( $choices[ $value ] ) && is_scalar( $choices[ $value ] ) ? Purrfect_Match_REST::clean_text( $choices[ $value ], 100 ) : '';
					if ( '' !== $text ) {
						$saved['options'][ $value ] = $text;
					}
				}
				if ( $saved ) {
					$out[ $key ] = $saved;
				}
			}
		}
		return $out;
	}

	/**
	 * The question-wording field: a fieldset per question with its label,
	 * help text, choice labels, and a reset box. Defaults show as placeholders.
	 * Folded shut, because most sites never reword a question; folded boxes
	 * are still saved.
	 *
	 * @param string $type    Application type.
	 * @param array  $saved   Saved overrides.
	 * @param string $desc_id Id of the field's description, or ''.
	 * @return void
	 */
	private function render_wording( $type, array $saved, $desc_id = '' ) {
		$base = self::OPTION . '[' . $type . '_wording]';
		// Types share question keys, so ids carry the type (Adoption's stay as they were).
		$prefix = 'pm_wording_' . ( Purrfect_Match_Questions::TYPE_ADOPTION === $type ? '' : $type . '_' );
		$summary = __( 'Reword the questions', 'purrfect-match' );
		if ( $saved ) {
			/* translators: %d: how many questions have their own wording. */
			$summary .= ' ' . sprintf( _n( '(%d changed)', '(%d changed)', count( $saved ), 'purrfect-match' ), count( $saved ) );
		}
		echo '<details class="pm-wording-set"><summary>' . esc_html( $summary ) . '</summary>';
		foreach ( Purrfect_Match_Questions::defaults( $type ) as $step ) {
			echo '<h4 class="pm-wording-step">' . esc_html( $step['title'] ) . '</h4>';
			foreach ( $step['questions'] as $question ) {
				$key  = $question['key'];
				$mine = isset( $saved[ $key ] ) ? $saved[ $key ] : array();
				$name = $base . '[' . $key . ']';
				$id   = $prefix . $key;
				echo '<fieldset class="pm-wording"' . ( '' !== $desc_id ? ' aria-describedby="' . esc_attr( $desc_id ) . '"' : '' ) . '>';
				echo '<legend class="pm-wording-legend">' . esc_html( $question['label'] ) . '</legend>';
				$this->wording_input( $id . '_label', $name . '[label]', __( 'Question', 'purrfect-match' ), isset( $mine['label'] ) ? $mine['label'] : '', $question['label'] );
				$this->wording_input( $id . '_help', $name . '[help]', __( 'Help text', 'purrfect-match' ), isset( $mine['help'] ) ? $mine['help'] : '', $question['help'] );
				foreach ( $question['options'] as $value => $default ) {
					/* translators: %s: the choice's default wording. */
					$this->wording_input( $id . '_opt_' . $value, $name . '[options][' . $value . ']', sprintf( __( 'Choice: %s', 'purrfect-match' ), $default ), isset( $mine['options'][ $value ] ) ? $mine['options'][ $value ] : '', $default );
				}
				echo '<label class="pm-wording-reset"><input type="checkbox" name="' . esc_attr( $name . '[reset]' ) . '" value="1"> ' . esc_html__( 'Reset this question to its default wording', 'purrfect-match' ) . '</label>';
				echo '</fieldset>';
			}
		}
		echo '</details>';
	}

	/**
	 * One wording text box.
	 *
	 * @param string $id          Input id.
	 * @param string $name        Input name.
	 * @param string $label       Visible label.
	 * @param string $value       Saved override ('' for the default).
	 * @param string $placeholder Default wording.
	 * @return void
	 */
	private function wording_input( $id, $name, $label, $value, $placeholder ) {
		echo '<p class="pm-wording-row"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label> ';
		echo '<input type="text" class="regular-text" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '" placeholder="' . esc_attr( $placeholder ) . '"></p>';
	}

	/**
	 * The Listing sources a site can choose (Managed in WordPress arrives later).
	 *
	 * @return string[]
	 */
	public static function listing_sources() {
		return array( 'petfinder', 'pawlytics' );
	}

	/**
	 * The Pawlytics key to save. The key box never shows the saved key, so
	 * blank means "keep it"; the Remove box clears it; a typed key replaces it
	 * (and wins over Remove). A key is saved as typed (trimmed), never
	 * altered: one with spaces, non-ASCII characters or more than 200
	 * characters is a bad paste, so it's refused with a notice and the saved
	 * key stays.
	 *
	 * @param array $input Submitted settings.
	 * @return string
	 */
	protected static function sanitize_pawlytics_key( array $input ) {
		$typed = isset( $input['pawlytics_key'] ) && is_string( $input['pawlytics_key'] ) ? trim( $input['pawlytics_key'] ) : '';
		if ( '' !== $typed ) {
			if ( preg_match( '/^[\x21-\x7E]{1,200}$/', $typed ) ) {
				return $typed;
			}
			add_settings_error( self::OPTION, 'pm_pawlytics_key', __( 'The Pawlytics key wasn\'t saved: it has spaces, unusual characters or is too long. Paste it again, exactly as Pawlytics shows it.', 'purrfect-match' ) );
		}
		if ( ! empty( $input['pawlytics_key_clear'] ) ) {
			return '';
		}
		$saved = get_option( self::OPTION, array() );
		return is_array( $saved ) && isset( $saved['pawlytics_key'] ) && is_string( $saved['pawlytics_key'] ) ? $saved['pawlytics_key'] : '';
	}

	/**
	 * Animal types a list can show, in display order: Petfinder's own, and
	 * "any" with Pawlytics (a Petfinder request always names one type).
	 *
	 * @param string $source Listing source.
	 * @return string[]
	 */
	public static function allowed_types( $source = 'petfinder' ) {
		return array_merge( 'pawlytics' === $source ? array( 'any' ) : array(), self::petfinder_types() );
	}

	/**
	 * Animal types Petfinder accepts, in display order.
	 *
	 * @return string[]
	 */
	protected static function petfinder_types() {
		return array( 'cat', 'dog', 'rabbit', 'small-furry', 'bird', 'horse', 'barnyard', 'scales-fins-other' );
	}

	/**
	 * Adoption statuses Petfinder accepts.
	 *
	 * @return string[]
	 */
	public static function allowed_statuses() {
		return array( 'adoptable', 'adopted', 'found' );
	}

	/**
	 * Split a comma-separated organization list into clean display IDs/UUIDs.
	 *
	 * @param mixed $raw Raw comma-separated value.
	 * @return string[]
	 */
	public static function parse_organizations( $raw ) {
		$ids = is_scalar( $raw ) ? explode( ',', (string) $raw ) : array();
		$ids = array_map(
			static function ( $id ) {
				return preg_replace( '/[^A-Za-z0-9\-]/', '', trim( $id ) );
			},
			$ids
		);
		return array_values( array_filter( $ids, 'strlen' ) );
	}

	/**
	 * Get the merged options (saved values over defaults).
	 *
	 * @return array
	 */
	public static function get_options() {
		$blog_id = function_exists( 'get_current_blog_id' ) ? get_current_blog_id() : 0;
		if ( ! isset( self::$cache[ $blog_id ] ) ) {
			$saved                  = get_option( self::OPTION, array() );
			$saved                  = is_array( $saved ) ? $saved : array();
			self::$cache[ $blog_id ] = wp_parse_args( $saved, self::defaults() );
		}

		return self::$cache[ $blog_id ];
	}

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function hooks() {
		add_action( 'admin_menu', array( $this, 'add_settings_page' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
	}

	/**
	 * Add the settings page under Settings.
	 *
	 * @return void
	 */
	public function add_settings_page() {
		$hook = add_options_page(
			__( 'Purrfect Match', 'purrfect-match' ),
			__( 'Purrfect Match', 'purrfect-match' ),
			'manage_options',
			self::PAGE,
			array( $this, 'render_settings_page' )
		);

		if ( $hook ) {
			add_action( 'load-' . $hook, array( $this, 'add_help_tabs' ) );
		}

		add_management_page(
			__( 'Petfinder Explorer', 'purrfect-match' ),
			__( 'Petfinder Explorer', 'purrfect-match' ),
			'manage_options',
			self::PAGE . '-explorer',
			array( $this, 'render_explorer_page' )
		);
	}

	/**
	 * Documentation topics shared by the inline Help panel and the native
	 * contextual Help tabs. Each entry is array( id, title, content-HTML ).
	 *
	 * @return array
	 */
	public function help_topics() {
		$code = static function ( $s ) {
			return '<code>' . esc_html( $s ) . '</code>';
		};

		$quick = '<ol>'
			. '<li>' . esc_html__( 'Enter your Petfinder organization ID (for example, XY1234) below and save. To use Pawlytics instead, choose it as the Listing source and add your API key.', 'purrfect-match' ) . '</li>'
			/* translators: %s: the [purrfect_match] shortcode. */
			. '<li>' . sprintf( esc_html__( 'Add the %s shortcode to any page or post.', 'purrfect-match' ), $code( '[purrfect_match]' ) ) . '</li>'
			. '<li>' . esc_html__( 'Adjust the look, filters, and card options to taste.', 'purrfect-match' ) . '</li>'
			. '</ol>';

		$shortcode = '<p>' . esc_html__( 'Basic usage:', 'purrfect-match' ) . '</p>'
			. '<p>' . $code( '[purrfect_match]' ) . '</p>'
			. '<p>' . esc_html__( 'With per-instance overrides:', 'purrfect-match' ) . '</p>'
			. '<p>' . $code( '[purrfect_match type="dog" columns="4" limit="0"]' ) . '</p>'
			. '<p>' . esc_html__( 'Four-card recently published teaser:', 'purrfect-match' ) . '</p>'
			. '<p>' . $code( '[purrfect_match limit="4" per_page="4" columns="4" sort="newest"]' ) . '</p>'
			. '<ul>'
			. '<li>' . $code( 'organization' ) . ' — ' . esc_html__( 'display ID(s) or UUID(s), comma-separated.', 'purrfect-match' ) . '</li>'
			. '<li>' . $code( 'type' ) . ' — ' . esc_html__( 'cat, dog, rabbit, small-furry, bird, horse, barnyard, scales-fins-other; with Pawlytics, also any.', 'purrfect-match' ) . '</li>'
			. '<li>' . $code( 'status' ) . ' — ' . esc_html__( 'adoptable, adopted, found.', 'purrfect-match' ) . '</li>'
			. '<li>' . $code( 'sort' ) . ' — ' . esc_html__( 'default keeps the established order; newest puts the most recently published pets first (with Pawlytics, the most recently taken in).', 'purrfect-match' ) . '</li>'
			. '<li>' . $code( 'limit' ) . ' — ' . esc_html__( 'maximum pets to load (0 = all).', 'purrfect-match' ) . '</li>'
			. '<li>' . $code( 'per_page' ) . ' — ' . esc_html__( 'pets shown before “Load more” (0 = all at once; up to 100).', 'purrfect-match' ) . '</li>'
			. '<li>' . $code( 'columns' ) . ' — ' . esc_html__( 'desktop columns (2–4).', 'purrfect-match' ) . '</li>'
			. '<li>' . $code( 'featured' ) . ' — ' . esc_html__( 'Pawlytics only: newest, longest, foster or staff turns the Widget into a strip of that many pets (limit, default 4), with no filters.', 'purrfect-match' ) . '</li>'
			. '<li>' . $code( 'needs_foster' ) . ' — ' . esc_html__( 'Pawlytics only: 1 lists only the pets that need a foster home.', 'purrfect-match' ) . '</li>'
			. '<li>' . $code( 'hide_breed' ) . ', ' . $code( 'show_credit' ) . ', ' . $code( 'adoption_form_url' ) . ', ' . $code( 'title' ) . ', ' . $code( 'eyebrow' ) . ', ' . $code( 'subtitle' ) . ', ' . $code( 'brand' ) . ', ' . $code( 'org_name' ) . ', ' . $code( 'org_website' ) . ', ' . $code( 'adoptapet_url' ) . ', ' . $code( 'petfinder_member_url' ) . ' — ' . esc_html__( 'per-instance overrides of the matching settings.', 'purrfect-match' ) . '</li>'
			. '</ul>'
			. '<p>' . esc_html__( 'Other shortcodes:', 'purrfect-match' ) . '</p>'
			. '<ul>'
			. '<li>' . $code( '[purrfect_match_form type="foster"]' ) . ' — ' . esc_html__( 'an application form on its own (foster or adoption). Needs Applications.', 'purrfect-match' ) . '</li>'
			. '<li>' . $code( '[purrfect_match_adopted]' ) . ', ' . $code( '[purrfect_match_org]' ) . ', ' . $code( '[purrfect_match_stat show="adopted"]' ) . ' — ' . esc_html__( 'Pawlytics only: the Adopted gallery, your organization\'s details, and one live figure.', 'purrfect-match' ) . '</li>'
			. '</ul>';

		$settings = '<ul>'
			. '<li>' . esc_html__( 'Listing — where your pets come from, organization, animal type, status, how many pets to load and show per page, columns, and the adoption form link.', 'purrfect-match' ) . '</li>'
			. '<li>' . esc_html__( 'Appearance — heading copy, brand color, and card toggles (pet stories, location, age & size badge, plugin credit).', 'purrfect-match' ) . '</li>'
			. '<li>' . esc_html__( 'Performance — the optional shared cache (and its lifetime) and SEO structured data.', 'purrfect-match' ) . '</li>'
			. '<li>' . esc_html__( 'Applications — how visitors apply to adopt or foster, the question wording, who is emailed, and how long applications are kept. Deleting the plugin deletes every application, so export them first.', 'purrfect-match' ) . '</li>'
			. '<li>' . esc_html__( 'Fallback links — Adopt-a-Pet / Petfinder URLs shown if the live listings can’t load.', 'purrfect-match' ) . '</li>'
			. '<li>' . esc_html__( 'Advanced — endpoint and photo-CDN URLs; these rarely need changing.', 'purrfect-match' ) . '</li>'
			. '</ul>';

		/* translators: %s: the "Tools → Petfinder Explorer" menu path. */
		$explorer = '<p>' . sprintf( esc_html__( 'Use %s to run live queries against Petfinder from your site and discover the extra fields the API exposes — handy for checking what data is available.', 'purrfect-match' ), '<strong>' . esc_html__( 'Tools → Petfinder Explorer', 'purrfect-match' ) . '</strong>' ) . '</p>';

		$trouble = '<ul>'
			. '<li>' . esc_html__( 'Newly published pets not appearing? Cached results, including newest-first results, may lag by the configured cache lifetime.', 'purrfect-match' ) . '</li>'
			. '<li>' . esc_html__( 'No pets showing? Confirm your organization ID is correct and that the organization has adoptable pets.', 'purrfect-match' ) . '</li>'
			. '<li>' . esc_html__( 'Visitors told they have sent several applications? If your site is behind Cloudflare or another proxy, choose it under Applications.', 'purrfect-match' ) . '</li>'
			. '<li>' . esc_html__( 'Seeing the “taking a cat nap” message? The live listings could not load — set Fallback links so visitors can still reach your pets.', 'purrfect-match' ) . '</li>'
			. '<li>' . esc_html__( 'No stories on the cards? Your Petfinder data may not include descriptions; the widget falls back gracefully.', 'purrfect-match' ) . '</li>'
			. '<li>' . esc_html__( 'Changes not appearing? Give the shared cache time to refresh (or lower its lifetime) and clear your browser cache.', 'purrfect-match' ) . '</li>'
			. '</ul>';

		return array(
			array(
				'id'      => 'pm-quick-start',
				'title'   => __( 'Quick start', 'purrfect-match' ),
				'content' => $quick,
			),
			array(
				'id'      => 'pm-shortcode',
				'title'   => __( 'Shortcode & attributes', 'purrfect-match' ),
				'content' => $shortcode,
			),
			array(
				'id'      => 'pm-settings',
				'title'   => __( 'Settings reference', 'purrfect-match' ),
				'content' => $settings,
			),
			array(
				'id'      => 'pm-explorer',
				'title'   => __( 'Petfinder Explorer', 'purrfect-match' ),
				'content' => $explorer,
			),
			array(
				'id'      => 'pm-troubleshooting',
				'title'   => __( 'Troubleshooting', 'purrfect-match' ),
				'content' => $trouble,
			),
		);
	}

	/**
	 * Register native WordPress contextual Help tabs on the settings screen.
	 *
	 * @return void
	 */
	public function add_help_tabs() {
		$screen = get_current_screen();
		if ( ! $screen ) {
			return;
		}

		foreach ( $this->help_topics() as $topic ) {
			$screen->add_help_tab(
				array(
					'id'      => $topic['id'],
					'title'   => $topic['title'],
					'content' => '<div class="pm-help-tab">' . wp_kses_post( $topic['content'] ) . '</div>',
				)
			);
		}

		$screen->set_help_sidebar(
			'<p><strong>' . esc_html__( 'Purrfect Match', 'purrfect-match' ) . '</strong></p>'
			/* translators: %s: author link. */
			. '<p>' . sprintf( esc_html__( 'By %s', 'purrfect-match' ), '<a href="https://www.andrewmayes.com/" target="_blank" rel="noopener noreferrer">Andrew Mayes</a>' ) . '</p>'
		);
	}

	/**
	 * Render the inline "Help & Documentation" accordion on the settings page.
	 *
	 * @return void
	 */
	protected function render_help_section() {
		?>
		<div class="pm-admin-help">
			<h2 class="pm-admin-help-title"><span aria-hidden="true">📖</span> <?php esc_html_e( 'Help & Documentation', 'purrfect-match' ); ?></h2>
			<?php foreach ( $this->help_topics() as $i => $topic ) : ?>
				<details class="pm-help-item"<?php echo 0 === $i ? ' open' : ''; ?>>
					<summary><?php echo esc_html( $topic['title'] ); ?></summary>
					<div class="pm-help-body"><?php echo wp_kses_post( $topic['content'] ); ?></div>
				</details>
			<?php endforeach; ?>
		</div>
		<?php
	}

	/**
	 * Render the Petfinder Explorer tool page.
	 *
	 * @return void
	 */
	public function render_explorer_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$options       = self::get_options();
		$organizations = self::parse_organizations( $options['organization'] );
		$explorer_org  = $organizations ? $organizations[0] : '';
		$brand         = preg_match( '/^#[0-9a-fA-F]{6}$/', (string) $options['brand'] ) ? $options['brand'] : '#e93396';
		$on_brand      = self::brand_tokens( $brand )['contrast'];
		?>
		<div class="wrap pm-explorer" style="--pmx-brand: <?php echo esc_attr( $brand ); ?>; --pmx-on-brand: <?php echo esc_attr( $on_brand ); ?>;">
			<header class="pmx-hero">
				<div>
					<span class="pmx-eyebrow"><?php esc_html_e( 'Developer tool', 'purrfect-match' ); ?></span>
					<h1><?php esc_html_e( 'Petfinder Explorer', 'purrfect-match' ); ?></h1>
					<p class="pmx-intro"><?php esc_html_e( 'Run live GraphQL queries from your site and inspect the fields Petfinder exposes for each animal.', 'purrfect-match' ); ?></p>
				</div>
				<div class="pmx-context">
					<span><?php esc_html_e( 'Current context', 'purrfect-match' ); ?></span>
					<strong><?php echo $explorer_org ? esc_html( $explorer_org ) : esc_html__( 'No organization configured', 'purrfect-match' ); ?></strong>
					<small><?php echo esc_html( ucfirst( (string) $options['type'] ) ); ?></small>
				</div>
			</header>

			<div class="pmx-toolbar">
				<label for="pmx-endpoint"><?php esc_html_e( 'GraphQL endpoint', 'purrfect-match' ); ?></label>
				<input type="url" id="pmx-endpoint" class="pmx-endpoint regular-text code" value="<?php echo esc_attr( $options['api_base'] ); ?>" spellcheck="false" />
			</div>

			<div class="pmx-presets">
				<span class="pmx-presets-label"><?php esc_html_e( 'Start with a preset', 'purrfect-match' ); ?></span>
				<button type="button" class="button" data-preset="org" aria-pressed="false"><?php esc_html_e( 'Organization', 'purrfect-match' ); ?></button>
				<button type="button" class="button" data-preset="search" aria-pressed="false"><?php esc_html_e( 'Animal search', 'purrfect-match' ); ?></button>
				<button type="button" class="button" data-preset="attrs" aria-pressed="false"><?php esc_html_e( 'Animal attributes', 'purrfect-match' ); ?></button>
				<button type="button" class="button" data-preset="introspect" aria-pressed="false"><?php esc_html_e( 'Schema introspection', 'purrfect-match' ); ?></button>
				<button type="button" class="button button-primary" id="pmx-discover"><?php esc_html_e( 'Discover extra fields', 'purrfect-match' ); ?></button>
			</div>

			<div class="pmx-cols">
				<div class="pmx-pane">
					<div class="pmx-pane-head"><strong><?php esc_html_e( 'Request', 'purrfect-match' ); ?></strong><span><?php esc_html_e( 'Ctrl/⌘ + Enter to run', 'purrfect-match' ); ?></span></div>
					<label class="pmx-lbl" for="pmx-query"><?php esc_html_e( 'GraphQL query', 'purrfect-match' ); ?></label>
					<textarea id="pmx-query" dir="ltr" spellcheck="false"></textarea>
					<label class="pmx-lbl" for="pmx-vars"><?php esc_html_e( 'Variables (JSON)', 'purrfect-match' ); ?></label>
					<textarea id="pmx-vars" dir="ltr" spellcheck="false">{}</textarea>
					<div class="pmx-run-row">
						<button type="button" class="button button-primary pmx-run" id="pmx-run"><?php esc_html_e( 'Run query', 'purrfect-match' ); ?></button>
						<span class="pmx-status" id="pmx-status" role="status" aria-live="polite" aria-atomic="true"><?php esc_html_e( 'Ready', 'purrfect-match' ); ?></span>
					</div>
				</div>
				<div class="pmx-pane">
					<div class="pmx-pane-head"><strong id="pmx-response-label"><?php esc_html_e( 'Response', 'purrfect-match' ); ?></strong><span><?php esc_html_e( 'Formatted JSON', 'purrfect-match' ); ?></span></div>
					<pre id="pmx-out" dir="ltr" role="region" aria-labelledby="pmx-response-label" aria-busy="false" tabindex="0"><?php esc_html_e( 'Choose a preset, then run the query.', 'purrfect-match' ); ?></pre>
				</div>
			</div>

			<div class="pmx-tip">
				<strong><?php esc_html_e( 'Tip', 'purrfect-match' ); ?></strong>
				<?php esc_html_e( '“Discover extra fields” resolves your configured organization and probes optional animal fields such as descriptions, photos, videos, and attributes.', 'purrfect-match' ); ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Register the single option with a sanitizing callback and the fields UI.
	 *
	 * @return void
	 */
	public function register_settings() {
		register_setting(
			self::PAGE,
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
				'default'           => self::defaults(),
			)
		);

		add_settings_section(
			'pm_section_listing',
			__( 'Listing', 'purrfect-match' ),
			array( $this, 'section_listing_intro' ),
			self::PAGE
		);

		$listing_fields = array(
			'listing_source' => array( __( 'Listing source', 'purrfect-match' ), 'listing_source', __( 'Where your pets come from. Petfinder (the default) loads them in each visitor\'s browser. Pawlytics reads your own Pawlytics records from this server with your API key and keeps them on this site.', 'purrfect-match' ) ),
			'pawlytics_key'  => array( __( 'Pawlytics API key', 'purrfect-match' ), 'secret', __( 'Only for the Pawlytics source. Stored on this site and never shown again, shown to visitors or sent anywhere but Pawlytics. You can instead set PURRFECT_MATCH_PAWLYTICS_KEY in wp-config.php.', 'purrfect-match' ) ),
			'pet_page_base'  => array( __( 'Pet page address', 'purrfect-match' ), 'text', __( 'Only for the Pawlytics source: the first part of each Pet\'s page address, e.g. "pets" gives /pets/name-a1b2c3/. Letters, numbers and dashes.', 'purrfect-match' ) ),
			'organization' => array( __( 'Petfinder organization ID(s)', 'purrfect-match' ), 'text', __( 'Your Petfinder display ID (e.g. XY1234) or UUID. Separate multiple with commas.', 'purrfect-match' ) ),
			'type'         => array( __( 'Animal type', 'purrfect-match' ), 'type', __( 'Which kind of animal to list. Pawlytics can list every kind together: choose Any.', 'purrfect-match' ) ),
			'status'       => array( __( 'Adoption status', 'purrfect-match' ), 'status', '' ),
			'limit'        => array( __( 'Maximum pets to load', 'purrfect-match' ), 'number', __( 'Leave at 0 to always show every adoptable pet (recommended — no need to update it as your numbers change). Set a number only to cap it.', 'purrfect-match' ) ),
			'per_page'     => array( __( 'Pets per page', 'purrfect-match' ), 'number', __( 'How many to show before “Load more” (set 0 to show all at once).', 'purrfect-match' ) ),
			'columns'      => array( __( 'Columns (desktop)', 'purrfect-match' ), 'columns', '' ),
			'hide_breed'   => array( __( 'Hide breed', 'purrfect-match' ), 'checkbox', __( 'Hide the breed name and the breed filter.', 'purrfect-match' ) ),
			'adoption_form_url' => array( __( 'Adoption form URL', 'purrfect-match' ), 'url', __( 'Optional. Adds an “Apply to adopt” button to each pet, linking here with ?pet=Name&pet_id=… so your form can prefill which pet. With Applications on, set "Hosted form prefill field" to fill a named field too.', 'purrfect-match' ) ),
		);

		$this->add_fields( 'pm_section_listing', $listing_fields );

		add_settings_section(
			'pm_section_appearance',
			__( 'Appearance & copy', 'purrfect-match' ),
			'__return_false',
			self::PAGE
		);

		$appearance_fields = array(
			'title'       => array( __( 'Heading', 'purrfect-match' ), 'text', '' ),
			'eyebrow'     => array( __( 'Eyebrow label', 'purrfect-match' ), 'text', __( 'Small label above the heading.', 'purrfect-match' ) ),
			'subtitle'    => array( __( 'Subheading', 'purrfect-match' ), 'text', '' ),
			'show_bios'     => array( __( 'Show pet stories', 'purrfect-match' ), 'checkbox', __( 'Show each pet’s story/description — flip the card to read it — when Petfinder provides one.', 'purrfect-match' ) ),
			'show_location' => array( __( 'Show location', 'purrfect-match' ), 'checkbox', __( 'Show the location / organization line on each card.', 'purrfect-match' ) ),
			'show_badge'    => array( __( 'Show age & size badge', 'purrfect-match' ), 'checkbox', __( 'Show the “age • size” badge on each pet’s photo.', 'purrfect-match' ) ),
			'show_credit'   => array( __( 'Show plugin credit', 'purrfect-match' ), 'checkbox', __( 'Show a small “Plugin by Andrew Mayes” credit in the widget footer.', 'purrfect-match' ) ),
			'brand'       => array( __( 'Brand color', 'purrfect-match' ), 'color', __( 'Accent color for buttons, chips, and cards.', 'purrfect-match' ) ),
			'org_name'    => array( __( 'Organization name', 'purrfect-match' ), 'text', '' ),
			'org_website' => array( __( 'Organization website', 'purrfect-match' ), 'url', '' ),
		);

		$this->add_fields( 'pm_section_appearance', $appearance_fields );

		add_settings_section(
			'pm_section_fallback',
			__( 'Fallback links', 'purrfect-match' ),
			array( $this, 'section_fallback_intro' ),
			self::PAGE
		);

		$fallback_fields = array(
			'adoptapet_url'        => array( __( 'Adopt-a-Pet shelter URL', 'purrfect-match' ), 'url', __( 'Your Adopt-a-Pet listing page.', 'purrfect-match' ) ),
			'petfinder_member_url' => array( __( 'Petfinder member URL', 'purrfect-match' ), 'url', __( 'Your public Petfinder shelter page.', 'purrfect-match' ) ),
		);

		$this->add_fields( 'pm_section_fallback', $fallback_fields );

		add_settings_section(
			'pm_section_performance',
			__( 'Performance', 'purrfect-match' ),
			array( $this, 'section_performance_intro' ),
			self::PAGE
		);

		$performance_fields = array(
			'server_cache'  => array( __( 'Shared cache', 'purrfect-match' ), 'checkbox', __( 'Serve a cached copy of the listings from this site so visitors don’t each call Petfinder. Refreshed automatically when a logged-in editor/admin views a page with the widget.', 'purrfect-match' ) ),
			'cache_minutes' => array( __( 'Cache lifetime (minutes)', 'purrfect-match' ), 'number', __( 'How long a cached copy stays fresh before it’s refreshed.', 'purrfect-match' ) ),
			'seo'           => array( __( 'SEO structured data', 'purrfect-match' ), 'checkbox', __( 'Output Schema.org data (your shelter as an AnimalShelter, plus a pet ItemList; with Pawlytics, each Pet page as well, and its photo for shared links) to help search engines and AI assistants understand your listings.', 'purrfect-match' ) ),
		);

		$this->add_fields( 'pm_section_performance', $performance_fields );

		add_settings_section(
			'pm_section_applications',
			__( 'Applications', 'purrfect-match' ),
			array( $this, 'section_applications_intro' ),
			self::PAGE
		);

		$applications_fields = array(
			'applications'                => array( __( 'Applications', 'purrfect-match' ), 'checkbox', __( 'Control how visitors apply for pets. Off by default; with it off, the widget works exactly as before. Tick to see the settings.', 'purrfect-match' ) ),
			'adoption_form_mode'          => array( __( 'Adoption form', 'purrfect-match' ), 'form_mode', __( 'Off pauses applications and shows your message. Link sends visitors to your Adoption form URL. Built-in opens a step-by-step application in the Widget and keeps each one as a private Application on this site.', 'purrfect-match' ) ),
			'listing_page'                => array( __( 'Listing page', 'purrfect-match' ), 'page', __( 'Pawlytics with the Built-in Adoption form only. The page with your main [purrfect_match] list. "Apply to adopt" on a pet\'s own page opens the form there, with that pet picked. Without it, those pages have no Apply button.', 'purrfect-match' ) ),
			'shortlist_cap'               => array( __( 'Pets per adoption application', 'purrfect-match' ), 'number', __( 'The most pets one adoption application can include. A foster application names one pet at most.', 'purrfect-match' ) ),
			'applications_paused_message' => array( __( 'Adoption paused message', 'purrfect-match' ), 'text', __( 'Shown instead of Apply while the Adoption form is Off.', 'purrfect-match' ) ),
			'adoption_prefill_param'      => array( __( 'Hosted form prefill field', 'purrfect-match' ), 'text', __( 'Link mode only. The query parameter your form uses to prefill a field, e.g. prefill_Pets for an Airtable field named Pets, or entry.1234567 for Google Forms. Apply then fills it with the selected pets, as "Name (ID 123), …". Leave empty to open the form unprefilled.', 'purrfect-match' ) ),
			'pending_locked'              => array( __( 'Adoption pending', 'purrfect-match' ), 'checkbox', __( 'Pets with an approved adoption application show "Adoption pending". Tick to also stop visitors selecting them; otherwise they can still apply (as a backup).', 'purrfect-match' ) ),
			'adoption_wording'            => array( __( 'Adoption questions', 'purrfect-match' ), 'wording', __( 'Change how each question in the built-in Adoption form is worded. Leave a box empty to keep the default (shown in grey). Questions and choices themselves can\'t be added or removed.', 'purrfect-match' ) ),
			'application_retention_days'  => array( __( 'Keep closed applications for (days)', 'purrfect-match' ), 'number', __( 'Approved, declined and withdrawn applications are deleted automatically this many days after they were closed (30 to 3650).', 'purrfect-match' ) ),
			'adoption_recipients'         => array( __( 'Email new Adoption applications to', 'purrfect-match' ), 'text', __( 'Up to 5 addresses, separated by commas. Empty: the site admin email. Emails name the applicant and pets and link here; the answers stay on this site.', 'purrfect-match' ) ),
			'visitor_address'             => array( __( 'Site is behind a proxy', 'purrfect-match' ), 'address', __( 'Built-in forms take 10 applications an hour from one address. Behind Cloudflare or another proxy, every visitor can look like the same address, so one busy hour blocks everyone. Choose your proxy only if you use one: otherwise a visitor could fake an address to get past the limit.', 'purrfect-match' ) ),
			'foster_form_mode'            => array( __( 'Foster form', 'purrfect-match' ), 'form_mode', __( 'Off pauses foster applications and shows the Foster paused message. Link sends visitors to your Foster form URL. Built-in shows a step-by-step application on this site and keeps each one as a private Application. A foster application can name one pet, or none.', 'purrfect-match' ) ),
			'foster_form_url'             => array( __( 'Foster form URL', 'purrfect-match' ), 'url', __( 'Link mode only. Your hosted foster form, opened with ?pet=Name&pet_id=… when a visitor offers to foster a particular pet.', 'purrfect-match' ) ),
			'foster_prefill_param'        => array( __( 'Foster form prefill field', 'purrfect-match' ), 'text', __( 'Link mode only. As the Adoption prefill field, for your foster form. Leave empty to open the form unprefilled.', 'purrfect-match' ) ),
			'foster_paused_message'       => array( __( 'Foster paused message', 'purrfect-match' ), 'text', __( 'Shown instead of the foster form while the Foster form is Off.', 'purrfect-match' ) ),
			'foster_wording'              => array( __( 'Foster questions', 'purrfect-match' ), 'wording', __( 'Change how each question in the built-in Foster form is worded. Leave a box empty to keep the default (shown in grey). Questions and choices themselves can\'t be added or removed.', 'purrfect-match' ) ),
			'foster_recipients'           => array( __( 'Email new Foster applications to', 'purrfect-match' ), 'text', __( 'Up to 5 addresses, separated by commas. Empty: the site admin email.', 'purrfect-match' ) ),
		);

		$this->add_fields( 'pm_section_applications', $applications_fields );

		add_settings_section(
			'pm_section_advanced',
			__( 'Advanced', 'purrfect-match' ),
			array( $this, 'section_advanced_intro' ),
			self::PAGE
		);

		$advanced_fields = array(
			'api_base'      => array( __( 'GraphQL endpoint', 'purrfect-match' ), 'url', '' ),
			's3_url'        => array( __( 'Photo CDN base URL', 'purrfect-match' ), 'url', '' ),
			'petfinder_url' => array( __( 'Petfinder base URL', 'purrfect-match' ), 'url', '' ),
		);

		$this->add_fields( 'pm_section_advanced', $advanced_fields );
	}

	/**
	 * Register a section's fields, all rendered by render_field().
	 *
	 * @param string $section Settings section ID.
	 * @param array  $fields  key => array( label, field type, description ).
	 * @return void
	 */
	private function add_fields( $section, array $fields ) {
		foreach ( $fields as $key => $cfg ) {
			$args = array(
				'key'       => $key,
				'type'      => $cfg[1],
				'desc'      => $cfg[2],
				'label_for' => 'pm_' . $key,
				'class'     => 'pm-field-row pm-field-row--' . sanitize_html_class( $cfg[1] ),
			);
			if ( 'wording' === $cfg[1] ) {
				unset( $args['label_for'] ); // A group of fieldsets: no single control to label.
			}
			add_settings_field( 'pm_' . $key, $cfg[0], array( $this, 'render_field' ), self::PAGE, $section, $args );
		}
	}

	/**
	 * Listing section intro copy.
	 *
	 * @return void
	 */
	public function section_listing_intro() {
		echo '<p>' . esc_html__( 'Enter your Petfinder organization ID, then add the shortcode below to any page or post.', 'purrfect-match' ) . '</p>';
		echo '<p>' . esc_html__( 'Your organization ID is the short code in your Petfinder shelter URL — for example, the "XY1234" in petfinder.com/member/us/fl/.../XY1234. A UUID also works.', 'purrfect-match' ) . '</p>';
		echo '<p><code>[purrfect_match]</code></p>';
	}

	/**
	 * Fallback section intro copy.
	 *
	 * @return void
	 */
	public function section_fallback_intro() {
		echo '<p>' . esc_html__( 'If the live listings ever fail to load, the widget can point visitors to your other adoption pages instead. Leave blank to just show a “try again” message.', 'purrfect-match' ) . '</p>';
	}

	/**
	 * Performance section intro copy.
	 *
	 * @return void
	 */
	public function section_performance_intro() {
		echo '<p>' . esc_html__( 'Petfinder can’t be queried from the server, so listings load in the browser. The shared cache lets the first logged-in editor’s visit save a copy here that all visitors then read — fewer calls to Petfinder, faster loads.', 'purrfect-match' ) . '</p>';
	}

	/**
	 * Applications section intro copy.
	 *
	 * @return void
	 */
	public function section_applications_intro() {
		echo '<p>' . esc_html__( 'Choose how visitors apply for pets, and pause applications when you need to.', 'purrfect-match' ) . '</p>';
	}

	/**
	 * Advanced section intro copy.
	 *
	 * @return void
	 */
	public function section_advanced_intro() {
		echo '<p>' . esc_html__( 'Defaults match the public Petfinder widget. Only change these if you know what you are doing.', 'purrfect-match' ) . '</p>';
	}

	/**
	 * Render a single settings field.
	 *
	 * @param array $args Field args: key, type, desc.
	 * @return void
	 */
	public function render_field( $args ) {
		$options = self::get_options();
		$key     = $args['key'];
		$type    = $args['type'];
		$value   = isset( $options[ $key ] ) ? $options[ $key ] : '';
		$name    = self::OPTION . '[' . $key . ']';
		$id      = 'pm_' . $key;
		$desc_id = $id . '_description';
		$describedby = ! empty( $args['desc'] ) ? ' aria-describedby="' . esc_attr( $desc_id ) . '"' : '';

		switch ( $type ) {
			case 'checkbox':
				printf(
					'<label class="pm-toggle"><input type="checkbox" id="%1$s" name="%2$s" value="1" %3$s%5$s /><span class="pm-toggle-track" aria-hidden="true"><span class="pm-toggle-thumb"></span></span><span class="pm-toggle-label">%4$s</span></label>',
					esc_attr( $id ),
					esc_attr( $name ),
					checked( ! empty( $value ), true, false ),
					esc_html__( 'Enabled', 'purrfect-match' ),
					$describedby // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Attribute is assembled from an escaped internal ID.
				);
				break;

			case 'number':
				// key => array( min, max ); anything unlisted is 1–100.
				$bounds     = array(
					'limit'                      => array( 0, 1000 ),
					'per_page'                   => array( 0, 100 ),
					'cache_minutes'              => array( 1, 1440 ),
					'shortlist_cap'              => array( 1, self::SHORTLIST_CAP_MAX ),
					'application_retention_days' => array( self::RETENTION_MIN, self::RETENTION_MAX ),
				);
				list( $min, $max ) = isset( $bounds[ $key ] ) ? $bounds[ $key ] : array( 1, 100 );
				printf(
					'<input type="number" min="' . (int) $min . '" max="' . (int) $max . '" step="1" id="%1$s" name="%2$s" value="%3$s" class="small-text"%4$s />',
					esc_attr( $id ),
					esc_attr( $name ),
					esc_attr( $value ),
					$describedby // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Attribute is assembled from an escaped internal ID.
				);
				break;

			case 'color':
				printf(
					'<div class="pm-color-control"><input type="text" id="%1$s" name="%2$s" value="%3$s" class="regular-text pm-color-text" placeholder="#e93396"%5$s /><input type="color" id="%1$s_picker" class="pm-color-picker" value="%4$s" data-color-target="%1$s" aria-label="%6$s" /></div>',
					esc_attr( $id ),
					esc_attr( $name ),
					esc_attr( $value ),
					esc_attr( preg_match( '/^#[0-9a-fA-F]{6}$/', (string) $value ) ? $value : '#e93396' ),
					$describedby, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Attribute is assembled from an escaped internal ID.
					esc_attr__( 'Choose brand color', 'purrfect-match' )
				);
				break;

			case 'url':
				printf(
					'<input type="url" id="%1$s" name="%2$s" value="%3$s" class="regular-text code"%4$s />',
					esc_attr( $id ),
					esc_attr( $name ),
					esc_attr( $value ),
					$describedby // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Attribute is assembled from an escaped internal ID.
				);
				break;

			case 'type':
				$choices = array(
					'any'              => __( 'Any (Pawlytics only)', 'purrfect-match' ),
					'cat'              => __( 'Cats', 'purrfect-match' ),
					'dog'              => __( 'Dogs', 'purrfect-match' ),
					'rabbit'           => __( 'Rabbits', 'purrfect-match' ),
					'small-furry'      => __( 'Small & furry', 'purrfect-match' ),
					'bird'             => __( 'Birds', 'purrfect-match' ),
					'horse'            => __( 'Horses', 'purrfect-match' ),
					'barnyard'         => __( 'Barnyard', 'purrfect-match' ),
					'scales-fins-other' => __( 'Scales, fins & other', 'purrfect-match' ),
				);
				$this->render_select( $id, $name, $choices, $value, $describedby );
				break;

			case 'status':
				$choices = array(
					'adoptable' => __( 'Adoptable', 'purrfect-match' ),
					'adopted'   => __( 'Adopted', 'purrfect-match' ),
					'found'     => __( 'Found', 'purrfect-match' ),
				);
				$this->render_select( $id, $name, $choices, $value, $describedby );
				break;

			case 'wording':
				$this->render_wording( substr( $key, 0, -strlen( '_wording' ) ), is_array( $value ) ? $value : array(), ! empty( $args['desc'] ) ? $desc_id : '' );
				if ( ! empty( $args['desc'] ) ) {
					echo '<p class="description" id="' . esc_attr( $desc_id ) . '">' . esc_html( $args['desc'] ) . '</p>';
				}
				return;

			case 'listing_source':
				$this->render_select(
					$id,
					$name,
					array(
						'petfinder' => __( 'Petfinder', 'purrfect-match' ),
						'pawlytics' => __( 'Pawlytics', 'purrfect-match' ),
					),
					(string) $value,
					$describedby
				);
				break;

			case 'address':
				$this->render_select(
					$id,
					$name,
					array(
						''           => __( 'No proxy (use the connection\'s address)', 'purrfect-match' ),
						'cloudflare' => __( 'Cloudflare (CF-Connecting-IP)', 'purrfect-match' ),
						'real-ip'    => __( 'Host or nginx proxy (X-Real-IP)', 'purrfect-match' ),
						'forwarded'  => __( 'Other proxy or load balancer (X-Forwarded-For)', 'purrfect-match' ),
					),
					(string) $value,
					$describedby
				);
				if ( '' === (string) $value && ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) {
					echo '<p class="description"><strong>' . esc_html__( 'This page reached your site through Cloudflare, so Cloudflare is probably the right choice.', 'purrfect-match' ) . '</strong></p>';
				}
				break;

			case 'page':
				$select = (string) wp_dropdown_pages(
					array(
						'echo'              => 0,
						'id'                => esc_attr( $id ),
						'name'              => esc_attr( $name ),
						'selected'          => (int) $value,
						'show_option_none'  => esc_html__( '— None —', 'purrfect-match' ),
						'option_none_value' => '0',
					)
				);
				if ( '' === $select ) {
					echo '<em id="' . esc_attr( $id ) . '">' . esc_html__( 'Publish a page first, then choose it here.', 'purrfect-match' ) . '</em>';
				} else {
					echo preg_replace( '/^\s*<select /', '<select' . $describedby . ' ', $select, 1 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Core markup; the attribute is assembled from an escaped internal ID.
				}
				break;

			case 'secret':
				Purrfect_Match_Pawlytics::render_key_field( $id, $name, $describedby );
				break;

			case 'form_mode':
				$choices = array(
					self::FORM_MODE_OFF     => __( 'Off (paused)', 'purrfect-match' ),
					self::FORM_MODE_LINK    => __( 'Link to a hosted form', 'purrfect-match' ),
					self::FORM_MODE_BUILTIN => __( 'Built-in form on this site', 'purrfect-match' ),
				);
				$this->render_select( $id, $name, $choices, $value, $describedby );
				break;

			case 'columns':
				$choices = array(
					'2' => __( '2 columns', 'purrfect-match' ),
					'3' => __( '3 columns', 'purrfect-match' ),
					'4' => __( '4 columns', 'purrfect-match' ),
				);
				$this->render_select( $id, $name, $choices, (string) $value, $describedby );
				break;

			case 'text':
			default:
				printf(
					'<input type="text" id="%1$s" name="%2$s" value="%3$s" class="regular-text"%4$s />',
					esc_attr( $id ),
					esc_attr( $name ),
					esc_attr( $value ),
					$describedby // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Attribute is assembled from an escaped internal ID.
				);
				break;
		}

		if ( ! empty( $args['desc'] ) ) {
			echo '<p class="description" id="' . esc_attr( $desc_id ) . '">' . esc_html( $args['desc'] ) . '</p>';
		}
	}

	/**
	 * Render a <select> element.
	 *
	 * @param string $id      Element id.
	 * @param string $name    Element name.
	 * @param array  $choices value => label.
	 * @param string $current     Current value.
	 * @param string $describedby Optional pre-escaped aria-describedby attribute.
	 * @return void
	 */
	protected function render_select( $id, $name, $choices, $current, $describedby = '' ) {
		printf(
			'<select id="%1$s" name="%2$s"%3$s>',
			esc_attr( $id ),
			esc_attr( $name ),
			$describedby // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Attribute is assembled from an escaped internal ID.
		);
		foreach ( $choices as $val => $label ) {
			printf(
				'<option value="%1$s" %2$s>%3$s</option>',
				esc_attr( $val ),
				selected( (string) $current, (string) $val, false ),
				esc_html( $label )
			);
		}
		echo '</select>';
	}

	/**
	 * Sanitize all option values before saving.
	 *
	 * @param array $input Raw input.
	 * @return array
	 */
	public function sanitize( $input ) {
		$input    = is_array( $input ) ? $input : array();
		$defaults = self::defaults();
		$out      = array();

		// Organization: comma-separated list of display IDs / UUIDs.
		$out['organization'] = implode( ', ', self::parse_organizations( isset( $input['organization'] ) ? $input['organization'] : '' ) );

		// Constrained selects.
		$out['listing_source'] = isset( $input['listing_source'] ) && is_string( $input['listing_source'] ) && in_array( $input['listing_source'], self::listing_sources(), true ) ? $input['listing_source'] : $defaults['listing_source'];
		$out['pawlytics_key']  = self::sanitize_pawlytics_key( $input );
		$base                  = isset( $input['pet_page_base'] ) && is_string( $input['pet_page_base'] ) ? sanitize_title( $input['pet_page_base'] ) : '';
		$out['pet_page_base']  = '' !== $base ? $base : $defaults['pet_page_base'];
		$out['type']   = in_array( ( isset( $input['type'] ) ? $input['type'] : '' ), self::allowed_types( $out['listing_source'] ), true ) ? $input['type'] : $defaults['type'];
		$out['status'] = in_array( ( isset( $input['status'] ) ? $input['status'] : '' ), self::allowed_statuses(), true ) ? $input['status'] : $defaults['status'];

		// Numbers. limit 0 = "all" (fetch everything, bounded by a safety ceiling).
		$out['limit'] = isset( $input['limit'] ) ? min( 1000, absint( $input['limit'] ) ) : $defaults['limit'];

		// Per page: 0 is allowed and means "show all at once".
		$out['per_page'] = isset( $input['per_page'] ) ? min( 100, absint( $input['per_page'] ) ) : $defaults['per_page'];

		$columns        = isset( $input['columns'] ) ? absint( $input['columns'] ) : $defaults['columns'];
		$out['columns'] = max( 2, min( 4, $columns ) );

		// Checkboxes.
		$out['hide_breed']   = empty( $input['hide_breed'] ) ? 0 : 1;
		$out['show_bios']     = empty( $input['show_bios'] ) ? 0 : 1;
		$out['show_location'] = empty( $input['show_location'] ) ? 0 : 1;
		$out['show_badge']    = empty( $input['show_badge'] ) ? 0 : 1;
		$out['show_credit']   = empty( $input['show_credit'] ) ? 0 : 1;
		$out['seo']          = empty( $input['seo'] ) ? 0 : 1;
		$out['server_cache'] = empty( $input['server_cache'] ) ? 0 : 1;

		// Applications module.
		$out['applications']                = empty( $input['applications'] ) ? 0 : 1;
		$out['pending_locked']              = empty( $input['pending_locked'] ) ? 0 : 1;
		$prefill                            = isset( $input['adoption_prefill_param'] ) && is_scalar( $input['adoption_prefill_param'] ) ? sanitize_text_field( (string) $input['adoption_prefill_param'] ) : '';
		$out['adoption_prefill_param']      = trim( mb_substr( $prefill, 0, 100 ) ); // Cut, then trim; encoded where used.
		$address                            = isset( $input['visitor_address'] ) && is_scalar( $input['visitor_address'] ) ? (string) $input['visitor_address'] : '';
		$out['visitor_address']             = array_key_exists( $address, self::ADDRESS_HEADERS ) ? $address : '';
		$out['listing_page']                = isset( $input['listing_page'] ) && is_scalar( $input['listing_page'] ) ? absint( $input['listing_page'] ) : 0;
		$mode                               = isset( $input['adoption_form_mode'] ) && is_scalar( $input['adoption_form_mode'] ) ? (string) $input['adoption_form_mode'] : '';
		$out['adoption_form_mode']          = in_array( $mode, self::form_modes(), true ) ? $mode : $defaults['adoption_form_mode'];
		$out['shortlist_cap']               = isset( $input['shortlist_cap'] ) ? max( 1, min( self::SHORTLIST_CAP_MAX, absint( $input['shortlist_cap'] ) ) ) : $defaults['shortlist_cap'];
		$paused                             = isset( $input['applications_paused_message'] ) ? sanitize_text_field( $input['applications_paused_message'] ) : '';
		$out['applications_paused_message'] = '' !== $paused ? $paused : $defaults['applications_paused_message'];
		$out['application_retention_days']  = isset( $input['application_retention_days'] ) ? max( self::RETENTION_MIN, min( self::RETENTION_MAX, absint( $input['application_retention_days'] ) ) ) : $defaults['application_retention_days'];
		$out['adoption_wording']            = self::sanitize_wording( Purrfect_Match_Questions::TYPE_ADOPTION, isset( $input['adoption_wording'] ) ? $input['adoption_wording'] : array() );
		$out['adoption_recipients']         = implode( ', ', self::parse_recipients( isset( $input['adoption_recipients'] ) ? $input['adoption_recipients'] : '' ) );

		// Foster: each setting cleaned exactly as its Adoption counterpart.
		$prefill                      = isset( $input['foster_prefill_param'] ) && is_scalar( $input['foster_prefill_param'] ) ? sanitize_text_field( (string) $input['foster_prefill_param'] ) : '';
		$out['foster_prefill_param']  = trim( mb_substr( $prefill, 0, 100 ) );
		$mode                         = isset( $input['foster_form_mode'] ) && is_scalar( $input['foster_form_mode'] ) ? (string) $input['foster_form_mode'] : '';
		$out['foster_form_mode']      = in_array( $mode, self::form_modes(), true ) ? $mode : $defaults['foster_form_mode'];
		$out['foster_form_url']       = esc_url_raw( isset( $input['foster_form_url'] ) && is_scalar( $input['foster_form_url'] ) ? (string) $input['foster_form_url'] : $defaults['foster_form_url'] );
		$paused                       = isset( $input['foster_paused_message'] ) ? sanitize_text_field( $input['foster_paused_message'] ) : '';
		$out['foster_paused_message'] = '' !== $paused ? $paused : $defaults['foster_paused_message'];
		$out['foster_wording']        = self::sanitize_wording( Purrfect_Match_Questions::TYPE_FOSTER, isset( $input['foster_wording'] ) ? $input['foster_wording'] : array() );
		$out['foster_recipients']     = implode( ', ', self::parse_recipients( isset( $input['foster_recipients'] ) ? $input['foster_recipients'] : '' ) );

		// Cache lifetime (minutes).
		$cache_minutes        = isset( $input['cache_minutes'] ) ? absint( $input['cache_minutes'] ) : $defaults['cache_minutes'];
		$out['cache_minutes'] = max( 1, min( 1440, $cache_minutes ) );

		// Text copy.
		$out['title']    = sanitize_text_field( isset( $input['title'] ) ? $input['title'] : $defaults['title'] );
		$out['eyebrow']  = sanitize_text_field( isset( $input['eyebrow'] ) ? $input['eyebrow'] : $defaults['eyebrow'] );
		$out['subtitle'] = sanitize_text_field( isset( $input['subtitle'] ) ? $input['subtitle'] : $defaults['subtitle'] );
		$out['org_name'] = sanitize_text_field( isset( $input['org_name'] ) ? $input['org_name'] : $defaults['org_name'] );

		// Brand color (hex).
		$brand         = isset( $input['brand'] ) ? sanitize_text_field( $input['brand'] ) : $defaults['brand'];
		$out['brand']  = preg_match( '/^#[0-9a-fA-F]{6}$/', $brand ) ? $brand : $defaults['brand'];

		// URLs.
		$out['org_website']          = esc_url_raw( isset( $input['org_website'] ) ? $input['org_website'] : $defaults['org_website'] );
		$out['adoption_form_url']    = esc_url_raw( isset( $input['adoption_form_url'] ) ? $input['adoption_form_url'] : $defaults['adoption_form_url'] );
		$out['adoptapet_url']        = esc_url_raw( isset( $input['adoptapet_url'] ) ? $input['adoptapet_url'] : $defaults['adoptapet_url'] );
		$out['petfinder_member_url'] = esc_url_raw( isset( $input['petfinder_member_url'] ) ? $input['petfinder_member_url'] : $defaults['petfinder_member_url'] );
		$out['api_base']             = esc_url_raw( isset( $input['api_base'] ) ? $input['api_base'] : $defaults['api_base'] );
		$out['s3_url']               = esc_url_raw( isset( $input['s3_url'] ) ? $input['s3_url'] : $defaults['s3_url'] );
		$out['petfinder_url']        = esc_url_raw( isset( $input['petfinder_url'] ) ? $input['petfinder_url'] : $defaults['petfinder_url'] );
		foreach ( array( 'api_base', 's3_url', 'petfinder_url' ) as $endpoint ) {
			if ( '' === $out[ $endpoint ] ) {
				$out[ $endpoint ] = $defaults[ $endpoint ];
			}
		}
		$out['s3_url'] = trailingslashit( $out['s3_url'] );

		// Reset the in-process cache so the new values are used immediately.
		self::$cache = array();

		return $out;
	}

	/**
	 * Render each registered settings section wrapped in its own card, instead
	 * of the default flat Settings API output. This is robust regardless of how
	 * much intro markup a section prints.
	 *
	 * @return void
	 */
	protected function render_sections_as_cards() {
		global $wp_settings_sections, $wp_settings_fields;

		if ( ! isset( $wp_settings_sections[ self::PAGE ] ) ) {
			return;
		}

		foreach ( (array) $wp_settings_sections[ self::PAGE ] as $section ) {
			$section_slug = str_replace( 'pm_section_', '', $section['id'] );
			echo '<section class="pm-card-section pm-card-section--' . esc_attr( sanitize_html_class( $section_slug ) ) . '" id="' . esc_attr( $section['id'] ) . '">';

			if ( ! empty( $section['title'] ) ) {
				echo '<h2 class="pm-card-section-title">' . esc_html( $section['title'] ) . '</h2>';
			}

			if ( ! empty( $section['callback'] ) ) {
				echo '<div class="pm-card-section-intro">';
				call_user_func( $section['callback'], $section );
				echo '</div>';
			}

			if ( isset( $wp_settings_fields[ self::PAGE ][ $section['id'] ] ) ) {
				echo '<table class="form-table" role="presentation">';
				do_settings_fields( self::PAGE, $section['id'] );
				echo '</table>';
			}

			echo '</section>';
		}
	}

	/**
	 * Foreground colors tried on the brand color, in order: the preferred
	 * near-black/near-white pair, then near-pure endpoints used only if the
	 * pair can't reach WCAG AA (4.5:1) on a mid-tone brand. Shared with the
	 * settings screen's live preview (admin.js) via PM_ADMIN.onBrand.
	 */
	const ON_BRAND_CANDIDATES = array(
		'primary'  => array( '#1b1714', '#fffdf9' ),
		'fallback' => array( '#050403', '#fffefa' ),
	);

	/**
	 * The Brand color as inline CSS custom properties, for markup printed
	 * outside a Widget. A stored value that isn't a hex color uses the default.
	 *
	 * @return string CSS declarations (escape where printed).
	 */
	public static function brand_style() {
		$options = self::get_options();
		$hex     = preg_match( '/^#[0-9a-fA-F]{6}$/', (string) $options['brand'] ) ? (string) $options['brand'] : self::defaults()['brand'];
		$tokens  = self::brand_tokens( $hex );
		return '--pm-brand: ' . $hex . '; --pm-brand-rgb: ' . $tokens['rgb'] . '; --pm-on-brand: ' . $tokens['contrast'] . ';';
	}

	/**
	 * Derive CSS-ready brand tokens: RGB channels and the most readable
	 * foreground from ON_BRAND_CANDIDATES. Used by the widget, the settings
	 * screen, and the Explorer so all three agree.
	 *
	 * @param string $hex Six-digit hexadecimal color.
	 * @return array { rgb: "r, g, b", contrast: "#rrggbb" }
	 */
	public static function brand_tokens( $hex ) {
		$channels = static function ( $color ) {
			$color = ltrim( (string) $color, '#' );
			return array( hexdec( substr( $color, 0, 2 ) ), hexdec( substr( $color, 2, 2 ) ), hexdec( substr( $color, 4, 2 ) ) );
		};
		$luminance = static function ( $color ) use ( $channels ) {
			$sum     = 0;
			$weights = array( 0.2126, 0.7152, 0.0722 );
			foreach ( $channels( $color ) as $i => $channel ) {
				$value = $channel / 255;
				$sum  += $weights[ $i ] * ( $value <= 0.03928 ? $value / 12.92 : pow( ( $value + 0.055 ) / 1.055, 2.4 ) );
			}
			return $sum;
		};

		$rgb        = $channels( $hex );
		$brand      = $luminance( $hex );
		$candidates = self::ON_BRAND_CANDIDATES;
		$contrast   = $candidates['primary'][0];
		$best_ratio = 0;

		foreach ( array( 'primary', 'fallback' ) as $tier ) {
			// Near the WCAG crossover, try the near-pure endpoints so arbitrary
			// organization colors still reach AA.
			if ( 'fallback' === $tier && $best_ratio >= 4.5 ) {
				break;
			}
			foreach ( $candidates[ $tier ] as $candidate ) {
				$other = $luminance( $candidate );
				$ratio = ( max( $brand, $other ) + 0.05 ) / ( min( $brand, $other ) + 0.05 );
				if ( $ratio > $best_ratio ) {
					$contrast   = $candidate;
					$best_ratio = $ratio;
				}
			}
		}

		return array(
			'rgb'      => $rgb[0] . ', ' . $rgb[1] . ', ' . $rgb[2],
			'contrast' => $contrast,
		);
	}

	/**
	 * Render the settings page wrapper.
	 *
	 * @return void
	 */
	public function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$options = self::get_options();
		$brand   = preg_match( '/^#[0-9a-fA-F]{6}$/', (string) $options['brand'] ) ? $options['brand'] : '#e93396';
		$on_brand = self::brand_tokens( $brand )['contrast'];
		$configured = self::is_configured();
		$pawlytics  = Purrfect_Match_Pawlytics_Sync::source_is_pawlytics();
		$ready      = $pawlytics ? __( 'Pawlytics key set', 'purrfect-match' ) : __( 'Organization connected', 'purrfect-match' );
		$needed     = $pawlytics ? __( 'Pawlytics API key needed', 'purrfect-match' ) : __( 'Organization ID needed', 'purrfect-match' );
		?>
		<div class="wrap pm-admin" style="--pm-admin-brand: <?php echo esc_attr( $brand ); ?>; --pm-admin-on-brand: <?php echo esc_attr( $on_brand ); ?>;">
			<?php // Settings notices are printed by WordPress for Settings-menu pages (options-head.php); calling settings_errors() here would duplicate them. ?>

			<div class="pm-admin-hero">
				<div class="pm-admin-hero-copy">
					<span class="pm-admin-eyebrow"><?php esc_html_e( 'Pet adoption toolkit', 'purrfect-match' ); ?></span>
					<h1>
						<?php esc_html_e( 'Purrfect Match', 'purrfect-match' ); ?>
						<span class="pm-ver">v<?php echo esc_html( PURRFECT_MATCH_VERSION ); ?></span>
					</h1>
					<p><?php esc_html_e( 'Connect your Petfinder listings, shape the experience, and help every pet make a memorable first impression.', 'purrfect-match' ); ?></p>
					<div class="pm-admin-hero-actions">
						<span class="pm-config-status <?php echo $configured ? 'is-ready' : 'is-pending'; ?>">
							<?php echo esc_html( $configured ? $ready : $needed ); ?>
						</span>
						<a class="button" href="<?php echo esc_url( admin_url( 'tools.php?page=' . self::PAGE . '-explorer' ) ); ?>"><?php esc_html_e( 'Open Petfinder Explorer', 'purrfect-match' ); ?></a>
					</div>
				</div>
				<div class="pm-admin-hero-mark" aria-hidden="true">🐾</div>
			</div>

			<nav class="pm-admin-nav" aria-label="<?php esc_attr_e( 'Settings sections', 'purrfect-match' ); ?>">
				<a href="#pm_section_listing"><?php esc_html_e( 'Listing', 'purrfect-match' ); ?></a>
				<a href="#pm_section_appearance"><?php esc_html_e( 'Appearance', 'purrfect-match' ); ?></a>
				<a href="#pm_section_fallback"><?php esc_html_e( 'Fallbacks', 'purrfect-match' ); ?></a>
				<a href="#pm_section_performance"><?php esc_html_e( 'Performance', 'purrfect-match' ); ?></a>
				<a href="#pm_section_applications"><?php esc_html_e( 'Applications', 'purrfect-match' ); ?></a>
				<a href="#pm_section_advanced"><?php esc_html_e( 'Advanced', 'purrfect-match' ); ?></a>
			</nav>

			<div class="pm-admin-cols">
				<div class="pm-admin-main">
					<form action="options.php" method="post">
						<?php
						settings_fields( self::PAGE );
						$this->render_sections_as_cards();
						submit_button( __( 'Save changes', 'purrfect-match' ) );
						?>
					</form>
				</div>

				<aside class="pm-admin-side">
					<div class="pm-admin-card pm-admin-preview">
						<div class="pm-admin-card-heading">
							<h3><?php esc_html_e( 'Style preview', 'purrfect-match' ); ?></h3>
							<span><?php esc_html_e( 'Live', 'purrfect-match' ); ?></span>
						</div>
						<div class="pm-preview-window">
							<div class="pm-preview-copy">
								<small data-pm-preview-org><?php echo esc_html( $options['org_name'] ? $options['org_name'] : __( 'Your rescue', 'purrfect-match' ) ); ?></small>
								<strong data-pm-preview-title<?php echo '' === trim( (string) $options['title'] ) ? ' hidden' : ''; ?>><?php echo esc_html( $options['title'] ); ?></strong>
							</div>
							<div class="pm-preview-pet">
								<div class="pm-preview-photo"><span aria-hidden="true">🐾</span><em><?php esc_html_e( 'Young · Medium', 'purrfect-match' ); ?></em></div>
								<div class="pm-preview-body"><strong><?php esc_html_e( 'Mochi', 'purrfect-match' ); ?></strong><span><?php esc_html_e( 'Domestic Short Hair', 'purrfect-match' ); ?></span><b><?php esc_html_e( 'Meet Mochi', 'purrfect-match' ); ?></b></div>
							</div>
						</div>
						<p><?php esc_html_e( 'Your saved color and copy update this preview as you type.', 'purrfect-match' ); ?></p>
					</div>

					<div class="pm-admin-card">
						<h3><?php esc_html_e( 'Shortcode', 'purrfect-match' ); ?></h3>
						<p><?php esc_html_e( 'Paste this into any page or post:', 'purrfect-match' ); ?></p>
						<div class="pm-shortcode">
							<code>[purrfect_match]</code>
							<button type="button" class="pm-copy" data-clipboard="[purrfect_match]" aria-live="polite"><?php esc_html_e( 'Copy', 'purrfect-match' ); ?></button>
						</div>
					</div>

					<div class="pm-admin-card">
						<h3><?php esc_html_e( 'Getting started', 'purrfect-match' ); ?></h3>
						<ol class="pm-admin-steps">
							<li>
								<?php
								if ( $pawlytics ) {
									echo esc_html( $configured ? __( 'Pawlytics API key is set ✓', 'purrfect-match' ) : __( 'Add your Pawlytics API key.', 'purrfect-match' ) );
								} elseif ( $configured ) {
									esc_html_e( 'Organization ID is set ✓', 'purrfect-match' );
								} else {
									esc_html_e( 'Enter your Petfinder organization ID (e.g. XY1234).', 'purrfect-match' );
								}
								?>
							</li>
							<li><?php esc_html_e( 'Adjust the look and filters to taste.', 'purrfect-match' ); ?></li>
							<li><?php esc_html_e( 'Add the shortcode to a page.', 'purrfect-match' ); ?></li>
						</ol>
						<p><?php esc_html_e( 'Tip: leave “Maximum pets to load” at 0 to always show every pet.', 'purrfect-match' ); ?></p>
					</div>

					<div class="pm-admin-card pm-admin-credit">
						<?php
						printf(
							/* translators: %s: author link. */
							esc_html__( 'Made with 🐾 by %s', 'purrfect-match' ),
							'<a href="https://www.andrewmayes.com/" target="_blank" rel="noopener noreferrer">Andrew Mayes</a>'
						);
						?>
					</div>
				</aside>
			</div>

			<?php $this->render_help_section(); ?>
		</div>
		<?php
	}
}
