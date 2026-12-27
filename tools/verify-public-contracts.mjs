/**
 * Public contracts that no behavior test would notice losing: the names other
 * sites' CSS and scripts may rely on, the design rules the stylesheet keeps,
 * and the two lists of files that must not ship.
 *
 * Usage: node tools/verify-public-contracts.mjs
 */
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve( path.dirname( fileURLToPath( import.meta.url ) ), '..' );
const read = ( file ) => fs.readFileSync( path.join( root, file ), 'utf8' );
const css = read( 'assets/css/purrfect-match.css' ).replace( /\/\*[\s\S]*?\*\//g, '' );
const js = read( 'assets/js/purrfect-match.js' );
const template = read( 'templates/widget.php' );
const publicCode = css + js + template;
const failures = [];
const must = ( ok, why ) => ok || failures.push( why );

// Names a site's own CSS or script may use. (pm-paw, the paw beside each name,
// was retired on purpose: see DESIGN.md, "Decoration says something or goes".)
for ( const hook of [ 'data-pm-config', 'data-pm-grid', 'data-pm-filter', 'data-pm-count', 'data-pm-status', 'data-pm-chips', 'data-pm-more', 'data-pm-action' ] ) {
	must( js.includes( hook ) && template.includes( hook ), `the hook ${ hook } is gone from the template or the script` );
}
for ( const name of [ 'pm-media-link', 'pm-name-link', 'pm-links', 'pm-powered', 'pm-count-pill', 'pm-loading', 'pm-paws' ] ) {
	must( publicCode.includes( name ), `the CSS class ${ name } is gone` );
}
for ( const token of [ '--pm-ink', '--pm-focus', '--pm-ring', '--pm-radius', '--pm-photo-position' ] ) {
	must( css.includes( token + ':' ) || css.includes( `var(${ token },` ), `the CSS token ${ token } is gone` );
}

// Nothing hides the pets, and design rules hold.
for ( const [ , selector, body ] of css.matchAll( /([^{}]+)\{([^{}]*)\}/g ) ) {
	// A state, such as a Card turned to its Story, may hide one side.
	const parts = selector.split( ',' ).map( ( one ) => one.trim() ).filter( ( one ) => ! /\.is-/.test( one ) );
	if ( parts.some( ( one ) => /(?:\.pm-(?:grid|card|card-inner|card-front|body|shell)|\[data-pm-grid\])(?:\s*>\s*\*)?$|^\.pm-wrap$/.test( one ) ) ) {
		must( ! /display:\s*none|visibility:\s*hidden|opacity:\s*0?\.?0+\s*(?:!important\s*)?(?:;|$)/.test( body ), `${ selector.trim() } hides the pets` );
	}
	for ( const [ , value ] of body.matchAll( /transition(?:-property)?:([^;]*)/g ) ) {
		const names = value.replace( /\([^)]*\)|!important/g, '' ).split( ',' ).map( ( one ) => one.trim().split( /\s+/ )[ 0 ] );
		must( names.every( ( name ) => [ 'transform', 'opacity', 'visibility', 'none' ].includes( name ) ), `${ selector.trim() } animates more than transform, opacity and visibility` );
	}
}
must( template.includes( ' pm-filters-fold pm-filters-folded' ), 'the filters no longer arrive folded, so on phones the page jumps when the script folds them' );
must( /@media\s*\(prefers-reduced-motion:\s*reduce\)/.test( css ), 'there is no reduced-motion style' );
must( ! /#000(?:000)?\b/i.test( publicCode ), 'pure black is used; the palette is warm' );
must( ! /(?:linear|radial|conic)-gradient\s*\(/.test( css ), 'the Widget uses a gradient' );
must( ! /unsplash\.com/.test( publicCode + read( 'preview/public.php' ) ), 'a picture comes from unsplash.com' );
must( /class="pm-skel"\s+role="listitem"/.test( js ), 'the loading list has no list items for screen readers' );

// The two lists of files that must not ship name the same paths.
const lines = ( file ) => read( file ).split( '\n' ).map( ( line ) => line.trim() ).filter( ( line ) => line && ! line.startsWith( '#' ) );
const ignored = new Set( lines( '.gitattributes' ).filter( ( line ) => /\sexport-ignore$/.test( line ) ).map( ( line ) => line.split( /\s+/ )[ 0 ] ) );
const dist = new Set( lines( '.distignore' ) );
const clutter = new Set( lines( '.gitignore' ).map( ( line ) => line.replace( /^\/|\/$/g, '' ) ) );
for ( const one of ignored ) {
	must( dist.has( one ), `${ one } is in .gitattributes but not .distignore` );
}
for ( const one of dist ) {
	must( ignored.has( one ) || clutter.has( one.replace( /^\/|\/$/g, '' ) ), `${ one } is in .distignore but not .gitattributes (or .gitignore)` );
}

if ( failures.length ) {
	console.error( 'PUBLIC CONTRACTS FAILED\n- ' + failures.join( '\n- ' ) );
	process.exit( 1 );
}
console.log( 'PUBLIC CONTRACTS VERIFICATION PASSED' );
