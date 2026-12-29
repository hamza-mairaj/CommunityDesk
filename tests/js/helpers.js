/**
 * Runs the admin app in a simulated page with a fake server.
 */
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { JSDOM } = require( 'jsdom' );

const source = fs.readFileSync( path.join( __dirname, '../../communitydesk/assets/js/admin.js' ), 'utf8' );
const me = { id: 1, name: 'Ada Admin', public_name: 'Ada', email: 'ada@example.com', initials: 'AA', color: '#000000', role: 'admin', teams: [], auto_assign: false, mcp: null };

const ticket = {
	id: 7, key: 'X8BVXN', subject: 'Late <order>', requester: { name: 'Dana', email: 'dana@example.com', initials: 'DA', color: '#000' },
	agent: null, team_id: '', followers: [], cc: [], status: 'open', folder: 'inbox', priority: 'medium', source: 'portal', language: '', rating: '',
	tags: [], custom_fields: {}, created_at: '2026-01-01T00:00:00Z', last_message_at: '2026-01-01T00:00:00Z', last_activity_at: '2026-01-01T00:00:00Z', portal_url: '',
};

// Answers for the screen #/ticket/7.
const ticketRoutesWith = ( messages ) => ( { 'GET /tickets/7': () => ( { ticket, messages, requester_tickets: [], similar: [] } ) } );
const ticketRoutes = ticketRoutesWith( [] );

/**
 * Start the app.
 *
 * @param {Object} t         Test context, closes the page after the test.
 * @param {string} hash      Screen, for example #/canned.
 * @param {Object} bootstrap Changes to the GET /bootstrap data.
 * @param {Object} routes    Answers keyed by "METHOD /path". Each gets the request data.
 * @return {Object} document, requests, wait() until the app is idle, click().
 */
async function startApp( t, hash, bootstrap = {}, routes = {} ) {
	const dom = new JSDOM( '<div id="cdesk-app" class="cdesk"></div>', { url: 'http://example.org/wp-admin/' + hash, runScripts: 'outside-only' } );
	const { window } = dom;
	t.after( () => window.close() );

	const answers = {
		'GET /bootstrap': () => ( {
			me, is_admin: true, agents: [ me ], teams: [], views: [], canned: [], custom_fields: [], counts: {}, per_page: 25,
			statuses: { open: 'Open', pending: 'Pending', solved: 'Solved' },
			priorities: { low: 'Low', medium: 'Medium', high: 'High' },
			branding: { product_name: 'Help desk', logo_url: '' },
			...bootstrap,
		} ),
		'GET /activity': () => ( { marker: 1 } ),
		'GET /counts': () => ( {} ),
		'GET /tickets': () => ( { total: 0, page: 1, per_page: 25, tickets: [], ids: [] } ),
		...routes,
	};
	const requests = [];
	window.fetch = async ( url, { method, body } ) => {
		const { pathname } = new URL( url );
		const data = body ? JSON.parse( body ) : undefined;
		requests.push( { method, path: pathname, data } );
		const answer = answers[ method + ' ' + pathname ];
		return { ok: !! answer, status: answer ? 200 : 404, json: async () => ( answer ? answer( data ) : { message: 'No answer for ' + method + ' ' + pathname } ) };
	};
	window.cdeskConfig = { root: 'http://api.test', nonce: 'nonce' };
	window.wp = {
		i18n: {
			__: ( text ) => text,
			_n: ( one, many, n ) => ( 1 === n ? one : many ),
			sprintf: ( text, ...args ) => text.replace( /%(?:(\d+)\$)?[sd]/g, ( m, n ) => ( n ? args[ n - 1 ] : args.shift() ) ),
		},
		hooks: { applyFilters: ( name, value ) => value, doAction: () => {} },
	};

	// jsdom has no layout, so these are missing.
	window.Range.prototype.getBoundingClientRect = () => new window.DOMRect();
	window.Element.prototype.scrollIntoView = () => {};

	window.eval( source );
	const wait = () => new Promise( ( resolve ) => setTimeout( resolve, 20 ) );
	await wait();
	return {
		document: window.document,
		requests,
		wait,
		click: async ( selector ) => {
			const el = window.document.querySelector( selector );
			if ( ! el ) {
				throw new Error( 'Nothing to click: ' + selector );
			}
			el.click();
			await wait();
		},
	};
}

module.exports = { startApp, ticketRoutes, ticketRoutesWith };
