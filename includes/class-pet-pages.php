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

	const FEATURED_META  = '_pm_featured';
	const FEATURED_NONCE = 'pm_featured_nonce';

	/**
	 * Register the Pet page panel.
	 *
	 * @return void
	 */
	public function hooks() {
		add_filter( 'the_content', array( $this, 'stop_shortcodes' ), 5 );
		add_filter( 'the_content', array( $this, 'add_details' ) );
		add_action( 'wp_head', array( $this, 'print_structured_data' ) );
		add_action( 'wp_head', array( $this, 'print_share_image' ), 1 ); // Early: before a site-wide default from an SEO plugin.
		add_action( 'add_meta_boxes_' . Purrfect_Match_Pawlytics_Sync::POST_TYPE, array( $this, 'add_feature_box' ) );
		add_action( 'save_post_' . Purrfect_Match_Pawlytics_Sync::POST_TYPE, array( $this, 'save_feature' ) );
	}

	/**
	 * A Pet post's title as plain text (titles are stored escaped, and staff
	 * edits may hold entities): escape it again wherever it is printed.
	 *
	 * @param int|WP_Post $post Pet post or its id.
	 * @return string
	 */
	public static function title( $post ) {
		$post = is_object( $post ) ? $post : get_post( $post );
		return $post ? html_entity_decode( (string) $post->post_title, ENT_QUOTES, 'UTF-8' ) : '';
	}

	/**
	 * Published Pet posts, newest first.
	 *
	 * @return int[]
	 */
	protected static function post_ids() {
		$ids = get_posts(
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
		_prime_post_caches( $ids, false, true ); // Every post and its meta in two queries, not two each.
		return $ids;
	}

	/**
	 * Whether a Pet's page is a Success story (adopted) or a memorial (died):
	 * it is no longer looking for a home. Other outcomes don't count, because
	 * staff publish such a Pet again to say it is still theirs.
	 *
	 * @param int $post_id Pet post.
	 * @return bool
	 */
	protected static function is_settled( $post_id ) {
		return in_array( (string) get_post_meta( $post_id, Purrfect_Match_Pet_Outcomes::META_OUTCOME, true ), array( 'adopted', 'died' ), true );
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
	 * The Story for a Card: the start of a long one, to a whole word. The Pet
	 * page has the rest, and a page of Cards stays small.
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	protected static function card_story( $content ) {
		$story = self::plain_story( $content );
		$start = Purrfect_Match_REST::clean_text( $story, Purrfect_Match_REST::CARD_STORY, true );
		if ( $start === $story ) {
			return $story;
		}
		return preg_replace( '/\s+\S*$/u', '', $start ) . '…';
	}

	/**
	 * Whole years and months from an estimated birth date to $now.
	 *
	 * @param string   $birth Y-m-d.
	 * @param int|null $now   Timestamp (tests pass a fixed one).
	 * @return int[]|null array( years, months ), null when unknown or in the future.
	 */
	protected static function age_parts( $birth, $now = null ) {
		if ( ! is_string( $birth ) || 1 !== preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $birth, $m ) ) {
			return null;
		}
		$now = null === $now ? time() : (int) $now;
		$y   = (int) gmdate( 'Y', $now ) - (int) $m[1];
		$mo  = (int) gmdate( 'n', $now ) - (int) $m[2];
		if ( (int) gmdate( 'j', $now ) < (int) $m[3] ) {
			$mo--;
		}
		if ( $mo < 0 ) {
			$y--;
			$mo += 12;
		}
		return $y < 0 ? null : array( $y, $mo );
	}

	/**
	 * A real age: "2 years, 3 months", "5 months", "Under 1 month".
	 *
	 * @param string   $birth Y-m-d.
	 * @param int|null $now   Timestamp.
	 * @return string '' when unknown.
	 */
	public static function age_text( $birth, $now = null ) {
		$parts = self::age_parts( $birth, $now );
		if ( null === $parts ) {
			return '';
		}
		list( $years, $months ) = $parts;
		/* translators: %d: number of years. */
		$y = sprintf( _n( '%d year', '%d years', $years, 'purrfect-match' ), $years );
		/* translators: %d: number of months. */
		$m = sprintf( _n( '%d month', '%d months', $months, 'purrfect-match' ), $months );
		if ( $years > 0 ) {
			/* translators: 1: years, e.g. "2 years", 2: months, e.g. "3 months". */
			return $months > 0 ? sprintf( __( '%1$s, %2$s', 'purrfect-match' ), $y, $m ) : $y;
		}
		return $months > 0 ? $m : __( 'Under 1 month', 'purrfect-match' );
	}

	/**
	 * The age group, for the Age filter: Baby (under 1), Young (1–2), Adult
	 * (3–7), Senior (8 and over).
	 *
	 * @param string   $birth Y-m-d.
	 * @param int|null $now   Timestamp.
	 * @return string '' when unknown.
	 */
	public static function age_group( $birth, $now = null ) {
		$parts = self::age_parts( $birth, $now );
		if ( null === $parts ) {
			return '';
		}
		if ( $parts[0] < 1 ) {
			return __( 'Baby', 'purrfect-match' );
		}
		if ( $parts[0] < 3 ) {
			return __( 'Young', 'purrfect-match' );
		}
		return $parts[0] < 8 ? __( 'Adult', 'purrfect-match' ) : __( 'Senior', 'purrfect-match' );
	}

	/**
	 * What the Good with filter offers a Pet under: every group it is not
	 * known to be bad with. An unknown flag never hides a Pet.
	 *
	 * @param int $post_id Pet post.
	 * @return string[]
	 */
	protected static function good_with( $post_id ) {
		$out = array();
		foreach ( array(
			'_pm_pl_good_with_dogs'     => __( 'Dogs', 'purrfect-match' ),
			'_pm_pl_good_with_cats'     => __( 'Cats', 'purrfect-match' ),
			'_pm_pl_good_with_children' => __( 'Children', 'purrfect-match' ),
		) as $key => $label ) {
			if ( '0' !== (string) get_post_meta( $post_id, $key, true ) ) {
				$out[] = $label;
			}
		}
		return $out;
	}

	/**
	 * A Pet's sex as shown.
	 *
	 * @param int $post_id Pet post.
	 * @return string
	 */
	protected static function sex_label( $post_id ) {
		$sex = (string) get_post_meta( $post_id, '_pm_pl_sex', true );
		if ( 'male' === $sex ) {
			return __( 'Male', 'purrfect-match' );
		}
		return 'female' === $sex ? __( 'Female', 'purrfect-match' ) : '';
	}

	/**
	 * The Widget's Cards from Pet posts, in the shape the script renders,
	 * with a few extra public fields. Public fields only (ADR 0008).
	 *
	 * @param string   $type Animal type setting ('' for any).
	 * @param string   $mix  Breed-mix pattern, "{breed}" replaced.
	 * @param int|null $now  Timestamp for ages (tests pass a fixed one).
	 * @param bool     $newest Most recently taken in first.
	 * @return array[]
	 */
	public static function cards( $type = '', $mix = '{breed} Mix', $now = null, $newest = false ) {
		$rows = self::card_rows( $type, $mix, $now );
		return array_column( $newest ? self::newest_first( $rows ) : $rows, 'card' );
	}

	/**
	 * Rows by when each Pet came in, most recent first, then by name.
	 *
	 * @param array[] $rows From card_rows().
	 * @return array[]
	 */
	protected static function newest_first( array $rows ) {
		usort(
			$rows,
			static function ( $a, $b ) {
				return array( $b['date'], $a['card']['name'] ) <=> array( $a['date'], $b['card']['name'] );
			}
		);
		return $rows;
	}

	/**
	 * Species that belong to each Animal type (Petfinder's groups), written
	 * without spaces or punctuation. Pawlytics names the species itself.
	 */
	const SPECIES = array(
		'cat'        => array( 'cat', 'kitten' ),
		'dog'        => array( 'dog', 'puppy' ),
		'rabbit'     => array( 'rabbit', 'bunny' ),
		'smallfurry' => array( 'smallfurry', 'smallanimal', 'guineapig', 'hamster', 'gerbil', 'ferret', 'mouse', 'rat', 'chinchilla', 'hedgehog', 'degu', 'sugarglider' ),
		'bird'       => array( 'bird', 'parrot', 'parakeet', 'cockatiel', 'cockatoo', 'canary', 'finch', 'dove', 'pigeon', 'chicken', 'duck', 'goose', 'turkey' ),
		'horse'      => array( 'horse', 'pony', 'donkey', 'mule' ),
		'barnyard'   => array( 'barnyard', 'farmanimal', 'pig', 'goat', 'sheep', 'cow', 'alpaca', 'llama' ),
	);

	/**
	 * Whether a species belongs to an Animal type. "Scales, fins & other"
	 * takes every species no other type names; "any" (or '') takes them all.
	 *
	 * @param string $species From Pawlytics.
	 * @param string $type    Animal type setting.
	 * @return bool
	 */
	protected static function is_type( $species, $type ) {
		list( $species, $type ) = preg_replace( '/[^a-z0-9]/', '', array_map( 'strtolower', array( (string) $species, (string) $type ) ) );
		if ( in_array( $type, array( '', 'any', $species ), true ) ) {
			return true;
		}
		if ( isset( self::SPECIES[ $type ] ) ) {
			return in_array( $species, self::SPECIES[ $type ], true );
		}
		return 'scalesfinsother' === $type && '' !== $species && ! in_array( $species, array_merge( ...array_values( self::SPECIES ) ), true );
	}

	/**
	 * Cards with the private facts the Featured picks sort by (never sent to
	 * the browser): when the Pet came in, whether it needs a foster, and
	 * whether staff featured it.
	 *
	 * @param string   $type Animal type setting.
	 * @param string   $mix  Breed-mix pattern.
	 * @param int|null $now  Timestamp for ages.
	 * @return array[] List of array( card, date, foster, staff ).
	 */
	protected static function card_rows( $type, $mix, $now ) {
		$cards = array();
		foreach ( self::post_ids() as $post_id ) {
			$post = get_post( $post_id );
			if ( ! self::is_public( $post ) ) {
				continue;
			}
			// A Success story or a memorial is never a Card. The outcome decides, not
			// the status: a Pet that died keeps the last status it was listed with.
			if ( self::is_settled( $post_id ) ) {
				continue;
			}
			// Only Pets that can be adopted are Cards (adopted Pets keep their page as a Success story).
			if ( ! in_array( (string) get_post_meta( $post_id, '_pm_pl_status', true ), array( 'adoptable', 'in-foster' ), true ) ) {
				continue;
			}
			$species = (string) get_post_meta( $post_id, '_pm_pl_species', true );
			if ( ! self::is_type( $species, $type ) ) {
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
			$birth   = (string) get_post_meta( $post_id, '_pm_pl_birth', true );
			$since   = (string) get_post_meta( $post_id, '_pm_pl_since', true );
			$card    = array(
				'id'       => (string) get_post_meta( $post_id, '_pm_pl_id', true ),
				'name'     => self::title( $post ),
				'breed'    => $breed,
				'size'     => '',
				'age'      => self::age_group( $birth, $now ),
				'ageText'  => self::age_text( $birth, $now ),
				'city'     => '',
				'state'    => '',
				'bio'      => self::card_story( $post->post_content ),
				'photo'    => $photo,
				'url'      => (string) get_permalink( $post_id ),
				'internal' => true,
				'sex'      => self::sex_label( $post_id ),
				'good'     => self::good_with( $post_id ),
			);
			$cards[] = array(
				'card'   => $card,
				// When it came in; else when its page was made.
				'date'   => '' !== $since ? $since : substr( (string) $post->post_date_gmt, 0, 10 ),
				'foster' => '1' === (string) get_post_meta( $post_id, '_pm_pl_needs_foster', true ),
				'staff'  => '1' === (string) get_post_meta( $post_id, self::FEATURED_META, true ),
			);
		}
		return $cards;
	}

	/**
	 * How many Pets of any kind are listed, and how many of them need a foster.
	 *
	 * @return array { available, needing_foster }
	 */
	public static function counts() {
		$rows = self::card_rows( 'any', '', null );
		return array(
			'available'      => count( $rows ),
			'needing_foster' => count( array_filter( array_column( $rows, 'foster' ) ) ),
		);
	}

	/**
	 * Cards for the Pets that need a foster, newest first: the needs-foster
	 * list, from the same Pet posts as every other Card (ADR 0010).
	 *
	 * @param string   $type Animal type setting.
	 * @param string   $mix  Breed-mix pattern.
	 * @param int|null $now  Timestamp for ages.
	 * @return array[]
	 */
	public static function needing_foster( $type = '', $mix = '{breed} Mix', $now = null ) {
		$rows = array_values(
			array_filter(
				self::card_rows( $type, $mix, $now ),
				static function ( $row ) {
					return $row['foster'];
				}
			)
		);
		return array_column( self::newest_first( $rows ), 'card' );
	}

	/**
	 * Featured Pets: the pick first, filled up with the newest.
	 *
	 *   newest:  most recently taken in.
	 *   longest: waiting longest.
	 *   foster:  needing a foster.
	 *   staff:   ticked "Feature this Pet" by staff.
	 *
	 * @param string   $pick  newest|longest|foster|staff.
	 * @param int      $count How many.
	 * @param string   $type  Animal type setting.
	 * @param string   $mix   Breed-mix pattern.
	 * @param int|null $now   Timestamp for ages.
	 * @return array[] Cards.
	 */
	public static function featured( $pick, $count, $type = '', $mix = '{breed} Mix', $now = null ) {
		$rows = self::card_rows( $type, $mix, $now );
		$newest = self::newest_first( $rows );
		if ( 'longest' === $pick ) {
			$first = $rows;
			usort(
				$first,
				static function ( $a, $b ) {
					return array( $a['date'], $a['card']['name'] ) <=> array( $b['date'], $b['card']['name'] );
				}
			);
		} elseif ( 'foster' === $pick || 'staff' === $pick ) {
			$first = array_values(
				array_filter(
					$newest,
					static function ( $row ) use ( $pick ) {
						return $row[ $pick ];
					}
				)
			);
		} else {
			$first = $newest;
		}
		$out  = array();
		$seen = array();
		foreach ( array_merge( $first, $newest ) as $row ) {
			if ( count( $out ) >= $count ) {
				break;
			}
			if ( ! isset( $seen[ $row['card']['url'] ] ) ) {
				$seen[ $row['card']['url'] ] = true;
				$out[]                       = $row['card'];
			}
		}
		return $out;
	}

	/**
	 * The "Feature this Pet" box on the Pet screen.
	 *
	 * @return void
	 */
	public function add_feature_box() {
		add_meta_box( 'pm_pet_feature', __( 'Featured Pets', 'purrfect-match' ), array( $this, 'render_feature_box' ), Purrfect_Match_Pawlytics_Sync::POST_TYPE, 'side', 'default' );
	}

	/**
	 * Print the box.
	 *
	 * @param WP_Post $post Pet post.
	 * @return void
	 */
	public function render_feature_box( $post ) {
		wp_nonce_field( self::FEATURED_NONCE, self::FEATURED_NONCE );
		echo '<p><label><input type="checkbox" name="pm_featured" value="1"' . ( '1' === (string) get_post_meta( $post->ID, self::FEATURED_META, true ) ? ' checked' : '' ) . '> ' . esc_html__( 'Feature this Pet', 'purrfect-match' ) . '</label></p>';
		echo '<p class="description">' . esc_html__( 'Shown first wherever a Featured strip picks "staff".', 'purrfect-match' ) . '</p>';
	}

	/**
	 * Save the box (staff-owned: the sync never touches it).
	 *
	 * @param int $post_id Pet post.
	 * @return void
	 */
	public function save_feature( $post_id ) {
		$nonce = isset( $_POST[ self::FEATURED_NONCE ] ) && is_string( $_POST[ self::FEATURED_NONCE ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::FEATURED_NONCE ] ) ) : '';
		if ( '' === $nonce || ! wp_verify_nonce( $nonce, self::FEATURED_NONCE ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		if ( ! empty( $_POST['pm_featured'] ) ) {
			update_post_meta( $post_id, self::FEATURED_META, '1' );
		} else {
			delete_post_meta( $post_id, self::FEATURED_META );
		}
	}

	/**
	 * Plain server-rendered links to every published Pet page (whatever the
	 * Animal type setting), so they can be found without running JavaScript.
	 * Memorials are left out: this list reads as the Pets to adopt. The script
	 * hides it once it has painted the Cards.
	 *
	 * @return string HTML ('' when there are none).
	 */
	public static function index_html() {
		$html = '';
		foreach ( self::post_ids() as $post_id ) {
			$post = get_post( $post_id );
			if ( self::is_public( $post ) && 'died' !== (string) get_post_meta( $post_id, Purrfect_Match_Pet_Outcomes::META_OUTCOME, true ) ) {
				$html .= '<li><a href="' . esc_url( (string) get_permalink( $post_id ) ) . '">' . esc_html( self::title( $post ) ) . '</a></li>';
			}
		}
		return '' === $html ? '' : '<ul class="pm-pet-index" data-pm-index>' . $html . '</ul>';
	}

	/**
	 * A Story exactly as Pawlytics gave it runs no shortcodes, wherever it is
	 * shown. New ones are saved that way; this covers Pets saved before, such
	 * as adopted ones, which the sync leaves alone. A Story staff have edited
	 * is theirs, shortcodes included.
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	public function stop_shortcodes( $content ) {
		$post = get_post( get_the_ID() );
		if ( ! $post || Purrfect_Match_Pawlytics_Sync::POST_TYPE !== $post->post_type || md5( $post->post_content ) !== (string) get_post_meta( $post->ID, '_pm_pl_content_hash', true ) ) {
			return $content;
		}
		return Purrfect_Match_Pawlytics_Sync::no_shortcodes( $content );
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
		if ( post_password_required( (int) get_the_ID() ) ) {
			return $content; // The password form: the photos and facts wait behind it too.
		}
		// WordPress runs shortcodes after this; names and Stories come from outside.
		return $content . Purrfect_Match_Pawlytics_Sync::no_shortcodes( self::panel_html( (int) get_the_ID() ) );
	}

	/**
	 * The details panel: sex, good-with flags, an Adoption pending badge and
	 * an Apply button (the hosted form, or the built-in one on the Listing page).
	 *
	 * @param int $post_id Pet post.
	 * @return string HTML.
	 */
	public static function panel_html( $post_id ) {
		$rows = array();
		$age  = self::age_text( (string) get_post_meta( $post_id, '_pm_pl_birth', true ) );
		if ( '' !== $age ) {
			$rows[ __( 'Age', 'purrfect-match' ) ] = $age;
		}
		$sex = self::sex_label( $post_id );
		if ( '' !== $sex ) {
			$rows[ __( 'Sex', 'purrfect-match' ) ] = $sex;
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

		Purrfect_Match::instance()->enqueue_style();
		$html    = '<div class="pm-wrap pm-pet-panel" style="' . esc_attr( Purrfect_Match_Settings::brand_style() ) . '">' . self::gallery_html( $post_id );
		$pl      = (string) get_post_meta( $post_id, '_pm_pl_id', true );
		$outcome = (string) get_post_meta( $post_id, Purrfect_Match_Pet_Outcomes::META_OUTCOME, true );
		// A Success story (adopted) or a memorial staff chose to publish (died): no Apply, no badge but its own.
		if ( self::is_settled( $post_id ) ) {
			if ( 'adopted' === $outcome ) {
				$html .= '<p class="pm-adopted-row"><span class="pm-adopted-badge">' . esc_html( Purrfect_Match_Success_Stories::adopted_label( $post_id ) ) . '</span></p>';
			}
			$story = Purrfect_Match_Success_Stories::published_story( $post_id );
			if ( '' !== $story ) {
				$html .= '<div class="pm-success-story"><p>' . nl2br( esc_html( $story ), false ) . '</p></div>';
			}
			// A memorial is its tribute only; a Success story keeps its facts.
			return $html . ( 'adopted' === $outcome ? self::facts_html( $rows ) : '' ) . '</div>';
		}
		if ( '' !== $pl && in_array( $pl, Purrfect_Match_Applications::pending_pet_ids(), true ) ) {
			$html .= '<p class="pm-pending-row"><span class="pm-pending">' . esc_html__( 'Adoption pending', 'purrfect-match' ) . '</span></p>';
		}
		$html .= self::facts_html( $rows );
		$mode  = Purrfect_Match_Settings::adoption_form_mode();
		$opts = Purrfect_Match_Settings::get_options();
		// Applications off behaves as before: a configured hosted form still gets its Apply link, as on Cards.
		$locked = ! empty( $opts['pending_locked'] ) && '' !== $pl && in_array( $pl, Purrfect_Match_Applications::pending_pet_ids(), true );
		if ( ! $locked && ( null === $mode || Purrfect_Match_Settings::FORM_MODE_LINK === $mode ) && '' !== (string) $opts['adoption_form_url'] && '' !== $pl ) {
			$apply = add_query_arg(
				array(
					'pet'    => self::title( $post_id ),
					'pet_id' => $pl,
				),
				$opts['adoption_form_url']
			);
			$html .= '<p><a class="pm-cta pm-cta-adopt" href="' . esc_url( $apply ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Apply to adopt', 'purrfect-match' ) . '<span class="pm-sr-only"> ' . esc_html__( '(opens in a new tab)', 'purrfect-match' ) . '</span></a></p>';
		}
		if ( ! $locked && '' !== $pl && Purrfect_Match_Settings::FORM_MODE_BUILTIN === $mode ) {
			// The built-in form lives in the Widget. A #fragment, so page caches and search engines see one address.
			$listing = Purrfect_Match_Settings::listing_page_url();
			if ( '' !== $listing ) {
				$html .= '<p><a class="pm-cta pm-cta-adopt" href="' . esc_url( $listing . '#apply=' . rawurlencode( $pl ) ) . '">' . esc_html__( 'Apply to adopt', 'purrfect-match' ) . '</a></p>';
			} elseif ( current_user_can( 'manage_options' ) ) {
				$html .= '<p class="pm-staff-note">' . esc_html__( 'Only administrators see this: visitors can\'t apply from this page until you choose a Listing page.', 'purrfect-match' ) . ' <a href="' . esc_url( admin_url( 'options-general.php?page=' . Purrfect_Match_Settings::PAGE ) ) . '">' . esc_html__( 'Open settings', 'purrfect-match' ) . '</a></p>';
			}
		}
		// The rescue's results, on every listed Pet's page.
		$html .= Purrfect_Match_Success_Stories::gallery_html( 'adopted', 4, __( 'Recently adopted', 'purrfect-match' ) );
		return $html . '</div>';
	}

	/**
	 * The facts list.
	 *
	 * @param array $rows Label => value.
	 * @return string HTML.
	 */
	protected static function facts_html( array $rows ) {
		if ( ! $rows ) {
			return '';
		}
		$html = '<dl class="pm-pet-facts">';
		foreach ( $rows as $label => $value ) {
			$html .= '<dt>' . esc_html( $label ) . '</dt><dd>' . esc_html( $value ) . '</dd>';
		}
		return $html . '</dl>';
	}

	/**
	 * The Pet page's photo gallery: every photo, each a link to its largest
	 * size, with alt text and a fixed square box so nothing shifts as it loads.
	 *
	 * @param int $post_id Pet post.
	 * @return string HTML ('' with no photos).
	 */
	public static function gallery_html( $post_id ) {
		$photos = get_post_meta( $post_id, '_pm_pl_images', true );
		$name   = self::title( $post_id );
		$items  = array();
		foreach ( is_array( $photos ) ? $photos : array() as $photo ) {
			if ( ! is_array( $photo ) ) {
				continue;
			}
			$sizes = array();
			foreach ( array( 'url_256' => 256, 'url_640' => 640, 'url_1080' => 1080 ) as $key => $width ) {
				if ( ! empty( $photo[ $key ] ) && 1 === preg_match( '#^https?://#i', (string) $photo[ $key ] ) ) {
					$sizes[ $width ] = (string) $photo[ $key ];
				}
			}
			if ( $sizes ) {
				$items[] = $sizes;
			}
		}
		if ( ! $items ) {
			return '';
		}
		$total = count( $items );
		$html  = '<ul class="pm-gallery" aria-label="' . esc_attr( sprintf( /* translators: %s: pet name. */ __( 'Photos of %s', 'purrfect-match' ), $name ) ) . '">';
		foreach ( $items as $i => $sizes ) {
			$src    = isset( $sizes[640] ) ? $sizes[640] : reset( $sizes );
			$large  = end( $sizes );
			$srcset = array();
			foreach ( $sizes as $width => $url ) {
				$srcset[] = esc_url( $url ) . ' ' . $width . 'w';
			}
			/* translators: 1: photo number, 2: number of photos, 3: pet name. */
			$alt   = sprintf( __( 'Photo %1$d of %2$d of %3$s', 'purrfect-match' ), $i + 1, $total, $name );
			$html .= '<li><a class="pm-gallery-link" href="' . esc_url( $large ) . '">'
				. '<img src="' . esc_url( $src ) . '" srcset="' . esc_attr( implode( ', ', $srcset ) ) . '" sizes="(min-width: 48rem) 33vw, 100vw" width="640" height="640" alt="' . esc_attr( $alt ) . '"' . ( $i > 0 ? ' loading="lazy"' : '' ) . ' decoding="async" />'
				. '<span class="pm-sr-only"> ' . esc_html__( '(full size)', 'purrfect-match' ) . '</span></a></li>';
		}
		return $html . '</ul>';
	}

	/**
	 * The largest usable link to each of a Pet's photos, in order.
	 *
	 * @param int $post_id Pet post.
	 * @return string[]
	 */
	protected static function photo_urls( $post_id ) {
		$urls   = array();
		$photos = get_post_meta( $post_id, '_pm_pl_images', true );
		foreach ( is_array( $photos ) ? $photos : array() as $photo ) {
			foreach ( array( 'url_1080', 'url_640', 'url_256' ) as $size ) {
				if ( is_array( $photo ) && ! empty( $photo[ $size ] ) && 1 === preg_match( '#^https?://#i', (string) $photo[ $size ] ) ) {
					$urls[] = esc_url_raw( (string) $photo[ $size ] );
					break;
				}
			}
		}
		return $urls;
	}

	/**
	 * Whether anyone can read this Pet page: published, with no password.
	 *
	 * @param object|null $post Post.
	 * @return bool
	 */
	protected static function is_public( $post ) {
		return $post && Purrfect_Match_Pawlytics_Sync::POST_TYPE === $post->post_type && 'publish' === $post->post_status && '' === (string) $post->post_password;
	}

	/**
	 * Whether this is a Pet page and the SEO setting lets the plugin describe it.
	 *
	 * @return bool
	 */
	protected static function describes_page() {
		$options = Purrfect_Match_Settings::get_options();
		return ! empty( $options['seo'] ) && is_singular( Purrfect_Match_Pawlytics_Sync::POST_TYPE );
	}

	/**
	 * Name the Pet's first photo as the picture for a shared link, when the
	 * SEO setting is on. Only the picture: a title and description come from
	 * the page itself, or from an SEO plugin.
	 *
	 * @return void
	 */
	public function print_share_image() {
		if ( ! self::describes_page() ) {
			return;
		}
		$post   = get_post( (int) get_the_ID() );
		$photos = self::is_public( $post ) ? self::photo_urls( $post->ID ) : array();
		if ( ! $photos ) {
			return;
		}
		/* translators: %s: pet name. */
		$alt = sprintf( __( 'Photo of %s', 'purrfect-match' ), self::title( $post ) );
		echo '<meta property="og:image" content="' . esc_url( $photos[0] ) . '" />' . "\n"
			. '<meta property="og:image:alt" content="' . esc_attr( $alt ) . '" />' . "\n"
			. '<meta name="twitter:card" content="summary_large_image" />' . "\n";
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
		if ( ! self::is_public( $post ) ) {
			return null; // Not public: unpublished, or behind a password.
		}
		$url   = (string) get_permalink( $post_id );
		$name  = Purrfect_Match_REST::clean_text( self::title( $post ), 200 ); // Plain text, as on the Card.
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
		$images = self::photo_urls( $post_id );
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
		$publisher = Purrfect_Match_Pawlytics_Org::publisher( Purrfect_Match_Settings::get_options() );
		if ( $publisher ) {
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
		if ( ! self::describes_page() ) {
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
		$post_id = self::post_for( $pawlytics_id );
		return $post_id ? (string) get_permalink( $post_id ) : '';
	}

	/**
	 * The Pet post for a Pawlytics id.
	 *
	 * @param string          $pawlytics_id Pawlytics id.
	 * @param string|string[] $status       Post statuses to look in.
	 * @return int Post id; 0 when there is none.
	 */
	public static function post_for( $pawlytics_id, $status = 'publish' ) {
		$ids = get_posts(
			array(
				'post_type'      => Purrfect_Match_Pawlytics_Sync::POST_TYPE,
				'post_status'    => $status,
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_query'     => array( array( 'key' => '_pm_pl_id', 'value' => (string) $pawlytics_id, 'compare' => '=' ) ),
			)
		);
		return $ids ? (int) $ids[0] : 0;
	}
}
