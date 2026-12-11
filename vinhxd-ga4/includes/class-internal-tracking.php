<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Theo dõi chuyển đổi NỘI BỘ (độc lập với GA4): ghi log từng lượt click gọi/Zalo/gửi form
 * kèm IP, thiết bị, từ khóa & gclid từ Google Ads.
 *
 * Dùng CHUNG danh sách quy định chuyển đổi với Vinhxd_GA4_Conversion_Tracking
 * (khai báo 1 lần ở trang "Chuyển đổi", áp dụng cho cả GA4 event lẫn log nội bộ này).
 *
 * Cột CSV: datetime,ip,action,keyword,device,source,count,referrer,destination_url,conversion_name,source_page,device_id,risk_flags
 */
class Vinhxd_GA4_Internal_Tracking {

	/** Các class mặc định luôn được theo dõi, kể cả khi chưa khai báo ở trang Chuyển đổi */
	const DEFAULT_CLASSES = array( 'fixzalo', 'fixcall', 'widgetcall', 'widgetform', 'kmform', 'footcall', 'ctacall' );
	const MANUAL_IP_EXCLUDE_OPTION = 'vinhxd_ga4_manual_ip_exclude';

	// ============================================================
	// DANH SÁCH IP LOẠI TRỪ THỦ CÔNG (Cài đặt → Danh sách IP loại trừ)
	// ============================================================

	/** Trả về mảng các dòng đã nhập (mỗi dòng 1 IP hoặc 1 dải CIDR), đã dọn khoảng trắng/dòng trống */
	public static function get_manual_excluded_ips() {
		$raw = get_option( self::MANUAL_IP_EXCLUDE_OPTION, '' );
		return array_values( array_filter( array_map( 'trim', explode( "\n", $raw ) ) ) );
	}

	private static function is_manually_excluded_ip( $ip ) {
		foreach ( self::get_manual_excluded_ips() as $entry ) {
			if ( strpos( $entry, '/' ) !== false ) {
				if ( self::ip_in_cidr( $ip, $entry ) ) return true;
			} elseif ( $entry === $ip ) {
				return true;
			}
		}
		return false;
	}

	// ============================================================
	// CHROME PRIVACY-PRESERVING PREFETCH PROXY (googlezip.net)
	// ============================================================

	/**
	 * Chrome tự động tải trước (prefetch) các link có khả năng cao được bấm khi người dùng xem
	 * kết quả tìm kiếm Google, và giấu IP thật của họ sau proxy dùng chung của Google để bảo vệ
	 * quyền riêng tư. Đây KHÔNG phải click tặc, KHÔNG phải bot xấu - chặn IP này trên Ads vô ích
	 * (IP dùng chung cho rất nhiều người dùng Chrome thật) nên cần loại khỏi log ngay từ đầu.
	 *
	 * Nhận diện qua PTR record (tên miền ngược) luôn có đuôi cố định *.googlezip.net - ổn định
	 * hơn nhiều so với việc tự lưu danh sách IP tĩnh vì dải IP này có thể đổi theo thời gian.
	 * Kết quả cache 7 ngày theo từng IP để không phải tra DNS lặp lại với IP đã gặp.
	 */
	private static function is_google_prefetch_proxy_ip( $ip ) {
		if ( ! $ip ) return false;

		$cache_key = 'vinhxd_ga4_ptr_' . md5( $ip );
		$cached = get_transient( $cache_key );
		if ( $cached !== false ) return $cached === '1';

		$host = @gethostbyaddr( $ip );
		$is_proxy = is_string( $host ) && stripos( $host, '.googlezip.net' ) !== false;

		set_transient( $cache_key, $is_proxy ? '1' : '0', 7 * DAY_IN_SECONDS );
		return $is_proxy;
	}

	/** Lưu bản đồ device_id => danh sách IP đã dùng, để phát hiện 1 thiết bị đổi nhiều IP */
	const DEVICE_MAP_OPTION      = 'vinhxd_ga4_device_ip_map';
	const DEVICE_MAP_MAX_DEVICES = 500;
	const DEVICE_IP_MAX_ENTRIES  = 15;
	const MULTI_IP_WINDOW        = 7 * DAY_IN_SECONDS; // chỉ tính đổi IP trong 7 ngày gần nhất
	const MULTI_IP_THRESHOLD     = 3; // >3 nghĩa là từ 4 IP khác nhau trở lên bị đánh dấu

	public static function get_log_file() {
		$dir = trailingslashit( wp_upload_dir( null, false )['basedir'] ) . 'ip-logs/';
		$key = get_option( self::LOG_FILE_KEY_OPTION, '' );
		if ( ! $key ) {
			$key = strtolower( wp_generate_password( 24, false ) );
			update_option( self::LOG_FILE_KEY_OPTION, $key, false );
		}
		$file = $dir . 'visitors-' . $key . '.csv';

		// Chuyển file log cũ (tên cố định, dễ đoán) sang tên mới - chỉ chạy 1 lần
		$legacy = $dir . 'visitors.csv';
		if ( ! file_exists( $file ) && file_exists( $legacy ) ) @rename( $legacy, $file );

		return $file;
	}

	// ============================================================
	// LỌC BOT
	// ============================================================

	/**
	 * Nhận diện bot/crawler qua User-Agent. Bật/tắt tại Cài đặt.
	 * Lưu ý: phần lớn bot không chạy JavaScript nên không kích hoạt AJAX log,
	 * nhưng log "Visit" chạy phía server thì bot vẫn chạm tới - đây là nơi lọc quan trọng nhất.
	 */
	public static function is_bot() {
		if ( get_option( 'vinhxd_ga4_exclude_bots', '1' ) !== '1' ) return false;

		$ip = self::get_client_ip();

		// Danh sách IP loại trừ thủ công (Cài đặt → Danh sách IP loại trừ) - kiểm tra trước,
		// rẻ (không gọi mạng), cho phép bạn tự loại bất kỳ IP/dải nào ngoài các trường hợp tự động bên dưới.
		if ( $ip && self::is_manually_excluded_ip( $ip ) ) return true;

		// AdsBot của Google (kiểm tra chất lượng trang đích quảng cáo) cố tình giả User-Agent
		// giống trình duyệt thật để đo đúng trải nghiệm người dùng, nên KHÔNG lọc được qua UA -
		// phải đối chiếu bằng dải IP chính thức Google công bố.
		if ( $ip && self::is_google_crawler_ip( $ip ) ) return true;

		$ua = strtolower( $_SERVER['HTTP_USER_AGENT'] ?? '' );
		if ( $ua === '' ) return true; // không có User-Agent => gần như chắc chắn là bot

		$patterns = array(
			'bot', 'crawler', 'spider', 'crawl', 'slurp', 'curl', 'wget', 'python-requests',
			'headlesschrome', 'phantomjs', 'puppeteer', 'playwright', 'scrapy', 'http_request',
			'facebookexternalhit', 'preview', 'monitor', 'uptime', 'pingdom', 'gtmetrix',
			'lighthouse', 'pagespeed', 'ahrefs', 'semrush', 'mj12', 'dotbot', 'petalbot',
			'bytespider', 'applebot', 'yandex', 'baiduspider', 'sogou', 'archive.org',
		);

		foreach ( $patterns as $p ) {
			if ( strpos( $ua, $p ) !== false ) return true;
		}
		return false;
	}

	/** Dải IP chính thức của Cloudflare (https://www.cloudflare.com/ips/) - có thể bổ sung qua filter 'vinhxd_ga4_cloudflare_ranges' */
	const CLOUDFLARE_RANGES = array(
		'173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18',
		'108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17',
		'162.158.0.0/15', '104.16.0.0/13', '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
		'2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32',
		'2a06:98c0::/29', '2c0f:f248::/32',
	);
	const TRUSTED_PROXIES_OPTION = 'vinhxd_ga4_trusted_proxies';

	public static function is_cloudflare_ip( $ip ) {
		foreach ( (array) apply_filters( 'vinhxd_ga4_cloudflare_ranges', self::CLOUDFLARE_RANGES ) as $cidr ) {
			if ( self::ip_in_cidr( $ip, $cidr ) ) return true;
		}
		return false;
	}

	/** Danh sách proxy tin cậy do admin khai báo (Cài đặt → Proxy tin cậy) */
	public static function get_trusted_proxies() {
		$raw = (string) get_option( self::TRUSTED_PROXIES_OPTION, '' );
		return array_values( array_filter( array_map( 'trim', explode( "\n", $raw ) ) ) );
	}

	/**
	 * Proxy tin cậy = IP nội bộ/loopback (reverse proxy chạy cùng máy chủ: Nginx → Apache, Docker...)
	 * hoặc IP/dải admin tự khai báo. Chỉ khi request đi qua proxy tin cậy mới đọc X-Forwarded-For.
	 */
	public static function is_trusted_proxy( $ip ) {
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) ) return false;
		if ( false === filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) return true;
		foreach ( self::get_trusted_proxies() as $entry ) {
			if ( self::ip_in_cidr( $ip, $entry ) ) return true;
		}
		return false;
	}

	/**
	 * Lấy IP thật của khách - dùng chung cho is_bot() và get_visitor_details().
	 *
	 * BẢO MẬT: các header CF-Connecting-IP / X-Forwarded-For do trình duyệt tự gửi được, nên KHÔNG được tin
	 * vô điều kiện (nếu tin, kẻ xấu ghi IP của người khác vào log → bấm "Chặn IP" là chặn nhầm khách thật,
	 * hoặc giả IP Googlebot để né bộ lọc). Quy tắc:
	 *  - CF-Connecting-IP: chỉ dùng khi kết nối thật (REMOTE_ADDR) đến từ dải IP Cloudflare.
	 *  - X-Forwarded-For: chỉ dùng khi REMOTE_ADDR là proxy tin cậy; đọc từ PHẢI sang TRÁI, bỏ qua các
	 *    hop là proxy tin cậy/Cloudflare, lấy hop đầu tiên không tin cậy (phần bên trái do client tự ghi, không tin).
	 *  - Còn lại: dùng REMOTE_ADDR.
	 */
	public static function get_client_ip() {
		$remote = isset( $_SERVER['REMOTE_ADDR'] ) ? trim( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		if ( ! filter_var( $remote, FILTER_VALIDATE_IP ) ) return '';

		$ip = $remote;

		if ( ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) && self::is_cloudflare_ip( $remote ) ) {
			$cf = trim( wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) );
			if ( filter_var( $cf, FILTER_VALIDATE_IP ) ) $ip = $cf;
		} elseif ( ! empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) && self::is_trusted_proxy( $remote ) ) {
			$chain = array_reverse( array_map( 'trim', explode( ',', wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) ) );
			foreach ( $chain as $hop ) {
				if ( ! filter_var( $hop, FILTER_VALIDATE_IP ) ) break;
				$ip = $hop;
				if ( ! self::is_trusted_proxy( $hop ) && ! self::is_cloudflare_ip( $hop ) ) break;
			}
		}

		return $ip;
	}

	/**
	 * Tải danh sách dải IP chính thức của Google (AdsBot + Googlebot), cache 24h.
	 * Nguồn: https://developers.google.com/search/docs/crawling-indexing/google-special-case-crawlers
	 */
	const GOOGLE_RANGES_OPTION = 'vinhxd_ga4_google_ranges';
	const GOOGLE_RANGES_CRON   = 'vinhxd_ga4_refresh_google_ranges';

	/**
	 * Chỉ ĐỌC danh sách đã lưu - không bao giờ gọi mạng trên request của khách (bản cũ có thể bắt khách
	 * chờ tới 20 giây khi cache hết hạn). Nếu chưa có dữ liệu thì hẹn cron tải ngay ở nền.
	 */
	private static function get_google_crawler_ranges() {
		static $ranges = null;
		if ( null !== $ranges ) return $ranges;

		$stored = get_option( self::GOOGLE_RANGES_OPTION, array() );
		$ranges = ( is_array( $stored ) && ! empty( $stored['ranges'] ) ) ? $stored['ranges'] : array();

		$last_try = is_array( $stored ) ? (int) ( $stored['attempted'] ?? 0 ) : 0;
		if ( empty( $ranges ) && time() - $last_try > HOUR_IN_SECONDS && ! wp_next_scheduled( self::GOOGLE_RANGES_CRON . '_once' ) ) {
			wp_schedule_single_event( time(), self::GOOGLE_RANGES_CRON . '_once' );
		}
		return $ranges;
	}

	/** Chạy bằng WP-Cron (hằng ngày + 1 lần khi chưa có dữ liệu): tải dải IP chính thức của Google */
	public static function refresh_google_crawler_ranges() {

		$urls = array(
			'https://developers.google.com/static/search/apis/ipranges/special-crawlers.json', // AdsBot & các crawler đặc biệt khác
			'https://developers.google.com/static/search/apis/ipranges/googlebot.json',          // Googlebot thông thường
		);

		$ranges = array();
		foreach ( $urls as $url ) {
			$response = wp_remote_get( $url, array( 'timeout' => 10 ) );
			if ( is_wp_error( $response ) ) continue;

			$data = json_decode( wp_remote_retrieve_body( $response ), true );
			if ( empty( $data['prefixes'] ) ) continue;

			foreach ( $data['prefixes'] as $p ) {
				if ( ! empty( $p['ipv4Prefix'] ) ) $ranges[] = $p['ipv4Prefix'];
				if ( ! empty( $p['ipv6Prefix'] ) ) $ranges[] = $p['ipv6Prefix'];
			}
		}

		// Tải lỗi (VD hosting chặn mạng ra ngoài) thì GIỮ danh sách cũ, chỉ ghi lại thời điểm thử
		// (để request của khách không hẹn cron tải lại liên tục - chờ ít nhất 1 tiếng mới thử lại)
		$stored = get_option( self::GOOGLE_RANGES_OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		if ( ! empty( $ranges ) ) {
			$stored['ranges']  = array_values( array_unique( $ranges ) );
			$stored['updated'] = time();
		}
		$stored['attempted'] = time();
		update_option( self::GOOGLE_RANGES_OPTION, $stored, false );
		return $ranges;
	}

	public static function maybe_schedule_cron() {
		if ( ! wp_next_scheduled( self::GOOGLE_RANGES_CRON ) ) {
			wp_schedule_event( time() + 60, 'daily', self::GOOGLE_RANGES_CRON );
		}
	}

	/** Kiểm tra 1 IP có nằm trong dải CIDR cho trước không (hỗ trợ cả IPv4 và IPv6) */
	private static function ip_in_cidr( $ip, $cidr ) {
		if ( strpos( $cidr, '/' ) === false ) return $ip === $cidr;
		list( $subnet, $mask ) = explode( '/', $cidr );
		$mask = (int) $mask;

		if ( strpos( $cidr, ':' ) !== false ) { // IPv6
			$ip_bin = @inet_pton( $ip );
			$subnet_bin = @inet_pton( $subnet );
			if ( $ip_bin === false || $subnet_bin === false ) return false;

			$bytes = intdiv( $mask, 8 );
			$bits  = $mask % 8;
			if ( substr( $ip_bin, 0, $bytes ) !== substr( $subnet_bin, 0, $bytes ) ) return false;
			if ( $bits === 0 ) return true;

			$mask_byte = ( 0xFF << ( 8 - $bits ) ) & 0xFF;
			return ( ord( $ip_bin[ $bytes ] ) & $mask_byte ) === ( ord( $subnet_bin[ $bytes ] ) & $mask_byte );
		}

		// IPv4
		if ( strpos( $ip, '.' ) === false ) return false; // IP thật là IPv6 nhưng dải là IPv4 -> chắc chắn không khớp
		$ip_long = ip2long( $ip );
		$subnet_long = ip2long( $subnet );
		if ( $ip_long === false || $subnet_long === false ) return false;

		$mask_long = $mask === 0 ? 0 : ( ~0 << ( 32 - $mask ) ) & 0xFFFFFFFF;
		return ( $ip_long & $mask_long ) === ( $subnet_long & $mask_long );
	}

	public static function is_google_crawler_ip( $ip ) {
		foreach ( self::get_google_crawler_ranges() as $cidr ) {
			if ( self::ip_in_cidr( $ip, $cidr ) ) return true;
		}
		return false;
	}

	// ============================================================
	// THÔNG TIN KHÁCH TRUY CẬP
	// ============================================================

	public static function get_visitor_details() {
		$ip = self::get_client_ip();

		$ua = strtolower( $_SERVER['HTTP_USER_AGENT'] ?? '' );
		$device = ( strpos( $ua, 'mobile' ) !== false || strpos( $ua, 'android' ) !== false )
			? 'Mobile'
			: ( ( strpos( $ua, 'ipad' ) !== false || strpos( $ua, 'tablet' ) !== false ) ? 'Tablet' : 'Desktop' );

		// Cookie do trình duyệt gửi lên => luôn sanitize + giới hạn độ dài (bản cũ dùng thô, gây vỡ cột CSV)
		$kw = ! empty( $_GET['keyword'] )
			? self::clean_text( urldecode( wp_unslash( $_GET['keyword'] ) ), 200 )
			: ( ! empty( $_COOKIE['ga_keyword'] ) ? self::clean_text( wp_unslash( $_COOKIE['ga_keyword'] ), 200 ) : '' );
		if ( $kw === '' ) $kw = '(không có)';
		$gclid = ! empty( $_GET['gclid'] )
			? self::clean_text( wp_unslash( $_GET['gclid'] ), 255 )
			: ( ! empty( $_COOKIE['ga_gclid'] ) ? self::clean_text( wp_unslash( $_COOKIE['ga_gclid'] ), 255 ) : '' );

		return array(
			'ip'      => sanitize_text_field( $ip ),
			'device'  => $device,
			'keyword' => $kw,
			'gclid'   => $gclid,
			'source'  => self::detect_source( $gclid, $kw ),
		);
	}

	/**
	 * Xác định nguồn truy cập: Google Ads / Facebook / Zalo / Tự nhiên.
	 * Ưu tiên gclid & keyword (dấu hiệu chắc chắn của Google Ads), sau đó mới xét referrer.
	 * Referrer được lưu vào cookie để giữ được nguồn gốc xuyên suốt phiên,
	 * vì khi khách click sang trang thứ 2 thì referrer sẽ trở thành chính domain của mình.
	 */
	public static function detect_source( $gclid = '', $keyword = '' ) {
		if ( ! empty( $gclid ) || ( $keyword && $keyword !== '(không có)' ) || ! empty( $_GET['gbraid'] ) || ! empty( $_GET['wbraid'] ) ) {
			return 'Google Ads';
		}
		if ( ! empty( $_GET['fbclid'] ) ) return 'Facebook';

		$ref = $_COOKIE['ga_referrer'] ?? ( $_SERVER['HTTP_REFERER'] ?? '' );
		$ref = strtolower( esc_url_raw( wp_unslash( (string) $ref ) ) );

		if ( $ref ) {
			$host = wp_parse_url( $ref, PHP_URL_HOST ) ?: '';
			// Bỏ qua nếu referrer là chính site này (điều hướng nội bộ)
			$self_host = wp_parse_url( home_url(), PHP_URL_HOST ) ?: '';
			if ( $host && $host !== $self_host ) {
				if ( strpos( $host, 'facebook.' ) !== false || strpos( $host, 'fb.com' ) !== false || strpos( $host, 'fb.watch' ) !== false || strpos( $host, 'instagram.' ) !== false ) {
					return 'Facebook';
				}
				if ( strpos( $host, 'zalo.' ) !== false ) {
					return 'Zalo';
				}
				if ( strpos( $host, 'google.' ) !== false ) {
					return 'Google (tự nhiên)';
				}
			}
		}

		return 'Tự nhiên/Khác';
	}

	// ============================================================
	// QUY ĐỊNH CHUYỂN ĐỔI DÙNG CHUNG
	// ============================================================

	/**
	 * Lấy danh sách selector cần theo dõi ở frontend = quy định chuyển đổi của XD Analytics
	 * + các class mặc định. Trả về dạng ['selector' => ..., 'label' => ...]
	 */
	public static function get_tracked_rules() {
		$rules = array();

		foreach ( Vinhxd_GA4_Conversion_Tracking::get_conversions() as $c ) {
			$rules[] = array(
				'selector' => $c['selector'],
				'label'    => $c['label'],
			);
		}

		// Bổ sung class mặc định nếu chưa được khai báo
		$declared = array_map( function( $r ) { return ltrim( trim( $r['selector'] ), '.#' ); }, $rules );
		foreach ( self::DEFAULT_CLASSES as $cls ) {
			if ( ! in_array( $cls, $declared, true ) ) {
				$rules[] = array( 'selector' => '.' . $cls, 'label' => '' );
			}
		}

		return $rules;
	}

	/**
	 * Đổi selector thành tên chuyển đổi thân thiện. Nếu chưa đặt tên thì trả lại chính selector.
	 */
	public static function resolve_conversion_name( $selector ) {
		static $rules = null;
		if ( empty( $selector ) ) return '';
		if ( null === $rules ) $rules = self::get_tracked_rules();

		foreach ( $rules as $rule ) {
			if ( trim( $rule['selector'] ) === trim( $selector ) ) {
				return $rule['label'] ?: $selector;
			}
		}
		return $selector;
	}

	// ============================================================
	// THEO DÕI THIẾT BỊ (DEVICE ID) & PHÁT HIỆN NGHI VẤN
	// ============================================================

	/**
	 * Ghi nhận 1 thiết bị (device_id, bền qua localStorage+cookie ở trình duyệt) vừa xuất hiện với IP nào.
	 * Gọi ở MỌI lượt tải trang (không chỉ lúc chuyển đổi) để có đủ dữ liệu phát hiện đổi IP.
	 */
	public static function record_device_ip( $device_id, $ip ) {
		if ( empty( $device_id ) || empty( $ip ) ) return;

		$map = get_option( self::DEVICE_MAP_OPTION, array() );
		if ( ! is_array( $map ) ) $map = array();
		if ( ! isset( $map[ $device_id ] ) ) $map[ $device_id ] = array();

		$found = false;
		foreach ( $map[ $device_id ] as &$entry ) {
			if ( $entry['ip'] === $ip ) {
				// Đã ghi nhận IP này trong 1 giờ qua => bỏ qua, không ghi DB (bản cũ ghi lại ở MỌI lượt xem trang)
				if ( time() - (int) $entry['ts'] < HOUR_IN_SECONDS ) { unset( $entry ); return; }
				$entry['ts'] = time(); $found = true; break;
			}
		}
		unset( $entry );
		if ( ! $found ) $map[ $device_id ][] = array( 'ip' => $ip, 'ts' => time() );

		// Giới hạn số IP lưu cho mỗi thiết bị
		if ( count( $map[ $device_id ] ) > self::DEVICE_IP_MAX_ENTRIES ) {
			usort( $map[ $device_id ], function( $a, $b ) { return $a['ts'] <=> $b['ts']; } );
			$map[ $device_id ] = array_slice( $map[ $device_id ], -1 * self::DEVICE_IP_MAX_ENTRIES );
		}

		// Giới hạn tổng số thiết bị theo dõi (loại bớt thiết bị lâu không hoạt động)
		if ( count( $map ) > self::DEVICE_MAP_MAX_DEVICES ) {
			uasort( $map, function( $a, $b ) {
				$a_last = ! empty( $a ) ? end( $a )['ts'] : 0;
				$b_last = ! empty( $b ) ? end( $b )['ts'] : 0;
				return $a_last <=> $b_last;
			} );
			$map = array_slice( $map, -1 * self::DEVICE_MAP_MAX_DEVICES, null, true );
		}

		update_option( self::DEVICE_MAP_OPTION, $map, false );
	}

	/** Đếm số IP khác nhau mà 1 thiết bị đã dùng trong khoảng MULTI_IP_WINDOW gần nhất */
	public static function count_distinct_ips( $device_id ) {
		if ( empty( $device_id ) ) return 0;
		$map = get_option( self::DEVICE_MAP_OPTION, array() );
		if ( empty( $map[ $device_id ] ) ) return 0;

		$cutoff = time() - self::MULTI_IP_WINDOW;
		$ips = array();
		foreach ( $map[ $device_id ] as $entry ) {
			if ( $entry['ts'] >= $cutoff ) $ips[ $entry['ip'] ] = true;
		}
		return count( $ips );
	}

	/**
	 * Tính danh sách "cờ nghi vấn" cho 1 lượt chuyển đổi, dựa trên các tín hiệu thu được từ trình duyệt.
	 * $args: device_id, webdriver (bool), time_to_click (int mili-giây|null), had_interaction (bool|null)
	 */
	public static function compute_risk_flags( $args ) {
		$flags = array();

		if ( ! empty( $args['webdriver'] ) ) {
			$flags[] = 'webdriver';
		}

		if ( ! empty( $args['device_id'] ) ) {
			$distinct = self::count_distinct_ips( $args['device_id'] );
			if ( $distinct > self::MULTI_IP_THRESHOLD ) {
				$flags[] = 'multi_ip:' . $distinct;
			}
		}

		if ( isset( $args['time_to_click'] ) && $args['time_to_click'] !== null && $args['time_to_click'] >= 0 && $args['time_to_click'] < 3000 ) {
			$flags[] = 'fast_click:' . round( $args['time_to_click'] / 1000, 1 );
		}

		if ( array_key_exists( 'had_interaction', $args ) && $args['had_interaction'] === false ) {
			$flags[] = 'no_interaction';
		}

		return $flags;
	}

	/** Render badge nghi vấn cho 1 dòng log, kèm tooltip giải thích lý do */
	private static function render_risk_badges( $risk_flags_str ) {
		$risk_flags_str = trim( (string) $risk_flags_str );
		if ( $risk_flags_str === '' ) return '<span class="risk-empty">—</span>';

		$html = '';
		foreach ( explode( '|', $risk_flags_str ) as $f ) {
			if ( strpos( $f, 'webdriver' ) === 0 ) {
				$html .= '<span class="risk-badge risk-high" title="navigator.webdriver = true: trình duyệt đang bị điều khiển bởi công cụ tự động (Selenium/Puppeteer/Playwright) - gần như chắc chắn là bot.">🤖 Bot tool</span>';
			} elseif ( strpos( $f, 'multi_ip:' ) === 0 ) {
				$count = str_replace( 'multi_ip:', '', $f );
				$html .= '<span class="risk-badge risk-mid" title="Cùng 1 thiết bị (trình duyệt) nhưng đã đổi qua ' . esc_attr( $count ) . ' IP khác nhau trong 7 ngày qua.">🌐 ' . esc_html( $count ) . ' IP</span>';
			} elseif ( strpos( $f, 'fast_click:' ) === 0 ) {
				$sec = str_replace( 'fast_click:', '', $f );
				$html .= '<span class="risk-badge risk-mid" title="Click chỉ ' . esc_attr( $sec ) . ' giây sau khi vào trang - nhanh bất thường so với người đọc rồi mới quyết định.">⚡ ' . esc_html( $sec ) . 's</span>';
			} elseif ( trim( $f ) === 'no_interaction' ) {
				$html .= '<span class="risk-badge risk-low" title="Không phát hiện cuộn trang / di chuột / chạm trước khi click - dấu hiệu thường gặp ở script tự động.">👆 Không tương tác</span>';
			}
		}
		return $html !== '' ? $html : '<span class="risk-empty">—</span>';
	}

	// ============================================================
	// HELPER: SANITIZE / CSV / COOKIE
	// ============================================================

	/** sanitize_text_field + cắt độ dài (đa byte) */
	public static function clean_text( $value, $max = 255 ) {
		$value = sanitize_text_field( (string) $value );
		return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, $max ) : substr( $value, 0, $max );
	}

	/** device_id do client gửi: chỉ cho phép ký tự an toàn, tối đa 64 ký tự */
	public static function clean_device_id( $value ) {
		$value = preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $value );
		return substr( $value, 0, 64 );
	}

	/**
	 * Dựng 1 dòng CSV an toàn: escape dấu ", bỏ xuống dòng, và chặn "CSV formula injection"
	 * (ô bắt đầu bằng = + @ sẽ bị Excel hiểu là công thức khi mở file).
	 */
	public static function csv_row( $fields ) {
		$out = array();
		foreach ( $fields as $v ) {
			$v = str_replace( array( "\r", "\n" ), ' ', (string) $v );
			if ( $v !== '' && in_array( $v[0], array( '=', '+', '@' ), true ) ) $v = "'" . $v;
			$out[] = '"' . str_replace( '"', '""', $v ) . '"';
		}
		return implode( ',', $out ) . "\n";
	}

	private static function set_cookie( $name, $value, $ttl = DAY_IN_SECONDS ) {
		if ( headers_sent() ) return;
		setcookie( $name, $value, array(
			'expires'  => time() + $ttl,
			'path'     => COOKIEPATH ? COOKIEPATH : '/',
			'secure'   => is_ssl(),
			'httponly' => true,
			'samesite' => 'Lax',
		) );
	}

	// ============================================================
	// FILE LOG: tên file ngẫu nhiên + chặn truy cập trực tiếp
	// ============================================================

	const LOG_FILE_KEY_OPTION = 'vinhxd_ga4_log_file_key';

	/**
	 * Bảo vệ thư mục log: .htaccess hỗ trợ cả Apache 2.2 & 2.4 + index.php chống liệt kê thư mục.
	 * Nginx bỏ qua .htaccess nên tên file log được gắn chuỗi ngẫu nhiên để không đoán được đường dẫn.
	 */
	public static function protect_log_dir( $dir ) {
		if ( ! file_exists( $dir ) ) wp_mkdir_p( $dir );
		$ht = $dir . '.htaccess';
		if ( ! file_exists( $ht ) || trim( (string) @file_get_contents( $ht ) ) === 'Deny from all' ) {
			@file_put_contents( $ht, "<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n\tOrder allow,deny\n\tDeny from all\n</IfModule>\n" );
		}
		if ( ! file_exists( $dir . 'index.php' ) ) {
			@file_put_contents( $dir . 'index.php', "<?php // Silence is golden.\n" );
		}
	}

	// ============================================================
	// GHI LOG
	// ============================================================

	public static function write_log( $type = 'visit', $destination_url = '', $conversion_name = '', $source_page = '', $device_id = '', $risk_flags = array(), $extra = array() ) {
		if ( self::is_bot() ) return;

		$info = self::get_visitor_details();

		// Chrome Prefetch Proxy (googlezip.net) - không phải click tặc, không phải bot xấu,
		// chỉ là Chrome tự tải trước trang khi xem kết quả tìm kiếm. IP dùng chung cho rất
		// nhiều người dùng thật nên không có giá trị ghi log/chặn - loại ngay tại đây.
		if ( self::is_google_prefetch_proxy_ip( $info['ip'] ) ) return;

		// v1.16: nguồn / từ khóa do trình duyệt xác định (nguồn cuối của phiên) chính xác hơn cookie phía server
		foreach ( array( 'source', 'keyword', 'gclid' ) as $k ) {
			if ( ! empty( $extra[ $k ] ) ) { $info[ $k ] = $extra[ $k ]; unset( $extra[ $k ] ); }
		}

		// v1.15: ghi vào bảng database (thay file CSV) - nhanh, không phụ thuộc dung lượng log
		Vinhxd_GA4_Log_Store::log( $extra + array(
			'ip'              => $info['ip'],
			'action'          => $type,
			'keyword'         => $info['keyword'],
			'gclid'           => $info['gclid'],
			'device'          => $info['device'],
			'source'          => $info['source'],
			'referrer'        => isset( $_SERVER['HTTP_REFERER'] ) ? esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : 'Direct',
			'destination_url' => $destination_url,
			'conversion_name' => $conversion_name,
			'source_page'     => $source_page,
			'device_id'       => $device_id,
			'risk_flags'      => $risk_flags,
		) );
	}

	// ============================================================
	// HOOK FRONTEND
	// ============================================================

	/** Lưu cookie keyword/gclid/referrer + ghi log Visit cho khách từ Google Ads + ghi nhận IP theo thiết bị */
	public static function handle_init() {
		if ( is_admin() || ( defined( 'DOING_AJAX' ) && DOING_AJAX ) ) return;
		if ( self::is_bot() ) return;

		if ( ! empty( $_GET['keyword'] ) ) self::set_cookie( 'ga_keyword', self::clean_text( wp_unslash( $_GET['keyword'] ), 200 ) );
		if ( ! empty( $_GET['gclid'] ) )   self::set_cookie( 'ga_gclid',   self::clean_text( wp_unslash( $_GET['gclid'] ), 255 ) );

		// Ghi nhớ referrer gốc của phiên để xác định nguồn Facebook/Zalo về sau
		if ( empty( $_COOKIE['ga_referrer'] ) && ! empty( $_SERVER['HTTP_REFERER'] ) ) {
			$ref  = esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) );
			$host = wp_parse_url( $ref, PHP_URL_HOST ) ?: '';
			$self = wp_parse_url( home_url(), PHP_URL_HOST ) ?: '';
			if ( $host && $host !== $self ) {
				self::set_cookie( 'ga_referrer', substr( $ref, 0, 500 ) );
			}
		}

		// Ghi nhận IP hiện tại của thiết bị (nếu trình duyệt đã có device_id từ lần trước) -
		// đây là nguồn dữ liệu chính để phát hiện "1 thiết bị đổi nhiều IP"
		if ( ! empty( $_COOKIE['vinhxd_device_id'] ) ) {
			self::record_device_ip( self::clean_device_id( wp_unslash( $_COOKIE['vinhxd_device_id'] ) ), self::get_client_ip() );
		}

		if ( ! empty( $_GET['gclid'] ) || ! empty( $_GET['keyword'] ) || ! empty( $_GET['gbraid'] ) || ! empty( $_GET['wbraid'] ) ) {
			$lock = 'ga_v_' . md5( self::get_client_ip() );
			if ( ! get_transient( $lock ) ) {
				set_transient( $lock, 1, 180 );
				self::write_log( 'visit' );
			}
		}
	}

	/** Fluent Forms: ghi nhận lượt gửi form (kèm risk flag nếu thiết bị đã đổi nhiều IP) */
	public static function handle_fluentform_submission( $submission, $formData, $form ) {
		$source_page = isset( $_SERVER['HTTP_REFERER'] ) ? esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : '';
		$device_id   = isset( $_COOKIE['vinhxd_device_id'] ) ? self::clean_device_id( wp_unslash( $_COOKIE['vinhxd_device_id'] ) ) : '';
		$risk_flags  = self::compute_risk_flags( array( 'device_id' => $device_id ) );

		self::write_log( 'form_lead', $source_page, 'Gửi form', $source_page, $device_id, $risk_flags );
	}

	/** Giới hạn số lượt log mỗi IP: tối đa RATE_LIMIT_MAX lượt / RATE_LIMIT_WINDOW giây (chống spam làm phình log) */
	const RATE_LIMIT_MAX    = 30;
	const RATE_LIMIT_WINDOW = 600;

	private static function is_rate_limited( $ip ) {
		if ( ! $ip ) return true;
		$key  = 'vinhxd_ga4_rl_' . md5( $ip );
		$hits = (int) get_transient( $key );
		if ( $hits >= (int) apply_filters( 'vinhxd_ga4_rate_limit_max', self::RATE_LIMIT_MAX ) ) return true;
		set_transient( $key, $hits + 1, self::RATE_LIMIT_WINDOW );
		return false;
	}

	/** AJAX nhận log click từ frontend, kèm các tín hiệu chống gian lận thu được ở trình duyệt */
	public static function handle_ajax_log() {
		if ( self::is_bot() ) wp_send_json_success();

		$type = sanitize_key( wp_unslash( $_POST['type'] ?? '' ) );
		if ( ! in_array( $type, array( 'call', 'zalo', 'click', 'visit', 'lead_enrich' ), true ) ) wp_send_json_success();

		if ( self::is_rate_limited( self::get_client_ip() ) ) wp_send_json_success();

		$destination = isset( $_POST['destination'] ) ? substr( esc_url_raw( wp_unslash( $_POST['destination'] ), array( 'http', 'https', 'tel', 'sms', 'mailto', 'zalo' ) ), 0, 500 ) : '';
		$source_page = isset( $_POST['source_page'] ) ? substr( esc_url_raw( wp_unslash( $_POST['source_page'] ) ), 0, 500 ) : '';
		$selector    = isset( $_POST['selector'] ) ? self::clean_text( wp_unslash( $_POST['selector'] ), 200 ) : '';
		$device_id   = isset( $_POST['device_id'] ) ? self::clean_device_id( wp_unslash( $_POST['device_id'] ) ) : '';
		$webdriver   = isset( $_POST['webdriver'] ) && $_POST['webdriver'] === '1';
		$time_to_click   = isset( $_POST['time_to_click'] ) && $_POST['time_to_click'] !== '' ? (int) $_POST['time_to_click'] : null;
		$had_interaction = isset( $_POST['had_interaction'] ) ? ( $_POST['had_interaction'] === '1' ) : null;
		// Beacon "visit" do script tự gửi (không phải khách bấm) => không xét click nhanh / không tương tác
		if ( $type === 'visit' ) { $time_to_click = null; $had_interaction = null; }

		$conversion_name = $selector ? self::resolve_conversion_name( $selector ) : '';

		if ( $device_id ) {
			self::record_device_ip( $device_id, self::get_client_ip() );
		}

		$risk_flags = self::compute_risk_flags( array(
			'device_id'       => $device_id,
			'webdriver'       => $webdriver,
			'time_to_click'   => $time_to_click,
			'had_interaction' => $had_interaction,
		) );

		$journey = self::parse_journey();

		// Lead VinhXD Ô tô: dòng đã được ghi phía server (hook vinhxd_lead_created) → chỉ bổ sung dữ liệu trình duyệt
		if ( $type === 'lead_enrich' ) {
			$lead_id = isset( $_POST['lead_id'] ) ? (int) $_POST['lead_id'] : 0;
			$payload = $journey + array( 'device_id' => $device_id, 'risk_flags' => $risk_flags );
			if ( $lead_id ) {
				Vinhxd_GA4_Log_Store::enrich_by_ref( 'xd_lead:' . $lead_id, self::get_client_ip(), $payload );
			} else {
				// VinhXD Ô tô 4.0 / Chatbot: trình duyệt không biết mã lead → khớp lead mới nhất cùng IP trong 3 phút
				$ref = sanitize_key( wp_unslash( $_POST['ref'] ?? '' ) );
				Vinhxd_GA4_Log_Store::enrich_latest( $ref === 'vxcb' ? 'vxcb:' : 'xd_lead:', self::get_client_ip(), $payload );
			}
			wp_send_json_success();
		}

		// Beacon "visit": trang được phục vụ từ cache (server không chạy) hoặc bổ sung hành trình cho lượt server đã ghi
		if ( $type === 'visit' ) {
			$journey['no_hit'] = true;
			if ( empty( $journey['source'] ) || $journey['source'] !== 'Google Ads' ) wp_send_json_success(); // chỉ ghi Visit cho khách từ quảng cáo (như bản cũ)
		}

		self::write_log( $type, $destination, $conversion_name, $source_page, $device_id, $risk_flags, $journey );
		wp_send_json_success();
	}

	/** Nguồn hợp lệ (giữ thống nhất với bộ lọc ở trang Nhật ký) */
	const SOURCES = array( 'Google Ads', 'Facebook', 'Zalo', 'TikTok', 'Google (tự nhiên)', 'Tự nhiên/Khác' );

	/**
	 * Hành trình khách do tracking.js gửi kèm (v1.16):
	 * j_src / j_kw / j_click / j_camp : nguồn cuối của phiên (lúc liên hệ)
	 * j_ft     : nguồn đầu tiên khách biết tới web, dạng "Nguồn|từ khóa hoặc chiến dịch"
	 * j_visit  : lần ghé thứ mấy · j_first : thời điểm lần đầu ghé (ms) · j_pages : số trang đã xem trong phiên
	 * j_land   : trang đáp của phiên
	 */
	public static function parse_journey() {
		$g = function( $k, $max = 200 ) { return isset( $_POST[ $k ] ) ? self::clean_text( wp_unslash( $_POST[ $k ] ), $max ) : ''; };
		$out = array();

		$src = $g( 'j_src', 50 );
		if ( $src !== '' ) $out['source'] = in_array( $src, self::SOURCES, true ) ? $src : 'Tự nhiên/Khác';
		if ( $g( 'j_kw' ) !== '' )    $out['keyword']  = $g( 'j_kw' );
		if ( $g( 'j_click', 255 ) !== '' ) $out['gclid'] = $g( 'j_click', 255 );
		if ( $g( 'j_camp', 150 ) !== '' )  $out['campaign'] = $g( 'j_camp', 150 );

		$ft = $g( 'j_ft' );
		if ( $ft !== '' ) {
			$parts = explode( '|', $ft, 2 );
			if ( ! in_array( $parts[0], self::SOURCES, true ) ) $parts[0] = 'Tự nhiên/Khác';
			$out['first_touch'] = implode( '|', $parts );
		}
		if ( isset( $_POST['j_land'] ) ) $out['landing_page'] = substr( esc_url_raw( wp_unslash( $_POST['j_land'] ) ), 0, 500 );

		if ( isset( $_POST['j_visit'] ) && (int) $_POST['j_visit'] > 0 ) $out['visit_no'] = min( 9999, (int) $_POST['j_visit'] );
		if ( isset( $_POST['j_pages'] ) && (int) $_POST['j_pages'] > 0 ) $out['pages_viewed'] = min( 9999, (int) $_POST['j_pages'] );
		if ( ! empty( $_POST['j_first'] ) ) {
			$first = (int) ( (float) $_POST['j_first'] / 1000 );
			if ( $first > 1500000000 && $first <= time() + 60 ) $out['decide_hours'] = (int) floor( max( 0, time() - $first ) / HOUR_IN_SECONDS );
		}
		return $out;
	}

	/** Truyền cấu hình cho script frontend (dùng chung script với phần bắn event GA4) */
	public static function localize_frontend( $handle ) {
		wp_localize_script( $handle, 'vinhxdGA4Internal', array(
			'ajax_url' => admin_url( 'admin-ajax.php' ),
			'rules'    => array_values( self::get_tracked_rules() ),
			'ga4_lead' => get_option( 'vinhxd_ga4_send_generate_lead', '1' ) === '1' ? 1 : 0,
			'host'     => wp_parse_url( home_url(), PHP_URL_HOST ),
		) );
	}

	// ============================================================
	// GIAO DIỆN TRANG NHẬT KÝ CHUYỂN ĐỔI
	// ============================================================

	public static function handle_clear_logs() {
		if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Không có quyền.' );
		check_admin_referer( 'ga_clear_logs_nonce' );

		Vinhxd_GA4_Log_Store::delete_all();

		wp_safe_redirect( admin_url( 'admin.php?page=vinhxd-ga4-logs&cleared=1' ) );
		exit;
	}

	/** Trang Nhật ký chuyển đổi - giao diện nằm ở Vinhxd_GA4_Log_Admin (v1.15) */
	public static function render_admin_page() {
		Vinhxd_GA4_Log_Admin::render();
	}

	public static function render_risk_badges_public( $flags ) {
		return self::render_risk_badges( $flags );
	}

	/** Render ô "Google Ads": nút Chặn IP, hoặc badge nếu đã chặn trước đó */
	public static function render_block_ip_cell( $ip ) {
		$ip = trim( (string) $ip );
		if ( ! $ip || ! filter_var( $ip, FILTER_VALIDATE_IP ) ) return '<span class="risk-empty">—</span>';

		$blocked = self::get_blocked_ips();
		if ( isset( $blocked[ $ip ] ) ) {
			$b = $blocked[ $ip ];
			$level_text = ( $b['level'] ?? 'campaign' ) === 'account' ? 'cấp tài khoản (mọi chiến dịch)' : ( $b['success'] . '/' . $b['total'] . ' chiến dịch' );
			return '<span class="block-badge-done" title="Chặn lúc ' . esc_attr( date_i18n( 'd/m/Y H:i', $b['blocked_at'] ) ) . ' - ' . esc_attr( $level_text ) . '">🚫 Đã chặn</span>';
		}

		return '<button type="button" class="button button-small vinhxd-block-ip-btn" data-ip="' . esc_attr( $ip ) . '">Chặn IP</button><span class="block-ip-result" style="margin-left:6px; font-size:11.5px;"></span>';
	}

	// ============================================================
	// CHẶN IP TRÊN GOOGLE ADS (từ nút "Chặn IP" trong bảng nhật ký)
	// ============================================================

	const BLOCKED_IPS_OPTION = 'vinhxd_ga4_blocked_ips';

	public static function get_blocked_ips() {
		$list = get_option( self::BLOCKED_IPS_OPTION, array() );
		return is_array( $list ) ? $list : array();
	}

	public static function handle_block_ip_ajax() {
		check_ajax_referer( 'vinhxd_block_ip', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Không có quyền.' );

		$ip = isset( $_POST['ip'] ) ? sanitize_text_field( $_POST['ip'] ) : '';
		if ( ! $ip || ! filter_var( $ip, FILTER_VALIDATE_IP ) ) wp_send_json_error( 'Địa chỉ IP không hợp lệ.' );

		$customer_id = get_option( 'vinhxd_ads_customer_id', '' );
		$login_id    = get_option( 'vinhxd_ads_login_customer_id', '' );

		if ( ! $customer_id ) {
			wp_send_json_error( 'Chưa chọn tài khoản Ads cho website này. Vào XD Analytics → Google Ads → Bước 4 để chọn.' );
		}

		$client = Vinhxd_Ads_Settings::get_client();
		if ( ! $client->is_connected() ) {
			wp_send_json_error( 'Chưa kết nối Google Ads. Vào XD Analytics → Google Ads để kết nối.' );
		}

		$result = $client->block_ip_on_active_campaigns( $customer_id, $ip, $login_id );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( $result->get_error_message() );
		}

		$blocked = self::get_blocked_ips();
		$blocked[ $ip ] = array(
			'blocked_at'  => time(),
			'level'       => $result['level'] ?? 'campaign',
			'success'     => $result['success'],
			'total'       => $result['total'],
			'customer_id' => $customer_id,
		);
		update_option( self::BLOCKED_IPS_OPTION, $blocked, false );

		if ( ( $result['level'] ?? '' ) === 'account' ) {
			$message = 'Đã chặn IP ở cấp tài khoản (áp dụng mọi chiến dịch, kể cả tạo sau này).';
		} else {
			$message = 'Đã chặn IP trên ' . $result['success'] . '/' . $result['total'] . ' chiến dịch đang hoạt động.';
		}
		if ( ! empty( $result['failed'] ) ) {
			$message .= ' Lỗi ở: ' . implode( '; ', $result['failed'] );
		}

		wp_send_json_success( array( 'message' => $message, 'total' => $result['total'], 'success_count' => $result['success'] ) );
	}
}

add_action( 'init', array( 'Vinhxd_GA4_Internal_Tracking', 'handle_init' ) );
add_action( 'fluentform/submission_inserted', array( 'Vinhxd_GA4_Internal_Tracking', 'handle_fluentform_submission' ), 10, 3 );
add_action( 'wp_ajax_log_contact_click', array( 'Vinhxd_GA4_Internal_Tracking', 'handle_ajax_log' ) );
add_action( 'wp_ajax_nopriv_log_contact_click', array( 'Vinhxd_GA4_Internal_Tracking', 'handle_ajax_log' ) );
add_action( 'admin_post_vinhxd_ga4_clear_logs', array( 'Vinhxd_GA4_Internal_Tracking', 'handle_clear_logs' ) );
add_action( 'wp_ajax_vinhxd_block_ip', array( 'Vinhxd_GA4_Internal_Tracking', 'handle_block_ip_ajax' ) );
add_action( Vinhxd_GA4_Internal_Tracking::GOOGLE_RANGES_CRON, array( 'Vinhxd_GA4_Internal_Tracking', 'refresh_google_crawler_ranges' ) );
add_action( Vinhxd_GA4_Internal_Tracking::GOOGLE_RANGES_CRON . '_once', array( 'Vinhxd_GA4_Internal_Tracking', 'refresh_google_crawler_ranges' ) );
