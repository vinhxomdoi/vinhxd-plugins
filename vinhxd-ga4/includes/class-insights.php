<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Trang "Phân tích khách & quảng cáo" (v1.16) - menu Chuyển Đổi → Phân tích:
 *  A. Thời điểm & hành vi khách: khung giờ liên hệ, khung giờ quảng cáo hiệu quả, hành trình trước khi liên hệ,
 *     nguồn đầu tiên → nguồn cuối, loại yêu cầu & xe quan tâm, phễu form (bỏ dở), từ khóa tìm kiếm trên web.
 *  B. Chất lượng quảng cáo & click tặc: xu hướng lượt vào / nghi vấn / lead theo ngày, theo thiết bị,
 *     từ khóa nên phủ định, hiệu quả các IP đã chặn.
 */
class Vinhxd_GA4_Insights {

	const PAGE = 'vinhxd-ga4-insights';

	const DAYS = array( 'Thứ 2', 'Thứ 3', 'Thứ 4', 'Thứ 5', 'Thứ 6', 'Thứ 7', 'CN' );

	const BANDS = array( array( 0, 6, '0h – 6h' ), array( 6, 9, '6h – 9h' ), array( 9, 12, '9h – 12h' ), array( 12, 14, '12h – 14h' ), array( 14, 18, '14h – 18h' ), array( 18, 21, '18h – 21h' ), array( 21, 24, '21h – 24h' ) );

	const LEAD_KINDS = array( 'bao-gia' => 'Báo giá', 'tra-gop' => 'Trả góp', 'lai-thu' => 'Lái thử', 'lien-he' => 'Liên hệ', 'lan-banh' => 'Tính lăn bánh', 'call' => 'Gọi điện', 'zalo' => 'Zalo', 'form_lead' => 'Form khác', 'click' => 'Click khác', 'chat_lead' => 'Chatbot' );

	public static function kind_label( $k ) {
		if ( strpos( (string) $k, 'chat:' ) === 0 ) return '🤖 Chatbot – ' . Vinhxd_GA4_Chatbot_Bridge::intent_label( substr( $k, 5 ) );
		return self::LEAD_KINDS[ $k ] ?? $k;
	}

	public static function init() {
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
	}

	public static function enqueue() {
		if ( ( $_GET['page'] ?? '' ) !== self::PAGE ) return; // phpcs:ignore
		wp_enqueue_script( 'vinhxd-chartjs', VINHXD_GA4_URL . 'assets/js/vendor/chart.umd.js', array(), '4.4.4', true );
	}

	private static function pct( $a, $b ) {
		return $b > 0 ? round( $a / $b * 100, 1 ) : 0;
	}

	/** Nhận xét khung giờ quảng cáo so với tỷ lệ chuyển đổi trung bình */
	public static function band_rows( $hourly ) {
		$tv = 0; $tl = 0;
		foreach ( $hourly as $h ) { $tv += $h['visits']; $tl += $h['leads']; }
		$avg  = $tv > 0 ? $tl / $tv : 0;
		$rows = array();
		foreach ( self::BANDS as $b ) {
			$v = 0; $l = 0;
			for ( $h = $b[0]; $h < $b[1]; $h++ ) { $v += $hourly[ $h ]['visits']; $l += $hourly[ $h ]['leads']; }
			$rate = $v > 0 ? $l / $v : 0;
			$tip  = '';
			if ( $v >= 10 && $avg > 0 ) {
				if ( $rate >= 1.3 * $avg ) $tip = '⬆ Hiệu quả cao - có thể tăng giá thầu khung này';
				elseif ( $rate <= 0.5 * $avg ) $tip = '⬇ Hiệu quả thấp - cân nhắc giảm giá thầu / tạm dừng';
			} elseif ( $v >= 10 && $l === 0 ) {
				$tip = '⬇ Nhiều lượt vào nhưng chưa ra lead';
			}
			$rows[] = array( 'label' => $b[2], 'visits' => $v, 'leads' => $l, 'rate' => round( $rate * 100, 1 ), 'tip' => $tip );
		}
		return array( $rows, round( $avg * 100, 1 ) );
	}

	/** 3 "giờ vàng" có nhiều lead nhất */
	public static function golden_hours( $grid, $limit = 3 ) {
		$cells = array();
		foreach ( $grid as $d => $hours ) foreach ( $hours as $h => $n ) if ( $n > 0 ) $cells[] = array( $d, $h, $n );
		usort( $cells, function( $a, $b ) { return $b[2] <=> $a[2]; } );
		$out = array();
		foreach ( array_slice( $cells, 0, $limit ) as $c ) $out[] = self::DAYS[ $c[0] ] . ' ' . $c[1] . 'h–' . ( $c[1] + 1 ) . 'h (' . $c[2] . ' lead)';
		return $out;
	}

	public static function keyword_tip( $k ) {
		$v = (int) $k->visits; $l = (int) $k->leads;
		if ( (int) $k->won > 0 ) return array( 'good', '⭐ Ra khách chốt' );
		if ( $v >= 3 && (int) $k->flagged / max( 1, $v ) >= 0.3 ) return array( 'bad', '🚨 Nhiều lượt nghi vấn' );
		if ( $l > 0 && (int) $k->spam >= $l && $l >= 2 ) return array( 'bad', '🗑 Toàn lead rác' );
		if ( $v >= 8 && $l === 0 ) return array( 'warn', '✂ Cân nhắc thêm phủ định' );
		return array( '', '' );
	}

	private static function bars( $data, $labels ) {
		$max = max( 1, max( $data ) );
		$sum = max( 1, array_sum( $data ) );
		$h = '<div class="xi-bars">';
		foreach ( $data as $k => $n ) {
			$h .= '<div class="xi-bar"><span class="xi-bar-l">' . esc_html( $labels[ $k ] ?? $k ) . '</span><span class="xi-bar-t"><i style="width:' . esc_attr( round( $n / $max * 100 ) ) . '%"></i></span><span class="xi-bar-n">' . (int) $n . ' <small>(' . esc_html( self::pct( $n, $sum ) ) . '%)</small></span></div>';
		}
		return $h . '</div>';
	}

	public static function render() {
		if ( ! current_user_can( Vinhxd_GA4_Log_Admin::cap() ) ) return;

		$range = isset( $_GET['range'] ) ? sanitize_key( wp_unslash( $_GET['range'] ) ) : '30d';
		if ( ! in_array( $range, array( '7d', '30d', '90d' ), true ) ) $range = '30d';
		$from     = Vinhxd_GA4_Log_Store::range_start( $range );
		Vinhxd_GA4_Chatbot_Bridge::sync_from_chatbot();
		$chat     = Vinhxd_GA4_Chatbot_Bridge::active() ? Vinhxd_GA4_Chatbot_Bridge::stats( $from ) : null;
		$from_day = substr( $from, 0, 10 );

		$grid     = Vinhxd_GA4_Log_Store::heatmap( $from );
		$hourly   = Vinhxd_GA4_Log_Store::hourly_ads( $from );
		list( $bands, $avg_rate ) = self::band_rows( $hourly );
		$journey  = Vinhxd_GA4_Log_Store::journey_stats( $from );
		$touch    = Vinhxd_GA4_Log_Store::touch_matrix( $from );
		$types    = Vinhxd_GA4_Log_Store::leads_by_type( $from );
		$items    = Vinhxd_GA4_Log_Store::leads_by_item( $from );
		$funnel   = Vinhxd_GA4_Events::form_funnel( $from_day );
		$calc     = Vinhxd_GA4_Events::totals( $from_day, array( 'calc_use' ) )['calc_use'] ?? array();
		$searches = Vinhxd_GA4_Events::top_searches( $from_day, 'search' );
		$empty    = Vinhxd_GA4_Events::top_searches( $from_day, 'search_empty' );
		$daily    = Vinhxd_GA4_Log_Store::ads_daily( $from );
		$devices  = Vinhxd_GA4_Log_Store::ads_by_device( $from );
		$kw       = Vinhxd_GA4_Log_Store::keyword_report( array( 'from' => $from ), 30 );
		$blocked  = Vinhxd_GA4_Log_Store::blocked_ip_effect( Vinhxd_GA4_Internal_Tracking::get_blocked_ips() );
		$golden   = self::golden_hours( $grid );
		$maxcell  = 1;
		foreach ( $grid as $row ) $maxcell = max( $maxcell, max( $row ) );
		$logs_url = admin_url( 'admin.php?page=vinhxd-ga4-logs' );

		// v1.18: Search Console (SEO → lead 28 ngày + cảnh báo trang giảm > 40% click)
		$gsc_ready = class_exists( 'Vinhxd_GA4_GSC_Client' ) && Vinhxd_GA4_GSC_Client::is_configured();
		$seo_rows  = array();
		$seo_drops = array();
		$seo_err   = '';
		if ( $gsc_ready ) {
			$gsc_pages = Vinhxd_GA4_GSC_Client::page_stats_28d( 150 );
			if ( is_wp_error( $gsc_pages ) ) {
				$seo_err = $gsc_pages->get_error_message();
			} else {
				$from_28d      = ( new DateTime( 'today', wp_timezone() ) )->modify( '-29 days' )->format( 'Y-m-d 00:00:00' );
				$organic_leads = Vinhxd_GA4_Log_Store::organic_leads_by_page( $from_28d );
				foreach ( $gsc_pages as $path => $pg ) {
					$leads = (int) ( $organic_leads[ $path ] ?? 0 );
					$seo_rows[] = array(
						'path'    => $path,
						'url'     => $pg['url'],
						'clicks'  => (int) $pg['clicks'],
						'leads'   => $leads,
						'rate'    => $pg['clicks'] > 0 ? round( $leads / $pg['clicks'] * 100, 2 ) : 0,
						'queries' => array(),
					);
				}
				// Đưa trang có lead lên ưu tiên cùng trang nhiều click; lấy top từ khóa cho 10 trang đầu (đã cache 12h)
				usort(
					$seo_rows,
					function ( $a, $b ) {
						if ( $b['leads'] !== $a['leads'] ) {
							return $b['leads'] <=> $a['leads'];
						}
						return $b['clicks'] <=> $a['clicks'];
					}
				);
				$seo_rows = array_slice( $seo_rows, 0, 20 );
				foreach ( $seo_rows as $idx => &$sr ) {
					if ( $idx >= 10 ) {
						break;
					}
					$q = Vinhxd_GA4_GSC_Client::top_queries_for_page( $sr['url'], 28, 3 );
					if ( ! is_wp_error( $q ) ) {
						$sr['queries'] = wp_list_pluck( $q, 'query' );
					}
				}
				unset( $sr );

				$cmp = Vinhxd_GA4_GSC_Client::summary_comparison( 28, 40 );
				if ( ! is_wp_error( $cmp ) && ! empty( $cmp['drops'] ) ) {
					$seo_drops = $cmp['drops'];
				}
			}
		}
		?>
		<style>
			#xi { max-width:1300px; font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif; }
			#xi h1 { color:#0E9577; font-size:22px; font-weight:700; display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px; }
			#xi h2.xi-sec { margin:28px 0 10px; font-size:17px; color:#111; border-bottom:2px solid #0E9577; padding-bottom:6px; }
			.xi-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(380px,1fr)); gap:16px; }
			.xi-card { background:#fff; border:1px solid #e5e7eb; border-radius:10px; padding:16px 18px; overflow-x:auto; min-width:0; }
			.xi-card h3 { margin:0 0 4px; font-size:14.5px; }
			.xi-card .xi-sub { color:#777; font-size:12.5px; margin:0 0 12px; }
			.xi-card table { width:100%; border-collapse:collapse; font-size:13px; }
			.xi-card th { text-align:left; color:#777; font-weight:600; font-size:12px; padding:6px 6px; border-bottom:1px solid #eee; }
			.xi-card td { padding:7px 6px; border-bottom:1px solid #f3f3f3; vertical-align:top; }
			.xi-card td.n, .xi-card th.n { text-align:right; white-space:nowrap; }
			.xi-heat { border-collapse:separate !important; border-spacing:2px; font-size:11px !important; }
			.xi-heat td { padding:0 !important; border:0 !important; text-align:center; height:24px; min-width:22px; border-radius:4px; color:#0b3d31; }
			.xi-heat th { padding:2px !important; border:0 !important; text-align:center !important; font-weight:500 !important; }
			.xi-heat td.d { text-align:left; padding-right:6px !important; color:#555; white-space:nowrap; }
			.xi-note { background:#f0fdf9; border-left:4px solid #0E9577; padding:10px 14px; border-radius:4px; font-size:13px; margin-top:10px; }
			.xi-warn { background:#fffbea; border-left-color:#dba617; }
			.xi-bars { display:flex; flex-direction:column; gap:6px; }
			.xi-bar { display:grid; grid-template-columns:110px 1fr 90px; align-items:center; gap:8px; font-size:13px; }
			.xi-bar-t { background:#f1f5f4; border-radius:4px; height:14px; overflow:hidden; }
			.xi-bar-t i { display:block; height:100%; background:#0E9577; border-radius:4px; }
			.xi-bar-n { text-align:right; } .xi-bar-n small { color:#888; }
			.xi-kpis { display:flex; gap:12px; flex-wrap:wrap; margin-bottom:12px; }
			.xi-kpi { flex:1; min-width:120px; background:#f8fafb; border-radius:8px; padding:10px 12px; }
			.xi-kpi b { display:block; font-size:20px; color:#0E9577; } .xi-kpi span { font-size:12px; color:#777; }
			.xi-tag { display:inline-block; padding:2px 8px; border-radius:10px; font-size:11.5px; font-weight:600; white-space:nowrap; }
			.xi-tag.good { background:#dcfce7; color:#15803d; } .xi-tag.bad { background:#fee2e2; color:#b91c1c; } .xi-tag.warn { background:#ffedd5; color:#c2410c; }
			.xi-empty { color:#999; font-size:13px; padding:8px 0; }
			.xi-wide { grid-column: span 2; }
			@media (max-width: 1100px) { .xi-wide { grid-column: auto; } }
			.xi-wide td:first-child { white-space:nowrap; }
			.xi-range select { padding:6px 10px; border-radius:6px; border:1.5px solid #e5e7eb; font-size:13px; }
		</style>

		<div class="wrap" id="xi">
			<h1>📈 Phân tích khách &amp; quảng cáo
				<form method="get" class="xi-range"><input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE ); ?>">
					<select name="range" onchange="this.form.submit()">
						<?php foreach ( array( '7d' => '7 ngày qua', '30d' => '30 ngày qua', '90d' => '90 ngày qua' ) as $k => $l ) : ?>
							<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $range, $k ); ?>><?php echo esc_html( $l ); ?></option>
						<?php endforeach; ?>
					</select>
				</form>
			</h1>
			<p class="description">Số liệu nội bộ của website (không cần Google Analytics). Lead = mỗi lượt gọi / Zalo / gửi form / click chuyển đổi, gồm cả form báo giá – trả góp – lái thử của VinhXD Ô tô.</p>

			<h2 class="xi-sec">⏰ Thời điểm khách liên hệ</h2>
			<div class="xi-grid">
				<div class="xi-card" style="grid-column:1/-1;">
					<h3>Lead theo thứ và giờ</h3>
					<p class="xi-sub">Ô càng đậm càng nhiều lead - dùng để xếp ca trực cho sale.</p>
					<div style="overflow-x:auto;">
					<table class="xi-heat">
						<tr><th></th><?php for ( $h = 0; $h < 24; $h++ ) echo '<th>' . (int) $h . '</th>'; ?></tr>
						<?php foreach ( $grid as $d => $hours ) : ?>
							<tr><td class="d"><?php echo esc_html( self::DAYS[ $d ] ); ?></td>
							<?php foreach ( $hours as $h => $n ) :
								$alpha = $n > 0 ? 0.12 + 0.88 * ( $n / $maxcell ) : 0.04; ?>
								<td style="background:rgba(14,149,119,<?php echo esc_attr( round( $alpha, 2 ) ); ?>);<?php echo $alpha > 0.6 ? 'color:#fff;' : ''; ?>" title="<?php echo esc_attr( self::DAYS[ $d ] . ' ' . $h . 'h: ' . $n . ' lead' ); ?>"><?php echo $n ? (int) $n : ''; ?></td>
							<?php endforeach; ?></tr>
						<?php endforeach; ?>
					</table>
					</div>
					<?php if ( $golden ) : ?>
						<div class="xi-note">🌟 <strong>Giờ vàng:</strong> <?php echo esc_html( implode( ' · ', $golden ) ); ?>. Nên có người trực điện thoại / Zalo vào các khung này.</div>
					<?php else : ?>
						<p class="xi-empty">Chưa có lead trong khoảng này.</p>
					<?php endif; ?>
				</div>

				<div class="xi-card">
					<h3>Khung giờ chạy quảng cáo Google Ads</h3>
					<p class="xi-sub">Tỷ lệ lead / lượt vào từ quảng cáo theo khung giờ. Trung bình: <strong><?php echo esc_html( $avg_rate ); ?>%</strong>. Gợi ý chỉ hiện khi khung có từ 10 lượt vào.</p>
					<table>
						<tr><th>Khung giờ</th><th class="n">Lượt vào</th><th class="n">Lead</th><th class="n">Tỷ lệ</th><th>Gợi ý</th></tr>
						<?php foreach ( $bands as $b ) : ?>
							<tr><td><?php echo esc_html( $b['label'] ); ?></td><td class="n"><?php echo (int) $b['visits']; ?></td><td class="n"><?php echo (int) $b['leads']; ?></td><td class="n"><?php echo $b['visits'] ? esc_html( min( 100, $b['rate'] ) . '%' ) : '—'; ?></td><td style="font-size:12px;"><?php echo esc_html( $b['tip'] ); ?></td></tr>
						<?php endforeach; ?>
					</table>
					<p class="description" style="margin-top:8px;">Áp dụng trong Google Ads → Chiến dịch → Lịch quảng cáo (Ad schedule) → điều chỉnh giá thầu theo giờ.</p>
				</div>

				<div class="xi-card">
					<h3>Khách quan tâm gì?</h3>
					<p class="xi-sub">Lead theo loại yêu cầu và mẫu xe (form VinhXD Ô tô).</p>
					<?php if ( $types ) : ?>
					<table>
						<tr><th>Loại</th><th class="n">Lead</th><th class="n">Đã chốt</th><th class="n">Tỷ lệ chốt</th></tr>
						<?php foreach ( $types as $t ) : ?>
							<tr><td><?php echo esc_html( self::kind_label( $t->k ) ); ?></td><td class="n"><?php echo (int) $t->n; ?></td><td class="n"><?php echo (int) $t->won ?: '—'; ?></td><td class="n"><?php echo esc_html( self::pct( (int) $t->won, (int) $t->n ) ); ?>%</td></tr>
						<?php endforeach; ?>
					</table>
					<?php else : ?><p class="xi-empty">Chưa có lead.</p><?php endif; ?>
					<?php if ( $items ) : ?>
					<table style="margin-top:12px;">
						<tr><th>Xe quan tâm</th><th class="n">Lead</th><th class="n">Đã chốt</th></tr>
						<?php foreach ( $items as $it ) : ?>
							<tr><td><?php echo esc_html( $it->item ); ?></td><td class="n"><?php echo (int) $it->n; ?></td><td class="n"><?php echo (int) $it->won ?: '—'; ?></td></tr>
						<?php endforeach; ?>
					</table>
					<?php endif; ?>
				</div>
			</div>

			<h2 class="xi-sec">🧭 Hành trình trước khi liên hệ</h2>
			<div class="xi-grid">
				<div class="xi-card">
					<h3>Khách ghé mấy lần, cân nhắc bao lâu?</h3>
					<p class="xi-sub">Tính trên <?php echo (int) $journey['n']; ?> lead có dữ liệu hành trình (ghi từ bản 1.16).</p>
					<?php if ( $journey['n'] ) : ?>
						<div class="xi-kpis">
							<div class="xi-kpi"><b><?php echo esc_html( $journey['avg_visits'] ); ?></b><span>lần ghé trung bình</span></div>
							<div class="xi-kpi"><b><?php echo esc_html( $journey['avg_pages'] ); ?></b><span>trang xem / phiên liên hệ</span></div>
							<div class="xi-kpi"><b><?php echo esc_html( self::pct( $journey['visit']['2'] + $journey['visit']['3-5'] + $journey['visit']['6+'], $journey['n'] ) ); ?>%</b><span>là khách quay lại</span></div>
						</div>
						<p style="margin:8px 0 4px;font-weight:600;font-size:13px;">Liên hệ ở lần ghé thứ</p>
						<?php echo self::bars( $journey['visit'], array( '1' => 'Lần đầu', '2' => 'Lần 2', '3-5' => 'Lần 3–5', '6+' => 'Từ lần 6' ) ); // phpcs:ignore ?>
						<p style="margin:14px 0 4px;font-weight:600;font-size:13px;">Từ lần ghé đầu tới lúc liên hệ</p>
						<?php echo self::bars( $journey['decide'], array( '0' => 'Trong ngày', '1-3' => '1–3 ngày', '3-7' => '3–7 ngày', '7-30' => '1–4 tuần', '30+' => 'Trên 1 tháng' ) ); // phpcs:ignore ?>
						<?php if ( self::pct( $journey['visit']['2'] + $journey['visit']['3-5'] + $journey['visit']['6+'], $journey['n'] ) >= 30 ) : ?>
							<div class="xi-note">💡 Nhiều khách quay lại vài lần mới liên hệ → nên chạy <strong>quảng cáo tiếp thị lại (remarketing)</strong> cho người đã vào web, và giữ chân bằng ưu đãi / popup lần ghé thứ 2.</div>
						<?php endif; ?>
					<?php else : ?>
						<p class="xi-empty">Chưa có dữ liệu. Hành trình được ghi tự động cho các lead mới từ bản 1.16.</p>
					<?php endif; ?>
				</div>

				<div class="xi-card">
					<h3>Biết tới web từ đâu → liên hệ từ đâu</h3>
					<p class="xi-sub">Nguồn đầu tiên khách biết tới web và nguồn của lần ghé khách liên hệ. Cho thấy kênh nào "gieo" khách, kênh nào "chốt".</p>
					<?php if ( $touch ) : ?>
					<table>
						<tr><th>Biết tới từ</th><th>Liên hệ từ</th><th class="n">Lead</th></tr>
						<?php foreach ( $touch as $t ) : ?>
							<tr><td><?php echo esc_html( $t->first_src ); ?></td><td><?php echo esc_html( $t->last_src ?: '—' ); ?><?php echo $t->first_src !== $t->last_src ? ' <span class="xi-tag warn">đổi kênh</span>' : ''; ?></td><td class="n"><?php echo (int) $t->n; ?></td></tr>
						<?php endforeach; ?>
					</table>
					<?php else : ?><p class="xi-empty">Chưa có dữ liệu.</p><?php endif; ?>
				</div>

				<div class="xi-card">
					<h3>Phễu form: mở → bắt đầu điền → gửi</h3>
					<p class="xi-sub">Tỷ lệ bỏ dở cao = form dài / hỏi nhiều / khách chưa tin. Mỗi trang tính 1 lần cho mỗi bước. Với Chatbot: mở chat → nhắn tin → để lại SĐT.</p>
					<?php if ( $funnel ) : ?>
					<table>
						<tr><th>Form</th><th class="n" title="Mở popup / mở khung chat">Mở</th><th class="n" title="Bắt đầu điền / bắt đầu nhắn">Bắt đầu</th><th class="n">Gửi</th><th class="n">Bỏ dở</th></tr>
						<?php foreach ( $funnel as $label => $f ) :
							$base = max( $f['start'], $f['submit'] );
							$drop = $base > 0 ? round( ( 1 - $f['submit'] / $base ) * 100 ) : 0; ?>
							<tr><td><?php echo esc_html( Vinhxd_GA4_Events::form_label_name( $label ) ); ?></td><td class="n"><?php echo $f['open'] ? (int) $f['open'] : '—'; ?></td><td class="n"><?php echo (int) $f['start']; ?></td><td class="n"><strong><?php echo (int) $f['submit']; ?></strong></td><td class="n"><?php echo $base ? '<span class="xi-tag ' . ( $drop >= 70 ? 'bad' : ( $drop >= 40 ? 'warn' : 'good' ) ) . '">' . (int) $drop . '%</span>' : '—'; ?></td></tr>
						<?php endforeach; ?>
					</table>
					<?php else : ?><p class="xi-empty">Chưa có dữ liệu (ghi từ bản 1.16).</p><?php endif; ?>
					<?php if ( $calc ) : ?>
						<p style="margin:12px 0 0;font-size:13px;">🧮 Số trang có khách dùng bảng tính dự toán: <?php
							$parts = array();
							foreach ( $calc as $l => $n ) $parts[] = ( $l === 'lan-banh' ? 'Dự toán lăn bánh' : 'Trang xe' ) . ': <strong>' . (int) $n . '</strong>';
							echo wp_kses( implode( ' · ', $parts ), array( 'strong' => array() ) ); ?></p>
					<?php endif; ?>
				</div>

				<?php if ( $chat ) :
					$cf = $funnel['chatbot'] ?? array( 'open' => 0, 'start' => 0, 'submit' => 0 ); ?>
				<div class="xi-card">
					<h3>🤖 Chatbot</h3>
					<p class="xi-sub">Khách mở khung chat → nhắn tin / bấm gợi ý → để lại số điện thoại. Lead chat có trạng thái đồng bộ với <a href="<?php echo esc_url( admin_url( 'admin.php?page=vxcb-leads' ) ); ?>">Chatbot – Khách</a>.</p>
					<div class="xi-kpis">
						<div class="xi-kpi"><b><?php echo (int) $cf['open']; ?></b><span>lượt mở chat</span></div>
						<div class="xi-kpi"><b><?php echo (int) $cf['start']; ?></b><span>bắt đầu nhắn</span></div>
						<div class="xi-kpi"><b><?php echo (int) $cf['submit']; ?></b><span>để lại SĐT<?php echo $cf['start'] ? ' (' . esc_html( min( 100, self::pct( $cf['submit'], $cf['start'] ) ) ) . '%)' : ''; ?></span></div>
					</div>
					<?php if ( $chat['chats'] !== null && $chat['chats'] ) : ?>
						<p style="font-size:13px;margin:0 0 10px;">💬 Cuộc chat có lưu lịch sử (AI): <strong><?php echo (int) $chat['chats']; ?></strong> · trung bình <strong><?php echo esc_html( $chat['avg_msgs'] ); ?></strong> tin/cuộc · <strong><?php echo (int) $chat['chats_lead']; ?></strong> cuộc có SĐT.</p>
					<?php endif; ?>
					<?php if ( $chat['intents'] ) : ?>
					<table>
						<tr><th>Khách hỏi về</th><th class="n">Lead</th><th class="n">Đã chốt</th></tr>
						<?php foreach ( $chat['intents'] as $it ) : ?>
							<tr><td><?php echo esc_html( Vinhxd_GA4_Chatbot_Bridge::intent_label( $it->intent ) ); ?></td><td class="n"><?php echo (int) $it->n; ?></td><td class="n"><?php echo (int) $it->won ?: '—'; ?></td></tr>
						<?php endforeach; ?>
					</table>
					<?php endif; ?>
					<?php if ( $chat['cars'] ) : ?>
						<p style="font-size:13px;margin:10px 0 0;">🚗 Xe được hỏi nhiều: <?php echo esc_html( implode( ' · ', array_map( function( $c ) { return $c->car_name . ' (' . (int) $c->n . ')'; }, $chat['cars'] ) ) ); ?></p>
					<?php endif; ?>
					<?php if ( ! $cf['open'] && ! $chat['intents'] ) : ?><p class="xi-empty">Chưa có dữ liệu chatbot trong khoảng này.</p><?php endif; ?>
				</div>
				<?php endif; ?>

				<div class="xi-card">
					<h3>Khách tìm gì trên web?</h3>
					<p class="xi-sub">Từ khóa gõ vào ô tìm kiếm. Tìm không ra kết quả = gợi ý nội dung / mẫu xe nên bổ sung.</p>
					<?php if ( $searches || $empty ) : ?>
					<div style="display:grid;grid-template-columns:1fr 1fr;gap:14px;">
						<table><tr><th>Tìm nhiều</th><th class="n">Lượt</th></tr>
							<?php foreach ( $searches as $s ) : ?><tr><td><?php echo esc_html( $s->label ); ?></td><td class="n"><?php echo (int) $s->n; ?></td></tr><?php endforeach; ?>
						</table>
						<table><tr><th style="color:#b91c1c;">Không có kết quả</th><th class="n">Lượt</th></tr>
							<?php foreach ( $empty as $s ) : ?><tr><td><?php echo esc_html( $s->label ); ?></td><td class="n"><?php echo (int) $s->n; ?></td></tr><?php endforeach; ?>
							<?php if ( ! $empty ) : ?><tr><td colspan="2" class="xi-empty">Không có 🎉</td></tr><?php endif; ?>
						</table>
					</div>
					<?php else : ?><p class="xi-empty">Chưa có lượt tìm kiếm nào.</p><?php endif; ?>
				</div>
			</div>

			<h2 class="xi-sec">🛡 Chất lượng quảng cáo &amp; click tặc</h2>
			<div class="xi-grid">
				<div class="xi-card" style="grid-column:1/-1;">
					<h3>Lượt vào từ Google Ads theo ngày</h3>
					<p class="xi-sub">Lượt nghi vấn = có dấu hiệu bot / click nhanh bất thường / đổi nhiều IP / 1 IP vào quá 3 lần trong 7 ngày.</p>
					<?php if ( $daily ) : ?>
						<div style="position:relative;height:260px;"><canvas id="xi-ads-chart"></canvas></div>
					<?php else : ?><p class="xi-empty">Chưa có lượt vào từ quảng cáo trong khoảng này.</p><?php endif; ?>
				</div>

				<div class="xi-card xi-wide">
					<h3>Từ khóa: giữ, tối ưu hay phủ định?</h3>
					<p class="xi-sub">Xếp theo số lead. Bấm từ khóa để xem chi tiết trong Nhật ký.</p>
					<?php if ( $kw ) : ?>
					<table>
						<tr><th>Từ khóa</th><th class="n">Vào</th><th class="n">Lead</th><th class="n">Chốt</th><th class="n">Nghi vấn</th><th>Nhận xét</th></tr>
						<?php foreach ( $kw as $k ) : list( $cls, $tip ) = self::keyword_tip( $k ); ?>
							<tr>
								<td><a href="<?php echo esc_url( add_query_arg( array( 'log_search' => $k->keyword, 'log_range' => $range ), $logs_url ) ); ?>"><?php echo esc_html( $k->keyword ); ?></a></td>
								<td class="n"><?php echo (int) $k->visits; ?></td><td class="n"><?php echo (int) $k->leads; ?></td><td class="n"><?php echo (int) $k->won ?: '—'; ?></td><td class="n"><?php echo (int) $k->flagged ?: '—'; ?></td>
								<td><?php echo $tip ? '<span class="xi-tag ' . esc_attr( $cls ) . '">' . esc_html( $tip ) . '</span>' : ''; ?></td>
							</tr>
						<?php endforeach; ?>
					</table>
					<?php else : ?><p class="xi-empty">Chưa có từ khóa. Thêm <code>?keyword={keyword}</code> vào URL cuối cùng (Final URL suffix) trong Google Ads để ghi nhận từ khóa.</p><?php endif; ?>
				</div>

				<div class="xi-card">
					<h3>Quảng cáo theo thiết bị</h3>
					<p class="xi-sub">Thiết bị nào nhiều lượt vào mà ít lead / nhiều nghi vấn → điều chỉnh giá thầu theo thiết bị.</p>
					<?php if ( $devices ) : ?>
					<table>
						<tr><th>Thiết bị</th><th class="n">Lượt vào</th><th class="n">Lead</th><th class="n">Tỷ lệ</th><th class="n">Nghi vấn</th></tr>
						<?php foreach ( $devices as $d ) : ?>
							<tr><td><?php echo esc_html( $d->device ?: '—' ); ?></td><td class="n"><?php echo (int) $d->visits; ?></td><td class="n"><?php echo (int) $d->leads; ?></td><td class="n"><?php echo esc_html( min( 100, self::pct( (int) $d->leads, (int) $d->visits ) ) ); ?>%</td><td class="n"><?php echo (int) $d->flagged ?: '—'; ?></td></tr>
						<?php endforeach; ?>
					</table>
					<?php else : ?><p class="xi-empty">Chưa có dữ liệu.</p><?php endif; ?>

					<h3 style="margin-top:20px;">Hiệu quả các IP đã chặn</h3>
					<p class="xi-sub">Sau khi chặn, IP đó không nên vào lại <em>từ quảng cáo</em>. Vẫn vào lại = IP thuộc chiến dịch chưa áp chặn, hoặc là IP động của nhà mạng.</p>
					<?php if ( $blocked ) : ?>
					<table>
						<tr><th>IP</th><th>Chặn lúc</th><th class="n">Trước</th><th class="n">Sau</th><th>Kết quả</th></tr>
						<?php foreach ( array_slice( $blocked, 0, 15 ) as $b ) : ?>
							<tr><td style="font-family:monospace;"><?php echo esc_html( $b['ip'] ); ?></td><td><?php echo esc_html( wp_date( 'd/m H:i', $b['blocked_at'] ) ); ?></td><td class="n"><?php echo (int) $b['before']; ?></td><td class="n"><?php echo (int) $b['after']; ?></td>
							<td><?php echo $b['after'] ? '<span class="xi-tag warn">⚠ Vẫn vào từ QC</span>' : '<span class="xi-tag good">✅ Không quay lại</span>'; ?></td></tr>
						<?php endforeach; ?>
					</table>
					<?php else : ?><p class="xi-empty">Chưa chặn IP nào. Chặn ngay ở trang <a href="<?php echo esc_url( $logs_url . '&log_filter=frequent' ); ?>">Nhật ký → Nghi vấn click tặc</a>.</p><?php endif; ?>
				</div>
			</div>

			<h2 class="xi-sec">🔍 SEO → lead (Search Console — 28 ngày)</h2>
			<div class="xi-grid">
				<div class="xi-card" style="grid-column:1/-1;">
					<h3>Hiệu quả SEO theo trang &amp; từ khóa tự nhiên</h3>
					<p class="xi-sub">Ghép lượt click từ Google Search Console (28 ngày) với số lead nguồn <strong>Google (tự nhiên)</strong> theo từng trang.</p>
					<?php if ( ! $gsc_ready ) : ?>
						<p class="xi-empty">Chưa kết nối Google Search Console. Vào <a href="<?php echo esc_url( admin_url( 'admin.php?page=vinhxd-ga4-connect' ) ); ?>"><strong>XD Analytics → Kết nối Google</strong></a> để bật.</p>
					<?php elseif ( $seo_err ) : ?>
						<p class="xi-empty" style="color:#b91c1c;">Không tải được dữ liệu Search Console: <?php echo esc_html( $seo_err ); ?></p>
					<?php else : ?>
						<?php if ( ! empty( $seo_drops ) ) : ?>
							<div style="background:#fef2f2;border-left:4px solid #dc2626;padding:10px 14px;border-radius:4px;margin-bottom:14px;font-size:13px;">
								<strong style="color:#b91c1c;">⚠ Cảnh báo giảm mạnh click SEO (&gt; 40% so với 28 ngày trước):</strong>
								<ul style="margin:6px 0 0;padding-left:18px;">
									<?php foreach ( array_slice( $seo_drops, 0, 5 ) as $dr ) : ?>
										<li><code><?php echo esc_html( $dr['path'] ); ?></code>: <strong><?php echo (int) $dr['cur']; ?></strong> click (kỳ trước <?php echo (int) $dr['prev']; ?>, <span style="color:#b91c1c;">↓ <?php echo (int) $dr['drop_pct']; ?>%</span>)</li>
									<?php endforeach; ?>
								</ul>
							</div>
						<?php endif; ?>
						<?php if ( ! empty( $seo_rows ) ) : ?>
							<table>
								<tr><th>Trang</th><th class="n">Click SEO</th><th class="n">Lead tự nhiên</th><th class="n">Tỷ lệ</th><th>Top từ khóa</th></tr>
								<?php foreach ( $seo_rows as $sr ) : ?>
									<tr>
										<td><a href="<?php echo esc_url( $sr['url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $sr['path'] ); ?></a></td>
										<td class="n"><?php echo esc_html( number_format_i18n( $sr['clicks'] ) ); ?></td>
										<td class="n"><strong><?php echo (int) $sr['leads'] ?: '—'; ?></strong></td>
										<td class="n"><?php echo $sr['leads'] > 0 ? esc_html( $sr['rate'] . '%' ) : '—'; ?></td>
										<td style="font-size:12.5px;color:#4b5563;"><?php echo ! empty( $sr['queries'] ) ? esc_html( implode( ' · ', $sr['queries'] ) ) : '—'; ?></td>
									</tr>
								<?php endforeach; ?>
							</table>
						<?php else : ?>
							<p class="xi-empty">Chưa có dữ liệu click Search Console trong 28 ngày qua.</p>
						<?php endif; ?>
					<?php endif; ?>
				</div>
			</div>
		</div>

		<?php if ( $daily ) : ?>
		<script>
		document.addEventListener( 'DOMContentLoaded', function () {
			var el = document.getElementById( 'xi-ads-chart' );
			if ( ! el || typeof Chart === 'undefined' ) return;
			var d = <?php echo wp_json_encode( array(
				'labels'  => array_map( function( $r ) { return wp_date( 'd/m', strtotime( $r->d . ' 12:00:00' ) ); }, $daily ),
				'visits'  => array_map( function( $r ) { return (int) $r->visits - (int) $r->flagged; }, $daily ),
				'flagged' => array_map( function( $r ) { return (int) $r->flagged; }, $daily ),
				'leads'   => array_map( function( $r ) { return (int) $r->leads; }, $daily ),
			) ); ?>;
			new Chart( el, {
				data: {
					labels: d.labels,
					datasets: [
						{ type: 'bar', label: 'Lượt vào bình thường', data: d.visits, backgroundColor: 'rgba(14,149,119,.75)', stack: 'v' },
						{ type: 'bar', label: 'Lượt nghi vấn', data: d.flagged, backgroundColor: 'rgba(220,38,38,.75)', stack: 'v' },
						{ type: 'line', label: 'Lead từ Google Ads', data: d.leads, borderColor: '#f59e0b', backgroundColor: '#f59e0b', tension: .3, yAxisID: 'y1' }
					]
				},
				options: { responsive: true, maintainAspectRatio: false, interaction: { mode: 'index', intersect: false },
					scales: { x: { stacked: true }, y: { stacked: true, beginAtZero: true, title: { display: true, text: 'Lượt vào' } }, y1: { position: 'right', beginAtZero: true, grid: { drawOnChartArea: false }, title: { display: true, text: 'Lead' } } } }
			} );
		} );
		</script>
		<?php endif; ?>
		<?php
	}
}

Vinhxd_GA4_Insights::init();
