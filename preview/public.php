<?php
/**
 * Visual review of what visitors see: the plugin's own template, styles and
 * script, with made-up pets. WordPress is stood in (tools/wp-stubs.php) and so
 * are Petfinder, Pawlytics and sending a form, so nothing is contacted but the
 * photo host.
 *
 *   ?state=ready|loading|empty|error|story
 *   ?teaser=1      four pets, newest first      ?same_site=1  organization on this site
 *   ?hide_breed=1  no breed or breed filter     ?paused=1     Adoption form Off
 *   ?shortlist=1   two pets picked              ?apply=1      the built-in form, step 2
 *   ?pending=1     first pet Adoption pending   ?form=foster|adoption  a form on its own
 * The adoption form asks for pets first; add &shortlist=1 for its steps.
 * With Pawlytics (whose pets come with the page, so no loading or error state): ?pawlytics=1, ?featured=1 (a strip), ?foster=1 (needs-foster
 * list; add &apply=1 for its form), ?petpage=1 (add &adopted=1 for a Success story).
 */

$root = dirname( __DIR__ );
require_once $root . '/tools/wp-stubs.php';
require_once $root . '/purrfect-match.php';

$on    = static function ( $key ) {
	return ! empty( $_GET[ $key ] );
};
$state = isset( $_GET['state'] ) && in_array( $_GET['state'], array( 'ready', 'loading', 'empty', 'error', 'story' ), true ) ? $_GET['state'] : 'ready';
$form  = isset( $_GET['form'] ) && in_array( $_GET['form'], Purrfect_Match_Application_Types::all(), true ) ? $_GET['form'] : '';

$adopted    = $on( 'petpage' ) && $on( 'adopted' );
$pawlytics  = $on( 'pawlytics' ) || $on( 'featured' ) || $on( 'foster' ) || $on( 'petpage' );
$select     = $on( 'shortlist' ) || $on( 'paused' ) || $on( 'pending' ) || $on( 'apply' ) || '' !== $form;
$story      = 'A curious, affectionate companion who loves sunny windows and quiet afternoons. Ready to meet a family who will give plenty of gentle attention and time to settle in.';
$pets       = array(
	// name, breed, age group, size, birth date.
	array( 'Mochi', 'Domestic Short Hair', 'Young', 'Medium', '-27 months' ),
	array( 'Juniper', 'Tortoiseshell', 'Adult', 'Small', '-60 months' ),
	array( 'Otis', 'Tabby', 'Kitten', 'Small', '-4 months' ),
	array( 'Clementine', 'Calico', 'Adult', 'Medium', '-73 months' ),
	array( 'Louie', 'Domestic Long Hair', 'Young', 'Large', '-20 months' ),
	array( 'Pepper', 'Tuxedo', 'Adult', 'Medium', '-36 months' ),
	array( 'Willow', 'Tabby', 'Adult', 'Medium', '-50 months' ),
	array( 'Biscuit', 'Calico', 'Senior', 'Medium', '-130 months' ),
);

$GLOBALS['pm_wp']['options']['home'] = 'https://rescue.example.org';
pm_wp_save_settings(
	array(
		'organization'       => 'XY1234',
		'org_name'           => 'Harbor Paws Rescue',
		'org_website'        => $on( 'same_site' ) ? home_url( '/' ) : 'https://harborpaws.example.org/',
		's3_url'             => 'https://placecats.com/',
		'adoption_form_url'  => 'https://harborpaws.example.org/apply/',
		'title'              => 'Find your purr-fect match',
		'eyebrow'            => 'Adoptable cats',
		'subtitle'           => Purrfect_Match_Settings::defaults()['subtitle'],
		'per_page'           => 6,
		'hide_breed'         => $on( 'hide_breed' ),
		'show_bios'          => 1,
		'show_location'      => 1,
		'show_badge'         => 1,
		'listing_source'     => $pawlytics ? 'pawlytics' : 'petfinder',
		'pawlytics_key'      => 'preview',
		'applications'       => $select || $on( 'foster' ),
		'adoption_form_mode' => $on( 'paused' ) ? 'off' : ( $on( 'apply' ) || '' !== $form ? 'builtin' : 'link' ),
		'foster_form_mode'   => 'builtin',
	)
);
if ( $on( 'pending' ) ) {
	$GLOBALS['pm_wp']['options'][ Purrfect_Match_Applications::PENDING_OPTION ] = array( 'pet-0' );
}

if ( $pawlytics ) {
	// Two syncs of made-up records: everyone listed, then the last two (and Mochi, for a Success story) adopted.
	$gone                         = array();
	$record                       = static function ( $i ) use ( $pets, $story, &$gone ) {
		$photos = array();
		for ( $n = 1; $n <= 3; $n++ ) {
			$photos[] = array( 'index' => $n ) + array_fill_keys( array( 'url_256', 'url_640', 'url_1080' ), 'https://placecats.com/900/675?pet=' . strtolower( $pets[ $i ][0] ) . $n );
		}
		$events = array( array( 'type' => 'intake', 'date' => gmdate( 'Y-m-d', strtotime( '-' . ( 9 - $i ) . ' weeks' ) ) ) );
		if ( in_array( $i, $gone, true ) ) {
			$events[] = array( 'type' => 'adoption', 'date' => gmdate( 'Y-m-d', strtotime( '-3 days' ) ) );
		}
		return array(
			'id'           => 'pet-' . $i,
			'status'       => in_array( $i, $gone, true ) ? 'adopted' : 'adoptable',
			'needs_foster' => $i < 3,
			'events'       => $events,
			'pet'          => array(
				'id'                   => 'inner-' . $i,
				'name'                 => $pets[ $i ][0],
				'description'          => $story,
				'species'              => 'cat',
				'breed'                => array( $pets[ $i ][1] ),
				'gender'               => $i % 2 ? 'Male' : 'Female',
				'estimated_birth_date' => gmdate( 'Y-m-d', strtotime( $pets[ $i ][4] ) ),
				'good_with_dogs'       => 0 === $i % 2,
				'good_with_cats'       => 1 === $i % 3,
				'housetrained'         => true,
				'images'               => $photos,
			),
		);
	};
	$GLOBALS['pm_wp']['http']     = static function ( $url ) use ( $pets, $record, $state, &$gone ) {
		$path = (string) parse_url( $url, PHP_URL_PATH );
		$data = array( 'data' => array(), 'has_more' => false );
		if ( '/organization' === substr( $path, -13 ) ) {
			$data = array( 'name' => 'Harbor Paws Rescue' );
		} elseif ( preg_match( '#/pets/pet-(\d+)$#', $path, $m ) ) {
			$data = array( 'data' => $record( (int) $m[1] ) );
		} elseif ( 'empty' !== $state && false !== strpos( $url, 'status=adoptable' ) ) {
			$data['data'] = array_map( $record, array_values( array_diff( array_keys( $pets ), $gone ) ) );
		}
		return array( 'code' => 200, 'body' => json_encode( $data ), 'headers' => array() );
	};
	Purrfect_Match_Pawlytics_Sync::run();
	$gone = $adopted ? array( 0, 6, 7 ) : array( 6, 7 );
	Purrfect_Match_Pawlytics_Sync::run();
}

$plugin = Purrfect_Match::instance();
$atts   = array();
if ( $on( 'teaser' ) ) {
	$atts = array( 'limit' => 4, 'per_page' => 4, 'columns' => 4, 'sort' => 'newest' );
} elseif ( $on( 'featured' ) ) {
	$atts = array( 'featured' => 'newest', 'title' => 'New arrivals' );
} elseif ( $on( 'foster' ) ) {
	$atts = array( 'needs_foster' => 1, 'title' => 'Cats needing a foster', 'eyebrow' => 'Foster' );
}
if ( $on( 'petpage' ) ) {
	$mochi = get_posts( array( 'post_type' => Purrfect_Match_Pets::POST_TYPE, 'posts_per_page' => 1, 'meta_query' => array( array( 'key' => Purrfect_Match_Pets::key( 'id' ), 'value' => 'pet-0' ) ) ) );
	$post  = get_post( $mochi[0] );
	if ( $adopted ) {
		update_post_meta( $post->ID, Purrfect_Match_Success_Stories::META_TEXT, "Mochi now rules a sunny flat with two windowsills of her own.\nShe still greets every visitor at the door." );
		update_post_meta( $post->ID, Purrfect_Match_Success_Stories::META_STATUS, 'publish' );
	}
	$content = '<main class="preview-petpage"><h1>' . $post->post_title . '</h1><p>' . $post->post_content . '</p>' . Purrfect_Match_Pet_Pages::panel_html( $post->ID ) . '</main>';
} elseif ( '' !== $form ) {
	$content = $plugin->render_form_shortcode( array( 'type' => $form ) );
} else {
	$content = $plugin->render_shortcode( $atts );
}

// What Petfinder would answer, and what to press once the page has it.
$animals = array();
foreach ( array_slice( $pets, 0, $on( 'teaser' ) ? 4 : count( $pets ) ) as $i => $pet ) {
	$animals[] = array(
		'animalId'       => 'pet-' . $i,
		'animalName'     => $pet[0],
		'primaryPhotoId' => '900/675?position=top&pet=' . strtolower( $pet[0] ),
		'description'    => $story,
		'physical'       => array( 'size' => array( 'label' => $pet[3] ), 'age' => array( 'label' => $pet[2] ), 'breed' => array( 'primary' => $pet[1], 'mixed' => false ) ),
		'_contact'       => array( 'address' => array( 'city' => 'Springfield', 'state' => 'IL' ) ),
		'publicUrl'      => array( 'url' => 'cat/' . strtolower( $pet[0] ) ),
	);
}
$press = array();
if ( 'story' === $state ) {
	$press[] = '[data-pm-flip="open"]';
}
$picked = array();
if ( '' !== $form && $on( 'shortlist' ) ) {
	foreach ( array( 0, 1 ) as $i ) {
		$picked[] = array( 'id' => 'pet-' . $i, 'name' => $pets[ $i ][0], 'photo' => '', 'breed' => $pets[ $i ][1], 'age' => $pets[ $i ][2], 'org' => '', 't' => time() * 1000 );
	}
} elseif ( $on( 'shortlist' ) || $on( 'apply' ) && ! $on( 'foster' ) ) {
	$press = array_merge( $press, array( '.pm-card:nth-child(1) [data-pm-select]', '.pm-card:nth-child(2) [data-pm-select]' ) );
}
if ( $on( 'apply' ) ) {
	// To the About you step, then Next with nothing filled in, to show its errors.
	$press = array_merge( $press, array( $on( 'foster' ) ? '[data-pm-action="foster-pet"]' : '[data-pm-action="apply-open"]', '[data-pm-action="apply-next"]', '[data-pm-action="apply-next"]' ) );
}
$labels = array_filter( array( 'teaser' => 'newest teaser', 'same_site' => 'same-site embed', 'hide_breed' => 'breed hidden', 'pawlytics' => 'Pawlytics', 'featured' => 'featured strip', 'foster' => 'needs-foster list', 'petpage' => 'Pet page', 'adopted' => 'Success story' ), $on, ARRAY_FILTER_USE_KEY );
?>
<!doctype html>
<html lang="en">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title>Purrfect Match - Public Widget Preview</title>
	<link rel="stylesheet" href="../assets/css/purrfect-match.css">
	<style>
		html, body { margin: 0; min-height: 100%; background: #eee9e2; }
		body { padding: clamp(14px, 3vw, 42px); }
		.preview-note { max-width: 76rem; margin: 0 auto 14px; color: #6f675d; font: 700 12px/1.4 "Avenir Next", Avenir, "Segoe UI", sans-serif; letter-spacing: .08em; text-transform: uppercase; }
		@media (max-width: 520px) { body { padding: 10px; } .preview-note { margin: 4px 4px 10px; } }
		.preview-petpage { max-width: 48rem; margin: 0 auto; padding: 24px; background: #fff; color: #1b1714; font: 16px/1.6 Georgia, serif; }
		.preview-petpage h1 { margin-top: 0; }
	</style>
</head>
<body>
	<div class="preview-note"><?php echo esc_html( implode( ' / ', array_merge( array( 'Purrfect Match ' . PURRFECT_MATCH_VERSION, 'Public adoption grid', $state ), array_values( $labels ) ) ) ); ?></div>
	<?php echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the plugin's own markup. ?>

	<script>
	( function () {
		var state = <?php echo json_encode( $state ); ?>;
		var animals = <?php echo json_encode( $animals, JSON_HEX_TAG ); ?>;
		var press = <?php echo json_encode( $press, JSON_HEX_TAG ); ?>;
		var answer = function ( body ) {
			return Promise.resolve( { ok: true, status: 200, json: function () { return Promise.resolve( body ); } } );
		};
		// Each view starts fresh: no picks or lists kept from the last one.
		try {
			window.localStorage.clear();
			window.localStorage.setItem( 'pmshortlist:v1<?php echo $pawlytics ? ':pawlytics' : ''; ?>', <?php echo json_encode( json_encode( array( 'v' => 1, 'pets' => $picked ) ), JSON_HEX_TAG ); ?> );
		} catch ( e ) {}
		window.fetch = function ( url, options ) {
			var sent = String( options && options.body || '' );
			if ( /\/applications\/token/.test( url ) ) {
				return answer( { token: 'preview' } );
			}
			if ( /\/applications/.test( url ) ) {
				return answer( { ok: true, pets: [] } );
			}
			if ( /GetOrganization/.test( sent ) ) {
				return answer( { data: { getOrganization: { organizationId: '11111111-1111-4111-8111-111111111111' }, organization: { organizationId: '11111111-1111-4111-8111-111111111111' } } } );
			}
			if ( ! /SearchAnimal/.test( sent ) ) {
				return Promise.reject( new Error( 'Nothing else is stood in' ) );
			}
			if ( state === 'loading' ) {
				return new Promise( function () {} );
			}
			if ( state === 'error' ) {
				return Promise.reject( new Error( 'The preview\'s error state' ) );
			}
			var found = state === 'empty' ? [] : animals;
			return answer( { data: { searchAnimal: { totalCount: found.length, animals: found } } } );
		};
		window.addEventListener( 'load', function () {
			var tries = 0;
			var next = function () {
				var target = press.length ? document.querySelector( press[ 0 ] ) : null;
				if ( target ) {
					target.click();
					press.shift();
				}
				if ( press.length && ++tries < 100 ) {
					window.setTimeout( next, 50 );
				}
			};
			next();
		} );
	}() );
	</script>
	<script src="../assets/js/purrfect-match.js"></script>
</body>
</html>
