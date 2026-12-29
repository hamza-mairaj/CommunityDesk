const test = require( 'node:test' );
const assert = require( 'node:assert/strict' );
const { startApp, ticketRoutes } = require( './helpers' );

const canned = [
	{ id: 'c1', title: 'Ask for details', body: '<b>Hi {requester_name}</b>' },
	{ id: 'c2', title: 'Refund policy', body: '<i>Refunds take 5 days</i>' },
];

async function openReply( t, replies = canned ) {
	const app = await startApp( t, '#/ticket/7', { canned: replies }, ticketRoutes );
	const { document } = app;
	const window = document.defaultView;
	const area = document.querySelector( '[data-editor="reply"] .cdesk-editor-area' );
	// jsdom has no execCommand. Replace the selection like a browser does.
	document.execCommand = ( command, ui, html ) => {
		const range = window.getSelection().getRangeAt( 0 );
		range.deleteContents();
		range.insertNode( range.createContextualFragment( html ) );
	};
	return {
		...app,
		area,
		type: ( text ) => {
			area.textContent = text;
			window.getSelection().collapse( area.firstChild, text.length );
			area.dispatchEvent( new window.InputEvent( 'input', { bubbles: true } ) );
		},
		press: ( key, options = {} ) => {
			const event = new window.KeyboardEvent( 'keydown', { key, bubbles: true, cancelable: true, ...options } );
			area.dispatchEvent( event );
			return event.defaultPrevented;
		},
		choices: () => Array.from( document.querySelectorAll( '.cdesk-menu button' ), ( b ) => b.textContent ),
	};
}

test( 'typing # lists every canned reply', async ( t ) => {
	const app = await openReply( t );
	app.type( '#' );
	assert.deepEqual( app.choices(), [ 'Ask for details', 'Refund policy' ] );
} );

test( 'clicking a reply puts it in place of the # and keeps the other text', async ( t ) => {
	const app = await openReply( t );
	app.type( 'Hello #' );
	await app.click( '.cdesk-menu button' );
	assert.equal( app.area.innerHTML, 'Hello <b>Hi Dana</b>' );
	assert.deepEqual( app.choices(), [] );
} );

test( 'typing on filters the list, and Enter replaces the # and the typed letters', async ( t ) => {
	const app = await openReply( t );
	app.type( 'Hello #REF' );
	assert.deepEqual( app.choices(), [ 'Refund policy' ] );
	assert.equal( app.press( 'Enter' ), true );
	assert.equal( app.area.innerHTML, 'Hello <i>Refunds take 5 days</i>' );
} );

test( 'arrow keys choose a reply', async ( t ) => {
	const app = await openReply( t );
	app.type( '#' );
	app.press( 'ArrowDown' );
	app.press( 'Enter' );
	assert.equal( app.area.innerHTML, '<i>Refunds take 5 days</i>' );
} );

test( 'numbers, links and plain text with # are left alone', async ( t ) => {
	const app = await openReply( t );
	for ( const text of [ 'Order #1234', 'example.com/#ref', 'C#', '# ' ] ) {
		app.type( text );
		assert.deepEqual( app.choices(), [], text );
		assert.equal( app.press( 'Enter' ), false, text );
		assert.equal( app.area.textContent, text );
	}
} );

test( 'Escape closes the list until the next #', async ( t ) => {
	const app = await openReply( t );
	app.type( '#' );
	app.press( 'Escape' );
	assert.deepEqual( app.choices(), [] );
	app.type( '#r' );
	assert.deepEqual( app.choices(), [] );
	app.type( 'Hi ' );
	app.type( 'Hi #' );
	assert.equal( app.choices().length, 2 );
} );

test( 'nothing opens without canned replies', async ( t ) => {
	const app = await openReply( t, [] );
	app.type( '#' );
	assert.deepEqual( app.choices(), [] );
} );
