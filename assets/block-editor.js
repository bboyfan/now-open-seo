/* Shows the SEO panel in the block editor sidebar. The value is a REST field of
   the post, so saving, dirty state and permissions come from the editor. */
( function ( element, plugins, editor, data, i18n ) {
	const { createElement: h, Fragment, useMemo } = element;
	const { PluginSidebar, PluginSidebarMoreMenuItem } = editor;
	const { useSelect, useDispatch, select } = data;
	const title = i18n.__( 'Search and sharing (SEO)', 'now-open-seo' );

	function Panel() {
		const { id, value, postTitle, excerpt, blocks } = useSelect( ( registry ) => {
			const store = registry( 'core/editor' );
			return {
				id: store.getCurrentPostId(),
				// Undefined while the post loads.
				value: store.getEditedPostAttribute( 'now_open_seo' ),
				postTitle: store.getEditedPostAttribute( 'title' ),
				excerpt: store.getEditedPostAttribute( 'excerpt' ),
				blocks: store.getEditorBlocks(),
			};
		}, [] );
		// A new object only when the draft changed; serializing the post here would run on every key press.
		const draftVersion = useMemo( () => ( {} ), [ postTitle, excerpt, blocks ] );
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
