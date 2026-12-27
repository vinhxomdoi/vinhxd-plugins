<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/* ------------------------------------------------------------------
 * Cấu hình từng nút – option xd_cbtn
 * left/right/bottom/bottom_m chỉ dùng cho kiểu "Cổ điển" (từng nút đặt riêng).
 * bottom   = cách dưới trên desktop (px)
 * bottom_m = cách dưới trên mobile ≤768px (px), để trống = giống desktop
 * ---------------------------------------------------------------- */
function xd_cbtn_defaults() {
	return [
		'phone' => [ 'enable' => '1', 'color' => '#e31b23', 'left' => '0',  'right' => '',   'bottom' => '20',  'bottom_m' => '', 'text' => '' ],
		'zalo'  => [ 'enable' => '1', 'color' => '#0068ff', 'left' => '0',  'right' => '',   'bottom' => '95',  'bottom_m' => '', 'text' => 'Chat Zalo' ],
		'fb'    => [ 'enable' => '0', 'color' => '#0084ff', 'left' => '',   'right' => '18', 'bottom' => '50',  'bottom_m' => '', 'text' => 'Messenger' ],
		'quote' => [ 'enable' => '0', 'color' => '#f08c00', 'left' => '0',  'right' => '',   'bottom' => '170', 'bottom_m' => '', 'text' => 'Nhận báo giá', 'link' => '' ],
		'blink' => [ 'enable' => '0', 'color' => '#ff4b00', 'left' => '80', 'right' => '',   'bottom' => '25',  'bottom_m' => '', 'text' => 'Nhấn gọi - Ưu đãi thêm', 'highlight' => '50TR', 'phone' => '' ],
	];
}

function xd_cbtn_get( $key = null ) {
	static $all = null;
	if ( $all === null ) {
		$saved = get_option( 'xd_cbtn', [] );
		$all   = array_replace_recursive( xd_cbtn_defaults(), is_array( $saved ) ? $saved : [] );
	}
	return $key ? ( $all[ $key ] ?? [] ) : $all;
}

/* ------------------------------------------------------------------
 * Cấu hình chung – option xd_cbtn_ui
 * Mặc định "classic" để web đang chạy giữ nguyên bố cục sau khi cập nhật.
 * ---------------------------------------------------------------- */
function xd_cbtn_choices() {
	return [
		'layout' => [
			'classic' => [ 'Cổ điển', 'Từng nút đặt vị trí riêng, có số điện thoại' ],
			'circle'  => [ 'Tròn gọn', 'Cột icon tròn, rê chuột hiện chữ' ],
			'pill'    => [ 'Viên thuốc', 'Icon kèm chữ; điện thoại chỉ còn icon' ],
			'fab'     => [ 'Gom 1 nút', 'Bấm vào mới mở các kênh, gọn nhất' ],
			'side'    => [ 'Mép màn hình', 'Dính cạnh giữa màn hình, rê chuột mở chữ' ],
		],
		'mobile' => [ 'same' => 'Giống máy tính', 'bar' => 'Thanh đáy (Gọi · Zalo · Báo giá)', 'hide' => 'Ẩn trên điện thoại' ],
		'fx'     => [ 'ring' => 'Rung chuông + sóng', 'wave' => 'Sóng lan nhẹ', 'beat' => 'Nhịp tim', 'glow' => 'Sáng dần', 'shine' => 'Vệt sáng lướt', 'none' => 'Không hiệu ứng' ],
		'fx_on'  => [ 'all' => 'Mọi nút', 'first' => 'Chỉ nút đầu tiên' ],
		'size'   => [ 's' => 'Nhỏ', 'm' => 'Vừa', 'l' => 'Lớn' ],
		'tone'   => [ 'solid' => 'Nền màu', 'light' => 'Nền trắng, icon màu' ],
		'side'   => [ 'left' => 'Bên trái', 'right' => 'Bên phải' ],
	];
}

function xd_cbtn_ui() {
	static $ui = null;
	if ( $ui === null ) $ui = xd_cbtn_ui_sanitize( get_option( 'xd_cbtn_ui', [] ) );
	return $ui;
}

function xd_cbtn_ui_sanitize( $val ) {
	$val = is_array( $val ) ? $val : [];
	$def = [ 'layout' => 'classic', 'mobile' => 'same', 'fx' => 'ring', 'fx_on' => 'all', 'size' => 'm', 'tone' => 'solid', 'side' => 'left' ];
	$out = [];
	foreach ( xd_cbtn_choices() as $k => $list ) {
		$v         = is_string( $val[ $k ] ?? null ) ? $val[ $k ] : '';
		$out[ $k ] = isset( $list[ $v ] ) ? $v : $def[ $k ];
	}
	$num = function ( $k, $def ) use ( $val ) {
		$v = trim( (string) ( $val[ $k ] ?? '' ) );
		return $v === '' ? $def : (string) max( 0, min( 600, (int) $v ) );
	};
	$out['x']        = $num( 'x', '16' );
	$out['bottom']   = $num( 'bottom', '24' );
	$out['bottom_m'] = $num( 'bottom_m', '' );
	$out['bar_hide'] = empty( $val['bar_hide'] ) ? '0' : '1';
	return $out;
}

function xd_cbtn_sanitize( $val ) {
	$val   = is_array( $val ) ? $val : [];
	$num   = function ( $v ) { $v = trim( (string) $v ); return $v === '' ? '' : (string) intval( $v ); };
	$clean = [];
	foreach ( xd_cbtn_defaults() as $key => $def ) {
		$in = is_array( $val[ $key ] ?? null ) ? $val[ $key ] : [];
		$clean[ $key ] = [
			'enable'   => ! empty( $in['enable'] ) ? '1' : '0',
			'color'    => sanitize_hex_color( $in['color'] ?? '' ) ?: $def['color'],
			'left'     => $num( $in['left'] ?? '' ),
			'right'    => $num( $in['right'] ?? '' ),
			'bottom'   => $num( $in['bottom'] ?? '' ) === '' ? $def['bottom'] : $num( $in['bottom'] ),
			'bottom_m' => $num( $in['bottom_m'] ?? '' ),
			'text'     => sanitize_text_field( $in['text'] ?? $def['text'] ),
		];
		if ( $key === 'quote' ) $clean[ $key ]['link'] = esc_url_raw( trim( (string) ( $in['link'] ?? '' ) ) );
		if ( $key === 'blink' ) {
			$clean[ $key ]['highlight'] = sanitize_text_field( $in['highlight'] ?? $def['highlight'] );
			$clean[ $key ]['phone']     = sanitize_text_field( $in['phone'] ?? '' );
		}
	}
	return $clean;
}

add_action( 'admin_init', function () {
	register_setting( 'xd_cbtn_group', 'xd_cbtn', [ 'sanitize_callback' => 'xd_cbtn_sanitize' ] );
	register_setting( 'xd_cbtn_group', 'xd_cbtn_ui', [ 'sanitize_callback' => 'xd_cbtn_ui_sanitize' ] );
} );

/** Popup báo giá của VinhXD Ô tô: 'v4', 'v3' hoặc '' (không có). */
function xd_oto_popup() {
	if ( class_exists( '\VinhXD\Oto\Core\Assets' ) && method_exists( '\VinhXD\Oto\Core\Assets', 'need' ) ) return 'v4';
	return function_exists( 'vinhxd_tx_enqueue' ) ? 'v3' : '';
}

// Nút Báo giá không nhập link -> dùng popup của VinhXD Ô tô, cần nạp CSS/JS popup ở mọi trang.
add_action( 'wp_enqueue_scripts', function () {
	$q = xd_cbtn_get( 'quote' );
	if ( $q['enable'] !== '1' || $q['link'] !== '' ) return;
	$oto = xd_oto_popup();
	if ( $oto === 'v4' ) \VinhXD\Oto\Core\Assets::need();
	elseif ( $oto === 'v3' ) vinhxd_tx_enqueue();
}, 21 );

/* ------------------------------------------------------------------
 * Danh sách kênh
 * ---------------------------------------------------------------- */

/**
 * Kênh sẽ hiển thị: [ key => [ tag, attr, text, short, icon, color, label ] ].
 * $preview = true: trả về đủ kênh với dữ liệu mẫu cho khung xem trước ở trang cài đặt.
 */
function xd_cbtn_items( $preview = false ) {
	$all   = xd_cbtn_get();
	$items = [];
	$sdt   = xd_info( 'sdt' ) ?: ( $preview ? '0909 123 456' : '' );
	$zalo  = xd_zalo_url( xd_info( 'zalo' ) );
	$new   = ' target="_blank" rel="noopener nofollow"';

	if ( $sdt ) $items['phone'] = [ 'a', ' href="tel:' . esc_attr( xd_tel( $sdt ) ) . '"', $all['phone']['text'] ?: $sdt, 'Gọi', xd_icon( 'phone', 25 ), 'Gọi ' . $sdt ];

	$q   = $all['quote'];
	$oto = xd_oto_popup();
	if ( $q['link'] !== '' ) {
		$ext = strpos( $q['link'], 'http' ) === 0 && strpos( $q['link'], home_url() ) !== 0;
		$items['quote'] = [ 'a', ' href="' . esc_url( $q['link'] ) . '"' . ( $ext ? $new : '' ) ];
	} elseif ( $oto === 'v4' ) {
		$items['quote'] = [ 'button', ' type="button" data-vxo-lead="bao-gia"' ];
	} elseif ( $oto === 'v3' ) {
		$items['quote'] = [ 'button', ' type="button" data-vxt-quote="bao-gia"' ];
	} elseif ( $preview ) {
		$items['quote'] = [ 'a', '' ];
	}
	if ( isset( $items['quote'] ) ) array_push( $items['quote'], $q['text'] ?: 'Nhận báo giá', 'Báo giá', xd_icon( 'doc', 25 ), $q['text'] ?: 'Nhận báo giá' );

	if ( $zalo || $preview ) $items['zalo'] = [ 'a', ' href="' . esc_url( $zalo ) . '"' . $new, $all['zalo']['text'] ?: 'Chat Zalo', 'Zalo', '<span class="xd-zl"></span>', 'Chat Zalo' ];

	$fb   = (string) xd_info( 'facebook' );
	$user = filter_var( $fb, FILTER_VALIDATE_URL ) ? xd_fb_user( $fb ) : $fb;
	if ( $user || $preview ) $items['fb'] = [ 'a', ' href="' . esc_url( 'https://m.me/' . rawurlencode( $user ) ) . '"' . $new, $all['fb']['text'] ?: 'Messenger', 'Messenger', xd_icon( 'msg', 27 ), 'Chat Messenger' ];

	foreach ( $items as $k => $i ) {
		if ( ! $preview && $all[ $k ]['enable'] !== '1' ) { unset( $items[ $k ] ); continue; }
		$items[ $k ] = array_combine( [ 'tag', 'attr', 'text', 'short', 'icon', 'label' ], $i ) + [ 'color' => $all[ $k ]['color'] ];
	}
	return $items;
}

/** Tên trang / ID trong link Facebook (hỗ trợ profile.php?id=... và /people/Tên/ID). */
function xd_fb_user( $url ) {
	parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $q );
	if ( ! empty( $q['id'] ) && is_string( $q['id'] ) ) return $q['id'];
	return basename( rtrim( (string) wp_parse_url( $url, PHP_URL_PATH ), '/' ) );
}

/* ------------------------------------------------------------------
 * Hiển thị
 * ---------------------------------------------------------------- */

/** 1 nút trong cụm / thanh đáy. */
function xd_cta_item( $key, $i, $n, $fx, $short = false ) {
	$text = $short ? $i['short'] : $i['text'];
	return '<' . $i['tag'] . $i['attr'] . ' class="xd-cta-i xd-cta-i--' . $key . ( $fx ? ' xd-fx-' . $fx : '' ) . '" style="--xd-c:' . esc_attr( $i['color'] ) . ';--xd-d:' . ( $n * .35 ) . 's" aria-label="' . esc_attr( $i['label'] ) . '">'
		. '<span class="xd-cta-ic xd-ani">' . $i['icon'] . '</span><span class="xd-cta-tx">' . esc_html( $text ) . '</span></' . $i['tag'] . '>';
}

/** Hiệu ứng của nút thứ $n ('' = không có). */
function xd_cta_fx( $ui, $n ) {
	return $ui['fx'] === 'none' || ( $ui['fx_on'] === 'first' && $n > 0 ) ? '' : $ui['fx'];
}

/** Cụm nút: circle | pill | fab | side. */
function xd_cta_cluster( $items, $ui, $class = '' ) {
	if ( ! $items ) return '';
	$fab  = $ui['layout'] === 'fab';
	$list = '';
	$n    = 0;
	foreach ( $items as $k => $i ) {
		$list .= xd_cta_item( $k, $i, $n, $fab ? '' : xd_cta_fx( $ui, $n ) );
		$n++;
	}
	$bm    = $ui['bottom_m'] === '' ? $ui['bottom'] : $ui['bottom_m'];
	$style = '--xd-x:' . (int) $ui['x'] . 'px;--xd-b:' . (int) $ui['bottom'] . 'px;--xd-bm:' . (int) $bm . 'px';
	$cls   = 'xd-cbtn-wrap xd-fixed xd-cta xd-cta--' . $ui['layout'] . ' xd-sz-' . $ui['size'] . ' xd-tone-' . $ui['tone'] . ( $ui['side'] === 'right' ? ' is-right' : '' ) . $class;
	$list  = '<div class="xd-cta-list">' . $list . '</div>';
	if ( $fab ) {
		$first = reset( $items );
		$list  = '<details class="xd-cta-fab" style="--xd-c:' . esc_attr( $first['color'] ) . '"><summary class="' . esc_attr( trim( 'xd-cta-sum ' . ( $ui['fx'] === 'none' ? '' : 'xd-fx-' . $ui['fx'] ) ) ) . '" aria-label="Liên hệ">'
			. '<span class="xd-cta-ic xd-ani"><span class="xd-cta-o">' . xd_icon( 'phone', 26 ) . '</span><span class="xd-cta-x">' . xd_icon( 'close', 26 ) . '</span></span></summary>' . $list . '</details>';
	}
	return '<div class="' . esc_attr( $cls ) . '" style="' . esc_attr( $style ) . '">' . $list . '</div>';
}

/** Thanh đáy trên điện thoại. */
function xd_cta_bar( $items ) {
	if ( ! $items ) return '';
	$out = '';
	foreach ( $items as $k => $i ) $out .= xd_cta_item( $k, $i, 0, '', true );
	return '<nav class="xd-cta-bar" aria-label="Liên hệ nhanh">' . $out . '</nav>';
}

/** Vị trí qua biến CSS: desktop --xd-b, mobile --xd-bm (xem .xd-fixed trong xd-extra.css). */
function xd_cbtn_style( $cfg ) {
	$b  = (int) $cfg['bottom'];
	$bm = ( $cfg['bottom_m'] ?? '' ) === '' ? $b : (int) $cfg['bottom_m'];
	$s  = '--xd-b:' . $b . 'px;--xd-bm:' . $bm . 'px;';
	if ( $cfg['right'] !== '' ) {
		$s .= 'right:' . (int) $cfg['right'] . 'px;left:auto;';
	} else {
		$s .= 'left:' . (int) $cfg['left'] . 'px;right:auto;';
	}
	return $s;
}

/** Kiểu cổ điển: từng nút đặt riêng. */
function xd_cta_classic( $items, $ui, $class = '', $preview = false ) {
	$out = '';
	$n   = 0;
	foreach ( $items as $k => $i ) {
		$cfg  = xd_cbtn_get( $k );
		$fx   = xd_cta_fx( $ui, $n );
		$pos  = $preview ? '' : xd_cbtn_style( $cfg );
		$base = ( $preview ? 'xd-cbtn-wrap' : 'xd-cbtn-wrap xd-fixed' ) . ' xd-sz-' . $ui['size'] . ' xd-tone-' . $ui['tone'] . $class;
		$var  = '--xd-c:' . $i['color'] . ';--xd-d:' . ( $n * .35 ) . 's';
		$body = $k === 'fb'
			? '<span class="xd-ani">' . $i['icon'] . '</span>'
			: '<span class="xd-icon xd-ani">' . $i['icon'] . '</span><span class="xd-body">' . esc_html( $i['text'] ) . '</span>';
		$cls  = ( $k === 'fb' ? 'xd-messenger-btn' : 'xd-btn xd-' . $k . ( ! $preview && $cfg['right'] !== '' ? ' xd-btn-right' : '' ) ) . ( $fx ? ' xd-fx-' . $fx : '' );
		$reset = $i['tag'] === 'button' ? ';border:0;padding:0;margin:0;background:none;cursor:pointer' : '';
		$out  .= '<div class="' . esc_attr( $base ) . '" data-k="' . $k . '" style="' . esc_attr( $pos ) . '"><' . $i['tag'] . $i['attr'] . ' class="' . esc_attr( $cls ) . '" style="' . esc_attr( $var . $reset ) . '" aria-label="' . esc_attr( $i['label'] ) . '">' . $body . '</' . $i['tag'] . '></div>';
		$n++;
	}
	return $out;
}

add_action( 'wp_footer', function () {
	$ui    = xd_cbtn_ui();
	$items = xd_cbtn_items();
	$class = ( $ui['mobile'] === 'same' ? '' : ' xd-m-' . $ui['mobile'] ) . ( $ui['bar_hide'] === '1' ? ' xd-bar-hide' : '' );

	echo $ui['layout'] === 'classic' ? xd_cta_classic( $items, $ui, $class ) : xd_cta_cluster( $items, $ui, $class ); // phpcs:ignore WordPress.Security.EscapeOutput -- đã escape khi dựng
	if ( $ui['mobile'] === 'bar' ) echo xd_cta_bar( $items ); // phpcs:ignore WordPress.Security.EscapeOutput

	// Nút nhấp nháy (chỉ hiện trên mobile)
	$cfg   = xd_cbtn_get( 'blink' );
	$phone = trim( $cfg['phone'] ) ?: xd_info( 'sdt' );
	if ( $cfg['enable'] === '1' && $phone ) {
		echo '<a href="tel:' . esc_attr( xd_tel( $phone ) ) . '" class="xd-call-tooltip xd-fixed' . ( $ui['bar_hide'] === '1' ? ' xd-bar-hide' : '' ) . '" style="' . esc_attr( xd_cbtn_style( $cfg ) . 'background:' . $cfg['color'] ) . '">';
		echo '<span class="xd-call-hand" aria-hidden="true">👈</span> ' . esc_html( $cfg['text'] ) . ' <span class="xd-call-highlight"><strong>' . esc_html( $cfg['highlight'] ) . '</strong></span></a>';
	}
}, 20 );
