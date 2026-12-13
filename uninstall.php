<?php
/**
 * Runs on deletion of the complete bundle: each part cleans up after itself (the core last, it holds the setting).
 *
 * @package TotalSEO
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

foreach ( glob( __DIR__ . '/uninstall/*.php' ) as $tseo_part ) {
	include $tseo_part;
}
