/**
 * "AI dựng bộ ảnh": đặt logo, chữ và thước lên ảnh AI đã vẽ, rồi cất bộ đã duyệt.
 * Cách đặt lấy nguyên từ mã dựng các bộ đã duyệt (docs/trang-tri/t69, t77, t79, t80). Tọa độ theo cạnh 2.000 px.
 */
( function () {
	'use strict';

	var root = document.querySelector( '[data-opl-make]' );
	var box  = document.getElementById( 'opl-make-data' );
	if ( ! root || ! box ) {
		return;
	}
	var data  = JSON.parse( box.textContent );
	var W     = 2000;
	var BROWN = '#674221';
	var INK   = '#28231f';
	var GOLD  = '#ac8347';
	var SOFT  = '#c4a36e';
	var TITLE = 'italic 600 {}px Lora';
	var BOLD  = '700 {}px Lora';
	var PLAIN = '600 {}px Jakarta';
	var HIGH  = 430;  // Khoảng đặt món trên bìa: dưới logo, trên tên. Các bìa đã duyệt đo được 400–540 và 1380–1700.
	var LOW   = 1652;
	var KEY   = 'opl-make-' + data.product + '-' + data.stamp;
	var pics  = {};
	var frame;
	var wrong = {};
	var said  = root.querySelector( '.opl-make__said' );
	var c;     // Bút vẽ của tấm đang dựng.
	var lines; // Chữ đã đặt trên tấm đang dựng, để không chồng nhau.

	var state = { words: {}, first: {}, edges: null, edged: 0, worn: 0, zoom: 1, x: 0.5, y: 0.5 };
	try {
		var kept = JSON.parse( window.localStorage.getItem( KEY ) || '{}' );
		Object.keys( state ).forEach( function ( key ) {
			state[ key ] = kept[ key ] === undefined || kept[ key ] === null ? state[ key ] : kept[ key ];
		} );
	} catch ( e ) {} // eslint-disable-line no-empty

	function keep() {
		try {
			window.localStorage.setItem( KEY, JSON.stringify( state ) );
		} catch ( e ) {} // eslint-disable-line no-empty
	}

	function all( query, from ) {
		return Array.prototype.slice.call( ( from || root ).querySelectorAll( query ) );
	}

	function tile( slot ) {
		return root.querySelector( '[data-opl-tile="' + slot + '"]' );
	}

	function load( url ) {
		return new Promise( function ( done, fail ) {
			var img     = new Image();
			img.onload  = function () {
				done( img );
			};
			img.onerror = function () {
				fail( new Error( 'Không đọc được ảnh. Tải lại trang.' ) );
			};
			img.src     = url;
		} );
	}

	function file( what, number ) {
		var made = data.made[ number ];
		return data.url + '?action=opl_shopee_make_file&what=' + what + '&product=' + data.product + '&number=' + number + '&v=' + ( 'made' === what && made ? made.at : 0 ) + '&_wpnonce=' + data.nonce;
	}

	/* ---------- Bút vẽ ---------- */

	function sheet() {
		var el    = document.createElement( 'canvas' );
		el.width  = W;
		el.height = W;
		c         = el.getContext( '2d' );
		lines     = [];
		c.imageSmoothingQuality = 'high';
		c.fillStyle = '#fff';
		c.fillRect( 0, 0, W, W );
		return el;
	}

	function line( x, y, x2, y2, color, width ) {
		c.strokeStyle = color;
		c.lineWidth   = width;
		c.beginPath();
		c.moveTo( x, y );
		c.lineTo( x2, y2 );
		c.stroke();
	}

	/** Bề ngang và chiều cao phần mực thật của chữ. */
	function ink( text, face, size ) {
		c.font = face.replace( '{}', size );
		var m = c.measureText( text );
		return { m: m, w: m.actualBoundingBoxLeft + m.actualBoundingBoxRight, up: m.actualBoundingBoxAscent, down: m.actualBoundingBoxDescent };
	}

	/** Một dòng chữ, căn theo phần mực. Không vừa, chạm mép hay chồng chữ khác thì báo lỗi, không tự cắt. */
	function label( text, x, y, limit, size, face, color, align, min ) {
		text = text.normalize( 'NFC' );
		var t = ink( text, face, size );
		while ( t.w > limit ) {
			if ( --size < min ) {
				throw new Error( 'Chữ quá dài, rút gọn lại: ' + text );
			}
			t = ink( text, face, size );
		}
		var left   = 'center' === align ? x - t.w / 2 : x;
		var top    = y - ( t.up + t.down ) / 2;
		var right  = left + t.w;
		var bottom = 2 * y - top;
		if ( left < 80 || right > W - 80 || top < 70 || bottom > W - 70 ) {
			throw new Error( 'Chữ chạm mép ảnh: ' + text );
		}
		lines.forEach( function ( one ) {
			if ( left < one.right && right > one.left && top < one.bottom + 8 && bottom > one.top - 8 ) {
				throw new Error( 'Chữ chồng nhau: ' + text );
			}
		} );
		lines.push( { left: left, right: right, top: top, bottom: bottom } );
		c.fillStyle = color;
		c.fillText( text, left + t.m.actualBoundingBoxLeft, top + t.up );
		return t.w;
	}

	/** Hai nét vàng hai bên logo hoặc tên. */
	function rules( gap, cy ) {
		[ -1, 1 ].forEach( function ( dir ) {
			if ( gap > 827 ) {
				return;
			}
			var a     = 1000 + dir * gap;
			var b     = 1000 + dir * 894;
			var shade = c.createLinearGradient( a, cy, b, cy );
			shade.addColorStop( 0, '#94692b' );
			shade.addColorStop( 0.58, '#c9a568' );
			shade.addColorStop( 1, '#f6ecd8' );
			line( a, cy, b, cy, shade, 4 );
		} );
	}

	function logo( place ) {
		var w = 'giua' === place ? 408 : 258; // Cắt nguyên biểu trưng và chữ từ khung chuẩn, không gõ lại.
		c.drawImage( frame, 826, 30, 348, 248, 'giua' === place ? 1000 - w / 2 : 1650, 'giua' === place ? 67 : 62, w, w * 248 / 348 );
	}

	/** Mờ dần vào nền trắng ở mép vùng cắt: [trên, phải, dưới, trái]. */
	function fade( x, y, w, h, pads ) {
		[ [ x, y, x, y + pads[0] ], [ x + w, y, x + w - pads[1], y ], [ x, y + h, x, y + h - pads[2] ], [ x, y, x + pads[3], y ] ].forEach( function ( q, i ) {
			if ( ! pads[ i ] ) {
				return;
			}
			var shade = c.createLinearGradient( q[0], q[1], q[2], q[3] );
			shade.addColorStop( 0, '#fff' );
			shade.addColorStop( 1, 'rgba(255,255,255,0)' );
			c.fillStyle = shade;
			c.fillRect( x - 1, y - 1, w + 2, h + 2 );
		} );
	}

	/* ---------- Từng tấm ---------- */

	function word( key ) {
		return ( state.words[ key ] || '' ).replace( /\s+/g, ' ' ).trim();
	}

	function title( name ) {
		var parts = name.split( /\s*\|\s*/ );
		if ( parts.length < 2 ) {
			if ( ink( name, TITLE, 86 ).w <= 1740 ) {
				rules( label( name, 1000, 1820, 1590, 88, TITLE, BROWN, 'center', 67 ) / 2 + 41, 1823 );
				return;
			}
			parts = split( name );
		}
		if ( parts.length > 2 ) {
			throw new Error( 'Tên chỉ được hai dòng.' );
		}
		label( parts[0], 1000, 1720, 1760, 82, TITLE, BROWN, 'center', 62 );
		label( parts[1], 1000, 1835, 1760, 82, TITLE, BROWN, 'center', 62 );
	}

	/** Cân hai dòng, không tách số khỏi đơn vị. */
	function split( name ) {
		var words = name.split( ' ' );
		var best  = null;
		for ( var i = 2; i < words.length - 1; i++ ) {
			if ( /^\d/.test( words[ i - 1 ] ) || /^(li|mm|cm)$/i.test( words[ i ] ) ) {
				continue;
			}
			var two  = [ words.slice( 0, i ).join( ' ' ), words.slice( i ).join( ' ' ) ];
			var wide = Math.max( ink( two[0], TITLE, 86 ).w, ink( two[1], TITLE, 86 ).w );
			if ( ! best || wide < best.wide ) {
				best = { wide: wide, two: two };
			}
		}
		if ( ! best ) {
			throw new Error( 'Tên quá dài, rút gọn lại.' );
		}
		return best.two;
	}

	/** Mép trên, mép dưới và giữa món trên ảnh nền trắng, tính theo khung 2000. Bóng nhạt không tính. */
	function extent( img ) {
		var n     = 400;
		var el    = document.createElement( 'canvas' );
		el.width  = n;
		el.height = n;
		var pen   = el.getContext( '2d' );
		pen.fillStyle = '#fff';
		pen.fillRect( 0, 0, n, n );
		pen.drawImage( img, 0, 0, n, n );
		var q   = pen.getImageData( 0, 0, n, n ).data;
		var out = { top: n, bottom: 0, left: n, right: 0 };
		for ( var y = 0; y < n; y++ ) {
			for ( var x = 0; x < n; x++ ) {
				var i = 4 * ( y * n + x );
				if ( Math.min( q[ i ], q[ i + 1 ], q[ i + 2 ] ) < 205 ) {
					out.top    = Math.min( out.top, y );
					out.bottom = Math.max( out.bottom, y + 1 );
					out.left   = Math.min( out.left, x );
					out.right  = Math.max( out.right, x + 1 );
				}
			}
		}
		return { top: out.top * W / n, bottom: out.bottom * W / n, middle: ( out.left + out.right ) / 2 * W / n };
	}

	/** Món cao quá thì chạm logo hoặc tên: hạ xuống, thu lại vừa khoảng trống như các bìa đã duyệt. */
	function cover() {
		var at = extent( pics[1] );
		var s  = 1;
		var x  = 0;
		var y  = 0;
		if ( at.bottom > at.top && ( at.top < HIGH || at.bottom > LOW + 50 ) ) {
			s = Math.min( 1, ( LOW - HIGH ) / ( at.bottom - at.top ) );
			x = s < 1 ? W / 2 - at.middle * s : 0;
			y = at.top < HIGH ? HIGH - at.top * s : LOW - at.bottom * s;
		}
		c.drawImage( pics[1], x, y, W * s, W * s );
		logo( 'giua' );
		rules( 255, 319 );
		if ( ! word( 'name' ) ) {
			throw new Error( 'Chưa có tên trên ảnh bìa.' );
		}
		title( word( 'name' ) );
	}

	function single( slot ) {
		c.drawImage( pics[ slot ], 0, 0, W, W );
		logo( 'goc' );
	}

	/** Khung vuông cắt từ ảnh chụp người đeo. */
	function square() {
		var img  = pics.worn;
		var side = Math.min( img.naturalWidth, img.naturalHeight ) / state.zoom;
		return { side: side, x: ( img.naturalWidth - side ) * state.x, y: ( img.naturalHeight - side ) * state.y };
	}

	function worn() {
		if ( ! pics.worn ) {
			throw new Error( 'Chưa chọn ảnh người đeo.' );
		}
		var q = square();
		c.drawImage( pics.worn, q.x, q.y, q.side, q.side, 0, 0, W, W );
	}

	/** Chữ hai cột đứng chung đường chân, dù chữ nào có dấu trên, dấu dưới. */
	function row( text, x, foot, size, face, color, min ) {
		text = text.normalize( 'NFC' );
		var t = ink( text, face, size );
		while ( t.w > 822 && size > min ) {
			t = ink( text, face, --size );
		}
		label( text, x, foot + ( t.down - t.up ) / 2, 822, size, face, color, 'left', min );
	}

	function table() {
		for ( var i = 0; i < 4; i++ ) {
			var x = i % 2 ? 1060 : 115;
			var y = i < 2 ? 1430 : 1742;
			if ( ! word( 'k' + i ) || ! word( 'v' + i ) ) {
				throw new Error( 'Còn ô trống trong bảng thông số: dòng ' + ( i + 1 ) + '.' );
			}
			line( x, y - 95, x + 825, y - 95, SOFT, 3 );
			row( word( 'k' + i ), x, y + 24, 62, PLAIN, BROWN, 45 );
			row( word( 'v' + i ), x, y + 130, 75, BOLD, INK, 58 );
		}
	}

	/** Thước nằm ngang dưới món hàng, rộng đúng bằng viên đá. */
	function ruler( l, r ) {
		var y = 1170;
		line( l, y - 30, l, y + 30, GOLD, 4 );
		line( r, y - 30, r, y + 30, GOLD, 4 );
		if ( r - l < 380 ) {
			line( l, y, r, y, GOLD, 3 );
			label( word( 'size' ), ( l + r ) / 2, y + 82, 600, 85, BOLD, BROWN, 'center', 45 );
			return;
		}
		var mid  = ( l + r ) / 2;
		var half = label( word( 'size' ), mid, y, r - l - 120, 85, BOLD, BROWN, 'center', 45 ) / 2 + 30;
		line( l, y, mid - half, y, GOLD, 3 );
		line( mid + half, y, r, y, GOLD, 3 );
	}

	/** Khe giữa hai chiếc bông tai: cột ít mực nhất ở khoảng giữa. */
	function gap( from ) {
		var small   = document.createElement( 'canvas' );
		small.width = small.height = 400;
		var pen     = small.getContext( '2d', { willReadFrequently: true } );
		pen.drawImage( pics[ data.ruled ], 0, 0, 400, 400 );
		var p    = pen.getImageData( 0, 0, 400, 400 ).data;
		var a    = Math.round( ( from[0] + ( from[2] - from[0] ) * 0.35 ) / 5 );
		var b    = Math.round( ( from[0] + ( from[2] - from[0] ) * 0.65 ) / 5 );
		var best = ( a + b ) / 2;
		var low  = Infinity;
		for ( var x = a; x <= b; x++ ) {
			var sum = 0;
			for ( var y = 0; y < 400; y++ ) {
				sum += 255 - p[ ( y * 400 + x ) * 4 + 1 ];
			}
			sum += Math.abs( x - ( a + b ) / 2 ) / 10; // Bằng nhau thì lấy chính giữa.
			if ( sum < low ) {
				low  = sum;
				best = x;
			}
		}
		return best * 5;
	}

	function specs() {
		var from  = data.made[ data.ruled ].box.slice();
		var stone = data.made[ data.ruled ].stone || [ 0, from[1], 0, from[3] ];
		var mid   = state.edges ? ( state.edges[0] + state.edges[1] ) / 2 : 0;
		var high  = ( stone[1] + stone[3] ) / 2;
		if ( data.plain ) {
			c.drawImage( pics[ data.ruled ], 375, 20, 1250, 1250 );
			fade( 375, 20, 1250, 1250, [ 0, 140, 0, 140 ] );
			logo( 'goc' );
			table();
			return;
		}
		if ( ! state.edges || state.edges[1] - state.edges[0] < 40 ) {
			throw new Error( 'Chưa rõ mép viên đá. Kéo hai thanh bên dưới cho khớp.' );
		}
		if ( ! word( 'size' ) ) {
			throw new Error( 'Chưa có cỡ đá ghi trên thước.' );
		}
		var wide = state.edges[1] - state.edges[0];
		var s;
		if ( 'ring' === data.type ) {
			s = Math.min( 0.7816, 1010 / ( from[3] - from[1] ) );
			var left = 1000 - ( from[0] + from[2] ) / 2 * s;
			var top  = 780 - ( from[1] + from[3] ) / 2 * s;
			c.drawImage( pics[ data.ruled ], left, top, W * s, W * s );
			logo( 'goc' );
			var l = left + state.edges[0] * s;
			var r = left + state.edges[1] * s;
			[ l, r ].forEach( function ( x ) {
				line( x, 155, x, 215, GOLD, 4 );
				c.save();
				c.setLineDash( [ 9, 11 ] );
				line( x, 229, x, top + high * s - 26, SOFT, 3 );
				c.restore();
			} );
			if ( r - l < 300 ) { // Viên đá nhỏ: số đo nằm cạnh thước.
				line( l, 185, r, 185, GOLD, 3 );
				label( word( 'size' ), r + 45, 185, 400, 76, BOLD, BROWN, 'left', 45 );
			} else {
				var half = label( word( 'size' ), ( l + r ) / 2, 185, r - l - 120, 76, BOLD, BROWN, 'center', 45 ) / 2 + 26;
				line( l, 185, ( l + r ) / 2 - half, 185, GOLD, 3 );
				line( ( l + r ) / 2 + half, 185, r, 185, GOLD, 3 );
			}
			table();
			return;
		}
		if ( 'chain' === data.type || 'bracelet' === data.type ) {
			s = Math.min( 430 / wide, 1.1 );
			var far = 'bracelet' === data.type ? W : 1640; // Dây chuyền tan dần trước logo, lắc tay chạy ra mép như bộ đã duyệt.
			var at  = [ 1000 - mid * s, 830 - high * s ];
			var x0  = Math.max( W - far, at[0] );
			var x1  = Math.min( far, at[0] + W * s );
			var y0  = Math.max( 30, at[1] );
			var y1  = Math.min( 1105, at[1] + W * s );
			c.save();
			c.beginPath();
			c.rect( x0, y0, x1 - x0, y1 - y0 );
			c.clip();
			c.drawImage( pics[ data.ruled ], at[0], at[1], W * s, W * s );
			c.restore();
			fade( x0, y0, x1 - x0, y1 - y0, [ 60, x1 < W ? 140 : 0, 60, x0 > 0 ? 140 : 0 ] );
		} else {
			var room = [ 60, 60, 60, 60 ]; // Mép bạc sáng nằm ngoài khung đo: chừa đủ, không thì bị xén mờ.
			if ( 'earring' === data.type ) {
				var cut = gap( from );
				from[ mid > cut ? 0 : 2 ] = cut;
				room[ mid > cut ? 0 : 2 ] = 0;
			}
			s    = Math.min( 985 / ( from[3] - from[1] + 60 ), 600 / ( Math.max( mid - from[0], from[2] - mid ) + 20 ) );
			var y = 60 - ( from[1] - 30 - Math.max( 0, from[1] - room[1] ) ) * s;
			from = [ Math.max( 0, from[0] - room[0] ), Math.max( 0, from[1] - room[1] ), Math.min( W, from[2] + room[2] ), Math.min( W, from[3] + room[3] ) ];
			var w = ( from[2] - from[0] ) * s;
			var h = ( from[3] - from[1] ) * s;
			var x = 1000 - ( mid - from[0] ) * s;
			c.drawImage( pics[ data.ruled ], from[0], from[1], from[2] - from[0], from[3] - from[1], x, y, w, h );
			fade( x, y, w, h, [ 20, 20, 30, 20 ] );
		}
		logo( 'goc' );
		ruler( 1000 - wide * s / 2, 1000 + wide * s / 2 );
		table();
	}

	/** Dựng một tấm đủ cỡ. */
	function render( slot ) {
		var el = sheet();
		if ( 8 === slot || 9 === slot ) {
			c.drawImage( pics[ slot ], 0, 0, W, W );
		} else if ( 1 === slot ) {
			cover();
		} else if ( 2 === slot ) {
			worn();
		} else if ( 4 === slot ) {
			specs();
		} else {
			single( slot );
		}
		return el;
	}

	/* ---------- Trang ---------- */

	function complain( slot, text, bad ) {
		var fig  = tile( slot );
		var note = fig.querySelector( '.opl-make__bad' );
		wrong[ slot ] = bad ? text : '';
		if ( ! note ) {
			note           = document.createElement( 'p' );
			note.className = 'opl-make__bad';
			fig.insertBefore( note, fig.querySelector( 'details' ) );
		}
		note.textContent = text;
		note.hidden      = ! text;
		ready();
	}

	function usable( slot ) {
		return 2 === slot || pics[ 4 === slot ? data.ruled : slot ];
	}

	function show( slot ) {
		var fig  = tile( slot ); // Vẽ thử không có tấm 02, 08, 09.
		var view = fig && fig.querySelector( 'canvas' );
		if ( ! view || ! usable( slot ) ) {
			return;
		}
		var el;
		try {
			el = render( slot );
			complain( slot, 2 === slot && square().side < 1000 ? 'Vùng cắt nhỏ hơn 1.000 px, ảnh sẽ kém nét. Thu nhỏ lại hoặc chọn ảnh khác.' : '', false );
		} catch ( e ) {
			el = c.canvas;
			complain( slot, e.message, true );
		}
		var pen = view.getContext( '2d' );
		pen.imageSmoothingQuality = 'high';
		pen.drawImage( el, 0, 0, view.width, view.height );
	}

	var timers = {};
	function later( slot ) {
		clearTimeout( timers[ slot ] );
		timers[ slot ] = setTimeout( function () {
			show( slot );
		}, 120 );
	}

	function ready() {
		var go = root.querySelector( '[data-opl-approve]' );
		if ( ! go || root.hasAttribute( 'data-opl-busy' ) ) {
			return;
		}
		var bad = Object.keys( wrong ).some( function ( slot ) {
			return wrong[ slot ];
		} );
		go.disabled = bad || ! started || ! root.querySelector( '[data-opl-sure]' ).checked;
	}
	var started = false;

	/** Dưới 2 MB: hạ dần chất lượng như khi dựng các bộ đã duyệt. */
	function jpeg( el, steps ) {
		return new Promise( function ( done, fail ) {
			el.toBlob( function ( blob ) {
				if ( blob && blob.size < data.most ) {
					done( blob );
				} else if ( steps.length > 1 ) {
					jpeg( el, steps.slice( 1 ) ).then( done, fail );
				} else {
					fail( new Error( 'Ảnh quá nặng.' ) );
				}
			}, 'image/jpeg', steps[0] );
		} );
	}

	function send( action, fields, blob ) {
		var form = new FormData();
		form.append( 'action', 'opl_shopee_make_' + action );
		form.append( '_wpnonce', data.nonce );
		form.append( 'product', data.product );
		Object.keys( fields ).forEach( function ( key ) {
			form.append( key, fields[ key ] );
		} );
		if ( blob ) {
			form.append( 'file', blob, 'tam.jpg' );
		}
		return window.fetch( data.url, { method: 'POST', body: form, credentials: 'same-origin' } ).then( function ( answer ) {
			return answer.json().catch( function () {
				throw new Error( 'Website không trả lời đúng. Thử lại.' );
			} );
		} ).then( function ( answer ) {
			if ( ! answer.ok ) {
				throw new Error( answer.message );
			}
			return answer;
		} );
	}

	function approve() {
		var chain = Promise.resolve();
		root.setAttribute( 'data-opl-busy', '1' );
		root.querySelector( '[data-opl-approve]' ).disabled = true;
		[ 1, 2, 3, 4, 5, 6, 7 ].forEach( function ( slot ) {
			chain = chain.then( function () {
				said.textContent = 'Đang cất tấm ' + slot + ' trên 9…';
				return jpeg( render( slot ), [ 0.97, 0.95, 0.93, 0.91, 0.89, 0.85 ] );
			} ).then( function ( blob ) {
				return send( 'tile', { slot: slot }, blob );
			} ).catch( function ( e ) {
				throw new Error( e.message.indexOf( 'Tấm ' ) === 0 ? e.message : 'Tấm ' + slot + ': ' + e.message );
			} );
		} );
		chain.then( function () {
			said.textContent = 'Đang cất tấm 8 và 9…';
			return send( 'done', {} );
		} ).then( function ( answer ) {
			said.textContent = 'Xong. Đang mở Bộ ảnh đã duyệt…';
			window.location  = answer.url;
		} ).catch( function ( e ) {
			root.removeAttribute( 'data-opl-busy' );
			said.textContent = 'Chưa xong. ' + e.message + ' Bấm Duyệt lại để làm tiếp.';
			said.scrollIntoView( { block: 'center' } );
			ready();
		} );
	}

	function words() {
		all( '[data-opl-word]' ).forEach( function ( input ) {
			var key = input.getAttribute( 'data-opl-word' );
			if ( state.words[ key ] !== undefined && ( state.first[ key ] === undefined || state.first[ key ] === input.defaultValue ) ) {
				input.value = state.words[ key ];
			}
			state.words[ key ] = input.value;
			state.first[ key ] = input.defaultValue; // Khai báo lại cấu tạo thì chữ điền sẵn đổi theo, không giữ chữ cũ.
			input.addEventListener( 'input', function () {
				state.words[ key ] = input.value;
				keep();
				later( 'name' === key ? 1 : 4 );
			} );
		} );
	}

	function edges() {
		var sliders = all( '[data-opl-edge]' );
		if ( ! sliders.length || ! data.made[ data.ruled ] ) {
			return;
		}
		var found = data.made[ data.ruled ].stone;
		if ( ! found && data.stone ) {
			found = [ data.stone[0] * W, 0, data.stone[2] * W, 0 ];
		}
		if ( found && found[1] === 0 && data.stone ) {
			data.made[ data.ruled ].stone = data.stone.map( function ( part ) {
				return part * W;
			} );
		}
		if ( state.edged !== data.made[ data.ruled ].at ) { // Tấm có thước vừa vẽ lại: mép đá đã ở chỗ khác.
			state.edges = null;
			state.edged = data.made[ data.ruled ].at;
		}
		if ( ! state.edges ) {
			state.edges = found ? [ Math.round( found[0] ), Math.round( found[2] ) ] : null;
		}
		var wide = found ? found[2] - found[0] : 0;
		sliders.forEach( function ( slider, i ) {
			if ( found ) { // Chỉ cho kéo quanh mép đã đo, để nhích được từng điểm ảnh.
				slider.min  = Math.round( found[ i ? 2 : 0 ] - wide * 0.3 );
				slider.max  = Math.round( found[ i ? 2 : 0 ] + wide * 0.3 );
				slider.step = 1;
			}
			slider.value = state.edges ? state.edges[ i ] : ( i ? 1300 : 700 );
			slider.addEventListener( 'input', function () {
				state.edges = sliders.map( function ( one ) {
					return Number( one.value );
				} );
				keep();
				later( 4 );
			} );
		} );
	}

	/** Chọn và cắt ảnh người đeo. */
	function picker() {
		var list = root.querySelector( '[data-opl-worn]' );
		var zoom = root.querySelector( '[data-opl-zoom]' );
		var view = tile( 2 ).querySelector( 'canvas' );
		function pick( id ) {
			all( 'button', list ).forEach( function ( button ) {
				button.setAttribute( 'aria-pressed', String( Number( button.value ) === id ) );
			} );
			return load( file( 'photo', id ) ).then( function ( img ) {
				if ( state.worn === id ) {
					pics.worn = img;
					show( 2 );
				}
			}, function ( e ) {
				complain( 2, e.message, true );
			} );
		}
		data.photos.forEach( function ( photo ) {
			var button = document.createElement( 'button' );
			var img    = document.createElement( 'img' );
			button.type  = 'button';
			button.value = photo.id;
			button.title = photo.worn ? 'Có người đeo' : 'Ảnh #' + photo.id;
			img.src      = photo.url;
			img.alt      = button.title;
			img.loading  = 'lazy';
			button.appendChild( img );
			button.addEventListener( 'click', function () {
				state.worn = photo.id;
				state.zoom = 1;
				state.x    = 0.5;
				state.y    = 0.5;
				zoom.value = 1;
				keep();
				pick( photo.id );
			} );
			list.appendChild( button );
		} );
		zoom.value = state.zoom;
		zoom.addEventListener( 'input', function () {
			state.zoom = Number( zoom.value );
			keep();
			later( 2 );
		} );
		var held = null;
		view.classList.add( 'opl-make__drag' );
		view.addEventListener( 'pointerdown', function ( event ) {
			if ( pics.worn ) {
				held = { x: event.clientX, y: event.clientY, sx: state.x, sy: state.y };
				view.setPointerCapture( event.pointerId );
			}
		} );
		view.addEventListener( 'pointermove', function ( event ) {
			if ( ! held ) {
				return;
			}
			var q    = square();
			var unit = q.side / view.clientWidth;
			var left = pics.worn.naturalWidth - q.side;
			var over = pics.worn.naturalHeight - q.side;
			state.x  = left ? Math.min( 1, Math.max( 0, held.sx - ( event.clientX - held.x ) * unit / left ) ) : 0.5;
			state.y  = over ? Math.min( 1, Math.max( 0, held.sy - ( event.clientY - held.y ) * unit / over ) ) : 0.5;
			window.requestAnimationFrame( function () {
				show( 2 );
			} );
		} );
		[ 'pointerup', 'pointercancel' ].forEach( function ( name ) {
			view.addEventListener( name, function () {
				held = null;
				keep();
			} );
		} );
		if ( ! state.worn && data.photos.length && data.photos[0].worn ) {
			state.worn = data.photos[0].id;
		}
		return state.worn ? pick( state.worn ) : Promise.resolve();
	}

	function begin() {
		var jobs = data.fonts.map( function ( font ) {
			var face = new window.FontFace( font[0], 'url("' + font[1] + '")', { weight: font[2], style: font[3] } );
			document.fonts.add( face );
			return face.load();
		} );
		jobs.push( load( data.frame ).then( function ( img ) {
			frame = img;
		} ) );
		Object.keys( data.made ).forEach( function ( slot ) {
			jobs.push( load( file( 'made', slot ) ).then( function ( img ) {
				pics[ slot ] = img;
			} ) );
		} );
		if ( ! data.trial ) {
			[ 8, 9 ].forEach( function ( slot ) {
				jobs.push( load( file( 'donor', slot ) ).then( function ( img ) {
					pics[ slot ] = img;
				} ) );
			} );
		}
		words();
		edges();
		all( '[data-opl-like]' ).forEach( function ( img ) { // Ảnh mẫu chỉ tải khi mở ra xem.
			img.closest( 'details' ).addEventListener( 'toggle', function () {
				if ( ! img.src ) {
					img.src = file( 'like', img.getAttribute( 'data-opl-like' ) );
				}
			} );
		} );
		all( 'canvas' ).forEach( function ( view ) { // Bấm đúp để xem đủ cỡ.
			view.title = 'Bấm đúp để xem đủ cỡ';
			view.addEventListener( 'dblclick', function () {
				var slot = Number( view.parentNode.getAttribute( 'data-opl-tile' ) );
				var page = window.open( '' );
				try {
					jpeg( render( slot ), [ 0.97, 0.93, 0.89, 0.85 ] ).then( function ( blob ) {
						page.location = URL.createObjectURL( blob );
					} );
				} catch ( e ) {
					page.close();
				}
			} );
		} );
		var sure = root.querySelector( '[data-opl-sure]' );
		if ( sure ) {
			sure.addEventListener( 'change', ready );
			root.querySelector( '[data-opl-approve]' ).addEventListener( 'click', approve );
			complain( 2, 'Chưa chọn ảnh người đeo.', true );
		}
		return Promise.all( jobs ).then( function () {
			[ 1, 3, 4, 5, 6, 7, 8, 9 ].forEach( show );
			return data.trial ? null : picker();
		} ).then( function () {
			started = true;
			root.setAttribute( 'data-opl-drawn', '1' );
			ready();
		} ).catch( function ( e ) {
			said.textContent = e.message || 'Không mở được ảnh. Tải lại trang.';
		} );
	}
	begin();
}() );
