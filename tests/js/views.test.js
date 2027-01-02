const test = require( 'node:test' );
const assert = require( 'node:assert/strict' );
const { startApp } = require( './helpers' );

// Fixed in 1.3.0. Saving a view forgot the sidebar item that was open.
test( 'regression: a view saves the open sidebar item, the sort order and the filters', async ( t ) => {
	const app = await startApp( t, '', {}, {
		'POST /views': ( data ) => ( { views: data.views.map( ( v ) => ( { ...v, id: 'v1' } ) ), counts: {} } ),
	} );
	const change = async ( selector, value ) => {
		const el = app.document.querySelector( selector );
		el.value = value;
		el.dispatchEvent( new el.ownerDocument.defaultView.Event( 'change', { bubbles: true } ) );
		await app.wait();
	};
	await app.click( '[data-view="status:pending"]' );
	await change( '[data-input="sort"]', 'priority' );
	await app.click( '[data-act="add-filter"]' );
	const item = Array.from( app.document.querySelectorAll( '.cdesk-menu button' ) ).find( ( b ) => 'Priority' === b.textContent.trim() );
	item.click();
	await change( '[data-input="filter-value"]', 'high' );

	await app.click( '[data-act="save-view"]' );
	app.document.querySelector( '.cdesk-modal [name=name]' ).value = 'Pending and high';
	await app.click( '.cdesk-modal [type=submit]' );

	const request = app.requests.find( ( r ) => 'POST' === r.method );
	assert.deepEqual( request.data.views, [ {
		id: '',
		name: 'Pending and high',
		base: 'status:pending',
		order: 'priority',
		filters: [ { field: 'priority', value: 'high' } ],
	} ] );
} );

test( 'the red number in the WordPress menu follows the counts', async ( t ) => {
	const app = await startApp( t, '#/', {}, { 'GET /counts': () => ( { handle: 3 } ) } );
	app.document.body.insertAdjacentHTML( 'afterbegin', '<span class="awaiting-mod cdesk-menu-count count-0"><span>0</span><span></span></span>' );
	await app.click( '[data-act="view"]' );
	const badge = app.document.querySelector( '.cdesk-menu-count' );
	assert.equal( badge.className, 'awaiting-mod cdesk-menu-count count-3' );
	assert.equal( badge.textContent, '33 tickets to handle' );
} );
