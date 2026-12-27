<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/*
 * XD Extra → Nút Liên Hệ. Khung xem trước dùng chính markup + CSS của frontend
 * (khung có transform nên các nút position: fixed nằm gọn trong khung).
 */
add_action( 'admin_enqueue_scripts', function () {
	if ( ( $_GET['page'] ?? '' ) !== 'xd-contact-buttons' ) return; // phpcs:ignore WordPress.Security.NonceVerification
	wp_enqueue_style( 'xd-extra-style', XD_ASSETS_URL . 'css/xd-extra.css', [], XD_VERSION );
	wp_enqueue_style( 'xd-extra-admin', XD_ASSETS_URL . 'css/admin-contact.css', [ 'xd-extra-style' ], XD_VERSION );
	wp_enqueue_script( 'xd-extra-admin', XD_ASSETS_URL . 'js/admin-contact.js', [], XD_VERSION, true );
} );

function xd_contact_buttons_page() {
	$cfg     = xd_cbtn_get();
	$ui      = xd_cbtn_ui();
	$choices = xd_cbtn_choices();
	$oto     = xd_oto_popup();
	$groups  = [ 'phone' => 'Gọi điện', 'quote' => 'Báo giá', 'zalo' => 'Zalo', 'fb' => 'Messenger', 'blink' => 'Nút nhấp nháy (chỉ điện thoại)' ];
	$ph      = [ 'phone' => 'Trống = hiện số điện thoại', 'quote' => 'Nhận báo giá', 'zalo' => 'Chat Zalo', 'fb' => 'Messenger', 'blink' => '' ];
	$select  = function ( $k, $label ) use ( $choices, $ui ) {
		echo '<label class="xdc-f"><span>' . esc_html( $label ) . '</span><select name="xd_cbtn_ui[' . esc_attr( $k ) . ']" data-ui="' . esc_attr( $k ) . '">';
		foreach ( $choices[ $k ] as $v => $t ) echo '<option value="' . esc_attr( $v ) . '"' . selected( $ui[ $k ], $v, false ) . '>' . esc_html( $t ) . '</option>';
		echo '</select></label>';
	};
	$num = function ( $name, $val, $label, $ph = 'px' ) {
		echo '<label class="xdc-f xdc-n"><span>' . esc_html( $label ) . '</span><input type="number" name="' . esc_attr( $name ) . '" value="' . esc_attr( $val ) . '" placeholder="' . esc_attr( $ph ) . '"></label>';
	};
	?>
	<div class="wrap xdc">
		<h1>Nút Liên Hệ</h1>
		<p class="description">Số điện thoại, Zalo, Facebook lấy từ trang Thông tin (<code>thong-tin</code>). Nút nào chưa có dữ liệu thì tự ẩn.</p>
		<?php settings_errors(); ?>
		<form method="post" action="options.php" class="xdc-grid">
			<?php settings_fields( 'xd_cbtn_group' ); ?>
			<div class="xdc-main">

				<section class="xdc-box">
					<h2>Kiểu hiển thị</h2>
					<div class="xdc-cards">
						<?php foreach ( $choices['layout'] as $v => $t ) : ?>
						<label class="xdc-card"><input type="radio" name="xd_cbtn_ui[layout]" value="<?php echo esc_attr( $v ); ?>" data-ui="layout" <?php checked( $ui['layout'], $v ); ?>><strong><?php echo esc_html( $t[0] ); ?></strong><small><?php echo esc_html( $t[1] ); ?></small></label>
						<?php endforeach; ?>
					</div>
					<div class="xdc-row">
						<?php $select( 'fx', 'Hiệu ứng' ); $select( 'fx_on', 'Áp dụng cho' ); $select( 'tone', 'Tông màu' ); $select( 'size', 'Cỡ nút' ); ?>
					</div>
					<div class="xdc-row" data-not="classic">
						<?php
						$select( 'side', 'Vị trí' );
						$num( 'xd_cbtn_ui[x]', $ui['x'], 'Cách mép (px)' );
						$num( 'xd_cbtn_ui[bottom]', $ui['bottom'], 'Cách đáy (px)' );
						$num( 'xd_cbtn_ui[bottom_m]', $ui['bottom_m'], 'Cách đáy mobile', '= máy tính' );
						?>
					</div>
				</section>

				<section class="xdc-box">
					<h2>Trên điện thoại</h2>
					<div class="xdc-row"><?php $select( 'mobile', 'Cách hiển thị' ); ?></div>
					<p><label><input type="checkbox" name="xd_cbtn_ui[bar_hide]" value="1" <?php checked( $ui['bar_hide'], '1' ); ?>> Ẩn nút nổi ở trang đã có thanh liên hệ dưới đáy của VinhXD Ô tô (khỏi trùng nút)</label></p>
					<p class="description">Không ẩn thì nút tự đẩy lên trên thanh đáy và chatbot, không đè nhau.</p>
				</section>

				<?php foreach ( $groups as $key => $label ) : $btn = $cfg[ $key ]; $n = 'xd_cbtn[' . $key . ']'; ?>
				<section class="xdc-box" data-k="<?php echo esc_attr( $key ); ?>">
					<div class="xdc-head">
						<label class="xdc-on"><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[enable]" value="1" data-enable <?php checked( '1', $btn['enable'] ); ?>> <strong><?php echo esc_html( $label ); ?></strong></label>
						<input type="color" name="<?php echo esc_attr( $n ); ?>[color]" value="<?php echo esc_attr( $btn['color'] ); ?>" data-color aria-label="Màu nút <?php echo esc_attr( $label ); ?>">
					</div>
					<div class="xdc-row">
						<label class="xdc-f xdc-w"><span>Chữ trên nút</span><input type="text" name="<?php echo esc_attr( $n ); ?>[text]" value="<?php echo esc_attr( $btn['text'] ); ?>" placeholder="<?php echo esc_attr( $ph[ $key ] ); ?>" data-text></label>
						<?php if ( $key === 'blink' ) : ?>
						<label class="xdc-f"><span>Chữ nổi bật</span><input type="text" name="xd_cbtn[blink][highlight]" value="<?php echo esc_attr( $btn['highlight'] ); ?>"></label>
						<label class="xdc-f"><span>SĐT riêng</span><input type="text" name="xd_cbtn[blink][phone]" value="<?php echo esc_attr( $btn['phone'] ); ?>" placeholder="Trống = SĐT ở Thông tin"></label>
						<?php elseif ( $key === 'quote' ) : ?>
						<label class="xdc-f xdc-w"><span>Link khi bấm</span><input type="text" name="xd_cbtn[quote][link]" value="<?php echo esc_attr( $btn['link'] ); ?>" placeholder="<?php echo $oto ? 'Trống = popup báo giá của VinhXD Ô tô' : '/bang-gia/ hoặc #id-popup'; ?>"></label>
						<?php endif; ?>
					</div>
					<?php if ( $key === 'quote' ) : ?>
					<p class="description"><?php echo $oto ? 'Đã nhận VinhXD Ô tô: để trống link thì nút mở popup báo giá có sẵn.' : 'Chưa có VinhXD Ô tô: cần nhập link thì nút mới hiện.'; ?> Nhập <code>#chat</code> để mở Vĩnh XD Chatbot.</p>
					<?php endif; ?>
					<div class="xdc-row"<?php echo $key === 'blink' ? '' : ' data-only="classic"'; ?>>
						<?php
						$num( $n . '[left]', $btn['left'], 'Cách trái (px)' );
						$num( $n . '[right]', $btn['right'], 'hoặc Cách phải' );
						$num( $n . '[bottom]', $btn['bottom'], 'Cách đáy (px)' );
						$num( $n . '[bottom_m]', $btn['bottom_m'], 'Cách đáy mobile', '= máy tính' );
						?>
					</div>
				</section>
				<?php endforeach; ?>

				<?php submit_button( 'Lưu thay đổi' ); ?>
			</div>

			<aside class="xdc-side">
				<div class="xdc-sticky">
					<h2>Xem trước</h2>
					<div class="xdc-pv" id="xdc-pv">
						<div class="xdc-pv-page" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i></div>
						<?php
						$items = xd_cbtn_items( true );
						foreach ( array_keys( $choices['layout'] ) as $l ) {
							$u = array_merge( $ui, [ 'layout' => $l, 'x' => $l === 'side' ? 0 : 16, 'bottom' => 18, 'bottom_m' => '', 'fx' => 'none' ] );
							echo '<div class="xdc-pv-l" data-l="' . esc_attr( $l ) . '" hidden inert>' . ( $l === 'classic' ? '<div class="xdc-pv-c">' . xd_cta_classic( $items, $u, '', true ) . '</div>' : xd_cta_cluster( $items, $u ) ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput
						}
						?>
					</div>
					<p class="description">Màu, chữ, hiệu ứng đổi ngay khi chọn. Bấm Lưu để áp dụng lên web.</p>
					<h3>Thanh đáy điện thoại</h3>
					<div class="xdc-pv-bar" id="xdc-pv-bar" inert><?php echo xd_cta_bar( $items ); // phpcs:ignore WordPress.Security.EscapeOutput ?></div>
				</div>
			</aside>
		</form>
	</div>
	<?php
}
