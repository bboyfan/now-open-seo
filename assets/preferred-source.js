/* Loads Google's favorites library once one of its buttons comes into view. */
( function () {
	const nodes = document.querySelectorAll( '[data-now-open-seo-preferred-source]' );
	if ( ! nodes.length ) {
		return;
	}
	const custom = document.querySelectorAll( '[data-now-open-seo-preferred-source="custom"]' );
	let loaded = false;
	const load = () => {
		if ( loaded ) {
			return;
		}
		loaded = true;
		const script = document.createElement( 'script' );
		script.async = true;
		// Manual control stops automatic rendering, so it is only right without a button Google has to draw.
		if ( ! document.querySelector( '[google-favorites-btn]' ) ) {
			script.setAttribute( 'preferred-sources-control', 'manual' );
		}
		script.src = 'https://news.google.com/swg/js/v1/publisher.js';
		document.head.appendChild( script );
	};

	if ( custom.length ) {
		// Until the library is ready, the buttons stay ordinary links.
		( self.PREFERRED_SOURCE = self.PREFERRED_SOURCE || [] ).push( ( preferredSource ) => {
			const lang = custom[ 0 ].getAttribute( 'data-lang' );
			preferredSource.init( { theme: custom[ 0 ].getAttribute( 'data-theme' ), ...( lang ? { lang } : {} ) } );
			custom.forEach( ( button ) => {
				button.addEventListener( 'click', ( event ) => {
					event.preventDefault();
					preferredSource.addPreferredSource();
				} );
			} );
		} );
	}

	nodes.forEach( ( node ) => {
		node.addEventListener( 'pointerenter', load, { once: true } );
		node.addEventListener( 'focusin', load, { once: true } );
	} );

	if ( 'IntersectionObserver' in window ) {
		const observer = new IntersectionObserver(
			( entries ) => {
				if ( entries.some( ( entry ) => entry.isIntersecting ) ) {
					load();
					observer.disconnect();
				}
			},
			{ rootMargin: '400px 0px' }
		);
		nodes.forEach( ( node ) => observer.observe( node ) );
	} else {
		load();
	}
} )();
