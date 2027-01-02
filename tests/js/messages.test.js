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

// Error messages had no background. They are outside of .cdesk, where the color variables are set. Fixed in 1.4.0.
test( 'regression: messages at the bottom of the screen do not depend on colors from .cdesk', () => {
	const css = require( 'node:fs' ).readFileSync( require( 'node:path' ).join( __dirname, '../../communitydesk/assets/css/admin.css' ), 'utf8' );
	const rules = css.match( /^\.cdesk-toast[^{]*\{[^}]*\}/gm );
	assert.ok( rules.length >= 2 );
	rules.forEach( ( rule ) => assert.doesNotMatch( rule, /var\(/ ) );
} );
