<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Giao diện trang "Chuyển Đổi" (Nhật ký quảng cáo & chuyển đổi) - v1.15:
 * đọc từ bảng database, phân trang, lọc theo thời gian / nguồn / trạng thái lead / tìm kiếm,
 * cập nhật trạng thái lead + ghi chú ngay trên bảng, bảng hiệu quả theo từ khóa, xuất CSV.
 */
class Vinhxd_GA4_Log_Admin {

	const PER_PAGE = 50;

	/** Quyền xem nhật ký & cập nhật trạng thái lead. Đổi qua filter, VD cho Editor (sale) dùng: return 'edit_others_posts'; */
	public static function cap() {
		return apply_filters( 'vinhxd_ga4_log_capability', 'manage_options' );
	}

	public static function init() {
		add_action( 'wp_ajax_vinhxd_ga4_lead_status', array( __CLASS__, 'ajax_lead_status' ) );
		add_action( 'admin_post_vinhxd_ga4_export_logs', array( __CLASS__, 'export_csv' ) );
	}

	/** Đọc bộ lọc từ URL */
	public static function get_args() {
		$range = isset( $_GET['log_range'] ) ? sanitize_key( wp_unslash( $_GET['log_range'] ) ) : '30d';
		if ( ! in_array( $range, array( 'today', '7d', '30d', '90d', 'all' ), true ) ) $range = '30d';

		$filter = isset( $_GET['log_filter'] ) ? sanitize_key( wp_unslash( $_GET['log_filter'] ) ) : 'all';
		if ( ! in_array( $filter, array( 'all', 'conversion', 'frequent' ), true ) ) $filter = 'all';

		$status = isset( $_GET['log_status'] ) ? sanitize_key( wp_unslash( $_GET['log_status'] ) ) : 'all';
		if ( $status !== 'all' && ! isset( Vinhxd_GA4_Log_Store::LEAD_STATUSES[ $status ] ) ) $status = 'all';

		return array(
			'range'  => $range,
			'from'   => Vinhxd_GA4_Log_Store::range_start( $range ),
			'filter' => $filter,
			'source' => isset( $_GET['log_source'] ) ? sanitize_text_field( wp_unslash( $_GET['log_source'] ) ) : 'all',
			'status' => $status,
			'search' => isset( $_GET['log_search'] ) ? sanitize_text_field( wp_unslash( $_GET['log_search'] ) ) : '',
		);
	}

	// ============================================================
	// AJAX: cập nhật trạng thái lead
	// ============================================================

	public static function ajax_lead_status() {
		check_ajax_referer( 'vinhxd_ga4_lead_status', 'nonce' );
		if ( ! current_user_can( self::cap() ) ) wp_send_json_error( 'Không có quyền.' );

		$id     = isset( $_POST['id'] ) ? (int) $_POST['id'] : 0;
		$status = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : '';
		$note   = isset( $_POST['note'] ) ? sanitize_text_field( wp_unslash( $_POST['note'] ) ) : null;

		if ( ! $id || ! Vinhxd_GA4_Log_Store::update_status( $id, $status, $note ) ) {
			wp_send_json_error( 'Không lưu được, vui lòng thử lại.' );
		}
		wp_send_json_success( array( 'label' => Vinhxd_GA4_Log_Store::status_label( $status ) ) );
	}

	// ============================================================
	// XUẤT CSV (theo đúng bộ lọc đang xem)
	// ============================================================

	public static function export_csv() {
		if ( ! current_user_can( self::cap() ) ) wp_die( 'Không có quyền.' );
		check_admin_referer( 'vinhxd_ga4_export_logs' );

		$args = self::get_args();
		$name = 'nhat-ky-chuyen-doi-' . wp_date( 'Y-m-d-His' ) . '.csv';

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=' . $name );

		$out = fopen( 'php://output', 'w' );
		fwrite( $out, "\xEF\xBB\xBF" ); // BOM để Excel đọc đúng tiếng Việt
		fwrite( $out, Vinhxd_GA4_Internal_Tracking::csv_row( array( 'Thời gian', 'IP', 'Hành động', 'Từ khóa', 'Thiết bị', 'Nguồn', 'Lượt', 'Referrer', 'Link đích', 'Tên chuyển đổi', 'Trang nguồn', 'Device ID', 'Nghi vấn', 'Trạng thái lead', 'Ghi chú' ) ) );

		$offset = 0;
		do {
			$rows = Vinhxd_GA4_Log_Store::query( $args, 1000, $offset );
			foreach ( $rows as $r ) {
				$is_conv = in_array( $r->action, Vinhxd_GA4_Log_Store::CONVERSION_ACTIONS, true );
				fwrite( $out, Vinhxd_GA4_Internal_Tracking::csv_row( array(
					$r->created_at, $r->ip, Vinhxd_GA4_Log_Store::action_label( $r->action ), $r->keyword, $r->device, $r->source,
					$r->hit_count, $r->referrer, $r->destination_url, Vinhxd_GA4_Internal_Tracking::resolve_conversion_name( $r->conversion_name ),
					$r->source_page, $r->device_id, $r->risk_flags,
					$is_conv ? Vinhxd_GA4_Log_Store::status_label( $r->lead_status ) : '', $r->lead_note,
				) ) );
			}
			$offset += 1000;
		} while ( count( $rows ) === 1000 && $offset < 100000 );

		fclose( $out );
		exit;
	}

	// ============================================================
	// TRANG NHẬT KÝ
	// ============================================================

	public static function render() {
		if ( ! current_user_can( self::cap() ) ) return;

		$args  = self::get_args();
		$paged = max( 1, isset( $_GET['paged'] ) ? (int) $_GET['paged'] : 1 );
		Vinhxd_GA4_Chatbot_Bridge::sync_from_chatbot(); // lấy trạng thái sale vừa đổi bên Chatbot – Khách

		$ga4_configured = Vinhxd_GA4_Google_Auth::is_ga4_ready();
		$ads_configured = Vinhxd_GA4_Google_Auth::is_ads_ready();
		$can_block      = current_user_can( 'manage_options' );

		$total = Vinhxd_GA4_Log_Store::count( $args );
		$rows  = Vinhxd_GA4_Log_Store::query( $args, self::PER_PAGE, ( $paged - 1 ) * self::PER_PAGE );
		$stats = Vinhxd_GA4_Log_Store::stats( $args );
		$kw    = Vinhxd_GA4_Log_Store::keyword_report( $args );
		$ip_visit_count = Vinhxd_GA4_Log_Store::visit_counts_for_ips( wp_list_pluck( $rows, 'ip' ) );

		$base_url = admin_url( 'admin.php?page=vinhxd-ga4-logs' );
		$keep_qs  = array_filter( array(
			'log_range'  => $args['range'] !== '30d' ? $args['range'] : '',
			'log_filter' => $args['filter'] !== 'all' ? $args['filter'] : '',
			'log_source' => $args['source'] !== 'all' ? $args['source'] : '',
			'log_status' => $args['status'] !== 'all' ? $args['status'] : '',
			'log_search' => $args['search'],
		) );
		$export_url = wp_nonce_url( add_query_arg( array_merge( $keep_qs, array( 'action' => 'vinhxd_ga4_export_logs' ) ), admin_url( 'admin-post.php' ) ), 'vinhxd_ga4_export_logs' );
		?>
		<style>
			#ads-logs-wrap { max-width:1400px; font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif; }
			#ads-logs-wrap h1 { color:#0E9577; font-size:22px; font-weight:700; margin-bottom:4px; }
			.ads-notice { background:#f0fdf9; border-left:4px solid #0E9577; padding:12px 16px; border-radius:4px; margin-bottom:12px; font-size:13.5px; color:#1a1a1a; }
			.ads-notice a { color:#0E9577; font-weight:600; text-decoration:none; }
			.ads-notice-ga { background:#fffbea; border-left:4px solid #dba617; padding:12px 16px; border-radius:4px; margin-bottom:12px; font-size:13.5px; color:#1a1a1a; }
			.ads-notice-ga a { color:#b8860b; font-weight:600; }
			.ads-toolbar { display:flex; align-items:center; justify-content:space-between; background:#fff; border:1px solid #e5e7eb; border-radius:8px; padding:12px 16px; margin-bottom:16px; flex-wrap:wrap; gap:10px; }
			.ads-toolbar form { margin:0; display:flex; align-items:center; gap:8px; flex-wrap:wrap; }
			.ads-filters { display:flex; gap:6px; flex-wrap:wrap; }
			.ads-filters input[type=radio] { display:none; }
			.ads-filters label { padding:7px 14px; border-radius:6px; font-size:13px; font-weight:500; cursor:pointer; border:1.5px solid #e5e7eb; color:#555; background:#fafafa; transition:all .15s; user-select:none; }
			.ads-filters input[type=radio]:checked + label { background:#0E9577; border-color:#0E9577; color:#fff; }
			.ads-filters label:hover { border-color:#0E9577; color:#0E9577; }
			.ads-filters input[type=radio]:checked + label:hover { color:#fff; }
			.ads-toolbar select, .ads-toolbar input[type=search] { padding:6px 10px; border-radius:6px; border:1.5px solid #e5e7eb; font-size:13px; background:#fafafa; min-height:34px; }
			.ads-toolbar-right { display:flex; gap:8px; align-items:center; }
			.ads-btn { display:inline-flex; align-items:center; gap:6px; background:#fff; color:#0E9577 !important; padding:7px 14px; border-radius:6px; font-size:13px; font-weight:600; text-decoration:none !important; border:1.5px solid #0E9577; cursor:pointer; }
			.ads-btn:hover { background:#f0fdf9; }
			.ads-btn-danger { display:inline-flex; align-items:center; gap:6px; background:#fff; color:#dc2626 !important; padding:7px 14px; border-radius:6px; font-size:13px; font-weight:600; text-decoration:none !important; border:1.5px solid #fca5a5; cursor:pointer; }
			.ads-btn-danger:hover { background:#fee2e2; border-color:#dc2626; }
			.ads-meta { font-size:12.5px; color:#888; margin:6px 0 10px; }
			.ads-meta strong { color:#0E9577; }
			.ads-success-msg { background:#f0fdf9; border-left:4px solid #0E9577; padding:10px 16px; border-radius:4px; margin-bottom:14px; font-size:13.5px; color:#065f46; }
			#ads-logs-wrap table.xd-log { border-radius:8px; overflow:hidden; border:1px solid #e5e7eb; border-collapse:separate; border-spacing:0; width:100%; font-size:13px; background:#fff; }
			#ads-logs-wrap table.xd-log thead tr { background:#0E9577 !important; }
			#ads-logs-wrap table.xd-log thead th { color:#fff !important; font-weight:600; padding:11px 12px; border:none; font-size:12px; letter-spacing:.3px; text-transform:uppercase; }
			#ads-logs-wrap table.xd-log tbody tr:hover td { filter:brightness(0.97); }
			#ads-logs-wrap table.xd-log tbody td { padding:9px 12px; border-bottom:1px solid #f0f0f0; vertical-align:middle; }
			.badge { display:inline-block; padding:3px 9px; border-radius:20px; font-size:11.5px; font-weight:600; white-space:nowrap; }
			.badge-visit { background:#f3f4f6; color:#555; }
			.badge-call  { background:#fee2e2; color:#b91c1c; }
			.badge-zalo  { background:#dbeafe; color:#1d4ed8; }
			.badge-form  { background:#dcfce7; color:#15803d; }
			.badge-click { background:#f3f0ff; color:#6d28d9; }
			.badge-chat  { background:#ffedd5; color:#c2410c; }
			.src-badge { display:inline-block; padding:3px 9px; border-radius:20px; font-size:11.5px; font-weight:600; }
			.src-ads    { background:#fef3c7; color:#b45309; }
			.src-fb     { background:#dbeafe; color:#1d4ed8; }
			.src-zalo   { background:#e0f2fe; color:#0369a1; }
			.src-google { background:#dcfce7; color:#15803d; }
			.src-other  { background:#f3f4f6; color:#555; }
			.ip-abnormal { color:#dc2626; font-weight:700; }
			.ip-count-badge { display:inline-block; background:#fee2e2; color:#b91c1c; border:1px solid #fca5a5; border-radius:10px; font-size:10.5px; font-weight:700; padding:1px 6px; margin-left:4px; vertical-align:middle; cursor:help; }
			.dest-btn { display:inline-flex; align-items:center; justify-content:center; width:30px; height:30px; border-radius:6px; background:#f0fdf9; border:1.5px solid #0E9577; color:#0E9577; text-decoration:none; font-size:16px; font-weight:700; line-height:1; }
			.dest-btn:hover { background:#0E9577; color:#fff; }
			.dest-empty, .cls-empty, .risk-empty { color:#ccc; }
			.cls-badge { display:inline-block; padding:3px 9px; border-radius:4px; font-size:11.5px; font-weight:600; background:#f3f0ff; color:#6d28d9; border:1px solid #ddd6fe; }
			.risk-badge { display:inline-block; padding:2px 7px; border-radius:10px; font-size:10.5px; font-weight:600; margin:1px 3px 1px 0; cursor:help; }
			.risk-high { background:#fee2e2; color:#b91c1c; }
			.risk-mid  { background:#ffedd5; color:#c2410c; }
			.risk-low  { background:#f3f4f6; color:#6b7280; }
			.ads-stats { display:flex; flex-wrap:wrap; gap:12px; margin-bottom:16px; }
			.ads-stat-card { flex:1; min-width:120px; background:#fff; border:1px solid #e5e7eb; border-radius:8px; padding:12px 16px; }
			.ads-stat-card .num { font-size:22px; font-weight:700; color:#0E9577; }
			.ads-stat-card.is-risk .num, .ads-stat-card.is-spam .num { color:#dc2626; }
			.ads-stat-card.is-won .num { color:#15803d; }
			.ads-stat-card .lbl { font-size:12px; color:#888; margin-top:2px; }
			.block-badge-done { display:inline-block; padding:3px 9px; border-radius:20px; font-size:11px; font-weight:600; background:#fee2e2; color:#b91c1c; cursor:help; }
			.vinhxd-block-ip-btn { color:#b91c1c !important; border-color:#fca5a5 !important; }
			.block-ip-result.is-ok { color:#15803d; } .block-ip-result.is-err { color:#b91c1c; }
			.xd-lead { display:flex; flex-direction:column; gap:4px; min-width:150px; }
			.xd-lead select, .xd-lead input { font-size:12px; min-height:28px; padding:2px 6px; border-radius:5px; border:1px solid #d1d5db; width:100%; }
			.xd-lead-saved { font-size:11px; color:#15803d; min-height:14px; }
			.xd-lead-link { font-size:11.5px; color:#0E9577; text-decoration:none; font-weight:600; }
			.xd-lead-saved.is-err { color:#b91c1c; }
			tr.is-status-spam td { opacity:.55; }
			tr.is-status-won td:first-child { box-shadow: inset 4px 0 0 #16a34a; }
			.xd-kw { background:#fff; border:1px solid #e5e7eb; border-radius:8px; padding:12px 16px; margin-bottom:16px; }
			.xd-kw summary { cursor:pointer; font-weight:600; color:#0E9577; font-size:14px; }
			.xd-kw table { margin-top:10px; }
			.xd-kw td.num, .xd-kw th.num { text-align:right; }
			.xd-pages { margin:14px 0; }
			.xd-pages .page-numbers { display:inline-block; padding:5px 11px; margin-right:4px; border:1px solid #e5e7eb; border-radius:5px; background:#fff; text-decoration:none; color:#0E9577; }
			.xd-pages .page-numbers.current { background:#0E9577; color:#fff; border-color:#0E9577; }
			#ga-confirm-modal { display:none; position:fixed; inset:0; background:rgba(0,0,0,.45); z-index:99999; align-items:center; justify-content:center; }
			#ga-confirm-modal.open { display:flex; }
			#ga-confirm-box { background:#fff; border-radius:12px; padding:28px 32px; max-width:420px; width:90%; box-shadow:0 8px 40px rgba(0,0,0,.18); text-align:center; }
			#ga-confirm-box h3 { color:#dc2626; font-size:17px; margin-bottom:10px; }
			#ga-confirm-box p { color:#555; font-size:13.5px; margin-bottom:22px; }
			#ga-confirm-box .btn-row { display:flex; gap:10px; justify-content:center; }
			#ga-confirm-box .btn-cancel { padding:9px 22px; border-radius:6px; border:1.5px solid #e5e7eb; background:#fafafa; color:#555; font-size:13px; font-weight:600; cursor:pointer; }
			#ga-confirm-box .btn-confirm { padding:9px 22px; border-radius:6px; border:none; background:#dc2626; color:#fff; font-size:13px; font-weight:600; cursor:pointer; }
		</style>

		<?php if ( $can_block ) : ?>
		<div id="ga-confirm-modal">
			<div id="ga-confirm-box">
				<h3>⚠️ Xóa toàn bộ bản ghi?</h3>
				<p>Tất cả dữ liệu theo dõi chuyển đổi (kể cả trạng thái lead, ghi chú) sẽ bị xóa vĩnh viễn và không thể khôi phục. Nên bấm "Xuất CSV" để lưu lại trước.</p>
				<div class="btn-row">
					<button class="btn-cancel" type="button" onclick="document.getElementById('ga-confirm-modal').classList.remove('open')">Hủy</button>
					<button class="btn-confirm" type="button" onclick="document.getElementById('ga-clear-form').submit()">Xóa toàn bộ</button>
				</div>
			</div>
		</div>
		<form id="ga-clear-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:none;">
			<input type="hidden" name="action" value="vinhxd_ga4_clear_logs">
			<?php wp_nonce_field( 'ga_clear_logs_nonce' ); ?>
		</form>
		<?php endif; ?>

		<div class="wrap" id="ads-logs-wrap">
			<h1>📊 Nhật ký quảng cáo &amp; Chuyển đổi</h1>
			<div class="ads-notice">
				💡 Truy cập <a href="https://vinhxd.com/chuyendoi" target="_blank" rel="noopener">vinhxd.com/chuyendoi</a> để xem hướng dẫn <strong>show từ khóa từ Google Ads</strong> và cách <strong>lấy &amp; chặn IP trong Google Ads</strong>. Cập nhật <strong>trạng thái lead</strong> ở cột bên phải để biết từ khóa nào ra khách thật.
			</div>

			<?php if ( ! $ga4_configured && $can_block ) : ?>
				<div class="ads-notice-ga">📈 Đây là thống kê nội bộ của website. Để có bức tranh tổng thể hơn về traffic, hãy <a href="<?php echo esc_url( admin_url( 'admin.php?page=vinhxd-ga4-settings' ) ); ?>">cài đặt Google Analytics</a>.</div>
			<?php endif; ?>
			<?php if ( ! $ads_configured && $can_block ) : ?>
				<div class="ads-notice-ga">🚫 Muốn chặn IP click tặc ngay tại đây? <a href="<?php echo esc_url( admin_url( 'admin.php?page=vinhxd-ga4-ads' ) ); ?>">Kết nối Google Ads</a> và chọn tài khoản cho website này.</div>
			<?php endif; ?>
			<?php if ( ! Vinhxd_GA4_Log_Store::migration_done() ) : ?>
				<div class="ads-notice-ga">⏳ Đang chuyển dữ liệu nhật ký cũ (file CSV) sang database. Tải lại trang này để tiếp tục - mỗi lần chuyển được khoảng 3.000 dòng.</div>
			<?php endif; ?>
			<?php if ( isset( $_GET['cleared'] ) ) : ?>
				<div class="ads-success-msg">✅ Đã xóa toàn bộ bản ghi thành công.</div>
			<?php endif; ?>

			<div class="ads-toolbar">
				<form method="get">
					<input type="hidden" name="page" value="vinhxd-ga4-logs">
					<div class="ads-filters">
						<?php
						foreach ( array( 'all' => '🗂 Tất cả', 'conversion' => '🔥 Chỉ chuyển đổi', 'frequent' => '🚨 Nghi vấn click tặc' ) as $val => $label ) {
							echo '<input type="radio" name="log_filter" id="f_' . esc_attr( $val ) . '" value="' . esc_attr( $val ) . '" ' . checked( $args['filter'], $val, false ) . ' onchange="this.form.submit()"><label for="f_' . esc_attr( $val ) . '">' . esc_html( $label ) . '</label>';
						}
						?>
					</div>
					<select name="log_range" onchange="this.form.submit()">
						<?php foreach ( array( 'today' => 'Hôm nay', '7d' => '7 ngày', '30d' => '30 ngày', '90d' => '90 ngày', 'all' => 'Toàn bộ' ) as $val => $label ) : ?>
							<option value="<?php echo esc_attr( $val ); ?>" <?php selected( $args['range'], $val ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
					<select name="log_source" onchange="this.form.submit()">
						<?php foreach ( array( 'all' => 'Tất cả nguồn', 'Google Ads' => 'Google Ads', 'Facebook' => 'Facebook', 'Zalo' => 'Zalo', 'TikTok' => 'TikTok', 'Google (tự nhiên)' => 'Google (tự nhiên)', 'Tự nhiên/Khác' => 'Tự nhiên/Khác' ) as $val => $label ) : ?>
							<option value="<?php echo esc_attr( $val ); ?>" <?php selected( $args['source'], $val ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
					<select name="log_status" onchange="this.form.submit()">
						<option value="all">Mọi trạng thái lead</option>
						<?php foreach ( Vinhxd_GA4_Log_Store::LEAD_STATUSES as $val => $label ) : ?>
							<option value="<?php echo esc_attr( $val ); ?>" <?php selected( $args['status'], $val ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
					<input type="search" name="log_search" value="<?php echo esc_attr( $args['search'] ); ?>" placeholder="Tìm IP, từ khóa, ghi chú…">
					<button type="submit" class="ads-btn">Lọc</button>
				</form>
				<div class="ads-toolbar-right">
					<a class="ads-btn" href="<?php echo esc_url( $export_url ); ?>">⬇ Xuất CSV</a>
					<?php if ( $can_block ) : ?>
						<button class="ads-btn-danger" type="button" onclick="document.getElementById('ga-confirm-modal').classList.add('open')">🗑 Xóa toàn bộ</button>
					<?php endif; ?>
				</div>
			</div>

			<div class="ads-stats">
				<div class="ads-stat-card"><div class="num"><?php echo (int) $stats['actions']['call']; ?></div><div class="lbl">📞 Gọi điện</div></div>
				<div class="ads-stat-card"><div class="num"><?php echo (int) $stats['actions']['zalo']; ?></div><div class="lbl">💬 Zalo</div></div>
				<div class="ads-stat-card"><div class="num"><?php echo (int) $stats['actions']['form_lead']; ?></div><div class="lbl">📝 Gửi Form</div></div>
				<div class="ads-stat-card"><div class="num"><?php echo (int) $stats['actions']['chat_lead']; ?></div><div class="lbl">🤖 Chatbot (để SĐT)</div></div>
				<div class="ads-stat-card"><div class="num"><?php echo (int) $stats['actions']['click']; ?></div><div class="lbl">🖱 Click khác</div></div>
				<div class="ads-stat-card is-won"><div class="num"><?php echo (int) $stats['statuses']['won']; ?></div><div class="lbl">✅ Đã chốt (trên <?php echo (int) $stats['leads']; ?> lead)</div></div>
				<div class="ads-stat-card is-spam"><div class="num"><?php echo (int) $stats['statuses']['spam']; ?></div><div class="lbl">🗑 Lead rác</div></div>
				<div class="ads-stat-card is-risk"><div class="num"><?php echo (int) $stats['flagged']; ?></div><div class="lbl">🚨 Nghi vấn</div></div>
			</div>

			<?php if ( ! empty( $kw ) ) : ?>
			<details class="xd-kw" open>
				<summary>🔍 Hiệu quả theo từ khóa Google Ads (<?php echo esc_html( $args['range'] === 'all' ? 'toàn bộ' : 'khoảng đang lọc' ); ?>)</summary>
				<table class="widefat striped">
					<thead><tr><th>Từ khóa</th><th class="num">Lượt vào</th><th class="num">Lead</th><th class="num">Tỷ lệ</th><th class="num">Đã chốt</th><th class="num">Rác</th><th class="num">Nghi vấn</th></tr></thead>
					<tbody>
					<?php foreach ( $kw as $k ) :
						// 1 khách có thể vừa gọi vừa nhắn Zalo (2 lead / 1 lượt vào) => giới hạn hiển thị tối đa 100%
						$rate = (int) $k->visits > 0 ? min( 100, round( (int) $k->leads / (int) $k->visits * 100, 1 ) ) . '%' : '—';
						$search_url = add_query_arg( array( 'log_search' => $k->keyword, 'log_range' => $args['range'] ), $base_url );
					?>
						<tr>
							<td><a href="<?php echo esc_url( $search_url ); ?>"><?php echo esc_html( $k->keyword ); ?></a></td>
							<td class="num"><?php echo (int) $k->visits; ?></td>
							<td class="num"><strong><?php echo (int) $k->leads; ?></strong></td>
							<td class="num"><?php echo esc_html( $rate ); ?></td>
							<td class="num" style="color:#15803d;"><?php echo (int) $k->won ?: '—'; ?></td>
							<td class="num" style="color:#b91c1c;"><?php echo (int) $k->spam ?: '—'; ?></td>
							<td class="num" style="color:#c2410c;"><?php echo (int) $k->flagged ?: '—'; ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				<p class="description">Từ khóa nhiều lượt vào nhưng 0 lead, hoặc nhiều lead rác/nghi vấn → cân nhắc thêm vào danh sách từ khóa phủ định trên Google Ads.</p>
			</details>
			<?php endif; ?>

			<p class="ads-meta">Có <strong><?php echo number_format_i18n( $total ); ?></strong> bản ghi<?php if ( $total > self::PER_PAGE ) echo ' · trang ' . (int) $paged . '/' . (int) ceil( $total / self::PER_PAGE ); ?>.</p>

			<table class="xd-log">
				<thead>
					<tr>
						<th>Thời gian</th><th>IP</th><th>Hành động</th><th>Nguồn</th><th style="text-align:center;">Lượt</th>
						<th style="text-align:center;">Trang</th><th style="text-align:center;">Tên chuyển đổi</th><th>Thiết bị</th>
						<th>Nghi vấn</th><th>Trạng thái lead</th><?php if ( $can_block ) : ?><th>Google Ads</th><?php endif; ?>
					</tr>
				</thead>
				<tbody>
				<?php if ( empty( $rows ) ) : ?>
					<tr><td colspan="11" style="text-align:center; padding:24px; color:#888;">Chưa có dữ liệu cho bộ lọc này.</td></tr>
				<?php endif; ?>
				<?php foreach ( $rows as $r ) :
					$action  = $r->action;
					$is_conv = in_array( $action, Vinhxd_GA4_Log_Store::CONVERSION_ACTIONS, true );
					$map     = array(
						'call'      => array( 'background:#fff5f5;', 'badge-call' ),
						'zalo'      => array( 'background:#f0f6ff;', 'badge-zalo' ),
						'form_lead' => array( 'background:#f0fff8;', 'badge-form' ),
						'click'     => array( 'background:#faf8ff;', 'badge-click' ),
						'chat_lead' => array( 'background:#fff8ed;', 'badge-chat' ),
					);
					list( $row_bg, $badge_class ) = $map[ $action ] ?? array( '', 'badge-visit' );
					$label = Vinhxd_GA4_Log_Store::action_label( $action );
					if ( $action === 'form_lead' ) $label = '🔥 ' . $label;

					$source      = trim( $r->source );
					$ip_count    = $ip_visit_count[ $r->ip ] ?? 0;
					$is_abnormal = $ip_count > Vinhxd_GA4_Log_Store::FREQUENT_THRESHOLD;
					$conv_display = $r->conversion_name ? Vinhxd_GA4_Internal_Tracking::resolve_conversion_name( $r->conversion_name ) : '';

					$src_class = 'src-other';
					if ( strpos( $source, 'Google Ads' ) !== false )   $src_class = 'src-ads';
					elseif ( strpos( $source, 'Facebook' ) !== false ) $src_class = 'src-fb';
					elseif ( strpos( $source, 'Zalo' ) !== false )     $src_class = 'src-zalo';
					elseif ( strpos( $source, 'Google' ) !== false )   $src_class = 'src-google';

					$tr_class = $is_conv ? 'is-status-' . sanitize_html_class( $r->lead_status ) : '';
				?>
					<tr class="<?php echo esc_attr( $tr_class ); ?>" style="<?php echo esc_attr( $row_bg ); ?>">
						<td style="color:#777;font-size:12px; white-space:nowrap;"><?php echo esc_html( mysql2date( 'd/m/Y H:i', $r->created_at ) ); ?></td>
						<td>
							<span<?php if ( $is_abnormal ) echo ' class="ip-abnormal"'; ?>><?php echo esc_html( $r->ip ); ?></span>
							<?php if ( $is_abnormal ) : ?><span class="ip-count-badge" title="<?php echo esc_attr( $ip_count . ' lượt vào từ quảng cáo trong ' . Vinhxd_GA4_Log_Store::FREQUENT_WINDOW_DAYS . ' ngày qua. Lưu ý: mạng 4G (Viettel/Vina/Mobi) dùng chung IP cho nhiều người - kiểm tra kỹ trước khi chặn.' ); ?>"><?php echo (int) $ip_count; ?>x</span><?php endif; ?>
						</td>
						<td><span class="badge <?php echo esc_attr( $badge_class ); ?>"><?php echo esc_html( $label ); ?></span></td>
						<td>
							<span class="src-badge <?php echo esc_attr( $src_class ); ?>"><?php echo esc_html( $source ?: 'Tự nhiên/Khác' ); ?></span>
							<?php if ( $r->keyword !== '' && $r->keyword !== '(không có)' ) : ?>
								<br><span style="font-size:11px;color:#888;">🔍 <?php echo esc_html( $r->keyword ); ?></span>
							<?php endif; ?>
						</td>
						<td style="text-align:center;font-weight:700;color:#0E9577;"><?php echo (int) $r->hit_count; ?></td>
						<td style="text-align:center;">
							<?php if ( $r->source_page ) : ?>
								<a href="<?php echo esc_url( $r->source_page ); ?>" target="_blank" rel="noopener" class="dest-btn" title="<?php echo esc_attr( $r->source_page ); ?>">&#8594;</a>
							<?php else : ?><span class="dest-empty">—</span><?php endif; ?>
						</td>
						<td style="text-align:center;">
							<?php echo $conv_display ? '<span class="cls-badge">' . esc_html( $conv_display ) . '</span>' : '<span class="cls-empty">—</span>'; ?>
							<?php $lead_link = Vinhxd_GA4_Oto_Bridge::lead_link( $r ) ?: Vinhxd_GA4_Chatbot_Bridge::lead_link( $r ); if ( $lead_link ) echo '<br>' . $lead_link; // phpcs:ignore -- đã escape ?>
							<?php if ( $is_conv && $r->visit_no ) : ?>
								<br><span style="font-size:11px;color:#888;" title="<?php echo esc_attr( 'Biết tới web từ: ' . str_replace( '|', ' – ', $r->first_touch ) ); ?>">Lần ghé <?php echo (int) $r->visit_no; ?><?php echo $r->decide_hours !== null ? ' · ' . esc_html( (int) $r->decide_hours >= 24 ? floor( $r->decide_hours / 24 ) . ' ngày' : 'trong ngày' ) : ''; ?><?php echo $r->pages_viewed ? ' · ' . (int) $r->pages_viewed . ' trang' : ''; ?></span>
							<?php endif; ?>
						</td>
						<td style="color:#888;"><?php echo esc_html( $r->device ); ?></td>
						<td><?php echo Vinhxd_GA4_Internal_Tracking::render_risk_badges_public( $r->risk_flags ); // phpcs:ignore -- đã escape bên trong ?></td>
						<td>
							<?php if ( $is_conv ) : ?>
								<div class="xd-lead" data-id="<?php echo (int) $r->id; ?>">
									<select class="xd-lead-status">
										<?php foreach ( Vinhxd_GA4_Log_Store::LEAD_STATUSES as $val => $slabel ) : ?>
											<option value="<?php echo esc_attr( $val ); ?>" <?php selected( $r->lead_status, $val ); ?>><?php echo esc_html( $slabel ); ?></option>
										<?php endforeach; ?>
									</select>
									<input type="text" class="xd-lead-note" value="<?php echo esc_attr( $r->lead_note ); ?>" placeholder="Ghi chú (tên, mẫu xe…)" maxlength="500">
									<span class="xd-lead-saved"></span>
								</div>
							<?php else : ?><span class="risk-empty">—</span><?php endif; ?>
						</td>
						<?php if ( $can_block ) : ?><td><?php echo Vinhxd_GA4_Internal_Tracking::render_block_ip_cell( $r->ip ); // phpcs:ignore ?></td><?php endif; ?>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>

			<div class="xd-pages">
				<?php
				echo paginate_links( array( // phpcs:ignore -- WP tự escape
					'base'      => add_query_arg( 'paged', '%#%', add_query_arg( $keep_qs, $base_url ) ),
					'format'    => '',
					'current'   => $paged,
					'total'     => max( 1, (int) ceil( $total / self::PER_PAGE ) ),
					'prev_text' => '‹ Trước',
					'next_text' => 'Sau ›',
				) );
				?>
			</div>

			<script>
			( function () {
				var leadNonce = '<?php echo esc_js( wp_create_nonce( 'vinhxd_ga4_lead_status' ) ); ?>';

				function saveLead( box ) {
					var saved = box.querySelector( '.xd-lead-saved' );
					var status = box.querySelector( '.xd-lead-status' ).value;
					var fd = new FormData();
					fd.append( 'action', 'vinhxd_ga4_lead_status' );
					fd.append( 'nonce', leadNonce );
					fd.append( 'id', box.getAttribute( 'data-id' ) );
					fd.append( 'status', status );
					fd.append( 'note', box.querySelector( '.xd-lead-note' ).value );
					saved.className = 'xd-lead-saved';
					saved.textContent = 'Đang lưu…';
					fetch( ajaxurl, { method: 'POST', body: fd, credentials: 'same-origin' } )
						.then( function ( r ) { return r.json(); } )
						.then( function ( res ) {
							if ( res.success ) {
								saved.textContent = '✓ Đã lưu';
								var tr = box.closest( 'tr' );
								tr.className = tr.className.replace( /\bis-status-\S+/g, '' ).trim() + ' is-status-' + status;
							} else {
								saved.className = 'xd-lead-saved is-err';
								saved.textContent = res.data || 'Lỗi lưu';
							}
						} )
						.catch( function () { saved.className = 'xd-lead-saved is-err'; saved.textContent = 'Lỗi kết nối'; } );
				}

				document.querySelectorAll( '.xd-lead' ).forEach( function ( box ) {
					box.querySelector( '.xd-lead-status' ).addEventListener( 'change', function () { saveLead( box ); } );
					box.querySelector( '.xd-lead-note' ).addEventListener( 'change', function () { saveLead( box ); } );
				} );

				document.querySelectorAll( '.vinhxd-block-ip-btn' ).forEach( function ( btn ) {
					btn.addEventListener( 'click', function () {
						var ip = btn.getAttribute( 'data-ip' );
						if ( ! confirm( 'Chặn IP ' + ip + ' trên tài khoản Google Ads đã chọn?\n\nLưu ý: IP mạng 4G có thể dùng chung cho nhiều khách thật.' ) ) return;
						btn.disabled = true;
						btn.textContent = 'Đang chặn...';
						var resultEl = btn.nextElementSibling;
						var fd = new FormData();
						fd.append( 'action', 'vinhxd_block_ip' );
						fd.append( 'nonce', '<?php echo esc_js( wp_create_nonce( 'vinhxd_block_ip' ) ); ?>' );
						fd.append( 'ip', ip );
						fetch( ajaxurl, { method: 'POST', body: fd, credentials: 'same-origin' } )
							.then( function ( r ) { return r.json(); } )
							.then( function ( res ) {
								if ( res.success ) {
									document.querySelectorAll( '.vinhxd-block-ip-btn[data-ip="' + ip + '"]' ).forEach( function ( b ) {
										b.outerHTML = '<span class="block-badge-done">🚫 Đã chặn</span>';
									} );
									if ( resultEl ) { resultEl.textContent = res.data.message; resultEl.className = 'block-ip-result is-ok'; }
								} else {
									btn.disabled = false;
									btn.textContent = 'Chặn IP';
									if ( resultEl ) { resultEl.textContent = res.data; resultEl.className = 'block-ip-result is-err'; }
								}
							} )
							.catch( function () { btn.disabled = false; btn.textContent = 'Chặn IP'; } );
					} );
				} );
			} )();
			</script>
		</div>
		<?php
	}
}

Vinhxd_GA4_Log_Admin::init();
