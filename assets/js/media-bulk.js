/**
 * MesGalleries – mots-clés photo en masse dans la médiathèque.
 */
( function ( $ ) {
	'use strict';

	var cfg = window.MesGalleriesBulk || {};
	var t = cfg.i18n || {};

	function fmt( s, n ) {
		return String( s || '' ).replace( '%d', n );
	}

	/**
	 * Autocomplétion multi-valeurs (même composant que la boîte « Étiquettes » de WordPress).
	 */
	function bindSuggest( input, above ) {
		if ( ! $.fn.autocomplete ) {
			return;
		}
		$( input ).attr( 'autocomplete', 'off' ).autocomplete( {
			minLength: 1,
			delay: 0,
			classes: { 'ui-autocomplete': 'wp-tags-autocomplete mg-tags-autocomplete' },
			position: above ? { my: 'left bottom', at: 'left top', collision: 'flip' } : { my: 'left top', at: 'left bottom', collision: 'flip' },
			source: function ( req, res ) {
				var term = $.trim( req.term.split( ',' ).pop() ).toLowerCase();
				if ( ! term ) {
					res( [] );
					return;
				}
				var starts = [], contains = [];
				( cfg.terms || [] ).forEach( function ( name ) {
					var i = name.toLowerCase().indexOf( term );
					if ( i === 0 ) {
						starts.push( name );
					} else if ( i > 0 ) {
						contains.push( name );
					}
				} );
				res( starts.concat( contains ).slice( 0, 12 ) );
			},
			focus: function () {
				return false;
			},
			select: function ( e, ui ) {
				var parts = this.value.split( ',' ).map( $.trim ).filter( Boolean );
				parts.pop();
				parts.push( ui.item.value );
				this.value = parts.join( ', ' ) + ', ';
				$( this ).trigger( 'input' );
				return false;
			}
		} );
	}

	function rememberTerm( name ) {
		name = $.trim( name );
		if ( name && ( cfg.terms = cfg.terms || [] ).indexOf( name ) === -1 ) {
			cfg.terms.push( name );
		}
	}

	$( function () {
		/* ---------------- Mode liste ---------------- */
		var $selects = $( '#bulk-action-selector-top, #bulk-action-selector-bottom' );
		if ( $selects.length ) {
			var inputs = [];
			$selects.each( function () {
				var $sel = $( this );
				var $input = $( '<input type="text" class="mg-bulk-tags-input" name="mg_bulk_tags[]">' )
					.attr( { placeholder: t.placeholder, 'aria-label': t.label } )
					.hide()
					.insertAfter( $sel );
				bindSuggest( $input[ 0 ] );
				inputs.push( $input );
				$sel.on( 'change', function () {
					var show = /^mg_(add|remove)_tags$/.test( this.value );
					$input.toggle( show );
					if ( show ) {
						$input.trigger( 'focus' );
					}
				} );
			} );
			// Les deux champs restent synchronisés.
			$( document ).on( 'input', '.mg-bulk-tags-input', function () {
				var v = this.value;
				$( '.mg-bulk-tags-input' ).not( this ).val( v );
			} );
			// Entrée dans le champ = clic sur « Appliquer » de la même barre.
			$( document ).on( 'keydown', '.mg-bulk-tags-input', function ( e ) {
				if ( e.key === 'Enter' ) {
					e.preventDefault();
					$( this ).closest( '.bulkactions' ).find( 'input[type=submit]' ).trigger( 'click' );
				}
			} );
		}

		/* ---------------- Mode grille ---------------- */
		if ( ! document.getElementById( 'wp-media-grid' ) ) {
			return;
		}

		var $panel = $(
			'<div class="mg-bulk-panel" role="region" hidden>' +
				'<span class="mg-bulk-count" aria-live="polite"></span>' +
				'<label class="screen-reader-text" for="mg-bulk-grid-input"></label>' +
				'<input type="text" id="mg-bulk-grid-input" class="mg-bulk-tags-input">' +
				'<button type="button" class="button button-primary mg-bulk-add"></button>' +
				'<button type="button" class="button mg-bulk-remove"></button>' +
				'<button type="button" class="button mg-bulk-library"></button>' +
				'<span class="mg-bulk-msg" aria-live="polite"></span>' +
				'<a class="mg-bulk-manage"></a>' +
			'</div>'
		).appendTo( '#wpbody-content' );
		$panel.attr( 'aria-label', t.label );
		$panel.find( 'label' ).text( t.label );
		$panel.find( 'input' ).attr( 'placeholder', t.placeholder );
		$panel.find( '.mg-bulk-add' ).text( t.add );
		$panel.find( '.mg-bulk-remove' ).text( t.remove );
		$panel.find( '.mg-bulk-library' ).text( t.addLibrary );
		$panel.find( '.mg-bulk-manage' ).text( t.manageLink ).attr( 'href', cfg.manage );
		bindSuggest( $panel.find( 'input' )[ 0 ], true );

		function frame() {
			return window.wp && wp.media && wp.media.frame ? wp.media.frame : null;
		}
		function selection() {
			var f = frame();
			var state = f && f.state ? f.state() : null;
			return state && state.get ? state.get( 'selection' ) : null;
		}
		function inSelectMode() {
			var f = frame();
			if ( f && typeof f.isModeActive === 'function' ) {
				return f.isModeActive( 'select' );
			}
			return !! document.querySelector( '.media-frame.mode-select' );
		}
		function refresh() {
			var on = inSelectMode();
			$panel.prop( 'hidden', ! on );
			$( 'body' ).toggleClass( 'mg-bulk-active', on );
			var sel = selection();
			var n = sel ? sel.length : 0;
			$panel.find( '.mg-bulk-count' ).text( n ? fmt( t.selected, n ) : t.noSelection );
			$panel.find( '.mg-bulk-add, .mg-bulk-remove, .mg-bulk-library' ).prop( 'disabled', ! n );
		}

		var bound = false;
		function bind() {
			var f = frame();
			var sel = selection();
			if ( bound || ! f || ! sel ) {
				return;
			}
			bound = true;
			f.on( 'select:activate select:deactivate', function () {
				window.setTimeout( refresh, 0 );
			} );
			sel.on( 'add remove reset', refresh );
			refresh();
		}
		// Le cadre de la grille est créé par WordPress au chargement : on l'attend.
		var tries = 0;
		var timer = window.setInterval( function () {
			bind();
			if ( bound || ++tries > 40 ) {
				window.clearInterval( timer );
			}
		}, 250 );
		// Filet de sécurité si les événements changent d'une version à l'autre.
		window.setInterval( function () {
			if ( ! $panel.prop( 'hidden' ) !== inSelectMode() ) {
				refresh();
			}
		}, 700 );

		function apply( op ) {
			var sel = selection();
			var tags = $.trim( $panel.find( 'input' ).val() );
			var $msg = $panel.find( '.mg-bulk-msg' );
			if ( ! sel || ! sel.length ) {
				$msg.text( t.noSelection );
				return;
			}
			if ( ! tags && op !== 'library' ) {
				$msg.text( t.noTags );
				$panel.find( 'input' ).trigger( 'focus' );
				return;
			}
			var ids = sel.pluck( 'id' );
			$panel.find( 'button' ).prop( 'disabled', true );
			$msg.text( t.working );
			$.post( cfg.ajaxUrl, { action: 'mesgalleries_bulk_tags', nonce: cfg.nonce, op: op, tags: tags, ids: ids } )
				.done( function ( r ) {
					if ( ! r || ! r.success ) {
						$msg.text( ( r && r.data && r.data.message ) || t.error );
						return;
					}
					$msg.text( fmt( op === 'library' ? t.libraryDone : ( op === 'remove' ? t.removed : t.added ), r.data.count ) );
					// Rafraîchit les fiches pour que le champ « Mots-clés photo » soit à jour.
					sel.each( function ( model ) {
						if ( model && model.fetch ) {
							model.fetch();
						}
					} );
					if ( op === 'add' ) {
						tags.split( ',' ).forEach( rememberTerm );
					}
				} )
				.fail( function () {
					$msg.text( t.error );
				} )
				.always( function () {
					refresh();
				} );
		}
		$panel.on( 'click', '.mg-bulk-add', function () {
			apply( 'add' );
		} );
		$panel.on( 'click', '.mg-bulk-remove', function () {
			apply( 'remove' );
		} );
		$panel.on( 'click', '.mg-bulk-library', function () {
			apply( 'library' );
		} );
		$panel.on( 'keydown', 'input', function ( e ) {
			if ( e.key === 'Enter' ) {
				e.preventDefault();
				apply( 'add' );
			}
		} );
	} );
}( jQuery ) );
