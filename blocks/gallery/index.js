/**
 * Bloc « MesGalleries » (JavaScript natif, sans compilation).
 */
( function ( wp ) {
	'use strict';

	var el = wp.element.createElement;
	var Fragment = wp.element.Fragment;
	var __ = wp.i18n.__;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var BlockControls = wp.blockEditor.BlockControls;
	var c = wp.components;
	var useSelect = wp.data.useSelect;
	var ServerSideRender = wp.serverSideRender;

	function editUrl( id ) {
		return wp.url.addQueryArgs( 'post.php', { post: id, action: 'edit' } );
	}

	wp.blocks.registerBlockType( 'mesgalleries/gallery', {
		edit: function ( props ) {
			var id = props.attributes.id;
			var blockProps = useBlockProps();

			var data = useSelect( function ( select ) {
				var query = { per_page: 100, status: 'publish,draft,private,future', orderby: 'title', order: 'asc', _fields: 'id,title,status' };
				return {
					galleries: select( 'core' ).getEntityRecords( 'postType', 'mg_gallery', query ),
					loading: ! select( 'core' ).hasFinishedResolution( 'getEntityRecords', [ 'postType', 'mg_gallery', query ] )
				};
			}, [] );

			var options = [ { value: 0, label: __( '— Choisir une galerie —', 'mesgalleries' ) } ];
			( data.galleries || [] ).forEach( function ( g ) {
				var title = ( g.title && ( g.title.raw || g.title.rendered ) ) || ( '#' + g.id );
				options.push( { value: g.id, label: title + ( g.status !== 'publish' ? ' (' + g.status + ')' : '' ) } );
			} );

			var select = el( c.SelectControl, {
				label: __( 'Galerie', 'mesgalleries' ),
				value: id,
				options: options,
				onChange: function ( v ) {
					props.setAttributes( { id: parseInt( v, 10 ) || 0 } );
				},
				__nextHasNoMarginBottom: true,
				__next40pxDefaultSize: true
			} );

			var layouts = ( window.MesGalleriesBlock && window.MesGalleriesBlock.layouts ) || {};
			var layoutOptions = [ { value: '', label: __( 'Comme réglé dans la galerie', 'mesgalleries' ) } ];
			Object.keys( layouts ).forEach( function ( k ) {
				layoutOptions.push( { value: k, label: layouts[ k ] } );
			} );
			var colOptions = [ { value: '', label: __( 'Comme réglé dans la galerie', 'mesgalleries' ) }, { value: 'auto', label: __( 'Auto', 'mesgalleries' ) } ];
			for ( var n = 1; n <= 6; n++ ) {
				colOptions.push( { value: String( n ), label: String( n ) } );
			}
			var layout = props.attributes.layout;
			var display = id ? el( c.PanelBody, { title: __( 'Affichage pour cette page', 'mesgalleries' ), initialOpen: true },
				el( 'p', { className: 'components-base-control__help' }, __( 'Ces choix ne s’appliquent qu’à cette insertion ; les réglages de la galerie ne changent pas.', 'mesgalleries' ) ),
				el( c.SelectControl, {
					label: __( 'Mise en page', 'mesgalleries' ),
					value: layout,
					options: layoutOptions,
					onChange: function ( v ) {
						props.setAttributes( { layout: v } );
					},
					__nextHasNoMarginBottom: true,
					__next40pxDefaultSize: true
				} ),
				( layout === 'grid' || layout === 'masonry' || ( ! layout ) ) ? el( c.SelectControl, {
					label: __( 'Colonnes (Grille, Masonry)', 'mesgalleries' ),
					value: props.attributes.columns,
					options: colOptions,
					onChange: function ( v ) {
						props.setAttributes( { columns: v } );
					},
					__nextHasNoMarginBottom: true,
					__next40pxDefaultSize: true
				} ) : null,
				el( c.TextControl, {
					type: 'number',
					min: 0,
					label: __( 'Images par page', 'mesgalleries' ),
					help: __( '0 = comme réglé dans la galerie.', 'mesgalleries' ),
					value: props.attributes.perPage || 0,
					onChange: function ( v ) {
						props.setAttributes( { perPage: Math.max( 0, parseInt( v, 10 ) || 0 ) } );
					},
					__nextHasNoMarginBottom: true,
					__next40pxDefaultSize: true
				} )
			) : null;

			var inspector = el( InspectorControls, null,
				display,
				el( c.PanelBody, { title: __( 'Galerie', 'mesgalleries' ) },
					select,
					id ? el( 'p', { style: { marginTop: '12px' } },
						el( c.ExternalLink, { href: editUrl( id ) }, __( 'Modifier la galerie et ses réglages', 'mesgalleries' ) )
					) : null,
					el( 'p', null,
						el( c.ExternalLink, { href: 'post-new.php?post_type=mg_gallery' }, __( 'Créer une nouvelle galerie', 'mesgalleries' ) )
					)
				)
			);

			if ( ! id ) {
				return el( 'div', blockProps,
					inspector,
					el( c.Placeholder, {
						icon: 'format-gallery',
						label: 'MesGalleries',
						instructions: __( 'Choisissez la galerie à afficher.', 'mesgalleries' )
					}, data.loading ? el( c.Spinner ) : select )
				);
			}

			return el( 'div', blockProps,
				inspector,
				el( BlockControls, null,
					el( c.ToolbarGroup, null,
						el( c.ToolbarButton, {
							icon: 'edit',
							label: __( 'Changer de galerie', 'mesgalleries' ),
							onClick: function () {
								props.setAttributes( { id: 0 } );
							}
						} )
					)
				),
				el( c.Disabled, null,
					el( ServerSideRender, { block: 'mesgalleries/gallery', attributes: { id: id, layout: props.attributes.layout, columns: props.attributes.columns, perPage: props.attributes.perPage } } )
				)
			);
		},
		save: function () {
			return null;
		}
	} );
}( window.wp ) );
