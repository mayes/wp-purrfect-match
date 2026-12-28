import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import vm from 'node:vm';
import { fileURLToPath } from 'node:url';

const here = path.dirname( fileURLToPath( import.meta.url ) );
const rootDir = path.resolve( here, '..' );
const runtimePath = path.join( rootDir, 'assets', 'js', 'purrfect-match.js' );
const runtimeSource = fs.readFileSync( runtimePath, 'utf8' );
const cssPath = path.join( rootDir, 'assets', 'css', 'purrfect-match.css' );
const cssSource = fs.readFileSync( cssPath, 'utf8' );
const apiBase = 'https://api.example.test/graphql';
const restUrl = 'https://site.example.test/wp-json/purrfect-match/v1/pets';
const organizationId = '12345678-1234-4123-8123-123456789abc';
const defaultSort = [ { field: 'animal_type', order: 'desc' } ];
const newestSort = [ { field: 'publish_time', order: 'DESC' } ];

function response( body, status ) {
	const code = status == null ? 200 : status;
	return {
		ok: code >= 200 && code < 300,
		status: code,
		json: function () {
			return Promise.resolve( body );
		}
	};
}

function searchResponse( animals, totalCount ) {
	return response( {
		data: {
			searchAnimal: {
				totalCount: totalCount == null ? animals.length : totalCount,
				animals: animals
			}
		}
	} );
}

function graphQLError( message, status ) {
	return response( { errors: [ { message: message } ] }, status == null ? 400 : status );
}

function animal( id, name, publishTime ) {
	return {
		animalId: id,
		animalName: name,
		primaryPhotoId: 'photos/' + id + '.jpg',
		description: name + ' has a story.',
		meta: publishTime ? { publishTime: publishTime } : {},
		physical: {
			size: { label: 'Medium' },
			breed: { primary: 'Domestic Short Hair', mixed: false },
			age: { label: 'Adult', value: 'adult' }
		},
		_contact: { address: { city: 'Jupiter', state: 'FL' } },
		publicUrl: { url: '/animal/' + id }
	};
}

function animals( prefix, count ) {
	const list = [];
	for ( let index = 1; index <= count; index += 1 ) {
		const ordinal = String( index ).padStart( 2, '0' );
		list.push( animal(
			prefix.toLowerCase() + '-' + ordinal,
			prefix + ' ' + ordinal,
			'2026-08-' + String( Math.max( 1, 31 - index ) ).padStart( 2, '0' ) + 'T12:00:00Z'
		) );
	}
	return list;
}

class MemoryStorage {
	constructor() {
		this.values = new Map();
	}

	getItem( key ) {
		return this.values.has( String( key ) ) ? this.values.get( String( key ) ) : null;
	}

	setItem( key, value ) {
		this.values.set( String( key ), String( value ) );
	}

	removeItem( key ) {
		this.values.delete( String( key ) );
	}

	keys() {
		return Array.from( this.values.keys() );
	}

	get length() {
		return this.values.size;
	}

	key( index ) {
		const all = this.keys();
		return index < all.length ? all[ index ] : null;
	}
}

function classList() {
	const values = new Set();
	return {
		add: function ( value ) { values.add( value ); },
		remove: function ( value ) { values.delete( value ); },
		contains: function ( value ) { return values.has( value ); },
		toggle: function ( value, force ) {
			if ( force !== undefined ) {
				if ( force ) { values.add( value ); } else { values.delete( value ); }
				return !! force;
			}
			if ( values.has( value ) ) {
				values.delete( value );
				return false;
			}
			values.add( value );
			return true;
		}
	};
}

function element() {
	const attributes = {};
	const listeners = {};
	let html = '';
	const node = {
		attributes: attributes,
		children: [],
		classList: classList(),
		disabled: false,
		focused: false,
		hidden: false,
		listeners: listeners,
		options: [],
		textContent: '',
		value: '',
		setAttribute: function ( name, value ) { attributes[ name ] = String( value ); },
		getAttribute: function ( name ) {
			return Object.prototype.hasOwnProperty.call( attributes, name ) ? attributes[ name ] : null;
		},
		addEventListener: function ( name, handler ) {
			listeners[ name ] = listeners[ name ] || [];
			listeners[ name ].push( handler );
		},
		appendChild: function ( child ) { this.children.push( child ); },
		closest: function () { return null; },
		contains: function () { return true; },
		dispatch: function ( name, event ) {
			( listeners[ name ] || [] ).forEach( function ( handler ) { handler( event || {} ); } );
		},
		focus: function () { this.focused = true; },
		querySelector: function () { return null; },
		querySelectorAll: function () { return []; },
		insertAdjacentHTML: function ( position, html ) {
			assert.equal( position, 'beforeend' );
			this.innerHTML += html;
		}
	};
	Object.defineProperty( node, 'innerHTML', {
		get: function () { return html; },
		set: function ( value ) {
			html = String( value == null ? '' : value );
			if ( /<option\b/i.test( html ) ) {
				const parsed = [];
				const pattern = /<option\s+value="([^"]*)"/gi;
				let match;
				while ( ( match = pattern.exec( html ) ) ) {
					parsed.push( { value: match[ 1 ] } );
				}
				node.options = parsed;
			}
		}
	} );
	return node;
}

function widgetDom( config ) {
	const grid = element();
	const chips = element();
	const count = element();
	const status = element();
	const more = element();
	more.hidden = true; // As in the template.
	const shortlist = element();
	const bar = element();
	const petIndex = element();
	// The phone filters button; absent from pages cached before it existed.
	const toggle = element();
	const toggleLabel = element();
	toggle.setAttribute( 'aria-expanded', 'false' );
	toggle.querySelector = function () { return toggleLabel; };
	const apply = element();
	apply.hidden = true;
	// Focus is lost if what had it is drawn again: remember what was on screen when it moved.
	apply.querySelector = function () { return { focus: function () { apply.focusedIn = apply.innerHTML; } }; };
	const controlsSection = element();
	const clear = element();
	const shuffle = element();
	// A Pawlytics Widget has no Size, and adds Sex and Good with.
	const filters = ( config.featured ? [] : config.pets ? [ 'breed', 'age', 'sex', 'good' ] : [ 'breed', 'size', 'age' ] ).map( function ( key ) {
		const select = element();
		select.setAttribute( 'data-pm-filter', key );
		select.setAttribute( 'data-pm-all', 'All ' + key + 's' );
		select.value = 'all';
		select.options = [ { value: 'all' } ];
		return select;
	} );
	clear.setAttribute( 'data-pm-action', 'clear' );
	shuffle.setAttribute( 'data-pm-action', 'shuffle' );
	const root = element();
	root.setAttribute( 'data-pm-config', JSON.stringify( config ) );
	if ( config.testToggle ) { // As the template prints them.
		root.classList.add( 'pm-filters-fold' );
		root.classList.add( 'pm-filters-folded' );
	}
	root.querySelector = function ( selector ) {
		const matches = {
			'[data-pm-grid]': grid,
			'[data-pm-chips]': config.featured ? null : chips,
			'[data-pm-count]': config.featured ? null : count,
			'[data-pm-status]': status,
			'[data-pm-more]': more,
			'[data-pm-action="filters"]': config.testToggle ? toggle : null,
			'[data-pm-shortlist]': config.applications ? shortlist : null,
			'[data-pm-shortlist-bar]': config.applications ? bar : null,
			'[data-pm-apply]': ( config.applications && config.applications.adoptionFormMode === 'builtin' ) || ( config.foster && config.foster.mode === 'builtin' ) ? apply : null,
			'.pm-controls': controlsSection
		};
		return matches[ selector ] || null;
	};
	root.querySelectorAll = function ( selector ) {
		if ( selector === '[data-pm-filter]' ) {
			return filters;
		}
		if ( selector === '[data-pm-index]' ) {
			return config.pets ? [ petIndex ] : [];
		}
		if ( selector === '[data-pm-action="clear"]' ) {
			return [ clear ];
		}
		if ( selector === '[data-pm-filter], [data-pm-action="shuffle"], [data-pm-action="clear"]' ) {
			return filters.concat( [ shuffle, clear ] );
		}
		return [];
	};

	const document = {
		readyState: 'complete',
		addEventListener: function () {},
		createElement: function ( tagName ) {
			const created = element();
			created.tagName = String( tagName || '' ).toUpperCase();
			return created;
		},
		querySelectorAll: function ( selector ) {
			return selector === '.pm-wrap' ? [ root ] : [];
		}
	};

	return {
		controls: config.pets
			? { breed: filters[ 0 ], age: filters[ 1 ], sex: filters[ 2 ], good: filters[ 3 ], clear: clear, shuffle: shuffle }
			: { breed: filters[ 0 ], size: filters[ 1 ], age: filters[ 2 ], clear: clear, shuffle: shuffle },
		count: count,
		document: document,
		grid: grid,
		more: more,
		toggle: toggle,
		toggleLabel: toggleLabel,
		shortlist: shortlist,
		bar: bar,
		petIndex: petIndex,
		apply: apply,
		controlsSection: controlsSection,
		root: root,
		status: status,
		chips: chips
	};
}

function waitFor( predicate, message ) {
	const started = Date.now();
	return new Promise( function ( resolve, reject ) {
		function check() {
			if ( predicate() ) {
				resolve();
				return;
			}
			if ( Date.now() - started > 2000 ) {
				reject( new Error( message ) );
				return;
			}
			setTimeout( check, 0 );
		}
		check();
	} );
}

// Timers that fire when a test says so.
function fakeClock() {
	let next = 1;
	const waiting = new Map();
	return {
		setTimeout: function ( fn, ms ) { waiting.set( next, { fn: fn, ms: ms } ); return next++; },
		clearTimeout: function ( id ) { waiting.delete( id ); },
		waiting: function () { return Array.from( waiting.values() ).map( function ( t ) { return t.ms; } ); },
		fire: function () {
			const due = Array.from( waiting.values() );
			waiting.clear();
			due.forEach( function ( t ) { t.fn(); } );
		}
	};
}

// The markup of a standalone [purrfect_match_form].
function formDom( config ) {
	const apply = element();
	apply.hidden = true;
	const status = element();
	const root = element();
	root.setAttribute( 'data-pm-config', JSON.stringify( config ) );
	root.setAttribute( 'data-pm-form', '' );
	root.hasAttribute = function ( name ) { return Object.prototype.hasOwnProperty.call( root.attributes, name ); };
	root.querySelector = function ( selector ) {
		return { '[data-pm-apply]': apply, '[data-pm-status]': status }[ selector ] || null;
	};
	return { root: root, apply: apply, status: status };
}

async function runWidget( options ) {
	const storage = options.storage || new MemoryStorage();
	const config = {
		apiBase: apiBase,
		s3Url: 'https://images.example.test/',
		petfinderUrl: 'https://www.petfinder.com/',
		organization: options.organization || [ organizationId ],
		type: 'cat',
		status: 'adoptable',
		limit: options.limit == null ? 4 : options.limit,
		perPage: options.limit == null ? 4 : options.limit,
		showBios: !! options.showBios,
		adoptionFormUrl: options.adoptionFormUrl || '',
		adoptapetUrl: options.adoptapetUrl || '',
		petfinderMemberUrl: options.petfinderMemberUrl || '',
		serverCache: !! options.serverCache,
		canWrite: !! options.canWrite,
		restUrl: options.serverCache ? restUrl : '',
		restNonce: 'test-nonce',
		seo: !! options.seo,
		strings: options.strings || {}
	};
	if ( options.applications ) {
		config.applications = options.applications;
	}
	if ( options.featured ) {
		config.featured = options.featured;
	}
	if ( options.extra ) {
		Object.assign( config, options.extra );
	}
	if ( options.valueOrder ) {
		config.valueOrder = options.valueOrder;
	}
	if ( options.pets ) {
		config.source = 'pawlytics';
		config.pets = options.pets;
		config.organization = [];
	}
	if ( Object.prototype.hasOwnProperty.call( options, 'sort' ) ) {
		config.sort = options.sort;
	}

	const dom = widgetDom( config );
	// More Widgets, or a standalone adoption form, on the same page.
	const others = ( options.others || [] ).map( function ( extra ) {
		return widgetDom( Object.assign( {}, config, extra ) );
	} );
	const form = options.form ? formDom( options.form ) : null;
	const roots = [ dom.root ].concat( others.map( function ( other ) { return other.root; } ), form ? [ form.root ] : [] );
	if ( roots.length > 1 ) {
		roots.forEach( function ( root, i ) { root.id = 'pm-' + ( i + 1 ); } );
	}
	dom.document.querySelectorAll = function ( selector ) { return selector === '.pm-wrap' ? roots : []; };
	const listeners = {};
	const calls = [];
	const errors = [];
	let graphIndex = 0;
	const replaced = [];
	const pushed = [];

	function fetchStub( url, init ) {
		const request = {
			body: init && init.body ? String( init.body ) : '',
			headers: ( init && init.headers ) || {},
			method: ( init && init.method ) || 'GET',
			url: String( url )
		};
		if ( request.body ) {
			try {
				request.payload = JSON.parse( request.body );
			} catch ( error ) {
				request.payload = null;
			}
		}
		calls.push( request );

		if ( options.applyRespond && config.foster && ( request.url === config.foster.applyUrl || request.url === config.foster.tokenUrl ) ) {
			return Promise.resolve( options.applyRespond( request ) );
		}
		if ( options.applyRespond && config.applications && ( request.url === config.applications.applyUrl || request.url === config.applications.tokenUrl ) ) {
			return Promise.resolve( options.applyRespond( request ) );
		}

		if ( request.url.indexOf( restUrl ) === 0 ) {
			if ( request.method === 'POST' ) {
				return Promise.resolve( response( { ok: true } ) );
			}
			return Promise.resolve( response( { cats: [] } ) );
		}

		assert.equal( request.url, apiBase, 'unexpected network destination' );
		if ( request.payload && /query GetOrganization/.test( request.payload.query ) ) {
			assert.ok( options.orgRespond, 'unexpected organization lookup' );
			return Promise.resolve( options.orgRespond( request ) );
		}
		assert.ok( request.payload && /query SearchAnimal/.test( request.payload.query ), 'expected SearchAnimal request' );
		const result = options.respond( request, graphIndex );
		graphIndex += 1;
		return Promise.resolve( result );
	}

	const steps = [];
	const pushedOverList = [];
	function goBack() {
		const step = steps.pop();
		assert.ok( step, 'Back would leave the page' );
		const was = window.location.hash;
		window.history.state = step.state;
		window.location.hash = step.hash;
		( listeners.popstate || [] ).forEach( function ( listener ) { listener(); } );
		if ( was !== step.hash ) {
			( listeners.hashchange || [] ).forEach( function ( listener ) { listener(); } );
		}
	}
	const window = {
		console: {
			error: function () { errors.push( Array.from( arguments ).join( ' ' ) ); }
		},
		localStorage: storage,
		location: { hash: options.hash || '', pathname: '/cats/', search: '?a=1' },
		// As a browser: neither push nor replace fires an event; back fires popstate, then hashchange if the hash changed.
		history: {
			state: null,
			replaceState: function ( state, title, url ) { replaced.push( url ); this.state = state; window.location.hash = ( String( url ).match( /#.*$/ ) || [ '' ] )[ 0 ]; },
			pushState: function ( state, title, url ) { pushedOverList.push( ! dom.grid.hidden ); steps.push( { state: this.state, hash: window.location.hash } ); pushed.push( url ); this.state = state; window.location.hash = ( String( url ).match( /#.*$/ ) || [ '' ] )[ 0 ]; },
			back: function () { Promise.resolve().then( goBack ); }
		},
		addEventListener: function ( type, listener ) { ( listeners[ type ] = listeners[ type ] || [] ).push( listener ); },
		removeEventListener: function ( type, listener ) { listeners[ type ] = ( listeners[ type ] || [] ).filter( function ( l ) { return l !== listener; } ); }
	};
	window.window = window;
	// A browser that can keep the bar in view; options.sticky lists the page's
	// elements around the Widget, from the inside out, by their overflow.
	if ( options.sticky ) {
		window.CSS = { supports: function ( property, value ) { return property === 'overflow' && value === 'clip' && ! options.noClip; } };
		window.getComputedStyle = function ( el ) { return { overflowX: el.overflow || 'visible', overflowY: el.overflow || 'visible' }; };
		dom.document.body = { overflow: options.bodyOverflow };
		dom.document.documentElement = { overflow: options.htmlOverflow };
		dom.document.body.parentElement = dom.document.documentElement;
		dom.root.parentElement = options.sticky.reduceRight( function ( parent, overflow ) { return { overflow: overflow, parentElement: parent }; }, dom.document.body );
	}
	const clock = options.clock || { setTimeout: setTimeout, clearTimeout: clearTimeout };

	const context = vm.createContext( {
		document: dom.document,
		setTimeout: clock.setTimeout,
		clearTimeout: clock.clearTimeout,
		fetch: fetchStub,
		window: window
	} );
	new vm.Script( runtimeSource, { filename: runtimePath } ).runInContext( context );
	const initial = {
		busy: dom.grid.getAttribute( 'aria-busy' ),
		countHtml: dom.count.innerHTML,
		gridHtml: dom.grid.innerHTML,
		role: dom.grid.getAttribute( 'role' )
	};

	if ( ! options.stalled ) {
		await waitFor(
			function () { return dom.grid.getAttribute( 'aria-busy' ) === 'false'; },
			'widget did not reach a settled state'
		);
	}
	await Promise.resolve();

	return {
		calls: calls,
		controls: dom.controls,
		count: dom.count,
		toggle: dom.toggle,
		toggleLabel: dom.toggleLabel,
		document: dom.document,
		errors: errors,
		grid: dom.grid,
		initial: initial,
		more: dom.more,
		shortlist: dom.shortlist,
		bar: dom.bar,
		petIndex: dom.petIndex,
		apply: dom.apply,
		controlsSection: dom.controlsSection,
		root: dom.root,
		status: dom.status,
		chips: dom.chips,
		storage: storage,
		replaced: replaced,
		pushed: pushed,
		pushedOverList: pushedOverList,
		// Whether the browser would ask before leaving the page.
		leavingAsks: function () {
			const event = { asked: false, preventDefault: function () { this.asked = true; } };
			( listeners.beforeunload || [] ).forEach( function ( listener ) { listener( event ); } );
			return event.asked;
		},
		others: others,
		form: form,
		// The visitor's Forward button, onto a step they had gone back from.
		forward: function ( hash, state ) {
			steps.push( { state: window.history.state, hash: window.location.hash } );
			window.history.state = state;
			window.location.hash = hash;
			( listeners.popstate || [] ).forEach( function ( listener ) { listener(); } );
			( listeners.hashchange || [] ).forEach( function ( listener ) { listener(); } );
		},
		// The visitor's Back button, and how many presses until it leaves the page.
		back: goBack,
		steps: function () { return steps.length; },
		address: function () { return window.location.hash; },
		go: function ( hash ) {
			window.history.state = null;
			window.location.hash = hash;
			( listeners.hashchange || [] ).forEach( function ( listener ) { listener(); } );
		}
	};
}

function graphCalls( result ) {
	return result.calls.filter( function ( call ) {
		return call.payload && /query SearchAnimal/.test( call.payload.query );
	} );
}

function cacheKey( result ) {
	const keys = result.storage.keys().filter( function ( key ) {
		return key.indexOf( 'pmcache:v2:' ) === 0;
	} );
	assert.equal( keys.length, 1, 'expected exactly one visitor cache entry' );
	return keys[ 0 ];
}

function cachedCats( result ) {
	return JSON.parse( result.storage.getItem( cacheKey( result ) ) ).cats;
}

// Frozen 1.7.1 page-zero request. Default mode deliberately still sends this
// exact production-proven document — inline animal_type/desc sort, no $sort
// variable — so only opt-in newest mode depends on the variable-typed form.
// Exact document and variables comparison catches field nesting, argument
// binding, filter, pagination, and ordering drift.
const legacy171DefaultQuery =
	'query SearchAnimal($pagination: PaginationInfoInput!, $filters: AnimalSearchFiltersInput!) {' +
	'  searchAnimal(pagination: $pagination, sort: { field: "animal_type", order: "desc" }, filters: $filters) {' +
	'    totalCount' +
	'    animals {' +
	'      animalId' +
	'      animalName' +
	'      primaryPhotoId' +
	'      physical { size { label } breed { primary mixed } age { label value } }' +
	'      _contact { address { city state } }' +
	'      publicUrl { url }' +
	'    }' +
	'  }' +
	'}';
const legacy171RichDefaultQuery =
	'query SearchAnimal($pagination: PaginationInfoInput!, $filters: AnimalSearchFiltersInput!) {' +
	'  searchAnimal(pagination: $pagination, sort: { field: "animal_type", order: "desc" }, filters: $filters) {' +
	'    totalCount' +
	'    animals {' +
	'      animalId' +
	'      animalName' +
	'      primaryPhotoId' +
	'      description' +
	'      physical { size { label } breed { primary mixed } age { label value } }' +
	'      _contact { address { city state } }' +
	'      publicUrl { url }' +
	'    }' +
	'  }' +
	'}';
const legacy171DefaultPayload = {
	query: legacy171DefaultQuery,
	variables: {
		isConsumer: true,
		filters: {
			animal_type: [ 'cat' ],
			adoption_status: 'adoptable',
			organization_id: [ organizationId ]
		},
		pagination: { fromPage: 0, pageSize: 24 }
	}
};
const legacy171RichDefaultPayload = {
	query: legacy171RichDefaultQuery,
	variables: legacy171DefaultPayload.variables
};

function assertDefaultRequest( call ) {
	assert.equal( call.payload.variables.sort, undefined, 'default mode must not send a $sort variable' );
	assert.doesNotMatch( call.payload.query, /\$sort/ );
	assert.match( call.payload.query, /sort: \{ field: "animal_type", order: "desc" \}/ );
	assert.doesNotMatch( call.payload.query, /meta \{ publishTime \}/ );
	assert.doesNotMatch( call.payload.query, /publish_time/ );
}

function assertNewestRequest( call ) {
	assert.deepEqual( call.payload.variables.sort, newestSort );
	assert.match( call.payload.query, /\$sort: \[SortInput!\]!/ );
	assert.match( call.payload.query, /sort: \$sort/ );
	assert.match( call.payload.query, /meta \{ publishTime \}/ );
}

function restKeys( result ) {
	const get = result.calls.find( function ( call ) {
		return call.url.indexOf( restUrl + '?' ) === 0 && call.method === 'GET';
	} );
	const post = result.calls.find( function ( call ) {
		return call.url === restUrl && call.method === 'POST';
	} );
	assert.ok( get, 'shared-cache GET was not issued' );
	assert.ok( post && post.payload, 'shared-cache POST was not issued' );
	const getKey = new URL( get.url ).searchParams.get( 'key' );
	return { get: getKey, post: post.payload.key };
}

function assertEs5ProductionSyntax() {
	assert.doesNotMatch( runtimeSource, /^[\t ]*(?:let|const)\s+[A-Za-z_$]/m, 'production runtime must not use let/const declarations' );
	assert.doesNotMatch( runtimeSource, /=>/, 'production runtime must not use arrow functions' );
	assert.doesNotMatch( runtimeSource, /^[\t ]*class\s+[A-Za-z_$]/m, 'production runtime must not use class syntax' );
	assert.doesNotMatch( runtimeSource, /\?\.|\?\?/, 'production runtime must not use optional chaining or nullish coalescing' );
	// The rest is looked for in the code alone, without its comments, texts and patterns.
	const code = runtimeSource.replace( /\/\*[\s\S]*?\*\/|\/\/[^\n]*|'(?:\\.|[^'\\\n])*'|"(?:\\.|[^"\\\n])*"|([(,=:[!&|?{};+]\s*)\/(?![*/])(?:\\.|\[(?:\\.|[^\]\\\n])*\]|[^/\\\n[])+\/[a-z]*/g, function ( all, before ) { return ( before || '' ) + '0'; } );
	for ( const [ what, pattern ] of [
		[ 'template literals', /`/ ],
		[ 'spread or rest', /\.\.\./ ],
		[ 'destructuring', /\b(?:var|let|const)\s*[[{]|\bfunction\b[^(]*\([^)]*[[{]/ ],
		[ 'default parameters', /\bfunction\b[^(]*\([^)]*=/ ],
		[ 'async, await or generators', /\b(?:async|await|yield)\b|\bfunction\s*\*/ ],
		[ 'let, const, class, import or export', /\b(?:let|const|class|import|export)\s+[\w$[{*]/ ],
		[ 'for…of', /\bfor\s*\([^;)]*\bof\b/ ],
		[ 'exponents', /\*\*/ ]
	] ) {
		assert.doesNotMatch( code, pattern, 'production runtime must not use ' + what );
	}
	new vm.Script( runtimeSource, { filename: runtimePath } );
}

// On phones the filters fold behind a button (the stylesheet decides what a phone is).
async function testFoldedFilters() {
	const respond = function () { return searchResponse( animals( 'Fold', 3 ) ); };
	const w = await runWidget( { limit: 0, extra: { testToggle: true, strings: { filtersActive: 'In use: {count}' } }, respond: respond } );
	const press = function ( action ) { w.root.dispatch( 'click', { target: actionTarget( action ) } ); };
	const now = function () { return [ w.toggle.getAttribute( 'aria-expanded' ), w.root.classList.contains( 'pm-filters-folded' ), w.toggleLabel.textContent ]; };
	assert.deepEqual( now(), [ 'false', true, 'Filters' ], 'the filters start folded, behind a button that says so' );
	press( 'filters' );
	assert.deepEqual( now(), [ 'true', false, 'Filters' ], 'which opens them' );
	w.controls.size.value = w.controls.size.options[ 1 ] ? w.controls.size.options[ 1 ].value : 'Small';
	w.controls.size.dispatch( 'change' );
	press( 'filters' );
	assert.deepEqual( now(), [ 'false', true, 'In use: 1' ], 'folded again, it says how many are in use' );
	w.toggle.focused = false;
	press( 'clear' );
	assert.deepEqual( [ w.toggle.focused, w.toggleLabel.textContent ], [ true, 'Filters' ], 'Reset can\'t focus a folded filter, so focus goes to the button' );
	press( 'filters' );
	w.toggle.focused = false;
	w.controls.breed.focus = function () { w.document.activeElement = w.controls.breed; };
	press( 'clear' );
	assert.deepEqual( [ w.toggle.focused, w.document.activeElement === w.controls.breed ], [ false, true ], 'with the filters open, it goes to the first one' );
	const cached = await runWidget( { limit: 0, respond: respond } );
	assert.ok( ! cached.root.classList.contains( 'pm-filters-folded' ) && ! cached.root.classList.contains( 'pm-filters-fold' ), 'a page cached without the button keeps its filters open' );
}

// Addresses come from outside: only web and same-site ones may become links or pictures.
async function testUnsafeAddresses() {
	const bad = [ 'javascript:alert(1)', ' JaVa\tScRiPt:alert(1)', 'data:text/html,x', 'vbscript:x', '//evil.example.test/x' ];
	const pets = bad.map( function ( address, i ) { return { id: 'bad-' + i, name: 'Bad ' + i, url: address, photo: address, internal: true }; } );
	pets.push( { id: 'good', name: 'Good', url: 'https://site.example.test/pets/good/', photo: '/photo.jpg', internal: true } );
	const list = await runWidget( { limit: 0, pets: pets, extra: { adoptionFormUrl: 'javascript:alert(2)' } } );
	const failed = await runWidget( { limit: 0, extra: { adoptapetUrl: bad[ 0 ], petfinderMemberUrl: bad[ 1 ] }, respond: function () { throw new Error( 'down' ); } } );
	assert.match( list.grid.innerHTML, /href="https:\/\/site\.example\.test\/pets\/good\/"[\s\S]*src="\/photo\.jpg"/, 'good addresses are kept' );
	const used = ( list.grid.innerHTML + failed.grid.innerHTML ).match( /(?:href|src)="[^"]*"/g );
	assert.ok( used.length > 6, 'links were rendered' );
	used.forEach( function ( one ) { assert.doesNotMatch( one, /"\s*(?:javascript|data|vbscript):|"\/\//i, 'an unsafe address reached the page' ); } );
	assert.doesNotMatch( failed.grid.innerHTML, /alert/, 'the fallback links are checked too' );
}

async function testAllowListAndDefaultParity() {
	const sourceAnimals = animals( 'Default', 6 );
	const payloads = [];
	const cases = [ {}, { sort: 'default' }, { sort: 'publish_time DESC; drop table animals' } ];

	for ( const testCase of cases ) {
		const result = await runWidget( Object.assign( {}, testCase, {
			respond: function () { return searchResponse( sourceAnimals ); }
		} ) );
		const calls = graphCalls( result );
		assert.equal( calls.length, 1 );
		assertDefaultRequest( calls[ 0 ] );
		assert.deepEqual(
			calls[ 0 ].payload,
			legacy171DefaultPayload,
			'absent/default/invalid mode diverged from the frozen 1.7.1 request semantics'
		);
		payloads.push( calls[ 0 ].payload );
	}

	assert.deepEqual( payloads[ 0 ], payloads[ 1 ], 'absent and explicit default must emit the same request' );
	assert.deepEqual( payloads[ 0 ], payloads[ 2 ], 'invalid sort must emit the proven default request' );
	assert.doesNotMatch( JSON.stringify( payloads[ 2 ] ), /drop table/i, 'invalid shortcode text reached GraphQL' );

	const richResult = await runWidget( {
		showBios: true,
		sort: 'default',
		respond: function () { return searchResponse( sourceAnimals ); }
	} );
	const richCalls = graphCalls( richResult );
	assert.equal( richCalls.length, 1 );
	assert.deepEqual(
		richCalls[ 0 ].payload,
		legacy171RichDefaultPayload,
		'the shipped rich/default mode diverged from the frozen 1.7.1 request semantics'
	);
}

async function testNewestOrderingLimitAndRecordShape() {
	const sourceAnimals = animals( 'Newest', 6 );
	const result = await runWidget( {
		sort: 'newest',
		limit: 4,
		respond: function () { return searchResponse( sourceAnimals ); }
	} );
	const calls = graphCalls( result );
	assert.equal( calls.length, 1 );
	assertNewestRequest( calls[ 0 ] );
	assert.equal( calls[ 0 ].payload.variables.pagination.pageSize, 24 );

	const cats = cachedCats( result );
	assert.deepEqual( cats.map( function ( cat ) { return cat.name; } ), [ 'Newest 01', 'Newest 02', 'Newest 03', 'Newest 04' ] );
	assert.match( result.grid.innerHTML, /Newest 01/ );
	assert.match( result.grid.innerHTML, /Newest 04/ );
	assert.doesNotMatch( result.grid.innerHTML, /Newest 05|Newest 06/ );
	assert.deepEqual(
		Object.keys( cats[ 0 ] ).sort(),
		[ 'age', 'bio', 'breed', 'city', 'id', 'name', 'photo', 'size', 'state', 'url' ],
		'normalized/cache record shape changed'
	);
	assert.doesNotMatch( JSON.stringify( cats ), /publishTime|"meta"/, 'publication metadata leaked into normalized/cache records' );
}

// A Story is the same length live and from either cache: at most 600 characters.
async function testStoryLength() {
	const words = 'Loves naps 🐈 and quiet laps. '.repeat( 40 );
	const list = animals( 'Story', 6 );
	list[ 0 ].description = words;
	list[ 1 ].description = '🐈'.repeat( 700 );
	list[ 2 ].description = '🐈'.repeat( 600 );
	list[ 3 ].description = 'Short.';
	list[ 4 ].description = 'ミケです。 ' + '🐈'.repeat( 700 );
	list[ 5 ].description = 'x'.repeat( 590 ) + ' abcd wxyz\nmore of it';
	const result = await runWidget( { limit: 0, showBios: true, serverCache: true, canWrite: true, respond: function () { return searchResponse( list ); } } );
	const bios = cachedCats( result ).map( function ( cat ) { return cat.bio; } );
	const length = function ( text ) { return Array.from( text ).length; };
	assert.ok( length( bios[ 0 ] ) <= 600 && length( bios[ 0 ] ) > 580, 'a long Story is cut to 600 characters' );
	assert.ok( / (?:Loves|naps|🐈|and|quiet|laps\.)…$/.test( bios[ 0 ] ) && words.indexOf( bios[ 0 ].slice( 0, -1 ) ) === 0, 'at a whole word, and says so' );
	assert.deepEqual( bios.slice( 1 ), [ '🐈'.repeat( 599 ) + '…', '🐈'.repeat( 600 ), 'Short.', 'ミケです。 ' + '🐈'.repeat( 593 ) + '…', 'x'.repeat( 590 ) + ' abcd…' ], 'one with no spaces, or hardly any, is cut too; one that fits is left alone, counting characters as the server does' );
	assert.ok( result.grid.innerHTML.indexOf( bios[ 0 ] ) !== -1, 'the Card shows the same text' );
	const put = result.calls.filter( function ( call ) { return call.method === 'POST' && call.payload && call.payload.cats; } )[ 0 ];
	assert.deepEqual( put.payload.cats.map( function ( cat ) { return cat.bio; } ), bios, 'and the Shared cache is sent the same text, which its own limit leaves alone' );
}

async function testVisitorAndSharedCacheSeparation() {
	async function run( sort ) {
		return runWidget( {
			sort: sort,
			serverCache: true,
			canWrite: true,
			respond: function () { return searchResponse( animals( sort === 'newest' ? 'Newest cache' : 'Default cache', 4 ) ); }
		} );
	}

	const defaultResult = await run( 'default' );
	const newestResult = await run( 'newest' );
	const invalidResult = await runWidget( {
		sort: 'not-a-real-sort',
		respond: function () { return searchResponse( animals( 'Invalid cache', 4 ) ); }
	} );
	const defaultKey = cacheKey( defaultResult );
	const newestKey = cacheKey( newestResult );
	const invalidKey = cacheKey( invalidResult );

	assert.notEqual( defaultKey, newestKey, 'visitor cache keys reused ordering modes' );
	assert.equal( invalidKey, defaultKey, 'invalid sort did not normalize to the default visitor cache key' );

	const defaultRest = restKeys( defaultResult );
	const newestRest = restKeys( newestResult );
	assert.equal( defaultRest.get, defaultKey );
	assert.equal( defaultRest.post, defaultKey );
	assert.equal( newestRest.get, newestKey );
	assert.equal( newestRest.post, newestKey );
	assert.notEqual( defaultRest.get, newestRest.get, 'shared REST cache GET keys reused ordering modes' );
	assert.notEqual( defaultRest.post, newestRest.post, 'shared REST cache POST keys reused ordering modes' );
}

async function testRichDescriptionDowngrade() {
	const result = await runWidget( {
		sort: 'default',
		showBios: true,
		respond: function ( call, index ) {
			if ( index === 0 ) {
				assert.match( call.payload.query, /description/ );
				return graphQLError( 'Cannot query field "description" on type "Animal".' );
			}
			return searchResponse( animals( 'Basic', 4 ) );
		}
	} );
	const calls = graphCalls( result );
	assert.equal( calls.length, 2 );
	assertDefaultRequest( calls[ 0 ] );
	assertDefaultRequest( calls[ 1 ] );
	assert.match( calls[ 0 ].payload.query, /description/ );
	assert.doesNotMatch( calls[ 1 ].payload.query, /description/ );
	assert.equal( result.storage.getItem( 'pmrich:v1:' + apiBase ), 'no' );
	assert.match( result.grid.innerHTML, /Basic 01/ );
	assert.equal( result.errors.length, 0 );
}

async function testNewestSortFallback() {
	const result = await runWidget( {
		sort: 'newest',
		serverCache: true,
		canWrite: true,
		respond: function ( call, index ) {
			if ( index === 0 ) {
				return graphQLError( 'Sort field publish_time is not supported.' );
			}
			return searchResponse( animals( 'Fallback default', 4 ) );
		}
	} );
	const calls = graphCalls( result );
	assert.equal( calls.length, 2 );
	assertNewestRequest( calls[ 0 ] );
	assertDefaultRequest( calls[ 1 ] );
	assert.match( result.grid.innerHTML, /Fallback default 01/ );
	assert.equal( result.storage.keys().filter( function ( key ) {
		return key.indexOf( 'pmcache:v2:' ) === 0;
	} ).length, 0, 'page-zero fallback results were cached under the newest key' );
	assert.equal( result.calls.filter( function ( call ) {
		return call.method === 'POST' && call.url === restUrl;
	} ).length, 0, 'page-zero fallback results were written to the shared server cache' );
	assert.doesNotMatch( result.grid.innerHTML, /newest/i, 'fallback result was labeled newest' );
	assert.equal( result.errors.length, 0 );
}

async function testPublicationMetadataFallbackKeepsRichProbe() {
	const result = await runWidget( {
		sort: 'newest',
		showBios: true,
		respond: function ( call, index ) {
			if ( index === 0 ) {
				assert.match( call.payload.query, /description/ );
				return graphQLError( 'Cannot query field "publishTime" on type "AnimalMeta". Did you mean "description"?' );
			}
			return searchResponse( animals( 'Metadata fallback', 4 ) );
		}
	} );
	const calls = graphCalls( result );
	assert.equal( calls.length, 2, 'metadata rejection should immediately retry the default query' );
	assertNewestRequest( calls[ 0 ] );
	assertDefaultRequest( calls[ 1 ] );
	assert.match( calls[ 1 ].payload.query, /description/, 'metadata rejection incorrectly disabled rich descriptions' );
	assert.equal( result.storage.getItem( 'pmrich:v1:' + apiBase ), 'yes' );
	assert.match( result.grid.innerHTML, /Metadata fallback 01/ );
	assert.equal( result.errors.length, 0 );
}

async function testCombinedRichAndNewestFallbacks() {
	const result = await runWidget( {
		sort: 'newest',
		showBios: true,
		respond: function ( call, index ) {
			if ( index === 0 ) {
				return graphQLError( 'Cannot query field "description" on type "Animal".' );
			}
			if ( index === 1 ) {
				return graphQLError( 'Sort field publish_time is not supported.' );
			}
			return searchResponse( animals( 'Combined fallback', 4 ) );
		}
	} );
	const calls = graphCalls( result );
	assert.equal( calls.length, 3 );
	assertNewestRequest( calls[ 0 ] );
	assertNewestRequest( calls[ 1 ] );
	assert.match( calls[ 0 ].payload.query, /description/ );
	assert.doesNotMatch( calls[ 1 ].payload.query, /description/ );
	assertDefaultRequest( calls[ 2 ] );
	assert.doesNotMatch( calls[ 2 ].payload.query, /description/ );
	assert.equal( result.storage.getItem( 'pmrich:v1:' + apiBase ), 'no' );
	assert.match( result.grid.innerHTML, /Combined fallback 01/ );
	assert.equal( result.errors.length, 0 );
}

async function testLaterNewestPageRestartsDefaultOrdering() {
	const newestAnimals = animals( 'Newest page', 30 );
	const defaultAnimals = animals( 'Default restart', 30 );
	const result = await runWidget( {
		sort: 'newest',
		limit: 30,
		respond: function ( call ) {
			const isNewest = !! ( call.payload.variables.sort && call.payload.variables.sort[ 0 ].field === 'publish_time' );
			const fromPage = call.payload.variables.pagination.fromPage;
			if ( isNewest && fromPage === 0 ) {
				return searchResponse( newestAnimals.slice( 0, 24 ), 30 );
			}
			if ( isNewest ) {
				return graphQLError( 'Newest pagination is temporarily unavailable.' );
			}
			return searchResponse( defaultAnimals.slice( fromPage * 24, ( fromPage + 1 ) * 24 ), 30 );
		}
	} );
	const calls = graphCalls( result );
	assert.equal( calls.length, 4 );
	assertNewestRequest( calls[ 0 ] );
	assertNewestRequest( calls[ 1 ] );
	assertDefaultRequest( calls[ 2 ] );
	assertDefaultRequest( calls[ 3 ] );
	// The default-ordered restart renders, but must NOT be cached under the
	// newest key (locally or in the shared server cache), or it would be served
	// as "newest" for the full cache lifetime after a transient failure.
	assert.match( result.grid.innerHTML, /Default restart 01/ );
	assert.doesNotMatch( result.grid.innerHTML, /Newest page/, 'partial newest results survived the fallback restart' );
	const cacheEntries = result.storage.keys().filter( function ( key ) {
		return key.indexOf( 'pmcache:v2:' ) === 0;
	} );
	assert.equal( cacheEntries.length, 0, 'fallback results were cached under the newest key' );
	assert.equal( result.calls.filter( function ( call ) {
		return call.method === 'POST' && call.url.indexOf( 'purrfect-match/v1/pets' ) !== -1;
	} ).length, 0, 'fallback results were written to the shared server cache' );
	assert.equal( result.errors.length, 0 );
}

function actionTarget( action ) {
	const target = element();
	target.setAttribute( 'data-pm-action', action );
	target.closest = function ( selector ) {
		return selector === '[data-pm-action]' ? target : null;
	};
	return target;
}

function testStoryKeyboardBehavior( result ) {
	const cardElement = element();
	const opener = element();
	const story = element();
	const close = element();
	const openButton = element();
	openButton.setAttribute( 'data-pm-flip', 'open' );
	let prevented = false;

	cardElement.querySelector = function ( selector ) {
		if ( selector === '[data-pm-flip="open"]' ) { return opener; }
		if ( selector === '[data-pm-story]' ) { return story; }
		if ( selector === '.pm-flip-close' ) { return close; }
		return null;
	};
	openButton.closest = function ( selector ) {
		if ( selector === '[data-pm-flip]' ) { return openButton; }
		if ( selector === '.pm-card' ) { return cardElement; }
		return null;
	};

	result.grid.dispatch( 'click', {
		preventDefault: function () { prevented = true; },
		target: openButton
	} );
	assert.equal( prevented, true, 'story control did not prevent its delegated default action' );
	assert.equal( cardElement.classList.contains( 'is-flipped' ), true, 'story did not open' );
	assert.equal( opener.getAttribute( 'aria-expanded' ), 'true', 'story opener state was not announced' );
	assert.equal( story.getAttribute( 'aria-hidden' ), 'false', 'story region stayed hidden' );
	assert.equal( close.focused, true, 'opening a story did not move focus to its close control' );
	result.grid.dispatch( 'click', { preventDefault: function () {}, target: openButton } );
	assert.equal( cardElement.classList.contains( 'is-flipped' ), true, 'a repeated open activation toggled the story closed' );

	const escapeTarget = {
		closest: function ( selector ) {
			return selector === '.pm-card.is-flipped' ? cardElement : null;
		}
	};
	result.grid.dispatch( 'keydown', { key: 'Escape', target: escapeTarget } );
	assert.equal( cardElement.classList.contains( 'is-flipped' ), false, 'Escape did not close the story' );
	assert.equal( opener.getAttribute( 'aria-expanded' ), 'false', 'Escape did not reset story opener state' );
	assert.equal( story.getAttribute( 'aria-hidden' ), 'true', 'Escape did not hide the story region' );
	assert.equal( opener.focused, true, 'Escape did not restore focus to the story opener' );
}

function assertMotionAndFocusCssContracts() {
	const reduced = cssSource.match( /@media\s*\(prefers-reduced-motion:\s*reduce\)\s*\{([\s\S]*?)\n\}/ );
	assert.ok( reduced, 'reduced-motion media query is missing' );
	assert.match( reduced[ 1 ], /\.pm-wrap \*/, 'reduced-motion rules are not scoped to the widget' );
	assert.match( reduced[ 1 ], /animation-duration:\s*\.001ms\s*!important/, 'reduced motion does not neutralize animations' );
	assert.match( reduced[ 1 ], /animation-iteration-count:\s*1\s*!important/, 'reduced motion does not cap animation iterations' );
	assert.match( reduced[ 1 ], /transition-duration:\s*\.001ms\s*!important/, 'reduced motion does not neutralize transitions' );
	// Opening must not transition visibility from hidden, or the close button
	// is still hidden when the script focuses it and focus falls to <body>.
	assert.match( cssSource, /\.pm-card\.is-flipped \.pm-card-back\s*\{[^}]*transition:[^};]*visibility 0s/, 'open story panel must become visible immediately so focus can move into it' );
	assert.match( cssSource, /\.pm-wrap :is\(a, button, select\):focus-visible\s*\{[\s\S]*?outline:\s*2px solid var\(--pm-focus\)\s*!important/, 'keyboard focus outline contract changed' );
}

async function testExistingUiBehaviorContracts() {
	const loaded = animals( 'Legacy', 2 );
	loaded[ 1 ].physical.breed.primary = 'Siamese';
	loaded[ 0 ].description = 'Line one.\r\n\r\n\r\n   Line   two.';
	const result = await runWidget( {
		adoptionFormUrl: 'https://rescue.example.org/adopt/apply/?source=widget',
		limit: 4,
		seo: true,
		showBios: true,
		respond: function () { return searchResponse( loaded ); }
	} );

	assert.equal( result.initial.busy, 'true', 'loading did not mark the results busy' );
	assert.equal( result.initial.role, 'list', 'loading skeletons lost list semantics' );
	assert.equal( ( result.initial.gridHtml.match( /class="pm-skel"/g ) || [] ).length, 4, 'loading did not render the configured four skeletons' );
	assert.equal( ( result.initial.gridHtml.match( /role="listitem"/g ) || [] ).length, 4, 'loading skeletons lost listitem semantics' );
	assert.match( result.initial.countHtml, /pm-loading/, 'loading status was not rendered' );
	assert.match( result.grid.innerHTML, /Legacy 01/ );
	assert.match( result.grid.innerHTML, /data-pm-flip="open"[^>]*aria-expanded="false"/, 'story opener markup changed' );
	assert.match( result.grid.innerHTML, /data-pm-story role="region"[^>]*aria-hidden="true"/, 'story region semantics changed' );
	assert.match(
		result.grid.innerHTML,
		/href="https:\/\/rescue\.example\.org\/adopt\/apply\/\?source=widget&amp;pet=Legacy%2001&amp;pet_id=legacy-01"[^>]*target="_blank"[^>]*rel="noopener noreferrer"/,
		'adoption application link no longer carries the pet name/id safely'
	);
	assert.match( result.grid.innerHTML, /class="pm-cta-view"[^>]*target="_blank"[^>]*rel="noopener noreferrer"/, 'Petfinder profile link safety contract changed' );
	assert.match( result.grid.innerHTML, /class="pm-media-link"[^>]*tabindex="-1" aria-hidden="true"/, 'redundant photo link is back in the tab order' );
	assert.match( result.grid.innerHTML, /<h4 class="pm-name"[^>]*><a class="pm-name-link"[^>]*>Legacy 01<span class="pm-sr-only"> \(opens in a new tab\)<\/span><\/a><\/h4>/, 'name link lost its heading level or new-tab hint' );
	assert.match( result.grid.innerHTML, /pm-back-story" tabindex="0">Line one\.\n\nLine two\.</, 'story paragraph breaks were not preserved' );

	const schema = result.root.children.find( function ( child ) { return child.className === 'pm-schema'; } );
	assert.ok( schema, 'schema output was not injected' );
	assert.equal( schema.type, 'application/ld+json' );
	const schemaData = JSON.parse( schema.textContent );
	assert.equal( schemaData[ '@context' ], 'https://schema.org' );
	assert.equal( schemaData[ '@type' ], 'ItemList' );
	assert.deepEqual(
		schemaData.itemListElement.map( function ( item ) { return [ item.position, item.name ]; } ),
		[ [ 1, 'Legacy 01' ], [ 2, 'Legacy 02' ] ],
		'schema list no longer reflects the complete loaded order'
	);

	assert.deepEqual(
		result.controls.breed.options.map( function ( option ) { return option.value; } ),
		[ 'all', 'Domestic Short Hair', 'Siamese' ],
		'filter options were not hydrated from the complete loaded result'
	);
	result.controls.breed.value = 'Siamese';
	result.controls.breed.dispatch( 'change', { target: result.controls.breed } );
	assert.doesNotMatch( result.grid.innerHTML, /Legacy 01/, 'breed filter retained a nonmatching pet' );
	assert.match( result.grid.innerHTML, /Legacy 02/, 'breed filter removed its matching pet' );
	assert.match( result.chips.innerHTML, /Breed: Siamese/, 'active filter chip was not rendered' );
	assert.match( result.count.innerHTML, /Showing 1 of 1/, 'filtered result count changed' );

	const clear = actionTarget( 'clear' );
	result.root.dispatch( 'click', { target: clear } );
	assert.match( result.grid.innerHTML, /Legacy 01/ );
	assert.match( result.grid.innerHTML, /Legacy 02/ );
	assert.equal( result.controls.breed.value, 'all', 'clear did not reset the breed select' );
	assert.equal( result.controls.breed.focused, true, 'clear dropped focus instead of moving it to the first filter' );
	testStoryKeyboardBehavior( result );

	const emptyResult = await runWidget( {
		respond: function () { return searchResponse( [] ); }
	} );
	assert.equal( emptyResult.grid.getAttribute( 'role' ), 'region' );
	assert.match( emptyResult.grid.innerHTML, /No adoptable pets right now/, 'empty state copy changed' );
	assert.equal( emptyResult.status.textContent, 'No adoptable pets right now', 'empty state was not announced' );

	let attempts = 0;
	const retryResult = await runWidget( {
		adoptapetUrl: 'https://www.adoptapet.com/shelter/example',
		petfinderMemberUrl: 'https://www.petfinder.com/member/us/fl/example/',
		respond: function () {
			attempts += 1;
			return attempts === 1 ? graphQLError( 'Temporary upstream failure.' ) : searchResponse( animals( 'Retry', 1 ) );
		}
	} );
	assert.match( retryResult.grid.innerHTML, /live listings are taking a cat nap/, 'fallback error state changed' );
	assert.match( retryResult.grid.innerHTML, /View on Adopt-a-Pet/ );
	assert.match( retryResult.grid.innerHTML, /View on Petfinder/ );
	assert.match( retryResult.grid.innerHTML, /data-pm-action="retry"/, 'retry control is missing' );
	assert.equal( retryResult.errors.length, 1, 'the upstream error was not recorded exactly once' );
	retryResult.root.dispatch( 'click', { target: actionTarget( 'retry' ) } );
	await waitFor(
		function () { return /Retry 01/.test( retryResult.grid.innerHTML ) && retryResult.grid.getAttribute( 'aria-busy' ) === 'false'; },
		'retry did not recover to a populated listing'
	);
	assert.equal( attempts, 2, 'retry did not issue exactly one new search' );
	assert.match( retryResult.grid.innerHTML, /Retry 01/, 'retry result did not render' );

	assertMotionAndFocusCssContracts();

	const extras = await runWidget( {
		adoptionFormUrl: 'https://rescue.example.org/apply/#form',
		strings: { breedMix: '{breed} (mixed)' },
		respond: function () {
			const list = animals( 'Extra', 1 );
			list[ 0 ].physical.breed.mixed = true;
			return searchResponse( list );
		}
	} );
	assert.match( extras.grid.innerHTML, /href="https:\/\/rescue\.example\.org\/apply\/\?pet=Extra%2001&amp;pet_id=extra-01#form"/, 'adoption link put pet parameters inside the URL fragment' );
	assert.match( extras.grid.innerHTML, /Domestic Short Hair \(mixed\)/, 'mixed-breed label is not translatable' );
}

async function testDedupeAcrossPages() {
	const list = animals( 'Dedupe', 29 );
	const result = await runWidget( {
		limit: 0,
		respond: function ( call ) {
			const fromPage = call.payload.variables.pagination.fromPage;
			// Page 1 repeats the last pet of page 0 (a listing shifted pages).
			return fromPage === 0 ? searchResponse( list.slice( 0, 24 ), 30 ) : searchResponse( list.slice( 23 ), 30 );
		}
	} );
	const ids = cachedCats( result ).map( function ( cat ) { return cat.id; } );
	assert.equal( ids.length, 29, 'duplicate pets across pages were not removed' );
	assert.equal( new Set( ids ).size, 29 );
}

async function testPartialOrganizationNotCached() {
	const result = await runWidget( {
		organization: [ organizationId, 'FL9999' ],
		serverCache: true,
		canWrite: true,
		orgRespond: function () { return response( { errors: [ { message: 'upstream timeout' } ] }, 503 ); },
		respond: function () { return searchResponse( animals( 'Partial', 2 ) ); }
	} );
	assert.match( result.grid.innerHTML, /Partial 01/, 'resolved organization pets were not shown' );
	assert.equal( result.storage.keys().filter( function ( key ) {
		return key.indexOf( 'pmcache:v2:' ) === 0;
	} ).length, 0, 'a partial organization set was cached locally' );
	assert.equal( result.calls.filter( function ( call ) {
		return call.method === 'POST' && call.url === restUrl;
	} ).length, 0, 'a partial organization set was written to the shared cache' );
}

async function testStaleVisitorCachePruned() {
	const storage = new MemoryStorage();
	storage.setItem( 'pmcache:v1:legacy', JSON.stringify( { t: Date.now(), cats: [] } ) );
	storage.setItem( 'pmcache:v2:expired', JSON.stringify( { t: 1, cats: [] } ) );
	storage.setItem( 'pmcache:v2:fresh-other', JSON.stringify( { t: Date.now(), cats: [] } ) );
	storage.setItem( 'theme-setting', 'keep me' );
	const result = await runWidget( {
		storage: storage,
		respond: function () { return searchResponse( animals( 'Prune', 1 ) ); }
	} );
	assert.equal( storage.getItem( 'pmcache:v1:legacy' ), null, 'older-format cache entry was not pruned' );
	assert.equal( storage.getItem( 'pmcache:v2:expired' ), null, 'expired cache entry was not pruned' );
	assert.notEqual( storage.getItem( 'pmcache:v2:fresh-other' ), null, 'a fresh cache entry for another widget was pruned' );
	assert.equal( storage.getItem( 'theme-setting' ), 'keep me', 'pruning touched a key it does not own' );
	assert.match( result.grid.innerHTML, /Prune 01/ );
}

/* ---- Shortlist (Applications ticket 02) ---------------------------------- */

const SHORTLIST_KEY = 'pmshortlist:v1';
const APPS = { adoptionFormMode: 'link', shortlistCap: 2, pausedMessage: 'Paused until March.' };

function selectBox( id, checked ) {
	const box = element();
	box.checked = checked;
	box.setAttribute( 'data-pm-select', id );
	box.closest = function ( selector ) { return selector === '[data-pm-select]' ? box : null; };
	return box;
}

function shortlistIn( storage ) {
	const raw = storage.getItem( SHORTLIST_KEY );
	return raw ? JSON.parse( raw ).pets : [];
}

async function testShortlistOffByDefault() {
	const result = await runWidget( { respond: function () { return searchResponse( animals( 'Plain', 2 ) ); } } );
	assert.doesNotMatch( result.grid.innerHTML, /data-pm-select/, 'without the Applications module, Cards must not offer Select' );
	assert.equal( result.storage.getItem( SHORTLIST_KEY ), null, 'without the Applications module, nothing may be stored' );
}

async function testShortlistSelectCapAndStrip() {
	const result = await runWidget( {
		applications: APPS,
		adoptionFormUrl: 'https://rescue.example.org/apply/',
		respond: function () { return searchResponse( animals( 'Pick', 3 ) ); }
	} );
	assert.match( result.grid.innerHTML, /<input type="checkbox" data-pm-select="pick-01"[^>]*>[\s\S]*?Select[\s\S]*?Pick 01/, 'each Card must offer Select with the Pet\'s name' );
	assert.match( result.shortlist.innerHTML, /Select up to 2 pets to apply for together/, 'an empty strip must say how many Pets one Application takes' );

	result.root.dispatch( 'change', { target: selectBox( 'pick-01', true ) } );
	result.root.dispatch( 'change', { target: selectBox( 'pick-02', true ) } );
	assert.deepEqual( shortlistIn( result.storage ).map( function ( p ) { return p.id; } ), [ 'pick-01', 'pick-02' ] );
	assert.match( result.shortlist.innerHTML, /Selected: Pick 01, Pick 02/, 'the strip must name the selected Pets' );
	assert.match( result.shortlist.innerHTML, /href="https:\/\/rescue\.example\.org\/apply\/"[^>]*>Apply \(2\)</, 'the strip must offer Apply with the count' );
	assert.match( result.shortlist.innerHTML, /<a [^>]*target="_blank" rel="noopener noreferrer"[^>]*>Apply \(2\)<span class="pm-sr-only"> \(opens in a new tab\)<\/span><\/a>/, 'Apply must open like the Card\'s Apply to adopt, and say so' );
	assert.match( result.status.textContent, /Pick 02 selected \(2 of 2\)/, 'selecting must be announced with the count' );

	const stored = shortlistIn( result.storage )[ 0 ];
	assert.deepEqual( Object.keys( stored ).sort(), [ 'age', 'breed', 'id', 'list', 'name', 'org', 'photo', 't' ], 'a snapshot must hold only public Pet fields, the listing it came from and its time' );
	assert.equal( stored.list, 'cat|adoptable', 'the listing is its Animal type and status' );

	result.root.dispatch( 'change', { target: selectBox( 'pick-03', true ) } );
	assert.equal( shortlistIn( result.storage ).length, 2, 'the cap must hold' );
	assert.match( result.status.textContent, /You can select up to 2 pets\. Unselect one to add Pick 03\./, 'a full Shortlist must explain itself' );
	assert.match( result.shortlist.innerHTML, /<p class="pm-shortlist-notice">You can select up to 2 pets\. Unselect one to add Pick 03\.<\/p>/, 'a full Shortlist must explain itself on screen too' );

	result.root.dispatch( 'change', { target: selectBox( 'pick-01', false ) } );
	assert.deepEqual( shortlistIn( result.storage ).map( function ( p ) { return p.id; } ), [ 'pick-02' ] );
	assert.match( result.status.textContent, /Pick 01 unselected \(1 of 2\)/ );
	assert.doesNotMatch( result.shortlist.innerHTML, /pm-shortlist-notice/, 'a change the visitor made must clear the last notice' );

	result.root.dispatch( 'click', { target: actionTarget( 'shortlist-clear' ) } );
	assert.equal( shortlistIn( result.storage ).length, 0, 'Clear must empty the Shortlist' );
}

async function testShortlistPersistsPrunesAndExpires() {
	const storage = new MemoryStorage();
	const now = Date.now();
	const day = 24 * 60 * 60 * 1000;
	const org = organizationId;
	storage.setItem( SHORTLIST_KEY, JSON.stringify( { v: 1, pets: [
		{ id: 'keep-01', name: 'Keep 01', photo: '', breed: '', age: '', org: org, list: 'cat|adoptable', t: now - day },
		{ id: 'gone-01', name: 'Gone 01', photo: '', breed: '', age: '', org: org, list: 'cat|adoptable', t: now - day },
		{ id: 'old-01', name: 'Old 01', photo: '', breed: '', age: '', org: org, list: 'cat|adoptable', t: now - 31 * day },
		{ id: 'elsewhere', name: 'Elsewhere', photo: '', breed: '', age: '', org: 'another-org', list: 'cat|adoptable', t: now - day }
	] } ) );
	const seeded = storage.getItem( SHORTLIST_KEY );
	// A teaser (limit) shows only part of the Organization: it must not prune.
	await runWidget( {
		storage: storage,
		applications: APPS,
		limit: 4,
		respond: function () { return searchResponse( [ animal( 'keep-01', 'Keep 01' ) ] ); }
	} );
	assert.deepEqual( shortlistIn( storage ).map( function ( p ) { return p.id; } ).sort(), [ 'elsewhere', 'gone-01', 'keep-01' ], 'a teaser must not drop Pets it simply isn\'t showing (only the expired entry goes)' );
	storage.setItem( SHORTLIST_KEY, seeded );
	const result = await runWidget( {
		storage: storage,
		applications: APPS,
		limit: 0,
		respond: function () { return searchResponse( [ animal( 'keep-01', 'Keep 01' ), animal( 'new-01', 'New 01' ) ] ); }
	} );
	assert.deepEqual( shortlistIn( storage ).map( function ( p ) { return p.id; } ).sort(), [ 'elsewhere', 'keep-01' ], 'missing Pets of this Organization and expired entries must be dropped; other Organizations\' kept' );
	assert.match( result.status.textContent, /Gone 01 is no longer available/, 'a dropped Pet must get a neutral notice' );
	assert.match( result.shortlist.innerHTML, /<p class="pm-shortlist-notice">Gone 01 is no longer available<\/p>/, 'the notice must show on screen too' );
	assert.doesNotMatch( result.status.textContent, /found a home|adopted/i, 'the notice must never guess why a Pet is gone' );
	assert.match( result.grid.innerHTML, /data-pm-select="keep-01" checked/, 'a stored selection must show as selected' );
}

async function testShortlistPausedStrip() {
	const result = await runWidget( {
		applications: { adoptionFormMode: 'off', shortlistCap: 3, pausedMessage: 'Paused until March.' },
		respond: function () { return searchResponse( animals( 'Wait', 1 ) ); }
	} );
	result.root.dispatch( 'change', { target: selectBox( 'wait-01', true ) } );
	assert.match( result.shortlist.innerHTML, /Selected: Wait 01/, 'a paused Adoption form still lets visitors keep a Shortlist' );
	assert.doesNotMatch( result.shortlist.innerHTML, /Paused until March\./, 'the paused note above the grid says it once; the strip must not repeat it' );
	assert.doesNotMatch( result.shortlist.innerHTML, />Apply/, 'a paused Adoption form must not offer Apply' );
}

function seedShortlist( storage, pets ) {
	storage.setItem( SHORTLIST_KEY, JSON.stringify( { v: 1, pets: pets.map( function ( p ) {
		return { id: p[ 0 ], name: p[ 1 ], photo: '', breed: '', age: '', org: organizationId, list: 'cat|adoptable', t: p[ 2 ] || Date.now() };
	} ) } ) );
}

async function testShortlistPruneOnlyFromFreshListings() {
	// Several Pets gone at once: one sentence a translator can pluralize.
	let storage = new MemoryStorage();
	seedShortlist( storage, [ [ 'a-01', 'Ann' ], [ 'b-01', 'Bo' ], [ 'k-01', 'Kit' ] ] );
	let result = await runWidget( { storage: storage, applications: APPS, limit: 0, respond: function () { return searchResponse( [ animal( 'k-01', 'Kit' ) ] ); } } );
	assert.match( result.shortlist.innerHTML, /Ann, Bo are no longer available/, 'several dropped Pets must use the plural notice' );

	// The last adoptable Pet gone: an empty complete listing still prunes.
	storage = new MemoryStorage();
	seedShortlist( storage, [ [ 'a-01', 'Ann' ] ] );
	result = await runWidget( { storage: storage, applications: APPS, limit: 0, respond: function () { return searchResponse( [] ); } } );
	assert.equal( shortlistIn( storage ).length, 0, 'an empty complete listing must drop this Organization\'s Pets' );
	assert.match( result.shortlist.innerHTML, /Ann is no longer available/, 'the empty listing must still explain the drop' );

	// A cached listing may be older than the selection: it must not prune.
	storage = new MemoryStorage();
	await runWidget( { storage: storage, applications: APPS, limit: 0, respond: function () { return searchResponse( [ animal( 'k-01', 'Kit' ) ] ); } } );
	seedShortlist( storage, [ [ 'k-01', 'Kit' ], [ 'n-01', 'Newer' ] ] );
	result = await runWidget( { storage: storage, applications: APPS, limit: 0, respond: function () { throw new Error( 'a cached listing must not refetch' ); } } );
	assert.deepEqual( shortlistIn( storage ).map( function ( p ) { return p.id; } ), [ 'k-01', 'n-01' ], 'a Pet missing only from a cached listing must be kept' );

	// Expired entries never show, even when the listing fails to load.
	storage = new MemoryStorage();
	seedShortlist( storage, [ [ 'o-01', 'Old', Date.now() - 31 * 24 * 60 * 60 * 1000 ], [ 'f-01', 'Fresh' ] ] );
	result = await runWidget( { storage: storage, applications: APPS, limit: 0, respond: function () { return graphQLError( 'Upstream failure.' ); } } );
	assert.match( result.shortlist.innerHTML, /Selected: Fresh</, 'only unexpired Pets may show' );
}

// A listing may say a Pet is gone only when it would have shown that Pet.
async function testShortlistKeptByListingsThatCantTell() {
	const now = Date.now();
	const hour = 60 * 60 * 1000;
	function store( key, pets ) {
		const storage = new MemoryStorage();
		storage.setItem( key, JSON.stringify( { v: 1, pets: pets.map( function ( p ) {
			return Object.assign( { id: 'rex', name: 'Rex', photo: '', breed: '', age: '', org: organizationId, list: 'cat|adoptable', t: now - hour }, p );
		} ) } ) );
		return storage;
	}
	async function kept( label, storage, key, options ) {
		const result = await runWidget( Object.assign( { storage: storage, applications: APPS, limit: 0, respond: function () { return searchResponse( animals( 'Other', 2 ) ); } }, options ) );
		const names = JSON.parse( storage.getItem( key ) ).pets.map( function ( p ) { return p.name; } );
		assert.deepEqual( names, [ 'Rex' ], label + ': the pick must stay' );
		assert.doesNotMatch( result.shortlist.innerHTML + result.status.textContent, /no longer available/, label + ': and nobody is told it is gone' );
		return result;
	}

	const strip = await kept( 'a dog picked elsewhere, on the cats page', store( SHORTLIST_KEY, [ { list: 'dog|adoptable' } ] ), SHORTLIST_KEY, {} );
	assert.match( strip.shortlist.innerHTML, /Selected: Rex</, 'it still shows as selected' );
	await kept( 'a Pet picked from a list of found Pets', store( SHORTLIST_KEY, [ { list: 'cat|found' } ] ), SHORTLIST_KEY, {} );
	await kept( 'a pick stored before listings were recorded', store( SHORTLIST_KEY, [ { list: undefined } ] ), SHORTLIST_KEY, {} );
	const both = [ organizationId, 'FL9999' ];
	await kept( 'a set of organizations with one lookup failed', store( SHORTLIST_KEY, [ { org: both.slice().sort().join( ',' ) } ] ), SHORTLIST_KEY, {
		organization: both,
		orgRespond: function () { return response( { errors: [ { message: 'upstream timeout' } ] }, 503 ); }
	} );
	await kept( 'a listing that came back short', store( SHORTLIST_KEY, [ {} ] ), SHORTLIST_KEY, {
		respond: function ( request ) { return searchResponse( request.payload.variables.pagination.fromPage ? [] : animals( 'Other', 24 ), 30 ); }
	} );
	await kept( 'an organization past the 1,000-Pet ceiling', store( SHORTLIST_KEY, [ {} ] ), SHORTLIST_KEY, {
		respond: function ( request ) {
			const page = request.payload.variables.pagination.fromPage;
			return searchResponse( animals( 'P' + page + '-', 24 ), 1200 );
		}
	} );

	const found = await runWidget( { applications: APPS, limit: 0, extra: { type: 'dog', status: 'found' }, respond: function () { return searchResponse( animals( 'Pick', 1 ) ); } } );
	found.root.dispatch( 'change', { target: selectBox( 'pick-01', true ) } );
	assert.equal( shortlistIn( found.storage )[ 0 ].list, 'dog|found', 'a pick records the listing it was made from' );

	// Pawlytics: the server prints the Pets.
	const PL = SHORTLIST_KEY + ':pawlytics';
	const printed = function ( at ) { return Object.assign( {}, APPS, { listedAt: Math.floor( at / 1000 ) } ); };
	const org = { org: '' };
	await kept( 'a Featured strip', store( PL, [ org ] ), PL, { pets: PAWLYTICS_PETS, featured: 'newest', applications: printed( now ) } );
	await kept( 'a cached page printed before the pick', store( PL, [ org ] ), PL, { pets: PAWLYTICS_PETS, applications: printed( now - 2 * hour ) } );

	// And a full, newer listing without the Pet still says so.
	let storage = store( PL, [ org ] );
	let result = await runWidget( { storage: storage, limit: 0, pets: PAWLYTICS_PETS, applications: printed( now ), respond: function () {} } );
	assert.match( result.shortlist.innerHTML, /Rex is no longer available/, 'a Pawlytics page printed since the pick drops a Pet it no longer lists' );
	assert.equal( JSON.parse( storage.getItem( PL ) ).pets.length, 0 );
	storage = store( SHORTLIST_KEY, [ { list: 'dog|adoptable', name: 'Rex' }, { id: 'tom', name: 'Tom' } ] );
	result = await runWidget( { storage: storage, limit: 0, applications: APPS, respond: function () { return searchResponse( animals( 'Other', 2 ) ); } } );
	assert.match( result.shortlist.innerHTML, /Tom is no longer available/, 'a cat gone from the cats listing is dropped' );
	assert.match( result.shortlist.innerHTML, /Selected: Rex</, 'while the dog beside it stays' );
}

/* ---- Built-in application (Applications ticket 04) ---------------------- */

const APPLY_URL = 'https://site.example.test/wp-json/purrfect-match/v1/applications';
const TOKEN_URL = APPLY_URL + '/token';
const QUESTIONS = {
	about: { title: 'About you', questions: [
		{ key: 'first_name', label: 'First name', kind: 'text', required: true, max: 100, options: [], help: '', autocomplete: 'given-name' },
		{ key: 'email', label: 'Email', kind: 'email', required: true, max: 200, options: [], help: '' },
		{ key: 'notes', label: 'Anything else?', kind: 'textarea', required: false, max: 1000, options: [], help: 'Optional <b>help</b>' }
	] },
	home: { title: 'Home', questions: [
		{ key: 'home_type', label: 'Type of home', kind: 'select', required: true, max: 200, options: { house: 'House', apartment: 'Apartment' }, help: '' }
	] },
	review: { title: 'Review', questions: [
		{ key: 'agreement', label: 'I confirm these answers are true.', kind: 'checkbox', required: true, max: 1, options: [], help: '' }
	] }
};
const BUILTIN = { adoptionFormMode: 'builtin', shortlistCap: 2, pausedMessage: 'Paused.', applyUrl: APPLY_URL, tokenUrl: TOKEN_URL, questions: QUESTIONS };

function field( key, value, checked ) {
	const input = element();
	input.setAttribute( 'data-pm-q', key );
	input.value = value;
	input.checked = !! checked;
	input.closest = function ( selector ) { return selector === '[data-pm-q]' ? input : null; };
	return input;
}

function petAction( action, id ) {
	const target = actionTarget( action );
	target.setAttribute( 'data-pm-id', id );
	return target;
}

function settle() {
	return new Promise( function ( resolve ) { setTimeout( resolve, 0 ); } );
}

async function openBuiltin( applyRespond ) {
	const result = await runWidget( {
		applications: BUILTIN,
		limit: 0,
		applyRespond: applyRespond,
		respond: function () { return searchResponse( animals( 'Pick', 3 ) ); }
	} );
	result.root.dispatch( 'change', { target: selectBox( 'pick-01', true ) } );
	result.root.dispatch( 'change', { target: selectBox( 'pick-02', true ) } );
	return result;
}

async function testBuiltinApplication() {
	const posts = [];
	const result = await openBuiltin( function ( request ) {
		if ( request.url === TOKEN_URL ) {
			assert.equal( request.method, 'POST', 'the token is fetched in a way caches don\'t keep' );
			return response( { token: '1700000000.abc' } );
		}
		posts.push( request );
		return response( { ok: true, pets: [ 'Pick 01' ] } );
	} );

	assert.match( result.shortlist.innerHTML, /<a class="pm-btn pm-btn-brand" href="#apply" data-pm-action="apply-open">Apply \(2\)<\/a>/, 'Built-in Apply must open the form in place' );
	assert.equal( result.apply.hidden, true, 'the form must start hidden' );
	assert.match( result.grid.innerHTML, /<button type="button" class="pm-cta pm-cta-adopt" data-pm-action="apply-pet" data-pm-id="pick-01">/, 'a Card\'s Apply to adopt opens the built-in form' );

	result.root.dispatch( 'click', { target: actionTarget( 'apply-open' ) } );
	await settle();
	assert.equal( result.grid.hidden, true, 'the form replaces the grid' );
	assert.equal( result.shortlist.hidden, true, 'the form replaces the strip' );
	assert.equal( result.controlsSection.hidden, true, 'the form replaces the filters' );
	assert.equal( result.apply.hidden, false, 'the form must show' );
	assert.ok( result.calls.some( function ( c ) { return c.url === TOKEN_URL; } ), 'opening the form must fetch a fresh token' );
	assert.match( result.apply.innerHTML, /Step 1 of 4/, 'the form must say where the visitor is' );
	assert.match( result.apply.innerHTML, /Pick 01[\s\S]*data-pm-action="apply-remove" data-pm-id="pick-01"[\s\S]*Pick 02/, 'the Pets step lists the Shortlist with Remove' );
	assert.match( result.apply.innerHTML, /name="website"[^>]*tabindex="-1"[^>]*autocomplete="off"/, 'the honeypot must be there, out of the tab order' );

	result.root.dispatch( 'click', { target: petAction( 'apply-remove', 'pick-02' ) } );
	assert.doesNotMatch( result.apply.innerHTML, /Pick 02/, 'Remove takes a Pet off the application' );
	assert.deepEqual( shortlistIn( result.storage ).map( function ( p ) { return p.id; } ), [ 'pick-01' ], 'and off the Shortlist' );

	result.root.dispatch( 'click', { target: actionTarget( 'apply-next' ) } );
	assert.match( result.apply.innerHTML, /Step 2 of 4[\s\S]*About you/ );
	assert.match( result.apply.innerHTML, /<label[^>]*for="([^"]+)"[^>]*>First name[\s\S]*?<input[^>]*id="\1"[^>]*data-pm-q="first_name"[^>]*required/, 'each question has a label tied to its input' );
	assert.match( result.apply.innerHTML, /Optional &lt;b&gt;help&lt;\/b&gt;/, 'help text must be escaped' );
	assert.match( result.apply.innerHTML, /data-pm-q="first_name"[^>]*autocomplete="given-name"/, 'the question set\'s autocomplete hint reaches the input' );
	assert.match( result.apply.innerHTML, /^<form class="pm-apply-form" novalidate aria-labelledby="[^"]+">/, 'the steps are a real form, named by its step title' );

	result.root.dispatch( 'click', { target: actionTarget( 'apply-next' ) } );
	assert.match( result.apply.innerHTML, /Step 2 of 4/, 'missing answers keep the visitor on the step' );
	assert.match( result.apply.innerHTML, /data-pm-q="first_name"[^>]*aria-invalid="true"[^>]*aria-describedby="([^"]+)"[\s\S]*id="\1"[^>]*>Please answer this question\./, 'each missing answer gets an inline error tied to its input' );
	assert.match( result.status.textContent, /Please check the highlighted answers/, 'errors are announced' );

	result.root.dispatch( 'input', { target: field( 'first_name', 'Sam <3' ) } );
	result.root.dispatch( 'input', { target: field( 'email', 'not-an-email' ) } );
	result.root.dispatch( 'click', { target: actionTarget( 'apply-next' ) } );
	assert.match( result.apply.innerHTML, /data-pm-q="email"[^>]*aria-invalid="true"/, 'a malformed email is caught before sending' );
	result.root.dispatch( 'input', { target: field( 'email', 'sam@example.test' ) } );
	result.root.dispatch( 'click', { target: actionTarget( 'apply-next' ) } );
	assert.match( result.apply.innerHTML, /Step 3 of 4[\s\S]*Home/ );
	assert.match( result.apply.innerHTML, /<option value="house">House<\/option>/ );

	result.root.dispatch( 'click', { target: actionTarget( 'apply-back' ) } );
	assert.match( result.apply.innerHTML, /data-pm-q="first_name"[^>]*value="Sam &lt;3"/, 'answers are kept when going back, and escaped' );
	result.root.dispatch( 'click', { target: actionTarget( 'apply-next' ) } );
	result.root.dispatch( 'change', { target: field( 'home_type', 'house' ) } );
	result.root.dispatch( 'click', { target: actionTarget( 'apply-next' ) } );
	assert.match( result.apply.innerHTML, /Step 4 of 4[\s\S]*Review/ );
	assert.match( result.apply.innerHTML, /Pick 01[\s\S]*Sam &lt;3[\s\S]*House/, 'Review shows the Pets and answers, with option labels' );

	result.root.dispatch( 'click', { target: actionTarget( 'apply-submit' ) } );
	assert.equal( posts.length, 0, 'the agreement is required before sending' );
	result.root.dispatch( 'change', { target: field( 'agreement', '1', true ) } );
	result.root.dispatch( 'click', { target: actionTarget( 'apply-submit' ) } );
	await settle();
	await settle();
	assert.equal( posts.length, 1, 'Submit must send once' );
	assert.equal( posts[ 0 ].method, 'POST' );
	assert.match( posts[ 0 ].payload.form, /^[a-f0-9]{32}$/, 'the form names itself, so a resend is not a second application' );
	delete posts[ 0 ].payload.form;
	assert.deepEqual( posts[ 0 ].payload, {
		type: 'adoption',
		token: '1700000000.abc',
		website: '',
		pets: [ { id: 'pick-01', name: 'Pick 01' } ],
		answers: { first_name: 'Sam <3', email: 'sam@example.test', notes: '', home_type: 'house', agreement: true }
	}, 'the submission carries the token, honeypot, Pets and answers only' );
	assert.match( result.apply.innerHTML, /Thank you[\s\S]*Pick 01/, 'a confirmation names the Pets' );
	assert.equal( shortlistIn( result.storage ).length, 0, 'a sent application clears the Shortlist' );

	result.root.dispatch( 'click', { target: actionTarget( 'apply-close' ) } );
	assert.equal( result.apply.hidden, true, 'closing returns to the grid' );
	assert.equal( result.grid.hidden, false );
	assert.equal( result.shortlist.hidden, false );
	assert.equal( result.controlsSection.hidden, false );
}

async function testBuiltinApplicationServerErrors() {
	let reply = null;
	const result = await openBuiltin( function ( request ) {
		return request.url === TOKEN_URL ? response( { token: 't.1' } ) : reply;
	} );
	result.root.dispatch( 'click', { target: actionTarget( 'apply-open' ) } );
	await settle();
	result.root.dispatch( 'click', { target: actionTarget( 'apply-next' ) } );
	result.root.dispatch( 'input', { target: field( 'first_name', 'Sam' ) } );
	result.root.dispatch( 'input', { target: field( 'email', 'sam@example.test' ) } );
	result.root.dispatch( 'click', { target: actionTarget( 'apply-next' ) } );
	result.root.dispatch( 'change', { target: field( 'home_type', 'house' ) } );
	result.root.dispatch( 'click', { target: actionTarget( 'apply-next' ) } );
	result.root.dispatch( 'change', { target: field( 'agreement', '1', true ) } );

	// A field the server refuses: back to its step, with its message.
	reply = response( { code: 'pm_invalid', message: 'Please check the highlighted answers.', errors: { email: 'Use a <real> address.' } }, 400 );
	result.root.dispatch( 'click', { target: actionTarget( 'apply-submit' ) } );
	await settle();
	await settle();
	assert.match( result.apply.innerHTML, /Step 2 of 4/, 'a refused answer takes the visitor to its step' );
	assert.match( result.apply.innerHTML, /data-pm-q="email"[^>]*aria-invalid="true"[\s\S]*Use a &lt;real&gt; address\./, 'the server\'s message shows on the field, escaped' );
	assert.equal( shortlistIn( result.storage ).length, 2, 'a refused application keeps the Shortlist' );

	// Nothing saved: friendly message, answers kept.
	result.root.dispatch( 'click', { target: actionTarget( 'apply-next' ) } );
	result.root.dispatch( 'click', { target: actionTarget( 'apply-next' ) } );
	reply = response( { code: 'pm_not_saved', message: 'Sorry, we couldn\'t save your application.', data: { status: 500 } }, 500 );
	result.root.dispatch( 'click', { target: actionTarget( 'apply-submit' ) } );
	await settle();
	await settle();
	assert.match( result.apply.innerHTML, /Step 4 of 4[\s\S]*role="alert" tabindex="-1"[^>]*>Sorry, we couldn&#39;t save your application\./, 'a failed save says so on the Review step, somewhere focus can land' );
	assert.match( result.apply.innerHTML, /Sam/, 'and keeps the answers' );

	// Network down: a generic message, still nothing lost.
	reply = Promise.reject( new Error( 'offline' ) );
	reply.catch( function () {} );
	result.root.dispatch( 'click', { target: actionTarget( 'apply-submit' ) } );
	await settle();
	await settle();
	assert.match( result.apply.innerHTML, /role="alert"[^>]*>We couldn&#39;t send your application\. Please check your connection and try again\./ );
	assert.equal( shortlistIn( result.storage ).length, 2 );
}

async function testBuiltinChoicesQuestion() {
	const posts = [];
	const questions = {
		when: { title: 'Availability', questions: [
			{ key: 'times', label: 'When are you free?', kind: 'choices', required: true, max: 0, options: { weekdays: 'Weekdays', evenings: 'Evenings & nights', weekends: 'Weekends' }, help: 'Tick any that apply.' },
			{ key: 'skills', label: 'Anything you can help with?', kind: 'choices', required: false, max: 0, options: { driving: 'Driving' }, help: '' }
		] },
		review: { title: 'Review', questions: [
			{ key: 'agreement', label: 'I confirm these answers are true.', kind: 'checkbox', required: true, max: 1, options: [], help: '' }
		] }
	};
	const result = await runWidget( {
		applications: Object.assign( {}, BUILTIN, { questions: questions } ),
		strings: { applyChooseOne: 'Tick at least one, please.' },
		limit: 0,
		applyRespond: function ( request ) {
			if ( request.url === TOKEN_URL ) {
				return response( { token: 't.1' } );
			}
			posts.push( request );
			return response( { ok: true, pets: [ 'Pick 01' ] } );
		},
		respond: function () { return searchResponse( animals( 'Pick', 2 ) ); }
	} );
	result.root.dispatch( 'change', { target: selectBox( 'pick-01', true ) } );
	result.root.dispatch( 'click', { target: actionTarget( 'apply-open' ) } );
	await settle();
	result.root.dispatch( 'click', { target: actionTarget( 'apply-next' ) } );
	const html = result.apply.innerHTML;
	assert.match( html, /<fieldset class="pm-apply-field pm-apply-choices" id="([^"]+)" aria-describedby="\1-help"><legend class="pm-apply-label">When are you free\?<\/legend>/, 'a choices question is a fieldset named by its legend, described by its help' );
	assert.equal( ( html.match( /<input type="checkbox"[^>]*data-pm-q="times"/g ) || [] ).length, 3, 'one checkbox per option' );
	assert.match( html, /<label class="pm-apply-check" for="([^"]+)"><input type="checkbox" id="\1" data-pm-q="times" value="evenings"> <span>Evenings &amp; nights<\/span><\/label>/, 'each checkbox has its own label, escaped' );

	result.root.dispatch( 'click', { target: actionTarget( 'apply-next' ) } );
	assert.match( result.apply.innerHTML, /<fieldset class="pm-apply-field pm-apply-choices" id="([^"]+)" aria-describedby="\1-err \1-help">[\s\S]*id="\1-err">Tick at least one, please\./, 'nothing ticked keeps the visitor on the step, with the error read with the group' );
	assert.equal( ( result.apply.innerHTML.match( /data-pm-q="times" value="[a-z]+" aria-invalid="true" aria-describedby="pm-apply-times-err">/g ) || [] ).length, 3, 'every box in the group is marked invalid and carries the error, so focus lands on the first and hears why' );
	assert.match( result.apply.innerHTML, /Step 2 of 3/ );

	result.root.dispatch( 'change', { target: field( 'times', 'weekends', true ) } );
	result.root.dispatch( 'change', { target: field( 'times', 'evenings', true ) } );
	result.root.dispatch( 'click', { target: actionTarget( 'apply-next' ) } );
	assert.match( result.apply.innerHTML, /Step 3 of 3[\s\S]*When are you free\?<\/dt><dd>Evenings &amp; nights, Weekends</, 'Review lists only the ticked labels, in the options\' order' );
	result.root.dispatch( 'click', { target: actionTarget( 'apply-back' ) } );
	assert.match( result.apply.innerHTML, /value="evenings" checked>[\s\S]*value="weekends" checked>/, 'going back keeps the ticks' );
	assert.doesNotMatch( result.apply.innerHTML, /value="weekdays" checked/, 'and leaves the rest unticked' );
	result.root.dispatch( 'change', { target: field( 'times', 'weekdays', true ) } );
	result.root.dispatch( 'change', { target: field( 'times', 'evenings', false ) } );
	result.root.dispatch( 'click', { target: actionTarget( 'apply-next' ) } );
	assert.match( result.apply.innerHTML, /When are you free\?<\/dt><dd>Weekdays, Weekends</, 'unticking takes an option off' );
	result.root.dispatch( 'change', { target: field( 'agreement', '1', true ) } );
	result.root.dispatch( 'click', { target: actionTarget( 'apply-submit' ) } );
	await settle();
	await settle();
	assert.equal( posts.length, 1 );
	assert.deepEqual( posts[ 0 ].payload.answers, { times: [ 'weekdays', 'weekends' ], skills: [], agreement: true }, 'the ticked option keys are sent as a list; an untouched group as an empty one' );
}

/* ---- Standalone form (Foster ticket 03) --------------------------------- */

const FORM_TOKEN_URL = TOKEN_URL + '?type=foster';

async function runForm( options ) {
	const storage = options.storage || new MemoryStorage();
	const config = Object.assign( { type: 'foster', applyUrl: APPLY_URL, tokenUrl: FORM_TOKEN_URL, questions: options.questions, strings: options.strings || {} }, options.config || {} );
	const dom = formDom( config );
	const root = dom.root;
	const apply = dom.apply;
	const status = dom.status;
	root.id = 'pm-7';
	const calls = [];
	const document = {
		readyState: 'complete',
		addEventListener: function () {},
		querySelectorAll: function ( selector ) { return selector === '.pm-wrap' ? [ root ] : []; }
	};
	const window = { localStorage: storage, location: { hash: '' }, addEventListener: function () {}, console: { error: function () {} } };
	window.window = window;
	function fetchStub( url, init ) {
		const request = { url: String( url ), method: ( init && init.method ) || 'GET', payload: init && init.body ? JSON.parse( init.body ) : null };
		calls.push( request );
		return Promise.resolve( options.respond( request ) );
	}
	vm.runInContext( runtimeSource, vm.createContext( { document: document, setTimeout: setTimeout, clearTimeout: clearTimeout, fetch: fetchStub, window: window } ), { filename: runtimePath } );
	await settle();
	return { root: root, apply: apply, status: status, calls: calls, storage: storage };
}

const FOSTER_QUESTIONS = {
	about: { title: 'About you', questions: [
		{ key: 'first_name', label: 'First name', kind: 'text', required: true, max: 100, options: [], help: '' }
	] },
	home: { title: 'Home', questions: [
		{ key: 'can_foster', label: 'Which fosters could you take?', kind: 'choices', required: true, max: 0, options: { adults: 'Healthy adults', kittens: 'Kittens' }, help: '' }
	] },
	review: { title: 'Review', questions: [
		{ key: 'agreement', label: 'I understand.', kind: 'checkbox', required: true, max: 1, options: [], help: '' }
	] }
};

async function testStandaloneFosterForm() {
	const storage = new MemoryStorage();
	seedShortlist( storage, [ [ 'pick-01', 'Pick 01' ] ] );
	const before = storage.getItem( SHORTLIST_KEY );
	const posts = [];
	const result = await runForm( {
		storage: storage,
		questions: FOSTER_QUESTIONS,
		strings: { applyReceivedNoPets: 'Got it, thanks.', applyKind: 'Foster application' },
		respond: function ( request ) {
			if ( request.url === FORM_TOKEN_URL ) {
				return response( { token: 'foster.t' } );
			}
			posts.push( request );
			return response( { ok: true, pets: [] } );
		}
	} );
	assert.equal( result.apply.hidden, false, 'a standalone form shows straight away, with no grid' );
	assert.equal( result.calls[ 0 ].url, FORM_TOKEN_URL, 'it fetches a Foster form token when it mounts' );
	assert.match( result.apply.innerHTML, /Step 1 of 3[\s\S]*About you/, 'a Foster form with no pet named skips the Pets step' );
	assert.doesNotMatch( result.apply.innerHTML, /apply-close|Cancel/, 'a standalone form has nowhere to cancel back to' );
	assert.match( result.apply.innerHTML, /pm-apply-progress">Foster application · Step 1 of/, 'on its own page, the form says which form it is' );
	assert.equal( result.status.textContent, '', 'mounting on page load announces nothing (and moves no focus)' );
	assert.match( result.apply.innerHTML, /id="pm-7-apply-first_name"/, 'field ids carry the form\'s own id' );

	result.root.dispatch( 'click', { target: actionTarget( 'apply-next' ) } );
	assert.match( result.apply.innerHTML, /data-pm-q="first_name"[^>]*aria-invalid="true"/, 'the same validation as in a Widget' );
	assert.match( result.status.textContent, /Please check the highlighted answers/ );
	result.root.dispatch( 'input', { target: field( 'first_name', 'Robin' ) } );
	result.root.dispatch( 'click', { target: actionTarget( 'apply-next' ) } );
	assert.match( result.apply.innerHTML, /Step 2 of 3[\s\S]*<fieldset class="pm-apply-field pm-apply-choices"/, 'Next moves on; the choices group renders' );
	result.root.dispatch( 'change', { target: field( 'can_foster', 'kittens', true ) } );
	result.root.dispatch( 'click', { target: actionTarget( 'apply-next' ) } );
	assert.match( result.apply.innerHTML, /Step 3 of 3/ );
	assert.doesNotMatch( result.apply.innerHTML, /<dt>Pets<\/dt>/, 'the Review lists no Pets row when the form names none' );
	assert.match( result.apply.innerHTML, /<dt>First name<\/dt><dd>Robin<\/dd>[\s\S]*<dt>Which fosters could you take\?<\/dt><dd>Kittens<\/dd>/, 'Review shows every answer' );
	result.root.dispatch( 'click', { target: actionTarget( 'apply-back' ) } );
	assert.match( result.apply.innerHTML, /Step 2 of 3/, 'Back works' );
	result.root.dispatch( 'click', { target: actionTarget( 'apply-next' ) } );
	result.root.dispatch( 'change', { target: field( 'agreement', '1', true ) } );
	result.root.dispatch( 'click', { target: actionTarget( 'apply-submit' ) } );
	await settle();
	await settle();
	assert.equal( posts.length, 1, 'Send posts once' );
	assert.match( posts[ 0 ].payload.form, /^[a-f0-9]{32}$/ );
	delete posts[ 0 ].payload.form;
	assert.deepEqual( posts[ 0 ].payload, { type: 'foster', token: 'foster.t', website: '', pets: [], answers: { first_name: 'Robin', can_foster: [ 'kittens' ], agreement: true } }, 'a Foster form sends its type, its token, no pets and its answers' );
	assert.match( result.apply.innerHTML, /Thank you![\s\S]*Got it, thanks\./, 'the thanks makes sense with no pet named' );
	assert.doesNotMatch( result.apply.innerHTML, /Back to pets/, 'and offers no way back to a grid that isn\'t there' );
	assert.equal( storage.getItem( SHORTLIST_KEY ), before, 'a Foster form never touches the adoption Shortlist' );
}

async function testStandaloneAdoptionForm() {
	const empty = await runForm( {
		config: { type: 'adoption', tokenUrl: TOKEN_URL },
		questions: QUESTIONS,
		strings: { applyChoosePetsFirst: 'Pick some pets first.' },
		respond: function () { return response( { token: 't' } ); }
	} );
	assert.match( empty.apply.innerHTML, /<p class="pm-apply-empty">Pick some pets first\.<\/p>/, 'an Adoption form with an empty Shortlist says where to start' );
	assert.equal( empty.calls.length, 0, 'and fetches no token' );

	const later = await runForm( {
		config: { type: 'rehoming', shortlist: true, tokenUrl: TOKEN_URL },
		questions: QUESTIONS,
		strings: { applyChoosePetsFirst: 'Pick some pets first.' },
		respond: function () { return response( { token: 't' } ); }
	} );
	assert.match( later.apply.innerHTML, /Pick some pets first/, 'any type the server says applies for the Shortlist does' );

	const storage = new MemoryStorage();
	storage.setItem( SHORTLIST_KEY + ':pawlytics', JSON.stringify( { v: 1, pets: [ { id: 'pl-1', name: 'Plum', photo: '', breed: '', age: '', org: '', t: Date.now() }, { id: 'pl-2', name: 'Pear', photo: '', breed: '', age: '', org: '', t: Date.now() } ] } ) );
	seedShortlist( storage, [ [ 'pick-01', 'Other source' ] ] );
	const posts = [];
	const result = await runForm( {
		storage: storage,
		config: { type: 'adoption', tokenUrl: TOKEN_URL, source: 'pawlytics', pendingIds: [ 'pl-1' ] },
		questions: { review: QUESTIONS.review },
		respond: function ( request ) {
			if ( request.url === TOKEN_URL ) {
				return response( { token: 'adopt.t' } );
			}
			posts.push( request );
			return response( { ok: true, pets: [ 'Plum' ] } );
		}
	} );
	assert.match( result.apply.innerHTML, /Step 1 of 2[\s\S]*Plum[\s\S]*\(an application is already approved\)[\s\S]*data-pm-action="apply-remove" data-pm-id="pl-1"/, 'an Adoption form applies for the Shortlist of its own Listing source, as in a Widget' );
	assert.doesNotMatch( result.apply.innerHTML, /Other source/, 'never another source\'s Shortlist' );
	result.root.dispatch( 'click', { target: petAction( 'apply-remove', 'pl-2' ) } );
	assert.doesNotMatch( result.apply.innerHTML, /Pear/, 'Remove takes a pet off the application' );
	assert.deepEqual( JSON.parse( storage.getItem( SHORTLIST_KEY + ':pawlytics' ) ).pets.map( function ( p ) { return p.id; } ), [ 'pl-1' ], 'and off the Shortlist, as in a Widget' );
	result.root.dispatch( 'click', { target: actionTarget( 'apply-next' ) } );
	result.root.dispatch( 'change', { target: field( 'agreement', '1', true ) } );
	result.root.dispatch( 'click', { target: actionTarget( 'apply-submit' ) } );
	await settle();
	await settle();
	assert.deepEqual( posts[ 0 ].payload.pets, [ { id: 'pl-1', name: 'Plum' } ] );
	assert.equal( posts[ 0 ].payload.type, 'adoption' );
	assert.match( result.apply.innerHTML, /We received your application for Plum\./ );
	assert.equal( JSON.parse( storage.getItem( SHORTLIST_KEY + ':pawlytics' ) ).pets.length, 0, 'a sent Adoption clears its Shortlist' );
	assert.equal( JSON.parse( storage.getItem( SHORTLIST_KEY ) ).pets.length, 1, 'and only its own' );
}

/* ---- Needs-foster list (Foster ticket 04) ------------------------------- */

const FOSTER_BUILTIN = { mode: 'builtin', pausedMessage: 'Paused.', applyUrl: APPLY_URL, tokenUrl: FORM_TOKEN_URL, questions: FOSTER_QUESTIONS };

async function testNeedsFosterList() {
	const posts = [];
	const result = await runWidget( {
		pets: PAWLYTICS_PETS,
		limit: 0,
		extra: { needsFoster: true, foster: FOSTER_BUILTIN },
		strings: { applyFoster: 'Apply to foster', applyFosterPetStep: 'Pet', applyFosterNoPet: 'No particular pet.' },
		applyRespond: function ( request ) {
			if ( request.url === FORM_TOKEN_URL ) {
				return response( { token: 'foster.t' } );
			}
			posts.push( request );
			return response( { ok: true, pets: [ 'Fixture Two' ] } );
		},
		respond: function () { throw new Error( 'no fetch' ); }
	} );
	assert.match( result.grid.innerHTML, /<button type="button" class="pm-cta pm-cta-adopt" data-pm-action="foster-pet" data-pm-id="pl-0002">[\s\S]*?<span>Apply to foster<\/span><span class="pm-sr-only"> Fixture Two<\/span><\/button>/, 'each Card offers Apply to foster, naming the Pet for screen readers' );
	assert.doesNotMatch( result.grid.innerHTML, /Apply to adopt|apply-pet|data-pm-select/, 'and never Apply to adopt or a Shortlist box' );

	const opener = petAction( 'foster-pet', 'pl-0002' );
	result.root.dispatch( 'click', { target: opener } );
	await settle();
	assert.equal( result.apply.hidden, false, 'Apply to foster opens the Foster form in place' );
	assert.equal( result.grid.hidden, true, 'in place of the list' );
	assert.match( result.apply.innerHTML, /Step 1 of 4[\s\S]*>Pet<\/h3>[\s\S]*Fixture Two[\s\S]*data-pm-action="apply-remove" data-pm-id="pl-0002"/, 'with that Pet named, and removable' );
	assert.ok( result.calls.some( function ( c ) { return c.url === FORM_TOKEN_URL; } ), 'it fetches a Foster token' );
	result.root.dispatch( 'click', { target: actionTarget( 'apply-next' ) } );
	result.root.dispatch( 'input', { target: field( 'first_name', 'Robin' ) } );
	result.root.dispatch( 'click', { target: actionTarget( 'apply-next' ) } );
	result.root.dispatch( 'change', { target: field( 'can_foster', 'adults', true ) } );
	result.root.dispatch( 'click', { target: actionTarget( 'apply-next' ) } );
	assert.match( result.apply.innerHTML, /<dt>Pet<\/dt><dd>Fixture Two<\/dd>/, 'Review names the Pet' );
	result.root.dispatch( 'change', { target: field( 'agreement', '1', true ) } );
	result.root.dispatch( 'click', { target: actionTarget( 'apply-submit' ) } );
	await settle();
	await settle();
	assert.equal( posts.length, 1 );
	assert.match( posts[ 0 ].payload.form, /^[a-f0-9]{32}$/ );
	delete posts[ 0 ].payload.form;
	assert.deepEqual( posts[ 0 ].payload, { type: 'foster', token: 'foster.t', website: '', pets: [ { id: 'pl-0002', name: 'Fixture Two' } ], answers: { first_name: 'Robin', can_foster: [ 'adults' ], agreement: true } }, 'a foster application names that one Pet' );
	assert.match( result.apply.innerHTML, /We received your application for Fixture Two\./ );
	result.root.dispatch( 'click', { target: actionTarget( 'apply-close' ) } );
	assert.equal( result.grid.hidden, false, 'closing returns to the list' );
	assert.equal( opener.focused, true, 'and to the button that opened it' );

	// Removing the Pet leaves a general offer.
	result.root.dispatch( 'click', { target: petAction( 'foster-pet', 'pl-0001' ) } );
	result.root.dispatch( 'click', { target: petAction( 'apply-remove', 'pl-0001' ) } );
	assert.match( result.apply.innerHTML, /No particular pet\./, 'with the Pet removed, the form says it names none' );
	assert.doesNotMatch( result.apply.innerHTML, /value="Robin"/, 'a sent application starts the next one afresh' );
	result.root.dispatch( 'click', { target: actionTarget( 'apply-next' ) } );
	result.root.dispatch( 'input', { target: field( 'first_name', 'Sam' ) } );
	result.root.dispatch( 'click', { target: actionTarget( 'apply-close' ) } );
	result.root.dispatch( 'click', { target: actionTarget( 'foster-open' ) } );
	assert.match( result.apply.innerHTML, /Step 1 of 3[\s\S]*About you/, 'a general offer has no Pet step' );
	assert.match( result.apply.innerHTML, /value="Sam"/, 'and answers from a cancelled form are kept' );
}

async function testNeedsFosterEmptyAndLink() {
	const empty = await runWidget( {
		pets: [],
		limit: 0,
		extra: { needsFoster: true, foster: FOSTER_BUILTIN },
		strings: { fosterEmptyTitle: 'No pets need a foster right now', offerFoster: 'Offer to foster' },
		applyRespond: function () { return response( { token: 't' } ); },
		respond: function () { throw new Error( 'no fetch' ); }
	} );
	assert.match( empty.grid.innerHTML, /No pets need a foster right now[\s\S]*<div class="pm-state-actions"><button type="button" class="pm-btn pm-btn-brand" data-pm-action="foster-open">Offer to foster<\/button><\/div>/, 'an empty list says so, with a general Offer to foster' );
	empty.root.dispatch( 'click', { target: actionTarget( 'foster-open' ) } );
	assert.equal( empty.apply.hidden, false, 'which opens the Foster form' );

	const link = await runWidget( {
		pets: PAWLYTICS_PETS,
		limit: 0,
		extra: { needsFoster: true, foster: { mode: 'link', pausedMessage: '', formUrl: 'https://forms.example.test/foster#top', prefillParam: 'prefill_Cat' } },
		respond: function () { throw new Error( 'no fetch' ); }
	} );
	assert.match( link.grid.innerHTML, /<a class="pm-cta pm-cta-adopt" href="https:\/\/forms\.example\.test\/foster\?pet=Fixture%20One&amp;pet_id=pl-0001&amp;prefill_Cat=Fixture%20One%20\(ID%20pl-0001\)#top" target="_blank" rel="noopener noreferrer">[\s\S]*?Apply to foster[\s\S]*?opens in a new tab/, 'Link: Apply to foster opens the hosted form with the Pet named and prefilled' );
	const linkEmpty = await runWidget( {
		pets: [],
		limit: 0,
		extra: { needsFoster: true, foster: { mode: 'link', pausedMessage: '', formUrl: 'https://forms.example.test/foster' } },
		respond: function () { throw new Error( 'no fetch' ); }
	} );
	assert.match( linkEmpty.grid.innerHTML, /<a class="pm-btn pm-btn-brand" href="https:\/\/forms\.example\.test\/foster" target="_blank" rel="noopener noreferrer">Offer to foster<span class="pm-sr-only"> \(opens in a new tab\)<\/span><\/a>/, 'Link: the empty list offers the hosted form, naming no Pet' );

	const off = await runWidget( {
		pets: PAWLYTICS_PETS,
		limit: 0,
		extra: { needsFoster: true, foster: { mode: 'off', pausedMessage: 'Paused.' } },
		respond: function () { throw new Error( 'no fetch' ); }
	} );
	assert.doesNotMatch( off.grid.innerHTML, /pm-cta-adopt|foster-pet/, 'Off: no Apply to foster' );
	assert.match( off.grid.innerHTML, /Meet Fixture One/, 'just the way to meet the Pet' );
	const none = await runWidget( { pets: [], limit: 0, extra: { needsFoster: true }, respond: function () { throw new Error( 'no fetch' ); } } );
	assert.doesNotMatch( none.grid.innerHTML, /pm-state-actions|foster-open/, 'with no foster form at all, the empty panel offers nothing to click' );
	assert.doesNotMatch( none.grid.innerHTML, /offer to foster/i, 'and doesn\'t invite an offer it can\'t take' );
	assert.match( none.grid.innerHTML, /No pets need a foster right now[\s\S]*Please check back soon/, 'it says so, and to check back' );
}

async function testBuiltinOpensFromHashAndCancels() {
	const storage = new MemoryStorage();
	storage.setItem( SHORTLIST_KEY, JSON.stringify( { v: 1, pets: [ { id: 'pick-01', name: 'Pick 01', photo: '', breed: '', age: '', org: organizationId, t: Date.now() } ] } ) );
	const result = await runWidget( {
		storage: storage,
		hash: '#apply',
		applications: BUILTIN,
		applyRespond: function () { return response( { token: 't.1' } ); },
		respond: function () { return searchResponse( animals( 'Pick', 1 ) ); }
	} );
	await settle();
	assert.equal( result.apply.hidden, false, '#apply opens the form directly' );
	result.root.dispatch( 'click', { target: actionTarget( 'apply-close' ) } );
	assert.equal( result.apply.hidden, true, 'Cancel returns to the grid' );
	assert.equal( shortlistIn( storage ).length, 1, 'Cancel keeps the Shortlist' );

	const empty = await runWidget( { hash: '#apply', applications: BUILTIN, applyRespond: function () { return response( { token: 't.1' } ); }, respond: function () { return searchResponse( animals( 'Pick', 1 ) ); } } );
	assert.equal( empty.apply.hidden, true, '#apply with an empty Shortlist stays on the grid' );
	empty.root.dispatch( 'click', { target: petAction( 'apply-pet', 'pick-01' ) } );
	await settle();
	assert.deepEqual( shortlistIn( empty.storage ).map( function ( p ) { return p.id; } ), [ 'pick-01' ], 'a Card\'s Apply selects its Pet' );
	assert.equal( empty.apply.hidden, false, 'and opens the form' );
}

// A Pet page's Apply button: the Listing page opens the form with that Pet.
async function testApplyLinkFromPetPage() {
	const pets = [ { id: 'pet-1', name: 'Mochi', url: 'https://example.test/pets/mochi/' }, { id: 'pet-2', name: 'Juniper', url: 'https://example.test/pets/juniper/' } ];
	const kept = { id: 'old-1', name: 'Clover', photo: '', breed: '', age: '', org: '', list: 'dog|adoptable', t: Date.now() };
	const open = function ( hash, applications, stored, more ) {
		const storage = new MemoryStorage();
		if ( stored ) {
			storage.setItem( SHORTLIST_KEY + ':pawlytics', JSON.stringify( { v: 1, pets: stored } ) );
		}
		return runWidget( Object.assign( { storage: storage, hash: hash, pets: pets, applications: Object.assign( {}, BUILTIN, applications ), applyRespond: function () { return response( { token: 't.1' } ); } }, more ) );
	};
	const ids = function ( result ) {
		return JSON.parse( result.storage.getItem( SHORTLIST_KEY + ':pawlytics' ) || '{"pets":[]}' ).pets.map( function ( p ) { return p.id; } );
	};

	const one = await open( '#apply=pet-2' );
	assert.deepEqual( ids( one ), [ 'pet-2' ], '#apply=ID selects that Pet' );
	assert.equal( one.apply.hidden, false, 'and opens the form' );
	assert.match( one.apply.innerHTML, /Juniper/, 'naming the Pet' );
	assert.equal( one.apply.focusedIn, one.apply.innerHTML, 'with focus in it' );
	one.root.dispatch( 'click', { target: actionTarget( 'apply-close' ) } );
	assert.equal( one.apply.hidden, true, 'Cancel returns to the grid' );
	assert.deepEqual( one.replaced, [ '/cats/?a=1' ], 'and clears the address, so a reload stays on the grid' );

	const added = await open( '#apply=pet-1', {}, [ kept ] );
	assert.deepEqual( ids( added ), [ 'old-1', 'pet-1' ], 'earlier picks stay' );
	const again = await open( '#apply=pet-1', {}, [ Object.assign( {}, kept, { id: 'pet-1', list: 'cat|adoptable' } ) ] );
	assert.deepEqual( ids( again ), [ 'pet-1' ], 'a Pet already picked is not added twice or dropped' );
	assert.equal( again.apply.hidden, false, 'and the form still opens' );

	const full = await open( '#apply=pet-1', { shortlistCap: 1 }, [ kept ] );
	assert.deepEqual( ids( full ), [ 'old-1' ], 'a full Shortlist is left alone' );
	assert.equal( full.apply.hidden, true, 'and no form opens without the Pet asked for' );
	assert.match( full.shortlist.innerHTML, /Unselect one to add Mochi/, 'the visitor is told why' );

	const locked = await open( '#apply=pet-1', { pendingIds: [ 'pet-1' ], pendingSelectable: false } );
	assert.equal( locked.apply.hidden, true, 'a locked Pet opens no form' );
	assert.match( locked.shortlist.innerHTML, /Mochi already has an approved application/, 'and says so' );

	for ( const hash of [ '#apply=pet-9', '#apply=%E0%A4%A', '#apply=' ] ) {
		const missing = await open( hash, {}, [ kept ] );
		assert.equal( missing.apply.hidden, true, hash + ': a Pet not listed here opens no form' );
		assert.deepEqual( ids( missing ), [ 'old-1' ], hash + ': and changes no picks' );
		assert.match( missing.shortlist.innerHTML, /pet isn(&#0?39;|')t in this list/, hash + ': and says so' );
	}
	const plain = await open( '#apply', {}, [ kept ] );
	assert.equal( plain.apply.hidden, false, 'plain #apply still opens the form with the Shortlist' );
	assert.doesNotMatch( ( await open( '#apply', {} ) ).shortlist.innerHTML, /in this list/, 'and never mentions a missing Pet' );
	assert.doesNotMatch( ( await open( '#other' ) ).shortlist.innerHTML, /in this list/, 'nor does an unrelated address' );
}

// Leaving a part-filled form asks first, and Back closes the form rather than the page.
async function testLeavingTheForm() {
	const w = await runWidget( { limit: 0, applications: BUILTIN, respond: function () { return searchResponse( animals( 'Pick', 3 ) ); }, applyRespond: function ( request ) { return response( request.url === TOKEN_URL ? { token: 't.1' } : { ok: true, pets: [ 'Pick 01' ] } ); } } );
	const press = function ( action ) { w.root.dispatch( 'click', { target: actionTarget( action ) } ); };
	const type = function ( key, value, on ) { w.root.dispatch( on === undefined ? 'input' : 'change', { target: field( key, value, on ) } ); };
	w.root.dispatch( 'click', { target: petAction( 'apply-pet', 'pick-01' ) } );
	await settle();
	assert.deepEqual( w.pushed, [ '/cats/?a=1#apply' ], 'a Card\'s Apply is a step in the browser\'s history' );
	assert.deepEqual( w.pushedOverList, [ true ], 'added while the list still shows, so Back returns to the same place in it' );
	assert.equal( w.leavingAsks(), false, 'an empty form can be left freely' );
	press( 'apply-next' );
	type( 'first_name', 'Sam' );
	assert.equal( w.leavingAsks(), true, 'one with an answer asks first' );
	type( 'first_name', '' );
	assert.equal( w.leavingAsks(), false, 'not once it is empty again' );
	type( 'first_name', 'Sam' );
	w.back();
	assert.deepEqual( [ w.apply.hidden, w.grid.hidden ], [ true, false ], 'Back closes the form and shows the list' );
	assert.equal( w.leavingAsks(), true, 'and a second Back still asks: the answers are there, unsent' );
	w.root.dispatch( 'click', { target: petAction( 'apply-pet', 'pick-01' ) } );
	assert.equal( w.leavingAsks(), true, 'opening the form again finds the answers still there' );
	assert.deepEqual( w.pushed, [ '/cats/?a=1#apply', '/cats/?a=1#apply' ] );
	press( 'apply-next' );
	assert.match( w.apply.innerHTML, /value="Sam"/ );
	type( 'email', 'sam@example.test' );
	press( 'apply-next' );
	type( 'home_type', 'house', false );
	press( 'apply-next' );
	type( 'agreement', '1', true );
	press( 'apply-submit' );
	assert.equal( w.leavingAsks(), true, 'still while it is being sent' );
	await settle();
	await settle();
	assert.match( w.apply.innerHTML, /Thank you/ );
	assert.equal( w.leavingAsks(), false, 'and never once it is sent' );
	assert.deepEqual( [ w.address(), w.steps() ], [ '', 1 ], 'a reload would not start it again' );
	assert.equal( w.replaced.length, 1 );
	w.back();
	assert.deepEqual( [ w.apply.hidden, w.grid.hidden ], [ true, false ], 'Back from the thanks shows the list' );
	assert.equal( JSON.stringify( Array.from( w.storage.values.values() ) ).indexOf( 'sam@example.test' ), -1, 'answers are never stored in the browser' );

	for ( const how of [ 'a Card', 'the picks' ] ) {
		const c = await runWidget( { limit: 0, applications: BUILTIN, respond: function () { return searchResponse( animals( 'Pick', 3 ) ); }, applyRespond: function () { return response( { token: 't.1' } ); } } );
		if ( how === 'a Card' ) {
			c.root.dispatch( 'click', { target: petAction( 'apply-pet', 'pick-01' ) } );
		} else {
			c.root.dispatch( 'change', { target: selectBox( 'pick-01', true ) } );
			let kept = false;
			c.root.dispatch( 'click', { target: actionTarget( 'apply-open' ), preventDefault: function () { kept = true; } } );
			assert.equal( kept, true, 'the link to #apply doesn\'t add a second step' );
		}
		await settle();
		assert.deepEqual( [ c.apply.hidden, c.address(), c.steps(), c.pushedOverList ], [ false, '#apply', 1, [ true ] ], how );
		c.root.dispatch( 'click', { target: actionTarget( 'apply-next' ) } );
		c.root.dispatch( 'input', { target: field( 'first_name', 'Sam' ) } );
		c.root.dispatch( 'click', { target: actionTarget( 'apply-close' ) } );
		await settle();
		assert.deepEqual( [ c.apply.hidden, c.address(), c.steps() ], [ true, '', 0 ], 'Cancel steps back, so the next Back isn\'t a dead press: ' + how );
		assert.equal( c.leavingAsks(), false, 'and Cancel means the page can be left freely' );
		c.root.dispatch( 'click', { target: petAction( 'apply-pet', 'pick-01' ) } );
		assert.equal( c.leavingAsks(), true, 'until they open the form again: the answers are still in it' );
		c.root.dispatch( 'click', { target: actionTarget( 'apply-close' ) } );
		c.root.dispatch( 'click', { target: petAction( 'apply-pet', 'pick-01' ) } );
		await settle();
		assert.deepEqual( [ c.apply.hidden, c.address(), c.steps() ], [ false, '#apply', 1 ], 'Apply straight after Cancel, before the browser has stepped back, stays open' );
		c.root.dispatch( 'click', { target: actionTarget( 'apply-close' ) } );
		c.root.dispatch( 'click', { target: petAction( 'apply-pet', 'pick-01' ) } );
		c.root.dispatch( 'click', { target: actionTarget( 'apply-close' ) } );
		await settle();
		assert.deepEqual( [ c.apply.hidden, c.address(), c.steps() ], [ true, '', 0 ], 'and can be cancelled as quickly' );
	}
	// Reloaded at the thanks: that step is marked, and Back onto it goes no further.
	const again = await runWidget( { limit: 0, applications: BUILTIN, respond: function () { return searchResponse( animals( 'Pick', 3 ) ); }, applyRespond: function () { return response( { token: 't.1' } ); } } );
	again.forward( '', { pmForm: '#apply' } );
	again.root.dispatch( 'click', { target: petAction( 'apply-pet', 'pick-01' ) } );
	await settle();
	again.back();
	await settle();
	assert.deepEqual( [ again.apply.hidden, again.steps() ], [ true, 1 ], 'one Back is one step' );

	const tab = await runWidget( { limit: 0, applications: BUILTIN, respond: function () { return searchResponse( animals( 'Pick', 3 ) ); }, applyRespond: function () { return response( { token: 't.1' } ); } } );
	tab.root.dispatch( 'change', { target: selectBox( 'pick-01', true ) } );
	tab.root.dispatch( 'click', { target: actionTarget( 'apply-open' ), ctrlKey: true, preventDefault: function () { assert.fail( 'a new tab was asked for' ); } } );
	assert.deepEqual( tab.pushed, [], 'Apply in a new tab leaves this one alone' );

	const direct = await runWidget( { hash: '#apply=cat-1', limit: 0, pets: [ { id: 'cat-1', name: 'Mochi' }, { id: 'cat-2', name: 'Otis' } ], applications: BUILTIN, applyRespond: function () { return response( { token: 't.1' } ); } } );
	assert.deepEqual( direct.pushed, [], 'a form opened by its address adds no step' );

	const foster = await runWidget( { limit: 0, pets: PAWLYTICS_PETS, extra: { needsFoster: true, foster: FOSTER_BUILTIN }, applyRespond: function () { return response( { token: 't.1' } ); } } );
	foster.root.dispatch( 'click', { target: petAction( 'foster-pet', PAWLYTICS_PETS[ 0 ].id ) } );
	await settle();
	assert.deepEqual( foster.pushed, [ '/cats/?a=1#apply-foster' ], 'the foster form is a step too' );
	assert.deepEqual( foster.pushedOverList, [ true ], 'added before it opens' );
	assert.equal( foster.leavingAsks(), false, 'with no box ticked it can be left freely' );
	foster.back();
	assert.equal( foster.apply.hidden, true, 'that Back closes' );
	foster.root.dispatch( 'click', { target: actionTarget( 'foster-open' ) } );
	foster.root.dispatch( 'click', { target: actionTarget( 'apply-close' ) } );
	await settle();
	assert.deepEqual( [ foster.address(), foster.steps() ], [ '', 0 ], 'and Cancel steps back over' );
	foster.forward( '#apply-foster', { pmForm: '#apply-foster' } );
	await settle();
	assert.deepEqual( [ foster.apply.hidden, foster.address(), foster.steps() ], [ true, '', 1 ], 'Forward to its address opens nothing, doesn\'t linger, and never sends the visitor back' );
	foster.root.dispatch( 'click', { target: actionTarget( 'foster-open' ) } );
	foster.go( '#apply' );
	assert.equal( foster.apply.hidden, true, 'an adoption form\'s address closes it' );
	assert.equal( foster.address(), '#apply', 'without touching that address' );
	const reloaded = await runWidget( { hash: '#apply-foster', limit: 0, pets: PAWLYTICS_PETS, extra: { needsFoster: true, foster: FOSTER_BUILTIN }, applyRespond: function () { return response( { token: 't.1' } ); } } );
	assert.deepEqual( [ reloaded.apply.hidden, reloaded.replaced ], [ true, [ '/cats/?a=1' ] ], 'a reload shows the list, with a clean address' );
}

// The form opened before the list had loaded: closing it must still offer the rest.
async function testLoadMoreAfterForm() {
	let answer;
	const storage = new MemoryStorage();
	storage.setItem( SHORTLIST_KEY, JSON.stringify( { v: 1, pets: [ { id: 'pick-01', name: 'Pick 01', photo: '', breed: '', age: '', org: organizationId, list: 'cat|adoptable', t: Date.now() } ] } ) );
	const w = await runWidget( { storage: storage, hash: '#apply', stalled: true, limit: 0, extra: { perPage: 2 }, applications: BUILTIN, applyRespond: function () { return response( { token: 't.1' } ); }, respond: function () { return new Promise( function ( resolve ) { answer = resolve; } ); } } );
	await settle();
	assert.equal( w.apply.hidden, false );
	answer( searchResponse( animals( 'Pick', 5 ) ) );
	for ( let i = 0; i < 8; i++ ) { await settle(); }
	assert.match( w.grid.innerHTML, /Pick 02/, 'the list arrives behind the form' );
	assert.equal( w.more.hidden, true, 'Load more stays out of sight while the form is open' );
	w.root.dispatch( 'click', { target: actionTarget( 'apply-close' ) } );
	assert.equal( w.more.hidden, false, 'and shows once it closes: there are more Pets' );
	w.root.dispatch( 'click', { target: actionTarget( 'more' ) } );
	w.root.dispatch( 'click', { target: actionTarget( 'more' ) } );
	assert.equal( w.more.hidden, true, 'until every Pet is on the page' );
	w.root.dispatch( 'click', { target: actionTarget( 'apply-open' ) } );
	w.root.dispatch( 'click', { target: actionTarget( 'apply-close' ) } );
	assert.equal( w.more.hidden, true, 'and closing the form doesn\'t bring it back for nothing' );
}

// Keyboard focus always has somewhere to be, and an expired form sends itself again.
async function testFormFocusAndExpiry() {
	const cleared = await runWidget( { limit: 0, applications: BUILTIN, respond: function () { return searchResponse( animals( 'Pick', 3 ) ); } } );
	cleared.root.dispatch( 'change', { target: selectBox( 'pick-01', true ) } );
	cleared.root.dispatch( 'click', { target: actionTarget( 'shortlist-clear' ) } );
	assert.equal( cleared.shortlist.focused, true, 'Clear removes its own button, so focus goes to the strip' );

	const start = async function ( answers ) {
		const clock = fakeClock();
		const log = { tokens: 0, posts: [] };
		const w = await runWidget( { clock: clock, limit: 0, applications: BUILTIN, respond: function () { return searchResponse( animals( 'Pick', 3 ) ); }, applyRespond: function ( request ) {
			if ( request.url === TOKEN_URL ) {
				log.tokens += 1;
				return log.tokens > 1 && answers.noToken ? { ok: false, status: 500, json: function () { return Promise.resolve( {} ); } } : response( { token: 't.' + log.tokens } );
			}
			log.posts.push( request.payload );
			const code = answers.codes[ log.posts.length - 1 ];
			return code ? { ok: false, status: 403, json: function () { return Promise.resolve( { code: code, message: 'This form timed out.' } ); } } : response( { ok: true, pets: [ 'Pick 01' ] } );
		} } );
		const press = function ( action ) { w.root.dispatch( 'click', { target: actionTarget( action ) } ); };
		w.root.dispatch( 'click', { target: petAction( 'apply-pet', 'pick-01' ) } );
		await settle();
		press( 'apply-next' );
		w.root.dispatch( 'input', { target: field( 'first_name', 'Sam' ) } );
		w.root.dispatch( 'input', { target: field( 'email', 'sam@example.test' ) } );
		press( 'apply-next' );
		w.root.dispatch( 'change', { target: field( 'home_type', 'house' ) } );
		press( 'apply-next' );
		w.root.dispatch( 'change', { target: field( 'agreement', '1', true ) } );
		press( 'apply-submit' );
		assert.match( w.apply.innerHTML, /Sending/ );
		assert.equal( w.apply.focusedIn, w.apply.innerHTML, 'focus stays in the form while it sends' );
		for ( let i = 0; i < 6; i++ ) { await settle(); }
		return { w: w, clock: clock, log: log, press: press };
	};

	const expired = await start( { codes: [ 'pm_bad_token' ] } );
	assert.equal( expired.log.tokens, 2, 'an expired form fetches a new token' );
	assert.match( expired.w.apply.innerHTML, /Sending/, 'and keeps sending' );
	assert.equal( expired.log.posts.length, 1 );
	assert.deepEqual( expired.clock.waiting(), [ 6000 ], 'waiting out the server\'s minimum time for a new token' );
	expired.clock.fire();
	for ( let i = 0; i < 6; i++ ) { await settle(); }
	assert.match( expired.w.apply.innerHTML, /Thank you/, 'then it goes through, with no second click' );
	assert.deepEqual( [ expired.log.posts[ 1 ].token, expired.log.posts[ 1 ].form === expired.log.posts[ 0 ].form, expired.log.posts[ 1 ].pets ], [ 't.2', true, expired.log.posts[ 0 ].pets ], 'as the same form with the new token' );

	const twice = await start( { codes: [ 'pm_bad_token', 'pm_bad_token' ] } );
	twice.clock.fire();
	for ( let i = 0; i < 6; i++ ) { await settle(); }
	assert.equal( twice.log.posts.length, 2, 'it tries again once, never in a loop' );
	assert.match( twice.w.apply.innerHTML, /role="alert"[\s\S]*This form timed out\./, 'then says so' );

	const offline = await start( { codes: [ 'pm_bad_token' ], noToken: true } );
	assert.equal( offline.log.posts.length, 1 );
	assert.match( offline.w.apply.innerHTML, /role="alert"[\s\S]*This form timed out\./, 'with no new token to be had, it says so at once' );

	const locked = await start( { codes: [ 'pm_bad_token' ] } );
	assert.match( locked.w.apply.innerHTML, /data-pm-q="agreement"[^>]* disabled/, 'nothing can be changed while it sends' );
	assert.match( locked.w.apply.innerHTML, /disabled[^>]*data-pm-action="apply-back"|data-pm-action="apply-back"[^>]* disabled/ );
	assert.doesNotMatch( locked.w.apply.innerHTML, /data-pm-action="apply-close"[^>]* disabled/, 'except to cancel' );
	locked.press( 'apply-back' );
	assert.match( locked.w.apply.innerHTML, /Sending/, 'Back waits' );
	locked.w.root.dispatch( 'input', { target: field( 'first_name', 'Half an ed' ) } );
	locked.w.root.dispatch( 'click', { target: petAction( 'apply-remove', 'pick-01' ) } );
	locked.clock.fire();
	for ( let i = 0; i < 6; i++ ) { await settle(); }
	assert.deepEqual( [ locked.log.posts[ 1 ].answers, locked.log.posts[ 1 ].pets ], [ locked.log.posts[ 0 ].answers, locked.log.posts[ 0 ].pets ], 'what is sent again is what the visitor checked' );

	// Cancel while the first try is still on its way, then straight back in.
	for ( const outcome of [ 'expired', 'refused', 'offline', 'received' ] ) {
		let reply;
		const clock = fakeClock();
		const posts = [];
		const f = await runWidget( { clock: clock, limit: 0, applications: BUILTIN, respond: function () { return searchResponse( animals( 'Pick', 3 ) ); }, applyRespond: function ( request ) {
			if ( request.url === TOKEN_URL ) { return response( { token: 't.1' } ); }
			posts.push( request.payload );
			return new Promise( function ( resolve, reject ) { reply = outcome === 'offline' ? reject : resolve; } );
		} } );
		const press = function ( action ) { f.root.dispatch( 'click', { target: actionTarget( action ) } ); };
		f.root.dispatch( 'click', { target: petAction( 'apply-pet', 'pick-01' ) } );
		await settle();
		f.root.dispatch( 'input', { target: field( 'first_name', 'Sam' ) } );
		f.root.dispatch( 'input', { target: field( 'email', 'sam@example.test' ) } );
		f.root.dispatch( 'change', { target: field( 'home_type', 'house' ) } );
		f.root.dispatch( 'change', { target: field( 'agreement', '1', true ) } );
		press( 'apply-submit' );
		await settle();
		press( 'apply-close' );
		await settle();
		press( 'apply-open' );
		press( 'apply-next' );
		assert.doesNotMatch( f.apply.innerHTML, / disabled/, 'back in, the form can be used' );
		reply( outcome === 'received' ? response( { ok: true, pets: [ 'Pick 01' ] } ) : { ok: false, status: 403, json: function () { return Promise.resolve( { code: outcome === 'expired' ? 'pm_bad_token' : 'other', message: 'Refused.' } ); } } );
		for ( let i = 0; i < 6; i++ ) { await settle(); }
		assert.deepEqual( clock.waiting().filter( function ( ms ) { return ms === 6000; } ), [], 'a cancelled try is never sent again: ' + outcome );
		assert.equal( posts.length, 1 );
		assert.doesNotMatch( f.apply.innerHTML, /role="alert"/, 'nor complained about' );
		assert.equal( /Thank you/.test( f.apply.innerHTML ), outcome === 'received', 'but one that arrived anyway says so' );
		if ( outcome === 'received' ) {
			press( 'apply-close' );
			await settle();
			assert.deepEqual( [ f.address(), f.steps() ], [ '', 0 ], 'and Back to pets steps back over it' );
		}
	}

	// Cancel while the new token is on its way.
	let renew;
	let asked = 0;
	const waits = fakeClock();
	const r = await runWidget( { clock: waits, limit: 0, applications: BUILTIN, respond: function () { return searchResponse( animals( 'Pick', 3 ) ); }, applyRespond: function ( request ) {
		if ( request.url !== TOKEN_URL ) {
			return { ok: false, status: 403, json: function () { return Promise.resolve( { code: 'pm_bad_token', message: 'This form timed out.' } ); } };
		}
		asked += 1;
		return asked === 2 ? new Promise( function ( resolve ) { renew = resolve; } ) : response( { token: 't.1' } );
	} } );
	r.root.dispatch( 'click', { target: petAction( 'apply-pet', 'pick-01' ) } );
	await settle();
	for ( const [ key, value ] of [ [ 'first_name', 'Sam' ], [ 'email', 'sam@example.test' ], [ 'home_type', 'house' ] ] ) {
		r.root.dispatch( 'input', { target: field( key, value ) } );
	}
	r.root.dispatch( 'change', { target: field( 'agreement', '1', true ) } );
	r.root.dispatch( 'click', { target: actionTarget( 'apply-submit' ) } );
	for ( let i = 0; i < 6; i++ ) { await settle(); }
	assert.ok( renew, 'a new token was asked for' );
	r.root.dispatch( 'click', { target: actionTarget( 'apply-close' ) } );
	renew( response( { token: 't.2' } ) );
	for ( let i = 0; i < 6; i++ ) { await settle(); }
	assert.equal( waits.waiting().indexOf( 6000 ), -1, 'nothing waits to be sent' );

	const cancelled = await start( { codes: [ 'pm_bad_token' ] } );
	cancelled.press( 'apply-close' );
	cancelled.press( 'apply-open' );
	cancelled.clock.fire();
	for ( let i = 0; i < 6; i++ ) { await settle(); }
	assert.equal( cancelled.log.posts.length, 1, 'Cancel during the wait means nothing more is sent, even for someone straight back in the form' );
	for ( let i = 0; i < 3; i++ ) { cancelled.press( 'apply-next' ); }
	assert.match( cancelled.w.apply.innerHTML, /Send application/, 'who can check it' );
	cancelled.press( 'apply-submit' );
	assert.equal( cancelled.log.posts.length, 2, 'and send it when they choose' );
	const left = await start( { codes: [ 'pm_bad_token' ] } );
	left.press( 'apply-close' );
	left.clock.fire();
	for ( let i = 0; i < 6; i++ ) { await settle(); }
	assert.deepEqual( [ left.log.posts.length, left.w.apply.hidden ], [ 1, true ], 'and nothing is sent once the form is closed for good' );
}

// Once something is picked, the picks and Apply sit in a bar after the Pets that stays in view.
async function testPicksBar() {
	const page = function ( more ) {
		return runWidget( Object.assign( { sticky: [ 'visible' ], pets: [ { id: 'cat-1', name: 'Mochi' }, { id: 'cat-2', name: 'Otis' }, { id: 'cat-3', name: 'Rex' } ], limit: 0, applications: BUILTIN, applyRespond: function () { return response( { token: 't.1' } ); } }, more ) );
	};
	const pick = function ( w, id, on ) { w.root.dispatch( 'change', { target: selectBox( id, on ) } ); };
	const w = await page();
	assert.match( w.shortlist.innerHTML, /Select up to 2 pets/, 'nothing picked: the strip above the Pets says how' );
	assert.equal( w.bar.innerHTML, '', 'and there is no bar' );
	const strip = w.shortlist.innerHTML;
	pick( w, 'cat-1', true );
	assert.match( w.bar.innerHTML, /Selected: Mochi[\s\S]*Apply \(1\)[\s\S]*Clear/, 'a pick shows in the bar, with Apply and Clear' );
	assert.equal( w.shortlist.innerHTML, strip, 'the strip stays as it was, so the Pets don\'t move under the visitor\'s finger' );
	assert.ok( w.root.classList.contains( 'pm-picking' ), 'the Widget knows, to keep focused controls clear of the bar' );
	pick( w, 'cat-2', true );
	pick( w, 'cat-3', true );
	assert.match( w.bar.innerHTML, /pm-shortlist-notice">You can select up to 2 pets/, 'a full Shortlist says so in the bar, where the visitor is' );
	assert.doesNotMatch( w.shortlist.innerHTML, /pm-shortlist-notice/, 'and only there' );

	w.root.dispatch( 'click', { target: actionTarget( 'apply-open' ) } );
	await settle();
	assert.deepEqual( [ w.bar.hidden, w.shortlist.hidden ], [ true, true ], 'the open form hides both' );
	w.root.dispatch( 'click', { target: petAction( 'apply-remove', 'cat-2' ) } );
	assert.equal( w.bar.hidden, true, 'and a change in it doesn\'t bring the bar back' );
	w.root.dispatch( 'click', { target: actionTarget( 'apply-close' ) } );
	assert.ok( ! w.bar.hidden && ! w.shortlist.hidden, 'Cancel brings both back' );
	assert.match( w.bar.innerHTML, /Selected: Mochi</, 'up to date' );
	assert.deepEqual( [ w.bar.focused, w.shortlist.focused ], [ true, false ], 'with focus on the bar, where the picks are' );
	w.root.dispatch( 'click', { target: actionTarget( 'shortlist-clear' ) } );
	assert.equal( w.bar.innerHTML, '', 'Clear removes the bar' );
	assert.ok( ! w.root.classList.contains( 'pm-picking' ) );

	const gone = await page( { hash: '#apply=nope' } );
	assert.match( gone.shortlist.innerHTML, /in this list/, 'with nothing picked, a notice shows above the Pets' );
	assert.equal( gone.shortlist.focused, true );

	for ( const [ why, more ] of [
		[ 'an element around the Widget clips its content', { sticky: [ 'visible', 'hidden' ] } ],
		[ 'one scrolls', { sticky: [ 'auto' ] } ],
		[ 'html and body both clip, so body no longer lends its overflow to the page', { bodyOverflow: 'hidden', htmlOverflow: 'hidden' } ],
		[ 'the browser has no overflow: clip', { noClip: true } ]
	] ) {
		const old = await page( more );
		pick( old, 'cat-1', true );
		assert.match( old.shortlist.innerHTML, /Selected: Mochi[\s\S]*Apply \(1\)/, 'the bar can\'t stay in view when ' + why + ': picks show in the strip, as before' );
		assert.equal( old.bar.innerHTML, '' );
		old.root.dispatch( 'click', { target: actionTarget( 'apply-open' ) } );
		await settle();
		old.root.dispatch( 'click', { target: actionTarget( 'apply-close' ) } );
		assert.ok( ! old.shortlist.hidden, 'and the strip comes back after the form' );
	}
	for ( const more of [ { bodyOverflow: 'hidden' }, { sticky: [ 'clip', 'visible' ] } ] ) {
		const fine = await page( more );
		pick( fine, 'cat-1', true );
		assert.match( fine.bar.innerHTML, /Mochi/, 'overflow on body alone, or clip, doesn\'t stop the bar: ' + JSON.stringify( more ) );
	}
}

// A browser that won't store anything (or is full): picks last for the page view.
async function testPicksWithoutStorage() {
	const blocked = new MemoryStorage();
	blocked.getItem = blocked.setItem = function () { throw new Error( 'SecurityError' ); };
	const full = new MemoryStorage();
	full.setItem( SHORTLIST_KEY, JSON.stringify( { v: 1, pets: [ { id: 'pick-03', name: 'Pick 03', photo: '', breed: '', age: '', org: organizationId, list: 'cat|adoptable', t: Date.now() } ] } ) );
	full.setItem = function () { throw new Error( 'QuotaExceededError' ); };
	for ( const [ name, storage, before ] of [ [ 'blocked', blocked, 0 ], [ 'full', full, 1 ] ] ) {
		const result = await runWidget( { storage: storage, limit: 0, applications: BUILTIN, applyRespond: function () { return response( { token: 't.1' } ); }, respond: function () { return searchResponse( animals( 'Pick', 3 ) ); } } );
		result.root.dispatch( 'click', { target: petAction( 'apply-pet', 'pick-01' ) } );
		await settle();
		assert.equal( result.apply.hidden, false, name + ' storage: a Card\'s Apply opens the form' );
		assert.match( result.apply.innerHTML, /Pick 01/, name + ' storage: with its Pet' );
		result.root.dispatch( 'click', { target: actionTarget( 'apply-close' ) } );
		assert.match( result.shortlist.innerHTML, new RegExp( 'Apply \\(' + ( before + 1 ) + '\\)' ), name + ' storage: the pick is kept' );
		result.root.dispatch( 'click', { target: actionTarget( 'shortlist-clear' ) } );
		assert.doesNotMatch( result.shortlist.innerHTML, /Apply \(/, name + ' storage: and Clear clears it' );
	}
}

// Several Widgets on a page share picks, but only one form is open at a time.
// An adoption list beside a needs-foster list: each form minds only its own address.
async function testAdoptionBesideFoster() {
	const page = async function ( hash ) {
		const storage = new MemoryStorage();
		if ( hash ) {
			storage.setItem( SHORTLIST_KEY + ':pawlytics', JSON.stringify( { v: 1, pets: [ { id: PAWLYTICS_PETS[ 0 ].id, name: 'Mochi', photo: '', breed: '', age: '', org: '', list: 'cat|adoptable', t: Date.now() } ] } ) );
		}
		const a = await runWidget( { hash: hash, storage: storage, limit: 0, pets: PAWLYTICS_PETS, applications: BUILTIN, others: [ { applications: undefined, needsFoster: true, foster: FOSTER_BUILTIN } ], applyRespond: function () { return response( { token: 't.1' } ); } } );
		const f = a.others[ 0 ];
		return {
			a: a,
			f: f,
			adopt: function () { a.root.dispatch( 'click', { target: petAction( 'apply-pet', PAWLYTICS_PETS[ 0 ].id ) } ); },
			foster: function () { f.root.dispatch( 'click', { target: petAction( 'foster-pet', PAWLYTICS_PETS[ 0 ].id ) } ); },
			open: function () { return [ ! a.apply.hidden, ! f.apply.hidden, a.address() ]; }
		};
	};
	const over = await page();
	over.foster();
	over.adopt();
	await settle();
	assert.deepEqual( over.open(), [ true, true, '#apply' ], 'Apply beside an open foster form opens, and stays open' );
	over.a.back();
	assert.deepEqual( over.open(), [ false, true, '#apply-foster' ], 'Back closes the last one opened' );
	over.a.back();
	assert.deepEqual( over.open(), [ false, false, '' ], 'then the first' );

	const under = await page();
	under.adopt();
	under.foster();
	await settle();
	under.a.apply.focusedIn = null;
	under.a.back();
	assert.deepEqual( under.open(), [ true, false, '#apply' ], 'and the other way round' );
	assert.ok( under.a.apply.focusedIn, 'with focus in the form still open' );
	under.foster();
	under.f.root.dispatch( 'click', { target: actionTarget( 'apply-close' ) } );
	await settle();
	assert.deepEqual( under.open(), [ true, false, '#apply' ], 'Cancel closes only its own form' );

	const below = await page();
	below.adopt();
	below.foster();
	await settle();
	below.a.root.dispatch( 'click', { target: actionTarget( 'apply-close' ) } );
	await settle();
	assert.deepEqual( below.open(), [ false, true, '#apply-foster' ], 'cancelling the form underneath leaves the other' );
	below.f.root.dispatch( 'click', { target: actionTarget( 'apply-close' ) } );
	await settle();
	assert.deepEqual( below.open(), [ false, false, '' ], 'and it stays cancelled when the other closes' );
	below.adopt();
	await settle();
	assert.deepEqual( below.open(), [ true, false, '#apply' ], 'until it is opened again' );

	// The same when the page was opened at the form's address, which has no marked step.
	for ( const hash of [ '#apply', '#apply=' + PAWLYTICS_PETS[ 0 ].id ] ) {
		const landed = await page( hash );
		assert.deepEqual( landed.open(), [ true, false, hash ] );
		landed.foster();
		await settle();
		landed.a.root.dispatch( 'click', { target: actionTarget( 'apply-close' ) } );
		landed.f.root.dispatch( 'click', { target: actionTarget( 'apply-close' ) } );
		await settle();
		assert.deepEqual( landed.open(), [ false, false, '' ], 'cancelled for good: ' + hash );
		landed.a.go( hash );
		assert.deepEqual( landed.open(), [ true, false, hash ], 'a link to it still opens it' );
	}
}

async function testWidgetsShareAPage() {
	const cats = [ { id: 'cat-1', name: 'Mochi' } ];
	const dogs = [ { id: 'dog-1', name: 'Rex' } ];
	const pick = { id: 'cat-1', name: 'Mochi', photo: '', breed: '', age: '', org: '', list: 'cat|adoptable', t: Date.now() };
	const page = function ( hash, stored, more ) {
		const storage = new MemoryStorage();
		storage.setItem( SHORTLIST_KEY + ':pawlytics', JSON.stringify( { v: 1, pets: stored } ) );
		return runWidget( Object.assign( { storage: storage, hash: hash, pets: cats, limit: 0, featured: 'newest', applications: BUILTIN, others: [ { featured: '', type: 'dog', pets: dogs }, { featured: '', type: 'cat' } ], applyRespond: function () { return response( { token: 't.1' } ); } }, more ) );
	};
	const open = function ( result ) {
		return [ result ].concat( result.others ).map( function ( w ) { return ! w.apply.hidden; } );
	};
	const grids = function ( result ) {
		return [ result ].concat( result.others ).map( function ( w ) { return ! w.grid.hidden; } );
	};

	const direct = await page( '#apply', [ pick ] );
	assert.deepEqual( open( direct ), [ false, true, false ], '#apply opens one form: the first full list\'s, not a Featured strip\'s' );
	direct.others[ 0 ].root.dispatch( 'click', { target: actionTarget( 'apply-close' ) } );
	assert.deepEqual( [ open( direct ), grids( direct ) ], [ [ false, false, false ], [ true, true, true ] ], 'Cancel leaves no form open and no list hidden' );

	const clicked = await page( '', [ pick ] );
	clicked.others[ 1 ].root.dispatch( 'click', { target: actionTarget( 'apply-open' ) } );
	clicked.go( '#apply' );
	assert.deepEqual( open( clicked ), [ false, false, true ], 'Apply opens the form of the Widget it is in, and the address change adds no other' );
	clicked.others[ 0 ].root.dispatch( 'click', { target: petAction( 'apply-pet', 'dog-1' ) } );
	assert.deepEqual( [ open( clicked ), grids( clicked ) ], [ [ false, true, false ], [ true, false, true ] ], 'a Card\'s Apply elsewhere moves the form there, bringing the other list back' );
	assert.deepEqual( clicked.replaced, [], 'without touching the address' );
	assert.match( clicked.others[ 0 ].apply.innerHTML, /Mochi[\s\S]*Rex/, 'with every pick' );
	clicked.go( '' );
	assert.deepEqual( open( clicked ), [ false, false, false ], 'Back closes it' );

	const moved = await page( '#apply=cat-1', [] );
	assert.deepEqual( open( moved ), [ false, false, true ], '#apply=ID opens the full list that has the Pet' );
	moved.go( '#apply=dog-1' );
	assert.deepEqual( [ open( moved ), grids( moved ) ], [ [ false, true, false ], [ true, false, true ] ], 'another Pet\'s address moves the form to its list' );
	moved.go( '#apply=nope' );
	assert.deepEqual( open( moved ), [ false, false, false ], 'a Pet listed nowhere closes it' );
	const same = await page( '#apply=cat-1', [], { others: [], featured: '', pets: [ cats[ 0 ], { id: 'cat-2', name: 'Otis' } ] } );
	same.go( '#apply=cat-2' );
	assert.match( same.apply.innerHTML, /Mochi[\s\S]*Otis/, 'a second Pet from the same list joins the open form' );
	assert.equal( same.apply.focusedIn, same.apply.innerHTML, 'and focus stays in it' );
}

// The form a visitor reviews is the one that is sent, even if they pick in another list meanwhile.
async function testPicksBesideAnOpenForm() {
	const posts = [];
	const result = await runWidget( {
		hash: '#apply=cat-1',
		pets: [ { id: 'cat-1', name: 'Mochi' } ],
		limit: 0,
		applications: BUILTIN,
		others: [ { type: 'dog', pets: [ { id: 'dog-1', name: 'Rex' } ] } ],
		applyRespond: function ( request ) {
			if ( request.url === TOKEN_URL ) { return response( { token: 't.1' } ); }
			posts.push( request );
			return response( { ok: true, pets: [ 'Mochi', 'Rex' ] } );
		}
	} );
	const dogs = result.others[ 0 ].root;
	const press = function ( action ) { result.root.dispatch( 'click', { target: actionTarget( action ) } ); };
	dogs.dispatch( 'change', { target: selectBox( 'dog-1', true ) } );
	assert.match( result.apply.innerHTML, /Mochi[\s\S]*Rex/, 'the Pets step follows a pick in another list' );
	dogs.dispatch( 'change', { target: selectBox( 'dog-1', false ) } );
	assert.doesNotMatch( result.apply.innerHTML, /Rex/, 'and an unpick' );
	press( 'apply-next' );
	result.root.dispatch( 'input', { target: field( 'first_name', 'Sam' ) } );
	result.root.dispatch( 'input', { target: field( 'email', 'sam@example.test' ) } );
	press( 'apply-next' );
	result.root.dispatch( 'change', { target: field( 'home_type', 'house' ) } );
	press( 'apply-next' );
	result.root.dispatch( 'change', { target: field( 'agreement', '1', true ) } );
	dogs.dispatch( 'change', { target: selectBox( 'dog-1', true ) } );
	assert.match( result.apply.innerHTML, /Mochi, Rex/, 'Review does too' );
	press( 'apply-submit' );
	await settle();
	await settle();
	assert.deepEqual( posts[ 0 ].payload.pets.map( function ( p ) { return p.name; } ), [ 'Mochi', 'Rex' ], 'so what is sent is what was shown' );
	assert.match( result.apply.innerHTML, /Thank you/ );
	assert.deepEqual( result.replaced, [ '/cats/?a=1' ], 'sending clears the address, so a reload doesn\'t start the same application again' );
}

// A standalone Adoption form follows the picks made beside it.
async function testStandaloneFormBesideWidget() {
	const posts = [];
	const result = await runWidget( {
		pets: [ { id: 'cat-1', name: 'Mochi' }, { id: 'cat-2', name: 'Otis' } ],
		limit: 0,
		applications: BUILTIN,
		form: { type: 'adoption', source: 'pawlytics', applyUrl: APPLY_URL, tokenUrl: TOKEN_URL, questions: QUESTIONS },
		applyRespond: function ( request ) {
			if ( request.url === TOKEN_URL ) { return response( { token: 't.1' } ); }
			posts.push( request );
			return response( { ok: true, pets: [ 'Mochi' ] } );
		}
	} );
	const form = result.form;
	const press = function ( action ) { form.root.dispatch( 'click', { target: actionTarget( action ) } ); };
	form.root.contains = function () { return true; };
	assert.match( form.apply.innerHTML, /pm-apply-empty/, 'with nothing picked it says where to start' );
	result.root.dispatch( 'change', { target: selectBox( 'cat-1', true ) } );
	assert.match( form.apply.innerHTML, /Step 1 of 4[\s\S]*Mochi/, 'the first pick opens it, without a reload' );
	result.root.dispatch( 'change', { target: selectBox( 'cat-2', true ) } );
	assert.match( form.apply.innerHTML, /Mochi[\s\S]*Otis/, 'the next joins it' );
	press( 'apply-next' );
	const step = form.apply.innerHTML += '<!-- not redrawn -->';
	result.root.dispatch( 'change', { target: selectBox( 'cat-2', false ) } );
	assert.equal( form.apply.innerHTML, step, 'a step that shows no Pets is not redrawn under the visitor' );
	form.root.dispatch( 'input', { target: field( 'first_name', 'Sam' ) } );
	form.root.dispatch( 'input', { target: field( 'email', 'sam@example.test' ) } );
	press( 'apply-next' );
	form.root.dispatch( 'change', { target: field( 'home_type', 'house' ) } );
	press( 'apply-next' );
	form.root.dispatch( 'change', { target: field( 'agreement', '1', true ) } );
	press( 'apply-submit' );
	await settle();
	await settle();
	assert.equal( posts.length, 1 );
	assert.match( form.apply.innerHTML, /Thank you/, 'sending clears the picks but keeps the thank-you on screen' );
	const thanks = form.apply.innerHTML += '<!-- not redrawn -->';
	result.root.dispatch( 'change', { target: selectBox( 'cat-2', true ) } );
	assert.equal( form.apply.innerHTML, thanks, 'and so does picking again' );
}

// Nothing waits for ever, and a resend is recognisable.
async function testTimeouts() {
	const never = new Promise( function () {} );
	const stalls = {
		'a stalled connection': function () { return never; },
		'a stalled body': function () { return { ok: true, status: 200, json: function () { return never; } }; }
	};
	for ( const name of Object.keys( stalls ) ) {
		const clock = fakeClock();
		const listing = await runWidget( { clock: clock, stalled: true, adoptapetUrl: 'https://www.adoptapet.com/x', respond: stalls[ name ] } );
		await settle();
		assert.deepEqual( clock.waiting(), [ 20000 ], name + ': the listing request has a limit' );
		clock.fire();
		await settle();
		assert.match( listing.grid.innerHTML, /adoptapet\.com/, name + ': then the fallback links show' );
	}

	const clock = fakeClock();
	const posts = [];
	let answer = never;
	const result = await runWidget( { clock: clock, limit: 0, applications: BUILTIN, respond: function () { return searchResponse( animals( 'Pick', 3 ) ); }, applyRespond: function ( request ) {
		if ( request.url === TOKEN_URL ) { return response( { token: 't.1' } ); }
		posts.push( request );
		return answer;
	} } );
	const press = function ( action ) { result.root.dispatch( 'click', { target: actionTarget( action ) } ); };
	result.root.dispatch( 'click', { target: petAction( 'apply-pet', 'pick-01' ) } );
	await settle();
	assert.deepEqual( clock.waiting(), [], 'an answered request leaves no timer' );
	press( 'apply-next' );
	result.root.dispatch( 'input', { target: field( 'first_name', 'Sam' ) } );
	result.root.dispatch( 'input', { target: field( 'email', 'sam@example.test' ) } );
	press( 'apply-next' );
	result.root.dispatch( 'change', { target: field( 'home_type', 'house' ) } );
	press( 'apply-next' );
	result.root.dispatch( 'change', { target: field( 'agreement', '1', true ) } );
	let late;
	answer = new Promise( function ( resolve ) { late = resolve; } );
	press( 'apply-submit' );
	assert.match( result.apply.innerHTML, /Sending/ );
	assert.deepEqual( clock.waiting(), [ 45000 ], 'sending has a longer limit' );
	clock.fire();
	await settle();
	assert.match( result.apply.innerHTML, /role="alert"[\s\S]*Send application/, 'then the visitor is told, and can send again' );
	late( response( { ok: true, pets: [ 'Pick 01' ] } ) );
	await settle();
	assert.doesNotMatch( result.apply.innerHTML, /Thank you/, 'an answer after that is ignored' );
	answer = response( { ok: true, pets: [ 'Pick 01' ] } );
	press( 'apply-submit' );
	await settle();
	await settle();
	assert.match( result.apply.innerHTML, /Thank you/ );
	assert.equal( posts[ 0 ].payload.form, posts[ 1 ].payload.form, 'a resend carries the same form id' );
	press( 'apply-close' );
	result.root.dispatch( 'click', { target: petAction( 'apply-pet', 'pick-02' ) } );
	await settle();
	for ( let i = 0; i < 3; i++ ) {
		press( 'apply-next' );
		result.root.dispatch( 'input', { target: field( 'first_name', 'Sam' ) } );
		result.root.dispatch( 'input', { target: field( 'email', 'sam@example.test' ) } );
		result.root.dispatch( 'change', { target: field( 'home_type', 'house' ) } );
	}
	press( 'apply-next' );
	result.root.dispatch( 'change', { target: field( 'agreement', '1', true ) } );
	press( 'apply-submit' );
	await settle();
	assert.equal( posts.length, 3 );
	assert.notEqual( posts[ 2 ].payload.form, posts[ 0 ].payload.form, 'the next application has its own' );
}

/* ---- Adoption pending (Applications ticket 10) -------------------------- */

function cardOf( html, id ) {
	return html.split( 'role="listitem"' ).slice( 1 ).filter( function ( part ) {
		return part.indexOf( 'data-pm-select="' + id + '"' ) !== -1 || part.indexOf( 'data-pm-id="' + id + '"' ) !== -1 || part.indexOf( '/' + id ) !== -1;
	} )[ 0 ] || '';
}

async function testAdoptionPending() {
	// Selectable: badge on the pending Pet only; Select still offered.
	let result = await runWidget( {
		applications: Object.assign( {}, BUILTIN, { pendingIds: [ 'pick-01' ], pendingSelectable: true } ),
		limit: 0,
		applyRespond: function () { return response( { token: 't.1' } ); },
		respond: function () { return searchResponse( animals( 'Pick', 2 ) ); }
	} );
	const pendingCard = cardOf( result.grid.innerHTML, 'pick-01' );
	assert.match( pendingCard, /<span class="pm-pending">Adoption pending<\/span>/, 'a Pet with an approved Application shows Adoption pending' );
	assert.doesNotMatch( cardOf( result.grid.innerHTML, 'pick-02' ), /pm-pending/, 'other Pets don\'t' );
	assert.match( pendingCard, /data-pm-select="pick-01"/, 'while pending Pets stay selectable, Select is offered' );
	result.root.dispatch( 'change', { target: selectBox( 'pick-01', true ) } );
	result.root.dispatch( 'click', { target: actionTarget( 'apply-open' ) } );
	await settle();
	assert.match( result.apply.innerHTML, /Pick 01 <span class="pm-apply-pending">\(an application is already approved\)<\/span>/, 'the form says an application is already approved' );

	// Locked: no Select, no Apply for the pending Pet, and it can't be added.
	result = await runWidget( {
		applications: Object.assign( {}, BUILTIN, { pendingIds: [ 'pick-01' ], pendingSelectable: false } ),
		limit: 0,
		applyRespond: function () { return response( { token: 't.1' } ); },
		respond: function () { return searchResponse( animals( 'Pick', 2 ) ); }
	} );
	assert.doesNotMatch( result.grid.innerHTML, /data-pm-select="pick-01"/, 'a locked pending Pet offers no Select' );
	assert.doesNotMatch( result.grid.innerHTML, /data-pm-id="pick-01"/, 'nor Apply' );
	assert.match( result.grid.innerHTML, /data-pm-select="pick-02"/, 'other Pets still do' );
	result.root.dispatch( 'change', { target: selectBox( 'pick-01', true ) } );
	result.root.dispatch( 'click', { target: petAction( 'apply-pet', 'pick-01' ) } );
	assert.equal( shortlistIn( result.storage ).length, 0, 'a locked pending Pet can\'t be added another way' );

	// Link mode: a locked pending Pet offers no Apply link either.
	result = await runWidget( {
		applications: Object.assign( {}, APPS, { pendingIds: [ 'pick-01' ], pendingSelectable: false } ),
		adoptionFormUrl: 'https://rescue.example.org/apply/',
		limit: 0,
		respond: function () { return searchResponse( animals( 'Pick', 2 ) ); }
	} );
	assert.doesNotMatch( cardOf( result.grid.innerHTML, 'pick-01' ), /pm-cta-adopt/, 'in Link mode a locked pending Pet has no Apply link' );
	assert.match( cardOf( result.grid.innerHTML, 'pick-02' ), /pm-cta-adopt/, 'other Pets keep theirs' );

	// A Pet selected before it was locked leaves the Shortlist, with a notice.
	const storage = new MemoryStorage();
	storage.setItem( SHORTLIST_KEY, JSON.stringify( { v: 1, pets: [ { id: 'pick-01', name: 'Pick 01', photo: '', breed: '', age: '', org: organizationId, t: Date.now() }, { id: 'pick-02', name: 'Pick 02', photo: '', breed: '', age: '', org: organizationId, t: Date.now() } ] } ) );
	result = await runWidget( {
		storage: storage,
		applications: Object.assign( {}, APPS, { pendingIds: [ 'pick-01' ], pendingSelectable: false } ),
		respond: function () { return searchResponse( animals( 'Pick', 2 ) ); }
	} );
	assert.deepEqual( shortlistIn( storage ).map( function ( p ) { return p.id; } ), [ 'pick-02' ], 'a locked pending Pet is dropped from a saved Shortlist' );
	assert.match( result.shortlist.innerHTML, /Pick 01 already has an approved application/, 'and the strip says why' );

	// Storage that refuses writes must not loop the drop forever.
	const readOnly = new MemoryStorage();
	readOnly.setItem( SHORTLIST_KEY, storage.getItem( SHORTLIST_KEY ).replace( '"pets":[', '"pets":[{"id":"pick-01","name":"Pick 01","photo":"","breed":"","age":"","org":"' + organizationId + '","t":' + Date.now() + '},' ) );
	readOnly.setItem = function () { throw new Error( 'quota' ); };
	result = await runWidget( {
		storage: readOnly,
		applications: Object.assign( {}, APPS, { pendingIds: [ 'pick-01' ], pendingSelectable: false } ),
		respond: function () { return searchResponse( animals( 'Pick', 2 ) ); }
	} );
	assert.match( result.shortlist.innerHTML, /Selected:/, 'with storage refusing writes, the strip still renders' );

	// Ids are matched as text, and a malformed list is ignored.
	result = await runWidget( {
		applications: Object.assign( {}, APPS, { pendingIds: 'pick-01', pendingSelectable: true } ),
		respond: function () { return searchResponse( animals( 'Pick', 1 ) ); }
	} );
	assert.doesNotMatch( result.grid.innerHTML, /pm-pending/, 'a malformed pending list marks nothing' );
}

/* ---- Hosted form prefill (Applications ticket 03) ----------------------- */

function shortlistApplyHref( result ) {
	const m = /<a class="pm-btn pm-btn-brand" href="([^"]*)"/.exec( result.shortlist.innerHTML );
	return m ? m[ 1 ] : null;
}

async function prefillWidget( formUrl, param ) {
	const result = await runWidget( {
		applications: Object.assign( {}, APPS, param === undefined ? {} : { prefillParam: param } ),
		adoptionFormUrl: formUrl,
		limit: 0,
		respond: function () { return searchResponse( animals( 'Pick', 2 ) ); }
	} );
	result.root.dispatch( 'change', { target: selectBox( 'pick-01', true ) } );
	result.root.dispatch( 'change', { target: selectBox( 'pick-02', true ) } );
	return result;
}

async function testHostedFormPrefill() {
	const both = 'Pick%2001%20(ID%20pick-01)%2C%20Pick%2002%20(ID%20pick-02)';

	let result = await prefillWidget( 'https://rescue.example.org/apply/', 'prefill_Pets' );
	assert.equal( shortlistApplyHref( result ), 'https://rescue.example.org/apply/?prefill_Pets=' + both, 'Apply writes the selected Pets into the named field as "Name (ID n), …"' );
	assert.match( result.grid.innerHTML, /href="https:\/\/rescue\.example\.org\/apply\/\?pet=Pick%2001&amp;pet_id=pick-01&amp;prefill_Pets=Pick%2001%20\(ID%20pick-01\)"/, 'a Card\'s Apply keeps pet and pet_id, and fills the named field with its own Pet' );

	result = await prefillWidget( 'https://rescue.example.org/apply/?ref=site#top', 'prefill_Pets' );
	assert.equal( shortlistApplyHref( result ), 'https://rescue.example.org/apply/?ref=site&amp;prefill_Pets=' + both + '#top', 'an existing query string is kept and the fragment stays last' );

	result = await prefillWidget( 'https://forms.example.test/f?', 'entry.1234567' );
	assert.equal( shortlistApplyHref( result ), 'https://forms.example.test/f?entry.1234567=' + both, 'a URL ending in ? gets no doubled separator' );

	result = await prefillWidget( 'https://rescue.example.org/apply/', 'prefill_Cats of interest' );
	assert.match( shortlistApplyHref( result ), /\?prefill_Cats%20of%20interest=Pick%2001/, 'the field name is encoded too' );

	result = await prefillWidget( 'https://rescue.example.org/apply/' );
	assert.equal( shortlistApplyHref( result ), 'https://rescue.example.org/apply/', 'without a prefill field, Apply opens the form unprefilled' );
	assert.doesNotMatch( result.grid.innerHTML, /prefill_/, 'and Cards add nothing' );
}

const PAWLYTICS_PETS = [
	{ id: 'pl-0001', name: 'Fixture One', breed: 'Domestic Shorthair', size: '', age: '', city: '', state: '', bio: '', photo: 'https://img.example.test/1-640.jpg', url: 'https://rescue.example.org/pets/fixture-one-a1b2c3/', internal: true, sex: 'female' },
	{ id: 'pl-0002', name: 'Fixture Two', breed: 'Tabby', size: '', age: '', city: '', state: '', bio: '', photo: '', url: 'https://rescue.example.org/pets/fixture-two-b2c3d4/', internal: true, sex: 'male' }
];

async function testPawlytics() {
	// The server prints the Pets: nothing is fetched, resolved or cached, and Cards are painted.
	const result = await runWidget( {
		pets: PAWLYTICS_PETS,
		applications: APPS,
		adoptionFormUrl: 'https://rescue.example.org/apply/',
		respond: function () { throw new Error( 'a Pawlytics Widget must not query Petfinder' ); }
	} );
	assert.deepEqual( result.calls, [], 'a Pawlytics Widget makes no request at all (no Petfinder, no cache)' );
	assert.equal( result.errors.length, 0, 'and reports no error' );
	assert.match( result.grid.innerHTML, /Fixture One/, 'the Cards are painted from the page\'s own data' );
	assert.match( result.grid.innerHTML, /<h4 class="pm-name"/, 'in the full Widget, Card names stay h4' );
	assert.match( result.grid.innerHTML, /<div class="pm-card[^"]*" role="listitem"/, 'each Card is a list item (a div: HTML doesn\'t allow that role on article)' );
	assert.doesNotMatch( result.grid.innerHTML, /<article/, 'never an article with a list role' );
	assert.match( result.grid.innerHTML, /Fixture Two/, 'every Pet is painted' );
	assert.equal( result.petIndex.hidden, true, 'the plain Pet links give way to the Cards' );
	assert.equal( result.storage.getItem( 'pmcache:v2:' ), null, 'nothing is written to the visitor cache' );

	// A Pet page is on this site: same tab, no "opens in a new tab".
	assert.match( result.grid.innerHTML, /href="https:\/\/rescue\.example\.org\/pets\/fixture-one-a1b2c3\/"(?![^>]*target=)/, 'a Card links to its Pet page in the same tab' );
	assert.doesNotMatch( result.grid.innerHTML, /pets\/fixture-one-a1b2c3\/"[^>]*target="_blank"/, 'never in a new tab' );
	assert.doesNotMatch( result.grid.innerHTML, /View profile<\/span><span class="pm-sr-only"> \(opens in a new tab\)/, 'and doesn\'t claim to' );
	// The hosted Apply still opens elsewhere, and says so.
	assert.match( result.grid.innerHTML, /pm-cta-adopt"[^>]*target="_blank"[^>]*>[\s\S]*?opens in a new tab/, 'an Apply link to a hosted form still opens a new tab' );

	// The Shortlist is per source: a pick made on Petfinder is not seen here, and the other way round.
	const storage = new MemoryStorage();
	seedShortlist( storage, [ { id: 'pl-0001', name: 'Fixture One', photo: '', url: '' } ] );
	const other = await runWidget( { pets: PAWLYTICS_PETS, applications: APPS, storage: storage, respond: function () { throw new Error( 'no fetch' ); } } );
	assert.doesNotMatch( other.shortlist.innerHTML, /Selected: Fixture One/, 'picks saved under the Petfinder key are not carried into a Pawlytics site' );
	assert.equal( storage.getItem( 'pmshortlist:v1:pawlytics' ), null, 'the Pawlytics site keeps its own, empty, list' );
	assert.notEqual( storage.getItem( SHORTLIST_KEY ), null, 'and the old list is left where it was' );
	other.root.dispatch( 'change', { target: selectBox( 'pl-0002', true ) } );
	assert.notEqual( storage.getItem( 'pmshortlist:v1:pawlytics' ), null, 'a pick on a Pawlytics site is saved under its own key' );

	// A Petfinder Widget is untouched by all this: it still fetches, and its links open a new tab.
	const pf = await runWidget( { respond: function () { return searchResponse( animals( 'Plain', 2 ) ); } } );
	assert.ok( pf.calls.length > 0, 'a Petfinder Widget still fetches from Petfinder' );
	assert.match( pf.grid.innerHTML, /pm-name-link" href="[^"]*" target="_blank" rel="noopener noreferrer"/, 'and its Cards still open Petfinder in a new tab' );
}

async function testPawlyticsFilters() {
	const pets = [
		{ id: 'g1', name: 'Dog Friend', breed: 'Tabby', age: 'Young', ageText: '2 years, 3 months', size: '', bio: '', photo: '', url: 'https://rescue.example.org/pets/g1/', internal: true, sex: 'Female', good: [ 'Dogs', 'Children' ] },
		{ id: 'g2', name: 'Cat Only', breed: 'Tabby', age: 'Adult', ageText: '4 years', size: '', bio: '', photo: '', url: 'https://rescue.example.org/pets/g2/', internal: true, sex: 'Male', good: [ 'Cats' ] },
		{ id: 'g3', name: 'Unknown Flags', breed: 'Tabby', age: '', ageText: '', size: '', bio: '', photo: '', url: 'https://rescue.example.org/pets/g3/', internal: true, sex: '', good: [ 'Dogs', 'Cats', 'Children' ] }
	];
	const result = await runWidget( { pets: pets, limit: 10, strings: { sex: 'Sex', goodWith: 'Good with' }, respond: function () { throw new Error( 'no fetch' ); } } );
	// The server's order (in the site's language) wins over the script's English list.
	const translated = await runWidget( { pets: [ Object.assign( {}, pets[ 0 ], { sex: 'Weiblich' } ), Object.assign( {}, pets[ 1 ], { sex: 'Männlich' } ) ], valueOrder: { sex: [ 'Weiblich', 'Männlich' ] }, limit: 10, respond: function () { throw new Error( 'no fetch' ); } } );
	assert.deepEqual( translated.controls.sex.options.map( function ( o ) { return o.value; } ), [ 'all', 'Weiblich', 'Männlich' ], 'a translated site keeps the sensible order the server sends' );
	assert.deepEqual( result.controls.sex.options.map( function ( o ) { return o.value; } ), [ 'all', 'Female', 'Male' ], 'the Sex filter offers the sexes present' );
	assert.deepEqual( result.controls.good.options.map( function ( o ) { return o.value; } ), [ 'all', 'Dogs', 'Cats', 'Children' ], 'Good with offers each group once, in a sensible order' );
	assert.match( result.grid.innerHTML, /<div class="pm-badge">2 years, 3 months<\/div>/, 'a Card shows the real age' );
	assert.doesNotMatch( result.grid.innerHTML, /pm-badge">Young/, 'not the age group' );

	result.controls.good.value = 'Dogs';
	result.controls.good.dispatch( 'change' );
	assert.match( result.grid.innerHTML, /Dog Friend/, 'Good with dogs keeps a Pet known to be fine with dogs' );
	assert.match( result.grid.innerHTML, /Unknown Flags/, 'and one whose flag is unknown (never hidden wrongly)' );
	assert.doesNotMatch( result.grid.innerHTML, /Cat Only/, 'and leaves out one known not to be' );
	assert.match( result.chips.innerHTML, /Good with: Dogs/, 'the filter shows as a Chip like the others' );

	result.controls.sex.value = 'Male';
	result.controls.sex.dispatch( 'change' );
	assert.doesNotMatch( result.grid.innerHTML, /Dog Friend|Cat Only|Unknown Flags/, 'filters combine: no male Pet is fine with dogs here' );
	assert.match( result.chips.innerHTML, /Sex: Male/, 'with a Chip for each' );
	result.controls.good.value = 'all';
	result.controls.good.dispatch( 'change' );
	assert.match( result.grid.innerHTML, /Cat Only/, 'and lifting one shows the Pets the other allows' );
	assert.doesNotMatch( result.grid.innerHTML, /Dog Friend/, 'and still applies the other' );

	// A Petfinder Card (no real age) still shows its age group and size.
	const one = animal( 'pf-1', 'Petfinder Pet' );
	one.physical = { age: { label: 'Adult' }, size: { label: 'Small' }, breed: { primary: 'Tabby' } };
	const pf = await runWidget( { respond: function () { return searchResponse( [ one ] ); } } );
	assert.match( pf.grid.innerHTML, /<div class="pm-badge">Adult · Small<\/div>/, 'a Petfinder Card still shows its age group and size' );
}

async function testFeaturedStrip() {
	// A strip has no filters, chips or count: the Widget still paints its Cards.
	const result = await runWidget( { pets: PAWLYTICS_PETS, featured: 'newest', limit: 2, respond: function () { throw new Error( 'no fetch' ); } } );
	assert.deepEqual( result.calls, [], 'a Featured strip makes no request' );
	assert.equal( result.errors.length, 0, 'and reports no error' );
	assert.match( result.grid.innerHTML, /Fixture One[\s\S]*Fixture Two/, 'it paints the picked Pets with the Widget\'s Card template' );
	assert.match( result.grid.innerHTML, /class="pm-card/, 'as Cards' );
	assert.match( result.grid.innerHTML, /<h3 class="pm-name"/, 'whose names are h3, under the strip\'s h2' );
	assert.doesNotMatch( result.grid.innerHTML, /<h4 class="pm-name"/, 'not h4' );
}

async function main() {
	assertEs5ProductionSyntax();
	await testUnsafeAddresses();
	await testFoldedFilters();
	await testAllowListAndDefaultParity();
	await testNewestOrderingLimitAndRecordShape();
	await testStoryLength();
	await testVisitorAndSharedCacheSeparation();
	await testRichDescriptionDowngrade();
	await testNewestSortFallback();
	await testPublicationMetadataFallbackKeepsRichProbe();
	await testCombinedRichAndNewestFallbacks();
	await testLaterNewestPageRestartsDefaultOrdering();
	await testExistingUiBehaviorContracts();
	await testDedupeAcrossPages();
	await testPartialOrganizationNotCached();
	await testStaleVisitorCachePruned();
	await testShortlistOffByDefault();
	await testShortlistSelectCapAndStrip();
	await testShortlistPersistsPrunesAndExpires();
	await testShortlistPausedStrip();
	await testShortlistPruneOnlyFromFreshListings();
	await testShortlistKeptByListingsThatCantTell();
	await testBuiltinApplication();
	await testBuiltinApplicationServerErrors();
	await testBuiltinChoicesQuestion();
	await testStandaloneFosterForm();
	await testStandaloneAdoptionForm();
	await testNeedsFosterList();
	await testNeedsFosterEmptyAndLink();
	await testBuiltinOpensFromHashAndCancels();
	await testApplyLinkFromPetPage();
	await testPicksWithoutStorage();
	await testPicksBar();
	await testLoadMoreAfterForm();
	await testLeavingTheForm();
	await testFormFocusAndExpiry();
	await testWidgetsShareAPage();
	await testAdoptionBesideFoster();
	await testPicksBesideAnOpenForm();
	await testStandaloneFormBesideWidget();
	await testTimeouts();
	await testAdoptionPending();
	await testHostedFormPrefill();
	await testPawlytics();
	await testPawlyticsFilters();
	await testFeaturedStrip();
	console.log( 'JAVASCRIPT SORT CONTRACT VERIFICATION PASSED' );
}

main().catch( function ( error ) {
	console.error( error && error.stack ? error.stack : error );
	process.exitCode = 1;
} );
