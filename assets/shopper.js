/* global wp, ajaxurl */
( function () {
	'use strict';
	const root = document.getElementById( 'dai-shop' );
	if ( ! root ) return;
	const { __ } = wp.i18n;
	const el = id => root.querySelector( '#dai-' + id );
	const profiles = Array.from( root.querySelectorAll( '[data-profile]' ) );
	const profileName = id => profiles.find( item => item.dataset.profile === id ).querySelector( 'strong' ).textContent;
	const topics = { answer: __( 'Answer quality', 'doorman-ai' ), confidence: __( 'Visitor confidence', 'doorman-ai' ), nextStep: __( 'Next step', 'doorman-ai' ) };
	const labels = { clear: __( 'Clear', 'doorman-ai' ), partial: __( 'Partial', 'doorman-ai' ), missing: __( 'Missing', 'doorman-ai' ) };
	const errors = {
		account: __( 'Connection revoked. Reconnect to start a visit.', 'doorman-ai' ),
		key: __( 'Save an AI key in Chat & Voice first.', 'doorman-ai' ),
		expired: __( 'The link or visit expired, or the model changed. Start again.', 'doorman-ai' ),
		denied: __( 'Reload the settings page and sign in again.', 'doorman-ai' ),
		busy: __( 'Another step is in progress. Wait a moment and retry.', 'doorman-ai' ),
		input: __( 'Choose a profile and enter a public goal.', 'doorman-ai' ),
		service: __( 'Could not reach drmn.ai. Other plugin features are unaffected.', 'doorman-ai' ),
		limit: __( 'The separate daily limit of 100 shopper steps has been reached.', 'doorman-ai' ),
		provider: __( 'Your AI provider did not return a complete answer. Check the configured model and retry.', 'doorman-ai' ),
		storage: __( 'Cannot save the temporary visit or connection. Check WordPress storage.', 'doorman-ai' )
	};
	let visit, stopped, pending, checking, expiration, running = false;
	const status = text => { el( 'status' ).textContent = text; };
	function connected( on ) {
		el( 'on' ).hidden = ! on;
		el( 'off' ).hidden = on;
		el( 'pair' ).hidden = true;
		el( 'connect' ).hidden = false;
		if ( ! on ) reset();
		pending = false;
	}
	function reset() {
		clearTimeout( expiration );
		visit = null;
		el( 'results' ).hidden = true;
		el( 'turns' ).replaceChildren();
		el( 'review' ).replaceChildren();
		el( 'caption' ).textContent = '';
	}
	async function send( op, extra = {} ) {
		const response = await fetch( ajaxurl, {
			method: 'POST', credentials: 'same-origin', cache: 'no-store', redirect: 'error',
			body: new URLSearchParams( { action: 'doorman_ai_shopper', nonce: root.dataset.nonce, op, ...extra } )
		} );
		const out = await response.json();
		if ( ! response.ok || ! out.success ) throw new Error( out.data );
		return out.data;
	}
	function failed( e ) {
		if ( e.message === 'account' ) connected( false );
		status( errors[ e.message ] || __( 'The step was interrupted. Check your connection and retry.', 'doorman-ai' ) );
	}
	el( 'connect' ).onclick = async () => {
		el( 'connect' ).disabled = true;
		try {
			const { pair } = await send( 'connect' );
			el( 'pair' ).querySelector( 'code' ).textContent = pair.slice( 0, 10 ).toUpperCase();
			el( 'open' ).href = 'https://app.drmn.ai/wordpress?pair=' + encodeURIComponent( pair );
			el( 'pair' ).hidden = false;
			el( 'connect' ).hidden = true;
			status( '' );
		} catch ( e ) { failed( e ); }
		finally { el( 'connect' ).disabled = false; }
	};
	el( 'open' ).onclick = () => { pending = true; };
	async function check() {
		if ( checking ) return;
		checking = true;
		try {
			const result = await send( 'check' );
			if ( result.connected ) {
				connected( true );
				status( __( 'Connected. Choose a visitor to begin.', 'doorman-ai' ) );
			} else status( __( 'Waiting for approval. Return here after connecting.', 'doorman-ai' ) );
		} catch ( e ) {
			if ( e.message === 'expired' ) connected( false );
			failed( e );
		} finally { checking = false; }
	}
	el( 'check' ).onclick = check;
	window.addEventListener( 'focus', () => { if ( pending ) check(); } );
	el( 'disconnect' ).onclick = async () => {
		if ( ! window.confirm( __( 'Disconnect this installation and clear your current visit? Other plugin features will keep working.', 'doorman-ai' ) ) ) return;
		try {
			const result = await send( 'disconnect' );
			connected( false );
			status( result.removed ? __( 'Disconnected.', 'doorman-ai' ) : __( 'Disconnected locally. Revoke the remote link under your account at app.drmn.ai/wordpress.', 'doorman-ai' ) );
		} catch ( e ) { failed( e ); }
	};
	for ( const button of profiles ) button.onclick = () => {
		for ( const item of profiles ) item.setAttribute( 'aria-pressed', String( item === button ) );
		el( 'goal' ).value = button.dataset.goal;
	};
	function add( parent, tag, text = '', cls = '' ) {
		const node = document.createElement( tag );
		node.textContent = text;
		node.className = cls;
		parent.append( node );
		return node;
	}
	const advice = f => f.status === 'clear' ? __( 'What works', 'doorman-ai' ) : __( 'Suggested edit', 'doorman-ai' );
	const speaker = t => t.speaker === 'doorman' ? 'Doorman' : profileName( visit.profile );
	function render() {
		el( 'results' ).hidden = false;
		el( 'caption' ).textContent = profileName( visit.profile ) + ' · ' + visit.model + ' · ' + visit.goal;
		el( 'turns' ).replaceChildren();
		for ( const turn of visit.turns ) {
			const article = add( el( 'turns' ), 'article', '', turn.speaker );
			add( article, 'strong', speaker( turn ) + ' · ' + ( turn.ms / 1000 ).toFixed( 1 ) + ' s' );
			add( article, 'p', turn.text );
		}
		const review = el( 'review' );
		review.replaceChildren();
		el( 'save' ).hidden = ! visit.report;
		el( 'retry' ).hidden = running || !! visit.report;
		el( 'retry' ).textContent = visit.turns.length === 4 ? __( 'Retry report', 'doorman-ai' ) : __( 'Resume visit', 'doorman-ai' );
		if ( visit.report ) {
			add( review, 'p', visit.report.summary );
			for ( const f of visit.report.findings ) {
				const card = add( review, 'article' );
				add( card, 'strong', topics[ f.topic ] + ' · ' + labels[ f.status ], f.status );
				add( card, 'p', f.finding );
				add( card, 'strong', advice( f ) );
				add( card, 'p', f.suggestion );
				const details = add( card, 'details' );
				add( details, 'summary', __( 'See reply', 'doorman-ai' ) + ' ' + f.reply );
				add( details, 'p', visit.turns[ 2 * f.reply - 1 ].text );
			}
		} else add( review, 'p', __( 'The report follows the second answer.', 'doorman-ai' ) );
		clearTimeout( expiration );
		expiration = setTimeout( () => { stopped = true; reset(); status( errors.expired ); }, Math.max( 0, visit.expires * 1000 - Date.now() ) );
	}
	function lock( value ) {
		running = value;
		for ( const key of [ 'controls', 'disconnect', 'clear', 'retry' ] ) el( key ).disabled = value;
		el( 'stop' ).hidden = ! value;
		el( 'stop' ).disabled = false;
	}
	async function run( fresh ) {
		if ( running ) return;
		stopped = false;
		lock( true );
		try {
			if ( fresh ) {
				status( __( 'Getting visitor profiles…', 'doorman-ai' ) );
				visit = await send( 'start', {
					profile: profiles.find( p => p.getAttribute( 'aria-pressed' ) === 'true' ).dataset.profile,
					goal: el( 'goal' ).value.trim()
				} );
			}
			render();
			el( 'results' ).scrollIntoView?.( { block: 'start' } );
			while ( ! stopped && visit && ! visit.report ) {
				const step = visit.turns.length;
				status( ( step + 1 ) + '/5 · ' + ( step === 4 ? __( 'Reviewing both replies…', 'doorman-ai' ) : step % 2 ? __( 'Doorman is answering…', 'doorman-ai' ) : __( 'The visitor is preparing a question…', 'doorman-ai' ) ) );
				const result = await send( 'next', { id: visit.id, step } );
				if ( ! visit ) return;
				visit = result;
				render();
			}
			if ( visit ) status( visit.report ? __( 'Report ready.', 'doorman-ai' ) : __( 'Visit paused.', 'doorman-ai' ) );
		} catch ( e ) { failed( e ); }
		finally { lock( false ); if ( visit ) render(); }
	}
	el( 'start' ).onclick = () => run( true );
	el( 'retry' ).onclick = () => run( false );
	el( 'stop' ).onclick = () => { stopped = true; el( 'stop' ).disabled = true; };
	el( 'clear' ).onclick = async () => {
		try { await send( 'clear', { id: visit ? visit.id : '' } ); reset(); status( '' ); } catch ( e ) { failed( e ); }
	};
	el( 'save' ).onclick = () => {
		const lines = [ el( 'caption' ).textContent, visit.report.summary ];
		for ( const f of visit.report.findings ) lines.push( topics[ f.topic ] + ' · ' + labels[ f.status ] + ' · ' + __( 'Reply', 'doorman-ai' ) + ' ' + f.reply, f.finding, advice( f ) + ' · ' + f.suggestion );
		for ( const t of visit.turns ) lines.push( speaker( t ) + '\n' + t.text );
		const link = document.createElement( 'a' );
		link.href = URL.createObjectURL( new Blob( [ lines.join( '\n\n' ) ], { type: 'text/plain;charset=utf-8' } ) );
		link.download = 'doorman-' + visit.profile + '.txt';
		link.click();
		setTimeout( () => URL.revokeObjectURL( link.href ), 30000 );
	};
	if ( root.dataset.connected === '1' ) {
		lock( true );
		send( 'restore' ).then( saved => { if ( saved.id ) visit = saved; } ).catch( failed ).finally( () => { lock( false ); if ( visit ) render(); } );
	}
} )();
