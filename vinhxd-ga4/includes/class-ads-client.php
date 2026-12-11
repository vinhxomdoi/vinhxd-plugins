<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Client gọi Google Ads API (v1.18.0):
 *  - Ưu tiên access token từ Vinhxd_GA4_Google_Auth (XD Connect OAuth)
 *  - Hỗ trợ chế độ MCC (gọi qua /proxy/ads/{search|mutate} trên cổng XD Connect)
 *  - Phiên bản API đọc qua filter 'vinhxd_ga4_ads_api_version' (mặc định v25)
 *  - Giữ nguyên OAuth cục bộ 1.17 làm dự phòng
 */
class Vinhxd_Ads_Client {

	const API_VERSION = 'v25';
	const TOKEN_URL   = 'https://oauth2.googleapis.com/token';
	const AUTH_URL    = 'https://accounts.google.com/o/oauth2/v2/auth';
	const SCOPE       = 'https://www.googleapis.com/auth/adwords';

	private $client_id;
	private $client_secret;
	private $refresh_token;
	private $use_unified_auth;

	public function __construct( $client_id = '', $client_secret = '', $refresh_token = '', $use_unified_auth = true ) {
		$this->client_id        = $client_id;
		$this->client_secret    = $client_secret;
		$this->refresh_token    = $refresh_token;
		$this->use_unified_auth = (bool) $use_unified_auth;
	}

	public static function api_version() {
		return (string) apply_filters( 'vinhxd_ga4_ads_api_version', self::API_VERSION );
	}

	public static function api_base() {
		return 'https://googleads.googleapis.com/' . self::api_version();
	}

	public function is_configured() {
		if ( $this->use_unified_auth && class_exists( 'Vinhxd_GA4_Google_Auth' ) ) {
			if ( Vinhxd_GA4_Google_Auth::is_ads_mcc_mode() ) {
				return true;
			}
			if ( Vinhxd_GA4_Google_Auth::is_xdc_connected() && Vinhxd_GA4_Google_Auth::has_scope( self::SCOPE ) ) {
				return true;
			}
		}
		return ! empty( $this->client_id ) && ! empty( $this->client_secret );
	}

	public function is_connected() {
		if ( $this->use_unified_auth && class_exists( 'Vinhxd_GA4_Google_Auth' ) ) {
			if ( Vinhxd_GA4_Google_Auth::is_ads_mcc_mode() ) {
				return true;
			}
			if ( Vinhxd_GA4_Google_Auth::is_xdc_connected() && Vinhxd_GA4_Google_Auth::has_scope( self::SCOPE ) && ! Vinhxd_GA4_Google_Auth::is_reconnect_required() ) {
				return true;
			}
		}
		return ! empty( $this->client_id ) && ! empty( $this->client_secret ) && ! empty( $this->refresh_token );
	}

	/** URL redirect cố định cho chế độ OAuth cục bộ cũ */
	public static function get_redirect_uri() {
		return admin_url( 'admin-post.php?action=vinhxd_ads_oauth_callback' );
	}

	/** Bước 1 (chế độ OAuth cục bộ cũ): dựng URL đưa người dùng sang trang đồng ý của Google */
	public static function get_authorization_url( $client_id ) {
		$params = array(
			'client_id'              => $client_id,
			'redirect_uri'           => self::get_redirect_uri(),
			'response_type'          => 'code',
			'scope'                  => self::SCOPE,
			'access_type'            => 'offline',
			'prompt'                 => 'consent',
			'include_granted_scopes' => 'true',
			'state'                  => wp_create_nonce( 'vinhxd_ads_oauth' ),
		);
		return self::AUTH_URL . '?' . http_build_query( $params );
	}

	/** Bước 2 (chế độ OAuth cục bộ cũ): đổi authorization code lấy refresh_token */
	public static function exchange_code_for_token( $client_id, $client_secret, $code ) {
		$response = wp_remote_post(
			self::TOKEN_URL,
			array(
				'body'    => array(
					'code'          => $code,
					'client_id'     => $client_id,
					'client_secret' => $client_secret,
					'redirect_uri'  => self::get_redirect_uri(),
					'grant_type'    => 'authorization_code',
				),
				'timeout' => 15,
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( empty( $body['refresh_token'] ) ) {
			$msg = $body['error_description'] ?? ( $body['error'] ?? 'Không nhận được refresh_token từ Google.' );
			return new WP_Error( 'vinhxd_ads_no_refresh_token', $msg . ' (Nếu bạn từng kết nối trước đó và đã thu hồi quyền truy cập trong tài khoản Google, hãy thử lại - lần đầu luôn được cấp refresh_token khi có prompt=consent.)' );
		}

		return $body;
	}

	/** Lấy access token từ OAuth cục bộ cũ (cache 55 phút) */
	public function get_legacy_access_token() {
		if ( empty( $this->client_id ) || empty( $this->client_secret ) || empty( $this->refresh_token ) ) {
			return new WP_Error( 'vinhxd_ads_not_connected', 'Chưa kết nối Google Ads (thiếu refresh_token).' );
		}

		$cache_key = 'vinhxd_ads_token_' . md5( $this->client_id . $this->refresh_token );
		$cached    = get_transient( $cache_key );
		if ( $cached ) {
			return $cached;
		}

		$response = wp_remote_post(
			self::TOKEN_URL,
			array(
				'body'    => array(
					'client_id'     => $this->client_id,
					'client_secret' => $this->client_secret,
					'refresh_token' => $this->refresh_token,
					'grant_type'    => 'refresh_token',
				),
				'timeout' => 15,
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( empty( $body['access_token'] ) ) {
			$msg = $body['error_description'] ?? ( $body['error'] ?? 'Không lấy được access_token.' );
			return new WP_Error( 'vinhxd_ads_token_error', $msg );
		}

		$ttl = max( 60, (int) ( $body['expires_in'] ?? 3600 ) - 300 );
		set_transient( $cache_key, $body['access_token'], $ttl );

		return $body['access_token'];
	}

	/** Lấy access token: ưu tiên Google_Auth (XD Connect), dự phòng OAuth cục bộ */
	public function get_access_token() {
		if ( $this->use_unified_auth && class_exists( 'Vinhxd_GA4_Google_Auth' ) ) {
			$token = Vinhxd_GA4_Google_Auth::token( 'ads' );
			if ( ! is_wp_error( $token ) ) {
				return $token;
			}
			if ( empty( $this->refresh_token ) ) {
				return $token;
			}
		}
		return $this->get_legacy_access_token();
	}

	/** Gọi 1 request bất kỳ tới Google Ads API (REST) — tự chuyển qua proxy nếu dùng MCC */
	private function request( $method, $path, $body = null, $extra_headers = array() ) {
		// Kiểm tra chế độ MCC proxy khi thao tác trên /customers/{id}/{endpoint}
		if ( $this->use_unified_auth && class_exists( 'Vinhxd_GA4_Google_Auth' ) && Vinhxd_GA4_Google_Auth::is_ads_mcc_mode() ) {
			if ( preg_match( '#^/customers/(\d+)/([a-zA-Z0-9:_-]+)$#', $path, $m ) ) {
				$cid      = $m[1];
				$endpoint = $m[2];
				$op       = ( $endpoint === 'googleAds:search' ) ? 'search' : 'mutate';
				$proxy    = Vinhxd_GA4_Google_Auth::proxy_request(
					'ads/' . $op,
					array(
						'customer_id' => $cid,
						'endpoint'    => $endpoint,
						'payload'     => is_array( $body ) ? $body : array(),
					)
				);
				if ( is_wp_error( $proxy ) ) {
					return new WP_Error( $proxy->get_error_code(), self::explain_error( $proxy->get_error_message() ) );
				}
				return $proxy;
			}
		}

		$token = $this->get_access_token();
		if ( is_wp_error( $token ) ) {
			return $token;
		}

		$headers = array_merge(
			array(
				'Authorization' => 'Bearer ' . $token,
				'Content-Type'  => 'application/json',
			),
			$extra_headers
		);

		$args = array(
			'method'  => $method,
			'headers' => $headers,
			'timeout' => 20,
		);
		if ( $body !== null ) {
			$args['body'] = wp_json_encode( $body );
		}

		$response = wp_remote_request( self::api_base() . $path, $args );
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code     = wp_remote_retrieve_response_code( $response );
		$raw_body = wp_remote_retrieve_body( $response );
		$data     = json_decode( $raw_body, true );

		if ( $code < 200 || $code >= 300 ) {
			if ( is_array( $data ) && ! empty( $data['error']['message'] ) ) {
				$msg = $data['error']['message'];
				if ( ! empty( $data['error']['details'] ) ) {
					$msg .= ' | Chi tiết: ' . wp_json_encode( $data['error']['details'] );
				}
			} else {
				$snippet = substr( trim( wp_strip_all_tags( $raw_body ) ), 0, 300 );
				$msg     = 'Lỗi Google Ads API (mã HTTP ' . $code . ')' . ( $snippet ? ': ' . $snippet : ' - phản hồi rỗng, có thể bị chặn ở tầng mạng/hosting.' );
			}
			return new WP_Error( 'vinhxd_ads_api_error', self::explain_error( $msg ) );
		}

		if ( ! is_array( $data ) ) {
			return new WP_Error( 'vinhxd_ads_api_error', 'Phản hồi từ Google không đúng định dạng JSON mong đợi (mã HTTP ' . $code . ').' );
		}

		return $data;
	}

	/** Mã lỗi khi Cloud project mới chỉ có Test access mà gọi vào tài khoản Ads thật */
	const ERR_NOT_APPROVED = 'CLOUD_PROJECT_NOT_APPROVED_FOR_PRODUCTION';

	public static function is_not_approved_error( $message ) {
		return strpos( (string) $message, self::ERR_NOT_APPROVED ) !== false;
	}

	public static function explain_error( $msg ) {
		if ( self::is_not_approved_error( $msg ) || strpos( $msg, 'ACTION_NOT_PERMITTED' ) !== false ) {
			return 'Google Cloud project chứa OAuth Client mới chỉ có quyền "Test access" (chỉ dùng được với tài khoản Ads thử nghiệm). '
				. 'Vào Google Cloud Console → APIs & Services → Google Ads API → tab Overview → bấm xin cấp "Explorer access" (duyệt tự động, tối đa 2.880 thao tác/ngày). '
				. 'Chi tiết gốc: ' . $msg;
		}
		return $msg;
	}

	/**
	 * Liệt kê các Customer ID truy cập được.
	 */
	public function list_accessible_customers() {
		$result = $this->request( 'GET', '/customers:listAccessibleCustomers' );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$ids = array();
		foreach ( $result['resourceNames'] ?? array() as $rn ) {
			$ids[] = str_replace( 'customers/', '', $rn );
		}
		return $ids;
	}

	/**
	 * Liệt kê tài khoản Ads kèm TÊN tài khoản (kể cả tài khoản con dưới MCC)
	 * và tự động xác định login_customer_id cho Wizard bước 2.
	 *
	 * @return array|WP_Error Mảng các mục ['customer_id', 'name', 'login_customer_id', 'is_manager', 'via_mcc']
	 */
	public function list_accessible_customers_detailed() {
		$out  = array();
		$seen = array();

		// 1) Tài khoản được gán qua MCC của Vĩnh XD trên cổng
		if ( $this->use_unified_auth && class_exists( 'Vinhxd_GA4_Google_Auth' ) ) {
			foreach ( Vinhxd_GA4_Google_Auth::get_mcc_customers() as $mc ) {
				$cid = preg_replace( '/\D/', '', (string) ( $mc['customer_id'] ?? '' ) );
				if ( $cid === '' || isset( $seen[ $cid ] ) ) {
					continue;
				}
				$seen[ $cid ] = true;
				$out[]        = array(
					'customer_id'       => $cid,
					'name'              => (string) ( $mc['label'] ?: ( 'MCC #' . $cid ) ),
					'login_customer_id' => '',
					'is_manager'        => false,
					'via_mcc'           => true,
				);
			}
		}

		// 2) Tài khoản qua OAuth của khách (nếu có quyền adwords)
		$ids = $this->list_accessible_customers();
		if ( is_wp_error( $ids ) ) {
			return ! empty( $out ) ? $out : $ids;
		}

		$query = "SELECT customer_client.id, customer_client.descriptive_name, customer_client.manager, customer_client.status FROM customer_client WHERE customer_client.status = 'ENABLED'";

		foreach ( array_slice( $ids, 0, 10 ) as $root_id ) {
			$res = $this->request(
				'POST',
				"/customers/{$root_id}/googleAds:search",
				array( 'query' => $query ),
				array( 'login-customer-id' => $root_id )
			);

			if ( is_wp_error( $res ) || empty( $res['results'] ) ) {
				if ( ! isset( $seen[ $root_id ] ) ) {
					$seen[ $root_id ] = true;
					$out[]            = array(
						'customer_id'       => $root_id,
						'name'              => preg_replace( '/(\d{3})(\d{3})(\d+)/', '$1-$2-$3', $root_id ),
						'login_customer_id' => '',
						'is_manager'        => false,
						'via_mcc'           => false,
					);
				}
				continue;
			}

			foreach ( $res['results'] as $row ) {
				$cc         = $row['customerClient'] ?? array();
				$cid        = preg_replace( '/\D/', '', (string) ( $cc['id'] ?? '' ) );
				$is_manager = ! empty( $cc['manager'] );
				if ( $cid === '' || $is_manager || isset( $seen[ $cid ] ) ) {
					continue;
				}
				$seen[ $cid ] = true;
				$out[]        = array(
					'customer_id'       => $cid,
					'name'              => (string) ( $cc['descriptiveName'] ?? $cid ),
					'login_customer_id' => ( $cid !== $root_id ) ? $root_id : '',
					'is_manager'        => false,
					'via_mcc'           => false,
				);
			}
		}

		return $out;
	}

	public function add_ip_exclusion( $customer_id, $campaign_resource_name, $ip_address, $login_customer_id = '' ) {
		$body = array(
			'operations' => array(
				array(
					'create' => array(
						'campaign' => $campaign_resource_name,
						'negative' => true,
						'ipBlock'  => array( 'ipAddress' => $ip_address ),
					),
				),
			),
		);

		$extra_headers = array();
		if ( $login_customer_id ) {
			$extra_headers['login-customer-id'] = $login_customer_id;
		}

		return $this->request( 'POST', "/customers/{$customer_id}/campaignCriteria:mutate", $body, $extra_headers );
	}

	public function add_account_ip_exclusion( $customer_id, $ip_address, $login_customer_id = '' ) {
		$body = array(
			'operations' => array(
				array(
					'create' => array(
						'ipBlock' => array( 'ipAddress' => $ip_address ),
					),
				),
			),
		);

		$extra_headers = array();
		if ( $login_customer_id ) {
			$extra_headers['login-customer-id'] = $login_customer_id;
		}

		return $this->request( 'POST', "/customers/{$customer_id}/customerNegativeCriteria:mutate", $body, $extra_headers );
	}

	public function block_ip_on_active_campaigns( $customer_id, $ip_address, $login_customer_id = '' ) {
		$account_result = $this->add_account_ip_exclusion( $customer_id, $ip_address, $login_customer_id );

		if ( ! is_wp_error( $account_result ) ) {
			return array( 'level' => 'account', 'success' => 1, 'failed' => array(), 'total' => 1 );
		}

		if ( strpos( $account_result->get_error_message(), 'DUPLICATE' ) !== false ) {
			return array( 'level' => 'account', 'success' => 1, 'failed' => array(), 'total' => 1 );
		}

		if ( self::is_not_approved_error( $account_result->get_error_message() ) || strpos( $account_result->get_error_message(), 'Google Cloud project' ) === 0 ) {
			return $account_result;
		}

		$campaigns = $this->list_campaigns( $customer_id, $login_customer_id );
		if ( is_wp_error( $campaigns ) ) {
			return $campaigns;
		}

		if ( empty( $campaigns ) ) {
			return new WP_Error( 'vinhxd_ads_no_campaigns', 'Không chặn được ở cấp tài khoản (' . $account_result->get_error_message() . '), và tài khoản này cũng không có chiến dịch nào đang hoạt động để chặn dự phòng.' );
		}

		$success = 0;
		$failed  = array();

		foreach ( $campaigns as $c ) {
			$result = $this->add_ip_exclusion( $customer_id, $c['resource_name'], $ip_address, $login_customer_id );
			if ( is_wp_error( $result ) ) {
				if ( strpos( $result->get_error_message(), 'DUPLICATE' ) !== false ) {
					$success++;
				} else {
					$failed[] = $c['name'] . ': ' . $result->get_error_message();
				}
			} else {
				$success++;
			}
		}

		return array( 'level' => 'campaign', 'success' => $success, 'failed' => $failed, 'total' => count( $campaigns ) );
	}

	public function list_campaigns( $customer_id, $login_customer_id = '' ) {
		$query         = "SELECT campaign.id, campaign.name, campaign.status FROM campaign WHERE campaign.status = 'ENABLED'";
		$extra_headers = array();
		if ( $login_customer_id ) {
			$extra_headers['login-customer-id'] = $login_customer_id;
		}

		$result = $this->request( 'POST', "/customers/{$customer_id}/googleAds:search", array( 'query' => $query ), $extra_headers );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$campaigns = array();
		foreach ( $result['results'] ?? array() as $row ) {
			$campaigns[] = array(
				'id'            => $row['campaign']['id'],
				'name'          => $row['campaign']['name'],
				'resource_name' => $row['campaign']['resourceName'],
			);
		}
		return $campaigns;
	}
}
