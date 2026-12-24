/**
 * Opalina Shopee Sync – pictures in their frame, drawn by the browser before anything is made on the server.
 *
 * <span data-opl-deco='{"s":"vong","k":"cover","p":[[id,url,x,y,zoom]],"t":{"name":"…"},"i":["gem"]}'>
 * The same numbers as src/Catalog/Decor/Composer.php: photo behind, frame on top, then icons and words.
 * A sixth value of a photo is PictureLook::white(): a product on white, shown whole.
 */
( function () {
	'use strict';

	var source = document.getElementById( 'opl-decor-data' );
	if ( ! source ) {
		return;
	}
	var data = JSON.parse( source.textContent );
	var NS = 'http://www.w3.org/2000/svg';
	var SMALLEST = 0.62; // Composer::SMALLEST.
	var ROOM = 0.96; // Composer::ROOM.
	var FADE = 0.1; // Composer::FADE.
	var MARK = 96; // Cạnh một ô trong icons.webp, hình vẽ chiếm 88.

	function svg( name, attrs, parent ) {
		var node = document.createElementNS( NS, name );
		Object.keys( attrs ).forEach( function ( key ) {
			node.setAttribute( key, attrs[ key ] );
		} );
		parent.appendChild( node );
		return node;
	}

	/** Composer::place(): all of the product, on the white of the page. */
	function whole( node, slot, white, focus ) {
		var wide = white[ 2 ] * white[ 5 ];
		var high = white[ 3 ];
		var scale = ROOM * Math.min( slot.w / wide, slot.h / high ) * focus[ 2 ];
		var from = function ( start, part ) {
			return part < 100 ? 100 * start / ( 100 - part ) + '%' : '0%';
		};
		var style = node.style;
		style.right = 'auto';
		style.bottom = 'auto';
		style.width = 100 * wide * scale / slot.w + '%';
		style.height = 100 * high * scale / slot.h + '%';
		style.left = ( slot.w - wide * scale ) * focus[ 0 ] / slot.w + '%';
		style.top = ( slot.h - high * scale ) * focus[ 1 ] / slot.h + '%';
		style.backgroundSize = 10000 / white[ 2 ] + '% ' + 10000 / white[ 3 ] + '%';
		style.backgroundPosition = from( white[ 0 ], white[ 2 ] ) + ' ' + from( white[ 1 ], white[ 3 ] );
		style.filter = white[ 4 ] ? 'brightness(' + 255 / ( 255 - white[ 4 ] ) + ')' : '';
		if ( white[ 1 ] <= 0 ) {
			style.webkitMaskImage = 'linear-gradient(transparent,#000 ' + 100 * FADE + '%)';
			style.maskImage = style.webkitMaskImage;
		}
	}

	/** Move and zoom a photo inside its window. */
	function aim( node, focus ) {
		if ( node.oplWhite ) {
			whole( node, node.oplSlot, node.oplWhite, focus );
			return;
		}
		var at = focus[ 0 ] + '% ' + focus[ 1 ] + '%';
		node.style.backgroundPosition = at;
		node.style.objectPosition = at;
		node.style.transformOrigin = at;
		node.style.transform = 'scale(' + focus[ 2 ] + ')';
	}

	/** Make words smaller until they fit, then leave out the last ones. */
	function fit( node, spot, words ) {
		node.textContent = words;
		var long = node.getComputedTextLength();
		if ( ! spot.w || long <= spot.w ) {
			return;
		}
		node.setAttribute( 'font-size', Math.max( SMALLEST * spot.s, spot.s * spot.w / long * 0.995 ) );
		while ( node.getComputedTextLength() > spot.w && words.lastIndexOf( ' ' ) > 0 ) {
			words = words.slice( 0, words.lastIndexOf( ' ' ) ).replace( /[ ,;–-]+$/, '' );
			node.textContent = words;
		}
	}

	function draw( box ) {
		var spec = JSON.parse( box.getAttribute( 'data-opl-deco' ) );
		var style = data.styles[ spec.s ];
		var frame = style && style.kinds[ spec.k ];
		if ( ! frame ) {
			return;
		}
		box.textContent = '';
		frame.photos.forEach( function ( slot, i ) {
			var photo = spec.p[ i ];
			if ( ! photo ) {
				return;
			}
			var hole = document.createElement( 'span' );
			hole.className = 'opl-deco__photo' + ( slot.round ? ' is-round' : '' );
			hole.style.left = 100 * slot.x / frame.w + '%';
			hole.style.top = 100 * slot.y / frame.h + '%';
			hole.style.width = 100 * slot.w / frame.w + '%';
			hole.style.height = 100 * slot.h / frame.h + '%';
			var inner = document.createElement( 'span' );
			inner.setAttribute( 'data-opl-photo', photo[ 0 ] );
			inner.style.backgroundImage = 'url("' + String( photo[ 1 ] ).replace( /["\\\n]/g, encodeURIComponent ) + '")';
			inner.oplSlot = slot;
			inner.oplWhite = photo[ 5 ];
			aim( inner, photo.slice( 2, 5 ) );
			hole.appendChild( inner );
			box.appendChild( hole );
		} );
		var big = box.clientWidth * ( window.devicePixelRatio || 1 ) > 560;
		var top = document.createElement( 'img' );
		top.alt = '';
		top.src = style.own || data.base + spec.s + '/' + spec.k + ( big ? '' : '-s' ) + '.webp?ver=' + data.v;
		box.appendChild( top );

		var layer = svg( 'svg', { viewBox: '0 0 ' + frame.w + ' ' + frame.h, 'aria-hidden': 'true' }, box );
		frame.icons.forEach( function ( spot, i ) {
			var at = data.icons.indexOf( ( spec.i || [] )[ i ] );
			if ( at < 0 ) {
				return;
			}
			var side = spot.s * MARK / 88;
			var cell = svg( 'svg', { x: spot.x - side / 2, y: spot.y - side / 2, width: side, height: side, viewBox: at * MARK + ' 0 ' + MARK + ' ' + MARK }, layer );
			svg( 'image', { href: data.base + spec.s + '/icons.webp?ver=' + data.v, width: MARK * data.icons.length, height: MARK }, cell );
		} );
		frame.texts.forEach( function ( spot ) {
			var words = spec.t[ spot.k ];
			if ( words ) {
				fit( svg( 'text', {
					x: spot.x,
					y: spot.y,
					'font-size': spot.s,
					'text-anchor': spot.a,
					fill: spot.c,
					'font-family': 'serif' === spot.f.split( '-' )[ 0 ] ? 'Opl Lora' : 'Opl Work Sans',
					'font-weight': /-bold$/.test( spot.f ) ? 700 : 400,
				}, layer ), spot, words );
			}
		} );
	}

	var boxes = Array.prototype.slice.call( document.querySelectorAll( '[data-opl-deco]' ) );
	var drawn = [];

	function show( box ) {
		if ( drawn.indexOf( box ) < 0 ) {
			drawn.push( box );
			draw( box );
		}
	}

	function start() {
		if ( ! window.IntersectionObserver ) {
			boxes.forEach( show );
			return;
		}
		var watch = new IntersectionObserver( function ( seen ) {
			seen.forEach( function ( one ) {
				if ( one.isIntersecting ) {
					watch.unobserve( one.target );
					show( one.target );
				}
			} );
		}, { rootMargin: '600px' } );
		boxes.forEach( function ( box ) {
			watch.observe( box );
		} );
	}

	/** Words are measured to fit, so the fonts come first. */
	function fonts() {
		if ( ! document.fonts || ! document.fonts.load ) {
			return Promise.resolve();
		}
		return Promise.race( [
			Promise.all( [ '400 20px "Opl Lora"', '700 20px "Opl Lora"', '400 20px "Opl Work Sans"', '700 20px "Opl Work Sans"' ].map( function ( font ) {
				return document.fonts.load( font, 'Trang sức ạ' );
			} ) ),
			new Promise( function ( done ) {
				setTimeout( done, 4000 );
			} ),
		] ).catch( function () {} );
	}

	/** Change the description of a box and draw it again when it is on the page already. */
	function change( box, edit ) {
		var spec = JSON.parse( box.getAttribute( 'data-opl-deco' ) );
		if ( false === edit( spec ) ) {
			return;
		}
		box.setAttribute( 'data-opl-deco', JSON.stringify( spec ) );
		if ( drawn.indexOf( box ) >= 0 ) {
			draw( box );
		}
	}

	document.querySelectorAll( '[data-opl-focus]' ).forEach( function ( group ) {
		var id = Number( group.getAttribute( 'data-opl-focus' ) );
		var bars = Array.prototype.slice.call( group.querySelectorAll( 'input' ) );
		var tile = group.closest( '.opl-pic' );
		var picture = tile && tile.querySelector( '.opl-pic__image img' );

		function move() {
			var focus = bars.map( function ( bar ) {
				return Number( bar.value );
			} );
			if ( picture ) {
				aim( picture, focus );
			}
			document.querySelectorAll( '[data-opl-photo="' + id + '"]' ).forEach( function ( node ) {
				aim( node, focus );
			} );
			return focus;
		}
		group.addEventListener( 'input', move );
		group.addEventListener( 'change', function () {
			var focus = move();
			boxes.forEach( function ( box ) {
				change( box, function ( spec ) {
					var there = false;
					spec.p.forEach( function ( photo ) {
						if ( photo[ 0 ] === id ) {
							photo.splice( 2, 3, focus[ 0 ], focus[ 1 ], focus[ 2 ] );
							there = true;
						}
					} );
					return there;
				} );
			} );
		} );
		move();
	} );

	document.querySelectorAll( '[data-opl-word]' ).forEach( function ( field ) {
		field.addEventListener( 'input', function () {
			var form = field.closest( 'form' );
			boxes.forEach( function ( box ) {
				if ( form.contains( box ) ) {
					change( box, function ( spec ) {
						spec.t[ field.getAttribute( 'data-opl-word' ) ] = field.value;
					} );
				}
			} );
		} );
	} );

	fonts().then( start );
}() );
