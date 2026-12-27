<?php
/**
 * Plugin Name: XD Extra
 * Plugin URI: https://vinhxd.com/plugin
 * Description: Bộ công cụ bổ sung cho website được thiết kế bởi Vĩnh XD.
 * Version: 3.5.0
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * Author: Vĩnh XD
 * Author URI: https://vinhxd.com
 * Update URI: false
 */

if ( ! defined( 'ABSPATH' ) ) exit;

define( 'XD_VERSION',    '3.5.0' );
define( 'XD_PLUGIN_FILE', __FILE__ );
define( 'XD_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'XD_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'XD_ASSETS_URL', XD_PLUGIN_URL . 'assets/' );
define( 'XD_ASSETS_DIR', XD_PLUGIN_DIR . 'assets/' );
define( 'XD_TEMPLATES',  XD_PLUGIN_DIR . 'templates/' );
define( 'XD_INCLUDES',   XD_PLUGIN_DIR . 'includes/' );

/**
 * Tương thích WordPress 7.2+: bật lại legacy parser cho wp_kses() để tránh lỗi
 * JetEngine WYSIWYG (và các plugin cũ không wp_unslash trước khi gọi wp_kses_post)
 * làm hỏng thẻ <img> / thuộc tính HTML (&quot;, mất https:) khi lưu bài.
 */
add_filter( 'wp_kses_force_legacy_parser', '__return_true', 99 );


foreach ( [
	'helpers',          // Hàm dùng chung: thông tin, link Zalo/điện thoại, icon SVG, nạp CSS theo shortcode
	'frontend',         // CSS/JS chung, favicon, biến màu & font, nút lên đầu trang, Coming Soon
	'contact-buttons',  // Nút liên hệ nổi: kiểu hiển thị, hiệu ứng, thanh đáy mobile
	'shortcodes',       // [xd_news] [xd_uu_dai] [xd_lien_he] [vinhxd]
	'templates',        // Template Single/Archive bài viết, Page XD
	'images',           // Kích thước ảnh, nén & đổi WebP
	'inject',           // Chèn mã nhúng (GTM, Pixel...)
	'security',         // XD Hide: ẩn plugin, ẩn menu admin, CSS admin
] as $xd_module ) {
	require_once XD_INCLUDES . $xd_module . '.php';
}

// Module "CSS tùy chỉnh" (CSS toàn site + CSS từng trang), bật/tắt ở XD Extra → Cài đặt.
if ( get_option( 'xd_pcss_enabled', '1' ) === '1' ) {
	require_once XD_INCLUDES . 'post-css.php';
}

if ( is_admin() ) {
	require_once XD_PLUGIN_DIR . 'admin/settings.php';
	require_once XD_PLUGIN_DIR . 'admin/design.php';
	require_once XD_PLUGIN_DIR . 'admin/contact-buttons.php';
}

/**
 * Dọn dữ liệu cũ khi nâng cấp (chạy 1 lần mỗi phiên bản).
 */
add_action( 'admin_init', function () {
	$installed = get_option( 'xd_extra_version' );
	if ( $installed === XD_VERSION ) return;

	// Cài mới trên Theme XD: nhường mẫu Tin tức / Bài viết cho theme (web đang chạy giữ nguyên lựa chọn cũ).
	if ( ! $installed && xd_is_theme_xd() ) {
		add_option( 'xd_tpl_single_post', '0' );
		add_option( 'xd_tpl_archive_post', '0' );
	}

	// 3.2.0: bỏ bộ cập nhật từ vinhxd.com và log chặn login không còn dùng.
	delete_transient( 'xd_update_xd-extra' );
	delete_option( 'xd_login_block_log' );

	update_option( 'xd_extra_version', XD_VERSION, false );
} );

register_deactivation_hook( __FILE__, function () {
	delete_transient( 'xd_update_xd-extra' );
} );
