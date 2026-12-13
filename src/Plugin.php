<?php
namespace TotalSEO;

defined( 'ABSPATH' ) || exit;

/**
 * Boots only the modules that are switched on.
 */
final class Plugin {

	private const MODULES = array(
		'meta'      => Modules\Meta\Meta::class,
		'metabox'   => Modules\Metabox\Metabox::class,
		'sitemap'   => Modules\Sitemap\Sitemap::class,
		'robots'    => Modules\Robots\Robots::class,
		'redirects' => Modules\Redirects\Redirects::class,
		'llms'      => Modules\Llms\Llms::class,
		'schema'    => Modules\Schema\Schema::class,
		'woo'       => Modules\Woo\Woo::class,
		'images'    => Modules\Images\Images::class,
		'indexnow'  => Modules\IndexNow\IndexNow::class,
		'ai'        => Modules\AI\AI::class,
		'autopilot' => Modules\Autopilot\Autopilot::class,
		'google'    => Modules\Google\Google::class,
		'links'     => Modules\Links\Links::class,
		'breadcrumbs' => Modules\Breadcrumbs\Breadcrumbs::class,
		'hreflang'  => Modules\Hreflang\Hreflang::class,
		'audit'     => Modules\Audit\Audit::class,
		'contenttools' => Modules\ContentTools\ContentTools::class,
	);

	/** Modules that do nothing for a visitor: loaded only in the dashboard (and, for the second list, in cron or WP-CLI). */
	private const DASHBOARD_ONLY = array( 'audit', 'links' );
	private const BACKGROUND     = array( 'google', 'autopilot' );

	/** Modules of the core plus those the installed add-ons register (filter tseo_modules). */
	public static function modules(): array {
		return (array) apply_filters( 'tseo_modules', self::MODULES );
	}

	public static function dashboard_only(): array {
		return (array) apply_filters( 'tseo_dashboard_only', self::DASHBOARD_ONLY );
	}

	public static function background(): array {
		return (array) apply_filters( 'tseo_background', self::BACKGROUND );
	}

	/** True when the module is installed (its package is present), whether or not it is switched on. */
	public static function has( string $module ): bool {
		static $set = null;
		if ( null === $set ) {
			$set = self::modules() + array( 'importer' => true ); // The importer has no boot class: it only adds a tab.
		}
		return isset( $set[ $module ] );
	}

	public function boot(): void {
		add_action( 'init', array( $this, 'load_textdomain' ), 1 );

		$dashboard_only = self::dashboard_only();
		$background     = self::background();
		foreach ( self::modules() as $key => $class ) {
			if ( 'metabox' === $key && ! is_admin() ) {
				continue;
			}
			if ( ! is_admin() ) {
				if ( in_array( $key, $dashboard_only, true ) ) {
					continue;
				}
				if ( in_array( $key, $background, true ) && ! wp_doing_cron() && ! defined( 'WP_CLI' ) && ! self::is_rest_request() ) {
					continue;
				}
			}
			if ( Settings::module_enabled( $key ) ) {
				( new $class() )->register();
			}
		}

		if ( is_admin() ) {
			global $pagenow;
			$page = isset( $_GET['page'] ) && is_string( $_GET['page'] ) ? $_GET['page'] : ''; // phpcs:ignore WordPress.Security.NonceVerification,WordPress.Security.ValidatedSanitizedInput
			if ( 'total-seo' === $page || in_array( $pagenow, array( 'admin-post.php', 'admin-ajax.php' ), true ) ) {
				// The settings screens, their save handlers and their AJAX jobs are only needed here.
				( new Admin\Admin() )->register();
			} else {
				// Everywhere else in the dashboard the plugin costs one menu entry.
				add_action( 'admin_menu', array( $this, 'menu_stub' ) );
				if ( get_option( 'total_seo_needs_flush' ) ) {
					add_action( 'init', static function (): void {
						delete_option( 'total_seo_needs_flush' );
						flush_rewrite_rules( false );
					}, 99 );
				}
			}
			Installer::maybe_upgrade();
		}
	}

	/** Block-editor saves arrive as REST requests, which do not load the dashboard. */
	private static function is_rest_request(): bool {
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security
		return false !== strpos( $uri, '/wp-json/' ) || isset( $_GET['rest_route'] ); // phpcs:ignore WordPress.Security.NonceVerification
	}

	public function menu_stub(): void {
		add_menu_page( 'Total SEO', 'Total SEO', 'manage_options', 'total-seo', '__return_null', 'dashicons-chart-area', 80 );
	}

	public function load_textdomain(): void {
		self::load_domain( TSEO_FILE );
	}

	/** Loads the translations that ship in the folder of the given plugin file (the core and every add-on call this). */
	public static function load_domain( string $plugin_file ): void {
		$map = static function ( string $locale, string $domain ) use ( $plugin_file ): string {
			if ( 'total-seo' !== $domain ) {
				return $locale;
			}
			// Regional variants (es_MX, fr_CA, de_AT, pt_BR…) fall back to the bundled language.
			$langs = array( 'es' => 'es_ES', 'fr' => 'fr_FR', 'de' => 'de_DE', 'it' => 'it_IT', 'pt' => 'pt_PT' );
			$lang  = strtolower( substr( $locale, 0, 2 ) );
			if ( isset( $langs[ $lang ] ) && ! is_readable( dirname( $plugin_file ) . '/languages/total-seo-' . $locale . '.mo' ) ) {
				return $langs[ $lang ];
			}
			return $locale;
		};
		add_filter( 'plugin_locale', $map, 10, 2 );
		load_plugin_textdomain( 'total-seo', false, dirname( plugin_basename( $plugin_file ) ) . '/languages' );
		remove_filter( 'plugin_locale', $map, 10 );
	}
}
