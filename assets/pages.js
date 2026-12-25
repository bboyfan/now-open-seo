/* Settings, overview and tools screens. */
( function ( apiFetch, i18n ) {
	const { __, sprintf } = i18n;

	// On small screens the section list scrolls sideways.
	const section = document.querySelector( '.now-open-seo-settings > nav [aria-current]' );
	if ( section ) {
		section.parentElement.scrollLeft = section.offsetLeft - section.parentElement.offsetLeft - 16;
	}

	const changed = ( input ) => input.dispatchEvent( new Event( 'input', { bubbles: true } ) );

	/* Image fields: the picture, not just its address. */
	document.querySelectorAll( '[data-now-open-seo-media]' ).forEach( ( button ) => {
		const input = document.getElementById( button.dataset.nowOpenSeoMedia );
		const image = button.parentElement.querySelector( 'img' );
		const remove = button.parentElement.querySelector( '[data-now-open-seo-remove]' );
		input.addEventListener( 'input', () => {
			if ( input.value ) {
				image.src = input.value;
			} else {
				image.removeAttribute( 'src' );
			}
			image.hidden = remove.hidden = ! input.value;
		} );
		image.addEventListener( 'error', () => ( image.hidden = true ) );
		button.addEventListener( 'click', () => {
			const frame = window.wp.media( { library: { type: 'image' }, multiple: false } );
			frame.on( 'select', () => {
				input.value = frame.state().get( 'selection' ).first().toJSON().url;
				changed( input );
			} );
			frame.open();
		} );
		remove.addEventListener( 'click', () => {
			input.value = '';
			changed( input );
			button.focus();
		} );
	} );

	/* Fields that only matter with another choice, written as "setting" or "setting=value,value". */
	const conditional = document.querySelectorAll( '[data-when]' );
	const showMatching = () => conditional.forEach( ( item ) => {
		const [ name, values ] = item.dataset.when.split( '=' );
		const form = item.closest( 'form' ) || item.parentElement.querySelector( 'form' );
		const inputs = [ ...form.elements ].filter( ( input ) => input.type !== 'hidden' && ( input.name === name || input.name.endsWith( `[${ name }]` ) ) );
		item.hidden = ! inputs.some( ( input ) => ( values ? values.split( ',' ).includes( input.value ) : input.checked ) );
	} );
	if ( conditional.length ) {
		showMatching();
		document.addEventListener( 'change', showMatching );
	}

	document.querySelectorAll( '.now-open-seo-separator [data-value]' ).forEach( ( button ) => button.addEventListener( 'click', () => {
		const input = button.parentElement.querySelector( 'input' );
		input.value = button.dataset.value;
		changed( input );
	} ) );

	/* Templates: insert variables and show the result for real content. */
	const visited = new WeakSet();
	document.addEventListener( 'focusin', ( event ) => visited.add( event.target ) );
	document.querySelectorAll( '.now-open-seo-template' ).forEach( ( field ) => {
		const input = field.querySelector( 'input, textarea' );
		const sample = field.querySelector( '.now-open-seo-sample' );
		let timer, latest = 0;
		field.querySelectorAll( '[data-variable]' ).forEach( ( button ) => button.addEventListener( 'click', () => {
			// A field nobody clicked has its cursor at the start.
			if ( ! visited.has( input ) ) {
				input.setSelectionRange( input.value.length, input.value.length );
				visited.add( input );
			}
			const before = input.value.slice( 0, input.selectionStart );
			const space = before && ! before.endsWith( ' ' ) ? ' ' : '';
			input.setRangeText( `${ space }%%${ button.dataset.variable }%%`, input.selectionStart, input.selectionEnd, 'end' );
			input.focus();
			changed( input );
		} ) );
		if ( ! sample ) {
			return;
		}
		input.addEventListener( 'input', () => {
			clearTimeout( timer );
			timer = setTimeout( async () => {
				const request = ++latest;
				const result = await apiFetch( { path: '/now-open-seo/v1/template', method: 'POST', data: { setting: field.dataset.setting, template: input.value } } ).catch( () => null );
				if ( ! result || ! result.length || request !== latest ) {
					return;
				}
				const size = sample.querySelector( 'small' );
				sample.querySelector( 'output' ).textContent = result.text || '–';
				size.className = 'is-' + result.length.status;
				size.textContent = `${ result.length.values[ 0 ] } / ${ size.dataset.max }`;
			}, 350 );
		} );
	} );

	/* Unsaved settings. */
	const settings = document.querySelector( '[data-now-open-seo-settings]' );
	if ( settings ) {
		const bar = settings.querySelector( '.now-open-seo-savebar' );
		const status = bar.querySelector( '[role="status"]' );
		const read = () => new URLSearchParams( new FormData( settings ) ).toString();
		const saved = read();
		let leaving = false;
		const update = () => {
			const isChanged = read() !== saved;
			bar.classList.toggle( 'is-changed', isChanged );
			status.textContent = isChanged ? status.dataset.changed : '';
		};
		settings.addEventListener( 'input', update );
		settings.addEventListener( 'change', update );
		settings.addEventListener( 'submit', () => ( leaving = true ) );
		window.addEventListener( 'beforeunload', ( event ) => {
			if ( ! leaving && read() !== saved ) {
				event.preventDefault();
			}
		} );
		// An invalid field inside a closed section could not be focused by the browser.
		settings.addEventListener( 'invalid', ( event ) => event.target.closest( 'details' )?.setAttribute( 'open', '' ), true );
	}

	document.querySelectorAll( '[data-now-open-seo-check]' ).forEach( async ( item ) => {
		const target = item.dataset.nowOpenSeoCheck;
		if ( ! target ) {
			return;
		}
		const response = await fetch( target, { credentials: 'omit', cache: 'no-store' } ).catch( () => null );
		let samePath = true;
		if ( response && response.redirected && response.url ) {
			try {
				samePath = new URL( response.url ).pathname === new URL( target, window.location.origin ).pathname;
			} catch {
				samePath = false;
			}
		}
		const ok = Boolean( response && response.ok && samePath );
		item.classList.add( ok ? 'is-good' : 'is-bad' );
		item.querySelector( 'span' ).textContent = ok
			? __( 'Reachable', 'now-open-seo' )
			: /* translators: %s: HTTP status code. */ sprintf( __( 'Not reachable (%s)', 'now-open-seo' ), response ? ( samePath ? response.status : __( 'redirected', 'now-open-seo' ) ) : '–' );
	} );

	const importButtons = [ ...document.querySelectorAll( '[data-now-open-seo-import]' ) ];
	let importing = false;
	importButtons.forEach( ( button ) => {
		const status = button.nextElementSibling;
		button.addEventListener( 'click', async () => {
			if ( importing ) {
				return;
			}
			importing = true;
			const total = { posts: 0, terms: 0, redirects: 0, settings: 0, skipped: 0 };
			importButtons.forEach( ( btn ) => ( btn.disabled = true ) );
			button.classList.add( 'updating-message' );
			try {
				let result = { cursor: 0, done: false };
				while ( ! result.done ) {
					result = await apiFetch( {
						path: '/now-open-seo/v1/import',
						method: 'POST',
						data: { source: button.dataset.nowOpenSeoImport, cursor: result.cursor },
					} );
					Object.keys( total ).forEach( ( key ) => ( total[ key ] += result[ key ] ) );
					/* translators: 1: posts, 2: terms, 3: redirects, 4: settings, 5: skipped items. */
					const text = __( 'Imported: %1$d posts, %2$d terms, %3$d redirects and %4$d settings. Skipped: %5$d.', 'now-open-seo' );
					status.textContent = sprintf( text, total.posts, total.terms, total.redirects, total.settings, total.skipped );
				}
			} catch ( error ) {
				status.textContent = error.message;
			}
			importing = false;
			importButtons.forEach( ( btn ) => ( btn.disabled = false ) );
			button.classList.remove( 'updating-message' );
		} );
	} );

	/* Connection snippets for AI clients. */
	document.querySelectorAll( '[data-copy]' ).forEach( ( button ) => button.addEventListener( 'click', async () => {
		try {
			await navigator.clipboard.writeText( button.dataset.copy );
			button.textContent = __( 'Copied', 'now-open-seo' );
		} catch {
			// Without HTTPS there is no clipboard; select the text to copy it by hand.
			window.getSelection().selectAllChildren( button.previousElementSibling );
		}
	} ) );
} )( window.wp.apiFetch, window.wp.i18n );
