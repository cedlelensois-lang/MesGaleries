/**
 * MesGalleries – Photothèque (page de gestion et sélecteur de l'écran galerie).
 *
 * MesGalleriesLibraryApp.mount( element, { mode: 'manage' | 'pick', onPick: fn, onCancel: fn } )
 */
( function ( $ ) {
	'use strict';

	var C = window.MesGalleriesLibrary || {};
	var t = C.i18n || {};

	function fmt( s ) {
		var args = Array.prototype.slice.call( arguments, 1 );
		var i = 0;
		return String( s || '' ).replace( /%(d|s)/g, function () {
			return args[ i++ ];
		} );
	}
	function esc( s ) {
		return String( s == null ? '' : s ).replace( /[&<>"']/g, function ( c ) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ c ];
		} );
	}
	function post( action, data ) {
		return $.post( C.ajaxUrl, $.extend( { action: 'mesgalleries_lib_' + action, nonce: C.nonce }, data || {} ) );
	}
	function errorText( xhr ) {
		var r = xhr && xhr.responseJSON;
		return ( r && r.data && r.data.message ) || t.error;
	}

	/* ================================================================== */
	function App( root, opts ) {
		this.root = root;
		this.mode = opts.mode || 'manage';
		this.opts = opts;
		this.state = { scope: 'library', folder: 0, tag: 0, s: '', order: 'date_desc', page: 1 };
		this.items = [];
		this.selected = {};
		this.selectedOrder = [];
		this.lastClicked = null;
		this.folders = [];
		this.tags = [];
		this.request = null;
		this.build();
		this.loadFolders();
		this.load( true );
	}

	App.prototype.build = function () {
		var pick = this.mode === 'pick';
		var html =
			'<div class="mgl' + ( pick ? ' mgl-pick' : '' ) + '">' +
				'<aside class="mgl-side">' +
					'<div class="mgl-side-head"><strong>' + esc( t.folders ) + '</strong>' +
						( C.canFolders ? '<button type="button" class="button-link mgl-new-folder">+ ' + esc( t.newFolder ) + '</button>' : '' ) +
					'</div>' +
					'<ul class="mgl-folders"></ul>' +
					( pick ? '' : '<p class="mgl-hint">' + esc( t.dragHint ) + '</p>' ) +
				'</aside>' +
				'<section class="mgl-main">' +
					'<div class="mgl-toolbar">' +
						'<select class="mgl-scope" aria-label="' + esc( t.scopeLibrary ) + '"><option value="library">' + esc( t.scopeLibrary ) + '</option><option value="all">' + esc( t.scopeAll ) + '</option></select>' +
						'<input type="search" class="mgl-search" placeholder="' + esc( t.search ) + '" aria-label="' + esc( t.search ) + '">' +
						'<select class="mgl-tag" aria-label="' + esc( t.allTags ) + '"></select>' +
						'<select class="mgl-order" aria-label="Tri"><option value="date_desc">' + esc( t.orderNew ) + '</option><option value="date_asc">' + esc( t.orderOld ) + '</option><option value="title_asc">' + esc( t.orderTitle ) + '</option></select>' +
						'<span class="mgl-total" aria-live="polite"></span>' +
						'<label class="button button-primary mgl-upload"><span class="dashicons dashicons-upload" aria-hidden="true"></span> ' + esc( t.upload ) +
							'<input type="file" class="screen-reader-text" multiple accept="image/*"></label>' +
					'</div>' +
					'<ul class="mgl-uploads" hidden></ul>' +
					'<div class="mgl-grid" role="group"></div>' +
					'<p class="mgl-empty" hidden></p>' +
					'<p class="mgl-more-wrap"><button type="button" class="button mgl-more" hidden>' + esc( t.more ) + '</button></p>' +
					'<div class="mgl-drop" hidden><span></span></div>' +
				'</section>' +
				'<div class="mgl-bar">' + ( pick ? this.pickBar() : this.manageBar() ) + '</div>' +
			'</div>';
		this.$ = $( this.root ).html( html );
		this.$grid = this.$.find( '.mgl-grid' );
		this.bind();
		this.updateBar();
	};

	App.prototype.manageBar = function () {
		var galleries = '<option value="">' + esc( t.toGallery ) + '</option>';
		( C.galleries || [] ).forEach( function ( g ) {
			galleries += '<option value="' + g.id + '">' + esc( g.title ) + '</option>';
		} );
		return '<span class="mgl-count"></span>' +
			'<button type="button" class="button-link mgl-select-all">' + esc( t.selectAll ) + '</button>' +
			'<button type="button" class="button-link mgl-clear">' + esc( t.clear ) + '</button>' +
			'<span class="mgl-sep"></span>' +
			'<span class="mgl-group"><select class="mgl-gallery">' + galleries + '</select><button type="button" class="button mgl-do-gallery" data-needs-sel>' + esc( t.add ) + '</button></span>' +
			( C.canCreate ? '<button type="button" class="button mgl-do-new" data-needs-sel>' + esc( t.newGallery ) + '</button>' : '' ) +
			'<span class="mgl-group"><select class="mgl-move" data-needs-sel></select></span>' +
			( C.canTags ? '<span class="mgl-group"><input type="text" class="mgl-tags-input" placeholder="' + esc( t.tagsPh ) + '"><button type="button" class="button mgl-do-addtags" data-needs-sel>' + esc( t.addTags ) + '</button><button type="button" class="button mgl-do-rmtags" data-needs-sel>' + esc( t.removeTags ) + '</button></span>' : '' ) +
			'<button type="button" class="button mgl-do-addlib" data-needs-sel hidden>' + esc( t.addLibrary ) + '</button>' +
			'<button type="button" class="button mgl-do-export" data-needs-sel>' + esc( t.export ) + '</button>' +
			'<button type="button" class="button-link button-link-delete mgl-do-rmlib" data-needs-sel>' + esc( t.removeLibrary ) + '</button>' +
			'<span class="mgl-msg" aria-live="polite"></span>';
	};

	App.prototype.pickBar = function () {
		return '<span class="mgl-count"></span>' +
			'<button type="button" class="button-link mgl-select-all">' + esc( t.selectAll ) + '</button>' +
			'<button type="button" class="button-link mgl-clear">' + esc( t.clear ) + '</button>' +
			'<span class="mgl-msg" aria-live="polite"></span>' +
			'<span class="mgl-spacer"></span>' +
			'<button type="button" class="button mgl-cancel">' + esc( t.cancel ) + '</button>' +
			'<button type="button" class="button button-primary mgl-do-pick" data-needs-sel></button>';
	};

	/* ---------------- Événements ---------------- */
	App.prototype.bind = function () {
		var self = this, $r = this.$;
		var searchTimer;

		$r.on( 'change', '.mgl-scope', function () {
			self.state.scope = this.value;
			$r.find( '.mgl-do-addlib' ).prop( 'hidden', this.value !== 'all' );
			self.load( true );
		} );
		$r.on( 'input', '.mgl-search', function () {
			var v = this.value;
			clearTimeout( searchTimer );
			searchTimer = setTimeout( function () {
				self.state.s = v;
				self.load( true );
			}, 350 );
		} );
		$r.on( 'change', '.mgl-tag', function () {
			self.state.tag = parseInt( this.value, 10 ) || 0;
			self.load( true );
		} );
		$r.on( 'change', '.mgl-order', function () {
			self.state.order = this.value;
			self.load( true );
		} );
		$r.on( 'click', '.mgl-more', function () {
			self.state.page++;
			self.load( false );
		} );

		// Dossiers.
		$r.on( 'click', '.mgl-folder', function () {
			self.state.folder = parseInt( $( this ).attr( 'data-id' ), 10 ) || 0;
			self.renderFolders();
			self.load( true );
		} );
		$r.on( 'click', '.mgl-new-folder', function () {
			self.createFolder();
		} );
		$r.on( 'click', '.mgl-folder-rename', function ( e ) {
			e.stopPropagation();
			self.renameFolder( parseInt( $( this ).attr( 'data-id' ), 10 ) );
		} );
		$r.on( 'click', '.mgl-folder-delete', function ( e ) {
			e.stopPropagation();
			self.deleteFolder( parseInt( $( this ).attr( 'data-id' ), 10 ) );
		} );

		// Sélection.
		$r.on( 'click', '.mgl-item', function ( e ) {
			self.toggle( parseInt( $( this ).attr( 'data-id' ), 10 ), e.shiftKey );
		} );
		$r.on( 'dblclick', '.mgl-item', function () {
			var item = self.find( parseInt( $( this ).attr( 'data-id' ), 10 ) );
			if ( item && item.editUrl && self.mode === 'manage' ) {
				window.open( item.editUrl, '_blank', 'noopener' );
			}
		} );
		$r.on( 'keydown', '.mgl-item', function ( e ) {
			var $items = $r.find( '.mgl-item' );
			var i = $items.index( this );
			var cols = Math.max( 1, Math.round( self.$grid.width() / $( this ).outerWidth( true ) ) );
			var map = { ArrowRight: 1, ArrowLeft: -1, ArrowDown: cols, ArrowUp: -cols };
			if ( e.key === ' ' || e.key === 'Enter' ) {
				e.preventDefault();
				self.toggle( parseInt( $( this ).attr( 'data-id' ), 10 ), e.shiftKey );
			} else if ( map[ e.key ] ) {
				e.preventDefault();
				$items.eq( Math.max( 0, Math.min( $items.length - 1, i + map[ e.key ] ) ) ).trigger( 'focus' );
			}
		} );
		$r.on( 'click', '.mgl-select-all', function () {
			self.items.forEach( function ( it ) {
				self.select( it, true );
			} );
			self.refreshSelection();
		} );
		$r.on( 'click', '.mgl-clear', function () {
			self.clearSelection();
		} );

		// Actions.
		$r.on( 'click', '.mgl-do-gallery', function () {
			var g = $r.find( '.mgl-gallery' ).val();
			if ( g ) {
				self.action( 'add_to_gallery', { gallery: g } );
			} else {
				$r.find( '.mgl-gallery' ).trigger( 'focus' );
			}
		} );
		$r.on( 'click', '.mgl-do-new', function () {
			var title = window.prompt( t.newGalleryName, '' );
			if ( title !== null ) {
				self.action( 'new_gallery', { title: title }, function ( d ) {
					if ( d.editUrl ) {
						window.location.href = d.editUrl;
					}
				} );
			}
		} );
		$r.on( 'change', '.mgl-move', function () {
			var v = this.value;
			this.value = '';
			if ( v !== '' ) {
				self.action( 'move', { folder: v }, null, true );
			}
		} );
		$r.on( 'click', '.mgl-do-addtags, .mgl-do-rmtags', function () {
			var tags = $.trim( $r.find( '.mgl-tags-input' ).val() );
			if ( ! tags ) {
				$r.find( '.mgl-tags-input' ).trigger( 'focus' );
				return;
			}
			self.action( $( this ).hasClass( 'mgl-do-addtags' ) ? 'add_tags' : 'remove_tags', { tags: tags }, function () {
				$r.find( '.mgl-tags-input' ).val( '' );
			}, true );
		} );
		$r.on( 'click', '.mgl-do-addlib', function () {
			self.action( 'add_library', {}, null, true );
		} );
		$r.on( 'click', '.mgl-do-rmlib', function () {
			if ( window.confirm( t.removeConfirm ) ) {
				self.action( 'remove_library', {}, null, true );
			}
		} );
		$r.on( 'click', '.mgl-do-export', function () {
			self.exportSelection();
		} );
		$r.on( 'click', '.mgl-do-pick', function () {
			var items = self.selectedOrder.map( function ( id ) {
				return self.selected[ id ];
			} );
			if ( items.length && self.opts.onPick ) {
				self.opts.onPick( items );
			}
		} );
		$r.on( 'click', '.mgl-cancel', function () {
			if ( self.opts.onCancel ) {
				self.opts.onCancel();
			}
		} );

		// Téléversement : bouton et glisser-déposer de fichiers.
		$r.on( 'change', '.mgl-upload input', function () {
			self.upload( Array.prototype.slice.call( this.files || [] ) );
			this.value = '';
		} );
		var main = $r.find( '.mgl-main' )[ 0 ];
		var depth = 0;
		var hasFiles = function ( e ) {
			var types = e.dataTransfer && e.dataTransfer.types;
			return types && Array.prototype.indexOf.call( types, 'Files' ) > -1;
		};
		main.addEventListener( 'dragenter', function ( e ) {
			if ( ! hasFiles( e ) ) {
				return;
			}
			e.preventDefault();
			depth++;
			var f = self.currentFolder();
			$r.find( '.mgl-drop span' ).text( t.drop + ( f ? ' ' + fmt( t.dropIn, f.name ) : '' ) );
			$r.find( '.mgl-drop' ).prop( 'hidden', false );
		} );
		main.addEventListener( 'dragover', function ( e ) {
			if ( hasFiles( e ) ) {
				e.preventDefault();
			}
		} );
		main.addEventListener( 'dragleave', function ( e ) {
			if ( hasFiles( e ) && --depth <= 0 ) {
				depth = 0;
				$r.find( '.mgl-drop' ).prop( 'hidden', true );
			}
		} );
		main.addEventListener( 'drop', function ( e ) {
			if ( ! hasFiles( e ) ) {
				return;
			}
			e.preventDefault();
			depth = 0;
			$r.find( '.mgl-drop' ).prop( 'hidden', true );
			self.upload( Array.prototype.slice.call( e.dataTransfer.files || [] ) );
		} );

		// Glisser des photos sur un dossier pour les y ranger.
		$r.on( 'dragstart', '.mgl-item', function ( e ) {
			var id = parseInt( $( this ).attr( 'data-id' ), 10 );
			if ( ! self.selected[ id ] ) {
				self.select( self.find( id ), true );
				self.refreshSelection();
			}
			e.originalEvent.dataTransfer.setData( 'text/x-mg-photos', self.selectedOrder.join( ',' ) );
			e.originalEvent.dataTransfer.effectAllowed = 'move';
		} );
		$r.on( 'dragover', '.mgl-folder', function ( e ) {
			var dt = e.originalEvent.dataTransfer;
			if ( dt && Array.prototype.indexOf.call( dt.types, 'text/x-mg-photos' ) > -1 && $( this ).attr( 'data-id' ) !== '0' ) {
				e.preventDefault();
				$( this ).addClass( 'is-drop' );
			}
		} );
		$r.on( 'dragleave drop', '.mgl-folder', function () {
			$( this ).removeClass( 'is-drop' );
		} );
		$r.on( 'drop', '.mgl-folder', function ( e ) {
			var data = e.originalEvent.dataTransfer.getData( 'text/x-mg-photos' );
			if ( ! data ) {
				return;
			}
			e.preventDefault();
			var target = parseInt( $( this ).attr( 'data-id' ), 10 );
			self.action( 'move', { folder: target === -1 ? 0 : target }, null, true );
		} );
	};

	/* ---------------- Dossiers ---------------- */
	App.prototype.loadFolders = function () {
		var self = this;
		post( 'folders' ).done( function ( r ) {
			if ( ! r || ! r.success ) {
				return;
			}
			self.folders = r.data.folders;
			self.tags = r.data.tags;
			self.counts = { total: r.data.total, unfiled: r.data.unfiled };
			self.renderFolders();
			self.renderTagFilter();
		} );
	};

	App.prototype.tree = function () {
		var children = {};
		this.folders.forEach( function ( f ) {
			( children[ f.parent ] = children[ f.parent ] || [] ).push( f );
		} );
		var out = [];
		var walk = function ( parent, depth ) {
			( children[ parent ] || [] ).forEach( function ( f ) {
				out.push( { f: f, depth: depth } );
				walk( f.id, depth + 1 );
			} );
		};
		walk( 0, 0 );
		return out;
	};

	App.prototype.renderFolders = function () {
		var self = this, cur = this.state.folder, counts = this.counts || {};
		var li = function ( id, name, count, depth, tools ) {
			return '<li><button type="button" class="mgl-folder' + ( cur === id ? ' is-active' : '' ) + '" data-id="' + id + '" style="padding-left:' + ( 10 + depth * 16 ) + 'px"' + ( cur === id ? ' aria-current="true"' : '' ) + '>' +
				'<span class="dashicons ' + ( id > 0 ? 'dashicons-category' : ( id === -1 ? 'dashicons-portfolio' : 'dashicons-format-gallery' ) ) + '" aria-hidden="true"></span>' +
				'<span class="mgl-folder-name">' + esc( name ) + '</span>' +
				( count !== null ? '<span class="mgl-folder-count">' + count + '</span>' : '' ) +
				'</button>' + ( tools || '' ) + '</li>';
		};
		var html = li( 0, t.allPhotos, counts.total == null ? null : counts.total, 0 ) + li( -1, t.unfiled, counts.unfiled == null ? null : counts.unfiled, 0 );
		this.tree().forEach( function ( n ) {
			var tools = '';
			if ( self.mode === 'manage' ) {
				tools = '<span class="mgl-folder-tools">' +
					( C.canFolders ? '<button type="button" class="mgl-folder-rename" data-id="' + n.f.id + '" title="' + esc( t.rename ) + '" aria-label="' + esc( t.rename + ' ' + n.f.name ) + '"><span class="dashicons dashicons-edit" aria-hidden="true"></span></button>' : '' ) +
					( C.canDelFolders ? '<button type="button" class="mgl-folder-delete" data-id="' + n.f.id + '" title="' + esc( t.delete ) + '" aria-label="' + esc( t.delete + ' ' + n.f.name ) + '"><span class="dashicons dashicons-trash" aria-hidden="true"></span></button>' : '' ) +
					'</span>';
			}
			html += li( n.f.id, n.f.name, n.f.count, n.depth, tools );
		} );
		this.$.find( '.mgl-folders' ).html( html );

		// Liste « Déplacer vers… ».
		var opts = '<option value="">' + esc( t.moveTo ) + '</option><option value="0">' + esc( t.unfiled ) + '</option>';
		this.tree().forEach( function ( n ) {
			opts += '<option value="' + n.f.id + '">' + new Array( n.depth + 1 ).join( '— ' ) + esc( n.f.name ) + '</option>';
		} );
		this.$.find( '.mgl-move' ).html( opts );
	};

	App.prototype.renderTagFilter = function () {
		var cur = this.state.tag;
		var html = '<option value="0">' + esc( t.allTags ) + '</option><option value="-1"' + ( cur === -1 ? ' selected' : '' ) + '>' + esc( t.untagged ) + '</option>';
		this.tags.forEach( function ( tag ) {
			html += '<option value="' + tag.id + '"' + ( cur === tag.id ? ' selected' : '' ) + '>' + esc( tag.name ) + ' (' + tag.count + ')</option>';
		} );
		this.$.find( '.mgl-tag' ).html( html );
	};

	App.prototype.currentFolder = function () {
		var id = this.state.folder;
		for ( var i = 0; i < this.folders.length; i++ ) {
			if ( this.folders[ i ].id === id ) {
				return this.folders[ i ];
			}
		}
		return null;
	};

	App.prototype.createFolder = function () {
		var self = this, parent = this.currentFolder();
		var name = window.prompt( parent ? fmt( t.newFolderIn, parent.name ) : t.newFolderRoot, '' );
		if ( ! name || ! $.trim( name ) ) {
			return;
		}
		post( 'folder_save', { op: 'create', name: name, parent: parent ? parent.id : 0 } )
			.done( function ( r ) {
				if ( r && r.success ) {
					self.state.folder = r.data.id;
					self.loadFolders();
					self.load( true );
				}
			} )
			.fail( function ( xhr ) {
				self.message( errorText( xhr ) );
			} );
	};

	App.prototype.renameFolder = function ( id ) {
		var self = this, f = this.folders.filter( function ( x ) {
			return x.id === id;
		} )[ 0 ];
		var name = f ? window.prompt( t.renamePrompt, f.name ) : null;
		if ( ! name || ! $.trim( name ) || name === f.name ) {
			return;
		}
		post( 'folder_save', { op: 'rename', id: id, name: name } )
			.done( function () {
				self.loadFolders();
			} )
			.fail( function ( xhr ) {
				self.message( errorText( xhr ) );
			} );
	};

	App.prototype.deleteFolder = function ( id ) {
		var self = this, f = this.folders.filter( function ( x ) {
			return x.id === id;
		} )[ 0 ];
		if ( ! f || ! window.confirm( fmt( t.deleteConfirm, f.name ) ) ) {
			return;
		}
		post( 'folder_save', { op: 'delete', id: id } )
			.done( function () {
				if ( self.state.folder === id ) {
					self.state.folder = 0;
				}
				self.loadFolders();
				self.load( true );
			} )
			.fail( function ( xhr ) {
				self.message( errorText( xhr ) );
			} );
	};

	/* ---------------- Grille ---------------- */
	App.prototype.load = function ( reset ) {
		var self = this;
		if ( reset ) {
			this.state.page = 1;
		}
		if ( this.request ) {
			this.request.abort();
		}
		this.$.find( '.mgl-total' ).text( t.loading );
		this.request = post( 'query', this.state );
		this.request
			.done( function ( r ) {
				if ( ! r || ! r.success ) {
					return;
				}
				self.items = reset ? r.data.items : self.items.concat( r.data.items );
				self.renderGrid( reset ? null : r.data.items );
				self.$.find( '.mgl-total' ).text( fmt( t.total, r.data.total ) );
				self.$.find( '.mgl-more' ).prop( 'hidden', r.data.page >= r.data.pages );
				var empty = ! self.items.length;
				var filtered = self.state.s || self.state.tag;
				self.$.find( '.mgl-empty' ).prop( 'hidden', ! empty ).text( filtered ? t.emptyFilter : t.empty );
			} )
			.fail( function ( xhr, status ) {
				if ( status !== 'abort' ) {
					self.$.find( '.mgl-total' ).text( errorText( xhr ) );
				}
			} );
	};

	App.prototype.itemHtml = function ( it ) {
		var sel = !! this.selected[ it.id ];
		var title = it.title + ( it.tags.length ? ' — ' + it.tags.join( ', ' ) : '' );
		return '<div class="mgl-item' + ( sel ? ' is-selected' : '' ) + '" role="checkbox" tabindex="0" data-id="' + it.id + '" aria-checked="' + sel + '" aria-label="' + esc( it.title ) + '" draggable="' + ( this.mode === 'manage' ) + '" title="' + esc( title ) + '">' +
			'<img src="' + esc( it.thumb ) + '" alt="' + esc( it.title ) + '" loading="lazy" draggable="false">' +
			'<span class="mgl-check" aria-hidden="true"></span>' +
			( ! it.inLibrary ? '<span class="mgl-badge">' + esc( t.outside ) + '</span>' : '' ) +
			'<span class="mgl-name" aria-hidden="true">' + esc( it.title ) + '</span>' +
			'</div>';
	};

	App.prototype.renderGrid = function ( appended ) {
		var self = this;
		var html = ( appended || this.items ).map( function ( it ) {
			return self.itemHtml( it );
		} ).join( '' );
		if ( appended ) {
			this.$grid.append( html );
		} else {
			this.$grid.html( html );
		}
	};

	App.prototype.find = function ( id ) {
		for ( var i = 0; i < this.items.length; i++ ) {
			if ( this.items[ i ].id === id ) {
				return this.items[ i ];
			}
		}
		return this.selected[ id ] || null;
	};

	/* ---------------- Sélection ---------------- */
	App.prototype.select = function ( item, on ) {
		if ( ! item ) {
			return;
		}
		if ( on && ! this.selected[ item.id ] ) {
			this.selected[ item.id ] = item;
			this.selectedOrder.push( item.id );
		} else if ( ! on && this.selected[ item.id ] ) {
			delete this.selected[ item.id ];
			this.selectedOrder = this.selectedOrder.filter( function ( id ) {
				return id !== item.id;
			} );
		}
	};

	App.prototype.toggle = function ( id, range ) {
		var self = this;
		var item = this.find( id );
		if ( range && this.lastClicked !== null ) {
			var ids = this.items.map( function ( it ) {
				return it.id;
			} );
			var a = ids.indexOf( this.lastClicked ), b = ids.indexOf( id );
			if ( a > -1 && b > -1 ) {
				ids.slice( Math.min( a, b ), Math.max( a, b ) + 1 ).forEach( function ( x ) {
					self.select( self.find( x ), true );
				} );
				this.lastClicked = id;
				this.refreshSelection();
				return;
			}
		}
		this.select( item, ! this.selected[ id ] );
		this.lastClicked = id;
		this.refreshSelection();
	};

	App.prototype.clearSelection = function () {
		this.selected = {};
		this.selectedOrder = [];
		this.lastClicked = null;
		this.refreshSelection();
	};

	App.prototype.refreshSelection = function () {
		var self = this;
		this.$grid.find( '.mgl-item' ).each( function () {
			var on = !! self.selected[ parseInt( this.getAttribute( 'data-id' ), 10 ) ];
			this.classList.toggle( 'is-selected', on );
			this.setAttribute( 'aria-checked', on ? 'true' : 'false' );
		} );
		this.updateBar();
	};

	App.prototype.updateBar = function () {
		var n = this.selectedOrder.length;
		this.$.find( '.mgl-count' ).text( fmt( t.selected, n ) );
		this.$.find( '[data-needs-sel]' ).prop( 'disabled', ! n );
		this.$.find( '.mgl-bar' ).toggleClass( 'has-selection', n > 0 );
		this.$.find( '.mgl-do-pick' ).text( fmt( t.pickAdd, n ) );
	};

	App.prototype.message = function ( text ) {
		var $m = this.$.find( '.mgl-msg' ).text( text || '' );
		clearTimeout( this.msgTimer );
		if ( text ) {
			this.msgTimer = setTimeout( function () {
				$m.text( '' );
			}, 6000 );
		}
	};

	/* ---------------- Actions ---------------- */
	App.prototype.action = function ( op, extra, then, reload ) {
		var self = this;
		if ( ! this.selectedOrder.length ) {
			return;
		}
		var $btns = this.$.find( '.mgl-bar button, .mgl-bar select' ).prop( 'disabled', true );
		this.message( t.loading );
		post( 'action', $.extend( { op: op, ids: this.selectedOrder }, extra ) )
			.done( function ( r ) {
				if ( ! r || ! r.success ) {
					self.message( t.error );
					return;
				}
				self.message( r.data.message || t.done );
				if ( then ) {
					then( r.data );
				}
				if ( reload ) {
					self.clearSelection();
					self.loadFolders();
					self.load( true );
				}
			} )
			.fail( function ( xhr ) {
				self.message( errorText( xhr ) );
			} )
			.always( function () {
				$btns.prop( 'disabled', false );
				self.updateBar();
			} );
	};

	App.prototype.exportSelection = function () {
		if ( ! this.selectedOrder.length ) {
			return;
		}
		// Formulaire POST : pas de limite de longueur d'URL pour les grandes sélections.
		var $f = $( '<form method="post" target="_self" hidden/>' ).attr( 'action', C.exportUrl );
		$.each( { action: 'mesgalleries_export', _wpnonce: C.exportNonce, ids: this.selectedOrder.join( ',' ), size: 'original' }, function ( k, v ) {
			$( '<input type="hidden"/>' ).attr( 'name', k ).val( v ).appendTo( $f );
		} );
		$f.appendTo( document.body ).trigger( 'submit' ).remove();
	};

	/* ---------------- Téléversement ---------------- */
	App.prototype.upload = function ( files ) {
		var self = this;
		var $list = this.$.find( '.mgl-uploads' ).prop( 'hidden', false );
		var folder = this.state.folder > 0 ? this.state.folder : 0;
		var queue = [];
		files.forEach( function ( file ) {
			var $li = $( '<li/>' ).text( file.name + ' — ' );
			var $st = $( '<span class="mgl-up-status"/>' ).appendTo( $li );
			$list.append( $li );
			if ( ! /^image\//.test( file.type ) ) {
				$li.addClass( 'is-error' );
				$st.text( t.notImage );
			} else if ( C.maxUpload && file.size > C.maxUpload ) {
				$li.addClass( 'is-error' );
				$st.text( t.tooBig );
			} else {
				$st.text( '…' );
				queue.push( { file: file, $li: $li, $st: $st } );
			}
		} );
		var uploadedAny = false;
		var next = function () {
			var job = queue.shift();
			if ( ! job ) {
				if ( uploadedAny ) {
					self.loadFolders();
					self.load( true );
				}
				setTimeout( function () {
					$list.find( 'li:not(.is-error)' ).remove();
					if ( ! $list.children().length ) {
						$list.prop( 'hidden', true );
					}
				}, 4000 );
				return;
			}
			var fd = new window.FormData();
			fd.append( 'action', 'mesgalleries_lib_upload' );
			fd.append( 'nonce', C.nonce );
			fd.append( 'folder', folder );
			fd.append( 'file', job.file );
			job.$st.text( t.uploading );
			$.ajax( {
				url: C.ajaxUrl,
				method: 'POST',
				data: fd,
				processData: false,
				contentType: false,
				xhr: function () {
					var x = $.ajaxSettings.xhr();
					if ( x.upload ) {
						x.upload.addEventListener( 'progress', function ( e ) {
							if ( e.lengthComputable ) {
								job.$st.text( t.uploading + ' ' + Math.round( e.loaded / e.total * 100 ) + ' %' );
							}
						} );
					}
					return x;
				}
			} )
				.done( function ( r ) {
					if ( r && r.success && r.data.item ) {
						uploadedAny = true;
						job.$li.addClass( 'is-done' );
						job.$st.text( t.uploaded );
						// Les photos envoyées sont sélectionnées d'office (pratique pour les ajouter à une galerie).
						self.select( r.data.item, true );
						self.updateBar();
					} else {
						job.$li.addClass( 'is-error' );
						job.$st.text( ( r && r.data && r.data.message ) || t.error );
					}
				} )
				.fail( function ( xhr ) {
					job.$li.addClass( 'is-error' );
					job.$st.text( errorText( xhr ) );
				} )
				.always( next );
		};
		next();
	};

	/* ================================================================== */
	window.MesGalleriesLibraryApp = {
		mount: function ( el, opts ) {
			return new App( el, opts || {} );
		}
	};

	$( function () {
		var el = document.getElementById( 'mg-library-app' );
		if ( el ) {
			window.MesGalleriesLibraryApp.mount( el, { mode: 'manage' } );
		}
	} );
}( jQuery ) );
