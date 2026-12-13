<?php
namespace TotalSEO\Modules\Speed;

use TotalSEO\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Front-end optimizations, each one opt-in. HTML changes are applied only to
 * visitors who are not logged in, so editors and page builders never see a
 * modified page, and the result is what the page cache stores.
 */
final class Speed {

	private int $img_count = 0;
	private ?string $head_css = null;

	public function register(): void {
		// Heartbeat applies in the admin too.
		add_filter( 'heartbeat_settings', array( $this, 'heartbeat_settings' ) );

		// Used CSS goes stale when the theme or plugins change; rebuild it in the background.
		add_action( UsedCss::CRON, array( UsedCss::class, 'build_all' ) );
		foreach ( array( 'switch_theme', 'activated_plugin', 'deactivated_plugin', 'upgrader_process_complete' ) as $hook ) {
			add_action( $hook, array( UsedCss::class, 'invalidate' ) );
		}

		if ( is_admin() ) {
			return;
		}
		$s = Settings::all();

		if ( ! empty( $s['speed_head'] ) ) {
			foreach ( array( 'rsd_link', 'wlwmanifest_link', 'wp_generator', 'wp_shortlink_wp_head' ) as $fn ) {
				remove_action( 'wp_head', $fn );
			}
			remove_action( 'wp_head', 'feed_links_extra', 3 );
			remove_action( 'template_redirect', 'wp_shortlink_header', 11 );
		}
		if ( ! empty( $s['speed_emoji'] ) ) {
			remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
			remove_action( 'wp_print_styles', 'print_emoji_styles' );
			add_filter( 'emoji_svg_url', '__return_false' );
		}
		if ( ! empty( $s['speed_embeds'] ) ) {
			remove_action( 'wp_head', 'wp_oembed_add_discovery_links' );
			add_action( 'wp_enqueue_scripts', static fn() => wp_deregister_script( 'wp-embed' ), 100 );
		}
		if ( ! empty( $s['speed_migrate'] ) ) {
			add_action(
				'wp_default_scripts',
				static function ( $scripts ) {
					if ( ! is_admin() && isset( $scripts->registered['jquery'] ) ) {
						$scripts->registered['jquery']->deps = array_diff( $scripts->registered['jquery']->deps, array( 'jquery-migrate' ) );
					}
				}
			);
		}
		if ( ! empty( $s['speed_dashicons'] ) ) {
			add_action( 'wp_enqueue_scripts', static function () { if ( ! is_user_logged_in() ) { wp_dequeue_style( 'dashicons' ); } }, 100 );
		}
		if ( 'off' === $s['speed_heartbeat'] ) {
			add_action( 'wp_enqueue_scripts', static fn() => wp_deregister_script( 'heartbeat' ), 100 );
		}
		if ( ! empty( $s['speed_ver'] ) ) {
			add_filter( 'script_loader_src', array( $this, 'strip_ver' ), 15 );
			add_filter( 'style_loader_src', array( $this, 'strip_ver' ), 15 );
		}
		if ( ! empty( $s['speed_min_css'] ) ) {
			add_filter( 'style_loader_src', array( $this, 'minify_css_src' ), 20 );
		}
		if ( ( ! empty( $s['speed_css_async'] ) && '' !== trim( (string) $s['speed_critical_css'] ) ) || ! empty( $s['speed_auto_css'] ) ) {
			add_action( 'wp_head', array( $this, 'critical_css' ), 2 );
			add_filter( 'style_loader_tag', array( $this, 'async_css' ), 20, 2 );
		}
		if ( ! empty( $s['speed_defer'] ) ) {
			add_filter( 'script_loader_tag', array( $this, 'defer' ), 10, 3 );
		}
		if ( trim( (string) $s['speed_preconnect'] . (string) $s['speed_dns'] . (string) $s['speed_fonts'] ) !== '' ) {
			add_action( 'wp_head', array( $this, 'hints' ), 1 );
		}
		if ( ! empty( $s['speed_lazy'] ) || ! empty( $s['speed_minify_html'] ) || ! empty( $s['speed_delay'] ) || '' !== trim( (string) $s['speed_cdn'] )
			|| ! empty( $s['speed_js_min'] ) || ! empty( $s['speed_js_combine'] ) || ! empty( $s['speed_prefetch'] ) || ! empty( $s['speed_fonts_local'] ) || ! empty( $s['speed_facade'] ) ) {
			add_action( 'template_redirect', array( $this, 'start' ), 2 ); // After the cache, so the cache stores the result.
		}
	}

	public function heartbeat_settings( $settings ) {
		$mode = (string) Settings::get( 'speed_heartbeat' );
		if ( '60' === $mode ) {
			$settings['interval'] = 60;
		}
		return $settings;
	}

	public function strip_ver( $src ) {
		return is_string( $src ) && false !== strpos( $src, 'ver=' ) && false === strpos( $src, '.php' ) ? remove_query_arg( 'ver', $src ) : $src;
	}

	private static function lines( string $text ): array {
		return array_values( array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', $text ) ) ) );
	}

	/* ------------------------------------------------------------ CSS */

	public static function min_dir(): string {
		return trailingslashit( WP_CONTENT_DIR ) . 'cache/total-seo-min';
	}

	/** Absolute path of a local file for a URL under wp-content or wp-includes, else null. */
	public static function local_path( string $url ): ?string {
		$url = strtok( $url, '?' );
		if ( 0 === strpos( $url, '//' ) ) {
			$url = ( is_ssl() ? 'https:' : 'http:' ) . $url;
		}
		$maps = array( content_url() => WP_CONTENT_DIR, includes_url() => ABSPATH . WPINC );
		foreach ( $maps as $base => $dir ) {
			if ( 0 === strpos( $url, trailingslashit( $base ) ) ) {
				$rel  = substr( $url, strlen( trailingslashit( $base ) ) );
				$path = wp_normalize_path( trailingslashit( $dir ) . $rel );
				return false === strpos( $rel, '..' ) && is_readable( $path ) ? $path : null;
			}
		}
		return null;
	}

	public function minify_css_src( $src ) {
		if ( ! is_string( $src ) || is_user_logged_in() || ! preg_match( '/\.css(\?|$)/i', $src ) || preg_match( '/\.min\.css/i', $src ) ) {
			return $src;
		}
		foreach ( self::lines( (string) Settings::get( 'speed_min_exclude' ) ) as $x ) {
			if ( false !== stripos( $src, $x ) ) {
				return $src;
			}
		}
		$path = self::local_path( $src );
		if ( ! $path ) {
			return $src;
		}
		$name = md5( $path ) . '-' . filemtime( $path ) . '.css';
		$out  = self::min_dir() . '/' . $name;
		if ( ! file_exists( $out ) ) {
			$css = (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			if ( '' === $css || false !== stripos( $css, '@import' ) ) {
				return $src; // @import chains cannot be moved safely.
			}
			$base = trailingslashit( dirname( strtok( $src, '?' ) ) );
			$min  = self::minify_css( $css, $base );
			if ( ! wp_mkdir_p( self::min_dir() ) || false === file_put_contents( $out, $min ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
				return $src;
			}
		}
		return content_url( 'cache/total-seo-min/' . $name );
	}

	/** Strips comments and whitespace; relative url() paths become absolute because the file moves. */
	public static function minify_css( string $css, string $base = '' ): string {
		$keep = array();
		$hold = static function ( string $v ) use ( &$keep ): string {
			$keep[] = $v;
			return "\x01" . ( count( $keep ) - 1 ) . "\x02";
		};
		$css = (string) preg_replace( '#/\*.*?\*/#s', '', $css );
		$css = (string) preg_replace_callback(
			'/url\(\s*([\'"]?)(.*?)\1\s*\)/i',
			static function ( $m ) use ( $base, $hold ) {
				$u = trim( $m[2] );
				if ( '' !== $base && ! preg_match( '#^(data:|https?:|//|/|\#)#i', $u ) ) {
					$u = $base . $u;
				}
				return $hold( 'url(' . $m[1] . $u . $m[1] . ')' );
			},
			$css
		);
		$css = (string) preg_replace_callback( '/"(?:[^"\\\\]|\\\\.)*"|\'(?:[^\'\\\\]|\\\\.)*\'/s', static fn( $m ) => $hold( $m[0] ), $css );
		$css = (string) preg_replace( '/\s+/', ' ', $css );
		$css = (string) preg_replace( '/\s*([{};,])\s*/', '$1', $css );
		$css = (string) preg_replace( '/:\s+/', ':', $css );
		$css = str_replace( ';}', '}', $css );
		return (string) preg_replace_callback( '/\x01(\d+)\x02/', static fn( $m ) => $keep[ (int) $m[1] ], trim( $css ) );
	}

	/** CSS for the top of the page: the generated used CSS of this template, else the one pasted by the site owner. */
	private function head_css(): string {
		if ( null === $this->head_css ) {
			$css = ! empty( Settings::get( 'speed_auto_css' ) ) ? UsedCss::css_for( UsedCss::key() ) : '';
			if ( '' === $css && ! empty( Settings::get( 'speed_css_async' ) ) ) {
				$css = trim( (string) Settings::get( 'speed_critical_css' ) );
			}
			$this->head_css = $css;
		}
		return $this->head_css;
	}

	public function critical_css(): void {
		if ( is_user_logged_in() || '' === $this->head_css() ) {
			return;
		}
		echo '<style id="tseo-critical">' . str_replace( '</', '<\/', wp_strip_all_tags( $this->head_css() ) ) . "</style>\n";
	}

	/** Load the remaining stylesheets without blocking rendering. */
	public function async_css( $tag, $handle ) {
		if ( is_user_logged_in() || '' === $this->head_css() || ! is_string( $tag ) || false !== stripos( $tag, 'media=\'print\'' ) || false !== stripos( $tag, 'media="print"' ) ) {
			return $tag;
		}
		foreach ( array_map( 'trim', explode( ',', (string) Settings::get( 'speed_css_async_exclude' ) ) ) as $x ) {
			if ( '' !== $x && $x === $handle ) {
				return $tag;
			}
		}
		$async = preg_replace( '/\smedia=([\'"])[^\'"]*\1/i', '', $tag );
		$async = preg_replace( '/<link\b/i', '<link media="print" onload="this.media=\'all\'"', (string) $async, 1 );
		return $async . '<noscript>' . $tag . '</noscript>';
	}

	public function defer( $tag, $handle, $src ) {
		if ( is_user_logged_in() || ! $src || preg_match( '/\s(defer|async)\b|type=["\']module/i', (string) $tag ) ) {
			return $tag;
		}
		$skip = array_merge( array( 'jquery', 'jquery-core', 'jquery-migrate' ), array_map( 'trim', explode( ',', (string) Settings::get( 'speed_defer_exclude' ) ) ) );
		if ( in_array( $handle, $skip, true ) ) {
			return $tag;
		}
		// An inline script that must run right after this file would break if the file is deferred.
		if ( wp_scripts()->get_data( $handle, 'after' ) ) {
			return $tag;
		}
		return preg_replace( '/<script\b/', '<script defer', (string) $tag, 1 );
	}

	public function hints(): void {
		foreach ( self::lines( (string) Settings::get( 'speed_preconnect' ) ) as $u ) {
			if ( wp_http_validate_url( $u ) ) {
				echo '<link rel="preconnect" href="' . esc_url( $u ) . '" crossorigin />' . "\n";
			}
		}
		foreach ( self::lines( (string) Settings::get( 'speed_dns' ) ) as $u ) {
			if ( wp_http_validate_url( $u ) ) {
				echo '<link rel="dns-prefetch" href="' . esc_url( $u ) . '" />' . "\n";
			}
		}
		foreach ( self::lines( (string) Settings::get( 'speed_fonts' ) ) as $u ) {
			if ( wp_http_validate_url( $u ) && preg_match( '/\.(woff2|woff|ttf|otf)(\?.*)?$/i', $u, $m ) ) {
				echo '<link rel="preload" href="' . esc_url( $u ) . '" as="font" type="font/' . esc_attr( strtolower( $m[1] ) ) . '" crossorigin />' . "\n";
			}
		}
	}

	/* ------------------------------------------------------------ HTML pass */

	public function start(): void {
		if ( is_user_logged_in() || is_feed() || is_embed() || \TotalSEO\Support\Builders::editing() || is_preview() || apply_filters( 'tseo_speed_skip', false ) ) {
			return;
		}
		ob_start( array( $this, 'process' ) );
	}

	public function process( string $html ): string {
		if ( strlen( $html ) < 255 || false === stripos( $html, '</html>' ) ) {
			return $html;
		}
		$s = Settings::all();
		if ( ! empty( $s['speed_fonts_local'] ) ) {
			$html = Extras::localize_fonts( $html );
		}
		if ( ! empty( $s['speed_facade'] ) ) {
			$html = Extras::facades( $html );
		}
		if ( ! empty( $s['speed_js_combine'] ) ) {
			$html = Extras::scripts( $html, ! empty( $s['speed_js_min'] ), true );
		}
		if ( ! empty( $s['speed_js_min'] ) ) {
			$html = Extras::scripts( $html, true, false );
		}
		if ( ! empty( $s['speed_prefetch'] ) ) {
			$html = Extras::prefetch( $html );
		}
		if ( ! empty( $s['speed_delay'] ) ) {
			$html = $this->delay( $html, self::lines( (string) $s['speed_delay_keywords'] ) );
		}
		if ( ! empty( $s['speed_lazy'] ) ) {
			$html = $this->lazy( $html, max( 0, (int) $s['speed_lazy_skip'] ) );
		}
		if ( '' !== trim( (string) $s['speed_cdn'] ) ) {
			$html = $this->cdn( $html, trim( (string) $s['speed_cdn'] ) );
		}
		if ( ! empty( $s['speed_minify_html'] ) ) {
			$html = self::minify( $html );
		}
		return $html;
	}

	private function lazy( string $html, int $skip ): string {
		$this->img_count = 0;
		$html            = (string) preg_replace_callback(
			'/<img\b[^>]*>/i',
			function ( $m ) use ( $skip ) {
				$tag = $m[0];
				if ( ++$this->img_count <= $skip || preg_match( '/\sloading=|data-no-lazy|\b(no-lazy|skip-lazy)\b/i', $tag ) ) {
					return $tag;
				}
				$tag = preg_replace( '/<img\b/i', '<img loading="lazy"', $tag, 1 );
				return false === stripos( $tag, 'decoding=' ) ? preg_replace( '/<img\b/i', '<img decoding="async"', $tag, 1 ) : $tag;
			},
			$html
		);
		return (string) preg_replace( '/<iframe\b(?![^>]*\sloading=)/i', '<iframe loading="lazy"', $html );
	}

	private function cdn( string $html, string $cdn ): string {
		if ( ! wp_http_validate_url( $cdn ) ) {
			return $html;
		}
		$origin = untrailingslashit( home_url() );
		$cdn    = untrailingslashit( $cdn );
		return str_replace( array( $origin . '/wp-content/', $origin . '/wp-includes/' ), array( $cdn . '/wp-content/', $cdn . '/wp-includes/' ), $html );
	}

	/** Comments and indentation only: no change to how the page renders. */
	public static function minify( string $html ): string {
		$keep = array();
		$html = (string) preg_replace_callback(
			'#<(pre|textarea|script|style)\b.*?</\1>#is',
			static function ( $m ) use ( &$keep ) {
				$keep[] = $m[0];
				return '<!--tseo-keep-' . ( count( $keep ) - 1 ) . '-->';
			},
			$html
		);
		$html = (string) preg_replace( '/<!--(?!tseo-keep|\[if|<!\[endif|\s*\/?(noindex|googleoff|googleon)).*?-->/s', '', $html );
		$html = (string) preg_replace( '/^[ \t]+|[ \t]+$/m', '', $html );
		$html = (string) preg_replace( '/\n{2,}/', "\n", $html );
		return (string) preg_replace_callback( '/<!--tseo-keep-(\d+)-->/', static fn( $m ) => $keep[ (int) $m[1] ], $html );
	}

	/** Postpone scripts that match the keyword list until the visitor interacts. */
	private function delay( string $html, array $keywords ): string {
		if ( ! $keywords ) {
			return $html;
		}
		$count = 0;
		$html  = (string) preg_replace_callback(
			'#<script\b([^>]*)>(.*?)</script>#is',
			static function ( $m ) use ( $keywords, &$count ) {
				if ( preg_match( '/\stype=["\']([^"\']*)["\']/i', $m[1], $t ) && ! preg_match( '#^(text|application)/(x-)?javascript$#i', $t[1] ) ) {
					return $m[0];
				}
				$hit = false;
				foreach ( $keywords as $k ) {
					if ( false !== stripos( $m[1] . $m[2], $k ) ) {
						$hit = true;
						break;
					}
				}
				if ( ! $hit ) {
					return $m[0];
				}
				$attrs = (string) preg_replace( '/\stype=["\'][^"\']*["\']/i', '', $m[1] );
				$attrs = (string) preg_replace( '/\ssrc=/i', ' data-tseo-src=', $attrs );
				++$count;
				return '<script type="tseo/delay"' . $attrs . '>' . $m[2] . '</script>';
			},
			$html
		);
		if ( ! $count ) {
			return $html;
		}
		$js = '(function(){var d=false,ev=["mousemove","keydown","touchstart","scroll","wheel","click"];function go(){if(d)return;d=true;ev.forEach(function(e){removeEventListener(e,go)});var q=[].slice.call(document.querySelectorAll(\'script[type="tseo/delay"]\'));(function n(){var o=q.shift();if(!o)return;var s=document.createElement("script");[].forEach.call(o.attributes,function(a){if(a.name==="type")return;s.setAttribute(a.name==="data-tseo-src"?"src":a.name,a.value)});if(o.text)s.text=o.text;var r=s.hasAttribute("src");if(r){s.onload=s.onerror=n}o.parentNode.replaceChild(s,o);if(!r)n()})()}ev.forEach(function(e){addEventListener(e,go,{passive:true})})})();';
		return (string) preg_replace( '#</body>#i', '<script>' . $js . '</script></body>', $html, 1 );
	}
}
