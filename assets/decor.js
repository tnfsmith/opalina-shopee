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

	/** Composer::whole(): the whole photo, as large as makes the product fill the window. */
	function whole( node, slot, white, focus ) {
		var wide = white[ 2 ] * white[ 5 ]; // Of the product, when the photo is 100 high.
		var high = white[ 3 ];
		var room = slot.safe || [ 0, 0, slot.w, slot.h ]; // No logo or promise covers this part.
		var hangs = slot.round && white[ 1 ] <= 0; // Composer::place(): the chain leaves the photo at the top.
		var fits = Math.min( room[ 2 ] / wide, room[ 3 ] / high );
		if ( slot.round ) {
			fits = Math.min( fits, Math.min( room[ 2 ], room[ 3 ] ) * ( hangs ? high / ( high * high + wide * wide / 4 ) : 1 / Math.sqrt( wide * wide + high * high ) ) );
		}
		var scale = ROOM * fits * focus[ 2 ];
		var style = node.style;
		style.right = 'auto';
		style.bottom = 'auto';
		style.width = 10000 * white[ 5 ] * scale / slot.w + '%';
		style.height = 10000 * scale / slot.h + '%';
		style.left = ( 100 * room[ 0 ] + ( room[ 2 ] - wide * scale ) * focus[ 0 ] - 100 * white[ 0 ] * white[ 5 ] * scale ) / slot.w + '%';
		style.top = ( 100 * room[ 1 ] + ( room[ 3 ] - high * scale ) * ( hangs ? 2 * focus[ 1 ] - 100 : focus[ 1 ] ) - 100 * white[ 1 ] * scale ) / slot.h + '%';
		style.backgroundSize = '100% 100%';
		style.backgroundPosition = '0 0';
		style.filter = white[ 4 ] ? 'brightness(' + 255 / ( 255 - white[ 4 ] ) + ')' : '';
		if ( white[ 1 ] <= 0 ) {
			style.webkitMaskImage = 'linear-gradient(transparent,#000 ' + FADE * high + '%)';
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
		var least = SMALLEST * spot.s;
		var size = Math.max( least, spot.s * spot.w / long * 0.995 );
		node.setAttribute( 'font-size', size );
		while ( size > least && node.getComputedTextLength() > spot.w ) {
			size = Math.max( least, size * 0.99 );
			node.setAttribute( 'font-size', size );
		}
		while ( node.getComputedTextLength() > spot.w && words.lastIndexOf( ' ' ) > 0 ) {
			words = words.slice( 0, words.lastIndexOf( ' ' ) ).replace( /[ ,;–-]+$/, '' );
			node.textContent = words;
		}
	}

	function draw( box ) {
		var spec = JSON.parse( box.getAttribute( 'data-opl-deco' ) );
		var style = data.styles[ spec.s ];
		var frame = style && style.kinds[ spec.k ];
		frame = frame && Object.assign( {}, frame, ( frame.for || {} )[ spec.l ] ); // Khung vẽ riêng cho dòng hàng này.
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
			inner.oplClose = 'close' === spec.k;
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
		top.src = style.own || data.base + ( frame.file || style.files + '/' + spec.k ) + ( big ? '' : '-s' ) + '.webp?ver=' + data.v;
		box.appendChild( top );

		var layer = svg( 'svg', { viewBox: '0 0 ' + frame.w + ' ' + frame.h, 'aria-hidden': 'true' }, box );
		frame.icons.forEach( function ( spot, i ) {
			var at = data.icons.indexOf( ( spec.i || [] )[ i ] );
			if ( at < 0 ) {
				return;
			}
			var side = spot.s * MARK / 88;
			var cell = svg( 'svg', { x: spot.x - side / 2, y: spot.y - side / 2, width: side, height: side, viewBox: at * MARK + ' 0 ' + MARK + ' ' + MARK }, layer );
			svg( 'image', { href: data.base + style.files + '/icons.webp?ver=' + data.v, width: MARK * data.icons.length, height: MARK }, cell );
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

	/** The picture from nearby has sliders of its own, so the ones of the photo itself leave it alone. */
	document.querySelectorAll( '[data-opl-focus]' ).forEach( function ( group ) {
		var id = Number( group.getAttribute( 'data-opl-focus' ) );
		var close = group.hasAttribute( 'data-opl-close' );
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
				if ( close === !! node.oplClose ) {
					aim( node, focus );
				}
			} );
			return focus;
		}
		group.addEventListener( 'input', move );
		group.addEventListener( 'change', function () {
			var focus = move();
			var from = close && group.parentNode.querySelector( 'select' );
			if ( from && '0' === from.value && id ) {
				from.value = String( id ); // Đã tự canh thì giữ đúng ảnh này, không tự chọn nữa.
			}
			boxes.forEach( function ( box ) {
				change( box, function ( spec ) {
					var there = false;
					if ( close !== ( 'close' === spec.k ) ) {
						return false;
					}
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
			var only = field.closest( '[data-opl-words]' ); // Bộ ảnh bìa có ba ảnh, mỗi ảnh một lời.
			boxes.forEach( function ( box ) {
				if ( form.contains( box ) ) {
					change( box, function ( spec ) {
						if ( only && spec.s !== only.getAttribute( 'data-opl-words' ) ) {
							return false;
						}
						spec.t[ field.getAttribute( 'data-opl-word' ) ] = field.value || field.placeholder;
					} );
				}
			} );
		} );
	} );

	var busy = false;

	/** @return {Promise} What the server answered; rejected when it refuses, with stop when the next one would fail too. */
	function post( fields ) {
		var body = new FormData();
		Object.keys( fields ).forEach( function ( key ) {
			body.append( key, fields[ key ] );
		} );
		return fetch( window.ajaxurl, { method: 'POST', body: body, credentials: 'same-origin' } ).then( function ( response ) {
			return response.json().catch( function () {
				throw new Error( 'Máy chủ trả lời mã ' + response.status + '.' );
			} );
		} ).then( function ( answer ) {
			if ( ! answer.ok ) {
				var error = new Error( answer.message || 'Máy chủ không nhận.' );
				error.stop = answer.stop;
				throw error;
			}
			return answer;
		} );
	}

	/**
	 * Work through a list, one at a time: the server needs a while for each, and one it refuses does not stop the others.
	 *
	 * @param {Element}  box   Holds the line that says how far it is.
	 * @param {Array}    list  What to do.
	 * @param {string}   doing What is being done, "Đang tải".
	 * @param {Function} name  Name of one of them.
	 * @param {Function} work  Does one, returns a promise.
	 */
	function queue( box, list, doing, name, work ) {
		var said = box.querySelector( '[role="status"]' );
		var bad = [];
		var done = 0;
		var stop = false;

		function say( text ) {
			said.textContent = text;
			if ( bad.length ) {
				var lines = document.createElement( 'ul' );
				bad.forEach( function ( line ) {
					var item = document.createElement( 'li' );
					item.textContent = line;
					lines.appendChild( item );
				} );
				said.appendChild( lines );
			}
		}

		if ( busy || ! list.length ) {
			return;
		}
		busy = true;
		box.setAttribute( 'data-opl-busy', '1' ); // Trang không tự tải lại giữa chừng, cũng không xóa mất lời báo lỗi.
		said.scrollIntoView( { block: 'nearest' } );
		list.reduce( function ( before, one, i ) {
			return before.then( function () {
				if ( stop ) {
					return null;
				}
				say( doing + ' ' + ( i + 1 ) + ' trên ' + list.length + ': ' + name( one ) + '…' );
				return work( one ).then( function () {
					done++;
				} ).catch( function ( error ) {
					bad.push( name( one ) + ': ' + error.message );
					stop = !! error.stop;
				} );
			} );
		}, Promise.resolve() ).then( function () {
			busy = false;
			if ( ! bad.length ) {
				say( 'Xong ' + done + '. Đang tải lại trang…' );
				window.location.reload();
				return;
			}
			say( 'Xong ' + done + ', không được ' + bad.length + ( stop ? ', đã dừng ' + ( list.length - done - bad.length ) + ' cái còn lại' : '' ) + '. Tải lại trang để xem phần đã xong.' );
		} );
	}

	/** Cut-outs made elsewhere. */
	document.querySelectorAll( '[data-opl-cuts]' ).forEach( function ( box ) {
		var most = Number( box.getAttribute( 'data-opl-most' ) );

		document.querySelectorAll( '[data-opl-cut]' ).forEach( function ( field ) {
			field.addEventListener( 'change', function () {
				var files = Array.prototype.slice.call( field.files );
				field.value = '';
				queue( box, files, 'Đang tải', function ( file ) {
					return file.name;
				}, function ( file ) {
					return file.size > most ? Promise.reject( new Error( 'Tệp quá nặng.' ) ) : post( {
						action: 'opl_shopee_decor_cut',
						_wpnonce: box.getAttribute( 'data-opl-cuts' ),
						photo: field.getAttribute( 'data-opl-cut' ),
						file: file,
					} );
				} );
			} );
		} );
	} );

	/** Finished pictures the owner approved, whole sets or single variations: the name says where each belongs. */
	document.querySelectorAll( '[data-opl-ready]' ).forEach( function ( box ) {
		var most = Number( box.getAttribute( 'data-opl-most' ) );
		var field = box.querySelector( '[data-opl-ready-pick]' );
		var action = 'opl_shopee_decor_' + ( box.getAttribute( 'data-opl-kind' ) || 'ready' );

		field.addEventListener( 'change', function () {
			var files = Array.prototype.slice.call( field.files );
			field.value = '';
			queue( box, files, 'Đang tải', function ( file ) {
				return file.name;
			}, function ( file ) {
				return file.size > most ? Promise.reject( new Error( 'Tệp quá nặng.' ) ) : post( {
					action: action,
					_wpnonce: box.getAttribute( 'data-opl-ready' ),
					file: file,
				} );
			} );
		} );
	} );

	/** Photos a set still needs: the server reads from the names where each belongs, the owner looks, then they go up. */
	document.querySelectorAll( '[data-opl-need]' ).forEach( function ( box ) {
		var most = Number( box.getAttribute( 'data-opl-most' ) );
		var pick = box.querySelector( '[data-opl-need-pick]' );
		var list = box.querySelector( '[data-opl-need-list]' );
		var rows = list.querySelector( 'tbody' );
		var go = box.querySelector( '[data-opl-need-go]' );
		var said = box.querySelector( '[role="status"]' );
		var chosen = [];

		function ask( action, fields ) {
			return post( Object.assign( { action: 'opl_shopee_' + action, _wpnonce: box.getAttribute( 'data-opl-need' ) }, fields ) );
		}

		function send( one ) {
			return one.file.size > most ? Promise.reject( new Error( 'Tệp quá nặng.' ) ) : ask( 'decor_need', {
				product: one.product,
				place: one.place,
				sure: one.sure ? '1' : '',
				file: one.file,
			} );
		}

		function name( one ) {
			return one.file.name;
		}

		function clear( one ) {
			return ! Number( one.product ) || ! one.place;
		}

		function count() {
			var ready = chosen.filter( function ( one ) {
				return ! clear( one );
			} ).length;
			list.hidden = ! chosen.length;
			go.disabled = ! ready;
			go.textContent = ready ? 'Đưa ' + ready + ' ảnh vào bộ ảnh' : 'Chưa có ảnh nào rõ chỗ';
			box.toggleAttribute( 'data-opl-busy', chosen.length > 0 ); // Trang không tự tải lại khi đang xem danh sách.
		}

		function line( one, why ) {
			var row = box.querySelector( 'template' ).content.firstElementChild.cloneNode( true );
			var product = row.querySelector( '[data-opl-need-product]' );
			var place = row.querySelector( '[data-opl-need-place]' );
			var state = row.querySelector( '.opl-need__why' );
			var picture = row.querySelector( 'img' );

			function tell( text ) {
				state.textContent = text || ( clear( one ) ? 'Chọn sản phẩm và chỗ dùng.' : 'Sẵn sàng' );
				state.classList.toggle( 'opl-bad', clear( one ) );
				count();
			}
			picture.src = URL.createObjectURL( one.file );
			row.querySelector( '.opl-need__name' ).textContent = one.file.name;
			product.value = String( one.product );
			place.value = one.place;
			product.addEventListener( 'change', function () {
				one.product = product.value;
				one.sure = true;
				tell();
			} );
			place.addEventListener( 'change', function () {
				one.place = place.value;
				tell();
			} );
			row.querySelector( '[data-opl-need-out]' ).addEventListener( 'click', function () {
				URL.revokeObjectURL( picture.src );
				chosen.splice( chosen.indexOf( one ), 1 );
				row.remove();
				count();
			} );
			rows.appendChild( row );
			tell( why );
		}

		pick.addEventListener( 'change', function () {
			var files = Array.prototype.slice.call( pick.files );
			pick.value = '';
			if ( busy || ! files.length ) {
				return;
			}
			said.textContent = 'Đang đọc tên ' + files.length + ' tệp…';
			ask( 'decor_need_names', { names: JSON.stringify( files.map( function ( file ) {
				return file.name;
			} ) ) } ).then( function ( answer ) {
				said.textContent = answer.files.length < files.length ? 'Mỗi lần xem được ' + answer.files.length + ' tệp. Các tệp còn lại chọn ở lượt sau.' : '';
				answer.files.forEach( function ( found, i ) {
					var one = { file: files[ i ], product: found.product, place: found.place, sure: false };
					chosen.push( one );
					line( one, found.why );
				} );
			} ).catch( function ( error ) {
				said.textContent = error.message;
			} );
		} );
		go.addEventListener( 'click', function () {
			if ( busy ) {
				return;
			}
			go.disabled = true;
			queue( box, chosen.filter( function ( one ) {
				return ! clear( one );
			} ), 'Đang tải', name, send );
		} );
		document.querySelectorAll( '[data-opl-need-one]' ).forEach( function ( item ) {
			var field = item.querySelector( 'input[type="file"]' );
			field.addEventListener( 'change', function () {
				var file = field.files[ 0 ];
				field.value = '';
				queue( item, file ? [ {
					file: file,
					product: item.getAttribute( 'data-opl-need-one' ),
					place: item.getAttribute( 'data-opl-place' ),
					sure: true,
				} ] : [], 'Đang tải', name, send );
			} );
		} );
	} );

	/** The AI looks at the photos, one product at a time. */
	document.querySelectorAll( '[data-opl-read]' ).forEach( function ( box ) {
		box.querySelectorAll( '[data-opl-jobs]' ).forEach( function ( button ) {
			button.addEventListener( 'click', function () {
				queue( box, JSON.parse( button.getAttribute( 'data-opl-jobs' ) ), 'AI đang xem ảnh của sản phẩm', function ( job ) {
					return job.name;
				}, function ( job ) {
					return post( {
						action: 'opl_shopee_decor_read',
						_wpnonce: box.getAttribute( 'data-opl-read' ),
						product: job.product,
						photos: job.photos.join( ',' ),
					} );
				} );
			} );
		} );
	} );

	/** Canva cuts out the ticked photos. One takes up to a minute, so the server is asked again until it is there. */
	document.querySelectorAll( '[data-opl-canva]' ).forEach( function ( button ) {
		var form = button.closest( 'form' );

		function cut( photo, left ) {
			return post( {
				action: 'opl_shopee_decor_canva_cut',
				_wpnonce: button.getAttribute( 'data-opl-canva' ),
				photo: photo,
			} ).then( function ( answer ) {
				if ( ! answer.more ) {
					return null;
				}
				if ( left < 1 ) {
					throw new Error( 'Canva làm lâu quá. Bấm lại sau ít phút.' );
				}
				return cut( photo, left - 1 );
			} );
		}
		button.addEventListener( 'click', function () {
			var photos = Array.prototype.map.call( form.querySelectorAll( 'input[name="photos[]"]:checked' ), function ( one ) {
				return one.value;
			} );
			if ( ! photos.length ) {
				form.querySelector( '[role="status"]' ).textContent = 'Chưa đánh dấu ảnh nào.';
				return;
			}
			queue( form, photos, 'Canva đang tách nền ảnh', function ( photo ) {
				return '#' + photo;
			}, function ( photo ) {
				return cut( photo, 15 );
			} );
		} );
	} );

	document.querySelectorAll( '[data-opl-all]' ).forEach( function ( field ) {
		field.addEventListener( 'change', function () {
			field.form.querySelectorAll( 'input[name="photos[]"]' ).forEach( function ( one ) {
				one.checked = field.checked;
			} );
		} );
	} );

	fonts().then( start );
}() );
