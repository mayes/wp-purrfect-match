/**
 * Smoke test, step 3: a visitor in a real browser on the test site
 * (http://127.0.0.1:8080). Needs playwright-core and Chrome; CI installs both.
 */
import assert from 'node:assert/strict';
import { createRequire } from 'node:module';

const { chromium } = createRequire( process.cwd() + '/' )( 'playwright-core' );
const browser = await chromium.launch( { channel: 'chrome' } );
const failures = [];

async function check( what, run ) {
	try {
		await run();
		console.log( 'ok    ' + what );
	} catch ( error ) {
		failures.push( what );
		console.log( 'FAIL  ' + what + '\n      ' + String( error.message ).split( '\n' ).slice( 0, 6 ).join( '\n      ' ) );
	}
}

const context = await browser.newContext( { viewport: { width: 390, height: 844 } } );
context.setDefaultTimeout( 10000 );
const page = await context.newPage();
const errors = [];
page.on( 'pageerror', ( error ) => errors.push( error.message ) );
await page.goto( 'http://127.0.0.1:8080/adopt/' );
const cards = page.locator( '.pm-card' );

await check( 'the list shows its first twelve Cards, on screen and with their photos', async () => {
	await cards.first().waitFor();
	assert.equal( await cards.count(), 12 );
	const box = await cards.first().boundingBox();
	assert.ok( box && box.width > 200 && box.height > 200, 'the first Card has a real size' );
	assert.ok( await cards.first().evaluate( ( el ) => el.checkVisibility( { opacityProperty: true, visibilityProperty: true } ) ), 'the first Card can be seen' );
	await cards.first().scrollIntoViewIfNeeded();
	await page.waitForFunction( () => { const img = document.querySelector( '.pm-card img' ); return img && img.complete && img.naturalWidth > 0; } );
} );
await check( 'nothing scrolls sideways on a phone', async () => {
	assert.ok( await page.evaluate( () => document.documentElement.scrollWidth <= window.innerWidth ) );
} );
await check( 'Load more brings twelve more', async () => {
	await page.locator( '[data-pm-action="more"]' ).click();
	await page.waitForFunction( () => document.querySelectorAll( '.pm-card' ).length === 24 );
} );
await check( 'every link and picture has an ordinary web address, whatever Pawlytics sent', async () => {
	while ( await page.locator( '[data-pm-action="more"]' ).isVisible() ) {
		await page.locator( '[data-pm-action="more"]' ).click(); // Pet 13 has an unsafe photo address: show them all.
	}
	const used = await page.locator( '.pm-wrap a[href], .pm-wrap img' ).evaluateAll( ( all ) => all.map( ( el ) => el.href || el.src ) );
	assert.ok( used.length > 140, 'every Card is there: ' + used.length );
	assert.deepEqual( used.filter( ( address ) => ! /^https?:/.test( address ) ), [] );
} );
await check( 'two picks show in a bar at the bottom of the screen', async () => {
	await page.locator( '[data-pm-select]' ).nth( 0 ).check();
	await page.locator( '[data-pm-select]' ).nth( 3 ).check();
	const bar = page.locator( '[data-pm-shortlist-bar]' );
	assert.match( await bar.innerText(), /Apply \(2\)/ );
	const box = await bar.boundingBox();
	assert.ok( box.y >= 0 && box.y + box.height <= 845, 'the bar is on screen' );
} );
await check( 'the application can be filled in, reviewed and sent', async () => {
	await page.locator( '[data-pm-shortlist-bar] [data-pm-action="apply-open"]' ).click();
	const form = page.locator( '[data-pm-apply]' );
	await form.locator( '.pm-apply-form' ).waitFor();
	await page.waitForTimeout( 6000 ); // The server refuses a form sent within five seconds.
	for ( let step = 0; step < 12; step++ ) {
		for ( const field of await form.locator( '[data-pm-q]' ).all() ) {
			const kind = await field.evaluate( ( el ) => el.tagName === 'SELECT' ? 'select' : el.type );
			if ( kind === 'select' ) {
				await field.selectOption( { index: 1 } );
			} else if ( kind === 'checkbox' ) {
				await field.check();
			} else {
				await field.fill( { email: 'visitor@example.test', tel: '555 010 0100' }[ kind ] || 'A test answer' );
			}
		}
		const send = form.locator( '[data-pm-action="apply-submit"]' );
		if ( await send.count() ) {
			await send.click();
			break;
		}
		await form.locator( '[data-pm-action="apply-next"]' ).click();
	}
	await form.getByText( 'Thank you!' ).waitFor( { timeout: 20000 } );
} );
await check( 'Back from the thanks shows the list, and no script failed', async () => {
	await page.goBack();
	await cards.first().waitFor();
	assert.deepEqual( errors, [] );
} );

await browser.close();
console.log( failures.length ? failures.length + ' BROWSER SMOKE TEST FAILURE(S)' : 'BROWSER SMOKE TEST PASSED' );
process.exit( failures.length ? 1 : 0 );
