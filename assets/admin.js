/**
 * Opalina Shopee Sync – admin charts (no dependencies).
 *
 * <div class="opl-chart" data-chart='[{"label":"2026-01-01","orders":3,"value":1250000}]' data-unit="₫">
 * Single-series column chart: ≤24px columns, 4px rounded tops, 2px gaps,
 * hairline grid, per-column tooltip on hover/focus, plus a data table view.
 */
( function () {
	'use strict';

	var SVG_NS = 'http://www.w3.org/2000/svg';

	function el( name, attrs, parent ) {
		var node = document.createElementNS( SVG_NS, name );
		Object.keys( attrs || {} ).forEach( function ( key ) {
			node.setAttribute( key, attrs[ key ] );
		} );
		if ( parent ) {
			parent.appendChild( node );
		}
		return node;
	}

	function fmtFull( value ) {
		return Math.round( value ).toLocaleString( 'vi-VN' );
	}

	function fmtCompact( value ) {
		var abs = Math.abs( value );
		if ( abs >= 1e9 ) {
			return trim( value / 1e9 ) + ' tỷ';
		}
		if ( abs >= 1e6 ) {
			return trim( value / 1e6 ) + ' tr';
		}
		if ( abs >= 1e4 ) {
			return trim( value / 1e3 ) + 'N';
		}
		return fmtFull( value );
	}

	function trim( n ) {
		return ( Math.round( n * 10 ) / 10 ).toLocaleString( 'vi-VN' );
	}

	function niceMax( max ) {
		if ( max <= 0 ) {
			return 1;
		}
		var exp = Math.pow( 10, Math.floor( Math.log10( max ) ) );
		var steps = [ 1, 2, 2.5, 5, 10 ];
		for ( var i = 0; i < steps.length; i++ ) {
			if ( steps[ i ] * exp >= max ) {
				return steps[ i ] * exp;
			}
		}
		return 10 * exp;
	}

	/** "16/12/2026" for a day, anything else as it is. */
	function fullLabel( label ) {
		var p = String( label ).split( '-' );
		return p.length === 3 ? p[ 2 ] + '/' + p[ 1 ] + '/' + p[ 0 ] : String( label );
	}

	function dateLabel( iso ) {
		var p = String( iso ).split( '-' );
		return p.length === 3 ? p[ 2 ] + '/' + p[ 1 ] : String( iso );
	}

	function render( box, data, unit ) {
		var title = box.getAttribute( 'data-title' ) || 'Doanh số theo ngày';
		while ( box.firstChild ) {
			box.removeChild( box.firstChild );
		}
		var width = Math.max( 280, box.clientWidth );
		var height = 240;
		var pad = { top: 12, right: 8, bottom: 26, left: 56 };
		var plotW = width - pad.left - pad.right;
		var plotH = height - pad.top - pad.bottom;
		var max = niceMax( data.reduce( function ( m, d ) {
			return Math.max( m, Number( d.value ) || 0 );
		}, 0 ) );

		var svg = el( 'svg', {
			width: width,
			height: height,
			viewBox: '0 0 ' + width + ' ' + height,
			role: 'img',
			'aria-label': title + ', ' + data.length + ' cột',
			class: 'opl-chart__svg',
		}, box );

		// Gridlines + y ticks (4 steps, clean numbers).
		for ( var t = 0; t <= 4; t++ ) {
			var v = ( max / 4 ) * t;
			var y = pad.top + plotH - ( v / max ) * plotH;
			el( 'line', { x1: pad.left, x2: width - pad.right, y1: y, y2: y, class: t === 0 ? 'opl-chart__base' : 'opl-chart__grid' }, svg );
			var tick = el( 'text', { x: pad.left - 8, y: y + 4, 'text-anchor': 'end', class: 'opl-chart__tick' }, svg );
			tick.textContent = fmtCompact( v );
		}

		var slot = plotW / Math.max( 1, data.length );
		var barW = Math.max( 1, Math.min( 24, slot - 2 ) );
		var radius = Math.min( 4, barW / 2 );
		var labelEvery = Math.max( 1, Math.ceil( data.length / Math.floor( plotW / 48 ) ) );

		var tip = document.createElement( 'div' );
		tip.className = 'opl-chart__tip';
		tip.setAttribute( 'role', 'status' );
		tip.hidden = true;
		box.appendChild( tip );

		data.forEach( function ( d, i ) {
			var value = Number( d.value ) || 0;
			var x = pad.left + i * slot + ( slot - barW ) / 2;
			var h = ( value / max ) * plotH;
			var base = pad.top + plotH;

			var g = el( 'g', { class: 'opl-chart__col', tabindex: 0, 'aria-label': d.label + ': ' + fmtFull( value ) + ' ' + unit + ', ' + d.orders + ' đơn' }, svg );
			// Hit target: the whole slot, taller than the mark.
			el( 'rect', { x: pad.left + i * slot, y: pad.top, width: slot, height: plotH, class: 'opl-chart__hit' }, g );
			if ( h > 0 ) {
				var r = Math.min( radius, h );
				// Rounded data-end (top), square at the baseline.
				var path = 'M' + x + ',' + base +
					'V' + ( base - h + r ) +
					'Q' + x + ',' + ( base - h ) + ' ' + ( x + r ) + ',' + ( base - h ) +
					'H' + ( x + barW - r ) +
					'Q' + ( x + barW ) + ',' + ( base - h ) + ' ' + ( x + barW ) + ',' + ( base - h + r ) +
					'V' + base + 'Z';
				el( 'path', { d: path, class: 'opl-chart__bar' + ( d.soft ? ' is-soft' : '' ) }, g );
			}

			if ( i % labelEvery === 0 ) {
				var lab = el( 'text', { x: x + barW / 2, y: height - 8, 'text-anchor': 'middle', class: 'opl-chart__tick' }, svg );
				lab.textContent = dateLabel( d.label );
			}

			function show() {
				while ( tip.firstChild ) {
					tip.removeChild( tip.firstChild );
				}
				var strong = document.createElement( 'strong' );
				strong.textContent = fmtFull( value ) + ' ' + unit;
				var line = document.createElement( 'div' );
				line.textContent = d.orders + ' đơn · ' + fullLabel( d.label );
				tip.appendChild( strong );
				tip.appendChild( line );
				tip.hidden = false;
				var left = Math.min( Math.max( 0, x + barW / 2 - 70 ), width - 150 );
				tip.style.left = left + 'px';
				tip.style.top = Math.max( 0, base - h - 52 ) + 'px';
				g.classList.add( 'is-active' );
			}
			function hide() {
				tip.hidden = true;
				g.classList.remove( 'is-active' );
			}
			g.addEventListener( 'pointerenter', show );
			g.addEventListener( 'pointerleave', hide );
			g.addEventListener( 'focus', show );
			g.addEventListener( 'blur', hide );
		} );

		// Table view: every value reachable without hovering.
		var details = document.createElement( 'details' );
		details.className = 'opl-chart__table';
		var summary = document.createElement( 'summary' );
		summary.textContent = 'Xem bảng số liệu';
		details.appendChild( summary );
		var table = document.createElement( 'table' );
		table.className = 'widefat striped';
		var head = table.createTHead().insertRow();
		[ box.getAttribute( 'data-first' ) || 'Ngày', 'Số đơn', ( box.getAttribute( 'data-value' ) || 'Doanh số' ) + ' (' + unit + ')' ].forEach( function ( text, idx ) {
			var th = document.createElement( 'th' );
			th.textContent = text;
			if ( idx > 0 ) {
				th.className = 'num';
			}
			head.appendChild( th );
		} );
		var body = table.createTBody();
		data.forEach( function ( d ) {
			var row = body.insertRow();
			[ d.label, String( d.orders ), fmtFull( Number( d.value ) || 0 ) ].forEach( function ( text, idx ) {
				var cell = row.insertCell();
				cell.textContent = text;
				if ( idx > 0 ) {
					cell.className = 'num';
				}
			} );
		} );
		details.appendChild( table );
		box.appendChild( details );
	}

	function init() {
		fontSize();
		copyButtons();
		listFilter();
		adsAnalyze();
		autoRefresh();
		counters();
		pictures();
		submitOnChange();
		syncBar();
		aiTest();
		costShares();
		var boxes = document.querySelectorAll( '.opl-chart[data-chart]' );
		Array.prototype.forEach.call( boxes, function ( box ) {
			var data;
			try {
				data = JSON.parse( box.getAttribute( 'data-chart' ) || '[]' );
			} catch ( e ) {
				return;
			}
			if ( ! Array.isArray( data ) || ! data.length ) {
				box.textContent = 'Chưa có dữ liệu.';
				return;
			}
			var unit = box.getAttribute( 'data-unit' ) || '';
			var open = false;
			var draw = function () {
				var current = box.querySelector( '.opl-chart__table' );
				open = !! ( current && current.open );
				render( box, data, unit );
				if ( open ) {
					box.querySelector( '.opl-chart__table' ).open = true;
				}
			};
			draw();
			var timer;
			window.addEventListener( 'resize', function () {
				clearTimeout( timer );
				timer = setTimeout( draw, 150 );
			} );
		} );
	}

	/** Trang có việc đang chạy nền thì tự tải lại, trừ khi đang mở ở tab khác. */
	function autoRefresh() {
		var box = document.querySelector( '[data-opl-refresh]' );
		if ( ! box ) {
			return;
		}
		var leaving = 0;
		window.addEventListener( 'beforeunload', function () {
			leaving = Date.now();
		} );
		setInterval( function () {
			var typing = document.activeElement && /^(INPUT|SELECT|TEXTAREA)$/.test( document.activeElement.tagName ); // Đang gõ ô tìm thì không tải lại, kẻo mất chữ.
			var busy   = Date.now() - leaving < 60000 || document.querySelector( '[data-opl-busy]' ); // Trang khác đang mở dở, hoặc đang tải ảnh lên.
			if ( ! document.hidden && ! typing && ! busy ) {
				window.location.reload();
			}
		}, 1000 * Math.max( 5, parseInt( box.getAttribute( 'data-opl-refresh' ), 10 ) || 10 ) );
	}

	/** "Cập nhật ngay" có thể mất tới vài chục giây: nói là đang chạy, không cho bấm hai lần. */
	function syncBar() {
		Array.prototype.forEach.call( document.querySelectorAll( '.opl-syncbar__go' ), function ( form ) {
			form.addEventListener( 'submit', function ( event ) {
				var button = form.querySelector( '[type="submit"]' );
				if ( form.getAttribute( 'data-busy' ) ) {
					event.preventDefault();
					return;
				}
				form.setAttribute( 'data-busy', '1' );
				if ( button ) {
					button.value = 'Đang cập nhật…';
					button.setAttribute( 'aria-disabled', 'true' );
				}
			} );
		} );
	}

	/** Ô chọn có tác dụng ngay, không phải bấm thêm nút. */
	function submitOnChange() {
		Array.prototype.forEach.call( document.querySelectorAll( '[data-opl-submit]' ), function ( field ) {
			field.addEventListener( 'change', function () {
				// Đổi số dòng thì về trang đầu: trang đang xem có thể không còn.
				Array.prototype.forEach.call( field.form.querySelectorAll( '[name="paged"]' ), function ( input ) {
					input.disabled = true;
				} );
				field.form.submit();
			} );
		} );
	}

	/** Trang Cấu hình AI: mỗi phần một nút Test. Gửi các giá trị đang điền, không lưu và không tải lại trang. */
	function aiTest() {
		var card = document.getElementById( 'opl-ai-tests' );
		if ( ! card || ! window.fetch || ! window.ajaxurl ) {
			return;
		}
		var form = card.closest( 'form' );
		var running = {};

		function part( name ) {
			return card.querySelector( '[data-opl-ai-part="' + name + '"]' );
		}

		function show( name, rows, when, picture ) {
			var box = part( name ).querySelector( '.opl-ai-result' );
			box.textContent = '';
			if ( when ) {
				var time = document.createElement( 'div' );
				time.className = 'opl-ai-result__when';
				time.textContent = 'Lần test gần nhất: ' + when;
				box.appendChild( time );
			}
			rows.forEach( function ( row ) {
				var line = document.createElement( 'div' );
				var label = document.createElement( 'strong' );
				line.className = 'opl-ai-result__row is-' + row.tone;
				label.textContent = row.label;
				line.appendChild( label );
				line.appendChild( document.createTextNode( row.text ) );
				box.appendChild( line );
			} );
			if ( picture ) {
				var img = document.createElement( 'img' );
				img.className = 'opl-ai-result__picture';
				img.alt = 'Ảnh model vừa vẽ thử';
				img.src = 'data:image/jpeg;base64,' + picture;
				box.appendChild( img );
			}
			box.hidden = false;
		}

		function fill( field, names ) {
			var list = field && document.getElementById( field.getAttribute( 'list' ) );
			if ( ! list || ! names || ! names.length ) {
				return;
			}
			list.textContent = '';
			names.forEach( function ( name ) {
				var option = document.createElement( 'option' );
				option.value = name;
				list.appendChild( option );
			} );
		}

		function ask( name, look ) {
			var data = new FormData( form );
			data.set( 'action', 'opl_shopee_ai_test' );
			data.set( 'part', name );
			if ( look ) {
				data.set( 'look', '1' );
			}
			return fetch( window.ajaxurl, { method: 'POST', body: data, credentials: 'same-origin' } ).then( function ( response ) {
				return response.json().catch( function () {
					throw new Error( 'Máy chủ website trả lời không đọc được (HTTP ' + response.status + '). Tải lại trang rồi thử lại; nếu vẫn lỗi, chọn mức suy luận thấp hơn.' );
				} );
			} );
		}

		/** Vẽ ảnh chạy ở nền: hỏi lại mỗi 5 giây. Mất mạng một lần thì hỏi tiếp. */
		function follow( name, result, missed ) {
			if ( ! result.pending ) {
				return result;
			}
			return new Promise( function ( done ) {
				setTimeout( done, 5000 );
			} ).then( function () {
				return ask( name, true ).then( function ( next ) {
					return follow( name, next, 0 );
				}, function ( error ) {
					if ( missed >= 5 ) {
						throw error;
					}
					return follow( name, result, missed + 1 );
				} );
			} );
		}

		function run( name, look ) {
			if ( running[ name ] ) {
				return running[ name ];
			}
			var button = part( name ).querySelector( '[data-opl-ai-run]' );
			var started = Date.now();
			function wait() {
				show( name, [ { label: 'Đang test', text: Math.round( ( Date.now() - started ) / 1000 ) + ' giây…' + ( 'image' === name ? ' Vẽ ở nền, có thể đóng trang rồi quay lại xem.' : '' ), tone: 'wait' } ] );
			}
			button.disabled = true;
			wait();
			var timer = setInterval( wait, 1000 );
			running[ name ] = ask( name, look ).then( function ( result ) {
				return follow( name, result, 0 );
			} ).catch( function ( error ) {
				return { rows: [ { label: 'Chưa được', text: error.message, tone: 'bad' } ] };
			} ).then( function ( result ) {
				clearInterval( timer );
				button.disabled = false;
				running[ name ] = null;
				fill( form.elements.ai_model, result.models );
				fill( form.elements.ai_image_model, result.images );
				show( name, result.rows, result.when, result.picture );
			} );
			return running[ name ];
		}

		card.addEventListener( 'click', function ( event ) {
			var one = event.target.closest( '[data-opl-ai-run]' );
			var group = event.target.closest( '[data-opl-ai-group]' );
			if ( one ) {
				run( one.closest( '[data-opl-ai-part]' ).getAttribute( 'data-opl-ai-part' ) );
			} else if ( group ) {
				group.disabled = true;
				Promise.all( group.getAttribute( 'data-opl-ai-group' ).split( ',' ).map( function ( name ) {
					return run( name );
				} ) ).then( function () {
					group.disabled = false;
				} );
			}
		} );
		Array.prototype.forEach.call( form.querySelectorAll( '[data-opl-ai-go]' ), function ( button ) {
			button.addEventListener( 'click', function () {
				var name = button.getAttribute( 'data-opl-ai-go' );
				run( name );
				part( name ).scrollIntoView( { behavior: 'smooth', block: 'center' } );
			} );
		} );
		Array.prototype.forEach.call( card.querySelectorAll( '[data-opl-ai-pending]' ), function ( box ) {
			run( box.getAttribute( 'data-opl-ai-part' ), true );
		} );
	}

	/** Ô giá vốn: gõ số tiền thì thấy ngay bằng bao nhiêu phần trăm giá bán. */
	function costShares() {
		Array.prototype.forEach.call( document.querySelectorAll( '[data-opl-cost]' ), function ( field ) {
			var price = parseFloat( field.getAttribute( 'data-opl-cost' ) ) || 0;
			var note = document.createElement( 'span' );
			note.className = 'opl-cost__share';
			field.parentNode.appendChild( note );
			function show() {
				var text = field.value.replace( /[\s₫]/g, '' );
				var amount = /%$/.test( text ) ? 0 : parseInt( text.replace( /\D/g, '' ), 10 ) * ( /k$/i.test( text ) ? 1000 : 1 );
				var share = price > 0 && amount > 100 ? Math.round( amount * 100 / price ) : 0;
				note.textContent = share ? ' · vốn ' + share + '%' : '';
				note.classList.toggle( 'opl-bad', share >= 100 );
			}
			field.addEventListener( 'input', show );
			show();
		} );
	}

	/** Bộ ảnh dùng chung của hai sàn: đổi thứ tự bằng mũi tên hoặc gõ số, và nói ảnh nào là bìa. */
	function pictures() {
		Array.prototype.forEach.call( document.querySelectorAll( '[data-opl-pics]' ), function ( list ) {
			var max = parseInt( list.getAttribute( 'data-opl-pics' ), 10 ) || 9;
			var show = function () {
				var used = 0;
				Array.prototype.forEach.call( list.children, function ( card, at ) {
					var on = card.querySelector( '[type="checkbox"]' ).checked;
					card.querySelector( '[type="number"]' ).value = at + 1;
					card.classList.toggle( 'is-off', ! on );
					used += on ? 1 : 0;
					card.querySelector( '.opl-pic__role' ).textContent = ! on ? 'Không dùng' : 1 === used ? 'Ảnh bìa' : used > max ? ( card.hasAttribute( 'data-opl-extra' ) ? 'Không đủ chỗ' : 'Chỉ lên website' ) : 'Ảnh ' + used;
				} );
			};
			list.addEventListener( 'click', function ( event ) {
				var button = event.target.closest( '[data-opl-move]' );
				if ( ! button ) {
					return;
				}
				var card = button.closest( 'li' );
				if ( '1' === button.getAttribute( 'data-opl-move' ) ) {
					if ( card.nextElementSibling ) {
						list.insertBefore( card.nextElementSibling, card );
					}
				} else if ( card.previousElementSibling ) {
					list.insertBefore( card, card.previousElementSibling );
				}
				show();
				button.focus();
			} );
			list.addEventListener( 'change', function ( event ) {
				if ( 'number' === event.target.type ) {
					var card = event.target.closest( 'li' );
					var place = Math.max( 1, parseInt( event.target.value, 10 ) || 1 );
					list.removeChild( card );
					list.insertBefore( card, list.children[ place - 1 ] || null );
				}
				show();
			} );
		} );
	}

	/** Đếm ký tự dưới ô nhập có giới hạn. */
	function counters() {
		Array.prototype.forEach.call( document.querySelectorAll( '[data-opl-count]' ), function ( field ) {
			var max = parseInt( field.getAttribute( 'data-opl-count' ), 10 );
			var note = document.createElement( 'div' );
			note.className = 'opl-count';
			field.parentNode.insertBefore( note, field.nextSibling );
			var show = function () {
				var length = Array.from( field.value ).length;
				note.textContent = length + ' / ' + max + ' ký tự';
				note.classList.toggle( 'opl-bad', length > max );
			};
			field.addEventListener( 'input', show );
			show();
		} );
	}

	/**
	 * "Phân tích ngay" chạy nền: bấm thì trang tự chờ, hỏi máy chủ mỗi 10 giây, có kết quả mới thì tự thay phần
	 * Đề xuất bằng bản mới, không phải tải lại cả trang.
	 */
	function adsAnalyze() {
		var view = document.querySelector( '.opl-advice-view[data-opl-ads]' );
		var bar = view && view.querySelector( '.opl-ai-bar' );
		if ( ! bar || ! window.fetch || ! window.ajaxurl || ! window.DOMParser ) {
			return;
		}
		var form = bar.querySelector( '.opl-ai-bar__go' );
		var wait = bar.querySelector( '.opl-ai-bar__wait' );
		var idle = bar.querySelector( '.opl-ai-bar__idle' );
		var clock = bar.querySelector( '.opl-ai-bar__clock' );
		var step = bar.querySelector( '.opl-ai-bar__step' );
		var error = bar.querySelector( '.opl-ai-bar__error' );
		var report = view.getAttribute( 'data-report' );
		var started = Date.now() - 1000 * ( parseInt( bar.getAttribute( 'data-elapsed' ), 10 ) || 0 );
		var ticker = null;
		var poller = null;

		function tick() {
			var seconds = Math.max( 0, Math.round( ( Date.now() - started ) / 1000 ) );
			clock.textContent = Math.floor( seconds / 60 ) + ':' + ( '0' + ( seconds % 60 ) ).slice( -2 );
		}
		function waiting( on ) {
			if ( ! wait || ! idle ) {
				return;
			}
			wait.hidden = ! on;
			idle.hidden = on;
			clearInterval( ticker );
			clearInterval( poller );
			if ( on ) {
				tick();
				ticker = setInterval( tick, 1000 );
				poller = setInterval( check, 10000 );
			}
		}
		function fail( text ) {
			waiting( false );
			error.textContent = text;
			error.hidden = false;
		}
		function json( response ) {
			return response.json().catch( function () {
				throw new Error( 'Máy chủ website trả lời không đọc được (HTTP ' + response.status + '). Tải lại trang rồi thử lại.' );
			} );
		}
		/** Lấy lại trang này và thay phần Đề xuất, giữ nguyên chỗ đang cuộn. */
		function refresh() {
			return fetch( window.location.href, { credentials: 'same-origin' } ).then( function ( response ) {
				return response.text();
			} ).then( function ( html ) {
				var fresh = new DOMParser().parseFromString( html, 'text/html' ).querySelector( '.opl-advice-view' );
				if ( ! fresh ) {
					throw new Error( 'Không đọc được trang mới.' );
				}
				view.replaceWith( document.importNode( fresh, true ) );
				adsAnalyze();
			} );
		}
		function check() {
			if ( document.hidden ) {
				return;
			}
			var url = window.ajaxurl + '?action=opl_shopee_ads_status&_wpnonce=' + encodeURIComponent( view.getAttribute( 'data-opl-ads' ) );
			fetch( url, { credentials: 'same-origin' } ).then( json ).then( function ( state ) {
				if ( ! state.ok ) {
					throw new Error( state.message || 'Không hỏi được trạng thái.' );
				}
				if ( String( state.report ) !== report ) {
					waiting( false );
					return refresh();
				}
				if ( step && state.step ) {
					step.textContent = state.step + '.';
				}
				if ( ! state.busy ) {
					if ( state.error ) {
						fail( 'Lần phân tích gần nhất chưa xong: ' + state.error );
					} else {
						waiting( false );
					}
				}
			} ).catch( function ( problem ) {
				fail( problem.message );
			} );
		}
		if ( form ) {
			form.addEventListener( 'submit', function ( event ) {
				event.preventDefault();
				var data = new FormData( form );
				data.set( 'action', 'opl_shopee_ads_analyze' );
				error.hidden = true;
				started = Date.now();
				waiting( true );
				fetch( window.ajaxurl, { method: 'POST', body: data, credentials: 'same-origin' } ).then( json ).then( function ( state ) {
					if ( ! state.ok ) {
						fail( state.message );
					}
				} ).catch( function ( problem ) {
					fail( problem.message );
				} );
			} );
		}
		if ( '1' === bar.getAttribute( 'data-busy' ) ) {
			waiting( true );
		}
	}

	/** Ô lọc: chỉ hiện các dòng có đủ chữ đang gõ, không phân biệt dấu. */
	function listFilter() {
		function plain( text ) {
			return text.toLowerCase().normalize( 'NFD' ).replace( /[\u0300-\u036f]/g, '' ).replace( /đ/g, 'd' );
		}
		document.addEventListener( 'input', function ( event ) {
			var selector = event.target.getAttribute && event.target.getAttribute( 'data-opl-filter' );
			var list = selector && document.querySelector( selector );
			if ( ! list ) {
				return;
			}
			var words = plain( event.target.value ).split( /\s+/ ).filter( Boolean );
			Array.prototype.forEach.call( list.children, function ( row ) {
				var text = plain( row.textContent );
				row.hidden = ! words.every( function ( word ) {
					return text.indexOf( word ) !== -1;
				} ) && ! row.querySelector( 'input:checked' );
			} );
		} );
	}

	/** Nút "Chép": chép chữ trong một ô vào bộ nhớ tạm. */
	function copyButtons() {
		document.addEventListener( 'click', function ( event ) {
			var button = event.target.closest( '[data-opl-copy]' );
			if ( ! button ) {
				return;
			}
			var field = document.getElementById( button.getAttribute( 'data-opl-copy' ) );
			var done = button.parentNode.querySelector( '[data-opl-copied]' );
			if ( ! field ) {
				return;
			}
			function shown() {
				if ( done ) {
					done.hidden = false;
					setTimeout( function () {
						done.hidden = true;
					}, 3000 );
				}
			}
			if ( navigator.clipboard && window.isSecureContext ) {
				navigator.clipboard.writeText( field.value ).then( shown );
				return;
			}
			field.focus();
			field.select();
			try {
				document.execCommand( 'copy' );
				shown();
			} catch ( e ) {}
		} );
	}

	/** Nút A−/A+: cỡ chữ của các trang plugin, nhớ trong trình duyệt này. */
	function fontSize() {
		var box = document.querySelector( '[data-opl-font]' );
		var wrap = document.querySelector( '.opl-shopee' );
		if ( ! box || ! wrap ) {
			return;
		}
		var sizes = box.getAttribute( 'data-opl-font' ).split( ',' ).map( Number );
		var base = parseInt( box.getAttribute( 'data-opl-font-default' ), 10 );
		function current() {
			var size = parseInt( getComputedStyle( wrap ).getPropertyValue( '--opl-fs' ), 10 );
			return sizes.indexOf( size ) >= 0 ? size : base;
		}
		function apply( size ) {
			wrap.style.setProperty( '--opl-fs', size + 'px' );
			try {
				if ( size === base ) {
					localStorage.removeItem( 'oplShopeeFont' );
				} else {
					localStorage.setItem( 'oplShopeeFont', String( size ) );
				}
			} catch ( e ) {}
			box.querySelector( '[data-opl-font-step="-1"]' ).disabled = size <= sizes[ 0 ];
			box.querySelector( '[data-opl-font-step="1"]' ).disabled = size >= sizes[ sizes.length - 1 ];
		}
		box.addEventListener( 'click', function ( event ) {
			var button = event.target.closest( '[data-opl-font-step]' );
			if ( ! button ) {
				return;
			}
			var step = parseInt( button.getAttribute( 'data-opl-font-step' ), 10 );
			var at = sizes.indexOf( current() );
			apply( 0 === step ? base : sizes[ Math.min( sizes.length - 1, Math.max( 0, ( at < 0 ? sizes.indexOf( base ) : at ) + step ) ) ] );
		} );
		box.hidden = false;
		apply( current() );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
}() );
