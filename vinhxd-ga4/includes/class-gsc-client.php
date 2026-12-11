<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Client Google Search Console API (chỉ đọc: webmasters.readonly) — v1.18.0.
 * Hỗ trợ:
 *  - sites.list & tự chọn property khớp tên miền
 *  - searchanalytics.query (theo page, query, page+query)
 *  - Cache transient 12 giờ (KHÔNG cache lỗi API)
 *  - Hỗ trợ cả OAuth trực tiếp và proxy chế độ Service Account dùng chung
 */
class Vinhxd_GA4_GSC_Client {

	const API_BASE    = 'https://www.googleapis.com/webmasters/v3';
	const OPT_SITE    = 'vinhxd_gsc_site_url';
	const CACHE_TTL   = 43200; // 12 giờ

	public static function get_site_url() {
		return trim( (string) get_option( self::OPT_SITE, '' ) );
	}

	public static function is_configured() {
		return Vinhxd_GA4_Google_Auth::is_gsc_ready();
	}

	/**
	 * Liệt kê danh sách property Search Console mà tài khoản Google có quyền đọc.
	 *
	 * @return array|WP_Error Mảng các mục ['siteUrl' => ..., 'permissionLevel' => ...]
	 */
	public static function sites_list() {
		$token = Vinhxd_GA4_Google_Auth::token( 'gsc' );
		if ( is_wp_error( $token ) ) {
			return $token;
		}

		$res = wp_remote_get(
			self::API_BASE . '/sites',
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
			$msg = $body['error']['message'] ?? 'Lỗi Search Console API (HTTP ' . $code . ').';
			return new WP_Error( 'vinhxd_gsc_api_error', $msg );
		}

		$out = array();
		foreach ( $body['siteEntry'] ?? array() as $entry ) {
			if ( empty( $entry['siteUrl'] ) ) {
				continue;
			}
			if ( isset( $entry['permissionLevel'] ) && $entry['permissionLevel'] === 'siteUnverifiedUser' ) {
				continue;
			}
			$out[] = array(
				'siteUrl'         => (string) $entry['siteUrl'],
				'permissionLevel' => (string) ( $entry['permissionLevel'] ?? '' ),
			);
		}
		return $out;
	}

	/**
	 * Tự động tìm property khớp tên miền website hiện tại (ưu tiên sc-domain:host rồi https://host/).
	 */
	public static function auto_detect_site_url( $sites = null ) {
		if ( $sites === null ) {
			$sites = self::sites_list();
		}
		if ( is_wp_error( $sites ) || empty( $sites ) ) {
			return '';
		}

		$host       = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$clean_host = preg_replace( '/^www\./i', '', $host );

		$candidates = array(
			'sc-domain:' . $clean_host,
			'https://' . $host . '/',
			'https://' . $clean_host . '/',
			'https://www.' . $clean_host . '/',
			'http://' . $host . '/',
		);

		$urls = wp_list_pluck( $sites, 'siteUrl' );
		foreach ( $candidates as $cand ) {
			foreach ( $urls as $u ) {
				if ( strtolower( rtrim( $u, '/' ) ) === strtolower( rtrim( $cand, '/' ) ) ) {
					return $u;
				}
			}
		}

		return count( $urls ) === 1 ? $urls[0] : '';
	}

	/**
	 * Gọi searchanalytics.query (không tự cache; các hàm nghiệp vụ bên dưới tự cache 12h).
	 */
	public static function query( array $args, $site_url = '' ) {
		$site_url = $site_url !== '' ? $site_url : self::get_site_url();
		if ( $site_url === '' ) {
			return new WP_Error( 'vinhxd_gsc_not_configured', 'Chưa chọn tài sản Search Console.' );
		}

		// Chế độ Service Account dùng chung → gọi qua proxy cổng
		if ( Vinhxd_GA4_Google_Auth::is_sa_mode() ) {
			return Vinhxd_GA4_Google_Auth::proxy_request(
				'gsc/query',
				array(
					'site_url' => $site_url,
					'body'     => $args,
				)
			);
		}

		$token = Vinhxd_GA4_Google_Auth::token( 'gsc' );
		if ( is_wp_error( $token ) ) {
			return $token;
		}

		$url = self::API_BASE . '/sites/' . rawurlencode( $site_url ) . '/searchAnalytics/query';
		$res = wp_remote_post(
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
		if ( is_wp_error( $res ) ) {
			return $res;
		}

		$code = wp_remote_retrieve_response_code( $res );
		$body = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( $code !== 200 || ! is_array( $body ) ) {
			$msg = $body['error']['message'] ?? 'Lỗi Search Console API (HTTP ' . $code . ').';
			return new WP_Error( 'vinhxd_gsc_api_error', $msg );
		}

		return $body;
	}

	/**
	 * Chuẩn hoá đường dẫn URL (path không có dấu / cuối, ngoại trừ trang chủ '/').
	 */
	public static function normalize_path( $url ) {
		$path = (string) wp_parse_url( (string) $url, PHP_URL_PATH );
		$path = rawurldecode( $path );
		$path = '/' . trim( $path, '/' );
		return $path === '' ? '/' : $path;
	}

	/**
	 * Khoảng ngày cho Search Console (lùi 2 ngày vì dữ liệu GSC thường trễ 1-2 ngày).
	 */
	private static function date_range( $days = 28, $offset_days = 0 ) {
		$tz    = wp_timezone();
		$end   = ( new DateTime( 'today', $tz ) )->modify( '-' . ( 2 + $offset_days ) . ' days' );
		$start = ( clone $end )->modify( '-' . max( 0, $days - 1 ) . ' days' );
		return array( $start->format( 'Y-m-d' ), $end->format( 'Y-m-d' ) );
	}

	/**
	 * Thống kê Search Console theo trang trong 28 ngày gần nhất (cache 12h).
	 * Trả về mảng keyed theo normalized path: ['clicks', 'impressions', 'ctr', 'position', 'url']
	 */
	public static function page_stats_28d( $limit = 200 ) {
		if ( ! self::is_configured() ) {
			return new WP_Error( 'vinhxd_gsc_not_configured', 'Search Console chưa được kết nối.' );
		}
		$site_url  = self::get_site_url();
		$cache_key = 'vinhxd_gsc_pages28_' . md5( $site_url . '|' . $limit );
		$cached    = get_transient( $cache_key );
		if ( false !== $cached ) {
			return $cached;
		}

		list( $start, $end ) = self::date_range( 28, 0 );
		$res = self::query(
			array(
				'startDate'  => $start,
				'endDate'    => $end,
				'dimensions' => array( 'page' ),
				'rowLimit'   => (int) $limit,
			),
			$site_url
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}

		$by_path = array();
		foreach ( $res['rows'] ?? array() as $row ) {
			$url  = (string) ( $row['keys'][0] ?? '' );
			$path = self::normalize_path( $url );
			if ( ! isset( $by_path[ $path ] ) ) {
				$by_path[ $path ] = array(
					'path'        => $path,
					'url'         => $url,
					'clicks'      => 0,
					'impressions' => 0,
					'ctr'         => 0.0,
					'position'    => (float) ( $row['position'] ?? 0 ),
				);
			}
			$by_path[ $path ]['clicks']      += (int) round( (float) ( $row['clicks'] ?? 0 ) );
			$by_path[ $path ]['impressions'] += (int) round( (float) ( $row['impressions'] ?? 0 ) );
		}
		foreach ( $by_path as &$item ) {
			$item['ctr'] = $item['impressions'] > 0 ? $item['clicks'] / $item['impressions'] : 0.0;
		}
		unset( $item );

		uasort(
			$by_path,
			function ( $a, $b ) {
				return $b['clicks'] <=> $a['clicks'];
			}
		);

		set_transient( $cache_key, $by_path, self::CACHE_TTL );
		return $by_path;
	}

	/**
	 * Top từ khóa của 1 trang cụ thể (28 ngày, giới hạn $limit dòng, cache 12h).
	 */
	public static function top_queries_for_page( $page_url, $days = 28, $limit = 5 ) {
		if ( ! self::is_configured() ) {
			return new WP_Error( 'vinhxd_gsc_not_configured', 'Search Console chưa được kết nối.' );
		}
		$site_url  = self::get_site_url();
		$cache_key = 'vinhxd_gsc_pq_' . md5( $site_url . '|' . $page_url . '|' . $days . '|' . $limit );
		$cached    = get_transient( $cache_key );
		if ( false !== $cached ) {
			return $cached;
		}

		list( $start, $end ) = self::date_range( $days, 0 );
		$path_clean = untrailingslashit( (string) wp_parse_url( $page_url, PHP_URL_PATH ) );
		$filter_op  = ( $path_clean === '' || $path_clean === '/' ) ? 'equals' : 'contains';
		$filter_exp = ( $filter_op === 'equals' ) ? $page_url : $path_clean;

		$res = self::query(
			array(
				'startDate'             => $start,
				'endDate'               => $end,
				'dimensions'            => array( 'query' ),
				'dimensionFilterGroups' => array(
					array(
						'filters' => array(
							array(
								'dimension'  => 'page',
								'operator'   => $filter_op,
								'expression' => $filter_exp,
							),
						),
					),
				),
				'rowLimit'              => (int) $limit,
			),
			$site_url
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}

		$queries = array();
		foreach ( $res['rows'] ?? array() as $row ) {
			$queries[] = array(
				'query'       => (string) ( $row['keys'][0] ?? '' ),
				'clicks'      => (int) round( (float) ( $row['clicks'] ?? 0 ) ),
				'impressions' => (int) round( (float) ( $row['impressions'] ?? 0 ) ),
				'ctr'         => round( (float) ( $row['ctr'] ?? 0 ) * 100, 1 ),
				'position'    => round( (float) ( $row['position'] ?? 0 ), 1 ),
			);
		}

		set_transient( $cache_key, $queries, self::CACHE_TTL );
		return $queries;
	}

	/**
	 * Thống kê tổng của 1 bài viết / trang xe trong 28 ngày + 5 từ khóa hàng đầu (dùng cho Post Metabox).
	 */
	public static function post_stats_28d( $permalink ) {
		if ( ! self::is_configured() ) {
			return new WP_Error( 'vinhxd_gsc_not_configured', 'Search Console chưa được kết nối.' );
		}
		$site_url  = self::get_site_url();
		$cache_key = 'vinhxd_gsc_post_' . md5( $site_url . '|' . $permalink );
		$cached    = get_transient( $cache_key );
		if ( false !== $cached ) {
			return $cached;
		}

		list( $start, $end ) = self::date_range( 28, 0 );
		$path_clean = untrailingslashit( (string) wp_parse_url( $permalink, PHP_URL_PATH ) );
		$filter_op  = ( $path_clean === '' || $path_clean === '/' ) ? 'equals' : 'contains';
		$filter_exp = ( $filter_op === 'equals' ) ? $permalink : $path_clean;

		$totals_res = self::query(
			array(
				'startDate'             => $start,
				'endDate'               => $end,
				'dimensionFilterGroups' => array(
					array(
						'filters' => array(
							array(
								'dimension'  => 'page',
								'operator'   => $filter_op,
								'expression' => $filter_exp,
							),
						),
					),
				),
				'rowLimit'              => 1,
			),
			$site_url
		);
		if ( is_wp_error( $totals_res ) ) {
			return $totals_res;
		}

		$row    = $totals_res['rows'][0] ?? array();
		$queries = self::top_queries_for_page( $permalink, 28, 5 );
		if ( is_wp_error( $queries ) ) {
			$queries = array();
		}

		$out = array(
			'clicks'      => (int) round( (float) ( $row['clicks'] ?? 0 ) ),
			'impressions' => (int) round( (float) ( $row['impressions'] ?? 0 ) ),
			'ctr'         => round( (float) ( $row['ctr'] ?? 0 ) * 100, 1 ),
			'position'    => round( (float) ( $row['position'] ?? 0 ), 1 ),
			'queries'     => $queries,
		);

		set_transient( $cache_key, $out, self::CACHE_TTL );
		return $out;
	}

	/**
	 * So sánh kỳ hiện tại và kỳ trước (dùng cho email báo cáo và cảnh báo trang giảm > 40% click).
	 */
	public static function summary_comparison( $days = 7, $drop_threshold_pct = 40 ) {
		if ( ! self::is_configured() ) {
			return new WP_Error( 'vinhxd_gsc_not_configured', 'Search Console chưa được kết nối.' );
		}
		$site_url  = self::get_site_url();
		$cache_key = 'vinhxd_gsc_cmp_' . md5( $site_url . '|' . $days . '|' . $drop_threshold_pct );
		$cached    = get_transient( $cache_key );
		if ( false !== $cached ) {
			return $cached;
		}

		list( $cur_start, $cur_end )   = self::date_range( $days, 0 );
		list( $prev_start, $prev_end ) = self::date_range( $days, $days );

		$cur_res  = self::query( array( 'startDate' => $cur_start, 'endDate' => $cur_end, 'dimensions' => array( 'page' ), 'rowLimit' => 150 ), $site_url );
		if ( is_wp_error( $cur_res ) ) {
			return $cur_res;
		}
		$prev_res = self::query( array( 'startDate' => $prev_start, 'endDate' => $prev_end, 'dimensions' => array( 'page' ), 'rowLimit' => 150 ), $site_url );
		if ( is_wp_error( $prev_res ) ) {
			return $prev_res;
		}

		$cur_map  = array();
		$cur_sum  = 0;
		foreach ( $cur_res['rows'] ?? array() as $r ) {
			$p = self::normalize_path( $r['keys'][0] ?? '' );
			$c = (int) round( (float) ( $r['clicks'] ?? 0 ) );
			$cur_map[ $p ] = ( $cur_map[ $p ] ?? 0 ) + $c;
			$cur_sum      += $c;
		}

		$prev_map = array();
		$prev_sum = 0;
		foreach ( $prev_res['rows'] ?? array() as $r ) {
			$p = self::normalize_path( $r['keys'][0] ?? '' );
			$c = (int) round( (float) ( $r['clicks'] ?? 0 ) );
			$prev_map[ $p ] = ( $prev_map[ $p ] ?? 0 ) + $c;
			$prev_sum      += $c;
		}

		$all_paths = array_unique( array_merge( array_keys( $cur_map ), array_keys( $prev_map ) ) );
		$top_gain  = null;
		$top_drop  = null;
		$drops     = array();

		foreach ( $all_paths as $p ) {
			$c    = $cur_map[ $p ] ?? 0;
			$pr   = $prev_map[ $p ] ?? 0;
			$diff = $c - $pr;
			if ( $top_gain === null || $diff > $top_gain['diff'] ) {
				$top_gain = array( 'path' => $p, 'cur' => $c, 'prev' => $pr, 'diff' => $diff );
			}
			if ( $top_drop === null || $diff < $top_drop['diff'] ) {
				$top_drop = array( 'path' => $p, 'cur' => $c, 'prev' => $pr, 'diff' => $diff );
			}
			// Cảnh báo trang giảm > 40% click (chỉ xét trang có ít nhất 10 click kỳ trước để tránh nhiễu)
			if ( $pr >= 10 ) {
				$pct_drop = ( ( $pr - $c ) / $pr ) * 100;
				if ( $pct_drop > $drop_threshold_pct ) {
					$drops[] = array(
						'path'     => $p,
						'cur'      => $c,
						'prev'     => $pr,
						'drop_pct' => round( $pct_drop ),
					);
				}
			}
		}

		usort(
			$drops,
			function ( $a, $b ) {
				return $b['prev'] <=> $a['prev'];
			}
		);

		$delta_pct = $prev_sum > 0 ? round( ( $cur_sum - $prev_sum ) / $prev_sum * 100, 1 ) : null;

		$out = array(
			'clicks'     => $cur_sum,
			'prev_clicks'=> $prev_sum,
			'delta_pct'  => $delta_pct,
			'top_gain'   => ( $top_gain && $top_gain['diff'] > 0 ) ? $top_gain : null,
			'top_drop'   => ( $top_drop && $top_drop['diff'] < 0 ) ? $top_drop : null,
			'drops'      => array_slice( $drops, 0, 10 ),
		);

		set_transient( $cache_key, $out, self::CACHE_TTL );
		return $out;
	}
}
