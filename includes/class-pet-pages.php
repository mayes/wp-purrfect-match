<?php
/**
 * Pet pages: serves the Widget's Cards from synced Pet posts (ADR 0010) and
 * adds a details panel to each Pet page.
 *
 * Only used while Pawlytics is the Listing source; on Petfinder nothing here
 * runs and the Widget's output is unchanged.
 *
 * @package Purrfect_Match
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Cards, the plain Pet links and the Pet page panel, all from Pet posts.
 */
class Purrfect_Match_Pet_Pages {

	/**
	 * Register the Pet page panel.
	 *
	 * @return void
	 */
	public function hooks() {
		add_filter( 'the_content', array( $this, 'add_details' ) );
		add_action( 'wp_head', array( $this, 'print_structured_data' ) );
	}

	/**
	 * Published Pet posts, newest first.
	 *
	 * @return int[]
	 */
	protected static function post_ids() {
		return get_posts(
			array(
				'post_type'      => Purrfect_Match_Pawlytics_Sync::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'orderby'        => 'date',
				'order'          => 'DESC',
				'no_found_rows'  => true,
			)
		);
	}

	/**
	 * A plain-text Story from post content (staff may have edited it).
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	protected static function plain_story( $content ) {
		return Purrfect_Match_REST::clean_text( html_entity_decode( wp_strip_all_tags( (string) $content ), ENT_QUOTES, 'UTF-8' ), 20000, true );
	}

	/**
	 * The Widget's Cards from Pet posts, in the shape the script renders,
	 * with a few extra public fields. Public fields only (ADR 0008).
	 *
	 * @param string $type Animal type setting ('' for any).
	 * @param string $mix  Breed-mix pattern, "{breed}" replaced.
	 * @return array[]
	 */
	public static function cards( $type = '', $mix = '{breed} Mix' ) {
		$wanted = preg_replace( '/[^a-z0-9]/', '', strtolower( (string) $type ) );
		$cards  = array();
		foreach ( self::post_ids() as $post_id ) {
			$post = get_post( $post_id );
			if ( ! $post ) {
				continue;
			}
			// Only Pets that can be adopted are Cards (adopted Pets keep their page as a Success story).
			if ( ! in_array( (string) get_post_meta( $post_id, '_pm_pl_status', true ), array( 'adoptable', 'in-foster' ), true ) ) {
				continue;
			}
			$species = (string) get_post_meta( $post_id, '_pm_pl_species', true );
			if ( '' !== $wanted && preg_replace( '/[^a-z0-9]/', '', strtolower( $species ) ) !== $wanted ) {
				continue;
			}
			$breeds = get_post_meta( $post_id, '_pm_pl_breed', true );
			$breed  = is_array( $breeds ) && $breeds ? (string) reset( $breeds ) : '';
			if ( '' !== $breed && '1' === get_post_meta( $post_id, '_pm_pl_mixed', true ) ) {
				$breed = str_replace( '{breed}', $breed, $mix );
			}
			$images = get_post_meta( $post_id, '_pm_pl_images', true );
			$first  = is_array( $images ) && $images && is_array( reset( $images ) ) ? reset( $images ) : array();
			$photo  = '';
			foreach ( array( 'url_640', 'url_1080', 'url_256' ) as $size ) {
				if ( ! empty( $first[ $size ] ) ) {
					$photo = (string) $first[ $size ];
					break;
				}
			}
			$cards[] = array(
				'id'       => (string) get_post_meta( $post_id, '_pm_pl_id', true ),
				'name'     => (string) $post->post_title,
				'breed'    => $breed,
				'size'     => '',
				'age'      => '',
				'city'     => '',
				'state'    => '',
				'bio'      => self::plain_story( $post->post_content ),
				'photo'    => $photo,
				'url'      => (string) get_permalink( $post_id ),
				'internal' => true,
				'sex'      => (string) get_post_meta( $post_id, '_pm_pl_sex', true ),
			);
		}
		return $cards;
	}

	/**
	 * Plain server-rendered links to every published Pet page (whatever the
	 * Animal type setting), so they can be found without running JavaScript.
	 * The script hides this list once it has painted the Cards.
	 *
	 * @return string HTML ('' when there are none).
	 */
	public static function index_html() {
		$html = '';
		foreach ( self::post_ids() as $post_id ) {
			$post = get_post( $post_id );
			if ( $post ) {
				$html .= '<li><a href="' . esc_url( (string) get_permalink( $post_id ) ) . '">' . esc_html( (string) $post->post_title ) . '</a></li>';
			}
		}
		return '' === $html ? '' : '<ul class="pm-pet-index" data-pm-index>' . $html . '</ul>';
	}

	/**
	 * Add the details panel to a Pet page's content.
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	public function add_details( $content ) {
		if ( ! is_singular( Purrfect_Match_Pawlytics_Sync::POST_TYPE ) || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		return $content . self::panel_html( (int) get_the_ID() );
	}

	/**
	 * The details panel: sex, good-with flags, an Adoption pending badge and
	 * an Apply button (hosted-form mode).
	 *
	 * @param int $post_id Pet post.
	 * @return string HTML.
	 */
	public static function panel_html( $post_id ) {
		$rows = array();
		$sex  = (string) get_post_meta( $post_id, '_pm_pl_sex', true );
		if ( 'male' === $sex || 'female' === $sex ) {
			$rows[ __( 'Sex', 'purrfect-match' ) ] = 'male' === $sex ? __( 'Male', 'purrfect-match' ) : __( 'Female', 'purrfect-match' );
		}
		$flags = array(
			'_pm_pl_good_with_dogs'     => __( 'Good with dogs', 'purrfect-match' ),
			'_pm_pl_good_with_cats'     => __( 'Good with cats', 'purrfect-match' ),
			'_pm_pl_good_with_children' => __( 'Good with children', 'purrfect-match' ),
			'_pm_pl_housetrained'       => __( 'House-trained', 'purrfect-match' ),
		);
		foreach ( $flags as $key => $label ) {
			$value = (string) get_post_meta( $post_id, $key, true );
			if ( '1' === $value ) {
				$rows[ $label ] = __( 'Yes', 'purrfect-match' );
			} elseif ( '0' === $value ) {
				$rows[ $label ] = __( 'No', 'purrfect-match' );
			}
		}

		$html = '<div class="pm-wrap pm-pet-panel">';
		$pl   = (string) get_post_meta( $post_id, '_pm_pl_id', true );
		if ( '' !== $pl && in_array( $pl, Purrfect_Match_Applications::pending_pet_ids(), true ) ) {
			$html .= '<p class="pm-pending-row"><span class="pm-pending">' . esc_html__( 'Adoption pending', 'purrfect-match' ) . '</span></p>';
		}
		if ( $rows ) {
			$html .= '<dl class="pm-pet-facts">';
			foreach ( $rows as $label => $value ) {
				$html .= '<dt>' . esc_html( $label ) . '</dt><dd>' . esc_html( $value ) . '</dd>';
			}
			$html .= '</dl>';
		}
		$mode = Purrfect_Match_Settings::adoption_form_mode();
		$opts = Purrfect_Match_Settings::get_options();
		// Applications off behaves as before: a configured hosted form still gets its Apply link, as on Cards.
		$locked = ! empty( $opts['pending_locked'] ) && '' !== $pl && in_array( $pl, Purrfect_Match_Applications::pending_pet_ids(), true );
		if ( ! $locked && ( null === $mode || Purrfect_Match_Settings::FORM_MODE_LINK === $mode ) && '' !== (string) $opts['adoption_form_url'] && '' !== $pl ) {
			$apply = add_query_arg(
				array(
					'pet'    => get_the_title( $post_id ),
					'pet_id' => $pl,
				),
				$opts['adoption_form_url']
			);
			$html .= '<p><a class="pm-cta pm-cta-adopt" href="' . esc_url( $apply ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Apply to adopt', 'purrfect-match' ) . '<span class="pm-sr-only"> ' . esc_html__( '(opens in a new tab)', 'purrfect-match' ) . '</span></a></p>';
		}
		return $html . '</div>';
	}

	/**
	 * Structured data for a published Pet page (spec "Structured data"):
	 * schema.org has no Pet type, so the page is a WebPage about a Thing.
	 * Public, allow-listed fields only, as plain text.
	 *
	 * @param int $post_id Pet post.
	 * @return array|null Null when the page isn't public.
	 */
	public static function structured_data( $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post || Purrfect_Match_Pawlytics_Sync::POST_TYPE !== $post->post_type || 'publish' !== $post->post_status || '' !== (string) $post->post_password ) {
			return null; // Not public: unpublished, or behind a password.
		}
		$url   = (string) get_permalink( $post_id );
		$name  = Purrfect_Match_REST::clean_text( (string) $post->post_title, 200 ); // Plain text, as on the Card.
		$story = self::plain_story( '' !== trim( (string) $post->post_excerpt ) ? $post->post_excerpt : $post->post_content );
		$story = Purrfect_Match_REST::clean_text( $story, 300 );

		$thing = array(
			'@type' => 'Thing',
			'name'  => $name,
		);
		$identifier = (string) get_post_meta( $post_id, '_pm_pl_id', true );
		if ( '' !== $identifier ) {
			$thing['identifier'] = $identifier;
		}
		if ( '' !== $story ) {
			$thing['description'] = $story;
		}
		// additionalType must be a URL; schema.org has none for a species, so use Wikidata's.
		$species = array(
			'cat' => 'https://www.wikidata.org/wiki/Q146',
			'dog' => 'https://www.wikidata.org/wiki/Q144',
		);
		$kind    = (string) get_post_meta( $post_id, '_pm_pl_species', true );
		if ( isset( $species[ $kind ] ) ) {
			$thing['additionalType'] = $species[ $kind ];
		}
		$images = array();
		$photos = get_post_meta( $post_id, '_pm_pl_images', true );
		foreach ( is_array( $photos ) ? $photos : array() as $photo ) {
			foreach ( array( 'url_1080', 'url_640', 'url_256' ) as $size ) {
				if ( is_array( $photo ) && ! empty( $photo[ $size ] ) && 1 === preg_match( '#^https?://#i', (string) $photo[ $size ] ) ) {
					$images[] = esc_url_raw( (string) $photo[ $size ] );
					break;
				}
			}
		}
		if ( $images ) {
			$thing['image'] = array_slice( $images, 0, 10 );
		}

		$page = array(
			'@type'      => 'WebPage',
			'@id'        => $url,
			'url'        => $url,
			'name'       => $name,
			'about'      => $thing,
			'breadcrumb' => array( '@id' => $url . '#breadcrumb' ),
		);
		if ( '' !== $story ) {
			$page['description'] = $story;
		}
		$options = Purrfect_Match_Settings::get_options();
		if ( '' !== (string) $options['org_name'] ) {
			$publisher = array(
				'@type' => 'AnimalShelter',
				'name'  => Purrfect_Match_REST::clean_text( (string) $options['org_name'], 200 ),
			);
			if ( '' !== (string) $options['org_website'] ) {
				$publisher['url'] = esc_url_raw( (string) $options['org_website'] );
			}
			$page['publisher'] = $publisher;
		}

		$crumbs = array(
			'@type'           => 'BreadcrumbList',
			'@id'             => $url . '#breadcrumb',
			'itemListElement' => array(
				array( '@type' => 'ListItem', 'position' => 1, 'name' => __( 'Home', 'purrfect-match' ), 'item' => home_url( '/' ) ),
				array( '@type' => 'ListItem', 'position' => 2, 'name' => $name, 'item' => $url ),
			),
		);

		return array(
			'@context' => 'https://schema.org',
			'@graph'   => array( $page, $crumbs ),
		);
	}

	/**
	 * Print the structured data in the head of a published Pet page, when
	 * the SEO setting is on.
	 *
	 * @return void
	 */
	public function print_structured_data() {
		$options = Purrfect_Match_Settings::get_options();
		if ( empty( $options['seo'] ) || ! is_singular( Purrfect_Match_Pawlytics_Sync::POST_TYPE ) ) {
			return;
		}
		$data = self::structured_data( (int) get_the_ID() );
		if ( null === $data ) {
			return;
		}
		// Hex-escape < > & ' " so nothing in the data can end or alter the script element.
		$json = wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES );
		if ( ! is_string( $json ) || '' === $json ) {
			return;
		}
		echo '<script type="application/ld+json">' . $json . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON with every markup character hex-escaped.
	}

	/**
	 * The Pet page for a Pawlytics id, if there is one.
	 *
	 * @param string $pawlytics_id Pawlytics id (a Pet's id on an Application).
	 * @return string URL or ''.
	 */
	public static function url_for( $pawlytics_id ) {
		$ids = get_posts(
			array(
				'post_type'      => Purrfect_Match_Pawlytics_Sync::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_query'     => array( array( 'key' => '_pm_pl_id', 'value' => (string) $pawlytics_id, 'compare' => '=' ) ),
			)
		);
		return $ids ? (string) get_permalink( $ids[0] ) : '';
	}
}
