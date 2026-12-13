<?php
namespace TotalSEO\Modules\Speed;

use TotalSEO\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * "Used CSS" per page template. A representative page of each template is fetched, every local
 * stylesheet it loads is read, and only the rules that can match something in that page are kept.
 * The result is printed inline and the original stylesheets load afterwards without blocking, so a rule
 * that depends on JavaScript or on another page state is only ever late, never missing.
 */
final class UsedCss {

	public const OPTION = 'tseo_ucss';
	public const CRON   = 'tseo_ucss_regen';
	private const MAX   = 120000; // Bytes inlined per page.

	/** Template key of the current front-end request, or '' when it has none. */
	public static function key(): string {
		if ( is_front_page() ) {
			return 'front';
		}
		if ( is_home() ) {
			return 'blog';
		}
		if ( is_singular() ) {
			return 'single-' . get_post_type();
		}
		if ( is_search() ) {
			return 'search';
		}
		if ( is_tax() || is_category() || is_tag() ) {
			$t = get_queried_object();
			return $t && isset( $t->taxonomy ) ? 'tax-' . $t->taxonomy : '';
		}
		if ( is_post_type_archive() ) {
			return 'archive-' . get_query_var( 'post_type' );
		}
		return '';
	}

	public static function index(): array {
		$v = get_option( self::OPTION, array() );
		return is_array( $v ) ? $v : array();
	}

	public static function dir(): string {
		return trailingslashit( WP_CONTENT_DIR ) . 'cache/total-seo-ucss';
	}

	/** CSS to print for a template key, or ''. */
	public static function css_for( string $key ): string {
		$idx = self::index();
		if ( '' === $key || empty( $idx[ $key ] ) ) {
			return '';
		}
		$f = self::dir() . '/' . sanitize_file_name( $key ) . '.css';
		return is_readable( $f ) ? (string) file_get_contents( $f ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions
	}

	public static function purge(): void {
		foreach ( (array) glob( self::dir() . '/*.css' ) as $f ) {
			wp_delete_file( $f );
		}
		delete_option( self::OPTION );
	}

	/* ------------------------------------------------------------ Generation */

	/** One representative URL per template. @return array<string,string> key => url */
	public static function samples(): array {
		return \TotalSEO\Support\Samples::urls();
	}

	/** Builds the file for one template. @return array{0:bool,1:string} ok, message */
	public static function build( string $key, string $url ): array {
		$res = wp_remote_get( $url, array( 'timeout' => 20, 'redirection' => 3, 'headers' => array( 'Cache-Control' => 'no-cache' ) ) );
		if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
			/* translators: %s: page address */
			return array( false, sprintf( __( 'Could not read %s', 'total-seo' ), $url ) );
		}
		$html = (string) wp_remote_retrieve_body( $res );
		if ( ! preg_match_all( '#<link\b[^>]*rel=["\']stylesheet["\'][^>]*>#i', $html, $links ) && ! preg_match_all( '#<link\b[^>]*href=[^>]*rel=["\']stylesheet["\'][^>]*>#i', $html, $links ) ) {
			return array( false, __( 'No stylesheets found.', 'total-seo' ) );
		}
		$css = '';
		foreach ( $links[0] as $tag ) {
			if ( ! preg_match( '/\shref=(["\'])([^"\']+)\1/i', $tag, $h ) ) {
				continue;
			}
			$href = html_entity_decode( $h[2] );
			if ( preg_match( '/media=(["\'])print\1/i', $tag ) && ! preg_match( '/onload=/i', $tag ) ) {
				continue;
			}
			$path = Speed::local_path( $href );
			if ( ! $path ) {
				continue;
			}
			$raw = (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			if ( '' === $raw || false !== stripos( $raw, '@import' ) ) {
				continue;
			}
			$css .= Speed::minify_css( $raw, trailingslashit( dirname( strtok( $href, '?' ) ) ) );
		}
		$used = self::filter( $css, $html, self::safelist() );
		if ( strlen( $used ) > self::MAX ) {
			return array( false, __( 'The used CSS is too large to inline for this template.', 'total-seo' ) );
		}
		if ( ! wp_mkdir_p( self::dir() ) || false === file_put_contents( self::dir() . '/' . sanitize_file_name( $key ) . '.css', $used ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
			return array( false, __( 'Could not write the file.', 'total-seo' ) );
		}
		$idx         = self::index();
		$idx[ $key ] = array( 'bytes' => strlen( $used ), 'from' => strlen( $css ), 'time' => time(), 'url' => $url );
		update_option( self::OPTION, $idx, false );
		return array( true, '' );
	}

	/** Cron callback and the "regenerate" button: every template in one go. */
	public static function build_all(): void {
		foreach ( self::samples() as $key => $url ) {
			self::build( $key, $url );
		}
	}

	/** After a theme or plugin change the old CSS is stale: drop it and rebuild shortly. */
	public static function invalidate(): void {
		if ( ! Settings::get( 'speed_auto_css' ) ) {
			return;
		}
		self::purge();
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_single_event( time() + 90, self::CRON );
		}
	}

	/* ------------------------------------------------------------ Filtering */

	private static function safelist(): array {
		$default = array( 'active', 'open', 'opened', 'show', 'shown', 'hidden', 'visible', 'in', 'fade', 'is-*', 'has-*', 'js-*', 'no-js', 'js', 'admin-bar', 'logged-in', 'sticky*', 'fixed*', 'scroll*', 'collapse*', 'expanded', 'current-*', 'swiper*', 'slick-*', 'owl-*', 'modal*', 'tooltip*', 'dropdown*', 'lazy*', 'loaded', 'loading', 'animated', 'screen-reader-text' );
		$user    = array_filter( array_map( 'trim', preg_split( '/[\r\n,]+/', (string) Settings::get( 'speed_ucss_safelist' ) ) ) );
		return array_merge( $default, $user );
	}

	/** Keeps the rules of $css that can match something in $html. */
	public static function filter( string $css, string $html, array $safelist = array() ): string {
		$tokens = self::tokens( $html );
		$css    = (string) preg_replace( '#/\*.*?\*/#s', '', $css );
		$out    = self::walk( $css, $tokens, $safelist );
		// Keyframes only when something that remains uses them.
		return (string) preg_replace_callback(
			'/@(?:-webkit-)?keyframes\s+([^{\s]+)\s*\{(?:[^{}]*\{[^{}]*\})*[^{}]*\}/',
			static function ( $m ) use ( $out ) {
				return false !== strpos( preg_replace( '/@(?:-webkit-)?keyframes.*/s', '', $out ), $m[1] ) || substr_count( $out, $m[1] ) > 1 ? $m[0] : '';
			},
			$out
		);
	}

	private static function tokens( string $html ): array {
		$t = array( 'tag' => array(), 'class' => array(), 'id' => array() );
		if ( preg_match_all( '/<([a-zA-Z][a-zA-Z0-9-]*)/', $html, $m ) ) {
			$t['tag'] = array_flip( array_map( 'strtolower', $m[1] ) );
		}
		if ( preg_match_all( '/\sclass=(["\'])(.*?)\1/is', $html, $m ) ) {
			foreach ( $m[2] as $list ) {
				foreach ( preg_split( '/\s+/', trim( $list ) ) as $c ) {
					$t['class'][ $c ] = 1;
				}
			}
		}
		if ( preg_match_all( '/\sid=(["\'])(.*?)\1/is', $html, $m ) ) {
			$t['id'] = array_flip( $m[2] );
		}
		return $t;
	}

	private static function walk( string $css, array $tokens, array $safe ): string {
		$out = '';
		$n   = strlen( $css );
		$i   = 0;
		while ( $i < $n ) {
			$brace = strpos( $css, '{', $i );
			$semi  = strpos( $css, ';', $i );
			if ( false === $brace && false === $semi ) {
				break;
			}
			if ( false !== $semi && ( false === $brace || $semi < $brace ) ) {
				$stmt = trim( substr( $css, $i, $semi - $i + 1 ) );
				if ( '' !== $stmt && '@' === $stmt[0] ) {
					$out .= $stmt;
				}
				$i    = $semi + 1;
				continue;
			}
			if ( false === $brace ) {
				break;
			}
			$head  = trim( substr( $css, $i, $brace - $i ) );
			$close = self::block_end( $css, $brace, $n );
			$body  = substr( $css, $brace + 1, $close - $brace - 1 );
			$i     = $close + 1;
			if ( '' !== $head && '@' === $head[0] ) {
				if ( preg_match( '/^@(media|supports|layer|container|document)\b/i', $head ) ) {
					$inner = self::walk( $body, $tokens, $safe );
					if ( '' !== trim( $inner ) ) {
						$out .= $head . '{' . $inner . '}';
					}
				} else {
					$out .= $head . '{' . $body . '}'; // @font-face, @keyframes, @page…
				}
				continue;
			}
			$keep = array();
			foreach ( self::split_selectors( $head ) as $sel ) {
				if ( self::selector_used( $sel, $tokens, $safe ) ) {
					$keep[] = $sel;
				}
			}
			if ( $keep ) {
				$out .= implode( ',', $keep ) . '{' . $body . '}';
			}
		}
		return $out;
	}

	private static function block_end( string $css, int $open, int $n ): int {
		$depth = 0;
		for ( $j = $open; $j < $n; $j++ ) {
			$c = $css[ $j ];
			if ( '"' === $c || "'" === $c ) {
				$e = strpos( $css, $c, $j + 1 );
				$j = false === $e ? $n : $e;
			} elseif ( '{' === $c ) {
				++$depth;
			} elseif ( '}' === $c && 0 === --$depth ) {
				return $j;
			}
		}
		return $n - 1;
	}

	private static function split_selectors( string $list ): array {
		$parts = array();
		$depth = 0;
		$cur   = '';
		foreach ( str_split( $list ) as $c ) {
			if ( '(' === $c || '[' === $c ) {
				++$depth;
			} elseif ( ')' === $c || ']' === $c ) {
				--$depth;
			}
			if ( ',' === $c && 0 === $depth ) {
				$parts[] = trim( $cur );
				$cur     = '';
			} else {
				$cur .= $c;
			}
		}
		$parts[] = trim( $cur );
		return array_values( array_filter( $parts, static fn( $p ) => '' !== $p ) );
	}

	private static function selector_used( string $sel, array $t, array $safe ): bool {
		if ( preg_match( '/:(?:is|where|has|host|root)\b|:not\(\s*\)/i', $sel ) ) {
			return true;
		}
		$s = (string) preg_replace( '/::?[a-zA-Z-]+(\((?:[^()]|(?1))*\))?/', '', $sel ); // Drop pseudo-classes/elements.
		$s = (string) preg_replace( '/\[[^\]]*\]/', '', $s );
		if ( preg_match_all( '/\.(-?[_a-zA-Z\\\\][-_a-zA-Z0-9\\\\]*)/', $s, $m ) ) {
			foreach ( $m[1] as $c ) {
				$c = stripslashes( $c );
				if ( ! isset( $t['class'][ $c ] ) && ! self::safe( $c, $safe ) ) {
					return false;
				}
			}
		}
		if ( preg_match_all( '/#(-?[_a-zA-Z][-_a-zA-Z0-9]*)/', $s, $m ) ) {
			foreach ( $m[1] as $id ) {
				if ( ! isset( $t['id'][ $id ] ) && ! self::safe( $id, $safe ) ) {
					return false;
				}
			}
		}
		$bare = (string) preg_replace( '/[.#][-_a-zA-Z0-9\\\\]+/', ' ', $s );
		if ( preg_match_all( '/(?<![-\w])([a-zA-Z][a-zA-Z0-9-]*)/', $bare, $m ) ) {
			foreach ( $m[1] as $tag ) {
				$tag = strtolower( $tag );
				if ( ! in_array( $tag, array( 'html', 'body' ), true ) && ! isset( $t['tag'][ $tag ] ) ) {
					return false;
				}
			}
		}
		return true;
	}

	private static function safe( string $name, array $safe ): bool {
		foreach ( $safe as $p ) {
			if ( fnmatch( $p, $name ) ) {
				return true;
			}
		}
		return false;
	}
}
