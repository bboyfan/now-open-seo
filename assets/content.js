/* The content list, and its summary on the overview. Both read the same audit. */
( function ( element, apiFetch, i18n, url, config ) {
	const { createElement: h, useState, useEffect, useMemo, useRef, createRoot, Fragment } = element;
	const { __, sprintf } = i18n;
	const { SeoPanel } = window.nowOpenSeo;
	const STEP = 50;
	// Larger sites check on request, so opening the overview stays quick.
	const AUTOMATIC = 500;

	const ISSUES = {
		description_missing: { label: __( 'No description', 'now-open-seo' ), status: 'bad' },
		title_missing: { label: __( 'No title', 'now-open-seo' ), status: 'bad' },
		title_duplicate: { label: __( 'Same title twice', 'now-open-seo' ), status: 'bad' },
		canonical_invalid: { label: __( 'Invalid canonical URL', 'now-open-seo' ), status: 'bad' },
		title_long: { label: __( 'Title too long', 'now-open-seo' ), status: 'warn' },
		description_long: { label: __( 'Description too long', 'now-open-seo' ), status: 'warn' },
		social_image_missing: { label: __( 'No share image', 'now-open-seo' ), status: 'warn' },
		image_alt: { label: __( 'Images without text', 'now-open-seo' ), status: 'warn' },
		image_weight: { label: __( 'Heavy images', 'now-open-seo' ), status: 'warn' },
		hidden: { label: __( 'Hidden from search', 'now-open-seo' ), status: 'off' },
	};

	const load = ( type, page ) => apiFetch( { path: url.addQueryArgs( '/now-open-seo/v1/audit', { type, page } ) } );

	/* Only the browser sees all pages at once, so it finds equal titles. */
	function withDuplicates( rows ) {
		const count = new Map();
		const listed = new Set();
		for ( const row of rows ) {
			if ( ! row.issues.includes( 'hidden' ) && row.title ) {
				listed.add( row );
				count.set( row.title, ( count.get( row.title ) || 0 ) + 1 );
			}
		}
		return rows.map( ( row ) => ( listed.has( row ) && count.get( row.title ) > 1 ? { ...row, issues: [ 'title_duplicate', ...row.issues ] } : row ) );
	}

	function countIssues( rows ) {
		const counts = new Map();
		for ( const row of rows ) {
			for ( const id of row.issues ) {
				if ( ISSUES[ id ] ) {
					counts.set( id, ( counts.get( id ) || 0 ) + 1 );
				}
			}
		}
		return Object.keys( ISSUES )
			.map( ( id ) => ( { id, count: counts.get( id ) || 0 } ) )
			.filter( ( { count } ) => count );
	}

	function normalizeValues( values ) {
		const normalized = {};
		for ( const key of Object.keys( values || {} ).sort() ) {
			const val = values[ key ];
			if ( val === undefined || val === null || val === '' || ( key.startsWith( 'robots_' ) && val === true ) ) {
				continue;
			}
			normalized[ key ] = val;
		}
		return JSON.stringify( normalized );
	}

	/**
	 * Reads the audit page by page.
	 *
	 * @param {number} limit Wait for start() when the site has more items; 0 for no limit.
	 */
	function useAudit( limit ) {
		const [ rows, setRows ] = useState( [] );
		const [ total, setTotal ] = useState( null );
		const [ state, setState ] = useState( 'loading' );
		const [ error, setError ] = useState( '' );
		const first = useRef( null );
		const mounted = useRef( true );
		const waiting = useRef( false );
		const read = async () => {
			setError( '' );
			setState( 'loading' );
			try {
				first.current ??= await Promise.all( [ load( 'post', 1 ), load( 'term', 1 ) ] );
				if ( ! mounted.current ) {
					return;
				}
				const [ posts, terms ] = first.current;
				const sum = posts.total + terms.total;
				setTotal( sum );
				if ( limit && sum > limit && ! waiting.current ) {
					waiting.current = true;
					setState( 'waiting' );
					return;
				}
				setRows( [ ...posts.items, ...terms.items ] );
				for ( const [ type, { pages } ] of [ [ 'post', posts ], [ 'term', terms ] ] ) {
					for ( let page = 2; page <= pages; page++ ) {
						const { items } = await load( type, page );
						if ( ! mounted.current ) {
							return;
						}
						setRows( ( current ) => [ ...current, ...items ] );
					}
				}
				setState( 'done' );
			} catch ( failure ) {
				if ( ! mounted.current ) {
					return;
				}
				first.current = null;
				setError( failure.message || __( 'Could not load content.', 'now-open-seo' ) );
				setState( 'failed' );
			}
		};
		useEffect( () => {
			mounted.current = true;
			read();
			return () => {
				mounted.current = false;
			};
		}, [] );
		const replace = ( next ) => setRows( ( current ) => current.map( ( row ) => ( row.kind === next.kind && row.id === next.id ? next : row ) ) );
		return { rows: useMemo( () => withDuplicates( rows ), [ rows ] ), total, state, error, start: read, replace };
	}

	const Pill = ( { id } ) => {
		const info = ISSUES[ id ];
		return info ? h( 'span', { className: 'now-open-seo-pill is-' + info.status }, info.label ) : null;
	};
	const Score = ( { value } ) => value !== null && h( 'span', { className: 'now-open-seo-pill is-' + ( value >= 80 ? 'good' : value >= 50 ? 'warn' : 'bad' ), title: __( 'Score from 0 to 100', 'now-open-seo' ) }, value );

	// A manual canonical may hold a lone percent sign.
	const readable = ( address ) => {
		try {
			return decodeURI( address );
		} catch {
			return address;
		}
	};

	function Row( { row, draft, isOpen, onOpen, onDraft, onSaved, onNext } ) {
		const values = draft || row.values;
		const [ message, setMessage ] = useState( '' );
		const [ busy, setBusy ] = useState( false );
		const saved = __( 'Saved.', 'now-open-seo' );
		useEffect( () => {
			if ( ! isOpen ) {
				setMessage( '' );
			}
		}, [ isOpen ] );
		const save = async ( andNext ) => {
			setBusy( true );
			// Cleared fields are sent empty, because missing ones stay as they are.
			const cleared = Object.fromEntries( Object.keys( row.values ).filter( ( key ) => ! ( key in values ) ).map( ( key ) => [ key, null ] ) );
			try {
				const next = await apiFetch( { path: '/now-open-seo/v1/values', method: 'POST', data: { type: row.kind, id: row.id, values: { ...cleared, ...values } } } );
				setMessage( saved );
				onSaved( next, draft );
				if ( andNext ) {
					onNext();
				}
			} catch ( failure ) {
				setMessage( failure.message );
			}
			setBusy( false );
		};
		return h(
			'li',
			{ className: 'now-open-seo-row' + ( isOpen ? ' is-open' : '' ) },
			h(
				'div',
				null,
				h( 'div', { className: 'now-open-seo-row__name' }, `${ config.types[ row.type ] || row.type } · ${ row.name }` ),
				h( 'div', { className: 'now-open-seo-row__title' }, row.title || __( 'No title', 'now-open-seo' ) ),
				row.description && h( 'p', { className: 'now-open-seo-row__text' }, row.description )
			),
			h( 'div', { className: 'now-open-seo-row__issues' }, h( Score, { value: row.score } ), row.issues.map( ( id ) => h( Pill, { key: id, id } ) ), ! isOpen && draft && h( 'span', { className: 'now-open-seo-pill is-warn' }, __( 'Not saved', 'now-open-seo' ) ) ),
			h(
				'div',
				{ className: 'now-open-seo-row__actions' },
				h( 'a', { href: row.url, target: '_blank', rel: 'noreferrer' }, __( 'View', 'now-open-seo' ) ),
				row.edit && h( 'a', { href: row.edit }, __( 'Open editor', 'now-open-seo' ) ),
				/* translators: %s: page title. */
				h( 'button', { type: 'button', className: 'button', 'aria-expanded': isOpen, 'aria-label': isOpen ? undefined : sprintf( __( 'Edit SEO of %s', 'now-open-seo' ), row.name ), onClick: () => onOpen( isOpen ? null : row ) }, isOpen ? __( 'Close', 'now-open-seo' ) : __( 'Edit SEO', 'now-open-seo' ) )
			),
			isOpen &&
				h(
					'div',
					{ className: 'now-open-seo-row__editor' },
					h( 'div', { className: 'now-open-seo-panel' }, h( SeoPanel, { type: row.kind, id: row.id, value: values, onChange: onDraft, getDraft: () => ( {} ), draftVersion: 0 } ) ),
					h(
						'div',
						{ className: 'now-open-seo-row__save' },
						h( 'button', { type: 'button', className: 'button button-primary', disabled: busy, onClick: () => save( false ) }, __( 'Save', 'now-open-seo' ) ),
						onNext && h( 'button', { type: 'button', className: 'button', disabled: busy, onClick: () => save( true ) }, __( 'Save and open next', 'now-open-seo' ) ),
						draft && h( 'button', { type: 'button', className: 'button-link', disabled: busy, onClick: () => onDraft( row.values ) }, __( 'Discard changes', 'now-open-seo' ) ),
						h( 'span', { role: 'status' }, draft && message === saved ? '' : message )
					)
				)
		);
	}

	function ContentList() {
		const { rows, total, state, error, start: retry, replace } = useAudit( 0 );
		const start = new URLSearchParams( window.location.search ).get( 'issue' );
		const [ issue, setIssue ] = useState( ISSUES[ start ] ? start : '' );
		const [ type, setType ] = useState( '' );
		const [ search, setSearch ] = useState( '' );
		const [ shown, setShown ] = useState( STEP );
		const [ open, setOpen ] = useState( null );
		// The open row stays in the list after its problem is solved.
		const [ kept, setKept ] = useState( [] );
		// Unsaved values by row, kept here so that they survive filtering.
		const [ drafts, setDrafts ] = useState( {} );
		const hasDrafts = Object.values( drafts ).some( Boolean );
		useEffect( () => {
			const warn = ( event ) => event.preventDefault();
			if ( hasDrafts ) {
				window.addEventListener( 'beforeunload', warn );
			}
			return () => window.removeEventListener( 'beforeunload', warn );
		}, [ hasDrafts ] );
		const key = ( row ) => `${ row.kind }:${ row.id }`;
		const pick = ( change ) => ( value ) => {
			change( value );
			setShown( STEP );
			setKept( [] );
			setOpen( null );
		};

		const inType = rows.filter( ( row ) => ! type || row.type === type );
		const words = search.trim().toLowerCase();
		const found = inType.filter( ( row ) =>
			( ! issue || row.issues.includes( issue ) || kept.includes( key( row ) ) ) &&
			( ! words || [ row.name, row.title, row.description, readable( row.url ) ].some( ( text ) => text.toLowerCase().includes( words ) ) )
		);
		const visible = found.slice( 0, shown );
		const openRow = ( row ) => {
			setOpen( row && key( row ) );
			if ( row ) {
				setKept( ( current ) => [ ...current, key( row ) ] );
			}
		};
		const filter = ( id, label, count ) =>
			h( 'button', { key: id, type: 'button', 'aria-pressed': issue === id, onClick: () => pick( setIssue )( id ) }, label, h( 'b', null, count ) );

		return h(
			Fragment,
			null,
			error && h( 'div', { className: 'notice notice-error inline' }, h( 'p', null, error, ' ', h( 'button', { type: 'button', className: 'button button-small', onClick: retry }, __( 'Retry', 'now-open-seo' ) ) ) ),
			h(
				'div',
				{ className: 'now-open-seo-filters', role: 'group', 'aria-label': __( 'Filter by problem', 'now-open-seo' ) },
				filter( '', __( 'All', 'now-open-seo' ), inType.length ),
				countIssues( inType ).map( ( { id, count } ) => filter( id, ISSUES[ id ].label, count ) )
			),
			h(
				'div',
				{ className: 'now-open-seo-toolbar' },
				h( 'input', { type: 'search', value: search, placeholder: __( 'Search titles, descriptions and addresses', 'now-open-seo' ), 'aria-label': __( 'Search content', 'now-open-seo' ), onChange: ( event ) => pick( setSearch )( event.target.value ) } ),
				h(
					'select',
					{ value: type, 'aria-label': __( 'Content type', 'now-open-seo' ), onChange: ( event ) => pick( setType )( event.target.value ) },
					h( 'option', { value: '' }, __( 'All content types', 'now-open-seo' ) ),
					Object.entries( config.types ).filter( ( [ name ] ) => rows.some( ( row ) => row.type === name ) ).map( ( [ name, label ] ) => h( 'option', { key: name, value: name }, label ) )
				),
				state === 'loading' && total !== null && h( 'progress', { max: total, value: rows.length, 'aria-label': __( 'Loading…', 'now-open-seo' ) } )
			),
			state === 'loading' && ! rows.length && h( 'p', { className: 'now-open-seo-loading' }, __( 'Loading…', 'now-open-seo' ) ),
			state === 'done' && ! found.length && h( 'p', { className: 'now-open-seo-box' }, __( 'Nothing matches. Choose another filter.', 'now-open-seo' ) ),
			h(
				'ul',
				{ className: 'now-open-seo-rows' },
				visible.map( ( row, index ) =>
					h( Row, {
						key: key( row ),
						row,
						isOpen: open === key( row ),
						onOpen: openRow,
						draft: drafts[ key( row ) ],
						onDraft: ( values ) => setDrafts( ( current ) => ( { ...current, [ key( row ) ]: normalizeValues( values ) === normalizeValues( row.values ) ? undefined : values } ) ),
						onSaved: ( next, sent ) => {
							replace( next );
							// Text typed while saving stays a draft.
							setDrafts( ( current ) => ( current[ key( row ) ] === sent ? { ...current, [ key( row ) ]: undefined } : current ) );
						},
						onNext: found[ index + 1 ] && ( () => {
							if ( index + 1 >= shown ) {
								setShown( ( current ) => current + STEP );
							}
							openRow( found[ index + 1 ] );
						} ),
					} )
				)
			),
			found.length > shown &&
				h(
					'p',
					{ className: 'now-open-seo-more' },
					/* translators: %d: number of further items. */
					h( 'button', { type: 'button', className: 'button', onClick: () => setShown( shown + STEP ) }, sprintf( __( 'Show more (%d left)', 'now-open-seo' ), found.length - shown ) )
				)
		);
	}

	function Summary() {
		const { rows, total, state, error, start } = useAudit( AUTOMATIC );
		if ( error ) {
			return h( 'p', null, error, ' ', h( 'button', { type: 'button', className: 'button button-small', onClick: start }, __( 'Retry', 'now-open-seo' ) ) );
		}
		if ( state === 'waiting' ) {
			/* translators: %d: number of pages. */
			return h( 'p', null, h( 'button', { type: 'button', className: 'button', onClick: start }, sprintf( __( 'Check %d pages', 'now-open-seo' ), total ) ) );
		}
		if ( state === 'loading' ) {
			return h( 'p', { className: 'now-open-seo-loading' }, __( 'Checking your content…', 'now-open-seo' ), ' ', total !== null && h( 'progress', { max: total, value: rows.length } ) );
		}
		const issues = countIssues( rows );
		const good = rows.filter( ( row ) => ! row.issues.length ).length;
		return h(
			Fragment,
			null,
			/* translators: 1: pages without problems, 2: all pages. */
			h( 'p', null, sprintf( __( '%1$d of %2$d pages have no problems.', 'now-open-seo' ), good, rows.length ) ),
			h(
				'div',
				{ className: 'now-open-seo-tiles' },
				issues.map( ( { id, count } ) => h( 'a', { key: id, className: 'is-' + ISSUES[ id ].status, href: url.addQueryArgs( config.url, { issue: id } ) }, h( 'strong', null, count ), ISSUES[ id ].label ) )
			),
			h( 'a', { className: 'button', href: config.url }, __( 'Show all content', 'now-open-seo' ) )
		);
	}

	const mount = ( id, component ) => {
		const target = document.getElementById( id );
		if ( target ) {
			createRoot( target ).render( h( component ) );
		}
	};
	mount( 'now-open-seo-content', ContentList );
	mount( 'now-open-seo-summary', Summary );
} )( window.wp.element, window.wp.apiFetch, window.wp.i18n, window.wp.url, window.nowOpenSeoContent );
