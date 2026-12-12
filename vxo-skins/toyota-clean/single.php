<?php
/**
 * Trang xe – Toyota Clean (slug: toyota-clean).
 * Phong cách Clean Glass Split nền sáng hiện đại, tương thích 100% lõi VinhXD Ô tô 4.0 (vxo-ui.js).
 */
use VinhXD\Oto\Blocks\Blocks;
use VinhXD\Oto\Core\Settings;
use VinhXD\Oto\Data\Car;
use VinhXD\Oto\License\License;
use VinhXD\Oto\Support\Contact;
use VinhXD\Oto\Support\Fmt;

defined( 'ABSPATH' ) || exit;

get_header();
while ( have_posts() ) :
	the_post();
	$id       = get_the_ID();
	$title    = get_the_title();
	$raw      = (string) get_post_field( 'post_content', $id );
	$own      = has_shortcode( $raw, 'vinhxd_trangxe' ) || has_shortcode( $raw, 'vinhxd_hero_xe' );
	$D        = Blocks::payload( $id );
	$phi      = License::has( 'phi' );
	$sections = Car::sections( $id );
	$gallery  = Car::gallery( $id );
	$promo    = Car::promo_text( $id );
	$offers   = $D['offers'];
	$min      = Car::min_price( $id );
	$c        = Contact::get();
	$dong     = array_values( Blocks::dong_names( $id ) );
	$seg      = $dong ? $dong[0] : '';
	$img      = $D['colors'][0]['img'] ?? $D['img'];
	$nomau    = ! empty( $D['nomau'] );
	$cols     = $nomau ? array() : array_filter( $D['colors'], function ( $x ) { return $x['name'] !== ''; } );
	$has_body = trim( wp_strip_all_tags( $raw ) ) !== '' || $own;
	$v0       = $D['versions'][0] ?? array( 'name' => $title, 'price' => $min );
	$lmax     = (int) ( Blocks::shared()['loan']['ltvMax'] ?? 0 );
	$dealer   = ! empty( $c['ten'] ) ? $c['ten'] : get_bloginfo( 'name' );

	$nav = array();
	if ( ! $own ) $nav['xe-chon'] = 'Chọn xe';
	if ( ! $own && $phi ) $nav['vxo-dutoan'] = 'Lăn bánh & trả góp';
	if ( $has_body ) $nav['vxo-gioithieu'] = 'Tổng quan';
	foreach ( $sections as $k => $s ) $nav[ 'vxo-' . $k ] = $k === 'thongso' ? 'Thông số' : $s['label'];
	if ( $gallery ) $nav['vxo-anh'] = 'Hình ảnh';
	$nav['bao-gia-xe'] = 'Báo giá';
	$kicker = function ( $t, $light = false ) { return '<span class="vxq-kicker' . ( $light ? ' light' : '' ) . '">' . esc_html( $t ) . '</span>'; };
	?>
<main id="primary" class="vxo vxq vxo-single vxo-skin-toyota-clean" data-xe="<?php echo (int) $id; ?>">
	<?php if ( ! $own ) : ?>
	<section id="xe-chon" class="tc-hero" data-vxo-hero data-xe="<?php echo (int) $id; ?>">
		<div class="vxq-wrap">
			<nav class="vxq-crumb tc-crumb" aria-label="Đường dẫn">
				<a href="<?php echo esc_url( home_url( '/' ) ); ?>">Trang chủ</a><span>›</span>
				<?php if ( get_post_type_archive_link( 'xe' ) ) : ?><a href="<?php echo esc_url( get_post_type_archive_link( 'xe' ) ); ?>">Xe</a><span>›</span><?php endif; ?>
				<span aria-current="page"><?php echo esc_html( $title ); ?></span>
			</nav>

			<div class="tc-tophead">
				<div>
					<span class="tc-kicker">CHÍNH HÃNG <?php echo esc_html( mb_strtoupper( $dealer ) ); ?><?php if ( $seg !== '' ) : ?> · <?php echo esc_html( mb_strtoupper( $seg ) ); ?><?php endif; ?></span>
					<h1 class="tc-title"><?php echo esc_html( $title ); ?></h1>
					<?php if ( $tl = Car::tagline( $id ) ) : ?><p class="tc-tag"><?php echo esc_html( $tl ); ?></p><?php endif; ?>
				</div>
				<div class="tc-quick-links">
					<?php if ( $phi ) : ?><a class="tc-pill-link" href="#vxo-dutoan">Tính phí lăn bánh ↗</a><?php endif; ?>
					<?php if ( isset( $sections['thongso'] ) ) : ?><a class="tc-pill-link" href="#vxo-thongso">Xem bảng thông số</a><?php endif; ?>
				</div>
			</div>

			<div class="tc-grid">
				<div class="tc-left">
					<div class="tc-media-card">
						<?php if ( $cols && $gallery ) : ?>
						<div class="tc-mode-tabs" role="tablist">
							<button type="button" class="tc-mode-btn is-active" data-tc-mode="color" role="tab" aria-selected="true">Ảnh màu xe (<?php echo (int) count( $cols ); ?>)</button>
							<button type="button" class="tc-mode-btn" data-tc-mode="photo" role="tab" aria-selected="false">Ảnh thực tế (<?php echo (int) count( $gallery ); ?>)</button>
						</div>
						<?php endif; ?>

						<div class="tc-stage" data-tc-stage="color">
							<?php if ( $img ) : ?><img src="<?php echo esc_url( $img ); ?>" alt="<?php echo esc_attr( $title ); ?>" class="vxq-main-img vxo-hero__img" fetchpriority="high" decoding="async"><?php endif; ?>
							<?php if ( $seg !== '' ) : ?><span class="tc-stage-badge"><?php echo esc_html( $seg ); ?></span><?php endif; ?>
						</div>

						<?php if ( $gallery ) : ?>
						<div class="tc-stage is-photo" data-tc-stage="photo" hidden>
							<img src="<?php echo esc_url( $gallery[0]['full'] ); ?>" alt="<?php echo esc_attr( $gallery[0]['alt'] ?: $title ); ?>" class="tc-photo-main" loading="lazy" decoding="async">
						</div>
						<?php endif; ?>

						<?php if ( $cols ) : ?>
						<div class="tc-color-chips" data-tc-panel="color" role="radiogroup" aria-label="Chọn màu ngoại thất">
							<?php foreach ( $cols as $i => $col ) :
								$bg  = ! empty( $col['hex2'] ) ? 'linear-gradient(135deg,' . $col['hex'] . ' 50%,' . $col['hex2'] . ' 50%)' : ( $col['hex'] ?: '#ccc' );
								$fee = ! empty( $col['price'] ) ? (int) $col['price'] : 0;
								?>
							<button type="button" class="tc-color-chip<?php echo $i === 0 ? ' is-on' : ''; ?>" role="radio" aria-checked="<?php echo $i === 0 ? 'true' : 'false'; ?>" data-color="<?php echo (int) $i; ?>">
								<i style="background:<?php echo esc_attr( $bg ); ?>"></i>
								<span><?php echo esc_html( Fmt::ucfirst( $col['name'] ) ); ?><?php if ( $fee > 0 ) : ?> (+<?php echo esc_html( round( $fee / 1000000 ) ); ?>tr)<?php endif; ?></span>
							</button>
							<?php endforeach; ?>
						</div>
						<?php endif; ?>

						<?php if ( $gallery ) : ?>
						<div class="tc-gal-thumbs" data-tc-panel="photo" hidden>
							<?php foreach ( array_slice( $gallery, 0, 5 ) as $gi => $g ) : ?>
							<button type="button" class="tc-gal-btn<?php echo $gi === 0 ? ' is-active' : ''; ?>" data-tc-photo="<?php echo esc_url( $g['full'] ); ?>" aria-label="Ảnh thực tế <?php echo (int) $gi + 1; ?>">
								<img src="<?php echo esc_url( $g['thumb'] ); ?>" alt="<?php echo esc_attr( $g['alt'] ?: $title ); ?>" loading="lazy" decoding="async">
							</button>
							<?php endforeach; ?>
						</div>
						<?php endif; ?>
					</div>

					<?php if ( $promo ) : ?>
					<div class="tc-promo-box" id="vxo-uudai">
						<h3 class="tc-promo-h"><?php echo Fmt::icon( 'gift', 16 ); // phpcs:ignore ?>Ưu đãi khi mua xe tại <?php echo esc_html( $dealer ); ?></h3>
						<div class="tc-promo-b"><?php echo Fmt::kses( wpautop( $promo ) ); // phpcs:ignore ?></div>
					</div>
					<?php endif; ?>
				</div>

				<aside class="tc-buy" aria-label="Chọn phiên bản và báo giá">
					<div class="tc-buy-head">
						<div>
							<small><?php echo $offers ? 'Giá sau ưu đãi' : 'Giá niêm yết'; ?></small>
							<strong data-o="net"><?php echo $min > 0 ? esc_html( Fmt::money( $min ) ) : 'Liên hệ'; ?></strong>
						</div>
						<?php if ( $phi && $lmax > 0 && $min > 0 ) : ?>
						<div class="tc-buy-gop">
							<small>Trả trước chỉ từ</small>
							<b data-o="pre0"><?php echo esc_html( Fmt::money( round( $min * ( 100 - $lmax ) / 100000 ) * 1000 ) ); ?></b>
						</div>
						<?php endif; ?>
					</div>

					<div class="tc-buy-body">
						<?php if ( $D['versions'] ) : ?>
						<div class="vxq-blk">
							<div class="vxq-lbl">Chọn phiên bản<?php if ( count( $D['versions'] ) > 1 ) : ?> <span><?php echo (int) count( $D['versions'] ); ?> phiên bản</span><?php endif; ?></div>
							<div class="tc-vers vxo-vers" role="radiogroup" aria-label="Phiên bản">
								<?php foreach ( $D['versions'] as $i => $v ) : ?>
								<button type="button" class="tc-ver vxo-ver<?php echo $i === 0 ? ' is-on' : ''; ?>" role="radio" aria-checked="<?php echo $i === 0 ? 'true' : 'false'; ?>" data-ver="<?php echo (int) $i; ?>">
									<span class="tc-ver-l"><span class="tc-dot"></span><b><?php echo esc_html( $v['name'] ); ?></b></span>
									<em><?php echo $v['price'] > 0 ? esc_html( Fmt::money( $v['price'] ) ) : 'Liên hệ'; ?></em>
								</button>
								<?php endforeach; ?>
							</div>
						</div>
						<?php endif; ?>

						<?php if ( ! empty( $D['options'] ) ) : ?>
						<div class="vxq-blk vxq-opts">
							<?php foreach ( $D['options'] as $i => $o ) : ?>
							<button type="button" class="vxq-opt" data-opt="<?php echo (int) $i; ?>" aria-pressed="false"><i></i><span><?php echo esc_html( $o['name'] ); ?></span><em>+<?php echo esc_html( Fmt::money( $o['price'] ) ); ?></em></button>
							<?php endforeach; ?>
						</div>
						<?php endif; ?>

						<?php if ( $offers ) : ?>
						<div class="vxq-km">
							<div class="vxq-km-t"><?php echo Fmt::icon( 'gift', 16 ); // phpcs:ignore ?>Ưu đãi áp dụng</div>
							<?php foreach ( $offers as $i => $o ) : ?>
							<button type="button" class="vxq-off" data-off="<?php echo (int) $i; ?>" aria-pressed="false">
								<i><?php echo Fmt::icon( 'check', 13 ); // phpcs:ignore ?></i>
								<span><?php echo esc_html( $o['name'] ); ?><?php if ( ! empty( $o['pct'] ) ) : ?><small>Giảm <?php echo esc_html( Fmt::pct( $o['pct'] ) ); ?> giá xe</small><?php endif; ?><?php if ( ! empty( $o['du'] ) ) : ?><small>Trừ vào đối ứng</small><?php endif; ?></span>
								<em data-offamt="<?php echo (int) $i; ?>" data-full></em>
							</button>
							<?php endforeach; ?>
							<?php if ( count( array_filter( array_column( $offers, 'nhom' ) ) ) ) : ?><p class="vxq-km-note">Chương trình cùng nhóm chỉ chọn được một.</p><?php endif; ?>
						</div>
						<?php endif; ?>

						<div class="tc-summary">
							<div class="tc-sum-row"><span>Giá niêm yết</span><strong data-o="list"><?php echo $min > 0 ? esc_html( Fmt::money( $min ) ) : 'Liên hệ'; ?></strong></div>
							<?php if ( $cols ) : $first = reset( $cols ); ?>
							<div class="tc-sum-row"><span>Màu ngoại thất</span><strong data-o="color"><?php echo esc_html( Fmt::ucfirst( $first['name'] ) ); ?></strong></div>
							<?php endif; ?>
							<?php if ( $offers ) : ?>
							<div class="tc-sum-row"><span>Tổng ưu đãi</span><strong class="tc-save" data-o="save">0 đ</strong></div>
							<?php endif; ?>
						</div>

						<div class="tc-ctas">
							<button type="button" class="tc-btn-red vxo-btn-baogia" data-vxo-lead="bao-gia" data-xe="<?php echo (int) $id; ?>"><?php echo $phi ? 'NHẬN BÁO GIÁ LĂN BÁNH CHI TIẾT' : 'NHẬN BÁO GIÁ CHI TIẾT'; ?> ↗</button>
							<div class="tc-cta-pair">
								<?php if ( $c['tel'] ) : ?>
								<a class="tc-btn-charcoal vxo-btn-goi" href="tel:<?php echo esc_attr( $c['tel'] ); ?>"><?php echo Fmt::icon( 'phone', 16 ); // phpcs:ignore ?><?php echo esc_html( $c['sdt'] ); ?></a>
								<?php else : ?>
								<button type="button" class="tc-btn-charcoal vxo-btn-laithu" data-vxo-lead="lai-thu" data-xe="<?php echo (int) $id; ?>">ĐĂNG KÝ LÁI THỬ</button>
								<?php endif; ?>
								<?php if ( $c['zalo'] ) : ?>
								<a class="tc-btn-zalo vxo-btn-zalo" href="<?php echo esc_url( $c['zalo'] ); ?>" target="_blank" rel="noopener"><?php echo Fmt::icon( 'chat', 16 ); // phpcs:ignore ?>NHẮN ZALO</a>
								<?php else : ?>
								<button type="button" class="tc-btn-zalo vxo-btn-laithu" data-vxo-lead="lai-thu" data-xe="<?php echo (int) $id; ?>">ĐĂNG KÝ LÁI THỬ</button>
								<?php endif; ?>
							</div>
						</div>
						<p class="vxq-note">Giá đã gồm VAT.<?php echo $phi ? ' Giá lăn bánh tính theo khu vực đăng ký ở mục bên dưới.' : ''; ?></p>
					</div>
				</aside>
			</div>
			<script type="application/json" class="vxo-data"><?php echo Fmt::json( array( 'cars' => array( $D ) ) + Blocks::shared() ); // phpcs:ignore ?></script>
		</div>
		<?php if ( $cols && $gallery ) : ?>
		<script>
		(function(){
			var root = document.getElementById('xe-chon');
			if (!root) return;
			var modeBtns = root.querySelectorAll('[data-tc-mode]');
			var stages = root.querySelectorAll('[data-tc-stage]');
			var panels = root.querySelectorAll('[data-tc-panel]');
			modeBtns.forEach(function(btn){
				btn.addEventListener('click', function(){
					var m = btn.getAttribute('data-tc-mode');
					modeBtns.forEach(function(b){ b.classList.toggle('is-active', b === btn); b.setAttribute('aria-selected', b === btn ? 'true' : 'false'); });
					stages.forEach(function(s){ s.hidden = s.getAttribute('data-tc-stage') !== m; });
					panels.forEach(function(p){ p.hidden = p.getAttribute('data-tc-panel') !== m; });
				});
			});
			var photoMain = root.querySelector('.tc-photo-main');
			var galBtns = root.querySelectorAll('[data-tc-photo]');
			galBtns.forEach(function(b){
				b.addEventListener('click', function(){
					if (photoMain) photoMain.src = b.getAttribute('data-tc-photo');
					galBtns.forEach(function(x){ x.classList.toggle('is-active', x === b); });
				});
			});
		})();
		</script>
		<?php endif; ?>
	</section>
	<?php endif; ?>

	<div class="vxq-subnav vxo-subnav"><div class="vxq-wrap">
		<nav aria-label="Mục trên trang"><?php foreach ( $nav as $anchor => $label ) : ?><a href="#<?php echo esc_attr( $anchor ); ?>"><?php echo esc_html( $label ); ?></a><?php endforeach; ?></nav>
		<?php if ( ! $own ) : ?>
		<div class="vxq-sn-price"><div><small><?php echo $offers ? 'Giá sau ưu đãi' : 'Giá niêm yết'; ?></small><b data-vxo-sync="<?php echo $offers ? 'net' : 'price'; ?>" data-xe="<?php echo (int) $id; ?>"><?php echo $min > 0 ? esc_html( Fmt::money( $min ) ) : 'Liên hệ'; ?></b></div>
			<button type="button" class="vxq-btn vxq-btn-main vxo-btn-baogia" data-vxo-lead="bao-gia" data-xe="<?php echo (int) $id; ?>">Báo giá</button></div>
		<?php endif; ?>
	</div></div>

	<?php if ( ! $own && $phi ) : ?>
	<section class="vxq-sec alt"><div class="vxq-wrap">
		<div class="vxq-head"><?php echo $kicker( 'Dự toán chi phí' ); // phpcs:ignore ?><h2 class="vxq-h2">Tính giá lăn bánh và khoản góp hàng tháng</h2><p class="vxq-lead">Số liệu cập nhật theo phiên bản, màu, tuỳ chọn và ưu đãi bạn đã chọn ở trên.</p></div>
		<?php echo Blocks::calc( array( 'xe' => (string) $id, 'layout' => 'duo', 'id' => 'vxo-dutoan' ) ); // phpcs:ignore ?>
	</div></section>
	<?php endif; ?>

	<div class="vxq-cols"><div class="vxq-wrap vxq-cols-in">
		<div class="vxq-main-col">
			<?php if ( $has_body ) : ?>
			<section id="vxo-gioithieu" class="vxq-sec">
				<div class="vxq-head"><?php echo $kicker( 'Tổng quan' ); // phpcs:ignore ?><h2 class="vxq-h2">Tổng quan <?php echo esc_html( $title ); ?></h2></div>
				<div class="vxq-prose vxo-content entry-content"><?php the_content(); ?></div>
			</section>
			<?php endif; ?>

			<?php foreach ( $sections as $k => $s ) : $lab = $k === 'thongso' ? 'Thông số' : $s['label']; ?>
			<section id="vxo-<?php echo esc_attr( $k ); ?>" class="vxq-sec">
				<div class="vxq-head"><?php echo $kicker( $k === 'thongso' ? 'Thông số kỹ thuật' : $s['label'] ); // phpcs:ignore ?><h2 class="vxq-h2"><?php echo esc_html( $lab . ' ' . $title ); ?></h2></div>
				<div class="vxq-prose vxo-content<?php echo $k === 'thongso' ? ' vxo-specs' : ''; ?>"><?php echo Fmt::kses( do_shortcode( wpautop( $s['html'] ) ) ); // phpcs:ignore ?></div>
			</section>
			<?php endforeach; ?>

			<?php if ( $gallery ) : $n = count( $gallery ); ?>
			<section id="vxo-anh" class="vxq-sec">
				<div class="vxq-head"><?php echo $kicker( 'Thư viện ảnh' ); // phpcs:ignore ?><h2 class="vxq-h2">Hình ảnh <?php echo esc_html( $title ); ?></h2></div>
				<div class="vxq-pics" data-vxo-gallery>
					<?php foreach ( $gallery as $i => $g ) : ?>
					<a href="<?php echo esc_url( $g['full'] ); ?>"<?php echo $i > 4 ? ' hidden' : ''; ?> aria-label="Xem ảnh <?php echo (int) $i + 1; ?>"><img src="<?php echo esc_url( $i === 0 ? $g['full'] : $g['thumb'] ); ?>" alt="<?php echo esc_attr( $g['alt'] ?: $title . ' ' . ( $i + 1 ) ); ?>" loading="lazy" decoding="async"></a>
					<?php endforeach; ?>
				</div>
				<?php if ( $n > 5 ) : ?><p class="vxq-more-pics"><a href="#vxo-anh" class="vxq-btn vxq-btn-line" data-vxo-gal-open="5">Xem thêm <?php echo (int) ( $n - 5 ); ?> ảnh</a></p><?php endif; ?>
			</section>
			<?php endif; ?>
		</div>

		<aside class="vxq-aside" aria-label="Phòng kinh doanh">
			<div class="vxq-ct">
				<div class="vxq-ct-top"><?php echo $kicker( 'Phòng kinh doanh' ); // phpcs:ignore ?><?php if ( $c['ten'] ) : ?><b class="vxq-ct-dl"><?php echo esc_html( $c['ten'] ); ?></b><?php endif; ?></div>
				<?php if ( $c['ten_sale'] || $c['anh_sale'] ) : ?>
				<div class="vxq-ct-sale">
					<?php if ( $c['anh_sale'] ) : ?><img src="<?php echo esc_url( $c['anh_sale'] ); ?>" alt="<?php echo esc_attr( $c['ten_sale'] ); ?>" width="56" height="56" loading="lazy"><?php endif; ?>
					<div><b><?php echo esc_html( $c['ten_sale'] ?: 'Tư vấn bán hàng' ); ?></b><small>Tư vấn bán hàng</small></div>
				</div>
				<?php endif; ?>
				<div class="vxq-ct-btns">
					<?php if ( $c['tel'] ) : ?><a class="vxq-btn vxq-btn-main vxo-btn-goi" href="tel:<?php echo esc_attr( $c['tel'] ); ?>"><?php echo Fmt::icon( 'phone', 18 ); // phpcs:ignore ?><?php echo esc_html( $c['sdt'] ); ?></a><?php endif; ?>
					<?php if ( $c['zalo'] ) : ?><a class="vxq-btn vxq-btn-line vxo-btn-zalo" href="<?php echo esc_url( $c['zalo'] ); ?>" target="_blank" rel="noopener"><?php echo Fmt::icon( 'chat', 18 ); // phpcs:ignore ?>Chat Zalo</a><?php endif; ?>
				</div>
				<?php if ( $c['dia_chi'] ) : ?><p class="vxq-ct-addr"><?php echo Fmt::icon( 'pin', 16 ); // phpcs:ignore ?><span><?php echo esc_html( $c['dia_chi'] ); ?></span></p><?php endif; ?>
				<div class="vxq-ct-f"><?php echo Blocks::lead_inline( $id, array( 'title' => $phi ? 'Nhận báo giá lăn bánh' : 'Nhận báo giá', 'button' => 'Gửi yêu cầu', 'note' => 'no', 'fields' => 'no' ) ); // phpcs:ignore ?></div>
			</div>
		</aside>
	</div></div>

	<section id="bao-gia-xe" class="vxq-sec alt"><div class="vxq-wrap">
		<div class="vxq-quote">
			<div class="vxq-q-side">
				<?php echo $kicker( 'Báo giá trong 15 phút', true ); // phpcs:ignore ?>
				<h2><?php echo esc_html( ( $phi ? 'Nhận báo giá lăn bánh ' : 'Nhận báo giá ' ) . $title ); ?></h2>
				<p>Tư vấn viên gửi bảng giá<?php echo $phi ? ' lăn bánh theo nơi đăng ký,' : ','; ?> ưu đãi đang áp dụng và dự toán trả góp qua Zalo.</p>
				<div class="vxq-q-car"><?php if ( $img ) : ?><img src="<?php echo esc_url( $img ); ?>" alt="" loading="lazy"><?php endif; ?><div><b><?php echo esc_html( $title ); ?></b><small><span data-vxo-sync="ver" data-xe="<?php echo (int) $id; ?>"><?php echo esc_html( $v0['name'] ); ?></span> · <span data-vxo-sync="<?php echo $offers ? 'net' : 'price'; ?>" data-xe="<?php echo (int) $id; ?>"><?php echo $min > 0 ? esc_html( Fmt::money( $min ) ) : 'Liên hệ'; ?></span></small></div></div>
				<div class="vxq-q-info">
					<?php if ( $c['tel'] ) : ?><a href="tel:<?php echo esc_attr( $c['tel'] ); ?>"><i><?php echo Fmt::icon( 'phone', 18 ); // phpcs:ignore ?></i><span><b><?php echo esc_html( $c['sdt'] ); ?></b><small>Hotline kinh doanh</small></span></a><?php endif; ?>
					<?php if ( $c['zalo'] ) : ?><a href="<?php echo esc_url( $c['zalo'] ); ?>" target="_blank" rel="noopener"><i><?php echo Fmt::icon( 'chat', 18 ); // phpcs:ignore ?></i><span><b>Chat Zalo</b><small>Gửi ảnh, hồ sơ, hỏi giá nhanh</small></span></a><?php endif; ?>
					<?php if ( $c['dia_chi'] ) : ?><div><i><?php echo Fmt::icon( 'pin', 18 ); // phpcs:ignore ?></i><span><b><?php echo esc_html( $c['dia_chi'] ); ?></b><small><?php echo esc_html( $c['ten'] ?: 'Showroom' ); ?></small></span></div><?php endif; ?>
				</div>
			</div>
			<div class="vxq-q-form"><?php echo Blocks::lead_inline( $id, array( 'title' => 'Thông tin nhận báo giá', 'types' => 'bao-gia,tra-gop,lai-thu', 'button' => 'Gửi yêu cầu', 'layout' => 'row' ) ); // phpcs:ignore ?></div>
		</div>
	</div></section>

	<?php
	if ( Settings::get( 'related' ) === '1' ) :
		$others = array();
		$terms  = wp_get_post_terms( $id, 'dong-xe', array( 'fields' => 'ids' ) );
		if ( ! is_wp_error( $terms ) && $terms ) {
			$others = get_posts( array( 'post_type' => 'xe', 'post_status' => 'publish', 'posts_per_page' => 4, 'post__not_in' => array( $id ), 'fields' => 'ids', 'orderby' => array( 'menu_order' => 'ASC', 'date' => 'DESC' ), 'tax_query' => array( array( 'taxonomy' => 'dong-xe', 'terms' => $terms ) ), 'no_found_rows' => true ) ); // phpcs:ignore
		}
		if ( count( $others ) < 4 ) $others = array_merge( $others, array_slice( array_values( array_diff( Car::ids(), array( $id ), $others ) ), 0, 4 - count( $others ) ) );
		if ( $others ) :
			?>
	<section class="vxq-sec"><div class="vxq-wrap">
		<div class="vxq-head"><?php echo $kicker( 'Có thể bạn quan tâm' ); // phpcs:ignore ?><h2 class="vxq-h2">Các mẫu xe khác</h2></div>
		<div class="vxq-others">
			<?php foreach ( $others as $oid ) : $p = Car::min_price( $oid ); ?>
			<a class="vxq-oc" href="<?php echo esc_url( get_permalink( $oid ) ); ?>">
				<span class="im"><?php echo get_the_post_thumbnail( $oid, 'medium_large', array( 'loading' => 'lazy', 'alt' => esc_attr( get_the_title( $oid ) ) ) ); ?></span>
				<span class="b"><b class="t"><?php echo esc_html( get_the_title( $oid ) ); ?></b><?php if ( $p > 0 ) : ?><span class="p"><span>Giá từ</span><b><?php echo esc_html( Fmt::money( $p ) ); ?></b></span><?php endif; ?></span>
			</a>
			<?php endforeach; ?>
		</div>
	</div></section>
			<?php
		endif;
	endif;
	?>

	<?php if ( Settings::get( 'mbar' ) === '1' && ! $own ) : $q = $phi && $min > 0 ? \VinhXD\Oto\Calc\Calc::quick( $id ) : null; ?>
	<div class="vxo-mbar" data-vxo-mbar>
		<div class="vxo-mbar__price"><small><?php echo $q ? 'Lăn bánh dự kiến' : esc_html( $title ); ?></small><b data-vxo-sync="<?php echo $q ? 'rb' : 'price'; ?>" data-xe="<?php echo (int) $id; ?>"><?php echo $q ? esc_html( Fmt::money( $q['rb'] ) ) : ( $min > 0 ? esc_html( Fmt::short( $min, true ) ) : 'Liên hệ' ); ?></b></div>
		<?php echo Blocks::buttons( $id, 'goi,baogia', 'vxo-mbar__btns' ); // phpcs:ignore ?>
	</div>
	<?php endif; ?>
</main>
	<?php
endwhile;
get_footer();
