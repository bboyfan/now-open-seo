/* The SEO panel used by the block editor, the classic editor and term screens. */
( function ( element, components, apiFetch, i18n, config ) {
	const { createElement: h, useState, useEffect, useRef, createRoot, Fragment } = element;
	const { TabPanel, TextControl, TextareaControl, ToggleControl, SelectControl, Button, Notice, Spinner } = components;
	const { __, sprintf } = i18n;
	const modern = { __nextHasNoMarginBottom: true, __next40pxDefaultSize: true };

	function Card( { title, url, text, image } ) {
		return h(
			'div',
			{ className: 'now-open-seo-card' },
			image && h( 'img', { src: image, alt: '' } ),
			h(
				'div',
				null,
				url && h( 'div', { className: 'now-open-seo-card__url' }, url ),
				h( 'div', { className: 'now-open-seo-card__title' }, title || __( 'No title', 'now-open-seo' ) ),
				h( 'div', { className: 'now-open-seo-card__text' }, text || __( 'No description', 'now-open-seo' ) )
			)
		);
	}

	function ImageField( { label, value, placeholder, onChange } ) {
		const choose = () => {
			const frame = window.wp.media( { library: { type: 'image' }, multiple: false } );
			frame.on( 'select', () => onChange( frame.state().get( 'selection' ).first().toJSON().url ) );
			frame.open();
		};
		return h(
			Fragment,
			null,
			h( TextControl, { ...modern, label, value, placeholder, type: 'url', onChange } ),
			h( 'div', { className: 'now-open-seo-image' }, h( Button, { variant: 'secondary', size: 'small', onClick: choose }, __( 'Choose image', 'now-open-seo' ) ) )
		);
	}

	/**
	 * @param {Object}   props
	 * @param {string}   props.type         post or term.
	 * @param {number}   props.id           Object ID.
	 * @param {Object}   props.value        Manual SEO values.
	 * @param {Function} props.onChange     Receives the next full value object.
	 * @param {Function} props.getDraft     Returns unsaved { title, excerpt, content }.
	 * @param {*}        props.draftVersion Changes whenever the draft changes.
	 */
	function SeoPanel( { type, id, value, onChange, getDraft, draftVersion } ) {
		const [ preview, setPreview ] = useState( null );
		const [ error, setError ] = useState( '' );
		const [ suggesting, setSuggesting ] = useState( false );
		const latest = useRef( 0 );
		const current = useRef( value );
		current.current = value;
		const serialized = JSON.stringify( value );

		useEffect( () => {
			const request = ++latest.current;
			const timer = setTimeout( () => {
				apiFetch( { path: '/now-open-seo/v1/preview', method: 'POST', data: { type, id, overrides: value, draft: getDraft() } } )
					.then( ( result ) => {
						if ( request === latest.current ) {
							setPreview( result );
							setError( '' );
						}
					} )
					.catch( ( failure ) => request === latest.current && setError( failure.message ) );
			}, 600 );
			return () => clearTimeout( timer );
		}, [ type, id, serialized, draftVersion ] );

		const seo = preview?.seo;
		const set = ( field ) => ( next ) => onChange( { ...value, [ field ]: next } );
		const text = ( field ) => value[ field ] || '';
		const input = ( Control, field, label, placeholder, extra ) =>
			h( Control, { ...modern, label, value: text( field ), placeholder: placeholder || '', onChange: set( field ), ...extra } );
		// A flag is only stored when it restricts, so "allowed" sends true to clear it.
		const flag = ( field, label ) =>
			h( ToggleControl, { __nextHasNoMarginBottom: true, label, checked: value[ field ] === false, onChange: ( hide ) => set( field )( ! hide ) } );

		const suggest = () => {
			setSuggesting( true );
			apiFetch( { path: '/now-open-seo/v1/suggest', method: 'POST', data: { type, id, draft: getDraft() } } )
				.then( ( result ) => {
					setError( '' );
					// The editor may have typed in other fields meanwhile.
					onChange( { ...current.current, ...result } );
				} )
				.catch( ( failure ) => setError( failure.message ) )
				.finally( () => setSuggesting( false ) );
		};

		const tabs = {
			search: () => [
				seo && h( Card, { title: seo.title, url: seo.canonical, text: seo.description } ),
				input( TextControl, 'title', __( 'Title', 'now-open-seo' ), seo?.title ),
				input( TextareaControl, 'description', __( 'Description', 'now-open-seo' ), seo?.description, { __next40pxDefaultSize: undefined } ),
				config.ai && type === 'post' && h( Button, { variant: 'secondary', isBusy: suggesting, disabled: suggesting, onClick: suggest }, __( 'Suggest with AI', 'now-open-seo' ) ),
			],
			social: () => [
				seo && h( Card, { title: seo.og.title, text: seo.og.description, image: seo.og.image } ),
				input( TextControl, 'og_title', __( 'Share title', 'now-open-seo' ), seo?.og.title ),
				input( TextareaControl, 'og_description', __( 'Share description', 'now-open-seo' ), seo?.og.description, { __next40pxDefaultSize: undefined } ),
				h( ImageField, { label: __( 'Share image', 'now-open-seo' ), value: text( 'og_image' ), placeholder: seo?.og.image, onChange: set( 'og_image' ) } ),
				input( TextControl, 'twitter_title', __( 'X title', 'now-open-seo' ), seo?.twitter.title ),
				input( TextareaControl, 'twitter_description', __( 'X description', 'now-open-seo' ), seo?.twitter.description, { __next40pxDefaultSize: undefined } ),
				h( ImageField, { label: __( 'X image', 'now-open-seo' ), value: text( 'twitter_image' ), placeholder: seo?.twitter.image, onChange: set( 'twitter_image' ) } ),
			],
			analysis: () => [
				input( TextControl, 'focus_keywords', __( 'Focus keywords', 'now-open-seo' ), '', { help: __( 'Separate several with commas.', 'now-open-seo' ) } ),
				preview?.analysis &&
					h(
						Fragment,
						null,
						/* translators: %d: score from 0 to 100. */
						h( 'p', null, h( 'strong', null, sprintf( __( 'Score: %d of 100', 'now-open-seo' ), preview.analysis.score ) ) ),
						h( 'ul', { className: 'now-open-seo-checks' }, preview.analysis.checks.map( ( check, index ) => h( 'li', { key: index, className: 'is-' + check.status }, check.message ) ) )
					),
			],
			advanced: () => [
				input( TextControl, 'canonical', __( 'Canonical URL', 'now-open-seo' ), seo?.canonical, { type: 'url', help: __( 'Only when another address is the original. This page then leaves the sitemap.', 'now-open-seo' ) } ),
				input( TextControl, 'breadcrumb_title', __( 'Breadcrumb title', 'now-open-seo' ) ),
				preview?.primaryTerms.length > 1 &&
					input( SelectControl, 'primary_term', __( 'Primary category', 'now-open-seo' ), '', {
						options: [ { value: '', label: __( 'Automatic', 'now-open-seo' ) }, ...preview.primaryTerms.map( ( term ) => ( { value: String( term.id ), label: term.name } ) ) ],
					} ),
				flag( 'robots_index', __( 'Hide from search engines (noindex)', 'now-open-seo' ) ),
				flag( 'robots_follow', __( 'Do not follow links (nofollow)', 'now-open-seo' ) ),
				flag( 'robots_snippet', __( 'No text preview (nosnippet)', 'now-open-seo' ) ),
				flag( 'robots_imageindex', __( 'Do not index images (noimageindex)', 'now-open-seo' ) ),
				input( TextControl, 'max_snippet', __( 'Longest text preview (characters)', 'now-open-seo' ), __( 'No limit', 'now-open-seo' ), { type: 'number', min: 0, help: __( 'Also limits what Google shows in AI answers.', 'now-open-seo' ) } ),
				input( SelectControl, 'max_image_preview', __( 'Image preview', 'now-open-seo' ), '', {
					options: [
						{ value: '', label: __( 'Default', 'now-open-seo' ) },
						{ value: 'large', label: __( 'Large', 'now-open-seo' ) },
						{ value: 'standard', label: __( 'Small', 'now-open-seo' ) },
						{ value: 'none', label: __( 'None', 'now-open-seo' ) },
					],
				} ),
				input( TextControl, 'max_video_preview', __( 'Longest video preview (seconds)', 'now-open-seo' ), __( 'No limit', 'now-open-seo' ), { type: 'number', min: 0 } ),
				input( TextControl, 'unavailable_after', __( 'Remove from search results after', 'now-open-seo' ), '', { type: 'date' } ),
				type === 'post' &&
					input( SelectControl, 'schema_type', __( 'Structured data type', 'now-open-seo' ), '', {
						options: [ { value: '', label: __( 'Default for this content type', 'now-open-seo' ) }, ...config.schemaTypes.map( ( name ) => ( { value: name, label: name } ) ) ],
						help: __( 'FAQPage reads the Details and Accordion blocks of the page. Google stopped showing FAQ results in May 2026; other services may still use it.', 'now-open-seo' ),
					} ),
				input( TextareaControl, 'custom_schema', __( 'Custom structured data (JSON-LD)', 'now-open-seo' ), '{ "@type": "Event", "name": "%%title%%" }', { __next40pxDefaultSize: undefined, rows: 6 } ),
			],
		};

		const names = [
			{ name: 'search', title: __( 'Search', 'now-open-seo' ) },
			{ name: 'social', title: __( 'Social', 'now-open-seo' ) },
			type === 'post' && { name: 'analysis', title: __( 'Analysis', 'now-open-seo' ) },
			{ name: 'advanced', title: __( 'Advanced', 'now-open-seo' ) },
		].filter( Boolean );

		return h(
			Fragment,
			null,
			error && h( Notice, { status: 'error', isDismissible: false }, error ),
			preview?.warnings.map( ( message ) => h( Notice, { key: message, status: 'warning', isDismissible: false }, message ) ),
			! preview && ! error && h( Spinner ),
			// Spread children keep their position, so inputs keep focus when a preview arrives.
			h( TabPanel, { tabs: names }, ( tab ) => h( 'div', null, ...tabs[ tab.name ]() ) )
		);
	}

	window.nowOpenSeo = { SeoPanel };

	/* Classic editor and term screens: values travel with the form as JSON. */
	const mount = document.querySelector( '.now-open-seo-panel[data-type]' );
	if ( ! mount ) {
		return;
	}
	const type = mount.dataset.type;
	const field = document.querySelector( 'input[name="now_open_seo"]' );
	const read = ( id ) => document.getElementById( id )?.value || '';
	const getDraft = () => {
		if ( type === 'term' ) {
			return { title: read( 'name' ), content: read( 'description' ) };
		}
		const editor = window.tinymce?.get( 'content' );
		return { title: read( 'title' ), excerpt: read( 'excerpt' ), content: editor && ! editor.isHidden() ? editor.getContent() : read( 'content' ) };
	};

	function FormPanel() {
		const [ value, setValue ] = useState( () => JSON.parse( field.value ) );
		const [ version, setVersion ] = useState( 0 );
		useEffect( () => {
			const bump = ( event ) => ! mount.contains( event.target ) && setVersion( ( current ) => current + 1 );
			const watch = ( editor ) => editor.on( 'input change', () => setVersion( ( current ) => current + 1 ) );
			field.form.addEventListener( 'input', bump );
			window.jQuery?.( document ).on( 'tinymce-editor-init', ( event, editor ) => watch( editor ) );
			const ready = window.tinymce?.get( 'content' );
			if ( ready ) {
				watch( ready );
			}
			return () => field.form.removeEventListener( 'input', bump );
		}, [] );
		const update = ( next ) => {
			field.value = JSON.stringify( next );
			setValue( next );
		};
		return h( SeoPanel, { type, id: Number( mount.dataset.id ), value, onChange: update, getDraft, draftVersion: version } );
	}

	createRoot( mount ).render( h( FormPanel ) );
} )( window.wp.element, window.wp.components, window.wp.apiFetch, window.wp.i18n, window.nowOpenSeoConfig );
