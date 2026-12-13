<?php
/**
 * Runs on deletion of the Total SEO Cookies add-on. Data is only removed if the user opted in (setting of the core).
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
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}tseo_consent" );
// phpcs:enable

foreach ( array( 'tseo_cookies', 'tseo_consent_scan', 'tseo_legal', 'tseo_pkg_cookies_ver' ) as $tseo_option ) {
	delete_option( $tseo_option );
}
foreach ( array(  ) as $tseo_hook ) {
	wp_clear_scheduled_hook( $tseo_hook );
}
