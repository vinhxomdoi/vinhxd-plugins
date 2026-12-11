<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Sự kiện hành vi đếm theo ngày (v1.16) - bảng nhỏ, mỗi (ngày, sự kiện, nhãn) chỉ 1 dòng:
 *  - form_open   : mở popup báo giá (nhãn: oto-popup | oto-popup-auto)
 *  - form_start  : bắt đầu điền form (nhãn: loại form - oto-popup, oto-inline, cf7-12, fluent-3, elementor...)
 *  - form_submit : gửi form thành công (cùng nhãn) => tính tỷ lệ bỏ dở
 *  - calc_use    : dùng bảng tính dự toán lăn bánh / trả góp (nhãn: trang-xe, lan-banh)
 *  - search / search_empty : từ khóa tìm kiếm trên web / tìm không ra kết quả
 * Không lưu IP hay thông tin cá nhân.
 */
class Vinhxd_GA4_Events {

	const DB_VERSION        = '1';
	const DB_VERSION_OPTION = 'vinhxd_ga4_events_db_version';
	const EVENTS            = array( 'form_open', 'form_start', 'form_submit', 'calc_use', 'search', 'search_empty' );
	const RATE_MAX          = 60; // sự kiện / IP / 10 phút

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'xd_event_daily';
	}

	public static function init() {
		add_action( 'wp_ajax_xd_evt', array( __CLASS__, 'ajax_event' ) );
		add_action( 'wp_ajax_nopriv_xd_evt', array( __CLASS__, 'ajax_event' ) );
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$t = self::table();
		dbDelta( "CREATE TABLE $t (
  day date NOT NULL,
  event varchar(20) NOT NULL,
  label varchar(100) NOT NULL DEFAULT '',
  hits int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (day,event,label)
) " . $wpdb->get_charset_collate() . ';' );
		update_option( self::DB_VERSION_OPTION, self::DB_VERSION );
	}

	public static function maybe_install() {
		if ( get_option( self::DB_VERSION_OPTION ) !== self::DB_VERSION ) self::install();
	}

	public static function clean_label( $label ) {
		$label = trim( preg_replace( '/\s+/u', ' ', sanitize_text_field( (string) $label ) ) );
		$label = function_exists( 'mb_strtolower' ) ? mb_strtolower( $label ) : strtolower( $label );
		return function_exists( 'mb_substr' ) ? mb_substr( $label, 0, 100 ) : substr( $label, 0, 100 );
	}

	public static function record( $event, $label = '', $n = 1 ) {
		global $wpdb;
		if ( ! in_array( $event, self::EVENTS, true ) ) return;
		$wpdb->query( $wpdb->prepare(
			'INSERT INTO ' . self::table() . ' (day, event, label, hits) VALUES (%s, %s, %s, %d) ON DUPLICATE KEY UPDATE hits = hits + VALUES(hits)',
			wp_date( 'Y-m-d' ), $event, self::clean_label( $label ), max( 1, (int) $n )
		) );
	}

	/** AJAX (không nonce để chạy được trên trang cache): ghi 1 sự kiện */
	public static function ajax_event() {
		$ok = function() { wp_send_json_success(); };
		if ( Vinhxd_GA4_Internal_Tracking::is_bot() ) $ok();

		$event = sanitize_key( wp_unslash( $_POST['e'] ?? '' ) );
		if ( ! in_array( $event, self::EVENTS, true ) ) $ok();
		if ( ! empty( $_POST['wd'] ) && $_POST['wd'] === '1' ) $ok(); // trình duyệt tự động (Selenium/Puppeteer) - không tính

		$ip  = Vinhxd_GA4_Internal_Tracking::get_client_ip();
		$key = 'vinhxd_ga4_ev_' . md5( $ip );
		$cnt = (int) get_transient( $key );
		if ( ! $ip || $cnt >= self::RATE_MAX ) $ok();
		set_transient( $key, $cnt + 1, 10 * MINUTE_IN_SECONDS );

		self::record( $event, wp_unslash( $_POST['l'] ?? '' ) );
		$ok();
	}

	// ============================================================
	// TRUY VẤN
	// ============================================================

	/** Tổng theo (sự kiện, nhãn) từ ngày $from_day */
	public static function totals( $from_day, $events = null ) {
		global $wpdb;
		$events = $events ?: self::EVENTS;
		$in     = "'" . implode( "','", array_map( 'esc_sql', $events ) ) . "'";
		$rows   = $wpdb->get_results( $wpdb->prepare(
			'SELECT event, label, SUM(hits) AS n FROM ' . self::table() . " WHERE day >= %s AND event IN ($in) GROUP BY event, label",
			$from_day
		) );
		$out = array();
		foreach ( (array) $rows as $r ) $out[ $r->event ][ $r->label ] = (int) $r->n;
		return $out;
	}

	/**
	 * Phễu form theo loại form: mở popup → bắt đầu điền → gửi thành công.
	 * Trả về [ nhãn => [open, start, submit] ]
	 */
	public static function form_funnel( $from_day ) {
		$t   = self::totals( $from_day, array( 'form_open', 'form_start', 'form_submit' ) );
		$out = array();
		foreach ( array( 'form_open' => 'open', 'form_start' => 'start', 'form_submit' => 'submit' ) as $ev => $k ) {
			foreach ( $t[ $ev ] ?? array() as $label => $n ) {
				if ( ! isset( $out[ $label ] ) ) $out[ $label ] = array( 'open' => 0, 'start' => 0, 'submit' => 0 );
				$out[ $label ][ $k ] = $n;
			}
		}
		uasort( $out, function( $a, $b ) { return ( $b['start'] + $b['open'] ) <=> ( $a['start'] + $a['open'] ); } );
		return $out;
	}

	public static function form_label_name( $label ) {
		$map = array(
			'oto-popup'      => 'Popup báo giá (khách bấm nút)',
			'oto-popup-auto' => 'Popup báo giá tự hiện',
			'oto-inline'     => 'Form báo giá đặt trên trang',
			'elementor'      => 'Form Elementor',
			'chatbot'        => '🤖 Chatbot',
		);
		if ( isset( $map[ $label ] ) ) return $map[ $label ];
		if ( strpos( $label, 'cf7-' ) === 0 )    return 'Contact Form 7 #' . substr( $label, 4 );
		if ( strpos( $label, 'fluent-' ) === 0 ) return 'Fluent Forms #' . substr( $label, 7 );
		return $label;
	}

	public static function top_searches( $from_day, $event = 'search', $limit = 15 ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare(
			'SELECT label, SUM(hits) AS n FROM ' . self::table() . " WHERE day >= %s AND event = %s AND label <> '' GROUP BY label ORDER BY n DESC LIMIT %d",
			$from_day, $event, $limit
		) );
	}

	/** Dọn dữ liệu cũ hơn 400 ngày (gọi trong cron dọn log hằng ngày) */
	public static function cleanup() {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::table() . ' WHERE day < %s', wp_date( 'Y-m-d', time() - 400 * DAY_IN_SECONDS ) ) );
	}
}

Vinhxd_GA4_Events::init();
add_action( Vinhxd_GA4_Log_Store::CLEANUP_CRON, array( 'Vinhxd_GA4_Events', 'cleanup' ) );
