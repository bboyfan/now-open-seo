( function ( blocks, blockEditor, components, element, i18n ) {
	const { createElement: h, Fragment } = element;
	const { InspectorControls, useBlockProps } = blockEditor;
	const { PanelBody, TextControl, ToggleControl, SelectControl } = components;
	const { __ } = i18n;

	blocks.registerBlockType( 'now-open-seo/preferred-source', {
		edit: ( { attributes, setAttributes } ) => {
			const { label, domain, showIcon, mode, theme, lang } = attributes;
			const props = useBlockProps( { className: 'now-open-seo-preferred-source' } );
			return h(
				Fragment,
				null,
				h(
					InspectorControls,
					null,
					h(
						PanelBody,
						{ title: __( 'Favorites button', 'now-open-seo' ) },
						h( TextControl, {
							label: __( 'Button label', 'now-open-seo' ),
							value: label,
							placeholder: __( 'Add to favorites', 'now-open-seo' ),
							help: mode === 'google' ? __( 'Google’s button has its own translated label.', 'now-open-seo' ) : undefined,
							onChange: ( next ) => setAttributes( { label: next } ),
						} ),
						h( TextControl, {
							label: __( 'Domain', 'now-open-seo' ),
							value: domain,
							help: __( 'Used by the link; Google’s button always adds the site it is on. Leave empty to use this site.', 'now-open-seo' ),
							onChange: ( next ) => setAttributes( { domain: next } ),
						} ),
						h( SelectControl, {
							label: __( 'Mode', 'now-open-seo' ),
							value: mode,
							options: [
								{ label: __( 'Direct link', 'now-open-seo' ), value: 'link' },
								{ label: __( 'Custom Google button', 'now-open-seo' ), value: 'custom' },
								{ label: __( 'Google rendered button', 'now-open-seo' ), value: 'google' },
							],
							onChange: ( next ) => setAttributes( { mode: next } ),
						} ),
						h( SelectControl, {
							label: __( 'Theme', 'now-open-seo' ),
							value: theme,
							options: [
								{ label: __( 'Light', 'now-open-seo' ), value: 'light' },
								{ label: __( 'Dark', 'now-open-seo' ), value: 'dark' },
							],
							onChange: ( next ) => setAttributes( { theme: next } ),
						} ),
						h( TextControl, {
							label: __( 'Language code', 'now-open-seo' ),
							value: lang,
							placeholder: 'zh-TW',
							onChange: ( next ) => setAttributes( { lang: next } ),
						} ),
						h( ToggleControl, {
							label: __( 'Show Google icon', 'now-open-seo' ),
							checked: showIcon,
							onChange: ( next ) => setAttributes( { showIcon: next } ),
						} )
					)
				),
				h(
					'div',
					props,
					h(
						'a',
						{
							className: 'now-open-seo-preferred-source__link',
							href: '#',
							onClick: ( event ) => event.preventDefault(),
						},
						( mode !== 'google' && label ) || __( 'Add to favorites', 'now-open-seo' )
					)
				)
			);
		},
	} );
} )( window.wp.blocks, window.wp.blockEditor, window.wp.components, window.wp.element, window.wp.i18n );
