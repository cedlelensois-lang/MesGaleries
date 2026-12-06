/**
 * MesGalleries – galeries et visionneuse (sans dépendance).
 */
( function () {
	'use strict';

	var L = window.MesGalleriesL10n || {};
	var reduceMotion = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;

	function toArray( list ) {
		return Array.prototype.slice.call( list );
	}
	function fmt( str, n ) {
		return String( str || '' ).replace( '%d', n );
	}
	/** Minuscules sans accents, pour la recherche. */
	function normalize( str ) {
		str = String( str || '' ).toLowerCase();
		if ( str.normalize ) {
			str = str.normalize( 'NFD' ).replace( /[\u0300-\u036f]/g, '' );
		}
		return str.replace( /\s+/g, ' ' ).trim();
	}
	function el( tag, cls, attrs ) {
		var node = document.createElement( tag );
		if ( cls ) {
			node.className = cls;
		}
		if ( attrs ) {
			Object.keys( attrs ).forEach( function ( k ) {
				node.setAttribute( k, attrs[ k ] );
			} );
		}
		return node;
	}

	var ICONS = {
		close: '<path d="M6 6l12 12M18 6 6 18"/>',
		prev: '<path d="M15 5l-7 7 7 7"/>',
		next: '<path d="M9 5l7 7-7 7"/>',
		play: '<path d="M7 5v14l12-7z"/>',
		pause: '<path d="M8 5v14M16 5v14"/>',
		fullscreen: '<path d="M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5"/>',
		download: '<path d="M12 4v11M7 10l5 5 5-5M5 20h14"/>'
	};
	function iconButton( cls, icon, label, tag ) {
		var b = el( tag || 'button', 'mg-lb-btn ' + cls, { 'aria-label': label || '', title: label || '' } );
		if ( ! tag ) {
			b.type = 'button';
		}
		b.innerHTML = '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">' + ICONS[ icon ] + '</svg>';
		return b;
	}

	/* ================================================================== */
	/* Visionneuse (instance unique partagée par toutes les galeries)     */
	/* ================================================================== */
	var Lightbox = {
		root: null,
		list: [],
		index: 0,
		opts: {},
		timer: null,
		playing: false,
		lastFocus: null,
		touchX: null,
		token: 0,

		build: function () {
			if ( this.root ) {
				return;
			}
			var self = this;
			var r = el( 'div', 'mg-lb', { role: 'dialog', 'aria-modal': 'true', 'aria-label': L.dialog || '' } );
			r.hidden = true;

			var bar = el( 'div', 'mg-lb-toolbar' );
			this.counter = el( 'span', 'mg-lb-counter', { 'aria-live': 'polite' } );
			this.btnPlay = iconButton( 'mg-lb-play', 'play', L.play );
			this.btnFull = iconButton( 'mg-lb-full', 'fullscreen', L.fullscreen );
			this.btnDown = iconButton( 'mg-lb-download', 'download', L.download, 'a' );
			this.btnDown.setAttribute( 'download', '' );
			this.btnClose = iconButton( 'mg-lb-close', 'close', L.close );
			bar.appendChild( this.counter );
			bar.appendChild( el( 'span', 'mg-lb-spacer' ) );
			[ this.btnPlay, this.btnFull, this.btnDown, this.btnClose ].forEach( function ( b ) {
				bar.appendChild( b );
			} );

			this.stage = el( 'div', 'mg-lb-stage' );
			this.btnPrev = iconButton( 'mg-lb-prev', 'prev', L.prev );
			this.btnNext = iconButton( 'mg-lb-next', 'next', L.next );
			var fig = el( 'figure', 'mg-lb-figure' );
			this.img = el( 'img', 'mg-lb-img', { alt: '' } );
			this.spinner = el( 'div', 'mg-lb-spinner', { 'aria-hidden': 'true' } );
			fig.appendChild( this.img );
			fig.appendChild( this.spinner );
			this.stage.appendChild( this.btnPrev );
			this.stage.appendChild( fig );
			this.stage.appendChild( this.btnNext );

			this.caption = el( 'div', 'mg-lb-caption' );
			this.title = el( 'span', 'mg-lb-title' );
			this.desc = el( 'span', 'mg-lb-desc' );
			this.caption.appendChild( this.title );
			this.caption.appendChild( this.desc );

			this.thumbs = el( 'div', 'mg-lb-thumbs', { role: 'group', 'aria-label': L.thumbs || '' } );

			r.appendChild( bar );
			r.appendChild( this.stage );
			r.appendChild( this.caption );
			r.appendChild( this.thumbs );
			document.body.appendChild( r );
			this.root = r;

			this.btnClose.addEventListener( 'click', function () {
				self.close();
			} );
			this.btnPrev.addEventListener( 'click', function () {
				self.go( -1, true );
			} );
			this.btnNext.addEventListener( 'click', function () {
				self.go( 1, true );
			} );
			this.btnPlay.addEventListener( 'click', function () {
				self.setPlaying( ! self.playing );
			} );
			this.btnFull.addEventListener( 'click', function () {
				self.toggleFullscreen();
			} );
			this.stage.addEventListener( 'click', function ( e ) {
				if ( e.target === self.stage || e.target.classList.contains( 'mg-lb-figure' ) ) {
					self.close();
				}
			} );
			this.thumbs.addEventListener( 'click', function ( e ) {
				var b = e.target.closest( '.mg-lb-thumb' );
				if ( b ) {
					self.show( parseInt( b.getAttribute( 'data-i' ), 10 ), true );
				}
			} );
			this.stage.addEventListener( 'touchstart', function ( e ) {
				self.touchX = e.touches.length === 1 ? e.touches[ 0 ].clientX : null;
			}, { passive: true } );
			this.stage.addEventListener( 'touchend', function ( e ) {
				if ( self.touchX === null ) {
					return;
				}
				var dx = e.changedTouches[ 0 ].clientX - self.touchX;
				self.touchX = null;
				if ( Math.abs( dx ) > 50 ) {
					self.go( dx < 0 ? 1 : -1, true );
				}
			}, { passive: true } );
			this.onKey = this.onKey.bind( this );
		},

		open: function ( list, index, opts ) {
			this.build();
			var self = this;
			this.list = list;
			this.opts = opts || {};
			var r = this.root;
			r.className = 'mg-lb mg-lb-' + ( this.opts.theme === 'light' ? 'light' : 'dark' ) +
				' mg-lb-' + ( reduceMotion ? 'none' : ( this.opts.transition || 'fade' ) ) +
				( this.opts.fit ? ' mg-lb-fit' : '' );

			var many = list.length > 1;
			this.btnPrev.hidden = ! many;
			this.btnNext.hidden = ! many;
			this.btnPlay.hidden = ! many;
			this.counter.hidden = ! this.opts.counter || ! many;
			this.btnFull.hidden = ! this.opts.fullscreen || ! document.fullscreenEnabled;
			this.btnDown.hidden = ! this.opts.download;
			// Couleur des boutons choisie dans la galerie (sinon apparence du thème clair/foncé).
			if ( this.opts.accent ) {
				r.style.setProperty( '--lb-accent', this.opts.accent );
				r.style.setProperty( '--lb-accent-fg', this.opts.accentFg || '#fff' );
			} else {
				r.style.removeProperty( '--lb-accent' );
				r.style.removeProperty( '--lb-accent-fg' );
			}

			this.thumbs.innerHTML = '';
			this.thumbs.hidden = ! this.opts.thumbs || ! many;
			if ( ! this.thumbs.hidden ) {
				list.forEach( function ( it, i ) {
					var b = el( 'button', 'mg-lb-thumb', { type: 'button', 'data-i': i, 'aria-label': fmt( L.goTo, i + 1 ) } );
					var im = el( 'img', '', { src: it.thumb, alt: '', loading: 'lazy' } );
					b.appendChild( im );
					self.thumbs.appendChild( b );
				} );
			}

			this.lastFocus = document.activeElement;
			r.hidden = false;
			document.documentElement.classList.add( 'mg-lb-open' );
			document.addEventListener( 'keydown', this.onKey );
			this.show( index, false );
			this.btnClose.focus();
			this.setPlaying( !! this.opts.autoplay && many );
		},

		close: function () {
			if ( ! this.root || this.root.hidden ) {
				return;
			}
			this.setPlaying( false );
			if ( document.fullscreenElement ) {
				document.exitFullscreen().catch( function () {} );
			}
			this.root.hidden = true;
			this.img.removeAttribute( 'src' );
			document.documentElement.classList.remove( 'mg-lb-open' );
			document.removeEventListener( 'keydown', this.onKey );
			if ( this.lastFocus && this.lastFocus.focus ) {
				this.lastFocus.focus();
			}
		},

		go: function ( step, user ) {
			var n = this.list.length;
			var i = this.index + step;
			if ( i < 0 || i >= n ) {
				if ( ! this.opts.loop ) {
					if ( this.playing ) {
						this.setPlaying( false );
					}
					return;
				}
				i = ( i + n ) % n;
			}
			this.show( i, user, step );
		},

		show: function ( i, user, dir ) {
			var self = this;
			var it = this.list[ i ];
			if ( ! it ) {
				return;
			}
			this.index = i;
			var token = ++this.token;
			var img = this.img;
			img.classList.remove( 'is-in' );
			img.style.setProperty( '--mg-dir', dir && dir < 0 ? '-1' : '1' );
			this.spinner.hidden = false;

			var loader = new Image();
			loader.onload = loader.onerror = function () {
				if ( token !== self.token ) {
					return;
				}
				img.src = it.src;
				img.alt = it.alt || it.title || '';
				self.spinner.hidden = true;
				window.requestAnimationFrame( function () {
					window.requestAnimationFrame( function () {
						img.classList.add( 'is-in' );
					} );
				} );
				self.schedule();
			};
			loader.src = it.src;

			this.counter.textContent = ( i + 1 ) + ' / ' + this.list.length;
			var showCaption = this.opts.captions && ( it.title || it.desc );
			this.caption.hidden = ! showCaption;
			this.title.textContent = it.title || '';
			this.desc.textContent = it.desc || '';
			this.btnDown.setAttribute( 'href', it.src );

			if ( ! this.opts.loop ) {
				this.btnPrev.disabled = i === 0;
				this.btnNext.disabled = i === this.list.length - 1;
			} else {
				this.btnPrev.disabled = false;
				this.btnNext.disabled = false;
			}

			if ( ! this.thumbs.hidden ) {
				toArray( this.thumbs.children ).forEach( function ( b, k ) {
					b.classList.toggle( 'is-active', k === i );
					if ( k === i ) {
						b.setAttribute( 'aria-current', 'true' );
						var left = b.offsetLeft - ( self.thumbs.clientWidth - b.offsetWidth ) / 2;
						self.thumbs.scrollTo( { left: left, behavior: reduceMotion ? 'auto' : 'smooth' } );
					} else {
						b.removeAttribute( 'aria-current' );
					}
				} );
			}

			// Préchargement des voisines.
			[ i + 1, i - 1 ].forEach( function ( k ) {
				var nb = self.list[ ( k + self.list.length ) % self.list.length ];
				if ( nb ) {
					( new Image() ).src = nb.src;
				}
			} );

			if ( user && this.playing ) {
				this.schedule();
			}
		},

		schedule: function () {
			var self = this;
			window.clearTimeout( this.timer );
			if ( this.playing ) {
				this.timer = window.setTimeout( function () {
					self.go( 1, false );
				}, this.opts.delay || 4000 );
			}
		},

		setPlaying: function ( on ) {
			this.playing = !! on;
			window.clearTimeout( this.timer );
			if ( this.btnPlay ) {
				this.btnPlay.innerHTML = '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">' + ICONS[ on ? 'pause' : 'play' ] + '</svg>';
				this.btnPlay.setAttribute( 'aria-label', on ? L.pause : L.play );
				this.btnPlay.setAttribute( 'title', on ? L.pause : L.play );
				this.btnPlay.setAttribute( 'aria-pressed', on ? 'true' : 'false' );
			}
			if ( on ) {
				this.schedule();
			}
		},

		toggleFullscreen: function () {
			if ( document.fullscreenElement ) {
				document.exitFullscreen().catch( function () {} );
			} else if ( this.root.requestFullscreen ) {
				this.root.requestFullscreen().catch( function () {} );
			}
		},

		onKey: function ( e ) {
			switch ( e.key ) {
				case 'Escape':
					e.preventDefault();
					this.close();
					break;
				case 'ArrowLeft':
					e.preventDefault();
					this.go( -1, true );
					break;
				case 'ArrowRight':
					e.preventDefault();
					this.go( 1, true );
					break;
				case 'Home':
					e.preventDefault();
					this.show( 0, true, -1 );
					break;
				case 'End':
					e.preventDefault();
					this.show( this.list.length - 1, true, 1 );
					break;
				case 'Tab':
					this.trapFocus( e );
					break;
			}
		},

		trapFocus: function ( e ) {
			var focusables = toArray( this.root.querySelectorAll( 'button, a[href]' ) ).filter( function ( n ) {
				return ! n.disabled && n.offsetParent !== null;
			} );
			if ( ! focusables.length ) {
				return;
			}
			var first = focusables[ 0 ], last = focusables[ focusables.length - 1 ];
			if ( e.shiftKey && document.activeElement === first ) {
				e.preventDefault();
				last.focus();
			} else if ( ! e.shiftKey && document.activeElement === last ) {
				e.preventDefault();
				first.focus();
			}
		}
	};

	/* ================================================================== */
	/* Galerie                                                            */
	/* ================================================================== */
	function Gallery( root ) {
		this.root = root;
		try {
			this.cfg = JSON.parse( root.getAttribute( 'data-mg' ) || '{}' );
		} catch ( err ) {
			this.cfg = {};
		}
		this.items = toArray( root.querySelectorAll( '.mg-item' ) );
		this.filtered = this.items.slice();
		this.page = 1;
		this.pager = root.querySelector( '.mg-pagination' );
		root.classList.add( 'mg-js' );

		this.initLoading();
		this.initAppear();
		this.initFilters();
		this.initCarousel();
		this.initLightbox();
		this.initProtection();
		this.initSearch();
		this.initMasonry();
		this.initStage();
		this.initSlideshowLink();
		if ( this.cfg.cloudHide || this.deepLinked ) {
			this.refilter();
		} else {
			this.render();
		}
	}

	Gallery.prototype.initLoading = function () {
		this.items.forEach( function ( item ) {
			var img = item.querySelector( '.mg-img' );
			function done() {
				item.classList.add( 'mg-loaded' );
			}
			if ( ! img || ( img.complete && img.naturalWidth ) ) {
				done();
			} else {
				img.addEventListener( 'load', done, { once: true } );
				img.addEventListener( 'error', done, { once: true } );
			}
		} );
	};

	Gallery.prototype.initAppear = function () {
		if ( ! this.cfg.appear || reduceMotion || ! ( 'IntersectionObserver' in window ) ) {
			return;
		}
		this.root.classList.add( 'mg-appear-on' );
		this.observer = new IntersectionObserver( function ( entries, obs ) {
			var k = 0;
			entries.forEach( function ( entry ) {
				if ( entry.isIntersecting ) {
					var item = entry.target;
					item.style.transitionDelay = Math.min( k++ * 60, 600 ) + 'ms';
					item.classList.add( 'mg-visible' );
					obs.unobserve( item );
					window.setTimeout( function () {
						item.style.transitionDelay = '';
					}, 1300 );
				}
			} );
		}, { rootMargin: '0px 0px -40px 0px' } );
		var obs = this.observer;
		this.items.forEach( function ( item ) {
			obs.observe( item );
		} );
	};

	Gallery.prototype.initFilters = function () {
		var self = this;
		this.filterButtons = toArray( this.root.querySelectorAll( '.mg-filter' ) );
		this.filterButtons.forEach( function ( btn ) {
			btn.addEventListener( 'click', function ( e ) {
				// Ctrl/Cmd/Maj + clic : laisser le navigateur ouvrir le lien dans un nouvel onglet.
				if ( e.ctrlKey || e.metaKey || e.shiftKey || e.button > 0 ) {
					return;
				}
				e.preventDefault();
				self.applyFilter( btn.getAttribute( 'data-mg-filter' ) || '', true );
			} );
		} );
		// Adresse directe d'un mot-clé : …?mgtag=bailleul
		var wanted = '';
		try {
			wanted = new URLSearchParams( window.location.search ).get( 'mgtag' ) || '';
		} catch ( err ) {}
		var known = this.filterButtons.some( function ( b ) {
			return wanted && b.getAttribute( 'data-mg-filter' ) === wanted;
		} );
		if ( known ) {
			this.filterSlug = wanted;
			this.filterButtons.forEach( function ( b ) {
				var on = b.getAttribute( 'data-mg-filter' ) === wanted;
				b.classList.toggle( 'is-active', on );
				if ( on ) {
					b.setAttribute( 'aria-current', 'true' );
				} else {
					b.removeAttribute( 'aria-current' );
				}
			} );
			this.deepLinked = true;
		}
	};

	Gallery.prototype.applyFilter = function ( slug, user ) {
		this.filterSlug = slug;
		this.filterButtons.forEach( function ( b ) {
			var on = ( b.getAttribute( 'data-mg-filter' ) || '' ) === slug;
			b.classList.toggle( 'is-active', on );
			if ( on ) {
				b.setAttribute( 'aria-current', 'true' );
			} else {
				b.removeAttribute( 'aria-current' );
			}
		} );
		this.refilter();
		if ( user ) {
			// Met à jour l'adresse de la page sans la recharger (partage, favoris, bouton Retour).
			try {
				var url = new URL( window.location.href );
				if ( slug ) {
					url.searchParams.set( 'mgtag', slug );
				} else {
					url.searchParams.delete( 'mgtag' );
				}
				window.history.replaceState( null, '', url.toString() );
			} catch ( err ) {}
			var title = this.root.querySelector( '.mg-cloud-title' );
			if ( title && slug && ! title.hidden ) {
				title.focus( { preventScroll: true } );
				var top = title.getBoundingClientRect().top;
				if ( top < 0 || top > window.innerHeight * 0.6 ) {
					title.scrollIntoView( { behavior: reduceMotion ? 'auto' : 'smooth', block: 'start' } );
				}
			}
		}
	};

	/** Combine le filtre par mot-clé et la recherche. */
	Gallery.prototype.refilter = function () {
		var slug = this.filterSlug || '';
		var words = normalize( this.query || '' ).split( ' ' ).filter( Boolean );
		var hideAll = this.cfg.cloudHide && ! slug && ! words.length;
		this.filtered = hideAll ? [] : this.items.filter( function ( it ) {
			if ( slug && ( ' ' + ( it.getAttribute( 'data-mg-tags' ) || '' ) + ' ' ).indexOf( ' ' + slug + ' ' ) === -1 ) {
				return false;
			}
			var hay = it.getAttribute( 'data-mg-search' ) || '';
			return words.every( function ( w ) {
				return hay.indexOf( w ) > -1;
			} );
		} );
		this.page = 1;
		this.render();
		if ( this.track ) {
			this.track.scrollLeft = 0;
			this.updateCarousel();
		}
		if ( this.stage ) {
			this.stageShow( 0, 0 );
		}
		// Nuage de mots-clés : consigne au départ, titre « Mot-clé — n photos » ensuite.
		var hint = this.root.querySelector( '.mg-cloud-hint' );
		var heading = this.root.querySelector( '.mg-cloud-title' );
		if ( hint ) {
			hint.hidden = ! hideAll;
		}
		if ( heading ) {
			var active = null;
			this.filterButtons.forEach( function ( b ) {
				if ( slug && b.getAttribute( 'data-mg-filter' ) === slug ) {
					active = b;
				}
			} );
			heading.hidden = ! active;
			if ( active ) {
				var nameNode = active.cloneNode( true );
				var cnt = nameNode.querySelector( '.mg-filter-count' );
				if ( cnt ) {
					cnt.remove();
				}
				heading.textContent = nameNode.textContent.trim() + ' — ' + fmt( L.results, this.filtered.length );
			}
		}
		if ( this.searchStatus ) {
			this.searchStatus.textContent = words.length ? fmt( L.results, this.filtered.length ) : '';
		}
	};

	/* ---------- Masonry rangé de gauche à droite ---------- */
	Gallery.prototype.initMasonry = function () {
		var self = this;
		if ( this.cfg.layout !== 'masonry' ) {
			return;
		}
		this.masonryBox = this.root.querySelector( '.mg-items' );
		this.root.classList.add( 'mg-masonry-js' );
		var queued = false;
		this.queueMasonry = function () {
			if ( queued ) {
				return;
			}
			queued = true;
			window.requestAnimationFrame( function () {
				queued = false;
				self.layoutMasonry();
			} );
		};
		this.items.forEach( function ( item ) {
			var img = item.querySelector( '.mg-img' );
			if ( img && ! img.complete ) {
				img.addEventListener( 'load', self.queueMasonry );
			}
		} );
		if ( 'ResizeObserver' in window ) {
			var lastWidth = 0;
			new ResizeObserver( function ( entries ) {
				var w = entries[ 0 ].contentRect.width;
				if ( Math.abs( w - lastWidth ) > 1 ) {
					lastWidth = w;
					self.queueMasonry();
				}
			} ).observe( this.masonryBox );
		} else {
			window.addEventListener( 'resize', this.queueMasonry );
		}
		this.layoutMasonry();
	};

	Gallery.prototype.layoutMasonry = function () {
		var box = this.masonryBox;
		if ( ! box ) {
			return;
		}
		var style = window.getComputedStyle( box );
		var row = parseFloat( style.gridAutoRows ) || 2;
		var gap = parseFloat( style.columnGap ) || 0;
		this.items.forEach( function ( item ) {
			if ( item.hidden ) {
				return;
			}
			item.style.gridRowEnd = 'auto';
			var h = item.getBoundingClientRect().height;
			item.style.gridRowEnd = 'span ' + Math.max( 1, Math.ceil( ( h + gap ) / row ) );
		} );
	};

	Gallery.prototype.initSearch = function () {
		var self = this, timer;
		var input = this.root.querySelector( '.mg-search-input' );
		if ( ! input ) {
			return;
		}
		this.searchStatus = this.root.querySelector( '.mg-search-status' );
		input.addEventListener( 'input', function () {
			window.clearTimeout( timer );
			timer = window.setTimeout( function () {
				self.query = input.value;
				self.refilter();
			}, 200 );
		} );
	};

	/* ---------- Diaporama, Visionneuse intégrée, Pellicule ---------- */
	Gallery.prototype.initStage = function () {
		var self = this;
		var stage = this.root.querySelector( '.mg-stage' );
		if ( ! stage ) {
			return;
		}
		this.stage = stage;
		this.stageIndex = 0;
		this.stageImg = stage.querySelector( '.mg-stage-img' );
		this.stageCfg = this.cfg.stage || {};
		this.strip = this.cfg.layout === 'filmstrip' ? this.root.querySelector( '.mg-items' ) : null;
		var prev = stage.querySelector( '.mg-stage-prev' );
		var next = stage.querySelector( '.mg-stage-next' );
		var play = stage.querySelector( '.mg-stage-play' );
		this.stagePlay = play;
		if ( prev ) {
			prev.addEventListener( 'click', function () {
				self.stageGo( -1, true );
			} );
		}
		if ( next ) {
			next.addEventListener( 'click', function () {
				self.stageGo( 1, true );
			} );
		}
		if ( play ) {
			play.addEventListener( 'click', function () {
				self.stageSetPlaying( ! self.stagePlaying );
			} );
		}
		stage.addEventListener( 'keydown', function ( e ) {
			if ( e.target !== stage ) {
				return;
			}
			if ( e.key === 'ArrowLeft' ) {
				e.preventDefault();
				self.stageGo( -1, true );
			} else if ( e.key === 'ArrowRight' ) {
				e.preventDefault();
				self.stageGo( 1, true );
			} else if ( e.key === 'Enter' ) {
				e.preventDefault();
				self.stageOpen();
			}
		} );
		stage.querySelector( '.mg-stage-frame' ).addEventListener( 'click', function () {
			self.stageOpen();
		} );
		// Glisser du doigt.
		var x0 = null;
		stage.addEventListener( 'touchstart', function ( e ) {
			x0 = e.touches.length === 1 ? e.touches[ 0 ].clientX : null;
		}, { passive: true } );
		stage.addEventListener( 'touchend', function ( e ) {
			if ( x0 === null ) {
				return;
			}
			var dx = e.changedTouches[ 0 ].clientX - x0;
			x0 = null;
			if ( Math.abs( dx ) > 50 ) {
				self.stageGo( dx < 0 ? 1 : -1, true );
			}
		}, { passive: true } );
		// Pause pendant le survol ou quand le focus est dans le diaporama.
		var hold = function ( on ) {
			self.stageHold = on;
			if ( ! on ) {
				self.stageSchedule();
			}
		};
		stage.addEventListener( 'mouseenter', function () {
			hold( true );
		} );
		stage.addEventListener( 'mouseleave', function () {
			hold( false );
		} );
		stage.addEventListener( 'focusin', function () {
			hold( true );
		} );
		stage.addEventListener( 'focusout', function () {
			hold( false );
		} );
		// Pellicule : un clic sur une miniature l'affiche en grand.
		this.root.querySelector( '.mg-items' ).addEventListener( 'click', function ( e ) {
			var item = e.target.closest( '.mg-item' );
			if ( ! item ) {
				return;
			}
			e.preventDefault();
			e.stopPropagation();
			var i = self.filtered.indexOf( item );
			if ( i > -1 ) {
				self.stageShow( i, i > self.stageIndex ? 1 : -1 );
			}
		}, true );
		this.stageShow( 0, 0, true );
		this.stageSetPlaying( !! this.stageCfg.autoplay && ! reduceMotion );
	};

	Gallery.prototype.stageGo = function ( step, user ) {
		var n = this.filtered.length;
		if ( ! n ) {
			return;
		}
		this.stageShow( ( this.stageIndex + step + n ) % n, step );
		if ( user ) {
			this.stageSchedule();
		}
	};

	Gallery.prototype.stageShow = function ( i, dir, initial ) {
		var self = this;
		var item = this.filtered[ i ];
		var stage = this.stage;
		var n = this.filtered.length;
		stage.hidden = ! item;
		if ( ! item ) {
			return;
		}
		this.stageIndex = i;
		var img = this.stageImg;
		var src = item.getAttribute( 'data-mg-src' );
		if ( ! initial ) {
			var token = this.stageToken = ( this.stageToken || 0 ) + 1;
			img.classList.remove( 'is-in' );
			img.style.setProperty( '--mg-dir', dir < 0 ? '-1' : '1' );
			var pre = new Image();
			var srcset = item.getAttribute( 'data-mg-srcset' ) || '';
			if ( srcset ) {
				pre.sizes = '100vw';
				pre.srcset = srcset;
			}
			pre.onload = pre.onerror = function () {
				if ( token !== self.stageToken ) {
					return;
				}
				if ( srcset ) {
					img.setAttribute( 'srcset', srcset );
				} else {
					img.removeAttribute( 'srcset' );
				}
				img.src = src;
				img.width = parseInt( item.getAttribute( 'data-mg-w' ), 10 ) || img.width;
				img.height = parseInt( item.getAttribute( 'data-mg-h' ), 10 ) || img.height;
				var thumb = item.querySelector( '.mg-img' );
				img.alt = thumb ? thumb.getAttribute( 'alt' ) : '';
				window.requestAnimationFrame( function () {
					window.requestAnimationFrame( function () {
						img.classList.add( 'is-in' );
					} );
				} );
			};
			pre.src = src;
		}
		// Légende.
		var cap = stage.querySelector( '.mg-stage-caption' );
		var title = item.getAttribute( 'data-mg-title' ) || '';
		var desc = item.getAttribute( 'data-mg-desc' ) || '';
		cap.querySelector( '.mg-stage-title' ).textContent = title;
		cap.querySelector( '.mg-stage-desc' ).textContent = desc;
		cap.hidden = cap.getAttribute( 'data-mg-show' ) !== '1' || ! ( title || desc );
		// Compteur, points, pellicule.
		var counter = stage.querySelector( '.mg-stage-counter' );
		if ( counter ) {
			counter.textContent = ( i + 1 ) + ' / ' + n;
		}
		stage.querySelectorAll( '.mg-stage-btn' ).forEach( function ( b ) {
			b.hidden = n < 2;
		} );
		this.stageDots( n, i );
		this.filtered.forEach( function ( it, k ) {
			it.classList.toggle( 'is-current', k === i );
			if ( k === i ) {
				it.setAttribute( 'aria-current', 'true' );
			} else {
				it.removeAttribute( 'aria-current' );
			}
		} );
		if ( this.strip && ! initial ) {
			var left = item.offsetLeft - ( this.strip.clientWidth - item.offsetWidth ) / 2;
			this.strip.scrollTo( { left: Math.max( 0, left ), behavior: reduceMotion ? 'auto' : 'smooth' } );
		}
		// Préchargement de la suivante.
		var nextItem = this.filtered[ ( i + 1 ) % n ];
		if ( nextItem && nextItem !== item ) {
			( new Image() ).src = nextItem.getAttribute( 'data-mg-src' );
		}
	};

	Gallery.prototype.stageDots = function ( n, i ) {
		var self = this;
		var wrap = this.stage.querySelector( '.mg-stage-dots' );
		if ( ! wrap ) {
			return;
		}
		if ( wrap.children.length !== n ) {
			wrap.innerHTML = '';
			for ( var k = 0; k < n && n <= 30; k++ ) {
				var b = el( 'button', 'mg-stage-dot', { type: 'button', 'aria-label': fmt( L.goTo, k + 1 ) } );
				b.addEventListener( 'click', ( function ( idx ) {
					return function () {
						self.stageShow( idx, idx > self.stageIndex ? 1 : -1 );
						self.stageSchedule();
					};
				}( k ) ) );
				wrap.appendChild( b );
			}
		}
		toArray( wrap.children ).forEach( function ( b, k ) {
			b.classList.toggle( 'is-active', k === i );
			b.setAttribute( 'aria-current', k === i ? 'true' : 'false' );
		} );
	};

	Gallery.prototype.stageSetPlaying = function ( on ) {
		this.stagePlaying = !! on && this.filtered.length > 1;
		if ( this.stagePlay ) {
			this.stagePlay.setAttribute( 'aria-pressed', this.stagePlaying ? 'true' : 'false' );
			this.stagePlay.setAttribute( 'aria-label', this.stagePlaying ? L.pause : L.play );
			this.stagePlay.classList.toggle( 'is-playing', this.stagePlaying );
		}
		this.stageSchedule();
	};

	Gallery.prototype.stageSchedule = function () {
		var self = this;
		window.clearTimeout( this.stageTimer );
		if ( this.stagePlaying && ! this.stageHold ) {
			this.stageTimer = window.setTimeout( function () {
				self.stageGo( 1, false );
				self.stageSchedule();
			}, this.stageCfg.delay || 5000 );
		}
	};

	Gallery.prototype.stageOpen = function () {
		var item = this.filtered[ this.stageIndex ];
		var link = item && item.querySelector( 'a.mg-link' );
		if ( ! link ) {
			return;
		}
		if ( link.classList.contains( 'mg-open' ) ) {
			this.stageSetPlaying( false );
			this.openLightbox( this.filtered, link );
		} else if ( link.getAttribute( 'target' ) === '_blank' ) {
			window.open( link.href, '_blank', 'noopener' );
		} else {
			window.location.href = link.href;
		}
	};

	/* ---------- Bouton « Diaporama » ---------- */
	Gallery.prototype.initSlideshowLink = function () {
		var self = this;
		var btn = this.root.querySelector( '.mg-slideshow-link' );
		if ( ! btn ) {
			return;
		}
		btn.hidden = false;
		btn.addEventListener( 'click', function () {
			var first = null;
			self.filtered.some( function ( it ) {
				first = it.querySelector( 'a.mg-open' );
				return !! first;
			} );
			if ( first ) {
				self.openLightbox( self.filtered, first, { autoplay: true } );
			}
		} );
	};

	Gallery.prototype.pageSize = function () {
		var p = this.cfg.paging;
		return ( p && p !== 'none' && this.cfg.pageSize > 0 ) ? this.cfg.pageSize : 0;
	};

	Gallery.prototype.render = function () {
		var size = this.pageSize();
		var paging = this.cfg.paging;
		var page = this.page;
		this.filtered.forEach( function ( it, i ) {
			var show = true;
			if ( size ) {
				show = paging === 'numbers' ? ( i >= ( page - 1 ) * size && i < page * size ) : i < page * size;
			}
			it.hidden = ! show;
		} );
		var filtered = this.filtered;
		this.items.forEach( function ( it ) {
			if ( filtered.indexOf( it ) === -1 ) {
				it.hidden = true;
			}
		} );
		this.renderPager();
		if ( this.queueMasonry ) {
			this.queueMasonry();
		}
	};

	Gallery.prototype.renderPager = function () {
		var self = this;
		var pager = this.pager;
		var size = this.pageSize();
		if ( ! pager ) {
			return;
		}
		if ( this.moreObserver ) {
			this.moreObserver.disconnect();
			this.moreObserver = null;
		}
		pager.innerHTML = '';
		var total = size ? Math.ceil( this.filtered.length / size ) : 1;
		if ( total <= 1 || ( this.cfg.paging !== 'numbers' && this.page >= total ) ) {
			pager.hidden = true;
			return;
		}
		pager.hidden = false;
		pager.setAttribute( 'aria-label', L.pagination || '' );

		if ( this.cfg.paging === 'numbers' ) {
			var add = function ( label, page, opts ) {
				var b = el( 'button', 'mg-page', { type: 'button' } );
				b.textContent = label;
				if ( opts && opts.aria ) {
					b.setAttribute( 'aria-label', opts.aria );
				}
				if ( page === self.page && ! ( opts && opts.nav ) ) {
					b.setAttribute( 'aria-current', 'page' );
				}
				if ( page < 1 || page > total ) {
					b.disabled = true;
				}
				b.addEventListener( 'click', function () {
					self.goToPage( page );
				} );
				pager.appendChild( b );
			};
			add( '‹', this.page - 1, { aria: L.prevPage, nav: true } );
			var pages = [];
			for ( var p = 1; p <= total; p++ ) {
				if ( p === 1 || p === total || Math.abs( p - this.page ) <= 1 ) {
					pages.push( p );
				} else if ( pages[ pages.length - 1 ] !== '…' ) {
					pages.push( '…' );
				}
			}
			pages.forEach( function ( p ) {
				if ( p === '…' ) {
					var s = el( 'span', 'mg-ellipsis', { 'aria-hidden': 'true' } );
					s.textContent = '…';
					pager.appendChild( s );
				} else {
					add( String( p ), p, { aria: fmt( L.page, p ) } );
				}
			} );
			add( '›', this.page + 1, { aria: L.nextPage, nav: true } );
			return;
		}

		// « Charger plus » ou défilement infini.
		var more = el( 'button', 'mg-more', { type: 'button' } );
		more.textContent = L.loadMore || '+';
		more.addEventListener( 'click', function () {
			var firstNew = self.filtered[ self.page * size ];
			self.page++;
			self.render();
			if ( firstNew ) {
				var link = firstNew.querySelector( 'a, [tabindex]' );
				if ( link && document.activeElement === more ) {
					link.focus( { preventScroll: true } );
				}
			}
		} );
		pager.appendChild( more );
		if ( this.cfg.paging === 'infinite' && 'IntersectionObserver' in window ) {
			this.moreObserver = new IntersectionObserver( function ( entries ) {
				if ( entries[ 0 ].isIntersecting ) {
					more.click();
				}
			}, { rootMargin: '0px 0px 300px 0px' } );
			this.moreObserver.observe( more );
		}
	};

	Gallery.prototype.goToPage = function ( page ) {
		var size = this.pageSize();
		var total = size ? Math.ceil( this.filtered.length / size ) : 1;
		this.page = Math.max( 1, Math.min( total, page ) );
		this.render();
		var top = this.root.getBoundingClientRect().top;
		if ( top < 0 ) {
			this.root.scrollIntoView( { behavior: reduceMotion ? 'auto' : 'smooth', block: 'start' } );
		}
	};

	Gallery.prototype.initCarousel = function () {
		var self = this;
		this.track = this.cfg.layout === 'carousel' ? this.root.querySelector( '.mg-items' ) : null;
		if ( ! this.track ) {
			return;
		}
		this.prevBtn = this.root.querySelector( '.mg-carousel-prev' );
		this.nextBtn = this.root.querySelector( '.mg-carousel-next' );
		var step = function ( dir ) {
			self.track.scrollBy( { left: dir * self.track.clientWidth * 0.85, behavior: reduceMotion ? 'auto' : 'smooth' } );
		};
		this.prevBtn.addEventListener( 'click', function () {
			step( -1 );
		} );
		this.nextBtn.addEventListener( 'click', function () {
			step( 1 );
		} );
		this.track.addEventListener( 'keydown', function ( e ) {
			if ( e.target !== self.track ) {
				return;
			}
			if ( e.key === 'ArrowRight' ) {
				e.preventDefault();
				step( 1 );
			} else if ( e.key === 'ArrowLeft' ) {
				e.preventDefault();
				step( -1 );
			}
		} );
		this.track.addEventListener( 'scroll', function () {
			window.requestAnimationFrame( self.updateCarousel.bind( self ) );
		}, { passive: true } );
		window.addEventListener( 'resize', this.updateCarousel.bind( this ) );
		this.updateCarousel();
	};

	Gallery.prototype.updateCarousel = function () {
		if ( ! this.track ) {
			return;
		}
		var max = this.track.scrollWidth - this.track.clientWidth - 2;
		this.prevBtn.disabled = this.track.scrollLeft <= 2;
		this.nextBtn.disabled = this.track.scrollLeft >= max;
	};

	Gallery.prototype.initLightbox = function () {
		var self = this;
		this.root.addEventListener( 'click', function ( e ) {
			var link = e.target.closest( 'a.mg-open' );
			if ( ! link || ! self.root.contains( link ) || e.ctrlKey || e.metaKey || e.shiftKey || e.button > 0 ) {
				return;
			}
			e.preventDefault();
			self.openLightbox( self.cfg.layout === 'single' ? self.items : self.filtered, link );
		} );
	};

	Gallery.prototype.openLightbox = function ( pool, link, extra ) {
		var links = [];
		pool.forEach( function ( it ) {
			var a = it.querySelector( 'a.mg-open' );
			if ( a ) {
				links.push( a );
			}
		} );
		var list = links.map( function ( a ) {
			var thumb = a.querySelector( '.mg-img' );
			return {
				src: a.getAttribute( 'href' ),
				title: a.getAttribute( 'data-mg-title' ) || '',
				desc: a.getAttribute( 'data-mg-desc' ) || '',
				alt: thumb ? thumb.getAttribute( 'alt' ) : '',
				thumb: thumb ? ( thumb.currentSrc || thumb.src ) : a.getAttribute( 'href' )
			};
		} );
		var opts = {};
		Object.keys( this.cfg.lightbox || {} ).forEach( function ( k ) {
			opts[ k ] = this.cfg.lightbox[ k ];
		}, this );
		Object.keys( extra || {} ).forEach( function ( k ) {
			opts[ k ] = extra[ k ];
		} );
		if ( this.root.classList.contains( 'mg-ctrl-colored' ) ) {
			var cs = window.getComputedStyle( this.root );
			opts.accent = cs.getPropertyValue( '--mg-ctrl-active' ).trim();
			opts.accentFg = cs.getPropertyValue( '--mg-ctrl-active-on' ).trim() || '#fff';
		}
		Lightbox.open( list, Math.max( 0, links.indexOf( link ) ), opts );
	};

	Gallery.prototype.initProtection = function () {
		if ( ! this.cfg.noRightClick ) {
			return;
		}
		var block = function ( e ) {
			if ( e.target.tagName === 'IMG' ) {
				e.preventDefault();
			}
		};
		this.root.addEventListener( 'contextmenu', block );
		this.root.addEventListener( 'dragstart', block );
		if ( ! this.lbProtected ) {
			this.lbProtected = true;
			Lightbox.build();
			Lightbox.root.addEventListener( 'contextmenu', block );
			Lightbox.root.addEventListener( 'dragstart', block );
		}
	};

	/* ================================================================== */
	function init( scope ) {
		toArray( ( scope || document ).querySelectorAll( '.mesgallery' ) ).forEach( function ( root ) {
			if ( ! root.mgGallery ) {
				root.mgGallery = new Gallery( root );
			}
		} );
	}
	window.MesGalleries = { init: init };

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', function () {
			init();
		} );
	} else {
		init();
	}
}() );
