/**
 * Front-end stylesheet contracts: the rules that keep host themes out.
 *
 * - Every selector carries .pm-wrap: a bare .pm-title loses to `.entry-content h2`.
 * - Sizes use --pm-unit, never rem: a theme with a 62.5% root would shrink them.
 * - A filled button locks its background with its text color, never one alone.
 *
 * Usage: node tools/verify-css.mjs [stylesheet]
 */
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve( path.dirname( fileURLToPath( import.meta.url ) ), '..' );
const file = process.argv[ 2 ] || path.join( root, 'assets', 'css', 'purrfect-match.css' );
const css = fs.readFileSync( file, 'utf8' ).replace( /\/\*[\s\S]*?\*\//g, ( c ) => c.replace( /[^\n]/g, ' ' ) );
const failures = [];
const rules = [];
const stack = [];
let start = 0;
let quote = '';

const lineAt = ( i ) => css.slice( 0, i ).split( '\n' ).length;

/** Split on commas outside (), so :is(a, b) stays whole. */
function splitSelectors( text ) {
	const parts = [ '' ];
	let depth = 0;
	for ( const ch of text ) {
		depth += '(' === ch ? 1 : ')' === ch ? -1 : 0;
		if ( ',' === ch && 0 === depth ) {
			parts.push( '' );
		} else {
			parts[ parts.length - 1 ] += ch;
		}
	}
	return parts.map( ( part ) => part.trim() );
}

for ( let i = 0; i < css.length; i++ ) {
	const ch = css[ i ];
	if ( quote ) {
		quote = ch === quote ? '' : quote;
	} else if ( '"' === ch || "'" === ch ) {
		quote = ch;
	} else if ( '{' === ch ) {
		const prelude = css.slice( start, i );
		stack.push( { head: prelude.trim(), line: lineAt( start + prelude.search( /\S/ ) ), body: i + 1 } );
		start = i + 1;
	} else if ( '}' === ch ) {
		const block = stack.pop();
		if ( ! block ) {
			failures.push( `line ${ lineAt( i ) }: a } with no {` );
			break;
		}
		const inKeyframes = stack.some( ( b ) => b.head.startsWith( '@keyframes' ) );
		if ( ! block.head.startsWith( '@' ) && ! inKeyframes ) {
			rules.push( { ...block, selectors: splitSelectors( block.head ), body: css.slice( block.body, i ) } );
		}
		start = i + 1;
	} else if ( ';' === ch ) {
		start = i + 1;
	}
}
if ( stack.length || quote ) {
	failures.push( 'a block or string is never closed' );
}
if ( rules.length < 200 ) {
	failures.push( `only ${ rules.length } rules were read: is this the Widget stylesheet?` );
}

for ( const rule of rules ) {
	for ( const selector of rule.selectors ) {
		if ( ! /\.pm-wrap(?![\w-])/.test( selector ) ) {
			failures.push( `line ${ rule.line }: "${ selector }" is not scoped under .pm-wrap` );
		}
	}
}

// @media may use rem: there it means the visitor's own text size, whatever the theme sets.
css.split( '\n' ).forEach( ( line, i ) => {
	const allowed = /^\s*@media\b/.test( line ) || /^\s*--pm-unit:\s*max\(\s*1rem,\s*16px\s*\);/.test( line );
	if ( ! allowed && /(?<![\w-])\d*\.?\d+rem\b/.test( line ) ) {
		failures.push( `line ${ i + 1 }: uses rem; use calc(var(--pm-unit) * n), or em in @container` );
	}
} );
if ( ! /--pm-unit:\s*max\(\s*1rem,\s*16px\s*\);/.test( css ) ) {
	failures.push( '--pm-unit is not defined as max(1rem, 16px)' );
}

for ( const button of [ '.pm-cta', '.pm-btn-brand' ] ) {
	for ( const state of [ '', ':visited', ':hover', ':focus', ':active' ] ) {
		const locks = rules.filter( ( rule ) => rule.selectors.includes( `.pm-wrap ${ button }${ state }` ) ).map( ( rule ) => rule.body ).join( ';' );
		if ( ! /(?<![\w-])color:[^;]*!important/.test( locks ) || ! /background:[^;]*!important/.test( locks ) ) {
			failures.push( `${ button }${ state }: text color and background must both be locked with !important` );
		}
	}
}

if ( failures.length ) {
	console.error( failures.join( '\n' ) );
	console.error( `\n${ failures.length } stylesheet problem(s).` );
	process.exit( 1 );
}
console.log( `PASSED: ${ rules.length } rules, all scoped under .pm-wrap and sized from --pm-unit.` );
