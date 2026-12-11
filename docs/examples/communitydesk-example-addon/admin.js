/* CommunityDesk example add-on, admin side. */
( function () {
	const { addFilter, addAction } = wp.hooks;

	// A sidebar section on the ticket screen. HTML is inserted as is, so escape every value.
	addFilter( 'communitydesk.ticketSections', 'myaddon/order', ( sections, data ) => {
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

	// Click handlers for data-act attributes used in your HTML.
	addFilter( 'communitydesk.actions', 'myaddon/actions', ( actions, communitydesk ) => ( {
		...actions,
		'myaddon-refund': () => communitydesk.modal( 'Log a refund', '<label class="cdesk-field">Amount<input type="number" name="amount" required></label>', {
			submitLabel: 'Add note',
			onSubmit: async ( form ) => {
				const amount = Number( form.elements.amount.value );
				await communitydesk.api( '/tickets/' + communitydesk.ticket.ticket.id + '/messages', {
					method: 'POST',
					data: { type: 'note', body: `<p>Refund of ${ amount } issued.</p>` },
				} );
				await communitydesk.reloadTicket();
				communitydesk.toast( 'Refund logged.' );
			},
		} ),
	} ) );

	// A whole screen with its own tab. Prefix the id so it never clashes with built in screens.
	addFilter( 'communitydesk.screens', 'myaddon/reports', ( screens ) => [
		...screens,
		{
			id: 'myaddon-reports',
			label: 'Reports',
			icon: 'list',
			adminOnly: true,
			render: async ( el ) => {
				const list = await window.communitydesk.api( '/tickets', { params: { view: 'all', per_page: 1 } } );
				el.innerHTML = `<div class="cdesk-page-head"><div><h1>Reports</h1></div></div>
					<div class="cdesk-card"><p>Total tickets: <b data-myaddon-total>${ Number( list.total ) }</b></p></div>`;
			},
		},
	] );

	addAction( 'communitydesk.ready', 'myaddon/ready', ( bootstrap ) => {
		window.myaddonReadyFor = bootstrap.me.name;
	} );
}() );
