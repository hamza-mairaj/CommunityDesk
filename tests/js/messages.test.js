const test = require( 'node:test' );
const assert = require( 'node:assert/strict' );
const { startApp, ticketRoutesWith } = require( './helpers' );

// Fixed in 1.3.0. WordPress allows data attributes in message HTML, so a message written by one
// member could hold a fake button that ran an app action as the member who clicked it.
test( 'regression: HTML inside a message cannot run app actions', async ( t ) => {
	const body = '<p data-act="folder" data-folder="trash">Click me</p><textarea data-input="field" data-field="status"></textarea>';
	const message = { id: 1, type: 'agent', author_id: 2, author_name: 'Eve', author_email: '', body, attachments: [], ai_client: null, created_at: '2026-01-01T00:00:00Z' };
	const app = await startApp( t, '#/ticket/7', {}, ticketRoutesWith( [ message ] ) );

	await app.click( '.cdesk-msg-body p' );
	const box = app.document.querySelector( '.cdesk-msg-body textarea' );
	box.value = 'closed';
	box.dispatchEvent( new app.document.defaultView.Event( 'change', { bubbles: true } ) );
	await app.wait();
	assert.deepEqual( app.requests.filter( ( r ) => 'POST' === r.method ), [] );

	// The real button still works.
	await app.click( '.cdesk-tools [data-folder="trash"]' );
	assert.deepEqual( app.requests.find( ( r ) => 'POST' === r.method ).data, { folder: 'trash' } );
} );
