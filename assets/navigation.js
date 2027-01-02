/* Shared by settings, Inbox and Data & privacy. */
( () => {
	const nav = document.getElementById( 'doorman-ai-tabs' );
	if ( !nav ) return;
	const toggle = nav.querySelector( '.drmn-nav-toggle' );
	document.documentElement.classList.add( 'drmn-menu-ready' );
	toggle.addEventListener( 'click', () => {
		toggle.setAttribute( 'aria-expanded', String( toggle.getAttribute( 'aria-expanded' ) !== 'true' ) );
	} );
	nav.addEventListener( 'keydown', event => {
		if ( event.key === 'Escape' && toggle.offsetWidth ) {
			toggle.setAttribute( 'aria-expanded', 'false' );
			toggle.focus();
		}
	} );
} )();
