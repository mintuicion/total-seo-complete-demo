<?php
/**
 * Runs on plugin deletion. Data is only removed if the user opted in.
 * The add-ons clean up their own tables and options in their own uninstall files.
 *
 * @package TotalSEO
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$settings = get_option( 'total_seo_settings', array() );

if ( empty( $settings['delete_on_uninstall'] ) ) {
	return;
}

global $wpdb;

// phpcs:disable WordPress.DB.DirectDatabaseQuery
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}tseo_redirects" );
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}tseo_404" );
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $wpdb->esc_like( '_tseo_' ) . '%' ) );
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->termmeta} WHERE meta_key LIKE %s", $wpdb->esc_like( '_tseo_' ) . '%' ) );
// phpcs:enable

foreach ( array( 'total_seo_settings', 'total_seo_db_version', 'total_seo_sitemap_ver', 'total_seo_redirect_count', 'total_seo_regex_rules', 'total_seo_needs_flush', 'total_seo_redirect_map', 'tseo_links_state', 'tseo_links_broken', 'tseo_audit', 'tseo_audit_state', 'tseo_rank_history', 'tseo_ap_log', 'tseo_ap_next', 'tseo_ap_fails' ) as $tseo_option ) {
	delete_option( $tseo_option );
}
wp_clear_scheduled_hook( 'tseo_rank_snapshot' );
wp_clear_scheduled_hook( 'tseo_ap_blog' );
