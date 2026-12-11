( function () {
	var conversions = ( typeof vinhxdGA4Conversions !== 'undefined' ) ? vinhxdGA4Conversions : [];
	var internal    = ( typeof vinhxdGA4Internal !== 'undefined' ) ? vinhxdGA4Internal : null;

	function ls( k, v ) { try { if ( v === undefined ) return localStorage.getItem( k ); localStorage.setItem( k, v ); } catch ( e ) { return null; } }
	function ss( k, v ) { try { if ( v === undefined ) return sessionStorage.getItem( k ); sessionStorage.setItem( k, v ); } catch ( e ) { return null; } }

	// ============================================================
	// 0. Device ID bền qua các lần ghé thăm (localStorage + cookie),
	//    dùng để phát hiện 1 thiết bị đổi nhiều IP (VPN/4G quay số...)
	// ============================================================
	var DEVICE_KEY = 'vinhxd_device_id';
	function getDeviceId() {
		try {
			var id = localStorage.getItem( DEVICE_KEY );
			if ( ! id ) {
				var m = document.cookie.match( '(^|;)\\s*' + DEVICE_KEY + '\\s*=\\s*([^;]+)' );
				id = m ? m.pop() : '';
			}
			if ( ! id ) {
				id = 'dev_' + Math.random().toString( 36 ).substr( 2, 9 ) + '_' + Date.now();
			}
			localStorage.setItem( DEVICE_KEY, id );
			document.cookie = DEVICE_KEY + '=' + id + ';path=/;max-age=31536000;SameSite=Lax';
			return id;
		} catch ( e ) {
			return '';
		}
	}
	var deviceId = getDeviceId();

	// ============================================================
	// 0b. Tín hiệu chống gian lận thu thập ở trình duyệt
	// ============================================================
	var pageLoadTime = Date.now();
	var hadInteraction = false;
	[ 'scroll', 'mousemove', 'touchstart', 'keydown' ].forEach( function ( evt ) {
		window.addEventListener( evt, function () { hadInteraction = true; }, { once: true, passive: true } );
	} );
	function isWebdriver() { return !! ( navigator.webdriver === true ); }

	// ============================================================
	// 0c. HÀNH TRÌNH KHÁCH (v1.16) - lưu ở trình duyệt khách, chỉ gửi kèm khi có chuyển đổi
	//     - Nguồn cuối của phiên (lúc liên hệ) và nguồn đầu tiên (lần đầu biết tới web)
	//     - Lần ghé thứ mấy, ngày ghé đầu tiên (=> số giờ cân nhắc), số trang đã xem trong phiên
	// ============================================================
	var J = ( function () {
		var q = null;
		try { q = new URLSearchParams( location.search ); } catch ( e ) {}
		function g( k ) { return q ? ( q.get( k ) || '' ) : ''; }

		var refHost = '';
		try { refHost = document.referrer ? new URL( document.referrer ).hostname.toLowerCase() : ''; } catch ( e ) {}
		var selfHost = ( ( internal && internal.host ) || location.hostname ).replace( /^www\./, '' );
		var external = refHost && refHost.replace( /^www\./, '' ) !== selfHost;

		var us = g( 'utm_source' ).toLowerCase(), um = g( 'utm_medium' ).toLowerCase();
		var click = g( 'gclid' ) || ( g( 'gbraid' ) ? 'gbraid:' + g( 'gbraid' ) : '' ) || ( g( 'wbraid' ) ? 'wbraid:' + g( 'wbraid' ) : '' );
		var kw = g( 'keyword' ) || g( 'utm_term' );
		var hasCampaign = !! ( click || g( 'keyword' ) || g( 'fbclid' ) || us );

		function classify() {
			if ( click || g( 'keyword' ) || ( us === 'google' && /cpc|ppc|paid|ads/.test( um ) ) ) return 'Google Ads';
			if ( g( 'fbclid' ) || /^(facebook|fb|instagram|ig|meta)$/.test( us ) || /(^|\.)(facebook|instagram|fb)\.(com|me)$|^fb\.watch$|^l\.facebook\.com$/.test( refHost ) ) return 'Facebook';
			if ( /zalo/.test( us ) || /zalo/.test( refHost ) ) return 'Zalo';
			if ( /tiktok/.test( us ) || /tiktok/.test( refHost ) ) return 'TikTok';
			if ( us ) return 'Tự nhiên/Khác';
			if ( /(^|\.)google\./.test( refHost ) ) return 'Google (tự nhiên)';
			return 'Tự nhiên/Khác';
		}

		var now = Date.now();
		var src = ( hasCampaign || external ) ? classify() : '';

		// Nguồn cuối của phiên: chỉ đổi khi khách đến từ quảng cáo / trang ngoài (điều hướng nội bộ giữ nguyên)
		if ( src ) ss( 'xdj_lt', JSON.stringify( { src: src, kw: kw, click: click, camp: g( 'utm_campaign' ) } ) );

		// Nguồn đầu tiên: ghi 1 lần duy nhất
		if ( ! ls( 'xdj_ft' ) ) {
			ls( 'xdj_ft', src ? src + '|' + ( kw || g( 'utm_campaign' ) || refHost || '' ) : 'Tự nhiên/Khác|(trực tiếp)' );
		}
		if ( ! ls( 'xdj_first' ) ) ls( 'xdj_first', String( now ) );

		// Phiên mới (tab mới / quay lại sau khi đóng trình duyệt) => tăng số lần ghé
		if ( ! ss( 'xdj_s' ) ) {
			ss( 'xdj_s', '1' );
			ls( 'xdj_visits', String( ( parseInt( ls( 'xdj_visits' ) || '0', 10 ) || 0 ) + 1 ) );
			ss( 'xdj_land', location.href.split( '#' )[ 0 ] );
			ss( 'xdj_pages', '0' );
		}
		ss( 'xdj_pages', String( ( parseInt( ss( 'xdj_pages' ) || '0', 10 ) || 0 ) + 1 ) );

		function fields() {
			var lt = {};
			try { lt = JSON.parse( ss( 'xdj_lt' ) || '{}' ) || {}; } catch ( e ) {}
			return {
				j_src: lt.src || '', j_kw: lt.kw || '', j_click: lt.click || '', j_camp: lt.camp || '',
				j_ft: ls( 'xdj_ft' ) || '', j_first: ls( 'xdj_first' ) || '',
				j_visit: ls( 'xdj_visits' ) || '', j_pages: ss( 'xdj_pages' ) || '', j_land: ss( 'xdj_land' ) || ''
			};
		}
		return { fields: fields, landedFromAds: src === 'Google Ads', click: click, search: g( 's' ) };
	} )();

	// ============================================================
	// 1. Bắn event lên GA4 (nếu gtag đã được nhúng qua code snippet)
	// ============================================================
	function fireGA4Event( rule ) {
		if ( typeof gtag !== 'function' ) return;
		gtag( 'event', rule.event_name, {
			event_category: 'vinhxd_conversion',
			event_label: rule.label,
		} );
	}

	// ============================================================
	// 2. Gửi dữ liệu về server (sendBeacon: vẫn gửi xong khi trang đang chuyển sang Zalo / app gọi điện)
	// ============================================================
	function send( data ) {
		if ( ! internal ) return;
		var fd = new FormData();
		Object.keys( data ).forEach( function ( k ) { fd.append( k, data[ k ] == null ? '' : data[ k ] ); } );
		try {
			if ( navigator.sendBeacon && navigator.sendBeacon( internal.ajax_url, fd ) ) return;
		} catch ( e ) {}
		try {
			fetch( internal.ajax_url, { method: 'POST', body: fd, credentials: 'same-origin', keepalive: true } );
		} catch ( e ) {}
	}

	function logInternal( type, destination, selector, extra ) {
		if ( ! internal ) return;
		var data = Object.assign( {
			action: 'log_contact_click',
			type: type,
			destination: destination || '',
			source_page: window.location.href,
			selector: selector || '',
			device_id: deviceId,
			webdriver: isWebdriver() ? '1' : '0',
			time_to_click: String( Date.now() - pageLoadTime ),
			had_interaction: hadInteraction ? '1' : '0'
		}, J.fields(), extra || {} );
		send( data );
	}

	/** Sự kiện hành vi (mở popup, bắt đầu điền form, dùng bảng tính, tìm kiếm...) - mỗi loại tính 1 lần / trang */
	var sentEvt = {};
	function evt( name, label ) {
		var key = name + '|' + ( label || '' );
		if ( ! internal || sentEvt[ key ] ) return;
		sentEvt[ key ] = 1;
		send( { action: 'xd_evt', e: name, l: label || '', wd: isWebdriver() ? '1' : '0' } );
	}

	// Khách vào từ quảng cáo Google: báo server (phòng khi trang được phục vụ từ cache, server không ghi được lượt vào)
	if ( internal && J.landedFromAds && ! ss( 'xdj_vb_' + J.click ) ) {
		ss( 'xdj_vb_' + J.click, '1' );
		setTimeout( function () { logInternal( 'visit', '', '' ); }, 1500 );
	}

	/** Tìm selector (trong danh sách quy định) khớp với phần tử được click */
	function matchInternalSelector( target ) {
		if ( ! internal || ! internal.rules ) return '';
		for ( var i = 0; i < internal.rules.length; i++ ) {
			var sel = internal.rules[ i ].selector;
			try {
				if ( target.closest && target.closest( sel ) ) return sel;
			} catch ( e ) { /* selector không hợp lệ thì bỏ qua */ }
		}
		return '';
	}

	// ============================================================
	// 3. Bắt sự kiện CLICK
	// ============================================================
	var lastQuoteClick = 0;
	var QUOTE_SEL = '[data-vxt-quote],.xd-baogia,[data-vxo-lead],a[href*="#vxo-"],.baogiaxd';
	var CALC_SEL  = '.vlb, [data-vxt], [data-vxo-calc], [data-vxo-hero]';
	var PHONE_RE  = /(\+?84|0)[\s.\-]?[35789](?:[\s.\-]?\d){8}/;
	function calcLabel( el ) { return ( el.classList.contains( 'vlb' ) || el.hasAttribute( 'data-vxo-calc' ) ) ? 'lan-banh' : 'trang-xe'; }
	document.addEventListener( 'click', function ( e ) {
		if ( ! e.target || ! e.target.closest ) return;

		// --- GA4 events theo quy định chuyển đổi ---
		conversions.forEach( function ( rule ) {
			if ( rule.trigger !== 'click' ) return;
			try {
				if ( e.target.closest( rule.selector ) ) fireGA4Event( rule );
			} catch ( err ) {}
		} );

		// --- VinhXD Ô tô (3.x + 4.0): nút mở popup báo giá / trả góp / lái thử ---
		if ( e.target.closest( QUOTE_SEL ) ) lastQuoteClick = Date.now();

		// --- VinhXD Ô tô: dùng bảng tính dự toán (chọn phiên bản, màu, nơi đăng ký, trả trước...) ---
		var calc = e.target.closest( CALC_SEL );
		if ( calc && e.target.closest( 'button,[role=radio],label' ) && ! e.target.closest( QUOTE_SEL + ',[data-vxt-close],[data-vxo-close],a' ) ) {
			evt( 'calc_use', calcLabel( calc ) );
		}

		// --- Vĩnh XD Chatbot: mở khung chat, bấm gợi ý / thẻ xe (= bắt đầu chat) ---
		if ( e.target.closest( '.vxcb-launch,.vxcb-teaser' ) ) {
			setTimeout( function () { if ( document.querySelector( '.vxcb-panel:not([hidden])' ) ) evt( 'form_open', 'chatbot' ); }, 80 );
		}
		if ( e.target.closest( '.vxcb-chip,.vxcb-card-btn' ) ) evt( 'form_start', 'chatbot' );

		// --- Log nội bộ ---
		if ( ! internal ) return;

		var a = e.target.closest( 'a' );
		var href = a ? ( a.getAttribute( 'href' ) || '' ) : '';
		var selector = matchInternalSelector( e.target );

		// Ưu tiên nhận diện theo loại link (gọi điện / Zalo), sau đó mới tới quy định chuyển đổi
		var type = '';
		if ( href.indexOf( 'tel:' ) === 0 ) type = 'call';
		else if ( href.indexOf( 'zalo.me' ) !== -1 || href.indexOf( 'zalo:' ) === 0 ) type = 'zalo';
		else if ( selector ) type = 'click';
		if ( ( type === 'call' || type === 'zalo' ) && ! selector && e.target.closest( '.vxcb' ) ) selector = 'Chatbot'; // nút gọi / Zalo trong khung chat

		if ( type ) logInternal( type, href, selector );
	}, true );

	document.addEventListener( 'change', function ( e ) {
		var calc = e.target && e.target.closest && e.target.closest( CALC_SEL );
		if ( calc && ! e.target.closest( 'form' ) ) evt( 'calc_use', calcLabel( calc ) );
	}, true );

	// ============================================================
	// 4. Bắt sự kiện SUBMIT (form) cho GA4 theo quy định
	// ============================================================
	document.addEventListener( 'submit', function ( e ) {
		// Vĩnh XD Chatbot: khách gửi tin nhắn / để lại SĐT
		var f = e.target;
		if ( f && f.classList && f.classList.contains( 'vxcb-input' ) ) {
			var txt = ( ( f.querySelector( 'textarea' ) || {} ).value || '' ).trim();
			if ( txt ) evt( 'form_start', 'chatbot' );
			if ( PHONE_RE.test( txt ) ) chatLeadEnrich();
		} else if ( f && f.classList && f.classList.contains( 'vxcb-lead' ) ) {
			chatLeadEnrich();
		}

		conversions.forEach( function ( rule ) {
			if ( rule.trigger !== 'submit' ) return;
			try {
				if ( e.target && e.target.matches && e.target.matches( rule.selector ) ) fireGA4Event( rule );
			} catch ( err ) {}
		} );
	}, true );

	// ============================================================
	// 5. PHỄU FORM: mở popup → bắt đầu điền → gửi thành công (đo tỷ lệ bỏ dở)
	// ============================================================
	var currentPopupKind = 'oto-popup';

	function formKind( form ) {
		if ( ! form || ! form.classList ) return '';
		if ( form.classList.contains( 'vxcb-input' ) || form.classList.contains( 'vxcb-lead' ) ) return ''; // chatbot đo riêng
		if ( form.classList.contains( 'vxt-lead-form' ) ) return form.closest( '.vxt-sheet' ) ? currentPopupKind : 'oto-inline';
		if ( form.hasAttribute( 'data-vxo-form' ) || form.classList.contains( 'vxo-form' ) ) return form.closest( '[data-vxo-modal]' ) ? currentPopupKind : 'oto-inline';
		if ( form.classList.contains( 'wpcf7-form' ) ) {
			var w = form.closest( '.wpcf7' ), m = w && w.id ? w.id.match( /f(\d+)/ ) : null;
			return 'cf7-' + ( m ? m[ 1 ] : '' );
		}
		if ( form.getAttribute( 'data-form_id' ) || /^fluentform_\d+/.test( form.id || '' ) ) {
			return 'fluent-' + ( form.getAttribute( 'data-form_id' ) || ( form.id.match( /\d+/ ) || [ '' ] )[ 0 ] );
		}
		if ( form.classList.contains( 'elementor-form' ) ) return 'elementor';
		return '';
	}

	document.addEventListener( 'focusin', function ( e ) {
		var form = e.target && e.target.form;
		if ( ! form || form.getAttribute( 'role' ) === 'search' || form.querySelector( 'input[name="s"]' ) ) return;
		var kind = formKind( form );
		if ( kind ) evt( 'form_start', kind );
	}, true );

	function watchOtoPopup() {
		if ( ! window.MutationObserver ) return;
		// 3.x: .vxt-lead · 4.0: [data-vxo-modal]
		[].forEach.call( document.querySelectorAll( '.vxt-lead,[data-vxo-modal]' ), function ( sheet ) {
			new MutationObserver( function () {
				if ( sheet.hasAttribute( 'hidden' ) ) return;
				currentPopupKind = Date.now() - lastQuoteClick < 1500 ? 'oto-popup' : 'oto-popup-auto';
				evt( 'form_open', currentPopupKind );
			} ).observe( sheet, { attributes: true, attributeFilter: [ 'hidden' ] } );
		} );
	}

	// VinhXD Ô tô 4.0: gửi form thành công (sự kiện "vxo:lead"; 4.0 đã tự bắn generate_lead lên GA4 / Ads)
	document.addEventListener( 'vxo:lead', function () {
		var inPopup = !! document.querySelector( '[data-vxo-modal]:not([hidden])' );
		evt( 'form_submit', inPopup ? currentPopupKind : 'oto-inline' );
		setTimeout( function () { logInternal( 'lead_enrich', '', '', { ref: 'xd_lead' } ); }, 1500 );
	} );

	// Vĩnh XD Chatbot: sau khi khách để SĐT, bổ sung mã thiết bị + hành trình cho lead chat (server khớp theo IP)
	var chatEnrichSent = false;
	function chatLeadEnrich() {
		if ( chatEnrichSent ) return;
		chatEnrichSent = true;
		setTimeout( function () { logInternal( 'lead_enrich', '', '', { ref: 'vxcb' } ); }, 4000 );
	}

	// VinhXD Ô tô: gửi form thành công (sự kiện "xd_lead" do plugin Ô tô phát ra)
	document.addEventListener( 'xd_lead', function ( e ) {
		var d = ( e && e.detail ) || {};
		var loc = String( d.form_location || '' );
		var kind = loc.indexOf( 'popup_auto' ) === 0 ? 'oto-popup-auto' : ( loc === 'popup' ? 'oto-popup' : 'oto-inline' );
		evt( 'form_submit', kind );

		// Bổ sung mã thiết bị + hành trình cho dòng lead mà server đã ghi (khớp theo lead_id)
		if ( d.lead_id ) logInternal( 'lead_enrich', '', '', { lead_id: String( d.lead_id ) } );

		// GA4: sự kiện khuyến nghị generate_lead (tắt ở Cài đặt nếu đã chuyển dataLayer qua GTM để tránh đếm đôi)
		if ( internal && internal.ga4_lead && typeof gtag === 'function' ) {
			gtag( 'event', 'generate_lead', { lead_type: d.lead_type || '', form_location: loc, vehicle: d.xe || '' } );
		}
	} );

	// Contact Form 7
	document.addEventListener( 'wpcf7mailsent', function ( e ) {
		evt( 'form_submit', 'cf7-' + ( ( e.detail && e.detail.contactFormId ) || '' ) );
	} );

	// Fluent Forms / Elementor Pro Forms phát sự kiện qua jQuery
	function bindJq() {
		var $ = window.jQuery;
		if ( ! $ ) return;
		$( document ).on( 'fluentform_submission_success', function ( ev ) {
			var f = ev.target && ev.target.closest ? ev.target.closest( 'form' ) : null;
			evt( 'form_submit', f ? formKind( f ) || 'fluent-' : 'fluent-' );
		} );
		$( document ).on( 'submit_success', function () { evt( 'form_submit', 'elementor' ); } );
	}

	// ============================================================
	// 6. Từ khóa tìm kiếm trên web (kể cả tìm không ra kết quả)
	// ============================================================
	function trackSearch() {
		var term = ( J.search || '' ).trim();
		var b = document.body;
		if ( ! term || ! b || ! b.classList.contains( 'search' ) ) return;
		if ( ss( 'xdj_q_' + term ) ) return; // tải lại trang tìm kiếm không tính lại
		ss( 'xdj_q_' + term, '1' );
		evt( 'search', term );
		if ( b.classList.contains( 'search-no-results' ) ) evt( 'search_empty', term );
	}

	function onReady() { watchOtoPopup(); bindJq(); trackSearch(); }
	if ( document.readyState === 'loading' ) document.addEventListener( 'DOMContentLoaded', onReady ); else onReady();
} )();
