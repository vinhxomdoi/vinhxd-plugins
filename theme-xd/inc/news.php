<?php
/**
 * Theme XD - Trang tin tức (blog / chuyên mục / thẻ / tìm kiếm)
 * Thanh lọc chuyên mục, ô tìm kiếm, khối kêu gọi liên hệ, màu thương hiệu.
 *
 * @package ThemeXD
 */

if ( ! defined( 'ABSPATH' ) ) exit;

add_action( 'after_setup_theme', function () {
	register_nav_menus( [ 'news-tabs' => __( 'Bộ lọc trang tin tức', 'theme-xd' ) ] );
} );

/**
 * Trang tin tức có cột phải không (mặc định: không, dùng hết chiều ngang).
 */
function txd_archive_has_sidebar() {
	return get_option( 'txd_archive_sidebar', 0 ) && txd_has_sidebar();
}

/**
 * Màu nhấn trang tin tức: ô cài đặt → màu Primary của Elementor → '' (CSS tự dùng màu chính của theme).
 */
function txd_news_color() {
	$color = sanitize_hex_color( get_option( 'txd_news_color', '' ) );
	if ( $color ) return $color;

	$kit = did_action( 'elementor/loaded' ) ? absint( get_option( 'elementor_active_kit' ) ) : 0;
	if ( $kit ) {
		$settings = get_post_meta( $kit, '_elementor_page_settings', true );
		foreach ( (array) ( $settings['system_colors'] ?? [] ) as $c ) {
			if ( 'primary' === ( $c['_id'] ?? '' ) ) {
				// Bỏ kênh trong suốt nếu có (#RRGGBBAA)
				return (string) sanitize_hex_color( substr( (string) ( $c['color'] ?? '' ), 0, 7 ) );
			}
		}
	}
	return '';
}

/**
 * Chữ trắng hay chữ đen đọc rõ hơn trên nền $hex (công thức tương phản WCAG).
 */
function txd_text_on( $hex ) {
	$hex = ltrim( $hex, '#' );
	if ( 3 === strlen( $hex ) ) $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
	$l = 0;
	foreach ( [ 0.2126, 0.7152, 0.0722 ] as $i => $w ) {
		$c  = hexdec( substr( $hex, $i * 2, 2 ) ) / 255;
		$l += $w * ( $c <= 0.03928 ? $c / 12.92 : pow( ( $c + 0.055 ) / 1.055, 2.4 ) );
	}
	return 1.05 / ( $l + 0.05 ) >= 4 ? '#ffffff' : '#111111';
}

add_action( 'wp_enqueue_scripts', function () {
	if ( ! ( is_archive() || is_home() || is_search() ) ) return;
	$color = txd_news_color();
	if ( $color ) {
		wp_add_inline_style( 'theme-xd-style', '.txd-archive-layout{--txd-brand:' . $color . ';--txd-on-brand:' . txd_text_on( $color ) . '}' );
	}
}, 11 );

/**
 * URL trang danh sách tất cả bài viết ('' nếu web không có).
 */
function txd_blog_url() {
	$id = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_for_posts' ) : 0;
	if ( $id ) return (string) get_permalink( $id );
	return 'posts' === get_option( 'show_on_front' ) ? home_url( '/' ) : '';
}

/**
 * Các mục của bộ lọc: [ [ label, url, active ], ... ].
 * - Đã gán menu vào vị trí "Bộ lọc trang tin tức" → dùng menu đó.
 * - Chưa gán → tự lấy chuyên mục có bài. Đang ở chuyên mục con thì lấy các chuyên mục cùng cha.
 * Ít hơn 2 lựa chọn thì không hiện.
 */
function txd_news_tabs() {
	if ( is_author() || is_date() || is_tax() || is_post_type_archive() ) return [];

	$items     = [];
	$locations = get_nav_menu_locations();
	$current   = is_category() ? get_queried_object() : null;

	if ( ! empty( $locations['news-tabs'] ) ) {
		$menu = wp_get_nav_menu_items( $locations['news-tabs'] );
		foreach ( (array) $menu as $m ) {
			if ( ! is_object( $m ) || (int) $m->menu_item_parent ) continue;
			$active  = ( $current && 'category' === $m->object && (int) $m->object_id === $current->term_id )
				|| ( is_home() && untrailingslashit( $m->url ) === untrailingslashit( txd_blog_url() ) );
			$items[] = [ $m->title, $m->url, $active ];
		}
		return count( $items ) > 1 ? $items : [];
	}

	$args   = [ 'taxonomy' => 'category', 'hide_empty' => true, 'orderby' => 'count', 'order' => 'DESC', 'number' => 8 ];
	$parent = 0;
	if ( $current ) {
		$parent = get_term_children( $current->term_id, 'category' ) ? $current->term_id : (int) $current->parent;
	}
	$terms = get_terms( $args + [ 'parent' => $parent ] );

	// Mọi bài nằm trong 1 chuyên mục cha → lọc theo các chuyên mục con của nó
	if ( ! $parent && is_array( $terms ) && 1 === count( $terms ) ) {
		$children = get_terms( $args + [ 'parent' => $terms[0]->term_id ] );
		if ( is_array( $children ) && $children ) $terms = $children;
	}
	if ( ! is_array( $terms ) || count( $terms ) < 2 ) return [];

	$all = txd_blog_url();
	if ( $all ) $items[] = [ __( 'Tất cả', 'theme-xd' ), $all, is_home() ];
	foreach ( $terms as $t ) {
		$items[] = [ $t->name, get_category_link( $t ), $current && $current->term_id === $t->term_id ];
	}
	return $items;
}

/**
 * Hàng công cụ: bộ lọc bên trái, ô tìm kiếm bên phải.
 */
function txd_news_toolbar( $tabs ) {
	?>
	<div class="txd-news-bar">
		<?php if ( $tabs ) : ?>
		<nav class="txd-news-tabs" aria-label="<?php esc_attr_e( 'Lọc bài viết', 'theme-xd' ); ?>">
			<?php foreach ( $tabs as [ $label, $url, $active ] ) : ?>
			<a href="<?php echo esc_url( $url ); ?>"<?php echo $active ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a>
			<?php endforeach; ?>
		</nav>
		<?php endif; ?>
		<form class="txd-news-search" role="search" method="get" action="<?php echo esc_url( home_url( '/' ) ); ?>">
			<label class="screen-reader-text" for="txd-news-s"><?php esc_html_e( 'Tìm bài viết', 'theme-xd' ); ?></label>
			<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/></svg>
			<input type="search" id="txd-news-s" name="s" value="<?php echo esc_attr( get_search_query( false ) ); ?>" placeholder="<?php esc_attr_e( 'Tìm bài viết', 'theme-xd' ); ?>">
			<?php if ( ! is_search() || 'post' === get_query_var( 'post_type' ) ) : ?><input type="hidden" name="post_type" value="post"><?php endif; ?>
		</form>
	</div>
	<?php
}

/**
 * Ô kêu gọi liên hệ trong lưới bài. Chỉ hiện khi đã bật và có nút hoặc số điện thoại.
 */
function txd_news_cta_ready() {
	return get_option( 'txd_news_cta', 0 ) && ( get_option( 'txd_news_cta_url', '' ) || get_option( 'txd_news_cta_phone', '' ) );
}

function txd_news_cta( $wide = false ) {
	$title = get_option( 'txd_news_cta_title', '' ) ?: __( 'Bạn cần tư vấn thêm?', 'theme-xd' );
	$desc  = get_option( 'txd_news_cta_desc', '' );
	$btn   = get_option( 'txd_news_cta_btn', '' ) ?: __( 'Liên hệ', 'theme-xd' );
	$url   = get_option( 'txd_news_cta_url', '' );
	$phone = get_option( 'txd_news_cta_phone', '' );
	?>
	<aside class="txd-news-cta<?php echo $wide ? ' txd-news-cta--wide' : ''; ?>">
		<div>
			<p class="txd-news-cta__title"><?php echo esc_html( $title ); ?></p>
			<?php if ( $desc ) : ?><p class="txd-news-cta__desc"><?php echo esc_html( $desc ); ?></p><?php endif; ?>
		</div>
		<div class="txd-news-cta__btns">
			<?php if ( $url ) : ?><a class="is-main" href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $btn ); ?></a><?php endif; ?>
			<?php if ( $phone ) : ?><a href="<?php echo esc_url( 'tel:' . preg_replace( '/[^\d+]/', '', $phone ) ); ?>"><?php
				/* translators: %s: phone number */
				echo esc_html( sprintf( __( 'Gọi %s', 'theme-xd' ), $phone ) );
			?></a><?php endif; ?>
		</div>
	</aside>
	<?php
}

/* ============================================================
   CÀI ĐẶT (Theme XD → Cài đặt chung → Trang tin tức)
============================================================ */
function txd_news_fields() {
	return [
		'txd_archive_sidebar' => [ 'toggle', __( 'Hiện cột phải (sidebar)', 'theme-xd' ), __( 'Tắt: bài viết dùng hết chiều ngang, lưới 3 cột', 'theme-xd' ) ],
		'txd_news_color'      => [ 'color', __( 'Màu nhấn', 'theme-xd' ), __( 'Nền bài nổi bật, nút lọc. Để trống: tự lấy màu Primary của Elementor', 'theme-xd' ) ],
		'txd_news_cta'        => [ 'toggle', __( 'Hiện ô kêu gọi liên hệ trong lưới bài', 'theme-xd' ), __( 'Cần nhập link nút hoặc số điện thoại bên dưới', 'theme-xd' ) ],
		'txd_news_cta_title'  => [ 'text', __( 'Tiêu đề ô liên hệ', 'theme-xd' ), 'Nhận bảng giá lăn bánh' ],
		'txd_news_cta_desc'   => [ 'text', __( 'Mô tả', 'theme-xd' ), 'Tư vấn viên gọi lại, gửi báo giá chi tiết và ưu đãi mới nhất.' ],
		'txd_news_cta_btn'    => [ 'text', __( 'Chữ trên nút', 'theme-xd' ), 'Nhận báo giá' ],
		'txd_news_cta_url'    => [ 'url', __( 'Link nút', 'theme-xd' ), 'https://… hoặc /lien-he/ hoặc #popup' ],
		'txd_news_cta_phone'  => [ 'text', __( 'Số điện thoại', 'theme-xd' ), '0905.618.168' ],
	];
}

function txd_news_sanitizer( $type ) {
	return [ 'toggle' => 'absint', 'color' => 'sanitize_hex_color', 'url' => 'esc_url_raw' ][ $type ] ?? 'sanitize_text_field';
}

add_action( 'admin_init', function () {
	foreach ( txd_news_fields() as $key => $f ) {
		register_setting( 'txd_general_group', $key, [ 'sanitize_callback' => txd_news_sanitizer( $f[0] ) ] );
	}
} );

/** Gọi trong txd_settings_page() sau khi đã kiểm tra nonce và quyền. */
function txd_news_save() {
	foreach ( txd_news_fields() as $key => $f ) {
		// phpcs:ignore WordPress.Security.NonceVerification
		$raw = trim( (string) wp_unslash( $_POST[ $key ] ?? '' ) );
		update_option( $key, (string) call_user_func( txd_news_sanitizer( $f[0] ), $raw ) );
	}
}

function txd_news_settings_card() {
	?>
	<div class="txd-card">
		<h2><?php esc_html_e( 'Trang tin tức (Blog, Chuyên mục, Tìm kiếm)', 'theme-xd' ); ?></h2>
		<p class="desc"><?php
			printf(
				/* translators: %s: link to menu screen */
				wp_kses_post( __( 'Bộ lọc tự lấy các chuyên mục có bài. Muốn tự chọn mục, tạo menu và gán vào vị trí “Bộ lọc trang tin tức” ở %s.', 'theme-xd' ) ),
				'<a href="' . esc_url( admin_url( 'nav-menus.php?action=locations' ) ) . '">' . esc_html__( 'Giao diện → Menu', 'theme-xd' ) . '</a>'
			);
		?></p>
		<?php foreach ( txd_news_fields() as $key => [ $type, $label, $hint ] ) : $val = get_option( $key, '' ); ?>
		<div class="txd-toggle-row">
			<div>
				<label for="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label>
				<?php if ( 'toggle' === $type || 'color' === $type ) : ?><span class="hint"><?php echo esc_html( $hint ); ?></span><?php endif; ?>
			</div>
			<?php if ( 'toggle' === $type ) : ?>
			<label class="txd-toggle">
				<input type="checkbox" id="<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( $key ); ?>" value="1" <?php checked( 1, (int) $val ); ?>>
				<span class="txd-toggle-slider"></span>
			</label>
			<?php else : ?>
			<input type="text" id="<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $val ); ?>" placeholder="<?php echo esc_attr( 'color' === $type ? '#002C5F' : $hint ); ?>" style="width:min(420px,55%);">
			<?php endif; ?>
		</div>
		<?php endforeach; ?>
	</div>
	<?php
}
