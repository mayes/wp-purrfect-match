<?php
/**
 * Pets kept as WordPress posts (ADR 0009): what is stored about one, under
 * which names, and how to read it. A Listing source writes them (Pawlytics'
 * sync today); everything that shows a Pet reads it from here.
 * What became of a Pet is kept by Purrfect_Match_Pet_Outcomes.
 *
 * @package PurrfectMatch
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads Pet posts.
 */
class Purrfect_Match_Pets {

	const POST_TYPE = 'pm_pet';

	/**
	 * What every field's stored name starts with. "pl" is for Pawlytics, the
	 * first source; sites already have posts saved under these names.
	 */
	const PREFIX = '_pm_pl_';

	/** Photo sizes, by width. */
	const PHOTO_SIZES = array( 256 => 'url_256', 640 => 'url_640', 1080 => 'url_1080' );

	/**
	 * A field's stored name.
	 *
	 * @param string $field id, alt_id, species, breed, mixed, sex, birth, images, good_with_dogs,
	 *                      good_with_cats, good_with_children, housetrained, video, fee, status,
	 *                      needs_foster, since or adopted_on, as Purrfect_Match_Pawlytics_Sync::map_pet() gives them.
	 * @return string
	 */
	public static function key( $field ) {
		return self::PREFIX . $field;
	}

	/**
	 * A text field, '' when unknown.
	 *
	 * @param int    $post_id Pet post.
	 * @param string $field   Field.
	 * @return string
	 */
	public static function text( $post_id, $field ) {
		$value = get_post_meta( $post_id, self::key( $field ), true );
		return is_scalar( $value ) ? (string) $value : '';
	}

	/**
	 * A yes-or-no field, null when unknown.
	 *
	 * @param int    $post_id Pet post.
	 * @param string $field   Field.
	 * @return bool|null
	 */
	public static function flag( $post_id, $field ) {
		$value = self::text( $post_id, $field );
		return '' === $value ? null : '1' === $value;
	}

	/**
	 * The first breed, '' when unknown.
	 *
	 * @param int $post_id Pet post.
	 * @return string
	 */
	public static function breed( $post_id ) {
		$breeds = get_post_meta( $post_id, self::key( 'breed' ), true );
		return is_array( $breeds ) && $breeds ? (string) reset( $breeds ) : '';
	}

	/**
	 * The photos, in order, each as width => web address. One with no usable
	 * address is left out.
	 *
	 * @param int $post_id Pet post.
	 * @return array[]
	 */
	public static function photos( $post_id ) {
		$photos = array();
		$stored = get_post_meta( $post_id, self::key( 'images' ), true );
		foreach ( is_array( $stored ) ? $stored : array() as $one ) {
			$sizes = array();
			foreach ( self::PHOTO_SIZES as $width => $name ) {
				if ( is_array( $one ) && ! empty( $one[ $name ] ) && 1 === preg_match( '#^https?://#i', (string) $one[ $name ] ) ) {
					$sizes[ $width ] = (string) $one[ $name ];
				}
			}
			if ( $sizes ) {
				$photos[] = $sizes;
			}
		}
		return $photos;
	}

	/**
	 * The first photo at the size a Card shows, '' when there is none.
	 *
	 * @param int $post_id Pet post.
	 * @return string
	 */
	public static function card_photo( $post_id ) {
		$photos = self::photos( $post_id );
		if ( ! $photos ) {
			return '';
		}
		foreach ( array( 640, 1080, 256 ) as $width ) {
			if ( isset( $photos[0][ $width ] ) ) {
				return $photos[0][ $width ];
			}
		}
		return '';
	}

	/**
	 * The name as plain text. It is stored escaped, so that no theme can
	 * print it as markup (see Purrfect_Match_Pawlytics_Sync::title_html()).
	 *
	 * @param int|WP_Post $post Pet post or its id.
	 * @return string
	 */
	public static function name( $post ) {
		$post = is_object( $post ) ? $post : get_post( $post );
		return $post ? html_entity_decode( (string) $post->post_title, ENT_QUOTES, 'UTF-8' ) : '';
	}

	/**
	 * Whether anyone can read this Pet's page: published, with no password.
	 *
	 * @param object|null $post Post.
	 * @return bool
	 */
	public static function is_public( $post ) {
		return $post && self::POST_TYPE === $post->post_type && 'publish' === $post->post_status && '' === (string) $post->post_password;
	}

	/**
	 * Note that the Story now stored is the source's own, so that a later
	 * change by staff can be told from it.
	 *
	 * @param int $post_id Pet post.
	 * @return void
	 */
	public static function story_is_from_source( $post_id ) {
		$post = get_post( $post_id );
		update_post_meta( $post_id, self::key( 'content_hash' ), md5( $post ? $post->post_content : '' ) );
	}

	/**
	 * Whether staff have left the Story as the source gave it.
	 *
	 * @param WP_Post $post Pet post.
	 * @return bool
	 */
	public static function has_source_story( $post ) {
		return md5( $post->post_content ) === self::text( $post->ID, 'content_hash' );
	}
}
