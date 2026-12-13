<?php
/**
 * Runs on deletion of the Total SEO Tools add-on. Data is only removed if the user opted in (setting of the core).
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
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}tseo_mail" );
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}tseo_entries" );
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $wpdb->esc_like( 'tseo_2fa' ) . '%' ) );
// phpcs:enable

foreach ( array( 'tseo_snippets', 'total_seo_snippets', 'tseo_login_locks', 'tseo_integrity', 'tseo_integrity_work', 'tseo_fw_log', 'tseo_forms', 'tseo_malware', 'tseo_malware_ok', 'tseo_errors', 'tseo_pkg_tools_ver' ) as $tseo_option ) {
	delete_option( $tseo_option );
}
foreach ( array(  ) as $tseo_hook ) {
	wp_clear_scheduled_hook( $tseo_hook );
}
