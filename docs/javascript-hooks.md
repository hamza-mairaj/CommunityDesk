# JavaScript hooks

The admin app is plain JavaScript without a build step. It uses `wp.hooks`, the same hook system as the block editor, so add-ons can change it without touching its code.

## Loading your script

Enqueue your script from the `communitydesk_admin_enqueue_scripts` action with `cdesk-admin` as a dependency. Your script then loads after the app and before it starts, so every hook you add is in place in time.

```php
add_action( 'communitydesk_admin_enqueue_scripts', function () {
	wp_enqueue_script( 'myaddon-admin', plugins_url( 'admin.js', __FILE__ ), array( 'cdesk-admin' ), '1.0.0', true );
} );
```

`wp.hooks.addFilter` and `addAction` need a namespace as their second argument. Use `yourprefix/something`.

## Escaping

HTML you return is inserted as is. Escape every value that comes from a ticket, a user or the server with `window.communitydesk.esc()`.

```js
html: `<p>${ window.communitydesk.esc( data.ticket.subject ) }</p>`
```

---

## `window.communitydesk`

Helpers you can call at any time after `communitydesk.ready`.

| Member | |
| --- | --- |
| `api( path, { method, data, form, params } )` | Calls the [REST API](rest-api.md) with the nonce. `path` is relative, for example `'/tickets/42'`. `data` is sent as JSON, `form` as a `FormData`, `params` as the query string. Resolves with the JSON, rejects with an `Error` holding the server message |
| `toast( message, isError )` | Shows a short notice |
| `modal( title, bodyHtml, { submitLabel, onSubmit, wide, danger } )` | Opens a dialog with a form. `onSubmit( form )` may be async. The dialog closes when it resolves, stays open when it returns `false` and shows the error when it throws |
| `confirm( title, text, onConfirm, label )` | A yes or no dialog with a red button, meant for destructive actions |
| `menu( anchor, items )` | A popover menu next to an element. Items are `{ label, onClick, icon, danger, checked }`, `{ sep: true }` or `{ heading }` |
| `esc( value )` | Escapes text for HTML |
| `go( hash )` | Navigates, for example `communitydesk.go( '#/ticket/42' )` |
| `bootstrap` | Data loaded at start, including what you added with `communitydesk_admin_bootstrap` |
| `ticket` | The open ticket: `{ ticket, messages, requester_tickets, similar }`, or `null` |
| `reloadTicket()` | Loads the open ticket again and redraws it |
| `updateTicket( changes )` | Saves changes to the open ticket and redraws it. Same keys as `POST /tickets/{id}` |

---

## Actions

### `communitydesk.ready`

Fires once the app has loaded its data and before the first screen is drawn.

| Argument | |
| --- | --- |
| `bootstrap` | Same as `window.communitydesk.bootstrap` |
| `communitydesk` | `window.communitydesk` |

```js
wp.hooks.addAction( 'communitydesk.ready', 'myaddon/ready', ( bootstrap ) => {
	console.log( 'Help desk loaded for', bootstrap.me.name );
} );
```

### `communitydesk.activity`

Fires when the live check finds new activity, before the list or open ticket is refreshed. Receives the response of [`GET /activity`](rest-api.md#get-activity-agent).

```js
wp.hooks.addAction( 'communitydesk.activity', 'myplugin', ( data ) => {
	data.events.filter( ( e ) => 'ticket' === e.type ).forEach( ( e ) => new Notification( e.subject ) );
} );
```

### `communitydesk.screenRendered`

Fires after any screen is drawn.

| Argument | |
| --- | --- |
| `route` | `{ name }` where name is `list`, `ticket`, `team`, `emails`, `canned`, `fields`, `settings` or `custom`. Tickets also have `id`, custom screens have `id` and `params` |
| `app` | The app element |

### `communitydesk.ticketRendered`

Fires every time the ticket screen is drawn or redrawn, for example after a reply or a status change.

| Argument | |
| --- | --- |
| `data` | `{ ticket, messages, requester_tickets, similar }` |
| `app` | The app element |

---

## Filters

### `communitydesk.ticketSections`

The sections of the Details sidebar on the ticket screen. Each section is `{ key, title, html }`. Add, remove or reorder them. Collapsing is handled for you.

| Argument | |
| --- | --- |
| `sections` | Built in keys: `info`, `tags`, `custom`, `resp`, `requester`, `history`, `similar` |
| `data` | `{ ticket, messages, requester_tickets, similar }` |

```js
wp.hooks.addFilter( 'communitydesk.ticketSections', 'myaddon/order', ( sections, data ) => {
	const order = data.ticket.custom_fields.order_number;
	sections.splice( 1, 0, {
		key: 'myaddon-order',
		title: 'Order',
		html: order
			? `<p>Order <b>#${ window.communitydesk.esc( order ) }</b></p><button type="button" class="cdesk-link" data-act="myaddon-refund">Log a refund</button>`
			: '<p class="cdesk-muted">No order number.</p>',
	} );
	return sections;
} );
```

### `communitydesk.actions`

Click handlers. Put `data-act="your-name"` on a button in your HTML and return a handler with that name. The handler receives the clicked element. Prefix the names so they never replace a built in action.

| Argument | |
| --- | --- |
| `actions` | Handlers keyed by name |
| `communitydesk` | `window.communitydesk` |

```js
wp.hooks.addFilter( 'communitydesk.actions', 'myaddon/actions', ( actions, communitydesk ) => ( {
	...actions,
	'myaddon-refund': () => communitydesk.modal( 'Log a refund', '<label class="cdesk-field">Amount<input type="number" name="amount" required></label>', {
		submitLabel: 'Add note',
		onSubmit: async ( form ) => {
			await communitydesk.api( '/tickets/' + communitydesk.ticket.ticket.id + '/messages', {
				method: 'POST',
				data: { type: 'note', body: `<p>Refund of ${ Number( form.elements.amount.value ) } issued.</p>` },
			} );
			await communitydesk.reloadTicket();
			communitydesk.toast( 'Refund logged.' );
		},
	} ),
} ) );
```

### `communitydesk.screens`

Adds whole screens, each with a tab in the top bar and its own address, `#/your-id`. Anything after the id in the address is passed as `params`, so `#/myaddon-reports/2026` gives `[ '2026' ]`.

| Screen key | |
| --- | --- |
| `id` | Prefix it, for example `myaddon-reports`. Your screens are matched before the built in ones, so an id like `ticket` would replace a core screen |
| `label` | Tab text |
| `icon` | Optional built in icon name, such as `list`, `users`, `mail`, `settings`, `inbox` |
| `adminOnly` | Show only to help desk admins |
| `render( el, params )` | Draws the screen into `el`. May be async |

```js
wp.hooks.addFilter( 'communitydesk.screens', 'myaddon/reports', ( screens ) => [
	...screens,
	{
		id: 'myaddon-reports',
		label: 'Reports',
		icon: 'list',
		adminOnly: true,
		render: async ( el ) => {
			const list = await window.communitydesk.api( '/tickets', { params: { view: 'all', per_page: 1 } } );
			el.innerHTML = `<div class="cdesk-page-head"><div><h1>Reports</h1></div></div>
				<div class="cdesk-card"><p>Total tickets: <b>${ Number( list.total ) }</b></p></div>`;
		},
	},
] );
```

## Styling

Use the app's classes to match the look: `cdesk-card`, `cdesk-page-head`, `cdesk-btn`, `cdesk-btn-primary`, `cdesk-link`, `cdesk-field`, `cdesk-muted`. Colors are CSS variables on `.cdesk`, such as `--accent`, `--accent-soft`, `--border` and `--muted`, so your screens follow the branding automatically.
