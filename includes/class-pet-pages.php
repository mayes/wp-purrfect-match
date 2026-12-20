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
