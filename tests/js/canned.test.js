const test = require( 'node:test' );
const assert = require( 'node:assert/strict' );
const { startApp } = require( './helpers' );

const saved = { id: 'c1', title: 'Ask for details', body: '<p>Hi</p>' };

// Fixed in 1.3.0. With at least one saved reply, New reply jumped back to the first one.
test( 'regression: New reply opens an empty form and adds a reply', async ( t ) => {
	const app = await startApp( t, '#/canned', { canned: [ saved ] }, {
		'POST /canned': ( data ) => data.canned.map( ( c ) => ( { ...c, id: c.id || 'c2' } ) ),
	} );
	const title = () => app.document.querySelector( '[name=title]' );
	assert.equal( title().value, 'Ask for details' );

	await app.click( '[data-act="pick-canned"][data-id="new"]' );
	assert.equal( title().value, '' );
	assert.equal( app.document.querySelector( '.cdesk-split-item.is-active' ), null );

	title().value = 'Refund';
	app.document.querySelector( '.cdesk-editor-area' ).innerHTML = '<p>Done</p>';
	await app.click( '[data-act="save-canned"]' );

	const request = app.requests.find( ( r ) => 'POST' === r.method );
	assert.deepEqual( request.data.canned, [ saved, { id: '', title: 'Refund', body: '<p>Done</p>' } ] );
	assert.equal( app.document.querySelector( '.cdesk-split-item.is-active' ).textContent, 'Refund' );
} );

test( 'deleting a reply opens the next one', async ( t ) => {
	const app = await startApp( t, '#/canned', { canned: [ saved, { id: 'c2', title: 'Refund', body: '' } ] }, {
		'POST /canned': ( data ) => data.canned,
	} );
	await app.click( '[data-act="delete-canned"]' );
	await app.click( '.cdesk-modal [type=submit]' );
	assert.equal( app.document.querySelector( '[name=title]' ).value, 'Refund' );
} );
