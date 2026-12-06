/**
 * MesGalleries – écran d'édition d'une galerie.
 */
( function ( $ ) {
	'use strict';

	var cfg = window.MesGalleriesAdmin || {};
	var t = cfg.i18n || {};

	function post( action, data ) {
		return $.post( cfg.ajaxUrl, $.extend( { action: action, nonce: cfg.nonce }, data || {} ) );
	}

	$( function () {
		/* ---------- Source : manuelle / mots-clés ---------- */
		function syncSource() {
			var mode = $( 'input[name="mg_source[mode]"]:checked' ).val() || 'manual';
			$( '.mg-source-panel' ).each( function () {
				this.hidden = $( this ).attr( 'data-mg-panel' ) !== mode;
			} );
			$( '.mg-source-switch label' ).each( function () {
				$( this ).toggleClass( 'is-active', $( this ).find( 'input' ).is( ':checked' ) );
			} );
		}
		$( document ).on( 'change', 'input[name="mg_source[mode]"]', syncSource );
		syncSource();

		/* ---------- Sélection manuelle ---------- */
		var $list = $( '#mg-items-list' );
		var frame = null;

		function toggleEmpty() {
			$( '#mg-items-empty' ).prop( 'hidden', $list.children().length > 0 );
		}

		function appendItem( id, url, alt ) {
			if ( $list.find( 'input[name="mg_items[]"][value="' + parseInt( id, 10 ) + '"]' ).length ) {
				return;
			}
			var $li = $( '<li class="mg-item-thumb"/>' ).attr( 'data-id', id );
			$( '<img/>' ).attr( { src: url, alt: alt || '' } ).appendTo( $li );
			$( '<input type="hidden" name="mg_items[]"/>' ).val( id ).appendTo( $li );
			$( '<button type="button" class="mg-remove"/>' ).attr( 'aria-label', t.remove ).text( '\u00d7' ).appendTo( $li );
			$list.append( $li );
		}

		/* ---------- Piocher dans la photothèque ---------- */
		var $modal = null;
		var lastFocus = null;
		function closePicker() {
			if ( ! $modal ) {
				return;
			}
			$modal.remove();
			$modal = null;
			$( document.documentElement ).removeClass( 'mgl-modal-open' );
			$( document ).off( 'keydown.mgpick' );
			if ( lastFocus ) {
				lastFocus.focus();
			}
		}
		$( '#mg-pick-library' ).on( 'click', function () {
			if ( ! window.MesGalleriesLibraryApp ) {
				return;
			}
			lastFocus = this;
			$modal = $(
				'<div class="mgl-modal" role="dialog" aria-modal="true"><div class="mgl-modal-box">' +
					'<div class="mgl-modal-head"><h2 class="mgl-modal-title"></h2><button type="button" class="mgl-modal-close">&times;</button></div>' +
					'<div class="mgl-modal-body"></div>' +
				'</div></div>'
			).appendTo( document.body );
			$modal.attr( 'aria-label', t.pickTitle ).find( '.mgl-modal-title' ).text( t.pickTitle );
			$modal.find( '.mgl-modal-close' ).attr( 'aria-label', t.close ).on( 'click', closePicker );
			$( document.documentElement ).addClass( 'mgl-modal-open' );
			$( document ).on( 'keydown.mgpick', function ( e ) {
				if ( e.key === 'Escape' && ! $( e.target ).is( 'input, select' ) ) {
					closePicker();
				}
			} );
			window.MesGalleriesLibraryApp.mount( $modal.find( '.mgl-modal-body' )[ 0 ], {
				mode: 'pick',
				onPick: function ( items ) {
					items.forEach( function ( it ) {
						appendItem( it.id, it.small || it.thumb, it.title );
					} );
					toggleEmpty();
					$( 'input[name="mg_source[mode]"][value="manual"]' ).prop( 'checked', true ).trigger( 'change' );
					closePicker();
				},
				onCancel: closePicker
			} );
			$modal.find( '.mgl-search' ).trigger( 'focus' );
		} );

		if ( $list.length && $.fn.sortable ) {
			$list.sortable( { items: '> li', placeholder: 'mg-item-placeholder', tolerance: 'pointer', cursor: 'move' } );
		}

		$list.on( 'click', '.mg-remove', function ( e ) {
			e.preventDefault();
			$( this ).closest( 'li' ).remove();
			toggleEmpty();
		} );

		$( '#mg-clear-items' ).on( 'click', function ( e ) {
			e.preventDefault();
			if ( $list.children().length && window.confirm( t.confirmAll ) ) {
				$list.empty();
				toggleEmpty();
			}
		} );

		$( '#mg-add-media' ).on( 'click', function ( e ) {
			e.preventDefault();
			if ( ! window.wp || ! wp.media ) {
				return;
			}
			if ( ! frame ) {
				frame = wp.media( {
					title: t.mediaTitle,
					button: { text: t.mediaButton },
					library: { type: 'image' },
					multiple: 'add'
				} );
				frame.on( 'open', function () {
					frame.state().get( 'selection' ).reset();
				} );
				frame.on( 'select', function () {
					frame.state().get( 'selection' ).each( function ( att ) {
						var a = att.toJSON();
						if ( a.type !== 'image' ) {
							return;
						}
						var size = a.sizes && ( a.sizes.thumbnail || a.sizes.medium || a.sizes.full );
						appendItem( a.id, size ? size.url : a.url, a.alt || a.title || '' );
					} );
					toggleEmpty();
				} );
			}
			frame.open();
		} );

		/* ---------- Mots-clés ---------- */
		$( '#mg-source-taxonomy' ).on( 'change', function () {
			var $inc = $( '#mg-terms-include' ), $exc = $( '#mg-terms-exclude' );
			$inc.add( $exc ).addClass( 'is-loading' );
			post( 'mesgalleries_terms', { taxonomy: this.value } )
				.done( function ( r ) {
					if ( r && r.success ) {
						$inc.html( r.data.include );
						$exc.html( r.data.exclude );
						$( '.mg-children-row' ).prop( 'hidden', ! r.data.hierarchical );
						$( '#mg-preview' ).empty();
					}
				} )
				.fail( function () {
					window.alert( t.error );
				} )
				.always( function () {
					$inc.add( $exc ).removeClass( 'is-loading' );
				} );
		} );

		$( document ).on( 'input', '.mg-term-search', function () {
			var q = this.value.toLowerCase().trim();
			$( this ).siblings( '.mg-term-list' ).find( 'li' ).each( function () {
				this.hidden = q !== '' && $( this ).text().toLowerCase().indexOf( q ) === -1;
			} );
		} );

		// Un terme ne peut pas être à la fois inclus et exclu.
		$( document ).on( 'change', '.mg-terms input[type=checkbox]', function () {
			if ( ! this.checked ) {
				return;
			}
			var other = this.name.indexOf( '[exclude]' ) > -1 ? 'terms' : 'exclude';
			$( 'input[name="mg_source[' + other + '][]"][value="' + this.value + '"]' ).prop( 'checked', false );
		} );

		$( '#mg-preview-btn' ).on( 'click', function () {
			var $out = $( '#mg-preview' );
			var $fields = $( '#mg-items' ).find( '[name^="mg_source"]' );
			if ( ! $fields.filter( 'input[name="mg_source[terms][]"]:checked' ).length ) {
				$out.text( t.noTerms );
				return;
			}
			$out.text( t.loading );
			$.post( cfg.ajaxUrl, $fields.serialize() + '&' + $.param( { action: 'mesgalleries_preview', nonce: cfg.nonce } ) )
				.done( function ( r ) {
					if ( ! r || ! r.success ) {
						$out.text( t.error );
						return;
					}
					$out.empty();
					$( '<p class="mg-preview-count"/>' ).text( t.found.replace( '%d', r.data.count ) ).appendTo( $out );
					var $grid = $( '<div class="mg-preview-grid"/>' ).appendTo( $out );
					$.each( r.data.thumbs, function ( i, th ) {
						$( '<img/>' ).attr( { src: th.url, alt: th.alt, loading: 'lazy' } ).appendTo( $grid );
					} );
				} )
				.fail( function () {
					$out.text( t.error );
				} );
		} );

		/* ---------- Onglets de réglages ---------- */
		var $tabs = $( '.mg-tab' );
		function activate( $tab, focus ) {
			$tabs.attr( { 'aria-selected': 'false', tabindex: '-1' } );
			$tab.attr( { 'aria-selected': 'true', tabindex: '0' } );
			$( '.mg-tab-panel' ).prop( 'hidden', true );
			$( '#' + $tab.attr( 'aria-controls' ) ).prop( 'hidden', false );
			if ( focus ) {
				$tab.trigger( 'focus' );
			}
			try {
				window.sessionStorage.setItem( 'mgActiveTab', $tab.attr( 'id' ) );
			} catch ( err ) {}
		}
		$tabs.on( 'click', function () {
			activate( $( this ), false );
		} );
		$tabs.on( 'keydown', function ( e ) {
			var i = $tabs.index( this );
			if ( e.key === 'ArrowDown' || e.key === 'ArrowRight' ) {
				e.preventDefault();
				activate( $tabs.eq( ( i + 1 ) % $tabs.length ), true );
			} else if ( e.key === 'ArrowUp' || e.key === 'ArrowLeft' ) {
				e.preventDefault();
				activate( $tabs.eq( ( i - 1 + $tabs.length ) % $tabs.length ), true );
			}
		} );
		try {
			var saved = window.sessionStorage.getItem( 'mgActiveTab' );
			if ( saved && document.getElementById( saved ) ) {
				activate( $( '#' + saved ), false );
			}
		} catch ( err ) {}

		/* ---------- Réglages propres à une mise en page ---------- */
		function syncLayout() {
			var layout = $( 'input[name="mg_settings[layout]"]:checked' ).val();
			$( '.mg-layout-tile' ).each( function () {
				$( this ).toggleClass( 'is-active', $( this ).find( 'input' ).is( ':checked' ) );
			} );
			$( '[data-mg-layouts]' ).each( function () {
				var list = ( $( this ).attr( 'data-mg-layouts' ) || '' ).split( ' ' );
				$( this ).toggle( list.indexOf( layout ) > -1 );
			} );
		}
		$( document ).on( 'change', 'input[name="mg_settings[layout]"]', syncLayout );
		syncLayout();

		/* ---------- Sélecteurs de couleur ---------- */
		if ( $.fn.wpColorPicker ) {
			$( '.mg-color' ).wpColorPicker();
		}

		/* ---------- Éditeur CSS ---------- */
		if ( cfg.codeEditor && window.wp && wp.codeEditor && document.getElementById( 'mg-custom-css' ) ) {
			wp.codeEditor.initialize( 'mg-custom-css', cfg.codeEditor );
		}

		/* ---------- Code court ---------- */
		$( '#mg-copy-shortcode' ).on( 'click', function () {
			var $btn = $( this ), input = document.getElementById( 'mg-shortcode-input' ), label = $btn.text();
			function done() {
				$btn.text( t.copied );
				setTimeout( function () {
					$btn.text( label );
				}, 1500 );
			}
			if ( navigator.clipboard && window.isSecureContext ) {
				navigator.clipboard.writeText( input.value ).then( done );
			} else {
				input.select();
				document.execCommand( 'copy' );
				done();
			}
		} );

		/* ---------- Préparer les miniatures (par lots, sans bloquer le serveur) ---------- */
		$( '#mg-warm-cache' ).on( 'click', function () {
			var $btn = $( this ), $bar = $( '#mg-warm-progress' ), $status = $( '.mg-warm-status' );
			var gallery = $btn.data( 'gallery' );
			$btn.prop( 'disabled', true );
			$bar.prop( 'hidden', false ).val( 0 );
			function step( offset ) {
				post( 'mesgalleries_warm_cache', { gallery: gallery, offset: offset } )
					.done( function ( r ) {
						if ( ! r || ! r.success ) {
							$status.text( t.error );
							$btn.prop( 'disabled', false );
							return;
						}
						var d = r.data;
						$bar.val( d.total ? Math.round( d.offset / d.total * 100 ) : 100 );
						if ( d.done ) {
							$status.text( t.warmDone );
							$btn.prop( 'disabled', false );
						} else {
							$status.text( t.warming.replace( '%1$d', d.offset ).replace( '%2$d', d.total ) );
							step( d.offset );
						}
					} )
					.fail( function () {
						// Erreur du serveur : le bouton redevient cliquable pour reprendre.
						$status.text( t.error );
						$btn.prop( 'disabled', false );
					} );
			}
			step( 0 );
		} );

		/* ---------- Doublons ---------- */
		$( '#mg-dupes-run' ).on( 'click', function () {
			var $btn = $( this ), $bar = $( '#mg-dupes-progress' ), $status = $( '#mg-dupes-status' ), $out = $( '#mg-dupes-results' );
			var data = { gallery: $btn.data( 'gallery' ), level: $( '#mg-dupes-level' ).val(), names: $( '#mg-dupes-names' ).is( ':checked' ) ? '1' : '0' };
			$btn.prop( 'disabled', true );
			$out.empty();
			$bar.prop( 'hidden', false ).val( 0 );
			$status.text( t.loading );
			function step( offset ) {
				post( 'mesgalleries_dupes', $.extend( { offset: offset }, data ) )
					.done( function ( r ) {
						if ( ! r || ! r.success ) {
							$status.text( ( r && r.data && r.data.message ) || t.error );
							$btn.prop( 'disabled', false );
							return;
						}
						var d = r.data;
						$bar.val( d.total ? Math.round( d.offset / d.total * 100 ) : 100 );
						if ( ! d.done ) {
							$status.text( t.dupesProgress.replace( '%1$d', d.offset ).replace( '%2$d', d.total ) );
							step( d.offset );
							return;
						}
						$btn.prop( 'disabled', false );
						$bar.prop( 'hidden', true );
						$status.text( d.groups.length ? t.dupesFound.replace( '%d', d.groups.length ) : t.dupesNone );
						if ( ! d.visual ) {
							$( '<p class="description"/>' ).text( t.dupesNoVisual ).appendTo( $status );
						}
						if ( d.groups.length && ! d.manual ) {
							$( '<p class="notice notice-info inline"/>' ).text( t.notManual ).appendTo( $out );
						}
						renderGroups( d.groups, d.manual, $out );
					} )
					.fail( function () {
						$status.text( t.error );
						$btn.prop( 'disabled', false );
					} );
			}
			step( 0 );
		} );

		function renderGroups( groups, manual, $out ) {
			groups.forEach( function ( g ) {
				var label = [];
				if ( g.reasons.indexOf( 'identical' ) > -1 ) {
					label.push( t.identical );
				}
				if ( g.reasons.indexOf( 'similar' ) > -1 && g.similarity !== null ) {
					label.push( t.similar.replace( '%d', g.similarity ).replace( '%%', '%' ) );
				}
				if ( g.reasons.indexOf( 'name' ) > -1 ) {
					label.push( t.sameName );
				}
				// La version la plus grande (puis la plus lourde) est signalée comme la meilleure.
				var best = g.items.slice().sort( function ( a, b ) {
					return ( b.w * b.h - a.w * a.h ) || ( b.kb - a.kb );
				} )[ 0 ];
				var $g = $( '<div class="mg-dupe-group"/>' ).appendTo( $out );
				$( '<h4/>' ).text( label.join( ' · ' ) ).appendTo( $g );
				var $row = $( '<div class="mg-dupe-row"/>' ).appendTo( $g );
				g.items.forEach( function ( it ) {
					var $c = $( '<div class="mg-dupe-card"/>' ).appendTo( $row );
					if ( it.id === best.id ) {
						$c.addClass( 'is-best' );
						$( '<span class="mg-dupe-best"/>' ).text( t.best ).appendTo( $c );
					}
					$( '<img/>' ).attr( { src: it.thumb, alt: it.title, loading: 'lazy' } ).appendTo( $c );
					$( '<strong/>' ).text( it.title ).appendTo( $c );
					$( '<span class="mg-dupe-meta"/>' ).text( it.file ).appendTo( $c );
					$( '<span class="mg-dupe-meta"/>' ).text( it.w + ' × ' + it.h + ' px · ' + it.kb + ' Ko · ' + it.date ).appendTo( $c );
					var $actions = $( '<span class="mg-dupe-actions"/>' ).appendTo( $c );
					if ( manual && it.manual ) {
						$( '<button type="button" class="button button-small"/>' ).text( t.removeFrom ).on( 'click', function () {
							$list.find( 'li[data-id="' + it.id + '"]' ).remove();
							toggleEmpty();
							$c.addClass( 'is-removed' );
							$( this ).replaceWith( $( '<em/>' ).text( t.removed ) );
						} ).appendTo( $actions );
					}
					if ( it.editUrl ) {
						$( '<a target="_blank" rel="noopener"/>' ).attr( 'href', it.editUrl ).text( t.editMedia ).appendTo( $actions );
					}
				} );
			} );
		}

		/* ---------- Cache ---------- */
		$( '#mg-clear-cache' ).on( 'click', function () {
			var $btn = $( this ), $status = $( '.mg-cache-status' );
			$btn.prop( 'disabled', true );
			$status.text( t.loading );
			post( 'mesgalleries_clear_cache', { gallery: $btn.data( 'gallery' ) } )
				.done( function ( r ) {
					$status.text( r && r.success ? r.data.message : t.error );
				} )
				.fail( function () {
					$status.text( t.error );
				} )
				.always( function () {
					$btn.prop( 'disabled', false );
				} );
		} );
	} );
}( jQuery ) );
