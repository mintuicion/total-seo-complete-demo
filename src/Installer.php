<?php
namespace TotalSEO;

defined( 'ABSPATH' ) || exit;

final class Installer {

	public static function activate(): void {
		self::create_tables();
		update_option( 'total_seo_db_version', TSEO_DB_VERSION, true );
		self::autoload_settings();
		( new Modules\Sitemap\Sitemap() )->add_rules();
		( new Modules\Llms\Llms() )->add_rules();
		flush_rewrite_rules( false );
	}

	public static function deactivate(): void {
		wp_clear_scheduled_hook( 'tseo_ap_blog' );
		flush_rewrite_rules( false );
	}

	public static function maybe_upgrade(): void {
		if ( get_option( 'total_seo_db_version' ) !== TSEO_DB_VERSION ) {
			self::create_tables();
			self::autoload_settings();
			Modules\Redirects\Redirects::refresh_cache();
			update_option( 'total_seo_db_version', TSEO_DB_VERSION, true );
			update_option( 'total_seo_needs_flush', 1, true ); // New rewrite rules after an update.
		}
	}

	/** Version 5: the settings are read on every page, so they join the options WordPress loads in one query. */
	private static function autoload_settings(): void {
		$v = get_option( Settings::OPTION );
		if ( false === $v ) {
			return;
		}
		if ( function_exists( 'wp_set_option_autoload' ) ) {
			wp_set_option_autoload( Settings::OPTION, true );
		} else {
			delete_option( Settings::OPTION );
			add_option( Settings::OPTION, $v, '', 'yes' );
		}
	}

	public static function create_tables(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		$p       = $wpdb->prefix;

		dbDelta(
			"CREATE TABLE {$p}tseo_redirects (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			source varchar(2048) NOT NULL,
			source_hash char(32) NOT NULL,
			target varchar(2048) NOT NULL,
			type smallint(4) NOT NULL DEFAULT 301,
			is_regex tinyint(1) NOT NULL DEFAULT 0,
			active tinyint(1) NOT NULL DEFAULT 1,
			hits bigint(20) unsigned NOT NULL DEFAULT 0,
			last_hit datetime DEFAULT NULL,
			created datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY source_hash (source_hash),
			KEY is_regex (is_regex,active)
			) $charset;"
		);

		dbDelta(
			"CREATE TABLE {$p}tseo_404 (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			url_hash char(32) NOT NULL,
			url varchar(2048) NOT NULL,
			referrer varchar(2048) DEFAULT NULL,
			hits bigint(20) unsigned NOT NULL DEFAULT 1,
			last_hit datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY url_hash (url_hash),
			KEY last_hit (last_hit)
			) $charset;"
		);
	}
}
