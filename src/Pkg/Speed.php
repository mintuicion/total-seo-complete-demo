<?php
namespace TotalSEO\Pkg;

use TotalSEO\Addon;
use TotalSEO\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Total SEO Speed: page cache, speed optimizations, script manager, WebP/AVIF converter, media tools, CDN purge and database cleaner.
 *
 * Plugs into the Total SEO core through filters (see TotalSEO\Addon).
 */
final class Speed extends Addon {

	public const NAME = 'Total SEO Speed';

	public const MODULES = array(
		'cache' => \TotalSEO\Modules\Cache\Cache::class,
		'speed' => \TotalSEO\Modules\Speed\Speed::class,
		'scripts' => \TotalSEO\Modules\Scripts\Scripts::class,
		'converter' => \TotalSEO\Modules\Converter\Converter::class,
		'mediatools' => \TotalSEO\Modules\MediaTools\MediaTools::class,
		'purge' => \TotalSEO\Modules\Purge\Purge::class,
		'cleaner' => \TotalSEO\Modules\Cleaner\Cleaner::class,
	);
	public const DASHBOARD_ONLY = array();
	public const BACKGROUND     = array( 'cleaner' );
	public const TAB_KEYS       = array( 'speed', 'scripts', 'cleaner', 'converter' );
	public const LIST_KEYS      = array( 'cleaner_tasks' );

	protected function defaults(): array {
		return array(
			'modules' => array(
				'cleaner'   => 1,
				'converter' => 0,
				'scripts'   => 0,
				'cache'     => 0,
				'speed'     => 0,
				'mediatools' => 0,
				'purge'     => 0,
			),
			'cache_ttl'          => 10,
			'cache_mobile'       => 0,
			'cache_preload'      => 1,
			'cache_ignore_params' => 'utm_*, fbclid, gclid, msclkid, mc_cid, mc_eid',
			'cache_exclude'      => '',
			'cache_exclude_cookies' => '',
			'speed_lazy'         => 1,
			'speed_lazy_skip'    => 2,
			'speed_defer'        => 0,
			'speed_defer_exclude' => '',
			'speed_delay'        => 0,
			'speed_delay_keywords' => '',
			'speed_minify_html'  => 0,
			'speed_preconnect'   => '',
			'speed_dns'          => '',
			'speed_fonts'        => '',
			'speed_head'         => 1,
			'speed_emoji'        => 1,
			'speed_embeds'       => 0,
			'speed_migrate'      => 0,
			'speed_dashicons'    => 1,
			'speed_ver'          => 0,
			'speed_heartbeat'    => 'default',
			'speed_cdn'          => '',
			'speed_min_css'      => 0,
			'speed_min_exclude'  => '',
			'speed_css_async'    => 0,
			'speed_css_async_exclude' => '',
			'speed_critical_css' => '',
			'speed_js_min'       => 0,
			'speed_js_combine'   => 0,
			'speed_js_exclude'   => '',
			'speed_auto_css'     => 0,
			'speed_ucss_safelist' => '',
			'speed_prefetch'     => 0,
			'speed_fonts_local'  => 0,
			'speed_facade'       => 0,
			'scripts_mode'       => 'test',
			'scripts_rules'      => '',
			'md_svg'              => 0,
			'md_svg_who'          => 'admin',
			'md_replace'          => 1,
			// Monitoring.
			'pg_hosts'            => 1,
			'pg_cf'               => 0,
			'pg_cf_zone'          => '',
			'pg_cf_token'         => '',
			// Marketing.
			'edge_headers'        => 0,
			'edge_ttl'            => 300,
			'pg_varnish'          => '',
			// Customer tax ID (DNI / NIE / CIF).
			'converter_format'    => 'webp',
			'converter_quality_webp' => 82,
			'converter_quality_avif' => 55,
			'converter_max_width' => 0,
			'converter_auto'      => 1,
			'cleaner_rev_keep'    => 3,
			'cleaner_rev_months'  => 6,
			'cleaner_schedule'    => 'off',
			'cleaner_tasks'       => array( 'transients' ),
		);
	}

	protected function module_names(): array {
		return array(
			'cleaner'   => __( 'Database cleaner', 'total-seo' ),
			'converter' => __( 'WebP / AVIF image converter (local, no external service)', 'total-seo' ),
			'mediatools' => __( 'Media tools: SVG upload, regenerate thumbnails, unused images, replace file', 'total-seo' ),
			'purge'     => __( 'CDN: purge Cloudflare and host caches together with the page cache', 'total-seo' ),
			'cache'     => __( 'Page cache (static HTML for visitors)', 'total-seo' ),
			'speed'     => __( 'Speed optimizations (lazy-load, defer/delay JS, minify, clean-up, CDN)', 'total-seo' ),
			'scripts'   => __( 'Script and style manager (turn off what a page does not need)', 'total-seo' ),
		);
	}

	/** @return array<string,array{0:string,1:string[]}> */
	protected function tabs(): array {
		return array(
			'speed' => array( __( 'Speed', 'total-seo' ), array( 'cache', 'speed' ) ),
			'scripts' => array( __( 'Scripts', 'total-seo' ), array( 'scripts' ) ),
			'cleaner' => array( __( 'Database', 'total-seo' ), array( 'cleaner' ) ),
			'converter' => array( 'WebP / AVIF', array( 'converter' ) ),
		);
	}

	protected function panel_tabs(): array {
		return array(
			'media' => array( __( 'Media', 'total-seo' ), array( 'mediatools' ) ),
			'purge' => array( 'CDN', array( 'purge' ) ),
		);
	}

	protected function panel_schema(): array {
		$yes = static fn( string $k, string $l, string $h = '' ): array => array( 'key' => $k, 'type' => 'check', 'label' => $l, 'help' => $h );
		return array(
			'media'        => array(
				array(
					'title'  => __( 'Uploads', 'total-seo' ),
					'fields' => array(
						$yes( 'md_svg', __( 'Allow SVG uploads (cleaned of scripts on upload)', 'total-seo' ) ),
						array( 'key' => 'md_svg_who', 'type' => 'select', 'label' => __( 'Who can upload SVG', 'total-seo' ), 'options' => array( 'admin' => __( 'Administrators', 'total-seo' ), 'editor' => __( 'Administrators and editors', 'total-seo' ) ) ),
						$yes( 'md_replace', __( 'Add "Replace file" to the media library (keeps the same address)', 'total-seo' ) ),
					),
				),
			),
			'purge'        => array(
				array(
					'title'  => __( 'When the cache is purged', 'total-seo' ),
					'desc'   => __( 'These actions follow the purges of the Speed tab (page cache), so turn that cache on first.', 'total-seo' ),
					'fields' => array(
						$yes( 'pg_hosts', __( 'Also clear WP Rocket, LiteSpeed, SiteGround, Breeze, Nginx Helper and WP Engine caches if present', 'total-seo' ) ),
						$yes( 'pg_cf', __( 'Also purge Cloudflare', 'total-seo' ) ),
						array( 'key' => 'pg_varnish', 'type' => 'url', 'label' => __( 'Varnish address (optional)', 'total-seo' ), 'help' => __( 'Where your Varnish server listens for PURGE requests, for example http://127.0.0.1:6081. Each purged address (and the whole cache on a full purge) is sent to it. Empty = off.', 'total-seo' ) ),
						$yes( 'edge_headers', __( 'Send cache headers for Varnish, Cloudflare and other edge caches', 'total-seo' ), __( 'Public pages get s-maxage so the edge keeps them; the cart, checkout, account, logged-in visitors and pages with a WooCommerce cart get private, no-store headers. In Cloudflare also create a Cache Rule to cache HTML ("Eligible for cache"), because Cloudflare does not cache HTML by default.', 'total-seo' ) ),
						array( 'key' => 'edge_ttl', 'type' => 'number', 'min' => 60, 'max' => 86400, 'label' => __( 'Edge cache time in seconds', 'total-seo' ) ),
						array( 'key' => 'pg_cf_zone', 'type' => 'text', 'label' => __( 'Cloudflare zone ID', 'total-seo' ) ),
						array( 'key' => 'pg_cf_token', 'type' => 'password', 'label' => __( 'Cloudflare API token', 'total-seo' ), 'help' => __( 'Needs only the "Cache Purge" permission for this zone. Leave empty to keep the saved token.', 'total-seo' ) ),
					),
				),
			),
		);
	}

	protected function save_tabs(): array {
		return array( 'speed', 'scripts', 'converter' );
	}

	public function save_tab( string $tab, array $s, array $in ): array {
		$str = static fn( string $k ): string => isset( $in[ $k ] ) && is_string( $in[ $k ] ) ? sanitize_text_field( $in[ $k ] ) : '';
		$on  = static fn( string $k ): int => empty( $in[ $k ] ) ? 0 : 1;

		switch ( $tab ) {
			case 'speed':
				$checks = array( 'cache_mobile', 'cache_preload', 'speed_lazy', 'speed_defer', 'speed_delay', 'speed_minify_html', 'speed_head', 'speed_emoji', 'speed_embeds', 'speed_migrate', 'speed_dashicons', 'speed_ver', 'speed_min_css', 'speed_css_async', 'speed_js_min', 'speed_js_combine', 'speed_auto_css', 'speed_prefetch', 'speed_fonts_local', 'speed_facade' );
				foreach ( $checks as $k ) {
					$s[ $k ] = $on( $k );
				}
				$s['cache_ttl']       = max( 1, min( 720, (int) ( $in['cache_ttl'] ?? 10 ) ) );
				$s['speed_lazy_skip'] = max( 0, min( 10, (int) ( $in['speed_lazy_skip'] ?? 2 ) ) );
				$s['speed_heartbeat'] = in_array( $str( 'speed_heartbeat' ), array( 'default', '60', 'off' ), true ) ? $str( 'speed_heartbeat' ) : 'default';
				$s['cache_ignore_params']  = $str( 'cache_ignore_params' );
				$s['speed_defer_exclude']  = $str( 'speed_defer_exclude' );
				$s['speed_css_async_exclude'] = $str( 'speed_css_async_exclude' );
				$s['speed_critical_css']   = isset( $in['speed_critical_css'] ) && is_string( $in['speed_critical_css'] ) ? trim( wp_strip_all_tags( $in['speed_critical_css'] ) ) : '';
				$s['speed_min_exclude']    = isset( $in['speed_min_exclude'] ) && is_string( $in['speed_min_exclude'] ) ? sanitize_textarea_field( $in['speed_min_exclude'] ) : '';
				$s['speed_cdn']            = isset( $in['speed_cdn'] ) && is_string( $in['speed_cdn'] ) ? esc_url_raw( trim( $in['speed_cdn'] ) ) : '';
				foreach ( array( 'speed_js_exclude', 'speed_ucss_safelist', 'cache_exclude', 'cache_exclude_cookies', 'speed_delay_keywords', 'speed_preconnect', 'speed_dns', 'speed_fonts' ) as $k ) {
					$s[ $k ] = isset( $in[ $k ] ) && is_string( $in[ $k ] ) ? sanitize_textarea_field( $in[ $k ] ) : '';
				}
				if ( empty( $s['speed_auto_css'] ) ) {
					\TotalSEO\Modules\Speed\UsedCss::purge();
				}
				if ( empty( $s['speed_fonts_local'] ) ) {
					\TotalSEO\Modules\Speed\Extras::purge_fonts();
				}
				do_action( 'tseo_purge_cache' ); // Settings changed: old pages are stale.
				break;

			case 'scripts':
				$s['scripts_mode']  = 'live' === $str( 'scripts_mode' ) ? 'live' : 'test';
				$s['scripts_rules'] = isset( $in['scripts_rules'] ) && is_string( $in['scripts_rules'] ) ? sanitize_textarea_field( $in['scripts_rules'] ) : '';
				break;

			case 'converter':
				$s['converter_format']       = in_array( $str( 'converter_format' ), array( 'webp', 'avif', 'both' ), true ) ? $str( 'converter_format' ) : 'webp';
				$s['converter_quality_webp'] = max( 1, min( 100, (int) ( $in['converter_quality_webp'] ?? 82 ) ) );
				$s['converter_quality_avif'] = max( 1, min( 100, (int) ( $in['converter_quality_avif'] ?? 55 ) ) );
				$s['converter_auto']         = $on( 'converter_auto' );
				$s['converter_max_width']    = max( 0, min( 10000, (int) ( $in['converter_max_width'] ?? 0 ) ) );
				break;

		}
		return $s;
	}

	public function __construct() {
		add_action( 'tseo_purge_cache', array( $this, 'purge' ) );
		add_action( 'tseo_settings_saved', array( $this, 'saved' ) );
	}

	/** The page cache is emptied whenever something that changes the pages is saved (other packages ask through this action). */
	public function purge(): void {
		if ( class_exists( \TotalSEO\Modules\Cache\Cache::class ) ) {
			\TotalSEO\Modules\Cache\Cache::purge_all();
		}
	}

	public function saved( string $tab ): void {
		if ( 'general' === $tab ) {
			\TotalSEO\Modules\Cleaner\Cleaner::reschedule(); // The schedule follows the module switch.
		}
	}

	public function admin(): void {
		( new \TotalSEO\Admin\CleanerPage() )->register();
		\TotalSEO\Modules\MediaTools\MediaTools::admin_hooks();
		\TotalSEO\Modules\Purge\Purge::admin_hooks();
		add_action( 'tseo_panel_after_media', array( \TotalSEO\Modules\MediaTools\MediaTools::class, 'admin' ) );
		add_action( 'tseo_panel_after_purge', array( \TotalSEO\Modules\Purge\Purge::class, 'admin' ) );
	}

	public function render_tab( string $tab ): void {
		switch ( $tab ) {
			case 'speed':
				( new \TotalSEO\Admin\SpeedPage() )->render();
				break;
			case 'scripts':
				( new \TotalSEO\Admin\ScriptsPage() )->render();
				break;
			case 'converter':
				( new \TotalSEO\Admin\ConverterPage() )->render();
				break;
			case 'cleaner':
				( new \TotalSEO\Admin\CleanerPage() )->render();
				break;
		}
	}

	protected function job( string $job, int $cursor, int $done, string $source ): ?array {
		$out = null;
		switch ( $job ) {
			case 'convert':
				$r = \TotalSEO\Modules\Converter\Converter::bulk( $cursor );
				$done += $r['done'];
				/* translators: %d: number of files */
				$out = array( 'finished' => $r['last'] <= 0, 'cursor' => $r['last'], 'done' => $done, 'message' => sprintf( _n( '%d file created.', '%d files created.', $done, 'total-seo' ), $done ) );
				break;
			case 'regen':
			case 'unused':
				$r   = 'regen' === $job ? \TotalSEO\Modules\MediaTools\MediaTools::regen_step( $cursor ) : \TotalSEO\Modules\MediaTools\MediaTools::unused_step( $cursor );
				$out = array( 'finished' => $r['finished'], 'cursor' => $r['cursor'], 'done' => 0, 'message' => $r['message'] );
				break;
			case 'ucss':
				$samples = array_values( array_map( null, array_keys( \TotalSEO\Modules\Speed\UsedCss::samples() ), \TotalSEO\Modules\Speed\UsedCss::samples() ) );
				$msg     = '';
				if ( isset( $samples[ $cursor ] ) ) {
					$r = \TotalSEO\Modules\Speed\UsedCss::build( $samples[ $cursor ][0], $samples[ $cursor ][1] );
					$done += $r[0] ? 1 : 0;
					$msg   = $r[0] ? '' : $r[1];
				}
				$next = $cursor + 1;
				/* translators: %d: number of templates */
				$out  = array( 'finished' => $next >= count( $samples ), 'cursor' => $next, 'done' => $done, 'message' => trim( sprintf( _n( '%d template processed.', '%d templates processed.', $done, 'total-seo' ), $done ) . ' ' . $msg ) );
				break;
		}
		return $out;
	}

	public static function deactivate(): void {
		wp_clear_scheduled_hook( \TotalSEO\Modules\Cleaner\Cleaner::CRON );
	}
}
