<?php
namespace TotalSEO\Modules\Snippets;

defined( 'ABSPATH' ) || exit;

/**
 * Code snippets (PHP, HTML, JavaScript, CSS) that can be switched on and off.
 *
 * Safety: PHP is syntax-checked before it can be activated; it runs inside a try/catch; a snippet that
 * causes an error or a fatal error is switched off automatically; define( 'TSEO_SNIPPETS_OFF', true )
 * in wp-config.php stops every snippet at once. Only people who may edit unfiltered HTML can manage them.
 */
final class Snippets {

	public const OPTION = 'total_seo_snippets';
	public const TYPES  = array( 'php', 'html', 'js', 'css' );
	public const LOCS   = array(
		'php'  => array( 'everywhere', 'frontend', 'admin', 'head', 'footer', 'shortcode' ),
		'html' => array( 'head', 'body', 'footer', 'shortcode' ),
		'js'   => array( 'head', 'body', 'footer' ),
		'css'  => array( 'head' ),
	);
	public const SCOPES = array( 'all', 'front', 'single', 'out', 'in' );

	private static ?int $current = null;
	private static bool $guard   = false;

	/** @return array<int,array<string,mixed>> */
	public static function all(): array {
		$o = get_option( self::OPTION, array() );
		return is_array( $o ) ? $o : array();
	}

	public static function save_all( array $list ): void {
		update_option( self::OPTION, $list, true );
	}

	public function register(): void {
		if ( defined( 'TSEO_SNIPPETS_OFF' ) && TSEO_SNIPPETS_OFF ) {
			return;
		}
		$active = array_filter( self::all(), static fn( $s ) => is_array( $s ) && ! empty( $s['active'] ) );
		if ( ! $active ) {
			return;
		}
		uasort( $active, static fn( $a, $b ) => (int) ( $a['order'] ?? 10 ) <=> (int) ( $b['order'] ?? 10 ) );
		$run = array();
		$out = array( 'head' => array(), 'body' => array(), 'footer' => array() );
		foreach ( $active as $s ) {
			$loc = (string) ( $s['loc'] ?? '' );
			if ( 'shortcode' === $loc ) {
				continue;
			}
			if ( 'php' === $s['type'] && in_array( $loc, array( 'everywhere', 'frontend', 'admin' ), true ) ) {
				$run[] = $s;
			} elseif ( isset( $out[ $loc ] ) ) {
				$out[ $loc ][] = $s;
			}
		}
		add_shortcode( 'tseo_snippet', array( $this, 'shortcode' ) );
		if ( $run ) {
			add_action( 'plugins_loaded', function () use ( $run ) {
				foreach ( $run as $s ) {
					if ( 'frontend' === $s['loc'] && is_admin() ) {
						continue;
					}
					if ( 'admin' === $s['loc'] && ! is_admin() ) {
						continue;
					}
					self::exec( $s );
				}
			}, 99 );
		}
		if ( is_admin() ) {
			return;
		}
		foreach ( array( 'head' => 'wp_head', 'body' => 'wp_body_open', 'footer' => 'wp_footer' ) as $loc => $hook ) {
			if ( $out[ $loc ] ) {
				add_action( $hook, function () use ( $out, $loc ) {
					foreach ( $out[ $loc ] as $s ) {
						if ( self::scope_ok( (string) ( $s['scope'] ?? 'all' ) ) ) {
							echo self::render( $s ); // phpcs:ignore WordPress.Security.EscapeOutput -- code written by an administrator.
						}
					}
				}, 'footer' === $loc ? 99 : 20 );
			}
		}
	}

	public static function scope_ok( string $scope ): bool {
		switch ( $scope ) {
			case 'front':
				return is_front_page();
			case 'single':
				return is_singular();
			case 'out':
				return ! is_user_logged_in();
			case 'in':
				return is_user_logged_in();
		}
		return true;
	}

	/** Output of a snippet: the tags for JS and CSS, the text for HTML, what the code prints for PHP. */
	private static function render( array $s ): string {
		$code = (string) $s['code'];
		switch ( $s['type'] ) {
			case 'js':
				return "<script>\n" . $code . "\n</script>\n";
			case 'css':
				return "<style>\n" . $code . "\n</style>\n";
			case 'php':
				return (string) self::exec( $s, true );
		}
		return $code . "\n";
	}

	public function shortcode( $atts ): string {
		$id = isset( $atts['id'] ) ? (int) $atts['id'] : 0;
		$s  = self::all()[ $id ] ?? null;
		if ( ! is_array( $s ) || empty( $s['active'] ) || 'shortcode' !== ( $s['loc'] ?? '' ) ) {
			return '';
		}
		return 'php' === $s['type'] ? (string) self::exec( $s, true ) : (string) $s['code'];
	}

	/** Strips the PHP tags people paste from files. */
	public static function clean_php( string $code ): string {
		$code = trim( $code );
		$code = (string) preg_replace( '/^<\?(?:php)?\s*/i', '', $code );
		return trim( (string) preg_replace( '/\?>\s*$/', '', $code ) );
	}

	/** @return string Empty when the code parses, otherwise the error message. */
	public static function lint( string $code ): string {
		try {
			token_get_all( '<?php ' . $code, TOKEN_PARSE );
		} catch ( \ParseError $e ) {
			/* translators: 1: error message, 2: line number */
			return sprintf( __( '%1$s (line %2$d)', 'total-seo' ), $e->getMessage(), $e->getLine() );
		}
		return '';
	}

	/** @return string|null Printed output when $capture is set. */
	private static function exec( array $s, bool $capture = false ) {
		$id   = (int) $s['id'];
		$code = self::clean_php( (string) $s['code'] );
		if ( '' === $code ) {
			return '';
		}
		if ( ! self::$guard ) {
			self::$guard = true;
			register_shutdown_function( array( __CLASS__, 'on_shutdown' ) );
		}
		$level = ob_get_level();
		ob_start();
		self::$current = $id;
		try {
			( static function () use ( $code ) {
				return eval( $code ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- the point of this module, restricted to administrators.
			} )();
		} catch ( \Throwable $e ) {
			while ( ob_get_level() > $level ) {
				ob_end_clean();
			}
			self::$current = null;
			self::fail( $id, $e->getMessage() . ' (line ' . $e->getLine() . ')' );
			return '';
		}
		self::$current = null;
		$out = '';
		while ( ob_get_level() > $level ) {
			$out = ob_get_clean() . $out;
		}
		if ( $capture ) {
			return $out;
		}
		echo $out; // phpcs:ignore WordPress.Security.EscapeOutput
		return null;
	}

	/** A fatal error while a snippet was running: switch that snippet off so the next request works. */
	public static function on_shutdown(): void {
		if ( null === self::$current ) {
			return;
		}
		$e = error_get_last();
		if ( $e && in_array( $e['type'], array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR ), true ) ) {
			self::fail( self::$current, $e['message'] . ' (line ' . $e['line'] . ')' );
		}
	}

	public static function fail( int $id, string $message ): void {
		$list = self::all();
		if ( isset( $list[ $id ] ) ) {
			$list[ $id ]['active'] = 0;
			$list[ $id ]['err']    = mb_substr( $message, 0, 400 );
			self::save_all( $list );
		}
	}
}
