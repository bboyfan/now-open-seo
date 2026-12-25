/* The SEO panel used by the block editor, the classic editor and term screens. */
( function ( element, components, apiFetch, i18n, config ) {
	const { createElement: h, useState, useEffect, useRef, createRoot, Fragment } = element;
	const { TabPanel, TextControl, TextareaControl, ToggleControl, SelectControl, Button, Notice, Spinner, DropdownMenu } = components;
	const { __, sprintf } = i18n;
	const modern = { __nextHasNoMarginBottom: true, __next40pxDefaultSize: true };

	/* Address the way search results show it. */
	function breadcrumb( url ) {
		try {
			const { host, pathname } = new URL( url );
			return [ host, ...decodeURI( pathname ).split( '/' ).filter( Boolean ) ].join( ' › ' );
		} catch {
			return url || '';
		}
	}

	function SearchCard( { seo } ) {
		return h(
			'div',
			{ className: 'now-open-seo-card' },
			h(
				'div',
				null,
				h(
					'div',
					{ className: 'now-open-seo-card__site' },
					config.siteIcon ? h( 'img', { src: config.siteIcon, alt: '' } ) : h( 'i' ),
					h( 'span', null, config.siteName, h( 'span', { className: 'now-open-seo-card__url' }, breadcrumb( seo.canonical ) ) )
				),
				h( 'div', { className: 'now-open-seo-card__title' }, seo.title || __( 'No title', 'now-open-seo' ) ),
				h(
					'div',
					{ className: 'now-open-seo-card__text' + ( seo.description ? '' : ' is-empty' ) },
					seo.description || __( 'No description. Search engines pick a sentence from the page.', 'now-open-seo' )
				)
			)
		);
	}

	function ShareCard( { title, text, image, url } ) {
		return h(
			'div',
			{ className: 'now-open-seo-card' },
			image
				? h( 'img', { className: 'now-open-seo-card__image', src: image, alt: '' } )
				: h( 'span', { className: 'now-open-seo-card__empty' }, __( 'No share image', 'now-open-seo' ) ),
			h(
				'div',
				null,
				h( 'span', { className: 'now-open-seo-card__url' }, breadcrumb( url ).split( ' › ' )[ 0 ] ),
				h( 'strong', null, title || __( 'No title', 'now-open-seo' ) ),
				h( 'div', { className: 'now-open-seo-card__text' }, text )
			)
		);
	}

	function Meter( { check } ) {
		if ( ! check ) {
			return null;
		}
		const [ width, min, max ] = check.values;
		const hint = width === 0 ? __( 'Empty', 'now-open-seo' ) : width < min ? __( 'Short', 'now-open-seo' ) : width > max ? __( 'Will be cut off', 'now-open-seo' ) : __( 'Good length', 'now-open-seo' );
		return h(
			'div',
			{ className: 'now-open-seo-meter is-' + check.status, title: __( 'Chinese, Japanese and Korean characters count as two.', 'now-open-seo' ) },
			h( 'progress', { max, value: Math.min( width, max ), 'aria-hidden': true } ),
			`${ hint } · ${ width } / ${ max }`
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
	 * The typed fields of one structured data type, kept as JSON in schema_data.
	 *
	 * @param {Object}   props
	 * @param {string}   props.type     Structured data type the post gets.
	 * @param {string}   props.value    Stored JSON.
	 * @param {string[]} props.missing  Keys of the fields that keep the type off the page.
	 * @param {Function} props.onChange Receives the next JSON, or '' without any value.
	 * @param {string}   props.replaced Type the page publishes instead, if another feature describes it.
	 */
	function SchemaFields( { type, value, missing, replaced, onChange } ) {
		const fields = config.schemaFields[ type ];
		if ( ! fields ) {
			return null;
		}
		if ( replaced ) {
			return h(
				Notice,
				{ status: 'info', isDismissible: false, className: 'now-open-seo-missing' },
				/* translators: %s: structured data type, such as Product. */
				sprintf( __( 'This page publishes %s data, so the type chosen here is not added.', 'now-open-seo' ), replaced )
			);
		}
		let data = {};
		try {
			data = JSON.parse( value || '{}' );
		} catch {}
		const set = ( key ) => ( next ) => {
			const all = { ...data, [ key ]: next };
			if ( next === '' || next === false ) {
				delete all[ key ];
			}
			onChange( Object.keys( all ).length ? JSON.stringify( all ) : '' );
		};
		// A browser date picker shows nothing for a value in another format, such as one with a time zone.
		const formats = { date: /^(\d{4}-\d{2}-\d{2})?$/, datetime: /^(\d{4}-\d{2}-\d{2}T\d{2}:\d{2})?$/ };
		const pickers = { date: 'date', datetime: 'datetime-local' };

		const control = ( { key, kind, label, help, options, default: fallback } ) => {
			const stored = data[ key ] ?? fallback ?? '';
			const current = Array.isArray( stored ) ? stored.join( '\n' ) : String( stored );
			const props = { ...modern, key: type + ':' + key, label, help: help || undefined, onChange: set( key ) };
			if ( kind === 'toggle' ) {
				return h( ToggleControl, { ...props, checked: Boolean( data[ key ] ) } );
			}
			if ( kind === 'select' ) {
				return h( SelectControl, { ...props, value: current, options } );
			}
			if ( kind === 'textarea' || kind === 'lines' ) {
				return h( TextareaControl, { ...props, __next40pxDefaultSize: undefined, value: current, rows: 3 } );
			}
			const format = formats[ kind ];
			return h( TextControl, {
				...props,
				value: current,
				type: format ? ( format.test( current ) ? pickers[ kind ] : 'text' ) : kind,
				step: kind === 'number' ? 'any' : undefined,
			} );
		};

		const blocking = fields.filter( ( field ) => missing.includes( field.key ) ).map( ( field ) => field.label );

		return h(
			Fragment,
			null,
			blocking.length > 0 &&
				h(
					Notice,
					{ status: 'warning', isDismissible: false, className: 'now-open-seo-missing' },
					/* translators: %s: names of form fields. */
					sprintf( __( 'Not added to the page until: %s', 'now-open-seo' ), blocking.join( ', ' ) )
				),
			fields.filter( ( field ) => ! ( field.unless && data[ field.unless ] ) && ( ! field.when || field.when[ 1 ].includes( data[ field.when[ 0 ] ] ) ) ).map( control )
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
			return () => {
				clearTimeout( timer );
				latest.current++;
			};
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

		// Variables keep a manual value up to date, for example with the current year.
		const variableMap = type === 'term' ? ( config.termVariables || config.variables ) : config.variables;
		const variables = ( field ) =>
			h( DropdownMenu, {
				icon: 'plus',
				text: __( 'Insert variable', 'now-open-seo' ),
				label: __( 'Insert variable', 'now-open-seo' ),
				className: 'now-open-seo-insert',
				toggleProps: { variant: 'tertiary', size: 'small' },
				controls: Object.entries( variableMap ).map( ( [ name, title ] ) => ( {
					title,
					onClick: () => set( field )( `${ text( field ) } %%${ name }%%`.trim() ),
				} ) ),
			} );
		const area = { __next40pxDefaultSize: undefined, rows: 3 };
		const list = ( checks ) => h( 'ul', { className: 'now-open-seo-checks' }, checks.map( ( check, index ) => h( 'li', { key: index, className: 'is-' + check.status }, check.message ) ) );
		const own = ( ...fields ) => fields.some( ( field ) => text( field ) );
		const automatic = ( field, result ) => ( ! text( field ) && result ? __( 'Created automatically. Type to replace it.', 'now-open-seo' ) : undefined );

		const tabs = {
			search: () => [
				h( 'div', { key: 'preview' }, seo && h( SearchCard, { seo } ) ),
				h(
					'div',
					{ key: 'fields' },
					config.ai && type === 'post' && h( 'div', { className: 'now-open-seo-tools' }, h( Button, { variant: 'secondary', isBusy: suggesting, disabled: suggesting, onClick: suggest }, __( 'Suggest with AI', 'now-open-seo' ) ) ),
					input( TextareaControl, 'title', __( 'Title', 'now-open-seo' ), seo?.title, { ...area, rows: 2, help: automatic( 'title', seo?.title ), onChange: ( next ) => set( 'title' )( next.replace( /\s*\n\s*/g, ' ' ) ) } ),
					h( Meter, { check: preview?.lengths.title_length } ),
					variables( 'title' ),
					input( TextareaControl, 'description', __( 'Description', 'now-open-seo' ), seo?.description, { ...area, rows: 4, help: automatic( 'description', seo?.description ) } ),
					h( Meter, { check: preview?.lengths.description_length } ),
					variables( 'description' )
				),
			],
			social: () => [
				h( 'div', { key: 'preview' }, seo && h( ShareCard, { title: seo.og.title, text: seo.og.description, image: seo.og.image, url: seo.canonical } ) ),
				h(
					'div',
					{ key: 'fields' },
					h( ImageField, { label: __( 'Share image', 'now-open-seo' ), value: text( 'og_image' ), placeholder: seo?.og.image, onChange: set( 'og_image' ) } ),
					input( TextControl, 'og_title', __( 'Share title', 'now-open-seo' ), seo?.og.title ),
					input( TextareaControl, 'og_description', __( 'Share description', 'now-open-seo' ), seo?.og.description, area ),
					h(
						'details',
						{ open: own( 'twitter_title', 'twitter_description', 'twitter_image' ) || undefined },
						h( 'summary', null, __( 'Use something else on X', 'now-open-seo' ) ),
						h( ImageField, { label: __( 'X image', 'now-open-seo' ), value: text( 'twitter_image' ), placeholder: seo?.twitter.image, onChange: set( 'twitter_image' ) } ),
						input( TextControl, 'twitter_title', __( 'X title', 'now-open-seo' ), seo?.twitter.title ),
						input( TextareaControl, 'twitter_description', __( 'X description', 'now-open-seo' ), seo?.twitter.description, area )
					)
				),
			],
			analysis: () => {
				const checks = preview?.analysis?.checks || [];
				const open = checks.filter( ( check ) => check.status !== 'good' ).sort( ( a, b ) => ( a.status === b.status ? 0 : ( a.status > b.status ? 1 : -1 ) ) );
				const passed = checks.filter( ( check ) => check.status === 'good' );
				return [
					h( 'div', { key: 'keywords' }, input( TextControl, 'focus_keywords', __( 'Focus keywords', 'now-open-seo' ), '', { help: __( 'What people would search for. Separate several with commas.', 'now-open-seo' ) } ) ),
					h(
						'div',
						{ key: 'checks' },
						open.length > 0 && h( 'h4', null, __( 'To improve', 'now-open-seo' ) ),
						open.length > 0 && list( open ),
						passed.length > 0 &&
							h(
								'details',
								null,
								/* translators: %d: number of passed checks. */
								h( 'summary', null, sprintf( __( 'Already good: %d', 'now-open-seo' ), passed.length ) ),
								list( passed )
							)
					),
				];
			},
			advanced: () => [
				h(
					'div',
					{ key: 'visibility' },
					h( 'h4', null, __( 'Visibility', 'now-open-seo' ) ),
					flag( 'robots_index', __( 'Hide from search engines (noindex)', 'now-open-seo' ) ),
					flag( 'robots_follow', __( 'Do not follow links (nofollow)', 'now-open-seo' ) ),
					input( TextControl, 'unavailable_after', __( 'Remove from search results after', 'now-open-seo' ), '', { type: 'date' } ),
					input( TextControl, 'canonical', __( 'Canonical URL', 'now-open-seo' ), seo?.canonical, { type: 'url', help: __( 'Only when another address is the original. This page then leaves the sitemap.', 'now-open-seo' ) } ),
					h( 'h4', null, __( 'Breadcrumbs', 'now-open-seo' ) ),
					input( TextControl, 'breadcrumb_title', __( 'Breadcrumb title', 'now-open-seo' ) ),
					preview?.primaryTerms.length > 1 &&
						input( SelectControl, 'primary_term', __( 'Primary category', 'now-open-seo' ), '', {
							options: [ { value: '', label: __( 'Automatic', 'now-open-seo' ) }, ...preview.primaryTerms.map( ( term ) => ( { value: String( term.id ), label: term.name } ) ) ],
						} )
				),
				h(
					'div',
					{ key: 'details' },
					h( 'h4', null, __( 'What a search result may show', 'now-open-seo' ) ),
					flag( 'robots_snippet', __( 'No text preview (nosnippet)', 'now-open-seo' ) ),
					flag( 'robots_imageindex', __( 'Do not index images (noimageindex)', 'now-open-seo' ) ),
					input( TextControl, 'max_snippet', __( 'Longest text preview (characters)', 'now-open-seo' ), __( 'No limit', 'now-open-seo' ), { type: 'number', min: -1, help: __( 'Also limits what Google shows in AI answers.', 'now-open-seo' ) } ),
					input( SelectControl, 'max_image_preview', __( 'Image preview', 'now-open-seo' ), '', {
						options: [
							{ value: '', label: __( 'Default', 'now-open-seo' ) },
							{ value: 'large', label: __( 'Large', 'now-open-seo' ) },
							{ value: 'standard', label: __( 'Small', 'now-open-seo' ) },
							{ value: 'none', label: __( 'None', 'now-open-seo' ) },
						],
					} ),
					input( TextControl, 'max_video_preview', __( 'Longest video preview (seconds)', 'now-open-seo' ), __( 'No limit', 'now-open-seo' ), { type: 'number', min: -1 } ),
					h( 'h4', null, __( 'Structured data', 'now-open-seo' ) ),
					type === 'post' &&
						h( ToggleControl, { __nextHasNoMarginBottom: true, label: __( 'Freeze modified date', 'now-open-seo' ), checked: value.freeze_modified_date === '1' || value.freeze_modified_date === true, onChange: ( next ) => set( 'freeze_modified_date' )( next ? '1' : '' ) } ),
					type === 'post' &&
						input( TextControl, 'custom_modified_date', __( 'Custom modified date', 'now-open-seo' ), '', { type: 'date', help: __( 'Overrides the modified date shown to search engines when set.', 'now-open-seo' ) } ),
					type === 'post' &&
						input( SelectControl, 'schema_type', __( 'Structured data type', 'now-open-seo' ), '', {
							options: [ { value: '', label: __( 'Default for this content type', 'now-open-seo' ) }, ...config.schemaTypes.map( ( name ) => ( { value: name, label: name } ) ) ],
							help: text( 'schema_type' ) === 'FAQPage' ? __( 'FAQPage reads the Details and Accordion blocks of the page. Google stopped showing FAQ results in May 2026; other services may still use it.', 'now-open-seo' ) : undefined,
						} ),
					type === 'post' &&
						h( SchemaFields, { type: text( 'schema_type' ) || preview?.schema?.default, value: text( 'schema_data' ), missing: preview?.schema?.missing || [], replaced: preview?.schema?.replaced_by, onChange: set( 'schema_data' ) } ),
					input( TextareaControl, 'custom_schema', __( 'Custom structured data (JSON-LD)', 'now-open-seo' ), '{ "@type": "Event", "name": "%%title%%" }', { ...area, rows: 5 } )
				),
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
			h(
				'div',
				{ className: 'now-open-seo-state' },
				! preview && ! error && h( Spinner ),
				/* translators: %d: score from 0 to 100. */
				preview?.analysis && h( 'span', { className: 'now-open-seo-pill is-' + ( preview.analysis.score >= 80 ? 'good' : preview.analysis.score >= 50 ? 'warn' : 'bad' ) }, sprintf( __( 'Score: %d of 100', 'now-open-seo' ), preview.analysis.score ) ),
				seo && ! seo.robots.index && h( 'span', { className: 'now-open-seo-pill is-warn' }, config.siteHidden ? __( 'The whole site is hidden from search', 'now-open-seo' ) : __( 'Hidden from search', 'now-open-seo' ) )
			),
			preview?.warnings.map( ( message ) => h( Notice, { key: message, status: 'warning', isDismissible: false }, message ) ),
			// Spread children keep their position, so inputs keep focus when a preview arrives.
			h( TabPanel, { tabs: names }, ( tab ) => h( 'div', { className: 'now-open-seo-split' }, ...tabs[ tab.name ]() ) )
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
		const contentEditor = window.tinymce?.get( 'content' );
		const excerptEditor = window.tinymce?.get( 'excerpt' );
		return {
			title: read( 'title' ),
			excerpt: excerptEditor && ! excerptEditor.isHidden() ? excerptEditor.getContent() : read( 'excerpt' ),
			content: contentEditor && ! contentEditor.isHidden() ? contentEditor.getContent() : read( 'content' ),
		};
	};

	/* Empty values and allowed flags are not stored, so they alone are no change. */
	const stored = ( values ) => JSON.stringify( Object.entries( values ).filter( ( [ , item ] ) => item !== '' && item !== null && item !== true ).sort() );

	function FormPanel() {
		const [ initial ] = useState( () => stored( JSON.parse( field.value ) ) );
		const [ value, setValue ] = useState( () => JSON.parse( field.value ) );
		const [ version, setVersion ] = useState( 0 );
		const dirty = useRef( false );
		useEffect( () => {
			const bump = ( event ) => ! mount.contains( event.target ) && setVersion( ( current ) => current + 1 );
			const watch = ( editor ) => editor.on( 'input change', () => setVersion( ( current ) => current + 1 ) );
			const onSubmit = () => {
				dirty.current = false;
			};
			const onBeforeUnload = ( event ) => {
				if ( dirty.current ) {
					event.preventDefault();
				}
			};
			field.form?.addEventListener( 'input', bump );
			field.form?.addEventListener( 'submit', onSubmit );
			window.addEventListener( 'beforeunload', onBeforeUnload );
			window.jQuery?.( document ).on( 'tinymce-editor-init.nowOpenSeo', ( event, editor ) => watch( editor ) );
			[ 'content', 'excerpt' ].forEach( ( name ) => {
				const ready = window.tinymce?.get( name );
				if ( ready ) {
					watch( ready );
				}
			} );
			return () => {
				field.form?.removeEventListener( 'input', bump );
				field.form?.removeEventListener( 'submit', onSubmit );
				window.removeEventListener( 'beforeunload', onBeforeUnload );
				window.jQuery?.( document ).off( 'tinymce-editor-init.nowOpenSeo' );
			};
		}, [] );
		const update = ( next ) => {
			field.value = JSON.stringify( next );
			dirty.current = stored( next ) !== initial;
			setValue( next );
		};
		return h( SeoPanel, { type, id: Number( mount.dataset.id ), value, onChange: update, getDraft, draftVersion: version } );
	}

	createRoot( mount ).render( h( FormPanel ) );
} )( window.wp.element, window.wp.components, window.wp.apiFetch, window.wp.i18n, window.nowOpenSeoConfig );
