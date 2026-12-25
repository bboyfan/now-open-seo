/* Shows the SEO panel in the block editor sidebar. The value is a REST field of
   the post, so saving, dirty state and permissions come from the editor. */
( function ( element, plugins, editor, data, i18n ) {
	const { createElement: h, Fragment, useMemo } = element;
	const { PluginSidebar, PluginSidebarMoreMenuItem } = editor;
	const { useSelect, useDispatch, select } = data;
	const title = i18n.__( 'Search and sharing (SEO)', 'now-open-seo' );

	function Panel() {
		const { id, value, postTitle, excerpt, blocks, editedBlocks, featuredMedia, slug, categories } = useSelect( ( registry ) => {
			const store = registry( 'core/editor' );
			return {
				id: store.getCurrentPostId(),
				// Undefined while the post loads.
				value: store.getEditedPostAttribute( 'now_open_seo' ),
				postTitle: store.getEditedPostAttribute( 'title' ),
				excerpt: store.getEditedPostAttribute( 'excerpt' ),
				// Change signals for the content. Reading `content` here would serialize the post on every store change.
				blocks: registry( 'core/block-editor' ).getBlocks(),
				editedBlocks: store.getEditedPostAttribute( 'blocks' ),
				featuredMedia: store.getEditedPostAttribute( 'featured_media' ),
				slug: store.getEditedPostAttribute( 'slug' ),
				categories: store.getEditedPostAttribute( 'categories' ),
			};
		}, [] );
		// A new object only when the draft changed.
		const draftVersion = useMemo( () => ( {} ), [ postTitle, excerpt, blocks, editedBlocks, featuredMedia, slug, categories ] );
		const { editPost } = useDispatch( 'core/editor' );
		if ( ! value ) {
			return null;
		}
		const getDraft = () => {
			const store = select( 'core/editor' );
			return {
				title: store.getEditedPostAttribute( 'title' ) || '',
				excerpt: store.getEditedPostAttribute( 'excerpt' ) || '',
				content: store.getEditedPostContent(),
			};
		};
		return h( window.nowOpenSeo.SeoPanel, {
			type: 'post',
			id,
			value,
			onChange: ( next ) => editPost( { now_open_seo: next } ),
			getDraft,
			draftVersion,
		} );
	}

	plugins.registerPlugin( 'now-open-seo', {
		icon: 'search',
		render: () =>
			h(
				Fragment,
				null,
				h( PluginSidebarMoreMenuItem, { target: 'now-open-seo' }, title ),
				h( PluginSidebar, { name: 'now-open-seo', title }, h( 'div', { className: 'now-open-seo-panel', style: { padding: '16px' } }, h( Panel ) ) )
			),
	} );
} )( window.wp.element, window.wp.plugins, window.wp.editor, window.wp.data, window.wp.i18n );
