<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Nguồn token Google dùng chung cho toàn bộ XD Analytics 1.18+:
 *  1) Ưu tiên kết nối qua cổng XD Connect (cache access token 50 phút, mã hoá bằng wp_salt).
 *  2) Dự phòng cấu hình nâng cao cũ (Service Account JSON cho GA4, OAuth riêng cho Ads)
 *     để các web 1.17 nâng cấp lên 1.18 vẫn chạy bình thường.
 *
 * Tuyệt đối không lưu bí mật Google (client_secret, refresh_token) trong plugin.
 */
class Vinhxd_GA4_Google_Auth {

	const DEFAULT_GATEWAY = 'https://connect.vinhxd.com/wp-json/xdconnect/v1';

	const SCOPE_ADS = 'https://www.googleapis.com/auth/adwords';
	const SCOPE_GA4 = 'https://www.googleapis.com/auth/analytics.readonly';
	const SCOPE_GSC = 'https://www.googleapis.com/auth/webmasters.readonly';

	const OPT_GATEWAY    = 'vinhxd_ga4_xdc_gateway';
	const OPT_SITE_ID    = 'vinhxd_ga4_xdc_site_id';
	const OPT_SECRET     = 'vinhxd_ga4_xdc_site_secret';
	const OPT_CONNECTED  = 'vinhxd_ga4_xdc_connected';
	const OPT_MODE       = 'vinhxd_ga4_xdc_mode'; // oauth | mcc | sa
	const OPT_EMAIL      = 'vinhxd_ga4_xdc_email';
	const OPT_SCOPES     = 'vinhxd_ga4_xdc_scopes';
	const OPT_MCC_LIST   = 'vinhxd_ga4_xdc_mcc_customers';
	const OPT_SA_EMAIL   = 'vinhxd_ga4_xdc_sa_email';
	const OPT_RECONNECT  = 'vinhxd_ga4_xdc_reconnect_required';
	const OPT_LAST_ERROR = 'vinhxd_ga4_xdc_last_error';

	const TRANSIENT_TOKEN       = 'vinhxd_ga4_xdc_access_token';
	const TRANSIENT_REG_SECRET  = 'vinhxd_ga4_xdc_reg_secret';
	const TOKEN_CACHE_SECONDS   = 3000; // 50 phút

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_rest_routes' ) );
		add_action( 'admin_notices', array( __CLASS__, 'render_reconnect_notice' ) );
	}

	/**
	 * Endpoint GET /wp-json/xd-analytics/v1/connect-challenge để cổng xác minh tên miền.
	 */
	public static function register_rest_routes() {
		register_rest_route(
			'xd-analytics/v1',
			'/connect-challenge',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'handle_connect_challenge' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	public static function handle_connect_challenge( WP_REST_Request $request ) {
		$nonce       = sanitize_text_field( (string) $request->get_param( 'nonce' ) );
		$temp_secret = (string) get_transient( self::TRANSIENT_REG_SECRET );

		if ( $nonce === '' || $temp_secret === '' ) {
			return new WP_Error( 'xdc_challenge_unavailable', 'Không có phiên đăng ký đang hoạt động.', array( 'status' => 400 ) );
		}

		return rest_ensure_response(
			array(
				'hmac' => hash_hmac( 'sha256', $nonce, $temp_secret ),
			)
		);
	}

	public static function gateway_url() {
		$custom = trim( (string) get_option( self::OPT_GATEWAY, '' ) );
		$url    = $custom !== '' ? untrailingslashit( $custom ) : self::DEFAULT_GATEWAY;
		return untrailingslashit( (string) apply_filters( 'vinhxd_ga4_connect_gateway_url', $url ) );
	}

	public static function is_registered() {
		return (int) get_option( self::OPT_SITE_ID, 0 ) > 0 && (string) get_option( self::OPT_SECRET, '' ) !== '';
	}

	public static function is_xdc_connected() {
		return self::is_registered() && get_option( self::OPT_CONNECTED, '0' ) === '1';
	}

	public static function is_reconnect_required() {
		return get_option( self::OPT_RECONNECT, '0' ) === '1';
	}

	public static function get_mode() {
		return (string) get_option( self::OPT_MODE, 'oauth' );
	}

	public static function get_connected_email() {
		return (string) get_option( self::OPT_EMAIL, '' );
	}

	public static function get_granted_scopes() {
		$scopes = get_option( self::OPT_SCOPES, array() );
		return is_array( $scopes ) ? $scopes : array();
	}

	public static function has_scope( $scope_uri ) {
		return in_array( $scope_uri, self::get_granted_scopes(), true );
	}

	public static function get_mcc_customers() {
		$list = get_option( self::OPT_MCC_LIST, array() );
		return is_array( $list ) ? $list : array();
	}

	public static function is_ads_mcc_mode() {
		if ( ! self::is_registered() ) {
			return false;
		}
		$customer_id = preg_replace( '/\D/', '', (string) get_option( 'vinhxd_ads_customer_id', '' ) );
		if ( $customer_id === '' ) {
			return false;
		}
		foreach ( self::get_mcc_customers() as $c ) {
			if ( isset( $c['customer_id'] ) && (string) $c['customer_id'] === $customer_id ) {
				return true;
			}
		}
		return false;
	}

	public static function is_sa_mode() {
		return self::is_registered() && self::get_mode() === 'sa';
	}

	/**
	 * Kiểm tra nhanh dịch vụ đã sẵn sàng chưa (XD Connect hoặc cấu hình cũ).
	 */
	public static function is_ga4_ready() {
		$property_id = trim( (string) get_option( 'vinhxd_ga4_property_id', '' ) );
		if ( $property_id === '' ) {
			return false;
		}
		if ( self::is_sa_mode() ) {
			return true;
		}
		if ( self::is_xdc_connected() && self::has_scope( self::SCOPE_GA4 ) && ! self::is_reconnect_required() ) {
			return true;
		}
		return trim( (string) get_option( 'vinhxd_ga4_service_account_json', '' ) ) !== '';
	}

	public static function is_gsc_ready() {
		$site_url = trim( (string) get_option( 'vinhxd_gsc_site_url', '' ) );
		if ( $site_url === '' ) {
			return false;
		}
		if ( self::is_sa_mode() ) {
			return true;
		}
		return self::is_xdc_connected() && self::has_scope( self::SCOPE_GSC ) && ! self::is_reconnect_required();
	}

	public static function is_ads_ready() {
		$customer_id = preg_replace( '/\D/', '', (string) get_option( 'vinhxd_ads_customer_id', '' ) );
		if ( $customer_id === '' ) {
			return false;
		}
		if ( self::is_ads_mcc_mode() ) {
			return true;
		}
		if ( self::is_xdc_connected() && self::has_scope( self::SCOPE_ADS ) && ! self::is_reconnect_required() ) {
			return true;
		}
		return get_option( 'vinhxd_ads_refresh_token', '' ) !== '' && get_option( 'vinhxd_ads_client_id', '' ) !== '' && get_option( 'vinhxd_ads_client_secret', '' ) !== '';
	}

	// ============================================================
	// MÃ HOÁ TRANSIENT CỤC BỘ BẰNG wp_salt()
	// ============================================================

	private static function local_key() {
		return hash( 'sha256', wp_salt( 'auth' ) . '|' . wp_salt( 'secure_auth' ), true );
	}

	private static function encrypt_local( $plaintext ) {
		$key = self::local_key();
		if ( function_exists( 'sodium_crypto_secretbox' ) ) {
			$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			return 's1:' . base64_encode( $nonce . sodium_crypto_secretbox( (string) $plaintext, $nonce, $key ) );
		}
		$iv  = random_bytes( 16 );
		$ct  = openssl_encrypt( (string) $plaintext, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv );
		$mac = hash_hmac( 'sha256', $iv . $ct, $key, true );
		return 'o1:' . base64_encode( $iv . $mac . $ct );
	}

	private static function decrypt_local( $encoded ) {
		$encoded = (string) $encoded;
		$key     = self::local_key();
		if ( strpos( $encoded, 's1:' ) === 0 && function_exists( 'sodium_crypto_secretbox_open' ) ) {
			$raw = base64_decode( substr( $encoded, 3 ), true );
			if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
				return '';
			}
			$nonce = substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			$ct    = substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			$pt    = sodium_crypto_secretbox_open( $ct, $nonce, $key );
			return false === $pt ? '' : $pt;
		}
		if ( strpos( $encoded, 'o1:' ) === 0 ) {
			$raw = base64_decode( substr( $encoded, 3 ), true );
			if ( false === $raw || strlen( $raw ) <= 48 ) {
				return '';
			}
			$iv  = substr( $raw, 0, 16 );
			$mac = substr( $raw, 16, 32 );
			$ct  = substr( $raw, 48 );
			if ( ! hash_equals( hash_hmac( 'sha256', $iv . $ct, $key, true ), $mac ) ) {
				return '';
			}
			$pt = openssl_decrypt( $ct, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv );
			return false === $pt ? '' : $pt;
		}
		return '';
	}

	// ============================================================
	// KÝ & GỌI REST API CỔNG XD CONNECT
	// ============================================================

	private static function sign_payload( $secret, $ts, $method, $route_path, $raw_body = '' ) {
		$payload = (string) $ts . "\n" . strtoupper( (string) $method ) . "\n" . (string) $route_path . "\n" . hash( 'sha256', (string) $raw_body );
		return hash_hmac( 'sha256', $payload, (string) $secret );
	}

	private static function route_path_for( $endpoint ) {
		return '/xdconnect/v1/' . ltrim( (string) $endpoint, '/' );
	}

	/**
	 * Gửi request có chữ ký HMAC tới XD Connect Server.
	 */
	public static function signed_request( $method, $endpoint, $body = null, $timeout = 20 ) {
		$site_id = (int) get_option( self::OPT_SITE_ID, 0 );
		$secret  = (string) get_option( self::OPT_SECRET, '' );
		if ( ! $site_id || $secret === '' ) {
			return new WP_Error( 'xdc_not_registered', 'Website chưa đăng ký với cổng XD Connect.' );
		}

		$raw_body   = ( $body !== null ) ? wp_json_encode( $body ) : '';
		$ts         = time();
		$route_path = self::route_path_for( $endpoint );
		$sig        = self::sign_payload( $secret, $ts, $method, $route_path, $raw_body );

		$args = array(
			'method'  => strtoupper( $method ),
			'timeout' => $timeout,
			'headers' => array(
				'Content-Type'  => 'application/json',
				'Accept'        => 'application/json',
				'X-XDC-Site'    => (string) $site_id,
				'X-XDC-Ts'      => (string) $ts,
				'X-XDC-Sig'     => $sig,
				'X-XDC-Version' => defined( 'VINHXD_GA4_VERSION' ) ? VINHXD_GA4_VERSION : '1.18.0',
			),
		);
		if ( $body !== null ) {
			$args['body'] = $raw_body;
		}

		$url = self::gateway_url() . '/' . ltrim( (string) $endpoint, '/' );
		$res = wp_remote_request( $url, $args );
		if ( is_wp_error( $res ) ) {
			return $res;
		}

		$code = wp_remote_retrieve_response_code( $res );
		$data = json_decode( wp_remote_retrieve_body( $res ), true );

		if ( $code < 200 || $code >= 300 ) {
			$err_code = ( is_array( $data ) && ! empty( $data['code'] ) ) ? sanitize_key( $data['code'] ) : 'xdc_http_' . $code;
			$err_msg  = ( is_array( $data ) && ! empty( $data['message'] ) ) ? (string) $data['message'] : 'Lỗi cổng XD Connect (HTTP ' . $code . ').';
			if ( is_array( $data ) && ! empty( $data['error']['message'] ) ) {
				$err_msg = (string) $data['error']['message'];
			}
			return new WP_Error( $err_code, $err_msg, array( 'status' => $code, 'data' => $data ) );
		}

		return is_array( $data ) ? $data : array();
	}

	/**
	 * Bước đăng ký site với cổng XD Connect (kèm chứng minh tên miền reverse challenge).
	 */
	public static function register_site( $force = false ) {
		if ( ! $force && self::is_registered() ) {
			return true;
		}

		$temp_secret = bin2hex( random_bytes( 24 ) );
		set_transient( self::TRANSIENT_REG_SECRET, $temp_secret, 120 );

		$res = wp_remote_post(
			self::gateway_url() . '/sites/register',
			array(
				'timeout' => 25,
				'headers' => array(
					'Content-Type' => 'application/json',
					'Accept'       => 'application/json',
				),
				'body'    => wp_json_encode(
					array(
						'site_url'       => home_url( '/' ),
						'temp_secret'    => $temp_secret,
						'plugin_version' => defined( 'VINHXD_GA4_VERSION' ) ? VINHXD_GA4_VERSION : '1.18.0',
					)
				),
			)
		);

		delete_transient( self::TRANSIENT_REG_SECRET );

		if ( is_wp_error( $res ) ) {
			return $res;
		}

		$code = wp_remote_retrieve_response_code( $res );
		$data = json_decode( wp_remote_retrieve_body( $res ), true );

		if ( $code !== 200 || ! is_array( $data ) || empty( $data['site_id'] ) || empty( $data['site_secret'] ) ) {
			$msg = ( is_array( $data ) && ! empty( $data['message'] ) ) ? $data['message'] : 'Đăng ký website với XD Connect thất bại (HTTP ' . $code . ').';
			return new WP_Error( 'xdc_register_failed', $msg );
		}

		update_option( self::OPT_SITE_ID, (int) $data['site_id'], false );
		update_option( self::OPT_SECRET, sanitize_text_field( $data['site_secret'] ), false );
		return true;
	}

	/**
	 * Tạo URL chuyển hướng tới /oauth/start đã ký HMAC.
	 */
	public static function get_oauth_start_url( $return_url, $scopes = array() ) {
		$reg = self::register_site();
		if ( is_wp_error( $reg ) ) {
			return $reg;
		}

		$site_id = (int) get_option( self::OPT_SITE_ID, 0 );
		$secret  = (string) get_option( self::OPT_SECRET, '' );
		$ts      = time();
		$sig     = self::sign_payload( $secret, $ts, 'GET', self::route_path_for( 'oauth/start' ), $return_url );

		$args = array(
			'site_id'    => $site_id,
			'return_url' => $return_url,
			'ts'         => $ts,
			'sig'        => $sig,
		);
		if ( ! empty( $scopes ) ) {
			$args['scopes'] = is_array( $scopes ) ? implode( ' ', $scopes ) : (string) $scopes;
		}

		return add_query_arg( $args, self::gateway_url() . '/oauth/start' );
	}

	/**
	 * Tạo link mời 24h cho chủ tài khoản Google (không cần tài khoản wp-admin).
	 */
	public static function create_invite( $return_url = '', $scopes = array() ) {
		$reg = self::register_site();
		if ( is_wp_error( $reg ) ) {
			return $reg;
		}
		return self::signed_request(
			'POST',
			'invites',
			array(
				'return_url' => $return_url,
				'scopes'     => $scopes,
			)
		);
	}

	/**
	 * Ngắt kết nối với XD Connect và xoá cache token cục bộ.
	 */
	public static function disconnect() {
		if ( self::is_registered() ) {
			self::signed_request( 'POST', 'disconnect', array() );
		}
		self::clear_local_cache();
		update_option( self::OPT_CONNECTED, '0', false );
		update_option( self::OPT_RECONNECT, '0', false );
		update_option( self::OPT_EMAIL, '', false );
		update_option( self::OPT_SCOPES, array(), false );
		update_option( self::OPT_LAST_ERROR, '', false );
		return true;
	}

	public static function clear_local_cache() {
		delete_transient( self::TRANSIENT_TOKEN );
		delete_transient( 'vinhxd_ads_accounts_list' );
	}

	/**
	 * Đồng bộ trạng thái kết nối + xin access_token mới từ cổng (dùng sau callback hoặc nút Kiểm tra).
	 */
	public static function sync_from_gateway( $force_refresh = false ) {
		if ( ! self::is_registered() ) {
			return new WP_Error( 'xdc_not_registered', 'Website chưa đăng ký với XD Connect.' );
		}

		if ( ! $force_refresh ) {
			$cached = get_transient( self::TRANSIENT_TOKEN );
			if ( is_array( $cached ) && ! empty( $cached['token_enc'] ) && ! empty( $cached['exp'] ) && time() < (int) $cached['exp'] ) {
				$token = self::decrypt_local( $cached['token_enc'] );
				if ( $token !== '' ) {
					return array(
						'access_token' => $token,
						'scopes'       => self::get_granted_scopes(),
						'google_email' => self::get_connected_email(),
						'mode'         => self::get_mode(),
					);
				}
			}
		}

		$res = self::signed_request( 'POST', 'token', array() );
		if ( is_wp_error( $res ) ) {
			if ( $res->get_error_code() === 'reconnect_required' ) {
				update_option( self::OPT_RECONNECT, '1', false );
				update_option( self::OPT_LAST_ERROR, $res->get_error_message(), false );
				delete_transient( self::TRANSIENT_TOKEN );
			}
			return $res;
		}

		$mode          = sanitize_key( (string) ( $res['mode'] ?? 'oauth' ) );
		$scopes        = isset( $res['scopes'] ) && is_array( $res['scopes'] ) ? array_values( $res['scopes'] ) : array();
		$google_email  = sanitize_email( (string) ( $res['google_email'] ?? '' ) );
		$mcc_customers = isset( $res['mcc_ads_customers'] ) && is_array( $res['mcc_ads_customers'] ) ? $res['mcc_ads_customers'] : array();
		$sa_email      = sanitize_email( (string) ( $res['sa_email'] ?? '' ) );
		$access_token  = (string) ( $res['access_token'] ?? '' );
		$expires_in    = max( 60, min( self::TOKEN_CACHE_SECONDS, (int) ( $res['expires_in'] ?? self::TOKEN_CACHE_SECONDS ) ) );

		update_option( self::OPT_CONNECTED, ( $access_token !== '' || ! empty( $mcc_customers ) ) ? '1' : '0', false );
		if ( self::get_mode() !== 'sa' ) {
			update_option( self::OPT_MODE, $mode, false );
		}
		update_option( self::OPT_EMAIL, $google_email, false );
		update_option( self::OPT_SCOPES, $scopes, false );
		update_option( self::OPT_MCC_LIST, $mcc_customers, false );
		if ( $sa_email !== '' ) {
			update_option( self::OPT_SA_EMAIL, $sa_email, false );
		}
		update_option( self::OPT_RECONNECT, '0', false );
		update_option( self::OPT_LAST_ERROR, '', false );

		if ( $access_token !== '' ) {
			set_transient(
				self::TRANSIENT_TOKEN,
				array(
					'token_enc' => self::encrypt_local( $access_token ),
					'exp'       => time() + $expires_in,
				),
				$expires_in
			);
		}

		return array(
			'access_token'      => $access_token,
			'scopes'            => $scopes,
			'google_email'      => $google_email,
			'mode'              => $mode,
			'mcc_ads_customers' => $mcc_customers,
		);
	}

	/**
	 * Nguồn token thống nhất cho mọi sản phẩm Google ('ga4' | 'gsc' | 'ads').
	 * 1. Ưu tiên XD Connect (cache transient 50 phút, mã hoá bằng wp_salt).
	 * 2. Dự phòng cấu hình nâng cao cũ (SA JSON cho GA4, OAuth riêng cho Ads).
	 *
	 * @param string $product 'ga4' | 'gsc' | 'ads'
	 * @return string|WP_Error Access token
	 */
	public static function token( $product ) {
		$scope_map = array(
			'ga4' => self::SCOPE_GA4,
			'gsc' => self::SCOPE_GSC,
			'ads' => self::SCOPE_ADS,
		);
		$need_scope = $scope_map[ $product ] ?? '';

		// 1) Ưu tiên XD Connect OAuth
		if ( self::is_xdc_connected() && self::get_mode() !== 'sa' ) {
			$sync = self::sync_from_gateway( false );
			if ( ! is_wp_error( $sync ) && ! empty( $sync['access_token'] ) ) {
				if ( $need_scope === '' || in_array( $need_scope, $sync['scopes'], true ) ) {
					return $sync['access_token'];
				}
				// Khách bỏ tick quyền này khi đồng ý → kiểm tra xem có cấu hình cũ dự phòng không
				$legacy = self::legacy_token( $product );
				if ( ! is_wp_error( $legacy ) ) {
					return $legacy;
				}
				return new WP_Error( 'xdc_missing_scope', 'Tài khoản Google chưa cấp quyền cho dịch vụ này. Vào XD Analytics → Kết nối Google → bấm "Cấp thêm quyền".' );
			}
			if ( is_wp_error( $sync ) && $sync->get_error_code() === 'reconnect_required' ) {
				// Nếu có cấu hình cũ dự phòng thì vẫn dùng được; không thì trả reconnect_required
				$legacy = self::legacy_token( $product );
				if ( ! is_wp_error( $legacy ) ) {
					return $legacy;
				}
				return $sync;
			}
		}

		// 2) Dự phòng cấu hình nâng cao cũ
		return self::legacy_token( $product );
	}

	/**
	 * Lấy token theo cấu hình nâng cao cũ (1.17 trở về trước).
	 */
	private static function legacy_token( $product ) {
		if ( $product === 'ga4' ) {
			$sa_json     = get_option( 'vinhxd_ga4_service_account_json', '' );
			$property_id = get_option( 'vinhxd_ga4_property_id', '' );
			if ( $sa_json && $property_id && class_exists( 'Vinhxd_GA4_Client' ) ) {
				$client = new Vinhxd_GA4_Client( $sa_json, $property_id );
				return $client->get_service_account_token();
			}
			return new WP_Error( 'vinhxd_ga4_not_configured', 'Chưa kết nối Google Analytics.' );
		}

		if ( $product === 'ads' ) {
			$cid = get_option( 'vinhxd_ads_client_id', '' );
			$sec = get_option( 'vinhxd_ads_client_secret', '' );
			$rt  = get_option( 'vinhxd_ads_refresh_token', '' );
			if ( $cid && $sec && $rt && class_exists( 'Vinhxd_Ads_Client' ) ) {
				$client = new Vinhxd_Ads_Client( $cid, $sec, $rt );
				return $client->get_legacy_access_token();
			}
			return new WP_Error( 'vinhxd_ads_not_connected', 'Chưa kết nối Google Ads.' );
		}

		return new WP_Error( 'vinhxd_gsc_not_connected', 'Chưa kết nối Google Search Console.' );
	}

	/**
	 * Gọi endpoint proxy trên XD Connect Server (chế độ MCC hoặc Service Account dùng chung).
	 */
	public static function proxy_request( $endpoint, array $payload ) {
		return self::signed_request( 'POST', 'proxy/' . ltrim( $endpoint, '/' ), $payload, 25 );
	}

	/**
	 * Lấy thông tin công khai từ /health của cổng (để biết SA email, trạng thái MCC...).
	 */
	public static function fetch_gateway_health() {
		$res = wp_remote_get( self::gateway_url() . '/health', array( 'timeout' => 10 ) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$data = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( is_array( $data ) && ! empty( $data['sa_email'] ) ) {
			update_option( self::OPT_SA_EMAIL, sanitize_email( $data['sa_email'] ), false );
		}
		return is_array( $data ) ? $data : array();
	}

	/**
	 * Hiện thông báo admin khi Google đã thu hồi quyền (reconnect_required).
	 */
	public static function render_reconnect_notice() {
		if ( ! current_user_can( 'manage_options' ) || ! self::is_reconnect_required() ) {
			return;
		}
		$url = admin_url( 'admin.php?page=vinhxd-ga4-connect' );
		echo '<div class="notice notice-error"><p><strong>XD Analytics:</strong> Kết nối Google đã bị thu hồi hoặc hết hạn. ';
		echo '<a href="' . esc_url( $url ) . '" class="button button-small button-primary" style="margin-left:8px;">Kết nối lại</a></p></div>';
	}
}

Vinhxd_GA4_Google_Auth::init();
