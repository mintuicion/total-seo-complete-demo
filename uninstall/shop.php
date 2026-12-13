<?php
/**
 * Runs on deletion of the Total SEO Shop add-on. Data is only removed if the user opted in (setting of the core).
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
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}tseo_carts" );
// phpcs:enable

foreach ( array( 'tseo_ac_db', 'tseo_feed_built', 'tseo_inv_next', 'tseo_pkg_shop_ver' ) as $tseo_option ) {
	delete_option( $tseo_option );
}
foreach ( array( 'tseo_ac_cron', 'tseo_feed_cron' ) as $tseo_hook ) {
	wp_clear_scheduled_hook( $tseo_hook );
}

foreach ( array( 'total-seo-feed' ) as $tseo_dir ) {
	$tseo_path = trailingslashit( WP_CONTENT_DIR ) . 'cache/' . $tseo_dir;
	if ( is_dir( $tseo_path ) ) {
		$tseo_files = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $tseo_path, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
		foreach ( $tseo_files as $tseo_file ) {
			$tseo_file->isDir() ? rmdir( $tseo_file->getPathname() ) : wp_delete_file( $tseo_file->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		rmdir( $tseo_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}
}
