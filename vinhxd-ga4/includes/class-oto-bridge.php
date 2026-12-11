<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Tương thích plugin VinhXD Ô tô (v1.16).
 *
 * VinhXD Ô tô có form báo giá / trả góp / lái thử riêng: gửi qua REST vinhxd/v1/lead, lưu khách vào
 * CPT xd_lead (Xe → Khách hàng) rồi gọi do_action( 'vinhxd_lead_created', $lead_id, $payload ).
 *
 *  1. Ghi lead vào Nhật ký chuyển đổi ngay phía server (chạy cả khi trình duyệt chặn JS), kèm loại yêu cầu,
 *     xe quan tâm, nguồn (gclid / utm), thừa hưởng từ khóa Google Ads từ lượt vào gần nhất cùng IP.
 *  2. Trình duyệt bắt sự kiện "xd_lead" → gửi bổ sung mã thiết bị, hành trình (nguồn đầu tiên, lần ghé,
 *     số giờ cân nhắc, số trang xem) và tín hiệu nghi vấn cho đúng dòng đó (khớp theo lead_id + IP).
 *  3. Đồng bộ TRẠNG THÁI 2 chiều: đổi ở Nhật ký chuyển đổi ⇄ đổi ở Xe → Khách hàng.
 */
class Vinhxd_GA4_Oto_Bridge {

	const CPT = 'xd_lead';

	/** VinhXD Ô tô → XD Analytics */
	const MAP_IN = array( 'moi' => 'new', 'da-goi' => 'contacted', 'hen' => 'appointment', 'chot' => 'won', 'huy' => 'lost' );
	/** XD Analytics → VinhXD Ô tô (Rác/Spam không có bên Ô tô → "Không mua") */
	const MAP_OUT = array( 'new' => 'moi', 'contacted' => 'da-goi', 'appointment' => 'hen', 'won' => 'chot', 'lost' => 'huy', 'spam' => 'huy' );

	const TYPES = array( 'bao-gia' => 'Báo giá', 'tra-gop' => 'Trả góp', 'lai-thu' => 'Lái thử' );

	private static $syncing = false;

	public static function init() {
		add_action( 'init', array( __CLASS__, 'remove_oto4_logger' ), 0 );
		add_action( 'vinhxd_lead_created', array( __CLASS__, 'on_lead_created' ), 10, 2 );
		add_action( 'vinhxd_ga4_lead_status_updated', array( __CLASS__, 'push_status' ), 10, 2 );
		add_action( 'added_post_meta', array( __CLASS__, 'pull_status' ), 10, 4 );
		add_action( 'updated_post_meta', array( __CLASS__, 'pull_status' ), 10, 4 );
	}

	/**
	 * VinhXD Ô tô 4.0 có sẵn đoạn tự ghi lead vào XD Analytics (Integrations\XDAnalytics::log) trên cùng hook.
	 * Bản XD Analytics này ghi đầy đủ hơn (loại yêu cầu, xe, nguồn, hành trình, đồng bộ trạng thái) → gỡ đoạn của 4.0
	 * để mỗi lead chỉ ghi 1 lần (nếu không, lead bị gộp thành 1 dòng "Lượt = 2").
	 */
	public static function remove_oto4_logger() {
		remove_action( 'vinhxd_lead_created', array( 'VinhXD\Oto\Integrations\XDAnalytics', 'log' ), 10 );
	}

	/** VinhXD Ô tô 4.x (namespace VinhXD\Oto) */
	public static function is_v4() {
		return class_exists( 'VinhXD\Oto\Plugin' ) || class_exists( 'VinhXD\Oto\Lead\Lead' );
	}

	public static function version() {
		if ( defined( 'VXO_VERSION' ) ) return VXO_VERSION;
		if ( defined( 'VINHXD_OTO_VERSION' ) ) return VINHXD_OTO_VERSION;
		return '';
	}

	public static function active() {
		return post_type_exists( self::CPT ) || function_exists( 'vinhxd_lead_rest' );
	}

	public static function type_label( $type ) {
		$types = self::TYPES + array( 'lien-he' => 'Liên hệ', 'lan-banh' => 'Tính lăn bánh' );
		if ( is_callable( array( 'VinhXD\Oto\Lead\Lead', 'types' ) ) ) $types = (array) call_user_func( array( 'VinhXD\Oto\Lead\Lead', 'types' ) ) + $types;
		return $types[ $type ] ?? $type;
	}

	/** Phân loại nguồn từ dữ liệu form gửi lên (gclid / utm_source) */
	private static function source_from_payload( $p ) {
		if ( ! empty( $p['gclid'] ) ) return 'Google Ads';
		$src = strtolower( (string) ( $p['utm_source'] ?? '' ) );
		if ( $src === '' ) return '';
		if ( in_array( $src, array( 'facebook', 'fb', 'instagram', 'ig', 'meta' ), true ) ) return 'Facebook';
		if ( strpos( $src, 'zalo' ) !== false ) return 'Zalo';
		if ( strpos( $src, 'tiktok' ) !== false ) return 'TikTok';
		if ( $src === 'google' ) return preg_match( '/cpc|ppc|paid|ads/', strtolower( (string) ( $p['utm_medium'] ?? 'cpc' ) ) ) ? 'Google Ads' : 'Google (tự nhiên)';
		return 'Tự nhiên/Khác';
	}

	/** 1. Lead mới từ VinhXD Ô tô → 1 dòng "Gửi Form" trong Nhật ký chuyển đổi */
	public static function on_lead_created( $lead_id, $p ) {
		$lead_id = (int) $lead_id;
		if ( ! $lead_id || Vinhxd_GA4_Internal_Tracking::is_bot() ) return;
		$p = is_array( $p ) ? $p : array();

		$ip    = Vinhxd_GA4_Internal_Tracking::get_client_ip();
		$type  = sanitize_key( get_post_meta( $lead_id, '_type', true ) ?: ( $p['type'] ?? 'bao-gia' ) );
		$xe_id = (int) get_post_meta( $lead_id, '_xe_id', true );
		$xe    = $xe_id ? get_the_title( $xe_id ) : '';
		if ( ! $xe && ! empty( $p['note'] ) ) $xe = trim( str_replace( 'Xe quan tâm:', '', sanitize_text_field( $p['note'] ) ) );

		$page   = esc_url_raw( (string) ( get_post_meta( $lead_id, '_page', true ) ?: ( $p['page'] ?? '' ) ) );
		$source = self::source_from_payload( $p );
		$last   = Vinhxd_GA4_Log_Store::last_visit_for_ip( $ip );

		$ua     = strtolower( $_SERVER['HTTP_USER_AGENT'] ?? '' );
		$device = ( strpos( $ua, 'mobile' ) !== false || strpos( $ua, 'android' ) !== false ) ? 'Mobile' : ( ( strpos( $ua, 'ipad' ) !== false || strpos( $ua, 'tablet' ) !== false ) ? 'Tablet' : 'Desktop' );

		// Thời gian điền form rất ngắn (< 4 giây) - VinhXD Ô tô đã chặn < 2,5 giây, ở đây chỉ đánh dấu nghi vấn
		$flags = array();
		if ( isset( $p['t'] ) && (int) $p['t'] > 0 && (int) $p['t'] < 4000 ) $flags[] = 'fast_click:' . round( (int) $p['t'] / 1000, 1 );

		Vinhxd_GA4_Log_Store::log( array(
			'ip'              => $ip,
			'action'          => 'form_lead',
			'keyword'         => $last && $last->keyword !== '' ? $last->keyword : '(không có)',
			'gclid'           => sanitize_text_field( (string) ( $p['gclid'] ?? ( $last->gclid ?? '' ) ) ),
			'device'          => $device,
			'source'          => $source ?: ( $last && $last->source ? $last->source : 'Tự nhiên/Khác' ),
			'referrer'        => $page,
			'destination_url' => admin_url( 'post.php?post=' . $lead_id . '&action=edit' ),
			'conversion_name' => trim( self::type_label( $type ) . ( $xe ? ' · ' . $xe : '' ) ),
			'source_page'     => $page,
			'risk_flags'      => $flags,
			'ext_ref'         => 'xd_lead:' . $lead_id,
			'lead_type'       => $type,
			'item'            => $xe,
			'campaign'        => sanitize_text_field( (string) ( $p['utm_campaign'] ?? ( $last->campaign ?? '' ) ) ),
			'first_touch'     => $last->first_touch ?? '',
			'landing_page'    => $last->landing_page ?? '',
		) );
	}

	/** 3a. Đổi trạng thái ở Nhật ký chuyển đổi → cập nhật khách hàng bên VinhXD Ô tô */
	public static function is_syncing() { return self::$syncing; }
	public static function set_syncing( $on ) { self::$syncing = (bool) $on; }

	public static function push_status( $row_id, $status ) {
		if ( self::$syncing ) return;
		$row = Vinhxd_GA4_Log_Store::get_row( $row_id );
		if ( ! $row || strpos( (string) $row->ext_ref, 'xd_lead:' ) !== 0 ) return;

		$lead_id = (int) substr( $row->ext_ref, 8 );
		if ( get_post_type( $lead_id ) !== self::CPT || ! isset( self::MAP_OUT[ $status ] ) ) return;

		self::$syncing = true;
		update_post_meta( $lead_id, '_status', self::MAP_OUT[ $status ] );
		self::$syncing = false;
	}

	/** 3b. Đổi trạng thái ở Xe → Khách hàng → cập nhật Nhật ký chuyển đổi */
	public static function pull_status( $meta_id, $object_id, $meta_key, $meta_value ) {
		if ( self::$syncing || $meta_key !== '_status' || get_post_type( $object_id ) !== self::CPT ) return;
		$row = Vinhxd_GA4_Log_Store::find_by_ref( 'xd_lead:' . (int) $object_id );
		if ( ! $row ) {
			// Khách do Chatbot chép sang (tuỳ chọn "ghi vào Khách hàng của Ô tô") → đồng bộ về lead chatbot
			if ( class_exists( 'Vinhxd_GA4_Chatbot_Bridge' ) ) Vinhxd_GA4_Chatbot_Bridge::from_oto_mirror( (int) $object_id, (string) $meta_value );
			return;
		}

		$status = self::MAP_IN[ (string) $meta_value ] ?? '';
		if ( ! $status ) return;
		if ( $status === 'lost' && $row->lead_status === 'spam' ) return; // đã đánh dấu Rác ở XD Analytics thì giữ nguyên
		if ( $row->lead_status === $status ) return;

		self::$syncing = true;
		Vinhxd_GA4_Log_Store::update_status( (int) $row->id, $status, null, false );
		self::$syncing = false;
	}

	/** Link sang màn hình khách hàng của VinhXD Ô tô (cho cột Nhật ký) */
	public static function lead_link( $row ) {
		if ( strpos( (string) $row->ext_ref, 'xd_lead:' ) !== 0 ) return '';
		$lead_id = (int) substr( $row->ext_ref, 8 );
		if ( ! $lead_id || ! current_user_can( 'edit_post', $lead_id ) ) return '';
		return '<a class="xd-lead-link" href="' . esc_url( admin_url( 'post.php?post=' . $lead_id . '&action=edit' ) ) . '" title="Mở thông tin khách (tên, SĐT) bên Xe → Khách hàng">👤 Khách #' . $lead_id . '</a>';
	}
}

Vinhxd_GA4_Oto_Bridge::init();
