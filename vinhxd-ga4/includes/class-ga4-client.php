<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Client gọi GA4 Data API (v1.18.0):
 *  - Ưu tiên access token từ Vinhxd_GA4_Google_Auth (XD Connect OAuth)
 *  - Hỗ trợ chế độ Service Account dùng chung qua proxy cổng XD Connect
 *  - Giữ nguyên chế độ Service Account JSON cục bộ (tương thích ngược 1.17)
 */
class Vinhxd_GA4_Client {

	private $client_email;
	private $private_key;
	private $property_id;
	private $use_unified_auth;

	public function __construct( $service_account_json = '', $property_id = '', $use_unified_auth = true ) {
		$creds = $service_account_json ? json_decode( $service_account_json, true ) : array();
		$this->client_email     = isset( $creds['client_email'] ) ? $creds['client_email'] : '';
		$this->private_key      = isset( $creds['private_key'] ) ? $creds['private_key'] : '';
		$this->property_id      = preg_replace( '/\D/', '', (string) $property_id );
		$this->use_unified_auth = (bool) $use_unified_auth;
	}

	/**
	 * Factory khuyến nghị từ v1.18: tự động chọn XD Connect hoặc cấu hình SA JSON cũ.
	 */
	public static function from_settings() {
		$property_id = get_option( 'vinhxd_ga4_property_id', '' );
		$sa_json     = get_option( 'vinhxd_ga4_service_account_json', '' );
		return new self( $sa_json, $property_id, true );
	}

	public function is_configured() {
		if ( empty( $this->property_id ) ) {
			return false;
		}
		if ( $this->use_unified_auth && class_exists( 'Vinhxd_GA4_Google_Auth' ) && Vinhxd_GA4_Google_Auth::is_ga4_ready() ) {
			return true;
		}
		return ! empty( $this->client_email ) && ! empty( $this->private_key );
	}

	private function base64url_encode( $data ) {
		return rtrim( strtr( base64_encode( $data ), '+/', '-_' ), '=' );
	}

	private function generate_jwt() {
		$header = wp_json_encode( array( 'alg' => 'RS256', 'typ' => 'JWT' ) );
		$now    = time();
		$claim  = wp_json_encode(
			array(
				'iss'   => $this->client_email,
				'scope' => 'https://www.googleapis.com/auth/analytics.readonly',
				'aud'   => 'https://oauth2.googleapis.com/token',
				'exp'   => $now + 3600,
				'iat'   => $now,
			)
		);

		$segments      = array( $this->base64url_encode( $header ), $this->base64url_encode( $claim ) );
		$signing_input = implode( '.', $segments );

		$key = openssl_pkey_get_private( $this->private_key );
		if ( ! $key ) {
			return new WP_Error( 'vinhxd_ga4_invalid_key', 'Private key trong Service Account JSON không hợp lệ.' );
		}

		$signature = '';
		openssl_sign( $signing_input, $signature, $key, 'SHA256' );
		$segments[] = $this->base64url_encode( $signature );

		return implode( '.', $segments );
	}

	/**
	 * Lấy access token từ Service Account JSON cục bộ (cache transient 55 phút).
	 */
	public function get_service_account_token() {
		if ( empty( $this->client_email ) || empty( $this->private_key ) ) {
			return new WP_Error( 'vinhxd_ga4_not_configured', 'Thiếu Service Account JSON.' );
		}
		$cache_key = 'vinhxd_ga4_token_' . md5( $this->client_email . $this->property_id );
		$cached    = get_transient( $cache_key );
		if ( $cached ) {
			return $cached;
		}

		$jwt = $this->generate_jwt();
		if ( is_wp_error( $jwt ) ) {
			return $jwt;
		}

		$response = wp_remote_post(
			'https://oauth2.googleapis.com/token',
			array(
				'body'    => array(
					'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
					'assertion'  => $jwt,
				),
				'timeout' => 15,
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( empty( $body['access_token'] ) ) {
			$msg = isset( $body['error_description'] ) ? $body['error_description'] : 'Không lấy được access token từ Google.';
			return new WP_Error( 'vinhxd_ga4_token_error', $msg );
		}

		set_transient( $cache_key, $body['access_token'], 3300 );
		return $body['access_token'];
	}

	/**
	 * Lấy access token: ưu tiên Google_Auth (XD Connect), dự phòng SA JSON cục bộ.
	 */
	public function get_access_token() {
		if ( $this->use_unified_auth && class_exists( 'Vinhxd_GA4_Google_Auth' ) ) {
			$token = Vinhxd_GA4_Google_Auth::token( 'ga4' );
			if ( ! is_wp_error( $token ) ) {
				return $token;
			}
			// Nếu không có cấu hình SA JSON cục bộ thì trả về lỗi từ Google_Auth
			if ( empty( $this->client_email ) || empty( $this->private_key ) ) {
				return $token;
			}
		}
		return $this->get_service_account_token();
	}

	/**
	 * Gọi runReport của GA4 Data API.
	 *
	 * @param array $args body gửi lên API (dimensions, metrics, dateRanges, ...)
	 * @return array|WP_Error kết quả JSON đã decode
	 */
	public function run_report( $args ) {
		if ( ! $this->is_configured() ) {
			return new WP_Error( 'vinhxd_ga4_not_configured', 'Chưa cấu hình Google Analytics (Property ID / kết nối Google).' );
		}

		// Chế độ Service Account dùng chung qua proxy cổng
		if ( $this->use_unified_auth && class_exists( 'Vinhxd_GA4_Google_Auth' ) && Vinhxd_GA4_Google_Auth::is_sa_mode() ) {
			return Vinhxd_GA4_Google_Auth::proxy_request(
				'ga4/runReport',
				array(
					'property_id' => $this->property_id,
					'body'        => $args,
				)
			);
		}

		$token = $this->get_access_token();
		if ( is_wp_error( $token ) ) {
			return $token;
		}

		$url = "https://analyticsdata.googleapis.com/v1beta/properties/{$this->property_id}:runReport";

		$response = wp_remote_post(
			$url,
			array(
				'headers' => array(
					'Authorization' => 'Bearer ' . $token,
					'Content-Type'  => 'application/json',
				),
				'body'    => wp_json_encode( $args ),
				'timeout' => 20,
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( $code !== 200 ) {
			$msg = isset( $body['error']['message'] ) ? $body['error']['message'] : 'Lỗi không xác định từ GA4 API (mã ' . $code . ').';
			return new WP_Error( 'vinhxd_ga4_api_error', $msg );
		}

		return $body;
	}

	/**
	 * Liệt kê tất cả GA4 Properties từ Analytics Admin API (accountSummaries.list)
	 * kèm kiểm tra web dataStream (dataStreams.list) để tự chọn property khớp tên miền.
	 */
	public static function list_properties_for_wizard() {
		if ( ! class_exists( 'Vinhxd_GA4_Google_Auth' ) ) {
			return array();
		}
		$token = Vinhxd_GA4_Google_Auth::token( 'ga4' );
		if ( is_wp_error( $token ) ) {
			return $token;
		}

		$res = wp_remote_get(
			'https://analyticsadmin.googleapis.com/v1beta/accountSummaries?pageSize=200',
			array(
				'headers' => array( 'Authorization' => 'Bearer ' . $token ),
				'timeout' => 15,
			)
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$code = wp_remote_retrieve_response_code( $res );
		$body = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( $code !== 200 || ! is_array( $body ) ) {
			$msg = $body['error']['message'] ?? 'Không lấy được danh sách GA4 Property (HTTP ' . $code . ').';
			return new WP_Error( 'vinhxd_ga4_admin_error', $msg );
		}

		$site_host = strtolower( preg_replace( '/^www\./i', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
		$props     = array();

		foreach ( $body['accountSummaries'] ?? array() as $acc ) {
			$acc_name = (string) ( $acc['displayName'] ?? '' );
			foreach ( $acc['propertySummaries'] ?? array() as $ps ) {
				$prop_rn = (string) ( $ps['property'] ?? '' );
				$prop_id = str_replace( 'properties/', '', $prop_rn );
				if ( $prop_id === '' ) {
					continue;
				}
				$props[] = array(
					'property_id'    => $prop_id,
					'display_name'   => (string) ( $ps['displayName'] ?? $prop_id ),
					'account_name'   => $acc_name,
					'matched_domain' => false,
					'measurement_id' => '',
				);
			}
		}

		// Kiểm tra dataStreams.list (tối đa 15 property đầu để tránh chậm) để tìm property khớp host
		$checked = 0;
		foreach ( $props as &$p ) {
			if ( $checked >= 15 ) {
				break;
			}
			$checked++;
			$sres = wp_remote_get(
				'https://analyticsadmin.googleapis.com/v1beta/properties/' . $p['property_id'] . '/dataStreams',
				array(
					'headers' => array( 'Authorization' => 'Bearer ' . $token ),
					'timeout' => 10,
				)
			);
			if ( is_wp_error( $sres ) || wp_remote_retrieve_response_code( $sres ) !== 200 ) {
				continue;
			}
			$sbody = json_decode( wp_remote_retrieve_body( $sres ), true );
			foreach ( $sbody['dataStreams'] ?? array() as $ds ) {
				$uri = $ds['webStreamData']['defaultUri'] ?? '';
				$mid = $ds['webStreamData']['measurementId'] ?? '';
				if ( $mid && ! $p['measurement_id'] ) {
					$p['measurement_id'] = $mid;
				}
				if ( $uri ) {
					$dhost = strtolower( preg_replace( '/^www\./i', '', (string) wp_parse_url( $uri, PHP_URL_HOST ) ) );
					if ( $dhost !== '' && $dhost === $site_host ) {
						$p['matched_domain'] = true;
						if ( $mid ) {
							$p['measurement_id'] = $mid;
						}
						break;
					}
				}
			}
		}
		unset( $p );

		return $props;
	}
}
