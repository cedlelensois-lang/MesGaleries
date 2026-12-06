/**
 * MesGalleries – import depuis un dossier du serveur.
 */
( function ( $ ) {
	'use strict';

	var cfg = window.MesGalleriesImport || {};
	var t = cfg.i18n || {};
	var running = false;

	function fmt( s ) {
		var args = Array.prototype.slice.call( arguments, 1 );
		var i = 0;
		return String( s || '' ).replace( /%(\d+\$)?d/g, function ( m, pos ) {
			return pos ? args[ parseInt( pos, 10 ) - 1 ] : args[ i++ ];
		} );
	}

	function form() {
		var data = {};
		$.each( $( '#mg-import-form' ).serializeArray(), function ( i, f ) {
			data[ f.name ] = f.value;
		} );
		return data;
	}

	function call( action, extra ) {
		return $.post( cfg.ajaxUrl, $.extend( form(), { action: action, nonce: cfg.nonce }, extra || {} ) );
	}

	function errorText( xhr ) {
		var r = xhr && xhr.responseJSON;
		return ( r && r.data && r.data.message ) || t.error;
	}

	$( function () {
		var $path = $( '#mg-import-path' );
		var $crumbs = $( '#mg-browser-crumbs' );
		var $dirs = $( '#mg-browser-dirs' );
		var $count = $( '#mg-browser-count' );
		var $status = $( '#mg-import-status' );
		var $start = $( '#mg-import-start' );
		var $progress = $( '#mg-import-progress' );
		var $log = $( '#mg-import-log' );
		var token = null;
		var total = 0;

		function resetJob() {
			token = null;
			$start.prop( 'hidden', true );
			$status.empty();
			$progress.prop( 'hidden', true );
		}

		/* ---------------- Navigateur de dossiers ---------------- */
		function browse( path ) {
			$dirs.html( $( '<li/>' ).text( t.loading ) );
			call( 'mesgalleries_import_browse', { path: path } )
				.done( function ( r ) {
					if ( ! r || ! r.success ) {
						$dirs.html( $( '<li/>' ).text( t.error ) );
						return;
					}
					var d = r.data;
					$path.val( d.path );
					resetJob();

					// Fil d'Ariane.
					$crumbs.empty();
					var acc = '';
					$( '<button type="button" class="button-link"/>' ).text( t.root ).attr( 'data-path', '' ).appendTo( $crumbs );
					( d.path ? d.path.split( '/' ) : [] ).forEach( function ( part ) {
						acc = acc ? acc + '/' + part : part;
						$crumbs.append( document.createTextNode( ' / ' ) );
						$( '<button type="button" class="button-link"/>' ).text( part ).attr( 'data-path', acc ).appendTo( $crumbs );
					} );

					$count.text( fmt( t.here, d.images ) );

					$dirs.empty();
					if ( d.parent !== null ) {
						$( '<li/>' ).append(
							$( '<button type="button" class="button-link mg-dir mg-dir-up"/>' ).attr( 'data-path', d.parent ).text( '↑ ' + t.up )
						).appendTo( $dirs );
					}
					if ( ! d.dirs.length ) {
						$( '<li class="mg-dir-empty"/>' ).text( t.noSubdirs ).appendTo( $dirs );
					}
					d.dirs.forEach( function ( name ) {
						$( '<li/>' ).append(
							$( '<button type="button" class="button-link mg-dir"/>' )
								.attr( 'data-path', d.path ? d.path + '/' + name : name )
								.append( '<span class="dashicons dashicons-category" aria-hidden="true"></span> ' )
								.append( document.createTextNode( name ) )
						).appendTo( $dirs );
					} );
				} )
				.fail( function ( xhr ) {
					$dirs.html( $( '<li/>' ).text( errorText( xhr ) ) );
				} );
		}

		$( document ).on( 'click', '.mg-browser [data-path]', function () {
			if ( ! running ) {
				browse( $( this ).attr( 'data-path' ) );
			}
		} );
		$( '#mg-import-root' ).on( 'change', function () {
			browse( '' );
		} );
		$( '#mg-import-form' ).on( 'change', 'input, select', function ( e ) {
			if ( ! running && e.target.id !== 'mg-import-root' ) {
				resetJob();
			}
		} );
		browse( '' );

		/* ---------------- Analyse ---------------- */
		$( '#mg-import-scan' ).on( 'click', function () {
			var $btn = $( this );
			$btn.prop( 'disabled', true );
			resetJob();
			$log.empty();
			$status.text( t.loading );
			call( 'mesgalleries_import_scan' )
				.done( function ( r ) {
					if ( ! r || ! r.success ) {
						$status.text( t.error );
						return;
					}
					total = r.data.total;
					if ( ! total ) {
						$status.text( t.none );
						return;
					}
					token = r.data.token;
					$status.text( fmt( t.found, total ) + ( r.data.truncated ? ' ' + t.truncated : '' ) );
					$start.text( fmt( t.start, total ) ).prop( 'hidden', false ).trigger( 'focus' );
				} )
				.fail( function ( xhr ) {
					$status.text( errorText( xhr ) );
				} )
				.always( function () {
					$btn.prop( 'disabled', false );
				} );
		} );

		/* ---------------- Import par lots ---------------- */
		var stats;
		var labels = { imported: '✔', tagged: '＋', skipped: '–', error: '✖' };

		function beforeUnload( e ) {
			e.preventDefault();
			e.returnValue = t.confirm;
			return t.confirm;
		}

		function finish( message ) {
			running = false;
			window.removeEventListener( 'beforeunload', beforeUnload );
			$( '#mg-import-scan, #mg-import-root' ).prop( 'disabled', false );
			$status.text( message + ' ' + fmt( t.summary, stats.imported, stats.tagged, stats.skipped, stats.error ) );
			token = null;
		}

		function batch( offset ) {
			call( 'mesgalleries_import_batch', { token: token, offset: offset } )
				.done( function ( r ) {
					if ( ! r || ! r.success ) {
						finish( ( r && r.data && r.data.message ) || t.error );
						return;
					}
					r.data.results.forEach( function ( res ) {
						stats[ res.status ] = ( stats[ res.status ] || 0 ) + 1;
						var $li = $( '<li/>' ).addClass( 'mg-log-' + res.status );
						$( '<span class="mg-log-icon" aria-hidden="true"/>' ).text( labels[ res.status ] || '' ).appendTo( $li );
						$li.append( document.createTextNode( ' ' + res.file ) );
						if ( res.message ) {
							$( '<em/>' ).text( ' — ' + res.message ).appendTo( $li );
						}
						$log.append( $li );
						$log.scrollTop( $log[ 0 ].scrollHeight );
					} );
					$progress.val( Math.round( r.data.offset / r.data.total * 100 ) );
					if ( r.data.done ) {
						finish( t.done );
					} else {
						batch( r.data.offset );
					}
				} )
				.fail( function ( xhr ) {
					finish( errorText( xhr ) );
				} );
		}

		$start.on( 'click', function () {
			if ( ! token || running ) {
				return;
			}
			running = true;
			stats = { imported: 0, tagged: 0, skipped: 0, error: 0 };
			window.addEventListener( 'beforeunload', beforeUnload );
			$start.prop( 'hidden', true );
			$( '#mg-import-scan, #mg-import-root' ).prop( 'disabled', true );
			$log.empty();
			$progress.val( 0 ).prop( 'hidden', false );
			$status.text( t.running );
			batch( 0 );
		} );
	} );
}( jQuery ) );
