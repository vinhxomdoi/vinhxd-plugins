<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Kho lưu Nhật ký chuyển đổi trong BẢNG DATABASE RIÊNG (thay cho file CSV từ v1.15).
 *
 * Lý do: bản CSV phải đọc + ghi lại TOÀN BỘ file ở mỗi lượt click => web chậm dần theo dung lượng log,
 * trang nhật ký không phân trang được. Bảng DB có index nên ghi/gộp/lọc luôn nhanh dù log lớn.
 *
 * Mỗi dòng = 1 lượt (Visit) hoặc 1 lead (Gọi/Zalo/Form/Click). Các lượt trùng (cùng IP + cùng hành động)
 * trong MERGE_WINDOW giây được gộp vào 1 dòng và tăng hit_count (giữ nguyên hành vi bản CSV).
 */
class Vinhxd_GA4_Log_Store {

	const DB_VERSION        = '2'; // 2 (v1.16): thêm cột liên kết lead VinhXD Ô tô + hành trình khách
	const DB_VERSION_OPTION = 'vinhxd_ga4_log_db_version';
	const MERGE_WINDOW      = 180;

	/** Khoảng thời gian dùng để đếm "IP vào nhiều lần" (bản CSV đếm trên toàn bộ log, dễ báo sai) */
	const FREQUENT_WINDOW_DAYS = 7;
	const FREQUENT_THRESHOLD   = 3;

	const RETENTION_OPTION      = 'vinhxd_ga4_log_retention_days';
	const RETENTION_KEEP_OPTION = 'vinhxd_ga4_log_keep_conversions';
	const CLEANUP_CRON          = 'vinhxd_ga4_log_cleanup';
	const MIGRATE_OPTION        = 'vinhxd_ga4_csv_migrate_offset';

	const ACTIONS = array(
		'visit'     => 'Visit',
		'call'      => 'Call Click',
		'zalo'      => 'Zalo Click',
		'form_lead' => 'Gửi Form',
		'click'     => 'Click',
		'chat_lead' => 'Chatbot',
	);
	const CONVERSION_ACTIONS = array( 'call', 'zalo', 'form_lead', 'click', 'chat_lead' );

	const LEAD_STATUSES = array(
		'new'         => 'Mới',
		'contacted'   => 'Đã liên hệ',
		'appointment' => 'Hẹn xem xe / lái thử',
		'won'         => 'Đã chốt',
		'lost'        => 'Không chốt',
		'spam'        => 'Rác / Spam',
	);

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'xd_conv_log';
	}

	// ============================================================
	// CÀI ĐẶT BẢNG
	// ============================================================

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$t       = self::table();
		$charset = $wpdb->get_charset_collate();

		dbDelta( "CREATE TABLE $t (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  ip varchar(45) NOT NULL DEFAULT '',
  action varchar(20) NOT NULL DEFAULT 'visit',
  keyword varchar(255) NOT NULL DEFAULT '',
  gclid varchar(255) NOT NULL DEFAULT '',
  device varchar(20) NOT NULL DEFAULT '',
  source varchar(50) NOT NULL DEFAULT '',
  hit_count int(10) unsigned NOT NULL DEFAULT 1,
  referrer varchar(500) NOT NULL DEFAULT '',
  destination_url varchar(500) NOT NULL DEFAULT '',
  conversion_name varchar(200) NOT NULL DEFAULT '',
  source_page varchar(500) NOT NULL DEFAULT '',
  device_id varchar(64) NOT NULL DEFAULT '',
  risk_flags varchar(255) NOT NULL DEFAULT '',
  lead_status varchar(20) NOT NULL DEFAULT 'new',
  lead_note varchar(500) NOT NULL DEFAULT '',
  status_updated_at datetime DEFAULT NULL,
  status_user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  anonymized tinyint(1) NOT NULL DEFAULT 0,
  ext_ref varchar(40) NOT NULL DEFAULT '',
  lead_type varchar(20) NOT NULL DEFAULT '',
  item varchar(200) NOT NULL DEFAULT '',
  campaign varchar(150) NOT NULL DEFAULT '',
  first_touch varchar(200) NOT NULL DEFAULT '',
  landing_page varchar(500) NOT NULL DEFAULT '',
  visit_no int(10) unsigned DEFAULT NULL,
  decide_hours int(10) unsigned DEFAULT NULL,
  pages_viewed int(10) unsigned DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY ext_ref (ext_ref),
  KEY created_at (created_at),
  KEY ip_action (ip,action,created_at),
  KEY action_created (action,created_at),
  KEY lead_status (lead_status)
) $charset;" );

		update_option( self::DB_VERSION_OPTION, self::DB_VERSION );
	}

	public static function maybe_install() {
		if ( get_option( self::DB_VERSION_OPTION ) !== self::DB_VERSION ) self::install();
	}

	// ============================================================
	// HELPER
	// ============================================================

	private static function cut( $value, $max ) {
		$value = (string) $value;
		return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, $max ) : substr( $value, 0, $max );
	}

	/** Thời gian theo múi giờ của site (Cài đặt → Tổng quan), dạng MySQL */
	public static function now( $offset_seconds = 0 ) {
		return wp_date( 'Y-m-d H:i:s', time() + $offset_seconds );
	}

	public static function action_label( $action ) {
		return self::ACTIONS[ $action ] ?? $action;
	}

	public static function status_label( $status ) {
		return self::LEAD_STATUSES[ $status ] ?? $status;
	}

	public static function conv_in_sql() {
		return "'" . implode( "','", self::CONVERSION_ACTIONS ) . "'";
	}

	// ============================================================
	// GHI LOG
	// ============================================================

	/**
	 * Ghi 1 lượt. Nếu cùng IP + cùng hành động đã có dòng trong MERGE_WINDOW giây thì gộp vào dòng đó.
	 * $data: ip, action, keyword, gclid, device, source, referrer, destination_url, conversion_name,
	 *        source_page, device_id, risk_flags (array)
	 */
	public static function log( $data ) {
		global $wpdb;
		$t   = self::table();
		$now = self::now();

		$action = isset( self::ACTIONS[ $data['action'] ?? '' ] ) ? $data['action'] : 'visit';
		$ip     = self::cut( $data['ip'] ?? '', 45 );
		$flags  = array_values( array_filter( (array) ( $data['risk_flags'] ?? array() ) ) );

		$existing = $wpdb->get_row( $wpdb->prepare(
			"SELECT id, risk_flags FROM $t WHERE ip = %s AND action = %s AND created_at >= %s ORDER BY id DESC LIMIT 1",
			$ip, $action, self::now( -self::MERGE_WINDOW )
		) );

		if ( $existing ) {
			// no_hit: chỉ bổ sung thông tin (VD beacon "visit" từ trình duyệt khi server đã ghi lượt này) - không tăng Lượt
			$sets = empty( $data['no_hit'] ) ? array( 'hit_count = hit_count + 1', 'updated_at = %s' ) : array( 'updated_at = %s' );
			$vals = array( $now );
			$optional = array(
				'destination_url' => 500,
				'conversion_name' => 200,
				'source_page'     => 500,
				'device_id'       => 64,
			) + self::JOURNEY_COLS;
			foreach ( $optional as $col => $max ) {
				if ( isset( $data[ $col ] ) && $data[ $col ] !== '' && $data[ $col ] !== null ) {
					if ( $max === 'int' ) { $sets[] = "$col = %d"; $vals[] = (int) $data[ $col ]; }
					else { $sets[] = "$col = %s"; $vals[] = self::cut( $data[ $col ], $max ); }
				}
			}
			if ( $flags ) {
				$merged = array_unique( array_merge( array_filter( explode( '|', (string) $existing->risk_flags ) ), $flags ) );
				$sets[] = 'risk_flags = %s';
				$vals[] = self::cut( implode( '|', $merged ), 255 );
			}
			$vals[] = (int) $existing->id;
			$wpdb->query( $wpdb->prepare( "UPDATE $t SET " . implode( ', ', $sets ) . ' WHERE id = %d', $vals ) );
			return (int) $existing->id;
		}

		$wpdb->insert( $t, array(
			'created_at'      => $now,
			'updated_at'      => $now,
			'ip'              => $ip,
			'action'          => $action,
			'keyword'         => self::cut( $data['keyword'] ?? '', 255 ),
			'gclid'           => self::cut( $data['gclid'] ?? '', 255 ),
			'device'          => self::cut( $data['device'] ?? '', 20 ),
			'source'          => self::cut( $data['source'] ?? '', 50 ),
			'hit_count'       => 1,
			'referrer'        => self::cut( $data['referrer'] ?? '', 500 ),
			'destination_url' => self::cut( $data['destination_url'] ?? '', 500 ),
			'conversion_name' => self::cut( $data['conversion_name'] ?? '', 200 ),
			'source_page'     => self::cut( $data['source_page'] ?? '', 500 ),
			'device_id'       => self::cut( $data['device_id'] ?? '', 64 ),
			'risk_flags'      => self::cut( implode( '|', $flags ), 255 ),
			'lead_status'     => 'new',
		) + self::journey_insert_values( $data ) );
		return (int) $wpdb->insert_id;
	}

	/** Cột hành trình / liên kết lead (v1.16): tên cột => độ dài tối đa, hoặc 'int' */
	const JOURNEY_COLS = array(
		'ext_ref'      => 40,
		'lead_type'    => 20,
		'item'         => 200,
		'campaign'     => 150,
		'first_touch'  => 200,
		'landing_page' => 500,
		'visit_no'     => 'int',
		'decide_hours' => 'int',
		'pages_viewed' => 'int',
	);

	private static function journey_insert_values( $data ) {
		$out = array();
		foreach ( self::JOURNEY_COLS as $col => $max ) {
			if ( ! isset( $data[ $col ] ) || $data[ $col ] === '' || $data[ $col ] === null ) continue;
			$out[ $col ] = $max === 'int' ? max( 0, (int) $data[ $col ] ) : self::cut( $data[ $col ], $max );
		}
		return $out;
	}

	public static function get_row( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE id = %d', $id ) );
	}

	public static function find_by_ref( $ext_ref ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE ext_ref = %s ORDER BY id DESC LIMIT 1', $ext_ref ) );
	}

	/** Lượt vào gần nhất của 1 IP (để lead gửi qua REST - không có cookie - thừa hưởng từ khóa / nguồn quảng cáo) */
	public static function last_visit_for_ip( $ip, $days = 7 ) {
		global $wpdb;
		if ( ! $ip ) return null;
		return $wpdb->get_row( $wpdb->prepare(
			'SELECT keyword, gclid, source, campaign, first_touch, landing_page FROM ' . self::table() . " WHERE ip = %s AND action = 'visit' AND created_at >= %s ORDER BY id DESC LIMIT 1",
			$ip, self::now( -$days * DAY_IN_SECONDS )
		) );
	}

	/**
	 * Bổ sung dữ liệu từ trình duyệt cho 1 dòng đã ghi phía server (VD lead VinhXD Ô tô).
	 * Chỉ cho phép khi dòng còn mới (30 phút) và cùng IP với người gửi - tránh sửa dòng của người khác.
	 */
	public static function enrich_by_ref( $ext_ref, $ip, $data ) {
		$row = self::find_by_ref( $ext_ref );
		if ( ! $row || $row->ip !== $ip || strtotime( $row->created_at ) < strtotime( self::now( -30 * MINUTE_IN_SECONDS ) ) ) return false;
		return self::enrich_row( $row, $data );
	}

	/**
	 * Bổ sung cho lead mới nhất cùng IP có ext_ref bắt đầu bằng $prefix (VD "vxcb:", "xd_lead:") trong 3 phút qua -
	 * dùng khi trình duyệt không biết mã lead (VinhXD Ô tô 4.0, Chatbot).
	 */
	public static function enrich_latest( $prefix, $ip, $data ) {
		global $wpdb;
		if ( ! $ip ) return false;
		$row = $wpdb->get_row( $wpdb->prepare(
			'SELECT * FROM ' . self::table() . ' WHERE ip = %s AND ext_ref LIKE %s AND created_at >= %s ORDER BY id DESC LIMIT 1',
			$ip, $wpdb->esc_like( $prefix ) . '%', self::now( -3 * MINUTE_IN_SECONDS )
		) );
		return $row ? self::enrich_row( $row, $data ) : false;
	}

	private static function enrich_row( $row, $data ) {
		global $wpdb;

		$upd = self::journey_insert_values( $data );
		foreach ( array( 'device_id' => 64, 'keyword' => 255, 'gclid' => 255, 'source' => 50 ) as $col => $max ) {
			if ( ! empty( $data[ $col ] ) && ( $col === 'device_id' || $col === 'source' || $row->$col === '' || $row->$col === '(không có)' ) ) {
				$upd[ $col ] = self::cut( $data[ $col ], $max );
			}
		}
		if ( ! empty( $data['risk_flags'] ) ) {
			$upd['risk_flags'] = self::cut( implode( '|', array_unique( array_merge( array_filter( explode( '|', $row->risk_flags ) ), (array) $data['risk_flags'] ) ) ), 255 );
		}
		unset( $upd['ext_ref'] );
		if ( ! $upd ) return true;
		$upd['updated_at'] = self::now();
		return false !== $wpdb->update( self::table(), $upd, array( 'id' => (int) $row->id ) );
	}

	// ============================================================
	// TRUY VẤN CHO TRANG NHẬT KÝ / BÁO CÁO
	// ============================================================

	/** Mốc thời gian bắt đầu theo khoảng lọc: today | 7d | 30d | 90d | all */
	public static function range_start( $range ) {
		$tz    = wp_timezone();
		$today = new DateTime( 'today', $tz );
		switch ( $range ) {
			case 'today': return $today->format( 'Y-m-d 00:00:00' );
			case '7d':    return $today->modify( '-6 days' )->format( 'Y-m-d 00:00:00' );
			case '30d':   return $today->modify( '-29 days' )->format( 'Y-m-d 00:00:00' );
			case '90d':   return $today->modify( '-89 days' )->format( 'Y-m-d 00:00:00' );
		}
		return '';
	}

	/** Điều kiện "IP vào nhiều lần" trong FREQUENT_WINDOW_DAYS ngày gần nhất */
	private static function frequent_ip_sql() {
		global $wpdb;
		$t = self::table();
		return $wpdb->prepare(
			"ip IN ( SELECT ip FROM ( SELECT ip FROM $t WHERE action = 'visit' AND created_at >= %s GROUP BY ip HAVING SUM(hit_count) > %d ) AS xd_freq )",
			self::now( -self::FREQUENT_WINDOW_DAYS * DAY_IN_SECONDS ),
			self::FREQUENT_THRESHOLD
		);
	}

	/**
	 * Dựng mệnh đề WHERE từ bộ lọc.
	 * $args: filter (all|conversion|frequent), source, status, from, to, search
	 */
	public static function where( $args ) {
		global $wpdb;
		$w = array( '1=1' );

		$filter = $args['filter'] ?? 'all';
		if ( $filter === 'conversion' ) {
			$w[] = 'action IN (' . self::conv_in_sql() . ')';
		} elseif ( $filter === 'frequent' ) {
			$w[] = "( risk_flags <> '' OR " . self::frequent_ip_sql() . ' )';
		}

		if ( ! empty( $args['source'] ) && $args['source'] !== 'all' ) {
			$w[] = $wpdb->prepare( 'source = %s', $args['source'] );
		}
		if ( ! empty( $args['status'] ) && $args['status'] !== 'all' ) {
			$w[] = $wpdb->prepare( 'lead_status = %s', $args['status'] );
			$w[] = 'action IN (' . self::conv_in_sql() . ')';
		}
		if ( ! empty( $args['from'] ) ) $w[] = $wpdb->prepare( 'created_at >= %s', $args['from'] );
		if ( ! empty( $args['to'] ) )   $w[] = $wpdb->prepare( 'created_at <= %s', $args['to'] );

		if ( ! empty( $args['search'] ) ) {
			$like = '%' . $wpdb->esc_like( $args['search'] ) . '%';
			$w[]  = $wpdb->prepare( '( ip LIKE %s OR keyword LIKE %s OR lead_note LIKE %s OR source_page LIKE %s )', $like, $like, $like, $like );
		}
		return implode( ' AND ', $w );
	}

	public static function query( $args, $limit = 50, $offset = 0 ) {
		global $wpdb;
		$t = self::table();
		return $wpdb->get_results( $wpdb->prepare(
			"SELECT * FROM $t WHERE " . self::where( $args ) . ' ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d',
			$limit, $offset
		) );
	}

	public static function count( $args ) {
		global $wpdb;
		$t = self::table();
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t WHERE " . self::where( $args ) );
	}

	/**
	 * Số liệu tổng hợp trên tập đã lọc: lượt theo hành động, số lead theo trạng thái, số dòng nghi vấn.
	 */
	public static function stats( $args ) {
		global $wpdb;
		$t     = self::table();
		$where = self::where( $args );

		$out = array( 'actions' => array_fill_keys( array_keys( self::ACTIONS ), 0 ), 'statuses' => array_fill_keys( array_keys( self::LEAD_STATUSES ), 0 ), 'leads' => 0, 'flagged' => 0 );

		foreach ( (array) $wpdb->get_results( "SELECT action, SUM(hit_count) AS hits FROM $t WHERE $where GROUP BY action" ) as $r ) {
			$out['actions'][ $r->action ] = (int) $r->hits;
		}
		foreach ( (array) $wpdb->get_results( "SELECT lead_status, COUNT(*) AS n FROM $t WHERE $where AND action IN (" . self::conv_in_sql() . ') GROUP BY lead_status' ) as $r ) {
			$out['statuses'][ $r->lead_status ] = (int) $r->n;
			$out['leads'] += (int) $r->n;
		}
		$out['flagged'] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t WHERE $where AND ( risk_flags <> '' OR " . self::frequent_ip_sql() . ' )' );

		return $out;
	}

	/** Tổng lượt Visit trong FREQUENT_WINDOW_DAYS ngày của các IP đang hiển thị (để tô đỏ IP bất thường) */
	public static function visit_counts_for_ips( $ips ) {
		global $wpdb;
		$ips = array_values( array_unique( array_filter( (array) $ips ) ) );
		if ( empty( $ips ) ) return array();

		$t     = self::table();
		$holds = implode( ',', array_fill( 0, count( $ips ), '%s' ) );
		$rows  = $wpdb->get_results( $wpdb->prepare(
			"SELECT ip, SUM(hit_count) AS hits FROM $t WHERE action = 'visit' AND created_at >= %s AND ip IN ($holds) GROUP BY ip",
			array_merge( array( self::now( -self::FREQUENT_WINDOW_DAYS * DAY_IN_SECONDS ) ), $ips )
		) );

		$out = array();
		foreach ( (array) $rows as $r ) $out[ $r->ip ] = (int) $r->hits;
		return $out;
	}

	/**
	 * Hiệu quả theo từ khóa Google Ads: lượt vào, số lead, đã chốt, rác, nghi vấn.
	 * Chỉ áp dụng bộ lọc thời gian + nguồn (không áp bộ lọc hành động/trạng thái).
	 */
	public static function keyword_report( $args, $limit = 15 ) {
		global $wpdb;
		$t     = self::table();
		$where = self::where( array( 'from' => $args['from'] ?? '', 'to' => $args['to'] ?? '', 'source' => $args['source'] ?? '' ) );
		$conv  = self::conv_in_sql();

		return $wpdb->get_results( $wpdb->prepare(
			"SELECT keyword,
				SUM( CASE WHEN action = 'visit' THEN hit_count ELSE 0 END ) AS visits,
				SUM( CASE WHEN action IN ($conv) THEN 1 ELSE 0 END ) AS leads,
				SUM( CASE WHEN action IN ($conv) AND lead_status = 'won' THEN 1 ELSE 0 END ) AS won,
				SUM( CASE WHEN action IN ($conv) AND lead_status = 'spam' THEN 1 ELSE 0 END ) AS spam,
				SUM( CASE WHEN risk_flags <> '' THEN 1 ELSE 0 END ) AS flagged
			FROM $t
			WHERE $where AND keyword <> '' AND keyword <> '(không có)'
			GROUP BY keyword
			ORDER BY leads DESC, visits DESC
			LIMIT %d",
			$limit
		) );
	}

	/** Trang phát sinh nhiều lead nhất */
	public static function top_pages( $args, $limit = 5 ) {
		global $wpdb;
		$t     = self::table();
		$where = self::where( array( 'from' => $args['from'] ?? '', 'to' => $args['to'] ?? '' ) );
		return $wpdb->get_results( $wpdb->prepare(
			"SELECT source_page, COUNT(*) AS leads FROM $t WHERE $where AND action IN (" . self::conv_in_sql() . ") AND source_page <> '' GROUP BY source_page ORDER BY leads DESC LIMIT %d",
			$limit
		) );
	}

	/**
	 * Số lead nguồn "Google (tự nhiên)" gom theo path chuẩn hoá (dùng cho thẻ SEO → lead v1.18).
	 *
	 * @param string $from Mốc thời gian bắt đầu (Y-m-d H:i:s)
	 * @return array Mảng [ normalized_path => lead_count ]
	 */
	public static function organic_leads_by_page( $from ) {
		global $wpdb;
		$t    = self::table();
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT source_page, COUNT(*) AS leads FROM $t WHERE created_at >= %s AND source = %s AND action IN (" . self::conv_in_sql() . ") AND source_page <> '' GROUP BY source_page",
				$from,
				'Google (tự nhiên)'
			)
		);
		$out = array();
		foreach ( (array) $rows as $r ) {
			$path = class_exists( 'Vinhxd_GA4_GSC_Client' )
				? Vinhxd_GA4_GSC_Client::normalize_path( $r->source_page )
				: ( '/' . trim( (string) wp_parse_url( $r->source_page, PHP_URL_PATH ), '/' ) );
			$out[ $path ] = ( $out[ $path ] ?? 0 ) + (int) $r->leads;
		}
		return $out;
	}

	/** Số lead theo nguồn */
	public static function leads_by_source( $args ) {
		global $wpdb;
		$t     = self::table();
		$where = self::where( array( 'from' => $args['from'] ?? '', 'to' => $args['to'] ?? '' ) );
		return $wpdb->get_results( "SELECT source, COUNT(*) AS leads FROM $t WHERE $where AND action IN (" . self::conv_in_sql() . ') GROUP BY source ORDER BY leads DESC' );
	}

	/** IP nghi vấn nhiều nhất trong khoảng */
	public static function top_flagged_ips( $args, $limit = 3 ) {
		global $wpdb;
		$t     = self::table();
		$where = self::where( array( 'from' => $args['from'] ?? '', 'to' => $args['to'] ?? '' ) );
		return $wpdb->get_results( $wpdb->prepare(
			"SELECT ip, SUM(hit_count) AS hits FROM $t WHERE $where AND ( risk_flags <> '' OR " . self::frequent_ip_sql() . ") GROUP BY ip ORDER BY hits DESC LIMIT %d",
			$limit
		) );
	}

	// ============================================================
	// TRẠNG THÁI LEAD
	// ============================================================

	public static function update_status( $id, $status, $note = null, $fire = true ) {
		global $wpdb;
		if ( ! isset( self::LEAD_STATUSES[ $status ] ) ) return false;

		$data = array(
			'lead_status'       => $status,
			'status_updated_at' => self::now(),
			'status_user_id'    => get_current_user_id(),
		);
		if ( null !== $note ) $data['lead_note'] = self::cut( sanitize_text_field( $note ), 500 );

		$ok = false !== $wpdb->update( self::table(), $data, array( 'id' => (int) $id ) );
		// Cho plugin khác đồng bộ (VD trạng thái khách hàng của VinhXD Ô tô)
		if ( $ok && $fire ) do_action( 'vinhxd_ga4_lead_status_updated', (int) $id, $status );
		return $ok;
	}

	// ============================================================
	// PHÂN TÍCH (v1.16): thời điểm, hành trình khách, chất lượng quảng cáo
	// ============================================================

	/** Lead theo thứ (0 = Thứ 2) × giờ */
	public static function heatmap( $from ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare(
			'SELECT WEEKDAY(created_at) AS d, HOUR(created_at) AS h, COUNT(*) AS n FROM ' . self::table() . ' WHERE action IN (' . self::conv_in_sql() . ') AND created_at >= %s GROUP BY d, h',
			$from
		) );
		$grid = array_fill( 0, 7, array_fill( 0, 24, 0 ) );
		foreach ( (array) $rows as $r ) $grid[ (int) $r->d ][ (int) $r->h ] = (int) $r->n;
		return $grid;
	}

	/** Theo khung giờ: lượt vào từ Google Ads, lead từ Google Ads (để gợi ý lịch chạy / điều chỉnh giá thầu) */
	public static function hourly_ads( $from ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT HOUR(created_at) AS h,
				SUM( CASE WHEN action = 'visit' THEN hit_count ELSE 0 END ) AS visits,
				SUM( CASE WHEN action IN (" . self::conv_in_sql() . ") THEN 1 ELSE 0 END ) AS leads
			FROM " . self::table() . " WHERE source = 'Google Ads' AND created_at >= %s GROUP BY h",
			$from
		) );
		$out = array_fill( 0, 24, array( 'visits' => 0, 'leads' => 0 ) );
		foreach ( (array) $rows as $r ) $out[ (int) $r->h ] = array( 'visits' => (int) $r->visits, 'leads' => (int) $r->leads );
		return $out;
	}

	/** Hành trình trước khi liên hệ: lần ghé, số giờ cân nhắc, số trang xem (chỉ lead có dữ liệu hành trình) */
	public static function journey_stats( $from ) {
		global $wpdb;
		$t    = self::table();
		$conv = self::conv_in_sql();
		$visit = $wpdb->get_results( $wpdb->prepare(
			"SELECT CASE WHEN visit_no <= 1 THEN '1' WHEN visit_no = 2 THEN '2' WHEN visit_no <= 5 THEN '3-5' ELSE '6+' END AS b, COUNT(*) AS n
			FROM $t WHERE action IN ($conv) AND visit_no IS NOT NULL AND created_at >= %s GROUP BY b", $from ) );
		$decide = $wpdb->get_results( $wpdb->prepare(
			"SELECT CASE WHEN decide_hours < 24 THEN '0' WHEN decide_hours < 72 THEN '1-3' WHEN decide_hours < 168 THEN '3-7' WHEN decide_hours < 720 THEN '7-30' ELSE '30+' END AS b, COUNT(*) AS n
			FROM $t WHERE action IN ($conv) AND decide_hours IS NOT NULL AND created_at >= %s GROUP BY b", $from ) );
		$avg = $wpdb->get_row( $wpdb->prepare(
			"SELECT AVG(pages_viewed) AS pages, AVG(visit_no) AS visits, COUNT(*) AS n FROM $t WHERE action IN ($conv) AND visit_no IS NOT NULL AND created_at >= %s", $from ) );

		$v = array( '1' => 0, '2' => 0, '3-5' => 0, '6+' => 0 );
		foreach ( (array) $visit as $r ) $v[ $r->b ] = (int) $r->n;
		$d = array( '0' => 0, '1-3' => 0, '3-7' => 0, '7-30' => 0, '30+' => 0 );
		foreach ( (array) $decide as $r ) $d[ $r->b ] = (int) $r->n;

		return array( 'visit' => $v, 'decide' => $d, 'avg_pages' => $avg ? round( (float) $avg->pages, 1 ) : 0, 'avg_visits' => $avg ? round( (float) $avg->visits, 1 ) : 0, 'n' => $avg ? (int) $avg->n : 0 );
	}

	/** Nguồn đầu tiên (lần đầu biết tới web) × nguồn cuối (lúc liên hệ) */
	public static function touch_matrix( $from ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare(
			"SELECT SUBSTRING_INDEX( first_touch, '|', 1 ) AS first_src, source AS last_src, COUNT(*) AS n
			FROM " . self::table() . " WHERE action IN (" . self::conv_in_sql() . ") AND first_touch <> '' AND created_at >= %s
			GROUP BY first_src, last_src ORDER BY n DESC LIMIT 20", $from ) );
	}

	/** Lead theo loại yêu cầu (báo giá / trả góp / lái thử / gọi / Zalo) và theo xe */
	public static function leads_by_type( $from ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare(
			"SELECT CASE WHEN lead_type <> '' THEN lead_type ELSE action END AS k, COUNT(*) AS n,
				SUM( CASE WHEN lead_status = 'won' THEN 1 ELSE 0 END ) AS won
			FROM " . self::table() . " WHERE action IN (" . self::conv_in_sql() . ") AND created_at >= %s GROUP BY k ORDER BY n DESC", $from ) );
	}

	public static function leads_by_item( $from, $limit = 10 ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare(
			"SELECT item, COUNT(*) AS n, SUM( CASE WHEN lead_status = 'won' THEN 1 ELSE 0 END ) AS won
			FROM " . self::table() . " WHERE action IN (" . self::conv_in_sql() . ") AND item <> '' AND created_at >= %s GROUP BY item ORDER BY n DESC LIMIT %d", $from, $limit ) );
	}

	/** Theo ngày: lượt vào từ Google Ads, lượt nghi vấn, lead từ Google Ads */
	public static function ads_daily( $from ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare(
			"SELECT DATE(created_at) AS d,
				SUM( CASE WHEN action = 'visit' THEN hit_count ELSE 0 END ) AS visits,
				SUM( CASE WHEN action = 'visit' AND ( risk_flags <> '' OR " . self::frequent_ip_sql() . " ) THEN hit_count ELSE 0 END ) AS flagged,
				SUM( CASE WHEN action IN (" . self::conv_in_sql() . ") THEN 1 ELSE 0 END ) AS leads
			FROM " . self::table() . " WHERE source = 'Google Ads' AND created_at >= %s GROUP BY d ORDER BY d", $from ) );
	}

	/** Quảng cáo theo thiết bị */
	public static function ads_by_device( $from ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare(
			"SELECT device,
				SUM( CASE WHEN action = 'visit' THEN hit_count ELSE 0 END ) AS visits,
				SUM( CASE WHEN action IN (" . self::conv_in_sql() . ") THEN 1 ELSE 0 END ) AS leads,
				SUM( CASE WHEN risk_flags <> '' THEN 1 ELSE 0 END ) AS flagged
			FROM " . self::table() . " WHERE source = 'Google Ads' AND created_at >= %s GROUP BY device ORDER BY visits DESC", $from ) );
	}

	/** Hiệu quả chặn IP: lượt vào từ quảng cáo trước / sau thời điểm chặn */
	public static function blocked_ip_effect( $blocked ) {
		global $wpdb;
		$out = array();
		foreach ( (array) $blocked as $ip => $b ) {
			$at = wp_date( 'Y-m-d H:i:s', (int) ( $b['blocked_at'] ?? 0 ) );
			$r  = $wpdb->get_row( $wpdb->prepare(
				"SELECT SUM( CASE WHEN created_at < %s THEN hit_count ELSE 0 END ) AS before_n,
					SUM( CASE WHEN created_at >= %s THEN hit_count ELSE 0 END ) AS after_n,
					MAX( created_at ) AS last_seen
				FROM " . self::table() . " WHERE ip = %s AND action = 'visit' AND source = 'Google Ads'", $at, $at, $ip ) );
			$out[] = array( 'ip' => $ip, 'blocked_at' => (int) ( $b['blocked_at'] ?? 0 ), 'before' => (int) ( $r->before_n ?? 0 ), 'after' => (int) ( $r->after_n ?? 0 ), 'last_seen' => $r->last_seen ?? '' );
		}
		usort( $out, function( $a, $b ) { return $b['blocked_at'] <=> $a['blocked_at']; } );
		return $out;
	}

	public static function delete_all() {
		global $wpdb;
		$wpdb->query( 'TRUNCATE TABLE ' . self::table() );
	}

	// ============================================================
	// TỰ XOÁ / ẨN DANH THEO HẠN LƯU TRỮ (WP-Cron hằng ngày)
	// ============================================================

	public static function get_retention_days() {
		return max( 0, (int) get_option( self::RETENTION_OPTION, 180 ) );
	}

	/**
	 * Quá hạn lưu trữ:
	 *  - Lượt Visit: xoá hẳn.
	 *  - Lead (Gọi/Zalo/Form/Click): mặc định GIỮ để còn thống kê hiệu quả, nhưng ẩn danh IP
	 *    (123.45.67.89 → 123.45.67.0), xoá device_id, gclid, referrer. Tắt "Giữ thống kê" thì xoá hẳn.
	 * Trả về mảng số dòng đã xoá / đã ẩn danh.
	 */
	public static function run_cleanup() {
		global $wpdb;
		$days = self::get_retention_days();
		if ( $days <= 0 ) return array( 'deleted' => 0, 'anonymized' => 0 );

		$t       = self::table();
		$cutoff  = self::now( -$days * DAY_IN_SECONDS );
		$keep    = get_option( self::RETENTION_KEEP_OPTION, '1' ) === '1';
		$deleted = 0;

		$delete_where = $keep
			? $wpdb->prepare( "created_at < %s AND action = 'visit'", $cutoff )
			: $wpdb->prepare( 'created_at < %s', $cutoff );

		// Xoá theo lô để không khoá bảng lâu trên hosting yếu
		do {
			$n = (int) $wpdb->query( "DELETE FROM $t WHERE $delete_where LIMIT 5000" );
			$deleted += $n;
		} while ( $n === 5000 );

		$anonymized = 0;
		if ( $keep ) {
			$anonymized = (int) $wpdb->query( $wpdb->prepare(
				"UPDATE $t SET
					ip = CASE WHEN ip LIKE '%%:%%' THEN CONCAT( SUBSTRING_INDEX( ip, ':', 3 ), '::' ) ELSE CONCAT( SUBSTRING_INDEX( ip, '.', 3 ), '.0' ) END,
					device_id = '', gclid = '', referrer = '', anonymized = 1
				WHERE created_at < %s AND anonymized = 0",
				$cutoff
			) );
		}

		// Dọn bản đồ thiết bị → IP: bỏ thiết bị lâu hơn hạn lưu trữ không hoạt động
		$map = get_option( Vinhxd_GA4_Internal_Tracking::DEVICE_MAP_OPTION, array() );
		if ( is_array( $map ) && $map ) {
			$min_ts = time() - $days * DAY_IN_SECONDS;
			foreach ( $map as $dev => $entries ) {
				$entries = array_values( array_filter( (array) $entries, function( $e ) use ( $min_ts ) { return (int) ( $e['ts'] ?? 0 ) >= $min_ts; } ) );
				if ( $entries ) $map[ $dev ] = $entries; else unset( $map[ $dev ] );
			}
			update_option( Vinhxd_GA4_Internal_Tracking::DEVICE_MAP_OPTION, $map, false );
		}

		update_option( 'vinhxd_ga4_log_cleanup_last', array( 'time' => time(), 'deleted' => $deleted, 'anonymized' => $anonymized ), false );
		return array( 'deleted' => $deleted, 'anonymized' => $anonymized );
	}

	public static function maybe_schedule_cleanup() {
		if ( ! wp_next_scheduled( self::CLEANUP_CRON ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CLEANUP_CRON );
		}
	}

	// ============================================================
	// CHUYỂN DỮ LIỆU TỪ FILE CSV CŨ (chạy dần theo lô khi vào wp-admin)
	// ============================================================

	public static function migration_done() {
		return get_option( self::MIGRATE_OPTION, '' ) === 'done';
	}

	/**
	 * Đọc tiếp tối đa $max_lines dòng từ file CSV cũ và chèn vào bảng. Ghi nhớ vị trí đọc (byte offset)
	 * để lần sau đọc tiếp - không bị trùng, không bị timeout với file lớn. Đọc hết thì đổi tên file
	 * thành *-da-chuyen-sang-db.csv (giữ làm bản sao lưu, thư mục vẫn được chặn truy cập).
	 * Trả về số dòng đã chèn, hoặc -1 nếu đã xong.
	 */
	public static function migrate_csv_batch( $max_lines = 2000 ) {
		global $wpdb;
		if ( self::migration_done() ) return -1;

		$file = Vinhxd_GA4_Internal_Tracking::get_log_file();
		if ( ! file_exists( $file ) ) {
			update_option( self::MIGRATE_OPTION, 'done', false );
			return -1;
		}

		$offset = (int) get_option( self::MIGRATE_OPTION, 0 );
		$fh     = @fopen( $file, 'r' );
		if ( ! $fh ) return 0;
		if ( $offset > 0 ) fseek( $fh, $offset ); else fgets( $fh ); // bỏ dòng tiêu đề

		$label_to_action = array_flip( self::ACTIONS );
		$t       = self::table();
		$values  = array();
		$params  = array();
		$read    = 0;
		$eof     = false;
		$cols    = '(created_at,updated_at,ip,action,keyword,device,source,hit_count,referrer,destination_url,conversion_name,source_page,device_id,risk_flags,lead_status)';

		$flush = function() use ( &$values, &$params, $wpdb, $t, $cols ) {
			if ( ! $values ) return;
			$wpdb->query( $wpdb->prepare( "INSERT INTO $t $cols VALUES " . implode( ',', $values ), $params ) );
			$values = array();
			$params = array();
		};

		while ( $read < $max_lines ) {
			$line = fgets( $fh );
			if ( false === $line ) { $eof = true; break; }
			$read++;
			if ( trim( $line ) === '' ) continue;

			$c = str_getcsv( $line );
			if ( count( $c ) < 7 || ! strtotime( $c[0] ) ) continue;
			while ( count( $c ) < 13 ) $c[] = '';

			$action = $label_to_action[ $c[2] ] ?? 'visit';
			$values[] = '(%s,%s,%s,%s,%s,%s,%s,%d,%s,%s,%s,%s,%s,%s,%s)';
			array_push( $params,
				date( 'Y-m-d H:i:s', strtotime( $c[0] ) ),
				date( 'Y-m-d H:i:s', strtotime( $c[0] ) ),
				self::cut( $c[1], 45 ), $action, self::cut( $c[3], 255 ), self::cut( $c[4], 20 ), self::cut( $c[5], 50 ),
				max( 1, (int) $c[6] ), self::cut( $c[7], 500 ), self::cut( $c[8], 500 ), self::cut( $c[9], 200 ),
				self::cut( $c[10], 500 ), self::cut( $c[11], 64 ), self::cut( $c[12], 255 ), 'new'
			);
			if ( count( $values ) >= 200 ) $flush();
		}
		$flush();

		if ( $eof ) {
			fclose( $fh );
			@rename( $file, preg_replace( '/\.csv$/', '-da-chuyen-sang-db.csv', $file ) );
			update_option( self::MIGRATE_OPTION, 'done', false );
		} else {
			update_option( self::MIGRATE_OPTION, ftell( $fh ), false );
			fclose( $fh );
		}
		return $read;
	}

	/** Hook admin_init: mỗi lần vào wp-admin chuyển thêm 1 lô (thường chỉ 1-2 lần là xong) */
	public static function maybe_migrate() {
		if ( self::migration_done() || wp_doing_ajax() ) return;
		self::migrate_csv_batch( 3000 );
	}
}

add_action( Vinhxd_GA4_Log_Store::CLEANUP_CRON, array( 'Vinhxd_GA4_Log_Store', 'run_cleanup' ) );
add_action( 'admin_init', array( 'Vinhxd_GA4_Log_Store', 'maybe_migrate' ) );
add_action( 'admin_init', array( 'Vinhxd_GA4_Log_Store', 'maybe_schedule_cleanup' ) );
