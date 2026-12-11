<?php
/**
 * Chạy khi XOÁ plugin trong wp-admin (không chạy khi chỉ tắt).
 * Chỉ xoá dữ liệu nếu admin đã bật "Xoá dữ liệu khi gỡ" ở Cài đặt - mặc định giữ lại.
 */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) exit;

foreach ( array( 'vinhxd_ga4_sync_views_event', 'vinhxd_ga4_refresh_google_ranges', 'vinhxd_ga4_refresh_google_ranges_once', 'vinhxd_ga4_log_cleanup', 'vinhxd_ga4_digest_tick', 'vinhxd_ai_cleanup' ) as $hook ) {
	wp_clear_scheduled_hook( $hook );
}

if ( get_option( 'vinhxd_ga4_delete_data_on_uninstall', '0' ) !== '1' ) return;

global $wpdb;

$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'xd_conv_log' );
$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'xd_event_daily' );
$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'vinhxd_ai_visits' );
$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'vinhxd_ai_crawls' );
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'vinhxd\\_ga4\\_%' OR option_name LIKE 'vinhxd\\_ads\\_%' OR option_name LIKE 'vinhxd\\_gsc\\_%' OR option_name LIKE 'vinhxd\\_ai\\_%' OR option_name LIKE '\\_transient\\_vinhxd\\_%' OR option_name LIKE '\\_transient\\_timeout\\_vinhxd\\_%' OR option_name LIKE '\\_transient\\_ga\\_v\\_%' OR option_name LIKE '\\_transient\\_timeout\\_ga\\_v\\_%'" );
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE meta_key = %s", '_vinhxd_ga4_views' ) );

$dir = trailingslashit( wp_upload_dir( null, false )['basedir'] ) . 'ip-logs/';
if ( is_dir( $dir ) ) {
	foreach ( (array) glob( $dir . '{,.}*', GLOB_BRACE ) as $f ) {
		if ( is_file( $f ) ) @unlink( $f );
	}
	@rmdir( $dir );
}
