<?php
namespace TotalSEO;

defined( 'ABSPATH' ) || exit;

/**
 * Base class of the add-on packages (Speed, Cookies, Shop, Tools).
 *
 * An add-on plugs into the Total SEO core only through filters, so it can be loaded before or after
 * the core and costs nothing when the core is missing. Everything here is registered at file load
 * (cheap: a few add_filter calls); the core reads the filters when it boots.
 *
 * This file is identical in every add-on package.
 */
abstract class Addon {

	/** Module key => class. */
	public const MODULES = array();
	/** Modules that only matter in the dashboard / only in cron, REST and CLI (see Plugin). */
	public const DASHBOARD_ONLY = array();
	public const BACKGROUND     = array();
	/** Settings keys that hold lists (saved whole, not merged by index). */
	public const LIST_KEYS = array();
	/** Keys of the tabs returned by tabs() (known without translating anything: this runs at file load). */
	public const TAB_KEYS = array();
	/** Lowest core version this add-on works with. */
	public const NEEDS_CORE = '0.18.0';
	/** Package name shown in notices. */
	public const NAME = '';
	/** Version of the tables this add-on creates; bump it to run install() again on update. */
	public const DB = '1';

	/** Switch-on defaults of the settings this add-on owns (including its 'modules' entries). */
	abstract protected function defaults(): array;

	/** Module key => label shown in the General tab. */
	protected function module_names(): array {
		return array();
	}

	/** Tab => label of the dedicated screens this add-on adds, with the modules that show each. */
	protected function tabs(): array {
		return array();
	}

	/** Generic (Panel) tabs: tab => array( label, modules ). */
	protected function panel_tabs(): array {
		return array();
	}

	/** Generic (Panel) sections: tab => sections. */
	protected function panel_schema(): array {
		return array();
	}

	/** Draws one of this add-on's own tabs. */
	public function render_tab( string $tab ): void {}

	/** Saves one of this add-on's own tabs; returns the settings. */
	public function save_tab( string $tab, array $s, array $in ): array {
		return $s;
	}

	/** Admin-only hooks (save handlers, AJAX, assets). Called when the Total SEO screens load. */
	public function admin(): void {}

	/** Tables or other things to create. */
	public static function install(): void {}

	/** Plugin activation: create what the add-on needs. */
	public static function activate(): void {
		static::install();
	}

	/** Plugin deactivation: clear its scheduled events. */
	public static function deactivate(): void {}

	/** Message code => array( type, text ) for the notices at the top of the screen. */
	protected function notices(): array {
		return array();
	}

	/** Background job: return an array for the runner, or null when the job is not this add-on's. */
	protected function job( string $job, int $cursor, int $done, string $source ): ?array {
		return null;
	}

	/** Tab keys (own tabs) this add-on's save handler covers. */
	protected function save_tabs(): array {
		return array();
	}

	public static function init( string $file = '' ): void {
		static $done = array();
		if ( isset( $done[ static::class ] ) ) {
			return;
		}
		$done[ static::class ] = true;
		$me = new static();

		add_filter( 'tseo_modules', static fn( array $m ): array => $m + static::MODULES );
		add_filter( 'tseo_dashboard_only', static fn( array $l ): array => array_merge( $l, static::DASHBOARD_ONLY ) );
		add_filter( 'tseo_background', static fn( array $l ): array => array_merge( $l, static::BACKGROUND ) );
		add_filter( 'tseo_list_keys', static fn( array $l ): array => array_merge( $l, static::LIST_KEYS ) );
		add_filter( 'tseo_defaults', array( $me, 'merge_defaults' ) );
		add_filter( 'tseo_module_names', array( $me, 'merge_names' ) );
		add_filter( 'tseo_tabs', array( $me, 'merge_tabs' ) );
		add_filter( 'tseo_panel_tabs', array( $me, 'merge_panel_tabs' ) );
		add_filter( 'tseo_panel_schema', array( $me, 'merge_panel_schema' ) );
		add_filter( 'tseo_notices', array( $me, 'merge_notices' ) );
		add_filter( 'tseo_run_job', array( $me, 'run_job' ), 10, 5 );
		add_action( 'tseo_admin_register', array( $me, 'admin' ) );
		foreach ( $me->save_tabs() as $tab ) {
			add_filter( 'tseo_save_tab_' . $tab, static fn( array $s, array $in ): array => $me->save_tab( $tab, $s, $in ), 10, 2 );
		}
		foreach ( static::TAB_KEYS as $tab ) {
			add_action( 'tseo_render_tab_' . $tab, static function () use ( $me, $tab ): void {
				$me->render_tab( $tab );
			} );
		}
		add_action( 'plugins_loaded', array( $me, 'check_core' ), 1 );
		if ( '' !== $file ) {
			add_action(
				'init',
				static function () use ( $file ): void {
					// Inside the complete bundle the core already loaded this folder.
					if ( class_exists( Plugin::class, false ) && ( ! defined( 'TSEO_FILE' ) || dirname( TSEO_FILE ) !== dirname( $file ) ) ) {
						Plugin::load_domain( $file );
					}
				},
				1
			);
		}
		add_action( 'admin_init', array( static::class, 'maybe_install' ) );
	}

	public function merge_defaults( array $d ): array {
		return array_replace_recursive( $d, $this->defaults() );
	}

	public function merge_names( array $n ): array {
		return $n + $this->module_names();
	}

	public function merge_tabs( array $tabs ): array {
		foreach ( $this->tabs() as $tab => $t ) {
			if ( self::any_on( $t[1] ) ) {
				$tabs[ $tab ] = $t[0];
			}
		}
		return $tabs;
	}

	public function merge_panel_tabs( array $tabs ): array {
		return $tabs + $this->panel_tabs();
	}

	public function merge_panel_schema( array $schema ): array {
		return $schema + $this->panel_schema();
	}

	public function merge_notices( array $n ): array {
		return $n + $this->notices();
	}

	/** @param mixed $out */
	public function run_job( $out, string $job, int $cursor, int $done, string $source ) {
		return null !== $out ? $out : $this->job( $job, $cursor, $done, $source );
	}

	private static function any_on( array $modules ): bool {
		foreach ( $modules as $m ) {
			if ( Settings::module_enabled( $m ) ) {
				return true;
			}
		}
		return false;
	}

	/** Tells the administrator when the core is missing or too old. */
	public function check_core(): void {
		if ( defined( 'TSEO_VERSION' ) && version_compare( TSEO_VERSION, static::NEEDS_CORE, '>=' ) ) {
			return;
		}
		add_action(
			'admin_notices',
			static function (): void {
				if ( ! current_user_can( 'activate_plugins' ) ) {
					return;
				}
				/* translators: 1: add-on name, 2: core version */
				echo '<div class="notice notice-warning"><p>' . esc_html( sprintf( __( '%1$s needs the Total SEO plugin (version %2$s or later) to be installed and active. Until then it does nothing.', 'total-seo' ), static::NAME, static::NEEDS_CORE ) ) . '</p></div>';
			}
		);
	}

	/** Creates the tables again when the add-on is updated (the core does the same for its own). */
	public static function maybe_install(): void {
		if ( ! defined( 'TSEO_VERSION' ) ) {
			return;
		}
		$key = 'tseo_pkg_' . strtolower( substr( strrchr( static::class, '\\' ), 1 ) ) . '_ver';
		if ( get_option( $key ) !== static::DB ) {
			static::install();
			update_option( $key, static::DB, true );
		}
	}
}
