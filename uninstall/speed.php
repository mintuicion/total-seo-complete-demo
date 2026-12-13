<?php
/**
 * Runs on deletion of the Total SEO Speed add-on. Data is only removed if the user opted in (setting of the core).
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

// phpcs:enable

foreach ( array( 'tseo_assets_seen', 'tseo_ucss', 'tseo_unused_media', 'tseo_pkg_speed_ver' ) as $tseo_option ) {
	delete_option( $tseo_option );
}
foreach ( array( 'tseo_ucss_regen', 'tseo_cleaner_cron' ) as $tseo_hook ) {
	wp_clear_scheduled_hook( $tseo_hook );
}

foreach ( array( 'total-seo-min', 'total-seo-fonts', 'total-seo-ucss', 'total-seo' ) as $tseo_dir ) {
	$tseo_path = trailingslashit( WP_CONTENT_DIR ) . 'cache/' . $tseo_dir;
	if ( is_dir( $tseo_path ) ) {
		$tseo_files = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $tseo_path, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
		foreach ( $tseo_files as $tseo_file ) {
			$tseo_file->isDir() ? rmdir( $tseo_file->getPathname() ) : wp_delete_file( $tseo_file->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		rmdir( $tseo_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}
}
