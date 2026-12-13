<?php
namespace TotalSEO\Modules\Speed;

use TotalSEO\Settings;

defined( 'ABSPATH' ) || exit;

/** HTML-level optimizations: JS minify/combine, local Google Fonts, YouTube facades, link prefetch. */
final class Extras {

	/* ------------------------------------------------------------ JS minify / combine */

	private static function js_excluded( string $src ): bool {
		foreach ( preg_split( '/\r\n|\r|\n/', (string) Settings::get( 'speed_js_exclude' ) ) as $x ) {
			$x = trim( $x );
			if ( '' !== $x && false !== stripos( $src, $x ) ) {
				return true;
			}
		}
		return (bool) preg_match( '#/(jquery(\.min)?|jquery-migrate(\.min)?)\.js#i', $src );
	}

	/** Minified copy of a local script; returns the original URL when it cannot be done. */
	public static function minified_url( string $src ): string {
		if ( preg_match( '/\.min\.js(\?|$)/i', $src ) || false !== strpos( $src, 'cache/total-seo-min' ) ) {
			return $src;
		}
		$path = Speed::local_path( $src );
		if ( ! $path ) {
			return $src;
		}
		$name = md5( $path ) . '-' . filemtime( $path ) . '.js';
		$out  = Speed::min_dir() . '/' . $name;
		if ( ! file_exists( $out ) ) {
			$js = (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			if ( '' === $js || ! wp_mkdir_p( Speed::min_dir() ) || false === file_put_contents( $out, JsMin::minify( $js ) ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
				return $src;
			}
		}
		return content_url( 'cache/total-seo-min/' . $name );
	}

	/**
	 * Local scripts that sit next to each other (only whitespace between them) are merged into one
	 * file, in the same order. An inline script between two files ends the run, so order is kept.
	 */
	public static function scripts( string $html, bool $minify, bool $combine ): string {
		$re = '#<script\b([^>]*?)\ssrc=(["\'])([^"\']+)\2([^>]*)></script>#i';
		if ( ! $combine ) {
			return (string) preg_replace_callback(
				$re,
				static function ( $m ) {
					if ( preg_match( '/type=["\']module|\bnomodule\b/i', $m[0] ) || self::js_excluded( $m[3] ) ) {
						return $m[0];
					}
					$new = self::minified_url( html_entity_decode( $m[3] ) );
					return $new === $m[3] ? $m[0] : str_replace( $m[3], esc_url( $new ), $m[0] );
				},
				$html
			);
		}
		$run = '#(?:<script\b[^>]*?\ssrc=(["\'])[^"\']+\1[^>]*></script>\s*){2,}#i';
		return (string) preg_replace_callback(
			$run,
			static function ( $m ) use ( $minify, $re ) {
				preg_match_all( $re, $m[0], $tags, PREG_SET_ORDER );
				$paths = array();
				$group = '';
				$flags = null;
				foreach ( $tags as $t ) {
					$attrs = $t[1] . ' ' . $t[4];
					$flag  = ( preg_match( '/\bdefer\b/i', $attrs ) ? 'd' : '' ) . ( preg_match( '/\basync\b/i', $attrs ) ? 'a' : '' );
					$path  = preg_match( '/type=["\']module|\bnomodule\b|\bintegrity=|\bcrossorigin\b/i', $attrs ) || self::js_excluded( $t[3] ) ? null : Speed::local_path( html_entity_decode( $t[3] ) );
					if ( ! $path || false !== strpos( $flag, 'a' ) || ( null !== $flags && $flags !== $flag ) ) {
						return $m[0]; // Keep the whole run as it is: partial merging would change the order.
					}
					$flags   = $flag;
					$paths[] = $path;
				}
				$key = md5( implode( '|', array_map( static fn( $p ) => $p . filemtime( $p ), $paths ) ) . ( $minify ? 'm' : '' ) );
				$out = Speed::min_dir() . '/combined-' . $key . '.js';
				if ( ! file_exists( $out ) ) {
					$buf = '';
					foreach ( $paths as $p ) {
						$js   = (string) file_get_contents( $p ); // phpcs:ignore WordPress.WP.AlternativeFunctions
						$buf .= ( $minify && ! preg_match( '/\.min\.js$/i', $p ) ? JsMin::minify( $js ) : $js ) . "\n;\n";
					}
					if ( ! wp_mkdir_p( Speed::min_dir() ) || false === file_put_contents( $out, $buf ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
						return $m[0];
					}
				}
				return '<script' . ( false !== strpos( (string) $flags, 'd' ) ? ' defer' : '' ) . ' src="' . esc_url( content_url( 'cache/total-seo-min/combined-' . $key . '.js' ) ) . '"></script>' . "\n";
			},
			$html
		);
	}

	/* ------------------------------------------------------------ Local Google Fonts */

	public static function fonts_dir(): string {
		return trailingslashit( WP_CONTENT_DIR ) . 'cache/total-seo-fonts';
	}

	public static function localize_fonts( string $html ): string {
		if ( false === strpos( $html, 'fonts.googleapis.com' ) ) {
			return $html;
		}
		$done = false;
		$html = (string) preg_replace_callback(
			'#<link\b[^>]*href=(["\'])(https?:)?//fonts\.googleapis\.com/(css2?[^"\']*)\1[^>]*>#i',
			static function ( $m ) use ( &$done ) {
				$url = 'https://fonts.googleapis.com/' . html_entity_decode( $m[3] );
				if ( false === strpos( $url, 'display=' ) ) {
					$url .= ( false === strpos( $url, '?' ) ? '?' : '&' ) . 'display=swap';
				}
				$local = self::font_css( $url );
				if ( null === $local ) {
					return $m[0];
				}
				$done = true;
				return '<link rel="stylesheet" href="' . esc_url( $local ) . '" />';
			},
			$html
		);
		if ( $done ) {
			$html = (string) preg_replace( '#<link\b[^>]*rel=(["\'])(preconnect|dns-prefetch)\1[^>]*href=(["\'])https?://fonts\.g(oogleapis|static)\.com/?\3[^>]*>\s*#i', '', $html );
			$html = (string) preg_replace( '#<link\b[^>]*href=(["\'])https?://fonts\.g(oogleapis|static)\.com/?\1[^>]*rel=(["\'])(preconnect|dns-prefetch)\3[^>]*>\s*#i', '', $html );
		}
		return $html;
	}

	/** Downloads the stylesheet and its font files once; later requests just use the local copy. */
	private static function font_css( string $url ): ?string {
		$key  = md5( $url );
		$file = self::fonts_dir() . '/' . $key . '.css';
		$base = content_url( 'cache/total-seo-fonts/' );
		if ( file_exists( $file ) ) {
			return $base . $key . '.css';
		}
		if ( get_transient( 'tseo_fonts_fail_' . $key ) || ! wp_mkdir_p( self::fonts_dir() ) ) {
			return null;
		}
		$res = wp_remote_get( $url, array( 'timeout' => 5, 'user-agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0 Safari/537.36' ) );
		$css = is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ? '' : (string) wp_remote_retrieve_body( $res );
		if ( '' === $css || false === strpos( $css, '@font-face' ) ) {
			set_transient( 'tseo_fonts_fail_' . $key, 1, HOUR_IN_SECONDS );
			return null;
		}
		preg_match_all( '#url\((https://fonts\.gstatic\.com/[^)\s]+)\)#', $css, $urls );
		foreach ( array_unique( $urls[1] ) as $remote ) {
			$ext  = strtolower( pathinfo( (string) wp_parse_url( $remote, PHP_URL_PATH ), PATHINFO_EXTENSION ) );
			$ext  = in_array( $ext, array( 'woff2', 'woff', 'ttf', 'otf' ), true ) ? $ext : 'woff2';
			$name = md5( $remote ) . '.' . $ext;
			if ( ! file_exists( self::fonts_dir() . '/' . $name ) ) {
				$r = wp_remote_get( $remote, array( 'timeout' => 8 ) );
				if ( is_wp_error( $r ) || 200 !== (int) wp_remote_retrieve_response_code( $r ) || false === file_put_contents( self::fonts_dir() . '/' . $name, wp_remote_retrieve_body( $r ) ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
					set_transient( 'tseo_fonts_fail_' . $key, 1, HOUR_IN_SECONDS );
					return null;
				}
			}
			$css = str_replace( $remote, $base . $name, $css );
		}
		if ( false === file_put_contents( $file, $css ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
			return null;
		}
		return $base . $key . '.css';
	}

	public static function purge_fonts(): void {
		foreach ( (array) glob( self::fonts_dir() . '/*' ) as $f ) {
			if ( is_file( $f ) ) {
				wp_delete_file( $f );
			}
		}
	}

	/* ------------------------------------------------------------ YouTube facade */

	public static function facades( string $html ): string {
		if ( false === stripos( $html, '<iframe' ) || ! preg_match( '#youtube(-nocookie)?\.com/embed/#i', $html ) ) {
			return $html;
		}
		$count = 0;
		$html  = (string) preg_replace_callback(
			'#<iframe\b[^>]*\ssrc=(["\'])(https?:)?//(?:www\.)?youtube(?:-nocookie)?\.com/embed/([A-Za-z0-9_-]{11})([^"\']*)\1[^>]*></iframe>#i',
			static function ( $m ) use ( &$count ) {
				if ( preg_match( '/data-no-facade/i', $m[0] ) ) {
					return $m[0];
				}
				++$count;
				$title = preg_match( '/\stitle=(["\'])(.*?)\1/i', $m[0], $t ) ? html_entity_decode( $t[2] ) : __( 'Play video', 'total-seo' );
				$src   = 'https://www.youtube-nocookie.com/embed/' . $m[3] . html_entity_decode( $m[4] );
				return '<div class="tseo-yt" data-src="' . esc_attr( $src ) . '" data-title="' . esc_attr( $title ) . '"><img src="https://i.ytimg.com/vi/' . esc_attr( $m[3] ) . '/hqdefault.jpg" alt="" loading="lazy" decoding="async" width="480" height="360" /><button type="button" aria-label="' . esc_attr( $title ) . '"></button></div>';
			},
			$html
		);
		if ( ! $count ) {
			return $html;
		}
		$css = '.tseo-yt{position:relative;width:100%;max-width:100%;aspect-ratio:16/9;background:#000;cursor:pointer;overflow:hidden}.tseo-yt img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover}.tseo-yt button{position:absolute;left:50%;top:50%;width:68px;height:48px;margin:-24px 0 0 -34px;border:0;border-radius:12px;background:#f00;cursor:pointer}.tseo-yt button:before{content:"";position:absolute;left:27px;top:14px;border:10px solid transparent;border-left:18px solid #fff}.tseo-yt iframe{position:absolute;inset:0;width:100%;height:100%;border:0}';
		$js  = '(function(){function go(b){var s=b.getAttribute("data-src");if(!s)return;var f=document.createElement("iframe");f.src=s+(s.indexOf("?")>-1?"&":"?")+"autoplay=1";f.title=b.getAttribute("data-title")||"";f.allow="accelerometer;autoplay;clipboard-write;encrypted-media;gyroscope;picture-in-picture";f.allowFullscreen=true;b.innerHTML="";b.removeAttribute("data-src");b.appendChild(f)}document.addEventListener("click",function(e){var b=e.target.closest&&e.target.closest(".tseo-yt");if(b)go(b)})})();';
		return (string) preg_replace( '#</body>#i', '<style>' . $css . '</style><script>' . $js . '</script></body>', $html, 1 );
	}

	/* ------------------------------------------------------------ Link prefetch on hover */

	public static function prefetch( string $html ): string {
		$js = '(function(){var c=navigator.connection;if(c&&(c.saveData||/2g/.test(c.effectiveType||"")))return;var seen={},t;function ok(a){if(!a||!a.href||a.origin!==location.origin||a.target==="_blank"||a.hasAttribute("download"))return false;if(a.search||a.hash&&a.pathname===location.pathname)return false;if(/\.(pdf|zip|rar|docx?|xlsx?|jpe?g|png|gif|webp|avif|mp[34])$|\/(wp-admin|wp-login|cart|carrito|checkout|finalizar|my-account|mi-cuenta|logout|feed)(\/|$)/i.test(a.pathname))return false;return !seen[a.href]&&a.href!==location.href}function pf(a){seen[a.href]=1;var l=document.createElement("link");l.rel="prefetch";l.href=a.href;document.head.appendChild(l)}document.addEventListener("mouseover",function(e){var a=e.target.closest&&e.target.closest("a");if(!ok(a))return;clearTimeout(t);t=setTimeout(function(){pf(a)},80);a.addEventListener("mouseleave",function(){clearTimeout(t)},{once:true})},{passive:true});document.addEventListener("touchstart",function(e){var a=e.target.closest&&e.target.closest("a");if(ok(a))pf(a)},{passive:true})})();';
		return (string) preg_replace( '#</body>#i', '<script>' . $js . '</script></body>', $html, 1 );
	}
}
