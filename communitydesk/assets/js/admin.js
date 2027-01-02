/**
 * CommunityDesk admin app.
 *
 * A small single page app without a build step. Screens render HTML strings,
 * every dynamic value goes through esc(). Message bodies are sanitized on the
 * server with wp_kses_post before they are stored.
 */
( function () {
	'use strict';

	const { __, _n, sprintf } = wp.i18n;
	const { applyFilters, doAction } = wp.hooks;
	const cfg = window.cdeskConfig;
	const app = document.getElementById( 'cdesk-app' );

	/* ------------------------------------------------------------------ */
	/* State                                                              */
	/* ------------------------------------------------------------------ */

	const S = {
		boot: null,
		route: { name: 'list' },
		list: { view: 'all', filters: [], search: '', page: 1, order: 'desc', data: null, selected: new Set() },
		ids: [],
		ticket: null,
		composer: { private: false, files: [] },
		collapsed: {},
		emails: null,
		emailKey: null,
		cannedId: null,
	};

	/* ------------------------------------------------------------------ */
	/* Helpers                                                            */
	/* ------------------------------------------------------------------ */

	function esc( value ) {
		return String( value ?? '' ).replace( /[&<>"']/g, ( c ) => ( { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ c ] ) );
	}

	function url( path, params ) {
		let out = cfg.root + path;
		const qs = params ? new URLSearchParams( params ).toString() : '';
		if ( qs ) {
			out += ( out.includes( '?' ) ? '&' : '?' ) + qs;
		}
		return out;
	}

	async function api( path, { method = 'GET', data, form, params } = {} ) {
		const opts = { method, headers: { 'X-WP-Nonce': cfg.nonce }, credentials: 'same-origin' };
		if ( form ) {
			opts.body = form;
		} else if ( data !== undefined ) {
			opts.headers[ 'Content-Type' ] = 'application/json';
			opts.body = JSON.stringify( data );
		}
		const res = await fetch( url( path, params ), opts );
		const json = await res.json().catch( () => ( {} ) );
		if ( ! res.ok ) {
			const err = new Error( json.message || __( 'Request failed.', 'communitydesk' ) );
			err.status = res.status;
			throw err;
		}
		return json;
	}

	function toast( message, isError ) {
		document.querySelectorAll( '.cdesk-toast' ).forEach( ( old ) => old.remove() );
		const el = document.createElement( 'div' );
		el.className = 'cdesk-toast' + ( isError ? ' is-error' : '' );
		el.textContent = message;
		document.body.appendChild( el );
		// Errors are longer and need more time to read.
		const ms = isError ? 8000 : 2600;
		setTimeout( () => el.classList.add( 'is-out' ), ms );
		setTimeout( () => el.remove(), ms + 400 );
	}

	async function run( fn ) {
		try {
			return await fn();
		} catch ( err ) {
			toast( err.message, true );
		}
	}

	const MONTHS = [ 'Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec' ];

	function shortDate( iso ) {
		const d = new Date( iso );
		return String( d.getDate() ).padStart( 2, '0' ) + ' ' + MONTHS[ d.getMonth() ] + ' ' + d.getFullYear();
	}

	function fullDate( iso ) {
		if ( ! iso ) {
			return '';
		}
		return new Date( iso ).toLocaleString( undefined, { weekday: 'short', month: 'short', day: 'numeric', year: 'numeric', hour: '2-digit', minute: '2-digit' } );
	}

	function relTime( iso ) {
		if ( ! iso ) {
			return '';
		}
		const d = new Date( iso );
		const mins = Math.round( ( Date.now() - d.getTime() ) / 60000 );
		if ( mins < 1 ) {
			return __( 'just now', 'communitydesk' );
		}
		if ( mins < 60 ) {
			/* translators: %d: minutes */
			return sprintf( __( '%d min ago', 'communitydesk' ), mins );
		}
		const hours = Math.round( mins / 60 );
		if ( hours < 24 ) {
			/* translators: %d: hours */
			return 1 === hours ? __( 'about 1 hour ago', 'communitydesk' ) : sprintf( __( 'about %d hours ago', 'communitydesk' ), hours );
		}
		const yesterday = new Date();
		yesterday.setDate( yesterday.getDate() - 1 );
		if ( d.toDateString() === yesterday.toDateString() || hours < 48 ) {
			return __( 'yesterday', 'communitydesk' );
		}
		return shortDate( iso );
	}

	function avatar( person, size ) {
		return `<span class="cdesk-avatar${ size ? ' cdesk-avatar-' + size : '' }" style="background:${ esc( person.color ) }">${ esc( person.initials ) }</span>`;
	}

	function statusBadge( status ) {
		return `<span class="cdesk-badge cdesk-status-${ esc( status ) }">${ esc( S.boot.statuses[ status ] || status ) }</span>`;
	}

	function agentById( id ) {
		return S.boot.agents.find( ( a ) => a.id === Number( id ) );
	}

	function teamById( id ) {
		return S.boot.teams.find( ( t ) => t.id === id );
	}

	function options( map, selected ) {
		return Object.entries( map ).map( ( [ value, label ] ) => `<option value="${ esc( value ) }"${ String( value ) === String( selected ) ? ' selected' : '' }>${ esc( label ) }</option>` ).join( '' );
	}

	function fileSize( bytes ) {
		return bytes > 1048576 ? ( bytes / 1048576 ).toFixed( 1 ) + ' MB' : Math.max( 1, Math.round( bytes / 1024 ) ) + ' KB';
	}

	/* Icons, 24px stroke icons drawn inline. */
	const ICON_PATHS = {
		plus: '<path d="M12 5v14M5 12h14"/>',
		search: '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>',
		back: '<path d="M19 12H5M12 19l-7-7 7-7"/>',
		left: '<path d="m15 18-6-6 6-6"/>',
		right: '<path d="m9 18 6-6-6-6"/>',
		down: '<path d="m6 9 6 6 6-6"/>',
		up: '<path d="m18 15-6-6-6 6"/>',
		arrowDown: '<path d="M12 5v14M19 12l-7 7-7-7"/>',
		arrowUp: '<path d="M12 19V5M5 12l7-7 7 7"/>',
		dots: '<circle cx="5" cy="12" r="1.5"/><circle cx="12" cy="12" r="1.5"/><circle cx="19" cy="12" r="1.5"/>',
		pencil: '<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/>',
		bolt: '<path d="M13 2 3 14h9l-1 8 10-12h-9l1-8z"/>',
		archive: '<rect x="3" y="4" width="18" height="4" rx="1"/><path d="M5 8v11a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V8M10 12h4"/>',
		alert: '<circle cx="12" cy="12" r="9"/><path d="M12 8v4M12 16h.01"/>',
		trash: '<path d="M3 6h18M8 6V4h8v2M6 6l1 14h10l1-14M10 11v6M14 11v6"/>',
		restore: '<path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/>',
		link: '<path d="M10 13a5 5 0 0 0 7.5.5l3-3a5 5 0 0 0-7-7l-1.7 1.7"/><path d="M14 11a5 5 0 0 0-7.5-.5l-3 3a5 5 0 0 0 7 7l1.7-1.7"/>',
		copy: '<rect x="9" y="9" width="12" height="12" rx="2"/><path d="M5 15H4a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1h10a1 1 0 0 1 1 1v1"/>',
		x: '<path d="M18 6 6 18M6 6l12 12"/>',
		check: '<path d="M20 6 9 17l-5-5"/>',
		bold: '<path d="M6 4h8a4 4 0 0 1 0 8H6zM6 12h9a4 4 0 0 1 0 8H6z"/>',
		italic: '<path d="M19 4h-9M14 20H5M15 4 9 20"/>',
		underline: '<path d="M6 4v6a6 6 0 0 0 12 0V4M4 21h16"/>',
		strike: '<path d="M16 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H7M4 12h16"/>',
		code: '<path d="m16 18 6-6-6-6M8 6l-6 6 6 6"/>',
		book: '<path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20V3H6.5A2.5 2.5 0 0 0 4 5.5z"/><path d="M4 19.5A2.5 2.5 0 0 0 6.5 22H20v-5"/>',
		ol: '<path d="M10 6h11M10 12h11M10 18h11M4 6h1v4M4 10h2M6 18H4c0-1 2-2 2-3s-1-1.5-2-1"/>',
		ul: '<path d="M9 6h12M9 12h12M9 18h12"/><circle cx="4" cy="6" r="1"/><circle cx="4" cy="12" r="1"/><circle cx="4" cy="18" r="1"/>',
		image: '<rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-5-5L5 21"/>',
		clip: '<path d="m21.4 11-9.2 9.2a6 6 0 0 1-8.5-8.5l9.2-9.2a4 4 0 0 1 5.7 5.7l-9.2 9.2a2 2 0 0 1-2.8-2.8l8.5-8.5"/>',
		hash: '<path d="M4 9h16M4 15h16M10 3 8 21M16 3l-2 18"/>',
		user: '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
		users: '<circle cx="9" cy="8" r="4"/><path d="M2 21a7 7 0 0 1 14 0M16 4a4 4 0 0 1 0 8M22 21a7 7 0 0 0-4-6.3"/>',
		badge: '<rect x="4" y="3" width="16" height="18" rx="2"/><circle cx="12" cy="10" r="3"/><path d="M8 17a4 4 0 0 1 8 0"/>',
		calendar: '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
		globe: '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18"/>',
		mail: '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/>',
		thumb: '<path d="M7 10v11M15 5.9 14 10h5.8a2 2 0 0 1 2 2.3l-1.4 7A2 2 0 0 1 18.5 21H7V10l4-8a3 3 0 0 1 4 3.9z"/>',
		folder: '<path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/>',
		circleCheck: '<circle cx="12" cy="12" r="9"/><path d="m8 12 3 3 5-6"/>',
		tag: '<path d="M20.6 13.4 13.4 20.6a2 2 0 0 1-2.8 0L3 13V3h10l7.6 7.6a2 2 0 0 1 0 2.8z"/><circle cx="7.5" cy="7.5" r="1"/>',
		inbox: '<path d="M22 12h-6l-2 3h-4l-2-3H2"/><path d="M5.5 5h13L22 12v6a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2v-6z"/>',
		settings: '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 0 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 0 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 0 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 0 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/>',
		list: '<path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/>',
		lock: '<rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
		merge: '<circle cx="6" cy="6" r="2"/><circle cx="6" cy="18" r="2"/><circle cx="18" cy="12" r="2"/><path d="M6 8v8M8 6c6 0 6 6 8 6"/>',
	};

	function icon( name, size ) {
		return `<svg class="cdesk-icon" width="${ size || 18 }" height="${ size || 18 }" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${ ICON_PATHS[ name ] || '' }</svg>`;
	}

	/* ------------------------------------------------------------------ */
	/* Popover menus and modals                                           */
	/* ------------------------------------------------------------------ */

	let openPopover = null;
	let openAnchor = null;

	function closeMenu() {
		if ( openPopover ) {
			openPopover.remove();
			openPopover = null;
			openAnchor = null;
		}
	}

	/**
	 * items: { label, icon, onClick, checked, danger } | { sep: true } | { heading }
	 */
	function menu( anchor, items, opts = {} ) {
		const toggleOff = openAnchor === anchor;
		closeMenu();
		if ( toggleOff ) {
			return;
		}
		const pop = document.createElement( 'div' );
		pop.className = 'cdesk cdesk-menu';
		items.forEach( ( item ) => {
			if ( item.sep ) {
				pop.insertAdjacentHTML( 'beforeend', '<div class="cdesk-menu-sep"></div>' );
				return;
			}
			if ( item.heading ) {
				pop.insertAdjacentHTML( 'beforeend', `<div class="cdesk-menu-heading">${ esc( item.heading ) }</div>` );
				return;
			}
			const btn = document.createElement( 'button' );
			btn.type = 'button';
			btn.className = 'cdesk-menu-item' + ( item.danger ? ' is-danger' : '' ) + ( item.checked ? ' is-checked' : '' );
			btn.innerHTML = ( item.icon ? icon( item.icon, 16 ) : '' ) + ( item.description
				? `<span><span class="cdesk-menu-label">${ esc( item.label ) }</span><small class="cdesk-menu-desc">${ esc( item.description ) }</small></span>`
				: `<span>${ esc( item.label ) }</span>` ) + ( item.checked ? icon( 'check', 16 ) : '' );
			btn.addEventListener( 'click', ( e ) => {
				e.stopPropagation();
				if ( ! opts.keepOpen ) {
					closeMenu();
				}
				item.onClick();
			} );
			pop.appendChild( btn );
		} );
		document.body.appendChild( pop );
		const r = anchor.getBoundingClientRect();
		const w = pop.offsetWidth;
		const h = pop.offsetHeight;
		let left = opts.alignRight ? r.right - w : r.left;
		left = Math.max( 8, Math.min( left, window.innerWidth - w - 8 ) );
		let top = r.bottom + 6;
		if ( top + h > window.innerHeight - 8 ) {
			top = Math.max( 8, r.top - h - 6 );
		}
		pop.style.left = left + window.scrollX + 'px';
		pop.style.top = top + window.scrollY + 'px';
		openPopover = pop;
		openAnchor = anchor;
	}

	document.addEventListener( 'click', ( e ) => {
		if ( openPopover && ! openPopover.contains( e.target ) && ! openAnchor.contains( e.target ) ) {
			closeMenu();
		}
	} );
	document.addEventListener( 'keydown', ( e ) => {
		if ( 'Escape' === e.key ) {
			closeMenu();
		}
	} );

	function modal( title, bodyHtml, { submitLabel, onSubmit, wide, danger } = {} ) {
		closeMenu();
		const wrap = document.createElement( 'div' );
		wrap.className = 'cdesk cdesk-modal-wrap';
		wrap.innerHTML = `<form class="cdesk-modal${ wide ? ' is-wide' : '' }" novalidate>
			<div class="cdesk-modal-head"><h2>${ esc( title ) }</h2><button type="button" class="cdesk-icon-btn" data-close aria-label="${ esc( __( 'Close', 'communitydesk' ) ) }">${ icon( 'x' ) }</button></div>
			<div class="cdesk-modal-body">${ bodyHtml }</div>
			<div class="cdesk-modal-foot">
				<button type="button" class="cdesk-btn" data-close>${ esc( __( 'Cancel', 'communitydesk' ) ) }</button>
				${ onSubmit ? `<button type="submit" class="cdesk-btn ${ danger ? 'cdesk-btn-danger' : 'cdesk-btn-primary' }">${ esc( submitLabel || __( 'Save', 'communitydesk' ) ) }</button>` : '' }
			</div>
		</form>`;
		const close = () => wrap.remove();
		wrap.addEventListener( 'click', ( e ) => {
			if ( e.target === wrap || e.target.closest( '[data-close]' ) ) {
				close();
			}
		} );
		wrap.addEventListener( 'keydown', ( e ) => {
			if ( 'Escape' === e.key ) {
				close();
			}
		} );
		const form = wrap.querySelector( 'form' );
		form.addEventListener( 'submit', async ( e ) => {
			e.preventDefault();
			if ( ! form.reportValidity() ) {
				return;
			}
			const btn = form.querySelector( '[type=submit]' );
			btn.disabled = true;
			try {
				const keepOpen = await onSubmit( form );
				if ( false !== keepOpen ) {
					close();
				}
			} catch ( err ) {
				toast( err.message, true );
			}
			btn.disabled = false;
		} );
		document.body.appendChild( wrap );
		const first = form.querySelector( 'input:not([type=hidden]):not([type=checkbox]):not([type=radio]), textarea, [contenteditable]' );
		if ( first ) {
			first.focus();
		}
		return form;
	}

	function confirmBox( title, text, onConfirm, label ) {
		modal( title, `<p>${ esc( text ) }</p>`, { submitLabel: label || __( 'Confirm', 'communitydesk' ), danger: true, onSubmit: onConfirm } );
	}

	/* ------------------------------------------------------------------ */
	/* Rich text editor                                                   */
	/* ------------------------------------------------------------------ */

	const FORMAT_BUTTONS = [
		[ 'bold', 'bold', __( 'Bold', 'communitydesk' ) ],
		[ 'italic', 'italic', __( 'Italic', 'communitydesk' ) ],
		[ 'underline', 'underline', __( 'Underline', 'communitydesk' ) ],
		[ 'strikeThrough', 'strike', __( 'Strikethrough', 'communitydesk' ) ],
		[ 'code', 'code', __( 'Code', 'communitydesk' ) ],
		null,
		[ 'insertOrderedList', 'ol', __( 'Numbered list', 'communitydesk' ) ],
		[ 'insertUnorderedList', 'ul', __( 'Bulleted list', 'communitydesk' ) ],
		null,
		[ 'link', 'link', __( 'Link', 'communitydesk' ) ],
		[ 'image', 'image', __( 'Image', 'communitydesk' ) ],
	];

	function editorHtml( name, html, placeholder ) {
		const bar = FORMAT_BUTTONS.map( ( b ) => ( b ? `<button type="button" class="cdesk-fmt" data-fmt="${ b[ 0 ] }" title="${ esc( b[ 2 ] ) }">${ icon( b[ 1 ], 17 ) }</button>` : '<span class="cdesk-fmt-sep"></span>' ) ).join( '' );
		return `<div class="cdesk-editor" data-editor="${ esc( name ) }">
			<div class="cdesk-editor-area" contenteditable="true" data-placeholder="${ esc( placeholder || '' ) }">${ withoutData( html ) }</div>
			<div class="cdesk-editor-bar">${ bar }</div>
		</div>`;
	}

	function editorValue( root, name ) {
		const area = root.querySelector( `[data-editor="${ name }"] .cdesk-editor-area` );
		const html = area ? area.innerHTML.trim() : '';
		return area && '' === area.textContent.trim() && ! html.includes( '<img' ) ? '' : html;
	}

	function pickFiles( multiple, accept ) {
		return new Promise( ( resolve ) => {
			const input = document.createElement( 'input' );
			input.type = 'file';
			input.multiple = !! multiple;
			if ( accept ) {
				input.accept = accept;
			}
			input.addEventListener( 'change', () => resolve( Array.from( input.files ) ) );
			input.click();
		} );
	}

	async function formatCommand( btn ) {
		const area = btn.closest( '.cdesk-editor' ).querySelector( '.cdesk-editor-area' );
		const cmd = btn.dataset.fmt;
		area.focus();
		if ( 'code' === cmd ) {
			const text = window.getSelection().toString();
			document.execCommand( 'insertHTML', false, '<code>' + esc( text || 'code' ) + '</code>&nbsp;' );
		} else if ( 'link' === cmd ) {
			const href = window.prompt( __( 'Link address', 'communitydesk' ), 'https://' );
			if ( href ) {
				document.execCommand( 'createLink', false, href );
			}
		} else if ( 'image' === cmd ) {
			const range = window.getSelection().rangeCount ? window.getSelection().getRangeAt( 0 ) : null;
			const files = await pickFiles( false, 'image/*' );
			if ( ! files.length ) {
				return;
			}
			const form = new FormData();
			form.append( 'file', files[ 0 ] );
			await run( async () => {
				const res = await api( '/uploads', { method: 'POST', form } );
				area.focus();
				if ( range ) {
					const sel = window.getSelection();
					sel.removeAllRanges();
					sel.addRange( range );
				}
				document.execCommand( 'insertHTML', false, `<img src="${ esc( res[ 0 ].url ) }" alt="${ esc( res[ 0 ].name ) }">` );
			} );
		} else {
			document.execCommand( cmd, false, null );
		}
	}

	/* ------------------------------------------------------------------ */
	/* Routing and shell                                                  */
	/* ------------------------------------------------------------------ */

	/**
	 * Extra screens from add-ons, see docs/javascript-hooks.md.
	 *
	 * @return {Array} Screens with id, label, render and optional adminOnly.
	 */
	function customScreens() {
		return applyFilters( 'communitydesk.screens', [], S.boot ).filter( ( s ) => s && s.id && 'function' === typeof s.render && ( ! s.adminOnly || S.boot.is_admin ) );
	}

	function parseHash() {
		const parts = window.location.hash.replace( /^#\/?/, '' ).split( '/' );
		const custom = customScreens().find( ( s ) => s.id === parts[ 0 ] );
		if ( custom ) {
			return { name: 'custom', id: custom.id, screen: custom, params: parts.slice( 1 ) };
		}
		if ( 'ticket' === parts[ 0 ] && parts[ 1 ] ) {
			return { name: 'ticket', id: Number( parts[ 1 ] ) };
		}
		if ( [ 'team', 'emails', 'canned', 'fields', 'settings', 'shortcodes' ].includes( parts[ 0 ] ) && S.boot.is_admin ) {
			return { name: parts[ 0 ] };
		}
		if ( 'docs' === parts[ 0 ] ) {
			return { name: 'docs' };
		}
		return { name: 'list' };
	}

	function go( hash ) {
		if ( window.location.hash === hash ) {
			route();
		} else {
			window.location.hash = hash;
		}
	}

	function route() {
		closeMenu();
		S.route = parseHash();
		const screens = { list: showList, ticket: showTicket, team: () => {
			showTeam();
			// Connections change outside this page, so load the latest before showing them.
			run( async () => applyTeamPayload( await api( '/members' ) ) );
		}, emails: showEmails, canned: showCanned, fields: showFields, settings: showSettings, shortcodes: showShortcodes, docs: showDocs, custom: showCustom };
		screens[ S.route.name ]();
		doAction( 'communitydesk.screenRendered', S.route, app );
	}

	function showCustom() {
		shell( '<div class="cdesk-page" data-region="custom"></div>' );
		S.route.screen.render( app.querySelector( '[data-region="custom"]' ), S.route.params );
	}

	function shell( content ) {
		const tabs = [ [ 'list', '#/', __( 'Tickets', 'communitydesk' ), 'inbox' ] ];
		if ( S.boot.is_admin ) {
			tabs.push(
				[ 'team', '#/team', __( 'Team', 'communitydesk' ), 'users' ],
				[ 'emails', '#/emails', __( 'Email templates', 'communitydesk' ), 'mail' ],
				[ 'canned', '#/canned', __( 'Canned replies', 'communitydesk' ), 'bolt' ],
				[ 'fields', '#/fields', __( 'Custom fields', 'communitydesk' ), 'list' ],
				[ 'settings', '#/settings', __( 'Settings', 'communitydesk' ), 'settings' ],
				[ 'shortcodes', '#/shortcodes', __( 'Shortcodes', 'communitydesk' ), 'code' ]
			);
		}
		customScreens().forEach( ( s ) => tabs.push( [ s.id, '#/' + s.id, s.label, s.icon || 'list' ] ) );
		tabs.push( [ 'docs', '#/docs', __( 'Docs', 'communitydesk' ), 'book' ] );
		const current = { ticket: 'list', custom: S.route.id }[ S.route.name ] || S.route.name;
		const brand = S.boot.branding;
		app.innerHTML = `<div class="cdesk-top">
				<div class="cdesk-brand">${ brand.logo_url ? `<img src="${ esc( brand.logo_url ) }" alt="">` : icon( 'inbox', 20 ) }<span>${ esc( brand.product_name ) }</span></div>
				<nav class="cdesk-tabs">${ tabs.map( ( t ) => `<a href="${ esc( t[ 1 ] ) }" class="${ current === t[ 0 ] ? 'is-active' : '' }">${ ICON_PATHS[ t[ 3 ] ] ? icon( t[ 3 ], 16 ) : '' }${ esc( t[ 2 ] ) }</a>` ).join( '' ) }</nav>
				<button type="button" class="cdesk-me" data-act="me-menu">${ avatar( S.boot.me, 'sm' ) }<span>${ esc( S.boot.me.name ) }</span>${ icon( 'down', 16 ) }</button>
			</div>
			<div class="cdesk-body">${ content }</div>`;
	}

	/* ------------------------------------------------------------------ */
	/* Ticket list                                                        */
	/* ------------------------------------------------------------------ */

	const FILTER_FIELDS = {
		agent: [ __( 'Agent', 'communitydesk' ), 'user' ],
		assignment: [ __( 'Assignment', 'communitydesk' ), 'badge' ],
		attachments: [ __( 'Attachments', 'communitydesk' ), 'clip' ],
		created: [ __( 'Creation date', 'communitydesk' ), 'calendar' ],
		followers: [ __( 'Followers', 'communitydesk' ), 'users' ],
		language: [ __( 'Language', 'communitydesk' ), 'globe' ],
		last_activity: [ __( 'Last activity', 'communitydesk' ), 'calendar' ],
		last_message: [ __( 'Last message', 'communitydesk' ), 'mail' ],
		priority: [ __( 'Priority', 'communitydesk' ), 'arrowUp' ],
		rating: [ __( 'Rating', 'communitydesk' ), 'thumb' ],
		status: [ __( 'Status', 'communitydesk' ), 'circleCheck' ],
		tag: [ __( 'Tag', 'communitydesk' ), 'tag' ],
		team: [ __( 'Team', 'communitydesk' ), 'users' ],
	};

	function filterChoices( field ) {
		const agents = {};
		S.boot.agents.forEach( ( a ) => ( agents[ a.id ] = a.name ) );
		const days = { 1: __( 'Last 24 hours', 'communitydesk' ), 7: __( 'Last 7 days', 'communitydesk' ), 30: __( 'Last 30 days', 'communitydesk' ), 90: __( 'Last 90 days', 'communitydesk' ) };
		const teams = {};
		S.boot.teams.forEach( ( t ) => ( teams[ t.id ] = t.name ) );
		return {
			agent: { me: __( 'Me', 'communitydesk' ), none: __( 'Unassigned', 'communitydesk' ), ...agents },
			assignment: { assigned: __( 'Assigned', 'communitydesk' ), unassigned: __( 'Unassigned', 'communitydesk' ) },
			attachments: { yes: __( 'Has attachments', 'communitydesk' ), no: __( 'No attachments', 'communitydesk' ) },
			created: days,
			last_activity: days,
			last_message: days,
			followers: { me: __( 'Me', 'communitydesk' ), ...agents },
			priority: S.boot.priorities,
			rating: { good: __( 'Good', 'communitydesk' ), bad: __( 'Bad', 'communitydesk' ), none: __( 'Not rated', 'communitydesk' ) },
			status: S.boot.statuses,
			team: teams,
		}[ field ];
	}

	function viewTitle() {
		const v = S.list.view;
		if ( 'handle' === v ) {
			return __( 'Tickets to handle', 'communitydesk' );
		}
		if ( 'mine' === v ) {
			return __( 'My open tickets', 'communitydesk' );
		}
		if ( v.startsWith( 'status:' ) ) {
			return S.boot.statuses[ v.slice( 7 ) ];
		}
		if ( v.startsWith( 'folder:' ) ) {
			return { archive: __( 'Archive', 'communitydesk' ), spam: __( 'Spam', 'communitydesk' ), trash: __( 'Trash', 'communitydesk' ) }[ v.slice( 7 ) ];
		}
		if ( v.startsWith( 'view:' ) ) {
			const saved = S.boot.views.find( ( x ) => 'view:' + x.id === v );
			return saved ? saved.name : '';
		}
		return __( 'All recent tickets', 'communitydesk' );
	}

	/** Keep new counts, also for the red number in the WordPress menu. */
	function setCounts( counts ) {
		S.boot.counts = counts;
		const badge = document.querySelector( '.cdesk-menu-count' );
		if ( badge ) {
			const n = counts.handle || 0;
			badge.className = 'awaiting-mod cdesk-menu-count count-' + n;
			badge.firstElementChild.textContent = n;
			/* translators: %d: number of tickets */
			badge.lastElementChild.textContent = sprintf( _n( '%d ticket to handle', '%d tickets to handle', n, 'communitydesk' ), n );
		}
	}

	function sidebarHtml() {
		const c = S.boot.counts;
		const item = ( view, label, showCount ) => {
			const count = c[ view ];
			return `<button type="button" class="cdesk-nav-item${ S.list.view === view ? ' is-active' : '' }" data-act="view" data-view="${ esc( view ) }"><span>${ esc( label ) }</span>${ showCount && count !== undefined ? `<span class="cdesk-count">${ count }</span>` : '' }</button>`;
		};
		return `<aside class="cdesk-side">
			<div class="cdesk-side-head">
				<h1>${ esc( __( 'Tickets', 'communitydesk' ) ) }</h1>
				<button type="button" class="cdesk-btn cdesk-btn-primary" data-act="new-ticket">${ icon( 'plus', 16 ) }${ esc( __( 'New ticket', 'communitydesk' ) ) }</button>
			</div>
			<label class="cdesk-search">${ icon( 'search', 16 ) }<input type="search" data-input="search" placeholder="${ esc( __( 'Search in all tickets', 'communitydesk' ) ) }" value="${ esc( S.list.search ) }"></label>
			<div class="cdesk-nav">
				${ item( 'all', __( 'All recent tickets', 'communitydesk' ), false ) }
				${ item( 'handle', __( 'Tickets to handle', 'communitydesk' ), true ) }
				${ item( 'mine', __( 'My open tickets', 'communitydesk' ), true ) }
			</div>
			<div class="cdesk-nav">
				<div class="cdesk-nav-heading"><span>${ esc( __( 'Ticket views', 'communitydesk' ) ) }</span><button type="button" class="cdesk-link" data-act="manage-views">${ esc( __( 'Manage', 'communitydesk' ) ) }</button></div>
				${ S.boot.views.length ? S.boot.views.map( ( v ) => item( 'view:' + v.id, v.name, true ) ).join( '' ) : `<p class="cdesk-nav-empty">${ esc( __( 'Add filters and save them as a view.', 'communitydesk' ) ) }</p>` }
			</div>
			<div class="cdesk-nav">
				<div class="cdesk-nav-heading"><span>${ esc( __( 'Statuses', 'communitydesk' ) ) }</span></div>
				${ Object.entries( S.boot.statuses ).map( ( [ k, label ] ) => item( 'status:' + k, label, ! [ 'solved', 'closed' ].includes( k ) ) ).join( '' ) }
			</div>
			<div class="cdesk-nav">
				<div class="cdesk-nav-heading"><span>${ esc( __( 'Folders', 'communitydesk' ) ) }</span></div>
				${ item( 'folder:archive', __( 'Archive', 'communitydesk' ), false ) }
				${ item( 'folder:spam', __( 'Spam', 'communitydesk' ), true ) }
				${ item( 'folder:trash', __( 'Trash', 'communitydesk' ), true ) }
			</div>
		</aside>`;
	}

	function filterChipsHtml() {
		return S.list.filters.map( ( f, i ) => {
			const def = FILTER_FIELDS[ f.field ];
			const choices = filterChoices( f.field );
			const control = choices
				? `<select data-input="filter-value" data-index="${ i }"><option value="">${ esc( __( 'Any', 'communitydesk' ) ) }</option>${ options( choices, f.value ) }</select>`
				: `<input type="text" data-input="filter-value" data-index="${ i }" value="${ esc( f.value ) }" placeholder="${ esc( __( 'Type a value', 'communitydesk' ) ) }">`;
			return `<span class="cdesk-chip">${ icon( def[ 1 ], 14 ) }<b>${ esc( def[ 0 ] ) }</b>${ control }<button type="button" class="cdesk-chip-x" data-act="remove-filter" data-index="${ i }" aria-label="${ esc( __( 'Remove filter', 'communitydesk' ) ) }">${ icon( 'x', 14 ) }</button></span>`;
		} ).join( '' );
	}

	function paginationHtml( data ) {
		const pages = Math.max( 1, Math.ceil( data.total / data.per_page ) );
		if ( pages < 2 ) {
			return '';
		}
		const p = data.page;
		const nums = [];
		for ( let i = Math.max( 1, p - 2 ); i <= Math.min( pages, p + 2 ); i++ ) {
			nums.push( i );
		}
		return `<div class="cdesk-pages">
			<button type="button" class="cdesk-icon-btn" data-act="page" data-page="${ p - 1 }" ${ p <= 1 ? 'disabled' : '' } aria-label="${ esc( __( 'Previous page', 'communitydesk' ) ) }">${ icon( 'left', 16 ) }</button>
			${ nums.map( ( n ) => `<button type="button" class="cdesk-pagenum${ n === p ? ' is-active' : '' }" data-act="page" data-page="${ n }">${ n }</button>` ).join( '' ) }
			<button type="button" class="cdesk-icon-btn" data-act="page" data-page="${ p + 1 }" ${ p >= pages ? 'disabled' : '' } aria-label="${ esc( __( 'Next page', 'communitydesk' ) ) }">${ icon( 'right', 16 ) }</button>
		</div>`;
	}

	function bulkBarHtml() {
		const n = S.list.selected.size;
		const inFolder = S.list.view.startsWith( 'folder:' );
		const removable = 'folder:trash' === S.list.view || 'folder:spam' === S.list.view;
		/* translators: %d: number of tickets */
		return `<div class="cdesk-bulk"><b>${ esc( sprintf( __( '%d selected', 'communitydesk' ), n ) ) }</b>
			<button type="button" class="cdesk-btn cdesk-btn-sm" data-act="bulk" data-bulk="agent" data-value="me">${ esc( __( 'Assign to me', 'communitydesk' ) ) }</button>
			<button type="button" class="cdesk-btn cdesk-btn-sm" data-act="bulk-status">${ esc( __( 'Set status', 'communitydesk' ) ) }${ icon( 'down', 14 ) }</button>
			${ inFolder ? `<button type="button" class="cdesk-btn cdesk-btn-sm" data-act="bulk" data-bulk="folder" data-value="inbox">${ icon( 'restore', 15 ) }${ esc( __( 'Move to inbox', 'communitydesk' ) ) }</button>` : '' }
			${ 'folder:archive' !== S.list.view ? `<button type="button" class="cdesk-btn cdesk-btn-sm" data-act="bulk" data-bulk="folder" data-value="archive">${ icon( 'archive', 15 ) }${ esc( __( 'Archive', 'communitydesk' ) ) }</button>` : '' }
			${ 'folder:spam' !== S.list.view ? `<button type="button" class="cdesk-btn cdesk-btn-sm" data-act="bulk" data-bulk="folder" data-value="spam">${ icon( 'alert', 15 ) }${ esc( __( 'Spam', 'communitydesk' ) ) }</button>` : '' }
			${ 'folder:trash' !== S.list.view ? `<button type="button" class="cdesk-btn cdesk-btn-sm" data-act="bulk" data-bulk="folder" data-value="trash">${ icon( 'trash', 15 ) }${ esc( __( 'Trash', 'communitydesk' ) ) }</button>` : '' }
			${ removable ? `<button type="button" class="cdesk-btn cdesk-btn-sm cdesk-btn-danger" data-act="bulk-delete">${ esc( __( 'Delete forever', 'communitydesk' ) ) }</button>` : '' }
			<button type="button" class="cdesk-link" data-act="clear-selection">${ esc( __( 'Clear', 'communitydesk' ) ) }</button>
		</div>`;
	}

	function rowHtml( t ) {
		const checked = S.list.selected.has( t.id );
		return `<tr data-act="open-ticket" data-id="${ t.id }" class="${ checked ? 'is-selected' : '' }">
			<td class="cdesk-col-check"><input type="checkbox" data-input="select-row" data-id="${ t.id }" ${ checked ? 'checked' : '' } aria-label="${ esc( __( 'Select ticket', 'communitydesk' ) ) }"></td>
			<td class="cdesk-col-req"><div class="cdesk-person">${ avatar( t.requester ) }<div><div class="cdesk-person-name">${ esc( t.requester.name || t.requester.email ) }</div><div class="cdesk-person-mail">${ esc( t.requester.email ) }</div></div></div></td>
			<td class="cdesk-col-subject"><span class="cdesk-dot cdesk-prio-${ esc( t.priority ) }" title="${ esc( S.boot.priorities[ t.priority ] ) }"></span><span class="cdesk-ellipsis">${ esc( t.subject ) }</span>${ t.has_attachments ? icon( 'clip', 14 ) : '' }</td>
			<td class="cdesk-col-agent">${ t.agent ? esc( t.agent.name ) : `<span class="cdesk-muted">${ esc( __( 'unassigned', 'communitydesk' ) ) }</span>` }</td>
			<td class="cdesk-col-status">${ statusBadge( t.status ) }</td>
			<td class="cdesk-col-time" title="${ esc( fullDate( t.last_message_at ) ) }">${ esc( relTime( t.last_message_at ) ) }</td>
			<td class="cdesk-col-menu"><button type="button" class="cdesk-icon-btn" data-act="row-menu" data-id="${ t.id }" aria-label="${ esc( __( 'Actions', 'communitydesk' ) ) }">${ icon( 'dots' ) }</button></td>
		</tr>`;
	}

	function listMainHtml() {
		const data = S.list.data;
		const all = data && data.tickets.length && data.tickets.every( ( t ) => S.list.selected.has( t.id ) );
		let table;
		if ( ! data ) {
			table = `<div class="cdesk-empty">${ esc( __( 'Loading', 'communitydesk' ) ) }</div>`;
		} else if ( ! data.tickets.length ) {
			table = `<div class="cdesk-empty">${ icon( 'inbox', 32 ) }<p>${ esc( __( 'No tickets here.', 'communitydesk' ) ) }</p></div>`;
		} else {
			table = `<table class="cdesk-table cdesk-table-list">
				<thead><tr>
					<th class="cdesk-col-check"><input type="checkbox" data-input="select-all" ${ all ? 'checked' : '' } aria-label="${ esc( __( 'Select all', 'communitydesk' ) ) }"></th>
					<th>${ esc( __( 'Requester', 'communitydesk' ) ) }</th>
					<th>${ esc( __( 'Subject', 'communitydesk' ) ) }</th>
					<th>${ esc( __( 'Agent', 'communitydesk' ) ) }</th>
					<th>${ esc( __( 'Status', 'communitydesk' ) ) }</th>
					<th><button type="button" class="cdesk-sort" data-act="sort">${ esc( __( 'Last message', 'communitydesk' ) ) }${ 'priority' === S.list.order ? '' : icon( 'desc' === S.list.order ? 'arrowDown' : 'arrowUp', 14 ) }</button></th>
					<th></th>
				</tr></thead>
				<tbody>${ data.tickets.map( rowHtml ).join( '' ) }</tbody>
			</table>`;
		}
		/* translators: %d: number of tickets */
		const countText = data ? sprintf( 1 === data.total ? __( '%d ticket', 'communitydesk' ) : __( '%d tickets', 'communitydesk' ), data.total ) : '';
		return `<section class="cdesk-main">
			<div class="cdesk-main-head"><button type="button" class="cdesk-btn cdesk-side-toggle" data-act="toggle-side" aria-expanded="${ S.sideOpen ? 'true' : 'false' }">${ icon( 'list', 16 ) }${ esc( __( 'Views and search', 'communitydesk' ) ) }</button><h2>${ esc( viewTitle() ) }${ S.list.search ? ` <span class="cdesk-muted">${ esc( sprintf( __( 'matching "%s"', 'communitydesk' ), S.list.search ) ) }</span>` : '' }</h2></div>
			<div class="cdesk-filters">
				<button type="button" class="cdesk-btn" data-act="add-filter">${ icon( 'plus', 16 ) }${ esc( __( 'Add filter', 'communitydesk' ) ) }</button>
				${ filterChipsHtml() }
				${ S.list.filters.length ? `<button type="button" class="cdesk-link" data-act="save-view">${ esc( __( 'Save as view', 'communitydesk' ) ) }</button><button type="button" class="cdesk-link cdesk-muted" data-act="clear-filters">${ esc( __( 'Clear filters', 'communitydesk' ) ) }</button>` : '' }
			</div>
			<div class="cdesk-list-bar">${ S.list.selected.size ? bulkBarHtml() : `<span class="cdesk-muted">${ esc( countText ) }</span>` }<div class="cdesk-list-tools">
				<select class="cdesk-select-sm" data-input="sort" aria-label="${ esc( __( 'Sort tickets', 'communitydesk' ) ) }">${ options( {
					desc: __( 'Newest first', 'communitydesk' ),
					asc: __( 'Oldest first', 'communitydesk' ),
					priority: __( 'Priority first', 'communitydesk' ),
				}, S.list.order ) }</select>${ data ? paginationHtml( data ) : '' }</div></div>
			<div class="cdesk-table-wrap">${ table }</div>
		</section>`;
	}

	function renderList() {
		const search = document.activeElement && 'search' === document.activeElement.dataset.input;
		const wrap = app.querySelector( '.cdesk-table-wrap' );
		const scroll = wrap ? wrap.scrollTop : 0;
		// On small screens the sidebar is a drawer, opened with the Views and search button.
		shell( `<div class="cdesk-list-screen${ S.sideOpen ? ' is-side-open' : '' }">${ sidebarHtml() }<div class="cdesk-side-backdrop" data-act="toggle-side"></div>${ listMainHtml() }</div>` );
		const newWrap = app.querySelector( '.cdesk-table-wrap' );
		if ( newWrap ) {
			newWrap.scrollTop = scroll;
		}
		if ( search ) {
			const input = app.querySelector( '[data-input="search"]' );
			input.focus();
			input.setSelectionRange( input.value.length, input.value.length );
		}
	}

	async function loadList() {
		const params = { view: S.list.view, page: S.list.page, order: S.list.order, search: S.list.search, per_page: S.boot.per_page };
		const filters = S.list.filters.filter( ( f ) => '' !== f.value );
		if ( filters.length ) {
			params.filters = JSON.stringify( filters );
		}
		const [ data, counts ] = await Promise.all( [ api( '/tickets', { params } ), api( '/counts' ) ] );
		S.list.data = data;
		S.ids = data.ids;
		setCounts( counts );
		const visible = new Set( data.tickets.map( ( t ) => t.id ) );
		S.list.selected.forEach( ( id ) => ! visible.has( id ) && S.list.selected.delete( id ) );
		if ( 'list' === S.route.name ) {
			renderList();
		}
	}

	function showList() {
		renderList();
		run( loadList );
	}

	function refreshList() {
		S.list.page = 1;
		run( loadList );
	}

	function rowMenu( btn, id ) {
		const t = S.list.data.tickets.find( ( x ) => x.id === id );
		const set = ( changes ) => run( async () => {
			await api( '/tickets/' + id, { method: 'POST', data: changes } );
			await loadList();
		} );
		const items = [
			{ label: __( 'Open ticket', 'communitydesk' ), icon: 'right', onClick: () => go( '#/ticket/' + id ) },
			{ label: __( 'Assign to me', 'communitydesk' ), icon: 'user', onClick: () => set( { agent_id: S.boot.me.id } ) },
			{ sep: true },
			{ heading: __( 'Status', 'communitydesk' ) },
			...Object.entries( S.boot.statuses ).map( ( [ k, label ] ) => ( { label, checked: t.status === k, onClick: () => set( { status: k } ) } ) ),
			{ sep: true },
		];
		if ( 'inbox' !== t.folder ) {
			items.push( { label: __( 'Move to inbox', 'communitydesk' ), icon: 'restore', onClick: () => set( { folder: 'inbox' } ) } );
		}
		if ( 'archive' !== t.folder ) {
			items.push( { label: __( 'Archive', 'communitydesk' ), icon: 'archive', onClick: () => set( { folder: 'archive' } ) } );
		}
		if ( 'spam' !== t.folder ) {
			items.push( { label: __( 'Mark as spam', 'communitydesk' ), icon: 'alert', onClick: () => set( { folder: 'spam' } ) } );
		}
		if ( 'trash' !== t.folder ) {
			items.push( { label: __( 'Move to trash', 'communitydesk' ), icon: 'trash', danger: true, onClick: () => set( { folder: 'trash' } ) } );
		} else {
			items.push( { label: __( 'Delete forever', 'communitydesk' ), icon: 'trash', danger: true, onClick: () => deleteForever( [ id ] ) } );
		}
		menu( btn, items, { alignRight: true } );
	}

	function deleteForever( ids, after ) {
		confirmBox( __( 'Delete forever', 'communitydesk' ), __( 'These tickets and all their messages will be deleted. This cannot be undone.', 'communitydesk' ), async () => {
			await api( '/tickets/bulk', { method: 'POST', data: { ids, action: 'delete' } } );
			S.list.selected.clear();
			toast( __( 'Deleted.', 'communitydesk' ) );
			if ( after ) {
				after();
			} else {
				await loadList();
			}
		}, __( 'Delete', 'communitydesk' ) );
	}

	function manageViews() {
		const rows = () => S.boot.views.map( ( v, i ) => `<div class="cdesk-row-edit">
			<input type="text" name="view_${ i }" value="${ esc( v.name ) }" required>
			<span class="cdesk-muted cdesk-small">${ esc( v.filters.map( ( f ) => ( FILTER_FIELDS[ f.field ] || [ f.field ] )[ 0 ] ).join( ', ' ) ) }</span>
			<label class="cdesk-check"><input type="checkbox" name="delete_${ i }"> ${ esc( __( 'Delete', 'communitydesk' ) ) }</label>
		</div>` ).join( '' );
		modal( __( 'Manage ticket views', 'communitydesk' ), S.boot.views.length ? `<p class="cdesk-muted">${ esc( __( 'To create a view, add filters to the ticket list and click Save as view.', 'communitydesk' ) ) }</p>${ rows() }` : `<p>${ esc( __( 'No views yet. Add filters to the ticket list and click Save as view.', 'communitydesk' ) ) }</p>`, {
			onSubmit: async ( form ) => {
				const views = [];
				S.boot.views.forEach( ( v, i ) => {
					if ( ! form.elements[ 'delete_' + i ].checked ) {
						views.push( { ...v, name: form.elements[ 'view_' + i ].value } );
					}
				} );
				const res = await api( '/views', { method: 'POST', data: { views } } );
				S.boot.views = res.views;
				setCounts( res.counts );
				if ( S.list.view.startsWith( 'view:' ) && ! res.views.some( ( v ) => 'view:' + v.id === S.list.view ) ) {
					S.list.view = 'all';
				}
				renderList();
				refreshList();
			},
		} );
	}

	function saveView() {
		modal( __( 'Save as view', 'communitydesk' ), `<label class="cdesk-field">${ esc( __( 'View name', 'communitydesk' ) ) }<input type="text" name="name" required></label>`, {
			onSubmit: async ( form ) => {
				// Keep everything that narrows the list now: the sidebar item, or the saved view, plus the filters.
				const from = S.boot.views.find( ( v ) => 'view:' + v.id === S.list.view );
				const filters = S.list.filters.filter( ( f ) => '' !== f.value );
				const views = [ ...S.boot.views, {
					id: '',
					name: form.elements.name.value,
					base: from ? from.base : S.list.view,
					order: S.list.order,
					filters: from ? [ ...from.filters, ...filters ] : filters,
				} ];
				const res = await api( '/views', { method: 'POST', data: { views } } );
				S.boot.views = res.views;
				setCounts( res.counts );
				S.list.view = 'view:' + res.views[ res.views.length - 1 ].id;
				S.list.filters = [];
				refreshList();
			},
		} );
	}

	function agentOptions( selected, emptyLabel ) {
		return `<option value="0">${ esc( emptyLabel ) }</option>` + S.boot.agents.map( ( a ) => `<option value="${ a.id }"${ a.id === Number( selected ) ? ' selected' : '' }>${ esc( a.name ) }</option>` ).join( '' );
	}

	function teamOptions( selected ) {
		return `<option value="">${ esc( __( 'No team', 'communitydesk' ) ) }</option>` + S.boot.teams.map( ( t ) => `<option value="${ esc( t.id ) }"${ t.id === selected ? ' selected' : '' }>${ esc( t.name ) }</option>` ).join( '' );
	}

	function newTicket() {
		const body = `<label class="cdesk-field">${ esc( __( 'Find an existing user', 'communitydesk' ) ) }<input type="search" name="user_search" autocomplete="off" placeholder="${ esc( __( 'Search by name or email', 'communitydesk' ) ) }">
				<small class="cdesk-muted">${ esc( __( 'Fills in the name and email below. For a new customer, type them yourself.', 'communitydesk' ) ) }</small></label>
			<div class="cdesk-grid-2">
				<label class="cdesk-field">${ esc( __( 'Requester name', 'communitydesk' ) ) }<input type="text" name="name" autocomplete="off"></label>
				<label class="cdesk-field">${ esc( __( 'Requester email', 'communitydesk' ) ) }<input type="email" name="email" autocomplete="off" required></label>
			</div>
			<label class="cdesk-field">${ esc( __( 'Subject', 'communitydesk' ) ) }<input type="text" name="subject" required></label>
			<div class="cdesk-field">${ esc( __( 'Message', 'communitydesk' ) ) }${ editorHtml( 'new', '', __( 'Write the message', 'communitydesk' ) ) }</div>
			<div class="cdesk-radio-group">
				<label class="cdesk-check"><input type="radio" name="as_agent" value="0" checked> ${ esc( __( 'Message is from the customer', 'communitydesk' ) ) }</label>
				<label class="cdesk-check"><input type="radio" name="as_agent" value="1"> ${ esc( __( 'Send it to the customer as my reply', 'communitydesk' ) ) }</label>
			</div>
			<div class="cdesk-grid-2">
				<label class="cdesk-field">${ esc( __( 'Priority', 'communitydesk' ) ) }<select name="priority">${ options( S.boot.priorities, 'medium' ) }</select></label>
				<label class="cdesk-field">${ esc( __( 'Status', 'communitydesk' ) ) }<select name="status">${ options( S.boot.statuses, 'open' ) }</select></label>
				<label class="cdesk-field">${ esc( __( 'Agent', 'communitydesk' ) ) }<select name="agent_id">${ agentOptions( 0, __( 'Unassigned', 'communitydesk' ) ) }</select></label>
				<label class="cdesk-field">${ esc( __( 'Team', 'communitydesk' ) ) }<select name="team_id">${ teamOptions( S.boot.settings ? S.boot.settings.default_team : ( S.boot.teams[ 0 ] || {} ).id ) }</select></label>
			</div>`;
		modal( __( 'New ticket', 'communitydesk' ), body, {
			wide: true,
			submitLabel: __( 'Create ticket', 'communitydesk' ),
			onSubmit: async ( form ) => {
				const message = editorValue( form, 'new' );
				if ( ! message ) {
					throw new Error( __( 'Please write a message.', 'communitydesk' ) );
				}
				const data = new FormData();
				[ 'name', 'email', 'subject', 'priority', 'status', 'agent_id', 'team_id' ].forEach( ( k ) => data.append( k, form.elements[ k ].value ) );
				data.append( 'as_agent', form.querySelector( '[name=as_agent]:checked' ).value );
				data.append( 'message', message );
				const ticket = await api( '/tickets', { method: 'POST', form: data } );
				toast( __( 'Ticket created.', 'communitydesk' ) );
				go( '#/ticket/' + ticket.id );
			},
		} );
		userSearch( document.querySelector( '.cdesk-modal' ).elements );
	}

	/** Search WordPress users for a new ticket. Choosing one fills in name and email. */
	function userSearch( { user_search: input, name, email, subject } ) {
		let timer;
		input.addEventListener( 'input', () => {
			clearTimeout( timer );
			closeMenu();
			const search = input.value.trim();
			if ( search.length < 2 ) {
				return;
			}
			timer = setTimeout( () => run( async () => {
				const users = await api( '/users', { params: { search } } );
				// The person typed on or left the field while waiting.
				if ( input.value.trim() !== search || document.activeElement !== input ) {
					return;
				}
				closeMenu();
				if ( ! users.length ) {
					menu( input, [ { heading: __( 'No user found', 'communitydesk' ) } ] );
					return;
				}
				menu( input, users.map( ( u ) => ( {
					label: u.name,
					description: u.email,
					onClick: () => {
						name.value = u.name;
						email.value = u.email;
						input.value = '';
						subject.focus();
					},
				} ) ) );
				hash.pop = openPopover;
				hash.pop.querySelector( 'button' ).classList.add( 'is-active' );
			} ), 200 );
		} );
		input.addEventListener( 'keydown', ( e ) => {
			if ( 'Escape' === e.key && openPopover ) {
				// Close only the list, not the window with the form.
				e.stopPropagation();
				closeMenu();
			} else if ( 'Tab' === e.key ) {
				closeMenu();
			} else if ( 'Enter' === e.key && ! hashOpen() ) {
				// Enter in the search must not create the ticket.
				e.preventDefault();
			} else {
				hashKeys( e );
			}
		} );
	}

	/* ------------------------------------------------------------------ */
	/* Ticket screen                                                      */
	/* ------------------------------------------------------------------ */

	function showTicket() {
		S.ticket = null;
		S.composer = { private: false, files: [] };
		shell( `<div class="cdesk-ticket-screen"><div class="cdesk-empty">${ esc( __( 'Loading', 'communitydesk' ) ) }</div></div>` );
		run( async () => {
			const data = await api( '/tickets/' + S.route.id );
			S.ticket = data;
			renderTicket();
		} );
	}

	async function reloadTicket() {
		S.ticket = await api( '/tickets/' + S.ticket.ticket.id );
		renderTicketParts();
	}

	async function updateTicket( changes ) {
		S.ticket = await api( '/tickets/' + S.ticket.ticket.id, { method: 'POST', data: changes } );
		renderTicketParts();
	}

	function renderTicket() {
		const t = S.ticket.ticket;
		shell( `<div class="cdesk-ticket-screen">
			<div class="cdesk-convo">
				<div class="cdesk-convo-head" data-region="head"></div>
				<div class="cdesk-toolbar" data-region="toolbar"></div>
				<div class="cdesk-thread" data-region="thread"></div>
				${ composerHtml( t ) }
			</div>
			<aside class="cdesk-details">
				<div class="cdesk-details-head"><h2>${ esc( __( 'Details', 'communitydesk' ) ) }</h2></div>
				<div class="cdesk-details-body" data-region="details"></div>
			</aside>
		</div>` );
		renderTicketParts();
		const thread = app.querySelector( '[data-region="thread"]' );
		thread.scrollTop = thread.scrollHeight;
	}

	function renderTicketParts() {
		const region = ( name, html ) => {
			const el = app.querySelector( `[data-region="${ name }"]` );
			if ( el ) {
				el.innerHTML = html;
			}
		};
		region( 'head', headHtml() );
		region( 'toolbar', toolbarHtml() );
		region( 'thread', threadHtml() );
		region( 'details', detailsHtml() );
		doAction( 'communitydesk.ticketRendered', S.ticket, app );
	}

	function headHtml() {
		const t = S.ticket.ticket;
		return `<button type="button" class="cdesk-icon-btn" data-act="back" aria-label="${ esc( __( 'Back to tickets', 'communitydesk' ) ) }">${ icon( 'back', 20 ) }</button>
			<h2 class="cdesk-subject" data-subject>${ esc( t.subject ) }</h2>
			<button type="button" class="cdesk-icon-btn" data-act="edit-subject" aria-label="${ esc( __( 'Edit subject', 'communitydesk' ) ) }">${ icon( 'pencil', 18 ) }</button>
			${ 'inbox' !== t.folder ? `<span class="cdesk-badge cdesk-folder-badge">${ esc( { archive: __( 'Archived', 'communitydesk' ), spam: __( 'Spam', 'communitydesk' ), trash: __( 'In trash', 'communitydesk' ) }[ t.folder ] ) }</span>` : '' }`;
	}

	function toolbarHtml() {
		const t = S.ticket.ticket;
		const idx = S.ids.indexOf( t.id );
		const tool = ( act, ic, label, extra ) => `<button type="button" class="cdesk-tool" data-act="${ act }" ${ extra || '' } title="${ esc( label ) }" aria-label="${ esc( label ) }">${ icon( ic, 20 ) }</button>`;
		return `<div class="cdesk-tools">
				${ tool( 'canned', 'bolt', __( 'Insert canned reply', 'communitydesk' ) ) }
				<span class="cdesk-tool-sep"></span>
				${ 'inbox' !== t.folder ? tool( 'folder', 'restore', __( 'Move to inbox', 'communitydesk' ), 'data-folder="inbox"' ) : '' }
				${ 'archive' !== t.folder ? tool( 'folder', 'archive', __( 'Archive', 'communitydesk' ), 'data-folder="archive"' ) : '' }
				${ 'spam' !== t.folder ? tool( 'folder', 'alert', __( 'Mark as spam', 'communitydesk' ), 'data-folder="spam"' ) : '' }
				${ 'trash' !== t.folder ? tool( 'folder', 'trash', __( 'Move to trash', 'communitydesk' ), 'data-folder="trash"' ) : tool( 'delete-ticket', 'trash', __( 'Delete forever', 'communitydesk' ) ) }
			</div>
			<div class="cdesk-tools">
				<button type="button" class="cdesk-tool" data-act="step" data-step="-1" ${ idx <= 0 ? 'disabled' : '' } aria-label="${ esc( __( 'Previous ticket', 'communitydesk' ) ) }">${ icon( 'left', 20 ) }</button>
				<button type="button" class="cdesk-tool" data-act="step" data-step="1" ${ idx < 0 || idx >= S.ids.length - 1 ? 'disabled' : '' } aria-label="${ esc( __( 'Next ticket', 'communitydesk' ) ) }">${ icon( 'right', 20 ) }</button>
			</div>`;
	}

	function attachmentsHtml( files ) {
		if ( ! files || ! files.length ) {
			return '';
		}
		return `<div class="cdesk-files">${ files.map( ( f ) => `<a class="cdesk-file" href="${ esc( f.url ) }" target="_blank" rel="noopener">${ icon( 'clip', 14 ) }<span>${ esc( f.name ) }</span><small>${ esc( fileSize( f.size ) ) }</small></a>` ).join( '' ) }</div>`;
	}

	/**
	 * Label for messages and history entries written by an AI agent over MCP.
	 *
	 * @param {Object} m Message.
	 * @return {string} HTML.
	 */
	function aiPill( m ) {
		return m.ai_client ? `<span class="cdesk-pill cdesk-pill-ai" title="${ esc( sprintf( __( 'Written by %1$s, the AI agent of %2$s, through MCP', 'communitydesk' ), m.ai_client, m.author_name ) ) }">${ icon( 'bolt', 12 ) }${ esc( __( 'AI agent', 'communitydesk' ) ) } · ${ esc( m.ai_client ) }</span> ` : '';
	}

	function messageHtml( m ) {
		if ( 'event' === m.type ) {
			return `<div class="cdesk-event"><span>${ m.author_name ? `<b>${ esc( m.author_name ) }</b> ` : '' }${ aiPill( m ) }${ withoutData( m.body ) }</span><time>${ esc( fullDate( m.created_at ) ) }</time></div>`;
		}
		const labels = {
			auto: __( 'Automated message', 'communitydesk' ),
		};
		const held = 'held' === m.type;
		const name = labels[ m.type ] || m.author_name || m.author_email;
		const tag = 'note' === m.type ? `<span class="cdesk-pill cdesk-pill-note">${ icon( 'lock', 12 ) }${ esc( __( 'Private note', 'communitydesk' ) ) }</span>` : ( 'agent' === m.type ? `<span class="cdesk-pill">${ esc( __( 'Reply', 'communitydesk' ) ) }</span>` : '' );
		return `<article class="cdesk-msg cdesk-msg-${ esc( m.type ) }">
			<header><b>${ esc( name ) }</b>${ tag }${ m.via_email ? `<span class="cdesk-pill" title="${ esc( m.author_email ) }">${ icon( 'mail', 12 ) }${ esc( held ? __( 'Waits for approval', 'communitydesk' ) : __( 'By email', 'communitydesk' ) ) }</span>` : '' }${ aiPill( m ) }<time title="${ esc( fullDate( m.created_at ) ) }">${ esc( relTime( m.created_at ) ) }</time></header>
			<div class="cdesk-msg-body">${ withoutData( m.body ) }</div>
			${ m.quoted ? `<details class="cdesk-quoted"><summary>${ esc( __( 'Show quoted text', 'communitydesk' ) ) }</summary><pre>${ esc( m.quoted ) }</pre></details>` : '' }
			${ attachmentsHtml( m.attachments ) }
			${ held ? `<div class="cdesk-held">
				<p>${ esc( sprintf( __( 'This email came from %s. We could not confirm that it belongs to this ticket, the sender may be fake. Customers do not see it.', 'communitydesk' ), m.author_email ) ) }</p>
				<button type="button" class="cdesk-btn cdesk-btn-primary" data-act="approve-email" data-id="${ m.id }">${ esc( __( 'Add to ticket', 'communitydesk' ) ) }</button>
				<button type="button" class="cdesk-btn cdesk-btn-danger-ghost" data-act="discard-email" data-id="${ m.id }">${ esc( __( 'Delete', 'communitydesk' ) ) }</button>
			</div>` : '' }
		</article>`;
	}

	/**
	 * Stored HTML without data attributes. WordPress allows them in messages, and the app
	 * uses them for its buttons, so a message could hold a button that acts for the reader.
	 *
	 * @param {string} html HTML cleaned by the server.
	 * @return {string} HTML.
	 */
	function withoutData( html ) {
		const doc = new DOMParser().parseFromString( html || '', 'text/html' );
		doc.body.querySelectorAll( '*' ).forEach( ( el ) => Array.from( el.attributes ).forEach( ( a ) => a.name.startsWith( 'data-' ) && el.removeAttribute( a.name ) ) );
		return doc.body.innerHTML;
	}

	function threadHtml() {
		return S.ticket.messages.map( messageHtml ).join( '' );
	}

	function composerHtml( t ) {
		return `<div class="cdesk-composer${ S.composer.private ? ' is-private' : '' }" data-region="composer" data-drop-label="${ esc( __( 'Drop files to attach them', 'communitydesk' ) ) }">
			${ editorHtml( 'reply', '', S.boot.canned.length ? __( 'Enter message, or type # for canned replies', 'communitydesk' ) : __( 'Enter message', 'communitydesk' ) ) }
			<div class="cdesk-composer-files" data-region="files"></div>
			<div class="cdesk-composer-foot">
				<div class="cdesk-composer-tools">
					<label class="cdesk-toggle"><input type="checkbox" data-input="private" ${ S.composer.private ? 'checked' : '' }><span></span>${ esc( __( 'Private', 'communitydesk' ) ) }</label>
					<span class="cdesk-tool-sep"></span>
					<button type="button" class="cdesk-tool" data-act="canned" title="${ esc( __( 'Insert canned reply', 'communitydesk' ) ) }">${ icon( 'hash', 18 ) }</button>
					<button type="button" class="cdesk-tool" data-act="attach" title="${ esc( __( 'Attach files', 'communitydesk' ) ) }">${ icon( 'clip', 18 ) }</button>
				</div>
				<div class="cdesk-composer-submit">
					<label class="cdesk-muted" for="cdesk-reply-status">${ esc( __( 'Ticket status', 'communitydesk' ) ) }</label>
					<select id="cdesk-reply-status" data-input="reply-status">${ options( S.boot.statuses, 'open' === t.status ? 'pending' : t.status ) }</select>
					<button type="button" class="cdesk-btn cdesk-btn-primary" data-act="submit-reply" title="${ esc( __( 'Cmd or Ctrl and Enter', 'communitydesk' ) ) }">${ esc( __( 'Submit', 'communitydesk' ) ) }</button>
				</div>
			</div>
		</div>`;
	}

	function renderComposerFiles() {
		const el = app.querySelector( '[data-region="files"]' );
		el.innerHTML = S.composer.files.map( ( f, i ) => `<span class="cdesk-file">${ icon( 'clip', 14 ) }<span>${ esc( f.name ) }</span><small>${ esc( fileSize( f.size ) ) }</small><button type="button" class="cdesk-chip-x" data-act="remove-file" data-index="${ i }" aria-label="${ esc( __( 'Remove', 'communitydesk' ) ) }">${ icon( 'x', 12 ) }</button></span>` ).join( '' );
	}

	async function submitReply() {
		const body = editorValue( app, 'reply' );
		if ( ! body && ! S.composer.files.length ) {
			toast( __( 'Write a message first.', 'communitydesk' ), true );
			return;
		}
		const btn = app.querySelector( '[data-act="submit-reply"]' );
		btn.disabled = true;
		const form = new FormData();
		form.append( 'type', S.composer.private ? 'note' : 'agent' );
		form.append( 'body', body );
		form.append( 'status', app.querySelector( '[data-input="reply-status"]' ).value );
		S.composer.files.forEach( ( f ) => form.append( 'attachments[]', f ) );
		await run( async () => {
			S.ticket = await api( '/tickets/' + S.ticket.ticket.id + '/messages', { method: 'POST', form } );
			app.querySelector( '[data-editor="reply"] .cdesk-editor-area' ).innerHTML = '';
			S.composer.files = [];
			renderComposerFiles();
			renderTicketParts();
			const thread = app.querySelector( '[data-region="thread"]' );
			thread.scrollTop = thread.scrollHeight;
			toast( S.composer.private ? __( 'Note added.', 'communitydesk' ) : __( 'Reply sent.', 'communitydesk' ) );
		} );
		btn.disabled = false;
	}

	// Placeholders of canned replies: a description and the value in the open ticket.
	const CANNED_PLACEHOLDERS = {
		'{requester_name}': [ __( 'Requester name', 'communitydesk' ), ( t ) => t.requester.name ],
		'{requester_email}': [ __( 'Requester email', 'communitydesk' ), ( t ) => t.requester.email ],
		'{ticket_id}': [ __( 'Ticket ID', 'communitydesk' ), ( t ) => t.key ],
		'{ticket_subject}': [ __( 'Ticket subject', 'communitydesk' ), ( t ) => t.subject ],
		'{agent_name}': [ __( 'Name of the person who inserts the reply, as customers see it', 'communitydesk' ), () => S.boot.me.public_name ],
	};

	function fillPlaceholders( html ) {
		return html.replace( /\{[a-z_]+\}/g, ( k ) => ( CANNED_PLACEHOLDERS[ k ] ? esc( CANNED_PLACEHOLDERS[ k ][ 1 ]( S.ticket.ticket ) ) : k ) );
	}

	function placeholdersHtml( list ) {
		return `<div class="cdesk-field"><span>${ esc( __( 'Placeholders. Click one to insert it.', 'communitydesk' ) ) }</span>
			<div class="cdesk-placeholders">${ list.map( ( [ k, d ] ) => `<button type="button" class="cdesk-ph" data-act="insert-ph" data-ph="${ esc( k ) }" title="${ esc( d ) }">${ esc( k ) }</button>` ).join( '' ) }</div>
		</div>`;
	}

	function cannedMenu( btn ) {
		if ( ! S.boot.canned.length ) {
			toast( __( 'No canned replies yet.', 'communitydesk' ), true );
			return;
		}
		menu( btn, S.boot.canned.map( ( c ) => ( {
			label: c.title,
			icon: 'bolt',
			onClick: () => insertCanned( c ),
		} ) ) );
	}

	/**
	 * Put a canned reply in the reply box.
	 *
	 * @param {Object} c       Canned reply.
	 * @param {Range}  replace Text to replace. The cursor position when not given.
	 */
	function insertCanned( c, replace ) {
		const area = app.querySelector( '[data-editor="reply"] .cdesk-editor-area' );
		area.focus();
		const sel = window.getSelection();
		if ( replace || ! area.contains( sel.anchorNode ) ) {
			const range = replace || document.createRange();
			if ( ! replace ) {
				range.selectNodeContents( area );
				range.collapse( false );
			}
			sel.removeAllRanges();
			sel.addRange( range );
		}
		document.execCommand( 'insertHTML', false, withoutData( fillPlaceholders( c.body ) ) );
	}

	/* Typing # in the reply box lists the canned replies, more letters filter them.
	   The user search of a new ticket uses the same list and keys. */

	const hash = { pop: null, dismissed: false };
	const hashOpen = () => hash.pop && hash.pop === openPopover;

	function hashMenu() {
		if ( hashOpen() ) {
			closeMenu();
		}
		// The # must start a word and end at the cursor, so links and "C#" are left alone.
		const sel = window.getSelection();
		const node = sel.anchorNode;
		const match = sel.isCollapsed && node && 3 === node.nodeType && node.data.slice( 0, sel.anchorOffset ).match( /(?:^|\s)#(\S*)$/ );
		if ( ! match ) {
			hash.dismissed = false;
			return;
		}
		const found = S.boot.canned.filter( ( c ) => c.title.toLowerCase().includes( match[ 1 ].toLowerCase() ) );
		if ( hash.dismissed || ! found.length ) {
			return;
		}
		const range = document.createRange();
		range.setStart( node, sel.anchorOffset - match[ 1 ].length - 1 );
		range.setEnd( node, sel.anchorOffset );
		menu( { getBoundingClientRect: () => range.getBoundingClientRect(), contains: () => false }, found.map( ( c ) => ( {
			label: c.title,
			icon: 'bolt',
			onClick: () => insertCanned( c, range ),
		} ) ) );
		hash.pop = openPopover;
		hash.pop.querySelector( 'button' ).classList.add( 'is-active' );
	}

	function hashKeys( e ) {
		if ( ! hashOpen() || e.isComposing ) {
			return;
		}
		const items = Array.from( hash.pop.querySelectorAll( 'button' ) );
		const at = items.findIndex( ( el ) => el.classList.contains( 'is-active' ) );
		if ( 'ArrowDown' === e.key || 'ArrowUp' === e.key ) {
			e.preventDefault();
			const next = items[ ( at + ( 'ArrowDown' === e.key ? 1 : items.length - 1 ) ) % items.length ];
			items[ at ].classList.remove( 'is-active' );
			next.classList.add( 'is-active' );
			next.scrollIntoView( { block: 'nearest' } );
		} else if ( ( 'Enter' === e.key || 'Tab' === e.key ) && ! e.ctrlKey && ! e.metaKey && ! e.shiftKey ) {
			e.preventDefault();
			items[ at ].click();
		} else if ( 'Escape' === e.key ) {
			hash.dismissed = true;
			closeMenu();
		} else if ( [ 'Enter', 'Tab', 'ArrowLeft', 'ArrowRight', 'Home', 'End' ].includes( e.key ) ) {
			closeMenu();
		}
	}

	/* Details sidebar */

	function section( key, title, body, action ) {
		const closed = S.collapsed[ key ];
		return `<section class="cdesk-section${ closed ? ' is-closed' : '' }">
			<div class="cdesk-section-head"><button type="button" class="cdesk-section-toggle" data-act="toggle-section" data-key="${ key }"><h3>${ esc( title ) }</h3>${ icon( closed ? 'right' : 'down', 18 ) }</button>${ action || '' }</div>
			${ closed ? '' : `<div class="cdesk-section-body">${ body }</div>` }
		</section>`;
	}

	function detailsHtml() {
		const { ticket: t, requester_tickets: others, similar } = S.ticket;
		const fields = S.boot.custom_fields;
		const team = teamById( t.team_id );
		const followers = t.followers.map( agentById ).filter( Boolean );
		const following = t.followers.includes( S.boot.me.id );
		const rating = { good: __( 'Good', 'communitydesk' ), bad: __( 'Bad', 'communitydesk' ) }[ t.rating ] || __( 'Not rated', 'communitydesk' );

		const info = `<dl class="cdesk-info">
			<div><dt>${ esc( __( 'Ticket ID', 'communitydesk' ) ) }</dt><dd>${ esc( t.key ) } <button type="button" class="cdesk-icon-btn cdesk-icon-btn-sm" data-act="copy" data-copy="${ esc( t.portal_url ) }" title="${ esc( __( 'Copy customer link', 'communitydesk' ) ) }">${ icon( 'link', 15 ) }</button></dd></div>
			<div><dt>${ esc( __( 'Created', 'communitydesk' ) ) }</dt><dd title="${ esc( fullDate( t.created_at ) ) }">${ esc( shortDate( t.created_at ) ) }</dd></div>
			<div><dt>${ esc( __( 'Last message', 'communitydesk' ) ) }</dt><dd title="${ esc( fullDate( t.last_message_at ) ) }">${ esc( shortDate( t.last_message_at ) ) }</dd></div>
			<div><dt>${ esc( __( 'Status', 'communitydesk' ) ) }</dt><dd><select class="cdesk-select-sm" data-input="field" data-field="status">${ options( S.boot.statuses, t.status ) }</select></dd></div>
			<div><dt>${ esc( __( 'Rating', 'communitydesk' ) ) }</dt><dd>${ t.rating ? `<span class="cdesk-rating cdesk-rating-${ esc( t.rating ) }">${ icon( 'thumb', 14 ) }${ esc( rating ) }</span>` : esc( rating ) }</dd></div>
			<div><dt>${ esc( __( 'Priority', 'communitydesk' ) ) }</dt><dd><select class="cdesk-select-sm" data-input="field" data-field="priority">${ options( S.boot.priorities, t.priority ) }</select></dd></div>
			<div><dt>${ esc( __( 'Language', 'communitydesk' ) ) }</dt><dd><input type="text" class="cdesk-inline-input" data-input="field" data-field="language" value="${ esc( t.language ) }"></dd></div>
		</dl>`;

		const tags = `<div class="cdesk-tags">${ t.tags.map( ( tag ) => `<span class="cdesk-tag">${ esc( tag ) }<button type="button" class="cdesk-chip-x" data-act="remove-tag" data-tag="${ esc( tag ) }" aria-label="${ esc( __( 'Remove tag', 'communitydesk' ) ) }">${ icon( 'x', 12 ) }</button></span>` ).join( '' ) }</div>
			<button type="button" class="cdesk-link" data-act="add-tag">${ icon( 'plus', 15 ) }${ esc( __( 'Add tag', 'communitydesk' ) ) }</button>`;

		const custom = fields.length
			? fields.map( ( f ) => {
				const value = t.custom_fields[ f.key ] || '';
				let control;
				if ( 'select' === f.type ) {
					control = `<select class="cdesk-select-sm" data-input="custom" data-key="${ esc( f.key ) }"><option value="">${ esc( __( 'Choose', 'communitydesk' ) ) }</option>${ f.options.map( ( o ) => `<option${ o === value ? ' selected' : '' }>${ esc( o ) }</option>` ).join( '' ) }</select>`;
				} else if ( 'textarea' === f.type ) {
					control = `<textarea class="cdesk-inline-input" rows="2" data-input="custom" data-key="${ esc( f.key ) }">${ esc( value ) }</textarea>`;
				} else {
					control = `<input type="${ 'url' === f.type ? 'url' : 'text' }" class="cdesk-inline-input" data-input="custom" data-key="${ esc( f.key ) }" value="${ esc( value ) }">`;
				}
				return `<label class="cdesk-custom">${ esc( f.label ) }${ control }</label>`;
			} ).join( '' )
			: `<div class="cdesk-empty-small"><b>${ esc( __( 'No custom fields yet', 'communitydesk' ) ) }</b><p>${ esc( __( 'Create your first custom field to add more useful details to your tickets.', 'communitydesk' ) ) }</p>${ S.boot.is_admin ? `<a href="#/fields" class="cdesk-link">${ esc( __( 'Create custom field', 'communitydesk' ) ) }</a>` : '' }</div>`;

		const responsibility = `
			<div class="cdesk-sub"><div class="cdesk-sub-head"><b>${ esc( __( 'Team', 'communitydesk' ) ) }</b><button type="button" class="cdesk-link" data-act="change-team">${ esc( __( 'Change', 'communitydesk' ) ) }</button></div>
				${ team ? `<div class="cdesk-person">${ avatar( { initials: team.name.split( /\s+/ ).slice( 0, 2 ).map( ( w ) => w[ 0 ] ).join( '' ).toUpperCase(), color: '#ca8a04' }, 'square' ) }<div><div class="cdesk-person-name">${ esc( team.name ) }</div><div class="cdesk-person-mail">${ esc( team.email ) }</div></div></div>` : `<p class="cdesk-muted">${ esc( __( 'No team assigned to this ticket.', 'communitydesk' ) ) }</p>` }
			</div>
			<div class="cdesk-sub"><div class="cdesk-sub-head"><b>${ esc( __( 'Agent', 'communitydesk' ) ) }</b><span>${ t.agent && t.agent.id === S.boot.me.id ? '' : `<button type="button" class="cdesk-link" data-act="assign-me">${ esc( __( 'Assign me', 'communitydesk' ) ) }</button>` }<button type="button" class="cdesk-link" data-act="assign">${ esc( __( 'Assign', 'communitydesk' ) ) }</button></span></div>
				${ t.agent ? `<div class="cdesk-person">${ avatar( t.agent ) }<div><div class="cdesk-person-name">${ esc( t.agent.name ) }</div><div class="cdesk-person-mail">${ esc( t.agent.email ) }</div></div></div>` : `<p class="cdesk-muted">${ esc( __( 'No agent assigned to this ticket.', 'communitydesk' ) ) }</p>` }
			</div>
			<div class="cdesk-sub"><div class="cdesk-sub-head"><b>${ esc( sprintf( __( 'Followers (%d)', 'communitydesk' ), followers.length ) ) }</b><span><button type="button" class="cdesk-link" data-act="follow">${ esc( following ? __( 'Unfollow', 'communitydesk' ) : __( 'Follow', 'communitydesk' ) ) }</button><button type="button" class="cdesk-link" data-act="edit-followers">${ esc( __( 'Edit', 'communitydesk' ) ) }</button></span></div>
				${ followers.length ? `<div class="cdesk-stack">${ followers.map( ( f ) => `<div class="cdesk-person">${ avatar( f, 'sm' ) }<div class="cdesk-person-name">${ esc( f.name ) }</div></div>` ).join( '' ) }</div>` : `<p class="cdesk-muted">${ esc( __( 'No followers assigned to this ticket.', 'communitydesk' ) ) }</p>` }
			</div>`;

		const requester = `<div class="cdesk-sub-head"><b>${ esc( __( 'Details', 'communitydesk' ) ) }</b><button type="button" class="cdesk-link" data-act="change-requester">${ esc( __( 'Change', 'communitydesk' ) ) }</button></div>
			<div class="cdesk-person">${ avatar( t.requester, 'lg' ) }<div><div class="cdesk-person-name">${ esc( t.requester.name || __( 'No name', 'communitydesk' ) ) }</div><div class="cdesk-person-mail">${ esc( t.requester.email ) } <button type="button" class="cdesk-icon-btn cdesk-icon-btn-sm" data-act="copy" data-copy="${ esc( t.requester.email ) }" title="${ esc( __( 'Copy email', 'communitydesk' ) ) }">${ icon( 'copy', 14 ) }</button></div></div></div>
			${ t.cc.length ? `<div class="cdesk-cc"><span class="cdesk-muted cdesk-small">${ esc( __( 'CC', 'communitydesk' ) ) }</span>${ t.cc.map( ( e ) => `<span class="cdesk-tag">${ esc( e ) }<button type="button" class="cdesk-chip-x" data-act="remove-cc" data-email="${ esc( e ) }" aria-label="${ esc( __( 'Remove', 'communitydesk' ) ) }">${ icon( 'x', 12 ) }</button></span>` ).join( '' ) }</div>` : '' }
			<button type="button" class="cdesk-link cdesk-add-people" data-act="add-cc">${ icon( 'plus', 15 ) }${ esc( __( 'Add more people', 'communitydesk' ) ) }</button>`;

		const ticketLink = ( o ) => `<li>${ statusBadge( o.status ) }<a href="#/ticket/${ o.id }">${ esc( o.subject ) }</a>${ 'archive' === o.folder ? `<span class="cdesk-muted cdesk-small">${ esc( __( 'Archived', 'communitydesk' ) ) }</span>` : '' }</li>`;
		const history = `<div class="cdesk-sub-head"><b>${ esc( __( 'Recent tickets', 'communitydesk' ) ) }</b>${ others.length ? `<button type="button" class="cdesk-link" data-act="merge">${ esc( __( 'Merge', 'communitydesk' ) ) }</button>` : '' }</div>
			${ others.length ? `<ul class="cdesk-links">${ others.map( ticketLink ).join( '' ) }</ul>` : `<p class="cdesk-muted">${ esc( __( 'No other tickets from this requester.', 'communitydesk' ) ) }</p>` }`;

		const similarHtml = similar.length ? `<ul class="cdesk-links">${ similar.map( ticketLink ).join( '' ) }</ul>` : `<p class="cdesk-muted">${ esc( __( 'No similar tickets found.', 'communitydesk' ) ) }</p>`;

		const sections = applyFilters( 'communitydesk.ticketSections', [
			{ key: 'info', title: __( 'Ticket info', 'communitydesk' ), html: info },
			{ key: 'tags', title: __( 'Tags', 'communitydesk' ), html: tags },
			{ key: 'custom', title: __( 'Custom fields', 'communitydesk' ), html: custom },
			{ key: 'resp', title: __( 'Responsibility', 'communitydesk' ), html: responsibility },
			{ key: 'requester', title: __( 'Requester', 'communitydesk' ), html: requester },
			{ key: 'history', title: __( "Requester's tickets", 'communitydesk' ), html: history },
			{ key: 'similar', title: __( 'Similar tickets', 'communitydesk' ), html: similarHtml },
		], S.ticket );
		return sections.map( ( s ) => section( s.key, s.title, s.html ) ).join( '' );
	}

	function editSubject() {
		const t = S.ticket.ticket;
		modal( __( 'Edit subject', 'communitydesk' ), `<label class="cdesk-field">${ esc( __( 'Subject', 'communitydesk' ) ) }<input type="text" name="subject" required value="${ esc( t.subject ) }"></label>`, {
			onSubmit: ( form ) => updateTicket( { subject: form.elements.subject.value } ),
		} );
	}

	function addTag() {
		modal( __( 'Add tag', 'communitydesk' ), `<label class="cdesk-field">${ esc( __( 'Tag', 'communitydesk' ) ) }<input type="text" name="tag" required maxlength="40"></label>`, {
			submitLabel: __( 'Add', 'communitydesk' ),
			onSubmit: ( form ) => updateTicket( { tags: [ ...S.ticket.ticket.tags, form.elements.tag.value.trim() ] } ),
		} );
	}

	function changeRequester() {
		const t = S.ticket.ticket;
		modal( __( 'Change requester', 'communitydesk' ), `<label class="cdesk-field">${ esc( __( 'Name', 'communitydesk' ) ) }<input type="text" name="name" value="${ esc( t.requester.name ) }"></label>
			<label class="cdesk-field">${ esc( __( 'Email', 'communitydesk' ) ) }<input type="email" name="email" required value="${ esc( t.requester.email ) }"></label>`, {
			onSubmit: ( form ) => updateTicket( { requester_name: form.elements.name.value, requester_email: form.elements.email.value } ),
		} );
	}

	function addCc() {
		modal( __( 'Add more people', 'communitydesk' ), `<p class="cdesk-muted">${ esc( __( 'People added here get a copy of every reply.', 'communitydesk' ) ) }</p><label class="cdesk-field">${ esc( __( 'Email', 'communitydesk' ) ) }<input type="email" name="email" required></label>`, {
			submitLabel: __( 'Add', 'communitydesk' ),
			onSubmit: ( form ) => updateTicket( { cc: [ ...S.ticket.ticket.cc, form.elements.email.value.trim() ] } ),
		} );
	}

	function editFollowers() {
		const t = S.ticket.ticket;
		modal( __( 'Followers', 'communitydesk' ), `<p class="cdesk-muted">${ esc( __( 'Followers get an email when the requester replies or a note is added.', 'communitydesk' ) ) }</p>
			<div class="cdesk-checklist">${ S.boot.agents.map( ( a ) => `<label class="cdesk-check"><input type="checkbox" name="f" value="${ a.id }" ${ t.followers.includes( a.id ) ? 'checked' : '' }>${ avatar( a, 'sm' ) } ${ esc( a.name ) }</label>` ).join( '' ) }</div>`, {
			onSubmit: ( form ) => updateTicket( { followers: Array.from( form.querySelectorAll( '[name=f]:checked' ) ).map( ( i ) => Number( i.value ) ) } ),
		} );
	}

	function mergeTicket() {
		const others = S.ticket.requester_tickets;
		modal( __( 'Merge tickets', 'communitydesk' ), `<p>${ esc( __( 'Pick the ticket to keep. All messages of this ticket move into it, and this ticket goes to the trash.', 'communitydesk' ) ) }</p>
			<div class="cdesk-checklist">${ others.map( ( o, i ) => `<label class="cdesk-check"><input type="radio" name="target" value="${ o.id }" ${ 0 === i ? 'checked' : '' }> ${ statusBadge( o.status ) } ${ esc( o.subject ) } <span class="cdesk-muted">${ esc( o.key ) }</span></label>` ).join( '' ) }</div>`, {
			submitLabel: __( 'Merge', 'communitydesk' ),
			onSubmit: async ( form ) => {
				const target = form.querySelector( '[name=target]:checked' ).value;
				const res = await api( '/tickets/' + S.ticket.ticket.id + '/merge', { method: 'POST', data: { target: Number( target ) } } );
				toast( __( 'Tickets merged.', 'communitydesk' ) );
				go( '#/ticket/' + res.id );
			},
		} );
	}

	/* ------------------------------------------------------------------ */
	/* Team                                                               */
	/* ------------------------------------------------------------------ */

	/**
	 * Help desk roles with what each one allows.
	 *
	 * @return {Object} Roles keyed by id.
	 */
	function roles() {
		return {
			agent: {
				label: __( 'Agent', 'communitydesk' ),
				description: __( 'Works on tickets. Replies, adds notes, assigns and solves tickets.', 'communitydesk' ),
			},
			admin: {
				label: __( 'Admin', 'communitydesk' ),
				description: __( 'Everything an agent does, plus the team, email templates, canned replies, custom fields and settings. Their WordPress role does not change.', 'communitydesk' ),
			},
		};
	}

	function showTeam() {
		const roleInfo = roles();
		const members = S.boot.agents.map( ( a ) => `<tr>
			<td><div class="cdesk-person">${ avatar( a ) }<div><div class="cdesk-person-name">${ esc( a.name ) }${ a.id === S.boot.me.id ? ` <span class="cdesk-muted">${ esc( __( '(you)', 'communitydesk' ) ) }</span>` : '' }</div><div class="cdesk-person-mail">${ esc( a.email ) }</div></div></div></td>
			<td>${ a.id === S.boot.me.id
				? `<span class="cdesk-role-text" title="${ esc( __( 'You cannot change your own role', 'communitydesk' ) ) }">${ esc( roleInfo[ a.role ].label ) }</span>`
				: `<button type="button" class="cdesk-role-btn" data-act="member-role" data-id="${ a.id }" aria-label="${ esc( sprintf( __( 'Role: %s. Change role', 'communitydesk' ), roleInfo[ a.role ].label ) ) }">${ esc( roleInfo[ a.role ].label ) }${ icon( 'down', 14 ) }</button>` }</td>
			<td>${ memberTeamsCell( a ) }</td>
			<td><label class="cdesk-toggle" title="${ esc( __( 'Assign new tickets to this member automatically', 'communitydesk' ) ) }"><input type="checkbox" data-input="member-auto" data-id="${ a.id }" ${ a.auto_assign ? 'checked' : '' }><span></span></label></td>
			<td>${ mcpCell( a ) }</td>
			<td class="cdesk-col-menu">${ a.id === S.boot.me.id ? '' : `<button type="button" class="cdesk-icon-btn" data-act="remove-member" data-id="${ a.id }" title="${ esc( __( 'Remove from help desk', 'communitydesk' ) ) }">${ icon( 'trash', 16 ) }</button>` }</td>
		</tr>` ).join( '' );

		const teams = S.boot.teams.map( ( t ) => `<tr>
			<td><b>${ esc( t.name ) }</b></td>
			<td>${ esc( t.email ) }</td>
			<td>${ esc( sprintf( _n( '%d member', '%d members', t.members.length, 'communitydesk' ), t.members.length ) ) }</td>
			<td class="cdesk-col-menu"><button type="button" class="cdesk-icon-btn" data-act="edit-team" data-id="${ esc( t.id ) }" title="${ esc( __( 'Edit team', 'communitydesk' ) ) }">${ icon( 'pencil', 16 ) }</button><button type="button" class="cdesk-icon-btn" data-act="delete-team" data-id="${ esc( t.id ) }" title="${ esc( __( 'Delete team', 'communitydesk' ) ) }">${ icon( 'trash', 16 ) }</button></td>
		</tr>` ).join( '' );

		shell( `<div class="cdesk-page">
			<div class="cdesk-page-head"><div><h1>${ esc( __( 'Team members', 'communitydesk' ) ) }</h1><p class="cdesk-muted">${ esc( __( 'Agents work on tickets. Admins can also manage the team, email templates and settings. New tickets are shared in turn between members with auto assign on.', 'communitydesk' ) ) }</p></div>
				<button type="button" class="cdesk-btn cdesk-btn-primary" data-act="add-member">${ icon( 'plus', 16 ) }${ esc( __( 'Add member', 'communitydesk' ) ) }</button></div>
			<div class="cdesk-card"><table class="cdesk-table cdesk-table-plain"><thead><tr><th>${ esc( __( 'Member', 'communitydesk' ) ) }</th><th>${ esc( __( 'Role', 'communitydesk' ) ) }</th><th>${ esc( __( 'Teams', 'communitydesk' ) ) }</th><th>${ esc( __( 'Auto assign', 'communitydesk' ) ) }</th><th>${ esc( __( 'AI agent', 'communitydesk' ) ) }</th><th></th></tr></thead><tbody>${ members }</tbody></table></div>
			<div class="cdesk-page-head"><div><h1>${ esc( __( 'Teams', 'communitydesk' ) ) }</h1><p class="cdesk-muted">${ esc( __( 'New ticket notifications go to the members of the ticket team.', 'communitydesk' ) ) }</p></div>
				<button type="button" class="cdesk-btn" data-act="edit-team" data-id="">${ icon( 'plus', 16 ) }${ esc( __( 'Add team', 'communitydesk' ) ) }</button></div>
			<div class="cdesk-card">${ S.boot.teams.length ? `<table class="cdesk-table cdesk-table-plain"><thead><tr><th>${ esc( __( 'Name', 'communitydesk' ) ) }</th><th>${ esc( __( 'Email', 'communitydesk' ) ) }</th><th>${ esc( __( 'Members', 'communitydesk' ) ) }</th><th></th></tr></thead><tbody>${ teams }</tbody></table>` : `<div class="cdesk-empty">${ esc( __( 'No teams yet.', 'communitydesk' ) ) }</div>` }</div>
		</div>` );
	}

	/**
	 * AI agent connection of a member on the Team screen.
	 *
	 * @param {Object} a Member.
	 * @return {string} HTML.
	 */
	function mcpCell( a ) {
		const mine = a.id === S.boot.me.id;
		if ( ! a.mcp ) {
			return `<div class="cdesk-status"><span class="cdesk-status-dot"></span><span class="cdesk-muted">${ esc( __( 'Not connected', 'communitydesk' ) ) }</span>${ mine ? `<button type="button" class="cdesk-link" data-act="mcp-setup">${ esc( __( 'Connect', 'communitydesk' ) ) }</button>` : '' }</div>`;
		}
		const used = a.mcp.last_used ? sprintf( __( 'Used %s', 'communitydesk' ), relTime( a.mcp.last_used ) ) : __( 'Waiting for first use', 'communitydesk' );
		return `<div class="cdesk-status">
			<span class="cdesk-status-dot is-on"></span>
			<div class="cdesk-status-text"><div>${ esc( a.mcp.client || __( 'Connected', 'communitydesk' ) ) }</div><div class="cdesk-muted cdesk-small" title="${ esc( sprintf( __( 'Connected %s', 'communitydesk' ), fullDate( a.mcp.created ) ) ) }">${ esc( used ) }</div></div>
			<button type="button" class="cdesk-icon-btn cdesk-icon-btn-sm" data-act="revoke-mcp" data-id="${ a.id }" aria-label="${ esc( __( 'Revoke AI agent connection', 'communitydesk' ) ) }">${ icon( 'x', 15 ) }</button>
		</div>`;
	}

	/**
	 * Teams of a member, with a menu to change them.
	 *
	 * @param {Object} a Member.
	 * @return {string} HTML.
	 */
	function memberTeamsCell( a ) {
		const names = S.boot.teams.filter( ( t ) => a.teams.includes( t.id ) ).map( ( t ) => `<span class="cdesk-tag">${ esc( t.name ) }</span>` ).join( '' );
		return `<div class="cdesk-member-teams">${ names || `<span class="cdesk-muted">${ esc( __( 'No team', 'communitydesk' ) ) }</span>` }${ S.boot.teams.length ? `<button type="button" class="cdesk-icon-btn cdesk-icon-btn-sm" data-act="member-teams" data-id="${ a.id }" aria-label="${ esc( __( 'Change teams', 'communitydesk' ) ) }">${ icon( 'pencil', 14 ) }</button>` : '' }</div>`;
	}

	/**
	 * Store a member's new connection state and redraw the Team screen when it is open.
	 *
	 * @param {Object|null} connection Connection summary.
	 */
	function setMyMcp( connection ) {
		S.boot.me.mcp = connection;
		const me = S.boot.agents.find( ( a ) => a.id === S.boot.me.id );
		if ( me ) {
			me.mcp = connection;
		}
		if ( 'team' === S.route.name ) {
			showTeam();
		}
	}

	/**
	 * Connect an AI agent: create, show once and revoke the member's personal MCP token.
	 */
	async function mcpModal() {
		const info = await api( '/me/mcp' );
		let token = null;
		const intro = `<p class="cdesk-muted">${ esc( __( 'Connect your own AI agent, such as Claude Code, Cursor, Codex or OpenCode, over MCP. It works on tickets as you: it can read, reply to, update, create and merge them. It cannot manage members, teams or settings.', 'communitydesk' ) ) }</p>`;
		const body = () => {
			if ( token ) {
				const claude = `claude mcp add --transport http communitydesk ${ info.url } --header "Authorization: Bearer ${ token }"`;
				const json = JSON.stringify( { mcpServers: { communitydesk: { url: info.url, headers: { Authorization: 'Bearer ' + token } } } }, null, 2 );
				return `<p class="cdesk-notice-warn">${ esc( __( 'Copy your token now. For your security it is not shown again.', 'communitydesk' ) ) }</p>
					${ mcpField( __( 'Server URL', 'communitydesk' ), info.url ) }
					${ mcpField( __( 'Token', 'communitydesk' ), token ) }
					${ mcpField( __( 'Claude Code', 'communitydesk' ), claude ) }
					${ mcpField( __( 'Other clients, JSON config', 'communitydesk' ), json, true ) }`;
			}
			if ( info.connection ) {
				const c = info.connection;
				return intro + `<div class="cdesk-mcp-status">
					<div><span class="cdesk-pill cdesk-pill-ok">${ esc( __( 'Connected', 'communitydesk' ) ) }</span> <b>${ esc( c.client || __( 'Waiting for your AI agent to connect', 'communitydesk' ) ) }</b></div>
					<div class="cdesk-muted cdesk-small">${ esc( sprintf( __( 'Token ending in %1$s, created %2$s. %3$s', 'communitydesk' ), c.hint, shortDate( c.created ), c.last_used ? sprintf( __( 'Last used %s.', 'communitydesk' ), relTime( c.last_used ) ) : __( 'Not used yet.', 'communitydesk' ) ) ) }</div>
					<button type="button" class="cdesk-link cdesk-link-danger" data-mcp-revoke>${ esc( __( 'Revoke connection', 'communitydesk' ) ) }</button>
				</div>
				<p class="cdesk-muted cdesk-small">${ esc( __( 'Lost the token? Create a new one. The old token stops working right away.', 'communitydesk' ) ) }</p>`;
			}
			return intro + `<p class="cdesk-muted cdesk-small">${ esc( __( 'You get a personal token to paste into your AI agent. Revoke it here, or ask an admin to revoke it on the Team screen.', 'communitydesk' ) ) }</p>`;
		};
		const label = () => ( token ? __( 'Done', 'communitydesk' ) : ( info.connection ? __( 'Create new token', 'communitydesk' ) : __( 'Create connection', 'communitydesk' ) ) );
		const form = modal( __( 'AI agent connection', 'communitydesk' ), body(), {
			submitLabel: label(),
			wide: true,
			onSubmit: async () => {
				if ( token ) {
					return true;
				}
				const res = await api( '/me/mcp', { method: 'POST' } );
				token = res.token;
				info.connection = res.connection;
				setMyMcp( res.connection );
				redraw();
				return false;
			},
		} );
		const redraw = () => {
			form.querySelector( '.cdesk-modal-body' ).innerHTML = body();
			form.querySelector( '[type=submit]' ).textContent = label();
		};
		form.addEventListener( 'click', ( e ) => {
			const copy = e.target.closest( '[data-mcp-copy]' );
			if ( copy ) {
				navigator.clipboard.writeText( copy.closest( '.cdesk-mcp-field' ).querySelector( 'code' ).textContent ).then( () => toast( __( 'Copied.', 'communitydesk' ) ) );
			}
			if ( e.target.closest( '[data-mcp-revoke]' ) ) {
				run( async () => {
					const res = await api( '/me/mcp', { method: 'DELETE' } );
					info.connection = res.connection;
					setMyMcp( null );
					redraw();
					toast( __( 'Connection revoked.', 'communitydesk' ) );
				} );
			}
		} );
	}

	/**
	 * Edit the current member's profile: the name customers see and the reply signature.
	 */
	async function profileModal() {
		const me = await api( '/me' );
		const text = me.signature.replace( /<br\s*\/?>/gi, '\n' ).replace( /<\/p>\s*<p>/gi, '\n\n' ).replace( /<[^>]+>/g, '' );
		const tmp = document.createElement( 'textarea' );
		tmp.innerHTML = text;
		modal( __( 'My profile', 'communitydesk' ), `<label class="cdesk-field">${ esc( __( 'Name shown to customers', 'communitydesk' ) ) }<input type="text" name="public_name" maxlength="190" value="${ esc( me.public_name ) }" placeholder="${ esc( S.boot.me.name ) }">
				<small class="cdesk-muted">${ esc( __( 'Used on the support page and in emails to customers, also for your earlier replies. Your team still sees your own name. Leave empty to use your own name.', 'communitydesk' ) ) }</small></label>
			<label class="cdesk-field">${ esc( __( 'Signature', 'communitydesk' ) ) }<textarea name="signature" rows="5" placeholder="${ esc( S.boot.me.public_name ) }">${ esc( tmp.value ) }</textarea>
				<small class="cdesk-muted">${ esc( __( 'Added below your replies to customers. Not added to private notes.', 'communitydesk' ) ) }</small></label>
			<p><a href="${ esc( me.profile_url ) }">${ esc( __( 'Change your own name, email or password in your WordPress profile', 'communitydesk' ) ) }</a></p>`, {
			onSubmit: async ( form ) => {
				const saved = await api( '/me', { method: 'POST', data: { public_name: form.elements.public_name.value, signature: form.elements.signature.value } } );
				S.boot.me.public_name = saved.public_name || S.boot.me.name;
				toast( __( 'Profile saved.', 'communitydesk' ) );
			},
		} );
	}

	function mcpField( label, value, block ) {
		return `<div class="cdesk-mcp-field"><div class="cdesk-mcp-field-head"><b>${ esc( label ) }</b><button type="button" class="cdesk-link" data-mcp-copy>${ icon( 'copy', 14 ) }${ esc( __( 'Copy', 'communitydesk' ) ) }</button></div><code class="${ block ? 'is-block' : '' }">${ esc( value ) }</code></div>`;
	}

	function applyTeamPayload( res ) {
		S.boot.agents = res.agents;
		S.boot.teams = res.teams;
		const me = res.agents.find( ( a ) => a.id === S.boot.me.id );
		if ( me ) {
			S.boot.me = me;
		}
		if ( 'team' === S.route.name ) {
			showTeam();
		}
	}

	function addMember() {
		modal( __( 'Add team member', 'communitydesk' ), `<p class="cdesk-muted">${ esc( __( 'Enter the email of an existing user or a new person. New people get an email to set their password.', 'communitydesk' ) ) }</p>
			<div class="cdesk-grid-2">
				<label class="cdesk-field">${ esc( __( 'Email', 'communitydesk' ) ) }<input type="email" name="email" required></label>
				<label class="cdesk-field">${ esc( __( 'Name', 'communitydesk' ) ) }<input type="text" name="name"></label>
			</div>
			<div class="cdesk-field">${ esc( __( 'Role', 'communitydesk' ) ) }<div class="cdesk-choices">${ Object.entries( roles() ).map( ( [ id, r ] ) => `<label class="cdesk-choice"><input type="radio" name="role" value="${ esc( id ) }" ${ 'agent' === id ? 'checked' : '' }><span><b>${ esc( r.label ) }</b><small>${ esc( r.description ) }</small></span></label>` ).join( '' ) }</div></div>
			<label class="cdesk-toggle"><input type="checkbox" name="auto_assign"><span></span>${ esc( __( 'Auto assign new tickets to this member', 'communitydesk' ) ) }</label>
			${ S.boot.teams.length ? `<div class="cdesk-field">${ esc( __( 'Teams', 'communitydesk' ) ) }<div class="cdesk-checklist">${ S.boot.teams.map( ( t ) => `<label class="cdesk-check"><input type="checkbox" name="teams" value="${ esc( t.id ) }" checked> ${ esc( t.name ) }</label>` ).join( '' ) }</div></div>` : '' }`, {
			submitLabel: __( 'Add member', 'communitydesk' ),
			onSubmit: async ( form ) => {
				const res = await api( '/members', { method: 'POST', data: {
					email: form.elements.email.value,
					name: form.elements.name.value,
					role: form.elements.role.value,
					auto_assign: form.elements.auto_assign.checked,
					teams: Array.from( form.querySelectorAll( '[name=teams]:checked' ) ).map( ( i ) => i.value ),
				} } );
				toast( __( 'Member added.', 'communitydesk' ) );
				applyTeamPayload( res );
			},
		} );
	}

	function editTeam( id ) {
		const team = teamById( id ) || { id: '', name: '', email: '', members: [] };
		modal( id ? __( 'Edit team', 'communitydesk' ) : __( 'Add team', 'communitydesk' ), `<label class="cdesk-field">${ esc( __( 'Name', 'communitydesk' ) ) }<input type="text" name="name" required value="${ esc( team.name ) }"></label>
			<label class="cdesk-field">${ esc( __( 'Email', 'communitydesk' ) ) }<input type="email" name="email" value="${ esc( team.email ) }"></label>
			<div class="cdesk-field">${ esc( __( 'Members', 'communitydesk' ) ) }<div class="cdesk-checklist">${ S.boot.agents.map( ( a ) => `<label class="cdesk-check"><input type="checkbox" name="m" value="${ a.id }" ${ team.members.map( Number ).includes( a.id ) ? 'checked' : '' }>${ avatar( a, 'sm' ) } ${ esc( a.name ) }</label>` ).join( '' ) }</div></div>`, {
			onSubmit: async ( form ) => {
				const next = { id: team.id, name: form.elements.name.value, email: form.elements.email.value, members: Array.from( form.querySelectorAll( '[name=m]:checked' ) ).map( ( i ) => Number( i.value ) ) };
				const teams = id ? S.boot.teams.map( ( t ) => ( t.id === id ? next : t ) ) : [ ...S.boot.teams, next ];
				applyTeamPayload( await api( '/teams', { method: 'POST', data: { teams } } ) );
			},
		} );
	}

	/* ------------------------------------------------------------------ */
	/* Email templates                                                    */
	/* ------------------------------------------------------------------ */

	async function showEmails() {
		shell( `<div class="cdesk-page"><div class="cdesk-empty">${ esc( __( 'Loading', 'communitydesk' ) ) }</div></div>` );
		await run( async () => {
			S.emails = await api( '/emails' );
			S.emailKey = S.emailKey || S.emails[ 0 ].key;
			renderEmails();
		} );
	}

	function renderEmails() {
		const tpl = S.emails.find( ( e ) => e.key === S.emailKey );
		const recipient = { customer: __( 'To requester', 'communitydesk' ), agent: __( 'To team', 'communitydesk' ) };
		shell( `<div class="cdesk-page cdesk-page-wide">
			<div class="cdesk-page-head"><div><h1>${ esc( __( 'Email templates', 'communitydesk' ) ) }</h1><p class="cdesk-muted">${ esc( __( 'Edit the emails the help desk sends. Use placeholders to add ticket details.', 'communitydesk' ) ) }</p></div></div>
			<div class="cdesk-split">
				<nav class="cdesk-split-nav">${ S.emails.map( ( e ) => `<button type="button" class="cdesk-split-item${ e.key === S.emailKey ? ' is-active' : '' }" data-act="pick-email" data-key="${ esc( e.key ) }"><span>${ esc( e.label ) }</span><small class="${ e.enabled ? '' : 'is-off' }">${ esc( e.enabled ? recipient[ e.recipient ] : __( 'Off', 'communitydesk' ) ) }</small></button>` ).join( '' ) }</nav>
				<div class="cdesk-card cdesk-split-main" data-region="email-form">
					<div class="cdesk-page-head"><div><h2>${ esc( tpl.label ) }</h2><p class="cdesk-muted">${ esc( tpl.description ) }</p></div>
						<label class="cdesk-toggle"><input type="checkbox" name="enabled" ${ tpl.enabled ? 'checked' : '' }><span></span>${ esc( __( 'Enabled', 'communitydesk' ) ) }</label></div>
					<label class="cdesk-field">${ esc( __( 'Subject', 'communitydesk' ) ) }<input type="text" name="subject" value="${ esc( tpl.subject ) }"></label>
					<div class="cdesk-field"><div class="cdesk-field-row"><span>${ esc( __( 'Body', 'communitydesk' ) ) }</span><button type="button" class="cdesk-link" data-act="toggle-html">${ esc( __( 'Edit HTML', 'communitydesk' ) ) }</button></div>
						${ editorHtml( 'email', tpl.body, '' ) }
						<textarea class="cdesk-code" name="body_html" rows="12" hidden></textarea>
					</div>
					${ placeholdersHtml( tpl.placeholders.map( ( k ) => [ k, S.boot.placeholders[ k ] ] ) ) }
					<div class="cdesk-actions">
						<button type="button" class="cdesk-btn cdesk-btn-primary" data-act="save-email">${ esc( __( 'Save template', 'communitydesk' ) ) }</button>
						<button type="button" class="cdesk-btn" data-act="preview-email">${ esc( __( 'Preview', 'communitydesk' ) ) }</button>
						<button type="button" class="cdesk-btn" data-act="test-email">${ esc( __( 'Send test to me', 'communitydesk' ) ) }</button>
						<button type="button" class="cdesk-link cdesk-muted" data-act="reset-email">${ esc( __( 'Reset to default', 'communitydesk' ) ) }</button>
					</div>
				</div>
			</div>
		</div>` );
	}

	function emailFormValues() {
		const form = app.querySelector( '[data-region="email-form"]' );
		const html = form.querySelector( '[name=body_html]' );
		return {
			enabled: form.querySelector( '[name=enabled]' ).checked,
			subject: form.querySelector( '[name=subject]' ).value,
			body: html.hidden ? form.querySelector( '[data-editor="email"] .cdesk-editor-area' ).innerHTML : html.value,
		};
	}

	function toggleHtml( btn ) {
		const form = app.querySelector( '[data-region="email-form"]' );
		const editor = form.querySelector( '[data-editor="email"]' );
		const area = editor.querySelector( '.cdesk-editor-area' );
		const code = form.querySelector( '[name=body_html]' );
		if ( code.hidden ) {
			code.value = area.innerHTML;
			code.hidden = false;
			editor.hidden = true;
			btn.textContent = __( 'Visual editor', 'communitydesk' );
		} else {
			area.innerHTML = withoutData( code.value );
			code.hidden = true;
			editor.hidden = false;
			btn.textContent = __( 'Edit HTML', 'communitydesk' );
		}
	}

	function insertPlaceholder( ph ) {
		const canned = app.querySelector( '[data-editor="canned"] .cdesk-editor-area' );
		if ( canned ) {
			canned.focus();
			document.execCommand( 'insertText', false, ph );
			return;
		}
		const form = app.querySelector( '[data-region="email-form"]' );
		const code = form.querySelector( '[name=body_html]' );
		const subject = form.querySelector( '[name=subject]' );
		const target = S.lastEmailFocus;
		if ( target === subject || ( ! code.hidden && target === code ) ) {
			const pos = target.selectionStart ?? target.value.length;
			target.value = target.value.slice( 0, pos ) + ph + target.value.slice( target.selectionEnd ?? pos );
			target.focus();
			target.setSelectionRange( pos + ph.length, pos + ph.length );
			return;
		}
		const area = form.querySelector( '[data-editor="email"] .cdesk-editor-area' );
		area.focus();
		document.execCommand( 'insertText', false, ph );
	}

	function previewEmail() {
		run( async () => {
			const res = await api( '/emails/' + S.emailKey + '/preview', { method: 'POST', data: emailFormValues() } );
			const form = modal( __( 'Preview', 'communitydesk' ), `<p class="cdesk-preview-subject"><span class="cdesk-muted">${ esc( __( 'Subject', 'communitydesk' ) ) }</span> ${ esc( res.subject ) }</p><iframe class="cdesk-preview" sandbox title="${ esc( __( 'Email preview', 'communitydesk' ) ) }"></iframe>`, { wide: true } );
			form.querySelector( 'iframe' ).srcdoc = res.html;
		} );
	}

	/* ------------------------------------------------------------------ */
	/* Canned replies                                                     */
	/* ------------------------------------------------------------------ */

	function showCanned() {
		const list = S.boot.canned;
		if ( 'new' !== S.cannedId && ! list.find( ( c ) => c.id === S.cannedId ) ) {
			S.cannedId = list.length ? list[ 0 ].id : 'new';
		}
		const current = list.find( ( c ) => c.id === S.cannedId ) || { id: 'new', title: '', body: '' };
		shell( `<div class="cdesk-page cdesk-page-wide">
			<div class="cdesk-page-head"><div><h1>${ esc( __( 'Canned replies', 'communitydesk' ) ) }</h1><p class="cdesk-muted">${ esc( __( 'Saved answers agents can insert into a reply. Use placeholders to add ticket details.', 'communitydesk' ) ) }</p></div>
				<button type="button" class="cdesk-btn cdesk-btn-primary" data-act="pick-canned" data-id="new">${ icon( 'plus', 16 ) }${ esc( __( 'New reply', 'communitydesk' ) ) }</button></div>
			<div class="cdesk-split">
				<nav class="cdesk-split-nav">${ list.map( ( c ) => `<button type="button" class="cdesk-split-item${ c.id === S.cannedId ? ' is-active' : '' }" data-act="pick-canned" data-id="${ esc( c.id ) }"><span>${ esc( c.title ) }</span></button>` ).join( '' ) || `<p class="cdesk-muted cdesk-pad">${ esc( __( 'No canned replies yet.', 'communitydesk' ) ) }</p>` }</nav>
				<div class="cdesk-card cdesk-split-main" data-region="canned-form">
					<label class="cdesk-field">${ esc( __( 'Title', 'communitydesk' ) ) }<input type="text" name="title" value="${ esc( current.title ) }"></label>
					<div class="cdesk-field">${ esc( __( 'Reply', 'communitydesk' ) ) }${ editorHtml( 'canned', current.body, __( 'Write the reply', 'communitydesk' ) ) }</div>
					${ placeholdersHtml( Object.entries( CANNED_PLACEHOLDERS ).map( ( [ k, p ] ) => [ k, p[ 0 ] ] ) ) }
					<div class="cdesk-actions">
						<button type="button" class="cdesk-btn cdesk-btn-primary" data-act="save-canned">${ esc( __( 'Save reply', 'communitydesk' ) ) }</button>
						${ 'new' !== current.id ? `<button type="button" class="cdesk-btn cdesk-btn-danger-ghost" data-act="delete-canned">${ esc( __( 'Delete', 'communitydesk' ) ) }</button>` : '' }
					</div>
				</div>
			</div>
		</div>` );
	}

	async function saveCanned( remove ) {
		const form = app.querySelector( '[data-region="canned-form"]' );
		const item = { id: 'new' === S.cannedId ? '' : S.cannedId, title: form.querySelector( '[name=title]' ).value.trim(), body: editorValue( app, 'canned' ) };
		if ( ! remove && ! item.title ) {
			toast( __( 'Please add a title.', 'communitydesk' ), true );
			return;
		}
		let list = S.boot.canned.filter( ( c ) => c.id !== S.cannedId );
		if ( ! remove ) {
			list = 'new' === S.cannedId ? [ ...S.boot.canned, item ] : S.boot.canned.map( ( c ) => ( c.id === S.cannedId ? item : c ) );
		}
		await run( async () => {
			S.boot.canned = await api( '/canned', { method: 'POST', data: { canned: list } } );
			if ( 'new' === S.cannedId && ! remove ) {
				S.cannedId = S.boot.canned[ S.boot.canned.length - 1 ].id;
			}
			toast( remove ? __( 'Deleted.', 'communitydesk' ) : __( 'Saved.', 'communitydesk' ) );
			showCanned();
		} );
	}

	/* ------------------------------------------------------------------ */
	/* Custom fields                                                      */
	/* ------------------------------------------------------------------ */

	function fieldRowHtml( f, i ) {
		const types = { text: __( 'Text', 'communitydesk' ), textarea: __( 'Long text', 'communitydesk' ), select: __( 'Dropdown', 'communitydesk' ), url: __( 'Link', 'communitydesk' ) };
		return `<tr data-row="${ i }">
			<td><input type="text" name="label" value="${ esc( f.label ) }" placeholder="${ esc( __( 'Label', 'communitydesk' ) ) }"><input type="hidden" name="key" value="${ esc( f.key ) }"></td>
			<td><select name="type" data-input="field-type">${ options( types, f.type ) }</select></td>
			<td><input type="text" name="options" value="${ esc( ( f.options || [] ).join( ', ' ) ) }" placeholder="${ esc( __( 'Comma separated choices', 'communitydesk' ) ) }" ${ 'select' === f.type ? '' : 'hidden' }></td>
			<td><label class="cdesk-check"><input type="checkbox" name="on_form" ${ f.on_form ? 'checked' : '' }> ${ esc( __( 'Show on form', 'communitydesk' ) ) }</label></td>
			<td><label class="cdesk-check"><input type="checkbox" name="required" ${ f.required ? 'checked' : '' }> ${ esc( __( 'Required', 'communitydesk' ) ) }</label></td>
			<td class="cdesk-col-menu"><button type="button" class="cdesk-icon-btn" data-act="remove-field-row" aria-label="${ esc( __( 'Remove', 'communitydesk' ) ) }">${ icon( 'trash', 16 ) }</button></td>
		</tr>`;
	}

	function showFields() {
		const rows = S.boot.custom_fields.map( fieldRowHtml ).join( '' );
		shell( `<div class="cdesk-page">
			<div class="cdesk-page-head"><div><h1>${ esc( __( 'Custom fields', 'communitydesk' ) ) }</h1><p class="cdesk-muted">${ esc( __( 'Extra details stored on each ticket. Fields shown on the form are filled in by customers.', 'communitydesk' ) ) }</p></div>
				<button type="button" class="cdesk-btn" data-act="add-field-row">${ icon( 'plus', 16 ) }${ esc( __( 'Add field', 'communitydesk' ) ) }</button></div>
			<div class="cdesk-card"><table class="cdesk-table cdesk-table-plain cdesk-fields-table"><tbody data-region="fields">${ rows }</tbody></table>
				${ rows ? '' : `<div class="cdesk-empty" data-region="fields-empty">${ esc( __( 'No custom fields yet. Click Add field to create one.', 'communitydesk' ) ) }</div>` }
				<div class="cdesk-actions"><button type="button" class="cdesk-btn cdesk-btn-primary" data-act="save-fields">${ esc( __( 'Save fields', 'communitydesk' ) ) }</button></div>
			</div>
		</div>` );
	}

	function saveFields() {
		const fields = Array.from( app.querySelectorAll( '[data-region="fields"] tr' ) ).map( ( tr ) => ( {
			key: tr.querySelector( '[name=key]' ).value,
			label: tr.querySelector( '[name=label]' ).value,
			type: tr.querySelector( '[name=type]' ).value,
			options: tr.querySelector( '[name=options]' ).value.split( ',' ).map( ( s ) => s.trim() ).filter( Boolean ),
			on_form: tr.querySelector( '[name=on_form]' ).checked ? 1 : 0,
			required: tr.querySelector( '[name=required]' ).checked ? 1 : 0,
		} ) );
		run( async () => {
			S.boot.custom_fields = await api( '/custom-fields', { method: 'POST', data: { fields } } );
			toast( __( 'Saved.', 'communitydesk' ) );
			showFields();
		} );
	}

	/* ------------------------------------------------------------------ */
	/* Settings                                                           */
	/* ------------------------------------------------------------------ */

	/* ------------------------------------------------------------------ */
	/* Docs                                                               */
	/* ------------------------------------------------------------------ */

	/**
	 * The user guide. Each topic is { id, title, admin, body } where body is a list of
	 * paragraphs (strings) and bullet lists (arrays). Admin topics are hidden from agents.
	 *
	 * @return {Array} Topics.
	 */
	function docTopics() {
		return [
			{ id: 'start', title: __( 'Getting started', 'communitydesk' ), admin: true, body: [
				__( 'Set up the help desk in four steps.', 'communitydesk' ),
				[
					__( 'Settings: choose your support page, the sender name and email address, and your branding.', 'communitydesk' ),
					__( 'Team: add the people who answer tickets. Agents work on tickets. Admins can also change the team, templates and settings.', 'communitydesk' ),
					__( 'Email templates: read the emails customers and agents receive, and change their words.', 'communitydesk' ),
					__( 'Open the support page and send yourself a test ticket.', 'communitydesk' ),
				],
				__( 'On activation the plugin creates a page called Support with the [communitydesk] shortcode. You can use another page, as long as it contains the shortcode.', 'communitydesk' ),
			] },
			{ id: 'customers', title: __( 'How customers contact you', 'communitydesk' ), body: [
				__( 'Customers open tickets on the support page. They write a subject and a message, fill in any custom fields and attach files.', 'communitydesk' ),
				[
					__( 'Every ticket has a private link. Customers get it by email and use it to read your answers and reply.', 'communitydesk' ),
					__( 'Logged in customers see all their tickets on the support page without links. Tickets are matched by the email address of the account, so make sure your site verifies it.', 'communitydesk' ),
					__( 'When you change the requester of a ticket, the old private link stops working. The new requester gets a link with your next reply.', 'communitydesk' ),
					__( 'Visitors who lost their links use Find my tickets. They enter their email address and receive the links again.', 'communitydesk' ),
					__( 'Customers reply on the support page. When a mailbox is connected they can also reply to the email, see Email to ticket.', 'communitydesk' ),
					__( 'An open ticket page checks for your answers every minute, so customers see replies without reloading.', 'communitydesk' ),
					__( 'Customers can mark their ticket solved, and rate your support once it is solved.', 'communitydesk' ),
				],
			] },
			{ id: 'list', title: __( 'Finding tickets', 'communitydesk' ), body: [
				__( 'The sidebar on the Tickets screen groups your tickets.', 'communitydesk' ),
				[
					__( 'Tickets to handle: open tickets assigned to you or to nobody. Start your day here. The red number in the WordPress menu shows how many there are, on every admin page.', 'communitydesk' ),
					__( 'My open tickets: open tickets assigned to you.', 'communitydesk' ),
					__( 'Statuses and folders: every ticket by status, plus the Archive, Spam and Trash folders.', 'communitydesk' ),
					__( 'Ticket views: saved filters with a name, shared with the whole team.', 'communitydesk' ),
				],
				__( 'To save a view, open an item in the sidebar, add as many filters as you need, pick a sort order and click Save as view. One click on its name brings all of it back. Rename or delete views with Manage.', 'communitydesk' ),
				__( 'Sort the list by newest, oldest or priority. Priority first puts the most urgent tickets on top.', 'communitydesk' ),
				__( 'Search looks in subjects, requester names, email addresses and messages. Select tickets with the checkboxes to change their status, assignee or priority, or to move them, all at once.', 'communitydesk' ),
				__( 'The list updates itself. When a new ticket or reply arrives you see a notice and the counts change.', 'communitydesk' ),
			] },
			{ id: 'new', title: __( 'Opening a ticket for a customer', 'communitydesk' ), body: [
				__( 'Click New ticket, for example after a phone call.', 'communitydesk' ),
				[
					__( 'Find an existing user searches your WordPress users by name or email. Type two or more letters and click the right person. Name and email are filled in for you.', 'communitydesk' ),
					__( 'The person has no account? Skip the search and type the name and email address yourself.', 'communitydesk' ),
					__( 'The message can be from the customer, or your first reply that is sent to them.', 'communitydesk' ),
				],
			] },
			{ id: 'reply', title: __( 'Replying and private notes', 'communitydesk' ), body: [
				__( 'Open a ticket and write in the box below the conversation.', 'communitydesk' ),
				[
					__( 'Reply sends your message to the customer by email.', 'communitydesk' ),
					__( 'Private note is only seen by the team. Use it to ask a colleague or leave context.', 'communitydesk' ),
					__( 'Pick the ticket status next to the send button. It is set when you send, for example Pending while you wait for the customer.', 'communitydesk' ),
					__( 'Press Ctrl and Enter, or Cmd and Enter on a Mac, to send.', 'communitydesk' ),
					__( 'Drop files on the reply box to attach them.', 'communitydesk' ),
					__( 'Type # to insert a canned reply. Keep typing to filter the list, then click one or press Enter. The # is replaced with the reply.', 'communitydesk' ),
				],
				__( 'Click your name at the top right and choose My profile to set the name customers see and your signature.', 'communitydesk' ),
				[
					__( 'Name shown to customers is used on the support page and in emails to customers, also for your earlier replies. Your team still sees your own name.', 'communitydesk' ),
					__( 'You can add your position to your signature, for example Founder or Billing manager.', 'communitydesk' ),
					__( 'Your signature is added below your replies to customers, never to notes.', 'communitydesk' ),
				],
			] },
			{ id: 'details', title: __( 'Assigning and organizing tickets', 'communitydesk' ), body: [
				__( 'The sidebar of a ticket holds its details. Every change is saved at once and written to the ticket history.', 'communitydesk' ),
				[
					__( 'Assignee and team decide who works on the ticket and who gets notified.', 'communitydesk' ),
					__( 'Priority, tags and custom fields help you sort and filter.', 'communitydesk' ),
					__( 'Followers are teammates who get emails about the ticket.', 'communitydesk' ),
					__( 'CC adds other people to your replies.', 'communitydesk' ),
					__( 'Merge moves this ticket into another one you pick. This ticket goes to the trash.', 'communitydesk' ),
				],
				__( 'The sidebar also lists other tickets from the same customer.', 'communitydesk' ),
			] },
			{ id: 'statuses', title: __( 'Statuses and folders', 'communitydesk' ), body: [
				[
					__( 'Open: waiting for the team.', 'communitydesk' ),
					__( 'Pending: waiting for the customer.', 'communitydesk' ),
					__( 'On hold: waiting for something else, such as a third party.', 'communitydesk' ),
					__( 'Solved: the problem is fixed. The customer is emailed and asked for a rating. A new reply from the customer opens the ticket again.', 'communitydesk' ),
					__( 'Closed: finished for good.', 'communitydesk' ),
				],
				__( 'Folders keep the inbox tidy. Archive keeps tickets out of the way, Spam is for junk, and Trash is for tickets you want to delete. Tickets are only deleted for good from Spam or Trash.', 'communitydesk' ),
			] },
			{ id: 'team', title: __( 'Team and auto assign', 'communitydesk' ), admin: true, body: [
				__( 'Add members on the Team screen with their email address. Someone without a WordPress account gets one.', 'communitydesk' ),
				[
					__( 'Auto assign shares new tickets from the support page in turn between the members who have it on.', 'communitydesk' ),
					__( 'Teams group members. New ticket emails go to the members of the ticket team. Set the default team for new tickets in Settings.', 'communitydesk' ),
					__( 'Removing a member keeps their WordPress account, unassigns their tickets and revokes their AI agent.', 'communitydesk' ),
				],
			] },
			{ id: 'priority', title: __( 'Priority by user role', 'communitydesk' ), admin: true, body: [
				__( 'Give some customers a higher priority through their WordPress role, for example a VIP or member role. Choose a priority for each role in Settings, under Priority by user role.', 'communitydesk' ),
				[
					__( 'The rule applies to new tickets when the email address belongs to a WordPress user with that role.', 'communitydesk' ),
					__( 'With several roles the highest priority wins. Guests and roles without a rule get Medium.', 'communitydesk' ),
					__( 'The ticket history says which role set the priority. Customers do not see it.', 'communitydesk' ),
					__( 'A priority chosen by an agent is always kept.', 'communitydesk' ),
				],
				__( 'Visitors type their own email address on the form, so the priority is a hint and not proof of who wrote.', 'communitydesk' ),
			] },
			{ id: 'emails', title: __( 'Email templates', 'communitydesk' ), admin: true, body: [
				__( 'The Email templates screen lists every email the help desk sends. Turn each one on or off, change its subject and body, preview it and send yourself a test.', 'communitydesk' ),
				__( 'Placeholders such as {requester_name} and {ticket_subject} are replaced with the real values. The ones that work in a template are listed below its editor, and all of them under Placeholders in these docs.', 'communitydesk' ),
				__( 'Customers get the new ticket confirmation, agent replies, the solved email and their ticket links. The team gets new ticket, customer reply, assignment and private note emails.', 'communitydesk' ),
			] },
			{ id: 'canned', title: __( 'Canned replies and custom fields', 'communitydesk' ), admin: true, body: [
				__( 'Canned replies are saved answers agents insert while replying. They can use placeholders, listed below the editor.', 'communitydesk' ),
				__( 'Custom fields add your own information to tickets, such as an order number or a plan. Show a field on the support form to ask customers for it, and make it required if you need it.', 'communitydesk' ),
			] },
			{ id: 'placeholders', title: __( 'Placeholders', 'communitydesk' ), admin: true, body: [
				__( 'Placeholders are variables that are replaced with real values. They work in the subject and body of email templates, and in canned replies. They do not work in signatures, the email footer or text you type into a reply yourself.', 'communitydesk' ),
				__( 'In canned replies, filled in when an agent inserts the reply:', 'communitydesk' ),
				Object.entries( CANNED_PLACEHOLDERS ).map( ( [ k, p ] ) => k + ': ' + p[ 0 ] ),
				__( 'In email templates, filled in when the email is sent. Not every one has a value in every email, so each template lists its own below the editor:', 'communitydesk' ),
				Object.entries( S.boot.placeholders || {} ).map( ( [ k, d ] ) => k + ': ' + d ),
			] },
			{ id: 'attachments', title: __( 'Attachments', 'communitydesk' ), body: [
				__( 'Customers and agents can attach up to 10 files to a message. Files are stored with random names that cannot be guessed.', 'communitydesk' ),
				__( 'Admins control customer attachments in Settings, under Customer attachments: turn them off, choose the allowed file types, and set the number of files and the size limit.', 'communitydesk' ),
			] },
			{ id: 'email', title: __( 'Email to ticket', 'communitydesk' ), body: [
				__( 'Customers can answer a ticket by replying to the email they got. The reply is added to the ticket, the ticket opens again and the team is notified. New emails to your support address can open a ticket too. An admin connects the mailbox in Settings.', 'communitydesk' ),
				__( 'In the ticket:', 'communitydesk' ),
				[
					__( 'By email marks a message that came as an email.', 'communitydesk' ),
					__( 'The older conversation below a reply is cut off. Click Show quoted text to read it.', 'communitydesk' ),
					__( 'Waits for approval marks an email that could come from someone else, because the sender of an email is easy to fake. Often a customer just used a second address. Click Add to ticket to accept it, or Delete to remove it from the help desk. Customers do not see it before you accept it.', 'communitydesk' ),
					__( 'Files follow the rules under Customer attachments. The ticket history names files that were not saved.', 'communitydesk' ),
				],
				__( 'Good to know:', 'communitydesk' ),
				[
					__( 'It can take some minutes until an email shows up. How often the mailbox is checked depends on your server.', 'communitydesk' ),
					__( 'Answer customers in the help desk. Replying to a notification email does not work for team members, you get an email with a link to the ticket instead.', 'communitydesk' ),
					__( 'Out of office replies, newsletters and other automatic emails are ignored.', 'communitydesk' ),
					__( 'Move a ticket to Spam to block new emails from its sender. Move it back to accept them again.', 'communitydesk' ),
				],
			] },
			{ id: 'email-setup', title: __( 'Email to ticket: setup and problems', 'communitydesk' ), admin: true, body: [
				__( 'You need a mailbox only for the help desk, such as tickets@example.com, with IMAP access. Zoho Mail, Gmail and most web hosts work. Microsoft 365 is not supported yet.', 'communitydesk' ),
				__( 'Connect the mailbox:', 'communitydesk' ),
				[
					__( 'Turn on IMAP access in the settings of your email provider.', 'communitydesk' ),
					__( 'Create an app password while you are signed in as the user who owns the support mailbox. In Zoho you find it in your Zoho account under Security, App Passwords. In Google you need two step login first.', 'communitydesk' ),
					__( 'Go to Settings, Email to ticket, choose the provider, enter the address and the app password, and click Test and connect.', 'communitydesk' ),
					__( 'Choose whether new emails open a ticket. When this is off, other senders get a link to your support page.', 'communitydesk' ),
					__( 'Test it: send an email from a personal address, click Check now, answer the new ticket, then reply to the answer from your email app.', 'communitydesk' ),
				],
				__( 'How fast emails arrive: the plugin asks WordPress to check every minute, but many servers run scheduled tasks only every 5 minutes, or only when someone visits the site. For faster answers, set up a cron job for wp-cron.php that runs every minute. Check now reads the mailbox right away.', 'communitydesk' ),
				__( 'If the login is refused:', 'communitydesk' ),
				[
					__( 'Use an app password, not your normal password, and create it in the account that owns the support mailbox.', 'communitydesk' ),
					__( 'Compare the server name with the one your provider shows. For any other name than the usual one, choose Web host or other provider and enter it.', 'communitydesk' ),
					__( 'If the support address is an alias, choose Web host or other provider and enter the main address as the user name. Then turn off New emails open a ticket, because all new emails of that mailbox are read.', 'communitydesk' ),
					__( 'Wait a few minutes before you try again. Many failed logins can lock the account.', 'communitydesk' ),
				],
				__( 'If a reply is missing:', 'communitydesk' ),
				[
					__( 'Click Check now, then look in the ticket for an email that waits for approval.', 'communitydesk' ),
					__( 'Look in the spam folder of the mailbox. Only the inbox is read.', 'communitydesk' ),
					__( 'Emails from the address in From email are ignored to prevent endless loops, and so are senders with a ticket in Spam.', 'communitydesk' ),
					__( 'Only emails that arrive after you connect are read.', 'communitydesk' ),
				],
				__( 'The mailbox is only read, nothing in it is changed or deleted. The password is stored encrypted. When it changes, enter the new one in Settings and emails that arrived in the meantime are still added. Disconnect deletes the password and keeps your tickets.', 'communitydesk' ),
			] },
			{ id: 'ai', title: __( 'Connecting your AI agent', 'communitydesk' ), body: [
				__( 'You can connect your own AI agent, such as Claude Code, Cursor, Codex or OpenCode, through MCP. It works on tickets as you: it can read, reply to, update, create and merge them. It cannot manage members, teams or settings.', 'communitydesk' ),
				[
					__( 'Click your name at the top right and choose AI agent connection.', 'communitydesk' ),
					__( 'Create a connection and copy the token. It is shown only once.', 'communitydesk' ),
					__( 'Paste the command or the JSON config shown in the dialog into your AI agent.', 'communitydesk' ),
				],
				__( 'Replies to customers are drafts first. Your AI agent shows you the draft, and the reply is sent after you confirm it. Private notes are saved right away.', 'communitydesk' ),
				__( 'Messages your AI agent writes carry an AI agent label in the help desk. Customers do not see it.', 'communitydesk' ),
				__( 'Revoke the connection in the same dialog. Admins can also revoke it on the Team screen, where they see which agent is connected and when it was last used.', 'communitydesk' ),
			] },
			{ id: 'shortcodes', title: __( 'Shortcodes', 'communitydesk' ), body: [
				__( 'Add [communitydesk] to a page to show the support portal. Use view="new", view="tickets" or view="find" to choose what shows first, and nav="no" to hide the tabs.', 'communitydesk' ),
				__( 'Admins find every variant with a copy button on the Shortcodes screen.', 'communitydesk' ),
			] },
			{ id: 'branding', title: __( 'Branding and white label', 'communitydesk' ), admin: true, body: [
				__( 'In Settings, under Branding, set your logo, accent color, product name, admin menu label and icon, and the email footer. The logo can also show on the support page and in emails.', 'communitydesk' ),
				__( 'Site administrators can also rename the plugin in the plugins list and hide its author.', 'communitydesk' ),
			] },
			{ id: 'developers', title: __( 'For developers', 'communitydesk' ), admin: true, body: [
				__( 'The plugin is open source and built to be extended. Add-ons can use PHP hooks, a PHP API, the REST API at communitydesk/v1, JavaScript hooks in this app and their own AI agent tools.', 'communitydesk' ),
				__( 'The developer documentation and a working example add-on come with the source code.', 'communitydesk' ),
			] },
		].filter( ( t ) => ! t.admin || S.boot.is_admin );
	}

	function showDocs() {
		const body = ( parts ) => parts.map( ( part ) => ( Array.isArray( part )
			? `<ul>${ part.map( ( li ) => `<li>${ esc( li ) }</li>` ).join( '' ) }</ul>`
			: `<p>${ esc( part ) }</p>` ) ).join( '' );
		const topics = docTopics();
		shell( `<div class="cdesk-page cdesk-docs">
			<div class="cdesk-page-head"><div><h1>${ esc( __( 'Docs', 'communitydesk' ) ) }</h1><p class="cdesk-muted">${ esc( __( 'How to use the help desk, from the first ticket to connecting your AI agent.', 'communitydesk' ) ) }</p></div>
				<input type="search" class="cdesk-docs-search" data-docs-search placeholder="${ esc( __( 'Search the docs', 'communitydesk' ) ) }"></div>
			<div class="cdesk-card">
				${ topics.map( ( t ) => `<details class="cdesk-acc" data-topic="${ esc( t.id ) }">
					<summary>${ esc( t.title ) }${ icon( 'down', 18 ) }</summary>
					<div class="cdesk-acc-body">${ body( t.body ) }</div>
				</details>` ).join( '' ) }
				<div class="cdesk-empty cdesk-docs-empty" data-docs-empty hidden>${ esc( __( 'No topic matches your search.', 'communitydesk' ) ) }</div>
			</div>
		</div>` );
		app.querySelector( '[data-docs-search]' ).addEventListener( 'input', ( e ) => {
			const q = e.target.value.trim().toLowerCase();
			let shown = 0;
			app.querySelectorAll( '.cdesk-acc' ).forEach( ( el ) => {
				const match = ! q || el.textContent.toLowerCase().includes( q );
				el.hidden = ! match;
				// Matching topics open while searching, all close again when the search is cleared.
				el.open = match && !! q;
				shown += match ? 1 : 0;
			} );
			app.querySelector( '[data-docs-empty]' ).hidden = shown > 0;
		} );
	}

	function showShortcodes() {
		const codes = [
			[ '[communitydesk]', __( 'The full support portal. Visitors open a ticket or find their tickets by email. Logged in users see their tickets. Put this on your support page.', 'communitydesk' ) ],
			[ '[communitydesk view="new"]', __( 'Opens on the new ticket form. Good for a contact or help page.', 'communitydesk' ) ],
			[ '[communitydesk view="tickets"]', __( 'Opens on the ticket list for logged in users. Visitors see the form to find their tickets by email.', 'communitydesk' ) ],
			[ '[communitydesk view="find"]', __( 'Opens on the form where visitors get a link to their tickets by email.', 'communitydesk' ) ],
			[ '[communitydesk nav="no"]', __( 'Hides the portal tabs. Combine it with view, for example a form on its own: [communitydesk view="new" nav="no"]', 'communitydesk' ) ],
		];
		const page = S.boot.pages.find( ( p ) => p.id === Number( S.boot.settings.portal_page ) );
		shell( `<div class="cdesk-page">
			<div class="cdesk-page-head"><div><h1>${ esc( __( 'Shortcodes', 'communitydesk' ) ) }</h1><p class="cdesk-muted">${ esc( __( 'Add these to any page or post, or to a Shortcode block in the editor.', 'communitydesk' ) ) }</p></div></div>
			<div class="cdesk-card cdesk-card-pad">
				<b>${ esc( __( 'Support page', 'communitydesk' ) ) }</b>
				<p class="cdesk-muted">${ page && S.boot.portal_url
					? `${ esc( __( 'Ticket links in emails open this page:', 'communitydesk' ) ) } <a href="${ esc( S.boot.portal_url ) }" target="_blank" rel="noopener">${ esc( page.title ) }</a>. ${ esc( __( 'It must contain the shortcode. Change it in Settings.', 'communitydesk' ) ) }`
					: esc( __( 'No support page is set. Choose one in Settings so ticket links in emails work.', 'communitydesk' ) ) }</p>
			</div>
			<div class="cdesk-card"><table class="cdesk-table cdesk-table-plain cdesk-table-stack"><thead><tr><th>${ esc( __( 'Shortcode', 'communitydesk' ) ) }</th><th>${ esc( __( 'What it shows', 'communitydesk' ) ) }</th><th></th></tr></thead><tbody>
				${ codes.map( ( c ) => `<tr><td><code class="cdesk-shortcode">${ esc( c[ 0 ] ) }</code></td><td class="cdesk-muted">${ esc( c[ 1 ] ) }</td><td class="cdesk-col-menu"><button type="button" class="cdesk-icon-btn" data-act="copy" data-copy="${ esc( c[ 0 ] ) }" title="${ esc( __( 'Copy shortcode', 'communitydesk' ) ) }">${ icon( 'copy', 16 ) }</button></td></tr>` ).join( '' ) }
			</tbody></table></div>
			<p class="cdesk-muted cdesk-small">${ esc( __( 'In a theme template use', 'communitydesk' ) ) } <code class="cdesk-shortcode">&lt;?php echo do_shortcode( '[communitydesk]' ); ?&gt;</code></p>
		</div>` );
	}

	/**
	 * Card on the Settings screen to connect a mailbox.
	 */
	function renderMailbox() {
		const box = app.querySelector( '[data-region="mailbox"]' );
		const m = S.boot.mailbox;
		if ( ! box ) {
			return;
		}
		const newTickets = `<label class="cdesk-check"><input type="checkbox" name="new_tickets" ${ m.new_tickets ? 'checked' : '' } ${ m.connected ? 'data-input="mailbox-new"' : '' }> ${ esc( __( 'New emails open a ticket', 'communitydesk' ) ) }</label>
			<small class="cdesk-muted">${ esc( __( 'When off, only replies to tickets are added. Other senders get a link to your support page.', 'communitydesk' ) ) }</small>`;
		const intro = `<h2>${ esc( __( 'Email to ticket', 'communitydesk' ) ) }</h2>
			<p class="cdesk-muted">${ esc( __( 'Connect a mailbox and customers can answer by replying to the email. Use an address only for the help desk, such as tickets@example.com. The mailbox is only read, nothing in it is changed or deleted.', 'communitydesk' ) ) } <a href="#/docs">${ esc( __( 'Read the guide', 'communitydesk' ) ) }</a></p>`;
		if ( m.connected ) {
			box.innerHTML = `${ intro }
				<div class="cdesk-status"><span class="cdesk-status-dot${ m.error ? '' : ' is-on' }"></span><div class="cdesk-status-text"><div><b>${ esc( m.address ) }</b></div>
					<div class="cdesk-muted cdesk-small">${ esc( m.checked_at ? sprintf( __( 'Checked %s', 'communitydesk' ), relTime( m.checked_at ) ) : __( 'Not checked yet', 'communitydesk' ) ) }</div></div></div>
				${ m.error ? `<p class="cdesk-mailbox-error" role="alert">${ esc( m.error ) }</p>
				<form class="cdesk-mailbox-password"><input type="password" name="password" autocomplete="new-password" placeholder="${ esc( __( 'New password', 'communitydesk' ) ) }" aria-label="${ esc( __( 'New password', 'communitydesk' ) ) }" required> <button type="submit" class="cdesk-btn">${ esc( __( 'Save password', 'communitydesk' ) ) }</button></form>` : '' }
				${ newTickets }
				<p class="cdesk-muted cdesk-small">${ esc( __( 'Emails are checked every minute if your server allows it. Many servers run scheduled tasks every 5 minutes, or only when someone visits the site. Check now reads new emails right away.', 'communitydesk' ) ) }</p>
				<div class="cdesk-actions"><button type="button" class="cdesk-btn" data-act="mailbox-check">${ esc( __( 'Check now', 'communitydesk' ) ) }</button>
				<button type="button" class="cdesk-btn cdesk-btn-danger-ghost" data-act="mailbox-disconnect">${ esc( __( 'Disconnect', 'communitydesk' ) ) }</button></div>`;
			box.querySelector( 'form' )?.addEventListener( 'submit', ( e ) => {
				e.preventDefault();
				run( async () => {
					S.boot.mailbox = await api( '/mailbox', { method: 'POST', data: { password: e.target.elements.password.value } } );
					renderMailbox();
					toast( __( 'Mailbox connected.', 'communitydesk' ) );
				} );
			} );
			return;
		}
		const names = Object.fromEntries( Object.entries( m.providers ).map( ( [ k, p ] ) => [ k, p.label ] ) );
		box.innerHTML = `${ intro }
			<form data-region="mailbox-form" autocomplete="off">
				<div class="cdesk-grid-2">
					<label class="cdesk-field">${ esc( __( 'Email provider', 'communitydesk' ) ) }<select name="provider" data-input="mailbox-provider">${ options( names, m.provider ) }</select></label>
					<label class="cdesk-field" hidden>${ esc( __( 'IMAP server', 'communitydesk' ) ) }<input type="text" name="host" placeholder="imap.example.com"></label>
					<label class="cdesk-field">${ esc( __( 'Email address', 'communitydesk' ) ) }<input type="email" name="address" placeholder="tickets@example.com" required></label>
					<label class="cdesk-field" hidden>${ esc( __( 'User name', 'communitydesk' ) ) }<input type="text" name="username" placeholder="${ esc( __( 'Same as the email address', 'communitydesk' ) ) }"></label>
					<label class="cdesk-field">${ esc( __( 'Password', 'communitydesk' ) ) }<input type="password" name="password" autocomplete="new-password" required></label>
				</div>
				<p class="cdesk-muted" data-region="mailbox-help"></p>
				${ newTickets }
				<div class="cdesk-actions"><button type="submit" class="cdesk-btn cdesk-btn-primary">${ esc( __( 'Test and connect', 'communitydesk' ) ) }</button></div>
			</form>`;
		mailboxProvider();
		box.querySelector( 'form' ).addEventListener( 'submit', ( e ) => {
			e.preventDefault();
			const f = e.target.elements;
			const button = e.target.querySelector( '[type=submit]' );
			button.disabled = true;
			run( async () => {
				S.boot.mailbox = await api( '/mailbox', { method: 'POST', data: {
					provider: f.provider.value,
					host: f.host.value,
					address: f.address.value,
					username: f.username.value,
					password: f.password.value,
					new_tickets: f.new_tickets.checked,
				} } );
				renderMailbox();
				toast( __( 'Mailbox connected.', 'communitydesk' ) );
			} ).finally( () => ( button.disabled = false ) );
		} );
	}

	/** Show the fields and the help for the chosen provider. */
	function mailboxProvider() {
		const form = app.querySelector( '[data-region="mailbox-form"]' );
		const provider = form.elements.provider.value;
		const zoho = __( 'Turn on IMAP access in the Zoho Mail settings first. New free Zoho accounts do not include it. Then create an app password in your Zoho account, signed in as the user of this mailbox. If your account is in another region, choose Web host or other provider and enter its server, for example imappro.zoho.eu.', 'communitydesk' );
		[ 'host', 'username' ].forEach( ( name ) => ( form.elements[ name ].closest( 'label' ).hidden = 'custom' !== provider ) );
		form.querySelector( '[data-region="mailbox-help"]' ).textContent = {
			zoho,
			zoho_pro: zoho,
			gmail: __( 'Turn on two step login in your Google account, create an app password and enter it here. Your normal password does not work.', 'communitydesk' ),
			custom: __( 'You find the IMAP server in the help of your email provider. The connection is encrypted and uses port 993. Microsoft 365 is not supported yet.', 'communitydesk' ),
		}[ provider ];
	}

	function showSettings() {
		const s = S.boot.settings;
		const brand = S.boot.branding;
		const pages = { 0: __( 'Choose a page', 'communitydesk' ) };
		S.boot.pages.forEach( ( p ) => ( pages[ p.id ] = p.title || '#' + p.id ) );
		const teams = { '': __( 'No team', 'communitydesk' ) };
		S.boot.teams.forEach( ( t ) => ( teams[ t.id ] = t.name ) );
		shell( `<div class="cdesk-page">
			<div class="cdesk-page-head"><div><h1>${ esc( __( 'Settings', 'communitydesk' ) ) }</h1></div></div>
			<form class="cdesk-card cdesk-settings" data-region="settings">
				<h2>${ esc( __( 'Emails', 'communitydesk' ) ) }</h2>
				<div class="cdesk-grid-2">
					<label class="cdesk-field">${ esc( __( 'Brand name', 'communitydesk' ) ) }<input type="text" name="brand_name" value="${ esc( s.brand_name ) }"></label>
					<label class="cdesk-field">${ esc( __( 'From name', 'communitydesk' ) ) }<input type="text" name="from_name" value="${ esc( s.from_name ) }"></label>
					<label class="cdesk-field">${ esc( __( 'From email', 'communitydesk' ) ) }<input type="email" name="from_email" value="${ esc( s.from_email ) }"></label>
				</div>
				<label class="cdesk-check"><input type="checkbox" name="notify_agents" ${ s.notify_agents ? 'checked' : '' }> ${ esc( __( 'Email the team about new tickets and replies on unassigned tickets', 'communitydesk' ) ) }</label>
				<h2>${ esc( __( 'Support page', 'communitydesk' ) ) }</h2>
				<label class="cdesk-field">${ esc( __( 'Page with the support form', 'communitydesk' ) ) }<select name="portal_page">${ options( pages, s.portal_page ) }</select>
					<small class="cdesk-muted">${ esc( __( 'This page must contain the [communitydesk] shortcode. Ticket links in emails point to it.', 'communitydesk' ) ) }</small></label>
				<h2>${ esc( __( 'Customer attachments', 'communitydesk' ) ) }</h2>
				<label class="cdesk-check"><input type="checkbox" name="portal_uploads" ${ s.portal_uploads ? 'checked' : '' }> ${ esc( __( 'Let customers attach files on the support page', 'communitydesk' ) ) }</label>
				<div class="cdesk-grid-2">
					<label class="cdesk-field">${ esc( __( 'Allowed file types', 'communitydesk' ) ) }<input type="text" name="portal_file_types" value="${ esc( s.portal_file_types.split( ',' ).filter( Boolean ).join( ', ' ) ) }" placeholder="jpg, png, pdf, docx">
						<small class="cdesk-muted">${ esc( __( 'File extensions separated by commas. Leave empty for images, PDF, text, CSV, ZIP and Office files.', 'communitydesk' ) ) }</small></label>
					<label class="cdesk-field">${ esc( __( 'Files per message', 'communitydesk' ) ) }<input type="number" name="portal_max_files" min="1" max="10" value="${ esc( s.portal_max_files ) }"></label>
					<label class="cdesk-field">${ esc( __( 'Max file size in MB', 'communitydesk' ) ) }<input type="number" name="portal_max_mb" min="1" max="50" value="${ esc( s.portal_max_mb ) }">
						<small class="cdesk-muted">${ esc( __( 'Your server may set a lower limit.', 'communitydesk' ) ) }</small></label>
				</div>
				<h2>${ esc( __( 'Tickets', 'communitydesk' ) ) }</h2>
				<div class="cdesk-grid-2">
					<label class="cdesk-field">${ esc( __( 'Default team for new tickets', 'communitydesk' ) ) }<select name="default_team">${ options( teams, s.default_team ) }</select></label>
					<label class="cdesk-field">${ esc( __( 'Tickets per page', 'communitydesk' ) ) }<input type="number" name="per_page" min="5" max="100" value="${ esc( s.per_page ) }"></label>
					<label class="cdesk-field">${ esc( __( 'Max attachment size for agents in MB', 'communitydesk' ) ) }<input type="number" name="max_upload_mb" min="1" max="50" value="${ esc( s.max_upload_mb ) }"></label>
				</div>
				<h2>${ esc( __( 'Priority by user role', 'communitydesk' ) ) }</h2>
				<p class="cdesk-muted">${ esc( __( 'New tickets start with the priority of the customer\'s WordPress role. With several roles the highest priority wins. Agents can change it on any ticket.', 'communitydesk' ) ) }</p>
				<div class="cdesk-grid-2">${ Object.entries( S.boot.roles ).map( ( [ role, name ] ) => `<label class="cdesk-field">${ esc( name ) }<select data-role="${ esc( role ) }">${ options( { '': __( 'No rule', 'communitydesk' ), ...S.boot.priorities }, s.role_priorities[ role ] || '' ) }</select></label>` ).join( '' ) }</div>
				<h2>${ esc( __( 'Branding', 'communitydesk' ) ) }</h2>
				<p class="cdesk-muted">${ esc( __( 'White label the help desk for your business or your clients. Leave a field empty to keep the default.', 'communitydesk' ) ) }</p>
				<div class="cdesk-logo-field">
					<div class="cdesk-logo-preview" data-region="logo-preview">${ brand.logo_url ? `<img src="${ esc( brand.logo_url ) }" alt="">` : `<span class="cdesk-muted">${ esc( __( 'No logo', 'communitydesk' ) ) }</span>` }</div>
					<input type="hidden" name="logo_id" value="${ esc( s.logo_id ) }">
					<button type="button" class="cdesk-btn" data-act="pick-logo">${ esc( __( 'Choose logo', 'communitydesk' ) ) }</button>
					<button type="button" class="cdesk-btn cdesk-btn-danger-ghost" data-act="remove-logo">${ esc( __( 'Remove', 'communitydesk' ) ) }</button>
				</div>
				<label class="cdesk-check"><input type="checkbox" name="portal_logo" ${ s.portal_logo ? 'checked' : '' }> ${ esc( __( 'Show the logo on the support page', 'communitydesk' ) ) }</label>
				<div class="cdesk-grid-2">
					<label class="cdesk-field">${ esc( __( 'Product name', 'communitydesk' ) ) }<input type="text" name="product_name" value="${ esc( s.product_name ) }" placeholder="${ esc( __( 'Help desk', 'communitydesk' ) ) }"></label>
					<label class="cdesk-field">${ esc( __( 'Accent color', 'communitydesk' ) ) }<span class="cdesk-color"><input type="color" data-input="accent-picker" value="${ esc( s.accent_color || '#2563eb' ) }"><input type="text" name="accent_color" value="${ esc( s.accent_color ) }" placeholder="#2563eb" maxlength="7"></span></label>
					<label class="cdesk-field">${ esc( __( 'Admin menu label', 'communitydesk' ) ) }<input type="text" name="menu_label" value="${ esc( s.menu_label ) }" placeholder="${ esc( __( 'Tickets', 'communitydesk' ) ) }"></label>
					<label class="cdesk-field">${ esc( __( 'Admin menu icon', 'communitydesk' ) ) }<input type="text" name="menu_icon" value="${ esc( s.menu_icon ) }" placeholder="dashicons-tickets-alt">
						<small class="cdesk-muted">${ esc( __( 'A dashicon name or the URL of a 20 by 20 pixel image.', 'communitydesk' ) ) }</small></label>
				</div>
				<label class="cdesk-field">${ esc( __( 'Email footer', 'communitydesk' ) ) }<textarea name="email_footer" rows="2" placeholder="${ esc( s.brand_name ) }">${ esc( s.email_footer ) }</textarea>
					<small class="cdesk-muted">${ esc( __( 'Shown below every email. The brand name is used when empty.', 'communitydesk' ) ) }</small></label>
				${ brand.can_plugins ? `<div class="cdesk-grid-2">
					<label class="cdesk-field">${ esc( __( 'Plugin name in the plugins list', 'communitydesk' ) ) }<input type="text" name="plugin_name" value="${ esc( s.plugin_name ) }" placeholder="CommunityDesk"></label>
					<label class="cdesk-field">${ esc( __( 'Plugin description in the plugins list', 'communitydesk' ) ) }<input type="text" name="plugin_description" value="${ esc( s.plugin_description ) }"></label>
				</div>
				<label class="cdesk-check"><input type="checkbox" name="hide_author" ${ s.hide_author ? 'checked' : '' }> ${ esc( __( 'Hide the plugin author and links in the plugins list', 'communitydesk' ) ) }</label>` : '' }
				<h2>${ esc( __( 'Data', 'communitydesk' ) ) }</h2>
				<label class="cdesk-check"><input type="checkbox" name="delete_data" ${ s.delete_data ? 'checked' : '' }> ${ esc( __( 'Delete all tickets and settings when the plugin is deleted', 'communitydesk' ) ) }</label>
				<div class="cdesk-actions"><button type="submit" class="cdesk-btn cdesk-btn-primary">${ esc( __( 'Save settings', 'communitydesk' ) ) }</button></div>
			</form>
			<div class="cdesk-card cdesk-settings" data-region="mailbox"></div>
		</div>` );
		renderMailbox();
		app.querySelector( '[data-region="settings"]' ).addEventListener( 'submit', ( e ) => {
			e.preventDefault();
			const f = e.target.elements;
			const settings = {
				brand_name: f.brand_name.value,
				from_name: f.from_name.value,
				from_email: f.from_email.value,
				notify_agents: f.notify_agents.checked ? 1 : 0,
				portal_page: Number( f.portal_page.value ),
				default_team: f.default_team.value,
				role_priorities: Object.fromEntries( Array.from( e.target.querySelectorAll( '[data-role]' ), ( el ) => [ el.dataset.role, el.value ] ) ),
				per_page: Number( f.per_page.value ),
				max_upload_mb: Number( f.max_upload_mb.value ),
				portal_uploads: f.portal_uploads.checked ? 1 : 0,
				portal_file_types: f.portal_file_types.value,
				portal_max_files: Number( f.portal_max_files.value ),
				portal_max_mb: Number( f.portal_max_mb.value ),
				delete_data: f.delete_data.checked ? 1 : 0,
				logo_id: Number( f.logo_id.value ),
				portal_logo: f.portal_logo.checked ? 1 : 0,
				product_name: f.product_name.value,
				accent_color: f.accent_color.value,
				menu_label: f.menu_label.value,
				menu_icon: f.menu_icon.value,
				email_footer: f.email_footer.value,
			};
			if ( f.plugin_name ) {
				Object.assign( settings, { plugin_name: f.plugin_name.value, plugin_description: f.plugin_description.value, hide_author: f.hide_author.checked ? 1 : 0 } );
			}
			const brandKeys = [ 'logo_id', 'product_name', 'accent_color', 'menu_label', 'menu_icon' ];
			const brandChanged = brandKeys.some( ( k ) => String( settings[ k ] ) !== String( S.boot.settings[ k ] ) );
			run( async () => {
				S.boot.settings = await api( '/settings', { method: 'POST', data: { settings } } );
				S.boot.per_page = S.boot.settings.per_page;
				toast( __( 'Settings saved.', 'communitydesk' ) );
				// The menu, colors and header come from the server, reload to show the new branding.
				if ( brandChanged ) {
					setTimeout( () => window.location.reload(), 600 );
				}
			} );
		} );
	}

	/* ------------------------------------------------------------------ */
	/* Events                                                             */
	/* ------------------------------------------------------------------ */

	const actions = {
		// List.
		'toggle-side': () => {
			S.sideOpen = ! S.sideOpen;
			renderList();
		},
		view: ( el ) => {
			S.sideOpen = false;
			S.list.view = el.dataset.view;
			S.list.filters = [];
			const saved = S.boot.views.find( ( v ) => 'view:' + v.id === S.list.view );
			if ( saved ) {
				S.list.order = saved.order || 'desc';
			}
			S.list.selected.clear();
			S.list.data = null;
			if ( 'list' !== S.route.name ) {
				go( '#/' );
			}
			renderList();
			refreshList();
		},
		'new-ticket': newTicket,
		'manage-views': manageViews,
		'save-view': saveView,
		'add-filter': ( el ) => menu( el, Object.entries( FILTER_FIELDS ).map( ( [ field, def ] ) => ( {
			label: def[ 0 ],
			icon: def[ 1 ],
			onClick: () => {
				S.list.filters.push( { field, value: '' } );
				renderList();
				const inputs = app.querySelectorAll( '[data-input="filter-value"]' );
				inputs[ inputs.length - 1 ].focus();
			},
		} ) ) ),
		'remove-filter': ( el ) => {
			S.list.filters.splice( Number( el.dataset.index ), 1 );
			refreshList();
		},
		'clear-filters': () => {
			S.list.filters = [];
			refreshList();
		},
		page: ( el ) => {
			S.list.page = Number( el.dataset.page );
			run( loadList );
		},
		sort: () => {
			S.list.order = 'desc' === S.list.order ? 'asc' : 'desc';
			refreshList();
		},
		'open-ticket': ( el ) => go( '#/ticket/' + el.dataset.id ),
		'row-menu': ( el ) => rowMenu( el, Number( el.dataset.id ) ),
		bulk: ( el ) => run( async () => {
			await api( '/tickets/bulk', { method: 'POST', data: { ids: [ ...S.list.selected ], action: el.dataset.bulk, value: el.dataset.value } } );
			S.list.selected.clear();
			toast( __( 'Tickets updated.', 'communitydesk' ) );
			await loadList();
		} ),
		'bulk-status': ( el ) => menu( el, Object.entries( S.boot.statuses ).map( ( [ k, label ] ) => ( {
			label,
			onClick: () => actions.bulk( { dataset: { bulk: 'status', value: k } } ),
		} ) ) ),
		'bulk-delete': () => deleteForever( [ ...S.list.selected ] ),
		'clear-selection': () => {
			S.list.selected.clear();
			renderList();
		},

		// Ticket.
		back: () => go( '#/' ),
		'edit-subject': editSubject,
		canned: ( el ) => cannedMenu( el ),
		folder: ( el ) => run( async () => {
			const folder = el.dataset.folder;
			await updateTicket( { folder } );
			const labels = { inbox: __( 'Moved to inbox.', 'communitydesk' ), archive: __( 'Archived.', 'communitydesk' ), spam: __( 'Marked as spam.', 'communitydesk' ), trash: __( 'Moved to trash.', 'communitydesk' ) };
			toast( labels[ folder ] );
			if ( 'inbox' !== folder ) {
				go( '#/' );
			}
		} ),
		'delete-ticket': () => deleteForever( [ S.ticket.ticket.id ], () => go( '#/' ) ),
		step: ( el ) => {
			const idx = S.ids.indexOf( S.ticket.ticket.id ) + Number( el.dataset.step );
			if ( S.ids[ idx ] ) {
				go( '#/ticket/' + S.ids[ idx ] );
			}
		},
		attach: async () => {
			const files = await pickFiles( true );
			S.composer.files.push( ...files );
			renderComposerFiles();
		},
		'remove-file': ( el ) => {
			S.composer.files.splice( Number( el.dataset.index ), 1 );
			renderComposerFiles();
		},
		'submit-reply': submitReply,
		'toggle-section': ( el ) => {
			S.collapsed[ el.dataset.key ] = ! S.collapsed[ el.dataset.key ];
			renderTicketParts();
		},
		'me-menu': ( el ) => menu( el, [
			{ label: __( 'My profile', 'communitydesk' ), icon: 'pencil', onClick: () => run( profileModal ) },
			{ label: __( 'AI agent connection', 'communitydesk' ), icon: 'link', onClick: () => run( mcpModal ) },
		] ),
		'approve-email': ( el ) => run( async () => {
			S.ticket = await api( '/messages/' + el.dataset.id + '/approve', { method: 'POST' } );
			renderTicketParts();
			toast( __( 'The email was added to the ticket.', 'communitydesk' ) );
		} ),
		'discard-email': ( el ) => confirmBox( __( 'Delete email', 'communitydesk' ), __( 'The email and its files are deleted from the help desk. It stays in your mailbox.', 'communitydesk' ), async () => {
			S.ticket = await api( '/messages/' + el.dataset.id, { method: 'DELETE' } );
			renderTicketParts();
		} ),
		'mailbox-check': () => run( async () => {
			S.boot.mailbox = await api( '/mailbox/check', { method: 'POST' } );
			renderMailbox();
			toast( S.boot.mailbox.error || __( 'Mailbox checked.', 'communitydesk' ), !! S.boot.mailbox.error );
		} ),
		'mailbox-disconnect': () => confirmBox( __( 'Disconnect mailbox', 'communitydesk' ), __( 'Emails are no longer added to tickets. Your tickets stay as they are.', 'communitydesk' ), async () => {
			S.boot.mailbox = await api( '/mailbox', { method: 'DELETE' } );
			renderMailbox();
		} ),
		'mcp-setup': () => run( mcpModal ),
		'member-role': ( el ) => {
			const a = agentById( el.dataset.id );
			menu( el, Object.entries( roles() ).map( ( [ id, r ] ) => ( {
				label: r.label,
				description: r.description,
				checked: a.role === id,
				onClick: () => a.role !== id && run( async () => {
					applyTeamPayload( await api( '/members/' + a.id, { method: 'POST', data: { role: id } } ) );
					toast( sprintf( __( '%1$s is now %2$s.', 'communitydesk' ), a.name, r.label ) );
				} ),
			} ) ) );
		},
		'member-teams': ( el ) => {
			const a = agentById( el.dataset.id );
			menu( el, S.boot.teams.map( ( t ) => ( {
				label: t.name,
				checked: a.teams.includes( t.id ),
				onClick: () => {
					const teams = a.teams.includes( t.id ) ? a.teams.filter( ( id ) => id !== t.id ) : [ ...a.teams, t.id ];
					run( async () => applyTeamPayload( await api( '/members/' + a.id, { method: 'POST', data: { teams } } ) ) );
				},
			} ) ) );
		},
		'revoke-mcp': ( el ) => {
			const a = agentById( el.dataset.id );
			confirmBox( __( 'Revoke AI agent', 'communitydesk' ), sprintf( __( 'The AI agent of %s loses access right away. They can connect again with a new token.', 'communitydesk' ), a.name ), async () => {
				applyTeamPayload( await api( '/members/' + a.id + '/mcp', { method: 'DELETE' } ) );
				if ( a.id === S.boot.me.id ) {
					S.boot.me.mcp = null;
				}
				toast( __( 'Connection revoked.', 'communitydesk' ) );
			}, __( 'Revoke', 'communitydesk' ) );
		},
		copy: ( el ) => {
			navigator.clipboard.writeText( el.dataset.copy ).then( () => toast( __( 'Copied.', 'communitydesk' ) ) );
		},
		'add-tag': addTag,
		'remove-tag': ( el ) => run( () => updateTicket( { tags: S.ticket.ticket.tags.filter( ( t ) => t !== el.dataset.tag ) } ) ),
		'change-team': ( el ) => menu( el, [
			...S.boot.teams.map( ( t ) => ( { label: t.name, checked: t.id === S.ticket.ticket.team_id, onClick: () => run( () => updateTicket( { team_id: t.id } ) ) } ) ),
			{ sep: true },
			{ label: __( 'No team', 'communitydesk' ), onClick: () => run( () => updateTicket( { team_id: '' } ) ) },
		], { alignRight: true } ),
		'assign-me': () => run( () => updateTicket( { agent_id: S.boot.me.id } ) ),
		assign: ( el ) => menu( el, [
			...S.boot.agents.map( ( a ) => ( { label: a.name, checked: S.ticket.ticket.agent && a.id === S.ticket.ticket.agent.id, onClick: () => run( () => updateTicket( { agent_id: a.id } ) ) } ) ),
			{ sep: true },
			{ label: __( 'Unassign', 'communitydesk' ), onClick: () => run( () => updateTicket( { agent_id: 0 } ) ) },
		], { alignRight: true } ),
		follow: () => {
			const f = S.ticket.ticket.followers;
			const me = S.boot.me.id;
			run( () => updateTicket( { followers: f.includes( me ) ? f.filter( ( x ) => x !== me ) : [ ...f, me ] } ) );
		},
		'edit-followers': editFollowers,
		'change-requester': changeRequester,
		'add-cc': addCc,
		'remove-cc': ( el ) => run( () => updateTicket( { cc: S.ticket.ticket.cc.filter( ( e ) => e !== el.dataset.email ) } ) ),
		merge: mergeTicket,

		// Team.
		'add-member': addMember,
		'remove-member': ( el ) => {
			const a = agentById( el.dataset.id );
			/* translators: %s: name */
			confirmBox( __( 'Remove member', 'communitydesk' ), sprintf( __( '%s will lose access to the help desk. Their tickets become unassigned. The WordPress user is kept.', 'communitydesk' ), a.name ), async () => {
				applyTeamPayload( await api( '/members/' + a.id, { method: 'DELETE' } ) );
			}, __( 'Remove', 'communitydesk' ) );
		},
		'edit-team': ( el ) => editTeam( el.dataset.id ),
		'delete-team': ( el ) => {
			const team = teamById( el.dataset.id );
			/* translators: %s: team name */
			confirmBox( __( 'Delete team', 'communitydesk' ), sprintf( __( 'Delete the team %s? Tickets of this team keep their agent.', 'communitydesk' ), team.name ), async () => {
				applyTeamPayload( await api( '/teams', { method: 'POST', data: { teams: S.boot.teams.filter( ( t ) => t.id !== team.id ) } } ) );
			}, __( 'Delete', 'communitydesk' ) );
		},

		// Emails.
		'pick-email': ( el ) => {
			S.emailKey = el.dataset.key;
			renderEmails();
		},
		'toggle-html': toggleHtml,
		'insert-ph': ( el ) => insertPlaceholder( el.dataset.ph ),
		'save-email': () => run( async () => {
			S.emails = await api( '/emails/' + S.emailKey, { method: 'POST', data: emailFormValues() } );
			toast( __( 'Template saved.', 'communitydesk' ) );
			renderEmails();
		} ),
		'preview-email': previewEmail,
		'test-email': () => run( async () => {
			await api( '/emails/' + S.emailKey + '/test', { method: 'POST', data: emailFormValues() } );
			/* translators: %s: email address */
			toast( sprintf( __( 'Test email sent to %s.', 'communitydesk' ), S.boot.me.email ) );
		} ),
		'reset-email': () => {
			const tpl = S.emails.find( ( e ) => e.key === S.emailKey );
			confirmBox( __( 'Reset template', 'communitydesk' ), __( 'Replace the subject and body with the default text? Click Save template afterwards to keep it.', 'communitydesk' ), () => {
				tpl.subject = tpl.default.subject;
				tpl.body = tpl.default.body;
				renderEmails();
			}, __( 'Reset', 'communitydesk' ) );
		},

		// Canned replies.
		'pick-canned': ( el ) => {
			S.cannedId = el.dataset.id;
			showCanned();
		},
		'save-canned': () => saveCanned( false ),
		'delete-canned': () => confirmBox( __( 'Delete reply', 'communitydesk' ), __( 'Delete this canned reply?', 'communitydesk' ), () => saveCanned( true ), __( 'Delete', 'communitydesk' ) ),

		// Custom fields.
		'add-field-row': () => {
			const body = app.querySelector( '[data-region="fields"]' );
			body.insertAdjacentHTML( 'beforeend', fieldRowHtml( { key: '', label: '', type: 'text', options: [], on_form: 0, required: 0 }, body.children.length ) );
			const empty = app.querySelector( '[data-region="fields-empty"]' );
			if ( empty ) {
				empty.remove();
			}
			body.lastElementChild.querySelector( '[name=label]' ).focus();
		},
		'remove-field-row': ( el ) => el.closest( 'tr' ).remove(),
		'save-fields': saveFields,
		'pick-logo': () => {
			const frame = wp.media( { title: __( 'Choose logo', 'communitydesk' ), library: { type: 'image' }, multiple: false } );
			frame.on( 'select', () => {
				const file = frame.state().get( 'selection' ).first().toJSON();
				const preview = ( file.sizes && file.sizes.medium ) || file;
				app.querySelector( '[name=logo_id]' ).value = file.id;
				app.querySelector( '[data-region="logo-preview"]' ).innerHTML = `<img src="${ esc( preview.url ) }" alt="">`;
			} );
			frame.open();
		},
		'remove-logo': () => {
			app.querySelector( '[name=logo_id]' ).value = 0;
			app.querySelector( '[data-region="logo-preview"]' ).innerHTML = `<span class="cdesk-muted">${ esc( __( 'No logo', 'communitydesk' ) ) }</span>`;
		},
	};

	app.addEventListener( 'mousedown', ( e ) => {
		// Keep the text selection when using the editor toolbar.
		if ( e.target.closest( '.cdesk-fmt' ) ) {
			e.preventDefault();
		}
	} );

	app.addEventListener( 'click', ( e ) => {
		const fmt = e.target.closest( '.cdesk-fmt' );
		if ( fmt ) {
			formatCommand( fmt );
			return;
		}
		if ( e.target.closest( 'input, select, textarea, label, a[href]' ) ) {
			return;
		}
		const el = e.target.closest( '[data-act]' );
		if ( el && actions[ el.dataset.act ] && ! el.disabled ) {
			e.preventDefault();
			actions[ el.dataset.act ]( el );
		}
	} );

	// Modals live outside the app, the editor toolbar inside them needs the same handling.
	document.addEventListener( 'mousedown', ( e ) => {
		if ( e.target.closest( '.cdesk-modal .cdesk-fmt' ) ) {
			e.preventDefault();
		}
	} );
	document.addEventListener( 'click', ( e ) => {
		const fmt = e.target.closest( '.cdesk-modal .cdesk-fmt' );
		if ( fmt ) {
			formatCommand( fmt );
		}
	} );

	// Files dropped on the reply box are attached, not inserted into the text.
	const dropTarget = ( e ) => e.dataTransfer && Array.from( e.dataTransfer.types ).includes( 'Files' ) && e.target.closest( '[data-region="composer"]' );
	app.addEventListener( 'dragover', ( e ) => {
		const box = dropTarget( e );
		if ( box ) {
			e.preventDefault();
			box.classList.add( 'is-dragover' );
		}
	} );
	app.addEventListener( 'dragleave', ( e ) => {
		const box = e.target.closest( '[data-region="composer"]' );
		if ( box && ! box.contains( e.relatedTarget ) ) {
			box.classList.remove( 'is-dragover' );
		}
	} );
	app.addEventListener( 'drop', ( e ) => {
		const box = dropTarget( e );
		if ( ! box ) {
			return;
		}
		e.preventDefault();
		box.classList.remove( 'is-dragover' );
		const files = Array.from( e.dataTransfer.files );
		S.composer.files.push( ...files );
		renderComposerFiles();
		toast( sprintf( _n( '%d file attached.', '%d files attached.', files.length, 'communitydesk' ), files.length ) );
	} );

	let searchTimer;
	app.addEventListener( 'input', ( e ) => {
		if ( 'accent-picker' === e.target.dataset.input ) {
			app.querySelector( '[name=accent_color]' ).value = e.target.value;
		}
	} );

	app.addEventListener( 'input', ( e ) => {
		const el = e.target;
		if ( 'search' === el.dataset.input ) {
			clearTimeout( searchTimer );
			searchTimer = setTimeout( () => {
				S.list.search = el.value.trim();
				refreshList();
			}, 300 );
		}
	} );

	app.addEventListener( 'input', ( e ) => e.target.closest( '[data-editor="reply"]' ) && hashMenu() );
	app.addEventListener( 'keydown', ( e ) => e.target.closest( '[data-editor="reply"]' ) && hashKeys( e ) );

	app.addEventListener( 'focusin', ( e ) => {
		if ( e.target.closest( '[data-region="email-form"]' ) && e.target.matches( 'input[name=subject], textarea' ) ) {
			S.lastEmailFocus = e.target;
		} else if ( e.target.closest( '.cdesk-editor-area' ) ) {
			S.lastEmailFocus = null;
		}
	} );

	app.addEventListener( 'change', ( e ) => {
		const el = e.target;
		const input = el.dataset.input;
		if ( 'sort' === input ) {
			S.list.order = el.value;
			refreshList();
		} else if ( 'filter-value' === input ) {
			S.list.filters[ Number( el.dataset.index ) ].value = el.value.trim();
			refreshList();
		} else if ( 'select-row' === input ) {
			const id = Number( el.dataset.id );
			if ( el.checked ) {
				S.list.selected.add( id );
			} else {
				S.list.selected.delete( id );
			}
			renderList();
		} else if ( 'select-all' === input ) {
			S.list.data.tickets.forEach( ( t ) => ( el.checked ? S.list.selected.add( t.id ) : S.list.selected.delete( t.id ) ) );
			renderList();
		} else if ( 'field' === input ) {
			run( () => updateTicket( { [ el.dataset.field ]: el.value } ) );
		} else if ( 'custom' === input ) {
			run( () => updateTicket( { custom_fields: { ...S.ticket.ticket.custom_fields, [ el.dataset.key ]: el.value } } ) );
		} else if ( 'private' === input ) {
			S.composer.private = el.checked;
			app.querySelector( '[data-region="composer"]' ).classList.toggle( 'is-private', el.checked );
			app.querySelector( '[data-editor="reply"] .cdesk-editor-area' ).dataset.placeholder = el.checked ? __( 'Write a private note for your team', 'communitydesk' ) : __( 'Enter message', 'communitydesk' );
			const t = S.ticket.ticket;
			app.querySelector( '[data-input="reply-status"]' ).value = el.checked ? t.status : ( 'open' === t.status ? 'pending' : t.status );
		} else if ( 'member-auto' === input ) {
			run( async () => {
				applyTeamPayload( await api( '/members/' + el.dataset.id, { method: 'POST', data: { auto_assign: el.checked } } ) );
				toast( el.checked ? __( 'New tickets will be auto assigned to this member.', 'communitydesk' ) : __( 'Auto assign turned off.', 'communitydesk' ) );
			} );
		} else if ( 'mailbox-provider' === input ) {
			mailboxProvider();
		} else if ( 'mailbox-new' === input ) {
			run( async () => {
				S.boot.mailbox = await api( '/mailbox', { method: 'POST', data: { new_tickets: el.checked } } );
				toast( __( 'Settings saved.', 'communitydesk' ) );
			} );
		} else if ( 'field-type' === input ) {
			el.closest( 'tr' ).querySelector( '[name=options]' ).hidden = 'select' !== el.value;
		}
	} );

	app.addEventListener( 'keydown', ( e ) => {
		if ( ( e.metaKey || e.ctrlKey ) && 'Enter' === e.key && e.target.closest( '[data-editor="reply"]' ) ) {
			e.preventDefault();
			submitReply();
		}
	} );

	window.addEventListener( 'hashchange', route );

	/* ------------------------------------------------------------------ */
	/* Boot                                                               */
	/* ------------------------------------------------------------------ */

	/* ------------------------------------------------------------------ */
	/* Tooltips                                                           */
	/* ------------------------------------------------------------------ */

	// One tooltip for anything with a title, and for icon only buttons and links with an
	// aria-label. The title moves to data-tip so the slow native tooltip does not show too.
	const tip = document.createElement( 'div' );
	tip.className = 'cdesk-tip';
	tip.setAttribute( 'role', 'tooltip' );
	let tipFor = null;
	let tipTimer = null;

	function tipTarget( node ) {
		const el = node && node.closest ? node.closest( '[title], [data-tip], button[aria-label], a[aria-label]' ) : null;
		if ( ! el || ! el.closest( '.cdesk' ) || el.matches( '.cdesk-tip' ) ) {
			return null;
		}
		if ( el.hasAttribute( 'title' ) ) {
			el.dataset.tip = el.getAttribute( 'title' );
			el.removeAttribute( 'title' );
			// Keep the accessible name the title gave an icon only button.
			if ( ! el.hasAttribute( 'aria-label' ) && ! el.textContent.trim() ) {
				el.setAttribute( 'aria-label', el.dataset.tip );
			}
		}
		if ( ! el.dataset.tip && el.textContent.trim() ) {
			return null;
		}
		return ( el.dataset.tip || el.getAttribute( 'aria-label' ) ) ? el : null;
	}

	function showTip( el ) {
		clearTimeout( tipTimer );
		tipFor = el;
		tipTimer = setTimeout( () => {
			if ( tipFor !== el || ! el.isConnected ) {
				return;
			}
			tip.textContent = el.dataset.tip || el.getAttribute( 'aria-label' );
			if ( ! tip.isConnected ) {
				document.body.appendChild( tip );
			}
			tip.classList.remove( 'is-below' );
			tip.style.left = '0px';
			tip.style.top = '0px';
			const r = el.getBoundingClientRect();
			const t = tip.getBoundingClientRect();
			let top = r.top - t.height - 8;
			if ( top < 8 ) {
				top = r.bottom + 8;
				tip.classList.add( 'is-below' );
			}
			const left = Math.min( Math.max( 8, r.left + ( r.width / 2 ) - ( t.width / 2 ) ), window.innerWidth - t.width - 8 );
			tip.style.left = left + 'px';
			tip.style.top = top + 'px';
			tip.style.setProperty( '--arrow', ( r.left + ( r.width / 2 ) - left ) + 'px' );
			tip.classList.add( 'is-visible' );
		}, 250 );
	}

	function hideTip() {
		clearTimeout( tipTimer );
		tipFor = null;
		tip.classList.remove( 'is-visible' );
	}

	document.addEventListener( 'pointerover', ( e ) => {
		if ( 'touch' === e.pointerType ) {
			return;
		}
		const el = tipTarget( e.target );
		if ( el && el !== tipFor ) {
			showTip( el );
		} else if ( ! el && tipFor ) {
			hideTip();
		}
	} );
	document.addEventListener( 'focusin', ( e ) => {
		const el = e.target.matches && e.target.matches( ':focus-visible' ) ? tipTarget( e.target ) : null;
		if ( el ) {
			showTip( el );
		}
	} );
	document.addEventListener( 'focusout', hideTip );
	document.addEventListener( 'pointerdown', hideTip );
	document.addEventListener( 'scroll', hideTip, true );
	document.addEventListener( 'keydown', ( e ) => 'Escape' === e.key && hideTip() );

	/* ------------------------------------------------------------------ */
	/* Live updates                                                       */
	/* ------------------------------------------------------------------ */

	// Checks for new tickets and replies in the background. Every 30 seconds while the
	// tab is visible, every 2 minutes while hidden. A hidden tab stops checking after an
	// hour and starts again when it is shown. Errors stop it after 3 tries, an expired
	// session stops it at once.
	const live = { marker: 0, timer: null, failures: 0, stopped: false, hiddenSince: 0, unseen: 0, busy: false, title: document.title };

	function liveSchedule() {
		clearTimeout( live.timer );
		if ( live.stopped ) {
			return;
		}
		if ( document.hidden && live.hiddenSince && Date.now() - live.hiddenSince > 60 * 60 * 1000 ) {
			return;
		}
		live.timer = setTimeout( liveCheck, document.hidden ? 120000 : 30000 );
	}

	async function liveCheck() {
		if ( live.busy || live.stopped ) {
			return;
		}
		live.busy = true;
		try {
			const data = await api( '/activity', { params: { since: live.marker } } );
			live.failures = 0;
			// The first check only learns the marker. A deferred change keeps the old marker,
			// so it is picked up again on the next check.
			if ( ! live.marker || ! data.counts || liveApply( data ) ) {
				live.marker = data.marker;
			}
		} catch ( err ) {
			live.failures++;
			if ( live.failures >= 3 || 401 === err.status || 403 === err.status ) {
				live.stopped = true;
				toast( __( 'Live updates stopped. Reload the page to see new tickets.', 'communitydesk' ), true );
			}
		}
		live.busy = false;
		liveSchedule();
	}

	function liveApply( data ) {
		// Do not redraw under an open menu or while the person edits a field that would be redrawn.
		if ( document.querySelector( '.cdesk-menu' ) || ( document.activeElement && document.activeElement.closest( '[data-region="details"], [data-region="head"]' ) ) ) {
			return false;
		}
		setCounts( data.counts );
		const events = data.events || [];
		if ( events.length ) {
			const e = events[ 0 ];
			let text;
			if ( events.length > 1 ) {
				/* translators: %d: number of new messages */
				text = sprintf( __( '%d new messages from customers.', 'communitydesk' ), events.length );
			} else if ( 'ticket' === e.type ) {
				/* translators: 1: customer name, 2: subject */
				text = sprintf( __( 'New ticket from %1$s: %2$s', 'communitydesk' ), e.author, e.subject );
			} else {
				/* translators: 1: customer name, 2: subject */
				text = sprintf( __( 'New reply from %1$s on %2$s', 'communitydesk' ), e.author, e.subject );
			}
			toast( text );
			if ( document.hidden ) {
				live.unseen += events.length;
				document.title = '(' + live.unseen + ') ' + live.title;
			}
		}
		doAction( 'communitydesk.activity', data );
		if ( 'list' === S.route.name ) {
			run( loadList );
		} else if ( 'ticket' === S.route.name && S.ticket && data.changed.includes( S.ticket.ticket.id ) ) {
			const thread = app.querySelector( '[data-region="thread"]' );
			const atBottom = thread && thread.scrollHeight - thread.scrollTop - thread.clientHeight < 80;
			run( async () => {
				await reloadTicket();
				const fresh = app.querySelector( '[data-region="thread"]' );
				if ( fresh && atBottom ) {
					fresh.scrollTop = fresh.scrollHeight;
				}
			} );
		}
		return true;
	}

	document.addEventListener( 'visibilitychange', () => {
		if ( document.hidden ) {
			live.hiddenSince = Date.now();
			liveSchedule();
		} else {
			live.hiddenSince = 0;
			live.unseen = 0;
			document.title = live.title;
			if ( ! live.stopped ) {
				liveCheck();
			}
		}
	} );

	// Public helpers for add-ons, see docs/javascript-hooks.md.
	window.communitydesk = {
		api,
		toast,
		modal,
		menu,
		confirm: confirmBox,
		esc,
		go,
		reloadTicket: () => S.ticket && reloadTicket(),
		updateTicket: ( changes ) => updateTicket( changes ),
		get bootstrap() {
			return S.boot;
		},
		get ticket() {
			return S.ticket;
		},
	};

	// Start once every script is loaded, so add-ons that depend on this file have registered their hooks.
	function boot() {
		run( async () => {
			S.boot = await api( '/bootstrap' );
			Object.assign( actions, applyFilters( 'communitydesk.actions', {}, window.communitydesk ) );
			doAction( 'communitydesk.ready', S.boot, window.communitydesk );
			route();
			liveCheck();
			if ( S.boot.mailbox && S.boot.mailbox.error ) {
				toast( sprintf( __( 'The mailbox cannot be read: %s', 'communitydesk' ), S.boot.mailbox.error ), true );
			}
		} ).then( () => {
			if ( ! S.boot ) {
				app.innerHTML = `<div class="cdesk-empty">${ esc( __( 'The help desk could not be loaded.', 'communitydesk' ) ) }</div>`;
			}
		} );
	}
	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
}() );
