<?php
namespace TotalSEO;

defined( 'ABSPATH' ) || exit;

/**
 * Demo builds only. Two limits:
 *  - the code of the modules listed in TRIMMED is not shipped (the build deletes it), and they are hidden everywhere;
 *  - everything that is left works for 14 days after the first run, then every module is switched off.
 * The same file ships in every demo package; the first one loaded wins.
 */
final class Demo {

	public const DAYS    = 14;
	public const URL     = 'https://mintuicion.com';
	public const OPT     = 'tseo_demo_start';

	/** Modules and tabs left out, added by each demo package that loads (the build passes them from the main file). */
	private static array $trimmed = array();
	private static array $no_tabs = array();
	private static bool $on       = false;

	public static function init( array $modules = array(), array $tabs = array() ): void {
		self::$trimmed = array_merge( self::$trimmed, $modules );
		self::$no_tabs = array_merge( self::$no_tabs, $tabs );
		if ( self::$on ) {
			return;
		}
		self::$on = true;
		add_filter( 'tseo_modules', array( self::class, 'modules' ), 999 );
		add_filter( 'tseo_module_names', array( self::class, 'names' ), 999 );
		add_filter( 'tseo_tabs', array( self::class, 'tabs' ), 999 );
		add_action( 'admin_notices', array( self::class, 'notice' ) );
		// Code that was cut out is replaced by an empty class, so a stray call returns nothing instead of a fatal error.
		spl_autoload_register( array( self::class, 'stub' ) );
	}

	public static function modules( array $m ): array {
		if ( self::expired() ) {
			return array(); // Nothing boots: the site behaves as if the plugin were off.
		}
		return array_diff_key( $m, array_flip( self::$trimmed ) );
	}

	public static function names( array $n ): array {
		return array_diff_key( $n, array_flip( self::$trimmed ) );
	}

	public static function tabs( array $t ): array {
		return array_diff_key( $t, array_flip( array_merge( self::$trimmed, self::$no_tabs ) ) );
	}

	public static function stub( string $class ): void {
		if ( 0 !== strncmp( $class, 'TotalSEO\\', 9 ) || false === strpos( $class, '\\', 9 ) || preg_match( '/[^A-Za-z0-9_\\\\]/', $class ) ) {
			return;
		}
		$pos = strrpos( $class, '\\' );
		eval( 'namespace ' . substr( $class, 0, $pos ) . '; final class ' . substr( $class, $pos + 1 ) . ' { public function __construct() {} public function __call( $n, $a ) { return null; } public static function __callStatic( $n, $a ) { return null; } }' ); // phpcs:ignore Squiz.PHP.Eval
	}

	/** Seconds since the demo first ran on this site (the clock starts once). */
	public static function elapsed(): int {
		$t = (int) get_option( self::OPT, 0 );
		if ( $t <= 0 ) {
			$t = time();
			add_option( self::OPT, $t, '', true );
		}
		return max( 0, time() - $t );
	}

	public static function expired(): bool {
		return self::elapsed() >= self::DAYS * DAY_IN_SECONDS;
	}

	public static function notice(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$link = '<a href="' . esc_url( self::URL ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Get the full version', 'total-seo' ) . '</a>';
		if ( self::expired() ) {
			echo '<div class="notice notice-error"><p><strong>' . esc_html__( 'Demo expired: Total SEO is switched off on this site.', 'total-seo' ) . '</strong> ' . $link . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput
			return;
		}
		$left = max( 1, (int) ceil( ( self::DAYS * DAY_IN_SECONDS - self::elapsed() ) / DAY_IN_SECONDS ) );
		echo '<div class="notice notice-warning"><p>' . esc_html( sprintf( _n( 'Total SEO demo: %d day left.', 'Total SEO demo: %d days left.', $left, 'total-seo' ), $left ) ) . ' ' . $link . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput
	}
}
