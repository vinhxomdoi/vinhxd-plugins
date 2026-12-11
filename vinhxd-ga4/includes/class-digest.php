<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Báo cáo tóm tắt tự gửi qua email (hằng ngày hoặc hằng tuần) - v1.15.
 * Chủ đại lý thường không vào wp-admin: email buổi sáng giúp họ thật sự dùng tới số liệu.
 *
 * Cơ chế: WP-Cron chạy mỗi giờ (tick). Khi tới giờ hẹn và chưa gửi cho kỳ này thì gửi.
 * Gửi bằng wp_mail() - nếu hosting chặn mail, cài plugin SMTP (WP Mail SMTP, FluentSMTP...).
 */
class Vinhxd_GA4_Digest {

	const CRON = 'vinhxd_ga4_digest_tick';

	const OPT_ENABLED    = 'vinhxd_ga4_digest_enabled';
	const OPT_FREQUENCY  = 'vinhxd_ga4_digest_frequency';
	const OPT_HOUR       = 'vinhxd_ga4_digest_hour';
	const OPT_RECIPIENTS = 'vinhxd_ga4_digest_recipients';
	const OPT_LAST       = 'vinhxd_ga4_digest_last';

	public static function init() {
		add_filter( 'cron_schedules', array( __CLASS__, 'add_schedule' ) );
		add_action( self::CRON, array( __CLASS__, 'tick' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_schedule' ) );
		add_action( 'admin_post_vinhxd_ga4_digest_test', array( __CLASS__, 'handle_test' ) );
	}

	public static function add_schedule( $schedules ) {
		if ( ! isset( $schedules['hourly'] ) ) {
			$schedules['hourly'] = array( 'interval' => HOUR_IN_SECONDS, 'display' => 'Mỗi giờ' );
		}
		return $schedules;
	}

	public static function maybe_schedule() {
		$enabled = get_option( self::OPT_ENABLED, '0' ) === '1';
		$next    = wp_next_scheduled( self::CRON );
		if ( $enabled && ! $next ) wp_schedule_event( time() + 300, 'hourly', self::CRON );
		if ( ! $enabled && $next ) wp_clear_scheduled_hook( self::CRON );
	}

	public static function get_recipients() {
		$raw  = (string) get_option( self::OPT_RECIPIENTS, '' );
		$list = array_filter( array_map( 'sanitize_email', array_map( 'trim', preg_split( '/[,;\s]+/', $raw ) ) ), 'is_email' );
		return $list ? array_values( $list ) : array( get_option( 'admin_email' ) );
	}

	/** Khoá của kỳ báo cáo hiện tại - để mỗi kỳ chỉ gửi 1 lần dù cron chạy nhiều lần */
	private static function period_key( $frequency, DateTime $now ) {
		return $frequency === 'weekly' ? 'w' . $now->format( 'o-W' ) : 'd' . $now->format( 'Y-m-d' );
	}

	public static function tick() {
		if ( get_option( self::OPT_ENABLED, '0' ) !== '1' ) return;

		$frequency = get_option( self::OPT_FREQUENCY, 'daily' ) === 'weekly' ? 'weekly' : 'daily';
		$hour      = (int) get_option( self::OPT_HOUR, 8 );
		$now       = new DateTime( 'now', wp_timezone() );

		if ( (int) $now->format( 'G' ) < $hour ) return;

		$key = self::period_key( $frequency, $now );
		if ( get_option( self::OPT_LAST, '' ) === $key ) return;

		// Ghi nhận trước khi gửi để 2 tiến trình cron chạy cùng lúc không gửi trùng
		update_option( self::OPT_LAST, $key, false );
		self::send( $frequency );
	}

	public static function handle_test() {
		if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Không có quyền.' );
		check_admin_referer( 'vinhxd_ga4_digest_test' );

		$frequency = get_option( self::OPT_FREQUENCY, 'daily' ) === 'weekly' ? 'weekly' : 'daily';
		$ok = self::send( $frequency );

		wp_safe_redirect( add_query_arg( array( 'page' => 'vinhxd-ga4-settings', 'digest_test' => $ok ? 'ok' : 'fail' ), admin_url( 'admin.php' ) ) . '#xd-digest' );
		exit;
	}

	// ============================================================
	// DỰNG BÁO CÁO
	// ============================================================

	/** Khoảng thời gian: daily = hôm qua; weekly = 7 ngày kết thúc hôm qua. Kèm kỳ trước để so sánh. */
	public static function periods( $frequency ) {
		$tz   = wp_timezone();
		$days = $frequency === 'weekly' ? 7 : 1;

		$end   = new DateTime( 'yesterday', $tz );
		$start = ( clone $end )->modify( '-' . ( $days - 1 ) . ' days' );
		$p_end   = ( clone $start )->modify( '-1 day' );
		$p_start = ( clone $p_end )->modify( '-' . ( $days - 1 ) . ' days' );

		return array(
			'cur'  => array( 'from' => $start->format( 'Y-m-d 00:00:00' ), 'to' => $end->format( 'Y-m-d 23:59:59' ), 'from_d' => $start->format( 'Y-m-d' ), 'to_d' => $end->format( 'Y-m-d' ) ),
			'prev' => array( 'from' => $p_start->format( 'Y-m-d 00:00:00' ), 'to' => $p_end->format( 'Y-m-d 23:59:59' ) ),
			'label' => $days === 1 ? 'ngày ' . $end->format( 'd/m/Y' ) : $start->format( 'd/m' ) . ' – ' . $end->format( 'd/m/Y' ),
		);
	}

	public static function build( $frequency ) {
		$p = self::periods( $frequency );
		if ( class_exists( 'Vinhxd_GA4_Chatbot_Bridge' ) ) Vinhxd_GA4_Chatbot_Bridge::sync_from_chatbot();

		$cur  = Vinhxd_GA4_Log_Store::stats( $p['cur'] );
		$prev = Vinhxd_GA4_Log_Store::stats( $p['prev'] );

		$data = array(
			'label'    => $p['label'],
			'frequency'=> $frequency,
			'cur'      => $cur,
			'prev'     => $prev,
			'sources'  => Vinhxd_GA4_Log_Store::leads_by_source( $p['cur'] ),
			'keywords' => Vinhxd_GA4_Log_Store::keyword_report( $p['cur'], 5 ),
			'pages'    => Vinhxd_GA4_Log_Store::top_pages( $p['cur'], 5 ),
			'risky'    => Vinhxd_GA4_Log_Store::top_flagged_ips( $p['cur'], 3 ),
			'ga4'      => null,
			'gsc'      => null,
			'reconnect'=> class_exists( 'Vinhxd_GA4_Google_Auth' ) && Vinhxd_GA4_Google_Auth::is_reconnect_required(),
			// v1.16: giờ vàng (theo 30 ngày để đủ dữ liệu), từ khóa nên phủ định, tìm không ra kết quả, form bỏ dở
			'golden'   => Vinhxd_GA4_Insights::golden_hours( Vinhxd_GA4_Log_Store::heatmap( Vinhxd_GA4_Log_Store::range_start( '30d' ) ), 2 ),
			'negative' => array_values( array_filter( Vinhxd_GA4_Log_Store::keyword_report( array( 'from' => Vinhxd_GA4_Log_Store::range_start( '30d' ) ), 30 ), function( $k ) {
				$t = Vinhxd_GA4_Insights::keyword_tip( $k ); return $t[0] === 'bad' || $t[0] === 'warn';
			} ) ),
			'empty'    => Vinhxd_GA4_Events::top_searches( substr( $p['cur']['from'], 0, 10 ), 'search_empty', 5 ),
			'funnel'   => Vinhxd_GA4_Events::form_funnel( substr( $p['cur']['from'], 0, 10 ) ),
		);

		// Số liệu GA4 (nếu đã kết nối) - lỗi thì bỏ qua, email vẫn gửi phần nội bộ
		if ( class_exists( 'Vinhxd_GA4_Google_Auth' ) && Vinhxd_GA4_Google_Auth::is_ga4_ready() && class_exists( 'Vinhxd_GA4_Client' ) ) {
			$client = Vinhxd_GA4_Client::from_settings();
			$report = $client->run_report( array(
				'dateRanges' => array( array( 'startDate' => $p['cur']['from_d'], 'endDate' => $p['cur']['to_d'] ) ),
				'metrics'    => array( array( 'name' => 'activeUsers' ), array( 'name' => 'sessions' ), array( 'name' => 'screenPageViews' ) ),
			) );
			if ( ! is_wp_error( $report ) && ! empty( $report['rows'][0]['metricValues'] ) ) {
				$m = $report['rows'][0]['metricValues'];
				$data['ga4'] = array( 'users' => (int) $m[0]['value'], 'sessions' => (int) $m[1]['value'], 'views' => (int) $m[2]['value'] );
			}
		}

		// Số liệu Search Console (v1.18): 7 ngày gần nhất so với 7 ngày trước (hoặc 28 ngày nếu weekly)
		if ( class_exists( 'Vinhxd_GA4_GSC_Client' ) && Vinhxd_GA4_GSC_Client::is_configured() ) {
			$gsc_days = ( $frequency === 'weekly' ) ? 7 : 7;
			$gsc_cmp  = Vinhxd_GA4_GSC_Client::summary_comparison( $gsc_days, 40 );
			if ( ! is_wp_error( $gsc_cmp ) ) {
				$data['gsc'] = $gsc_cmp;
			}
		}
		return $data;
	}

	private static function total_contacts( $stats ) {
		$a = $stats['actions'];
		return (int) $a['call'] + (int) $a['zalo'] + (int) $a['form_lead'] + (int) $a['click'] + (int) ( $a['chat_lead'] ?? 0 );
	}

	private static function delta_html( $cur, $prev ) {
		if ( $prev <= 0 ) return '';
		$pct = round( ( $cur - $prev ) / $prev * 100 );
		$color = $pct >= 0 ? '#15803d' : '#b91c1c';
		return ' <span style="color:' . $color . ';font-size:12px;">' . ( $pct >= 0 ? '↑' : '↓' ) . ' ' . abs( $pct ) . '% so với kỳ trước</span>';
	}

	public static function render_html( $d ) {
		$site  = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$a     = $d['cur']['actions'];
		$total = self::total_contacts( $d['cur'] );
		$ptot  = self::total_contacts( $d['prev'] );
		$logs  = admin_url( 'admin.php?page=vinhxd-ga4-logs' );
		$cell  = 'padding:8px 10px;border-bottom:1px solid #eee;font-size:13px;';

		ob_start();
		?>
<div style="background:#f4f6f8;padding:20px 0;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:620px;margin:0 auto;background:#fff;border-radius:10px;overflow:hidden;border:1px solid #e5e7eb;">
	<tr><td style="background:#0E9577;color:#fff;padding:18px 22px;">
		<div style="font-size:13px;opacity:.85;"><?php echo esc_html( $site ); ?></div>
		<div style="font-size:19px;font-weight:700;margin-top:2px;">Báo cáo <?php echo esc_html( $d['label'] ); ?></div>
	</td></tr>
	<tr><td style="padding:18px 22px 6px;">
		<?php if ( ! empty( $d['reconnect'] ) ) : ?>
			<div style="background:#fef2f2;border:1px solid #fecaca;border-radius:6px;padding:10px 12px;margin-bottom:12px;font-size:13px;color:#b91c1c;">
				⚠ <strong>Kết nối Google đã bị thu hồi hoặc hết hạn.</strong> Vào <a href="<?php echo esc_url( admin_url( 'admin.php?page=vinhxd-ga4-connect' ) ); ?>" style="color:#b91c1c;font-weight:700;">XD Analytics → Kết nối Google</a> để kết nối lại.
			</div>
		<?php endif; ?>
		<div style="font-size:15px;color:#111;"><strong style="font-size:24px;color:#0E9577;"><?php echo (int) $total; ?></strong> lượt liên hệ<?php echo self::delta_html( $total, $ptot ); // phpcs:ignore ?></div>
		<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:12px;text-align:center;">
			<tr>
				<?php foreach ( array( array( '📞', 'Gọi điện', $a['call'] ), array( '💬', 'Zalo', $a['zalo'] ), array( '📝', 'Form', $a['form_lead'] ), array( '🤖', 'Chatbot', $a['chat_lead'] ?? 0 ), array( '🖱', 'Click khác', $a['click'] ) ) as $c ) : ?>
				<td style="padding:10px 4px;background:#f8fafb;border-radius:8px;">
					<div style="font-size:20px;font-weight:700;color:#111;"><?php echo (int) $c[2]; ?></div>
					<div style="font-size:12px;color:#666;"><?php echo esc_html( $c[0] . ' ' . $c[1] ); ?></div>
				</td>
				<?php endforeach; ?>
			</tr>
		</table>
		<?php if ( $d['ga4'] ) : ?>
			<p style="font-size:13px;color:#555;margin:12px 0 0;">🌐 Google Analytics: <strong><?php echo esc_html( number_format_i18n( $d['ga4']['users'] ) ); ?></strong> người dùng · <strong><?php echo esc_html( number_format_i18n( $d['ga4']['sessions'] ) ); ?></strong> phiên · <strong><?php echo esc_html( number_format_i18n( $d['ga4']['views'] ) ); ?></strong> lượt xem</p>
		<?php endif; ?>
		<?php if ( ! empty( $d['gsc'] ) ) :
			$g = $d['gsc'];
			$g_delta = ( $g['delta_pct'] !== null ) ? ( ( $g['delta_pct'] >= 0 ? '+' : '' ) . $g['delta_pct'] . '%' ) : '';
			$g_parts = array();
			if ( ! empty( $g['top_gain'] ) ) {
				$g_parts[] = 'tăng mạnh: ' . $g['top_gain']['path'] . ' (+' . (int) $g['top_gain']['diff'] . ')';
			}
			if ( ! empty( $g['top_drop'] ) ) {
				$g_parts[] = 'giảm mạnh: ' . $g['top_drop']['path'] . ' (' . (int) $g['top_drop']['diff'] . ')';
			}
		?>
			<p style="font-size:13px;color:#555;margin:8px 0 0;">🔍 Search Console (7 ngày): <strong><?php echo esc_html( number_format_i18n( $g['clicks'] ) ); ?></strong> click<?php echo $g_delta ? ' (' . esc_html( $g_delta ) . ')' : ''; ?><?php echo $g_parts ? ' · ' . esc_html( implode( ' · ', $g_parts ) ) : ''; ?></p>
			<?php if ( ! empty( $g['drops'] ) ) : ?>
				<p style="font-size:12.5px;color:#b91c1c;margin:6px 0 0;">⚠ Trang giảm &gt; 40% click SEO: <?php echo esc_html( implode( ', ', array_map( function ( $x ) { return $x['path'] . ' (-' . $x['drop_pct'] . '%)'; }, array_slice( $g['drops'], 0, 3 ) ) ) ); ?></p>
			<?php endif; ?>
		<?php endif; ?>
		<p style="font-size:13px;color:#555;margin:8px 0 0;">✅ Lead đã chốt: <strong><?php echo (int) $d['cur']['statuses']['won']; ?></strong> · 🗑 Lead rác: <strong><?php echo (int) $d['cur']['statuses']['spam']; ?></strong> · 🚨 Nghi vấn: <strong><?php echo (int) $d['cur']['flagged']; ?></strong></p>
	</td></tr>

	<?php if ( $d['sources'] ) : ?>
	<tr><td style="padding:14px 22px 0;">
		<div style="font-weight:700;font-size:14px;margin-bottom:6px;">Lead theo nguồn</div>
		<table role="presentation" width="100%" cellpadding="0" cellspacing="0">
			<?php foreach ( $d['sources'] as $s ) : ?>
			<tr><td style="<?php echo esc_attr( $cell ); ?>"><?php echo esc_html( $s->source ?: 'Tự nhiên/Khác' ); ?></td><td style="<?php echo esc_attr( $cell ); ?>text-align:right;font-weight:600;"><?php echo (int) $s->leads; ?></td></tr>
			<?php endforeach; ?>
		</table>
	</td></tr>
	<?php endif; ?>

	<?php if ( $d['keywords'] ) : ?>
	<tr><td style="padding:14px 22px 0;">
		<div style="font-weight:700;font-size:14px;margin-bottom:6px;">Từ khóa Google Ads nổi bật</div>
		<table role="presentation" width="100%" cellpadding="0" cellspacing="0">
			<tr><td style="<?php echo esc_attr( $cell ); ?>color:#888;">Từ khóa</td><td style="<?php echo esc_attr( $cell ); ?>color:#888;text-align:right;">Lượt vào</td><td style="<?php echo esc_attr( $cell ); ?>color:#888;text-align:right;">Lead</td></tr>
			<?php foreach ( $d['keywords'] as $k ) : ?>
			<tr><td style="<?php echo esc_attr( $cell ); ?>"><?php echo esc_html( $k->keyword ); ?></td><td style="<?php echo esc_attr( $cell ); ?>text-align:right;"><?php echo (int) $k->visits; ?></td><td style="<?php echo esc_attr( $cell ); ?>text-align:right;font-weight:600;"><?php echo (int) $k->leads; ?></td></tr>
			<?php endforeach; ?>
		</table>
	</td></tr>
	<?php endif; ?>

	<?php if ( $d['pages'] ) : ?>
	<tr><td style="padding:14px 22px 0;">
		<div style="font-weight:700;font-size:14px;margin-bottom:6px;">Trang ra nhiều lead nhất</div>
		<table role="presentation" width="100%" cellpadding="0" cellspacing="0">
			<?php foreach ( $d['pages'] as $pg ) :
				$path = wp_parse_url( $pg->source_page, PHP_URL_PATH ) ?: $pg->source_page; ?>
			<tr><td style="<?php echo esc_attr( $cell ); ?>"><a href="<?php echo esc_url( $pg->source_page ); ?>" style="color:#0E9577;text-decoration:none;"><?php echo esc_html( urldecode( $path ) ); ?></a></td><td style="<?php echo esc_attr( $cell ); ?>text-align:right;font-weight:600;"><?php echo (int) $pg->leads; ?></td></tr>
			<?php endforeach; ?>
		</table>
	</td></tr>
	<?php endif; ?>

	<?php
	$started = 0; $sent = 0;
	foreach ( $d['funnel'] as $f ) { $started += $f['start']; $sent += $f['submit']; }
	if ( $d['golden'] || $d['negative'] || $d['empty'] || $started ) : ?>
	<tr><td style="padding:14px 22px 0;">
		<div style="font-weight:700;font-size:14px;margin-bottom:6px;">Gợi ý hành động</div>
		<ul style="margin:0;padding-left:18px;font-size:13px;color:#333;line-height:1.7;">
			<?php if ( $d['golden'] ) : ?><li>🌟 Giờ vàng (30 ngày): <?php echo esc_html( implode( ' · ', $d['golden'] ) ); ?> – nên có người trực.</li><?php endif; ?>
			<?php if ( $started ) : ?><li>📝 <?php echo (int) $started; ?> lượt bắt đầu điền form, <?php echo (int) $sent; ?> lượt gửi thành công<?php echo $started > $sent ? ' (bỏ dở ' . (int) round( ( 1 - $sent / $started ) * 100 ) . '%)' : ''; ?>.</li><?php endif; ?>
			<?php if ( $d['negative'] ) : ?><li>✂ Từ khóa nên xem lại / phủ định: <?php echo esc_html( implode( ', ', array_slice( wp_list_pluck( $d['negative'], 'keyword' ), 0, 5 ) ) ); ?>.</li><?php endif; ?>
			<?php if ( $d['empty'] ) : ?><li>🔍 Khách tìm nhưng web không có kết quả: <?php echo esc_html( implode( ', ', wp_list_pluck( $d['empty'], 'label' ) ) ); ?>.</li><?php endif; ?>
		</ul>
	</td></tr>
	<?php endif; ?>

	<?php if ( $d['risky'] ) : ?>
	<tr><td style="padding:14px 22px 0;">
		<div style="font-weight:700;font-size:14px;margin-bottom:6px;color:#b91c1c;">IP nghi vấn click tặc</div>
		<table role="presentation" width="100%" cellpadding="0" cellspacing="0">
			<?php foreach ( $d['risky'] as $r ) : ?>
			<tr><td style="<?php echo esc_attr( $cell ); ?>font-family:monospace;"><?php echo esc_html( $r->ip ); ?></td><td style="<?php echo esc_attr( $cell ); ?>text-align:right;"><?php echo (int) $r->hits; ?> lượt</td></tr>
			<?php endforeach; ?>
		</table>
	</td></tr>
	<?php endif; ?>

	<tr><td style="padding:18px 22px 22px;">
		<a href="<?php echo esc_url( $logs ); ?>" style="display:inline-block;background:#0E9577;color:#fff;text-decoration:none;padding:10px 18px;border-radius:6px;font-weight:600;font-size:13px;">Xem nhật ký &amp; cập nhật trạng thái lead →</a>
		<p style="font-size:11.5px;color:#999;margin:14px 0 0;">Email tự động từ plugin XD Analytics. Tắt/đổi người nhận tại XD Analytics → Cài đặt → Báo cáo tự động qua email.</p>
	</td></tr>
</table>
</div>
		<?php
		return ob_get_clean();
	}

	public static function send( $frequency = 'daily' ) {
		$d     = self::build( $frequency );
		$a     = $d['cur']['actions'];
		$site  = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$subject = sprintf( '[%s] Báo cáo %s: %d gọi · %d Zalo · %d form', $site, $d['label'], $a['call'], $a['zalo'], $a['form_lead'] ) . ( ! empty( $a['chat_lead'] ) ? sprintf( ' · %d chat', $a['chat_lead'] ) : '' );

		return wp_mail( self::get_recipients(), $subject, self::render_html( $d ), array( 'Content-Type: text/html; charset=UTF-8' ) );
	}
}

Vinhxd_GA4_Digest::init();
