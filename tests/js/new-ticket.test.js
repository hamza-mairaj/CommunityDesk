const test = require( 'node:test' );
const assert = require( 'node:assert/strict' );
const { startApp } = require( './helpers' );

const users = [ { name: 'Jane Cooper', email: 'jane@example.com' }, { name: 'Jan Novak', email: 'jan@example.com' } ];

async function openForm( t, found = users ) {
	const app = await startApp( t, '#/', {}, { 'GET /users': () => found } );
	await app.click( '[data-act="new-ticket"]' );
	const { user_search: search, name, email } = app.document.querySelector( '.cdesk-modal' ).elements;
	const { Event, KeyboardEvent } = app.document.defaultView;
	return {
		...app, search, name, email,
		type: async ( input, text ) => {
			input.focus();
			input.value = text;
			input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
			await new Promise( ( r ) => setTimeout( r, 260 ) );
		},
		press: ( input, key ) => {
			const event = new KeyboardEvent( 'keydown', { key, bubbles: true, cancelable: true } );
			input.dispatchEvent( event );
			return event.defaultPrevented;
		},
		choices: () => app.document.querySelectorAll( '.cdesk-menu button' ).length,
	};
}

test( 'choosing a user fills in name and email', async ( t ) => {
	const app = await openForm( t );
	assert.equal( app.document.activeElement, app.search );
	await app.type( app.search, 'ja' );
	assert.equal( app.choices(), 2 );
	await app.click( '.cdesk-menu button' );
	assert.equal( app.name.value, 'Jane Cooper' );
	assert.equal( app.email.value, 'jane@example.com' );
	assert.equal( app.search.value, '' );
	assert.equal( app.choices(), 0 );
} );

test( 'the arrow keys and Enter choose a user', async ( t ) => {
	const app = await openForm( t );
	await app.type( app.search, 'jan' );
	app.press( app.search, 'ArrowDown' );
	assert.equal( app.press( app.search, 'Enter' ), true );
	assert.equal( app.name.value, 'Jan Novak' );
} );

test( 'name and email can be typed without a search', async ( t ) => {
	const app = await openForm( t );
	await app.type( app.name, 'Jan' );
	await app.type( app.email, 'jan@' );
	assert.equal( app.choices(), 0 );
	assert.equal( app.requests.some( ( r ) => '/users' === r.path ), false );
} );

test( 'leaving the search with Tab chooses nobody', async ( t ) => {
	const app = await openForm( t );
	await app.type( app.search, 'ja' );
	assert.equal( app.press( app.search, 'Tab' ), false );
	assert.equal( app.choices(), 0 );
	assert.equal( app.name.value, '' );
} );

test( 'no result is shown, and Enter does not create the ticket', async ( t ) => {
	const app = await openForm( t, [] );
	await app.type( app.search, 'zz' );
	assert.match( app.document.querySelector( '.cdesk-menu' ).textContent, /No user found/ );
	assert.equal( app.press( app.search, 'Enter' ), true );
} );

test( 'Escape closes only the list, and one letter does not search', async ( t ) => {
	const app = await openForm( t );
	await app.type( app.search, 'j' );
	assert.equal( app.requests.some( ( r ) => '/users' === r.path ), false );
	await app.type( app.search, 'ja' );
	assert.equal( app.choices(), 2 );
	app.press( app.search, 'Escape' );
	assert.equal( app.choices(), 0 );
	assert.ok( app.document.querySelector( '.cdesk-modal' ) );
} );
