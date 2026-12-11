<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Tương thích "Vĩnh XD AI Chatbot Ô tô" (plugin vinhxd-chatbot, hàm vxcb_*) - v1.17.
 *
 * Chatbot lưu khách để lại SĐT vào bảng {prefix}vxcb_leads rồi gọi do_action( 'vxcb_lead_created', $id, $f ).
 * Tuỳ chọn "lead_mirror" của chatbot chép thêm 1 bản ghi sang Khách hàng (CPT xd_lead) của VinhXD Ô tô.
 *
 *  1. Ghi lead chat vào Nhật ký chuyển đổi (hành động "Chatbot"): nhu cầu (báo giá / trả góp / lái thử…), xe, nguồn,
 *     từ khóa Ads (thừa hưởng từ lượt vào cùng IP), kèm 1 lượt "gửi" cho phễu chatbot.
 *  2. Trình duyệt bổ sung mã thiết bị + hành trình cho đúng lead đó (khớp IP, trong 3 phút).
 *  3. Đồng bộ TRẠNG THÁI 3 bên: Nhật ký chuyển đổi ⇄ Chatbot – Khách ⇄ Khách hàng của Ô tô (bản chép).
 *     Chatbot cập nhật trạng thái thẳng vào bảng (không có hook) → XD Analytics đọc lại khi mở Nhật ký / Phân tích / gửi email.
 */
class Vinhxd_GA4_Chatbot_Bridge {

	const PREFIX  = 'vxcb:';
	const MAP_IN  = array( 'moi' => 'new', 'da-goi' => 'contacted', 'hen' => 'appointment', 'chot' => 'won', 'huy' => 'lost' );
	const MAP_OUT = array( 'new' => 'moi', 'contacted' => 'da-goi', 'appointment' => 'hen', 'won' => 'chot', 'lost' => 'huy', 'spam' => 'huy' );
	const INTENTS = array(
		'bao-gia' => 'Báo giá', 'lan-banh' => 'Giá lăn bánh', 'tra-gop' => 'Trả góp', 'khuyen-mai' => 'Khuyến mãi',
		'lai-thu' => 'Lái thử', 'dat-coc' => 'Đặt cọc', 'tu-van' => 'Tư vấn', 'zalo' => 'Báo giá qua Zalo',
	);
	const SYNC_OPTION = 'vinhxd_ga4_vxcb_last_sync';

	public static function init() {
		add_action( 'vxcb_lead_created', array( __CLASS__, 'on_lead_created' ), 10, 2 );
		add_action( 'vinhxd_ga4_lead_status_updated', array( __CLASS__, 'push_status' ), 10, 2 );
		add_action( 'admin_post_vxcb_lead_update', array( __CLASS__, 'on_chatbot_save' ), 5 );
	}

	/** Sale bấm Lưu ở Chatbot – Khách (chạy trước handler của chatbot, cùng điều kiện quyền + nonce) → đồng bộ ngay */
	public static function on_chatbot_save() {
		if ( ! function_exists( 'vxcb_leads_cap' ) || ! current_user_can( vxcb_leads_cap() ) ) return;
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ?? '' ) ), 'vxcb_lead_update' ) || ! empty( $_POST['delete'] ) ) return;
		$id = absint( $_POST['id'] ?? 0 );
		$st = sanitize_key( wp_unslash( $_POST['status'] ?? '' ) );
		if ( ! $id || ! isset( self::MAP_IN[ $st ] ) ) return;
		self::apply_in( self::PREFIX . $id, $st );
		global $wpdb;
		$t = self::leads_table();
		$oto = self::table_exists( $t ) ? (int) $wpdb->get_var( $wpdb->prepare( "SELECT oto_lead FROM $t WHERE id = %d", $id ) ) : 0;
		if ( $oto && get_post_type( $oto ) === 'xd_lead' && class_exists( 'Vinhxd_GA4_Oto_Bridge' ) ) {
			Vinhxd_GA4_Oto_Bridge::set_syncing( true );
			update_post_meta( $oto, '_status', $st );
			Vinhxd_GA4_Oto_Bridge::set_syncing( false );
		}
	}

	public static function lead_link( $row ) {
		if ( strpos( (string) $row->ext_ref, self::PREFIX ) !== 0 || ! function_exists( 'vxcb_leads_cap' ) || ! current_user_can( vxcb_leads_cap() ) ) return '';
		$id = (int) substr( $row->ext_ref, strlen( self::PREFIX ) );
		return '<a class="xd-lead-link" href="' . esc_url( admin_url( 'admin.php?page=vxcb-leads&lead=' . $id ) ) . '" title="Xem SĐT + lịch sử chat bên Chatbot – Khách">💬 Khách chat #' . $id . '</a>';
	}

	public static function active() {
		return function_exists( 'vxcb_leads_table' ) || defined( 'VXCB_VERSION' );
	}

	public static function version() {
		return defined( 'VXCB_VERSION' ) ? VXCB_VERSION : '';
	}

	private static function leads_table() {
		global $wpdb;
		return function_exists( 'vxcb_leads_table' ) ? vxcb_leads_table() : $wpdb->prefix . 'vxcb_leads';
	}

	private static function chats_table() {
		global $wpdb;
		return function_exists( 'vxcb_chats_table' ) ? vxcb_chats_table() : $wpdb->prefix . 'vxcb_chats';
	}

	private static function table_exists( $t ) {
		global $wpdb;
		static $cache = array();
		if ( ! isset( $cache[ $t ] ) ) $cache[ $t ] = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t ) ) === $t;
		return $cache[ $t ];
	}

	public static function intent_label( $intent ) {
		$list = function_exists( 'vxcb_intent_list' ) ? (array) vxcb_intent_list() + self::INTENTS : self::INTENTS;
		return $list[ $intent ] ?? $intent;
	}

	/** Nguồn khách theo chuỗi chatbot lưu: "google / ten-chien-dich", "Google Ads (gclid)", "Facebook" hoặc URL trang giới thiệu */
	public static function source_from_string( $s ) {
		$s = strtolower( (string) $s );
		if ( $s === '' ) return '';
		if ( strpos( $s, 'gclid' ) !== false || strpos( $s, 'google ads' ) !== false || preg_match( '#^google\s*/\s*.*(cpc|ads)#', $s ) ) return 'Google Ads';
		if ( strpos( $s, 'facebook' ) !== false || strpos( $s, 'fbclid' ) !== false || preg_match( '#^(fb|ig|instagram|meta)\b#', $s ) ) return 'Facebook';
		if ( strpos( $s, 'zalo' ) !== false ) return 'Zalo';
		if ( strpos( $s, 'tiktok' ) !== false ) return 'TikTok';
		if ( preg_match( '#^https?://([^/]+\.)?google\.#', $s ) ) return 'Google (tự nhiên)';
		return 'Tự nhiên/Khác';
	}

	/** 1. Lead mới từ chatbot */
	public static function on_lead_created( $id, $f ) {
		$id = (int) $id;
		if ( ! $id || Vinhxd_GA4_Internal_Tracking::is_bot() ) return;
		$f = is_array( $f ) ? $f : array();

		$ip     = Vinhxd_GA4_Internal_Tracking::get_client_ip();
		$intent = sanitize_key( (string) ( $f['intent'] ?? 'tu-van' ) );
		$car    = sanitize_text_field( (string) ( $f['car_name'] ?? '' ) );
		$page   = esc_url_raw( (string) ( $f['page'] ?? '' ) );
		$last   = Vinhxd_GA4_Log_Store::last_visit_for_ip( $ip );
		$source = self::source_from_string( $f['source'] ?? '' );

		$ua     = strtolower( $_SERVER['HTTP_USER_AGENT'] ?? '' );
		$device = ( strpos( $ua, 'mobile' ) !== false || strpos( $ua, 'android' ) !== false ) ? 'Mobile' : ( ( strpos( $ua, 'ipad' ) !== false || strpos( $ua, 'tablet' ) !== false ) ? 'Tablet' : 'Desktop' );

		Vinhxd_GA4_Log_Store::log( array(
			'ip'              => $ip,
			'action'          => 'chat_lead',
			'keyword'         => $last && $last->keyword !== '' ? $last->keyword : '(không có)',
			'gclid'           => $last->gclid ?? '',
			'device'          => $device,
			'source'          => ( $source && $source !== 'Tự nhiên/Khác' ) ? $source : ( $last && $last->source ? $last->source : ( $source ?: 'Tự nhiên/Khác' ) ),
			'referrer'        => $page,
			'destination_url' => admin_url( 'admin.php?page=vxcb-leads' ),
			'conversion_name' => 'Chatbot · ' . self::intent_label( $intent ) . ( $car ? ' · ' . $car : '' ),
			'source_page'     => $page,
			'ext_ref'         => self::PREFIX . $id,
			'lead_type'       => 'chat:' . substr( $intent, 0, 15 ),
			'item'            => $car,
			'campaign'        => $last->campaign ?? '',
			'first_touch'     => $last->first_touch ?? '',
			'landing_page'    => $last->landing_page ?? '',
		) );

		// Bước cuối của phễu chatbot (ghi phía server - chính xác kể cả khi trình duyệt chặn script)
		Vinhxd_GA4_Events::record( 'form_submit', 'chatbot' );
	}

	// ============================================================
	// ĐỒNG BỘ TRẠNG THÁI
	// ============================================================

	/** Nhật ký chuyển đổi → Chatbot (+ bản chép bên Khách hàng của Ô tô) */
	public static function push_status( $row_id, $status ) {
		global $wpdb;
		$row = Vinhxd_GA4_Log_Store::get_row( $row_id );
		if ( ! $row || strpos( (string) $row->ext_ref, self::PREFIX ) !== 0 || ! isset( self::MAP_OUT[ $status ] ) ) return;
		$t = self::leads_table();
		if ( ! self::table_exists( $t ) ) return;

		$vid = (int) substr( $row->ext_ref, strlen( self::PREFIX ) );
		$wpdb->update( $t, array( 'status' => self::MAP_OUT[ $status ], 'updated' => current_time( 'mysql' ) ), array( 'id' => $vid ) );

		$oto = (int) $wpdb->get_var( $wpdb->prepare( "SELECT oto_lead FROM $t WHERE id = %d", $vid ) );
		if ( $oto && get_post_type( $oto ) === 'xd_lead' && class_exists( 'Vinhxd_GA4_Oto_Bridge' ) ) {
			Vinhxd_GA4_Oto_Bridge::set_syncing( true );
			update_post_meta( $oto, '_status', self::MAP_OUT[ $status ] );
			Vinhxd_GA4_Oto_Bridge::set_syncing( false );
		}
	}

	/** Sale đổi trạng thái ở bản chép bên Khách hàng của Ô tô → cập nhật chatbot + Nhật ký */
	public static function from_oto_mirror( $oto_id, $oto_status ) {
		global $wpdb;
		$t = self::leads_table();
		if ( ! self::table_exists( $t ) || ! isset( self::MAP_IN[ $oto_status ] ) ) return;
		$vid = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE oto_lead = %d ORDER BY id DESC LIMIT 1", $oto_id ) );
		if ( ! $vid ) return;
		$wpdb->update( $t, array( 'status' => $oto_status, 'updated' => current_time( 'mysql' ) ), array( 'id' => $vid ) );
		self::apply_in( self::PREFIX . $vid, $oto_status );
	}

	private static function apply_in( $ref, $vxcb_status ) {
		$row = Vinhxd_GA4_Log_Store::find_by_ref( $ref );
		if ( ! $row ) return;
		$status = self::MAP_IN[ $vxcb_status ] ?? '';
		if ( ! $status || $row->lead_status === $status ) return;
		if ( $status === 'lost' && $row->lead_status === 'spam' ) return; // Rác đánh dấu ở XD Analytics thì giữ
		Vinhxd_GA4_Log_Store::update_status( (int) $row->id, $status, null, false );
	}

	/**
	 * Chatbot → Nhật ký: Chatbot đổi trạng thái thẳng trong bảng (không có hook) nên đọc lại các lead chatbot
	 * vừa cập nhật kể từ lần đồng bộ trước. Gọi khi mở Nhật ký / Phân tích và trước khi gửi email báo cáo.
	 */
	public static function sync_from_chatbot() {
		global $wpdb;
		$t = self::leads_table();
		if ( ! self::table_exists( $t ) ) return 0;

		$since = (string) get_option( self::SYNC_OPTION, '' );
		if ( $since === '' ) $since = wp_date( 'Y-m-d H:i:s', time() - 400 * DAY_IN_SECONDS );
		$now   = current_time( 'mysql' );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT id, status, oto_lead FROM $t WHERE updated >= %s ORDER BY id DESC LIMIT 2000", $since ) );
		foreach ( (array) $rows as $r ) {
			self::apply_in( self::PREFIX . (int) $r->id, (string) $r->status );
			// Giữ bản chép bên Khách hàng của Ô tô cùng trạng thái
			$oto = (int) $r->oto_lead;
			if ( $oto && get_post_type( $oto ) === 'xd_lead' && get_post_meta( $oto, '_status', true ) !== $r->status && class_exists( 'Vinhxd_GA4_Oto_Bridge' ) ) {
				Vinhxd_GA4_Oto_Bridge::set_syncing( true );
				update_post_meta( $oto, '_status', (string) $r->status );
				Vinhxd_GA4_Oto_Bridge::set_syncing( false );
			}
		}
		// $now là giờ của web (chuỗi) → trừ 60 giây mà KHÔNG đổi múi giờ thêm lần nữa
		update_option( self::SYNC_OPTION, gmdate( 'Y-m-d H:i:s', strtotime( $now . ' UTC' ) - 60 ), false );
		return count( (array) $rows );
	}

	// ============================================================
	// THỐNG KÊ CHATBOT (cho trang Phân tích)
	// ============================================================

	public static function stats( $from ) {
		global $wpdb;
		$lt = self::leads_table();
		$ct = self::chats_table();
		$out = array( 'chats' => null, 'chats_lead' => 0, 'avg_msgs' => 0, 'intents' => array(), 'cars' => array() );

		if ( self::table_exists( $ct ) ) {
			$r = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS n, SUM( CASE WHEN lead_id > 0 THEN 1 ELSE 0 END ) AS wl, AVG(msg_count) AS m FROM $ct WHERE created >= %s", $from ) );
			$out['chats']      = (int) ( $r->n ?? 0 );
			$out['chats_lead'] = (int) ( $r->wl ?? 0 );
			$out['avg_msgs']   = round( (float) ( $r->m ?? 0 ), 1 );
		}
		if ( self::table_exists( $lt ) ) {
			$out['intents'] = $wpdb->get_results( $wpdb->prepare( "SELECT intent, COUNT(*) AS n, SUM( CASE WHEN status = 'chot' THEN 1 ELSE 0 END ) AS won FROM $lt WHERE created >= %s GROUP BY intent ORDER BY n DESC", $from ) );
			$out['cars']    = $wpdb->get_results( $wpdb->prepare( "SELECT car_name, COUNT(*) AS n FROM $lt WHERE created >= %s AND car_name <> '' GROUP BY car_name ORDER BY n DESC LIMIT 8", $from ) );
		}
		return $out;
	}
}

Vinhxd_GA4_Chatbot_Bridge::init();
