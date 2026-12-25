/* Editor view of the Breadcrumbs block. The trail depends on the visited page, so an example stands in. */
( function ( blocks, blockEditor, element, i18n ) {
	const { createElement: h } = element;
	const { __ } = i18n;
	const link = ( label ) => h( 'li', null, h( 'a', { href: '#', onClick: ( event ) => event.preventDefault() }, label ) );

	blocks.registerBlockType( 'now-open-seo/breadcrumbs', {
		edit: () =>
			h(
				'nav',
				blockEditor.useBlockProps( { className: 'now-open-seo-breadcrumbs', 'aria-label': __( 'Breadcrumbs', 'now-open-seo' ) } ),
				h(
					'ol',
					null,
					link( __( 'Home', 'now-open-seo' ) ),
					link( __( 'Category', 'now-open-seo' ) ),
					h( 'li', null, h( 'span', { 'aria-current': 'page' }, __( 'Current page', 'now-open-seo' ) ) )
				)
			),
	} );
} )( window.wp.blocks, window.wp.blockEditor, window.wp.element, window.wp.i18n );
