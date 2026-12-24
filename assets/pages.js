/* Settings, overview and tools screens. */
( function ( apiFetch, i18n ) {
	const { __, sprintf } = i18n;

	document.querySelectorAll( '[data-now-open-seo-media]' ).forEach( ( button ) => {
		button.addEventListener( 'click', () => {
			const frame = window.wp.media( { library: { type: 'image' }, multiple: false } );
			frame.on( 'select', () => {
				document.getElementById( button.dataset.nowOpenSeoMedia ).value = frame.state().get( 'selection' ).first().toJSON().url;
			} );
			frame.open();
		} );
	} );

	document.querySelectorAll( '[data-now-open-seo-check]' ).forEach( async ( item ) => {
		const response = await fetch( item.dataset.nowOpenSeoCheck, { credentials: 'omit', cache: 'no-store' } ).catch( () => null );
		const ok = Boolean( response && response.ok );
		item.classList.add( ok ? 'is-good' : 'is-bad' );
		item.querySelector( 'span' ).textContent = ok
			? __( 'Reachable', 'now-open-seo' )
			: /* translators: %s: HTTP status code. */ sprintf( __( 'Not reachable (%s)', 'now-open-seo' ), response ? response.status : '–' );
	} );

	document.querySelectorAll( '[data-now-open-seo-import]' ).forEach( ( button ) => {
		const status = button.nextElementSibling;
		button.addEventListener( 'click', async () => {
			const total = { posts: 0, terms: 0, redirects: 0, skipped: 0 };
			button.disabled = true;
			try {
				let result = { cursor: 0, done: false };
				while ( ! result.done ) {
					result = await apiFetch( {
						path: '/now-open-seo/v1/import',
						method: 'POST',
						data: { source: button.dataset.nowOpenSeoImport, cursor: result.cursor },
					} );
					Object.keys( total ).forEach( ( key ) => ( total[ key ] += result[ key ] ) );
					/* translators: 1: posts, 2: terms, 3: redirects, 4: skipped items. */
					const text = __( '%1$d posts, %2$d terms and %3$d redirects imported; %4$d skipped.', 'now-open-seo' );
					status.textContent = sprintf( text, total.posts, total.terms, total.redirects, total.skipped );
				}
			} catch ( error ) {
				status.textContent = error.message;
			}
			button.disabled = false;
		} );
	} );
} )( window.wp.apiFetch, window.wp.i18n );
