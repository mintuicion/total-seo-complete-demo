<?php
namespace TotalSEO\Modules\Cache;

use TotalSEO\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Static page cache for visitors who are not logged in. Files live in
 * wp-content/cache/total-seo and are served from plugins_loaded, before the
 * theme and the query run. It steps aside when another page-cache plugin is
 * active, and tells host-level caches (LiteSpeed) to purge when content changes.
 */
final class Cache {

	public const PRELOAD_HOOK = 'tseo_cache_preload';
	public const QUEUE        = 'tseo_cache_queue';

	/* ------------------------------------------------------------ Paths */

	public static function dir(): string {
		return trailingslashit( WP_CONTENT_DIR ) . 'cache/total-seo';
	}

	private static function host_dir(): string {
		$host = isset( $_SERVER['HTTP_HOST'] ) ? preg_replace( '/[^a-z0-9.\-]/', '', strtolower( sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) ) ) : 'unknown'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		return self::dir() . '/' . ( $host ?: 'unknown' );
	}

	private static function is_mobile_ua(): bool {
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		return (bool) preg_match( '/Mobile|Android|iPhone|iPod|Opera Mini|BlackBerry|IEMobile/i', $ua );
	}

	/** File for a normalized request path+query on this host; null when not cacheable. */
	private static function file_for( string $path, string $query ): ?string {
		$key = ( is_ssl() ? 's:' : 'h:' ) . $path . ( '' !== $query ? '?' . $query : '' );
		if ( Settings::get( 'cache_mobile' ) && self::is_mobile_ua() ) {
			$key .= '|m';
		}
		$h = sha1( $key );
		return self::host_dir() . '/' . substr( $h, 0, 2 ) . '/' . $h . '.html';
	}

	/* ------------------------------------------------------------ Compatibility */

	/** @return string[] Names of other page-cache plugins that are active. */
	public static function conflicts(): array {
		$found = array();
		$map   = array(
			'LiteSpeed Cache'      => defined( 'LSCWP_V' ),
			'WP Rocket'            => defined( 'WP_ROCKET_VERSION' ),
			'W3 Total Cache'       => defined( 'W3TC' ),
			'WP Super Cache'       => defined( 'WPCACHEHOME' ),
			'WP Fastest Cache'     => class_exists( 'WpFastestCache' ),
			'Cache Enabler'        => class_exists( 'Cache_Enabler' ),
			'SiteGround Optimizer' => class_exists( '\SiteGround_Optimizer\Loader\Loader' ),
			'Hummingbird'          => defined( 'WPHB_VERSION' ),
			'Breeze'               => defined( 'BREEZE_VERSION' ),
			'NitroPack'            => defined( 'NITROPACK_VERSION' ),
			'Comet Cache'          => class_exists( 'comet_cache' ),
		);
		foreach ( $map as $name => $on ) {
			if ( $on ) {
				$found[] = $name;
			}
		}
		return $found;
	}

	/** Hints about host-level caching (informational; our cache does not conflict with it). */
	public static function host_hints(): array {
		$hints = array();
		$sw    = isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( false !== stripos( $sw, 'litespeed' ) ) {
			$hints[] = 'LiteSpeed';
		}
		if ( ! empty( $_SERVER['HTTP_X_VARNISH'] ) ) {
			$hints[] = 'Varnish';
		}
		if ( file_exists( WP_CONTENT_DIR . '/object-cache.php' ) ) {
			$hints[] = 'object-cache.php';
		}
		return $hints;
	}

	public static function active(): bool {
		return Settings::module_enabled( 'cache' ) && ! self::conflicts();
	}

	/* ------------------------------------------------------------ Hooks */

	public function register(): void {
		add_action( 'admin_post_tseo_cache_purge', array( $this, 'handle_purge' ) );
		add_action( 'admin_bar_menu', array( $this, 'admin_bar' ), 100 );
		add_action( self::PRELOAD_HOOK, array( __CLASS__, 'preload_batch' ) );

		// Purge on content changes. Works even when our own cache is paused, so host caches stay in step.
		add_action( 'transition_post_status', array( $this, 'on_status' ), 10, 3 );
		add_action( 'deleted_post', array( $this, 'on_post' ) );
		add_action( 'comment_post', array( $this, 'on_comment' ), 10, 2 );
		add_action( 'transition_comment_status', array( $this, 'on_comment_status' ), 10, 3 );
		foreach ( array( 'switch_theme', 'activated_plugin', 'deactivated_plugin', 'wp_update_nav_menu', 'customize_save_after', 'update_option_sidebars_widgets', 'update_option_permalink_structure', 'update_option_blogname', 'update_option_page_on_front', 'update_option_show_on_front' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'purge_all' ) );
		}
		add_action( 'woocommerce_product_set_stock', array( $this, 'on_product_id' ) );
		add_action( 'woocommerce_variation_set_stock', array( $this, 'on_product_id' ) );

		if ( self::active() && ! is_admin() ) {
			self::serve();
			add_action( 'template_redirect', array( $this, 'start' ), 1 );
		}
	}

	/* ------------------------------------------------------------ Serving */

	private static function request_parts(): ?array {
		if ( 'GET' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			return null;
		}
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
		$qs   = (string) wp_parse_url( $uri, PHP_URL_QUERY );
		if ( '' === $path || '/' !== $path[0] ) {
			return null;
		}
		// Ignore marketing parameters; any other query string is not cached.
		if ( '' !== $qs ) {
			parse_str( $qs, $params );
			$ignore = array_filter( array_map( 'trim', explode( ',', (string) Settings::get( 'cache_ignore_params' ) ) ) );
			foreach ( array_keys( $params ) as $p ) {
				$hit = false;
				foreach ( $ignore as $i ) {
					if ( $p === $i || ( '*' === substr( $i, -1 ) && 0 === strpos( $p, rtrim( $i, '*' ) ) ) ) {
						$hit = true;
						break;
					}
				}
				if ( ! $hit ) {
					return null;
				}
			}
		}
		foreach ( array( '/wp-admin', '/wp-login.php', '/wp-json', '/wp-cron.php', '/xmlrpc.php', '/feed' ) as $skip ) {
			if ( 0 === strpos( $path, $skip ) ) {
				return null;
			}
		}
		if ( preg_match( '#/(feed|wc-api)(/|$)#', $path ) || preg_match( '/\.(php|xml|txt)$/i', $path ) ) {
			return null;
		}
		foreach ( preg_split( '/\r\n|\r|\n/', (string) Settings::get( 'cache_exclude' ) ) as $rule ) {
			$rule = trim( (string) $rule );
			if ( '' !== $rule && preg_match( '#^' . str_replace( '\*', '.*', preg_quote( $rule, '#' ) ) . '$#', $path ) ) {
				return null;
			}
		}
		return array( $path, '' ); // Ignored params are dropped from the key on purpose.
	}

	private static function has_blocking_cookie(): bool {
		$extra = array_filter( array_map( 'trim', explode( "\n", (string) Settings::get( 'cache_exclude_cookies' ) ) ) );
		$names = array_merge( array( 'wordpress_logged_in_', 'wp-postpass_', 'comment_author_', 'woocommerce_items_in_cart', 'woocommerce_cart_hash', 'wp_woocommerce_session_' ), $extra );
		foreach ( array_keys( $_COOKIE ) as $c ) {
			foreach ( $names as $n ) {
				if ( 0 === strpos( (string) $c, $n ) ) {
					return true;
				}
			}
		}
		return false;
	}

	private static function serve(): void {
		if ( Settings::get( 'tools_maint' ) && Settings::module_enabled( 'tools' ) ) {
			return; // Maintenance mode: never serve cached pages.
		}
		if ( ( defined( 'DOING_AJAX' ) && DOING_AJAX ) || self::has_blocking_cookie() ) {
			return;
		}
		$parts = self::request_parts();
		if ( ! $parts ) {
			return;
		}
		$file = self::file_for( $parts[0], $parts[1] );
		if ( ! $file || ! is_readable( $file ) ) {
			return;
		}
		$ttl   = max( 1, (int) Settings::get( 'cache_ttl' ) ) * HOUR_IN_SECONDS;
		$mtime = (int) filemtime( $file );
		if ( time() - $mtime > $ttl ) {
			return;
		}
		$etag = '"' . $mtime . '-' . filesize( $file ) . '"';
		header( 'X-Total-SEO-Cache: hit' );
		header( 'Content-Type: text/html; charset=UTF-8' );
		header( Settings::get( 'edge_headers' ) ? 'Cache-Control: ' . \TotalSEO\Modules\Purge\Edge::policy( false, (int) Settings::get( 'edge_ttl' ) ) : 'Cache-Control: no-cache, must-revalidate, max-age=0' ); // Browsers revalidate; the 304 below is cheap.
		header( 'ETag: ' . $etag );
		header( 'Last-Modified: ' . gmdate( 'D, d M Y H:i:s', $mtime ) . ' GMT' );
		header( 'Vary: Accept-Encoding' . ( Settings::get( 'cache_mobile' ) ? ', User-Agent' : '' ) );
		$inm = isset( $_SERVER['HTTP_IF_NONE_MATCH'] ) ? trim( wp_unslash( $_SERVER['HTTP_IF_NONE_MATCH'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( $inm === $etag ) {
			status_header( 304 );
			exit;
		}
		readfile( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		exit;
	}

	/* ------------------------------------------------------------ Storing */

	public function start(): void {
		if ( is_user_logged_in() || is_404() || is_search() || is_feed() || is_preview() || \TotalSEO\Support\Builders::editing() || is_trackback() || is_embed() || post_password_required() || self::has_blocking_cookie() ) {
			return;
		}
		if ( function_exists( 'is_cart' ) && ( is_cart() || is_checkout() || is_account_page() ) ) {
			return;
		}
		if ( ! self::request_parts() || apply_filters( 'tseo_cache_skip', false ) ) {
			return;
		}
		ob_start( array( $this, 'store' ) );
	}

	public function store( string $html ): string {
		if ( 200 !== http_response_code() || strlen( $html ) < 255 || false === stripos( $html, '</html>' ) ) {
			return $html;
		}
		$parts = self::request_parts();
		$file  = $parts ? self::file_for( $parts[0], $parts[1] ) : null;
		if ( ! $file ) {
			return $html;
		}
		self::write( $file, $html . "\n<!-- Cached by Total SEO " . gmdate( 'c' ) . ' -->' );
		return $html;
	}

	private static function write( string $file, string $content ): void {
		$dir = dirname( $file );
		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return;
		}
		self::protect();
		$tmp = $file . '.' . wp_generate_password( 6, false ) . '.tmp';
		if ( false !== file_put_contents( $tmp, $content ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
			rename( $tmp, $file ); // Atomic: a visitor never reads half a file.
		}
	}

	private static function protect(): void {
		$base = self::dir();
		if ( ! file_exists( $base . '/index.php' ) ) {
			file_put_contents( $base . '/index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			file_put_contents( $base . '/.htaccess', "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
	}

	/* ------------------------------------------------------------ Purging */

	public static function purge_all(): void {
		$base = self::dir();
		if ( is_dir( $base ) ) {
			foreach ( glob( $base . '/*', GLOB_ONLYDIR ) ?: array() as $host ) {
				self::rrmdir( $host );
			}
		}
		$min = trailingslashit( WP_CONTENT_DIR ) . 'cache/total-seo-min';
		if ( is_dir( $min ) ) {
			self::rrmdir( $min );
		}
		do_action( 'litespeed_purge_all' ); // LiteSpeed Cache plugin / host integrations.
		do_action( 'tseo_cache_purged', 'all' );
		if ( Settings::get( 'cache_preload' ) && self::active() ) {
			self::queue_preload();
		}
	}

	public static function purge_url( string $url ): void {
		$parts = wp_parse_url( $url );
		if ( empty( $parts['path'] ) ) {
			return;
		}
		$host = preg_replace( '/[^a-z0-9.\-]/', '', strtolower( (string) ( $parts['host'] ?? '' ) ) );
		foreach ( array( true, false ) as $mobile ) {
			foreach ( array( 's', 'h' ) as $scheme ) {
				$key = $scheme . ':' . $parts['path'] . ( $mobile ? '|m' : '' );
				$h   = sha1( $key );
				$f   = self::dir() . '/' . $host . '/' . substr( $h, 0, 2 ) . '/' . $h . '.html';
				if ( file_exists( $f ) ) {
					wp_delete_file( $f );
				}
			}
		}
		do_action( 'litespeed_purge_url', $url );
		do_action( 'tseo_cache_purged', $url );
	}

	private static function rrmdir( string $dir ): void {
		foreach ( glob( $dir . '/*' ) ?: array() as $item ) {
			is_dir( $item ) ? self::rrmdir( $item ) : wp_delete_file( $item );
		}
		@rmdir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
	}

	public static function size(): array {
		$n = 0;
		$b = 0;
		if ( is_dir( self::dir() ) ) {
			$it = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( self::dir(), \FilesystemIterator::SKIP_DOTS ) );
			foreach ( $it as $f ) {
				if ( 'html' === $f->getExtension() ) {
					++$n;
					$b += $f->getSize();
				}
			}
		}
		return array( 'files' => $n, 'bytes' => $b );
	}

	/** URLs affected by a post: itself, home, blog page and its term archives. */
	private function purge_post( int $id ): void {
		$post = get_post( $id );
		if ( ! $post || wp_is_post_revision( $id ) || 'auto-draft' === $post->post_status ) {
			return;
		}
		$urls = array( home_url( '/' ), (string) get_permalink( $id ) );
		if ( 'page' === get_option( 'show_on_front' ) && get_option( 'page_for_posts' ) ) {
			$urls[] = (string) get_permalink( (int) get_option( 'page_for_posts' ) );
		}
		foreach ( get_object_taxonomies( $post->post_type ) as $tax ) {
			foreach ( (array) wp_get_object_terms( $id, $tax, array( 'fields' => 'ids' ) ) as $term_id ) {
				$link = get_term_link( (int) $term_id, $tax );
				if ( is_string( $link ) ) {
					$urls[] = $link;
				}
			}
		}
		foreach ( array_unique( array_filter( $urls ) ) as $u ) {
			self::purge_url( $u );
		}
	}

	public function on_status( $new, $old, $post ): void {
		if ( $post instanceof \WP_Post && ( 'publish' === $new || 'publish' === $old ) ) {
			$this->purge_post( (int) $post->ID );
		}
	}

	public function on_post( $id ): void {
		$this->purge_post( (int) $id );
	}

	public function on_product_id( $product ): void {
		$id = is_object( $product ) && method_exists( $product, 'get_id' ) ? (int) $product->get_id() : (int) $product;
		if ( $id ) {
			$this->purge_post( $id );
		}
	}

	public function on_comment( $comment_id, $approved ): void {
		if ( 1 === (int) $approved ) {
			$c = get_comment( (int) $comment_id );
			$c && $this->purge_post( (int) $c->comment_post_ID );
		}
	}

	public function on_comment_status( $new, $old, $comment ): void {
		if ( $comment instanceof \WP_Comment && ( 'approved' === $new || 'approved' === $old ) ) {
			$this->purge_post( (int) $comment->comment_post_ID );
		}
	}

	/* ------------------------------------------------------------ Preload */

	public static function queue_preload(): void {
		$urls = array( home_url( '/' ) );
		$ids  = get_posts( array( 'post_type' => 'any', 'post_status' => 'publish', 'posts_per_page' => 300, 'fields' => 'ids', 'orderby' => 'modified', 'has_password' => false, 'no_found_rows' => true ) );
		foreach ( $ids as $id ) {
			$urls[] = (string) get_permalink( $id );
		}
		update_option( self::QUEUE, array_values( array_unique( array_filter( $urls ) ) ), false );
		if ( ! wp_next_scheduled( self::PRELOAD_HOOK ) ) {
			wp_schedule_single_event( time() + 20, self::PRELOAD_HOOK );
		}
	}

	/** Warm a few pages per run so the server is never loaded in bursts. */
	public static function preload_batch(): void {
		$queue = get_option( self::QUEUE, array() );
		if ( ! is_array( $queue ) || ! $queue || ! self::active() ) {
			delete_option( self::QUEUE );
			return;
		}
		foreach ( array_splice( $queue, 0, 5 ) as $url ) {
			wp_remote_get( $url, array( 'timeout' => 15, 'redirection' => 0, 'user-agent' => 'TotalSEO-Preload', 'sslverify' => (bool) apply_filters( 'https_local_ssl_verify', false ) ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		}
		if ( $queue ) {
			update_option( self::QUEUE, $queue, false );
			wp_schedule_single_event( time() + 15, self::PRELOAD_HOOK );
		} else {
			delete_option( self::QUEUE );
		}
	}

	/* ------------------------------------------------------------ Admin entry points */

	public function admin_bar( \WP_Admin_Bar $bar ): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$bar->add_node(
			array(
				'id'    => 'tseo-purge',
				'title' => esc_html__( 'Purge cache', 'total-seo' ),
				'href'  => wp_nonce_url( admin_url( 'admin-post.php?action=tseo_cache_purge' ), 'tseo_cache_purge' ),
			)
		);
	}

	public function handle_purge(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'total-seo' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'tseo_cache_purge' );
		self::purge_all();
		set_transient( 'tseo_info_' . get_current_user_id(), __( 'Cache purged.', 'total-seo' ), 60 );
		$back = wp_get_referer();
		wp_safe_redirect( $back ? $back : add_query_arg( array( 'page' => 'total-seo', 'tab' => 'speed' ), admin_url( 'admin.php' ) ) );
		exit;
	}
}
