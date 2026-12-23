/**
 * Block editor: adds a whole-block link setting to the supported blocks.
 */
( function ( wp ) {
	var el = wp.element.createElement;
	var Fragment = wp.element.Fragment;
	var useState = wp.element.useState;
	var __ = wp.i18n.__;
	var blockEditor = wp.blockEditor;
	var components = wp.components;

	// The server's list, including blocks added with the wholelink_supported_blocks filter.
	var BLOCKS = window.wholelinkEditor && window.wholelinkEditor.blocks ? window.wholelinkEditor.blocks : [ 'core/group', 'core/column', 'core/cover', 'core/media-text' ];
	var LinkControl = blockEditor.LinkControl || blockEditor.__experimentalLinkControl;

	wp.hooks.addFilter( 'blocks.registerBlockType', 'wholelink/attribute', function ( settings, name ) {
		if ( BLOCKS.indexOf( name ) === -1 ) {
			return settings;
		}

		var usesContext = ( settings.usesContext || [] ).filter( function ( key ) {
			return key !== 'postId' && key !== 'postType';
		} );
		return Object.assign( {}, settings, {
			attributes: Object.assign( {}, settings.attributes, { wholelink: { type: 'object' } } ),
			usesContext: usesContext.concat( [ 'postId', 'postType' ] ),
		} );
	} );

	// Mirrors the server's fallback to the block's text: any inner block with text gives the link a name, except a shortcode or a nested linked block.
	function hasText( blocks ) {
		return blocks.some( function ( block ) {
			if ( block.name === 'core/shortcode' || block.attributes.wholelink ) {
				return false;
			}
			if ( block.name === 'core/post-title' || block.name === 'core/post-excerpt' ) {
				return true;
			}
			var text = block.attributes.content || block.attributes.text || block.attributes.value || '';
			if ( String( text ).replace( /<[^>]*>/g, '' ).trim() !== '' ) {
				return true;
			}
			return hasText( block.innerBlocks || [] );
		} );
	}

	// Inline styles keep the editor to a single file.
	var STYLES = {
		popover: { padding: '16px', width: '320px', display: 'grid', gap: '12px' },
		title: { margin: 0, fontWeight: 600 },
		help: { margin: '-8px 0 0', fontSize: '12px', color: '#757575' },
		actions: { display: 'flex', gap: '8px' },
		post: { display: 'flex', width: '100%', justifyContent: 'flex-start', padding: '12px 16px', height: 'auto', borderBottom: '1px solid #e0e0e0', borderRadius: 0 },
		link: { display: 'grid', gap: '8px', marginBottom: '16px' },
		url: { overflowWrap: 'anywhere' },
		address: { overflowWrap: 'anywhere', fontSize: '12px', color: '#757575' },
	};

	var OPTIONS = [
		{ id: 'newTab', setting: 'opensInNewTab', title: __( 'Open in new tab', 'wholelink' ) },
		{ id: 'nofollow', setting: 'nofollow', title: __( 'Mark as nofollow', 'wholelink' ) },
		{ id: 'sponsored', setting: 'sponsored', title: __( 'Mark as sponsored', 'wholelink' ) },
	];

	// Checkboxes, as in the link control's own settings.
	function optionToggles( link, update ) {
		return OPTIONS.map( function ( option ) {
			return el( components.CheckboxControl, {
				key: option.id,
				__nextHasNoMarginBottom: true,
				label: option.title,
				checked: !! link[ option.id ],
				onChange: function ( checked ) {
					var changes = {};
					changes[ option.id ] = checked;
					update( changes );
				},
			} );
		} );
	}

	// Same control and options as the core Button block's link popover.
	function LinkPicker( props ) {
		if ( LinkControl ) {
			var value = { url: props.link.url || '', title: props.link.title || undefined };
			OPTIONS.forEach( function ( option ) {
				value[ option.setting ] = !! props.link[ option.id ];
			} );
			return el( LinkControl, {
				value: value,
				settings: OPTIONS.map( function ( option ) {
					return { id: option.setting, title: option.title };
				} ),
				onChange: function ( next ) {
					var changes = { url: next.url || '', post: false };
					// A picked suggestion carries an id and its title; a typed address has no title of its own.
					if ( next.id ) {
						changes.title = next.title || '';
					} else if ( changes.url !== props.link.url ) {
						changes.title = '';
					}
					OPTIONS.forEach( function ( option ) {
						changes[ option.id ] = !! next[ option.setting ];
					} );
					props.onChange( changes );
				},
				onRemove: props.onRemove,
			} );
		}

		return el(
			'div',
			{ style: STYLES.popover },
			el( blockEditor.URLInput, {
				value: props.link.url || '',
				onChange: function ( url, post ) {
					props.onChange( { url: url, title: post && post.title ? post.title : '', post: false } );
				},
			} ),
			optionToggles( props.link, props.onChange ),
			el( components.Button, { variant: 'link', isDestructive: true, onClick: props.onRemove }, __( 'Remove link', 'wholelink' ) )
		);
	}

	function LinkSettings( props ) {
		var clientId = props.clientId;
		var link = props.attributes.wholelink || {};
		var popover = useState( null );
		var toolbarButton = useState( null );

		var state = wp.data.useSelect(
			function ( select ) {
				var store = select( 'core/block-editor' );
				return {
					inTemplate: store.getBlockParentsByBlockName( clientId, 'core/post-template' ).length > 0,
					hasText: hasText( store.getBlocks( clientId ) ),
				};
			},
			[ clientId ]
		);

		function update( changes ) {
			var next = Object.assign( {}, link, changes );
			Object.keys( next ).forEach( function ( key ) {
				if ( ! next[ key ] ) {
					delete next[ key ];
				}
			} );
			props.setAttributes( { wholelink: next.url || next.post ? next : undefined } );
		}

		function remove() {
			props.setAttributes( { wholelink: undefined } );
			popover[ 1 ]( null );
		}

		// Opens the one link popover next to the toolbar button or the panel button that was pressed.
		function openFrom( element ) {
			popover[ 1 ]( popover[ 0 ] === element ? null : element );
		}

		// The server links "this post" only inside a post template, so a block moved out of the loop has no link.
		var inTemplate = state.inTemplate && !! props.context.postId;
		var isPostLink = !! link.post && inTemplate;
		var isLinked = !! link.url || isPostLink;

		var popoverContent;
		if ( isPostLink ) {
			popoverContent = el(
				'div',
				{ style: STYLES.popover },
				el( 'p', { style: STYLES.title }, __( 'Current post', 'wholelink' ) ),
				el( 'p', { style: STYLES.help }, __( 'Each post in the Query Loop links to itself.', 'wholelink' ) ),
				optionToggles( link, update ),
				el(
					'div',
					{ style: STYLES.actions },
					el( components.Button, {
						variant: 'secondary',
						onClick: function () {
							update( { post: false } );
						},
					}, __( 'Use another link', 'wholelink' ) ),
					el( components.Button, { variant: 'tertiary', isDestructive: true, onClick: remove }, __( 'Remove', 'wholelink' ) )
				)
			);
		} else {
			popoverContent = el(
				Fragment,
				null,
				inTemplate &&
					! link.url &&
					el(
						components.Button,
						{
							style: STYLES.post,
							icon: 'admin-post',
							onClick: function () {
								update( { post: true, url: '', title: '' } );
							},
						},
						__( 'Link to this post', 'wholelink' )
					),
				el( LinkPicker, { link: link, onChange: update, onRemove: remove } )
			);
		}

		var panel = [];
		if ( link.post && ! inTemplate ) {
			panel.push(
				el(
					components.Notice,
					{
						key: 'outside',
						status: 'warning',
						isDismissible: false,
						actions: [ { label: __( 'Remove link', 'wholelink' ), onClick: remove } ],
					},
					__( 'Link to this post works only inside a Query Loop, so this block has no link here.', 'wholelink' )
				)
			);
		}
		if ( inTemplate ) {
			panel.push(
				el( components.ToggleControl, {
					key: 'post',
					__nextHasNoMarginBottom: true,
					label: __( 'Link to this post', 'wholelink' ),
					help: __( 'Each post in the Query Loop links to itself.', 'wholelink' ),
					checked: !! link.post,
					onChange: function ( checked ) {
						update( { post: checked, url: '', title: '' } );
					},
				} )
			);
		}
		if ( isLinked ) {
			panel.push(
				el(
					'div',
					{ key: 'current', style: STYLES.link },
					isPostLink || ! link.title
						? el( 'span', { style: STYLES.url }, isPostLink ? __( 'Current post', 'wholelink' ) : link.url )
						: el(
							'span',
							{ style: STYLES.url },
							el( 'strong', null, link.title ),
							el( 'br' ),
							el( 'span', { style: STYLES.address }, link.url )
						),
					el(
						'div',
						{ style: STYLES.actions },
						el( components.Button, {
							variant: 'secondary',
							size: 'small',
							onClick: function ( event ) {
								openFrom( event.currentTarget );
							},
						}, __( 'Edit', 'wholelink' ) ),
						el( components.Button, { variant: 'tertiary', size: 'small', isDestructive: true, onClick: remove }, __( 'Remove', 'wholelink' ) )
					)
				),
				el( components.TextControl, {
					key: 'label',
					__nextHasNoMarginBottom: true,
					label: __( 'Link label', 'wholelink' ),
					help: __( 'Read out by screen readers. When empty, the post title, the first heading or the block\'s text is used.', 'wholelink' ),
					value: link.label || '',
					onChange: function ( value ) {
						update( { label: value } );
					},
				} ),
				el( components.SelectControl, {
					key: 'hover',
					__nextHasNoMarginBottom: true,
					label: __( 'Hover effect', 'wholelink' ),
					help: props.name === 'core/cover'
						? __( 'Shown on the site, not in the editor. On a Cover, Lift adds only the shadow.', 'wholelink' )
						: __( 'Shown on the site, not in the editor.', 'wholelink' ),
					value: link.hover || '',
					options: [
						{ value: '', label: __( 'Underline headings', 'wholelink' ) },
						{ value: 'lift', label: __( 'Lift', 'wholelink' ) },
						{ value: 'none', label: __( 'None', 'wholelink' ) },
					],
					onChange: function ( value ) {
						update( { hover: value } );
					},
				} )
			);
			if ( ! link.label && ! link.post && ! state.hasText ) {
				panel.push(
					el(
						components.Notice,
						{ key: 'notice', status: 'warning', isDismissible: false },
						__( 'This block has no text, so screen readers announce the image description or the link address. Add a link label that says where the link goes.', 'wholelink' )
					)
				);
			}
		} else if ( ! link.post ) {
			panel.push(
				el( components.Button, {
					key: 'add',
					variant: 'secondary',
					icon: 'admin-links',
					onClick: function ( event ) {
						openFrom( event.currentTarget );
					},
				}, __( 'Add link', 'wholelink' ) )
			);
		}

		return el(
			Fragment,
			null,
			el(
				blockEditor.BlockControls,
				{ group: 'block' },
				el( components.ToolbarButton, {
					ref: toolbarButton[ 1 ],
					icon: 'admin-links',
					label: __( 'Link whole block', 'wholelink' ),
					isPressed: isLinked,
					onClick: function () {
						openFrom( toolbarButton[ 0 ] );
					},
				} )
			),
			popover[ 0 ] &&
				el(
					components.Popover,
					{
						anchor: popover[ 0 ],
						placement: 'bottom',
						focusOnMount: 'firstElement',
						onClose: function () {
							popover[ 1 ]( null );
						},
					},
					popoverContent
				),
			el(
				blockEditor.InspectorControls,
				null,
				el( components.PanelBody, { title: __( 'Whole block link', 'wholelink' ) }, panel )
			)
		);
	}

	var withLinkSettings = wp.compose.createHigherOrderComponent( function ( BlockEdit ) {
		return function ( props ) {
			if ( BLOCKS.indexOf( props.name ) === -1 ) {
				return el( BlockEdit, props );
			}
			return el( Fragment, null, el( BlockEdit, props ), props.isSelected && el( LinkSettings, props ) );
		};
	}, 'withWholelinkSettings' );

	wp.hooks.addFilter( 'editor.BlockEdit', 'wholelink/link-settings', withLinkSettings );

	// Drawn just outside the block's edge: a Cover's positioned image paints over anything inside it.
	var MARKER = { outline: '1px dashed var(--wp-admin-theme-color, #3858e9)', outlineOffset: '0' };

	// Query Loop iterations other than the active one are previews without the post template above them.
	function isPreview( settings ) {
		// Reading the old key directly logs a deprecation since WordPress 6.8.
		return 'isPreviewMode' in settings ? !! settings.isPreviewMode : !! settings.__unstableIsPreviewMode;
	}

	var withLinkMarker = wp.compose.createHigherOrderComponent( function ( BlockListBlock ) {
		function MarkedBlock( props ) {
			var link = props.attributes.wholelink || {};
			var clientId = props.clientId;
			var marked = wp.data.useSelect(
				function ( select ) {
					if ( ! link.url && ! link.post ) {
						return false;
					}
					var store = select( 'core/block-editor' );
					if ( store.isBlockSelected( clientId ) ) {
						return false;
					}
					if ( link.url ) {
						return true;
					}
					return store.getBlockParentsByBlockName( clientId, 'core/post-template' ).length > 0 || isPreview( store.getSettings() );
				},
				[ clientId, link.url, link.post ]
			);

			if ( ! marked ) {
				return el( BlockListBlock, props );
			}
			var wrapperProps = props.wrapperProps || {};
			return el( BlockListBlock, Object.assign( {}, props, {
				wrapperProps: Object.assign( {}, wrapperProps, { style: Object.assign( {}, wrapperProps.style, MARKER ) } ),
			} ) );
		}

		return function ( props ) {
			return el( BLOCKS.indexOf( props.name ) === -1 ? BlockListBlock : MarkedBlock, props );
		};
	}, 'withWholelinkMarker' );

	wp.hooks.addFilter( 'editor.BlockListBlock', 'wholelink/link-marker', withLinkMarker );
} )( window.wp );
