/**
 * MesGalleries – imports depuis Gmedia et NextGEN (même déroulé ; textes de l'import par dossier).
 */
( function ( $ ) {
	'use strict';

	var base = window.MesGalleriesImport || {};
	var cfg = window.MesGalleriesMigrate || {};
	var t = $.extend( {}, base.i18n || {}, cfg.i18n || {} );

	function fmt( s ) {
		var args = Array.prototype.slice.call( arguments, 1 ), i = 0;
		return String( s || '' ).replace( /%(\d+\$)?d/g, function ( m, pos ) {
			return pos ? args[ parseInt( pos, 10 ) - 1 ] : args[ i++ ];
		} );
	}
	function errorText( xhr ) {
		var r = xhr && xhr.responseJSON;
		return ( r && r.data && r.data.message ) || t.error;
	}

	function setup( prefix, nonce ) {
			var $form = $( '#mg-' + prefix + '-form' );
			if ( ! $form.length || ! nonce ) {
				return;
			}
			var $status = $( '#mg-' + prefix + '-status' ), $start = $( '#mg-' + prefix + '-start' ), $bar = $( '#mg-' + prefix + '-progress' ), $log = $( '#mg-' + prefix + '-log' );
			var token = null, running = false, stats;
			var icons = { imported: '✔', tagged: '＋', skipped: '–', error: '✖' };

			function call( action, extra ) {
				return $.post( base.ajaxUrl, $form.serialize() + '&' + $.param( $.extend( { action: action, nonce: nonce }, extra || {} ) ) );
			}
			function guard( e ) {
				e.preventDefault();
				e.returnValue = t.confirm;
				return t.confirm;
			}

			// Cocher un album ou une galerie sélectionne « Seulement… cochés ».
			$form.on( 'change', '.mg-term-list input[type=checkbox]', function () {
				if ( this.checked ) {
					$form.find( 'input[name=scope]' ).not( '[value=all]' ).prop( 'checked', true );
				}
			} );
			$form.on( 'change', 'input, select', function () {
				if ( ! running ) {
					token = null;
					$start.prop( 'hidden', true );
				}
			} );

			$( '#mg-' + prefix + '-scan' ).on( 'click', function () {
				var $btn = $( this ).prop( 'disabled', true );
				$log.empty();
				$status.text( t.loading );
				call( 'mesgalleries_' + prefix + '_scan' )
					.done( function ( r ) {
						if ( ! r || ! r.success ) {
							$status.text( t.error );
							return;
						}
						if ( ! r.data.total ) {
							$status.text( t.none );
							return;
						}
						token = r.data.token;
						$status.text( fmt( t.found, r.data.total ) );
						$start.text( fmt( t.start, r.data.total ) ).prop( 'hidden', false ).trigger( 'focus' );
					} )
					.fail( function ( xhr ) {
						$status.text( errorText( xhr ) );
					} )
					.always( function () {
						$btn.prop( 'disabled', false );
					} );
			} );

			function finish( message, galleries ) {
				running = false;
				window.removeEventListener( 'beforeunload', guard );
				$( '#mg-' + prefix + '-scan' ).prop( 'disabled', false );
				$status.text( message + ' ' + fmt( t.summary, stats.imported, stats.tagged, stats.skipped, stats.error ) );
				if ( galleries && galleries.length ) {
					var $p = $( '<div class="mg-gmedia-galleries"/>' ).append( $( '<p/>' ).text( t.galleries ) );
					var $ul = $( '<ul/>' ).appendTo( $p );
					galleries.forEach( function ( g ) {
						$( '<li/>' ).append( $( '<a/>' ).attr( 'href', g.url ).text( g.title ) ).append( document.createTextNode( ' — ' + fmt( t.photos, g.count ) ) ).appendTo( $ul );
					} );
					$status.append( $p );
				}
				token = null;
			}

			function batch( offset ) {
				call( 'mesgalleries_' + prefix + '_batch', { token: token, offset: offset } )
					.done( function ( r ) {
						if ( ! r || ! r.success ) {
							finish( ( r && r.data && r.data.message ) || t.error );
							return;
						}
						r.data.results.forEach( function ( res ) {
							stats[ res.status ] = ( stats[ res.status ] || 0 ) + 1;
							var $li = $( '<li/>' ).addClass( 'mg-log-' + res.status );
							$( '<span class="mg-log-icon" aria-hidden="true"/>' ).text( icons[ res.status ] || '' ).appendTo( $li );
							$li.append( document.createTextNode( ' ' + res.file ) );
							if ( res.message ) {
								$( '<em/>' ).text( ' — ' + res.message ).appendTo( $li );
							}
							$log.append( $li );
						} );
						$log.scrollTop( $log[ 0 ].scrollHeight );
						$bar.val( Math.round( r.data.offset / Math.max( 1, r.data.total ) * 100 ) );
						if ( r.data.done ) {
							finish( t.done, r.data.galleries );
						} else {
							batch( r.data.offset );
						}
					} )
					.fail( function ( xhr ) {
						// Une erreur serveur ponctuelle : on retente une fois ce lot.
						if ( ! batch.retried ) {
							batch.retried = true;
							setTimeout( function () {
								batch( offset );
							}, 2000 );
							return;
						}
						finish( errorText( xhr ) );
					} );
			}

			$start.on( 'click', function () {
				if ( ! token || running ) {
					return;
				}
				running = true;
				batch.retried = false;
				stats = { imported: 0, tagged: 0, skipped: 0, error: 0 };
				window.addEventListener( 'beforeunload', guard );
				$start.prop( 'hidden', true );
				$( '#mg-' + prefix + '-scan' ).prop( 'disabled', true );
				$log.empty();
				$bar.val( 0 ).prop( 'hidden', false );
				$status.text( t.running );
				batch( 0 );
			} );
	}

	$( function () {
		setup( 'gmedia', cfg.gmedia );
		setup( 'ngg', cfg.ngg );
	} );
}( jQuery ) );
