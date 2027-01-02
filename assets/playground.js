/* global ajaxurl, wp */
( () => {
	'use strict';
	const root = document.querySelector( '.drmn-play' );
	if ( ! root ) return;
	const { __ } = wp.i18n;
	const get = selector => root.querySelector( selector );
	const errors = {
		invalid: __( 'Check the message, draft length and selected models.', 'drmn-ai' ),
		key: __( 'Save a chat key in Models first.', 'drmn-ai' ),
		busy: __( 'Another test is running. Try again shortly.', 'drmn-ai' ),
		limit: __( 'Daily test allowance reached.', 'drmn-ai' ),
		voice: __( 'Enable voice and save a voice provider first.', 'drmn-ai' ),
		denied: __( 'Reload the page and sign in again.', 'drmn-ai' )
	};
	function draft() {
		const fields = {};
		if ( get( '[value="draft"]' ).checked ) {
			for ( const key of [ 'assistant_name', 'instructions', 'business' ] ) {
				const field = document.querySelector( '.drmn-content > form [name$="[' + key + ']"]' );
				if ( field ) fields[ key ] = field.value;
			}
		}
		return fields;
	}
	// Freeze the selected draft for the entire five-step visit.
	get( '#dai-shop' )?.addEventListener( 'drmn-draft', event => Object.assign( event.detail, draft() ) );
	async function request( input, signal ) {
		const response = await fetch( ajaxurl, {
			method: 'POST', signal, mode: 'same-origin', redirect: 'error', cache: 'no-store',
			body: new URLSearchParams( {
				action: 'drmn_local_test', nonce: root.dataset.nonce, request: JSON.stringify( input )
			} )
		} );
		const result = await response.json();
		if ( ! result.success ) throw Error( errors[ result.data ] || __( 'Test failed. Check provider settings and try again.', 'drmn-ai' ) );
		return result.data;
	}
	const inspect = document.querySelector( '[data-inspect]' );
	inspect?.addEventListener( 'click', async () => {
		const result = document.querySelector( '.drmn-context' );
		inspect.disabled = true;
		try {
			result.textContent = ( await request( { op: 'knowledge' } ) ).context;
		} catch ( error ) {
			result.textContent = error.message;
		} finally {
			inspect.disabled = false;
		}
	} );
	function line( target, user, text, append = false ) {
		const log = get( target );
		if ( append && log.lastChild ) log.lastChild.textContent += text;
		else {
			const p = document.createElement( 'p' );
			p.className = user ? 'is-user' : 'is-reply';
			p.textContent = text;
			log.append( p );
		}
		log.scrollTop = log.scrollHeight;
	}

	let history = [], generation = 0;
	const chat = get( '[data-chat]' );
	const channel = get( '[data-channel]' );
	function reset() {
		generation++;
		history = [];
		get( '[data-thread]' ).replaceChildren();
		chat.reset();
		chat.querySelector( '[role=status]' ).textContent = '';
	}
	get( '[data-reset]' ).onclick = reset;
	channel.onchange = reset;
	chat.onsubmit = async event => {
		event.preventDefault();
		const field = chat.querySelector( 'textarea' );
		const button = chat.querySelector( 'button' );
		const status = chat.querySelector( '[role=status]' );
		const message = field.value.trim();
		const current = generation;
		if ( ! message || button.disabled ) return;
		button.disabled = true;
		status.textContent = __( 'Waiting for a reply…', 'drmn-ai' );
		line( '[data-thread]', true, message );
		try {
			const { answer } = await request( { op: 'conversation', channel: channel.value, message, history, changes: draft() } );
			if ( current !== generation ) return;
			history.push( { role: 'user', content: message }, { role: 'assistant', content: Array.from( answer ).slice( 0, 4000 ).join( '' ) } );
			history = history.slice( -8 );
			line( '[data-thread]', false, answer );
			if ( field.value.trim() === message ) field.value = '';
			status.textContent = '';
		} catch ( error ) {
			if ( current === generation ) status.textContent = error.message;
		} finally {
			button.disabled = false;
		}
	};
	get( '[data-compare]' )?.addEventListener( 'submit', async event => {
		event.preventDefault();
		const form = event.currentTarget;
		const status = form.querySelector( '[role=status]' );
		const models = Array.from( form.querySelectorAll( 'input' ), field => field.value.trim() );
		const message = form.querySelector( 'textarea' ).value.trim();
		const changes = draft();
		const button = form.querySelector( 'button' );
		if ( ! message || button.disabled ) return;
		if ( models[ 0 ] === models[ 1 ] ) {
			status.textContent = __( 'Choose two different models.', 'drmn-ai' );
			return;
		}
		const results = get( '[data-results]' );
		results.replaceChildren();
		button.disabled = true;
		status.textContent = __( 'Comparing…', 'drmn-ai' );
		const current = results.appendChild( document.createElement( 'div' ) );
		for ( const model of models ) {
			if ( ! current.isConnected ) break;
			const output = model === models[ 0 ] ? current : results.appendChild( document.createElement( 'div' ) );
			const title = document.createElement( 'strong' );
			title.textContent = model;
			output.append( title );
			const start = performance.now();
			try {
				const { answer } = await request( { op: 'compare', changes, message, model } );
				title.textContent += ' · ' + ( ( performance.now() - start ) / 1000 ).toFixed( 1 ) + ' s';
				output.appendChild( document.createElement( 'p' ) ).textContent = answer;
			} catch ( error ) {
				output.appendChild( document.createElement( 'p' ) ).textContent = error.message;
			}
		}
		button.disabled = false;
		status.textContent = '';
	} );

	let call;
	const start = get( '[data-call-start]' );
	const form = get( '[data-call]' );
	const notice = get( '[data-call-status]' );
	const stop = get( '[data-stop]' );
	const mute = get( '[data-mute]' );
	function end( reason = '' ) {
		call?.close();
		call = undefined;
		if ( ! start ) return;
		form.hidden = stop.hidden = true;
		start.hidden = false;
		notice.textContent = reason;
	}
	function connect( microphone ) {
		if ( call ) return;
		const changes = draft();
		start.hidden = true;
		stop.hidden = false;
		mute.hidden = ! microphone;
		mute.setAttribute( 'aria-pressed', 'false' );
		mute.textContent = __( 'Mute', 'drmn-ai' );
		get( '[data-transcript]' ).replaceChildren();
		notice.textContent = __( 'Connecting…', 'drmn-ai' );
		call = window.drmnTestCall( {
			mode: 'published', data: { settings: { voice_provider: root.dataset.provider } },
			worklet: root.dataset.worklet,
			preview: ( action, signal ) => action === 'session' ? request( { op: 'voice', changes }, signal ) : Promise.resolve( { pages: [] } )
		}, microphone, {
			ready: () => {
				form.hidden = false;
				notice.textContent = __( 'Connected', 'drmn-ai' );
			},
			line: ( entry, append ) => line( '[data-transcript]', entry.user, entry.text, append ),
			end: reason => queueMicrotask( () => end( reason ) )
		} );
	}
	if ( start ) {
		get( '[data-speak]' ).onclick = () => connect( true );
		get( '[data-type]' ).onclick = () => connect( false );
		stop.onclick = () => end();
		mute.onclick = () => {
			const muted = mute.getAttribute( 'aria-pressed' ) === 'false';
			call?.mute( muted );
			mute.setAttribute( 'aria-pressed', String( muted ) );
			mute.textContent = muted ? __( 'Unmute', 'drmn-ai' ) : __( 'Mute', 'drmn-ai' );
		};
		form.onsubmit = event => {
			event.preventDefault();
			call?.say( form.querySelector( 'input' ).value );
			form.reset();
		};
		document.addEventListener( 'drmn-section', event => {
			if ( event.detail !== 'play-voice' ) end();
		} );
	}
	root.querySelectorAll( '[name="drmn-mode"]' ).forEach( radio => radio.onchange = () => {
		reset();
		end();
		get( '[data-results]' )?.replaceChildren();
	} );
} )();
