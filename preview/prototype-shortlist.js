/* PROTOTYPE — throwaway. Three Shortlist + built-in Adoption form variants,
 * switchable with ?variant=A|B|C (see prototype-shortlist.php). In-memory
 * state only; nothing is stored or submitted. */
( function () {
	'use strict';

	var MAX = 3;
	var params = new URLSearchParams( location.search );
	var variant = ( params.get( 'variant' ) || 'A' ).toUpperCase();
	var VARIANTS = { A: 'Docked bar + inline form', B: 'Drawer + short steps', C: 'Select + full-page stepper' };
	if ( ! VARIANTS[ variant ] ) { variant = 'A'; }

	var state = { shortlist: [], formMode: params.get( 'mode' ) || 'built-in', view: 'browse', step: 0, notice: '' };
	var wrap = document.querySelector( '.pm-wrap' );
	var grid = document.querySelector( '.pm-grid' );
	var body = document.querySelector( '.pm-body' );
	var live = document.createElement( 'div' );
	live.className = 'pm-sr-only';
	live.setAttribute( 'role', 'status' );
	document.body.appendChild( live );

	// Read the preview's real Cards into Pet snapshots (public fields only).
	var pets = Array.prototype.map.call( grid.querySelectorAll( '.pm-card' ), function ( card, i ) {
		return {
			id: 'pet-' + ( i + 1 ),
			name: card.querySelector( '.pm-name' ).textContent.trim(),
			breed: ( card.querySelector( '.pm-breed' ) || {} ).textContent || '',
			photo: card.querySelector( '.pm-card-img' ).src,
			card: card
		};
	} );

	function has( id ) { return state.shortlist.indexOf( id ) !== -1; }
	function pet( id ) { return pets.filter( function ( p ) { return p.id === id; } )[ 0 ]; }
	function say( text ) { live.textContent = text; state.notice = text; }

	function toggle( id ) {
		var p = pet( id );
		if ( has( id ) ) {
			state.shortlist = state.shortlist.filter( function ( x ) { return x !== id; } );
			say( p.name + ' removed from your shortlist (' + state.shortlist.length + ' of ' + MAX + ')' );
		} else if ( state.shortlist.length >= MAX ) {
			say( 'Your shortlist is full: one application covers up to ' + MAX + ' pets. Remove one to add ' + p.name + '.' );
		} else {
			state.shortlist.push( id );
			say( p.name + ' added to your shortlist (' + state.shortlist.length + ' of ' + MAX + ')' );
		}
		render();
	}

	function petsHtml() {
		return '<div class="pt-pets">' + state.shortlist.map( function ( id ) {
			var p = pet( id );
			return '<span class="pt-pet"><img src="' + p.photo + '" alt="">' + p.name + ' <button class="pt-link" data-remove="' + id + '" aria-label="Remove ' + p.name + '">×</button></span>';
		} ).join( '' ) + '</div>';
	}

	function pausedHtml() {
		return '<p class="pt-notice">Applications are paused: we\'re at capacity until March. Your shortlist is saved.</p>';
	}

	// Placeholder questions until the real list arrives.
	var STEPS = [
		{ title: 'Pets', html: function () { return petsHtml() + '<p>Applying for ' + state.shortlist.length + ' pet(s). You can add up to ' + MAX + '.</p>'; } },
		{ title: 'About you', html: function () { return field( 'Full name', 'text' ) + field( 'Email', 'email' ) + field( 'Phone', 'tel' ) + field( 'City / ZIP', 'text' ); } },
		{ title: 'Home', html: function () { return select( 'Housing', [ 'Own', 'Rent' ] ) + field( 'Other pets at home', 'text' ) + field( 'Children (ages)', 'text' ); } },
		{ title: 'Review', html: function () { return petsHtml() + '<label class="pt-select"><input type="checkbox"> I confirm these answers are true</label>'; } }
	];
	function field( label, type ) { var id = 'pt-' + label.replace( /\W+/g, '' ); return '<div class="pt-field"><label for="' + id + '">' + label + '</label><input id="' + id + '" type="' + type + '"></div>'; }
	function select( label, opts ) { var id = 'pt-' + label.replace( /\W+/g, '' ); return '<div class="pt-field"><label for="' + id + '">' + label + '</label><select id="' + id + '">' + opts.map( function ( o ) { return '<option>' + o + '</option>'; } ).join( '' ) + '</select></div>'; }

	function stepsNav() {
		return '<ol class="pt-steps">' + STEPS.map( function ( s, i ) { return '<li' + ( i === state.step ? ' aria-current="step"' : '' ) + '>' + ( i + 1 ) + ' ' + s.title + '</li>'; } ).join( '' ) + '</ol>';
	}
	function stepButtons() {
		var last = state.step === STEPS.length - 1;
		return '<div class="pt-dock" style="position:static;box-shadow:none">' +
			( state.step > 0 ? '<button class="pt-link" data-step="-1">Back</button>' : '<button class="pt-link" data-close>Cancel</button>' ) +
			'<span class="pt-spacer"></span><button class="pt-primary" data-step="1">' + ( last ? 'Submit application' : 'Next' ) + '</button></div>';
	}
	function submittedHtml() {
		return '<p class="pt-notice">Thanks! We received your application for ' + state.shortlist.map( function ( id ) { return pet( id ).name; } ).join( ', ' ) + '. We\'ll email you within 3 days.</p>';
	}

	/* ---- per-variant card controls ---- */
	pets.forEach( function ( p ) {
		var row = p.card.querySelector( '.pm-cta-row' );
		if ( variant === 'A' ) {
			var b = document.createElement( 'button' );
			b.type = 'button'; b.className = 'pt-toggle'; b.setAttribute( 'data-toggle', p.id );
			row.insertBefore( b, row.firstChild );
		} else if ( variant === 'B' ) {
			var h = document.createElement( 'button' );
			h.type = 'button'; h.className = 'pt-heart'; h.setAttribute( 'data-toggle', p.id );
			p.card.querySelector( '.pm-card-media' ).appendChild( h );
		} else {
			var l = document.createElement( 'label' );
			l.className = 'pt-select';
			l.innerHTML = '<input type="checkbox" data-toggle="' + p.id + '"> Select ' + p.name;
			row.parentNode.insertBefore( l, row );
		}
	} );

	var dock = document.createElement( 'div' );
	var panel = document.createElement( 'section' );
	panel.className = 'pt-panel pt-hidden';
	panel.setAttribute( 'aria-label', 'Adoption application' );
	var chip = document.createElement( 'button' );
	var drawerBack = document.createElement( 'div' );
	var drawer = document.createElement( 'aside' );
	var strip = document.createElement( 'div' );

	if ( variant === 'A' ) {
		dock.className = 'pt-dock';
		grid.parentNode.insertBefore( dock, grid.nextSibling );
		dock.parentNode.insertBefore( panel, dock.nextSibling );
	} else if ( variant === 'B' ) {
		chip.type = 'button'; chip.className = 'pt-chip';
		wrap.style.position = 'relative';
		wrap.appendChild( chip );
		drawerBack.className = 'pt-drawer-back pt-hidden';
		drawer.className = 'pt-drawer pt-hidden';
		drawer.setAttribute( 'aria-label', 'Your shortlist' );
		document.body.appendChild( drawerBack );
		document.body.appendChild( drawer );
		// The drawer sits outside the Widget, so give it the Widget's tokens and font.
		var cs = getComputedStyle( wrap );
		[ '--pm-brand', '--pm-brand-rgb', '--pm-on-brand', '--pm-ink', '--pm-line', '--pm-surface', '--pm-muted', '--pm-canvas' ].forEach( function ( v ) {
			drawer.style.setProperty( v, cs.getPropertyValue( v ) );
		} );
		drawer.style.fontFamily = cs.fontFamily;
		drawer.style.color = cs.color;
	} else {
		strip.className = 'pt-strip';
		grid.parentNode.insertBefore( strip, grid );
		grid.parentNode.insertBefore( panel, grid );
	}

	function render() {
		var n = state.shortlist.length;
		var paused = state.formMode === 'off';
		document.querySelectorAll( '[data-toggle]' ).forEach( function ( el ) {
			var on = has( el.getAttribute( 'data-toggle' ) );
			var name = pet( el.getAttribute( 'data-toggle' ) ).name;
			if ( el.type === 'checkbox' ) { el.checked = on; return; }
			el.setAttribute( 'aria-pressed', on ? 'true' : 'false' );
			if ( variant === 'A' ) { el.textContent = on ? '✓ On shortlist' : '+ Add to shortlist'; }
			else { el.textContent = on ? '♥' : '♡'; el.setAttribute( 'aria-label', ( on ? 'Remove ' : 'Add ' ) + name + ( on ? ' from' : ' to' ) + ' your shortlist' ); }
		} );

		if ( variant === 'A' ) {
			dock.classList.toggle( 'pt-hidden', ! n && state.view === 'browse' );
			dock.innerHTML = '<span class="pt-thumbs">' + state.shortlist.map( function ( id ) { return '<img src="' + pet( id ).photo + '" alt="' + pet( id ).name + '">'; } ).join( '' ) + '</span>' +
				'<span class="pt-count">My shortlist · ' + n + ' of ' + MAX + '</span><span class="pt-spacer"></span>' +
				( paused ? '<span>Applications are paused</span>' : '<button class="pt-primary" data-apply' + ( n ? '' : ' disabled' ) + '>Apply for these pets</button>' ) +
				' <button class="pt-link" data-clear>Clear</button>';
			panel.classList.toggle( 'pt-hidden', state.view === 'browse' );
			if ( state.view === 'form' ) {
				panel.innerHTML = '<h3>Apply for these pets</h3>' + petsHtml() + STEPS.slice( 1 ).map( function ( s ) { return '<h4>' + s.title + '</h4>' + s.html(); } ).join( '' ) + '<button class="pt-primary" data-submit>Submit application</button>';
			} else if ( state.view === 'done' ) { panel.innerHTML = submittedHtml(); }
			if ( paused && state.view === 'form' ) { panel.innerHTML = pausedHtml(); }
		} else if ( variant === 'B' ) {
			chip.textContent = '♥ Shortlist (' + n + ')';
			var open = state.view !== 'browse';
			drawer.classList.toggle( 'pt-hidden', ! open );
			drawerBack.classList.toggle( 'pt-hidden', ! open );
			if ( state.view === 'list' ) {
				drawer.innerHTML = '<h3>My shortlist</h3>' + ( n ? petsHtml() : '<p>Tap ♡ on a cat to add it.</p>' ) + '<p>' + n + ' of ' + MAX + '</p>' +
					( paused ? pausedHtml() : '<button class="pt-primary" data-apply' + ( n ? '' : ' disabled' ) + '>Apply for these pets</button>' ) + ' <button class="pt-link" data-close>Keep browsing</button>';
			} else if ( state.view === 'form' ) {
				drawer.innerHTML = '<h3>Application</h3>' + stepsNav() + STEPS[ state.step ].html() + stepButtons();
			} else if ( state.view === 'done' ) {
				drawer.innerHTML = submittedHtml() + '<button class="pt-link" data-close>Close</button>';
			}
		} else {
			strip.innerHTML = '<strong>' + ( n ? 'Selected: ' + state.shortlist.map( function ( id ) { return pet( id ).name; } ).join( ', ' ) : 'Select up to ' + MAX + ' cats to apply for together' ) + '</strong><span class="pt-spacer"></span>' +
				( paused ? '<span>Applications are paused</span>' : '<button class="pt-primary" data-apply' + ( n ? '' : ' disabled' ) + '>Apply (' + n + ')</button>' ) +
				( n ? ' <button class="pt-link" data-clear>Clear</button>' : '' );
			var applying = state.view !== 'browse';
			grid.classList.toggle( 'pt-hidden', applying );
			strip.classList.toggle( 'pt-hidden', applying );
			panel.classList.toggle( 'pt-hidden', ! applying );
			if ( state.view === 'form' ) { panel.innerHTML = '<h3>Adoption application</h3>' + stepsNav() + STEPS[ state.step ].html() + stepButtons(); }
			else if ( state.view === 'done' ) { panel.innerHTML = submittedHtml() + '<button class="pt-link" data-close>Back to the cats</button>'; }
		}
		renderState();
	}

	document.addEventListener( 'click', function ( e ) {
		var t = e.target.closest( '[data-toggle],[data-remove],[data-apply],[data-clear],[data-close],[data-step],[data-submit]' );
		if ( ! t ) {
			if ( e.target === chip ) { state.view = 'list'; render(); }
			if ( e.target === drawerBack ) { state.view = 'browse'; render(); }
			return;
		}
		if ( t.hasAttribute( 'data-toggle' ) ) { e.preventDefault(); toggle( t.getAttribute( 'data-toggle' ) ); return; }
		if ( t.hasAttribute( 'data-remove' ) ) { toggle( t.getAttribute( 'data-remove' ) ); return; }
		if ( t.hasAttribute( 'data-apply' ) ) { state.view = 'form'; state.step = 0; if ( variant === 'A' ) { state.step = 1; } render(); return; }
		if ( t.hasAttribute( 'data-clear' ) ) { state.shortlist = []; say( 'Shortlist cleared' ); render(); return; }
		if ( t.hasAttribute( 'data-close' ) ) { state.view = 'browse'; render(); return; }
		if ( t.hasAttribute( 'data-submit' ) ) { state.view = 'done'; render(); return; }
		if ( t.hasAttribute( 'data-step' ) ) {
			var next = state.step + Number( t.getAttribute( 'data-step' ) );
			if ( next >= STEPS.length ) { state.view = 'done'; } else { state.step = Math.max( 0, next ); }
			render();
		}
	} );

	/* ---- floating switcher + state readout (prototype chrome) ---- */
	var keys = Object.keys( VARIANTS );
	var sw = document.createElement( 'div' );
	sw.id = 'pt-switcher';
	sw.innerHTML = '<button data-go="-1" aria-label="Previous variant">←</button><span title="' + VARIANTS[ variant ] + '">' + variant + '<span class="pt-wide"> · ' + VARIANTS[ variant ] + '</span></span><button data-go="1" aria-label="Next variant">→</button>' +
		'<select aria-label="Form mode"><option value="built-in">Form: built-in</option><option value="off">Form: off (paused)</option></select>';
	document.body.appendChild( sw );
	sw.querySelector( 'select' ).value = state.formMode;
	function go( d ) {
		var i = ( keys.indexOf( variant ) + d + keys.length ) % keys.length;
		params.set( 'variant', keys[ i ] );
		location.search = params.toString();
	}
	sw.addEventListener( 'click', function ( e ) { var b = e.target.closest( '[data-go]' ); if ( b ) { go( Number( b.getAttribute( 'data-go' ) ) ); } } );
	sw.querySelector( 'select' ).addEventListener( 'change', function ( e ) { state.formMode = e.target.value; params.set( 'mode', state.formMode ); history.replaceState( null, '', '?' + params.toString() ); render(); } );
	document.addEventListener( 'keydown', function ( e ) {
		if ( e.target.closest( 'input,textarea,select,[contenteditable]' ) ) { return; }
		if ( e.key === 'ArrowLeft' ) { go( -1 ); } else if ( e.key === 'ArrowRight' ) { go( 1 ); }
	} );
	var readout = document.createElement( 'pre' );
	readout.id = 'pt-state';
	readout.title = 'Prototype state (click to collapse)';
	readout.addEventListener( 'click', function () { readout.classList.toggle( 'is-collapsed' ); } );
	readout.classList.add( 'is-collapsed' );
	document.body.appendChild( readout );
	function renderState() {
		readout.textContent = 'variant ' + variant + ' · form ' + state.formMode + ' · view ' + state.view + ( state.view === 'form' ? ' step ' + ( state.step + 1 ) : '' ) +
			'\nshortlist [' + state.shortlist.map( function ( id ) { return pet( id ).name; } ).join( ', ' ) + '] ' + state.shortlist.length + '/' + MAX +
			( state.notice ? '\nannounced: ' + state.notice : '' );
	}

	render();
}() );
