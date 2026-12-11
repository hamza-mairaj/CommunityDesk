/* CommunityDesk public form and portal. */
( function () {
	'use strict';

	const { __, sprintf } = wp.i18n;
	const root = window.cdeskPublic.root;

	function show( box, text, isError ) {
		box.textContent = text;
		box.className = 'cdesk-message ' + ( isError ? 'is-error' : 'is-success' );
	}

	async function post( url, body ) {
		const res = await fetch( url, { method: 'POST', body: body, credentials: 'omit' } );
		const data = await res.json().catch( () => ( {} ) );
		if ( ! res.ok ) {
			const err = new Error( data.message || __( 'Something went wrong. Please try again.', 'communitydesk' ) );
			err.status = res.status;
			throw err;
		}
		return data;
	}

	// Attachment drop zones. Files picked or dropped are added to the list, not replaced.
	document.querySelectorAll( '[data-cdesk-drop]' ).forEach( ( zone ) => {
		const input = zone.querySelector( 'input[type=file]' );
		const list = zone.querySelector( '.cdesk-drop-list' );
		let files = [];

		const sync = () => {
			const transfer = new DataTransfer();
			files.forEach( ( f ) => transfer.items.add( f ) );
			input.files = transfer.files;
			list.textContent = '';
			files.forEach( ( f, i ) => {
				const chip = document.createElement( 'span' );
				chip.className = 'cdesk-drop-file';
				chip.textContent = f.name;
				const remove = document.createElement( 'button' );
				remove.type = 'button';
				remove.textContent = '×';
				remove.setAttribute( 'aria-label', __( 'Remove file', 'communitydesk' ) );
				remove.title = __( 'Remove file', 'communitydesk' );
				remove.addEventListener( 'click', ( e ) => {
					e.preventDefault();
					e.stopPropagation();
					files.splice( i, 1 );
					sync();
				} );
				chip.append( remove );
				list.append( chip );
			} );
		};
		const error = zone.querySelector( '.cdesk-drop-error' );
		const maxFiles = Number( zone.dataset.maxFiles ) || 10;
		const maxBytes = Number( zone.dataset.maxBytes ) || Infinity;
		const types = ( zone.dataset.types || '' ).split( ',' ).filter( Boolean );
		const add = ( added ) => {
			const problems = [];
			Array.from( added ).forEach( ( f ) => {
				const ext = f.name.split( '.' ).pop().toLowerCase();
				if ( types.length && ! types.includes( ext ) ) {
					/* translators: %s: file name */
					problems.push( sprintf( __( '%s is not an allowed file type.', 'communitydesk' ), f.name ) );
				} else if ( f.size > maxBytes ) {
					/* translators: %s: file name */
					problems.push( sprintf( __( '%s is too large.', 'communitydesk' ), f.name ) );
				} else if ( files.length >= maxFiles ) {
					/* translators: %d: number of files */
					problems.push( sprintf( __( 'You can attach up to %d files.', 'communitydesk' ), maxFiles ) );
				} else {
					files.push( f );
				}
			} );
			error.textContent = [ ...new Set( problems ) ].join( ' ' );
			sync();
		};

		input.addEventListener( 'change', () => add( input.files ) );
		[ 'dragenter', 'dragover' ].forEach( ( type ) => zone.addEventListener( type, ( e ) => {
			e.preventDefault();
			zone.classList.add( 'is-over' );
		} ) );
		[ 'dragleave', 'drop' ].forEach( ( type ) => zone.addEventListener( type, () => zone.classList.remove( 'is-over' ) ) );
		zone.addEventListener( 'drop', ( e ) => {
			e.preventDefault();
			add( e.dataTransfer.files );
		} );
		zone.closest( 'form' ).addEventListener( 'reset', () => {
			files = [];
			sync();
		} );
	} );

		// New ticket form.
	document.querySelectorAll( '[data-cdesk-form]' ).forEach( ( form ) => {
		form.addEventListener( 'submit', async ( e ) => {
			e.preventDefault();
			const box = form.querySelector( '.cdesk-message' );
			const button = form.querySelector( 'button[type=submit]' );
			if ( ! form.reportValidity() ) {
				return;
			}
			button.disabled = true;
			try {
				const data = await post( root + '/tickets', new FormData( form ) );
				// Logged in customers go straight to their new ticket.
				if ( '1' === form.dataset.cdeskLoggedIn && data.url ) {
					window.location.href = data.url;
					return;
				}
				form.innerHTML = '';
				const done = document.createElement( 'div' );
				done.className = 'cdesk-done';
				const title = document.createElement( 'h3' );
				title.className = 'cdesk-card-title';
				title.textContent = __( 'Thank you. Your ticket has been created.', 'communitydesk' );
				const text = document.createElement( 'p' );
				text.textContent = __( 'We sent a confirmation to your email address. You can follow the conversation on your ticket page.', 'communitydesk' );
				done.append( title, text );
				if ( data.url ) {
					const link = document.createElement( 'a' );
					link.className = 'cdesk-button';
					link.href = data.url;
					link.textContent = __( 'View your ticket', 'communitydesk' );
					done.append( link );
				}
				form.append( done );
			} catch ( err ) {
				show( box, err.message, true );
				button.disabled = false;
			}
		} );
	} );

	// Ticket links by email.
	document.querySelectorAll( '[data-cdesk-find]' ).forEach( ( form ) => {
		form.addEventListener( 'submit', async ( e ) => {
			e.preventDefault();
			const box = form.querySelector( '.cdesk-message' );
			const button = form.querySelector( 'button[type=submit]' );
			if ( ! form.reportValidity() ) {
				return;
			}
			button.disabled = true;
			try {
				await post( root + '/access', new FormData( form ) );
				show( box, __( 'If we have tickets for this email address, we just sent you a link to each of them. Check your inbox.', 'communitydesk' ), false );
			} catch ( err ) {
				show( box, err.message, true );
			}
			button.disabled = false;
		} );
	} );

	// Ticket view.
	const ticket = document.querySelector( '[data-cdesk-ticket]' );
	if ( ! ticket ) {
		return;
	}
	const key = ticket.dataset.cdeskTicket;
	const token = ticket.dataset.cdeskToken;
	const base = root + '/tickets/' + encodeURIComponent( key );

	const reply = ticket.querySelector( '[data-cdesk-reply]' );
	if ( reply ) {
		reply.addEventListener( 'submit', async ( e ) => {
			e.preventDefault();
			const box = reply.querySelector( '.cdesk-message' );
			const button = reply.querySelector( 'button[type=submit]' );
			if ( ! reply.reportValidity() ) {
				return;
			}
			const body = new FormData( reply );
			body.append( 'token', token );
			button.disabled = true;
			try {
				await post( base + '/reply', body );
				window.location.reload();
			} catch ( err ) {
				show( box, err.message, true );
				button.disabled = false;
			}
		} );
	}

	// Live updates. While the page is open and visible, check for new replies once a minute.
	// Checks stop after 30 quiet minutes, after repeated errors, or when the link stops working,
	// and pause while the tab is hidden.
	const thread = ticket.querySelector( '[data-cdesk-thread]' );
	if ( thread && 'closed' !== thread.dataset.cdeskStatus ) {
		const INTERVAL = 60 * 1000;
		const IDLE_LIMIT = 30 * 60 * 1000;
		let timer = null;
		let failures = 0;
		let stopped = false;
		let idle = false;
		let lastActivity = Date.now();
		let checking = false;

		const stop = () => {
			stopped = true;
			clearTimeout( timer );
		};
		const schedule = () => {
			clearTimeout( timer );
			if ( ! stopped && ! document.hidden ) {
				timer = setTimeout( check, INTERVAL );
			}
		};
		const check = async () => {
			if ( stopped || checking ) {
				return;
			}
			if ( Date.now() - lastActivity > IDLE_LIMIT ) {
				idle = true;
				stop();
				return;
			}
			checking = true;
			try {
				const body = new FormData();
				body.append( 'token', token );
				body.append( 'last', thread.dataset.cdeskLast );
				const data = await post( base + '/updates', body );
				failures = 0;
				const draft = reply ? reply.querySelector( 'textarea' ).value.trim() : '';
				if ( data.status !== thread.dataset.cdeskStatus && ! draft ) {
					// The status changed, for example to solved. Reload to show the matching actions.
					window.location.reload();
					return;
				}
				if ( data.changed ) {
					const seen = new Set( Array.from( thread.querySelectorAll( '[data-cdesk-id]' ), ( el ) => el.dataset.cdeskId ) );
					thread.innerHTML = data.html;
					thread.dataset.cdeskLast = data.last;
					thread.querySelectorAll( '[data-cdesk-id]' ).forEach( ( el ) => {
						if ( ! seen.has( el.dataset.cdeskId ) ) {
							el.classList.add( 'is-new' );
						}
					} );
					lastActivity = Date.now();
				}
			} catch ( err ) {
				failures++;
				// A link that is no longer valid will not recover, other errors get a few tries.
				if ( failures >= 3 || 403 === err.status || 404 === err.status ) {
					stop();
					return;
				}
			} finally {
				checking = false;
			}
			schedule();
		};

		// Typing or clicking counts as activity. A reader who comes back after an idle stop
		// gets an immediate check and updates resume.
		[ 'keydown', 'pointerdown' ].forEach( ( type ) => ticket.addEventListener( type, () => {
			lastActivity = Date.now();
			if ( idle ) {
				idle = false;
				stopped = false;
				check();
			}
		}, { passive: true } ) );
		document.addEventListener( 'visibilitychange', () => {
			if ( document.hidden ) {
				clearTimeout( timer );
			} else if ( ! stopped ) {
				check();
			}
		} );
		window.addEventListener( 'pagehide', stop );
		schedule();
	}

	const solve = ticket.querySelector( '[data-cdesk-solve]' );
	if ( solve ) {
		solve.addEventListener( 'click', async () => {
			if ( ! window.confirm( __( 'Mark this ticket as solved?', 'communitydesk' ) ) ) {
				return;
			}
			const body = new FormData();
			body.append( 'token', token );
			solve.disabled = true;
			try {
				await post( base + '/solve', body );
				window.location.reload();
			} catch ( err ) {
				show( reply.querySelector( '.cdesk-message' ), err.message, true );
				solve.disabled = false;
			}
		} );
	}

	ticket.querySelectorAll( '[data-cdesk-rate]' ).forEach( ( button ) => {
		button.addEventListener( 'click', async () => {
			const wrap = button.closest( '.cdesk-rate' );
			const box = wrap.querySelector( '.cdesk-message' );
			const body = new FormData();
			body.append( 'token', token );
			body.append( 'rating', button.dataset.cdeskRate );
			try {
				await post( base + '/rate', body );
				wrap.querySelectorAll( '[data-cdesk-rate]' ).forEach( ( b ) => b.classList.toggle( 'is-selected', b === button ) );
				show( box, __( 'Thank you for your feedback.', 'communitydesk' ), false );
			} catch ( err ) {
				show( box, err.message, true );
			}
		} );
	} );
} )();
