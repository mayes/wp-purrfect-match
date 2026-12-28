/**
 * Purrfect Match — front-end runtime.
 *
 * Loads adoptable pets directly from Petfinder's GraphQL endpoint in the
 * visitor's browser (no API key, no server round-trip), then powers the
 * filter / chip / shuffle / clear UI from the widget's design mockup.
 *
 * The data layer mirrors Petfinder's own pet-scroller widget:
 *   - resolve organization display IDs (e.g. "XY1234") to UUIDs, then
 *   - run the SearchAnimal query for that organization.
 * Breed / size / age come back on every animal, so filtering happens
 * instantly in the browser against the loaded set.
 */
(function () {
	'use strict';

	/* ----------------------------------------------------------------- */
	/* GraphQL queries (verbatim from the public pet-scroller widget).   */
	/* ----------------------------------------------------------------- */

	var ORG_QUERY =
		'query GetOrganization($organizationId: String!, $idType: String!) {' +
		'  organization(id: $organizationId, idType: $idType) {' +
		'    organizationName displayId organizationId' +
		'  }' +
		'}';

	// Shortcode input never reaches GraphQL directly. These two fixed variable
	// values are the complete public sort allow-list.
	function normalizeSortMode( value ) {
		return value === 'newest' ? 'newest' : 'default';
	}

	// Variable value for the newest request (default mode sends no variable).
	function searchSort() {
		return [ { field: 'publish_time', order: 'DESC' } ];
	}

	// Build the search query. When rich is true, request the optional
	// `description` field (the pet's "story"); if the endpoint doesn't support
	// it the caller downgrades to the proven query, so this can't break. Newest
	// mode requests publication metadata only to support Petfinder's verified
	// server-side ordering contract; normalized pet records never retain it.
	// Default mode keeps the exact inline sort literal production has always
	// sent (no variable to type-check). Only the opt-in newest mode binds the
	// $sort variable, and it falls back to this default request on failure.
	function buildSearchQuery( rich, sortMode ) {
		var newest = normalizeSortMode( sortMode ) === 'newest';
		return 'query SearchAnimal($pagination: PaginationInfoInput!, $filters: AnimalSearchFiltersInput!' + ( newest ? ', $sort: [SortInput!]!' : '' ) + ') {' +
			'  searchAnimal(pagination: $pagination, sort: ' + ( newest ? '$sort' : '{ field: "animal_type", order: "desc" }' ) + ', filters: $filters) {' +
			'    totalCount' +
			'    animals {' +
			'      animalId' +
			'      animalName' +
			'      primaryPhotoId' +
			( newest ? '      meta { publishTime }' : '' ) +
			( rich ? '      description' : '' ) +
			'      physical { size { label } breed { primary mixed } age { label value } }' +
			'      _contact { address { city state } }' +
			'      publicUrl { url }' +
			'    }' +
			'  }' +
			'}';
	}

	var UUID_RE = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i;

	// Order dropdown values sensibly instead of plain alphabetical.
	var VALUE_ORDER = {
		size: [ 'Small', 'Medium', 'Large', 'Extra Large', 'X-Large' ],
		age: [ 'Baby', 'Kitten', 'Puppy', 'Young', 'Adult', 'Senior', 'Mature' ],
		sex: [ 'Female', 'Male' ],
		good: [ 'Dogs', 'Cats', 'Children' ]
	};

	// sex and good only exist in the markup on a Pawlytics site.
	var FILTER_ORDER = [ 'breed', 'size', 'age', 'sex', 'good' ];

	// Per-request page size when fetching the full set (kept small for safety).
	var PAGE_SIZE = 24;
	// Later pages are fetched a few at a time, not all at once.
	var PAGE_CONCURRENCY = 4;

	// Short-lived localStorage cache: be a good citizen of the shared Petfinder
	// endpoint by not re-fetching identical listings on every page view.
	var CACHE_PREFIX = 'pmcache:v2:';
	var CARD_STORY = 600; // Characters of a Story a Card carries, as Purrfect_Match_REST::CARD_STORY.
	var CACHE_TTL_MS = 10 * 60 * 1000; // 10 minutes.

	// Module-level cache so multiple widgets / repeat loads share org lookups.
	var orgCache = {};

	// Shortlist (Applications module): one per site, in the visitor's browser,
	// holding public Pet fields only (ADR 0007). Every Widget on the page
	// re-renders its strip when it changes.
	var SHORTLIST_KEY = 'pmshortlist:v1';
	var SHORTLIST_TTL_MS = 30 * 24 * 60 * 60 * 1000; // 30 days.
	var shortlistListeners = [];

	// Picks kept for this page view when the browser won't store them, by key.
	// Once a write has failed these win: what is stored is out of date.
	var unsavedPicks = {};

	// The stored list as it is, expired picks included.
	function storedShortlist() {
		if ( Object.prototype.hasOwnProperty.call( unsavedPicks, SHORTLIST_KEY ) ) {
			return unsavedPicks[ SHORTLIST_KEY ];
		}
		try {
			var obj = JSON.parse( window.localStorage.getItem( SHORTLIST_KEY ) || 'null' );
			return obj && Array.isArray( obj.pets ) ? obj.pets : [];
		} catch ( e ) {
			return [];
		}
	}

	function readShortlist() {
		var now = Date.now();
		return storedShortlist().filter( function ( pet ) {
			return pet && typeof pet.id === 'string' && typeof pet.t === 'number' && now - pet.t <= SHORTLIST_TTL_MS;
		} );
	}

	function writeShortlist( pets ) {
		try {
			window.localStorage.setItem( SHORTLIST_KEY, JSON.stringify( { v: 1, pets: pets } ) );
			delete unsavedPicks[ SHORTLIST_KEY ];
		} catch ( e ) {
			unsavedPicks[ SHORTLIST_KEY ] = pets.slice();
		}
		shortlistListeners.forEach( function ( listener ) {
			listener();
		} );
	}

	// The page address (#apply) belongs to one Widget at a time. Each Widget
	// with the built-in form is listed here; opening one closes the others.
	// #apply=ID is a Pet page's Apply button linking to the Listing page.
	var applyTargets = [];

	// The ID in #apply=ID; null for any other address.
	function applyHashId() {
		var match = /^#apply=(.*)$/.exec( ( window.location && window.location.hash ) || '' );
		if ( ! match ) {
			return null;
		}
		try {
			return decodeURIComponent( match[ 1 ] );
		} catch ( e ) {
			return '';
		}
	}

	// Whether something inside root can stick to the bottom of the screen. Not
	// when an element around it clips or scrolls: it would stick to that instead.
	function canStick( root ) {
		if ( ! window.CSS || ! window.CSS.supports || ! window.getComputedStyle || ! window.CSS.supports( 'overflow', 'clip' ) ) {
			return false; // The Widget's own frame clips with overflow: clip.
		}
		function clips( el ) {
			var style = window.getComputedStyle( el );
			return /auto|scroll|hidden|overlay/.test( style.overflowX + ' ' + style.overflowY );
		}
		for ( var el = root.parentElement; el && el !== document.body && el !== document.documentElement; el = el.parentElement ) {
			if ( clips( el ) ) {
				return false;
			}
		}
		// Overflow on body alone applies to the page; with html's set too, to body itself.
		return ! ( clips( document.body ) && clips( document.documentElement ) );
	}

	// Where an application form is open for the picks.
	var APPLY_HASH = '#apply';
	// Where a foster form is open. Never followed: only the page that opened it knows for which Pet.
	var FOSTER_HASH = '#apply-foster';

	// Give an open form its own step in the browser's history, so Back closes it.
	// The step is marked with the form's address, to tell it from the page's own.
	// Call it before opening the form: the browser keeps the place in the list to return to.
	var steppingBack = false; // The browser steps back a moment after it's asked to.
	var pushAfter = ''; // A form opened in that moment: its step comes after.
	function pushHash( hash ) {
		abandoned[ hash ] = false;
		if ( steppingBack ) {
			pushAfter = hash;
			return;
		}
		if ( window.location && window.history && window.history.pushState && window.location.hash !== hash ) {
			window.history.pushState( { pmForm: hash }, '', window.location.pathname + window.location.search + hash );
		}
	}

	// Whether the address is this form's: an adoption form also answers to #apply=<Pet>.
	function isAddressOf( hash ) {
		return !! window.location && ( window.location.hash === hash || ( hash === APPLY_HASH && applyHashId() !== null ) );
	}

	// Take a form's address away without a jump. Its step in the history stays, still marked.
	function clearHash( hash ) {
		if ( isAddressOf( hash ) && window.history && window.history.replaceState ) {
			window.history.replaceState( window.history.state || null, '', window.location.pathname + window.location.search );
		}
	}

	// A closed form's address goes. Its own step is stepped back over, so the
	// visitor's next Back isn't a press that does nothing. Only when they closed the
	// form themselves: if the address changed, the browser has already moved.
	var following = false;
	var cameBack = false; // The address changed because leaveHash() stepped back.
	var abandoned = {}; // Addresses of forms closed while another form's step lay on top.
	function leaveHash( hash ) {
		var state = window.history ? window.history.state : null;
		if ( steppingBack ) {
			pushAfter = '';
			return;
		}
		if ( ! following && state && state.pmForm === hash && window.history.back ) {
			steppingBack = true;
			window.history.back();
		} else {
			abandoned[ hash ] = ! following && ! isAddressOf( hash );
			clearHash( hash );
		}
	}

	// Ask before the page is left while a form holds unsent answers. They are
	// never stored in the browser (ADR 0007), so leaving loses them. Listening
	// only while needed keeps the browser's quick Back and Forward otherwise.
	var unsentForms = [];
	function askBeforeLeaving( e ) {
		e.preventDefault();
		e.returnValue = ''; // Older browsers ask only for this.
	}
	function holdPage( form, unsent ) {
		var had = unsentForms.length;
		unsentForms = unsentForms.filter( function ( other ) {
			return other !== form;
		} ).concat( unsent ? [ form ] : [] );
		if ( window.addEventListener && window.removeEventListener && !! had !== !! unsentForms.length ) {
			window[ had ? 'removeEventListener' : 'addEventListener' ]( 'beforeunload', askBeforeLeaving );
		}
	}

	// Close every open form but one, leaving the address and focus alone.
	function closeOtherForms( keep ) {
		applyTargets.forEach( function ( target ) {
			if ( target !== keep ) {
				target.close( true );
			}
		} );
	}

	// Foster forms on the page. Their address closes them but never opens one.
	var fosterForms = [];
	function followFosterHash() {
		var isOpen = function ( form ) {
			return form.isOpen();
		};
		if ( isAddressOf( FOSTER_HASH ) ) {
			if ( ! fosterForms.some( isOpen ) ) {
				clearHash( FOSTER_HASH );
			}
			return;
		}
		var adopting = isAddressOf( APPLY_HASH );
		var closing = fosterForms.filter( isOpen );
		closing.forEach( function ( form ) {
			form.close( adopting );
		} );
		if ( adopting && closing.length ) {
			// Back from a foster form to the adoption form it was opened over.
			applyTargets.filter( isOpen ).forEach( function ( target ) {
				target.focus();
			} );
		}
	}

	// Act on the address, on load and when it changes.
	function followApplyHash( changed ) {
		var step = window.history ? window.history.state : null;
		if ( changed && abandoned[ APPLY_HASH ] && isAddressOf( APPLY_HASH ) && ( cameBack || ( step && step.pmForm === APPLY_HASH ) ) ) {
			// Back on the step of a form that was cancelled under another one: it stays closed.
			abandoned[ APPLY_HASH ] = false;
			clearHash( APPLY_HASH );
			return;
		}
		var id = applyHashId();
		// The full list answers before a Featured strip.
		var targets = applyTargets.filter( function ( target ) {
			return ! target.featured;
		} ).concat( applyTargets.filter( function ( target ) {
			return target.featured;
		} ) );
		if ( id !== null ) {
			// Pawlytics only: Petfinder Pets have no page here to link from, and
			// their list isn't loaded yet when the address is read.
			targets = targets.filter( function ( target ) {
				return target.byId;
			} );
			if ( ! targets.length ) {
				return;
			}
			var listing = targets.filter( function ( target ) {
				return target.lists( id );
			} );
			if ( listing.length ) {
				listing[ 0 ].apply( id );
			} else {
				closeOtherForms( null );
				targets[ 0 ].missing();
			}
		} else if ( window.location && window.location.hash === APPLY_HASH ) {
			// A Widget's own Apply has already opened its form by now.
			if ( targets.length && ! targets.some( function ( target ) {
				return target.isOpen();
			} ) ) {
				targets[ 0 ].open();
			}
		} else if ( changed ) {
			targets.forEach( function ( target ) {
				target.close();
			} );
		}
	}

	/* ----------------------------------------------------------------- */
	/* Small helpers.                                                    */
	/* ----------------------------------------------------------------- */

	function ready( fn ) {
		if ( document.readyState !== 'loading' ) {
			fn();
		} else {
			document.addEventListener( 'DOMContentLoaded', fn );
		}
	}

	function each( list, fn ) {
		Array.prototype.forEach.call( list, fn );
	}

	function escapeHtml( s ) {
		return String( s == null ? '' : s )
			.replace( /&/g, '&amp;' )
			.replace( /</g, '&lt;' )
			.replace( />/g, '&gt;' )
			.replace( /"/g, '&quot;' )
			.replace( /'/g, '&#39;' );
	}

	// Small, consistent line icons for markup rendered in the browser. Paths are
	// static plugin code; labels live on the surrounding controls.
	function icon( name ) {
		var paths = {
			paw: '<ellipse cx="12" cy="15.5" rx="4.6" ry="3.8"></ellipse><circle cx="5.5" cy="10" r="2"></circle><circle cx="9.5" cy="6.5" r="2"></circle><circle cx="14.5" cy="6.5" r="2"></circle><circle cx="18.5" cy="10" r="2"></circle>',
			book: '<path d="M4 5.5A3.5 3.5 0 0 1 7.5 2H11v16H7.5A3.5 3.5 0 0 0 4 21.5Z"></path><path d="M20 5.5A3.5 3.5 0 0 0 16.5 2H13v16h3.5a3.5 3.5 0 0 1 3.5 3.5Z"></path>',
			arrow: '<path d="M5 12h14M13 6l6 6-6 6"></path>',
			back: '<path d="M19 12H5M11 6l-6 6 6 6"></path>',
			close: '<path d="m6 6 12 12M18 6 6 18"></path>',
			refresh: '<path d="M20 7v5h-5M4 17v-5h5"></path><path d="M6.1 9a7 7 0 0 1 11.7-2.6L20 9M4 15l2.2 2.6A7 7 0 0 0 17.9 15"></path>',
			search: '<circle cx="11" cy="11" r="7"></circle><path d="m20 20-4-4"></path>',
			mail: '<rect x="3" y="5" width="18" height="14" rx="2"></rect><path d="m3 7 9 6 9-6"></path>'
		};
		return '<svg class="pm-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false">' + ( paths[ name ] || paths.paw ) + '</svg>';
	}

	// Defense-in-depth for URL sinks: allow only http(s) / relative / anchor URLs
	// so a hostile scheme can never reach an href/src. Control chars and spaces
	// — which browsers strip before scheme parsing, enabling "java\tscript:"
	// style bypasses — are removed first.
	function safeUrl( u ) {
		var s = String( u == null ? '' : u ).replace( /[\x00-\x20]+/g, '' );
		if ( ! s ) {
			return '';
		}
		if ( /^https?:\/\//i.test( s ) ) {
			return s;
		}
		// Reject protocol-relative ("//host") and anything else declaring a scheme.
		if ( /^\/\//.test( s ) || /^[a-z][a-z0-9+.-]*:/i.test( s ) ) {
			return '';
		}
		return s;
	}

	// Petfinder may return names containing HTML entities; decode for display.
	var decoderEl = null;
	function decodeEntities( s ) {
		if ( ! s ) {
			return '';
		}
		if ( s.indexOf( '&' ) === -1 ) {
			return s;
		}
		if ( ! decoderEl ) {
			decoderEl = document.createElement( 'textarea' );
		}
		decoderEl.innerHTML = s;
		return decoderEl.value;
	}

	function isUUID( id ) {
		return typeof id === 'string' && UUID_RE.test( id );
	}

	/* ----------------------------------------------------------------- */
	/* Data layer.                                                       */
	/* ----------------------------------------------------------------- */

	// How long to wait for an answer before giving up on it. Sending an
	// application gets longer: the site may be emailing before it replies.
	var LIST_TIMEOUT_MS = 20000;
	var APPLY_TIMEOUT_MS = 45000;
	// The site refuses a form sent within 5 seconds of its token (bots are quick).
	var RESEND_WAIT_MS = 6000;

	// fetch(), then read( response ), within ms altogether: a stalled body
	// counts as much as a stalled connection. An answer after that is ignored.
	function fetchWithin( ms, url, init, read ) {
		return new Promise( function ( resolve, reject ) {
			var controller = typeof window.AbortController === 'function' ? new window.AbortController() : null;
			var timer = setTimeout( function () {
				reject( new Error( 'Timed out' ) );
				if ( controller ) {
					controller.abort();
				}
			}, ms );
			if ( controller ) {
				init.signal = controller.signal;
			}
			var request;
			try {
				request = fetch( url, init );
			} catch ( e ) {
				request = Promise.reject( e );
			}
			request.then( read ).then( function ( value ) {
				clearTimeout( timer );
				resolve( value );
			}, function ( e ) {
				clearTimeout( timer );
				reject( e );
			} );
		} );
	}

	function gql( apiBase, query, variables ) {
		return fetchWithin( LIST_TIMEOUT_MS, apiBase, {
			method: 'POST',
			headers: { 'Content-Type': 'application/json' },
			body: JSON.stringify( { query: query, variables: variables } )
		}, function ( res ) {
			if ( ! res.ok ) {
				throw new Error( 'HTTP error ' + res.status );
			}
			return res.json();
		} ).then( function ( json ) {
			if ( json && json.errors && json.errors.length ) {
				throw new Error( json.errors[ 0 ].message || 'GraphQL error' );
			}
			return json ? json.data : null;
		} );
	}

	// Sentinel for an organization lookup that failed (network / GraphQL error),
	// as opposed to one that cleanly returned no organization.
	var ORG_LOOKUP_FAILED = {};

	// Resolve a single display ID (or pass through a UUID) to an org UUID.
	function resolveOrg( apiBase, displayId ) {
		if ( isUUID( displayId ) ) {
			return Promise.resolve( displayId );
		}
		var key = apiBase + '|' + displayId;
		if ( orgCache[ key ] ) {
			return orgCache[ key ];
		}
		var p = gql( apiBase, ORG_QUERY, { organizationId: displayId, idType: 'display_id' } )
			.then( function ( data ) {
				var uuid = ( data && data.organization && data.organization.organizationId ) || null;
				if ( ! uuid ) {
					delete orgCache[ key ];
				}
				return uuid;
			} )
			.catch( function () {
				// A transient failure is not "not found": flag it so the caller
				// can avoid caching a partial result for the full org set.
				delete orgCache[ key ];
				return ORG_LOOKUP_FAILED;
			} );
		orgCache[ key ] = p;
		return p;
	}

	function resolveOrgs( apiBase, ids ) {
		return Promise.all(
			ids.map( function ( id ) {
				return resolveOrg( apiBase, id );
			} )
		).then( function ( list ) {
			var uuids = list.filter( function ( x ) {
				return typeof x === 'string' && x !== '';
			} );
			uuids.partial = list.indexOf( ORG_LOOKUP_FAILED ) !== -1;
			return uuids;
		} );
	}

	// Fetch one page. PAGE_SIZE is kept conservative (matches Petfinder's own
	// widget) so the request is never rejected for an over-large page.
	// Whether the endpoint supports the optional `description` field, cached per
	// endpoint so the probe only happens once.
	function richState( cfg ) {
		try {
			return window.localStorage.getItem( 'pmrich:v1:' + cfg.apiBase );
		} catch ( e ) {
			return null;
		}
	}

	function setRichState( cfg, value ) {
		try {
			window.localStorage.setItem( 'pmrich:v1:' + cfg.apiBase, value );
		} catch ( e ) {
			/* best-effort */
		}
	}

	function delay( ms ) {
		return new Promise( function ( resolve ) {
			setTimeout( resolve, ms );
		} );
	}

	// Promise.all over items with at most `limit` calls of fn in flight.
	// Results keep input order; the first rejection rejects the whole set.
	function mapLimit( items, limit, fn ) {
		return new Promise( function ( resolve, reject ) {
			var results = new Array( items.length );
			var next = 0;
			var done = 0;
			var failed = false;
			if ( ! items.length ) {
				resolve( results );
				return;
			}
			function run() {
				if ( failed || next >= items.length ) {
					return;
				}
				var i = next++;
				Promise.resolve( fn( items[ i ] ) ).then( function ( r ) {
					results[ i ] = r;
					done++;
					if ( done === items.length ) {
						resolve( results );
					} else {
						run();
					}
				}, function ( e ) {
					failed = true;
					reject( e );
				} );
			}
			for ( var k = 0; k < Math.min( limit, items.length ); k++ ) {
				run();
			}
		} );
	}

	// One page. Parses the body even on a 4xx so an "unknown field" validation
	// error (which Apollo returns as HTTP 400) can be detected and downgraded.
	function searchPage( cfg, orgUuids, fromPage, rich, sortMode ) {
		var filters = {
			animal_type: [ cfg.type ],
			adoption_status: cfg.status
		};
		if ( orgUuids && orgUuids.length ) {
			filters.organization_id = orgUuids;
		}
		var variables = {
			isConsumer: true,
			filters: filters,
			pagination: { fromPage: fromPage, pageSize: PAGE_SIZE }
		};
		if ( normalizeSortMode( sortMode ) === 'newest' ) {
			variables.sort = searchSort( sortMode );
		}
		return fetchWithin( LIST_TIMEOUT_MS, cfg.apiBase, {
			method: 'POST',
			headers: { 'Content-Type': 'application/json' },
			body: JSON.stringify( { query: buildSearchQuery( rich, sortMode ), variables: variables } )
		}, function ( res ) {
			// Apollo returns the validation error body with HTTP 400, so parse
			// the JSON regardless of status to detect an unsupported field.
			return res.json().then(
				function ( json ) {
					if ( json && json.errors && json.errors.length ) {
						var err = new Error( json.errors[ 0 ].message || 'GraphQL error' );
						err.graphql = true;
						if ( json.errors.some( function ( graphError ) {
							return graphError && /Cannot query field\s+(?:["']description["']|description\b)/i.test( graphError.message || '' );
						} ) ) {
							err.unknownDescription = true;
						}
						throw err;
					}
					if ( ! res.ok ) {
						throw new Error( 'HTTP error ' + res.status );
					}
					var sa = ( json && json.data && json.data.searchAnimal ) || {};
					return { totalCount: sa.totalCount || 0, animals: sa.animals || [] };
				},
				function () {
					throw new Error( 'HTTP error ' + res.status );
				}
			);
		} );
	}

	// Fetch the full set for the org (up to cfg.limit). Page 0 first to learn
	// totalCount (and whether `description` is supported), then the remaining
	// pages in parallel — so filters and counts operate on every animal.
	function fetchAnimalsForSort( cfg, orgUuids, sortMode ) {
		// limit 0 (or unset) = fetch all, bounded by a high safety ceiling.
		var cap = cfg.limit > 0 ? cfg.limit : 1000;
		var wantRich = !! cfg.showBios && richState( cfg ) !== 'no';

		function firstPage() {
			if ( ! wantRich ) {
				return searchPage( cfg, orgUuids, 0, false, sortMode ).then( function ( r ) {
					r._rich = false;
					return r;
				} );
			}
			return searchPage( cfg, orgUuids, 0, true, sortMode ).then( function ( r ) {
				setRichState( cfg, 'yes' );
				r._rich = true;
				return r;
			} ).catch( function ( e ) {
				// `description` not supported here: remember and use the proven query.
				if ( e && e.unknownDescription ) {
					setRichState( cfg, 'no' );
					return searchPage( cfg, orgUuids, 0, false, sortMode ).then( function ( r ) {
						r._rich = false;
						return r;
					} );
				}
				throw e;
			} );
		}

		return firstPage().then( function ( first ) {
			var useRich = first._rich;
			var animals = first.animals.slice();
			var total = Math.min( first.totalCount || animals.length, cap );
			// What to show, tagged short when Petfinder has more than this
			// (the ceiling, or a page that came back with less).
			function shown() {
				var list = animals.slice( 0, cap );
				list.short = list.length < ( first.totalCount || 0 );
				return list;
			}
			if ( ! first.animals.length || animals.length >= total ) {
				return shown();
			}
			var pages = Math.ceil( total / PAGE_SIZE );
			var rest = [];
			for ( var p = 1; p < pages; p++ ) {
				rest.push( p );
			}
			// A large org can need dozens of pages: run a few at a time, and
			// retry a page once on a transport error (GraphQL errors are
			// deterministic, so those fail fast and let the caller fall back).
			return mapLimit( rest, PAGE_CONCURRENCY, function ( page ) {
				return searchPage( cfg, orgUuids, page, useRich, sortMode ).catch( function ( e ) {
					if ( e && e.graphql ) {
						throw e;
					}
					return delay( 400 ).then( function () {
						return searchPage( cfg, orgUuids, page, useRich, sortMode );
					} );
				} );
			} ).then( function ( results ) {
				results.forEach( function ( r ) {
					animals = animals.concat( r.animals );
				} );
				// Pages are fetched in parallel after page 0, so a listing
				// published in between shifts a pet across a page boundary and
				// returns it twice. Keep the first occurrence of each animal.
				var seen = {};
				animals = animals.filter( function ( a ) {
					var id = a && a.animalId;
					if ( ! id ) {
						return true;
					}
					if ( seen[ id ] ) {
						return false;
					}
					seen[ id ] = true;
					return true;
				} );
				return shown();
			} );
		} );
	}

	// Newest is an additive enhancement. If Petfinder rejects its sort input or
	// publication metadata (or a later newest page), restart from page zero with
	// the long-proven default request so the widget still renders current pets.
	// The fallback result is tagged (sortFallback) so the caller never caches
	// default-ordered pets under the newest cache key — locally or in the shared
	// server cache — where they would masquerade as newest for the full TTL.
	function fetchAllAnimals( cfg, orgUuids ) {
		var requestedSort = normalizeSortMode( cfg.sort );
		return fetchAnimalsForSort( cfg, orgUuids, requestedSort ).catch( function ( err ) {
			if ( requestedSort === 'newest' ) {
				return fetchAnimalsForSort( cfg, orgUuids, 'default' ).then( function ( animals ) {
					animals.sortFallback = true;
					return animals;
				} );
			}
			throw err;
		} );
	}

	// Collapse runs of spaces but keep paragraph breaks (the story panel uses
	// white-space: pre-line, and the shared cache preserves line breaks).
	function tidyStory( text ) {
		return text
			.replace( /\r\n?/g, '\n' )
			.replace( /[^\S\n]+/g, ' ' )
			.replace( / ?\n ?/g, '\n' )
			.replace( /\n{3,}/g, '\n\n' )
			.trim();
	}

	// The start of a long Story, to a whole word, so a Card reads the same
	// loaded live or from either cache. Same rule and length as the server's
	// Purrfect_Match_Pet_Pages::card_story(); the Pet's profile has the rest.
	function cardStory( text ) {
		// Characters as the server counts them: a surrogate pair is one.
		var chars = text.match( /[\uD800-\uDBFF][\uDC00-\uDFFF]|[\s\S]/g ) || [];
		if ( chars.length <= CARD_STORY ) {
			return text;
		}
		var start = chars.slice( 0, CARD_STORY ).join( '' );
		// Drop the last, cut word; not a long run without spaces, as in Japanese.
		var whole = start.replace( /\s+(?:[\uD800-\uDBFF][\uDC00-\uDFFF]|\S){0,40}$/, '' );
		return ( whole === start ? chars.slice( 0, CARD_STORY - 1 ).join( '' ) : whole ) + '…';
	}

	// Map a raw GraphQL animal onto the flat shape the UI renders.
	function normalize( a, cfg ) {
		var phys = a.physical || {};
		var breedObj = phys.breed || {};
		var breed = breedObj.primary || '';
		if ( breed && breedObj.mixed === true ) {
			breed = String( ( cfg.strings && cfg.strings.breedMix ) || '{breed} Mix' ).split( '{breed}' ).join( breed );
		}
		var addr = ( a._contact && a._contact.address ) || {};
		var base = cfg.petfinderUrl || '';
		var photoBase = cfg.s3Url || '';
		if ( base && base.charAt( base.length - 1 ) !== '/' ) {
			base += '/';
		}
		if ( photoBase && photoBase.charAt( photoBase.length - 1 ) !== '/' ) {
			photoBase += '/';
		}
		// base ends with "/"; drop any leading "/" on the path to avoid "//".
		var path = ( a.publicUrl && a.publicUrl.url ) || '';
		if ( path.charAt( 0 ) === '/' ) {
			path = path.slice( 1 );
		}

		return {
			id: a.animalId,
			name: decodeEntities( a.animalName || '' ),
			breed: breed,
			size: ( phys.size && phys.size.label ) || '',
			age: ( phys.age && phys.age.label ) || '',
			city: addr.city || '',
			state: addr.state || '',
			bio: a.description ? cardStory( tidyStory( decodeEntities( String( a.description ) ) ) ) : '',
			photo: a.primaryPhotoId ? ( photoBase + String( a.primaryPhotoId ).replace( /^\/+/, '' ) ) : '',
			url: path ? ( base + path + '/details' ) : ( cfg.petfinderUrl || '#' )
		};
	}

	function cacheKey( cfg ) {
		var orgs = Array.isArray( cfg.organization ) ? cfg.organization.slice().sort().join( ',' ) : '';
		return CACHE_PREFIX + [
			cfg.apiBase,
			cfg.s3Url,
			cfg.petfinderUrl,
			orgs,
			cfg.type,
			cfg.status,
			normalizeSortMode( cfg.sort ),
			cfg.limit,
			cfg.showBios ? 'rich' : 'basic'
		].join( '|' );
	}

	function readCache( cfg ) {
		try {
			var raw = window.localStorage.getItem( cacheKey( cfg ) );
			if ( ! raw ) {
				return null;
			}
			var obj = JSON.parse( raw );
			if ( ! obj || typeof obj.t !== 'number' || ! Array.isArray( obj.cats ) ) {
				return null;
			}
			if ( ( Date.now() - obj.t ) > CACHE_TTL_MS ) {
				window.localStorage.removeItem( cacheKey( cfg ) );
				return null;
			}
			return obj.cats;
		} catch ( e ) {
			return null;
		}
	}

	// The per-visitor copy is always stamped with the local clock so it lives a
	// full CACHE_TTL_MS for this browser (the shared/server copy has its own,
	// independent, server-side lifetime).
	function writeCache( cfg, cats ) {
		var key = cacheKey( cfg );
		var value = JSON.stringify( { t: Date.now(), cats: cats } );
		try {
			pruneCache( key, false );
			window.localStorage.setItem( key, value );
		} catch ( e ) {
			// Likely over quota: drop every other copy this plugin owns, retry once.
			try {
				pruneCache( key, true );
				window.localStorage.setItem( key, value );
			} catch ( e2 ) {
				/* storage unavailable / full / blocked — caching is best-effort. */
			}
		}
	}

	// Remove this plugin's expired or older-format visitor-cache entries (or,
	// with all=true, every entry except `keep`). Other sites' keys are untouched.
	function pruneCache( keep, all ) {
		var store = window.localStorage;
		var doomed = [];
		for ( var i = 0; i < store.length; i++ ) {
			var k = store.key( i );
			if ( ! k || k === keep || k.indexOf( 'pmcache:' ) !== 0 ) {
				continue;
			}
			var stale = all || k.indexOf( CACHE_PREFIX ) !== 0;
			if ( ! stale ) {
				try {
					var obj = JSON.parse( store.getItem( k ) );
					stale = ! obj || typeof obj.t !== 'number' || ( Date.now() - obj.t ) > CACHE_TTL_MS;
				} catch ( e ) {
					stale = true;
				}
			}
			if ( stale ) {
				doomed.push( k );
			}
		}
		doomed.forEach( function ( k ) {
			store.removeItem( k );
		} );
	}

	// Shared (server) cache: visitors read; only capable, logged-in users write.
	function serverGet( cfg ) {
		var url = cfg.restUrl + ( cfg.restUrl.indexOf( '?' ) === -1 ? '?' : '&' ) + 'key=' + encodeURIComponent( cacheKey( cfg ) );
		return fetchWithin( LIST_TIMEOUT_MS, url, { headers: { Accept: 'application/json' } }, function ( r ) {
			return r.ok ? r.json() : null;
		} )
			.then( function ( j ) {
				return ( j && Array.isArray( j.cats ) ) ? j.cats : null;
			} )
			.catch( function () {
				return null;
			} );
	}

	function serverPut( cfg, cats ) {
		try {
			fetch( cfg.restUrl, {
				method: 'POST',
				headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': cfg.restNonce || '' },
				body: JSON.stringify( { key: cacheKey( cfg ), cats: cats } )
			} ).catch( function () {} );
		} catch ( e ) {
			/* best-effort refresh */
		}
	}

	/* ----------------------------------------------------------------- */
	/* Per-widget controller.                                            */
	/* ----------------------------------------------------------------- */

	/* ----------------------------------------------------------------- */
	/* The built-in application form, shared by the Widget and the       */
	/* standalone [purrfect_match_form] (Applications ticket 04; Foster  */
	/* ticket 03). ctx: root, el, message, announce, type, questions,    */
	/* applyUrl, tokenUrl, petsStep (or a function asked on each open),  */
	/* petsTitle, noPetsText, petsRequired, isPending, standalone,       */
	/* hide(), onClose(), and pets: { read(), remove( id ), sent() }.    */
	/* ----------------------------------------------------------------- */

	// Names one filled-in form, so the site can tell a resend from a second application.
	function newFormId() {
		var id = '';
		while ( id.length < 32 ) {
			id += Math.floor( Math.random() * 16 ).toString( 16 );
		}
		return id;
	}

	function createApplyForm( ctx ) {
		var root = ctx.root;
		var applyEl = ctx.el;
		var message = ctx.message;
		var announce = ctx.announce;
		var pets = ctx.pets;
		var applySteps = [];
		var applyState = null; // { step, answers, errors, alert, token, sending, done, restore }
		var hasPets = false; // Whether this opening has a Pets step.

		// The steps: a Pets step (always, or as ctx.petsStep() says each time
		// the form opens), then the question set's steps.
		function buildSteps() {
			hasPets = typeof ctx.petsStep === 'function' ? !! ctx.petsStep() : !! ctx.petsStep;
			applySteps = [];
			if ( hasPets ) {
				applySteps.push( { key: 'pets', title: ctx.petsTitle || message( 'applyPetsStep', 'Pets' ), questions: [] } );
			}
			each( Object.keys( ctx.questions || {} ), function ( key ) {
				var step = ctx.questions[ key ];
				if ( step && Array.isArray( step.questions ) ) {
					applySteps.push( { key: key, title: String( step.title || '' ), questions: step.questions } );
				}
			} );
		}

		if ( applyEl ) {
			buildSteps();
		}

		function applyQuestions() {
			var all = [];
			applySteps.forEach( function ( step ) {
				all = all.concat( step.questions );
			} );
			return all;
		}

		function progressText( index ) {
			var step = message( 'applyProgress', 'Step {n} of {total}', { n: index + 1, total: applySteps.length } );
			var kind = ctx.standalone ? message( 'applyKind', '' ) : ''; // On its own page, say which form this is.
			return kind ? kind + ' · ' + step : step;
		}

		function fieldId( key ) {
			return ( root.id || 'pm' ) + '-apply-' + key;
		}

		// Errors for one step, as { key: message }; also checks the Pets.
		function stepErrors( index ) {
			var errors = {};
			if ( applySteps[ index ].key === 'pets' && ctx.petsRequired && ! pets.read().length ) {
				errors.pets = message( 'applyNoPets', 'Choose at least one pet to apply for.' );
			}
			applySteps[ index ].questions.forEach( function ( q ) {
				var value = applyState.answers[ q.key ];
				if ( q.kind === 'checkbox' ) {
					if ( q.required && value !== true ) {
						errors[ q.key ] = message( 'applyTick', 'Please tick this box to continue.' );
					}
					return;
				}
				if ( q.kind === 'choices' ) {
					if ( q.required && ! ( Array.isArray( value ) && value.length ) ) {
						errors[ q.key ] = message( 'applyChooseOne', 'Please choose at least one.' );
					}
					return;
				}
				value = String( value || '' ).replace( /^\s+|\s+$/g, '' );
				if ( ! value ) {
					if ( q.required ) {
						errors[ q.key ] = message( 'applyRequired', 'Please answer this question.' );
					}
				} else if ( q.max && value.length > q.max ) {
					errors[ q.key ] = message( 'applyTooLong', 'Please keep this under {max} characters.', { max: q.max } );
				} else if ( q.kind === 'email' && ! /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test( value ) ) {
					errors[ q.key ] = message( 'applyEmail', 'Please enter an email address like name@example.com.' );
				}
			} );
			return errors;
		}

		function questionHtml( q ) {
			var id = fieldId( q.key );
			var value = applyState.answers[ q.key ];
			var error = applyState.errors[ q.key ];
			var described = [];
			if ( error ) {
				described.push( id + '-err' );
			}
			if ( q.help ) {
				described.push( id + '-help' );
			}
			var attrs = ' id="' + escapeHtml( id ) + '" data-pm-q="' + escapeHtml( q.key ) + '"' +
				( q.required ? ' required' : '' ) +
				( error ? ' aria-invalid="true"' : '' ) +
				( described.length ? ' aria-describedby="' + escapeHtml( described.join( ' ' ) ) + '"' : '' ) +
				( applyState.sending ? ' disabled' : '' );
			var help = q.help ? '<p class="pm-apply-help" id="' + escapeHtml( id ) + '-help">' + escapeHtml( q.help ) + '</p>' : '';
			var err = error ? '<p class="pm-apply-error" id="' + escapeHtml( id ) + '-err">' + escapeHtml( error ) + '</p>' : '';
			var optional = q.required ? '' : ' <span class="pm-apply-optional">' + escapeHtml( message( 'applyOptional', '(optional)' ) ) + '</span>';

			if ( q.kind === 'choices' ) {
				// Tick any that apply: a labelled group, described by the help and error.
				var ticked = Array.isArray( value ) ? value : [];
				var boxes = '';
				each( Object.keys( q.options || {} ), function ( optionValue, i ) {
					var boxId = id + '-' + i;
					boxes += '<label class="pm-apply-check" for="' + escapeHtml( boxId ) + '"><input type="checkbox" id="' + escapeHtml( boxId ) + '" data-pm-q="' + escapeHtml( q.key ) + '" value="' + escapeHtml( optionValue ) + '"' + ( ticked.indexOf( optionValue ) !== -1 ? ' checked' : '' ) + ( error ? ' aria-invalid="true" aria-describedby="' + escapeHtml( id ) + '-err"' : '' ) + ( applyState.sending ? ' disabled' : '' ) + '> <span>' + escapeHtml( q.options[ optionValue ] ) + '</span></label>';
				} );
				// The boxes carry aria-invalid (a group can't) and the error, so focus lands on
				// the first box and the error is read with it.
				return '<fieldset class="pm-apply-field pm-apply-choices" id="' + escapeHtml( id ) + '"' +
					( described.length ? ' aria-describedby="' + escapeHtml( described.join( ' ' ) ) + '"' : '' ) + '>' +
					'<legend class="pm-apply-label">' + escapeHtml( q.label ) + optional + '</legend>' + help + boxes + err + '</fieldset>';
			}
			if ( q.kind === 'checkbox' ) {
				return '<div class="pm-apply-field pm-apply-field--check">' +
					'<label class="pm-apply-check" for="' + escapeHtml( id ) + '"><input type="checkbox" value="1"' + attrs + ( value === true ? ' checked' : '' ) + '> <span>' + escapeHtml( q.label ) + '</span></label>' +
					help + err + '</div>';
			}
			var control;
			if ( q.kind === 'textarea' ) {
				control = '<textarea class="pm-input"' + attrs + ' rows="4" maxlength="' + ( q.max | 0 ) + '">' + escapeHtml( value ) + '</textarea>';
			} else if ( q.kind === 'select' ) {
				control = '<select class="pm-select"' + attrs + '><option value="">' + escapeHtml( message( 'applyChoose', 'Choose…' ) ) + '</option>';
				each( Object.keys( q.options || {} ), function ( optionValue ) {
					control += '<option value="' + escapeHtml( optionValue ) + '"' + ( optionValue === value ? ' selected' : '' ) + '>' + escapeHtml( q.options[ optionValue ] ) + '</option>';
				} );
				control += '</select>';
			} else {
				var type = q.kind === 'email' || q.kind === 'tel' ? q.kind : 'text';
				control = '<input class="pm-input" type="' + type + '"' + attrs + ' value="' + escapeHtml( value ) + '" maxlength="' + ( q.max | 0 ) + '"' + ( q.autocomplete ? ' autocomplete="' + escapeHtml( q.autocomplete ) + '"' : '' ) + '>';
			}
			return '<div class="pm-apply-field"><label class="pm-apply-label" for="' + escapeHtml( id ) + '">' + escapeHtml( q.label ) + optional + '</label>' + help + control + err + '</div>';
		}

		function answerText( q ) {
			var value = applyState.answers[ q.key ];
			if ( q.kind === 'checkbox' ) {
				return value === true ? message( 'applyYes', 'Yes' ) : message( 'applyNo', 'No' );
			}
			if ( q.kind === 'choices' ) {
				var labels = ( Array.isArray( value ) ? value : [] ).map( function ( one ) {
					return q.options && Object.prototype.hasOwnProperty.call( q.options, one ) ? q.options[ one ] : one;
				} );
				return labels.length ? labels.join( ', ' ) : '—';
			}
			if ( q.kind === 'select' && q.options && Object.prototype.hasOwnProperty.call( q.options, value ) ) {
				return q.options[ value ];
			}
			return value || '—';
		}

		function renderApply() {
			if ( ! applyEl || ! applyState ) {
				return;
			}
			var titleId = fieldId( 'title' );
			var titleAttrs = ' class="pm-apply-title" id="' + escapeHtml( titleId ) + '" tabindex="-1" data-pm-apply-title';
			if ( applyState.done ) {
				applyEl.innerHTML =
					'<div class="pm-apply-done">' +
					'<h3' + titleAttrs + '>' + escapeHtml( message( 'applyThanks', 'Thank you!' ) ) + '</h3>' +
					'<p>' + escapeHtml( applyState.done.length
						? message( 'applyReceived', 'We received your application for {names}. We\'ll be in touch by email.', { names: applyState.done.join( ', ' ) } )
						: message( 'applyReceivedNoPets', 'We received your application. We\'ll be in touch by email.' ) ) + '</p>' +
					( ctx.standalone ? '' : '<div class="pm-apply-nav"><button type="button" class="pm-btn pm-btn-brand" data-pm-action="apply-close">' + escapeHtml( message( 'applyBackToPets', 'Back to pets' ) ) + '</button></div>' ) +
					'</div>';
				return;
			}
			var index = applyState.step;
			var step = applySteps[ index ];
			var last = index === applySteps.length - 1;
			var body = '';
			if ( step.key === 'pets' ) {
				var named = pets.read();
				body = named.length
					? '<ul class="pm-apply-pets">' + named.map( function ( pet ) {
						return '<li><span class="pm-apply-pet">' + escapeHtml( pet.name ) +
							( ctx.isPending( pet.id ) ? ' <span class="pm-apply-pending">' + escapeHtml( message( 'applyPendingNote', '(an application is already approved)' ) ) + '</span>' : '' ) +
							'</span> ' +
							'<button type="button" class="pm-link-btn" data-pm-action="apply-remove" data-pm-id="' + escapeHtml( pet.id ) + '">' + escapeHtml( message( 'applyRemove', 'Remove' ) ) + '<span class="pm-sr-only"> ' + escapeHtml( pet.name ) + '</span></button></li>';
					} ).join( '' ) + '</ul>'
					: ( ctx.noPetsText ? '<p class="pm-apply-help">' + escapeHtml( ctx.noPetsText ) + '</p>' : '' );
				if ( applyState.errors.pets ) {
					body += '<p class="pm-apply-error" tabindex="-1" data-pm-apply-error>' + escapeHtml( applyState.errors.pets ) + '</p>';
				}
			}
			if ( last ) {
				var summary = hasPets ? '<dt>' + escapeHtml( ctx.petsTitle || message( 'applyPetsStep', 'Pets' ) ) + '</dt><dd>' + escapeHtml( pets.read().map( function ( pet ) {
					return pet.name;
				} ).join( ', ' ) ) + '</dd>' : '';
				applySteps.slice( 0, -1 ).filter( function ( s ) {
					return s.key !== 'pets';
				} ).forEach( function ( s ) {
					s.questions.forEach( function ( q ) {
						summary += '<dt>' + escapeHtml( q.label ) + '</dt><dd>' + escapeHtml( answerText( q ) ) + '</dd>';
					} );
				} );
				body += '<dl class="pm-apply-summary">' + summary + '</dl>';
			}
			body += step.questions.map( questionHtml ).join( '' );

			// A real form: Enter in a field presses Next / Send (the submit
			// button), and the click handler takes it from there.
			applyEl.innerHTML =
				'<form class="pm-apply-form" novalidate aria-labelledby="' + escapeHtml( titleId ) + '">' +
				'<p class="pm-apply-progress">' + escapeHtml( progressText( index ) ) + '</p>' +
				'<h3' + titleAttrs + '>' + escapeHtml( step.title ) + '</h3>' +
				( applyState.alert ? '<p class="pm-apply-alert" role="alert" tabindex="-1">' + escapeHtml( applyState.alert ) + '</p>' : '' ) +
				body +
				// Honeypot: hidden from people and assistive tech; bots fill it in.
				'<div class="pm-apply-hp" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off" data-pm-hp></label></div>' +
				'<div class="pm-apply-nav">' +
				( index > 0 ? '<button type="button" class="pm-btn" data-pm-action="apply-back"' + ( applyState.sending ? ' disabled' : '' ) + '>' + escapeHtml( message( 'back', 'Back' ) ) + '</button>' : '' ) +
				( ctx.standalone ? '' : '<button type="button" class="pm-link-btn" data-pm-action="apply-close">' + escapeHtml( message( 'applyCancel', 'Cancel' ) ) + '</button>' ) +
				( last
					? '<button type="submit" class="pm-btn pm-btn-brand" data-pm-action="apply-submit"' + ( applyState.sending ? ' disabled aria-disabled="true"' : '' ) + '>' + escapeHtml( message( applyState.sending ? 'applySending' : 'applySubmit', applyState.sending ? 'Sending…' : 'Send application' ) ) + '</button>'
					: '<button type="submit" class="pm-btn pm-btn-brand" data-pm-action="apply-next">' + escapeHtml( message( 'applyNext', 'Next' ) ) + '</button>' ) +
				'</div></form>';
		}

		function focusApply( selector, stay ) {
			var target = applyEl && applyEl.querySelector ? applyEl.querySelector( selector ) : null;
			if ( target && target.focus ) {
				target.focus( { preventScroll: !! stay } );
			}
		}

		function showApplyStep( index ) {
			applyState.step = index;
			renderApply();
			focusApply( '[data-pm-apply-title]' );
			announce( progressText( index ) + ': ' + applySteps[ index ].title );
		}

		function showApplyErrors() {
			renderApply();
			focusApply( '[aria-invalid="true"], [data-pm-apply-error]' );
			announce( message( 'applyCheck', 'Please check the highlighted answers.' ) );
		}

		function fetchApplyToken() {
			// POST: a cache could keep a GET, and an old token refuses everyone.
			// Resolves to whether there is a new token.
			return fetchWithin( LIST_TIMEOUT_MS, ctx.tokenUrl, { method: 'POST', cache: 'no-store', headers: { Accept: 'application/json' } }, function ( r ) {
				return r.ok ? r.json() : null;
			} ).then( function ( j ) {
				if ( ! applyState || ! j || typeof j.token !== 'string' ) {
					return false;
				}
				applyState.token = j.token;
				return true;
			} ).catch( function () {
				return false; // No token: the server asks for another try.
			} );
		}

		// Hold the page while this form has an unsent answer in it, open or closed
		// by Back. After Cancel the visitor doesn't want it.
		function checkUnsent() {
			holdPage( ctx, !! applyState && applyState.wanted && ! applyState.done && Object.keys( applyState.answers ).some( function ( key ) {
				var answer = applyState.answers[ key ];
				return Array.isArray( answer ) ? answer.length > 0 : !! answer;
			} ) );
		}

		function openApply() {
			if ( ! applyEl || ( ctx.petsRequired && ! pets.read().length ) ) {
				return;
			}
			if ( applyState && applyState.restore ) {
				return; // already open
			}
			buildSteps(); // The Pets step can come and go between openings; answers stay.
			if ( ! applyState || applyState.done ) {
				var answers = {};
				applyQuestions().forEach( function ( q ) {
					answers[ q.key ] = q.kind === 'checkbox' ? false : ( q.kind === 'choices' ? [] : '' );
				} );
				applyState = { step: 0, answers: answers, errors: {}, alert: '', token: '', form: newFormId(), sending: false, attempt: null, wanted: true, done: null };
			}
			applyState.step = 0;
			applyState.alert = '';
			var hide = ctx.hide ? ctx.hide() : [];
			applyState.restore = hide.map( function ( el ) {
				var was = el ? el.hidden : false;
				if ( el ) {
					el.hidden = true;
				}
				return { el: el, hidden: was };
			} );
			applyEl.hidden = false;
			applyState.wanted = true;
			checkUnsent();
			fetchApplyToken();
			if ( ctx.standalone ) {
				renderApply(); // On page load: show the first step without moving focus.
			} else {
				showApplyStep( 0 );
			}
		}

		// quiet: another form is taking over, so leave the address and focus alone.
		function closeApply( quiet ) {
			if ( ! applyState || ! applyState.restore ) {
				return;
			}
			applyState.restore.forEach( function ( item ) {
				if ( item.el ) {
					item.el.hidden = item.hidden;
				}
			} );
			applyState.restore = null;
			// Whatever is on its way can't be called back, but nothing more is sent.
			clearTimeout( applyState.resend );
			applyState.attempt = null;
			applyState.sending = false;
			if ( applyState.done ) {
				applyState = null;
			}
			checkUnsent();
			applyEl.hidden = true;
			applyEl.innerHTML = '';
			if ( ctx.onRestore ) {
				ctx.onRestore(); // The list may have changed behind the form.
			}
			if ( ctx.onClose && quiet !== true ) {
				ctx.onClose();
			}
		}

		function offlineMessage() {
			return message( 'applyOffline', 'We couldn\'t send your application. Please check your connection and try again.' );
		}

		function submitApply() {
			if ( ! applyState || applyState.sending ) {
				return;
			}
			for ( var i = 0; i < applySteps.length; i++ ) {
				var errors = stepErrors( i );
				if ( Object.keys( errors ).length ) {
					applyState.errors = errors;
					applyState.step = i;
					showApplyErrors();
					return;
				}
			}
			var sent = pets.read().map( function ( pet ) {
				return { id: pet.id, name: pet.name };
			} );
			var hp = applyEl.querySelector ? applyEl.querySelector( '[data-pm-hp]' ) : null;
			var state = applyState;
			var attempt = {};
			applyState.attempt = attempt;
			applyState.sending = true;
			applyState.alert = '';
			renderApply();
			focusApply( '[data-pm-apply-title]', true ); // The Send button is disabled now.
			announce( message( 'applySending', 'Sending…' ) );

			// Whether the form was closed since: then only good news matters.
			function dropped() {
				return applyState !== state || state.attempt !== attempt;
			}

			function fail( text ) {
				if ( dropped() ) {
					return;
				}
				applyState.sending = false;
				applyState.alert = text;
				renderApply();
				focusApply( '[role="alert"]' );
			}

			function send( again ) {
				fetchWithin( APPLY_TIMEOUT_MS, ctx.applyUrl, {
					method: 'POST',
					headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
					body: JSON.stringify( { type: ctx.type, token: applyState.token, form: applyState.form, website: hp ? String( hp.value || '' ) : '', pets: sent, answers: applyState.answers } )
				}, function ( r ) {
					return r.json().then( function ( body ) {
						return { ok: r.ok, body: body || {} };
					}, function () {
						return { ok: r.ok, body: {} };
					} );
				} ).then( function ( res ) {
					var body = res.body;
					if ( applyState !== state || ( dropped() && ! ( res.ok && body.ok ) ) ) {
						return;
					}
					if ( res.ok && body.ok ) {
						applyState.sending = false;
						applyState.done = Array.isArray( body.pets ) && body.pets.length ? body.pets : sent.map( function ( pet ) {
							return pet.name;
						} );
						checkUnsent();
						pets.sent();
						renderApply();
						focusApply( '[data-pm-apply-title]' );
						announce( message( 'applyThanks', 'Thank you!' ) );
						return;
					}
					if ( body.errors && typeof body.errors === 'object' ) {
						applyState.sending = false;
						applyState.errors = {};
						each( Object.keys( body.errors ), function ( key ) {
							applyState.errors[ key ] = String( body.errors[ key ] );
						} );
						for ( var s = 0; s < applySteps.length; s++ ) {
							var keys = applySteps[ s ].key === 'pets' ? [ 'pets' ] : applySteps[ s ].questions.map( function ( q ) {
								return q.key;
							} );
							if ( keys.some( function ( key ) {
								return Object.prototype.hasOwnProperty.call( applyState.errors, key );
							} ) ) {
								applyState.step = s;
								break;
							}
						}
						showApplyErrors();
						return;
					}
					var text = typeof body.message === 'string' && body.message ? body.message : offlineMessage();
					if ( body.code === 'pm_bad_token' ) {
						// The form was open too long: get a new token and send once more.
						fetchApplyToken().then( function ( renewed ) {
							if ( ! renewed || again ) {
								fail( text );
							} else if ( ! dropped() ) {
								applyState.resend = setTimeout( function () {
									send( true );
								}, RESEND_WAIT_MS );
							}
						} );
						return;
					}
					fail( text );
				} ).catch( function () {
					fail( offlineMessage() );
				} );
			}

			send( false );
		}

		function applyAction( action, btn ) {
			if ( action === 'apply-close' ) {
				applyState.wanted = false;
				closeApply();
			} else if ( applyState && applyState.sending && action.indexOf( 'apply-' ) === 0 ) {
				return true; // What was checked is what is sent.
			} else if ( action === 'apply-remove' ) {
				pets.remove( btn.getAttribute( 'data-pm-id' ) );
				renderApply();
				focusApply( '[data-pm-apply-title]' );
			} else if ( action === 'apply-back' ) {
				applyState.errors = {};
				showApplyStep( Math.max( 0, applyState.step - 1 ) );
			} else if ( action === 'apply-next' ) {
				applyState.errors = stepErrors( applyState.step );
				if ( Object.keys( applyState.errors ).length ) {
					showApplyErrors();
				} else {
					showApplyStep( Math.min( applySteps.length - 1, applyState.step + 1 ) );
				}
			} else if ( action === 'apply-submit' ) {
				submitApply();
			} else {
				return false;
			}
			return true;
		}

		if ( applyEl ) {
			// Keep answers as they're typed, so Back and re-renders never lose them.
			var keepAnswer = function ( e ) {
				var input = e.target && e.target.closest ? e.target.closest( '[data-pm-q]' ) : null;
				if ( ! input || ! applyState || applyState.sending ) {
					return;
				}
				var key = input.getAttribute( 'data-pm-q' );
				var question = applyQuestions().filter( function ( q ) {
					return q.key === key;
				} )[ 0 ];
				if ( question && question.kind === 'choices' ) {
					// Keep the ticked choices in the options' order.
					var current = Array.isArray( applyState.answers[ key ] ) ? applyState.answers[ key ] : [];
					var picked = String( input.value || '' );
					var next = Object.keys( question.options || {} ).filter( function ( optionValue ) {
						return optionValue === picked ? !! input.checked : current.indexOf( optionValue ) !== -1;
					} );
					applyState.answers[ key ] = next;
				} else if ( question ) {
					applyState.answers[ key ] = question.kind === 'checkbox' ? !! input.checked : String( input.value || '' );
				}
				checkUnsent();
			};
			root.addEventListener( 'input', keepAnswer );
			root.addEventListener( 'change', keepAnswer );
			root.addEventListener( 'submit', function ( e ) {
				if ( e.target && e.target.closest && e.target.closest( '[data-pm-apply]' ) && e.preventDefault ) {
					e.preventDefault();
				}
			} );
		}

		return {
			open: openApply,
			close: closeApply,
			action: applyAction,
			isOpen: function () {
				return !! ( applyState && applyState.restore );
			},
			focus: function () {
				focusApply( '[data-pm-apply-title]' );
			},
			// The picks changed elsewhere: redraw the two steps that show them.
			refresh: function () {
				if ( ! applyState || ! applyState.restore || applyState.done || applyState.sending ) {
					return;
				}
				if ( applySteps[ applyState.step ].key === 'pets' || applyState.step === applySteps.length - 1 ) {
					renderApply();
				}
			}
		};
	}

	/**
	 * A standalone [purrfect_match_form]: the built-in form, no grid. Adoption
	 * applies for the visitor's Shortlist; Foster names no Pet here and never
	 * touches the Shortlist.
	 */
	function initForm( root ) {
		if ( root.__pmInit ) {
			return;
		}
		root.__pmInit = true;
		var cfg;
		try {
			cfg = JSON.parse( root.getAttribute( 'data-pm-config' ) || '{}' );
		} catch ( e ) {
			cfg = {};
		}
		var el = root.querySelector( '[data-pm-apply]' );
		if ( ! el || ! cfg.applyUrl || ! cfg.type ) {
			return;
		}
		var strings = cfg.strings || {};
		function message( key, fallback, values ) {
			var output = String( strings[ key ] || fallback );
			Object.keys( values || {} ).forEach( function ( token ) {
				output = output.split( '{' + token + '}' ).join( String( values[ token ] ) );
			} );
			return output;
		}
		var statusEl = root.querySelector( '[data-pm-status]' );
		function announce( text ) {
			if ( statusEl ) {
				statusEl.textContent = text;
			}
		}
		// Whether this form applies for the visitor's Shortlist. A page cached
		// before `shortlist` was sent has only the type.
		var shortlist = !! cfg.shortlist || cfg.type === 'adoption';
		if ( shortlist && cfg.source ) {
			SHORTLIST_KEY = 'pmshortlist:v1:' + String( cfg.source );
		}
		var pendingIds = Array.isArray( cfg.pendingIds ) ? cfg.pendingIds.map( String ) : [];
		var named = []; // Foster: the Pet this form is for (none here).
		var pets = shortlist ? {
			read: readShortlist,
			remove: function ( id ) {
				writeShortlist( readShortlist().filter( function ( pet ) {
					return pet.id !== id;
				} ) );
			},
			sent: function () {
				writeShortlist( [] );
			}
		} : {
			read: function () {
				return named.slice();
			},
			remove: function ( id ) {
				named = named.filter( function ( pet ) {
					return pet.id !== id;
				} );
			},
			sent: function () {
				named = [];
			}
		};
		var form = createApplyForm( {
			root: root,
			el: el,
			message: message,
			announce: announce,
			type: cfg.type,
			questions: cfg.questions,
			applyUrl: cfg.applyUrl,
			tokenUrl: cfg.tokenUrl,
			petsStep: shortlist,
			petsRequired: shortlist,
			isPending: function ( id ) {
				return pendingIds.indexOf( String( id ) ) !== -1;
			},
			standalone: true,
			pets: pets
		} );
		root.addEventListener( 'click', function ( e ) {
			var btn = e.target && e.target.closest ? e.target.closest( '[data-pm-action]' ) : null;
			if ( ! btn || ! root.contains( btn ) || btn.disabled ) {
				return;
			}
			var action = btn.getAttribute( 'data-pm-action' );
			if ( action.indexOf( 'apply-' ) === 0 && form.action( action, btn ) && e.preventDefault ) {
				e.preventDefault(); // Next / Send are submit buttons, for Enter.
			}
		} );
		if ( shortlist ) {
			// Picks made in a Widget beside this form count without a reload.
			shortlistListeners.push( function () {
				if ( form.isOpen() ) {
					form.refresh();
				} else if ( readShortlist().length ) {
					form.open();
				}
			} );
		}
		if ( shortlist && ! readShortlist().length ) {
			// Nothing to apply for yet: say where to start.
			el.hidden = false;
			el.innerHTML = '<p class="pm-apply-empty">' + escapeHtml( message( 'applyChoosePetsFirst', 'Choose the pets you\'d like to adopt first, then come back to this form.' ) ) + '</p>';
			return;
		}
		form.open();
	}

	// Add query parameters to an address, keeping its own and putting any
	// #fragment back last. pairs: [ [ name, value ], … ].
	function withParams( base, pairs ) {
		var hashAt = base.indexOf( '#' );
		var hash = hashAt === -1 ? '' : base.slice( hashAt );
		base = hashAt === -1 ? base : base.slice( 0, hashAt );
		var sep = base.indexOf( '?' ) === -1 ? '?' : ( /[?&]$/.test( base ) ? '' : '&' );
		return base + sep + pairs.map( function ( pair ) {
			return encodeURIComponent( pair[ 0 ] ) + '=' + encodeURIComponent( pair[ 1 ] );
		} ).join( '&' ) + hash;
	}

	/* ----------------------------------------------------------------- */
	/* Picks: a Widget's view of the Shortlist.                          */
	/*                                                                   */
	/* Selecting Pets on Cards, the strip and bar that show the picks,   */
	/* and dropping Pets that are gone. The Shortlist itself is shared   */
	/* by the whole site (readShortlist, writeShortlist).                */
	/*                                                                   */
	/* ctx: root, cfg, message, announce,                                */
	/* listed()      the Pets this Widget has loaded,                    */
	/* applyHtml( pets )  the Apply button for these picks, or ''.       */
	/* ----------------------------------------------------------------- */

	function createPicks( ctx ) {
		var root = ctx.root;
		var cfg = ctx.cfg;
		var message = ctx.message;
		var announce = ctx.announce;
		var apps = cfg.applications && typeof cfg.applications === 'object' ? cfg.applications : null; // Only with the Applications module on.
		var shortlistEl = apps ? root.querySelector( '[data-pm-shortlist]' ) : null;
		// The picks and Apply: a bar after the Pets that stays in view, or the
		// strip above them where a bar can't (or in a page cached before it existed).
		var barEl = shortlistEl ? root.querySelector( '[data-pm-shortlist-bar]' ) : null;
		var picksEl = barEl && canStick( root ) ? barEl : shortlistEl;
		var shortlistCap = apps && apps.shortlistCap > 0 ? apps.shortlistCap : 3;
		// Petfinder Cards don't carry their Organization, so a snapshot records
		// the Widget's Organization set; only a Widget showing that same set
		// can prove one of its Pets is gone.
		var orgKey = Array.isArray( cfg.organization ) ? cfg.organization.slice().sort().join( ',' ) : '';
		// Which listing a Pet was picked from: only the same one can miss it.
		var listKey = String( cfg.type || '' ) + '|' + String( cfg.status || '' );
		var shortlistNotice = ''; // Last cap / unavailable notice, shown in the strip.
		// Adoption pending: ids of Pets with an approved Application (public
		// facts only), and whether visitors may still select them.
		var pendingIds = apps && Array.isArray( apps.pendingIds ) ? apps.pendingIds.map( String ) : [];
		var pendingLocked = !! apps && apps.pendingSelectable === false;

		function isPending( id ) {
			return pendingIds.indexOf( String( id ) ) !== -1;
		}

		var droppingLocked = false; // Re-entry guard: a failed storage write must not loop.

		function isLocked( id ) {
			return pendingLocked && isPending( id );
		}

		function findPet( pets, id ) {
			return pets.filter( function ( pet ) {
				return pet.id === String( id );
			} )[ 0 ];
		}

		function isSelected( id ) {
			return !! findPet( readShortlist(), id );
		}

		function notify( text ) {
			shortlistNotice = text;
			announce( text );
		}

		function selectHtml( cat ) {
			if ( ! apps || ! cat.id || isLocked( cat.id ) ) {
				return '';
			}
			return '<label class="pm-select-pet"><input type="checkbox" data-pm-select="' + escapeHtml( cat.id ) + '"' + ( isSelected( cat.id ) ? ' checked' : '' ) + '> ' +
				'<span>' + escapeHtml( message( 'selectPet', 'Select' ) ) + '</span><span class="pm-sr-only"> ' + escapeHtml( cat.name || '' ) + '</span></label>';
		}

		function setSelected( id, on ) {
			var pets = readShortlist();
			var cat = ctx.listed().filter( function ( c ) {
				return String( c.id ) === String( id );
			} )[ 0 ];
			var gone = findPet( pets, id );
			if ( on && ! gone && cat && isLocked( cat.id ) ) {
				renderShortlist();
				return;
			}
			if ( on && ! gone && cat ) {
				if ( pets.length >= shortlistCap ) {
					notify( message( 'shortlistFull', 'You can select up to {max} pets. Unselect one to add {name}.', { max: shortlistCap, name: cat.name } ) );
					renderShortlist();
					return;
				}
				shortlistNotice = '';
				pets.push( {
					id: String( cat.id ),
					name: cat.name || '',
					photo: cat.photo || '',
					breed: cat.breed || '',
					age: cat.age || '',
					org: orgKey,
					list: listKey,
					t: Date.now()
				} );
				writeShortlist( pets );
				announce( message( 'petSelected', '{name} selected ({count} of {max})', { name: cat.name, count: pets.length, max: shortlistCap } ) );
			} else if ( ! on && gone ) {
				shortlistNotice = '';
				pets = pets.filter( function ( pet ) {
					return pet.id !== String( id );
				} );
				writeShortlist( pets );
				announce( message( 'petUnselected', '{name} unselected ({count} of {max})', { name: gone.name, count: pets.length, max: shortlistCap } ) );
			}
		}

		// Drop Pets of this Organization missing from a complete adoptable
		// listing just fetched live (a cached one may predate the selection).
		// Only a listing that would have shown the Pet can say it is gone: a
		// teaser (limit), a Featured strip, or another Animal type or status
		// never prunes, and a Pawlytics page only drops picks older than its
		// printing, as it may be a cached copy. Expired entries go too.
		// The notice is neutral: the plugin can't tell an adoption from a
		// death in care.
		function pruneShortlist() {
			var stored = storedShortlist().length;
			var pets = readShortlist();
			var complete = cfg.status === 'adoptable' && ! ( cfg.limit > 0 ) && ! cfg.featured;
			var asOf = apps && apps.listedAt > 0 ? apps.listedAt * 1000 : Date.now();
			var listed = {};
			ctx.listed().forEach( function ( c ) {
				listed[ String( c.id ) ] = true;
			} );
			var unavailable = [];
			var kept = pets.filter( function ( pet ) {
				if ( complete && pet.org === orgKey && pet.list === listKey && pet.t <= asOf && ! listed[ pet.id ] ) {
					unavailable.push( pet.name );
					return false;
				}
				return true;
			} );
			if ( unavailable.length === 1 ) {
				notify( message( 'petUnavailable', '{name} is no longer available', { name: unavailable[ 0 ] } ) );
			} else if ( unavailable.length ) {
				notify( message( 'petsUnavailable', '{names} are no longer available', { names: unavailable.join( ', ' ) } ) );
			}
			if ( kept.length !== stored ) {
				writeShortlist( kept );
			}
		}

		function renderShortlist() {
			if ( ! shortlistEl ) {
				return;
			}
			var pets = readShortlist();
			// Pets locked by an approved application since they were selected leave the Shortlist.
			var locked = pets.filter( function ( pet ) {
				return isLocked( pet.id );
			} );
			if ( locked.length && ! droppingLocked ) {
				var lockedNames = locked.map( function ( pet ) {
					return pet.name;
				} );
				notify( locked.length === 1
					? message( 'petPendingLocked', '{name} already has an approved application', { name: lockedNames[ 0 ] } )
					: message( 'petsPendingLocked', '{names} already have an approved application', { names: lockedNames.join( ', ' ) } ) );
				droppingLocked = true;
				writeShortlist( pets.filter( function ( pet ) {
					return ! isLocked( pet.id );
				} ) ); // Re-renders through the listeners.
				droppingLocked = false;
				return;
			}
			each( root.querySelectorAll( '[data-pm-select]' ), function ( box ) {
				box.checked = !! findPet( pets, box.getAttribute( 'data-pm-select' ) );
			} );
			var notice = shortlistNotice ? '<p class="pm-shortlist-notice">' + escapeHtml( shortlistNotice ) + '</p>' : '';
			var hint = '<p class="pm-shortlist-hint">' + escapeHtml( message( 'shortlistHint', 'Select up to {max} pets to apply for together', { max: shortlistCap } ) ) + '</p>';
			root.classList.toggle( 'pm-picking', picksEl !== shortlistEl && pets.length > 0 );
			if ( ! pets.length ) {
				picksEl.innerHTML = '';
				shortlistEl.innerHTML = notice + hint;
				return;
			}
			if ( picksEl !== shortlistEl ) {
				// Left as it was: taking it away would move the Pets under the visitor's finger.
				shortlistEl.innerHTML = hint;
			}
			var names = pets.map( function ( pet ) {
				return pet.name;
			} ).join( ', ' );
			picksEl.innerHTML = notice +
				'<p class="pm-shortlist-names"><strong>' + escapeHtml( message( 'shortlistSelected', 'Selected: {names}', { names: names } ) ) + '</strong></p>' +
				'<div class="pm-shortlist-actions">' + ctx.applyHtml( pets ) +
				'<button type="button" class="pm-link-btn" data-pm-action="shortlist-clear">' + escapeHtml( message( 'shortlistClear', 'Clear' ) ) + '</button></div>';
		}

		// Focus whichever of the two has something to say; `stay` doesn't scroll to it.
		function focusPicks( stay ) {
			var el = readShortlist().length ? picksEl : shortlistEl;
			if ( el && el.focus ) {
				el.setAttribute( 'tabindex', '-1' );
				el.focus( { preventScroll: !! stay } );
			}
		}

		// Show the picks, now and whenever they change here or in another Widget.
		function start() {
			if ( shortlistEl ) {
				shortlistListeners.push( renderShortlist );
				root.addEventListener( 'change', function ( e ) {
					var box = e.target && e.target.closest ? e.target.closest( '[data-pm-select]' ) : null;
					if ( box ) {
						setSelected( box.getAttribute( 'data-pm-select' ), !! box.checked );
					}
				} );
			}
			renderShortlist();
		}

		return {
			on: !! shortlistEl,
			// What the open form takes the place of.
			elements: picksEl === shortlistEl ? [ shortlistEl ] : [ shortlistEl, picksEl ],
			start: start,
			render: renderShortlist,
			focus: focusPicks,
			notify: notify,
			selectHtml: selectHtml,
			isSelected: isSelected,
			isPending: isPending,
			isLocked: isLocked,
			set: setSelected,
			prune: pruneShortlist,
			clear: function () {
				shortlistNotice = '';
				writeShortlist( [] );
			}
		};
	}

	/* ----------------------------------------------------------------- */
	/* The filters of one Widget: the boxes, what is chosen, the chips    */
	/* that show it, and folding on phones. ctx: root, cfg, message, and  */
	/* changed(), called when the visitor's choice changes.               */
	/* ----------------------------------------------------------------- */

	function createFilters( ctx ) {
		var root = ctx.root;
		var cfg = ctx.cfg;
		var message = ctx.message;
		var chipsEl = root.querySelector( '[data-pm-chips]' );
		var clearButtons = root.querySelectorAll( '[data-pm-action="clear"]' );
		var filterLabels = {
			breed: message( 'breed', 'Breed' ),
			size: message( 'size', 'Size' ),
			age: message( 'age', 'Age' ),
			sex: message( 'sex', 'Sex' ),
			good: message( 'goodWith', 'Good with' )
		};

		// Collect whichever filter selects the template rendered.
		var selects = {};
		each( root.querySelectorAll( '[data-pm-filter]' ), function ( sel ) {
			selects[ sel.getAttribute( 'data-pm-filter' ) ] = sel;
		} );
		var activeKeys = FILTER_ORDER.filter( function ( k ) {
			return !! selects[ k ];
		} );

		var state = {};
		activeKeys.forEach( function ( k ) {
			state[ k ] = 'all';
		} );

		// On phones the filters fold behind a button, so the Pets come first (the
		// stylesheet decides what a phone is). The template prints them folded, so
		// nothing jumps when this runs. Pages cached before it had a button keep them open.
		var filterToggle = activeKeys.length ? root.querySelector( '[data-pm-action="filters"]' ) : null;
		function foldFilters( fold ) {
			root.classList.toggle( 'pm-filters-folded', fold );
			filterToggle.setAttribute( 'aria-expanded', fold ? 'false' : 'true' );
		}
		// Focus a filter, or the button it is folded behind.
		function focusFilter( key ) {
			if ( ! selects[ key ] || ! selects[ key ].focus ) {
				return;
			}
			selects[ key ].focus();
			if ( filterToggle && document.activeElement !== selects[ key ] ) {
				filterToggle.focus();
			}
		}

		function uniqueValues( list, key ) {
			var seen = {};
			var out = [];
			list.forEach( function ( item ) {
				// A list value (Good with) offers each of its entries.
				var vs = Array.isArray( item[ key ] ) ? item[ key ] : [ item[ key ] ];
				vs.forEach( function ( v ) {
					if ( v && ! seen[ v ] ) {
						seen[ v ] = true;
						out.push( v );
					}
				} );
			} );
			return out;
		}

		function sortValues( key, values ) {
			// The server may send the order in the site's language (Pawlytics filters).
			var order = ( cfg.valueOrder && Array.isArray( cfg.valueOrder[ key ] ) ) ? cfg.valueOrder[ key ] : VALUE_ORDER[ key ];
			if ( ! order ) {
				return values.slice().sort( function ( a, b ) {
					return a.localeCompare( b );
				} );
			}
			return values.slice().sort( function ( a, b ) {
				var ia = order.indexOf( a );
				var ib = order.indexOf( b );
				if ( ia === -1 && ib === -1 ) {
					return a.localeCompare( b );
				}
				if ( ia === -1 ) {
					return 1;
				}
				if ( ib === -1 ) {
					return -1;
				}
				return ia - ib;
			} );
		}

		function setOptions( select, values, allLabel ) {
			var current = select.value || 'all';
			var html = '<option value="all">' + escapeHtml( allLabel ) + '</option>';
			values.forEach( function ( v ) {
				html += '<option value="' + escapeHtml( v ) + '">' + escapeHtml( v ) + '</option>';
			} );
			select.innerHTML = html;
			var has = false;
			each( select.options, function ( o ) {
				if ( o.value === current ) {
					has = true;
				}
			} );
			select.value = has ? current : 'all';
		}

		function renderChips() {
			if ( ! chipsEl ) {
				return;
			}
			var active = activeKeys.filter( function ( k ) {
				return state[ k ] !== 'all';
			} );
			var toggleLabel = filterToggle ? filterToggle.querySelector( '[data-pm-filter-label]' ) : null;
			if ( toggleLabel ) {
				toggleLabel.textContent = active.length ? message( 'filtersActive', 'Filters ({count})', { count: active.length } ) : message( 'filtersLabel', 'Filters' );
			}

			if ( ! active.length ) {
				chipsEl.innerHTML = '<span class="pm-chip-tip">' + escapeHtml( message( 'filterTip', 'Choose a filter to narrow the list.' ) ) + '</span>';
				each( clearButtons, function ( button ) { button.hidden = true; } );
				return;
			}
			each( clearButtons, function ( button ) { button.hidden = false; } );

			chipsEl.innerHTML = active.map( function ( k ) {
				var label = filterLabels[ k ];
				return (
					'<button type="button" class="pm-chip" data-pm-chip="' + escapeHtml( k ) + '" aria-label="' + escapeHtml( message( 'removeFilter', 'Remove {label} filter', { label: label } ) ) + '">' +
					escapeHtml( label + ': ' + state[ k ] ) +
					' <span class="pm-chip-x" aria-hidden="true">' + icon( 'close' ) + '</span>' +
					'</button>'
				);
			} ).join( '' );

			each( chipsEl.querySelectorAll( '[data-pm-chip]' ), function ( btn ) {
				btn.addEventListener( 'click', function () {
					var key = btn.getAttribute( 'data-pm-chip' );
					state[ key ] = 'all';
					if ( selects[ key ] ) {
						selects[ key ].value = 'all';
					}
					ctx.changed();
					focusFilter( key );
				} );
			} );
		}

		function readFilters() {
			activeKeys.forEach( function ( k ) {
				state[ k ] = selects[ k ].value;
			} );
		}

		function applyFilters( list ) {
			return list.filter( function ( c ) {
				return activeKeys.every( function ( k ) {
					return state[ k ] === 'all' || ( Array.isArray( c[ k ] ) ? c[ k ].indexOf( state[ k ] ) !== -1 : c[ k ] === state[ k ] );
				} );
			} );
		}

		activeKeys.forEach( function ( k ) {
			selects[ k ].addEventListener( 'change', ctx.changed );
		} );

		return {
			// Offer the values these Pets have.
			offer: function ( list ) {
				activeKeys.forEach( function ( k ) {
					var sel = selects[ k ];
					setOptions( sel, sortValues( k, uniqueValues( list, k ) ), sel.getAttribute( 'data-pm-all' ) || 'All' );
				} );
			},
			// Read the boxes, show what is chosen, and return the Pets that match.
			matching: function ( list ) {
				readFilters();
				renderChips();
				return applyFilters( list );
			},
			clear: function () {
				activeKeys.forEach( function ( k ) {
					state[ k ] = 'all';
					if ( selects[ k ] ) {
						selects[ k ].value = 'all';
					}
				} );
				ctx.changed();
				// Reset hides itself / the no-matches panel is replaced: land
				// on the first filter instead of dropping focus to <body>.
				if ( activeKeys.length ) {
					focusFilter( activeKeys[ 0 ] );
				}
			},
			// There is no list to narrow.
			hideChips: function () {
				if ( chipsEl ) {
					chipsEl.innerHTML = '';
				}
			},
			toggle: function () {
				foldFilters( ! root.classList.contains( 'pm-filters-folded' ) );
			}
		};
	}

	// A Pet as written into a hosted form's field: "Name (ID n)".
	function prefillText( message, pet ) {
		return message( 'prefillPet', '{name} (ID {id})', { name: pet.name || '', id: pet.id } );
	}

	/* ----------------------------------------------------------------- */
	/* Applying to adopt, in one Widget: the built-in form, or links to   */
	/* the hosted one. ctx: root, cfg, message, announce, picks,          */
	/* listed() (the Pets), list() (what the open form hides), and        */
	/* restored() (the list is back).                                     */
	/* ----------------------------------------------------------------- */

	function createAdoption( ctx ) {
		var root = ctx.root;
		var cfg = ctx.cfg;
		var message = ctx.message;
		var announce = ctx.announce;
		var picks = ctx.picks;
		var apps = ( cfg.applications && typeof cfg.applications === 'object' ) ? cfg.applications : null;
		// Built-in mode: the application form, shown in place of the grid.
		var applyEl = picks.on && apps.adoptionFormMode === 'builtin' && apps.applyUrl ? root.querySelector( '[data-pm-apply]' ) : null;

		// Hosted form prefill (Link mode): the field to fill.
		var prefillParam = apps && typeof apps.prefillParam === 'string' ? apps.prefillParam : '';

		// Build the adoption-form link for a pet, passing its name/id so the
		// form can prefill which animal this application is for.
		function adoptionLink( cat ) {
			var pairs = [ [ 'pet', cat.name || '' ] ];
			if ( cat.id ) {
				pairs.push( [ 'pet_id', cat.id ] );
				if ( prefillParam ) {
					pairs.push( [ prefillParam, prefillText( message, cat ) ] );
				}
			}
			return withParams( cfg.adoptionFormUrl, pairs );
		}

		// The Apply button for the picks.
		function picksApplyHtml( pets ) {
			// Off mode: the paused note above the grid already says why there's
			// no Apply, so the strip doesn't repeat it.
			if ( applyEl ) {
				return '<a class="pm-btn pm-btn-brand" href="#apply" data-pm-action="apply-open">' + escapeHtml( message( 'shortlistApply', 'Apply ({count})', { count: pets.length } ) ) + '</a>';
			}
			if ( apps.adoptionFormMode !== 'off' && cfg.adoptionFormUrl ) {
				var formUrl = prefillParam ? withParams( cfg.adoptionFormUrl, [ [ prefillParam, pets.map( function ( pet ) { return prefillText( message, pet ); } ).join( ', ' ) ] ] ) : cfg.adoptionFormUrl;
				return '<a class="pm-btn pm-btn-brand" href="' + escapeHtml( safeUrl( formUrl ) ) + '" target="_blank" rel="noopener noreferrer">' + escapeHtml( message( 'shortlistApply', 'Apply ({count})', { count: pets.length } ) ) +
					'<span class="pm-sr-only"> ' + escapeHtml( message( 'newTab', '(opens in a new tab)' ) ) + '</span></a>';
			}
			return '';
		}

		var applyForm = applyEl ? createApplyForm( {
			root: root,
			el: applyEl,
			message: message,
			announce: announce,
			type: 'adoption',
			questions: apps.questions,
			applyUrl: apps.applyUrl,
			tokenUrl: apps.tokenUrl,
			petsStep: true,
			petsRequired: true,
			isPending: picks.isPending,
			hide: function () {
				return ctx.list().concat( picks.elements );
			},
			onRestore: ctx.restored,
			onClose: function () {
				leaveHash( APPLY_HASH );
				picks.focus();
			},
			pets: {
				read: readShortlist,
				remove: function ( id ) {
					picks.set( id, false );
				},
				sent: function () {
					clearHash( APPLY_HASH ); // A reload must not start the same application again.
					picks.clear();
				}
			}
		} ) : null;

		// This Widget's place in applyTargets, while it has the built-in form.
		var applyTarget = null;

		function openApply() {
			if ( applyForm ) {
				closeOtherForms( applyTarget );
				applyForm.open();
			}
		}

		function applyAction( action, btn ) {
			if ( action === 'apply-open' ) {
				pushHash( APPLY_HASH );
				openApply();
			} else if ( action === 'apply-pet' ) {
				var id = btn.getAttribute( 'data-pm-id' );
				if ( ! picks.isSelected( id ) ) {
					picks.set( id, true );
				}
				if ( picks.isSelected( id ) ) {
					pushHash( APPLY_HASH );
					openApply();
				}
			} else {
				return applyForm.action( action, btn );
			}
			return true;
		}

		return {
			builtIn: !! applyEl,
			// Whether a Pet can be applied for at all, in either mode.
			offered: !! ( applyEl || cfg.adoptionFormUrl ),
			picksHtml: picksApplyHtml,
			isOpen: function () {
				return !! ( applyForm && applyForm.isOpen() );
			},
			// A Card's Apply; '' when there's no form. name and newTab are HTML.
			cardHtml: function ( cat, name, newTab ) {
				var label = icon( 'mail' ) + '<span>' + escapeHtml( message( 'apply', 'Apply to adopt' ) ) + '</span>';
				if ( applyEl && cat.id ) {
					return '<button type="button" class="pm-cta pm-cta-adopt" data-pm-action="apply-pet" data-pm-id="' + escapeHtml( cat.id ) + '">' + label + '<span class="pm-sr-only"> ' + name + '</span></button>';
				}
				return cfg.adoptionFormUrl ? '<a class="pm-cta pm-cta-adopt" href="' + escapeHtml( safeUrl( adoptionLink( cat ) ) ) + '" target="_blank" rel="noopener noreferrer">' + label + newTab + '</a>' : '';
			},
			// A press of one of the form's controls: true when it was dealt with.
			press: function ( action, btn, e ) {
				if ( ! applyEl || action.indexOf( 'apply-' ) !== 0 ) {
					return false;
				}
				if ( action === 'apply-open' && ( e.ctrlKey || e.metaKey || e.shiftKey ) ) {
					return true; // A link to #apply: the browser opens it in a new tab.
				}
				if ( ! applyAction( action, btn ) ) {
					return false;
				}
				// Next / Send are submit buttons (so Enter works): don't let the
				// browser post the form itself, or follow the link to #apply.
				if ( e.preventDefault ) {
					e.preventDefault();
				}
				return true;
			},
			// Take a place among the page's forms. After picks.start(), so the picks redraw first.
			start: function () {
				if ( ! applyForm ) {
					return;
				}
				// Picks made in another list while this form is open: show what will be sent.
				shortlistListeners.push( applyForm.refresh );
				var showStrip = function () {
					picks.render();
					picks.focus();
				};
				applyTarget = {
					byId: cfg.source === 'pawlytics',
					open: openApply,
					close: applyForm.close,
					isOpen: applyForm.isOpen,
					focus: applyForm.focus,
					featured: !! cfg.featured,
					lists: function ( id ) {
						return ctx.listed().some( function ( cat ) {
							return String( cat.id ) === id;
						} );
					},
					apply: function ( id ) {
						var cat = ctx.listed().filter( function ( c ) {
							return String( c.id ) === id;
						} )[ 0 ];
						if ( picks.isLocked( id ) ) {
							picks.notify( message( 'petPendingLocked', '{name} already has an approved application', { name: cat.name } ) );
						} else if ( ! picks.isSelected( id ) ) {
							picks.set( id, true );
						}
						if ( picks.isSelected( id ) && applyForm.isOpen() ) {
							applyForm.refresh(); // Already open, without this Pet.
							applyForm.focus();
						} else if ( picks.isSelected( id ) ) {
							openApply();
						} else {
							closeOtherForms( null );
							showStrip(); // The notice there says why.
						}
					},
					missing: function () {
						picks.notify( message( 'petNotInList', 'That pet isn\'t in this list. Choose a pet below to apply.' ) );
						showStrip();
					}
				};
				applyTargets.push( applyTarget );
			}
		};
	}

	/* ----------------------------------------------------------------- */
	/* Applying to foster, in a needs-foster list: the built-in form for  */
	/* one Pet or none, or links to the hosted one. ctx: root, cfg,       */
	/* message, announce, listed(), list(), restored(), as for adoption;  */
	/* free (no adoption form has the place), and focusList().            */
	/* ----------------------------------------------------------------- */

	function createFoster( ctx ) {
		var root = ctx.root;
		var cfg = ctx.cfg;
		var message = ctx.message;
		var announce = ctx.announce;
		var fosterCfg = cfg.needsFoster && cfg.foster && typeof cfg.foster === 'object' ? cfg.foster : null;
		var fosterNamed = []; // The one Pet a foster application names, or none.
		var fosterOpener = null;
		var fosterForm = fosterCfg && fosterCfg.mode === 'builtin' && fosterCfg.applyUrl && ctx.free && root.querySelector( '[data-pm-apply]' ) ? createApplyForm( {
			root: root,
			el: root.querySelector( '[data-pm-apply]' ),
			message: message,
			announce: announce,
			type: 'foster',
			questions: fosterCfg.questions,
			applyUrl: fosterCfg.applyUrl,
			tokenUrl: fosterCfg.tokenUrl,
			petsStep: function () {
				return fosterNamed.length > 0;
			},
			petsTitle: message( 'applyFosterPetStep', 'Pet' ),
			noPetsText: message( 'applyFosterNoPet', 'No particular pet: you\'re offering to foster whoever needs it.' ),
			petsRequired: false,
			isPending: function () {
				return false;
			},
			hide: function () {
				return ctx.list();
			},
			onRestore: ctx.restored,
			onClose: function () {
				// Back where the visitor started: their Card's button, else the list.
				var back = fosterOpener && root.contains( fosterOpener ) ? fosterOpener : null;
				fosterOpener = null;
				leaveHash( FOSTER_HASH );
				if ( back && back.focus ) {
					back.focus();
				} else {
					ctx.focusList();
				}
			},
			pets: {
				read: function () {
					return fosterNamed.slice();
				},
				remove: function ( id ) {
					fosterNamed = fosterNamed.filter( function ( pet ) {
						return pet.id !== id;
					} );
				},
				sent: function () {
					fosterNamed = [];
				}
			}
		} ) : null;

		// Link mode: the hosted foster form, naming the Pet like Apply to adopt does.
		function fosterLink( cat ) {
			var pairs = [];
			if ( cat ) {
				pairs.push( [ 'pet', cat.name || '' ] );
				if ( cat.id ) {
					pairs.push( [ 'pet_id', cat.id ] );
					if ( typeof fosterCfg.prefillParam === 'string' && fosterCfg.prefillParam ) {
						pairs.push( [ fosterCfg.prefillParam, prefillText( message, cat ) ] );
					}
				}
			}
			return pairs.length ? withParams( fosterCfg.formUrl, pairs ) : fosterCfg.formUrl;
		}

		// The general offer (no Pet named), as a button or a link; '' when there's no form.
		function fosterOfferHtml() {
			var label = escapeHtml( message( 'offerFoster', 'Offer to foster' ) );
			if ( fosterForm ) {
				return '<button type="button" class="pm-btn pm-btn-brand" data-pm-action="foster-open">' + label + '</button>';
			}
			if ( fosterCfg && fosterCfg.mode === 'link' && fosterCfg.formUrl ) {
				return '<a class="pm-btn pm-btn-brand" href="' + escapeHtml( safeUrl( fosterLink( null ) ) ) + '" target="_blank" rel="noopener noreferrer">' + label + '<span class="pm-sr-only"> ' + escapeHtml( message( 'newTab', '(opens in a new tab)' ) ) + '</span></a>';
			}
			return '';
		}

		if ( fosterForm ) {
			fosterForms.push( fosterForm );
		}

		function openFoster( id, opener ) {
			var cat = id ? ctx.listed().filter( function ( c ) {
				return c.id === id;
			} )[ 0 ] : null;
			fosterNamed = cat ? [ { id: cat.id, name: cat.name || '' } ] : [];
			fosterOpener = opener || null;
			pushHash( FOSTER_HASH );
			fosterForm.open();
		}

		return {
			isOpen: function () {
				return !! ( fosterForm && fosterForm.isOpen() );
			},
			offerHtml: fosterOfferHtml,
			// A Card's Apply to foster; '' when there's no form. name and newTab are HTML.
			cardHtml: function ( cat, name, newTab ) {
				var label = icon( 'mail' ) + '<span>' + escapeHtml( message( 'applyFoster', 'Apply to foster' ) ) + '</span><span class="pm-sr-only"> ' + name + '</span>';
				if ( fosterForm && cat.id ) {
					return '<button type="button" class="pm-cta pm-cta-adopt" data-pm-action="foster-pet" data-pm-id="' + escapeHtml( cat.id ) + '">' + label + '</button>';
				}
				return fosterCfg && fosterCfg.mode === 'link' && fosterCfg.formUrl ? '<a class="pm-cta pm-cta-adopt" href="' + escapeHtml( safeUrl( fosterLink( cat ) ) ) + '" target="_blank" rel="noopener noreferrer">' + label + newTab + '</a>' : '';
			},
			// A press of one of the form's controls: true when it was dealt with.
			press: function ( action, btn, e ) {
				if ( ! fosterForm ) {
					return false;
				}
				if ( action === 'foster-pet' || action === 'foster-open' ) {
					openFoster( action === 'foster-pet' ? btn.getAttribute( 'data-pm-id' ) : '', btn );
					return true;
				}
				if ( action.indexOf( 'apply-' ) !== 0 || ! fosterForm.action( action, btn ) ) {
					return false;
				}
				if ( e.preventDefault ) {
					e.preventDefault(); // Next / Send are submit buttons, for Enter.
				}
				return true;
			}
		};
	}

	function initWidget( root ) {
		if ( root.__pmInit ) {
			return;
		}
		root.__pmInit = true;

		var cfg;
		try {
			cfg = JSON.parse( root.getAttribute( 'data-pm-config' ) || '{}' );
		} catch ( e ) {
			cfg = {};
		}
		cfg.sort = normalizeSortMode( cfg.sort );
		// One Shortlist per Listing source, so a source switch starts picks empty and
		// ids from one source never meet the other's.
		if ( cfg.source ) {
			SHORTLIST_KEY = 'pmshortlist:v1:' + String( cfg.source );
		}

		var strings = cfg.strings || {};
		function message( key, fallback, values ) {
			var output = String( strings[ key ] || fallback );
			Object.keys( values || {} ).forEach( function ( token ) {
				output = output.split( '{' + token + '}' ).join( String( values[ token ] ) );
			} );
			return output;
		}

		var grid = root.querySelector( '[data-pm-grid]' );
		var countEl = root.querySelector( '[data-pm-count]' );
		var statusEl = root.querySelector( '[data-pm-status]' );
		if ( ! grid ) {
			return;
		}

		var cats = [];
		var loading = false;
		// Pagination / incremental display state.
		var perPage = ( typeof cfg.perPage === 'number' && cfg.perPage > 0 ) ? cfg.perPage : 0; // 0 = show all
		var shown = perPage > 0 ? perPage : Infinity;
		var filtered = [];
		var renderedCount = 0;
		var moreEl = root.querySelector( '[data-pm-more]' );

		var filters = createFilters( { root: root, cfg: cfg, message: message, changed: resetAndPaint } );
		var listed = function () {
			return cats;
		};
		var listParts = function () {
			return [ root.querySelector( '.pm-controls' ), grid, moreEl ];
		};
		var picks = createPicks( {
			root: root,
			cfg: cfg,
			message: message,
			announce: announce,
			listed: listed,
			applyHtml: function ( pets ) {
				return adoption.picksHtml( pets );
			}
		} );
		var adoption = createAdoption( { root: root, cfg: cfg, message: message, announce: announce, picks: picks, listed: listed, list: listParts, restored: updateMore } );
		picks.start();
		adoption.start();
		var needsFoster = !! cfg.needsFoster;
		var foster = createFoster( { root: root, cfg: cfg, message: message, announce: announce, listed: listed, list: listParts, restored: updateMore, free: ! adoption.builtIn, focusList: focusGrid } );

		/* ---- rendering ---- */

		function skeletonCard() {
			return (
				'<div class="pm-skel" role="listitem" aria-hidden="true">' +
				'<div class="pm-skel-media"></div>' +
				'<div class="pm-skel-body">' +
				'<div class="pm-skel-line lg"></div>' +
				'<div class="pm-skel-line md"></div>' +
				'<div class="pm-skel-line sm"></div>' +
				'<div class="pm-skel-pill"></div>' +
				'</div></div>'
			);
		}

		function card( cat, index ) {
			var rawName = cat.name || '';
			var name = escapeHtml( rawName );
			var breed = escapeHtml( cat.breed );
			var loc = escapeHtml( [ cat.city, cat.state ].filter( Boolean ).join( ', ' ) );
			var photo = escapeHtml( safeUrl( cat.photo ) );
			var url = escapeHtml( safeUrl( cat.url ) );
			// A real age (Pawlytics) reads better on the Card than its age group.
			var badge = escapeHtml( [ cat.ageText || cat.age, cat.size ].filter( Boolean ).join( ' · ' ) );
			var hasStory = !! ( cfg.showBios && cat.bio );
			var cardId = root.id + '-pet-' + index;
			var nameId = cardId + '-name';
			var storyId = cardId + '-story';
			var storyNameId = cardId + '-story-name';
			var newTab = '<span class="pm-sr-only"> ' + escapeHtml( message( 'newTab', '(opens in a new tab)' ) ) + '</span>';
			// A Pet page on this site opens in the same tab; Petfinder listings open a new one.
			var ext = cat.internal ? '' : ' target="_blank" rel="noopener noreferrer"';
			var viewTab = cat.internal ? '' : newTab;
			// A Featured strip has no banner: its results heading is an h2, so Card names are h3.
			var nameTag = cfg.featured ? 'h3' : 'h4';

			var media = photo
				? '<img class="pm-card-img" src="' + photo + '" alt="' + escapeHtml( message( 'photoOf', 'Photo of {name}', { name: rawName } ) ) + '" loading="lazy" decoding="async" />'
				: '<div class="pm-card-noimg" aria-hidden="true">' + icon( 'paw' ) + '</div>';

			var badgeHtml = ( cfg.showBadge !== false && badge ) ? '<div class="pm-badge">' + badge + '</div>' : '';
			var breedHtml = ( ! cfg.hideBreed && breed ) ? '<div class="pm-breed">' + breed + '</div>' : '';
			var locHtml = ( cfg.showLocation !== false && ( loc || cfg.orgName ) )
				? '<div class="pm-loc">' + ( loc || escapeHtml( cfg.orgName || '' ) ) + '</div>'
				: '';
			var storyBtn = hasStory
				? '<button type="button" class="pm-flip-btn" data-pm-flip="open" aria-expanded="false" aria-controls="' + storyId + '" aria-label="' + escapeHtml( message( 'readStory', 'Read {name}\'s story', { name: rawName } ) ) + '">' + icon( 'book' ) + '<span>' + escapeHtml( message( 'readStoryShort', 'Read story' ) ) + '</span></button>'
				: '';

			var ctas;
			var viewLink = '<a class="pm-cta-view" href="' + url + '"' + ext + '><span>' + escapeHtml( message( 'viewProfile', 'View profile' ) ) + '</span>' + viewTab + '</a>';
			if ( ! needsFoster && cat.id && picks.isLocked( cat.id ) && adoption.offered ) {
				// An approved application holds this Pet: no Apply, in any mode.
				ctas = viewLink;
			} else {
				// The needs-foster list: Apply to foster, never Apply to adopt.
				ctas = ( needsFoster ? foster : adoption ).cardHtml( cat, name, newTab );
				ctas = ctas
					? ctas + viewLink
					: '<a class="pm-cta" href="' + url + '"' + ext + '><span>' + escapeHtml( message( 'meetPet', 'Meet {name}', { name: rawName } ) ) + '</span>' + icon( 'arrow' ) + viewTab + '</a>';
			}

			var front =
				'<div class="pm-card-front">' +
				// Same destination as the name link, so keep it out of the tab
				// order and the accessibility tree (one link per pet for AT).
				'<a class="pm-media-link" href="' + url + '"' + ext + ' tabindex="-1" aria-hidden="true">' +
				'<div class="pm-card-media">' + media + badgeHtml + '</div></a>' +
				'<div class="pm-card-body">' +
				'<div class="pm-card-head"><div>' +
				'<' + nameTag + ' class="pm-name" id="' + nameId + '"><a class="pm-name-link" href="' + url + '"' + ext + '>' + name + viewTab + '</a></' + nameTag + '>' +
				breedHtml + locHtml +
				// In the body, not the photo link: that link is hidden from screen readers.
				( cat.id && picks.isPending( cat.id ) ? '<div class="pm-pending-row"><span class="pm-pending">' + escapeHtml( message( 'adoptionPending', 'Adoption pending' ) ) + '</span></div>' : '' ) +
				'</div><div class="pm-card-mark pm-paw" aria-hidden="true">' + icon( 'paw' ) + '</div></div>' +
				storyBtn +
				picks.selectHtml( cat ) +
				'<div class="pm-cta-row">' + ctas + '</div>' +
				'</div></div>';

			var back = '';
			if ( hasStory ) {
				back =
					'<section class="pm-card-back" id="' + storyId + '" data-pm-story role="region" aria-labelledby="' + storyNameId + '" aria-hidden="true">' +
					'<div class="pm-back-head"><span class="pm-back-name" id="' + storyNameId + '">' + name + '</span>' +
					'<button type="button" class="pm-flip-btn pm-flip-close" data-pm-flip="close" aria-label="' + escapeHtml( message( 'hideStory', 'Hide {name}\'s story', { name: rawName } ) ) + '">' + icon( 'close' ) + '</button></div>' +
					'<div class="pm-back-story" tabindex="0">' + escapeHtml( cat.bio ) + '</div>' +
					'<button type="button" class="pm-flip-btn pm-flip-back" data-pm-flip="close">' + icon( 'back' ) + escapeHtml( message( 'back', 'Back' ) ) + '</button>' +
					'</section>';
			}

			// A div, not an article: HTML doesn't allow role="listitem" on article.
			return '<div class="pm-card' + ( hasStory ? ' pm-card--flip' : '' ) + '" role="listitem" aria-labelledby="' + nameId + '"><div class="pm-card-inner">' + front + back + '</div></div>';
		}

		function announce( text ) {
			if ( statusEl ) {
				statusEl.textContent = text;
			}
		}

		function renderCount( shown, total ) {
			var text = message( 'showingCount', 'Showing {shown} of {total}', { shown: shown, total: total } );
			if ( countEl ) {
				countEl.classList.remove( 'is-loading' );
				countEl.innerHTML = '<span class="pm-count-pill">' + escapeHtml( text ) + '</span>';
			}
			announce( text );
		}

		function setBusy( busy ) {
			loading = !! busy;
			grid.setAttribute( 'aria-busy', busy ? 'true' : 'false' );
			each( root.querySelectorAll( '[data-pm-filter], [data-pm-action="shuffle"], [data-pm-action="clear"]' ), function ( control ) {
				control.disabled = !! busy;
			} );
		}

		function statePanel( iconName, title, text, actions ) {
			return (
				'<div class="pm-state">' +
				'<div class="pm-state-icon" aria-hidden="true">' + icon( iconName ) + '</div>' +
				'<h4 class="pm-state-title">' + escapeHtml( title ) + '</h4>' +
				'<p class="pm-state-text">' + escapeHtml( text ) + '</p>' +
				( actions || '' ) +
				'</div>'
			);
		}

		// Full (re)render of the visible window [0, shown).
		function paint() {
			grid.setAttribute( 'role', 'list' );
			filtered = filters.matching( cats );

			if ( ! filtered.length ) {
				var noMatchesTitle = message( 'noMatchesTitle', 'No pets match those filters' );
				grid.setAttribute( 'role', 'region' );
				grid.innerHTML = statePanel(
					'search',
					noMatchesTitle,
					message( 'noMatchesText', 'Try removing a filter to see more friends.' ),
					'<button type="button" class="pm-btn pm-btn-brand" data-pm-action="clear">' + escapeHtml( message( 'clearFilters', 'Clear filters' ) ) + '</button>'
				);
				renderedCount = 0;
				if ( countEl ) {
					countEl.textContent = '';
				}
				announce( noMatchesTitle );
				updateMore();
				setBusy( false );
				return;
			}

			var visible = filtered.slice( 0, shown );
			grid.innerHTML = visible.map( card ).join( '' );
			renderedCount = visible.length;
			renderCount( renderedCount, filtered.length );
			updateMore();
			setBusy( false );
		}

		// Reveal the next batch by appending (existing cards don't re-animate).
		function appendMore() {
			if ( renderedCount >= filtered.length ) {
				return;
			}
			shown = ( shown === Infinity ) ? filtered.length : ( shown + ( perPage > 0 ? perPage : filtered.length ) );
			var start = renderedCount;
			var next = filtered.slice( renderedCount, shown );
			if ( next.length ) {
				grid.insertAdjacentHTML( 'beforeend', next.map( function ( item, index ) {
					return card( item, start + index );
				} ).join( '' ) );
				renderedCount += next.length;
			}
			renderCount( renderedCount, filtered.length );
			updateMore();
		}

		function updateMore() {
			if ( ! moreEl ) {
				return;
			}
			// An open form has put the list away: closing it asks again.
			moreEl.hidden = adoption.isOpen() || foster.isOpen() || filtered.length <= renderedCount;
		}

		// Reset to the first page and repaint (used on load / filter / shuffle).
		function resetAndPaint() {
			shown = perPage > 0 ? perPage : Infinity;
			paint();
		}

		function showSkeletons() {
			grid.setAttribute( 'role', 'list' );
			var n = Math.min( 6, Math.max( 3, perPage > 0 ? perPage : 6 ) );
			var html = '';
			for ( var i = 0; i < n; i++ ) {
				html += skeletonCard();
			}
			grid.innerHTML = html;
			if ( countEl ) {
				countEl.classList.add( 'is-loading' );
				countEl.innerHTML = '<span class="pm-loading"><span class="pm-paws" aria-hidden="true"><i></i><i></i><i></i></span>' + escapeHtml( message( 'loading', 'Finding adoptable pets…' ) ) + '</span>';
			}
			announce( message( 'loading', 'Finding adoptable pets…' ) );
		}

		function showError() {
			grid.setAttribute( 'role', 'region' );
			// If the live listings can't load, point visitors to the shelter's
			// other adoption pages (configured) instead of a dead end.
			var links = '';
			if ( cfg.adoptapetUrl ) {
				links += '<a class="pm-btn pm-btn-brand" href="' + escapeHtml( safeUrl( cfg.adoptapetUrl ) ) + '" target="_blank" rel="noopener noreferrer">' + icon( 'paw' ) + escapeHtml( message( 'viewAdoptapet', 'View on Adopt-a-Pet' ) ) + '<span class="pm-sr-only"> ' + escapeHtml( message( 'newTab', '(opens in a new tab)' ) ) + '</span></a>';
			}
			if ( cfg.petfinderMemberUrl ) {
				links += '<a class="pm-btn" href="' + escapeHtml( safeUrl( cfg.petfinderMemberUrl ) ) + '" target="_blank" rel="noopener noreferrer">' + icon( 'search' ) + escapeHtml( message( 'viewPetfinder', 'View on Petfinder' ) ) + '<span class="pm-sr-only"> ' + escapeHtml( message( 'newTab', '(opens in a new tab)' ) ) + '</span></a>';
			}

			var errorTitle;
			if ( links ) {
				errorTitle = message( 'fallbackTitle', 'Our live listings are taking a cat nap' );
				grid.innerHTML = statePanel(
					'paw',
					errorTitle,
					message( 'fallbackText', 'You can still browse adoptable pets on these platforms.' ),
					'<div class="pm-state-actions">' + links + '</div><button type="button" class="pm-link-btn" data-pm-action="retry">' + escapeHtml( message( 'tryAgain', 'Try again' ) ) + '</button>'
				);
			} else {
				errorTitle = message( 'errorTitle', 'We couldn’t load the pets right now' );
				grid.innerHTML = statePanel(
					'refresh',
					errorTitle,
					message( 'errorText', 'Please try again in a moment.' ),
					'<button type="button" class="pm-btn pm-btn-brand" data-pm-action="retry">' + icon( 'refresh' ) + escapeHtml( message( 'tryAgain', 'Try again' ) ) + '</button>'
				);
			}

			if ( countEl ) {
				countEl.classList.remove( 'is-loading' );
				countEl.textContent = '';
			}
			announce( errorTitle );
			filters.hideChips();
			if ( moreEl ) {
				moreEl.hidden = true;
			}
			setBusy( false );
		}

		function showEmpty() {
			var emptyTitle = needsFoster ? message( 'fosterEmptyTitle', 'No pets need a foster right now' ) : message( 'emptyTitle', 'No adoptable pets right now' );
			grid.setAttribute( 'role', 'region' );
			var offer = needsFoster ? foster.offerHtml() : '';
			grid.innerHTML = offer
				? statePanel( 'paw', emptyTitle, message( 'fosterEmptyText', 'You can still offer to foster: we\'ll be in touch when a pet needs you.' ), '<div class="pm-state-actions">' + offer + '</div>' )
				: statePanel( 'paw', emptyTitle, message( 'emptyText', 'Please check back soon — new friends arrive all the time.' ) );
			if ( countEl ) {
				countEl.classList.remove( 'is-loading' );
				countEl.textContent = '';
			}
			announce( emptyTitle );
			setBusy( false );
		}

		// Shown when no organization has been configured yet. Admins get a
		// setup nudge; visitors get a neutral message.
		function showNotConfigured() {
			var notConfiguredTitle;
			grid.setAttribute( 'role', 'region' );
			if ( cfg.canConfigure ) {
				notConfiguredTitle = message( 'notConfiguredTitle', 'Purrfect Match isn’t set up yet' );
				grid.innerHTML = statePanel(
					'paw',
					notConfiguredTitle,
					message( 'notConfiguredText', 'Add your Petfinder organization ID to start showing adoptable pets.' ),
					cfg.settingsUrl ? '<a class="pm-btn pm-btn-brand" href="' + escapeHtml( safeUrl( cfg.settingsUrl ) ) + '">' + escapeHtml( message( 'openSettings', 'Open settings' ) ) + '</a>' : ''
				);
			} else {
				notConfiguredTitle = message( 'visitorEmptyTitle', 'No pets to show right now' );
				grid.innerHTML = statePanel( 'paw', notConfiguredTitle, message( 'visitorEmptyText', 'Please check back soon.' ) );
			}
			if ( countEl ) {
				countEl.classList.remove( 'is-loading' );
				countEl.textContent = '';
			}
			announce( notConfiguredTitle );
			filters.hideChips();
			setBusy( false );
		}

		/* ---- behaviors ---- */

		function shuffle() {
			if ( ! cats.length ) {
				return;
			}
			for ( var i = cats.length - 1; i > 0; i-- ) {
				var j = Math.floor( Math.random() * ( i + 1 ) );
				var tmp = cats[ i ];
				cats[ i ] = cats[ j ];
				cats[ j ] = tmp;
			}
			resetAndPaint();
		}

		// Render a resolved set (handles the empty case).
		// Inject an ItemList of the loaded pets as JSON-LD so search engines and
		// AI crawlers that render JavaScript can understand the listing. Runs
		// once per widget, over the full loaded set (not the filtered view).
		function injectSchema( list ) {
			if ( ! cfg.seo || root.__pmSchema || ! list || ! list.length ) {
				return;
			}
			var items = [];
			for ( var i = 0; i < list.length && i < 100; i++ ) {
				var c = list[ i ];
				var li = { '@type': 'ListItem', position: i + 1 };
				if ( c.url ) { li.url = c.url; }
				if ( c.name ) { li.name = c.name; }
				if ( c.photo ) { li.image = c.photo; }
				items.push( li );
			}
			var data = { '@context': 'https://schema.org', '@type': 'ItemList', itemListElement: items };
			var s = document.createElement( 'script' );
			s.type = 'application/ld+json';
			s.className = 'pm-schema';
			// Neutralize "</script>" / "<" inside names so the block can't break out.
			s.textContent = JSON.stringify( data ).replace( /</g, '\\u003c' );
			root.appendChild( s );
			root.__pmSchema = true;
		}

		// fresh: the whole list was just fetched live, so it may prune the Shortlist.
		function useCats( list, fresh ) {
			cats = list;
			if ( ! cats.length ) {
				if ( picks.on && fresh ) {
					picks.prune();
				}
				showEmpty();
				return;
			}
			filters.offer( cats );
			injectSchema( cats );
			resetAndPaint();
			// The plain Pet links (for visitors without JavaScript) give way to the Cards.
			each( root.querySelectorAll( '[data-pm-index]' ), function ( el ) {
				el.hidden = true;
			} );
			if ( picks.on ) {
				if ( fresh ) {
					picks.prune();
				}
				picks.render();
			}
		}

		// Fetch live from Petfinder, cache locally, and (for capable users)
		// refresh the shared server cache for everyone else.
		function liveFetch() {
			showSkeletons();
			resolveOrgs( cfg.apiBase, cfg.organization ).then( function ( uuids ) {
				// Safety guard: organizations were configured but none resolved.
				if ( uuids.length === 0 ) {
					throw new Error( 'We couldn’t find this shelter on Petfinder.' );
				}
				return fetchAllAnimals( cfg, uuids ).then( function ( animals ) {
					animals.partial = !! uuids.partial;
					return animals;
				} );
			} ).then( function ( animals ) {
				var list = animals.map( function ( a ) {
					return normalize( a, cfg );
				} );
				// A newest→default fallback, or a set missing an organization
				// whose lookup failed, isn't what this cache key promises; show
				// it, but let the next view retry instead of caching it.
				if ( ! animals.sortFallback && ! animals.partial ) {
					writeCache( cfg, list );
					if ( cfg.serverCache && cfg.canWrite && cfg.restUrl && list.length ) {
						serverPut( cfg, list );
					}
				}
				useCats( list, ! animals.partial && ! animals.short );
			} ).catch( function ( err ) {
				if ( window.console && window.console.error ) {
					window.console.error( 'Purrfect Match:', err );
				}
				showError();
			} );
		}

		function load() {
			var orgs = Array.isArray( cfg.organization ) ? cfg.organization : [];
			if ( loading ) {
				return;
			}

			// Pawlytics: the server already printed the Pets (ADR 0010), so
			// there is nothing to fetch, resolve or cache.
			if ( cfg.source === 'pawlytics' ) {
				setBusy( true );
				useCats( Array.isArray( cfg.pets ) ? cfg.pets : [], true );
				return;
			}

			// No organization configured: never fall through to querying every
			// shelter. Show the setup / neutral state instead.
			if ( ! orgs.length ) {
				showNotConfigured();
				return;
			}

			setBusy( true );

			// 1. Per-visitor cache (fastest).
			var cached = readCache( cfg );
			if ( cached ) {
				useCats( cached );
				return;
			}

			// 2. Shared server cache (one fast read, no Petfinder call).
			if ( cfg.serverCache && cfg.restUrl ) {
				showSkeletons();
				serverGet( cfg ).then( function ( serverCats ) {
					if ( serverCats && serverCats.length ) {
						writeCache( cfg, serverCats );
						useCats( serverCats );
					} else {
						liveFetch();
					}
				} ).catch( liveFetch );
				return;
			}

			// 3. Live from Petfinder.
			liveFetch();
		}

		/* ---- event wiring ---- */

		// One delegated handler covers both template controls and state buttons
		// rendered later with innerHTML.
		root.addEventListener( 'click', function ( e ) {
			var btn = e.target && e.target.closest ? e.target.closest( '[data-pm-action]' ) : null;
			if ( ! btn || ! root.contains( btn ) || btn.disabled ) {
				return;
			}
			var action = btn.getAttribute( 'data-pm-action' );
			if ( adoption.press( action, btn, e ) || foster.press( action, btn, e ) ) {
				return;
			}
			if ( action === 'filters' ) {
				filters.toggle();
			} else if ( action === 'shuffle' ) {
				shuffle();
			} else if ( action === 'clear' ) {
				filters.clear();
			} else if ( action === 'shortlist-clear' ) {
				picks.clear();
				announce( message( 'shortlistCleared', 'Selection cleared' ) );
				// The button has gone. Focus the strip, without scrolling up to it.
				picks.focus( true );
			} else if ( action === 'retry' ) {
				load();
				focusGrid();
			} else if ( action === 'more' ) {
				var firstNew = renderedCount;
				appendMore();
				// The last batch hides "Load more"; continue at the first new pet.
				if ( moreEl && moreEl.hidden && grid.children[ firstNew ] ) {
					var link = grid.children[ firstNew ].querySelector( '.pm-name-link' );
					if ( link ) {
						link.focus();
					}
				}
			}
		} );

		// The retry button is replaced by skeletons; keep focus in the widget.
		function focusGrid() {
			if ( grid.getAttribute( 'tabindex' ) === null ) {
				grid.setAttribute( 'tabindex', '-1' );
			}
			if ( grid.focus ) {
				grid.focus();
			}
		}

		// Open/close a card's story and keep ARIA state + focus in sync. The
		// activated button ends up visibility:hidden (front hides while the
		// story shows, panel hides on close), which would drop focus to <body>,
		// so hand focus to the counterpart control instead.
		function setFlipped( cardEl, open ) {
			cardEl.classList.toggle( 'is-flipped', open );
			var opener = cardEl.querySelector( '[data-pm-flip="open"]' );
			var story = cardEl.querySelector( '[data-pm-story]' );
			if ( opener ) {
				opener.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
			}
			if ( story ) {
				story.setAttribute( 'aria-hidden', open ? 'false' : 'true' );
			}
			var target = open ? cardEl.querySelector( '.pm-flip-close' ) : opener;
			if ( target && target.focus ) {
				target.focus();
			}
		}

		// Flip cards to reveal/hide the pet story (delegated — cards are dynamic).
		grid.addEventListener( 'click', function ( e ) {
			var btn = e.target && e.target.closest ? e.target.closest( '[data-pm-flip]' ) : null;
			if ( ! btn ) {
				return;
			}
			e.preventDefault();
			var cardEl = btn.closest( '.pm-card' );
			if ( ! cardEl ) {
				return;
			}
			// Honor the button's role rather than blindly toggling, so an
			// auto-repeated Enter on "Read story" (focus jumps to ✕) can't
			// close-then-reopen the panel.
			var flipped = btn.getAttribute( 'data-pm-flip' ) === 'open';
			if ( flipped === cardEl.classList.contains( 'is-flipped' ) ) {
				return;
			}
			setFlipped( cardEl, flipped );
		} );

		// Escape closes an open story and returns focus to its opener.
		grid.addEventListener( 'keydown', function ( e ) {
			if ( e.key !== 'Escape' && e.key !== 'Esc' ) {
				return;
			}
			var cardEl = e.target && e.target.closest ? e.target.closest( '.pm-card.is-flipped' ) : null;
			if ( ! cardEl ) {
				return;
			}
			setFlipped( cardEl, false );
		} );

		load();
	}

	ready( function () {
		each( document.querySelectorAll( '.pm-wrap' ), function ( root ) {
			if ( root.hasAttribute && root.hasAttribute( 'data-pm-form' ) ) {
				initForm( root );
			} else {
				initWidget( root );
			}
		} );
		clearHash( FOSTER_HASH ); // A reload: the form it was for is gone.
		followApplyHash( false );
		if ( ( applyTargets.length || fosterForms.length ) && window.addEventListener ) {
			var followAddress = function () {
				var next = pushAfter;
				cameBack = steppingBack;
				steppingBack = false;
				pushAfter = '';
				if ( next ) {
					pushHash( next );
				}
				following = true;
				followFosterHash();
				followApplyHash( true );
				following = false;
			};
			window.addEventListener( 'hashchange', followAddress );
			// Back from the thanks, whose address is already gone, changes no hash.
			window.addEventListener( 'popstate', followAddress );
		}
	} );
}());
