const test = require( 'node:test' );
const assert = require( 'node:assert/strict' );
const { startApp, ticketRoutes } = require( './helpers' );

const placeholders = { '{brand_name}': 'Brand', '{ticket_url}': 'Customer link', '{message}': 'Message' };
const template = ( key, usable ) => ( { key, label: key, description: '', recipient: 'customer', enabled: true, subject: '', body: '', placeholders: usable, default: { subject: '', body: '' } } );
const listed = ( app ) => Array.from( app.document.querySelectorAll( '[data-ph]' ), ( el ) => el.dataset.ph );

// jsdom has no execCommand, so record what the app inserts.
function recordInserts( app ) {
	const inserted = [];
	app.document.execCommand = ( command, ui, value ) => inserted.push( value );
	return inserted;
}

test( 'an email template shows only its own placeholders', async ( t ) => {
	const app = await startApp( t, '#/emails', { placeholders }, {
		'GET /emails': () => [ template( 'agent_reply', [ '{brand_name}', '{message}' ] ), template( 'ticket_links', [ '{brand_name}' ] ) ],
	} );
	assert.deepEqual( listed( app ), [ '{brand_name}', '{message}' ] );
	await app.click( '[data-act="pick-email"][data-key="ticket_links"]' );
	assert.deepEqual( listed( app ), [ '{brand_name}' ] );
} );

// Fixed in 1.3.0. The canned replies screen left out {requester_email}, which worked.
test( 'regression: canned replies list every placeholder, and each one is filled in a reply', async ( t ) => {
	const canned = await startApp( t, '#/canned' );
	const keys = listed( canned );
	assert.deepEqual( keys, [ '{requester_name}', '{requester_email}', '{ticket_id}', '{ticket_subject}', '{agent_name}' ] );
	const clicked = recordInserts( canned );
	await canned.click( '[data-ph="{ticket_id}"]' );
	assert.deepEqual( clicked, [ '{ticket_id}' ] );

	const app = await startApp( t, '#/ticket/7', { canned: [ { id: 'c1', title: 'All', body: keys.join( '|' ) } ] }, ticketRoutes );
	const inserted = recordInserts( app );
	await app.click( '[data-act="canned"]' );
	await app.click( '.cdesk-menu button' );
	assert.deepEqual( inserted, [ 'Dana|dana@example.com|X8BVXN|Late &lt;order&gt;|Ada' ] );
} );

// Fixed in 1.3.0. The docs named {ticket_link}, which does not exist.
test( 'regression: the docs list every placeholder and name no unknown one', async ( t ) => {
	const app = await startApp( t, '#/docs', { placeholders } );
	const text = app.document.querySelector( '.cdesk-docs' ).textContent;
	const known = [ ...Object.keys( placeholders ), '{requester_name}', '{requester_email}', '{ticket_id}', '{ticket_subject}', '{agent_name}' ];
	assert.deepEqual( [ ...new Set( text.match( /\{[a-z_]+\}/g ) ) ].sort(), known.sort() );
} );
