const test = require( 'node:test' );
const assert = require( 'node:assert/strict' );
const { startApp, ticketRoutesWith } = require( './helpers' );

const providers = { zoho_pro: { label: 'Zoho', host: 'imappro.zoho.com' }, custom: { label: 'Other', host: '' } };
const off = { connected: false, providers, provider: 'zoho_pro', host: '', address: '', username: '', new_tickets: true, checked_at: null, error: '' };
const on = { ...off, connected: true, address: 'tickets@example.com', checked_at: '2026-01-01T00:00:00Z' };
const settings = { brand_name: '', from_name: '', from_email: '', portal_file_types: '', role_priorities: {} };
const boot = ( mailbox ) => ( { settings, mailbox, pages: [], roles: {} } );

const held = { id: 5, type: 'held', author_id: 0, author_name: 'Eve', author_email: 'eve@example.com', body: '<p>Hi</p>', attachments: [], ai_client: null, via_email: true, quoted: 'Old <b>text</b>', created_at: '2026-01-01T00:00:00Z' };

test( 'connecting a mailbox sends the form and shows the result', async ( t ) => {
	const app = await startApp( t, '#/settings', boot( off ), { 'POST /mailbox': () => on } );
	const form = app.document.querySelector( '[data-region="mailbox-form"]' );
	assert.equal( form.elements.host.closest( 'label' ).hidden, true );

	form.elements.provider.value = 'custom';
	form.elements.provider.dispatchEvent( new app.document.defaultView.Event( 'change', { bubbles: true } ) );
	assert.equal( form.elements.host.closest( 'label' ).hidden, false );

	form.elements.host.value = 'imap.example.com';
	form.elements.address.value = 'tickets@example.com';
	form.elements.password.value = 'pw';
	await app.click( '[data-region="mailbox-form"] [type=submit]' );
	assert.deepEqual( app.requests.find( ( r ) => 'POST' === r.method ).data, { provider: 'custom', host: 'imap.example.com', address: 'tickets@example.com', username: '', password: 'pw', new_tickets: true } );
	assert.match( app.document.querySelector( '[data-region="mailbox"]' ).textContent, /tickets@example\.com/ );
	assert.equal( app.document.querySelector( '[data-region="mailbox-form"]' ), null );
} );

test( 'a mailbox error is shown and a new password can be saved', async ( t ) => {
	const app = await startApp( t, '#/settings', boot( { ...on, error: 'Login refused' } ), { 'POST /mailbox': () => on } );
	assert.match( app.document.querySelector( '.cdesk-mailbox-error' ).textContent, /Login refused/ );
	app.document.querySelector( '.cdesk-mailbox-password input' ).value = 'new';
	await app.click( '.cdesk-mailbox-password button' );
	assert.deepEqual( app.requests.find( ( r ) => 'POST' === r.method ).data, { password: 'new' } );
	assert.equal( app.document.querySelector( '.cdesk-mailbox-error' ), null );
} );

test( 'an email that waits can be added to the ticket, and the draft reply stays', async ( t ) => {
	const routes = ticketRoutesWith( [ held ] );
	const after = { ...routes[ 'GET /tickets/7' ](), messages: [ { ...held, type: 'customer' } ] };
	const app = await startApp( t, '#/ticket/7', {}, { ...routes, 'POST /messages/5/approve': () => after } );
	assert.match( app.document.querySelector( '.cdesk-quoted pre' ).textContent, /Old <b>text<\/b>/ );
	app.document.querySelector( '[data-editor="reply"] .cdesk-editor-area' ).innerHTML = 'My draft';

	await app.click( '[data-act="approve-email"]' );
	assert.equal( app.document.querySelector( '[data-act="approve-email"]' ), null );
	assert.equal( app.document.querySelector( '[data-editor="reply"] .cdesk-editor-area' ).innerHTML, 'My draft' );
} );
