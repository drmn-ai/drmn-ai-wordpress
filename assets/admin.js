/* drmn.ai settings page. The page passes the provider catalog in doormanAiCatalog. */
// Mark the tab that the head script picked from the address (#chat or ?tab=chat) as the open one.
( function () {
	var root = document.documentElement;
	var id = root && root.getAttribute ? root.getAttribute( 'data-doorman-tab' ) : null;
	if ( ! id ) { return; }
	document.querySelectorAll( '#doorman-ai-tabs .nav-tab' ).forEach( function ( link ) {
		link.classList.toggle( 'nav-tab-active', link.getAttribute( 'data-tab' ) === id );
	} );
	var input = document.getElementById( 'doorman-ai-tab-input' );
	if ( input ) { input.value = id; }
} )();

( function () {
	var catalog = window.doormanAiCatalog || doormanAiCatalog;
	if ( ! catalog || ! catalog.chat ) { return; }

	function normalize( url ) {
		return String( url || '' ).trim().replace( /\/+$/, '' ).toLowerCase();
	}
	function isPresetBase( url ) {
		var value = normalize( url );
		return Object.keys( catalog.chat ).filter( function ( id ) { return id !== 'custom'; } ).some( function ( id ) {
			return catalog.chat[ id ] && normalize( catalog.chat[ id ].baseUrl ) === value;
		} );
	}
	function syncCustom( select ) {
		var row = select && select.closest ? select.closest( 'tr' ) : null;
		if ( ! row ) { return; }
		row.classList.toggle( 'is-custom', select.value === catalog.custom );
	}
	function fillSelect( select, models, selectedId ) {
		if ( ! select ) { return; }
		var row = select.closest( 'tr' );
		var input = row ? row.querySelector( '.doorman-custom' ) : null;
		while ( select.firstChild ) { select.removeChild( select.firstChild ); }
		( models || [] ).forEach( function ( model ) {
			var opt = document.createElement( 'option' );
			opt.value = model.id;
			opt.textContent = model.label;
			select.appendChild( opt );
		} );
		var custom = document.createElement( 'option' );
		custom.value = catalog.custom;
		custom.textContent = catalog.customLabel || 'Custom…';
		select.appendChild( custom );
		var known = ( models || [] ).some( function ( model ) { return model.id === selectedId; } );
		if ( known ) {
			select.value = selectedId;
		} else {
			select.value = catalog.custom;
			if ( input && selectedId && selectedId !== catalog.custom ) { input.value = selectedId; }
		}
		syncCustom( select );
		mirrorChoice( select );
	}
	function mirrorChoice( select ) {
		var row = select && select.closest ? select.closest( 'tr' ) : null;
		var hidden = row ? row.querySelector( '.doorman-preset-value' ) : null;
		if ( hidden ) { hidden.value = currentChoice( select ); }
	}
	function currentChoice( select ) {
		if ( ! select ) { return ''; }
		if ( select.value === catalog.custom ) {
			var row = select.closest( 'tr' );
			var input = row ? row.querySelector( '.doorman-custom' ) : null;
			return input ? input.value : '';
		}
		return select.value;
	}
	function updateKeyNote( spec ) {
		var before = document.getElementById( 'fd-key-before' );
		var after = document.getElementById( 'fd-key-after' );
		var link = document.getElementById( 'fd-key-console' );
		if ( before ) { before.textContent = spec.keyBefore || ''; }
		if ( after ) { after.textContent = spec.keyAfter || ''; }
		if ( link ) {
			if ( spec.console ) {
				link.hidden = false;
				link.href = spec.console;
				link.textContent = spec.consoleLabel || spec.console;
			} else {
				link.hidden = true;
			}
		}
	}
	function updateXaiWarning() {
		var warn = document.getElementById( 'fd-xai-base-warning' );
		var base = document.getElementById( 'fd-base_url' );
		if ( ! warn || ! base ) { return; }
		warn.hidden = normalize( base.value ) === normalize( catalog.xaiBase );
	}

	var chatSelect = document.getElementById( 'fd-chat_provider' );
	var baseInput = document.getElementById( 'fd-base_url' );
	var modelSelect = document.getElementById( 'fd-model-choice' );
	var advanced = document.getElementById( 'fd-chat-advanced' );
	var rememberedBase = chatSelect && chatSelect.value === 'custom' && baseInput ? baseInput.value : '';
	var rememberedModel = chatSelect && chatSelect.value === 'custom' ? currentChoice( modelSelect ) : '';

	function applyChatProvider() {
		if ( ! chatSelect ) { return; }
		var spec = catalog.chat[ chatSelect.value ] || catalog.chat.xai;
		if ( chatSelect.value === 'custom' ) {
			if ( baseInput && isPresetBase( baseInput.value ) && rememberedBase ) { baseInput.value = rememberedBase; }
			if ( advanced ) { advanced.open = true; }
			fillSelect( modelSelect, [], rememberedModel || currentChoice( modelSelect ) );
		} else {
			if ( baseInput && ! isPresetBase( baseInput.value ) ) { rememberedBase = baseInput.value; }
			if ( modelSelect && modelSelect.value === catalog.custom ) { rememberedModel = currentChoice( modelSelect ); }
			if ( baseInput ) { baseInput.value = spec.baseUrl; }
			if ( advanced ) { advanced.open = false; }
			fillSelect( modelSelect, spec.models, spec.defaultModel );
		}
		updateKeyNote( spec );
		updateXaiWarning();
	}
	if ( chatSelect ) { chatSelect.addEventListener( 'change', applyChatProvider ); }
	if ( baseInput ) {
		baseInput.addEventListener( 'input', function () {
			if ( chatSelect && chatSelect.value === 'custom' ) { rememberedBase = baseInput.value; }
			updateXaiWarning();
		} );
	}
	var modelCustom = document.getElementById( 'fd-model-custom' );
	if ( modelCustom ) {
		modelCustom.addEventListener( 'input', function () {
			if ( chatSelect && chatSelect.value === 'custom' ) { rememberedModel = modelCustom.value; }
		} );
	}

	var thinkSelect = document.getElementById( 'fd-deepgram_think_provider' );
	var thinkModel = document.getElementById( 'fd-deepgram_think_model-choice' );
	if ( thinkSelect ) {
		thinkSelect.addEventListener( 'change', function () {
			var spec = catalog.think[ thinkSelect.value ] || catalog.think.open_ai;
			fillSelect( thinkModel, spec.models, spec.defaultModel );
		} );
	}

	document.querySelectorAll( '.doorman-preset select' ).forEach( function ( select ) {
		var row = select.closest( 'tr' );
		var input = row ? row.querySelector( '.doorman-custom' ) : null;
		syncCustom( select );
		mirrorChoice( select );
		select.addEventListener( 'change', function () { syncCustom( select ); mirrorChoice( select ); } );
		if ( input ) { input.addEventListener( 'input', function () { mirrorChoice( select ); } ); }
	} );
	var settingsForm = chatSelect ? chatSelect.form : null;
	if ( settingsForm ) {
		settingsForm.addEventListener( 'submit', function () {
			document.querySelectorAll( '.doorman-preset select' ).forEach( mirrorChoice );
		} );
	}

	function bindOff( boxId, selector ) {
		var box = document.getElementById( boxId );
		var root = document.querySelector( selector );
		if ( ! box || ! root ) { return; }
		var apply = function () { root.classList.toggle( 'is-off', ! box.checked ); };
		box.addEventListener( 'change', apply );
		apply();
	}
	bindOff( 'fd-chat_enabled', '.doorman-chat' );
	bindOff( 'fd-voice_enabled', '.doorman-voice' );

	var voiceSelect = document.getElementById( 'fd-voice_provider' );
	var voiceRoot = document.querySelector( '.doorman-voice' );
	function applyVoice() {
		if ( ! voiceRoot ) { return; }
		var chosen = voiceSelect ? voiceSelect.value : 'xai';
		[ 'xai', 'openai', 'gemini', 'deepgram', 'vapi' ].forEach( function ( id ) {
			voiceRoot.classList.toggle( 'is-' + id, id === chosen );
		} );
		updateXaiWarning();
	}
	if ( voiceSelect ) { voiceSelect.addEventListener( 'change', applyVoice ); }
	applyVoice();

	var preview = catalog.preview || null;
	var playing = null;
	var pending = null;
	var previewRun = 0;
	function stopPlaying() {
		if ( ! playing ) { return; }
		playing.audio.pause();
		playing.button.textContent = preview.play;
		playing.status.textContent = '';
		playing = null;
	}
	// One sample at a time. Starting another, or changing a voice or the voice provider, stops the
	// one playing and drops a request still on its way, so a late answer never plays.
	function cancelPreview() {
		++previewRun;
		if ( pending ) {
			if ( pending.controller ) { pending.controller.abort(); }
			if ( pending.close ) { pending.close(); }
			pending.button.disabled = false;
			pending.button.textContent = preview.play;
			pending.status.textContent = '';
			pending = null;
		}
		stopPlaying();
	}
	// The OpenAI admin sample is a one-shot text request. It never opens the widget or a microphone.
	function openaiSample( grant, voice, state ) {
		return new Promise( function ( resolve, reject ) {
			if ( ! window.WebSocket || ! grant || typeof grant.model !== 'string' || ! /^gpt-realtime-[A-Za-z0-9.-]{1,64}$/.test( grant.model ) ||
				typeof grant.text !== 'string' || typeof grant.token !== 'string' || ! /^ek_[A-Za-z0-9._~-]{8,509}$/.test( grant.token ) ) {
				reject( new Error( 'Realtime sample unavailable' ) );
				return;
			}
			var socket = new window.WebSocket( 'wss://api.openai.com/v1/realtime?model=' + encodeURIComponent( grant.model ), [ 'realtime', 'openai-insecure-api-key.' + grant.token ] );
			var timer = setTimeout( function () { finish(); }, 20000 );
			var done = false, started = false, responseId = '', length = 0, chunks = [];
			function finish( source ) {
				if ( done ) { return; }
				done = true;
				clearTimeout( timer );
				try { socket.close(); } catch ( error ) { /* Already closed. */ }
				if ( source ) { resolve( source ); } else { reject( new Error( 'Realtime sample unavailable' ) ); }
			}
			function wave() {
				var bytes = new Uint8Array( 44 + length ), header = new DataView( bytes.buffer );
				function tag( offset, value ) {
					for ( var j = 0; j < value.length; ++j ) { bytes[offset + j] = value.charCodeAt( j ); }
				}
				tag( 0, 'RIFF' ); header.setUint32( 4, 36 + length, true );
				tag( 8, 'WAVEfmt ' ); header.setUint32( 16, 16, true );
				header.setUint16( 20, 1, true ); header.setUint16( 22, 1, true );
				header.setUint32( 24, 24000, true ); header.setUint32( 28, 48000, true );
				header.setUint16( 32, 2, true ); header.setUint16( 34, 16, true );
				tag( 36, 'data' ); header.setUint32( 40, length, true );
				var offset = 44, encoded = '';
				chunks.forEach( function ( chunk ) {
					for ( var j = 0; j < chunk.length; ++j ) { bytes[offset++] = chunk.charCodeAt( j ); }
				} );
				for ( var i = 0; i < bytes.length; i += 24576 ) {
					encoded += btoa( String.fromCharCode.apply( null, bytes.subarray( i, i + 24576 ) ) );
				}
				return 'data:audio/wav;base64,' + encoded;
			}
			state.close = function () { finish(); };
			socket.addEventListener( 'error', function () { finish(); } );
			socket.addEventListener( 'close', function () { finish(); } );
			socket.addEventListener( 'message', function ( message ) {
				if ( done ) { return; }
				try {
					if ( typeof message.data !== 'string' || message.data.length > 2700000 ) { finish(); return; }
					var event = JSON.parse( message.data );
					if ( event.type === 'session.created' && ! started ) {
						started = true;
						socket.send( JSON.stringify( { type: 'response.create', response: {
							conversation: 'none', output_modalities: [ 'audio' ], max_output_tokens: 256, tool_choice: 'none',
							instructions: 'Read the user message verbatim as a voice sample. Do not add or answer anything.',
							input: [ { type: 'message', role: 'user', content: [ { type: 'input_text', text: grant.text } ] } ],
							audio: { output: { voice: voice, format: { type: 'audio/pcm', rate: 24000 } } }
						} } ) );
					} else if ( event.type === 'response.created' && started && ! responseId && event.response && typeof event.response.id === 'string' ) {
						responseId = event.response.id;
					} else if ( event.type === 'response.output_audio.delta' && responseId && event.response_id === responseId ) {
						if ( typeof event.delta !== 'string' || ! /^[A-Za-z0-9+/]+={0,2}$/.test( event.delta ) ) { finish(); return; }
						var chunk = atob( event.delta );
						length += chunk.length;
						if ( length > 1999956 ) { finish(); return; }
						chunks.push( chunk );
					} else if ( event.type === 'response.done' && responseId && event.response && event.response.id === responseId ) {
						finish( event.response.status === 'completed' && length && length % 2 === 0 ? wave() : '' );
					} else if ( event.type === 'error' ) { finish(); }
				} catch ( error ) { finish(); }
			} );
		} );
	}
	document.querySelectorAll( '.doorman-play' ).forEach( function ( button ) {
		var row = button.closest( 'tr' );
		var select = row ? row.querySelector( 'select' ) : null;
		var status = row ? row.querySelector( '.doorman-play-status' ) : null;
		var readyOpenAI = null;
		if ( ! preview || ! select || ! status || ! window.fetch ) { button.hidden = true; return; }
		function say( text, error ) {
			status.textContent = text;
			status.classList.toggle( 'is-error', !! error );
		}
		button.addEventListener( 'click', function () {
			if ( ( playing && playing.button === button ) || ( pending && pending.button === button ) ) { cancelPreview(); return; }
			cancelPreview();
			var run = previewRun;
			var voice = String( currentChoice( select ) || '' ).trim();
			if ( ! voice ) { say( preview.failed, true ); return; }
			var body = new FormData();
			body.append( 'action', preview.action );
			body.append( '_ajax_nonce', preview.nonce );
			body.append( 'provider', button.getAttribute( 'data-provider' ) || '' );
			body.append( 'voice', voice );
			var controller = window.AbortController ? new AbortController() : null;
			pending = { button: button, status: status, controller: controller };
			button.disabled = true;
			say( preview.loading, false );
			var state = pending;
			var openai = button.getAttribute( 'data-provider' ) === 'openai';
			var load = openai && readyOpenAI && readyOpenAI.voice === voice
				? Promise.resolve( { success: true, data: { cached: readyOpenAI.source } } )
				: fetch( preview.url, { method: 'POST', body: body, credentials: 'same-origin', signal: controller ? controller.signal : undefined } )
					.then( function ( response ) { return response.json(); } );
			load.then( async function ( answer ) {
					if ( run !== previewRun ) { return; }
					if ( ! answer || ! answer.success || ! answer.data ) {
						pending = null;
						button.disabled = false;
						say( ( answer && answer.data && answer.data.message ) || preview.failed, true );
						return;
					}
					var source;
					if ( openai && answer.data.realtime ) {
						button.disabled = false;
						button.textContent = preview.stop;
						source = await openaiSample( answer.data.realtime, voice, state );
						if ( run !== previewRun ) { return; }
						readyOpenAI = { voice: voice, source: source };
					} else {
						source = answer.data.cached || ( answer.data.url ? answer.data.url : 'data:' + answer.data.type + ';base64,' + answer.data.audio );
					}
					pending = null;
					button.disabled = false;
					var audio = new Audio( source );
					playing = { audio: audio, button: button, status: status };
					audio.addEventListener( 'ended', function () { if ( playing && playing.audio === audio ) { stopPlaying(); } } );
					audio.addEventListener( 'error', function () {
						if ( ! playing || playing.audio !== audio ) { return; }
						stopPlaying();
						say( preview.failed, true );
					} );
					button.textContent = preview.stop;
					say( preview.playing + ': ' + voice, false );
					var started = audio.play();
					if ( started && started.catch ) {
						started.catch( function () {
							if ( ! playing || playing.audio !== audio ) { return; }
							stopPlaying();
							say( preview.blocked, true );
						} );
					}
				} )
				.catch( function () {
					if ( run !== previewRun ) { return; }
					pending = null;
					button.disabled = false;
					button.textContent = preview.play;
					say( preview.failed, true );
				} );
		} );
		function voiceChanged() {
			if ( ( playing && playing.button === button ) || ( pending && pending.button === button ) ) { cancelPreview(); }
			if ( status.classList.contains( 'is-error' ) ) { say( '', false ); }
		}
		select.addEventListener( 'change', voiceChanged );
		var custom = row.querySelector( '.doorman-custom' );
		if ( custom ) { custom.addEventListener( 'input', voiceChanged ); }
	} );
	if ( voiceSelect ) { voiceSelect.addEventListener( 'change', cancelPreview ); }
	if ( window.addEventListener ) { window.addEventListener( 'pagehide', cancelPreview ); }

	var nav = document.getElementById( 'doorman-ai-tabs' );
	var toggle = document.querySelector( '.drmn-nav-toggle' );
	if ( !nav || !toggle ) return;
	const links = document.querySelectorAll( '#doorman-ai-tabs [data-tab], .drmn-play-tabs [data-tab]' );
	const play = Array.from( document.querySelectorAll( '.drmn-play-tabs [data-tab]' ), el => el.dataset.tab );
	const tabs = Array.from( links, el => el.dataset.tab );
	const tabInput = document.getElementById( 'doorman-ai-tab-input' );
	function collapseMenu() { toggle.setAttribute( 'aria-expanded', 'false' ); }
	function focusSetting( field ) {
		const input = document.getElementById( 'fd-' + field );
		if ( !input || !input.getClientRects().length ) return;
		const row = input.closest( 'tr' ) || input;
		row.classList.add( 'drmn-target' );
		input.addEventListener( 'blur', () => row.classList.remove( 'drmn-target' ), { once: true } );
		input.focus( { preventScroll: true } );
		row.scrollIntoView( { block: 'center' } );
	}
	function showTab( id, updateUrl ) {
		if ( !tabs.includes( id ) ) id = 'overview';
		document.documentElement.dataset.doormanTab = id;
		links.forEach( link => {
			const sidebar = nav.contains( link );
			const active = link.dataset.tab === ( sidebar && play.includes( id ) ? 'playground' : id );
			if ( active && sidebar ) toggle.querySelector( 'strong' ).textContent = link.querySelector( '.drmn-nav-label' ).textContent;
			link.classList.toggle( 'nav-tab-active', active );
			if ( active ) link.setAttribute( 'aria-current', 'page' );
			else link.removeAttribute( 'aria-current' );
		} );
		tabInput.value = id;
		if ( updateUrl ) {
			const url = new URL( location.href );
			url.searchParams.set( 'tab', id );
			url.hash = id;
			history.replaceState( null, '', url );
		}
		document.dispatchEvent( new CustomEvent( 'drmn-section', { detail: id } ) );
	}
	for ( const link of document.querySelectorAll( '.drmn-editor [data-tab], .drmn-editor [data-section]' ) ) {
		link.addEventListener( 'click', event => {
			if ( event.button || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey ) return;
			event.preventDefault();
			const field = link.dataset.field;
			showTab( link.dataset.tab || link.dataset.section, !field );
			collapseMenu();
			if ( field ) {
				history.pushState( null, '', link.href );
				focusSetting( field );
				return;
			}
			if ( toggle.offsetWidth && nav.contains( link ) ) toggle.focus( { preventScroll: true } );
			if ( !link.closest( '.drmn-play-tabs' ) ) document.querySelector( '.drmn-editor' ).scrollIntoView( { block: 'start' } );
		} );
	}
	function followAddress() {
		const hash = location.hash.slice( 1 );
		const edit = Array.from( document.querySelectorAll( '.drmn-configure[data-field]' ) ).find( link => 'fd-' + link.dataset.field === hash );
		if ( edit ) {
			showTab( edit.dataset.section, false );
			focusSetting( edit.dataset.field );
			return;
		}
		const tab = tabs.includes( hash ) ? hash : new URL( location.href ).searchParams.get( 'tab' );
		if ( tabs.includes( tab ) ) showTab( tab, false );
	}
	window.addEventListener( 'popstate', followAddress );
	window.addEventListener( 'hashchange', followAddress );
	document.querySelector( '[data-voice-jump]' )?.addEventListener( 'click', event => {
		event.preventDefault();
		document.getElementById( 'doorman-voice-calls' ).scrollIntoView( { block: 'start' } );
	} );
	document.querySelectorAll( '[data-text-mirror]' ).forEach( mirror => {
		const source = document.getElementById( 'fd-' + mirror.dataset.textMirror );
		if ( !source ) return;
		mirror.readOnly = false;
		mirror.value = source.value;
		source.addEventListener( 'input', () => { mirror.value = source.value; } );
		mirror.addEventListener( 'input', () => {
			source.value = mirror.value;
			source.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		} );
	} );
	document.querySelectorAll( '[data-sync]' ).forEach( mirror => {
		const source = document.getElementById( 'fd-' + mirror.dataset.sync );
		if ( !source ) return;
		const sync = () => { mirror.checked = source.checked; };
		sync();
		source.addEventListener( 'change', sync );
		mirror.addEventListener( 'change', () => {
			source.checked = mirror.checked;
			source.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		} );
		mirror.disabled = false;
	} );
	const period = document.getElementById( 'drmn-period' );
	period?.addEventListener( 'change', () => {
		document.querySelectorAll( '.drmn-choices[data-days]' ).forEach( row => {
			row.hidden = row.dataset.days !== period.value;
		} );
	} );
	const filterControl = document.getElementById( 'drmn-filter' );
	function filterIntegrations() {
		const filter = filterControl.value;
		document.querySelectorAll( '.drmn-integration-group' ).forEach( card => {
			for ( const row of card.querySelectorAll( '.drmn-integration' ) ) {
				const state = row.dataset.state;
				const group = [ 'enabled', 'configured', 'detected' ].includes( state ) ? 'configured' : state === 'planned' ? 'planned' : 'setup';
				row.hidden = filter !== 'all' && filter !== group;
			}
			card.hidden = !card.querySelector( '.drmn-integration:not([hidden])' );
		} );
	}
	if ( filterControl ) {
		filterControl.addEventListener( 'change', filterIntegrations );
		filterIntegrations();
		const calendarNotice = document.querySelector( '#drmn-cap-calendar-booking .notice' );
		if ( calendarNotice ) {
			filterControl.value = 'all';
			filterIntegrations();
			calendarNotice.closest( 'details' ).open = true;
			calendarNotice.scrollIntoView( { block: 'center' } );
		}
		// Native form validation must be able to reach a filtered or collapsed control.
		filterControl.form.addEventListener( 'invalid', event => {
			const details = event.target.closest( '.drmn-integration details' );
			if ( !details ) return;
			showTab( 'integrations', true );
			filterControl.value = 'all';
			filterIntegrations();
			details.open = true;
		}, true );
	}
	// Switch sections in place when the settings form is already open. Let WordPress
	// handle other views and modified clicks (for example, opening a new tab).
	function jumpToSection( event ) {
		if ( event.defaultPrevented || event.button || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey ) { return; }
		var link = event.target.closest( 'a[href]' );
		if ( ! link ) { return; }
		// On phones the parent expands the native menu. Only its shortcuts navigate.
		var drawer = document.querySelector( '#wpwrap.wp-responsive-open #wp-admin-bar-menu-toggle' );
		if ( drawer && link.classList.contains( 'menu-top' ) ) { return; }
		var url = new URL( link.href );
		if ( url.origin !== location.origin || url.pathname !== location.pathname ||
			url.searchParams.get( 'page' ) !== 'doorman-ai' || url.searchParams.has( 'view' ) ) { return; }
		var tab = url.searchParams.get( 'tab' );
		var target = document.getElementById( url.hash.slice( 1 ) || 'drmn-settings' );
		if ( ! target ) { return; }
		event.preventDefault();
		if ( drawer ) { drawer.click(); }
		collapseMenu();
		if ( target.id === 'doorman-connected' || target.id === 'drmn-settings' ) { tab = 'overview'; }
		if ( target.id === 'doorman-voice-calls' ) { tab = 'voice'; }
		if ( tab ) { showTab( tab, false ); }
		if ( target.id === 'doorman-ai-tabs' ) {
			( toggle.offsetWidth ? toggle : target.querySelector( '.nav-tab-active' ) ).focus( { preventScroll: true } );
			target = document.querySelector( '.drmn-editor' );
		} else if ( target.id === 'doorman-connected' ) {
			target.querySelector( '[data-launch]' ).focus( { preventScroll: true } );
		} else {
			target.focus( { preventScroll: true } );
		}
		// A keyboard-opened WordPress menu otherwise remains over the form until a mouseout.
		if ( event.detail === 0 ) { event.currentTarget.classList.remove( 'hover' ); }
		target.scrollIntoView( { block: 'start', behavior: 'instant' } );
		history.replaceState( history.state, '', url.href );
	}
	document.getElementById( 'wp-admin-bar-drmn-ai' )?.addEventListener( 'click', jumpToSection );
	document.getElementById( 'toplevel_page_drmn-ai' )?.addEventListener( 'click', jumpToSection );
	nav?.addEventListener( 'click', jumpToSection );
	// A user may follow a tab link while WordPress is still loading the footer scripts.
	const hash = location.hash.slice( 1 );
	showTab( tabs.includes( hash ) ? hash : document.documentElement.dataset.doormanTab, false );
	if ( hash.startsWith( 'fd-' ) ) followAddress();
	updateXaiWarning();
} )();
