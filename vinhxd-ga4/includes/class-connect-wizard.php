<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Trang Wizard 3 bước "Kết nối Google" trong menu XD Analytics (v1.18.0):
 *  Bước 1: Kết nối Google (OAuth 1 bấm / Gửi link mời 24h / Service Account dùng chung)
 *  Bước 2: Chọn tài sản tự động theo tên miền (GA4, Search Console, Google Ads + MCC)
 *  Bước 3: Sức khỏe kết nối (đèn xanh/vàng/đỏ, quyền còn thiếu, Kiểm tra, Ngắt kết nối)
 *  Cuối trang: Mục thu gọn "Tự cấu hình (nâng cao)" chứa cấu hình cũ.
 */
class Vinhxd_GA4_Connect_Wizard {

	const PAGE = 'vinhxd-ga4-connect';

	public static function init() {
		add_action( 'admin_post_vinhxd_xdc_start_oauth', array( __CLASS__, 'handle_start_oauth' ) );
		add_action( 'admin_post_vinhxd_xdc_create_invite', array( __CLASS__, 'handle_create_invite' ) );
		add_action( 'admin_post_vinhxd_xdc_disconnect', array( __CLASS__, 'handle_disconnect' ) );
		add_action( 'admin_post_vinhxd_xdc_check', array( __CLASS__, 'handle_check' ) );
		add_action( 'admin_post_vinhxd_xdc_save_assets', array( __CLASS__, 'handle_save_assets' ) );
		add_action( 'admin_post_vinhxd_xdc_enable_sa', array( __CLASS__, 'handle_enable_sa' ) );
		add_action( 'admin_post_vinhxd_xdc_save_advanced', array( __CLASS__, 'handle_save_advanced' ) );
	}

	private static function page_url( $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::PAGE ), $args ), admin_url( 'admin.php' ) );
	}

	public static function handle_start_oauth() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Không có quyền.' );
		}
		check_admin_referer( 'vinhxd_xdc_start_oauth' );

		$scopes = isset( $_POST['scopes'] ) ? sanitize_text_field( wp_unslash( $_POST['scopes'] ) ) : '';
		$url    = Vinhxd_GA4_Google_Auth::get_oauth_start_url( self::page_url(), $scopes );
		if ( is_wp_error( $url ) ) {
			wp_safe_redirect( self::page_url( array( 'xdc' => 'error', 'xdc_msg' => rawurlencode( $url->get_error_message() ) ) ) );
			exit;
		}
		wp_redirect( $url );
		exit;
	}

	public static function handle_create_invite() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Không có quyền.' );
		}
		check_admin_referer( 'vinhxd_xdc_create_invite' );

		$res = Vinhxd_GA4_Google_Auth::create_invite();
		if ( is_wp_error( $res ) || empty( $res['invite_url'] ) ) {
			$msg = is_wp_error( $res ) ? $res->get_error_message() : 'Không tạo được liên kết mời.';
			wp_safe_redirect( self::page_url( array( 'xdc' => 'error', 'xdc_msg' => rawurlencode( $msg ) ) ) );
			exit;
		}

		set_transient( 'vinhxd_ga4_last_invite_url', esc_url_raw( $res['invite_url'] ), DAY_IN_SECONDS );
		wp_safe_redirect( self::page_url( array( 'invite_created' => '1' ) ) );
		exit;
	}

	public static function handle_disconnect() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Không có quyền.' );
		}
		check_admin_referer( 'vinhxd_xdc_disconnect' );

		Vinhxd_GA4_Google_Auth::disconnect();
		delete_transient( 'vinhxd_ga4_last_invite_url' );
		wp_safe_redirect( self::page_url( array( 'disconnected' => '1' ) ) );
		exit;
	}

	public static function handle_check() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Không có quyền.' );
		}
		check_admin_referer( 'vinhxd_xdc_check' );

		Vinhxd_GA4_Google_Auth::clear_local_cache();
		$sync = Vinhxd_GA4_Google_Auth::sync_from_gateway( true );
		if ( is_wp_error( $sync ) ) {
			wp_safe_redirect( self::page_url( array( 'xdc' => 'error', 'xdc_msg' => rawurlencode( $sync->get_error_message() ) ) ) );
			exit;
		}
		wp_safe_redirect( self::page_url( array( 'checked' => '1' ) ) );
		exit;
	}

	public static function handle_save_assets() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Không có quyền.' );
		}
		check_admin_referer( 'vinhxd_xdc_save_assets' );

		$ga4_prop = preg_replace( '/\D/', '', (string) wp_unslash( $_POST['ga4_property_id'] ?? '' ) );
		$gsc_site = trim( sanitize_text_field( wp_unslash( $_POST['gsc_site_url'] ?? '' ) ) );
		$ads_raw  = sanitize_text_field( wp_unslash( $_POST['ads_account_pair'] ?? '' ) );

		update_option( 'vinhxd_ga4_property_id', $ga4_prop );
		update_option( Vinhxd_GA4_GSC_Client::OPT_SITE, $gsc_site );

		// Giá trị ads_account_pair dạng "customer_id|login_customer_id"
		if ( $ads_raw !== '' ) {
			$parts    = explode( '|', $ads_raw );
			$cid      = preg_replace( '/\D/', '', $parts[0] ?? '' );
			$login_id = preg_replace( '/\D/', '', $parts[1] ?? '' );
			update_option( 'vinhxd_ads_customer_id', $cid );
			update_option( 'vinhxd_ads_login_customer_id', $login_id );
		} elseif ( isset( $_POST['ads_customer_id_manual'] ) ) {
			update_option( 'vinhxd_ads_customer_id', preg_replace( '/\D/', '', (string) wp_unslash( $_POST['ads_customer_id_manual'] ) ) );
			update_option( 'vinhxd_ads_login_customer_id', preg_replace( '/\D/', '', (string) wp_unslash( $_POST['ads_login_customer_id_manual'] ?? '' ) ) );
		}

		// Nếu tìm thấy measurement_id đi kèm property đã chọn và hiện tại đang trống → tự điền
		$auto_mid = sanitize_text_field( wp_unslash( $_POST['ga4_auto_mid_' . $ga4_prop] ?? '' ) );
		if ( $auto_mid !== '' && get_option( 'vinhxd_ga4_measurement_id', '' ) === '' ) {
			update_option( 'vinhxd_ga4_measurement_id', $auto_mid );
		}

		wp_safe_redirect( self::page_url( array( 'assets_saved' => '1' ) ) );
		exit;
	}

	public static function handle_enable_sa() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Không có quyền.' );
		}
		check_admin_referer( 'vinhxd_xdc_enable_sa' );

		$reg = Vinhxd_GA4_Google_Auth::register_site();
		if ( is_wp_error( $reg ) ) {
			wp_safe_redirect( self::page_url( array( 'xdc' => 'error', 'xdc_msg' => rawurlencode( $reg->get_error_message() ) ) ) );
			exit;
		}
		update_option( Vinhxd_GA4_Google_Auth::OPT_MODE, 'sa', false );
		update_option( Vinhxd_GA4_Google_Auth::OPT_CONNECTED, '1', false );
		update_option( Vinhxd_GA4_Google_Auth::OPT_RECONNECT, '0', false );
		wp_safe_redirect( self::page_url( array( 'sa_enabled' => '1' ) ) );
		exit;
	}

	public static function handle_save_advanced() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Không có quyền.' );
		}
		check_admin_referer( 'vinhxd_xdc_save_advanced' );

		$gw = esc_url_raw( trim( (string) wp_unslash( $_POST['xdc_gateway_url'] ?? '' ) ) );
		update_option( Vinhxd_GA4_Google_Auth::OPT_GATEWAY, $gw, false );
		wp_safe_redirect( self::page_url( array( 'adv_saved' => '1' ) ) );
		exit;
	}

	private static function light( $state, $text ) {
		$map = array(
			'green'  => array( '#15803d', '#dcfce7', '●' ),
			'yellow' => array( '#a16207', '#fef9c3', '●' ),
			'red'    => array( '#b91c1c', '#fee2e2', '●' ),
		);
		$c = $map[ $state ] ?? $map['red'];
		return '<span style="display:inline-flex;align-items:center;gap:6px;padding:4px 10px;border-radius:99px;font-size:12.5px;font-weight:600;color:' . $c[0] . ';background:' . $c[1] . ';">' . $c[2] . ' ' . esc_html( $text ) . '</span>';
	}

	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// Nếu vừa quay về từ /oauth/callback?xdc=ok → tự động đồng bộ token & scopes từ cổng
		if ( isset( $_GET['xdc'] ) && $_GET['xdc'] === 'ok' ) {
			Vinhxd_GA4_Google_Auth::sync_from_gateway( true );
		}

		$connected     = Vinhxd_GA4_Google_Auth::is_xdc_connected();
		$reconnect_req = Vinhxd_GA4_Google_Auth::is_reconnect_required();
		$email         = Vinhxd_GA4_Google_Auth::get_connected_email();
		$mode          = Vinhxd_GA4_Google_Auth::get_mode();
		$has_ga4_scope = Vinhxd_GA4_Google_Auth::has_scope( Vinhxd_GA4_Google_Auth::SCOPE_GA4 );
		$has_gsc_scope = Vinhxd_GA4_Google_Auth::has_scope( Vinhxd_GA4_Google_Auth::SCOPE_GSC );
		$has_ads_scope = Vinhxd_GA4_Google_Auth::has_scope( Vinhxd_GA4_Google_Auth::SCOPE_ADS );
		$mcc_customers = Vinhxd_GA4_Google_Auth::get_mcc_customers();
		$sa_email      = (string) get_option( Vinhxd_GA4_Google_Auth::OPT_SA_EMAIL, '' );
		if ( $sa_email === '' ) {
			$health = Vinhxd_GA4_Google_Auth::fetch_gateway_health();
			if ( is_array( $health ) && ! empty( $health['sa_email'] ) ) {
				$sa_email = sanitize_email( $health['sa_email'] );
			}
		}

		$cur_ga4 = get_option( 'vinhxd_ga4_property_id', '' );
		$cur_gsc = Vinhxd_GA4_GSC_Client::get_site_url();
		$cur_ads = get_option( 'vinhxd_ads_customer_id', '' );
		$cur_lid = get_option( 'vinhxd_ads_login_customer_id', '' );

		$last_invite = (string) get_transient( 'vinhxd_ga4_last_invite_url' );

		// Trạng thái đèn sức khoẻ cho 3 dịch vụ
		$ga4_ready = Vinhxd_GA4_Google_Auth::is_ga4_ready();
		$gsc_ready = Vinhxd_GA4_Google_Auth::is_gsc_ready();
		$ads_ready = Vinhxd_GA4_Google_Auth::is_ads_ready();

		$ga4_light = $reconnect_req ? array( 'red', 'Cần kết nối lại' ) : ( $ga4_ready ? array( 'green', 'Đã kết nối (' . $cur_ga4 . ')' ) : ( ( $connected && $has_ga4_scope ) ? array( 'yellow', 'Chưa chọn Property' ) : array( 'red', 'Chưa kết nối' ) ) );
		$gsc_light = $reconnect_req ? array( 'red', 'Cần kết nối lại' ) : ( $gsc_ready ? array( 'green', 'Đã kết nối (' . $cur_gsc . ')' ) : ( ( $connected && $has_gsc_scope ) ? array( 'yellow', 'Chưa chọn Site' ) : array( 'red', 'Chưa kết nối' ) ) );
		$ads_light = $reconnect_req ? array( 'red', 'Cần kết nối lại' ) : ( $ads_ready ? array( 'green', 'Đã kết nối (' . $cur_ads . ( Vinhxd_GA4_Google_Auth::is_ads_mcc_mode() ? ' · MCC' : '' ) . ')' ) : ( ( ( $connected && $has_ads_scope ) || ! empty( $mcc_customers ) ) ? array( 'yellow', 'Chưa chọn tài khoản Ads' ) : array( 'red', 'Chưa kết nối' ) ) );

		$missing_scopes = array();
		if ( $connected && $mode === 'oauth' ) {
			if ( ! $has_ga4_scope ) {
				$missing_scopes[] = 'Google Analytics (GA4)';
			}
			if ( ! $has_gsc_scope ) {
				$missing_scopes[] = 'Google Search Console';
			}
			if ( ! $has_ads_scope && empty( $mcc_customers ) ) {
				$missing_scopes[] = 'Google Ads';
			}
		}

		// Tải danh sách tài sản ở Bước 2 nếu đã kết nối OAuth (không lỗi)
		$ga4_props    = array();
		$gsc_sites    = array();
		$ads_accounts = array();
		$discovery_err = array();

		if ( $connected && ! $reconnect_req && $mode !== 'sa' ) {
			if ( $has_ga4_scope ) {
				$res = Vinhxd_GA4_Client::list_properties_for_wizard();
				if ( is_wp_error( $res ) ) {
					$discovery_err[] = 'GA4: ' . $res->get_error_message();
				} else {
					$ga4_props = $res;
				}
			}
			if ( $has_gsc_scope ) {
				$res = Vinhxd_GA4_GSC_Client::sites_list();
				if ( is_wp_error( $res ) ) {
					$discovery_err[] = 'Search Console: ' . $res->get_error_message();
				} else {
					$gsc_sites = $res;
				}
			}
			if ( $has_ads_scope || ! empty( $mcc_customers ) ) {
				$ads_client = Vinhxd_Ads_Settings::get_client();
				$res        = $ads_client->list_accessible_customers_detailed();
				if ( is_wp_error( $res ) ) {
					$discovery_err[] = 'Google Ads: ' . $res->get_error_message();
				} else {
					$ads_accounts = $res;
				}
			}
		}

		// Tự động chọn sẵn theo tên miền nếu chưa lưu
		$pre_ga4 = $cur_ga4;
		if ( $pre_ga4 === '' && ! empty( $ga4_props ) ) {
			foreach ( $ga4_props as $p ) {
				if ( ! empty( $p['matched_domain'] ) ) {
					$pre_ga4 = $p['property_id'];
					break;
				}
			}
			if ( $pre_ga4 === '' && count( $ga4_props ) === 1 ) {
				$pre_ga4 = $ga4_props[0]['property_id'];
			}
		}

		$pre_gsc = $cur_gsc;
		if ( $pre_gsc === '' && ! empty( $gsc_sites ) ) {
			$pre_gsc = Vinhxd_GA4_GSC_Client::auto_detect_site_url( $gsc_sites );
		}

		$pre_ads_pair = $cur_ads ? ( $cur_ads . '|' . $cur_lid ) : '';
		if ( $pre_ads_pair === '' && count( $ads_accounts ) === 1 ) {
			$pre_ads_pair = $ads_accounts[0]['customer_id'] . '|' . $ads_accounts[0]['login_customer_id'];
		}
		?>
		<style>
			.xdc-wrap { max-width:960px; }
			.xdc-card { background:#fff; border:1px solid #dcdcde; border-radius:10px; padding:20px 24px; margin:16px 0; }
			.xdc-card h2 { margin:0 0 8px; font-size:16px; display:flex; align-items:center; gap:8px; }
			.xdc-step { display:inline-flex; width:24px; height:24px; border-radius:50%; background:#0E9577; color:#fff; font-size:13px; font-weight:700; align-items:center; justify-content:center; }
			.xdc-actions { display:flex; gap:10px; flex-wrap:wrap; align-items:center; margin-top:12px; }
			.xdc-btn-primary { background:#0E9577 !important; border-color:#0b7c63 !important; color:#fff !important; }
			.xdc-btn-primary:hover { background:#0b7c63 !important; }
			.xdc-health-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(240px,1fr)); gap:12px; margin-top:12px; }
			.xdc-health-item { border:1px solid #e5e7eb; border-radius:8px; padding:12px 14px; background:#fafafa; }
			.xdc-invite-box { background:#f0fdf9; border:1px solid #99f6e4; border-radius:8px; padding:12px 14px; margin-top:14px; }
		</style>

		<div class="wrap xdc-wrap">
			<h1>XD Analytics — Kết nối Google <small style="font-size:13px;color:#646970;">qua XD Connect</small></h1>
			<p>Kết nối 1 lần duy nhất để đồng bộ <strong>Google Analytics (GA4)</strong>, <strong>Google Search Console</strong> và <strong>Google Ads</strong> (chặn IP click tặc) mà không cần tự tạo Google Cloud project.</p>

			<?php if ( isset( $_GET['xdc'] ) && $_GET['xdc'] === 'ok' ) : ?>
				<div class="notice notice-success is-dismissible"><p>✅ Đã kết nối tài khoản Google thành công! Hãy xác nhận tài sản ở <strong>Bước 2</strong> bên dưới.</p></div>
			<?php elseif ( isset( $_GET['xdc'] ) && $_GET['xdc'] === 'error' ) : ?>
				<div class="notice notice-error"><p><strong>Lỗi kết nối:</strong> <?php echo esc_html( rawurldecode( (string) ( $_GET['xdc_msg'] ?? '' ) ) ); ?></p></div>
			<?php endif; ?>
			<?php if ( isset( $_GET['assets_saved'] ) ) : ?>
				<div class="notice notice-success is-dismissible"><p>✅ Đã lưu cấu hình tài sản Google cho website.</p></div>
			<?php endif; ?>
			<?php if ( isset( $_GET['checked'] ) ) : ?>
				<div class="notice notice-success is-dismissible"><p>✅ Kết nối với cổng XD Connect hoạt động bình thường.</p></div>
			<?php endif; ?>
			<?php if ( isset( $_GET['disconnected'] ) ) : ?>
				<div class="notice notice-info is-dismissible"><p>Đã ngắt kết nối XD Connect.</p></div>
			<?php endif; ?>
			<?php if ( isset( $_GET['sa_enabled'] ) ) : ?>
				<div class="notice notice-success is-dismissible"><p>✅ Đã chuyển sang chế độ Service Account dùng chung. Điền Property ID / Search Console URL ở Bước 2 để hoàn tất.</p></div>
			<?php endif; ?>

			<!-- ==================== BƯỚC 1: KẾT NỐI ==================== -->
			<div class="xdc-card">
				<h2><span class="xdc-step">1</span> Kết nối tài khoản Google</h2>
				<p class="description">Chọn đăng nhập trực tiếp nếu bạn là chủ tài khoản Google, hoặc tạo liên kết mời (hạn 24 giờ) để gửi cho chủ đại lý bấm xác nhận hộ.</p>

				<div class="xdc-actions">
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:0;">
						<?php wp_nonce_field( 'vinhxd_xdc_start_oauth' ); ?>
						<input type="hidden" name="action" value="vinhxd_xdc_start_oauth" />
						<button type="submit" class="button button-primary button-hero xdc-btn-primary">
							<?php echo $connected ? 'Kết nối lại / Đổi tài khoản Google' : 'Kết nối Google'; ?>
						</button>
					</form>

					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:0;">
						<?php wp_nonce_field( 'vinhxd_xdc_create_invite' ); ?>
						<input type="hidden" name="action" value="vinhxd_xdc_create_invite" />
						<button type="submit" class="button button-secondary button-hero">Gửi link cho chủ tài khoản</button>
					</form>
				</div>

				<?php if ( $last_invite ) : ?>
					<div class="xdc-invite-box">
						<p style="margin:0 0 8px;"><strong>Liên kết mời kết nối Google (hiệu lực 24 giờ, dùng 1 lần):</strong></p>
						<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
							<input type="text" id="xdc-invite-input" readonly class="large-text code" style="flex:1;min-width:260px;" value="<?php echo esc_attr( $last_invite ); ?>" />
							<button type="button" class="button" onclick="var el=document.getElementById('xdc-invite-input');el.select();navigator.clipboard&&navigator.clipboard.writeText(el.value);this.textContent='Đã sao chép!';">Sao chép link</button>
							<a class="button" target="_blank" rel="noopener" href="<?php echo esc_url( 'https://zalo.me/share?url=' . rawurlencode( $last_invite ) ); ?>">Gửi qua Zalo</a>
						</div>
						<p class="description" style="margin:6px 0 0;">Sau khi chủ tài khoản bấm xong, quay lại trang này và bấm nút <strong>Kiểm tra kết nối</strong> ở Bước 3.</p>
					</div>
				<?php endif; ?>

				<?php if ( $sa_email ) : ?>
					<details style="margin-top:16px;">
						<summary style="cursor:pointer;font-weight:600;color:#2271b1;">Hoặc: Cấp quyền bằng email (không cần đăng nhập OAuth)</summary>
						<div style="margin-top:10px;padding:12px 14px;background:#f9fafb;border-radius:6px;">
							<p style="margin-top:0;">Thêm email sau vào quyền xem (Viewer / Read-only) của các dịch vụ bạn muốn dùng:</p>
							<div style="display:flex;gap:8px;align-items:center;margin-bottom:10px;">
								<code id="xdc-sa-email" style="padding:6px 10px;background:#fff;border:1px solid #dcdcde;border-radius:4px;"><?php echo esc_html( $sa_email ); ?></code>
								<button type="button" class="button button-small" onclick="navigator.clipboard&&navigator.clipboard.writeText(document.getElementById('xdc-sa-email').textContent);this.textContent='Đã sao chép!';">Sao chép email</button>
							</div>
							<ul style="margin:0 0 12px;padding-left:18px;font-size:13px;line-height:1.6;">
								<li><strong>GA4:</strong> Quản trị → Quản lý quyền truy cập thuộc tính → Thêm người dùng → quyền <em>Người xem (Viewer)</em>.</li>
								<li><strong>Search Console:</strong> Cài đặt → Người dùng và quyền → Thêm người dùng → quyền <em>Hạn chế / Đầy đủ</em>.</li>
								<li><strong>Google Ads:</strong> Công cụ → Quyền truy cập và bảo mật → Thêm người dùng (Standard).</li>
							</ul>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
								<?php wp_nonce_field( 'vinhxd_xdc_enable_sa' ); ?>
								<input type="hidden" name="action" value="vinhxd_xdc_enable_sa" />
								<button type="submit" class="button">Kích hoạt chế độ Cấp quyền bằng email</button>
							</form>
						</div>
					</details>
				<?php endif; ?>
			</div>

			<!-- ==================== BƯỚC 2: CHỌN TÀI SẢN ==================== -->
			<div class="xdc-card">
				<h2><span class="xdc-step">2</span> Chọn tài sản cho website <code><?php echo esc_html( wp_parse_url( home_url(), PHP_URL_HOST ) ); ?></code></h2>
				<?php if ( ! $connected && empty( $mcc_customers ) ) : ?>
					<p class="description">Hoàn tất Bước 1 trước để tự động tải danh sách GA4, Search Console và Google Ads của bạn.</p>
				<?php else : ?>
					<?php if ( ! empty( $discovery_err ) ) : ?>
						<div class="notice notice-warning inline"><p><?php echo esc_html( implode( ' | ', $discovery_err ) ); ?></p></div>
					<?php endif; ?>

					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<?php wp_nonce_field( 'vinhxd_xdc_save_assets' ); ?>
						<input type="hidden" name="action" value="vinhxd_xdc_save_assets" />

						<table class="form-table">
							<tr>
								<th><label for="ga4_property_id">Google Analytics (GA4)</label></th>
								<td>
									<?php if ( ! empty( $ga4_props ) ) : ?>
										<select name="ga4_property_id" id="ga4_property_id" class="regular-text">
											<option value="">— Không dùng / Chọn sau —</option>
											<?php foreach ( $ga4_props as $p ) : ?>
												<option value="<?php echo esc_attr( $p['property_id'] ); ?>" <?php selected( $pre_ga4, $p['property_id'] ); ?>>
													<?php echo esc_html( $p['display_name'] . ' (' . $p['property_id'] . ')' . ( $p['account_name'] ? ' — ' . $p['account_name'] : '' ) . ( ! empty( $p['matched_domain'] ) ? ' ★ Khớp tên miền' : '' ) ); ?>
												</option>
											<?php endforeach; ?>
										</select>
										<?php foreach ( $ga4_props as $p ) : if ( ! empty( $p['measurement_id'] ) ) : ?>
											<input type="hidden" name="ga4_auto_mid_<?php echo esc_attr( $p['property_id'] ); ?>" value="<?php echo esc_attr( $p['measurement_id'] ); ?>" />
										<?php endif; endforeach; ?>
									<?php else : ?>
										<input type="text" name="ga4_property_id" id="ga4_property_id" class="regular-text" value="<?php echo esc_attr( $cur_ga4 ); ?>" placeholder="VD: 123456789" />
										<p class="description">Nhập GA4 Property ID (dạng số).</p>
									<?php endif; ?>
								</td>
							</tr>
							<tr>
								<th><label for="gsc_site_url">Google Search Console</label></th>
								<td>
									<?php if ( ! empty( $gsc_sites ) ) : ?>
										<select name="gsc_site_url" id="gsc_site_url" class="regular-text">
											<option value="">— Không dùng / Chọn sau —</option>
											<?php foreach ( $gsc_sites as $s ) : ?>
												<option value="<?php echo esc_attr( $s['siteUrl'] ); ?>" <?php selected( $pre_gsc, $s['siteUrl'] ); ?>>
													<?php echo esc_html( $s['siteUrl'] ); ?>
												</option>
											<?php endforeach; ?>
										</select>
									<?php else : ?>
										<input type="text" name="gsc_site_url" id="gsc_site_url" class="regular-text" value="<?php echo esc_attr( $cur_gsc ); ?>" placeholder="VD: sc-domain:<?php echo esc_attr( wp_parse_url( home_url(), PHP_URL_HOST ) ); ?>" />
										<p class="description">Dạng <code>sc-domain:tenmien.vn</code> hoặc <code>https://tenmien.vn/</code>.</p>
									<?php endif; ?>
								</td>
							</tr>
							<tr>
								<th><label for="ads_account_pair">Google Ads (Chặn IP)</label></th>
								<td>
									<?php if ( ! empty( $ads_accounts ) ) : ?>
										<select name="ads_account_pair" id="ads_account_pair" class="regular-text">
											<option value="">— Không dùng / Chọn sau —</option>
											<?php foreach ( $ads_accounts as $a ) :
												$val = $a['customer_id'] . '|' . $a['login_customer_id'];
												$fmt = preg_replace( '/(\d{3})(\d{3})(\d+)/', '$1-$2-$3', $a['customer_id'] );
												$lbl = $a['name'] . ' (' . $fmt . ')' . ( ! empty( $a['via_mcc'] ) ? ' [MCC Vĩnh XD]' : ( $a['login_customer_id'] ? ' [MCC ' . $a['login_customer_id'] . ']' : '' ) );
											?>
												<option value="<?php echo esc_attr( $val ); ?>" <?php selected( $pre_ads_pair, $val ); ?>>
													<?php echo esc_html( $lbl ); ?>
												</option>
											<?php endforeach; ?>
										</select>
									<?php else : ?>
										<input type="text" name="ads_customer_id_manual" class="regular-text" value="<?php echo esc_attr( $cur_ads ); ?>" placeholder="Customer ID (VD: 1234567890)" /><br>
										<input type="text" name="ads_login_customer_id_manual" class="regular-text" style="margin-top:6px;" value="<?php echo esc_attr( $cur_lid ); ?>" placeholder="Login Customer ID / MCC (tuỳ chọn)" />
									<?php endif; ?>
								</td>
							</tr>
						</table>

						<?php submit_button( 'Xác nhận & Lưu tài sản', 'primary xdc-btn-primary' ); ?>
					</form>
				<?php endif; ?>
			</div>

			<!-- ==================== BƯỚC 3: SỨC KHỎE KẾT NỐI ==================== -->
			<div class="xdc-card">
				<h2><span class="xdc-step">3</span> Sức khỏe kết nối</h2>
				<?php if ( $email ) : ?>
					<p style="margin:4px 0 10px;">Tài khoản Google đang kết nối: <strong><?php echo esc_html( $email ); ?></strong>
						<?php if ( $mode === 'sa' ) : ?><span style="color:#646970;">(Chế độ Service Account)</span><?php endif; ?>
					</p>
				<?php endif; ?>

				<div class="xdc-health-grid">
					<div class="xdc-health-item">
						<div style="font-weight:600;margin-bottom:6px;">Google Analytics (GA4)</div>
						<?php echo self::light( $ga4_light[0], $ga4_light[1] ); // phpcs:ignore ?>
					</div>
					<div class="xdc-health-item">
						<div style="font-weight:600;margin-bottom:6px;">Google Search Console</div>
						<?php echo self::light( $gsc_light[0], $gsc_light[1] ); // phpcs:ignore ?>
					</div>
					<div class="xdc-health-item">
						<div style="font-weight:600;margin-bottom:6px;">Google Ads (Chặn IP)</div>
						<?php echo self::light( $ads_light[0], $ads_light[1] ); // phpcs:ignore ?>
					</div>
				</div>

				<?php if ( ! empty( $missing_scopes ) ) : ?>
					<div class="notice notice-warning inline" style="margin-top:14px;">
						<p><strong>Thiếu quyền truy cập:</strong> Tài khoản Google chưa cấp quyền cho <strong><?php echo esc_html( implode( ', ', $missing_scopes ) ); ?></strong> (có thể bạn đã bỏ tick ở màn hình xác nhận).</p>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-bottom:8px;">
							<?php wp_nonce_field( 'vinhxd_xdc_start_oauth' ); ?>
							<input type="hidden" name="action" value="vinhxd_xdc_start_oauth" />
							<button type="submit" class="button button-primary">Cấp thêm quyền</button>
						</form>
					</div>
				<?php endif; ?>

				<div class="xdc-actions" style="margin-top:16px;">
					<?php if ( Vinhxd_GA4_Google_Auth::is_registered() ) : ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:0;">
							<?php wp_nonce_field( 'vinhxd_xdc_check' ); ?>
							<input type="hidden" name="action" value="vinhxd_xdc_check" />
							<button type="submit" class="button">Kiểm tra kết nối</button>
						</form>
					<?php endif; ?>

					<?php if ( $connected ) : ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:0;">
							<?php wp_nonce_field( 'vinhxd_xdc_disconnect' ); ?>
							<input type="hidden" name="action" value="vinhxd_xdc_disconnect" />
							<button type="submit" class="button" onclick="return confirm('Ngắt kết nối Google qua XD Connect?');">Ngắt kết nối</button>
						</form>
					<?php endif; ?>
				</div>
			</div>

			<!-- ==================== TỰ CẤU HÌNH (NÂNG CAO) ==================== -->
			<details class="xdc-card">
				<summary style="cursor:pointer;font-weight:600;font-size:14px;">⚙ Tự cấu hình (nâng cao — dành cho kỹ thuật viên hoặc dùng Cloud project riêng)</summary>
				<div style="margin-top:14px;">
					<p class="description">Nếu website đang chạy bằng cấu hình cũ từ bản 1.17 (Service Account JSON cho GA4 hoặc OAuth Client riêng cho Google Ads), mọi thứ vẫn tiếp tục hoạt động bình thường.</p>
					<p>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=vinhxd-ga4-settings' ) ); ?>" class="button">Cấu hình GA4 Service Account JSON cũ</a>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=vinhxd-ga4-ads' ) ); ?>" class="button">Cấu hình Google Ads OAuth riêng cũ</a>
					</p>
					<hr style="margin:16px 0;" />
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<?php wp_nonce_field( 'vinhxd_xdc_save_advanced' ); ?>
						<input type="hidden" name="action" value="vinhxd_xdc_save_advanced" />
						<table class="form-table">
							<tr>
								<th><label for="xdc_gateway_url">URL cổng XD Connect (tuỳ chọn)</label></th>
								<td>
									<input type="url" name="xdc_gateway_url" id="xdc_gateway_url" class="regular-text code" value="<?php echo esc_attr( get_option( Vinhxd_GA4_Google_Auth::OPT_GATEWAY, '' ) ); ?>" placeholder="<?php echo esc_attr( Vinhxd_GA4_Google_Auth::DEFAULT_GATEWAY ); ?>" />
									<p class="description">Để trống để dùng cổng mặc định <code><?php echo esc_html( Vinhxd_GA4_Google_Auth::DEFAULT_GATEWAY ); ?></code>. Chỉ đổi khi kiểm thử trên staging.</p>
								</td>
							</tr>
						</table>
						<?php submit_button( 'Lưu cấu hình nâng cao', 'secondary' ); ?>
					</form>
				</div>
			</details>
		</div>
		<?php
	}
}

Vinhxd_GA4_Connect_Wizard::init();
